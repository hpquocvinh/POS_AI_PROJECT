<?php
// Dữ liệu hồ sơ hội viên và báo cáo tra cứu CRM.
class CustomerModel {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /** Danh sách hội viên, tổng hợp KPI và lọc theo nhu cầu tra cứu. */
    public function getCustomers(string $keyword, string $rank, string $sort): array {
        $kpiStmt = $this->db->query("SELECT 
            COUNT(*) AS total_members,
            SUM(CASE WHEN YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) THEN 1 ELSE 0 END) AS new_this_month,
            SUM(CASE WHEN member_rank IN ('Diamond','VIP') THEN 1 ELSE 0 END) AS vip_diamond_members
            FROM customers");
        $kpi = $kpiStmt->fetch(PDO::FETCH_ASSOC);

        // Tính tỷ lệ khách quay lại (% khách mua từ 2 đơn completed trở lên)
        $retStmt = $this->db->query("SELECT 
            COUNT(DISTINCT customer_id) AS buyers_count,
            SUM(CASE WHEN cnt >= 2 THEN 1 ELSE 0 END) AS repeat_buyers
            FROM (
                SELECT customer_id, COUNT(*) AS cnt 
                FROM orders 
                WHERE customer_id IS NOT NULL AND order_status = 'completed' 
                GROUP BY customer_id
            ) t");
        $ret = $retStmt->fetch(PDO::FETCH_ASSOC);
        $totalMembers = max(1, (int)($kpi['total_members'] ?? 0));
        $repeatBuyers = (int)($ret['repeat_buyers'] ?? 0);
        $kpi['retention_rate'] = round(($repeatBuyers / $totalMembers) * 100, 1);

        $where  = [];
        $params = [];

        if ($keyword !== '') {
            $where[]  = "(c.customer_name LIKE ? OR c.phone LIKE ?)";
            $params[] = "%$keyword%";
            $params[] = "%$keyword%";
        }
        if ($rank !== '' && $rank !== 'ALL') {
            $where[]  = "c.member_rank = ?";
            $params[] = $rank;
        }

        $whereSql = count($where) > 0 ? ("WHERE " . implode(" AND ", $where)) : "";

        $orderSql = match ($sort) {
            'points_desc' => "c.total_points DESC, c.lifetime_spend DESC",
            'recent_desc' => "last_order_at DESC, c.lifetime_spend DESC",
            'orders_desc' => "total_orders DESC, c.lifetime_spend DESC",
            'newest'      => "c.id DESC",
            default       => "c.lifetime_spend DESC, c.total_points DESC"
        };

        $sql = "SELECT c.*, c.birthday AS dob,
                COUNT(o.id) AS total_orders,
                MAX(o.created_at) AS last_order_at,
                (SELECT COUNT(*) FROM reservations r WHERE r.customer_id = c.id OR (r.customer_id IS NULL AND r.customer_phone = c.phone)) AS reservation_count,
                (SELECT COUNT(*) FROM reservations rc WHERE (rc.customer_id = c.id OR (rc.customer_id IS NULL AND rc.customer_phone = c.phone)) AND rc.status = 'cancelled') AS cancelled_reservation_count
                FROM customers c
                LEFT JOIN orders o ON o.customer_id = c.id AND o.order_status = 'completed'
                $whereSql
                GROUP BY c.id
                ORDER BY $orderSql";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return ['success' => true, 'kpi' => $kpi, 'customers' => $customers];
    }

    /** Tổng hợp lịch sử mua hàng, thống kê và biến động điểm cho hồ sơ hội viên. */
    public function getCustomerDetail(int $id): array {
        $stmt = $this->db->prepare("SELECT *, birthday AS dob FROM customers WHERE id = ?");
        $stmt->execute([$id]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            return ['success' => false, 'message' => 'Không tìm thấy khách hàng!'];
        }

        // 1. Lịch sử 40 đơn hàng gần nhất
        $stmtOrders = $this->db->prepare("SELECT id, order_code, order_type, final_amount, discount, points_earned, points_redeemed, payment_method, created_at
                                    FROM orders 
                                    WHERE customer_id = ? 
                                    ORDER BY id DESC LIMIT 40");
        $stmtOrders->execute([$id]);
        $orders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

        // 2. Thống kê Insights khách hàng
        $stmtStat = $this->db->prepare("SELECT 
            COUNT(*) AS total_orders,
            COALESCE(AVG(final_amount), 0) AS avg_order_value,
            COALESCE(SUM(points_redeemed), 0) AS total_redeemed,
            MAX(created_at) AS last_visit
            FROM orders WHERE customer_id = ? AND order_status = 'completed'");
        $stmtStat->execute([$id]);
        $stats = $stmtStat->fetch(PDO::FETCH_ASSOC);

        // Top 5 Món khách hay gọi nhất (Món tủ)
        $stmtFav = $this->db->prepare("SELECT p.product_name, SUM(od.quantity) AS total_qty, SUM(od.subtotal) AS total_spent
            FROM order_details od
            INNER JOIN orders o ON od.order_id = o.id
            INNER JOIN products p ON od.product_id = p.id
            WHERE o.customer_id = ? AND od.unit_price > 0
            GROUP BY od.product_id
            ORDER BY total_qty DESC LIMIT 5");
        $stmtFav->execute([$id]);
        $topItems = $stmtFav->fetchAll(PDO::FETCH_ASSOC);
        $stats['favorite_item'] = !empty($topItems)
            ? ($topItems[0]['product_name'] . ' (x' . $topItems[0]['total_qty'] . ')')
            : 'Chưa có dữ liệu';

        // Lịch sử quà tặng đã đổi (Ưu tiên lấy tên quà chuẩn từ point_transactions)
        $stmtGifts = $this->db->prepare("SELECT description AS reward_title, ABS(points_change) AS points_used, created_at
            FROM point_transactions
            WHERE customer_id = ? AND type = 'redeem_gift'
            ORDER BY id DESC LIMIT 20");
        $stmtGifts->execute([$id]);
        $redeemedGifts = $stmtGifts->fetchAll(PDO::FETCH_ASSOC);

        if (empty($redeemedGifts)) {
            $stmtOldGifts = $this->db->prepare("SELECT 
                    CASE 
                        WHEN od.item_note IS NOT NULL AND od.item_note != '' THEN od.item_note
                        ELSE CONCAT(p.product_name, ' (x', od.quantity, ')') 
                    END AS reward_title, 
                    0 AS points_used, 
                    o.created_at
                FROM order_details od
                INNER JOIN orders o ON od.order_id = o.id
                INNER JOIN products p ON od.product_id = p.id
                WHERE o.customer_id = ? AND od.unit_price = 0
                ORDER BY o.id DESC LIMIT 20");
            $stmtOldGifts->execute([$id]);
            $redeemedGifts = $stmtOldGifts->fetchAll(PDO::FETCH_ASSOC);
        }

        // 3. Hợp nhất lịch sử biến động điểm (từ point_transactions + các đơn hàng cũ chưa có trong point_transactions)
        $stmtPts = $this->db->prepare("SELECT id, order_id, type, points_change, balance_after, description, created_by, created_at 
                                 FROM point_transactions WHERE customer_id = ? ORDER BY id DESC LIMIT 50");
        $stmtPts->execute([$id]);
        $pointLogs = $stmtPts->fetchAll(PDO::FETCH_ASSOC);

        $loggedOrderIds = [];
        foreach ($pointLogs as $pl) {
            if (!empty($pl['order_id'])) $loggedOrderIds[(int)$pl['order_id']] = true;
        }

        foreach ($orders as $ord) {
            $oid = (int)$ord['id'];
            if (isset($loggedOrderIds[$oid])) continue;

            $earned   = (int)($ord['points_earned'] ?? 0);
            $redeemed = (int)($ord['points_redeemed'] ?? 0);
            $codeStr  = $ord['order_code'] ?: ('#' . $oid);

            if ($earned > 0) {
                $pointLogs[] = [
                    'type'          => 'earn',
                    'points_change' => $earned,
                    'balance_after' => null,
                    'description'   => 'Tích điểm đơn hàng ' . $codeStr,
                    'created_by'    => 'POS',
                    'created_at'    => $ord['created_at']
                ];
            }
            if ($redeemed > 0) {
                $pointLogs[] = [
                    'type'          => 'redeem_bill',
                    'points_change' => -$redeemed,
                    'balance_after' => null,
                    'description'   => 'Đổi điểm / Quà tại đơn ' . $codeStr,
                    'created_by'    => 'POS',
                    'created_at'    => $ord['created_at']
                ];
            }
        }

        usort($pointLogs, function($a, $b) {
            return strtotime($b['created_at']) <=> strtotime($a['created_at']);
        });

        return [
            'success'        => true,
            'customer'       => $customer,
            'stats'          => $stats,
            'top_items'      => $topItems,
            'redeemed_gifts' => $redeemedGifts,
            'orders'         => $orders,
            'point_logs'     => $pointLogs
        ];
    }
}
