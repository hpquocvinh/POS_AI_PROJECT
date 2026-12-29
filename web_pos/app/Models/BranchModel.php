<?php
// Dữ liệu chi nhánh dùng cho thanh điều hướng chung.
class BranchModel {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function getActiveBranches(): array {
        $sql = "SELECT id, branch_code, branch_name FROM branches WHERE status = 1 ORDER BY id ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
}
