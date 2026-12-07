# Bàn giao và trách nhiệm — triển khai và kiểm tra

Ngày08/12/2026. Đọc mới catalog244screen qua Stitch MCP; đối chiếu tên/mã khớp catalog đã lưu. Tải lại3 nguồn HTML và kiểm SHA256 khớp bản render. MCP không có screenshot asset: ảnh nguồn bên dưới là **Chrome render HTML xuất từ MCP**, không phải ảnh canvas Stitch. [Manifest nguồn](../design/stitch-source/handoffs-20261208.manifest.json), [đặc tả giao diện/state](../design/handoffs-20261208.md).

## Checklist giao diện và router

| Tên | UI/router | URL |
| --- | --- | --- |
| ST-028 · Bàn giao ca tại sạp | [x] | `/handoffs` |
| ST-064 · Bàn giao · Hoạt động trong khoảng | [x] | `/handoffs/activity` |
| ST-084 · Giải quyết trách nhiệm bàn giao | [x] | `/handoffs/resolution` |

Sidebar Bàn giao ca mở ST-028; hồ sơ còn treo mở ST-084 với đúng mã/sạp; ST-028 mở ST-064. Link Dashboard và các route đã có được nối component thực. ST-084 active Bàn giao ca, ST-064 active Báo cáo; mã/sạp/chứng từ/mốc theo query. Audit sau cập nhật:56/91route có source,35chờ,0nghiệm thu toàn frame. Mục tiêu tổng chưa hoàn tất.

## Kiểm tra trực tiếp Chrome

- [x] ST-028 desktop2560×1409: danh sách/chi tiết5/7, khoản mục5triệu+27,25triệu−20nghìn−18triệu khớp14,23triệu, nhận hai chiều07:32ngày05/12. Nhãn chính đổi thành Ca ngày04/12theo quyết định mới của KH.
- [x] ST-084 đối chiếu nguồn, sửa phần form bị xếp một cột thành tiền/người cùng hàng, thêm đúng nền/viền các khối đối soát, viền trên form, màu dòng chọn và cỡ chữ KPI18px. Có ảnh trước căn chỉnh và ảnh bản cuối.
- [x] Nhập250.000đ, mở xem lại: số tiền/người/còn treo250.000đ hiển thị trước khi ghi. Xác nhận mới sinh QD-DEMO-0001; thực nhận vẫn8.500.000đ, trách nhiệm250.000đ, còn treo250.000đ; input/nút khóa.
- [x] Lập quyết định tiếp: số tiền mặc định phần còn treo, căn cứ rỗng cần bổ sung. Xác nhận QD-DEMO-0002, trách nhiệm tổng500.000đ/còn treo0, số hồ sơ còn treo0; thực nhận vẫn8.500.000đ, trạng thái không trở thành đã nhận đủ. Hai quyết định có mã riêng.
- [x] ST-064 mặc định: hoạt động BN-0412-01=200.000đ, QD-0412-01=50.000đ, tranh chấp0, gốc phát sinh trong khoảng0. Lũy kế gốc500.000−200.000−50.000=250.000đ. Không cộng gốc cũ vào KPI gốc trong khoảng.
- [x] Mở lịch thư viện, menu hiển thị trên khối KPI/bảng, Escape đóng. URL tại09:30ngày04/12 chỉ có BN200.000đ, QĐ0, còn treo300.000đ; quyết định10:00 chưa được tính.
- [x] Bấm Gốc·BN mở đúng BG-0312-01/Sạp1/BN-0412-01/asof09:30, dialog chỉ đọc200.000đ. Escape đóng, giữ mốc lịch sử. Không có nút quyết định ghi tại bản lịch sử.
- [x] Desktop cửa sổ1267×1405: panel trách nhiệm chuyển xuống, cuộn đến footer đủ hai nút; báo cáo KPI chuyển2cột, bảng có cuộn ngang trong khung và các link gốc không bị cắt khỏi trang. Khôi phục cửa sổ lớn, kết thúc tại `/handoffs`, fixture đã tải mới.

Không suy kích thước cửa sổ thành viewport. Chưa QA mobile/dark hoặc tự đổi thiết lập reduced motion của hệ điều hành.

## Ảnh đối chiếu

| Màn | HTML Stitch MCP | CRM bản cuối |
| --- | --- | --- |
| ST-028 · Bàn giao ca | [Nguồn](assets/handoffs-20261208/ST-028-stitch-html.png) | [CRM](assets/handoffs-20261208/ST-028-crm.png) |
| ST-084 · Giải quyết trách nhiệm | [Nguồn](assets/handoffs-20261208/ST-084-stitch-html.png) | [CRM](assets/handoffs-20261208/ST-084-crm.png) |
| ST-064 · Hoạt động trong khoảng | [Nguồn](assets/handoffs-20261208/ST-064-stitch-html.png) | [CRM](assets/handoffs-20261208/ST-064-crm.png) |

- [Xem lại250.000đ](assets/handoffs-20261208/ST-084-review.png), [kết quả một phần](assets/handoffs-20261208/ST-084-partial-result.png), [xử lý hết phần treo](assets/handoffs-20261208/ST-084-complete-result.png).
- [Lịch trên nội dung](assets/handoffs-20261208/ST-064-calendar.png), [mốc09:30](assets/handoffs-20261208/ST-064-cutoff-0930.png), [chứng từ liên kết](assets/handoffs-20261208/ST-028-linked-receipt.png).
- [Trách nhiệm desktop hẹp](assets/handoffs-20261208/ST-084-narrow.png), [footer form](assets/handoffs-20261208/ST-084-narrow-form.png), [báo cáo desktop hẹp](assets/handoffs-20261208/ST-064-narrow.png).
- [Trước căn chỉnh trách nhiệm](assets/handoffs-20261208/ST-084-before-polish.png), [trước căn chỉnh báo cáo](assets/handoffs-20261208/ST-064-before-polish.png). Hai ảnh này là bằng chứng lỗi đã sửa, không phải bản cuối.
- [Manifest17PNG đã kiểm kích thước/SHA256](assets/handoffs-20261208/manifest.json).

## Kiểm tra source

- [x] `npm run ui:check`: typecheck và production build đạt,1094modules, entry492,84kB.
- [x] `node --test --test-concurrency=1` với handoffs, debt-funds, crm-router, opening-routes: **37/37đạt**. Lượt đầu bộ31 kiểm tra bắt được lỗi gọi helper quỹ trong test thiếu context; sửa harness dùng `ledger`, chạy lại31đạt rồi mở rộng37đạt, không coi lượt lỗi là đạt.
- [x] Kiểm partial/full, quyền/sạp, người nhận, tiền dương/4số lẻ, stale/tamper/replay, thời điểm trước sự kiện, nghĩa vụ không tăng tiền nhận/quỹ/nợ; mốc lịch sử, nửa khoảng, cutoffbao gồm, phân biệt ngày ca và timestamp, tranh chấp không phải trách nhiệm, mã/chứng từ không đúng không fallback.
- [x] Thực thi setup ST-084 với router sống: review giữ đúng số tiền dù input sau đó thay đổi, tiếp tục xử lý phần còn treo, đổi mã đóng review và xóa kết quả cũ. Render SSR ba route và trạng thái URL lỗi, hồi quy sáu frame tồn đầu dùng lịch chung.
- [x] OpeningMomentField xử lý chuỗi ngày giờ URL không hợp lệ bằng nhãn/viền lỗi, không làm trang crash khi định dạng hoặc tự chuẩn hóa31/02 thành ngày khác.
- [x] Diff ứng dụng/tài liệu không có lỗi whitespace. HTML lưu trữ giữ nguyên27dòng trắng có khoảng trắng từ Stitch để bảo toàn SHA256 nguồn; không sửa nội dung nguồn chỉ để làm sạch bản lưu.

## Phần còn mở

- [ ] Chưa nghiệm thu giống100% mọi trạng thái/frame. Inter thay mono theo yêu cầu KH; ngày ca thay cặp ngày; có link báo cáo, xem thêm hồ sơ, hộp xác nhận/kết quả và timestamp đầy đủ bổ sung. Thời điểm/chi tiết fixture không hiện trên nguồn là dữ liệu minh họa.
- [ ] ST-056, các tab báo cáo tài chính/vận hành và ST-062 xuất CSV vẫn là route chờ. Tab Bàn giao phát sinh trong khoảng đi đúng ST-056; không giả hoàn thành báo cáo cha hoặc xuất file tại chỗ. Chưa cộng các màn này vào số triển khai.
- [ ] Chưa có ca xử lý do máy chủ cấp cho quyết định quản lý mới: timestamp có thật trong phiên, ngày ca để null và không tự gán về ca gốc. Báo cáo ca chỉ dùng metadata đã xác nhận, báo cáo ngày-giờ vẫn tra được sự kiện.
- [ ] Chưa kiểm trực tiếp toàn bộ bàn phím/focus, mọi chế độ thời gian qua lịch hoặc reduced motion; domain4chế độ có test. Chưa nối backend/API, tiền/tồn/nghĩa vụ thật.

Database nguồn không thay đổi, không backup/dọn SQL. WIP Sản phẩm/Inertia ngoài phạm vi giữ nguyên và không đưa vào commit.
