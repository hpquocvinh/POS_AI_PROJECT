(() => {
    'use strict';
    const {base,branch,canCreate}=window.smartDashboardAI;
    const $=id=>document.getElementById(id);
    const trendDays=()=>Number($('dash-ai-trends')?.value||7);
    const historyDays=()=>Number($('dash-ai-history')?.value||90);
    const horizon=()=>Number($('dash-ai-horizon')?.value||7);
    const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const num=v=>v==null||!Number.isFinite(Number(v))?'—':Number(v).toLocaleString('vi-VN',{maximumFractionDigits:3});
    const money=v=>v==null?'—':Number(v).toLocaleString('vi-VN',{maximumFractionDigits:0})+' đ';
    const percent=v=>v==null?'—':num(v)+'%';
    const date=v=>String(v||'').replace(/^(\d{4})-(\d{2})-(\d{2})$/,'$3/$2/$1');
    const channel=v=>({dine_in:'Tại chỗ',takeaway:'Mang về',grab:'GrabFood',shopee:'ShopeeFood'})[v]||v;
    const menu=v=>({star:'Ngôi sao (Star)',plow_horse:'Món chủ lực (Plowhorse)',puzzle:'Tiềm năng (Puzzle)',dog:'Kém hiệu quả (Dog)',cost_data_unavailable:'Thiếu giá vốn'})[v]||'Chưa phân loại';
    const label=x=>esc(x.branch_name||'Chi nhánh #'+x.branch_id);
    const note=(s,type='')=>'<div class="r3-ai-notice '+type+'">'+esc(s)+'</div>';
    const stat=(name,value,sub='')=>'<div class="r3-ai-stat"><span>'+esc(name)+'</span><strong>'+esc(value)+'</strong>'+ (sub?'<small>'+esc(sub)+'</small>':'')+'</div>';
    const table=(heads,rows)=>'<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr>'+heads.map(x=>'<th>'+esc(x)+'</th>').join('')+'</tr></thead><tbody>'+rows.map(row=>'<tr>'+row.map(cell=>'<td>'+esc(cell)+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>';
    const details=(title,html)=>'<details><summary>'+esc(title)+'</summary>'+html+'</details>';
    const section=(title,body)=>'<section class="r3-ai-section"><h5>'+esc(title)+'</h5>'+body+'</section>';
    const chartInstances={};
    function clearChart(id) {if(chartInstances[id]) {try{chartInstances[id].destroy();}catch(_){}delete chartInstances[id];}}
    function chart(id,opts) {
        clearChart(id);
        const el=$(id);if(!el||typeof ApexCharts==='undefined') return;
        try {const c=new ApexCharts(el,opts);chartInstances[id]=c;Promise.resolve(c.render()).catch(()=>{el.textContent='Không thể hiển thị biểu đồ; xem bảng số liệu.';});} catch (_) {el.textContent='Không thể hiển thị biểu đồ; xem bảng số liệu.';}
    }
    // Dự báo dùng 90 ngày lịch sử, xu hướng/giỏ hàng dùng kỳ lọc đang chọn.
    async function api(endpoint){
        const response=await fetch(base+'/ai/'+endpoint+'?'+new URLSearchParams({branch_id:branch,days:trendDays(),history_days:historyDays(),horizon:horizon()}),{headers:{Accept:'application/json'}});
        let payload;try{payload=await response.json();}catch(_){throw new Error('Không nhận được phản hồi hợp lệ từ dịch vụ AI.');}
        if(!response.ok||!payload.success) throw new Error(payload.message||payload.data?.detail||'Dịch vụ AI chưa sẵn sàng.');
        return payload.data;
    }
    // Tách kết quả từng API: doanh thu vẫn hiển thị nếu nhu cầu nguyên liệu lỗi.
    async function load(endpoint,id,render){
        const el=$(id);el.innerHTML=note('Đang phân tích…');
        try {render(await api(endpoint),el);} catch(e){el.innerHTML=note(e.message||'Không kết nối được dịch vụ AI.','error');}
    }
    function renderTrends(data,el){
        if(data.status!=='ok'){el.innerHTML=note(data.message||'Chưa đủ dữ liệu phân tích.','warn');return;}
        const hours=data.peak_hours||[], products=data.top_products||[], channels=data.sales_channels||[], eng=data.menu_engineering||[];
        const peak=[...hours].sort((a,b)=>b.orders-a.orders)[0];
        const top=products[0];
        el.innerHTML='<div class="r3-ai-grid">'+stat('Đơn đã phân tích',num(data.orders),trendDays()+' ngày')+stat('Giờ đông khách nhất',peak?String(peak.hour).padStart(2,'0')+':00':'—',peak?num(peak.orders)+' đơn':'')+stat('Món bán nhiều nhất',top?.product_name||'—',top?num(top.quantity)+' phần':'')+stat('Tỷ lệ hủy / hoàn',percent(data.cancellation?.rate_percent),data.cancellation?data.cancellation.cancelled_or_refunded+'/'+data.cancellation.total_orders+' đơn':'')+'</div>'+
          section('Giờ cao điểm','<div id="dashboardAiHours"></div>'+details('Số đơn theo giờ',table(['Giờ','Đơn'],hours.map(x=>[String(x.hour).padStart(2,'0')+':00',num(x.orders)]))))+
          section('Tỷ trọng kênh bán','<div id="dashboardAiChannels"></div>'+details('Số đơn theo kênh',table(['Kênh','Đơn'],channels.map(x=>[channel(x.order_type),num(x.order_count)]))))+
          details('Sản phẩm bán tốt',table(['Sản phẩm','Số phần'],products.map(x=>[x.product_name,num(x.quantity)])))+
          details('Hiệu quả thực đơn (Menu Engineering)',table(['Sản phẩm','Phân loại','Lãi gộp / món'],eng.map(x=>[x.product_name,menu(x.menu_category),money(x.gross_margin_per_unit)])));
        if(data.sales_anomalies?.status==='ok'){
          el.insertAdjacentHTML('beforeend',note('Ngày bán cần chú ý: '+num(data.sales_anomalies.alert_count)+' / '+num(data.sales_anomalies.evaluated_days)+' ngày đủ cơ sở đối chiếu.',data.sales_anomalies.alert_count?'warn':'good')+'<a class="btn btn-sm btn-outline-primary" href="'+esc(base)+'/ai/trendsDashboard">Xem ngày bán cần chú ý</a>');
        }
        if(hours.length)chart('dashboardAiHours',{chart:{type:'bar',height:190,toolbar:{show:false}},series:[{name:'Đơn',data:hours.map(x=>Number(x.orders))}],xaxis:{categories:hours.map(x=>x.hour+'h')},yaxis:{min:0,forceNiceScale:true,labels:{formatter:v=>Number.isInteger(v)?num(v):''}},colors:['#6366f1'],dataLabels:{enabled:false},plotOptions:{bar:{borderRadius:4}}});
        if(channels.some(x=>Number(x.order_count)>0))chart('dashboardAiChannels',{chart:{type:'donut',height:235},series:channels.map(x=>Number(x.order_count)),labels:channels.map(x=>channel(x.order_type)),legend:{position:'bottom'},colors:['#0ea5e9','#10b981','#f59e0b','#f43f5e'],dataLabels:{enabled:true}});
    }
    // Cặp mua chung không đạt ngưỡng chỉ để tham khảo, không gắn nhãn đề xuất.
    function renderBasket(data,el){
        const confirmed=data.status==='ok'&&(data.suggestions||[]).length>0;
        const rows=confirmed?data.suggestions:(data.observed_pairs||[]);
        const pair=x=>window.SmartBusinessAI?SmartBusinessAI.comboCard(x,base,canCreate,confirmed):'<div>'+esc(x.products.join(' + '))+'</div>';
        el.innerHTML=(confirmed?note((data.qualified_count??rows.length)+' cặp đạt ngưỡng thống kê · hiển thị '+rows.length+' cặp.','good'):note(data.message||'Chưa có cặp đạt ngưỡng thống kê.','warn'))+(rows.length?(confirmed?'':'<div class="small fw-semibold">Cặp mua chung tham khảo — không phải gợi ý đã xác nhận</div>')+rows.map(pair).join(''):'')+
         (data.thresholds?'<div class="small text-muted mt-2">Ngưỡng: Support ≥ '+esc(num(data.thresholds.min_support*100)+'%')+' · Confidence ≥ '+esc(num(data.thresholds.min_confidence*100)+'%')+' · Lift '+esc(data.thresholds.lift)+'</div>':'')+
         '<a class="btn btn-sm btn-outline-primary mt-2" href="'+esc(base)+'/ai/trendsDashboard">Xem phân tích chi tiết & giải thích chỉ số</a>';
    }
    function renderRevenue(data,el){
        const rows=data.predictions||[];
        if(data.status!=='ok'||!rows.length){el.innerHTML=note(data.message||'Chưa đủ lịch sử dự báo doanh thu.','warn');return;}
        const total=rows.reduce((a,x)=>a+Number(x.predicted),0);
        const max=[...rows].sort((a,b)=>Number(b.predicted)-Number(a.predicted))[0];
        el.innerHTML='<div class="r3-ai-grid">'+stat('Tổng doanh thu dự báo '+rows.length+' ngày',money(total))+stat('Ngày doanh thu dự báo cao nhất',date(max.date),money(max.predicted))+'</div><div id="dashboardAiRevenueChart"></div>'+
          note('Lịch sử đầu vào: '+(data.history_days||historyDays())+' ngày · '+num(data.observations)+' ngày có dữ liệu hợp lệ. Dự báo chỉ dùng để tham khảo.')+
          (data.reliability==='review'||(data.metrics?.mape!=null&&Number(data.metrics.mape)>=100)?note('Sai số phần trăm cao; nên đối chiếu doanh thu thực tế trước khi quyết định.','warn'):'')+
          details('Doanh thu dự báo từng ngày',table(['Ngày','Doanh thu'],rows.map(x=>[date(x.date),money(x.predicted)])))+
          details('Sai số dự báo',table(['Chỉ số','Kết quả'],[['Sai số tuyệt đối trung bình (MAE)',money(data.metrics?.mae)],['Sai số phần trăm tuyệt đối trung bình (MAPE)',percent(data.metrics?.mape)],['Sai số có trọng số (WAPE)',percent(data.metrics?.wape)],['Mô hình',data.method_label||'Trung bình theo thứ']]));
        chart('dashboardAiRevenueChart',{chart:{type:'area',height:235,toolbar:{show:false}},series:[{name:'Doanh thu dự báo',data:rows.map(x=>Number(x.predicted))}],xaxis:{categories:rows.map(x=>date(x.date).slice(0,5))},yaxis:{min:0,labels:{formatter:v=>Number(v).toLocaleString('vi-VN',{maximumFractionDigits:0})}},stroke:{curve:'straight',width:3},colors:['#2563eb'],fill:{opacity:.18},dataLabels:{enabled:false},tooltip:{y:{formatter:money}}});
    }
    // So sánh tồn và nhu cầu theo từng nguyên liệu/chi nhánh, không cộng khác đơn vị.
    function renderDemand(data,el){
        const products=data.product_forecasts||[], rows=data.ingredient_reorder_suggestions||[], missing=data.missing_bom_products||[];
        const valid=rows.filter(x=>[x.forecast_demand,x.usable_stock_excluding_near_expiry,x.suggested_reorder].every(v=>v!=null&&Number.isFinite(Number(v))));
        const needs=valid.filter(x=>Number(x.suggested_reorder)>0), covered=valid.filter(x=>Number(x.suggested_reorder)===0);
        const item=x=>{
            const demand=Number(x.forecast_demand), stock=Number(x.usable_stock_excluding_near_expiry), reorder=Number(x.suggested_reorder);
            const fill=demand>0?Math.max(0,Math.min(100,stock/demand*100)):100;
            return '<div class="r3-stock-row"><div class="r3-stock-head"><div><strong>'+esc(x.ingredient_name)+'</strong><div class="small text-muted">'+label(x)+'</div></div><span class="badge '+(reorder>0?'bg-danger-subtle text-danger':'bg-success-subtle text-success')+'">'+(reorder>0?'Nhập '+esc(num(reorder)+' '+x.unit)+(x.requires_review?' · Đối chiếu':''):(x.requires_review?'Cần theo dõi':'Đủ theo dự báo'))+'</span></div><div class="r3-stock-bar" role="img" aria-label="Tỷ lệ đáp ứng nhu cầu: '+Math.round(fill)+'%"><div class="r3-stock-fill '+(reorder>0?'short':'')+'" style="width:'+fill+'%"></div></div><div class="r3-stock-values"><span>Nhu cầu: '+esc(num(demand)+' '+x.unit)+'</span><span>Tồn khả dụng: '+esc(num(stock)+' '+x.unit)+'</span></div></div>';
        };
        const productRows=products.map(x=>[x.product_name,x.branch_name||'Chi nhánh #'+x.branch_id,x.status==='ok'?'Đã dự báo':'Chưa đủ lịch sử',num(x.metrics?.mae),percent(x.metrics?.mape)]);
        const notes=[...(data.limitations||[]),...missing.map(x=>'Chưa có định mức nguyên liệu (BOM): '+x.product_name)];
        let html='';
        if(data.status==='ok'&&valid.length){
            html='<div class="r3-ai-grid">'+stat('Mục nguyên liệu cần nhập',num(needs.length),'Theo từng chi nhánh')+stat('Mục chưa cần nhập',num(covered.length),'Kiểm tra cảnh báo sai số')+'</div>';
            html+=needs.length?'<h6 class="mb-2 text-danger">Ưu tiên nhập bổ sung</h6>'+needs.map(item).join(''):note('Chưa có mục cần nhập thêm theo kết quả hiện tại; xem cảnh báo cần theo dõi.','good');
            if(covered.length)html+=needs.length?details('Xem '+covered.length+' mục đủ theo dự báo',covered.map(item).join('')):covered.slice(0,3).map(item).join('')+(covered.length>3?details('Xem '+(covered.length-3)+' mục đủ còn lại',covered.slice(3).map(item).join('')):'');
            html+=note(data.inventory_method==='daily_fefo'?'Tính lô còn hạn theo từng ngày sử dụng, cộng mức tồn tối thiểu. Mục cần đối chiếu không phải lệnh nhập hàng.':'Tồn khả dụng đã loại lô hết hạn và lô sắp hết hạn.');
        } else html=note('Chưa có kết quả quy đổi nguyên liệu đủ điều kiện; chưa thể kết luận cần nhập hay không.','warn');
        if(missing.length||products.some(x=>x.status!=='ok')||valid.length!==rows.length)html+=note('Dự báo chưa bao phủ toàn bộ thực đơn hoặc nguyên liệu. Kiểm tra các món thiếu lịch sử hoặc định mức bên dưới.','warn');
        if(rows.length)html+=details('Bảng nhu cầu, tồn và đề xuất nhập',table(['Nguyên liệu','Chi nhánh','Nhu cầu','Tồn khả dụng','Đề xuất nhập'],rows.map(x=>[x.ingredient_name,x.branch_name||'Chi nhánh #'+x.branch_id,num(x.forecast_demand)+' '+x.unit,num(x.usable_stock_excluding_near_expiry)+' '+x.unit,num(x.suggested_reorder)+' '+x.unit])));
        if(products.length)html+=details('Chi tiết dự báo từng món & sai số',table(['Món','Chi nhánh','Trạng thái','MAE','MAPE'],productRows));
        if(notes.length)html+=details('Lưu ý & định mức còn thiếu',notes.map(x=>note(x)).join(''));
        el.innerHTML=html+'<a class="btn btn-sm btn-outline-primary mt-3" href="'+esc(base)+'/ai/forecast">Xem dự báo chi tiết</a>';
    }
    $('btnAiTrends')?.addEventListener('click',async function(){
        this.disabled=true;if($('dash-ai-trends'))$('dash-ai-trends').disabled=true;clearChart('dashboardAiHours');clearChart('dashboardAiChannels');
        try{await Promise.all([load('trends','aiTrendsResult',renderTrends),load('marketBasket','aiBasketResult',renderBasket)]);}finally{this.disabled=false;if($('dash-ai-trends'))$('dash-ai-trends').disabled=false;}
    });
    $('btnAiForecast')?.addEventListener('click',async function(){
        if($('dash-demand-heading')) $('dash-demand-heading').textContent='Kế hoạch nhập nguyên liệu · '+horizon()+' ngày';
        this.disabled=true;['dash-ai-history','dash-ai-horizon'].forEach(id=>{if($(id))$(id).disabled=true;});clearChart('dashboardAiRevenueChart');
        try{await Promise.all([load('forecastRevenue','aiRevenueResult',renderRevenue),load('forecastDemand','aiDemandResult',renderDemand)]);}finally{this.disabled=false;['dash-ai-history','dash-ai-horizon'].forEach(id=>{if($(id))$(id).disabled=false;});}
    });
    $('dash-ai-trends')?.addEventListener('change',()=>{$('btnAiTrends').click();});
    ['dash-ai-history','dash-ai-horizon'].forEach(id=>$(id)?.addEventListener('change',()=>{$('btnAiForecast').click();}));
})();

// Biểu đồ giao dịch thực tế; không dùng dữ liệu dự báo cho KPI hiện tại.
document.addEventListener('DOMContentLoaded', function () {
    let {labels, revenue, orders, total, cancelled, top} = window.SMART_DASHBOARD_METRICS;
    const chartElement = document.querySelector('#revenueChart');
    if (!chartElement || typeof ApexCharts === 'undefined') return;
    const spark = (id, series, color, type) => {
        const el = document.getElementById(id);
        if (!el) return;
        new ApexCharts(el, {chart:{type,height:55,sparkline:{enabled:true}},series:[{data:series}],colors:[color],stroke:{curve:'smooth',width:2},fill:{opacity:.25},tooltip:{enabled:false}}).render();
    };
    spark('revenueSpark', revenue, '#0d9488', 'area');
    
    if (total > 0) new ApexCharts(document.getElementById('cancelRatioChart'), {chart:{type:'bar',height:75,stacked:true,sparkline:{enabled:true}},series:[{name:'Hủy / hoàn',data:[cancelled]},{name:'Còn lại',data:[Math.max(0,total-cancelled)]}],colors:['#ef4444','#e2e8f0'],plotOptions:{bar:{horizontal:true,barHeight:'45%',borderRadius:4}},dataLabels:{enabled:false},tooltip:{y:{formatter:v=>v+' đơn'}}}).render();
    const topStep=Math.max(1,Math.ceil(Math.max(0,...top.map(x=>x.quantity))/5));
    const topMax=Math.max(1,Math.ceil(Math.max(0,...top.map(x=>x.quantity))/topStep))*topStep;
    if (top.length) new ApexCharts(document.getElementById('topProductsChart'), {chart:{type:'bar',height:220,toolbar:{show:false}},series:[{name:'Số phần',data:top.map(x=>x.quantity)}],xaxis:{categories:top.map(x=>x.name),min:0,max:topMax,tickAmount:topMax/topStep,labels:{formatter:v=>Number(v).toLocaleString('vi-VN',{maximumFractionDigits:0})}},plotOptions:{bar:{horizontal:true,borderRadius:4}},colors:['#0d9488'],dataLabels:{enabled:true},tooltip:{y:{formatter:v=>v+' phần'}}}).render();
    if(labels.length>90){
        const step=labels.length>250?30:7, l=[], r=[], o=[];
        for(let i=0;i<labels.length;i+=step){l.push(labels[i]+' – '+labels[Math.min(labels.length-1,i+step-1)]);r.push(revenue.slice(i,i+step).reduce((a,b)=>a+b,0));o.push(orders.slice(i,i+step).reduce((a,b)=>a+b,0));}
        labels=l;revenue=r;orders=o;
    }
    const orderStep=Math.max(1,Math.ceil(Math.max(0,...orders)/5));
    const orderMax=Math.max(orderStep,Math.ceil(Math.max(0,...orders)/orderStep)*orderStep);
    new ApexCharts(chartElement, {
        chart: { type: 'line', height: 300, toolbar: { show: false }, fontFamily: 'Plus Jakarta Sans, sans-serif' },
        series: [{ name: 'Doanh thu (VNĐ)', type: 'column', data: revenue }, { name: 'Số đơn', type: 'line', data: orders }],
        stroke: { width: [0, 3], curve: 'straight' },
        dataLabels: { enabled: false },
        xaxis: { categories: labels, labels:{rotate:0,trim:false,hideOverlappingLabels:true,formatter:(v)=>{const index=labels.indexOf(v);const step=Math.max(1,Math.ceil(labels.length/10));return index===labels.length-1||index%step===0?v:'';}} },
        yaxis: [{ labels: { formatter: value => Number(value).toLocaleString('vi-VN',{maximumFractionDigits:0}) } }, { opposite: true, min:0,max:orderMax,tickAmount:orderMax/orderStep,labels:{formatter:value=>Math.round(value)} }],
        tooltip: { shared: true, x:{formatter:(value,opts)=>labels[opts?.dataPointIndex]||value}, y: [{ formatter: value => Number(value).toLocaleString('vi-VN') + 'đ' }, { formatter: value => value + ' đơn' }] },
        legend: { position: 'top' }
    }).render();
});
