// Lọc danh mục và điền dữ liệu vào hộp thoại chỉnh sửa/xóa.
document.addEventListener("DOMContentLoaded", function() {
    const searchInput = document.getElementById('searchInput');
    const statusFilter = document.getElementById('statusFilter');
    const typeButtons = document.querySelectorAll('#typeTabGroup button');
    const rows = document.querySelectorAll('.category-row');
    const notFoundRow = document.getElementById('notFoundRow');
    const resultCount = document.getElementById('resultCount');
    let selectedType = '';

    function removeVietnameseTones(str) {
        if (!str) return '';
        str = str.toLowerCase();
        str = str.replace(/à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ/g, "a");
        str = str.replace(/è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ/g, "e");
        str = str.replace(/ì|í|ị|ỉ|ĩ/g, "i");
        str = str.replace(/ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ/g, "o");
        str = str.replace(/ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ/g, "u");
        str = str.replace(/ỳ|ý|ỵ|ỷ|ỹ/g, "y");
        str = str.replace(/đ/g, "d");
        str = str.replace(/\u0300|\u0301|\u0303|\u0309|\u0323/g, "");
        str = str.replace(/\u02C6|\u0306|\u031B/g, "");
        return str.trim();
    }

    function filterCategories() {
        const keyword = removeVietnameseTones(searchInput.value);
        const status = statusFilter.value;
        let visibleCount = 0;

        rows.forEach(row => {
            const name = removeVietnameseTones(row.getAttribute('data-name') || '');
            const desc = removeVietnameseTones(row.getAttribute('data-desc') || '');
            const type = row.getAttribute('data-type') || '';
            const rowStatus = row.getAttribute('data-status') || '';

            const matchKeyword = name.includes(keyword) || desc.includes(keyword);
            const matchType = (selectedType === '' || type === selectedType);
            const matchStatus = (status === '' || rowStatus === status);

            if (matchKeyword && matchType && matchStatus) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (resultCount) resultCount.textContent = visibleCount;
        if (notFoundRow) {
            notFoundRow.style.display = (visibleCount === 0 && rows.length > 0) ? '' : 'none';
        }
    }

    typeButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            typeButtons.forEach(b => {
                b.classList.remove('btn-primary', 'active');
                b.classList.add('btn-outline-primary');
            });
            this.classList.remove('btn-outline-primary');
            this.classList.add('btn-primary', 'active');
            selectedType = this.getAttribute('data-type');
            filterCategories();
        });
    });

    searchInput.addEventListener('input', filterCategories);
    statusFilter.addEventListener('change', filterCategories);

    document.getElementById('addCategoryModal')?.addEventListener('show.bs.modal', event => {
        const type = event.relatedTarget?.dataset.categoryCreate || selectedType || 'product';
        const modal = event.target;
        modal.querySelector('[name="type"]').value = type;
        modal.querySelector('.modal-title').textContent = type === 'ingredient' ? 'Thêm nhóm nguyên liệu' : 'Thêm danh mục món';
    });
    // Mở Modal Sửa & đổ dữ liệu
    const editModal = new bootstrap.Modal(document.getElementById('editCategoryModal'));
    document.querySelectorAll('.btn-edit-trigger').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('edit_id').value = this.getAttribute('data-id');
            document.getElementById('edit_name').value = this.getAttribute('data-name');
            document.getElementById('edit_desc').value = this.getAttribute('data-desc');
            document.getElementById('edit_type').value = this.getAttribute('data-type');
            document.getElementById('edit_status').value = this.getAttribute('data-status');
            editModal.show();
        });
    });

    // Mở Modal Xóa
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
    document.querySelectorAll('.btn-delete-trigger').forEach(btn => {
        btn.addEventListener('click', function() {
            const id = this.getAttribute('data-id');
            const name = this.getAttribute('data-name');
            document.getElementById('deleteCategoryName').textContent = `"${name}"`;
            document.getElementById('btnConfirmDelete').onclick = e => {e.preventDefault();window.smartPostForm(window.SMART_LAYOUT_BASE+'/category/delete',{id});};
            deleteModal.show();
        });
    });

    // Tự động ẩn Alert sau 3s
    document.querySelectorAll('.alert').forEach(alert => {
        setTimeout(() => {
            alert.style.transition = "opacity 0.5s ease";
            alert.style.opacity = "0";
            setTimeout(() => alert.remove(), 500);
        }, 3000);
    });
});
