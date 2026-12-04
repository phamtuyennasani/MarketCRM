# Đặc tả review thiết kế CRM Vue.js

Cập nhật ngày 04/12/2026 theo kiến trúc **Laravel backend · Vue.js CRM · Flutter mobile**. [Kiến trúc hiện hành](../architecture-laravel-vue-flutter.md), [plan UI](../../PLAN_VIET_LAI_GIAO_DIEN_CRM.md) và [DESIGN.md](../../DESIGN.md) là nguồn làm việc. Chưa triển khai hoặc nghiệm thu Vue; không lựa chọn sẵn SPA/Inertia, phiên bản Vue, thư viện UI, cấu trúc repository hay deployment trong brief này.

**Các concept/prototype trước đây là tham khảo lịch sử.** [Ba concept](concepts/20261204/README.md), [năm prototype](prototypes/README.md), [DESIGN đề xuất cũ](prototypes/DESIGN.proposed.md) và [review cũ](../evidence/CRM-office-design-review-20261204.md) phục vụ đợt Livewire. Hướng sáng, tinh gọn, xanh trầm từng được chọn có thể mở đầu vòng thiết kế mới; chưa khóa hình ảnh/component Vue. RW 13/46 giữ làm baseline lịch sử, không chuyển thành công việc Vue đã hoàn thành.

## 1. Mục đích và phạm vi

Thiết kế một công cụ quản lý văn phòng có cấu trúc rõ, phù hợp việc đọc bảng, kiểm số, tìm hồ sơ và thực hiện lệnh quản lý đúng quyền. Viết lại màn hình/component/luồng dữ liệu với Laravel; không thay CSS của Blade/Livewire rồi xem là đã có CRM Vue.

Phạm vi quản lý gồm sạp, sản phẩm/NCC, nhân viên một sạp, khách sỉ, nhập kho Admin trực tiếp, giá vốn/giá bán dự kiến từng dòng/lô, tồn gộp và điều chỉnh có lịch sử/ghi chú, thống kê sản phẩm/đơn hàng/dòng tiền và công nợ. [Phạm vi Admin](../crm-admin-scope.md) và [ma trận kênh](../crm-office-workflow.md) quyết định actor/action được phép. Flutter là client tác nghiệp tại sạp riêng; quyền/domain/giao dịch do Laravel kiểm soát.

Không có POS, giỏ hàng, bán/thu tiền hoặc mở/chốt ca trên CRM. Không có sạp thao tác, kỳ/ca/chế độ trên header; mặc định xem tổng trong quyền, cần xem từng sạp thì lọc ở trang. Form quản lý có thể yêu cầu sạp cục bộ theo chứng từ.

[Sạp độc lập](../crm-independent-sites.md): danh mục chung, nhập/lô/tồn/FIFO riêng; không có điều chuyển, trả nguồn, bù hai đầu hoặc TRANSIT mới ở bất kỳ kênh nào. Không dùng form điều chỉnh để chuyển hàng. Dữ liệu cũ cần bảo toàn/audit/phương án chuyển tiếp, không tự xóa, đóng hoặc bỏ khỏi đối chiếu.

**Trả hàng/hoàn tiền đã chốt: ưu tiên cấn nợ, phần dư hoàn tiền mặt** theo [quy tắc hiện hành](../crm-counter-returns.md). Laravel tính giá trị thực trả R theo dòng/kg và giao dịch gốc; D là nợ hiện tại hợp lệ của đúng khách tại sạp bán gốc, kể cả nợ từ lần mua khác. Server tự tính **C = min(R, D), F = R − C, nợ sau = D − C**; không dùng nợ sạp khác/nợ riêng của đơn, chia tỷ lệ hoặc cho nhập tay C/F. D thiếu/chưa xác minh không được coi là 0. Nhân viên có quyền thao tác qua Flutter tại sạp gốc, không chờ Admin duyệt thường lệ; CRM quản lý lịch sử, không nhận trả hoặc chi tiền hộ sạp. Chi tiết contract/trạng thái/kho/quỹ còn cần thiết kế, chưa là runtime đã nghiệm thu.

## 2. Shell, điều hướng và hướng hình ảnh cần review

Review menu theo nhiệm vụ quản lý: tổng quan/báo cáo; danh mục; sạp/nhân sự; nhập hàng/giá; kho; khách sỉ/công nợ; lịch sử trả/hoàn; hệ thống. Chỉ xuất hiện nhóm còn áp dụng và được quyền; lịch sử trả/hoàn là màn quản lý đọc/đối soát khi contract sẵn sàng, không phải hàng chờ Admin duyệt thường lệ. Không phục hồi menu điều chuyển. Laravel vẫn từ chối request ngoài quyền dù người dùng sửa URL/payload.

Page heading xác định việc đang xem, mốc/scope khi cần và hành động chính hợp lệ. Filter sạp/thời gian ở nội dung trang; không thêm topbar tác nghiệp. Màn hẹp vẫn tìm được menu, nhận dạng đối tượng, đọc số và mở hồ sơ; không dùng toàn row làm nút khiến không chọn được chữ hoặc lồng control khó dùng.

Vòng review mới cần so sánh phương án bằng dữ liệu và nhiệm vụ thực:

| Hạng mục | Điểm bắt đầu tham khảo | Quyết định phải có trước nhân rộng |
|---|---|---|
| Hình ảnh | Sáng, tinh gọn, xanh trầm; surface trung tính, ít lớp bọc | Palette semantic/contrast, nhịp phân cấp và theme hỗ trợ |
| Typography | Font có tiếng Việt tốt, số rõ và tabular figures | Font/size/weight/line-height, số dài và zoom |
| Mật độ | Ưu tiên dữ liệu chính và thao tác văn phòng | Row/control/spacing, comfortable/compact có cần hay không |
| Navigation | Nhóm nhiệm vụ, vị trí utility ổn định | Menu theo quyền, active state, hẹp/rộng, browser history |
| Bảng và form | Bảng có semantics, form quản lý có căn cứ | Overflow, cột quan trọng, responsive, focus và validation |
| Motion | Chỉ hỗ trợ phản hồi trạng thái | Reduced-motion, không animate tiền/bảng để trang trí |

Các token, font, kích thước và breakpoint trong source `office`/Flux trước đây là dữ liệu tham khảo, không là constraint Vue. Chưa chốt thư viện UI, props/slot API hoặc đường dẫn thư mục component; các quyết định đó phụ thuộc cách tích hợp được review ở [plan kiến trúc](../architecture-laravel-vue-flutter.md).

## 3. Mẫu nghiệp vụ cần có ở vòng Vue

### A. Tổng quan quản lý

Filter sạp/thời gian cục bộ, số tổng đúng quyền/mốc, biểu đồ có dữ liệu tương đương và bảng/liên kết báo cáo có nguồn. Không bịa count, tỷ lệ tăng hoặc trend; phân biệt 0, thiếu dữ liệu và không có quyền giá vốn. Nội dung chính bắt đầu thấy được ở laptop, không chiếm màn hình bằng nhiều card giống nhau. Không có KPI/hàng chờ điều chuyển hoặc hàng chờ Admin duyệt trả thường lệ. Khi read model sẵn sàng, chỉ tiêu trả/hoàn phải tách giá trị hàng trả, cấn nợ, tiền hoàn thực chi và còn phải hoàn, không trộn thành một số tiền mặt.

### B. Danh sách tồn và chi tiết sản phẩm tại sạp

Một dòng là một `(site_id, product_id)`. Hai lô cùng sản phẩm tại cùng sạp, mỗi lô 100 kg, hiện **Tồn 200 kg** tại danh sách; không tách thành dòng Lô A/Lô B. Cùng sản phẩm ở hai sạp vẫn là hai dòng. Cộng toàn bộ lô sau khi áp quyền và trước phân trang; không gộp lô đã phân trang để suy ra tổng.

Sản phẩm, sạp và tổng tồn là thông tin chính. Nếu thể hiện bán được/tạm giữ thì nhãn/tổng phải rõ nghĩa, không gọi tổng thành lượng bán được. Dữ liệu TRANSIT lịch sử không trở thành KPI hiện hành hoặc tồn bán được. Chi tiết mới trình bày lô, FIFO, chứng từ và lịch sử với cùng mốc/precision; review route/drawer/disclosure theo Vue, không khóa tương tác cũ.

Lọc/tìm/sort/phân trang dùng contract Laravel; quay về giữ ngữ cảnh hợp lý. Empty do filter khác chưa có dữ liệu. Chỉ thêm action Nhập kho/Điều chỉnh của Admin khi API/ACL và màn đích thực sự đạt; không dùng nút chết. [Ảnh tồn kho v2 lịch sử](concepts/20261204/02-ton-kho-v2.png) minh họa ý tưởng tồn gộp, không chứng minh Vue hay form quản lý đã có.

### C. Hồ sơ khách sỉ, công nợ và chứng từ

Hồ sơ khách thể hiện tiền hàng, ghi nợ, trả nợ, cấn nợ do trả hàng, dư còn lại, mốc dữ liệu và căn cứ/liên kết chứng từ theo read model Laravel. Cấn nợ có D trước/C/D sau và liên kết phiếu trả; không ghi như phiếu thu tiền hoặc phân bổ các lần thu nợ cộng dồn ngược vào đơn. Giữ phân biệt số dư, biến động và thông tin bị giới hạn quyền.

Màn chứng từ như phiếu thu gồm mã/trạng thái, số tiền/đối tượng/sạp/người thực hiện/thời điểm, căn cứ và lịch sử/bằng chứng. Chỉ liên kết tới thao tác quản lý được phép; không sửa ledger hoặc thu tiền trực tiếp trên CRM. Liên hệ phiếu trả/sổ nợ/phiếu chi phải mở đúng hồ sơ trong quyền, phân biệt cách chia đã ghi với dư nợ hiện tại và số tiền thực giao; không thêm nút chi hoặc duyệt trả thường lệ.

### D. Nhập kho Admin và quản lý giá theo lô

Form ghi rõ một sạp, nhà cung cấp, sản phẩm/lượng, giá vốn và giá bán dự kiến từng dòng/lô, ghi chú/căn cứ. Có review tác động, validation, pending/kết quả chưa rõ/stale theo contract; phản hồi có mã chứng từ và kết quả server. Nhân viên không dùng form Admin, không nhận trùng cùng lần nhập từ client khác. Không buộc mở ca/POS để Admin nhập quản lý.

Giá null khác 0; thay giá cần quyền/lịch sử và không ghi đè chứng từ đã chốt. Nhà cung cấp giao nhiều sạp vẫn có phiếu/lô/tồn riêng. Kế hoạch nhập chỉ giữ các biến thể còn được ma trận xác nhận, không suy ra API mới đã có từ mẫu cũ.

### E. Điều chỉnh tồn Admin

Mở trong ngữ cảnh sản phẩm/một sạp, nêu lượng trước, chênh lệch, sau và phân bổ lô/tình trạng khi cần. Lý do/ghi chú rõ, có người/thời điểm và chứng từ lịch sử. Preview 200→180 phải thể hiện −20; Laravel kiểm lượng, quyền, nguồn và version, Vue không ghi trực tiếp số dư. Không tạo cặp tăng/giảm hai sạp hoặc đổi sạp lô/chứng từ để chuyển hàng.

### F. Phê duyệt/đối soát quản lý còn áp dụng

Khi ma trận giữ nghiệp vụ như duyệt kiểm kê, mẫu hiển thị số đã ghi, chênh lệch, bằng chứng, căn cứ/lý do và quyết định đúng quyền. Số cân tác nghiệp không nhập trên CRM. Thử không quyền, cập nhật đồng thời, thiếu căn cứ, lỗi gửi và kết quả chưa rõ. Mẫu này không áp dụng thành bước duyệt trả/hoàn thường lệ hoặc phục hồi điều chuyển đã loại.

### G. Danh sách và chi tiết trả/hoàn

Bộ lọc sạp, khách, thời gian hoặc kỳ và trạng thái theo server; danh sách dẫn tới phiếu trả và đơn gốc. Chi tiết có dòng sản phẩm/kg thực trả/lũy kế, R, D trước, C, F, D sau, lý do/tình trạng hàng; liên kết sổ khách và từng phiếu chi. D trước/C/F/D sau là snapshot khi ghi sổ, không lấy nợ hiện tại để tính lại phiếu cũ. Mỗi sự kiện có actor/kênh/thời điểm/ghi chú/căn cứ và lịch sử sửa/đảo trong quyền.

Vùng tiền mặt phân biệt F phải hoàn, các lần đã thực chi, tổng đã chi và còn phải hoàn, quỹ/ca/người giao/người nhận/thời điểm. Chưa giao tiền, thiếu quỹ hay mất phản hồi không ghi đã hoàn; F = 0 không có phiếu chi và C = 0 không có bút giảm nợ 0. Báo cáo tách R/C/tiền hoàn thực chi/còn phải hoàn, không coi cấn nợ là thu tiền, không giảm nợ hoặc trừ doanh thu hai lần. CRM không có form C/F nhập tay, nút chi/nhận trả hoặc duyệt thường lệ; Flutter/API xác nhận tại sạp theo contract server.

Fixture mới phải có trả riêng Su su R = 200.000đ khi D = 300.000đ, 200.000đ, 150.000đ và 0đ; đơn từng trả đủ nhưng còn nợ khác cùng sạp; nợ sạp khác không được cấn. Kiểm D thiếu/chưa xác minh, trả lũy kế, thu nợ đồng thời, phiên bản cũ, replay/unknown và phần phải hoàn chưa thực giao. Trạng thái/enum và ngoại lệ kho/quỹ phải đặc tả trước code; test Admin/manual F/C cũ không chứng minh cấn nợ trước đã triển khai. Giữ căn cứ/chính sách hồ sơ legacy, không áp ngược công thức hoặc tự duyệt/chi/sửa đè.

## 4. Họ màn và trạng thái

| Họ màn | Nội dung/biến thể cần review |
|---|---|
| Danh sách | Tìm/lọc/sort/pagination theo API, cột theo quyền, tổng theo scope; không thêm bulk/export không có nghiệp vụ |
| Hồ sơ/chứng từ | Metadata, số tổng, dòng dài, căn cứ, lịch sử và private attachment |
| Form quản lý | Tạo/sửa nếu được phép, validation/dirty, locked/readonly, pending/kết quả chưa rõ/stale/success theo domain |
| Báo cáo | Dữ liệu thật, null/âm/thiếu giá, aggregate/site, mốc/as-of, chart/table tương đương, export đúng scope |
| Lịch sử trả/hoàn | Phiếu trả/đơn/dòng gốc, R/D trước/C/F/D sau, lũy kế, thực chi/còn phải hoàn, sổ khách và audit; lọc sạp/khách/thời gian hoặc kỳ/trạng thái |
| Phê duyệt còn áp dụng | Căn cứ/lý do/quyền và concurrency; không thêm bước duyệt trả thường lệ hoặc quyền điều chuyển đã loại |
| Tài khoản/hệ thống | Auth đang bật, profile/security, logout/hết phiên, inbox theo quyền, lỗi 403/404/500/503 phù hợp |

Mỗi vùng tải dữ liệu có full/loading/empty/error. Skeleton giữ vùng cần thiết; không hiện payload cũ như thể vẫn đang hợp lệ. Lỗi có hướng xử lý thực. Trạng thái chưa rõ của lệnh ghi phải tra cứu bằng định danh yêu cầu, không tự lặp lệnh mới hoặc báo thành công; stale yêu cầu xem lại. Không tự áp state machine trả/hoàn cũ cho quy tắc mới; enum/trạng thái cụ thể cần thiết kế từ contract Laravel.

## 5. Contract Vue–Laravel và component

Trước code phải có mapping màn/actor/sạp/action → hợp đồng Laravel, gồm payload/response sau khi chốt kiểu tích hợp, quyền, validation/error, decimal/null, pagination/filter, version/idempotency, private asset/export và xử lý phiên. API/server giữ tính đúng nghiệp vụ; component Vue quản lý presentation và trạng thái tương tác, không tự quyết quyền hoặc tiền chính thức.

Sau khi chốt toolchain/UI library, lập component contract thực: shell/navigation, heading/filter, table/pagination, record/timeline, field/error summary, form actions và loading/empty/error. Ghi inputs/outputs/event, state owner, native semantics, validation/focus, loading và giới hạn sử dụng; gallery ở môi trường test được bảo vệ. Không bê contract Blade `wire:*`, slot/attribute forwarding hoặc Flux resolver sang Vue như yêu cầu bắt buộc.

Giữ số lượng/tiền chính xác theo domain, không tính nghiệp vụ bằng JS float; không làm tròn để vừa cột. Trường lỗi gắn đúng control, summary điều hướng lỗi và IME/paste hoạt động. Ẩn nút không thay authorization Laravel. Audit URL/action/snapshot cũ trong chuyển tiếp để không gọi được giao dịch ngoài phạm vi.

## 6. Accessibility, responsive và nội dung

Kiểm keyboard, focus-visible, skip-link, main/H1, tên control/icon, caption/header bảng, vùng cuộn có thể dùng bàn phím, thứ tự DOM và lỗi liên kết field. Drawer/dialog có Escape/return focus; không tự tạo focus trap thiếu kiểm chứng. Kiểm zoom 200%, reduced-motion, tương phản, tiếng Việt dài/số lớn và nhãn trạng thái ngoài màu. WCAG 2.2 AA là mục tiêu cần bằng chứng ở component và màn thực.

Chọn viewport sau review tác vụ: laptop/desktop là nơi quản lý chính, tablet/mobile giữ khả năng tra cứu và thao tác hợp lệ. Filter xuống hàng có thứ tự; bảng không làm tràn body, không cắt số/đơn vị. Không nhân đôi form để phục vụ breakpoint. Theme/density/font/breakpoint chốt lại cho Vue, không tự kế thừa toàn bộ ma trận cũ.

Dùng thuật ngữ tiếng Việt nhất quán, lỗi nói trường cần sửa và bước tiếp theo. Không đưa class, request internals hoặc framework vào luồng sản phẩm. Dữ liệu prototype là fixture có nhãn sandbox; không đưa PII/ảnh chứng từ thật vào asset public, không bịa KPI/trend. Bảo toàn dữ liệu legacy, không tự approve/post/chi/sửa nợ hoặc zero tồn.

## 7. Gói bàn giao và điều kiện nhân rộng

Bàn giao navigation theo quyền, các mẫu nghiệp vụ trên với state grid/viewport, phương án hình ảnh được review, tokens/component contract mới, mapping Vue–Laravel và danh sách quyết định kỹ thuật còn mở. Có so sánh baseline, nhận xét và cách xử lý; tách rõ phần đã review thiết kế, đã triển khai và đã kiểm runtime. Mẫu lịch sử trả/hoàn theo cấn nợ trước cần thể hiện R/D trước/C/F/D sau, thực chi/còn phải hoàn và liên kết sổ nợ; state labels/ngoại lệ/API cụ thể phải được đặc tả và review, không coi quy tắc đã chốt là UI hoàn thành.

Trước nhân rộng phải có pilot Vue và API Laravel đạt kiểm tra UI/component/browser, hợp đồng/authorization/validation/transaction, accessibility, security và đối chiếu dữ liệu ở đúng revision. Flutter cần bằng chứng riêng. Dusk/Livewire/prototype cũ chỉ là tham khảo và bằng chứng phần còn áp dụng, không tự đóng RW Vue. [Plan UI](../../PLAN_VIET_LAI_GIAO_DIEN_CRM.md) quy định chuyển đổi/rollback và giữ nguyên 46 ID, thứ tự, trạng thái baseline lịch sử.
