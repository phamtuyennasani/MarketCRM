# Kế hoạch viết lại toàn bộ giao diện CRM văn phòng

Phiên bản 1.0, ngày 04/12/2026. Căn cứ source `c1e98e1ded3b4839b057d9f5f1318d0ea554c5bf`.

**Trạng thái: dừng triển khai UI theo ưu tiên hiện tại, đang rà soát phạm vi CRM là nơi quản lý.** Giữ baseline lịch sử **13/46** của phạm vi cũ: DESIGN.md, foundation và pilot tồn kho đã có bằng chứng sandbox; UI đang làm dở chưa được nghiệm thu hoặc chuyển mặc định toàn CRM. Không tiếp tục các module UI trong lượt rà soát này. Người dùng đã chọn hướng **sáng, tinh gọn, xanh trầm**; lựa chọn đó không đồng nghĩa đã duyệt mọi đề xuất chi tiết trong bản rà soát. Đây là kế hoạch xây dựng lại kiến trúc trình bày, cấu trúc màn hình và hệ component. Kết quả 45/45 UI00–UI16 ở [plan cũ](PLAN_REFACTOR_GIAO_DIEN_CRM.md) là lịch sử, không tính là tiến độ đợt này.

**Checkpoint thiết kế trước lượt rà soát:** [3 concept](docs/crm-ui-rebuild/concepts/20261204/README.md) đã được phát triển thành [5 prototype đầy đủ state/breakpoint](docs/crm-ui-rebuild/prototypes/README.md), review nội bộ và ghi [DESIGN.md](DESIGN.md) làm mốc kỹ thuật. Concept/prototype vẫn là fixture, không thay bằng chứng nghiệp vụ runtime hoặc được dùng để khẳng định người dùng đã duyệt toàn bộ giao diện.

Tài liệu đi cùng: [đặc tả thiết kế đề xuất](docs/crm-ui-rebuild/design-brief.md), [inventory source và phân công](docs/crm-ui-rebuild/inventory.json), [bằng chứng lập kế hoạch](docs/evidence/CRM-ui-rebuild-plan-20261204.md). Giữ ID/trạng thái checklist RW bên dưới cùng **B 210/278, RW 13/46, Flutter 0/68 làm baseline lịch sử của phạm vi cũ**, không là tiến độ hoặc mẫu số phạm vi mới; chưa tự tính tổng thay thế. Mục điều chuyển đã bỏ vẫn lưu ID/tick để truy vết, không tạo yêu cầu phải triển khai hoặc mở lại tính năng.

## 1. Kết quả cần bàn giao

Một Admin CRM để quản lý toàn bộ sạp, sản phẩm, NCC và nhân viên; thống kê sản phẩm/đơn hàng/dòng tiền; quản lý khách sỉ và lịch sử ghi/trả nợ; nhập kho trực tiếp cùng giá vốn/giá bán dự kiến từng sản phẩm trong lô; điều chỉnh tồn có lịch sử và ghi chú. Nhân viên và trưởng sạp mỗi người đúng một sạp tác nghiệp; bán hàng và vận hành tại sạp qua Flutter/API. [Phạm vi Admin đã chốt](docs/crm-admin-scope.md) và [ma trận phân luồng](docs/crm-office-workflow.md) là chuẩn cho bản kế hoạch này.

**Sạp độc lập, quyết định mới nhất:** theo [phạm vi bỏ điều chuyển hàng giữa sạp](docs/crm-independent-sites.md), mỗi sạp nhập/lô/tồn/bán riêng; danh mục sản phẩm/NCC/khách sỉ vẫn dùng chung. Không có điều chuyển, xuất/nhận chuyển, trả nguồn, bù hai đầu hoặc TRANSIT trong triển khai tiếp theo của CRM, Flutter/API hay tác vụ nền; bỏ cả Admin close/apply/cancel. App mỗi nhân viên một sạp, FIFO không lấy tồn sạp khác. Không dùng điều chỉnh tăng/giảm hai sạp, đổi sạp lô/chứng từ hoặc phiếu nhập giả để lách. Nhập NCC, khách trả tại sạp bán và bàn giao tiền vẫn giữ đúng quyền/kênh.

**Trả hàng tại sạp, quyết định mới nhất:** theo [phạm vi trả tại sạp](docs/crm-counter-returns.md), nhân viên có quyền dùng Flutter tại sạp bán gốc, chọn sản phẩm/kg toàn bộ hoặc một phần và xác nhận nhận trả/tài chính/giảm nợ/hoàn tiền ngay, không chờ Admin duyệt thường lệ. CRM chỉ xem lịch sử/audit và hồ sơ sửa sai quản lý; không thêm hàng chờ/nút duyệt trả thông thường, POS hoặc chi hoàn. Giữ proof/quantity/version/idempotency/sạp gốc/nợ/quỹ/ca/cutoff; giữ chính sách F/C xác nhận thủ công có căn cứ/hạn mức hiện có, chỉ đổi actor sang nhân viên có quyền tại sạp; không tự ưu tiên cấn nợ, chia tỷ lệ sản phẩm hoặc phân bổ thu vào đơn cũ. Đề xuất tự động khác chưa áp dụng, không là điều kiện chờ đổi kênh. Pending legacy phải audit/phương án riêng, không tự duyệt/chi. Sửa sai quản lý sau giao dịch và hoàn dư do sửa phiếu thu là luồng riêng, giữ phê duyệt đúng quyền; bỏ gate trả hàng thường lệ không bỏ các phê duyệt đó.

Biểu mẫu quản lý vẫn thuộc CRM khi ma trận cho phép: admin nhập kho trực tiếp và điều chỉnh tồn độc lập; tồn đầu/nợ đầu, kế hoạch nhập, giá nhập, kỳ/chuyển sổ, duyệt kiểm kê, sửa sai tài chính quản lý và nộp tiền confirm/cancel đúng ACL; không gồm duyệt trả/hoàn thường lệ. Phân loại theo actor/quyền/sạp và từng route/decision/public method, không chặn blanket lệnh nhận kho của admin; cũng không mở POS hoặc form nhận/điều chỉnh web cho staff/leader chỉ vì dùng chung class.

**Thay đổi nghiệp vụ chờ triển khai:** checkpoint 13/46 chưa chứng minh một nhân viên một sạp, admin nhập kho trực tiếp hoặc admin điều chỉnh tồn độc lập. Source đang có quan hệ phân công nhiều-nhiều, guard nhận hàng chặn web và adjustment gắn phiên kiểm kê/chốt ca. Cần hoàn thiện backend/ACL/schema/API và bằng chứng theo [tiêu chí Admin](docs/crm-admin-scope.md) trước khi nghiệm thu UI tương ứng; lượt này chỉ sửa kế hoạch, không mở rollout hoặc tick thêm. Khi chuyển phân công cần giữ quyền admin toàn hệ thống và thu hồi phiên cũ; khi điều chỉnh tồn cần chứng từ, số trước/chênh/sau, actor/thời gian, lý do/ghi chú bắt buộc, ledger/audit và liên kết báo cáo. Không coi đây là thay markup thuần túy hoặc sửa trực tiếp số dư.

Bốn sạp là phạm vi/dữ liệu ban đầu, không phải giới hạn của giao diện. Admin tạo/quản lý thêm sạp; lựa chọn phân công, bộ lọc, thống kê/báo cáo và kỳ lấy dữ liệu động theo quyền/trạng thái. Sạp mới phải qua quy trình tồn đầu/READY phù hợp trước vận hành, không tự ghi sổ tồn đầu, mở/chốt ca hoặc chuyển READY chỉ để hoàn thành form tạo sạp.

Ledger/chứng từ/TRANSIT điều chuyển cũ nếu có phải được giữ để audit và lập phương án chuyển tiếp riêng trước rollout; không xóa, đưa về 0, tự nhận/đóng/bù hoặc bỏ số cũ khỏi đối chiếu. Contract đọc lịch sử phải chốt riêng theo quyền, không mở lại luồng ghi. Đây là thay đổi kế hoạch, chưa xác nhận dữ liệu thực tế hoặc guard/runtime đã đáp ứng.

Phần cần viết mới gồm khung ứng dụng; cấu trúc điều hướng; layout của từng nhóm màn hình; bộ bảng, filter, biểu mẫu, chứng từ và phê duyệt; các trạng thái tải/lỗi/rỗng; dashboard, báo cáo, tài khoản, xác thực và trang lỗi. Kết quả phải thể hiện ngay trong markup/component và cách hoàn thành công việc, không chỉ trong stylesheet.

Giữ các bất biến nghiệp vụ đã kiểm chứng của phần còn áp dụng: Policy, scope một sạp, ledger, idempotency, số và trạng thái chứng từ. Route/action/API điều chuyển cũ phải được audit, lên kế hoạch chặn ghi và xử lý lịch sử; không coi parity route/behavior cũ là lý do phục hồi điều chuyển. Giữ stack Laravel 13, Livewire 4, Blade, Flux 2, Tailwind 4 đã có trong repository. Việc tạo component/template mới trên stack này là một lần viết lại frontend đầy đủ; không phụ thuộc việc chuyển sang SPA.

### Tiêu chí phân biệt với đợt đổi CSS

| Đầu ra bắt buộc | Bằng chứng hoàn thành |
|---|---|
| Shell và điều hướng mới | Component tree mới, nhóm menu theo nhiệm vụ, dùng được bằng bàn phím |
| Bố cục mới của từng họ màn | Màn danh sách, chứng từ, form quản lý, phê duyệt, báo cáo có cấu trúc riêng |
| Component có hợp đồng | Slot/attribute/event/state được ghi rõ và dùng thật ở nhiều module |
| Luồng làm việc rõ | Tìm → lọc → xem → quyết định → đọc kết quả được kiểm bằng tương tác trình duyệt |
| Bao phủ toàn bộ CRM | Mỗi route, biến thể, view/partial được phân loại migrated/retained/blocked/unused hoặc historical-excluded có căn cứ; route điều chuyển không là màn bắt buộc viết lại |
| Thu hồi lớp UI cũ | Không còn màn cũ hoạt động lẫn trong UI mới; asset/component bỏ dùng được dọn sau kiểm chứng |

## 2. Audit và baseline

### Baseline đã kiểm tra từ source tại revision nêu đầu tài liệu

- `backend/resources/views/layouts/app.blade.php` dùng `layouts/app/sidebar.blade.php`; navigation hiện có hơn 30 đích trong 11 nhóm nghiệp vụ cùng Workspace/Account. Shell mới cần thiết kế lại phân cấp, không giữ nguyên một menu dài rồi thay màu.
- `backend/resources/css/crm.css` và `app.css` đang áp nhiều selector chung lên Flux/native control. `components/crm/table.blade.php` chỉ là wrapper. Cần chuyển sang component với cấu trúc và trạng thái rõ, tránh thêm một lớp ghi đè nữa.
- Dashboard có dữ liệu tổng, chart, filter, mốc dữ liệu và phân quyền giá vốn. Cần tổ chức lại thứ tự thông tin và mật độ, bảo toàn cách tính/null/âm và scope.
- Một số copy còn ngữ cảnh cũ, như “Chưa có điểm bán và kỳ ca được chọn” ở `dashboard.blade.php`. Đợt mới cần kiểm tra lại toàn bộ ngôn ngữ theo vai trò văn phòng.
- Source hiện có **160 Blade, trong đó 103 thuộc `livewire/`**. Inventory router lịch sử có **147 GET web: 137 mẫu UI, 8 resource, 1 JSON hỗ trợ, 1 redirect**. Các file đăng ký route/Fortify không đổi so với revision của inventory; dùng lại metadata và ghi rõ nguồn gốc trong inventory mới.

**137 mẫu UI không phải 137 màn văn phòng đang hoạt động.** Có alias, form dùng chung, `{kind}`/`{decision}`, feature auth tắt và URL tác nghiệp trả 403. Inventory mới đã phân công toàn bộ 147 mục ở mức source; RW00 phải mở rộng theo biến thể, quyền, mode và trạng thái trước khi nghiệm thu.

Ảnh ở `docs/evidence/assets/crm-aggregate-filters-20261204/` và `crm-ui-final-review-native-20261204/` chỉ là tham chiếu lịch sử. Một số ảnh còn menu tác nghiệp trước khi sửa phân luồng. Không coi chúng là ảnh chụp giao diện hiện hành hay bằng chứng UI mới đã chạy.

### Baseline cần làm đầu tiên khi triển khai

Chụp lại CRM **sau phân luồng văn phòng** bằng database/browser sandbox, theo manager, leader, staff và tài khoản giới hạn quyền. Ghi revision, route, fixture, feature flag, theme, viewport và trạng thái cho từng ảnh. Có baseline loading/full/empty/error và pending/stale ở nơi áp dụng; không tạo dữ liệu trên nguồn để lấy ảnh.

`scripts/ui/check-bindings.py` và evidence hiệu năng UI16 đang dựa vào baseline trước phân luồng. Tạo baseline có phiên bản mới; giữ lịch sử và các kiểm tra nghiệp vụ. Không phục hồi `/crm/sales/create` thành HTTP 200 để khớp ảnh hoặc test cũ.

## 3. Định hướng thiết kế

**Thiết kế đọc theo brief:** ứng dụng quản lý B2B cho người dùng văn phòng, ngôn ngữ hình ảnh sáng, điềm tĩnh, chính xác; lấy bảng chứng từ và hàng chờ duyệt làm trọng tâm.

Áp dụng **Hallmark v2 ở scope app**: token có ngữ nghĩa, một điểm nhấn thương hiệu, phân cấp chữ rõ, bảng ưu tiên hơn card, state đầy đủ, focus rõ và chuyển động chỉ phục vụ phản hồi. Dùng audit source của `redesign-existing-projects`; yêu cầu viết lại frontend của người dùng được ưu tiên hơn hướng nâng cấp từng chi tiết của skill đó. `design-taste-frontend` đã được đối chiếu nhưng tự giới hạn ngoài dashboard/data table, vì vậy không lấy quy tắc landing page của nó làm chuẩn nghiệm thu CRM.

Đã xem ba hướng Hallmark Dusk/Coral/Sport. Đề xuất lấy sự tiết chế, nền giấy sáng và tiếng nói giản dị của Coral làm tham chiếu chất liệu; dùng **xanh trầm hiện có của MarketCRM**, typography phù hợp tiếng Việt và cấu trúc ứng dụng riêng. Đây là hệ thiết kế MarketCRM dựa trên Hallmark, không tuyên bố là bản triển khai nguyên theme Coral hoặc Carbon/Fluent.

Các giá trị hình ảnh, kích thước, năm màn mẫu và state được mô tả trong [design brief](docs/crm-ui-rebuild/design-brief.md). Định hướng người dùng chọn đã chốt; pixel/token cuối sẽ được kiểm chứng trên màn mẫu trước khi nhân rộng.

### Cấu trúc điều hướng đề xuất

| Nhóm chính | Đích hiện có được tổ chức lại |
|---|---|
| Tổng quan | Dashboard; liên kết tới các hàng chờ xử lý được cấp quyền |
| Kho | Tồn/lô/lịch sử từng sạp và tổng trong quyền, admin điều chỉnh tồn có chứng từ; HOLD/hao hụt tại sạp chỉ đọc, kiểm kê; không menu điều chuyển/trả nguồn/bù |
| Đơn hàng và nhập hàng | Admin nhập kho trực tiếp, giá vốn/giá bán dự kiến từng sản phẩm trong lô; kế hoạch/chứng từ nhập; đơn bán và phiếu trả/đảo/chỉnh giá chỉ đọc |
| Tiền và công nợ | Công nợ/nợ đầu, phiếu thu, sửa sai quản lý; lịch sử tài chính trả/đảo và đã-chưa hoàn chỉ đọc, không chờ Admin duyệt trả thường lệ; quỹ/kiểm đếm/bàn giao/nộp tiền |
| Báo cáo | Hoạt động, tiền và công nợ, giá nhập/lịch sử giá, export đúng quyền |
| Danh mục | Sản phẩm, khách hàng, nhà cung cấp, lý do |
| Quản trị | Điểm, người dùng, vai trò/phân công, kỳ/ca, chuyển sổ, nhật ký |

Hộp thư và tài khoản nằm ở vị trí utility ổn định. Nhóm có thể mở/thu, đánh dấu đúng trang con; không quá hai cấp. Chỉ hiện đích có quyền và nhóm còn ít nhất một đích. Bộ chọn sạp vẫn nằm trong filter trang hoặc form quản lý, không quay lại header/sidebar. Không thêm menu tác nghiệp Flutter.

Dashboard “Cần xử lý” ban đầu tổng hợp **liên kết** tới các hàng chờ hiện có theo quyền. Count và dữ liệu tổng hợp liên module chỉ hiển thị khi có read query được định nghĩa và kiểm chứng; không dựng số đếm giả hay ngầm bổ sung một hệ công việc mới. Tìm nhanh giai đoạn đầu chỉ tìm menu đã được cấp quyền; tìm chứng từ toàn hệ thống là phạm vi riêng nếu sau này cần.

## 4. Kiến trúc frontend và kế hoạch file

### 4.1 Ranh giới trách nhiệm

```text
Route hiện có + middleware + Livewire class
    → Policy / query / action hiện có
    → resolver chọn presentation theo module phía server
    → template văn phòng mới
    → component trình bày + Flux primitive
    → một bundle office, một hệ token
```

Livewire tiếp tục làm chủ dữ liệu và lệnh. Blade component làm chủ ngữ nghĩa HTML, bố cục, slot, trạng thái nhìn thấy và accessibility. Component bảng không tự tạo một query engine; drawer/dialog không tự giữ bản sao số tiền hoặc payload giao dịch. Flux primitive đã cài được dùng ở cấp thấp khi phù hợp; component chưa có trong package/license cần xác minh trước, không mặc định dùng Flux Pro.

### 4.2 Manifest lập ban đầu, đối chiếu triển khai theo checkpoint RW

Manifest mô tả đầu ra dự kiến, không phải danh sách file hiện chưa tồn tại. Một phần đã được tạo trong baseline lịch sử 13/46 của phạm vi cũ; các phần UI đang làm dở chưa được nghiệm thu. Giữ bằng chứng và trạng thái từng mục RW, không suy hoàn tất từ sự tồn tại của file.

| Hành động | File/phạm vi | Mục đích |
|---|---|---|
| Tạo | `DESIGN.md` tại RW01 | Mốc thiết kế đã có ở checkpoint RW01; không thay nghiệm thu từng luồng hoặc duyệt toàn bộ UI |
| Tạo | `backend/resources/views/layouts/office.blade.php` | Shell desktop/tablet/mobile hoàn toàn mới |
| Tạo | `backend/resources/views/components/office/shell/*.blade.php` | Navigation, brand, utility, account, mobile drawer |
| Tạo | `backend/resources/views/components/office/*.blade.php` | Bộ component trong design brief, có contract và gallery |
| Tạo | `backend/resources/views/livewire/office/<module>/*.blade.php` | Template mới đầy đủ theo họ màn, không bọc view cũ bằng CSS |
| Tạo | `backend/resources/css/office.css`, `office/{tokens,base,shell,components,pages}.css` | Token/theme và style theo component |
| Tạo | `backend/resources/js/office.js` | Entry gọi các adapter tương thích, không nạp Livewire/Alpine hai lần |
| Tạo | `backend/config/crm_ui.php`, `backend/app/Support/Crm/Presentation.php` | Map rollout theo module và resolver view/layout server-side; tên file là đề xuất |
| Sửa | `backend/vite.config.js`, `resources/views/partials/head.blade.php` | Chọn đúng bundle; tách font/favicon/head chung khỏi theme cũ |
| Sửa | Livewire `render()`/layout của các module được chuyển | Chọn template mới, giữ query/action/quyền trừ thay đổi được ghi riêng |
| Bổ sung tại RW04.02 | `InventoryQuery` hoặc read query mới và component tồn/chi tiết sản phẩm tại sạp | Cộng lô theo `(site_id, product_id)` trước paginate; không đổi API lô/FIFO hoặc ghi lại ledger |
| Sửa có phối hợp | `navigation-feedback.js`, `money-input.js`, `components/crm/financial-command.blade.php` | Giữ hoặc chuyển tiếp contract DOM/event khi markup mới yêu cầu |
| Viết lại | `pages/auth/*`, `pages/settings/*`, `layouts/auth/*`, `errors/*` | Cùng hệ thiết kế; giữ flow xác thực và trang lỗi tự hoạt động |
| Thu hồi sau parity | View/CSS/component CRM cũ đã hết consumer | Dọn theo từng wave, có manifest và checkpoint rollback |

Không quyết định xóa một thư mục chỉ vì route chính đã chuyển. Kiểm tra include, slot, inheritance, dynamic view, alias, error renderer và test trước khi retire. Template chỉ thuộc tác nghiệp Flutter không cần vẽ POS mới; phân loại quarantined/unused và giữ guard/test. Riêng nguồn/form nhận kho phải audit lại ngoại lệ admin và luồng quản lý mới; không dùng nhãn field-only cũ làm căn cứ cấm admin nhập kho hoặc tự mở cả form cho staff/leader. Chỉ xóa source khi chắc không còn phụ thuộc.

### 4.3 Chạy song song để chuyển đổi

Giữ một bộ URL và route name chính thức. Cấu hình server chọn giao diện cũ/mới theo module; không tạo bản sao route `/v2` hoặc cho query string/client tự thay quyền. Ban đầu chỉ bật ở test/local. Auth/error có resolver riêng vì không luôn đi qua Livewire shell.

Mỗi request nạp một presentation bundle; không import đồng thời `crm.css` và `office.css` rồi chữa xung đột bằng specificity. Tách formatter/adapter dùng chung khỏi theme. Kiểm tra `wire:navigate` khi đi giữa module cũ/mới: đồng bộ head/assets hoặc dùng full navigation ở ranh giới trong giai đoạn chuyển; giữ focus và phản hồi pending.

Fallback đổi view không được bỏ qua `OfficeChannel`, Policy hoặc điều kiện trạng thái. Snapshot phát hành trước/sau rollout phải được kiểm tra; nếu cần release refresh thì hiện hướng dẫn tải lại, không cho thử lệnh với key mới. Chỉ gỡ map rollout khi tất cả module đã đạt và còn checkpoint Git dùng được.

## 5. Hợp đồng tương tác phải giữ

| Hợp đồng | Yêu cầu trong frontend mới |
|---|---|
| Kênh văn phòng | Kiểm actor/quyền/sạp và từng public method: admin nhận/điều chỉnh kho theo ngoại lệ; staff/leader bị từ chối trên web, kể cả URL và snapshot cũ; các lệnh POS vẫn field-only |
| Phân quyền | Kiểm ở server; dữ liệu không có quyền không được đưa vào HTML/snapshot rồi ẩn bằng CSS |
| Scope sạp | Admin mặc định tổng các sạp và chọn/khóa sạp tại form quản lý; filter không đổi sạp ghi ngầm. Staff/leader đúng một sạp tác nghiệp từ server, không chọn sạp khác; chuyển phân công làm mất hiệu lực phiên/quyền cũ |
| Số thập phân | Giữ chuỗi decimal, formatter, kg/tiền, paste/IME/caret và canonical sync của `money-input.js`; không chuyển sang JS float |
| Pending/chưa rõ kết quả | Khóa payload, giữ request key, chỉ tra/retry cùng yêu cầu; giữ guard chưa rõ đã chi của `financial-command`. PENDING_REVIEW trả hàng thường lệ là baseline cũ cần audit/chuyển tiếp, không tự duyệt/chi hoặc tái dựng hàng chờ Admin |
| Preview/stale | Hiển thị thay đổi và yêu cầu xem/xác nhận lại; không ghi bằng dữ liệu vừa tự refresh |
| URL và lịch sử | Lập danh sách filter/tab/sort/page cần share/back; phần chưa có `#[Url]` là enhancement riêng có validation/test; không đưa dữ liệu nhạy cảm hoặc draft giao dịch vào URL |
| Navigation | Giữ/adapt `data-crm-navigation`, selector Flux, pending marker, `#crm-main-content`, skip-link và focus sau điều hướng |
| Biểu mẫu | Chuyển tiếp `wire:*`, `name`, id, key, `dusk`/test hooks và error bag; không dựng hai form responsive cùng bind |
| Báo cáo | Phân biệt 0/null/chưa đủ dữ liệu, âm, chưa có giá vốn và mốc `as_of`/`cost_as_of`; aggregate/filter/export nhất quán |
| Private assets | Ảnh và export đi qua endpoint kiểm quyền; không copy chứng từ vào thư mục public để thiết kế |
| Auth | Không bật đăng ký công khai/2FA/verify-email/passkey feature đang tắt chỉ để có thêm giao diện |

Biến thể quan trọng: bổ sung admin nhập kho trực tiếp và điều chỉnh tồn độc lập có lý do/ghi chú/lịch sử, đang chờ backend/guard/luồng mới; tồn đầu giữ create/edit/save/post quản lý; kiểm kê giữ duyệt/trả/hủy; cash count chỉ duyệt/trả; handover line chỉ resolve; nộp tiền giữ confirm/cancel theo ACL người nhận/người xác minh hiện hành. `/crm/shifts/{shift}/cash-count` là trang đọc/chuyển tới hồ sơ có sẵn, không tạo kiểm đếm. Mỗi quyết định quản lý phải có trường hợp được phép và bị từ chối theo actor/quyền/sạp/trạng thái; snapshot cũ không mở lệnh admin cho staff/leader, các lệnh field-only tiếp tục 403 và không tạo giao dịch.

## 6. Lộ trình và checklist RW

Giữ **13/46 mục làm baseline lịch sử của phạm vi cũ**, không là tiến độ hoặc mẫu số mới trong lúc dừng triển khai và rà soát phạm vi; chưa tự tính mẫu số thay thế. Foundation và pilot tồn kho đã viết, kiểm trong sandbox; chưa chuyển mặc định toàn CRM, phần UI dở chưa nghiệm thu. RW00.03 có117ảnh baseline cùng10ảnh bổ sung loading/empty/error/pending/stale; RW00.04/05 giữ mở phần runtime matrix toàn route/variant/mode chưa đủ. Không thay mã hoặc tick trong lượt sửa kế hoạch này. Khi triển khai trở lại, chỉ tick khi có đầu ra cùng kiểm tra đúng phạm vi. Mỗi wave có nguồn vào, file, ca kiểm và bằng chứng; không tick vì đã đổi token hoặc route còn truy cập được.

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

Phụ thuộc khi triển khai trở lại: **RW00.01–.03 + RW01 + RW02.01 → RW03 và pilot RW04**. RW00.04/05 và RW02.02–.04 được hoàn thiện theo phạm vi pilot/component; phải có matrix và contract của phần đang làm trước khi đóng wave, không coi checkpoint shell/pilot là đã hoàn tất các mục còn mở. Chỉ nhân rộng RW05–RW10 khi pilot và contract dùng chung đã qua G-Design/G-Workflow; RW11 yêu cầu matrix toàn CRM và các mục RW00/RW02 còn lại hoàn tất. Shell/token/component chung do một người tích hợp; không để từng module tự định nghĩa hệ UI riêng. Lượt hiện tại chỉ rà soát kế hoạch, không tiếp tục code theo chuỗi này.

## 7. Phân công bao phủ source

| Wave | Route/view tiêu biểu | Phần cần chú ý |
|---|---|---|
| RW03 | `layouts/app*`, `components/crm/navigation`, user-menu, `partials/head` | Shell thực là sidebar, không nhầm file header phụ thành layout chính |
| RW05 | `crm.products/customers/suppliers/reasons.*`, `sites/users/roles`; `livewire/catalog/*`, `identity/*` | Các Index/Form/Show có kế thừa và share view |
| RW06 | `crm.stock/lots/opening/stock-counts/condition-changes/waste.*` | Điều chỉnh tồn admin có chứng từ; không nới proof kiểm kê. Route transfers/transfer-discrepancies/trả/bù cũ ngoài phạm vi mới, audit và contract lịch sử riêng; không rollout màn/lệnh điều chuyển |
| RW07 | `crm.purchase-plans/goods-receipts/sales/returns/sale-corrections/lot-costs.*`, `crm.costs.*` | Admin nhập kho trực tiếp và quản lý giá; guard actor/action mới còn chờ, không tái tạo sale POS hoặc mở receive web cho staff/leader |
| RW08 | `crm.customer-accounts/opening-receivables/payment-receipts/settlement-corrections/return-financial-resolutions/refund-*/cash-*/periods/shifts/cutovers.*` | Sửa sai quản lý theo quyền; trả/hoàn thường lệ chỉ đọc/audit, không duyệt Admin hoặc chi trên CRM. Pending legacy cần audit; quyết định quản lý khác giữ ACL/trạng thái |
| RW09 | `crm.reports.*`, `crm.audit.*` | Phân loại 12 `{kind}` lịch sử, chỉ triển khai phần còn áp dụng; không KPI điều chuyển mới; exports, as-of, thiếu giá vốn và alias |
| RW10 | Notifications/preferences, auth/settings, `errors/*` | Feature tắt vẫn tắt; HTTP/status/API envelope không đổi |
| RW11 | Private attachment/image endpoints, JSON support, redirect, partial và view không route | Không coi đây là màn cần vẽ; phải kiểm liên kết/permission/consumer |

Inventory JSON phân công từng GET; asset được wave nghiệp vụ kiểm trong luồng sử dụng, RW11 kiểm chéo toàn cục. Các Livewire POST/action không xuất hiện trong inventory GET phải bổ sung ở RW00.05 và được kiểm ở wave tương ứng, đặc biệt các method cũ có thể gọi từ snapshot.

## 8. Gate chất lượng

### G-Design, trước khi nhân rộng pilot

Có năm bố cục khác nhau theo nhiệm vụ, thể hiện đầy đủ state thực. Ở 1440×900 nhìn được tiêu đề, filter, số liệu/tóm tắt và bắt đầu dữ liệu chính; chi tiết chứng từ đọc được căn cứ và vùng quyết định. So sánh trực tiếp với baseline văn phòng. Review có nhận xét cụ thể về thứ tự thông tin, mật độ và luồng làm việc; chưa đạt thì sửa mẫu.

### G-Workflow, cho mỗi wave

Kiểm được route/quyền/action và mọi biến thể của wave; đọc/ghi quản lý đúng domain; thông báo kết quả có mã chứng từ. Không có hồi quy về tiền/kg, scope, pending, stale, snapshot hoặc field-only. Kiểm browser native cho luồng quan trọng; unit/Feature/API phù hợp phần thay đổi. Không sửa/xóa kiểm tra nghiệp vụ còn áp dụng để hợp thức hóa UI mới; suite điều chuyển thành công chỉ giữ lịch sử và phân loại ngoài gate mới; assertion hình ảnh/theme/hook được cập nhật có lý do và giữ kiểm tra hành vi.

Bằng chứng của mỗi luồng phải tách: CRM tra cứu; lệnh quản lý CRM được phép; action/API ghi nhận tại sạp; client Flutter nếu đã triển khai. Browser kiểm Office read/management, API kiểm nghiệp vụ còn áp dụng tại sạp và quyền, Flutter có bằng chứng thiết bị riêng; điều chuyển bị loại ở mọi kênh, không hướng sang app hoặc mở lại Admin close/apply. Với từng field-only route/decision/public method, kiểm URL và snapshot cũ trả 403, không đổi ledger hoặc tạo giao dịch; đồng thời kiểm ngoại lệ quản lý ở mục 5 vẫn thực hiện được đúng ACL/trạng thái. Một lượt API đạt hoặc việc chặn web không chứng minh đã có UI Flutter; giữ Flutter 0/68. WEB01–WEB12 tác nghiệp cũ là lịch sử, không dùng làm yêu cầu phục hồi giao dịch web.

Phần Admin mới phải qua các [ca nghiệm thu bổ sung](docs/crm-admin-scope.md): staff/leader đúng một sạp và chuyển sạp có lịch sử/thu hồi phiên; admin quản lý mọi sạp, nhập trực tiếp không buộc mở/chốt POS và không nhận trùng CRM–Flutter; giá theo dòng/lô; điều chỉnh 200→180 bằng chứng từ −20 có phân bổ lô, lý do/ghi chú, trước/sau, actor/thời gian và ledger. Kiểm âm tồn, thiếu ghi chú, version cũ, nguồn tăng không hợp lệ và actor ngoài quyền; cập nhật báo cáo/lịch sử/export cùng source nghiệp vụ mới. Nhập/điều chỉnh không tự ghi doanh thu hoặc dòng tiền. Đây là tiêu chí chờ triển khai, các ảnh/test checkpoint cũ không đóng phần này.

Riêng tồn kho: hai lô cùng sản phẩm/sạp thành một dòng tổng; khác sạp không gộp; số lô vượt một trang vẫn tổng đúng và paginate theo nhóm; SELLABLE/HOLD không nhập nhằng; TRANSIT lịch sử nếu có giữ số/audit/đối chiếu theo phương án riêng, không đưa về 0 hoặc biến thành tồn bán được; decimal, mốc lịch sử và scope vẫn đúng; từ nhóm mở được các lô với tổng đối chiếu khớp. Đây là yêu cầu read model khi triển khai, không phải hành vi đã có chỉ vì đã sửa ảnh demo.

Phạm vi sạp độc lập phải có bằng chứng mới: A hết tồn không bán bằng tồn B; sửa site/lot/version/retry không vượt quyền; Admin nhập/điều chỉnh A chỉ ghi A, không dùng hai phiếu để chuyển hàng. Kiểm không có menu/nút/push điều chuyển và mọi lệnh ghi điều chuyển/trả nguồn/bù/close/apply bị từ chối ở web/API/job/snapshot/token cũ, kể cả Admin, không tạo ledger/chứng từ/sự kiện. Đây là tiêu chí chờ triển khai; kiểm nhận NCC, khách trả tại sạp bán và bàn giao tiền vẫn hoạt động đúng kênh, không lấy test luồng điều chuyển thành công cũ làm gate.

Trả tại sạp cần chứng minh nhân viên có quyền tại sạp bán gốc xác nhận toàn bộ/một phần và xử lý tài chính hợp lệ ngay trên Flutter/API, không chờ Admin thường lệ. Browser CRM kiểm trang đọc/lịch sử/audit và sửa sai quản lý, không có nút/URL/public method/snapshot duyệt trả thường lệ hoặc chi hoàn tạo giao dịch. Giữ proof, lượng còn trả, version/stale/replay, ca/cutoff, nợ/quỹ/intent; test Admin approve cũ chỉ là lịch sử, không là gate mới. F/C do nhân viên có quyền xác nhận thủ công theo căn cứ/hạn mức hiện có; F >= 0, C >= 0, F + C bằng giá trị trả, không tự suy từ nợ tổng/chia tỷ lệ hoặc đổi phần giảm nợ thiếu thành tiền hoàn. Thiếu quỹ không ghi đã hoàn, hiện khoản còn phải chi; đề xuất tiền tự động khác chưa áp dụng và không cản đổi kênh. Pending cũ phải audit/phương án riêng, không auto-approve/pay hoặc tự phân bổ thu vào đơn cũ.

### G-UI, trước đóng wave

Kiểm loading/full/empty/error cho mỗi vùng tải dữ liệu; permission/null/pending/stale/validation khi có. Keyboard, focus, Escape/return focus trong drawer/dialog, nhãn cho icon, zoom 200%, reduced-motion, tiếng Việt dài, số lớn và bảng nhiều cột. Không tràn body, không che action, không dùng màu làm dấu hiệu duy nhất. Mục tiêu WCAG 2.2 AA cần kiểm chứng, không tuyên bố đạt chỉ nhờ dùng thư viện.

Ma trận chính: 1440×900, 1280×800, 1024×768, 768×1024, 390×844; thêm 320×640, 2560×1440 cho shell/bảng/rủi ro overflow. Kiểm light/dark/system vì CRM đã có lựa chọn theme; **sáng là mặc định thiết kế**. Dùng pairwise theo họ màn/vai trò cho ảnh và giữ kiểm tra quyền đầy đủ ở backend, không nhân mọi tổ hợp vô ích.

### G-Release, trước RW11

Chạy build/Pint/PHPStan, bộ hồi quy bị ảnh hưởng và office-channel/API; rộng hơn ở lần chuyển mặc định cuối. So hiệu năng cùng fixture, phiên/cache/theme/browser; ghi requests, query/poll, bundle, payload, thời gian điều hướng và CLS đo thật. Thiết kế không được thêm query/poll/round trip chỉ để trang trí. Chốt ngân sách và ngưỡng hồi quy sau baseline RW00, ghi lý do nếu chênh lệch; không dùng số benchmark cũ làm cam kết production.

Tận dụng `OfficeWorkflowTest`, `TwoSiteReadBrowsingTest`, `NavigationFeedbackTest`, `Design/FinalUiReviewTest`, các browser suite kho một sạp/tài chính và Feature channel guards còn áp dụng. Suite điều chuyển cũ là bằng chứng lịch sử, không là yêu cầu chạy thành công hoặc mở lại tính năng; bổ sung proof từ chối ghi theo contract mới khi triển khai. Dùng runner/lease tại `scripts/browser-isolated.md`; tuyệt đối không để Dusk truncate database ứng dụng nguồn.

Hallmark sweep khi đã có UI: `sloplint <source-mới> --scope app --genre modern-minimal --render --url <sandbox-route>`. Cần phiên xác thực sandbox đúng quyền để thực sự render màn nghiệp vụ. Không dùng ảnh login làm bằng chứng dashboard; không nới bảo vệ auth để linter chạy. Blade/Flux/dynamic view cần kiểm thủ công cùng browser suite khi linter không hiểu; ghi rõ render không chạy hoặc ngoại lệ, không bịa số gate PASS.

## 9. Quy trình giao việc và lưu mốc

Mỗi gói giao việc phải chỉ rõ: mã RW; module/route/variant được giao; `DESIGN.md` đã khóa; file được sửa; component chung được dùng; contract cần giữ; ca kiểm; bằng chứng và điều kiện xong. Agent module không sửa token/shell hoặc backend ngoài gói khi chưa phối hợp với người tích hợp.

Mỗi wave hoàn tất: chạy kiểm tra phù hợp → cập nhật checklist RW, ghi chú tại plan kỹ thuật và `docs/implementation-progress.md` → lưu ảnh/JSON bằng chứng theo revision → xác định DB nguồn có đổi không → commit/push nhánh upstream và xác minh remote. Chỉ backup SQL nếu DB nguồn thực sự đổi, đúng `Agent.md`. Thay đổi sandbox/fixture không phát sinh backup nguồn.

Ước lượng theo gói sau RW00/RW01: foundation (RW00–03), pilot (RW04), ba gói module song song (RW05–07/RW08/RW09–10), nghiệm thu (RW11). Mỗi gói báo số họ màn, biến thể và rủi ro thực đo trước khi ước lượng ngày công; hiện chưa có cơ sở chốt lịch triển khai hoặc ngày hoàn thành toàn bộ.

**Điểm tiếp tục hiện tại:** rà soát phạm vi theo yêu cầu CRM là nơi quản lý; dừng triển khai UI, giữ baseline lịch sử 13/46 và nguyên trạng checkbox. Trước khi tiếp tục phải chốt danh mục/tiêu chí còn áp dụng, chưa tự tính mẫu số mới; loại RW06.03–.04/B09/B10/B21.06 khỏi triển khai, rồi đối chiếu matrix/contract theo mục 5–6 trước gallery/QA RW02 và bốn pilot còn lại RW04; RW00.04/05 chỉ đóng khi gắn đủ runtime matrix. [Bằng chứng foundation](docs/evidence/CRM-office-foundation-20261204.md) là checkpoint sandbox đã chạy. Hoàn thành toàn bộ RW11 mới gọi là viết lại xong giao diện CRM; bản rà soát này không ghi nhận thêm nghiệm thu hoặc sự phê duyệt UI của người dùng.

## 10. Nguồn tham chiếu thiết kế và kỹ thuật

- Hallmark bản local `~/.agents/skills/hallmark/SKILL.md` v2.0.0, cùng `references/flow.md` phần App screens và `redesign.md`. Dùng bản đã đọc trong phiên, không yêu cầu tải một bộ skill khác.
- [Flux Table](https://fluxui.dev/components/table): table/slot/sort/pagination có wiring Livewire; xác minh component/package hiện cài trước khi dùng.
- [Livewire 4 URL query parameters](https://livewire.laravel.com/docs/4.x/url): cơ sở cho filter có thể chia sẻ và browser history; validation/scope vẫn do ứng dụng chịu trách nhiệm.
- [Carbon data table guidelines](https://www.carbondesignsystem.com/building-blocks/core/components/data-table/guidelines): tham khảo anatomy toolbar, header, row và pagination; không cài hoặc tuyên bố triển khai Carbon.
- [W3C contrast minimum](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html) và [target size minimum](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum): AA tối thiểu 4.5:1 cho chữ thường, 3:1 cho chữ lớn; target minimum 24×24 có ngoại lệ. Mục tiêu hit area 44×44 của dự án là lựa chọn cao hơn tối thiểu, không gọi 44px là yêu cầu AA cho mọi control.
