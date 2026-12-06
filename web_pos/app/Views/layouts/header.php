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
    <?php $assetBase = (strpos(BASE_URL, '/public') !== false) ? BASE_URL : (BASE_URL . '/public'); ?>
    <link rel="stylesheet" href="<?= $assetBase ?>/css/modern-admin.css?v=<?= time() ?>">
    <style>
        :root {
            --sidebar-width: 260px;
            --primary: #4f46e5;
            --primary-soft: #e0e7ff;
            --bg-main: #f8fafc;
            --dark-sidebar: #0f172a;
            --card-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1);
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-main);
            color: #334155;
            overflow-x: hidden;
        }
        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            background-color: var(--dark-sidebar);
            color: #94a3b8;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            transition: all 0.3s;
        }
        .sidebar-brand {
            padding: 24px;
            font-size: 18px;
            font-weight: 700;
            color: #ffffff;
            border-bottom: 1px solid #1e293b;
        }
        .sidebar-menu {
            padding: 16px 12px;
            flex-grow: 1;
            overflow-y: auto;
        }
        .menu-header {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #64748b;
            font-weight: 700;
            margin: 16px 12px 8px 12px;
        }
        .nav-link-custom {
            display: flex;
            align-items: center;
            padding: 10px 14px;
            color: #94a3b8;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            margin-bottom: 4px;
            transition: all 0.2s;
        }
        .nav-link-custom:hover {
            color: #ffffff;
            background-color: rgba(255, 255, 255, 0.05);
        }
        .nav-link-custom.active {
            color: #ffffff;
            background-color: var(--primary);
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.35);
        }
        .nav-link-custom i {
            width: 24px;
            font-size: 16px;
        }
        .main-wrapper {
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
        }
        .topbar {
            height: 70px;
            background-color: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 999;
        }
        .content-body {
            padding: 24px;
            flex-grow: 1;
        }
        .card-custom {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: var(--card-shadow);
            min-width: 0;
        }
        .badge-ai-pill {
            background: linear-gradient(135deg, #a855f7 0%, #6366f1 100%);
            color: white;
            font-size: 11px;
            padding: 4px 10px;
            border-radius: 12px;
            font-weight: 600;
        }
        .content-body-pos {
            padding: 16px !important;
            flex-grow: 1;
            width: 100% !important;
            box-sizing: border-box !important;
        }
        .branch-selector-box {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            padding: 4px 12px;
        }
        .branch-selector-box select {
            border: none !important;
            background: transparent !important;
            font-size: 12.5px !important;
            font-weight: 700 !important;
            color: #0f172a !important;
            height: auto !important;
            padding: 2px 22px 2px 2px !important;
            cursor: pointer;
        }
        .branch-selector-box select:focus {
            box-shadow: none !important;
        }
    </style>
</head>
<body>

<?php
$currentUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$basePath   = parse_url(BASE_URL, PHP_URL_PATH) ?? '';
$route      = '/' . trim(str_replace($basePath, '', $currentUri), '/');
if ($route === '/') {
    $route = '/dashboard';
}

if (!function_exists('isMenuActive')) {
    function isMenuActive($prefix, $route) {
        return ($route === $prefix || strpos($route, $prefix . '/') === 0) ? 'active' : '';
    }
}

$currentUserRole = strtolower($_SESSION['user']['role'] ?? 'cashier');
$isManagement    = in_array($currentUserRole, ['admin', 'manager'], true);
$activeBranchId  = ($currentUserRole === 'admin') ? (int)($_SESSION['current_branch_id'] ?? ($_SESSION['user']['branch_id'] ?? 1)) : (int)($_SESSION['user']['branch_id'] ?? 1);
if (strpos($route, '/pos') === 0 && $activeBranchId <= 0) { $activeBranchId = (int)($_SESSION['user']['branch_id'] ?? 1); }

$headerBranches = [];
try {
    $hDb = Database::getInstance();
    $headerBranches = $hDb->query("SELECT id, branch_code, branch_name FROM branches WHERE status = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $headerBranches = [['id' => 1, 'branch_code' => 'CN01', 'branch_name' => 'CN Bình Thạnh (Trụ sở)']];
}

$roleDisplayNames = [
    'admin'   => 'Quản trị viên',
    'manager' => 'Quản lý cửa hàng',
    'cashier' => 'Thu ngân POS'
];
?>

<!-- Sidebar Menu -->
<aside class="sidebar">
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
            <i class="fa-solid fa-chart-pie"></i> Dashboard
        </a>
        <?php endif; ?>

        <div class="menu-header">BÁN HÀNG & QUẢN LÝ</div>
        <a href="<?= BASE_URL ?>/pos" class="nav-link-custom <?= isMenuActive('/pos', $route) ?>">
            <i class="fa-solid fa-cash-register"></i> Màn Hình POS
        </a>

        <?php if ($isManagement): ?>
        <a href="<?= BASE_URL ?>/product" class="nav-link-custom <?= isMenuActive('/product', $route) ?>">
            <i class="fa-solid fa-box-archive"></i> Sản Phẩm & Kho
        </a>
        <a href="<?= BASE_URL ?>/category" class="nav-link-custom <?= isMenuActive('/category', $route) ?>">
            <i class="fa-solid fa-layer-group"></i> Quản Lý Danh Mục 
        </a>
        <?php endif; ?>

        <a href="<?= BASE_URL ?>/orderManage" class="nav-link-custom <?= isMenuActive('/orderManage', $route) ?>">
            <i class="fa-solid fa-receipt"></i> Đơn Hàng
        </a>
        <a href="<?= BASE_URL ?>/customer" class="nav-link-custom <?= isMenuActive('/customer', $route) ?>">
            <i class="fa-solid fa-users"></i> Khách Hàng
        </a>

        <?php if ($isManagement): ?>
        <a href="<?= BASE_URL ?>/staff" class="nav-link-custom <?= isMenuActive('/staff', $route) ?>">
            <i class="fa-solid fa-user-shield"></i> Nhân Viên & Nhật Ký
        </a>

        <div class="menu-header">TRÍ TUỆ NHÂN TẠO (AI)</div>
        <a href="<?= BASE_URL ?>/ai/forecast" class="nav-link-custom <?= isMenuActive('/ai/forecast', $route) ?>">
            <i class="fa-solid fa-brain"></i> Dự Báo Bán Hàng <span class="badge-ai-pill ms-auto">AI</span>
        </a>
        <a href="<?= BASE_URL ?>/ai/trends" class="nav-link-custom <?= isMenuActive('/ai/trends', $route) ?>">
            <i class="fa-solid fa-chart-line"></i> Phân Tích Xu Hướng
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
            <h5 class="fw-bold m-0 text-dark">Hệ Thống Quản Lý Bán Hàng Chuỗi F&B Tích Hợp AI</h5>
        </div>
        <div class="d-flex align-items-center gap-3">
            <div class="branch-selector-box" title="<?= $currentUserRole === 'admin' ? 'Chuyển đổi chi nhánh vận hành' : 'Chi nhánh làm việc được phân công' ?>">
                <i class="fa-solid fa-store text-primary" style="font-size: 13px;"></i>
                <select id="global-branch-selector" class="form-select form-select-sm"
                        onchange="handleGlobalBranchChange(this)"
                        <?= $currentUserRole !== 'admin' ? 'disabled' : '' ?>>
                    <?php if ($currentUserRole === 'admin' && strpos($route, '/pos') === false): ?>
                        <option value="0" <?= $activeBranchId === 0 ? 'selected' : '' ?>>Toàn chuỗi (Tất cả CN)</option>
                    <?php endif; ?>
                    <?php foreach ($headerBranches as $br): ?>
                        <option value="<?= (int)$br['id'] ?>" <?= (int)$br['id'] === $activeBranchId ? 'selected' : '' ?>>
                            <?= htmlspecialchars($br['branch_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill">
                <i class="fa-solid fa-circle-dot me-1"></i> Database Online
            </span>
            <div class="vr my-2"></div>
            <a href="<?= BASE_URL ?>/auth/logout" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                <i class="fa-solid fa-power-off me-1"></i> Đăng xuất
            </a>
        </div>
    </header>

    <script>
        async function handleGlobalBranchChange(sel) {
            const branchId = sel.value;
            const fd = new FormData();
            fd.append('branch_id', branchId);

            try {
                const res = await fetch('<?= BASE_URL ?>/staff/switchBranch', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    localStorage.setItem('pos_selected_branch', branchId);
                    location.reload();
                } else if (typeof showCustomAlert === 'function') {
                    showCustomAlert(data.message || 'Không thể chuyển chi nhánh!', 'Thông báo', 'warning');
                }
            } catch (e) {
                console.error(e);
            }
        }
    </script>

    <!-- Content Body -->
    <main class="<?= (strpos($_SERVER['REQUEST_URI'], 'pos') !== false) ? 'content-body-pos' : 'content-body' ?>">
        <?php if (!empty($_SESSION['flash_error'])): ?>
            <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-3 d-flex align-items-center">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>
                <span><?= htmlspecialchars($_SESSION['flash_error']) ?></span>
            </div>
            <?php unset($_SESSION['flash_error']); ?>
        <?php endif; ?>