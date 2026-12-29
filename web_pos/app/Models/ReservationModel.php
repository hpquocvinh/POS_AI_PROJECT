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
                       r.status, EXISTS(SELECT 1 FROM reservation_cancel_requests q WHERE q.reservation_id=r.id AND q.branch_id=r.branch_id AND q.status='pending') AS cancel_pending, r.cancel_reason, r.cancelled_by, r.created_at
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

    private function fail($message, $code = 409) { throw new RuntimeException($message, $code); }

    private function lockReservation($id, $branchId) {
        $sql = "SELECT r.*, t.status AS table_status, t.table_name, t.is_active AS table_active, a.status AS area_active FROM reservations r
                INNER JOIN tables t ON t.id=r.table_id INNER JOIN areas a ON a.id=t.area_id
                WHERE r.id=? AND r.branch_id=a.branch_id";
        $params = [$id];
        if ($branchId > 0) { $sql .= " AND r.branch_id=?"; $params[]=$branchId; }
        $st = $this->db->prepare($sql . " FOR UPDATE");
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) $this->fail('Không tìm thấy lịch đặt bàn trong chi nhánh.', 404);
        return $r;
    }

    private function requireActive($r) {
        if (!in_array($r['status'], ['pending','confirmed'], true)) $this->fail('Lịch đặt này đã kết thúc, không thể xử lý lại.');
    }

    private function pendingRequest($r) {
        $st = $this->db->prepare("SELECT id FROM reservation_cancel_requests WHERE reservation_id=? AND branch_id=? AND status='pending' LIMIT 1 FOR UPDATE");
        $st->execute([$r['id'],$r['branch_id']]);
        return $st->fetchColumn();
    }

    // Recompute only unoccupied tables. A pending cancellation releases the physical table,
    // but the original booking slot remains protected until the reviewer decides.
    private function refreshTable($r) {
        $st=$this->db->prepare("SELECT COUNT(*) FROM reservations r
            WHERE r.table_id=? AND r.branch_id=? AND r.status IN ('pending','confirmed')
              AND TIMESTAMPDIFF(MINUTE,NOW(),r.reservation_time) <= 60
              AND NOT EXISTS (SELECT 1 FROM reservation_cancel_requests q WHERE q.reservation_id=r.id AND q.branch_id=r.branch_id AND q.status='pending')");
        $st->execute([$r['table_id'],$r['branch_id']]);
        $status=(int)$st->fetchColumn()>0 ? 2 : 0;
        $upd=$this->db->prepare("UPDATE tables SET status=? WHERE id=? AND status IN (0,2) AND area_id IN (SELECT id FROM areas WHERE branch_id=?)");
        $upd->execute([$status,$r['table_id'],$r['branch_id']]);
    }

    public function cancel($id, $branchId, $role, $reason, $actorId, $actorName, $forceRequest = false) {
        if ($id<=0 || trim($reason)==='' || (function_exists('mb_strlen') ? mb_strlen($reason,'UTF-8') : strlen($reason))>255) $this->fail('Vui lòng chọn đúng lịch và nhập lý do hủy (tối đa 255 ký tự).',422);
        if (!in_array($role,['admin','manager','cashier'],true)) $this->fail('Bạn không có quyền xử lý lịch đặt.',403);
        $requestOnly=$forceRequest || $role==='cashier';
        if ($branchId<=0 && $role!=='admin') $this->fail('Không xác định được chi nhánh.',403);
        try {
            $this->db->beginTransaction();
            $r=$this->lockReservation($id,$branchId);
            $this->requireActive($r);
            $pending=$this->pendingRequest($r);
            if ($requestOnly) {
                if ($pending) $this->fail('Lịch này đã có yêu cầu hủy đang chờ duyệt.');
                $st=$this->db->prepare("INSERT INTO reservation_cancel_requests (reservation_id,branch_id,requested_by,requested_by_name,reason) VALUES (?,?,?,?,?)");
                $st->execute([$id,$r['branch_id'],$actorId,$actorName,$reason]);
                $this->refreshTable($r);
                $message='Đã gửi yêu cầu hủy đặt bàn, chờ quản lý phê duyệt.';
            } else {
                $st=$this->db->prepare("UPDATE reservations SET status='cancelled',cancel_reason=?,cancelled_by=? WHERE id=? AND branch_id=? AND status IN ('pending','confirmed')");
                $st->execute([$reason,$actorName,$id,$r['branch_id']]);
                if ($st->rowCount()!==1) $this->fail('Lịch đặt đã thay đổi, vui lòng tải lại.');
                $st=$this->db->prepare("UPDATE reservation_cancel_requests SET status='approved',reviewed_by=?,reviewed_by_name=?,review_reason=?,reviewed_at=NOW() WHERE reservation_id=? AND branch_id=? AND status='pending'");
                $st->execute([$actorId,$actorName,'Quản lý hủy trực tiếp',$id,$r['branch_id']]);
                $this->refreshTable($r);
                $message='Đã hủy lịch đặt bàn.';
            }
            $this->db->commit();
            AuditLogger::log('RESERVATION',$requestOnly?'REQUEST_CANCEL':'CANCEL_DIRECT',$message,(string)$id,'warning',['reason'=>$reason],(int)$r['branch_id']);
            return ['success'=>true,'message'=>$message,'cancel_pending'=>$requestOnly];
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    public function review($requestId,$branchId,$decision,$reason,$actorId,$actorName) {
        if ($requestId<=0 || !in_array($decision,['approved','rejected'],true) || ($decision==='rejected' && trim($reason)==='') || (function_exists('mb_strlen') ? mb_strlen($reason,'UTF-8') : strlen($reason))>255) $this->fail('Thông tin duyệt không hợp lệ hoặc chưa có lý do từ chối.',422);
        try {
            $this->db->beginTransaction();
            $sql="SELECT * FROM reservation_cancel_requests WHERE id=? AND status='pending'";
            $params=[$requestId];
            if ($branchId>0) { $sql.=" AND branch_id=?"; $params[]=$branchId; }
            $q=$this->db->prepare($sql); $q->execute($params);
            $request=$q->fetch(PDO::FETCH_ASSOC);
            if (!$request) $this->fail('Yêu cầu không tồn tại hoặc đã được xử lý.',404);
            // All mutations lock reservation first, request second.
            $r=$this->lockReservation((int)$request['reservation_id'],(int)$request['branch_id']);
            $q=$this->db->prepare($sql." FOR UPDATE"); $q->execute($params);
            $request=$q->fetch(PDO::FETCH_ASSOC);
            if (!$request) $this->fail('Yêu cầu đã được xử lý.');
            $this->requireActive($r);
            if ($decision==='approved') {
                $st=$this->db->prepare("UPDATE reservations SET status='cancelled',cancel_reason=?,cancelled_by=? WHERE id=? AND branch_id=?");
                $st->execute([$request['reason'],$actorName,$r['id'],$r['branch_id']]);
            }
            $st=$this->db->prepare("UPDATE reservation_cancel_requests SET status=?,reviewed_by=?,reviewed_by_name=?,review_reason=?,reviewed_at=NOW() WHERE id=? AND status='pending'");
            $st->execute([$decision,$actorId,$actorName,$reason,$requestId]);
            if ($st->rowCount()!==1) $this->fail('Yêu cầu đã được xử lý.');
            $this->refreshTable($r);
            $this->db->commit();
            $message=$decision==='approved'?'Đã duyệt và hủy lịch đặt bàn.':'Đã từ chối yêu cầu; lịch đặt được giữ lại.';
            AuditLogger::log('RESERVATION',$decision==='approved'?'APPROVE_CANCEL':'REJECT_CANCEL',$message,(string)$r['id'],'warning',['request_id'=>$requestId,'review_reason'=>$reason],(int)$r['branch_id']);
            return ['success'=>true,'message'=>$message];
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    public function checkIn($id,$branchId) {
        if ($id<=0 || $branchId<=0) $this->fail('Mã lịch đặt không hợp lệ.',422);
        try {
            $this->db->beginTransaction();
            $r=$this->lockReservation($id,$branchId);
            $this->requireActive($r);
            if ($this->pendingRequest($r)) $this->fail('Lịch đang chờ duyệt hủy. Vui lòng xử lý yêu cầu trước khi nhận bàn.');
            if (!(int)$r['table_active'] || !(int)$r['area_active']) $this->fail('Bàn hoặc khu vực không còn hoạt động.');
            $serving=$this->db->prepare("SELECT id FROM orders WHERE branch_id=? AND table_id=? AND order_status='serving' LIMIT 1");
            $serving->execute([$branchId,$r['table_id']]);
            if ($serving->fetchColumn()) $this->fail('Bàn đang phục vụ đơn hàng khác.');
            if (!in_array((int)$r['table_status'],[0,2],true)) $this->fail('Bàn đang có khách hoặc chưa được giải phóng.');
            $st=$this->db->prepare("UPDATE reservations SET status='completed',cancel_reason=NULL,cancelled_by=NULL WHERE id=? AND branch_id=?");
            $st->execute([$id,$branchId]);
            $st=$this->db->prepare("UPDATE tables SET status=1 WHERE id=? AND status IN (0,2) AND area_id IN (SELECT id FROM areas WHERE branch_id=?)");
            $st->execute([$r['table_id'],$branchId]);
            if ($st->rowCount()!==1) $this->fail('Bàn đã đổi trạng thái, vui lòng tải lại.');
            $this->db->commit();
            AuditLogger::log('RESERVATION','CHECK_IN','Khách đã đến nhận bàn',(string)$id,'normal',null,$branchId);
            return ['success'=>true,'message'=>'Đã xác nhận khách đến nhận bàn.'];
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    /** Danh sách theo chi nhánh đã được Controller xác thực. */
    public function getReservationCancelRequests(int $branchId): array {
        $sql = "SELECT cr.*, r.customer_name, r.customer_phone, r.reservation_time, b.branch_name, t.table_name FROM reservation_cancel_requests cr INNER JOIN reservations r ON r.id = cr.reservation_id AND r.branch_id=cr.branch_id LEFT JOIN branches b ON b.id=cr.branch_id LEFT JOIN tables t ON t.id=r.table_id WHERE 1=1";
        $params = [];
        if ($branchId > 0) { $sql .= " AND cr.branch_id = ?"; $params[] = $branchId; }
        $sql .= " ORDER BY CASE WHEN cr.status='pending' THEN 0 ELSE 1 END, cr.requested_at DESC LIMIT 200";
        $st = $this->db->prepare($sql); $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
