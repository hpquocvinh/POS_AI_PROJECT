<?php require_once APP_PATH . '/Views/layouts/header.php'; ?>
<?php $assetBase = rtrim(BASE_URL, '/'); ?>
<link rel="stylesheet" href="<?= $assetBase ?>/css/product-warehouse.css?v=<?= time() ?>">

<?php 
    $product    = $product ?? ($data['product'] ?? null);
    $cats       = $categories ?? ($data['categories'] ?? []);
    $ingList    = $ingredients ?? ($data['ingredients'] ?? []);
    $recipeList = $recipes ?? ($data['recipes'] ?? []);
    $comboList  = $comboItems ?? ($data['comboItems'] ?? []);
    $prodList   = $allProducts ?? ($data['allProducts'] ?? []);
?>

<div id="alertContainer"></div>

<?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4 flash-alert" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i><?= $_SESSION['error'] ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h4 class="fw-bold mb-1">Chỉnh Sửa Sản Phẩm / Combo</h4>
        <p class="text-muted small mb-0">Cập nhật thông tin thực đơn, thành phần Combo, Dynamic Modifiers và công thức BOM</p>
    </div>
    <a href="<?= BASE_URL ?>/product" class="btn btn-outline-secondary rounded-pill px-3">
        <i class="fa-solid fa-arrow-left me-1"></i> Quay lại
    </a>
</div>

<?php if ($product): ?>
<?php
    $isComboItem      = isset($product->is_combo) && $product->is_combo == 1;
    $isManageStock    = !$isComboItem && isset($product->manage_stock) && $product->manage_stock == 1; 
    $cleanPrice       = min(100000000, round((float)$product->price));
    $cleanCost        = min(100000000, round((float)$product->cost_price));
    $minStockVal      = isset($product->min_stock) ? (int)$product->min_stock : 5;
    $expiryVal        = $product->expiry_date ?? '';
    // Lấy tồn kho riêng của chi nhánh đang chọn trên Header
    $branchStockVal   = (int)($product->branch_stock ?? $product->stock_quantity ?? 0);
    // Dữ liệu nhóm tùy chọn động đã chuẩn hóa từ ProductModel::getProductById()
    $initialModGroups = $product->modifiers_parsed ?? [];

    $initialBom = [];
    foreach ($recipeList as $r) {
        $initialBom[] = [
            'ingredient_id'     => (int)$r->ingredient_id,
            'ingredient_name'   => $r->ingredient_name,
            'unit'              => $r->unit,
            'unit_cost'         => (float)$r->cost_price / max(1, (float)($r->conversion_rate ?? 1)),
            'quantity_required' => (float)$r->quantity_required
        ];
    }

    $initialCombo = [];
    foreach ($comboList as $ci) {
        $initialCombo[] = [
            'product_id'   => (int)$ci->child_product_id,
            'product_name' => $ci->product_name,
            'price'        => (float)$ci->price,
            'cost_price'   => (float)$ci->cost_price,
            'quantity'     => (int)$ci->quantity
        ];
    }
?>
<form id="editProductForm" action="<?= BASE_URL ?>/product/update" method="POST" enctype="multipart/form-data">
    <div id="product-form-error" class="alert alert-danger d-none" role="alert" aria-live="polite"></div>
    <input type="hidden" name="id" value="<?= $product->id ?>">
    <input type="hidden" name="recipe_items_json" id="recipeItemsJson" value='<?= htmlspecialchars(json_encode($initialBom, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>
    <input type="hidden" name="combo_items_json" id="comboItemsJson" value='<?= htmlspecialchars(json_encode($initialCombo, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>
    <input type="hidden" name="modifiers_config" id="modifiersConfigJson" value='<?= htmlspecialchars(json_encode($initialModGroups, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card card-custom p-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h5 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-circle-info me-2"></i>Thông Tin Sản Phẩm & Biên Lợi Nhuận</h5>
                    <div class="form-check form-switch bg-warning-subtle border border-warning rounded-pill px-3 py-1">
                        <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="toggleIsCombo" name="is_combo" value="1" <?= $isComboItem ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold text-warning-emphasis small" for="toggleIsCombo">
                            <i class="fa-solid fa-layer-group me-1"></i>Gói Combo Ưu Đãi
                        </label>
                    </div>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Mã SKU *</label>
                        <div class="input-group">
                            <input type="text" name="product_code" id="productCodeInput" class="form-control" value="<?= htmlspecialchars($product->product_code) ?>" required>
                            <button type="button" id="btnAutoSku" class="btn btn-outline-primary"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Tạo mã</button>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Danh mục *</label>
                        <select name="category_id" class="form-select" required>
                            <option value="">-- Chọn danh mục --</option>
                            <?php foreach ($cats as $cat): ?>
                                <option value="<?= $cat->id ?>" <?= ($cat->id == $product->category_id) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cat->category_name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label fw-semibold">Tên sản phẩm / Combo *</label>
                        <input type="text" name="product_name" id="productNameInput" class="form-control" value="<?= htmlspecialchars($product->product_name) ?>" required>
                    </div>

                    <!-- Giá bán, Giá Cost & Bảng tính Lãi gộp / Margin % thời gian thực -->
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Giá bán (VNĐ) *</label>
                        <div class="input-group">
                            <input type="number" step="any" min="1" max="100000000" name="price" id="salePriceInput" class="form-control fw-bold text-primary" value="<?= $cleanPrice ?>" required>
                            <span class="input-group-text">đ</span>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">
                            Giá Cost (COGS)
                            <span id="autoCostBadge" class="badge bg-info-subtle text-info ms-1 <?= $isManageStock ? 'd-none' : '' ?>">Tự tính theo BOM</span>
                        </label>
                        <div class="input-group">
                            <input type="number" step="any" min="0" max="100000000" name="cost_price" id="costPriceInput" class="form-control" value="<?= $cleanCost ?>">
                            <span class="input-group-text">đ</span>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Lãi gộp & Margin %</label>
                        <div class="form-control bg-light d-flex justify-content-between align-items-center" id="profitMarginBox">
                            <span class="fw-bold text-success" id="grossProfitText">0 đ</span>
                            <span class="badge bg-success" id="marginPercentBadge">0%</span>
                        </div>
                    </div>

                    <div class="col-md-6" id="stockModeBlock">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-semibold mb-0">Quản lý tồn kho trực tiếp</label>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="toggleManageStock" name="manage_stock" value="1" <?= $isManageStock ? 'checked' : '' ?>>
                                <label class="form-check-label small text-muted" for="toggleManageStock" id="manageStockLabel">
                                    <?= $isManageStock ? 'Bật (Đếm chiếc/hộp)' : 'Tắt (Pha chế)' ?>
                                </label>
                            </div>
                        </div>
                        <div id="stockQuantityWrapper" class="<?= $isManageStock ? '' : 'd-none' ?>">
                            <input type="number" step="1" min="0" max="1000000" name="stock_quantity" class="form-control fw-bold" value="<?= $branchStockVal ?>">
                        </div>
                        <div id="recipeStockHint" class="form-control bg-light text-muted small <?= $isManageStock ? 'd-none' : '' ?>">
                            <i class="fa-solid fa-flask text-info me-1"></i> Tự động trừ nguyên liệu khi bán
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Trạng thái kinh doanh</label>
                        <select name="status" class="form-select">
                            <option value="1" <?= ($product->status == 1) ? 'selected' : '' ?>>Đang bán</option>
                            <option value="0" <?= ($product->status == 0) ? 'selected' : '' ?>>Ngừng bán</option>
                        </select>
                    </div>

                    <div class="col-12 <?= $isManageStock ? '' : 'd-none' ?>" id="directStockExtraWrapper">
                        <div class="p-3 bg-light rounded-3 border">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold text-danger mb-1">Định mức tồn tối thiểu</label>
                                    <input type="number" step="1" min="0" name="min_stock" class="form-control form-control-sm" value="<?= $minStockVal ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold mb-1">HSD mặc định của sản phẩm</label>
                                    <input type="date" name="expiry_date" class="form-control form-control-sm" value="<?= htmlspecialchars($expiryVal) ?>">
                                    <div class="form-text">Chi nhánh có thể đặt HSD riêng bằng nút HSD ở danh sách sản phẩm.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- KHỐI DYNAMIC MODIFIERS BUILDER (Radio, Checkbox, Stepper, Min/Max & BOM từng Option) -->
                    <div class="col-12 <?= $isComboItem ? 'd-none' : '' ?>" id="modifiersSection">
                        <div class="p-3 bg-light rounded-3 border">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div>
                                    <div class="small fw-bold text-dark">
                                        <i class="fa-solid fa-sliders text-primary me-1"></i>Dynamic Modifiers Builder (Tùy chọn món nâng cao)
                                    </div>
                                    <div class="text-muted" style="font-size: 12px;">
                                        Hỗ trợ Chọn 1 (Radio), Chọn nhiều (Checkbox), Chọn số lượng (Stepper +/-), ràng buộc Min/Max, phụ phí & định lượng trừ kho từng option.
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 btn-quick-mod-preset" data-preset="drink">
                                        + Mẫu Trà Sữa / Cà Phê
                                    </button>
                                    <button type="button" id="btnAddModifierGroup" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold">
                                        <i class="fa-solid fa-plus me-1"></i>Thêm Nhóm Tùy Chọn
                                    </button>
                                </div>
                            </div>

                            <!-- Container render các nhóm tùy chọn động -->
                            <div id="modifiersBuilderContainer" class="d-flex flex-column gap-3 mt-3"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- KHỐI COMBO BUILDER -->
            <div class="card card-custom p-4 mb-4 border-warning <?= $isComboItem ? '' : 'd-none' ?>" id="comboBuilderCard">
                <h5 class="fw-bold mb-3 text-warning-emphasis"><i class="fa-solid fa-layer-group me-2"></i>Các Món Thành Phần Trong Combo</h5>
                <div class="row g-2 align-items-end bg-light p-3 rounded-3 mb-3">
                    <div class="col-md-7">
                        <label class="form-label fw-semibold small mb-1">Chọn món thành phần</label>
                        <select id="comboProductSelect" class="form-select">
                            <option value="">-- Chọn món lẻ trong thực đơn --</option>
                            <?php foreach ($prodList as $p): ?>
                                <?php if (empty($p->is_combo) && (int)$p->id !== (int)$product->id): ?>
                                    <option value="<?= $p->id ?>" data-name="<?= htmlspecialchars($p->product_name) ?>" data-price="<?= (float)$p->price ?>" data-cost="<?= (float)$p->cost_price ?>">
                                        <?= htmlspecialchars($p->product_code) ?> - <?= htmlspecialchars($p->product_name) ?> (Bán lẻ: <?= number_format($p->price) ?>đ)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small mb-1">Số lượng</label>
                        <input type="number" min="1" max="20" id="comboQtyInput" class="form-control" value="1">
                    </div>
                    <div class="col-md-2">
                        <button type="button" id="btnAddComboRow" class="btn btn-warning text-dark w-100 fw-bold"><i class="fa-solid fa-plus"></i> Thêm</button>
                    </div>
                </div>
                <div class="table-responsive border rounded-3 mb-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Món thành phần</th>
                                <th>Số lượng</th>
                                <th>Tổng giá bán lẻ</th>
                                <th>Tổng giá Cost</th>
                                <th class="text-center">Xóa</th>
                            </tr>
                        </thead>
                        <tbody id="comboTableBody"></tbody>
                    </table>
                </div>
                <div class="combo-pricing-summary d-flex flex-wrap justify-content-between align-items-center gap-3 small">
                    <div>Tổng giá bán lẻ gốc: <strong id="comboRetailTotal" class="text-dark">0 đ</strong></div>
                    <div>Tổng giá Cost Combo: <strong id="comboCostTotal" class="text-primary">0 đ</strong></div>
                    <div>Giá Combo gợi ý (-12%): <strong id="comboSuggestedPrice" class="text-danger fs-6">0 đ</strong></div>
                </div>
            </div>

            <!-- KHỐI BOM BUILDER -->
            <div class="card card-custom p-4 mb-4 border-info <?= ($isManageStock || $isComboItem) ? 'd-none' : '' ?>" id="bomBuilderCard">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0 text-info"><i class="fa-solid fa-flask me-2"></i>Công Thức Định Lượng Nguyên Liệu (BOM)</h5>
                        <small class="text-muted">Định mức 1 phần chuẩn (Size M) — Tự động tính <strong>COGS</strong> & <strong>Biên lợi nhuận (%)</strong></small>
                    </div>
                    <span class="badge bg-info text-white px-3 py-2 rounded-pill fs-6" id="bomTotalCostBadge">Tổng Cost: <?= number_format($cleanCost) ?> đ</span>
                </div>

                <div class="row g-2 align-items-end bg-light p-3 rounded-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small mb-1">Chọn nguyên liệu trong kho</label>
                        <select id="bomIngredientSelect" class="form-select">
                            <option value="">-- Chọn nguyên liệu --</option>
                            <?php foreach ($ingList as $ing): ?>
                                <?php $unitCost = (float)$ing->cost_price / max(1, (float)($ing->conversion_rate ?? 1)); ?>
                                <option value="<?= $ing->id ?>" data-name="<?= htmlspecialchars($ing->ingredient_name) ?>" data-unit="<?= htmlspecialchars($ing->unit) ?>" data-unit-cost="<?= $unitCost ?>">
                                    <?= htmlspecialchars($ing->ingredient_code) ?> - <?= htmlspecialchars($ing->ingredient_name) ?> (<?= rtrim(rtrim(number_format($unitCost, 2, '.', ','), '0'), '.') ?> đ/<?= htmlspecialchars($ing->unit) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small mb-1">Định lượng (<span id="bomUnitLabel">--</span>)</label>
                        <input type="number" step="any" min="0.001" id="bomQtyInput" class="form-control" placeholder="VD: 20, 100...">
                    </div>
                    <div class="col-md-2">
                        <button type="button" id="btnAddBomRow" class="btn btn-info text-white w-100 fw-bold"><i class="fa-solid fa-plus"></i> Thêm</button>
                    </div>
                </div>

                <div class="table-responsive border rounded-3">
                    <table class="table table-sm align-middle mb-0 w-100">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Nguyên liệu</th>
                                <th>Định lượng Size M</th>
                                <th>Đơn giá quy đổi</th>
                                <th>Thành tiền Cost</th>
                                <th class="text-center">Xóa</th>
                            </tr>
                        </thead>
                        <tbody id="bomTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card card-custom p-4 mb-4 text-center">
                <h5 class="fw-bold mb-3 text-primary text-start"><i class="fa-solid fa-image me-2"></i>Hình Ảnh</h5>
                <div class="mb-3">
                    <?php 
                        $imgName = !empty($product->image) ? $product->image : 'default.jpg';
                        $imgSrc  = $assetBase . '/uploads/' . $imgName;
                    ?>
                    <img id="imgPreview" src="<?= $imgSrc ?>" onerror="this.onerror=null; this.src='https://via.placeholder.com/180?text=No+Image';" alt="Preview" class="img-thumbnail rounded mb-3" style="width: 180px; height: 180px; object-fit: cover;">
                </div>
                <div class="mb-3 text-start">
                    <label class="form-label fw-semibold">Thay đổi hình ảnh (nếu có)</label>
                    <input type="file" name="image" id="imageInput" class="form-control" accept="image/*">
                </div>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-warning btn-lg rounded-pill fw-bold text-white">
                    <i class="fa-solid fa-pen-to-square me-2"></i>Cập Nhật Sản Phẩm / Combo
                </button>
            </div>
        </div>
    </div>
</form>
<?php endif; ?>

<script>
    window.POS_BASE_URL = '<?= BASE_URL ?>';
    window.POS_IS_ADMIN = true;
    // Truyền danh sách nguyên liệu kho sang JS để gắn BOM cho từng Option trong Dynamic Modifiers
    window.POS_INGREDIENTS_LIST = <?= json_encode(array_map(function($i) {
        $conv = max(1, (float)($i->conversion_rate ?? 1));
        return [
            'id'        => (int)$i->id,
            'name'      => $i->ingredient_name,
            'unit'      => $i->unit,
            'unit_cost' => (float)$i->cost_price / $conv
        ];
    }, $ingList), JSON_UNESCAPED_UNICODE) ?>;
    // Nạp sẵn các nhóm tùy chọn hiện có của món để hiển thị trên Dynamic Modifiers Builder
    window.POS_INITIAL_MODIFIERS = <?= json_encode($initialModGroups, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= $assetBase ?>/js/product-warehouse.js?v=<?= time() ?>"></script>

<?php require_once APP_PATH . '/Views/layouts/footer.php'; ?>