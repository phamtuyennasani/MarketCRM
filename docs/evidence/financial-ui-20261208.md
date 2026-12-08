# Báo cáo tài chính — kiểm tra source và router

Ngày08/12/2026. [Thiết kế/phạm vi](../design/financial-20261208.md), [9nguồn MCP có SHA256 raw](../design/stitch-source/financial-20261208.manifest.json). Đã đọc mới9frame từ Stitch, dựng giao diện, nối route và sidebar cha Báo cáo. Nghiệm thu trực quan còn chờ.

## Checklist

| Màn hình | Source/UI/router | QA trực tiếp và cặp ảnh |
| --- | --- | --- |
| ST-033 · Báo cáo & Tổng hợp | [x] | [ ] |
| ST-052 · Doanh thu | [x] | [ ] |
| ST-053 · Thực thu | [x] | [ ] |
| ST-054 · Công nợ | [x] | [ ] |
| ST-055 · Quỹ tiền mặt | [x] | [ ] |
| ST-056 · Bàn giao - Người giữ tiền | [x] | [ ] |
| ST-089 · Hoàn tiền | [x] | [ ] |
| ST-062 · Xuất CSV & Số liệu thay đổi | [x] | [ ] |
| ST-063 · Bộ chọn thời gian4chế độ | [x] | [ ] |

Không tick nghiệm thu toàn frame. Kiểm kê source tăng56→65/91, còn26route chờ triển khai; nhóm báo cáo còn6frame vận hành ST-048/057–061. Mục tiêu toàn CRM vẫn active.

## Kiểm tra tự động

- [x] `npm run ui:check`: Vue/TypeScript và production build đạt,1121modules, entry494,04kB.
- [x] `node --test --test-concurrency=1 tests/Frontend/reports-financial.test.mjs tests/Frontend/handoffs.test.mjs tests/Frontend/crm-router.test.mjs`: **34/34 đạt**.
- [x] Doanh thu18đơn duy nhất dù tổng nhóm21;245kg, net4,55triệu. Receipt segments và người bán/thu giao nhau; delta−200nghìn không cộng đôi, vẫn có trong cửa sổ khi root ngoài khoảng.
- [x] Công nợ kiểm known_at tại cuối cửa sổ; ca qua đêm lấy ranh giới được lưu. Refund/payout/reservation dựng prefix; receipt history giữ nguyên sau payout.
- [x] Cash DATES chọn phiên có activity cũ; số dư tại cutoff, không cộng ending balances. ORIGINAL lấy source set đóng độc lập với live, không hấp thụ nguồn post-close cùng timestamp; thiếu biên bản không thay bằng0.
- [x] Snapshot export giữ nguyên khi nguồn live đổi, phát hiện thay đổi đúng phạm vi và quyền/owner bị thu hồi; không stale chỉ vì sạp khác thay đổi.
- [x] CSV xuất đầy đủ5dòng fixture, BOM/CRLF/quote/newline/formula escape/signed numeric, SHA256 khớp bytes; vượt20.000dòng bị chặn.
- [x]9route render component thật, ready flag/sidebar cha/Back đúng; ST-064 CSV dùng đúng hai activity200nghìn/50nghìn, không dùng cohort8,5triệu của fixture báo cáo khác.

Lượt đầu có1assert của test nhầm rằng tên Cô Sáu chỉ thuộc cohort; fixture ST-064 cũng có tên này. Sửa assert theo mã gốc và số tiền để kiểm đúng mục tiêu, chạy lại cả34kiểm tra đạt. Các phép tính khác và source được giữ theo hợp đồng B18.

## QA trực quan chưa thực hiện

- [ ] Mở từng màn trên Chrome, đối chiếu full width desktop rộng/hẹp, Inter, khoảng cách/cột/tab/control và trạng thái nguồn.
- [ ] Chụp9cặp ảnh HTML Stitch–CRM. MCP không trả screenshot asset; khi có ảnh, phải ghi rõ ảnh nguồn là Chrome render HTML MCP.
- [ ] Bàn phím/focus/Escape của dropdown và dialog, lịch4mode, reduced motion, Back/Reload URL trong Chrome.
- [ ] Tải CSV thật qua trình duyệt, thử lại/lỗi/stale trên giao diện; bộ kiểm hiện chỉ xác minh domain và render, chưa phải kiểm download native.

**Lý do dừng Computer Use:** tool trả “could not determine the current browser URL on Windows with enough confidence to enforce policy” và dừng Computer Use trong turn. Không gọi thêm input/khôi phục bằng cách khác. Chưa lấy được ảnh của nhóm này, không dùng ảnh cũ hoặc dựng ảnh để thay bằng chứng. Browser QA sẽ tiếp tục khi phiên Computer Use có thể xác định URL.

## Phạm vi và giới hạn

Giữ các khác biệt dữ liệu/tổng nguồn được nêu trong thiết kế, không chứng nhận100%. Home snapshot tuần độc lập với bộ chi tiết; vận hành còn chờ. Fixture không thay thế proof/readers/ACL backend; capture/export chỉ tồn tại trong phiên. Không database/API/SQL backup. WIP Sản phẩm/Inertia và các nguồn vận hành đang chờ không đưa vào commit mốc này.
