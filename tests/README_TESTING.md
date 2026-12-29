# Hướng dẫn chạy bộ kiểm thử

## 1. Công cụ

- Python 3.10 trở lên và `pytest` để chạy kiểm thử thuật toán AI, kiểm tra hợp đồng mã nguồn.
- PHP CLI 8.0 trở lên để kiểm tra cú pháp toàn bộ tệp PHP.
- Node.js 18 trở lên để kiểm tra cú pháp JavaScript.
- MySQL/MariaDB và XAMPP để thực hiện các ca tích hợp/nghiệp vụ thủ công trên database kiểm thử.

## 2. Cài đặt môi trường kiểm thử Python

Tại thư mục gốc dự án:

```bash
python -m venv .venv-test
.venv-test\Scripts\activate
pip install -r ai_module/requirements.txt
pip install -r tests/requirements-dev.txt
```

## 3. Chạy toàn bộ kiểm thử

Windows:

```bat
run_tests.bat
```

Hoặc chạy riêng:

```bash
python -m pytest tests ai_module/tests -v
php -l web_pos/app/Controllers/OrderController.php
node --check web_pos/public/js/pos.js
node --check web_pos/public/js/order-manage.js
```

## 4. Đo độ phủ mã Python AI

```bash
python -m coverage run --source=ai_module/app -m pytest tests ai_module/tests
python -m coverage report -m
python -m coverage html
```

Báo cáo HTML được tạo tại `htmlcov/index.html`. Độ phủ này chỉ phản ánh phần mã Python được thực thi bởi unit test; không đại diện cho độ phủ giao diện PHP, JavaScript, database hay kiểm thử người dùng.

## 5. Kiểm thử tích hợp trên XAMPP

1. Sao lưu database kiểm thử trước khi chạy.
2. Import bản dump vào database kiểm thử riêng; không chạy thử trực tiếp trên dữ liệu đang vận hành.
3. Cấu hình `web_pos/config/local.php` và `ai_module/.env` từ các tệp mẫu.
4. Khởi động Apache, MySQL/MariaDB và dịch vụ Python AI.
5. Đăng nhập lần lượt bằng Admin, Manager và Cashier/Trưởng ca.
6. Chạy các ca `INT`, `UAT`, `RBAC` trong workbook `SMART_FNB_Test_Pack.xlsx`.
7. Ghi kết quả thực tế, ảnh chụp minh chứng, thời gian chạy và defect vào các sheet tương ứng.

## 6. Giới hạn

Các test tự động hiện tại bao gồm unit test thuật toán dự báo/Market Basket, kiểm tra logic bung Combo, kiểm tra hợp đồng mã nguồn và cú pháp PHP/JavaScript. Các luồng đăng nhập, quyền theo chi nhánh, ghi dữ liệu MySQL, giao diện trình duyệt, SMTP và thao tác người dùng vẫn cần chạy trên môi trường XAMPP thực tế. Không đánh dấu Pass cho các ca tích hợp nếu chưa thực thi.
