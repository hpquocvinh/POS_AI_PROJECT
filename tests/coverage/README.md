# Kiểm thử và độ phủ toàn dự án

Workflow Project coverage chạy trên bản sao mã nguồn, với MariaDB 10.4 riêng và schema không chứa dữ liệu cá nhân. Job Quality checks hiện có vẫn giữ nguyên. Các fixture kiểm thử lớp chính sách, API/thuật toán AI, mô hình PHP, nghiệp vụ kho và JavaScript. Báo cáo thu thập Xdebug (PHP), c8 (JS) và Coverage.py (Python). Kết quả tổng được tính theo số dòng/câu lệnh được phủ trên tổng số dòng/câu lệnh đo được, không lấy trung bình tỷ lệ. Tệp chưa chạy phải được tính vào mẫu số. Mã test, dependency, cấu hình mật khẩu, CSS, SQL và tài nguyên không thực thi bị loại khỏi độ phủ dòng.

Mở Actions > Project coverage > lần chạy của commit cần kiểm thử; tải artifact project-coverage. Kiểm tra summary.json, quality.log, python-tests.txt, các log fixture, PHP Clover/HTML, JS lcov và Python XML. Nếu một lớp thất bại, không coi báo cáo là kết quả nghiệm thu. Chưa có báo cáo kết hợp thì không được sử dụng độ phủ Python làm độ phủ toàn dự án.

Workflow kiểm tra một số tích hợp MariaDB, không thay thế tất cả các luồng HTTP đầu-cuối và kiểm thử trực tiếp trên trình duyệt. Không chạy fixture trên database nghiệp vụ.

## Bổ sung kiểm thử HTTP và Chromium (đo lại độ phủ)

Workflow giữ nguyên mẫu số và công cụ đo cũ. Sau các fixture PHP/MariaDB hiện có, runner tạo tài khoản ngẫu nhiên trong DB cô lập, chạy PHP HTTP server trên loopback và Chromium headless bằng Playwright. Kiểm thử đăng nhập/quyền/CSRF, danh mục CRUD và chống trùng, BOM, tra cứu kho, khách hàng và điểm, nhật ký/khóa tài khoản, POS, đặt bàn và duyệt hủy, thanh toán/hủy hoàn, kết ca, và xử lý AI khi dịch vụ không cấu hình. Thư viện giao diện đúng phiên bản được cài từ npm; không gửi thông tin đăng nhập ra mạng. Tệp `web_router.php` chỉ phục vụ runner kiểm thử, không sao chép ra môi trường triển khai.

Mỗi yêu cầu PHP được đo Xdebug, sau đó gộp với các fixture PHP cũ. Chromium thu các function range V8 của file JS thực tế tại `web_pos/public/js`; kiểm tra nội dung khớp file rồi gộp với dữ liệu c8/V8 Node. Chạy thêm các assertion POS thuần JS về tích điểm, lựa chọn modifier và escape dữ liệu. Không tính mã thư viện giao diện bên ngoài, không thay đổi phạm vi thống kê. Kết quả có thể thấp hơn mục tiêu; không ghi nhận mức đạt khi CI chưa chạy thành công.

Artifacts mới: `browser-tests.txt`, `browser-results.json`, `web-server.log`, `php.xml`, `js/coverage-summary.json`, `js/lcov.info`, `summary.json`. Cần xem cả kết quả các ca và trạng thái workflow; nếu ca thất bại, xử lý lỗi và đo lại, không lấy kết quả đó làm nghiệm thu. Không chạy trên DB POS thật.
