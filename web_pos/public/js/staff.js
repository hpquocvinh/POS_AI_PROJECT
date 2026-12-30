// public/js/staff.js

function staffApiBase() {
    return String(document.querySelector('meta[name="smart-base-url"]')?.content || (typeof STAFF_BASE_URL !== 'undefined' ? STAFF_BASE_URL : '')).replace(/\/+$/, '');
}
let staffModalInstance = null;
let detailModalInstance = null;
let branchModalInstance = null;

document.addEventListener('DOMContentLoaded', () => {
    if (new URLSearchParams(location.search).get('tab') === 'audit') {
        const tab = document.querySelector('[data-bs-target="#tab-audit-logs"]');
        if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
    }
    const sEl = document.getElementById('staffFormModal');
    const dEl = document.getElementById('staffDetailModal');
    const bEl = document.getElementById('branchFormModal');
    if (sEl) staffModalInstance = new bootstrap.Modal(sEl);
    if (dEl) detailModalInstance = new bootstrap.Modal(dEl);
    if (bEl) branchModalInstance = new bootstrap.Modal(bEl);
    document.getElementById('staff-pwd-toggle')?.addEventListener('click',function(){
        const input=document.getElementById('staff-password');const visible=input.type==='password';input.type=visible?'text':'password';this.setAttribute('aria-label',visible?'Ẩn mật khẩu':'Hiện mật khẩu đang nhập');this.innerHTML='<i class="fa-solid '+(visible?'fa-eye-slash':'fa-eye')+'"></i>';
    });
    const roleSelect = document.getElementById('staff-role');
    if (roleSelect) roleSelect.addEventListener('change', toggleShiftLeadOption);
});

function toggleShiftLeadOption() {
    const role = document.getElementById('staff-role')?.value;
    const wrap = document.getElementById('shiftLeadOptionWrap');
    const checkbox = document.getElementById('staff-is-shift-lead');
    if (wrap) wrap.classList.toggle('d-none', role !== 'cashier');
    if (role !== 'cashier' && checkbox) checkbox.checked = false;
}

function openStaffModal(staff = null) {
    document.getElementById('staffForm').reset();
    document.getElementById('staff-password').type='password';
    document.getElementById('staff-pwd-toggle').innerHTML='<i class="fa-solid fa-eye"></i>';
    if (staff) {
        document.getElementById('staffModalTitle').textContent = 'Cập Nhật Hồ Sơ Nhân Viên';
        document.getElementById('staff-id').value = staff.id;
        if(document.getElementById('staff-status'))document.getElementById('staff-status').value=staff.status;
        document.getElementById('staff-fullname').value = staff.fullname;
        document.getElementById('staff-phone').value = staff.phone || '';
        document.getElementById('staff-username').value = staff.username;
        document.getElementById('staff-role').value = staff.role;
        document.getElementById('staff-is-shift-lead').checked = Number(staff.is_shift_lead || 0) === 1;
        document.getElementById('staff-branch').value = staff.branch_id;
        document.getElementById('pwd-hint').textContent = '(Bỏ trống nếu giữ mật khẩu cũ)';
        document.getElementById('staff-password').required = false;
        document.getElementById('staff-password').minLength = 8;
    } else {
        document.getElementById('staffModalTitle').textContent = 'Thêm Nhân Viên Mới';
        document.getElementById('staff-id').value = 0;
        document.getElementById('staff-is-shift-lead').checked = false;
        document.getElementById('pwd-hint').textContent = '(Bắt buộc, tối thiểu 8 ký tự)';
        document.getElementById('staff-password').required = true;
        document.getElementById('staff-password').minLength = 8;
    }
    toggleShiftLeadOption();
    staffModalInstance.show();
}

async function submitStaffForm(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);
    // Đảm bảo branch_id vẫn gửi đi nếu select bị disabled với Manager
    const branchSel = document.getElementById('staff-branch');
    if (branchSel && branchSel.disabled) {
        formData.append('branch_id', branchSel.value);
    }

    try {
        const res = await fetch(`${staffApiBase()}/staff/save`, { method: 'POST', body: formData });
        const data = await res.json();
        if (data.success) {
            staffModalInstance.hide();
            showCustomAlert(data.message, 'Thành công', 'success', () => location.reload());
        } else {
            showCustomAlert(data.message || 'Có lỗi xảy ra!', 'Thông báo', 'warning');
        }
    } catch (err) {
        showCustomAlert('Không thể kết nối máy chủ!', 'Lỗi hệ thống', 'danger');
    }
}

async function toggleStaffStatus(id, fullname, currentStatus) {
    const isLocking = Number(currentStatus) === 1;
    const decision = await showCustomActionDialog({
        title: isLocking ? 'Xác nhận khóa tài khoản' : 'Mở khóa tài khoản',
        message: isLocking ? 'Tạm khóa tài khoản của ' + fullname + '? Nhân viên sẽ không thể đăng nhập.' : 'Cho phép ' + fullname + ' đăng nhập lại?',
        type: isLocking ? 'danger' : 'primary', confirmText: isLocking ? 'Khóa tài khoản' : 'Mở khóa'
    });
    if (!decision.confirmed) return;
    try {
        const fd = new FormData();
        fd.append('id', id);
        fd.append('status', isLocking ? '0' : '1');
        const res = await fetch(staffApiBase() + '/staff/toggleStatus', {method:'POST',body:fd});
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Thao tác thất bại.');
        location.reload();
    } catch (err) { showCustomAlert(err.message || 'Không thể kết nối máy chủ.', 'Thông báo', 'danger'); }
}

let staffDetailRequest = 0;
function staffDetailText(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
}
async function viewStaffDetail(id) {
    const requestId = ++staffDetailRequest;
    const title = document.getElementById('detail-staff-title');
    title.textContent = 'Hồ Sơ Nhân Viên';
    const body = document.getElementById('staff-detail-body');
    body.innerHTML = '<div class="text-center py-5 text-muted"><i class="fa-solid fa-spinner fa-spin me-2"></i> Đang tải hồ sơ & nhật ký...</div>';
    detailModalInstance.show();

    try {
        const base = staffApiBase();
        const query = new URLSearchParams({id: String(id)});
        const res = await fetch(`${base}/staff/detail?${query}`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        const json = await res.json();
        if (requestId !== staffDetailRequest) return;
        if (!res.ok || !json.success || !json.data) {
            body.innerHTML = `<div class="alert alert-danger">${staffDetailText(json.message || 'Chưa thể tải hồ sơ nhân viên.')}</div>`;
            return;
        }
        const st = json.data;
        const stats = st.stats || {};
        title.textContent = `Hồ Sơ: ${st.fullname || 'Nhân viên'} (${st.staff_code || 'NV'})`;

        const logsHtml = (st.recent_logs && st.recent_logs.length)
            ? st.recent_logs.map(l => `
                <div class="audit-timeline-item ${['normal','warning','danger'].includes(l.severity) ? l.severity : 'normal'}">
                    <div class="d-flex justify-content-between">
                        <span class="fw-semibold small text-dark">${staffDetailText(l.summary)}</span>
                        <span class="text-muted" style="font-size:11px;">${staffDetailText(l.created_at)}</span>
                    </div>
                    <div class="text-muted" style="font-size:11.5px;">Phân hệ: <strong class="text-uppercase">${staffDetailText(l.module)}</strong> • Chứng từ: <strong>${staffDetailText(l.target_code || '--')}</strong></div>
                </div>
            `).join('')
            : '<div class="text-muted small py-3">Chưa có thao tác nào được ghi nhận cho nhân viên này.</div>';

        const shiftsHtml = (st.recent_shifts && st.recent_shifts.length)
            ? st.recent_shifts.map(sh => `
                <tr>
                    <td class="small fw-semibold">${staffDetailText(sh.shift_name)}</td>
                    <td class="small text-muted">${staffDetailText(sh.start_time)}</td>
                    <td class="small text-end fw-bold text-success">${Number(sh.total_revenue || 0).toLocaleString('vi-VN')}đ</td>
                    <td class="text-center"><span class="badge ${sh.status === 'open' ? 'bg-success' : 'bg-secondary'}">${sh.status === 'open' ? 'Đang mở' : 'Đã chốt'}</span></td>
                </tr>
            `).join('')
            : '<tr><td colspan="4" class="text-center text-muted small py-3">Chưa có lịch sử ca làm việc.</td></tr>';

        body.innerHTML = `
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded-3 text-center">
                        <div class="small text-muted">Đơn Hoàn Thành</div>
                        <div class="fs-5 fw-bold text-dark">${Number(stats.completed_orders || 0).toLocaleString('vi-VN')}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded-3 text-center">
                        <div class="small text-muted">Tổng Doanh Thu</div>
                        <div class="fs-5 fw-bold text-success">${Number(stats.total_sales || 0).toLocaleString('vi-VN')}đ</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded-3 text-center">
                        <div class="small text-muted">Đơn Hủy / Hoàn</div>
                        <div class="fs-5 fw-bold text-danger">${Number(stats.cancelled_orders || 0)}</div>
                    </div>
                </div>
            </div>
            <h6 class="fw-bold mb-3"><i class="fa-solid fa-clock-rotate-left text-primary me-1"></i> Dòng Thời Gian Thao Tác Gần Nhất</h6>
            <div class="mb-4" style="max-height: 240px; overflow-y: auto; padding-right: 6px;">${logsHtml}</div>
            <h6 class="fw-bold mb-2"><i class="fa-solid fa-business-time text-primary me-1"></i> Lịch Sử Ca Làm Việc Gần Đây</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-light"><tr><th>Tên Ca</th><th>Bắt Đầu</th><th class="text-end">Doanh Thu Ca</th><th class="text-center">Trạng Thái</th></tr></thead>
                    <tbody>${shiftsHtml}</tbody>
                </table>
            </div>
        `;
    } catch (err) {
        if (requestId === staffDetailRequest) {
            body.innerHTML = '<div class="alert alert-danger">Chưa thể tải hồ sơ nhân viên. Vui lòng thử lại hoặc đăng nhập lại nếu phiên đã hết hạn.</div>';
        }
    }
}

let auditRequestId = 0;
async function filterAuditLogs() {
    const requestId = ++auditRequestId;
    const params = new URLSearchParams({
        keyword: document.getElementById('log-filter-keyword').value.trim(),
        user_id: document.getElementById('log-filter-user').value,
        module: document.getElementById('log-filter-module').value,
        severity: document.getElementById('log-filter-severity').value,
        date_from: document.getElementById('log-filter-from')?.value || '',
        date_to: document.getElementById('log-filter-to')?.value || ''
    });
    const tbody = document.getElementById('audit-logs-tbody');
    if (params.get('date_from') && params.get('date_to') && params.get('date_from') > params.get('date_to')) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger py-4">Ngày bắt đầu không được sau ngày kết thúc.</td></tr>';return;
    }
    tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">Đang lọc dữ liệu...</td></tr>';
    try {
        const res = await fetch(staffApiBase() + '/staff/filterLogs?' + params.toString(), {headers:{Accept:'application/json'},cache:'no-store'});
        const data = await res.json();
        if (requestId !== auditRequestId) return;
        if (!res.ok || !data.success || !Array.isArray(data.logs)) throw new Error(data.message || 'Không thể tải nhật ký.');
        if (!data.logs.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">Không tìm thấy nhật ký phù hợp.</td></tr>';return;
        }
        tbody.innerHTML = data.logs.map(l => {
            const sev = ['danger','warning','normal'].includes(l.severity) ? l.severity : 'normal';
            const label = {danger:'Nhạy cảm',warning:'Lưu ý',normal:'Bình thường'}[sev];
            const e = staffDetailText;
            return `<tr><td class="small text-muted fw-semibold">${e(l.created_at)}</td><td><div class="fw-bold small">${e(l.actor_name)}</div><span class="badge bg-light text-secondary border">${e(l.actor_role)}</span></td><td class="small">${e(l.branch_name || '—')}</td><td><span class="badge bg-primary-subtle text-primary text-uppercase">${e(l.module)}</span></td><td class="fw-bold small">${e(l.target_code || '—')}</td><td class="small">${e(l.summary)}</td><td class="text-center"><span class="badge audit-severity-${sev} rounded-pill">${label}</span></td></tr>`;
        }).join('');
    } catch (err) {
        if (requestId === auditRequestId) tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger py-4">'+staffDetailText(err.message || 'Không thể lọc nhật ký.')+'</td></tr>';
    }
}
function resetAuditFilter() {
    for (const id of ['keyword','user','module','severity','from','to']) {
        const el = document.getElementById('log-filter-'+id); if (el) el.value = '';
    }
    filterAuditLogs();
}

function openBranchModal(branch = null) {
    document.getElementById('branchForm').reset();
    document.getElementById('branch-form-error').classList.add('d-none');
    if (branch) {
        document.getElementById('branchModalTitle').textContent = 'Cập Nhật Chi Nhánh';
        document.getElementById('branch-id').value = branch.id;
        document.getElementById('branch-code').value = branch.branch_code;
        document.getElementById('branch-name').value = branch.branch_name;
        document.getElementById('branch-address').value = branch.address || '';
        document.getElementById('branch-phone').value = branch.phone || '';
        document.getElementById('branch-status').value = branch.status;
    } else {
        document.getElementById('branchModalTitle').textContent = 'Thêm Chi Nhánh Mới';
        document.getElementById('branch-id').value = 0;
    }
    branchModalInstance.show();
}

async function submitBranchForm(e) {
    e.preventDefault();
    const form = e.target;
    const submit = form.querySelector('[type="submit"]');
    const error = document.getElementById('branch-form-error');
    error.classList.add('d-none'); submit.disabled = true;
    try {
        const res = await fetch(staffApiBase() + '/staff/saveBranch', { method:'POST', body:new FormData(form) });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Không thể lưu chi nhánh.');
        branchModalInstance.hide();
        location.reload();
    } catch (err) {error.textContent=err.message || 'Không thể lưu chi nhánh. Vui lòng thử lại.';error.classList.remove('d-none');}
    finally {submit.disabled=false;}
}
