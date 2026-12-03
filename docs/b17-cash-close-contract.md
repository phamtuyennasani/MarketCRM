# B17 — Hợp đồng kỹ thuật đếm quỹ, chốt ca và bàn giao tiền

**Trạng thái: DA_CODE / DAT / DAT (local).** Hợp đồng implementation ngày 03/12/2026, sau B16. M11, bridge kiểm đếm kho/quỹ, bàn giao/nộp tiền, API/CRM và typed NT10 đã có code. [Bằng chứng](evidence/B17-cash-close-20261203.md) ghi các lượt tập trung, inventory hồi quy core/full, OpenAPI, native và hai recovery đã đạt. Workflow dùng `Payments/CashClose`; engine cash event/source duy nhất vẫn ở `Modules/Cash`. 26 migration tại checkpoint B16 giữ nguyên.

## 1. Phạm vi và căn cứ

Đọc cùng [plan gốc mục 10, 24.5, 24.11](../PLAN_CRM_FLUTTER.md), [B17.01–B17.08 trong plan kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md), [đặc tả Laravel 4.12 / WEB11](CRM_LARAVEL_IMPLEMENTATION.md). Nghiệm thu chính: CN22, CN47–CN51, CN63, NT10; hồi quy CN17, CN45 và AC61. Phần báo cáo tổng hợp CN43 và các báo cáo sau đối soát thuộc B18; không dùng tài liệu này để tuyên bố chúng đã đạt.

Phạm vi đã chốt:

- Một phiên quỹ dùng chung tại một điểm trong một ca; giữ responsible user và danh tính từng người thao tác. Không tách két riêng cho mỗi nhân viên.
- Kho và tiền có cùng lần bắt đầu COUNTING, cùng cutoff và đóng trong một outer transaction. Ca STOCK_ONLY tiếp tục chạy B07, không đọc bảng payments.
- Đếm thực tế, chênh lệch và xác nhận có thẩm quyền; chênh lệch không tự sinh doanh thu, nợ khách hoặc cash event bù trừ.
- Bàn giao cuối ca có vòng đời riêng sau CLOSED. Chỉ số nhận thật tạo nguồn đủ điều kiện cho quỹ sau; nhận thiếu giữ trách nhiệm người giao.
- Nộp tiền quản lý giữa ca là luồng giao tiền có pending confirmation và reservation. Người nhận xác nhận thực tế; không biết đã giao hay chưa thì tiếp tục pending và chặn COUNTING.
- Phần còn người cũ giữ có thể có chứng từ giao tiếp cho ca sau hoặc quản lý, dưới khóa dòng gốc; allocation đã SENT không bị sửa. Cùng người giữ qua hai ca vẫn cần xác nhận đếm và chuyển trách nhiệm rõ ràng.
- Không mở rộng sang chi phí, nhà cung cấp, công nợ quản lý, điều chuyển tiền giữa sạp hoặc chức năng ngân hàng. Không dùng chứng từ chuyển hàng làm nguồn tiền.

## 2. Tích hợp với B07 và nền tiền B13–B16

| Source hiện tại | Ảnh hưởng B17 |
|---|---|
| `StockCountCommands::lockShift()` chỉ cho STOCK_ONLY | Thay chốt chặn bằng lifecycle bridge full/null; không đơn thuần bỏ điều kiện rồi cho ca tiền đóng như ca kho |
| `StockCountCommands::{begin,change,close}` đã dùng Site → Shift và một CommandRunner | Tích hợp trong cùng transaction, không gọi thêm command có commit riêng |
| `CashReservationState` kiểm cash.state khớp shift.status | Chuyển OPEN/COUNTING/CLOSED đồng thời; không để trạng thái trung gian tồn tại sau commit |
| `CashReservationState` và `CashProjectionHistory` kiểm `cash.version = số cash events + số corrections đã áp dụng quỹ` | **Không tăng cash.version/last_sequence vì COUNTING, hủy đếm hoặc CLOSED.** Dùng version của ca/count/handover cho vòng đời |
| `cash_source_uses.cash_source_id` UNIQUE dùng chung OPENING/FUNDING | Giữ unique này làm điểm chống dùng nguồn hai lần; không thêm một cờ consumed riêng có thể lệch |
| OpenCashSession, FundCashSession, registry và reconciliation mới nhận nguồn manager/zero | Cùng mở rộng typed HANDOVER_RECEIPT; không chỉ sửa dropdown hay action mà bỏ reader/proof |
| Public `ShiftCommands::open()` còn chặn CASH bằng PAYMENTS_ACTIVATION_PENDING đến B19 | B17 chuẩn bị tích hợp mở ca/quỹ nguyên tử và test ở sandbox có admission được nêu rõ. Không tự bật vận hành phần tiền hoặc fallback STOCK_ONLY; gate B19 vẫn phải được nghiệm thu |

Đường dẫn thực tế của cash foundation là `backend/app/Modules/Cash/`; refund/correction nằm trong `backend/app/Modules/Payments/`. Các actions workflow mới nằm tại `Payments/CashClose`, không tạo engine ghi cash event thứ hai.

## 3. Tiền và công thức

Mọi tiền VND là chuỗi số nguyên canonical. Cột tiền dùng DECIMAL(20,0); difference và signed_amount có dấu. Tính trung gian bằng BigInteger, kiểm giới hạn trước ghi; không float, không ép PHP int cho tiền. Tổng nhiều account hoặc tổng thu/cấp/chi tích lũy có thể vượt một cột Money dù số dư cuối hợp lệ. Manifest và phép tính tổng dùng chuỗi BigInteger tới 1000 chữ số; từng tiền đầu vào công khai và kết quả lưu DECIMAL vẫn giới hạn 20 chữ số. Không ép tổng về PHP int.

```text
expected = opening_received
         + original_customer_retained
         + actual_funding
         - actual_refund_payouts
         - actual_mid_shift_remittances
         + applied_same_origin_retained_corrections
difference = counted - expected
available_for_new_outgoing = verified_posted_balance
                           - pending_refund_reservations
                           - pending_mid_shift_remittance_reservations
```

Các nguồn là nguồn đã được typed proof xác minh, không phải số do client gửi:

- Tiền khách đưa đã trừ tiền thừa tại receipt. Không trừ change lần hai. Không lấy doanh thu hoặc tổng cấu phần nợ làm tiền mặt.
- Correction chỉ cộng cash_delta đã áp dụng đúng phiên quỹ gốc khi phiên còn OPEN. Correction sau CLOSED giữ báo cáo đối soát; không viết lại cutoff, counted hoặc quỹ ca hiện tại.
- Nghĩa vụ hoàn được duyệt nhưng chưa lập intent có thể chuyển ca. Nó không phải chi thực và không tự làm giảm expected. Intent đang chờ xác minh phải được giải quyết trước khi bắt đầu đếm.
- `counted >= 0`, expected phải khớp projection không âm đã được chứng minh. Difference khác 0 bắt buộc reason không rỗng và người có quyền duyệt variance.
- Nhập denominations là tùy chọn: denomination nguyên dương, pieces nguyên không âm, không trùng denomination, giới hạn số dòng và kiểm phép nhân/cộng. Nếu có denominations thì tổng phải bằng counted; không chấp nhận hai tổng độc lập.
- Count lưu expected và counted riêng. Không ghi `cash_sessions.posted_balance = counted` và không tạo event bằng difference.

Ví dụ CN47: `500000 + 9000000 - 250000 - 8000000 = 1250000`; counted `1240000`, difference `-10000`. CN49 phân bổ `500000 + 740000 = 1240000`, không ghi thêm cash event `-1240000`.

## 4. Schema M11

Migration duy nhất `backend/database/migrations/payments/2026_12_03_040000_create_cash_close_tables.php` thêm sáu bảng và mở rộng typed source/event. Không sửa 26 migration cũ. Native FK/CHECK được kiểm trên MySQL 9.6.0, không dùng SQLite thay bằng chứng InnoDB.

Các bảng có UUID PK, code unique theo điểm nếu là chứng từ hiển thị, FK user thật, timestamp UTC microseconds và request claim typed theo command. Các cột FK native dùng regular columns; generated columns chỉ dùng unique trạng thái, không dùng làm FK. Với mỗi branch nullable phải CHECK đầy đủ IS NULL/IS NOT NULL để không cho UNKNOWN vượt qua CHECK.

### 4.1 `cash_counts`

Một lần đếm gắn đúng một `stock_count_id`, một cash session/site/shift/period. Các lần đã hủy giữ lịch sử; chỉ có một count còn hiệu lực hoặc đã POSTED của session.

| Nhóm | Trường chính |
|---|---|
| Identity/scope | id, code, site_id, cash_session_id, shift_id, business_period_id, stock_count_id UNIQUE |
| Vòng đời | status DRAFT/SUBMITTED/APPROVED/POSTING/POSTED/CANCELLED, version, created_by, started_at, cutoff_at |
| Cutoff bất biến | cutoff_sequence, cutoff_cash_version, expected_amount, source_manifest JSON, receivable_manifest JSON, cutoff_fingerprint |
| Nhập và duyệt | counted_amount nullable, difference_amount nullable, denominations nullable JSON, reason nullable, counted_by/at, submitted_by/at, approved_by/at, approved_version nullable, approved_fingerprint nullable, approval_manifest nullable JSON |
| Kết thúc | shift_close_snapshot_id nullable, posted_by/at, close_request_result_id nullable; cancelled_by/at/reason nullable |

`live_cash_session_id` generated theo status khác CANCELLED có UNIQUE để chặn hai lần begin còn hiệu lực. Mỗi `(id,site_id,session,shift,period)` có composite unique cho FK scope; stock_count và close_snapshot dùng composite scope hiện có hoặc thêm unique additive cần thiết.

Thêm `begin_request_result_id` và `approve_request_result_id` typed FK cùng `current_request_result_id/current_manifest` ghi lịch sử từng operation để không suy command provenance từ code hoặc timestamp. Approval manifest là claim `{operation, actor_id, payload, result}`; payload giữ input/version chuẩn hóa, các cột count và `approved_fingerprint` giữ đúng số nhập/cutoff được duyệt. Claim result lịch sử được reconstruct theo transition, không lấy status POSTED hiện tại thay status/version lúc approve.

Source manifest ghi schema version, scope phiên quỹ/điểm/ca/kỳ, cash version/sequence/expected, `events`, `corrections`, `totals`, `pending_outgoing=[]` cùng begin claim. Applied correction facts giữ receipt_id/source_version/cash_delta; receipt creation được reprove qua từng event, không snapshot mọi phiên bản receipt vào cutoff. Receivable manifest ghi danh sách account trong điểm, balance/version/last_sequence và nguồn sổ tại mốc. Dùng thành viên/sequence thực, không suy cutoff từ UUID hoặc thời gian.

APPROVED phải có counted/difference, fingerprint của đúng số nhập, actor/time; difference khác 0 phải có reason. POSTED phải có stock close snapshot cùng scope. Count POSTED là snapshot quỹ bất biến; không cần thêm một bảng cash-close snapshot trùng nội dung. Biên bản tiền có màn CashCount riêng theo cash.view; màn kiểm kê liên kết sang count tiền. Kết quả begin/close B07 có cash sidecar như mục6.1, stock fingerprint vẫn có ý nghĩa riêng.

M11 không thêm cột/backlink/marker `closed_cash_count_id` vào cash_sessions. Pairing đi qua `cash_counts.stock_count_id` và `shift_close_snapshot_id` cùng scope; không backfill count/approval cho ca CLOSED cũ. Close B17 mới bắt buộc paired count thật, còn chỉ nhìn trạng thái CLOSED của dữ liệu cũ không chứng minh đã qua kiểm đếm B17.

### 4.2 `cash_handovers`

Header một allocation plan cho một POSTED cash_count: id/code/site/source_cash_count_id UNIQUE/source_cash_session_id/source_shift_id/source_period_id, counted_amount, status DRAFT/SENT, version, created_by/at, sent_by/at, sent_manifest/fingerprint, create/send_request_result_id.

SENT làm bất biến allocation gốc và counted source. Trạng thái xử lý hiện tại lấy từ các dòng/receipts/resolutions đã được chứng minh, không sửa SENT manifest theo từng lần nhận. Chỉ một plan của count được gửi; có thể sửa bản DRAFT cùng id/version. Count bằng 0 cho phép plan không có dòng tiền dương, không tạo source 0 giả.

### 4.3 `cash_handover_lines`

Root lines: handover_id/site/source session scope, line_no unique trong header, destination_type NEXT_SHIFT/MANAGER/RETAINED, giver_id, recipient_id, custody_holder_id, amount_sent > 0, accepted_amount, documented_amount, outstanding_amount, version. Tổng amount_sent của **root lines** đúng counted. Giver/custody ban đầu là người chịu trách nhiệm quỹ nguồn; recipient phải đúng người được phân công nhận phần đó.

```text
accepted_amount + documented_amount + outstanding_amount = amount_sent
all three projections >= 0
```

Projection là cache phải đối chiếu từ child documents, không là bằng chứng độc lập. Dòng chưa nhận giữ trách nhiệm giver; receipt chuyển custody đúng phần thực nhận. MANAGER/NEXT_SHIFT không cho giver tự xác nhận thay receiver. Ngoại lệ đúng mục 24.11: cùng người giữ qua hai ca được tự xác nhận NEXT_SHIFT sau explicit recount/transfer of responsibility; đây không phải auto-accept.

RETAINED thể hiện tiền vẫn do người cũ giữ, không gọi là đã bàn giao, không tạo CashSource và không phải unknown physical payment intent của phiên đang mở. Giữ tiền này trong báo cáo custody, không cộng đồng thời vào quỹ ca mới.

Cho phép thêm **child transfer line** từ một root RETAINED sau khi plan SENT, không sửa root allocation: parent_line_id, line_depth 1, parent_line_depth 0, parent_destination_type RETAINED; destination chỉ NEXT_SHIFT/MANAGER, receiver và amount_sent mới bất biến. Dùng composite self-FK cùng handover/site/parent type/depth, CHECK không tự trỏ và không depth > 1. Root lines có parent fields NULL.

Release command do holder có quyền tạo; receiver tự xác nhận child transfer như dòng thường. Dư có thể giao tiếp không vượt root outstanding trừ phần đã dành cho child transfers còn chờ. Child accepted/documented roll up đúng một lần vào root projection; báo cáo không cộng root và child như hai allocation độc lập. Không dùng giấy giải trình để giả đã chuyển tiền.

### 4.4 `cash_handover_receipts`

Chứng từ nhận thật bất biến: id/code/site/handover_id/handover_line_id/source session scope, accepted_amount > 0, receiver_id, confirmed_by = receiver_id, confirmed_at, evidence_note, status POSTING/POSTED, version = 1, cash_source_id nullable, request_result_id UNIQUE.

- NEXT_SHIFT: mỗi receipt dương tạo đúng một `cash_sources` branch HANDOVER_RECEIPT bằng accepted_amount, có typed `handover_receipt_id` UNIQUE và scope FK; receipt backlink cùng nguồn. Nguồn chưa bị consume được dùng một lần cho OPENING hoặc FUNDING đúng điểm.
- MANAGER: receipt chứng minh tiền đang ở quản lý; **không tạo CashSource đủ điều kiện mở/cấp quỹ tại sạp**. Nếu quản lý cấp lại tiền, phải là một MANAGER_FUNDING_RECEIPT mới xác nhận thực giao, không tái dùng receipt nộp tiền cũ.
- RETAINED nhận qua child NEXT_SHIFT/MANAGER đã được holder gửi; không nhận trực tiếp rồi tự đổi destination của root.
- Mỗi receipt `accepted_amount <= outstanding chưa bị chiếm của đúng line`; nhiều receipt nhận thêm dùng nhiều request keys và nguồn riêng. Không sửa receipt trước.

Xác nhận không nhận đồng nào hoặc báo tranh chấp là một acknowledgement/resolution document, không tạo receipt amount 0/CashSource. Receiver không được tự ghi giấy xóa trách nhiệm người giao thay cho admin.

Staging có FK vòng: receipt POSTING/source NULL → CashSource typed receipt structural FK → receipt POSTED + source backlink → line/root projections → canonical result trong cùng TX. Source proof chỉ cho branch đang stage với đúng actual current claim; committed reader bắt buộc graph POSTED hoàn chỉnh. Không disable native FK.

### 4.5 `cash_handover_resolutions`

Chứng từ liên kết cùng line: `id`, `code`, `site_id`, `handover_id`, `handover_line_id`, source scope, `resolution_kind` DISPUTE_ACK/RESPONSIBILITY_DECISION, `amount`, `responsible_user_id`, `reason`, `evidence_note`, `actor_id`, `decided_at`, `request_result_id` UNIQUE, `resolution_manifest`, version1. DISPUTE_ACK có thể ghi chưa nhận/nhận thiếu, amount không âm và không quá outstanding tại lúc ghi; amount không phải số được coi là nhận và không tiêu cap lần nữa. RESPONSIBILITY_DECISION dương tiêu phần outstanding được giải trình và phải có quyền admin/manager được giao xử lý.

Giấy giải trình không tăng accepted, không tạo CashSource/cash event/receivable entry. Nguồn receipt thực nhận bổ sung nằm ở bảng 4.4. Cần phân biệt kết thúc `RESOLVED_WITH_DISCREPANCY` với `ACCEPTED`; không hiển thị khoản giấy tờ giải trình thành “đã nhận đủ”. Derived line states tối thiểu SENT, PARTIALLY_ACCEPTED, ACCEPTED, DISPUTED, RESOLVED_WITH_DISCREPANCY và RETAINED. Lịch sử acknowledgement không tự đóng outstanding.

### 4.6 `cash_fund_movements` — nộp quản lý giữa ca

Một header vừa là reservation intent vừa là nguồn terminal actual remittance, giới hạn kind MID_SHIFT_REMITTANCE và destination MANAGER. `giver_id <> recipient_id`: không tự nộp cho chính mình rồi coi quỹ đã giảm. Không dùng bảng này cho chi phí hoặc chuyển tiền giữa điểm.

| Nhóm | Trường chính |
|---|---|
| Identity/scope | id, code, site/session/shift/period, movement_kind MID_SHIFT_REMITTANCE, giver_id, recipient_id, amount > 0 |
| Pending | status PENDING_CONFIRMATION, version 1, created_by/at, create_request_result_id, immutable recipient/amount/reason |
| Terminal actual | actual_amount, cash_signed_amount, remainder_not_delivered, confirmed_by/at, cash_event_id, cash_balance/version/sequence_before/after; finalized_by/at, finalize_request_result_id, finalization_reason, finalization_manifest |
| Cancel | cancelled_by, confirmed_not_delivered cùng finalized_by/at, finalize_request_result_id, finalization_reason/manifest; không event/actual |

Phase CHECK: PENDING không có event/actual/cancel facts; POSTING chỉ trong outer terminal TX; POSTED actual > 0 và <= amount, confirmed_by đúng recipient, event đủ typed scope; CANCELLED actual/event NULL, confirmed_not_delivered true và reason bắt buộc. Version terminal tăng một lần. Chỉ terminal fields được model cho chuyển một lần; source identity/recipient/reservation không sửa.

Tạo intent dành `amount` trong available cash, không sinh event hoặc tăng cash counters. Actual recipient tự xác nhận: actual > 0 <= reserved; nếu actual < reserved phải xác nhận phần dư chưa giao và reason. Không rõ phần dư đã giao chưa thì giữ toàn bộ pending. Actual 0 dùng cancel chỉ khi đã xác minh chưa giao; không hủy một khoản đã giao một phần để xóa lịch sử.

POSTED ghi đúng một CashEvent: event_type MID_SHIFT_REMITTANCE, source_type CASH_FUND_MOVEMENT, source_id = typed cash_fund_movement_id; signed_amount = -actual_amount. Actor event là receiver thực xác nhận, giver được lưu bất biến riêng; không giả receiver đã thao tác bằng actor giver. Event và terminal source có backlinks cùng session/site/shift/period, unique source/event và unique movement/event. Releasing reservation toàn bộ amount khi terminal; chỉ actual làm giảm cash. Cấp phát phần tiếp sau dùng intent mới.

## 5. Sửa bảng/cột M08 bằng M11 additive

- `cash_sources.handover_receipt_id` nullable UNIQUE + typed composite FK tới receipt/site. Widen kind CHECK: manager/zero phải NULL; HANDOVER_RECEIPT phải nonnull, amount dương, giver/receiver/request đủ, intended shift pair theo hợp đồng branch, không nhận receiver/amount tùy ý từ client. Eligibility phải reprove receipt destination NEXT_SHIFT, same site và graph nguồn đã CLOSED. Manager receipt không được lọt branch này.
- `cash_events.cash_fund_movement_id` nullable + typed composite FK. Widen values/source branch đầy đủ: remittance âm với source id bằng typed FK; mọi branch cũ bắt buộc cột mới NULL, remittance bắt buộc payment_receipt_id/refund_payout_id/cash_source_use_id NULL. Backlink event type dùng regular marker columns như schema hiện tại.
- Thêm unique composite cần cho scope của count/stock snapshot/line/receipt; không thay unique source-use dùng chung OPENING/FUNDING.
- Không thêm closed-count backlink vào cash_sessions hoặc sửa ca CLOSED cũ thành count đã được duyệt; pairing và proof theo mục4.1.
- SQL CHECK/FK là bảo vệ cấu trúc. Model FinancialRecord + typed source proof/reconcile bảo vệ vòng đời ở application. Privileged raw SQL tampering được phát hiện bằng integrity checks; không tuyên bố CHECK chứng minh OLD/NEW immutability và không thêm trigger/definer.

## 6. Khóa, COUNTING và đóng ca nguyên tử

### 6.1 Lifecycle bridge

Contract `App\Modules\Payments\Contracts\ShiftCashLifecycle` được bind full sang `CashClose/Services/FullShiftCashLifecycle`, core sang `NullShiftCashLifecycle`. Core không đọc bảng tài chính hoặc dò bảng để đoán profile. Các method thực tế, cùng outer transaction của B07:

```text
lockShift(Site, shiftId, status) -> Shift
prepareBegin(User, Shift) -> ?array
begin(User, Shift, StockCount, prepared, CommandContext, payload, result) -> result + cash sidecar
assertChange(User, Shift, StockCount, verb) -> void
cancelled(User, Shift, StockCount, CommandContext, payload, result) -> void
prepareClose(User, Shift, StockCount, closeInput, CommandContext) -> ?array
closed(User, Shift, StockCount, ShiftCloseSnapshot, prepared, CommandContext, payload, result) -> result + cash sidecar
```

B07 khóa Site trước rồi gọi bridge: full khóa settings trước Shift/Cash. `prepareBegin` kiểm và chụp toàn bộ financial graph trước khi B07 khóa lot/balance. Null chỉ chấp nhận STOCK_ONLY và giữ result B07, không có SQL tài chính. Full STOCK_ONLY cũng không tạo cash count. Sidecar begin gồm `cash_count_id`, `cash_count_version`, `cash_cutoff_fingerprint`; sidecar close gồm hai ID/version đầu. Ca tiền cần cả hai count đã duyệt và đúng phiên bản.

### 6.2 Begin/cancel/close

1. CommandRunner claim như B07; giữ Site FOR UPDATE rồi Shift FOR UPDATE, kiểm current ACL/runtime/READY và version sau khi đợi khóa. Với CASH, tái sử dụng protocol của RefundContexts: Site → settings → Shift/Cash, rồi sorted customers/accounts và complete financial source graph; sorted IDs trong từng nhóm. Không đặt một thứ tự mới đảo khóa với B16. Site là điểm serial hóa writer của cùng điểm. Thu thập proof/cash cutoff trước khi lấy StockCountBook lot/balance locks.
2. Reprove cash ledger/current payout progression và **union** pending outgoing. Reject pending refund hoặc remittance chưa rõ; không nhìn immutable B15 creation paid/reserved=0 rồi kết luận không pending. Kiểm tất cả money/debt writers đều khóa Site và OPEN trước ghi, kể cả tạo account/adjustment có thể đổi tập account tại cutoff.
3. Dùng một timestamp từ Clock cho stock/cash cutoff. Tạo cả hai DRAFT counts và chuyển shift/cash sang COUNTING trong cùng TX. Bất cứ bước nào lỗi rollback cả hai. Source manifest là tập nguồn thực dưới khóa, không là ID/time heuristic.
4. Save/submit/approve cash count bằng version riêng. Duyệt exact counted/denominations/reason/cutoff fingerprint; sửa bản nháp làm invalid approval. Stock/cash có thể duyệt riêng nhưng Close cần cả hai approved đúng phiên và đúng cutoff. Không tự duyệt variance bằng quyền nhập số.
5. Hủy chỉ khi lần kiểm đếm còn nháp theo quy trình B07; nếu đã submit phải return về draft bằng quyền phù hợp trước. Không bỏ một approval đã final bằng việc hủy nửa bên. Cancel làm cả hai CANCELLED, cả shift và cash OPEN, shift.version tăng; cash financial version/sequence không đổi.
6. Close giữ khóa và exact shift/stock/cash count versions, reprove cutoff và approvals. Trước close, tập account/cash ledger/correction/progression trong COUNTING phải vẫn khớp cutoff; sau CLOSED, committed proof chỉ kiểm historical prefix, không bắt current account/cash của ca mới bằng snapshot cũ. Đưa hai count vào POSTING; CloseStockCount ghi các stock deltas đã duyệt + snapshot; cash count POSTED liên kết đúng snapshot; cash và shift CLOSED cùng actor/time; audit/outbox/result trong cùng outer TX. Không có intermediate commit, không gọi CloseShift lần hai, không event cho variance/final allocation. Failure ở stock/cash/snapshot/request result đều rollback.

Ca CLOSED không mở lại. Nhận bàn giao dùng context khác ở dưới, không tái dùng `CashLocks::shift()` chỉ chấp nhận OPEN để ép source shift mở lại.

## 7. Action, DTO, quyền và replay

### 7.1 Actions tối thiểu

| Lệnh | Điều kiện/chứng từ |
|---|---|
| Save/Submit/Return/ApproveCashCount | Cash count đang đúng COUNTING + current count/version; variance reason và approver có quyền |
| Create/Save/SendCashHandover | POSTED cash count từ CLOSED source; root allocation sum counted, gửi freeze plan |
| ReleaseRetainedCash | Root RETAINED, holder hiện tại có quyền, tạo child line immutable; không vượt cap đang giữ/chưa dành |
| ReceiveCashHandover | SENT đúng line/receiver/current site read+write quyền, positive actual, cap và receipt/source riêng |
| AcknowledgeCashDispute | Receiver ghi sự thật nhận thiếu/không nhận, không tạo cash source hoặc xóa trách nhiệm |
| ResolveCashHandover | Người được giao quyền xử lý, giấy tờ linked amount còn lại, không tự chuyển giấy thành actual receipt |
| CreateCashFundMovement | Current OPEN shift/cash, giver có quyền + available/headroom; immutable pending reservation |
| ConfirmCashFundMovement | Đúng recipient hiện hành, actual/partial facts rõ, current OPEN cash, dedicated typed negative event |
| CancelCashFundMovement | Giver hoặc admin được quyền, current read + confirmed_not_delivered/reason, không cash event |

Count tiếp tục begin/close qua B07; không tạo begin tiền độc lập khiến hai cutoff khác nhau. Preview read-only; GET không tạo count/handover/source/use/account. Đường nhận sau CLOSED khóa Site → source handover/header → line/child lines theo id → receipt/source; đường tiêu source mở/cấp quỹ khóa Site/target Shift/Cash rồi sorted source IDs và graph phụ thuộc theo protocol chung. Kiểm source session khác target session; không nhận nguồn còn ở chính session đó.

Child/root cần khóa cùng nhau trước cap: child receipts/resolutions roll up parent một lần. Receipt bổ sung tạo source mới, không sửa accepted trên receipt cũ. CashSource use vẫn consume toàn bộ confirmed source amount một lần; không hỗ trợ chia một source vào hai ca. Cần chia tiền thì actual receipts là các phần độc lập ngay từ lúc nhận.

### 7.2 DTO và permissions

DTO strict allowlist, UUID server scope, version là actual JSON integer, tiền chuỗi canonical, boolean strict; request text áp dụng RefundInput style UTF-8, byte/character bounds, không NUL. Request không nhận expected/cutoff manifests, accepted totals, cash projection, actor/confirmed_by hoặc arbitrary source_type.

HTTP lấy document ID từ đường dẫn và **từ chối** nếu client gửi lại ID đó trong body. Domain action nội bộ nhận ID đã được adapter ghép vào. Request chính xác:

| Mutation | Body ngoài ID đường dẫn |
|---|---|
| Count save | `expected_version`, `counted_amount`; tùy chọn `denominations=[]`, `reason=null` |
| Count submit/approve | `expected_version` |
| Count return | `expected_version`, `reason` |
| Create handover từ count | `expected_version` của cash count POSTED |
| Handover save/send | `expected_version`; `lines=[]` mặc định, mỗi dòng `destination_type`, `recipient_id`, `amount`; send phải phân đủ counted |
| Release retained line | `expected_version`, `destination_type`, `recipient_id`, `amount` |
| Receive line | `expected_version`, `actual_amount`, `evidence_note`; tùy chọn `same_keeper_recount=false` |
| Dispute line | `expected_version`, `amount`, `reason`, `evidence_note` |
| Resolve line | như dispute, thêm `responsible_user_id`; amount dương |
| Preview/create remittance tại cash session | `schema=1`, `expected_shift_id`, `expected_cash_version`, `recipient_id`, `amount`, `reason`; create thêm `preview_token` |
| Preview/confirm remittance | `schema=1`, `expected_version`, `expected_shift_id`, `actual_amount`, `remainder_not_delivered`, `reason`; confirm thêm `preview_token` |
| Cancel remittance | `schema=1`, `expected_version`, `confirmed_not_delivered=true`, `reason` |

`site_id` của remittance create/preview lấy từ `CashQuery::session` đã xác thực theo route, `cash_session_id` lấy route. Confirmation không nhận expected cash version của người nhận; token riêng đóng dấu cash version/progression hiện hành và được kiểm lại dưới khóa. Không trả cash aggregate trong preview cho receiver-only. Mọi mutation dùng request key như contract hiện có. Count/line/header expected version là JSON integer 1..4294967294, tiền là chuỗi 0..20 chữ số canonical; unknown field bị từ chối.

`denominations` tối đa30 dòng, mỗi dòng chỉ có chuỗi `denomination>0`, `pieces>=0`, không trùng denomination. Text không rỗng sau trim (trừ reason nullable khi save), UTF-8 hợp lệ, tối đa2000 ký tự/4000 bytes và không NUL. Close B07 giữ body cũ và nhận cặp `cash_count_id`, `cash_count_version` trong full profile; ca tiền cần đúng cặp, STOCK_ONLY từ chối cặp này, core từ chối field mới mà không query Cash.

Giữ quyền hiện có cash.view, cash.handover, shifts.close.request/close và inventory.count/adjust. Bổ sung quyền rõ nghĩa cash.count, cash.count.approve, cash.remit, cash.handover.resolve; seed tên hiển thị và role assignment có chủ ý. Người nhập không mặc nhiên có quyền approve; không cấm cùng actor nhập/duyệt nếu thực sự có quyền và policy không quy định tách người. Variance phải được trưởng điểm có quyền hoặc admin duyệt, đúng mục 24.11. Receiver chỉ đọc các chứng từ/custody liên quan nếu không có cash.view, không được nhìn tổng quỹ/danh sách tài khoản do được nhận một dòng.

Nguồn mở/cấp quỹ phải do đúng người nhận xác nhận; OpenShift không được thay người nhận bằng actor admin rồi coi custody đã chuyển. Nếu actor mở ca khác người chịu trách nhiệm/receiver, thiết kế phải có acknowledgement thật của receiver trước khi consume nguồn, không tự suy từ role admin. Chọn nhánh đơn giản cho MVP: receiver tự thực hiện bước xác nhận mở/cấp quỹ trong quyền của mình; helper nội bộ không làm giả hành động người nhận.

### 7.3 Idempotency / source result

Mỗi public mutation dùng actual CommandRunner, payload hash envelope `['site_id'=>site,'payload'=>normalizedPayload]` theo runner, không hash bare DTO nhầm với preview hash. Key scoped operation/actor như hiện tại. POSTED result bất biến; header/projection đang thay đổi không viết lại result lịch sử.

Replay cùng key thành công trả đúng canonical original result kể cả source shift đã CLOSED; vẫn kiểm current read ACL và committed typed source/claim provenance. Không chạy OPEN guard trước historical replay, không cho actor mất quyền đọc dùng key để lấy aggregate. Thay payload cùng key conflict, stale version/token không ghi delta. JSON object key order canonical, không so insertion-order `array_keys` của JSON đã qua MySQL.

Một operation code/source marker cho mỗi command. Kết quả tối thiểu whitelist gồm document_id/site/status/version và ID nguồn thực cần tra cứu; không serialize manifests, private fingerprints, account list, raw approval evidence hoặc cash aggregate sang receiver-only response. Query detail lấy current verified projection riêng, không giả result replay là trạng thái mới nhất.

## 8. Source proof và dependency DAG

Các lớp thực tế: `CashCountState`, `CashCountSources`, `CashAncestry`, `CashHandoverOrigin`, `CashHandoverState`, `CashHandoverSourceProof`, `CashFundMovementState`, `CashFundMovementSourceProof`, `CashReservationState`, `CashCloseQuery`, `CashCloseResultLookup` và `CashFundMovementResultLookup`. Không có proof chấp nhận generic `{source_type, source_id, amount}` không ràng typed FK.

Tách immutable facts và current projection như B15/B16:

1. Cash ledger prefix xác minh original receipt/funding/remittance/payout facts + applied correction versions ở prefix. Có verifier committed riêng, không gọi resolver chỉ chấp nhận POSTING cho source lịch sử.
2. Pending outgoing state xác minh claims/recipient/reservation/terminal backlinks hiện tại của refunds và remittances. Current paid/reserved phải từ progression thật; immutable obligation creation snapshot giữ nguyên.
3. `CashCountState` xác minh frozen prefix, cutoff accounts và original approval/close claim; không cần sửa snapshot khi nghĩa vụ trả tiếp, correction mới hoặc handover nhận thêm xảy ra sau đóng.
4. Handover source proof dựa count POSTED, immutable SENT root allocation và receipt/resolution typed graph; source eligible chỉ NEXT_SHIFT receipt thực. Không gọi current closed cash → count → current cash vòng tròn để tự chứng minh.
5. Mỗi remittance proof kiểm immutable pending claim và terminal actual event/counters ở historical prefix. Nó không gọi current full CashOutgoingState của chính session để chứng minh event của nó.

Graph reader có path/visited set và giới hạn graph hợp lý để reject self-reference/cycle/cross-site. Funding từ handover phải chỉ đến một cash count đã đóng khác session đích, graph nguồn hữu hạn đã được chứng minh; không dùng thời gian/UUID như bằng chứng duy nhất rằng không có vòng. Staged writer chỉ được ngoại lệ actual current pending claim đúng operation/actor/site/payload; read GET/reconcile không có ngoại lệ đó.

Cash availability là **union typed pending identities** của refund và fund movement. Mọi cash writer, CreateRefundIntent, confirm payout/remittance và same-origin negative correction cùng bảo toàn available >= 0 và counter headroom cho toàn bộ pending terminal events. Với N pending còn lại sau thao tác, phải giữ `cash.version_after + N <= 4294967295` và `cash.sequence_after + N <= 18446744073709551615`; create mới dùng N sau khi thêm, terminal dùng N sau khi giải phóng own intent. Cancel không tăng cash counters; terminal event tăng đúng một version/sequence. Count workflow không tiêu financial counter. Count/header/line dùng version riêng và kiểm giới hạn trước update; chúng không tiêu financial counter của session.

## 9. Các source phải sửa đồng bộ

| Nhóm | File/lớp |
|---|---|
| Core integration | `Modules/Inventory/StockCountCommands.php`, `Data/StockCountData.php`, `Services/CloseStockCount.php` khi cần hook nội bộ, `Modules/Shifts/Actions/CloseShift.php`, close report query |
| Profile contracts | `Modules/Payments/Contracts/ShiftCashLifecycle.php`, Null/Full implementation, `Providers/PaymentsServiceProvider.php`; OpenShift cash opening bridge giữ gate activation |
| Schema/models | M11 mới, CashCount/CashHandover/CashHandoverLine/CashHandoverReceipt/CashHandoverResolution/CashFundMovement, cập nhật CashSource/CashEvent/CashSession backlink nếu có |
| Cash commands | `Modules/Cash/Actions/{OpenCashSession,FundCashSession,PostCashEvent}`, CashLocks/CashAccess/CashData; các actions mới mục 7 |
| Typed readers | `Modules/Cash/Sources/CashSourceRegistry`, `Queries/{CashQuery,CashReconciliation}`, result lookups; mở rộng source kind/claim operation ở mọi nhánh |
| Refund/correction | `Payments/Refunds/Services/{CashReservationState,CashProjectionHistory,PrepareRefundPayout,RefundPayoutCommands}` và correction preparation/posting guard; dùng union pending, giữ historical money manifest cũ |
| Pure math | `Payments/CashClose/{Data,Math}` đã tích hợp; archive `drafts/b17/math/` giữ nguyên; phép tính không quyền/DB, expected literals độc lập |
| Web/API | full-only payments routes, controllers/HTTP DTO, Livewire CashCounts/CashHandovers và remittance form; OpenAPI version mới sau khi exact DTO ổn định |
| Notifications | full-only source resolver + outbox NT10 + current ACL safe routes, không thêm automatic accept/fund từ thông báo |

Danh sách cần `rg` kiểm trong implementation: mọi `source_kind === MANAGER_FUNDING_RECEIPT`, claim operation `cash.sources.confirm`, funding/opening allowlist, cash event enum/sign, version = event count + corrections, pending refund count/headroom và OPEN/COUNTING checks. Không chỉ patch writer rồi để historical read/reconcile từ chối dữ liệu mới.

[Math archive](../drafts/b17/README.md) giữ checkpoint standalone56/144. Backend đã chạy70/182 gồm math/movement/wide totals, cùng actual funding→remittance→funding ở sát giới hạn lưu trữ. Đây là các phạm vi khác nhau, không cộng chồng thành inventory duy nhất. `cash_source_amount` từ phép tính chỉ là actual candidate; domain quyết định eligibility bằng destination/actor/typed source graph.

## 10. CRM, outbox và báo cáo trong B17

CRM theo đặc tả Laravel4.12: `CashCounts/{Index,Shift,Form,Show}`, `CashHandovers/{Index,Form,Show,LineForm}` và `CashFundMovements/{Index,CreateForm,DecisionForm,Show}`. Remittance có hai bước dành tiền/giao thực tế, hiện receiver và trạng thái chưa rõ. Không dùng nút “đã gửi” như actual cash-out.

- Begin bị chặn bởi unresolved outgoing trả mã `CASH_COUNT_PENDING_OUTGOING` cùng hướng dẫn xác minh số thực giao, chỉ hủy khi đã xác minh hoàn toàn chưa giao rồi bắt đầu lại. Danh sách pending và chi tiết có trong các màn hoàn tiền/nộp quỹ theo quyền; không hiển thị lỗi nguồn ledger sai cho tình huống chờ xác minh bình thường.
- Count hiển thị expected/count/difference/reason/approver và source labels, stock/cash cùng cutoff; closed report bất biến, post-close corrections riêng.
- Handover hiển thị sent/actual received/documented/outstanding/current custodian riêng, child transfer và từng nguồn đã dùng/chưa dùng. Không đưa manager receipt vào catalog eligible OPENING/FUNDING.
- Người nhận hiện tên và role; ID là trace, không nhãn chính. Các link source/account/receipt theo current quyền; receiver-only không có cash.view không lộ tổng hoặc nợ toàn điểm.
- NT10 có bốn type `cash-handover.sent`, `.received`, `.discrepancy`, `.resolved`: mỗi event/source version/recipient chỉ một outbox; retry không nhân thông báo. Click thông báo cũ revalidate current ACL/source; không tự nhận, consume nguồn hoặc approve. Gửi hai lần cùng key không tạo event mới.

Query đọc một ReadSnapshot, phân trang bounded gồm cả receipts/resolutions của line. Journal trên CRM giữ intent trong trang và dùng request-result lookup khi mất phản hồi; không tuyên bố đã có journal offline/hard-refresh của Flutter B23. Browser evidence là Chrome thật với viewport desktop/tablet, chưa phải physical iPad.

Tổng custody không cộng đôi số expected của session đã đóng, counted allocation và cùng actual receipt; manager custody, nguồn NEXT_SHIFT chưa dùng, tiền đã vào quỹ đích và phần người cũ giữ là các trạng thái custody có nguồn. B18 làm báo cáo tổng hợp/CSV; B17 phải cung cấp DTO/nguồn đối chiếu đúng để không tạo nợ kỹ thuật về conservation.

## 11. Reconcile, migration và phục hồi

Mở rộng `crm:reconcile-cash` hoặc delegate thêm verifier nội bộ (không bắt buộc tạo CLI riêng) để kiểm hai chiều source↔event, source↔use và:

- Count cutoff expected/versions/source membership/receivable prefix + approval fingerprint + stock/cash close cùng scope/time/claim; không tự yêu cầu current account balance bằng frozen balance.
- Với mỗi cash count POSTED, xác minh cash/shift CLOSED và đúng stock count/snapshot/actor/time/claim. Migration không backfill count cho ca CLOSED cũ; không suy chỉ từ trạng thái CLOSED rằng đã có biên bản B17. Luồng close công khai mới luôn yêu cầu paired count.
- Root allocations = counted; child releases/caps không nhân allocation; accepted/documented/outstanding khớp immutable children, receipt actor/custody/claim đúng.
- Mỗi eligible actual NEXT_SHIFT receipt có đúng một source, tối đa một use chung OPENING/FUNDING. Manager/retained/ack/paper resolution không tạo nguồn sẵn dùng.
- Pending/terminal fund movement reservation, partial amount, event signed amount, actor/recipient/backlink/counters và union availability/headroom. Canceled movement không có actual cash event.
- Reconcile chỉ đọc. Không sửa projection, manifest, source kind hoặc tự hoàn thiện pending rows để làm kết quả xanh.

Upgrade từ M10 chỉ thêm cấu trúc nullable/typed checks, không sinh count/receipt/decision/actual money giả. Giữ toàn bộ bytes migration M08–M10. `down()` phải kiểm **trước DDL đầu tiên**: mọi M11 table không có dữ liệu kể cả draft/zero history, không có new typed source/event/backlink; nếu có thì từ chối và yêu cầu restore reviewed pre-M11 backup. Khi trống, gỡ FK vòng và widen checks theo đúng dependency order rồi mới DROP. Không silently xóa lịch sử/disable FK; historical B08/B15/M09 down tests phải tháo M11 trống trước và phục hồi theo chiều thuận.

[Hai diễn tập recovery thực](evidence/B17-ddl-recovery-20261203.md) đã đạt trên sandbox riêng: (1) baseline M10 bằng B14/B15/B16 commands thật→dump→fault sau CREATE M11 đầu→DROP/import→exact baseline→forward M11; (2) M11 có closed count, partial handover và actual remittance→dump→DROP/import→exact populated dataset. Raw mysqldump giữ nguyên byte và hash. Stream thực thi được dẫn xuất có hash riêng: bỏ toggle FK/UNIQUE chuẩn, structure/data trước, native ADD FOREIGN KEY với FK1 sau; cuối cùng dựng lại đúng CHECK từ rawdump do MySQL9.6 chuẩn hóa charset introducer khi ADD FK. Mọi rows/schema/check definition phải khớp strict canonical, không nới comparator. Sau restore118tables/420rows/27migrations,446FK/206CHECK,0orphan/violation;5reconcile chỉ đọc đạt/mutation0. Giữ failed CHECK-normalization attempt và bước khắc phục. Không dùng migrate:fresh thay restore hoặc downgrade M11 đã có lịch sử. Credentials/dump ở private0600/0700, tracked evidence chỉ metadata/hashes/commands an toàn.

## 12. Thứ tự triển khai và test bắt buộc

1. Chốt field contract JSON/DTO/math literal từ tài liệu; pure math không nhận quyền/DB hoặc tự tạo source IDs. Phân công schema, workflow/proof và API/UI theo file trước khi sửa source.
2. M11 native schema/model immutability + clean/upgrade/down tests; old migration hashes unchanged. Test typed NULL bypass, cross-site/session/line parent, wrong event type/sign và source uniqueness, phase staging/finalization.
3. Current cash outgoing union + dedicated remittance proof/poster; toàn bộ B16 pending/counter/prefix tests và B15 corrections vẫn pass. Không tăng financial version do đổi workflow.
4. Full/null count bridge và actual paired begin/save/submit/approve/cancel/close; inject lỗi từng boundary stock/cash/snapshot/audit/outbox/request result. AC61 core không Cash table query; full count cash+debt cutoff thật.
5. Handover allocation/partial receive/linked resolution/retained child transfer và typed source use. Mở/cấp quỹ ca tiếp theo dùng actual command adapter trong môi trường được phép test, provenance nói rõ public activation gate; không tuyên bố production activation B19.
6. CRM/API/NT10, OpenAPI exact routes/request/result/query schemas và actual response samples; test current ACL/redaction cả preview, list, detail và same-key replay.
7. Native UI WEB11 + targeted acceptance/concurrency + all reconciles + actual DDL recovery; broad core/full, statics/build và inventory nguồn sau source freeze. Có bằng chứng mới cập nhật checkbox/acceptance; không tick từ thiết kế.

| Nhóm | Vector cần có |
|---|---|
| Literal math | CN47 `expected1250000/count1240000/diff-10000`; CN49 allocation1240000; CN63 sent500000→actual400000→actual100000; zero count, positive/negative variance, overflow, denomination duplicate/mismatch |
| Atomic cutoff | CN22 collection vs Begin; refund/mid-remittance create/confirm/cancel vs Begin; hai Begin; close vs save/approve; Site wait rồi revalidate current ACL; account membership không đổi sau cutoff |
| Unknown payment | CN45 unknown refund hoặc remittance chặn begin, không được fake cancel; approved unpaid obligation không chặn; confirmed partial chỉ trừ actual và giải phóng đúng remainder |
| Count/close | Hủy/rebegin; không money/debt writer khi COUNTING; cùng cutoff/kho/quỹ close; variance approval/rights; không money event bù variance; missing response replay sau CLOSED CN17; B15 correction sau CLOSED không rewrite count |
| Handover | CN49/50/51/63; receiver tự nhận sau source CLOSED; same keeper hai ca explicit recount; hai receiver commands tranh cap; typed source dùng opening vs funding hoặc hai openings chỉ một thắng |
| Retained | Root allocation SENT không đổi; release child không vượt unallocated outstanding; hai releases cạnh tranh; actual receipt roll up một lần; manager child không eligible source; paper resolution không sinh tiền |
| Security/integrity | Wrong actor/site/recipient/current rights; stale version/token/payload key; hostile source IDs/claim tamper/partial null stages; JSON key order; cycle/self-use; safe receiver DTO không aggregate/account evidence leak |
| Reservation/headroom | Refund và remittance cùng dành phần cuối; corrected cash giảm nhưng pending còn; MAX version/sequence vẫn terminal được; cancel không cash bump, count state không cash bump |
| Outbox/UI | WEB11 actual routes/forms/read labels; NT10 retry/two sends/short receive/admin resolution/old notification click; không auto-confirm/source consume |
| Regression | AC61 trên core; B14 original result replay + B15 source chain + B16 actual payout/current progress/prefix; down dependency tests; native FK ON và clean/upgrade/recovery |

## 13. Checkpoint nghiệm thu

B17 đóng11/11checkbox, checklist188/278/CRM188/210. [Bằng chứng](evidence/B17-cash-close-20261203.md), [inventory](evidence/B17-regression-inventory-20261203.json) và [map](evidence/B17-acceptance-map-20261203.md) ghi exact profile/ID: core1925/16281; full2539/26162 theoID cuối; native2/44 và affected1/25; OpenAPI0.17/core141/full198 và98actualHTTP samples; cả hai recovery exactcanonical đạt. Giữ mọi attempt lỗi cùng cách khắc phục, không gọi union là một frozen full run. Tiếp B18 báo cáo; B19/G-CRM, public activation tiền và Flutter còn mở.
