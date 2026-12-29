import unittest
from datetime import date, timedelta

from app.main import forecast_from_history, market_basket


class ForecastTests(unittest.TestCase):
    def test_requires_enough_positive_days(self):
        first = date(2026, 1, 1)
        history = {first + timedelta(days=i): (100.0 if i < 12 else 0.0) for i in range(35)}
        result = forecast_from_history(history, 7)
        self.assertEqual(result["status"], "insufficient_history")
        self.assertEqual(result["observations"], 12)

    def test_backtest_returns_mae_mape_and_horizon(self):
        first = date(2026, 1, 1)
        history = {first + timedelta(days=i): 100.0 + (i % 7) * 10 for i in range(35)}
        result = forecast_from_history(history, 7)
        self.assertEqual(result["status"], "ok")
        self.assertEqual(len(result["predictions"]), 7)
        self.assertIsNotNone(result["metrics"]["mae"])
        self.assertIsNotNone(result["metrics"]["mape"])


class MarketBasketTests(unittest.TestCase):
    def test_returns_pairs_only_when_lift_and_confidence_pass(self):
        import app.main as ai
        original_fetch = ai.fetch_all
        rows = []
        for order_id in range(1, 21):
            rows.extend([
                {"order_id": order_id, "product_id": 1, "product_name": "Trà sữa"},
                {"order_id": order_id, "product_id": 2, "product_name": "Bánh flan"},
            ])
        for order_id in range(21, 31):
            rows.append({"order_id": order_id, "product_id": 1, "product_name": "Trà sữa"})
        for order_id in range(31, 41):
            rows.append({"order_id": order_id, "product_id": 2, "product_name": "Bánh flan"})
        for order_id in range(41, 51):
            rows.append({"order_id": order_id, "product_id": 3, "product_name": "Nước cam"})
        def fake_fetch(sql, params=()):
            if "MAX(DATE" in sql:
                return [{"latest_day": date(2026, 12, 28)}]
            if "FROM product_combo_items" in sql:
                return []
            if "SELECT id, product_name, price, cost_price, status, is_combo FROM products" in sql:
                return [{"id": i, "product_name": name, "price": 30000, "cost_price": 10000, "status": 1, "is_combo": 0} for i,name in [(1,"Trà sữa"),(2,"Bánh flan"),(3,"Nước cam")]]
            return rows
        ai.fetch_all = fake_fetch
        try:
            result = market_basket(branch_id=1, days=90, min_support=0.01, min_confidence=0.25)
        finally:
            ai.fetch_all = original_fetch
        self.assertEqual(result["status"], "ok")
        self.assertTrue(result["suggestions"])
        pair_keys = [tuple(sorted(item["products"])) for item in result["suggestions"]]
        self.assertEqual(len(pair_keys), len(set(pair_keys)))
        self.assertGreater(result["suggestions"][0]["lift"], 1)
        self.assertGreaterEqual(result["suggestions"][0]["confidence"], 0.25)


class DemandTests(unittest.TestCase):
    def test_demand_handles_size_json_and_anchors_to_global_latest_day(self):
        import app.main as ai
        from unittest.mock import patch
        start = date(2026, 9, 30)
        last = start + timedelta(days=89)
        def fetch(sql, params=()):
            if "MAX(DATE" in sql: return [{"latest_day": last}]
            if "od.options_json" in sql:
                self.assertNotIn("LIKE '%L%'", sql)
                return [{"branch_id": 1,"sale_day":start+timedelta(days=i),"product_id":1,"product_name":"Trà","quantity":10,"options_json":'{"size":"L"}'} for i in range(85)]
            if "SELECT product_id, ingredient_id" in sql: return [{"product_id":1,"ingredient_id":1,"quantity_required":2}]
            if "FROM product_combo_items" in sql: return []
            if "SELECT id, manage_stock" in sql: return [{"id":1,"manage_stock":0,"is_combo":0}]
            if "LEFT JOIN product_recipes" in sql: return []
            if "FROM ingredients" in sql: return [{"id":1,"ingredient_name":"Trà","unit":"g","min_stock":3,"purchase_unit":"g","conversion_rate":1}]
            if "FROM ingredient_batches" in sql: return [{"branch_id":1,"ingredient_id":1,"remaining_qty":5,"expiry_date":last+timedelta(days=30)}]
            if "FROM branches" in sql: return [{"id":1,"branch_name":"Chi nhánh 1"}]
            raise AssertionError(sql)
                today = last + timedelta(days=2)
        with patch.object(ai,"fetch_all",side_effect=fetch),          patch.object(ai,"business_today",return_value=today):
            result = ai.forecast_demand(1,7,90)
        self.assertEqual(result["status"],"ok")
        product = result["product_forecasts"][0]
        self.assertEqual(product["predictions"][0]["date"],today.isoformat())
        self.assertEqual(product["history_gap_days"],6)
        self.assertTrue(all(x["actual"] == 13 for x in product["backtest"]))
        self.assertEqual(product["branch_name"],"Chi nhánh 1")
        self.assertAlmostEqual(result["ingredient_reorder_suggestions"][0]["forecast_demand"],2*sum(x["predicted"] for x in product["predictions"]),places=2)

class ForecastValidationTests(unittest.TestCase):
    def test_holdout_does_not_select_model(self):
        first = date(2026, 1, 1)
        history = {first+timedelta(days=i): 100 + (i % 7)*10 for i in range(90)}
        changed = dict(history)
        for d in sorted(changed)[-18:]:
            changed[d] *= 100
        before = forecast_from_history(history, 7)
        after = forecast_from_history(changed, 7)
        self.assertEqual(before["method"], after["method"])
        self.assertEqual(before["validation_models"], after["validation_models"])
        self.assertNotEqual(before["metrics"], after["metrics"])
        self.assertEqual(before["metrics"]["backtest_rows"], 18)

    def test_intermittent_demand(self):
        first=date(2026,1,1)
        history={first+timedelta(days=i): 4 if i%5==0 else 0 for i in range(60)}
        result=forecast_from_history(history,14,intermittent=True)
        self.assertEqual(result["status"],"ok")
        self.assertEqual(len(result["predictions"]),14)
        self.assertTrue(all(p["predicted"]>=0 for p in result["predictions"]))
        self.assertEqual(result["reliability"],"review")

    def test_zero_actual_exclusion(self):
        from app.forecasting import scores
        result=scores([0,100],[10,80])
        self.assertEqual(result["mae"],15)
        self.assertEqual(result["mape"],20)
        self.assertEqual(result["wape"],30)

    def test_fefo_daily_and_safety_stock(self):
        from app.inventory_planning import plan_stock
        today=date(2026,12,28)
        daily={today:3,today+timedelta(days=1):5}
        lots=[{"remaining_qty":5,"expiry_date":today},
              {"remaining_qty":2,"expiry_date":today+timedelta(days=10)},
              {"remaining_qty":50,"expiry_date":today-timedelta(days=1)}]
        result=plan_stock(daily,lots,2,"cái",today)
        self.assertEqual(result["expired_unused"],2)
        self.assertEqual(result["current_stock"],7)
        self.assertEqual(result["shortfall"],3)
        self.assertEqual(result["suggested_reorder"],5)

    def test_discrete_reorder_rounds_up(self):
        from app.inventory_planning import plan_stock
        today=date(2026,12,28)
        self.assertEqual(plan_stock({today:2.1},[],0,"cái",today)["suggested_reorder"],3)

if __name__ == "__main__":
    unittest.main()

class AdaptiveForecastTests(unittest.TestCase):
    def test_fourteen_distinct_dates_and_interval(self):
        first=date(2026,1,1)
        history={first+timedelta(days=i):100+i*2+(i%7)*10 for i in range(90)}
        res=forecast_from_history(history,14)
        self.assertEqual(res["horizon_days"],14)
        self.assertEqual(len({p["date"] for p in res["predictions"]}),14)
        self.assertEqual(res["predictions"][-1]["date"],(first+timedelta(days=103)).isoformat())
        self.assertTrue(all(0<=p["lower"]<=p["predicted"]<=p["upper"] for p in res["predictions"]))
        self.assertEqual(len(res["validation_models"]),10)

    def test_candidates_handle_zeros_and_spikes(self):
        from app.forecasting import METHODS,predict
        for method in METHODS:
            for series in ([0.]*35,[0.]*30+[100000.,0.,15.,0.,0.]):
                result=predict(series,14,method)
                self.assertEqual(len(result),14)
                self.assertTrue(all(0<=x<1e10 for x in result),method)

class LongerForecastTests(unittest.TestCase):
    def test_thirty_days_and_uncertainty(self):
        first=date(2026,1,1)
        data={first+timedelta(days=i):1000+(i%7)*100 for i in range(180)}
        result=forecast_from_history(data,30)
        self.assertEqual(len(result["predictions"]),30)
        self.assertEqual(len({row["date"] for row in result["predictions"]}),30)
        self.assertTrue(result["full_horizon_holdout"])
        self.assertEqual(result["reliability"],"review")
        self.assertTrue(all(row["lower"]<=row["predicted"]<=row["upper"] for row in result["predictions"]))
