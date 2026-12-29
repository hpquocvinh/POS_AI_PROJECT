// Bảng xuất dùng giá trị gốc đã phân tích. Không nạp thư viện từ CDN hay gửi dữ liệu ra ngoài.
const SmartAIExport = (() => {
    const esc = v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const labels={ok:'Có kết quả',insufficient_history:'Chưa đủ lịch sử',insufficient_data:'Chưa đủ dữ liệu',review:'Cần đối chiếu',usable:'Có thể tham khảo',star:'Ngôi sao',plow_horse:'Món chủ lực',puzzle:'Tiềm năng',dog:'Kém hiệu quả',cost_data_unavailable:'Thiếu giá vốn',dine_in:'Tại chỗ',takeaway:'Mang về',grab:'GrabFood',shopee:'ShopeeFood',down:'Giảm',up:'Tăng',Monday:'Thứ hai',Tuesday:'Thứ ba',Wednesday:'Thứ tư',Thursday:'Thứ năm',Friday:'Thứ sáu',Saturday:'Thứ bảy',Sunday:'Chủ nhật'};
    const val=v=>typeof v==='boolean'?(v?'Có':'Không'):labels[v]??v??'';
    const pct=v=>v==null?'':Number(v)*100;
    const sum=rows=>(rows||[]).reduce((s,r)=>s+Number(r.predicted||0),0);
    function tables(data, c) {
        const result=[];
        const add=(name,headers,rows)=>result.push({name,headers,rows:rows.map(r=>r.map(val))});
        const info=[['Loại báo cáo',c.mode==='forecast'?'Dự báo bán hàng':'Phân tích xu hướng'],['Chi nhánh',c.branchLabel],['Lịch sử (ngày)',c.history],['Thời hạn (ngày)',c.horizon??'Không áp dụng'],['Thời điểm xuất',c.at.toLocaleString('vi-VN')],['Trạng thái',c.status]];
        if(data.revenue) {
            const r=data.revenue,m=r.metrics||{},b=r.baseline_metrics||{};
            info.push(['Số ngày có doanh thu',r.observations],['Số ngày dự báo',r.predictions?.length],['Doanh thu dự kiến (đ)',r.status==='ok'?sum(r.predictions):''],['Cách tính',r.method_label],['Độ tin cậy',r.reliability],['Giới hạn',r.message||r.interval_basis]);
            add('Doanh thu từng ngày',['Ngày','Dự báo (đ)','Dải thấp (đ)','Dải cao (đ)'],(r.predictions||[]).map(x=>[x.date,x.predicted,x.lower,x.upper]));
            add('Đối chiếu sai số',['Phương pháp','MAE (đ)','MAPE (%)','WAPE (%)','Số ngày','Ngày MAPE'],[[r.method_label,m.mae,m.mape,m.wape,m.backtest_rows,m.mape_observations],['Trung bình theo thứ',b.mae,b.mape,b.wape,b.backtest_rows,b.mape_observations]]);
            add('Doanh thu lịch sử',['Ngày','Thực tế (đ)','Dự báo (đ)','Đối chứng (đ)'],(r.backtest||[]).map(x=>[x.date,x.actual,x.predicted,x.baseline]));
            add('Phương pháp dự báo',['Phương pháp','MAE (đ)','MAPE (%)','WAPE (%)','Được chọn'],(r.validation_models||[]).map(x=>[x.label,x.mae,x.mape,x.wape,x.selected]));
        }
        if(data.demand) {
            const d=data.demand,p=d.product_forecasts||[],q=d.ingredient_reorder_suggestions||[];
            info.push(['Món dự báo được',d.coverage?.forecasted],['Món đã phân tích',d.coverage?.observed],['Nguyên liệu cần nhập',q.filter(x=>x.suggested_reorder>0).length]);
            add('Kế hoạch nhập hàng',['Chi nhánh','Nguyên liệu','ĐVT','Nhu cầu','Tồn dùng được','Tồn dự phòng','Cần nhập','Trạng thái','Lô hết hạn chưa dùng','Tồn sau kỳ','Thiếu trong kỳ'],q.map(x=>[x.branch_name,x.ingredient_name,x.unit,x.forecast_demand,x.usable_stock_excluding_near_expiry,x.safety_stock,x.suggested_reorder,x.status_label,x.expired_unused,x.projected_remaining,x.shortfall]));
            add('Nhu cầu món',['Chi nhánh','Tên món','Trạng thái','Phần quy đổi','Cách tính','MAE','MAPE (%)','WAPE (%)','Độ tin cậy'],p.map(x=>[x.branch_name,x.product_name,x.status,x.status==='ok'?sum(x.predictions):null,x.method_label,x.metrics?.mae,x.metrics?.mape,x.metrics?.wape,x.reliability]));
            add('Nhu cầu từng ngày',['Chi nhánh','Tên món','Ngày','Phần quy đổi','Dải thấp','Dải cao'],p.flatMap(x=>(x.predictions||[]).map(r=>[x.branch_name,x.product_name,r.date,r.predicted,r.lower,r.upper])));
            add('Đối chiếu nhu cầu',['Chi nhánh','Tên món','Ngày','Thực tế','Dự báo','Đối chứng'],p.flatMap(x=>(x.backtest||[]).map(r=>[x.branch_name,x.product_name,r.date,r.actual,r.predicted,r.baseline])));
            add('Phương pháp nhu cầu',['Chi nhánh','Tên món','Phương pháp','MAE','MAPE (%)','WAPE (%)','Được chọn'],p.flatMap(x=>(x.validation_models||[]).map(r=>[x.branch_name,x.product_name,r.label,r.mae,r.mape,r.wape,r.selected])));
            add('Phạm vi nguyên liệu',['Nội dung'],[...(d.limitations||[]).map(x=>[x]),...(d.missing_bom_products||[]).map(x=>['Chưa có công thức: '+x.product_name])]);
        }
        if(data.trends) {
            const t=data.trends,a=t.sales_anomalies||{};
            info.push(['Đơn hoàn tất',t.orders],['Hủy / hoàn (%)',t.cancellation?.rate_percent],['Ngày cần đối chiếu',a.alert_count],['Ngày có cơ sở so sánh',a.evaluated_days]);
            add('Giờ cao điểm',['Giờ','Số đơn'],(t.peak_hours||[]).map(x=>[x.hour,x.orders]));
            add('Ngày cao điểm',['Thứ','Số đơn'],(t.peak_weekdays||[]).map(x=>[x.weekday,x.orders]));
            add('Kênh bán',['Kênh','Số đơn'],(t.sales_channels||[]).map(x=>[x.order_type,x.order_count]));
            add('Hiệu quả thực đơn',['Món','Số phần','Giá trị bán (đ)','Lãi gộp mỗi phần (đ)','Phân loại','30 ngày gần','30 ngày trước','Tăng trưởng (%)'],(t.menu_engineering||[]).map(x=>[x.product_name,x.quantity,x.sales_amount,x.gross_margin_per_unit,x.menu_category,x.last_30_days,x.previous_30_days,x.quantity_growth_percent]));
            add('Ngày cần chú ý',['Ngày','Thực tế (đ)','Mức thường (đ)','Chênh lệch (%)','Xu hướng'],(a.alerts||[]).map(x=>[x.date,x.actual,x.typical,x.deviation_percent,x.direction]));
        }
        if(data.marketBasket) {
            const b=data.marketBasket;
            info.push(['Số giao dịch phân tích combo',b.transactions],['Support tối thiểu (%)',pct(b.thresholds?.min_support)],['Confidence tối thiểu (%)',pct(b.thresholds?.min_confidence)],['Điều kiện Lift',b.thresholds?.lift],['Kết luận combo',b.message]);
            const pairs=(list)=>(list||[]).map(x=>[(x.products||[]).join(' + '),x.recommended_when,pct(x.support),pct(x.confidence),x.lift,x.transactions_together,x.offer?.retail,x.offer?.cost,x.offer?.price,x.recommended]);
            const headers=['Cặp món','Gợi ý khi mua','Support (%)','Confidence (%)','Lift','Đơn mua chung','Giá lẻ (đ)','Giá vốn (đ)','Giá gợi ý (đ)','Đạt ngưỡng'];
            add('Combo đề xuất',headers,pairs(b.suggestions));add('Cặp tham khảo',headers,pairs(b.observed_pairs));
        }
        result.unshift({name:'Tổng quan',headers:['Chỉ số','Giá trị'],rows:info.map(x=>x.map(val))});
        return result;
    }
    // Tạo gói Office Open XML tối thiểu, dùng ZIP store chuẩn và CRC32.
    const enc=new TextEncoder();
    const crcTable=Array.from({length:256},(_,i)=>{let c=i;for(let j=0;j<8;j++)c=c&1?0xedb88320^(c>>>1):c>>>1;return c>>>0;});
    const crc32=bytes=>{let c=0xffffffff;for(const x of bytes)c=crcTable[(c^x)&255]^(c>>>8);return(c^0xffffffff)>>>0;};
    function zip(files) {
        const chunks=[],centers=[];let offset=0,centralSize=0;
        const write=(length,fields)=>{const b=new Uint8Array(length),v=new DataView(b.buffer);for(const [at,size,value]of fields)size===2?v.setUint16(at,value,true):v.setUint32(at,value,true);return b;};
        for(const [key,content]of Object.entries(files)){
            const name=enc.encode(key),b=enc.encode(content),crc=crc32(b);
            const l=write(30,[[0,4,0x04034b50],[4,2,20],[14,4,crc],[18,4,b.length],[22,4,b.length],[26,2,name.length]]);
            const c=write(46,[[0,4,0x02014b50],[4,2,20],[6,2,20],[16,4,crc],[20,4,b.length],[24,4,b.length],[28,2,name.length],[42,4,offset]]);
            chunks.push(l,name,b);centers.push(c,name);offset+=l.length+name.length+b.length;centralSize+=c.length+name.length;
        }
        const e=write(22,[[0,4,0x06054b50],[8,2,centers.length/2],[10,2,centers.length/2],[12,4,centralSize],[16,4,offset]]);
        return new Blob([...chunks,...centers,e],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
    }
    const xml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    const ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const col=i=>{let s='';for(i++;i;i=Math.floor((i-1)/26))s=String.fromCharCode(65+(i-1)%26)+s;return s;};
    function workbook(sheets) {
        const f={};
        f['[Content_Types].xml']=xml+'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'+sheets.map((_,i)=>'<Override PartName="/xl/worksheets/sheet'+(i+1)+'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>').join('')+'</Types>';
        f['_rels/.rels']=xml+'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'+rel+'/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        f['xl/workbook.xml']=xml+'<workbook xmlns="'+ns+'" xmlns:r="'+rel+'"><sheets>'+sheets.map((s,i)=>'<sheet name="'+esc(s.name)+'" sheetId="'+(i+1)+'" r:id="rId'+(i+1)+'"/>').join('')+'</sheets></workbook>';
        f['xl/_rels/workbook.xml.rels']=xml+'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'+sheets.map((_,i)=>'<Relationship Id="rId'+(i+1)+'" Type="'+rel+'/worksheet" Target="worksheets/sheet'+(i+1)+'.xml"/>').join('')+'<Relationship Id="rId'+(sheets.length+1)+'" Type="'+rel+'/styles" Target="styles.xml"/></Relationships>';
        f['xl/styles.xml']=xml+'<styleSheet xmlns="'+ns+'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF4F46E5"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFill="1"><alignment wrapText="1"/></xf><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        sheets.forEach((s,i)=>{
            const rows=[s.headers,...s.rows],widths=s.headers.map((h,j)=>Math.min(52,Math.max(18,h.length+4,...s.rows.slice(0,300).map(r=>String(r[j]??'').length+2))));
            const cells=rows.map((r,k)=>'<row r="'+(k+1)+'" ht="'+Math.min(180,Math.max(k===0?32:22,16*Math.max(...r.map((v,j)=>Math.ceil(String(v??'').length/(widths[j]*.78))))+8))+'" customHeight="1">'+r.map((v,j)=>{const ref=col(j)+(k+1);return typeof v==='number'&&Number.isFinite(v)?'<c r="'+ref+'" s="2"><v>'+v+'</v></c>':'<c r="'+ref+'" s="'+(k===0?1:0)+'" t="inlineStr"><is><t xml:space="preserve">'+esc(v)+'</t></is></c>';}).join('')+'</row>').join('');
            f['xl/worksheets/sheet'+(i+1)+'.xml']=xml+'<worksheet xmlns="'+ns+'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>'+widths.map((w,j)=>'<col min="'+(j+1)+'" max="'+(j+1)+'" width="'+w+'" customWidth="1"/>').join('')+'</cols><sheetData>'+cells+'</sheetData><autoFilter ref="A1:'+col(s.headers.length-1)+rows.length+'"/></worksheet>';
        });
        return zip(f);
    }
    let sequence=0;
    function name(c){const pad=x=>String(x).padStart(2,'0'),d=new Date();return (c.mode==='forecast'?'DuBaoBanHang':'PhanTichXuHuong')+'_CN'+(c.branchId||'ALL')+'_'+c.history+'ngay'+(c.horizon?'_'+c.horizon+'ngaytoi':'')+'_'+d.getFullYear()+pad(d.getMonth()+1)+pad(d.getDate())+'_'+pad(d.getHours())+pad(d.getMinutes())+pad(d.getSeconds())+'_'+String(d.getMilliseconds()).padStart(3,'0')+'_'+(++sequence);}
    function excel(data,c){
        const a=document.createElement('a'),url=URL.createObjectURL(workbook(tables(data,c)));
        a.href=url;a.download=name(c)+'.xlsx';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
    }
    function pdf(data,c){
        // Cửa sổ bản in riêng giúp tránh sidebar, biểu đồ bị cắt và tên file trùng.
        const win=window.open('','_blank');if(!win){window.showCustomAlert?.('Vui lòng cho phép mở cửa sổ báo cáo.','Không thể mở bản in','warning');return;}
        const full=tables(data,c);
        const printNames=['Tổng quan','Doanh thu từng ngày','Đối chiếu sai số','Kế hoạch nhập hàng','Nhu cầu món','Phạm vi nguyên liệu','Giờ cao điểm','Ngày cao điểm','Kênh bán','Hiệu quả thực đơn','Ngày cần chú ý','Combo đề xuất','Cặp tham khảo'];
        const sections=full.filter(s=>printNames.includes(s.name));
        const format=v=>typeof v==='number'?v.toLocaleString('vi-VN',{maximumFractionDigits:3}):v;
        const content=sections.map(s=>'<section><h2>'+esc(s.name)+'</h2><table><thead><tr>'+s.headers.map(h=>'<th>'+esc(h)+'</th>').join('')+'</tr></thead><tbody>'+(s.rows.length?s.rows.map(r=>'<tr>'+r.map((v,i)=>'<td class="'+(typeof v==='number'?'num':'')+'">'+esc(format(v))+'</td>').join('')+'</tr>').join(''):'<tr><td colspan="'+s.headers.length+'">Không có dữ liệu</td></tr>')+'</tbody></table></section>').join('');
        win.document.write('<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>'+name(c)+'</title><style>@page{size:A4 landscape;margin:13mm}*{box-sizing:border-box}body{margin:16px;font:11px/1.45 system-ui,sans-serif;color:#172033}header{border-bottom:3px solid #4f46e5;padding-bottom:12px;margin-bottom:16px}h1{font-size:23px;margin:5px 0}h2{font-size:15px;margin:16px 0 6px;break-after:avoid}table{width:100%;border-collapse:collapse;table-layout:auto}th{background:#eef2ff;color:#312e81;text-align:left}th,td{border-bottom:1px solid #dbe3ee;padding:6px;overflow-wrap:anywhere}td.num{text-align:right}tr{break-inside:avoid}thead{display:table-header-group}section{break-inside:auto}.tools{float:right}.tools button{padding:8px 13px;background:#4f46e5;color:#fff;border:0;border-radius:5px}@media print{body{margin:0}.tools{display:none}th{print-color-adjust:exact;-webkit-print-color-adjust:exact}}</style></head><body><header><div class="tools"><button onclick="window.print()">Lưu PDF / In</button></div><strong>SMART F&B POS</strong><h1>'+esc(c.mode==='forecast'?'Báo cáo dự báo bán hàng':'Báo cáo phân tích xu hướng')+'</h1>'+esc(c.branchLabel)+' · '+esc(c.at.toLocaleString('vi-VN'))+'</header>'+content+'<p>Bảng Excel đi kèm chứa các kết quả từng ngày và đối chiếu phương pháp chi tiết. Dự báo là cơ sở tham khảo, không thay cho quyết định quản lý.</p></body></html>');
        win.document.close();win.focus();
    }
    return {excel,pdf,tables,workbook};
})();
if(typeof module!=='undefined')module.exports=SmartAIExport;
