# B15 — diễn tập phục hồi migration từ M09 có dữ liệu thực

Ngày 03/12/2026. **Baseline → dump → partial DDL → restore → forward → independent verify đều PASS, từng CLI exit0.** MySQL 9.6.0 tại macOS, native InnoDB FK bật, schema riêng `crm96_b14_schema_test`, port13316. Dump được tạo mới từ baseline M09 của lần diễn tập này; không dùng lại SQL/artifact B14-M09 hoặc coi partial-DDL test là phép phục hồi.

Đây là bằng chứng **phục hồi migration B15**, chưa phải source gate đầy đủ hay nghiệm thu các workflow duyệt/sửa B15. Các action B15 vẫn đang được hoàn thiện trong lúc diễn tập. Không đánh dấu checklist từ tài liệu này; không sửa application, migration M08/M09 hoặc framework backup để thực hiện diễn tập.

## Phạm vi và guard

- Private root `.runtime/b15-ddl-recovery-20261203`, mode0700; SQL, JSON, log, helper/fixture và client option file owner-only0600. Toàn bộ private root/helper/fixture nằm trong Git ignore; repository chỉ nhận báo cáo metadata/checksum này. Kiểm ACL cuối không thấy file/directory mở cho group/others và không còn client `.cnf` tạm.
- Chỉ dùng account hạn chế của slot `schema`: global `USAGE` cùng grant đúng schema này, không có `GRANT OPTION`, quyền quản trị hay grant schema khác. Không dùng/sửa DB dev, slot `commands`/UI/concurrency, `.env`, global server hoặc restart MySQL.
- `APP_ENV=testing`, `CRM_SCHEMA_PROFILE=full`; tạo checkpoint tường minh core + M08 + M09. `CRM_PAYMENTS_ENABLED=false` ngoài fixture; fixture bật runtime qua test activation metadata đã có. Cache/storage riêng dưới private root, không chạy worker/scheduler.
- `TestDatabaseGuard` và `TestSandboxLease` xác minh native FK, schema allowlist, port, server UUID, account và quyền sở hữu database vật lý. Lease dùng dedicated PDO; kiểm lại trước từng DROP. Không nới guard/lease để chạy fixture, DDL hoặc restore.
- Private owner manifest giữ hash core migrations, M08, M09, B15 và helper/fixture giữa từng phase. Đây là phần mở rộng **chỉ trong helper diễn tập**, không mở rộng manifest/framework backup sản phẩm và không freeze toàn bộ application đang thay đổi. Sai state, owner, schema source hoặc helper hash bị từ chối.
- Các phase nghiệp vụ/verify giữ session FK1. Chỉ connection DROP tạm FK0 rồi trả FK1 trong `finally`; client import riêng dùng cặp FK tắt/bật chuẩn của mysqldump. Không đổi global FK.

## Baseline M09 thực

Private fixture `.runtime/B15RecoveryFixtureTest.php` chạy **1 test / 17 assertions PASS** và giữ nguyên committed rows để dump. Mọi chứng từ dưới đây được tạo qua action/command thật với preview token khi yêu cầu; không dùng raw schema fixtures để giả lập receipt hoặc ledger.

- Tồn đầu SELLABLE38kg trên hai lô; ca STOCK_ONLY bán sỉ FIFO12kg/180.000đ, có hai dòng phân bổ; kiểm kê, phê duyệt và chốt ca có snapshot thật. Còn26kg trước ca tiền.
- `PostOpeningReceivable` ghi nợ đầu1.000.000đ, account READY và entry OPENING thật.
- Xác nhận hai nguồn tiền quản lý100.000đ/25.000đ; mở phiên quỹ100.000đ rồi funding25.000đ, projection125.000đ, có source use và OPENING/FUNDING event thật.
- Checkout B14 bán tiếp10kg/400.000đ, nhận250.000đ: snapshot bất biến paid250.000đ / credit150.000đ, receipt/component CURRENT_SALE và cash event thật. Tổng nợ thành1.150.000đ; kho còn16kg.
- `CollectDebt` nhận500.000đ vào nợ chung: receipt/component DEBT_COLLECTION, debt entry âm và cash event thật; nợ cuối650.000đ, quỹ875.000đ. Snapshot paid/credit của đơn trước không bị viết lại.
- Baseline có **102 bảng / 306 dòng / 24 migration**, hai POSTED receipt, hai component, một settlement snapshot, ba receivable entry và bốn cash event. Quét **320 FK / 163 CHECK**: orphan0, violation0.

Metadata cutover ACTIVE được tạo bằng test helper B19 hiện có để dùng ca tiền; không coi đây là diễn tập kích hoạt production. Đơn legacy STOCK_ONLY vẫn chưa có settlement/receipt B14.

## Chuỗi thực thi

Đã chạy từ gốc repository, chờ exit0 từng phase:

```text
scripts/php.sh .runtime/b15-ddl-recovery.php baseline
scripts/php.sh .runtime/b15-ddl-recovery.php dump
scripts/php.sh .runtime/b15-ddl-recovery.php fault
scripts/php.sh .runtime/b15-ddl-recovery.php restore
scripts/php.sh .runtime/b15-ddl-recovery.php forward
scripts/php.sh .runtime/b15-ddl-recovery.php verify
```

| Phase | Bảng / dòng / migration | Kết quả | `elapsed_ms` |
|---|---|---|---:|
| baseline | 102 / 306 / 24 | Action B14 thật; canonical và integrity M09 PASS | 436.570 |
| dump | 102 / 306 / 24 | Dump mới; SqlScopeGuard PASS; canonical nguồn trước/sau bằng nhau | 1,752.416 |
| fault | 103 / 306 / 24 | Dừng sau CREATE đầu tiên đã commit; chưa ghi migration B15 | 432.867 |
| restore | 102 / 306 / 24 | DROP + mysql import đúng dump; canonical khớp baseline từng byte | 2,442.130 |
| forward | 109 / 307 / 25 | B15 đầy đủ; 7 bảng mới rỗng, toàn bộ lịch sử M09 giữ nguyên | 1,957.869 |
| verify | 109 / 307 / 25 | Tiến trình riêng chỉ đọc; 3 reconcile + FK/CHECK PASS | 1,095.776 |

Thời gian phase đo sau bootstrap/guard/lease, trước xuất artifact; baseline không gồm child PHPUnit tạo fixture (9.820ms). Đây không phải wall-clock CLI hoặc cam kết RTO/RPO production.

Dump `sql/m09-before-b15.sql` có **370.382byte / 776statement**, qua `SqlScopeGuard`; canonical nguồn trước/sau dump giống nhau. Fault `B15_RECOVERY_INJECTED_AFTER_FIRST_CREATE` ném ngay sau CREATE `settlement_correction_roots` đã commit. Supporting unique index ở `payment_receipts` và `receipt_components` đã tồn tại; chưa có `settlement_corrections`, chưa có migration B15. Toàn bộ cột cũ của101bảng ngoài `migrations` và24migration row giữ nguyên qua partial DDL.

Restore xác minh path/ACL/SHA/byte, SQL scope và đúng partial inventory trước khi DROP. Không có FK chéo schema. Sau khi DROP toàn bộ inventory đã chốt dưới lease, target phải rỗng; MySQL client nhập chính SQL dump đã lưu. **Canonical sau import khớp baseline từng byte**, gồm rows, DDL, constraint/index metadata, migrations và object inventory. Không dùng `migrate:fresh` thay cho restore; fixture reset chỉ thuộc bước tạo baseline ban đầu.

Forward chạy đúng migration B15 một lần sau restore. Bảy bảng mới đều rỗng; không backfill root, anchor, correction, effect, refund source hoặc obligation. 24migration row cũ nguyên vẹn, chỉ thêm row B15; mọi cột cũ của101bảng giữ nguyên row count/hash. 98schema bảng cũ không đổi; `payment_receipts`, `receipt_components`, `receivable_entries` đổi đúng cấu trúc B15; `migrations` đổi AUTO_INCREMENT sau khi thêm row.

## Kiểm chứng độc lập chỉ đọc

Verify là tiến trình CLI mới sau forward; đặt `mysql` và `mysql_report` session transaction READ ONLY, listener từ chối DML/DDL. Không import, migrate hoặc sửa dữ liệu trong verify.

- `PaymentSourceProof` kiểm hai POSTED receipt và một settlement snapshot B14 thật; provenance/result/typed source links hợp lệ.
- `FullPaymentInformation` vẫn trả legacy `UNKNOWN_PRE_CUTOVER`; đơn checkout giữ `PARTIALLY_PAID`, không suy lại trạng thái thanh toán từ nợ chung sau collection.
- `crm:reconcile-inventory`, `crm:reconcile-receivables`, `crm:reconcile-cash` đều exit0, private log riêng. Đây là đối soát trên lịch sử stock, nguồn tiền/quỹ và thanh toán có dữ liệu dương, không chỉ bảng rỗng.
- `DatabaseSnapshot::integrity` quét tất cả **356 FK / 175 CHECK**, orphan0, violation0. CHECK lấy từ exact named `SHOW CREATE TABLE` qua parser sẵn có và yêu cầu `ENFORCED=YES`.
- Canonical trước/sau read/reconcile giống nhau; mutation0. State cuối `VERIFIED`,109bảng/307dòng/25migration. Mỗi phase result bất biến; state temp+rename giữ owner/result hash và hash state trước.

## Checksum artifact

Mọi artifact trong bảng dưới private root, trừ helper/fixture ghi rõ. SHA là hash byte của file, khác compact canonical digest trong phase result. Không đưa SQL hoặc log private vào Git.

| Artifact | Byte | SHA-256 |
|---|---:|---|
| `evidence/baseline-canonical.json` | 1,533,185 | `04af15465380fc3a2e624966faa59a32ca8c02e522cc0180f5acf2b988060b48` |
| `sql/m09-before-b15.sql` | 370,382 | `46a1ad4c70370030f354cfa25356aa125499c86665458a744fd138602059b660` |
| `evidence/partial-canonical.json` | 1,545,365 | `f5bf3b9064ce504b713e50a064fc40563c073e7b5059f81a85ebadf75b97e5d2` |
| `evidence/restored-canonical.json` | 1,533,185 | `04af15465380fc3a2e624966faa59a32ca8c02e522cc0180f5acf2b988060b48` |
| `evidence/forward-canonical.json` | 1,814,827 | `69a03a42a742849aead55fef9717db0c28e414895767a20b7cf17f35f7e176fb` |
| `evidence/verify-canonical.json` | 1,814,827 | `69a03a42a742849aead55fef9717db0c28e414895767a20b7cf17f35f7e176fb` |
| `fixture.json` | 1,062 | `73d81dcbe0fc35be819b851dbd7d2670f1045eeb6b5662f5f1b6e41958b61c56` |
| `owner.json` | 4,588 | `e35768c984ab97f43723854f83f2b5d671337df0fa19031cc4abdd5982cb2599` |
| `state.json` | 293 | `430b8899ed746987552ce6ea8425278195a8ca9f46cf581a4932b5e60d1755e3` |
| `.runtime/b15-ddl-recovery.php` | 19,063 | `25f32c43cd10c74c2906642b39f076cd82d280168751ed4fd81da5f235c67759` |
| `.runtime/B15RecoveryFixtureTest.php` | 4,697 | `cf5ded8b2fca90055e9d752ccee9c5b15b499c0d0d97dc781c1af178e016f098` |

Migration đã chạy: [2026_12_03_020000_create_settlement_corrections_tables.php](../../backend/database/migrations/payments/2026_12_03_020000_create_settlement_corrections_tables.php),34.780byte, SHA-256 `9f32dfe02b2853a4ab6a39dfc1c966739166cf46b8e4d4b36f63c2f9e8f7e2fd`.

Protected M08 SHA `e2adef1abaab1e9c2ec460e03cf2d8f0cb5d86f2c4402521e93d1694327c5a86`; M09 SHA `bed4a61b728905e16e274d0940f8e3bfb68d04dad40e2438309f329dce881f6a` giữ nguyên trước/sau chuỗi.

Phase result: `evidence/{phase}-result.json`.

| Phase | SHA-256 result |
|---|---|
| baseline | `7ec9c2d80e009badb69b9b07513683e1331d0687c6f7dfaa5303dd052dfbfe68` |
| dump | `aaa9b3d47b476baa989f252f662fb1a629de3e936a4f2ffa4b56d97192d3ed79` |
| fault | `272d2bef33747ce01c7318a123d4dae146c63807424759a6f956416febdf1ad9` |
| restore | `1d61db23fb0af0ea9030d7c1dff7689c7aed59383801e1773cce2cdc7d541191` |
| forward | `9d487e43d45e69728954b220058bcfc47403038df2dfb861a73e1194b9475858` |
| verify | `c6d7f87eb18c32ebd88763ba69417d0e3acf79c06b0a1e72370c3b35a01da2b0` |

Schema `schema` được giữ ở trạng thái VERIFIED để bàn giao; slot `commands` không được truy cập. Tái sử dụng schema slot sẽ làm mất DB kiểm chứng hiện tại, còn private dump/canonical/evidence vẫn giữ nguyên. Không chạy lại chuỗi trên owner này; lần diễn tập khác cần private root/owner và baseline mới.
