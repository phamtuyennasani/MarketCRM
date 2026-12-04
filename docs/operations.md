# Chạy và kiểm tra MarketCRM

Tài liệu vận hành CRM Laravel/MySQL cho kho, mua/bán, thu tiền/công nợ, sửa phiếu, hoàn tiền, kiểm đếm/bàn giao và báo cáo. B01–B19 đã đạt local, xem [tiến độ](implementation-progress.md). Đọc [đặc tả Laravel](CRM_LARAVEL_IMPLEMENTATION.md), [database](database.md), [OpenAPI](openapi.yaml) và [hợp đồng B19](b19-crm-acceptance-contract.md). Chỉ triển khai Flutter sau G-CRM. Nghiệm thu local không tự xác nhận đã triển khai production hoặc gửi FCM/APNs thật.

Xem [hướng dẫn giao diện](ui-guide.md) để chọn sáng/tối/theo thiết bị, dùng bộ lọc và ngữ cảnh sạp, phân biệt số tiền chưa xác định với0đ và xử lý các trang lỗi.

## Database đang dùng: đầy đủ chức năng

Từ đợt nâng đêm03–04/12/2026, `marketcrm_dev` tại FlyEnv localhost:3306 dùng schema chung 118 bảng / 29 migration và `CRM_PAYMENTS_ENABLED=true`; không còn cấu hình core/full. Dữ liệu cũ được bảo toàn; các module tiền và quyền quản lý cần thiết đã bật. [Biên bản triển khai và backup](evidence/DATABASE-full-upgrade-20261204.md). Các bước nghiệp vụ dưới đây dùng để ghi số dư/chứng từ hợp lệ, giữ lịch sử sổ đang có.

## Chuyển sổ và bật phần tiền tại một điểm

Quy trình dùng trên môi trường đã nâng schema chung và có bản sao khôi phục kiểm chứng. Mỗi điểm chuyển riêng; ca STOCK_ONLY cũ giữ nguyên. `/crm/receivable-cutovers` cần `payments.cutover.manage` tại điểm. Không sửa SQL setting/epoch hoặc đổi mode ca để bỏ qua quy trình.

1. **Chuẩn bị:** chọn điểm, mã đợt và căn cứ. PREPARING chưa khóa kho; cutoff đề xuất chỉ tham khảo. Đối chiếu khách/nợ bên ngoài, lên lịch chốt ca kho cuối.
2. **Chốt kho thật:** hoàn tất lệnh tại điểm, kiểm kê/duyệt/chốt STOCK_ONLY. Màn chuyển sổ chọn ca cuối theo kỳ, snapshot bất biến và fingerprint; không dùng snapshot điểm khác hoặc biên bản chưa chốt.
3. **Khóa sổ cũ:** xem lại rồi Freeze đúng version. Server kiểm không còn OPEN/COUNTING, lấy cutoff UTC6 lúc thành công. LEGACY_FROZEN chặn mở thêm ca kho. Không có unfreeze công khai.
4. **Nhập nợ đầu:** `/crm/opening-receivables`, quyền `receivables.initialize` và quyền đọc liên quan. Xác nhận từng khách có căn cứ, kể cả **0**. Chưa xác nhận giữ NOT_INITIALIZED/balance=null; không nhập 0 hàng loạt để qua bước.
5. **Chuẩn bị kỳ tiếp:** kỳ ACTIVE sau kỳ legacy, điểm chưa có ca trong kỳ, participant không SKIPPED. Kiểm phân công, quyền và nguồn tiền thực nhận.
6. **Kích hoạt:** xác nhận đúng version/basis. Server tạo epoch và ACTIVE nguyên tử. Operator bật `CRM_PAYMENTS_ENABLED` riêng cho môi trường đã sẵn sàng; request không bật cấu hình. Không cần mọi khách READY, nhưng account chưa READY tiếp tục bị chặn giao dịch yêu cầu tài khoản.
7. **Mở ca:** `/crm/shifts` lấy opening-context từ server. CASH cần `shifts.open`, `shifts.view`, `cash.view`, `cash.sessions.open` đúng điểm. Tiền đầu ca là chuỗi đồng; tiền dương bằng tổng toàn bộ nguồn chọn. Tiền 0 phải xác nhận rõ, server tạo ZERO_OPENING_COUNT. Client không gửi mode/epoch.

Mở ca/quỹ cùng transaction; lỗi tạo ca, dùng nguồn hoặc ghi OPENING rollback cả hai. Một nguồn chỉ dùng một lần chung OPENING/FUNDING. Bàn giao NEXT_SHIFT chỉ thành nguồn sau thực nhận; giấy bàn giao, giao quản lý hoặc khoản tranh chấp không tự cấp quỹ. Khi form báo BLOCKED, xử lý nguyên nhân rồi tải lại ngữ cảnh trước xem lại/xác nhận.

## Thao tác tiền và quyền

| Màn hình | Thao tác/quyền chính |
|---|---|
| `/crm/sales/create` | CASH checkout: `sales.create`, quyền thu tương ứng, account READY khi cần; xem tiền đơn, trả nợ cũ, thực giữ, tiền thừa, nợ sau; khách lẻ trả đủ |
| `/crm/debt-collections/create`, `/crm/payment-receipts` | `payments.receive`/`payments.view`; thu sau không viết lại snapshot checkout gốc |
| `/crm/customer-accounts` | `payments.view` và `customers.view`; không lộ hồ sơ khách qua tài chính khi thiếu quyền |
| `/crm/settlement-corrections` | `payments.correct` và quyền nguồn; sửa số tiền/nhầm khách bằng chứng từ liên kết, không sửa/xóa phiếu cũ |
| `/crm/return-financial-resolutions` | Đăng ký/duyệt xử lý trả/đảo, `refund.approve` cho quyết định duyệt; nhận hàng chưa chứng minh đã hoàn tiền |
| `/crm/refund-obligations`, `/crm/refund-payouts` | `refund.pay`: lập ý định dành quỹ, xác nhận thực chi từng phần hoặc hủy để giải phóng phần dành; nghĩa vụ còn lại giữ qua ca sau |
| `/crm/cash-sources`, `/crm/cash-sessions` | `cash.sources.confirm` xác nhận thực nhận, `cash.sessions.fund` dùng nguồn chưa tiêu thụ, `cash.view` đọc quỹ |
| `/crm/cash-fund-movements` | `cash.remit`: lập/giao nhận nộp giữa ca; chưa xác nhận không tự trừ như đã giao |
| `/crm/cash-counts` | `cash.count` nhập/trình; `cash.count.approve` duyệt, cùng mốc khóa kho |
| `/crm/cash-handovers` | `cash.handover` lập/gửi/thực nhận; `cash.handover.resolve` xử lý trách nhiệm chênh lệch; phần nhận/chưa nhận/tranh chấp theo dõi riêng |
| `/crm/reports/payments/{kind}` | `revenue`, `collections`, `receivables`, `refunds`, `cash`, `handovers`; `reports.view` cùng quyền nguồn, chi tiết quỹ còn cần `cash.view` |

Vai trò không thay quyền; kiểm assignment/ACL nguồn khi đọc, preview, ghi, tải ảnh/CSV. COUNTING dừng giao dịch mới; replay đã commit kiểm quyền đọc hiện tại. Chốt CASH cần cả kiểm kê kho và kiểm đếm quỹ đúng mốc/version. ORIGINAL giữ snapshot đóng, EFFECTIVE hiển thị điều chỉnh tới mốc đọc; available cash không phải tổng tiền đã thu.

## Mất phản hồi, log và đối chiếu

Giữ nguyên operation, request key và payload đã xem lại khi timeout/mất body. Tra kết quả hoặc gửi lại đúng nội dung. HTTP202 là còn xử lý; HTTP404 lookup chưa đủ kết luận chưa ghi. Không đổi key/tự lấy preview mới khi chưa rõ kết quả. Lỗi xác định rollback/version/token giữ form và yêu cầu người dùng xem lại chủ động.

Kết quả mở ca có version ca ở ngoài, version quỹ trong `cash_session`. Lookup sau cấp quỹ/kiểm đếm trả tiền lúc mở; lấy số dư hiện tại qua GET ca/quỹ riêng. Mất quyền ghi/tắt runtime không tự chặn lịch sử; vẫn cần quyền đọc hiện tại. Log operation/key/actor/site/source, UTC6 và mã lỗi trong vùng hạn chế truy cập; không log PAT/password/FID giải mã.

Chạy từ backend với đúng cấu hình môi trường:

```sh
../scripts/php.sh artisan crm:check-database
../scripts/php.sh artisan crm:reconcile-inventory
../scripts/php.sh artisan crm:reconcile-receivables
../scripts/php.sh artisan crm:reconcile-settlement-corrections
../scripts/php.sh artisan crm:reconcile-refunds
../scripts/php.sh artisan crm:reconcile-cash
```

Đọc counters/exit từng lệnh, không bỏ lỗi nguồn dù balance khớp. Dừng ghi phần liên quan khi sai ledger/proof; giữ log/source IDs, sửa bằng chứng từ/forward fix đã review. Mỗi CLI có snapshot riêng; đối chiếu xuyên năm sổ cần dừng ghi/drain worker hoặc cùng bản sao nhất quán. Core chỉ chạy inventory, CLI tài chính từ chối trước payments SQL.

Theo dõi request pending quá hạn, lock/retry bất thường, tiền dành cho payout/correction, bàn giao chưa giải quyết, outbox/configuration errors, valuation lease/FAILED và backup gần nhất đã thử restore. Scheduler/worker dùng đúng cấu hình, restart sau đổi code. Gateway fake kiểm server; PROVIDER_ACCEPTED chưa chứng minh thiết bị đã nhận push.

## Backup, phát hành và rollback

Dùng [CLI backup/restore](backup-restore-cli.md), giữ DB/ảnh/khóa/manifest trong nơi riêng. Release checkout phải khớp source/schema binding của bundle. Giữ DDL ổn định khi logical backup; restore vào đích rỗng do runner sở hữu, kiểm native FK/CHECK/grants, canonical, năm sổ, ảnh/khóa, replay và CSV. Đổi source/lock rồi không coi bundle cũ là cùng release.

G-CRM là nghiệm thu môi trường thử. Đưa dữ liệu thật/production vào chạy là đợt riêng, cần cửa sổ chuyển đổi, người đối chiếu nợ/quỹ, quyền, bản sao đã thử restore và xử lý mất kết nối.

Rollback ứng dụng: dừng ghi, drain worker/lệnh, giữ log và backup trước đổi release. Chỉ quay về bản tương thích schema/claim/source hiện có; không down schema có ledger hoặc đổi CASH về STOCK_ONLY. Nếu cần phục hồi dữ liệu, dùng bundle/release khớp vào đích riêng, kiểm canonical/ảnh/khóa/năm sổ và đọc/replay trước mở ghi. Tránh hai bản ứng dụng cùng tiêu thụ nguồn/outbox lúc đổi đích.

## Vận hành B11

`crm:recover-lot-valuations` chạy mỗi phút; request được lưu trong transaction giá nên lỗi queue không làm mất việc. Tối đa5 lần lỗi tự động, giữ FAILED để kiểm tra nguồn/log; sau khi sửa dùng `crm:recover-lot-valuations --retry-failed --limit=100`. Cờ này chỉ operator gọi, không dùng trong scheduler; không hồi sinh phiên đã bị thay thế. Job có timeout60s/lease120s, worker cũ không được publish sau khi hết lease. Xem [contract](costs-and-reports.md) và [bằng chứng](evidence/B11-costs-reports-20261202.md).

`crm:remind-overdue-lot-costs` mỗi15 phút theo Asia/Ho_Chi_Minh; tối đa một digest/người/ngày, có outbox và recheck quyền/giá trước gửi. Worker xử lý notification delivery như nền B03; không gọi provider trong transaction giá/kho. Lô hết hàng vẫn phải nhập giá; giá0 hợp lệ.

Backup DB phải gồm `report_exports.csv_content`, manifest và các phiên giá/run. CSV private `reports/{id}.csv` là cache, tải sẽ kiểm checksum và tạo lại từ DB nếu thiếu; không cần phục hồi cache để giữ artifact gốc. Tiếp tục backup ảnh private/APP_KEY như runbook B12, không coi thử lỗi DDL B11 là toàn bộ phục hồi vận hành.

## Chuẩn bị máy

Môi trường nền được chọn: PHP 8.4.27 (pdo_mysql, bcmath, sodium và các extension theo platform check), Composer, Node 26/npm 11 và MySQL 9.6.0. MySQL được đổi sang bản FlyEnv theo yêu cầu người dùng ngày 02/12/2026; các kết quả kiểm thử trước đó trên 8.4.13 giữ trong bằng chứng lịch sử. Source phụ thuộc chính xác nằm trong composer.lock/package-lock.json. Kiểm tra CLI và PHP của web server cùng phiên bản; MySQL server được kiểm tra từ kết nối thực. CI tiếp tục dùng Composer 2.10.2 và Node 26.0.0; bản Windows đang chạy Node 26.13.1/npm 11.20.0.

MySQL9.6 phải khởi động với `innodb_native_foreign_keys=ON`. Trước migration/test/release chạy `php artisan crm:check-database`; kết quả phải9.6.0/ON/1. Biến native là cấu hình startup, thay đổi cần owner restart server; CLI/guard không tự sửa FlyEnv. Khi server dùng chung, backup, xác nhận thao tác restart và kiểm lại dữ liệu sau restart. FlyEnv3306 đã được chuyển theo xác nhận người dùng ngày03/12, [biên bản](evidence/MYSQL96-native-fk-20261203.md). Helper local chỉ cấu hình instance do nó sở hữu; CI chỉ restart container đúng ID/image/owner của job. Cấu hình CI mới đã kiểm tĩnh/mock, chưa chứng nhận remote CI.

Starter được lấy từ nhánh dev-main chính thức tại commit `b5cff47d1430738194bf0ff4de154efae6a02262`: bản stable Packagist v1.0.1 còn Laravel 12 nên không đúng stack đã chốt. Source khởi tạo được giữ trong repository; các lần dựng lại dùng lockfile, không tải lại dev-main. Lockfile của nền hiện tại khóa Laravel 13.45 và Livewire 4.4.10.

`scripts/php.sh` chọn PHP 8.4, thử `php84` khi `php` trên PATH khác major/minor. Có thể đặt `CRM_PHP_BINARY` thành PHP executable 8.4 của máy; wrapper từ chối phiên bản khác. Workflow thủ công setup PHP 8.4 nên dùng `php` trực tiếp. Các helper shell cần Bash trên macOS/Linux/WSL; đường dẫn repository được tính từ vị trí script, không phụ thuộc thư mục clone hoặc tên tài khoản.

Windows/FlyEnv đã chuyển PHP mặc định trên PATH sang 8.4.28 ngày 04/12/2026; Composer 2.8.1 cũng chạy bằng bản này. Trong `backend`, kiểm tra `php -v`, `composer --version` và `composer check-platform-reqs` trước khi cài dependency. Composer dùng PHP thực trên PATH; `config.platform.php` chỉ đặt mục tiêu giải dependency, không đổi executable PHP. Nếu CLI lại dùng 8.3, chuyển CLI version của FlyEnv sang 8.4 đã cài rồi kiểm tra lại. [Bằng chứng local](evidence/PHP-CLI-Composer-20261204.md).

Nếu đã đặt `DEBUGBAR_ENABLED=true` nhưng Debugbar chưa xuất hiện, kiểm tra cả `APP_ENV=local`, `APP_DEBUG=true` và package discovery. Package có trong `vendor/` chưa bảo đảm cache `bootstrap/cache/packages.php` đã nạp provider. Chạy từ repository bằng PHP 8.4:

```sh
cd backend
../scripts/php.sh -v
../scripts/php.sh artisan package:discover
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan route:list --path=_debugbar
```

Nếu dùng PowerShell/FlyEnv, gọi executable PHP 8.4 của máy cho các lệnh Artisan trên; kiểm tra `php -v` trước khi dùng tên `php` trên PATH. PHP 8.3 sẽ bị Composer platform check chặn trước khi Artisan chạy. Không bỏ qua platform check. Khi đã nạp đúng, có năm route `_debugbar`, trang HTML có mã khởi tạo Debugbar và hai asset CSS/JavaScript trả HTTP200. Debugbar4.4.5 không bật trong `testing`/`production` và không chèn thanh công cụ vào JSON. [Kiểm chứng và cách sửa local 04/12/2026](evidence/DEBUGBAR-20261204.md); [package discovery của Laravel](https://laravel.com/php/docs/13.x/packages#package-discovery).

Từ thư mục gốc repository:

```sh
scripts/php.sh -v
scripts/php.sh "$(command -v composer)" --version
node --version
npm --version
mysql --version
bash scripts/local-database.sh
```

Script local-database khởi động MySQL riêng tại 127.0.0.1:13306 và sinh backend/.env, .env.testing, .env.browser cùng credential local. Không đưa các file này hoặc data directory MySQL vào git. Khi chạy lại, giữ cấu hình/dữ liệu đã có; đọc thông báo của script nếu cổng đã bị chiếm hoặc thiếu binary mysqld. Mỗi bản clone được cấu hình riêng; cổng 13306 là mặc định local, không phải dịch vụ production.

Cài source từ lockfile trong backend:

```sh
cd backend
../scripts/php.sh "$(command -v composer)" install
../scripts/php.sh "$(command -v composer)" check-platform-reqs
npm ci
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan migrate
npm run build
```

APP_KEY phải có giá trị trước khi chạy app; môi trường được sinh có khóa riêng cho local/test/browser. Khi dùng MySQL được quản trị bên ngoài thay cho script, tự tạo ba database/tài khoản biệt lập và cấu hình .env tương ứng theo database.md. Không dùng database có dữ liệu thật cho reset/migrate của test.

Database đang dùng đã có schema đầy đủ và `CRM_PAYMENTS_ENABLED=true`. Khi dựng từ backup, kiểm đích bằng `crm:check-database` rồi chạy forward `artisan migrate` sau khi có bản sao đã kiểm chứng. Mọi module luôn được nạp; không đặt `CRM_SCHEMA_PROFILE`. Các khoản nợ đầu, nguồn quỹ và ca giao dịch được ghi qua quy trình CRM có chứng từ. Giữ dữ liệu đang vận hành bằng forward migration; reset/seed phát triển chỉ dành cho database thử biệt lập.

## Dữ liệu phát triển B03

Trong `backend/.env` local, đặt `CRM_DEVELOPMENT_PASSWORD` thành mật khẩu riêng tối thiểu12 ký tự, hoặc cấp qua environment của process. Không có mật khẩu dự phòng trong source. `config/crm.php` đọc biến này; sau khi sửa cấu hình phải `config:clear` ở local hoặc dựng lại config cache của đúng môi trường. Không chia sẻ/commit `.env` và không dùng tài khoản mẫu trên production.

Chạy từ backend sau khi migration đã hoàn tất:

```sh
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan db:seed --class=DevelopmentSeeder
```

`DevelopmentSeeder` chỉ chạy với APP_ENV local/testing; testing còn phải qua database guard. Seeder tạo:

| Dữ liệu | Nội dung |
|---|---|
| Điểm | D01–D04, tên Điểm 1–4, active, opening_status=NOT_READY, ready_at=null |
| Quản lý | Username `manager`, email manager@marketcrm.test, role manager có toàn bộ mã quyền đã định nghĩa và phân công cả bốn điểm |
| Trưởng điểm | Username `leader.1` đến `leader.4`, email tương ứng @marketcrm.test, chỉ điểm tương ứng |
| Nhân viên | Username `staff.1` đến `staff.4`, email tương ứng @marketcrm.test, chỉ điểm tương ứng |
| Sản phẩm | DEMO_CA_CHUA, DEMO_CAI_XANH; đơn vị kg, danh mục thử |
| Nhà cung cấp/khách | DEMO_NCC, DEMO_KHACH; dữ liệu mẫu để thử form, không phải danh sách khách thật |
| Lý do | DEMO_HU_HONG (WASTE), DEMO_DIEU_CHINH (ADJUSTMENT) |

Tất cả tài khoản mới lấy mật khẩu ban đầu từ biến đã cấp. Chạy lại giữ username, mật khẩu, tên/trạng thái danh mục hoặc điểm đã tồn tại; PermissionSeeder và assignment của tài khoản mẫu được đồng bộ lại. Đây là công cụ dựng dữ liệu dev/test, không thay màn hình quản trị tài khoản thực. Leader/staff mặc định không có costs.view/costs.manage, hold.release hoặc quyền hoàn tiền. Tên vai trò không tạo quyền ngầm.

Web `/login` dùng tên đăng nhập và mật khẩu. Quản trị viên quản lý username tại `/crm/users`. Với database cũ, migration `2026_12_03_100000_add_usernames_to_users_table` lấy phần trước `@`, chuyển về chữ thường và xử lý tên trùng bằng đuôi `.2`, `.3`. Migration chỉ bổ sung username, giữ mật khẩu và phân quyền. Cần backup trước khi chạy migration core trên database đang sử dụng. Email liên hệ tiếp tục phục vụ xác minh/reset mật khẩu.

Seeder không tạo kỳ, ca, tồn đầu, stock balance, ledger hoặc thông báo giả. Chuỗi readiness là NOT_READY → OPENING_IN_PROGRESS → READY_TO_OPERATE; B03 chỉ tạo NOT_READY và không cho admin sửa trực tiếp readiness. Quy trình tồn đầu và sẵn sàng vận hành được bổ sung ở B04. Không tự sửa site thành READY_TO_OPERATE để bỏ qua quy trình.

## Chạy CRM local

Mỗi terminal chạy một tiến trình trong backend:

| Tiến trình | Lệnh |
|---|---|
| Web/API | `../scripts/php.sh artisan serve --host=127.0.0.1 --port=8000` |
| Vite khi phát triển giao diện | `npm run dev` |
| Database queue, khi có job nền | `../scripts/php.sh artisan queue:work --tries=3` |
| Scheduler local | `../scripts/php.sh artisan schedule:work` |

Mở http://127.0.0.1:8000/login. API health tại /api/v1/health; response không chứa credential hoặc đường dẫn máy. Không có tự đăng ký tài khoản công khai. Dùng tài khoản đã seed trên local hoặc tài khoản do người có identity.manage tạo. Dashboard/báo cáo lấy dữ liệu thật theo bộ lọc và quyền; môi trường rỗng hiển thị trạng thái rỗng.

| Trang CRM | Hành vi/quyền hiện có |
|---|---|
| Phạm vi sạp | Mặc định tổng các sạp trong quyền xem, bộ lọc riêng từng trang; lệnh ghi chọn sạp trong biểu mẫu hoặc dùng sạp của chứng từ, mọi action kiểm lại scope |
| /crm/sites, /crm/users, /crm/roles | identity.manage; tạo/sửa theo version, vai trò và assignment; khóa user/giảm quyền thu hồi truy cập |
| /crm/products, /crm/reasons | Tra cứu bằng catalog.view tại điểm; quản lý bằng catalog.manage toàn cục |
| /crm/suppliers | suppliers.view tại điểm hoặc suppliers.manage toàn cục |
| /crm/customers | customers.view tại điểm; quản lý bằng customers.manage; customers.create chỉ cho tạo nhanh tại điểm active được phân công |
| Danh mục /create, /{id}, /{id}/edit | Tạo/chi tiết/sửa; ngừng dùng bằng is_active=false, không có luồng xóa |
| /crm/notifications, /crm/notifications/{id} | Hộp thư/chi tiết theo user và quyền nguồn hiện tại; không chạy nghiệp vụ khi bấm đọc |
| /crm/notification-preferences | Bật/tắt push theo nhóm của tài khoản hiện hành; vẫn giữ hộp thư |
| /settings/profile, /settings/security | Thông tin tài khoản và đổi mật khẩu; thay mật khẩu thu hồi các phiên/token cũ |

Ảnh sản phẩm upload JPEG/PNG/WebP tối đa3072KiB và6000×6000px; lưu private tại `storage/app/private/catalog/`. URL ảnh vẫn cần session/token và Policy. Không dùng `storage:link` để công khai ảnh private. Chứng từ kho và ảnh chứng từ chưa thuộc phạm vi upload B03.

Nếu dùng Herd, trỏ site vào backend/public, sửa APP_URL cho phù hợp và dùng PHP 8.4.27. Không chạy hai HTTP server trên cùng cổng. Dashboard chưa có dữ liệu nghiệp vụ phải hiển thị đúng trạng thái, không dùng số mock làm báo cáo.

## API và vòng đời thiết bị

[OpenAPI](openapi.yaml) là hợp đồng hiện hành: 207 API luôn được đăng ký trên schema chung, gồm cả kho và tài chính. Quyền hiện tại, trạng thái chuyển sổ và mode ca quyết định thao tác được phép. Tạo/sửa user/site/role qua CRM và `IdentityAdministration`; không suy ra REST CRUD Identity từ màn quản trị. Chỉ dùng endpoint có trong hợp đồng và route source.

Từ repository root, chạy `scripts/php.sh scripts/check-openapi.php` sau khi thay route hoặc hợp đồng. Script kiểm YAML, toàn bộ reference nội bộ, operation ID duy nhất và tập method/path khớp route Laravel thực; đầu ra JSON có SHA-256 của hợp đồng. Đây là kiểm cấu trúc và độ phủ route, cần dùng thêm specification validator khi kiểm toàn bộ chuẩn OpenAPI.

`POST /api/v1/auth/login` nhận username/password/device_name/platform (android, ios hoặc ipados); trả201 với access_token, token_type=Bearer, device UUID do server cấp, user (có username), sites và quyền. API còn nhận email thay cho username để hỗ trợ client cũ; gửi đồng thời cả hai trường bị từ chối. Login có giới hạn5 lần/phút theo định danh/IP, chuẩn hóa chữ thường và khoảng trắng của username. API hiện không hỗ trợ nhập mã2FA; tài khoản có2FA được từ chối để không bỏ qua bảo vệ. Fortify web vẫn là luồng đăng nhập riêng.

Gửi `Authorization: Bearer <access_token>` cho API được bảo vệ. Middleware `auth:sanctum`, `active`, `auth.device` kiểm PAT thật, tài khoản active, thiết bị đúng chủ/token, chưa thu hồi và chưa hết hạn; cookie web hoặc Sanctum transient token không đủ. `X-Device-ID` không bắt buộc, nhưng nếu gửi phải khớp thiết bị của token. `CRM_AUTH_TOKEN_TTL_DAYS` mặc định30 ngày; cấu hình thời hạn ở backend trước khi cấp phiên, không nhận thời hạn/actor/quyền từ body login.

Login và GET `/me` đã xác thực trả `server_time`, `offline_read_until` theo UTC6; `/me` còn trả device/sites/permissions hiện tại bên cạnh `data` user. `CRM_OFFLINE_READ_TTL_MINUTES` mặc định480, phạm vi0–1440;0 khóa đọc offline ngay nhưng giữ truy cập online. Hạn đọc bằng min(now+TTL, expiry thiết bị, expiry PAT đã lưu); response private/no-store. Chỉ lần login/`/me` online thành công cấp lại hạn, không gia hạn từ cache hoặc đồng hồ client. Đây là hợp đồng backend cho B23; app sẽ ràng buộc cache theo user/device/site, dùng thời gian trôi đơn điệu, khóa khi reboot/đổi đồng hồ không chứng minh được và tải lại quyền khi nối mạng. Chưa có nghiệm thu cache/thiết bị Flutter.

`POST /auth/logout` chỉ thu hồi thiết bị hiện hành. `DELETE /auth/devices/{id}` chỉ nhận thiết bị thuộc chính user; khóa user, đổi mật khẩu hoặc giảm quyền/phân công thu hồi toàn bộ phiên/token/thiết bị và push binding liên quan trong transaction. Middleware vẫn kiểm trạng thái tài khoản mỗi request. Không xóa bản ghi thiết bị lịch sử; đặt token_id=null trước khi xóa PAT để giữ FK. Khi bảo trì token hết hạn phải đi qua luồng thu hồi thiết bị, không xóa PAT đang được FK tham chiếu bằng SQL hoặc prune trực tiếp.

Các lệnh Catalog/ảnh nhận `Idempotency-Key` header hoặc `request_key` trong body JSON/multipart; nếu gửi cả hai phải cùng chuỗi chính xác. Header-only/body-only dùng chung kết quả replay. Key chỉ nhận chuỗi ASCII in được, không whitespace, dài1–128 ký tự; thiếu/sai kiểu/multi-value/mismatch trả422 tại request_key. Không lấy key từ query. Giữ key/nội dung khi mất phản hồi hoặc nhận202 REQUEST_IN_PROGRESS; key khác nội dung trả409. Tạo/sửa danh mục đều trả200; update cần version, PUT gửi đầy đủ trường cần giữ vì trường bỏ qua áp dụng default/null. Trùng điện thoại khách trả409 CUSTOMER_PHONE_DUPLICATE để người dùng kiểm tra rồi xác nhận tạo riêng, không tự gộp. Mã danh mục trùng hoặc sai kiểu dữ liệu trả422. Lỗi có code/message/details/request_id; details.errors chứa validation theo trường.

## Vận hành thông báo B03

`CrmServiceProvider` mặc định bind DisabledPushGateway. Không có credentials FCM/APNs hoặc producer nghiệp vụ giả; test bind FakePushGateway và resolver fixture riêng. Chỉ bật gateway thật sau bước B24 cùng SDK/native testing. B05 đã đăng ký producer/resolver gửi dự kiến, nhận lệch và hoàn tất phiếu; môi trường vừa seed chưa có chứng từ nên hộp thư có thể rỗng. Nguồn bán/điều chuyển bổ sung theo module.

Scheduler đã đăng ký `crm:recover-notifications` mỗi phút với `withoutOverlapping(5)`. Recovery quét event pending/lease quá hạn, tạo inbox theo quyền hiện tại và xử lý delivery đến hạn. Đây là đường phục hồi từ DB, không phụ thuộc enqueue thành công. B03 command xử lý trực tiếp trong scheduler; queue worker không thay cho scheduler này.

Trong backend, có thể kiểm tra lịch hoặc chạy phục hồi thủ công:

```sh
../scripts/php.sh artisan schedule:list
../scripts/php.sh artisan crm:recover-notifications --limit=100
```

`--limit` là1–1000, áp dụng tối đa cho mỗi lượt quét event/delivery. Command trả JSON counters events/deliveries/errors; đọc cả errors và application log, không coi exit0 là bằng chứng đã gửi push. Ở local dùng schedule:work; môi trường triển khai cấu hình dịch vụ hoặc cron gọi `artisan schedule:run` mỗi phút tại đúng thư mục backend, dùng PHP/env/cache của ứng dụng. Khi nhiều scheduler, dùng cache lock dùng chung để `withoutOverlapping` có hiệu lực. Restart tiến trình lâu sống sau khi đổi code/config.

Mặc định TTL push24giờ, lease120giây, tối đa10 lần gửi; cấu hình trong config/notifications.php. TIMEOUT/429/5xx retry có backoff/jitter và Retry-After. Hết TTL vẫn giữ/tạo inbox lịch sử nếu còn quyền, không gửi delivery quá hạn. Provider accepted chỉ là PROVIDER_ACCEPTED, không phải đã nhận/đọc. UNREGISTERED hoặc lỗi địa chỉ được xác định mới thu hồi binding; lỗi payload không thu hồi thiết bị.

CONFIGURATION_ERROR tạm dừng delivery, ghi cảnh báo. Sau khi sửa đúng cấu hình gateway của môi trường được phép, operator gọi `RecoverNotificationOutbox::retryConfigurationFailures()` qua công cụ quản trị bảo mật, rồi chạy recovery. Không có command/endpoint công khai reset trạng thái này ở B03; không chỉnh inbox read_at để xử lý lỗi gửi. Mỗi lần thay owner/FID tăng binding_version; response của worker lease cũ không được sửa delivery/binding mới. Chi tiết luồng, quyền và fixtures tại [notifications.md](notifications.md).

## Kiểm tra backend

Trong backend, .env.testing phải trỏ marketcrm_test:

```sh
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan crm:assert-test-database --env=testing
../scripts/php.sh artisan migrate --env=testing
npm run build
../scripts/php.sh artisan test --testsuite=Unit,Core
../scripts/php.sh artisan test --testsuite=CoreConcurrency
../scripts/php.sh vendor/bin/pint --test
../scripts/php.sh vendor/bin/phpstan analyse --memory-limit=1G
```

Build assets trước Core vì test login render view có Vite manifest. Không bỏ qua Vite trong test để che lỗi thiếu build.

Năm suite Unit, Core, CoreConcurrency, Payments và PaymentsConcurrency đều chạy trên cùng schema đầy đủ. Tên Core chỉ nhóm kiểm thử kho/nền. Chạy tuần tự trên một database; chỉ song song khi có database/tài khoản/storage riêng. Không tính suite rỗng là đạt. Nếu PHPStan worker lỗi môi trường, dùng `--debug --memory-limit=1G` để đọc lỗi thật; không giảm level hoặc suppress.

## Kiểm tra browser Dusk

Trình duyệt Chrome và ChromeDriver phải tương thích; dev dependency laravel/dusk chỉ dùng ở môi trường phát triển/CI. Từ gốc repository:

CI khóa **Chrome Headless Shell và ChromeDriver 153.0.8010.52** từ Chrome for Testing. Chrome thường158 và153 vẫn có lỗi native input/click gián đoạn trong các lượt full headless; có [báo cáo Chromium trùng triệu chứng](https://issues.chromium.org/issues/571158512), không coi đây là bằng chứng duy nhất về nguyên nhân của mọi lỗi. Headless Shell153 đã đạt 21/21 test CRM với577assertions bằng WebDriver nhập/click/xác nhận thật; không có JS gán giá trị hoặc retry để bỏ qua form. Dùng binary portable riêng qua `CHROME_BINARY` và `DUSK_CHROMEDRIVER_PATH`, giữ Chrome cá nhân của máy. [Bằng chứng từng lượt](evidence/B09-browser-windows-20261202.md), [nguồn tải CfT chính thức](https://github.com/GoogleChromeLabs/chrome-for-testing), [tài liệu Headless Shell/WebDriver](https://developer.chrome.com/docs/automation-and-testing/headless-chrome-shell#can-i-use-this-with-selenium-webdriver-chromedriver). Lượt local này không thay kết quả CI Linux chưa chạy.

```sh
bash scripts/browser-test.sh
```

Script sử dụng backend/.env.browser, APP_URL http://127.0.0.1:8001, database marketcrm_browser_test. File được nạp tường minh trong DuskTestCase; guard chấp nhận APP_ENV testing hoặc browser, vẫn yêu cầu đúng MySQL/database/host allowlist. Script guard trước reset, khởi động HTTP server bằng `artisan serve --env=browser --no-reload` để process con giữ đúng credential, rồi chạy Dusk classes trực tiếp bằng PHPUnit:

```sh
../scripts/php.sh vendor/bin/phpunit --configuration=phpunit.dusk.xml --group=crm-core
```

Lệnh PHPUnit trên minh họa phần bên trong script và chỉ chạy trong backend khi server/browser environment đã chuẩn bị. Laravel 13 validation của command `artisan dusk` từ chối `--group` ở cấu hình hiện tại nên không dùng `artisan dusk --group`. Test process và HTTP server phải nhìn cùng database browser, không để server tự nạp .env.testing. Fixture phải commit để process HTTP đọc được. Không dùng transaction chưa commit bao ngoài ca browser. Không chạy Dusk vào server dev/database dev.

Khi lỗi, đọc output command, backend/storage/logs và backend/tests/Browser/screenshots/console. Lưu ảnh/log cần thiết vào bằng chứng đã loại token/password. B01 browser smoke kiểm tra login/layout; WEB01–WEB08 hoàn thiện đến G-KHO, WEB01–WEB12 đến G-CRM theo đặc tả Laravel mục 5.

### Chạy kiểm thử trên Windows

Chuẩn bị PHP 8.4 với các extension trong `composer check-platform-reqs`, Node 26/npm 11 và MySQL 9.6.0 (có thể dùng FlyEnv). Dùng cùng lockfile; nếu registry npm của máy không truy cập được, truyền `npm ci --registry=https://registry.npmjs.org` thay vì sửa registry toàn máy hoặc đổi phiên bản package. Thư mục data của MySQL kiểm thử nên ở ổ cục bộ; không đặt trên ổ WebDAV/ổ mạng vì mỗi lần migrate và ghi đồng bộ có thể chậm đáng kể. Database dev, PHPUnit và browser vẫn phải có tài khoản/phạm vi riêng như mục database.

PowerShell có thể gọi PHP trực tiếp, không cần Bash. Ví dụ chạy từ gốc repository sau khi đặt `CRM_PHP_BINARY` thành đường dẫn PHP 8.4 trên máy:

```powershell
& $env:CRM_PHP_BINARY backend/artisan crm:assert-test-database --env=testing
Push-Location backend
try {
    & $env:CRM_PHP_BINARY vendor/bin/phpunit --testsuite=Unit,Core
    & $env:CRM_PHP_BINARY vendor/bin/phpunit --testsuite=CoreConcurrency
} finally {
    Pop-Location
}
```

Script Dusk Windows sử dụng cùng `.env.browser`, database guard, nhóm test và cổng 8001 với script Bash:

```powershell
.\scripts\browser-test.ps1 -Group crm-core -LogJunit storage/logs/browser-windows-core-junit.xml
```

`CHROME_BINARY` và `DUSK_CHROMEDRIVER_PATH` là đường dẫn tùy chọn nếu dùng Chrome/driver đã chuẩn bị; nếu không có driver, script gọi `dusk:chrome-driver --detect`. Tham số `-Filter` chỉ chạy nhóm tình huống cần kiểm lại. Script kiểm cổng trước khi mở HTTP server và đóng đúng cây process của server do nó tạo trong `finally`; không tự dừng server khác đang chiếm cổng.

## CI và cách đọc bằng chứng

[Workflow backend](../.github/workflows/backend.yml) có hai job độc lập trên ubuntu-24.04: core/MySQL và browser smoke. Mỗi job có container mysql:9.6.0 và tài khoản chỉ được cấp database của job. PHP/Node khóa theo phiên bản nêu trên; cài dependency bằng lockfile. Core chạy guard/migration/tests/Pint/build. Browser build assets, chuẩn bị ChromeDriver, dùng server port8001 và database browser riêng.

**Từ 04/12/2026, CI/CD tự động tạm tắt theo yêu cầu người dùng.** Workflow chỉ nhận `workflow_dispatch`; commit, push và pull request không tự chạy pipeline. Khi chạy thủ công, có một job backend và một job browser, cùng dùng schema đầy đủ; không còn matrix core/full. Có log/screenshot khi thất bại. Kết quả local không thay kết quả CI remote. [Bằng chứng tạm dừng](evidence/CI-paused-20261204.md).

## Lưu trữ, worker và phát hành sau này

Ảnh B03 dùng private disk, truy cập qua quyền; chứng từ bổ sung sau cũng phải giữ private. Queue dispatch sau commit; scheduler chỉ đăng ký module đã có. Khi triển khai môi trường thật, cấu hình worker/scheduler chạy như dịch vụ có tự khởi động lại, log lỗi/failed jobs và restart worker sau khi đổi code.

Chưa thực hiện production/cutover trong B01–B03. B12/B19 sẽ bổ sung backup/restore DB cùng ảnh, đối chiếu ledger, giám sát, mục tiêu RPO/RTO và dry run chuyển phần tiền. Mỗi lần chạy lưu revision/working diff, môi trường, command, số test và phần chưa chạy vào docs/evidence; không tự tick checkbox từ tài liệu hướng dẫn.

## Kiểm tra nền lệnh B02

[Hợp đồng lệnh](commands.md) mô tả trách nhiệm action và runner. Chạy tuần tự Unit/Core/Payments và các suite concurrency trên database thử được guard; mọi suite dùng schema chung. Workflow thủ công tách database backend và browser.

## Tồn đầu và kỳ ca B04

Sau migration B04, nhập tồn đầu trong `/crm/opening-balances`: chọn điểm chưa READY, khai từng lô/SELLABLE hoặc HOLD/kg, nguồn và ngày gốc nếu biết. Ngày giờ form theo múi giờ nghiệp vụ; không rõ ngày gốc cần lý do FIFO ước tính. Lưu nháp, đọc lại, đối chiếu số cân rồi xác nhận ghi sổ. Tồn0 nhập tổng0 và xác nhận riêng, không tạo dòng0kg. Chỉ một OPENING đã ghi/site; sau chốt dùng chứng từ điều chỉnh của B07, không sửa ledger.

Quản lý tạo/kích hoạt kỳ tại `/crm/periods`, sau đó mở ca tại `/crm/shifts` cho điểm đã READY. Server cấp STOCK_ONLY hoặc STOCK_AND_CASH theo cấu hình/chuyển sổ, client không chọn mode. Khi kích hoạt kỳ mới, kỳ cũ chuyển CLOSING và các ca cũ giữ kỳ gốc; đóng ca theo quy trình kiểm kê B07 và kiểm đếm quỹ B17 nếu là ca tiền. Quyền lịch toàn chợ không tự cấp quyền xem ca chi tiết của điểm ngoài phân công.

Dữ liệu tồn DEMO được nạp tùy chọn sau DevelopmentSeeder, trong backend:

```sh
../scripts/php.sh artisan db:seed --class=DevelopmentOpeningSeeder
../scripts/php.sh artisan crm:reconcile-inventory
```

Seeder chỉ chạy local/testing, sử dụng action thực với mã yêu cầu riêng cho từng điểm; có tồn0, HOLD và lô dùng chung. Không tự seed trong luồng khởi tạo tài khoản. Điểm READY giữ nguyên, nháp tồn đầu hiện có phải được kiểm tra trên CRM. Không chạy cho số dư thật. Command đối soát trả0 nếu khớp, trả1 nếu lệch; in location/lot/condition/lượng sổ/lượng balance và lý do, kể cả thiếu row khi tổng0. Lưu bằng chứng rồi tìm chứng từ gây lệch; command không tự cập nhật số dư.

Chạy kiểm tra B04 trên DB test biệt lập, tuần tự:

```sh
../scripts/php.sh artisan test tests/Feature/Core/Shifts tests/Feature/Core/Inventory
../scripts/php.sh artisan test tests/Concurrency/Core/Shifts tests/Concurrency/Core/Inventory
../scripts/php.sh artisan test tests/Feature/Core/Shifts tests/Feature/Core/Inventory
```

Từ gốc repository, `bash scripts/browser-test.sh crm-b04` chạy WEB03; `bash scripts/browser-test.sh` chạy suite chung. Browser DB tách PHPUnit DB nên hai nhóm có thể chạy đồng thời. Một lượt xanh không đủ kết luận lỗi browser chập chờn đã hết; ghi cả failure và scope đạt vào bằng chứng. Lịch sử kho theo as_of cộng movements theo event.posted_at UTC, không theo mốc tồn đầu hay balance hiện tại. Tra toàn chợ chỉ cho product và lượng/mốc theo site; không dùng quyền đó để mở lô, NCC hoặc giá ngoài scope.

## Phiếu dự kiến và thực nhận B05

Chạy migration core M04 trước khi mở màn mua hàng. Tại `/crm/purchase-plans`, chọn điểm, NCC và sản phẩm rồi nhập kg dự kiến; giá bán đề xuất và giá vốn dự kiến là hai trường riêng, giá vốn chịu quyền costs.view/costs.manage. Lưu nháp và gửi phiếu không tăng tồn. Nháp sửa được; phiếu đã gửi theo dõi từng lần nhận. Quản lý có thể hủy khi chưa nhận, đóng thiếu phần còn chờ với lý do hoặc sao chép thành nháp mới.

Để nhận hàng, điểm phải READY, có ca OPEN trong kỳ hợp lệ. Mở chi tiết phiếu → nhận hàng, nhập **kg tịnh đã trừ bì** theo từng sản phẩm. Nút điền lượng còn chờ chỉ điền form; cần xem lại và xác nhận trước khi ghi kho. Nhận thừa phải có lý do; nhận thiếu giữ phần còn chờ. Có thể nhận SELLABLE hoặc HOLD. Mỗi dòng sản phẩm trong mỗi lần nhận tạo lô mới; lịch sử ở `/crm/goods-receipts` là chỉ đọc. Giá vốn dự kiến không tự trở thành giá vốn thực tế của lô.

Ảnh chứng từ tùy chọn, JPEG/PNG/WebP tối đa3072KiB và6000×6000px, lưu private. File phải do người nhận upload tại đúng điểm và chưa gắn vào lần nhận khác. URL web kiểm session/quyền nguồn, URL API kiểm bearer/AuthDevice/quyền nguồn; không cấu hình storage:link cho ảnh. Thiếu hoặc lỗi upload không bắt người dùng cung cấp ảnh để nhận hàng.

`CRM_SUPPLIER_COST_DUE_DAYS` mặc định2, được chụp vào lô theo ngày lịch nhận thực tế Asia/Ho_Chi_Minh. Server cấp origin_received_at/fifo_at, không lấy giờ nhận từ client. Đổi cấu hình chỉ áp dụng lần nhận mới. Giá vốn chưa biết là null/PENDING, khác giá0 đã xác nhận. Nhắc quá hẹn và báo cáo giá bổ sung ở B11.

CRM giữ operation/key/payload trong khi kết quả chưa xác định; dùng nút tra kết quả hoặc thử lại cùng yêu cầu. Không tạo mã mới khi phản hồi bị mất hoặc tra trả404. `GET /api/v1/request-results` nhận operation/request_key/site_id; hỗ trợ các operation mua/bán/kho/ảnh/điều chuyển đã đăng ký trong OpenAPI hiện hành, chỉ chủ yêu cầu có quyền đọc nguồn hiện tại mới lấy được kết quả.202 REQUEST_IN_PROGRESS cần chờ và tra lại;404 REQUEST_RESULT_NOT_FOUND không chứng minh lần ghi chưa xảy ra. Ca chuyển COUNTING sau commit vẫn cho replay kết quả hợp lệ, không tăng tồn lần nữa.

Gửi phiếu, nhận lệch và nhận đủ ghi outbox cùng transaction. Scheduler phục hồi thông báo như B03; gateway native vẫn tắt. Kiểm tra module trên DB test riêng, chạy tuần tự:

```sh
../scripts/php.sh artisan test tests/Feature/Core/Purchasing
../scripts/php.sh artisan test tests/Concurrency/Core/Purchasing
../scripts/php.sh artisan test tests/Feature/Core/Purchasing
```

Từ gốc repository, `bash scripts/browser-test.sh crm-b05` chạy luồng lập/gửi/nhận96+4 và quyền đọc trên desktop/tablet. Xem [B05](evidence/B05-20261202.md) để phân biệt kết quả riêng module với hồi quy browser chung.

## Bán FIFO B06

Chạy migration core M05 trước khi mở màn bán. Chọn điểm đã READY và ca OPEN ở STOCK_ONLY; tài khoản cần `sales.create` và `sales.view` tại điểm được phân công. Tại `/crm/sales/create`, chọn Khách lẻ hoặc Khách sỉ rồi thêm các nhóm sản phẩm, kg tịnh và đơn giá/kg. Khách sỉ bắt buộc hồ sơ đang hoạt động thuộc loại WHOLESALE. Tra/chọn hồ sơ cần `customers.view`; tạo nhanh khách dùng quyền `customers.create` hoặc quyền quản lý danh mục khách, có xác nhận riêng khi trùng số điện thoại. Tạo khách không làm mất giỏ đang nhập.

Nháp nằm trên biểu mẫu, chưa có dòng sales, chưa giữ hoặc trừ tồn. Đổi điểm/rời form cần xác nhận bỏ nội dung chưa chốt. Một nhóm dùng một giá qua các lô; để bán cùng sản phẩm hai giá, thêm hai nhóm. Giá/kg và kg là chuỗi decimal, tối đa 4 và 3 số lẻ tương ứng; không gửi JSON number. Ở STOCK_ONLY, giao diện xác nhận xuất bán và chưa ghi thu tiền hoặc công nợ.

Bấm “Xem phân bổ FIFO” để đọc lô SELLABLE tại đúng điểm theo `fifo_at`, sau đó ID lô. Màn hình hiển thị mã lô, kg lấy, tiền từng lô/nhóm và tổng đơn do máy chủ tính. Nhóm làm tròn HALF_UP đến đồng; đồng dư phân theo phần lẻ lớn nhất, khi bằng nhau theo FIFO. Với lô A 8 kg/B 30 kg, bán 12 kg giá 15000đ/kg lấy 8+4 kg, tổng 180000đ; hai lô thuộc một đơn. Bản xem trước không giữ hàng và có token mã hóa sống 300 giây, gắn actor/site/ca/nội dung/tập tồn/phiên bản.

“Xác nhận xuất bán” gửi đúng token và nội dung đã xem. Máy chủ khóa điểm/ca/tập FIFO, tính lại rồi ghi đơn, nhóm, dòng lô, ledger/balance, audit và kết quả yêu cầu trong một transaction. Sửa sản phẩm/kg/giá trên form sẽ bỏ preview; `STOCK_CHANGED`, `SALE_PREVIEW_INVALID` hoặc `SALE_PREVIEW_EXPIRED` giữ nội dung và yêu cầu bấm xem lại phân bổ mới, sau đó xác nhận riêng. Nếu ca đã đổi, “Đọc lại ca” giữ giỏ nhưng bỏ preview. Không tự chuyển đơn sang ca khác hoặc chốt phân bổ mới sau lỗi.

Khi mất phản hồi hoặc chưa rõ kết quả, giữ nguyên operation `sales.post`, request_key, payload và preview_token; không sửa giỏ hay tạo key mới. Dùng “Tra kết quả” hoặc “Thử lại cùng nội dung”.404 tra cứu vẫn là chưa xác định; 202 phải chờ theo Retry-After. Nếu lệnh đã commit, replay/lookup trả đúng đơn cũ trong quyền `sales.view` hiện tại tại điểm, kể cả token đã hết hạn, ca đã đóng hoặc quyền tạo đơn bị thu hồi. Thu hồi quyền đọc hoặc assignment phải chặn trả kết quả.

Danh sách `/crm/sales` lọc mã/loại đơn/ngày giờ theo múi giờ nghiệp vụ; API còn lọc ca, kỳ, người bán và khách trong quyền. Chi tiết `/crm/sales/{sale}` chỉ đọc các nhóm/lô và giải thích làm tròn. Thiếu `customers.view` thì HTML/JSON bỏ cả tên và ID khách, vẫn giữ loại đơn; không có giá vốn/NCC trong projection bán. Quyền xem đơn không tự cấp quyền mở lô kho. Chứng từ đảo/trả và chỉnh giá bổ sung ở B08, phần thu/nợ ở B14.

Kiểm tra trên database thử biệt lập, chạy tuần tự trong backend:

```sh
../scripts/php.sh artisan test tests/Unit/Sales tests/Feature/Core/Sales
../scripts/php.sh artisan test tests/Concurrency/Core/Sales
../scripts/php.sh artisan test tests/Unit/Sales tests/Feature/Core/Sales
../scripts/php.sh artisan test tests/Concurrency/Core/Sales
../scripts/php.sh artisan crm:reconcile-inventory --env=testing
```

WEB04–WEB05 kiểm riêng thao tác browser: preview 8/4 → một đơn 180000đ, hai phiên khiến preview cũ và mất phản hồi sau commit→tra/retry đúng đơn cũ. Kết quả browser, concurrency và suite chung lấy từ bằng chứng thực chạy; kiểm thử API/Livewire đạt không thay thế các bước này.


## Kiểm kê, hao hụt và chốt kho B07

Migration core M06 phải chạy trước khi dùng `/crm/stock/condition-changes`, `/crm/waste` và `/crm/stock-counts`. Hợp đồng B07 có95 thao tác; hợp đồng hiện hành [OpenAPI](openapi.yaml) có các mở rộng sau B07. Ca vẫn là STOCK_ONLY: chốt kho không thu tiền, chốt quỹ hoặc bàn giao tiền.

Tạm giữ chuyển SELLABLE→HOLD cần `hold.create`; giải tỏa HOLD→SELLABLE cần `hold.release`. Chọn mã lô/sản phẩm từ tồn tại điểm, nhập kg và lý do, xem lại rồi xác nhận. Hai movement âm/dương giữ tổngkg, nguồn và FIFO của lô; HOLD không được bán. Hao hụt thường cần `wastage.create`, chọn đúng tình trạng nguồn, kg đã cân và lý do WASTE đang dùng. Các lệnh này chỉ chạy trong ca OPEN, không đòi giá vốn và không sửa sổ cũ.

Bắt đầu kiểm kê cần `inventory.count`, đồng thời có `stock.view` và `shifts.view` tại điểm được phân công. Kiểm tra ca và xác nhận “Dừng giao dịch và bắt đầu đếm”. Máy chủ đợi lệnh kho trước hoàn tất, chuyển ca sang COUNTING, chụp tập nguồn và tồn theo lô/tình trạng. Các giao dịch kho thường dừng tại điểm trong lúc kiểm kê. Tập lô gồm tồn tại điểm và lô có hoạt động trong ca kể cả đã hết; không thêm lô không rõ nguồn vào form. Hàng chỉ có ở ca cũ và tồn0 không tự trở lại tập lô.

Nhập thực cân cho từng dòng SELLABLE/HOLD: bỏ trống là chưa đếm, **0 là đã cân và không còn hàng**. Chỉ khai hao hụt mới chưa ghi, không nhập lại hao hụt đã có chứng từ trong ca. `expected_qty = book_qty − new_waste_qty`; `adjustment_qty = actual_qty − expected_qty`. Hao hụt mới không vượt tồn sổ, cần lý do WASTE; chênh lệch còn lại cần lý do ADJUSTMENT, tăng tồn phải ghi căn cứ xác minh lô đã biết. “Lưu số cân” chưa ghi kho. Form giữ phần đang nhập khi version cũ; đọc lại để kiểm tra rõ ràng trước khi dùng bản mới.

Thứ tự xử lý và quyền:

| Bước | Quyền | Tác động |
|---|---|---|
| Bắt đầu/lưu/hủy nháp | inventory.count | Hủy chỉ DRAFT, ca về OPEN, không ghi kho; lần bắt đầu sau lấy mốc mới |
| Gửi duyệt | shifts.close.request | Đòi thực cân đầy đủ, DRAFT→SUBMITTED, chưa đổi kho |
| Duyệt / trả lại | inventory.adjust | SUBMITTED→APPROVED hoặc về DRAFT với lý do trả; chưa đổi kho |
| Chốt ca | shifts.close | Xác nhận riêng, đúng count/shift version đã xem; ghi kho và đóng ca nguyên tử |

Không bắt buộc hai người khác nhau nếu tài khoản có đủ quyền. SUBMITTED muốn sửa phải được trả lại; APPROVED chỉ chốt bằng đúng phiên bản/fingerprint đã duyệt. Không hủy SUBMITTED hoặc APPROVED, không mở lại ca CLOSED. Sai sót sau đóng cần chứng từ liên kết tại ca hiện tại ở B08, không sửa biên bản hay ledger.

Chốt ghi hao hụt mới trước, sau đó điều chỉnh phần chênh lệch còn lại, tạo biên bản và đóng ca trong cùng giao dịch với audit, kết quả lệnh và outbox. Không sinh event/movement0kg, không trừ lại hao hụt đã ghi. Lô PENDING vẫn chốt được. Biên bản `/crm/shifts/{shift}/close-report` giữ tên lô/sản phẩm, tập nguồn và tình trạng/phiên bản giá tại lúc chốt; giá bổ sung về sau không viết lại biên bản. Người chỉ đọc kho không nhận doanh thu/tổng bán/nguồn đơn bán, và biên bản không chứa số tiền giá vốn hoặc lãi.

Ảnh kiểm kê/hao hụt/chuyển tình trạng là tùy chọn, dùng ba purpose private riêng. JPEG/PNG/WebP tối đa3072KiB và6000×6000px, tối đa10 ảnh/tài liệu. Tải trước rồi lưu `attachment_ids`; file mới phải cùng chủ/điểm/purpose, không gắn sang source khác. Sau liên kết, người đọc tài liệu hợp lệ được xem qua route có session/token; không dùng storage:link. Ảnh kiểm kê giữ nguồn/purpose khi chốt sinh hao hụt, không nhân bản ảnh để đổi quyền.

Lỗi mạng/timeout chưa xác định phải giữ operation, key và payload. “Tra kết quả” hoặc “Thử lại cùng nội dung” dùng cùng yêu cầu;404 lookup không chứng minh lần ghi chưa xảy ra. Lệnh đã commit được replay bằng quyền đọc hiện tại kể cả quyền ghi bị thu hồi hoặc ca đã đóng. Lỗi validation/version đã xác định rollback mở lại biểu mẫu; vẫn phải kiểm tra và xác nhận lại, không tự chốt phần nhập mới.

Nguồn thông báo thật: `stock-count.submitted`, `stock-count.approved`, `stock-count.returned`, `shift.closed`. Người được gửi duyệt cần `inventory.adjust`; thông báo kết quả đóng hướng đến người có `inventory.adjust` hoặc `shifts.close` trong scope, luôn kiểm lại quyền đọc nguồn khi đưa vào inbox/mở link. Scheduler hiện hành tiếp tục xử lý outbox; chưa có FCM/APNs production.

Kiểm tra trên database test biệt lập, chạy tuần tự:

```sh
../scripts/php.sh artisan test tests/Feature/Core/StockCounts
../scripts/php.sh artisan test tests/Concurrency/Core/StockCounts
../scripts/php.sh artisan test tests/Feature/Core/StockCounts
../scripts/php.sh artisan test tests/Concurrency/Core/StockCounts
../scripts/php.sh artisan crm:reconcile-inventory --env=testing
```

Các lệnh trên là hướng dẫn chạy, không phải kết quả nghiệm thu. WEB06 phần kiểm kê/chốt và hồi quy browser phải có output riêng; phần trả hàng của WEB06 thuộc B08. Trạng thái thực chạy xem bảng tiến độ/bằng chứng, không suy từ tài liệu API hoặc kết quả Feature.


## B08 — Đảo đơn, nhận trả và điều chỉnh giá

Chạy migration core `2026_12_02_160000_create_sale_return_tables.php` trước khi dùng chức năng sau bán. Mở đơn tại `/crm/sales/{sale}` rồi chọn hành động đúng quyền; lịch sử nhận trả tại `/crm/returns`, lịch sử đảo/chỉnh giá tại `/crm/sale-corrections`. STOCK_ONLY giữ xử lý kho; full/CASH nối xử lý tài chính B15–B16 theo snapshot nguồn. Giao diện giữ số kg, giá và tiền gốc; phần đã trả, lượng/giá trị còn lại và các chứng từ sau bán hiển thị riêng.

| Thao tác | Quyền tại điểm bán gốc | Điều kiện và kết quả |
|---|---|---|
| Đảo toàn bộ | sales.view + sales.reverse | Chính ca bán gốc OPEN, chưa nhận trả; lý do và xác nhận toàn bộ hàng chưa giao. Tạo VOID riêng, trả lượng xuất về đúng lô, doanh thu còn lại về0; Sale gốc không bị sửa |
| Nhận hàng trả | sales.view + sales.return | Ca hiện tại tại điểm bán gốc OPEN; đơn gốc có thể thuộc ca đã đóng. Chọn dòng lô gốc, kg và tình trạng SELLABLE/HOLD/DESTROY |
| Hủy ngay hàng trả | Thêm wastage.create | Mỗi dòng DESTROY cần lý do WASTE đang hoạt động. Nhận vào HOLD rồi ghi hao hụt đúng lượng trong cùng giao dịch |
| Điều chỉnh giá | sales.view + sales.prices.correct | Ca hiện tại OPEN; xem trước và xác nhận chênh lệch. Chỉ lượng chưa trả được áp dụng basis giá mới; không có movement kho |

Không dùng tên vai trò để vượt phân công điểm. Quyền `sales.prices.correct` chỉ được seed mặc định cho manager; thay quyền chủ động phải qua quản trị. `sales.view` đủ đọc tài liệu sau bán tại điểm được giao, kể cả lịch sử điểm ngừng hoạt động; không đòi quyền ghi, stock.view hoặc shifts.view. Thiếu customers.view thì toàn bộ ID/tên khách bị bỏ. Ảnh trả hàng dùng private `SALE_RETURN_IMAGE`, cùng quy định JPEG/PNG/WebP3MiB/6000px, tối đa10; chưa liên kết chỉ chủ có quyền tạo đọc, đã liên kết kiểm sales.view và manifest nguồn hiện tại. Không đưa PAT lên URL ảnh; CRM dùng `/crm/sale-return-images/{attachment}`.

Nhận trả có thể tách nhiều tình trạng của cùng dòng lô; không lặp cùng cặp dòng bán/tình trạng, tổng mọi phần không vượt lượng còn được trả. Giữ nguyên lô, nguồn và FIFO. Tiền trả gốc dùng lũy kế để các lần trả hết khớp tiền dòng ban đầu; tiền trả hiệu lực dùng phiên giá bất biến mới nhất. `financial_status=PENDING_REVIEW` là **chờ xử lý tài chính**; thao tác nhận hàng không tạo phiếu thu/chi, hoàn tiền hoặc giảm nợ.

API mới dưới `/api/v1`: POST `/sales/{sale}/void`; POST `/sales/{sale}/returns/preview` và `/sales/{sale}/returns`; GET `/returns` và `/returns/{return}`; POST `/sales/{sale}/price-corrections/preview` và `/sales/{sale}/price-corrections`; GET `/sale-corrections` và `/sale-corrections/{correction}`; POST/GET `/sale-return-images[/{attachment}]`. List bắt buộc site_id; các trường lọc, dòng lô và body đều allowlist, kg/giá/tiền là chuỗi thập phân, không nhận float. Preview trả token300giây gắn actor/đơn/ca/nội dung/nguồn; POST giá yêu cầu `confirmed_price_change=true`, preview không nhận boolean đó. VOID dùng `confirmed_not_delivered=true` và source_fingerprint lấy từ GET đơn gốc.

Operation tra kết quả: `sales.void`, `sales.return.receive`, `sales.price-correction.post`, `sales.sale-return-image.store`. Lệnh ghi dùng Idempotency-Key hoặc body.request_key, nếu có cả hai phải giống chính xác. Chưa rõ kết quả thì giữ nguyên key, token và payload; tra kết quả hoặc thử lại cùng yêu cầu. Bản xem trước hết hạn/lịch sử thay đổi là lỗi xác định rollback: giữ form và yêu cầu người dùng chủ động xem lại; không tự nhận bản mới. Lệnh đã commit replay theo quyền đọc hiện tại trước điều kiện ca, hạn token hoặc quyền ghi.

Biên bản kiểm kê/chốt mới có snapshot doanh thu bán gốc, đảo, trả, chênh lệch giá và doanh thu thuần, chỉ trả cho người có sales.view tại điểm. Doanh thu xử lý thuộc ca ghi chứng từ hiện tại, kể cả trả đơn thuộc ca trước, nên doanh thu thuần có thể âm. Nguồn server được đóng băng tại Begin; PRICE không có movement vẫn nằm trong tập nguồn. Snapshot cũ thiếu revenue_totals được giữ nguyên, không tính lại hoặc bổ sung lịch sử. B08 chưa có producer thông báo nhận trả/điều chỉnh giá; phần thông báo trả hàng và tài chính thuộc B16. Scheduler tiếp tục xử lý các producer đã có; chưa có native push production.

Kiểm tra MySQL test biệt lập và chạy tuần tự theo cơ chế khóa DB của dự án:

```sh
../scripts/php.sh artisan test tests/Feature/Core/SaleReturns
../scripts/php.sh artisan test tests/Concurrency/Core/SaleReturns
```

Các lệnh là hướng dẫn vận hành; kết quả Feature/concurrency/browser thực tế được ghi riêng trong bằng chứng nghiệm thu. Không suy trạng thái PASS từ OpenAPI hay nội dung hướng dẫn.


## B09 — Điều chuyển giữa các điểm

Chạy migration core M07 `2026_12_02_170000_create_transfer_tables.php` bằng `artisan migrate`. Migration bổ sung chứng từ điều chuyển, TRANSIT theo chuyến và phần vật lý kiểm kê; không dùng một Site giả để thay TRANSIT. `down` từ chối nếu có lịch sử nghiệp vụ cần giữ. Sao lưu trước thay đổi schema trên dữ liệu thật; không xóa chứng từ hoặc ledger để làm rollback đi qua.

Mở `/crm/transfers` tại điểm đang làm việc. Bộ lọc hướng đi/đến và trạng thái chỉ trong điểm được phân công. Từ nguồn, lập nháp với điểm đích active khác nguồn, đúng lô SELLABLE và kg net dự kiến. Nháp không giữ hoặc trừ tồn, còn được sửa/hủy theo phiên bản. Kiểm tra rồi xác nhận xuất mới giảm SITE nguồn và tăng TRANSIT của chuyến; đích chưa tăng tồn. Lô và FIFO gốc giữ nguyên.

B19 đã nối điều chuyển/trả nguồn/bù sai số cho cả hai mode, kể cả hai đầu khác mode. Đây vẫn là chứng từ kho: không tự thu tiền, tạo nợ hoặc sửa quỹ. COUNTING/CLOSED tiếp tục chặn ghi mới; scope/version/fingerprint và source proof giữ nguyên. [Bằng chứng ca CASH/mixed](evidence/B19-transfer-modes-20261203.md).

| Thao tác | Quyền hiện tại tại đầu thao tác | Điều kiện ghi mới |
|---|---|---|
| Lập/sửa/hủy nháp | transfers.view + transfers.create; chọn lô cần stock.view | Nguồn được phân công, nháp đúng version; tạo/sửa chọn đích active khác nguồn |
| Xuất chuyển | transfers.view + transfers.create + stock.view ở nguồn | Nguồn READY, ca OPEN thuộc STOCK_ONLY hoặc STOCK_AND_CASH, token/version đúng; đích active, không buộc cùng kỳ/OPEN |
| Nhận một đợt | transfers.view + transfers.receive ở đích | Đích READY, ca OPEN thuộc STOCK_ONLY hoặc STOCK_AND_CASH; đúng phiếu/version, mã lần cân/token |
| Báo kiểm xong | transfers.view + transfers.receive ở đích | Kiểm toàn bộ chuyến, lý do bắt buộc, đúng version/ca; tạo biên bản và SHORT, không movement |
| Hao hụt vận chuyển | transfers.view + transfers.reconcile + wastage.create ở đầu chịu trách nhiệm | Đầu nguồn hoặc đích đang chọn có ca OPEN; SHORT đang mở đúng dòng, kg không vượt phần thiếu/TRANSIT tự do, lý do WASTE active |

Một lần cân là một dòng cho mỗi dòng lô gốc. Nhập `declared_qty` một lần rồi phân bổ tối đa một phần SELLABLE và một phần HOLD. Tổng phân bổ là lượng được ghi nhận; phần cân vượt lượng này là EXCESS cần vị trí giữ riêng và lý do. Không tự giảm số cân, tự nhận hết vào HOLD hoặc tạo nguồn mua mới. Ví dụ xuất20kg, cân21kg, nhận12 SELLABLE và8 HOLD: SITE đích tăng20kg, EXCESS1kg vẫn ngoài tồn đã ghi sổ. `receipt_ref` giữ nguyên cho đúng lần cân, kể cả khi tra/gửi lại yêu cầu.

Báo kiểm xong có thể đánh dấu cùng lần nhận cuối hoặc dùng màn hình riêng khi không nhận thêm. Nếu còn TRANSIT phải ghi căn cứ phần thiếu; thao tác tạo SHORT và giữ hàng trong TRANSIT. Chỉ chứng từ nhận bổ sung hoặc hao hụt đã xác minh mới làm giảm phần thiếu. Hao hụt vận chuyển giảm TRANSIT, không trừ kho SITE lần nữa. Mở `/crm/transfer-discrepancies` để xem nguồn khai báo, lượng chưa xử lý và liên kết chứng từ đã giải thích.

Tại kiểm kê, `physical_lots` tách kg vật lý, lượng quan sát chưa xác minh phải loại trừ và xác nhận đã giữ riêng. Server lấy lượng loại trừ từ nguồn cố định tại Begin, tự tính kg đối chiếu sổ. Book20kg và quan sát1kg, cân vật lý21kg thì actual20kg, không adjustment+1kg. Không nhận field excluded/source từ client. Không nhận diện hoặc giữ riêng được phần quan sát thì tiếp tục nháp để làm rõ; không dùng checkbox để bỏ nguồn. Biên bản cũ thiếu phần này giữ nguyên dữ liệu cũ.

API: GET `/transfer-options?site_id=...`, GET/POST `/transfers`, GET/PATCH `/transfers/{transfer}`, POST `/cancel`, `/dispatch/preview`, `/dispatch`, `/receipts/preview`, `/receipts`, `/inspections`, `/transit-wastes/preview`, `/transit-wastes` dưới phiếu; GET `/transfer-discrepancies` và `/{discrepancy}`. Tất cả dưới `/api/v1`, cần PAT/AuthDevice. Query list cần site_id; body/query từ chối field lạ. Kg là chuỗi tối đa3 chữ số thập phân, boolean đúng kiểu. Preview không ghi dữ liệu, token300giây gắn actor/phiếu/đầu/ca/version/phân bổ và nguồn.

Tra kết quả theo 7 operation: `transfers.create`, `transfers.update`, `transfers.cancel`, `transfers.dispatch`, `transfers.receipt.post`, `transfers.inspection.complete`, `transfers.transit-waste.post`. Idempotency-Key hoặc body.request_key phải giống chính xác nếu có cả hai. UI kiểm tra trước, đóng băng input/key/ref rồi mới ghi. Khi mất phản hồi, giữ nguyên yêu cầu và dùng “Tra kết quả” hoặc “Thử lại cùng nội dung”; lookup404 chưa chứng minh chưa ghi. Quyền đọc hiện tại cho replay đã commit dù quyền ghi bị thu hồi hoặc ca/điểm làm việc đổi. Lệnh mới vẫn kiểm đúng đầu đang chọn, ca và quyền ghi. Cần đọc lại/xem lại chủ động sau lỗi version/token đã xác định.

Thông báo thật `transfer.dispatched`, `transfer.received`, `transfer.discrepancy` ghi outbox cùng transaction nghiệp vụ. Người nhận được chụp theo assignment/quyền nguồn hiện tại; worker và mở link kiểm lại quyền/TTL/tùy chọn. Link chỉ mở phiếu/chênh lệch để xem; không tự nhận hoặc ghi hao hụt. Người được phân công sau không nhận lịch sử cũ. Payload push không có kg, giá vốn, NCC, ghi chú hoặc manifest. Gateway fake kiểm chứng đường đi máy chủ; FCM/APNs native chưa nghiệm thu.

Kiểm tra trên database test biệt lập, mỗi database chỉ một process; chạy từ backend:

```sh
../scripts/php.sh artisan test tests/Feature/Core/Transfers
```

Dusk `crm-b09` có luồng native draft/xuất/nhận tách tình trạng, mất body sau commit và kiểm xong/hao hụt riêng. Dùng helper browser theo mục kiểm thử ở trên, trên database/account browser riêng sau khi PHPUnit đã dừng. Các lệnh là hướng dẫn, không phải bằng chứng đã PASS. Kết quả và giới hạn native input phải ghi riêng; API/Livewire không thay nghiệm thu browser hoặc iPad native. B10 (trả điều chuyển) và Flutter tiếp tục theo cổng trong plan.
