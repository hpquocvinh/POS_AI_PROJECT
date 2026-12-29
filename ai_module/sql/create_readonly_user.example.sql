-- Chạy bằng tài khoản MariaDB có quyền quản trị trong database pos_ai_db.
-- Thay CHANGE_ME bằng mật khẩu mạnh trước khi chạy.
CREATE USER IF NOT EXISTS 'pos_ai_reader'@'127.0.0.1' IDENTIFIED BY 'CHANGE_ME_READ_ONLY_PASSWORD';
GRANT SELECT ON pos_ai_db.* TO 'pos_ai_reader'@'127.0.0.1';
FLUSH PRIVILEGES;
