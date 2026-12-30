/**
 * public/js/product-warehouse.js
 * Xử lý giao diện & tương tác AJAX cho Quản lý Sản phẩm, Tồn kho theo chi nhánh,
 * Đồng bộ Best Seller, Combo, BOM, Biên lợi nhuận & Dynamic Modifiers Builder
 */

document.addEventListener("DOMContentLoaded", function () {
    const BASE_URL = window.POS_BASE_URL || '';
    const IS_ADMIN = Boolean(document.getElementById('btnSaveProductRecipe'));
    const INGREDIENTS_LIST = Array.isArray(window.POS_INGREDIENTS_LIST) ? window.POS_INGREDIENTS_LIST : [];

    // =========================================================================
    // 1. HÀM TIỆN ÍCH CHUNG (BỎ DẤU TIẾNG VIỆT, ESCAPE HTML, ALERT TOAST)
    // =========================================================================
    function removeVietnameseTones(str) {
        if (!str) return '';
        return str.toLowerCase()
            .replace(/à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ/g, "a")
            .replace(/è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ/g, "e")
            .replace(/ì|í|ị|ỉ|ĩ/g, "i")
            .replace(/ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ/g, "o")
            .replace(/ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ/g, "u")
            .replace(/ỳ|ý|ỵ|ỷ|ỹ/g, "y")
            .replace(/đ/g, "d")
            .replace(/[\u0300-\u036f\u02C6\u0306\u031B]/g, "")
            .trim();
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function showToastAlert(type, message) {
        if (typeof window.showCustomAlert === 'function') {
            window.showCustomAlert(message, type === 'danger' ? 'Cảnh báo' : 'Thông báo', type === 'danger' ? 'error' : 'success');
            return;
        }
        const container = document.getElementById('alertContainer');
        if (!container) return;
        container.innerHTML = `
            <div class="alert alert-${type} alert-dismissible fade show mb-4" role="alert">
                <i class="fa-solid ${type === 'danger' ? 'fa-triangle-exclamation' : 'fa-circle-check'} me-2"></i>${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;
    }

    // Tự động ẩn flash alert: thành công 4.5 giây, cảnh báo/lỗi 8 giây; tạm dừng khi rê chuột.
    document.querySelectorAll('.flash-alert').forEach(alert => {
        const delay = alert.classList.contains('alert-danger') || alert.classList.contains('alert-warning') ? 8000 : 4500;
        let timer = setTimeout(() => {
            alert.style.transition = "opacity 0.5s ease";
            alert.style.opacity = "0";
            setTimeout(() => alert.remove(), 500);
        }, delay);
        alert.addEventListener('mouseenter', () => { clearTimeout(timer); });
        alert.addEventListener('mouseleave', () => {
            if (alert.style.opacity !== '0') timer = setTimeout(() => {
                alert.style.transition = "opacity 0.5s ease";
                alert.style.opacity = "0";
                setTimeout(() => alert.remove(), 500);
            }, delay);
        });
    });

    // =========================================================================
    // 2. CHUYỂN TAB SẢN PHẨM / KHO NGUYÊN LIỆU & ĐỒNG BỘ BEST SELLER (TRANG INDEX)
    // =========================================================================
    const productsTab = document.getElementById('products-tab');
    const ingredientsTab = document.getElementById('ingredients-tab');
    const btnAddProductTop = document.getElementById('btnAddProductTop');
    const btnSyncBestSeller = document.getElementById('btnSyncBestSeller');
    const btnAddIngredientTop = document.getElementById('btnAddIngredientTop');

    if (productsTab && ingredientsTab) {
        productsTab.addEventListener('shown.bs.tab', function () {
            productsTab.classList.remove('bg-white', 'text-dark', 'border');
            ingredientsTab.classList.add('bg-white', 'text-dark', 'border');
            if (btnAddProductTop) btnAddProductTop.classList.remove('d-none');
            if (btnSyncBestSeller) btnSyncBestSeller.classList.remove('d-none');
            if (btnAddIngredientTop) btnAddIngredientTop.classList.add('d-none');
        });
        ingredientsTab.addEventListener('shown.bs.tab', function () {
            ingredientsTab.classList.remove('bg-white', 'text-dark', 'border');
            productsTab.classList.add('bg-white', 'text-dark', 'border');
            if (btnAddProductTop) btnAddProductTop.classList.add('d-none');
            if (btnSyncBestSeller) btnSyncBestSeller.classList.add('d-none');
            if (btnAddIngredientTop) btnAddIngredientTop.classList.remove('d-none');
        });
    }

    // Xử lý nút Đồng bộ danh mục Best Seller theo số liệu bán thật 30 ngày
    const syncBestSellerModalEl = document.getElementById('syncBestSellerModal');
    if (btnSyncBestSeller && syncBestSellerModalEl) {
        const syncModal = new bootstrap.Modal(syncBestSellerModalEl);
        btnSyncBestSeller.addEventListener('click', () => syncModal.show());

        const btnConfirmSync = document.getElementById('btnConfirmSyncBestSeller');
        if (btnConfirmSync) {
            btnConfirmSync.addEventListener('click', async function () {
                const origHtml = this.innerHTML;
                this.disabled = true;
                this.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Đang đồng bộ...';

                try {
                    const res = await fetch(`${BASE_URL}/product/syncBestSeller`, { method: 'POST' }).then(r => r.json());
                    syncModal.hide();
                    if (res.success) {
                        showToastAlert('success', res.message);
                        setTimeout(() => location.reload(), 1000);
                    } else {
                        showToastAlert('danger', res.message || 'Không thể đồng bộ Best Seller!');
                    }
                } catch (e) {
                    syncModal.hide();
                    showToastAlert('danger', 'Lỗi kết nối máy chủ khi đồng bộ Best Seller!');
                } finally {
                    this.disabled = false;
                    this.innerHTML = origHtml;
                }
            });
        }
    }
    // =========================================================================
    // 3. BỘ LỌC BẢNG SẢN PHẨM, BẬT/TẮT HẾT MÓN & SỬA TỒN KHO CHI NHÁNH
    // =========================================================================
    const searchInput = document.getElementById('searchInput');
    const categoryFilter = document.getElementById('categoryFilter');
    const statusFilter = document.getElementById('statusFilter');
    const btnResetFilter = document.getElementById('btnResetFilter');
    const productRows = document.querySelectorAll('.product-row');
    const notFoundRow = document.getElementById('notFoundRow');
    const resultCount = document.getElementById('resultCount');

    function filterProducts() {
        if (!searchInput) return;
        const keywordNoAccent = removeVietnameseTones(searchInput.value);
        const selectedCat = categoryFilter ? categoryFilter.value : '';
        const selectedStatus = statusFilter ? statusFilter.value : '';
        let visibleCount = 0;

        productRows.forEach(row => {
            const codeNoAccent = removeVietnameseTones(row.dataset.code || '');
            const nameNoAccent = removeVietnameseTones(row.dataset.name || '');
            const cat = row.dataset.category || '';
            const status = row.dataset.status || '';
            const isCombo = row.dataset.isCombo || '0';

            const matchKeyword = codeNoAccent.includes(keywordNoAccent) || nameNoAccent.includes(keywordNoAccent);
            const matchCategory = selectedCat === '' || (selectedCat === '__COMBO__' ? isCombo === '1' : cat === selectedCat);
            const matchStatus = selectedStatus === '' || status === selectedStatus;

            if (matchKeyword && matchCategory && matchStatus) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (resultCount) resultCount.textContent = visibleCount;
        if (notFoundRow) notFoundRow.style.display = (visibleCount === 0 && productRows.length > 0) ? '' : 'none';
    }

    if (searchInput) searchInput.addEventListener('input', filterProducts);
    if (categoryFilter) categoryFilter.addEventListener('change', filterProducts);
    if (statusFilter) statusFilter.addEventListener('change', filterProducts);
    if (btnResetFilter) {
        btnResetFilter.addEventListener('click', () => {
            searchInput.value = '';
            categoryFilter.value = '';
            statusFilter.value = '';
            filterProducts();
        });
    }

    // Bật/tắt trạng thái phục vụ món tại chi nhánh (Manager & Admin)
    document.querySelectorAll('.btn-toggle-branch-avail').forEach(btn => {
        btn.addEventListener('click', async function () {
            if (Number(window.POS_BRANCH_ID) === 0) {
                showToastAlert('danger', 'Vui lòng chọn 1 chi nhánh cụ thể trên thanh Header trước khi bật/tắt trạng thái phục vụ món!');
                return;
            }
            const pid = this.dataset.id;
            const nextVal = this.dataset.available === '1' ? '0' : '1';
            const fd = new FormData();
            fd.append('product_id', pid);
            fd.append('is_available', nextVal);

            this.disabled = true;
            try {
                const res = await fetch(`${BASE_URL}/product/toggleBranchStatus`, { method: 'POST', body: fd }).then(r => r.json());
                if (res.success) {
                    location.reload();
                } else {
                    showToastAlert('danger', res.message || 'Không thể cập nhật trạng thái món!');
                }
            } catch (e) {
                showToastAlert('danger', 'Chưa thể cập nhật trạng thái phục vụ. Vui lòng thử lại.');
            } finally {
                this.disabled = false;
            }
        });
    });

    // Chỉnh nhanh tồn kho sản phẩm bán sẵn (manage_stock = 1) riêng cho chi nhánh đang chọn
    const branchStockModalEl = document.getElementById('branchStockModal');
    if (branchStockModalEl) {
        const branchStockModal = new bootstrap.Modal(branchStockModalEl);
        document.querySelectorAll('.btn-edit-branch-stock').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('branchStockProductId').value = this.dataset.id;
                document.getElementById('branchStockProductName').textContent = this.dataset.name;
                document.getElementById('branchStockQtyInput').value = this.dataset.stock || '0';
                branchStockModal.show();
            });
        });

        const directExpiryModalEl = document.getElementById('directProductExpiryModal');
        if (directExpiryModalEl) {
            const directExpiryModal = new bootstrap.Modal(directExpiryModalEl);
            document.querySelectorAll('.btn-edit-product-expiry').forEach(btn => {
                btn.addEventListener('click', function () {
                    document.getElementById('directExpiryProductId').value = this.dataset.id;
                    document.getElementById('directExpiryProductName').textContent = this.dataset.name || '';
                    document.getElementById('directExpiryDateInput').value = this.dataset.expiry || '';
                    directExpiryModal.show();
                });
            });

            const saveExpiryButton = document.getElementById('btnSaveDirectProductExpiry');
            if (saveExpiryButton) {
                saveExpiryButton.addEventListener('click', async function () {
                    const formData = new FormData();
                    formData.append('product_id', document.getElementById('directExpiryProductId').value);
                    formData.append('expiry_date', document.getElementById('directExpiryDateInput').value);
                    this.disabled = true;
                    try {
                        const response = await fetch(`${BASE_URL}/product/updateDirectProductExpiry`, { method: 'POST', body: formData });
                        const result = await response.json();
                        if (result.success) {
                            directExpiryModal.hide();
                            showToastAlert('success', result.message || 'Đã cập nhật HSD.');
                            setTimeout(() => location.reload(), 700);
                        } else {
                            showToastAlert('danger', result.message || 'Không thể cập nhật HSD.');
                        }
                    } catch (error) {
                        showToastAlert('danger', 'Không kết nối được máy chủ khi cập nhật HSD.');
                    } finally {
                        this.disabled = false;
                    }
                });
            }
        }

        const btnConfirmBranchStock = document.getElementById('btnConfirmBranchStock');
        if (btnConfirmBranchStock) {
            btnConfirmBranchStock.addEventListener('click', async function () {
                const pid = document.getElementById('branchStockProductId').value;
                const parsed = parseInt(document.getElementById('branchStockQtyInput').value, 10);
                if (isNaN(parsed) || parsed < 0) {
                    showToastAlert('danger', 'Số lượng tồn kho phải là số nguyên >= 0!');
                    return;
                }
                const fd = new FormData();
                fd.append('product_id', pid);
                fd.append('stock_quantity', parsed);

                try {
                    const res = await fetch(`${BASE_URL}/product/updateBranchProductStock`, { method: 'POST', body: fd }).then(r => r.json());
                    branchStockModal.hide();
                    if (res.success) {
                        showToastAlert('success', res.message);
                        setTimeout(() => location.reload(), 700);
                    } else {
                        showToastAlert('danger', res.message || 'Lỗi cập nhật tồn kho chi nhánh!');
                    }
                } catch (e) {
                    branchStockModal.hide();
                    showToastAlert('danger', 'Lỗi kết nối máy chủ!');
                }
            });
        }
    }

    // =========================================================================
    // 4. BỘ LỌC KHO NGUYÊN LIỆU & XEM LÔ FEFO / XUẤT HỦY LÔ HẾT HẠN
    // =========================================================================
    const ingSearchInput = document.getElementById('ingSearchInput');
    const ingCategoryFilter = document.getElementById('ingCategoryFilter');
    const ingStockFilter = document.getElementById('ingStockFilter');
    const btnResetIngFilter = document.getElementById('btnResetIngFilter');
    const ingredientRows = document.querySelectorAll('.ingredient-row');
    const ingNotFoundRow = document.getElementById('ingNotFoundRow');
    const ingResultCount = document.getElementById('ingResultCount');

    function filterIngredients() {
        if (!ingSearchInput) return;
        const keywordNoAccent = removeVietnameseTones(ingSearchInput.value);
        const selectedCat = ingCategoryFilter ? ingCategoryFilter.value : '';
        const selectedStock = ingStockFilter ? ingStockFilter.value : '';
        let visibleCount = 0;

        ingredientRows.forEach(row => {
            const codeNoAccent = removeVietnameseTones(row.dataset.code || '');
            const nameNoAccent = removeVietnameseTones(row.dataset.name || '');
            const cat = row.dataset.category || '';
            const stockStatus = row.dataset.stockStatus || '';
            const kpiGroup = row.dataset.kpi || '';

            const matchKeyword = codeNoAccent.includes(keywordNoAccent) || nameNoAccent.includes(keywordNoAccent);
            const matchCategory = selectedCat === '' || cat === selectedCat;
            const matchStock = selectedStock === '' || kpiGroup === selectedStock || stockStatus === selectedStock;

            if (matchKeyword && matchCategory && matchStock) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (ingResultCount) ingResultCount.textContent = visibleCount;
        if (ingNotFoundRow) ingNotFoundRow.style.display = (visibleCount === 0 && ingredientRows.length > 0) ? '' : 'none';
    }

    if (ingSearchInput) ingSearchInput.addEventListener('input', filterIngredients);
    if (ingCategoryFilter) {
        ingCategoryFilter.addEventListener('change', function () {
            document.querySelectorAll('.ing-cat-pill').forEach(p => p.classList.toggle('active', (p.dataset.cat || '') === this.value));
            filterIngredients();
        });
    }
    document.querySelectorAll('.ing-cat-pill').forEach(pill => {
        pill.addEventListener('click', function () {
            document.querySelectorAll('.ing-cat-pill').forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            if (ingCategoryFilter) ingCategoryFilter.value = this.dataset.cat || '';
            filterIngredients();
        });
    });
    if (ingStockFilter) ingStockFilter.addEventListener('change', filterIngredients);
    if (btnResetIngFilter) {
        btnResetIngFilter.addEventListener('click', () => {
            ingSearchInput.value = '';
            ingCategoryFilter.value = '';
            ingStockFilter.value = '';
            document.querySelectorAll('.ing-cat-pill').forEach(p => p.classList.toggle('active', (p.dataset.cat || '') === ''));
            filterIngredients();
        });
    }

    // Modal Xem danh sách Lô FEFO & Xuất hủy lô hết hạn
    const batchesModalEl = document.getElementById('ingredientBatchesModal');
    if (batchesModalEl) {
        const batchesModal = new bootstrap.Modal(batchesModalEl);
        const batchesBody = document.getElementById('ingredientBatchesBody');

        async function loadIngredientBatches(id, unit) {
            if (!batchesBody) return;
            batchesBody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted"><i class="fa-solid fa-spinner fa-spin me-2"></i>Đang tải danh sách lô FEFO...</td></tr>';

            try {
                const res = await fetch(`${BASE_URL}/product/getIngredientBatches?id=${id}`).then(r => r.json());
                const batches = res.batches || [];
                if (batches.length === 0) {
                    batchesBody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Chưa có lô nhập kho nào cho nguyên liệu này tại chi nhánh hiện tại.</td></tr>';
                    return;
                }

                const today = new Date().toISOString().slice(0, 10);
                let foundFirstActive = false;

                batchesBody.innerHTML = batches.map((b) => {
                    const rem = parseFloat(b.remaining_qty || 0);
                    const init = parseFloat(b.initial_qty || 0);
                    let statusBadge = '<span class="badge bg-secondary">Đã xuất hết</span>';

                    if (b.status == 0) {
                        statusBadge = '<span class="badge bg-dark">Đã xuất hủy</span>';
                    } else if (rem > 0) {
                        if (b.expiry_date && b.expiry_date < today) {
                            statusBadge = '<span class="badge bg-danger">Quá hạn (Cần hủy)</span>';
                        } else if (!foundFirstActive) {
                            foundFirstActive = true;
                            statusBadge = '<span class="badge bg-primary">Ưu tiên xuất (FEFO #1)</span>';
                        } else {
                            statusBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle">Đang lưu kho</span>';
                        }
                    }

                    const expDisplay = b.expiry_date
                        ? `<span class="${b.expiry_date < today && rem > 0 ? 'text-danger fw-bold' : ''}">${b.expiry_date.split('-').reverse().join('/')}</span>`
                        : '<span class="text-muted">Không giới hạn</span>';

                    const actionBtns = (rem > 0 && b.status == 1)
                        ? `<div class="d-inline-flex gap-1">
                               <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2 btn-edit-batch-expiry"
                                       data-batch-id="${b.id}" data-batch-code="${b.batch_code}" data-expiry="${b.expiry_date || ''}"
                                       title="Chỉnh sửa hạn sử dụng lô này">
                                   <i class="fa-solid fa-calendar-days me-1"></i>Sửa HSD
                               </button>
                               <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 btn-dispose-batch"
                                       data-batch-id="${b.id}" data-batch-code="${b.batch_code}" data-ing-id="${id}" data-unit="${unit}">
                                   <i class="fa-solid fa-trash-can me-1"></i>Xuất hủy
                               </button>
                           </div>`
                        : '<span class="text-muted small">--</span>';

                    const branchBadge = (!Number(window.POS_BRANCH_ID) && b.branch_name)
                        ? `<div class="mt-1"><span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 10.5px;"><i class="fa-solid fa-store me-1"></i>${escapeHtml(b.branch_name)}</span></div>`
                        : '';

                    return `
                        <tr class="${rem <= 0 || b.status == 0 ? 'opacity-50' : ''}">
                            <td class="ps-3">
                                <span class="fw-bold font-monospace">${escapeHtml(b.batch_code)}</span>
                                ${branchBadge}
                            </td>
                            <td><span class="fw-bold text-primary">${rem.toLocaleString('vi-VN')}</span> / ${init.toLocaleString('vi-VN')} ${unit}</td>
                            <td>${expDisplay}</td>
                            <td>${statusBadge}</td>
                            <td class="small text-muted">${escapeHtml(b.note || '--')}</td>
                            <td class="text-end pe-3">${actionBtns}</td>
                        </tr>
                    `;
                }).join('');

                // 1. Sự kiện Xuất hủy lô
                const disposeModalEl = document.getElementById('disposeBatchModal');
                const disposeModal = disposeModalEl ? new bootstrap.Modal(disposeModalEl) : null;

                batchesBody.querySelectorAll('.btn-dispose-batch').forEach(dBtn => {
                    dBtn.addEventListener('click', function () {
                        if (!disposeModal) return;
                        document.getElementById('disposeBatchId').value = this.dataset.batchId;
                        document.getElementById('disposeBatchCodeLabel').textContent = this.dataset.batchCode;
                        document.getElementById('disposeBatchReasonInput').value = 'Hết hạn sử dụng';
                        disposeModal.show();
                    });
                });

                const btnConfirmDispose = document.getElementById('btnConfirmDisposeBatch');
                if (btnConfirmDispose && !btnConfirmDispose.dataset.bound) {
                    btnConfirmDispose.dataset.bound = '1';
                    btnConfirmDispose.addEventListener('click', async function () {
                        const bId = document.getElementById('disposeBatchId').value;
                        const reason = document.getElementById('disposeBatchReasonInput').value.trim() || 'Hết hạn sử dụng';
                        const fd = new FormData();
                        fd.append('batch_id', bId);
                        fd.append('reason', reason);

                        const r = await fetch(`${BASE_URL}/product/disposeBatch`, { method: 'POST', body: fd }).then(res => res.json());
                        if (disposeModal) disposeModal.hide();
                        if (r.success) {
                            showToastAlert('success', r.message);
                            setTimeout(() => location.reload(), 5000);
                        } else {
                            showToastAlert('danger', r.message || 'Không thể xuất hủy lô!');
                        }
                    });
                }

                // 2. Sự kiện Sửa HSD từng lô
                const editExpModalEl = document.getElementById('editBatchExpiryModal');
                const editExpModal = editExpModalEl ? new bootstrap.Modal(editExpModalEl) : null;

                batchesBody.querySelectorAll('.btn-edit-batch-expiry').forEach(eBtn => {
                    eBtn.addEventListener('click', function () {
                        if (!editExpModal) return;
                        document.getElementById('editExpiryBatchId').value = this.dataset.batchId;
                        document.getElementById('editExpiryBatchCodeLabel').textContent = this.dataset.batchCode;
                        document.getElementById('editBatchExpiryDateInput').value = this.dataset.expiry || '';
                        editExpModal.show();
                    });
                });

                const btnConfirmEditExp = document.getElementById('btnConfirmEditBatchExpiry');
                if (btnConfirmEditExp && !btnConfirmEditExp.dataset.bound) {
                    btnConfirmEditExp.dataset.bound = '1';
                    btnConfirmEditExp.addEventListener('click', async function () {
                        const bId = document.getElementById('editExpiryBatchId').value;
                        const newExp = document.getElementById('editBatchExpiryDateInput').value;
                        const fd = new FormData();
                        fd.append('batch_id', bId);
                        fd.append('expiry_date', newExp);

                        const r = await fetch(`${BASE_URL}/product/updateBatchExpiry`, { method: 'POST', body: fd }).then(res => res.json());
                        if (editExpModal) editExpModal.hide();
                        if (r.success) {
                            showToastAlert('success', r.message);
                            setTimeout(() => location.reload(), 5000);
                        } else {
                            showToastAlert('danger', r.message || 'Không thể cập nhật HSD!');
                        }
                    });
                }
            } catch (e) {
                batchesBody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Lỗi tải danh sách lô FEFO!</td></tr>';
            }
        }

        document.querySelectorAll('.btn-batches-trigger').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('batchesIngredientName').textContent = this.dataset.name;
                batchesModal.show();
                loadIngredientBatches(this.dataset.id, this.dataset.unit || '');
            });
        });
    }
    // =========================================================================
    // 5. MODAL NHẬP KHO, KIỂM KÊ, THẺ KHO, SỬA & XÓA NGUYÊN LIỆU (TRANG INDEX)
    // =========================================================================
    const addIngUnit = document.getElementById('addIngUnit');
    const addIngPurchaseUnit = document.getElementById('addIngPurchaseUnit');
    function syncAddUnitLabels() {
        if (!addIngUnit) return;
        const baseU = addIngUnit.value || 'gam';
        const purU = addIngPurchaseUnit ? addIngPurchaseUnit.value : '';
        document.getElementById('addConvBaseUnitText').textContent = baseU;
        document.getElementById('addMinUnitLabel').textContent = baseU;
        document.getElementById('addStockUnitLabel').textContent = purU ? purU : baseU;
    }
    if (addIngUnit) addIngUnit.addEventListener('change', syncAddUnitLabels);
    if (addIngPurchaseUnit) addIngPurchaseUnit.addEventListener('change', syncAddUnitLabels);

    const editIngUnit = document.getElementById('editIngUnit');
    if (editIngUnit) {
        editIngUnit.addEventListener('change', function () {
            document.getElementById('editConvBaseUnitText').textContent = this.value;
        });
    }

    // Modal Nhập kho
    const importModalEl = document.getElementById('importIngredientModal');
    if (importModalEl) {
        const importModal = new bootstrap.Modal(importModalEl);
        const modeWrapper = document.getElementById('importUnitModeWrapper');
        const modeSelect = document.getElementById('importUnitMode');
        const convHint = document.getElementById('importConvHint');
        const unitSpan = document.getElementById('importIngUnit');

        document.querySelectorAll('.btn-import-trigger').forEach(btn => {
            btn.addEventListener('click', function () {
                const baseUnit = this.dataset.unit;
                const purUnit = this.dataset.purchaseUnit || '';
                const convRate = parseFloat(this.dataset.convRate || 1);

                document.getElementById('importIngId').value = this.dataset.id;
                document.getElementById('importIngName').textContent = this.dataset.name;
                document.getElementById('importIngCurrentStock').textContent = `${this.dataset.stock} ${baseUnit}`;
                const costInput = document.getElementById('importIngCost');
                if (costInput) costInput.value = this.dataset.cost;
                document.getElementById('importIngExpiry').value = '';

                if (purUnit && convRate > 1) {
                    modeWrapper.style.display = '';
                    document.getElementById('optImportPurchase').textContent = `Nhập theo ${purUnit} (1 ${purUnit} = ${convRate} ${baseUnit})`;
                    document.getElementById('optImportBase').textContent = `Nhập lẻ theo ${baseUnit}`;
                    modeSelect.value = 'purchase';
                    unitSpan.textContent = purUnit;
                    convHint.textContent = `Quy đổi: 1 ${purUnit} = ${convRate} ${baseUnit}`;
                    convHint.classList.remove('d-none');
                    modeSelect.onchange = function () {
                        unitSpan.textContent = (this.value === 'purchase') ? purUnit : baseUnit;
                    };
                } else {
                    modeWrapper.style.display = 'none';
                    modeSelect.value = 'base';
                    unitSpan.textContent = baseUnit;
                    convHint.classList.add('d-none');
                }
                importModal.show();
            });
        });
    }

    // Modal Kiểm kê
    const auditModalEl = document.getElementById('auditIngredientModal');
    if (auditModalEl) {
        const auditModal = new bootstrap.Modal(auditModalEl);
        const displayInput = document.getElementById('auditIngDisplayInput');
        const hiddenBaseInput = document.getElementById('auditIngActualBase');
        const diffDisplay = document.getElementById('auditDiffDisplay');
        const unitModeWrapper = document.getElementById('auditUnitModeWrapper');
        const unitModeSelect = document.getElementById('auditUnitMode');
        const convertedHint = document.getElementById('auditConvertedHint');
        const reasonInput = document.getElementById('auditReasonInput');
        const reasonStar = document.getElementById('auditReasonReqStar');

        let currentSystemStock = 0, currentBaseUnit = '', currentPurUnit = '', currentConvRate = 1;

        function updateAuditDiff() {
            const rawVal = parseFloat(displayInput.value);
            if (isNaN(rawVal) || rawVal < 0) {
                hiddenBaseInput.value = '';
                diffDisplay.textContent = '--';
                return;
            }
            const isPurchaseMode = (unitModeSelect.value === 'purchase' && currentPurUnit && currentConvRate > 1);
            const actualBaseVal = isPurchaseMode ? Math.round(rawVal * currentConvRate * 1000) / 1000 : rawVal;
            hiddenBaseInput.value = actualBaseVal;

            if (isPurchaseMode) {
                convertedHint.textContent = `Quy đổi chuẩn kho: ${actualBaseVal.toLocaleString('vi-VN')} ${currentBaseUnit}`;
                convertedHint.classList.remove('d-none');
            } else {
                convertedHint.classList.add('d-none');
            }

            const diff = Math.round((actualBaseVal - currentSystemStock) * 100) / 100;
            if (diff === 0) {
                diffDisplay.textContent = `0 ${currentBaseUnit} (Khớp sổ)`;
                diffDisplay.className = 'fw-bold fs-6 text-success';
                reasonInput.required = false;
                reasonStar.classList.add('d-none');
            } else if (diff > 0) {
                diffDisplay.textContent = `+${diff} ${currentBaseUnit} (Thừa kho)`;
                diffDisplay.className = 'fw-bold fs-6 text-primary';
                reasonInput.required = true;
                reasonStar.classList.remove('d-none');
            } else {
                diffDisplay.textContent = `${diff} ${currentBaseUnit} (Hao hụt)`;
                diffDisplay.className = 'fw-bold fs-6 text-danger';
                reasonInput.required = true;
                reasonStar.classList.remove('d-none');
            }
        }

        displayInput.addEventListener('input', updateAuditDiff);
        unitModeSelect.addEventListener('change', function () {
            const isPur = (this.value === 'purchase' && currentPurUnit && currentConvRate > 1);
            document.getElementById('auditIngUnit').textContent = isPur ? currentPurUnit : currentBaseUnit;
            displayInput.value = isPur ? Math.round((currentSystemStock / currentConvRate) * 100) / 100 : currentSystemStock;
            updateAuditDiff();
        });

        document.querySelectorAll('.btn-audit-trigger').forEach(btn => {
            btn.addEventListener('click', function () {
                currentSystemStock = parseFloat(this.dataset.stock || 0);
                currentBaseUnit = this.dataset.unit || '';
                currentPurUnit = this.dataset.purchaseUnit || '';
                currentConvRate = parseFloat(this.dataset.convRate || 1);

                document.getElementById('auditIngId').value = this.dataset.id;
                document.getElementById('auditIngName').textContent = this.dataset.name;
                document.getElementById('auditIngCurrentStock').textContent = `${this.dataset.stockLabel || currentSystemStock} ${currentBaseUnit}`;
                document.getElementById('auditIngUnit').textContent = currentBaseUnit;

                if (currentPurUnit && currentConvRate > 1) {
                    unitModeWrapper.style.display = '';
                    document.getElementById('optAuditBase').textContent = `Kiểm kê theo ${currentBaseUnit}`;
                    document.getElementById('optAuditPurchase').textContent = `Kiểm kê theo ${currentPurUnit} (1 ${currentPurUnit} = ${currentConvRate} ${currentBaseUnit})`;
                    unitModeSelect.value = 'base';
                } else {
                    unitModeWrapper.style.display = 'none';
                    unitModeSelect.value = 'base';
                }

                displayInput.value = currentSystemStock;
                reasonInput.value = '';
                updateAuditDiff();
                auditModal.show();
            });
        });
    }

    // Modal Thẻ kho
    const logsModalEl = document.getElementById('ingredientLogsModal');
    if (logsModalEl) {
        const logsModal = new bootstrap.Modal(logsModalEl);
        const logsBody = document.getElementById('ingredientLogsBody');

        document.querySelectorAll('.btn-logs-trigger').forEach(btn => {
            btn.addEventListener('click', async function () {
                const id = this.dataset.id;
                const unit = this.dataset.unit || '';
                document.getElementById('logsIngredientName').textContent = this.dataset.name;
                document.getElementById('logsIngredientUnit').textContent = unit;
                logsBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Đang tải dữ liệu thẻ kho...</td></tr>';
                logsModal.show();

                try {
                    const res = await fetch(`${BASE_URL}/product/getIngredientLogs?id=${id}`).then(r => r.json());
                    const logs = res.logs || [];
                    if (logs.length === 0) {
                        logsBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Chưa có lịch sử xuất nhập kho nào.</td></tr>';
                        return;
                    }

                    const typeMap = {
                        'init':    '<span class="badge bg-secondary">Khởi tạo</span>',
                        'import':  '<span class="badge bg-success">Nhập kho</span>',
                        'export':  '<span class="badge bg-primary">Bán POS</span>',
                        'audit':   '<span class="badge bg-info text-dark">Kiểm kê</span>',
                        'dispose': '<span class="badge bg-danger">Xuất hủy</span>'
                    };

                    logsBody.innerHTML = logs.map(l => {
                        const qty = parseFloat(l.change_qty || 0);
                        const after = parseFloat(l.after_qty || 0);
                        const qtyBadge = qty > 0
                            ? `<span class="fw-bold text-success">+${qty} ${unit}</span>`
                            : (qty < 0 ? `<span class="fw-bold text-danger">${qty} ${unit}</span>` : `<span class="text-muted">0 ${unit}</span>`);
                        const logBranchBadge = (!Number(window.POS_BRANCH_ID) && l.branch_name)
                            ? `<span class="badge bg-light text-primary border me-1"><i class="fa-solid fa-store me-1"></i>${escapeHtml(l.branch_name)}</span>`
                            : '';

                        return `
                            <tr>
                                <td class="ps-3 text-muted text-nowrap">${l.created_at || ''}</td>
                                <td class="text-nowrap">${typeMap[l.action_type] || l.action_type}</td>
                                <td class="text-nowrap">${qtyBadge}</td>
                                <td class="fw-semibold text-nowrap">${after} ${unit}</td>
                                <td class="text-nowrap">${escapeHtml(l.created_by || 'Hệ thống')}</td>
                                <td class="pe-3 text-muted">${logBranchBadge}${escapeHtml(l.note || '-')}</td>
                            </tr>
                        `;
                    }).join('');
                } catch (e) {
                    logsBody.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-4">Lỗi khi tải lịch sử thẻ kho!</td></tr>';
                }
            });
        });
    }

    // Modal Sửa nguyên liệu & Modal Xóa
    const editIngModalEl = document.getElementById('editIngredientModal');
    if (editIngModalEl) {
        const editIngModal = new bootstrap.Modal(editIngModalEl);
        document.querySelectorAll('.btn-edit-ing-trigger').forEach(btn => {
            btn.addEventListener('click', function () {
                const unitVal = this.dataset.unit || 'gam';
                document.getElementById('editIngId').value = this.dataset.id;
                document.getElementById('editIngCode').value = this.dataset.code;
                document.getElementById('editIngName').value = this.dataset.name;
                document.getElementById('editIngCategory').value = this.dataset.category;
                document.getElementById('editIngUnit').value = unitVal;
                document.getElementById('editConvBaseUnitText').textContent = unitVal;
                document.getElementById('editIngPurchaseUnit').value = this.dataset.purchaseUnit || '';
                document.getElementById('editIngConvRate').value = this.dataset.convRate || 1;
                document.getElementById('editIngCost').value = this.dataset.cost;
                document.getElementById('editIngMin').value = this.dataset.min;
                editIngModal.show();
            });
        });
    }

    const deleteModalEl = document.getElementById('deleteConfirmModal');
    if (deleteModalEl) {
        const deleteModal = new bootstrap.Modal(deleteModalEl);
        const btnConfirmDelete = document.getElementById('btnConfirmDelete');
        const deleteProductName = document.getElementById('deleteProductName');
        const deleteModalTitle = document.getElementById('deleteModalTitle');

        document.querySelectorAll('.btn-delete-trigger').forEach(button => {
            button.addEventListener('click', function () {
                deleteModalTitle.textContent = 'Xác Nhận Xóa Sản Phẩm';
                deleteProductName.textContent = `"${this.dataset.name}"`;
                btnConfirmDelete.onclick = e => {e.preventDefault();window.smartPostForm(BASE_URL+'/product/delete',{id:this.dataset.id});};
                deleteModal.show();
            });
        });

        document.querySelectorAll('.btn-delete-ing-trigger').forEach(button => {
            button.addEventListener('click', function () {
                deleteModalTitle.textContent = 'Xác Nhận Xóa Nguyên Liệu';
                deleteProductName.textContent = `"${this.dataset.name}"`;
                btnConfirmDelete.onclick = e => {e.preventDefault();window.smartPostForm(BASE_URL+'/product/deleteIngredient',{id:this.dataset.id});};
                deleteModal.show();
            });
        });
    }

    // Modal Bình thí nghiệm BOM & Tính biên lợi nhuận (Xem cho Manager, Sửa/Lưu cho Admin)
    const recipeModalEl = document.getElementById('productRecipeModal');
    if (recipeModalEl) {
        const recipeModal = new bootstrap.Modal(recipeModalEl);
        const ingSelect = document.getElementById('recipeIngredientSelect');
        const unitLabel = document.getElementById('recipeSelectedUnit');
        const qtyInput = document.getElementById('recipeQtyInput');
        const tbody = document.getElementById('recipeTableBody');
        const alertBox = document.getElementById('recipeModalAlert');
        const costDisplay = document.getElementById('recipeCalculatedCostDisplay');
        const profitDisplay = document.getElementById('recipeGrossProfitDisplay');
        const marginBadge = document.getElementById('recipeMarginPercentDisplay');
        const salePriceHidden = document.getElementById('recipeProductSalePrice');
        let currentRecipeItems = [];

        function showRecipeAlert(msg, type = 'danger') {
            alertBox.className = `alert alert-${type} py-2 px-3 small mb-3`;
            alertBox.innerHTML = `<i class="fa-solid ${type === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation'} me-2"></i>${msg}`;
        }

        if (ingSelect) {
            ingSelect.addEventListener('change', function () {
                const opt = this.options[this.selectedIndex];
                unitLabel.textContent = opt && opt.dataset.unit ? opt.dataset.unit : '--';
            });
        }

        function updateModalProfitSummary(totalCost) {
            const salePrice = parseFloat(salePriceHidden ? salePriceHidden.value : 0) || 0;
            const roundedCost = Math.round(totalCost);
            const profit = salePrice - roundedCost;
            const margin = salePrice > 0 ? Math.round((profit / salePrice) * 1000) / 10 : 0;

            costDisplay.textContent = `${roundedCost.toLocaleString('vi-VN')} đ`;
            if (profitDisplay) {
                profitDisplay.textContent = `${profit.toLocaleString('vi-VN')} đ`;
                profitDisplay.className = `fw-bold fs-5 ${profit >= 0 ? 'text-success' : 'text-danger'}`;
            }
            if (marginBadge) {
                marginBadge.textContent = `${margin}%`;
                marginBadge.className = `badge fs-6 ${margin >= 50 ? 'bg-success' : (margin >= 25 ? 'bg-warning text-dark' : 'bg-danger')}`;
            }
        }

        function renderRecipeRows() {
            if (currentRecipeItems.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Chưa có nguyên liệu nào trong công thức.</td></tr>';
                updateModalProfitSummary(0);
                return;
            }
            let totalCost = 0;
            tbody.innerHTML = currentRecipeItems.map((item, idx) => {
                const lineCost = item.quantity_required * (item.unit_cost || 0);
                totalCost += lineCost;
                const qtyCell = IS_ADMIN
                    ? `<div class="input-group input-group-sm" style="width: 130px;">
                           <input type="number" step="any" min="0.001" class="form-control" value="${item.quantity_required}" onchange="updateModalRecipeQty(${idx}, this.value)">
                           <span class="input-group-text">${item.unit}</span>
                       </div>`
                    : `<span class="fw-bold">${item.quantity_required} ${item.unit}</span>`;
                const delCell = IS_ADMIN
                    ? `<button type="button" class="btn btn-sm text-danger border-0" onclick="removeModalRecipeRow(${idx})"><i class="fa-solid fa-trash"></i></button>`
                    : `<span class="text-muted small"><i class="fa-solid fa-lock"></i></span>`;

                return `
                    <tr>
                        <td class="ps-3 fw-semibold">${item.ingredient_name}</td>
                        <td>${qtyCell}</td>
                        <td class="text-muted small">${Math.round(item.unit_cost || 0).toLocaleString('vi-VN')} đ/${item.unit}</td>
                        <td class="fw-semibold text-primary">${Math.round(lineCost).toLocaleString('vi-VN')} đ</td>
                        <td class="text-center">${delCell}</td>
                    </tr>
                `;
            }).join('');
            updateModalProfitSummary(totalCost);
        }

        window.updateModalRecipeQty = function (idx, val) {
            const num = parseFloat(val);
            if (!isNaN(num) && num > 0) currentRecipeItems[idx].quantity_required = num;
            renderRecipeRows();
        };

        window.removeModalRecipeRow = function (idx) {
            if (!IS_ADMIN) return;
            currentRecipeItems.splice(idx, 1);
            renderRecipeRows();
        };

        document.querySelectorAll('.btn-recipe-trigger').forEach(btn => {
            btn.addEventListener('click', async function () {
                const pid = this.dataset.id;
                document.getElementById('recipeProductId').value = pid;
                document.getElementById('recipeProductName').textContent = this.dataset.name;
                if (salePriceHidden) salePriceHidden.value = this.dataset.price || 0;
                alertBox.className = 'd-none';
                tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Đang tải công thức...</td></tr>';
                recipeModal.show();

                const res = await fetch(`${BASE_URL}/product/getRecipe?product_id=${pid}`).then(r => r.json());
                currentRecipeItems = (res.recipes || []).map(r => ({
                    ingredient_id: parseInt(r.ingredient_id),
                    ingredient_name: r.ingredient_name,
                    unit: r.unit,
                    unit_cost: r.unit_cost !== undefined ? parseFloat(r.unit_cost) : (parseFloat(r.cost_price || 0) / Math.max(1, parseFloat(r.conversion_rate || 1))),
                    quantity_required: parseFloat(r.quantity_required)
                }));
                renderRecipeRows();
            });
        });

        const btnAddRecipeRow = document.getElementById('btnAddRecipeRow');
        if (btnAddRecipeRow) {
            btnAddRecipeRow.addEventListener('click', function () {
                const opt = ingSelect.options[ingSelect.selectedIndex];
                const ingId = parseInt(ingSelect.value || 0);
                const qty = parseFloat(qtyInput.value || 0);
                if (!ingId || isNaN(qty) || qty <= 0) {
                    showRecipeAlert('Vui lòng chọn nguyên liệu và nhập định lượng > 0!', 'danger');
                    return;
                }
                const existing = currentRecipeItems.find(i => i.ingredient_id === ingId);
                if (existing) existing.quantity_required += qty;
                else {
                    currentRecipeItems.push({
                        ingredient_id: ingId,
                        ingredient_name: opt.dataset.name,
                        unit: opt.dataset.unit,
                        unit_cost: parseFloat(opt.dataset.unitCost || 0),
                        quantity_required: qty
                    });
                }
                qtyInput.value = '';
                renderRecipeRows();
            });
        }

        const btnSaveProductRecipe = document.getElementById('btnSaveProductRecipe');
        if (btnSaveProductRecipe) {
            btnSaveProductRecipe.addEventListener('click', async function () {
                if (!currentRecipeItems.length) { showRecipeAlert('Công thức pha chế cần ít nhất một nguyên liệu.', 'danger'); return; }
                const pid = document.getElementById('recipeProductId').value;
                const res = await fetch(`${BASE_URL}/product/saveRecipe`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ product_id: pid, items: currentRecipeItems })
                }).then(r => r.json());

                if (res.success) {
                    showRecipeAlert(res.message, 'success');
                    setTimeout(() => location.reload(), 900);
                } else {
                    showRecipeAlert(res.message || 'Lỗi lưu công thức!', 'danger');
                }
            });
        }
    }

    // =========================================================================
    // 6. FORM TẠO & SỬA SẢN PHẨM / COMBO / BOM / BIÊN LỢI NHUẬN / DYNAMIC MODIFIERS
    // =========================================================================
    const productForm = document.getElementById('createProductForm') || document.getElementById('editProductForm');
    if (productForm) {
        const imageInput = document.getElementById('imageInput');
        const imgPreview = document.getElementById('imgPreview');
        if (imageInput && imgPreview) {
            imageInput.addEventListener('change', function (e) {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = ev => { imgPreview.src = ev.target.result; };
                    reader.readAsDataURL(file);
                }
            });
        }

        // Tạo mã SKU tự động từ tên sản phẩm
        const btnAutoSku = document.getElementById('btnAutoSku');
        const productCodeInput = document.getElementById('productCodeInput');
        const productNameInput = document.getElementById('productNameInput');
        if (btnAutoSku) {
            btnAutoSku.addEventListener('click', async function () {
                const nameVal = productNameInput.value.trim();
                const res = await fetch(`${BASE_URL}/product/generateSku?name=${encodeURIComponent(nameVal)}`).then(r => r.json());
                if (res.sku) {
                    productCodeInput.value = res.sku;
                    productCodeInput.classList.remove('is-invalid');
                }
            });
        }

        // Tính Lãi gộp (VNĐ) & Biên lợi nhuận (Margin %) theo thời gian thực
        const priceInput = document.getElementById('salePriceInput') || document.querySelector('input[name="price"]');
        const costPriceInput = document.getElementById('costPriceInput');
        const grossProfitText = document.getElementById('grossProfitText');
        const marginPercentBadge = document.getElementById('marginPercentBadge');

        function recalculateProfitMargin() {
            if (!priceInput || !costPriceInput) return;
            const sale = parseFloat(priceInput.value || 0);
            const cost = parseFloat(costPriceInput.value || 0);
            const profit = sale - cost;
            const margin = sale > 0 ? Math.round((profit / sale) * 1000) / 10 : 0;

            if (grossProfitText) {
                grossProfitText.textContent = `${Math.round(profit).toLocaleString('vi-VN')} đ`;
                grossProfitText.className = `fw-bold ${profit >= 0 ? 'text-success' : 'text-danger'}`;
            }
            if (marginPercentBadge) {
                marginPercentBadge.textContent = `${margin}%`;
                marginPercentBadge.className = `badge ${margin >= 50 ? 'bg-success' : (margin >= 25 ? 'bg-warning text-dark' : 'bg-danger')}`;
            }
        }

        if (priceInput) priceInput.addEventListener('input', recalculateProfitMargin);
        if (costPriceInput) costPriceInput.addEventListener('input', recalculateProfitMargin);
        recalculateProfitMargin();

        // Chuyển đổi chế độ Món Lẻ vs Combo Ưu Đãi
        const isComboCheckbox = document.getElementById('toggleIsCombo');
        const toggleManageStock = document.getElementById('toggleManageStock');
        const stockModeBlock = document.getElementById('stockModeBlock');
        const stockQuantityWrapper = document.getElementById('stockQuantityWrapper');
        const directStockExtraWrapper = document.getElementById('directStockExtraWrapper');
        const recipeStockHint = document.getElementById('recipeStockHint');
        const manageStockLabel = document.getElementById('manageStockLabel');
        const modifiersSection = document.getElementById('modifiersSection');
        const bomBuilderCard = document.getElementById('bomBuilderCard');
        const comboBuilderCard = document.getElementById('comboBuilderCard');
        const autoCostBadge = document.getElementById('autoCostBadge');

        function syncProductTypeUI() {
            const isCombo = isComboCheckbox && isComboCheckbox.checked;
            const isDirect = !isCombo && toggleManageStock && toggleManageStock.checked;

            if (isCombo) {
                if (stockModeBlock) stockModeBlock.classList.add('d-none');
                if (directStockExtraWrapper) directStockExtraWrapper.classList.add('d-none');
                if (modifiersSection) modifiersSection.classList.add('d-none');
                if (bomBuilderCard) bomBuilderCard.classList.add('d-none');
                if (comboBuilderCard) comboBuilderCard.classList.remove('d-none');
                if (autoCostBadge) {
                    autoCostBadge.classList.remove('d-none');
                    autoCostBadge.textContent = 'Tự cộng theo Combo';
                }
            } else {
                if (stockModeBlock) stockModeBlock.classList.remove('d-none');
                if (modifiersSection) modifiersSection.classList.remove('d-none');
                if (comboBuilderCard) comboBuilderCard.classList.add('d-none');

                if (isDirect) {
                    stockQuantityWrapper.classList.remove('d-none');
                    directStockExtraWrapper.classList.remove('d-none');
                    recipeStockHint.classList.add('d-none');
                    bomBuilderCard.classList.add('d-none');
                    if (autoCostBadge) autoCostBadge.classList.add('d-none');
                    manageStockLabel.textContent = 'Bật (Đếm chiếc/hộp)';
                } else {
                    stockQuantityWrapper.classList.add('d-none');
                    directStockExtraWrapper.classList.add('d-none');
                    recipeStockHint.classList.remove('d-none');
                    bomBuilderCard.classList.remove('d-none');
                    if (autoCostBadge) {
                        autoCostBadge.classList.remove('d-none');
                        autoCostBadge.textContent = 'Tự tính theo BOM';
                    }
                    manageStockLabel.textContent = 'Tắt (Pha chế)';
                }
            }
        }

        if (isComboCheckbox) isComboCheckbox.addEventListener('change', syncProductTypeUI);
        if (toggleManageStock) toggleManageStock.addEventListener('change', syncProductTypeUI);
        syncProductTypeUI();

        // ---------------------------------------------------------------------
        // 6.1. DYNAMIC MODIFIERS BUILDER (Radio, Checkbox, Stepper, Min/Max & BOM Option)
        // ---------------------------------------------------------------------
        const modContainer = document.getElementById('modifiersBuilderContainer');
        const modHiddenJson = document.getElementById('modifiersConfigJson');
        const btnAddModGroup = document.getElementById('btnAddModifierGroup');

        let modifierGroups = [];
        if (Array.isArray(window.POS_INITIAL_MODIFIERS) && window.POS_INITIAL_MODIFIERS.length > 0) {
            modifierGroups = window.POS_INITIAL_MODIFIERS;
        } else if (modHiddenJson && modHiddenJson.value) {
            try { modifierGroups = JSON.parse(modHiddenJson.value); } catch (e) { modifierGroups = []; }
        }

        function syncModifiersHiddenField() {
            if (modHiddenJson) {
                modHiddenJson.value = JSON.stringify(modifierGroups);
            }
        }

        function buildIngredientOptionsHtml(selectedId = 0) {
            let html = '<option value="">-- Chọn nguyên liệu trừ kho --</option>';
            INGREDIENTS_LIST.forEach(ing => {
                const sel = (parseInt(selectedId) === parseInt(ing.id)) ? 'selected' : '';
                html += `<option value="${ing.id}" ${sel}>${escapeHtml(ing.name)} (${escapeHtml(ing.unit)})</option>`;
            });
            return html;
        }

        function renderModifiersBuilder() {
            if (!modContainer) return;
            syncModifiersHiddenField();

            if (modifierGroups.length === 0) {
                modContainer.innerHTML = `
                    <div class="text-center text-muted small py-3 bg-white rounded-3 border border-dashed">
                        Chưa có nhóm tùy chọn nào. Bấm <strong>"+ Mẫu Trà Sữa / Cà Phê"</strong> hoặc <strong>"Thêm Nhóm Tùy Chọn"</strong> để tạo.
                    </div>
                `;
                return;
            }

            modContainer.innerHTML = modifierGroups.map((grp, gIdx) => {
                const isSingle = grp.type === 'single';
                const isStepper = grp.type === 'stepper';

                const optionsHtml = (grp.options || []).map((opt, oIdx) => {
                    const ingsHtml = (opt.ingredients || []).map((ing, iIdx) => `
                        <div class="d-flex align-items-center gap-1 mt-1 ps-3">
                            <i class="fa-solid fa-turn-up fa-rotate-90 text-info small"></i>
                            <select class="form-select form-select-sm" style="max-width: 220px;"
                                    onchange="updateModOptionIng(${gIdx}, ${oIdx}, ${iIdx}, 'ingredient_id', this.value)">
                                ${buildIngredientOptionsHtml(ing.ingredient_id)}
                            </select>
                            <input type="number" step="any" min="0.01" class="form-control form-control-sm" style="width: 90px;"
                                   placeholder="Định lượng" value="${ing.quantity || ''}"
                                   onchange="updateModOptionIng(${gIdx}, ${oIdx}, ${iIdx}, 'quantity', this.value)">
                            <button type="button" class="btn btn-sm text-danger border-0 p-1" onclick="removeModOptionIng(${gIdx}, ${oIdx}, ${iIdx})" title="Xóa nguyên liệu">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    `).join('');

                    return `
                        <div class="p-2 bg-light rounded-2 border mb-2">
                            <div class="row g-2 align-items-center">
                                <div class="col-md-5">
                                    <input type="text" class="form-control form-control-sm fw-semibold" placeholder="Tên lựa chọn (VD: Size L, Trân châu)"
                                           value="${escapeHtml(opt.label)}" onchange="updateModOption(${gIdx}, ${oIdx}, 'label', this.value)">
                                </div>
                                <div class="col-md-3">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">+</span>
                                        <input type="number" step="500" min="0" class="form-control" placeholder="Phụ phí"
                                               value="${opt.extra_price || 0}" onchange="updateModOption(${gIdx}, ${oIdx}, 'extra_price', this.value)">
                                        <span class="input-group-text">đ</span>
                                    </div>
                                </div>
                                <div class="col-md-2 ${isStepper ? '' : 'd-none'}">
                                    <div class="input-group input-group-sm" title="Số lượng tối đa khách được bấm +">
                                        <span class="input-group-text">Max</span>
                                        <input type="number" min="1" max="20" class="form-control" value="${opt.max_qty || 5}"
                                               onchange="updateModOption(${gIdx}, ${oIdx}, 'max_qty', this.value)">
                                    </div>
                                </div>
                                <div class="col-md-${isStepper ? '2' : '4'} text-end">
                                    <button type="button" class="btn btn-sm btn-outline-info py-0 px-2 me-1" onclick="addModOptionIng(${gIdx}, ${oIdx})" title="Gắn nguyên liệu trừ kho khi chọn option này">
                                        + BOM
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="removeModOption(${gIdx}, ${oIdx})" title="Xóa lựa chọn">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                            ${ingsHtml}
                        </div>
                    `;
                }).join('');

                return `
                    <div class="card border shadow-none bg-white p-3">
                        <div class="row g-2 align-items-center mb-2 pb-2 border-bottom">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-0 text-muted">Tên nhóm tùy chọn</label>
                                <input type="text" class="form-control form-control-sm fw-bold" placeholder="VD: Chọn Size, Topping..."
                                       value="${escapeHtml(grp.name)}" onchange="updateModGroup(${gIdx}, 'name', this.value)">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold mb-0 text-muted">Kiểu chọn trên POS</label>
                                <select class="form-select form-select-sm" onchange="updateModGroup(${gIdx}, 'type', this.value)">
                                    <option value="single" ${grp.type === 'single' ? 'selected' : ''}>Chọn 1 (Radio)</option>
                                    <option value="multi" ${grp.type === 'multi' ? 'selected' : ''}>Chọn nhiều (Checkbox)</option>
                                    <option value="stepper" ${grp.type === 'stepper' ? 'selected' : ''}>Chọn số lượng (Stepper +/-)</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold mb-0 text-muted">Tối thiểu (Min)</label>
                                <input type="number" min="0" max="10" class="form-control form-control-sm"
                                       value="${grp.min_select ?? (isSingle ? 1 : 0)}"
                                       onchange="updateModGroup(${gIdx}, 'min_select', this.value)">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold mb-0 text-muted">Tối đa (Max)</label>
                                <input type="number" min="1" max="20" class="form-control form-control-sm"
                                       value="${grp.max_select ?? (isSingle ? 1 : 5)}" ${isSingle ? 'disabled' : ''}
                                       onchange="updateModGroup(${gIdx}, 'max_select', this.value)">
                            </div>
                            <div class="col-md-1 text-end pt-3">
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeModGroup(${gIdx})" title="Xóa nhóm này">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </div>
                        </div>

                        <div>${optionsHtml}</div>

                        <div>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="addModOption(${gIdx})">
                                <i class="fa-solid fa-plus me-1"></i>Thêm lựa chọn con
                            </button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        // Các hàm thao tác toàn cục cho Dynamic Modifiers Builder
        window.updateModGroup = function (gIdx, field, val) {
            if (!modifierGroups[gIdx]) return;
            if (field === 'min_select' || field === 'max_select') {
                modifierGroups[gIdx][field] = Math.max(0, parseInt(val || 0));
            } else {
                modifierGroups[gIdx][field] = val;
                if (field === 'type' && val === 'single') {
                    modifierGroups[gIdx].min_select = 1;
                    modifierGroups[gIdx].max_select = 1;
                }
            }
            renderModifiersBuilder();
        };

        window.removeModGroup = function (gIdx) {
            modifierGroups.splice(gIdx, 1);
            renderModifiersBuilder();
        };

        window.addModOption = function (gIdx) {
            if (!modifierGroups[gIdx]) return;
            modifierGroups[gIdx].options.push({ label: '', extra_price: 0, max_qty: 5, ingredients: [] });
            renderModifiersBuilder();
        };

        window.updateModOption = function (gIdx, oIdx, field, val) {
            const opt = modifierGroups[gIdx]?.options?.[oIdx];
            if (!opt) return;
            opt[field] = (field === 'extra_price' || field === 'max_qty') ? Math.max(0, parseFloat(val || 0)) : val;
            syncModifiersHiddenField();
        };

        window.removeModOption = function (gIdx, oIdx) {
            modifierGroups[gIdx]?.options?.splice(oIdx, 1);
            renderModifiersBuilder();
        };

        window.addModOptionIng = function (gIdx, oIdx) {
            const opt = modifierGroups[gIdx]?.options?.[oIdx];
            if (!opt) return;
            if (!Array.isArray(opt.ingredients)) opt.ingredients = [];
            opt.ingredients.push({ ingredient_id: '', quantity: '' });
            renderModifiersBuilder();
        };

        window.updateModOptionIng = function (gIdx, oIdx, iIdx, field, val) {
            const ing = modifierGroups[gIdx]?.options?.[oIdx]?.ingredients?.[iIdx];
            if (!ing) return;
            ing[field] = (field === 'ingredient_id') ? parseInt(val || 0) : parseFloat(val || 0);
            syncModifiersHiddenField();
        };

        window.removeModOptionIng = function (gIdx, oIdx, iIdx) {
            modifierGroups[gIdx]?.options?.[oIdx]?.ingredients?.splice(iIdx, 1);
            renderModifiersBuilder();
        };

        if (btnAddModGroup) {
            btnAddModGroup.addEventListener('click', function () {
                modifierGroups.push({
                    code: 'group_' + (modifierGroups.length + 1),
                    name: '',
                    type: 'single',
                    min_select: 1,
                    max_select: 1,
                    options: [{ label: '', extra_price: 0, max_qty: 1, ingredients: [] }]
                });
                renderModifiersBuilder();
            });
        }

        // Thư viện mẫu nhanh (Size, Đường, Đá, Topping)
        document.querySelectorAll('.btn-quick-mod-preset').forEach(btn => {
            btn.addEventListener('click', function () {
                modifierGroups = [
                    {
                        code: 'size', name: 'Kích cỡ (Size)', type: 'single', min_select: 1, max_select: 1,
                        options: [
                            { label: 'Size M', extra_price: 0, max_qty: 1, ingredients: [] },
                            { label: 'Size L', extra_price: 6000, max_qty: 1, ingredients: [] }
                        ]
                    },
                    {
                        code: 'sugar', name: 'Mức đường', type: 'single', min_select: 1, max_select: 1,
                        options: [
                            { label: '100% Đường', extra_price: 0, max_qty: 1, ingredients: [] },
                            { label: '70% Đường', extra_price: 0, max_qty: 1, ingredients: [] },
                            { label: '50% Đường', extra_price: 0, max_qty: 1, ingredients: [] },
                            { label: 'Không Đường', extra_price: 0, max_qty: 1, ingredients: [] }
                        ]
                    },
                    {
                        code: 'ice', name: 'Mức đá', type: 'single', min_select: 1, max_select: 1,
                        options: [
                            { label: '100% Đá', extra_price: 0, max_qty: 1, ingredients: [] },
                            { label: '50% Đá', extra_price: 0, max_qty: 1, ingredients: [] },
                            { label: 'Không Đá', extra_price: 0, max_qty: 1, ingredients: [] }
                        ]
                    },
                    {
                        code: 'topping', name: 'Topping đi kèm', type: 'stepper', min_select: 0, max_select: 5,
                        options: [
                            { label: 'Trân Châu Đen', extra_price: 7000, max_qty: 3, ingredients: [] },
                            { label: 'Trân Châu 3Q', extra_price: 9000, max_qty: 3, ingredients: [] },
                            { label: 'Thạch Khúc Bạch', extra_price: 10000, max_qty: 3, ingredients: [] }
                        ]
                    }
                ];
                renderModifiersBuilder();
            });
        });

        renderModifiersBuilder();

        // ---------------------------------------------------------------------
        // 6.2. COMBO BUILDER (CẬP NHẬT GIÁ COST & TÍNH MARGIN %)
        // ---------------------------------------------------------------------
        const comboSelect = document.getElementById('comboProductSelect');
        const comboQtyInput = document.getElementById('comboQtyInput');
        const btnAddComboRow = document.getElementById('btnAddComboRow');
        const comboTableBody = document.getElementById('comboTableBody');
        const comboItemsJson = document.getElementById('comboItemsJson');
        const comboRetailTotalEl = document.getElementById('comboRetailTotal');
        const comboCostTotalEl = document.getElementById('comboCostTotal');
        const comboSuggestedPriceEl = document.getElementById('comboSuggestedPrice');

        let comboItems = [];
        if (comboItemsJson && comboItemsJson.value) {
            try { comboItems = JSON.parse(comboItemsJson.value); } catch (e) { comboItems = []; }
        }

        function renderComboTable(updatePriceFields = false) {
            if (!comboTableBody) return;
            comboItemsJson.value = JSON.stringify(comboItems.map(i => ({
                product_id: i.product_id,
                quantity: i.quantity
            })));

            if (comboItems.length === 0) {
                comboTableBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3 small">Chưa chọn món nào vào Combo. Vui lòng thêm ít nhất 2 món!</td></tr>';
                if (comboRetailTotalEl) comboRetailTotalEl.textContent = '0 đ';
                if (comboCostTotalEl) comboCostTotalEl.textContent = '0 đ';
                if (comboSuggestedPriceEl) comboSuggestedPriceEl.textContent = '0 đ';
                return;
            }

            let retailSum = 0, costSum = 0;
            comboTableBody.innerHTML = comboItems.map((item, idx) => {
                const lineRetail = item.price * item.quantity;
                const lineCost = item.cost_price * item.quantity;
                retailSum += lineRetail;
                costSum += lineCost;
                return `
                    <tr>
                        <td class="ps-3 fw-semibold">${escapeHtml(item.product_name)}</td>
                        <td>
                            <input type="number" min="1" max="20" class="form-control form-control-sm" style="width: 75px;"
                                   value="${item.quantity}" onchange="updateComboItemQty(${idx}, this.value)">
                        </td>
                        <td class="text-muted small">${Math.round(lineRetail).toLocaleString('vi-VN')} đ</td>
                        <td class="text-primary small fw-semibold">${Math.round(lineCost).toLocaleString('vi-VN')} đ</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm text-danger border-0" onclick="removeComboItemRow(${idx})">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');

            const suggestedPrice = Math.round((retailSum * 0.88) / 1000) * 1000;
            if (comboRetailTotalEl) comboRetailTotalEl.textContent = `${Math.round(retailSum).toLocaleString('vi-VN')} đ`;
            if (comboCostTotalEl) comboCostTotalEl.textContent = `${Math.round(costSum).toLocaleString('vi-VN')} đ`;
            if (comboSuggestedPriceEl) comboSuggestedPriceEl.textContent = `${suggestedPrice.toLocaleString('vi-VN')} đ`;

            if (updatePriceFields) {
                if (costPriceInput) costPriceInput.value = Math.round(costSum);
                if (priceInput && (!priceInput.value || parseFloat(priceInput.value) <= 0)) {
                    priceInput.value = suggestedPrice;
                }
                recalculateProfitMargin();
            }
        }

        window.updateComboItemQty = function (idx, val) {
            const num = parseInt(val);
            if (!isNaN(num) && num >= 1) comboItems[idx].quantity = num;
            renderComboTable(true);
        };

        window.removeComboItemRow = function (idx) {
            comboItems.splice(idx, 1);
            renderComboTable(true);
        };

        if (btnAddComboRow) {
            btnAddComboRow.addEventListener('click', function () {
                const opt = comboSelect.options[comboSelect.selectedIndex];
                const pid = parseInt(comboSelect.value || 0);
                const qty = parseInt(comboQtyInput.value || 1);
                if (!pid || isNaN(qty) || qty < 1) {
                    showToastAlert('danger', 'Vui lòng chọn món thành phần và số lượng >= 1!');
                    return;
                }
                const existing = comboItems.find(i => i.product_id === pid);
                if (existing) existing.quantity += qty;
                else {
                    comboItems.push({
                        product_id: pid,
                        product_name: opt.dataset.name,
                        price: parseFloat(opt.dataset.price || 0),
                        cost_price: parseFloat(opt.dataset.cost || 0),
                        quantity: qty
                    });
                }
                comboQtyInput.value = '1';
                renderComboTable(true);
            });
        }
        renderComboTable(false);

        // ---------------------------------------------------------------------
        // 6.3. BOM BUILDER TRONG CREATE / EDIT (CẬP NHẬT COGS & MARGIN %)
        // ---------------------------------------------------------------------
        const bomSelect = document.getElementById('bomIngredientSelect');
        const bomUnitLabel = document.getElementById('bomUnitLabel');
        const bomQtyInput = document.getElementById('bomQtyInput');
        const btnAddBomRow = document.getElementById('btnAddBomRow');
        const bomTableBody = document.getElementById('bomTableBody');
        const bomTotalCostBadge = document.getElementById('bomTotalCostBadge');
        const recipeItemsJson = document.getElementById('recipeItemsJson');

        let bomItems = [];
        if (recipeItemsJson && recipeItemsJson.value) {
            try { bomItems = JSON.parse(recipeItemsJson.value); } catch (e) { bomItems = []; }
        }

        if (bomSelect) {
            bomSelect.addEventListener('change', function () {
                const opt = this.options[this.selectedIndex];
                bomUnitLabel.textContent = (opt && opt.dataset.unit) ? opt.dataset.unit : '--';
            });
        }

        function renderBomTable(updateCostField = false) {
            if (!bomTableBody) return;
            recipeItemsJson.value = JSON.stringify(bomItems.map(i => ({
                ingredient_id: i.ingredient_id,
                quantity_required: i.quantity_required
            })));

            if (bomItems.length === 0) {
                bomTableBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3 small">Chưa chọn nguyên liệu nào. Bạn có thể thiết lập ngay tại đây hoặc cài sau.</td></tr>';
                if (bomTotalCostBadge) bomTotalCostBadge.textContent = 'Tổng Cost: 0 đ';
                if (updateCostField && costPriceInput) {
                    costPriceInput.value = 0;
                    recalculateProfitMargin();
                }
                return;
            }

            let totalCost = 0;
            bomTableBody.innerHTML = bomItems.map((item, idx) => {
                const lineCost = item.quantity_required * item.unit_cost;
                totalCost += lineCost;
                return `
                    <tr>
                        <td class="ps-3 fw-semibold">${item.ingredient_name}</td>
                        <td>
                            <div class="input-group input-group-sm" style="width: 135px;">
                                <input type="number" step="any" min="0.001" class="form-control" value="${item.quantity_required}"
                                       onchange="updateBomQty(${idx}, this.value)">
                                <span class="input-group-text">${item.unit}</span>
                            </div>
                        </td>
                        <td class="text-muted small">${Math.round(item.unit_cost).toLocaleString('vi-VN')} đ/${item.unit}</td>
                        <td class="fw-semibold text-primary">${Math.round(lineCost).toLocaleString('vi-VN')} đ</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm text-danger border-0" onclick="removeBomRow(${idx})">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');

            const roundedTotal = Math.round(totalCost);
            if (bomTotalCostBadge) bomTotalCostBadge.textContent = `Tổng Cost: ${roundedTotal.toLocaleString('vi-VN')} đ`;
            if (updateCostField && costPriceInput) {
                costPriceInput.value = roundedTotal;
                recalculateProfitMargin();
            }
        }

        window.updateBomQty = function (idx, val) {
            const num = parseFloat(val);
            if (!isNaN(num) && num > 0) bomItems[idx].quantity_required = num;
            renderBomTable(true);
        };

        window.removeBomRow = function (idx) {
            bomItems.splice(idx, 1);
            renderBomTable(true);
        };

        if (btnAddBomRow) {
            btnAddBomRow.addEventListener('click', function () {
                const opt = bomSelect.options[bomSelect.selectedIndex];
                const ingId = parseInt(bomSelect.value || 0);
                const qty = parseFloat(bomQtyInput.value || 0);
                if (!ingId || isNaN(qty) || qty <= 0) {
                    showToastAlert('danger', 'Vui lòng chọn nguyên liệu và nhập định lượng > 0!');
                    return;
                }
                const existing = bomItems.find(i => i.ingredient_id === ingId);
                if (existing) existing.quantity_required += qty;
                else {
                    bomItems.push({
                        ingredient_id: ingId,
                        ingredient_name: opt.dataset.name,
                        unit: opt.dataset.unit,
                        unit_cost: parseFloat(opt.dataset.unitCost || 0),
                        quantity_required: qty
                    });
                }
                bomQtyInput.value = '';
                renderBomTable(true);
            });
        }
        renderBomTable(false);
        productForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            const errorBox = document.getElementById('product-form-error');
            const fail = (message, field) => {
                errorBox.textContent = message;
                errorBox.classList.remove('d-none');
                const input = field ? productForm.elements.namedItem(field) : null;
                if (input && input.focus) { input.classList.add('is-invalid');input.focus(); }
                errorBox.scrollIntoView({behavior:'smooth',block:'center'});
            };
            errorBox.classList.add('d-none');
            productForm.querySelectorAll('.is-invalid').forEach(x=>x.classList.remove('is-invalid'));
            const sale = Number(priceInput?.value), cost = Number(costPriceInput?.value);
            if (!(sale > 0 && sale <= 100000000 && cost >= 0 && sale > cost)) {fail('Giá bán phải lớn hơn giá vốn và nằm trong khoảng hợp lệ.','price');return;}
            if (isComboCheckbox && isComboCheckbox.checked && comboItems.length < 2) {
                e.preventDefault();
                fail('Gói Combo phải bao gồm tối thiểu 2 món thành phần!');
                comboBuilderCard?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            if (imageInput && imageInput.files && imageInput.files[0]) {
                if (imageInput.files[0].size > 3 * 1024 * 1024) {
                    e.preventDefault();
                    fail('Kích thước ảnh vượt quá 3MB. Vui lòng chọn ảnh nhẹ hơn.');
                    return;
                }
            }
            const submit = productForm.querySelector('[type="submit"]');
            if (submit) submit.disabled=true;
            try {
                const response = await fetch(productForm.action,{method:'POST',body:new FormData(productForm),headers:{'X-Product-Form':'1',Accept:'application/json'}});
                const result = await response.json();
                if (!response.ok || !result.success) {fail(result.message || 'Không thể lưu sản phẩm.',result.field);return;}
                location.href = BASE_URL.replace(/\/+$/,'') + '/product';
            } catch(err) {fail('Không thể lưu sản phẩm. Vui lòng kiểm tra kết nối và thử lại.');}
            finally {if(submit)submit.disabled=false;}
        });
    }
});
// Menu thao tác được gắn ngoài khung cuộn; di chuyển nút gốc để giữ handler và quyền.
document.addEventListener('DOMContentLoaded',()=>{
    let panel=null,anchor=null,home=null,items=[];
    const close=()=>{if(!panel)return;items.forEach(x=>{x.button.classList.remove('warehouse-menu-item');x.button.querySelector('.warehouse-menu-label')?.remove();x.parent.append(x.button);});panel.remove();anchor.setAttribute('aria-expanded','false');panel=null;anchor=null;home=null;items=[];};
    for(const row of document.querySelectorAll('.warehouse-actions')){
        const button=document.createElement('button');button.type='button';button.className='warehouse-more';button.setAttribute('aria-label','Thao tác kho khác');button.setAttribute('aria-expanded','false');button.innerHTML='<i class="fa-solid fa-ellipsis"></i>';
        row.append(button);
        button.addEventListener('click',()=>{
            if(anchor===button){close();return;}close();anchor=button;home=row;button.setAttribute('aria-expanded','true');
            panel=document.createElement('div');panel.className='warehouse-menu-panel';
            const candidates=[row.querySelector('.btn-batches-trigger'),...row.querySelectorAll('.warehouse-secondary button')].filter(Boolean);
            items=candidates.map(btn=>({button:btn,parent:btn.parentElement}));
            items.forEach(({button:btn})=>{btn.classList.add('warehouse-menu-item');if(btn.classList.contains('warehouse-icon')){const label=document.createElement('span');label.className='warehouse-menu-label';label.textContent=btn.getAttribute('aria-label')||btn.title;btn.append(label);}panel.append(btn);});
            document.body.append(panel);
            const r=button.getBoundingClientRect();panel.style.left=Math.max(8,Math.min(innerWidth-panel.offsetWidth-8,r.right-panel.offsetWidth))+'px';panel.style.top=Math.max(8,r.bottom+panel.offsetHeight+8<=innerHeight?r.bottom+6:r.top-panel.offsetHeight-6)+'px';
            panel.querySelector('button')?.focus();panel.addEventListener('click',e=>{if(e.target.closest('button'))setTimeout(close,0);});
        });
    }
    document.addEventListener('click',e=>{if(panel&&!panel.contains(e.target)&&!anchor.contains(e.target))close();});
    document.addEventListener('keydown',e=>{if(e.key==='Escape'&&panel){const a=anchor;close();a.focus();}});
    window.addEventListener('resize',close);document.addEventListener('scroll',e=>{if(panel&&!panel.contains(e.target))close();},true);
});
