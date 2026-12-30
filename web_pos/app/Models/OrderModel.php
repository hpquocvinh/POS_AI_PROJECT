<?php

require_once __DIR__ . '/IngredientModel.php';
// app/Models/OrderModel.php

class OrderModel {
    private $db;
    private $issuedProducts = [];

    public function __construct() {
        $this->db = Database::getInstance();
    }

    // 1. Lấy sơ đồ Bàn tại chỗ (Dine-in)
    public function getAreasWithTables($branchId = 0) {
        // POS chỉ vận hành trong một chi nhánh cụ thể; không trả sơ đồ bàn toàn chuỗi.
        if ((int)$branchId <= 0) return [];
        $stmtAreas = $this->db->prepare("SELECT id, area_name AS name FROM areas WHERE status = 1 AND branch_id = ? ORDER BY id ASC");
        $stmtAreas->execute([(int)$branchId]);
        $areas = $stmtAreas->fetchAll(PDO::FETCH_ASSOC);

        if (empty($areas)) {
            return [];
        }

        foreach ($areas as &$area) {
            $stmtTables = $this->db->prepare("SELECT id, table_name AS name, status FROM tables WHERE area_id = ? AND table_type = 'dine_in' AND is_active = 1 ORDER BY id ASC");
            $stmtTables->execute([$area['id']]);
            $rawTables = $stmtTables->fetchAll(PDO::FETCH_ASSOC);

            $area['tables'] = array_map(function($t) {
                $statusStr = 'available';
                if ((int)$t['status'] === 1) $statusStr = 'occupied';
                else if ((int)$t['status'] === 2) $statusStr = 'reserved';
                else if ((int)$t['status'] === 3) $statusStr = 'paid';

                return [
                    'id'     => $t['id'],
                    'name'   => $t['name'],
                    'status' => $statusStr
                ];
            }, $rawTables);
        }

        return $areas;
    }

    // 2. Lấy Danh mục sản phẩm
    public function getCategories() {
        $stmt = $this->db->query("SELECT * FROM categories WHERE type = 'product' AND status = 1 ORDER BY id ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 3. Lấy Danh sách Sản phẩm (Kèm min_stock & expiry_date để cảnh báo Real-time trên POS)
    public function getProducts($branchId = 0) {
        if ((int)$branchId <= 0) return [];
        $sql = "SELECT p.id, p.category_id, p.product_name AS name, p.price,
                       CASE WHEN p.manage_stock = 1 THEN COALESCE(bps.stock_quantity, 0) ELSE p.stock_quantity END AS stock_quantity,
                       p.min_stock, p.expiry_date, p.manage_stock, p.image AS image_url, p.modifiers_config
                FROM products p
                INNER JOIN categories c ON p.category_id = c.id
                LEFT JOIN branch_product_status bps ON bps.product_id = p.id AND bps.branch_id = :branch_id
                WHERE p.status = 1 AND c.type = 'product' AND c.status = 1
                  AND COALESCE(bps.is_available, 1) = 1
                ORDER BY p.id DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':branch_id' => (int)$branchId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 4. TÌM KIẾM HOẶC TẠO KHÁCH HÀNG THEO SĐT
    public function getOrCreateCustomerByPhone($phone, $name = 'Khách Lẻ') {
        $stmt = $this->db->prepare("SELECT * FROM customers WHERE phone = ?");
        $stmt->execute([$phone]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            $stmtInsert = $this->db->prepare("INSERT INTO customers (customer_name, phone, total_points, member_rank, rank_updated_at, maintained_points) VALUES (?, ?, 0, 'Bronze', NOW(), 0)");
            $stmtInsert->execute([$name, $phone]);
            $customerId = $this->db->lastInsertId();

            return [
                'id' => $customerId,
                'customer_name' => $name,
                'phone' => $phone,
                'total_points' => 0,
                'member_rank' => 'Bronze'
            ];
        }

        return $customer;
    }

    // 5. TẠO ĐƠN HÀNG TOÀN NĂNG (TẠI CHỖ, MANG VỀ, GRAB/SHOPEE, TÍCH ĐIỂM, TRỪ TỒN KHO & AUDIT LOG)
    public function createOrder($data) {
        try {
            $this->db->beginTransaction();

            $orderType      = $data['order_type'] ?? 'dine_in';
            $tableId        = !empty($data['table_id']) ? (int)$data['table_id'] : null;
            $orderCode      = $data['order_code'] ?? ('HD' . time());
            $appOrderCode   = $data['app_order_code'] ?? null;
            $driverName     = $data['driver_name'] ?? null;
            $driverPhone    = $data['driver_phone'] ?? null;
            $userId         = $data['user_id'] ?? 1;
            $customerId     = !empty($data['customer_id']) ? (int)$data['customer_id'] : null;
            
            $totalAmount    = (float)($data['total_amount'] ?? 0);
            $customerPay    = (float)($data['customer_pay'] ?? 0);
            $changeAmount   = (float)($data['change_amount'] ?? 0);
            $discount       = (float)($data['discount'] ?? 0);
            $vatPercent     = (float)($data['vat_percent'] ?? 0);
            $finalAmount    = (float)($data['final_amount'] ?? $totalAmount);
            $commissionRate = (float)($data['commission_rate'] ?? 0);
            
            $netAmount = $finalAmount - ($finalAmount * ($commissionRate / 100));

            $pointsEarned   = (int)($data['points_earned'] ?? 0);
            $pointsRedeemed = (int)($data['points_redeemed'] ?? 0);

            $paymentMethod = $data['payment_method'] ?? 'cash';
            $orderStatus   = $data['order_status'] ?? 'completed';
            $shiftId       = $data['shift_id'] ?? null;
            $branchId      = (int)($data['branch_id'] ?? 0);
            if ($branchId <= 0) {
                throw new RuntimeException('Không xác định được chi nhánh phát sinh đơn hàng.');
            }

            // Kiểm tra tổng tiền và điểm trong cùng giao dịch, không chấp nhận số âm hay món ngoài chi nhánh.
            $this->validateCheckout($data,$branchId,$customerId,$orderType,$totalAmount,$finalAmount,$discount,$vatPercent,$commissionRate,$pointsRedeemed,$paymentMethod);

            // Kiểm tra bàn và ca làm phải thuộc đúng chi nhánh trước khi ghi nhận giao dịch.
            if ($tableId) {
                $stmtTable = $this->db->prepare("SELECT t.id FROM tables t INNER JOIN areas a ON a.id = t.area_id WHERE t.id = ? AND a.branch_id = ? FOR UPDATE");
                $stmtTable->execute([$tableId, $branchId]);
                if (!$stmtTable->fetchColumn()) {
                    throw new RuntimeException('Bàn không thuộc chi nhánh đang thao tác.');
                }
            }
            if (!empty($shiftId)) {
                $stmtShiftCheck = $this->db->prepare("SELECT id FROM shifts WHERE id = ? AND branch_id = ? AND status = 'open' FOR UPDATE");
                $stmtShiftCheck->execute([(int)$shiftId, $branchId]);
                if (!$stmtShiftCheck->fetchColumn()) {
                    throw new RuntimeException('Ca làm không hợp lệ hoặc không thuộc chi nhánh đang thao tác.');
                }
            }

            // Dọn bản ghi đơn tạm (serving) và giỏ hàng tạm của bàn trước khi chốt hóa đơn thanh toán
            if ($orderType === 'dine_in' && $tableId) {
                $stmtOldServing = $this->db->prepare("SELECT id FROM orders WHERE table_id = ? AND branch_id = ? AND order_status = 'serving'");
                $stmtOldServing->execute([$tableId, $branchId]);
                $oldIds = $stmtOldServing->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($oldIds)) {
                    $inQuery = implode(',', array_map('intval', $oldIds));
                    $this->db->exec("DELETE FROM order_details WHERE order_id IN ({$inQuery})");
                    $this->db->exec("DELETE FROM orders WHERE id IN ({$inQuery})");
                }
                $this->db->prepare("UPDATE tables SET active_cart_json = NULL WHERE id = ?")->execute([$tableId]);
            }

            // Tạo dấu vết thao tác đơn (Audit Log) ngay tại thời điểm chốt hóa đơn trên POS
            $staffName = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['full_name'] ?? ($_SESSION['user']['username'] ?? 'Thu ngân POS'));
            $nowTime   = date('H:i');
            $pmText    = in_array(strtolower($paymentMethod), ['banking', 'bank', 'qr']) ? 'Chuyển khoản / QR Code'
                       : (in_array(strtolower($paymentMethod), ['card', 'app', 'wallet']) ? 'Thẻ / Ví điện tử' : 'Tiền mặt');

            $auditLogJson = json_encode([
                ['time' => $nowTime, 'actor' => $staffName, 'action' => 'Khởi tạo giao dịch tại quầy POS'],
                ['time' => $nowTime, 'actor' => $staffName, 'action' => 'Gửi phiếu chế biến xuống quầy pha chế / bếp'],
                ['time' => $nowTime, 'actor' => $staffName, 'action' => "Hoàn tất thanh toán ({$pmText})"]
            ], JSON_UNESCAPED_UNICODE);

            // 5.1 Thêm đơn hàng vào bảng orders
            $sqlOrder = "INSERT INTO orders (
                branch_id, shift_id, table_id, order_type, app_order_code, driver_name, driver_phone, 
                order_code, user_id, customer_id, total_amount, customer_pay, change_amount, 
                discount, vat_percent, commission_rate, final_amount, net_amount, points_earned, points_redeemed, 
                payment_method, order_status, audit_log
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmtOrder = $this->db->prepare($sqlOrder);
            $stmtOrder->execute([
                $branchId, $shiftId, $tableId, $orderType, $appOrderCode, $driverName, $driverPhone,
                $orderCode, $userId, $customerId, $totalAmount, $customerPay, $changeAmount,
                $discount, $vatPercent, $commissionRate, $finalAmount, $netAmount, $pointsEarned, $pointsRedeemed,
                $paymentMethod, $orderStatus, $auditLogJson
            ]);

            $orderId = $this->db->lastInsertId();

            $this->issuedProducts = [];
            // 5.2 Lưu chi tiết đơn hàng & Tự động trừ Tồn kho (xử lý an toàn khóa ngoại cho Quà Đổi Điểm)
            if (!empty($data['items'])) {
                $sqlItem = "INSERT INTO order_details (order_id, product_id, quantity, options_json, item_note, unit_price, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmtItem = $this->db->prepare($sqlItem);

                // Lấy sẵn 1 product_id hợp lệ mặc định trong bảng products để tránh lỗi FOREIGN KEY với quà tặng ảo
                $fallbackStmt = $this->db->query("SELECT id FROM products ORDER BY id ASC LIMIT 1");
                $fallbackProductId = $fallbackStmt ? (int)$fallbackStmt->fetchColumn() : 1;

                $stmtFindById      = $this->db->prepare("SELECT id, product_name, manage_stock, stock_quantity FROM products WHERE id = ? FOR UPDATE");
                $stmtFindByName    = $this->db->prepare("SELECT id FROM products WHERE product_name LIKE ? LIMIT 1");

                foreach ($data['items'] as $item) {
                    $rawId       = $item['id'] ?? 0;
                    $itemName    = trim($item['name'] ?? 'Sản phẩm');
                    $quantity    = (int)($item['qty'] ?? 1);
                    $unitPrice   = (float)($item['price'] ?? 0);
                    $subtotal    = $unitPrice * $quantity;
                    $itemNote    = trim($item['note'] ?? '');
                    $isGift      = !empty($item['is_gift']) || strpos((string)$rawId, 'GIFT') === 0 || strpos($itemName, '[QUÀ TẶNG]') === 0;

                    $optionsArr  = [
                        'size'     => $item['size'] ?? '',
                        'sugar'    => $item['sugar'] ?? '',
                        'ice'      => $item['ice'] ?? '',
                        'toppings' => $item['toppings'] ?? [],
                        'selected_modifiers' => $item['selected_modifiers'] ?? []
                    ];
                    $optionsJson = json_encode($optionsArr, JSON_UNESCAPED_UNICODE);

                    $validProductId = 0;
                    $prodInfo = null;

                    if (!$isGift && is_numeric($rawId) && (int)$rawId > 0) {
                        $stmtFindById->execute([(int)$rawId]);
                        $prodInfo = $stmtFindById->fetch(PDO::FETCH_ASSOC);
                        if ($prodInfo) {
                            $validProductId = (int)$prodInfo['id'];
                        }
                    }

                    // Nếu là quà tặng hoặc ID không khớp bảng products -> map sang ID hợp lệ để không dính lỗi khóa ngoại
                    if ($validProductId <= 0 && !$isGift) throw new RuntimeException('Món không hợp lệ hoặc không còn kinh doanh.');
                    if ($validProductId <= 0) {
                        $cleanGiftName = trim(preg_replace('/^\[QUÀ TẶNG\]\s*/iu', '', $itemName));
                        $stmtFindByName->execute(['%' . $cleanGiftName . '%']);
                        $matchedId = (int)$stmtFindByName->fetchColumn();
                        $validProductId = ($matchedId > 0) ? $matchedId : $fallbackProductId;

                        $giftTag = '[QUÀ TẶNG: ' . $cleanGiftName . ']';
                        if (strpos($itemNote, $giftTag) === false) {
                            $itemNote = trim($giftTag . ($itemNote ? ' - ' . $itemNote : ''));
                        }
                    }

                    if (!$isGift && $prodInfo) {
                        // Mọi hình thức xuất kho đi qua cùng một nghiệp vụ: tồn theo chi nhánh,
                        // combo, BOM và FEFO. Nếu thiếu tồn, helper ném lỗi để rollback đơn.
                        $inventoryItem = $item;
                        $inventoryItem['id'] = $validProductId;
                        $inventoryItem['qty'] = $quantity;
                        $inventoryItem['is_gift'] = false;
                        $this->deductInventoryForOrderItem($inventoryItem, $branchId, $orderCode, $staffName);
                    }

                    $stmtItem->execute([$orderId, $validProductId, $quantity, $optionsJson, $itemNote, $unitPrice, $subtotal]);
                }
            }

            // Lưu ảnh chụp tồn trực tiếp thực sự đã trừ; không phụ thuộc công thức combo về sau.
            $checkoutAudit = json_decode($auditLogJson, true);
            $checkoutAudit[] = ['time'=>$nowTime, 'actor'=>$staffName, 'action'=>'Ghi nhận xuất kho', 'issued_products'=>$this->issuedProducts];
            $this->db->prepare("UPDATE orders SET audit_log=? WHERE id=?")->execute([json_encode($checkoutAudit, JSON_UNESCAPED_UNICODE), $orderId]);

            // 5.3 Cập nhật điểm tiêu dùng & tổng chi tiêu tích lũy cho Khách hàng
            if ($customerId) {
                $netPointChange = $pointsEarned - $pointsRedeemed;
                $stmtPoints = $this->db->prepare("UPDATE customers SET 
                    total_points = GREATEST(0, total_points + ?), 
                    maintained_points = GREATEST(0, maintained_points + ?),
                    lifetime_spend = lifetime_spend + ? 
                    WHERE id = ?");
                $stmtPoints->execute([$netPointChange, max(0, $pointsEarned), $finalAmount, $customerId]);

                // Cập nhật hạng thành viên dựa trên tổng chi tiêu tích lũy (không tụt hạng khi khách tiêu điểm)
                $this->updateCustomerRank($customerId);

                // Ghi log biến động điểm vào bảng point_transactions
                $stmtBal = $this->db->prepare("SELECT total_points FROM customers WHERE id = ?");
                $stmtBal->execute([$customerId]);
                $balAfter = (int)$stmtBal->fetchColumn();

                if ($pointsEarned > 0) {
                    $stmtLogEarn = $this->db->prepare("INSERT INTO point_transactions (customer_id, order_id, type, points_change, balance_after, description, created_by) VALUES (?, ?, 'earn', ?, ?, ?, 'POS')");
                    $stmtLogEarn->execute([$customerId, $orderId, $pointsEarned, $balAfter, "Tích điểm đơn hàng {$orderCode}"]);
                }
                if ($pointsRedeemed > 0) {
                    $stmtLogRedeem = $this->db->prepare("INSERT INTO point_transactions (customer_id, order_id, type, points_change, balance_after, description, created_by) VALUES (?, ?, 'redeem_bill', ?, ?, ?, 'POS')");
                    $stmtLogRedeem->execute([$customerId, $orderId, -$pointsRedeemed, $balAfter, "Sử dụng điểm/đổi quà tại đơn {$orderCode}"]);
                }
            }

            $this->db->commit();
            return ['success' => true, 'message' => 'Lưu đơn hàng thành công!', 'order_id' => $orderId, 'order_code' => $orderCode];

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($e instanceof RuntimeException && !($e instanceof PDOException)) return ['success'=>false,'message'=>$e->getMessage()];
            error_log('[Lưu đơn] '.$e->getMessage());
            return ['success'=>false,'message'=>'Không thể lưu đơn hàng. Vui lòng kiểm tra lại danh sách đơn và thử lại.'];
        }
    }

    /** Đối soát dữ liệu đầu vào với thực đơn, cài đặt VAT và số dư hội viên.
     *  Giá tùy chọn JSON được tính lại; cấu hình đời cũ kiểm tra ít nhất giá cơ bản.
     *  Không dùng thông tin điều chỉnh tồn hoặc điểm từ client làm nguồn có thẩm quyền.
     */
    private function validateCheckout(array $data,int $branchId,?int $customerId,string $orderType,float $total,float $final,float $discount,float $vat,float $commission,int $redeemed,string $payment): void {
        $online=in_array($orderType,['grab','shopee'],true);
        $values=[$total,$final,$discount,$vat,$commission,(float)($data['customer_pay']??0),(float)($data['change_amount']??0)];
        foreach ($values as $v) if (!is_finite($v) || $v<0) throw new RuntimeException('Số tiền thanh toán không hợp lệ.');
        if ($redeemed<0 || !in_array($orderType,['dine_in','takeaway','grab','shopee'],true)) throw new RuntimeException('Thông tin đơn hàng không hợp lệ.');
        if (($online && !in_array($commission,[0.,15.,20.,25.],true)) || (!$online && $commission!==0.)) throw new RuntimeException('Phí kênh bán không hợp lệ.');
        $setting=$this->db->query("SELECT setting_value FROM system_settings WHERE setting_key='vat_percent' LIMIT 1")->fetchColumn();
        $expectedVat=$setting===false?8.0:(float)$setting;
        if (abs($vat-$expectedVat)>0.0001) throw new RuntimeException('Thuế đã thay đổi. Vui lòng tải lại đơn hàng.');
        $customer=null;
        if ($customerId) {
            $st=$this->db->prepare("SELECT total_points,member_rank FROM customers WHERE id=? FOR UPDATE");
            $st->execute([$customerId]);$customer=$st->fetch(PDO::FETCH_ASSOC);
            if (!$customer || $redeemed>(int)$customer['total_points']) throw new RuntimeException('Khách hàng hoặc số điểm sử dụng không hợp lệ.');
        } elseif ($redeemed>0) throw new RuntimeException('Cần chọn hội viên để sử dụng điểm.');
        if ($online && $redeemed>0) throw new RuntimeException('Đơn ứng dụng không áp dụng điểm thưởng.');
        $product=$this->db->prepare("SELECT p.price,p.modifiers_config,p.product_name,p.category_id FROM products p JOIN categories c ON c.id=p.category_id LEFT JOIN branch_product_status bps ON bps.product_id=p.id AND bps.branch_id=? WHERE p.id=? AND p.status=1 AND c.status=1 AND c.type='product' AND COALESCE(bps.is_available,1)=1 FOR UPDATE");
        $sum=0.;$giftPoints=0;
        $rankOrder=['Bronze'=>1,'Silver'=>2,'Gold'=>3,'Diamond'=>4,'VIP'=>5];
        foreach ($data['items'] as $item) {
            $qty=filter_var($item['qty']??null,FILTER_VALIDATE_INT);
            $price=(float)($item['price']??-1);
            if (!$qty || $qty<1 || $qty>10000 || !is_finite($price) || $price<0) throw new RuntimeException('Số lượng hoặc đơn giá không hợp lệ.');
            $raw=(string)($item['id']??'');$name=(string)($item['name']??'');
            $gift=!empty($item['is_gift']) || strpos($raw,'GIFT')===0 || strpos($name,'[QUÀ TẶNG]')===0;
            if ($gift) {
                if (!$customer || $online || !in_array($_SESSION['user']['role']??'',['admin','manager'],true) || $price!==0. || strpos($raw,'GIFT-')!==0) throw new RuntimeException('Quà đổi điểm chưa được xác nhận.');
                $rewardName=trim(preg_replace('/^\[QUÀ TẶNG\]\s*/u','',$name));
                $reward=$this->db->prepare("SELECT id,points_required,min_rank,stock FROM rewards WHERE reward_name=? AND status=1 FOR UPDATE");
                $reward->execute([$rewardName]);$r=$reward->fetch(PDO::FETCH_ASSOC);
                if (!$r || (int)$r['stock']<$qty || ($rankOrder[$customer['member_rank']]??1)<($rankOrder[$r['min_rank']]??1)) throw new RuntimeException('Quà đổi điểm không còn khả dụng.');
                $giftPoints+=(int)$r['points_required']*$qty;
                // Khóa và trừ số lượng quà cùng giao dịch đơn hàng.
                $this->db->prepare("UPDATE rewards SET stock=stock-? WHERE id=?")->execute([$qty,$r['id']]);
                continue;
            }
            if (!ctype_digit($raw) || (int)$raw<=0) throw new RuntimeException('Mã món không hợp lệ.');
            $product->execute([$branchId,(int)$raw]);$row=$product->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Món không sẵn sàng tại chi nhánh.');
            $base=$online?round((float)$row['price']*1.1):(float)$row['price'];
            $config=json_decode((string)($row['modifiers_config']??''),true);
            if (is_array($config)) {
                $groups=[];$counts=[];$seen=[];$extra=0.;
                foreach ($config as $g) if (!empty($g['code'])) $groups[$g['code']]=$g;
                foreach (($item['selected_modifiers']??[]) as $selection) {
                    $code=(string)($selection['group_code']??'');$label=(string)($selection['label']??'');$key=$code."|".$label;
                    $count=filter_var($selection['qty']??null,FILTER_VALIDATE_INT);
                    if (!isset($groups[$code]) || isset($seen[$key]) || !$count || $count<1) throw new RuntimeException('Tùy chọn món không hợp lệ.');
                    $g=$groups[$code];$matched=null;
                    foreach (($g['options']??[]) as $opt) if (($opt['label']??null)===$label) {$matched=$opt;break;}
                    $maxQty=($g['type']??'single')==='stepper'?(int)($matched['max_qty']??5):1;
                    if (!$matched || $count>$maxQty) throw new RuntimeException('Số lượng tùy chọn món không hợp lệ.');
                    $extra+=(float)($matched['extra_price']??0)*$count;
                    $counts[$code]=($counts[$code]??0)+1;$seen[$key]=true;
                }
                foreach ($groups as $code=>$g) {
                    $min=(int)($g['min_select']??(($g['type']??'single')==='single'?1:0));$max=(int)($g['max_select']??(($g['type']??'single')==='single'?1:5));$n=$counts[$code]??0;
                    if ($n<$min || $n>$max) throw new RuntimeException('Vui lòng chọn đủ tùy chọn món.');
                }
                if (abs($price-($base+$extra))>1) throw new RuntimeException('Đơn giá đã thay đổi. Vui lòng chọn lại món.');
            } elseif ($price+1<$base) throw new RuntimeException('Đơn giá thấp hơn giá thực đơn. Vui lòng chọn lại món.');
            $sum+=$price*$qty;
        }
        if (abs($sum-$total)>1 || $giftPoints>$redeemed) throw new RuntimeException('Tổng tiền hoặc điểm của đơn không khớp.');
        $loyalty=$this->db->query("SELECT * FROM loyalty_settings WHERE id=1 LIMIT 1")->fetch(PDO::FETCH_ASSOC)?:[];
        $defaults=['bronze_discount'=>0,'silver_discount'=>0,'gold_discount'=>5,'diamond_discount'=>10,'vip_discount'=>15];
        $rank=strtolower($customer['member_rank']??'Bronze').'_discount';
        $bill=$sum*(1+$vat/100);
        $pointDiscount=min($bill,max(0,$redeemed-$giftPoints)*max(1,(float)($loyalty['vnd_per_point_redeem']??100)));
        $tier=$customer && !$online?round(max(0,$bill-$pointDiscount)*max(0,min(100,(float)($loyalty[$rank]??$defaults[$rank]??0)))/100):0.;
        $expectedDiscount=$online?0.:$pointDiscount+$tier;
        if (abs($discount-$expectedDiscount)>1 || abs($final-max(0,round($bill-$expectedDiscount)))>1) throw new RuntimeException('Tổng thanh toán chưa khớp chính sách. Vui lòng làm mới đơn.');
        if ($payment==='cash' && (float)($data['customer_pay']??0)+1<$final) throw new RuntimeException('Tiền khách đưa chưa đủ.');
    }

    // 6. Cập nhật Hạng Thành Viên (Xét theo tổng chi tiêu lũy kế: 10.000đ = 1 điểm xét hạng)
    private function updateCustomerRank($customerId) {
        $stmt = $this->db->prepare("SELECT total_points, lifetime_spend, member_rank FROM customers WHERE id = ?");
        $stmt->execute([$customerId]);
        $cust = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($cust) {
            $rankPts = max((int)$cust['total_points'], (int)floor((float)$cust['lifetime_spend'] / 10000));
            $rank = 'Bronze';
            if ($rankPts >= 1000) $rank = 'VIP';
            else if ($rankPts >= 600) $rank = 'Diamond';
            else if ($rankPts >= 300) $rank = 'Gold';
            else if ($rankPts >= 100) $rank = 'Silver';

            $rankOrder = ['Bronze' => 1, 'Silver' => 2, 'Gold' => 3, 'Diamond' => 4, 'VIP' => 5];
            $currentRank = $cust['member_rank'] ?? 'Bronze';
            if (($rankOrder[$rank] ?? 1) >= ($rankOrder[$currentRank] ?? 1)) {
                $stmtRank = $this->db->prepare("UPDATE customers SET member_rank = ?, rank_updated_at = NOW() WHERE id = ?");
                $stmtRank->execute([$rank, $customerId]);
            }
        }
    }

    // 7. Cập nhật trạng thái bàn
    public function updateTableStatus($tableId, $status) {
        $stmt = $this->db->prepare("UPDATE tables SET status = ? WHERE id = ?");
        return $stmt->execute([$status, $tableId]);
    }
    /**
     * Bóc tách & trừ tồn kho chuẩn Đa Chi Nhánh + FEFO + Combo + Dynamic Modifiers BOM
     */
    private function deductInventoryForOrderItem($item, $branchId, $orderCode, $staffName) {
        $productId = (int)($item['id'] ?? 0);
        $qty       = (int)($item['qty'] ?? $item['quantity'] ?? 1);
        if ($productId <= 0 || $qty <= 0 || !empty($item['is_gift'])) {
            return;
        }

        // Lấy thông tin sản phẩm gốc
        $stmtP = $this->db->prepare("SELECT id, product_name, manage_stock, is_combo, modifiers_config FROM products WHERE id = ? LIMIT 1");
        $stmtP->execute([$productId]);
        $prod = $stmtP->fetch(PDO::FETCH_OBJ);
        if (!$prod) return;

        // TRƯỜNG HỢP 1: SẢN PHẨM LÀ GÓI COMBO -> BUNG TỪNG MÓN CON ĐỂ TRỪ KHO
        if ((int)$prod->is_combo === 1) {
            $stmtCombo = $this->db->prepare("SELECT child_product_id, quantity FROM product_combo_items WHERE combo_product_id = ?");
            $stmtCombo->execute([$productId]);
            $children = $stmtCombo->fetchAll(PDO::FETCH_OBJ);
            foreach ($children as $child) {
                $this->deductInventoryForOrderItem([
                    'id'   => (int)$child->child_product_id,
                    'qty'  => $qty * (int)$child->quantity,
                    'size' => $item['size'] ?? ''
                ], $branchId, $orderCode, $staffName);
            }
            // Không return tại đây: combo có thể có BOM/option riêng ngoài các món con.
        }

        // TRƯỜNG HỢP 2: SẢN PHẨM ĐÓNG GÓI QUẢN LÝ TỒN TRỰC TIẾP (BÁNH/CHAI/LON)
        if ((int)$prod->manage_stock === 1) {
            // Khóa tồn tại đúng chi nhánh; không tự tạo tồn mặc định bằng 0.
            $stmtStock = $this->db->prepare("SELECT stock_quantity, is_available FROM branch_product_status WHERE branch_id = ? AND product_id = ? FOR UPDATE");
            $stmtStock->execute([$branchId, $productId]);
            $branchStock = $stmtStock->fetch(PDO::FETCH_ASSOC);
            if (!$branchStock || (int)$branchStock['is_available'] !== 1 || (int)$branchStock['stock_quantity'] < $qty) {
                throw new RuntimeException("Sản phẩm {$prod->product_name} không đủ tồn tại chi nhánh đang bán.");
            }
            $stmtUpdBranch = $this->db->prepare("UPDATE branch_product_status SET stock_quantity = stock_quantity - ? WHERE branch_id = ? AND product_id = ? AND stock_quantity >= ?");
            $stmtUpdBranch->execute([$qty, $branchId, $productId, $qty]);
            if ($stmtUpdBranch->rowCount() !== 1) {
                throw new RuntimeException("Không thể trừ tồn sản phẩm {$prod->product_name}; vui lòng thử lại.");
            }
            $this->db->prepare("UPDATE products p SET p.stock_quantity = (SELECT COALESCE(SUM(bps.stock_quantity), 0) FROM branch_product_status bps WHERE bps.product_id = p.id) WHERE p.id = ?")
                     ->execute([$productId]);
            $this->issuedProducts[$productId] = ($this->issuedProducts[$productId] ?? 0) + $qty;
            return;
        }

        // TRƯỜNG HỢP 3: MÓN PHA CHẾ THEO CÔNG THỨC BOM + FEFO THEO CHI NHÁNH
        $size = strtoupper(trim($item['size'] ?? ''));
        $sizeMultiplier = ($size === 'L' || strpos($size, 'SIZE L') !== false) ? 1.3 : 1.0;

        $stmtBom = $this->db->prepare("SELECT ingredient_id, quantity_required FROM product_recipes WHERE product_id = ?");
        $stmtBom->execute([$productId]);
        $recipes = $stmtBom->fetchAll(PDO::FETCH_OBJ);

        $ingModel = new IngredientModel();
        foreach ($recipes as $r) {
            $deductAmount = (float)$r->quantity_required * $qty * $sizeMultiplier;
            if ($deductAmount > 0) {
                if (!$ingModel->deductStockFEFO($branchId, (int)$r->ingredient_id, $deductAmount, 'export',
                    "Xuất bán đơn #{$orderCode} ({$prod->product_name}" . ($size ? " - Size {$size}" : "") . ")", $staffName)) {
                    throw new RuntimeException("Không đủ tồn nguyên liệu để chế biến {$prod->product_name}.");
                }
            }
        }

        // TRƯỜNG HỢP 4: TRỪ NGUYÊN LIỆU ĐÍNH KÈM TRONG DYNAMIC MODIFIERS (NẾU CÓ)
        if (!empty($prod->modifiers_config) && !empty($item['selected_modifiers']) && is_array($item['selected_modifiers'])) {
            $modConfig = json_decode($prod->modifiers_config, true);
            if (is_array($modConfig)) {
                foreach ($item['selected_modifiers'] as $selMod) {
                    $gCode    = $selMod['group_code'] ?? '';
                    $optLabel = $selMod['label'] ?? '';
                    $optQty   = max(1, (int)($selMod['qty'] ?? 1));

                    foreach ($modConfig as $grp) {
                        if (($grp['code'] ?? '') !== $gCode) continue;
                        foreach (($grp['options'] ?? []) as $opt) {
                            if (($opt['label'] ?? '') === $optLabel && !empty($opt['ingredients'])) {
                                foreach ($opt['ingredients'] as $optIng) {
                                    $ingId  = (int)($optIng['ingredient_id'] ?? 0);
                                    $ingAmt = (float)($optIng['quantity'] ?? 0) * $optQty * $qty;
                                    if ($ingId > 0 && $ingAmt > 0) {
                                        if (!$ingModel->deductStockFEFO($branchId, $ingId, $ingAmt, 'export',
                                            "Option [{$optLabel}] đơn #{$orderCode}", $staffName)) {
                                            throw new RuntimeException("Không đủ tồn nguyên liệu cho tùy chọn {$optLabel}.");
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }

}