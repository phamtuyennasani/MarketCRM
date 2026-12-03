# B17 — schema M11, math và nguồn bàn giao

Ngày 03/12/2026. Bằng chứng kiểm thử cục bộ theo phạm vi dưới đây; không thay source gate toàn B17, nghiệm thu API/UI, B19 activation hoặc production. DB feature tests dùng slot `schema`, MySQL 9.6.0 port 13316, InnoDB/native FK bật; không dùng DB dev.

## Schema và nâng cấp

`2026_12_03_040000_create_cash_close_tables.php` bổ sung sáu bảng kiểm đếm, nộp tiền giữa ca và bàn giao, typed FK của `cash_sources`/`cash_events`, cùng composite key cho close snapshot. Không suy diễn hoặc backfill chứng từ kiểm đếm/bàn giao từ lịch sử cũ. Version kiểm đếm tách khỏi version/sequence tài chính của cash session.

- `SchemaTest` + `SchemaUpgradeTest`: **21 tests / 146 assertions PASS**; artifact `backend/storage/logs/b14-b17-schema-native-final-junit.xml`.
- Kiểm native FK1, regular-column targets, immediate staging/finalization, scope và typed null bypass; số tiền thực nhận, phương trình accepted/documented/outstanding, parent RETAINED depth, actor chính xác, MANAGER không có cash source.
- Kiểm model immutable sau POSTED/SENT, lưu nguồn/cutoff không bị viết lại, downgrade từ chối mọi lịch sử trước DDL, kể cả DRAFT/zero-value history.
- Populated physical M10 fixtures kiểm giữ nguyên toàn bộ cột/dòng cũ và migration rows khi forward M11; empty M11 down trả lại CHECK/cột cũ; không tạo count giả cho phiên quỹ CLOSED cũ.
- Fault test trong suite chỉ chứng minh partial DDL có thật. **Nó không phải bằng chứng restore dump**; diễn tập dump/import riêng được ghi ở tài liệu recovery B17.

Migration M11 SHA-256 tại lần schema run: `ced1e96687ba44ee4d3f8d5229ea6030898aed9124d6dbd1cc8d316bfe509acd`. So sánh 26 migration đã chốt trước M11: **0 mismatch** (`.runtime/b17-original-migrations.json`).

## Math và chứng minh nguồn

Math copy từ `drafts/b17/math`, chuyển namespace vào app; byte của archive draft giữ nguyên. Lần kiểm tích hợp đầu **56 tests / 144 assertions PASS**, artifact `backend/storage/logs/b17-math-junit.xml`. Lần này có trước bổ sung wide aggregate của root; kết quả cuối sau bổ sung thuộc regression/source gate do root ghi riêng.

`CashHandoverSourceProof` tách `receipt()`/`fundingReceipt()` (nguồn immutable) khỏi `uses()` (lần sử dụng đã commit). Reader không gọi current reservation của phiên quỹ đích, tránh vòng lặp chứng minh nguồn. Preflight ancestry chặn cycle trước recursive origin; diễn biến quỹ đích không làm đổi kết quả FUNDING lịch sử.

`HandoverSourceProofTest`: **14 tests / 53 assertions PASS**, artifact `backend/storage/logs/b14-b17-handover-source-final-junit.xml`:

- Actual commands tạo closed count, SENT allocation, actual NEXT_SHIFT receipt; unused source đọc không mutation và MANAGER receipt không đủ điều kiện funding.
- Same-keeper NEXT_SHIFT bắt buộc xác nhận recount; nguồn dùng đúng một lần cho OPENING hoặc FUNDING.
- Full original request hash/result được dựng lại; một cash event về sau không làm lệch kết quả funding trước đó.
- Applied B15 cash correction trước FUNDING được tính vào financial version nhưng không tăng cash-event sequence; vector đạt version 4/sequence 3.
- Sáu raw SQL corruption vectors trên claim/use, receive claim tamper, sai điểm/phiên nguồn và structural ancestor cycle đều bị từ chối, không phát sinh write. Đây là kiểm phát hiện corruption có đặc quyền, không mô tả khả năng sửa committed rows từ HTTP.

OPENING fixture gọi internal `CashOpeningCommand` có CommandRunner thật. Public cash activation B19 chưa được chứng minh bởi fixture này. Catalog/quyền và ACTIVE cutover metadata dùng helper kiểm thử hiện có.

Scoped PHPStan level 7 (cache riêng, 1 GiB) cho 20 file schema/model/math/source/test ban đầu: **0 errors**; scoped Pint PASS. Private inventory `.runtime/b17-owned-source.json` giữ hash lịch sử của lần này; không phải full B17 source manifest.

## Kiểm thử checkpoint cũ khi M11 có FK phụ thuộc

Chỉ thay đổi test/hỗ trợ test, không thay migration đã áp dụng. `CashCloseSchemaCheckpoint` yêu cầu database guard, physical lease, ngoài transaction và FK1; gọi đúng production down của M11 khi sáu bảng rỗng, lưu/xóa rồi phục hồi nguyên id/batch migration row. Các test hạ cấp M09/B15/M10/B08 gỡ M11 trước, dựng lại parent rồi M11; normal B08/M09/B15 restore trong `finally`. Upgrade M10 phục hồi original repository row trước M11 để giữ đúng thứ tự phụ thuộc khi rollback.

- Full profile, 7 file: **45 tests / 371 assertions PASS**, `backend/storage/logs/b14-b17-legacy-down-final-junit.xml`.
- Sau bổ sung assertion phục hồi exact M10 repository identity/batch, chạy lại `Refunds/SchemaUpgradeTest`: **3 tests / 35 assertions PASS**, `backend/storage/logs/b14-b17-legacy-repository-final-junit.xml`.
- Core profile, `Core/SaleReturns/DownMigrationTest`: **1 test / 18 assertions PASS**, `backend/storage/logs/b14-b17-sale-return-down-core-junit.xml`.
- Scoped PHPStan 5 file legacy/helper: **0 errors**; Pint PASS. Kiểm thử history-blocking vẫn giữ nguyên và không skip; không tắt FK để vượt constraint.

Inventory full45: `Core/SaleReturns/DownMigrationTest` 1; `Payments/Checkout/SchemaTest` 16; `Payments/Corrections/SchemaTest` 17; `Payments/Refunds/SchemaUpgradeTest` 3; `Core/Transfers/DownMigrationTest` 3; `Core/TransferResolutions/DownMigrationTest` 2; `Core/TransferResolutions/CompensationDownMigrationTest` 3. Exact method IDs lưu private `.runtime/b17-legacy-down-targets.json`; JUnit là nguồn kiểm tra riêng từng case, không cộng các lần chạy lặp thành số test duy nhất.

M10 fault case cố ý giữ partial DDL và giao cho guarded test-harness cleanup sau assertion, không gọi blind forward trên partial schema hoặc mô tả cleanup đó là restore backup. Các historical upgrade test khác đã dùng explicit migration paths cho checkpoint M08/M09/B15 nên không cần thay source.
