"""API phân tích và dự báo cho SMART F&B POS."""
from __future__ import annotations

import os
from pathlib import Path
import secrets
import statistics
from collections import Counter, defaultdict
from datetime import date, datetime, timedelta
from itertools import combinations
from math import ceil
from typing import Any

import pymysql
from fastapi import Depends, FastAPI, Header, HTTPException, Query
from pymysql.cursors import DictCursor

app = FastAPI(title="SMART F&B AI Service", version="1.0.0")


def load_local_environment() -> None:
    env_file = Path(__file__).resolve().parents[1] / ".env"
    if not env_file.is_file():
        return
    for raw_line in env_file.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        os.environ.setdefault(key.strip(), value.strip().strip('"').strip("'"))


load_local_environment()


def require_api_key(x_api_key: str | None = Header(default=None)) -> None:
    expected = os.getenv("AI_API_KEY", "")
    if not expected or not x_api_key or not secrets.compare_digest(x_api_key, expected):
        raise HTTPException(status_code=401, detail="API key không hợp lệ.")


def get_connection():
    required = ["DB_HOST", "DB_NAME", "DB_USER", "DB_PASSWORD"]
    missing = [key for key in required if not os.getenv(key)]
    if missing:
        raise HTTPException(status_code=503, detail="Thiếu cấu hình kết nối cơ sở dữ liệu.")
    try:
        return pymysql.connect(
            host=os.getenv("DB_HOST", "127.0.0.1"),
            port=int(os.getenv("DB_PORT", "3306")),
            user=os.environ["DB_USER"],
            password=os.environ["DB_PASSWORD"],
            database=os.environ["DB_NAME"],
            charset="utf8mb4",
            cursorclass=DictCursor,
            connect_timeout=5,
            read_timeout=20,
            write_timeout=5,
            autocommit=True,
        )
    except pymysql.MySQLError as exc:
        raise HTTPException(status_code=503, detail="Không thể kết nối cơ sở dữ liệu phân tích.") from exc


def fetch_all(sql: str, params: tuple = ()) -> list[dict[str, Any]]:
    connection = get_connection()
    try:
        with connection.cursor() as cursor:
            cursor.execute(sql, params)
            return list(cursor.fetchall())
    except pymysql.MySQLError as exc:
        raise HTTPException(status_code=500, detail="Truy vấn dữ liệu phân tích thất bại.") from exc
    finally:
        connection.close()


def branch_filter(branch_id: int, column: str = "o.branch_id") -> tuple[str, tuple]:
    if branch_id < 0:
        raise HTTPException(status_code=400, detail="Mã chi nhánh không hợp lệ.")
    return (f" AND {column} = %s", (branch_id,)) if branch_id > 0 else ("", ())


def safe_float(value: Any) -> float:
    try:
        return float(value or 0)
    except (TypeError, ValueError):
        return 0.0


def forecast_from_history(series: dict[date, float], horizon: int) -> dict[str, Any]:
    positive_observations = sum(1 for value in series.values() if value > 0)
    if positive_observations < 28:
        return {
            "status": "insufficient_history",
            "observations": positive_observations,
            "calendar_days": len(series),
            "required_observations": 28,
            "message": "Cần ít nhất 28 ngày có phát sinh doanh thu/sản lượng để tạo backtest đáng tin cậy hơn.",
        }
    ordered_dates = sorted(series)
    holdout_size = max(1, ceil(len(ordered_dates) * 0.2))
    split_at = len(ordered_dates) - holdout_size
    train_dates = ordered_dates[:split_at]
    test_dates = ordered_dates[split_at:]
    train = {day: series[day] for day in train_dates}

    def predict(day: date, history: dict[date, float]) -> float:
        weekday_values = [value for old_day, value in history.items() if old_day.weekday() == day.weekday()]
        if len(weekday_values) >= 3:
            return max(0.0, statistics.fmean(weekday_values))
        values = list(history.values())
        return max(0.0, statistics.fmean(values)) if values else 0.0

    errors = []
    percentage_errors = []
    for day in test_dates:
        predicted = predict(day, train)
        actual = series[day]
        errors.append(abs(actual - predicted))
        if actual > 0:
            percentage_errors.append(abs(actual - predicted) / actual * 100)

    metrics = {
        "mae": round(statistics.fmean(errors), 4) if errors else None,
        "mape": round(statistics.fmean(percentage_errors), 2) if percentage_errors else None,
        "backtest_rows": len(test_dates),
        "mape_zero_actual_policy": "Bỏ qua ngày có doanh thu/sản lượng thực tế bằng 0; MAE vẫn tính các ngày đó.",
    }
    history = dict(series)
    predictions = []
    last_day = max(ordered_dates)
    for step in range(1, horizon + 1):
        target_day = last_day + timedelta(days=step)
        value = predict(target_day, history)
        predictions.append({"date": target_day.isoformat(), "predicted": round(value, 3)})
        history[target_day] = value
    return {"status": "ok", "observations": positive_observations, "calendar_days": len(series), "method": "weekday_mean_baseline", "metrics": metrics, "predictions": predictions}


@app.get("/health")
def health():
    return {"status": "ok", "service": "smart-fnb-ai", "database_configured": all(os.getenv(k) for k in ("DB_HOST", "DB_NAME", "DB_USER", "DB_PASSWORD")), "api_key_configured": bool(os.getenv("AI_API_KEY"))}


@app.get("/analytics/trends", dependencies=[Depends(require_api_key)])
def analytics_trends(branch_id: int = Query(default=0, ge=0), days: int = Query(default=90, ge=7, le=365)):
    clause, params = branch_filter(branch_id)
    rows = fetch_all(
        "SELECT o.id, o.created_at, o.final_amount, od.product_id, od.quantity, od.subtotal, "
        "p.product_name, p.price, p.cost_price "
        "FROM orders o INNER JOIN order_details od ON od.order_id = o.id "
        "INNER JOIN products p ON p.id = od.product_id "
        "WHERE o.order_status = 'completed' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL %s DAY)" + clause,
        (days,) + params,
    )
    if not rows:
        return {"status": "insufficient_data", "orders": 0, "message": "Chưa có đơn hoàn tất trong khoảng thời gian được chọn."}

    order_times: dict[int, datetime] = {}
    product_stats: dict[int, dict[str, Any]] = {}
    hour_counts: Counter = Counter()
    weekday_counts: Counter = Counter()
    last_period_start = datetime.now().date() - timedelta(days=30)
    previous_period_start = datetime.now().date() - timedelta(days=60)
    for row in rows:
        order_id = int(row["id"])
        created = row["created_at"]
        order_times[order_id] = created
        product_id = int(row["product_id"])
        stat = product_stats.setdefault(product_id, {
            "product_id": product_id,
            "product_name": row["product_name"],
            "quantity": 0.0,
            "sales_amount": 0.0,
            "price": safe_float(row["price"]),
            "unit_cost": safe_float(row["cost_price"]),
            "last_30_days": 0.0,
            "previous_30_days": 0.0,
        })
        qty = safe_float(row["quantity"])
        stat["quantity"] += qty
        stat["sales_amount"] += safe_float(row["subtotal"])
        if created.date() >= last_period_start:
            stat["last_30_days"] += qty
        elif created.date() >= previous_period_start:
            stat["previous_30_days"] += qty

    for created in order_times.values():
        hour_counts[created.hour] += 1
        weekday_counts[created.strftime("%A")] += 1

    ranked = sorted(product_stats.values(), key=lambda item: item["quantity"], reverse=True)
    quantities = [item["quantity"] for item in ranked]
    popularity_cutoff = statistics.median(quantities) if quantities else 0
    margins = [item["price"] - item["unit_cost"] for item in ranked if item["unit_cost"] > 0]
    margin_cutoff = statistics.median(margins) if margins else None
    menu_engineering = []
    for item in ranked:
        item_margin = item["price"] - item["unit_cost"]
        if item["unit_cost"] <= 0 or margin_cutoff is None:
            quadrant = "cost_data_unavailable"
        elif item["quantity"] >= popularity_cutoff and item_margin >= margin_cutoff:
            quadrant = "star"
        elif item["quantity"] >= popularity_cutoff:
            quadrant = "plow_horse"
        elif item_margin >= margin_cutoff:
            quadrant = "puzzle"
        else:
            quadrant = "dog"
        previous = item["previous_30_days"]
        growth = ((item["last_30_days"] - previous) / previous * 100) if previous > 0 else None
        menu_engineering.append({
            "product_id": item["product_id"],
            "product_name": item["product_name"],
            "quantity": round(item["quantity"], 3),
            "sales_amount": round(item["sales_amount"], 2),
            "gross_margin_per_unit": round(item_margin, 2) if item["unit_cost"] > 0 else None,
            "menu_category": quadrant,
            "last_30_days": round(item["last_30_days"], 3),
            "previous_30_days": round(previous, 3),
            "quantity_growth_percent": round(growth, 2) if growth is not None else None,
        })

    channel_clause, channel_params = branch_filter(branch_id)
    channels = fetch_all(
        "SELECT order_type, COUNT(*) AS order_count FROM orders o "
        "WHERE o.order_status = 'completed' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL %s DAY)" + channel_clause +
        " GROUP BY order_type ORDER BY order_count DESC",
        (days,) + channel_params,
    )
    status_rows = fetch_all(
        "SELECT order_status, COUNT(*) AS order_count FROM orders o "
        "WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL %s DAY)" + channel_clause +
        " GROUP BY order_status",
        (days,) + channel_params,
    )
    status_counts = {row["order_status"]: int(row["order_count"]) for row in status_rows}
    total_status_orders = sum(status_counts.values())
    cancelled_count = status_counts.get("cancelled", 0) + status_counts.get("refunded", 0)

    return {
        "status": "ok",
        "orders": len(order_times),
        "peak_hours": [{"hour": hour, "orders": count} for hour, count in hour_counts.most_common(5)],
        "peak_weekdays": [{"weekday": day, "orders": count} for day, count in weekday_counts.most_common(7)],
        "top_products": [{"product_id": item["product_id"], "product_name": item["product_name"], "quantity": round(item["quantity"], 3)} for item in ranked[:10]],
        "menu_engineering": menu_engineering[:10],
        "quantity_growth": [item for item in menu_engineering if item["quantity_growth_percent"] is not None],
        "sales_channels": channels,
        "cancellation": {"total_orders": total_status_orders, "cancelled_or_refunded": cancelled_count, "rate_percent": round(cancelled_count * 100 / total_status_orders, 2) if total_status_orders else 0},
        "menu_engineering_note": "Phân loại dùng cost_price hiện lưu trên sản phẩm; món thiếu cost_price được đánh dấu cost_data_unavailable.",
    }


@app.get("/analytics/market-basket", dependencies=[Depends(require_api_key)])
def market_basket(branch_id: int = Query(default=0, ge=0), days: int = Query(default=90, ge=7, le=365), min_support: float = Query(default=0.01, ge=0.001, le=1.0), min_confidence: float = Query(default=0.25, ge=0.01, le=1.0)):
    clause, params = branch_filter(branch_id)
    rows = fetch_all(
        "SELECT o.id AS order_id, od.product_id, p.product_name FROM orders o "
        "INNER JOIN order_details od ON od.order_id = o.id INNER JOIN products p ON p.id = od.product_id "
        "WHERE o.order_status = 'completed' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL %s DAY)" + clause,
        (days,) + params,
    )
    baskets: dict[int, set[int]] = defaultdict(set)
    names: dict[int, str] = {}
    for row in rows:
        pid = int(row["product_id"])
        baskets[int(row["order_id"])].add(pid)
        names[pid] = row["product_name"]
    total = len(baskets)
    if total < 30:
        return {"status": "insufficient_data", "transactions": total, "required_transactions": 30, "suggestions": [], "message": "Cần ít nhất 30 đơn hoàn tất để đánh giá gợi ý combo có ý nghĩa hơn."}
    item_counts: Counter = Counter()
    pair_counts: Counter = Counter()
    for basket in baskets.values():
        item_counts.update(basket)
        pair_counts.update(combinations(sorted(basket), 2))
    suggestions = []
    for (left, right), pair_count in pair_counts.items():
        support = pair_count / total
        if support < min_support:
            continue
        directional_rules = []
        for first, second in ((left, right), (right, left)):
            confidence = pair_count / item_counts[first] if item_counts[first] else 0
            second_support = item_counts[second] / total
            lift = confidence / second_support if second_support else 0
            if confidence >= min_confidence and lift > 1:
                directional_rules.append({"antecedent": names[first], "confidence": confidence, "lift": lift})
        if directional_rules:
            best_rule = max(directional_rules, key=lambda rule: rule["confidence"])
            suggestions.append({
                "products": [names[left], names[right]],
                "support": round(support, 4),
                "confidence": round(best_rule["confidence"], 4),
                "lift": round(best_rule["lift"], 4),
                "recommended_when": best_rule["antecedent"],
                "directional_confidences": {rule["antecedent"]: round(rule["confidence"], 4) for rule in directional_rules},
                "transactions_together": pair_count,
            })
    suggestions.sort(key=lambda item: (item["lift"], item["confidence"], item["support"]), reverse=True)
    return {"status": "ok", "transactions": total, "thresholds": {"min_support": min_support, "min_confidence": min_confidence, "lift": "> 1"}, "suggestions": suggestions[:5]}


@app.get("/forecast/revenue", dependencies=[Depends(require_api_key)])
def forecast_revenue(branch_id: int = Query(default=0, ge=0), horizon: int = Query(default=7, ge=1, le=14)):
    clause, params = branch_filter(branch_id)
    rows = fetch_all(
        "SELECT DATE(created_at) AS sale_day, SUM(final_amount) AS revenue FROM orders o "
        "WHERE order_status = 'completed' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)" + clause + " GROUP BY DATE(created_at) ORDER BY sale_day",
        params,
    )
    if not rows:
        return {"status": "insufficient_data", "message": "Chưa có dữ liệu doanh thu hoàn tất để dự báo."}
    raw = {row["sale_day"]: safe_float(row["revenue"]) for row in rows}
    first_day = min(raw)
    last_day = max(max(raw), date.today())
    series = {}
    day = first_day
    while day <= last_day:
        series[day] = raw.get(day, 0.0)
        day += timedelta(days=1)
    result = forecast_from_history(series, horizon)
    result["target"] = "revenue_vnd"
    result["branch_id"] = branch_id
    return result


@app.get("/forecast/demand", dependencies=[Depends(require_api_key)])
def forecast_demand(branch_id: int = Query(default=0, ge=0), horizon: int = Query(default=7, ge=1, le=14)):
    clause, params = branch_filter(branch_id)
    rows = fetch_all(
        "SELECT o.branch_id, DATE(o.created_at) AS sale_day, od.product_id, "
        "SUM(od.quantity * CASE WHEN JSON_VALID(od.options_json) = 1 "
        "AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(od.options_json, '$.size'))) LIKE '%L%' THEN 1.3 ELSE 1 END) AS quantity, "
        "p.product_name "
        "FROM orders o INNER JOIN order_details od ON od.order_id = o.id INNER JOIN products p ON p.id = od.product_id "
        "WHERE o.order_status = 'completed' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)" + clause +
        " GROUP BY o.branch_id, DATE(o.created_at), od.product_id, p.product_name ORDER BY o.branch_id, od.product_id, sale_day",
        params,
    )
    grouped: dict[tuple[int, int], dict[date, float]] = defaultdict(dict)
    names: dict[int, str] = {}
    for row in rows:
        key = (int(row["branch_id"]), int(row["product_id"]))
        grouped[key][row["sale_day"]] = safe_float(row["quantity"])
        names[key[1]] = row["product_name"]

    product_forecasts = []
    ingredient_demand: dict[tuple[int, int], float] = defaultdict(float)
    recipe_map: dict[int, list[tuple[int, float]]] = defaultdict(list)
    for recipe in fetch_all("SELECT product_id, ingredient_id, quantity_required FROM product_recipes"):
        recipe_map[int(recipe["product_id"])].append((int(recipe["ingredient_id"]), safe_float(recipe["quantity_required"])))
    combo_map: dict[int, list[tuple[int, float]]] = defaultdict(list)
    for combo in fetch_all("SELECT combo_product_id, child_product_id, quantity FROM product_combo_items"):
        combo_map[int(combo["combo_product_id"])].append((int(combo["child_product_id"]), safe_float(combo["quantity"])))
    product_stock_mode = {
        int(row["id"]): {"manage_stock": int(row["manage_stock"]), "is_combo": int(row["is_combo"])}
        for row in fetch_all("SELECT id, manage_stock, is_combo FROM products")
    }

    def expand_bom(product_id: int, multiplier: float = 1.0, depth: int = 0) -> dict[int, float]:
        if depth > 5:
            return {}
        required: dict[int, float] = defaultdict(float)
        product_mode = product_stock_mode.get(product_id, {"manage_stock": 0, "is_combo": 0})
        if product_mode["is_combo"] == 1:
            for child_id, child_quantity in combo_map.get(product_id, []):
                for ingredient_id, amount in expand_bom(child_id, multiplier * child_quantity, depth + 1).items():
                    required[ingredient_id] += amount
        if product_mode["manage_stock"] == 0:
            for ingredient_id, amount in recipe_map.get(product_id, []):
                required[ingredient_id] += amount * multiplier
        return dict(required)

    for (bid, pid), raw in grouped.items():
        if len(raw) < 28:
            product_forecasts.append({"branch_id": bid, "product_id": pid, "product_name": names[pid], "status": "insufficient_history", "observations": len(raw)})
            continue
        first_day = min(raw)
        last_day = max(max(raw), date.today())
        series = {}
        day = first_day
        while day <= last_day:
            series[day] = raw.get(day, 0.0)
            day += timedelta(days=1)
        forecast = forecast_from_history(series, horizon)
        product_forecasts.append({"branch_id": bid, "product_id": pid, "product_name": names[pid], **forecast})
        if forecast.get("status") == "ok":
            total_predicted_units = sum(item["predicted"] for item in forecast["predictions"])
            for ingredient_id, amount_per_unit in expand_bom(pid).items():
                ingredient_demand[(bid, ingredient_id)] += total_predicted_units * amount_per_unit

    missing_bom = fetch_all(
        "SELECT p.id, p.product_name FROM products p "
        "LEFT JOIN product_recipes r ON r.product_id = p.id "
        "WHERE p.status = 1 AND p.manage_stock = 0 AND p.is_combo = 0 AND r.id IS NULL"
    )
    recipe_rows = fetch_all("SELECT id, ingredient_name, unit FROM ingredients WHERE status = 1")
    ingredient_names = {int(row["id"]): {"name": row["ingredient_name"], "unit": row["unit"]} for row in recipe_rows}
    near_expiry_days = max(0, min(14, int(os.getenv("NEAR_EXPIRY_DAYS", "3"))))
    stock_rows = fetch_all(
        "SELECT branch_id, ingredient_id, SUM(remaining_qty) AS usable_stock FROM ingredient_batches "
        "WHERE status = 1 AND remaining_qty > 0 AND (expiry_date IS NULL OR expiry_date > DATE_ADD(CURDATE(), INTERVAL %s DAY)) "
        "GROUP BY branch_id, ingredient_id",
        (near_expiry_days,),
    )
    usable_stock = {(int(row["branch_id"]), int(row["ingredient_id"])): safe_float(row["usable_stock"]) for row in stock_rows}
    reorder = []
    for (bid, iid), demand in ingredient_demand.items():
        stock = usable_stock.get((bid, iid), 0.0)
        item = ingredient_names.get(iid, {"name": f"Nguyên liệu #{iid}", "unit": ""})
        reorder.append({"branch_id": bid, "ingredient_id": iid, "ingredient_name": item["name"], "unit": item["unit"], "forecast_demand": round(demand, 3), "usable_stock_excluding_near_expiry": round(stock, 3), "suggested_reorder": round(max(0.0, demand - stock), 3)})
    has_forecast = any(item.get("status") == "ok" for item in product_forecasts)
    return {
        "status": "ok" if has_forecast else "insufficient_data",
        "horizon_days": horizon,
        "near_expiry_exclusion_days": near_expiry_days,
        "product_forecasts": product_forecasts,
        "ingredient_reorder_suggestions": reorder,
        "missing_bom_products": missing_bom,
        "limitations": ["Sản phẩm quản lý tồn thành phẩm trực tiếp không cần BOM; sản phẩm thiếu BOM nhưng cần quản lý nguyên liệu sẽ được liệt kê.", "Combo được bung theo product_combo_items; BOM size L dùng hệ số 1.3 tương tự luồng POS.", "Dự báo sử dụng đường cơ sở trung bình theo thứ trong tuần; cần đối chiếu MAE/MAPE trước khi dùng cho quyết định nhập hàng."],
    }
