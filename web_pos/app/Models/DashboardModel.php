<?php
class DashboardModel {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    private function branchCondition($branchId, $alias = 'o') {
        return $branchId > 0 ? " AND {$alias}.branch_id = :branch_id" : '';
    }

    private function branchParams($branchId) {
        return $branchId > 0 ? [':branch_id' => (int)$branchId] : [];
    }

    public function getSummary($branchId) {
        $branchSql = $this->branchCondition($branchId);
        $params = $this->branchParams($branchId);
        $sql = "SELECT
                    COALESCE(SUM(CASE WHEN order_status = 'completed' AND DATE(created_at) = CURDATE() THEN net_amount ELSE 0 END), 0) AS today_revenue,
                    COALESCE(SUM(CASE WHEN order_status = 'completed' AND DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY) THEN net_amount ELSE 0 END), 0) AS yesterday_revenue,
                    SUM(CASE WHEN order_status = 'completed' AND DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) AS today_orders,
                    SUM(CASE WHEN order_status IN ('cancelled', 'refunded') AND DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) AS today_cancelled,
                    COALESCE(AVG(CASE WHEN order_status = 'completed' AND DATE(created_at) = CURDATE() THEN net_amount END), 0) AS average_order_value
                FROM orders o WHERE 1=1 {$branchSql}";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stockSql = $branchId > 0 ? ' AND s.branch_id = :branch_id' : '';
        $stockParams = $this->branchParams($branchId);
        $stockStmt = $this->db->prepare("SELECT COUNT(*) FROM branch_ingredient_stocks s INNER JOIN ingredients i ON i.id = s.ingredient_id WHERE i.status = 1 AND s.stock_quantity <= i.min_stock {$stockSql}");
        $stockStmt->execute($stockParams);
        $summary['low_stock_ingredients'] = (int)$stockStmt->fetchColumn();
        $totalStmt=$this->db->prepare("SELECT COUNT(*) FROM branch_ingredient_stocks s INNER JOIN ingredients i ON i.id=s.ingredient_id WHERE i.status=1 {$stockSql}");
        $totalStmt->execute($stockParams); $summary['total_stock_ingredients']=(int)$totalStmt->fetchColumn();
        return $summary;
    }

    public function getRevenueTrend($branchId, $days = 7) {
        $days = max(1, min(365, (int)$days));
        $branchSql = $this->branchCondition($branchId);
        $params = $this->branchParams($branchId);
        $stmt = $this->db->prepare("SELECT DATE(created_at) AS sale_date, COALESCE(SUM(net_amount), 0) AS revenue, COUNT(*) AS order_count FROM orders o WHERE order_status = 'completed' AND created_at >= DATE_SUB(CURDATE(), INTERVAL " . ($days - 1) . " DAY) {$branchSql} GROUP BY DATE(created_at) ORDER BY sale_date ASC");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $byDate = [];
        foreach ($rows as $row) {
            $byDate[$row['sale_date']] = $row;
        }
        $result = [];
        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $date = date('Y-m-d', strtotime('-' . $offset . ' days'));
            $row = $byDate[$date] ?? ['revenue' => 0, 'order_count' => 0];
            $result[] = [
                'date' => $date,
                'label' => date('d/m', strtotime($date)),
                'revenue' => (float)$row['revenue'],
                'orders' => (int)$row['order_count']
            ];
        }
        return $result;
    }

    public function getTopProducts($branchId, $limit = 5, $days = 30) {
        $branchSql = $this->branchCondition($branchId);
        $params = $this->branchParams($branchId);
        $limit = max(1, min(10, (int)$limit));
        $days = max(7, min(365, (int)$days));
        $offset = $days - 1;
        $stmt = $this->db->prepare("SELECT p.id, p.product_name, SUM(od.quantity) AS quantity_sold, SUM(od.subtotal) AS sales_amount FROM order_details od INNER JOIN orders o ON o.id = od.order_id INNER JOIN products p ON p.id = od.product_id WHERE o.order_status = 'completed' AND SUBSTR(COALESCE(od.item_note,''),1,9) <> '[QUÀ TẶNG' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL {$offset} DAY) {$this->branchCondition($branchId, 'o')} GROUP BY p.id, p.product_name ORDER BY quantity_sold DESC LIMIT {$limit}");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getInventoryAlerts($branchId, $limit = 8) {
        $limit = max(1, min(20, (int)$limit));
        if ($branchId > 0) {
            $stmt = $this->db->prepare("SELECT i.ingredient_name, i.unit, s.stock_quantity, i.min_stock, 'low_stock' AS alert_type FROM branch_ingredient_stocks s INNER JOIN ingredients i ON i.id = s.ingredient_id WHERE s.branch_id = :branch_id AND i.status = 1 AND s.stock_quantity <= i.min_stock ORDER BY s.stock_quantity ASC LIMIT {$limit}");
            $stmt->execute([':branch_id' => (int)$branchId]);
        } else {
            $stmt = $this->db->prepare("SELECT CONCAT(b.branch_code, ' - ', i.ingredient_name) AS ingredient_name, i.unit, s.stock_quantity, i.min_stock, 'low_stock' AS alert_type FROM branch_ingredient_stocks s INNER JOIN ingredients i ON i.id = s.ingredient_id INNER JOIN branches b ON b.id = s.branch_id WHERE i.status = 1 AND b.status = 1 AND s.stock_quantity <= i.min_stock ORDER BY s.stock_quantity ASC LIMIT {$limit}");
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getNearExpiryBatches($branchId, $days = 7, $limit = 8) {
        $days = max(1, min(30, (int)$days));
        $limit = max(1, min(20, (int)$limit));
        $branchSql = $branchId > 0 ? ' AND ib.branch_id = :branch_id' : '';
        $params = $branchId > 0 ? [':branch_id' => (int)$branchId] : [];
        $stmt = $this->db->prepare("SELECT i.ingredient_name, i.unit, ib.batch_code, ib.remaining_qty, ib.expiry_date, b.branch_code FROM ingredient_batches ib INNER JOIN ingredients i ON i.id = ib.ingredient_id INNER JOIN branches b ON b.id = ib.branch_id WHERE ib.status = 1 AND ib.remaining_qty > 0 AND ib.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL {$days} DAY) {$branchSql} ORDER BY ib.expiry_date ASC LIMIT {$limit}");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getCancellationSummary($branchId, $days = 30) {
        $days = max(7, min(365, (int)$days));
        $branchSql = $this->branchCondition($branchId);
        $params = $this->branchParams($branchId);
        $offset = $days - 1;
        $stmt = $this->db->prepare("SELECT COUNT(*) AS total_orders, SUM(CASE WHEN order_status IN ('cancelled','refunded') THEN 1 ELSE 0 END) AS cancelled_orders FROM orders o WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL {$offset} DAY) {$branchSql}");
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $total = (int)($row['total_orders'] ?? 0);
        $cancelled = (int)($row['cancelled_orders'] ?? 0);
        return ['total' => $total, 'cancelled' => $cancelled, 'rate' => $total > 0 ? round($cancelled * 100 / $total, 2) : 0];
    }
}
