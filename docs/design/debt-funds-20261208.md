# Sổ nợ và Quỹ tiền — giao diện Sáng theo Stitch MCP

Đọc mới 244 screen của project12100456644064816762; tên/ID khớp catalog hiện hành. Triển khai bốn frame còn dùng PendingScreen. [Nguồn HTML và SHA256](stitch-source/debt-funds-20261208.manifest.json), [checklist và ảnh](../evidence/debt-funds-ui-20261208.md).

| Frame | Nguồn | Component | URL |
| --- | --- | --- | --- |
| ST-026 · Quỹ & Nguồn tiền | node_3234960133533637012 | CashFunds | `/cash-funds` |
| ST-030 · Sổ nợ, Nợ đầu & Điều chỉnh | node_178131545341720884 | DebtLedger | `/debt-ledger` |
| ST-079 · Khởi tạo nợ đầu — Form & Xem lại | node_5565440691600643072 | DebtOpening | `/debt-ledger/opening` |
| ST-080 · Điều chỉnh công nợ — Drawer thật | node_18337018814054855185 | DebtAdjustment | `/debt-ledger/adjustments/create` |

Giữ khung nguồn: ST-026 ba KPI và hai panel5/7; ST-030 hai panel4/8; ST-079 form7/history5; ST-080 bảng7/drawer5 có số trước/sau, hai trường số/mã, select lý do, căn cứ và hai CTA. Desktop full width, Inter chữ/số, control/search/focus/disabled/error đã CSS, dùng UiSelect và UiDialog chung. Ở desktop hẹp, form/drawer xếp dọc để đọc đủ nội dung, không làm mobile hoặc dark.

## Quy tắc mô phỏng

Nợ đầu chỉ ghi một lần trên đúng khách/sạp, cần quyền và đợt đóng băng/cơ sở ca kho đã xác minh. Số0đ được ghi thành đã khởi tạo, khác null/chưa khởi tạo. Chỉ xem lại không ghi; xác nhận kiểm lại tài khoản, trạng thái sạp, phiên bản, mã chứng từ, căn cứ và toàn bộ bản xem lại. Không đọc ngược đơn STOCK_ONLY để tự suy nợ.

Điều chỉnh là chứng từ quản lý riêng: số tăng/giảm khác0, không cho âm dư nợ sau, phải có lý do/căn cứ/mã riêng và ca tiền xử lý đang mở. Bản xem lại giữ nguyên giá trị được duyệt, nguồn gốc bất biến, không thu/chi tiền hoặc thay quỹ. Sau ghi, khóa form cũ; lập điều chỉnh khác dùng mã mới. Không lặp chứng từ hoặc ghi một phần khi dữ liệu stale.

Tiền dùng chuỗi integer10^-7đ chung với Sales/Receipts, parser giá Việt Nam tối đa4số lẻ; không dùng float tính tiền. Sổ có trước/phát sinh/sau, người/thời gian/chứng từ, nguồn và ghi chú. Source Sổ nợ: Chị Lan nợ đầu4.450.000 + bán1.450.000 − thu1.500.000 − cấn150.000 =4.250.000đ. Bếp KCN12.800.000đ là snapshot riêng của frame, không ghi đè tài khoản fixture Khách sỉ hoặc Phiếu thu.

## Quỹ tiền và đối chiếu liên màn

Quỹ chỉ tra cứu; không thêm lệnh mở/cấp quỹ, thu khách, chi hoàn hoặc mở ca trên CRM. Sáu quỹ tiền mặt hiện hành cộng46.850.000đ, hai ngân hàng28.900.000đ. Mở rộng danh sách để xem các nguồn ngoài ba nguồn đầu của thiết kế. Quỹ ca đã chốt chỉ là snapshot lịch sử, không cộng lại vào tổng tiền mặt hiện tại.

Bốn phát sinh cuối của Sạp1 kết thúc14.230.000đ. Nguồn chỉ cho số dư đầu5.000.000đ và bốn phát sinh cuối; cần tổng trước04:30 là+24.750.000đ để đối chiếu. UI ghi rõ đây là tổng DEMO và cho xem/ẩn; không giả mã chứng từ thật. Các nguồn không có lịch sử chi tiết hiện trạng thái chưa có dữ liệu, không bịa giao dịch.

`context` vắng/ledger dùng fixture của bốn frame mới; standard/refund dùng đúng world Phiếu thu tương ứng. Liên kết từ Phiếu thu giữ mã nguồn, khách/sạp/quỹ và context; quay lại giữ đúng phiếu. Các bút sửa đã duyệt hiện ở projection Sổ nợ/Quỹ của world đó. Không đổi Cô Ba3,1triệu thành1,3triệu ở world khác, không biến quỹ nguồn10triệu thành số14,23triệu của frame Quỹ. Khi thiếu dư đầu hoặc dư sau từng chứng từ thì hiển thị—, không coi là0; không dựng thêm lịch sử để khớp tổng. Projection Phiếu thu chỉ đọc; tạo nợ đầu/điều chỉnh trong world này bị khóa vì không có cơ sở khởi tạo/ca xử lý của Sổ nợ.

Các context là cơ chế fixture frontend, không phải ủy quyền hoặc hợp đồng API. Refresh phục hồi dữ liệu mẫu; backend/API/database không thay đổi. Production phải kiểm lại ACL/phạm vi/kênh/khóa nguyên tử theo Laravel. [Giới hạn nghiệm thu](../evidence/debt-funds-ui-20261208.md#giới-hạn).
