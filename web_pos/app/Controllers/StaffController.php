<?php
// app/Controllers/StaffController.php

class StaffController extends Controller {
    private $staffModel;

    public function __construct() {
        $this->staffModel = $this->model('StaffModel');
    }

    /**
     * Trang chính Quản lý Nhân viên, Nhật ký giám sát (Audit Log) & Danh sách Chi nhánh
     */
    public function index() {
        $this->requireRole(['admin', 'manager'], false);

        $role           = $this->getCurrentRole();
        $activeBranchId = $this->getActiveBranchId();
        $branches       = $this->staffModel->getAllBranches(false);

        // Manager chỉ xem nhân viên và log của chi nhánh mình; Admin xem theo chi nhánh đang chọn hoặc toàn chuỗi (0)
        $filterBranchId = ($role === 'admin') ? $activeBranchId : (int)($_SESSION['user']['branch_id'] ?? 1);

        $staffList = $this->staffModel->getStaffList($filterBranchId);
        $auditLogs = $this->staffModel->getAuditLogs(['branch_id' => $filterBranchId], 100);

        $this->view('staff/index', [
            'staffList'      => $staffList,
            'auditLogs'      => $auditLogs,
            'branches'       => $branches,
            'activeBranchId' => $filterBranchId,
            'currentRole'    => $role
        ]);
    }

    /**
     * API chuyển đổi chi nhánh vận hành trên Header (Admin được chọn mọi CN hoặc Toàn chuỗi)
     */
    public function switchBranch() {
        $branchId = (int)($_POST['branch_id'] ?? 1);
        $role     = $this->getCurrentRole();
        $assigned = (int)($_SESSION['user']['branch_id'] ?? 1);

        if ($role !== 'admin') {
            $_SESSION['current_branch_id'] = $assigned;
            $this->jsonResponse(['success' => false, 'message' => 'Tài khoản của bạn được cố định tại chi nhánh được phân công!'], 403);
        }

        if ($branchId === 0) {
            $_SESSION['current_branch_id'] = 0;
            $_SESSION['user']['branch_name'] = 'Toàn chuỗi (Tất cả CN)';
            $this->jsonResponse(['success' => true, 'branch_id' => 0, 'branch_name' => 'Toàn chuỗi (Tất cả CN)']);
        }

        $branch = $this->staffModel->getBranchById($branchId);
        if (!$branch) {
            $this->jsonResponse(['success' => false, 'message' => 'Chi nhánh không tồn tại!'], 404);
        }

        $_SESSION['current_branch_id'] = (int)$branch['id'];
        $_SESSION['user']['branch_name'] = $branch['branch_name'];

        $this->jsonResponse([
            'success'     => true,
            'branch_id'   => (int)$branch['id'],
            'branch_name' => $branch['branch_name']
        ]);
    }

    /**
     * API lấy chi tiết hồ sơ nhân viên + lịch sử ca + thao tác gần nhất
     */
    public function detail($id = 0) {
        $this->requireRole(['admin', 'manager'], true);
        $branchScope = $this->getCurrentRole() === 'manager' ? (int)($_SESSION['user']['branch_id'] ?? 1) : 0;
        $detail = $this->staffModel->getStaffDetail((int)$id, $branchScope);
        if (!$detail) {
            $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy hồ sơ nhân viên!'], 404);
        }
        $this->jsonResponse(['success' => true, 'data' => $detail]);
    }

    /**
     * API Thêm / Sửa nhân viên
     */
    public function save() {
        $this->requireRole(['admin', 'manager'], true);

        $role = $this->getCurrentRole();
        $payload = $_POST;
        if ((int)($payload['id'] ?? 0) === (int)($_SESSION['user']['id'] ?? 0) && isset($payload['status']) && (int)$payload['status'] !== 1) {
            $this->jsonResponse(['success' => false, 'message' => 'Không thể tự khóa tài khoản đang đăng nhập!'], 400);
        }

        // Manager không được tạo/sửa tài khoản Admin và chỉ gán nhân viên vào chi nhánh mình quản lý
        if ($role === 'manager') {
            $editingId = (int)($payload['id'] ?? 0);
            $managerBranchId = (int)($_SESSION['user']['branch_id'] ?? 1);
            if ($editingId > 0 && !$this->staffModel->staffBelongsToBranch($editingId, $managerBranchId)) {
                $this->jsonResponse(['success' => false, 'message' => 'Bạn chỉ được chỉnh sửa nhân viên thuộc chi nhánh mình quản lý.'], 403);
            }
            if (($payload['role'] ?? '') === 'admin') {
                $this->jsonResponse(['success' => false, 'message' => 'Quản lý chi nhánh không thể cấp quyền Quản trị viên (Admin)!'], 403);
            }
            if ($editingId === (int)($_SESSION['user']['id'] ?? 0) && isset($payload['status']) && (int)$payload['status'] !== 1) {
                $this->jsonResponse(['success' => false, 'message' => 'Không thể tự khóa tài khoản đang đăng nhập!'], 400);
            }
            $payload['branch_id'] = (int)($_SESSION['user']['branch_id'] ?? 1);
        }

        $res = $this->staffModel->saveStaff($payload);
        if ($res['success']) {
            $action = $res['is_new'] ? 'create_staff' : 'update_staff';
            $summary = ($res['is_new'] ? "Tạo tài khoản nhân viên mới: " : "Cập nhật hồ sơ nhân viên: ") . trim($payload['fullname'] ?? '');
            AuditLogger::log('staff', $action, $summary, $payload['username'] ?? '', 'normal');
        }

        $this->jsonResponse($res);
    }

    /**
     * API Khóa / Mở khóa tài khoản nhân viên
     */
    public function toggleStatus() {
        $this->requireRole(['admin', 'manager'], true);
        $staffId = (int)($_POST['id'] ?? 0);

        if ($staffId === (int)($_SESSION['user']['id'] ?? 0)) {
            $this->jsonResponse(['success' => false, 'message' => 'Không thể tự khóa tài khoản đang đăng nhập!'], 400);
        }

        $branchScope = $this->getCurrentRole() === 'manager' ? (int)($_SESSION['user']['branch_id'] ?? 1) : 0;
        $res = $this->staffModel->toggleStaffStatus($staffId, $branchScope);
        if ($res['success']) {
            $stText = $res['new_status'] === 1 ? 'Mở khóa tài khoản' : 'Khóa tài khoản';
            AuditLogger::log('staff', 'toggle_staff_status', "{$stText}: {$res['user']['fullname']}", $res['user']['username'], 'warning');
        }
        $this->jsonResponse($res);
    }

    /**
     * API Lưu Chi nhánh (Chỉ Admin)
     */
    public function saveBranch() {
        $this->requireRole(['admin'], true);
        $res = $this->staffModel->saveBranch($_POST);
        if ($res['success']) {
            AuditLogger::log('staff', 'save_branch', "Cập nhật thông tin chi nhánh: " . trim($_POST['branch_name'] ?? ''), strtoupper(trim($_POST['branch_code'] ?? '')), 'normal');
        }
        $this->jsonResponse($res);
    }

    /**
     * API Lọc Nhật ký thao tác nhân viên (Audit Logs)
     */
    public function filterLogs() {
        $this->requireRole(['admin', 'manager'], true);

        $role = $this->getCurrentRole();
        $branchId = ($role === 'admin')
            ? (int)($_GET['branch_id'] ?? $this->getActiveBranchId())
            : (int)($_SESSION['user']['branch_id'] ?? 1);

        $logs = $this->staffModel->getAuditLogs([
            'branch_id' => $branchId,
            'user_id'   => $_GET['user_id'] ?? '',
            'module'    => $_GET['module'] ?? '',
            'severity'  => $_GET['severity'] ?? '',
            'date_from' => $_GET['date_from'] ?? '',
            'date_to'   => $_GET['date_to'] ?? '',
            'keyword'   => $_GET['keyword'] ?? ''
        ], 150);

        $this->jsonResponse(['success' => true, 'logs' => $logs]);
    }
}