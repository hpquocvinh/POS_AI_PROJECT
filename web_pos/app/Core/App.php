<?php
// app/Core/App.php
// Bộ định tuyến URL trung tâm + Middleware Kiểm soát Truy cập (RBAC 3 cấp)

class App {
    protected $controller = DEFAULT_CONTROLLER;
    protected $action     = DEFAULT_ACTION;
    protected $params     = [];

    // Danh sách Controller được phép truy cập công khai không cần đăng nhập
    private $publicControllers = ['AuthController'];

    // Bản đồ phân quyền theo Controller: những vai trò được phép truy cập
    private $rolePermissions = [
        'DashboardController'   => ['admin', 'manager'],
        'PosController'         => ['admin', 'manager', 'cashier'],
        'ProductController'     => ['admin', 'manager'],
        'CategoryController'    => ['admin', 'manager'],
        'OrderManageController' => ['admin', 'manager', 'cashier'],
        'OrderController'       => ['admin', 'manager', 'cashier'],
        'CustomerController'    => ['admin', 'manager', 'cashier'],
        'StaffController'       => ['admin', 'manager'],
        'AiController'          => ['admin', 'manager'],
        'BranchController'      => ['admin', 'manager', 'cashier']
    ];

    public function __construct() {
        $url = $this->parseUrl();

        if (!empty($url[0])) {
            $rawSegment    = str_replace(['-', '_'], ' ', $url[0]);
            $pascalSegment = str_replace(' ', '', ucwords($rawSegment));
            $directSegment = ucfirst($url[0]);

            $controllerDir = "../app/Controllers/";
            $matchedFile   = null;

            if (file_exists($controllerDir . $directSegment . "Controller.php")) {
                $matchedFile = $directSegment . "Controller";
            } elseif (file_exists($controllerDir . $pascalSegment . "Controller.php")) {
                $matchedFile = $pascalSegment . "Controller";
            } else {
                $targetLower = strtolower($pascalSegment . "Controller.php");
                foreach (scandir($controllerDir) as $file) {
                    if (strtolower($file) === $targetLower) {
                        $matchedFile = pathinfo($file, PATHINFO_FILENAME);
                        break;
                    }
                }
            }

            if ($matchedFile !== null) {
                $this->controller = $matchedFile;
                unset($url[0]);
            }
        }

        // Xác định Action dự kiến
        $targetAction = $this->action;
        if (isset($url[1])) {
            $targetAction = $url[1];
        }

        // KIỂM TRA ĐĂNG NHẬP & PHÂN QUYỀN RBAC TRƯỚC KHI KHỞI TẠO CONTROLLER
        $this->enforceAccessControl($this->controller, $targetAction);

        require_once "../app/Controllers/" . $this->controller . ".php";
        $this->controller = new $this->controller;

        if (isset($url[1]) && method_exists($this->controller, $url[1])) {
            $this->action = $url[1];
            unset($url[1]);
        }

        $this->params = $url ? array_values($url) : [];
        call_user_func_array([$this->controller, $this->action], $this->params);
    }

    /**
     * Middleware kiểm tra phiên đăng nhập và quyền hạn theo 3 cấp: admin, manager, cashier
     */
    private function enforceAccessControl($controllerName, $actionName) {
        if (in_array($controllerName, $this->publicControllers, true)) {
            return;
        }

        $isAjax = (
            (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
        );

        // 1. Chưa đăng nhập
        if (!isset($_SESSION['user']) || empty($_SESSION['user']['id'])) {
            if ($isAjax) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại!'], JSON_UNESCAPED_UNICODE);
                exit();
            }
            header("Location: " . BASE_URL . "/auth/login");
            exit();
        }

        // Đảm bảo session luôn có current_branch_id hợp lệ
        $userRole = strtolower($_SESSION['user']['role'] ?? 'cashier');
        $userBranchId = (int)($_SESSION['user']['branch_id'] ?? 1);
        if ($userRole !== 'admin') {
            // Manager và Cashier luôn bị khóa vào đúng chi nhánh được phân công
            $_SESSION['current_branch_id'] = $userBranchId;
        } elseif (!isset($_SESSION['current_branch_id'])) {
            $_SESSION['current_branch_id'] = $userBranchId;
        }

        // 2. Kiểm tra quyền truy cập Controller
        if (isset($this->rolePermissions[$controllerName])) {
            $allowedRoles = $this->rolePermissions[$controllerName];
            if (!in_array($userRole, $allowedRoles, true)) {
                if ($isAjax) {
                    http_response_code(403);
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['success' => false, 'message' => 'Bạn không có quyền thực hiện chức năng này!'], JSON_UNESCAPED_UNICODE);
                    exit();
                }
                $_SESSION['flash_error'] = 'Tài khoản Thu ngân không có quyền truy cập khu vực quản trị này!';
                header("Location: " . BASE_URL . "/pos");
                exit();
            }
        }
    }

    private function parseUrl() {
        if (isset($_GET['url'])) {
            return explode('/', filter_var(rtrim($_GET['url'], '/'), FILTER_SANITIZE_URL));
        }
        return [];
    }
}