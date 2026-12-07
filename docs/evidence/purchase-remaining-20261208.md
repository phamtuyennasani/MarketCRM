# Kế hoạch và phiếu nhập — hoàn thiện giao diện còn lại

Ngày 08/12/2026, đọc mới `list_screens` và tải HTML của nhóm qua Stitch MCP trong project12100456644064816762. Nhóm vẫn có **7 frame Sáng**; cả 7đã có component/router. SHA256 của cả 7 nguồn mới khớp bản lưu sau bỏ whitespace cuối file: [manifest nguồn](../design/stitch-source/purchase-remaining-20261208.manifest.json). Không có frame mới chưa triển khai trong nhóm; lượt này hoàn thiện lỗi tìm thấy khi kiểm tra luồng.

## Checklist màn hình

| Tên | Giao diện và router | URL |
| --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] | `/purchase-plans` |
| ST-003 · Chờ chốt giá phiếu nhập | [x] | `/lot-costs` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] | `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] | `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] | `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] | `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] | `/purchase-plans/receive/review?code=…` |

Đánh dấu xác nhận UI/router và phạm vi kiểm tra đã nêu; chưa chứng nhận giống 100% mọi trạng thái của toàn frame. Bảy cặp ảnh ban đầu ở [purchase-complete](purchase-complete-20261208.md); nhánh nhận bù/đóng thiếu ở [purchase-group-review](purchase-group-review-20261208.md).

## Hoàn thiện cách nhập giá

- [x] Tìm thấy trực tiếp trong Chrome: nhập `12.000` tại màn chốt giá nhưng xem lại thành `12đ/kg` do bộ đọc cũ coi dấu chấm là dấu thập phân.
- [x] Adapter nhập giá Việt Nam dùng chung tại form tạo/Direct, nhận theo kế hoạch, sửa giá chi tiết và chốt giá. `12.000` hoặc `12000` đều thành12 nghìn đồng; `12.000,1234` giữ đủ 4 số lẻ. Chuỗi thập phân nội bộ giữ hợp đồng cũ; không đổi parser domain hoặc dùng float để đổi giá.
- [x] Giá trống vẫn là chưa có giá, khác 0; chặn dấu nhóm sai, số âm, quá 14 chữ số nguyên hoặc quá 4 số lẻ. Nới maxlength đủ cho dấu nhóm. Có hướng dẫn hiển thị và mô tả control; giá khi mở lại dùng đúng cách ghi Việt Nam.
- [x] Bản xem lại chốt giá lưu giá đã chuyển đổi trước xác nhận; xác nhận dùng đúng snapshot đó. Giá nháp thay đổi sau khi mở review không thay giá được xác nhận.
- [x] Lỗi sửa giá chi tiết chuyển focus tới ô `aria-invalid` tương ứng sau khi bỏ pattern cũ dùng dấu chấm thập phân.

## Kiểm tra trực tiếp Chrome

- [x] Danh sách mở các form bằng router thật. Select sạp/nhà cung cấp/sản phẩm có tìm kiếm; sạp 3 đang kiểm kê và sạp 4 chưa sẵn sàng hiện disabled. Lịch thư viện chọn 08/12/2026.
- [x] Nhập trực tiếp hai sản phẩm từ hai NCC: Su su 12,5 kg + Cà rốt 7,5 kg, hai giá để trống. Xem lại hiển thị 20 kg/2 SP/2 NCC; xác nhận mới tạo phiếu mock PN-0812-01 và hai mã lô DEMO.
- [x] Chi tiết sau nhận giữ 20 kg, thiếu 0, khóa thêm/sửa/xóa sản phẩm và xóa phiếu; còn cập nhật giá và link chốt giá đúng mã.
- [x] Chốt đồng thời hai dòng: vốn 12.000,1234/bán15.000 và vốn 18.000/bán22.000. Dialog xem lại, tab Đã chốt, lịch sử và chi tiết cùng giữ đúng giá; khối lượng và NCC không đổi. Tiến độ giá chuyển0/2 → 2/2 cho cả vốn/bán.
- [x] Mở lại editor chi tiết hiện đúng 12.000,1234 và15.000; chưa thay gì thì nút Lưu giá khóa.
- [x] Đã làm mới máy chủ Vite preview vì bản form cũ còn trong cache; xác nhận bằng AX/ảnh bản cuối có hướng dẫn giá. Kết thúc tại `/purchase-plans`, fixture khôi phục.

## Ảnh đối chiếu

Ảnh nguồn là **Chrome render HTML xuất từ Stitch MCP**, không phải screenshot asset do Stitch trả. Kích thước ảnh là cửa sổ 2560×1409, không suy thành viewport.

| Màn | Nguồn HTML MCP | CRM bản cuối |
| --- | --- | --- |
| ST-003 · Chờ chốt giá | [Stitch](assets/purchase-remaining-20261208/ST-003-stitch-html.png) | [CRM](assets/purchase-remaining-20261208/ST-003-crm.png) |
| ST-011 · Nhập trực tiếp | [Stitch](assets/purchase-remaining-20261208/ST-011-stitch-html.png) | [CRM](assets/purchase-remaining-20261208/ST-011-crm.png) |

- [Xem lại đúng giá](assets/purchase-remaining-20261208/ST-003-review-correct-prices.png).
- [Tab đã chốt và lịch sử](assets/purchase-remaining-20261208/ST-003-closed-result.png).
- [Chi tiết sau nhập trực tiếp](assets/purchase-remaining-20261208/ST-010-direct-result.png).
- [Mở lại giá đã chốt](assets/purchase-remaining-20261208/ST-010-reopen-prices.png).
- [Form2NCC trước sửa cách nhập giá](assets/purchase-remaining-20261208/ST-011-multisupplier-before-price-fix.png): bằng chứng nhánh Direct, không coi là ảnh bản cuối.
- [SHA256/kích thước 9 ảnh](assets/purchase-remaining-20261208/manifest.json).

Nguồn ST-011 là biến thể trùng lần giao đã điền sẵn; ảnh CRM bản cuối là form rỗng để nhập mới. Nguồn ST-003 có 4 dòng/3 phiếu; CRM chụp trong phạm vi 1 phiếu/3 dòng. Inter cho số, full width, control thư viện và dòng hướng dẫn giá là các khác biệt với HTML nguồn. Các cặp ảnh kiểm tra bố cục/control theo phạm vi đó, không dùng để tuyên bố pixel-perfect 100%.

## Kiểm tra source và phạm vi

- [x] `npm run ui:check`: Vue/TypeScript và production build đạt trên workspace hiện tại.
- [x] 46/46 kiểm tra đạt trong cùng lượt: `purchase-plans`, `purchase-flow`, `purchase-pricing`, `purchase-result-context`, `purchase-price-input`, `crm-router` với `node --test --test-concurrency=1`.
- [x] Regression thực thi setup của các form tạo/Direct/chi tiết/nhận và màn chốt giá: chuỗi giá Việt Nam chuyển đúng vào state, review chưa tăng tồn, giữ sản phẩm/lượng và giá snapshot. Test mới ban đầu lỗi harness khi unmount làm router reset; đã sửa vòng đời harness và chạy lại cả 46 đạt.
- [ ] Chưa chạy lại desktop hẹp, toàn bộ keyboard/focus, reduced motion hoặc mọi trạng thái của cả 7 frame trong lượt này. Nghiệm thu toàn frame vẫn mở, số màn triển khai của nhóm không tăng.

Toàn bộ thao tác dùng state phiên UI-only, không backend/API, không thay đổi database và không backup SQL. Các WIP Phiếu thu/Sản phẩm/Inertia ngoài nhóm giữ ngoài commit này.
