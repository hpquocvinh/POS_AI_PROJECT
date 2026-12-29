<?php
require_once __DIR__ . '/../layouts/header.php';
$summary = $summary ?? [];
$revenueTrend = $revenueTrend ?? [];
$topProducts = $topProducts ?? [];
$inventoryAlerts = $inventoryAlerts ?? [];
$nearExpiryBatches = $nearExpiryBatches ?? [];
$cancellationSummary = $cancellationSummary ?? ['total' => 0, 'cancelled' => 0, 'rate' => 0];
$money = function ($value) { return number_format((float)$value, 0, ',', '.') . 'đ'; };
$trendLabels = array_column($revenueTrend, 'label');
$trendValues = array_map(function ($row) { return (float)$row['revenue']; }, $revenueTrend);
$trendOrders = array_map(function ($row) { return (int)$row['orders']; }, $revenueTrend);
?>
<link rel="stylesheet" href="<?= $assetBase ?>/css/analytics.css?v=20261229-10">

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Tổng quan vận hành</h4>
        <div class="text-muted small">Số liệu được tổng hợp trực tiếp từ các giao dịch và tồn kho hiện có.</div>
    </div>
    <?php
        $dashboardBranchLabel = 'Toàn chuỗi';
        if ((int)$branchId > 0) {
            foreach (($branches ?? []) as $branch) {
                if ((int)$branch['id'] === (int)$branchId) { $dashboardBranchLabel = $branch['branch_name']; break; }
            }
            if (($currentRole ?? '') !== 'admin') $dashboardBranchLabel = $_SESSION['user']['branch_name'] ?? $dashboardBranchLabel;
        }
    ?>
    <div class="d-flex flex-wrap align-items-center gap-2"><span class="badge bg-light text-dark border px-3 py-2"><i class="fa-solid fa-store text-primary me-1"></i> Đang xem: <?= htmlspecialchars($dashboardBranchLabel, ENT_QUOTES, 'UTF-8') ?> · Đổi tại thanh trên cùng</span><form method="get" class="d-flex align-items-center gap-2"><label class="small text-muted" for="dashboard-range">Khoảng dữ liệu</label><select id="dashboard-range" name="days" class="form-select form-select-sm" onchange="this.form.submit()"><option value="7" <?= $rangeDays === 7 ? 'selected' : '' ?>>7 ngày</option><option value="14" <?= $rangeDays === 14 ? 'selected' : '' ?>>14 ngày</option><option value="15" <?= $rangeDays === 15 ? 'selected' : '' ?>>15 ngày</option><option value="30" <?= $rangeDays === 30 ? 'selected' : '' ?>>30 ngày</option><option value="90" <?= $rangeDays === 90 ? 'selected' : '' ?>>90 ngày</option><option value="180" <?= $rangeDays === 180 ? 'selected' : '' ?>>180 ngày</option><option value="365" <?= $rangeDays === 365 ? 'selected' : '' ?>>365 ngày</option></select></form></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3"><div class="card-custom p-3 h-100"><div class="small text-muted text-uppercase fw-semibold">Doanh thu thuần hôm nay</div><div class="fs-4 fw-bold mt-2"><?= $money($summary['today_revenue'] ?? 0) ?></div><div id="revenueSpark" style="height:55px"></div><div class="text-muted" style="font-size:10px">Xu hướng <?= (int)$rangeDays ?> ngày</div><div class="small text-muted mt-1">Hôm qua: <?= $money($summary['yesterday_revenue'] ?? 0) ?></div></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="card-custom p-3 h-100"><div class="small text-muted text-uppercase fw-semibold">Đơn hoàn tất hôm nay</div><div class="fs-4 fw-bold mt-2"><?= number_format((int)($summary['today_orders'] ?? 0)) ?></div><div class="r4-order-week" aria-label="Số đơn hoàn tất trong 7 ngày gần nhất"><?php $weekOrders=array_slice($trendOrders,-7); $weekLabels=array_slice($trendLabels,-7); $weekMax=max(1,...$weekOrders); foreach ($weekOrders as $i=>$count): ?><div title="<?= htmlspecialchars($weekLabels[$i],ENT_QUOTES) ?>: <?= (int)$count ?> đơn"><strong><?= (int)$count ?></strong><div class="r4-mini-track"><span style="height:<?= round($count/$weekMax*100) ?>%"></span></div><?= htmlspecialchars($weekLabels[$i],ENT_QUOTES) ?></div><?php endforeach; ?></div><div class="text-muted" style="font-size:10px">Số đơn mỗi ngày · 7 ngày gần nhất</div><div class="small text-muted mt-1">Giá trị đơn trung bình: <?= $money($summary['average_order_value'] ?? 0) ?></div></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="card-custom p-3 h-100 d-flex flex-column"><div class="small text-muted text-uppercase fw-semibold">Nguyên liệu dưới định mức</div><div class="fs-4 fw-bold mt-2"><?= number_format((int)($summary['low_stock_ingredients'] ?? 0)) ?></div><div class="small text-muted mt-1"><?= (int)($summary['low_stock_ingredients']??0) ?> / <?= (int)($summary['total_stock_ingredients']??0) ?> mục nguyên liệu theo chi nhánh</div><div class="progress mt-3" style="height:8px"><div class="progress-bar bg-danger" style="width:<?= min(100,round(100*($summary['low_stock_ingredients']??0)/max(1,$summary['total_stock_ingredients']??0))) ?>%"></div></div><div class="mt-auto pt-3"><a class="w-100 btn btn-sm <?= (int)($summary['low_stock_ingredients'] ?? 0)>0?'btn-outline-danger':'btn-outline-secondary' ?> mt-3" href="<?= BASE_URL ?>/product?tab=ingredients"><i class="fa-solid fa-box me-1"></i> Kiểm tra tồn kho</a></div></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="card-custom p-3 h-100"><div class="small text-muted text-uppercase fw-semibold">Tỷ lệ đơn hủy / hoàn</div><div class="fs-4 fw-bold mt-2"><?= number_format((float)($cancellationSummary['rate'] ?? 0), 2) ?>%</div><div id="cancelRatioChart" style="min-height:75px"></div><div class="small text-muted mt-1"><?= (int)$rangeDays ?> ngày gần nhất · <?= (int)($cancellationSummary['cancelled'] ?? 0) ?> / <?= (int)($cancellationSummary['total'] ?? 0) ?> đơn</div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-xl-8"><div class="card-custom p-4 h-100 d-flex flex-column"><div class="d-flex justify-content-between align-items-center mb-3"><div><h6 class="fw-bold mb-1">Doanh thu <?= (int)$rangeDays ?> ngày gần nhất</h6><small class="text-muted">Doanh thu thuần sau hoa hồng · đơn hoàn tất<?= $rangeDays>90 ? ' · Gộp theo nhóm ngày' : '' ?></small></div><span class="badge bg-light text-dark">Giao dịch ghi nhận</span></div><div id="revenueChart" style="min-height:300px"></div>
        <?php $periodRevenue=array_sum($trendValues); $periodOrders=array_sum($trendOrders); $peakRevenue=$trendValues?max($trendValues):0; $peakIndex=$trendValues?array_search($peakRevenue,$trendValues):false; ?>
        <div class="r4-revenue-summary">
            <div class="r3-ai-stat"><span>Doanh thu trong kỳ</span><strong><?= $money($periodRevenue) ?></strong></div>
            <div class="r3-ai-stat"><span>Đơn hoàn tất trong kỳ</span><strong><?= number_format($periodOrders,0,',','.') ?></strong></div>
            <div class="r3-ai-stat"><span>Doanh thu trung bình/ngày</span><strong><?= $money($periodRevenue/max(1,count($trendValues))) ?></strong></div>
            <div class="r3-ai-stat"><span>Ngày doanh thu cao nhất</span><strong><?= $peakRevenue>0&&$peakIndex!==false?htmlspecialchars($trendLabels[$peakIndex],ENT_QUOTES):'—' ?></strong><small><?= $money($peakRevenue) ?></small></div>
        </div></div></div>
    <div class="col-12 col-xl-4"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Sản phẩm bán tốt · <?= (int)$rangeDays ?> ngày</h6><div id="topProductsChart"></div>
        <?php if (!$topProducts): ?><div class="text-muted small py-4">Chưa có dữ liệu đơn hoàn tất trong khoảng thời gian này.</div><?php else: ?>
            <?php foreach ($topProducts as $index => $product): ?>
                <div class="d-flex justify-content-between gap-3 py-2 border-bottom"><div><span class="text-muted small me-2">#<?= $index + 1 ?></span><strong class="small"><?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?></strong><div class="text-muted small"><?= number_format((float)$product['sales_amount'], 0, ',', '.') ?>đ</div></div><span class="badge bg-light text-dark align-self-center"><?= number_format((float)$product['quantity_sold'], 0, ',', '.') ?> phần</span></div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-xl-6"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Nguyên liệu cần chú ý</h6>
        <?php if (!$inventoryAlerts): ?><div class="text-muted small">Không có nguyên liệu nào dưới định mức trong dữ liệu hiện tại.</div><?php else: ?>
            <?php foreach ($inventoryAlerts as $item): ?><div class="d-flex justify-content-between align-items-center border-bottom py-2 gap-3"><div class="small fw-semibold"><?= htmlspecialchars($item['ingredient_name'], ENT_QUOTES, 'UTF-8') ?></div><div class="small text-danger fw-semibold"><?= number_format((float)$item['stock_quantity'], 3, ',', '.') ?> / <?= number_format((float)$item['min_stock'], 3, ',', '.') ?> <?= htmlspecialchars($item['unit'], ENT_QUOTES, 'UTF-8') ?></div></div><?php endforeach; ?>
        <?php endif; ?>
    </div></div>
    <div class="col-12 col-xl-6"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Lô nguyên liệu sắp hết hạn · 7 ngày</h6>
        <?php if (!$nearExpiryBatches): ?><div class="text-muted small">Không có lô còn hạn trong 7 ngày tới theo dữ liệu hiện tại.</div><?php else: ?>
            <?php foreach ($nearExpiryBatches as $batch): ?><div class="d-flex justify-content-between align-items-center border-bottom py-2 gap-3"><div><div class="small fw-semibold"><?= htmlspecialchars($batch['ingredient_name'], ENT_QUOTES, 'UTF-8') ?></div><div class="text-muted" style="font-size:11px"><?= htmlspecialchars($batch['batch_code'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($batch['branch_code'], ENT_QUOTES, 'UTF-8') ?></div></div><div class="small text-warning fw-semibold text-end"><?= number_format((float)$batch['remaining_qty'], 3, ',', '.') ?> <?= htmlspecialchars($batch['unit'], ENT_QUOTES, 'UTF-8') ?><br><?= htmlspecialchars($batch['expiry_date'], ENT_QUOTES, 'UTF-8') ?></div></div><?php endforeach; ?>
        <?php endif; ?>
    </div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12"><div class="card-custom p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div><h6 class="fw-bold mb-1">Phân tích và dự báo AI <span class="badge bg-primary ms-1">AI</span></h6><small class="text-muted">Kết quả được tính từ dữ liệu giao dịch; hệ thống sẽ thông báo nếu dữ liệu chưa đủ.</small></div>
            <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-outline-primary btn-sm" id="btnAiTrends">Phân tích xu hướng & combo <span class="badge bg-primary ms-1">AI</span></button><button type="button" class="btn btn-primary btn-sm" id="btnAiForecast">Dự báo doanh thu & nguyên liệu <span class="badge bg-light text-primary ms-1">AI</span></button></div>
        </div>
        <div class="row g-3">
            <div class="col-12 col-xl-6"><div class="r3-ai-panel">
                <div class="r3-ai-heading"><h6>Phân tích xu hướng <span class="badge bg-primary ms-1">AI</span></h6></div>
                <div class="d-flex align-items-center gap-2 mb-3"><label for="dash-ai-trends" class="small text-muted">Lịch sử</label><select id="dash-ai-trends" class="form-select form-select-sm"><option value="7">7 ngày</option><option value="14">14 ngày</option><option value="15">15 ngày</option><option value="30">30 ngày</option><option value="90">90 ngày</option><option value="180">180 ngày</option><option value="365">365 ngày</option></select></div><div id="aiTrendsResult" class="small text-muted">Chọn “Phân tích xu hướng & combo” để bắt đầu.</div>
                <section class="r3-ai-section"><h5>Gợi ý bán kèm</h5><div id="aiBasketResult" class="small text-muted">Chưa phân tích combo.</div></section>
            </div></div>
            <div class="col-12 col-xl-6"><div class="r3-ai-panel">
                <div class="r3-ai-heading"><h6>Dự báo và đề xuất nguyên liệu <span class="badge bg-primary ms-1">AI</span></h6></div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3"><label for="dash-ai-history" class="small text-muted">Lịch sử</label><select id="dash-ai-history" class="form-select form-select-sm w-auto"><option value="30">30 ngày</option><option value="90" selected>90 ngày</option><option value="180">180 ngày</option><option value="365">365 ngày</option></select><label for="dash-ai-horizon" class="small text-muted">Dự báo</label><select id="dash-ai-horizon" class="form-select form-select-sm w-auto"><option value="7">7 ngày tới</option><option value="14">14 ngày tới</option><option value="30">30 ngày tới</option></select></div><div id="aiRevenueResult" class="small text-muted">Chọn “Dự báo doanh thu & nguyên liệu” để chạy dự báo theo kỳ đã chọn.</div>
                <section class="r3-ai-section"><h5 id="dash-demand-heading">Kế hoạch nhập nguyên liệu · 7 ngày</h5><div id="aiDemandResult" class="small text-muted">Chưa có kết quả đề xuất nhập.</div></section>
            </div></div>
        </div>
    </div></div>
</div>

<script>window.smartDashboardAI = {base:<?= json_encode(BASE_URL, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,branch:<?= (int)$branchId ?>,days:<?= (int)$rangeDays ?>,canCreate:<?= ($currentUserRole==='admin')?'true':'false' ?>};</script>
<script defer src="<?= BASE_URL ?>/js/ai-business.js?v=20261229-10"></script>
<script defer src="<?= BASE_URL ?>/js/dashboard.js?v=20261229-10"></script>

<script>
window.SMART_DASHBOARD_METRICS = {
    labels: <?= json_encode($trendLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
    revenue: <?= json_encode($trendValues, JSON_NUMERIC_CHECK) ?>,
    orders: <?= json_encode($trendOrders, JSON_NUMERIC_CHECK) ?>,
    total: <?= (int)($cancellationSummary['total'] ?? 0) ?>,
    cancelled: <?= (int)($cancellationSummary['cancelled'] ?? 0) ?>,
    top: <?= json_encode(array_values(array_map(function($row){return ['name'=>$row['product_name'],'quantity'=>(float)$row['quantity_sold']];}, $topProducts)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
};
</script>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
