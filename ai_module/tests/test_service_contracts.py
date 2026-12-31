"""API service tests using controlled SQL fixtures, never the production database."""
import asyncio
import os
import unittest
from datetime import date, datetime, timedelta
from unittest.mock import MagicMock, patch

from fastapi import HTTPException
from starlette.responses import Response
from app import main as ai


TODAY = date(2026, 12, 31)
ENV = dict(DB_HOST="fixture", DB_NAME="coverage_fixture", DB_USER="fixture",
           DB_PASSWORD="fixture-only", DB_PORT="3307", AI_API_KEY="fixture-key")


class ServiceContracts(unittest.TestCase):
    def test_api_key_missing_wrong_and_correct(self):
        with patch.dict(os.environ, {}, clear=True):
            with self.assertRaises(HTTPException) as cm:
                ai.require_api_key("fixture-key")
            self.assertEqual(cm.exception.status_code, 401)
        with patch.dict(os.environ, ENV, clear=True):
            for key in (None, "", "wrong"):
                with self.subTest(key=key), self.assertRaises(HTTPException) as cm:
                    ai.require_api_key(key)
                self.assertEqual(cm.exception.status_code, 401)
            self.assertIsNone(ai.require_api_key("fixture-key"))

    def test_health_configuration_and_database_failure(self):
        with patch.dict(os.environ, {}, clear=True), patch.object(ai, "fetch_all") as fetch:
            result = ai.health()
            self.assertFalse(result["database_configured"])
            self.assertFalse(result["database_connected"])
            fetch.assert_not_called()
        with patch.dict(os.environ, ENV, clear=True):
            for records in ([], [{"database_name": "coverage_fixture"}]):
                with patch.object(ai, "fetch_all", return_value=records):
                    result = ai.health()
                    self.assertEqual(result["status"], "ok" if records else "degraded")
                    self.assertEqual(result["database_connected"], bool(records))
                    self.assertTrue(result["api_key_configured"])
            with patch.object(ai, "fetch_all", side_effect=RuntimeError("private")):
                result = ai.health()
                self.assertEqual(result["status"], "degraded")
                self.assertNotIn("private", str(result))

    def test_connection_settings_and_failure(self):
        with patch.dict(os.environ, {}, clear=True), patch.object(ai.pymysql, "connect") as connect:
            with self.assertRaises(HTTPException) as cm:
                ai.get_connection()
            self.assertEqual(cm.exception.status_code, 503)
            connect.assert_not_called()
        with patch.dict(os.environ, ENV, clear=True), patch.object(ai.pymysql, "connect") as connect:
            self.assertIs(ai.get_connection(), connect.return_value)
            self.assertEqual(connect.call_args.kwargs["port"], 3307)
            self.assertEqual(connect.call_args.kwargs["database"], "coverage_fixture")
            self.assertTrue(connect.call_args.kwargs["autocommit"])
            connect.side_effect = ai.pymysql.MySQLError("private")
            with self.assertRaises(HTTPException) as cm:
                ai.get_connection()
            self.assertEqual(cm.exception.status_code, 503)
            self.assertNotIn("private", cm.exception.detail)

    def test_query_parameter_binding_and_close(self):
        conn = MagicMock()
        cursor = conn.cursor.return_value.__enter__.return_value
        cursor.fetchall.return_value = ({"id": 7},)
        with patch.object(ai, "get_connection", return_value=conn):
            self.assertEqual(ai.fetch_all("SELECT id WHERE id=%s", (7,)), [{"id": 7}])
            cursor.execute.assert_called_once_with("SELECT id WHERE id=%s", (7,))
            conn.close.assert_called_once()
            conn.reset_mock()
            cursor.execute.side_effect = ai.pymysql.MySQLError("private")
            with patch.object(ai.logging, "exception"), self.assertRaises(HTTPException) as cm:
                ai.fetch_all("SELECT broken")
            self.assertEqual(cm.exception.status_code, 500)
            conn.close.assert_called_once()

    def test_database_header(self):
        async def next_response(request):
            return Response("ok")
        with patch.dict(os.environ, ENV, clear=True):
            response = asyncio.run(ai.identify_database(None, next_response))
        self.assertEqual(response.headers["X-SmartFNB-Database"], "coverage_fixture")

    def test_local_environment_preserves_existing_values(self):
        f = MagicMock()
        f.is_file.return_value = True
        f.read_text.return_value = '# comment\n\nINVALID\nKEY="value"\nEXISTING=overwrite\nSINGLE=\'quoted\'\n'
        with patch.object(ai, "Path") as path, patch.dict(os.environ, {"EXISTING": "original"}, clear=True):
            path.return_value.resolve.return_value.parents.__getitem__.return_value.__truediv__.return_value = f
            ai.load_local_environment()
            self.assertEqual(os.environ["KEY"], "value")
            self.assertEqual(os.environ["EXISTING"], "original")
            self.assertEqual(os.environ["SINGLE"], "quoted")
            f.is_file.return_value = False
            f.read_text.reset_mock()
            ai.load_local_environment()
            f.read_text.assert_not_called()

    def test_branch_filter_and_numeric_normalization(self):
        self.assertEqual(ai.branch_filter(0), ("", ()))
        self.assertEqual(ai.branch_filter(4, "p.branch_id"), (" AND p.branch_id = %s", (4,)))
        with self.assertRaises(HTTPException) as cm:
            ai.branch_filter(-1)
        self.assertEqual(cm.exception.status_code, 400)
        for value, expected in [(None, 0), ("invalid", 0), ([], 0), ("3.25", 3.25), (-5, -5)]:
            self.assertEqual(ai.safe_float(value), expected)

    def test_history_window_converts_dates(self):
        for val in (date(2026, 12, 28), datetime(2026, 12, 28, 10), "2026-12-28 10:00:00"):
            with self.subTest(val=val), patch.object(ai, "fetch_all", return_value=[{"latest_day": val}]) as fetch:
                self.assertEqual(ai.reporting_window(2, 7, True), (date(2026, 12, 22), date(2026, 12, 29)))
                self.assertIn("completed", fetch.call_args.args[0])
                self.assertEqual(fetch.call_args.args[1], (2,))
        with patch.object(ai, "fetch_all", return_value=[]), patch.object(ai, "business_today", return_value=TODAY):
            self.assertEqual(ai.reporting_window(0, 0), (TODAY, TODAY + timedelta(days=1)))

    def test_forecast_window_excludes_today_and_handles_empty_history(self):
        with patch.object(ai, "business_today", return_value=TODAY), patch.object(ai, "fetch_all", return_value=[{"latest_day": "2026-12-29"}]) as fetch:
            self.assertEqual(ai.forecast_window(3, 7), (date(2026, 12, 23), date(2026, 12, 30)))
            self.assertEqual(fetch.call_args.args[1], (TODAY, 3))
            self.assertIn("created_at < %s", fetch.call_args.args[0])
        with patch.object(ai, "business_today", return_value=TODAY), patch.object(ai, "fetch_all", return_value=[]):
            self.assertEqual(ai.forecast_window(0, 7), (TODAY-timedelta(days=7), TODAY))


class AnalyticsContracts(unittest.TestCase):
    def test_empty_trends_and_revenue(self):
        with patch.object(ai, "fetch_all", return_value=[]), patch.object(ai, "business_today", return_value=TODAY):
            self.assertEqual(ai.analytics_trends(0, 90)["orders"], 0)
            self.assertEqual(ai.forecast_revenue(0, 7, 90)["status"], "insufficient_data")

    def test_trends_deduplicates_orders_and_all_menu_quadrants(self):
        recent = datetime(2026, 12, 29, 19)
        old = recent - timedelta(days=35)
        rows = []
        for pid, qty, cost in [(1, 8, 10), (2, 8, 25), (3, 6, 0), (4, 4, 5), (5, 2, 29)]:
            rows.append(dict(id=1, created_at=recent, final_amount=1000, product_id=pid,
                             product_name=f"Product {pid}", price=30, cost_price=cost,
                             quantity=qty, subtotal=qty*30))
        rows.append(dict(rows[0], id=2, created_at=old, quantity=2, subtotal=60))
        def fetch(sql, params=()):
            if "MAX(DATE" in sql:
                return [{"latest_day": recent.date()}]
            if "INNER JOIN order_details" in sql:
                self.assertEqual(params[-1], 2)
                return rows
            if "GROUP BY order_type" in sql:
                return [{"order_type": "dine_in", "order_count": 2}]
            if "GROUP BY order_status" in sql:
                return [{"order_status": "completed", "order_count": 8},
                        {"order_status": "cancelled", "order_count": 1},
                        {"order_status": "refunded", "order_count": 1}]
            if "AS sale_day" in sql:
                return []
            raise AssertionError(sql)
        with patch.object(ai, "fetch_all", side_effect=fetch), patch.object(ai, "business_today", return_value=TODAY):
            out = ai.analytics_trends(2, 90)
        self.assertEqual(out["orders"], 2)
        self.assertEqual(out["peak_hours"], [{"hour": 19, "orders": 2}])
        self.assertEqual(out["cancellation"]["rate_percent"], 20)
        self.assertEqual(out["menu_cutoffs"], {"quantity": 6, "margin": 12.5})
        by_id = {x["product_id"]: x for x in out["menu_engineering"]}
        self.assertEqual([by_id[i]["menu_category"] for i in range(1, 6)],
                         ["star","plow_horse","cost_data_unavailable","puzzle","dog"])
        self.assertEqual(by_id[1]["quantity_growth_percent"], 300)
        self.assertIsNone(by_id[3]["gross_margin_per_unit"])

    def test_existing_combo_and_thresholds(self):
        rows = []
        for n in range(1, 41):
            rows.append(dict(order_id=n, product_id=10 if n <= 10 else 3, product_name="Combo or other"))
        # Repeated line in the same order does not inflate support.
        rows.append(dict(order_id=1, product_id=1, product_name="A"))
        combo = [dict(combo_product_id=10, child_product_id=1, quantity=1),
                 dict(combo_product_id=10, child_product_id=2, quantity=1)]
        catalog = [dict(id=i, product_name=chr(64+i), price=30000, cost_price=10000, status=1, is_combo=0)
                   for i in (1, 2, 3)]
        with patch.object(ai, "reporting_window", return_value=(TODAY-timedelta(days=30),TODAY)):
            for minimum in (.01, .5):
                with patch.object(ai, "fetch_all", side_effect=[rows, combo, catalog]):
                    result = ai.market_basket(0, 30, minimum, .25)
                self.assertEqual(result["transactions"], 40)
                pair = result["observed_pairs"][0]
                self.assertEqual(pair["product_ids"], [1, 2])
                self.assertEqual(pair["transactions_together"], 10)
                self.assertEqual(pair["support"], .25)
                self.assertEqual(pair["confidence"], 1)
                self.assertEqual(pair["lift"], 4)
                self.assertEqual(pair["offer"]["existing_combo_id"], 10)
                self.assertEqual(pair["offer"]["price"], 53000)
                self.assertEqual(bool(result["suggestions"]), minimum == .01)

    def test_basket_insufficient_and_offer_below_cost(self):
        rows = [dict(order_id=n, product_id=1, product_name="A") for n in range(29)]
        with patch.object(ai, "reporting_window", return_value=(TODAY-timedelta(days=30),TODAY)):
            with patch.object(ai, "fetch_all", side_effect=[rows, [], []]):
                result = ai.market_basket(0, 30, .01, .25)
            self.assertEqual(result["required_transactions"], 30)
            self.assertEqual(result["suggestions"], [])
            rows = [dict(order_id=n, product_id=i, product_name=str(i))
                    for n in range(40) for i in ((1,2) if n<20 else (3,))]
            catalog = [dict(id=i, product_name=str(i), price=10000, cost_price=9500, status=1, is_combo=0)
                       for i in (1,2,3)]
            with patch.object(ai, "fetch_all", side_effect=[rows, [], catalog]):
                result = ai.market_basket(0, 30, .01, .25)
            self.assertIsNone(result["suggestions"][0]["offer"]["price"])

    def test_revenue_anchor_and_staleness(self):
        end = TODAY - timedelta(days=2)
        rows = [{"sale_day": end-timedelta(days=i), "revenue": 100000}
                for i in range(1, 46) if i != 15]
        with patch.object(ai, "business_today", return_value=TODAY), patch.object(ai, "forecast_window", return_value=(end-timedelta(days=90),end)), patch.object(ai, "fetch_all", return_value=rows):
            result = ai.forecast_revenue(5, 7, 90)
        self.assertEqual(result["status"], "ok")
        self.assertEqual(result["branch_id"], 5)
        self.assertEqual(result["revenue_basis"], "net_amount")
        self.assertEqual(result["predictions"][0]["date"], TODAY.isoformat())
        self.assertEqual(result["reliability"], "review")
        self.assertTrue(result["history_stale"])

    def test_demand_combo_size_conversion_fefo_and_stale_branch(self):
        rows = []
        for branch, gap in [(1, 0), (2, 9)]:
            for i in range(1, 46):
                day = TODAY-timedelta(days=i+gap)
                rows.extend([dict(branch_id=branch, sale_day=day.isoformat(), product_id=10,
                                  quantity=2, options_json='{"size":"L"}', product_name="Combo"),
                             dict(branch_id=branch, sale_day=datetime.combine(day, datetime.min.time()), product_id=10,
                                  quantity=1, options_json="{broken", product_name="Combo")])
        def fetch(sql, params=()):
            if "INNER JOIN order_details" in sql: return rows
            if "SELECT product_id, ingredient_id" in sql:
                return [dict(product_id=1, ingredient_id=5, quantity_required=3)]
            if "SELECT combo_product_id" in sql:
                return [dict(combo_product_id=10, child_product_id=1, quantity=2)]
            if "SELECT id, manage_stock" in sql:
                return [dict(id=10, manage_stock=0, is_combo=1),dict(id=1, manage_stock=0, is_combo=0)]
            if "LEFT JOIN product_recipes" in sql: return [dict(id=99, product_name="Missing recipe")]
            if "FROM ingredients WHERE" in sql:
                return [dict(id=5, ingredient_name="Milk", unit="ml", min_stock=2, purchase_unit="L", conversion_rate=1000)]
            if "FROM ingredient_batches" in sql:
                return [dict(branch_id=1, ingredient_id=5, remaining_qty=5, expiry_date=TODAY+timedelta(days=10))]
            if "FROM branches" in sql: return [dict(id=1, branch_name="Branch 1")]
            raise AssertionError(sql)
        with patch.object(ai, "business_today", return_value=TODAY), patch.object(ai, "forecast_window", return_value=(TODAY-timedelta(days=90),TODAY)), patch.object(ai, "fetch_all", side_effect=fetch):
            result = ai.forecast_demand(0, 7, 90)
        self.assertEqual(result["status"], "ok")
        self.assertEqual(result["coverage"], {"forecasted":2,"observed":2})
        self.assertEqual(result["history_gap_days"], 9)
        self.assertEqual(result["missing_bom_products"][0]["id"], 99)
        products = {x["branch_id"]: x for x in result["product_forecasts"]}
        plans = {x["branch_id"]:x for x in result["ingredient_reorder_suggestions"]}
        self.assertAlmostEqual(plans[1]["forecast_demand"], 6*sum(x["predicted"] for x in products[1]["predictions"]), places=2)
        self.assertEqual(plans[1]["branch_name"], "Branch 1")
        self.assertEqual(plans[2]["branch_name"], "Chi nhánh #2")
        self.assertIsNone(plans[2]["suggested_reorder"])
        self.assertTrue(plans[2]["requires_review"])

if __name__ == "__main__":
    unittest.main()
