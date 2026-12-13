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
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Tổng quan vận hành</h4>
        <div class="text-muted small">Số liệu được tổng hợp trực tiếp từ các giao dịch và tồn kho hiện có.</div>
    </div>
    <?php if (($currentRole ?? '') === 'admin'): ?>
        <form method="GET" action="<?= BASE_URL ?>/dashboard" class="d-flex align-items-center gap-2">
            <label for="dashboardBranch" class="small text-muted">Chi nhánh</label>
            <select class="form-select form-select-sm" id="dashboardBranch" name="branch_id" onchange="this.form.submit()" style="min-width:190px">
                <option value="0" <?= (int)$branchId === 0 ? 'selected' : '' ?>>Toàn chuỗi</option>
                <?php foreach ($branches as $branch): ?>
                    <option value="<?= (int)$branch['id'] ?>" <?= (int)$branchId === (int)$branch['id'] ? 'selected' : '' ?>><?= htmlspecialchars($branch['branch_name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php else: ?>
        <span class="badge bg-light text-dark border"><?= htmlspecialchars($_SESSION['user']['branch_name'] ?? 'Chi nhánh được phân công', ENT_QUOTES, 'UTF-8') ?></span>
    <?php endif; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3"><div class="card-custom p-3 h-100"><div class="small text-muted text-uppercase fw-semibold">Doanh thu hôm nay</div><div class="fs-4 fw-bold mt-2"><?= $money($summary['today_revenue'] ?? 0) ?></div><div class="small text-muted mt-1">Hôm qua: <?= $money($summary['yesterday_revenue'] ?? 0) ?></div></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="card-custom p-3 h-100"><div class="small text-muted text-uppercase fw-semibold">Đơn hoàn tất hôm nay</div><div class="fs-4 fw-bold mt-2"><?= number_format((int)($summary['today_orders'] ?? 0)) ?></div><div class="small text-muted mt-1">Giá trị đơn trung bình: <?= $money($summary['average_order_value'] ?? 0) ?></div></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="card-custom p-3 h-100"><div class="small text-muted text-uppercase fw-semibold">Nguyên liệu dưới định mức</div><div class="fs-4 fw-bold mt-2"><?= number_format((int)($summary['low_stock_ingredients'] ?? 0)) ?></div><div class="small text-muted mt-1">Theo tồn kho ghi nhận của chi nhánh</div></div></div>
    <div class="col-12 col-sm-6 col-xl-3"><div class="card-custom p-3 h-100"><div class="small text-muted text-uppercase fw-semibold">Tỷ lệ đơn hủy / hoàn</div><div class="fs-4 fw-bold mt-2"><?= number_format((float)($cancellationSummary['rate'] ?? 0), 2) ?>%</div><div class="small text-muted mt-1">30 ngày gần nhất · <?= (int)($cancellationSummary['cancelled'] ?? 0) ?> / <?= (int)($cancellationSummary['total'] ?? 0) ?> đơn</div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-xl-8"><div class="card-custom p-4 h-100"><div class="d-flex justify-content-between align-items-center mb-3"><div><h6 class="fw-bold mb-1">Doanh thu 7 ngày gần nhất</h6><small class="text-muted">Chỉ tính đơn có trạng thái hoàn tất</small></div><span class="badge bg-light text-dark">Dữ liệu thực</span></div><div id="revenueChart" style="min-height:300px"></div></div></div>
    <div class="col-12 col-xl-4"><div class="card-custom p-4 h-100"><h6 class="fw-bold mb-3">Sản phẩm bán tốt · 30 ngày</h6>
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
            <div><h6 class="fw-bold mb-1">Phân tích và dự báo AI</h6><small class="text-muted">Kết quả được tính từ dữ liệu giao dịch; hệ thống sẽ thông báo nếu dữ liệu chưa đủ.</small></div>
            <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-outline-primary btn-sm" id="btnAiTrends">Phân tích xu hướng & combo</button><button type="button" class="btn btn-primary btn-sm" id="btnAiForecast">Dự báo doanh thu & nguyên liệu</button></div>
        </div>
        <div class="row g-3">
            <div class="col-12 col-lg-6"><div class="border rounded-3 p-3 h-100"><div class="fw-semibold mb-2">Xu hướng và gợi ý combo</div><div id="aiTrendsResult" class="small text-muted">Chọn “Phân tích xu hướng & combo” để truy vấn dịch vụ AI.</div></div></div>
            <div class="col-12 col-lg-6"><div class="border rounded-3 p-3 h-100"><div class="fw-semibold mb-2">Dự báo và đề xuất nguyên liệu</div><div id="aiForecastResult" class="small text-muted">Chọn “Dự báo doanh thu & nguyên liệu” để chạy dự báo 7 ngày.</div></div></div>
        </div>
    </div></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const aiBaseUrl = <?= json_encode(BASE_URL, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    const aiBranchId = <?= (int)$branchId ?>;
    const trendsButton = document.getElementById('btnAiTrends');
    const forecastButton = document.getElementById('btnAiForecast');

    function showAiMessage(target, message) {
        target.textContent = message;
    }
    async function requestAi(endpoint, target, button) {
        button.disabled = true;
        showAiMessage(target, 'Đang xử lý dữ liệu...');
        try {
            const response = await fetch(`${aiBaseUrl}/ai/${endpoint}?branch_id=${aiBranchId}`, { headers: { 'Accept': 'application/json' } });
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                showAiMessage(target, payload.message || 'Dịch vụ AI chưa sẵn sàng.');
                return null;
            }
            return payload.data;
        } catch (error) {
            showAiMessage(target, 'Không kết nối được dịch vụ AI. Hãy kiểm tra Python service.');
            return null;
        } finally {
            button.disabled = false;
        }
    }
    function addLine(target, text, className = '') {
        const line = document.createElement('div');
        line.className = className;
        line.textContent = text;
        target.appendChild(line);
    }

    trendsButton?.addEventListener('click', async function () {
        const target = document.getElementById('aiTrendsResult');
        target.replaceChildren();
        const data = await requestAi('trends', target, trendsButton);
        if (!data) return;
        if (data.status !== 'ok') { showAiMessage(target, data.message || 'Dữ liệu chưa đủ.'); return; }
        addLine(target, `Số đơn được phân tích: ${data.orders}`);
        (data.peak_hours || []).slice(0, 3).forEach(item => addLine(target, `Giờ cao điểm: ${String(item.hour).padStart(2, '0')}:00 (${item.orders} đơn)`));
        (data.top_products || []).slice(0, 5).forEach(item => addLine(target, `${item.product_name}: ${item.quantity} phần`));
        (data.sales_channels || []).forEach(item => addLine(target, `Kênh ${item.order_type}: ${item.order_count} đơn`));
        if (data.cancellation) addLine(target, `Tỷ lệ hủy/hoàn: ${data.cancellation.rate_percent}% (${data.cancellation.cancelled_or_refunded}/${data.cancellation.total_orders})`);
        addLine(target, 'Menu Engineering', 'fw-semibold mt-2');
        const menuLabels = { star: 'Ngôi sao', plow_horse: 'Món chủ lực', puzzle: 'Tiềm năng', dog: 'Kém hiệu quả', cost_data_unavailable: 'Thiếu dữ liệu cost' };
        (data.menu_engineering || []).slice(0, 5).forEach(item => addLine(target, `${item.product_name}: ${menuLabels[item.menu_category] || item.menu_category}${item.gross_margin_per_unit === null ? '' : ` · lãi gộp ${Number(item.gross_margin_per_unit).toLocaleString('vi-VN')}đ`}`));
        const combo = await requestAi('marketBasket', target, trendsButton);
        if (!combo) return;
        addLine(target, 'Gợi ý combo', 'fw-semibold mt-2');
        if (combo.status !== 'ok' || !(combo.suggestions || []).length) {
            addLine(target, combo.message || 'Chưa tìm thấy cặp sản phẩm đạt ngưỡng Support, Confidence và Lift.');
        } else {
            combo.suggestions.forEach(item => addLine(target, `${item.products.join(' + ')} · gợi ý khi bán ${item.recommended_when} · Support ${item.support} · Confidence ${item.confidence} · Lift ${item.lift}`));
        }
    });

    forecastButton?.addEventListener('click', async function () {
        const target = document.getElementById('aiForecastResult');
        target.replaceChildren();
        const revenue = await requestAi('forecastRevenue', target, forecastButton);
        if (!revenue) return;
        if (revenue.status !== 'ok') { showAiMessage(target, 'Chưa đủ dữ liệu lịch sử để dự báo doanh thu.'); return; }
        addLine(target, `Dự báo doanh thu · MAE: ${revenue.metrics.mae ?? 'N/A'} · MAPE: ${revenue.metrics.mape ?? 'N/A'}%`);
        (revenue.predictions || []).forEach(item => addLine(target, `${item.date}: ${Number(item.predicted).toLocaleString('vi-VN')}đ`));
        const demand = await requestAi('forecastDemand', target, forecastButton);
        if (!demand) return;
        addLine(target, 'Đề xuất nguyên liệu', 'fw-semibold mt-2');
        const productMetrics = (demand.product_forecasts || []).filter(item => item.status === 'ok').slice(0, 5);
        productMetrics.forEach(item => addLine(target, `${item.product_name} (CN${item.branch_id}) · MAE ${item.metrics.mae ?? 'N/A'} · MAPE ${item.metrics.mape ?? 'N/A'}%`));
        const reorder = demand.ingredient_reorder_suggestions || [];
        if (!reorder.length) addLine(target, 'Chưa có đề xuất. Có thể dữ liệu bán hàng chưa đủ hoặc sản phẩm chưa có BOM cần quy đổi.');
        reorder.slice(0, 10).forEach(item => addLine(target, `${item.ingredient_name} (CN${item.branch_id}): cần ${item.forecast_demand} ${item.unit}, tồn khả dụng ${item.usable_stock_excluding_near_expiry}, đề xuất nhập ${item.suggested_reorder}`));
        (demand.missing_bom_products || []).forEach(item => addLine(target, `Thiếu BOM: ${item.product_name}`, 'text-warning'));
        (demand.limitations || []).forEach(note => addLine(target, note, 'text-muted mt-1'));
    });
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const chartElement = document.querySelector('#revenueChart');
    if (!chartElement || typeof ApexCharts === 'undefined') return;
    const labels = <?= json_encode($trendLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    const revenue = <?= json_encode($trendValues, JSON_NUMERIC_CHECK) ?>;
    const orders = <?= json_encode($trendOrders, JSON_NUMERIC_CHECK) ?>;
    new ApexCharts(chartElement, {
        chart: { type: 'line', height: 300, toolbar: { show: false }, fontFamily: 'Plus Jakarta Sans, sans-serif' },
        series: [{ name: 'Doanh thu (VNĐ)', type: 'column', data: revenue }, { name: 'Số đơn', type: 'line', data: orders }],
        stroke: { width: [0, 3], curve: 'smooth' },
        dataLabels: { enabled: false },
        xaxis: { categories: labels },
        yaxis: [{ labels: { formatter: value => (value / 1000000).toFixed(1) + 'M' } }, { opposite: true, labels: { formatter: value => Math.round(value) } }],
        tooltip: { shared: true, y: [{ formatter: value => Number(value).toLocaleString('vi-VN') + 'đ' }, { formatter: value => value + ' đơn' }] },
        legend: { position: 'top' }
    }).render();
});
</script>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
