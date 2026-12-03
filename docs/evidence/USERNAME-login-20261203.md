# Đăng nhập bằng username và mật khẩu — 03/12/2026

Thay đổi sau checkpoint `73dedc01fb779943f93e483692e0baaffff33dd6`, được commit cùng source, checklist và SQL của hạng mục này. Các bằng chứng B19 giữ nguyên cho revision đã nghiệm thu trước đó.

## Kết quả triển khai

- Web `/login` có ô **Tên đăng nhập**, `autocomplete=username`, giới hạn 64 ký tự, chuẩn hóa chữ thường và khoảng trắng đầu/cuối. Fortify giữ kiểm tra active, mật khẩu, giới hạn lần thử và 2FA.
- `/crm/users` cho xem, tìm kiếm, tạo và sửa username. Email được ghi rõ là email liên hệ. Action kiểm quyền, validation, trùng tên không phân biệt hoa/thường, version, audit và tính nhất quán transaction.
- API `POST /api/v1/auth/login` nhận username và mật khẩu cùng thông tin thiết bị. Client cũ có thể gửi email. Gửi đồng thời username và email bị từ chối. Login và `/me` trả thêm username; bảo vệ thiết bị, token, active, 2FA và hạn đọc giữ nguyên.
- Migration core bổ sung username ASCII64/UNIQUE/NOT NULL, backfill từ email, xử lý ký tự không hợp lệ, giới hạn độ dài, fallback `user` và tên trùng. Kiểm thử cả retry sau thêm cột nullable. Factory và seeder tạo username cho tài khoản mới; cập nhật cũ bỏ qua username vẫn giữ tên đã đặt.
- Checklist **B03.02** được bổ sung yêu cầu và bằng chứng. **B20.05** ghi rõ app dùng username khi triển khai sau CRM. Tổng checklist giữ **210/278**, app **0/68**.

## Kiểm thử chức năng và trình duyệt

Backend chạy PHP8.4.27 với sandbox MySQL9.6.0/native FK ON ở cổng13316, database/credential từng slot tách riêng khỏi database dev. Lệnh dưới chạy từ gốc repository; helper `.runtime` là cấu hình private của máy kiểm thử, không phải dependency của source. Máy khác chạy các đường dẫn test tương ứng theo [hướng dẫn vận hành](../operations.md).

| Phạm vi | Profile | Kết quả |
|---|---|---|
| Bootstrap Authentication + OfflineReadGrant | core | 20/20, 118 assertions |
| Identity Authentication API | core | 18/18, 109 assertions |
| Identity Authentication API | full | 18/18, 109 assertions |
| UsernameSchema, IdentityAdministration, IdentityUi, IdentityTransaction, DevelopmentSeeder, DatabaseFoundation | core | 43/43, 350 assertions |
| Payments Opening/Checkout/Corrections/Reporting schema và upgrade, TwoSiteCutoverUpgrade | full | 51/51, 617 assertions |
| Payments Reporting SchemaTest | core | 18/18, 95 assertions |
| Native UsernameLogin3 + Bootstrap1 + B03all5 | core | 9/9, 114 assertions, không lỗi/failure/skip |

Các nhóm có thể trùng test ID, không cộng thành một lượt full suite. Đây là hồi quy theo phạm vi thay đổi; không thay kết quả toàn bộ B19 trước đó.

```sh
scripts/php.sh .runtime/verify-b18-final.php concurrency core username-web-auth \
  tests/Feature/Core/Bootstrap/AuthenticationTest.php \
  tests/Feature/Core/Identity/OfflineReadGrantTest.php
scripts/php.sh .runtime/verify-b18-final.php schema core username-api-core-fixed \
  tests/Feature/Core/Identity/AuthenticationTest.php
scripts/php.sh .runtime/verify-b18-final.php schema full username-api-full \
  tests/Feature/Core/Identity/AuthenticationTest.php
scripts/php.sh .runtime/verify-b18-final.php commands core username-data-core \
  tests/Feature/Core/Identity/UsernameSchemaTest.php \
  tests/Feature/Core/Identity/IdentityAdministrationTest.php \
  tests/Feature/Core/Identity/IdentityUiTest.php \
  tests/Feature/Core/Identity/IdentityTransactionTest.php \
  tests/Feature/Core/Identity/DevelopmentSeederTest.php \
  tests/Feature/Core/Bootstrap/DatabaseFoundationTest.php
scripts/php.sh .runtime/verify-b18-final.php commands full username-schema-full \
  tests/Feature/Payments/Opening/SchemaUpgradeTest.php \
  tests/Feature/Payments/Checkout/SchemaUpgradeTest.php \
  tests/Feature/Payments/Corrections/SchemaUpgradeTest.php \
  tests/Feature/Payments/Corrections/SchemaTest.php \
  tests/Feature/Payments/Reporting/SchemaTest.php \
  tests/Feature/Payments/Reporting/SchemaUpgradeTest.php \
  tests/Feature/Payments/Upgrade/TwoSiteCutoverUpgradeTest.php
scripts/php.sh .runtime/verify-b18-final.php commands core username-reporting-core \
  tests/Feature/Payments/Reporting/SchemaTest.php
```

JUnit local lưu tại `backend/storage/logs/b14-username-web-auth-junit.xml`, `b14-username-api-core-fixed-junit.xml`, `b14-username-api-full-junit.xml`, `b14-username-data-core-junit.xml` và `browser-username-login-core153-junit.xml`. Browser dùng native Headless Shell153.0.8010.52, driver153, UI slot riêng và isolation guard. Đã kiểm tra username độc lập với email, logout chặn dashboard, sai mật khẩu, tài khoản bị khóa và các luồng B03 hiện hành. 20 file browser/support được chuyển selector đăng nhập sang username; trường email trong form liên hệ vẫn kiểm theo nghiệp vụ.

JUnit nhóm schema lưu tại `backend/storage/logs/b14-username-schema-full-junit.xml` (333.561ms runner) và `b14-username-reporting-core-junit.xml` (7.641ms runner). Bảy test file phụ thuộc số migration được cập nhật core23/full29; upgrade vẫn kiểm dữ liệu trước/sau, checkpoint payments riêng, partial DDL và chặn rollback khi có dữ liệu tài chính. Các test hiện hành tạo baseline bằng toàn bộ core migrations mới. Những chứng cứ B19 đã lưu theo core22/full28 trước đây được giữ nguyên.

Lượt backend đầu phát hiện rule validation không được Laravel hỗ trợ, đã sửa sang `Rule::prohibitedIf`; các nhóm API core/full và web/offline ở bảng là lượt chạy lại đã đạt. Global Pint, PHPStan (0 lỗi), build frontend và kiểm tra OpenAPI offline đều đạt. OpenAPI giữ207 thao tác full/142 core, tất cả route/schema reference được kiểm. Build có thông báo package `fontaine` tùy chọn, không ảnh hưởng kết quả build.

## Áp dụng vào database dev và backup

Nguồn thực tế tại thời điểm thực hiện là `marketcrm_dev`, MySQL8.4.13/cổng3306, profile core. Đã kiểm tra kết nối thực và tạo bản [SQL trước thay đổi](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T093124Z.sql) kèm [manifest](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T093124Z.manifest.json). Snapshot trước có88 bảng/274 dòng/22 migration; SHA-256 SQL `7ca6f16f4ff7a52618d5dd6275b6f574c6f2e68abd8776584d95e963c7ed70da`.

Lúc09:35:04UTC (16:35:04 giờ Việt Nam), chỉ áp dụng `2026_12_03_100000_add_usernames_to_users_table.php`. So sánh trước/sau xác nhận cả9 user giữ nguyên mọi cột cũ, gồm password hash, version, timestamps; fingerprint dữ liệu/schema của86 bảng ngoài users/migrations khớp hoàn toàn. Quyền và phân công giữ nguyên. Kết quả88 bảng/275 dòng/23 migration, thêm1 dòng ghi nhận migration. Username thực tế là `manager`, `leader.1`–`leader.4`, `staff.1`–`staff.4`. Cấu hình Fortify đang hoạt động đọc `username`, config cache tắt.

Bản [SQL sau thay đổi](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T093506Z.sql) và [manifest](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T093506Z.manifest.json) đã xuất bằng snapshot nhất quán rồi import vào database trống riêng trên MySQL8.4.13. Cả hai bản backup có schema/dữ liệu chuẩn hóa sau restore khớp nguồn, SQL scope834statements PASS,238FK/137CHECK đạt với0 orphan/vi phạm. Database xác minh và client credential tạm đã dọn.

- SQL sau thay đổi287858bytes, SHA-256 `d8e4d336e52ac2c12a10cf2906b6e0f29ee74df007f488ef8fc1c4a4af457cdd`.
- Canonical trước `4ac3c74c6535f83f9b1ef061955594398e3ee2d788b8b3d2795953619d7d1a9b`.
- Canonical sau `7d785ee70da7b66409b29a3a5889fcb90fa6d3b0eb5679f9dc32af9e8206f021`.

SQL chỉ chứa database ứng dụng. `.env`, credential MySQL, APP_KEY và ảnh/private files ở ngoài bản SQL theo quy định repository. Kết quả này xác nhận local; chưa triển khai production hoặc app Flutter.
