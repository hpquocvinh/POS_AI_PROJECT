// Quản lý khu vực và bàn trong POS. Dữ liệu lưu qua Controller, không sửa giỏ hàng tại trình duyệt.
(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const host = $('floorPlanConfigModal');
    if (!host) return;

    const base = window.POS_CONFIG.baseUrl;
    const types = {dine_in:'Tại chỗ', takeaway:'Mang về', online:'Đơn online'};
    const icons = {dine_in:'bi-cup-hot', takeaway:'bi-bag-check', online:'bi-phone'};
    const state = {areas:[], tables:[], busy:false, confirmation:null};
    const node = (tag, cls, value) => {
        const el = document.createElement(tag);
        if (cls) el.className = cls;
        if (value != null) el.textContent = String(value);
        return el;
    };
    const icon = name => node('i', 'bi '+name);
    const selectedId = id => Number($(id).value || 0);
    const active = value => Number(value) === 1;
    const areaName = id => state.areas.find(a => Number(a.id) === Number(id))?.area_name || 'Khu vực không còn hoạt động';

    function feedback(message = '', tone = 'info') {
        const el = $('fp-feedback');
        el.textContent = message;
        el.className = 'fp-feedback ' + (message ? 'fp-'+tone : 'd-none');
    }

    function setBusy(busy) {
        state.busy = busy;
        // Không gửi hai thao tác ghi đồng thời. Khi được mở lại, render sẽ cập nhật nút theo trạng thái.
        host.querySelectorAll('button:not([data-bs-dismiss])').forEach(button => {button.disabled = busy;});
        if (!busy) $('fp-save-table').disabled = !state.areas.some(a => active(a.status));
        host.setAttribute('aria-busy', String(busy));
    }

    // Chỉ những khu vực đang hoạt động mới được chọn làm nơi thêm/chuyển bàn.
    function updateAreaSelects() {
        const current = $('fp-table-area').value;
        const filter = $('fp-area-filter').value;
        const available = state.areas.filter(a=>active(a.status));
        $('fp-table-area').replaceChildren();
        if (!available.length) $('fp-table-area').append(new Option('Chưa có khu vực hoạt động',''));
        for (const area of available) $('fp-table-area').append(new Option(area.area_name,area.id));
        if (available.some(a=>String(a.id)===current)) $('fp-table-area').value=current;
        $('fp-area-filter').replaceChildren(new Option('Tất cả khu vực',''));
        for (const area of state.areas) $('fp-area-filter').append(new Option(area.area_name+(active(area.status)?'':' (Đã khóa)'),area.id));
        if (state.areas.some(a=>String(a.id)===filter)) $('fp-area-filter').value=filter;
        $('fp-save-table').disabled = !available.length || state.busy;
    }

    function actionButton(label, iconName, action, danger=false) {
        const button = node('button','fp-row-action'+(danger?' fp-row-danger':''));
        button.type='button';
        button.title=label;
        button.setAttribute('aria-label',label);
        button.append(icon(iconName),node('span','',label));
        button.addEventListener('click',action);
        return button;
    }

    function badge(isActive) {
        return node('span','fp-status '+(isActive?'fp-status-active':'fp-status-locked'),isActive?'Hoạt động':'Đã khóa');
    }

    function renderAreas() {
        const list = $('fp-area-list');
        list.replaceChildren();
        $('fp-area-count').textContent = state.areas.length+' khu vực · '+state.areas.filter(a=>active(a.status)).length+' hoạt động';
        if (!state.areas.length) {
            list.append(node('div','fp-empty','Chưa có khu vực. Hãy thêm khu vực đầu tiên.'));
            return;
        }
        for (const area of state.areas) {
            const id=Number(area.id), enabled=active(area.status);
            const row=node('article','fp-row'+(selectedId('fp-area-id')===id?' fp-selected':''));
            const info=node('div','fp-row-info');
            const title=node('div','fp-row-name',area.area_name);
            const sub=node('div','fp-row-meta');
            const tables=state.tables.filter(t=>Number(t.area_id)===id);
            sub.append(badge(enabled),node('span','',tables.length+' bàn / điểm bán'));
            info.append(title,sub);
            const actions=node('div','fp-row-actions');
            actions.append(
                actionButton('Xem bàn','bi-table',()=>{ $('fp-area-filter').value=String(id); renderTables(); }),
                actionButton(enabled?'Sửa':'Mở lại','bi-pencil-square',()=>editArea(area)),
                actionButton('Xóa/Khóa','bi-trash3',()=>askRemove('area',area),true)
            );
            row.append(info,actions);list.append(row);
        }
    }

    function renderTables() {
        const list=$('fp-table-list');
        list.replaceChildren();
        const filter=selectedId('fp-area-filter');
        const keyword=$('fp-table-search').value.trim().toLocaleLowerCase('vi-VN');
        const rows=state.tables.filter(t=>(!filter||Number(t.area_id)===filter) &&
            (!keyword||String(t.table_name).toLocaleLowerCase('vi-VN').includes(keyword)));
        $('fp-table-count').textContent=state.tables.length+' điểm bán · '+state.tables.filter(t=>active(t.is_active)).length+' hoạt động';
        $('fp-filter-count').textContent=rows.length+'/'+state.tables.length;
        if(!rows.length){list.append(node('div','fp-empty',state.tables.length?'Không có bàn phù hợp bộ lọc.':'Chưa có bàn. Hãy chọn khu vực rồi thêm bàn.'));return;}
        for(const table of rows){
            const id=Number(table.id), enabled=active(table.is_active), type=table.table_type;
            const row=node('article','fp-row'+(selectedId('fp-table-id')===id?' fp-selected':''));
            const indicator=node('span','fp-table-icon');indicator.append(icon(icons[type]||'bi-grid'));
            const info=node('div','fp-row-info');
            info.append(node('div','fp-row-name',table.table_name));
            const sub=node('div','fp-row-meta');
            sub.append(node('span','',areaName(table.area_id)+' · '+(types[type]||'Kênh khác')),badge(enabled));
            info.append(sub);
            const actions=node('div','fp-row-actions');
            actions.append(actionButton(enabled?'Sửa':'Mở lại','bi-pencil-square',()=>editTable(table)),actionButton('Xóa/Khóa','bi-trash3',()=>askRemove('table',table),true));
            row.append(indicator,info,actions);list.append(row);
        }
    }

    function resetArea(focus=false) {
        $('fp-area-id').value='';$('fp-area-name').value='';
        $('fp-area-form-title').textContent='Thêm khu vực';
        $('fp-reset-area').classList.add('d-none');
        renderAreas();
        if(focus)$('fp-area-name').focus();
    }
    function resetTable(focus=false) {
        $('fp-table-id').value='';$('fp-table-name').value='';$('fp-table-type').value='dine_in';
        const filter=selectedId('fp-area-filter');
        if(state.areas.some(a=>Number(a.id)===filter&&active(a.status))) $('fp-table-area').value=String(filter);
        $('fp-table-form-title').textContent='Thêm bàn / điểm bán';
        $('fp-reset-table').classList.add('d-none');
        renderTables();
        if(focus)$('fp-table-name').focus();
    }
    function editArea(area) {
        if(state.busy)return;
        $('fp-area-id').value=area.id;$('fp-area-name').value=area.area_name;
        $('fp-area-form-title').textContent=active(area.status)?'Sửa khu vực':'Mở lại khu vực (lưu để kích hoạt)';
        $('fp-reset-area').classList.remove('d-none');
        renderAreas();$('fp-area-name').focus();
    }
    function editTable(table) {
        if(state.busy)return;
        $('fp-table-id').value=table.id;$('fp-table-name').value=table.table_name;
        $('fp-table-type').value=table.table_type;
        // Nếu khu vực cũ đã khóa, yêu cầu chọn khu vực hoạt động trước khi lưu.
        $('fp-table-area').value=String(table.area_id);
        $('fp-table-form-title').textContent=active(table.is_active)?'Sửa bàn / điểm bán':'Mở lại bàn (lưu để kích hoạt)';
        $('fp-reset-table').classList.remove('d-none');
        if(!state.areas.some(a=>Number(a.id)===Number(table.area_id)&&active(a.status))) feedback('Khu vực cũ đã khóa. Hãy chọn khu vực đang hoạt động để lưu bàn.','warning');
        renderTables();$('fp-table-name').focus();
    }

    async function request(action,payload) {
        const options={headers:{Accept:'application/json'},cache:'no-store'};
        if(payload){options.method='POST';options.headers['Content-Type']='application/json';options.body=JSON.stringify(payload);}
        const response=await fetch(base+'/order/'+action,options);
        let data;
        try{data=await response.json();}catch(_){throw new Error('Phản hồi máy chủ không hợp lệ.');}
        if(!response.ok||!data.success)throw new Error(data.message||'Không thể xử lý sơ đồ.');
        return data;
    }

    async function reload() {
        const data=await request('getFloorPlan');
        state.areas=data.areas||[];
        state.tables=data.tables||[];
        updateAreaSelects();renderAreas();renderTables();
    }

    async function open() {
        if(state.busy)return;
        bootstrap.Modal.getOrCreateInstance(host).show();
        dismissRemove();feedback('Đang tải sơ đồ…');setBusy(true);
        try{
            await reload();resetArea();resetTable();feedback();
        }catch(e){feedback(e.message,'error');}
        finally{setBusy(false);}
    }

    function refreshPosTableMap() {
        const map = document.getElementById('table-map-body-collapse');
        if (!map) return;
        const fragment = document.createDocumentFragment();
        let total=0;
        for (const area of state.areas.filter(a=>active(a.status))) {
            const tables=state.tables.filter(t=>Number(t.area_id)===Number(area.id) && active(t.is_active) && t.table_type==='dine_in');
            if (!tables.length) continue;
            const group=document.createElement('div');group.className='mb-2';
            const title=document.createElement('div');title.className='fw-bold text-uppercase text-secondary mb-1 small';title.textContent=area.area_name;
            const row=document.createElement('div');row.className='row g-2';
            for(const table of tables) {
                const id=Number(table.id);
                const old=document.getElementById('table-btn-'+id);
                const col=document.createElement('div');col.className='col-6 col-sm-4 col-md-3 col-xl-2';
                const badge=old || document.createElement('div');
                if (!old) {
                    const st=Number(table.status);
                    badge.className='table-badge '+(st===1?'status-occupied':st===2?'status-reserved':st===3?'status-paid':'status-available');
                    badge.innerHTML='<div class="d-flex justify-content-between align-items-center"><div class="fw-bold text-dark text-truncate" style="font-size:13px"></div><span class="status-dot"></span></div><small class="text-muted d-block status-label mt-1"></small>';
                    badge.querySelector('.status-label').textContent=st===1?'Có khách':st===2?'Đã đặt':st===3?'Đã thanh toán':'Trống';
                }
                badge.id='table-btn-'+id;badge.dataset.areaId=String(area.id);
                badge.querySelector('.text-truncate').textContent=table.table_name;
                badge.onclick=()=>selectTable(id,table.table_name);
                col.append(badge);row.append(col);total++;
            }
            group.append(title,row);fragment.append(group);
        }
        if (!total) {const empty=document.createElement('div');empty.className='text-center text-muted py-2';empty.textContent='Chưa có danh sách khu vực và bàn.';fragment.append(empty);}
        map.replaceChildren(fragment);
        if(typeof fetchReservationsFromDB==='function') fetchReservationsFromDB();
    }
    async function save(action,payload,afterSave) {
        if(state.busy)return;
        setBusy(true);feedback('Đang lưu thay đổi…');
        try{
            const result=await request(action,payload);
            $('fp-footer-note').textContent='Đã lưu thay đổi sơ đồ POS.';
            // Giữ phản hồi thành công kể cả khi lần tải danh sách tiếp theo gặp lỗi.
            try{await reload();refreshPosTableMap();afterSave?.();feedback(result.message,'success');}
            catch(_){feedback(result.message+' Không tải lại được danh sách; vui lòng đóng và mở lại cấu hình.','warning');}
        }catch(e){feedback(e.message,'error');}
        finally{setBusy(false);}
    }

    function dismissRemove(){
        state.confirmation=null;$('fp-confirmation').classList.add('d-none');
    }
    function askRemove(kind,item){
        if(state.busy)return;
        state.confirmation={kind,id:Number(item.id)};
        const name=kind==='area'?item.area_name:item.table_name;
        $('fp-confirm-title').textContent='Xóa hoặc khóa: '+name;
        $('fp-confirm-message').textContent=kind==='area'?'Nếu đã có dữ liệu giao dịch, khu vực và các bàn sẽ được khóa thay vì xóa.':'Nếu bàn có dữ liệu giao dịch hoặc đang sử dụng, hệ thống sẽ khóa thay vì xóa.';
        $('fp-confirmation').classList.remove('d-none');
        $('fp-confirmation').scrollIntoView({block:'nearest',behavior:'smooth'});
        $('fp-confirm-no').focus();
    }

    $('fp-area-form').addEventListener('submit',e=>{
        e.preventDefault();
        if(!$('fp-area-name').value.trim()){feedback('Hãy nhập tên khu vực.','warning');return;}
        save('saveArea',{id:selectedId('fp-area-id'),area_name:$('fp-area-name').value.trim()},()=>resetArea());
    });
    $('fp-table-form').addEventListener('submit',e=>{
        e.preventDefault();
        if(!selectedId('fp-table-area')||!$('fp-table-name').value.trim()){feedback('Hãy chọn khu vực và nhập tên bàn.','warning');return;}
        const tableName=$('fp-table-name').value.trim().toLocaleLowerCase('vi');
        if(state.tables.some(t=>Number(t.area_id)===selectedId('fp-table-area') && Number(t.id)!==selectedId('fp-table-id') && String(t.table_name).trim().toLocaleLowerCase('vi')===tableName)) {feedback('Tên bàn đã tồn tại trong khu vực. Vui lòng nhập tên khác.','error');return;}
        save('saveTable',{id:selectedId('fp-table-id'),area_id:selectedId('fp-table-area'),table_name:$('fp-table-name').value.trim(),table_type:$('fp-table-type').value},()=>resetTable());
    });
    $('fp-new-area').addEventListener('click',()=>resetArea(true));
    $('fp-reset-area').addEventListener('click',()=>resetArea());
    $('fp-new-table').addEventListener('click',()=>resetTable(true));
    $('fp-reset-table').addEventListener('click',()=>resetTable());
    $('fp-area-filter').addEventListener('change',renderTables);
    $('fp-table-search').addEventListener('input',renderTables);
    $('fp-confirm-no').addEventListener('click',dismissRemove);
    $('fp-confirm-yes').addEventListener('click',()=>{
        const selected=state.confirmation;if(!selected)return;dismissRemove();
        save(selected.kind==='area'?'deleteArea':'deleteTable',{id:selected.id},()=>{resetArea();resetTable();});
    });
    host.addEventListener('hidden.bs.modal',dismissRemove);
    window.openFloorPlanConfig=open;
})();
