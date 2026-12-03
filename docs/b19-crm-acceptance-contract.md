# B19 — Phân rã kỹ thuật để hoàn tất CRM

Ngày 03/12/2026. **DA_CODE / DAT_LOCAL / G-CRM DAT** sau B18. B19 đủ **12/12**, checklist **210/278**, CRM **210/210**. [Nghiệm thu B19](evidence/B19-crm-acceptance-20261203.md) nối source/lineage, core2006/full2772 IDs, browser46/46,139 phần CRM/API, upgrade, restore core/full, OpenAPI0.19.0, handoff/runbook và công cụ chạy thử cuối. Đây là đặc tả implementation đã kiểm; trạng thái chính thức ở primary plan/acceptance/progress. Điểm tiếp theo B20.01, Flutter0/68.

## 1. Workflow chuyển sổ công khai

Nền M08 đã có batch/settings, CHECK/FK, activation epoch, `LegacyOpeningBasis`, explicit opening0/dương và native customer provenance. Không sửa migration đã áp dụng hoặc suy nợ từ tổng đơn cũ.

Đã triển khai `PrepareCutover`, `FreezeLegacy`, `ActivateCutover` trong module `Payments/Cutover` bằng `CommandRunner`, dùng quyền hiện có `payments.cutover.manage`:

1. Prepare: site/code/proposed cutoff/source note; PREPARING và selected setting disabled trong cùng transaction. Kho cũ tiếp tục chạy ở bước chuẩn bị.
2. Freeze: expected batch/setting version, closed STOCK_ONLY shift/snapshot đúng điểm. Khóa Calendar → Site → setting/batch → period/shift/snapshot; kiểm lại quyền sau khi chờ khóa. Không còn OPEN/COUNTING; chọn ca cuối theo `business_periods.start_date`, không suy từ timestamp/UUID khi cùng clock. `final_cutoff_at` lấy server clock lúc khóa thành công, snapshot cutoff ≤ closed/completed claim ≤ thời điểm này. Proposed cutoff chỉ là đề xuất, phải không nằm trong tương lai lúc freeze; kho vẫn được chạy trong PREPARING nên đề xuất có thể trước lần chốt cuối. `LegacySnapshotProof` tái dựng hash từ JSON snapshot và frozen cost-lot children, kiểm close claim/payload/result; không đọc giá vốn hiện tại. Chuyển LEGACY_FROZEN và không mở lại sổ cũ sau khi đã ghi nợ đầu.
3. Dùng `PostOpeningReceivable` hiện có xác nhận từng account kể cả0. NOT_INITIALIZED khác READY0; khách/đơn legacy thiếu căn cứ vẫn UNKNOWN_PRE_CUTOVER. Tài khoản chưa xác nhận tiếp tục bị chặn giao dịch; không tự READY toàn bộ khách để activate.
4. Activate: kiểm version và `LegacyOpeningBasis` lại dưới cùng thứ tự khóa; target period phải ACTIVE, có start date sau kỳ legacy, chưa có ca của điểm và participant không SKIPPED. Server sinh epoch, đổi batch ACTIVE và setting enabled/epoch/actor/time nguyên tử. Global `CRM_PAYMENTS_ENABLED` vẫn do cấu hình môi trường, request không bật config. Không thêm unfreeze/hủy ACTIVE.

Ba DTO dùng `::from()->payload()`, chặn unknown keys; UUID chuẩn hóa lowercase, thời gian UTC6. Payload thực tế:

| Operation | Fields |
|---|---|
| `payments.cutover.prepare` | `site_id, code, proposed_cutoff_at?` (default null), `source_note` |
| `payments.cutover.freeze` | `site_id, cutover_batch_id, expected_batch_version, expected_setting_version, legacy_shift_id, legacy_close_snapshot_id, expected_basis_fingerprint` |
| `payments.cutover.activate` | `site_id, cutover_batch_id, expected_batch_version, expected_setting_version, effective_business_period_id, expected_basis_fingerprint` |

Result chung chỉ gồm `schema=1, operation, document_type=RECEIVABLE_CUTOVER, document_id, site_id, code, state, version, setting_version`. Freeze/activate có thêm `final_cutoff_at, legacy_shift_id, legacy_close_snapshot_id, legacy_basis_fingerprint`; activate thêm `activation_epoch_id, effective_business_period_id, activated_at`. Prepare/freeze replay giữ state/version ban đầu dù batch đã ACTIVE. `CutoverState::read` kiểm toàn bộ ba primary claims đã hoàn tất; `assertPosting` chỉ miễn pending cho đúng actual CommandContext đang chạy, không có public bypass. `CutoverResultLookup` kiểm lại ACL đọc hiện tại và exact immutable result; không dùng global runtime flag để chặn lịch sử.

API/CRM có danh sách/chi tiết, chuẩn bị, xác nhận khóa, trạng thái nợ đầu và xác nhận kích hoạt. Form hiển thị ca/snapshot/cutoff/version, cảnh báo chưa có nợ đầu và bước tiếp theo; confirmation dùng key/payload cố định, có tra kết quả khi mất phản hồi. Route chỉ full; core không truy vấn bảng tiền. Bằng chứng source/action hiện tại ở [B19 cutover source và concurrency](evidence/B19-cutover-source-and-concurrency-20261203.md); không thay thế gate toàn bộ B19.

## 2. Mở ca tiền nguyên tử

`ShiftCommands::open()` đã thay blocker `PAYMENTS_ACTIVATION_PENDING` bằng `ShiftCashOpening` với binding full/null. Bridge full mở quỹ cùng outer command; bridge null từ chối cash input và không đọc bảng tiền. Bằng chứng [public opening](evidence/B19-public-opening-20261203.md) ghi riêng admission, rollback, replay và các worker cạnh tranh.

Giữ request hiện hành `business_period_id`, `site_id`, `responsible_user_id?`; thêm nhánh `opening: {opening_amount: decimal-string, cash_source_ids: UUID[]}`. Server chọn mode từ capability/epoch. CASH bắt buộc opening; STOCK_ONLY/core từ chối opening và các field mode/epoch/balance do client cung cấp. Chuẩn hóa bằng `CashData::opening()` hiện có, không thêm phép tính float.

Trong cùng outer `shifts.open` CommandRunner: kiểm lại quyền sau Calendar/Site wait → period/readiness/actor/participant/unique shift → tạo shift → `OpenCashSession::open()` → source uses + OPENING event + projection → audit/result. Quỹ dương bằng tổng nguồn actual confirmed; quỹ0 tạo/tiêu thụ ZERO_OPENING_COUNT mới. HANDOVER chỉ người thực nhận dùng, source dùng một lần chung OPENING/FUNDING.

Kết quả giữ các field ca hiện hành (`document_id`, `business_period_id`, `site_id`, `status`, `operating_mode`, `version`) và thêm `cash_session` chứa kết quả phiên quỹ khi là CASH. Version ngoài là của ca; version bên trong là của quỹ. Quyền xem ca không tự cho xem số dư quỹ. Replay/lookup kiểm quyền đọc hiện tại, trả kết quả gốc; tắt quyền ghi/runtime không tự xóa quyền đọc lịch sử. Không mở thêm ca hoặc consume source lần hai.

Với public CASH, chuẩn hóa payload trước CommandRunner: UUID về chữ thường, danh sách nguồn là tập được sắp xếp sau khi kiểm trùng, `responsible_user_id` thiếu/null thành actor hiện tại; tiền qua `CashData::opening()`. Cùng tập nguồn đổi thứ tự là cùng lệnh; đổi nguồn/số tiền/người chịu trách nhiệm là xung đột key. Không chọn mode hoặc đọc bảng tiền trước khóa chỉ để chuẩn hóa; core/STOCK_ONLY giữ tương thích hash cũ. CASH thiếu opening và STOCK_ONLY có opening bị từ chối trong nhánh admission tương ứng.

Shared pure `ShiftOpeningClaim` đã nối `CashHandoverSourceProof`, `CashCountSources`, `CashReservationState` và `CashReconciliation` cho đúng hai cấu trúc public nested và legacy helper flat. Nó tái dựng hash và initial cash prefix version1/sequence1 từ dữ liệu đã chứng minh; không bỏ kiểm claim hoặc dùng trạng thái hiện tại thay kết quả ban đầu. Public result lookup còn kiểm nguồn opening qua `CashCountSources`; staging guard khi request chưa hoàn tất giữ nguyên.

Bổ sung opening-context chỉ đọc cho form chọn đúng mode/nguồn hoặc hiển thị lý do bị chặn. Core trả STOCK_ONLY trước mọi query tiền; full đã FROZEN/runtime tắt không fallback. Writer mysql dùng READ COMMITTED; chỉ mysql_report dùng RR, không cần thêm connection ACL mới.

## 3. Upgrade và cạnh tranh

B19.03/K1 dùng dữ liệu kho tạo qua commands thật rồi nâng full, không dựng trạng thái chuyển sổ thành công bằng raw SQL:

- Hai điểm, legacy sale/closed stock snapshot, prepare/freeze, opening dương và0, activate, public cash open, checkout/collection, count/handover. Chạy nâng cấp/replay lần nữa không thêm opening/use/event.
- Khách cũ/PREPARING/FROZEN giữ NOT_INITIALIZED tới xác nhận; khách tạo thật trong ACTIVE đúng epoch mới được READY0. Sale cũ vẫn UNKNOWN_PRE_CUTOVER.
- Hai PID với barrier quan sát: freeze↔open kho; activate↔open; hai activate; hai public open; same-key replay; opening↔funding cùng HANDOVER source. Kiểm quyền/runtime bị thu hồi lúc chờ Site lock.
- Fault sau tạo shift/consume source/post event rollback toàn bộ. Sai snapshot/site/epoch/cutoff/version bị từ chối; frozen không fallback STOCK_ONLY. Kết thúc worker transaction0/native FK1, đối chiếu toàn ledger/projection/source.

Phần chuyển sổ/source đã kiểm thực: **40 ca/305 assertions PASS** (workflow, snapshot/claim tamper, rollback ba phase, 7 races hai PID, 21 pure DTO/proof units); **upgrade hai điểm 1 ca/137 assertions PASS** tạo dữ liệu bằng process core22 thật rồi migrate full28 và chạy toàn chuỗi public. Mọi cột/hàng core cũ và migration rows được so hash trước/sau; migrate/replay lần nữa giữ nguyên số entry/use/event. **25 ca/158 assertions PASS** bổ sung cho old cash reconciliation, handover source proof, count và refund workflows, giữ hợp đồng flat lịch sử.

Races đã quan sát request-claim wait hoặc Site UPDATE wait bằng PROCESSLIST; ca lock upgrade dùng hai INSERT claim thật rồi native MySQL errno1213, Runner retry không tạo epoch thứ hai. Không có bằng chứng1205 và không tuyên bố có. Các attempts lỗi ban đầu vẫn được lưu, phân biệt lỗi fixture/CLI với source đã sửa. Public opening races/atomicity, UI/native, full restore và broad core/full có evidence riêng do gate chung đối chiếu theo đúng test ID/profile; các con số ở đây không tự đánh dấu hoàn tất B19.

### Admission điều chuyển sau kích hoạt tiền

Dispatch/receipt/inspection/transit waste, trả nguồn và bù sai số nhận đúng hai mode `STOCK_ONLY|STOCK_AND_CASH` tại ca OPEN của đầu thao tác; hai điểm được khác mode. Cả writer, typed stock proof và query permissions dùng cùng allowlist. Không thêm query tiền vào core hoặc tạo cash/debt events từ việc di chuyển hàng. Giữ canonical Site locks, recheck ACL, COUNTING/CLOSED, version/cap và token/source fingerprints.

[Bằng chứng B19 modes](evidence/B19-transfer-modes-20261203.md): full30/1014 PASS gồm7ca mới dùng public cutover/public CASH opening có quỹ100000/200000 cùng23races cũ; core21/412 PASS giữ profile kho độc lập. Partial return đóng phần chưa nhận giữ đúng TRANSIT, compensation giữ lô/chứng từ gốc, denied writes không để lại claim/event. Các artifacts giữ riêng profile, không gọi đây là broad nghiệm thu chung.

## 4. Backup/restore full có ảnh và tiền

Giữ B12 fixture/verifier và strict source binding. `IsolatedApplication::bootOwned()` đã kiểm profile/owned identity/port tường minh; nhánh B12 cũ giữ nguyên. Full dùng fixture/proof typed riêng. [Actual backup→restore→verify core/full](evidence/B19-backup-restore-20261203.md) đều PASS trên backend checkpoint bất biến đã đối chiếu1.634file; verify cuối0mutation, FK/CHECK/orphan đều sạch.

Fixture thử có ít nhất hai phiên: một CLOSED count/bàn giao thiếu/nguồn đã dùng; một OPEN với pending refund/remittance. Có wrong-customer correction, actual partial payout/released remainder, pending correction riêng, nợ đầu0/dương, sale legacy UNKNOWN, manager receive/paper không thành funding, B18 ORIGINAL/EFFECTIVE CSV, ảnh đủ purpose và FID encryption.

Khôi phục logical dump nguyên bản bất biến. Kiểm actual full import/native FK/CHECK và exact canonical snapshot; cách two-pass native FK/exact CHECK đã thử B17 là căn cứ để tích hợp nếu bundle hiện tại không giữ đúng metadata. Không nới comparator, bỏ migration/source hash hoặc dùng CHECK drift normalization để gọi là đạt. Reset/import chỉ trên restore database riêng do runner sở hữu.

Sau restore: inventory/receivables/settlements/refunds/cash reconcile sạch; sourcegraph/ledger/manifests/versions/count/custody/pending/reserved/available giữ nguyên; ảnh/hash/quyền/FID decrypt đúng. Đọc và same-key replay/lookup không thêm tiền/nợ/source use; CSV cache tạo lại đúng checksum. MutationGuard vẫn từ chối mọi thay đổi ngoài allowlist đã chỉ rõ.

## 5. Vận hành và bàn giao API

Hoàn thiện `docs/operations.md`, `docs/database.md`, `docs/backup-restore-cli.md` theo source mới: full M08–M12, receipt/correction/refund/remit/handover types và posted balance gồm applied same-origin correction overlay. Giữ lịch sử kiểm thử cũ tách khỏi hướng dẫn hiện hành.

Tạo `docs/api-handoff.md` từ fixture metadata thực: URL thử và cách nhận tài khoản/secret ngoài Git, hai điểm/vai trò, API/profile/mode/runtime admission, decimal string/UTC microseconds/pagination, token/device/offline/inbox/installations, NT09/NT10 safe source routes, idempotency và cách xử lý202/404/mất phản hồi. Không đưa credential hoặc môi trường chưa chạy thành ví dụ dùng được.

Cuối bước chạy đủ core/full, Dusk WEB01–WEB12, kiểm role/two-site và139phần CRM/API; hoàn thiện OpenAPI/request/response/error validation, restore và runbook. Chỉ ghi G-CRM DAT khi đủ bằng chứng. Flutter0/68 giữ nguyên; không tạo app trước cổng này. Đưa dữ liệu thật/production vào vận hành là đợt riêng.
