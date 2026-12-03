# B12 — hợp đồng backup và kiểm tra restore

**Trạng thái: DANG_TRIEN_KHAI.** Thiết kế ngày02/12/2026, cập nhật03/12: đang có thư viện backup, schema JSON/mẫu cấu hình và fixture/verifier; script và kiểm tra đang được hoàn thiện. Chưa chạy diễn tập đầy đủ theo hợp đồng này, chưa chứng nhận backup/restore. Không đóng B12.06, K1/K2 hoặc G-KHO từ tài liệu thiết kế. Xem [checkpoint thực chạy](evidence/B12-backup-restore-20261203.md) và [cách dùng/schema](../scripts/backup/README.md).

Nguồn yêu cầu: [B12, mục 8 và mục 9 của plan kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md), [nghiệp vụ mục 18/21](../PLAN_CRM_FLUTTER.md), [vận hành hiện tại](operations.md). B12 còn yêu cầu toàn bộ nghiệm thu CRM/API, browser hai điểm, quyền, concurrency và đối chiếu; tài liệu này chi tiết phần phục hồi, không thu hẹp B12 thành thử lỗi DDL.

## 1. Phạm vi đã có và phần còn thiếu

| Thực tế source/tài liệu | Hợp đồng B12 cần bổ sung |
|---|---|
| Có snapshot SQL và manifest trong `backups/database/`; bản cũ không chứa APP_KEY hoặc ảnh, attachments bằng 0 | Backup mới có DB + mọi ảnh private được DB tham chiếu + key bundle có thể giải mã; fixture không được rỗng ở các phần cần chứng minh |
| Có bằng chứng restore MySQL và recovery DDL riêng B10/B11 | Giữ bằng chứng đó đúng phạm vi; diễn tập đọc chứng từ/ảnh, ACL, worker/scheduler/outbox là phần bổ sung |
| `scripts/backup-restore-check.sh` và `.ps1` chưa tồn tại lúc khảo sát | Viết một lõi PHP và hai wrapper mỏng, cùng cấu hình/guard/exit code |
| Private disk local: `backend/storage/app/private`, không public serve | Sao lưu theo manifest ảnh, giữ private, không dùng storage:link |
| `config/app.php` có APP_KEY và APP_PREVIOUS_KEYS; `PushInstallation.fid` dùng encrypted cast | Giữ nguyên chuỗi khóa hiện tại/các khóa cũ và cipher; không key:generate khi restore |
| `report_exports.csv_content` và checksum là artifact chuẩn trong DB | Bao gồm trong dump; `private/reports/{id}.csv` là cache, có thể bỏ rồi kiểm tạo lại đúng checksum |
| Có lệnh recovery notification/valuation, lịch nhắc giá | Bổ sung quy trình dừng, phục hồi, giám sát và restart tiến trình theo đúng môi trường |

Mặc định đã có: 4 điểm, core STOCK_ONLY, kg tịnh decimal3, UTC lưu trữ, Asia/Ho_Chi_Minh hiển thị/hạn giá, PHP 8.4, MySQL 9.6.0, private filesystem local và gateway push production chưa bật. Không hỏi lại các quyết định này.

## 2. Giao diện CLI và file dự kiến

Lõi chạy từ repository bằng PHP CLI, không phụ thuộc shell để import SQL, hash hoặc copy file. Wrapper chỉ tìm PHP tương thích và truyền nguyên argv. Tất cả đường dẫn dưới đây **dự kiến**, chưa phải công cụ đã có.

| File/class dự kiến | Trách nhiệm |
|---|---|
| `scripts/backup-restore-check.php` | CLI modes, parse config strict, kết quả JSON/exit code, điều phối; không bootstrap nguồn/đích bằng một global env dùng lẫn |
| `scripts/backup-restore-check.sh`, `.ps1` | Wrapper tương đương; dùng CRM_PHP_BINARY, không ghép lệnh bằng chuỗi hoặc đổi nội dung SQL |
| `backend/app/Support/Backup/BackupConfig.php`, `RestoreGuard.php` | Parse schema, allowlist host/schema/account/path, guard trước từng mutation |
| `BackupBundle.php`, `BackupManifest.php` | SQL/tệp/key metadata, staging/atomic publication và checksum |
| `ServiceQuiescer.php`, `RestoreVerifier.php` | Dừng/drain theo adapter, restore chính xác rồi kiểm API/ảnh/crypto/ledger/recovery |
| `scripts/backup/schema/{config,manifest,secrets}.schema.json` | Schema được version hóa, kiểm additionalProperties=false |
| `backend/tests/Feature/Core/Backup/`, `tests/Concurrency/Core/Backup/` | Guards, fault injection, idempotency/quiesce và integration MySQL thật |
| `docs/evidence/B12-backup-restore-<date>.md` | Kết quả đã loại secret, source revision, môi trường, thời lượng và giới hạn |

Modes:

- `preflight`: chỉ đọc, xác minh cấu hình/binary/nguồn/đích, quyền và vị trí lưu; chưa tạo/dọn schema hoặc dừng ứng dụng.
- `backup`: quiesce có kiểm chứng, chụp bundle hoàn chỉnh, resume đúng trạng thái nguồn ban đầu trong finally.
- `restore-check`: chọn bundle đã READY, phục hồi vào đích riêng, kiểm canonical trước rồi mới chạy các bước phục hồi nghiệp vụ trên bản sao.
- `verify`: kiểm lại bundle/đích đã phục hồi; không import, reset hoặc tự migrate.

Ví dụ argv sau khi implementation tồn tại, chạy từ repo; private config mẫu không chứa credential trên dòng lệnh:

```text
rtk proxy PHP_BINARY scripts/backup-restore-check.php preflight --config PRIVATE_CONFIG
rtk proxy PHP_BINARY scripts/backup-restore-check.php backup --config PRIVATE_CONFIG
rtk proxy PHP_BINARY scripts/backup-restore-check.php restore-check --config PRIVATE_CONFIG --backup-id 3e139024-7b46-4a43-aa21-1c99fa71420d
rtk proxy PHP_BINARY scripts/backup-restore-check.php verify --config PRIVATE_CONFIG --backup-id 3e139024-7b46-4a43-aa21-1c99fa71420d
```

`PHP_BINARY`/`PRIVATE_CONFIG` là tham số đường dẫn, phải được truyền thành từng phần tử argv; wrapper thay bằng binary/config đã resolve, không dùng eval, cmd /c hoặc shell interpolation.

## 3. Private config JSON v1

Ví dụ lựa chọn **diễn tập local**: tên schema, account và thư mục cố định riêng; không phải cấu hình production đã được duyệt. File thật nằm trong `.runtime/b12/` bị ignore hoặc secret directory ngoài repo. Không ghi password, APP_KEY hoặc nội dung .env vào output.

```json
{
  "format_version": 1,
  "profile": "core",
  "runtime": {
    "php_binary": "W:/PhuocCho/.runtime/php84/php.exe",
    "mysql_binary": "C:/Users/Admin/AppData/Local/Programs/FlyEnv-Data/app/mysql-9.6.0/mysql-9.6.0-winx64/bin/mysql.exe",
    "mysqldump_binary": "C:/Users/Admin/AppData/Local/Programs/FlyEnv-Data/app/mysql-9.6.0/mysql-9.6.0-winx64/bin/mysqldump.exe",
    "expected_mysql_version": "9.6.0"
  },
  "source": {
    "purpose": "isolated_fixture",
    "env_file": "W:/PhuocCho/.runtime/b12/source.env",
    "database": {
      "host": "127.0.0.1",
      "port": 3306,
      "name": "marketcrm_b12_source_test",
      "account": "marketcrm_b12_source@127.0.0.1"
    },
    "private_storage_root": "W:/PhuocCho/.runtime/b12/source-private"
  },
  "target": {
    "env_file": "W:/PhuocCho/.runtime/b12/restore.env",
    "database": {
      "host": "127.0.0.1",
      "port": 3306,
      "name": "marketcrm_b12_restore_test",
      "account": "marketcrm_b12_restore@127.0.0.1"
    },
    "private_storage_root": "W:/PhuocCho/.runtime/b12/restore-private",
    "loopback_base_url": "http://127.0.0.1:8002"
  },
  "paths": {
    "bundle_parent": "W:/PhuocCho/.runtime/b12/bundles",
    "work_parent": "W:/PhuocCho/.runtime/b12/work",
    "secret_bundle_parent": "W:/PhuocCho/.runtime/b12/keys",
    "evidence_parent": "W:/PhuocCho/.runtime/b12/evidence"
  },
  "guards": {
    "allowed_source_databases": ["marketcrm_b12_source_test"],
    "allowed_target_databases": ["marketcrm_b12_restore_test"],
    "denied_target_databases": [
      "marketcrm_dev",
      "marketcrm_test",
      "marketcrm_browser_test",
      "marketcrm_cc_test"
    ],
    "allow_reset_owned_target": false,
    "require_empty_target": true,
    "require_no_symlinks": true
  },
  "services": {
    "adapter": "owned_local_processes",
    "state_file": "W:/PhuocCho/.runtime/b12/services.json",
    "drain_timeout_seconds": 180,
    "restore_network": "loopback_only",
    "push_gateway": "disabled"
  },
  "proof": {
    "fixture_manifest": "W:/PhuocCho/.runtime/b12/expected-fixture.json",
    "require_attachment_purposes": [
      "PRODUCT_IMAGE",
      "GOODS_RECEIPT_IMAGE",
      "WASTE_IMAGE",
      "STOCK_COUNT_IMAGE",
      "STOCK_CONDITION_IMAGE",
      "SALE_RETURN_IMAGE"
    ],
    "require_encrypted_fid": true,
    "require_two_sites": true,
    "require_two_actors": true
  }
}
```

Quy tắc parse: từ chối field lạ, profile ngoài core/full, sai kiểu, port ngoài 1–65535, timeout/limit ngoài phạm vi công bố; schema/account phải allowlist chính xác. UUID backup_id do chương trình sinh và xác minh chuẩn. Resolve path tuyệt đối một lần, canonicalize bằng filesystem, không dựa riêng vào so chuỗi prefix; trên Windows kiểm cả case/reparse point. Đổi cấu hình nguồn sang dev để backup phải được đưa vào allowlist nguồn một cách chủ động; không bao giờ khiến dev thành đích restore.

DB credential đọc từ private env/config, không lấy từ manifest hoặc command-line overrides. Không tự copy toàn bộ env nguồn sang đích: DB/cache/queue/storage/mail/network của đích phải riêng. Admin credential nếu cần chỉ dùng bước provision schema/account, không dùng để import hoặc chạy app phục hồi. Tài khoản restore chỉ có quyền trên schema riêng, không global privilege, không quyền quản lý account; kiểm từ kết nối thực và thử deny các schema được bảo vệ. Environment testing tự nó không phải bằng chứng an toàn.

## 4. Bundle và manifest JSON v1

Bundle thư mục READY gồm `database.sql`, `files/`, `manifest.json` và dấu hoàn tất được ghi cuối. Secret bundle ở thư mục riêng. Không đưa config, SQL, key bundle, user rows hoặc raw HTTP token vào Git/evidence công khai.

Manifest dùng các trường sau; bảng quy định kiểu/cardinality là schema hợp đồng, implementation phải encode JSON rõ ràng thay vì serialize object tùy ý:

| JSON path | Kiểu / quy tắc |
|---|---|
| format_version, backup_id, status | 1, UUID, READY; chỉ publish READY sau mọi checksum thành công |
| created_at, quiesced_at, snapshot_at, completed_at | ISO8601 UTC microseconds; thời điểm cùng snapshot và cửa sổ dừng ghi có giải thích |
| source | object: schema, server_version, host_identity, engine, schema_profile, session_isolation/time_zone/sql_mode/charset/collation; không password |
| application | object: git_revision, dirty_diff_sha256 nullable, source_bundle_sha256 nullable, composer_lock_sha256, package_lock_sha256, PHP version, migration list có batch/id |
| sql | object: relative_path=`database.sql`, bytes integer, sha256 hex64, dump client/server version, approved option list, scope_check result |
| tables | object keyed table name: row_count, schema_sha256, rows_sha256, engine; mỗi bảng có thuật toán canonical và phiên bản thuật toán chung |
| constraints | object: tập FK/UNIQUE/CHECK và ENFORCED metadata fingerprint; không chỉ tổng số constraint |
| objects | inventory của view/trigger/routine/event hoặc danh sách rỗng đã kiểm; DEFINER/SQL SECURITY được ghi metadata và xử lý đúng quyền đích |
| files | array: relative_path, attachment_id, disk, purpose, size, mime_type, sha256, owner/site/source reference; chỉ metadata trong manifest private |
| file_totals | object: referenced/count/copied/bytes/missing/extra; missing phải 0 trước READY |
| application_keys | object: key_bundle_id, cipher, key_count, key_bundle_sha256; không giá trị key |
| services | object: adapter, trạng thái trước backup, mốc drain/resume và các lease/pending counters không chứa token lease |
| verification | object: số check đạt/lỗi, reconcile status, ảnh/crypto/ACL check status, thời lượng; bước chưa chạy ghi NOT_RUN, không ghi PASS mặc định |

Hash SQL/tệp theo **byte nguyên gốc**. Không tự chuẩn hóa CRLF/LF trước import rồi vẫn nhận checksum gốc. Hash row theo thuật toán đã khóa phiên bản: thứ tự cột xác định, phân biệt null/0/chuỗi/binary, sort row digests; tất cả hash/data counts chụp trong cùng read snapshot trong cửa sổ quiesce. Hash schema chuẩn hóa metadata/object definition để database name đích khác không tạo lệch giả; không loại bỏ constraint hoặc cột nghiệp vụ khỏi so sánh.

Lịch sử nâng cấp là một bước riêng: trước hết restore schema/source tương thích bản backup và so toàn bộ dữ liệu. Chạy forward migration trên bản sao sau đó nếu được yêu cầu, có manifest before/after; không vừa import vừa migrate rồi bỏ qua so canonical ban đầu. Revision đang có working diff phải có hash/source artifact đủ tái hiện, không chỉ ghi commit cũ.

### Secret bundle JSON

Private secret file có các key bắt buộc dưới đây; ví dụ là JSON Schema, không phải key thật:

```json
{
  "type": "object",
  "additionalProperties": false,
  "required": ["format_version", "key_bundle_id", "backup_id", "cipher", "app_key", "app_previous_keys"],
  "properties": {
    "format_version": {"const": 1},
    "key_bundle_id": {"type": "string", "format": "uuid"},
    "backup_id": {"type": "string", "format": "uuid"},
    "cipher": {"const": "AES-256-CBC"},
    "app_key": {"type": "string", "minLength": 32, "maxLength": 256},
    "app_previous_keys": {
      "type": "array",
      "items": {"type": "string", "minLength": 32, "maxLength": 256},
      "uniqueItems": true
    }
  }
}
```

Kiểm giá trị bằng Encrypter/cipher thực tế, giữ **nguyên chuỗi và thứ tự key** từ config nguồn; không re-encode APP_KEY vì một số HMAC dùng chính chuỗi config. Key_bundle_id/backup_id/checksum phải khớp manifest. Không đưa DB admin secret, FCM/APNs secret hoặc toàn bộ env vào bundle này. Mã hóa/vault cho bản sao đưa ra ngoài máy theo policy vận hành được chọn; không tự đổi yêu cầu bản SQL local hiện tại sang một hình thức khác. Trên local, cả key file/config/SQL đều ở vùng private bị ignore, Linux owner-only hoặc Windows ACL tương đương, không chỉ dựa vào chmod trên Windows.

## 5. Guard, argv và nhất quán DB + tệp

### Kiểm trước thao tác có ghi

1. Kiểm cả cấu hình và `SELECT DATABASE(), CURRENT_USER(), VERSION(), @@port` trên kết nối thật; đích khác nguồn theo server identity/schema, không chỉ theo alias localhost/127.0.0.1.
2. Chỉ reset schema đã allowlist và có marker backup/run do chương trình tạo. Mặc định đích phải rỗng. Muốn thử lại dùng thao tác explicit cho **đích cùng run**, không có cờ force bỏ guard.
3. Trước recursive copy/delete/rename kiểm lại canonical target nằm dưới work/bundle/storage root đã phê duyệt, khác source storage, repo source và public. Không follow symlink/junction; từ chối path traversal, absolute archive path, drive/UNC prefix và case-collision trên Windows.
4. Provision/schema reset và app phục hồi dùng account riêng; không chạy SQL dump bằng account quản trị. Từ chối USE/CREATE/DROP DATABASE, GRANT/CREATE USER, SOURCE và cross-schema reference trong dump; account giới hạn vẫn là hàng rào cuối. Nếu routine/DEFINER không khôi phục với quyền đã chốt thì fail rõ, không sửa dump hoặc nâng quyền ngầm.

### Dump/import bằng argv có cấu trúc

Gọi Symfony Process hoặc proc_open với mảng argv, không ghép qua shell:

```php
$dumpArgv = [
    $mysqldumpBinary,
    '--defaults-extra-file='.$temporaryClientFile,
    '--single-transaction',
    '--routines',
    '--events',
    '--triggers',
    '--hex-blob',
    '--set-gtid-purged=OFF',
    '--no-tablespaces',
    '--result-file='.$stagedSqlFile,
    $expectedSourceDatabase,
];
$importArgv = [
    $mysqlBinary,
    '--defaults-extra-file='.$temporaryTargetClientFile,
    '--database='.$expectedTargetDatabase,
    '--binary-mode',
];
```

Import stdin là file SQL mở nhị phân, stdout/stderr vào log private đã được kiểm để không phát credential. Temporary client.cnf owner-only, credentials không có trong argv/process list; xóa trong finally. Không dùng PowerShell Get-Content pipe để nhập SQL hoặc nội suy SQL/path vào cmd /c. Không `--databases`, không dump user/grant server, không import mysql system schema. Phải kiểm version client/server và mọi base table InnoDB trước backup; engine khác không được nhận cùng bảo đảm snapshot.

### Quiesce và cửa sổ nhất quán

- Ghi nhận trạng thái web/worker/scheduler trước bắt đầu; ngăn request ghi/upload mới, chờ request/job đang chạy kết thúc. Dừng cả đường scheduler/recovery có ghi DB, không chỉ queue worker. `artisan down` đơn lẻ không chứng minh đã dừng queue/scheduler hoặc writer ngoài app.
- Adapter local chỉ quản lý PID/process do lần diễn tập tạo; production dùng adapter service manager đã chọn. Không kill theo tên chung php/mysqld hoặc đóng MySQL FlyEnv của người dùng. Nếu drain timeout hoặc không xác minh được writers/DDL đã dừng: fail trước backup, không coi bản sao là nhất quán.
- Trong khoảng không còn writer/DDL/upload: dump --single-transaction, chụp manifest DB và danh sách attachments, copy/tính SHA các file. Ảnh mới là một phần của giao dịch upload nhưng filesystem không cùng transaction MySQL; vì vậy phải drain, không suy single-transaction tự bao gồm ảnh.
- Copy toàn bộ file được **mọi attachment row trong snapshot** tham chiếu, gồm chưa bind hoặc đã tháo khỏi nháp nhưng còn lịch sử. Các thư mục có thật: catalog/, purchasing/receipt-images/, inventory/waste-images/, inventory/stock-count-images/, inventory/stock-condition-images/, sales/sale-return-images/. Missing file hoặc sai size/hash là fail; extra file được ghi riêng, không âm thầm coi là dữ liệu đã sao lưu.
- Tệp database/ảnh/key đang staging nằm dưới run_id riêng. Kiểm lại hash sau copy; ghi manifest cuối, flush/đóng file rồi atomic rename thư mục cùng filesystem để publish READY. Không để bản backup dở có tên giống bản hoàn chỉnh; key bundle cũng publish bằng temp + rename và cross-reference cùng backup_id.
- Finally resume **đúng trạng thái ban đầu** của nguồn, không tự bật service vốn đã tắt. Ghi rõ resume lỗi và cảnh báo; không báo thành công chỉ vì dump đã tạo xong.

## 6. Restore, lỗi giữa chừng và output

1. Kiểm READY, schema version, checksum mọi thành phần và key bundle trước mutation. Không khôi phục file có đường dẫn ngoài allowlist. Chọn đúng source artifact/runtime; đích là env riêng với DB, cache, queue, storage và log riêng.
2. Web đích chỉ loopback; mail/push/egress ngoài máy bị vô hiệu, gateway fake/disabled. Worker/scheduler chưa chạy. Giữ khóa ứng dụng để đọc dữ liệu mã hóa nhưng không dùng credential MySQL/gateway của nguồn.
3. Import vào schema rỗng, copy ảnh vào private root riêng, dùng config đích không public symlink. Kiểm canonical DB/schema/FK/CHECK trước khi bất kỳ action/recovery nào được phép thay đổi bản sao.
4. Kiểm crypto, chứng từ, API/CRM/ảnh/CSV/quyền và ledger. Sau đó mới chạy các bước recovery trên bản sao, lưu manifest thay đổi kỳ vọng. Không yêu cầu hash toàn DB giữ nguyên sau khi cố ý tạo inbox/run/lease; đối chiếu rõ bảng/nguồn nào được phép thay đổi.
5. Không xóa/reset pending jobs, failed_jobs, outbox, request_results hoặc lease để làm cho test xanh. Đợi/điều khiển Clock trong fixture để chứng minh lease hết hạn; giữ lịch sử chống trùng. Cache lock phục hồi chỉ xử lý trong cache riêng của đích, có ghi nhận; không cache:clear của nguồn.
6. Nếu import/copy/verify lỗi: giữ đích biệt lập, không bật writer, đánh dấu FAILED và giữ log/manifest chẩn đoán private. Không rollback/drop nguồn. Lần retry chỉ được dọn schema/thư mục thuộc đúng run đã guard; cleanup FK tạm trên **kết nối đích** cần try/finally bật lại 1 và assert sau cùng. Không sửa migration đã apply hoặc tự chạy down để “hoàn tác” restore dở.

CLI trả JSON allowlist: backup_id, phase, status, exit_code, started/completed_at, elapsed_ms, counts, mismatched table/file IDs, check IDs và evidence path tương đối. Không trả key, password, .env, DSN đầy đủ, cookie/PAT/FID plaintext, token preview, raw row hoặc SQL INSERT. Exception của MySQL/process phải redact trước stdout; raw log cần access private và không được tự upload vào evidence.

Exit code đề xuất cố định: 0 = toàn bộ check được yêu cầu đã đạt; 2 = config/preflight/guard; 3 = dump/copy/key IO; 4 = import/restore; 5 = integrity/ledger/ACL/crypto; 6 = quiesce/resume/service recovery; 7 = thiếu điều kiện/bước chứng minh. JSON có NOT_RUN hoặc SKIPPED cho check bắt buộc thì không trả 0. Thời gian backup, outage window, restore, verify và toàn bộ diễn tập được đo riêng bằng đồng hồ monotonic thực, không bằng Clock cố định của fixture; không suy mục tiêu RPO/RTO đã đạt chỉ từ exit 0.

## 7. Ma trận fixture và bằng chứng bắt buộc

Fixture được dựng bằng action thật trong schema nguồn riêng trước backup, có expected totals độc lập. Không tạo tài khoản/chứng từ giả vào dev chỉ để dễ pass. Bản backup dev thực tế có thể là phép thử bổ sung; attachments=0 không thay thế ma trận ảnh.

| Check ID | Fixture / phép thử | Bằng chứng sau restore |
|---|---|---|
| BR01 — identity/guard | Schema nguồn/đích khác; account đích chỉ own schema; thử dev/test/browser/CC | Từ chối cross-schema; đích sai/không rỗng/path thoát root không bị mutation |
| BR02 — canonical | DB core có kỳ, ca, lô, nguồn nhập, ledger, request/audit và constraints | Tập bảng/DDL/row count/hash, migration rows, FK/check ENFORCED khớp trước chạy recovery |
| BR03 — ảnh | >0 ảnh mỗi purpose nêu trong config, gồm ảnh bind vào chứng từ và ảnh còn chưa bind | Mỗi attachment có file byte/size/SHA đúng, không thiếu; không chuyển ảnh private ra public |
| BR04 — hai tài khoản/hai điểm | Actor có quyền ở A, actor khác chỉ B; tài khoản bị thu hồi quyền | Trang/API/chứng từ/ảnh đúng quyền trả nội dung; thiếu quyền trả 403/404 phù hợp, không leak HTML/Livewire snapshot hoặc URL public |
| BR05 — giải mã khóa | Ít nhất một PushInstallation.fid đã mã hóa, có fid_hash kỳ vọng | Với key phục hồi đọc được và hash khớp, không in FID. Khóa sai thiếu phải làm negative check thất bại có kiểm soát; không sinh key mới để né |
| BR06 — kho và bản chốt | Nhận hai lô, FIFO, SALE/VOID/RETURN/WASTE/HOLD, ca chốt, nguồn/đích/TRANSIT, nhận trả từng đợt, bù 21/20 | crm:reconcile-inventory=0; tổng kỳ vọng hai điểm +TRANSIT đúng, bản chốt ca và lịch sử nguồn không bị sửa |
| BR07 — giá/báo cáo | Giá pending/v1/v2; ca cũ pending; run cũ và request chờ | cost_as_of chọn đúng, null khác 0; biên bản cũ giữ giá lúc chốt; job cũ không publish đè giá mới |
| BR08 — replay | Một lệnh đã commit nhưng mất phản hồi, ca gốc đóng | Cùng operation/key/payload trả chứng từ cũ trong quyền hiện tại, không thêm đơn/bút ghi; key đổi nội dung vẫn conflict |
| BR09 — CSV | Export có csv_content/manifest/version vector; bỏ cache reports ở đích | Tải trong quyền tạo lại CSV đúng byte/SHA; thu hồi quyền chặn tải artifact cũ |
| BR10 — outbox | Pending event/delivery, lease hết hạn, một event đã dispatch | Recovery chạy hai lần không nhân inbox/delivery, kiểm quyền/TTL hiện tại; fake gateway không gửi ra thiết bị thật |
| BR11 — valuation | PENDING/RUNNING hết lease/FAILED đến hạn và job v1/v2 | Worker/recovery tạo đúng một run/movement set, fencing worker cũ, lỗi queue không mất request; không dùng --retry-failed tự động cho terminal lỗi |
| BR12 — vận hành | Restart worker, lịch scheduler đã đăng ký, lỗi trong dump/copy/import/resume | Đúng PID/service/env/cwd/runtime; source được resume; đích lỗi vẫn cách ly; log/counters/timing và cảnh báo thật |
| BR13 — bundle hỏng | SQL/ảnh/key bị đổi byte, thiếu tệp, archive path độc hại, marker run khác | Guard/integrity fail trước sử dụng dữ liệu hoặc trước writer; không ghi đè nguồn/đích ngoài run |

BR06/BR07 dùng cả nguồn ledger gốc, TRANSFER_RETURN_RECEIPT, COUNT_COMPENSATION, TRANSFER_ADDITIONAL_DISPATCH/RECEIPT; không cộng cache chuyển hàng thêm lần nữa. Chứng minh ảnh qua route đang có của từng purpose, không chỉ kiểm file exists. Source manifest cần lưu IDs của fixture, kết quả kỳ vọng và check IDs để reviewer truy lại được.

## 8. Worker/scheduler sau phục hồi

Runbook triển khai phải ghi cwd backend, PHP binary, env/config, storage/cache riêng, service account, restart policy và nơi đọc log. Hiện source đã có:

- Queue worker database; RebuildLotValuation timeout 60s, lease 120s, job tries 1; default queue retry_after hiện 90s. Khi cấu hình service giữ quan hệ timeout/retry/lease đã kiểm, không tự đổi để bỏ qua timeout.
- `crm:recover-notifications --limit=100` mỗi phút: outbox và delivery recovery trực tiếp, không được thay bằng chỉ bật queue worker.
- `crm:recover-lot-valuations --limit=100` mỗi phút; `--retry-failed` là thao tác operator sau sửa lỗi, không đưa vào scheduler.
- `crm:remind-overdue-lot-costs` mỗi 15 phút theo Asia/Ho_Chi_Minh; digest/người/ngày và bỏ nguồn hết hiệu lực.

Local có thể dùng owned processes; Linux staging/production dùng systemd/Supervisor + cron hoặc cơ chế tương đương, Windows dùng dịch vụ/Task Scheduler đã chọn. Mẫu dịch vụ là phần triển khai sau, chưa có bằng chứng tự restart. Các scheduler trên nhiều host phải dùng cache lock chung **trong cùng môi trường**, không dùng cache của source cho bản restore. Không tự bật FCM/APNs/native ở B12.

## 9. Lựa chọn local và quyết định trước pilot

Đối chiếu mục 9 plan kỹ thuật: **chưa có giá trị số RPO/RTO, chu kỳ/retention hoặc yêu cầu PITR được chốt**. Mục 21 plan nghiệp vụ có các mặc định vận hành hàng hóa nhưng không đặt chính sách backup. Do đó không ghi một con số do AI chọn thành yêu cầu người dùng.

| Có thể tự quyết để triển khai/diễn tập local | Cần người vận hành/người dùng chốt trước pilot |
|---|---|
| Schema/account nguồn/đích thử riêng, loopback port rảnh, private run directory, UUID, SHA-256, manifest schema version, fake gateway, Clock cố định, helper PHP đa nền tảng | RPO tối đa chấp nhận và RTO mục tiêu; thời gian dừng ghi cho backup/khôi phục thực tế |
| Dùng PHP 8.4/MySQL 9.6.0/UTC/private filesystem và quyền hiện hành đã chốt | Tần suất backup, thời hạn lưu, số thế hệ và chính sách xóa |
| Giữ SQL/key private ngoài Git; diễn tập không gửi dữ liệu ra ngoài máy | Nơi giữ bản sao ngoài máy, mã hóa/vault/transport, người giữ khóa và quyền truy cập/khôi phục |
| Đo thời gian thực tế, thử fault/restore và báo kết quả; không cần đặt RPO giả để viết test | Hạ tầng production/staging, storage volume/object store và service manager thực tế |
| Logical restore tới đúng snapshot của bundle | Có cần PITR đến mốc giữa hai backup hay không; nếu có thì binlog/archive/retention và diễn tập PITR riêng |

Các lựa chọn production trên không chặn viết script và chạy diễn tập local đầy đủ. Khi bắt đầu B12, nêu rõ kết quả local đạt phần nào và còn lựa chọn nào chưa xác nhận; không hỏi lại mặc định đã có, không coi local restore là production cutover. B12 chỉ được đóng khi có bằng chứng đủ các check áp dụng cùng toàn bộ phạm vi CRM/API/browser/ledger trong plan.
