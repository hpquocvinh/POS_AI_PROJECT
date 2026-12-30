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

    private function reservationAction($callback) {
        try { $this->jsonResponse($callback()); }
        catch (Throwable $e) {
            $code=(int)$e->getCode();
            if ($e instanceof RuntimeException && in_array($code,[403,404,409,422],true)) $this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],$code);
            error_log('[Reservation action] '.$e->getMessage());
            $this->jsonResponse(['success'=>false,'message'=>'Không thể xử lý lịch đặt bàn. Vui lòng thử lại.'],500);
        }
    }

    public function requestReservationCancel() {
        $this->requireRole(['admin','manager','cashier']);
        $input=json_decode(file_get_contents('php://input'),true) ?: [];
        $this->reservationAction(function() use ($input) {
            return $this->reservationModel->cancel((int)($input['reservation_id']??0),$this->getActiveBranchId(),$this->getCurrentRole(),trim((string)($input['reason']??'')),(int)($_SESSION['user']['id']??0),$_SESSION['user']['fullname']??$_SESSION['user']['username']??'Nhân viên',true);
        });
    }

    public function getReservationCancelRequests() {
        try {
            $this->jsonResponse(['success' => true, 'requests' => $this->reservationModel->getReservationCancelRequests($this->getActiveBranchId())]);
        } catch (Throwable $e) {
            error_log('[Reservation get cancel requests] ' . $e->getMessage());
            $this->jsonResponse(['success'=>false,'message'=>'Không thể tải yêu cầu hủy đặt bàn. Vui lòng kiểm tra nhật ký lỗi máy chủ.'], 500);
        }
    }

    public function reviewReservationCancelRequest() {
        $this->requireRole(['admin','manager']);
        $input=json_decode(file_get_contents('php://input'),true) ?: [];
        $this->reservationAction(function() use ($input) {
            return $this->reservationModel->review((int)($input['request_id']??0),$this->getActiveBranchId(),(string)($input['decision']??''),trim((string)($input['review_reason']??'')),(int)($_SESSION['user']['id']??0),$_SESSION['user']['fullname']??$_SESSION['user']['username']??'Quản lý');
        });
    }

    public function cancelReservationDirect() {
        $this->requireRole(['admin','manager']);
        $input=json_decode(file_get_contents('php://input'),true) ?: [];
        $this->reservationAction(function() use ($input) {
            return $this->reservationModel->cancel((int)($input['reservation_id']??0),$this->getActiveBranchId(),$this->getCurrentRole(),trim((string)($input['reason']??'')),(int)($_SESSION['user']['id']??0),$_SESSION['user']['fullname']??$_SESSION['user']['username']??'Quản lý');
        });
    }

    // API trả về danh sách đơn hàng, phân trang và 4 thẻ KPI theo bộ lọc
    public function getOrders() {
        header('Content-Type: application/json; charset=utf-8');
        try {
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

            $result = $this->orderManageModel->getOrdersWithStats($filters, $limit, $offset);
            $totalPages = max(1, (int)ceil($result['total_records'] / $limit));

            $this->jsonResponse([
                'success'       => true,
                'orders'        => $result['orders'],
                'kpi'           => $result['kpi'],
                'current_page'  => $page,
                'total_pages'   => $totalPages,
                'total_records' => $result['total_records']
            ]);
        } catch (Throwable $e) {
            error_log('[OrderManage getOrders] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Không thể tải danh sách đơn hàng. Vui lòng kiểm tra nhật ký lỗi máy chủ.'], 500);
        }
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
        $role = $this->getCurrentRole();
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
        $branchId = $this->getActiveBranchId();
        $stockAction = (string)($input['stock_action'] ?? '');
        $res = $this->orderManageModel->cancelAndRefundOrder($orderId, $reason, $actorName, $branchId, 0, 0, '', $stockAction);
        if (!empty($res['success'])) {
            $reviewerId = (int)($_SESSION['user']['id'] ?? 0);
            $this->orderManageModel->closePendingAfterDirectCancel($orderId, $reviewerId, $actorName);
            AuditLogger::log('ORDER', 'CANCEL_DIRECT', 'Quản lý hủy/hoàn đơn #' . $orderId . ': ' . $reason, (string)$orderId, 'danger', ['order_id'=>$orderId,'reason'=>$reason,'stock_action'=>$res['stock_action']], $branchId);
        }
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
            $name = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['username'] ?? 'Thu ngân');
            $order = $this->orderManageModel->createCancellationRequest(
                $orderId, $branchId, (int)($_SESSION['user']['id'] ?? 0), $name, $reason
            );
            AuditLogger::log('ORDER', 'REQUEST_CANCEL', 'Gửi yêu cầu hủy đơn ' . $order['order_code'] . ': ' . $reason, $order['order_code'], 'warning', ['order_id'=>$orderId,'reason'=>$reason], $branchId);
            $this->jsonResponse(['success' => true, 'message' => 'Đã gửi yêu cầu hủy đơn, chờ Quản lý/Admin phê duyệt.']);
        } catch (Throwable $e) {
            $code = (int)$e->getCode();
            if ($e instanceof RuntimeException && in_array($code, [404, 409, 422], true)) {
                $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], $code);
            }
            error_log('[Order cancel request] ' . $e->getMessage());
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
            $this->jsonResponse(['success' => true, 'orders' => $this->orderManageModel->getCancelledOrders($this->getActiveBranchId())]);
        } catch (Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => 'Không thể tải lịch sử hóa đơn đã hủy.'], 500);
        }
    }

    // Danh sách yêu cầu hủy; dữ liệu luôn giới hạn theo chi nhánh được phép xem.
    public function getCancelRequests() {
        if (!in_array($this->getCurrentRole(), ['admin','manager','cashier'], true)) $this->jsonResponse(['success'=>false,'message'=>'Không có quyền truy cập.'],403);
        try {
            $this->jsonResponse(['success' => true, 'requests' => $this->orderManageModel->getCancelRequests($this->getActiveBranchId())]);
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
            $branchId = $this->getActiveBranchId();
            $request = $this->orderManageModel->findPendingCancellation($requestId, $branchId);
            if (!$request) $this->jsonResponse(['success'=>false,'message'=>'Yêu cầu không tồn tại, đã được xử lý hoặc ngoài chi nhánh quản lý.'],404);
            $reviewer = $_SESSION['user']['fullname'] ?? ($_SESSION['user']['username'] ?? 'Quản lý');
            $reviewerId = (int)($_SESSION['user']['id'] ?? 0);
            if ($decision === 'approved') {
                // Việc đổi trạng thái yêu cầu được thực hiện trong cùng transaction hoàn đơn.
                $result = $this->orderManageModel->cancelAndRefundOrder(
                    (int)$request['order_id'], $request['reason'], $reviewer, $branchId,
                    $requestId, $reviewerId, $reviewReason, (string)($input['stock_action'] ?? '')
                );
                if (empty($result['success'])) $this->jsonResponse($result, 422);
            } else {
                if (!$this->orderManageModel->rejectPendingCancellation($requestId, $reviewerId, $reviewer, $reviewReason)) {
                    $this->jsonResponse(['success'=>false,'message'=>'Yêu cầu đã được xử lý bởi người khác.'],409);
                }
            }
            AuditLogger::log('ORDER', $decision === 'approved' ? 'APPROVE_CANCEL' : 'REJECT_CANCEL', ($decision === 'approved' ? 'Duyệt hủy' : 'Từ chối hủy') . ' đơn #' . (int)$request['order_id'], (string)$request['order_id'], $decision === 'approved' ? 'danger' : 'normal', ['request_id'=>$requestId,'request_reason'=>$request['reason'],'review_reason'=>$reviewReason,'stock_action'=>$result['stock_action'] ?? null], (int)$request['branch_id']);
            $this->jsonResponse(['success'=>true,'message'=>$decision === 'approved' ? $result['message'] : 'Đã từ chối yêu cầu hủy đơn.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['success'=>false,'message'=>'Không thể xử lý yêu cầu hủy đơn.'],500);
        }
    }

    // Xuất danh sách hóa đơn theo bộ lọc dưới dạng Excel (.xlsx).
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
        require_once APP_PATH.'/Helpers/ReportExport.php';
        $headers=['Mã Hóa Đơn', 'Thời Gian Tạo', 'Kênh Bán Hàng', 'Khách Hàng', 'SĐT', 'Thu Ngân', 'Tổng Tiền Hàng', 'Giảm Giá', 'Thực Thu (Net)', 'Thanh Toán', 'Trạng Thái'];
        $records=[];

        $channelNames = ['dine_in' => 'Tại chỗ', 'takeaway' => 'Mang về', 'grab' => 'GrabFood', 'shopee' => 'ShopeeFood'];
        $statusNames  = ['completed' => 'Hoàn thành', 'serving' => 'Đang phục vụ', 'pending' => 'Đang phục vụ', 'cancelled' => 'Đã hủy', 'refunded'=>'Đã hoàn tiền'];

        foreach ($orders as $o) {
            $records[]=[
                $o['order_code'],
                date('d/m/Y H:i:s', strtotime($o['created_at'])),
                $channelNames[$o['order_type']] ?? $o['order_type'],
                $o['customer_name'] ?: 'Khách vãng lai',
                $o['customer_phone'] ?: '',
                $o['cashier_name'] ?: ($o['cashier_code'] ?: '—'),
                $o['total_amount'],
                $o['discount'],
                $o['net_amount'],
                (['cash'=>'Tiền mặt','banking'=>'Chuyển khoản / QR','transfer'=>'Chuyển khoản / QR','card'=>'Thẻ','app'=>'Ứng dụng giao hàng'][strtolower((string)$o['payment_method'])]??$o['payment_method']),
                $statusNames[$o['order_status']] ?? $o['order_status']
            ];
        }
                ReportExport::send('Bao_Cao_Don_Hang','Báo cáo đơn hàng · '.($filters['branch_id']>0?'Chi nhánh #'.$filters['branch_id']:'Toàn chuỗi'),$headers,$records,[6,7,8]);
        exit;
    }
}