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
            $password = (string)($_POST['password'] ?? '');

            if ($username === '' || $password === '') {
                $error = 'Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu!';
            } else {
                $staffModel = $this->model('StaffModel');
                $user = $staffModel->getUserByUsernameWithBranch($username);

                if ($user && (int)$user['status'] === 1 && password_verify($password, $user['password'])) {
                    session_regenerate_id(true);
                    $_SESSION['csrf_token']=bin2hex(random_bytes(32));
                    $_SESSION['auth_version']=hash('sha256',$user['password']);
                    $branchId = (int)($user['branch_id'] ?? 1);
                    $_SESSION['user'] = [
                        'id'          => (int)$user['id'],
                        'staff_code'  => $user['staff_code'] ?? ('NV' . str_pad($user['id'], 3, '0', STR_PAD_LEFT)),
                        'username'    => $user['username'],
                        'fullname'    => $user['fullname'],
                        'role'        => strtolower($user['role']),
                        'is_shift_lead' => (int)($user['is_shift_lead'] ?? 0),
                        'branch_id'   => $branchId,
                        'branch_name' => $user['branch_name'] ?? 'CN Bình Thạnh (Trụ sở)'
                    ];
                    $_SESSION['current_branch_id'] = $branchId;
                    $_SESSION['working_branch_id'] = $branchId;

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
        unset($_SESSION['user'], $_SESSION['current_branch_id'], $_SESSION['working_branch_id']);
        $cookieParams = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookieParams['path'],
            'secure' => $cookieParams['secure'],
            'httponly' => $cookieParams['httponly'],
            'samesite' => $cookieParams['samesite'] ?? 'Lax'
        ]);
        session_destroy();
        header("Location: " . BASE_URL . "/auth/login");
        exit();
    }
}