<?php
// API thông báo dành cho quản trị viên và quản lý chi nhánh.
class NotificationController extends Controller {
    public function index() {
        $this->requireRole(['admin', 'manager']);
        header('Cache-Control: no-store, private');

        // Admin được xem toàn chuỗi; quản lý luôn bị giới hạn ở chi nhánh được phân công.
        $role = $this->getCurrentRole();
        $active = $this->getActiveBranchId();
        $scope = $role === 'admin' ? 0 : $active;
        if ($role !== 'admin' && $scope <= 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Chưa xác định chi nhánh.'], 403);
        }

        // API được gọi định kỳ; giải phóng khóa session trước khi truy vấn để không chặn POS.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            $groups = $this->model('NotificationModel')->getOperationalAlerts($scope, $active, (string)($_GET['group'] ?? ''), max(1,min(10000,(int)($_GET['page'] ?? 1))));
            $this->jsonResponse([
                'success' => true,
                'scope' => $role === 'admin' ? 'all' : 'assigned',
                'active_branch_id' => $active,
                'groups' => $groups
            ]);
        } catch (Throwable $e) {
            error_log('[Notifications] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Chưa tải được thông báo.'], 503);
        }
    }
}
