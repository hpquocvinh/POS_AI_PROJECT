<?php
// Chỉ chạy trên MariaDB tạm của CI. Không sử dụng môi trường/config của POS.
if (getenv('POS_COVERAGE_DB') !== 'pos_coverage_test') throw new RuntimeException('Fixture chỉ dùng pos_coverage_test');
date_default_timezone_set('UTC');
class Database { public static $db; public static function getInstance(){return self::$db;} }
Database::$db = new PDO('mysql:host=127.0.0.1;port=3306;dbname=pos_coverage_test;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db=Database::$db;
function check($condition,$name){if(!$condition)throw new RuntimeException('FAIL '.$name);echo "PASS $name\n";}
function scalar($sql){return Database::$db->query($sql)->fetchColumn();}
$base=dirname(__DIR__,2).'/web_pos/app/Models/';
foreach(['OrderManageModel','StaffModel','FloorPlanModel','ShiftModel','ProductModel'] as $model)require_once $base.$model.'.php';
check((int)scalar('SELECT COUNT(*) FROM branches')===0,'isolated empty database');
foreach (explode(";", "INSERT INTO branches (id,branch_code,branch_name) VALUES (1,'T01','Test 1'),(2,'T02','Test 2');
INSERT INTO categories (id,category_name,type) VALUES (1,'Test product','product'),(2,'Test ingredient','ingredient');
INSERT INTO users (id,staff_code,username,password,fullname,role,branch_id) VALUES (1,'T01','test_user','not-a-login-hash','Test cashier','cashier',1),(2,'T02','test_user2','not-a-login-hash','Test cashier 2','cashier',2);
INSERT INTO products (id,category_id,product_code,product_name,price,cost_price,manage_stock,stock_quantity) VALUES (1,1,'T01','Test direct',30000,10000,1,9),(2,1,'T02','Test drink',30000,10000,0,0);
INSERT INTO branch_product_status (branch_id,product_id,stock_quantity) VALUES (1,1,4),(2,1,5);
INSERT INTO ingredients (id,category_id,ingredient_code,ingredient_name,unit) VALUES (1,2,'I01','Test coffee','gam'),(2,2,'I02','Test milk','ml');
INSERT INTO ingredient_batches (id,branch_id,ingredient_id,batch_code,initial_qty,remaining_qty,expiry_date) VALUES
(1,1,1,'EARLY',100,100,DATE_ADD(CURDATE(),INTERVAL 1 DAY)),
(2,1,1,'LATE',100,100,DATE_ADD(CURDATE(),INTERVAL 10 DAY)),
(3,1,1,'EXPIRED',100,100,DATE_SUB(CURDATE(),INTERVAL 1 DAY)),
(4,2,1,'OTHER',100,100,DATE_ADD(CURDATE(),INTERVAL 1 DAY));
INSERT INTO customers(id,customer_name,phone,total_points,maintained_points,lifetime_spend) VALUES(1,'Test member','0100000000',20,20,60000);
INSERT INTO areas(id,branch_id,area_name) VALUES(1,1,'Test area'),(2,2,'Other area');
INSERT INTO audit_logs(branch_id,user_id,actor_name,actor_role,module,action,severity,summary) VALUES(1,1,'Test cashier','cashier','ORDER','test','danger','Cancel test'),(2,2,'Test cashier 2','cashier','ORDER','test','warning','Other test')") as $statement) { if (trim($statement)!=='') $db->exec($statement); }
$ing=new IngredientModel($db);$ing->syncBranchStockFromBatches(1,1);
check((float)scalar('SELECT stock_quantity FROM branch_ingredient_stocks WHERE branch_id=1 AND ingredient_id=1')===200.0,'expired stock excluded');
check($ing->deductStockFEFO(1,1,120,'export','Xuất bán đơn #FIXTURE-RESTORE (Test drink)','Fixture'),'FEFO sale');
check((float)scalar('SELECT remaining_qty FROM ingredient_batches WHERE id=1')===0.0 && (float)scalar('SELECT remaining_qty FROM ingredient_batches WHERE id=2')===80.0,'FEFO early first across two lots');
check(!$ing->deductStockFEFO(1,1,999,'export','Too much','Fixture'),'shortage rejected');
check((float)scalar('SELECT remaining_qty FROM ingredient_batches WHERE id=2')===80.0,'shortage rollback');
$mod=new OrderManageModel();
$insert=$db->prepare("INSERT INTO orders(branch_id,order_code,user_id,customer_id,final_amount,points_earned,order_status,audit_log) VALUES(1,?,1,1,30000,3,?,?)");
$audit=json_encode([['action'=>'Ghi nhận xuất kho','issued_products'=>[1=>1]]]);
$insert->execute(['FIXTURE-RESTORE','completed',$audit]);$id=(int)$db->lastInsertId();
check(!$mod->cancelAndRefundOrder($id,'test','Fixture',1)['success'],'explicit stock disposition required');
check(!$mod->cancelAndRefundOrder($id,'test','Fixture',2,0,0,'','restore')['success'],'cross-branch cancel refused');
$r=$mod->cancelAndRefundOrder($id,'test','Fixture',1,0,0,'','restore');check($r['success'] && $r['stock_action']==='restore','restore order');
check((int)scalar('SELECT stock_quantity FROM branch_product_status WHERE branch_id=1 AND product_id=1')===5,'direct product restored');
check((float)scalar('SELECT remaining_qty FROM ingredient_batches WHERE id=1')===100.0 && (float)scalar('SELECT remaining_qty FROM ingredient_batches WHERE id=2')===100.0,'exact FEFO lots restored');
check((float)scalar('SELECT remaining_qty FROM ingredient_batches WHERE id=4')===100.0,'other branch unchanged');
check(!$mod->cancelAndRefundOrder($id,'again','Fixture',1,0,0,'','restore')['success'],'duplicate refund refused');
check((int)scalar('SELECT total_points FROM customers WHERE id=1')===17,'loyalty reversed once');
check($ing->deductStockFEFO(1,1,20,'export','Xuất bán đơn #FIXTURE-WASTE (Test drink)','Fixture'),'second sale');
$insert->execute(['FIXTURE-WASTE','completed',$audit]);$id=(int)$db->lastInsertId();
$db->prepare("INSERT INTO order_cancel_requests(order_id,branch_id,requested_by,requested_by_name,reason) VALUES(?,1,1,'Fixture','Test')")->execute([$id]);$rid=(int)$db->lastInsertId();
$r=$mod->cancelAndRefundOrder($id,'test','Fixture',1,$rid,1,'','waste');check($r['success']&&$r['stock_action']==='waste','approve waste mode');
check((int)scalar('SELECT stock_quantity FROM branch_product_status WHERE branch_id=1 AND product_id=1')===5 && (float)scalar('SELECT remaining_qty FROM ingredient_batches WHERE id=1')===80.0,'waste does not increase stock');
check(scalar("SELECT status FROM order_cancel_requests WHERE id=$rid")==='approved','approval transaction');
$insert->execute(['FIXTURE-UNPAID','serving',$audit]);$id=(int)$db->lastInsertId();$points=scalar('SELECT total_points FROM customers WHERE id=1');
$r=$mod->cancelAndRefundOrder($id,'test','Fixture',1,0,0,'','restore');check($r['success']&&$r['stock_action']==='none'&&scalar('SELECT total_points FROM customers WHERE id=1')===$points,'unpaid order does not restore stock or points');
check(count($mod->getCancelledOrders(1))===3,'cancel history includes disposition');
$floor=new FloorPlanModel();$floor->saveTable(1,0,1,'Bàn test','dine_in');
try{$floor->saveTable(1,0,1,' bàn test ','dine_in');throw new LogicException('Duplicate accepted');}catch(RuntimeException $e){check($e->getCode()===422,'duplicate table rejected');}
try{$floor->saveTable(1,0,2,'Other','dine_in');throw new LogicException('Cross-branch table accepted');}catch(RuntimeException $e){check($e->getCode()===403,'cross-branch floor rejected');}
$staff=new StaffModel();
check($staff->toggleStaffStatus(1,1,0)['success'] && (int)scalar('SELECT status FROM users WHERE id=1')===0,'lock account');
check($staff->toggleStaffStatus(1,1,1)['success'] && (int)scalar('SELECT status FROM users WHERE id=1')===1,'unlock account');
check(!$staff->toggleStaffStatus(2,1,0)['success'],'out-of-branch lock blocked');
check(count($staff->getAuditLogs(['branch_id'=>1,'module'=>'order','severity'=>'danger','keyword'=>'Cancel'],50))===1,'audit combined filter');
check($staff->saveBranch(['branch_code'=>'T03','branch_name'=>'Test branch'])['success'],'create branch');
check((int)scalar("SELECT COUNT(*) FROM branch_ingredient_stocks WHERE branch_id=(SELECT id FROM branches WHERE branch_code='T03')")===2,'initialize new branch stock');
check(!$staff->saveBranch(['branch_code'=>'T03','branch_name'=>'Duplicate'])['success'],'duplicate branch blocked');
$db->exec("INSERT INTO shifts(id,branch_id,user_id,shift_name,start_time,initial_cash,status) VALUES(1,2,2,'Test shift',NOW(),100,'open')");
$shift=new ShiftModel();
try{$shift->close(1,1,100,0,'',1,true);throw new LogicException('Cross-branch close accepted');}catch(RuntimeException $e){check($e->getCode()===409,'cross-branch shift rejected');}
$shift->close(1,2,100,0,'',2,true);check(scalar('SELECT status FROM shifts WHERE id=1')==='closed','cashier closes own shift');
$product = new ProductModel();
check($product->saveProductRecipes(2,[['ingredient_id'=>1,'quantity_required'=>18],['ingredient_id'=>2,'quantity_required'=>25]])['success'],'create BOM');
check($product->saveProductRecipes(2,[['ingredient_id'=>1,'quantity_required'=>18]])['success'],'remove existing BOM line');
check((int)scalar('SELECT COUNT(*) FROM product_recipes WHERE product_id=2')===1,'deleted BOM line is absent');

// EX: legacy modifier migration and boundary normalization, no production state mutation.
check($product->parseModifiersConfig('')===[], 'empty modifiers');
check($product->parseModifiersConfig('[{"code":"size"}]')[0]['code']==='size', 'JSON legacy-compatible modifiers');
$legacy=$product->parseModifiersConfig('size, sugar, ice, topping, unknown');
check(count($legacy)===4 && array_column($legacy,'code')===['size','sugar','ice','topping'], 'legacy size sugar ice topping conversion');
check($legacy[0]['options'][1]['extra_price']===6000 && count($legacy[1]['options'])===5 && count($legacy[2]['options'])===4 && $legacy[3]['type']==='multi','legacy modifier defaults');
foreach (['', 'invalid', '[]', '[{"name":""}]', '[{"name":"empty","options":[]}]'] as $raw) check($product->sanitizeModifiersJson($raw)==='', 'invalid or empty modifier groups rejected');
$normalized=json_decode($product->sanitizeModifiersJson([
    ['name'=>' ', 'options'=>[['label'=>'ignored']]],
    ['name'=>' Size ', 'type'=>'BAD','min_select'=>9,'max_select'=>12,'options'=>[
        ['label'=>'  M ','extra_price'=>-10,'max_qty'=>99,'ingredients'=>[['ingredient_id'=>0,'quantity'=>10],['ingredient_id'=>1,'quantity'=>-2],['ingredient_id'=>1,'quantity'=>2.5]]],
        ['label'=>' ']]],
    ['name'=>'Topping','code'=>'extra','type'=>'stepper','min_select'=>-3,'max_select'=>2,'options'=>[['label'=>'Pearl','extra_price'=>5000,'max_qty'=>0]]],
    ['name'=>'Extras','type'=>'multi','min_select'=>2,'max_select'=>1,'options'=>[['label'=>'A'],['label'=>'B']]]
]),true);
check(count($normalized)===3 && $normalized[0]['code']==='group_2' && $normalized[0]['name']==='Size', 'blank groups discarded and labels normalized');
check($normalized[0]['type']==='single' && $normalized[0]['min_select']===1 && $normalized[0]['max_select']===1, 'single-select bounds and invalid type');
check(count($normalized[0]['options'])===1 && $normalized[0]['options'][0]['extra_price']===0 && $normalized[0]['options'][0]['max_qty']===1, 'invalid options and negative price normalized');
check(count($normalized[0]['options'][0]['ingredients'])===1 && $normalized[0]['options'][0]['ingredients'][0]['quantity']===2.5, 'invalid BOM modifier components discarded');
check($normalized[1]['min_select']===0 && $normalized[1]['options'][0]['max_qty']===1 && $normalized[2]['max_select']===2, 'stepper and multi-select boundary normalization');

// Edge cases for combo transactions, using the two isolated fixture products.
$items=[['product_id'=>2,'quantity'=>2],['product_id'=>1,'quantity'=>1]];
$valid=$product->validateComboItems($items);
check(array_column($valid,'product_id')===[1,2] && array_column($valid,'quantity')===[1,2],'combo components sorted and quantities preserved');
foreach ([[], [ ['product_id'=>1,'quantity'=>1] ], [ ['product_id'=>1,'quantity'=>1],['product_id'=>1,'quantity'=>2] ], [ ['product_id'=>1,'quantity'=>0],['product_id'=>2,'quantity'=>1] ], [ ['product_id'=>1,'quantity'=>1],['product_id'=>999999,'quantity'=>1] ]] as $invalid) {
    $rejected=false;try{$product->validateComboItems($invalid);}catch(RuntimeException $e){$rejected=true;}check($rejected,'invalid combo rejected');
}
$comboData=[':category_id'=>1,':product_code'=>'CI-DB-COMBO',':product_name'=>'CI DB combo',':price'=>100000,':cost_price'=>0,':stock_quantity'=>0,':min_stock'=>0,':expiry_date'=>null,':manage_stock'=>0,':is_combo'=>1,':modifiers_config'=>'',':image'=>'default.jpg',':status'=>1];
$expectedCost=(float)scalar('SELECT cost_price FROM products WHERE id=1')+2*(float)scalar('SELECT cost_price FROM products WHERE id=2');
check($product->findEquivalentCombo($valid)===null,'combo not yet present');
$cheap=$comboData;$cheap[':price']=1;$rejected=false;
try{$product->insertComboProduct($cheap,$valid,1);}catch(RuntimeException $e){$rejected=true;}
check($rejected && !$product->checkCodeExists('CI-DB-COMBO'),'combo below computed cost rolls back');
$combo=$product->insertComboProduct($comboData,$valid,1);
check($combo>0 && $product->findEquivalentCombo(array_reverse($valid))===$combo,'equivalent combo independent of input order');
check(count($product->getComboItems($combo))===2 && (float)scalar("SELECT cost_price FROM products WHERE id=$combo")===round($expectedCost),'combo cost computed from actual components');
$duplicate=$comboData;$duplicate[':product_code']='CI-DB-DUP';$duplicate[':product_name']='CI DB duplicate';
$rejected=false;try{$product->insertComboProduct($duplicate,$valid,1);}catch(RuntimeException $e){$rejected=true;}
check($rejected && !$product->checkCodeExists('CI-DB-DUP'),'duplicate composition rolls back');
check($product->saveComboItems($combo,[['product_id'=>1,'quantity'=>2],['product_id'=>2,'quantity'=>1]]),'combo component replacement');
check((float)scalar("SELECT cost_price FROM products WHERE id=$combo")===round(2*(float)scalar('SELECT cost_price FROM products WHERE id=1')+(float)scalar('SELECT cost_price FROM products WHERE id=2')),'combo cost recomputed');
check($product->deleteProduct($combo) && !$product->checkCodeExists('CI-DB-COMBO'),'unused combo removed');
