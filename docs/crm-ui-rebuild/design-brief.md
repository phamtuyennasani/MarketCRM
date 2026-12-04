# Đặc tả thiết kế đề xuất cho CRM văn phòng

Ngày 04/12/2026. Đi cùng [kế hoạch viết lại UI](../../PLAN_VIET_LAI_GIAO_DIEN_CRM.md). Người dùng đã chọn hướng sáng, tinh gọn, xanh trầm. Brief này được lập trước khi code; checkpoint RW **13/46** là baseline lịch sử gồm foundation và pilot tồn gộp, không phải mức hoàn tất được tính lại cho phạm vi mới. Ưu tiên hiện tại là rà soát phạm vi CRM quản lý; phần UI đang dở chưa được tính nghiệm thu và không tự tiếp tục từ brief này.

Đã bổ sung [3 ảnh demo desktop](concepts/20261204/README.md), sau đó phát triển [5 prototype](prototypes/README.md) và khóa [DESIGN.md](../../DESIGN.md) ở mốc foundation. Các ảnh và mẫu dùng dữ liệu minh họa, không chứng minh nghiệp vụ runtime đã đạt. Mọi màn/hành động áp dụng [sạp độc lập](../crm-independent-sites.md) trước [ma trận CRM văn phòng/Flutter](../crm-office-workflow.md), ưu tiên quyết định mới hơn mô tả/ảnh tác nghiệp cũ. Không đổi token hình ảnh trong lượt đồng bộ phạm vi này.

## 1. Ý tưởng thiết kế

Phạm vi mới theo [nghiệp vụ Admin](../crm-admin-scope.md): thêm form nhập kho trực tiếp và điều chỉnh tồn có lịch sử/ghi chú; nhân viên thuộc một sạp. Các mẫu foundation trước đây chưa chứng minh các luồng mới đã triển khai; cần cập nhật inventory/contract trước khi viết tiếp UI.

Theo [trả hàng tại quầy](../crm-counter-returns.md), nhân viên có quyền tại sạp bán gốc nhận sản phẩm/kg, xác nhận F/C có căn cứ và giảm nợ/hoàn tiền ngay trên Flutter, không chờ Admin duyệt thông thường. CRM có danh sách/chi tiết, nguồn, giá trị, số giảm nợ/phải hoàn/đã chi/còn lại và audit; không có nút/hàng chờ duyệt trả, nhận hàng hoặc chi tiền. Giữ sửa sai quản lý riêng theo quyền, nợ cộng dồn và kiểm tra proof/giới hạn/version/quỹ/idempotency; không tự cấn nợ trước, chia tỷ lệ hoặc phân bổ lần thu theo đơn. Đây là yêu cầu chờ triển khai/kiểm, không chứng nhận luồng mới từ prototype cũ.

Mỗi sạp nhập/tồn/bán riêng. Catalogue sản phẩm/NCC dùng chung nhưng phiếu nhập/lô/tồn và FIFO thuộc sạp sở hữu; thống kê tổng của Admin không cấp quyền dùng tồn sạp khác. Bỏ điều chuyển hàng, trả nguồn, bù và TRANSIT trên CRM/Admin, API, Flutter và tác vụ nền, kể cả Admin CLOSE phần trả dư và APPLY bù. Không còn đích menu, form, KPI/cột chờ chuyển hoặc thông báo tác nghiệp cho các luồng này; không hướng dẫn chuyển sang Flutter. Đây là phạm vi chờ triển khai/kiểm, chưa phải xác nhận đã chặn runtime.

**MarketCRM là bàn làm việc để đọc số liệu, kiểm tra căn cứ và quyết định quản lý còn áp dụng.** Đặc trưng cần nhận ra là bảng chứng từ dễ quét và vùng quyết định rõ: người xử lý biết hồ sơ nào, ai làm, số nào thay đổi, căn cứ ở đâu và quyết định dẫn tới kết quả gì. Trả hàng thông thường chỉ tra cứu/đối soát/audit kết quả tại sạp, không đưa vào mẫu duyệt quản lý.

Định hướng: nền sáng trung tính hơi ấm; chữ graphite; xanh trầm dùng cho lựa chọn hiện tại, liên kết và hành động chính. Bề mặt phẳng, đường phân cách mảnh, ít khung bo; số liệu có phân cấp và căn cột; không để toàn bộ sidebar, bảng và card cùng một màu sage. Giữ tên MarketCRM và anchor xanh hiện có, xây lại cách bố trí thông tin.

Hallmark được dùng ở **scope app**: typography cố định, density văn phòng, table trước card, state đầy đủ, motion ngắn. Hướng Coral được chọn làm tham chiếu cho sự sáng và tiết chế sau khi xem Dusk/Coral/Sport; phần mô phỏng giấy, texture, hero, font/theme coral và hoạt cảnh marketing không phải yêu cầu của CRM. Đề xuất là hệ riêng MarketCRM, giữ brand xanh và tài sản tự host đã có.

### Các quyết định hình ảnh cần thể hiện trên mẫu

| Quyết định | Đề xuất ban đầu | Kiểm chứng ở RW01 |
|---|---|---|
| Canvas | Trung tính sáng, ví dụ `#f5f6f4`; workspace gần trắng, ví dụ `#fcfdfb` | Phân lớp nhìn rõ mà không cần card bọc card |
| Chữ | Graphite, ví dụ `#1f2924`; chữ phụ đủ tương phản | Tiếng Việt có dấu, dấu âm, chuỗi dài và chữ nhỏ |
| Nhấn | Xanh trầm hiện có `#286047`; màu hover/focus qua token | Tương phản trên mọi nền, link và trạng thái selected |
| Trạng thái | Semantic success/warning/danger/info, luôn kèm chữ | Không dùng một màu xanh để diễn đạt cả active, thành công và số tăng |
| Font | Ưu tiên Instrument Sans tự host đang có, 400/500/600 | Kiểm glyph tiếng Việt, tabular figures, font loading; chỉ đổi nếu mẫu chứng minh cần |
| Chữ ứng dụng | Body 16px; dữ liệu compact 14px desktop có kiểm chứng; meta 12–13px chỉ cho nội dung phụ | Mobile input/body 16px; zoom 200%; không nén label hoặc số quan trọng |
| Tiêu đề | Page 24–28px, section 18–20px, line-height phù hợp | Không có headline marketing lớn chiếm màn hình làm việc |
| Khoảng cách | 4/8/12/16/24/32/48px | Nhịp đều giữa các họ màn, không tăng padding để tạo cảm giác đẹp giả |
| Bo góc | Control 6px, vùng nội dung độc lập 8–10px, popover/dialog 12px | Không biến mọi thứ thành pill/card |
| Elevation | Chủ yếu whitespace/hairline; shadow dành cho lớp nổi | Bảng không đặt trong nhiều lớp viền/shadow |
| Motion | Micro 120ms, short khoảng 180–220ms; focus tức thời | Reduced motion, menu/drawer không gây trễ thao tác |

Các mã màu trên là **ứng viên thiết kế**, không phải bảng đã đạt tương phản. RW01/RW02 phải đo và chốt token. Màu và font chỉ khai báo trong token/theme block, component dùng semantic token; không rải hex/font-family hoặc ghi đè toàn bộ bảng zinc để đổi ứng dụng.

Chế độ tối và theo hệ thống đang có phải tiếp tục dùng được; thiết kế sáng là ưu tiên. Dark dùng bảng token riêng có đo tương phản, không đảo màu và không dùng glow. Ghi ngoại lệ nếu một quy tắc Hallmark không phù hợp với dữ liệu/primitive thực tế; không tự coi cả bộ quy tắc đã PASS.

## 2. Shell và workspace

### Desktop

Sidebar khoảng 240–256px, chia nhóm nhiệm vụ theo plan; cho thu gọn khi vẫn tìm đúng đích. Brand ở đầu, menu cuộn độc lập, hộp thư/tài khoản ở vị trí ổn định. Có active state nhẹ và tên trang con rõ. Trạng thái menu có thể nhớ ở client nhưng không làm thay đổi quyền hoặc scope dữ liệu.

Nhóm kho mang tên **Kho**, tập trung tồn/lô, nhập, điều chỉnh, kiểm kê và lịch sử từng sạp; không giữ nhóm điều chuyển/trả nguồn/bù. Màn lịch sử điều chuyển nếu cần chỉ đọc trong quyền theo kế hoạch dữ liệu riêng, không làm sống lại workflow.

Phần đầu nội dung là một **page heading** gồm breadcrumb khi cần, tiêu đề, mô tả ngắn/mốc dữ liệu và hành động chính hợp lệ. Utility gọn cùng vùng này; không đưa cụm sạp/kỳ/ca/chế độ trở lại header. Sạp và thời gian chỉ xuất hiện trong filter hoặc thông tin chứng từ. Không thêm một topbar trống chỉ để giao diện trông giống mẫu SaaS.

Workspace có một công thức gutter; overview/form có measure phù hợp, bảng và chứng từ nhiều cột dùng hết vùng được cấp. Ở 2560px không phóng to chữ/control hay kéo paragraph quá dài; có thể tăng vùng bảng. Nếu cap canvas ở RW01, phải kiểm bảng nhiều cột và ngoại lệ có lý do, không áp giới hạn hẹp của auth cho toàn CRM.

### Tablet và điện thoại

Dưới khoảng 960px sidebar chuyển thành drawer. Nút menu/hộp thư luôn có nhãn và vùng bấm đủ lớn; Escape đóng và trả focus. Toolbar xuống hàng theo thứ tự ý nghĩa; filter nâng cao mở disclosure, trạng thái filter đang áp dụng vẫn nhìn được.

Bảng nhiều cột cuộn trong vùng riêng, giữ cột nhận dạng và khả năng mở hồ sơ; nội dung số liệu không bị cắt mất nghĩa. Chỉ dùng row summary thay bảng khi vẫn đối chiếu được; không nhân đôi form/binding cho hai breakpoint. Action sticky cần chừa chỗ cho content, keyboard và safe area.

## 3. Năm màn mẫu bắt buộc

### Mẫu A: Tổng quan quản lý

Thứ tự vùng: tiêu đề và mốc dữ liệu → toolbar lọc theo sạp/thời gian → một dải số tổng có đường phân cách → nội dung chính: diễn biến kinh doanh và những hàng chờ cần xem → bảng tổng theo sạp hoặc liên kết báo cáo nếu đã có dữ liệu tương ứng.

Số liệu theo quyền và filter thực. Bảng/queue còn áp dụng phải có read model được kiểm chứng; trước đó chỉ dùng liên kết hợp lệ theo phạm vi hiện hành, không tạo count/trend giả hoặc khôi phục hàng chờ Admin duyệt trả thông thường. Cần phân biệt 0 với thiếu dữ liệu/quyền giá vốn. Chart có nhãn, đơn vị, dữ liệu tương đương để đọc và drill-down đúng mốc.

Không có KPI/queue TRANSIT, chờ nhận chuyển, trả nguồn hoặc bù trong tổng quan hiện hành. Tổng nhiều sạp là số thống kê tại cùng mốc/quyền; nếu có số điều chuyển lịch sử chưa xử lý thì phải giải thích/đối chiếu theo kế hoạch riêng, không giả định bằng 0 hoặc bỏ khỏi sổ để mẫu mới khớp.

Thay đổi về cấu trúc cần thấy rõ so với cũ: filter không chiếm một đoạn màn hình lớn; các liên kết tài chính không nằm trong một panel cao trước dữ liệu; không mở đầu bằng nhiều card giống nhau. Ở 1280×800 thấy được phần đầu dữ liệu chính.

### Mẫu B: Tồn kho và lịch sử

Page heading → toolbar tìm/lọc → filter chip và tổng theo filter → bảng → phân trang. **Quyết định người dùng 04/12/2026: một dòng tồn = một sản phẩm tại một sạp**, khóa nhóm `(site_id, product_id)`. Cùng sản phẩm ở Sạp A có lô A 100 kg và lô B 100 kg thì danh sách chỉ hiện **Tồn 200 kg**. Không hiện mã lô hoặc tách thành hai dòng tại danh sách chính. Khi xem nhiều sạp, cùng sản phẩm tại hai sạp vẫn là hai dòng riêng, không gộp theo tên.

Cột chính là sản phẩm, sạp và **Tồn (kg)**. Có thể giữ cột bán được/tạm giữ để đối chiếu nhưng chúng không làm tách dòng sản phẩm. Tồn tại sạp khi chưa lọc tình trạng là tổng `SELLABLE + HOLD` ở location `SITE` của chính sạp; không có cột/KPI TRANSIT hiện hành. Dữ liệu TRANSIT cũ nếu có thuộc phạm vi lịch sử cần đối chiếu, không cộng thành tồn bán được hoặc tự zero. Nếu lọc tình trạng, nhãn/tổng phải nói rõ phạm vi đã lọc, không làm người đọc tưởng đây là toàn bộ tồn. Giữ nghĩa của từng lượng, không gọi tổng là bán được.

Tên hàng hoặc “Chi tiết” mở phần tồn của sản phẩm tại sạp; tại đó mới xem phân bổ các lô, FIFO, chứng từ và lịch sử. Chưa chốt drawer hay route mới; chọn ở RW01 và ghi rõ contract đọc, quyền/sạp. **Phải cộng đủ các lô trước khi phân trang**, không gộp mảng lô đã phân trang rồi suy ra tồn tổng; áp quyền trước khi cộng, giữ decimal 3 chữ số, cùng snapshot/mốc `as_of`.

Cột kg căn phải, tabular figures, precision hiện hành. Lọc giữ đúng scope; đổi filter reset page hợp lý. Trở về danh sách giữ state phù hợp. Empty do filter có hành động bỏ filter; chưa có dữ liệu có hướng dẫn quản lý đúng quyền. **Admin được có nút “Nhập kho”** tới form quản lý khi form/quyền/wiring đã triển khai và kiểm chứng; nhân viên không dùng form Admin. Khi form còn chờ, không tạo nút chết hoặc khẳng định đã hoạt động. [Ảnh tồn kho v2](concepts/20261204/02-ton-kho-v2.png) minh họa quy tắc tồn gộp; ảnh cũ giữ làm lịch sử, không chứng minh form mới đã có.

### Mẫu C: Chi tiết phiếu thu

Record header gồm loại/mã/trạng thái; ngay dưới là số tiền, khách hàng, sạp, người thực hiện và mốc. Phần chính trình bày căn cứ, phân bổ/liên kết chứng từ; phần phụ là lịch sử và bằng chứng. Trên màn hẹp, thứ tự DOM vẫn đọc được từ hồ sơ đến căn cứ, lịch sử.

Màn chỉ đọc, chỉ dẫn tới lệnh quản lý được phép như lập hồ sơ sửa thu. Trả hàng/hoàn tiền liên quan mở hồ sơ đọc kết quả nhân viên xác nhận tại sạp và các lần chi; không có quyết định Admin duyệt trả thông thường. Không có thu tiền, sửa trực tiếp ledger hoặc tạo chi hoàn. Tách trường không có dữ liệu với số 0. Có đường về danh sách giữ filter và liên kết chứng từ gốc đúng scope.

### Mẫu D: Form kế hoạch nhập

Header xác định tạo/sửa → thông tin kế hoạch/nhà cung cấp/sạp cục bộ → bảng dòng dự kiến → ghi chú/căn cứ → tổng hợp và hành động. Mỗi trường có label, helper/error và canonical binding. Form nhiều dòng dùng vùng làm việc rộng; summary gọn bên cạnh chỉ khi có tác dụng.

Thứ tự hành động theo trạng thái: lưu/gửi/hủy, sao chép kế hoạch và đóng thiếu đúng quyền. Theo yêu cầu mới, bổ sung form **Nhập kho Admin**: nhà cung cấp/một sạp, sản phẩm/kg, giá vốn và giá bán dự kiến từng dòng/lô; review rồi xác nhận ghi kho một lần. Nhà cung cấp giao nhiều sạp thì từng sạp có phiếu/lô/số lượng riêng; không chia sẻ tồn chỉ vì chung sản phẩm/NCC. Dirty state không mất khi đổi menu, validation focus đúng, pending giữ payload/key, stale bắt buộc xem lại. Phiếu đã ghi chỉ đọc và giữ sạp gốc; nhân viên không dùng form Admin, không xác nhận lại cùng lần nhập trên Flutter.

Form **Điều chỉnh tồn Admin** mở từ dòng tồn gộp của một sạp, hiển thị số trước/sau/chênh lệch và phân bổ theo lô/trạng thái khi cần. Lý do/ghi chú bắt buộc; preview nêu đúng lượng sẽ đổi, sau xác nhận mở phiếu và lịch sử. Không sửa inline số dư, tạo cặp tăng/giảm hai sạp, nhập giả hoặc đổi sạp lô/chứng từ để thay điều chuyển. Cần thêm mẫu và contract cho cả hai luồng, không coi năm prototype cũ là đã bao phủ.

### Mẫu E: Duyệt kiểm kê kho

Record header → trạng thái người gửi/kỳ/sạp/mốc → tóm tắt đối chiếu → bảng số đã lưu và chênh lệch → bằng chứng → vùng quyết định có căn cứ/lý do và hậu quả. Số đếm/bằng chứng chỉ đọc. Cho người duyệt theo dõi số nào lệch và lịch sử trước khi bấm duyệt/trả/hủy.

Thử cả không quyền, trạng thái vừa bị người khác quyết định, thiếu căn cứ, lỗi gửi và chưa rõ kết quả. Pending không bị thay bằng toast “thành công”. Không có upload ảnh kiểm đếm, nhập số cân, bắt đầu kiểm kê hoặc chốt ca trên web.

## 4. Họ màn hình dùng để nhân rộng

| Họ màn | Bố cục chuẩn | Biến thể phải có |
|---|---|---|
| Danh sách | Heading, toolbar, filters, tổng, table, pagination | Dense/comfortable, read-only/management, limited columns theo quyền |
| Hồ sơ/chứng từ | Record header, số tổng, sections, sources/evidence, timeline | Dòng hàng dài, nhiều chứng từ nguồn, lịch sử bất biến |
| Form quản lý | Field groups, line editor nếu có, summary, actions | Tạo/sửa, draft/locked, validation/dirty, pending/stale |
| Phê duyệt/đối soát | Căn cứ, đối chiếu, bằng chứng, decision panel cho quyết định quản lý được phép | Approve/return/reject/resolve còn áp dụng theo ma trận/overlay, concurrent update; không duyệt trả hàng thông thường hoặc duyệt/CLOSE/APPLY điều chuyển. Trả hàng dùng hồ sơ đọc/audit, tách sửa sai quản lý |
| Báo cáo | Filter, mốc dữ liệu, summary, chart/table, export | Null/âm/thiếu giá, aggregate/site; 12 kind là phân loại baseline lịch sử, RW09 chỉ triển khai kind còn áp dụng theo overlay; lịch sử điều chuyển nếu cần tách riêng, chỉ đọc |
| Danh mục/quyền | Table → record/form, quyền và trạng thái rõ | Duplicate, inactive, global/site grants, revoke |
| Tài khoản/xác thực | Layout tập trung, form gọn, helper/error | Flow đang bật, confirm/reset, session-expired |
| Lỗi hệ thống | Thông báo và hướng xử lý, lối về hợp lệ | 403 ngoài kênh, 404, 500, 503 tự chứa và JSON/API |

## 5. Component contract

Mỗi component có props/slots, danh sách attribute chuyển tiếp, event và trách nhiệm state rõ ràng. Đặt ở `components/office/`; ví dụ bên dưới là tên dự kiến, chỉ tạo khi dùng thật. Gallery chỉ ở local/test, được bảo vệ, không mở trang debug/fixture ra production.

| Component | Contract chính | Kiểm chứng |
|---|---|---|
| Shell/navigation | Menu đã lọc quyền; active route; mobile open/close | Focus trap/return, pending, không lộ mục không quyền |
| Page heading | Title, description, breadcrumbs, meta, actions | Một H1, thứ tự DOM, action không đẩy title mất khỏi mobile |
| Filter toolbar/chip | Field/slot, active filters, apply/reset, loading | Keyboard, URL state có validation; không tự đổi global site |
| Table/cell/pagination | Caption, columns, rows, empty/loading; số/đơn vị; server pager | Semantic table, header association, sort aria, overflow, page không nhảy sai |
| Row action | Đích/lệnh đã có quyền; label rõ; trigger accessible | Không cả dòng click chặn text selection hoặc nested control |
| Status/notice | Semantic tone + text; icon khi cần | Không chỉ màu, aria hợp lý; không spam live-region |
| Record header/section | Mã/trạng thái/meta, căn cứ, slot nội dung | Read-only field, label/value, dữ liệu private theo quyền |
| Timeline/evidence | Sự kiện/nguồn đã có, ảnh private và link | Thời gian đúng nghĩa, không dựng audit event giả |
| Form field/error summary | Label/name/id, helper/error, control slot | Chuyển tiếp binding/validation, focus lỗi đầu, IME/paste |
| Form actions/approval panel | Actions được phép, rationale, disabled/loading | Điều kiện server, confirm hậu quả, không bulk approve mới |
| Command state | Adapter của pending/stale/result hiện có | Payload/request key nguyên vẹn, tra kết quả cùng lệnh |
| Empty/skeleton/error | Phân biệt chưa có dữ liệu/lọc rỗng/không quyền/lỗi | Một hành động hợp lệ; skeleton đúng hình, content không biến mất giả |

Không hardcode sort, batch edit, drag columns, export mới hoặc bulk action trong table vì muốn trông hiện đại. Chỉ hiển thị control có wiring/domain hỗ trợ; enhancement mới tách task và kiểm quyền/scope.

## 6. Mật độ và tương tác

Desktop mặc định row khoảng 44px, dòng hai hàng khoảng 56px; compact khoảng 36px chỉ cho pointer chính xác và dữ liệu phù hợp. Control nhìn khoảng 36–40px nhưng vùng bấm thiết yếu đạt 44px; coarse pointer ưu tiên 48px. Đây là mục tiêu sản phẩm, không suy rằng mọi hàng cần cao 48px hoặc AA bắt buộc 44px.

Một primary action cho một vùng công việc; điều khiển phụ ít nhấn mạnh. Lệnh nguy hiểm có xác nhận hoặc cơ chế undo thật nếu domain đã hỗ trợ. Kết quả chứa mã/link hồ sơ. Dialog chỉ dùng khi thật sự cần tách ngữ cảnh; không nhét toàn bộ form tài chính phức tạp vào một modal nhỏ.

Hover làm rõ lựa chọn; focus xuất hiện ngay; disabled có native semantics và lý do khi cần. Dữ liệu load có skeleton theo hình, empty rõ nguyên nhân, error có cách thử lại an toàn; không áp retry tự động cho lệnh tài chính. Không animate số tiền/biểu đồ vì trang trí, không entrance stagger cho hàng dữ liệu, không scroll hijack.

## 7. Nội dung và dữ liệu thiết kế

Dùng thuật ngữ nghiệp vụ tiếng Việt nhất quán, tên sạp/chứng từ/mốc dễ đọc. Hướng dẫn lỗi nói trường nào cần sửa và bước tiếp theo; không đưa tên class, request internals hoặc công nghệ vào luồng người dùng. Khi cần hỗ trợ, request/reference id nằm trong khu vực có mục đích cụ thể.

Prototype dùng fixture sandbox có nhãn dữ liệu thử, không lấy PII/ảnh chứng từ thật vào asset public. Không tự bịa doanh thu, tỷ lệ tăng, số hồ sơ chờ hay số liệu quảng bá. Các số trong ảnh cũ chỉ là trạng thái của fixture/mốc chụp, không là requirement hoặc mục tiêu kinh doanh.

Không xóa hoặc làm sạch dữ liệu để bỏ tính năng điều chuyển. Nếu tồn tại chứng từ/TRANSIT/reservation/lô/giá/snapshot cũ thì giữ lịch sử và liên kết, khảo sát/phương án chuyển tiếp riêng trước rollout; không tự zero, close/cancel, nhận hoặc áp bù. Brief này chưa xác nhận database có dữ liệu đó, cũng chưa nghiệm thu retirement. Giữ ID/status/evidence và số checkbox lịch sử; áp dụng [overlay nghiệm thu](../acceptance.md#overlay-phạm-vi-ngừng-điều-chuyển-hàng-giữa-sạp), không khôi phục luồng/test điều chuyển để làm đủ bộ mẫu.

Hồ sơ trả/hoàn chờ duyệt hoặc chờ chi từ luồng cũ giữ nguồn/phiên bản/lần chi và audit theo quyền; không tự approve/post/chi hay nhận kho lại. Cần mapping/kiểm thử mới cho xác nhận tại quầy và phương án chuyển tiếp, không dùng lịch sử Admin duyệt để phục hồi gate đã bỏ hoặc tăng tick tiến độ.

## 8. Gói thiết kế cần bàn giao ở RW01

Năm màn mẫu có annotation về cấu trúc và tương tác; state grid; bản desktop/tablet/mobile; theme tokens; typography/spacing/density; navigation tree theo quyền; component contracts; file manifest có create/edit/retire; so sánh baseline văn phòng; checklist nhận xét và xử lý.

Khi bộ mẫu đã được review và kiểm chứng, tạo `DESIGN.md` chính thức tại root để mọi agent/module tuân theo. Brief này là đầu vào của bước đó; không dùng nó để đánh dấu đã code hay đã hoàn thành cả giao diện.
