<?php
// app/Core/Controller.php
// Base Controller cung cấp các phương thức dùng chung cho toàn bộ hệ thống MVC

require_once __DIR__ . '/BranchContext.php';

class Controller {
    protected function model($model) {
        require_once "../app/Models/" . $model . ".php";
        return new $model();
    }

    protected function view($view, $data = []) {
        if (is_array($data)) {
            // Layout dùng chung danh sách chi nhánh; View chỉ nhận dữ liệu, không tự truy vấn DB.
            if ($view !== 'auth/login' && isset($_SESSION['user'])) {
                try {
                    $data['headerBranches'] = $this->model('BranchModel')->getActiveBranches();
                } catch (Throwable $e) {
                    error_log('[Header branches] ' . $e->getMessage());
                    $data['headerBranches'] = [];
                }
            }
            extract($data);
        }

        if (file_exists("../app/Views/" . $view . ".php")) {
            require_once "../app/Views/" . $view . ".php";
        } else {
            die("View " . $view . " không tồn tại.");
        }
    }

    /**
     * Lấy thông tin người dùng hiện tại từ Session
     */
    protected function getCurrentUser() {
        return $_SESSION['user'] ?? null;
    }

    /**
     * Lấy vai trò hiện tại: admin | manager | cashier
     */
    protected function getCurrentRole() {
        return strtolower($_SESSION['user']['role'] ?? 'cashier');
    }

    /**
     * Lấy ID chi nhánh đang vận hành (0 = Toàn chuỗi - chỉ dành cho Admin)
     */
    protected function getActiveBranchId() {
        return BranchContext::forController($_SESSION, defined('ACTIVE_CONTROLLER') ? ACTIVE_CONTROLLER : '');
    }

    /**
     * Chốt chặn kiểm tra quyền ngay trong từng Action nhạy cảm (xóa, hủy, chốt ca hộ...)
     */
    protected function requireRole(array $allowedRoles, $isJson = true) {
        $role = $this->getCurrentRole();
        if (!in_array($role, $allowedRoles, true)) {
            if ($isJson) {
                $this->jsonResponse(['success' => false, 'message' => 'Từ chối truy cập: Chức năng chỉ dành cho Quản lý / Quản trị viên!'], 403);
            } else {
                $_SESSION['flash_error'] = 'Bạn không có quyền thực hiện thao tác này!';
                header("Location: " . BASE_URL . "/pos");
                exit();
            }
        }
    }

    /**
     * Trả dữ liệu JSON chuẩn cho các API AJAX
     */
    protected function jsonResponse($payload, $statusCode = 200) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit();
    }
}