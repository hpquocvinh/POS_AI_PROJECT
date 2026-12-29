// Thành phần dùng chung của Dashboard và trang AI chi tiết; không ghi dữ liệu bán hàng.
(() => {
    const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const num=v=>v==null?'—':Number(v).toLocaleString('vi-VN',{maximumFractionDigits:3});
    const money=v=>v==null?'Chưa xác định':Number(v).toLocaleString('vi-VN',{maximumFractionDigits:0})+' đ';
    const pct=v=>v==null?'—':num(v*100)+'%';
    function comboCard(x,base,canCreate,confirmed=true) {
        const offer=confirmed?x.offer:null;
        const ids=(x.product_ids||[]).map(Number);
        const valid=ids.length===2&&ids.every(id=>Number.isInteger(id)&&id>0);
        let action='';
        if(offer&&valid) {
            const link=esc(base)+'/product/create?ai_pair='+ids.join(',');
            action=canCreate?'<a class="btn btn-sm btn-primary mt-2" href="'+link+'"><i class="fa-solid fa-layer-group me-1"></i>'+ (offer.existing_combo_id?'Xem combo đã có':'Tạo combo')+'</a>':'<div class="small text-muted mt-2">Liên hệ quản trị viên để thêm combo vào thực đơn chung.</div>';
        }
        return '<article class="r4-combo-card"><div class="r4-combo-title"><span class="r4-combo-icon"><i class="fa-solid fa-mug-hot"></i></span><div><strong>'+esc((x.products||[]).join(' + '))+'</strong><div class="small text-muted">'+esc(num(x.transactions_together))+' đơn mua chung'+(confirmed&&x.recommended_when?' · Gợi ý khi chọn '+esc(x.recommended_when):'')+'</div></div></div>'+
        '<div class="r4-combo-metrics"><div><small>Support</small><strong>'+esc(pct(x.support))+'</strong></div><div><small>Confidence</small><strong>'+esc(pct(x.confidence))+'</strong></div><div><small>Lift</small><strong>'+esc(num(x.lift))+'</strong></div></div>'+
        (offer?'<div class="r4-combo-money"><div><small>Giá bán lẻ</small><strong>'+esc(money(offer.retail))+'</strong></div><div><small>Giá ưu đãi tham khảo</small><strong class="text-success">'+esc(money(offer.price))+'</strong></div><div><small>Lãi gộp dự kiến</small><strong>'+esc(money(offer.cost==null||offer.price==null?null:offer.price-offer.cost))+'</strong></div></div><div class="small text-muted">Giá tham khảo theo mức ưu đãi 12%, chưa tính chi phí vận hành.</div>':'')+action+'</article>';
    }
    function stockState(x) {
        if(x.suggested_reorder==null) return {label:x.review_reason?'Cần cập nhật dữ liệu':'Chưa xác định',tone:'secondary'};
        if(x.requires_review) return {label:Number(x.suggested_reorder)>0?'Cần nhập · kiểm tra lại':'Cần theo dõi',tone:'warning'};
        return Number(x.suggested_reorder)>0?{label:'Cần nhập',tone:'danger'}:{label:'Đủ theo dự báo',tone:'success'};
    }
    window.SmartBusinessAI={comboCard,stockState};
})();
