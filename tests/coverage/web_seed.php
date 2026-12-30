<?php
// Cơ sở dữ liệu đã được tạo mới và chạy database.php tại CI. Tạo tài khoản giả,
 // mật khẩu sinh ngẫu nhiên cho duy nhất lần chạy, không lưu vào source.
if (PHP_SAPI !== 'cli' || getenv('POS_COVERAGE_DB') !== 'pos_coverage_test' || getenv('DB_NAME') !== 'pos_coverage_test') throw new RuntimeException('Fixture only');
$pwd = getenv('POS_TEST_PASSWORD');
if (!$pwd || strlen($pwd)<20) throw new RuntimeException('Missing ephemeral fixture credential');
$db = new PDO('mysql:host=127.0.0.1;port=3306;dbname=pos_coverage_test;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ((int)$db->query("SELECT COUNT(*) FROM branches WHERE branch_code IN ('T01','T02','T03')")->fetchColumn() !== 3) throw new RuntimeException('Run isolated database fixture first');
$hash = password_hash($pwd,PASSWORD_DEFAULT);
$db->prepare("UPDATE users SET password=?,status=1 WHERE id IN(1,2)")->execute([$hash]);
$db->prepare("INSERT INTO users(id,staff_code,username,password,fullname,role,branch_id) VALUES(90,'T90','ci_admin',?,'CI Admin','admin',1),(91,'T91','ci_manager',?,'CI Manager','manager',2)")->execute([$hash,$hash]);
$db->exec("INSERT INTO tables(id,area_id,table_name) VALUES(90,1,'CI TABLE'),(91,2,'OTHER TABLE'),(92,1,'BOOKING TABLE')");
$db->exec("INSERT IGNORE INTO loyalty_settings(id) VALUES(1)");
$db->exec("INSERT INTO rewards(reward_name,points_required,min_rank,stock) VALUES('CI Reward',20,'Bronze',5)");
$db->exec("UPDATE ingredients SET cost_price=100 WHERE id=1");
$db->exec("UPDATE products SET modifiers_config='[]' WHERE id=1");
$now=new DateTimeImmutable('now',new DateTimeZone('Asia/Ho_Chi_Minh'));
$hour=(int)$now->format('G');
$shiftType=$hour>=6 && $hour<14 ? 'morning' : ($hour>=14 && $hour<22 ? 'afternoon' : 'night');
$db->exec("INSERT INTO ingredient_batches(branch_id,ingredient_id,batch_code,initial_qty,remaining_qty,expiry_date) VALUES(1,1,'CI-COFFEE',500,500,DATE_ADD(CURDATE(),INTERVAL 20 DAY))");
$db->exec("INSERT INTO system_settings(setting_key,setting_value) VALUES('vat_percent','8') ON DUPLICATE KEY UPDATE setting_value='8'");
$db->prepare("INSERT INTO shifts(id,branch_id,user_id,cashier_id,shift_name,shift_type,start_time,initial_cash,status) VALUES(90,1,1,'T01','CI SHIFT',?,?,100000,'open')")->execute([$shiftType,$now->format('Y-m-d H:i:s')]);
echo "PASS prepared isolated browser data\n";
