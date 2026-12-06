<?php
// app/Models/CustomerModel.php
// Data access layer for CRM customer context and reservation history.
class CustomerModel {
    private $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function getReservationHistory($branchId = 0, $limit = 300) {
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
        $st = $this->db->prepare($sql); $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
