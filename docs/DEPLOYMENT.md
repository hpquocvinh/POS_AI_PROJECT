# Triển khai SMART F&B POS

## Chuẩn bị
- Chốt commit và chạy kiểm tra tự động. Sao lưu MariaDB và ảnh; xác minh phục hồi vào database riêng trước khi chuyển.
- Cài PHP/PDO MySQL, MariaDB, Python/venv, web server. Đặt thông tin kết nối ứng dụng từ biến môi trường hoặc file riêng ngoài web root; dùng tài khoản MariaDB riêng cho thao tác nghiệp vụ, tài khoản SELECT riêng cho AI.
- Đặt DocumentRoot web_pos/public; chuyển đường dẫn không phải tệp/thư mục vào index.php; cấm directory listing và thực thi tập lệnh trong uploads. Không công khai config, database, .git, .env.

## Cấu hình dịch vụ
- Web: APP_ENV=production, BASE_URL=https://<ten-mien>, DB_NAME=pos_ai_db, tài khoản DB khác root, mật khẩu, AI_API_KEY và AI_API_URL. PHP session cookie phải secure qua HTTPS.
- Python chạy trong ai_module bằng uvicorn qua service quản lý tiến trình; chỉ bind loopback hoặc mạng riêng. Dùng DB_NAME trùng Web, read-only, AI_API_KEY trùng Web. /health kiểm tra nội bộ, có database_connected=true. Không mở cổng Python công khai.
- Thiết lập TLS thật, không tắt xác minh chứng chỉ. Nếu reverse proxy kết thúc TLS, cấu hình web server chỉ tin proxy do quản trị viên chỉ định.
- Sử dụng database nghiệp vụ được quản trị viên cho phép, tránh dữ liệu khách hàng thật khi mời người dùng đánh giá. Thư mục uploads lưu riêng/persistent; cấp ghi có giới hạn. Tạo lịch sao lưu, giám sát lỗi và dung lượng.

## Kiểm tra sau triển khai
Đăng nhập bốn vai trò; từ chối URL vượt quyền, POST không CSRF; kiểm tra chi nhánh, khách, bàn, ca, giao dịch, hoàn/hủy, tồn và điểm; kiểm tra 7/14/30 ngày và Excel/PDF; kiểm tra thời gian phản hồi trên host thật. Chỉ xác nhận kết quả khi có log hoặc minh chứng. Mã QR là mô phỏng, không nhận tiền thật qua chức năng này.

## Khôi phục
Dừng giao dịch ghi, xác định sự cố và commit ổn định. Khôi phục code, cấu hình riêng và ảnh. Nếu có migration ảnh hưởng dữ liệu, phục hồi DB/ảnh nhất quán từ backup sau khi xác nhận mất dữ liệu phát sinh; không tự ghi đè database đang vận hành.

## Triển khai trên máy chủ Linux (Apache + MariaDB + FastAPI)
Môi trường tham chiếu là Linux có quyền quản trị và hỗ trợ tiến trình nền. Hosting PHP chỉ có shared hosting không đủ nếu không có dịch vụ Python riêng. Không giả định gói miễn phí nào đáp ứng các điều kiện.

1. Cài Apache/PHP 8 (PDO MySQL), MariaDB, Python 3, venv, Git và công cụ cấp TLS. Clone repository vào thư mục như /srv/smartfnb. Sao lưu dữ liệu cũ; trên DB mới tạo schema từ database/schema.sql và import bản dữ liệu demo đã loại thông tin riêng tư một lần (không nhập schema đè lên database hiện hữu). Kiểm tra tài khoản, khóa ngoại và migration trước khi mở đăng nhập.
2. Tạo tài khoản DB cho PHP giới hạn trong pos_ai_db; cấp SELECT riêng cho AI. Không dùng root. Điền web_pos/config/local.php từ local.example.php; đặt APP_ENV=production, BASE_URL=https://tên-miền, AI_API_URL=http://127.0.0.1:8000, DB và khóa AI riêng. Tạo ai_module/.env với DB read-only và cùng AI_API_KEY. Quyền đọc file chỉ dành cho chủ sở hữu và tiến trình cần dùng, không đưa bí mật lên Git.
3. Trong ai_module: python3 -m venv .venv; .venv/bin/python -m pip install -r requirements.txt. Cấu hình systemd để chạy dưới user riêng. Ví dụ, sửa User, đường dẫn và quyền trước khi enable:
```ini
[Unit]
Description=SMART F&B AI
After=network.target mariadb.service
[Service]
User=smartai
WorkingDirectory=/srv/smartfnb/ai_module
ExecStart=/srv/smartfnb/ai_module/.venv/bin/python -m uvicorn app.main:app --host 127.0.0.1 --port 8000
Restart=on-failure
RestartSec=5
[Install]
WantedBy=multi-user.target
```
4. Apache định cấu hình VirtualHost cho tên miền với DocumentRoot /srv/smartfnb/web_pos/public, Directory AllowOverride All, Require all granted và Options -Indexes. Bật mod_rewrite, cấp TLS hợp lệ rồi chuyển HTTP sang HTTPS. Cấp ghi chỉ thư mục uploads và thư mục riêng cho session/log; không cấp thực thi script trong uploads. Kiểm tra cổng 3306/8000 không công khai.
5. Kiểm tra AI bằng curl http://127.0.0.1:8000/health trên máy chủ, đăng nhập bằng tài khoản demo, kiểm thử liên kết nội bộ và truy cập trực tiếp URL bị cấm. Thực hiện kiểm thử HTTP trong một DB riêng/demo với tài khoản giới hạn. Kiểm tra Excel mở được và PDF in được; đối chiếu tồn, doanh thu, điểm và ca. Kiểm tra hai tab POS khác chi nhánh không thể ghi sai chi nhánh.
6. Khi cập nhật, ghi lại commit, chạy CI, sao lưu DB/ảnh và cấu hình ngoài mã nguồn; chỉ triển khai khi kiểm thử đạt. Lưu log, thời điểm triển khai, URL thật và kết quả vào hồ sơ triển khai. Không đưa thông tin riêng tư hoặc khóa thật vào báo cáo.

Các bước cần được thực hiện và kiểm tra trên môi trường đã chọn; tài liệu không xác nhận hệ thống đã được triển khai trực tuyến.
