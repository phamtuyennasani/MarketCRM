# B19 — Điều chuyển kho sau khi mở ca tiền

Ngày03/12/2026. **PHAM_VI_NAY_PASS**, không tự đóng B19/G-CRM. Chỉ database testing riêng, MySQL9.6/native FK1; không thay database dev/config vận hành, không sửa migration đã áp dụng.

## Blocker và thay đổi

Sau public cutover, ca `STOCK_AND_CASH` bị chặn ở `TransferLocks`, dispatch typed proof, return close confirmation, compensation facts/typed proof; query/resource còn ẩn thao tác. Đây là điều chuyển số lượng kho nên không có căn cứ yêu cầu người vận hành quay lại STOCK_ONLY.

Đã đổi đúng7files sang allowlist hai mode `STOCK_ONLY` và `STOCK_AND_CASH`: `TransferLocks`, `TransferStockProof`, `TransferReturnPreparation`, `TransferCompensationFacts`, `TransferCompensationProof`, `TransferResource`, `TransferReturnQuery`. Hai đầu được khác mode. Giữ nguyên OPEN/status/version, canonical Site locks, recheck ACL sau wait, quantities/reservations/caps, xác nhận hai đầu và typed source/stock proof. `TransferCompensationToken` vẫn chứa exact mode/version của từng ca, không thay fingerprint để bỏ kiểm stale.

Không thêm dependency/query bảng tiền trong module core. Không tạo cash event, payment receipt hoặc receivable entry từ di chuyển hàng. Tài liệu điều chuyển/trả/bù/UI và section3 contractB19 đã đồng bộ; payload/resourcekeys/routes không đổi.

[Manifest9 source/testfiles](assets/B19-transfer-modes-manifest.json), SHA256 `993a0cf6ee1f10da680dbd9d9c543edf493f9b89dae2066004cdf65382bb4c20`. Manifest29 cutover cũ giữ nguyên SHA `44d91ccaf19108e4985848c691da5eeaac6f835dd4cb6c4e1bb9414130b75f14`, kiểm29/0mismatch sau sửa Transfers.

## Kết quả cuối theo profile

| Artifact dưới `backend/storage/logs/` | Profile/phạm vi | Kết quả | SHA256 |
|---|---|---|---|
| `b14-b19-transfer-modes-second-junit.xml` | full: newCash7 + old2PID23 | PASS30/1014,52.410187s XML | `2519dcbc0268e3f3049ec3385f6d1ace153512b02369ea7f955cc4c58bb16f84` |
| `b14-b19-transfer-core-regression-junit.xml` | core: Commands/Boundary/Returns/Compensation | PASS21/412,19.109319s XML | `8793b5e63f3acbadd28131fa5dc890d03a61edf97c05771b22ea972154d52e68` |

Hai artifact là hai profile riêng, không trộn assertions hoặc gọi là một broad suite. Full30 gồm newCash7/284, TransfersConcurrency8/211, ReturnConcurrency8/248, CompensationConcurrency7/271. Core21 dùng stock-only migrations/runtime, giữ luồng legacy và hợp đồng kho độc lập.

## New CASH/mixed7

Fixture dùng stock openings/count/close thật tại hai điểm, `PrepareCutover→FreezeLegacy→ActivateCutover`, xác nhận nguồn quản lý100000/200000 rồi mở ca qua public `OpenShift`. Không raw insert/update successful activation hoặc tạo CASH Shift bằng factory.

- Ba dataset CASH→STOCK_ONLY, STOCK_ONLY→CASH, CASH→CASH: xuất20/nhận20, quan sát EXCESS1, xác minh hai đầu, AVAILABLE_STOCK compensation thêm1 đúng lô. Kết thúc nguồn0/đích21/TRANSIT0/EXCESS0; original transfer line bất biến, replay không thêm stock event. Query/resource cho phép đúng hành động và hồ sơ ready.
- CASH trả nguồn5, thực nhận3 rồi xác minh/đóng phần chưa nhận2: nguồn3/đích15/TRANSIT2/free2/SHORT2; không sinh event khi đóng phần chưa nhận. Query nhận/xác minh/đóng và current confirmation đúng; replay không tăng kho.
- CASH inspection sau nhận19 rồi explicit waste1: SHORT được xử lý, TRANSIT0/đích19, giữ đúng điểm chịu trách nhiệm và replay.
- Receipt đã preview gặp destinationCOUNTING hoặc bị thu hồi quyền nhận: từ chối, không claim/receipt/event. Cancel count là lifecycle thật; số dư/version/sequence quỹ giữ nguyên, whole-row money digest được so riêng quanh denied writes.
- SourceCASHCOUNTING từ chối dispatch đã preview: transfer vẫn DRAFT, nguồn20, không claim/event, quyền query dispatchfalse.

Mỗi ca giữ exact digest11bảng tiền/nợ quanh tác vụ kho, gồm cash balance/version/sequence, nguồn/uses/events, receipts/snapshot/entries và refund rows. Chạy đủ5reconcile CLI: inventory, receivables, settlement corrections, refunds, cash; cuối TX0/native FK1.

## Hồi quy hai tiến trình

23races hiện có dùng STOCK_ONLY fixtures trên full profile; không gọi chúng là23races CASH mới. Bao gồm sale↔dispatch, hai receipts, receive↔waste, receive↔BeginStockCount, opposite claim/FK retry; return reserve↔normal receive/waste, hai trả, receive↔close remainder; hai compensation keys/cases/shared correction capacity và resolve↔count cả hai đầu/hai thứ tự.

[Redacted last23process runs](assets/B19-transfer-concurrency-20261203.json), SHA256 `371c633ef3e2e5116c911b933e038b5810f3f02e184a3edd1a25010aa67828a4`. Mỗi cặp PID/PDO khác nhau, PROCESSLIST wait/barrier và transactional/current-read assertions giữ nguyên; worker READ-COMMITTED/TX0. Opposite claims có nhiều successful claim attempts chứng minh outer retry; artifact mới không ghi errno trực tiếp nên không tuyên bố đã quan sát1213/1205 ở lượt này. B19cutover có bằng chứng1213 riêng, không suy sang suite này.

## Attempts giữ nguyên

| Artifact | Kết quả ban đầu | Nguyên nhân/superseded | SHA256 |
|---|---|---|---|
| `b14-b19-transfer-cash-first-junit.xml` | 6tests/253assert,5PASS/1FAIL | Test whole-row cash digest trước COUNTING so sau cancel bị updated_at lifecycle hợp lệ; sửa assertion so cash amount/counters và denied writes riêng | `c475b91a61242bf2b5558d9256b52fc999eafde5e4d6e987933d38cb96f0a643` |
| `b14-b19-transfer-cash-second-junit.xml` | PASS6/262 | Quỹ dương thực100000/200000, superseded7new cuối | `a43e85ea8869da97b1eee5f042b76673ea805d978af5f07e43a63e74cdfe81ea` |
| `b14-b19-transfer-modes-final-junit.xml` | 30tests/1000assert,29PASS/1ERROR | New sourceCOUNTING test thiếu import DispatchTransfer; bổ sung import, chạy lại toàn30 | `286accfeb02c3feee283f06f4de148faa3b5717c1ee85f641298d76004b941eb` |

Không đổi app hoặc nới business assertion để xử lý các lỗi test trên. Scoped7main source PHPStan0 (`.runtime/b19-transfers-phpstan-first.json`, unique config/cache1GiB), scoped9source/test Pint và `git diff --check` đạt. Source/test frozen trước broad do root điều phối; G-CRM còn broad/native/full restore/handoff và gate chung.
