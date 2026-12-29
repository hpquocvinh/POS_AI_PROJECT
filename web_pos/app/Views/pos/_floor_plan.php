<?php // Hộp thoại quản lý sơ đồ; danh sách và trạng thái được tải từ API. ?>
<div class="modal fade" id="floorPlanConfigModal" tabindex="-1" aria-labelledby="fp-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable fp-dialog">
        <div class="modal-content fp-content">
            <div class="modal-header fp-header">
                <div class="d-flex align-items-center gap-3">
                    <span class="fp-header-icon"><i class="bi bi-grid-3x3-gap-fill"></i></span>
                    <div>
                        <h5 class="modal-title fw-bold" id="fp-modal-title">Cấu hình sơ đồ bàn</h5>
                        <div class="small text-muted"><?= htmlspecialchars($posBranchLabel ?? 'Chi nhánh đang chọn', ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body fp-body">
                <div id="fp-feedback" class="fp-feedback d-none" role="status" aria-live="polite"></div>
                <div id="fp-confirmation" class="fp-confirmation d-none" role="group" aria-labelledby="fp-confirm-title">
                    <div class="d-flex gap-3 align-items-start">
                        <i class="bi bi-exclamation-triangle-fill text-danger"></i>
                        <div class="flex-grow-1">
                            <strong id="fp-confirm-title">Xác nhận xóa hoặc khóa</strong>
                            <p class="small mb-2" id="fp-confirm-message"></p>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-danger btn-sm" id="fp-confirm-yes">Xác nhận</button>
                                <button type="button" class="btn btn-light border btn-sm" id="fp-confirm-no">Hủy</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="fp-layout">
                    <section class="fp-panel">
                        <div class="fp-panel-head">
                            <div><h6 class="mb-1 fw-bold"><i class="bi bi-layers me-2 text-primary"></i>Khu vực</h6><small class="text-muted" id="fp-area-count">Đang tải…</small></div>
                            <button class="btn btn-sm btn-outline-primary" type="button" id="fp-new-area"><i class="bi bi-plus-lg"></i> Thêm</button>
                        </div>
                        <form id="fp-area-form" class="fp-form">
                            <div class="fp-form-label" id="fp-area-form-title">Thêm khu vực</div>
                            <input type="hidden" id="fp-area-id">
                            <label class="form-label small fw-semibold" for="fp-area-name">Tên khu vực</label>
                            <input class="form-control" id="fp-area-name" placeholder="Ví dụ: Tầng 1" required maxlength="100">
                            <div class="fp-form-actions">
                                <button type="submit" class="btn btn-primary btn-sm" id="fp-save-area"><i class="bi bi-check2"></i> Lưu khu vực</button>
                                <button type="button" class="btn btn-light border btn-sm d-none" id="fp-reset-area">Hủy sửa</button>
                            </div>
                        </form>
                        <div class="fp-list-title">Danh sách khu vực</div>
                        <div id="fp-area-list" class="fp-list fp-areas" aria-live="polite"></div>
                    </section>
                    <section class="fp-panel">
                        <div class="fp-panel-head">
                            <div><h6 class="mb-1 fw-bold"><i class="bi bi-table me-2 text-primary"></i>Bàn &amp; điểm bán</h6><small class="text-muted" id="fp-table-count">Đang tải…</small></div>
                            <button class="btn btn-sm btn-outline-primary" type="button" id="fp-new-table"><i class="bi bi-plus-lg"></i> Thêm bàn</button>
                        </div>
                        <form id="fp-table-form" class="fp-form">
                            <div class="fp-form-label" id="fp-table-form-title">Thêm bàn / điểm bán</div>
                            <input type="hidden" id="fp-table-id">
                            <div class="fp-form-grid">
                                <div><label for="fp-table-area" class="form-label small fw-semibold">Khu vực</label><select id="fp-table-area" class="form-select" required></select></div>
                                <div><label for="fp-table-type" class="form-label small fw-semibold">Kênh bán</label><select id="fp-table-type" class="form-select"><option value="dine_in">Tại chỗ</option><option value="takeaway">Mang về</option><option value="online">Đơn online</option></select></div>
                                <div class="fp-name-field"><label for="fp-table-name" class="form-label small fw-semibold">Tên bàn / điểm bán</label><input id="fp-table-name" class="form-control" placeholder="Ví dụ: Bàn 01" required maxlength="50"></div>
                            </div>
                            <div class="fp-form-actions">
                                <button type="submit" class="btn btn-primary btn-sm" id="fp-save-table"><i class="bi bi-check2"></i> Lưu bàn</button>
                                <button type="button" class="btn btn-light border btn-sm d-none" id="fp-reset-table">Hủy sửa</button>
                            </div>
                        </form>
                        <div class="fp-list-title d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span>Danh sách bàn</span>
                            <span id="fp-filter-count" class="small text-muted"></span>
                        </div>
                        <div class="fp-filter">
                            <select id="fp-area-filter" class="form-select form-select-sm" aria-label="Lọc khu vực"><option value="">Tất cả khu vực</option></select>
                            <div class="input-group input-group-sm"><span class="input-group-text bg-white"><i class="bi bi-search"></i></span><input class="form-control" id="fp-table-search" placeholder="Tìm tên bàn" aria-label="Tìm tên bàn"></div>
                        </div>
                        <div id="fp-table-list" class="fp-list fp-tables" aria-live="polite"></div>
                    </section>
                </div>
            </div>
            <div class="modal-footer fp-footer">
                <div class="small text-muted" id="fp-footer-note">Các mục có dữ liệu giao dịch sẽ được khóa để giữ lịch sử.</div>
                <button type="button" class="btn btn-dark px-4" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>
