<?php
class AiController extends Controller {
    public function index() {
        $this->forecast();
    }

    public function forecast() {
        $this->requireRole(['admin', 'manager'], false);
        $this->view('ai/dashboard', [
            'mode' => 'forecast',
            'branchId' => $this->getActiveBranchId(),
        ]);
    }

    public function trendsDashboard() {
        $this->requireRole(['admin', 'manager'], false);
        $this->view('ai/dashboard', [
            'mode' => 'trends',
            'branchId' => $this->getActiveBranchId(),
        ]);
    }
    private function proxy($path, $params = []) {
        $this->requireRole(['admin', 'manager'], true);
        if (AI_API_KEY === '') {
            $this->jsonResponse(['success' => false, 'message' => 'Chức năng AI chưa được thiết lập. Vui lòng liên hệ quản trị viên.'], 503);
        }

        $role = $this->getCurrentRole();
        $branchId = $role === 'admin'
            ? max(0, (int)($_GET['branch_id'] ?? $this->getActiveBranchId()))
            : (int)($_SESSION['user']['branch_id'] ?? 1);
        $query = array_merge(['branch_id' => $branchId], $params);
        $url = AI_API_URL . '/' . ltrim($path, '/') . '?' . http_build_query($query);
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 45,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\nX-API-Key: " . AI_API_KEY . "\r\n"
            ]
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            $this->jsonResponse(['success' => false, 'message' => 'Chưa thể kết nối chức năng AI. Vui lòng thử lại hoặc liên hệ quản trị viên.'], 503);
        }
        $payload = json_decode($body, true);
        if (!is_array($payload)) {
            $this->jsonResponse(['success' => false, 'message' => 'Dịch vụ AI trả về dữ liệu không hợp lệ.'], 502);
        }
        $statusCode = 200;
        if (isset($http_response_header[0]) && preg_match('/\s([45][0-9]{2})\s/', $http_response_header[0], $match)) {
            $statusCode = (int)$match[1];
        }
        $sourceDatabase = null;
        foreach ($http_response_header ?? [] as $headerLine) {
            if (stripos($headerLine, 'X-SmartFNB-Database:') === 0) $sourceDatabase = trim(substr($headerLine, strlen('X-SmartFNB-Database:')));
        }
        if ($sourceDatabase === null || $sourceDatabase === '') {
            $this->jsonResponse(['success'=>false,'message'=>'Chức năng AI cần được cập nhật. Vui lòng liên hệ quản trị viên.'], 503);
        }
        if ($sourceDatabase !== DB_NAME) {
            $this->jsonResponse(['success' => false, 'message' => 'Dữ liệu phân tích chưa đồng bộ với hệ thống bán hàng. Vui lòng liên hệ quản trị viên.'], 409);
        }
        $this->jsonResponse(['success' => $statusCode < 400, 'data' => $payload, 'source_database' => $sourceDatabase, 'message' => $statusCode >= 400 ? 'Chưa thể hoàn thành phân tích. Vui lòng thử lại.' : null], $statusCode);
    }

    public function trends() {
        $this->proxy('analytics/trends', ['days' => max(7, min(365, (int)($_GET['days'] ?? 90)))]);
    }

    public function marketBasket() {
        $this->proxy('analytics/market-basket', ['days' => max(7, min(365, (int)($_GET['days'] ?? 90)))]);
    }

    public function forecastRevenue() {
        $this->proxy('forecast/revenue', ['horizon' => max(1, min(30, (int)($_GET['horizon'] ?? 7))), 'history_days' => max(7, min(365, (int)($_GET['history_days'] ?? 90)))]);
    }

    public function forecastDemand() {
        $this->proxy('forecast/demand', ['horizon' => max(1, min(30, (int)($_GET['horizon'] ?? 7))), 'history_days' => max(7, min(365, (int)($_GET['history_days'] ?? 90)))]);
    }
}
