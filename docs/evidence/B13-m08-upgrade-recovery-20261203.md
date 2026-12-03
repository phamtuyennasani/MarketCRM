# B13 / M08 — diễn tập phục hồi khi nâng cấp schema bị gián đoạn

Ngày 03/12/2026, workspace `W:/PhuocCho`. **Năm phase dump → fault → restore → forward → verify đều PASS, mỗi CLI exit0.** Đây là diễn tập SQL trên một bản sao core có dữ liệu nghiệp vụ, dùng schema/account/private storage mới và tách biệt. Không cập nhật checklist hoặc gate từ tài liệu này.

Căn cứ: [hợp đồng B13/M08](../b13-payments-foundation-contract.md), [schema nền đã kiểm](B13-schema-foundation-20261203.md). Diễn tập này bổ sung proof phục hồi DDL M08; chuỗi backup đầy đủ DB/ảnh/khóa/ứng dụng vẫn có [hồ sơ B12 riêng](B12-backup-restore-20261203.md).

## Phạm vi, môi trường và baseline

- Schema sở hữu: `marketcrm_b13_recovery_20261203_6199da4322`; account chỉ có quyền schema này. Pointer không chứa credential: `.runtime/b13-recovery-pointer.json`.
- Private root: `C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-recovery-6199da4322`; env core/full, Laravel cache, storage, SQL, state và evidence đều nằm trong root riêng. Không dùng dev, main-test, CC, browser, B12 source hoặc B12 restore để reset/import.
- MySQL **9.6.0**, `127.0.0.1:3306`, InnoDB, `innodb_native_foreign_keys=ON`. Phase business/verification có session `FOREIGN_KEY_CHECKS=1`. DROP inventory tạm tắt FK trên đúng connection và bật lại trong `finally`; client import riêng còn thực thi cặp tắt/khôi phục FK do mysqldump sinh. Sau import kiểm lại FK1 và toàn bộ FK/CHECK thực tế.
- Source profile thật là **core**; phase nâng cấp/kiểm sau nâng cấp dùng **full**. `CRM_PAYMENTS_ENABLED=false` ở cả hai env. Không kích hoạt tiền thực tế hoặc chuyển ca STOCK_ONLY thành ca tiền.
- Runtime cuối: `READ-COMMITTED`, UTC `+00:00`, strict SQL mode; `innodb_flush_log_at_trx_commit=1`, `sync_binlog=1`.

Baseline cuối có **88 bảng, 330 dòng, 22 migration**; kiểm đủ **238 FK / 137 CHECK**, không orphan hoặc vi phạm CHECK. Baseline được tạo bằng action thật: hai điểm, hai phiếu tồn đầu, một đơn sỉ FIFO hai dòng trị giá 180.000đ, một phiếu điều chuyển/nhận, hai kiểm kê và hai snapshot chốt ca STOCK_ONLY. Kho cuối có SITE23kg và TRANSIT3kg, tổng26kg; ledger có năm event/tám movement.

Baseline còn có hai phiên bản giá trên lô mới, hai valuation request/run COMPLETED và 12 valuation row; lô cũ vẫn PENDING. Hai job trong queue là transport duplicate của các request đã hoàn tất; diễn tập không chạy worker hoặc scheduler. Snapshot chốt ca và lịch sử giá được đưa vào canonical để kiểm bất biến. **Dùng baseline cuối 330 dòng; baseline đầu 304 dòng trước bổ sung giá không phải đầu vào của diễn tập này.**

## Kết quả theo phase

| Phase | Bảng / dòng / migration | Bằng chứng terminal | Thời gian công việc đo trong helper |
|---|---|---|---:|
| dump | 88 / 330 / 22 | Dump SQL scope hợp lệ; canonical nguồn trước/sau bằng nhau | 4.862ms |
| fault | 89 / 330 / 22 | Dừng có chủ đích ngay sau CREATE đầu tiên của M08; chưa ghi migration M08 | 4.657ms |
| restore | 88 / 330 / 22 | Nhập lại SQL; canonical khớp từng byte với baseline cuối | 25.198ms |
| forward | 99 / 331 / 23 | Áp dụng M08 đầy đủ; 11 bảng tiền mới rỗng; lịch sử core giữ nguyên | 24.348ms |
| verify | 99 / 331 / 23 | Tiến trình mới chỉ đọc; canonical bằng phase forward, không mutation | 3.108ms |

`elapsed_ms` bắt đầu sau bootstrap/kiểm owner/env/ACL/DB guard và kết thúc trước xuất artifact. Các số này **không phải thời gian CLI từ đầu đến cuối, RTO hoặc RPO production**.

Fault hook ném `M08_RECOVERY_INJECTED_AFTER_FIRST_CREATE` sau khi M08 tạo `receivable_cutover_batches` và thêm hai supporting index. Khi đó 88 bảng core vẫn giữ nguyên row hash, bảng mới rỗng, và danh sách migration vẫn là 22 dòng cũ. Partial canonical được giữ trước khi phục hồi; helper không gọi lại forward trên trạng thái DDL dở dang.

Sau restore, file canonical **cùng SHA-256 và cùng kích thước** với đầu vào. Sau forward và trong verify độc lập:

- 87 bảng core ngoài `migrations` có row hash không đổi; 85 schema core không đổi. Hai schema được phép đổi đúng supporting index là `shifts` và `shift_close_snapshots`.
- 22 migration row cũ giữ nguyên, chỉ thêm một row M08. Cả 11 bảng tài chính mới có tổng0dòng.
- Đơn legacy trả `UNKNOWN_PRE_CUTOVER`; account legacy `NOT_INITIALIZED`, `balance=null`, không biến số nội bộ0 thành chứng cứ đã khởi tạo.
- `crm:reconcile-inventory`, `crm:reconcile-receivables`, `crm:reconcile-cash` đều exit0. Hai reconcile tiền ở đây kiểm nền schema mới rỗng; kiểm nghiệp vụ tiền có hồ sơ chức năng/concurrency riêng.
- Đủ **297 FK / 155 CHECK**, `orphans=0`, `check_violations=0`. Canonical trước/sau các phép đọc và ba reconcile không đổi, `read_only_verification_mutations=0`.

## Guard và xử lý lỗi

Helper kiểm owner marker, schema/account thật, server UUID, port, native FK, mode/profile, grant và quyền truy cập schema trước mỗi phase. Credentials chỉ ở env/client option file private, không truyền password trên argv. File client option tạm được xóa trong `finally`; số file `.cnf` tạm còn lại sau chuỗi là0.

Reset lease dùng dedicated PDO theo server/schema thực. Lease được xác nhận lại trước injected migration, forward và từng DROP. Restore chỉ chấp nhận đúng inventory89bảng đã chụp trong partial canonical, không có FK chéo schema. Trước import, SQL phải ở đúng private/sql, owner-only, canonical path hợp lệ, SHA khớp và qua `SqlScopeGuard` (**675 statement**). Không dùng `migrate:fresh` hoặc reset schema khác.

State chuyển đơn điệu `DUMPED` → `PARTIAL_INJECTED` → `RESTORED` → `FORWARD_DONE` → `VERIFIED`. Mỗi phase ghi result bất biến trước khi publish state tham chiếu SHA result. Publish state dùng private temp, kiểm expected previous hash/owner và rename; giữ state history. Proof riêng không dùng DB đã đạt bốn ca: publish đầu, thay state hiện có, từ chối stale expected hash và từ chối foreign owner. Các guard không bỏ qua lỗi import/DDL hoặc tự retry forward.

## Artifact và checksum

Artifact gốc nằm trong private root nêu trên; bảng chỉ ghi metadata và hash, không đưa row data, env hoặc secret vào repository.

| Artifact | Byte | SHA-256 |
|---|---:|---|
| `evidence/FINAL-handoff.json` | 1.942 | `c4a21632f6974f4e092369c2d2cd3c5fb4507b2126b3d55c0e23b500d96e8896` |
| `final-fixture-manifest.json` | 10.234 | `ed0a3ce762a60867e83b75d2f0cebdf1f6d4299b68f93811b1610f69fa191cab` |
| `final-canonical.json` | 1.098.156 | `37ae4d775f7ae623145e8ebeac578fbfbc5475cd12ad8d3de8faed555fc7d1f5` |
| `sql/core-before-m08-6ab41fcdb394.sql` | 337.398 | `7b9b4c328d021382c5620a4ce64f0039af915a9b346e2ba0a6ff7f36fa08b38c` |
| `evidence/m08-partial-canonical.json` | 1.106.717 | `78d9c6f53bdbfe7c0bd20da48ddf9cde03ad3c8c961af37cdd233e68120ca4df` |
| `evidence/m08-restored-core-canonical.json` | 1.098.156 | `37ae4d775f7ae623145e8ebeac578fbfbc5475cd12ad8d3de8faed555fc7d1f5` |
| `evidence/m08-forward-canonical.json` | 1.355.637 | `a33d903c13134bdddd8cda1f80c07871e8e1997c0b173dd9c6897254d14f38f5` |
| `evidence/m08-verify-canonical.json` | 1.355.637 | `a33d903c13134bdddd8cda1f80c07871e8e1997c0b173dd9c6897254d14f38f5` |
| `evidence/m08-recovery-state.json` | 931 | `a41ebb37bef7a07855b5e4dd6f0964f1cc76fbcb9708db78be8806949bcd08cd` |
| `.runtime/b13-m08-ddl-recovery.php` | 26.206 | `ff945a4f37b8aac8924195ef817825b625c3e2e42c589bd026776b72f1105f70` |

Migration đã chạy: [2026_12_03_000000_create_payments_foundation_tables.php](../../backend/database/migrations/payments/2026_12_03_000000_create_payments_foundation_tables.php), SHA-256 `e2adef1abaab1e9c2ec460e03cf2d8f0cb5d86f2c4402521e93d1694327c5a86`. Đây là source đã có bổ sung PHPDoc typing; SQL/control flow của schema14test/110assertions không đổi.

Result mỗi phase nằm ở `evidence/m08-{phase}-result.json`:

| Phase | SHA-256 result |
|---|---|
| dump | `691fe6eaf934bd881a6992893f599b3d8a24c02b03be2ccd45b4badb81109f2d` |
| fault | `256a49eed1f7cc426085640d5417c4a8b3a27bbb62d031120f8079b212041033` |
| restore | `b027549002143e75e405f69e1e7f294d23025c24af9b6f157b9e93646bea0b4f` |
| forward | `ba8f5b63c4f1f75e29871db7c2d98af3a3deb9d4e4c67285862dc508bc600a53` |
| verify | `bec6af9c742278c6ddbb1fb546c20ac7f9cb98e3e43637c3a0b25fa50ca8273d` |

Sanitized index trong workspace: `.runtime/b13-recovery-final-summary.json`. State giữ metadata baseline88/330/22 phục vụ guard; số cuối99/331/23 lấy từ `result_file` phase verify có SHA đã kiểm, không suy từ các field baseline. Private SQL, partial canonical, state history và evidence được giữ; không xóa datadir hoặc dùng lại schema này cho fixture khác.

## Runbook đã thực hiện

Các lệnh sau được chạy tuần tự từ gốc repository, đợi terminal thành công từng phase. Helper bị ràng buộc vào owner/handoff/checksum của đúng diễn tập này; **không chạy lại dump/fault/restore trên đích đã VERIFIED**. Diễn tập mới phải provision owner/schema/account/private root mới và chốt baseline mới.

```text
rtk proxy W:/PhuocCho/.runtime/php84/php.exe .runtime/b13-m08-ddl-recovery.php dump
rtk proxy W:/PhuocCho/.runtime/php84/php.exe .runtime/b13-m08-ddl-recovery.php fault
rtk proxy W:/PhuocCho/.runtime/php84/php.exe .runtime/b13-m08-ddl-recovery.php restore
rtk proxy W:/PhuocCho/.runtime/php84/php.exe .runtime/b13-m08-ddl-recovery.php forward
rtk proxy W:/PhuocCho/.runtime/php84/php.exe .runtime/b13-m08-ddl-recovery.php verify
```

Phép verify cuối là tiến trình độc lập chỉ đọc, không import, migrate, recover job hoặc sửa fixture. Proof này xác nhận lịch sử core không mất khi phục hồi/nâng cấp M08; không thay thế backup production, proof service manager, bộ ảnh/khóa hoặc nghiệm thu B14–B19.
