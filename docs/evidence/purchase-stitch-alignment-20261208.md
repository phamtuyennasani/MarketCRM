# Kế hoạch và phiếu nhập — đối chiếu dữ liệu trình diễn với Stitch

Ngày 08/12/2026, đọc mới danh sách và tải lại cả 7 frame Sáng bằng Stitch MCP. Cả 7 HTML khớp nguồn đã lưu; cache HTML dùng chụp đối chiếu cũng khớp nguồn mới. [Manifest SHA256](../design/stitch-source/purchase-stitch-alignment-20261208.manifest.json). MCP không trả screenshot asset, nên ảnh nguồn bên dưới là **Chrome render HTML xuất từ Stitch MCP**.

## Checklist giao diện và router

| Tên | UI và router | URL |
| --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] | `/purchase-plans` |
| ST-003 · Chờ chốt giá phiếu nhập | [x] | `/lot-costs` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] | `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] | `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] | `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] | `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] | `/purchase-plans/receive/review?code=…` |

Cả 7 đã có UI/router trước lượt này, không cộng thêm màn mới. Tick trên xác nhận triển khai trong phiên UI-only; nghiệm thu toàn frame vẫn mở. [Bảy cặp ảnh trước](purchase-complete-20261208.md), [luồng tạo/Direct/chốt giá](purchase-remaining-20261208.md).

## Thay đổi trong lượt này

- [x] Bỏ mẫu 3 sản phẩm/3 NCC giống nhau ở các phiếu đầu danh sách. Trang đầu nay đúng thứ tự KH-0512-06, PN-0512-05, PN-0512-03, PN-0312-01, PN-0512-04; lần lượt 2/2/3/2/2 mặt hàng và NCC. Thay một phiếu phụ minh họa bằng PN-0512-03 để giữ 14 phiếu và KPI 2 nháp/4 chờ/7 đã nhận/1 thiếu.
- [x] Phiếu PN-0312-01 đúng ví dụ chi tiết: Su su/Vựa Đà Lạt Xanh dự kiến 60 kg, nhận 56 kg, thiếu 4 kg; Cà rốt/Nông trại Đức Trọng 40/40 kg. Vốn Su su trống, bán 15.000đ; Cà rốt vốn 14.000đ, bán 19.000đ. Tiến độ vốn/bán 1/2 · 2/2.
- [x] Phiếu Direct có 2 dòng, vốn 2/2 và bán 1/2; phiếu đã nhận đủ có 3 dòng, 3/3 cả hai giá. Các lượng/giá chi tiết không xuất hiện trên frame danh sách là giá trị mẫu bổ sung, không coi là dữ liệu nguồn thật. Không thay danh mục sản phẩm/NCC dùng chung.
- [x] Các test chọn chứng từ bằng mã thay vì phụ thuộc vị trí phần tử; giữ kiểm tra giá trống/0, 4 số lẻ, stale snapshot, khóa cấu trúc sau nhận và không áp dụng lần hai. Ca kiểm thử chốt nhiều dòng tự tạo hai dòng còn thiếu giá, tách khỏi ví dụ Direct chỉ thiếu một dòng.

## Kiểm tra trực tiếp Chrome

- [x] Desktop cửa sổ 1267×1405: form tạo và danh sách co giãn; bảng rộng có thanh cuộn ngang trong bảng. Các nút hành động đầu trang và footer vẫn hiển thị. Không suy kích thước cửa sổ thành viewport.
- [x] Desktop toàn màn hình 2560×1409: chụp cặp nguồn/CRM của ST-002 và ST-010 sau thay đổi fixture.
- [x] Form nhận đúng mã PN-0312-01 chỉ chọn Su su còn thiếu 4 kg; Cà rốt đủ hàng mặc định không chọn, ô nhập bị khóa. Mã LG-DEMO-STITCH-A2 → xem lại chưa có mã kết quả → xác nhận mới sinh PTN-DEMO-009/LO-DEMO-9-1 và trạng thái Đã nhận đủ. Nút xác nhận khóa sau áp dụng.
- [x] Link kết quả mở đúng chi tiết: 100 kg đã nhận, thiếu 0, không còn thêm/sửa/xóa sản phẩm hoặc nhận tiếp. Link chốt giá giữ `code=PN-0312-01`, chỉ hiển thị Su su thiếu vốn và giữ bán 15.000đ.
- [x] Tìm trạng thái “Nhận thiếu” trong select, chọn và lọc còn đúng 1 phiếu; nút Đóng thiếu mở đúng mã. Chọn lý do, nhập căn cứ và xác nhận: giữ 96 kg thực nhận, 4 kg chênh lệch, chỉ đóng phần chờ giao bù. Không biến chênh lệch thành hao hụt.
- [x] Kết thúc trở lại `/purchase-plans`, tải lại khôi phục fixture ban đầu.

## Ảnh đối chiếu

| Màn | HTML Stitch MCP | CRM |
| --- | --- | --- |
| ST-002 · Danh sách | [Nguồn](assets/purchase-stitch-alignment-20261208/ST-002-stitch-html.png) | [CRM](assets/purchase-stitch-alignment-20261208/ST-002-crm.png) |
| ST-010 · Chi tiết | [Nguồn](assets/purchase-stitch-alignment-20261208/ST-010-stitch-html.png) | [CRM](assets/purchase-stitch-alignment-20261208/ST-010-crm.png) |

- [Danh sách desktop hẹp](assets/purchase-stitch-alignment-20261208/ST-002-narrow.png).
- [Form tạo desktop hẹp, trước thay đổi fixture danh sách](assets/purchase-stitch-alignment-20261208/ST-009-narrow-before.png): form không đổi trong lượt này.
- [Kết quả nhận bù](assets/purchase-stitch-alignment-20261208/ST-050-received-result.png).
- [Chốt giá đúng mã phiếu](assets/purchase-stitch-alignment-20261208/ST-003-document-context.png).
- [Đóng thiếu giữ nguyên 96/100 kg](assets/purchase-stitch-alignment-20261208/ST-010-short-closed.png).
- [Manifest 9 ảnh, SHA256 và kích thước đã kiểm](assets/purchase-stitch-alignment-20261208/manifest.json).

## Kiểm tra source và giới hạn

- [x] `npm run ui:check`: typecheck và production build đạt, 1072 modules; entry 491,18 kB.
- [x] 46/46 kiểm tra trong cùng lượt: `node --test --test-concurrency=1` với purchase-plans, purchase-flow, purchase-pricing, purchase-result-context, purchase-price-input, crm-router. Lượt đầu bắt được test còn phụ thuộc dữ liệu 3 dòng và mã fixture phụ cũ; đã sửa ca kiểm thử giữ nguyên mục tiêu, chạy lại cả 46 đạt.
- [ ] Chưa chứng nhận giống 100% mọi trạng thái. Cặp ảnh vẫn thấy Inter cho số thay monospace nguồn, SKU chung RAU-001/002 thay mã viết trong prototype, nhãn Đã nhận đủ theo yêu cầu KH, thêm link quay lại/cập nhật giá, lịch sử DEMO và form lý do ban đầu rỗng. Khoảng cách cột Dự kiến/Chốt cước đã nới theo yêu cầu trước. Các sai khác này không được ẩn bằng tick source.
- [ ] ST-049/050 dùng số liệu của phiếu được chọn; không ép ví dụ 100/60 kg Su su và 80/0 kg Cà rốt trên prototype nhận hàng vào phiếu PN-0312-01 có 60/56 và 40/40 ở prototype chi tiết. Nguồn hai màn không cùng snapshot; UI giữ dữ liệu phiếu nhất quán qua router.
- [ ] Chưa kiểm lại toàn bộ bàn phím, reduced motion hoặc mọi nhánh tạo/Direct trong lượt này; dùng bằng chứng trước cho phần đã thực kiểm, không suy thành nghiệm thu toàn frame.

Toàn bộ thay đổi là fixture và bằng chứng frontend, không gọi backend/API hoặc thay database. Không backup SQL. WIP Sản phẩm/Inertia và các file ngoài phạm vi được giữ ngoài commit.
