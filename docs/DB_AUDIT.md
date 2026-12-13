# Báo cáo rà soát database

Nguồn: `pos_ai_db (29).sql` do người dùng cung cấp, snapshot ngày 12/12/2026. Đây là kiểm tra tĩnh trên dump; chưa chạy trên MariaDB đang hoạt động.

## Thống kê cấu trúc và dữ liệu

| Hạng mục | Kết quả |
|---|---:|
| Bảng | 27 |
| Chi nhánh | 5 |
| Khu vực / bàn | 9 / 37 |
| Nhân viên | 7 |
| Khách hàng | 13 |
| Sản phẩm | 17 |
| Nguyên liệu | 19 |
| BOM / combo items | 38 / 2 |
| Tồn kho nguyên liệu theo chi nhánh | 95 |
| Lô nguyên liệu | 84 |
| Đơn hàng / chi tiết | 205 / 305 |
| Ca làm / đặt bàn | 42 / 38 |
| Đơn hoàn tất / hủy / đang phục vụ | 203 / 1 / 1 |
| Ngày có đơn hoàn tất | 12 |

## Kiểm tra quan hệ dữ liệu

Đã đối chiếu các tham chiếu chính trong dump: lô với chi nhánh/nguyên liệu, tồn chi nhánh với chi nhánh/nguyên liệu, BOM với sản phẩm/nguyên liệu, combo với món cha/món con, đơn hàng với chi nhánh/nhân viên/khách hàng, chi tiết với đơn/sản phẩm, ca làm với chi nhánh/nhân viên, khu vực/bàn, đặt bàn và giao dịch điểm. Không phát hiện bản ghi mồ côi trong các nhóm đã đối chiếu.

Không phát hiện trùng `order_code`, `product_code`, `ingredient_code`, `username` hoặc cặp BOM `(product_id, ingredient_id)` trong snapshot. Có số điện thoại `0909666555` xuất hiện ở hai tài khoản nhân viên, trong đó một tài khoản đã bị khóa. Không tự sửa thông tin liên hệ; code hiện chỉ chặn trùng số điện thoại với tài khoản đang hoạt động.

## Vấn đề cần xử lý

1. Database có 11 khóa ngoại và nhiều quan hệ vẫn được bảo vệ ở tầng ứng dụng. Không tự thêm hàng loạt khóa ngoại vì cần kiểm tra hành vi xóa/khóa của từng nghiệp vụ trước.
2. Có bảng dùng `utf8mb4_general_ci`, có bảng dùng `utf8mb4_unicode_ci`. Không tự convert toàn bộ vì có thể làm thay đổi quy tắc so sánh và ảnh hưởng index/unique. Các stored procedure có tham số chuỗi cần kiểm tra collation tường minh nếu tiếp tục sử dụng.
3. Hai dòng tồn tổng hợp CN01 chưa phản ánh các lô V4 NEAR/FAR mới nhất: Trà lài và Phô mai Mozzarella. Đã tạo patch SQL idempotent để tính lại tồn khả dụng từ các lô còn hạn; không sửa số lượng từng lô.
4. Một số lô cũ hết hạn vẫn có `status=1` và `remaining_qty>0`. FEFO đã lọc theo `expiry_date`, nên các lô này không được xuất bán; người quản lý cần xác nhận trước khi thực hiện xuất hủy để bảo toàn lịch sử.
5. HSD thành phẩm có trường `branch_product_status.expiry_date` theo chi nhánh. POS trước đây chỉ đọc `products.expiry_date`; code đã được chỉnh để ưu tiên HSD chi nhánh, và có nút cập nhật riêng cho Admin/Manager.
6. Dataset có 205 đơn và 12 ngày phát sinh đơn hoàn tất, thấp hơn metric >=250 đơn và chưa đủ 28 ngày có phát sinh để chạy backtest baseline đã cấu hình. Không thêm giao dịch giả vào database đang dùng để đạt số lượng metric.

## Những gì không tự động thay đổi

- Không xóa khách hàng, nhân viên, đơn hàng, chi tiết đơn, audit log, lịch sử điểm hoặc lô hết hạn.
- Không thay đổi giá, định mức, tồn kho thành phẩm hoặc trạng thái giao dịch.
- Không đổi collation hàng loạt, không thêm FK/index mới nếu chưa chứng minh không gây xung đột trên database thực.
- Không import lại dump vào database hiện tại; chỉ chạy patch có hướng dẫn sau khi sao lưu.
