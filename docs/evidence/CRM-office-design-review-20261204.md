# Review thiết kế và nguồn nền CRM văn phòng — 04/12/2026

**fix** — hướng hình ảnh phù hợp để chuẩn bị khóa hệ thống; còn hai điểm nguồn cần sửa trước khi nhân rộng và kiểm lại runtime sau các sửa cuối. Đây không phải chứng nhận rollout hoặc hoàn tất toàn bộ ma trận route/state.

## Phạm vi thực sự đã kiểm

Reviewer không viết các prototype hoặc production foundation đang được duyệt. Đã đọc `Agent.md`, plan giao diện, Hallmark app-screen/finish-review và đặc tả prototype. Đã dùng `view_image` xem **đủ 5 họ màn** tổng quan, tồn kho, duyệt kiểm kê, phiếu thu, kế hoạch nhập ở desktop sáng và mobile sáng; xem thêm duyệt kiểm kê desktop tối, pending và stale. Sau vòng sửa, đã xem lại ba capture mobile tồn kho/duyệt/kế hoạch nhập có gợi ý cuộn ngang và input khối lượng đầy đủ.

Đã đọc source production: `office.css`, token/base/shell/component/page CSS; các component `office/`, shell navigation/account, layout office; `Presentation`, `OfficeNavigation`, `presentation-boundary.js`; template stock pilot và các primitive input/select/textarea vừa bổ sung. Có đối chiếu source ACL `SiteAccess`, source loading/error/empty trong prototype và file `captures/validation.json`.

Reviewer **không boot Laravel, không chạy server, không gọi HTTP, không đọc/ghi database và không chạy browser test**. Metadata prototype hiện ghi 96 kiểm tra với 0 failure; đây là kết quả từ producer được đọc lại, không phải lần chạy của reviewer. Các state loading/empty/error được đọc ở source và metadata; không có ảnh riêng của chúng trong bộ capture đã xem. Root báo 36 ca browser production thành công trước các sửa cuối và sẽ chạy lại; kết quả đó không được nâng thành xác nhận runtime cho source sửa sau đó.

## Kết luận về bố cục

Ý tưởng “dải số tổng → bảng đối chiếu → vùng quyết định có căn cứ” hiện diện xuyên suốt, phù hợp ứng dụng văn phòng. Đây là thay đổi thành phần và bố cục có thể triển khai, không chỉ đổi màu CSS: tổng quan dùng chart/queue/table; tồn kho dùng filter và bảng tổng theo sản phẩm/sạp; phiếu thu đưa số tiền và căn cứ lên trước; duyệt kiểm kê tách căn cứ khỏi quyết định; kế hoạch nhập có line editor dự kiến và summary riêng.

Desktop có mật độ đọc đều, hierarchy dựa trên cỡ chữ/weight/rule và khoảng cách. Không có hero hay dãy card thống kê lặp lại. Mobile giữ DOM theo hồ sơ → số liệu → bằng chứng/lịch sử → quyết định. Bảng cuộn ngang vẫn giữ được số nguyên vẹn; gợi ý cuộn mới đã giải quyết việc các cột quan trọng bị khuất mà không có dấu hiệu. Kế hoạch nhập mobile sau sửa hiển thị trọn input khối lượng. Thông tin nghiệp vụ “chưa có giá” không bị biến thành số 0. Tổng tồn 200 kg của hai lô nằm trên một dòng sản phẩm; lô ở chi tiết.

Ảnh màu xám không được sinh riêng. Đánh giá hierarchy xám ở đây là nhận xét từ bố cục, weight, label và đường phân cách, không phải phép thử grayscale runtime. Status có chữ, chênh lệch có dấu âm, số có đơn vị nên ý nghĩa chính không phụ thuộc màu.

## Findings theo ưu tiên

1. **P2 — tương phản chữ phụ của dòng stock được chọn.** Token sáng `--office-muted: #627168` trên nền selected `--office-accent-soft: #e7efe8` chỉ đạt **4,388:1**. Stock row có mã sản phẩm/tên sạp/date dùng màu muted trên nền này. Đổi chữ phụ trong selected row sang ink-secondary hoặc chỉnh token, rồi kiểm lại cặp thực tế sáng/tối. Tham chiếu: `backend/resources/css/office/tokens.css`, `pages.css` (`tr[data-selected=true]`) và `livewire/office/inventory/stock/index.blade.php`.
2. **P2 — primitive field có thể xuất trùng ARIA.** `input.blade.php`, `select.blade.php`, `textarea.blade.php` xuất `$attributes` trước, sau đó xuất `aria-describedby`/`aria-invalid` từ error/hint. Nếu caller đã truyền các attribute đó, HTML có tên attribute trùng và browser có thể giữ giá trị caller, làm mất liên kết lỗi. Hợp nhất danh sách ID describedby, bỏ trùng và ép invalid đúng khi có error; kiểm một field có mô tả ngoài + hint/error. Wrapper `form-field` có thể giữ trách nhiệm layout; canonical control phải giữ binding/name/type.
3. **P3 — tên action lặp trong workbench.** Chỉ nút Chi tiết của Bắp cải có accessible name chứa sản phẩm/sạp; ba nút còn lại chỉ đọc “Chi tiết”. Các nút “Xem” của hai bằng chứng cũng trùng tên. Thêm accessible name theo row/file trước khi dùng workbench như mẫu component. Stock production hiện đã dùng nhãn mô tả theo sản phẩm/sạp, nên finding này không phải lỗi tương đương của pilot.

## Các sửa đã đối chiếu lại ở source

| Finding ban đầu | Source hiện tại | Giới hạn xác nhận |
| --- | --- | --- |
| Detail inline focus nhưng không cuộn vào viewport | `stock-detail` gọi focus và `scrollIntoView` tức thời | Cần browser với bảng đủ 20 dòng; đóng detail trả focus đúng trigger |
| Bảng production thiếu tên cho table | `office/table` đã có caption `sr-only` | Cần kiểm cây accessibility/render thực |
| Progress Livewire có thể rơi về màu xanh mặc định vendor | Token office đã khai báo `--livewire-progress-bar-color: var(--office-accent)` | Cần kiểm navigation sáng/tối, không chỉ computed token trên trang đứng yên |
| Bảng mobile thiếu dấu hiệu cuộn | Production có hint theo ResizeObserver và sticky identity ở stock; prototype đã có hint, site không tách dòng và layout input mới | Prototype đã xem lại ảnh; production cần cuộn ngang bằng bàn phím/touch và đổi viewport/Livewire update |
| Field error/hint chưa có canonical primitive | Có input/select/textarea forwarding và error/hint IDs | Còn ca ARIA trùng ở finding P2 trên; chưa chứng nhận validation runtime |

## Quyền, state và asset boundary

`OfficeNavigation` lọc item trước rồi loại group rỗng. Điều kiện quyền giữ theo mã permission, không suy từ tên role. `SiteAccess` hiện quy định scoped grant giống nhau ở mọi sạp được giao; vì vậy không đưa ra finding giả rằng hai permission conjunction có thể đến từ hai sạp có grant khác nhau trong mô hình hiện tại. Cần kiểm lại native cho tài khoản chỉ có một nhóm quyền và restricted; menu không thay cho server ACL.

Prototype có full/loading/empty/read-error/restricted và pending/stale riêng cho command. Ảnh pending/stale đã xem thể hiện khóa nội dung/hành động và lối tra lại/tải lại căn cứ. Các nút workbench chỉ mô phỏng; không có bằng chứng request key, idempotency, private asset hay stale review thật từ chúng. Loading/error của stock production vẫn cần kiểm đúng vùng dữ liệu, không đọc số cũ thành kết quả mới, không tự retry giao dịch.

Theo source, boundary handler xử lý cùng origin, so presentation hiện tại với route pattern và buộc full visit khi đổi bundle. Handler feedback cũ kiểm `defaultPrevented` trong microtask nên không có xung đột trực tiếp nhìn thấy ở source. Chưa chứng nhận back/forward, bfcache hoặc bundle execution qua browser. Cần kiểm legacy → stock office → legacy → back/forward ở cờ tắt/bật, không trộn asset, không nhân đôi listener và focus/skip link vẫn đúng.

Trước khi nhân rộng sang class dùng chung nhiều route/variant, giữ route và lựa chọn view/layout đồng nhất: `Presentation::view()` hiện xét cờ module, còn `officePaths()` xét thêm route pattern. Cấu hình pilot chỉ có `crm.stock.index` nên chưa có mismatch cụ thể được xác nhận; đây là gate thiết kế adapter cho wave sau, không phải kết luận pilot đã hỏng.

## Đo token nguồn và gate còn lại

Tính từ các cặp token production được đọc trong review: chữ chính/surface sáng **14,99:1**, muted/surface **5,15:1**, muted/surface-subtle **4,60:1**, control-rule/surface **3,60:1**; tối tương ứng **13,86:1**, **7,32:1**, **6,48:1**, **4,92:1**. Những cặp này không thay cho kiểm tương phản trên mọi state; selected row là ngoại lệ cần sửa ở trên.

Có thể khóa nguyên tắc thị giác sau khi xử lý hai P2. Chỉ bật/nhân rộng production sau vòng browser cuối bao gồm sửa mới, keyboard table/detail/drawer/account, hai appearance, error field và boundary. Không đóng RW00.04/05 hoặc gọi toàn CRM hoàn tất bằng 5 prototype/stock pilot; source baseline và runtime inventory còn các gap đã ghi riêng.

**Không được pha loãng khi sửa:** mặt phẳng dữ liệu, số/đơn vị/scope rõ, thứ tự căn cứ trước quyết định, một dòng tồn theo sản phẩm tại sạp, và ranh giới CRM văn phòng với Flutter tại sạp.

## Phản hồi tích hợp sau review

Root đã xử lý hai P2 trong source: secondary text của selected stock row dùng `--office-ink-secondary`; Input/Select/Textarea loại ARIA khỏi attribute bag gốc rồi merge describedby và đặt invalid khi có lỗi. Table đã có caption và hint cuộn điều kiện; thanh Livewire dùng accent sáng/tối. Detail focus/cuộn không animation; đóng trả trigger. Root khóa `DESIGN.md` làm chuẩn triển khai; kiểm browser sau các sửa này được ghi tại evidence foundation, không suy ra từ review tĩnh.
