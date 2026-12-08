# Kế hoạch và phiếu nhập — hoàn thiện trạng thái lịch sử thực nhận

Ngày 08/12/2026. Kiểm lại danh sách, metadata và HTML mới bằng MCP Stitch cho đủ **7 frame Sáng**. Nguồn không thay đổi so với lượt trước; cả 7 đã có UI/router, không có frame mới để cộng thêm. [Manifest MCP mới](../design/stitch-source/purchase-history-20261208.manifest.json) đối chiếu SHA256 sau `trimEnd` với [nguồn đã lưu](../design/stitch-source/purchase-routing-20261208.manifest.json) và cache HTML render.

## Checklist màn hình

| Tên | UI và router | URL |
| --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] | `/purchase-plans` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] | `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] | `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] | `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] | `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] | `/purchase-plans/receive/review?code=…` |
| ST-003 · Chờ chốt giá phiếu nhập | [x] | `/lot-costs?code=…` |

Tick chỉ xác nhận UI/router và phạm vi đã kiểm. Nghiệm thu giống 100% toàn frame vẫn mở; số màn có source toàn CRM giữ **56/91**, còn **35** chờ triển khai. [Bảy cặp ảnh nền](purchase-complete-20261208.md), [luồng tạo/Direct/chốt giá](purchase-remaining-20261208.md), [bộ lọc chốt giá](purchase-routing-20261208.md).

## Phần hoàn thiện

- [x] ST-010: mã phiếu thực nhận trong lịch sử có link router tới đúng ST-050 theo cả `code` và `receipt`.
- [x] Cảnh báo trùng mã lần giao tại ST-049 và form Direct mở đúng lần thực nhận đã ghi; chỉ về chi tiết tổng nếu dữ liệu không có chứng từ thực nhận tương ứng.
- [x] ST-050 có trạng thái lịch sử chỉ xem: giữ bố cục hai cột, thông tin lần giao và kết quả/lô; không có nút xác nhận hoặc phát sinh ghi nhận lại.
- [x] Lưu phần còn chờ sau mỗi lần nhận trong kết quả phiên. Khi nhận bù tiếp hoặc cập nhật giá, mở lại lần nhận cũ vẫn giữ lượng/giá/tình trạng và phần còn chờ tại lần đó. Không lấy tiến độ hiện tại làm lịch sử.
- [x] Mã lạ, mã chứng từ thuộc phiếu/sạp khác hoặc query lặp không hiển thị bản review đang chuẩn bị. Kết quả cũ không có dữ liệu tiến độ thì hiện thiếu dữ liệu, không suy ra 0 từ phiếu hiện tại.
- [x] Bảng ST-049 theo Stitch: tiêu đề nền trắng/chữ phụ, bỏ khung bo ngoài, ô tình trạng có giới hạn 220px; giảm chiều rộng tối thiểu bảng từ1300 xuống1120px, cuộn trong bảng ở desktop hẹp. Chi tiết bỏ ép ba số lẻ ở lượng nguyên; vẫn giữ tối đa3 số lẻ.
- [x] Giữ Inter, CSS riêng, select tìm kiếm, lịch thư viện, sidebar active và router hiện có. Không thêm backend/API.

## Kiểm tra Chrome

- [x] Từ chi tiết PN-0312-01 bấm PTN-DEMO-003: mở đúng URL lịch sử, Su su56kg chưa có giá, Cà rốt40kg vốn14.000đ, còn chờ4kg. Không có nút ghi lại.
- [x] ST-049 nhập LG-0312-A1: cảnh báo trùng xuất hiện, nút Xem lại bị khóa, Mở phiếu đã nhận trỏ đúng PTN-DEMO-003.
- [x] Tab đặt focus có outline trên link cảnh báo; Enter mở đúng lịch sử. Back quay về form. Reload URL lịch sử khôi phục đúng chứng từ fixture. Chứng từ mới tạo chỉ tồn tại trong phiên, reload khôi phục fixture như các màn khác.
- [x] URL `code=PN-0512-05&receipt=PTN-DEMO-003` hiện Không tìm thấy phiếu thực nhận, không hiển thị chứng từ của PN-0312-01.
- [x] Desktop hẹp cửa sổ1267×1405: lịch sử hai cột đọc đủ; form nhận có thanh cuộn ngang nằm trong bảng, heading/nút hành động không bị tràn. Desktop rộng2560×1409 giữ full width. Đây là kích thước cửa sổ/ảnh, không suy thành viewport.
- [x] Kết thúc tại `/purchase-plans`, cửa sổ phóng to, fixture ban đầu đã khôi phục.

## Ảnh đối chiếu

MCP không trả screenshot asset. Ảnh nguồn là **Chrome render HTML xuất từ Stitch MCP**, không phải ảnh canvas Stitch. Các snapshot ví dụ nhận hàng và chi tiết của prototype không cùng lượng; CRM giữ dữ liệu của phiếu xuyên suốt, không ép mâu thuẫn số liệu.

| Màn | HTML Stitch MCP | CRM bản cuối |
| --- | --- | --- |
| ST-010 · Chi tiết phiếu | [Nguồn](assets/purchase-history-20261208/ST-010-stitch-html.jpg) | [CRM](assets/purchase-history-20261208/ST-010-crm.jpg) |
| ST-049 · Nhận hàng | [Nguồn](assets/purchase-history-20261208/ST-049-stitch-html.jpg) | [CRM](assets/purchase-history-20261208/ST-049-crm.jpg) |
| ST-050 · Kết quả/lịch sử | [Nguồn](assets/purchase-history-20261208/ST-050-stitch-html.jpg) | [CRM lịch sử](assets/purchase-history-20261208/ST-050-history-crm.jpg) |

[Cảnh báo trùng và focus bàn phím](assets/purchase-history-20261208/ST-049-duplicate-crm.jpg) · [Form nhận desktop hẹp](assets/purchase-history-20261208/ST-049-narrow.jpg) · [Lịch sử desktop hẹp](assets/purchase-history-20261208/ST-050-history-narrow.jpg) · [URL sai phiếu](assets/purchase-history-20261208/ST-050-invalid-document.jpg). [Manifest ảnh](assets/purchase-history-20261208/manifest.json).

## Kiểm tra source và giới hạn

- [x] `npm run ui:check`: Vue/TypeScript và build đạt,1095modules, entry493,09kB.
- [x] **49/49** kiểm tra đạt: purchase-plans, purchase-flow, purchase-pricing, purchase-result-context, purchase-price-input, purchase-pricing-context, purchase-history, crm-router. Sau chỉnh CSS/format cuối, chạy lại **16/16** purchase-history, purchase-result-context và crm-router đạt.
- [x] Test mới nhận1kg rồi3kg, cập nhật giá phiếu hiện tại; lịch sử lần đầu vẫn giữ giá0đ và còn chờ3kg, lần sau có14.500,1234đ và đủ hàng. Gọi confirm từ trạng thái lịch sử không đổi dữ liệu. Kiểm sai phiếu/sạp, query array và không lộ review khác.
- [ ] Không chứng nhận100% mọi trạng thái toàn frame. ST-050 lịch sử là trạng thái chỉ xem của khung kết quả nguồn, có nhãn/sạp/thời điểm bổ sung; nguồn hiển thị đồng thời mẫu trước/sau còn CRM tách đúng trạng thái. Các sai khác đã ghi trước gồm SKU chung, số/mã DEMO, Inter thay monospace và form ban đầu rỗng vẫn được theo dõi. Chưa QA lại toàn bộ tạo/Direct/chốt giá, mọi bàn phím hoặc reduced motion trong lượt này.

Database ứng dụng không truy cập/không thay đổi; không backup/dọn SQL. WIP Sản phẩm/Inertia/Báo cáo ngoài phạm vi không đưa vào commit này.
