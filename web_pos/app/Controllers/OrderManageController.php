<?php
// app/Controllers/OrderManageController.php
// Controller điều phối giao diện Quản lý đơn hàng và cung cấp API xử lý bất đồng bộ

class OrderManageController extends Controller {
    private $orderManageModel;
    private $reservationModel;

    public function __construct() {
        date_default_timezone_set('Asia/Ho_Chi_Minh');
        $this->orderManageModel = $this->model('OrderManageModel');
        $this->reservationModel = $this->model('ReservationModel');
    }

    // Hiển thị trang khung Quản lý đơn hàng (Dữ liệu bảng sẽ được tải qua AJAX)
    public function index() {
        $role = strtolower($_SESSION['user']['role'] ?? 'cashier');
        $this->view('order_manage/index', [
            'isAdmin' => in_array($role, ['admin', 'manager'], true),
            'currentRole' => $role
        ]);
    }

    // API lịch sử đặt bàn, bao gồm lịch đã hủy và lý do hủy.
    public function getReservations() {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $branchId = $this->getActiveBranchId();
            $rows = $this->reservationModel->getHistoryByBranch($branchId, 300);
            echo json_encode(['success' => true, 'reservations' => $rows, 'branch_id' => $branchId], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể tải lịch sử đặt bàn.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    // API trả về danh sách đơn hàng, phân trang và 4 thẻ KPI theo bộ lọc
    public function getOrders() {
        header('Content-Type: application/json');
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 15;
        $offset = ($page - 1) * $limit;

        $filters = [
            'keyword'     => $_GET['keyword'] ?? '',
            'date_preset' => $_GET['date_preset'] ?? 'today',
            'date_from'   => $_GET['date_from'] ?? '',
            'date_to'     => $_GET['date_to'] ?? '',
            'channel'     => $_GET['channel'] ?? 'ALL',
            'status'      => $_GET['status'] ?? 'ALL',
            'payment'     => $_GET['payment'] ?? 'ALL',
            'branch_id'   => $this->getActiveBranchId()
        ];

        $result     = $this->orderManageModel->getOrdersWithStats($filters, $limit, $offset);
        $totalPages = max(1, (int)ceil($result['total_records'] / $limit));

        echo json_encode([
            'success'       => true,
            'orders'        => $result['orders'],
            'kpi'           => $result['kpi'],
            'current_page'  => $page,
            'total_pages'   => $totalPages,
            'total_records' => $result['total_records']
        ]);
        exit;
    }

    // API trả về thông tin chi tiết 1 hóa đơn cho Modal xem chi tiết & in bill
    public function getOrderDetail() {
        header('Content-Type: application/json');
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Mã định danh hóa đơn không hợp lệ.']);
            exit;
        }

        $order = $this->orderManageModel->getOrderDetail($id, $this->getActiveBranchId());
        if ($order) {
            echo json_encode(['success' => true, 'order' => $order]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy thông tin hóa đơn yêu cầu.']);
        }
        exit;
    }

    // API xử lý Hủy hóa đơn / Hoàn tiền (Kiểm tra phân quyền Quản trị viên)
    public function cancelOrder() {
        header('Content-Type: application/json');
        $role = $_SESSION['user']['role'] ?? 'admin';
        if (!in_array(strtolower($role), ['admin', 'manager'], true)) {
            echo json_encode([
                'success' => false,
                'message' => 'Tài khoản của bạn không có quyền thực hiện nghiệp vụ Hủy đơn / Hoàn tiền.'
            ]);
            exit;
        }

        $input   = json_decode(file_get_contents('php://input'), true);
        $orderId = (int)($input['order_id'] ?? 0);
        $reason  = trim($input['reason'] ?? '');

        if ($orderId <= 0 || $reason === '') {
            echo json_encode([
                'success' => false,
                'message' => 'Vui lòng nhập đầy đủ lý do hủy hóa đơn để lưu vết đối soát.'
            ]);
            exit;
        }

        $actorName = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['username'] ?? 'Quản trị viên');
        $res = $this->orderManageModel->cancelAndRefundOrder($orderId, $reason, $actorName, $this->getActiveBranchId());
        echo json_encode($res);
        exit;
    }

    // Cashier chỉ gửi yêu cầu hủy, không được trực tiếp hoàn tiền.
    public function requestCancel() {
        header('Content-Type: application/json; charset=utf-8');
        if ($this->getCurrentRole() !== 'cashier') {
            $this->jsonResponse(['success' => false, 'message' => 'Chỉ Thu ngân gửi yêu cầu hủy; Admin/Manager thực hiện hủy trực tiếp.'], 403);
        }
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $orderId = (int)($input['order_id'] ?? 0);
        $reason = trim($input['reason'] ?? '');
        if ($orderId <= 0 || $reason === '') $this->jsonResponse(['success' => false, 'message' => 'Vui lòng nhập lý do hủy đơn.'], 422);
        $branchId = $this->getActiveBranchId();
        try {
            $db = Database::getInstance();
            $db->beginTransaction();
            $q = $db->prepare("SELECT id, order_code, order_status, created_at FROM orders WHERE id = ? AND branch_id = ? LIMIT 1 FOR UPDATE");
            $q->execute([$orderId, $branchId]);
            $order = $q->fetch(PDO::FETCH_ASSOC);
            if (!$order) { $db->rollBack(); $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy đơn trong chi nhánh được phân công.'], 404); }
            if (!$order['created_at'] || strtotime($order['created_at']) < time() - 86400) { $db->rollBack(); $this->jsonResponse(['success' => false, 'message' => 'Đơn hàng đã quá 24 giờ, không thể yêu cầu hủy.'], 422); }
            if (!in_array($order['order_status'], ['completed','serving','pending','preparing'], true)) { $db->rollBack(); $this->jsonResponse(['success' => false, 'message' => 'Trạng thái đơn không hỗ trợ yêu cầu hủy.'], 422); }
            $pending = $db->prepare("SELECT id FROM order_cancel_requests WHERE order_id = ? AND status = 'pending' LIMIT 1");
            $pending->execute([$orderId]);
            if ($pending->fetchColumn()) { $db->rollBack(); $this->jsonResponse(['success' => false, 'message' => 'Đơn này đã có yêu cầu hủy đang chờ duyệt.'], 409); }
            $name = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['username'] ?? 'Thu ngân');
            $ins = $db->prepare("INSERT INTO order_cancel_requests (order_id, branch_id, requested_by, requested_by_name, reason) VALUES (?, ?, ?, ?, ?)");
            $ins->execute([$orderId, $branchId, (int)($_SESSION['user']['id'] ?? 0), $name, $reason]);
            $db->commit();
            $this->jsonResponse(['success' => true, 'message' => 'Đã gửi yêu cầu hủy đơn, chờ Quản lý/Admin phê duyệt.']);
        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            $this->jsonResponse(['success' => false, 'message' => 'Không thể gửi yêu cầu hủy đơn. Hãy kiểm tra migration Vòng 3.'], 500);
        }
    }

    // Lịch sử hóa đơn đã hủy/hoàn tiền, tách khỏi danh sách yêu cầu chờ duyệt.
    public function getCancelledOrders() {
        header('Content-Type: application/json; charset=utf-8');
        if (!in_array($this->getCurrentRole(), ['admin','manager','cashier'], true)) {
            $this->jsonResponse(['success' => false, 'message' => 'Không có quyền truy cập.'], 403);
        }
        try {
            $db = Database::getInstance();
            $branchId = $this->getActiveBranchId();
            $sql = "SELECT o.id, o.order_code, o.created_at, o.final_amount, o.cancel_reason,
                           o.order_status, b.branch_name, u.fullname AS cashier_name
                    FROM orders o
                    LEFT JOIN branches b ON b.id = o.branch_id
                    LEFT JOIN users u ON u.id = o.user_id
                    WHERE o.order_status IN ('cancelled','refunded')";
            $params = [];
            if ($branchId > 0) { $sql .= " AND o.branch_id = ?"; $params[] = $branchId; }
            $sql .= " ORDER BY o.created_at DESC LIMIT 300";
            $st = $db->prepare($sql);
            $st->execute($params);
            $this->jsonResponse(['success' => true, 'orders' => $st->fetchAll(PDO::FETCH_ASSOC)]);
        } catch (Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => 'Không thể tải lịch sử hóa đơn đã hủy.'], 500);
        }
    }

    // Danh sách yêu cầu hủy; dữ liệu luôn giới hạn theo chi nhánh được phép xem.
    public function getCancelRequests() {
        if (!in_array($this->getCurrentRole(), ['admin','manager','cashier'], true)) $this->jsonResponse(['success'=>false,'message'=>'Không có quyền truy cập.'],403);
        try {
            $db = Database::getInstance();
            $branchId = $this->getActiveBranchId();
            $sql = "SELECT cr.*, o.order_code, o.order_status, o.created_at AS order_created_at, u.fullname AS cashier_name
                    FROM order_cancel_requests cr INNER JOIN orders o ON o.id = cr.order_id
                    LEFT JOIN users u ON u.id = cr.requested_by WHERE 1=1";
            $params = [];
            if ($branchId > 0) { $sql .= " AND cr.branch_id = ?"; $params[] = $branchId; }
            $sql .= " ORDER BY CASE WHEN cr.status='pending' THEN 0 ELSE 1 END, cr.requested_at DESC LIMIT 200";
            $st = $db->prepare($sql); $st->execute($params);
            $this->jsonResponse(['success'=>true,'requests'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
        } catch (Throwable $e) {
            $this->jsonResponse(['success'=>false,'message'=>'Không thể tải yêu cầu hủy. Hãy kiểm tra migration Vòng 3.'],500);
        }
    }

    // Admin/Manager duyệt hoặc từ chối yêu cầu; phê duyệt cập nhật đơn và điểm, không tự hoàn kho.
    public function reviewCancelRequest() {
        if (!in_array($this->getCurrentRole(), ['admin','manager'], true)) $this->jsonResponse(['success'=>false,'message'=>'Chỉ Admin/Manager được duyệt yêu cầu hủy.'],403);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $requestId = (int)($input['request_id'] ?? 0);
        $decision = trim($input['decision'] ?? '');
        $reviewReason = trim($input['review_reason'] ?? '');
        if ($requestId <= 0 || !in_array($decision, ['approved','rejected'], true)) $this->jsonResponse(['success'=>false,'message'=>'Thông tin duyệt yêu cầu không hợp lệ.'],422);
        try {
            $db = Database::getInstance();
            $branchId = $this->getActiveBranchId();
            $sql = "SELECT * FROM order_cancel_requests WHERE id = ?";
            $params = [$requestId];
            if ($branchId > 0) { $sql .= " AND branch_id = ?"; $params[] = $branchId; }
            $sql .= " AND status = 'pending' LIMIT 1";
            $st = $db->prepare($sql); $st->execute($params); $request = $st->fetch(PDO::FETCH_ASSOC);
            if (!$request) $this->jsonResponse(['success'=>false,'message'=>'Yêu cầu không tồn tại, đã được xử lý hoặc ngoài chi nhánh quản lý.'],404);
            $reviewer = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['username'] ?? 'Quản lý');
            if ($decision === 'approved') {
                $result = $this->orderManageModel->cancelAndRefundOrder((int)$request['order_id'], $request['reason'], $reviewer, $branchId);
                if (empty($result['success'])) $this->jsonResponse($result,422);
            }
            $upd = $db->prepare("UPDATE order_cancel_requests SET status = ?, reviewed_by = ?, reviewed_by_name = ?, review_reason = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'");
            $upd->execute([$decision, (int)($_SESSION['user']['id'] ?? 0), $reviewer, $reviewReason, $requestId]);
            $this->jsonResponse(['success'=>true,'message'=>$decision === 'approved' ? 'Đã duyệt và hủy/hoàn tiền đơn hàng.' : 'Đã từ chối yêu cầu hủy đơn.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['success'=>false,'message'=>'Không thể xử lý yêu cầu hủy đơn.'],500);
        }
    }

    // Xuất danh sách hóa đơn ra file CSV mở trực tiếp bằng Excel
    public function exportExcel() {
        $filters = [
            'keyword'     => $_GET['keyword'] ?? '',
            'date_preset' => $_GET['date_preset'] ?? 'ALL',
            'date_from'   => $_GET['date_from'] ?? '',
            'date_to'     => $_GET['date_to'] ?? '',
            'channel'     => $_GET['channel'] ?? 'ALL',
            'status'      => $_GET['status'] ?? 'ALL',
            'payment'     => $_GET['payment'] ?? 'ALL',
            'branch_id'   => $this->getActiveBranchId()
        ];

        $orders = $this->orderManageModel->getOrdersForExport($filters);
        $filename = 'Bao_Cao_Don_Hang_' . date('Ymd_His') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8 hiển thị chuẩn tiếng Việt trong Excel

        fputcsv($output, ['Mã Hóa Đơn', 'Thời Gian Tạo', 'Kênh Bán Hàng', 'Khách Hàng', 'SĐT', 'Thu Ngân', 'Tổng Tiền Hàng', 'Giảm Giá', 'Thực Thu (Net)', 'Thanh Toán', 'Trạng Thái']);

        $channelNames = ['dine_in' => 'Tại chỗ', 'takeaway' => 'Mang về', 'grab' => 'GrabFood', 'shopee' => 'ShopeeFood'];
        $statusNames  = ['completed' => 'Hoàn thành', 'serving' => 'Đang phục vụ', 'pending' => 'Đang phục vụ', 'cancelled' => 'Đã hủy'];

        foreach ($orders as $o) {
            fputcsv($output, [
                $o['order_code'],
                date('d/m/Y H:i:s', strtotime($o['created_at'])),
                $channelNames[$o['order_type']] ?? $o['order_type'],
                $o['customer_name'] ?: 'Khách vãng lai',
                $o['customer_phone'] ?: '',
                $o['cashier_name'] ?: ($o['cashier_code'] ?: 'NV01'),
                $o['total_amount'],
                $o['discount'],
                $o['net_amount'],
                strtoupper($o['payment_method']),
                $statusNames[$o['order_status']] ?? $o['order_status']
            ]);
        }
        fclose($output);
        exit;
    }
}