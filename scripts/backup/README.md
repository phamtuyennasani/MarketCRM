# Diễn tập backup/restore core/full

Công cụ này sao lưu SQL, ảnh private được DB tham chiếu, source đang chạy và khóa mã hóa; phục hồi vào schema/tài khoản/thư mục biệt lập. Kết quả nghiệm thu chỉ được đánh dấu sau khi diễn tập thực tế đạt. File cấu hình mẫu và JSON schemas không phải bằng chứng đã phục hồi thành công.

## Cấu hình private

Copy [config.example.json](config.example.json) vào thư mục private bị Git ignore, chẳng hạn `.runtime/b12/config.json`, rồi thay bằng đường dẫn/binary/account thực tế. Không nhập password hoặc APP_KEY trên argv. Cấu hình trỏ đến hai file env private riêng; schema đích phải rỗng, account chỉ được phép trên đúng schema đích. Dev và các DB Core/CC/browser hiện có bị từ chối làm đích restore.

Các thư mục SQL/files, work, keys, evidence, ảnh nguồn và ảnh đích phải tồn tại, private và không chồng lên nhau. Trong checkout chỉ dùng `.runtime/`; không dùng `backend/public`, `storage:link` hoặc thư mục đồng bộ công khai. Chương trình kiểm owner/ACL và reparse point/symlink trước khi ghi. Không commit config thật, key bundle, SQL, log riêng hoặc fixture manifest chứa dữ liệu/tokens.

Env đích giữ đúng `APP_KEY`, thứ tự `APP_PREVIOUS_KEYS` và cipher nguồn. Ngoài DB identity khớp config, cần:

```dotenv
APP_ENV=testing
APP_URL=http://127.0.0.1:8002
MAIL_MAILER=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
SESSION_DRIVER=array
CACHE_STORE=array
PUSH_GATEWAY=disabled
```

Đặt `APP_CONFIG_CACHE`, `APP_SERVICES_CACHE`, `APP_PACKAGES_CACHE`, `APP_EVENTS_CACHE`, `APP_ROUTES_CACHE` và `LARAVEL_STORAGE_PATH` vào các đường dẫn private dưới thư mục chứa env đích, ngoài `backend/`. DB/cache/log/storage nguồn và đích phải riêng. Verifier chỉ chạy loopback, không phát push ra ngoài.

`services.state_file` là trạng thái tiến trình do adapter quản lý: đúng owner UUID, schema, private storage, argv/cwd/PID và creation identity. Adapter phải đóng tiếp nhận, drain upload/worker/scheduler rồi mới snapshot, và phục hồi đúng trạng thái trước đó trong `finally`. Trường hợp fixture đóng hoàn toàn được dùng danh sách process rỗng; không dùng file trạng thái giả để tuyên bố ứng dụng đang chạy đã dừng. Lệnh `artisan down` đơn lẻ chưa chứng minh worker/upload đã dừng.

## Chạy

Chọn PHP8.4 bằng `CRM_PHP_BINARY` khi dùng wrapper. Ví dụ chạy trực tiếp từ repository, mọi tham số đường dẫn là một argv riêng:

```text
rtk proxy .runtime/php84/php.exe scripts/backup-restore-check.php preflight --config PRIVATE_CONFIG
rtk proxy .runtime/php84/php.exe scripts/backup-restore-check.php backup --config PRIVATE_CONFIG
rtk proxy .runtime/php84/php.exe scripts/backup-restore-check.php restore-check --config PRIVATE_CONFIG --backup-id BACKUP_UUID
rtk proxy .runtime/php84/php.exe scripts/backup-restore-check.php verify --config PRIVATE_CONFIG --backup-id BACKUP_UUID
```

`preflight` chỉ đọc. `backup` publish thư mục READY sau khi copy/hash hoàn tất và nguồn được resume; key bundle nằm riêng. `restore-check` đối chiếu canonical toàn bộ DB/files/constraints trước các bước recovery, rồi kiểm chứng từ, ảnh, ACL, crypto, export và worker/scheduler/outbox. `verify` không import/reset/migrate và đối chiếu bản đã phục hồi với canonical sau recovery đã lưu.

Khi import hoặc verifier thất bại, giữ lại artifact và evidence để chẩn đoán. Retry cleanup chỉ được phép khi config bật `allow_reset_owned_target`, truyền `--retry-owned-target` rõ ràng, và marker khớp cùng backup UUID/server/schema/account. Không tự reset đích bất kỳ hoặc chạy `migrate:fresh` trên dev. Không tạo khóa APP_KEY mới khi restore.

## Đọc kết quả

Stdout là JSON đã loại credential/payload; các file evidence chi tiết ở private evidence/work root. Chỉ `status=PASS`, exit0 và đủ check bắt buộc mới được tính đạt; `NOT_RUN`, suite rỗng hoặc thiếu fixture không phải PASS. DB source/target, mốc thời gian UTC, số bảng/hàng/tệp, checksums, thời lượng backup/restore và cửa sổ dừng được ghi để đối chiếu. Các con số thời gian đo local không tự trở thành cam kết RPO/RTO production.

Schema v1 dùng JSON Schema Draft2020-12: [config](schema/config.schema.json), [manifest](schema/manifest.schema.json), [secrets](schema/secrets.schema.json). PHP thực thi tập keyword được công bố của các schema này và các guard runtime bổ sung; đây không phải validator JSON Schema tổng quát. Schema cần thay đổi đồng bộ với parser và bằng chứng khi format thay đổi.

Xem [hợp đồng B12](../../docs/b12-backup-contract.md) cho ma trận BR01–BR13, giới hạn adapter và yêu cầu chứng minh. Chưa dùng công cụ này làm cam kết backup/PITR production trước nghiệm thu và runbook vận hành.

## Full và native restore hiện hành

Hướng dẫn đầy đủ: [backup-restore-cli](../../docs/backup-restore-cli.md). Profile core giữ descriptor/kiểm chứng B12; full đòi descriptor B19 riêng bao gồm warehouse B12 và financial proof. Private fixture mới có entry points `scripts/backup/core-fixture.php` và `full-fixture.php --config ABSOLUTE_PRIVATE_CONFIG`; cả hai từ chối schema đã có dữ liệu và không có thao tác reset dev.

Cả hai profile dùng native two-pass restore, giữ raw dump bất biến và FK checks bật xuyên suốt, thêm lại FK native rồi exact CHECK metadata. Restore/verify serialize bằng lease server/schema. Retry có marker cùng run mới được dọn đích bằng DROP các FK thuộc schema rồi DROP bảng; không tắt FK hoặc sửa lịch sử tài chính. Strict source hash vẫn bắt buộc, kể cả docs/tests: dùng matching release checkout cho bundle đã chụp.

Bằng chứng local đã chạy cả core/full trên backend checkpoint cuối: [B19 backup/restore](../../docs/evidence/B19-backup-restore-20261203.md). Evidence ghi rõ release fingerprint, native constraints, replay/ACL/crypto/CSV, pending reservations và worker/scheduler thực; không suy thời gian local thành RTO production.
