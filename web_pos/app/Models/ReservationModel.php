<?php
// app/Models/ReservationModel.php
// Truy vấn lịch đặt bàn dùng chung cho CRM và Quản lý đơn hàng.
class ReservationModel {
    private $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function getHistoryByBranch($branchId = 0, $limit = 300) {
        $sql = "SELECT r.id, r.branch_id, br.branch_code, br.branch_name, r.table_id,
                       t.table_name, a.area_name, r.customer_id, r.customer_name,
                       r.customer_phone, r.guest_count, r.reservation_time, r.note,
                       r.status, r.cancel_reason, r.cancelled_by, r.created_at
                FROM reservations r
                LEFT JOIN branches br ON br.id = r.branch_id
                LEFT JOIN tables t ON t.id = r.table_id
                LEFT JOIN areas a ON a.id = t.area_id
                WHERE 1=1";
        $params = [];
        if ((int)$branchId > 0) { $sql .= " AND r.branch_id = ?"; $params[] = (int)$branchId; }
        $sql .= " ORDER BY r.reservation_time DESC, r.id DESC LIMIT " . max(1, min(1000, (int)$limit));
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
