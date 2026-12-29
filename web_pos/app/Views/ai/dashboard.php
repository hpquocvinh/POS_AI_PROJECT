<?php
require_once __DIR__ . '/../layouts/header.php';
$mode = ($mode ?? 'forecast') === 'trends' ? 'trends' : 'forecast';
$branchId = (int)($branchId ?? 0);
$isTrends = $mode === 'trends';
$aiBranchLabel = $branchId > 0 ? 'Chi nhánh #' . $branchId : 'Toàn chuỗi';
foreach (($headerBranches ?? []) as $br) {
    if ((int)$br['id'] === $branchId) { $aiBranchLabel = $br['branch_name']; break; }
}
?>
<link rel="stylesheet" href="<?= $assetBase ?>/css/analytics.css?v=20261229-10">

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><?= $isTrends ? 'Phân tích xu hướng kinh doanh' : 'Dự báo doanh thu & nhu cầu nguyên liệu' ?> <span class="badge bg-primary align-middle ms-1" style="font-size:.62em">AI</span></h4>
        <p class="text-muted small mb-0">Xem kết quả kinh doanh, dự báo nhu cầu và các đề xuất dựa trên giao dịch đã ghi nhận.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge bg-light text-dark border"><i class="fa-solid fa-store text-primary me-1"></i> <?= htmlspecialchars($aiBranchLabel, ENT_QUOTES, 'UTF-8') ?></span>
        <label class="small text-muted" for="ai-range"><?= $isTrends ? 'Khoảng phân tích' : 'Lịch sử đầu vào' ?></label>
        <select id="ai-range" class="form-select form-select-sm" style="width:auto"><option value="7">7 ngày</option><option value="14">14 ngày</option><option value="15">15 ngày</option><option value="30">30 ngày</option><option value="90" selected>90 ngày</option><option value="180">180 ngày</option><option value="365">365 ngày</option></select>
        <?php if (!$isTrends): ?><label class="small text-muted" for="ai-horizon">Dự báo</label><select id="ai-horizon" class="form-select form-select-sm" style="width:auto"><option value="7" selected>7 ngày tới</option><option value="14">14 ngày tới</option><option value="30">30 ngày tới</option></select><?php endif; ?>
        <button class="btn btn-outline-success btn-sm" id="btn-ai-excel" disabled type="button"><i class="fa-solid fa-file-excel me-1"></i> Xuất Excel</button>
        <button class="btn btn-outline-secondary btn-sm" id="btn-ai-pdf" disabled type="button"><i class="fa-solid fa-file-pdf me-1"></i> PDF</button>
        <button class="btn btn-primary btn-sm rounded-pill px-3" id="btn-run-ai"><i class="fa-solid fa-play me-1"></i> Chạy phân tích</button>
    </div>
</div>
<div class="small text-muted mb-3" id="ai-report-meta"><?= htmlspecialchars($aiBranchLabel, ENT_QUOTES, 'UTF-8') ?> · Khoảng dữ liệu: 90 ngày · Chưa chạy phân tích</div>

<div class="row g-3 mb-3" id="ai-kpi-row">
    <div class="col-12 col-md-4"><div class="card-custom p-3 h-100"><div class="small text-muted">Trạng thái phân tích</div><div class="fw-bold mt-2" id="ai-status">Chưa chạy</div></div></div>
    <div class="col-12 col-md-4"><div class="card-custom p-3 h-100"><div class="small text-muted"><?= $isTrends ? 'Đơn được phân tích' : 'Số ngày dữ liệu hợp lệ' ?></div><div class="fs-4 fw-bold mt-2" id="ai-observations">—</div></div></div>
    <div class="col-12 col-md-4"><div class="card-custom p-3 h-100"><div class="small text-muted"><?= $isTrends ? 'Tỷ lệ hủy / hoàn' : 'Độ dài dự báo' ?></div><div class="fs-4 fw-bold mt-2" id="ai-secondary">—</div></div></div>
</div>
<div class="row g-3">
    <?php if ($isTrends): ?>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-3">Cơ hội bán kèm <span class="badge bg-primary ms-1">AI</span></h6><div id="ai-combos" class="r4-offers text-muted small">Chưa có dữ liệu.</div></div></div>
    <div class="col-12 col-lg-6"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Khung giờ cao điểm</h6><div id="ai-hours-chart"></div><div id="ai-peak-hours" class="text-muted small">Chưa có dữ liệu.</div></div></div>
    <div class="col-12 col-lg-6"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Tỷ trọng đơn theo kênh</h6><div id="ai-trends-channel-chart"></div><div id="ai-channels" class="text-muted small">Chưa có dữ liệu.</div></div></div>
    <div class="col-12 col-lg-5"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Sản phẩm bán tốt</h6><div id="ai-trends-chart"></div><div id="ai-top-summary"></div></div></div>
    <div class="col-12 col-lg-7"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Hiệu quả thực đơn <span class="badge bg-primary ms-1">AI</span></h6><div id="ai-menu-matrix" class="r4-menu-matrix"><span class="text-muted">Chưa có dữ liệu.</span></div></div></div>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-3">Ngày bán cần chú ý <span class="badge bg-primary">AI</span></h6><div id="ai-anomalies" aria-live="polite">Chạy phân tích để đối chiếu doanh thu.</div><p class="small text-muted mb-0">So sánh ngày đã kết thúc với 4–8 ngày cùng thứ trước đó. Đây là dấu hiệu cần kiểm tra, không phải kết luận sai phạm.</p></div></div>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-3">Bảng chi tiết sản phẩm & lãi gộp</h6><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Sản phẩm</th><th class="text-end">Số lượng</th><th>Phân loại</th><th class="text-end">Lãi gộp / đơn vị</th></tr></thead><tbody id="ai-products"><tr><td colspan="4" class="text-muted">Chưa có dữ liệu.</td></tr></tbody></table></div></div></div>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-3">Cách hiểu chỉ số & phân loại thực đơn</h6>
        <div class="r3-ai-definition mb-3">
            <div><strong>Độ hỗ trợ (Support)</strong>Tỷ lệ đơn hoàn tất có cả hai món trên tổng số đơn dùng để phân tích.</div>
            <div><strong>Độ tin cậy (Confidence)</strong>Trong các đơn có món A, tỷ lệ đơn cũng mua món B; phụ thuộc chiều gợi ý A → B.</div>
            <div><strong>Độ nâng (Lift)</strong>Khả năng mua B khi mua A so với tỷ lệ mua B nói chung. Lớn hơn 1 cho thấy hai món có liên hệ dương, không chứng minh nguyên nhân.</div>
        </div>
        <div class="small text-muted mb-3">Support và Confidence hiển thị theo phần trăm. Chỉ gợi ý combo khi vượt qua các điều kiện thống kê của hệ thống; cặp tham khảo không phải combo đã xác nhận.</div>
        <h6 class="fw-semibold mb-2">Phân loại hiệu quả thực đơn (Menu Engineering)</h6>
        <div class="r3-ai-definition">
            <div><strong>Ngôi sao (Star)</strong>Bán nhiều và lãi gộp mỗi món cao — duy trì chất lượng, ưu tiên giới thiệu.</div>
            <div><strong>Món chủ lực (Plowhorse)</strong>Bán nhiều nhưng lãi gộp thấp — cân nhắc giá bán và giá vốn.</div>
            <div><strong>Tiềm năng (Puzzle)</strong>Bán ít nhưng lãi gộp cao — thử tăng độ nhận diện, giới thiệu món.</div>
            <div><strong>Kém hiệu quả (Dog)</strong>Bán ít và lãi gộp thấp — rà soát món trước khi quyết định giữ hay thay đổi.</div>
        </div>
        <div class="small text-muted mt-3">Mức cao/thấp so với trung vị của các món trong tập dữ liệu phân tích. Món chưa có giá vốn không được phân nhóm lợi nhuận.</div>
    </div></div>
    <?php else: ?>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-3">Kế hoạch nhập nguyên liệu <span class="badge bg-primary ms-1">AI</span></h6><div id="ai-stock-summary"></div><div id="ai-stock-priority" class="r4-stock-priority"></div><div id="ai-expiry-risk" aria-live="polite"></div><details class="r4-details" open><summary>Chi tiết nhu cầu, tồn và số lượng cần nhập</summary><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Nguyên liệu</th><th>Chi nhánh</th><th class="text-end">Nhu cầu dự báo</th><th class="text-end">Tồn dùng được</th><th class="text-end">Tồn an toàn</th><th class="text-end">Đề xuất nhập</th><th>Trạng thái</th></tr></thead><tbody id="ai-reorder"><tr><td colspan="7" class="text-muted">Chưa có dữ liệu.</td></tr></tbody></table></div></details></div></div>
    <div class="col-12 col-lg-8"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Biểu đồ dự báo doanh thu thuần <span class="badge bg-primary ms-1">AI</span></h6><div id="ai-forecast-chart"></div><div id="ai-revenue" class="text-muted small">Chưa có kết quả.</div></div></div>
    <div class="col-12 col-lg-4"><div class="card-custom p-4 h-100"><h6 id="ai-share-title" class="fw-bold mb-3">Tỷ trọng doanh thu dự báo theo ngày</h6><div id="ai-revenue-pie-chart"></div><div id="ai-quality-summary"></div></div></div>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-3">Đối chiếu dự báo với doanh thu lịch sử</h6><div id="ai-backtest-chart"></div><div id="ai-model-comparison"></div></div></div>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-3">Dự báo sản lượng theo sản phẩm</h6><div class="text-muted small mb-2">Sản lượng quy đổi theo kích cỡ chuẩn để dự tính nguyên liệu.</div><div id="ai-demand-chart"></div><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Sản phẩm</th><th>Chi nhánh</th><th>Trạng thái</th><th class="text-end">Nhu cầu (phần quy đổi)</th><th class="text-end">Sai số tuyệt đối (MAE)</th><th class="text-end">Sai số phần trăm (MAPE)</th><th class="text-end">Sai số có trọng số (WAPE)</th></tr></thead><tbody id="ai-demand-products"><tr><td colspan="7" class="text-muted">Chưa có dữ liệu.</td></tr></tbody></table></div></div></div>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-2">Giới hạn dữ liệu & mô hình</h6><div id="ai-limitations" class="small text-muted">Chưa có dữ liệu.</div></div></div>
    <div class="col-12"><div class="card-custom p-4"><h6 class="fw-bold mb-3">Cách đọc sai số dự báo</h6><div class="r3-ai-definition">
        <div><strong>Sai số tuyệt đối trung bình (MAE)</strong>Chênh lệch tuyệt đối trung bình giữa dự báo và thực tế, tính bằng đồng đối với doanh thu hoặc số lượng đối với sản phẩm. Giá trị nhỏ hơn thường tốt hơn.</div>
        <div><strong>Sai số phần trăm tuyệt đối trung bình (MAPE)</strong>Chênh lệch tuyệt đối trung bình tính theo phần trăm. Khi mức bán thực tế rất nhỏ, chỉ số có thể tăng rất cao. Không phải tỷ lệ chính xác.</div>
        <div><strong>Sai số có trọng số (WAPE)</strong>Tổng chênh lệch tuyệt đối chia tổng mức bán thật. Giảm ảnh hưởng của từng ngày bán thấp, không loại ngày bán bằng 0.</div>
    </div></div></div>
    <?php endif; ?>
</div>
<link rel="stylesheet" href="<?= $assetBase ?>/css/ai-report.css?v=20261229-10">
<script>
window.SMART_AI_REPORT = {
    base: <?= json_encode(BASE_URL, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
    branchId: <?= $branchId ?>,
    branchLabel: <?= json_encode($aiBranchLabel, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
    mode: <?= json_encode($mode) ?>,
    canCreate: <?= $currentUserRole === 'admin' ? 'true' : 'false' ?>
};
</script>
<script src="<?= $assetBase ?>/js/ai-business.js?v=20261229-10"></script>
<script src="<?= $assetBase ?>/js/ai-export.js?v=20261229-10"></script>
<script src="<?= $assetBase ?>/js/ai-report.js?v=20261229-10"></script>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
