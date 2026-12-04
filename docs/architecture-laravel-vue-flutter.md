# Kiến trúc đích: Laravel backend, Vue.js CRM, Flutter mobile

Quyết định ngày 04/12/2026 của người dùng: **Backend Laravel · CRM Vue.js · App mobile Flutter**. Phần **trả hàng/hoàn tiền chờ khách hàng chốt**. Đây là cập nhật plan, chưa triển khai Vue, thay source, migrate hoặc nghiệm thu kiến trúc mới.

## Phân chia trách nhiệm đã chốt

| Thành phần | Trách nhiệm |
|---|---|
| Laravel backend | Domain action/query, xác thực/phân quyền/sạp, validation, transaction/ledger, FIFO, số lượng/tiền chính xác, idempotency/version/concurrency, báo cáo và hợp đồng phục vụ CRM/mobile |
| Vue.js CRM | Giao diện quản lý văn phòng: sạp, sản phẩm/NCC, nhân viên một sạp, nhập kho Admin, giá vốn/giá bán dự kiến theo lô, tồn gộp/điều chỉnh có lịch sử, khách sỉ, thống kê và công nợ. Gọi hợp đồng Laravel được phép; không trực tiếp ghi database hoặc tự quyết quyền/giới hạn tại client |
| Flutter mobile | Giao diện tác nghiệp tại sạp trong phạm vi đã chốt; dùng backend Laravel. Trả/hoàn vẫn CHO_KH_CHOT, không triển khai theo phương án duyệt Admin hoặc xác nhận nhân viên trước đây |
| Database | Giữ schema/dữ liệu nguồn và bất biến hiện có cho phần còn áp dụng; mọi thay đổi tương lai có migration/proof và kế hoạch kiểm riêng. Đổi frontend không là lý do reset/seed/xóa dữ liệu |

```mermaid
flowchart LR
  CRM[Vue.js CRM quản lý] --> BE[Laravel backend]
  APP[Flutter tại sạp] --> BE
  BE --> DB[(MySQL hiện có)]
```

Giữ CRM là hệ thống quản lý, mặc định xem tổng trong quyền và lọc theo sạp tại trang. Không có POS, bộ chọn sạp thao tác hoặc kỳ/ca/chế độ trên header. Admin vẫn nhập kho trực tiếp/điều chỉnh tồn có chứng từ; nhân viên một sạp. Danh mục chung, tồn/lô/FIFO riêng từng sạp; không có điều chuyển giữa sạp theo [phạm vi sạp độc lập](crm-independent-sites.md).

## Những quyết định chưa chốt

Người dùng mới chốt ba công nghệ; **chưa chốt** cách tích hợp Vue với Laravel (SPA qua API hoặc Inertia), cấu trúc repo/deploy/domain, phiên bản Vue/thư viện UI/state/router và bộ công cụ kiểm frontend. Chốt các lựa chọn này từ source/contract và nhu cầu vận hành trước khi code, không coi chúng là yêu cầu đã được duyệt. Backend giữ dependency đang có cho tới khi có hạng mục triển khai phù hợp.

Xác thực CRM phải thiết kế theo cách tích hợp đã chọn: kiểm session/cookie/CSRF/CORS nếu có và scope phía Laravel, logout/revoke/expired state. API Flutter hiện có token thiết bị/AuthDevice không được tự đổi thành chấp nhận cookie CRM hoặc mở web bán hàng. Nếu bổ sung transport/endpoint Office cho Vue, tái sử dụng action/query/domain và kiểm actor/kênh/quyền tại server, không sao chép thuật toán hoặc dùng token thiết bị Flutter giả cho Admin.

Hướng sáng, tinh gọn, xanh trầm và mẫu/tokens cũ là **tham khảo của đợt Livewire**, cần xác định/review lại giao diện Vue. Không coi Flux/Blade/wire/resolver hoặc file CSS cũ là component contract bắt buộc của Vue. Trước UI rộng phải có màn mẫu, trạng thái thật và review thiết kế mới.

## Trả hàng và hoàn tiền: CHO_KH_CHOT

Theo [trạng thái trả/hoàn](crm-counter-returns.md), chưa chốt quy trình, người xác nhận, có/không phê duyệt, cách chia tiền hoàn/giảm nợ khi trả một phần hoặc đã thu nợ về sau, trạng thái và ngoại lệ. Hai phương án trước (Admin duyệt hoặc nhân viên xử lý ngay) chỉ là đề xuất lịch sử. Không mặc định F/C thủ công, cấn nợ trước, chia tỷ lệ hoặc phân bổ khoản thu vào đơn; không dùng “tiếp tục” trước đây để chốt thay khách hàng.

Không code/rollout/migrate/nghiệm thu chức năng trả/hoàn hoặc tạo nút/API ghi mới cho nó trước khi có quyết định. Có thể rà source/đọc hồ sơ để xác định câu hỏi và tác động; bảo toàn hồ sơ/ledger/phiếu chi cũ, không tự approve/post/chi hoặc sửa nợ. Các nghiệp vụ độc lập đã chốt vẫn tiếp tục lập kế hoạch; không dừng toàn bộ CRM chỉ vì phần này chờ.

## Kế hoạch chuyển tiếp

| Giai đoạn | Đầu ra cần có trước giai đoạn kế |
|---|---|
| VUE-01 Đối chiếu phạm vi và kiến trúc | Xác nhận module độc lập còn áp dụng, tách trả/hoàn đang chờ; chọn cách tích hợp/deploy/auth và cấu trúc frontend từ source; mapping URL/quyền/contract và chiến lược chuyển tiếp |
| VUE-02 Hợp đồng Laravel cho CRM | Query/command Office đúng kênh/role/sạp, pagination/filter/as-of, decimal/null/version, validation/error, unknown/request lookup, private asset/export, upload và tương thích Flutter. Có test server cho từng hợp đồng trước khi nối màn |
| VUE-03 Thiết kế Vue và foundation | Review lại shell/navigation, table/form/record/report, light/dark/responsive, trạng thái tải/rỗng/lỗi/validation/pending/stale; auth/session và các màn mẫu có dữ liệu thử. Chưa tái dùng acceptance Livewire làm bằng chứng Vue |
| VUE-04 Pilot nghiệp vụ đã chốt | Tồn gộp sản phẩm/sạp, quản lý nhân viên một sạp, nhập kho trực tiếp/giá, điều chỉnh tồn có lịch sử/ghi chú; Laravel vẫn kiểm nguồn/quyền/sạp/số lượng. Không có pilot trả/hoàn đang chờ |
| VUE-05 Chuyển module và nghiệm thu | Migrate danh mục/quản lý/tra cứu/báo cáo độc lập theo mapping; component/API/browser/integration/accessibility/build và hồi quy backend phù hợp. Giữ dữ liệu, quyền và số liệu khớp; lịch sử transfer chỉ đọc theo phương án riêng |
| VUE-06 Rollout và thu hồi legacy | Chốt cách phục vụ URL/asset/auth cũ, liên kết/chứng từ/private asset và fallback/rollback không reset database; chỉ gỡ dependency/view/livewire sau khi đủ consumer/test và được giao triển khai |

Đây là thứ tự kế hoạch, **chưa có giai đoạn nào được nghiệm thu**. Không bắt đầu cài Vue hoặc tiếp tục code UI trong lượt cập nhật này.

## Baseline và bằng chứng

Source đang có Laravel/Livewire/Blade/Flux trong `backend/`; đọc package metadata xác nhận chưa có dependency Vue trong `backend/package.json` tại mốc rà soát. Các thay đổi UI chưa commit của đợt cũ được giữ nguyên, không stage hoặc chuyển đổi tự động. Không gỡ package, đổi config/lock/JSON/source chỉ vì plan đổi stack.

Giữ B **210/278**, RW **13/46**, Flutter **0/68**, 149 mã nghiệm thu và 18 dòng rủi ro lịch sử để truy vết; chúng không là tỷ lệ hoàn tất/mẫu số của Vue hoặc trả/hoàn mới. API/domain/ledger test cũ chỉ dùng cho phần còn áp dụng ở đúng revision; Livewire/Dusk/ảnh/tokens cũ không chứng minh Vue chạy. Cần ma trận công việc/tiêu chí mới trước nghiệm thu, không tự tick hoặc đổi DAT từ sửa tài liệu.

[Tiến độ](implementation-progress.md); [bằng chứng cập nhật kiến trúc](evidence/CRM-vue-architecture-plan-20261204.md).
