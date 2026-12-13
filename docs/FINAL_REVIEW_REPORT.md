# Báo cáo hoàn thiện bản SMART_FNB_POS_FINAL

## Phạm vi thay đổi

- Chuyển `BASE_URL` sang `http://localhost/SMART_FNB_POS_FINAL/web_pos/public`; database vẫn là `pos_ai_db`.
- Tách DB, SMTP và AI key sang `web_pos/config/local.php` hoặc biến môi trường. ZIP chỉ có file mẫu.
- Gỡ đường vòng đăng nhập chấp nhận `123456` không cần khớp hash; tái tạo session ID khi đăng nhập và giới hạn cookie theo thư mục triển khai.
- Bắt buộc mật khẩu tối thiểu 8 ký tự cho tài khoản mới và mật khẩu mới khi đổi.
- Giới hạn xem/sửa/khóa hồ sơ nhân viên của Manager trong đúng chi nhánh; không cho tự khóa tài khoản.
- Sửa `IngredientModel` theo đúng cấu trúc bảng `ingredients` hiện có. Tồn kho và HSD vẫn nằm ở bảng theo chi nhánh/lô, không tạo cột giả trong bảng danh mục.
- Đồng bộ log trước/sau khi xuất FEFO theo các lô đã khóa; ngăn xóa nguyên liệu có BOM, lịch sử lô/log hoặc tồn dương.
- Hủy/hoàn tiền không tự cộng lại tồn nguyên liệu hoặc thành phẩm đã xuất; nhập lại chỉ qua nghiệp vụ kho riêng.
- Bổ sung nút cập nhật HSD thành phẩm riêng theo chi nhánh cho Admin/Manager; POS và danh sách sản phẩm đọc HSD theo chi nhánh trước, sau đó mới dùng HSD mặc định của sản phẩm.
- Thay Dashboard số liệu cố định bằng truy vấn doanh thu, đơn, sản phẩm bán tốt, tồn thấp, lô sắp hết hạn và tỷ lệ hủy/hoàn theo chi nhánh.
- Bổ sung FastAPI read-only cho xu hướng, Menu Engineering, Market Basket Analysis, dự báo doanh thu/sản lượng, bung combo và quy đổi BOM size L theo hệ số POS.
- Bổ sung SQL patch đồng bộ hai dòng tồn tổng hợp CN01 với các lô V4 NEAR/FAR; patch không sửa số lượng lô và không đổi schema.

## Kiểm tra đã thực hiện

- 41 file PHP qua `php -l` trong môi trường PHP 8.4.24.
- Các file JavaScript qua `node --check`.
- Python module qua `py_compile`.
- 3 unit test AI cho ngưỡng dữ liệu, backtest và gợi ý combo đã chạy đạt với database layer được mock.
- Rà soát tĩnh dump SQL: 27 bảng; 5 chi nhánh; 19 nguyên liệu; 17 sản phẩm; 38 dòng BOM; 84 lô; 95 dòng tồn theo chi nhánh; 205 đơn; 305 chi tiết đơn.
- Đối chiếu các quan hệ dữ liệu chính không thấy bản ghi mồ côi trong các nhóm đã kiểm tra.
- Market Basket Analysis tính lại từ 203 đơn hoàn tất cho ra 4 combo duy nhất đạt Support >=1%, Confidence >=25% và Lift >1.

## Chưa thể xác nhận

- Chưa chạy được bằng đúng XAMPP PHP 8.0.30 / MariaDB 10.4.32 trên máy triển khai; PHP lint hiện tại dùng PHP 8.4.24.
- Chưa chạy truy vấn Dashboard, API AI và giao dịch trên database đang hoạt động.
- Chưa gửi email SMTP; cần người dùng tự thay App Password Gmail cũ đã từng lộ.
- Chưa đo benchmark POS <300 ms và Dashboard/AI <1.5 s.
- Snapshot chỉ có 12 ngày phát sinh đơn hoàn tất; AI 2 chưa đủ dữ liệu để công bố MAPE/MAE. Mục tiêu >=250 đơn cũng chưa đạt với 205 đơn.
- Chưa chạy SQL patch. Cần sao lưu `pos_ai_db`, sau đó chạy file patch trong phpMyAdmin.
- ZIP không chứa `.git`; Git history hiện tại của repository cũ có thể vẫn lưu credential đã lộ. Cần thu hồi credential; việc viết lại Git history cần thực hiện riêng và có phối hợp trước khi force-push.

## Lưu ý triển khai

Bản này vẫn kết nối cùng `pos_ai_db`. Host mới và host cũ cùng ghi vào một database. Không chạy lại toàn bộ dump trên database đang sử dụng. Chỉ chạy patch có tên trong README sau khi sao lưu.
