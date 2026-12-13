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
        ai.fetch_all = lambda sql, params=(): rows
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


if __name__ == "__main__":
    unittest.main()
