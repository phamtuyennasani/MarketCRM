# MarketCRM

Hệ thống quản lý dành cho Admin văn phòng và ứng dụng tác nghiệp tại các sạp. Kiến trúc hiện hành, cập nhật **05/12/2026**:

| Thành phần | Công nghệ và trách nhiệm |
|---|---|
| Backend | **Laravel 13 / PHP 8.4**: domain, hợp đồng CRM/mobile, xác thực, quyền, kho, tiền và công nợ |
| CRM | **Laravel Inertia 3 + Vue 3**, Vite/TypeScript và CSS riêng theo thiết kế Stitch xanh trầm; giao diện quản lý văn phòng, không có POS |
| Mobile | **Flutter**: client tác nghiệp tại sạp được phân công, chưa triển khai |

[Kiến trúc Laravel–Vue–Flutter](docs/architecture-laravel-vue-flutter.md) là căn cứ hiện hành. Laravel quyết định quyền, phạm vi sạp, validation, transaction và số liệu; frontend hiển thị dữ liệu và gửi yêu cầu trong quyền.

## Trạng thái hiện tại

Backend trong `backend/` đã thu hồi Livewire/Flux/Fortify và các UI legacy. Office REST JSON `/api/office/v1/*` giữ **177 operation** với session cookie/CSRF; mobile `/api/v1/*` giữ **210 operation** với PAT/AuthDevice. Không phục hồi POS, writer điều chuyển hoặc dùng cookie web để vượt guard thiết bị của mobile.

Frontend Inertia Vue có **đăng nhập/khôi phục mật khẩu, shell CRM, trang chính và tra cứu tồn kho**. Web dùng username/mật khẩu, session guard `web` + CSRF; khôi phục qua email/token Laravel. Root Blade chỉ nạp Inertia, dùng CSS xanh trầm riêng, chưa cần UI kit, Vue Router hoặc Pinia. Tồn kho tại `/crm/inventory` gộp sản phẩm/sạp, mặc định tổng trong quyền, có tìm/lọc sạp và trạng thái hàng, phân trang và sáng/tối/mobile. Các màn nhập/điều chỉnh kho, quản lý khác và dashboard nghiệp vụ còn chờ. Kết quả và giới hạn kiểm chứng tại `UI-AUTH`, `UI-STOCK` trong [plan kỹ thuật](PLAN_KY_THUAT_CRM_FLUTTER.md), [tiến độ](docs/implementation-progress.md); không lấy thiết kế Stitch hoặc fixture browser làm nghiệm thu toàn CRM.

Phạm vi CRM: Admin quản lý sạp, sản phẩm/NCC, nhân viên mỗi người một sạp, khách sỉ; tra cứu tổng và lọc theo sạp, nhập kho trực tiếp, giá theo lô và điều chỉnh tồn có lịch sử/ghi chú. Tồn gộp theo sản phẩm/sạp trước phân trang; hai lô 100 + 100 hiển thị **Tồn 200**. [Mỗi sạp có hàng riêng, không điều chuyển giữa sạp](docs/crm-independent-sites.md).

Backend đã có trả hàng ưu tiên cấn nợ hiện tại của khách tại sạp bán gốc, dư hoàn tiền mặt và lịch sử CRM theo [quy tắc trả/hoàn](docs/crm-counter-returns.md). Nhân viên xử lý tại sạp qua Flutter/API trong quyền; CRM tra cứu/đối soát. API/domain có implementation không đồng nghĩa màn Vue hoặc Flutter đã nghiệm thu. [Phạm vi Admin](docs/crm-admin-scope.md) và [ma trận kênh](docs/crm-office-workflow.md) nêu chi tiết.

Giữ **B 210/278**, **RW 13/46**, **Flutter 0/68**, 149 mã nghiệm thu và 18 mã rủi ro làm baseline lịch sử; backend đã đối chiếu **ALIGN 8/8**. G-KHO/G-CRM và kết quả PHPUnit/Livewire/Dusk cũ chỉ chứng minh revision/phạm vi đã chạy. Auth mới, các module Vue và client Flutter có kiểm chứng riêng; deployment production chưa được nghiệm thu từ mốc local này.

## Chạy ứng dụng local

Chuẩn bị PHP 8.4, Composer, MySQL 9.6.0 và Node.js tương thích Vite 8 (`^20.19.0` hoặc `>=22.12.0`). Giữ cấu hình riêng trong `backend/.env`; không commit APP_KEY, mật khẩu database hoặc credential email. Với database đã cấu hình và cài schema, chạy từ gốc repository:

```sh
cd backend
../scripts/php.sh "$(command -v composer)" install
npm ci
npm run check
../scripts/php.sh artisan serve --host=127.0.0.1 --port=8000
```

Mở [đăng nhập local](http://127.0.0.1:8000/login) hoặc [quên mật khẩu](http://127.0.0.1:8000/forgot-password). Đăng nhập bằng tài khoản đang có; chức năng khôi phục dùng email liên hệ đã đăng ký. Cấu hình mặc định `MAIL_MAILER=log` ghi thư vào log local; muốn gửi email thực cần cấu hình mail transport. Không chia sẻ log chứa liên kết/token khôi phục.

Khi phát triển giao diện, chạy thêm `npm run dev` trong một terminal tại `backend/`; Laravel serve vẫn chạy ở terminal còn lại. `npm run check` thực hiện typecheck và production build. Không cần khởi chạy ứng dụng Vue hoặc router riêng.

Đối với **môi trường mới chưa có database**, có thể dùng `bash scripts/local-database.sh` từ gốc repository để tạo MySQL riêng ở cổng 13306 cùng database dev/test/browser và các file môi trường private. Helper yêu cầu MySQL 9.6.0 trên PATH và Bash trên macOS/Linux/WSL; không nâng cấp instance cũ tại chỗ. Sau khi xác minh đang trỏ đúng database mới, chạy `../scripts/php.sh artisan migrate` trong `backend/`. Nếu dùng MySQL được quản trị bên ngoài, cấu hình theo [database](docs/database.md). Không chạy migrate/reset/seed chỉ để xem giao diện trên database nguồn đang sử dụng.

## Dữ liệu mẫu và kiểm tra

Seeder là lựa chọn cho môi trường local thử nghiệm. Đặt `CRM_DEVELOPMENT_PASSWORD` tối thiểu 12 ký tự trong cấu hình private, rồi chạy trong `backend/` khi cần tạo dữ liệu mẫu:

```sh
../scripts/php.sh artisan db:seed --class=DevelopmentSeeder
```

Seeder chỉ cho local/testing, tạo bốn sạp D01–D04 và username `manager`, `leader.1` đến `leader.4`, `staff.1` đến `staff.4`; email mẫu có dạng `<username>@marketcrm.test`. Mỗi nhân viên/trưởng sạp được phân công sạp tương ứng. Seeder không tạo tồn kho/ledger; chạy lại giữ mật khẩu đã có nhưng đồng bộ bộ quyền/phân công mẫu. Quản lý tài khoản hiện qua Office API trong quyền tương ứng; frontend mới chưa có màn này. Chi tiết seeder và vận hành xem [hướng dẫn vận hành](docs/operations.md).

Kiểm PHP/auth theo cấu hình MySQL kiểm thử được bảo vệ trong `backend/.env.testing`, tách khỏi database ứng dụng. Dùng các suite Laravel hiện hành và ghi đúng phạm vi/kết quả vào bằng chứng; không dùng kiểm chứng Livewire/Dusk cũ thay kết quả Inertia Vue mới. Hai hợp đồng API và cách gọi nằm trong [Office OpenAPI](docs/office-openapi.yaml), [mobile OpenAPI](docs/openapi.yaml) và [API handoff](docs/api-handoff.md).

Chạy worker/scheduler, Reverb và cấu hình FCM theo [vận hành](docs/operations.md) khi công việc cần. Gateway fake hoặc backend test không thay bằng chứng push trên thiết bị Flutter thật. [Backup database](backups/database/README.md) quy định backup khi database nguồn thay đổi và kiểm restore trước khi xoay vòng; thay đổi source/frontend đơn thuần không cần backup SQL.

Tài liệu: [nghiệp vụ](PLAN_CRM_FLUTTER.md), [kỹ thuật](PLAN_KY_THUAT_CRM_FLUTTER.md), [đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), [plan giao diện lịch sử](PLAN_VIET_LAI_GIAO_DIEN_CRM.md), [tiến độ](docs/implementation-progress.md), [nghiệm thu](docs/acceptance.md), [hướng dẫn AI](Agent.md).
