"""Cảnh báo doanh thu lệch khỏi ngày cùng thứ, không dùng dữ liệu tương lai."""
from datetime import date, timedelta
from statistics import median
from math import isfinite


def sales_anomalies(rows, start: date, end: date):
    """Chỉ xét ngày đã kết thúc có doanh thu dương; ngày thiếu dữ liệu không là bất thường.
    Mỗi ngày dùng tối đa 8 quan sát cùng thứ trước đó, tối thiểu 4.
    Ngưỡng = max(3 * 1.4826 * MAD, 30% trung vị, 100.000 đồng).
    """
    by_day = {}
    for row in rows:
        day = row["sale_day"]
        if not isinstance(day, date):
            day = date.fromisoformat(str(day)[:10])
        revenue = float(row["revenue"] or 0)
        if isfinite(revenue) and revenue > 0 and day < end:
            by_day[day] = revenue
    alerts = []
    evaluated = 0
    for day, actual in sorted(by_day.items()):
        if day < start:
            continue
        history = [by_day[d] for i in range(1, 9) if (d := day - timedelta(days=7*i)) in by_day]
        if len(history) < 4:
            continue
        typical = median(history)
        mad = median(abs(v-typical) for v in history)
        threshold = max(3*1.4826*mad, 0.30*typical, 100000)
        evaluated += 1
        if abs(actual-typical) > threshold:
            alerts.append({"date":day.isoformat(),"actual":round(actual,2),"typical":round(typical,2),
                           "deviation_percent":round((actual-typical)*100/typical,1),
                           "direction":"up" if actual>typical else "down","sample_days":len(history)})
    alerts.sort(key=lambda x:abs(x["deviation_percent"]), reverse=True)
    return {"status":"ok" if evaluated else "insufficient_data","evaluated_days":evaluated,
            "alert_count":len(alerts),"alerts":alerts[:10]}
