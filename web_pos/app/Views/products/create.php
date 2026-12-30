<?php require_once APP_PATH . '/Views/layouts/header.php'; ?>
<?php $assetBase = rtrim(BASE_URL, '/'); ?>
<link rel="stylesheet" href="<?= $assetBase ?>/css/product-warehouse.css?v=<?= time() ?>">

<?php
    $cats     = $categories ?? ($data['categories'] ?? []);
    $ingList  = $ingredients ?? ($data['ingredients'] ?? []);
    $prodList = $allProducts ?? ($data['allProducts'] ?? []);
    $isManageStock = false;
    $draft = $aiDraft ?? null;
    $isCombo = (bool)$draft;
?>

<div id="alertContainer"></div>
<?php if ($draft): ?>
<div class="alert alert-primary"><strong>Combo từ gợi ý AI</strong> · Tên, món thành phần và giá tham khảo đã được điền. Kiểm tra trước khi lưu vào thực đơn. <?= !$draft['cost_known'] ? 'Một số món chưa có giá vốn; cần kiểm tra lại lợi nhuận.' : '' ?></div>
<?php endif; ?>

<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h4 class="fw-bold mb-1">Thêm Sản Phẩm / Combo Mới</h4>
        <p class="text-muted small mb-0">Tạo món pha chế theo định mức BOM, thiết lập Dynamic Modifiers nâng cao hoặc gói Combo ưu đãi</p>
    </div>
    <a href="<?= BASE_URL ?>/product" class="btn btn-outline-secondary rounded-pill px-3">
        <i class="fa-solid fa-arrow-left me-1"></i> Quay lại
    </a>
</div>

<form id="createProductForm" action="<?= BASE_URL ?>/product/store" method="POST" enctype="multipart/form-data">
    <div id="product-form-error" class="alert alert-danger d-none" role="alert" aria-live="polite"></div>
    <input type="hidden" name="recipe_items_json" id="recipeItemsJson" value="[]">
    <input type="hidden" name="create_product_token" value="<?= htmlspecialchars($_SESSION['create_product_token'] ?? '', ENT_QUOTES) ?>">
    <input type="hidden" name="combo_items_json" id="comboItemsJson" value="<?= htmlspecialchars(json_encode($draft['items'] ?? [], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>">
    <input type="hidden" name="modifiers_config" id="modifiersConfigJson" value="[]">

    <div class="row g-4">
        <div class="col-lg-8">
            <!-- KHỐI 1: THÔNG TIN CƠ BẢN & BẢNG TÍNH BIÊN LỢI NHUẬN -->
            <div class="card card-custom p-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h5 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-circle-info me-2"></i>Thông Tin Cơ Bản & Biên Lợi Nhuận</h5>
                    <div class="form-check form-switch bg-warning-subtle border border-warning rounded-pill px-3 py-1">
                        <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="toggleIsCombo" name="is_combo" value="1" <?= $isCombo ? "checked" : "" ?>>
                        <label class="form-check-label fw-bold text-warning-emphasis small" for="toggleIsCombo">
                            <i class="fa-solid fa-layer-group me-1"></i>Đây là Gói Combo Ưu Đãi
                        </label>
                    </div>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Mã SKU <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="text" name="product_code" id="productCodeInput" value="<?= htmlspecialchars($draft['code'] ?? '', ENT_QUOTES) ?>" class="form-control" placeholder="VD: TXKW01 hoặc CB01" required>
                            <button type="button" id="btnAutoSku" class="btn btn-outline-primary"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Tạo mã</button>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Danh mục <span class="text-danger">*</span></label>
                        <select name="category_id" id="categorySelect" class="form-select" required>
                            <option value="">-- Chọn danh mục --</option>
                            <?php foreach ($cats as $cat): ?>
                                <option value="<?= $cat->id ?>" <?= (int)($draft['category'] ?? 0)===(int)$cat->id ? "selected" : "" ?>><?= htmlspecialchars($cat->category_name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label fw-semibold">Tên sản phẩm / Tên gói Combo <span class="text-danger">*</span></label>
                        <input type="text" name="product_name" id="productNameInput" value="<?= htmlspecialchars($draft['name'] ?? '', ENT_QUOTES) ?>" class="form-control" placeholder="VD: Trà Xanh Kiwi hoặc Combo Sáng Tỉnh Táo (Cà phê + Bánh)" required>
                    </div>

                    <!-- Giá bán, Giá Cost & Bảng tính Lãi gộp / Margin % thời gian thực -->
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Giá bán (VNĐ) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" step="any" min="1" max="100000000" name="price" id="salePriceInput" value="<?= htmlspecialchars((string)($draft['price'] ?? ''), ENT_QUOTES) ?>" class="form-control fw-bold text-primary" placeholder="0" required>
                            <span class="input-group-text">đ</span>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">
                            Giá Cost (COGS)
                            <span id="autoCostBadge" class="badge bg-info-subtle text-info ms-1">Tự tính theo BOM</span>
                        </label>
                        <div class="input-group">
                            <input type="number" step="any" min="0" max="100000000" name="cost_price" id="costPriceInput" class="form-control" value="<?= (float)($draft['cost'] ?? 0) ?>">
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

                    <<div class="col-md-6" id="stockModeBlock">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-semibold mb-0">
                                Tồn kho trực tiếp
                                <?php $curBId = (int)($_SESSION['current_branch_id'] ?? 1); ?>
                                <span class="badge bg-light text-primary border ms-1">CN #<?= max(1, $curBId) ?></span>
                            </label>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="toggleManageStock" name="manage_stock" value="1" <?= $isManageStock ? 'checked' : '' ?>>
                                <label class="form-check-label small text-muted" for="toggleManageStock" id="manageStockLabel">
                                    <?= $isManageStock ? 'Bật (Đếm chiếc/hộp)' : 'Tắt (Pha chế)' ?>
                                </label>
                            </div>
                        </div>
                        <div id="stockQuantityWrapper" class="<?= $isManageStock ? '' : 'd-none' ?>">
                            <input type="number" step="1" min="0" max="1000000" name="stock_quantity" class="form-control fw-bold" value="<?= (int)($branchStockVal ?? 0) ?>">
                        </div>
                        <div id="recipeStockHint" class="form-control bg-light text-muted small <?= $isManageStock ? 'd-none' : '' ?>">
                            <i class="fa-solid fa-flask text-info me-1"></i> Tự động trừ nguyên liệu khi bán
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Trạng thái kinh doanh</label>
                        <select name="status" class="form-select">
                            <option value="1" selected>Đang bán</option>
                            <option value="0">Ngừng bán</option>
                        </select>
                    </div>

                    <div class="col-12 d-none" id="directStockExtraWrapper">
                        <div class="p-3 bg-light rounded-3 border">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold text-danger mb-1">Định mức tồn tối thiểu</label>
                                    <input type="number" step="1" min="0" name="min_stock" class="form-control form-control-sm" value="5">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold mb-1">Hạn sử dụng (Tùy chọn)</label>
                                    <input type="date" name="expiry_date" class="form-control form-control-sm">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- KHỐI DYNAMIC MODIFIERS BUILDER (Radio, Checkbox, Stepper, Min/Max & BOM từng Option) -->
                    <div class="col-12" id="modifiersSection">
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

            <!-- KHỐI TẠO COMBO ƯU ĐÃI THỦ CÔNG -->
            <div class="card card-custom p-4 mb-4 border-warning d-none" id="comboBuilderCard">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0 text-warning-emphasis"><i class="fa-solid fa-layer-group me-2"></i>Thiết Lập Các Món Trong Combo</h5>
                        <small class="text-muted">Chọn tối thiểu 2 món bán kèm — Hệ thống tự cộng Giá vốn & gợi ý giá Combo ưu đãi (-12%)</small>
                    </div>
                </div>

                <div class="row g-2 align-items-end bg-light p-3 rounded-3 mb-3">
                    <div class="col-md-7">
                        <label class="form-label fw-semibold small mb-1">Chọn món thành phần</label>
                        <select id="comboProductSelect" class="form-select">
                            <option value="">-- Chọn món lẻ trong thực đơn --</option>
                            <?php foreach ($prodList as $p): ?>
                                <?php if (empty($p->is_combo) && (int)$p->status === 1): ?>
                                    <option value="<?= $p->id ?>"
                                            data-name="<?= htmlspecialchars($p->product_name) ?>"
                                            data-price="<?= (float)$p->price ?>"
                                            data-cost="<?= (float)$p->cost_price ?>">
                                        <?= htmlspecialchars($p->product_code) ?> - <?= htmlspecialchars($p->product_name) ?> (Bán lẻ: <?= number_format($p->price) ?>đ)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small mb-1">Số lượng trong gói</label>
                        <input type="number" min="1" max="20" id="comboQtyInput" class="form-control" value="1">
                    </div>
                    <div class="col-md-2">
                        <button type="button" id="btnAddComboRow" class="btn btn-warning text-dark w-100 fw-bold">
                            <i class="fa-solid fa-plus"></i> Thêm
                        </button>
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

            <!-- KHỐI THIẾT LẬP CÔNG THỨC ĐỊNH LƯỢNG (BOM) CHUẨN SAAS -->
            <div class="card card-custom p-4 mb-4 border-info" id="bomBuilderCard">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0 text-info"><i class="fa-solid fa-flask me-2"></i>Thiết Lập Định Mức Nguyên Liệu (BOM)</h5>
                        <small class="text-muted">Chọn nguyên liệu cho 1 phần chuẩn (Size M) — Tự động tính <strong>COGS</strong> & <strong>Biên lợi nhuận (%)</strong></small>
                    </div>
                    <span class="badge bg-info text-white px-3 py-2 rounded-pill fs-6" id="bomTotalCostBadge">Tổng Cost: 0 đ</span>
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
                    <img id="imgPreview" src="https://via.placeholder.com/180?text=Upload+Image" alt="Preview" class="img-thumbnail rounded mb-3" style="width: 180px; height: 180px; object-fit: cover;">
                </div>
                <div class="mb-3 text-start">
                    <label class="form-label fw-semibold">Chọn hình ảnh sản phẩm</label>
                    <input type="file" name="image" id="imageInput" class="form-control" accept="image/*">
                </div>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" id="btnSubmit" class="btn btn-primary btn-lg rounded-pill fw-bold">
                    <i class="fa-solid fa-plus me-2"></i>Lưu Sản Phẩm / Combo
                </button>
            </div>
        </div>
    </div>
</form>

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
    window.POS_INITIAL_MODIFIERS = [];
</script>
<script src="<?= $assetBase ?>/js/product-warehouse.js?v=<?= time() ?>"></script>

<?php require_once APP_PATH . '/Views/layouts/footer.php'; ?>