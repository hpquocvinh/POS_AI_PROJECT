"""API phân tích và dự báo cho SMART F&B POS."""
from __future__ import annotations

import os
import json
import logging
from pathlib import Path
import secrets
import statistics
from collections import Counter, defaultdict
from datetime import date, datetime, timedelta, timezone
from itertools import combinations
from math import ceil
from .forecasting import forecast_from_history
from .inventory_planning import plan_stock
from .anomaly import sales_anomalies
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


@app.middleware("http")
async def identify_database(request, call_next):
    response = await call_next(request)
    response.headers["X-SmartFNB-Database"] = os.getenv("DB_NAME", "")
    return response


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
        logging.exception("AI database query failed")
        raise HTTPException(status_code=500, detail="Truy vấn dữ liệu phân tích thất bại.") from exc
    finally:
        connection.close()


def branch_filter(branch_id: int, column: str = "o.branch_id") -> tuple[str, tuple]:
    if branch_id < 0:
        raise HTTPException(status_code=400, detail="Mã chi nhánh không hợp lệ.")
    return (f" AND {column} = %s", (branch_id,)) if branch_id > 0 else ("", ())



def business_today() -> date:
    # Ngày bán hàng tại Việt Nam, không lệ thuộc múi giờ của máy chủ.
    return datetime.now(timezone(timedelta(hours=7))).date()


def latest_order_day(branch_id: int, completed_only: bool = False) -> date:
    """Anchor reporting windows to the newest matching transaction date.

    This keeps a complete imported/demo history usable when its latest day is
    slightly older than the machine's current date.
    """
    clause, params = branch_filter(branch_id)
    status_clause = " AND o.order_status = 'completed'" if completed_only else ""
    rows = fetch_all(
        "SELECT MAX(DATE(o.created_at)) AS latest_day FROM orders o WHERE 1=1"
        + status_clause + clause,
        params,
    )
    latest = rows[0].get("latest_day") if rows else None
    if isinstance(latest, datetime):
        return latest.date()
    if isinstance(latest, date):
        return latest
    if isinstance(latest, str) and latest:
        return date.fromisoformat(latest[:10])
    return business_today()


def reporting_window(branch_id: int, days: int, completed_only: bool = False) -> tuple[date, date]:
    latest = latest_order_day(branch_id, completed_only=completed_only)
    return latest - timedelta(days=max(1, days) - 1), latest + timedelta(days=1)

def forecast_window(branch_id: int, days: int) -> tuple[date, date]:
    # Ngày hiện tại chưa kết thúc; không dùng doanh thu một phần như cả ngày.
    today = business_today()
    clause, params = branch_filter(branch_id)
    rows = fetch_all("SELECT MAX(DATE(o.created_at)) AS latest_day FROM orders o "
                     "WHERE o.order_status='completed' AND o.created_at < %s" + clause, (today,) + params)
    latest = rows[0].get("latest_day") if rows else None
    if latest:
        latest = date.fromisoformat(str(latest)[:10])
    end = min(latest + timedelta(days=1), today) if latest else today
    return end - timedelta(days=days), end

def safe_float(value: Any) -> float:
    try:
        return float(value or 0)
    except (TypeError, ValueError):
        return 0.0


@app.get("/health")
def health():
    configured = all(os.getenv(k) for k in ("DB_HOST", "DB_NAME", "DB_USER", "DB_PASSWORD"))
    actual_database = None
    if configured:
        try:
            rows = fetch_all("SELECT DATABASE() AS database_name")
            actual_database = rows[0].get("database_name") if rows else None
        except Exception:
            # Keep health usable for diagnosis; do not disclose credentials or raw SQL errors.
            pass
    return {"status": "ok" if actual_database else "degraded", "service": "smart-fnb-ai",
            "service_revision": "20261229.3", "source_database": os.getenv("DB_NAME", ""),
            "active_database": actual_database, "database_connected": bool(actual_database),
            "database_configured": configured, "api_key_configured": bool(os.getenv("AI_API_KEY"))}


@app.get("/analytics/trends", dependencies=[Depends(require_api_key)])
def analytics_trends(branch_id: int = Query(default=0, ge=0), days: int = Query(default=90, ge=7, le=365)):
    clause, params = branch_filter(branch_id)
    window_start, window_end = reporting_window(branch_id, days)
    rows = fetch_all(
        "SELECT o.id, o.created_at, o.final_amount, od.product_id, od.quantity, od.subtotal, "
        "p.product_name, p.price, p.cost_price "
        "FROM orders o INNER JOIN order_details od ON od.order_id = o.id "
        "INNER JOIN products p ON p.id = od.product_id "
        "WHERE o.order_status = 'completed' AND SUBSTR(COALESCE(od.item_note,''),1,9) <> '[QUÀ TẶNG' AND o.created_at >= %s AND o.created_at < %s" + clause,
        (window_start, window_end) + params,
    )
    if not rows:
        return {"status": "insufficient_data", "orders": 0, "message": "Chưa có đơn hoàn tất trong khoảng thời gian được chọn."}

    order_times: dict[int, datetime] = {}
    product_stats: dict[int, dict[str, Any]] = {}
    hour_counts: Counter = Counter()
    weekday_counts: Counter = Counter()
    latest_day = window_end - timedelta(days=1)
    last_period_start = latest_day - timedelta(days=29)
    previous_period_start = latest_day - timedelta(days=59)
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
        "WHERE o.order_status = 'completed' AND o.created_at >= %s AND o.created_at < %s" + channel_clause +
        " GROUP BY order_type ORDER BY order_count DESC",
        (window_start, window_end) + channel_params,
    )
    status_rows = fetch_all(
        "SELECT order_status, COUNT(*) AS order_count FROM orders o "
        "WHERE o.created_at >= %s AND o.created_at < %s" + channel_clause +
        " GROUP BY order_status",
        (window_start, window_end) + channel_params,
    )
    status_counts = {row["order_status"]: int(row["order_count"]) for row in status_rows}
    total_status_orders = sum(status_counts.values())
    cancelled_count = status_counts.get("cancelled", 0) + status_counts.get("refunded", 0)

    # Đối chiếu doanh thu theo ngày cùng thứ; bỏ ngày hôm nay đang bán dở.
    anomaly_end = min(window_end, business_today())
    anomaly_rows = fetch_all(
        "SELECT DATE(o.created_at) AS sale_day, SUM(o.net_amount) AS revenue FROM orders o "
        "WHERE o.order_status='completed' AND o.created_at >= %s AND o.created_at < %s" + clause +
        " GROUP BY DATE(o.created_at)",
        (window_start - timedelta(days=56), anomaly_end) + params,
    )
    return {
        "status": "ok",
        "sales_anomalies": sales_anomalies(anomaly_rows, window_start, anomaly_end),
        "orders": len(order_times),
        "peak_hours": [{"hour": hour, "orders": count} for hour, count in hour_counts.most_common(5)],
        "peak_weekdays": [{"weekday": day, "orders": count} for day, count in weekday_counts.most_common(7)],
        "top_products": [{"product_id": item["product_id"], "product_name": item["product_name"], "quantity": round(item["quantity"], 3)} for item in ranked[:10]],
        "menu_engineering": menu_engineering,
        "quantity_growth": [item for item in menu_engineering if item["quantity_growth_percent"] is not None],
        "sales_channels": channels,
        "cancellation": {"total_orders": total_status_orders, "cancelled_or_refunded": cancelled_count, "rate_percent": round(cancelled_count * 100 / total_status_orders, 2) if total_status_orders else 0},
        "menu_cutoffs": {"quantity": popularity_cutoff, "margin": margin_cutoff},
        "menu_engineering_note": "Phân loại dùng cost_price hiện lưu trên sản phẩm; món thiếu cost_price được đánh dấu cost_data_unavailable.",
    }


@app.get("/analytics/market-basket", dependencies=[Depends(require_api_key)])
def market_basket(branch_id: int = Query(default=0, ge=0), days: int = Query(default=90, ge=7, le=365), min_support: float = Query(default=0.01, ge=0.001, le=1.0), min_confidence: float = Query(default=0.25, ge=0.01, le=1.0)):
    clause, params = branch_filter(branch_id)
    window_start, window_end = reporting_window(branch_id, days, completed_only=True)
    rows = fetch_all(
        "SELECT o.id AS order_id, od.product_id, p.product_name FROM orders o "
        "INNER JOIN order_details od ON od.order_id = o.id INNER JOIN products p ON p.id = od.product_id "
        "WHERE o.order_status = 'completed' AND SUBSTR(COALESCE(od.item_note,''),1,9) <> '[QUÀ TẶNG' AND o.created_at >= %s AND o.created_at < %s" + clause,
        (window_start, window_end) + params,
    )
    baskets: dict[int, set[int]] = defaultdict(set)
    names: dict[int, str] = {}
    combo_rows = fetch_all("SELECT combo_product_id, child_product_id, quantity FROM product_combo_items")
    combo_children: dict[int, list[int]] = defaultdict(list)
    for combo_row in combo_rows:
        combo_children[int(combo_row["combo_product_id"])].append(int(combo_row["child_product_id"]))
    product_rows = fetch_all("SELECT id, product_name, price, cost_price, status, is_combo FROM products")
    catalog = {int(x["id"]): x for x in product_rows}
    product_names = {int(item["id"]): item["product_name"] for item in product_rows}

    def expand_market_basket_product(product_id: int, depth: int = 0) -> set[int]:
        # Combo được tính theo món thành phần để phân tích phản ánh món thực tế khách mua.
        if depth > 5:
            return set()
        children = combo_children.get(product_id, [])
        if not children:
            return {product_id}
        expanded: set[int] = set()
        for child_id in children:
            expanded.update(expand_market_basket_product(child_id, depth + 1))
        return expanded

    for row in rows:
        order_id = int(row["order_id"])
        pid = int(row["product_id"])
        expanded_ids = expand_market_basket_product(pid)
        for expanded_id in expanded_ids:
            baskets[order_id].add(expanded_id)
            names[expanded_id] = product_names.get(expanded_id, row["product_name"] if expanded_id == pid else f"Sản phẩm #{expanded_id}")
    total = len(baskets)
    if total < 30:
        return {"status": "insufficient_data", "transactions": total, "required_transactions": 30, "suggestions": [], "message": "Cần ít nhất 30 đơn hoàn tất để đánh giá gợi ý combo có ý nghĩa hơn."}
    item_counts: Counter = Counter()
    pair_counts: Counter = Counter()
    for basket in baskets.values():
        item_counts.update(basket)
        pair_counts.update(combinations(sorted(basket), 2))
    suggestions = []
    observed_pairs = []
    for (left, right), pair_count in pair_counts.items():
        support = pair_count / total
        rules = []
        for first, second in ((left, right), (right, left)):
            confidence = pair_count / item_counts[first]
            lift = confidence / (item_counts[second] / total)
            rules.append({"antecedent": names[first], "confidence": confidence, "lift": lift})
        qualifying = [rule for rule in rules if pair_count >= 5 and support >= min_support and rule["confidence"] >= min_confidence and rule["lift"] > 1]
        best = max(qualifying or rules, key=lambda rule: (rule["confidence"], rule["lift"]))
        observed = {"product_ids": [left, right], "products": [names[left], names[right]], "support": round(support, 4),
                    "confidence": round(best["confidence"], 4), "lift": round(best["lift"], 4),
                    "recommended_when": best["antecedent"], "transactions_together": pair_count,
                    "recommended": bool(qualifying), "evidence_level": "stronger" if pair_count >= 20 else "limited" if pair_count >= 5 else "very_limited"}
        # Giá dự kiến theo chính sách giảm 12% của màn hình tạo combo hiện có.
        items = [catalog.get(i, {}) for i in (left, right)]
        existing = next((cid for cid, children in combo_children.items() if sorted(children)==[left,right] and all(float(r.get("quantity",1))==1 for r in combo_rows if int(r["combo_product_id"])==cid)), None)
        if all(x.get("status")==1 and x.get("is_combo")==0 for x in items):
            retail = sum(safe_float(x.get("price")) for x in items)
            known = all(safe_float(x.get("cost_price"))>0 for x in items)
            cost = sum(safe_float(x.get("cost_price")) for x in items) if known else None
            price = max(1, round(retail*.88/1000)*1000)
            if cost is not None and price <= cost:
                price = None
            observed["offer"] = {"retail": retail, "cost": cost, "price": price,
                                 "existing_combo_id": existing}
        observed_pairs.append(observed)
        if qualifying:
            suggestions.append(observed)
    suggestions.sort(key=lambda item: (item["lift"], item["confidence"], item["support"]), reverse=True)
    observed_pairs.sort(key=lambda item: (item["transactions_together"], item["lift"], item["support"]), reverse=True)
    message = None if suggestions else "Đã có đủ đơn hoàn tất, nhưng chưa tìm thấy cặp sản phẩm đạt các ngưỡng tần suất mua chung, độ tin cậy và Lift > 1. Các cặp mua chung chỉ để tham khảo."
    return {"status": "ok", "transactions": total, "date_from": window_start.isoformat(), "date_to_exclusive": window_end.isoformat(),
            "thresholds": {"min_support": min_support, "min_confidence": min_confidence, "lift": "> 1"},
            "suggestions": suggestions[:12], "qualified_count": len(suggestions), "observed_pairs": observed_pairs[:10], "potential_pairs": [i for i in observed_pairs if not i["recommended"] and i["lift"]>1][:10], "min_pair_count": 5, "message": message}


@app.get("/forecast/revenue", dependencies=[Depends(require_api_key)])
def forecast_revenue(branch_id: int = Query(default=0, ge=0), horizon: int = Query(default=7, ge=1, le=30), history_days: int = Query(default=90, ge=7, le=365)):
    clause, params = branch_filter(branch_id)
    window_start, window_end = forecast_window(branch_id, history_days)
    rows = fetch_all(
        "SELECT DATE(created_at) AS sale_day, SUM(net_amount) AS revenue FROM orders o "
        "WHERE order_status = 'completed' AND created_at >= %s AND created_at < %s" + clause + " GROUP BY DATE(created_at) ORDER BY sale_day",
        (window_start, window_end) + params,
    )
    if not rows:
        return {"status": "insufficient_data", "message": "Chưa có dữ liệu doanh thu hoàn tất để dự báo."}
    raw = {row["sale_day"]: safe_float(row["revenue"]) for row in rows}
    first_day = min(raw)
    last_day = window_end - timedelta(days=1)
    series = {}
    day = first_day
    while day <= last_day:
        series[day] = raw.get(day, 0.0)
        day += timedelta(days=1)
    result = forecast_from_history(series, horizon, forecast_start=business_today())
    result["date_from"] = window_start.isoformat()
    result["date_to_exclusive"] = window_end.isoformat()
    result["history_days"] = history_days
    result["history_stale"] = window_end < business_today()
    if result["history_stale"] and result.get("status") == "ok":
        result["reliability"] = "review"
    result["target"] = "revenue_vnd"
    result["revenue_basis"] = "net_amount"
    result["branch_id"] = branch_id
    return result


@app.get("/forecast/demand", dependencies=[Depends(require_api_key)])
def forecast_demand(branch_id: int = Query(default=0, ge=0), horizon: int = Query(default=7, ge=1, le=30), history_days: int = Query(default=90, ge=7, le=365)):
    clause, params = branch_filter(branch_id)
    window_start, window_end = forecast_window(branch_id, history_days)
    try:
        rows = fetch_all(
            "SELECT o.branch_id, DATE(o.created_at) AS sale_day, od.product_id, "
            "od.quantity, od.options_json, p.product_name "
            "FROM orders o INNER JOIN order_details od ON od.order_id = o.id INNER JOIN products p ON p.id = od.product_id "
            "WHERE o.order_status = 'completed' AND SUBSTR(COALESCE(od.item_note,''),1,9) <> '[QUÀ TẶNG' AND o.created_at >= %s AND o.created_at < %s" + clause +
            " ORDER BY o.branch_id, od.product_id, sale_day",
            (window_start, window_end) + params,
        )
    except Exception:
        logging.exception("forecast_demand: failed to query sales detail rows")
        raise
    grouped: dict[tuple[int, int], dict[date, float]] = defaultdict(lambda: defaultdict(float))
    names: dict[int, str] = {}
    branch_latest: dict[int, date] = {}
    for row in rows:
        sale_day = row["sale_day"]
        if isinstance(sale_day, datetime):
            sale_day = sale_day.date()
        elif isinstance(sale_day, str):
            sale_day = date.fromisoformat(sale_day[:10])
        options = row.get("options_json")
        try:
            options = json.loads(options) if isinstance(options, str) and options.strip() else options
        except (TypeError, ValueError, json.JSONDecodeError):
            options = {}
        size = str(options.get("size", "") if isinstance(options, dict) else "").upper()
        multiplier = 1.3 if (size == "L" or "SIZE L" in size or size.startswith("LARGE")) else 1.0
        key = (int(row["branch_id"]), int(row["product_id"]))
        branch_latest[key[0]] = max(branch_latest.get(key[0], sale_day), sale_day)
        grouped[key][sale_day] += safe_float(row["quantity"]) * multiplier
        names[key[1]] = row["product_name"]

    product_forecasts = []
    ingredient_demand = defaultdict(lambda: defaultdict(float))
    ingredient_review = defaultdict(bool)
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
        first_day = min(raw)
        last_day = branch_latest[bid]
        series = {}
        day = first_day
        while day <= last_day:
            series[day] = raw.get(day, 0.0)
            day += timedelta(days=1)
        forecast = forecast_from_history(series, horizon, intermittent=True, forecast_start=business_today())
        product_forecasts.append({"branch_id": bid, "product_id": pid, "product_name": names[pid], **forecast})
        if forecast.get("status") == "ok":
            for ingredient_id, amount_per_unit in expand_bom(pid).items():
                for item in forecast["predictions"]:
                    ingredient_demand[(bid, ingredient_id)][date.fromisoformat(item["date"])] += item["predicted"] * amount_per_unit
                ingredient_review[(bid, ingredient_id)] |= forecast["reliability"] == "review"

    missing_bom = fetch_all(
        "SELECT p.id, p.product_name FROM products p "
        "LEFT JOIN product_recipes r ON r.product_id = p.id "
        "WHERE p.status = 1 AND p.manage_stock = 0 AND p.is_combo = 0 AND r.id IS NULL"
    )
    recipe_rows = fetch_all("SELECT id, ingredient_name, unit, min_stock, purchase_unit, conversion_rate FROM ingredients WHERE status = 1")
    ingredient_names = {int(row["id"]): row for row in recipe_rows}
    today = business_today()
    gaps_by_branch = {bid: max(0, (today-day).days-1) for bid, day in branch_latest.items()}
    history_gap = max(gaps_by_branch.values(), default=max(0, (today-window_end).days))
    stock_rows = fetch_all("SELECT branch_id, ingredient_id, remaining_qty, expiry_date FROM ingredient_batches WHERE status=1 AND remaining_qty>0")
    lots = defaultdict(list)
    for row in stock_rows:
        lots[(int(row["branch_id"]), int(row["ingredient_id"]))].append(row)
    reorder = []
    for (bid, iid), daily in ingredient_demand.items():
        item = ingredient_names.get(iid)
        if not item:
            continue
        plan = plan_stock(daily, lots[(bid, iid)], item.get("min_stock", 0), item["unit"], today)
        # Khoảng trống dài khiến đề xuất nhập không đủ cơ sở dù vẫn có thể
        # hiển thị mức nhu cầu tham khảo. Không dùng dự báo quá khứ để nhập.
        branch_gap = gaps_by_branch.get(bid, history_gap)
        outdated = min(daily) < today or branch_gap > 7
        if outdated:
            plan["suggested_reorder"] = None
        review = ingredient_review[(bid, iid)] or outdated or branch_gap > 0
        reason = ("Lịch sử chưa cập nhật hơn 7 ngày; cần bổ sung giao dịch mới." if outdated
                  else "Lịch sử chưa cập nhật đến hôm qua; đối chiếu thực tế." if branch_gap else None)
        reorder.append({"branch_id": bid, "ingredient_id": iid, "ingredient_name": item["ingredient_name"],
                        "unit": item["unit"], **plan, "requires_review": review, "review_reason": reason,
                        "purchase_unit": item.get("purchase_unit"), "conversion_rate": safe_float(item.get("conversion_rate")),
                        "status_label": "Cần đối chiếu" if review else "Cần nhập" if plan["suggested_reorder"] else "Đủ theo dự báo"})
    reorder.sort(key=lambda x: (x["suggested_reorder"] is not None and x["suggested_reorder"]>0, not x["requires_review"]), reverse=True)
    branch_names = {int(row["id"]): row["branch_name"] for row in fetch_all("SELECT id, branch_name FROM branches")}
    for item in product_forecasts + reorder:
        item["branch_name"] = branch_names.get(item["branch_id"], f"Chi nhánh #{item['branch_id']}")
    has_forecast = any(item.get("status") == "ok" for item in product_forecasts)
    return {
        "status": "ok" if has_forecast else "insufficient_data",
        "horizon_days": horizon,
        "history_gap_days": history_gap,
        "history_message": (("Một số chi nhánh thiếu tới " if branch_id == 0 else "Lịch sử chưa cập nhật ") + str(history_gap) + " ngày gần nhất. " +
                            ("Chưa xác định lượng cần nhập khi thiếu hơn 7 ngày." if history_gap > 7 else "Nhu cầu tính từ hôm nay; cần đối chiếu trước khi nhập.")) if history_gap else None,
        "message": "Chưa có lịch sử bán hàng đủ mới và đủ dài để dự báo." if not has_forecast else None,
        "near_expiry_exclusion_days": 0,
        "inventory_method": "daily_fefo",
        "coverage": {"forecasted": sum(x["status"]=="ok" for x in product_forecasts), "observed": len(product_forecasts)},
        "product_forecasts": product_forecasts,
        "ingredient_reorder_suggestions": reorder,
        "missing_bom_products": missing_bom,
        "limitations": ["Sản phẩm quản lý tồn thành phẩm trực tiếp không cần BOM; sản phẩm thiếu BOM nhưng cần quản lý nguyên liệu sẽ được liệt kê.", "Combo được quy đổi theo món thành phần; kích cỡ lớn sử dụng hệ số định mức 1,3 như tại POS.", "Đề xuất nhập tính theo nhu cầu từng ngày, lô còn hạn và mức tồn tối thiểu. Kết quả sai số cao cần quản lý đối chiếu trước khi nhập.", "Chỉ tính các món có lịch sử đủ; chưa bao gồm thay đổi công thức hoặc nguyên liệu tùy chọn phát sinh ngoài định mức gốc."],
    }
