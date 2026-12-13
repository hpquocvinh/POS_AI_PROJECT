<?php
// app/Controllers/OrderController.php

class OrderController extends Controller {
    private $orderModel;

    public function __construct() {
        date_default_timezone_set('Asia/Ho_Chi_Minh');
        $this->orderModel = $this->model('OrderModel');
        // Schema changes are managed centrally in schema_updates.sql, not at request time.
    }

    /** Xác định chi nhánh đang bán; nhân viên không thể tự gửi branch_id tùy ý từ trình duyệt. */
    private function getCheckoutBranchId() {
        $role = strtolower($_SESSION['user']['role'] ?? 'cashier');
        $assignedBranch = (int)($_SESSION['user']['branch_id'] ?? 0);
        if ($role === 'admin') {
            $active = (int)($_SESSION['current_branch_id'] ?? $assignedBranch);
            // POS luôn vận hành tại một chi nhánh cụ thể; không dùng ngữ cảnh Toàn chuỗi để bán hàng.
            return $active > 0 ? $active : max(1, $assignedBranch);
        }
        return max(1, $assignedBranch);
    }

    /**
     * Tự động kiểm tra và nâng cấp cấu trúc cột an toàn (không làm mất dữ liệu cũ)
     */
    private function getLoyaltySettingsData($db) {
        $defaults = [
            'vnd_per_point_earn'   => 10000,
            'vnd_per_point_redeem' => 100,
            'silver_min_spend'     => 1000000,
            'gold_min_spend'       => 3000000,
            'diamond_min_spend'    => 6000000,
            'vip_min_spend'        => 10000000,
            'bronze_discount'      => 0,
            'silver_discount'      => 0,
            'gold_discount'        => 5,
            'diamond_discount'     => 10,
            'vip_discount'         => 15,
            'bronze_multiplier'    => 1.0,
            'silver_multiplier'    => 1.2,
            'gold_multiplier'      => 1.5,
            'diamond_multiplier'   => 2.0,
            'vip_multiplier'       => 2.5
        ];
        try {
            $stmt = $db->query("SELECT * FROM loyalty_settings WHERE id = 1 LIMIT 1");
            if ($stmt && $row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                return array_merge($defaults, $row);
            }
        } catch (Exception $e) {}
        return $defaults;
    }

    public function index() {
        $db = Database::getInstance();
        $branchId = $this->getCheckoutBranchId();
        $stmtShift = $db->prepare("SELECT * FROM shifts WHERE status = 'open' AND branch_id = ? ORDER BY id DESC LIMIT 1");
        $stmtShift->execute([$branchId]);
        $activeShift = $stmtShift->fetch(PDO::FETCH_ASSOC);

        $bestSellerIds = [];
        try {
            $stmtBest = $db->prepare("SELECT product_id FROM branch_best_sellers WHERE branch_id = ? ORDER BY total_sold DESC, product_id ASC");
            $stmtBest->execute([$branchId]);
            $bestSellerIds = array_map('intval', $stmtBest->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) { $bestSellerIds = []; }
        $data = [
            'areas'       => $this->orderModel->getAreasWithTables($branchId),
            'categories'  => $this->orderModel->getCategories(),
            'products'    => $this->orderModel->getProducts($branchId),
            'activeShift' => $activeShift,
            'activeBranchId' => $branchId,
            'bestSellerIds' => $bestSellerIds
        ];
        $this->view('pos/index', $data);
    }

    // TRA CỨU KHÁCH HÀNG (XÉT HẠNG DỰA TRÊN TỔNG CHI TIÊU TÍCH LŨY - KHÔNG BỊ TỤT HẠNG KHI ĐỔI ĐIỂM)
    public function searchCustomer() {
        header('Content-Type: application/json');
        try {
            $phone = trim($_GET['phone'] ?? '');
            if (empty($phone)) {
                echo json_encode(['success' => false, 'message' => 'SĐT không được để trống!']);
                exit;
            }

            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT * FROM customers WHERE phone = ? LIMIT 1");
            $stmt->execute([$phone]);
            $customer = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($customer) {
                $settings = $this->getLoyaltySettingsData($db);
                $customer['total_points']      = (int)($customer['total_points'] ?? 0);
                $customer['lifetime_spend']    = (float)($customer['lifetime_spend'] ?? 0);
                $customer['maintained_points'] = (int)($customer['maintained_points'] ?? 0);

                $spend = $customer['lifetime_spend'];
                $computedRank = 'Bronze';
                if ($spend >= (float)$settings['vip_min_spend'])          $computedRank = 'VIP';
                else if ($spend >= (float)$settings['diamond_min_spend']) $computedRank = 'Diamond';
                else if ($spend >= (float)$settings['gold_min_spend'])    $computedRank = 'Gold';
                else if ($spend >= (float)$settings['silver_min_spend'])  $computedRank = 'Silver';

                $rankOrder = ['Bronze' => 1, 'Silver' => 2, 'Gold' => 3, 'Diamond' => 4, 'VIP' => 5];
                $dbRank = $customer['member_rank'] ?? 'Bronze';
                if (($rankOrder[$computedRank] ?? 1) > ($rankOrder[$dbRank] ?? 1)) {
                    $dbRank = $computedRank;
                    $db->prepare("UPDATE customers SET member_rank = ? WHERE id = ?")->execute([$dbRank, $customer['id']]);
                }

                $customer['member_rank'] = $dbRank;
                $rankKey = strtolower($dbRank) . '_discount';
                $customer['discount_percent'] = (float)($settings[$rankKey] ?? 0);

                echo json_encode([
                    'success'          => true,
                    'customer'         => $customer,
                    'loyalty_settings' => $settings
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'SĐT chưa được đăng ký thành viên!']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Lỗi kết nối cơ sở dữ liệu: ' . $e->getMessage()]);
        }
        exit;
    }

    public function registerCustomer() {
        header('Content-Type: application/json');
        try {
            $rawInput = file_get_contents('php://input');
            $data = json_decode($rawInput, true);

            $name = trim($data['name'] ?? '');
            $phone = trim($data['phone'] ?? '');

            if (empty($name) || empty($phone)) {
                echo json_encode(['success' => false, 'message' => 'Vui lòng điền tên và SĐT!']);
                exit;
            }

            $db = Database::getInstance();
            $check = $db->prepare("SELECT id FROM customers WHERE phone = ?");
            $check->execute([$phone]);
            if ($check->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Số điện thoại này đã tồn tại!']);
                exit;
            }

            $stmt = $db->prepare("INSERT INTO customers (customer_name, phone, total_points, lifetime_spend, member_rank, rank_updated_at, maintained_points) VALUES (?, ?, 0, 0, 'Bronze', NOW(), 0)");
            if ($stmt->execute([$name, $phone])) {
                $newId = $db->lastInsertId();
                echo json_encode([
                    'success' => true,
                    'customer' => [
                        'id' => $newId,
                        'customer_name' => $name,
                        'phone' => $phone,
                        'total_points' => 0,
                        'lifetime_spend' => 0,
                        'rank_points' => 0,
                        'member_rank' => 'Bronze',
                        'discount_percent' => 0
                    ]
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Không thể tạo thành viên mới. Vui lòng thử lại!']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống: ' . $e->getMessage()]);
        }
        exit;
    }

    // LẤY DANH SÁCH QUÀ TẶNG TỪ BẢNG REWARDS
    public function getRewards() {
        header('Content-Type: application/json');
        try {
            $db = Database::getInstance();
            $stmt = $db->query("SELECT * FROM rewards WHERE status = 1 ORDER BY points_required ASC");
            $rewards = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'rewards' => $rewards]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // ĐỔI QUÀ TẶNG BẰNG ĐIỂM TIÊU DÙNG (KHÔNG ẢNH HƯỞNG TỔNG CHI TIÊU / HẠNG THẺ)
    public function redeemGift() {
        header('Content-Type: application/json');
        try {
            $rawInput = file_get_contents('php://input');
            $data = json_decode($rawInput, true);

            $customerId = (int)($data['customer_id'] ?? 0);
            $rewardId   = (int)($data['reward_id'] ?? 0);

            if ($customerId <= 0 || $rewardId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Dữ liệu đổi quà không hợp lệ!']);
                exit;
            }

            $db = Database::getInstance();
            $stmtC = $db->prepare("SELECT * FROM customers WHERE id = ?");
            $stmtC->execute([$customerId]);
            $customer = $stmtC->fetch(PDO::FETCH_ASSOC);

            $stmtR = $db->prepare("SELECT * FROM rewards WHERE id = ? AND status = 1");
            $stmtR->execute([$rewardId]);
            $reward = $stmtR->fetch(PDO::FETCH_ASSOC);

            if (!$customer || !$reward) {
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy khách hàng hoặc phần quà!']);
                exit;
            }

            $currentPts = (int)$customer['total_points'];
            $reqPts     = (int)$reward['points_required'];

            if ($currentPts < $reqPts) {
                echo json_encode(['success' => false, 'message' => "Khách chỉ có {$currentPts} điểm, cần {$reqPts} điểm để đổi quà này!"]);
                exit;
            }

            $newPts = $currentPts - $reqPts;
            $upd = $db->prepare("UPDATE customers SET total_points = ? WHERE id = ?");
            $upd->execute([$newPts, $customerId]);

            // Lưu lịch sử đổi quà vào point_transactions
            $staffName = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['full_name'] ?? 'POS');
            $logStmt = $db->prepare("INSERT INTO point_transactions (customer_id, type, points_change, balance_after, description, created_by, created_at) 
                                     VALUES (?, 'redeem_gift', ?, ?, ?, ?, NOW())");
            $logStmt->execute([
                $customerId,
                -$reqPts,
                $newPts,
                'Đổi quà: ' . $reward['reward_name'],
                $staffName
            ]);

            echo json_encode([
                'success' => true,
                'new_points' => $newPts,
                'reward' => $reward,
                'message' => "Đã đổi thành công \"{$reward['reward_name']}\" (-{$reqPts} điểm)!"
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống: ' . $e->getMessage()]);
        }
        exit;
    }

    public function checkout() {
        // Cashier chỉ được xem điểm/hạng; không được đổi điểm hoặc dùng quà trong POS.
        if ($this->getCurrentRole() === 'cashier') {
            $payload = json_decode(file_get_contents('php://input'), true) ?: [];
            $redeemedPoints = (int)($payload['points_redeemed'] ?? 0);
            $hasGift = false;
            foreach (($payload['items'] ?? []) as $cartItem) {
                if (!empty($cartItem['is_gift']) || strpos((string)($cartItem['id'] ?? ''), 'GIFT') === 0) { $hasGift = true; break; }
            }
            if ($redeemedPoints > 0 || $hasGift) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['success'=>false,'message'=>'Thu ngân chỉ được xem thông tin điểm/quà; thao tác đổi điểm và đổi quà cần Admin/Manager.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            // Đã đọc body để kiểm tra quyền; giữ payload cho phần xử lý checkout bên dưới.
            $GLOBALS['__pos_checkout_payload'] = $payload;
        }

        header('Content-Type: application/json');
        
        $rawInput = file_get_contents('php://input');
        $data = $GLOBALS['__pos_checkout_payload'] ?? json_decode($rawInput, true);

        if (!$data || empty($data['items'])) {
            echo json_encode(['success' => false, 'message' => 'Dữ liệu giỏ hàng trống hoặc không hợp lệ!']);
            exit;
        }

        $data['user_id'] = $_SESSION['user']['id'] ?? 1;
        $data['branch_id'] = $this->getCheckoutBranchId();
        if ($data['branch_id'] <= 0) {
            echo json_encode(['success' => false, 'message' => 'Vui lòng chọn chi nhánh trước khi thanh toán!']);
            exit;
        }
        $finalAmount = (float)($data['final_amount'] ?? 0);
        $customerId  = !empty($data['customer_id']) ? (int)$data['customer_id'] : null;

        // Ca tồn đọng từ ngày trước phải được chốt trước khi phát sinh đơn mới.
        $db = Database::getInstance();
        $activeShiftId = (int)($data['shift_id'] ?? 0);
        $shiftCheck = $db->prepare("SELECT id, start_time, status FROM shifts WHERE id = ? AND branch_id = ? LIMIT 1");
        $shiftCheck->execute([$activeShiftId, (int)$data['branch_id']]);
        $activeShift = $shiftCheck->fetch(PDO::FETCH_ASSOC);
        if (!$activeShift || $activeShift['status'] !== 'open') {
            echo json_encode(['success' => false, 'message' => 'Ca làm việc không hợp lệ hoặc đã kết thúc. Vui lòng đồng bộ lại ca.']);
            exit;
        }
        if (substr((string)$activeShift['start_time'], 0, 10) < date('Y-m-d')) {
            echo json_encode(['success' => false, 'message' => 'Ca làm việc đang tồn đọng từ ngày trước. Vui lòng chốt ca cũ trước khi tiếp tục bán hàng.']);
            exit;
        }

        // Thiết lập điểm thành viên sau khi đã xác thực ca bán hàng.
        $settings = $this->getLoyaltySettingsData($db);
        $vndPerPointEarn = max(1000, (float)$settings['vnd_per_point_earn']);

        $multiplier = (float)$settings['bronze_multiplier'];

        if ($customerId) {
            $stmtC = $db->prepare("SELECT member_rank FROM customers WHERE id = ?");
            $stmtC->execute([$customerId]);
            $cRow = $stmtC->fetch(PDO::FETCH_ASSOC);
            $cRank = strtolower($cRow['member_rank'] ?? 'bronze');
            $multiplier = (float)($settings[$cRank . '_multiplier'] ?? 1.0);
        }
        
        $basePoints = floor($finalAmount / $vndPerPointEarn);
        $pointsEarned = floor($basePoints * $multiplier);
        $data['points_earned'] = $pointsEarned;

        try {
            $result = $this->orderModel->createOrder($data);
            
            if (isset($result['success']) && !$result['success']) {
                $msg = $result['message'] ?? '';
                if (strpos($msg, '1062') !== false || strpos($msg, 'Duplicate entry') !== false) {
                    $orderCode = htmlspecialchars($data['order_code'] ?? '');
                    echo json_encode([
                        'success' => false, 
                        'message' => "Mã đơn sàn \"{$orderCode}\" đã tồn tại trên hệ thống! Vui lòng nhập mã đơn khác."
                    ]);
                    exit;
                }
            }

            // Khi thanh toán thành công: hoàn tất lịch đặt đã Check-in hoặc đang trong khung giờ phục vụ
            if (isset($result['success']) && $result['success']) {
                $tableId = !empty($data['table_id']) ? (int)$data['table_id'] : 0;
                $reservationId = !empty($data['reservation_id']) ? (int)$data['reservation_id'] : 0;
                if ($reservationId > 0) {
                    $stmtRes = $db->prepare("UPDATE reservations SET status = 'completed' WHERE id = ?");
                    $stmtRes->execute([$reservationId]);
                } else if ($tableId > 0) {
                    $stmtRes = $db->prepare("UPDATE reservations SET status = 'completed' 
                                             WHERE table_id = ? AND status IN ('confirmed', 'pending') 
                                               AND TIMESTAMPDIFF(MINUTE, NOW(), reservation_time) <= 60");
                    $stmtRes->execute([$tableId]);
                }
            }

            echo json_encode($result);
            exit;

        } catch (Throwable $e) {
            $errorMsg = $e->getMessage();
            if (strpos($errorMsg, '1062') !== false || strpos($errorMsg, 'Duplicate entry') !== false) {
                $orderCode = htmlspecialchars($data['order_code'] ?? '');
                echo json_encode([
                    'success' => false, 
                    'message' => "Mã đơn sàn \"{$orderCode}\" đã tồn tại trên hệ thống! Vui lòng nhập mã đơn khác."
                ]);
                exit;
            }
            echo json_encode(['success' => false, 'message' => 'Lỗi SQL CSDL: ' . $errorMsg]);
            exit;
        }
    }

    public function openShift() {
        date_default_timezone_set('Asia/Ho_Chi_Minh');
        header('Content-Type: application/json');
        
        try {
            $rawInput = file_get_contents('php://input');
            $data = json_decode($rawInput, true);

            $cashierId   = trim($data['cashier_id'] ?? '');
            $shiftType   = trim($data['shift_type'] ?? '');
            $shiftName   = trim($data['shift_name'] ?? '');
            $initialCash = (float)($data['initial_cash'] ?? 0);
            $enteredPassword = (string)($data['password'] ?? '');
            $shiftPasswords = defined('SHIFT_PASSWORDS') ? SHIFT_PASSWORDS : [];

            if (!is_array($shiftPasswords)
                || !isset($shiftPasswords[$shiftType])
                || !is_string($shiftPasswords[$shiftType])
                || $enteredPassword === ''
                || !hash_equals((string)$shiftPasswords[$shiftType], $enteredPassword)) {
                echo json_encode(['success' => false, 'message' => 'Mật khẩu xác thực ca không chính xác!']);
                exit;
            }

            if (empty($cashierId) || empty($shiftType)) {
                echo json_encode(['success' => false, 'message' => 'Thông tin mở ca không hợp lệ!']);
                exit;
            }

            $currentHour = (int)date('H');
            if ($shiftType === 'morning' && ($currentHour < 6 || $currentHour >= 14)) {
                echo json_encode(['success' => false, 'message' => 'Hiện tại không thuộc khung giờ Ca Sáng (06:00 - 14:00)!']);
                exit;
            }
            if ($shiftType === 'afternoon' && ($currentHour < 14 || $currentHour >= 22)) {
                echo json_encode(['success' => false, 'message' => 'Hiện tại không thuộc khung giờ Ca Chiều (14:00 - 22:00)!']);
                exit;
            }
            if ($shiftType === 'night' && ($currentHour >= 6 && $currentHour < 22)) {
                echo json_encode(['success' => false, 'message' => 'Hiện tại không thuộc khung giờ Ca Đêm (22:00 - 06:00)!']);
                exit;
            }

            $db = Database::getInstance();
            $branchId = $this->getCheckoutBranchId();
            if ($branchId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Vui lòng chọn chi nhánh trước khi mở ca!']);
                exit;
            }
            // Không tự động đóng ca cũ: phải giữ nguyên số liệu và yêu cầu người dùng kết ca thủ công.
            $existingStmt = $db->prepare("SELECT id, start_time FROM shifts WHERE status = 'open' AND branch_id = ? ORDER BY id DESC LIMIT 1");
            $existingStmt->execute([$branchId]);
            $existingShift = $existingStmt->fetch(PDO::FETCH_ASSOC);
            if ($existingShift) {
                $isStale = substr((string)$existingShift['start_time'], 0, 10) < date('Y-m-d');
                echo json_encode([
                    'success' => false,
                    'requires_close' => true,
                    'shift_id' => (int)$existingShift['id'],
                    'stale' => $isStale,
                    'message' => $isStale
                        ? 'Phát hiện ca tồn đọng từ ngày trước. Vui lòng kiểm kê và kết ca cũ trước khi mở ca mới.'
                        : 'Chi nhánh hiện đã có ca đang mở. Vui lòng tiếp tục ca hiện tại hoặc kết ca trước khi mở ca mới.'
                ]);
                exit;
            }

            $sql = "INSERT INTO shifts (branch_id, user_id, cashier_id, shift_type, shift_name, initial_cash, start_time, status) VALUES (?, ?, ?, ?, ?, ?, NOW(), 'open')";
            $stmt = $db->prepare($sql);
            
            if ($stmt->execute([$branchId, (int)($_SESSION['user']['id'] ?? 0), $cashierId, $shiftType, $shiftName, $initialCash])) {
                $shiftId = $db->lastInsertId();
                echo json_encode([
                    'success' => true, 
                    'shift_id' => $shiftId,
                    'message' => 'Mở ca làm việc thành công!'
                ]);
            } else {
                $errorInfo = $stmt->errorInfo();
                echo json_encode(['success' => false, 'message' => 'Lỗi CSDL: ' . ($errorInfo[2] ?? 'Không thể lưu bản ghi!')]);
            }
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống: ' . $e->getMessage()]);
        }
        exit;
    }

    public function getShiftStatus() {
        header('Content-Type: application/json');
        try {
            $db = Database::getInstance();

            $vatPercent = 8.0;
            $stmtVat = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'vat_percent' LIMIT 1");
            if ($stmtVat && $rowVat = $stmtVat->fetch(PDO::FETCH_ASSOC)) {
                $vatPercent = (float)$rowVat['setting_value'];
            }

            $loyaltySettings = $this->getLoyaltySettingsData($db);

            $branchId = $this->getCheckoutBranchId();
            $branchInfoStmt = $db->prepare("SELECT branch_name, address, phone FROM branches WHERE id = ? LIMIT 1");
            $branchInfoStmt->execute([$branchId]);
            $branchInfo = $branchInfoStmt->fetch(PDO::FETCH_ASSOC) ?: ['branch_name' => 'SMART F&B POS', 'address' => '', 'phone' => ''];
            $stmt = $db->prepare("SELECT * FROM shifts WHERE status = 'open' AND branch_id = ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$branchId]);
            $shift = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($shift) {
                $shiftId = $shift['id'];
                
                $statStmt = $db->prepare("SELECT 
                    COALESCE(SUM(final_amount), 0) as total_revenue,
                    COALESCE(SUM(CASE WHEN order_type IN ('dine_in','takeaway') THEN final_amount ELSE 0 END), 0) as offline_revenue,
                    COALESCE(SUM(CASE WHEN order_type IN ('grab','shopee') THEN final_amount ELSE 0 END), 0) as online_revenue,
                    COALESCE(SUM(CASE WHEN (LOWER(payment_method) = 'cash' OR LOWER(payment_method) = 'tien_mat') AND order_type NOT IN ('grab','shopee') THEN final_amount ELSE 0 END), 0) as total_cash_sales,
                    COALESCE(SUM(CASE WHEN (LOWER(payment_method) IN ('banking','bank','card')) AND order_type NOT IN ('grab','shopee') THEN final_amount ELSE 0 END), 0) as total_bank_sales,
                    COALESCE(SUM(CASE WHEN order_type IN ('grab','shopee') OR LOWER(payment_method) = 'app' THEN final_amount ELSE 0 END), 0) as total_app_sales,
                    COUNT(id) as total_orders
                    FROM orders WHERE shift_id = ? AND branch_id = ? AND order_status = 'completed'");
                $statStmt->execute([$shiftId, $branchId]);
                $stats = $statStmt->fetch(PDO::FETCH_ASSOC);

                $cupCakeStmt = $db->prepare("SELECT 
                    COALESCE(SUM(CASE WHEN p.category_id != 5 AND p.category_id != 4 THEN od.quantity ELSE 0 END), 0) as total_cups,
                    COALESCE(SUM(CASE WHEN p.category_id = 5 THEN od.quantity ELSE 0 END), 0) as total_cakes
                    FROM order_details od
                    JOIN orders o ON od.order_id = o.id
                    LEFT JOIN products p ON od.product_id = p.id
                    WHERE o.shift_id = ? AND o.branch_id = ? AND o.order_status = 'completed'");
                $cupCakeStmt->execute([$shiftId, $branchId]);
                $cupCakeStats = $cupCakeStmt->fetch(PDO::FETCH_ASSOC);

                $stats['total_cups'] = (int)($cupCakeStats['total_cups'] ?? 0);
                $stats['total_cakes'] = (int)($cupCakeStats['total_cakes'] ?? 0);

                echo json_encode([
                    'success'          => true,
                    'has_open_shift'   => true,
                    'is_stale_shift'   => (substr((string)$shift['start_time'], 0, 10) < date('Y-m-d')),
                    'branch'           => $branchInfo,
                    'shift'            => $shift,
                    'stats'            => $stats,
                    'vat_percent'      => $vatPercent,
                    'loyalty_settings' => $loyaltySettings
                ]);
            } else {
                echo json_encode([
                    'success'          => true,
                    'has_open_shift'   => false,
                    'branch'           => $branchInfo,
                    'vat_percent'      => $vatPercent,
                    'loyalty_settings' => $loyaltySettings
                ]);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function updateVatSetting() {
        header('Content-Type: application/json');
        
        $role = $_SESSION['user']['role'] ?? 'cashier';
        if ($role !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Chỉ tài khoản Admin mới có quyền điều chỉnh VAT!']);
            exit;
        }

        $rawInput = file_get_contents('php://input');
        $data = json_decode($rawInput, true);
        $vat = (float)($data['vat_percent'] ?? 8.0);

        if ($vat < 0 || $vat > 100) {
            echo json_encode(['success' => false, 'message' => 'Tỷ lệ % VAT phải nằm trong khoảng từ 0% đến 100%!']);
            exit;
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('vat_percent', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$vat, $vat]);

            echo json_encode(['success' => true, 'message' => "Cập nhật Thuế VAT hệ thống thành {$vat}% thành công!"]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Lỗi máy chủ: ' . $e->getMessage()]);
        }
        exit;
    }

    public function closeShift() {
        header('Content-Type: application/json');
        $rawInput = file_get_contents('php://input');
        $data = json_decode($rawInput, true);

        $shiftId          = (int)($data['shift_id'] ?? 0);
        $totalRevenue     = (float)($data['total_revenue'] ?? 0);
        $offlineRevenue   = (float)($data['offline_revenue'] ?? 0);
        $onlineRevenue    = (float)($data['online_revenue'] ?? 0);
        $totalCashSales   = (float)($data['total_cash_sales'] ?? 0);
        $totalBankSales   = (float)($data['total_bank_sales'] ?? 0);
        $totalAppSales    = (float)($data['total_app_sales'] ?? 0);
        $endingCashActual = (float)($data['ending_cash_actual'] ?? 0);
        $retainedCash     = (float)($data['retained_cash'] ?? 0);
        $varianceNote     = trim($data['variance_note'] ?? '');
        $totalOrders      = (int)($data['total_orders'] ?? 0);
        $totalCups        = (int)($data['total_cups'] ?? 0);
        $totalCakes       = (int)($data['total_cakes'] ?? 0);

        $db = Database::getInstance();
        
        if ($shiftId > 0) {
            $sql = "UPDATE shifts SET 
                        end_time = NOW(), 
                        total_revenue = ?, 
                        offline_revenue = ?, 
                        online_revenue = ?, 
                        total_cash_sales = ?,
                        total_bank_sales = ?,
                        total_app_sales = ?,
                        ending_cash_actual = ?,
                        retained_cash = ?,
                        variance_note = ?,
                        total_orders = ?, 
                        total_cups = ?, 
                        total_cakes = ?, 
                        status = 'closed' 
                    WHERE id = ? AND branch_id = ?";
            $stmt = $db->prepare($sql);
            $result = $stmt->execute([
                $totalRevenue, $offlineRevenue, $onlineRevenue, $totalCashSales, $totalBankSales, $totalAppSales, $endingCashActual, 
                $retainedCash, $varianceNote, $totalOrders, $totalCups, $totalCakes, $shiftId, $this->getCheckoutBranchId()
            ]);
        } else {
            $sql = "UPDATE shifts SET 
                        end_time = NOW(), 
                        total_revenue = ?, 
                        offline_revenue = ?, 
                        online_revenue = ?, 
                        total_cash_sales = ?,
                        total_bank_sales = ?,
                        total_app_sales = ?,
                        ending_cash_actual = ?,
                        retained_cash = ?,
                        variance_note = ?,
                        total_orders = ?, 
                        total_cups = ?, 
                        total_cakes = ?, 
                        status = 'closed' 
                    WHERE status = 'open' AND branch_id = ? ORDER BY id DESC LIMIT 1";
            $stmt = $db->prepare($sql);
            $result = $stmt->execute([
                $totalRevenue, $offlineRevenue, $onlineRevenue, $totalCashSales, $totalBankSales, $totalAppSales, $endingCashActual, 
                $retainedCash, $varianceNote, $totalOrders, $totalCups, $totalCakes, $this->getCheckoutBranchId()
            ]);
        }

        if ($result) {
            echo json_encode(['success' => true, 'message' => 'Kết ca và lưu báo cáo doanh thu thành công!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Không thể kết ca. Vui lòng thử lại!']);
        }
        exit;
    }

    public function getOrderHistory() {
        header('Content-Type: application/json');
        try {
            $db = Database::getInstance();
            $shiftId = isset($_GET['shift_id']) ? (int)$_GET['shift_id'] : 0;
            $branchId = $this->getCheckoutBranchId();

            if ($shiftId > 0) {
                $stmt = $db->prepare("SELECT * FROM orders WHERE shift_id = ? AND branch_id = ? AND order_status = 'completed' ORDER BY id DESC");
                $stmt->execute([$shiftId, $branchId]);
            } else {
                $shiftStmt = $db->prepare("SELECT id FROM shifts WHERE status = 'open' AND branch_id = ? ORDER BY id DESC LIMIT 1");
                $shiftStmt->execute([$branchId]);
                $openShift = $shiftStmt->fetch(PDO::FETCH_ASSOC);

                if ($openShift) {
                    $stmt = $db->prepare("SELECT * FROM orders WHERE shift_id = ? AND branch_id = ? AND order_status = 'completed' ORDER BY id DESC");
                    $stmt->execute([$openShift['id'], $branchId]);
                } else {
                    $stmt = $db->prepare("SELECT * FROM orders WHERE branch_id = ? AND DATE(created_at) = CURDATE() AND order_status = 'completed' ORDER BY id DESC");
                    $stmt->execute([$branchId]);
                }
            }

            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($orders as &$order) {
                $itemStmt = $db->prepare("SELECT od.*, p.product_name, p.category_id 
                                          FROM order_details od 
                                          LEFT JOIN products p ON od.product_id = p.id 
                                          WHERE od.order_id = ?");
                $itemStmt->execute([$order['id']]);
                $details = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
                
                $order['items'] = array_map(function($d) {
                    $options = !empty($d['options_json']) ? json_decode($d['options_json'], true) : [];
                    return [
                        'name'     => $d['product_name'] ?? $d['name'] ?? $d['item_name'] ?? 'Sản phẩm',
                        'qty'      => (int)($d['quantity'] ?? $d['qty'] ?? 1),
                        'price'    => (float)($d['unit_price'] ?? $d['price'] ?? 0),
                        'size'     => $options['size'] ?? '',
                        'sugar'    => $options['sugar'] ?? '',
                        'ice'      => $options['ice'] ?? '',
                        'toppings' => $options['toppings'] ?? [],
                        'note'     => $d['item_note'] ?? '',
                        'isCake'   => (isset($d['category_id']) && $d['category_id'] == 5)
                    ];
                }, $details);
            }

            echo json_encode(['success' => true, 'orders' => $orders]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // ==================== HỆ THỐNG ĐẶT BÀN NÂNG CẤP (ĐA LỊCH, KHUNG GIỜ 2H - 24H, CHECK-IN) ====================

    public function reserveTable() {
        date_default_timezone_set('Asia/Ho_Chi_Minh');
        header('Content-Type: application/json');
        $rawInput = file_get_contents('php://input');
        $data = json_decode($rawInput, true);

        $tableId    = (int)($data['table_id'] ?? 0);
        $name       = trim($data['customer_name'] ?? '');
        $phone      = trim($data['customer_phone'] ?? '');
        $guestCount = max(1, (int)($data['guest_count'] ?? 2));
        $date       = trim($data['reserve_date'] ?? '');
        $time       = trim($data['reserve_time'] ?? '');
        $note       = trim($data['reserve_note'] ?? '');
        $customerId = !empty($data['customer_id']) ? (int)$data['customer_id'] : null;

        if ($tableId <= 0 || empty($name) || empty($phone) || empty($date) || empty($time)) {
            echo json_encode(['success' => false, 'message' => 'Vui lòng nhập đầy đủ Tên, SĐT, Ngày và Giờ hẹn!']);
            exit;
        }

        $reservationTimeStr = "$date $time:00";
        $targetTs = strtotime($reservationTimeStr);
        $nowTs    = time();

        if (!$targetTs) {
            echo json_encode(['success' => false, 'message' => 'Định dạng ngày giờ đặt bàn không hợp lệ!']);
            exit;
        }

        $diffMinutes = ($targetTs - $nowTs) / 60;
        if ($diffMinutes < 115) {
            echo json_encode(['success' => false, 'message' => 'Thời gian đặt bàn phải trước giờ hẹn tối thiểu 2 tiếng!']);
            exit;
        }
        if ($diffMinutes > 1445) {
            echo json_encode(['success' => false, 'message' => 'Chỉ nhận đặt bàn trước tối đa 1 ngày (24 tiếng)!']);
            exit;
        }

        $db = Database::getInstance();
        $branchId = $this->getCheckoutBranchId();
        $tableBranch = $db->prepare("SELECT t.id FROM tables t INNER JOIN areas a ON a.id = t.area_id WHERE t.id = ? AND t.is_active = 1 AND a.status = 1 AND a.branch_id = ? LIMIT 1");
        $tableBranch->execute([$tableId, $branchId]);
        if ($branchId <= 0 || !$tableBranch->fetchColumn()) {
            echo json_encode(['success' => false, 'message' => 'Bàn không thuộc chi nhánh đang thao tác.']);
            exit;
        }

        $stmtPhoneCheck = $db->prepare("SELECT r.reservation_time, t.table_name FROM reservations r 
                                        LEFT JOIN tables t ON r.table_id = t.id 
                                        INNER JOIN areas a ON a.id = t.area_id
                                        WHERE r.customer_phone = ? AND r.branch_id = ? AND a.branch_id = ?
                                          AND r.status IN ('confirmed', 'pending')
                                          AND ABS(TIMESTAMPDIFF(MINUTE, r.reservation_time, ?)) < 120
                                        LIMIT 1");
        $stmtPhoneCheck->execute([$phone, $branchId, $branchId, $reservationTimeStr]);
        $existingPhoneRes = $stmtPhoneCheck->fetch(PDO::FETCH_ASSOC);

        if ($existingPhoneRes) {
            $existingTable = $existingPhoneRes['table_name'] ?? 'bàn khác';
            $existingTime = date('H:i d/m', strtotime($existingPhoneRes['reservation_time']));
            echo json_encode([
                'success' => false, 
                'message' => "SĐT {$phone} đã có lịch đặt tại {$existingTable} lúc {$existingTime} (cách dưới 2 tiếng)!"
            ]);
            exit;
        }

        $checkSql = "SELECT reservation_time, customer_name FROM reservations 
                     WHERE table_id = ? 
                       AND status IN ('confirmed', 'pending') 
                       AND ABS(TIMESTAMPDIFF(MINUTE, reservation_time, ?)) < 120";
        $stmtCheck = $db->prepare($checkSql);
        $stmtCheck->execute([$tableId, $branchId, $reservationTimeStr]);
        $conflict = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if ($conflict) {
            $existingTime = date('H:i d/m', strtotime($conflict['reservation_time']));
            echo json_encode([
                'success' => false, 
                'message' => "Bàn này đã có lịch của khách {$conflict['customer_name']} lúc {$existingTime}. Vui lòng chọn giờ cách ít nhất 2 tiếng!"
            ]);
            exit;
        }

        if (!$customerId) {
            $stmtCust = $db->prepare("SELECT id FROM customers WHERE phone = ? LIMIT 1");
            $stmtCust->execute([$phone]);
            $custRow = $stmtCust->fetch(PDO::FETCH_ASSOC);
            if ($custRow) $customerId = (int)$custRow['id'];
        }

        $sql = "INSERT INTO reservations (branch_id, table_id, customer_id, customer_name, customer_phone, guest_count, reservation_time, note, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'confirmed')";
        $stmt = $db->prepare($sql);
        $executed = $stmt->execute([$branchId, $tableId, $customerId, $name, $phone, $guestCount, $reservationTimeStr, $note]);

        if ($executed) {
            $resId = $db->lastInsertId();
            echo json_encode([
                'success' => true,
                'reservation_id' => $resId,
                'message' => 'Tạo lịch đặt bàn thành công!'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Không thể lưu lịch đặt bàn. Vui lòng thử lại!']);
        }
        exit;
    }

    public function checkInReservation() {
        header('Content-Type: application/json');
        $rawInput = file_get_contents('php://input');
        $data = json_decode($rawInput, true);

        $reservationId = (int)($data['reservation_id'] ?? 0);
        if ($reservationId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Mã lịch đặt không hợp lệ!']);
            exit;
        }

        try {
            $db = Database::getInstance();
            $branchId = $this->getCheckoutBranchId();
            $stmt = $db->prepare("SELECT r.*, t.table_name FROM reservations r INNER JOIN tables t ON r.table_id = t.id INNER JOIN areas a ON a.id=t.area_id WHERE r.id = ? AND r.branch_id = ? AND a.branch_id = ?");
            $stmt->execute([$reservationId, $branchId, $branchId]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$res) {
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy lịch đặt bàn này!']);
                exit;
            }

            $updRes = $db->prepare("UPDATE reservations SET status = 'completed' WHERE id = ? AND branch_id = ?");
            $updRes->execute([$reservationId, $branchId]);

            $updTbl = $db->prepare("UPDATE tables SET status = 1 WHERE id = ? AND area_id IN (SELECT id FROM areas WHERE branch_id = ?)");
            $updTbl->execute([(int)$res['table_id'], $branchId]);

            echo json_encode([
                'success' => true,
                'reservation' => $res,
                'message' => "Đã Check-in cho khách {$res['customer_name']} vào {$res['table_name']}!"
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống: ' . $e->getMessage()]);
        }
        exit;
    }

    public function cancelReservation() {
        header('Content-Type: application/json');
        $rawInput = file_get_contents('php://input');
        $data = json_decode($rawInput, true);

        $reservationId = (int)($data['reservation_id'] ?? 0);
        $tableId       = (int)($data['table_id'] ?? 0);
        $reason        = trim($data['reason'] ?? 'Khách báo hủy');

        if ($reservationId <= 0 && $tableId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Thông tin lịch đặt không hợp lệ!']);
            exit;
        }

        try {
            $db = Database::getInstance();
            $branchId = $this->getCheckoutBranchId();
            if ($branchId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Không xác định được chi nhánh đang thao tác.']);
                exit;
            }
            if ($reservationId > 0) {
                $stmtGet = $db->prepare("SELECT r.table_id FROM reservations r INNER JOIN tables t ON t.id = r.table_id INNER JOIN areas a ON a.id = t.area_id WHERE r.id = ? AND r.branch_id = ? AND a.branch_id = ? LIMIT 1");
                $stmtGet->execute([$reservationId, $branchId, $branchId]);
                $row = $stmtGet->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    echo json_encode(['success' => false, 'message' => 'Lịch đặt không thuộc chi nhánh đang thao tác.']);
                    exit;
                }
                $tableId = (int)$row['table_id'];
                $sql = "UPDATE reservations SET status = 'cancelled', cancel_reason = ?, cancelled_by = ? WHERE id = ? AND branch_id = ?";
                $stmt = $db->prepare($sql);
                $actor = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['username'] ?? 'Nhân viên');
                $result = $stmt->execute([$reason, $actor, $reservationId, $branchId]);
            } else {
                $tableScope = $db->prepare("SELECT t.id FROM tables t INNER JOIN areas a ON a.id = t.area_id WHERE t.id = ? AND a.branch_id = ? LIMIT 1");
                $tableScope->execute([$tableId, $branchId]);
                if (!$tableScope->fetchColumn()) {
                    echo json_encode(['success' => false, 'message' => 'Bàn không thuộc chi nhánh đang thao tác.']);
                    exit;
                }
                $sql = "UPDATE reservations r INNER JOIN tables t ON t.id = r.table_id INNER JOIN areas a ON a.id = t.area_id SET r.status = 'cancelled', r.cancel_reason = ?, r.cancelled_by = ? WHERE r.table_id = ? AND r.branch_id = ? AND a.branch_id = ? AND r.status IN ('confirmed', 'pending')";
                $stmt = $db->prepare($sql);
                $actor = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['username'] ?? 'Nhân viên');
                $result = $stmt->execute([$reason, $actor, $tableId, $branchId, $branchId]);
            }

            if ($tableId > 0) {
                $stmtCheckNext = $db->prepare("SELECT COUNT(*) FROM reservations 
                                               WHERE table_id = ? AND branch_id = ? AND status IN ('confirmed', 'pending') 
                                                 AND TIMESTAMPDIFF(MINUTE, NOW(), reservation_time) BETWEEN -30 AND 60");
                $stmtCheckNext->execute([$tableId, $branchId]);
                $hasUpcoming = (int)$stmtCheckNext->fetchColumn() > 0;

                if (!$hasUpcoming) {
                    $stmtTable = $db->prepare("UPDATE tables SET status = 0 WHERE id = ? AND status = 2 AND area_id IN (SELECT id FROM areas WHERE branch_id = ?)");
                    $stmtTable->execute([$tableId, $branchId]);
                }
            }

            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Đã hủy lịch đặt bàn thành công!']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Không thể hủy lịch đặt bàn. Vui lòng thử lại!']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Không thể hủy lịch đặt bàn. Vui lòng kiểm tra lại!']);
        }
        exit;
    }

    private function requireFloorPlanManager() {
        if (!in_array($this->getCurrentRole(), ['admin', 'manager'], true)) {
            $this->jsonResponse(['success' => false, 'message' => 'Chỉ Admin/Manager được cấu hình sơ đồ bàn.'], 403);
        }
    }

    public function getFloorPlan() {
        $this->requireFloorPlanManager();
        $branchId = $this->getCheckoutBranchId();
        $db = Database::getInstance();
        $st = $db->prepare("SELECT a.id, a.area_name, a.status, COUNT(t.id) AS table_count
                            FROM areas a LEFT JOIN tables t ON t.area_id = a.id
                            WHERE a.branch_id = ? GROUP BY a.id ORDER BY a.id");
        $st->execute([$branchId]);
        $areas = $st->fetchAll(PDO::FETCH_ASSOC);
        $tbl = $db->prepare("SELECT t.id, t.area_id, t.table_name, t.table_type, t.status, t.is_active
                             FROM tables t INNER JOIN areas a ON a.id = t.area_id
                             WHERE a.branch_id = ? ORDER BY a.id, t.id");
        $tbl->execute([$branchId]);
        $this->jsonResponse(['success' => true, 'areas' => $areas, 'tables' => $tbl->fetchAll(PDO::FETCH_ASSOC)]);
    }

    public function saveArea() {
        $this->requireFloorPlanManager();
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($in['id'] ?? 0); $name = trim($in['area_name'] ?? '');
        if ($name === '') $this->jsonResponse(['success'=>false,'message'=>'Tên khu vực không được để trống.'],422);
        $db = Database::getInstance(); $branchId = $this->getCheckoutBranchId();
        if ($branchId <= 0) $this->jsonResponse(['success'=>false,'message'=>'Hãy chọn một chi nhánh cụ thể trước khi cấu hình sơ đồ.'],422);
        if ($id > 0) {
            $exists = $db->prepare("SELECT id FROM areas WHERE id = ? AND branch_id = ?");
            $exists->execute([$id,$branchId]);
            if (!$exists->fetchColumn()) $this->jsonResponse(['success'=>false,'message'=>'Khu vực không tồn tại hoặc không thuộc chi nhánh.'],404);
            $q = $db->prepare("UPDATE areas SET area_name = ?, status = 1 WHERE id = ? AND branch_id = ?");
            $q->execute([$name,$id,$branchId]);
        } else {
            $db->prepare("INSERT INTO areas (branch_id, area_name, status) VALUES (?, ?, 1)")->execute([$branchId,$name]);
        }
        $this->jsonResponse(['success'=>true,'message'=>'Đã lưu khu vực.']);
    }

    public function saveTable() {
        $this->requireFloorPlanManager();
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($in['id'] ?? 0); $areaId = (int)($in['area_id'] ?? 0);
        $name = trim($in['table_name'] ?? ''); $type = $in['table_type'] ?? 'dine_in';
        if ($areaId <= 0 || $name === '' || !in_array($type,['dine_in','takeaway','online'],true)) $this->jsonResponse(['success'=>false,'message'=>'Thông tin bàn không hợp lệ.'],422);
        $db = Database::getInstance(); $branchId = $this->getCheckoutBranchId();
        $area = $db->prepare("SELECT id FROM areas WHERE id = ? AND branch_id = ? AND status = 1"); $area->execute([$areaId,$branchId]);
        if (!$area->fetchColumn()) $this->jsonResponse(['success'=>false,'message'=>'Khu vực không thuộc chi nhánh hoặc đã khóa.'],403);
        if ($id > 0) {
            $exists = $db->prepare("SELECT t.id FROM tables t INNER JOIN areas a ON a.id=t.area_id WHERE t.id=? AND a.branch_id=?");
            $exists->execute([$id,$branchId]);
            if (!$exists->fetchColumn()) $this->jsonResponse(['success'=>false,'message'=>'Không tìm thấy bàn để cập nhật.'],404);
            $q = $db->prepare("UPDATE tables t INNER JOIN areas a ON a.id=t.area_id SET t.area_id=?, t.table_name=?, t.table_type=?, t.is_active=1 WHERE t.id=? AND a.branch_id=?");
            $q->execute([$areaId,$name,$type,$id,$branchId]);
        } else {
            $db->prepare("INSERT INTO tables (area_id, table_name, table_type, status, is_active) VALUES (?, ?, ?, 0, 1)")->execute([$areaId,$name,$type]);
        }
        $this->jsonResponse(['success'=>true,'message'=>'Đã lưu bàn.']);
    }

    public function deleteTable() {
        $this->requireFloorPlanManager();
        $in = json_decode(file_get_contents('php://input'), true) ?: []; $id = (int)($in['id'] ?? 0);
        if ($id <= 0) $this->jsonResponse(['success'=>false,'message'=>'ID bàn không hợp lệ.'],422);
        $db = Database::getInstance(); $branchId = $this->getCheckoutBranchId();
        $q = $db->prepare("SELECT t.id, t.status, t.active_cart_json FROM tables t INNER JOIN areas a ON a.id=t.area_id WHERE t.id=? AND a.branch_id=?"); $q->execute([$id,$branchId]);
        $table = $q->fetch(PDO::FETCH_ASSOC);
        if (!$table) $this->jsonResponse(['success'=>false,'message'=>'Bàn không thuộc chi nhánh.'],404);
        $deps = $db->prepare("SELECT (SELECT COUNT(*) FROM orders WHERE table_id=?) + (SELECT COUNT(*) FROM reservations WHERE table_id=?)"); $deps->execute([$id,$id]);
        if ((int)$deps->fetchColumn() > 0 || (int)$table['status'] !== 0 || !empty($table['active_cart_json'])) {
            $db->prepare("UPDATE tables SET is_active=0 WHERE id=?")->execute([$id]);
            $this->jsonResponse(['success'=>true,'message'=>'Bàn đã có dữ liệu đơn/đặt chỗ nên được khóa thay vì xóa.']);
        }
        $db->prepare("DELETE FROM tables WHERE id=?")->execute([$id]);
        $this->jsonResponse(['success'=>true,'message'=>'Đã xóa bàn.']);
    }

    public function deleteArea() {
        $this->requireFloorPlanManager();
        $in = json_decode(file_get_contents('php://input'), true) ?: []; $id = (int)($in['id'] ?? 0);
        if ($id <= 0) $this->jsonResponse(['success'=>false,'message'=>'ID khu vực không hợp lệ.'],422);
        $db = Database::getInstance(); $branchId = $this->getCheckoutBranchId();
        $q = $db->prepare("SELECT id FROM areas WHERE id=? AND branch_id=?"); $q->execute([$id,$branchId]);
        if (!$q->fetchColumn()) $this->jsonResponse(['success'=>false,'message'=>'Khu vực không thuộc chi nhánh.'],404);
        $deps = $db->prepare("SELECT (SELECT COUNT(*) FROM orders o INNER JOIN tables t ON t.id=o.table_id WHERE t.area_id=?) + (SELECT COUNT(*) FROM reservations r INNER JOIN tables t ON t.id=r.table_id WHERE t.area_id=?) + (SELECT COUNT(*) FROM tables t WHERE t.area_id=? AND (t.status <> 0 OR t.active_cart_json IS NOT NULL))"); $deps->execute([$id,$id,$id]);
        if ((int)$deps->fetchColumn() > 0) {
            $db->beginTransaction();
            $db->prepare("UPDATE areas SET status=0 WHERE id=?")->execute([$id]);
            $db->prepare("UPDATE tables SET is_active=0 WHERE area_id=?")->execute([$id]);
            $db->commit();
            $this->jsonResponse(['success'=>true,'message'=>'Khu vực đã có dữ liệu phát sinh nên được khóa cùng các bàn thay vì xóa.']);
        }
        $db->prepare("DELETE FROM tables WHERE area_id=?")->execute([$id]);
        $db->prepare("DELETE FROM areas WHERE id=?")->execute([$id]);
        $this->jsonResponse(['success'=>true,'message'=>'Đã xóa khu vực.']);
    }

    public function updateTableStatus() {
        header('Content-Type: application/json');
        $rawInput = file_get_contents('php://input');
        $data = json_decode($rawInput, true);

        $tableId = (int)($data['table_id'] ?? 0);
        $status  = trim($data['status'] ?? 'available');

        if ($tableId <= 0) {
            echo json_encode(['success' => false, 'message' => 'ID bàn không hợp lệ!']);
            exit;
        }

        $statusVal = 0;
        if ($status === 'occupied') $statusVal = 1;
        elseif ($status === 'reserved') $statusVal = 2;
        elseif ($status === 'paid') $statusVal = 3;

        $db = Database::getInstance();
        $branchId = $this->getCheckoutBranchId();
        $scope = $db->prepare("SELECT t.id FROM tables t INNER JOIN areas a ON a.id=t.area_id WHERE t.id=? AND t.is_active=1 AND a.branch_id=? AND a.status=1");
        $scope->execute([$tableId, $branchId]);
        if (!$scope->fetchColumn()) { echo json_encode(['success'=>false,'message'=>'Bàn không thuộc chi nhánh hoặc đã bị khóa.']); exit; }
        if ($statusVal !== 1) {
            $stmt = $db->prepare("UPDATE tables SET status = ?, active_cart_json = NULL WHERE id = ? AND area_id IN (SELECT id FROM areas WHERE branch_id = ?)");
            $stmtParams = [$statusVal, $tableId, $branchId];
        } else {
            $stmt = $db->prepare("UPDATE tables SET status = ? WHERE id = ? AND area_id IN (SELECT id FROM areas WHERE branch_id = ?)");
            $stmtParams = [$statusVal, $tableId, $branchId];
        }

        if ($stmt->execute($stmtParams)) {
            if ($statusVal === 0) {
                $stmtOld = $db->prepare("SELECT id FROM orders WHERE table_id = ? AND branch_id = ? AND order_status = 'serving'");
                $stmtOld->execute([$tableId, $branchId]);
                $oldIds = $stmtOld->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($oldIds)) {
                    $inQ = implode(',', array_map('intval', $oldIds));
                    $db->exec("DELETE FROM order_details WHERE order_id IN ({$inQ})");
                    $db->exec("DELETE FROM orders WHERE id IN ({$inQ})");
                }
            }
            echo json_encode(['success' => true, 'message' => 'Cập nhật trạng thái bàn thành công!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Không thể cập nhật trạng thái bàn!']);
        }
        exit;
    }

    // Lưu trạng thái bàn + giỏ hàng tạm xuống DB & đồng bộ đơn 'serving' sang trang Quản lý đơn hàng
    public function syncTableOrderState() {
        header('Content-Type: application/json');
        try {
            $data = json_decode(file_get_contents('php://input'), true);
            $tableId = (int)($data['table_id'] ?? 0);
            $status  = trim($data['status'] ?? 'occupied');
            $items   = $data['items'] ?? [];
            $shiftId = !empty($data['shift_id']) ? (int)$data['shift_id'] : null;
            $vatPct  = (float)($data['vat_percent'] ?? 8);

            if ($tableId <= 0) {
                echo json_encode(['success' => false, 'message' => 'ID bàn không hợp lệ']);
                exit;
            }

            $db = Database::getInstance();
            $branchId = $this->getCheckoutBranchId();
            $tableScope = $db->prepare("SELECT t.id FROM tables t INNER JOIN areas a ON a.id=t.area_id WHERE t.id=? AND t.is_active=1 AND a.status=1 AND a.branch_id=?");
            $tableScope->execute([$tableId, $branchId]);
            if (!$tableScope->fetchColumn()) { echo json_encode(['success'=>false,'message'=>'Bàn không thuộc chi nhánh hoặc đã bị khóa.']); exit; }
            $statusVal = ($status === 'paid') ? 3 : (($status === 'occupied') ? 1 : 0);
            $cartJson  = !empty($items) ? json_encode($items, JSON_UNESCAPED_UNICODE) : null;

            $stmt = $db->prepare("UPDATE tables SET status = ?, active_cart_json = ? WHERE id = ? AND area_id IN (SELECT id FROM areas WHERE branch_id = ?)");
            $stmt->execute([$statusVal, $cartJson, $tableId, $branchId]);

            $stmtOld = $db->prepare("SELECT id FROM orders WHERE table_id = ? AND branch_id = ? AND order_status = 'serving' LIMIT 1");
            $stmtOld->execute([$tableId, $branchId]);
            $existingServing = $stmtOld->fetch(PDO::FETCH_ASSOC);

            if (!empty($items) && $statusVal === 1) {
                $subTotal = 0;
                foreach ($items as $it) {
                    $subTotal += ((float)($it['price'] ?? 0)) * ((int)($it['qty'] ?? 1));
                }
                $finalAmt = round($subTotal * (1 + $vatPct / 100));
                $userId   = $_SESSION['user']['id'] ?? 1;

                if ($existingServing) {
                    $servingOrderId = (int)$existingServing['id'];
                    $db->prepare("UPDATE orders SET total_amount = ?, vat_percent = ?, final_amount = ?, net_amount = ? WHERE id = ? AND branch_id = ?")
                       ->execute([$subTotal, $vatPct, $finalAmt, $finalAmt, $servingOrderId, $branchId]);
                    $db->prepare("DELETE FROM order_details WHERE order_id = ?")->execute([$servingOrderId]);
                } else {
                    $orderCode = 'HD' . time();
                    $staffName = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['username'] ?? 'Thu ngân POS');
                    $auditJson = json_encode([
                        ['time' => date('H:i'), 'actor' => $staffName, 'action' => 'Mở bàn & gửi phiếu chế biến xuống bếp']
                    ], JSON_UNESCAPED_UNICODE);

                    $stmtIns = $db->prepare("INSERT INTO orders (branch_id, shift_id, table_id, order_type, order_code, user_id, total_amount, vat_percent, final_amount, net_amount, payment_method, order_status, audit_log)
                                             VALUES (?, ?, ?, 'dine_in', ?, ?, ?, ?, ?, ?, 'cash', 'serving', ?)");
                    $stmtIns->execute([$branchId, $shiftId, $tableId, $orderCode, $userId, $subTotal, $vatPct, $finalAmt, $finalAmt, $auditJson]);
                    $servingOrderId = (int)$db->lastInsertId();
                }

                $fallbackStmt = $db->query("SELECT id FROM products ORDER BY id ASC LIMIT 1");
                $fallbackPid  = $fallbackStmt ? (int)$fallbackStmt->fetchColumn() : 1;
                $stmtDet = $db->prepare("INSERT INTO order_details (order_id, product_id, quantity, options_json, item_note, unit_price, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)");

                foreach ($items as $it) {
                    $pid = (is_numeric($it['id'] ?? '') && (int)$it['id'] > 0) ? (int)$it['id'] : $fallbackPid;
                    $qty = max(1, (int)($it['qty'] ?? 1));
                    $pr  = (float)($it['price'] ?? 0);
                    $opts = json_encode([
                        'size'     => $it['size'] ?? '',
                        'sugar'    => $it['sugar'] ?? '',
                        'ice'      => $it['ice'] ?? '',
                        'toppings' => $it['toppings'] ?? []
                    ], JSON_UNESCAPED_UNICODE);
                    $stmtDet->execute([$servingOrderId, $pid, $qty, $opts, $it['note'] ?? '', $pr, $pr * $qty]);
                }
            } elseif ($existingServing && empty($items)) {
                $sid = (int)$existingServing['id'];
                $db->prepare("DELETE FROM order_details WHERE order_id = ?")->execute([$sid]);
                $db->prepare("DELETE FROM orders WHERE id = ? AND branch_id = ?")->execute([$sid, $branchId]);
            }

            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Lấy toàn bộ trạng thái bàn & giỏ hàng đang phục vụ từ DB khi load/quay lại trang POS
    public function getActiveTableStates() {
        header('Content-Type: application/json');
        try {
            $db = Database::getInstance();
            $branchId = $this->getCheckoutBranchId();
            $stmt = $db->prepare("SELECT t.id, t.status, t.active_cart_json FROM tables t INNER JOIN areas a ON a.id=t.area_id WHERE t.table_type = 'dine_in' AND t.is_active=1 AND a.status=1 AND a.branch_id = ?");
            $stmt->execute([$branchId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $result = [];
            foreach ($rows as $r) {
                $tid = (int)$r['id'];
                $st  = (int)$r['status'];
                $cart = !empty($r['active_cart_json']) ? json_decode($r['active_cart_json'], true) : [];
                $result[$tid] = [
                    'status' => $st,
                    'cart'   => is_array($cart) ? $cart : []
                ];
            }
            echo json_encode(['success' => true, 'tables' => $result]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function getReservations() {
        date_default_timezone_set('Asia/Ho_Chi_Minh');
        header('Content-Type: application/json');
        try {
            $db = Database::getInstance();
            $branchId = $this->getCheckoutBranchId();
            if ($branchId <= 0) throw new RuntimeException('Không xác định được chi nhánh hiện tại.');

            $stmtTables = $db->prepare("SELECT t.id as table_id, t.table_name, t.status as table_status, a.area_name
                                      FROM tables t
                                      INNER JOIN areas a ON t.area_id = a.id
                                      WHERE t.table_type = 'dine_in' AND t.is_active = 1 AND a.branch_id = ?
                                      ORDER BY t.id ASC");
            $stmtTables->execute([$branchId]);
            $tables = $stmtTables->fetchAll(PDO::FETCH_ASSOC);

            $stmtRes = $db->prepare("SELECT r.id as reservation_id, r.table_id, t.table_name, a.area_name,
                                          r.customer_id, r.customer_name, r.customer_phone, r.guest_count,
                                          DATE_FORMAT(r.reservation_time, '%Y-%m-%d %H:%i:%s') as reservation_time, 
                                          r.note, r.status,
                                          TIMESTAMPDIFF(MINUTE, NOW(), r.reservation_time) as mins_until
                                   FROM reservations r
                                   INNER JOIN tables t ON r.table_id = t.id
                                   LEFT JOIN areas a ON t.area_id = a.id
                                   WHERE r.status IN ('confirmed', 'pending') AND r.branch_id = ? AND a.branch_id = ?
                                   ORDER BY r.reservation_time ASC");
            $stmtRes->execute([$branchId, $branchId]);
            $allReservations = $stmtRes->fetchAll(PDO::FETCH_ASSOC);

            $resByTable = [];
            foreach ($allReservations as $r) {
                $tid = (int)$r['table_id'];
                if (!isset($resByTable[$tid])) $resByTable[$tid] = [];
                $resByTable[$tid][] = $r;
            }

            foreach ($tables as &$tbl) {
                $tid = (int)$tbl['table_id'];
                $tbl['upcoming_reservations'] = $resByTable[$tid] ?? [];
                $nextRes = $tbl['upcoming_reservations'][0] ?? null;

                if (!in_array((int)$tbl['table_status'], [1, 3], true)) {
                    if ($nextRes && (int)$nextRes['mins_until'] <= 60 && (int)$nextRes['mins_until'] >= -30) {
                        if ((int)$tbl['table_status'] !== 2) {
                            $db->prepare("UPDATE tables SET status = 2 WHERE id = ? AND area_id IN (SELECT id FROM areas WHERE branch_id = ?)")->execute([$tid, $branchId]);
                            $tbl['table_status'] = 2;
                        }
                    } else {
                        if ((int)$tbl['table_status'] === 2) {
                            $db->prepare("UPDATE tables SET status = 0 WHERE id = ? AND area_id IN (SELECT id FROM areas WHERE branch_id = ?)")->execute([$tid, $branchId]);
                            $tbl['table_status'] = 0;
                        }
                    }
                }
            }

            echo json_encode([
                'success' => true,
                'tables' => $tables,
                'reservations' => $allReservations
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function createReservation() {
        date_default_timezone_set('Asia/Ho_Chi_Minh');
        header('Content-Type: application/json');
        try {
            $input = json_decode(file_get_contents('php://input'), true);
            $tableId = (int)($input['table_id'] ?? 0);
            $customerName = trim($input['customer_name'] ?? '');
            $customerPhone = trim($input['customer_phone'] ?? '');
            $guestCount = max(1, (int)($input['guest_count'] ?? 1));
            $reservationTime = trim($input['reservation_time'] ?? '');
            $note = trim($input['note'] ?? '');

            if ($tableId <= 0 || $customerName === '' || $customerPhone === '' || $reservationTime === '') {
                echo json_encode(['success' => false, 'message' => 'Vui lòng nhập đầy đủ thông tin đặt bàn!']);
                exit;
            }

            $db = Database::getInstance();
            $branchId = $this->getCheckoutBranchId();
            $tableBranch = $db->prepare("SELECT t.id FROM tables t INNER JOIN areas a ON a.id = t.area_id WHERE t.id = ? AND t.is_active = 1 AND a.status = 1 AND a.branch_id = ? LIMIT 1");
            $tableBranch->execute([$tableId, $branchId]);
            if (!$tableBranch->fetchColumn()) {
                echo json_encode(['success' => false, 'message' => 'Bàn không thuộc chi nhánh đang thao tác.']);
                exit;
            }

            $stmtDupPhone = $db->prepare("SELECT r.id, r.reservation_time, t.table_name 
                                          FROM reservations r
                                          LEFT JOIN tables t ON r.table_id = t.id
                                          INNER JOIN areas a ON a.id = t.area_id
                                          WHERE r.customer_phone = ? AND r.branch_id = ? AND a.branch_id = ?
                                            AND r.status IN ('confirmed', 'pending')
                                            AND r.reservation_time >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
                                          LIMIT 1");
            $stmtDupPhone->execute([$customerPhone, $branchId, $branchId]);
            $existingPhoneRes = $stmtDupPhone->fetch(PDO::FETCH_ASSOC);

            if ($existingPhoneRes) {
                $tName = $existingPhoneRes['table_name'] ?: ('Bàn ' . $tableId);
                $tTime = date('H:i d/m', strtotime($existingPhoneRes['reservation_time']));
                echo json_encode([
                    'success' => false,
                    'message' => "SĐT {$customerPhone} đã có lịch đặt tại {$tName} lúc {$tTime}. Không thể đặt trùng nhiều bàn cùng lúc!"
                ]);
                exit;
            }

            $stmtConflict = $db->prepare("SELECT customer_name, reservation_time 
                                          FROM reservations 
                                          WHERE table_id = ? AND branch_id = ?
                                            AND status IN ('confirmed', 'pending')
                                            AND ABS(TIMESTAMPDIFF(MINUTE, reservation_time, ?)) < 90
                                          LIMIT 1");
            $stmtConflict->execute([$tableId, $branchId, $reservationTime]);
            $conflict = $stmtConflict->fetch(PDO::FETCH_ASSOC);

            if ($conflict) {
                $cTime = date('H:i d/m', strtotime($conflict['reservation_time']));
                echo json_encode([
                    'success' => false,
                    'message' => "Bàn này đã có khách [{$conflict['customer_name']}] đặt lúc {$cTime}. Vui lòng chọn giờ cách tối thiểu 90 phút!"
                ]);
                exit;
            }

            $stmtCus = $db->prepare("SELECT id FROM customers WHERE phone = ? LIMIT 1");
            $stmtCus->execute([$customerPhone]);
            $customerId = $stmtCus->fetchColumn() ?: null;

            $stmt = $db->prepare("INSERT INTO reservations (branch_id, table_id, customer_id, customer_name, customer_phone, guest_count, reservation_time, note, status) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'confirmed')");
            $stmt->execute([$branchId, $tableId, $customerId, $customerName, $customerPhone, $guestCount, $reservationTime, $note]);
            $newResId = $db->lastInsertId();

            echo json_encode([
                'success' => true,
                'reservation_id' => $newResId,
                'message' => 'Đã tạo lịch đặt bàn thành công!'
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function checkShiftTimeout() {
        date_default_timezone_set('Asia/Ho_Chi_Minh');
        header('Content-Type: application/json');
        $shiftType = trim($_GET['shift_type'] ?? '');

        if (empty($shiftType)) {
            echo json_encode(['timeout' => false]);
            exit;
        }

        $currentHour = (int)date('H');
        $currentMinute = (int)date('i');
        $totalMinutes = $currentHour * 60 + $currentMinute;

        $isTimeout = false;
        if ($shiftType === 'morning' && $totalMinutes >= 870) {
            $isTimeout = true;
        } elseif ($shiftType === 'afternoon' && $totalMinutes >= 1350) {
            $isTimeout = true;
        } elseif ($shiftType === 'night' && ($totalMinutes >= 390 && $totalMinutes < 1320)) {
            $isTimeout = true;
        }

        echo json_encode([
            'timeout' => $isTimeout,
            'message' => $isTimeout ? 'Đã quá 30 phút so với giờ kết thúc ca làm việc! Vui lòng thực hiện KẾT CA trước khi tiếp tục bán hàng.' : ''
        ]);
        exit;
    }
}