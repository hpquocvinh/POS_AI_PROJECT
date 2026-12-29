<?php
// Chốt ca từ giao dịch đã lưu; số tiền kiểm đếm là dữ liệu duy nhất nhận từ thu ngân.
class ShiftModel {
    private $db;
    public function __construct() { $this->db=Database::getInstance(); }

    public function getStats(int $shiftId, int $branchId): array {
        $statStmt = $this->db->prepare("SELECT 
                    COALESCE(SUM(final_amount), 0) as total_revenue,
                    COALESCE(SUM(CASE WHEN order_type IN ('dine_in','takeaway') THEN final_amount ELSE 0 END), 0) as offline_revenue,
                    COALESCE(SUM(CASE WHEN order_type IN ('grab','shopee') THEN final_amount ELSE 0 END), 0) as online_revenue,
                    COALESCE(SUM(CASE WHEN (LOWER(payment_method) = 'cash' OR LOWER(payment_method) = 'tien_mat') AND order_type NOT IN ('grab','shopee') THEN final_amount ELSE 0 END), 0) as total_cash_sales,
                    COALESCE(SUM(CASE WHEN (LOWER(payment_method) IN ('banking','bank','card')) AND order_type NOT IN ('grab','shopee') THEN final_amount ELSE 0 END), 0) as total_bank_sales,
                    COALESCE(SUM(CASE WHEN order_type IN ('grab','shopee') OR LOWER(payment_method) = 'app' THEN final_amount ELSE 0 END), 0) as total_app_sales,
                    COUNT(id) as total_orders
                    FROM orders WHERE shift_id = ? AND branch_id = ? AND order_status = 'completed'");
                $statStmt->execute([$shiftId, $branchId]);
                $stats = $statStmt->fetch(PDO::FETCH_ASSOC);

                $cupCakeStmt = $this->db->prepare("SELECT 
                    COALESCE(SUM(CASE WHEN p.category_id != 5 AND p.category_id != 4 THEN od.quantity ELSE 0 END), 0) as total_cups,
                    COALESCE(SUM(CASE WHEN p.category_id = 5 THEN od.quantity ELSE 0 END), 0) as total_cakes
                    FROM order_details od
                    JOIN orders o ON od.order_id = o.id
                    LEFT JOIN products p ON od.product_id = p.id
                    WHERE o.shift_id = ? AND o.branch_id = ? AND o.order_status = 'completed' AND SUBSTR(COALESCE(od.item_note,''),1,9) <> '[QUÀ TẶNG'");
                $cupCakeStmt->execute([$shiftId, $branchId]);
                $cupCakeStats = $cupCakeStmt->fetch(PDO::FETCH_ASSOC);

                $stats['total_cups'] = (int)($cupCakeStats['total_cups'] ?? 0);
                $stats['total_cakes'] = (int)($cupCakeStats['total_cakes'] ?? 0);
        return $stats;
    }

    public function close(int $shiftId,int $branchId,float $actual,float $retained,string $note,int $actorId,bool $canCloseOthers): array {
        if ($shiftId<=0 || !is_finite($actual) || !is_finite($retained) || $actual<0 || $retained<0 || $retained>$actual || $actual>9999999999999 || mb_strlen($note)>255) {
            throw new RuntimeException('Kiểm tra lại tiền mặt thực đếm, vốn lẻ và ghi chú (tối đa 255 ký tự).',422);
        }
        try {
            $this->db->beginTransaction();
            $st=$this->db->prepare("SELECT id, initial_cash, user_id FROM shifts WHERE id=? AND branch_id=? AND status='open' FOR UPDATE");
            $st->execute([$shiftId,$branchId]); $shift=$st->fetch(PDO::FETCH_ASSOC);
            if (!$shift) throw new RuntimeException('Ca đã kết thúc hoặc không thuộc chi nhánh đang làm việc.',409);
            if (!$canCloseOthers && (int)$shift['user_id']!==$actorId) throw new RuntimeException('Chỉ người mở ca hoặc quản lý/trưởng ca được kết thúc ca này.',403);
            // Không khóa bảng bàn ở đây: thanh toán đang khóa bàn trước khi khóa ca.
            $open=$this->db->prepare("SELECT COUNT(*) FROM orders WHERE branch_id=? AND order_status='serving'");
            $open->execute([$branchId]);
            if ((int)$open->fetchColumn()>0) throw new RuntimeException('Còn đơn đang phục vụ. Hoàn tất hoặc xử lý đơn trước khi kết ca.',409);
            $stats=$this->getStats($shiftId,$branchId);
            $expected=(float)$shift['initial_cash']+(float)$stats['total_cash_sales'];
            if (abs($actual-$expected)>.005 && $note==='') throw new RuntimeException('Vui lòng ghi lý do chênh lệch tiền mặt.',422);
            $st=$this->db->prepare("UPDATE shifts SET end_time=NOW(),total_revenue=?,offline_revenue=?,online_revenue=?,total_cash_sales=?,total_bank_sales=?,total_app_sales=?,ending_cash_actual=?,retained_cash=?,variance_note=?,total_orders=?,total_cups=?,total_cakes=?,status='closed' WHERE id=? AND branch_id=? AND status='open'");
            $st->execute([$stats['total_revenue'],$stats['offline_revenue'],$stats['online_revenue'],$stats['total_cash_sales'],$stats['total_bank_sales'],$stats['total_app_sales'],$actual,$retained,$note,$stats['total_orders'],$stats['total_cups'],$stats['total_cakes'],$shiftId,$branchId]);
            if ($st->rowCount()!==1) throw new RuntimeException('Ca đã thay đổi. Vui lòng tải lại.',409);
            $this->db->commit();
            return $stats;
        } catch(Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}
