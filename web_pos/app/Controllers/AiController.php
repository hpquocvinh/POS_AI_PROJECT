<?php
class AiController extends Controller {
    private function proxy($path, $params = []) {
        $this->requireRole(['admin', 'manager'], true);
        if (AI_API_KEY === '') {
            $this->jsonResponse(['success' => false, 'message' => 'Chưa cấu hình khóa kết nối dịch vụ AI.'], 503);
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
                'timeout' => 18,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\nX-API-Key: " . AI_API_KEY . "\r\n"
            ]
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            $this->jsonResponse(['success' => false, 'message' => 'Không kết nối được dịch vụ AI. Kiểm tra Python service và cấu hình API.'], 503);
        }
        $payload = json_decode($body, true);
        if (!is_array($payload)) {
            $this->jsonResponse(['success' => false, 'message' => 'Dịch vụ AI trả về dữ liệu không hợp lệ.'], 502);
        }
        $statusCode = 200;
        if (isset($http_response_header[0]) && preg_match('/\s([45][0-9]{2})\s/', $http_response_header[0], $match)) {
            $statusCode = (int)$match[1];
        }
        $this->jsonResponse(['success' => $statusCode < 400, 'data' => $payload], $statusCode);
    }

    public function trends() {
        $this->proxy('analytics/trends', ['days' => max(7, min(365, (int)($_GET['days'] ?? 90)))]);
    }

    public function marketBasket() {
        $this->proxy('analytics/market-basket', ['days' => max(7, min(365, (int)($_GET['days'] ?? 90)))]);
    }

    public function forecastRevenue() {
        $this->proxy('forecast/revenue', ['horizon' => max(1, min(14, (int)($_GET['horizon'] ?? 7)))]);
    }

    public function forecastDemand() {
        $this->proxy('forecast/demand', ['horizon' => max(1, min(14, (int)($_GET['horizon'] ?? 7)))]);
    }
}
