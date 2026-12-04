# Kiến trúc đích: Laravel backend, Vue.js CRM, Flutter mobile

Quyết định ngày 04/12/2026 của người dùng: **Backend Laravel · CRM Vue.js · App mobile Flutter**. KH đã chốt **trả hàng ưu tiên cấn nợ, phần dư hoàn tiền mặt; lưu lịch sử cho CRM**. Đây là cập nhật plan, chưa triển khai Vue, thay source, migrate hoặc nghiệm thu kiến trúc mới.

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

Laravel giữ nguồn/scope/version, khóa tài khoản, idempotency và transaction/ledger nhất quán. Cách chia đã ghi sổ và lịch sử giữ nguyên; không tự tính lại/duyệt/chi dữ liệu cũ. Chi tiết trạng thái/contract/quyền/sửa sai và chuyển tiếp cần thiết kế/kiểm trước triển khai. Quy tắc tài chính và yêu cầu lịch sử đã chốt; cập nhật plan không chứng minh code đang chạy.

## Kế hoạch chuyển tiếp

| Giai đoạn | Đầu ra cần có trước giai đoạn kế |
|---|---|
| VUE-01 Đối chiếu phạm vi và kiến trúc | Xác nhận module còn áp dụng và cấn nợ trước/lịch sử trả đã chốt; chọn tích hợp/deploy/auth/cấu trúc frontend từ source, mapping URL/quyền/contract và chuyển tiếp |
| VUE-02 Hợp đồng Laravel cho CRM | Query/command Office và Field đúng kênh/role/sạp, decimal/version/error/unknown, assets/export/upload; thiết kế và kiểm công thức cấn nợ trước, lịch sử nợ–trả–chi cùng tương thích Flutter trước nối màn |
| VUE-03 Thiết kế Vue và foundation | Review lại shell/navigation, table/form/record/report, light/dark/responsive, trạng thái tải/rỗng/lỗi/validation/pending/stale; auth/session và các màn mẫu có dữ liệu thử. Chưa tái dùng acceptance Livewire làm bằng chứng Vue |
| VUE-04 Pilot nghiệp vụ đã chốt | Tồn gộp sản phẩm/sạp, nhân viên một sạp, nhập Admin/giá, điều chỉnh lịch sử; Laravel kiểm nguồn/quyền/lượng. Trả/hoàn cần contract mới và bằng chứng server/API + màn lịch sử CRM trước nghiệm thu riêng Flutter |
| VUE-05 Chuyển module và nghiệm thu | Danh mục/quản lý/tra cứu/báo cáo, gồm lịch sử trả/cấn nợ/hoàn; component/API/browser/integration/accessibility/build và hồi quy phù hợp. Giữ dữ liệu/quyền/số liệu, lịch sử transfer chỉ đọc theo phương án riêng |
| VUE-06 Rollout và thu hồi legacy | Chốt cách phục vụ URL/asset/auth cũ, liên kết/chứng từ/private asset và fallback/rollback không reset database; chỉ gỡ dependency/view/livewire sau khi đủ consumer/test và được giao triển khai |

Đây là thứ tự kế hoạch, **chưa có giai đoạn nào được nghiệm thu**. Không bắt đầu cài Vue hoặc tiếp tục code UI trong lượt cập nhật này.

## Baseline và bằng chứng

Source đang có Laravel/Livewire/Blade/Flux trong `backend/`; đọc package metadata xác nhận chưa có dependency Vue trong `backend/package.json` tại mốc rà soát. Các thay đổi UI chưa commit của đợt cũ được giữ nguyên, không stage hoặc chuyển đổi tự động. Không gỡ package, đổi config/lock/JSON/source chỉ vì plan đổi stack.

Giữ B **210/278**, RW **13/46**, Flutter **0/68**, 149 mã nghiệm thu và 18 dòng rủi ro lịch sử để truy vết; chúng không là tỷ lệ hoàn tất/mẫu số của Vue hoặc trả/hoàn mới. API/domain/ledger test cũ chỉ dùng cho phần còn áp dụng ở đúng revision; Livewire/Dusk/ảnh/tokens cũ không chứng minh Vue chạy. Cần ma trận công việc/tiêu chí mới trước nghiệm thu, không tự tick hoặc đổi DAT từ sửa tài liệu.

[Tiến độ](implementation-progress.md); [bằng chứng cập nhật kiến trúc](evidence/CRM-vue-architecture-plan-20261204.md).
