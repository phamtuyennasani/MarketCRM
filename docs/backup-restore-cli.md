# Công cụ backup/restore B12

Mã nguồn CLI và guard đã có; diễn tập DB/ảnh/API/recovery hoàn chỉnh vẫn cần chạy trên cặp schema B12 riêng. Tài liệu này không xác nhận G-KHO hay khả năng cutover production. Hợp đồng nghiệm thu là [b12-backup-contract](b12-backup-contract.md).

## Cách chạy

Tạo cấu hình private từ [config.example.json](../scripts/backup/config.example.json), đặt file thật và mọi artifact trong thư mục bị ignore hoặc thư mục private ngoài checkout. Không đặt credential/key vào argv. Dùng PHP8.4 có `pdo_mysql`, `zip`, cùng client MySQL9.6.0.

Server nguồn và đích phải bật `innodb_native_foreign_keys=ON`; CLI đọc biến GLOBAL thực và yêu cầu session `FOREIGN_KEY_CHECKS=1` trước backup/import/copy. Không tự SET GLOBAL hoặc restart server. Manifest lưu `source.innodb_native_foreign_keys=true` để ghi rõ chế độ đã dùng. Chỉ nhánh dọn đích có marker đúng run mới được tạm tắt kiểm FK trên chính session đó; native mode vẫn bắt buộc ON, finally bật FK lại và kiểm danh tính lần nữa.

```text
rtk proxy PHP_BINARY scripts/backup-restore-check.php preflight --config PRIVATE_JSON
rtk proxy PHP_BINARY scripts/backup-restore-check.php backup --config PRIVATE_JSON
rtk proxy PHP_BINARY scripts/backup-restore-check.php restore-check --config PRIVATE_JSON --backup-id UUID
rtk proxy PHP_BINARY scripts/backup-restore-check.php verify --config PRIVATE_JSON --backup-id UUID
```

`scripts/backup-restore-check.ps1` và `.sh` truyền nguyên từng argv. Đặt `CRM_PHP_BINARY` cho wrapper; khi gọi PHP trực tiếp dùng chính binary đã khai trong config. Chỉ `restore-check` nhận thêm `--retry-owned-target`; cờ này vẫn đòi `guards.allow_reset_owned_target=true` và marker đúng backup/schema/server/account trước khi dọn đích. Không có `--force`.

Các schema config/manifest/secrets trong `scripts/backup/schema/` được kiểm ngay trước hydrate. Validator hỗ trợ các assertion được những schema này sử dụng, từ chối assertion chưa hỗ trợ, giữ khác biệt `{}` và `[]`. Đây là validator nội bộ cho schema đã version hóa, không quảng bá là bộ thực thi toàn bộ JSON Schema.

## Chuẩn bị private runtime

Mọi root trong `paths` và hai private storage root phải tồn tại, tách nhau, có quyền private. Nếu nằm trong checkout thì phải dưới `.runtime/`. Linux dùng owner-only; Windows dùng `scripts/backup/private-acl.ps1 -LiteralPath PATH -Mode Apply`, sau đó công cụ tự kiểm ACL và reparse point. Không follow symlink/junction hoặc archive path tuyệt đối/`..`/UNC. Không đổi ACL của toàn repo hoặc ổ đĩa.

Private env nguồn/đích phải khớp chính xác host/port/schema/account trong config. Đích chỉ được cấp quyền trên schema riêng; công cụ đọc `CURRENT_USER()` và grants thực, thử từ chối đọc các schema bảo vệ. Không import bằng root. Các schema dev, test, browser, CC và hệ thống luôn bị cấm làm đích.

Env đích cần `APP_ENV=testing`, `APP_URL` loopback trùng config, `MAIL_MAILER=log`, `FILESYSTEM_DISK=local`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=array`, `CACHE_STORE=array`, `PUSH_GATEWAY=disabled`. `APP_CONFIG_CACHE`, `APP_SERVICES_CACHE`, `APP_PACKAGES_CACHE`, `APP_EVENTS_CACHE`, `APP_ROUTES_CACHE`, `LARAVEL_STORAGE_PATH` phải đặt rõ dưới thư mục env private, ngoài backend. Adapter bootstrap còn ép private disk và gateway disabled.

Giữ nguyên `APP_KEY`, thứ tự và chuỗi `APP_PREVIOUS_KEYS` từ nguồn. Restore không sinh khóa, không ghi đè env nguồn hoặc tự chép toàn env nguồn. Khóa sai/thiếu phải thất bại ở giải mã/hash và negative wrong-key check. Key bundle nằm riêng khỏi SQL/bundle thường.

## Quiesce và giới hạn adapter

`owned_local_processes` đọc state JSON private với các trường:

```text
format_version: 1
owner_id: UUIDv4
source_database: exact source schema
source_private_storage_root: canonical source private root
controller_argv: [absolute PHP, reviewed scripts/backup/controller.php, ...]
processes: [{role:web|worker|scheduler, pid:int|null, argv:[...], cwd:absolute,
             creation_token:string|null, running:boolean}]
admission_closed: boolean
```

Controller được gọi bằng argv thêm `--action quiesce|resume --timeout N`, trả JSON `{status:PASS,owner_id:...}`. Nó phải chặn admission, drain rồi dừng các process do nó sở hữu, ghi state; khi resume chỉ bật lại các role vốn chạy trước đó. CLI kiểm creation identity thực của PID, kiểm PID cũ đã thoát, kiểm state và argv/cwd lúc khôi phục. Không kill theo tên chung hoặc thay MySQL FlyEnv.

Repository cung cấp protocol/guard, chưa cung cấp adapter service manager production. Một fixture cố ý không chạy service dùng `processes=[]`, `controller_argv=[]`, `admission_closed=true`; trường hợp này chỉ hợp lệ khi `source.purpose=isolated_fixture`, không phải bằng chứng restart service production. Verifier local riêng chứng minh hai worker đích và scheduler sau restore.

Trong cửa sổ dừng, một kết nối riêng giữ READ lock tất cả bảng của schema nguồn để chặn writer/DDL. Snapshot RR READ ONLY, dump và copy ảnh dùng kết nối khác; không mở transaction trên kết nối giữ lock. Nếu unlock mất kết nối, công cụ vẫn thử resume controller, kiểm trạng thái gốc rồi trả lỗi thay vì nuốt lỗi. Lỗi dump/copy giữ staging, không công bố READY.

## Bundle và phục hồi

Bundle READY có SQL nguyên byte, mọi file mà attachment row tham chiếu, `source.zip`, manifest và checksum completion ghi cuối. Key bundle publish riêng và liên kết cùng backup UUID. Copy gồm ảnh đã bind lẫn chưa bind; thiếu file/size/hash hoặc thiếu một trong sáu purpose bắt buộc thì dừng. Extra files được đếm; cache CSV không phải nguồn chuẩn.

`source.zip` có cả source tracked/untracked và lockfile. Loại `.env`, `.runtime`, storage/vendor/node_modules/backups/keys và SQL; không chỉ dựa vào HEAD cũ. Có inventory fingerprint theo byte từng file; source đổi trong lúc chụp hoặc checkout đích khác artifact thì từ chối trước import.

SQL scope scanner đọc theo stream, phân biệt quoted row bytes với lệnh, kiểm executable comments; từ chối server/account/client command và cross-schema reference. Client chạy bằng argv, binary stdin, private cnf tạm. Dùng `--defaults-file` và `--no-login-paths` để cấu hình đăng nhập cá nhân không thay tài khoản đã guard; không ghép shell hoặc pipe SQL qua PowerShell. Xóa cnf trong finally.

Canonical v1 giữ thứ tự cột, null khác chuỗi/binary, base64 byte của từng cell; sort row digest rồi SHA256. Schema hash gồm metadata cột và `SHOW CREATE TABLE`; tập index/FK/UNIQUE/CHECK và ENFORCED được so riêng. Bảng khác InnoDB bị từ chối. View/trigger/routine/event khác rỗng hiện trả thiếu điều kiện: phải có adapter DEFINER được review, không sửa dump hoặc nâng quyền ngầm.

Restore mặc định chỉ vào DB/storage rỗng. Sau import/copy, so canonical DB, FK orphan/CHECK, ảnh và crypto trước khi gọi verifier application. Sau application PASS mới chạy recovery; baseline sau recovery và proof hash được lưu trong marker VERIFIED. `verify` so lại baseline đó, checksum bundle/ảnh/key và proof, không import/reset/migrate/recovery lại. Đích lỗi được giữ biệt lập với marker/log private, không xóa pending jobs/outbox/request history.

CLI chỉ trả JSON metadata/check ID/counters/evidence filename; log/raw subprocess output luôn private. Exit0 chỉ cho các check bắt buộc của mode đã đủ PASS; lỗi cấu hình2, dump/copy/key IO3, restore4, integrity/ACL/crypto5, service6, thiếu proof7. RPO/RTO/retention/PITR và service manager production vẫn cần vận hành chốt, không suy từ thời gian local.
