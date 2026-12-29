# SMART F&B POS & AI System

Hệ thống quản lý bán hàng và vận hành chuỗi cửa hàng F&B (Food & Beverage) tích hợp AI hỗ trợ phân tích và dự đoán nhu cầu bán hàng.

SMART F&B POS & AI System kết hợp nghiệp vụ bán hàng đa kênh, quản lý thực đơn, kho nguyên liệu, chi nhánh, nhân viên, khách hàng thân thiết và báo cáo trong một ứng dụng Web. Hệ thống được xây dựng theo kiến trúc PHP MVC kết hợp MySQL/MariaDB và dịch vụ phân tích dữ liệu Python FastAPI, hướng đến hỗ trợ nhà quản lý kiểm soát hoạt động kinh doanh và chủ động lập kế hoạch nhập hàng.

---

## 1. Công nghệ sử dụng

| Thành phần | Công nghệ |
| --- | --- |
| Backend | PHP 8, kiến trúc MVC, Front Controller, PDO |
| Database | MySQL / MariaDB, InnoDB |
| Frontend | HTML5, CSS3, Bootstrap 5, JavaScript ES6, Fetch API |
| Biểu đồ và trực quan hóa | ApexCharts |
| Biểu tượng | Font Awesome 6 |
| AI và phân tích dữ liệu | Python, FastAPI, PyMySQL, Market Basket Analysis, dự báo chuỗi thời gian |
| Web Server | Apache |
| Quản lý mã nguồn và CI | Git, GitHub, GitHub Actions |

---

## 2. Kiến trúc và cấu trúc dự án

### 2.1. Kiến trúc hệ thống

```mermaid
flowchart TD
    U["Người dùng / Trình duyệt"] --> P["Ứng dụng Web PHP MVC"]
    P --> C["Controller / Kiểm soát truy cập"]
    C --> M["Model / Nghiệp vụ"]
    C --> V["View / Giao diện"]
    M --> D[("MySQL / MariaDB")]
    C --> A["Dịch vụ AI FastAPI"]
    A --> D
```

- **Ứng dụng POS:** Xử lý nghiệp vụ, phân quyền, giao dịch và giao diện.
- **Cơ sở dữ liệu:** Lưu trữ thông tin quản trị, chứng từ, lịch sử khách hàng và kho nguyên liệu.
- **Dịch vụ AI:** Truy vấn dữ liệu lịch sử bằng kết nối chỉ đọc, thực hiện phân tích và trả kết quả cho ứng dụng Web qua API riêng.
- **Giao diện:** Trình bày kết quả nghiệp vụ và phân tích dưới dạng bảng, biểu đồ, báo cáo.

### 2.2. Cấu trúc thư mục

```text
POS_AI_PROJECT/
├── .github/workflows/      # Quy trình kiểm tra chất lượng tự động
├── ai_module/
│   ├── app/               # FastAPI, phân tích và mô hình dự báo
│   ├── sql/               # Cấu hình tài khoản đọc dữ liệu cho AI
│   ├── tests/             # Kiểm thử thuật toán
│   └── requirements.txt   # Thư viện Python
├── database/
│   └── schema.sql         # Cấu trúc cơ sở dữ liệu
├── docs/                  # Tài liệu kỹ thuật và triển khai
│   └── migrations/        # Các thay đổi cấu trúc cơ sở dữ liệu
├── scripts/               # Tiện ích khởi tạo hệ thống
├── tests/                 # Kiểm thử và kiểm tra chất lượng mã nguồn
├── web_pos/
│   ├── app/
│   │   ├── Controllers/   # Điều phối yêu cầu và nghiệp vụ
│   │   ├── Core/          # Định tuyến, kết nối, xác thực và phân quyền
│   │   ├── Helpers/       # Hàm hỗ trợ dùng chung
│   │   ├── Models/        # Xử lý nghiệp vụ dữ liệu
│   │   └── Views/         # Giao diện ứng dụng
│   ├── config/            # Cấu hình hệ thống
│   └── public/            # Điểm truy cập, CSS, JS và hình ảnh
└── README.md
```

---

## 3. Các phân hệ và chức năng chính

### 3.1. Bán hàng POS đa kênh

- **Dine-in (Tại chỗ):** Quản lý khu vực, sơ đồ bàn, gọi món theo bàn, gộp bàn và chuyển bàn.
- **Takeaway (Mang về):** Tiếp nhận đơn hàng, theo dõi quá trình phục vụ và thông báo hoàn thành món.
- **Online App (Đơn ứng dụng):** Ghi nhận đơn từ kênh giao hàng, thông tin giao nhận, mã đơn và chiết khấu theo kênh bán.
- Tìm kiếm sản phẩm theo danh mục, tùy chỉnh kích cỡ, đường, đá, topping và các lựa chọn được cấu hình.
- Hỗ trợ combo, ghi chú món, gửi bếp và in tem.
- Thanh toán tiền mặt, chuyển khoản qua mã QR mô phỏng; tính giảm giá, thuế theo cấu hình và điểm thành viên.
- In hóa đơn, tra cứu lịch sử bán hàng và gửi yêu cầu hủy đơn.

### 3.2. Quản lý thực đơn và danh mục

- Quản lý danh mục món bán và nhóm nguyên liệu.
- Quản lý thông tin sản phẩm, mã SKU, hình ảnh, giá bán và giá vốn được cấu hình.
- Thiết lập các tùy chọn sản phẩm (modifier) và thành phần combo.
- Quản lý trạng thái phục vụ và tồn thành phẩm tại từng chi nhánh.
- Liên kết sản phẩm với công thức định lượng nguyên liệu (BOM).
- Hỗ trợ tạo combo thủ công hoặc tạo từ đề xuất phân tích giỏ hàng.

### 3.3. Quản lý nguyên liệu và kho hàng

- Theo dõi số lượng tồn kho, định mức tối thiểu và tồn theo từng chi nhánh.
- Quản lý nhập kho theo lô, ngày nhận, hạn sử dụng và giá nhập.
- Quy đổi đơn vị mua hàng sang đơn vị sử dụng trong công thức chế biến.
- Áp dụng FEFO (First Expired, First Out): ưu tiên sử dụng lô còn hạn có hạn sử dụng gần nhất.
- Tự động trừ tồn thành phẩm hoặc nguyên liệu theo loại sản phẩm, công thức và thành phần combo khi bán hàng.
- Hỗ trợ kiểm kê, điều chỉnh tồn, xử lý lô hết hạn, thẻ kho và lịch sử biến động.
- Cảnh báo nguyên liệu dưới định mức, cận hạn hoặc hết hạn; xuất báo cáo FEFO dạng Excel (.xlsx) và bản in PDF.

### 3.4. Quản lý khách hàng và CRM

- Quản lý hồ sơ khách hàng, tra cứu theo số điện thoại và lịch sử giao dịch.
- Tích điểm, đổi điểm, quản lý hạng thành viên, quà tặng và chính sách ưu đãi.
- Theo dõi thông tin đặt bàn của khách hàng.
- Hỗ trợ gửi email chúc mừng sinh nhật khi dịch vụ SMTP được cấu hình.

### 3.5. Quản lý đơn hàng và đặt bàn

- Theo dõi hóa đơn theo thời gian, chi nhánh, kênh bán, trạng thái và phương thức thanh toán.
- Xem chi tiết đơn hàng, doanh thu thuần và xuất báo cáo.
- Quản lý lịch đặt bàn, đón khách, trạng thái bàn và lịch sử đặt chỗ.
- Tiếp nhận, phê duyệt hoặc từ chối yêu cầu hủy đơn và hủy đặt bàn.
- Ghi nhận lịch sử xử lý; hỗ trợ hoàn tồn kho và điểm thành viên theo nghiệp vụ hủy đơn.

### 3.6. Quản lý nhân viên, chi nhánh và ca làm việc

- Quản lý tài khoản nhân viên, vai trò và chi nhánh làm việc.
- Cấu hình sơ đồ khu vực, bàn và điểm bán tại từng chi nhánh.
- Mở ca, kiểm kê tiền đầu ca, kết ca và bàn giao.
- Tổng hợp doanh thu theo phương thức thanh toán, ghi nhận chênh lệch tiền mặt.
- Theo dõi nhật ký hoạt động và cảnh báo vận hành.
- Kiểm soát quyền truy cập chức năng theo vai trò và phạm vi chi nhánh.

### 3.7. Dashboard và báo cáo

- Tổng quan doanh thu, số đơn hoàn tất, giá trị trung bình đơn hàng và tỷ lệ hủy đơn.
- Thống kê doanh thu theo thời gian, kênh bán và sản phẩm bán tốt.
- Theo dõi nguyên liệu cần chú ý và lô sắp hết hạn.
- Tổng hợp kết quả phân tích xu hướng, dự báo doanh thu và nhu cầu nguyên liệu.
- Biểu đồ tương tác, bộ lọc thời gian, bảng chi tiết, xuất dữ liệu và bản in báo cáo.

---

## 4. Phân hệ AI và phân tích dữ liệu

Hệ thống sử dụng dữ liệu giao dịch lịch sử theo chi nhánh để phân tích hành vi mua hàng và dự báo nhu cầu. Dịch vụ AI xác định điều kiện dữ liệu đầu vào, đánh giá kết quả trên các khoảng thời gian lịch sử và cung cấp thông tin hỗ trợ người quản lý ra quyết định.

### 4.1. Module 1 – Phân tích xu hướng và đề xuất combo

- Phân tích giờ cao điểm, ngày bán tốt và phân bổ đơn hàng theo kênh.
- Xếp hạng sản phẩm theo lượng bán và đánh giá hiệu quả thực đơn dựa trên số liệu bán hàng, giá vốn hiện có.
- Nhận diện biến động doanh thu bất thường.
- Phân tích giỏ hàng (Market Basket Analysis) để tìm các sản phẩm thường được mua cùng nhau.

| Chỉ số | Ý nghĩa |
| --- | --- |
| Support | Tỷ lệ giao dịch có chứa đồng thời các sản phẩm |
| Confidence | Khả năng khách mua sản phẩm đi kèm khi đã mua sản phẩm ban đầu |
| Lift | Mức độ liên kết của cặp sản phẩm so với trường hợp mua độc lập |

Các cặp sản phẩm phù hợp được đề xuất nếu đồng thời đạt ngưỡng Support, Confidence, Lift và ít nhất 5 đơn mua chung. Cặp chưa đạt ngưỡng được phân biệt là dữ liệu tham khảo, không phải đề xuất bán kèm đã xác nhận. Người có quyền quản trị có thể sử dụng đề xuất để cấu hình combo trong thực đơn.

### 4.2. Module 2 – Dự báo nhu cầu và đề xuất nhập nguyên liệu

- Dự báo doanh thu và sản lượng bán hàng trong kỳ 7, 14 hoặc 30 ngày.
- So sánh nhiều phương pháp dự báo theo lịch sử bán hàng, chu kỳ tuần và đặc điểm nhu cầu.
- Lựa chọn phương pháp bằng đánh giá theo thứ tự thời gian; sử dụng phần dữ liệu giữ lại để đo sai số.
- Hiển thị kết quả theo ngày, tổng dự báo, dải tham khảo và cảnh báo độ tin cậy.
- Quy đổi nhu cầu sản phẩm qua BOM và thành phần combo, đối chiếu tồn kho và hạn sử dụng của các lô.
- Đề xuất lượng nguyên liệu cần nhập, đồng thời chỉ rõ những sản phẩm chưa đủ dữ liệu hoặc công thức.

**Các nhóm phương pháp dự báo:**

- Trung bình theo thứ, lặp lại chu kỳ tuần và trung bình gần đây có trọng số.
- Chu kỳ tuần thích nghi và phương pháp làm mượt hàm mũ.
- Croston hiệu chỉnh và TSB cho nhu cầu gián đoạn.
- Phương pháp thích nghi theo mức bán gần đây và kết hợp các ước lượng ổn định.

**Chỉ số đánh giá:** MAE, MAPE và WAPE. Kết quả dự báo phụ thuộc vào chất lượng và độ dài dữ liệu lịch sử; đề xuất nhập hàng là thông tin hỗ trợ, không tự động tạo đơn nhập.

### 4.3. API phân tích nội bộ

| Phương thức | Endpoint | Chức năng |
| --- | --- | --- |
| GET | `/health` | Kiểm tra trạng thái dịch vụ |
| GET | `/analytics/trends` | Phân tích xu hướng bán hàng |
| GET | `/analytics/market-basket` | Phân tích giỏ hàng và gợi ý combo |
| GET | `/forecast/revenue` | Dự báo doanh thu |
| GET | `/forecast/demand` | Dự báo nhu cầu và đề xuất nguyên liệu |

Các endpoint nghiệp vụ được xác thực bằng API key giữa ứng dụng PHP và dịch vụ Python.

---

## 5. Phân quyền và kiểm soát truy cập

| Vai trò | Phạm vi nghiệp vụ |
| --- | --- |
| Admin – Chủ chuỗi | Quản trị toàn hệ thống, cấu hình chi nhánh, danh mục, thực đơn, công thức, nhân sự, chính sách thành viên và báo cáo AI. |
| Manager – Quản lý | Điều hành chi nhánh phụ trách, quản lý kho, duyệt yêu cầu hủy, đối soát, nhân sự trong phạm vi quyền hạn và sử dụng báo cáo AI. |
| Shift Lead – Trưởng ca | Nghiệp vụ thu ngân kết hợp quyền nhập lô, kiểm kê và điều chỉnh tồn thành phẩm tại chi nhánh được phân công. |
| Cashier – Thu ngân | Bán hàng, đặt bàn, quản lý ca, khách hàng, tra cứu đơn và gửi yêu cầu hủy; xem thực đơn và kho trong phạm vi được phép. |

Phạm vi báo cáo toàn chuỗi độc lập với chi nhánh làm việc tại POS. Dashboard và trang AI hỗ trợ lịch sử đến 365 ngày, bộ lọc dự báo riêng; báo cáo đơn hàng hỗ trợ 6 tháng và 1 năm. Khóa tài khoản hoặc đổi mật khẩu buộc xác thực lại phiên tương ứng. Mật khẩu lưu dưới dạng băm một chiều.

Hệ thống kiểm tra quyền tại phía máy chủ, giới hạn truy cập theo vai trò, hành động và chi nhánh. Các yêu cầu thay đổi dữ liệu được kiểm tra phiên đăng nhập, phương thức HTTP và token CSRF. Xử lý truy vấn sử dụng PDO Prepared Statements; các nghiệp vụ liên quan đến nhiều bảng sử dụng giao dịch cơ sở dữ liệu khi phù hợp.

---

## 6. Hướng dẫn cài đặt và khởi chạy

### 6.1. Yêu cầu hệ thống

- PHP 8.0 trở lên, extension PDO MySQL.
- MySQL hoặc MariaDB (môi trường phát triển sử dụng MariaDB 10.4).
- Apache với mod_rewrite, XAMPP hoặc môi trường tương đương.
- Python 3.11 được khuyến nghị cho dịch vụ AI.
- Node.js dành cho các công cụ kiểm thử JavaScript.
- Trình duyệt Web hiện đại.

### 6.2. Clone repository

```bash
git clone https://github.com/hpquocvinh/POS_AI_PROJECT.git
cd POS_AI_PROJECT
```

### 6.3. Cấu hình ứng dụng và cơ sở dữ liệu

1. Tạo cơ sở dữ liệu mới có tên `pos_ai_db` với bộ mã `utf8mb4`.
2. Import [database/schema.sql](database/schema.sql) vào cơ sở dữ liệu mới. Tệp chỉ chứa cấu trúc bảng, không chứa dữ liệu giao dịch hoặc tài khoản cá nhân.
3. Sao chép `web_pos/config/local.example.php` thành `web_pos/config/local.php` và thiết lập thông tin kết nối, `BASE_URL`, cấu hình ca và các dịch vụ cần sử dụng.
4. Với cơ sở dữ liệu mới chưa có tài khoản và chi nhánh, thiết lập biến môi trường `POS_BOOTSTRAP_PASSWORD` (tối thiểu 12 ký tự), sau đó chạy:

```bash
php scripts/bootstrap_admin.php
```

5. Đăng nhập với tài khoản quản trị `admin` và mật khẩu đã thiết lập. Cấu hình chi nhánh, nhân viên, danh mục, bàn, nguyên liệu và thực đơn.

### 6.4. Khởi chạy ứng dụng Web

Cấu hình Apache VirtualHost với DocumentRoot là thư mục `web_pos/public` và bật rewrite. Giá trị `BASE_URL` phải tương ứng với địa chỉ thực tế của ứng dụng.

Ví dụ đường dẫn phát triển khi sử dụng XAMPP:

```text
http://localhost/POS_AI_PROJECT/web_pos/public/
```

### 6.5. Khởi chạy dịch vụ AI

- Tạo tài khoản cơ sở dữ liệu chỉ có quyền SELECT theo mẫu [ai_module/sql/create_readonly_user.example.sql](ai_module/sql/create_readonly_user.example.sql).
- Sao chép `ai_module/.env.example` thành `ai_module/.env` và khai báo thông tin kết nối.
- Thiết lập `AI_API_KEY` tương ứng ở cả ứng dụng PHP và dịch vụ Python.

**Windows:**

```bat
ai_module\run_windows.bat
```

**Linux/macOS:**

```bash
cd ai_module
python3 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
python -m uvicorn app.main:app --host 127.0.0.1 --port 8000
```

Địa chỉ kiểm tra dịch vụ:

```text
http://127.0.0.1:8000/health
```

Có thể cấu hình cổng khác thông qua `AI_PORT` khi chạy script Windows hoặc tham số `--port` khi chạy Uvicorn. Địa chỉ `AI_API_URL` phía PHP phải khớp với dịch vụ AI.

### 6.6. Triển khai và vận hành

Ứng dụng hỗ trợ triển khai với Apache, MySQL/MariaDB và tiến trình FastAPI riêng. Môi trường triển khai cần HTTPS, tài khoản cơ sở dữ liệu theo nguyên tắc quyền tối thiểu và bí mật được cấu hình ngoài mã nguồn. Tham khảo [tài liệu triển khai](docs/DEPLOYMENT.md) để biết thêm chi tiết.

---

## 7. Kiểm thử và chất lượng mã nguồn

Dự án tổ chức các bộ kiểm thử thuật toán AI, kiểm tra cấu trúc mã nguồn, phân quyền, cú pháp và hành vi JavaScript.

```bash
python -m pip install -r ai_module/requirements.txt -r tests/requirements-dev.txt
python tests/run_checks.py
python tests/scan_secrets.py
```

GitHub Actions được cấu hình để tự động chạy các kiểm tra chất lượng khi mã nguồn thay đổi, quét secret và tạo báo cáo độ phủ khi công cụ cần thiết được cài đặt. Bộ kiểm thử HTTP được cung cấp riêng để xác minh các yêu cầu truy cập trên môi trường đã khởi chạy.

---

## 8. Phạm vi và định hướng phát triển

Hệ thống tập trung vào nghiệp vụ vận hành chuỗi F&B và phân tích dữ liệu bán hàng. Thanh toán QR và tiếp nhận đơn từ nền tảng giao hàng được mô phỏng ở mức nghiệp vụ; không tích hợp cổng thanh toán ngân hàng, API đối tác giao hàng hoặc hóa đơn điện tử chính thức.

Các hướng phát triển tiếp theo:

- Tích hợp cổng thanh toán và nền tảng giao hàng thông qua API chính thức.
- Bổ sung dữ liệu vận hành để nâng cao chất lượng dự báo và cân nhắc ảnh hưởng của mùa vụ, ngày lễ, khuyến mãi.
- Mở rộng đề xuất nhập hàng theo thời gian giao hàng, tồn an toàn và chi phí.
- Tăng cường kiểm thử hiệu năng, khả năng mở rộng và quan sát hệ thống.
- Mở rộng trải nghiệm quản lý trên thiết bị di động.

---

## 9. Tác giả

**SMART F&B POS & AI System**

Developed by **Ho Phan Quoc Vinh**

GitHub: [hpquocvinh](https://github.com/hpquocvinh)
