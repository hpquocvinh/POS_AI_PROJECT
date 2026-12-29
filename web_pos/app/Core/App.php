<?php
require_once __DIR__ . '/AccessPolicy.php';

class App {
    public function __construct() {
        $raw = $_GET['url'] ?? '';
        if (!is_string($raw)) $this->deny(404, 'Không tìm thấy trang yêu cầu.');
        $uri=(string)($_SERVER['REQUEST_URI']??'');
        $parts=explode('?', $uri, 2);
        $cleanPath=preg_replace('#/{2,}#','/',$parts[0]);
        if (($parts[0]!==$cleanPath) && str_starts_with($cleanPath,'/') && in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) {
            header('Location: '.$cleanPath.(isset($parts[1])?'?'.$parts[1]:''), true, 302); exit;
        }
        $raw=preg_replace('#/{2,}#','/',trim($raw,'/'));
        if ($raw==='auth/staff' && ($_SERVER['REQUEST_METHOD']??'GET')==='GET') { header('Location: '.BASE_URL.'/staff'); exit; }
        $segments = explode('/', $raw);
        $controller = strtolower(str_replace(['-','_'],'',$segments[0] ?: preg_replace('/Controller$/','',DEFAULT_CONTROLLER)));
        define('ACTIVE_CONTROLLER', $controller);
        $action = strtolower($segments[1] ?? ($controller === 'auth' ? 'login' : 'index'));
        $route = AccessPolicy::routes()[$controller][$action] ?? null;
        // Không cho URL gọi model(), view(), __construct() hoặc action không khai báo.
        if (!$route || count($segments)>($controller==='staff' && $action==='detail' ? 3 : 2) ||
            (isset($segments[2]) && !ctype_digit($segments[2]))) $this->deny(404,'Không tìm thấy trang yêu cầu.');

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method,$route['methods'],true)) {
            header('Allow: '.implode(', ',$route['methods']));
            $this->deny(405,'Phương thức truy cập không phù hợp.');
        }
        $public = in_array('guest',$route['roles'],true);
        if (!$public) {
            if (empty($_SESSION['user']['id'])) $this->deny(401,'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.');
            // Kiểm tra tài khoản còn hoạt động và quyền hiện tại ở DB, không tin phiên cũ sau khi bị khóa/đổi quyền.
            try {
                $st=Database::getInstance()->prepare('SELECT u.id,u.username,u.fullname,u.staff_code,u.password,u.role,u.is_shift_lead,u.branch_id,u.status,b.status AS branch_status,b.branch_name FROM users u LEFT JOIN branches b ON b.id=u.branch_id WHERE u.id=?');
                $st->execute([(int)$_SESSION['user']['id']]);
                $user=$st->fetch(PDO::FETCH_ASSOC);
            } catch(Throwable $e) {
                error_log('[Phiên đăng nhập] '.$e->getMessage());
                $this->deny(503,'Chưa thể xác thực phiên làm việc. Vui lòng thử lại.');
            }
            if (!$user || (int)$user['status']!==1 || ($user['role']!=='admin' && ((int)$user['branch_id']<=0 || (int)$user['branch_status']!==1))) {
                unset($_SESSION['user'],$_SESSION['current_branch_id'],$_SESSION['working_branch_id'],$_SESSION['csrf_token']);
                $this->deny(401,'Tài khoản hoặc chi nhánh đã ngừng hoạt động.');
            }
            $authVersion=hash('sha256',$user['password']);
            if (isset($_SESSION['auth_version']) && !hash_equals($_SESSION['auth_version'],$authVersion)) {
                unset($_SESSION['user'],$_SESSION['auth_version'],$_SESSION['current_branch_id'],$_SESSION['working_branch_id'],$_SESSION['csrf_token']);
                $this->deny(401,'Mật khẩu đã thay đổi. Vui lòng đăng nhập lại.');
            }
            $_SESSION['auth_version']=$authVersion;
            unset($user['password']);
            $oldBranch=(int)($_SESSION['user']['branch_id']??0);
            $id=(int)$user['branch_id'];
            foreach (['id','username','fullname','staff_code','role','is_shift_lead','branch_id'] as $key) $_SESSION['user'][$key]=$user[$key];
            if ($user['role']!=='admin' || $oldBranch!==$id || !isset($_SESSION['current_branch_id'])) $_SESSION['current_branch_id']=$id;
            if ($user['role']!=='admin' || $oldBranch!==$id) $_SESSION['working_branch_id']=$id;
            if ($user['role']!=='admin') $_SESSION['user']['branch_name']=$user['branch_name'];
            if (in_array($controller,['pos','order'],true)) {
                $working=BranchContext::working($_SESSION);
                $check=Database::getInstance()->prepare('SELECT id,branch_name FROM branches WHERE id=? AND status=1');
                $check->execute([$working]); $branch=$check->fetch(PDO::FETCH_ASSOC);
                if (!$branch && $user['role']==='admin') {
                    $branch=Database::getInstance()->query('SELECT id,branch_name FROM branches WHERE status=1 ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
                }
                if (!$branch) $this->deny(409,'Chưa có chi nhánh hoạt động. Vui lòng liên hệ quản trị viên.');
                $_SESSION['working_branch_id']=(int)$branch['id'];
                $requestBranch=$_SERVER['HTTP_X_POS_BRANCH']??null;
                if ($requestBranch!==null && (!ctype_digit((string)$requestBranch) || (int)$requestBranch!==(int)$branch['id'])) $this->deny(409,'Chi nhánh làm việc đã thay đổi. Vui lòng tải lại POS.');
            }
            if ($raw === '' && in_array(AccessPolicy::role($user),['lead','cashier'],true)) { header('Location: '.BASE_URL.'/pos'); exit; }
            if (!in_array(AccessPolicy::role($user),$route['roles'],true)) $this->deny(403,'Tài khoản không có quyền thực hiện chức năng này.');
            // Mọi thay đổi dữ liệu cần token phiên. Form và fetch nội bộ tự đính kèm token.
            if ($method==='POST') {
                $token=$_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_csrf'] ?? '';
                if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'],$token)) $this->deny(403,'Phiên thao tác chưa hợp lệ. Vui lòng tải lại trang và thử lại.');
            }
        }
        if ($public && $method==='POST' && (empty($_SESSION['csrf_token']) || !is_string($_POST['_csrf']??null) || !hash_equals($_SESSION['csrf_token'],$_POST['_csrf']))) $this->deny(403,'Vui lòng tải lại trang đăng nhập.');
        if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token']=bin2hex(random_bytes(32));
        require_once __DIR__.'/../Controllers/'.$route['controller'].'.php';
        $className=$route["controller"]; $instance=new $className();
        $args=isset($segments[2])?[(int)$segments[2]]:[];
        call_user_func_array([$instance,$route['action']],$args);
    }

    private function deny(int $code,string $message): void {
        $ajax = stripos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false
             || stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==false
             || !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_SERVER['HTTP_X_CSRF_TOKEN']);
        if ($code===401 && !$ajax) { header('Location: '.BASE_URL.'/auth/login'); exit; }
        http_response_code($code);
        if ($ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success'=>false,'message'=>$message],JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            require __DIR__.'/../Views/errors/access.php';
        }
        exit;
    }
}
