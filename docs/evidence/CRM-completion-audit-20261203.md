# Rà soát plan và CRM — 03/12/2026

Source nền `9279920`, nhánh `main`. Kiểm tra checklist, bảng nghiệm thu, source, health của ứng dụng, cấu hình database và GitHub Actions. Kết luận: CRM/API đã có nghiệm thu local theo B01–B19; toàn bộ dự án và điều kiện kiểm tra trên CI chưa hoàn tất.

## Plan

| Phạm vi | Kết quả kiểm đếm |
|---|---|
| B01–B19, CRM/API | 210/210 checkbox đã đánh dấu |
| B20–B25, Flutter | 0/68 checkbox; chưa có thư mục `mobile` |
| Tổng | 210/278, còn 68 mục |
| Nghiệm thu nghiệp vụ CRM/API | 149 mã: 139 DAT, 10 KAD |
| Flutter trong bảng nghiệm thu | 149 dòng CHUA_LAM |

Các phần còn lại gồm app Android/iPhone/iPad, offline/cache và pending requests, ảnh/quyền thiết bị, tích hợp FCM/APNs thật, release có ký và pilot. Điểm triển khai tiếp theo trong plan vẫn B20.01; các cổng G-KHO/G-CRM là kết quả local lịch sử, không phải trạng thái CI hoặc nghiệm thu production.

Đã kiểm tra các liên kết file local trong plan kỹ thuật, bảng tiến độ, bảng nghiệm thu và biên bản B19: không có liên kết file thiếu tại thời điểm kiểm tra. Manifest B19 có 1.634 file hiện diện lúc đối chiếu, nhưng source đã đổi sau B19 do tối ưu phạm vi sạp/hiệu suất/username; không gán nguyên kết quả broad B19 cho một lượt test mới trên source hiện tại. Các thay đổi sau B19 có hồ sơ riêng trong bảng tiến độ, `CRM-performance-20261203.md` và `USERNAME-login-20261203.md`.

## CRM hiện tại

- FlyEnv Apache phục vụ `W:/PhuocCho/backend/public` tại `http://marketcrm.local`, PHP FPM 8.4/cổng 9084. Health `http://marketcrm.local/up` trả HTTP 200 sau lượt làm nóng. URL APP_URL trong `.env` vẫn là cổng 8000; cổng đó không có listener khi kiểm tra.
- Có 13 module nghiệp vụ, 148 file lớp Livewire và assets build. Không phát hiện TODO/FIXME hoặc nhánh NotImplemented trong source app/routes/migrations đã rà.
- Database thực tế `marketcrm_dev`, localhost:3306, MySQL 9.6.0, core23 migration, 88 bảng; native FK ON/FK checks1. Code có 6 migration payments bổ sung nhưng database đang dùng giữ profile `core`, `CRM_PAYMENTS_ENABLED=false`: phần tiền chưa được triển khai/bật ở database này. Không migrate hoặc tự bật payments trong lượt rà soát.

## CI remote đã kiểm tra thực tế

GitHub Actions có 4 lượt trên main, cả 4 kết thúc failure tại thời điểm kiểm tra. [Lượt mới nhất](https://github.com/phamtuyennasani/MarketCRM/actions/runs/47078600806), source `9adaf79bea69616f61a41c0b0228d42bb1432e3c`, tạo 03/12/2026 lúc 09:41:57 UTC:

| Job | Kết quả và bằng chứng |
|---|---|
| [Backend core](https://github.com/phamtuyennasani/MarketCRM/actions/runs/47078600806/job/144156278177) | FAIL tại Verify pinned runtime. Log cài PHP 8.4.28, workflow kiểm PHP_VERSION phải đúng 8.4.27; các bước migrate/static/test phía sau bị skip. |
| [Backend full](https://github.com/phamtuyennasani/MarketCRM/actions/runs/47078600806/job/144156278320) | FAIL cùng bước Verify pinned runtime; các bước test phía sau bị skip. |
| [CRM browser core](https://github.com/phamtuyennasani/MarketCRM/actions/runs/47078600806/job/144156278194) | SUCCESS. |
| [CRM browser full](https://github.com/phamtuyennasani/MarketCRM/actions/runs/47078600806/job/144156277643) | FAIL: `No tests executed!`, exit1, khi chạy `scripts/browser-test.sh crm-core,crm-payments`. Cần kiểm lựa chọn nhóm/discovery và chạy lại trước khi coi full browser đã đạt CI. |

Đã đọc jobs/steps/annotations và log của hai job lỗi đại diện qua GitHub API. Không sửa workflow hoặc chạy lại workflow trong lượt kiểm tra này. Bộ số local B19 core2.006/full2.772 và browser46 là bằng chứng lịch sử, không thay các CI job đang lỗi.

## Lượt kiểm tra local và thay đổi đồng thời

`artisan crm:assert-test-database --env=testing` ban đầu đạt. Chọn 273 ID Core (đăng nhập, phân quyền, UI và database boundary) bằng:

```text
vendor/bin/phpunit --testsuite Core --filter "Ui|AuthenticationTest|PaymentsBoundaryTest|CutoverSurfaceTest|DatabaseFoundationTest|HealthTest" --log-junit storage/logs/completion-audit-core-junit.xml --colors=never
```

Lượt thực chạy: 273 ID, 1 pass/6 assertions, 272 setup errors cùng thông báo `Refusing database reset: expected an allowlisted, isolated MySQL test database.`, exit1. Đây là lượt bị chặn bởi guard môi trường, không phải 272 lỗi nghiệp vụ đã xác minh. Khi chuẩn bị chạy lại với môi trường tường minh, `.env.testing` đã không còn.

Trong lúc rà soát, người dùng xác nhận đang chỉnh/dọn dự án ở cửa sổ khác và yêu cầu giữ nguyên. Các thay đổi ngoài phạm vi gồm `.env.testing`, `.env.browser` và bốn file tracked bị xóa: `.env.testing.example`, `.env.browser.example`, `chisel.php`, `chisel-paths.php`. Không tái tạo/khôi phục/stage các file này. Vì vậy chưa có một lượt hồi quy local mới đạt trên source hiện tại. Không hạ guard hoặc dùng database dev để chạy/reset test.

## Database và checkpoint theo Agent.md

Tác vụ không ghi nghiệp vụ hoặc áp migration vào dev. Đối chiếu fingerprint xác nhận chỉ bảng sessions thay đổi; phiên mới là Chrome tương tác của người dùng, không phải test data. Các bảng khác khớp checkpoint trước. Theo quy định tự backup khi nguồn có thay đổi, đã chụp snapshot nhất quán của trạng thái đang dùng:

- [SQL mới](https://github.com/phamtuyennasani/MarketCRM/blob/178daa5fbbcdf0ae66d54234676635813f8d6d97/backups/database/marketcrm_dev-20261203T163943Z.sql) và [manifest](https://github.com/phamtuyennasani/MarketCRM/blob/178daa5fbbcdf0ae66d54234676635813f8d6d97/backups/database/marketcrm_dev-20261203T163943Z.manifest.json).
- Thời điểm `20261203T163943Z`, 288833 bytes; SHA-256 `0feb25b48a6134159ceb5be75ee318e8883e8365b77ec72a9dd63994a3794a14`.
- 88 bảng/276 dòng/23 migration. Restore riêng trên MySQL9.6.0 giữ native FK ON/FK checks1; fingerprint/canonical/schema/constraints/objects khớp hoàn toàn.
- 238 FK, 137 CHECK, 0 orphan/vi phạm; SQL scope 834 statements PASS. Source không thay đổi giữa hai lần capture bao quanh dump.
- Database kiểm chứng và credential client tạm đã dọn. Sau xác minh mới xóa các bộ SQL/manifest cũ của cùng database; chỉ giữ bộ mới nhất. Các link bằng chứng tới bộ cũ được chuyển về [commit còn chứa chúng](https://github.com/phamtuyennasani/MarketCRM/tree/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database).

## Việc cần hoàn tất

1. Sửa và chạy lại CI: thống nhất phiên bản PHP được cài/được kiểm, kiểm discovery full browser; yêu cầu đủ backend core/full và browser core/full thực chạy đạt.
2. Khi hoàn tất việc dọn cấu hình, cung cấp lại môi trường test biệt lập để chạy hồi quy local mới; không suy lần bị guard chặn là PASS.
3. Nếu cần dùng thu chi/công nợ trên database hiện tại, thực hiện triển khai full/cutover theo runbook, kiểm tra và backup; không chỉ đổi cờ.
4. Tiếp B20–B25 và nghiệm thu thiết bị thật/push/pilot theo plan. Không đánh dấu dự án hoàn tất khi app vẫn0/68.
