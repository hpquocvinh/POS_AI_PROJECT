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
        $branchId = filter_var($_POST['branch_id'] ?? null, FILTER_VALIDATE_INT);
        if ($branchId === false || $branchId === null || $branchId < 0) $this->jsonResponse(['success'=>false,'message'=>'Chi nhánh không hợp lệ.'],422);
        $working = ($_POST['scope'] ?? 'report') === 'working';
        if ($working && $branchId === 0) $this->jsonResponse(['success'=>false,'message'=>'POS cần chọn chi nhánh cụ thể.'],422);
        $role     = $this->getCurrentRole();
        $assigned = (int)($_SESSION['user']['branch_id'] ?? 1);

        if ($role !== 'admin') {
            $_SESSION['current_branch_id'] = $assigned;
            $this->jsonResponse(['success' => false, 'message' => 'Tài khoản của bạn được cố định tại chi nhánh được phân công!'], 403);
        }

        if ($branchId === 0) {
            if (!isset($_SESSION['working_branch_id'])) $_SESSION['working_branch_id']=BranchContext::working($_SESSION);
            $_SESSION['current_branch_id'] = 0;
            $_SESSION['user']['branch_name'] = 'Toàn chuỗi (Tất cả CN)';
            $this->jsonResponse(['success' => true, 'branch_id' => 0, 'branch_name' => 'Toàn chuỗi (Tất cả CN)']);
        }

        $branch = $this->staffModel->getBranchById($branchId);
        if (!$branch || (int)$branch['status']!==1) {
            $this->jsonResponse(['success' => false, 'message' => 'Chi nhánh không tồn tại!'], 404);
        }

        if ($working) { $_SESSION['working_branch_id']=(int)$branch['id']; }
        else { $_SESSION['current_branch_id']=(int)$branch['id']; $_SESSION['working_branch_id']=(int)$branch['id']; }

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
        // Admin xem theo ngữ cảnh báo cáo; quản lý chỉ được xem chi nhánh đã gán.
        $branchScope = $this->getActiveBranchId();
        if ($this->getCurrentRole() !== 'admin' && $branchScope <= 0) {
            $this->jsonResponse(['success'=>false,'message'=>'Tài khoản chưa có chi nhánh hợp lệ.'], 403);
        }
        // Hỗ trợ đường dẫn cũ /staff/detail/ID và URL query chuẩn.
        $staffId = filter_var($id ?: ($_GET['id'] ?? null), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$staffId) {
            $this->jsonResponse(['success'=>false,'message'=>'Mã nhân viên không hợp lệ.'], 400);
        }
        try {
            $detail = $this->staffModel->getStaffDetail($staffId, $branchScope);
            if (!$detail) {
                $this->jsonResponse(['success'=>false,'message'=>'Không tìm thấy hồ sơ nhân viên trong phạm vi truy cập.'], 404);
            }
            $this->jsonResponse(['success'=>true,'data'=>$detail]);
        } catch (Throwable $e) {
            error_log('[Staff detail] ' . $e->getMessage());
            $this->jsonResponse(['success'=>false,'message'=>'Chưa thể tải hồ sơ nhân viên. Vui lòng thử lại hoặc liên hệ quản trị viên.'], 500);
        }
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
            if (($payload['role'] ?? '') !== 'cashier') {
                $this->jsonResponse(['success' => false, 'message' => 'Quản lý chỉ được cấp tài khoản nhân viên và trưởng ca tại chi nhánh mình.'], 403);
            }
            if ($editingId === (int)($_SESSION['user']['id'] ?? 0) && isset($payload['status']) && (int)$payload['status'] !== 1) {
                $this->jsonResponse(['success' => false, 'message' => 'Không thể tự khóa tài khoản đang đăng nhập!'], 400);
            }
            $payload['branch_id'] = (int)($_SESSION['user']['branch_id'] ?? 1);
        }

        $editingId=(int)($payload['id']??0);
        if ($editingId===(int)($_SESSION['user']['id']??0)) {
            $payload['role']=$_SESSION['user']['role'];
            $payload['branch_id']=$_SESSION['user']['branch_id'];
            $payload['is_shift_lead']=$_SESSION['user']['is_shift_lead']??0;
        }
        try {
            $res = $this->staffModel->saveStaff($payload);
        } catch (Throwable $e) {
            error_log('[Staff save] '.$e->getMessage());
            $this->jsonResponse(['success'=>false,'message'=>'Không thể lưu hồ sơ. Vui lòng kiểm tra thông tin và thử lại.'],500);
        }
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
        if (!isset($_POST['status']) || !in_array((string)$_POST['status'], ['0','1'],true)) {
            $this->jsonResponse(['success'=>false,'message'=>'Trạng thái tài khoản không hợp lệ.'],422);
        }
        try {
            $res = $this->staffModel->toggleStaffStatus($staffId, $branchScope, (int)$_POST['status']);
        } catch (Throwable $e) {
            error_log('[Khóa tài khoản] '.$e->getMessage());
            $this->jsonResponse(['success'=>false,'message'=>'Không thể cập nhật trạng thái tài khoản.'],503);
        }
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
        try {
            $res = $this->staffModel->saveBranch($_POST);
        } catch (Throwable $e) {
            error_log('[Lưu chi nhánh] '.$e->getMessage());
            $this->jsonResponse(['success'=>false,'message'=>'Không thể lưu chi nhánh. Kiểm tra mã, tên và cấu hình cơ sở dữ liệu.'],503);
        }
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

        try {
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
        } catch (Throwable $e) {
            error_log('[Lọc nhật ký] '.$e->getMessage());
            $this->jsonResponse(['success'=>false,'message'=>'Không thể lọc nhật ký vận hành.'],503);
        }
    }
}