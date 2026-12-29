<?php
// Kiểm tra truy vấn hồ sơ bằng SQLite in-memory, không ghi vào cơ sở dữ liệu nghiệp vụ.
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "SKIP staff model fixture: PDO SQLite unavailable\n"; exit(0);
}
class Database {
    public static $db;
    public static function getInstance() { return self::$db; }
}
Database::$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db = Database::$db;
$db->exec("CREATE TABLE branches (id INTEGER, branch_name TEXT, branch_code TEXT);
CREATE TABLE users (id INTEGER, staff_code TEXT, username TEXT, fullname TEXT, role TEXT, is_shift_lead INT, branch_id INT, status INT, password TEXT);
CREATE TABLE orders (user_id INT, branch_id INT, final_amount INT, order_status TEXT);
CREATE TABLE shifts (id INT, shift_name TEXT, start_time TEXT, end_time TEXT, total_revenue INT, status TEXT, branch_id INT, user_id INT, cashier_id TEXT);
CREATE TABLE audit_logs (id INT, summary TEXT, created_at TEXT, module TEXT, severity TEXT, target_code TEXT, user_id INT, branch_id INT);
INSERT INTO branches VALUES (1,'A','CN01'),(2,'B','CN02');
INSERT INTO users VALUES (1,'NV1','user1','Nhan vien 1','cashier',0,1,1,'hash'),(2,'NV2','user2','Nhan vien 2','cashier',0,2,1,'hash');
INSERT INTO orders VALUES (1,1,100,'completed'),(1,2,200,'completed'),(1,2,10,'cancelled'),(2,1,300,'completed');
INSERT INTO shifts VALUES (1,'Ca 1','','',100,'closed',1,1,'NV1'),(2,'Ca 2','','',200,'closed',2,1,'NV1'),(3,'Ca cu','','',50,'closed',1,NULL,'NV1'),(4,'Ca nguoi khac','','',1,'closed',1,2,'NV1');
INSERT INTO audit_logs VALUES (1,'Log 1','','staff','normal','',1,1),(2,'Log 2','','staff','normal','',1,2),(3,'Log nguoi khac','','staff','normal','',2,1)");
require __DIR__.'/../web_pos/app/Models/StaffModel.php';
$m = new StaffModel();
function must($cond,$label){ if(!$cond){fwrite(STDERR,"FAIL $label\n");exit(1);} echo "PASS $label\n"; }
$a=$m->getStaffDetail(1,0);
must((int)$a['stats']['completed_orders']===2 && (int)$a['stats']['total_sales']===300,'whole chain statistics');
must(count($a['recent_shifts'])===3 && count($a['recent_logs'])===2,'all branches and legacy shift');
must(!array_key_exists('password',$a),'password excluded');
$b=$m->getStaffDetail(1,1);
must((int)$b['stats']['completed_orders']===1 && (int)$b['stats']['total_sales']===100,'branch statistics');
must(count($b['recent_shifts'])===2 && count($b['recent_logs'])===1,'branch shifts and logs isolated');
must($m->getStaffDetail(2,1)===null,'other branch hidden');
must($m->getStaffDetail(999,0)===null,'missing profile');
