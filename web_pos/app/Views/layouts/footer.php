</main>
</div>

<!-- GLOBAL SAAS CUSTOM MODAL (ALERT & CONFIRM) -->
<div class="modal fade" id="globalSaasModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-body p-4 text-center">
                <div id="saas-modal-icon" class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle" style="width: 56px; height: 56px; font-size: 24px;"></div>
                <h5 id="saas-modal-title" class="fw-bold text-dark mb-2">Thông báo</h5>
                <p id="saas-modal-message" class="text-muted small mb-3"></p>
                <textarea id="saas-modal-input" class="form-control rounded-3 mb-3" rows="3" style="display:none" aria-label="Nội dung nhập"></textarea>
                <div id="saas-modal-actions" class="d-flex justify-content-center gap-2"></div>
            </div>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/apexcharts@3.45.1/dist/apexcharts.min.js"></script>

<script src="<?= rtrim(BASE_URL, '/') ?>/js/modal-flow.js?v=20261229-10"></script>
<script src="<?= rtrim(BASE_URL, '/') ?>/js/layout.js?v=20261229-10"></script>
<script src="<?= rtrim(BASE_URL, '/') ?>/js/responsive.js?v=20261229-10"></script>
</body>
</html>