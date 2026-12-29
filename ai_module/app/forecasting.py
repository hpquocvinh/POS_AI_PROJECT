"""Dự báo chuỗi ngày và đánh giá trên dữ liệu chưa dùng để chọn mô hình."""
from datetime import timedelta
from math import ceil, log1p, expm1, sqrt
from statistics import mean, median

METHODS = {
    "weekday_mean_baseline": "Trung bình theo thứ (mô hình cũ)",
    "seasonal_naive": "Lặp lại chu kỳ 7 ngày",
    "recent_level": "Mức bán gần đây (trung bình có trọng số)",
    "robust_weekday": "Chu kỳ tuần thích nghi, hạn chế ngày đột biến",
    "damped_ets": "Làm mượt hàm mũ, xu hướng giảm dần",
    "log_seasonal_ets": "Làm mượt hàm mũ trên thang log, chu kỳ tuần",
    "croston_sba": "Croston hiệu chỉnh cho nhu cầu gián đoạn",
    "tsb": "Tần suất mua và lượng mua thích nghi",
    "adaptive_weekday": "Xu hướng gần đây kết hợp nhịp bán theo thứ",
    "blend": "Kết hợp các ước lượng ổn định",
}


def predict(values, horizon, method):
    """Chỉ nhận lịch sử đến ngày gốc dự báo; không nhận giá trị tương lai."""
    n = len(values)
    if method == "weekday_mean_baseline":
        # Giữ phương pháp trung bình theo thứ làm đường cơ sở đối chứng.
        hist = list(values)
        for _ in range(horizon):
            group = hist[len(hist) % 7::7]
            hist.append(max(0., mean(group if len(group) >= 3 else hist)))
        return hist[n:]
    if method == "seasonal_naive":
        return [values[n-7+i%7] for i in range(horizon)]
    if method == "recent_level":
        recent = values[-28:]
        weights = [0.88 ** (len(recent)-1-i) for i in range(len(recent))]
        return [sum(x*w for x,w in zip(recent,weights))/sum(weights)]*horizon
    if method == "croston_sba":
        # Ước lượng riêng kích thước và khoảng cách của lần có nhu cầu.
        size = gap = None
        elapsed = 0
        for x in values:
            elapsed += 1
            if x > 0:
                size = x if size is None else .2*x+.8*size
                gap = elapsed if gap is None else .2*elapsed+.8*gap
                elapsed = 0
        return [0.9*size/max(gap,elapsed,1) if size is not None else 0.]*horizon
    if method == "tsb":
        # Cập nhật xác suất phát sinh mỗi ngày, kể cả ngày không bán.
        probability = 0.
        size = None
        for x in values:
            probability = .15 * (x > 0) + .85 * probability
            if x > 0:
                size = x if size is None else .2*x + .8*size
        return [probability * (size or 0.)] * horizon
    if method == "adaptive_weekday":
        # Ước lượng nhịp tuần với co rút về mức chung khi ít quan sát.
        recent = values[-56:]
        cap = sorted(recent)[int(.95*(len(recent)-1))]
        clipped = [min(x,cap) for x in recent]
        level = mean(clipped[-14:])
        prev = mean(clipped[-28:-14] or clipped[-14:])
        trend = (level-prev)/14
        overall = mean(clipped)
        out=[]
        for i in range(horizon):
            group = [x for j,x in enumerate(clipped, n-len(clipped)) if j%7==(n+i)%7]
            shift = (mean(group)-overall)*len(group)/(len(group)+3) if group else 0.
            drift = sum(.85**k for k in range(1,i+2))*trend
            out.append(max(0., min(level+shift+drift, max(values)*2)))
        return out
    if method == "blend":
        # Trung vị của các hướng dự báo giúp giảm ảnh hưởng một phương án quá cực đoan.
        estimates = [predict(values,horizon,m) for m in ("recent_level","robust_weekday","adaptive_weekday","log_seasonal_ets","tsb")]
        return [median(p) for p in zip(*estimates)]
    if method == "robust_weekday":
        # Giới hạn ảnh hưởng đột biến trên tập huấn luyện, không sửa doanh số thật.
        recent = values[-35:]
        ordered = sorted(recent)
        cap = ordered[int(.90*(len(ordered)-1))]
        clipped = [min(x, cap) for x in recent]
        level = mean(clipped)
        out = []
        for i in range(horizon):
            group = [min(x,cap) for j,x in enumerate(values) if j>=n-35 and j%7==(n+i)%7]
            out.append(.7*median(group)+.3*level if group else level)
        return out
    seasonal = method == "log_seasonal_ets"
    # ETS có xu hướng tắt dần. Thang log giúp ngày bán đột biến ít chi phối.
    seq = [log1p(x) for x in values] if seasonal else list(values)
    level = mean(seq[:7])
    trend = (mean(seq[7:14])-level)/7 if n>=14 else 0.
    seas = [x-level for x in seq[:7]] if seasonal else [0.]*7
    for i,x in enumerate(seq[7:],7):
        j = i%7
        prior = level
        level = .3*(x-seas[j])+.7*(level+.85*trend)
        trend = .10*(level-prior)+.90*.85*trend
        if seasonal:
            seas[j] = .25*(x-level)+.75*seas[j]
    out=[]
    for i in range(1,horizon+1):
        value=level+sum(.85**k for k in range(1,i+1))*trend+seas[(n+i-1)%7]
        # Giữ dự báo không âm và không ngoại suy vượt mức bất thường thiếu căn cứ.
        if seasonal:
            value=expm1(min(value,log1p(max(values)*2)))
        out.append(max(0.,min(value,max(values)*2)))
    return out


def scores(actual, predicted):
    errors=[abs(a-p) for a,p in zip(actual,predicted)]
    pct=[100*e/a for a,e in zip(actual,errors) if a>0]
    return {"mae":round(mean(errors),4), "mape":round(mean(pct),2) if pct else None,
            "wape":round(100*sum(errors)/sum(actual),2) if sum(actual)>0 else None,
            "backtest_rows":len(actual),"mape_observations":len(pct),
            "mape_zero_actual_policy":"MAPE chỉ tính ngày thực tế lớn hơn 0; MAE và WAPE tính toàn bộ ngày."}


def forecast_from_history(series, horizon, intermittent=False, forecast_start=None):
    dates=sorted(series)
    values=[max(0.,float(series[d])) for d in dates]
    observations=sum(x>0 for x in values)
    required=8 if intermittent else 28
    if len(values)<28 or observations<required:
        return {"status":"insufficient_history","observations":observations,
                "calendar_days":len(values),"required_observations":required,
                "message":f"Cần ít nhất 28 ngày lịch sử và {required} ngày có phát sinh bán hàng."}
    # Không biến những ngày chưa có dữ liệu thành doanh thu 0. Ngoại suy qua
    # khoảng trống ngắn, rồi trả về đúng các ngày trong kỳ dự báo thực tế.
    origin = dates[-1] + timedelta(days=1)
    gap = max(0, (forecast_start - origin).days) if forecast_start is not None else 0
    if gap > 30:
        return {"status":"insufficient_history","observations":observations,
                "calendar_days":len(values),"history_gap_days":gap,
                "message":"Lịch sử bán hàng đã cách hiện tại hơn 30 ngày. Hãy cập nhật dữ liệu mới trước khi dự báo."}
    n=len(values)
    cut=n-ceil(n*.2)
    # 20% cuối chỉ dùng đánh giá. Chọn mô hình bằng các cửa sổ tuần trên phần trước đó.
    train=values[:cut]
    # Ưu tiên cửa sổ đúng thời hạn yêu cầu thay vì luôn chọn bằng dự báo 7 ngày.
    origins=list(range(max(14,cut-56),cut-horizon+1, max(1,horizon//2)))
    if not origins:
        origins=[14] if cut>14 else [max(7,cut-1)]
    residuals={}
    aggregate_errors={}
    candidates={}
    for method in METHODS:
        actual=[]; estimated=[]; totals=[]
        for start in origins:
            length=min(horizon,cut-start)
            if length<1: continue
            actual.extend(train[start:start+length])
            batch = predict(train[:start],length,method)
            estimated.extend(batch)
            totals.append(abs(sum(train[start:start+length])-sum(batch))/length)
        if actual:
            candidates[method]=scores(actual,estimated)
            residuals[method]=sorted(abs(a-p) for a,p in zip(actual,estimated))
            aggregate_errors[method]=mean(totals)
    baseline=candidates["weekday_mean_baseline"]
    # Cân bằng lỗi tuyệt đối và tương đối; chuẩn hóa theo mô hình cũ trên tập chọn.
    # Không chọn dựa trên tập kiểm thử cuối, kể cả khi một mô hình khác tình cờ tốt hơn.
    def rank(method):
        m=candidates[method]
        mae=m["mae"]/max(baseline["mae"],1e-9)
        relative=(m["mape"]/max(baseline["mape"],1e-9)
                  if m["mape"] is not None and baseline["mape"] is not None else mae)
        aggregate = aggregate_errors[method]/max(aggregate_errors["weekday_mean_baseline"],1e-9)
        # Doanh số thấp dễ làm MAPE tăng đột biến; vẫn báo cáo MAPE đầy đủ.
        return .65*mae+.15*relative+.20*aggregate
    selected=min(candidates,key=rank)
    actual=values[cut:]
    # Đánh giá theo các khối đúng thời hạn; sau mỗi khối mới bổ sung số đã xảy ra.
    old=[]; estimate=[]
    for start in range(cut,n,horizon):
        length=min(horizon,n-start)
        old.extend(predict(values[:start],length,"weekday_mean_baseline"))
        estimate.extend(predict(values[:start],length,selected))
    metrics=scores(actual,estimate)
    baseline_metrics=scores(actual,old)
    predictions=predict(values,horizon+gap,selected)[gap:]
    errors=residuals[selected]
    # Dải tham khảo từ phân vị sai số 80% ở tập chọn, không phải bảo đảm xác suất tương lai.
    radius=errors[min(len(errors)-1,ceil(.8*len(errors))-1)]
    return {"status":"ok","observations":observations,"calendar_days":n,
            "horizon_days":horizon, "history_gap_days":gap, "interval_basis":"Dải tham khảo từ sai số lịch sử, mở rộng khi dự báo xa; không bảo đảm mức bao phủ.",
            "interval_radius":round(radius,3),
            "method":selected,"method_label":METHODS[selected],
            "metrics":metrics,"baseline_metrics":baseline_metrics,
            "validation_models":[{"method":k,"label":METHODS[k],**v,"selected":k==selected} for k,v in sorted(candidates.items(),key=lambda kv:rank(kv[0]))],
            "validation_origins":len(origins), "full_horizon_holdout": len(actual)>=horizon,
            "backtest":[{"date":d.isoformat(),"actual":a,"predicted":round(p,3),"baseline":round(b,3)} for d,a,p,b in zip(dates[cut:],actual,estimate,old)],
            "predictions":[{"date":(origin+timedelta(days=gap+i)).isoformat(),"predicted":round(p,3),"lower":round(max(0.,p-radius*sqrt(1+(gap+i)/max(7,horizon))),3),"upper":round(p+radius*sqrt(1+(gap+i)/max(7,horizon)),3)} for i,p in enumerate(predictions)],
            "reliability":"review" if len(actual)<horizon or horizon>=30 or gap > 0 or metrics["wape"] is None or metrics["wape"]>=50 or (metrics["mape"] or 0)>=100 or observations<28 else "usable"}
