# B12 — phần lõi CLI và harness, kiểm tra chưa dùng DB

Ngày 03/12/2026, working tree đang thay đổi trên Windows; chưa phải chứng nhận G-KHO hoặc backup/restore hoàn chỉnh. Không dùng HEAD cũ thay cho source artifact của bundle READY. Không thực hiện reset/migrate/test trên dev, Core, CC hoặc browser DB trong các kiểm tra ở tài liệu này.

## CLI backup/restore

Source: `backend/app/Support/Backup/`, `scripts/backup-restore-check.{php,ps1,sh}`, các helper ACL/process identity và schema version1. Hướng dẫn chạy/giới hạn ở [backup-restore-cli](../backup-restore-cli.md); ma trận BR đầy đủ ở [hợp đồng backup](../b12-backup-contract.md).

| Kiểm tra đã chạy | Kết quả |
|---|---|
| `BackupCryptoTest` + `BackupSqlScopeGuardTest` | 23 tests /23 assertions PASS; actual Encrypter hiện tại/khóa cũ/khóa thiếu, 5 SQL hợp lệ và15 SQL nguy hiểm |
| `BackupJsonSchemaTest` bản cuối | 21 tests /28 assertions PASS; strict nested config/key schema, object khác array, ngày không tồn tại và offset sai |
| Toàn folder Unit/Backup của phần CLI, sau sửa verifier/diagnostics/ACL/native guard | 62 tests /105 assertions PASS, `backend/storage/logs/b12-backup-unit-final-junit.xml` |
| PHPStan App/Support/Backup, cache riêng | 0 lỗi |
| Pint phần source/test được sở hữu | PASS |
| PHP lint CLI; PowerShell parser3 files; Bash `-n` | PASS |
| Native child PHP, PS1, Git Bash với đường dẫn config chứa khoảng trắng nhưng không tồn tại | Cả3 trả exit2, JSON exit2 và stderr rỗng; không kết nối DB |
| Source inventory gồm tracked +untracked, batch junction check và byte fingerprint | 1.104 files, PASS trong2.845s; đây là phép đọc inventory, chưa phải bản source.zip READY |

Các lần chạy trên không chứng minh import SQL, canonical MySQL, ảnh qua API, replay, scheduler/outbox/valuation sau restore. Verifier/fixture do nhóm khác thực hiện và cần diễn tập riêng. Bằng chứng resume sau lỗi UNLOCK bằng PDO protocol double và cooperative PHP child nằm trong `BackupServiceResumeTest` của phần verifier; không diễn giải nó thành thử sự cố server MySQL thật.

## Sửa sau lần backup đầu

Lần backup `b0d708ae-4e64-4d24-809b-986a6eeb9460` dừng FAILED3/BR13 sau9.574s, trước dump SQL; không có READY/restore. Staging cũ được giữ lại. Probe chỉ đọc xác định CHECK_CLAUSE của MySQL9.6 chứa dạng escape cho dấu nháy, không thể ghép trực tiếp thành biểu thức SQL. Verifier hiện trích biểu thức nguyên byte từ SHOW CREATE TABLE bằng parser nhận biết quote/ngoặc, match tên constraint chính xác; metadata và hash canonical gốc không bị sửa.

Unit mới6 ca parser bao gồm JSON schema có apostrophe/backslash/ngoặc/chuỗi CHECK, quote kép kiểu SQL, tên constraint/case, duplicate và truncated DDL. Diagnostics mới lưu exception class/message cùng frame file/line/class/function trong file owner-only, loại arguments; projection public chỉ constant reason và basename. Negative ACL thực trên C temp cho thấy Set-Acl đòi SeSecurityPrivilege và không gỡ Everyone khi ghi thất bại; helper hiện ghi fresh DACL qua FileSystemInfo.SetAccessControl, chỉ owner/SYSTEM/Admins. Kiểm tra grant Everyone READ → Check từ chối → Apply sửa → Check đạt đã qua.

Tập sửa riêng đạt **8 tests /32 assertions**, JUnit `backend/storage/logs/b12-diagnostics-acl-checks-unit-junit.xml`; PHPStan0/Pint PASS. Probe source B12 sau sửa, chỉ đọc: **88 bảng,238 FK,137 CHECK,0 orphan,0 vi phạm**; capture và fixture oracle đạt. Đây là kiểm tra nguồn, chưa phải bằng chứng restore. Chưa chạy backup retry trong phần công việc này.

## Native FK trên instance riêng

Dùng đúng mysqld9.6.0 của FlyEnv nhưng datadir/config/log/credential riêng trong C temp, kiểm cổng13307 trống rồi khởi tạo sạch. Không thay đổi/restart FlyEnv3306 trong công việc của tác giả phần này. Instance được giữ chạy với marker owned; credential chỉ ở file owner-only, không trong argv.

Metadata thực: MySQL9.6.0, `innodb_native_foreign_keys=1`, `foreign_key_checks=1`, mysqlx DISABLED, strict SQL mode, UTC, READ-COMMITTED, `innodb_flush_log_at_trx_commit=1`, `sync_binlog=1`, `log_bin=1`. Init7.903s. Khắc phục bootstrap root/localhost bằng init-file private trên chính instance mới, chỉ dừng hai PID owned ban đầu; init-file đã xóa sau khi đặt mật khẩu và tạo user own schema.

Minimal schema INT gồm lots/cost_versions/valuation_runs với FK chồng2 cột và3 cột, gồm pointer valuation nullable: **11 checks PASS** trong0.999s;5 UPDATE sai bị từ chối1452 và giữ nguyên state,6 trường hợp hợp lệ/NULL được chấp nhận. Có trường hợp cost của lô khác khi run=NULL, và khi cả version number/run=NULL. Artifact sanitized `.runtime/nativefk-proof-summary.json`, dữ liệu SQL/proof chi tiết ở private root theo `.runtime/nativefk-pointer.json`.

Policy Laravel `MySqlNativeForeignKeys::inspect/assertSafe` và raw-PDO RestoreGuard mới đều chấp nhận metadata thực native ON trên13307. Guard Unit mới **10 tests /22 assertions** chứng minh OFF/missing/FK session0 bị chặn, scoped cleanup không miễn native mode và khôi phục FK1 sau lỗi DROP giả lập. Đây là kiểm chứng riêng về mode và guard, không thay thế full Core/Concurrency hoặc full backup/restore.

## Sandbox test harness

Source mới, chưa nối vào fixture lúc viết bằng chứng:

- `tests/Support/TestSandboxLease.php`: guard trước, dedicated nonpersistent PDO giữ GET_LOCK suốt process; key SHA25664 ký tự theo server UUID và database thực; normalize database khi `lower_case_table_names>0`; không tách theo profile/account/host alias. Từ chối dev/system schema độc lập allowlist. Reentry kiểm IS_USED_LOCK/connection ID; mất lease thì dừng, không tự kết nối lại để giấu việc mất quyền reset.
- `tests/Support/CommittedTestSchemaState.php`: cache nằm ở một class dùng chung; profile/generation riêng theo physical identity. Đổi profile, Laravel migrated=false hoặc invalidate làm mất inventory cũ; không lấy lại cache của profile đã thay đổi. Inventory giữ migrations và calendar singleton.

Unit `CommittedTestSchemaStateTest` + `TestSandboxLeaseTest`: **17 tests /29 assertions PASS**, JUnit `backend/storage/logs/b12-sandbox-unit-junit.xml`. Phần lease Unit dùng PDO protocol double để kiểm các nhánh từ chối; chưa gọi đó là race MySQL thật.

`tests/Integration/SandboxLeaseProcessTest.php` và worker riêng đã chạy trên nguồn B12 riêng sau khi được cho phép: **1 test /7 assertions PASS,22.206s**, JUnit `backend/storage/logs/b12-sandbox-process-junit.xml`. Đây là test opt-in ngoài discovery Core/Concurrency. `CRM_SANDBOX_LEASE_CONTEXT` trỏ JSON private `{env_file,private_root,side}` của B12. Owner core/127 giữ lease qua framework purge, contender full/localhost bị chặn, và process mới chỉ lấy được cùng key sau owner thoát. Nó chỉ dùng GET_LOCK/metadata, không migrate/reset/ghi bảng nghiệp vụ.

Lượt đầu của process test dừng trước assertion do tín hiệu IPC được đọc khi JSON còn đang tạo/ACL/flush. Đã sửa worker publish ready bằng temp+atomic rename rồi chạy lại fresh process đạt kết quả trên. Đây là sửa tín hiệu test; không đổi logic named lock hoặc nghiệp vụ.

Chưa đổi `UsesCommittedTransferDatabase`, Sales/Purchasing fixtures hoặc checklist/gate khi bộ CC hiện tại còn chạy. Nối harness, kiểm DDL/down exception và đo toàn suite là công việc tiếp theo cần có kết quả riêng.
