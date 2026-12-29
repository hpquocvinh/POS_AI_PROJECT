import unittest
from datetime import date, timedelta
from app.forecasting import forecast_from_history

class ForecastFreshnessTests(unittest.TestCase):
    def test_forecast_gap_dates_and_metrics(self):
        start=date(2026,7,2)
        series={start+timedelta(days=i):1000+100*(i%7) for i in range(180)}
        ref=forecast_from_history(series,14)
        for gap in (1,3,7,8):
            day=max(series)+timedelta(days=1+gap)
            result=forecast_from_history(series,14,forecast_start=day)
            self.assertEqual(result["status"],"ok")
            self.assertEqual(len(result["predictions"]),14)
            self.assertEqual(result["predictions"][0]["date"],day.isoformat())
            self.assertEqual(result["predictions"][-1]["date"],(day+timedelta(days=13)).isoformat())
            self.assertEqual(result["metrics"],ref["metrics"])
            self.assertEqual(result["history_gap_days"],gap)
            self.assertEqual(result["reliability"],"review")

    def test_old_history_not_used_to_predict(self):
        start=date(2026,7,2)
        series={start+timedelta(days=i):1000+100*(i%7) for i in range(180)}
        result=forecast_from_history(series,7,forecast_start=max(series)+timedelta(days=32))
        self.assertEqual(result["status"],"insufficient_history")
