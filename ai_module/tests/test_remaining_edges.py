import unittest
from datetime import date, datetime, timedelta
from unittest.mock import patch
from app import main as ai
from app.anomaly import sales_anomalies
from app.inventory_planning import expiry_day
from app.forecasting import forecast_from_history


class RemainingEdges(unittest.TestCase):
    def test_datetime_expiry_and_string_sales_dates(self):
        day = date(2026, 12, 30)
        self.assertEqual(expiry_day(datetime(2026, 12, 30, 15)), day)
        rows = [{'sale_day': (day-timedelta(days=7*i)).isoformat(),
                 'revenue': 200000 if i else 500000} for i in range(5)]
        result = sales_anomalies(rows, day, day+timedelta(days=1))
        self.assertEqual(result['alert_count'], 1)
        self.assertEqual(result['alerts'][0]['direction'], 'up')

    def test_minimum_history_long_horizon(self):
        day = date(2026, 1, 1)
        result = forecast_from_history({day+timedelta(days=i):100 for i in range(28)}, 14)
        self.assertEqual(result['status'], 'ok')
        self.assertEqual(len(result['predictions']), 14)
        self.assertTrue(all(abs(x['predicted']-100)<1 for x in result['predictions']))

    def test_demand_query_failure_is_not_silenced(self):
        with patch.object(ai, 'forecast_window', return_value=(date(2026, 1, 1), date(2026, 2, 1))), patch.object(ai, 'fetch_all', side_effect=RuntimeError('fixture database failure')):
            with self.assertLogs(level='ERROR'):
                with self.assertRaisesRegex(RuntimeError, 'fixture database failure'):
                    ai.forecast_demand(1, 7, 30)

    def test_basket_cyclic_combo_is_bounded(self):
        day = date(2026, 1, 31)
        def fetch(sql, params=()):
            if 'MAX(DATE' in sql: return [{'latest_day':day}]
            if 'FROM product_combo_items' in sql: return [{'combo_product_id':1,'child_product_id':1,'quantity':1}]
            if 'FROM products' in sql: return [{'id':1,'product_name':'Cycle','price':100,'cost_price':50,'status':1,'is_combo':1}]
            return [{'order_id':1,'product_id':1,'product_name':'Cycle'}]
        with patch.object(ai, 'fetch_all', side_effect=fetch):
            result = ai.market_basket(1, 30, .01, .25)
        self.assertFalse(result.get('suggestions'))
