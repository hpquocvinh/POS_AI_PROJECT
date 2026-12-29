<?php require_once APP_PATH . '/Views/layouts/header.php'; ?>
<?php $assetBase = rtrim(BASE_URL, '/'); ?>
<link rel="stylesheet" href="<?= $assetBase ?>/css/product-warehouse.css?v=<?= time() ?>">

<?php
    $productList    = $products ?? ($data['products'] ?? []);
    $ingredientList = $ingredients ?? ($data['ingredients'] ?? []);
    $ingCategories  = $ingredientCategories ?? ($data['ingredientCategories'] ?? []);
    $lowCount       = $lowStockCount ?? ($data['lowStockCount'] ?? 0);
    $currentTab     = $activeTab ?? ($data['activeTab'] ?? 'products');
    $recipeMap      = $recipeCounts ?? ($data['recipeCounts'] ?? []);
    $isAdminUser    = $isAdmin ?? (strtolower($_SESSION['user']['role'] ?? '') === 'admin');
    $isManagerUser  = strtolower($_SESSION['user']['role'] ?? '') === 'manager';
    $isReadOnlyUser = !empty($isReadOnly);
    $isShiftLeadUser = !empty($isShiftLead);
    $curBranchId    = $activeBranchId ?? (int)($_SESSION['current_branch_id'] ?? 1);

    $unitOptions = [
        'gam'  => 'gam (g)',
        'kg'   => 'kg',
        'ml'   => 'ml',
        'lít'  => 'lít',
        'cái'  => 'cái / chiếc',
        'hộp'  => 'hộp / gói',
        'chai' => 'chai / lon'
    ];
    $todayStr = date('Y-m-d');
    $soonStr  = date('Y-m-d', strtotime('+7 days'));
?>

<div class="<?= $isShiftLeadUser ? 'product-shift-lead-page' : '' ?>">
<?php if ($isReadOnlyUser): ?>

<div class="alert alert-info border-0 rounded-3 small mb-3"><i class="fa-solid fa-eye me-2"></i>Chế độ xem dành cho nhân viên: có thể tra cứu thực đơn, tồn kho và hạn sử dụng; các thao tác thay đổi dữ liệu đã bị khóa.</div>
<?php elseif ($isShiftLeadUser): ?>

<div class="alert alert-info border-0 rounded-3 small mb-3"><i class="fa-solid fa-user-shield me-2"></i>Quyền Trưởng ca: chỉ được nhập lô nguyên liệu, kiểm kê và điều chỉnh tồn thành phẩm tại chi nhánh. Không được sửa giá/BOM/HSD hoặc xuất hủy lô.</div>
<?php endif; ?>
<div id="alertContainer" class="<?= $isReadOnlyUser ? 'product-readonly' : '' ?>"></div>

<?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4 flash-alert" role="alert">
        <i class="fa-solid fa-circle-check me-2"></i><?= $_SESSION['success'] ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['success']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4 flash-alert" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i><?= $_SESSION['error'] ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Quản Lý Sản Phẩm, Combo & Kho Lô FEFO</h4>
        <p class="text-muted small mb-0">
            <?= $isAdminUser
                ? 'Toàn quyền cấu hình thực đơn gốc, Combo ưu đãi, công thức BOM & quản lý kho lô theo hạn sử dụng (FEFO)'
                : 'Xem công thức pha chế, điều chỉnh tồn kho & trạng thái phục vụ món tại chi nhánh' ?>
        </p>
    </div>
    <?php if ($isAdminUser): ?>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" id="btnSyncBestSeller" class="btn btn-outline-warning text-dark rounded-pill px-3 fw-bold <?= $currentTab === 'ingredients' ? 'd-none' : '' ?>" title="Đồng bộ Top 10 món bán chạy 30 ngày qua riêng cho chi nhánh đang chọn">
            <i class="fa-solid fa-fire text-danger me-1"></i>Đồng Bộ Best Seller
        </button>
        <a href="<?= BASE_URL ?>/product/create" id="btnAddProductTop" class="btn btn-primary rounded-pill px-4 fw-bold <?= $currentTab === 'ingredients' ? 'd-none' : '' ?>">
            <i class="fa-solid fa-plus me-2"></i>Thêm Món / Combo Mới
        </a>
        <button type="button" id="btnAddIngredientTop" class="btn btn-primary app-header-action rounded-pill px-4 fw-bold <?= $currentTab === 'ingredients' ? '' : 'd-none' ?>" data-bs-toggle="modal" data-bs-target="#addIngredientModal">
            <i class="fa-solid fa-plus me-2"></i>Thêm Nguyên Liệu Mới
        </button>
    </div>
    <?php endif; ?>
</div>

<ul class="nav nav-pills mb-4 gap-2" id="warehouseTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link rounded-pill px-4 fw-semibold <?= $currentTab !== 'ingredients' ? 'active' : 'bg-white text-dark border' ?>" 
                id="products-tab" data-bs-toggle="tab" data-bs-target="#products-pane" type="button" role="tab">
            <i class="fa-solid fa-mug-hot me-2"></i>Thực Đơn & Combo 
            <span class="badge bg-light text-dark ms-1"><?= count($productList) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link rounded-pill px-4 fw-semibold <?= $currentTab === 'ingredients' ? 'active' : 'bg-white text-dark border' ?>" 
                id="ingredients-tab" data-bs-toggle="tab" data-bs-target="#ingredients-pane" type="button" role="tab">
            <i class="fa-solid fa-boxes-stacked me-2"></i>Kho Nguyên Liệu (FEFO)
            <span class="badge bg-light text-dark ms-1"><?= count($ingredientList) ?></span>
            <?php if ($lowCount > 0): ?>
                <span class="badge bg-danger ms-1"><?= $lowCount ?> chạm/dưới định mức</span>
            <?php endif; ?>
        </button>
    </li>
</ul>

<div class="tab-content <?= $isReadOnlyUser ? 'product-readonly' : ($isShiftLeadUser ? 'product-shift-lead' : '') ?>" id="warehouseTabsContent">
    <!-- ==================== TAB 1: THỰC ĐƠN & COMBO ==================== -->
    <div class="tab-pane fade <?= $currentTab !== 'ingredients' ? 'show active' : '' ?>" id="products-pane" role="tabpanel">
        <div class="card card-custom p-3 mb-4">
            <div class="row g-3 align-items-center">
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="text" id="searchInput" class="form-control border-start-0 ps-0" placeholder="Tìm theo Mã SKU hoặc Tên món / Combo...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select id="categoryFilter" class="form-select">
                        <option value="">-- Tất cả Danh mục & Combo --</option>
                        <option value="__COMBO__">★ Chỉ hiện Combo Ưu Đãi</option>
                        <?php 
                            $categories = [];
                            foreach ($productList as $p) {
                                if (!empty($p->category_name) && !in_array($p->category_name, $categories)) {
                                    $categories[] = $p->category_name;
                                }
                            }
                            foreach ($categories as $catName):
                        ?>
                            <option value="<?= htmlspecialchars($catName) ?>"><?= htmlspecialchars($catName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select id="statusFilter" class="form-select">
                        <option value="">-- Trạng thái --</option>
                        <option value="1">Đang bán</option>
                        <option value="0">Ngừng bán</option>
                    </select>
                </div>
                <div class="col-md-2 text-end">
                    <button type="button" id="btnResetFilter" class="btn btn-outline-secondary w-100 rounded-pill">
                        <i class="fa-solid fa-rotate-left me-1"></i> Xóa bộ lọc
                    </button>
                </div>
            </div>
        </div>

        <div class="card card-custom p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <span class="text-muted small">Hiển thị <strong id="resultCount" class="text-dark"><?= count($productList) ?></strong> món trong thực đơn</span>
                <span class="badge bg-light text-secondary border">
                    <i class="fa-solid fa-store text-primary me-1"></i>
                    <?= $curBranchId > 0 ? 'Đang xem tồn kho & trạng thái riêng của chi nhánh #' . $curBranchId : 'Đang xem tổng tồn kho toàn chuỗi' ?>
                </span>
            </div>

            <div class="table-responsive r5-catalog-scroll">
                <table class="table table-hover align-middle mb-0" id="productTable">
                    <thead class="table-light text-nowrap">
                        <tr>
                            <th>Món / Combo & mã hàng</th>
                            <th class="text-center">Danh mục</th>
                            <th>Giá bán</th>
                            <th>Giá vốn</th>
                            <th class="text-center">Tồn tại chi nhánh</th>
                            <th class="text-center">Công thức</th>
                            <th class="text-center">Trạng thái phục vụ</th>
                            <th class="text-center">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($productList)): ?>
                            <?php foreach ($productList as $item): ?>
                                <?php
                                    $isComboItem   = isset($item->is_combo) && $item->is_combo == 1;
                                    $isDirectStock = !$isComboItem && isset($item->manage_stock) && $item->manage_stock == 1;
                                    $pMinStock     = isset($item->min_stock) ? (int)$item->min_stock : 5;
                                    $pExpiry       = $item->branch_expiry_date ?? ($item->expiry_date ?? null);
                                    $branchQty     = (int)($item->branch_stock ?? 0);
                                    $isProdLow     = $isDirectStock && ($branchQty <= $pMinStock);
                                    $isProdExpired = $isDirectStock && !empty($pExpiry) && ($pExpiry < $todayStr);
                                    $branchAvail   = (int)($item->branch_available ?? 1) === 1;
                                    $modGroups     = $item->modifiers_parsed ?? [];
                                ?>
                                <tr class="product-row <?= ($isProdLow || $isProdExpired) ? 'table-warning' : '' ?>" 
                                    data-code="<?= strtolower(htmlspecialchars($item->product_code)) ?>" 
                                    data-name="<?= strtolower(htmlspecialchars($item->product_name)) ?>"
                                    data-category="<?= htmlspecialchars($item->category_name ?? '') ?>"
                                    data-status="<?= $item->status ?>"
                                    data-is-combo="<?= $isComboItem ? '1' : '0' ?>">
                                    <td class="r5-product-identity"><div class="r5-product-cell">
                                        <?php 
                                            $imgName = !empty($item->image) ? $item->image : 'default.jpg';
                                            $imgSrc  = $assetBase . '/uploads/' . $imgName;
                                        ?>
                                        <img src="<?= htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') ?>" onerror="this.onerror=null; this.style.visibility='hidden';" alt="" class="r5-item-thumb">
                                    <div class="r5-product-text"><small class="r5-sku"><?= htmlspecialchars($item->product_code) ?></small>
                                        <div class="fw-bold product-title">
                                            <span><?= htmlspecialchars($item->product_name) ?></span>
                                            <?php if ($isComboItem): ?>
                                                <span class="r5-combo-tag">Combo · <?= (int)$item->combo_item_count ?> món</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($isComboItem): ?>
                                            <small class="text-warning-emphasis" style="font-size: 11px;">Theo món thành phần</small>
                                        <?php elseif (!empty($modGroups)): ?>
                                            <?php $modNames = array_map(fn($g) => $g['name'] ?? '', $modGroups); ?>
                                            <small class="text-muted" style="font-size: 11px;"><?= count(array_filter($modNames)) ?> nhóm tùy chọn</small>
                                        <?php else: ?>
                                            
                                        <?php endif; ?>
                                    </div></div></td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($item->category_name ?? 'Chưa phân loại') ?></span>
                                    </td>
                                    <td class="fw-bold text-primary text-nowrap"><?= number_format($item->price, 0, ",", ".") ?> đ</td>
                                    <td class="text-muted text-nowrap"><?= number_format($item->cost_price, 0, ",", ".") ?> đ</td>
                                    <td class="text-center product-stock-cell">
                                        <?php if ($isComboItem): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Gói Combo</span>
                                        <?php elseif ($isDirectStock): ?>
                                            <div class="product-stock-stack">
                                                <span class="badge <?= $isProdLow ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' ?> fw-bold">
                                                    <?= $branchQty ?> (Tối thiểu: <?= $pMinStock ?>)
                                                </span>
                                                <div class="product-stock-expiry <?= !empty($pExpiry) && $isProdExpired ? 'text-danger fw-semibold' : 'text-muted' ?>">
                                                    <?= !empty($pExpiry) ? 'HSD: ' . date('d/m/Y', strtotime($pExpiry)) : 'Chưa đặt HSD' ?>
                                                </div>
                                                <?php if ($curBranchId > 0): ?>
                                                    <button type="button"
                                                            class="btn btn-sm btn-link text-primary p-0 ms-1 btn-edit-branch-stock"
                                                            data-id="<?= $item->id ?>"
                                                            data-name="<?= htmlspecialchars($item->product_name) ?>"
                                                            data-stock="<?= $branchQty ?>"
                                                            title="Chỉnh tồn kho riêng tại chi nhánh này">
                                                        <i class="fa-solid fa-pen-to-square"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge bg-info-subtle text-info border border-info-subtle fw-semibold">
                                                <i class="fa-solid fa-flask me-1"></i>Theo BOM
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <?php if ($isComboItem): ?>
                                            <span class="text-muted small">Theo món lẻ</span>
                                        <?php elseif (!$isDirectStock): ?>
                                            <?php $rCount = $recipeMap[$item->id] ?? 0; ?>
                                            <?php if ($isAdminUser || $isManagerUser): ?>
                                            <button type="button"
                                                    class="btn btn-sm rounded-pill px-3 fw-semibold btn-recipe-trigger"
                                                    style="<?= $rCount > 0 
                                                        ? 'background-color: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe;' 
                                                        : 'background-color: #fff3cd; color: #856404; border: 1px dashed #f59e0b;' ?>"
                                                    data-id="<?= $item->id ?>"
                                                    data-name="<?= htmlspecialchars($item->product_name) ?>"
                                                    data-price="<?= (float)$item->price ?>">
                                                <?php if ($rCount > 0): ?>
                                                    <i class="fa-solid fa-circle-check me-1"></i>Công thức (<?= $rCount ?>)
                                                <?php else: ?>
                                                    <i class="fa-solid fa-triangle-exclamation me-1"></i>Chưa có công thức
                                                <?php endif; ?>
                                            </button>
                                            <?php else: ?><span class="badge bg-light border text-secondary"><?= $rCount > 0 ? 'Có công thức' : 'Chưa có công thức' ?></span><?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small">Bán trực tiếp</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <?php if ((int)$item->status !== 1): ?>
                                            <span class="badge bg-secondary">Ngừng kinh doanh</span>
                                        <?php elseif (($isAdminUser || $isManagerUser) && $curBranchId > 0): ?>
                                            <button type="button"
                                                    class="btn btn-sm r5-sale-status branch-avail-toggle btn-toggle-branch-avail <?= $branchAvail ? 'r5-sale-on' : 'r5-sale-off' ?>"
                                                    data-id="<?= $item->id ?>"
                                                    data-available="<?= $branchAvail ? '1' : '0' ?>"
                                                    aria-pressed="<?= $branchAvail ? 'true' : 'false' ?>" title="Thay đổi trạng thái mở bán tại chi nhánh">
                                                <?= $branchAvail ? '<span class="sale-dot"></span>Đang mở bán' : '<span class="sale-dot"></span>Tạm ngưng' ?>
                                            </button>
                                        <?php else: ?>
                                            <span class="r5-sale-status <?= $branchAvail ? 'r5-sale-on' : 'r5-sale-off' ?>"><?= $curBranchId <= 0 ? 'Chọn chi nhánh' : ($branchAvail ? 'Đang mở bán' : 'Tạm ngưng bán') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <?php if ($isAdminUser || $isManagerUser): ?>
                                            <div class="d-inline-flex align-items-center gap-1 <?= $isAdminUser ? 'product-admin-actions' : '' ?>">
                                                <?php if ($isDirectStock && $curBranchId > 0): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-2 btn-edit-product-expiry" data-id="<?= (int)$item->id ?>" data-name="<?= htmlspecialchars($item->product_name, ENT_QUOTES, 'UTF-8') ?>" data-expiry="<?= htmlspecialchars($pExpiry ?? '', ENT_QUOTES, 'UTF-8') ?>" title="Cập nhật HSD riêng tại chi nhánh"><i class="fa-solid fa-calendar-days"></i> HSD</button>
                                                <?php elseif ($isAdminUser): ?>
                                                    <span class="product-expiry-slot" aria-hidden="true"></span>
                                                <?php endif; ?>
                                                <?php if ($isAdminUser): ?>
                                                <a href="<?= BASE_URL ?>/product/edit?id=<?= $item->id ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                                                    <i class="fa-solid fa-pen me-1"></i>Sửa
                                                </a>
                                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2.5 btn-delete-trigger"
                                                        data-id="<?= $item->id ?>"
                                                        data-name="<?= htmlspecialchars($item->product_name) ?>"
                                                        title="Xóa món">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border"><i class="fa-solid fa-lock me-1"></i>Chỉ Admin sửa dữ liệu gốc</span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border"><i class="fa-solid fa-lock me-1"></i>Chỉ Admin sửa</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">Chưa có sản phẩm nào trong cơ sở dữ liệu.</td>
                            </tr>
                        <?php endif; ?>
                        <tr id="notFoundRow" style="display: none;">
                            <td colspan="8" class="text-center py-5 text-muted">Không tìm thấy sản phẩm nào phù hợp với bộ lọc!</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ==================== TAB 2: KHO NGUYÊN LIỆU LÔ FEFO ==================== -->
    <div class="tab-pane fade <?= $currentTab === 'ingredients' ? 'show active' : '' ?>" id="ingredients-pane" role="tabpanel">
        <div class="ingredient-category-scroll d-flex align-items-center gap-2 mb-3" id="ingCategoryPills" role="group" aria-label="Lọc theo nhóm nguyên liệu" tabindex="0">
            <button type="button" class="ing-cat-pill active" data-cat="">
                Tất cả <span class="badge bg-light text-dark ms-1"><?= count($ingredientList) ?></span>
            </button>
            <?php foreach ($ingCategories as $icat): ?>
                <?php
                    $cnt = 0;
                    foreach ($ingredientList as $ingItem) {
                        if (($ingItem->category_name ?? '') === $icat->category_name) $cnt++;
                    }
                ?>
                <button type="button" class="ing-cat-pill" data-cat="<?= htmlspecialchars($icat->category_name) ?>">
                    <?= htmlspecialchars($icat->category_name) ?> <span class="badge bg-light text-dark ms-1"><?= $cnt ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="card card-custom p-3 mb-4">
            <div class="row g-3 align-items-center">
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="text" id="ingSearchInput" class="form-control border-start-0 ps-0" placeholder="Tìm theo Mã NL hoặc Tên nguyên liệu...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select id="ingCategoryFilter" class="form-select">
                        <option value="">-- Tất cả Nhóm nguyên liệu --</option>
                        <?php foreach ($ingCategories as $icat): ?>
                            <option value="<?= htmlspecialchars($icat->category_name) ?>"><?= htmlspecialchars($icat->category_name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select id="ingStockFilter" class="form-select">
                        <option value="">-- Tình trạng Kho & HSD --</option>
                        <option value="danger">Hết hàng / Quá HSD</option>
                        <option value="warning">Sắp hết / Cận HSD (FEFO)</option>
                        <option value="safe">An toàn (Đủ hàng & Còn hạn)</option>
                    </select>
                </div>
                <div class="col-md-2 text-end">
                    <button type="button" id="btnResetIngFilter" class="btn btn-outline-secondary w-100 rounded-pill">
                        <i class="fa-solid fa-rotate-left me-1"></i> Xóa bộ lọc
                    </button>
                </div>
            </div>
        </div>

        <div class="card card-custom p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 w-100">
                    <span class="text-muted small">Hiển thị <strong id="ingResultCount" class="text-dark"><?= count($ingredientList) ?></strong> nguyên liệu tại chi nhánh</span>
                    <div class="d-flex gap-2"><a class="btn btn-outline-success btn-sm rounded-pill fw-bold px-3" href="<?= BASE_URL ?>/product/exportFefoReport">
                        <i class="fa-solid fa-file-excel me-1"></i> Excel FEFO
                    </a><a class="btn btn-outline-primary btn-sm rounded-pill fw-bold px-3" href="<?= BASE_URL ?>/product/exportFefoReport?format=pdf" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf me-1"></i> PDF</a></div>
                </div>
            </div>

            <div class="table-responsive r5-catalog-scroll">
                <table class="table table-hover table-sm align-middle mb-0" id="ingredientTable">
                    <thead class="table-light text-nowrap small">
                        <tr>
                            <th>Nguyên liệu &amp; Mã NL</th>
                            <th class="text-center">Nhóm</th>
                            <th>Tồn / Định mức</th>
                            <th>Giá nhập</th>
                            <th class="text-center">HSD Gần Nhất (FEFO)</th>
                            <th class="text-center">Tình trạng</th>
                            <th class="text-center">Thao tác kho</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($ingredientList)): ?>
                            <?php foreach ($ingredientList as $ing): ?>
                                <?php
                                    $validQty   = (float)$ing->stock_quantity;
                                    $expiredQty = (float)($ing->expired_qty ?? 0);
                                    $isOut      = ($validQty <= 0);
                                    $isLow      = (!$isOut && $validQty <= (float)$ing->min_stock);
                                    $stockStatusAttr = ($isOut || $isLow) ? 'low' : 'ok';
                                    $formattedStock = rtrim(rtrim(number_format($validQty, 2, '.', ','), '0'), '.');
                                    $formattedExpQty = rtrim(rtrim(number_format($expiredQty, 2, '.', ','), '0'), '.');
                                    $pUnit = $ing->purchase_unit ?? '';
                                    $convRate = (float)($ing->conversion_rate ?? 1);
                                    $hasConv = (!empty($pUnit) && $convRate > 1);
                                    $convertedQty = $hasConv ? rtrim(rtrim(number_format($validQty / $convRate, 2, '.', ','), '0'), '.') : '';

                                    $nearExp = $ing->nearest_expiry_date ?? null;
                                    $isExpOver = ($expiredQty > 0) || (!empty($nearExp) && ($nearExp < $todayStr));
                                    $isExpSoon = !empty($nearExp) && !$isExpOver && ($nearExp <= $soonStr);
                                    $kpiGroup = ($isOut || $isExpOver) ? 'danger' : (($isLow || $isExpSoon) ? 'warning' : 'safe');
                                ?>
                                <tr class="ingredient-row <?= ($isOut || $isExpOver) ? 'table-danger' : (($isLow || $isExpSoon) ? 'table-warning' : '') ?>"
                                    data-code="<?= strtolower(htmlspecialchars($ing->ingredient_code)) ?>"
                                    data-name="<?= strtolower(htmlspecialchars($ing->ingredient_name)) ?>"
                                    data-category="<?= htmlspecialchars($ing->category_name ?? '') ?>"
                                    data-stock-status="<?= $stockStatusAttr ?>"
                                    data-kpi="<?= $kpiGroup ?>">
                                    <td>
                                        <div class="ingredient-identity"><span class="ingredient-symbol" aria-hidden="true"><i class="fa-solid fa-box-open"></i></span><div><div class="fw-bold text-dark"><?= htmlspecialchars($ing->ingredient_name) ?></div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 mt-0.5">
                                            <span class="badge bg-light text-secondary border font-monospace" style="font-size: 11px;"><?= htmlspecialchars($ing->ingredient_code) ?></span>
                                            <?php if ($hasConv): ?>
                                                <small class="ingredient-unit"><i class="fa-solid fa-right-left me-1"></i>1 <?= htmlspecialchars($pUnit) ?> = <?= rtrim(rtrim(number_format($convRate, 2, '.', ','), '0'), '.') ?> <?= htmlspecialchars($ing->unit) ?></small>
                                            <?php endif; ?>
                                        </div></div></div>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($ing->category_name ?? 'Chưa phân nhóm') ?></span>
                                    </td>
                                    <td class="text-nowrap">
                                        <div>
                                            <span class="fw-bold <?= $isOut ? 'text-danger' : ($isLow ? 'text-warning-emphasis' : 'text-success') ?>">
                                                <?= $formattedStock ?: '0' ?>
                                            </span>
                                            <small class="text-muted ingredient-min"><?= htmlspecialchars($ing->unit) ?> · Tối thiểu: <?= rtrim(rtrim(number_format($ing->min_stock, 2, '.', ','), '0'), '.') ?></small>
                                        </div>
                                        <?php if ((float)$ing->min_stock > 0): ?>
                                            <meter class="ingredient-meter <?= $isLow || $isOut ? 'meter-low' : '' ?>" min="0" max="<?= max(1,(float)$ing->min_stock) ?>" value="<?= min((float)$ing->min_stock,max(0,$validQty)) ?>" aria-label="Mức đáp ứng tồn tối thiểu"></meter>
                                        <?php endif; ?>
                                        <?php if ($hasConv && $validQty > 0): ?>
                                            <div class="small text-muted" style="font-size: 11px;">(~ <?= $convertedQty ?> <?= htmlspecialchars($pUnit) ?>)</div>
                                        <?php endif; ?>
                                        <?php if ($expiredQty > 0): ?>
                                            <div class="small text-danger fw-semibold" style="font-size: 11px;">
                                                <i class="fa-solid fa-triangle-exclamation me-1"></i>Quá hạn: <?= $formattedExpQty ?> <?= htmlspecialchars($ing->unit) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-muted text-nowrap small">
                                        <?= number_format($ing->cost_price) ?> đ<?php if ($hasConv): ?>/<?= htmlspecialchars($pUnit) ?><?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <?php if (!empty($nearExp)): ?>
                                            <?php if ($isExpOver): ?>
                                                <span class="badge bg-danger"><i class="fa-solid fa-circle-exclamation me-1"></i>Quá hạn: <?= date('d/m/Y', strtotime($nearExp)) ?></span>
                                            <?php elseif ($isExpSoon): ?>
                                                <span class="badge bg-warning text-dark"><i class="fa-solid fa-hourglass-half me-1"></i><?= date('d/m/Y', strtotime($nearExp)) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted small"><?= date('d/m/Y', strtotime($nearExp)) ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small">--</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <?php if ($isOut && $expiredQty > 0): ?>
                                            <span class="badge bg-danger">Quá hạn (Chờ hủy)</span>
                                        <?php elseif ($isOut): ?>
                                            <span class="badge bg-danger">Hết hàng</span>
                                        <?php elseif ($isExpOver): ?>
                                            <span class="badge bg-warning text-dark">Có lô quá hạn</span>
                                        <?php elseif ($isLow): ?>
                                            <span class="badge bg-warning text-dark">Sắp hết</span>
                                        <?php else: ?>
                                            <span class="badge bg-success">Còn hàng</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <div class="warehouse-actions">
                                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-2.5 fw-semibold btn-import-trigger"
                                                    data-id="<?= $ing->id ?>"
                                                    data-name="<?= htmlspecialchars($ing->ingredient_name) ?>"
                                                    data-unit="<?= htmlspecialchars($ing->unit) ?>"
                                                    data-purchase-unit="<?= htmlspecialchars($pUnit) ?>"
                                                    data-conv-rate="<?= $convRate ?>"
                                                    data-stock="<?= $formattedStock ?: '0' ?>"
                                                    data-cost="<?= (float)$ing->cost_price ?>"
                                                    title="Nhập lô mới vào kho">
                                                <i class="fa-solid fa-boxes-stacked me-1"></i>Nhập kho
                                            </button>

                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 fw-semibold btn-batches-trigger"
                                                    data-id="<?= $ing->id ?>"
                                                    data-name="<?= htmlspecialchars($ing->ingredient_name) ?>"
                                                    data-unit="<?= htmlspecialchars($ing->unit) ?>"
                                                    title="Xem các lô nhập, sửa HSD & xuất hủy">
                                                <i class="fa-solid fa-layer-group me-1"></i>Xem lô
                                            </button>

<div class="warehouse-secondary"><button type="button" class="warehouse-icon btn-audit-trigger" title="Kiểm kê tồn thực tế" aria-label="Kiểm kê tồn thực tế"
                                                                data-id="<?= $ing->id ?>"
                                                                data-name="<?= htmlspecialchars($ing->ingredient_name) ?>"
                                                                data-unit="<?= htmlspecialchars($ing->unit) ?>"
                                                                data-purchase-unit="<?= htmlspecialchars($pUnit) ?>"
                                                                data-conv-rate="<?= $convRate ?>"
                                                                data-stock="<?= $validQty ?>"
                                                                data-stock-label="<?= $formattedStock ?: '0' ?>">
                                                            <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></button><button type="button" class="warehouse-icon btn-logs-trigger" title="Xem thẻ kho" aria-label="Xem thẻ kho"
                                                                data-id="<?= $ing->id ?>"
                                                                data-name="<?= htmlspecialchars($ing->ingredient_name) ?>"
                                                                data-unit="<?= htmlspecialchars($ing->unit) ?>">
                                                            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></button><?php if ($isAdminUser): ?><button type="button" class="warehouse-icon btn-edit-ing-trigger" title="Sửa thông tin nguyên liệu" aria-label="Sửa thông tin nguyên liệu"
                                                                    data-id="<?= $ing->id ?>"
                                                                    data-code="<?= htmlspecialchars($ing->ingredient_code) ?>"
                                                                    data-name="<?= htmlspecialchars($ing->ingredient_name) ?>"
                                                                    data-category="<?= $ing->category_id ?>"
                                                                    data-unit="<?= htmlspecialchars($ing->unit) ?>"
                                                                    data-purchase-unit="<?= htmlspecialchars($pUnit) ?>"
                                                                    data-conv-rate="<?= $convRate ?>"
                                                                    data-min="<?= (float)$ing->min_stock ?>"
                                                                    data-cost="<?= (float)$ing->cost_price ?>"
                                                                    data-expiry="<?= htmlspecialchars($nearExp ?? '') ?>">
                                                                <i class="fa-solid fa-pen" aria-hidden="true"></i></button><button type="button" class="warehouse-icon btn-delete-ing-trigger warehouse-delete" title="Xóa nguyên liệu" aria-label="Xóa nguyên liệu"
                                                                    data-id="<?= $ing->id ?>"
                                                                    data-name="<?= htmlspecialchars($ing->ingredient_name) ?>">
                                                                <i class="fa-solid fa-trash" aria-hidden="true"></i></button><?php endif; ?></div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-center py-5 text-muted">Chưa có nguyên liệu nào trong kho.</td></tr>
                        <?php endif; ?>
                        <tr id="ingNotFoundRow" style="display: none;">
                            <td colspan="7" class="text-center py-5 text-muted">Không tìm thấy nguyên liệu nào phù hợp với bộ lọc!</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- CÁC HỘP THOẠI MODAL                                                       -->
<!-- ========================================================================= -->

<!-- MODAL DANH SÁCH LÔ FEFO, SỬA HSD TỪNG LÔ & XUẤT HỦY -->
<div class="modal fade" id="ingredientBatchesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="fw-bold mb-0"><i class="fa-solid fa-layer-group text-primary me-2"></i>Quản Lý Lô Nhập & Hạn Sử Dụng (FEFO)</h5>
                    <small class="text-muted">Nguyên liệu: <strong id="batchesIngredientName" class="text-dark"></strong> — Hệ thống tự động xuất trừ lô có hạn sử dụng gần nhất trước (Bỏ qua lô quá hạn)</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <span id="batchesIngredientUnit" class="d-none"></span>
                <div class="table-responsive border rounded-3" style="max-height: 400px;">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size: 13px;">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="ps-3 py-2">Mã Lô</th>
                                <th class="py-2">Tồn còn lại / Nhập</th>
                                <th class="py-2">Hạn sử dụng</th>
                                <th class="py-2">Trạng thái FEFO</th>
                                <th class="py-2">Ghi chú nhập</th>
                                <th class="py-2 text-end pe-3">Sửa HSD / Xuất hủy</th>
                            </tr>
                        </thead>
                        <tbody id="ingredientBatchesBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL NHẬP THÊM KHO -->
<div class="modal fade" id="importIngredientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= BASE_URL ?>/product/importIngredient" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <input type="hidden" name="id" id="importIngId">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold"><i class="fa-solid fa-truck-ramp-box text-success me-2"></i>Nhập Lô Nguyên Liệu Mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="p-3 bg-light rounded-3 mb-3">
                    <div class="fw-bold text-dark fs-6" id="importIngName"></div>
                    <div class="small text-muted">Tồn chi nhánh hiện tại: <strong id="importIngCurrentStock" class="text-primary"></strong></div>
                    <div class="small text-info mt-1 d-none" id="importConvHint"></div>
                </div>
                <div class="mb-3" id="importUnitModeWrapper" style="display: none;">
                    <label class="form-label fw-semibold small">Đơn vị nhập kho lần này</label>
                    <select name="import_unit_mode" id="importUnitMode" class="form-select">
                        <option value="purchase" id="optImportPurchase"></option>
                        <option value="base" id="optImportBase"></option>
                    </select>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Số lượng nhập (<span id="importIngUnit"></span>) <span class="text-danger">*</span></label>
                        <input type="number" step="any" min="0.01" name="add_quantity" class="form-control form-control-lg fw-bold text-success" placeholder="VD: 10" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Hạn sử dụng lô nhập (FEFO)</label>
                        <input type="date" name="expiry_date" id="importIngExpiry" class="form-control form-control-lg">
                    </div>
                </div>
                <?php if ($isAdminUser): ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Cập nhật giá nhập chuẩn mới (Admin)</label>
                    <input type="number" step="any" min="0" name="cost_price" id="importIngCost" class="form-control">
                </div>
                <?php endif; ?>
                <div>
                    <label class="form-label fw-semibold small">Ghi chú phiếu nhập (Nhà cung cấp, số hóa đơn...)</label>
                    <input type="text" name="import_note" class="form-control" placeholder="VD: Nhập NCC Trung Nguyên - HĐ #102">
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold">Xác Nhận Tạo Lô Nhập</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL KIỂM KÊ TỒN KHO -->
<div class="modal fade" id="auditIngredientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="auditIngredientForm" action="<?= BASE_URL ?>/product/auditIngredient" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <input type="hidden" name="id" id="auditIngId">
            <input type="hidden" name="actual_quantity" id="auditIngActualBase">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold"><i class="fa-solid fa-sliders text-info me-2"></i>Kiểm Kê Tồn Kho Thực Tế</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="p-3 bg-light rounded-3 mb-3">
                    <div class="fw-bold text-dark fs-6" id="auditIngName"></div>
                    <div class="small text-muted mt-1">Tồn sổ sách chi nhánh: <strong id="auditIngCurrentStock" class="text-dark"></strong></div>
                </div>
                <div class="mb-3" id="auditUnitModeWrapper" style="display: none;">
                    <label class="form-label fw-semibold small">Đơn vị cân đong thực tế</label>
                    <select id="auditUnitMode" class="form-select">
                        <option value="base" id="optAuditBase"></option>
                        <option value="purchase" id="optAuditPurchase"></option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Số lượng thực tế trong kho (<span id="auditIngUnit"></span>) <span class="text-danger">*</span></label>
                    <input type="number" step="any" min="0" id="auditIngDisplayInput" class="form-control form-control-lg fw-bold text-info" required>
                    <div class="form-text small text-primary d-none" id="auditConvertedHint"></div>
                </div>
                <div class="p-3 rounded-3 border mb-3 d-flex justify-content-between align-items-center bg-light">
                    <span class="small fw-semibold text-secondary">Chênh lệch:</span>
                    <span class="fw-bold fs-6 text-muted" id="auditDiffDisplay">0</span>
                </div>
                <div>
                    <label class="form-label fw-semibold small">Lý do điều chỉnh kiểm kê <span id="auditReasonReqStar" class="text-danger d-none">*</span></label>
                    <input type="text" name="audit_reason" id="auditReasonInput" class="form-control" placeholder="VD: Hao hụt pha chế, đổ vỡ, kiểm kê cuối ca...">
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-info text-white rounded-pill px-4 fw-bold">Cập Nhật Kiểm Kê</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL THẺ KHO -->
<div class="modal fade" id="ingredientLogsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="fw-bold mb-0"><i class="fa-solid fa-clock-rotate-left text-secondary me-2"></i>Thẻ Kho Nguyên Liệu</h5>
                    <small class="text-muted">Nguyên liệu: <strong id="logsIngredientName" class="text-dark"></strong> (ĐVT: <span id="logsIngredientUnit"></span>)</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive border rounded-3" style="max-height: 380px;">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size: 13px;">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="ps-3 py-2">Thời gian</th>
                                <th class="py-2">Loại GD</th>
                                <th class="py-2">Biến động</th>
                                <th class="py-2">Tồn sau GD</th>
                                <th class="py-2">Người thực hiện</th>
                                <th class="py-2 pe-3">Ghi chú / Lô FEFO</th>
                            </tr>
                        </thead>
                        <tbody id="ingredientLogsBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL CÔNG THỨC BOM & TÍNH BIÊN LỢI NHUẬN -->
<div class="modal fade" id="productRecipeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="fw-bold mb-0"><i class="fa-solid fa-flask text-info me-2"></i>Công Thức Định Lượng (BOM) & Biên Lợi Nhuận</h5>
                    <small class="text-muted">Món: <strong id="recipeProductName" class="text-dark"></strong> (Chuẩn Size M — Size L tự động nhân <strong>1.3x</strong>)</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="recipeProductId">
                <input type="hidden" id="recipeProductSalePrice" value="0">
                <div id="recipeModalAlert" class="d-none"></div>

                <?php if ($isAdminUser): ?>
                <div class="row g-2 align-items-end bg-light p-3 rounded-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small mb-1">Chọn nguyên liệu trong kho</label>
                        <select id="recipeIngredientSelect" class="form-select">
                            <option value="">-- Chọn nguyên liệu --</option>
                            <?php foreach ($ingredientList as $ing): ?>
                                <?php $unitCost = (float)$ing->cost_price / max(1, (float)($ing->conversion_rate ?? 1)); ?>
                                <option value="<?= $ing->id ?>" data-unit="<?= htmlspecialchars($ing->unit) ?>" data-unit-cost="<?= $unitCost ?>" data-name="<?= htmlspecialchars($ing->ingredient_name) ?>">
                                    <?= htmlspecialchars($ing->ingredient_code) ?> - <?= htmlspecialchars($ing->ingredient_name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small mb-1">Định lượng (<span id="recipeSelectedUnit">--</span>)</label>
                        <input type="number" step="any" min="0.001" id="recipeQtyInput" class="form-control" placeholder="VD: 20, 150...">
                    </div>
                    <div class="col-md-2">
                        <button type="button" id="btnAddRecipeRow" class="btn btn-info text-white w-100 fw-bold"><i class="fa-solid fa-plus"></i> Thêm</button>
                    </div>
                </div>
                <?php endif; ?>

                <div class="table-responsive border rounded-3 mb-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Nguyên liệu</th>
                                <th>Định lượng Size M</th>
                                <th>Đơn giá quy đổi</th>
                                <th>Thành tiền Cost</th>
                                <th class="text-center">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="recipeTableBody"></tbody>
                    </table>
                </div>

                <div class="row g-2 bg-info-subtle text-info-emphasis px-3 py-2.5 rounded-3 mx-0">
                    <div class="col-md-4">
                        <div class="small text-muted">Tổng giá vốn:</div>
                        <div class="fw-bold fs-5 text-primary" id="recipeCalculatedCostDisplay">0 đ</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-muted">Lãi gộp dự kiến / phần:</div>
                        <div class="fw-bold fs-5 text-success" id="recipeGrossProfitDisplay">0 đ</div>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <div class="small text-muted">Biên lợi nhuận (Margin):</div>
                        <span class="badge bg-success fs-6" id="recipeMarginPercentDisplay">0%</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Đóng</button>
                <?php if ($isAdminUser): ?>
                <button type="button" id="btnSaveProductRecipe" class="btn btn-info text-white rounded-pill px-4 fw-bold">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Lưu Công Thức & Cập Nhật Cost
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($isAdminUser): ?>
<!-- MODAL THÊM NGUYÊN LIỆU MỚI -->
<div class="modal fade" id="addIngredientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= BASE_URL ?>/product/storeIngredient" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold"><i class="fa-solid fa-plus-circle text-success me-2"></i>Thêm Nguyên Liệu Mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold small">Mã nguyên liệu <span class="text-danger">*</span></label>
                        <input type="text" name="ingredient_code" class="form-control" placeholder="VD: NL015" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label fw-semibold small">Nhóm nguyên liệu <span class="text-danger">*</span></label>
                        <select name="category_id" class="form-select" required>
                            <option value="">-- Chọn nhóm --</option>
                            <?php foreach ($ingCategories as $icat): ?>
                                <option value="<?= $icat->id ?>"><?= htmlspecialchars($icat->category_name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Tên nguyên liệu <span class="text-danger">*</span></label>
                        <input type="text" name="ingredient_name" class="form-control" placeholder="VD: Syrup Đào..." required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Đơn vị pha chế chuẩn <span class="text-danger">*</span></label>
                        <select name="unit" id="addIngUnit" class="form-select" required>
                            <?php foreach ($unitOptions as $uVal => $uLabel): ?>
                                <option value="<?= $uVal ?>"><?= $uLabel ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Giá nhập chuẩn (VNĐ)</label>
                        <input type="number" step="any" min="0" name="cost_price" class="form-control" value="0">
                    </div>
                    <div class="col-12">
                        <div class="p-2.5 bg-light rounded-3 border">
                            <div class="small fw-semibold text-primary mb-2"><i class="fa-solid fa-right-left me-1"></i>Quy đổi đơn vị nhập kho (Tùy chọn)</div>
                            <div class="row g-2 align-items-center">
                                <div class="col-6">
                                    <select name="purchase_unit" id="addIngPurchaseUnit" class="form-select form-select-sm">
                                        <option value="">-- Không quy đổi --</option>
                                        <option value="hộp">hộp</option>
                                        <option value="túi">túi / bịch</option>
                                        <option value="chai">chai / lon</option>
                                        <option value="thùng">thùng</option>
                                        <option value="kg">kg</option>
                                        <option value="lít">lít</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="any" min="1" name="conversion_rate" class="form-control" value="1">
                                        <span class="input-group-text" id="addConvBaseUnitText">gam</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Tồn đầu (<span id="addStockUnitLabel">gam</span>)</label>
                        <input type="number" step="any" min="0" name="stock_quantity" class="form-control" value="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small text-danger">Mức báo (<span id="addMinUnitLabel">gam</span>)</label>
                        <input type="number" step="any" min="0" name="min_stock" class="form-control" value="500" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Hạn sử dụng</label>
                        <input type="date" name="nearest_expiry_date" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold">Lưu Nguyên Liệu</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL SỬA NGUYÊN LIỆU -->
<div class="modal fade" id="editIngredientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= BASE_URL ?>/product/updateIngredient" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <input type="hidden" name="id" id="editIngId">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold"><i class="fa-solid fa-pen-to-square text-warning me-2"></i>Chỉnh Sửa Nguyên Liệu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold small">Mã nguyên liệu *</label>
                        <input type="text" name="ingredient_code" id="editIngCode" class="form-control" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label fw-semibold small">Nhóm nguyên liệu *</label>
                        <select name="category_id" id="editIngCategory" class="form-select" required>
                            <?php foreach ($ingCategories as $icat): ?>
                                <option value="<?= $icat->id ?>"><?= htmlspecialchars($icat->category_name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Tên nguyên liệu *</label>
                        <input type="text" name="ingredient_name" id="editIngName" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Đơn vị tính *</label>
                        <select name="unit" id="editIngUnit" class="form-select" required>
                            <?php foreach ($unitOptions as $uVal => $uLabel): ?>
                                <option value="<?= $uVal ?>"><?= $uLabel ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Giá nhập</label>
                        <input type="number" step="any" min="0" name="cost_price" id="editIngCost" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small text-danger">Mức báo động</label>
                        <input type="number" step="any" min="0" name="min_stock" id="editIngMin" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <div class="form-text">Hạn sử dụng được quản lý theo từng lô hàng. Mở chi tiết lô để cập nhật HSD cho đúng chi nhánh.</div>
                    </div>
                    <div class="col-12">
                        <div class="row g-2 align-items-center bg-light p-2.5 rounded-3 border">
                            <div class="col-6">
                                <label class="form-label small mb-1">Đơn vị nhập lớn</label>
                                <select name="purchase_unit" id="editIngPurchaseUnit" class="form-select form-select-sm">
                                    <option value="">-- Không quy đổi --</option>
                                    <option value="hộp">hộp</option>
                                    <option value="túi">túi / bịch</option>
                                    <option value="chai">chai / lon</option>
                                    <option value="thùng">thùng</option>
                                    <option value="kg">kg</option>
                                    <option value="lít">lít</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Quy đổi ra <span id="editConvBaseUnitText">gam</span></label>
                                <input type="number" step="any" min="1" name="conversion_rate" id="editIngConvRate" class="form-control form-control-sm" value="1">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-warning rounded-pill px-4 fw-bold">Lưu Thay Đổi</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL XÁC NHẬN XÓA -->
<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-body text-center p-4">
                <div class="text-danger mb-3"><i class="fa-solid fa-circle-exclamation fa-3x"></i></div>
                <h5 class="fw-bold mb-2" id="deleteModalTitle">Xác Nhận Xóa</h5>
                <p class="text-muted mb-4">Bạn có chắc chắn muốn xóa <strong id="deleteProductName" class="text-dark"></strong> không?</p>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Hủy bỏ</button>
                    <a id="btnConfirmDelete" href="#" class="btn btn-danger rounded-pill px-4 fw-bold">Xác Nhận Xóa</a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL XÁC NHẬN ĐỒNG BỘ BEST SELLER -->
<div class="modal fade" id="syncBestSellerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold"><i class="fa-solid fa-fire text-danger me-2"></i>Đồng Bộ Danh Mục Best Seller</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-0">
                    Hệ thống sẽ tự động thống kê <strong>Top 10 món bán chạy nhất trong 30 ngày qua</strong> từ dữ liệu đơn hàng hoàn thành và đưa vào danh mục <strong>Best Seller</strong> (đồng thời gỡ các món rớt hạng). Bạn có muốn tiếp tục?
                </p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="button" id="btnConfirmSyncBestSeller" class="btn btn-warning text-dark rounded-pill px-4 fw-bold">
                    <i class="fa-solid fa-rotate me-1"></i>Đồng Bộ Ngay
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- MODAL CẬP NHẬT HSD THÀNH PHẨM THEO CHI NHÁNH -->
<div class="modal fade" id="directProductExpiryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <input type="hidden" id="directExpiryProductId">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-calendar-days text-warning me-2"></i>Hạn sử dụng thành phẩm</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">Sản phẩm: <strong id="directExpiryProductName" class="text-dark"></strong></div>
                <label class="form-label small fw-semibold">Hạn sử dụng tại chi nhánh</label>
                <input type="date" id="directExpiryDateInput" class="form-control">
                <div class="form-text">Để trống để dùng HSD mặc định của sản phẩm.</div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Hủy</button>
                <button type="button" id="btnSaveDirectProductExpiry" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold">Lưu HSD</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL CẬP NHẬT NHANH TỒN KHO CHI NHÁNH -->
<div class="modal fade" id="branchStockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <input type="hidden" id="branchStockProductId">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-boxes-stacked text-primary me-2"></i>Tồn Kho Chi Nhánh</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">Món: <strong id="branchStockProductName" class="text-dark"></strong></div>
                <label class="form-label small fw-semibold">Số lượng tồn thực tế tại CN</label>
                <input type="number" min="0" step="1" id="branchStockQtyInput" class="form-control form-control-lg fw-bold text-primary text-center">
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Hủy</button>
                <button type="button" id="btnConfirmBranchStock" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold">Lưu Tồn Kho</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL XUẤT HỦY LÔ FEFO -->
<div class="modal fade" id="disposeBatchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <input type="hidden" id="disposeBatchId">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold text-danger"><i class="fa-solid fa-trash-can me-2"></i>Xuất Hủy Lô Nguyên Liệu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="p-2.5 bg-danger-subtle text-danger-emphasis rounded-3 small mb-3">
                    Mã lô xuất hủy: <strong id="disposeBatchCodeLabel"></strong> — Toàn bộ số lượng tồn còn lại của lô này sẽ được trừ khỏi kho và ghi vào Nhật ký kiểm toán.
                </div>
                <label class="form-label small fw-semibold">Lý do xuất hủy <span class="text-danger">*</span></label>
                <input type="text" id="disposeBatchReasonInput" class="form-control" value="Hết hạn sử dụng" placeholder="VD: Hết hạn sử dụng, ẩm mốc, hư hỏng...">
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="button" id="btnConfirmDisposeBatch" class="btn btn-danger rounded-pill px-4 fw-bold">Xác Nhận Xuất Hủy</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL CHỈNH SỬA HẠN SỬ DỤNG CỦA TỪNG LÔ FEFO -->
<div class="modal fade" id="editBatchExpiryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <input type="hidden" id="editExpiryBatchId">
            <div class="modal-header border-0 pb-0">
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-calendar-days text-primary me-2"></i>Sửa Hạn Sử Dụng Lô</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">Mã lô: <strong id="editExpiryBatchCodeLabel" class="text-dark"></strong></div>
                <label class="form-label small fw-semibold">Chọn hạn sử dụng mới (FEFO)</label>
                <input type="date" id="editBatchExpiryDateInput" class="form-control">
                <div class="form-text" style="font-size: 11px;">Để trống nếu lô hàng này không áp dụng hạn sử dụng.</div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Hủy</button>
                <button type="button" id="btnConfirmEditBatchExpiry" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold">Lưu HSD</button>
            </div>
        </div>
    </div>
</div>

</div>
<script>
    window.POS_BASE_URL = '<?= BASE_URL ?>';
    window.POS_IS_ADMIN = <?= $isAdminUser ? 'true' : 'false' ?>;
    window.POS_BRANCH_ID = <?= (int)$curBranchId ?>;
</script>
<script src="<?= $assetBase ?>/js/product-warehouse.js?v=<?= time() ?>"></script>

<?php require_once APP_PATH . '/Views/layouts/footer.php'; ?>