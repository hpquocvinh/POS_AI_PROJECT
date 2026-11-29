<?php
// app/Helpers/AuditLogger.php
// Tiện ích ghi nhận nhật ký thao tác nhân viên (Audit Log) toàn hệ thống

class AuditLogger {
    /**
     * Ghi nhận 1 hành động của nhân viên vào bảng audit_logs
     */
    public static function log($module, $action, $summary, $targetCode = null, $severity = 'normal', $detail = null, $branchId = null) {
        try {
            $conn = Database::getInstance();

            $user         = $_SESSION['user'] ?? [];
            $userId       = $user['id'] ?? null;
            $actorName    = $user['fullname'] ?? ($user['username'] ?? 'Hệ thống');
            $actorRole    = $user['role'] ?? 'system';
            $activeBranch = $branchId ?? ($_SESSION['current_branch_id'] ?? ($user['branch_id'] ?? 1));

            $detailJson = $detail !== null ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null;

            $sql = "INSERT INTO audit_logs 
                    (branch_id, user_id, actor_name, actor_role, module, action, severity, target_code, summary, detail_json, created_at)
                    VALUES 
                    (:branch_id, :user_id, :actor_name, :actor_role, :module, :action, :severity, :target_code, :summary, :detail_json, NOW())";

            $stmt = $conn->prepare($sql);
            $stmt->execute([
                ':branch_id'   => (int)$activeBranch,
                ':user_id'     => $userId,
                ':actor_name'  => $actorName,
                ':actor_role'  => $actorRole,
                ':module'      => $module,
                ':action'      => $action,
                ':severity'    => $severity,
                ':target_code' => $targetCode,
                ':summary'     => $summary,
                ':detail_json' => $detailJson
            ]);
        } catch (Throwable $e) {
            error_log("AuditLogger Error: " . $e->getMessage());
        }
    }
}