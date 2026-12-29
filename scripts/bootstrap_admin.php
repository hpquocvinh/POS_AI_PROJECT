<?php
// Chỉ chạy trên CLI sau khi tạo một DB rỗng bằng schema.sql.
// Không nhận mật khẩu qua đối số lệnh; biến môi trường phải được đặt trước khi chạy.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../web_pos/config/config.php';
require __DIR__.'/../web_pos/app/Core/Database.php';
$password = getenv('POS_BOOTSTRAP_PASSWORD');
if (!$password || strlen($password)<12) { fwrite(STDERR,"Cần POS_BOOTSTRAP_PASSWORD tối thiểu 12 ký tự.\n"); exit(1); }
$db = Database::getInstance();
try {
    $db->beginTransaction();
    if ((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()!==0 || (int)$db->query('SELECT COUNT(*) FROM branches')->fetchColumn()!==0) {
        throw new RuntimeException('Chỉ khởi tạo trên database chưa có người dùng và chi nhánh.');
    }
    $db->prepare('INSERT INTO branches (branch_code,branch_name,status) VALUES (?,?,1)')->execute(['CN01','Chi nhánh chính']);
    $branch=(int)$db->lastInsertId();
    $db->prepare('INSERT INTO users (staff_code,username,password,fullname,role,branch_id,status) VALUES (?,?,?,?,?,?,1)')
       ->execute(['AD01','admin',password_hash($password,PASSWORD_DEFAULT),'Quản trị viên','admin',$branch]);
    $db->commit(); echo "Đã khởi tạo chi nhánh và quản trị viên.\n";
} catch (Throwable $e) { if($db->inTransaction()) $db->rollBack(); fwrite(STDERR,"Không thể khởi tạo: ".$e->getMessage()."\n"); exit(1); }
