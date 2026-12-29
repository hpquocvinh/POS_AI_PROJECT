(() => {
    'use strict';
    const host = document.getElementById('r3-notifications');
    if (!host) return;
    const {base, role, branch} = host.dataset;
    const list = document.getElementById('r3-notice-list');
    const status = document.getElementById('r3-notice-status');
    const bell = document.getElementById('r3-bell');
    const defs = {
        orders: ['Yêu cầu hủy đơn', 'fa-receipt', '/orderManage?tab=cancel', 'urgent'],
        reservations: ['Yêu cầu hủy đặt bàn', 'fa-calendar-xmark', '/orderManage?tab=reservations', 'urgent'],
        low_stock: ['Nguyên liệu chạm / dưới định mức', 'fa-box', '/product?tab=ingredients', 'warn'],
        expired: ['Lô nguyên liệu quá hạn', 'fa-triangle-exclamation', '/product?tab=ingredients', 'urgent'],
        expiring: ['Lô hết hạn trong 7 ngày tới', 'fa-calendar-days', '/product?tab=ingredients', 'warn'],
        audit: ['Cảnh báo nhật ký hôm nay', 'fa-shield-halved', '/staff?tab=audit', 'info']
    };
    let expanded='', page=1;
    let busy = false, lastRequests = null, signature = '', toastTimer, navigating = false, pendingRefresh = false;
    const el = (tag, cls, value) => {
        const n = document.createElement(tag);
        if (cls) n.className = cls;
        if (value != null) n.textContent = String(value);
        return n;
    };
    const number = v => Number(v).toLocaleString('vi-VN',{maximumFractionDigits:3});
    const date = v => String(v || '').replace(/^(\d{4})-(\d{2})-(\d{2})/, '$3/$2/$1');
    function badge(node, count) {
        node.textContent = count > 99 ? '99+' : String(count);
        node.classList.toggle('d-none',count === 0);
        node.title = count + ' mục';
    }
    function counts(name, count) {
        document.querySelectorAll('[data-notice-count="'+name+'"]').forEach(n => badge(n,count));
    }
    // Admin cần chuyển phạm vi phiên làm việc trước khi mở yêu cầu chi nhánh khác.
    async function open(target, branchId) {
        if(navigating) return;
        navigating = true;
        try {
            if (role === 'admin' && Number(branchId) !== Number(branch)) {
                const fd = new FormData();
                fd.append('branch_id', String(branchId));
                const response = await fetch(base+'/staff/switchBranch',{method:'POST',body:fd,credentials:'same-origin'});
                const result=await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Không thể chuyển chi nhánh.');
                try {localStorage.setItem('pos_selected_branch',String(branchId));} catch (_) {}
            }
            location.assign(base+target);
        } catch (e) { status.textContent=e.message || 'Không thể mở thông báo.'; navigating=false; }
    }
    function showToast(count) {
        const toast = document.getElementById('r3-notice-toast');
        toast.replaceChildren(el('strong','','Có yêu cầu cần duyệt'),el('div','small',count+' yêu cầu đang chờ xử lý. Mở chuông thông báo để xem.'));
        toast.classList.remove('d-none');
        clearTimeout(toastTimer);
        toastTimer=setTimeout(()=>toast.classList.add('d-none'),5500);
    }
    // Badge là số mục hiện tại, không phải số thông báo chưa đọc.
    function render(groups) {
        const total = k=>Number(groups[k].total);
        const active = k=>Number(groups[k].active_total);
        const pending = total('orders')+total('reservations');
        const warehouse=total('low_stock')+total('expired')+total('expiring');
        const alerts=pending+warehouse+total('audit');
        badge(document.getElementById('r3-bell-count'), alerts);
        bell.setAttribute('aria-label','Thông báo vận hành: '+alerts+' mục, '+pending+' yêu cầu chờ duyệt');
        counts('orders',pending); counts('warehouse',warehouse); counts('audit',total('audit'));
        counts('active_orders',active('orders')); counts('active_reservations',active('reservations'));
        if(lastRequests!==null && pending>lastRequests) showToast(pending);
        lastRequests=pending;
        const next=JSON.stringify([expanded,page,groups]);
        if(next===signature) return;
        signature=next;
        list.replaceChildren();
        if (!alerts && !expanded) {list.append(el('div','p-4 text-center text-muted small','Không có yêu cầu chờ duyệt hoặc cảnh báo hiện tại.'));return;}
        if(expanded) {
            const back=el('button','btn btn-sm btn-light m-2','← Tất cả nhóm thông báo');back.type='button';
            back.addEventListener('click',()=>{expanded='';page=1;signature='';refresh();list.scrollTop=0;});list.append(back);
        }
        for(const [key,[label,icon,target,tone]] of Object.entries(defs)) {
            if(expanded && key!==expanded) continue;
            const g=groups[key]; if(!total(key) && !expanded) continue;
            const section=el('section','r3-notice-group');
            const title=el('div','r3-notice-group-title');
            title.append(el('i','fa-solid '+icon+' r3-notice-'+tone),el('strong','',label),el('span','r3-notice-amount',g.total));
            section.append(title);
            for(const row of g.items) {
                const btn=el('button','r3-notice-item'); btn.type='button';
                const identity=el('div','fw-semibold',row.title);
                let detail=row.branch_name||'Chi nhánh #'+row.branch_id;
                if(key==='low_stock') detail+=' · '+number(row.quantity)+' / '+number(row.minimum)+' '+row.unit;
                if(row.batch_code) detail+=' · '+row.batch_code;
                if(row.event_time) detail+=' · '+date(row.event_time);
                btn.append(identity,el('div','small text-muted',detail));
                btn.addEventListener('click',()=>open(target,row.branch_id));
                section.append(btn);
            }
            const offset=Number(g.offset||0);
            const more=el('div','small text-muted px-2 pt-2',g.total?'Hiển thị '+(offset+1)+'–'+(offset+g.items.length)+'/'+g.total+' mục.':'Không còn mục cần chú ý.');
            if(!expanded && total(key)>g.items.length) {
                const all=el('button','btn btn-link btn-sm p-0 ms-2','Xem tất cả');all.type='button';
                all.addEventListener('click',()=>{expanded=key;page=1;signature='';refresh();list.scrollTop=0;});
                more.append(all);
            } else if(expanded) {
                const current=Math.floor(offset/25)+1;page=current;
                for(const [caption,delta,disabled] of [['Trước',-1,offset===0],['Tiếp',1,offset+g.items.length>=total(key)]]) {
                    const control=el('button','btn btn-sm btn-outline-secondary ms-2',caption);control.type='button';control.disabled=disabled;
                    control.addEventListener('click',()=>{page=current+delta;signature='';refresh();list.scrollTop=0;});more.append(control);
                }
            }
            section.append(more);list.append(section);
        }
    }
    // Không chồng request; nếu mất kết nối giữ số cũ và báo trạng thái rõ ràng.
    async function refresh() {
        if(busy) {pendingRefresh=true;return;}
        const requestedGroup=expanded, requestedPage=page;
        busy=true; status.textContent='Đang cập nhật…';
        try {
            const response=await fetch(base+'/notification/index?'+new URLSearchParams({group:expanded,page:String(page)}),{headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store'});
            const data=await response.json();
            if(!response.ok||!data.success) throw new Error('Không thể tải thông báo.');
            if(requestedGroup!==expanded || requestedPage!==page){pendingRefresh=true;return;}
            render(data.groups);
            status.textContent='Cập nhật '+new Date().toLocaleTimeString('vi-VN')+' · Tự làm mới mỗi 15 giây';
        } catch (_) {
            if(!signature) list.replaceChildren(el('div','p-3 text-danger small','Không tải được thông báo. Hãy thử làm mới.'));
            status.textContent=signature?'Chưa cập nhật được · đang hiển thị kết quả lần trước':'Kết nối thông báo gián đoạn';
        } finally {busy=false;if(pendingRefresh){pendingRefresh=false;refresh();}}
    }
    window.refreshSmartNotices=refresh;
    document.getElementById('r3-notice-refresh').addEventListener('click',refresh);
    bell.addEventListener('click',refresh);
    document.addEventListener('visibilitychange',()=>{if(!document.hidden) refresh();});
    refresh();
    setInterval(()=>{if(!document.hidden) refresh();},15000);
})();
