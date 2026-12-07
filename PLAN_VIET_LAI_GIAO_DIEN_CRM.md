# Kế hoạch viết lại toàn bộ giao diện CRM văn phòng

**Vòng UI đang thực hiện:** [kế hoạch giao diện Stitch mới](PLAN_GIAO_DIEN_CRM_STITCH.md) theo dõi source foundation/ST-001 đang review và checklist nghiệm thu mới; dữ liệu fixture, chưa nối backend. [Phạm vi thời gian Dashboard](docs/dashboard-time-scope.md) thay các nhãn “kỳ” cũ tại Dashboard.

**Quyết định KH mới nhất 07/12/2026:** [ngày ca](docs/crm-business-day.md) lấy ngày bắt đầu: 16h 07/12 đến sáng 08/12 là ca ngày 07/12. Nhãn chính/bộ lọc/biểu đồ dùng ngày ca; giữ timestamp mở/đóng và mốc tồn thực tế. Giai đoạn này dựng UI trước, chưa nối backend; làm sidebar/header tái sử dụng trước rồi tuần tự từ ST-001. Font CRM mới là **Inter cho chữ và số**, lịch dùng thư viện có khoảng Từ ngày–Đến ngày. Các hướng dẫn cũ khác với quyết định này nhường ưu tiên cho yêu cầu mới; tick lịch sử không chứng nhận vòng làm lại.

Cập nhật ngày 04/12/2026 theo quyết định **Backend Laravel · CRM Vue.js · App mobile Flutter**. [Kiến trúc hiện hành](docs/architecture-laravel-vue-flutter.md) là nguồn chuẩn về ranh giới ba ứng dụng và các quyết định kỹ thuật còn mở.

**Trạng thái: rà soát lại plan, chưa triển khai CRM Vue.js.** Công việc Livewire/Blade/Flux trước đây là baseline lịch sử **RW 13/46**, không chứng minh đã hoàn thành component, shell, pilot hoặc thiết kế Vue. Giữ nguyên 46 ID, thứ tự và trạng thái ở mục 6 để truy vết; không tính lại mẫu số hoặc đánh dấu thêm trong lượt này. B 210/278 và Flutter 0/68 cũng là baseline lịch sử, không phải tiến độ theo kiến trúc mới. Kết quả UI00–UI16 ở [plan trước](PLAN_REFACTOR_GIAO_DIEN_CRM.md) không chuyển thành nghiệm thu Vue.

**Trả hàng/hoàn tiền đã được KH chốt: ưu tiên cấn nợ, phần dư hoàn tiền mặt.** Theo [quy tắc hiện hành](docs/crm-counter-returns.md), Laravel tính giá trị thực trả R và nợ hiện tại hợp lệ D của đúng khách tại sạp bán gốc, rồi tính **C = min(R, D), F = R − C, nợ sau = D − C**. D là nợ cộng dồn tại sạp ở thời điểm ghi sổ, không phải nợ riêng của đơn; không dùng nợ sạp khác, chia theo tỷ lệ hoặc cho người thao tác nhập tay C/F. D thiếu/chưa xác minh không được coi là 0. Nhân viên có quyền thao tác qua Flutter tại sạp bán gốc, không đợi Admin duyệt thường lệ; CRM Vue quản lý danh sách/chi tiết, sổ khách và báo cáo lịch sử, không nhận trả hoặc chi tiền hộ sạp. Quy tắc đã chốt, nhưng contract/trạng thái chi tiết và runtime vẫn cần thiết kế, triển khai, kiểm chứng mới; không tự duyệt/chi hoặc áp ngược công thức vào hồ sơ legacy.

Tài liệu đi cùng: [phạm vi Admin](docs/crm-admin-scope.md), [ma trận phân luồng](docs/crm-office-workflow.md), [sạp độc lập](docs/crm-independent-sites.md), [brief UI mới](docs/crm-ui-rebuild/design-brief.md), [nguyên tắc thiết kế](DESIGN.md). Lượt này chỉ sửa tài liệu; không sửa source UI dở, cài thư viện, thay API, chạy migration hay thay dữ liệu.

## 1. Kết quả cần bàn giao

Xây dựng lại một CRM Vue.js cho người quản lý tại văn phòng, gồm kiến trúc trình bày, điều hướng, các họ màn, component và luồng dữ liệu với Laravel. Đây là đợt viết lại ứng dụng CRM, không phải đổi CSS cho các Blade/Livewire hiện có. Flutter là client tác nghiệp tại sạp riêng, không được xem là đã hoàn thành nhờ CRM hoặc API chạy được.

Phạm vi hiện hành:

- Quản lý sạp; danh mục sản phẩm, nhà cung cấp; nhân viên và phân công, mỗi nhân viên đúng một sạp đang hoạt động; quản lý khách sỉ.
- Thống kê sản phẩm, đơn hàng, dòng tiền và công nợ theo quyền, mặc định tổng trong phạm vi được phép; xem chi tiết bằng bộ lọc trang.
- Admin nhập kho trực tiếp, ghi số lượng, giá vốn và giá bán dự kiến từng sản phẩm trong lô; quản lý lịch sử giá, không ghi đè chứng từ đã chốt.
- Danh sách tồn theo **một dòng/sản phẩm/sạp**, cộng đủ các lô trước phân trang; hai lô 100 và 100 hiện **Tồn 200**. Chi tiết mới phân lô, tình trạng hàng và lịch sử.
- Admin điều chỉnh tồn bằng chứng từ riêng có trước/chênh lệch/sau, lý do, ghi chú, người thực hiện và thời điểm; cần xác minh contract Laravel trước khi dựng form.
- Hồ sơ công nợ mỗi khách: tiền hàng, ghi nợ, trả nợ, cấn nợ do trả hàng, dư còn lại và căn cứ chứng từ; phân biệt cấn nợ với thu nợ bằng tiền.
- Quản lý lịch sử trả/hoàn: danh sách/chi tiết liên kết đơn, phiếu trả, dòng sản phẩm/kg, R/D trước/C/F/D sau, các lần thực chi và còn phải hoàn, actor/thời điểm/lý do/audit; lọc sạp/khách/thời gian hoặc kỳ/trạng thái theo contract Laravel.

CRM không có giỏ hàng, POS, bán/thu tiền tại sạp, mở/chốt ca hoặc bộ chọn sạp/ca/chế độ tác nghiệp trên header. Các nghiệp vụ quản lý/phê duyệt khác chỉ giữ khi được ma trận hiện hành xác nhận, không mặc nhiên phục hồi vì có route cũ.

Các sạp nhập/lô/tồn/bán độc lập. Không điều chuyển hàng, xuất/nhận chuyển, trả nguồn, bù hai đầu hay phát sinh TRANSIT ở CRM, Flutter, API hoặc tác vụ nền, kể cả ngoại lệ Admin. Không dùng điều chỉnh tồn hai sạp để thay cho chuyển hàng. Dữ liệu điều chuyển cũ cần audit và phương án chuyển tiếp riêng; không tự xóa, đóng hoặc bỏ số khỏi đối chiếu.

## 2. Audit và baseline

### Baseline lịch sử, chỉ dùng để tra nguồn

Các [concept](docs/crm-ui-rebuild/concepts/20261204/README.md), [prototype](docs/crm-ui-rebuild/prototypes/README.md), [evidence lập kế hoạch](docs/evidence/CRM-ui-rebuild-plan-20261204.md) và [foundation/pilot](docs/evidence/CRM-office-foundation-20261204.md) được tạo cho kiến trúc cũ. Hướng sáng, tinh gọn, xanh trầm từng được chọn là **tham khảo cho vòng review Vue mới**; không coi prototype, token, mật độ, font hay component Flux là thiết kế Vue đã duyệt.

[inventory.json](docs/crm-ui-rebuild/inventory.json) và source map cũ là tài liệu khảo sát Laravel/Blade/Livewire. Các số đếm 147 GET/160 Blade/103 Livewire thuộc thời điểm audit cũ, không là số màn Vue hoặc cam kết bao phủ kiến trúc mới. Resolver rollout, `wire:*`, DOM hook, Flux wrapper và Dusk office pilot là dữ liệu tham chiếu/chuyển tiếp; không tiếp tục triển khai mặc định theo chúng.

[Bản plan đầy đủ trước đổi kiến trúc](https://github.com/phamtuyennasani/MarketCRM/blob/19b8b53968bff2550ae651ba2595aff7cda4d4de/PLAN_VIET_LAI_GIAO_DIEN_CRM.md) giữ manifest và phân công nguồn cũ. Dùng Git để đọc lịch sử; không chép hợp đồng trình bày Livewire thành hợp đồng Vue.

### Baseline bắt buộc trước triển khai Vue

Lập matrix mới: nghiệp vụ → màn/biến thể → actor/quyền/sạp → dữ liệu/API Laravel → action quản lý hợp lệ → trạng thái UI → bằng chứng. Phân biệt nguồn đã có, cần sửa và chưa có. Audit cả entry point ghi cũ, snapshot Livewire, API, job và token để không mở lại nghiệp vụ bị loại khi chuyển client.

Đối chiếu kho, công nợ, giá và báo cáo với cùng fixture nghiệp vụ; ghi mốc dữ liệu, quyền và phần chưa triển khai. Không dùng ảnh concept hoặc test cũ để xác nhận API, Vue hay Flutter đã có hành vi tương ứng. Matrix trả/hoàn mới phải ánh xạ quy tắc cấn nợ trước, thao tác Flutter và lịch sử quản lý CRM; bảo toàn hồ sơ cũ với căn cứ chính sách tại thời điểm ghi, không tính lại hoặc dùng test F/C thủ công làm nghiệm thu quy tắc mới.

## 3. Định hướng thiết kế

Thiết kế lại các họ màn cho công việc văn phòng: bảng tra cứu, dashboard tổng, hồ sơ khách/công nợ, chứng từ nhập kho, điều chỉnh tồn và lịch sử. Ưu tiên độ rõ dữ liệu, luồng tìm kiếm/lọc, thao tác quản lý và căn cứ kiểm tra. Không lấy trang bán hàng làm mẫu shell CRM.

Vòng thiết kế Vue phải review lại cấu trúc điều hướng, bố cục, density, bảng, biểu mẫu, responsive và trạng thái. Có thể dùng hướng sáng, tinh gọn, xanh trầm làm phương án mở đầu; chưa khóa palette/token/theme/font/kích thước hoặc thư viện UI. Tái sử dụng ý tưởng tốt của prototype khi đáp ứng yêu cầu mới, không tái sử dụng vì đã tick RW01 cũ. [DESIGN.md](DESIGN.md) phân biệt yêu cầu nghiệp vụ với tham khảo hình ảnh.

Điều hướng dự kiến theo nhiệm vụ: Tổng quan/Báo cáo; Danh mục; Nhân sự và sạp; Nhập hàng/Giá; Kho; Khách sỉ/Công nợ; Lịch sử trả/hoàn; Hệ thống. Tên, nhóm và menu cuối cùng phải review theo quyền và module còn áp dụng. Trả/hoàn có màn quản lý danh sách/chi tiết và liên kết sổ khách/báo cáo khi contract server sẵn sàng; không có hàng chờ Admin duyệt thường lệ, POS hoặc nút chi tiền mặt trên CRM.

## 4. Kiến trúc frontend và kế hoạch file

### 4.1 Ranh giới trách nhiệm

| Thành phần | Trách nhiệm mục tiêu | Điều không được suy ra từ baseline cũ |
|---|---|---|
| Laravel | Domain, giao dịch, phân quyền/actor/sạp/kênh, validation, audit, API và read model | Không chỉ đổi template hoặc gỡ guard để cấp lệnh cho Vue |
| CRM Vue.js | Shell, điều hướng, màn quản lý/tra cứu, form hợp lệ, trạng thái request và accessibility | Không kế thừa Livewire public method, Flux wrapper hoặc resolver làm kiến trúc đích |
| Flutter | Client tác nghiệp tại sạp theo phạm vi đã chốt, dùng Laravel theo contract/quyền | Chưa có UI Flutter chỉ vì backend/API hoặc CRM đạt kiểm tra |

Laravel quyết định quyền và hiệu lực giao dịch. Việc Vue ẩn nút/route chỉ hỗ trợ trải nghiệm; không thay authorization, kiểm sạp, concurrency hoặc chống ghi trùng trên server. API dùng chung phải giữ actor/kênh và quyền của mỗi client, không cấp ngoại lệ quản lý của Admin cho nhân viên.

### 4.2 Quyết định cần chốt trước khi viết code

Chỉ ba công nghệ đã được xác nhận. Cần lập quyết định có lý do và hệ quả cho: SPA hay tích hợp qua Inertia; phiên bản Vue, router/state/form/query theo cách tích hợp đã chọn; thư viện UI hoặc component nội bộ; cấu trúc repository/build/deploy; authentication/session/token, CSRF/CORS nếu áp dụng; API/versioning/error envelope; ngày giờ/decimal/pagination/filter; chiến lược chuyển đổi và rollback. Không coi lựa chọn nào trong danh sách này là đã được người dùng duyệt.

Khảo sát package hiện có và khả năng bảo trì trước đề xuất. Sau khi chốt, mới lập manifest file Vue/Laravel, convention component, tokens, test runner và lệnh build. Không đặt sẵn đường dẫn thư mục CRM hoặc hợp đồng props/slot cụ thể theo Blade cũ.

### 4.3 Chuyển đổi có kiểm soát

Lập mapping màn cũ → màn Vue → contract Laravel → quyền → bằng chứng → phương án fallback. Xác định rõ màn còn phục vụ, màn bị loại và dữ liệu chỉ giữ lịch sử. Có thể tham khảo resolver/map rollout cũ để hiểu hiện trạng, nhưng phải thiết kế lại cơ chế chuyển đổi theo kiến trúc được chốt. Không tự tiếp tục lộ trình Livewire đang dở hoặc xóa source/asset/route cũ trong lượt rà soát tài liệu.

## 5. Hợp đồng tương tác phải xác minh

| Nhóm | Nội dung cần thống nhất giữa Vue và Laravel |
|---|---|
| Truy cập | Auth, permission, actor, sạp được phép, phân công nhân viên và thu hồi phiên; mã lỗi và xử lý hết phiên |
| Tra cứu | Search/filter/sort/pagination theo nhóm dữ liệu, URL/history sau khi chốt tích hợp, mốc as-of và scope export/private file |
| Tiền và lượng | Decimal chính xác, đơn vị và cách làm tròn do domain quy định; phân biệt null/0/âm/thiếu giá; không để JavaScript tự tính số tài chính chính thức |
| Form quản lý | Field validation, lỗi tổng, dirty/pending/success/error, xử lý request thất bại; Laravel xác thực lại dữ liệu và quyền |
| Lệnh ghi | Idempotency/retry và version/stale/concurrency cho nghiệp vụ cần; hồi đáp có mã chứng từ và kết quả server, không chỉ toast thành công |
| Tồn kho | Tổng theo `(site_id, product_id)` trước paginate; khác sạp không gộp; số tổng đối chiếu lô/lịch sử, giữ tình trạng tồn và phân quyền |
| Lịch sử | Actor/thời điểm/ghi chú/căn cứ, private attachment đúng quyền; không xóa dấu vết khi đổi giao diện |
| Trả/hoàn | Laravel tự tính C = min(R, D), F = R − C theo nợ hiện tại đúng khách/sạp gốc; CRM đọc snapshot R/D trước/C/F/D sau và lịch sử thực chi/còn phải hoàn, không cho nhập tay phép chia hoặc chạy lệnh tại sạp |

Các contract DOM/Livewire cũ chỉ phục vụ audit tương thích trong giai đoạn chuyển tiếp; không thay thế contract client–API. Với route/snapshot cũ còn tồn tại, cần chứng minh không thể gọi lệnh ngoài phạm vi ngay cả khi Vue đã ẩn màn đó.

### Hồ sơ và báo cáo trả/hoàn trên CRM

Thiết kế danh sách/chi tiết có bộ lọc sạp, khách, thời gian hoặc kỳ và trạng thái theo server. Hồ sơ hiển thị mã phiếu trả/đơn/dòng gốc, sản phẩm/kg thực trả và lũy kế, R, D trước, C, F, D sau, lý do/tình trạng hàng; liên kết bút **cấn nợ do trả hàng** trong sổ khách. Mỗi sự kiện có actor/kênh, ngày giờ, ghi chú/căn cứ và lịch sử sửa/đảo theo quyền. D trước/C/F/D sau là snapshot của lần ghi, không thay bằng nợ hiện tại khi mở hồ sơ về sau.

Phần tiền mặt tách phải hoàn F, từng lần thực chi, tổng đã chi và còn phải hoàn, người giao/nhận, quỹ/ca và mã phiếu chi. F = 0 không sinh phiếu chi, C = 0 không sinh bút giảm nợ 0; ghi phiếu trả chưa phải đã giao tiền. Báo cáo tách giá trị hàng trả, cấn nợ, tiền hoàn thực chi và còn phải hoàn; không ghi C thành phiếu thu, không giảm nợ lần hai bởi F hoặc trừ doanh thu hai lần. Nhãn/enum trạng thái, các ngoại lệ và API/resource phải được đặc tả trước nối UI; màn đọc không thêm nút nhận trả/chi/duyệt thường lệ.

## 6. Lộ trình và checklist RW

### Lộ trình hiện hành sau khi chốt kiến trúc chi tiết

Đây là thứ tự công việc đề xuất, **chưa có bước Vue nào được nghiệm thu** và không thêm checkbox vào baseline RW. Mỗi gói tham chiếu ID lịch sử để tra phạm vi; khi tái lập backlog phải ghi rõ phần giữ, sửa hoặc loại, không dùng tick cũ để bỏ qua công việc Vue.

| Giai đoạn | Kết quả cần review/kiểm chứng | ID lịch sử để đối chiếu |
|---|---|---|
| VUE-01 Rà phạm vi và kiến trúc | Matrix nghiệp vụ/API/quyền mới, xử lý phần legacy, quyết định kỹ thuật ở mục 4.2, phụ thuộc backend | RW00, RW06.03–.04, RW07.02, RW08.02 |
| VUE-02 Hợp đồng Laravel cho CRM | Query/command đúng actor/kênh/sạp; dữ liệu, validation/error, version/idempotency; read contract lịch sử trả/cấn nợ/thực chi và test server trước nối màn | RW00.04–.05, các contract RW04–RW10 còn áp dụng |
| VUE-03 Thiết kế và foundation Vue | Review shell/mẫu màn/state, chốt DESIGN/component contract mới; rồi build/auth/navigation, component và QA accessibility | RW01–RW03, thiết kế mẫu RW04 |
| VUE-04 Pilot quản lý | Dashboard tổng, tồn gộp sản phẩm/sạp, nhân viên một sạp, hồ sơ, nhập kho Admin/giá và điều chỉnh tồn khi API đạt | RW04, RW05.02, RW06.01, RW07.01–.03 |
| VUE-05 Nhân rộng và nghiệm thu | Danh mục/sạp/nhân sự/khách sỉ; kho/giá; công nợ/báo cáo/hệ thống và lịch sử trả/hoàn khi contract đạt; test client/API/browser, đối chiếu R/C/F/nợ/thực chi, accessibility/security/hiệu năng | RW05–RW10 còn áp dụng, RW11.01–.02 |
| VUE-06 Rollout và thu hồi legacy | Deployment/phiên/cache, mapping URL/asset, smoke test, fallback/rollback và thu hồi legacy khi hết consumer an toàn | RW11.03–.04 |

Không chạy đồng thời các gói phụ thuộc chưa chốt. Chỉ nhân rộng sau pilot Vue và contract Laravel đạt gate; Flutter có backlog và bằng chứng riêng. Trả/hoàn đưa vào backlog thiết kế theo quy tắc KH đã chốt; các enum/trạng thái, ngoại lệ kho/quỹ/ca và hợp đồng cụ thể phải đặc tả từ source trước triển khai, không mặc nhiên tái dùng phương án/test lịch sử.

### Checklist baseline lịch sử — không phải backlog Vue đang được phê duyệt

**Toàn bộ 46 dòng dưới đây được giữ nguyên ID, thứ tự, trạng thái và nội dung để truy vết mốc RW 13/46 của kiến trúc/phạm vi cũ.** Các câu về Livewire/Blade/Flux, thiết kế “khóa”, foundation “đã viết”, chuyển rollout hoặc xử lý trả/hoàn chỉ mô tả plan cũ; chúng không là chỉ dẫn hiện hành. Quyết định kiến trúc và quy tắc cấn nợ trước ở đầu tài liệu luôn được ưu tiên; F/C thủ công hoặc cách chia theo đơn trong baseline không là chính sách hiện hành. Hai mục điều chuyển RW06.03–.04 tiếp tục ngoài phạm vi; không tick, xóa hoặc phục hồi chúng để thay đổi tiến độ.

### RW00. Kiểm kê và baseline theo phạm vi trước khi đóng wave
- [x] RW00.01 Audit source, phân luồng và kế hoạch UI cũ; kiểm kê 147 GET/160 Blade, phân công module.
- [x] RW00.02 Lập kế hoạch viết lại, file manifest, phụ thuộc, QA và cách thu hồi UI cũ.
- [x] RW00.03 Chụp baseline hiện hành bằng sandbox theo vai trò/viewport/theme và các trạng thái có thật.
- [ ] RW00.04 Mở rộng inventory thành route × actor × variant/decision × quyền × mode × state; phân loại read/quản lý Admin/field-only và điều chuyển ngoài phạm vi ở mọi kênh, thêm phần cần triển khai cho nhập và điều chỉnh kho Admin, xác minh conditional/blocked/unused và nguồn view thực.
- [ ] RW00.05 Lưu contract DOM/Livewire/route/formatter hiện hành, gồm public method và snapshot field-only; thay baseline pre-office bằng bản có phiên bản mới.

### RW01. Thiết kế trước khi nhân rộng
- [x] RW01.01 Ghi brief sáng, tinh gọn, xanh trầm và năm họ màn mẫu theo lựa chọn của người dùng.
- [x] RW01.02 Tạo thiết kế chi tiết năm màn mẫu ở desktop/tablet/mobile, gồm full/loading/empty/error và biến thể quyền.
- [x] RW01.03 Review thiết kế và tương tác bằng dữ liệu fixture đúng nghiệp vụ; sửa nhận xét trước khi đóng mẫu, chưa coi brief là duyệt pixel.
- [x] RW01.04 Khóa `DESIGN.md`, token, density, navigation, component contract và danh sách ngoại lệ có lý do.

### RW02. Hệ component mới
- [x] RW02.01 Viết entry/token/theme/base và primitive có focus, reduced-motion, tiếng Việt, con số lớn.
- [ ] RW02.02 Viết table/toolbar/filter/pagination/row-action/status và gallery các trạng thái.
- [ ] RW02.03 Viết record/summary/timeline/approval/form/command-state; kiểm attribute/slot/Livewire forwarding.
- [ ] RW02.04 Kiểm chứng tương phản, keyboard, zoom, responsive và build; cấm dependency chưa kiểm package/license.

### RW03. Shell và điều hướng
- [x] RW03.01 Viết shell mới, menu theo nhóm nhiệm vụ, utility/account/mobile drawer; quyền lọc từ server.
- [x] RW03.02 Viết resolver/map rollout và tách một bundle cho mỗi presentation; thử bật/tắt một module.
- [x] RW03.03 Tích hợp navigation feedback, skip-link, focus, theme và history; thử xuyên ranh giới UI cũ/mới.
- [x] RW03.04 Hồi quy restricted role, 403 field-only và snapshot cũ; không xuất hiện global site picker hoặc menu bán hàng.

### RW04. Năm màn pilot, làm thành luồng thật
- [ ] RW04.01 Dashboard: filter gọn, số tổng theo quyền, báo cáo và liên kết cần xử lý; đọc đúng null/âm/thiếu giá.
- [x] RW04.02 Tồn kho: một dòng/sản phẩm/sạp, cộng đủ lô trước paginate (100+100→200), lọc; mở chi tiết mới xem lô/lịch sử; giữ decimal/as-of/quyền và quay lại đúng filter.
- [ ] RW04.03 Chi tiết phiếu thu: header chứng từ, số tổng, căn cứ, liên kết và lịch sử chỉ đọc.
- [ ] RW04.04 Kế hoạch nhập: tạo/sửa → kiểm tra → gửi/hủy, sao chép/đóng phần còn thiếu theo quyền; error/dirty/pending/stale và giá null đúng.
- [ ] RW04.05 Duyệt kiểm kê: bằng chứng/số chênh lệch → duyệt/trả/hủy → đọc kết quả; không nhập số cân trên web.

### RW05. Danh mục và quản trị
- [ ] RW05.01 Viết lại sản phẩm, khách hàng, nhà cung cấp, lý do; index/show/form và trạng thái/duplicate/ảnh.
- [ ] RW05.02 Viết lại tạo/sửa/quản lý trạng thái sạp, người dùng, vai trò và phân công: staff/leader đúng một sạp, admin quản lý toàn hệ thống; backend/API kiểm ràng buộc và chuyển dữ liệu, UI dùng lựa chọn đơn cho nhân viên, revoke phiên khi đổi sạp. Sạp mới đi vào phân quyền/filter/báo cáo/kỳ động, không hardcode bốn sạp hoặc tự bỏ qua tồn đầu/READY. Không coi quan hệ nhiều-nhiều hiện hành là đã đạt yêu cầu mới.
- [ ] RW05.03 Kiểm hết route create/edit/show dùng chung view, readonly/disabled và tài khoản giới hạn; dọn consumer UI cũ của nhóm.

### RW06. Kho và kiểm kê; lưu mục điều chuyển ngoài phạm vi mới
- [ ] RW06.01 Viết lại trang đọc tồn/tồn toàn chợ/lô/lịch sử và chứng từ HOLD/hao hụt; tồn đầu giữ form quản lý create/edit/save/post. Thêm luồng admin điều chỉnh tồn độc lập có chứng từ, before/delta/after, lý do/ghi chú và audit sau khi backend/ACL/source mới đạt; không dùng adjustment kiểm kê để giả định đã hỗ trợ. Tồn chính gộp theo sản phẩm/sạp, chi tiết giữ lô và SELLABLE/HOLD; TRANSIT cũ nếu có chỉ audit/đối chiếu theo phương án riêng, không phát sinh mới hoặc tự bỏ số; ghi nhận HOLD/hao hụt thực tế vẫn thuộc Flutter/API.
- [ ] RW06.02 Viết lại danh sách/chi tiết/duyệt kiểm kê và ảnh private; giữ begin/save/submit/counting trên Flutter.
- [ ] RW06.03 Lịch sử — điều chuyển/chênh lệch/trả nguồn đã loại khỏi phạm vi mới. Giữ ID/trạng thái baseline, không viết lại menu/màn/pilot/QA luồng điều chuyển theo B09/B10. Việc đọc/audit lịch sử nếu cần phải có contract và phương án chuyển tiếp riêng, không phục hồi lệnh ghi.
- [ ] RW06.04 Lịch sử — bù hai đầu và đóng phần trả điều chuyển đã loại khỏi phạm vi mới, kể cả create/confirm/apply/resolve/cancel của Admin. Không chuyển luồng này sang Flutter/API hoặc tick/xóa mục để tính lại tiến độ; mọi entry point ghi cũ phải được audit/lập kế hoạch từ chối, giữ dữ liệu lịch sử.

### RW07. Nhập hàng, đơn hàng và giá
- [ ] RW07.01 Nhân rộng kế hoạch nhập từ pilot, danh sách/chi tiết/dòng hàng/lịch sử, sao chép và đóng phần còn thiếu; triển khai riêng ngoại lệ admin nhập kho trực tiếp theo phạm vi đã chốt, staff/leader vẫn bị chặn qua web và snapshot cũ. Cần backend/guard theo actor, không chỉ bỏ RequiresFieldApp hoặc đổi template.
- [ ] RW07.02 Viết luồng nhập kho admin và chi tiết chứng từ nhập/lô với sản phẩm, lượng, giá vốn, giá bán dự kiến; kiểm idempotency/ảnh/lịch sử và không ghi trùng khi Flutter nhận hoặc mất phản hồi. Đơn bán, phiếu trả, đảo/chỉnh giá chỉ đọc trên CRM; nhân viên có quyền tại sạp bán gốc chọn sản phẩm/kg toàn bộ hoặc một phần và xác nhận trả/tài chính trên Flutter, không chờ Admin thường lệ. Ghi luồng mới chờ kiểm chứng, không thêm nút POS/nhận trả/chi hoàn trên CRM.
- [ ] RW07.03 Viết lại giá vốn/giá bán dự kiến từng sản phẩm trong lần nhập/lô và lịch sử sửa; phân biệt null/0, không dùng giá chung cả phiếu hoặc ghi đè đơn đã chốt. Kiểm alias/quyền giá vốn và dọn UI cũ của nhóm.

### RW08. Tiền, công nợ, kỳ/ca và chuyển sổ
- [ ] RW08.01 Viết lại tài khoản công nợ, nợ đầu, phiếu thu và liên kết chứng từ; thu nợ trực tiếp vẫn bị chặn.
- [ ] RW08.02 Viết lại hồ sơ sửa thu/sửa sai quản lý theo quyền và trang đọc lịch sử tài chính trả-đảo, giảm nợ/nghĩa vụ/chi hoàn. Trả tại sạp do nhân viên có quyền xác nhận ngay trên Flutter, không duyệt Admin thường lệ; intent/chi thực tế vẫn Flutter. Giữ proof/quantity/version/idempotency/nợ/quỹ, không thêm nút duyệt trả/chi hoặc POS trên CRM. Giữ F/C nhân viên xác nhận có căn cứ theo chính sách hiện có; không tự áp ưu tiên cấn nợ/chia tỷ lệ. Pending legacy phải audit, không tự duyệt/chi.
- [ ] RW08.03 Viết lại trang đọc quỹ/nguồn tiền; kiểm đếm chỉ approve/return, bàn giao line chỉ resolve, nộp tiền confirm/cancel đúng ACL người nhận/người xác minh theo mục 5. Nhập thực đếm/lập-gửi-giao/nhận tiền tại sạp vẫn trên Flutter/API; kiểm từng decision cùng pending/stale/idempotency.
- [ ] RW08.04 Viết lại quản lý kỳ, xem ca/báo cáo chốt, chuẩn bị/freeze/activate chuyển sổ; mở/chốt ca vẫn bị chặn; dọn UI cũ của nhóm.

### RW09. Báo cáo, export và nhật ký
- [ ] RW09.01 Đối chiếu 6 biến thể hoạt động và 6 báo cáo tiền/công nợ của baseline lịch sử, phân loại phần còn áp dụng theo sạp độc lập trước khi viết lại; không dùng tổng 12 cũ để phục hồi báo cáo/KPI điều chuyển. Kiểm từng `{kind}` còn áp dụng và cách đối chiếu lịch sử riêng.
- [ ] RW09.02 Hoàn thiện dashboard theo read model đã có, deep link/filter/mốc dữ liệu và biểu đồ có bảng dữ liệu tương đương.
- [ ] RW09.03 Kiểm export/private download/alias/nhật ký, scope và snapshot số liệu; dọn UI cũ của nhóm.

### RW10. Hệ thống và xác thực
- [ ] RW10.01 Viết lại inbox/detail/preferences; giữ unread, poll, permission và xác nhận giao dịch độc lập thông báo.
- [ ] RW10.02 Viết lại profile/security/appearance và auth đang bật; giữ copy cấp quyền, validation và flow xác thực.
- [ ] RW10.03 Viết lại 403/404/500/503, logout/session-expired; trang lỗi có fallback tự chứa, không phụ thuộc DB/Vite; phân loại view auth tắt.

### RW11. Nghiệm thu và thu hồi giao diện cũ
- [ ] RW11.01 Đạt matrix toàn bộ route/variant/view/state, native review 4 vai trò, theme, desktop/tablet/mobile và keyboard/zoom.
- [ ] RW11.02 Đạt hồi quy nghiệp vụ/API/office-channel, build/Pint/PHPStan và hiệu năng trên cùng fixture; ghi rõ mọi phần chưa kiểm.
- [ ] RW11.03 Chuyển mặc định toàn CRM, kiểm rollback/release refresh; xóa asset/component cũ hết consumer và map rollout tạm khi an toàn.
- [ ] RW11.04 Cập nhật hướng dẫn/ảnh/bàn giao/checklist, bằng chứng và Git; rà không còn route hoạt động hiển thị UI cũ.

**Kết thúc baseline lịch sử.** Các dấu `[x]` phía trên không nghiệm thu Vue hoặc quy tắc tài chính mới. Chỉ dẫn F/C thủ công hay không ưu tiên cấn nợ trong baseline đã bị thay bởi C = min(R, D), F = R − C; giữ Flutter tại sạp không chờ Admin thường lệ theo quyết định hiện hành. Không đổi tick hoặc coi test cũ là bằng chứng đã triển khai quy tắc mới.

## 7. Phân công bao phủ source

[inventory source cũ](docs/crm-ui-rebuild/inventory.json) là đầu vào audit, không là danh sách file Vue được giao. Lập lại phạm vi cho từng họ màn và hợp đồng Laravel theo lộ trình mục 6; tránh dựng toàn bộ route cũ rồi mới loại nghiệp vụ. Thành phần dùng chung do một người tích hợp sau khi thống nhất contract; các gói module có file sở hữu rõ ràng và không tự thay shell/token/API ngoài phạm vi phối hợp.

| Phạm vi mới | Nguồn cũ để tra nghiệp vụ | Đầu ra cần lập lại |
|---|---|---|
| Shell/auth/phân quyền | Layout/navigation/identity/auth và route/middleware | Quyền server, điều hướng Vue, xử lý phiên và tài khoản giới hạn |
| Danh mục/sạp/nhân viên | Catalog/identity và model/action tương ứng | Màn quản lý; nhân viên một sạp; constraint phía Laravel |
| Kho/nhập/giá | Stock/lots/opening/counts/purchasing/lot costs | Read model tồn gộp; form Admin nhập/điều chỉnh và lịch sử giá theo dòng/lô |
| Khách sỉ/công nợ/tài chính | Accounts/payment receipts/reports/periods và ledger | Màn tra cứu/quản lý còn áp dụng, đối chiếu nợ và quyền giá/tài liệu |
| Báo cáo/hệ thống | Dashboard/reports/audit/notifications/settings/errors | Dữ liệu thật, filter/export/private file, lỗi/notification đúng contract |
| Trả/hoàn và lịch sử khách | Returns/refund/receivables/cash/report và action liên quan | Read model CRM theo cấn nợ trước, đối chiếu R/C/F và thực chi; Flutter ghi tại sạp; audit chính sách cũ và contract/trạng thái mới |
| Ngoài phạm vi | Transfers và action liên quan | Không phát sinh điều chuyển mới; giữ lịch sử và audit riêng |

## 8. Gate chất lượng

### G-Design, trước khi nhân rộng pilot

Có review thiết kế Vue mới cho cấu trúc điều hướng, bảng dữ liệu, hồ sơ/chứng từ và form quản lý với fixture đúng nghiệp vụ. Thể hiện full/loading/empty/error, quyền, validation, pending/stale nếu có. Ở laptop thấy rõ tiêu đề, filter và dữ liệu chính; không đưa quy trình tác nghiệp tại sạp lên header. Ghi quyết định được duyệt và phần còn mở; prototype/ảnh đẹp không thay kiểm nghiệp vụ hoặc xác nhận khách hàng.

### G-Workflow, cho mỗi gói Vue và Laravel

Kiểm UI Vue và API Laravel cùng nghiệp vụ nhưng ghi bằng chứng riêng: client trình bày/hành vi, server phân quyền/validation/transaction và dữ liệu. Kiểm tài khoản giới hạn, URL trực tiếp, thay actor/site/payload, request cũ/replay/stale theo contract; không tạo ledger hoặc giao dịch ngoài quyền. Kiểm cả entry point legacy còn hoạt động, không chỉ nút mới.

Phải chứng minh Admin nhập trực tiếp không nhận trùng với client khác; giá từng dòng/lô đúng; điều chỉnh 200→180 có chứng từ −20, phân bổ/lịch sử/lý do/ghi chú và kết quả đối chiếu. Nhập/điều chỉnh không tự tạo doanh thu hoặc dòng tiền. Tồn hai lô 100+100 hiện 200 trên một dòng, cả khi lô vượt một trang; khác sạp không gộp, scope/filter/as-of/decimal đúng.

A hết tồn không lấy hàng B để bán. Mọi lệnh ghi điều chuyển/trả nguồn/bù/close/apply bị loại phải bị từ chối ở các entry point còn tồn tại; giữ dữ liệu lịch sử và audit theo phương án riêng.

Trả/hoàn cần test mới cho trả riêng Su su R = 200.000đ: D = 300.000đ → C = 200.000đ/F = 0đ/nợ sau 100.000đ; D = 150.000đ → C = 150.000đ/F = 50.000đ/nợ sau 0đ; D = 0 → hoàn tiền mặt 200.000đ. Kiểm D = R, lượng trả lũy kế, đơn đã trả đủ nhưng khách còn nợ khác cùng sạp, nợ khác sạp, D thiếu/chưa xác minh, thu nợ/trả đồng thời, stale/replay/unknown và actual payout. Server khóa/kiểm phiên bản và không cho đổi tay C/F; CRM hiển thị đúng snapshot đã ghi, liên kết đơn/phiếu trả/sổ nợ/từng phiếu chi, filter/quyền và báo cáo không tính trùng. F phải hoàn khác đã chi; thiếu quỹ/chưa giao tiền/mất phản hồi không được ghi đã hoàn. Browser CRM không có nhận trả, chi tiền hoặc duyệt thường lệ; Flutter/API có bằng chứng riêng tại sạp. Tên trạng thái và chi tiết contract còn cần thiết kế, không dùng test Admin/manual F/C cũ hoặc tự xử lý pending để đóng gate.

### G-UI và accessibility

Kiểm browser native cho Vue: keyboard/focus, nhãn control/icon, drawer/dialog theo component thực chọn, zoom 200%, tiếng Việt dài/số lớn, reduced-motion, responsive và bảng nhiều cột. Kiểm tương phản, lỗi biểu mẫu có liên kết field, trạng thái tải thông báo phù hợp, dấu hiệu không chỉ dựa vào màu. Mục tiêu WCAG 2.2 AA cần bằng chứng; dùng thư viện UI không tự chứng minh đạt.

Chọn viewport theo nhiệm vụ thực tế: laptop/desktop cho công việc chính, tablet/mobile cho tra cứu; kiểm overflow ở màn nhỏ và rộng. Sáng/xanh trầm, dark/system, font, density và breakpoint cuối cùng còn chờ review Vue, không tuyên bố ma trận theme cũ là đã chốt mới.

### G-Release và bảo mật

Sau khi chốt toolchain, chạy build/lint/typecheck/test phù hợp Vue; kiểm Laravel bằng test nghiệp vụ/API, static analysis/format và các lệnh chuẩn repository. Kiểm auth, quyền, CSRF/CORS/session hoặc token theo kiến trúc thực chọn; private file/export, không lộ giá vốn/dữ liệu khách cho tài khoản ngoài quyền. Đo hiệu năng trên cùng fixture và thiết bị: requests, payload, bundle, query, thời gian điều hướng và layout shift; đặt ngân sách từ baseline mới, không bịa số PASS.

Có mapping chuyển đổi, smoke test, rollback và cách xử lý phiên/cache/deploy được review. Các Dusk/Livewire office test cũ chỉ dùng ở phần còn áp dụng để đối chiếu và bảo vệ chuyển tiếp, không đủ nghiệm thu Vue hoặc Flutter. Chỉ xóa source/asset cũ sau khi xác minh hết consumer, có phương án rollback và hạng mục được giao rõ. Browser test phải dùng sandbox theo [hướng dẫn cách ly](scripts/browser-isolated.md), không chạm database ứng dụng nguồn.

## 9. Quy trình giao việc và lưu mốc

Mỗi gói ghi rõ phạm vi đã được chốt, ID RW lịch sử liên quan, quyết định kiến trúc/design hiện hành, file sở hữu, contract client/API, ca kiểm, bằng chứng và điều kiện xong. Không tiếp tục code Livewire đang dở theo dependency cũ. Gói trả/hoàn bám quy tắc cấn nợ trước từ Laravel, read history CRM và tác nghiệp Flutter; chốt contract/trạng thái/ngoại lệ chi tiết trước code, không giao form nhập tay C/F hoặc CRM chi hộ sạp.

Khi triển khai sau này: kiểm tra phù hợp → cập nhật checklist/progress/evidence theo baseline đã được chấp thuận → xác định database nguồn có thay đổi → commit/push và xác minh remote theo [Agent.md](Agent.md). Chỉ backup SQL khi database nguồn thực sự đổi; tài liệu hoặc source chưa chạy trên nguồn không làm phát sinh backup. Không đóng RW chỉ vì cập nhật kiến trúc hoặc đổi công nghệ trong tài liệu.

**Điểm tiếp tục:** chốt các quyết định ở mục 4.2, lập matrix client/API và review thiết kế Vue mới trước foundation/pilot, gồm lịch sử trả/cấn nợ/thực chi theo quyết định KH. Chưa xác nhận lịch triển khai, mẫu số tiến độ mới hoặc giao diện cuối cùng; giữ nguyên source dở và lịch sử checklist. Quy tắc trả/hoàn đã chốt không có nghĩa contract hoặc runtime đã hoàn thành.

## 10. Nguồn tham chiếu

- [Kiến trúc Laravel–Vue.js–Flutter](docs/architecture-laravel-vue-flutter.md), [plan kỹ thuật](PLAN_KY_THUAT_CRM_FLUTTER.md), [phạm vi Admin](docs/crm-admin-scope.md), [ma trận CRM/Flutter](docs/crm-office-workflow.md).
- [Sạp độc lập](docs/crm-independent-sites.md) và [trả/hoàn ưu tiên cấn nợ](docs/crm-counter-returns.md).
- [DESIGN.md](DESIGN.md), [brief Vue](docs/crm-ui-rebuild/design-brief.md), [prototype lịch sử](docs/crm-ui-rebuild/prototypes/README.md) và [concept lịch sử](docs/crm-ui-rebuild/concepts/20261204/README.md).
- [Bản plan Livewire/Blade/Flux ở revision trước](https://github.com/phamtuyennasani/MarketCRM/blob/19b8b53968bff2550ae651ba2595aff7cda4d4de/PLAN_VIET_LAI_GIAO_DIEN_CRM.md): chỉ dùng tra manifest, nguồn và các quyết định lịch sử; không là lựa chọn stack hiện hành.
