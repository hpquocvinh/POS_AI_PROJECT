# Ma trận metric nghiệm thu SMART F&B POS & AI

Các ngưỡng dưới đây được giữ theo bộ cam kết metric đã được cung cấp trong quá trình thực hiện. Đây là mục tiêu nghiệm thu, không phải kết quả đã đạt. Chỉ đánh dấu đạt khi có log, dữ liệu hoặc kết quả kiểm thử kèm theo.

| Nhóm | Chỉ tiêu | Mục tiêu | Bằng chứng cần lưu |
|---|---|---|---|
| TC1 | So sánh POS thực tế | Ít nhất 3 hệ thống tham chiếu (KiotViet, Sapo FnB, POS365) và tối thiểu 5 KPI định lượng | Bảng đối chiếu, nguồn tham khảo, cách đo KPI |
| TC2.1 | Thiết kế | Ít nhất 4 sơ đồ (Use Case, ERD, Sequence, Deployment), tối thiểu 5 NFR; thiết kế khớp code/DB | Sơ đồ và bảng traceability |
| TC2.2 | Hoàn thiện/RBAC | 100% chức năng đã cam kết ổn định, 0 lỗi chặn luồng, 0 truy cập trái phép của Cashier/Manager | Test case theo vai trò, audit log |
| TC2.2 | Toàn vẹn/hiệu năng | 50 giao dịch bán/hủy không sai tồn/điểm; POS <300 ms; Dashboard/AI <1.5 s; dataset >=250 đơn | Log benchmark, đối soát trước/sau, snapshot dữ liệu |
| TC2.3 | Làm chủ AI | Giải thích được 100% code AI; ghi nhận ít nhất 5 lỗi/giới hạn AI đã tự kiểm tra và xử lý | Tài liệu giải thích, nhật ký thử nghiệm |
| TC2.4/2.5 | Chất lượng và kiểm thử | Commit trong >=90% số tuần; 0 mật khẩu/API key bị lộ; 100% test case luồng chính đạt | Git log, secret scan, test report |
| AI 1 | Market Basket Analysis | 3–5 gợi ý combo; Lift >1; Confidence >=25% | Số giao dịch, Support, Confidence, Lift cho từng cặp |
| AI 2 | Dự báo | MAPE <=25% trên nhóm sản phẩm chính bằng backtest 20% cuối theo thời gian; chuyển đổi BOM chính xác 100% | Tập train/test theo thời gian, MAE/MAPE, đối soát BOM |

## Trạng thái dữ liệu hiện tại

Dump ngày 12/12/2026 có 205 đơn hàng và 305 dòng chi tiết đơn hàng. Vì vậy mục tiêu dataset >=250 đơn chưa đạt theo snapshot này. Số đơn hiện có không được tự ý tăng bằng giao dịch giả trong database đang dùng chỉ để làm đẹp metric.

AI 1 đã được tính lại trên 203 đơn hoàn tất và có 4 combo duy nhất đạt Support >=1%, Confidence >=25% và Lift >1. Xem `docs/AI_METRIC_SNAPSHOT.md` để biết số liệu từng cặp. AI 2 chưa thể công bố MAPE/MAE vì chỉ có 12 ngày phát sinh đơn hoàn tất, thấp hơn ngưỡng 28 ngày có phát sinh mà mô hình baseline yêu cầu.

AI forecast chỉ được công bố MAPE/MAE khi có đủ chuỗi thời gian và backtest. MAPE bỏ qua ngày có giá trị thực tế bằng 0; MAE vẫn tính các ngày đó. Sản phẩm không có BOM và đang quản lý tồn thành phẩm không được đưa vào phép quy đổi nhu cầu nguyên liệu.
