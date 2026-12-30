<?php
// app/Models/StaffModel.php

class StaffModel {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Lấy thông tin user kèm tên chi nhánh phục vụ đăng nhập
     */
    public function getUserByUsernameWithBranch($username) {
        $sql = "SELECT u.*, b.branch_name, b.branch_code
                FROM users u
                LEFT JOIN branches b ON u.branch_id = b.id
                WHERE u.username = :username
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':username' => $username]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updateLastLogin($userId) {
        $stmt = $this->db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id");
        $stmt->execute([':id' => $userId]);
    }

    /**
     * Lấy danh sách tất cả chi nhánh
     */
    public function getAllBranches($onlyActive = false) {
        $sql = "SELECT b.*,
                (SELECT COUNT(*) FROM users u WHERE u.branch_id = b.id AND u.status = 1) AS active_staff_count
                FROM branches b";
        if ($onlyActive) {
            $sql .= " WHERE b.status = 1";
        }
        $sql .= " ORDER BY b.id ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getBranchById($id) {
        $stmt = $this->db->prepare("SELECT * FROM branches WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy danh sách nhân viên kèm hiệu suất bán hàng & số ca làm việc
     */
    public function getStaffList($branchId = 0, $keyword = '', $roleFilter = '', $statusFilter = '') {
        $where = ["1=1"];
        $params = [];

        if ($branchId > 0) {
            $where[] = "u.branch_id = :branch_id";
            $params[':branch_id'] = (int)$branchId;
        }
        if ($keyword !== '') {
            $where[] = "(u.fullname LIKE :kw OR u.username LIKE :kw OR u.staff_code LIKE :kw OR u.phone LIKE :kw)";
            $params[':kw'] = '%' . $keyword . '%';
        }
        if ($roleFilter !== '') {
            $where[] = "u.role = :role";
            $params[':role'] = $roleFilter;
        }
        if ($statusFilter !== '') {
            $where[] = "u.status = :status";
            $params[':status'] = (int)$statusFilter;
        }

        $sql = "SELECT u.id, u.staff_code, u.username, u.fullname, u.phone, u.role, u.is_shift_lead, u.branch_id, u.status, u.last_login, u.created_at,
                    b.branch_name, b.branch_code,
                    (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id AND o.order_status = 'completed') AS total_orders,
                    (SELECT COALESCE(SUM(o.final_amount), 0) FROM orders o WHERE o.user_id = u.id AND o.order_status = 'completed') AS total_revenue,
                    (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id AND o.order_status IN ('cancelled','refunded')) AS cancelled_orders
                FROM users u
                LEFT JOIN branches b ON u.branch_id = b.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY FIELD(u.role, 'admin', 'manager', 'cashier'), u.status DESC, u.id ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy chi tiết hồ sơ 1 nhân viên + lịch sử ca + nhật ký thao tác gần nhất
     */
    public function getStaffDetail($staffId, $branchId = 0) {
        $staffId = (int)$staffId;
        $branchId = (int)$branchId;
        // Chỉ chọn các trường phục vụ hồ sơ; không lấy password hay dữ liệu audit thô.
        $sql = "SELECT u.id, u.staff_code, u.username, u.fullname, u.role,
                    u.is_shift_lead, u.branch_id, u.status, b.branch_name, b.branch_code
                FROM users u LEFT JOIN branches b ON u.branch_id = b.id WHERE u.id = ?";
        $params = [$staffId];
        if ($branchId > 0) {
            $sql .= " AND u.branch_id = ?";
            $params[] = $branchId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $staff = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$staff) return null;

        // Mỗi câu lệnh dùng tham số riêng, giới hạn chi nhánh ở chính truy vấn.
        $orderSql = "SELECT COUNT(CASE WHEN order_status = 'completed' THEN 1 END) AS completed_orders,
                COALESCE(SUM(CASE WHEN order_status = 'completed' THEN final_amount ELSE 0 END), 0) AS total_sales,
                COUNT(CASE WHEN order_status IN ('cancelled','refunded') THEN 1 END) AS cancelled_orders
                FROM orders WHERE user_id = ?";
        $orderParams = [$staffId];
        if ($branchId > 0) {
            $orderSql .= " AND branch_id = ?";
            $orderParams[] = $branchId;
        }
        $statStmt = $this->db->prepare($orderSql);
        $statStmt->execute($orderParams);
        $staff['stats'] = $statStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // Ca đã có user_id phải theo đúng tài khoản; mã cũ chỉ dùng cho ca chưa gán user_id.
        $shiftSql = "SELECT id, shift_name, start_time, end_time, total_revenue, status
                FROM shifts WHERE (user_id = ?";
        $shiftParams = [$staffId];
        $legacyIds = array_values(array_unique(array_filter(
            [(string)($staff['staff_code'] ?? ''), (string)($staff['username'] ?? '')],
            static fn($value) => $value !== ''
        )));
        if ($legacyIds) {
            $shiftSql .= " OR (user_id IS NULL AND cashier_id IN (" .
                implode(',', array_fill(0, count($legacyIds), '?')) . "))";
            $shiftParams = array_merge($shiftParams, $legacyIds);
        }
        $shiftSql .= ")";
        if ($branchId > 0) {
            $shiftSql .= " AND branch_id = ?";
            $shiftParams[] = $branchId;
        }
        $shiftStmt = $this->db->prepare($shiftSql . " ORDER BY id DESC LIMIT 10");
        $shiftStmt->execute($shiftParams);
        $staff['recent_shifts'] = $shiftStmt->fetchAll(PDO::FETCH_ASSOC);

        $logSql = "SELECT a.id, a.summary, a.created_at, a.module, a.severity, a.target_code,
                    b.branch_name FROM audit_logs a LEFT JOIN branches b ON a.branch_id = b.id
                    WHERE a.user_id = ?";
        $logParams = [$staffId];
        if ($branchId > 0) {
            $logSql .= " AND a.branch_id = ?";
            $logParams[] = $branchId;
        }
        $logStmt = $this->db->prepare($logSql . " ORDER BY a.id DESC LIMIT 20");
        $logStmt->execute($logParams);
        $staff['recent_logs'] = $logStmt->fetchAll(PDO::FETCH_ASSOC);
        return $staff;
    }

    /**
     * Tạo mới hoặc cập nhật tài khoản nhân viên
     */
   public function saveStaff($data) {
        $id       = (int)($data['id'] ?? 0);
        $username = trim($data['username'] ?? '');
        $fullname = trim($data['fullname'] ?? '');
        $phoneRaw = preg_replace('/[\s\.\-]+/', '', trim($data['phone'] ?? ''));
        $role     = in_array($data['role'] ?? '', ['admin', 'manager', 'cashier'], true) ? $data['role'] : 'cashier';
        $branchId = (int)($data['branch_id'] ?? 1);
        $status   = isset($data['status']) ? (int)$data['status'] : 1;
        $isShiftLead = ($role === 'cashier' && !empty($data['is_shift_lead'])) ? 1 : 0;
        $password = (string)($data['password'] ?? '');
        if ($password!=='' && (strlen($password)<8 || strlen($password)>72 || strpos($password,chr(0))!==false)) return ['success'=>false,'message'=>'Mật khẩu cần từ 8 đến 72 byte, không chứa ký tự rỗng.'];
        if (!in_array($status,[0,1],true)) return ['success'=>false,'message'=>'Trạng thái tài khoản không hợp lệ.'];
        $branch=$this->getBranchById($branchId);
        if (!$branch || (int)$branch['status']!==1) return ['success'=>false,'message'=>'Vui lòng chọn chi nhánh đang hoạt động.'];
        if ($id>0) {
            $exists=$this->db->prepare('SELECT id, phone, status FROM users WHERE id=?');
            $exists->execute([$id]);
            $existing=$exists->fetch(PDO::FETCH_ASSOC);
            if (!$existing) return ['success'=>false,'message'=>'Không tìm thấy tài khoản.'];
            $status=(int)$existing['status'];
        }

        if ($username === '' || $fullname === '') {
            return ['success' => false, 'message' => 'Tên đăng nhập và Họ tên không được để trống!'];
        }

        // Chuẩn hóa +84 về đầu 0 và kiểm tra định dạng SĐT Việt Nam (10 chữ số, đầu 03/05/07/08/09)
        $phone = $phoneRaw;
        if ($id>0 && $phoneRaw===preg_replace('/[\s\.\-]+/','',(string)$existing['phone'])) {
            $phone=$existing['phone'];
        } elseif ($phone !== '') {
            if (strpos($phone, '+84') === 0) {
                $phone = '0' . substr($phone, 3);
            } elseif (strpos($phone, '84') === 0 && strlen($phone) === 11) {
                $phone = '0' . substr($phone, 2);
            }

            if (!preg_match('/^(03|05|07|08|09)[0-9]{8}$/', $phone)) {
                return [
                    'success' => false,
                    'message' => 'Số điện thoại không hợp lệ! Vui lòng nhập đúng 10 chữ số di động Việt Nam (bắt đầu bằng 03, 05, 07, 08 hoặc 09).'
                ];
            }

            // Kiểm tra trùng SĐT với nhân viên khác
            $chkPhone = $this->db->prepare("SELECT id, fullname FROM users WHERE phone = :phone AND id != :id AND status = 1 LIMIT 1");
            $chkPhone->execute([':phone' => $phone, ':id' => $id]);
            if ($dupUser = $chkPhone->fetch(PDO::FETCH_ASSOC)) {
                return [
                    'success' => false,
                    'message' => "Số điện thoại '{$phone}' đã được đăng ký cho nhân viên {$dupUser['fullname']}!"
                ];
            }
        } else {
            $phone = null;
        }

        if ($id > 0 && $password !== '' && strlen($password) < 8) {
            return ['success' => false, 'message' => 'Mật khẩu mới phải có ít nhất 8 ký tự!'];
        }

        // Kiểm tra trùng username
        $chk = $this->db->prepare("SELECT id FROM users WHERE username = :username AND id != :id LIMIT 1");
        $chk->execute([':username' => $username, ':id' => $id]);
        if ($chk->fetch()) {
            return ['success' => false, 'message' => "Tên đăng nhập '{$username}' đã tồn tại trên hệ thống!"];
        }

        if ($id > 0) {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $sql = "UPDATE users SET username = :username, password = :password, fullname = :fullname, phone = :phone, role = :role, is_shift_lead = :is_shift_lead, branch_id = :branch_id, status = :status WHERE id = :id";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([
                    ':username' => $username, ':password' => $hash, ':fullname' => $fullname,
                    ':phone' => $phone, ':role' => $role, ':is_shift_lead' => $isShiftLead, ':branch_id' => $branchId, ':status' => $status, ':id' => $id
                ]);
            } else {
                $sql = "UPDATE users SET username = :username, fullname = :fullname, phone = :phone, role = :role, is_shift_lead = :is_shift_lead, branch_id = :branch_id, status = :status WHERE id = :id";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([
                    ':username' => $username, ':fullname' => $fullname,
                    ':phone' => $phone, ':role' => $role, ':is_shift_lead' => $isShiftLead, ':branch_id' => $branchId, ':status' => $status, ':id' => $id
                ]);
            }
            return ['success' => true, 'id' => $id, 'is_new' => false, 'message' => 'Đã cập nhật thông tin nhân viên!'];
        } else {
            if ($password === '' || strlen($password) < 8) {
                return ['success' => false, 'message' => 'Mật khẩu tài khoản mới phải có ít nhất 8 ký tự!'];
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $sql = "INSERT INTO users (username, password, fullname, phone, role, is_shift_lead, branch_id, status, created_at)
                    VALUES (:username, :password, :fullname, :phone, :role, :is_shift_lead, :branch_id, :status, NOW())";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':username' => $username, ':password' => $hash, ':fullname' => $fullname,
                ':phone' => $phone, ':role' => $role, ':is_shift_lead' => $isShiftLead, ':branch_id' => $branchId, ':status' => $status
            ]);
            $newId = (int)$this->db->lastInsertId();
            $staffCode = 'NV' . str_pad($newId, 3, '0', STR_PAD_LEFT);
            $this->db->prepare("UPDATE users SET staff_code = :code WHERE id = :id")->execute([':code' => $staffCode, ':id' => $newId]);

            return ['success' => true, 'id' => $newId, 'staff_code' => $staffCode, 'is_new' => true, 'message' => "Đã tạo tài khoản nhân viên {$staffCode} thành công!"];
        }
    }
    /**
     * Bật/Tắt trạng thái hoạt động tài khoản nhân viên
     */
    public function staffBelongsToBranch($staffId, $branchId) {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE id = :id AND branch_id = :branch_id AND role = 'cashier'");
        $stmt->execute([':id' => (int)$staffId, ':branch_id' => (int)$branchId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function toggleStaffStatus($staffId, $branchId = 0, $desiredStatus = null) {
        $sql = "SELECT id, username, fullname, status FROM users WHERE id = :id";
        $params = [':id' => (int)$staffId];
        if ((int)$branchId > 0) {
            $sql .= " AND branch_id = :branch_id AND role = 'cashier'";
            $params[':branch_id'] = (int)$branchId;
        }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return ['success' => false, 'message' => 'Không tìm thấy nhân viên!'];
        }
        $newStatus = $desiredStatus === null ? (((int)$user['status'] === 1) ? 0 : 1) : (int)$desiredStatus;
        if (!in_array($newStatus, [0,1], true)) return ['success'=>false,'message'=>'Trạng thái không hợp lệ.'];
        $updateSql = "UPDATE users SET status = :st WHERE id = :id";
        $updateParams = [':st' => $newStatus, ':id' => (int)$staffId];
        if ((int)$branchId > 0) {
            $updateSql .= " AND branch_id = :branch_id AND role = 'cashier'";
            $updateParams[':branch_id'] = (int)$branchId;
        }
        $this->db->prepare($updateSql)->execute($updateParams);
        return ['success' => true, 'new_status' => $newStatus, 'user' => $user];
    }

    /**
     * Lưu thông tin Chi nhánh (Thêm mới / Cập nhật)
     */
    public function saveBranch($data) {
        $id      = (int)($data['id'] ?? 0);
        $code    = strtoupper(trim($data['branch_code'] ?? ''));
        $name    = trim($data['branch_name'] ?? '');
        $address = trim($data['address'] ?? '');
        $phone   = trim($data['phone'] ?? '');
        $status  = isset($data['status']) ? (int)$data['status'] : 1;

        if ($code === '' || $name === '') {
            return ['success' => false, 'message' => 'Mã chi nhánh và Tên chi nhánh không được để trống!'];
        }

        $chk = $this->db->prepare("SELECT id FROM branches WHERE branch_code = :code AND id != :id LIMIT 1");
        $chk->execute([':code' => $code, ':id' => $id]);
        if ($chk->fetch()) {
            return ['success' => false, 'message' => "Mã chi nhánh '{$code}' đã tồn tại!"];
        }

        if ($id > 0) {
            $sql = "UPDATE branches SET branch_code = :code, branch_name = :name, address = :address, phone = :phone, status = :status WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':code' => $code, ':name' => $name, ':address' => $address, ':phone' => $phone, ':status' => $status, ':id' => $id]);
            return ['success' => true, 'message' => 'Đã cập nhật thông tin chi nhánh!'];
        } else {
            $this->db->beginTransaction();
            try {
            $sql = "INSERT INTO branches (branch_code, branch_name, address, phone, status, created_at)
                    VALUES (:code, :name, :address, :phone, :status, NOW())";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':code' => $code, ':name' => $name, ':address' => $address, ':phone' => $phone, ':status' => $status]);
            $newBranchId = (int)$this->db->lastInsertId();

            // Tự động khởi tạo danh mục tồn kho rỗng (0) cho chi nhánh mới để sẵn sàng nhập hàng
            $this->db->prepare("INSERT IGNORE INTO branch_ingredient_stocks (branch_id, ingredient_id, stock_quantity)
                                SELECT :bid, id, 0 FROM ingredients")->execute([':bid' => $newBranchId]);

            $this->db->commit();
            return ['success' => true, 'message' => 'Đã thêm chi nhánh mới vào chuỗi!'];
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                if ($e instanceof PDOException && (string)$e->getCode()==='23000') return ['success'=>false,'message'=>'Mã chi nhánh đã tồn tại hoặc dữ liệu không hợp lệ.'];
                throw $e;
            }
        }
    }

    /**
     * Truy vấn Nhật ký giám sát thao tác nhân viên (Audit Logs) theo bộ lọc đa chiều
     */
    public function getAuditLogs($filters = [], $limit = 150) {
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['branch_id']) && (int)$filters['branch_id'] > 0) {
            $where[] = "a.branch_id = :branch_id";
            $params[':branch_id'] = (int)$filters['branch_id'];
        }
        if (!empty($filters['user_id']) && (int)$filters['user_id'] > 0) {
            $where[] = "a.user_id = :user_id";
            $params[':user_id'] = (int)$filters['user_id'];
        }
        if (!empty($filters['module'])) {
            $where[] = "LOWER(a.module) = :module";
            $params[':module'] = strtolower(trim($filters['module']));
        }
        if (!empty($filters['severity'])) {
            $where[] = "a.severity = :severity";
            $params[':severity'] = $filters['severity'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = "DATE(a.created_at) >= :date_from";
            $params[':date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = "DATE(a.created_at) <= :date_to";
            $params[':date_to'] = $filters['date_to'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = "(a.summary LIKE :kw1 OR a.target_code LIKE :kw2 OR a.actor_name LIKE :kw3)";
            $params[':kw1'] = $params[':kw2'] = $params[':kw3'] = '%' . $filters['keyword'] . '%';
        }

        $sql = "SELECT a.*, b.branch_name, b.branch_code, u.staff_code
                FROM audit_logs a
                LEFT JOIN branches b ON a.branch_id = b.id
                LEFT JOIN users u ON a.user_id = u.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY a.id DESC
                LIMIT " . (int)$limit;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}