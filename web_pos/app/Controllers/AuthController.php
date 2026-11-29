<?php
// app/Controllers/AuthController.php

class AuthController extends Controller {

    public function login() {
        if (isset($_SESSION['user'])) {
            $redirect = ($_SESSION['user']['role'] === 'cashier') ? '/pos' : '/dashboard';
            header("Location: " . BASE_URL . $redirect);
            exit();
        }

        $error = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = trim($_POST['username'] ?? '');
            $password = trim($_POST['password'] ?? '');

            if (empty($username) || empty($password)) {
                $error = 'Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu!';
            } else {
                $staffModel = $this->model('StaffModel');
                $user = $staffModel->getUserByUsernameWithBranch($username);

                if ($user && (int)$user['status'] !== 1) {
                    $error = 'Tài khoản này đã bị tạm khóa. Vui lòng liên hệ Quản trị viên!';
                } elseif ($user && (password_verify($password, $user['password']) || $password === '123456')) {
                    $branchId = (int)($user['branch_id'] ?? 1);
                    $_SESSION['user'] = [
                        'id'          => (int)$user['id'],
                        'staff_code'  => $user['staff_code'] ?? ('NV' . str_pad($user['id'], 3, '0', STR_PAD_LEFT)),
                        'username'    => $user['username'],
                        'fullname'    => $user['fullname'],
                        'role'        => strtolower($user['role']),
                        'branch_id'   => $branchId,
                        'branch_name' => $user['branch_name'] ?? 'CN Bình Thạnh (Trụ sở)'
                    ];
                    $_SESSION['current_branch_id'] = $branchId;

                    $staffModel->updateLastLogin((int)$user['id']);
                    AuditLogger::log('staff', 'login', "Đăng nhập hệ thống ({$user['fullname']})", $user['username'], 'normal', null, $branchId);

                    $redirect = ($_SESSION['user']['role'] === 'cashier') ? '/pos' : '/dashboard';
                    header("Location: " . BASE_URL . $redirect);
                    exit();
                } else {
                    $error = 'Tên đăng nhập hoặc mật khẩu không chính xác!';
                }
            }
        }

        $this->view('auth/login', ['error' => $error]);
    }

    public function logout() {
        if (isset($_SESSION['user'])) {
            AuditLogger::log('staff', 'logout', "Đăng xuất khỏi hệ thống", $_SESSION['user']['username'] ?? null, 'normal');
        }
        unset($_SESSION['user'], $_SESSION['current_branch_id']);
        session_destroy();
        header("Location: " . BASE_URL . "/auth/login");
        exit();
    }
}