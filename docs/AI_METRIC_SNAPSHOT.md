# Kết quả đo AI trên snapshot database 12/12/2026

Các số liệu bên dưới được tính lại từ `pos_ai_db (29).sql`, chỉ dùng đơn hoàn tất và cùng ngưỡng mặc định của dịch vụ AI. Đây là phép đo trên dump, chưa phải kết quả chạy trực tiếp trong XAMPP.

## AI 1 – Market Basket Analysis

- Số giao dịch hoàn tất: **203**.
- Ngưỡng: Support >= 0.01, Confidence >= 0.25, Lift > 1.
- Sau khi gộp cặp không phân biệt chiều, có **4 combo duy nhất** đạt ngưỡng. Mỗi cặp chỉ xuất hiện một lần trong gợi ý; hướng gợi ý lấy chiều có Confidence cao hơn.

| Combo gợi ý | Support | Confidence | Lift | Giao dịch cùng xuất hiện |
|---|---:|---:|---:|---:|
| Trân Châu Đen + Bánh Tiramisu | 4.93% | 58.82% | 2.4370 | 10 |
| Trân Châu Đen + Bạc Xĩu | 2.96% | 35.29% | 1.3027 | 6 |
| Bánh Flan + Bạc Xĩu | 1.48% | 30.00% | 1.1073 | 3 |
| Bánh Tiramisu + Bạc Xĩu | 6.90% | 28.57% | 1.0545 | 14 |

**Đánh giá:** Đạt mục tiêu 3–5 gợi ý, Confidence >=25% và Lift >1 trên snapshot. Khi chạy trên database đang hoạt động, kết quả có thể thay đổi theo giao dịch mới.

## AI 2 – Dự báo

- Có 205 đơn tổng cộng, 203 đơn hoàn tất, nhưng chỉ **12 ngày** có đơn hoàn tất.
- Bộ dự báo yêu cầu ít nhất 28 ngày có phát sinh để thực hiện backtest ổn định hơn. Vì vậy dịch vụ hiện trả `insufficient_history` cho doanh thu và sản phẩm; không công bố MAPE/MAE khi chưa có backtest.
- Mục tiêu MAPE <=25% chưa được xác nhận. Không tạo thêm đơn giả để ép đạt metric.

## Các metric chưa xác nhận

- Dataset >=250 đơn: snapshot có 205 đơn, chưa đạt.
- Hiệu năng POS <300 ms và Dashboard/AI <1.5 s: chưa đo trên XAMPP/MariaDB thật.
- 50 giao dịch kiểm thử bán/hủy không sai tồn/điểm: cần log test có kiểm soát.
- 100% test case luồng chính và 0 truy cập trái phép: cần kiểm thử theo từng vai trò trên môi trường triển khai.
