# ST-010 Sáng — Chi tiết phiếu nhập & Đóng thiếu

Nguồn KH duyệt: [Stitch](https://stitch.google.com/projects/12100456644064816762), frame **CRM Admin · Chi tiết phiếu nhập & Đóng thiếu**, bản Sáng `node_2878547557985552307`, bản Tối `node_17200508849238703683`. [Bằng chứng nguồn ngày 07/12/2026](../evidence/ST-010-source-20261207.json) ghi DOM render, computed style và ảnh của 58 vùng tại viewport 1280×1024, DPR1,5; thiết kế nguồn không bị chỉnh sửa. Phạm vi tài liệu này là bản Sáng; bản Tối chưa được triển khai hoặc chứng nhận cùng bản Sáng.

## Bố cục và token nguồn

Shell sidebar256/header64; main bắt đầu tại x256/y64, rộng1024, padding24/gap16. Header có lệnh **Danh sách phiếu nhập** với `arrow_back` thay vị trí xuất CSV. H1 **Phiếu nhập {mã thật}**, badge phần thiếu, mô tả nhà cung cấp/sạp/lần giao; hai CTA bên phải cao44: **Nhận hàng theo kế hoạch** (`inventory`) và **Nhập giá vốn lô …** (`price_change`). Mã kế hoạch, mã phiếu thực nhận, mã lần giao của phiếu nhận và mã lô là các giá trị khác nhau, không dùng thay thế nhau.

Bốn KPI bằng nhau, rộng232/gap16/cao nguồn107,333: **Kg dự kiến**, **Thực nhận lũy kế**, **Còn thiếu đối soát**, **Lô FIFO đã tạo**. Card trắng, border1/radius16/padding16, nội dung gap8; số thực nhận xanh primary, số thiếu đỏ error. Mẫu nguồn 100,000/96,000/4,000 kg và lô `SS-031226-001` chỉ dùng mô tả thiết kế, không phải số mặc định hay dữ liệu để ghi.

Phần dưới dùng grid12/gap16: trái7 cột, rộng nguồn562,667; phải5 cột, rộng397,333. Trái có card **Chi tiết mặt hàng trên phiếu**, bảng bốn cột **Sản phẩm / Dự kiến / Đã nhận / Còn thiếu**, và card **Lịch sử phiếu thực nhận** cách16. Table wrapper border/radius12, thead nền low, th padding8×12, td padding12. Tên sản phẩm15/20 semibold, code mono12/16; ba cột kg mono14/20 căn phải. Mỗi lần nhận có mã phiếu và mã lô, thời điểm nguồn, người xác nhận/lượng thực nhận/sạp, ghi chú thực nhận riêng. Không gộp ghi chú kế hoạch thành ghi chú phiếu nhận.

Card phải có tiêu đề **Xử lý phần thiếu ({kg thật})**, chú thích không trừ hao hụt và badge **Chờ duyệt**. Form gồm native select lý do cao44, textarea căn cứ bắt buộc cao nguồn79,333, footer border-top/padding-top12. Nút xanh **Xác nhận đóng thiếu phiếu** (`task_alt`) cao48, nút trắng **Giữ trạng thái chờ giao bù đợt …** cao44, đều rộng toàn card. Số đợt chỉ trình bày từ lịch sử được phép xem; khi không có quyền lịch sử dùng nhãn chờ giao bù chung.

Màu nguồn: surface `#f9faf6`, card `#ffffff`, low `#f3f4f0`, text `#1a1c1a`, muted `#414843`, border `#c1c8c1`, primary `#254b36`, error `#ba1a1a`; badge thiếu nền `#ffdad6`/chữ `#93000a`, badge chờ nền `#fef3c7`/chữ `#78350f`. Navigation active nền trong suốt theo frame này. H1 Plus Jakarta Sans70024/30 tracking−0,2, chữ số tabular-nums; H2 70020/26 tracking−0,1; body Be Vietnam Pro40013/18; label60012/16 và badge60011/14 tracking0,2; KPI Source Code Pro70018/24 tracking−0,2; số bảng60014/20, mono nhỏ50012/16. Confirm label Be Vietnam Pro60014/18 tracking0,1. Table còn có strut kế thừa16/24; không giảm chiều cao hàng chỉ vì span số dùng14/20. Select appearance none, mũi tên `M6 8l4 4 4-4`, stroke `#6b7280`, vị trí `calc(100% - 8px) 50%`, kích thước1,5em. Border CSS1px được nguồn render0,666667 tại DPR1,5.

CSS giới hạn trong `.st-plan-detail`; khi hẹp, heading được wrap, hai panel xếp dọc, KPI chuyển hai cột, bảng cuộn ngang riêng. Trạng thái loading/lỗi/phạm vi chỉ đọc nằm trong cùng bố cục; focus và reduced-motion giữ khả năng sử dụng. Các số đo trên là quan sát nguồn, không phải chứng nhận khớp toàn frame100%.

## Route, dữ liệu và bằng chứng nguồn

| GET | Nội dung |
| --- | --- |
| `/crm/purchase-plans/{plan}` | Trang `Crm/PlanDetail`, kind `PLAN` |
| `/crm/purchase-plans/{plan}/stitch-data` | Chi tiết kế hoạch và lượng thực nhận đã đối chiếu |
| `/crm/goods-receipts/{receipt}` | Cùng component, kind `RECEIPT`, phiếu thực nhận chỉ đọc |
| `/crm/goods-receipts/{receipt}/stitch-data` | Lượng thực nhận của đúng phiếu, không giả dự kiến |

Các route chi tiết nhận UUID trên đường dẫn, không nhận filter tùy ý. Page props gồm `user{id,name,username}`, `navigationKeys`, `kind`, `documentId`, `dataUrl`, `listUrl`. `listUrl` chỉ là `/crm/purchase-plans` khi người dùng thực sự được vào danh sách ST-002; nếu không là null, nút quay lại disabled và shell dùng đường dẫn chứng từ hiện tại. Quyền đọc chứng từ theo ID không tự cấp quyền danh sách. ST-010 không có CSV.

DTO JSON có `as_of`, `basis: CURRENT_PLAN_AND_POSTED_RECEIPTS`, `kind`, `document`, `scope`, `supplier`, `progress`, `lines`, `receipts`, `permissions`, `cost_url`, `semantics`, `source_fingerprint`. `document` mang ID/code/status/version/site, ngày dự kiến, ghi chú kế hoạch hoặc phiếu nhận đúng loại, thời điểm gửi/đóng và lý do đã đóng. `scope` có cờ khả dụng độc lập cho nhà cung cấp/giá/lịch sử. `progress` có planned/received/remaining và các cờ khả dụng; SELLABLE/HOLD chỉ có số khi được xem lịch sử. Mỗi dòng có product, dự kiến/đã nhận/còn thiếu, ngày dự kiến thực và expected-cost có mask. Lịch sử giữ receipt code/channel/source-kind/delivery-ref/thời điểm/người nhận/ghi chú, các dòng thực nhận và đúng lô nguồn. Các giá trị decimal luôn là chuỗi; null khác0.

`PlanDetailSource` đọc có guard20.000 bản ghi cho từng tập nguồn trước materialize. Một `mysql_report` ReadSnapshot bao trùm kế hoạch/dòng, phiếu nhận/dòng, lô, stock event/movement và claim hoàn tất native. Bằng chứng nhận tái dùng `PurchasingReceiptProof`, bổ sung đối chiếu nguồn lô, product, nguyên lượng, origin/FIFO timestamp với phiếu, SITE location thật và chống trùng event/lot/condition. Với kế hoạch, tổng accepted theo từng dòng phải khớp `received_qty` đang lưu. Nguồn không khớp trả409 `PLAN_DETAIL_SOURCE_INCONSISTENT`; vượt guard trả422 `PLAN_DETAIL_SOURCE_LIMIT`, không âm thầm cắt lịch sử hoặc dựng số0.

`source_fingerprint` là HMAC gắn actor/phạm vi/tài liệu/metadata/bằng chứng nguồn, không trả private proof và không phụ thuộc chuỗi đồng hồ `as_of`. Đây là dấu vết lần đọc, không phải preview token hay điều kiện bổ sung cho native close. Sau snapshot, backend kiểm lại quyền và khả năng xử lý hiện tại trên primary trước khi trả dữ liệu.

## Số lượng, lô và quyền hiển thị

Phần thiếu tính **trên từng dòng**: `max(planned_qty − received_qty, 0)`, rồi mới cộng. Ví dụ hai dòng dự kiến10/10 và đã nhận12/4 cho planned20, received16, remaining6; nhận vượt mặt hàng đầu không bù thiếu mặt hàng sau. Khi `CLOSED_SHORT`, lượng thực nhận và remaining6 vẫn giữ nguyên. Không làm remaining thành0 để mô tả quyết định đóng, không tạo nhận hàng/hao hụt/điều chỉnh kho giả. Chứng từ SENT chưa nhận có received0 hợp lệ và vẫn có thể đóng phần chờ giao nếu native cho phép.

Đọc kế hoạch dùng một quyền native tại đúng sạp được phân công: `purchase-plans.view` hoặc `goods-receipts.view` hoặc `goods-receipts.create`; các quy tắc Identity/StaffSitePolicy vốn có vẫn áp dụng. Đọc phiếu thực nhận riêng cần `goods-receipts.view`. Không thêm gate Dashboard, `stock.view`, tài chính READY hay loại người dùng chung cho toàn bộ trang chi tiết. Đọc lịch sử sạp đã ngừng hoạt động vẫn có thể hợp lệ; xử lý ghi có điều kiện riêng.

Nhà cung cấp chỉ hiện với `suppliers.view`; expected-cost và trạng thái/giá/ngày hẹn giá của lô chỉ hiện với `costs.view`. Không có quyền thì trường/cờ thể hiện chưa khả dụng, không đổi thành giá0 hoặc suy giá từ kế hoạch. Có quyền vẫn giữ đúng giá vốn thực0 và ngày hẹn đã lưu, không tự cộng ngày hoặc suy hạn từ giá dự kiến. Giá trình bày của lô là metadata hiện tại của chính lô đó.

Không có `goods-receipts.view`, adapter vẫn đối chiếu nội bộ lượng nhận của kế hoạch nhưng không trả ID/mã phiếu, lô lịch sử, người nhận, ghi chú hay breakdown điều kiện; `receipts.available=false`, `total=null`, `rows=[]`. KPI thực nhận dùng lời xác nhận trung tính, không khẳng định toàn bộ SELLABLE khi điều kiện chưa được phép thấy. Không có quyền không được diễn giải là chưa nhận.

Phiếu thực nhận mở riêng, gồm Admin nhập trực tiếp có backing plan nội bộ và phiếu nhận liên kết kế hoạch, đều là `RECEIPT` chỉ đọc. Chỉ có lượng accepted thực, planned/remainder/ngày dự kiến/expected-cost không áp dụng và để null; không biến backing plan trực tiếp thành đơn dự kiến có thể đóng. `permissions.close_short` và `receive` luôn false ở loại này. Phiếu nhận và lô vẫn hiện theo quyền đọc phiếu, không đòi thêm quyền kho rộng hơn.

## Đóng thiếu và khôi phục kết quả

Frame này chỉ có một writer: `POST /api/office/v1/purchase-plans/{plan}/close-short`, operation `purchasing.purchase-plan.close-short`, body `{site_id,version,reason}` và `Idempotency-Key`. Native yêu cầu sạp active/được phân công, `purchase-plans.manage`, quyền đọc kết quả native, trạng thái SENT hoặc PARTIAL, đúng version và ít nhất một dòng thực sự còn thiếu. Không có bước preview, không thêm gate tài chính hoặc cấm staff chung ngoài native policy. Frontend chỉ hiện quyết định khi `permissions.close_short` từ server cho phép.

Ba lựa chọn UI là **Nhà cung cấp không giao bù {kg thiếu}**, **Hàng hư trên xe, sạp từ chối nhận phần thiếu**, **Chốt lại số lượng theo thực tế cân**; căn cứ đối soát bắt buộc. Native chỉ lưu **một** `reason` trim/nonblank/tối đa1.000 ký tự. Ánh xạ rõ ràng: `nhãn lý do + "\nCăn cứ: " + căn cứ trim`. Frontend kiểm Unicode hợp lệ và chiều dài toàn chuỗi kết hợp, không tuyên bố có hai trường lưu trữ riêng hay gửi `evidence` ngoài contract. Native chuyển `CLOSED_SHORT`, tăng version đúng một lần, lưu close reason/time/actor; các lượng nhận và ghi sổ kho giữ nguyên.

ACK phải khớp operation/request-key/site/document, status `CLOSED_SHORT` và version gửi+1. Sau ACK hợp lệ, trang đọc lại dữ liệu native để hiển thị trạng thái đóng cùng phần thiếu thực còn nguyên. Khi kết quả chưa rõ, journal lưu actor/document/site/key/body bất biến trước POST; reload khôi phục thành unknown, không tự gửi. Chỉ GET `/api/office/v1/request-results` trả404 đúng `REQUEST_RESULT_NOT_FOUND` mới cho gửi lại cùng key/body. Pending202, mất mạng,403/419 hay ACK sai không sinh key mới; storage hỏng khóa quyết định mới và giữ dữ liệu cũ. Khi actor hoặc chứng từ của component thay đổi, thao tác cũ bị khóa.

Tra cứu typed Office chỉ gồm save/send đã có từ ST-009 và close-short bổ sung tại đây; không mở rộng cancel/copy hay PAT. Close proof buộc original scalar result đúng schema/version/status, claim owned actor/site/key/reference, đúng business audit + `command.completed`, before SENT/PARTIAL phiên bản trước và after CLOSED_SHORT phiên bản gốc; kiểm lại quyền hiện tại sau snapshot cả nhánh pending. Có thể trả kết quả gốc dù tài liệu về sau thay đổi hợp lệ. Đây là chứng minh **kết quả gốc và audit native**, không tái dựng original canonical input hash; `payload_hash` chỉ được kiểm hình dạng. Không dùng fingerprint đọc để giả mức bảo đảm input này.

Nút **Giữ trạng thái chờ giao bù …** chỉ thông báo chưa gửi quyết định; không POST, không đổi trạng thái và không lưu căn cứ chưa gửi vào sổ. Không trình bày như một writer thành công.

## Liên kết ngoài phạm vi writer

**Nhận hàng theo kế hoạch** thuộc ST-049/ST-050, chưa có luồng nhận trong ST-010; nút chỉ thông báo màn đích đang hoàn thiện. Cờ `receive` phản ánh gate Office receive-plan thực: sạp active/READY, quyền manage/create/read-result, chính sách Office actor và không có ca COUNTING, cùng trạng thái SENT/PARTIAL. Không dùng permission FIELD lạc quan để hứa quyền Office hoặc thực thi ngầm writer nhận. Đính chính ngày 07/12/2026: nhãn ST-011 trong toast và biên bản ST-010 ban đầu là tham chiếu nhầm; ST-011 chính thức là **Nhập kho trực tiếp**. Việc đính chính tài liệu không thêm writer nhận kế hoạch hoặc thay đổi bằng chứng kiểm thử lịch sử.

**Nhập giá vốn lô** dùng cờ `enter_costs` riêng, cần `costs.view` + `costs.manage` và lô thực nhận PENDING đủ quan hệ native; quá ngày hẹn không tự làm mất khả năng nhập. `view_costs` chỉ là quyền đọc, không thay quyền ghi. Link chính xác `/crm/lot-costs/{lot}/focus?site_id={site}` do server cung cấp; frontend chấp nhận đúng route nội bộ/UUID/sạp, không tự suy từ tên sản phẩm hoặc tìm kiếm gần đúng. Nếu lịch sử bị mask nhưng quyền giá vẫn đủ, CTA dùng nhãn chung, không lộ mã lô lịch sử.

FocusController chỉ đọc ST-003 theo sạp, tìm đúng lô và trang hiện tại, kiểm quyền nhập giá/bằng chứng cùng kiểm quyền mới nhất, rồi chuyển đến input của lô sau khi dữ liệu load. Không ghi giá qua GET, không thêm filter lot/search chưa được ST-003 hỗ trợ. Cancel/copy/edit, nhận kế hoạch ST-049/ST-050, bản Tối và chứng nhận pixel toàn frame không nằm trong phạm vi tài liệu này. Tài liệu không ghi nhận thay cho kết quả kiểm thử hoặc QA trình duyệt; bằng chứng thực thi phải được lưu và đánh giá riêng.
