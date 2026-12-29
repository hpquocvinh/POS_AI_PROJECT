-- Yêu cầu hủy đặt bàn: giữ nguyên lịch sử và không hủy lịch ngay khi nhân viên gửi yêu cầu.
CREATE TABLE IF NOT EXISTS reservation_cancel_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT NOT NULL,
  branch_id INT NOT NULL,
  requested_by INT DEFAULT NULL,
  requested_by_name VARCHAR(120) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  reviewed_by INT DEFAULT NULL,
  reviewed_by_name VARCHAR(120) DEFAULT NULL,
  review_reason VARCHAR(255) DEFAULT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_res_cancel_reservation (reservation_id),
  KEY idx_res_cancel_branch_status (branch_id, status),
  KEY idx_res_cancel_requested_at (requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
