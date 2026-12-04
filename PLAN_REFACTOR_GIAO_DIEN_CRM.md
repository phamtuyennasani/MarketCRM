# Kế hoạch refactor toàn bộ giao diện CRM

**Lịch sử của đợt refactor cũ.** Yêu cầu mới ngày 04/12/2026 là viết lại toàn bộ frontend CRM theo hướng sáng, tinh gọn, xanh trầm; thực hiện theo [kế hoạch RW00–RW11](PLAN_VIET_LAI_GIAO_DIEN_CRM.md). Kết quả 45/45 dưới đây không chứng minh yêu cầu viết lại mới đã được triển khai. Các mô tả web tác nghiệp cũ tiếp tục nhường ưu tiên cho [ma trận CRM văn phòng/Flutter](docs/crm-office-workflow.md).

Phiên bản1.1, ngày04/12/2026. Trạng thái: **hoàn thành45/45 hạng mục UI00–UI16 local**. [Biên bản nghiệm thu](docs/evidence/UI16-final-review-20261204.md), [hướng dẫn giao diện](docs/ui-guide.md). Baseline kiểm kê source `7ff9b25b2191c2094ba56c02898b51467c01451c`; baseline ảnh trước refactor `0d207df`.

## 1. Mục tiêu và phạm vi

Đồng bộ CRM theo **Soft Minimalism kết hợp minh họa Organic** đã chốt ở đăng nhập, quên mật khẩu và trang lỗi: xanh sage, nền sáng dịu, chữ dễ đọc, đường nét mềm và thao tác rõ ràng cho người quản lý sạp chợ.

Giao diện nghiệp vụ cần đủ mật độ để nhập đơn, đối chiếu kg/tiền và theo dõi nhiều sạp. Kế thừa màu sắc, chữ, khoảng cách và cách phản hồi của các màn đã làm; bố cục phải phù hợp từng công việc.

Phạm vi gồm khung ứng dụng, dashboard, toàn bộ màn tra cứu/form/chi tiết, các biến thể thao tác, hộp thư, cài đặt, xác thực còn lại và hồi quy các trang đã thiết kế. Giữ stack **Laravel 13, Livewire 4, Blade, Flux 2, Tailwind 4** hiện hành. Đây là refactor UI của CRM web; tiến độ Flutter và hợp đồng nghiệp vụ/API tiếp tục theo các plan hiện có.

Kế hoạch UI dùng mã **UI00–UI16** để theo dõi hạng mục thiết kế. Checklist nghiệp vụ B01–B25 vẫn giữ 278 mục; baseline CRM 210/210 và tổng 210/278 không bị đổi thành chưa hoàn thành chỉ vì đổi giao diện. Không ghi nhận một màn đã refactor chỉ vì đã có route hoặc có view.

Ứng dụng hiện dùng một schema đầy đủ. Các đoạn tài liệu lịch sử về core/full không phải chỉ dẫn dựng hai phiên bản giao diện; phân biệt chúng với mode nghiệp vụ STOCK_ONLY của dữ liệu/ca cũ và công tắc ghi tiền đang có.

### Những quyết định đã chốt

- Trang CRM dùng hết chiều rộng vùng làm việc; không đặt giới hạn hẹp chung lên bảng dữ liệu. Form giới hạn theo nhiệm vụ;420px dành cho auth, không áp lên form bán hàng hoặc kiểm đếm nhiều dòng.
- Form đăng nhập gọn420px; minh họa lớn, nền trong suốt; đã bỏ ba mục tính năng bên dưới. Giữ kết quả này làm mẫu.
- Chỉ tài khoản được cấp quyền hệ thống mới được truy cập. Nội dung ngoài hệ thống dùng đúng câu **“Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống.”**; hướng dẫn xin quyền liên hệ quản trị viên.
- Bên trong CRM giữ nguyên Policy, phạm vi dữ liệu và điều kiện giao dịch hiện có. Thay câu giới thiệu không đồng nghĩa thay logic phân quyền.
- CRM xem tổng các sạp trong quyền; thu hẹp bằng bộ lọc **Sạp** tại từng màn. Lệnh ghi chọn sạp cục bộ trong biểu mẫu hoặc lấy từ chứng từ gốc; không dùng bộ chọn sạp chung hay session để quyết định nơi ghi.

Mẫu tham chiếu: [đăng nhập](docs/evidence/assets/login-layout-20261204/desktop.png), [quên mật khẩu](docs/evidence/assets/forgot-password-20261204/desktop.png), [lỗi404](docs/evidence/assets/error-pages-20261204/404-desktop.png). Ảnh dùng để tham chiếu bố cục/màu; nội dung quyền truy cập lấy từ source hiện hành, vì một số ảnh được chụp trước lần sửa câu footer.

## 2. Kiểm kê và kết quả rà soát source

[Inventory có thể đối chiếu bằng máy](docs/evidence/assets/CRM-ui-refactor-inventory-20261204.json) được lấy từ router đã đăng ký và cây view, không gọi các trang nghiệp vụ hoặc database ứng dụng. Kết quả: **147 bản ghi GET web**, gồm **137 mẫu route giao diện**, 8 route tài nguyên/tải xuống, 1 endpoint JSON hỗ trợ và 1 redirect trang chủ. Có **155 file Blade**, trong đó 106 thuộc `livewire/`.

137 là số **mẫu đường dẫn**, không phải137 màn độc lập: tạo/sửa có thể dùng chung view, alias có thể dùng chung component; `{kind}` và `{decision}` có nhiều biến thể. Inventory lưu constraint và phase phụ trách cho toàn bộ147 bản ghi, không còn route chưa phân công. Bốn view lỗi được ghi riêng vì không phải route trang thông thường.

[Kiểm tra tính nhất quán của kế hoạch](docs/evidence/assets/CRM-ui-refactor-plan-checks-20261204.json):17 phase,45 hạng mục, đường dẫn tham chiếu và số lượng route/view đã được đối chiếu; chỉ UI00.01 được đánh dấu hoàn thành.

Các nhận xét dưới đây là **audit theo source và mẫu đã thiết kế**, chưa thay cho audit ảnh thực tế từng vai trò ở UI00:

| Khu vực | Hiện trạng có bằng chứng trong source | Việc cần xử lý |
|---|---|---|
| Khung ứng dụng | `layouts/app/sidebar.blade.php` còn nền zinc/neutral, sidebar nhiều nhóm; header chứa hai component ngữ cảnh có thể wrap | Áp token xanh/sage, cân lại điều hướng và header, giữ đúng menu theo quyền và vùng cuộn |
| Tính nhất quán | Auth có `auth.css`; dashboard có `dashboard.css`; nhiều màn tự khai báo border/padding/heading | Thiết lập token và component dùng chung, chuyển từng nhóm màn để tránh ghi đè hàng loạt |
| Danh sách và bộ lọc | Catalog dùng Flux; tồn kho trộn Flux với select/table HTML và class riêng | Chung quy tắc nhãn, kích thước, lỗi, lọc, bảng, phân trang và số liệu |
| Form ghi dữ liệu | Bán hàng có nhiều section/fieldset, panel FIFO/thanh toán, pending, stale và tạo khách nhanh | Làm rõ thứ tự nhập→xem trước→xác nhận; giữ toàn bộ trạng thái và khóa tương tác |
| Tài chính | Component xác nhận, mã yêu cầu, căn cứ và bước duyệt đã có; nhiều form quyết định dùng chung view | Chuẩn hóa tóm tắt giao dịch và cảnh báo; kiểm đủ từng biến thể quyết định |
| Dashboard/báo cáo | Có chart, tabular numbers, lazy loading và logic thiếu giá/giới hạn quyền | Giữ các điểm đã làm đúng; đồng bộ token, chart, filter và drill-down |
| Xác thực và trang lỗi | Login/forgot-password/404/403/500/503 đã theo phong cách mới | Hồi quy; hoàn thiện reset/confirm và cài đặt theo cùng hệ thiết kế |

Điểm vào source chính: [app layout](backend/resources/views/layouts/app.blade.php), [sidebar/header](backend/resources/views/layouts/app/sidebar.blade.php), [navigation](backend/resources/views/components/crm/navigation.blade.php), [dashboard](backend/resources/views/livewire/reports/dashboard-overview.blade.php), [tồn kho](backend/resources/views/livewire/inventory/stock/index.blade.php), [bán hàng](backend/resources/views/livewire/sales/create.blade.php), [xác nhận tài chính](backend/resources/views/livewire/payments/confirmation.blade.php).

## 3. Hệ thiết kế mục tiêu

### 3.1 Màu, chữ và hình khối

| Token/vai trò | Sáng | Tối |
|---|---|---|
| Nền chính | `#fdfefd` | `#15231d` |
| Nền sage/sidebar | `#edf2e9` | `#1c3025` |
| Nền nhấn nhẹ | `#f1f5f0` | `#22372b` |
| Chữ chính | `#203c31` | `#edf4ed` |
| Chữ phụ | `#52655b` | `#b2c3b6` |
| Viền | `#c9d4cb` | `#536c5c` |
| Nhấn/CTA | `#286047` | `#9ed5b0` |
| Chữ trên CTA | `#ffffff` | `#15231d` |
| Lỗi | `#b42323` | `#ffaaa4` |

Màu nhấn thương hiệu là xanh lá. Đỏ/vàng vẫn dùng cho lỗi, nguy hiểm, chênh lệch và cảnh báo nghiệp vụ; chart có bảng màu phân loại kiểm soát, không tô cùng một màu cho mọi trạng thái. Trạng thái luôn có chữ, không chỉ có màu.

Giữ Instrument Sans tự host hiện hành và font fallback hệ thống. H1 khoảng28–32px desktop,24–28px mobile; nội dung14–16px, input mobile16px; chữ12px chỉ dành cho metadata phụ. Tiền, kg và số tổng dùng `tabular-nums`, căn phải và ghi đơn vị. Tiếp tục dùng formatter/precision hiện hành: kg3 chữ số lẻ khi phù hợp, giá/kg giữ precision của form; không làm tròn dữ liệu giao dịch bằng JavaScript float.

Spacing theo4/8/12/16/24/32/48px. Control bo8–10px, section12–16px; brand mark14px. Nút chính khoảng48–52px; vùng bấm thiết yếu ít nhất44×44px. Ưu tiên nền, khoảng cách và đường phân tách nhẹ; chỉ dùng panel khi thể hiện một nhóm nghiệp vụ rõ ràng.

### 3.2 Bố cục nghiệp vụ

- **Shell:** sidebar giữ các nhóm/menu hiện hành và chỉ hiện mục có quyền; theo yêu cầu ngày 04/12/2026, bỏ cụm sạp/kỳ/ca/chế độ khỏi header và bỏ luôn bộ chọn sạp chung. Desktop không còn topbar; tablet/mobile chỉ giữ nút mở menu và hộp thư. CRM mặc định tổng hợp trong quyền, bộ lọc nằm ở từng màn; sạp của lệnh ghi nằm tại biểu mẫu/chứng từ. Kỳ/ca/chế độ nằm tại màn nghiệp vụ tương ứng. Sidebar có vùng cuộn riêng khi dài và skip-link tới nội dung. [Kiểm chứng CRM xem tổng](docs/evidence/CRM-aggregate-filters-20261204.md).
- **Danh sách:** tiêu đề→hành động chính→filter→tổng theo filter→bảng→phân trang. Hành động theo dòng rõ ràng; bảng cuộn ngang trong vùng của nó, không làm tràn body.
- **Form:** chia phần theo thứ tự công việc; label trên ô nhập, lỗi dưới trường, error summary khi cần. Form ngắn khoảng640–800px; form nhiều dòng dùng toàn vùng làm việc và panel tóm tắt phù hợp. Sticky action bar chỉ dùng khi không che nội dung/bàn phím.
- **Chi tiết chứng từ:** mã/trạng thái/sạp/ca/người thao tác ở đầu; tổng và căn cứ dễ đối chiếu; dòng hàng, nguồn/liên kết, ảnh và nhật ký có thứ tự. Chứng từ đã ghi sổ giữ chế độ chỉ đọc và các lệnh sửa/trả hiện hành.
- **Dashboard:** ưu tiên số liệu và việc cần xử lý; KPI có ý nghĩa thực, không tạo card rỗng hay số liệu minh họa. Giữ doanh thu âm, thiếu giá, tồn tạm giữ và hàng đang chuyển hiển thị đúng.
- **Minh họa:** dùng ở auth, trang lỗi và empty state thích hợp. Không đặt ảnh quầy chợ lớn vào mọi form/bảng hoặc chiếm vùng nhập liệu. Không đưa ảnh chứng từ/private thành tài nguyên public để phục vụ thiết kế.

### 3.3 Bộ component cần hình thành

Tận dụng Flux hiện có cho control cơ bản. Bổ sung Blade component trong `resources/views/components/crm/` theo nhu cầu thực: page-header, section, filter-bar, table, status-badge, stat, empty-state, error-summary, document-summary, action-bar, command-state và form-actions. Giữ/tái dùng site-filter, report-site-filter, money-input, financial-command và charts hiện hành.

Tổ chức dự kiến: `resources/css/design-tokens.css` và `resources/css/crm.css`, import từ `app.css`; selector cho ứng dụng xác thực được scope bằng `.crm-app` hoặc class tương đương. Không ghi đè toàn cục Flux input/button làm đổi auth hoặc modal khác. Error pages tiếp tục có CSS dự phòng tự chứa, không bị phụ thuộc runtime Vite; token của chúng được đối chiếu với bộ chung.

Giữ `wire:model`, `wire:click`, `wire:submit`, `wire:key`, event, tên field, route name, `dusk`/`data-test`, data attribute liên quan dirty/pending/navigation. Component trình bày phải chuyển tiếp attribute/slot đúng; không tạo hai bản form mobile/desktop cùng bind một dữ liệu.

## 4. Những hành vi bắt buộc giữ nguyên

| Vấn đề | Điều kiện nghiệm thu UI |
|---|---|
| Quyền và scope | Giữ kiểm tra server; dữ liệu bị giới hạn không xuất hiện trong HTML/Livewire snapshot, kể cả chỉ bị ẩn bằng CSS |
| Sạp xem và sạp của chứng từ | Danh sách/báo cáo mặc định tổng trong quyền, filter riêng từng màn; lệnh ghi chọn sạp tại biểu mẫu, khóa sạp/ca cùng nội dung đã kiểm tra và request key khi đang chờ kết quả |
| Số và mốc dữ liệu | Giữ tiền/kg/precision/formatter; phân biệt `as_of`, `cost_as_of`, kỳ ca và thời điểm ghi sổ; null/chưa có giá không thành 0 |
| Preview/version cũ | Chỉ rõ dữ liệu đổi và yêu cầu xem/xác nhận lại; không tự ghi theo giá trị mới |
| Chưa rõ kết quả | Giữ request key và payload, khóa tạo lệnh khác; còn Tra kết quả/Thử lại cùng yêu cầu. Không tự retry bằng key mới |
| Thành công | Có mã chứng từ và link kết quả đã commit; không chỉ toast hoặc suy từ HTTP timeout |
| Ca và mode | Giữ STOCK_ONLY/lịch sử cũ, ca chưa mở/OPEN/COUNTING/CLOSED và các chặn ghi hiện hành |
| Tiền và duyệt | Giữ bước xác nhận, căn cứ, nguồn tiền, người giữ tiền, quyền duyệt và thứ tự quyết định |
| Ảnh/export | Giữ endpoint private, scope, filter, link nguồn và trạng thái xuất chưa rõ kết quả |
| Thông báo | Đọc thông báo không xác nhận giao dịch; giữ unread, quyền, preference và chu kỳ poll hiện hành |
| Xác thực | Chỉ tài khoản được cấp quyền hệ thống; không mở đăng ký công khai hoặc bật feature bảo mật đang tắt chỉ để có thêm màn |

Ma trận trạng thái cho từng màn: loading/refresh, empty theo filter, không có quyền, validation, lỗi mạng, pending, stale, thành công và dữ liệu thiếu/null. Chỉ đánh dấu “không áp dụng” khi có giải thích; không dựng pending giả bằng toast để thay nghiệp vụ thật.

## 5. Thứ tự triển khai và phạm vi từng giai đoạn

Luồng chính: **UI00→UI01→UI02→UI03**, sau đó lần lượt UI04–UI15 theo nhóm nghiệp vụ, kết thúc UI16. UI03 tạo ba mẫu trước khi nhân rộng. Bảng dưới phân công137 mẫu route giao diện; các phase nền tảng không cộng lại ba route pilot vào tổng.

| Mã | Phạm vi/đầu ra | Mẫu route UI | Điểm kiểm quan trọng |
|---|---|---:|---|
| UI00 | Baseline, inventory màn/trạng thái/vai trò | — | Có ảnh và luồng trước sửa, phân biệt active/conditional/unused |
| UI01 | Token, typography, theme, control cơ bản | — | Contrast, formatter, scope CSS, auth/error không đổi ngoài ý muốn |
| UI02 | Sidebar, header, ngữ cảnh, tài khoản, navigation | — | Menu theo quyền, đổi sạp, dirty form, responsive và focus |
| UI03 | Bộ component và 3 màn pilot | — | Tồn kho, lập đơn bán, chi tiết phiếu thu; giữ wire/event/selector |
| UI04 | Dashboard và 6 báo cáo hoạt động | 2 | Loading, filter, chart, drill-down, giá vốn/thiếu giá |
| UI05 | Danh mục và quản trị quyền/người dùng/sạp | 19 | CRUD, active, cảnh báo trùng, giá/ảnh đúng quyền |
| UI06 | Kho, tồn đầu, lô, HOLD, hao hụt, kiểm kê | 15 | Tồn hiện tại/lịch sử, trạng thái, ảnh và bước chốt |
| UI07 | Dự kiến nhập, nhận hàng, giá nhập/lịch sử giá | 11 | Dự kiến/thực nhận/còn chờ, thừa/thiếu, giá null |
| UI08 | Bán hàng, nhận trả, đảo đơn, chỉnh giá | 10 | FIFO, tiền/nợ/tiền thừa, pending/stale và chứng từ nguồn |
| UI09 | Điều chuyển, chênh lệch, trả về, bù trừ | 21 | Hai đầu, nhiều đợt nhận, hàng đang chuyển và phần còn lại |
| UI10 | Kỳ và ca | 4 | Ca/mode, trạng thái mở/kiểm kê/đóng, bối cảnh lệnh |
| UI11 | Công nợ, nợ đầu, thu nợ/phiếu thu, sửa thu | 11 | Căn cứ tiền, nhầm khách, xem trước, duyệt/từ chối |
| UI12 | Tài chính hàng trả, nghĩa vụ hoàn và chi hoàn | 10 | Đăng ký/duyệt, người nhận, xác nhận/hủy và nguồn tiền |
| UI13 | Quỹ, kiểm đếm, bàn giao, nộp tiền, chuyển sổ | 21 | Đối chiếu thực đếm, người giữ tiền, quyết định và chốt ca |
| UI14 | Hộp thư, tài khoản/cài đặt, auth còn lại | 10 | Unread, scope, bảo mật, reset/confirm; hồi quy auth/error |
| UI15 | 6 báo cáo tài chính và nhật ký | 3 | Filter, tổng/chi tiết, dữ liệu chưa đủ, export và quyền |
| UI16 | Hồi quy toàn CRM, dọn style, bàn giao | — | Tất cả route/view đã phân loại, không mất hành vi |
| | **Tổng mẫu route giao diện** | **137** | Chi tiết từng route/constraint trong inventory |

### UI00 — Chốt baseline trước khi sửa

- [x] **UI00.01** Kiểm kê router và 155 Blade; phân phase cho 147 GET web, gồm 137 route UI; lưu revision và xác nhận không truy vấn database.
- [x] **UI00.02** Chụp ảnh hiện trạng trên database thử biệt lập, tối thiểu1440×900,1280×720,768×1024,390×844; có admin, người quản lý, nhân viên/thu ngân và vai trò thiếu quyền, theo role thực tế của hệ thống.
- [x] **UI00.03** Lập ma trận route/biến thể/trạng thái và ánh xạ155 view sang active/partial/conditional/unused. Mở rộng `{kind}` và `{decision}`; không chỉ chụp trang mặc định.
- [x] **UI00.04** Ghi baseline query/round-trip, thời gian chuyển màn, số hàng/table, hành vi bàn phím và danh sách kiểm thử áp dụng; cập nhật inventory khi route phát sinh.

**Đầu ra:** [UI00 baseline](docs/evidence/UI00-baseline-20261204.md) có80 ảnh, ma trận source/route/trạng thái và số đo query/HTTP. Đây là baseline trước refactor; trạng thái nghiệp vụ tiếp tục được kiểm runtime ở gate từng module.

### UI01 — Hệ thiết kế dùng chung

- [x] **UI01.01** Tạo token theo mục3; theme sáng/tối/system, chữ, số, spacing, border/radius và màu trạng thái.
- [x] **UI01.02** Chuẩn hóa Flux/native control, focus, disabled/loading, validation; kiểm input tiếng Việt và bộ gõ/thập phân. Rà 5 override trong `resources/views/flux/` cùng CSS checkbox/control hiện hành trước khi thay style chung.
- [x] **UI01.03** Đối chiếu auth/error đã chốt; error pages vẫn dựng được khi không có bundle frontend. Không đổi logo, asset và các kích thước đã thống nhất khi chưa có lý do cụ thể.

**Gate:** contrast chữ thường≥4.5:1, thành phần giao diện/focus theo tiêu chí AA phù hợp; nút có nhãn rõ, target≥44px; dark mode không có chữ/nền mất tương phản.

### UI02 — Khung ứng dụng và ngữ cảnh

- [x] **UI02.01** Refactor `layouts/app/sidebar.blade.php`, layout app/header thực sự được dùng, navigation và user menu. Giữ route, nhãn/ngữ nghĩa thao tác và điều kiện quyền; thống nhất thuật ngữ Sạp/Điểm bằng bảng đối chiếu trước khi sửa copy. Đã bỏ cụm trạng thái header và bộ chọn sạp chung theo yêu cầu; [bằng chứng 04/12/2026](docs/evidence/CRM-aggregate-filters-20261204.md).
- [x] **UI02.02** Bỏ site-switcher/operating-context chung theo yêu cầu mới: CRM xem tổng và lọc tại từng trang; sạp/kỳ/ca/mode hiển thị trong màn nghiệp vụ, lệnh ghi giữ ngữ cảnh cục bộ có kiểm quyền.
- [x] **UI02.03** Drawer/tablet, vùng cuộn sidebar, skip-link, active/pending nav, cảnh báo rời form và khôi phục focus sau `wire:navigate`.

**Gate:** admin và vai trò hạn chế có đúng menu; bộ lọc trang không làm gửi lệnh sang sạp khác; biểu mẫu/chứng từ xác định và kiểm quyền sạp ghi; header không che form ở1280×720 và768×1024.

### UI03 — Component và ba mẫu đại diện

- [x] **UI03.01** Xây component trình bày theo mục3.3 từ nhu cầu thực, tránh tạo wrapper trừu tượng không có màn sử dụng.
- [x] **UI03.02** Pilot danh sách `/crm/stock`: header/filter/số tổng/table/empty/pagination; giữ mốc thời gian và lô.
- [x] **UI03.03** Pilot `/crm/sales/create`: form nhiều dòng, FIFO, panel tiền/nợ, pending/stale, khách nhanh và xác nhận.
- [x] **UI03.04** Pilot `/crm/payment-receipts/{receipt}`: chứng từ đã ghi sổ, nguồn tiền, liên kết sửa/nhật ký, dữ liệu hạn quyền.

**Gate:** có ảnh trước/sau, kiểm cả sáng/tối, bảng dài và form lỗi; các test Livewire/browser liên quan đạt. Chỉ nhân rộng pattern khi cả ba mẫu đạt; ghi rõ route pilot vẫn thuộc phase nghiệp vụ tương ứng để tránh tính trùng.

**Đầu ra UI01–UI03:** [Nền giao diện và ba màn mẫu](docs/evidence/UI01-03-foundation-20261204.md),77 test/1013 assertions,129 ảnh và22 cặp màu đạt local. Các module nghiệp vụ tiếp tục được nghiệm thu riêng.

### UI04 — Dashboard và báo cáo hoạt động

- [x] **UI04.01** Đồng bộ `dashboard.blade.php`, `reports/dashboard-*`, `dashboard.css` và charts; giữ tải dữ liệu sau giao diện đầu, đủ/null/thiếu quyền và kỳ/mốc cập nhật.
- [x] **UI04.02** Refactor `/crm/reports/{kind}` đủ 6 loại: dashboard, sales, stock, costs, waste, transfers; giữ các bộ lọc được từng loại hỗ trợ, tổng theo filter, export và drill-down.

**Gate:** không biến chưa tải thành 0; doanh thu âm/giá chưa đủ/tồn đang chuyển đúng; số tổng và file tải ra khớp bộ lọc/quyền.

**Đầu ra UI04:** [Dashboard và sáu báo cáo](docs/evidence/UI04-dashboard-reports-20261204.md),29 test/375 assertions và76 ảnh đạt local.

### UI05 — Danh mục và quản trị

- [x] **UI05.01** Chung pattern index/form/show cho products, suppliers, customers, reasons; kiểm create/edit, ngừng dùng, trùng mã/điện thoại, ảnh và danh sách liên quan.
- [x] **UI05.02** Refactor sites/users/roles trong `identity/manage.blade.php` và các vùng phụ; username, email liên hệ, role, scope và active dễ phân biệt.

**Gate:** giữ validation và quyền quản trị; không hiển thị giá/ảnh/thông tin liên quan ngoài quyền; tài khoản bị khóa vẫn chặn truy cập như trước.

**Đầu ra UI05:** [Danh mục và quản trị](docs/evidence/UI05-catalog-identity-20261204.md),51 test/364 assertions và66 ảnh đạt local.

### UI06 — Kho và kiểm kê

- [x] **UI06.01** Tồn đầu create/edit/show, tồn trong quyền xem, tồn toàn chợ, chi tiết lô và lịch sử nhập/xuất.
- [x] **UI06.02** HOLD/giải tỏa, hao hụt, kiểm kê và chứng từ liên quan; giữ ảnh, số kg, chênh lệch và yêu cầu lý do.

**Gate:** phân biệt bán được/tạm giữ/đang chuyển; chuyển tab/mốc lọc không làm mất ngữ cảnh; chốt/kiểm kê giữ các chặn ca và dữ liệu đã xác nhận.

**Đầu ra UI06:** [Kho và kiểm kê](docs/evidence/UI06-inventory-20261204.md),52 test/792 assertions,41 ảnh ma trận và6 ảnh luồng native đạt local.

### UI07 — Nhập hàng và giá nhập

- [x] **UI07.01** Purchase-plans index/create/edit/show/receive, goods-receipts index/show: so sánh dự kiến, đã nhận, thực nhận, còn chờ; ảnh và lý do thừa/thiếu.
- [x] **UI07.02** Lot-costs, lịch sử giá, lô chờ giá và alias `/crm/costs/pending`, `/crm/lots/{lot}/cost-history`; không tạo hai cách trình bày lệch nhau cho cùng dữ liệu.

**Gate:** nhiều đợt nhận/pending/thiếu giá rõ ràng, giá chỉ đến người có quyền; sửa giá không tự đổi ý nghĩa báo cáo tại mốc cũ.

**Đầu ra UI07:** [Nhập hàng và giá nhập](docs/evidence/UI07-purchasing-pricing-20261204.md),61 test/707 assertions,32 ảnh ma trận và5 ảnh native đạt local.

### UI08 — Bán hàng, trả hàng và sửa đơn

- [x] **UI08.01** Hoàn thiện sales index/create/show từ pilot; thông tin khách, kg/giá/FIFO, thanh toán/nợ/tiền thừa và chứng từ sau commit.
- [x] **UI08.02** Nhận trả, đảo đơn và chỉnh giá: form và danh sách/chi tiết; giữ lý do, ảnh, chứng từ gốc và phần tài chính liên quan.

**Gate:** giữ quy trình xem phân bổ→xác nhận; pending/stale không mất key hoặc payload; xác nhận luôn nêu đúng sạp, ca, kg và số tiền.

**Đầu ra UI08:** [Bán hàng và xử lý sau bán](docs/evidence/UI08-sales-returns-20261204.md),76 ca cuối/1122 assertions và50 ảnh đạt local; có đính chính phép đo320px của UI03/UI06.

### UI09 — Điều chuyển và xử lý chênh lệch

- [x] **UI09.01** Draft/edit/show, dispatch, receive, inspection, transit-waste và danh sách/chi tiết discrepancy; hai đầu và trạng thái rõ ràng.
- [x] **UI09.02** Trả về/nhận lại, confirm-remainder/close-remainder; compensations create/show/confirm/apply/cancel và chi tiết posting.

**Gate:** test cả hai đầu, nhiều lần nhận, thiếu/thừa và phần còn lại; các nút nhìn giống nhau không được trỏ nhầm decision hoặc nhầm chứng từ.

**Đầu ra UI09:** [Điều chuyển và đối soát](docs/evidence/UI09-transfers-20261204.md),37 test/761 assertions và84 ảnh đạt local, đủ21 route.

### UI10 — Kỳ và ca

- [x] **UI10.01** Periods và shifts index/show, các vùng mở/kiểm kê/đóng liên quan. Hiển thị mode và điều kiện ghi trước hành động.
- [x] **UI10.02** Tích hợp summary quỹ/tồn và liên kết close-report/cash-count sang UI13; tránh trùng hoặc trái thông báo giữa header và nội dung.

**Gate:** phân biệt kỳ toàn chợ và ca tại sạp; mở/đổi/đóng ca không bị biến thành thao tác điều hướng thông thường.

**Đầu ra UI10:** [Kỳ và ca](docs/evidence/UI10-periods-shifts-20261204.md),27 ca cuối/399 assertions và39 ảnh đạt local.

### UI11 — Công nợ và thu tiền

- [x] **UI11.01** Opening-receivables/customer-accounts, thu nợ riêng và phiếu thu index/show; nguồn phát sinh, số dư tại mốc và chứng từ liên quan dễ tra.
- [x] **UI11.02** Settlement-corrections create/show/list và decision approve/reject; hiển thị trước/sau, khách/sạp/số tiền/căn cứ.

**Gate:** giữ dữ liệu xác nhận và pending/replay; không làm mất phân biệt tiền thực nhận, trả nợ, nợ tăng và tiền trả lại khách; quyền sửa/duyệt vẫn kiểm ở server.

**Đầu ra UI11:** [Công nợ và thu tiền](docs/evidence/UI11-receivables-collections-20261204.md),81 ca cuối/2387 assertions và78 ảnh đạt local.

### UI12 — Tài chính trả/đảo và hoàn tiền

- [x] **UI12.01** Return-financial-resolutions list/show/register/review/approve; hai nguồn RETURN/VOID phải được kiểm riêng.
- [x] **UI12.02** Refund-obligations, payout intent, người nhận và confirm/cancel; giữ căn cứ, số đã hoàn/còn hoàn và nguồn tiền.

**Gate:** không rút gọn đăng ký→duyệt→chi thành một nút; các trạng thái chưa rõ kết quả/đã ghi nhận/đã hủy có thông báo và lệnh hợp lệ riêng.

**Đầu ra UI12:** [Tài chính trả/đảo và hoàn tiền](docs/evidence/UI12-returns-refunds-20261204.md),40 test/736 assertions và67 ảnh đạt local.

### UI13 — Quỹ, bàn giao và chuyển sổ

- [x] **UI13.01** Cash-sources, cash-sessions và cash-counts, `/shifts/{shift}/cash-count`, close-report; kiểm đủ save/submit/return/approve/close.
- [x] **UI13.02** Cash-handovers và line decisions release/receive/dispute/resolve; bảng người giữ tiền, nguồn và căn cứ đối chiếu.
- [x] **UI13.03** Cash-fund-movements create/show/confirm/cancel; receivable-cutovers prepare/show/freeze/activate và danh sách.

**Gate:** tiền dự kiến/thực đếm/chênh lệch không bị hoán vị; không tự xác nhận bàn giao từ việc đọc màn hình; giữ thứ tự và điều kiện đóng kho/quỹ/chuyển sổ.

**Đầu ra UI13:** [Quỹ, bàn giao và chuyển sổ](docs/evidence/UI13-cash-handovers-cutover-20261204.md),45 test/1180 assertions và123 ảnh đạt local.

### UI14 — Công việc, tài khoản và xác thực

- [x] **UI14.01** Inbox/detail/preferences: unread, filter, người nhận, lỗi/pending và quyền; detail/read không thay xác nhận giao dịch.
- [x] **UI14.02** Settings profile/appearance/security, vùng passkey/2FA/recovery có được cấu hình bật; bố cục cài đặt rõ, nhạy cảm không lộ mặc định.
- [x] **UI14.03** `/reset-password/{token}`, `/user/confirm-password`; hồi quy login/forgot-password và bốn trang lỗi đã hoàn tất. Endpoint `/user/confirmed-password-status` vẫn là JSON hỗ trợ.
- [x] **UI14.04** Rà view register/verify-email/two-factor không có route hoặc đang tắt. Ghi trạng thái conditional/unused; không tự bật đăng ký hoặc feature để mở rộng phạm vi UI.

**Gate:** điều hướng/auth/rate limit/validation đúng, giao diện sáng/tối/system đồng bộ; không thêm dependency Vite vào fallback lỗi500/503.

**Đầu ra UI14:** [Công việc, tài khoản và xác thực](docs/evidence/UI14-inbox-account-auth-20261204.md),44 test/550 assertions và49 ảnh đạt local.

### UI15 — Báo cáo tài chính và nhật ký

- [x] **UI15.01** `/crm/reports/payments/{kind}` đủ 6 loại revenue, collections, receivables, refunds, cash, handovers; bộ lọc, tổng, hàng chi tiết/nested, link khách và thiếu dữ liệu.
- [x] **UI15.02** Audit index/show và export/tải xuống tài chính; giữ quyền giá, scope, snapshot, mốc dữ liệu và pending export.

**Gate:** cùng bộ lọc cho bảng/tổng/export, không lộ dữ liệu qua snapshot hoặc link tải; số âm/null/đang tính thể hiện đúng, không giả số liệu để làm biểu đồ đẹp.

**Đầu ra UI15:** [Báo cáo tài chính và nhật ký](docs/evidence/UI15-financial-reports-audit-20261204.md),38 test/670 assertions và68 ảnh đạt local.

### UI16 — Nghiệm thu và bàn giao toàn CRM

- [x] **UI16.01** Đối chiếu toàn bộ 137 route UI,8 resource, 1 endpoint hỗ trợ,1 redirect và 155 view; mọi alias, report kind, decision và partial có trạng thái/phase cuối cùng. Tệp unused chỉ dọn sau khi có bằng chứng không được dùng.
- [x] **UI16.02** Hồi quy toàn bộ luồng CRM hiện hành, quyền, auth/error, sáng/tối và viewport; kiểm các điểm nối nhập→kho→bán→thu/hoàn→chốt/bàn giao.
- [x] **UI16.03** Dọn class/style trùng, bỏ override tạm không còn consumer, rà icon/spacing/thuật ngữ, accessibility và hiệu suất so baseline.
- [x] **UI16.04** Hoàn thiện ảnh/bằng chứng, cập nhật tài liệu và hướng dẫn vận hành, commit/push và xác minh remote; ghi rõ local/CI/production đã hoặc chưa kiểm.

## 6. Tiêu chí kiểm tra theo từng đợt

| Phạm vi | Kiểm tra tối thiểu |
|---|---|
| Token/layout/component chung | Build, Pint khi Blade/PHP đổi; snapshot sáng/tối, focus/Tab, header/sidebar; browser bootstrap/navigation/auth và 3 pilot; mở rộng module consumer thực sự bị ảnh hưởng |
| Nhóm màn nghiệp vụ | Feature/Livewire và Dusk hiện có của nhóm; loading/empty/validation/pending/stale/thành công; vai trò đủ/thiếu quyền và form nhiều dòng |
| Thay đổi tương tác dữ liệu | Giữ contract; chạy thêm các test replay/rollback/concurrency liên quan nếu đổi phần tương tác có thể ảnh hưởng gửi lệnh, không suy từ ảnh đẹp |
| Trước đóng UI16 | Build, Pint/PHPStan và bộ backend/browser theo quy định nghiệm thu CRM; so inventory cuối, đường dẫn nguồn/ảnh/export và kết quả bảo trì lỗi |

Tận dụng các test browser hiện hành: BootstrapTest, NavigationFeedbackTest, TwoSiteReadBrowsingTest, B03Test, OfficeWorkflowTest, ReceivingTest, OpeningAndShiftTest, Transfers/TransferReturns/TransferCompensationsTest; PaymentsFoundation, Checkout, SettlementCorrections, Refunds, CashClose, ReportsAndPermissions và CutoverAndCashOpeningTest. Từ04/12, các test web bán/thu/nhận/đếm cũ được thay bằng đọc/duyệt và từ chối tác nghiệp theo [ma trận kênh](docs/crm-office-workflow.md); API/action tiếp tục bảo vệ nghiệp vụ thực địa. Chạy theo module và mức ảnh hưởng; không chạy toàn bộ backend sau mỗi thay đổi chữ/màu nhỏ. Chỉ bổ sung test khi có hành vi/rủi ro thực tế chưa được bảo vệ, không viết test chỉ lặp lại class CSS.

Mốc hình ảnh chính:1440×900,1280×720,1024×768,768×1024,390×844. Rà320×640 và2560×1440 cho shell/component/nhóm có bảng rộng. Trên mobile có thể cuộn dọc; nút quan trọng phải tìm thấy và không bị sticky bar/bàn phím che. Không tràn ngang body; bảng có thể cuộn riêng. Nghiệm thu ảnh trên dữ liệu dài, số tiền lớn/âm, tên tiếng Việt dài và nhiều dòng; không chỉ fixture ngắn.

Không thêm truy vấn hoặc polling để phục vụ trang trí. Giữ polling visible/lazy loading/navigation feedback đang có. So số round-trip, query, chuyển màn và layout shift với baseline cùng môi trường; mọi tăng đáng kể phải có nguyên nhân và cách xử lý. Không tự thêm thư viện chart/animation/table hoặc virtualization khi chưa có nhu cầu được đo.

## 7. Cách triển khai, lưu mốc và hoàn tác

Mỗi phase có source phạm vi rõ, danh sách route/view đã chuyển, ảnh trước/sau và kết quả thực chạy. Sau hạng mục hoàn chỉnh thực hiện quy trình [Agent.md](Agent.md): cập nhật checklist UI/tiến độ/bằng chứng, kiểm diff, commit và push nhánh theo dõi; xác minh remote. Nếu tách nhánh triển khai thì dùng prefix `codex/`.

Chuyển từng nhóm màn qua component/token chung; tránh một đợt replace toàn bộ class của 155 Blade. Giữ dữ liệu/binding phía server; chỉ đổi class/structure hoặc component khi đã bảo toàn attribute và contract. Nếu cần sửa lỗi nghiệp vụ được phát hiện khi refactor, tách hạng mục và bằng chứng riêng để không trộn vào kết luận “chỉ đổi giao diện”.

Hoàn tác bằng revert commit UI liên quan và build lại assets, giữ lịch sử. Không reset database/ledger hoặc khôi phục SQL để hoàn tác CSS. Không tạo feature flag/migration database chỉ để rollout theme nếu chưa có lý do thực tế.

Test giao dịch dùng MySQL thử riêng theo guard của repository, đầy đủ schema hiện hành và đúng tài khoản/allowlist; không dùng database ứng dụng để demo hoặc seed ảnh. Các lượt inventory/preview không giao dịch có thể dùng môi trường metadata riêng như lần lập plan này; không dùng kết quả đó thay nghiệm thu nghiệp vụ MySQL.

Chỉ backup SQL khi database ứng dụng thực sự thay đổi theo Agent.md. Thay source UI/tài liệu hoặc dữ liệu trên database thử không tự làm phát sinh backup nguồn. Với lần lập kế hoạch này: **0 query khi kiểm kê, không đổi database, không tạo SQL backup**.

## 8. Trạng thái bàn giao

UI00–UI16 đã hoàn thành45/45 hạng mục local; inventory cuối đối chiếu147 route và162 view/component. Ảnh, test, giới hạn kiểm tra và backup nguồn được ghi tại [UI16](docs/evidence/UI16-final-review-20261204.md). Các mốc UI00–UI15 ở trên là bằng chứng từng nhóm, không cộng lại thành số test duy nhất.

Dùng [hướng dẫn giao diện](docs/ui-guide.md) và [vận hành](docs/operations.md) để build/phát hành/hoàn tác. CI tự động vẫn tạm dừng; production chưa triển khai hoặc kiểm trong đợt refactor. Checklist nghiệp vụ210/278 và Flutter0/68 giữ nguyên.
