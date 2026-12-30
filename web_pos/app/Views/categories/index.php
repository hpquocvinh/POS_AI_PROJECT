<?php require_once APP_PATH . '/Views/layouts/header.php'; ?>

<!-- Notification Alert -->
<?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2"></i><?= htmlspecialchars($_SESSION['success'],ENT_QUOTES,'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php unset($_SESSION['success']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i><?= htmlspecialchars($_SESSION['error'],ENT_QUOTES,'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<?php
$categoryList = $categories ?? ($data['categories'] ?? []);
$totalProductCats = 0;
$totalIngredientCats = 0;
foreach ($categoryList as $c) {
    if (($c->type ?? 'product') === 'ingredient') $totalIngredientCats++;
    else $totalProductCats++;
}
?>

<!-- Header -->
<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h4 class="fw-bold mb-1">Quản Lý Danh Mục & Nhóm Nguyên Liệu</h4>
        <p class="text-muted small mb-0">Phân loại danh mục thực đơn bán hàng (POS) và nhóm nguyên vật liệu kho</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary rounded-pill px-3 fw-bold" data-category-create="product" data-bs-toggle="modal" data-bs-target="#addCategoryModal"><i class="fa-solid fa-plus me-1"></i>Thêm danh mục món</button>
        <button type="button" class="btn btn-primary app-header-action rounded-pill px-3 fw-bold" data-category-create="ingredient" data-bs-toggle="modal" data-bs-target="#addCategoryModal"><i class="fa-solid fa-plus me-1"></i>Thêm nhóm nguyên liệu</button>
    </div>
</div>

<!-- Filter Tabs & Search Bar -->
<div class="card card-custom p-3 mb-4">
    <div class="row g-3 align-items-center">
        <!-- Type Pills -->
        <div class="col-12">
            <div class="btn-group" role="group" id="typeTabGroup">
                <button type="button" class="btn btn-primary rounded-pill me-2 px-3 active" data-type="">
                    Tất cả <span class="badge bg-white text-primary ms-1"><?= count($categoryList) ?></span>
                </button>
                <button type="button" class="btn btn-outline-primary rounded-pill me-2 px-3" data-type="product">
                    <i class="fa-solid fa-mug-saucer me-1"></i> Danh mục Món <span class="badge bg-primary-subtle text-primary ms-1"><?= $totalProductCats ?></span>
                </button>
                <button type="button" class="btn btn-outline-primary rounded-pill px-3" data-type="ingredient">
                    <i class="fa-solid fa-cubes-stacked me-1"></i> Nhóm Nguyên Liệu <span class="badge bg-primary-subtle text-primary ms-1"><?= $totalIngredientCats ?></span>
                </button>
            </div>
        </div>

        <!-- Search Input -->
        <div class="col-md-8">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 text-muted">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </span>
                <input type="text" id="searchInput" class="form-control border-start-0 ps-0" placeholder="Tìm tên danh mục hoặc mô tả...">
            </div>
        </div>

        <!-- Status Filter -->
        <div class="col-md-4">
            <select id="statusFilter" class="form-select">
                <option value="">-- Trạng thái --</option>
                <option value="1">Đang hoạt động</option>
                <option value="0">Tạm ẩn</option>
            </select>
        </div>
    </div>
</div>

<!-- Category Table Card -->
<div class="card card-custom p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="text-muted small">Hiển thị <strong id="resultCount" class="text-dark"><?= count($categoryList) ?></strong> danh mục</span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 70px;">ID</th>
                    <th>Tên danh mục</th>
                    <th>Phân loại</th>
                    <th>Mô tả</th>
                    <th class="text-center">Số lượng mục</th>
                    <th>Trạng thái</th>
                    <th class="text-center" style="width: 130px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($categoryList)): ?>
                    <?php foreach ($categoryList as $item): ?>
                        <?php 
                            $type = $item->type ?? 'product';
                            $status = $item->status ?? 1;
                            $itemCount = ($type === 'ingredient') ? ($item->ingredient_count ?? 0) : ($item->product_count ?? 0);
                        ?>
                        <tr class="category-row"
                            data-name="<?= strtolower(htmlspecialchars($item->category_name)) ?>"
                            data-desc="<?= strtolower(htmlspecialchars($item->description ?? '')) ?>"
                            data-type="<?= $type ?>"
                            data-status="<?= $status ?>">
                            <td><span class="fw-bold text-muted">#<?= $item->id ?></span></td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($item->category_name) ?></div>
                            </td>
                            <td>
                                <?php if ($type === 'ingredient'): ?>
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-2 rounded-pill">
                                        <i class="fa-solid fa-cubes-stacked me-1"></i> Nhóm Nguyên Liệu
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill">
                                        <i class="fa-solid fa-mug-saucer me-1"></i> Danh mục Món
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted small">
                                <?= !empty($item->description) ? htmlspecialchars($item->description) : '<span class="fst-italic text-black-50">Không có mô tả</span>' ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-light text-dark border px-3 py-1">
                                    <?= $itemCount ?> <?= ($type === 'ingredient') ? 'nguyên liệu' : 'món' ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($status == 1): ?>
                                    <span class="badge bg-success">Hoạt động</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Tạm ẩn</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <button type="button"
                                        class="btn btn-sm btn-outline-warning rounded-pill me-1 btn-edit-trigger"
                                        data-id="<?= $item->id ?>"
                                        data-name="<?= htmlspecialchars($item->category_name) ?>"
                                        data-desc="<?= htmlspecialchars($item->description ?? '') ?>"
                                        data-type="<?= $type ?>"
                                        data-status="<?= $status ?>"
                                        title="Chỉnh sửa">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button type="button"
                                        class="btn btn-sm btn-outline-danger rounded-pill btn-delete-trigger"
                                        data-id="<?= $item->id ?>"
                                        data-name="<?= htmlspecialchars($item->category_name) ?>"
                                        title="Xóa">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="text-center py-5">
                            <div class="text-muted mb-2"><i class="fa-solid fa-layer-group fa-3x"></i></div>
                            <p class="mb-0">Chưa có danh mục nào trong cơ sở dữ liệu.</p>
                        </td>
                    </tr>
                <?php endif; ?>

                <tr id="notFoundRow" style="display: none;">
                    <td colspan="7" class="text-center py-5">
                        <div class="text-muted mb-2"><i class="fa-solid fa-magnifying-glass fa-3x"></i></div>
                        <p class="mb-0 text-muted">Không tìm thấy danh mục nào phù hợp!</p>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Thêm Mới Danh Mục -->
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= BASE_URL ?>/category/store" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-folder-plus text-primary me-2"></i>Thêm Danh Mục Mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Phân loại <span class="text-danger">*</span></label>
                    <select name="type" class="form-select" required>
                        <option value="product">Danh mục Món bán (Hiển thị trên POS)</option>
                        <option value="ingredient">Nhóm Nguyên liệu (Quản lý Kho & Định lượng)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Tên danh mục / nhóm <span class="text-danger">*</span></label>
                    <input type="text" name="category_name" class="form-control" placeholder="VD: Trà Trái Cây hoặc Sữa & Kem Béo..." required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Mô tả chi tiết</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Ghi chú ngắn gọn về danh mục này..."></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Trạng thái</label>
                    <select name="status" class="form-select">
                        <option value="1" selected>Hoạt động</option>
                        <option value="0">Tạm ẩn</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Lưu Danh Mục</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Chỉnh Sửa Danh Mục -->
<div class="modal fade" id="editCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= BASE_URL ?>/category/update" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-pen-to-square text-warning me-2"></i>Chỉnh Sửa Danh Mục</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Phân loại <span class="text-danger">*</span></label>
                    <select name="type" id="edit_type" class="form-select" required>
                        <option value="product">Danh mục Món bán (Hiển thị trên POS)</option>
                        <option value="ingredient">Nhóm Nguyên liệu (Quản lý Kho & Định lượng)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Tên danh mục / nhóm <span class="text-danger">*</span></label>
                    <input type="text" name="category_name" id="edit_name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Mô tả chi tiết</label>
                    <textarea name="description" id="edit_desc" class="form-control" rows="3"></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Trạng thái</label>
                    <select name="status" id="edit_status" class="form-select">
                        <option value="1">Hoạt động</option>
                        <option value="0">Tạm ẩn</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-warning rounded-pill px-4 fw-bold">Cập Nhật</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Xác Nhận Xóa -->
<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-body text-center p-4">
                <div class="text-danger mb-3">
                    <i class="fa-solid fa-circle-exclamation fa-3x"></i>
                </div>
                <h5 class="fw-bold mb-2">Xác Nhận Xóa Danh Mục</h5>
                <p class="text-muted mb-4">Bạn có chắc chắn muốn xóa danh mục <strong id="deleteCategoryName" class="text-dark"></strong> không?</p>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Hủy bỏ</button>
                    <a id="btnConfirmDelete" href="#" class="btn btn-danger rounded-pill px-4 fw-bold">Xóa Danh Mục</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= $assetBase ?>/js/category.js?v=20261229-10"></script>

<?php require_once APP_PATH . '/Views/layouts/footer.php'; ?>