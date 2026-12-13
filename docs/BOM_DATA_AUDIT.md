# Rà soát BOM và dữ liệu mẫu

## Kết quả từ `pos_ai_db (29).sql`

- Có 17 sản phẩm đang hoạt động trong dump, 38 dòng BOM và 2 dòng cấu hình combo.
- Các sản phẩm quản lý tồn trực tiếp (`manage_stock = 1`) không có BOM: Bánh Tiramisu, Thạch Khúc Bạch, Pizza, Panna Cotta và Trân Châu Hoàng Kim. Theo luồng `OrderModel::deductInventoryForOrderItem()`, nhóm này trừ tồn thành phẩm tại `branch_product_status` rồi kết thúc, không trừ nguyên liệu. Vì vậy không tự gán BOM giả cho nhóm này; làm vậy sẽ tạo hai cơ chế tồn kho chồng lấn.
- Combo1 được cấu hình từ hai món con Trà Sữa Truyền Thống và Bánh Flan. Luồng bán hàng bung combo để xử lý tồn kho theo món con; không cần BOM riêng cho combo nếu không có thành phần bổ sung.
- Tất cả sản phẩm hoạt động không phải combo và không quản lý tồn trực tiếp trong dump đều có ít nhất một dòng BOM. Không phát hiện cặp `product_id` / `ingredient_id` trùng trong bảng BOM.
- Danh mục nguyên liệu có 19 nguyên liệu. Tồn kho theo chi nhánh có 95 dòng, tương ứng 19 nguyên liệu x 5 chi nhánh.

## Nguyên tắc dữ liệu mẫu

Không thêm định mức ước lượng cho thành phẩm bán trực tiếp hoặc combo đã bung món con. Khi sản phẩm chuyển từ tồn thành phẩm sang pha chế theo BOM, cần có định mức đã được người quản lý xác nhận, chuyển dữ liệu tồn phù hợp và thay đổi `manage_stock` có kế hoạch. Không tự đổi các giá trị này trong database đang dùng.

Để xử lý lệch tồn tổng hợp, sao lưu database trước rồi chạy file patch FEFO một lần trong phpMyAdmin, chọn đúng database `pos_ai_db`. File patch có thể chạy lại an toàn và chỉ cập nhật hai dòng tổng hợp CN01 theo số lượng lô còn hạn. Không import lại toàn bộ dump vào database đang sử dụng.

Các lô V4 có mã `V4_DEMO` được giữ làm dữ liệu phục vụ quan sát FEFO và kiểm thử nhiều chi nhánh. Không cộng lại tồn từ các lô một cách tổng quát nếu chưa đối chiếu nghiệp vụ phát sinh sau thời điểm dump.
