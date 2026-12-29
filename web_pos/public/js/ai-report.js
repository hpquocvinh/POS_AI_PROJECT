// Điều phối bộ lọc, phản hồi dịch vụ phân tích, biểu đồ và xuất báo cáo.
document.addEventListener('DOMContentLoaded', () => {
    const {base, branchId, branchLabel, mode, canCreate} = window.SMART_AI_REPORT;
    const button = document.getElementById('btn-run-ai');
    const $ = id => document.getElementById(id);
    const range = $('ai-range');
    let reportData = {};
    let running = false;
    let completedContext = null;
    const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    const number = value => value==null?'—':Number(value || 0).toLocaleString('vi-VN', {maximumFractionDigits: 3});
    const money = value => value==null?'—':Number(value || 0).toLocaleString('vi-VN',{maximumFractionDigits:0})+' đ';
    const dateLabel = value => /^\d{4}-\d{2}-\d{2}$/.test(String(value)) ? String(value).split('-').reverse().join('/') : String(value || '');
    const channel = v => ({dine_in:'Tại chỗ',takeaway:'Mang về',grab:'GrabFood',shopee:'ShopeeFood'})[v] || v;
    const statusLabel = v => ({ok:'Đã dự báo',insufficient_history:'Chưa đủ lịch sử',insufficient_data:'Chưa đủ dữ liệu'})[v] || v;
    const menuLabel = v => ({star:'Ngôi sao (Star)',plow_horse:'Món chủ lực (Plowhorse)',puzzle:'Tiềm năng (Puzzle)',dog:'Kém hiệu quả (Dog)',cost_data_unavailable:'Thiếu giá vốn'})[v] || v;
    // Gọi PHP proxy thay vì gọi trực tiếp dịch vụ Python hoặc lộ khóa API.
    async function api(path) {
        const params = new URLSearchParams({branch_id:String(branchId), days:String(range?.value || 90), horizon:String($('ai-horizon')?.value || 7), history_days:String(range?.value || 90)});
        const response = await fetch(`${base}/ai/${path}?${params.toString()}`, {headers:{'Accept':'application/json'}});
        const payload = await response.json();
        if (!response.ok || !payload.success) throw new Error(payload.message || payload.data?.detail || 'Dịch vụ AI chưa sẵn sàng.');
        return payload.data;
    }
    function empty(id, message) { if ($(id)) $(id).innerHTML = `<div class="text-muted small">${esc(message)}</div>`; }
    const charts={};
    function draw(id,opts) {
        const el=$(id); if(!el)return;
        if(charts[id]) {try{charts[id].destroy();}catch(_){} delete charts[id];}
        el.innerHTML='';
        if(!opts || typeof ApexCharts==='undefined') {el.textContent='Xem bảng số liệu bên dưới.';return;}
        try {const chart=new ApexCharts(el,opts);charts[id]=chart;Promise.resolve(chart.render()).catch(()=>{el.textContent='Xem bảng số liệu bên dưới.';});} catch (_) {el.textContent='Xem bảng số liệu bên dưới.';}
    }
    const percent=v=>v==null?'—':number(v)+'%';
    const totalUnits=x=>(x.predictions||[]).reduce((n,p)=>n+Number(p.predicted),0);
    const stat=(label,val,sub='')=>'<div class="r3-ai-stat"><span>'+esc(label)+'</span><strong>'+esc(val)+'</strong><small>'+esc(sub)+'</small></div>';
    function renderMatrix(data) {
        const matrix=$('ai-menu-matrix'); if(!matrix)return;
        const groups=[['puzzle','Tiềm năng','Tăng giới thiệu món có lãi tốt'],['star','Ngôi sao','Giữ chất lượng và ưu tiên bán'],['dog','Kém hiệu quả','Rà soát danh mục'],['plow_horse','Món chủ lực','Kiểm tra giá vốn, giá bán']];
        const rows=data.menu_engineering||[];
        matrix.innerHTML=groups.map(([key,label,action])=>{
            const items=rows.filter(x=>x.menu_category===key);
            return '<div class="r4-quadrant '+key+'"><h6>'+label+' · '+items.length+'</h6><small>'+action+'</small><ul>'+items.map(x=>'<li>'+esc(x.product_name)+' · '+esc(number(x.quantity))+' phần</li>').join('')+'</ul>'+(items.length?'':'<small>Chưa có món trong nhóm.</small>')+'</div>';
        }).join('');
        const missing=rows.filter(x=>x.menu_category==='cost_data_unavailable');
        if(missing.length)matrix.insertAdjacentHTML('beforeend','<div class="r3-ai-notice warn">Chưa có giá vốn: '+esc(missing.map(x=>x.product_name).join(', '))+'</div>');
    }
    async function runTrends() {
        empty('ai-anomalies','Đang phân tích…');empty('ai-top-summary','Đang phân tích…');
        empty('ai-menu-matrix','Đang phân tích…');draw('ai-hours-chart',null);
        $('ai-peak-hours').textContent = 'Đang tải dữ liệu...'; $('ai-channels').textContent = 'Đang tải dữ liệu...'; $('ai-products').innerHTML = '<tr><td colspan="4" class="text-muted">Đang tải dữ liệu...</td></tr>'; $('ai-combos').textContent = 'Đang tải dữ liệu...';
        const data = await api('trends');
        reportData.trends = data;
        if (data.status !== 'ok') { empty('ai-anomalies','Chưa có dữ liệu.');empty('ai-top-summary','Chưa có dữ liệu.'); $('ai-status').textContent = data.message || 'Chưa đủ dữ liệu'; empty('ai-peak-hours', data.message || 'Chưa có dữ liệu'); empty('ai-channels', data.message || 'Chưa có dữ liệu'); $('ai-products').innerHTML = '<tr><td colspan="4" class="text-muted">Chưa có dữ liệu.</td></tr>'; empty('ai-combos', data.message || 'Chưa có dữ liệu'); renderTrendsChart(data); return; }
        $('ai-status').textContent = 'Phân tích hoàn tất'; $('ai-observations').textContent = number(data.orders);
        $('ai-secondary').textContent = `${number(data.cancellation?.rate_percent)}%`;
        $('ai-peak-hours').innerHTML = (data.peak_hours || []).map(x => `<div class="d-flex justify-content-between border-bottom py-2"><span>${esc(String(x.hour).padStart(2,'0'))}:00</span><strong>${number(x.orders)} đơn</strong></div>`).join('') || '<span class="text-muted">Chưa có dữ liệu.</span>';
        $('ai-channels').innerHTML = (data.sales_channels || []).map(x => `<div class="d-flex justify-content-between border-bottom py-2"><span>${esc(channel(x.order_type))}</span><strong>${number(x.order_count)} đơn</strong></div>`).join('') || '<span class="text-muted">Chưa có dữ liệu.</span>';
        const menu = Object.fromEntries((data.menu_engineering || []).map(x => [x.product_id, x]));
        $('ai-products').innerHTML = (data.menu_engineering || data.top_products || []).map(x => { const m=menu[x.product_id] || {}; return `<tr><td>${esc(x.product_name)}</td><td class="text-end">${number(x.quantity)}</td><td>${esc(menuLabel(m.menu_category) || 'Chưa phân loại')}</td><td class="text-end">${m.gross_margin_per_unit == null ? '—' : money(m.gross_margin_per_unit)}</td></tr>`; }).join('') || '<tr><td colspan="4" class="text-muted">Chưa có dữ liệu.</td></tr>';
        renderTrendsChart(data);renderMatrix(data);
        const an=data.sales_anomalies||{};
        const anEl=$('ai-anomalies');
        if(anEl){anEl.innerHTML=an.status==='ok'
          ? '<div class="r5-ai-insight"><strong>'+esc(number(an.alert_count))+' ngày cần xem lại</strong> · '+esc(number(an.evaluated_days))+' ngày có đủ cơ sở so sánh</div>'+
            ((an.alerts||[]).length?'<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Ngày</th><th>Thực tế</th><th>Thông thường</th><th>Chênh lệch</th></tr></thead><tbody>'+an.alerts.map(x=>'<tr><td>'+esc(dateLabel(x.date))+'</td><td>'+esc(money(x.actual))+'</td><td>'+esc(money(x.typical))+'</td><td class="'+(x.direction==='down'?'text-danger':'text-success')+'">'+esc(percent(x.deviation_percent))+'</td></tr>').join('')+'</tbody></table></div>':'<p>Chưa có ngày vượt ngưỡng cảnh báo.</p>')
          : '<p class="text-muted">Chưa đủ lịch sử bán cùng thứ để đánh giá.</p>';}
        const topSummary=$('ai-top-summary'),top=data.top_products||[];
        if(topSummary&&top.length)topSummary.innerHTML='<div class="r5-ai-insight"><strong>'+esc(top[0].product_name)+'</strong><div>Đứng đầu theo số lượng: '+esc(number(top[0].quantity))+' phần</div><div class="small text-muted">Tổng số phần của '+top.length+' món hiển thị: '+esc(number(top.reduce((sum,x)=>sum+Number(x.quantity||0),0)))+'</div></div>';

        const hours=data.peak_hours||[];
        draw('ai-hours-chart',hours.length?{chart:{type:'bar',height:230,toolbar:{show:false}},series:[{name:'Đơn',data:hours.map(x=>x.orders)}],xaxis:{categories:hours.map(x=>x.hour+'h')},colors:['#6366f1'],plotOptions:{bar:{borderRadius:5}},dataLabels:{enabled:true}}:null);
        let basket;
        try { basket = await api('marketBasket'); }
        catch (error) { empty('ai-combos',error.message); $('ai-status').textContent='Xu hướng hoàn tất · Gợi ý combo: lỗi'; return; }
        reportData.marketBasket = basket;
        const confirmed=basket.status==='ok' && (basket.suggestions||[]).length>0;
        $('ai-combos').innerHTML=confirmed?basket.suggestions.map(x=>SmartBusinessAI.comboCard(x,base,canCreate,true)).join(''):'<div class="r3-ai-notice warn">'+esc(basket.message||'Chưa có cặp món đạt ngưỡng.')+'</div>';
        if((basket.observed_pairs||[]).some(x=>!x.recommended)) $('ai-combos').insertAdjacentHTML('beforeend','<details class="r4-details"><summary>Cặp mua chung tham khảo — chưa phải đề xuất</summary>'+basket.observed_pairs.filter(x=>!x.recommended).map(x=>SmartBusinessAI.comboCard(x,base,false,false)).join('')+'</details>');
        if(basket.thresholds) $('ai-combos').insertAdjacentHTML('beforeend','<div class="r3-ai-notice">Đơn phân tích: '+esc(number(basket.transactions))+' · Support ≥ '+esc(percent(basket.thresholds.min_support*100))+' · Confidence ≥ '+esc(percent(basket.thresholds.min_confidence*100))+' · Lift '+esc(basket.thresholds.lift)+'</div>');
    }
    function renderQuality(revenue) {
        const q=$('ai-quality-summary'), box=$('ai-model-comparison');
        if(!q||!box)return;
        if(revenue.status!=='ok'){q.textContent='Chưa đủ dữ liệu đánh giá.';box.textContent='Chưa có kết quả';draw('ai-backtest-chart',null);return;}
        const m=revenue.metrics||{}, old=revenue.baseline_metrics||{}, rows=revenue.backtest||[];
        q.innerHTML='<div class="r3-ai-grid">'+stat('Sai lệch trung bình',money(m.mae),'MAE')+stat('Sai lệch theo ngày',percent(m.mape),'MAPE')+stat('Sai lệch tổng hợp',percent(m.wape),'WAPE')+stat('Ngày đối chiếu',number(m.backtest_rows))+'</div>';
        const warning=revenue.reliability==='review'||Number(m.mape)>=100;
        q.insertAdjacentHTML('beforeend','<div class="r3-ai-notice '+(warning?'warn':'good')+'">'+(warning?'Sai số còn cao: nên dùng để tham khảo và đối chiếu trước khi nhập hàng.':'Sai số trên dữ liệu kiểm thử; tiếp tục theo dõi khi có giao dịch mới.')+'</div>');
        box.innerHTML='<div class="r3-ai-notice">Mô hình được chọn: <strong>'+esc(revenue.method_label||revenue.method)+'</strong>. Đã đối chiếu '+esc(number(m.backtest_rows))+' ngày cuối lịch sử chưa dùng để chọn phương pháp.</div>'+
          '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Phương pháp</th><th>MAE</th><th>MAPE</th><th>WAPE</th></tr></thead><tbody><tr><td>Mô hình hiện tại</td><td>'+esc(money(m.mae))+'</td><td>'+esc(percent(m.mape))+'</td><td>'+esc(percent(m.wape))+'</td></tr><tr><td>Trung bình theo thứ (đối chứng)</td><td>'+esc(money(old.mae))+'</td><td>'+esc(percent(old.mape))+'</td><td>'+esc(percent(old.wape))+'</td></tr></tbody></table></div>'+
          '<details class="r4-details"><summary>Kết quả từng phương pháp trên tập chọn mô hình</summary><div class="small text-muted mb-2">Các lượt dự báo theo thời hạn yêu cầu trên phần lịch sử trước tập đối chiếu cuối; không dùng số liệu tương lai để huấn luyện.</div><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Mô hình</th><th>MAE</th><th>MAPE</th><th>WAPE</th></tr></thead><tbody>'+ (revenue.validation_models||[]).map(x=>'<tr><td>'+esc(x.label)+(x.selected?' <span class="badge bg-primary">Được chọn</span>':'')+'</td><td>'+esc(money(x.mae))+'</td><td>'+esc(percent(x.mape))+'</td><td>'+esc(percent(x.wape))+'</td></tr>').join('')+'</tbody></table></div></details>'+
          '<details class="r4-details"><summary>So sánh từng ngày kiểm thử</summary><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Ngày</th><th>Thực tế</th><th>Dự báo hiện tại</th><th>Dự báo đối chứng</th></tr></thead><tbody>'+rows.map(x=>'<tr><td>'+esc(dateLabel(x.date))+'</td><td>'+esc(money(x.actual))+'</td><td>'+esc(money(x.predicted))+'</td><td>'+esc(money(x.baseline))+'</td></tr>').join('')+'</tbody></table></div></details>';
        draw('ai-backtest-chart',rows.length?{chart:{type:'line',height:300,toolbar:{show:false}},series:[{name:'Thực tế',data:rows.map(x=>x.actual)},{name:'Dự báo hiện tại',data:rows.map(x=>x.predicted)},{name:'Dự báo đối chứng',data:rows.map(x=>x.baseline)}],xaxis:{categories:rows.map(x=>dateLabel(x.date).slice(0,5)),labels:{rotate:0,hideOverlappingLabels:true}},colors:['#0d9488','#4f46e5','#94a3b8'],stroke:{curve:'straight',width:[3,3,2],dashArray:[0,0,5]},yaxis:{min:0,labels:{formatter:money}},tooltip:{y:{formatter:money}}}:null);
    }
    // Hai dự báo có trạng thái độc lập; giữ kết quả doanh thu khi phần nguyên liệu lỗi.
    async function runForecast() {
        ['ai-quality-summary','ai-model-comparison','ai-stock-priority','ai-expiry-risk'].forEach(id=>empty(id,'Đang phân tích…'));draw('ai-backtest-chart',null);draw('ai-demand-chart',null);
        $('ai-revenue').textContent = 'Đang tải dữ liệu...'; $('ai-demand-products').innerHTML = '<tr><td colspan="7" class="text-muted">Đang tải dữ liệu...</td></tr>'; $('ai-reorder').innerHTML = '<tr><td colspan="7" class="text-muted">Đang tải dữ liệu...</td></tr>'; $('ai-limitations').textContent = 'Đang tải dữ liệu...'; $('ai-stock-summary').textContent = 'Đang tính nhu cầu…';
        try {
            const revenue = await api('forecastRevenue');
            if(revenue.status==='ok') validatedDays(revenue);
            reportData.revenue = revenue;
            $('ai-observations').textContent = number(revenue.observations);
            $('ai-secondary').textContent = `${$('ai-horizon')?.value || 7} ngày`;
            if (revenue.status !== 'ok') {
                $('ai-status').textContent = 'Doanh thu: chưa đủ dữ liệu';
                empty('ai-revenue', revenue.message || 'Chưa đủ dữ liệu lịch sử để dự báo.');
            } else {
                $('ai-status').textContent = 'Doanh thu: đã dự báo';
                const metricParts = [];
                if (revenue.metrics?.mae != null) metricParts.push(`Sai số tuyệt đối trung bình (MAE): ${money(revenue.metrics.mae)}`);
                if (revenue.metrics?.mape != null) metricParts.push(`Sai số phần trăm tuyệt đối trung bình (MAPE): ${number(revenue.metrics.mape)}%`);
                const windowInfo = revenue.date_from && revenue.date_to_exclusive ? ' · Bắt đầu: '+dateLabel(revenue.date_from)+' · Đến trước: '+dateLabel(revenue.date_to_exclusive) : '';
                const method = revenue.method_label || 'Trung bình theo thứ trong tuần';
                const predictions=validatedDays(revenue);
                const sum=predictions.reduce((total,x)=>total+Number(x.predicted),0);
                const peak=Math.max(...predictions.map(x=>Number(x.predicted)));
                const peakDays=predictions.filter(x=>Number(x.predicted)===peak);
                const revenueSummary='<div class="r3-ai-grid">'+stat('Tổng doanh thu dự báo · '+predictions.length+' ngày',money(sum))+stat('Ngày bán cao nhất',peakDays.map(x=>dateLabel(x.date)).join(', '),money(peak))+'</div>';
                const freshness=Number(revenue.history_gap_days)>0?'<div class="r3-ai-notice warn">Lịch sử bán hàng thiếu '+esc(number(revenue.history_gap_days))+' ngày gần nhất. Dự báo đã dời đến ngày hiện tại, cần đối chiếu.</div>':'';
                const reliability=(revenue.reliability==='review'||Number(revenue.metrics?.mape)>=100)?'<div class="r3-ai-notice warn">Biến động còn lớn. Hãy xem dải tham khảo và đối chiếu trước khi quyết định nhập hàng.</div>':'';
                const explanations={weekday_mean_baseline:'Lấy doanh thu các ngày cùng thứ để tính mức bán dự kiến.',seasonal_naive:'Dùng mức bán của tuần gần nhất làm cơ sở.',recent_level:'Các ngày mới hơn có ảnh hưởng lớn hơn tới mức bán dự kiến.',robust_weekday:'Kết hợp mức bán theo thứ và mặt bằng gần đây; hạn chế ảnh hưởng ngày đột biến.',damped_ets:'Theo dõi mức bán và xu hướng gần đây, giảm dần tác động của xu hướng khi dự báo xa.',log_seasonal_ets:'Theo dõi nhịp bán theo tuần, giảm ảnh hưởng doanh thu tăng đột biến.',croston_sba:'Tách lượng bán và khoảng cách giữa các lần phát sinh.',tsb:'Kết hợp khả năng có giao dịch với lượng bán khi có giao dịch.',adaptive_weekday:'Cân bằng nhịp bán theo thứ, mức bán hai tuần gần đây và xu hướng giảm dần.',blend:'Kết hợp nhiều cách ước lượng bằng trung vị để hạn chế dự báo quá cực đoan.'};
                $('ai-revenue').innerHTML=revenueSummary+freshness+reliability+'<div class="r5-ai-insight"><strong>'+esc(method)+'</strong><p class="mb-1">'+esc(explanations[revenue.method]||'Đối chiếu nhiều cách tính trên lịch sử bán hàng.')+'</p><small>Hệ thống chọn cách tính có sai lệch tổng hợp thấp hơn trên các giai đoạn lịch sử dùng để lựa chọn. '+esc(windowInfo)+'</small></div>'+
                    '<div class="forecast-days"><div class="forecast-day-head"><span>Ngày</span><span>Dự báo</span><span>Dải tham khảo</span></div>'+predictions.map(x=>'<div class="forecast-day"><span>'+esc(dateLabel(x.date))+'</span><strong>'+money(x.predicted)+'</strong><small>'+money(x.lower)+' – '+money(x.upper)+'</small></div>').join('')+'</div><p class="small text-muted mt-2">Dải tham khảo từ sai lệch lịch sử; không bảo đảm doanh thu sẽ nằm trong dải.</p>';

            }
            renderForecastChart(revenue);renderQuality(revenue);
        } catch (error) {
            $('ai-observations').textContent = '—';
            $('ai-secondary').textContent = '—';
            $('ai-status').textContent = 'Doanh thu: không thể phân tích';
            empty('ai-revenue', error.message);
            renderForecastChart({status:'error'});renderQuality({status:'error'});
        }
        let demand;
        try { demand = await api('forecastDemand'); }
        catch (error) {
            $('ai-demand-products').innerHTML = `<tr><td colspan="7" class="text-danger">${esc(error.message)}</td></tr>`;
            $('ai-reorder').innerHTML = '<tr><td colspan="7" class="text-muted">Không có kết quả dự báo nguyên liệu.</td></tr>';
            $('ai-limitations').textContent = error.message; $('ai-stock-summary').textContent='Chưa có kết quả để xác định cần nhập hay không.';
            $('ai-status').textContent += ' · Nguyên liệu: lỗi';
            return;
        }
        reportData.demand = demand;
        const products=demand.product_forecasts||[];
        $('ai-demand-products').innerHTML = products.map(x => `<tr><td>${esc(x.product_name)}</td><td>${esc(x.branch_name)}</td><td>${esc(statusLabel(x.status))}${x.reliability==='review'?' <span class="badge bg-warning-subtle text-warning-emphasis">Đối chiếu</span>':''}</td><td class="text-end">${x.status==='ok'?number(totalUnits(x)):'—'}</td><td class="text-end">${number(x.metrics?.mae)}</td><td class="text-end">${percent(x.metrics?.mape)}</td><td class="text-end">${percent(x.metrics?.wape)}</td></tr>`).join('')||'<tr><td colspan="7">Chưa có dữ liệu.</td></tr>';
        const predicted=products.filter(x=>x.status==='ok').sort((a,b)=>totalUnits(b)-totalUnits(a)).slice(0,8);
        draw('ai-demand-chart',predicted.length?{chart:{type:'bar',height:270,toolbar:{show:false}},series:[{name:'Phần quy đổi',data:predicted.map(x=>Math.round(totalUnits(x)*100)/100)}],xaxis:{categories:predicted.map(x=>x.product_name+' · '+x.branch_name)},plotOptions:{bar:{horizontal:true,borderRadius:4}},colors:['#0d9488'],dataLabels:{enabled:true}}:null);
        const reorderRows=[...(demand.ingredient_reorder_suggestions||[])].sort((a,b)=>Number(b.suggested_reorder>0)-Number(a.suggested_reorder>0));
        const needs=reorderRows.filter(x=>x.suggested_reorder>0), zero=reorderRows.filter(x=>x.suggested_reorder===0), uncertain=reorderRows.filter(x=>x.requires_review||x.suggested_reorder==null);
        $('ai-stock-summary').innerHTML='<div class="r3-ai-grid">'+stat('Mục cần nhập',number(needs.length))+stat('Mục chưa cần nhập',number(zero.length))+stat('Mục cần đối chiếu',number(uncertain.length),'Có thể trùng nhóm cần nhập')+stat('Món đã dự báo',number(products.filter(x=>x.status==='ok').length)+' / '+number(products.length),'Món có giao dịch trong kỳ')+'</div><div class="r3-ai-notice">Tồn được tính theo ngày sử dụng, ưu tiên lô gần hết hạn; dự phòng theo mức tồn tối thiểu đã thiết lập.</div>';
        if(!reorderRows.length||products.some(x=>x.status!=='ok')||(demand.missing_bom_products||[]).length) $('ai-stock-summary').insertAdjacentHTML('beforeend','<div class="r3-ai-notice warn">Chưa bao phủ toàn bộ thực đơn. Các món thiếu lịch sử hoặc định mức cần kiểm tra riêng.</div>');
        if(Number(demand.history_gap_days)>0) $('ai-stock-summary').insertAdjacentHTML('beforeend','<div class="r3-ai-notice warn">'+esc(demand.history_message || 'Lịch sử chưa được cập nhật đến ngày gần nhất. Hãy đối chiếu trước khi nhập hàng.')+'</div>');
        if(demand.status!=='ok'&&demand.message) $('ai-stock-summary').insertAdjacentHTML('beforeend','<div class="r3-ai-notice warn">'+esc(demand.message)+'</div>');
        const exp=$('ai-expiry-risk');
        if(exp){
          const atRisk=reorderRows.filter(x=>Number(x.expired_unused)>0);
          exp.innerHTML='<div class="r5-ai-insight"><strong>'+esc(number(atRisk.length))+' mục có rủi ro hạn dùng</strong><div class="small">Lượng dự kiến không dùng kịp trước khi hết hạn. Kiểm tra từng lô trước khi nhập thêm.</div>'+atRisk.slice(0,5).map(x=>'<div class="d-flex justify-content-between gap-2 mt-2"><span>'+esc(x.ingredient_name)+' · '+esc(x.branch_name)+'</span><strong>'+esc(number(x.expired_unused)+' '+x.unit)+'</strong></div>').join('')+'</div>';
        }
        $('ai-stock-priority').innerHTML=needs.length?needs.map(x=>`<article><div class="fw-semibold">${esc(x.ingredient_name)}</div><small class="text-muted">${esc(x.branch_name)}</small><strong class="my-2">Nhập ${esc(number(x.suggested_reorder)+' '+x.unit)}</strong><div class="small">Nhu cầu ${esc(number(x.forecast_demand)+' '+x.unit)} · Dự phòng ${esc(number(x.safety_stock)+' '+x.unit)}</div><div class="small">Lô có thể hết hạn trước khi dùng: ${esc(number(x.expired_unused)+' '+x.unit)}</div>${x.requires_review?'<div class="small text-warning-emphasis mt-1">Cần đối chiếu trước khi nhập</div>':''}<a class="btn btn-sm btn-outline-primary mt-2" href="${esc(base)}/product?tab=ingredients">Kiểm tra kho</a></article>`).join(''):'<div class="r3-ai-notice">Không có mục cần nhập bổ sung trong kết quả xác định hiện tại. Xem các mục chưa xác định và cảnh báo.</div>';
        $('ai-reorder').innerHTML=reorderRows.map(x=>{const state=SmartBusinessAI.stockState(x);return `<tr><td>${esc(x.ingredient_name)}</td><td>${esc(x.branch_name)}</td><td class="text-end">${esc(number(x.forecast_demand)+' '+x.unit)}</td><td class="text-end">${esc(number(x.usable_stock_excluding_near_expiry)+' '+x.unit)}</td><td class="text-end">${esc(number(x.safety_stock)+' '+x.unit)}</td><td class="text-end fw-bold ${x.suggested_reorder>0?'text-danger':''}">${x.suggested_reorder==null?'—':esc(number(x.suggested_reorder)+' '+x.unit)}</td><td><span class="badge bg-${state.tone}-subtle text-${state.tone}-emphasis">${state.label}</span>${x.review_reason?`<div class="small text-muted mt-1">${esc(x.review_reason)}</div>`:""}</td></tr>`;}).join('')||'<tr><td colspan="7">Chưa có đề xuất nhập.</td></tr>';
        const notes = [...(demand.limitations || []).map(x => String(x).replace('Combo được bung theo product_combo_items; BOM size L dùng hệ số 1.3 tương tự luồng POS.', 'Với sản phẩm combo, hệ thống tính nhu cầu nguyên liệu theo các món thành phần và quy đổi kích cỡ lớn theo định mức bán hàng.').replace('Dự báo sử dụng đường cơ sở trung bình theo thứ trong tuần; cần đối chiếu MAE/MAPE trước khi dùng cho quyết định nhập hàng.', 'Dự báo tham khảo mức bán trung bình của từng thứ trong tuần; nên theo dõi sai số trước khi quyết định nhập hàng.')), ...(demand.missing_bom_products || []).map(x => `Sản phẩm chưa khai báo định mức nguyên liệu: ${x.product_name}`)];
        $('ai-limitations').innerHTML = notes.map(x => `<div class="mb-1">• ${esc(x)}</div>`).join('') || 'Không có ghi chú.';
        $('ai-status').textContent += demand.status === 'ok' ? ' · Nguyên liệu: đã dự báo' : ' · Nguyên liệu: chưa đủ dữ liệu';
    }
    function renderTrendsChart(data) {
        const el = $('ai-trends-chart');
        if (!el) return;
        if (window.aiTrendsChart) window.aiTrendsChart.destroy();
        if (data.status !== 'ok') { el.innerHTML = '<div class="text-muted small py-4">Không có dữ liệu phù hợp với bộ lọc hiện tại.</div>'; renderChannelChart([]); return; }
        if (typeof ApexCharts === 'undefined') return;
        const products = (data.top_products || []).slice(0, 8);
        const hours = (data.peak_hours || []).slice().sort((a,b)=>a.hour-b.hour);
        el.innerHTML = '';
        window.aiTrendsChart = new ApexCharts(el, {chart:{type:'bar',height:320,toolbar:{show:true}},series:[{name:'Số lượng bán',data:products.map(x=>Number(x.quantity||0))}],xaxis:{categories:products.map(x=>x.product_name)},plotOptions:{bar:{horizontal:true}},dataLabels:{enabled:true},tooltip:{y:{formatter:v=>number(v)}}});
        window.aiTrendsChart.render();
        renderChannelChart(data.sales_channels || []);
    }
    function renderChannelChart(channels) {
        const el = $('ai-trends-channel-chart'); if (!el || typeof ApexCharts === 'undefined') return;
        if (window.aiTrendsChannelChart) window.aiTrendsChannelChart.destroy(); el.innerHTML = '';
        const rows = (channels || []).filter(x => Number(x.order_count) > 0);
        if (!rows.length) { el.innerHTML = '<div class="text-muted small py-4">Chưa có dữ liệu kênh bán hàng.</div>'; return; }
        window.aiTrendsChannelChart = new ApexCharts(el,{chart:{type:'donut',height:280},labels:rows.map(x=>channel(x.order_type) || 'Khác'),series:rows.map(x=>Number(x.order_count)),legend:{position:'bottom'},dataLabels:{enabled:true},tooltip:{y:{formatter:v=>number(v)+' đơn'}}}); window.aiTrendsChannelChart.render();
    }
    // Tất cả nơi hiển thị và xuất báo cáo dùng cùng mảng ngày trả về.
    function validatedDays(data) {
        const rows=(data.predictions||[]).slice().sort((a,b)=>String(a.date).localeCompare(String(b.date)));
        const expected=Number($('ai-horizon')?.value||7);
        if(rows.length!==expected || new Set(rows.map(x=>x.date)).size!==expected ||
            rows.some(x=>!/^\d{4}-\d{2}-\d{2}$/.test(x.date) || !Number.isFinite(Number(x.predicted)))) {
            throw new Error('Số ngày dự báo chưa khớp thời hạn đã chọn. Vui lòng chạy lại phân tích.');
        }
        return rows;
    }
    function renderForecastChart(data) {
        if(data.status!=='ok') { draw('ai-forecast-chart',null);draw('ai-revenue-pie-chart',null);return; }
        const rows=validatedDays(data), labels=rows.map(x=>dateLabel(x.date).slice(0,5));
        draw('ai-forecast-chart',{chart:{type:'bar',height:340,toolbar:{show:false},animations:{enabled:false},zoom:{enabled:false}},series:[{name:'Doanh thu dự báo',data:rows.map(x=>Number(x.predicted))}],xaxis:{type:'category',categories:labels,tickPlacement:'on',labels:{rotate:-45,rotateAlways:rows.length>7,hideOverlappingLabels:false,trim:false}},colors:['#4f46e5'],plotOptions:{bar:{borderRadius:4,columnWidth:'60%'}},dataLabels:{enabled:false},yaxis:{min:0,labels:{formatter:money}},tooltip:{x:{formatter:(_,o)=>dateLabel(rows[o.dataPointIndex].date)},y:{formatter:money}}});
        // Chia nhóm tối đa 7 ngày; biểu đồ cột và bảng vẫn chứa tất cả các ngày.
        const total=rows.reduce((n,x)=>n+Number(x.predicted),0);
        const shares=rows.length>7?Array.from({length:Math.ceil(rows.length/7)},(_,i)=>rows.slice(i*7,(i+1)*7)):rows.map(x=>[x]);
        const pieLabels=shares.map(g=>g.length===1?dateLabel(g[0].date):dateLabel(g[0].date).slice(0,5)+' – '+dateLabel(g[g.length-1].date).slice(0,5));
        draw('ai-revenue-pie-chart',total>0?{chart:{type:'donut',height:280,animations:{enabled:false}},labels:pieLabels,series:shares.map(g=>g.reduce((n,x)=>n+Number(x.predicted),0)),legend:{position:'bottom'},dataLabels:{enabled:true,formatter:v=>v.toFixed(1)+'%'},tooltip:{y:{formatter:money}}}:null);
        $('ai-share-title').textContent=rows.length>7?'Tỷ trọng doanh thu theo tuần':'Tỷ trọng doanh thu theo ngày';
    }
    // Chỉ xuất kết quả đã hoàn tất và đúng bộ lọc.
    function exportReport(kind) {
        if(running || !completedContext || !Object.keys(reportData).length) {
            showCustomAlert('Hãy hoàn tất phân tích trước khi xuất báo cáo.', 'Chưa có dữ liệu', 'warning');return;
        }
        SmartAIExport[kind](reportData,completedContext);
    }
    $('btn-ai-excel')?.addEventListener('click',()=>exportReport('excel'));
    $('btn-ai-pdf')?.addEventListener('click',()=>exportReport('pdf'));
    function updateReportMeta() { const meta=$('ai-report-meta'); if(meta) meta.textContent=` ${branchLabel} · ${mode==='trends'?'Khoảng phân tích':'Lịch sử đầu vào'}: ${range?.value || 90} ngày ${mode==='forecast'?'· Dự báo: '+($('ai-horizon')?.value || 7)+' ngày':''} · Cập nhật: ${new Date().toLocaleString('vi-VN')}`; }
    function changeFilter() {
        reportData={};completedContext=null;
        $('ai-status').textContent='Đang cập nhật theo bộ lọc mới';
        button.click();
    }
    range?.addEventListener('change',changeFilter);
    $('ai-horizon')?.addEventListener('change',changeFilter);
    button.addEventListener('click', async () => {
        if(running)return;
        running=true;completedContext=null;
        button.disabled=true;range.disabled=true;if($('ai-horizon'))$('ai-horizon').disabled=true;
        ['btn-ai-excel','btn-ai-pdf'].forEach(id=>$(id).disabled=true);
        reportData={};button.innerHTML='<i class="fa-solid fa-spinner fa-spin me-1"></i> Đang phân tích';
        $('ai-status').textContent='Đang kết nối dịch vụ AI…';
        updateReportMeta();
        try { if(mode==='trends')await runTrends();else await runForecast(); }
        catch(error) { $('ai-status').textContent='Không thể phân tích';empty(mode==='trends'?'ai-peak-hours':'ai-revenue',error.message); }
        finally {
            completedContext={mode,branchId,branchLabel,history:Number(range.value),horizon:mode==='forecast'?Number($('ai-horizon').value):null,at:new Date(),status:$('ai-status').textContent};
            running=false;button.disabled=false;range.disabled=false;if($('ai-horizon'))$('ai-horizon').disabled=false;
            ['btn-ai-excel','btn-ai-pdf'].forEach(id=>$(id).disabled=!Object.keys(reportData).length);
            button.innerHTML='<i class="fa-solid fa-rotate me-1"></i> Chạy lại';
        }
    });
});
