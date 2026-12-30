<?php
// app/Controllers/CustomerController.php

class CustomerController extends Controller {
    public function __construct() {
        date_default_timezone_set('Asia/Ho_Chi_Minh');
    }


    private function isAdminRole() {
        $role = strtolower(trim($_SESSION['user']['role'] ?? 'admin'));
        return ($role === 'admin' || $role === 'quản trị viên');
    }

    public function index() {
        $this->view('customer/index', [
            'isAdmin' => $this->isAdminRole(), 'canAdjust' => in_array($this->getCurrentRole(),['admin','manager'],true)
        ]);
    }

    // API 1: Lấy thống kê KPI (Tổng TV, Khách mới tháng này, VIP/Diamond, Tỷ lệ quay lại) + Danh sách
    public function getCustomers() {
        header('Content-Type: application/json');
        try {
            $keyword = trim($_GET['q'] ?? '');
            $rank    = trim($_GET['rank'] ?? 'ALL');
            $sort    = trim($_GET['sort'] ?? 'spend_desc');

            echo json_encode($this->model('CustomerModel')->getCustomers($keyword, $rank, $sort));
        } catch (Exception $e) {
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }

    // API 2: Xem chi tiết 1 khách hàng (Hợp nhất lịch sử điểm mới + cũ, Top món tủ & Quà đã đổi)
    public function getCustomerDetail() {
        header('Content-Type: application/json');
        try {
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'ID khách hàng không hợp lệ!']);
                exit;
            }

            echo json_encode($this->model('CustomerModel')->getCustomerDetail($id));
        } catch (Exception $e) {
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }
    // API 3: Tạo mới hoặc Cập nhật thông tin hội viên (Dùng chung cho cả CRM & POS)
    public function saveCustomer() {
        header('Content-Type: application/json');
        $data = json_decode(file_get_contents('php://input'), true);

        $id       = (int)($data['id'] ?? 0);
        $name     = trim($data['customer_name'] ?? '');
        $phone    = preg_replace('/\s+/', '', trim($data['phone'] ?? ''));
        $email    = trim($data['email'] ?? '');
        $birthday = trim($data['birthday'] ?? ($data['dob'] ?? ''));
        $address  = trim($data['address'] ?? '');
        $rank     = $this->isAdminRole() ? trim($data['member_rank'] ?? '') : '';
        if ($rank !== '' && !in_array($rank,['Bronze','Silver','Gold','Diamond','VIP'],true)) $this->jsonResponse(['success'=>false,'message'=>'Hạng hội viên không hợp lệ.'],422);

        if ($name === '' || $phone === '') {
            echo json_encode(['success' => false, 'message' => 'Vui lòng nhập đầy đủ họ tên và số điện thoại!']);
            exit;
        }
        if (!preg_match('/^[0-9]{10}$/D', $phone)) {
            $this->jsonResponse(['success'=>false,'message'=>'Số điện thoại phải gồm đúng 10 chữ số.'],422);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Định dạng Email không hợp lệ (ví dụ: ten@gmail.com)!']);
            exit;
        }   

        try {
            $db = Database::getInstance();

            if ($id > 0) {
                $chk = $db->prepare("SELECT id FROM customers WHERE phone = ? AND id != ?");
                $chk->execute([$phone, $id]);
                if ($chk->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'Số điện thoại này đã thuộc về hội viên khác!']);
                    exit;
                }

                $sql = "UPDATE customers SET customer_name = ?, phone = ?, email = ?, birthday = ?, address = ?"
                     . ($rank !== '' ? ", member_rank = ?" : "")
                     . " WHERE id = ?";
                $params = [$name, $phone, $email ?: null, $birthday ?: null, $address ?: null];
                if ($rank !== '') $params[] = $rank;
                $params[] = $id;

                $db->prepare($sql)->execute($params);
                echo json_encode(['success' => true, 'message' => 'Cập nhật hồ sơ hội viên thành công!']);
            } else {
                $chk = $db->prepare("SELECT id FROM customers WHERE phone = ?");
                $chk->execute([$phone]);
                if ($chk->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'Số điện thoại này đã tồn tại trên hệ thống!']);
                    exit;
                }

                $stmt = $db->prepare("INSERT INTO customers (customer_name, phone, email, birthday, address, member_rank, total_points, lifetime_spend, created_at) 
                                      VALUES (?, ?, ?, ?, ?, ?, 0, 0, NOW())");
                $stmt->execute([$name, $phone, $email ?: null, $birthday ?: null, $address ?: null, $rank ?: 'Bronze']);
                $newId = $db->lastInsertId();

                echo json_encode([
                    'success'  => true,
                    'message'  => 'Đăng ký hội viên mới thành công!',
                    'customer' => [
                        'id'             => $newId,
                        'customer_name'  => $name,
                        'phone'          => $phone,
                        'birthday'       => $birthday ?: null,
                        'dob'            => $birthday ?: null,
                        'member_rank'    => $rank ?: 'Bronze',
                        'total_points'   => 0,
                        'lifetime_spend' => 0
                    ]
                ]);
            }
        } catch (Exception $e) {
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }

    // API 4: Cộng / Trừ điểm thủ công (Khóa quyền Cashier, cho phép lý do mặc định)
    public function adjustPoints() {
        $this->requireRole(['admin', 'manager'], true);
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);
        $customerId = (int)($data['customer_id'] ?? 0);
        $delta      = (int)($data['points_delta'] ?? 0);
        $reason     = trim($data['reason'] ?? '');

        if ($customerId <= 0 || $delta === 0) {
            echo json_encode(['success' => false, 'message' => 'Vui lòng nhập số điểm điều chỉnh khác 0!']);
            exit;
        }
        if ($reason === '') {
            $reason = $delta > 0 ? 'Cộng điểm thủ công bởi Quản trị viên' : 'Trừ điểm thủ công bởi Quản trị viên';
        }

        try {
            $db = Database::getInstance();
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT total_points FROM customers WHERE id = ? FOR UPDATE");
            $stmt->execute([$customerId]);
            $cust = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$cust) {
                $db->rollBack();
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy hội viên!']);
                exit;
            }

            $currentPts = (int)$cust['total_points'];
            $newPts     = max(0, $currentPts + $delta);
            $actualDiff = $newPts - $currentPts;

            $db->prepare("UPDATE customers SET total_points = ? WHERE id = ?")->execute([$newPts, $customerId]);

            $staffName = $_SESSION['user']['full_name'] ?? 'Admin CRM';
            $logStmt = $db->prepare("INSERT INTO point_transactions (customer_id, type, points_change, balance_after, description, created_by, created_at)
                                     VALUES (?, 'adjust', ?, ?, ?, ?, NOW())");
            $logStmt->execute([$customerId, $actualDiff, $newPts, $reason, $staffName]);

            $db->commit();
            echo json_encode([
                'success'    => true,
                'new_points' => $newPts,
                'message'    => ($actualDiff > 0 ? "Đã cộng +{$actualDiff} điểm" : "Đã trừ {$actualDiff} điểm") . " thành công!"
            ]);
        } catch (Exception $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }

    // API 5: Xuất Excel (.xlsx) - Chỉ Admin
    public function exportExcel() {
        if (!$this->isAdminRole()) {
            http_response_code(403);
            echo "Bạn không có quyền xuất dữ liệu khách hàng!";
            exit;
        }

        $db = Database::getInstance();
        $stmt = $db->query("SELECT c.id, c.customer_name, c.phone, c.member_rank, c.total_points, c.lifetime_spend, c.birthday, c.address,
                            COUNT(o.id) AS total_orders, MAX(o.created_at) AS last_visit
                            FROM customers c
                            LEFT JOIN orders o ON o.customer_id = c.id AND o.order_status = 'completed'
                            GROUP BY c.id
                            ORDER BY c.lifetime_spend DESC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        require_once APP_PATH.'/Helpers/ReportExport.php';
        $headers=['ID', 'Họ Tên Hội Viên', 'Số Điện Thoại', 'Hạng Thẻ', 'Điểm Tiêu Dùng', 'Tổng Chi Tiêu (VNĐ)', 'Số Đơn Hàng', 'Ngày Sinh', 'Địa Chỉ', 'Ghé Quán Gần Nhất'];
        $records=[];

        foreach ($rows as $r) {
            $records[]=[
                $r['id'],
                $r['customer_name'],
                $r['phone'],
                $r['member_rank'],
                $r['total_points'],
                $r['lifetime_spend'],
                $r['total_orders'],
                $r['birthday'] ?: '',
                $r['address'] ?: '',
                $r['last_visit'] ?: ''
            ];
        }
                ReportExport::send('Danh_Sach_Hoi_Vien','Danh sách hội viên toàn chuỗi',$headers,$records,[0,4,5,6]);
        exit;
    }

    // API 6: Lấy danh sách Kho Quà Đổi Điểm
    public function getRewards() {
        header('Content-Type: application/json');
        try {
            $db = Database::getInstance();
            $stmt = $db->query("SELECT * FROM rewards ORDER BY FIELD(min_rank, 'Bronze','Silver','Gold','Diamond','VIP'), points_required ASC");
            echo json_encode(['success' => true, 'rewards' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } catch (Exception $e) {
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }

    // API 7: Thêm / Sửa phần quà đổi điểm
    public function saveReward() {
        $this->requireRole(['admin', 'manager'], true);
        header('Content-Type: application/json');
        $data = json_decode(file_get_contents('php://input'), true);

        $id       = (int)($data['id'] ?? 0);
        $name     = trim($data['reward_name'] ?? '');
        $points   = (int)($data['points_required'] ?? 0);
        $minRank  = trim($data['min_rank'] ?? 'Bronze');
        $stock    = (int)($data['stock'] ?? 999);
        $desc     = trim($data['description'] ?? '');
        $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

        if ($name === '' || $points <= 0) {
            echo json_encode(['success' => false, 'message' => 'Tên phần quà và số điểm đổi phải hợp lệ!']);
            exit;
        }

        try {
            $db = Database::getInstance();
            if ($id > 0) {
                $stmt = $db->prepare("UPDATE rewards SET reward_name = ?, points_required = ?, min_rank = ?, stock = ?, description = ?, status = ? WHERE id = ?");
                $stmt->execute([$name, $points, $minRank, $stock, $desc, $isActive, $id]);
                echo json_encode(['success' => true, 'message' => 'Đã cập nhật cấu hình quà đổi điểm!']);
            } else {
                $stmt = $db->prepare("INSERT INTO rewards (reward_name, points_required, min_rank, stock, description, status) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $points, $minRank, $stock, $desc, $isActive]);
                echo json_encode(['success' => true, 'message' => 'Đã thêm quà mới vào kho POS!']);
            }
        } catch (Exception $e) {
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }

    // API 8: Xóa phần quà đổi điểm
    public function deleteReward() {
        $this->requireRole(['admin', 'manager'], true);
        header('Content-Type: application/json');
        $data = json_decode(file_get_contents('php://input'), true);
        $id = (int)($data['id'] ?? 0);

        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'ID quà không hợp lệ!']);
            exit;
        }

        try {
            $db = Database::getInstance();
            $db->prepare("DELETE FROM rewards WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Đã xóa quà khỏi danh mục!']);
        } catch (Exception $e) {
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }

    // API 9: Lấy cấu hình Chính sách hạng thẻ
    public function getLoyaltySettings() {
        header('Content-Type: application/json');
        try {
            $db = Database::getInstance();
            $stmt = $db->query("SELECT * FROM loyalty_settings WHERE id = 1");
            echo json_encode(['success' => true, 'settings' => $stmt->fetch(PDO::FETCH_ASSOC)]);
        } catch (Exception $e) {
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }

    // API 10: Lưu cấu hình Chính sách hạng thẻ (Chỉ Admin)
    public function saveLoyaltySettings() {
        $this->requireRole(['admin'], true);
        header('Content-Type: application/json');
        if (!$this->isAdminRole()) {
            echo json_encode(['success' => false, 'message' => 'Chỉ Quản trị viên mới được chỉnh sửa chính sách hạng thẻ!']);
            exit;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE loyalty_settings SET 
                vnd_per_point_earn = ?, vnd_per_point_redeem = ?,
                silver_min_spend = ?, gold_min_spend = ?, diamond_min_spend = ?, vip_min_spend = ?,
                bronze_discount = ?, silver_discount = ?, gold_discount = ?, diamond_discount = ?, vip_discount = ?,
                bronze_multiplier = ?, silver_multiplier = ?, gold_multiplier = ?, diamond_multiplier = ?, vip_multiplier = ?
                WHERE id = 1");
            $stmt->execute([
                max(1000, (int)($data['vnd_per_point_earn'] ?? 10000)),
                max(10, (int)($data['vnd_per_point_redeem'] ?? 100)),
                max(0, (int)($data['silver_min_spend'] ?? 1000000)),
                max(0, (int)($data['gold_min_spend'] ?? 3000000)),
                max(0, (int)($data['diamond_min_spend'] ?? 6000000)),
                max(0, (int)($data['vip_min_spend'] ?? 10000000)),
                max(0, (float)($data['bronze_discount'] ?? 0)),
                max(0, (float)($data['silver_discount'] ?? 0)),
                max(0, (float)($data['gold_discount'] ?? 5)),
                max(0, (float)($data['diamond_discount'] ?? 10)),
                max(0, (float)($data['vip_discount'] ?? 15)),
                max(1, (float)($data['bronze_multiplier'] ?? 1.0)),
                max(1, (float)($data['silver_multiplier'] ?? 1.2)),
                max(1, (float)($data['gold_multiplier'] ?? 1.5)),
                max(1, (float)($data['diamond_multiplier'] ?? 2.0)),
                max(1, (float)($data['vip_multiplier'] ?? 2.5))
            ]);
            echo json_encode(['success' => true, 'message' => 'Đã cập nhật chính sách hạng thẻ & quy đổi điểm!']);
        } catch (Exception $e) {
            error_log('[Hội viên] '.$e->getMessage()); echo json_encode(['success' => false, 'message' => 'Chưa thể thực hiện thao tác. Vui lòng thử lại.']);
        }
        exit;
    }
    // API 11: Gửi Email chúc mừng sinh nhật chuẩn SaaS hiện đại, Responsive 100% & Tương thích hoàn hảo Light/Dark Mode
    public function sendBirthdayEmail() {
        header('Content-Type: application/json');
        $data = json_decode(file_get_contents('php://input'), true);
        $id = (int)($data['customer_id'] ?? 0);

        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'ID hội viên không hợp lệ!']);
            exit;
        }

        $smtpUser = SMTP_USER;
        $smtpPass = SMTP_PASS;
        $shopName = SMTP_FROM_NAME;

        if ($smtpUser === '' || $smtpPass === '') {
            $this->jsonResponse(['success' => false, 'message' => 'Chưa cấu hình thông tin gửi email. Vui lòng liên hệ quản trị viên.'], 503);
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT customer_name, email, phone, member_rank, total_points FROM customers WHERE id = ?");
            $stmt->execute([$id]);
            $cust = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$cust || empty($cust['email']) || !filter_var($cust['email'], FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['success' => false, 'message' => 'Hội viên chưa có địa chỉ Email hợp lệ!']);
                exit;
            }

            $toEmail = $cust['email'];
            $toName  = htmlspecialchars($cust['customer_name'], ENT_QUOTES, 'UTF-8');
            $phone   = htmlspecialchars($cust['phone'] ?? '', ENT_QUOTES, 'UTF-8');
            $rank    = htmlspecialchars($cust['member_rank'] ?: 'Bronze', ENT_QUOTES, 'UTF-8');
            $pts     = number_format((int)$cust['total_points']);
            $month   = date('m/Y');

            $subject = "🎂 Chúc Mừng Sinh Nhật {$cust['customer_name']} - Đặc Quyền Hội Viên {$rank}";
            $htmlBody = "
            <!DOCTYPE html>
            <html lang='vi'>
            <head>
                <meta charset='UTF-8'>
                <meta name='viewport' content='width=device-width, initial-scale=1.0'>
                <meta name='color-scheme' content='light dark'>
                <meta name='supported-color-schemes' content='light dark'>
            </head>
            <body style='margin:0; padding:0; background-color:#f1f5f9; font-family:-apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing:antialiased;'>
                <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0' style='background-color:#f1f5f9; padding:20px 10px;'>
                    <tr>
                        <td align='center'>
                            <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0' style='max-width:580px; background-color:#ffffff; border-radius:20px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 10px 25px rgba(15,23,42,0.06);'>
                                
                                <!-- Top Brand Bar (Chống rớt dòng trên mobile) -->
                                <tr>
                                    <td style='background-color:#0f172a; padding:16px 20px; border-bottom:1px solid #1e293b;'>
                                        <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0'>
                                            <tr>
                                                <td align='left' style='vertical-align:middle; white-space:nowrap;'>
                                                    <span style='display:inline-block; background-color:#2563eb; color:#ffffff; font-weight:800; font-size:11px; padding:5px 9px; border-radius:7px; letter-spacing:0.4px; white-space:nowrap;'>SMART F&amp;B</span>
                                                    <span style='color:#94a3b8; font-size:11px; font-weight:600; margin-left:6px; white-space:nowrap;'>LOYALTY</span>
                                                </td>
                                                <td align='right' style='vertical-align:middle; white-space:nowrap;'>
                                                    <span style='display:inline-block; background-color:#1e293b; color:#fbbf24; border:1px solid #334155; font-size:11px; font-weight:700; padding:4px 11px; border-radius:999px; letter-spacing:0.4px; white-space:nowrap;'>HẠNG {$rank}</span>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                <!-- Hero Greeting -->
                                <tr>
                                    <td style='padding:28px 22px 12px 22px; background-color:#ffffff;'>
                                        <div style='display:inline-block; background-color:#eff6ff; color:#1d4ed8; font-size:11px; font-weight:700; padding:5px 12px; border-radius:999px; letter-spacing:0.5px; margin-bottom:12px; white-space:nowrap;'>
                                            HAPPY BIRTHDAY • THÁNG {$month}
                                        </div>
                                        <h1 style='margin:0 0 10px 0; font-size:24px; line-height:1.3; font-weight:800; color:#0f172a; letter-spacing:-0.4px;'>
                                            Chúc mừng sinh nhật, {$toName}! 🎂
                                        </h1>
                                        <p style='margin:0; font-size:14.5px; line-height:1.65; color:#475569;'>
                                            Nhân dịp bước sang tuổi mới, <strong style='color:#0f172a;'>{$shopName}</strong> kính chúc bạn thật nhiều sức khỏe, niềm vui và những khoảnh khắc trọn vẹn bên người thân yêu.
                                        </p>
                                    </td>
                                </tr>

                                <!-- SaaS Member Stats Strip -->
                                <tr>
                                    <td style='padding:14px 22px; background-color:#ffffff;'>
                                        <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0' style='background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:14px;'>
                                            <tr>
                                                <td width='50%' style='padding:13px 14px; border-right:1px solid #e2e8f0; vertical-align:top;'>
                                                    <div style='font-size:10.5px; font-weight:600; color:#64748b; text-transform:uppercase; letter-spacing:0.4px;'>Hạng Thẻ</div>
                                                    <div style='font-size:15px; font-weight:800; color:#0f172a; margin-top:4px; white-space:nowrap;'>{$rank} Member</div>
                                                </td>
                                                <td width='50%' style='padding:13px 14px; vertical-align:top;'>
                                                    <div style='font-size:10.5px; font-weight:600; color:#64748b; text-transform:uppercase; letter-spacing:0.4px;'>Điểm Tích Lũy</div>
                                                    <div style='font-size:15px; font-weight:800; color:#2563eb; margin-top:4px; white-space:nowrap;'>{$pts} điểm</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                <!-- Birthday Privilege Card -->
                                <tr>
                                    <td style='padding:6px 22px 22px 22px; background-color:#ffffff;'>
                                        <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0' style='background-color:#fffbeb; border:1.5px solid #f59e0b; border-radius:16px;'>
                                            <tr>
                                                <td style='padding:20px 16px; text-align:center;'>
                                                    <div style='font-size:10.5px; font-weight:800; color:#b45309; letter-spacing:1px; text-transform:uppercase;'>
                                                        🎁 ĐẶC QUYỀN SINH NHẬT DÀNH RIÊNG CHO BẠN
                                                    </div>
                                                    <div style='font-size:17.5px; font-weight:800; color:#0f172a; margin:10px 0 8px 0; line-height:1.4;'>
                                                        Tặng 01 Thức Uống Bất Kỳ<br>
                                                        <span style='color:#d97706;'>+ Nhân đôi điểm tích lũy</span>
                                                    </div>
                                                    <div style='display:inline-block; background-color:#ffffff; border:1px dashed #d97706; border-radius:10px; padding:7px 14px; margin:6px 0 10px 0; white-space:nowrap;'>
                                                        <span style='font-size:11.5px; color:#64748b;'>Mã định danh: </span>
                                                        <strong style='font-size:13.5px; color:#0f172a; letter-spacing:0.5px;'>{$phone}</strong>
                                                    </div>
                                                    <p style='margin:0; font-size:12px; line-height:1.5; color:#78350f;'>
                                                        Đọc số điện thoại cho thu ngân khi thanh toán để nhận quà trong suốt tháng sinh nhật.
                                                    </p>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                <!-- Footer -->
                                <tr>
                                    <td style='padding:18px 22px 24px 22px; background-color:#f8fafc; border-top:1px solid #e2e8f0;'>
                                        <p style='margin:0 0 6px 0; font-size:13px; color:#334155;'>
                                            Hẹn sớm được đón tiếp bạn tại quán,<br>
                                            <strong style='color:#0f172a;'>Đội ngũ {$shopName}</strong>
                                        </p>
                                        <p style='margin:10px 0 0 0; font-size:11px; color:#94a3b8;'>
                                            Email tự động từ hệ thống chăm sóc hội viên Smart F&amp;B POS.
                                        </p>
                                    </td>
                                </tr>

                            </table>
                        </td>
                    </tr>
                </table>
            </body>
            </html>";

            $sent = $this->sendSmtpMail($smtpUser, str_replace(' ', '', $smtpPass), $shopName, $toEmail, $subject, $htmlBody);
            if ($sent === true) {
                echo json_encode(['success' => true, 'message' => "Đã gửi thư chúc mừng sinh nhật tới {$toEmail}!"]);
            } else {
                error_log('Birthday email SMTP failure: ' . $sent);
                echo json_encode(['success' => false, 'message' => 'Không thể gửi email lúc này. Vui lòng kiểm tra cấu hình SMTP.']);
            }
        } catch (Throwable $e) {
            error_log('Birthday email processing failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Không thể xử lý gửi email lúc này. Vui lòng thử lại sau.']);
        }
        exit;
    }
    private function sendSmtpMail($user, $pass, $fromName, $to, $subject, $html) {
        $user = trim((string)$user);
        $to = trim((string)$to);
        $pass = str_replace(' ', '', (string)$pass);
        $fromName = trim(str_replace(["\r", "\n"], '', (string)$fromName));
        $subject = trim(str_replace(["\r", "\n"], ' ', (string)$subject));

        if (!filter_var($user, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL) || $pass === '') {
            return 'Cấu hình SMTP hoặc email người nhận không hợp lệ.';
        }

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client('ssl://smtp.gmail.com:465', $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            return 'Không kết nối được Gmail SMTP (' . $errstr . ').';
        }
        stream_set_timeout($socket, 15);

        $readResponse = function () use ($socket) {
            $response = '';
            while (($line = fgets($socket, 515)) !== false) {
                $response .= $line;
                if (preg_match('/^\d{3} /', $line)) return $response;
            }
            $meta = stream_get_meta_data($socket);
            if (!empty($meta['timed_out'])) throw new RuntimeException('SMTP response timeout.');
            throw new RuntimeException('SMTP connection closed before a complete response.');
        };
        $sendCommand = function ($command, $expectedCodes) use ($socket, $readResponse) {
            $written = fwrite($socket, $command . "\r\n");
            if ($written === false || $written !== strlen($command . "\r\n")) return false;
            $response = $readResponse();
            if (preg_match('/^(\d{3})/m', $response, $match)) {
                return in_array((int)$match[1], (array)$expectedCodes, true) ? $response : false;
            }
            return false;
        };

        try {
            if (!preg_match('/^220\b/', $readResponse())) throw new RuntimeException('SMTP greeting failed.');
            if ($sendCommand('EHLO localhost', [250]) === false) throw new RuntimeException('SMTP EHLO failed.');
            if ($sendCommand('AUTH LOGIN', [334]) === false) throw new RuntimeException('SMTP AUTH failed.');
            if ($sendCommand(base64_encode($user), [334]) === false) throw new RuntimeException('SMTP username rejected.');
            if ($sendCommand(base64_encode($pass), [235]) === false) throw new RuntimeException('Gmail rejected the App Password.');
            if ($sendCommand('MAIL FROM:<' . $user . '>', [250]) === false) throw new RuntimeException('SMTP sender rejected.');
            if ($sendCommand('RCPT TO:<' . $to . '>', [250, 251]) === false) throw new RuntimeException('SMTP recipient rejected.');
            if ($sendCommand('DATA', [354]) === false) throw new RuntimeException('SMTP DATA command rejected.');

            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $encodedFrom = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
            $messageId = '<' . bin2hex(random_bytes(12)) . '@gmail.com>';
            $headers = [
                'Date: ' . date('r'),
                'Message-ID: ' . $messageId,
                'From: ' . $encodedFrom . ' <' . $user . '>',
                'To: <' . $to . '>',
                'Subject: ' . $encodedSubject,
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];
            $body = implode("\r\n", $headers) . "\r\n\r\n" . str_replace(["\r\n", "\r"], "\n", (string)$html);
            $body = str_replace(["\r\n", "\r"], "\n", $body);
            $body = preg_replace('/(?m)^\./', '..', $body);
            $body = str_replace("\n", "\r\n", $body);
            $wireMessage = $body . "\r\n.\r\n";
            $offset = 0;
            $wireLength = strlen($wireMessage);
            while ($offset < $wireLength) {
                $written = fwrite($socket, substr($wireMessage, $offset));
                if ($written === false || $written === 0) throw new RuntimeException('Could not send complete message body.');
                $offset += $written;
            }
            $finalResponse = $readResponse();
            if (!preg_match('/^250\b/', $finalResponse)) throw new RuntimeException('SMTP server rejected message.');
            $sendCommand('QUIT', [221]);
            fclose($socket);
            return true;
        } catch (Throwable $error) {
            @fwrite($socket, "QUIT\r\n");
            fclose($socket);
            error_log('SMTP send failed: ' . $error->getMessage());
            return 'Gửi email thất bại. Kiểm tra Gmail App Password và cấu hình SMTP.';
        }
    }

}