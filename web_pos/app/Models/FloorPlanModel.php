<?php

/**
 * Quản lý khu vực và điểm bán theo chi nhánh.
 * Các bản ghi đã được dùng trong giao dịch phải được giữ lại để tra cứu lịch sử.
 */
class FloorPlanModel {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /** Dữ liệu cấu hình gồm cả bàn/khu vực bị khóa, khác với sơ đồ bán hàng. */
    public function getConfiguration(int $branchId): array {
        $areas = $this->db->prepare(
            "SELECT a.id, a.area_name, a.status, COUNT(t.id) AS table_count
             FROM areas a LEFT JOIN tables t ON t.area_id = a.id
             WHERE a.branch_id = ? GROUP BY a.id ORDER BY a.id"
        );
        $areas->execute([$branchId]);
        $tables = $this->db->prepare(
            "SELECT t.id, t.area_id, t.table_name, t.table_type, t.status, t.is_active
             FROM tables t INNER JOIN areas a ON a.id = t.area_id
             WHERE a.branch_id = ? ORDER BY a.id, t.id"
        );
        $tables->execute([$branchId]);
        return ['areas' => $areas->fetchAll(PDO::FETCH_ASSOC), 'tables' => $tables->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function saveArea(int $branchId, int $id, string $name): string {
        if ($branchId <= 0) {
            throw new RuntimeException('Hãy chọn một chi nhánh cụ thể trước khi cấu hình sơ đồ.', 422);
        }
        if ($name === '') {
            throw new RuntimeException('Tên khu vực không được để trống.', 422);
        }
        if ($id > 0) {
            // Không cho phép dùng ID của khu vực thuộc chi nhánh khác.
            $exists = $this->db->prepare("SELECT id FROM areas WHERE id = ? AND branch_id = ?");
            $exists->execute([$id, $branchId]);
            if (!$exists->fetchColumn()) {
                throw new RuntimeException('Khu vực không tồn tại hoặc không thuộc chi nhánh.', 404);
            }
            // Lưu lại khu vực đã khóa cũng là thao tác mở lại khu vực.
            $this->db->prepare("UPDATE areas SET area_name = ?, status = 1 WHERE id = ? AND branch_id = ?")
                ->execute([$name, $id, $branchId]);
        } else {
            $this->db->prepare("INSERT INTO areas (branch_id, area_name, status) VALUES (?, ?, 1)")
                ->execute([$branchId, $name]);
        }
        return 'Đã lưu khu vực.';
    }

    public function saveTable(int $branchId, int $id, int $areaId, string $name, string $type): string {
        if ($areaId <= 0 || $name === '' || !in_array($type, ['dine_in', 'takeaway', 'online'], true)) {
            throw new RuntimeException('Thông tin bàn không hợp lệ.', 422);
        }
        $this->db->beginTransaction();
        try {
        // Cả khu vực đích lẫn bàn nguồn phải thuộc chi nhánh của phiên đăng nhập.
        $area = $this->db->prepare("SELECT id FROM areas WHERE id = ? AND branch_id = ? AND status = 1 FOR UPDATE");
        $area->execute([$areaId, $branchId]);
        if (!$area->fetchColumn()) {
            throw new RuntimeException('Khu vực không thuộc chi nhánh hoặc đã khóa.', 403);
        }
        $duplicate = $this->db->prepare("SELECT id FROM tables WHERE area_id=? AND LOWER(TRIM(table_name))=LOWER(TRIM(?)) AND id<>? LIMIT 1");
        $duplicate->execute([$areaId,$name,$id]);
        if ($duplicate->fetchColumn()) throw new RuntimeException('Tên bàn đã tồn tại trong khu vực. Vui lòng nhập tên khác.',422);
        if ($id > 0) {
            $exists = $this->db->prepare("SELECT t.id FROM tables t INNER JOIN areas a ON a.id=t.area_id WHERE t.id=? AND a.branch_id=?");
            $exists->execute([$id, $branchId]);
            if (!$exists->fetchColumn()) {
                throw new RuntimeException('Không tìm thấy bàn để cập nhật.', 404);
            }
            $this->db->prepare(
                "UPDATE tables t INNER JOIN areas a ON a.id=t.area_id
                 SET t.area_id=?, t.table_name=?, t.table_type=?, t.is_active=1
                 WHERE t.id=? AND a.branch_id=?"
            )->execute([$areaId, $name, $type, $id, $branchId]);
        } else {
            $this->db->prepare("INSERT INTO tables (area_id, table_name, table_type, status, is_active) VALUES (?, ?, ?, 0, 1)")
                ->execute([$areaId, $name, $type]);
        }
        $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return 'Đã lưu bàn.';
    }

    public function deleteTable(int $branchId, int $id): string {
        if ($id <= 0) {
            throw new RuntimeException('ID bàn không hợp lệ.', 422);
        }
        $query = $this->db->prepare("SELECT t.id, t.status, t.active_cart_json FROM tables t INNER JOIN areas a ON a.id=t.area_id WHERE t.id=? AND a.branch_id=?");
        $query->execute([$id, $branchId]);
        $table = $query->fetch(PDO::FETCH_ASSOC);
        if (!$table) {
            throw new RuntimeException('Bàn không thuộc chi nhánh.', 404);
        }
        // Bàn có lịch sử hoặc giỏ hàng đang hoạt động chỉ được khóa, không xóa vật lý.
        $deps = $this->db->prepare("SELECT (SELECT COUNT(*) FROM orders WHERE table_id=?) + (SELECT COUNT(*) FROM reservations WHERE table_id=?)");
        $deps->execute([$id, $id]);
        if ((int)$deps->fetchColumn() > 0 || (int)$table['status'] !== 0 || !empty($table['active_cart_json'])) {
            $this->db->prepare("UPDATE tables SET is_active=0 WHERE id=?")->execute([$id]);
            return 'Bàn đã có dữ liệu đơn/đặt chỗ nên được khóa thay vì xóa.';
        }
        $this->db->prepare("DELETE FROM tables WHERE id=?")->execute([$id]);
        return 'Đã xóa bàn.';
    }

    public function deleteArea(int $branchId, int $id): string {
        if ($id <= 0) {
            throw new RuntimeException('ID khu vực không hợp lệ.', 422);
        }

        // Cập nhật khu vực và các bàn trong cùng giao dịch, tránh trạng thái nửa chừng.
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare("SELECT id FROM areas WHERE id=? AND branch_id=? FOR UPDATE");
            $query->execute([$id, $branchId]);
            if (!$query->fetchColumn()) {
                throw new RuntimeException('Khu vực không thuộc chi nhánh.', 404);
            }
            $deps = $this->db->prepare(
                "SELECT (SELECT COUNT(*) FROM orders o INNER JOIN tables t ON t.id=o.table_id WHERE t.area_id=?)
                 + (SELECT COUNT(*) FROM reservations r INNER JOIN tables t ON t.id=r.table_id WHERE t.area_id=?)
                 + (SELECT COUNT(*) FROM tables t WHERE t.area_id=? AND (t.status <> 0 OR t.active_cart_json IS NOT NULL))"
            );
            $deps->execute([$id, $id, $id]);
            if ((int)$deps->fetchColumn() > 0) {
                $this->db->prepare("UPDATE areas SET status=0 WHERE id=?")->execute([$id]);
                $this->db->prepare("UPDATE tables SET is_active=0 WHERE area_id=?")->execute([$id]);
                $message = 'Khu vực đã có dữ liệu phát sinh nên được khóa cùng các bàn thay vì xóa.';
            } else {
                $this->db->prepare("DELETE FROM tables WHERE area_id=?")->execute([$id]);
                $this->db->prepare("DELETE FROM areas WHERE id=?")->execute([$id]);
                $message = 'Đã xóa khu vực.';
            }
            $this->db->commit();
            return $message;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
