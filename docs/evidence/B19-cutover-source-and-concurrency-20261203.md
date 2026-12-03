# B19 — Cutover source, opening proof, actual upgrade và concurrency

Ngày03/12/2026. **PHAM_VI_NAY_PASS**; không tự xác nhận B19/G-CRM. Chỉ database testing riêng do runner sở hữu, MySQL9.6/native FK1; không thay `.env`, database dev hoặc dữ liệu thật. Không sửa migration đã áp dụng. Gate chung, public opening/UI/native/OpenAPI và full restore có evidence riêng.

## Phần source đã triển khai

- `Payments/Cutover`: strict normalized DTO, PrepareCutover → FreezeLegacy → ActivateCutover, CommandRunner replay/result lookup và readonly CutoverState. Ba primary claims phải khớp actor/site, payload envelope hash và toàn bộ immutable minimal result; prepare/freeze history không đổi thành ACTIVE sau bước tiếp theo. Pending exemption chỉ đúng actual CommandContext trong outer transaction.
- Lock order Calendar → Site → setting/batch → period/shift/snapshot; recheck quyền sau wait. Prepare cho site active, giữ kho vận hành. Freeze/activate cần site READY. Freeze lấy server cutoff, chứng minh latest legacy close theo kỳ (cả khi timestamp trùng), frozen JSON/cost children và committed close claim. Activate cần kỳ ACTIVE/later/unused/nonSKIPPED, sinh epoch và enabled tuple nguyên tử; không tự khởi tạo account hoặc bật global config.
- `ShiftOpeningClaim` pure helper tái dựng đúng public nested contract hoặc historical flat helper contract. Cả hash và full result phải cùng một contract, không trộn. Phiên quỹ ban đầu OPEN/version1/sequence1/balance=opening, không dùng version/state hiện tại sau COUNTING/CLOSED. Đồng bộ HandoverSourceProof, CashCountSources, CashReservationState và CashReconciliation; giữ staging ZERO guard. Historical CashOpeningCommand chuẩn hóa nguồn trước claim.
- [Manifest29 source/test files](assets/B19-cutover-source-manifest.json), SHA256 `44d91ccaf19108e4985848c691da5eeaac6f835dd4cb6c4e1bb9414130b75f14`. Paths tương đối với repository; không chứa credential.

## Kết quả cuối theo đúng phạm vi

| Artifact dưới `backend/storage/logs/` | Kết quả | SHA256 |
|---|---|---|
| `b14-b19-cutover-owned-second-junit.xml` | PASS40/305,29.713s | `4f75dd370ae1326e95eefbba3101b39dddb9900fe80e2b6f5a4e8863dbcb3118` |
| `b14-b19-cutover-upgrade-first-junit.xml` | PASS1/137,39.820s | `70ee4788a2e41f4620754357d49711cad67346354c5e923a6d9554ba07707d55` |
| `b14-b19-opening-consumers-regression-junit.xml` | PASS25/158,45.613s | `11c1eb8f54fb87908208b58d03605cc058a20018e2a50283208f242ddc03577a` |

Owned new union **41 unique IDs/442 assertions**: Workflow1, SourceIntegrity8, Atomicity3, Concurrency7, pure units21, Upgrade1. Supplementary old consumer regressions25/158 là các ID khác: Cash/Reconciliation7, HandoverSourceProof14, CountWorkflow2, Refunds/Workflow2. Không gọi union là một broad suite.

SourceIntegrity kiểm freeze khi ca còn OPEN, activation không dùng kỳ cũ, explicit READY0 khác NOT_INITIALIZED, native customer chỉ READY0 khi runtime bật, latest-period witness cùng timestamp, sửa frozen book JSON, mất cost child, sửa close result/hash, sửa historical prepare result sau activation. Atomicity3 inject lỗi sau metadata và audit INSERT thật ở cả ba phase: rollback batch/setting/audit/request claim, cùng key chạy lại thành công.

Pure units21/29 kiểm UUID/time normalization, unknown keys/malformed facts, canonical source-set ordering, public nested và legacy flat shape, original status/version sau khi source hiện tại đã CLOSED, pending/wrongactor/wrongsite/reference/hash/source-set/extraresult/laterprefix đều fail closed. Initial standalone unit artifact `b14-b19-cutover-units-first-junit.xml` PASS21/29 (SHA `9d53f049df43d3e011879d1800dd6ea960369c0b8de7f49344bc080b2416e684`) đã được bao gồm trong coherent40.

## Upgrade hai điểm thực

`TwoSiteCutoverUpgradeTest` khởi chạy child application profile **core** độc lập: migrate core22, hai điểm opening kho/wholesale sale/stock count/close bằng commands thật. Parent full chạy migrate lên28. Mọi giá trị cột core trước upgrade và22 migration rows được so exact hash; các bảng account/opening/ledger/cash/receipt vẫn rỗng ngay sau migrate.

Sau đó hai điểm prepare/freeze từ actual legacy close, xác nhận nợ đầu125000 và0, activate kỳ mới, public CASH opening0 từng điểm. Legacy sales giữ UNKNOWN_PRE_CUTOVER; khách legacy chưa được xác nhận có balance null/NOT_INITIALIZED. Điểm A checkout400000/thu250000, thu nợ50000: nợ225000, cash300000; paired stock/cash count→CLOSED và RETAINED handover300000. Điểm B vẫn OPEN. Migrate lại + replay cả ba cutover phases, hai public opens, checkout/collection sau CLOSED không thêm entries/sources/uses/events. Năm reconcile CLI PASS; worker/core và parent transaction0/FK1.

## Hai tiến trình và khóa thật

[Redacted process evidence](assets/B19-cutover-concurrency-20261203.json), SHA `6ec35cb9c3795c9b23e214dfadb7112a1bc0a510019bee1985480d4edd1ff8bb`. Worker SHA `454e554661a38f2da5d036b7817880cadaa24c65ff8b5b9d3e3d26d2a7f94444`. Mỗi cặp PID/PDO khác nhau; Read Committed, native FK1, cuối worker/report transaction0. Barrier quan sát PROCESSLIST condition, không chọn winner bằng sleep; SQL bindings/token/credentials không được ghi.

| Scenario | PID A/B; connection A/B | Quan sát/kết quả |
|---|---|---|
| freeze trước stock open |77768/77769;38420/38421|request claim wait; FROZEN, opening bị chặn|
| stock open trước freeze |77772/77773;38428/38427|request claim wait; OPEN, freeze bị chặn; có native1213 trước claim thành công|
| activate trước public CASH open |77775/77776;38432/38433|request claim wait; ACTIVE rồi đúng một CASH session|
| public open trước activate |77777/77778;38438/38437|request claim wait; mở ca khi FROZEN bị chặn, activation sau đó thành công|
| hai activation keys khác nhau |77780/77781;38443/38442|request claim wait; một epoch/transition, loser version conflict|
| hai actual claim INSERT rồi lock upgrade |77782/77783;38447/38448|native1213 thực; A hai successful claim attempts sau rollback/retry, B một; một activation, loser version conflict|
| thu hồi cutover permission khi Site wait |77785/77786;38452/38453|SITE_FOR_UPDATE_WAIT thật; recheck FORBIDDEN, không claim/activation/setting transition|

Sau từng race kiểm số claim/audit winner/loser và chạy inventory/receivables/settlement-corrections/refunds/cash reconcile. Không quan sát errno1205, không tuyên bố đã kiểm1205.

## Attempts được giữ nguyên

- `b14-b19-cutover-first-junit.xml`:1ERROR/1assert (SHA `f449e4cd8af6e1a094cb8ae7ec453fbdf2231b0ef536e83010b18e59984397c2`). Prepare trước opening kho bị overstrict READY; sửa prepare chỉ cần active, freeze/activate vẫn READY. `b14-b19-cutover-second-junit.xml` PASS1/17 (SHA `ac579a800e90db22fd55f31e39ddee56f8659a40109ba010c179e579b4ef6753`).
- `b14-b19-cutover-source-first-junit.xml`:9tests/47assert,7PASS/1FAIL/1ERROR (SHA `b7d7de654c365b5f42aecc3a496e9c351d0649346c09d1b76590952bed91f41c`). Fixture nativeREADY còn global runtimefalse; fixture cost tamper bị nativeCHECK chặn trước source proof. Sửa explicit config bật sau activation và xóa frozen child để kiểm missing-child proof; không nới CHECK/source proof.
- `b14-b19-cutover-source-second-junit.xml`:13tests/162assert,11PASS/2FAIL (SHA `c52bded6a9b2a92205d162e0f0d996fe8c06becbcc75d7af7e02f6a02f622e48`). Directory discovery vô tình gồm4 peer API tests vừa được lưu; owned9 đều PASS. Hai peer API failures về scoped account read/fixture Site digest được peer xử lý trong evidence riêng. Coherent40 chỉ chọn exact owned files.
- `b14-b19-cutover-concurrency-first-junit.xml`:7ERROR/160assert (SHA `07901cdbcd6198a8a9bcecefffcb829f401a5297b6f6e722b9daa4253737c1c8`). Tất cả race/state/native failure assertions tới cuối đã chạy; tên CLI kiểm cuối viết nhầm `crm:reconcile-stock`. Sửa sang lệnh hiện hành `crm:reconcile-inventory`, coherent40 chạy lại đầy đủ7, không bỏ assertion.

Scoped main-source PHPStan cuối **0 errors**, config/cache riêng1GiB, artifact `.runtime/b19-cutover-phpstan-final.json`; đã đọc official identifier documentation trước sửa ba PHPDoc missing iterable return types, không ignore/baseline. Scoped Pint và `git diff --check` PASS. Source/test manifest được tạo sau định dạng cuối. Đây là bằng chứng local bounded; broad core/full/native/restore và remaining CRM integration phải được gate B19 đối chiếu riêng.
