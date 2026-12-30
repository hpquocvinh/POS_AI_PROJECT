<?php require_once "../app/Views/layouts/header.php"; ?>
<link rel="stylesheet" href="<?= $assetBase ?>/css/staff.css?v=<?= time() ?>">

<?php
$totalStaff   = count($staffList);
$activeStaff  = count(array_filter($staffList, fn($s) => (int)$s['status'] === 1));
$dangerLogs   = count(array_filter($auditLogs, fn($l) => $l['severity'] === 'danger'));
$warningLogs  = count(array_filter($auditLogs, fn($l) => $l['severity'] === 'warning'));
?>

<div class="staff-header-card d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <span class="badge bg-primary-subtle text-primary mb-2 px-3 py-1 rounded-pill fw-semibold">
            <i class="fa-solid fa-shield-halved me-1"></i> RBAC & Audit Trail
        </span>
        <h4 class="fw-bold mb-1">Quản Lý Nhân Sự, Chi Nhánh & Nhật Ký Vận Hành</h4>
        <p class="text-white-50 mb-0 small">Phân quyền 3 cấp (Quản trị viên / Quản lý / Thu ngân) và truy vết mọi thao tác nhạy cảm trên toàn hệ thống</p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($currentRole === 'admin'): ?>
        <button type="button" class="btn btn-outline-light rounded-pill px-3" onclick="openBranchModal()">
            <i class="fa-solid fa-store me-1"></i> Thêm Chi Nhánh
        </button>
        <?php endif; ?>
        <button type="button" class="btn btn-primary rounded-pill px-4 fw-semibold" onclick="openStaffModal()">
            <i class="fa-solid fa-user-plus me-1"></i> Thêm Nhân Viên
        </button>
    </div>
</div>

<!-- KPI Summary -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="staff-kpi-card">
            <div class="text-muted small fw-semibold mb-1">Tổng Nhân Sự Đang Quản Lý</div>
            <div class="fs-4 fw-bold text-dark"><?= $activeStaff ?> <span class="fs-6 text-muted fw-normal">/ <?= $totalStaff ?> tài khoản</span></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="staff-kpi-card">
            <div class="text-muted small fw-semibold mb-1">Số Chi Nhánh Hoạt Động</div>
            <div class="fs-4 fw-bold text-primary"><?= count(array_filter($branches, fn($b) => (int)$b['status'] === 1)) ?> <span class="fs-6 text-muted fw-normal">điểm bán</span></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="staff-kpi-card">
            <div class="text-muted small fw-semibold mb-1">Thao Tác Nhạy Cảm (Hủy Đơn/Kho)</div>
            <div class="fs-4 fw-bold text-danger"><?= $dangerLogs ?> <span class="fs-6 text-muted fw-normal">lượt ghi nhận</span></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="staff-kpi-card">
            <div class="text-muted small fw-semibold mb-1">Cảnh Báo Vận Hành (Ca/Đặt Bàn)</div>
            <div class="fs-4 fw-bold text-warning"><?= $warningLogs ?> <span class="fs-6 text-muted fw-normal">lượt ghi nhận</span></div>
        </div>
    </div>
</div>

<!-- Main Card with Tabs -->
<div class="card-custom">
    <ul class="nav nav-tabs staff-tabs px-3 pt-2 border-bottom" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-staff-list" type="button">
                <i class="fa-solid fa-users-gear me-1"></i> Danh Sách Nhân Viên (<?= $totalStaff ?>)
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-audit-logs" type="button">
                <i class="fa-solid fa-clock-rotate-left me-1"></i> Nhật Ký Thao Tác Nhân Viên
                <?php if ($dangerLogs > 0): ?>
                    <span class="badge bg-danger rounded-pill ms-1"><?= $dangerLogs ?></span>
                <?php endif; ?>
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-branches" type="button">
                <i class="fa-solid fa-building-store me-1"></i> Hệ Thống Chi Nhánh (<?= count($branches) ?>)
            </button>
        </li>
    </ul>

    <div class="tab-content p-4">
        <!-- TAB 1: DANH SÁCH NHÂN VIÊN -->
        <div class="tab-pane fade show active" id="tab-staff-list">
            <div class="table-responsive">
                <table id="staffTable" class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mã NV</th>
                            <th>Họ Tên & Tài Khoản</th>
                            <th>Chức Vụ (RBAC)</th>
                            <th>Chi Nhánh Làm Việc</th>
                            <th class="text-end">Đơn Đã Bán</th>
                            <th class="text-end">Doanh Thu Tạo Ra</th>
                            <th class="text-center">Trạng Thái</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($staffList as $st): 
                            $roleMap = [
                                'admin'   => ['label' => 'Quản trị viên', 'class' => 'role-badge-admin'],
                                'manager' => ['label' => 'Quản lý cửa hàng', 'class' => 'role-badge-manager'],
                                'cashier' => ['label' => 'Thu ngân POS', 'class' => 'role-badge-cashier']
                            ];
                            $rInfo = $roleMap[$st['role']] ?? $roleMap['cashier'];
                        ?>
                        <tr>
                            <td class="fw-bold text-primary"><?= htmlspecialchars($st['staff_code'] ?? ('NV' . str_pad($st['id'], 3, '0', STR_PAD_LEFT))) ?></td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($st['fullname']) ?></div>
                                <div class="small text-muted">@<?= htmlspecialchars($st['username']) ?> <?= !empty($st['phone']) ? '• ' . htmlspecialchars($st['phone']) : '' ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $rInfo['class'] ?> px-3 py-1 rounded-pill fw-semibold"><?= $rInfo['label'] ?></span>
                            </td>
                            <td>
                                <span class="small fw-semibold text-dark"><i class="fa-solid fa-location-dot text-muted me-1"></i><?= htmlspecialchars($st['branch_name'] ?? 'CN Bình Thạnh') ?></span>
                            </td>
                            <td class="text-end fw-semibold">
                                <?= number_format($st['total_orders']) ?> đơn
                                <?php if ((int)$st['cancelled_orders'] > 0): ?>
                                    <div class="small text-danger">(<?= $st['cancelled_orders'] ?> hủy)</div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-bold text-success"><?= number_format($st['total_revenue']) ?>đ</td>
                            <td class="text-center">
                                <?php if (!empty($st['is_shift_lead'])): ?><span class="badge bg-info-subtle text-info border ms-1">Trưởng ca</span><?php endif; ?>
                                <?php if ((int)$st['status'] === 1): ?>
                                    <span class="badge bg-success-subtle text-success rounded-pill px-3">Đang hoạt động</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary rounded-pill px-3">Đã tạm khóa</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center staff-action-cell">
                                <div class="staff-action-group">
                                <button class="btn btn-sm btn-light border" title="Hồ sơ & Lịch sử thao tác" onclick="viewStaffDetail(<?= (int)$st['id'] ?>)">
                                    <i class="fa-solid fa-eye text-primary"></i>
                                </button>
                                <?php if ($currentRole === 'admin' || $st['role'] === 'cashier'): ?>
                                <button class="btn btn-sm btn-light border" title="Chỉnh sửa / Đổi mật khẩu" onclick='openStaffModal(<?= json_encode([
                                    "id" => $st["id"],
                                    "username" => $st["username"],
                                    "fullname" => $st["fullname"],
                                    "phone" => $st["phone"] ?? "",
                                    "role" => $st["role"],
                                    "is_shift_lead" => $st["is_shift_lead"] ?? 0,
                                    "branch_id" => $st["branch_id"],
                                    "status" => $st["status"]
                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                    <i class="fa-solid fa-pen text-dark"></i>
                                </button>
                                <?php if ((int)$st['id'] !== (int)($_SESSION['user']['id'] ?? 0)): ?>
                                <button class="btn btn-sm btn-light border" title="<?= (int)$st['status'] === 1 ? 'Khóa tài khoản' : 'Mở khóa tài khoản' ?>" data-staff-name="<?= htmlspecialchars($st['fullname'], ENT_QUOTES, 'UTF-8') ?>" onclick="toggleStaffStatus(<?= (int)$st['id'] ?>, this.dataset.staffName, <?= (int)$st['status'] ?>)">
                                    <i class="fa-solid <?= (int)$st['status'] === 1 ? 'fa-lock text-danger' : 'fa-unlock text-success' ?>"></i>
                                </button>
                                <?php endif; ?>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 2: NHẬT KÝ GIÁM SÁT THAO TÁC (AUDIT LOG) -->
        <div class="tab-pane fade" id="tab-audit-logs">
            <div class="row g-2 mb-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Tìm kiếm nội dung / Mã chứng từ</label>
                    <input type="text" id="log-filter-keyword" class="form-control form-control-sm" placeholder="VD: HD179..., Bàn 02, hủy đơn...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Nhân viên thực hiện</label>
                    <select id="log-filter-user" class="form-select form-select-sm">
                        <option value="">-- Tất cả nhân viên --</option>
                        <?php foreach ($staffList as $st): ?>
                            <option value="<?= (int)$st['id'] ?>"><?= htmlspecialchars($st['fullname']) ?> (<?= $st['staff_code'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Phân hệ nghiệp vụ</label>
                    <select id="log-filter-module" class="form-select form-select-sm">
                        <option value="">-- Tất cả phân hệ --</option>
                        <option value="order">Đơn hàng & Hoàn hủy</option>
                        <option value="reservation">Đặt bàn & Hủy bàn</option>
                        <option value="inventory">Kho & Xuất hủy FEFO</option>
                        <option value="pos">Ca làm việc & POS</option>
                        <option value="product">Thực đơn & Công thức BOM</option>
                        <option value="staff">Nhân sự & Hệ thống</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Mức độ cảnh báo</label>
                    <select id="log-filter-severity" class="form-select form-select-sm">
                        <option value="">-- Tất cả mức độ --</option>
                        <option value="danger">Nhạy cảm</option>
                        <option value="warning">Lưu ý</option>
                        <option value="normal">Bình thường</option>
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label small fw-semibold text-muted mb-1" for="log-filter-from">Từ ngày</label><input type="date" id="log-filter-from" class="form-control form-control-sm"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold text-muted mb-1" for="log-filter-to">Đến ngày</label><input type="date" id="log-filter-to" class="form-control form-control-sm"></div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" onclick="filterAuditLogs()">
                        <i class="fa-solid fa-filter me-1"></i> Lọc Nhật Ký
                    </button>
                    <button type="button" class="btn btn-light btn-sm border px-3" onclick="resetAuditFilter()">
                        Đặt lại
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table id="auditLogsTable" class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 155px;">Thời Gian</th>
                            <th>Nhân Viên</th>
                            <th>Chi Nhánh</th>
                            <th>Phân Hệ</th>
                            <th>Mã Chứng Từ</th>
                            <th>Chi Tiết Thao Tác</th>
                            <th class="text-center">Mức Độ</th>
                        </tr>
                    </thead>
                    <tbody id="audit-logs-tbody">
                        <?php if (empty($auditLogs)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">Chưa có dữ liệu nhật ký thao tác nào được ghi nhận.</td></tr>
                        <?php else: ?>
                            <?php foreach ($auditLogs as $log): 
                                $sevClass = 'audit-severity-' . ($log['severity'] ?? 'normal');
                                $sevLabel = $log['severity'] === 'danger' ? 'Nhạy cảm' : ($log['severity'] === 'warning' ? 'Lưu ý' : 'Bình thường');
                            ?>
                            <tr>
                                <td class="small text-muted fw-semibold"><?= date('d/m/Y H:i:s', strtotime($log['created_at'])) ?></td>
                                <td>
                                    <div class="fw-bold text-dark small"><?= htmlspecialchars($log['actor_name']) ?></div>
                                    <span class="badge bg-light text-secondary border" style="font-size:10px;"><?= htmlspecialchars($log['actor_role']) ?></span>
                                </td>
                                <td class="small"><?= htmlspecialchars($log['branch_name'] ?? 'CN01') ?></td>
                                <td><span class="badge bg-primary-subtle text-primary text-uppercase"><?= htmlspecialchars($log['module']) ?></span></td>
                                <td class="fw-bold small text-dark"><?= htmlspecialchars($log['target_code'] ?: '--') ?></td>
                                <td class="small"><?= htmlspecialchars($log['summary']) ?></td>
                                <td class="text-center"><span class="badge <?= $sevClass ?> rounded-pill px-2"><?= $sevLabel ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 3: QUẢN LÝ CHI NHÁNH -->
        <div class="tab-pane fade" id="tab-branches">
            <div class="row g-3">
                <?php foreach ($branches as $br): ?>
                <div class="col-md-6">
                    <div class="border rounded-4 p-3 bg-white h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <span class="badge bg-dark me-1"><?= htmlspecialchars($br['branch_code']) ?></span>
                                    <span class="fw-bold fs-6 text-dark"><?= htmlspecialchars($br['branch_name']) ?></span>
                                </div>
                                <span class="badge <?= (int)$br['status'] === 1 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> rounded-pill">
                                    <?= (int)$br['status'] === 1 ? 'Đang hoạt động' : 'Tạm ngưng' ?>
                                </span>
                            </div>
                            <div class="small text-muted mb-1"><i class="fa-solid fa-location-dot me-2 text-primary"></i><?= htmlspecialchars($br['address'] ?: 'Chưa cập nhật địa chỉ') ?></div>
                            <div class="small text-muted mb-2"><i class="fa-solid fa-phone me-2 text-success"></i><?= htmlspecialchars($br['phone'] ?: 'Chưa cập nhật SĐT') ?></div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-2">
                            <span class="small fw-semibold text-secondary"><i class="fa-solid fa-users me-1"></i> <?= (int)$br['active_staff_count'] ?> nhân sự đang làm việc</span>
                            <?php if ($currentRole === 'admin'): ?>
                            <button class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick='openBranchModal(<?= json_encode($br, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                <i class="fa-solid fa-pen me-1"></i> Sửa chi nhánh
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- MODAL THÊM / SỬA NHÂN VIÊN -->
<div class="modal fade" id="staffFormModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="staffModalTitle">Thêm Nhân Viên Mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="staffForm" onsubmit="submitStaffForm(event)">
                <div class="modal-body p-4">
                    <input type="hidden" name="id" id="staff-id" value="0">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Họ và Tên <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="fullname" id="staff-fullname" required placeholder="VD: Nguyễn Văn A">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Số Điện Thoại</label>
                            <input type="tel" class="form-control" name="phone" id="staff-phone" maxlength="10" pattern="(03|05|07|08|09)[0-9]{8}" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="Nhập SĐT...">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Tên Đăng Nhập <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="username" id="staff-username" required placeholder="VD: thungan02">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Mật Khẩu <span class="text-muted fw-normal" id="pwd-hint">(Tối thiểu 8 ký tự)</span></label>
                            <div class="input-group"><input type="password" class="form-control" name="password" id="staff-password" autocomplete="new-password" placeholder="Nhập mật khẩu mới"><button type="button" class="btn btn-outline-secondary" id="staff-pwd-toggle" aria-label="Hiện mật khẩu đang nhập"><i class="fa-solid fa-eye"></i></button></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Vai Trò Phân Quyền</label>
                            <select class="form-select" name="role" id="staff-role">
                                <option value="cashier">Thu ngân POS (Cashier)</option>
                                <?php if ($currentRole === 'admin'): ?>
                                <option value="manager">Quản lý cửa hàng</option>
                                <option value="admin">Quản trị viên chuỗi (Admin)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Chi Nhánh Làm Việc</label>
                            <select class="form-select" name="branch_id" id="staff-branch" <?= $currentRole !== 'admin' ? 'disabled' : '' ?>>
                                <?php foreach ($branches as $br): ?>
                                    <option value="<?= (int)$br['id'] ?>" <?= (int)$br['id'] === (int)$activeBranchId ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($br['branch_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12" id="shiftLeadOptionWrap">
                            <div class="form-check form-switch border rounded-3 p-3 ps-5">
                                <input class="form-check-input" type="checkbox" name="is_shift_lead" id="staff-is-shift-lead" value="1">
                                <label class="form-check-label fw-semibold" for="staff-is-shift-lead">Trưởng ca</label>
                                <div class="form-text">Chỉ áp dụng cho Thu ngân. Được nhập lô nguyên liệu, kiểm kê và điều chỉnh tồn thành phẩm tại chi nhánh; không được sửa giá, BOM, HSD lô hoặc xuất hủy.</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">Lưu Hồ Sơ</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL CHI TIẾT HỒ SƠ & NHẬT KÝ THAO TÁC NHÂN VIÊN -->
<div class="modal fade" id="staffDetailModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="detail-staff-title">Hồ Sơ Nhân Viên</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="staff-detail-body">
                <div class="text-center py-5 text-muted"><i class="fa-solid fa-spinner fa-spin me-2"></i> Đang tải dữ liệu...</div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL THÊM / SỬA CHI NHÁNH -->
<div class="modal fade" id="branchFormModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="branchModalTitle">Thêm Chi Nhánh Mới</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="branchForm" onsubmit="submitBranchForm(event)">
                <div id="branch-form-error" class="alert alert-danger mx-3 mt-3 mb-0 d-none" role="alert"></div>
                <div class="modal-body p-4">
                    <input type="hidden" name="id" id="branch-id" value="0">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Mã Chi Nhánh <span class="text-danger">*</span></label>
                            <input type="text" class="form-control text-uppercase" name="branch_code" id="branch-code" required placeholder="CN05">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold small">Tên Chi Nhánh <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="branch_name" id="branch-name" required placeholder="VD: CN Gò Vấp (Quang Trung)">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small">Địa Chỉ (In trên hóa đơn nhiệt 80mm)</label>
                            <input type="text" class="form-control" name="address" id="branch-address" placeholder="Số nhà, tên đường, quận/huyện...">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Hotline Chi Nhánh</label>
                            <input type="text" class="form-control" name="phone" id="branch-phone" placeholder="0901 xxx xxx">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Trạng Thái</label>
                            <select class="form-select" name="status" id="branch-status">
                                <option value="1">Đang hoạt động</option>
                                <option value="0">Tạm ngưng</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">Lưu Chi Nhánh</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const STAFF_BASE_URL = '<?= BASE_URL ?>';
</script>
<script src="<?= $assetBase ?>/js/staff.js?v=<?= time() ?>"></script>
<?php require_once "../app/Views/layouts/footer.php"; ?>