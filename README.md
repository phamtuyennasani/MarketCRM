# MarketCRM

Hệ thống quản lý dành cho Admin văn phòng và ứng dụng tác nghiệp tại các sạp. Kiến trúc đích người dùng xác nhận ngày 04/12/2026:

| Thành phần | Công nghệ và trách nhiệm |
|---|---|
| Backend | **Laravel** — domain, hợp đồng phục vụ CRM/mobile, quyền, kho, tiền và công nợ |
| CRM | **Vue.js** — quản lý và thống kê tổng, lọc theo sạp; không có POS |
| Mobile | **Flutter** — nhân viên tác nghiệp tại sạp được phân công |

[Plan kiến trúc Laravel–Vue–Flutter](docs/architecture-laravel-vue-flutter.md) là căn cứ hiện hành. **KH đã chốt trả hàng ưu tiên cấn nợ, phần dư hoàn tiền mặt**; lưu đầy đủ lịch sử để CRM quản lý. [Quy tắc trả/hoàn](docs/crm-counter-returns.md) dùng nợ hiện tại của khách tại sạp bán gốc, không chỉ nợ của đơn trả. Nhân viên thao tác Flutter tại sạp theo quyền, CRM theo dõi/đối soát; đây là yêu cầu mới, chưa triển khai runtime.

Admin quản lý sạp, sản phẩm/NCC, nhân viên **mỗi người một sạp**, khách sỉ; xem thống kê sản phẩm/đơn/dòng tiền và lịch sử công nợ; nhập kho trực tiếp, cập nhật giá theo sản phẩm/lô và điều chỉnh tồn có lịch sử/ghi chú. Danh sách tồn gộp sản phẩm/sạp: hai lô 100 + 100 hiển thị **Tồn 200**. [Mỗi sạp có hàng riêng, không điều chuyển giữa sạp](docs/crm-independent-sites.md). [Phạm vi Admin](docs/crm-admin-scope.md) và [ma trận kênh](docs/crm-office-workflow.md) nêu chi tiết.

**Trạng thái source:** backend hiện trong `backend/` vẫn dùng Laravel/Livewire/Blade/Flux; chưa có Vue trong dependency CRM. Đợt này cập nhật tài liệu, chưa cài Vue, sửa UI hoặc chuyển runtime/database. Hướng sáng, tinh gọn, xanh trầm và các demo cũ là tham chiếu để rà soát thiết kế Vue; chưa nghiệm thu lại giao diện.

Lập và nghiệm thu CRM quản lý cùng backend/hợp đồng còn áp dụng trước, rồi triển khai Flutter. Chưa chọn SPA hay Inertia, phiên bản, UI kit hoặc cơ chế auth/deploy CRM; xem các bước **VUE-01–VUE-06** và điểm cần quyết định trong plan kiến trúc. Không tự tiếp tục B20 hoặc đợt Livewire đang dở từ số đếm cũ.

Tài liệu: [nghiệp vụ](PLAN_CRM_FLUTTER.md), [kỹ thuật](PLAN_KY_THUAT_CRM_FLUTTER.md), [đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), [plan giao diện Vue](PLAN_VIET_LAI_GIAO_DIEN_CRM.md), [prompt bàn giao](PROMPT_AI_CODING_CRM_FLUTTER.md), [tiến độ](docs/implementation-progress.md), [nghiệm thu](docs/acceptance.md).

B **210/278**, RW **13/46**, Flutter **0/68**, 149 dòng nghiệm thu và 18 mã rủi ro là baseline lịch sử được giữ nguyên. G-KHO/G-CRM và kết quả PHPUnit/Livewire/Dusk cũ chỉ chứng minh revision/phạm vi đã chạy; không chứng minh Vue hoặc nghiệp vụ mới đã hoàn tất. Overlay hiện hành trong bảng nghiệm thu có ưu tiên khi khác baseline.

## Chạy source legacy hiện có

Các hướng dẫn dưới đây phục vụ source đang tồn tại, không phải lệnh bootstrap Vue hoặc yêu cầu phục hồi POS/điều chuyển. Chỉ thực hiện khi công việc cần chạy ứng dụng; rà soát tài liệu không cần gọi database.

Để dựng trên máy khác, mở terminal tại thư mục gốc repository, chuẩn bị PHP 8.4, Composer, Node và MySQL 9.6.0 rồi chạy:

```sh
bash scripts/local-database.sh
cd backend
../scripts/php.sh "$(command -v composer)" install
npm ci
../scripts/php.sh artisan migrate
npm run build
../scripts/php.sh artisan serve --host=127.0.0.1 --port=8000
```

Mở [CRM local](http://127.0.0.1:8000/login). Script tạo instance MySQL riêng ở cổng 13306, database dev/test/browser và các file môi trường riêng trên máy; không dùng chung credential giữa các máy. Helper dùng Bash trên macOS/Linux/WSL. Nếu dùng MySQL được quản trị bên ngoài, tạo database/tài khoản riêng và cấu hình `.env` theo [database](docs/database.md) thay cho helper.

Để có tài khoản local, đặt `CRM_DEVELOPMENT_PASSWORD` với mật khẩu riêng tối thiểu12 ký tự trong `backend/.env` hoặc biến môi trường shell; không commit giá trị này. Chạy trong backend:

```sh
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan db:seed --class=DevelopmentSeeder
```

Seeder chỉ cho local/testing, tạo bốn điểm D01–D04 và username `manager`, `leader.1` đến `leader.4`, `staff.1` đến `staff.4`. Đăng nhập tại `/login` bằng **Tên đăng nhập + Mật khẩu**. Email liên hệ của tài khoản mẫu có dạng `<username>@marketcrm.test`. Mật khẩu ban đầu lấy từ biến môi trường; mỗi tài khoản nhân viên/trưởng điểm chỉ được phân công điểm tương ứng. Có danh mục DEMO để thử form, không seed tồn kho/ledger; các điểm vẫn NOT_READY. Chạy lại giữ dữ liệu danh mục, username và mật khẩu đã tồn tại, đồng thời đồng bộ bộ quyền/phân công mẫu. Chi tiết ở [vận hành](docs/operations.md).

Database đã có dữ liệu cần chạy `artisan migrate` hiện hành để bổ sung username. Migration cấp tên từ phần trước `@`, chuẩn hóa chữ thường và thêm đuôi `.2`, `.3` khi trùng. Dữ liệu tài khoản, mật khẩu và phân quyền được giữ nguyên. Quản trị viên có thể đặt/sửa tên đăng nhập trong `/crm/users`; tên tối đa 64 ký tự, bắt đầu bằng chữ hoặc số và dùng các ký tự `a-z`, `0-9`, `.`, `_`, `-`.

Luồng/menu/API legacy hiện có có thể còn POS, trả/hoàn hoặc điều chuyển ngoài phạm vi đích; không dùng chúng làm yêu cầu xây Vue. Header chọn sạp chung đã được loại khỏi thiết kế; CRM đích xem tổng và lọc từng trang. Khi triển khai chuyển tiếp, phải kiểm/chặn writer ngoài phạm vi tại Laravel và bảo toàn dữ liệu lịch sử. [OpenAPI hiện có](docs/openapi.yaml) và [API handoff](docs/api-handoff.md) là baseline cần phân loại lại; API mobile yêu cầu token gắn AuthDevice, không thay bằng cookie CRM. Auth/contract dành cho Vue sẽ được quyết định và kiểm riêng.

Nếu muốn nạp tồn DEMO trên database local đã chạy DevelopmentSeeder, chạy riêng `../scripts/php.sh artisan db:seed --class=DevelopmentOpeningSeeder` trong backend. Seeder gọi SaveOpeningBalance/PostOpeningBalance cho bốn điểm, có tồn0, SELLABLE/HOLD và lô dùng chung; không sửa trực tiếp số dư. Điểm đã READY được giữ nguyên; chứng từ nháp hiện có cần xem lại qua CRM. Đây là lựa chọn tạo dữ liệu thử, không dùng cho số dư thật.

Source legacy có scheduler/outbox theo [vận hành](docs/operations.md); mô tả sự kiện điều chuyển/trả-hoàn cũ chỉ là lịch sử. Phải rà soát sự kiện, quyền nguồn và đường dẫn thông báo theo phạm vi mới trước rollout Vue. Push native thuộc đợt Flutter; không lấy gateway fake làm bằng chứng push thiết bị.

[Hướng dẫn vận hành](docs/operations.md) ghi đầy đủ phiên bản/cách chọn PHP, cấu hình môi trường, chạy worker/scheduler và lệnh PHPUnit/Dusk. Các lệnh và đường dẫn trong README tính từ repository hiện tại, không phụ thuộc nơi clone dự án.

[Backup database](backups/database/README.md) lưu bản SQL đầy đủ của database dev cùng checksum, thông tin snapshot và hướng dẫn khôi phục. Snapshot đã được thử restore riêng và đối soát kho; không thay nghiệm thu production.

Hợp đồng tích hợp app và môi trường thử xem [API handoff](docs/api-handoff.md); login và `/me` cấp `offline_read_until` có giới hạn từ server. Trạng thái cổng CRM lấy ở bảng tiến độ.
