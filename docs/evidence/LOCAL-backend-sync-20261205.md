# Đồng bộ local với main và dọn UI cũ — 05/12/2026

## Phạm vi

Thực hiện theo yêu cầu đồng bộ thư mục `MarketCRM` local với `main` mới nhất và xóa UI cũ còn sót. Checkout ban đầu tại `5bfac45cdb4ad35cca8fedac83dcb2fc66d590ac`; fetch xác nhận `origin/main` tại `80eb2bf75f715098072664bc3dcb12448da26f45`. Sau khi kiểm kê thay đổi UI, checkout được fast-forward lên revision này. Commit chứa biên bản bổ sung phần dọn source/tool UI còn theo dõi trên main và checklist LOCAL01.

Kết quả máy đọc nằm tại [JSON kiểm chứng](LOCAL-backend-sync-20261205-results.json). Mốc này giữ nguyên B210/278, RW13/46, Flutter0/68 và ALIGN8/8.

## Đã dọn

- Bỏ 46 thay đổi UI chưa commit, xóa 108 file UI untracked đã kiểm kê. Hai file còn tồn tại trên main được đưa về đúng nội dung main trước fast-forward; không chép UI local vào backend mới.
- Xóa 19 file UI trong draft B14: 5 component Livewire, 11 Blade, 1 route CRM và 2 test UI. Giữ 57 payload backend/OpenAPI nguyên byte, cập nhật README và manifest để phân biệt archive hiện tại với checkpoint lịch sử tại revision `80eb2bf`.
- Xóa 7 script `scripts/ui/*.py` chỉ phục vụ UI cũ và test tool browser có helper đã thu hồi. Bỏ job browser, Node/npm/build và database browser khỏi workflow backend; giữ Composer, PHP/MySQL, guard, static/unit/feature/concurrency/reconcile và artifact backend. Trigger vẫn chỉ là `workflow_dispatch`.
- Dọn node_modules, public build/fonts, cache package/provider cũ, compiled Blade/Livewire/Blaze, Debugbar runtime và ảnh/log browser cũ. Giữ `.gitignore`/`.gitkeep` đang được theo dõi.
- Dọn runtime UI theo allowlist, gồm starter Laravel12, draft Livewire/Blade, browser profile/binary, UI performance/gallery và helper cũ. Trong 5 snapshot release hỗn hợp, chỉ xóa source/route/test/tool/asset UI và dependency vendor cũ có Livewire; giữ Git history, backend, cấu hình riêng, SQL, manifest và backup. Phần kiểm kê cuối gồm 277 mục / 1.953 file source UI và 5 vendor directory; kiểm hash xác nhận 100 file backend hỗn hợp được giữ nguyên. Tổng các lượt dọn runtime là 2.115 mục file/thư mục, không phải số file đệ quy.
- Cài Composer theo lockfile bằng PHP8.4 với `--no-scripts`, rồi tạo lại package discovery với kết nối DB bị chặn. Installed versions khớp toàn bộ 132 package; không còn Livewire/Flux/Fortify/Dusk/Chisel/Passkeys. Debugbar vẫn là dev dependency hợp lệ trong lockfile main.

Tài liệu kiến trúc, plan thiết kế, prototype và bằng chứng lịch sử vẫn được giữ. Chúng không phải source UI chạy trong backend. Framework/vendor có thể chứa template nội bộ của thư viện; kiểm kê source UI ứng dụng loại trừ các dependency này và Git objects.

## Kiểm tra thực chạy tại checkout local

PHP CLI thực dùng là `/opt/homebrew/opt/php@8.4/bin/php` phiên bản 8.4.27. Các lệnh ứng dụng chạy với cấu hình process riêng: DB host loopback/port1, socket và URL rỗng, cache/session array, queue sync. Không sửa `.env*` trên đĩa. Probe HTTP và OpenAPI chặn database connector trước provider bootstrap.

| Kiểm tra | Kết quả |
|---|---|
| `composer install --no-interaction --prefer-dist --no-scripts` | PASS: 13 install, 4 update, 27 remove; lockfile không đổi |
| So sánh `vendor/composer/installed.json` với Composer lock | PASS, 132/132 tên và phiên bản |
| `composer check-platform-reqs` | PASS |
| `package:discover` và `route:list --json` qua bootstrap DB-blocked | PASS, 391 route tổng, 0 route CRM/login/register/Livewire cũ |
| HTTP kernel mới xử lý `GET /` | HTTP200 JSON `{"service":"marketcrm-backend","status":"ok"}` |
| `php vendor/phpunit/phpunit/phpunit --testsuite=Unit` sau dọn source/tool | PASS một lượt toàn bộ: 1.101 tests, 8.988 assertions, 0 error/failure/skip |
| `php vendor/bin/phpstan analyse --memory-limit=1G --no-progress` | PASS, 0 lỗi |
| `php scripts/check-openapi.php` | PASS: mobile210/210, Office177/177; DB blocked |
| `php scripts/sync-office-openapi.php --check` | PASS |
| YAML parse và cấu trúc workflow | PASS: chỉ job backend, trigger thủ công; không hook npm/browser đã thu hồi |
| Quét source Blade/Dusk/Vite/package.json ngoài vendor/Git/dữ liệu | PASS, 0 source UI cũ; không còn installed package UI trong snapshot |
| Fingerprint 3 file cấu hình riêng trước/sau | PASS, giữ nguyên; không ghi fingerprint hoặc secret vào bằng chứng |
| `git diff --check` | PASS |

Đợt này không sửa nghiệp vụ backend. Core/Payments và concurrency không chạy lại trên database; kết quả hồi quy tại backend revision `80eb2bf` nằm trong [biên bản ALIGN](BACKEND-plan-alignment-20261205.md). Kết quả local không chứng nhận Vue/Flutter/thiết bị thật hoặc CI remote; workflow vẫn tạm dừng tự động và chưa được chạy thủ công trong mốc này.

## Database và bảo toàn

Không chạy migration, seed, SQL, reset schema hoặc lệnh clear cache dùng database. Database ứng dụng nguồn không thay đổi, nên không tạo backup SQL mới hoặc dọn bộ SQL/manifest hiện hành. Không xóa toàn bộ `.runtime`: MySQL datadir/socket, khóa, cấu hình riêng, SQL và các backup được giữ nguyên. Việc xóa vendor snapshot chỉ tác động dependency có thể tái dựng, không xóa backend hoặc dữ liệu.
