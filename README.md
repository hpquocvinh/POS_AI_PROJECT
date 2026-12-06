# SMART F&B POS & AI System

Hệ thống quản lý bán hàng và vận hành dành cho ngành F&B (Food & Beverage), tích hợp các nghiệp vụ quản lý bán hàng POS, sản phẩm, nguyên liệu, kho hàng, chi nhánh, nhân viên, khách hàng và báo cáo thống kê. Dự án được xây dựng với kiến trúc PHP MVC, sử dụng MySQL/MariaDB để lưu trữ dữ liệu và định hướng tích hợp AI nhằm hỗ trợ phân tích xu hướng kinh doanh, dự báo doanh số và nhu cầu nguyên liệu.

---

## 1. Công nghệ sử dụng

- **Backend:** PHP 8, kiến trúc MVC, Front Controller, PDO Prepared Statements.
- **Database:** MySQL / MariaDB.
- **Frontend:** HTML5, CSS3, Bootstrap 5, JavaScript ES6, Fetch API.
- **Biểu đồ và thống kê:** ApexCharts.
- **Icons:** Font Awesome 6.
- **AI / Machine Learning:** Python, định hướng sử dụng Prophet và các phương pháp học máy để phân tích, dự báo.
- **Web Server:** Apache (XAMPP / Laragon).

---

## 2. Cấu trúc dự án

```text
POS_AI_PROJECT/
├── ai_module/              # Phân hệ AI và dự báo
├── docs/                   # Tài liệu thiết kế, sơ đồ UML, ERD
└── web-pos/                # Mã nguồn ứng dụng POS
    ├── app/
    │   ├── Controllers/    # Xử lý nghiệp vụ hệ thống
    │   ├── Core/           # Core Framework, Router, Controller, Database
    │   ├── Models/         # Truy vấn và xử lý dữ liệu
    │   └── Views/          # Giao diện POS và trang quản trị
    ├── config/             # Cấu hình hệ thống và kết nối CSDL
    └── public/             # Điểm truy cập, CSS, JS, hình ảnh
```

---

## 3. Các phân hệ và chức năng chính

### 3.1. Phân hệ bán hàng POS đa kênh

Hỗ trợ quản lý và xử lý đơn hàng theo nhiều hình thức bán hàng:

- **Dine-in (Tại chỗ):**
  - Quản lý khu vực và sơ đồ bàn.
  - Theo dõi trạng thái bàn.
  - Hỗ trợ gộp bàn, gộp hóa đơn và chuyển bàn.
  - Quản lý đơn hàng theo bàn.

- **Takeaway (Mang về):**
  - Quản lý đơn hàng mang về.
  - Theo dõi trạng thái chế biến và hoàn thành món.
  - Hỗ trợ quy trình gọi khách nhận món.

- **Online App (Đơn hàng ứng dụng):**
  - Hỗ trợ nghiệp vụ tiếp nhận và quản lý đơn hàng từ các nền tảng như GrabFood, ShopeeFood.
  - Quản lý mã đơn hàng và thông tin giao nhận.
  - Hỗ trợ xử lý chiết khấu và doanh thu thực nhận theo kênh bán hàng.

- **Quản lý sản phẩm trên POS:**
  - Hiển thị sản phẩm theo danh mục.
  - Hỗ trợ lựa chọn modifier và tùy chỉnh sản phẩm.
  - Quản lý combo động và đồng bộ với giao diện bán hàng.
  - Tính toán nguyên liệu dựa trên sản phẩm và các lựa chọn đi kèm.

### 3.2. Quản lý sản phẩm và danh mục

- Quản lý thông tin sản phẩm.
- Thêm, sửa và cập nhật danh mục sản phẩm.
- Quản lý giá bán và thông tin hiển thị.
- Quản lý modifier và các tùy chọn sản phẩm.
- Quản lý combo sản phẩm.
- Liên kết sản phẩm với nguyên liệu và công thức chế biến.
- Kiểm soát quyền thao tác theo vai trò người dùng.

### 3.3. Quản lý nguyên liệu và kho hàng

- Quản lý danh mục nguyên liệu.
- Theo dõi số lượng tồn kho.
- Quản lý nhập kho và xuất kho.
- Theo dõi thông tin lô nguyên liệu.
- Quản lý ngày nhập và hạn sử dụng.
- Kiểm soát nguyên liệu hết hạn.
- Ghi nhận lịch sử biến động kho.
- Tự động tính toán và trừ nguyên liệu theo nghiệp vụ bán hàng.
- Hỗ trợ xử lý hoàn nguyên liệu.
- Áp dụng nguyên tắc FEFO (First Expired, First Out), ưu tiên sử dụng nguyên liệu có hạn sử dụng gần nhất.
- Theo dõi tồn kho và báo cáo nguyên liệu phục vụ vận hành.

### 3.4. Quản lý chi nhánh

- Hỗ trợ quản lý dữ liệu vận hành theo chi nhánh.
- Xác định ngữ cảnh chi nhánh khi thực hiện nghiệp vụ POS.
- Hỗ trợ phân biệt dữ liệu tồn kho và hoạt động vận hành giữa các chi nhánh.
- Tạo nền tảng cho việc quản lý tập trung toàn hệ thống.

### 3.5. Quản lý khu vực và bàn

- Quản lý danh sách khu vực trong cửa hàng.
- Thêm, sửa và xóa khu vực.
- Quản lý danh sách bàn theo khu vực.
- Thêm, sửa và xóa bàn.
- Khóa và mở khóa bàn.
- Theo dõi trạng thái bàn.
- Kết nối thông tin bàn với đơn hàng và nghiệp vụ đặt chỗ.

### 3.6. Quản lý khách hàng và CRM

- Quản lý thông tin khách hàng.
- Tra cứu khách hàng theo số điện thoại.
- Theo dõi lịch sử giao dịch.
- Hỗ trợ quản lý khách hàng thân thiết.
- Tích điểm và quản lý hạng thành viên.
- Quản lý thông tin phục vụ chăm sóc khách hàng.

### 3.7. Quản lý đặt bàn và đơn hàng

- Tiếp nhận và quản lý thông tin đặt bàn.
- Theo dõi trạng thái đặt chỗ.
- Quản lý danh sách đơn hàng.
- Theo dõi trạng thái xử lý đơn hàng.
- Hỗ trợ quy trình yêu cầu hủy đơn.
- Phân quyền duyệt hủy đơn cho Admin/Manager.
- Kiểm soát thời gian và trạng thái xử lý yêu cầu hủy.

### 3.8. Quản lý ca làm việc

- Mở ca và đóng ca.
- Quản lý trạng thái ca làm việc.
- Kiểm kê tiền mặt đầu ca và cuối ca.
- Tổng hợp doanh thu theo phương thức thanh toán.
- Theo dõi doanh thu theo từng ca.
- Xử lý trường hợp ca chưa được kết thúc.
- Kiểm soát điều kiện vận hành liên quan đến trạng thái ca.

### 3.9. Phân quyền và quản trị hệ thống

- Phân quyền theo vai trò người dùng.
- Quản lý tài khoản nhân viên.
- Phân biệt quyền thao tác giữa Admin, Manager và nhân viên.
- Kiểm tra quyền ở phía backend.
- Kiểm soát các thao tác thêm, sửa, xóa và phê duyệt.
- Hạn chế truy cập các chức năng không thuộc quyền hạn.

### 3.10. Báo cáo và thống kê

- Thống kê doanh thu bán hàng.
- Thống kê sản phẩm bán chạy (Best Seller).
- Tổng hợp Top 10 sản phẩm theo dữ liệu đơn hàng.
- Báo cáo hoạt động theo ca.
- Báo cáo nhập, xuất và tồn kho.
- Theo dõi biến động nguyên liệu.
- Hỗ trợ biểu đồ trực quan hóa dữ liệu.
- Xuất hóa đơn PDF và tra cứu thông tin đơn hàng.

### 3.11. Cấu hình và tiện ích hệ thống

- Cấu hình kết nối cơ sở dữ liệu.
- Quản lý cấu hình đường dẫn thông qua `BASE_URL`.
- Hỗ trợ triển khai trong các môi trường localhost khác nhau.
- Sử dụng PDO Prepared Statements để xử lý truy vấn cơ sở dữ liệu.
- Cải thiện thông báo và phản hồi trong quá trình thao tác.
- Quản lý hình ảnh và tài nguyên giao diện.

---

## 4. Phân hệ AI và phân tích dữ liệu (Đang phát triển)

Dự án định hướng tích hợp AI nhằm hỗ trợ người quản lý đưa ra quyết định dựa trên dữ liệu kinh doanh thực tế.

**Module 1: Phân tích xu hướng và đề xuất combo**

- Phân tích dữ liệu sản phẩm được mua cùng nhau.
- Khai thác mối liên hệ giữa các sản phẩm.
- Đề xuất combo dựa trên thuật toán Market Basket Analysis.
- Sử dụng các chỉ số Confidence và Lift để đánh giá mức độ liên kết giữa sản phẩm.
- Hỗ trợ nhận diện xu hướng mua hàng và cơ hội bán thêm.

**Module 2: Dự báo doanh số và đề xuất nhập nguyên liệu**

- Phân tích dữ liệu doanh thu và lịch sử bán hàng.
- Dự báo nhu cầu tiêu thụ sản phẩm.
- Ước tính nhu cầu nguyên liệu dựa trên công thức chế biến (BOM).
- Đề xuất kế hoạch nhập nguyên liệu.
- Đánh giá độ chính xác dự báo bằng MAPE và MAE.

---

## 5. Hướng dẫn cài đặt và khởi chạy

### 5.1. Yêu cầu hệ thống

- PHP >= 8.0.
- MySQL / MariaDB >= 10.4.
- Apache Web Server.
- XAMPP hoặc Laragon.
- Trình duyệt web hiện đại.

### 5.2. Clone repository

```bash
git clone https://github.com/hpquocvinh/POS_AI_PROJECT.git
cd POS_AI_PROJECT
```

### 5.3. Cấu hình cơ sở dữ liệu

1. Khởi động Apache và MySQL.
2. Truy cập phpMyAdmin.
3. Tạo cơ sở dữ liệu có tên `pos_ai_db`.
4. Import file SQL cơ sở dữ liệu tương ứng với phiên bản dự án.
5. Cập nhật thông tin kết nối tại file cấu hình `web-pos/config/database.php`.

Ví dụ cấu hình:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'pos_ai_db');
```

Lưu ý: Tên hằng số cấu hình cần phù hợp với nội dung thực tế trong file `database.php` của source.

### 5.4. Khởi chạy ứng dụng

Đặt thư mục dự án trong thư mục `htdocs` của XAMPP và truy cập:

```text
http://localhost/POS_AI_PROJECT/web-pos/public/pos
```

---

## 6. Định hướng phát triển tiếp theo

- Hoàn thiện công thức nguyên liệu BOM cho toàn bộ sản phẩm.
- Chuẩn hóa quản lý nguyên liệu và tồn kho riêng theo từng chi nhánh.
- Hoàn thiện quy trình FEFO và kiểm soát hạn sử dụng.
- Xây dựng sơ đồ bàn và khu vực riêng cho từng chi nhánh.
- Phát triển Dashboard trung tâm tổng hợp dữ liệu toàn hệ thống.
- Hoàn thiện hai module AI về phân tích xu hướng, đề xuất combo và dự báo nhu cầu nguyên liệu.
- Tiếp tục kiểm thử, tối ưu hiệu năng và nâng cao tính ổn định của hệ thống.

---

## 7. Tác giả

**SMART F&B POS & AI System**

Developed by **Ho Phan Quoc Vinh**

2026