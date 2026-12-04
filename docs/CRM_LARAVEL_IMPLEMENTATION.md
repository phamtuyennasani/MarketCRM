# Đặc tả triển khai CRM bằng Laravel

**Quyết định mới nhất — trả hàng tại quầy:** theo [trả hàng tại quầy](crm-counter-returns.md), nhân viên có quyền trên Flutter tại sạp bán gốc xử lý sản phẩm/kg nhận trả, xác nhận tài chính, giảm nợ và hoàn tiền ngay trong luồng tại quầy; **không chờ Admin duyệt thông thường**. CRM đọc, đối soát, audit và giữ các nghiệp vụ sửa sai quản lý hiện có, không nhận trả hoặc chi tiền mặt thay Flutter. Giữ quy tắc nhân viên có quyền xác nhận phần hoàn tiền F/giảm nợ C theo căn cứ, không tự đổi mô hình nợ cộng dồn, ưu tiên cấn nợ hoặc thêm phân bổ thu theo đơn. Phạm vi này là yêu cầu chờ rà contract/source và triển khai, không là xác nhận runtime; hồ sơ chờ duyệt cũ không tự được duyệt/chi do đổi plan.

**Quyết định mới nhất — các sạp độc lập:** theo [phạm vi sạp độc lập](crm-independent-sites.md), không có điều chuyển hàng giữa sạp trên CRM hoặc Flutter/API. Catalog sản phẩm/NCC dùng chung; từng sạp nhập, tồn và bán riêng, Admin xem tổng/lọc sạp. Các luồng chuyển, trả nguồn, bù chuyển, TRANSIT, đóng phần còn lại và apply/resolve chuyển chỉ còn lịch sử; mọi đường ghi mới phải bị chặn sau triển khai. Giữ schema/chứng từ/ledger cũ để đọc/đối chiếu, không xóa, tự zero hoặc tự đóng hồ sơ. Nhập NCC, khách trả tại sạp bán gốc và bàn giao tiền không bị loại bỏ bởi quyết định này.

**Phạm vi Admin CRM được người dùng chốt ngày 04/12/2026:** áp dụng [phạm vi Admin CRM](crm-admin-scope.md) cùng [ma trận CRM/Flutter](crm-office-workflow.md). Admin quản lý sạp, sản phẩm, NCC, nhân viên, khách sỉ/công nợ và số liệu; **được nhập kho trực tiếp**, nhập giá vốn/giá bán gợi ý theo dòng sản phẩm/lô, điều chỉnh tồn bằng phiếu có lịch sử và ghi chú. Nhân viên/leader chỉ có một sạp hoạt động và không được dùng form nhập/điều chỉnh kho Admin trên CRM. Bán/thu tiền, kiểm đếm và mở/chốt ca vẫn qua Flutter/API. Quyết định này thay yêu cầu cũ cấm toàn bộ ReceiveGoods trên web; không mở lại POS trên CRM.

**Trạng thái triển khai:** nhập kho Admin, điều chỉnh tồn, một sạp hoạt động/nhân viên, giá theo dòng/lô, ngừng ghi điều chuyển và trả hàng/tài chính ngay tại quầy không qua gate Admin là **đặc tả chờ rà source/schema/Policy và triển khai**, chưa là kết quả runtime. Các URL/component hiện hữu là điểm tích hợp; route/model mới chỉ là đề xuất đến khi có code/bằng chứng. Giữ ID và bằng chứng lịch sử, không tick hoặc tuyên bố đã chặn API điều chuyển hay hoàn tất luồng trả mới chỉ từ đợt sửa plan này.

Phiên bản 1.1 ngày 02/12/2026. Tài liệu bắt buộc đọc cùng [plan kỹ thuật 1.6](../PLAN_KY_THUAT_CRM_FLUTTER.md) và [nghiệp vụ 1.9](../PLAN_CRM_FLUTTER.md). Đây là hướng dẫn code cho B01–B19, gồm khởi tạo, tổ chức Laravel, màn hình, luồng xử lý và kiểm thử. Checklist để đánh dấu hoàn thành vẫn là 278 mục trong plan kỹ thuật; các mục dưới đây mô tả đầu ra của checklist, không tạo bảng tiến độ thứ hai.

**CRM web được viết bằng PHP 8.4 + Laravel 13 + Livewire 4 + Blade/Tailwind; database là MySQL 9.6.0/InnoDB.** Đây là phiên bản người dùng chọn từ FlyEnv ngày 02/12/2026, thay cho 8.4 LTS trong kế hoạch ban đầu. Laravel đồng thời cung cấp REST API cho app sau này. Hoàn tất backend/API kho, tiền, công nợ cùng CRM quản lý/tra cứu/báo cáo và G-CRM trước khi tạo Flutter ở B20; không xây form tác nghiệp web thay cho app. Những đường dẫn source, command `crm:*` và test nêu dưới đây được đối chiếu với tiến độ thực tế trước khi tiếp tục.

## 1. Khởi tạo dự án Laravel tại B01

### 1.1 Kiểm tra và chọn starter

Chạy từ gốc repository, ghi kết quả vào bằng chứng B01. Giữ tài liệu đang có; nếu `backend/` đã tồn tại thì đọc source và tiếp tục, không chạy lại create-project lên đó.

```sh
pwd
git status --short
php -v
php -m
composer --version
node --version
npm --version
mysql --version
```

Kiểm tra PHP CLI và PHP của Herd cùng phiên bản/các extension cần thiết; `pdo_mysql` phải có. Kiểm tra server MySQL thực dùng bằng `SELECT VERSION()`, không suy ra phiên bản server từ mysql client. Chốt Node theo `engines` của starter và build thực tế, ghi phiên bản vào README/CI.

Dùng gói chính thức `laravel/livewire-starter-kit`, xác thực Laravel/Fortify trong ứng dụng, PHPUnit, Flux bản miễn phí đi kèm và component Blade riêng cho bảng nghiệp vụ. Không cần dịch vụ xác thực ngoài. Bootstrap tải source trước, chưa chạy script/migration tự động, để chuẩn hóa MySQL và UUID trước lần migrate đầu tiên. Composer có các tùy chọn `--no-install` và `--no-scripts` cho create-project. [Composer CLI](https://getcomposer.org/doc/03-cli.md#create-project)

```sh
composer create-project laravel/livewire-starter-kit backend dev-main --prefer-dist --no-install --no-scripts
cd backend
```

Đọc `composer.json`, `.env.example`, `package.json` và các script của bản starter vừa tải. Yêu cầu `laravel/framework` thuộc 13.x, `livewire/livewire` thuộc 4.x; giữ minimum version tương thích của starter. Nếu phiên bản mới chuyển major, chọn tag tương thích 13/4 trước khi cài. Ghi tag/source reference, phiên bản PHP và lockfile trong bằng chứng B01; không tự đổi major của dự án. Starter chính thức hiện khai báo Laravel 13, Livewire 4 và có script mặc định tạo SQLite/migrate; không chạy nguyên nhóm script đó trong bootstrap này. [Composer của starter](https://github.com/laravel/livewire-starter-kit/blob/main/composer.json)

Tạo `.env` từ `.env.example` khi chưa tồn tại, sửa cấu hình mục 1.2 trước. Chạy trong `backend/`:

```sh
composer install --no-scripts
```

Nếu starter vừa tải có `rename_livewire_files.php` và script post-create yêu cầu đổi tên, đọc rồi chạy `php rename_livewire_files.php` một lần ở đây. Sau đó thực hiện các lệnh bên dưới; chưa chạy migration cho đến khi sửa schema ở mục 1.3.

```sh
composer dump-autoload
php artisan key:generate
php artisan install:api --without-migration-prompt
composer require brick/math --no-scripts
composer require laravel/dusk --dev --no-scripts
composer dump-autoload
php artisan dusk:install
npm install
npm run build
composer show laravel/framework
composer show livewire/livewire
composer check-platform-reqs
```

Không chạy script tạo SQLite hoặc migrate mặc định. `install:api --without-migration-prompt` cài Sanctum và tạo route API nhưng bỏ câu hỏi chạy migration; kiểm tra lại `bootstrap/app.php` đã nạp routes/api.php. [ApiInstallCommand của Laravel](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Foundation/Console/ApiInstallCommand.php)

Commit `composer.lock`, `package-lock.json`, source và cấu hình mẫu khi đến bước lưu code; `vendor/`, `node_modules/`, `.env*` chứa secret, log và ảnh test không đưa vào git. Được lưu `.env.example`, `.env.testing.example`, `.env.browser.example` không có secret. Các lần dựng lại dùng `composer install` và `npm ci` từ lockfile, không chạy lại create-project hoặc update toàn bộ thư viện.

### 1.2 MySQL và cấu hình local/test

Tạo ba database biệt lập bằng tài khoản quản trị local đã xác minh. Tên dưới là mặc định của dự án, có thể đổi trong tài liệu môi trường nếu trùng database đang có.

```sql
CREATE DATABASE marketcrm_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE marketcrm_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE marketcrm_browser_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
```

Cấp tài khoản local cho từng môi trường; tài khoản test chỉ có quyền trên database test. Ở môi trường triển khai, tách tài khoản chạy migration với tài khoản ứng dụng. Lấy credential từ môi trường được cấu hình, không viết mật khẩu mặc định vào repository.

Giá trị mẫu trong `.env.example`; `APP_KEY` và `DB_PASSWORD` phải được cấp trước khi chạy. Tạo `config/crm.php` để đọc hai biến `CRM_*` bên dưới, không gọi `env()` rải rác trong action.

```dotenv
APP_NAME=MarketCRM
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_LOCALE=vi
APP_FALLBACK_LOCALE=en
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=marketcrm_dev
DB_USERNAME=marketcrm_dev
DB_PASSWORD=
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
MAIL_MAILER=log
CRM_BUSINESS_TIMEZONE=Asia/Ho_Chi_Minh
```

`config/app.php` dùng timezone UTC; biến business timezone chỉ phục vụ ngày nghiệp vụ và hiển thị. MySQL connection khai báo strict, InnoDB, utf8mb4, time_zone `+00:00`, isolation `READ COMMITTED`; connection báo cáo snapshot dùng `REPEATABLE READ` theo mục 3 của plan kỹ thuật. Kiểm tra các giá trị trên connection mới và worker dùng lại connection.

Ứng dụng dùng một schema đầy đủ, không có `CRM_SCHEMA_PROFILE`. Provider luôn nạp migration nền/kho và tài chính; `operating_mode` là trạng thái nghiệp vụ lưu trên ca, lịch sử STOCK_ONLY vẫn giữ nguyên. `CRM_PAYMENTS_ENABLED` mặc định true, có thể tạm dừng lệnh ghi tiền bằng false. Database test/browser và khóa ứng dụng phải riêng; guard so environment, host/database allowlist và `SELECT DATABASE()` thực trước reset. Không dùng SQLite hoặc log credential.

### 1.3 Chuẩn hóa source trước migration đầu tiên

| File/nhóm file | Việc phải code ở B01 |
|---|---|
| `database/migrations/core/` | Đưa migration nền users/cache/jobs/sessions/Sanctum vào core, không để bản trùng ở thư mục cha. Bổ sung identity/catalog theo B03; giữ lịch sử migration nền; payments nằm ở thư mục nghiệp vụ riêng |
| `app/Models/User.php` và các migration liên quan | UUID CHAR(36)/ascii_bin cho khóa nghiệp vụ; sửa `sessions.user_id`, tokenable_id và mọi FK user cùng kiểu. Session ID vẫn là ID phiên chuỗi của Laravel; queue/cache giữ kiểu framework cần. Không đổi mù quáng mọi ID framework thành UUID |
| `app/Providers/DomainServiceProvider.php`, `bootstrap/providers.php` | Đăng ký provider; `loadMigrationsFrom` luôn nạp cả core và payments. Đăng ký service/action/query/handler thật cho toàn ứng dụng |
| `bootstrap/app.php` | Route web/API, middleware kiểm tra tài khoản hoạt động và scope, chuẩn hóa exception JSON, request ID. Prefix API cuối cùng đúng `/api/v1`, không lặp `/api/api/v1` |
| `routes/web.php`, `routes/crm.php`, `routes/api.php` | Web auth qua session/CSRF; API token qua Sanctum. Nạp crm.php đúng một lần dưới web middleware; route và action đều có kiểm tra quyền |
| `config/fortify.php` và view auth | Tắt tự đăng ký công khai, giữ đăng nhập/đăng xuất và đổi mật khẩu; account do admin tạo. Nếu giữ reset password thì phải cấu hình mail và test được; local dùng log |
| `config/filesystems.php` | Disk private cho chứng từ; route xem/download qua Policy. Không đặt ảnh chứng từ trong public hoặc công khai bằng storage:link |
| `config/queue.php`, `routes/console.php` | Database queue, job chỉ dispatch sau commit; scheduler chạy lệnh recovery/reminder khi module tương ứng đã có. Queue không phải nguồn duy nhất của outbox |
| `tests/TestCase.php`, `tests/Support/`, `phpunit.xml` | Schema chung, database guard, fixture và suite theo mục 5. Phân biệt test transaction thường với concurrency/browser |
| `.github/workflows/backend.yml` tại gốc repo | Working directory backend, PHP/Node/MySQL đã khóa, build assets, test core và sau B13 thêm full, lưu log lỗi/screenshot test |

Quan hệ UUID phải đồng bộ cả factory, auth action và model cast. FK/cột sinh/DECIMAL tuân theo plan kỹ thuật, không dựa vào mặc định `foreignId()` bigint. Các bảng framework không có khóa nghiệp vụ UUID được ghi ngoại lệ rõ trong docs/database.md.

Sau khi hoàn thành bảng trên và xác minh DB dev riêng, chạy:

```sh
php artisan config:clear
php artisan migrate
php artisan migrate:status
php artisan route:list
php artisan test tests/Feature/Core/Bootstrap
vendor/bin/pint --test
npm run build
```

B01 dùng factory cho tài khoản smoke test. B03 mới viết DevelopmentSeeder tạo admin/nhân viên/bốn điểm và dữ liệu danh mục; seed local/test có guard, mật khẩu cấp qua đầu vào riêng. Từ B04, dữ liệu ledger mẫu được tạo qua action; không ghi số dư trực tiếp bằng seeder để bỏ qua nghiệp vụ.

### 1.4 Chạy local và kết quả B01

Mở bốn terminal trong `backend/`, mỗi terminal chạy một tiến trình:

| Terminal | Lệnh | Công dụng |
|---|---|---|
| Web/API | `php artisan serve --host=127.0.0.1 --port=8000` | Mở CRM và API ở APP_URL |
| Assets | `npm run dev` | Vite khi phát triển; CI và nghiệm thu dùng assets đã build |
| Queue | `php artisan queue:work --tries=3` | Xử lý job nền; retry business action vẫn theo quy tắc riêng |
| Scheduler | `php artisan schedule:work` | Local scheduler, chỉ có task của module đã triển khai |

Nếu dùng Herd, trỏ site đến `backend/public`, sửa APP_URL và dùng web server đó thay cho artisan serve. Tài liệu deploy ghi scheduler/worker chạy như dịch vụ; không coi terminal local là cấu hình production.

Kết thúc B01 phải xem được trang đăng nhập, layout CRM sau đăng nhập và health endpoint; truy cập `/api/v1/health` không lộ credential, đường dẫn nội bộ hoặc dữ liệu khách. Test kết nối thực MySQL đạt, assets không lỗi, schema sạch dựng lại được từ lockfile. Dashboard lúc này hiển thị trạng thái chưa có dữ liệu; số liệu nghiệp vụ chỉ xuất hiện khi module thật được triển khai.

## 2. Quy tắc viết chức năng Laravel

### 2.1 Backend dùng chung, phân luồng CRM quản lý và Flutter tác nghiệp

```text
CRM tra cứu → Query/read DTO → dữ liệu trong quyền → Blade
CRM quản lý → kiểm tra kênh web → Livewire ──┐
Flutter → API Request + token thiết bị ─────┴→ DTO → Policy → Action
Action → request key → transaction + locks + kiểm tra lại
       → chứng từ + ledger + balance + audit + outbox
       → kết quả đã commit → CRM quản lý / API Resource
```

CRM dùng query/read DTO và action quản lý theo [phạm vi Admin](crm-admin-scope.md), gồm nhập NCC trực tiếp/điều chỉnh tồn có chứng từ; Livewire gọi action trong PHP, không gọi HTTP vòng lại API. Admin được ghi kho, không chỉ lập kế hoạch; staff/leader không dùng form Admin. Flutter/API tiếp tục bán/thu, nhận NCC, kiểm đếm và mở/chốt ca theo quyền một sạp. Khách trả tại sạp bán gốc được nhân viên có quyền nhận hàng và xác nhận giảm nợ/hoàn tiền ngay trên Flutter, không phụ thuộc bước duyệt Admin trên CRM; giới hạn tiền/kho và chứng cứ vẫn do server kiểm. **Điều chuyển hàng không thuộc kênh nào:** không xuất/nhận/trả nguồn/bù giữa sạp, kể cả Admin hoặc API/token cũ. Áp quy tắc ngừng ghi mục 4.7 thay cho yêu cầu cũ giữ các lệnh điều chuyển trên API.

Kiểm tra kênh web bổ sung Policy, giữ quyền/API Flutter cho nghiệp vụ còn trong phạm vi; **API ghi điều chuyển phải ngừng**, không được giữ hoạt động vì muốn tương thích đường cũ. Component chỉ tác nghiệp web bị cấm giữ URL HTTP 403 qua `RequiresFieldApp` tại mount/hydrate; mutator điều chuyển phải bị từ chối ở mọi kênh theo 4.7. ReceiveGoods NCC không bị blanket web guard: form Admin kiểm role/quyền nguồn/sạp ở mọi entry point, staff/leader trả HTTP 403 dù có quyền nhận NCC qua API. Trang hỗn hợp kiểm decision/public method/preview/confirm/retry/upload và scope hiện tại. GET chứng từ không ghi lệnh; API hợp lệ giữ token thiết bị, version/idempotency/device revoke, session web không thay token API.

Query và read DTO dùng chung; Resource/DTO dùng allowlist để dữ liệu giá vốn/khách/điểm khác không lọt vào JSON, HTML hoặc Livewire snapshot. Form Request và Livewire Form quản lý có thể dùng chung rules/parser, nhưng action vẫn kiểm tra quyền, ca, phiên bản và hạn mức dưới khóa. Không tin public property, hidden field hoặc ID do trình duyệt gửi.

| Lớp | Quy tắc code |
|---|---|
| Model | Quan hệ, cast decimal thành chuỗi, enum trạng thái; không tự ghi ledger qua observer. Chứng từ POSTED chỉ đọc, sửa qua action/chứng từ tham chiếu |
| DTO/Command | Input chuẩn hóa, actor context, site ID, source/preview version và request key; expected_shift_id theo contract nghiệp vụ đang có. Contract nguồn/ca của nhập kho trực tiếp và điều chỉnh Admin phải được rà trước triển khai, không tự tạo ca để điền trường. Không nhận actor ID/quyền từ payload khách |
| Policy | Kiểm tra hành động và điểm của đối tượng thật; quyền chi tiết do máy chủ cấp. Danh sách, chi tiết, export, attachment, Livewire action đều đi qua quyền |
| Action | Điều phối transaction và thứ tự khóa; kiểm tra invariant; gọi module sở hữu ledger; lưu request result cùng transaction. Không gửi HTTP/push/email trong transaction |
| Service tính toán | FIFO, Decimal, phân bổ tiền, D/S/P; nhận dữ liệu rõ ràng, trả kết quả xác định, kiểm thử bằng Unit |
| Query | Filter allowlist, phân trang, query có index/eager loading; báo cáo nhiều truy vấn dùng cùng snapshot và scope quyền |
| API Controller/Resource | Controller mỏng; trả dữ liệu, lỗi và metadata đúng OpenAPI. Không nhân bản công thức tính hoặc transaction |
| Livewire component/Blade | Tra cứu, form quản lý/phê duyệt, nhập kho và điều chỉnh tồn chỉ Admin; kiểm role/kênh trước preview/action. Tiền/kg giữ chuỗi; không dùng float hoặc JS total ghi sổ. Không chứa form bán/thu/kiểm đếm/mở-chốt ca |
| Job/Command | Tham chiếu source ID/version, chạy lại an toàn; job bị mất có recovery từ DB. Lệnh đối chiếu chỉ đọc, exit code khác 0 khi lệch |

Chọn component CRM dạng class tại `app/Livewire` và Blade tại `resources/views/livewire`, thống nhất với checklist. Ví dụ `php artisan make:livewire Purchasing/Plans/Form --class`; đặt `make_command.type=class` trong config nếu đã publish. `Purchasing/ReceiveForm` là điểm cần rà để tích hợp form nhập kho Admin, bỏ cấm blanket nhưng không cấp cho staff/leader; chưa tuyên bố form đã hoạt động theo yêu cầu mới. Auth starter có thể giữ cấu trúc. [Livewire class components](https://livewire.laravel.com/docs/4.x/components#class-based-components)

### 2.2 Quy trình code một chức năng, áp dụng ở từng B03–B18

1. Đọc mục nghiệp vụ, mã nghiệm thu và ma trận phân luồng; ghi rõ actor, kênh quản lý CRM/tác nghiệp Flutter/backend dùng chung, input, trạng thái trước/sau, quyền và ledger bị ảnh hưởng.
2. Viết migration, constraints/index, Model/factory và thử clean migration/upgrade. Bổ sung sơ đồ quan hệ và ý nghĩa cột trong docs/database.md.
3. Viết DTO, rules/parser và Policy. Thử dữ liệu sai, ID khác điểm, ca không hợp lệ trước khi làm UI.
4. Viết service tính toán và action/query. Thực hiện command runner B02, lock order và audit/outbox; thử rollback, replay và concurrency nếu ghi số dư.
5. Viết API Request/Controller/Resource cho nghiệp vụ còn hoạt động, contract OpenAPI và test action. Với điều chuyển đã bỏ, giữ đọc lịch sử đúng quyền và đặc tả từ chối mọi mutation/preview workflow cũ; không tiếp tục luồng viết chỉ vì route `/api/v1` đã tồn tại.
6. Viết Livewire/Blade cho tra cứu và lệnh quản lý được phép, gồm nhập kho trực tiếp/điều chỉnh tồn chỉ Admin theo mục 3–4 sau rà contract. Những tác nghiệp còn dành cho Flutter chỉ có danh sách/chi tiết và guard web; form Flutter ở B20–B25. Không dùng ngoại lệ nhập kho để bật bán/thu/chốt ca.
7. Chạy API/action test cho nghiệp vụ và Livewire/browser test cho tra cứu, quản lý, phê duyệt và từ chối ngoài kênh. Đối chiếu ledger sau lệnh được phép và chứng minh lệnh web bị chặn không sinh chứng từ/sổ/result ngoài kênh.
8. Lưu bằng chứng, tick đúng Bxx.yy và tách bằng chứng CRM/API với Flutter. CRM hoàn thành khi người có quyền tra cứu/quản lý từ menu đến chứng từ; backend/API hoàn thành theo contract và invariant. Flutter chỉ hoàn thành sau bằng chứng UI/thiết bị tương ứng, không suy ra từ test API hoặc HTTP 403 của CRM.

### 2.3 B05: Admin nhập kho trực tiếp, Flutter dùng chung chứng từ/API

| Thứ tự | File cần viết trong backend | Nội dung |
|---|---|---|
| 1 | `database/migrations/core/` nhóm M04; `app/Models/GoodsReceipt.php`, `GoodsReceiptLine.php` | Phiếu/dòng thực nhận liên kết plan/site/shift, FK lô về dòng nhận, index tra tiến độ; lượng actual không lấy từ lượng dự kiến |
| 2 | `app/Modules/Purchasing/Data/ReceiveGoodsData.php` và `Rules/ReceiveGoodsRules.php` | Plan ID, expected_shift_id, dòng nguồn + actual_kg chuỗi, lý do nhận thừa, ghi chú, attachment ID, source version và request key |
| 3 | `app/Policies/PurchasePlanPolicy.php` | Người nhận có quyền ở điểm nhận; attachment cùng actor/scope; xem giá nhập theo quyền riêng |
| 4 | `app/Modules/Purchasing/Actions/ReceiveGoods.php` | Replay trước kiểm tra ca hiện tại; với mã mới khóa site/shift/plan, kiểm tra version và lượng; tạo receipt/lô, tính ngày hẹn giá, gọi PostStockEvent, cập nhật tiến độ, audit/outbox và result cùng transaction |
| 5 | `app/Http/Requests/ReceiveGoodsRequest.php`, `Controllers/Api/V1/GoodsReceiptController.php`, `Resources/GoodsReceiptResource.php` | POST endpoint theo plan/OpenAPI, validate và gọi action; không nhận giá nhập khi actor không có quyền. Resource không lộ giá vốn |
| 6 | `app/Livewire/Purchasing/Plans/*`, `Purchasing/ReceiveForm`; `/crm/purchase-plans/{plan}/receive` | Chờ triển khai: Admin lập/sửa/gửi/hủy kế hoạch hoặc nhập kho trực tiếp bằng phiếu thực nhận, kg thực và dòng giá, không dừng ở kế hoạch. Tái dùng ReceiveGoods/command runner sau rà contract; guard Admin + quyền nguồn/sạp ở mount/hydrate, preview/confirm/retry/upload. Staff/leader trả HTTP 403. Trường hợp nhập trực tiếp chưa có kế hoạch phải chốt contract nguồn trước, không giả có sẵn route/action |
| 7 | `app/Livewire/Purchasing/ReceiptShow.php`, view tương ứng | Mã phiếu, ca/người nhận, lượng thực, lô tạo, chênh lệch, ảnh có quyền, link về kế hoạch |
| 8 | `tests/Feature/Core/Purchasing/`, `tests/Concurrency/Core/Purchasing/`, `tests/Browser/Core/ReceivingTest.php` | Cần bổ sung: Admin CRM nhập thành phiếu/lô/ledger đúng một lần, staff/leader trả HTTP 403, request/snapshot đổi scope bị chặn; giữ API nhận 96/100/bổ sung/thừa, version, replay, rollback và cạnh tranh hai kênh không nhập trùng cùng lần nhận |

API thực nhận giữ actual_kg, ảnh, lý do và các invariant hiện hành; Admin CRM dùng cùng nguồn chứng từ/ledger, không có đường cộng tồn riêng. Hai kênh phải nhận diện cùng lần nhận bằng tham chiếu nghiệp vụ ổn định và command result; sau Admin đã ghi, Flutter đọc phiếu đó, không xác nhận cộng kho lại. Cần rà cơ chế tham chiếu/unique/replay hiện có và bổ sung kiểm soát chống trùng nếu thiếu; nhiều lần nhận bổ sung hợp lệ vẫn tạo phiếu/lô riêng. Không chỉ dựa vào nút disabled hoặc request key mới của từng client để ngăn nhập trùng.

Cả form Admin và client API tạo key trước lệnh đầu; timeout giữ pending và tra request-results, không tạo key mới khi kết quả chưa rõ. Nội dung thay đổi sau lỗi xác định dùng key mới; version đổi phải đọc/xác nhận lại. Giá vốn/giá bán gợi ý theo dòng receipt và lô tại mục 4.3; không viết lại giá đơn bán đã ghi.

**Điểm kỹ thuật còn chờ:** ReceiveGoods hiện gắn plan/expected_shift_id và điều kiện ca; phải rà schema, kiểu nguồn, Policy/ACL và contract Admin nhập trực tiếp trước code. Chốt cách ghi nhận hợp lệ khi sạp chưa mở hoặc đã đóng ca mà vẫn giữ lịch sử/snapshot cũ; không tự mở ca giả, mượn ca của nhân viên hoặc xóa kiểm tra ca để cho lệnh qua. Đây là công việc thiết kế/triển khai chưa nghiệm thu; luồng Flutter hiện hành và dữ liệu lịch sử giữ nguyên trong lúc rà.

## 3. Khung giao diện CRM phải triển khai

Kế hoạch UI tại [PLAN_VIET_LAI_GIAO_DIEN_CRM.md](../PLAN_VIET_LAI_GIAO_DIEN_CRM.md) đang dừng rà scope; RW **13/46** và **45/45 UI00–UI16** của [plan refactor cũ](../PLAN_REFACTOR_GIAO_DIEN_CRM.md) là baseline/bằng chứng lịch sử, không là mẫu số hoặc hoàn tất scope sạp độc lập. RW06.03/RW06.04 và inventory/test chuyển sang ngừng ghi/đọc lịch sử điều chuyển theo 4.7, không xây CLOSE/apply/bù hoặc đưa sang Flutter. Bằng chứng ghi scope/revision; giữ ledger/quyền còn hiệu lực và lịch sử không đồng nghĩa giữ API mutation chuyển hàng.

### 3.1 Layout, menu và thành phần dùng chung

CRM ưu tiên thao tác trên laptop/desktop, dùng được trên trình duyệt tablet. Mốc kiểm tra web: 1440×900, 1280×800 và 768×1024. Đây là kiểm tra CRM responsive; nghiệm thu ứng dụng native iPad nằm ở đợt app.

```text
┌ Menu bên trái ┬ Tiêu đề màn hình / đường dẫn quay lại                   Nút chính     ┐
│ Tổng quan     │ Mặc định tổng các sạp trong quyền                                     │
│ Kế hoạch nhập│ Bộ lọc: sạp, kỳ, trạng thái, tìm kiếm; tùy theo màn hình                │
│ Tồn / Đơn    ├ Danh sách hoặc form quản lý          Chi tiết/quyết định/tổng          │
│ Kiểm kê      │ Lỗi gắn từng trường; cảnh báo có nguyên nhân và cách xử lý              │
│ Tiền / Nợ    ├ Tổng phù hợp với bộ lọc · phân trang · thời điểm cập nhật               │
│ Ca / Báo cáo │ Chi tiết chứng từ: nguồn → phát sinh → sửa/trả → nhật ký               │
└ Danh mục ────┴───────────────────────────────────────────────────────────────────────┘
```

Menu hiển thị theo role/quyền/kênh CRM quản lý trên schema chung; lịch sử STOCK_ONLY/STOCK_AND_CASH giữ mode đã lưu, không tạo profile bán hàng web. Admin mặc định xem tổng toàn bộ sạp, staff/leader chỉ sạp hoạt động duy nhất và dữ liệu được cấp quyền. Bộ lọc **Sạp** thu hẹp riêng trang, không ghi active site vào session hay tạo ngữ cảnh tác nghiệp chung. Chứng từ có mã sạp để nhận diện/tra cứu; form nhập kho/điều chỉnh tồn chỉ hiện với Admin đủ quyền và vẫn kiểm lại tại máy chủ.

Không có nhóm/menu/nút, hàng chờ, thông báo hoặc push tác nghiệp điều chuyển/trả nguồn/bù chuyển mới trên CRM/Flutter. Liên kết chứng từ cũ nếu cần chỉ vào khu vực lịch sử đúng quyền; không dẫn tới quyết định ghi hoặc hướng dẫn dùng Flutter cho nghiệp vụ đã bỏ.

Không có bộ chọn sạp chung trên header hoặc sidebar. Admin chọn sạp cục bộ trên form quản lý, nhập kho và điều chỉnh tồn; chứng từ có sẵn khóa sạp theo nguồn. Staff/leader có đúng một sạp hoạt động, không có form nhập/điều chỉnh kho Admin hoặc quyền tự đổi sạp qua payload. Giữ sạp cùng nội dung/version/ca liên quan và request key lúc chờ; server kiểm lại quyền hiện tại. Bộ lọc không quyết định sạp ghi. Nút quản lý hiển thị nguồn và ảnh hưởng, Admin có Xác nhận nhập kho/Điều chỉnh tồn; CRM vẫn không có bán/thu/kiểm đếm/mở-chốt ca.

| Thành phần tái sử dụng | File/đầu ra |
|---|---|
| Layout và sidebar | Layout starter + `resources/views/components/crm/navigation.blade.php`; menu theo Policy/module |
| Sạp/ca của lệnh quản lý | `app/Support/Http/FormSiteSelection.php`, `components/crm/command-site-picker.blade.php` chỉ tại form quản lý cần sạp; trạng thái NOT_READY/OPEN/COUNTING/CLOSED và mode là dữ liệu đọc của chứng từ, không thành bộ điều khiển mở/chốt ca |
| Bảng và filter | Blade table/filter-bar/pagination, tùy chọn mặc định **Tất cả sạp**, tìm kiếm debounced, sắp xếp theo trường được hỗ trợ. Cột kg và tiền căn phải, có đơn vị và trạng thái bằng chữ. |
| Form | `decimal-input`, `money-input`, `field-error`, `attachment-input`; label cố định, required rõ, giữ input khi validation fail |
| Xác nhận lệnh | `command-confirmation`, `pending-command`, `error-summary`; nút gửi có loading/disabled, key vẫn phải được server kiểm soát |
| Chứng từ | `document-header`, `status-badge`, `source-links`, `audit-timeline`; POSTED chỉ đọc, dẫn hồ sơ quản lý/sửa thu đúng quyền. Trả hàng thông thường không có nút/hàng chờ Admin duyệt tài chính; CRM xem kết quả nhân viên xác nhận tại quầy. Admin tạo phiếu nhập/điều chỉnh tồn riêng, không sửa đè phiếu gốc. Không có đảo/trả/chỉnh giá đơn, chi hoàn tiền hoặc xuất/nhận điều chuyển thực tế |
| Báo cáo | Bộ lọc kỳ/as_of/cost_as_of riêng, dấu thiếu giá, link từ tổng xuống chứng từ; export có cùng quyền/bộ lọc |

### 3.2 Trạng thái UI và lỗi phải có

| Trạng thái | Hành vi bắt buộc |
|---|---|
| Đang tải/chưa có dữ liệu | Hiện loading hoặc giải thích chưa có dữ liệu và nút hợp lệ; không hiển thị số 0 giả làm dữ liệu đã đọc |
| 422 validation | Giữ form, lỗi tại trường/dòng, focus lỗi đầu; số vượt precision/âm hoặc dòng trùng phải chỉ rõ |
| Thiếu quyền/khóa tài khoản | Chặn trên server kể cả gọi action trực tiếp; không hiện dữ liệu cũ ngoài quyền. 401 về đăng nhập; 403 hoặc 404 theo contract |
| Ca đổi/COUNTING/CLOSED | Hiện lý do không thể ghi; refresh context, không gắn tự động sang ca mới. Chứng từ đã thành công vẫn tra lại được theo quyền |
| Preview/version cũ | Với lệnh quản lý, cho xem căn cứ mới, đánh dấu dữ liệu/ảnh hưởng thay đổi và yêu cầu xác nhận lại; không hiện preview giỏ bán hoặc phân bổ tiền khách đưa trên CRM |
| Đang gửi/chưa rõ kết quả | Khóa thao tác tạo lệnh khác trên cùng chứng từ; giữ request key và payload, có Tra kết quả/Thử lại cùng yêu cầu |
| Thành công | Hiện mã chứng từ và kết quả đã commit, link chi tiết; refresh tồn/nợ/quỹ liên quan, không chỉ hiện toast |
| Mất kết nối trình duyệt | Báo chưa kết nối, chặn ghi; giữ form trong phiên đang mở. MVP web không hứa ghi offline hoặc cache nhạy cảm trên máy |
| Giá null/đang định giá | Chờ giá/Đang cập nhật, kèm số lô/kg thiếu giá; không render giá vốn 0 hoặc lãi đầy đủ |

## 4. Đặc tả chức năng và màn hình theo bước

Các route dưới đây là CRM quản lý/tra cứu và điểm cần cập nhật theo [phạm vi Admin](crm-admin-scope.md) cùng [sạp độc lập](crm-independent-sites.md), tên `crm.*` trong routes/crm.php. Admin nhập NCC được ghi sau triển khai, staff/leader trả HTTP 403; không blanket guard ReceiveGoods. URL tác nghiệp web còn bị cấm giữ HTTP 403; điều chuyển phải chặn mutation cả API, không redirect sang form ghi khác. Hợp đồng Flutter chỉ giữ ghi nghiệp vụ còn hoạt động; HTTP verb không suy từ URL web. Component tại `app/Livewire/`, view dưới `resources/views/livewire/`; ID/snapshot/public method kiểm scope/role/action/kênh hiện tại.

Mỗi hàng gồm trang danh sách/form/chi tiết cần dùng; các phần không có quyền phải bị loại cả khỏi dữ liệu trả về. Mã AC/CN/NT đầy đủ lấy từ mục 7.1 plan kỹ thuật, không chỉ các ví dụ trong tài liệu này.

### 4.1 B03 — đăng nhập, danh mục, quyền và hộp thư

| Route / component | Trường, dữ liệu và thao tác | Quyền, kiểm tra và kết quả |
|---|---|---|
| `/login`, `/settings/profile`, `/settings/password` / auth starter | Username/mật khẩu, lỗi, đổi mật khẩu/logout. Admin xem tổng các sạp và lọc tại trang; staff/leader chỉ dữ liệu sạp hoạt động duy nhất theo quyền | Username unique không phân biệt hoa/thường, tối đa 64 ký tự, chuẩn hóa; rate limit và chặn inactive. Logout/khóa user thu hồi scope phiên/token/installation theo nghiệp vụ; không có session sạp chung |
| `/crm/products` / `Catalog/Products/Index`, `Form` | Mã, tên, nhóm, ảnh, kg tịnh, active; tìm/lọc, tạo/sửa/ngừng dùng | Admin quản lý; nhân viên lookup. Mã trùng bị chặn; hàng đã có giao dịch không xóa |
| `/crm/suppliers` / `Catalog/Suppliers/Index`, `Form`, `Show` | Mã, tên, điện thoại, địa chỉ, liên hệ, ghi chú; tab phiếu nhập/lô chờ giá khi B05/B11 có dữ liệu | Không lộ thông tin NCC qua tra tồn toàn chợ; lịch sử chỉ trong quyền |
| `/crm/customers` / `Catalog/Customers/Index`, `Form`, `Show` | Mã, tên, điện thoại, địa chỉ, ghi chú; tạo/sửa hồ sơ theo quyền; tab đơn, phần tiền thêm ở B13/B18 | Cảnh báo điện thoại trùng, không tự gộp hoặc unique cứng số điện thoại. Tạo khách nhanh trong lúc bán thuộc Flutter/API; CRM không có giỏ bán |
| `/crm/sites`, `/crm/users`, `/crm/roles` / `Identity/Sites`, `Users`, `Roles` | Admin quản lý sạp, nhân viên và vai trò; user có tên, username, liên hệ, mật khẩu, role/active và **một sạp hoạt động** với staff/leader, thay multi-select nhiều sạp; sạp bắt buộc khi tạo/kích hoạt nhân viên, Admin quản lý toàn bộ sạp | Chờ rà schema/UI/Policy: từ chối thiếu/hơn một sạp hoặc lách bằng role/payload/concurrency. Chuyển sạp lưu cũ/mới, thời gian, Admin thực hiện và ghi chú; kết thúc phân công cũ, kiểm lại session/token/scope, giữ site/actor chứng từ lịch sử. Không tự chọn một sạp/xóa phân công nhiều sạp hiện có khi mới sửa plan. Username bắt đầu chữ/số, dùng `a-z`, `0-9`, `.`, `_`, `-`, unique không phân biệt hoa/thường. Leader không tự có quyền sửa giá/hoàn/giải HOLD hoặc nhập/điều chỉnh kho Admin web; API theo hợp đồng riêng |
| `/crm/reasons` / `Catalog/Reasons/Index` | Mã, tên, loại hao hụt/điều chỉnh, active | Danh mục đã dùng chỉ ngừng sử dụng; lịch sử còn tên/mã nguồn |
| `/crm/notifications`, `/crm/notification-preferences` / `Notifications/Inbox`, `Preferences` | Danh sách phân trang, nhóm, đọc/chưa đọc, thời gian, Mở chi tiết/Đánh dấu đọc, tùy chọn nhóm | Event vào inbox sau commit; đọc chỉ đổi trạng thái đọc. Mở lại kiểm tra quyền đối tượng hiện tại, không tự duyệt/chi |

Code theo thứ tự: schema/factory/seed quyền → auth active/session/Sanctum → Catalog actions/queries/Policies → form CRUD → Resource allowlist → inbox/outbox/registry/gateway fake. Test phân quyền AC29–AC30 và server NT tại B03; không cần Firebase để hoàn thành CRM.

### 4.2 B04 — kỳ, ca, tồn đầu và tra cứu kho

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/periods`, `/{period}` / `Shifts/Periods/Index`, `Show` | Nhãn ngày bắt đầu → kết thúc, trạng thái kỳ, bốn điểm READY/mở/chốt/bỏ ca; Tạo kỳ/Kích hoạt/Bỏ ca/Đóng kỳ theo quyền | CreateBusinessPeriod, ActivateBusinessPeriod, SkipPeriodSite, CloseBusinessPeriod. Một ACTIVE, kỳ cũ có thể CLOSING, chỉ đóng khi đủ điều kiện |
| `/crm/shifts`, `/{shift}` / `Shifts/Index`, `Show` | Điểm, kỳ, mode, trạng thái, người mở/chốt; xem kiểm kê và biên bản | CRM chỉ đọc ca, không mở/chốt ca. API OpenShift giữ kiểm tra READY/unique và mode server; ca đã đóng không mở lại để sửa số cũ. Quản lý kỳ toàn chợ ở hàng trên khác mở/chốt ca tại sạp |
| `/crm/opening-balances`, `/create`, `/{opening}` / `Inventory/Opening/Index`, `Form`, `Show` | Điểm, dòng sản phẩm/lô/SELLABLE hoặc HOLD/kg, nguồn/ngày gốc nếu biết, fifo_at ước tính + lý do, giá có thể trống, căn cứ đối chiếu tồn đầu đã xác nhận | Lưu nháp/Xem lại/Chốt tồn đầu là ngoại lệ khởi tạo quản lý, không là form cân hoặc kiểm kê ca. PostOpeningBalance một lần/site; tồn 0 vẫn có chứng từ, không có movement 0kg; trường giá theo quyền |
| `/crm/stock`, `/crm/stock/market`, `/crm/lots/{lot}` / `Inventory/Stock/Index`, `Market`, `LotShow` | Tồn độc lập từng sạp, gộp sản phẩm × sạp: A 100kg + B 100kg cùng sạp hiển thị **Tồn 200kg**; chi tiết xem lô/lịch sử. Lọc sạp/sản phẩm/SELLABLE-HOLD và mốc cập nhật | StockQuery/LotLedgerQuery scope và gộp trước phân trang, không cộng riêng trang lô. Giữ FIFO/ledger/giá từng sạp, không tạo tuyến hoặc nút chuyển hàng. TRANSIT cũ chỉ đọc/đối chiếu lịch sử theo 4.7, không cộng vào tồn bán được hoặc tự zero; lookup toàn chợ không tự mở NCC/khách/giá vốn |

Seed tồn mẫu qua PostOpeningBalance. Kiểm chứng OPENING trên CRM/API theo quyền; kiểm chứng hai người mở ca qua API/action và chứng minh CRM không mở ca, rồi đối chiếu stock_movements với stock_balances trước nhận hàng.

#### 4.2.1 Điều chỉnh tồn chỉ Admin — yêu cầu mới, chờ triển khai

Admin có form **Điều chỉnh tồn** từ danh sách/chi tiết tồn; staff/leader không được tạo, sửa hoặc ghi phiếu này trên CRM. Đề xuất họ route `/crm/stock-adjustments` cho danh sách/tạo/chi tiết và component `Inventory/Adjustments/*`; đây là thiết kế cần đối chiếu source trước code, không tuyên bố route/schema đã có.

Mỗi dòng bắt buộc sạp, sản phẩm, lô, vị trí/tình trạng và delta kg; preview server hiển thị **tồn trước → delta → tồn sau**. Lý do và ghi chú bắt buộc; actor/time do server ghi, kèm mã phiếu/key/source/version và căn cứ/ảnh nếu có. Nếu nhập tồn đích, server tính delta dưới khóa, không tin before/after client. Nhiều lô phân bổ rõ SELLABLE/HOLD, tổng khớp delta sản phẩm/sạp; không biến TRANSIT lịch sử thành tồn sạp. Tạo lô quản lý mới phải có nguồn/FIFO/giá hợp lệ, không tạo phiếu NCC giả hoặc đổi danh tính lô; form không lấy hàng sạp khác làm nguồn tăng tồn.

Lệnh ghi tạo **phiếu điều chỉnh + stock event/movements + balance + audit/result cùng transaction** qua module sở hữu ledger, Policy Admin/quyền sạp, lock/version/idempotency/rollback và không âm tồn. Không update balance rời chứng từ hoặc sửa movement/sale cũ; phiếu bất biến, sửa sai bằng chứng từ tham chiếu. Lịch sử đủ before/after/delta, product/lot/site, actor/time/lý do/ghi chú. Không dùng phiếu để tự tất toán/giải phóng reservation hoặc TRANSIT cũ, không ghép giảm sạp A/tăng sạp B thành điều chuyển trá hình. Báo cáo phân loại điều chỉnh riêng, không là nhập NCC, doanh thu hoặc dòng tiền.

Schema chứng từ, typed stock source, quyền cụ thể và điều kiện ca/kỳ để Admin điều chỉnh là phần **còn chờ rà/triển khai**; không mặc định PostStockEvent đã chấp nhận loại nguồn mới. Không mở ca giả hay ghi lùi vào ca đã chốt. Phải định nghĩa cách gắn mốc quản lý hợp lệ và giữ cutoff/snapshot/ledger cũ trước khi code; điều chỉnh Admin không thay quy trình nhập số cân/duyệt/chốt kiểm kê Flutter.

### 4.3 B05 — Admin lập phiếu nhập và nhập kho trực tiếp

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/purchase-plans`, `/create`, `/{plan}` / `Purchasing/Plans/Index`, `Form`, `Show` | Nhà cung cấp, điểm nhận, ngày dự kiến; dòng sản phẩm/kg dự kiến/giá nhập nullable/giá bán gợi ý/ghi chú; Lưu nháp/Sao chép/Gửi/Đóng thiếu/Hủy | Action riêng mỗi chuyển trạng thái. Gửi không tăng tồn, có thực nhận không hủy mất lịch sử. Không sửa số dự kiến để che nhận thừa/thiếu |
| `/crm/purchase-plans/{plan}/receive` / `Purchasing/ReceiveForm` cần cập nhật | Admin xem kế hoạch/đã nhận/còn chờ và **nhập kho trực tiếp**: NCC, sạp, dòng sản phẩm, kg thực, giá vốn, giá bán gợi ý, ghi chú/căn cứ và preview lô/tồn trước-sau; ghi phiếu làm tăng tồn | Chờ triển khai kiểm Admin + quyền ở server, staff/leader trả HTTP 403; dùng ReceiveGoods/ledger thống nhất sau rà contract ca/nguồn mục 2.3. Nhận 96/100 tăng 96, còn 4 chờ; bổ sung tạo receipt/lô mới. Nhập chưa có kế hoạch cần contract nguồn hợp lệ, không buộc Admin dừng ở lập kế hoạch. Không tạo phiếu thứ hai nếu cùng lần nhận đã ghi từ Flutter |
| `/crm/goods-receipts`, `/{receipt}` / `Purchasing/Receipts/Index`, `ReceiptShow` | Mã, ngày/ca, người nhận, kg thực, chênh, lô, ảnh, link plan; tìm/lọc | Chứng từ đã ghi chỉ đọc; attachment tải qua quyền. Lô giữ thời điểm nhận gốc và hạn giá đã tính |

**Giá theo dòng phiếu/lô:** mỗi receipt line gắn sản phẩm và lô tạo ra, lưu giá vốn/giá nhập và giá bán gợi ý tương ứng lần nhập. Giá trống khác 0; nhập giá muộn/sửa giá vốn theo version, quyền và luồng định giá hiện hành, không gán0 thay thiếu giá. Giá bán gợi ý có nguồn/thời điểm/người cập nhật, được Flutter đọc cho lần bán mới theo quyền; nó không tự sửa đơn giá/chiết khấu/tổng tiền trên đơn đã ghi. Không dùng một giá sản phẩm hiện tại ghi đè giá của mọi lô hoặc lịch sử sale. Cần rà trường/quan hệ receipt-line→lot và contract cập nhật giá gợi ý trước triển khai; không giả định schema hiện có đã đáp ứng đầy đủ.

Phiếu/lô nhập mới gắn đúng một sạp nhận, không dùng chung tồn để các sạp cùng bán. Cùng mã sản phẩm/NCC chỉ là catalog chung; NCC giao nhiều sạp có phiếu/lô/lượng riêng từng sạp. Server kiểm site trên nguồn/lot/line, import/retry không đổi sạp của nguồn đã ghi. Lô lịch sử từng được chuyển giữ nguyên tham chiếu và ledger, không sửa site hàng loạt để áp quy tắc mới.

Xác nhận nhập kho tăng lượng qua phiếu/ledger; không tự tạo tiền trả NCC, chi phí tiền mặt hoặc dòng tiền khi chưa có chứng từ tài chính tương ứng.

### 4.4 B06/B14 — CRM tra cứu đơn; Flutter bán FIFO và thu tại lúc mua

CRM hoạt động tại `/crm/sales`, `/crm/sales/{sale}` với `Sales/Index`, `Sales/Show`: lọc sạp/kỳ/khách/người bán/trạng thái, xem dòng sản phẩm và lô, lượng/giá trị, thu tại lúc mua, sửa/trả và audit trong quyền. Không có giỏ hàng, tạo nhanh khách trong lúc bán, nhập kg/đơn giá hoặc nút Xác nhận bán. `/crm/sales/create` và `Sales/Create` cũ trả HTTP 403, kể cả snapshot hợp lệ cũ hoặc tài khoản quản lý có quyền bán.

Hợp đồng API/Flutter: server xác định sạp từ phân công hiện hành duy nhất của nhân viên và kiểm ca; người bán chọn khách/nhóm sản phẩm/kg/đơn giá, xem FIFO chỉ từ SELLABLE sạp đó. Không tự chọn sạp khác hoặc lấy tồn tổng chợ để đáp ứng đơn. STOCK_ONLY xuất bán; STOCK_AND_CASH thêm D/S/P/trả đơn/trả nợ/tiền thừa/nợ sau dạng chuỗi; khách lẻ trả đủ, khách sỉ READY. Flutter hiển thị tiền giữ/trả trước xác nhận ở đợt app, không tạo form bán CRM.

Code PreviewSale → FIFO/allocation → PostSale → API/Resource → test backend/API; CRM nối query chứng từ và kiểm thử chặn bán web. Preview không giữ tồn; PostSale kiểm tra lại FIFO/phiên bản dưới khóa. Đổi lô/tiền thừa phải xác nhận bản mới; click hai lần/mất phản hồi không tạo hai đơn. B14 mở rộng cùng action theo mode, không tạo thuật toán bán khác. Thu nợ về sau không sửa snapshot thu tại lúc mua; CRM hiển thị số dư hiện tại riêng.

### 4.5 B07 — HOLD, hao hụt, kiểm kê và chốt kho

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/stock/condition-changes`, `/{document}` / `Inventory/ConditionChanges/Index`, `Show` | Đọc lô/điểm/kg/trạng thái trước-sau/lý do và ảnh có quyền | `/create` và `Form` cũ trả HTTP 403. Giữ/giải HOLD qua Flutter/API với quyền riêng; không đổi tổng kg, không bán HOLD |
| `/crm/waste`, `/{document}` / `Inventory/Waste/Index`, `Show` | Đọc lô/tình trạng/kg/lý do/ghi chú/ảnh và nguồn chứng từ | `/crm/waste/create`, `Form` và lệnh Ghi hao hụt cũ trả HTTP 403. API PostWaste dưới khóa, không âm; giá chưa có không chặn ghi lượng |
| `/crm/stock-counts`, `/{count}` / `Inventory/Counts/Index`, `Show` | Xem cutoff, tồn sổ/số cân đã lưu/chênh, ảnh, lý do; Duyệt/Trả sửa/Hủy theo quyền | CRM không bắt đầu/nhập cân/tải ảnh/gửi/chốt, kể cả gọi lệnh cũ trên Show. Flutter/API BeginStockCount lấy cutoff/COUNTING và ghi nhận thực tế; hủy không ghi điều chỉnh, CloseShift mới ghi chênh đã duyệt và snapshot nguyên tử |
| `/crm/shifts/{shift}/close-report` / `Shifts/CloseReport` | Lượng/doanh thu tại cutoff, lô thiếu giá, cost version nhìn thấy, người duyệt | Biên bản bất biến; không đưa số tiền giá vốn/lãi gộp vào biên bản kho. B17 thêm phần tiền vào quy trình chốt |

Khi COUNTING, CRM hiển thị trạng thái và người xử lý, cho quyết định quản lý hợp lệ mà không sửa số cân. Một phiếu đề nghị chưa duyệt không áp vào tồn. Đối chiếu fixture sau hủy kiểm kê và sau chốt qua API/action; web chỉ đọc biên bản sau chốt.

### 4.6 B08 — đảo đơn, trả hàng, điều chỉnh giá bán

CRM `Sales/Show` chỉ mở danh sách/chi tiết `/crm/returns` và `/crm/sale-corrections`, xem chứng từ tham chiếu, kết quả tài chính/lần chi và audit mục 4.11. Không có nút đảo/nhận trả/chỉnh giá đơn hoặc duyệt tài chính trả hàng thông thường. Các URL cũ `/crm/sales/{sale}/void`, `/returns/create`, `/price-corrections/create` cùng component `Sales/VoidForm`, `Returns/Form`, `Sales/PriceCorrectionForm` bị chặn HTTP 403 tại mount/hydrate và lệnh công khai. Nghiệp vụ sửa sai quản lý mục 4.10 vẫn theo quyền riêng, không là điều kiện phải đi qua cho mỗi lần khách trả.

API/Flutter giữ đảo/nhận trả tại đúng sạp bán gốc theo quyền, không nhận sang sạp khác. Đảo cần lý do/xác nhận chưa giao, cùng ca mở, chưa đảo/trả. Nhân viên có quyền chọn đơn, sản phẩm/dòng lô gốc, kg bán/đã trả/còn được trả/thực nhận, SELLABLE/HOLD/hủy ngay, ảnh/lý do; kiểm giá bán và phân bổ làm tròn gốc, giới hạn lũy kế và FIFO lô gốc. Flutter trình preview tài chính và cho xác nhận giảm nợ/hoàn tiền tại quầy ngay, không gửi chờ Admin duyệt; không nhập tùy ý tiền vượt giá trị được trả. Nhân viên xác nhận phần đã trả/chưa trả theo căn cứ và hạn mức tại 4.11, kể cả trả một phần. Chỉnh giá có cũ/mới/lý do/preview, không movement kg; CRM chỉ đọc kết quả và xử lý sửa sai quản lý được phép.

Action VoidSale/ReceiveSaleReturn/AdjustSalePrice dùng cùng khóa nguồn, giới hạn hoàn lượng một lần. Ca gốc đóng thì ghi trả/sửa tại ca hiện tại và giữ link ca gốc. B16 phải cho nhân viên có quyền xác nhận tài chính/chi ngay trong cùng luồng Flutter, không có trạng thái bắt buộc Chờ Admin duyệt cho hồ sơ mới thông thường. Vẫn phân biệt hàng đã nhận, tài chính đã xác nhận, nghĩa vụ còn phải chi và tiền thực đã giao; nhận trả kho chưa có nghĩa là đã hoàn tiền. Test cạnh tranh đảo và trả cùng dòng, trả lẻ đến hết, ca gốc đã đóng và retry tài chính không nhận kho lần hai. Trạng thái/hồ sơ pending cũ giữ để đối chiếu và có phương án chuyển tiếp riêng, không tự approve/post/chi.

### 4.7 B09–B10 — điều chuyển đã loại khỏi phạm vi, giữ đọc lịch sử

Theo [sạp độc lập](crm-independent-sites.md), không còn nghiệp vụ chuyển hàng giữa sạp. Mục này thay toàn bộ yêu cầu cũ về xuất/nhận, kiểm tra/hao hụt TRANSIT, trả nguồn, xác minh hai đầu, CLOSE phần dư và bù create/confirm/preview/apply/resolve/cancel. Không có ngoại lệ quản lý để tiếp tục những lệnh này trên CRM, Flutter/API hoặc worker.

Contract từ chối nêu chức năng đã bỏ, không trả hướng dẫn “dùng Flutter” vì app cũng không được chuyển hàng. Khi triển khai phải chặn trước thực thi cả route, public method, command và tác vụ nền; quyền/role/token cũ không mở lại lệnh. Query/lookup lịch sử được giữ riêng theo ACL, không thành đường replay để tiếp tục hồ sơ dở dang.

| Nhóm route/component cũ | Phạm vi còn giữ | Yêu cầu sau triển khai |
|---|---|---|
| `/crm/transfers`, `/{transfer}`; `Transfers/Index`, `Show` | Chỉ đọc/lọc chứng từ cũ, sạp nguồn/đích, lô, lịch sử và ảnh trong ACL | Không tạo/sửa/hủy nháp, dispatch, receive, inspection hoặc transit-waste; web và API từ chối mọi lệnh ghi kể cả Admin/quyền cũ |
| Phiếu trả điều chuyển và `TransferResolutions/*` | Chỉ đọc hồ sơ, receipts, xác minh và closure đã lưu | Không lập/nhận trả nguồn, confirm-remainder hoặc close-remainder; CLOSE không còn là quyết định CRM được phép |
| `TransferResolutions/Compensations/*`, postings và chênh lệch | Chỉ đọc bằng chứng, fingerprint/version, kết quả/chứng từ đã ghi | Không create/confirm/preview/apply/resolve/cancel hồ sơ bù; không sinh chuỗi movement mới, kể cả hồ sơ WAITING cũ |
| API điều chuyển/trả/bù, public Livewire methods và job/recovery cũ | Giữ query/read DTO, attachment, audit/export và lookup kết quả đã lưu trong quyền | Chặn thực thi mutation/preview tiếp tục workflow ở máy chủ; không chỉ ẩn menu hoặc chặn web rồi để API Flutter ghi. Mã từ chối/API contract và toàn bộ entry point cần rà/triển khai/test, chưa tuyên bố runtime đã chặn |

Giữ schema, chứng từ, source proof, movement, snapshot, key/result và ACL đọc lịch sử; không drop bảng/cột hoặc xóa dữ liệu để bỏ chức năng. Pending/reservation/TRANSIT cũ phải được kiểm kê danh mục và đối chiếu ledger; **không tự zero, đóng/hủy/apply, giải phóng reservation hoặc tạo nhập NCC/điều chỉnh giả để tất toán**. Nếu còn dữ liệu dở dang, ghi rõ trong phương án chuyển đổi riêng; không chạy auto-fix trong đợt sửa plan. Job/outbox/retry cũ không được tiếp tục ghi điều chuyển sau khi áp chế độ ngừng; GET/read/lookup chỉ đọc, không tự hoàn tất chứng từ.

WEB07 và RW06.03/RW06.04 giữ ID để truy vết lịch sử nhưng tiêu chí mới là đọc/audit dữ liệu cũ + từ chối ghi mọi kênh. Dùng fixture legacy có OPEN/WAITING/TRANSIT/reservation, actor đủ quyền, token và snapshot cũ; kiểm không sinh/sửa chứng từ, ledger, balance, reservation hoặc trạng thái do mutation bị chặn. Kiểm chứng dữ liệu cũ đọc/export/restore còn nguyên và không lộ scope. Kết quả test ghi thành công điều chuyển trước đây chỉ là lịch sử, không là tiêu chí thành công hiện tại. Bộ kiểm mới còn chờ code/chạy, không tăng tick B/RW từ thay đổi tài liệu.

Nhập NCC Admin/Flutter, khách trả tại đúng sạp bán gốc và bàn giao/nộp tiền là nghiệp vụ khác, tiếp tục theo mục 4.3/4.6/4.12; không chặn theo chuỗi tên chung như `receive`, `return` hoặc `handover`.

### 4.8 B11 — giá vốn, dashboard và báo cáo kho

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/lot-costs` (alias `/crm/costs/pending`) / `Reports/LotCosts` | Lô/sản phẩm/NCC/receipt line/ngày nhận/ngày hẹn/kg nhập-bán-trả-hao-tồn theo sạp; Admin nhập/sửa vốn nhiều dòng đúng quyền, xem gợi ý giá từng lần nhập/lô | PostLotCostVersion khóa lô, version/lý do/người cập nhật, giữ source/key, từng dòng kết quả rõ. Giá gợi ý riêng khỏi vốn, theo4.3; không sửa sale lịch sử. Kg cần stock.view, NCC cần suppliers.view; dữ liệu TRANSIT cũ chỉ có trong lịch sử/đối chiếu đúng ACL, không cần ghi điều chuyển để bổ sung giá |
| `/crm/lot-costs/{lot}` (alias `/crm/lots/{lot}/cost-history`) / `Reports/LotCostHistory` | Giá cũ/mới, version, thời gian/lý do, trạng thái định giá | Chỉ người có quyền giá vốn; giá null khác 0, hết tồn vẫn ở danh sách chờ giá |
| `/crm/dashboard` / `Dashboard` | Doanh thu/số đơn/lượng bán/tồn SELLABLE-HOLD từng sạp và tổng, cảnh báo; lọc sạp/kỳ, mở chi tiết | Query snapshot/quyền lãi/thiếu giá như cũ, không mock, KPI/CTA chuyển hàng. TRANSIT cũ thuộc khu vực đối chiếu lịch sử 4.7 nếu có dữ liệu, không là chỉ số tác nghiệp dashboard; không xóa hoặc gộp vào tồn bán được |
| `/crm/reports/stock`, `/sales`, `/costs`, `/waste` / `Reports/Stock/*` | Kỳ/as_of, sạp, sản phẩm, nhóm/NCC trong quyền; cost_as_of riêng; nguồn/CSV, tổng các sạp độc lập | Query/export cùng quyền/snapshot, mốc lượng/vốn riêng. `/crm/reports/transfers` cũ nếu giữ chỉ đọc lịch sử và CSV/audit dữ liệu cũ; không là báo cáo hoạt động điều chuyển hiện hành hoặc đường sang mutation |
| `/crm/audit` và `/{audit}` / `Reports/AuditPage` | Actor/điểm/thời gian/operation/source/request key, thay đổi trước-sau được phép xem | identity.manage và đủ quyền đọc nghiệp vụ core ở điểm; payload global cần quyền domain tương ứng. Redact lại secret của dữ liệu lịch sử; URL/điểm ngoài quyền bị chặn |

Job định giá/recovery chỉ tiếp tục nghiệp vụ còn hoạt động; reminder dùng ngày lịch nhận + số ngày đã lưu. B12 kiểm quản lý/tra cứu 4.1–4.8 và ngừng ghi điều chuyển theo mapping mới từ baseline 73 phần lịch sử; không đòi API transfer thành công. Cần bằng chứng Admin nhập/điều chỉnh, staff/leader bị chặn và nhập NCC hai kênh không trùng; bằng chứng cũ chưa nghiệm thu scope mới. Không bán/thu/chốt web hoặc coi API đạt là app đã xong.

### 4.9 B13–B14 — CRM quản lý nợ đầu và tra cứu tiền; Flutter thu tiền và nguồn thực nhận

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/opening-receivables`, `/{customer}` / `OpeningReceivables/Index`, `Form` | Khách/điểm, cutoff từ đợt chuyển sổ, nợ đã xác nhận kể cả 0, chứng cứ/ghi chú; kiểm tra/chốt | PostOpeningReceivable một lần/account, chuyển READY; GET không tạo account, không tự suy nợ từ đơn STOCK_ONLY |
| `/crm/customer-accounts`, `/{account}` / `OpeningReceivables/Index`, `Show` | Khách/điểm, READY, số dư hiện tại và sổ nợ phân trang; xem chứng từ nợ đầu. Các tab chứng từ/hoàn/thu nợ bổ sung B14–B18 | Account scope theo điểm; nợ cộng dồn. Tổng các điểm chỉ trong quyền và triển khai ở B18 |
| `/crm/cash-sessions`, `/{session}`, `/crm/cash-sources` / `CashSessions/Index`, `Show`, `Sources` | Đọc ca/quỹ, lịch sử nguồn thực nhận, nguồn đã dùng/còn dùng và nguồn cấp giữa ca | Không mở/cấp quỹ hoặc xác nhận nguồn thực nhận trên CRM. Flutter/API mở quỹ nguyên tử cùng OpenShift, không có endpoint mở quỹ rời; unique nguồn dùng một lần, B17 nối từ bàn giao thật |
| `/crm/debt-collections/create` / `DebtCollections/Form` cũ | HTTP 403; không chọn khách/nhập tiền/preview/xác nhận thu nợ trên CRM; mô tả cũ `/crm/payments/collect-debt` không là route cần bổ sung | Flutter/API PreviewDebtCollection/CollectDebt giữ dư nợ tại điểm, tiền đưa/thừa/giữ lại và version; không có dòng hàng/sale_id, không tạo doanh thu hay kho |
| `/crm/payment-receipts`, `/{receipt}` / `Payments/Receipts/Index`, `Show` | Loại CHECKOUT/DEBT_COLLECTION, khách, người thu, ca, tiền đưa/thừa/giữ lại, cấu phần, nguồn đơn nếu có; link sửa | Phiếu gốc bất biến, các cấu phần cộng đúng tiền giữ lại. Thu tại mua và số dư hiện tại hiển thị riêng |

API bán ở mục 4.4 được mở rộng tại B14; CRM chỉ mở rộng phần đọc snapshot/phiếu thu và nợ. Schema payments đã triển khai sau G-KHO; provider/routes/navigation luôn được đăng ký nhưng menu web chỉ chứa lệnh đúng kênh. Chuyển mode áp dụng ca mới đủ điều kiện, không đổi ngược lịch sử.

Fund/Open session qua API trả số dư quỹ nên yêu cầu cash.view hiện tại; write còn cần quyền tương ứng. Replay/lookup không cần giữ quyền write hoặc ca ACTIVE, nhưng vẫn cần read/scope hiện tại. API xác nhận nguồn thực nhận chỉ trả biên nhận của chính lệnh nên cho cash.view hoặc quyền xác nhận nguồn còn hiệu lực; quy tắc này không mở lại lệnh xác nhận nguồn trên web. Audit tiền kiểm thêm quyền tài chính theo nguồn; quản trị/xem kho không tự mở before/after chứa tiền.

### 4.10 B15 — yêu cầu sửa thu và sửa nhầm khách

Route `/crm/settlement-corrections`, `/create`, `/{correction}`; component `SettlementCorrections/Index`, `Form`, `Show`, `ApproveForm`. Chọn phiếu gốc và version hiệu lực, xem ca gốc/ca xử lý, loại sửa, dữ liệu cũ/mới, khách đúng nếu thu nhầm, lý do/chứng cứ. Preview tách chênh tiền thực giữ, chênh phân loại, nợ từng khách và nghĩa vụ phải hoàn.

Nút Gửi yêu cầu/Duyệt/Từ chối theo quyền; trạng thái PENDING_APPROVAL/POSTED/REJECTED. Duyệt dưới khóa nguồn và hai tài khoản theo thứ tự ID. Chỉ đổi phân loại không được tự sinh tiền mặt; nguồn ca đóng không sửa biên bản gốc. Thu nhầm 300.000đ nhưng khách đúng chỉ nợ 100.000đ phải hiện 100.000đ thu hợp lệ và 200.000đ nghĩa vụ hoàn. Nếu nguồn có xử lý tài chính/intent/chi hoàn, preview phải kiểm tra lại toàn chuỗi, không cho quyết định xung đột.

### 4.11 B16 — Flutter xử lý tài chính trả hàng tại quầy; CRM tra cứu và đối soát

Áp dụng [trả hàng tại quầy](crm-counter-returns.md): người có quyền ở sạp bán gốc xác nhận tài chính ngay sau kiểm tra hàng/kg và preview trên Flutter, giảm nợ và hoàn tiền theo kết quả hợp lệ; **không có gate Admin review/approval thông thường**. Quyền nhận hàng, xác nhận tài chính và chi tiền phải được rà/cấp rõ ở server; role staff/leader không tự có mọi quyền chỉ vì dùng app. Không đổi mô hình nợ cộng dồn khách/sạp hoặc tự thêm phân bổ lần thu sau theo đơn.

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/return-financial-resolutions`, `/{resolution}` / `ReturnFinancialResolutions/Index`, `Show` | Đọc nguồn trả/đảo, sạp gốc, lượng/giá trị, thông tin thanh toán/nợ, kết quả xác nhận tại quầy, chứng cứ, người/thời gian/ca thực hiện và các lần chi | CRM chỉ đọc/đối soát/audit. `ReviewForm` và lệnh duyệt thông thường cũ không còn là bước tác nghiệp CRM; chặn URL/mount/hydrate/public mutator/snapshot cũ sau triển khai. `PreviewReturnResolution`/`ApproveReturnResolution` là điểm tích hợp hiện hữu cần rà contract/quyền/kênh cho xác nhận Flutter; tên cũ không đồng nghĩa giữ gate Admin. API/route mới chưa được coi là có sẵn |
| `/crm/refund-obligations`, `/{obligation}` / `RefundObligations/Index`, `Show` | Đọc khách/điểm/nguồn xác nhận tại quầy hoặc chứng từ sửa sai quản lý, phải hoàn/đã chi/đang dành/còn lại, thông tin quỹ trong quyền | CRM theo dõi nghĩa vụ; không tạo ý định chi. Flutter/API được tạo lần chi ngay khi xác nhận tài chính tại quầy hợp lệ, đủ quyền và ca/quỹ phù hợp, không phải chờ Admin duyệt trả hàng. Nghĩa vụ từ sửa thu quản lý vẫn cần nguồn quyết định hợp lệ theo 4.10 |
| `/crm/refund-payouts/{intent}` / `RefundPayouts/Show` | Đọc ID lần chi, tiền dành, người nhận, số thực giao, người thực hiện và trạng thái | `/crm/refund-obligations/{obligation}/payout-intents/create`, `/crm/refund-payouts/{intent}/confirm`, `/cancel` cùng form cũ trả HTTP 403. Flutter/API CreatePayoutIntent lưu trước giao tiền; PostRefundPayout ghi đúng intent một lần, hủy phải xác minh chưa giao; chưa rõ giữ PENDING_CONFIRMATION, không tự giải phóng do hết giờ |

**Quy tắc tiền giữ nguyên khi đổi người/kênh xác nhận:** F là phần đã thanh toán cần hoàn, C là phần thực chưa thanh toán được giảm nợ; F >= 0, C >= 0 và F+C bằng giá trị hàng trả theo giá/phân bổ gốc. Nhân viên có quyền tại sạp xác nhận F/C bằng căn cứ/ghi chú, kể cả trả một phần hoặc đã thu nợ sau mua; không tự chia tỷ lệ, ưu tiên trừ nợ hoặc suy F/C từ dư nợ cộng dồn. Đơn trả đủ tiền thì hoàn phần giá trị hàng trả và giữ nợ đơn khác; phần thực chưa trả chỉ giảm nợ hợp lệ, không tự phát tiền cho phần đó. Server kiểm bằng chứng nguồn/đã thanh toán, hạn mức F/C và lũy kế sau sửa sai/các lần xử lý trước, dư nợ thực tại sạp gốc, version và tranh khóa. Thiếu căn cứ hoặc C vượt nợ thực thì là ngoại lệ cần đối chiếu; không tự giảm C/đổi chênh thành tiền hoàn, coi thiếu dữ liệu lịch sử là chưa trả hoặc bỏ qua proof. Nếu người dùng chốt một chính sách tự động khác sau này, cập nhật công thức và ca nghiệm thu riêng; không coi câu hỏi tùy chọn đó là điều kiện để bỏ gate Admin đã được quyết định.

Giao diện Flutter cho nhân viên có quyền nhận hàng, xem preview, xác nhận tài chính và chi ngay trong một luồng tại quầy; trạng thái nhận kho, ghi giảm nợ/nghĩa vụ và giao tiền thực vẫn tách rõ để retry không ghi kho/doanh thu/nợ/tiền lần hai. Tiền thực giao chỉ ghi đã chi sau xác nhận giao cho đúng người nhận, không từ nút xác nhận hàng hoặc deep link. Thiếu quỹ/ca không hợp lệ/version thay đổi vẫn chặn phần không hợp lệ và hiển thị cách xử lý, không giả tiền đã giao để bỏ chờ Admin. Khóa nguồn/account/return/obligation/quỹ theo contract, intent/idempotency/result và rollback phải bảo toàn.

CRM giữ đọc/đối soát/audit và nghiệp vụ sửa sai quản lý hiện có tại 4.10; không nhận trả, xác nhận tài chính trả hàng thông thường hoặc chi tiền mặt. Thông báo không tạo hàng chờ Admin duyệt trả thông thường. Hồ sơ cũ `PENDING_REVIEW`/chờ duyệt và trạng thái đã duyệt/chi được giữ nguyên, đọc theo ACL; cần phương án chuyển tiếp đối chiếu từng nguồn, không auto-approve/post/chi, không nhận kho lại. Test backend/API cần cập nhật cho xác nhận tại quầy không gate Admin, giữ UNKNOWN_PRE_CUTOVER, giới hạn paid/debt/quantity, cạnh tranh phần còn lại, tiền/quỹ/version, lost response/replay và sửa nguồn sau hoàn; browser kiểm đọc/audit, sửa sai quản lý đúng quyền và HTTP 403 với xác nhận trả/lập/xác nhận/hủy chi qua CRM. Các yêu cầu mới chưa chạy test hoặc nghiệm thu Flutter.

### 4.12 B17 — CRM duyệt/đối soát; Flutter kiểm đếm, chốt ca và bàn giao thực tế

CRM đọc `/crm/cash-counts`, `/{count}`, `/crm/cash-handovers`, `/{handover}` qua `CashCounts/Index`, `Show`, `CashHandovers/Index`, `Show`. `/crm/shifts/{shift}/cash-count` qua `CashCounts/Shift` chỉ đọc trạng thái và chuyển tới hồ sơ kiểm đếm đã có; không bắt đầu kiểm đếm, không mặc định trả HTTP 403 cho route đọc này. `/crm/cash-counts/{count}/{decision}` với `CashCounts/Form` chỉ cho `approve|return`, không sửa số thực đếm/mệnh giá. Lệnh begin từ snapshot cũ, các quyết định `save|submit|close` và lệnh nhập/xóa mệnh giá bị chặn HTTP 403 trước ghi. Flutter/API bắt đầu, nhập, gửi kiểm đếm và CloseShift.

CRM xem quỹ lý thuyết tại cutoff COUNTING, số thực đếm đã lưu, chênh, lý do, người duyệt và intent chưa rõ kết quả; chỉ Duyệt/Trả sửa theo ACL. Backend/API giữ điều kiện giải quyết pending trước bắt đầu; CloseShift chốt kho/quỹ nguyên tử và tạo biên bản bất biến. CRM đọc bản chốt và đối chiếu sau sửa riêng, không gọi CloseShift.

CRM đọc bàn giao: số thực đếm, phần để lại/nộp quản lý/còn người cũ giữ, người giao/nhận, dự kiến giao/thực nhận/chênh. Quản lý được giải quyết chênh lệch/trách nhiệm qua `/crm/cash-handover-lines/{line}/resolve` theo quyền gốc, nhập số tiền xử lý, lý do, bằng chứng và người chịu trách nhiệm; quyết định này không thay lệnh xác nhận actual_amount của người nhận. Tạo/sửa/gửi bàn giao và các quyết định `release|receive|dispute` ở web trả HTTP 403; Flutter/API lập/gửi, giao tiền và tự xác nhận đủ/thiếu/tranh chấp. Chỉ phần đã nhận tạo cash source dùng một lần; số ghi “đã gửi” không tự vào quỹ, nhận bổ sung sau mở ca thành nguồn cấp giữa ca. NT10 dẫn người dùng đến đúng chi tiết/kênh, không thực thi từ thông báo.

Ngoại lệ quản lý nộp tiền: `/crm/cash-fund-movements`, `/{movement}` đọc lịch sử; `/{movement}/confirm|cancel` qua `CashFundMovements/DecisionForm` vẫn là form quản lý hợp lệ. Confirm cần phiếu PENDING_CONFIRMATION, quyền `cash.remit` và đúng `recipient_id`; cancel cần PENDING_CONFIRMATION, `cash.remit` và actor là `giver_id` hoặc được ủy quyền với cả `cash.view` + `cash.handover.resolve`, kèm xác minh chưa giao/lý do theo contract. Không giới hạn giả cancel thành chỉ người nhận và không cho confirm thay người nhận. Đọc chi tiết giữ scope/quyền hiện tại. Người giữ quỹ lập phiếu qua Flutter/API; `/crm/cash-sessions/{session}/fund-movements/create` và `CreateForm` cũ trả HTTP 403. Ngoại lệ này không mở lại thu tiền khách, nhận bàn giao tại sạp hoặc xác nhận cash source trên web.

### 4.13 B18 — báo cáo tiền, nợ và đối soát

Route `/crm/reports/payments/revenue`, `/collections`, `/receivables`, `/refunds`, `/cash`, `/handovers`; component thuộc `Reports/Payments/`. Hoàn thiện tab tài chính `CustomerAccounts/Show` và dashboard theo quyền.

| Báo cáo | Cột/tổng bắt buộc và cách mở chi tiết |
|---|---|
| Doanh thu và thu | Bán ròng, CURRENT_SALE, DEBT_COLLECTION hiệu lực, tiền nhận phải hoàn, tiền thực giữ; lọc người bán hoặc người thu đúng chỉ số |
| Sổ công nợ | Khách/điểm, đầu kỳ, tăng/giảm theo loại, cuối kỳ; sequence/mốc chung, nguồn gốc và ca xử lý sửa |
| Hoàn tiền | Nghĩa vụ, được dành, đã chi, còn phải chi; nguồn xác nhận tại quầy/sửa thu, người xác nhận/duyệt sửa sai/chi và lịch sử duyệt cũ, kỳ ghi nợ và kỳ thực chi |
| Quỹ | Đầu quỹ, nguồn cấp, thu/chi thực, quỹ lý thuyết, thực đếm, chênh; ca đã chốt lấy biên bản, đối soát sau sửa có version riêng |
| Bàn giao | Người đang giữ, số đã giao/nhận, thiếu/tranh chấp, nguồn đã dùng; mở phiếu/receipt và ca đích |

Mỗi báo cáo có filter/mốc đọc, tổng fixture golden, nguồn và CSV cùng quyền/snapshot. B19 kiểm 4.1–4.13 theo scope sạp độc lập: stats sản phẩm/đơn/dòng tiền, phiếu nhập/điều chỉnh Admin và từ chối ghi điều chuyển mọi kênh. Mapping từ baseline 139 phần lịch sử, không giữ ca ghi transfer thành công làm gate; không tự nâng nghiệm thu cũ. Không bán/thu/chốt web; nhập NCC Admin được phép. Bàn giao tiền/hoàn khách/công nợ giữ phân loại và contract riêng, không bị bỏ theo điều chuyển hàng.

## 5. Kế hoạch kiểm thử Laravel và giao diện

### 5.1 Cấu trúc test và môi trường

Chọn PHPUnit cho backend/Livewire và Laravel Dusk cho luồng browser. Dusk chỉ là dev dependency, không đăng ký provider của Dusk trong production. Các test browser cần Chrome/ChromeDriver phù hợp, app HTTP đang chạy và assets đã build. Fixture browser phải commit để tiến trình HTTP nhìn thấy; dùng DatabaseMigrations hoặc cơ chế reset tương đương có guard, không bọc toàn ca browser trong transaction chưa commit. [Laravel Dusk](https://laravel.com/docs/13.x/dusk)

| Lớp kiểm thử | Đường dẫn/suite | Cần xác minh |
|---|---|---|
| Unit | `tests/Unit/`, suite Unit | Giá trị mong đợi tính độc lập cho kg/tiền/FIFO/D-S-P/return lũy kế/ngày hẹn; không cần DB |
| API/action/Livewire core | `tests/Feature/Core/{Module}/`, suite Core | Backend/API kiểm contract, quyền, validation, state, action; Livewire kiểm đọc/quản lý và từ chối ngoài kênh; MySQL thật |
| API/action/Livewire tiền | `tests/Feature/Payments/{Module}/`, suite Payments | Backend/API kiểm thu/nợ/hoàn/quỹ/correction; Livewire chỉ đọc/quản lý/duyệt, cùng invariant và scope; MySQL full |
| Concurrency | `tests/Concurrency/Core/`, `tests/Concurrency/Payments/` | Hai process/connection thật, fixture đã commit, barrier, kiểm tra tác động sổ sau cả hai kết thúc |
| Browser | `tests/Browser/Core/`, `tests/Browser/Payments/` | Đọc/lọc/xuất và lệnh quản lý, thêm Admin nhập kho/điều chỉnh tồn sau triển khai; staff/leader trả HTTP 403 với hai form này. Kiểm HTTP 403 ngoài kênh, selector `dusk`, JS/network lỗi và ảnh bằng chứng; không bán/thu/kiểm đếm/chốt qua browser |
| Upgrade/recovery | `tests/Feature/Core/Recovery/`, `tests/Feature/Payments/Upgrade/` | Clean migration, thêm payments vào dữ liệu core, backfill chạy lại, restore DB/ảnh và đối chiếu |

`phpunit.xml` định nghĩa 5 suite, không lẫn `tests/Browser`; Dusk dùng cấu hình riêng. Mọi suite chạy trên cùng schema đầy đủ. Cache migration theo danh tính database vật lý và generation DDL, không có selector profile. Fixture lịch sử chỉ nạp schema kho cũ trong subprocess riêng để kiểm chứng nâng cấp giữ dữ liệu; đây không phải chế độ ứng dụng hiện hành.

Guard kiểm tra database trước mọi reset, kể cả trong trait/hook setUp của browser và concurrency; không chỉ trước lệnh CLI. Mỗi CI job có database riêng. Concurrency dọn fixture sau khi các process kết thúc, không dùng transaction bao ngoài của RefreshDatabase khiến fixture bị ẩn. Không chạy song song các suite vào cùng database nếu chưa có cơ chế tách database cho từng worker.

### 5.2 Test form quản lý CRM, lệnh API và giới hạn kênh

Các trường hợp form dưới đây áp dụng cho lệnh quản lý CRM, **gồm Admin nhập kho trực tiếp/điều chỉnh tồn**, và API theo actor/quyền nghiệp vụ. Tác nghiệp còn dành riêng Flutter không có form CRM submit thành công; vẫn phải kiểm API/action đúng contract, CRM đọc kết quả và từ chối ghi ngoài kênh. Các ca mới trong bảng là yêu cầu chờ triển khai, không là kết quả đã chạy.

| Tình huống | Assertion cần có |
|---|---|
| Người đúng quyền và đúng kênh nhập hợp lệ | Form quản lý CRM chuyển sang chi tiết có mã; API nghiệp vụ trả đúng contract. Chứng từ/ledger/balance/audit/result đúng một bộ theo action; field UI trên Flutter được kiểm riêng ở đợt app |
| Input sai/precision sai/danh mục inactive | 422 hoặc lỗi field tương ứng; giữ input, không ghi chứng từ hoặc sổ |
| Actor thiếu quyền, đổi ID/scope bằng request | Server từ chối cả API và Livewire action; không lộ field nhạy cảm trong HTML/snapshot/JSON/CSV/ảnh |
| Actor gọi tác nghiệp còn bị cấm qua CRM | Bán/thu/kiểm đếm/chốt và xác nhận hiện trường khác vẫn trả HTTP 403 qua URL/mount/hydrate/snapshot/public mutator/confirm/retry/upload; không ghi chứng từ/ledger/balance/outbox/result. Staff/leader cũng trả HTTP 403 với form nhập NCC/điều chỉnh Admin dù có quyền nhận qua API. Admin nhập NCC đúng role/quyền không bị blanket HTTP 403 |
| Trang vừa đọc vừa quản lý | Allowlist actor/action/nguồn, payload/snapshot không bật lệnh ngoài scope. Admin nhập NCC được phép; khách trả tại sạp bán gốc vẫn qua Flutter. Toàn bộ điều chuyển/trả nguồn/bù/CLOSE/apply đã bỏ ở mọi kênh; chỉ nộp tiền quản lý và quyết định còn trong ma trận giữ ACL gốc |
| Ngừng ghi điều chuyển mọi entry point | Web/API/token/snapshot cũ hoặc worker/retry không tạo/sửa/ghi tiếp chuyển, trả nguồn, bù, TRANSIT hoặc giải phóng/đóng phần còn lại. Đủ quyền cũ/Admin vẫn bị từ chối; ledger/balance/reservation/status cũ không bị tác động, read/lookup/audit/export còn đúng quyền. Giữ ca dở dang trong fixture legacy, không auto-zero/close để test xanh |
| Staff/leader một sạp hoạt động | Server từ chối gán đồng thời hai sạp hoạt động kể cả request/concurrency; chuyển phân công không đổi chứng từ lịch sử, snapshot/token cũ không ghi sang sạp hết quyền. Admin quản lý/xem tổng toàn sạp theo quyền chi tiết |
| Tồn độc lập dù catalog chung | A0/B200 cùng sản phẩm: nhân viên A không bán bằng tồn B. Admin nhập/điều chỉnh A không tạo movement hoặc đổi balance B; đổi site/lot/nguồn/import/replay không lách scope. Nhận trả khách tại sạp gốc và bàn giao tiền vẫn hoạt động đúng contract riêng |
| Trả hàng và tài chính tại quầy, không gate Admin | Flutter/API nhân viên đủ quyền nhận product/kg và xác nhận giảm nợ/nghĩa vụ/chi tại sạp bán gốc ngay; không cần một Admin approval khác. CRM đọc/audit và giữ sửa sai quản lý riêng, chặn mutator/snapshot duyệt trả thông thường/chi thực tế cũ. Test full/partial và lịch sử thu nợ sau mua với nhân viên xác nhận F/C theo căn cứ, không tự chia tỷ lệ/cấn nợ; server kiểm proof, lượng/giá/phân bổ gốc, paid/debt caps, version/ca/quỹ, intent/idempotency và cạnh tranh; retry không nhận hàng/giảm doanh thu/nợ/tiền hai lần. Hồ sơ pending cũ không tự approve/post/chi |
| Nhập kho Admin và Flutter cùng lần nhận | Chỉ một bộ phiếu/lô/ledger; retry cùng yêu cầu lấy đúng kết quả trong quyền, client khác tham chiếu cùng lần nhận không tăng lần hai và nhận kết quả/đã ghi/xung đột theo contract. Bổ sung hợp lệ có nguồn riêng; rà unique hoặc cơ chế tương đương, không giả idempotency key khác nhau tự chống trùng |
| Điều chỉnh tồn Admin | Delta dương/âm theo giới hạn; before/after lấy server dưới khóa, bắt buộc product/lot/site/lý do/ghi chú, actor/time server. Có phiếu + stock event + movements + balance + audit/result nguyên tử; replay/rollback/concurrency đúng, không sửa balance đơn thuần hoặc lịch sử sale |
| Nhập kho/điều chỉnh khi chưa có ca mở | Có contract nguồn/ca hợp lệ đã được chốt và test; không tạo/mượn ca giả, không bỏ khóa/quyền hoặc sửa snapshot chốt cũ. Trong lúc contract/schema còn chờ, ghi rõ chưa triển khai thay vì đánh dấu test thành công |
| Giá vốn/giá bán gợi ý theo receipt line và lô | Giá null khác 0, lịch sử version/quyền đọc đúng; giá gợi ý mới phục vụ lần bán mới, không sửa đơn giá/tổng sale cũ. Cost_as_of và định giá lịch sử theo contract, không gán giá hiện tại cho mọi lô |
| Chọn sạp tại bộ lọc hoặc form quản lý | Filter chỉ đổi dữ liệu trang, không lưu active site chung. Form chọn sạp cục bộ/khóa theo nguồn; server kiểm lại quyền, nguồn/version và ca liên quan khi xác nhận |
| Ca hoặc version đã thay đổi | Lỗi xác định đúng loại, UI yêu cầu cập nhật/xác nhận; không tự ghi sang ca/lô/khách mới |
| Double click hoặc replay nghiệp vụ còn hoạt động | Chỉ một tác động, cùng reference/result; qua ca đã đóng vẫn lấy kết quả cũ trong quyền. Điều chuyển đã bỏ áp quy tắc ngừng ghi 4.7, chỉ lookup lịch sử không thể tiếp tục workflow |
| Key giống nhưng payload khác | REQUEST_KEY_CONFLICT, không trả nhầm kết quả và không ghi thêm |
| Lỗi sau ledger trước balance/outbox/result | Toàn transaction rollback; không inbox hoặc tiền/kho nửa vời |
| Mất phản hồi sau commit | Form quản lý CRM hoặc client API giữ pending, tra/cùng key lấy đúng chứng từ; không ghi lại bằng key mới. Endpoint lookup không mở lại thao tác hiện trường qua web |
| Hai lệnh tranh phần cuối/giới hạn | Đủ một kết quả hợp lệ, kết quả còn lại bị từ chối hoặc dùng phần còn lại đúng nghiệp vụ; không âm/vượt/trùng |
| GET/refresh trang chi tiết | Chỉ đọc, không tái thực thi lệnh ghi hoặc tự duyệt/chi từ deep link |

Livewire test dùng actor/fixture thật kiểm form quản lý, Admin nhập kho/điều chỉnh, dữ liệu đọc và lệnh bị cấm, kể cả snapshot cũ; assert validation/redirect/trạng thái và DB. Field fixture tạo qua action/API trên database thử; không bán qua web, nhưng phải test riêng đường Admin nhập NCC được ghi sau triển khai. Đặt test trong Feature module để K1 chạy; component test không thay browser cho JS/focus/double-click/loading, API test không thay nghiệm thu Flutter trên thiết bị. [Livewire testing](https://livewire.laravel.com/docs/4.x/testing)

### 5.3 Bộ luồng browser phải viết

Giữ WEB01–WEB12 và 149 ID nghiệp vụ để truy vết, không xóa/renumber bằng chứng cũ. Ca chuyển/trả nguồn/bù thành công trước đây chuyển nhóm lịch sử; WEB07/RW06.03–.04 hiện kiểm ngừng ghi + đọc/audit dữ liệu cũ, không yêu cầu API Flutter chuyển hàng thành công. Bằng chứng blanket HTTP 403 nhận NCC và luồng trả hàng bắt buộc Admin duyệt cũng chỉ là lịch sử, không chứng minh Admin nhập mới hoặc trả tại quầy đã đạt. Cần mapping mới cho WEB05/WEB10/B08/B16 và các ID trả/hoàn liên quan: xác nhận tài chính trên Flutter không gate Admin, đọc/audit/deny-write CRM, giữ correction quản lý và hồ sơ pending cũ. Các ca hiện hành còn **chờ code/chạy lại**, không tự tăng tick hoặc nghiệm thu Flutter từ sửa plan.

| Mã / file dưới tests/Browser | Bước hoàn thiện | Luồng và kết quả mong đợi |
|---|---|---|
| WEB01 `Core/B03Test.php` | B03 | Admin tổng toàn sạp và filter trang; staff/leader đúng một sạp hoạt động, gán hai sạp/request đổi scope/concurrency bị chặn, chuyển sạp giữ chứng từ và thu hồi scope cũ. Menu theo role/kênh, không global picker; thêm kiểm thử mới sau rà schema/Policy |
| WEB02 `Core/CatalogTest.php` | B03, bổ sung sau B05 | Tạo/sửa/ngừng sản phẩm, tạo khách cảnh báo trùng điện thoại; sản phẩm đã dùng còn lịch sử; quyền ẩn giá không lộ qua HTML/Livewire payload |
| WEB03 `Core/OpeningAndShiftTest.php` | B04 | CRM quản lý kỳ và chốt tồn đầu kể cả 0, xem ca mở qua field fixture; không có nút mở ca hoặc bộ chọn sạp chung |
| WEB04 `Core/ReceivingTest.php`, `Core/OfficeWorkflowTest.php` | B05–B06 | Chờ bổ sung Admin nhập kho trực tiếp thành phiếu/lô/tồn, giá vốn/gợi ý theo dòng; staff/leader trả HTTP 403, replay và cùng lần nhận qua Flutter không tăng trùng. Giữ API nhận và FIFO A8/B30 bán12 =180.000đ, A0/B26, CRM đọc đơn; không bán trên web. Trường hợp chưa kế hoạch/chưa ca mở phải theo contract đã rà, không mở ca giả |
| WEB05 `Core/OfficeWorkflowTest.php` + Feature `Core/Sales/OfficeSnapshotTest.php` | B06 | GET và snapshot Livewire cũ không được tiếp tục bán/đảo/trả/chỉnh giá; idempotency/pending/STOCK_CHANGED tiếp tục được kiểm bởi API/action |
| WEB06 `Core/OfficeWorkflowTest.php` + Feature `Core/StockCounts/UiTest.php` | B07–B08 | Giữ CRM xem kiểm kê, duyệt/trả/hủy và chặn nhập/gửi/chốt/ảnh kiểm kê; API/action kiểm trạng thái vật lý/trả/sổ. Thêm ca chờ triển khai Admin điều chỉnh tồn bằng phiếu delta, before/after/actor/time/lý do/ghi chú/lot/product/site đầy đủ; staff/leader trả HTTP 403, không update balance đơn thuần |
| WEB07 `Core/TransfersTest.php`, `Core/TransferReturnsTest.php`, `Core/TransferCompensationsTest.php` | B09–B10 lịch sử/ngừng ghi | Chuyển tiêu chí thành deny-write mọi web/API/worker, kể cả token/quyền Admin/snapshot cũ: create/edit/cancel/dispatch/receive/inspection/transit-waste/return/confirm/close-remainder/compensation preview-apply-resolve không ghi. Fixture legacy OPEN/WAITING/TRANSIT/reservation còn đọc/audit/export/restore nguyên; không auto-zero/close. Giữ ID/file truy vết, ca ghi thành công cũ chỉ là lịch sử; bộ mới chưa chạy |
| WEB08 `Core/CostsReportsInboxTest.php` | B11 | Lô hết hàng vẫn chờ giá; nhập vốn/version/job/báo cáo/cost_as_of/CSV đúng, quyền vốn và inbox không lộ dữ liệu. Bổ sung giá vốn/gợi ý đúng receipt line→lot, đổi gợi ý không sửa sale cũ; kiểm stats sản phẩm/đơn/dòng tiền và truy nguồn phiếu nhập/điều chỉnh sau code |
| WEB09 `Payments/CheckoutTest.php` | B14 | CRM đọc snapshot lúc mua và phiếu thu từ field fixture; chặn bán/thu nợ. Công thức tiền/nợ, replay và rollback được kiểm bởi API/action |
| WEB10 `Payments/SettlementCorrectionsTest.php`, `Payments/RefundsTest.php` | B15–B16 | CRM yêu cầu sửa/duyệt sửa sai theo vai trò, đọc/đối soát/audit kết quả trả tại quầy và nghĩa vụ; không duyệt trả thông thường, URL/mutator/snapshot xác nhận trả/lập/xác nhận/hủy chi thực tế HTTP 403. Backend/API cần ca mới nhân viên có quyền ở sạp gốc xác nhận giảm nợ/hoàn ngay không gate Admin, full/partial/thu nợ sau mua xác nhận F/C có căn cứ; giữ proof/caps/version/quỹ/intent/idempotency và không cấn nợ đơn khác. Giữ dữ liệu pending cũ không auto-approve/chi; test duyệt trả cũ chỉ là lịch sử, chưa nghiệm thu luồng mới |
| WEB11 `Payments/CashCloseTest.php` | B17 | CRM duyệt/trả kiểm đếm, giải quyết chênh lệch/trách nhiệm và confirm/cancel nộp tiền quản lý theo ACL mục 4.12; chỉ đọc bàn giao thực tế từ field fixture. Nhập/gửi/chốt/giao/nhận tại sạp web trả HTTP 403; backend/API giữ cutoff và nguồn dùng một lần. Cancel nộp tiền không bị giới hạn giả thành chỉ người nhận |
| WEB12 `Payments/ReportsAndPermissionsTest.php` | B18 | Hai ca có sửa/hoàn/bàn giao, số tổng và CSV đúng golden; chọn người bán/người thu ra đúng kết quả; bản chốt gốc và đối soát sau sửa khác nhau rõ |

WEB01–WEB08 và AC/NT còn áp dụng là đầu vào G-KHO; WEB01–WEB12/restore cho G-CRM theo scope mới. Các số 73/139 và 149 ID giữ làm baseline lịch sử, không buộc chạy thành công điều chuyển đã bỏ. Cần mapping từng ID active/history/retirement-test; giữ test thuật toán/dữ liệu cũ riêng khi có giá trị, không dùng success-write transfer làm gate hiện tại. Admin nhập/điều chỉnh và ngừng ghi điều chuyển cần code/bằng chứng mới, chưa tăng tiến độ. Cổng không đòi POS/kiểm đếm/chốt web hoặc chứng minh Flutter; B20–B25 có bằng chứng riêng.

### 5.4 Chạy test, CI và bằng chứng

K1/K2 trong plan kỹ thuật là lệnh theo từng bước. Bổ sung file test Livewire vào suite module để K1 chạy cả API/action/form. Khi lệnh `crm:assert-test-database` đã được viết ở B01, job core chạy trong backend với `.env.testing` và credential của DB test:

```sh
export php artisan config:clear
php artisan crm:assert-test-database --env=testing
php artisan migrate --env=testing
php artisan test --testsuite=Unit
php artisan test --testsuite=Core
php artisan test --testsuite=CoreConcurrency
vendor/bin/pint --test
npm ci
npm run build
```

Workflow hiện chỉ chạy thủ công (`workflow_dispatch`), tạm bỏ trigger commit/push/PR theo yêu cầu ngày04/12/2026. Một job backend chạy Unit/Core/CoreConcurrency/Payments/PaymentsConcurrency trên schema chung; job browser dùng database riêng. Không tính exit0 với 0 test là đạt.

B01 đã kiểm chứng Laravel 13 yêu cầu chạy Dusk qua PHPUnit trực tiếp; lệnh Artisan chuyển tiếp `--group` bị từ chối ở bộ thư viện đã khóa. Dùng `bash scripts/browser-test.sh crm-core` hoặc `crm-payments` để chuẩn bị đúng môi trường. Trên Windows dùng `scripts/browser-test.ps1 -Group crm-core` với PHP 8.4 qua `CRM_PHP_BINARY`; xem [hướng dẫn Windows](operations.md#chạy-kiểm-thử-trên-windows). Cả hai script giữ database browser riêng và không gọi vào server dev.

Dusk chạy ở checkout/workdir kiểm thử riêng với `.env` chỉ trỏ `marketcrm_browser_test`, APP_ENV=testing, APP_URL `http://127.0.0.1:8001`, mail/gateway fake và storage ảnh thử riêng. Nếu dùng `.env.dusk.local`, tách cả web server/process khỏi phiên dev vì Dusk có cơ chế thay file môi trường tạm thời. API và process chạy browser phải nhìn cùng database test; có assertion tên DB trước seed/reset. [Dusk environment](https://laravel.com/docs/13.x/dusk#environment-handling)

Trong checkout browser, build assets, xác minh database rồi khởi động HTTP server ở terminal A. Terminal B chạy Dusk. Gắn group `crm-core`/`crm-payments` bằng metadata PHPUnit cho test tương ứng; group không có test phải báo chưa triển khai.

```sh
php artisan crm:assert-test-database
npm ci
npm run build
php artisan dusk:chrome-driver --detect
```

Terminal A:

```sh
php artisan serve --host=127.0.0.1 --port=8001
```

Terminal B:

```sh
php vendor/bin/phpunit --configuration=phpunit.dusk.xml --group=crm-core
php vendor/bin/phpunit --configuration=phpunit.dusk.xml --group=crm-payments
```

Các test payments chạy cùng schema với test kho. Worker thật chỉ bật trong ca kiểm thử cần chứng minh queue/outbox; các ca dùng fake phải ghi rõ. Test lost-response có điểm gây lỗi nằm ngoài transaction sau commit hoặc proxy test; chỉ hoạt động ở môi trường test, không thêm endpoint gây lỗi công khai.

| Job CI | Khi bắt đầu | Yêu cầu đạt |
|---|---|---|
| Build/PHP style/bootstrap | B01 | composer install từ lock, kiểm tra platform, Pint, npm ci/build, Bootstrap >0 test |
| Core/MySQL | B02 trở đi | Migrate core, Unit/Core/CoreConcurrency đã triển khai, không cần bảng payments |
| Browser core | B01 smoke, mở rộng B03–B11 | Build HTTP app/Chrome, DB browser riêng, WEB01–08 theo tiến độ |
| Full/MySQL | B13 trở đi | Migrate core + payments, toàn suite đã có và test nâng cấp từ dữ liệu core |
| Browser full | B14–B19 | WEB09–12 và hồi quy core bị ảnh hưởng; B19 chạy toàn bộ |
| Restore/reconcile | B12/B19 | Restore bản sao/ảnh vào môi trường riêng, đối chiếu inventory/nợ/quỹ và mở chứng từ lại được |

Mỗi nghiệm thu ghi revision/scope/kênh, danh tính DB, phiên bản MySQL/PHP/browser, test/assertion/exit code, fixture/đối chiếu và ảnh khi cần. Kiểm role/quyền, bàn phím/focus/lỗi và ba kích thước mục 3.1, filter/export/deny-write. JS/HTTP500, lệch sổ, lọt quyền hoặc luồng quản lý không hoàn thành là chưa đạt; từ chối chủ đích đúng contract là kết quả đúng. Chỉ API nghiệp vụ còn hoạt động phải tiếp tục thành công theo quyền; API điều chuyển/trả nguồn/bù phải từ chối và giữ lịch sử. UI Flutter vẫn chờ bằng chứng riêng, không đòi mọi route CRM ghi được dữ liệu.

## 6. Tra cứu nhanh khi giao AI coding từng bước

| Bước | Đọc và triển khai theo tài liệu này | Đầu ra phải trình diễn |
|---|---|---|
| B01 | Mục 1, 2.1, 3, 5.1/5.4 | Laravel chạy, login/layout, MySQL/test/CI; chưa có mobile |
| B02 | Mục 2, 5.2 | Shared command runner/decimal/clock, rollback và tranh khóa thật |
| B03 | Mục 4.1, WEB01–02 | CRUD/Admin toàn sạp, staff/leader một sạp hoạt động; cần rà/bổ sung constraint/Policy, giữ filter cục bộ/inbox |
| B04 | Mục 4.2, WEB03 | CRM quản lý kỳ/OPENING/READY, đọc ca/tồn/ledger; API mở ca, web không mở/chốt |
| B05 | Mục 2.3, 4.3 | Chờ code Admin nhập kho trực tiếp thành phiếu/lô/ledger và giá dòng/lô; staff/leader trả HTTP 403; giữ API nhận/chống trùng hai kênh, rà nguồn/ca không mở ca giả |
| B06 | Mục 4.4, WEB04–05 | API bán FIFO, stale/pending/replay; CRM đọc đơn và từ chối giỏ bán/checkout cũ |
| B07 | Mục 4.2.1, 4.5 | API HOLD/waste/kiểm kê/chốt; CRM đọc/duyệt/trả/hủy, không nhập/chốt kiểm kê. Điều chỉnh delta chỉ Admin là form mới chờ contract/schema/code và lịch sử đầy đủ |
| B08 | Mục 4.6, WEB06 | API đảo/trả/chỉnh giá qua chứng từ riêng; trả hàng và xác nhận tài chính trên Flutter tại sạp gốc không chờ Admin; CRM đọc/audit và giữ sửa sai quản lý riêng. Giữ lượng/giá/FIFO/lũy kế và không nhận kho lại khi retry |
| B09 | Mục 4.7, WEB07 | ID lịch sử: ngừng create/edit/cancel/dispatch/receive/inspection/transit-waste mọi kênh; chỉ đọc/audit/đối chiếu chứng từ cũ, không xóa/zero dữ liệu |
| B10 | Mục 4.7, WEB07 | ID lịch sử: ngừng trả nguồn/confirm/close-remainder/bù preview/apply/resolve/cancel cả API; giữ proof/ledger/reservation và đọc hồ sơ cũ, không tự đóng/tất toán |
| B11 | Mục 4.3/4.8, WEB08 | Giá vốn/version và gợi ý theo receipt line/lô, không sửa sale cũ; stats sản phẩm/đơn/dòng tiền, CSV/reminder/audit; ca mới cần code/bằng chứng |
| B12 | Mục 5, G-KHO | Mapping scope mới trên baseline 73 phần lịch sử: quản lý kho sạp độc lập/API còn hoạt động, ngừng ghi chuyển mọi kênh và restore dữ liệu cũ |
| B13 | Mục 4.9 | CRM nợ đầu/READY, đọc nguồn quỹ; API mở/cấp quỹ đúng quyền trên schema chung |
| B14 | Mục 4.4/4.9, WEB09 | API thu độc lập và checkout cùng PostSale; CRM đọc snapshot/phiếu thu và chặn thu tiền |
| B15 | Mục 4.10 | Preview/yêu cầu/duyệt sửa, kỳ gốc và kỳ xử lý |
| B16 | Mục 4.11, WEB10 | Chờ cập nhật contract/code: Flutter nhân viên có quyền xác nhận F/C có căn cứ, giảm nợ/hoàn ngay tại sạp gốc không gate Admin; giữ nợ cộng dồn và giới hạn server, không tự chọn cấn nợ/phân bổ mới. CRM đọc/audit/nghĩa vụ/lần chi, giữ correction quản lý riêng, không duyệt trả thông thường hoặc lập/xác nhận/hủy chi; pending cũ không tự approve/chi |
| B17 | Mục 4.12, WEB11 | CRM duyệt/trả kiểm đếm, resolve bàn giao, confirm/cancel nộp quản lý đúng ACL; API chốt kho/quỹ, giao/nhận/nguồn dùng một lần |
| B18 | Mục 4.13, WEB12 | Báo cáo tiền/nợ/hoàn/bàn giao và CSV khớp fixture |
| B19 | Mục 5, G-CRM | Mapping active/history/retirement trên baseline 139 phần; ca Admin mới và chặn điều chuyển mọi kênh sau code; restore/OpenAPI/fixture đúng scope, chưa nghiệm thu Flutter |

CRM có đường menu/filter tới chứng từ/báo cáo và lệnh quản lý hợp lệ; **Admin nhập NCC và điều chỉnh tồn ghi chứng từ/ledger thật, đọc được lịch sử**, staff/leader bị chặn. Các sạp nhập/tồn/bán độc lập; không bán/thu/kiểm đếm/chốt trên CRM, không điều chuyển/trả nguồn/bù ở cả CRM lẫn Flutter/API. Không blanket HTTP 403 ReceiveGoods NCC Admin; khách trả tại sạp bán gốc và bàn giao tiền vẫn giữ phạm vi riêng. Schema/ledger/API cũ được giữ cho lịch sử không đồng nghĩa mutation chuyển hàng còn được chạy. Yêu cầu mới chờ rà/code/test, không auto-zero/close dữ liệu cũ, không tự tick hoặc coi tài liệu là nghiệm thu runtime/Flutter.
