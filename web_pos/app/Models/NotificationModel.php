<?php
// Tra cứu cảnh báo vận hành từ các bảng nghiệp vụ; không ghi dữ liệu.
class NotificationModel {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * $scope = 0: toàn chuỗi (Admin); $scope > 0: chi nhánh được phép.
     * $active: chi nhánh đang hiển thị, dùng đếm badge trong các tab nghiệp vụ.
     */
    public function getOperationalAlerts(int $scope, int $active, string $expanded = "", int $page = 1): array {
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Ho_Chi_Minh'));
        $day = $today->format('Y-m-d');
        $end = $today->modify('+7 days')->format('Y-m-d');
        $next = $today->modify('+1 day')->format('Y-m-d');
        // Giữ cùng điều kiện lọc giữa số đếm và danh sách xem trước để badge không sai số.
        $sources = [
            'orders'=>[
                "order_cancel_requests q JOIN orders o ON o.id=q.order_id AND o.branch_id=q.branch_id LEFT JOIN branches b ON b.id=q.branch_id",
                "q.branch_id", "q.status='pending'", [],
                "q.id, q.branch_id, b.branch_name, o.order_code AS title, q.requested_at AS event_time", "q.requested_at DESC, q.id DESC"
            ],
            'reservations'=>[
                "reservation_cancel_requests q JOIN reservations r ON r.id=q.reservation_id AND r.branch_id=q.branch_id LEFT JOIN tables t ON t.id=r.table_id LEFT JOIN branches b ON b.id=q.branch_id",
                "q.branch_id", "q.status='pending'", [],
                "q.id, q.branch_id, b.branch_name, COALESCE(t.table_name, CONCAT('Lịch #',r.id)) AS title, q.requested_at AS event_time", "q.requested_at DESC, q.id DESC"
            ],
            'low_stock'=>[
                "branch_ingredient_stocks s JOIN ingredients i ON i.id=s.ingredient_id LEFT JOIN branches b ON b.id=s.branch_id",
                "s.branch_id", "i.status=1 AND s.stock_quantity<=i.min_stock", [],
                "i.id, s.branch_id, b.branch_name, i.ingredient_name AS title, s.stock_quantity AS quantity, i.min_stock AS minimum, i.unit", "s.stock_quantity ASC, i.id ASC"
            ],
            'expired'=>[
                "ingredient_batches q JOIN ingredients i ON i.id=q.ingredient_id LEFT JOIN branches b ON b.id=q.branch_id",
                "q.branch_id", "i.status=1 AND q.status=1 AND q.remaining_qty>0 AND q.expiry_date<?", [$day],
                "q.id, q.branch_id, b.branch_name, i.ingredient_name AS title, q.batch_code, q.expiry_date AS event_time", "q.expiry_date ASC, q.id ASC"
            ],
            'expiring'=>[
                "ingredient_batches q JOIN ingredients i ON i.id=q.ingredient_id LEFT JOIN branches b ON b.id=q.branch_id",
                "q.branch_id", "i.status=1 AND q.status=1 AND q.remaining_qty>0 AND q.expiry_date>=? AND q.expiry_date<=?", [$day,$end],
                "q.id, q.branch_id, b.branch_name, i.ingredient_name AS title, q.batch_code, q.expiry_date AS event_time", "q.expiry_date ASC, q.id ASC"
            ],
            'audit'=>[
                "audit_logs q LEFT JOIN branches b ON b.id=q.branch_id",
                "q.branch_id", "q.severity IN ('warning','danger') AND q.created_at>=? AND q.created_at<?", [$day,$next],
                "q.id, q.branch_id, b.branch_name, q.summary AS title, q.created_at AS event_time", "q.created_at DESC, q.id DESC"
            ]
        ];
        // Đếm toàn bộ kết quả theo chi nhánh; chỉ giới hạn danh sách xem trước.
        $groups = [];
        // Chỉ nhận phạm vi đã xác thực từ Controller; không đọc branch_id từ trình duyệt.
        foreach ($sources as $key=>[$from,$branch,$where,$params,$fields,$sort]) {
            if ($scope > 0) { $where .= " AND $branch=?"; $params[]=$scope; }
            $st=$this->db->prepare("SELECT $branch AS branch_id, COUNT(*) AS total FROM $from WHERE $where GROUP BY $branch");
            $st->execute($params);
            $counts=$st->fetchAll(PDO::FETCH_ASSOC);
            $total=0; $current=0;
            foreach ($counts as $row) {
                $n=(int)$row['total']; $total+=$n;
                if ($active===0 || (int)$row['branch_id']===$active) $current+=$n;
            }
            $limit = $key === $expanded ? 25 : 5;
            $offset = $key === $expanded ? (max(1,min($page,max(1,(int)ceil($total / 25))))-1)*25 : 0;
            $st=$this->db->prepare("SELECT $fields FROM $from WHERE $where ORDER BY $sort LIMIT $limit OFFSET $offset");
            $st->execute($params);
            $groups[$key]=['total'=>$total,'active_total'=>$current,'items'=>$st->fetchAll(PDO::FETCH_ASSOC),'offset'=>$offset];
        }
        return $groups;
    }
}
