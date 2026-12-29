import unittest
from datetime import date,timedelta
from app.anomaly import sales_anomalies

class AnomalyTests(unittest.TestCase):
    def test_insufficient(self):
        d=date(2026,1,1)
        self.assertEqual(sales_anomalies([{'sale_day':d,'revenue':200000}],d,d+timedelta(days=1))['status'],'insufficient_data')
    def test_outlier_and_no_future_leakage(self):
        d=date(2026,5,1)
        rows=[{'sale_day':d-timedelta(days=7*i),'revenue':500000} for i in range(1,9)]
        rows += [{'sale_day':d,'revenue':1700000},{'sale_day':d+timedelta(days=7),'revenue':10000000}]
        result=sales_anomalies(rows,d,d+timedelta(days=1))
        self.assertEqual(result['alert_count'],1)
        self.assertEqual(result['alerts'][0]['typical'],500000)
        self.assertEqual(result['alerts'][0]['direction'],'up')
        self.assertEqual(result['evaluated_days'],1)
    def test_drops_and_small_changes(self):
        d=date(2026,6,1)
        rows=[{'sale_day':d-timedelta(days=7*i),'revenue':1000000} for i in range(1,7)]
        self.assertEqual(sales_anomalies(rows+[{'sale_day':d,'revenue':900000}],d,d+timedelta(days=1))['alert_count'],0)
        self.assertEqual(sales_anomalies(rows+[{'sale_day':d,'revenue':500000}],d,d+timedelta(days=1))['alerts'][0]['direction'],'down')
    def test_zero_and_current_day_excluded(self):
        d=date(2026,7,1)
        rows=[{'sale_day':d-timedelta(days=7*i),'revenue':1000000} for i in range(1,7)]
        self.assertEqual(sales_anomalies(rows+[{'sale_day':d,'revenue':0}],d,d+timedelta(days=1))['evaluated_days'],0)
        self.assertEqual(sales_anomalies(rows+[{'sale_day':d,'revenue':10000000}],d,d)['evaluated_days'],0)
