# B14 — bản lưu backend lịch sử

Checkpoint ngày 03/12/2026 của bản nháp B14 chưa áp dụng, chưa chạy migration hoặc kiểm thử tích hợp. Thư mục chỉ dùng tra cứu lịch sử; backend hiện hành nằm ở `../../backend`, hợp đồng API hiện hành ở `../../docs/openapi.yaml`. Không chép bản nháp trở lại runtime hoặc dùng nó để đánh dấu checklist hiện hành hoàn tất.

Ngày 05/12/2026 đã xóa 19 file UI legacy: 5 component Livewire, 11 template Blade, route `payments-crm.php` và 2 test chỉ kiểm UI (`CheckoutFieldsTest`, `UiTest`). Còn 57 file payload lịch sử: 56 file backend và 1 OpenAPI nháp. Domain/action/query/model, migration, API và các test backend được giữ nguyên byte; archive không có entry point UI.

Bản đầy đủ 76 file tại checkpoint, gồm phần UI đã thu hồi, vẫn tra được qua Git revision `80eb2bf75f715098072664bc3dcb12448da26f45`, dưới đường dẫn `drafts/b14/`. Ví dụ: `git show 80eb2bf:drafts/b14/backend/routes/payments-crm.php`. Đây là tham chiếu lịch sử, không phải hướng dẫn phục hồi UI.

[manifest.json](manifest.json) giữ các SHA, danh sách file, lint và trạng thái kiểm thử của checkpoint gốc, kể cả đường dẫn UI đã xóa. Mục `current_archive` mô tả phạm vi còn lưu và danh sách đã thu hồi; các con số và kết quả còn lại trong manifest thuộc thời điểm 03/12/2026. Không dùng manifest gốc như danh sách file bắt buộc phải có hiện tại. [Bằng chứng chuẩn bị](../../docs/evidence/B14-isolated-draft-preparation-20261203.md) cũng chỉ chứng minh checkpoint đó.

Khi tham khảo backend nháp, đối chiếu với [kiến trúc hiện hành](../../docs/architecture-laravel-vue-flutter.md), [hợp đồng B14 lịch sử](../../docs/b14-payments-checkout-contract.md) và [tiến độ](../../docs/implementation-progress.md). Review diff và hash trước khi sử dụng ý tưởng còn phù hợp; không nới guard, phục hồi Livewire/Blade, chép đè source hoặc chạy migration trên database nguồn. Thay đổi backend mới phải có kiểm tra static/unit/API/transaction/concurrency phù hợp trên database test biệt lập.

Archive không có `.env`, credential, SQL hoặc khóa ứng dụng và nằm ngoài Composer autoload, Laravel migration paths cùng các testsuite hiện hành. Các công cụ UI cũ tại `scripts/ui/` và test tool browser có helper đã thu hồi cũng được xóa; tài liệu thiết kế, prototype và bằng chứng lịch sử vẫn được giữ.
