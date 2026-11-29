</main>
</div>

<!-- GLOBAL SAAS CUSTOM MODAL (ALERT & CONFIRM) -->
<div class="modal fade" id="globalSaasModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-body p-4 text-center">
                <div id="saas-modal-icon" class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle" style="width: 56px; height: 56px; font-size: 24px;"></div>
                <h5 id="saas-modal-title" class="fw-bold text-dark mb-2">Thông báo</h5>
                <p id="saas-modal-message" class="text-muted small mb-4"></p>
                <div id="saas-modal-actions" class="d-flex justify-content-center gap-2"></div>
            </div>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/apexcharts@3.45.1/dist/apexcharts.min.js"></script>

<script>
    // Bộ điều khiển Custom Modal chuẩn SaaS dùng chung toàn hệ thống
    let globalSaasModalObj = null;

    document.addEventListener("DOMContentLoaded", function() {
        const modalEl = document.getElementById('globalSaasModal');
        if (modalEl) {
            globalSaasModalObj = new bootstrap.Modal(modalEl);
        }

        // Tự động ẩn Alert thông báo sau 3.5 giây
        document.querySelectorAll('.alert').forEach(function(alert) {
            setTimeout(function() {
                alert.style.transition = "opacity 0.5s ease";
                alert.style.opacity = "0";
                setTimeout(() => alert.remove(), 500);
            }, 3500);
        });
    });

    function showCustomAlert(message, title = 'Thông báo', type = 'info', onClose = null) {
        if (!globalSaasModalObj) return;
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
        document.getElementById('saas-modal-actions').innerHTML = `
            <button type="button" id="saas-alert-ok-btn" class="btn ${st.btn} rounded-pill px-4 fw-semibold">Đã hiểu</button>
        `;

        document.getElementById('saas-alert-ok-btn').onclick = () => {
            globalSaasModalObj.hide();
            if (typeof onClose === 'function') onClose();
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
        document.getElementById('saas-modal-actions').innerHTML = `
            <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">${cancelText}</button>
            <button type="button" id="saas-confirm-yes-btn" class="btn ${st.btn} rounded-pill px-4 fw-semibold">${confirmText}</button>
        `;

        document.getElementById('saas-confirm-yes-btn').onclick = () => {
            globalSaasModalObj.hide();
            if (typeof onConfirm === 'function') onConfirm();
        };

        globalSaasModalObj.show();
    }
</script>
</body>
</html>