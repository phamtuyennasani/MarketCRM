# Phiếu thu & Sửa sai — checklist và đối chiếu Stitch

**Liên kết đích đã triển khai tiếp:** ST-026/030/079/080 có UI/router trong [nhóm Sổ nợ và Quỹ tiền](debt-funds-ui-20261208.md). Link từ Phiếu thu giữ context/mã/khách/sạp/quỹ; bút sửa đã duyệt đọc đúng world. Các ghi chú “đích còn chờ” bên dưới là checkpoint trước nhóm này, không phải trạng thái hiện tại.

Ngày 08/12/2026. Triển khai sáu frame Sáng trên standalone Vue UI-only; không backend/API/database. Đọc mới `list_screens`, `get_screen`, `download_file`; sáu nguồn khớp bản lưu sau chuẩn hóa whitespace. [Đặc tả và tính toán](../design/receipts-20261208.md), [manifest nguồn](../design/stitch-source/receipts-20261208.manifest.json).

## Checklist màn hình và hai ảnh đối chiếu

Ảnh nguồn là **Chrome render HTML xuất từ MCP Stitch**; MCP không cung cấp screenshot asset. Ảnh CRM chụp ứng dụng thật bằng CUA. Sáu cặp dưới là bố cục bản cuối, không phải ảnh tạo bằng AI.

| Màn | UI/router | Stitch HTML | CRM |
| --- | --- | --- | --- |
| ST-025 · Phiếu thu & Chi hoàn | [x] `/receipts` | [Nguồn](assets/receipts-20261208/ST-025-stitch-html.png) | [CRM](assets/receipts-20261208/ST-025-crm.png) |
| ST-039 · Đổi khách đủ nợ | [x] `/receipts/corrections/customer` | [Nguồn](assets/receipts-20261208/ST-039-stitch-html.png) | [CRM](assets/receipts-20261208/ST-039-crm.png) |
| ST-040 · Đổi khách vượt nợ | [x] `/receipts/corrections/customer-refund` | [Nguồn](assets/receipts-20261208/ST-040-stitch-html.png) | [CRM](assets/receipts-20261208/ST-040-crm.png) |
| ST-073 · Form sửa số tiền | [x] `/receipts/corrections/amount` | [Nguồn](assets/receipts-20261208/ST-073-stitch-html.png) | [CRM](assets/receipts-20261208/ST-073-crm.png) |
| ST-074 · Form sửa khách | [x] `/receipts/corrections/customer/edit` | [Nguồn](assets/receipts-20261208/ST-074-stitch-html.png) | [CRM](assets/receipts-20261208/ST-074-crm.png) |
| ST-075 · Xem lại & Chờ duyệt | [x] `/receipts/corrections/review` | [Nguồn](assets/receipts-20261208/ST-075-stitch-html.png) | [CRM](assets/receipts-20261208/ST-075-crm.png) |

Các route con giữ sidebar Phiếu thu & Chi hoàn active. `code`, `request`, `draft`, `context` giữ đúng phiếu/yêu cầu/bộ số liệu qua các bước. URL hoặc ID không tồn tại hiện trạng thái rõ; không tự mở phiếu khác.

## Đã kiểm trực tiếp trong Chrome

- [x] ST-025: thấy đúng 18,4 triệu thu, 620 nghìn chi, 17,78 triệu chênh lệch và 1 phiếu chờ đối soát. Nút sửa số tiền/khách mở form đúng mã bằng router.
- [x] ST-073: tiền thối 2 triệu vượt thực đưa 1,8 triệu bị chặn; thực giữ hiện“—”, toast và viền/focus về ô tiền thối. Khôi phục 500 nghìn thì thực giữ 1,3 triệu; xem lại hiện nợ 4,25 → 4,45 triệu, tác động tiền mặt −200 nghìn.
- [x] Gửi yêu cầu chưa hiện kết quả áp dụng. Xóa lý do quyết định rồi duyệt bị chặn; nhập lý do mở dialog rồi xác nhận mới hiện kết quả. Sau duyệt khóa thao tác lặp. Đã sửa viền lỗi còn giữ sau thành công và ô note phải hiển thị quyết định đã lưu khi mở lịch sử.
- [x] Về ST-025 sau sửa vẫn thấy bản gốc 1,5 triệu, hiệu lực 1,3 triệu và link yêu cầu đã duyệt. KPI thu giảm còn 18,2 triệu, tiền đã chi giữ 620 nghìn.
- [x] ST-074: khóa sạp 1, select chỉ hiện Cô Ba và Chú Năm đã khởi tạo tại sạp 1; tìm“cô ba” lọc đúng lựa chọn. Đổi sang Cô Ba 3,1 triệu mở ST-039, phân bổ 1,5 triệu; duyệt cho nợ Lan 5,75 triệu/Cô Ba 1,6 triệu, quỹ không đổi.
- [x] ST-040: bộ số liệu riêng Cô Ba 1,3 triệu; xem trước chỉ phân bổ 1,3/1,5 triệu, nghĩa vụ hoàn 200 nghìn. Dialog có đủ giữ lại1,5triệu/phải hoàn 200 nghìn/biến động quỹ0. Kết quả duyệt vẫn thực chi 0, còn phải hoàn 200 nghìn; ưu tiên nợ khách đúng trước khách cũ theo frame.
- [x] Bố cục cuối ST-040 ở cửa sổ 1267 px vẫn đọc được số liệu/control, tự xuống dòng tên/tiêu đề, không mất kết quả. Khôi phục cửa sổ rộng, kết thúc tại `/receipts` và fixture ban đầu.

## Ảnh kiểm tra trạng thái

- [Lỗi tiền thối và focus](assets/receipts-20261208/ST-073-invalid-change.png).
- [Kết quả sửa tiền](assets/receipts-20261208/ST-075-approved.png), [bản gốc và hiệu lực](assets/receipts-20261208/ST-025-original-and-effective.png).
- [Kết quả đổi khách đủ nợ](assets/receipts-20261208/ST-039-approved.png).
- [Dialog nghĩa vụ hoàn](assets/receipts-20261208/ST-040-confirm.png), [kết quả bản cuối](assets/receipts-20261208/ST-040-approved.png), [desktop hẹp bản cuối](assets/receipts-20261208/ST-040-desktop-narrow.png).

Các ảnh kiểm luồng A/B, lỗi form và dialog được chụp trước lượt căn spacing/bố cục cuối; dùng để chứng minh trạng thái/tính toán đã kiểm, không thay thế sáu cặp bản cuối. Kết quả và desktop hẹp ST-040 đã chụp lại sau căn cuối. [Kích thước/SHA256 của19 ảnh](assets/receipts-20261208/manifest.json) ghi rõ giai đoạn; kích thước là cửa sổ, không suy thành viewport.

## Kiểm tra source

- [x] `npm run ui:check`: Vue/TypeScript và production build đạt sau chỉnh cuối.
- [x] 26/26 kiểm tra đạt trong cùng lượt: 15 receipt và 11 router/render/dev fallback, chạy `node --test --test-concurrency=1`. Có kiểm thử âm, exact decimals/null/0, quỹ gốc đã chốt/chuyển khoản, quyền/sạp, snapshot drift/tamper, refresh giữ đề xuất ban đầu, từ chối, chống lặp; component đóng băng note và xóa dialog khi đổi route.
- [x] SSR kiểm riêng nguồn chuyển khoản: hiển thị biến động quỹ chuyển khoản, giữ tiền mặt không đổi; tạo preview chưa sửa số dư. Các guard mock không được gọi là kiểm quyền backend.
- [x] Kiểm kê tự động 49/91 route có source ; 42 còn chờ ; 0 nghiệm thu toàn frame. Danh sách MCP mới khớp 244 tên/ID catalog, vẫn 91 Sáng/89 Tối.

## Sai khác và phạm vi còn mở

- [ ] Chưa chứng nhận giống 100% mọi trạng thái toàn frame. Dùng Inter cho số, full width, select tìm kiếm, lịch khoảng ngày ca thay lịch native/ngày lịch nguồn theo yêu cầu KH. Có thêm phân trang, link vào form sửa, dữ liệu người gửi/căn cứ để quyết định và dialog xác nhận. Nguồn HTML minh họa đồng thời Chờ duyệt/Đã duyệt/Nguồn thay đổi; CRM hiển thị từng trạng thái thực nên chiều cao panel có thể khác.
- [ ] Native chưa kiểm mọi nhánh từ chối/nguồn thay đổi/refresh, mọi quyền, quỹ chuyển khoản hoặc ca gốc đã chốt. Các nhánh đó có kiểm thử source/domain; chưa dùng làm chứng nhận native toàn bộ.
- [ ] Chưa kiểm trực tiếp toàn bộ keyboard/focus và cấu hình reduced motion; CSS/semantics có triển khai. Dark/mobile ngoài phạm vi lượt này.
- [ ] Link Sổ nợ ST-030 và Quỹ ST-026 đã giữ đúng context qua router nhưng màn đích còn chờ triển khai; số dư fixture các nhóm khác chưa đồng bộ. Không coi hoàn thành toàn CRM chỉ từ nhóm này.

Backend/API/database không thay đổi; không backup SQL. WIP Sản phẩm/Inertia ngoài nhóm giữ ngoài commit.
