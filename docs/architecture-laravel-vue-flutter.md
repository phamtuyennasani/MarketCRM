# Kiến trúc đích: Laravel backend, Vue.js CRM, Flutter mobile

Quyết định ngày 04/12/2026 của người dùng: **Backend Laravel · CRM Vue.js · App mobile Flutter**. Backend hiện có Office REST API với session cookie/CSRF, ràng buộc sạp độc lập, tác nghiệp Admin và trả hàng cấn nợ trước; giao diện legacy đã được thu hồi. Chưa dựng ứng dụng Vue hoặc Flutter; kết quả backend, nghiệm thu giao diện và thử thiết bị là ba phạm vi riêng. Theo dõi đợt đối chiếu hiện hành tại checklist `ALIGN` trong [plan kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md).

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

## Quyết định tích hợp đã chốt (cập nhật 04/12/2026)

Người dùng đã chốt triển khai **hoàn thiện backend trước, xóa toàn bộ giao diện cũ** với mô hình tích hợp sau:

- **Tích hợp CRM Vue ↔ Laravel:** **REST JSON API thuần cho Vue SPA** dưới tiền tố `/api/office/v1/*`, tách biệt hoàn toàn với `/api/v1/*` của Flutter (`auth.device`).
- **Xác thực CRM Vue:** **Sanctum SPA Cookie + CSRF** (dùng session trình duyệt chuẩn, đăng nhập bằng `username` + mật khẩu; tự động thu hồi qua `sessions` khi đổi quyền/sạp/khóa tài khoản; không cấp hoặc yêu cầu `AuthDevice` cho web Admin).
- **Thu hồi giao diện cũ:** đã xóa toàn bộ `app/Livewire/`, `resources/views|css|js/`, `routes/*-crm.php`, `routes/settings.php`, `app/Support/Crm/`, `app/Actions/Fortify/`, `tests/Browser/`, test UI cũ, script Dusk và gỡ các gói `livewire/livewire`, `livewire/flux`, `livewire/blaze`, `laravel/chisel`, `laravel/fortify`, `laravel/dusk` cùng `backend/package.json` để đưa `backend/` về lõi Laravel API + Domain sạch trước khi hoàn thiện nghiệp vụ mới và dựng Vue SPA ở bước sau.
- **Chưa chốt ở phía frontend Vue:** phiên bản Vue, UI kit, state/router và cấu trúc thư mục/deploy của ứng dụng Vue SPA — sẽ chốt khi hoàn tất backend.

Hướng sáng, tinh gọn, xanh trầm và mẫu/tokens cũ vẫn là tham khảo khi bước sang thiết kế giao diện Vue sau khi xong backend.

## Trả hàng và hoàn tiền: cấn nợ trước

[Quy tắc trả/hoàn hiện hành](crm-counter-returns.md): R là giá trị đúng dòng/kg trả theo đơn gốc; D là nợ hiện tại hợp lệ của khách tại sạp bán gốc. Laravel tính **C = min(R, D)**, **F = R − C**, **nợ sau = D − C**; không cấn chéo sạp hoặc giới hạn bằng nợ/tiền đã trả lúc mua của riêng đơn. Thay toàn bộ cơ chế chia F/C thủ công và trạng thái chờ KH trước đó.

Nhân viên có quyền xử lý trên Flutter tại sạp gốc, không đợi Admin duyệt thường lệ như yêu cầu trước khi tạm chờ KH. CRM Vue tra cứu/quản lý lịch sử và đối soát: đơn/dòng/lượng trả, R, nợ trước/C/nợ sau, tiền phải hoàn/đã chi/còn lại, phiếu chi, người/thời điểm/lý do. Cấn nợ không là thu tiền; chỉ thực giao tiền mới ghi quỹ chi, không lấy khoản phải hoàn làm tiền đã chi.

Laravel đã có preview và ghi sổ `DEBT_FIRST`, khóa tài khoản/version/idempotency cùng lịch sử nợ–trả–phải hoàn. Cách chia đã ghi sổ giữ nguyên; hồ sơ cũ giữ chính sách `LEGACY_MANUAL_SPLIT`, không tự tính lại/duyệt/chi. Contract hiện hành ở [hai OpenAPI và API handoff](api-handoff.md); kiểm chứng theo revision bàn giao, tách khỏi màn Vue và client Flutter chưa xây dựng.

## Kế hoạch chuyển tiếp

| Giai đoạn | Đầu ra cần có trước giai đoạn kế |
|---|---|
| VUE-01 Đối chiếu phạm vi và kiến trúc | REST JSON cho Vue SPA và Sanctum cookie/CSRF đã chốt; tiếp tục mapping URL/quyền/contract, chọn cấu trúc frontend/deploy và xác nhận các phần còn áp dụng |
| VUE-02 Hợp đồng Laravel cho CRM | Office/Field API đã có query/command, decimal/version/error/unknown, assets/export/upload và cấn nợ trước; kiểm chứng phạm vi hiện hành theo checklist ALIGN trước nối màn |
| VUE-03 Thiết kế Vue và foundation | Review lại shell/navigation, table/form/record/report, light/dark/responsive, trạng thái tải/rỗng/lỗi/validation/pending/stale; auth/session và các màn mẫu có dữ liệu thử. Chưa tái dùng acceptance Livewire làm bằng chứng Vue |
| VUE-04 Pilot nghiệp vụ đã chốt | Tồn gộp sản phẩm/sạp, nhân viên một sạp, nhập Admin/giá, điều chỉnh lịch sử; Laravel kiểm nguồn/quyền/lượng. Trả/hoàn cần contract mới và bằng chứng server/API + màn lịch sử CRM trước nghiệm thu riêng Flutter |
| VUE-05 Chuyển module và nghiệm thu | Danh mục/quản lý/tra cứu/báo cáo, gồm lịch sử trả/cấn nợ/hoàn; component/API/browser/integration/accessibility/build và hồi quy phù hợp. Giữ dữ liệu/quyền/số liệu, lịch sử transfer chỉ đọc theo phương án riêng |
| VUE-06 Rollout và chuyển tiếp | Giao diện/dependency legacy đã gỡ ở backend; chốt deployment Vue, URL liên kết chứng từ/private asset, fallback/rollback không reset database và kiểm không khôi phục writer cũ |

Đây là kế hoạch chuyển tiếp giao diện. Backend có implementation cho các hợp đồng trên; không suy ra các giai đoạn Vue đã nghiệm thu hoặc tự bắt đầu cài Vue từ việc đồng bộ plan.

## Baseline và bằng chứng

Tại checkpoint rà soát đầu ngày 04/12, `backend/` còn Livewire/Blade/Flux và chưa có Vue; đó là inventory lịch sử. Từ commit `e555168`, backend đã bỏ source/dependency UI legacy và `backend/package.json`, giữ Laravel API/domain. Không dùng inventory cũ để dựng lại giao diện. Thay đổi UI chưa commit ở workspace khác không tự được đưa vào đợt bảo trì backend.

Giữ B **210/278**, RW **13/46**, Flutter **0/68**, 149 mã nghiệm thu và 18 dòng rủi ro lịch sử để truy vết; chúng không là tỷ lệ hoàn tất/mẫu số của Vue hoặc trả/hoàn mới. API/domain/ledger test cũ chỉ dùng cho phần còn áp dụng ở đúng revision; Livewire/Dusk/ảnh/tokens cũ không chứng minh Vue chạy. Cần ma trận công việc/tiêu chí mới trước nghiệm thu, không tự tick hoặc đổi DAT từ sửa tài liệu.

[Tiến độ](implementation-progress.md); [bằng chứng cập nhật kiến trúc](evidence/CRM-vue-architecture-plan-20261204.md).
