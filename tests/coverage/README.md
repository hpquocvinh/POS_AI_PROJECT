# Kiểm thử và độ phủ toàn dự án

Workflow Project coverage chạy trên bản sao mã nguồn, với MariaDB 10.4 riêng và schema không chứa dữ liệu cá nhân. Job Quality checks hiện có vẫn giữ nguyên. Các fixture kiểm thử lớp chính sách, API/thuật toán AI, mô hình PHP, nghiệp vụ kho và JavaScript. Báo cáo thu thập Xdebug (PHP), c8 (JS) và Coverage.py (Python). Kết quả tổng được tính theo số dòng/câu lệnh được phủ trên tổng số dòng/câu lệnh đo được, không lấy trung bình tỷ lệ. Tệp chưa chạy phải được tính vào mẫu số. Mã test, dependency, cấu hình mật khẩu, CSS, SQL và tài nguyên không thực thi bị loại khỏi độ phủ dòng.

Mở Actions > Project coverage > lần chạy của commit cần kiểm thử; tải artifact project-coverage. Kiểm tra summary.json, quality.log, python-tests.txt, các log fixture, PHP Clover/HTML, JS lcov và Python XML. Nếu một lớp thất bại, không coi báo cáo là kết quả nghiệm thu. Chưa có báo cáo kết hợp thì không được sử dụng độ phủ Python làm độ phủ toàn dự án.

Workflow kiểm tra một số tích hợp MariaDB, không thay thế tất cả các luồng HTTP đầu-cuối và kiểm thử trực tiếp trên trình duyệt. Không chạy fixture trên database nghiệp vụ.
