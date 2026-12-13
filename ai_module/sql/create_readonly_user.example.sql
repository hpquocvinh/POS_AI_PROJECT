-- Chạy bằng tài khoản quản trị MariaDB. Thay mật khẩu mẫu trước khi chạy.
-- User AI chỉ có quyền SELECT, không được sửa dữ liệu POS.
CREATE USER IF NOT EXISTS 'pos_ai_reader'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_A_LONG_RANDOM_PASSWORD';
GRANT SELECT ON pos_ai_db.* TO 'pos_ai_reader'@'127.0.0.1';
FLUSH PRIVILEGES;
