// Điều hướng chi nhánh và các hộp thoại dùng chung. Bootstrap được nạp trước file này.
async function handleGlobalBranchChange(sel) {
            const branchId = sel.value;
            const fd = new FormData();
            fd.append('branch_id', branchId);
            fd.append('scope',sel.dataset.scope||'report');
            sel.disabled=true;
            if (sel.dataset.scope==='working') {
                const decision = await showCustomActionDialog({title:'Chuyển chi nhánh làm việc',message:'Hãy hoàn tất hoặc lưu đơn đang thao tác trước khi chuyển.',type:'warning',confirmText:'Chuyển chi nhánh'});
                if (!decision.confirmed) {sel.value=sel.dataset.current;sel.disabled=false;return;}
            }

            try {
                const res = await fetch(window.SMART_LAYOUT_BASE + '/staff/switchBranch', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    if(sel.dataset.scope==='working') localStorage.setItem('pos_selected_branch', branchId);
                    location.reload();
                } else if (typeof showCustomAlert === 'function') {
                    showCustomAlert(data.message || 'Không thể chuyển chi nhánh!', 'Thông báo', 'warning');
                }
            } catch (e) {
                console.error(e);
                showCustomAlert('Không thể chuyển chi nhánh. Vui lòng thử lại.','Thông báo','warning');
            } finally {sel.disabled=false;sel.value=sel.dataset.current;}
        }

// Bộ điều khiển Custom Modal chuẩn SaaS dùng chung toàn hệ thống
    let globalSaasModalObj = null;

    document.addEventListener("DOMContentLoaded", function() {
        const modalEl = document.getElementById('globalSaasModal');
        if (modalEl) {
            globalSaasModalObj = new bootstrap.Modal(modalEl);
        }

        // Tự động ẩn Alert thông báo sau 3.5 giây
        document.querySelectorAll('[data-auto-dismiss]').forEach(function(alert) {
            setTimeout(function() {
                alert.style.transition = "opacity 0.5s ease";
                alert.style.opacity = "0";
                setTimeout(() => alert.remove(), 500);
            }, 3500);
        });
    });

    function showCustomAlert(message, title = 'Thông báo', type = 'info', onClose = null) {
        if (!globalSaasModalObj) return;
        if (!onClose && window.smartNotice) { window.smartNotice(message,title,type); return; }
        const styles = {
            success: { bg: 'bg-success-subtle text-success', icon: 'fa-circle-check', btn: 'btn-success' },
            warning: { bg: 'bg-warning-subtle text-warning', icon: 'fa-triangle-exclamation', btn: 'btn-warning text-dark' },
            danger:  { bg: 'bg-danger-subtle text-danger',   icon: 'fa-circle-xmark', btn: 'btn-danger' },
            info:    { bg: 'bg-primary-subtle text-primary', icon: 'fa-circle-info',  btn: 'btn-primary' }
        };
        const st = styles[type] || styles.info;

        const iconEl = document.getElementById('saas-modal-icon');
        iconEl.className = `mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle ${st.bg}`;
        iconEl.innerHTML = `<i class="fa-solid ${st.icon}"></i>`;

        document.getElementById('saas-modal-title').textContent = title;
        document.getElementById('saas-modal-message').textContent = message;
        const modalInput = document.getElementById('saas-modal-input');
        modalInput.value = '';
        modalInput.style.display = 'none';
        document.getElementById('saas-modal-actions').innerHTML = `
            <button type="button" id="saas-alert-ok-btn" class="btn ${st.btn} rounded-pill px-4 fw-semibold">Đã hiểu</button>
        `;

        document.getElementById('saas-alert-ok-btn').onclick = () => {
            if (typeof onClose === 'function') document.getElementById('globalSaasModal').addEventListener('hidden.bs.modal',onClose,{once:true});
            globalSaasModalObj.hide();
        };

        globalSaasModalObj.show();
    }

    function showCustomConfirm({ title = 'Xác nhận thao tác', message = '', type = 'primary', confirmText = 'Xác nhận', cancelText = 'Hủy', onConfirm = null }) {
        if (!globalSaasModalObj) return;
        const styles = {
            danger:  { bg: 'bg-danger-subtle text-danger',   icon: 'fa-triangle-exclamation', btn: 'btn-danger' },
            warning: { bg: 'bg-warning-subtle text-warning', icon: 'fa-circle-exclamation',   btn: 'btn-warning text-dark' },
            primary: { bg: 'bg-primary-subtle text-primary', icon: 'fa-circle-question',      btn: 'btn-primary' }
        };
        const st = styles[type] || styles.primary;

        const iconEl = document.getElementById('saas-modal-icon');
        iconEl.className = `mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle ${st.bg}`;
        iconEl.innerHTML = `<i class="fa-solid ${st.icon}"></i>`;

        document.getElementById('saas-modal-title').textContent = title;
        document.getElementById('saas-modal-message').textContent = message;
        const modalInput = document.getElementById('saas-modal-input');
        modalInput.value = '';
        modalInput.style.display = 'none';
        document.getElementById('saas-modal-actions').innerHTML = `
            <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">${cancelText}</button>
            <button type="button" id="saas-confirm-yes-btn" class="btn ${st.btn} rounded-pill px-4 fw-semibold">${confirmText}</button>
        `;

        document.getElementById('saas-confirm-yes-btn').onclick = () => {
            if (typeof onConfirm === 'function') document.getElementById('globalSaasModal').addEventListener('hidden.bs.modal',onConfirm,{once:true});
            globalSaasModalObj.hide();
        };

        globalSaasModalObj.show();
    }

    // Hộp thoại xác nhận/nhập lý do dùng chung, không gọi prompt/confirm native của trình duyệt.
    function showCustomActionDialog({
        title = 'Xác nhận thao tác',
        message = '',
        type = 'primary',
        confirmText = 'Xác nhận',
        cancelText = 'Hủy',
        inputLabel = '',
        placeholder = 'Nhập nội dung...',
        required = false
    } = {}) {
        if (!globalSaasModalObj) return Promise.resolve({ confirmed: false, value: '' });

        const styles = {
            danger:  { bg: 'bg-danger-subtle text-danger', icon: 'fa-triangle-exclamation', btn: 'btn-danger' },
            warning: { bg: 'bg-warning-subtle text-warning', icon: 'fa-circle-exclamation', btn: 'btn-warning text-dark' },
            primary: { bg: 'bg-primary-subtle text-primary', icon: 'fa-circle-question', btn: 'btn-primary' }
        };
        const st = styles[type] || styles.primary;
        const iconEl = document.getElementById('saas-modal-icon');
        const inputEl = document.getElementById('saas-modal-input');
        iconEl.className = `mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle ${st.bg}`;
        iconEl.innerHTML = `<i class="fa-solid ${st.icon}"></i>`;
        document.getElementById('saas-modal-title').textContent = title;
        document.getElementById('saas-modal-message').textContent = message;
        inputEl.value = '';
        inputEl.classList.remove('is-invalid');
        inputEl.placeholder = placeholder;
        inputEl.setAttribute('aria-label', inputLabel || 'Nội dung nhập');
        inputEl.style.display = inputLabel ? '' : 'none';

        return new Promise(resolve => {
            let settled = false;
            const modalEl = document.getElementById('globalSaasModal');
            const finish = result => {
                if (settled) return;
                settled = true;
                modalEl.removeEventListener('hidden.bs.modal', onHidden);
                resolve(result);
            };
            let result = { confirmed: false, value: '' };
            const onHidden = () => finish(result);
            modalEl.addEventListener('hidden.bs.modal', onHidden, { once: true });

            document.getElementById('saas-modal-actions').innerHTML = `
                <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">${cancelText}</button>
                <button type="button" id="saas-action-confirm-btn" class="btn ${st.btn} rounded-pill px-4 fw-semibold">${confirmText}</button>
            `;
            document.getElementById('saas-action-confirm-btn').onclick = () => {
                const value = inputEl.value.trim();
                if (required && !value) {
                    inputEl.classList.add('is-invalid');
                    inputEl.focus();
                    return;
                }
                inputEl.classList.remove('is-invalid');
                result = { confirmed: true, value };
                globalSaasModalObj.hide();
            };
            globalSaasModalObj.show();
            if (inputLabel) setTimeout(() => inputEl.focus(), 150);
        });
    }
