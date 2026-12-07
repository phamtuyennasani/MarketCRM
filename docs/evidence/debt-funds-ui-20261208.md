# Sổ nợ và Quỹ tiền — triển khai và đối chiếu 08/12/2026

Đã đọc Stitch MCP mới: 244 screen, tên/ID khớp catalog. Tải bốn HTML nguyên bản và kiểm SHA256 với file đã lưu/cache dùng chụp ảnh: [manifest nguồn](../design/stitch-source/debt-funds-20261208.manifest.json). MCP trả screenshot rỗng; ảnh “Stitch” dưới đây là **Chrome render HTML xuất MCP**, không phải screenshot asset của Stitch.

## Checklist giao diện/router

| Tên | UI/router | URL |
| --- | --- | --- |
| ST-026 · Quỹ & Nguồn tiền | [x] | `/cash-funds` |
| ST-030 · Sổ nợ, Nợ đầu & Điều chỉnh | [x] | `/debt-ledger` |
| ST-079 · Khởi tạo nợ đầu — Form & Xem lại | [x] | `/debt-ledger/opening` |
| ST-080 · Điều chỉnh công nợ — Drawer thật | [x] | `/debt-ledger/adjustments/create` |

Sidebar mở ST-026/030, hai form con dùng parentST-030. Các CTA nối router thật, đúng khách/sạp/mã/context; không còn PendingScreen cho bốn frame này. Audit hiện **53/91 có source, 38 chờ triển khai, 0 nghiệm thu toàn frame**; checkbox trên không chứng nhận pixel-perfect. [Kiểm kê hiện hành](../../DANH_SACH_CRM_HIEN_TAI.md), [đặc tả](../design/debt-funds-20261208.md).

## Kiểm tra source

- [x] `npm run ui:check`: TypeScript/Vue và production build đạt,1084modules, entry492,04kB. Lượt typecheck đầu bắt được narrowing trong callback của tiêu đề lịch sử; đã chuyển thành computed riêng và chạy lại đạt.
- [x] **35/35** kiểm tra đạt trong cùng lượt: `node --test --test-concurrency=1 tests/Frontend/debt-funds.test.mjs tests/Frontend/receipt-corrections.test.mjs tests/Frontend/crm-router.test.mjs`.
- [x] Nợ đầu0 khác null, chỉ ghi một lần, cần quyền/sạp/đóng băng/căn cứ; mã trùng, số âm, giá sai định dạng hoặc chưa xác minh đều bị chặn. Giữ source và các tài khoản khác.
- [x] Điều chỉnh4.250.000−250.000=4.000.000đ, giữ nợ đầu4.450.000đ, nguồn thu/trả bất biến, không đổi quỹ. Chặn số0, âm dư nợ, thiếu lý do/căn cứ, ca đóng, sai quyền, stale/tamper và lặp.
- [x] Đối chiếu số dư trước/phát sinh/sau của sổ nợ và quỹ; tổng tiền mặt46.850.000đ, ngân hàng28.900.000đ. Quỹ lịch sử đã chốt không cộng lại vào tổng hiện tại; thiếu số dư không coi là0.
- [x] Projection standard/refund độc lập. Duyệt sửa phiếu thu1,5→1,3triệu hiện nợ4,45triệu, quỹ9,8triệu và bút sửa đúng world; không đổi fixture Sổ nợ hoặc world khác. Chưa duyệt chưa đổi số dư.
- [x] Router/SSR đủ bốn layout, parent navigation, context/customer/fund sai không tự mở chứng từ khác. Khách đã biết nhưng chưa khởi tạo hiển thị trạng thái và link khởi tạo. Test link thật từ Phiếu thu giữ code/site/fund/context, tránh nhảy từ Bếp5,2triệu sang ví dụ12,8triệu hoặc ngân hàng20triệu sang28,9triệu.

## Kiểm tra trực tiếp Chrome

- [x] Bốn source HTML và bốn CRM bản cuối ở cửa sổ2560×1409; hai form ở desktop1267×1405. Kích thước cửa sổ không được suy thành kích thước viewport.
- [x] Sổ nợ mở đúng Chị Lan/Sạp1, ba phát sinh1450k/−1500k/−150k, dư4,25triệu. CTA mở drawer đúng querykhách/sạp.
- [x] Nhập−4.250.001đ bị chặn vì âm dư nợ; sửa−250.000đ → modal xem lại4,25→4triệu → xác nhận mới có DCN-0512-01. Form khóa sau ghi, lịch sử có bút riêng, giữ số gốc. Qua router sang Quỹ vẫn14.230.000đ.
- [x] Từ drawer mở nợ đầu; Chú Năm ban đầu—/Chưa khởi tạo. Xem lại0đ chưa ghi; xác nhận mới có ND-0512-01, số0đ/Đã khởi tạo và nút ghi bị khóa. Về Sổ nợ giữ Chú Năm0đ và Chị Lan4triệu trong cùng phiên.
- [x] Select tìm “cô ba” chỉ còn đúng khách; khách đã khởi tạo disabled. Đổi khách xóa căn cứ của Chú Năm, không mang nhầm sang Cô Ba. Desktop hẹp form/drawer xếp dọc, nút và bảng đủ chỗ đọc.
- [x] Chọn nguồn ngân hàng đổi đúng panel28.900.000đ. Bấm sidebar Quỹ mở URL thật. Không có lệnh mở/cấp tiền hoặc chi tiền trên màn này.
- [x] Bắt được link Phiếu thu→Quỹ chưa mang context; đã sửa và kiểm lại URL có context/mã phiếu, số dư nguồn10.000.000đ, link quay lại đúng PT-0512-08. Link Sổ nợ cũng giữ context/mã, dư đầu— khi thiếu lịch sử. Bắt thêm việc cộng quỹ cũ3triệu vào quỹ hiện tại10triệu; đã loại quỹ đã chốt khỏi KPI và chụp lại đúng10triệu.
- [x] Kết thúc tại `/cash-funds`, fullscreen, fixture khôi phục sau full reload.

## Ảnh đối chiếu

| Màn | HTML nguồn Stitch MCP | CRM bản cuối |
| --- | --- | --- |
| ST-026 · Quỹ tiền | [Stitch](assets/debt-funds-20261208/ST-026-stitch-html.png) | [CRM](assets/debt-funds-20261208/ST-026-crm.png) |
| ST-030 · Sổ nợ | [Stitch](assets/debt-funds-20261208/ST-030-stitch-html.png) | [CRM](assets/debt-funds-20261208/ST-030-crm.png) |
| ST-079 · Nợ đầu | [Stitch](assets/debt-funds-20261208/ST-079-stitch-html.png) | [CRM](assets/debt-funds-20261208/ST-079-crm.png) |
| ST-080 · Điều chỉnh | [Stitch](assets/debt-funds-20261208/ST-080-stitch-html.png) | [CRM](assets/debt-funds-20261208/ST-080-crm.png) |

[Nợ đầu0đ đã ghi](assets/debt-funds-20261208/ST-079-zero-result.png) · [Sổ nợ sau ghi](assets/debt-funds-20261208/ST-030-posted-balances.png) · [Xem lại điều chỉnh](assets/debt-funds-20261208/ST-080-review.png) · [Kết quả điều chỉnh trước căn spacing](assets/debt-funds-20261208/ST-080-result-before-polish.png).

[Nợ đầu desktop hẹp](assets/debt-funds-20261208/ST-079-narrow.png) · [Drawer desktop hẹp](assets/debt-funds-20261208/ST-080-narrow.png) · [Quỹ từ Phiếu thu](assets/debt-funds-20261208/ST-026-receipt-context.png) · [Sổ nợ từ Phiếu thu](assets/debt-funds-20261208/ST-030-receipt-context.png).

[Manifest16ảnh](assets/debt-funds-20261208/manifest.json) ghi SHA256/kích thước và giai đoạn. Ba ảnh functional (review/result điều chỉnh và số dư sổ sau ghi) chụp trước căn spacing/copy cuối; không dùng chúng thay bốn cặp bản cuối để nghiệm thu hình thức.

## Giới hạn

- [ ] Chưa chứng nhận100% toàn frame: Inter cho số thay mono trong HTML nguồn, header/sidebar dùng chung, dialog xem lại/guard kết quả thực, link mở toàn bộ sổ, bảng sử dụng label nghiệp vụ đầy đủ, hướng dẫn số/các trạng thái lỗi; Quỹ thêm disclosure các nguồn còn lại và tổng phát sinh trước mốc. Danh sách ban đầu/tỷ lệ và bố cục bốn màn đã đối chiếu qua ảnh, nhưng vẫn cần nghiệm thu toàn bộ trạng thái.
- [ ] Lịch sử nợ đầu cũ của Chị Lan hiển thị “Đã ghi nhận”, không giả thành kết quả của lần bấm mới. Sau xác nhận0đ mới hiện “Đã ghi nhận thành công” cho đúng mã vừa tạo.
- [ ] Sổ nợ và Quỹ từ Phiếu thu chưa có toàn bộ lịch sử đầu kỳ trong fixture; để— và giải thích phạm vi, không dựng số hoặc cho khởi tạo/điều chỉnh vào world thiếu cơ sở. Projection giữ các bút sửa đã duyệt có snapshot riêng.
- [ ] Chưa kiểm trực tiếp toàn bộ keyboard/focus, reduced motion hoặc mọi nhánh stale/ACL trên Chrome; các guard nêu trên có test, media reduced-motion có source, không coi đó là chứng nhận thiết bị/keyboard đầy đủ. Chưa QA mobile/dark theo phạm vi KH.

Không backend/API/DB, không backup SQL. WIP Sản phẩm/Inertia và các file ngoài nhóm được giữ ngoài commit.
