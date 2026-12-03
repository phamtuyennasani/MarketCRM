# Database MarketCRM

Schema core hiện có 88 bảng/23 migration, gồm nền xác thực bằng username, danh mục, kho, mua/bán FIFO, kiểm kê, điều chuyển, giá vốn và báo cáo. Profile full có 118 bảng/29 migration, bổ sung chuyển sổ, công nợ, thanh toán, sửa phiếu thu, hoàn tiền, kiểm đếm/bàn giao quỹ và báo cáo tài chính. B01–B19 đã đạt local. Ngày03/12/2026 đã áp dụng riêng migration username cho database dev core trên MySQL8.4.13, sau backup và kiểm tra bảo toàn dữ liệu; sandbox kiểm thử vẫn MySQL9.6.0. Các số full là schema kiểm thử, chưa xác nhận nâng production. Xem [tiến độ](implementation-progress.md), [kiểm chứng username](evidence/USERNAME-login-20261203.md) và [plan kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md).

Hai migration200000/210000 là phần core B11, không phải số M09/M10 của nghiệp vụ payments. Ba bảng `lot_valuation_requests/runs/rows` giữ đúng lô/phiên giá bằng composite FK; `lots.current_valuation_run_id` chỉ trỏ kết quả của phiên hiện tại. `report_exports` giữ bộ lọc/mốc/vector giá/manifest/result/CSV trong cùng transaction, file private chỉ là cache. Không down khi có lịch sử. [Contract](costs-and-reports.md) mô tả lease/recovery, precision và ACL.

## Triển khai hiện hành ngày04/12/2026

Database đang dùng `marketcrm_dev` tại FlyEnv localhost:3306 đã nâng **full118bảng/29migration**, `CRM_PAYMENTS_ENABLED=true`, MySQL9.6.0/nativeFKON/FKchecks1.88bảng cũ giữ nguyên mọi dòng/cột; bổ sung6migration và11permission/11grant tài chính cho manager. Năm sổ và446FK/206CHECK đạt; backup full đã restore và so canonical khớp. [Biên bản và SQL hiện hành](evidence/DATABASE-full-upgrade-20261204.md). Các số liệu core/dev8.4 trong bằng chứng trước là trạng thái lịch sử của từng lượt.

## Môi trường và phạm vi quyền

| Môi trường | Database mặc định | Connection |
|---|---|---|
| Local phát triển | marketcrm_dev | MySQL riêng của dự án trên 127.0.0.1:13306 |
| PHPUnit/transaction | marketcrm_test | MySQL riêng, credential chỉ có quyền trên database test |
| Dusk browser | marketcrm_browser_test | Database và tài khoản khác dev/PHPUnit; HTTP test tại 127.0.0.1:8001 |
| CI core | marketcrm_test | Container mysql:9.6.0 riêng cho job |
| CI browser | marketcrm_browser_test | Container mysql:9.6.0 riêng cho job |

Khởi động local theo [hướng dẫn vận hành](operations.md). Script tạo MySQL riêng và sinh cấu hình local bị gitignore; không thay cấu hình dịch vụ MySQL khác trên máy. Credential thật không đưa vào tài liệu/git. CI dùng credential chỉ dành cho container tạm, tài khoản ứng dụng không dùng root và không có quyền sang database khác.

Cổng 13306 là mặc định của helper Bash; lịch sử kiểm thử còn có FlyEnv/Windows tại 3306 và sandbox MySQL native riêng tại 13316. Đây là các môi trường riêng, không mặc định mọi máy đều có cùng cổng hoặc database. Cấp credential riêng cho từng slot test/browser/restore, không có quyền đọc dev. Helper từ chối binary khác 9.6.0 và không tự nâng cấp data directory cũ; chuyển máy hoặc phiên bản bằng backup/restore có đối chiếu.

MySQL9.6 của dự án cần **`innodb_native_foreign_keys=ON`** tại startup và `FOREIGN_KEY_CHECKS=1` trên kết nối thông thường. Đã tái hiện trường hợp SQL-layer bỏ qua khóa ngoại khi chỉ mục chứa cột nullable ngoài khóa; khóa giá vốn có thể trỏ sang sai lô dù metadata FK vẫn tồn tại. [Báo cáo MySQL](https://bugs.mysql.com/bug.php?id=121438), [thay đổi xử lý FK từ9.6](https://dev.mysql.com/doc/relnotes/mysql/9.7/en/news-9-6-0.html). Đây là yêu cầu cấu hình, không sửa/xóa FK hoặc đổi phiên bản MySQL để làm test đạt.

Ngày03/12/2026 đã áp dụng đúng một dòng cấu hình FlyEnv sau khi người dùng xác nhận, backup và restart graceful; nativeON/FK1,88 bảng dev/22 migration giữ nguyên. Test/reset guard kiểm native mode sau isolation allowlist; CLI `crm:check-database` kiểm chỉ đọc cho test/release, không tự sửa hoặc restart server. [Bằng chứng](evidence/MYSQL96-native-fk-20261203.md).

## Connection và kiểu dữ liệu

- MySQL 9.6.0 theo FlyEnv và quyết định người dùng ngày 02/12/2026, InnoDB, charset utf8mb4, collation mặc định utf8mb4_0900_ai_ci. Kết quả 8.4.13 trong bằng chứng cũ giữ nguyên và không tự coi là hồi quy 9.6 đã đạt.
- Connection ghi dùng UTC (`+00:00`), strict SQL mode và isolation READ COMMITTED. Connection báo cáo dùng REPEATABLE READ để mở transaction đọc nhất quán; không thay isolation của connection ghi dùng lại bởi worker.
- Khóa nghiệp vụ UUID: CHAR(36), charset ascii, collation ascii_bin. Khóa tham chiếu cùng kiểu, charset và collation.
- `users.id`, `sessions.user_id` và `personal_access_tokens.tokenable_id` là các khóa UUID liên quan xác thực. Token row ID, session ID, cache key, jobs/failed_jobs/job_batches giữ kiểu framework yêu cầu; không thay tất cả ID thành UUID.
- Thời điểm nghiệp vụ dùng DATETIME(6), chuẩn hóa UTC trước khi lưu/đọc. Ngày kỳ/ngày hẹn giá dùng DATE theo business timezone Asia/Ho_Chi_Minh. Kg và tiền dùng DECIMAL theo plan kỹ thuật, truyền qua API bằng chuỗi.

Kiểm tra bằng SELECT trên connection thực tế, không suy cấu hình server từ mysql client hoặc file .env. Bootstrap tests phải kiểm tra version server, timezone/isolation/sql_mode/engine, kiểu/collation của UUID và kết nối lại. Log bằng chứng chỉ ghi metadata không nhạy cảm.

## Migration và profile

| Profile | Đường dẫn migration | Phạm vi |
|---|---|---|
| core | backend/database/migrations/core | Auth/framework nền và M01–M07 theo tiến độ B01–B11, gồm migration bổ sung username, tổng 23 migration |
| full | core + backend/database/migrations/payments | Core + 6 migration payments B13–B18, tổng 29 migration |

`CRM_SCHEMA_PROFILE` chọn module/schema nạp vào ứng dụng; `operating_mode` của mỗi ca chọn STOCK_ONLY hoặc STOCK_AND_CASH khi nghiệp vụ ca được triển khai. Profile full vẫn phải xử lý lịch sử STOCK_ONLY. Không chỉnh mode lịch sử chỉ vì chuyển profile.

DomainServiceProvider đăng ký đường dẫn migration theo profile. Migration starter đã chuyển vào core, không để bản trùng ở thư mục cha. Mỗi migration được thử trên database sạch và nâng cấp từ bước trước; MySQL DDL không có rollback transaction toàn nhóm như dữ liệu DML. Việc phục hồi migration dữ liệu thực phải có hướng dẫn riêng và đối chiếu tổng.

### M08: nợ đầu và nền quỹ

Migration `payments/2026_12_03_000000_create_payments_foundation_tables.php` thêm 11 bảng khi profile=full. Migration không tạo số dư, tự suy nợ từ đơn cũ hoặc bật thu tiền. [Schema nền](evidence/B13-schema-foundation-20261203.md), [nghiệp vụ/CRM/API](evidence/B13-receivables-20261203.md), [hợp đồng chi tiết](b13-payments-foundation-contract.md). Những mở rộng sau dùng migration mới; giữ nguyên các migration đã áp dụng.

| Bảng | Vai trò và ràng buộc |
|---|---|
| receivable_cutover_batches | Đợt chuyển sổ theo site; PREPARING → LEGACY_FROZEN → ACTIVE. Giữ final cutoff DATETIME(6), ca/snapshot kho cũ, fingerprint và activation epoch; lệnh công khai B19 kiểm nguồn và version dưới khóa |
| site_payment_settings | Một setting/site, mặc định disabled; FK tới đúng batch/site, epoch kích hoạt. Cài schema full không tự chuyển ca sang thu tiền |
| customer_financial_provenance | Chứng cứ bất biến từ lệnh tạo khách, site/state/epoch đã quan sát, origin và fingerprint lịch sử; không suy từ created_at |
| customer_site_accounts | UNIQUE(customer_id,site_id), balance DECIMAL(20,0), version/last_sequence và initialization_status. READY cần một trong hai nguồn LEGACY_OPENING hoặc NEW_CUSTOMER_ZERO với đủ reference đúng epoch/origin |
| opening_receivables | Một chứng từ/account, kể cả nợ0; cutoff/basis/source_note/actor/request_result. Không có ca hoặc cash movement giả cho nợ chuyển từ sổ ngoài |
| receivable_adjustments | Nguồn điều chỉnh có lý do, chứng cứ, phê duyệt và ca tiền OPEN. Chứng từ bất biến; không sửa trực tiếp balance |
| receivable_entries | Append-only; UNIQUE(account,sequence) và UNIQUE(source_type,source_id,source_leg). Typed FK opening/adjustment cùng account/customer/site, CHECK đúng một nhánh và source_id/leg tương ứng |
| cash_sources | MANAGER_FUNDING_RECEIPT dương, ZERO_OPENING_COUNT0 gắn chính ca/kỳ mở, hoặc HANDOVER_RECEIPT từ tiền NEXT_SHIFT đã thực nhận. Giấy bàn giao/chuyển quản lý chưa thực nhận không phải nguồn cấp quỹ; nguồn không đổi sau xác nhận |
| cash_sessions | Một quỹ/ca, đúng site/period/responsible user; expected_operating_mode là cột thường ascii_bin, CHECK=STOCK_AND_CASH và FK tới tuple site/shift/period/mode |
| cash_source_uses | UNIQUE(cash_source_id) chung cho OPENING/FUNDING, không dùng lại nguồn; scope session/site/shift/period và typed event FK. Số dùng bằng toàn bộ confirmed_amount dưới lock |
| cash_events | Append-only; UNIQUE(session,sequence) và UNIQUE(source_type,source_id,event_type), typed FK giữ đúng nguồn. OPENING là một event tổng; FUNDING gắn từng source use; CUSTOMER_RECEIPT, REFUND_PAYOUT và MID_SHIFT_REMITTANCE phải khớp chứng từ nguồn |

UUID dùng CHAR(36)/ascii_bin, scope FK composite RESTRICT; tiền là chuỗi nguyên đồng ở API/PHP, không float; DATETIME(6) so sánh bằng binding UTC có đủ microseconds. Các CHECK ghép nhánh còn kiểm IS NOT NULL để không lọt SQL UNKNOWN/NULL. M08 thêm supporting UNIQUE trên shifts và shift_close_snapshots qua migration mới, không sửa core migration đã áp dụng hoặc đổi mode lịch sử.

Nguồn/ledger chỉ ghi qua action có proof nguồn và outer transaction. Request claim, chứng từ, entry/event, số dư, version, audit và kết quả cùng commit. Session/use được phép POSTING nội bộ để nối FK vòng ngay lập tức; phải hoàn tất OPEN/POSTED cùng transaction. Số dư quỹ bằng tổng `cash_events.signed_amount` cộng `settlement_corrections.cash_delta` đã áp dụng tại chính quỹ nguồn. OPENING đã nằm trong tổng, không cộng header lần nữa; sửa phiếu không tạo cash event giả. Snapshot ORIGINAL lúc đóng giữ nguyên, EFFECTIVE có chuỗi điều chỉnh và mốc nhất quán riêng.

Khách cũ thiếu account vẫn được đọc như NOT_INITIALIZED/balance=null; GET không tự tạo account hoặc nợ0. Nhập nợ đầu đã đối chiếu kể cả0 tạo entry sequence1. Khách native mới trong ACTIVE đúng site/epoch và không có khoảng lịch sử chưa rõ có thể READY0 với proof, sequence0, không tạo OPENING giả. Các loại khách và đơn cũ không đủ settlement snapshot vẫn UNKNOWN_PRE_CUTOVER.

Các CLI `crm:reconcile-inventory`, `crm:reconcile-receivables`, `crm:reconcile-settlement-corrections`, `crm:reconcile-refunds` và `crm:reconcile-cash` kiểm hai chiều nguồn/sổ, scope, sequence và projection; exit khác 0 nếu lệch. Bốn CLI tài chính từ chối core trước mọi payments SQL. Mỗi lần chạy dùng snapshot nhất quán; các CLI chạy riêng không tự tạo một snapshot chung xuyên năm lệnh.

Public `shifts.open` dùng binding full/null. Core không truy vấn bảng tiền; full sau freeze không lùi về STOCK_ONLY. Ở ca tiền, cùng transaction phải tạo Shift, CashSession, nguồn opening0 hoặc các source use dương, OPENING event, projection, audit và kết quả lệnh. Client gửi số tiền chuỗi và tập UUID nguồn; mode/epoch do server xác định. Replay/lookup kiểm quyền đọc hiện tại và trả nguyên số dư/version lúc mở, kể cả sau cấp quỹ, kiểm đếm hoặc đóng ca. Nâng schema full không kích hoạt điểm; `CRM_PAYMENTS_ENABLED` là cấu hình độc lập với đợt chuyển sổ.

Down kiểm mọi bảng trước DDL và từ chối khi có lịch sử, kể cả balance0, READY0 hoặc nguồn CONFIRMED chưa dùng. Empty down tháo FK vòng trước parent/index. [Recovery M08 lịch sử](evidence/B13-m08-upgrade-recovery-20261203.md) giữ nguyên kết quả và giới hạn SQL-only; thao tác FK-off trong phiên phục hồi cũ không phải cấu hình vận hành. B19 kiểm full bundle/ảnh/khóa riêng theo [runbook backup](backup-restore-cli.md), với native FK bật, identity/lease đích riêng và đối chiếu canonical. Không dùng `migrate:fresh`, xóa ledger hay tắt FK để nâng dữ liệu vận hành.

### Các migration payments bổ sung

| File trong `database/migrations/payments` | Phạm vi |
|---|---|
| `2026_12_03_010000_create_checkout_payment_tables.php` | B14: checkout, phiếu thu và phân bổ; snapshot đơn gốc không đổi theo lần thu sau |
| `2026_12_03_020000_create_settlement_corrections_tables.php` | B15: sửa phiếu bằng chứng từ liên kết, giữ lịch sử và số dư hiệu lực |
| `2026_12_03_030000_create_return_refund_tables.php` | B16: xử lý tài chính hàng trả, nghĩa vụ hoàn, giữ quỹ/chi từng phần và giải phóng phần còn lại |
| `2026_12_03_040000_create_cash_close_tables.php` | B17: kiểm đếm quỹ cùng mốc kho, chốt nguyên tử, bàn giao và thực nhận |
| `2026_12_03_050000_extend_financial_report_exports.php` | B18: mở rộng artifact/manifest báo cáo tài chính, không thêm bảng mới |

B19 dùng schema này, không sửa migration cũ để bật chức năng. Dry run nâng core22 → full28 trên hai điểm phải giữ nguyên dữ liệu kho và biên bản cũ; nhập nợ đầu 0/dương rõ ràng, giữ khách chưa khởi tạo ở balance=null và đơn cũ UNKNOWN_PRE_CUTOVER. Chi tiết/bằng chứng ở [hợp đồng B19](b19-crm-acceptance-contract.md).

## Guard cho database kiểm thử

`crm:assert-test-database` kiểm tra APP_ENV thuộc testing/browser, driver mysql, host/database allowlist và database do `SELECT DATABASE()` trả về. PHPUnit và Dusk gọi cùng guard trước reset/migrate/seed fixture; không chỉ dựa vào tên file .env. Tài khoản thử chỉ được cấp quyền trên database thử; DB_URL/DB_SOCKET không được âm thầm chuyển kết nối sang đích khác. Các command destructive bị guard ở mọi environment; database dev không được phép dùng reset/rollback của bộ test.

CI khai báo `CRM_TEST_DATABASES=marketcrm_test,marketcrm_browser_test`, `CRM_TEST_HOSTS=127.0.0.1,localhost`. Mỗi job có container riêng; không chạy nhiều test process cùng reset một database khi chưa có cơ chế tách worker.

## Lệnh kiểm tra B01

Chạy trong backend với .env.testing đã cấu hình riêng:

```sh
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan crm:assert-test-database --env=testing
../scripts/php.sh artisan migrate --path=database/migrations/core --env=testing
../scripts/php.sh artisan migrate:status --path=database/migrations/core --env=testing
npm run build
../scripts/php.sh artisan test tests/Feature/Core/Bootstrap
```

PHP wrapper chọn PHP 8.4 dù PATH đổi khi chuyển thư mục. Test login render Vite assets nên build phải chạy trước Core/Bootstrap; thiếu manifest là lỗi test hợp lệ, không bỏ Vite khỏi kiểm tra để làm xanh. Kết quả thực chạy được ghi tại docs/evidence; tài liệu này không tự xác nhận test đã đạt. Từ B02 thêm kiểm tra rollback/deadlock/timeout/idempotency/concurrency bằng MySQL thật. Từ B04 trở đi, fixture ledger tạo qua action nghiệp vụ và đối chiếu bằng command chỉ đọc.

## M01 bổ sung tại B02

`2026_12_02_060000_create_request_results_table.php` và `2026_12_02_060001_create_audit_logs_table.php`:

| Bảng | Ràng buộc/kiểu đã triển khai |
|---|---|
| request_results | UUID primary key; operation VARCHAR(100)/request_key VARCHAR(128) ascii_bin; unique `request_results_operation_key_unique(operation, request_key)` |
| request_results | actor_user_id FK users RESTRICT; nullable site_id cùng CHAR(36)/ascii_bin; payload_hash CHAR(64); result_reference VARCHAR(191); JSON result_payload; DATETIME(6) posted_at/created_at/updated_at |
| audit_logs | UUID primary key; actor_user_id FK users RESTRICT; site_id, operation, request_key, action/document_id; JSON before_data/after_data; DATETIME(6) recorded_at |

Ở B02 chưa có bảng sites; migration identity B03 bổ sung FK `request_results.site_id`/`audit_logs.site_id` sau khi tạo sites. Không dùng site ID từ client làm quyền truy cập. Request result/audit được ghi chung transaction nghiệp vụ, giữ theo thời gian lưu chứng từ. Test-only `b02_command_fixtures` chỉ được harness tạo trên database test có guard, không có migration trong schema ứng dụng.

## M01: Identity tại B03

Migration `2026_12_02_080000_create_identity_tables.php` chạy sau users, Sanctum và B02. Migration bổ sung `2026_12_03_100000_add_usernames_to_users_table.php` cấp username cho tài khoản cũ từ phần trước `@`, chuẩn hóa và xử lý tên trùng theo thứ tự UUID bằng đuôi `.2`, `.3`; chỉ cập nhật cột mới, giữ nguyên mật khẩu, version, timestamps và phân quyền. Có thể chạy lại sau khi dừng ở bước thêm cột nullable.

| Bảng/cột | Kiểu, khóa và ý nghĩa |
|---|---|
| users.version | UNSIGNED INTEGER, mặc định1; action quản trị kiểm expected version trước cập nhật |
| users.username | VARCHAR(64), ASCII/ascii_general_ci, NOT NULL, UNIQUE; định danh đăng nhập không phân biệt hoa/thường. Action quản trị chuẩn hóa chữ thường và khoảng trắng đầu/cuối, giới hạn ký tự `a-z`, `0-9`, `.`, `_`, `-`, bắt đầu bằng chữ/số |
| sites | UUID PK; code VARCHAR(40) UNIQUE, name VARCHAR(160), location_note VARCHAR(500) nullable, is_active; version mặc định1; created_at/updated_at DATETIME(6) |
| sites.opening_status / ready_at | ENUM `NOT_READY`, `OPENING_IN_PROGRESS`, `READY_TO_OPERATE`; mặc định NOT_READY; ready_at DATETIME(6) nullable. B03 không cho form quản trị sửa trạng thái/ready_at; quy trình chuẩn bị tồn đầu thuộc B04 |
| roles | UUID PK; code VARCHAR(100)/ascii_bin UNIQUE, name VARCHAR(160), version, created_at/updated_at DATETIME(6) |
| permissions | UUID PK; code VARCHAR(100)/ascii_bin UNIQUE, name tiếng Việt, is_site_scoped, created_at/updated_at DATETIME(6) |
| role_permission | Composite PK(role_id, permission_id), cả hai FK UUID RESTRICT |
| role_user | Composite PK(role_id, user_id), cả hai FK UUID RESTRICT |
| user_sites | Composite PK(user_id, site_id), cả hai FK UUID RESTRICT |
| auth_devices | UUID PK; user_id FK users RESTRICT; token_id UNSIGNED BIGINT nullable UNIQUE, FK personal_access_tokens.id RESTRICT; name VARCHAR(120), platform VARCHAR(20) |
| auth_devices timestamps | last_seen_at/revoked_at/expires_at/created_at/updated_at DATETIME(6); index(user_id, revoked_at) |
| request_results.site_id / audit_logs.site_id | Nullable UUID FK sites RESTRICT; giữ dữ liệu lịch sử thay vì xóa theo site |

Vai trò không cấp quyền ngầm theo tên `manager`. `Access` luôn đọc active account, role_permission và assignment hiện tại từ DB. Quyền theo điểm cần user_sites; quyền quản trị danh mục toàn cục được cấp bằng mã rõ ràng. Điểm inactive vẫn cho đọc lịch sử khi còn phân công/quyền; action ghi và push kiểm tra trạng thái hoạt động riêng. Danh sách chọn điểm chỉ lấy site active.

Khóa tài khoản, thay mật khẩu hoặc giảm role/site/permission thu hồi token/thiết bị và web sessions theo transaction của action. `auth_devices.token_id` được đặt null trước khi xóa PAT để giữ FK RESTRICT và bản ghi thiết bị lịch sử. Listener thu hồi push chạy đồng bộ trong cùng transaction. User update/revoker tham gia transaction sẵn có; khi Fortify cập nhật ngoài action, User mở một transaction bao cả thay mật khẩu và thu hồi. Không mở savepoint lồng trong đường này vì Laravel có thể chuyển lỗi MySQL1213 thành loại exception khác làm mất whole-command retry.

## M01: Catalog và ảnh tại B03

Migration `2026_12_02_090000_create_catalog_tables.php` tạo attachments trước products, sau đó suppliers/customers/reasons.

| Bảng | Trường/ràng buộc chính |
|---|---|
| attachments | UUID PK; owner_user_id FK users và site_id nullable FK sites, đều RESTRICT; purpose mặc định PRODUCT_IMAGE, disk mặc định local, path, mime_type, size UNSIGNED BIGINT; DATETIME(6) timestamps, index(owner_user_id, created_at) |
| products | UUID PK; code VARCHAR(40)/ascii_bin UNIQUE, name VARCHAR(200), category nullable, image_attachment_id nullable FK attachments RESTRICT, unit=kg, is_active/version, DATETIME(6) timestamps |
| suppliers | UUID PK; code UNIQUE, name, phone/address/contact/notes nullable, is_active/version, DATETIME(6) timestamps |
| customers | UUID PK; code UNIQUE, name, phone/address/notes nullable, phone_normalized VARCHAR(20) nullable có index nhưng **không UNIQUE**, type WHOLESALE/RETAIL, is_active/version, DATETIME(6) timestamps |
| reasons | UUID PK; code UNIQUE, name, type WASTE/ADJUSTMENT, is_active/version, DATETIME(6) timestamps |

Cả bốn danh mục có index(is_active, name), CHECK version >=1. Product có CHECK unit='kg'; customers/reasons có CHECK type hợp lệ. Mã được action chuẩn hóa uppercase. Không có route xóa danh mục; ngừng dùng bằng is_active=false. Phone được chuẩn hóa để cảnh báo trùng, không tự gộp hoặc khóa số điện thoại thành duy nhất.

Đây là danh mục dùng chung. Quyền tra cứu theo site là scope quyền, không có bản sao product/supplier/customer riêng từng site. Resource dùng allowlist, không trả thuộc tính giá vốn/lãi hoặc dữ liệu từ module chưa triển khai. Ảnh lưu tại private disk `storage/app/private/catalog/`, chỉ stream qua controller có Policy; API không trả disk/path/owner. Upload hiện chỉ có ảnh sản phẩm, không phải ảnh chứng từ kho chưa có.

## M01: Notifications tại B03

Migration `2026_12_02_100000_create_notification_tables.php` phụ thuộc users/auth_devices.

| Bảng | Khóa và nội dung |
|---|---|
| push_installations | UUID PK; user_id/auth_device_id FK RESTRICT; platform/project/environment; fid encrypted, fid_hash CHAR(64)/ascii_bin; UNIQUE(project, fid_hash); ownership_secret_hash; binding_version, permission_status, last_seen_at/revoked_at; index(user_id, revoked_at) |
| notification_events | UUID PK; event_key CHAR(64)/ascii_bin UNIQUE; type/category; JSON source_ref/site_ids/recipient_ids; content_hash CHAR(64); available_at/expires_at, status, lease_token/lease_until; index(status, available_at, lease_until) |
| notification_cursors | user_id UUID PK/FK users RESTRICT; last_sequence UNSIGNED BIGINT. Khóa dòng để cấp thứ tự inbox đã commit |
| notification_inbox | UUID PK; event_id/user_id FK RESTRICT; recipient_sequence, category, JSON source_ref; created_at/read_at/resolved_at; UNIQUE(event_id,user_id), UNIQUE(user_id,recipient_sequence); index(user_id,read_at,recipient_sequence) |
| notification_deliveries | UUID PK; inbox_id/installation_id FK RESTRICT; binding_version/status/attempts/next_attempt_at/lease_token/lease_until/provider_message_id/error_code; UNIQUE(inbox_id,installation_id,binding_version); index(status,next_attempt_at,lease_until) |
| notification_preferences | UUID PK; user_id FK RESTRICT, category/push_enabled; UNIQUE(user_id,category) |

Các trường lịch nghiệp vụ, lease, expiry, đọc, thu hồi và created_at/updated_at của Notifications đều dùng DATETIME(6), chuẩn hóa UTC. Token/passkey và các bảng framework giữ kiểu timestamp đã chốt ở B01; không suy kiểu database chỉ từ model cast.

FID không lưu plaintext trong log/index; hash phục vụ UNIQUE(project,fid). Binding secret chỉ lưu hash; server cấp secret theo installation/account/device, quay secret khi đổi owner/device và cho chủ hiện hành lấy lại sau mất response. Địa chỉ đã thu hồi vẫn giữ unique theo project/hash; client không có ownership secret không được ghi đè bản cài cũ.

Source và recipient/site scope là JSON tham chiếu module, không phải FK tới bảng kho/tiền chưa có. Registry chỉ nạp resolver của module đã bật; resolver phải kiểm tra nguồn tồn tại và quyền hiện tại. Event và chứng từ cùng transaction; fanout khóa cursor và ghi inbox/delivery cùng transaction. Push I/O chạy ngoài transaction, trạng thái cũ chỉ được hoàn tất khi lease token/binding còn khớp. Không xóa lịch sử inbox khi tắt push hoặc hết TTL. Xem [thiết kế thông báo](notifications.md).

## Thứ tự nâng cấp B02 → B03

Sao lưu database và private files trước nâng cấp dữ liệu dùng thật; không dùng `migrate:fresh` trên dev/production. Các migration B03 được nạp bởi provider đúng profile khi chạy `artisan migrate`. Nếu database B02 có site_id khác null, đối chiếu và chuẩn bị sites hợp lệ trước khi bổ sung FK; không tự bỏ scope lịch sử bằng cách đổi chúng thành null.

Sau migration kiểm tra bảng/khóa bằng `artisan migrate:status`, `SHOW CREATE TABLE` và test theo [hướng dẫn vận hành](operations.md). DDL nhiều bảng của MySQL không rollback nguyên nhóm: nếu migration lỗi giữa chừng, dừng ghi, xác định phần DDL đã áp dụng rồi phục hồi/tiếp tục có kiểm soát; không chạy lại mù hoặc sửa trực tiếp ledger. Mật khẩu/tài khoản mẫu chỉ được tạo bằng DevelopmentSeeder có guard, không nằm trong migration.

Idempotency/retry/audit và số học/thời gian xem [hợp đồng lệnh](commands.md). Bằng chứng kiểm tra từng bước ở `docs/evidence/`.

## M02/M03: Kỳ ca và kho tại B04

Migration `2026_12_02_110000_create_shifts_tables.php` và `2026_12_02_120000_create_inventory_tables.php` phụ thuộc Identity/Catalog. UUID dùng CHAR(36)/ascii_bin, các FK RESTRICT cả delete/update, các mốc và created_at/updated_at nghiệp vụ dùng DATETIME(6). B04 chỉ có vị trí SITE; TRANSIT và FK tới receipt_line bổ sung khi triển khai module nguồn tương ứng.

| Bảng | Trường/ràng buộc chính |
|---|---|
| calendar_locks | Singleton id=1, CHECK và dòng khóa tạo từ migration; thao tác lịch/mở ca khóa trước các Site |
| business_periods | code UNIQUE; start_date/end_date, timezone, status/version; CHECK ngày kết thúc là ngày kế tiếp; active_slot STORED+UNIQUE chỉ một ACTIVE; live_start_date STORED+UNIQUE chỉ một ngày bắt đầu chưa CANCELLED; actor/mốc kích hoạt/đóng |
| business_period_sites | UNIQUE(period_id,site_id); NOT_OPERATING/PARTICIPATING/SKIPPED; CHECK reason/by/at đồng bộ khi nghỉ |
| shifts | site/period/mode/status/responsible/opened/closed/version; active_site_id STORED+UNIQUE cho OPEN/COUNTING; UNIQUE(site,period), UNIQUE(site,id,period); composite FK tới participant và CHECK metadata đóng |
| opening_balances | code UNIQUE, site/opening_at/status/total_qty/counted_total_qty/count_confirmed/draft_lines JSON/notes/actor/mốc/version; posted_site_id STORED+UNIQUE cho POSTED; CHECK POSTED có số cân đã xác nhận khớp tổng và metadata ghi sổ |
| opening_balance_lines | UNIQUE(opening,lot,condition), UNIQUE(opening,line_no); lượng dương DECIMAL(18,3), unit_cost nullable DECIMAL(18,4), SELLABLE/HOLD |
| lots | lot_code UNIQUE, product/origin OPENING hoặc SUPPLIER_RECEIPT, nguồn độc quyền theo CHECK; NCC/ngày gốc nullable, FIFO ước tính có lý do, original_qty, giá/hẹn giá/version; index(product,fifo_at,id) |
| lot_cost_versions | UNIQUE(lot,version), UNIQUE(lot,id); giá không âm, actor/mốc/lý do. Composite FK lots(id,current_cost_version_id) → (lot_id,id) bảo đảm pointer thuộc đúng lô; PENDING có pointer null, KNOWN có pointer |
| stock_locations | type SITE, site UNIQUE, UNIQUE(site,id); không tạo vị trí TRANSIT giả ở B04 |
| stock_balances | UNIQUE(location,lot,condition), qty>=0 DECIMAL(18,3), version>=1 |
| stock_events | UNIQUE(type,source_document_type,source_document_id), idempotency_key CHAR(64) UNIQUE; posted_at/actor; UNIQUE(id,type) cho composite FK |
| stock_movements | event/type/line/site/location/lot/condition/qty_delta/shift/period; UNIQUE(event,line); composite FK event/type, site/location, site/shift/period; CHECK lượng khác0 và chỉ OPENING được thiếu cả ca/kỳ |

Lưu nháp chưa tạo lô/dòng nguồn/ledger. PostOpeningBalance khóa Site và chứng từ, kiểm số cân cùng danh mục active, vật hóa lô/dòng, gọi PostStockEvent trong cùng outer transaction rồi chuyển Site READY_TO_OPERATE. Tồn0 có event nhưng không có movement0/balance giả. Hai điểm có thể dùng chung lô OPENING đã ghi, giữ origin/FIFO/giá đầu và cộng original_qty dưới khóa; cần quyền đọc nguồn hiện tại. Không thay khóa nghiệp vụ bằng kiểm tra SELECT không khóa.

PostStockEvent chỉ tham gia transaction bên ngoài, dùng resolver theo loại nguồn để kiểm đối chiếu dòng nguồn/quyền; production đăng ký OPENING và GOODS_RECEIPT. Kết quả query nhiều SELECT dùng snapshot mysql_report REPEATABLE READ, quyền kiểm trên kết nối mặc định theo trạng thái hiện tại. Đối soát dùng snapshot READ ONLY riêng, đọc union ledger/balance và không tự sửa.

FK request_results.site_id có thể khiến lệnh cạnh tranh chờ ngay INSERT request_results trước khi tới SELECT Site FOR UPDATE. Bằng chứng concurrency phải ghi đúng câu query đang chờ; whole-command retry xử lý deadlock/lock timeout, không bỏ FK để khớp giả định về vị trí chờ.

## M04: Phiếu dự kiến và thực nhận tại B05

Migration `2026_12_02_130000_create_purchasing_tables.php` thêm các bảng sau M02/M03. UUID/FK dùng CHAR(36)/ascii_bin, ON DELETE/UPDATE RESTRICT; thời điểm DATETIME(6), lượng DECIMAL(18,3), giá DECIMAL(18,4).

| Bảng | Ràng buộc và ý nghĩa |
|---|---|
| purchase_plans | Mã UNIQUE; supplier/site/created_by; expected_date, version; DRAFT/SENT/PARTIAL/RECEIVED/CLOSED_SHORT/CANCELLED. CHECK bắt buộc actor/thời điểm/lý do đúng trạng thái; RECEIVED có completed_at |
| purchase_plan_lines | UNIQUE(plan,product) và UNIQUE(plan,line_no); planned_qty >0, received_qty >=0; expected_date từng sản phẩm, optional_expected_cost nullable, proposed_sale_price nullable; giá không âm |
| goods_receipts | Chứng từ POSTED; FK(plan,site) và FK(site,shift,business_period) bảo đảm phạm vi thật; lượng >0, plan_version_before; người nhận, mốc nhận/ghi sổ, cờ chênh lệch |
| goods_receipt_lines | FK(receipt,plan), FK(plan,plan_line,product); một dòng dự kiến/lần nhận; accepted_qty >0; SELLABLE/HOLD; remaining_before_qty, over_received_qty = MAX(accepted − remaining,0); nhận thừa cần lý do |
| lots.origin_receipt_line_id | UNIQUE và FK(origin_receipt_line_id,product_id) → dòng nhận; mỗi sản phẩm trong một lần nhận có một lô mới, giữ cùng sản phẩm của nguồn |
| goods_receipt_attachments | PK(receipt,attachment), UNIQUE(attachment); ảnh dùng một phiếu, DATETIME(6) created_at. Action kiểm actor/purpose/site trước khi liên kết |
| lot_sale_price_suggestions | Giá bán gợi ý tại điểm theo lô; UNIQUE(lot,site,version), giá >=0, effective_at/changed_by; độc lập giá vốn và không đổi giao dịch bán cũ |

Lưu/gửi/sao chép/hủy/đóng thiếu không phát sinh sổ kho. Chỉ DRAFT được sửa dòng dự kiến. Sao chép giữ nguồn và tạo DRAFT mới, đặt lại lượng đã nhận bằng0 và ngày dự kiến mới. Phiếu đã có thực nhận không hủy; đóng thiếu giữ nguyên planned_qty/received_qty cùng các chứng từ đã nhận.

`ReceiveGoods` sở hữu outer CommandRunner transaction, khóa Site → Shift → Plan → dòng nguồn → danh mục theo thứ tự → ảnh/vị trí/lô. Kiểm ca OPEN, điểm READY, expected_shift_id và phiên bản phiếu. Tạo receipt/dòng/lô, tăng lượng đã nhận, gọi PostStockEvent loại SUPPLIER_RECEIPT nguồn GOODS_RECEIPT và ghi audit/outbox/result nguyên tử. Nhận96/100 chỉ tăng96; bổ sung4 tạo receipt/lô khác. Resolver đối chiếu đầy đủ dòng, lượng, ca/kỳ, FIFO và mốc nhận trước khi ghi ledger/balance.

Thời điểm nhận lấy từ clock máy chủ, không nhận ngày nguồn từ client. Lô lưu origin_received_at=fifo_at, ngày lịch nhận UTC+7 và toàn bộ snapshot hạn giá do CostDueDate tính. `CRM_SUPPLIER_COST_DUE_DAYS` mặc định2; đổi cấu hình chỉ áp dụng lần nhận sau, không tính lại lô cũ. `optional_expected_cost` là giá dự kiến, không tự chuyển thành giá vốn đã xác nhận. Lần nhận chỉ ghi KNOWN/cost version khi có unit_cost thực được người có costs.manage xác nhận; null và0 khác nhau. Giá bán gợi ý có lịch sử riêng.

Ảnh thực nhận có purpose GOODS_RECEIPT_IMAGE, scope site và owner, lưu private tách PRODUCT_IMAGE. Ảnh chưa liên kết chỉ chủ có quyền tạo tại điểm đọc; đã liên kết cần quyền đọc receipt hiện tại tại đúng điểm. Không có public URL hoặc path/disk trong response. Nhận hàng không bắt buộc có ảnh.

Outbox mua hàng có ba nguồn thật: purchase-plan.sent, goods-receipt.discrepancy, purchase-plan.completed. Snapshot người nhận được xác định trên server trong giao dịch nguồn; dispatcher kiểm quyền hiện tại trước inbox/push. Chưa có gateway FCM/APNs thật.

GET request-results cho bảy operation Purchasing và `sales.post` của B06 đã đăng ký, kiểm actor/site/key và quyền đọc nguồn hiện tại. Không dùng model/actor do client chỉ định. Không tìm thấy kết quả là chưa xác định, phải giữ key và payload để tra lại hoặc gửi lại cùng lệnh; không kết luận rằng lệnh chưa commit.

## M05 · Bán FIFO B06

Migration `2026_12_02_140000_create_sales_tables.php` chỉ tạo ba bảng bán gốc. Schema đảo/trả/điều chỉnh bổ sung ở B08; chưa có cột thu tiền hoặc công nợ trong B06.

| Bảng | Ràng buộc và dữ liệu |
|---|---|
| sales | Mã UNIQUE; FK(site,shift,period); sale_kind RETAIL/WHOLESALE và customer_id FK, WHOLESALE không được null; seller/status POSTED/version/posted_at(6), total_qty(18,3), total_amount(20,0) không âm, preview_fingerprint SHA-256; notes |
| sale_groups | UNIQUE(sale,group_no), FK product; tổngkg>0, đơn giá(18,4)≥0, confirmed_amount(20,0)=ROUND(qty×price,0), rounding_rule=LARGEST_REMAINDER_FIFO. Cho phép cùng sản phẩm nhiều nhóm để bán hai giá |
| sale_items | FK(sale,group,product), FK(lot,product); UNIQUE(sale,line_no) và UNIQUE(group,lot); qty(18,3)>0, unit_price(18,4), exact_amount(38,7)=qty×price; line_amount(20,0)=FLOOR(exact_amount)+rounding_allocation, phần phân bổ chỉ0hoặc1 |

`lots(id,product_id)` có UNIQUE bổ sung để FK kiểm đúng sản phẩm của dòng bán. UUID/FK ascii_bin và RESTRICT, timestamps(6) nhất quán với nền kho.

Nháp bán là form trước chốt, không tạo row DRAFT hoặc giữ tồn. `PreviewSale` đọc bằng mysql_report snapshot, chỉ SELLABLE ở SITE đã chọn, sắp FIFO theo fifo_at rồi lot_id và dùng lượng ảo chung cho mọi nhóm cùng sản phẩm. HALF_UP ở tổng nhóm, floor từng dòng rồi chia đồng còn lại theo phần lẻ lớn nhất; hòa theo FIFO/lot_id/line_no. Không dùng float, không đổi tiền khách trả khi đổi số lô mà giữ cùng kg/giá.

Token preview dùng Crypt xác thực/mã hóa, TTL300giây theo Clock, gắn actor/site/expected_shift/cart hash và hash toàn bộ candidates/balance versions cùng phân bổ/tiền đã xem. Không lưu token thô trong sales. `PostSale` chỉ xác thực token cho lệnh mới trong handler sau CommandRunner replay; dưới khóa site→shift→catalog→location→lots theoid→balances, đọc lại đầy đủ tập lô. Tồn/phân bổ đổi trả STOCK_CHANGED để xem lại; không tự chấp nhận lô mới.

Chốt nguyên tử sales/groups/items, SALE stock event/movements, balances, audit và request result. `SaleStockSourceResolver` đối chiếu actor, trạng thái, điểm/ca/kỳ, kg/tiền từng nhóm và tổng đơn; cùng lô qua hai nhóm vẫn xuất đúng tổngkg. Replay cùng key/payload có quyền sales.view hiện tại trả chứng từ trước kiểm ca/expiry/stock; tạo mới vẫn cần sales.create và ca OPEN/STOCK_ONLY. Giá vốn chưa biết không chặn xuất bán; Resource bán không trả NCC/giá vốn. Customer_id/hồ sơ bị bỏ khỏi projection nếu thiếu customers.view.

## M06 · HOLD, hao hụt, kiểm kê và đóng ca B07

Migration `2026_12_02_150000_create_stock_count_tables.php` thêm 10 bảng core. Tất cả scope dùng FK điểm/ca/kỳ, dòng dùng FK vị trí/lô/sản phẩm; UUID ascii_bin, RESTRICT, mốc nghiệp vụ DATETIME(6), kg DECIMAL(18,3). Không tạo bảng hoặc tham chiếu payments.

| Bảng | Dữ liệu và ràng buộc chính |
|---|---|
| stock_condition_changes / lines | POSTED, nguồn/đích SELLABLE hoặc HOLD khác nhau; kg dương; before/after giảm một bên và tăng bên kia cùng lượng; lý do và người xác nhận |
| waste_documents / lines | Kg dương, lý do WASTE, before − qty = after không âm; stock_count_id nullable UNIQUE để phân biệt hao hụt thường và khoản từ Close |
| stock_counts | DRAFT/SUBMITTED/APPROVED/POSTING/POSTED/CANCELLED, version và metadata từng bước; một phiên đang dùng mỗi shift qua generated UNIQUE; source_manifest/cutoff_totals và fingerprint bất biến của mốc Begin |
| stock_count_lines | Một dòng mỗi lô/tình trạng; book balance ID/version có composite FK, cùng null khi chưa có balance; actual null khác 0; new_waste ≤ book; expected và adjustment là generated; chênh lệch cần lý do, tăng cần verification_note |
| inventory_adjustments / lines | Một hồ sơ mỗi count, đúng version đã duyệt; mỗi delta khác 0 nhưng tổng có thể 0; before + delta = after không âm; giữ nguồn count line, lý do và xác minh |
| shift_close_snapshots | UNIQUE shift và count; version 1, cutoff và cost_snapshot_at riêng; số dư/số cân/tổng, manifest và close event IDs; actual = cutoff − new_waste + adjustment; không có số tiền giá vốn/lãi |
| shift_close_cost_lots | UNIQUE(snapshot,lot); PENDING không có pointer giá; KNOWN có version/recorded_at; composite FK giữ cost_version thuộc đúng lot; không lưu unit_cost |

`attachments` thêm binding type/id cùng null hoặc cùng có giá trị, giới hạn ba nguồn WASTE_DOCUMENT/STOCK_COUNT/STOCK_CONDITION_CHANGE. Header giữ danh sách ảnh hiện dùng; ảnh đã tháo khỏi nháp vẫn giữ binding cũ để không tái sử dụng. Xem [hợp đồng ảnh](inventory-images.md).

Begin chụp lô còn lượng dương hoặc có hoạt động trong ca hiện tại, gồm lô vừa hết hàng. Balance 0 từ ca cũ không kéo vào lần đếm mới. Manifest dùng ID sự kiện thật; không lấy MAX(UUID) hoặc lọc lại timestamp làm mốc lịch sử. Các cột JSON nội bộ được chiếu qua Resource allowlist và quyền trường, không trả nguyên model.

Close chuyển count APPROVED → POSTING → POSTED và shift COUNTING → CLOSED trong một transaction. Chỉ nguồn chuyên biệt STOCK_COUNT_WASTE/ADJUSTMENT được ghi khi COUNTING; source resolver xác minh phiên, người chốt và dòng đã duyệt. Không tạo event rỗng khi không chênh. Snapshot, ledger, outbox, audit và request result cùng rollback. Chi tiết tại [stock-counts.md](stock-counts.md).

## M07 · Điều chuyển và quan sát vật lý B09

Migration `2026_12_02_170000_create_transfer_tables.php` mở rộng M03/M06 bằng migration riêng, không sửa DDL `120000` đã có. Bảng mới dùng UUID CHAR(36)/ascii_bin, FK RESTRICT cả update/delete, kg DECIMAL(18,3), mốc nghiệp vụ DATETIME(6); các chứng từ có code UNIQUE. Đây là mô tả source migration, không thay bằng chứng chạy nâng cấp/kiểm thử.

| Bảng hoặc phần mở rộng | Ràng buộc và dữ liệu chính |
|---|---|
| transfers / transfer_lines | Hai đầu khác nhau, version≥1; trạng thái DRAFT/CANCELLED hoặc metadata dispatch đầy đủ cho POSTING/IN_TRANSIT/PARTIALLY_RECEIVED/DISCREPANCY/COMPLETED; ca xuất thuộc nguồn qua composite FK. Dòng UNIQUE(transfer,lot) và UNIQUE(transfer,line_no), FK lot/product, planned_qty>0; dispatched_qty nullable trước xuất |
| transfer_receipts / transfer_receipt_lines / transfer_receipt_allocations | Header POSTING/POSTED version1, đúng đích/ca/kỳ và source_fingerprint; UNIQUE(transfer,receipt_ref). Mỗi dòng gốc chỉ một lần trong receipt; declared=accepted+excess, declared>0; excess>0 cần vị trí/lý do. Allocation qty>0, SELLABLE/HOLD, UNIQUE(receipt_line,condition); tổng allocation=accepted được source writer/resolver chứng minh |
| transfer_inspections / transfer_inspection_lines | Inspection POSTING/POSTED version1, đúng đích/ca/kỳ, source manifest/fingerprint. Một dòng gốc mỗi inspection; transit/free/accepted/represented_short/short không âm; represented_short+short≤transit; manifest không trả nguyên qua API |
| transfer_discrepancies / transfer_discrepancy_links | EXCESS độc quyền nguồn receipt_line và có vị trí; SHORT độc quyền nguồn inspection_line. Composite FK giữ cùng transfer/line/lot/product và đích/ca/kỳ. declared>0, 0≤unresolved≤declared; OPEN khi còn lượng, RESOLVED khi0. Link RECEIVE_ADDITIONAL/TRANSIT_WASTE qty>0, unique nguồn; source_document_id/source_line_id là UUID đa loại, writer/state kiểm typed proof POSTED đúng nguồn, không dựa vào FK đa hình giả |
| transfer_transit_wastes | POSTING/POSTED version1, qty>0, fingerprint; composite FK tới đúng dòng/lô/sản phẩm và discrepancy_type generated cố định SHORT. responsibility_site/shift/period có composite FK; action kiểm điểm chịu trách nhiệm là một đầu của phiếu và lý do WASTE active |
| stock_count_physical_lots | UNIQUE(stock_count,lot), composite FK(count,site); excluded_qty>0, frozen observation_manifest, physical_qty nullable≥excluded, separation_confirmed chỉ true khi có số cân. Writer kiểm raw physical=sum actual SELLABLE/HOLD+excluded; không nhập EXCESS vào HOLD hoặc adjustment |
| shift_close_snapshots.physical_lots | JSON nullable cho snapshot cũ; Close mới copy số cân toàn lô/phần loại trừ/manifest để đọc lịch sử bất biến. Resource cũ không có dữ liệu trả[] và lọc ID nguồn theo current ACL |

`stock_locations` thêm `transfer_id` UNIQUE/FK và UNIQUE(id,type); CHECK giữ SITE có site_id, không transfer_id; TRANSIT có transfer_id, site_id null. Mỗi TRANSIT gắn đúng phiếu. `stock_movements` thêm `location_type` server-derived và FK(location_id,location_type); generated `site_location_id` chỉ bằng location_id với SITE, để composite FK(site_id,site_location_id) tiếp tục khóa đúng phạm vi SITE. Movement TRANSIT vẫn lưu site_id/shift/period của đầu chịu trách nhiệm thao tác, không giả TRANSIT là tồn SITE hoặc buộc cả hai đầu cùng OPEN.

Query tồn/sổ/kiểm kê theo điểm phải giới hạn location type SITE; đối soát ledger toàn location và tổng tồn hệ thống vẫn bao gồm TRANSIT. EXCESS là quan sát ngoài balance, không có stock condition; Begin freeze theo count+lot và Close giữ bản sao. Chi tiết tại [thiết kế điều chuyển](transfers-design.md) và [kiểm kê quan sát](transfer-count-observations.md). B09 chưa có reservation hoặc RETURN_TO_SOURCE của B10.

`down()` kiểm guard **trước DDL**: từ chối nếu có lịch sử transfer/receipt/inspection/waste/physical count, vị trí hoặc movement TRANSIT kể cả balance đã0, hay physical_lots snapshot không rỗng. Không tự xóa lịch sử để rollback. Chỉ schema chưa có các dữ liệu này mới được tháo M07 và khôi phục ràng buộc SITE; trường hợp có lịch sử dùng forward migration đã review hoặc phục hồi bản sao lưu.

## Mở rộng trả nguồn B10.01–.03

Migration mới `2026_12_02_180000_create_transfer_return_tables.php` chạy sau M07; không sửa migration đã áp dụng. Bốn bảng `transfer_resolutions`, `transfer_return_receipts`, `transfer_return_confirmations`, `transfer_return_closures` lưu lượng dành và các chứng từ hai đầu. Invariant `qty = received_qty + reserved_qty + released_qty`; mã phiếu duy nhất trên dòng gốc và receipt_ref duy nhất trong hồ sơ. FK composite giữ đúng SHORT/dòng/lô/hai điểm/ca. Nhận thực dùng typed source `TRANSFER_RETURN_RECEIPT`, giữ nguyên lô/FIFO.

Down từ chối khi có lịch sử trả, link RETURN_TO_SOURCE hoặc typed event; chỉ được tháo schema trống. Khi kiểm tra down M07 trống, phải tháo190000 rồi180000 trước, lên lại theo thứ tự ngược như Laravel quản lý dependency. Đây là các phần mở rộng core điều chuyển, không phải nhóm M08 tiền trong plan. Checkpoint180000 là81bảng/19migrations, xem [contract trả](transfer-returns.md) và [bằng chứng trước](evidence/B10-20261202.md).

## Đối soát và bù sai số B10.04–.07

Migration `2026_12_02_190000_create_transfer_compensation_tables.php` thêm `transfer_compensations`, `transfer_compensation_confirmations`, `transfer_compensation_postings`; các migration đã áp dụng giữ nguyên. Header dẫn EXCESS/dòng/lô/hai đầu và optional negative adjustment line. FK giữ cùng nguồn/lô/SELLABLE; typed proof mới kiểm tính âm, POSTED/CLOSED, lịch sử movement/snapshot và giới hạn chưa được bù. Có hai mode AVAILABLE_STOCK/COUNT_CORRECTION và2/3stage events, với quyền hai người xác nhận hiện tại.

Confirmation lưu fingerprint riêng từng đầu, tách khỏi ca hiện tại. Metadata WAITING không ghi kho; chỉ apply trong hai ca OPEN hiện tại mới ghi toàn chuỗi một transaction. Stage POSTING không được reader cộng vào tồn. Link COMPENSATION_RECEIPT giải đúng EXCESS; dòng xuất/receipt/count/snapshot gốc bất biến.

Dev FlyEnv hiện84bảng/20migrations. Ba bảng mới trống, hash80bảng cũ ngoài migrations giữ nguyên, đối chiếu kho0lệch. Recovery sau lỗi DDL đã thử trên schema/user riêng bằng backup trước nâng cấp:81/19→partial82/19→restore81/19→forward84/20, dữ liệu cũ/FK giữ đúng. Không dùng down để xóa lịch sử và không gọi đây là nghiệm thu backup đầy đủ B12. [Contract](transfer-compensations.md), [bằng chứng](evidence/B10-compensation-20261202.md), [recovery](evidence/B10-compensation-ddl-recovery-20261202.md).
