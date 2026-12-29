<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMART F&B POS & AI Analytics Platform</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- ApexCharts -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/apexcharts@3.45.1/dist/apexcharts.css">
    <!-- Modern SaaS Admin Theme -->
    <?php $assetBase = rtrim(BASE_URL, '/'); ?>
    <link rel="stylesheet" href="<?= $assetBase ?>/css/modern-admin.css?v=<?= time() ?>">
    <link rel="stylesheet" href="<?= $assetBase ?>/css/layout.css?v=20261229-10">
    <meta name="smart-user-role" content="<?= htmlspecialchars($_SESSION['user']['role']??'', ENT_QUOTES, 'UTF-8') ?>">
    <meta name="smart-base-url" content="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <script src="<?= $assetBase ?>/js/request-security.js?v=20261229-10"></script>

    <link rel="stylesheet" href="<?= $assetBase ?>/css/responsive.css?v=20261229-10">
</head>
<body class="r5-app">

<?php
// Dùng đúng đường dẫn đã được bộ định tuyến xác thực; không phụ thuộc vào
// parse_url(REQUEST_URI), vốn có thể trả lỗi khi URL bắt đầu bằng nhiều dấu /.
$rawRoute = is_string($_GET['url'] ?? null) ? $_GET['url'] : '';
$routeParts = explode('/', trim($rawRoute, '/'));
$controllerKey = defined('ACTIVE_CONTROLLER') ? ACTIVE_CONTROLLER : strtolower(str_replace(['-', '_'], '', $routeParts[0] ?: 'dashboard'));
$actionKey = strtolower($routeParts[1] ?? 'index');
$route = '/' . $controllerKey;
if ($controllerKey === 'ai') {
    $route .= '/' . ($actionKey === 'index' ? 'forecast' : $actionKey);
} elseif (isset($routeParts[1]) && $actionKey !== 'index') {
    $route .= '/' . $actionKey;
}

if (!function_exists('isMenuActive')) {
    function isMenuActive($prefix, $route) {
        $prefix = strtolower(rtrim($prefix, '/'));
        $route = strtolower($route);
        return ($route === $prefix || strpos($route, $prefix . '/') === 0) ? 'active' : '';
    }
}

$currentUserRole = strtolower($_SESSION['user']['role'] ?? 'cashier');
$isManagement    = in_array($currentUserRole, ['admin', 'manager'], true);
$isWorkingPage = in_array($controllerKey,['pos','order'],true);
$headerActiveBranchId = BranchContext::forController($_SESSION,$controllerKey);

$headerBranches = $headerBranches ?? [];

$roleDisplayNames = [
    'admin'   => 'Quản trị viên',
    'manager' => 'Quản lý cửa hàng',
    'cashier' => !empty($_SESSION['user']['is_shift_lead']) ? 'Trưởng ca' : 'Nhân viên'
];
?>

<?php $desktopOnly = preg_match('#^/(pos|product|category|staff|customer)(/|$)#i', $route) === 1; ?>
<button class="r5-nav-scrim" id="r5-nav-scrim" aria-label="Đóng menu" hidden></button>
<!-- Sidebar Menu -->
<aside class="sidebar" id="r5-sidebar">
    <div class="sidebar-brand d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <i class="fa-solid fa-mug-hot text-primary me-2 fs-4"></i>
            <span>SMART F&B POS</span>
        </div>
    </div>
    
    <div class="sidebar-menu">
        <?php if ($isManagement): ?>
        <div class="menu-header">TỔNG QUAN</div>
        <a href="<?= BASE_URL ?>/dashboard" class="nav-link-custom <?= isMenuActive('/dashboard', $route) ?>">
            <i class="fa-solid fa-chart-pie"></i> Dashboard <span class="badge-ai-pill ms-auto">AI</span>
        </a>
        <?php endif; ?>

        <div class="menu-header">BÁN HÀNG & QUẢN LÝ</div>
        <a href="<?= BASE_URL ?>/pos" class="nav-link-custom <?= isMenuActive('/pos', $route) ?>">
            <i class="fa-solid fa-cash-register"></i> Màn Hình POS
        </a>

        <a href="<?= BASE_URL ?>/product" class="nav-link-custom <?= isMenuActive('/product', $route) ?>">
            <i class="fa-solid fa-box-archive"></i> Sản Phẩm & Kho <?php if ($isManagement): ?><span class="r3-nav-count d-none" data-notice-count="warehouse"></span><?php endif; ?>
        </a>
        <?php if ($isManagement): ?>
        <a href="<?= BASE_URL ?>/category" class="nav-link-custom <?= isMenuActive('/category', $route) ?>">
            <i class="fa-solid fa-layer-group"></i> Quản Lý Danh Mục
        </a>
        <?php endif; ?>

        <a href="<?= BASE_URL ?>/orderManage" class="nav-link-custom <?= isMenuActive('/orderManage', $route) ?>">
            <i class="fa-solid fa-receipt"></i> Đơn Hàng <?php if ($isManagement): ?><span class="r3-nav-count d-none" data-notice-count="orders"></span><?php endif; ?>
        </a>
        <a href="<?= BASE_URL ?>/customer" class="nav-link-custom <?= isMenuActive('/customer', $route) ?>">
            <i class="fa-solid fa-users"></i> Khách Hàng
        </a>

        <?php if ($isManagement): ?>
        <a href="<?= BASE_URL ?>/staff" class="nav-link-custom <?= isMenuActive('/staff', $route) ?>">
            <i class="fa-solid fa-user-shield"></i> Nhân Viên & Nhật Ký <?php if ($isManagement): ?><span class="r3-nav-count d-none" data-notice-count="audit"></span><?php endif; ?>
        </a>

        <div class="menu-header">TRÍ TUỆ NHÂN TẠO (AI)</div>
        <a href="<?= BASE_URL ?>/ai/forecast" class="nav-link-custom <?= isMenuActive('/ai/forecast', $route) ?>">
            <i class="fa-solid fa-brain"></i> Dự Báo Bán Hàng <span class="badge-ai-pill ms-auto">AI</span>
        </a>
        <a href="<?= BASE_URL ?>/ai/trendsDashboard" class="nav-link-custom <?= isMenuActive('/ai/trendsDashboard', $route) ?>">
            <i class="fa-solid fa-chart-line"></i> Phân Tích Xu Hướng <span class="badge-ai-pill ms-auto">AI</span>
        </a>
        <?php endif; ?>
    </div>

    <div class="p-3 border-top border-secondary border-opacity-25">
        <div class="d-flex align-items-center">
            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center me-2" style="width:36px; height:36px; font-weight:700;">
                <?= strtoupper(substr($_SESSION['user']['username'] ?? 'A', 0, 1)) ?>
            </div>
            <div class="flex-grow-1 overflow-hidden">
                <h6 class="text-white mb-0 text-truncate font-size-14"><?= htmlspecialchars($_SESSION['user']['fullname'] ?? 'Quản Trị Viên') ?></h6>
                <small class="text-muted d-block"><?= $roleDisplayNames[$currentUserRole] ?? 'Nhân viên' ?></small>
            </div>
            <a href="<?= BASE_URL ?>/auth/logout" class="text-danger ms-2" title="Đăng xuất">
                <i class="fa-solid fa-right-from-bracket"></i>
            </a>
        </div>
    </div>
</aside>

<!-- Main Wrapper -->
<div class="main-wrapper">
    <!-- Topbar -->
    <header class="topbar">
        <div class="d-flex align-items-center">
            <button type="button" id="r5-sidebar-toggle" class="btn btn-light border me-2" aria-label="Menu điều hướng" aria-controls="r5-sidebar" aria-expanded="true"><i class="fa-solid fa-bars"></i></button>
            <h5 class="fw-bold m-0 text-dark r3-app-title">Hệ Thống Quản Lý Bán Hàng Chuỗi F&B Tích Hợp AI</h5>
        </div>
        <div class="d-flex align-items-center gap-3 r3-header-actions">
            <div class="branch-selector-box <?= $currentUserRole === 'admin' ? 'r4-branch-selectable' : '' ?>" title="<?= $currentUserRole === 'admin' ? 'Chuyển đổi chi nhánh vận hành' : 'Chi nhánh làm việc được phân công' ?>">
                <i class="fa-solid fa-store text-primary" style="font-size: 13px;"></i>
                <select id="global-branch-selector" data-scope="<?= $isWorkingPage ? 'working' : 'report' ?>" data-current="<?= (int)$headerActiveBranchId ?>" aria-label="Chi nhánh đang làm việc" class="form-select form-select-sm"
                        onchange="handleGlobalBranchChange(this)"
                        <?= $currentUserRole !== 'admin' ? 'disabled' : '' ?>>
                    <?php if ($currentUserRole === 'admin' && !$isWorkingPage): ?>
                        <option value="0" <?= $headerActiveBranchId === 0 ? 'selected' : '' ?>>Toàn chuỗi (Tất cả CN)</option>
                    <?php endif; ?>
                    <?php foreach ($headerBranches as $br): ?>
                        <option value="<?= (int)$br['id'] ?>" <?= (int)$br['id'] === $headerActiveBranchId ? 'selected' : '' ?>>
                            <?= htmlspecialchars($br['branch_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($currentUserRole === 'admin'): ?><i class="fa-solid fa-chevron-down r4-branch-chevron" aria-hidden="true"></i><?php endif; ?>
            </div>

            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill r5-system-status">
                <i class="fa-solid fa-circle-dot me-1"></i> Hệ thống sẵn sàng
            </span>
            <?php if ($isManagement): ?>
            <div id="r3-notifications" class="dropdown r3-notifications" data-base="<?= htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') ?>" data-role="<?= htmlspecialchars($currentUserRole, ENT_QUOTES, 'UTF-8') ?>" data-branch="<?= (int)$headerActiveBranchId ?>">
                <button class="r3-bell" type="button" id="r3-bell" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Thông báo vận hành"><i class="fa-regular fa-bell"></i><span id="r3-bell-count" class="r3-bell-count d-none"></span></button>
                <div class="dropdown-menu dropdown-menu-end r3-notice-menu" aria-labelledby="r3-bell">
                    <div class="r3-notice-head"><div><strong>Thông báo vận hành</strong><div class="small text-muted"><?= $currentUserRole==='admin'?'Toàn chuỗi':'Chi nhánh được phân công' ?></div></div><button class="btn btn-sm btn-light" type="button" id="r3-notice-refresh" aria-label="Làm mới"><i class="fa-solid fa-rotate"></i></button></div>
                    <div id="r3-notice-list" class="r3-notice-list" aria-live="polite"><div class="p-3 text-muted small">Đang tải thông báo…</div></div>
                    <div id="r3-notice-status" class="r3-notice-footer small text-muted">Tự cập nhật mỗi 15 giây</div>
                </div>
            </div>
            <div id="r3-notice-toast" class="r3-notice-toast d-none" role="status"></div>
            <script defer src="<?= $assetBase ?>/js/notifications.js?v=20261229-10"></script>
            <?php endif; ?>
            <div class="vr my-2"></div>
            <a href="<?= BASE_URL ?>/auth/logout" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                <i class="fa-solid fa-power-off me-1"></i> Đăng xuất
            </a>
        </div>
    </header>

    <script>window.SMART_LAYOUT_BASE = <?= json_encode($assetBase, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;</script>

    <!-- Content Body -->
    <?php if ($desktopOnly): ?>
    <section class="r5-mobile-gate card-custom p-4 m-3"><i class="fa-solid fa-desktop fs-3 text-primary mb-3"></i><h5>Chức năng dành cho màn hình lớn</h5><p class="text-muted">Để thao tác nghiệp vụ chính xác, vui lòng mở trang này trên máy tính hoặc tablet màn hình rộng.</p><a class="btn btn-primary" href="<?= BASE_URL ?><?= $isManagement ? '/dashboard' : '/orderManage' ?>">Xem <?= $isManagement ? 'tổng quan' : 'đơn hàng' ?></a></section>
    <?php endif; ?>
    <main class="<?= (strpos($route, '/pos') === 0) ? 'content-body-pos' : 'content-body' ?><?= $desktopOnly ? ' r5-desktop-only' : '' ?>">
        <?php if (!empty($_SESSION['flash_error'])): ?>
            <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-3 d-flex align-items-center">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>
                <span><?= htmlspecialchars($_SESSION['flash_error']) ?></span>
            </div>
            <?php unset($_SESSION['flash_error']); ?>
        <?php endif; ?>