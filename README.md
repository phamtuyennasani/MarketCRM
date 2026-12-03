# MarketCRM

CRM web và API cho 4 điểm bán trong chợ đầu mối, triển khai bằng Laravel 13, Livewire 4 và MySQL 9.6.0/InnoDB. Source backend nằm trong `backend/`; các chức năng nghiệp vụ được triển khai theo checklist và bằng chứng ở `docs/`.

**Thứ tự triển khai: hoàn thiện toàn bộ CRM/backend/API trước, nghiệm thu G-CRM, rồi mới bắt đầu app Flutter.** CRM dùng Laravel/Livewire và MySQL 9.6.0/InnoDB, gồm cả kho/bán và tiền/công nợ.

- Nhập theo lô, FIFO, điều chuyển, trả/đảo, kiểm kê và giá bổ sung.
- Thu/sửa phiếu, công nợ, hoàn tiền, chốt quỹ và bàn giao.
- Báo cáo theo điểm/toàn hệ thống và hộp thư theo quyền.
- App ở đợt sau hỗ trợ Android, iPhone, iPad, offline và push FCM/APNs.

[Plan nghiệp vụ](PLAN_CRM_FLUTTER.md) và [checklist kỹ thuật](PLAN_KY_THUAT_CRM_FLUTTER.md) gồm **25 bước, 278 checkbox** có đầu vào, vị trí code, lệnh kiểm tra và điều kiện hoàn tất.

[Đặc tả CRM Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md) chỉ rõ cách khởi tạo Laravel 13/Livewire 4/MySQL, cấu hình môi trường, tổ chức action/API/Livewire, từng màn hình với trường nhập/nút/quyền/trạng thái và kiểm thử PHPUnit/Livewire/Dusk. Đây là tài liệu bắt buộc khi giao AI coding triển khai B01–B19; có 12 luồng browser và hướng dẫn CI.

| Đợt | Phạm vi |
|---|---|
| B01–B19 | CRM/backend/API, đủ kho và tiền, đạt G-KHO rồi G-CRM |
| B20–B25 | Chỉ sau G-CRM: tạo Flutter/CI mobile, nghiệp vụ, offline/iPad, push và nghiệm thu G-APP |

Dùng [prompt giao việc cho AI coding](PROMPT_AI_CODING_CRM_FLUTTER.md), theo dõi [tiến độ](docs/implementation-progress.md) và [149 mã nghiệm thu](docs/acceptance.md). Bảng nghiệm thu tách CRM/API và Flutter, nên nghiệm thu CRM không phụ thuộc app chưa xây.

**Checkpoint 03/12/2026:** B01–B19 hoàn tất local; **G-KHO và G-CRM DAT**. Checklist **210/278**, CRM **210/210**. [Nghiệm thu B19](docs/evidence/B19-crm-acceptance-20261203.md): core2.006/full2.772 ID và browser46/46 PASS; upgrade hai điểm, restore core/full, OpenAPI0.19.0, API handoff và runbook đã kiểm. Bằng chứng này thuộc checkpoint trước khi thống nhất schema; Flutter **0/68**, G-APP chưa đạt. Điểm tiếp tục **B20.01**. [Tiến độ](docs/implementation-progress.md).

**Cấu hình hiện hành 04/12/2026:** một schema 118 bảng / 29 migration, không có lựa chọn core/full; thu chi/công nợ cùng các module kho luôn được cài. `CRM_PAYMENTS_ENABLED` mặc định true và chỉ là công tắc vận hành. CI/CD tự động tạm tắt; workflow chỉ chạy thủ công. Xem [biên bản thống nhất schema](docs/evidence/DATABASE-single-schema-20261204.md).

Backend hiện có đăng nhập web/API gắn thiết bị, quản trị điểm/người dùng/vai trò, phân quyền theo điểm, CRUD danh mục và ảnh sản phẩm private, hộp thư/tùy chọn thông báo cùng outbox/gateway kiểm thử. Đã có kỳ/ca, lưu nháp và chốt tồn đầu, tồn theo lô/lịch sử kho, tra tồn toàn chợ giới hạn dữ liệu và lệnh đối soát sổ–số dư. Mua hàng có phiếu dự kiến, gửi/đóng thiếu/hủy/sao chép, thực nhận từng đợt, ảnh chứng từ private và tạo lô theo lượng cân thực tế. Bán hàng STOCK_ONLY có nháp biểu mẫu, chọn/tạo nhanh khách, xem phân bổ FIFO và tiền nhóm từ máy chủ rồi xác nhận xuất bán; đơn đã chốt chỉ đọc. Kho có tạm giữ/giải tỏa, ghi hao hụt và kiểm kê theo lô/tình trạng; lưu số cân → gửi duyệt → duyệt → xác nhận chốt ca, kèm biên bản cố định và ảnh private. CRM giữ nội dung/mã yêu cầu và tra kết quả khi mất phản hồi ở mua/bán/kho. Nền decimal, command runner/audit/idempotency và kiểm thử MySQL đồng thời đã có. Điều chuyển có nháp, xuất sang TRANSIT, nhận từng đợt theo số cân và SELLABLE/HOLD, biên bản kiểm xong, chênh thiếu/thừa và hao hụt vận chuyển riêng. Nghiệp vụ tiền và báo cáo luôn được nạp trên schema chung; chuyển sổ và mở ca công khai đã hoàn tất tại B19. Push native thuộc B24. Tiến độ và kết quả nghiệm thu lấy từ [bảng tiến độ](docs/implementation-progress.md).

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

Sau đăng nhập, CRM mặc định xem tổng các sạp được cấp quyền, với bộ lọc Sạp tại từng màn. Header chọn sạp thao tác cho các lệnh ghi. Các trang danh mục, quản trị và hộp thư hiển thị theo quyền. Phần kho có `/crm/periods`, `/crm/shifts`, `/crm/opening-balances`, `/crm/stock` và `/crm/stock/market`; mọi menu/action kiểm quyền hiện tại. Tạo tồn đầu kể cả tồn0, kiểm số cân rồi xác nhận ghi sổ để chuyển điểm sang sẵn sàng; sau đó mới mở ca trong kỳ ACTIVE. Mua hàng tại `/crm/purchase-plans`, lịch sử thực nhận tại `/crm/goods-receipts`. Bán tại `/crm/sales/create`: nhập kg/giá, xem lô FIFO và xác nhận; lịch sử đơn tại `/crm/sales`. Ví dụ lô cũ 8 kg/lô mới 30 kg, bán 12 kg giá 15000đ/kg sẽ lấy 8+4 kg trong một đơn 180000đ. Nếu tồn thay đổi, phải xem lại phân bổ; phản hồi chưa rõ thì tra kết quả hoặc thử lại cùng yêu cầu. Kiểm kê/chốt kho tại `/crm/stock-counts`; hao hụt tại `/crm/waste`, tạm giữ/giải tỏa tại `/crm/stock/condition-changes`. Số cân bỏ trống khác số0; duyệt chưa đổi tồn, chỉ chốt ca ghi hao hụt mới và chênh lệch. Từ đơn gốc có thể đảo toàn bộ hàng chưa giao trong ca bán gốc, nhận trả vào ca hiện tại tại điểm bán gốc hoặc điều chỉnh giá phần còn lại. Lịch sử tại `/crm/returns` và `/crm/sale-corrections`; chứng từ gốc giữ nguyên. Phiếu nhận trả ghi nhận hàng, phần tài chính vẫn chờ xử lý. Điều chuyển tại `/crm/transfers`, chênh lệch tại `/crm/transfer-discrepancies`: nguồn xuất giảm kho nguồn và tăng TRANSIT; đích xác nhận lần cân mới tăng kho đích, giữ lô/FIFO. Phần thừa chưa xác minh phải giữ riêng; kiểm xong thiếu chưa tự ghi hao hụt. [OpenAPI hiện hành](docs/openapi.yaml) phiên bản 0.19.0 mô tả 207 thao tác trên schema chung, gồm chuyển sổ/nợ đầu, mở ca/quỹ, thu/sửa phiếu, hoàn tiền, chốt/bàn giao và báo cáo; API được bảo vệ yêu cầu bearer token gắn AuthDevice, không dùng phiên cookie CRM thay cho thiết bị.

Nếu muốn nạp tồn DEMO trên database local đã chạy DevelopmentSeeder, chạy riêng `../scripts/php.sh artisan db:seed --class=DevelopmentOpeningSeeder` trong backend. Seeder gọi SaveOpeningBalance/PostOpeningBalance cho bốn điểm, có tồn0, SELLABLE/HOLD và lô dùng chung; không sửa trực tiếp số dư. Điểm đã READY được giữ nguyên; chứng từ nháp hiện có cần xem lại qua CRM. Đây là lựa chọn tạo dữ liệu thử, không dùng cho số dư thật.

Thông báo dùng scheduler mỗi phút: chạy `../scripts/php.sh artisan schedule:work` ở terminal riêng hoặc cấu hình `schedule:run` theo [vận hành](docs/operations.md). Gửi dự kiến, nhận lệch, hoàn tất phiếu và các bước gửi/duyệt/trả kiểm kê/đóng ca và xuất/nhận/khai báo lệch điều chuyển ghi outbox cùng transaction; inbox kiểm lại quyền nguồn. Gateway production hiện bị vô hiệu; fixture dùng gateway fake trong test. Push FCM/APNs thật triển khai ở B24.

[Hướng dẫn vận hành](docs/operations.md) ghi đầy đủ phiên bản/cách chọn PHP, cấu hình môi trường, chạy worker/scheduler và lệnh PHPUnit/Dusk. Các lệnh và đường dẫn trong README tính từ repository hiện tại, không phụ thuộc nơi clone dự án.

[Backup database](backups/database/README.md) lưu bản SQL đầy đủ của database dev cùng checksum, thông tin snapshot và hướng dẫn khôi phục. Snapshot đã được thử restore riêng và đối soát kho; không thay nghiệm thu production.

Hợp đồng tích hợp app và môi trường thử xem [API handoff](docs/api-handoff.md); login và `/me` cấp `offline_read_until` có giới hạn từ server. Trạng thái cổng CRM lấy ở bảng tiến độ.
