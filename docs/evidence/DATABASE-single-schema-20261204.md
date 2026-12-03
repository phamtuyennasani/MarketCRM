# Một schema database duy nhất — 04/12/2026

Theo yêu cầu bỏ phân chia core/full và tạm dừng CI/CD tự động. Thay đổi dựa trên `d47ce846c126abae3a9b2934c074920c1c646ffb`, nhánh main. Các file môi trường/config người dùng đang xóa được giữ nguyên và không đưa vào commit này.

## Code và cấu hình

- Bỏ `CRM_SCHEMA_PROFILE` và `crm.schema_profile`. Provider luôn nạp cả migration nền/kho và tài chính: tổng29 migration,118 bảng. Hai thư mục migration giữ nguyên để bảo toàn lịch sử; không có migration đã áp dụng nào bị sửa.
- Service thật luôn được bind; route API/CRM, menu, trường dữ liệu và notification tài chính luôn đăng ký. Bỏ guard `assertFull` cùng các dependency chỉ phục vụ guard đó.
- Đổi tên các service Full/Null hiện hành thành tên nghiệp vụ. Adapter cho schema kho cũ chỉ còn trong `tests/Support/Legacy` để kiểm chứng nâng cấp lịch sử, không được bind trong ứng dụng. STOCK_ONLY là mode ca lịch sử, không phải phiên bản database.
- `CRM_PAYMENTS_ENABLED` mặc định true, vẫn cho phép tạm dừng các lệnh ghi tiền theo quy tắc hiện có. Quyền, khóa giao dịch, epoch, chứng từ mở sổ và bảo vệ dữ liệu cũ giữ nguyên.
- Công cụ backup chỉ có entry point `scripts/backup/fixture.php`, config không cần profile. Tag `full` trong format bundle v1 là metadata tương thích cố định; không còn chọn core. Bộ proof theo kind giữ kiểm chứng kho và tài chính, strict source hash/native FK/ownership không bị hạ.
- Test workers/cache schema dùng danh tính database vật lý và generation DDL. Hợp đồng OpenAPI bỏ annotation chia schema, kiểm một tập207 API; bootstrap chặn kết nối DB.

## CI/CD

Workflow duy nhất chỉ nhận `workflow_dispatch`, không còn trigger push/pull_request. Một job backend và một job browser, không còn matrix core/full. Browser runner mặc định chạy toàn bộ Dusk; backend chạy cả kho và payments. Guard owner của container khớp nhãn backend/browser; PHP kiểm major/minor8.4 theo composer requirement.

Đã kiểm YAML, Bash syntax và6 trường hợp guard bằng Docker giả (8 checks tổng): owner backend/browser hợp lệ, từ chối nhãn schema cũ, owner khác, image khác và container ID sai. Không có thao tác Docker thật hoặc trigger CI thủ công. Commit tạm dừng đầu tiên `d47ce84` đã push và không có run tự động trên GitHub; CI lỗi lịch sử giữ nguyên.

## Database nguồn và backup

`marketcrm_dev` tại FlyEnv localhost:3306/MySQL9.6.0, nativeFKON/FKchecks1:118 bảng,304 dòng,29 migration. Canonical trước/sau sửa code và sau các lệnh chỉ đọc giống nhau: `570dfe2d644f167f3a3276823a5105fc787a6c10c67374b1762faeecea349794`. Không reset/seed hoặc thêm chứng từ, số dư, quyền hay migration trên nguồn trong đợt này.

`crm:check-database` và năm reconcile inventory/receivables/settlement-corrections/refunds/cash đều exit0.446 FK và206 CHECK đã kiểm:0 orphan,0 vi phạm. Runtime không còn selector schema. Dữ liệu tiền/công nợ cũ và tài khoản được bảo toàn.

Fingerprint dữ liệu phiên khách đã đổi so với snapshot của mốc trước, nên cập nhật backup một lần:

- [SQL](https://github.com/phamtuyennasani/MarketCRM/blob/ad42d11cf0834b91174b07274fb026df06423e89/backups/database/marketcrm_dev-20261203T174125Z.sql) / [manifest](https://github.com/phamtuyennasani/MarketCRM/blob/ad42d11cf0834b91174b07274fb026df06423e89/backups/database/marketcrm_dev-20261203T174125Z.manifest.json),486296 bytes, SHA256 `beb08220f6f308e2c8baa0282c8aeedfefa0881fe8d1ceb505fc504e96c915a4`.
- Native two-pass restore vào database trống riêng; raw SQL bất biến,FKchecks1, grouped FK và exact CHECK. Toàn bộ canonical/schema/data/constraints/objects khớp nguồn,446FK/206CHECK đạt, SQL scope1104statements PASS.
- Nguồn sau đối soát khớp backup. Đích xác minh và credential tạm đã dọn. Chỉ sau PASS mới xóa bộ16:59:40 cũ; lịch sử còn tại [commit d197ed4](https://github.com/phamtuyennasani/MarketCRM/tree/d197ed42c9eb663642d8ca46176e4e09e385bc97/backups/database).

## Kiểm tra code hiện hành

PHP8.4.28/MySQL9.6.0 nativeFKON. PHPUnit dùng database/user allowlist và storage/cache riêng trên ổ C; tài khoản test bị từ chối SELECT dữ liệu dev. Không tạo lại `.env.testing` hoặc `.env.browser` người dùng đã xóa. Các suite song song có database/account/storage khác nhau. Toàn bộ database/user/env credential test tạm đã dọn sau kiểm tra.

| Kiểm tra | Kết quả |
|---|---|
| Unit |1039 test /3928 assertions,0 lỗi/fail/skip |
| PHPStan level7 |0 lỗi |
| Pint |PASS |
| PHP lint các file thay đổi |225 file,0 lỗi |
| Build CRM assets |PASS |
| OpenAPI |207/207 API;181 paths,596 schemas,5918 references; DB access bị chặn |

Hồi quy liên quan hoàn tất, không lỗi/fail/skip:

| Lượt MySQL | Test / assertions | Phạm vi |
|---|---:|---|
| Focused |93 / 1154 | Schema chung, bindings, ca kho cũ, nợ đầu/provenance/ACL, UI checkout/sửa phiếu/hoàn tiền/chốt quỹ/báo cáo, notification và nâng lịch sử hai điểm |
| Races |42 / 1517 | Tranh chấp mở/cấp quỹ, checkout/công nợ, sửa phiếu và hoàn tiền qua worker MySQL thật |

Xem [metadata kiểm tra](assets/DATABASE-single-schema-20261204-checks.json) và [inventory từng test](assets/DATABASE-single-schema-20261204-tests.json). Test nâng lịch sử hai điểm dựng dữ liệu kho cũ ở subprocess chỉ dành cho fixture, rồi nâng đủ schema và kiểm nguyên dữ liệu/chứng từ/replay. Windows cho phép900giây cho child native-FK DDL; Linux vẫn120giây, giữ nguyên mọi assertion.

Các lượt broad ban đầu được dừng để tránh lặp dựng toàn bộ schema cho từng ca DDL không liên quan: feature151 test đã hoàn tất PASS và concurrency1 PASS trước khi dừng; targeted trùng dừng trước test đầu. Đây là các lượt INCOMPLETE, không tính là suite PASS và không cộng vào kết quả focused/races. Không chạy lại Dusk native hoặc CI remote trong hạng mục này; kết quả lịch sử không được gán sang source mới.

Checklist vẫn210/278: CRM210/210 local từ nghiệm thu B19, Flutter0/68. Việc thống nhất schema không tự hoàn thành app hoặc biến CI lịch sử thành PASS.
