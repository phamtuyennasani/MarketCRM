# Đặc tả triển khai CRM bằng Laravel

**Ưu tiên phân luồng 04/12/2026:** áp dụng [ma trận CRM văn phòng/Flutter](crm-office-workflow.md). Các mô tả cũ về giỏ bán, thu tiền, thực nhận, số cân, giao/nhận hoặc mở/chốt ca bên dưới chỉ còn là hợp đồng backend/API và lịch sử UI. Không triển khai lại chúng trên web. CRM giữ màn tra cứu và các biểu mẫu quản lý/phê duyệt, chặn URL và Livewire cũ của tác nghiệp tại sạp.

Phiên bản 1.1 ngày 02/12/2026. Tài liệu bắt buộc đọc cùng [plan kỹ thuật 1.6](../PLAN_KY_THUAT_CRM_FLUTTER.md) và [nghiệp vụ 1.9](../PLAN_CRM_FLUTTER.md). Đây là hướng dẫn code cho B01–B19, gồm khởi tạo, tổ chức Laravel, màn hình, luồng xử lý và kiểm thử. Checklist để đánh dấu hoàn thành vẫn là 278 mục trong plan kỹ thuật; các mục dưới đây mô tả đầu ra của checklist, không tạo bảng tiến độ thứ hai.

**CRM web được viết bằng PHP 8.4 + Laravel 13 + Livewire 4 + Blade/Tailwind; database là MySQL 9.6.0/InnoDB.** Đây là phiên bản người dùng chọn từ FlyEnv ngày 02/12/2026, thay cho 8.4 LTS trong kế hoạch ban đầu. Laravel đồng thời cung cấp REST API cho app sau này. Hoàn tất kho, tiền, công nợ, báo cáo và G-CRM trước khi tạo Flutter ở B20. Những đường dẫn source, command `crm:*` và test nêu dưới đây được đối chiếu với tiến độ thực tế trước khi tiếp tục.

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

### 2.1 Một luồng nghiệp vụ dùng chung CRM và API

```text
Form Livewire ──┐
               ├─ chuẩn hóa input → DTO/Command → Policy → Action nghiệp vụ
API Request ───┘                                      │
                         request key → transaction + locks + kiểm tra lại
                                                     │
                          chứng từ + ledger + balance + audit + outbox
                                                     │
                               kết quả đã commit → UI / API Resource
```

Livewire gọi action trong tiến trình PHP, không gọi HTTP vòng lại API của chính Laravel. Query và read DTO cũng dùng chung; Resource/DTO dùng allowlist để dữ liệu giá vốn/khách/điểm khác không lọt vào JSON, HTML hoặc Livewire snapshot. Form Request và Livewire Form có thể dùng chung rules/parser, nhưng action vẫn kiểm tra quyền, ca, phiên bản và hạn mức dưới khóa. Không tin public property, hidden field hoặc ID do trình duyệt gửi.

| Lớp | Quy tắc code |
|---|---|
| Model | Quan hệ, cast decimal thành chuỗi, enum trạng thái; không tự ghi ledger qua observer. Chứng từ POSTED chỉ đọc, sửa qua action/chứng từ tham chiếu |
| DTO/Command | Input đã chuẩn hóa, actor context, site ID, expected_shift_id, source/preview version và request key. Không nhận actor ID/quyền từ payload khách |
| Policy | Kiểm tra hành động và điểm của đối tượng thật; quyền chi tiết do máy chủ cấp. Danh sách, chi tiết, export, attachment, Livewire action đều đi qua quyền |
| Action | Điều phối transaction và thứ tự khóa; kiểm tra invariant; gọi module sở hữu ledger; lưu request result cùng transaction. Không gửi HTTP/push/email trong transaction |
| Service tính toán | FIFO, Decimal, phân bổ tiền, D/S/P; nhận dữ liệu rõ ràng, trả kết quả xác định, kiểm thử bằng Unit |
| Query | Filter allowlist, phân trang, query có index/eager loading; báo cáo nhiều truy vấn dùng cùng snapshot và scope quyền |
| API Controller/Resource | Controller mỏng; trả dữ liệu, lỗi và metadata đúng OpenAPI. Không nhân bản công thức tính hoặc transaction |
| Livewire component/Blade | Trạng thái form, gọi preview/action, hiển thị lỗi và kết quả. Tiền/kg giữ chuỗi; không dùng float hoặc JS total làm giá trị ghi sổ |
| Job/Command | Tham chiếu source ID/version, chạy lại an toàn; job bị mất có recovery từ DB. Lệnh đối chiếu chỉ đọc, exit code khác 0 khi lệch |

Chọn component CRM dạng class tại `app/Livewire` và Blade tại `resources/views/livewire`, thống nhất với checklist. Ví dụ tạo `php artisan make:livewire Purchasing/ReceiveForm --class`; đặt `make_command.type=class` trong config Livewire nếu đã publish. Các trang auth do starter tạo có thể giữ nguyên cấu trúc. [Livewire class components](https://livewire.laravel.com/docs/4.x/components#class-based-components)

### 2.2 Quy trình code một chức năng, áp dụng ở từng B03–B18

1. Đọc mục nghiệp vụ, mã nghiệm thu và thiết kế màn hình tương ứng; ghi rõ input, trạng thái trước/sau, quyền và ledger bị ảnh hưởng.
2. Viết migration, constraints/index, Model/factory và thử clean migration/upgrade. Bổ sung sơ đồ quan hệ và ý nghĩa cột trong docs/database.md.
3. Viết DTO, rules/parser và Policy. Thử dữ liệu sai, ID khác điểm, ca không hợp lệ trước khi làm UI.
4. Viết service tính toán và action/query. Thực hiện command runner B02, lock order và audit/outbox; thử rollback, replay và concurrency nếu ghi số dư.
5. Viết API Request/Controller/Resource, route dưới `/api/v1`, request/response/error trong OpenAPI; kiểm thử contract với dữ liệu thực từ action.
6. Viết Livewire component/Blade, menu, form và trang chi tiết theo mục 3–4. Nối action/query thật; form không được chỉ trả toast hoặc mock data.
7. Chạy test API và Livewire của module; chạy browser flow khi luồng người dùng đã nối đủ. Đối chiếu ledger và trạng thái UI sau submit, lỗi, gửi lại.
8. Lưu bằng chứng, tick đúng Bxx.yy và cập nhật cột CRM/API. Chỉ coi tính năng xong khi người có quyền thao tác từ giao diện đến dữ liệu và đọc lại được chứng từ.

### 2.3 Ví dụ triển khai xuyên suốt: xác nhận thực nhận tại B05

| Thứ tự | File cần viết trong backend | Nội dung |
|---|---|---|
| 1 | `database/migrations/core/` nhóm M04; `app/Models/GoodsReceipt.php`, `GoodsReceiptLine.php` | Phiếu/dòng thực nhận liên kết plan/site/shift, FK lô về dòng nhận, index tra tiến độ; lượng actual không lấy từ lượng dự kiến |
| 2 | `app/Modules/Purchasing/Data/ReceiveGoodsData.php` và `Rules/ReceiveGoodsRules.php` | Plan ID, expected_shift_id, dòng nguồn + actual_kg chuỗi, lý do nhận thừa, ghi chú, attachment ID, source version và request key |
| 3 | `app/Policies/PurchasePlanPolicy.php` | Người nhận có quyền ở điểm nhận; attachment cùng actor/scope; xem giá nhập theo quyền riêng |
| 4 | `app/Modules/Purchasing/Actions/ReceiveGoods.php` | Replay trước kiểm tra ca hiện tại; với mã mới khóa site/shift/plan, kiểm tra version và lượng; tạo receipt/lô, tính ngày hẹn giá, gọi PostStockEvent, cập nhật tiến độ, audit/outbox và result cùng transaction |
| 5 | `app/Http/Requests/ReceiveGoodsRequest.php`, `Controllers/Api/V1/GoodsReceiptController.php`, `Resources/GoodsReceiptResource.php` | POST endpoint theo plan/OpenAPI, validate và gọi action; không nhận giá nhập khi actor không có quyền. Resource không lộ giá vốn |
| 6 | `app/Livewire/Purchasing/ReceiveForm.php`, `resources/views/livewire/purchasing/receive-form.blade.php` | Dự kiến/đã nhận/còn chờ/nhập thực cân, ảnh, lý do; submit nhận key đã tạo, giữ key khi lỗi mạng và mở chi tiết kết quả |
| 7 | `app/Livewire/Purchasing/ReceiptShow.php`, view tương ứng | Mã phiếu, ca/người nhận, lượng thực, lô tạo, chênh lệch, ảnh có quyền, link về kế hoạch |
| 8 | `tests/Feature/Core/Purchasing/`, `tests/Concurrency/Core/Purchasing/`, `tests/Browser/Core/ReceivingTest.php` | API nhận 96/100, bổ sung, thừa có lý do, sai điểm/ca, replay và rollback; CRM lập kế hoạch, xem đúng thực nhận/tồn/lô và chặn form nhận thực tế |

Form ở bước 6 gửi key trước lệnh đầu, không tạo key mới mỗi lần bấm. Với timeout sau commit, giữ pending và tra kết quả qua endpoint request-results đã định nghĩa trong OpenAPI. Nếu người dùng đổi nội dung sau lỗi xác định thì dùng key mới; nếu kết quả chưa rõ thì phải giải quyết yêu cầu cũ trước. Khi phiếu thay đổi version, hiển thị dữ liệu mới để xác nhận lại, không tự ghi số cân khác ý người dùng.

## 3. Khung giao diện CRM phải triển khai

Kế hoạch làm lại giao diện theo Soft Minimalism được tách tại [PLAN_REFACTOR_GIAO_DIEN_CRM.md](../PLAN_REFACTOR_GIAO_DIEN_CRM.md), gồm UI00–UI16, inventory route/view và gate nghiệm thu. Đây là lộ trình bổ sung, chưa phải xác nhận đã refactor toàn CRM; các yêu cầu quyền, trạng thái và thao tác trong đặc tả này vẫn phải được bảo toàn.

### 3.1 Layout, menu và thành phần dùng chung

CRM ưu tiên thao tác trên laptop/desktop, dùng được trên trình duyệt tablet. Mốc kiểm tra web: 1440×900, 1280×800 và 768×1024. Đây là kiểm tra CRM responsive; nghiệm thu ứng dụng native iPad nằm ở đợt app.

```text
┌ Menu bên trái ┬ Tiêu đề màn hình / đường dẫn quay lại                   Nút chính     ┐
│ Tổng quan     │ Mặc định tổng các sạp trong quyền                                     │
│ Nhập hàng    │ Bộ lọc: sạp, kỳ, trạng thái, tìm kiếm; tùy theo màn hình                │
│ Kho / Bán    ├ Danh sách hoặc form                 Chi tiết/preview/tổng đã xác nhận │
│ Điều chuyển  │ Lỗi gắn từng trường; cảnh báo có nguyên nhân và cách xử lý              │
│ Tiền / Nợ    ├ Tổng phù hợp với bộ lọc · phân trang · thời điểm cập nhật               │
│ Ca / Báo cáo │ Chi tiết chứng từ: nguồn → phát sinh → sửa/trả → nhật ký               │
└ Danh mục ────┴───────────────────────────────────────────────────────────────────────┘
```

Menu hiển thị theo quyền và module đã cài đặt. Profile core có nghiệp vụ kho, bán và ca. Profile full bổ sung thu, nợ, quỹ, hoàn và chế độ ca tương ứng. Dashboard, báo cáo và các danh sách mặc định hiển thị dữ liệu của tất cả sạp được cấp quyền. Bộ lọc **Sạp** trên mỗi màn thu hẹp kết quả của riêng màn đó. Chứng từ có mã sạp để nhận diện và tra cứu.

Không có bộ chọn sạp chung trên header hoặc sidebar. Với lệnh ghi mới, biểu mẫu yêu cầu chọn sạp trong các sạp có quyền thực hiện; tự chọn khi chỉ có một sạp hợp quyền. Chứng từ có sẵn lấy sạp từ nguồn. Sạp được giữ cùng nội dung đã kiểm tra, ca và request key trong lúc chờ kết quả; mỗi lệnh vẫn kiểm tra quyền hiện tại. Bộ lọc danh sách không quyết định sạp ghi. Nút chốt hiển thị sạp, ca và tổng kg hoặc số tiền người dùng sắp xác nhận.

| Thành phần tái sử dụng | File/đầu ra |
|---|---|
| Layout và sidebar | Layout starter + `resources/views/components/crm/navigation.blade.php`; menu theo Policy/module |
| Sạp/ca của lệnh ghi | `app/Support/Http/FormSiteSelection.php`, `components/crm/command-site-picker.blade.php`; trạng thái NOT_READY/OPEN/COUNTING/CLOSED và mode nằm tại biểu mẫu/chứng từ |
| Bảng và filter | Blade table/filter-bar/pagination, tùy chọn mặc định **Tất cả sạp**, tìm kiếm debounced, sắp xếp theo trường được hỗ trợ. Cột kg và tiền căn phải, có đơn vị và trạng thái bằng chữ. |
| Form | `decimal-input`, `money-input`, `field-error`, `attachment-input`; label cố định, required rõ, giữ input khi validation fail |
| Xác nhận lệnh | `command-confirmation`, `pending-command`, `error-summary`; nút gửi có loading/disabled, key vẫn phải được server kiểm soát |
| Chứng từ | `document-header`, `status-badge`, `source-links`, `audit-timeline`; chứng từ POSTED chỉ đọc, nút sửa/trả mở chứng từ mới |
| Báo cáo | Bộ lọc kỳ/as_of/cost_as_of riêng, dấu thiếu giá, link từ tổng xuống chứng từ; export có cùng quyền/bộ lọc |

### 3.2 Trạng thái UI và lỗi phải có

| Trạng thái | Hành vi bắt buộc |
|---|---|
| Đang tải/chưa có dữ liệu | Hiện loading hoặc giải thích chưa có dữ liệu và nút hợp lệ; không hiển thị số 0 giả làm dữ liệu đã đọc |
| 422 validation | Giữ form, lỗi tại trường/dòng, focus lỗi đầu; số vượt precision/âm hoặc dòng trùng phải chỉ rõ |
| Thiếu quyền/khóa tài khoản | Chặn trên server kể cả gọi action trực tiếp; không hiện dữ liệu cũ ngoài quyền. 401 về đăng nhập; 403 hoặc 404 theo contract |
| Ca đổi/COUNTING/CLOSED | Hiện lý do không thể ghi; refresh context, không gắn tự động sang ca mới. Chứng từ đã thành công vẫn tra lại được theo quyền |
| Preview/version cũ | Cho xem bản mới, đánh dấu lô/kg/giá/tiền thừa/nợ đổi; yêu cầu xác nhận lại |
| Đang gửi/chưa rõ kết quả | Khóa thao tác tạo lệnh khác trên cùng chứng từ; giữ request key và payload, có Tra kết quả/Thử lại cùng yêu cầu |
| Thành công | Hiện mã chứng từ và kết quả đã commit, link chi tiết; refresh tồn/nợ/quỹ liên quan, không chỉ hiện toast |
| Mất kết nối trình duyệt | Báo chưa kết nối, chặn ghi; giữ form trong phiên đang mở. MVP web không hứa ghi offline hoặc cache nhạy cảm trên máy |
| Giá null/đang định giá | Chờ giá/Đang cập nhật, kèm số lô/kg thiếu giá; không render giá vốn 0 hoặc lãi đầy đủ |

## 4. Đặc tả chức năng và màn hình theo bước

Các route dưới đây là **route web** đề xuất, dùng tên route `crm.*` và đăng ký trong routes/crm.php. Route API dùng hợp đồng của plan gốc/OpenAPI; không suy HTTP verb của lệnh ghi từ URL trang web. Component đặt dưới `app/Livewire/`, view có đường dẫn tương ứng dưới `resources/views/livewire/`. Chi tiết `{id}` phải được truy vấn trong scope quyền; tham số route không phải bằng chứng có quyền.

Mỗi hàng gồm trang danh sách/form/chi tiết cần dùng; các phần không có quyền phải bị loại cả khỏi dữ liệu trả về. Mã AC/CN/NT đầy đủ lấy từ mục 7.1 plan kỹ thuật, không chỉ các ví dụ trong tài liệu này.

### 4.1 B03 — đăng nhập, danh mục, quyền và hộp thư

| Route / component | Trường, dữ liệu và thao tác | Quyền, kiểm tra và kết quả |
|---|---|---|
| `/login`, `/settings/profile`, `/settings/password` / auth starter | Tên đăng nhập (username), mật khẩu, lỗi đăng nhập; đổi mật khẩu, logout. Mặc định xem tổng các điểm được phân công, lọc điểm tại màn tra cứu | Username unique không phân biệt hoa/thường, tối đa 64 ký tự; chuẩn hóa chữ thường và khoảng trắng đầu/cuối. Rate limit login; account inactive không vào được. Logout/khóa user thu hồi scope phiên/token/installation theo nghiệp vụ |
| `/crm/products` / `Catalog/Products/Index`, `Form` | Mã, tên, nhóm, ảnh, kg tịnh, active; tìm/lọc, tạo/sửa/ngừng dùng | Admin quản lý; nhân viên lookup. Mã trùng bị chặn; hàng đã có giao dịch không xóa |
| `/crm/suppliers` / `Catalog/Suppliers/Index`, `Form`, `Show` | Mã, tên, điện thoại, địa chỉ, liên hệ, ghi chú; tab phiếu nhập/lô chờ giá khi B05/B11 có dữ liệu | Không lộ thông tin NCC qua tra tồn toàn chợ; lịch sử chỉ trong quyền |
| `/crm/customers` / `Catalog/Customers/Index`, `Form`, `Show` | Mã, tên, điện thoại, địa chỉ, ghi chú; tạo nhanh khi được cấp quyền; tab đơn, phần tiền thêm ở B13/B18 | Cảnh báo điện thoại trùng, không tự gộp hoặc unique cứng số điện thoại; khách sỉ bắt buộc chọn hồ sơ |
| `/crm/sites`, `/crm/users`, `/crm/roles` / `Identity/Sites`, `Users`, `Roles` | Tên/mã điểm, vị trí, active; user có tên, username, email liên hệ, mật khẩu, role/sites/active; gán quyền từng hành động | Admin cấu hình. Username bắt đầu bằng chữ/số và dùng `a-z`, `0-9`, `.`, `_`, `-`; chặn trùng cả khi chỉ khác hoa/thường. Vai trò trưởng điểm không mặc nhiên có quyền sửa giá/hoàn/giải HOLD; test URL/Livewire/JSON khác điểm |
| `/crm/reasons` / `Catalog/Reasons/Index` | Mã, tên, loại hao hụt/điều chỉnh, active | Danh mục đã dùng chỉ ngừng sử dụng; lịch sử còn tên/mã nguồn |
| `/crm/notifications`, `/crm/notification-preferences` / `Notifications/Inbox`, `Preferences` | Danh sách phân trang, nhóm, đọc/chưa đọc, thời gian, Mở chi tiết/Đánh dấu đọc, tùy chọn nhóm | Event vào inbox sau commit; đọc chỉ đổi trạng thái đọc. Mở lại kiểm tra quyền đối tượng hiện tại, không tự duyệt/chi |

Code theo thứ tự: schema/factory/seed quyền → auth active/session/Sanctum → Catalog actions/queries/Policies → form CRUD → Resource allowlist → inbox/outbox/registry/gateway fake. Test phân quyền AC29–AC30 và server NT tại B03; không cần Firebase để hoàn thành CRM.

### 4.2 B04 — kỳ, ca, tồn đầu và tra cứu kho

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/periods`, `/{period}` / `Shifts/Periods/Index`, `Show` | Nhãn ngày bắt đầu → kết thúc, trạng thái kỳ, bốn điểm READY/mở/chốt/bỏ ca; Tạo kỳ/Kích hoạt/Bỏ ca/Đóng kỳ theo quyền | CreateBusinessPeriod, ActivateBusinessPeriod, SkipPeriodSite, CloseBusinessPeriod. Một ACTIVE, kỳ cũ có thể CLOSING, chỉ đóng khi đủ điều kiện |
| `/crm/shifts`, `/{shift}` / `Shifts/Index`, `Show` | Điểm, kỳ, mode, trạng thái, người mở/chốt; Mở ca/Xem biên bản; nút kiểm kê hoàn thiện B07 | OpenShift kiểm tra READY và unique. Mode lấy server; ca đã đóng không mở lại để sửa số cũ |
| `/crm/opening-balances`, `/create`, `/{opening}` / `Inventory/Opening/Index`, `Form`, `Show` | Điểm, dòng sản phẩm/lô/SELLABLE hoặc HOLD/kg, nguồn/ngày gốc nếu biết, fifo_at ước tính + lý do, giá có thể trống, số cân đối chiếu | Lưu nháp/Xem lại/Chốt tồn đầu. PostOpeningBalance một lần/site; tồn 0 vẫn có chứng từ, không có movement 0 kg; trường giá theo quyền |
| `/crm/stock`, `/crm/stock/market`, `/crm/lots/{lot}` / `Inventory/Stock/Index`, `Market`, `LotShow` | Lọc điểm/sản phẩm/lô/tình trạng; kg SELLABLE/HOLD/TRANSIT riêng, mốc cập nhật; lịch sử nhập/xuất và nguồn | StockQuery/LotLedgerQuery; chỉ lookup toàn chợ tên, lượng và mốc. Không tự mở dữ liệu NCC, khách hoặc giá vốn |

Seed tồn mẫu qua PostOpeningBalance. Test hai người mở ca/OPENING đồng thời và đối chiếu stock_movements với stock_balances trước khi phát triển nhận hàng.

### 4.3 B05 — dự kiến nhập và thực nhận

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/purchase-plans`, `/create`, `/{plan}` / `Purchasing/Plans/Index`, `Form`, `Show` | Nhà cung cấp, điểm nhận, ngày dự kiến; dòng sản phẩm/kg dự kiến/giá nhập nullable/giá bán gợi ý/ghi chú; Lưu nháp/Sao chép/Gửi/Đóng thiếu/Hủy | Action riêng mỗi chuyển trạng thái. Gửi không tăng tồn, có thực nhận không hủy mất lịch sử. Không sửa số dự kiến để che nhận thừa/thiếu |
| `/crm/purchase-plans/{plan}/receive` / `Purchasing/ReceiveForm` | Dự kiến, đã nhận, còn chờ, số cân thực; Nhận đủ chỉ điền số chờ cho kiểm tra; lý do thừa, ảnh, xác nhận điểm/ca | ReceiveGoods như mục 2.3; thực nhận 96/100 tăng 96, 4 còn chờ. Lần bổ sung tạo receipt/lô mới |
| `/crm/goods-receipts`, `/{receipt}` / `Purchasing/Receipts/Index`, `ReceiptShow` | Mã, ngày/ca, người nhận, kg thực, chênh, lô, ảnh, link plan; tìm/lọc | Chứng từ đã ghi chỉ đọc; attachment tải qua quyền. Lô giữ thời điểm nhận gốc và hạn giá đã tính |

### 4.4 B06 — bán FIFO; B14 bổ sung thu tiền vào cùng màn hình

Route `/crm/sales`, `/crm/sales/create`, `/crm/sales/{sale}`; component `Sales/Index`, `Sales/Create`, `Sales/Show`. Form bán gồm điểm/ca, Khách sỉ hoặc Khách lẻ, tra khách/tạo nhanh theo quyền, các nhóm sản phẩm/kg/đơn giá. Cột bên cạnh hiển thị preview server: lô thực lấy theo FIFO, kg từng lô, tổng từng nhóm và tổng đơn. Nút Thêm dòng, Xem phân bổ, Xác nhận bán; sau chốt mở chứng từ.

Ở STOCK_ONLY, chỉ xác nhận xuất bán. Ở STOCK_AND_CASH, thêm nợ đầu D, tiền đơn S, tiền khách đưa P, phần trả đơn, trả nợ cũ, tiền thừa và nợ sau. Giá trị preview trả bằng chuỗi; khách lẻ trả đủ, khách sỉ account READY. Nút xác nhận ghi rõ tiền thực giữ và tiền trả lại.

Code PreviewSale → FIFO/allocation → PostSale → API/Resource → Livewire → test. Preview không giữ tồn; PostSale kiểm tra lại tập FIFO/phiên bản dưới khóa. Khi đổi lô hoặc tiền thừa, người dùng phải xem lại; click hai lần/mất phản hồi không tạo hai đơn. B14 mở rộng action đang có theo mode, không tạo thuật toán bán khác. Chi tiết đơn có tab dòng hàng/lô, thu tại lúc mua, sửa/trả và audit; thu nợ về sau không sửa snapshot thu tại lúc mua.

### 4.5 B07 — HOLD, hao hụt, kiểm kê và chốt kho

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/stock/condition-changes` / `Inventory/ConditionChanges/Index`, `Form` | Lô/điểm/kg/trạng thái trước-sau/lý do, ảnh nếu có; Tạm giữ/Giải tỏa | Action giữ/giải riêng và quyền giải riêng; không đổi tổng kg, không bán HOLD |
| `/crm/waste`, `/create`, `/{document}` / `Inventory/Waste/Index`, `Form`, `Show` | Lô/tình trạng/kg/lý do/ghi chú/ảnh, tổng; Ghi hao hụt | PostWaste dưới khóa, không âm, ghi nguồn chứng từ và lượng thực; giá chưa có không chặn ghi lượng |
| `/crm/stock-counts`, `/{count}` / `Inventory/Counts/Index`, `Form`, `Show` | Bắt đầu kiểm kê; mốc sổ, từng lô/tình trạng, tồn sổ/thực cân/chênh/lý do; Gửi duyệt/Duyệt chênh/Hủy kiểm kê/Chốt ca | BeginStockCount lấy cutoff và COUNTING. Hủy không ghi điều chỉnh; CloseShift mới ghi chênh đã duyệt và snapshot nguyên tử |
| `/crm/shifts/{shift}/close-report` / `Shifts/CloseReport` | Lượng/doanh thu tại cutoff, lô thiếu giá, cost version nhìn thấy, người duyệt | Biên bản bất biến; không đưa số tiền giá vốn/lãi gộp vào biên bản kho. B17 thêm phần tiền vào quy trình chốt |

Khi COUNTING, hiển thị rõ các thao tác bị chặn và người đang xử lý. Một phiếu đề nghị chưa duyệt không được áp vào tồn. Đối chiếu fixture sau hủy kiểm kê và sau chốt.

### 4.6 B08 — đảo đơn, trả hàng, điều chỉnh giá bán

Từ `Sales/Show` mở `/crm/sales/{sale}/void`, `/returns/create`, `/price-corrections/create`; các component `Sales/VoidForm`, `Returns/Form`, `Sales/PriceCorrectionForm`, kèm danh sách/chi tiết `/crm/returns` và `/crm/sale-corrections`.

Form đảo yêu cầu lý do và xác nhận toàn bộ hàng chưa giao; chỉ đủ quyền, cùng ca còn mở, chưa đảo/trả mới được thực hiện. Form trả hiển thị từng dòng lô gốc, kg bán/đã trả/còn được trả, kg thực nhận, tình trạng SELLABLE/HOLD/hủy ngay, ảnh và lý do. Giá trị giảm doanh thu tính từ phân bổ gốc/lũy kế; không cho nhập tùy ý tiền hoàn. Form chỉnh giá có giá cũ/mới, lý do và preview chênh, không có movement kg.

Action VoidSale/ReceiveSaleReturn/AdjustSalePrice dùng cùng khóa nguồn, giới hạn hoàn lượng một lần. Ca gốc đóng thì ghi trả/sửa tại ca hiện tại và giữ link ca gốc. B16 thêm trạng thái Chờ duyệt tài chính/Nghĩa vụ hoàn/Đã chi; nhận trả kho chưa có nghĩa là đã hoàn tiền. Test cạnh tranh đảo và trả cùng dòng, trả lẻ đến hết và ca đã đóng.

### 4.7 B09–B10 — điều chuyển và đối soát hai đầu

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/transfers`, `/create`, `/{transfer}` / `Transfers/Index`, `Form`, `Show` | Điểm gửi/nhận, sản phẩm/lô/kg xuất, lịch sử; Lưu nháp/Xuất chuyển | DispatchTransfer giảm nguồn và tăng TRANSIT cùng transaction; chỉ điểm gửi cần ca phù hợp lúc xuất |
| `/crm/transfers/{transfer}/receive` / `Transfers/ReceiveForm` | Kg gửi, đã nhận, còn đang chuyển, số cân từng lần, tình trạng nhận, lý do chênh | ReceiveTransfer khóa hai điểm/nguồn; nhận từng phần, không nhận vượt TRANSIT; ca đích hợp lệ |
| `/crm/transfers/{transfer}/return` / `TransferResolutions/ReturnForm` | Lượng còn lại đủ điều kiện trả, lý do, số đang dành cho phiếu trả; nguồn xác nhận lượng thực nhận | Lập trả chưa tăng kho nguồn; giữ TRANSIT đến khi nguồn xác nhận, không nhận/chốt hao hụt trùng lượng đang dành |
| `/crm/transfers/{transfer}/returns/{resolution}` và `/receive`, `/confirm-remainder`, `/close-remainder` / `TransferResolutions/Show`, `ReceiveForm`, `ConfirmForm`, `CloseForm` | Thực thi B10.01–.03: mã phiếu/lần cân ổn định, kg gửi/nhận/dành/giải phóng, lịch sử chứng từ và xác nhận hai đầu | `TransferResolutions/ReturnForm` là component lập trả hiện hành. Nguồn xác minh phần chưa nhận; đích đóng dựa trên fingerprint/phiên bản/ca/quyền còn hiệu lực. Chi tiết [contract trả nguồn](transfer-returns.md); bù21/20kg hiện có ở B10.04–.07 bên dưới |
| `/crm/transfers/{transfer}/compensations/create`, `/{compensation}`, `/confirm`, `/apply`, `/cancel`, `/postings/{posting}` / `TransferResolutions/Compensations/*` | Thực thi B10.04–.07: một hồ sơ, căn cứ âm/EXCESS, hai xác nhận độc lập, WAITING, preview và các movement từng stage | Create/confirm không cần ca OPEN vì chưa ghi kho. Apply kiểm hai ca/quyền/căn cứ và ghi nguyên tử2/3typed events. Không sửa biên bản cũ; partial và reserved RETURN phải còn chờ. [Contract hiện hành](transfer-compensations.md), [nghiệm thu local](evidence/B10-compensation-20261202.md) |
| `/crm/transfer-discrepancies`, `/{discrepancy}` / `Transfers/Discrepancies/Index`, `Show`, `ResolveForm` | Kg hai đầu, các lần nhận/kiểm kê liên quan, phiên bản, bằng chứng; chọn phương án hợp lệ và preview các bút toán hai đầu | Resolution atomic và version check; 21/20 kg không cho sửa số nguồn/đích bằng hai form độc lập; ghi link mọi chứng từ bù/điều chỉnh |

Code query khả dụng TRANSIT và phần được dành trước UI, rồi action dispatch/receive/return/resolution. Mọi màn chỉ rõ tồn SITE khác TRANSIT; phiếu đã gửi không có nút Hủy làm mất dấu. Test hai người cùng nhận/trả phần cuối và đối soát khi nguồn vừa bị thay đổi.

### 4.8 B11 — giá vốn, dashboard và báo cáo kho

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/lot-costs` (alias `/crm/costs/pending`) / `Reports/LotCosts` | Lô/sản phẩm/NCC/ngày nhận/ngày hẹn/kg nhận-bán-trả-hao-tồn-TRANSIT; lọc NCC/ngày/chờ/quá hạn; Nhập giá nhiều dòng/Xem lại/Xác nhận | PostLotCostVersion dưới khóa lô, phiên bản/lý do/người cập nhật. Mỗi dòng thành công/lỗi rõ; source/key được giữ trước khi ghi. Số kg cần stock.view, NCC cần suppliers.view, TRANSIT cần transfers.view |
| `/crm/lot-costs/{lot}` (alias `/crm/lots/{lot}/cost-history`) / `Reports/LotCostHistory` | Giá cũ/mới, version, thời gian/lý do, trạng thái định giá | Chỉ người có quyền giá vốn; giá null khác0, hết tồn vẫn ở danh sách chờ giá |
| `/crm/dashboard` / `Dashboard` | Doanh thu, số đơn, lượng bán, SELLABLE/HOLD/TRANSIT, cảnh báo; lọc điểm/kỳ, mở chi tiết | Query snapshot; quyền lãi riêng, thiếu giá không thành lãi đầy đủ. Module chưa có dữ liệu không lấy số mock |
| `/crm/reports/stock`, `/sales`, `/costs`, `/waste`, `/transfers` / `Reports/Stock/*` | Kỳ/as_of, điểm, sản phẩm, nhóm/supplier theo quyền; báo cáo giá có cost_as_of riêng; mở nguồn/Xuất CSV | Reporting queries + authorized export; mốc số lượng và mốc định giá riêng, ghi phiên bản; cảnh báo thiếu giá/đang tính lại |
| `/crm/audit` và `/{audit}` / `Reports/AuditPage` | Actor/điểm/thời gian/operation/source/request key, thay đổi trước-sau được phép xem | identity.manage và đủ quyền đọc nghiệp vụ core ở điểm; payload global cần quyền domain tương ứng. Redact lại secret của dữ liệu lịch sử; URL/điểm ngoài quyền bị chặn |

Job định giá đọc đúng cost version, recovery quét yêu cầu pending. Reminder lấy ngày lịch nhận + số ngày đã lưu, không lấy nhãn kỳ. B12 nghiệm thu các màn 4.1–4.8 trên browser và 73 phần CRM/API.

### 4.9 B13–B14 — nợ đầu, tài khoản khách, nguồn quỹ và thu tiền

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/opening-receivables`, `/{customer}` / `OpeningReceivables/Index`, `Form` | Khách/điểm, cutoff từ đợt chuyển sổ, nợ đã xác nhận kể cả 0, chứng cứ/ghi chú; kiểm tra/chốt | PostOpeningReceivable một lần/account, chuyển READY; GET không tạo account, không tự suy nợ từ đơn STOCK_ONLY |
| `/crm/customer-accounts`, `/{account}` / `OpeningReceivables/Index`, `Show` | Khách/điểm, READY, số dư hiện tại và sổ nợ phân trang; xem chứng từ nợ đầu. Các tab chứng từ/hoàn/thu nợ bổ sung B14–B18 | Account scope theo điểm; nợ cộng dồn. Tổng các điểm chỉ trong quyền và triển khai ở B18 |
| `/crm/cash-sessions`, `/{session}`, `/crm/cash-sources` / `CashSessions/Index`, `Show`, `Sources` | Ca/quỹ, nguồn thực nhận phân trang, nguồn đã dùng/còn dùng; cấp tiền giữa ca theo nguồn cùng điểm | Mở quỹ nguyên tử cùng mở ca khi B19 được nghiệm thu, không có endpoint mở quỹ rời. Unique nguồn dùng một lần; B17 nối nguồn từ bàn giao thật |
| `/crm/payments/collect-debt` / `Payments/CollectDebtForm` | Khách/điểm, dư nợ hiện tại, tiền đưa, phần thu nợ/tiền thừa/giữ lại, version; Preview/Xác nhận | PreviewDebtCollection/CollectDebt; không có dòng hàng/sale_id, không tạo doanh thu hay kho |
| `/crm/payment-receipts`, `/{receipt}` / `Payments/Receipts/Index`, `Show` | Loại CHECKOUT/DEBT_COLLECTION, khách, người thu, ca, tiền đưa/thừa/giữ lại, cấu phần, nguồn đơn nếu có; link sửa | Phiếu gốc bất biến, các cấu phần cộng đúng tiền giữ lại. Thu tại mua và số dư hiện tại hiển thị riêng |

Màn bán ở mục 4.4 được mở rộng tại B14. Schema payments đã triển khai sau G-KHO; provider/routes/navigation luôn được đăng ký; chuyển mode chỉ áp dụng ca mới đủ điều kiện, không đổi ngược lịch sử.

Fund/Open session trả số dư quỹ nên yêu cầu cash.view hiện tại; write còn phải có quyền tương ứng. Replay/lookup không cần giữ quyền write hoặc ca ACTIVE, nhưng vẫn cần quyền read/scope hiện tại. Xác nhận nguồn thực nhận chỉ trả biên nhận của chính lệnh nên cho cash.view hoặc quyền xác nhận nguồn còn hiệu lực. Audit tiền kiểm thêm quyền tài chính theo nguồn; quyền quản trị và quyền xem kho không tự mở before/after chứa tiền.

### 4.10 B15 — yêu cầu sửa thu và sửa nhầm khách

Route `/crm/settlement-corrections`, `/create`, `/{correction}`; component `SettlementCorrections/Index`, `Form`, `Show`, `ApproveForm`. Chọn phiếu gốc và version hiệu lực, xem ca gốc/ca xử lý, loại sửa, dữ liệu cũ/mới, khách đúng nếu thu nhầm, lý do/chứng cứ. Preview tách chênh tiền thực giữ, chênh phân loại, nợ từng khách và nghĩa vụ phải hoàn.

Nút Gửi yêu cầu/Duyệt/Từ chối theo quyền; trạng thái PENDING_APPROVAL/POSTED/REJECTED. Duyệt dưới khóa nguồn và hai tài khoản theo thứ tự ID. Chỉ đổi phân loại không được tự sinh tiền mặt; nguồn ca đóng không sửa biên bản gốc. Thu nhầm 300.000đ nhưng khách đúng chỉ nợ 100.000đ phải hiện 100.000đ thu hợp lệ và 200.000đ nghĩa vụ hoàn. Nếu nguồn có xử lý tài chính/intent/chi hoàn, preview phải kiểm tra lại toàn chuỗi, không cho quyết định xung đột.

### 4.11 B16 — duyệt tài chính hàng trả và chi hoàn

| Route / component | Trường, dữ liệu và nút | Action/query và quy tắc |
|---|---|---|
| `/crm/return-financial-resolutions`, `/{resolution}` / `ReturnFinancialResolutions/Index`, `ReviewForm`, `Show` | Nguồn trả/đảo, lượng/giá trị còn được xử lý, thu tại mua, nợ hiện tại, các lần duyệt/chi; phần F đã trả cần hoàn, C chưa trả cần giảm nợ, chứng cứ và lý do | PreviewReturnResolution/ApproveReturnResolution; F+C đúng giá trị được xử lý, F/C đối chiếu trường xác nhận và giới hạn lũy kế. Admin duyệt, không tự đoán F/C |
| `/crm/refund-obligations`, `/{obligation}` / `RefundPayouts/ObligationIndex`, `ObligationShow` | Khách/điểm/nguồn quyết định, phải hoàn/đã chi/đang dành/còn lại, quỹ khả dụng | Tạo lần chi chỉ trên nghĩa vụ đã duyệt, đủ quyền và ca/quỹ phù hợp |
| `/crm/refund-payouts/{intent}` / `RefundPayouts/IntentForm`, `Show` | ID lần chi, số tiền dành, người nhận, số thực giao, người thực hiện; Xác nhận đã giao/Xác nhận chưa giao và hủy/Tra kết quả | CreatePayoutIntent lưu trước giao tiền; PostRefundPayout ghi đúng intent một lần. Chưa rõ đã giao giữ PENDING_CONFIRMATION, không có nút tự giải phóng do hết giờ |

Giao diện phải phân biệt nhận lại hàng, duyệt giảm nợ/nghĩa vụ và chi thực tế. Thông báo chỉ dẫn tới trang xem/xử lý. Test nguồn cũ UNKNOWN_PRE_CUTOVER, hai người cạnh tranh cùng phần còn lại, mất phản hồi sau chi và sửa nguồn sau hoàn.

### 4.12 B17 — kiểm đếm quỹ, chốt ca và bàn giao

Route `/crm/shifts/{shift}/cash-count`, `/crm/cash-handovers`, `/crm/cash-handovers/{handover}`; component `CashCounts/Form`, `CashCounts/Show`, `CashHandovers/Index`, `Form`, `ConfirmReceiptForm`.

Màn kiểm đếm dùng cùng mốc COUNTING với kho: quỹ lý thuyết tại cutoff, tiền đếm thực tế, chênh, lý do và người duyệt. Liệt kê intent chưa rõ kết quả cần giải quyết trước khi bắt đầu. CloseShift chốt kho/quỹ nguyên tử, hiển thị biên bản bất biến và đối chiếu sau sửa riêng.

Màn bàn giao hiển thị số thực đếm, phần để lại/nộp quản lý/còn người cũ giữ; mỗi phần có người giao/nhận, số dự kiến giao, số nhận thật và chênh. Người nhận tự xác nhận đủ/thiếu/tranh chấp. Chỉ phần đã nhận tạo cash source được dùng một lần. Ca tiếp theo thấy nguồn đủ điều kiện, không mặc định cả số sổ hoặc số ghi “đã gửi” đã vào quỹ. Phần nhận bổ sung sau khi mở ca trở thành nguồn cấp giữa ca. NT10 dẫn đúng người nhận vào phiếu.

### 4.13 B18 — báo cáo tiền, nợ và đối soát

Route `/crm/reports/payments/revenue`, `/collections`, `/receivables`, `/refunds`, `/cash`, `/handovers`; component thuộc `Reports/Payments/`. Hoàn thiện tab tài chính `CustomerAccounts/Show` và dashboard theo quyền.

| Báo cáo | Cột/tổng bắt buộc và cách mở chi tiết |
|---|---|
| Doanh thu và thu | Bán ròng, CURRENT_SALE, DEBT_COLLECTION hiệu lực, tiền nhận phải hoàn, tiền thực giữ; lọc người bán hoặc người thu đúng chỉ số |
| Sổ công nợ | Khách/điểm, đầu kỳ, tăng/giảm theo loại, cuối kỳ; sequence/mốc chung, nguồn gốc và ca xử lý sửa |
| Hoàn tiền | Nghĩa vụ, được dành, đã chi, còn phải chi; nguồn quyết định/sửa thu, người duyệt/chi, kỳ ghi nợ và kỳ thực chi |
| Quỹ | Đầu quỹ, nguồn cấp, thu/chi thực, quỹ lý thuyết, thực đếm, chênh; ca đã chốt lấy biên bản, đối soát sau sửa có version riêng |
| Bàn giao | Người đang giữ, số đã giao/nhận, thiếu/tranh chấp, nguồn đã dùng; mở phiếu/receipt và ca đích |

Mỗi báo cáo có bộ lọc, mốc dữ liệu, tổng độc lập từ fixture golden, chi tiết chứng từ và CSV cùng quyền/snapshot. B19 phải thao tác đủ 4.1–4.13 bằng browser, đạt 139 phần CRM/API và bàn giao API trước app.

## 5. Kế hoạch kiểm thử Laravel và giao diện

### 5.1 Cấu trúc test và môi trường

Chọn PHPUnit cho backend/Livewire và Laravel Dusk cho luồng browser. Dusk chỉ là dev dependency, không đăng ký provider của Dusk trong production. Các test browser cần Chrome/ChromeDriver phù hợp, app HTTP đang chạy và assets đã build. Fixture browser phải commit để tiến trình HTTP nhìn thấy; dùng DatabaseMigrations hoặc cơ chế reset tương đương có guard, không bọc toàn ca browser trong transaction chưa commit. [Laravel Dusk](https://laravel.com/docs/13.x/dusk)

| Lớp kiểm thử | Đường dẫn/suite | Cần xác minh |
|---|---|---|
| Unit | `tests/Unit/`, suite Unit | Giá trị mong đợi tính độc lập cho kg/tiền/FIFO/D-S-P/return lũy kế/ngày hẹn; không cần DB |
| API/action/Livewire core | `tests/Feature/Core/{Module}/`, suite Core | HTTP contract, quyền, validation, state, action, form; MySQL thật |
| API/action/Livewire tiền | `tests/Feature/Payments/{Module}/`, suite Payments | Thu/nợ/hoàn/quỹ/correction, UI và API dùng cùng kết quả; MySQL full |
| Concurrency | `tests/Concurrency/Core/`, `tests/Concurrency/Payments/` | Hai process/connection thật, fixture đã commit, barrier, kiểm tra tác động sổ sau cả hai kết thúc |
| Browser | `tests/Browser/Core/`, `tests/Browser/Payments/` | Click/nhập/xác nhận/đọc lại trên CRM, selector ổn định `dusk`, JS/network lỗi và ảnh bằng chứng |
| Upgrade/recovery | `tests/Feature/Core/Recovery/`, `tests/Feature/Payments/Upgrade/` | Clean migration, thêm payments vào dữ liệu core, backfill chạy lại, restore DB/ảnh và đối chiếu |

`phpunit.xml` định nghĩa 5 suite, không lẫn `tests/Browser`; Dusk dùng cấu hình riêng. Mọi suite chạy trên cùng schema đầy đủ. Cache migration theo danh tính database vật lý và generation DDL, không có selector profile. Fixture lịch sử chỉ nạp schema kho cũ trong subprocess riêng để kiểm chứng nâng cấp giữ dữ liệu; đây không phải chế độ ứng dụng hiện hành.

Guard kiểm tra database trước mọi reset, kể cả trong trait/hook setUp của browser và concurrency; không chỉ trước lệnh CLI. Mỗi CI job có database riêng. Concurrency dọn fixture sau khi các process kết thúc, không dùng transaction bao ngoài của RefreshDatabase khiến fixture bị ẩn. Không chạy song song các suite vào cùng database nếu chưa có cơ chế tách database cho từng worker.

### 5.2 Test bắt buộc của một form ghi dữ liệu

| Tình huống | Assertion cần có |
|---|---|
| Người đúng quyền nhập hợp lệ | UI chuyển sang chi tiết có mã; API trả đúng contract; chứng từ/ledger/balance/audit/result đúng một bộ |
| Input sai/precision sai/danh mục inactive | 422 hoặc lỗi field tương ứng; giữ input, không ghi chứng từ hoặc sổ |
| Actor thiếu quyền, đổi ID/scope bằng request | Server từ chối cả API và Livewire action; không lộ field nhạy cảm trong HTML/snapshot/JSON/CSV/ảnh |
| Ca hoặc version đã thay đổi | Lỗi xác định đúng loại, UI yêu cầu cập nhật/xác nhận; không tự ghi sang ca/lô/khách mới |
| Double click hoặc replay thành công | Chỉ một tác động, cùng reference/result; replay qua ca đã đóng vẫn trả kết quả cũ trong quyền |
| Key giống nhưng payload khác | REQUEST_KEY_CONFLICT, không trả nhầm kết quả và không ghi thêm |
| Lỗi sau ledger trước balance/outbox/result | Toàn transaction rollback; không inbox hoặc tiền/kho nửa vời |
| Mất phản hồi sau commit | UI pending, tra/cùng key lấy đúng chứng từ; không ghi lại bằng key mới |
| Hai lệnh tranh phần cuối/giới hạn | Đủ một kết quả hợp lệ, kết quả còn lại bị từ chối hoặc dùng phần còn lại đúng nghiệp vụ; không âm/vượt/trùng |
| GET/refresh trang chi tiết | Chỉ đọc, không tái thực thi lệnh ghi hoặc tự duyệt/chi từ deep link |

Livewire test dùng tài khoản/fixture thật, đặt property, gọi action và assert validation/redirect/trạng thái cùng dữ liệu DB. Đặt test vào thư mục Feature của module để lệnh K1 hiện có chạy được. Livewire component test không thay browser test cho JS, focus, double click và trạng thái loading. [Livewire testing](https://livewire.laravel.com/docs/4.x/testing)

### 5.3 Bộ luồng browser phải viết

Các mã WEB dưới đây là mã test kỹ thuật, liên kết với AC/CN/NT tương ứng trong docs/acceptance.md; không thêm hoặc thay 149 mã nghiệp vụ. Tạo test khi đủ phụ thuộc, chạy lại phần bị ảnh hưởng khi sửa UI/action dùng chung.

| Mã / file dưới tests/Browser | Bước hoàn thiện | Luồng và kết quả mong đợi |
|---|---|---|
| WEB01 `Core/B03Test.php` | B03 | Login admin/nhân viên, menu theo quyền/kênh, tổng các sạp được cấp quyền và bộ lọc trang; URL điểm khác và phiên đã thu hồi bị chặn |
| WEB02 `Core/CatalogTest.php` | B03, bổ sung sau B05 | Tạo/sửa/ngừng sản phẩm, tạo khách cảnh báo trùng điện thoại; sản phẩm đã dùng còn lịch sử; quyền ẩn giá không lộ qua HTML/Livewire payload |
| WEB03 `Core/OpeningAndShiftTest.php` | B04 | CRM quản lý kỳ và chốt tồn đầu kể cả0, xem ca mở qua field fixture; không có nút mở ca hoặc bộ chọn sạp chung |
| WEB04 `Core/ReceivingTest.php`, `Core/OfficeWorkflowTest.php` | B05–B06 | CRM lập kế hoạch và xem dữ liệu nhận/bán từ field fixture; FIFO A8/B30 bán12 giữ một đơn180.000đ, A0/B26; không có lệnh nhận/bán trên web |
| WEB05 `Core/OfficeWorkflowTest.php` + Feature `Core/Sales/OfficeSnapshotTest.php` | B06 | GET và snapshot Livewire cũ không được tiếp tục bán/đảo/trả/chỉnh giá; idempotency/pending/STOCK_CHANGED tiếp tục được kiểm bởi API/action |
| WEB06 `Core/OfficeWorkflowTest.php` + Feature `Core/StockCounts/UiTest.php` | B07–B08 | CRM xem số cân từ field fixture, duyệt/trả/hủy; chặn nhập/gửi/chốt/ảnh và lệnh cũ; các chuyển trạng thái vật lý, trả hàng và sổ được kiểm bởi API/action |
| WEB07 `Core/TransfersTest.php`, `Core/TransferReturnsTest.php`, `Core/TransferCompensationsTest.php` | B09–B10 | CRM đọc/lọc phiếu, đóng reservation và đối soát theo bằng chứng hai đầu; thao tác hàng thực tế dùng field fixture và URL web403 |
| WEB08 `Core/CostsReportsInboxTest.php` | B11 | Lô hết hàng vẫn chờ giá; nhập giá, trạng thái job, báo cáo/cost_as_of/CSV đúng; người không có quyền không đọc vốn; inbox mở đúng chứng từ và thu hồi quyền có hiệu lực |
| WEB09 `Payments/CheckoutTest.php` | B14 | CRM đọc snapshot lúc mua và phiếu thu từ field fixture; chặn bán/thu nợ. Công thức tiền/nợ, replay và rollback được kiểm bởi API/action |
| WEB10 `Payments/SettlementCorrectionsTest.php`, `Payments/RefundsTest.php` | B15–B16 | CRM yêu cầu sửa/duyệt theo vai trò, đối soát nợ/hoàn và xem nghĩa vụ; URL lập/xác nhận/hủy chi thực tế403, backend/API giữ intent và idempotency |
| WEB11 `Payments/CashCloseTest.php` | B17 | CRM duyệt/trả kiểm đếm và quản lý nộp tiền; chỉ đọc bàn giao thực tế từ field fixture. Nhập/gửi/chốt/giao/nhận web403; backend/API giữ cutoff và nguồn dùng một lần |
| WEB12 `Payments/ReportsAndPermissionsTest.php` | B18 | Hai ca có sửa/hoàn/bàn giao, số tổng và CSV đúng golden; chọn người bán/người thu ra đúng kết quả; bản chốt gốc và đối soát sau sửa khác nhau rõ |

WEB01–WEB08 và các AC/NT áp dụng là đầu vào G-KHO. WEB01–WEB12 cùng 139 phần CRM/API và thử phục hồi là đầu vào G-CRM. B01 chỉ cần browser smoke login/layout; không chạy suite chưa viết hoặc yêu cầu browser tiền trước khi có phần tiền.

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

Mỗi lần nghiệm thu ghi revision, danh tính database, phiên bản MySQL/PHP/browser, số test/assertion, exit code, nguồn fixture, lệnh đối chiếu và screenshot khi cần. Kiểm tra UI thủ công bằng vai trò admin/trưởng điểm/nhân viên, bàn phím/tab/focus, lỗi từng dòng, trình duyệt ở ba kích thước mục 3.1; kiểm tra bộ lọc/export không sai quyền. Có lỗi JS/HTTP 500, lệch sổ, lọt quyền hoặc luồng người dùng không hoàn thành thì chưa đạt.

## 6. Tra cứu nhanh khi giao AI coding từng bước

| Bước | Đọc và triển khai theo tài liệu này | Đầu ra phải trình diễn |
|---|---|---|
| B01 | Mục 1, 2.1, 3, 5.1/5.4 | Laravel chạy, login/layout, MySQL/test/CI; chưa có mobile |
| B02 | Mục 2, 5.2 | Shared command runner/decimal/clock, rollback và tranh khóa thật |
| B03 | Mục 4.1, WEB01–02 | CRUD đúng quyền, đổi điểm, inbox với outbox/gateway fake |
| B04 | Mục 4.2, WEB03 | OPENING/READY, kỳ/ca, tồn và ledger |
| B05 | Mục 2.3, 4.3 | Phiếu dự kiến → thực nhận → lô/tồn, ảnh private |
| B06 | Mục 4.4, WEB04–05 | Bán FIFO, stale/pending/replay từ CRM |
| B07 | Mục 4.5 | HOLD/waste/count/cancel/close kho |
| B08 | Mục 4.6, WEB06 | Đảo/trả/chỉnh giá qua chứng từ riêng |
| B09 | Mục 4.7 | Xuất/nhận nhiều lần và TRANSIT |
| B10 | Mục 4.7, WEB07 | Trả nguồn và đối soát hai đầu có version |
| B11 | Mục 4.8, WEB08 | Giá vốn, báo cáo/CSV, reminder và audit |
| B12 | Mục 5, G-KHO | 73 phần CRM/API, browser kho và restore |
| B13 | Mục 4.9 | Nợ đầu/READY, nguồn quỹ; toàn bộ module chạy trên schema chung |
| B14 | Mục 4.4/4.9, WEB09 | Thu độc lập và checkout cùng PostSale |
| B15 | Mục 4.10 | Preview/yêu cầu/duyệt sửa, kỳ gốc và kỳ xử lý |
| B16 | Mục 4.11, WEB10 | Duyệt F/C, giữ tiền bằng intent, chi thực một lần |
| B17 | Mục 4.12, WEB11 | Chốt kho/quỹ, người nhận bàn giao, nguồn dùng một lần |
| B18 | Mục 4.13, WEB12 | Báo cáo tiền/nợ/hoàn/bàn giao và CSV khớp fixture |
| B19 | Mục 5, G-CRM | 139 phần CRM/API, browser toàn bộ, restore, OpenAPI/fixture bàn giao |

Ở mỗi bước, kết quả giao diện phải thao tác được bằng tài khoản thử từ menu đến chứng từ và báo cáo liên quan. Một controller trả JSON, một form chỉ hiển thị hoặc test xanh nhưng chưa có đường thao tác CRM không đủ để tick mục giao diện. B19 đạt rồi mới tiếp tục B20; việc phát triển Flutter vẫn theo checklist và hợp đồng API đã bàn giao.
