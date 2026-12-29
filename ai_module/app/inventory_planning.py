"""Tính nhu cầu nhập theo từng lô, ngày sử dụng và đơn vị nguyên liệu."""
from datetime import date, datetime
from math import ceil

def expiry_day(value):
    if isinstance(value,datetime): return value.date()
    if isinstance(value,date): return value
    return date.fromisoformat(str(value)[:10]) if value else date.max


def plan_stock(daily, lots, minimum, unit, today):
    # Lô còn hạn vào ngày sử dụng được ưu tiên theo FEFO, không cộng lô sẽ hết hạn trước nhu cầu.
    batches=sorted([[expiry_day(x.get("expiry_date")),float(x.get("remaining_qty",0))] for x in lots
                    if expiry_day(x.get("expiry_date"))>=today and float(x.get("remaining_qty",0))>0],key=lambda x:x[0])
    initial=sum(x[1] for x in batches)
    shortage=expired=0.
    for day,needed in sorted(daily.items()):
        for lot in batches:
            if lot[0]<day:
                expired+=lot[1]; lot[1]=0
            used=min(lot[1],needed)
            lot[1]-=used;needed-=used
        shortage+=max(0.,needed)
    last=max(daily)
    remaining=sum(q for d,q in batches if d>last)
    # Mức tối thiểu hiện thiết lập tại kho là tồn dự phòng sau kỳ dự báo.
    safety=max(0.,float(minimum or 0))
    suggested=shortage+max(0.,safety-remaining)
    if unit.strip().lower() in {"cái","ly","chai","lon","gói","hộp","quả","viên","chiếc","phần"}:
        suggested=ceil(max(0.,suggested)-1e-9)
    else:
        suggested=ceil(max(0.,suggested)*1000-1e-7)/1000
    return {"forecast_demand":round(sum(daily.values()),3),
            "usable_stock_excluding_near_expiry":round(max(0.,initial-expired-sum(q for d,q in batches if d<=last)),3),
            "current_stock":round(initial,3),"expired_unused":round(expired+sum(q for d,q in batches if d<=last),3),
            "safety_stock":round(safety,3),"shortfall":round(shortage,3),"projected_remaining":round(remaining,3),
            "suggested_reorder":round(suggested,3)}
