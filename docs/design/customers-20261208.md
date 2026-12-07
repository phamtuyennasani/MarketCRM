# Khách sỉ, công nợ và hồ sơ khách hàng — 08/12/2026

Nguồn đọc trực tiếp bằng MCP Stitch: ST-006 `node_9931807622039103933`, ST-019 `node_5727774692371034589`, project `12100456644064816762`. HTML và SHA256 tại [manifest](stitch-source/customers-20261208.manifest.json). MCP screenshot rỗng; ảnh nguồn trong [bằng chứng](../evidence/customers-ui-20261208.md) là Chrome render HTML xuất MCP.

## Checklist triển khai

- [x] ST-006: bốn KPI, hai cột danh sách khách/hồ sơ công nợ; bảng ba cột, tìm kiếm, bộ lọc sạp có search, chọn khách, phân trang ba khách/trang, bảng phân rã sáu cột/tổng và link Hồ sơ & Sổ cái. Router `/customers?customer=…&site=…&q=…&page=…` giữ context; site/query thay đổi reset trang/chọn mặc định phù hợp, ID lạ không mở nhầm khách khác.
- [x] ST-019: hai cột form và công nợ chỉ đọc; mã/tên/điện thoại/loại/địa chỉ/trạng thái/ghi chú, cảnh báo trùng số và hai lựa chọn theo Stitch, Lưu/Hủy. `/customers/details/:id?` chọn đúng hồ sơ; không ID mở form mới, ID lạ hiển thị không tìm thấy. Thêm khách sỉ mở `/customers/details?mode=create`.
- [x] Chuẩn hóa so trùng số điện thoại có khoảng trắng và `+84`/`0`; không tự gộp khách. Tạo mới hoặc đổi số trùng cần xác nhận khác người; key quyết định gắn số và các hồ sơ/version đang trùng. Số đã lưu giữ nguyên không yêu cầu xác nhận lại khi chỉ sửa ghi chú. Không trùng mã kể cả hồ sơ ngừng hoạt động; version guard chặn ghi đè hồ sơ đã đổi.
- [x] Chỉ metadata hồ sơ thay đổi trong state frontend. ID/hạn mức và toàn bộ tài khoản/chứng từ công nợ giữ nguyên; không có ô sửa số dư, khởi tạo nợ, điều chỉnh hoặc Thu nợ trên CRM này. Ngừng hoạt động hoặc đổi sang Khách lẻ không xóa/giấu công nợ đã có trong danh sách và tổng quan; hồ sơ lẻ còn số dư có nhãn riêng.
- [x] Sổ chưa khởi tạo dùng null, khác tài khoản đã khởi tạo 0đ. Tổng theo đúng sạp; cảnh báo hạn mức dựa nợ tổng, hạn mức toàn chợ được ghi rõ. KPI không đổi theo tìm kiếm/phân trang, có đổi theo bộ lọc sạp.
- [x] Inter cho chữ và số; full width, hai panel cân bằng, bảng có cuộn ngang khi cần, control CSS/search select/arrow phải, focus/invalid/disabled và animation chung/reduced-motion. 1280 px xếp hai panel dọc để giữ khả năng đọc.
- [x] Build/typecheck, kiểm tra dữ liệu/route/setup thực tế và Chrome; [ảnh và kết quả thực chạy](../evidence/customers-ui-20261208.md).
- [ ] Nghiệm thu100% toàn frame/mọi trạng thái vẫn mở; chưa kiểm trực tiếp mọi nhánh stale/status/retail và cài đặt giảm chuyển động. Không thay checklist tổng bằng tick source.

## Fixture và các khác biệt có chủ ý

18 khách sỉ; số liệu đối soát đủ bốn KPI Stitch: dư nợ48.650.000đ, mua thiếu8.650.000đ/11đơn, thu nợ6.400.000đ+cấn trả150.000đ,2khách trên85%hạn mức. Tổng mỗi sạp = nợ đầu + mua − thu khi mua − thu nợ − cấn trả + điều chỉnh. Ngày minh họa04/12/2026 thay nhãn “trong kỳ” không xác định. Không giả dữ liệu này là chứng từ thật.

Khách Bình Dương: Sạp1 9.000.000đ + Sạp2 5.200.000đ =14.200.000đ. Tỷ lệ hiển thị làm tròn đúng94,7%, thay giá trị94,6% ghi cứng trong source. Dòng Mua/Đã thu dùng số triệu ngắn như Stitch, tooltip có số đồng đầy đủ; số không rút gọn chính xác tới0,1triệu hiển thị nguyên đồng, không làm tròn mất tiền.

KH-0108: Sạp1 4.250.000đ, Sạp2 0đ, sạp khác chưa khởi tạo. Hiển thị đủ6sạp hiện có trong ứng dụng thay3card dữ liệu mẫu của frame. Hai chứng từ minh họa DB/PT không được dùng riêng để suy ra toàn bộ dư nợ; số dư có nợ đầu. Chưa có tài khoản hay chứng từ cho khách mới, không tự sinh nợ0đ.

Phone gốc KH-0108 là số riêng; nhập0908112233 sẽ tái hiện cảnh báo KH-0042 đúng frame. Sau xác nhận khác người, khách mới có ID riêng và không nhận công nợ của KH-0042. Footer Lưu/Hủy bổ sung để form hoạt động, không thêm trường chỉnh hạn mức hoặc thao tác thu nợ.

Chỉ vòng Sáng desktop UI-only; refresh khôi phục fixture. Không backend/API/DB, không backup SQL. WIP khác được giữ nguyên.
