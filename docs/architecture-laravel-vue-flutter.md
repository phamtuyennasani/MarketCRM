# Kiến trúc đích: Laravel backend, Vue.js CRM, Flutter mobile

Quyết định ngày 04/12/2026 của người dùng: **Backend Laravel · CRM Vue.js · App mobile Flutter**. Ngày **05/12/2026**, người dùng chọn **Laravel Inertia + Vue** và giao dựng trước màn đăng nhập, quên mật khẩu. Lát cắt xác thực dùng Inertia 3, Vue 3, Vite/TypeScript và CSS xanh trầm riêng theo Stitch; ngày06/12 bổ sung shell/trang chính/tra cứu tồn theo UI-STOCK, còn các module khác và client Flutter chưa triển khai. Backend giữ Office REST API, ràng buộc sạp độc lập, tác nghiệp Admin và trả hàng cấn nợ trước; UI legacy đã được thu hồi. Kết quả backend, nghiệm thu giao diện và thử thiết bị là ba phạm vi riêng. Theo dõi backend tại checklist `ALIGN`, frontend xác thực tại `UI-AUTH` trong [plan kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md).

## Phân chia trách nhiệm đã chốt

| Thành phần | Trách nhiệm |
|---|---|
| Laravel backend | Domain action/query, xác thực/phân quyền/sạp, validation, transaction/ledger, FIFO, số lượng/tiền chính xác, idempotency/version/concurrency, báo cáo và hợp đồng phục vụ CRM/mobile |
| Vue.js CRM | Giao diện quản lý văn phòng: sạp, sản phẩm/NCC, nhân viên một sạp, nhập kho Admin, giá vốn/giá bán dự kiến theo lô, tồn gộp/điều chỉnh có lịch sử, khách sỉ, thống kê và công nợ. Gọi hợp đồng Laravel được phép; không trực tiếp ghi database hoặc tự quyết quyền/giới hạn tại client |
| Flutter mobile | Tác nghiệp tại sạp theo quyền; nhận trả từng sản phẩm/kg, xem cấn nợ trước/phần dư hoàn tiền mặt do Laravel tính và ghi nhận chi thực tế, không đợi Admin duyệt thường lệ |
| Database | Giữ schema/dữ liệu nguồn và bất biến hiện có cho phần còn áp dụng; mọi thay đổi tương lai có migration/proof và kế hoạch kiểm riêng. Đổi frontend không là lý do reset/seed/xóa dữ liệu |

```mermaid
flowchart LR
  CRM[Vue.js CRM quản lý] --> BE[Laravel backend]
  APP[Flutter tại sạp] --> BE
  BE --> DB[(MySQL hiện có)]
```

Giữ CRM là hệ thống quản lý, mặc định xem tổng trong quyền và lọc theo sạp tại trang. Không có POS, bộ chọn sạp thao tác hoặc kỳ/ca/chế độ trên header. Admin vẫn nhập kho trực tiếp/điều chỉnh tồn có chứng từ; nhân viên một sạp. Danh mục chung, tồn/lô/FIFO riêng từng sạp; không có điều chuyển giữa sạp theo [phạm vi sạp độc lập](crm-independent-sites.md).

## Quyết định tích hợp đã chốt (cập nhật 05/12/2026)

Quyết định **hoàn thiện backend trước, xóa toàn bộ giao diện cũ** ngày 04/12 được giữ làm mốc lịch sử. Yêu cầu mới ngày 05/12 bắt đầu frontend xác thực bằng Laravel Inertia + Vue:

- **Tích hợp CRM Vue ↔ Laravel:** **Inertia 3 + Vue 3** trong `backend/`, Laravel sở hữu web route/controller và props, Vite build TypeScript/Vue. Root Blade mới chỉ nạp Inertia, không khôi phục UI legacy. CSS riêng theo thiết kế Stitch xanh trầm, chưa dùng UI kit; chưa cần Vue Router hoặc Pinia riêng cho lát cắt xác thực.
- **Xác thực CRM Vue:** session guard **`web` + CSRF**, đăng nhập bằng `username` + mật khẩu; khôi phục mật khẩu qua email/token của Laravel. Giữ kiểm active/2FA và thu hồi phiên khi đổi mật khẩu/quyền/sạp/khóa tài khoản; không cấp hoặc yêu cầu `AuthDevice` cho web. Luồng Inertia có validation và flash riêng, không đổi JSON contract của Office API.
- **API hiện có:** giữ `/api/office/v1/*` (**177 operation**, Sanctum cookie/CSRF) và `/api/v1/*` (**210 operation**, PAT/`auth.device` cho Flutter). Triển khai auth UI không thêm lệnh nghiệp vụ, không nới quyền hoặc thay contract hai kênh.
- **Thu hồi giao diện cũ:** tại mốc 04/12 đã xóa `app/Livewire/`, `resources/views|css|js/`, `routes/*-crm.php`, `routes/settings.php`, `app/Support/Crm/`, `app/Actions/Fortify/`, `tests/Browser/`, test UI cũ, script Dusk và gỡ các gói `livewire/livewire`, `livewire/flux`, `livewire/blaze`, `laravel/chisel`, `laravel/fortify`, `laravel/dusk` cùng package frontend cũ. Lát cắt auth ngày 05/12 tạo lại resources/package cho Inertia mới; không tái sử dụng UI hoặc writer legacy.
- **Phạm vi triển khai hiện tại (06/12):** foundation, xác thực/khôi phục mật khẩu, shell CRM, trang chính và tồn gộp sản phẩm/sạp theo `UI-STOCK`. Các màn nhập/điều chỉnh kho, module quản lý khác, dashboard nghiệp vụ, deployment production và nghiệm thu toàn CRM còn chờ; kết quả build/test/browser và giới hạn fixture được ghi riêng trong tiến độ/bằng chứng.

Hướng sáng, tinh gọn, xanh trầm theo Stitch được áp dụng cho auth mới; mẫu/tokens cũ chỉ là tham khảo, không phải source frontend được phục hồi.

## Trả hàng và hoàn tiền: cấn nợ trước

[Quy tắc trả/hoàn hiện hành](crm-counter-returns.md): R là giá trị đúng dòng/kg trả theo đơn gốc; D là nợ hiện tại hợp lệ của khách tại sạp bán gốc. Laravel tính **C = min(R, D)**, **F = R − C**, **nợ sau = D − C**; không cấn chéo sạp hoặc giới hạn bằng nợ/tiền đã trả lúc mua của riêng đơn. Thay toàn bộ cơ chế chia F/C thủ công và trạng thái chờ KH trước đó.

Nhân viên có quyền xử lý trên Flutter tại sạp gốc, không đợi Admin duyệt thường lệ như yêu cầu trước khi tạm chờ KH. CRM Vue tra cứu/quản lý lịch sử và đối soát: đơn/dòng/lượng trả, R, nợ trước/C/nợ sau, tiền phải hoàn/đã chi/còn lại, phiếu chi, người/thời điểm/lý do. Cấn nợ không là thu tiền; chỉ thực giao tiền mới ghi quỹ chi, không lấy khoản phải hoàn làm tiền đã chi.

Laravel đã có preview và ghi sổ `DEBT_FIRST`, khóa tài khoản/version/idempotency cùng lịch sử nợ–trả–phải hoàn. Cách chia đã ghi sổ giữ nguyên; hồ sơ cũ giữ chính sách `LEGACY_MANUAL_SPLIT`, không tự tính lại/duyệt/chi. Contract hiện hành ở [hai OpenAPI và API handoff](api-handoff.md); kiểm chứng theo revision bàn giao, tách khỏi màn Vue và client Flutter chưa xây dựng.

## Kế hoạch chuyển tiếp

| Giai đoạn | Đầu ra cần có trước giai đoạn kế |
|---|---|
| VUE-01 Đối chiếu phạm vi và kiến trúc | Inertia 3 + Vue 3/Vite/TypeScript đã được chọn ngày 05/12 cho frontend mới; auth dùng session/CSRF. Giữ Office REST và mobile API, tiếp tục mapping URL/quyền/contract và deployment trước từng module |
| VUE-02 Hợp đồng Laravel cho CRM | Office/Field API đã có query/command, decimal/version/error/unknown, assets/export/upload và cấn nợ trước; kiểm chứng phạm vi hiện hành theo checklist ALIGN trước nối màn |
| VUE-03 Thiết kế Vue và foundation | Review lại shell/navigation, table/form/record/report, light/dark/responsive, trạng thái tải/rỗng/lỗi/validation/pending/stale; auth/session và các màn mẫu có dữ liệu thử. Chưa tái dùng acceptance Livewire làm bằng chứng Vue |
| VUE-04 Pilot nghiệp vụ đã chốt | Tồn gộp sản phẩm/sạp, nhân viên một sạp, nhập Admin/giá, điều chỉnh lịch sử; Laravel kiểm nguồn/quyền/lượng. Trả/hoàn cần contract mới và bằng chứng server/API + màn lịch sử CRM trước nghiệm thu riêng Flutter |
| VUE-05 Chuyển module và nghiệm thu | Danh mục/quản lý/tra cứu/báo cáo, gồm lịch sử trả/cấn nợ/hoàn; component/API/browser/integration/accessibility/build và hồi quy phù hợp. Giữ dữ liệu/quyền/số liệu, lịch sử transfer chỉ đọc theo phương án riêng |
| VUE-06 Rollout và chuyển tiếp | Giao diện/dependency legacy đã gỡ ở backend; chốt deployment Vue, URL liên kết chứng từ/private asset, fallback/rollback không reset database và kiểm không khôi phục writer cũ |

Đây là kế hoạch chuyển tiếp giao diện. Ngày 06/12 người dùng giao tiếp tục UI/UX Vue theo yêu cầu dự án: sau `UI-AUTH`, triển khai `UI-STOCK` gồm shell CRM, trang chính và tra cứu tồn gộp theo sản phẩm/sạp. Dùng read model `InventoryQuery::productBalancesForSites`, quyền `stock.view`, session/CSRF hiện hành và bộ lọc cục bộ. Các route web `/crm/inventory`, `/crm/inventory/data`, `/crm/inventory/sites` không thay contract Office/mobile. Kiểm chứng từng lát cắt không đóng toàn bộ VUE-01–VUE-06; nhập/điều chỉnh kho, các module khác và production vẫn cần triển khai/kiểm chứng riêng.

## Baseline và bằng chứng

Tại checkpoint rà soát đầu ngày 04/12, `backend/` còn Livewire/Blade/Flux và chưa có Vue; đó là inventory lịch sử. Từ commit `e555168`, backend đã bỏ source/dependency UI legacy và `backend/package.json`, giữ Laravel API/domain. Không dùng inventory cũ để dựng lại giao diện. Thay đổi UI chưa commit ở workspace khác không tự được đưa vào đợt bảo trì backend.

Giữ B **210/278**, RW **13/46**, Flutter **0/68**, 149 mã nghiệm thu và 18 dòng rủi ro lịch sử để truy vết; chúng không là tỷ lệ hoàn tất/mẫu số của Vue hoặc trả/hoàn mới. API/domain/ledger test cũ chỉ dùng cho phần còn áp dụng ở đúng revision; Livewire/Dusk/ảnh/tokens cũ không chứng minh Vue chạy. Cần ma trận công việc/tiêu chí mới trước nghiệm thu, không tự tick hoặc đổi DAT từ sửa tài liệu.

[Tiến độ](implementation-progress.md); [bằng chứng cập nhật kiến trúc](evidence/CRM-vue-architecture-plan-20261204.md).
