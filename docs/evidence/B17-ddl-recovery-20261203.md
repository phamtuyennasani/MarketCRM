# B17 — khôi phục M11 và backup có dữ liệu kiểm đếm/bàn giao

Ngày 03/12/2026. **Hai diễn tập thực đều PASS:** (1) M10 có lịch sử tài chính → dump → lỗi sau CREATE M11 đầu tiên → DROP/import → forward M11; (2) M11 có closed count, bàn giao nhận một phần và nộp tiền thực nhận một phần → dump → DROP/import → đối chiếu nguyên trạng. MySQL 9.6.0, InnoDB/native FK, sandbox riêng slot `schema`, port 13316. Không sử dụng DB dev hoặc schema của agent khác.

Đây là bằng chứng khôi phục schema và dữ liệu của fixture cục bộ, không thay source gate B17, nghiệm thu toàn workflow, public B19 activation hoặc quy trình recovery production. Không đánh dấu checklist từ tài liệu này. Bằng chứng/schema B16 và 26 migration trước M11 giữ nguyên byte.

## Baseline hợp lệ được tạo bằng lệnh thật

Trước chuẩn bị, chụp canonical của sandbox đang có vào artifact riêng; không kế thừa DB cuối của corruption test làm baseline hợp lệ. Sau đó chỉ dựng lại schema sandbox thuộc lease: gỡ named FK, DROP bảng với FK1 rồi gọi `migrate` thông thường. Không gọi `migrate:fresh`, không seed DB dev, không viết lại ledger/claim để dựng kết quả.

Fixture chuẩn bị gọi action/CommandRunner thật, có token khi workflow yêu cầu:

1. B07 tồn đầu 38 kg, stock count/phê duyệt/chốt ca thật; B13 nợ đầu 1.000.000đ.
2. Internal `CashOpeningCommand` mở quỹ 0, funding đã xác nhận 100.000đ. Metadata ACTIVE/quyền/catalog dùng test helper hiện có; đây không chứng minh public activation B19.
3. Checkout WHOLESALE 400.000đ: paid 250.000đ, credit 150.000đ; thu nợ 200.000đ rồi duyệt sửa số thu hiệu lực thành 100.000đ.
4. Checkout RETAIL 40.000đ; duyệt sửa số nhận hiệu lực thành 140.000đ với recipient reference đã xác minh, tạo CORRECTION obligation 100.000đ.
5. Reserve intent 40.000đ, thực chi 30.000đ và xác nhận phần còn lại chưa giao. Obligation paid 30.000đ/remaining 70.000đ/reserved 0; quỹ 560.000đ, nợ 1.050.000đ.

Fixture **1 test / 22 assertions PASS**. Trước dump, năm bộ reconcile đạt. Sáu bảng M11 còn rỗng, không có typed source/event M11: gọi production **empty-M11 down đúng guard**, giữ toàn bộ lịch sử M10, rồi gỡ migration row M11. Baseline vật lý là 26 migration; không chạy ordinary application read trong checkpoint thiếu M11.

Baseline có **112 bảng / 355 dòng / 26 migration**: 2 sales, 3 payment_receipts, 2 settlement snapshots, 4 receivable entries, 6 cash events, 2 settlement corrections/postings, 1 refund obligation, 1 payout intent và 1 payout. Toàn schema có 386 FK/185 CHECK, orphan 0/violation 0.

## Owner, native FK và cách restore

- Private root `.runtime/b17-m11-recovery-20261203` mode 0700; SQL/JSON/log mode 0600, Git ignored. Kiểm cuối: **0 path mở quyền group/others**, **0 client `.cnf` tạm**. Chỉ metadata/hash xuất hiện trong Git.
- Restricted account có global USAGE và grant đúng sandbox, không GRANT OPTION/quyền quản trị/schema khác. Guard kiểm port, server UUID, account, owner/state/hash, native FK, SQL scope và physical `TestSandboxLease`; kiểm lease trước từng DROP.
- Owner manifest khóa 27 migration + 4 helper/fixture = 31 file; extension phục hồi CHECK có hash riêng bên dưới. So sánh 26 migration trước M11: **0 mismatch**. Không đổi global server, không restart server, không nới guard hoặc production down.
- **`foreign_key_checks=1` suốt diễn tập**. Trước DROP, gỡ đúng named FK trong schema thuộc lease, sau đó DROP bảng. Native constraints được dựng lại và kiểm toàn dữ liệu sau import.
- Raw mysqldump giữ nguyên byte, gồm các dòng toggle FK/UNIQUE chuẩn của mysqldump nhưng **không thực thi các dòng toggle đó**. Stream dẫn xuất có hash riêng: bỏ đúng toggle chuẩn và tách FOREIGN KEY khỏi CREATE. Pass 1 import cấu trúc/dữ liệu, giữ CHECK/UNIQUE; pass 2 chạy native `ALTER TABLE ADD CONSTRAINT ... FOREIGN KEY ...` với FK1 để kiểm dữ liệu đã nạp.
- Trong pass 1 chưa tồn tại các FK vừa tách; FK1 không có nghĩa mọi constraint đã hiện diện trong lúc nạp. Sau pass 2 toàn bộ native FK được thêm lại và quét orphan. Cả hai client connection khởi tạo FK1 và log đọc lại FK1 trước/sau; raw/derived SQL đều qua `SqlScopeGuard`.

### Dựng lại CHECK chính xác từ dump gốc

Lần restore đầu đã nạp đúng toàn bộ dòng, migration, index và FK nhưng strict canonical **chưa đạt**: MySQL 9.6 rebuild bảng khi ADD FK chuẩn hóa literal charset introducer trong CHECK từ `_utf8mb4` thành `_ascii` theo charset cột, ảnh hưởng 45 bảng. Artifact `failed-restore-canonical.json` được giữ; không bỏ qua khác biệt hoặc đổi cách canonical so sánh.

Extension private đã review `.runtime/b17-reconstruct-checks.php` kiểm owner/state/raw-dump SHA; yêu cầu row/migration/object/non-CHECK metadata khớp và CHECK chỉ lệch introducer charset. Sau đó trích đúng named CHECK từ dump gốc, native DROP/ADD CHECK theo từng bảng với FK1/lease và kiểm dữ liệu hiện hữu. Không sửa dòng tài chính, không sửa migration cũ, không import lại mù quáng. Sau extension, **full canonical khớp tuyệt đối**, gồm định nghĩa CHECK. Cùng bước này áp dụng cho populated restore.

Extension là một bước recovery thực có artifact/hash riêng, không được mô tả là restore tự động đạt ngay lần đầu. Thời gian `restore-result.elapsed_ms` chỉ đo bước dựng lại CHECK, không phải tổng thời gian DROP/import hoặc RTO. Raw dump nguồn vẫn nguyên byte.

## Diễn tập 1 — partial M11 rồi khôi phục M10 và forward

Các phase chạy riêng bằng `scripts/php.sh .runtime/b17-m11-recovery.php <phase>`; thành công xác nhận bằng result JSON và chained state, không chỉ exit code.

| Phase | Bảng / dòng / migration | Kết quả thực |
|---|---|---|
| baseline | 112 / 355 / 26 | Lịch sử lệnh thật; guarded empty-M11 down; 386 FK/185 CHECK đạt |
| dump | 112 / 355 / 26 | Dump mới 493.906 byte; SQL scope 855 statement đạt; nguồn không đổi |
| fault | 113 / 355 / 26 | Fault sau CREATE `cash_counts` đã commit; chưa có M11 migration row hoặc `cash_handovers` |
| restore | 112 / 355 / 26 | DROP thực, import stream từ chính dump đã chốt, ADD FK và CHECK; full canonical bằng baseline |
| forward | 118 / 356 / 27 | M11 chạy một lần; mọi cột/dòng lịch sử cũ và 26 migration row giữ nguyên; sáu bảng mới rỗng |
| verify | 118 / 356 / 27 | 5 payment sources, 3 receipt chain, 5 reconcile đạt; 446 FK/206 CHECK đạt; mutation 0 |

Fault `B17_M11_RECOVERY_INJECTED_AFTER_FIRST_CREATE` được listener ném sau CREATE đầu tiên, không phải exception trước DDL. Mọi cột/dòng cũ và migration rows vẫn bằng baseline trước fault. Recovery dùng DROP/import thật; không dùng migration dựng lại baseline thay cho backup.

Forward không tổng hợp count/handover/remittance từ ca CLOSED cũ hoặc tạo nguồn quỹ giả. Full integrity sau forward: **446 native FK / 206 enforced CHECK, orphan 0, violation 0**.

Canonical digest baseline/restored: `1e88a327375c9b62c7bd560b0f425dff0488125ce1e2dde6439bb718ade23769`.
Canonical digest partial: `e235d7df5516c3fa816039d1dfd6818ffa5f1afc7c45e7884ac8a2e5b7660a84`.
Canonical digest forward/verify: `2154bc16025a1190fb8b0e52e1a00015d37dc454283b9bcad943f853687a1fe9`.

## Diễn tập 2 — backup/restore M11 đã phát sinh dữ liệu

Tiếp nối DB đã forward/verify, không reset hoặc viết lại chứng từ. Fixture B17 **1 test / 14 assertions PASS**:

- Tạo remittance reservation 100.000đ; actual recipient xác nhận nhận 60.000đ, lý do/xác nhận rõ 40.000đ còn lại chưa giao. Quỹ còn 500.000đ, pending outgoing 0.
- Paired cash count + stock count được duyệt/chốt thật: counted 500.000đ, difference 0; cash session CLOSED. Lifecycle không tăng financial version/event sequence.
- Tạo immutable SENT NEXT_SHIFT allocation 500.000đ; cùng keeper nhưng có xác nhận recount rõ ràng. Nhận thực tế 300.000đ, outstanding 200.000đ; tạo nguồn HANDOVER_RECEIPT 300.000đ chưa sử dụng.
- CORRECTION obligation vẫn remaining 70.000đ/reserved 0, không chặn count vì không có payout intent chưa giải quyết. Không downgrade M11 đã populated.

Snapshot mới có **118 bảng / 420 dòng / 27 migration**. Năm trong sáu bảng M11 có dữ liệu; `cash_handover_resolutions` rỗng. Đây không là bằng chứng đã đi qua mọi trạng thái B17.

| Phase | Bảng / dòng / migration | Kết quả thực |
|---|---|---|
| populate | 118 / 420 / 27 | Actual remittance/count/close/allocation/partial receipt; toàn integrity đạt |
| populated-dump | 118 / 420 / 27 | Dump riêng 616.450 byte; SQL scope 902 statement đạt; source canonical không đổi |
| populated-restore | 118 / 420 / 27 | DROP thực toàn schema thuộc lease → structure/data → 446 native FK → exact original CHECK; canonical bằng populated |
| populated-verify | 118 / 420 / 27 | 5 payment sources, 3 receipt chain; 1 count/1 handover/1 movement origin độc lập đạt; 5 reconcile và toàn integrity đạt; mutation 0 |

Canonical digest populated/restored/verify: `582cbf8140fde5dc84f5a5739460ce9e6e103f30e6b728860012f6be051979f2`.

## Kiểm chứng cuối chỉ đọc

Tiến trình verify mới đặt cả primary/report session `TRANSACTION READ ONLY`; listener từ chối DML/DDL và canonical trước/sau giống nhau. `PaymentSourceProof` kiểm 3 POSTED receipt + 2 settlement snapshot; `ReceiptCreationState`/`EffectiveReceiptState` kiểm cả 3 receipt chain có B15 correction và payout progression thật.

`CashCountState`, `CashHandoverOrigin` và remittance source proof kiểm origin B17 populated. Nguồn HANDOVER chưa sử dụng vẫn được kiểm receipt origin; `uses()` tách khỏi current reservation, không tạo vòng lặp target session. `crm:reconcile-inventory`, `crm:reconcile-receivables`, `crm:reconcile-cash`, `crm:reconcile-settlement-corrections`, `crm:reconcile-refunds` đều PASS. Toàn schema **446 FK/206 CHECK, 0 orphan/0 violation**, recorded mutations **0** ở cả hai final verify.

State cuối **POPULATED_VERIFIED**. Sandbox giữ fixture này để bàn giao điều phối; private artifact vẫn nguyên nếu DB được dùng lại. Diễn tập mới cần owner/root/baseline mới. Bằng chứng này không đưa dữ liệu CRM thật hoặc SQL vào Git.

## Checksum artifact private

Các hash file bên dưới khác compact canonical digest. File ở `.runtime/b17-m11-recovery-20261203` trừ helper/migration ghi rõ.

| Artifact | Byte | SHA-256 |
|---|---:|---|
| `sql/m10-before-m11.sql` | 493.906 | `52faf95735a4a97ec7f7522d41221679925fb2ce60965455dc40af0c9df04b6a` |
| `sql/baseline-structure-data-fk1.sql` | 420.742 | `4142c4d4fb1fc29d2e944dc11edc4fb7f5208783cfcb93bcb92a7237724d2596` |
| `sql/baseline-native-foreign-keys.sql` | 87.178 | `4c541aabcc16f211d6ede5d5dcefe240798e8000b5f5df9e99bc086ddfabfece` |
| `sql/baseline-original-checks.sql` | 85.668 | `5f7cdf65df86bddaca9b06d3b8cf773cdd573e19ec1855c8960b544710032537` |
| `evidence/baseline-canonical.json` | 2.054.541 | `1e526ea81f8cff7b65a65744f295e576bbafe947ab8d1e30f40a82ce021b70bc` |
| `evidence/failed-restore-canonical.json` | 2.054.169 | `27652eaeea3ba96b827e7825d38c3690954bab2c25458058283863a95566ce4b` |
| `evidence/restored-canonical.json` | 2.054.541 | `1e526ea81f8cff7b65a65744f295e576bbafe947ab8d1e30f40a82ce021b70bc` |
| `evidence/forward-canonical.json` | 2.312.641 | `8ed2c624770ab724d2d6becc21c79539d8b649ab24773e101b978f703e320f5b` |
| `evidence/verify-canonical.json` | 2.312.641 | `8ed2c624770ab724d2d6becc21c79539d8b649ab24773e101b978f703e320f5b` |
| `sql/m11-populated.sql` | 616.450 | `9e9db4500eecec5156079379932bc56cc3fcae286086897b315e13c3688d069d` |
| `sql/populated-structure-data-fk1.sql` | 532.954 | `afec0f6e5b242a16c4e74aef4a08ea6e591c5a98de968e8161c1a613dd8f4f01` |
| `sql/populated-native-foreign-keys.sql` | 99.555 | `baba667e86a586777f5b8bf98033b6734ab5b5da330c44f13c3e73c37e01ac8d` |
| `sql/populated-original-checks.sql` | 99.063 | `0b91a77db02334428e208f62e4d69ceeb5bcb2f18a3d13f1182092a1dc031b03` |
| `evidence/populated-canonical.json` | 2.312.642 | `201c46edb85a0c8eb324b178fddeab86e502653f9a4f9874e4db94fb4cecc943` |
| `evidence/populated-restored-canonical.json` | 2.312.642 | `201c46edb85a0c8eb324b178fddeab86e502653f9a4f9874e4db94fb4cecc943` |
| `evidence/populated-verify-canonical.json` | 2.312.642 | `201c46edb85a0c8eb324b178fddeab86e502653f9a4f9874e4db94fb4cecc943` |
| `evidence/baseline-fixture-junit.xml` | 575 | `b3f41f4d6bcd8780b9a80a22e62725e723b13486db05d04823b9c4b4012cdc6d` |
| `evidence/populate-fixture-junit.xml` | 587 | `8bc4c4c4072b053c2fa017cfc9ac69e387069e5d02cedb146258111f82e41a86` |
| `state.json` | 313 | `18d2ccae1dd0ed57daeebc8e573143f4d1759445a09e4ab649992173f0c524aa` |

| Phase result JSON | SHA-256 |
|---|---|
| baseline | `470f7f8c82850797d4fcc033d7a94d4f9c4e6f12bef1fddc47395cdd21fe7c40` |
| dump | `fa45077b63b1bfe0ff5bbbd4b244298c2eac06b135445817702cfa3fe61bd83a` |
| fault | `2b592e114b6dda7223167c0257a8ed5fc3669369c57fe45c83ab20acb65f3d6f` |
| restore | `b5e0be30efabf0b3ab2f5d36127be51f772e9f2c2583fa7aaf7dbde464a21aa7` |
| forward | `87ff46d7a9d8a665af9a006b19cf4deb0920c9685a0e6b6e6b1edaf20866058b` |
| verify | `52c101f3f6e2dbc4972b079fd012ea79a7ba5b3655781c48b687ffc7150bd4fe` |
| populate | `e86dbd6c332b0686edd39f2296e9003df2140b8d8c60e091bd17b4a86b95a25b` |
| populated-dump | `68ed5c0a07405fa358e646d43e95ac3cc2f2db70a68985e2033d3c53ba3759b8` |
| populated-restore | `11136189b78126de4f085fa4ee8d95f060cc3ee4c8eb6cc5c223b5b5539afe1c` |
| populated-verify | `e337bc2e1a0f0a9dcc9771776922e97ff796971af86b0377d2474520297ee737` |

| Helper / migration | SHA-256 |
|---|---|
| `.runtime/b17-m11-recovery.php` | `334d045adca4542fb179dbdba2b555e4d920bbbadde5ac86f52ac56195626eca` |
| `.runtime/b17-native-sql.php` | `e5420e181cbadba6d7e276c6ec84b9f46ebf3559e3d81817db2d04222f21dc45` |
| `.runtime/B17RecoveryBaselineTest.php` | `46681c8cf5be1e6f29254c336b806baac478f6a918c800465d71d5cec0d438e3` |
| `.runtime/B17RecoveryPopulatedTest.php` | `278441511e1734329cd018d6c2e18613a38ec70989a6de4fc99b94bd17df1bf6` |
| `.runtime/b17-reconstruct-checks.php` | `c19c96c7f9fb05c6f73f153271b676b55253924880fb236c574f03cf86f3fe7a` |
| `backend/database/migrations/payments/2026_12_03_040000_create_cash_close_tables.php` | `ced1e96687ba44ee4d3f8d5229ea6030898aed9124d6dbd1cc8d316bfe509acd` |
