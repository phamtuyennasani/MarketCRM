# B18 — Hợp đồng báo cáo tiền, nợ, quỹ và bàn giao

**DA_CODE / DAT local — 2026-12-03. B18 đạt10/10; [bằng chứng](evidence/B18-financial-reports-20261203.md) và [inventory](evidence/B18-regression-inventory-20261203.json) đã chốt. G-CRM còn B19.**

Căn cứ [plan 24.6–24.8](../PLAN_CRM_FLUTTER.md), [B18.01–B18.07](../PLAN_KY_THUAT_CRM_FLUTTER.md), [Laravel 4.13/WEB12](CRM_LARAVEL_IMPLEMENTATION.md), CN11/13/14/25/30/43/48/52/54/60/61. Tên field/kind/service mới dưới đây là đề xuất để review, không phải API đã phát hành. Không tạo phân bổ thu nợ cộng dồn vào hóa đơn cũ.

## 1. Nguồn đọc và bất biến

Các đường dẫn trong bảng nằm dưới `backend/app/Modules/`.

| Nguồn hiện có | Dùng cho B18 | Giới hạn phải giữ |
|---|---|---|
| `Reporting/Services/SalesReportData::capture()` | Doanh thu/đơn/kg, trả và điều chỉnh bán | Thu nợ hoặc payout không tăng/giảm doanh thu lần nữa; đơn mua nợ toàn bộ có thể không có receipt. |
| `Payments/Corrections/Services/ReceiptCreationState::read()`; `EffectiveReceiptState::readProvenReceiptCreationOnly()` | Phiên bản receipt, tiền và attribution segments | Dùng một revision phù hợp; helper nhận sourceVersion cho lịch sử, không SUM mọi revision. |
| `Payments/Refunds/Services/ReturnFinancialState::read()/readApprovedCreationOnly()` | Hàng trả chờ xử lý; quyết định F/C | Stock POSTED chưa phải đã giảm nợ hoặc đã chi F. |
| `Payments/Refunds/Services/RefundObligationState::read()` | Creation/current/intents/payouts đã proof | Current không tự hỗ trợ historical as_of; cần adapter prefix B18. |
| `receivable_entries`; `Receivables/Queries/ReconcileReceivablesQuery` | Sổ nợ và account+sequence | Không dùng balance hiện tại hoặc receipt KPI để thay ledger lịch sử. |
| `Payments/Refunds/Services/CashReservationState`; `CashProjectionHistory::prefix()`; `CashClose/Services/CashFundMovementState` | Quỹ mở, actual event, correction áp quỹ, reservation | Reservation không phải đã chi; chỉ correction có projection áp cùng session mới đổi quỹ. |
| `Payments/CashClose/Services/CashCountState`; `CashHandoverState`; `CashHandoverSourceProof::receipt()/uses()` | Biên bản đóng, custody, actual nhận và source dùng | Root RETAINED đã tổng hợp child; source use không tạo một lần thực nhận mới. |
| `Inventory/Queries/ReadSnapshot`; `Reporting/Services/ReportExportService` | Một snapshot đọc; artifact CSV bất biến | Không lồng query facade tự mở RR; không public raw source manifests. |

`retained = current_sale + debt_collection + historical_refund_received`. Phần historical refund không giảm sau payout; `remaining = approved - paid`, `available = remaining - reserved`. Debt luôn `closing = opening + signed entries`; variance đếm quỹ không là debt/cash event. Grain là source/entry/event/intent gốc, không phải số claim replay/alias/audit/outbox.

## 2. Mode, as_of, kỳ và dimensions

| Mode đề xuất | Nguồn và nghĩa |
|---|---|
| `ORIGINAL` — Biên bản đã chốt | Stock close/cash count đã POSTED, cutoff và **source versions lúc chốt**; không luôn là receipt revision1. CN61 có thể đóng bằng revision2. |
| `EFFECTIVE` — Sau đối soát | Receipt classification theo revision đã duyệt tới as_of, có link điều chỉnh; không viết lại count/biên bản cũ. |

Drilldown riêng “Lần ghi nhận gốc” vẫn mở revision1. Ca chưa đóng: đề xuất ORIGINAL `available=false / SHIFT_NOT_CLOSED`; legacy CLOSED thiếu M11 count ghi “Không có biên bản quỹ B17”. Không thay bằng0 hoặc balance hiện tại. Tổng nhiều ca phải công khai các ca thiếu biên bản, không gọi tổng một phần là hoàn tất.

`as_of` là UTC microseconds, không tương lai, chuẩn hóa một lần; `data_as_of` là mốc capture riêng. Hiển thị ngày địa phương và nhãn ca `02/12/2026 → 03/12/2026`. Timestamp không bảo đảm mọi transaction đã commit trước wall-clock đều được thấy: manifest ghi đúng IDs/versions/sequence/fingerprint thực đọc; bản xuất không tự nhận commit muộn.

Chọn một kỳ, khoảng kỳ đủ hai đầu **hoặc** khoảng ngày; không trộn period/date ranges. Ngày địa phương chuyển thành UTC nửa mở `[from,to)`. EFFECTIVE chọn revision cuối POSTED tới as_of theo chuỗi source_version, không UUID; pending/rejected không trở thành effective revision. Progression obligation/custody phải dựng prefix đã proof; không lấy paid/reserved hiện tại cho mốc cũ.

ORIGINAL proof toàn chuỗi và POSTED count, chọn prefix POSTED có posting_cash_session_id bằng original_cash_session_id (mặc định revision1). Same-session bắt buộc nguồn OPEN; COUNTING chặn correction; sau CLOSED không quay lại original session. Đối chiếu receipt event, nonzero applied corrections với saved cutoff và effect entries với receivable prefix. Delta0/no-effect vẫn dùng session witness, không chỉ timestamp<=cutoff: post-close FrozenClock cùng giờ phải bị loại. B18 lưu selected revision/fingerprint, không sửa M11.

| Chỉ số | Kỳ/ca chọn nguồn và grain |
|---|---|
| Revenue | Sale/return/price line theo kỳ chứng từ revenue hiện có. |
| CURRENT_SALE/DEBT_COLLECTION/retained | Một effective receipt; kỳ **thực thu gốc**. Correction B có thể đổi KPI của A. |
| Correction activity | Một correction và effect leg; kỳ xử lý/posting, kèm origin. Chỉ giải thích, không cộng lại vào effective totals. |
| Debt | Một receivable entry theo account+sequence; kỳ ghi sổ, opening/closing cùng mốc. |
| Approved refund / actual paid | Lần lượt kỳ duyệt obligation / kỳ actual payout. Remaining/reserved là số dư tại as_of; cohort nguồn phải gắn nhãn riêng. |
| Cash/count | Session/shift và cutoff, không SUM số dư cuối A với opening B của cùng tiền. |
| Custody | Root allocation theo origin period; receipt/decision có activity_at, activity_period_id=null vì không được lưu. Source use có target shift/period thật. |

Với `pay_cash` ở chế độ DATES, cohort SESSION gồm phiên có ít nhất một opening/event tiền, correction thực sự áp quỹ, hoặc count begin/cancel/close đã proof nằm trong `[from_at,to_at)`. Count begin không có cash movement vẫn chọn phiên; không suy lịch sử từ lần save nháp hiện tại. Phiên chỉ mở sau `to_at` không thuộc cohort. Số dư/prefix, reservation và trạng thái của các phiên đã chọn vẫn tại `as_of` chung; summary dòng tiền/chênh đếm chỉ cộng activity trong khoảng. ALL và chọn kỳ giữ nguyên cohort theo session/period. Không cộng các số dư cuối thành một tổng tiền toàn hệ thống.

`seller_id` từ sale, `collector_id` từ receipt.posted_by gốc, approver/cashier/correction actor là dimensions riêng. Đề xuất seller-filtered collections chỉ gồm checkout có sale khớp và mang nhãn “Thu gắn đơn của người bán”; standalone không có seller. Hai filter seller+collector là phép giao. Revenue không nhận collector filter; debt balance không nhận seller/collector filter, chỉ activity có actor.

Customer grouping dùng effective segments, không gán nguyên header receipt cho customer rồi cộng segments lần nữa. Một receipt có thể chia beneficiary sau correction. Toàn hệ thống group `(customer,site)` rồi customer; không đếm số account thành số khách. NOT_INITIALIZED/thiếu account là chưa có số đối chiếu, không tự coi balance0.

Công nợ trong khoảng cần xác nhận tài khoản đã được khởi tạo tại mốc kết thúc khoảng, không dùng READY hiện tại để suy số0 trong quá khứ. `known_at = min(as_of, to_at−1µs)` cho DATES; chọn kỳ dùng mốc00:00 của ngày `end_date` cuối cùng theo timezone lưu trên kỳ, trừ1µs (end_date là đầu mốc kết thúc không bao gồm). ALL dùng `as_of`. Cả initialized_at và primary completion của opening/native creation phải <=known_at. Nếu chưa đủ, các số tiền public là null, account chưa xác định và tổng không complete; số dư không tự thành0 dù opening được nhập sau đó. Việc này chỉ giới hạn khả năng biết số dư, không thêm/đổi bút toán.

## 3. Receipt, debt, refund, cash và custody không bù ngầm

- Receipt KPI xuất riêng current_sale, debt_collection, historical refund, retained, tender/change và signed correction deltas. All-credit/P0 có settlement snapshot và SALE_CREDIT dù không có receipt0; thu nợ độc lập không thêm đơn/kg/revenue.
- Debt lấy OPENING/SALE_CREDIT/DEBT_COLLECTION/RETURN_DEBT_CANCEL/CORRECTION/ADJUSTMENT/REVERSAL theo sổ. Correction xử lý ở B không viết lại debt A, dù receipt KPI A EFFECTIVE đổi. F payout không giảm nợ lần hai; pending return không tự giảm nợ.
- PENDING_RETURN dùng source_period_id/source_shift_id bất biến làm origin cohort; occurred_at là primary registration completion. Không suy kỳ B từ thời gian đăng ký khi chứng từ không lưu posting period cho transition đó. Lọc kỳ theo origin và lọc ngày theo occurred_at phải mang nhãn rõ.
- Refund creation bất biến trong receipt after_manifest khác live progression. `EffectiveReceiptSnapshot.body.obligations` không dùng paid0 làm current; đọc `currentObligations`/proven progression. RETURN không xóa receipt lúc mua; CORRECTION historical refund vẫn giữ sau chi đủ. Không bù obligation vào account balance.
- Quỹ mở: `opening + funding + original_retained - actual_payout - actual_remittance + applied_same_origin_retained_delta`. Tiền thừa đã nằm ngoài retained. Classification delta0 không đổi cash; pending refund+movement chỉ trừ available, không trừ posted/expected.
- COUNTING đọc frozen cutoff/current phase; CLOSED đọc count đã POSTED, expected/count/difference và source revisions bất biến. Sửa sau đóng chỉ giải thích chênh cũ, không trừ quỹ mới hoặc sửa actual opening. `difference=counted-expected` có dấu; không sinh variance event/entry.
- Custody root: `sent = actual_accepted + documented_responsibility + unresolved`. Dispute không giảm unresolved; paper resolution không là actual receipt/source. MANAGER actual không là eligible site funding.
- RETAINED parent đã chứa child actual/documented: `unassigned_retained = parent.outstanding - SUM(child.outstanding)`. Không SUM parent+child sent hoặc outstanding. Derive người đang giữ theo actual receipt/usage, không gán toàn amount cho giver cố định.
- Mỗi actual NEXT_SHIFT receipt có tối đa một eligible source và source tối đa một use OPENING/FUNDING. Use không tạo actual receipt lần hai. Final allocation chia counted còn lại; mid-shift remittance đã trừ trước count, không cộng final handover thành lần chi nữa.

## 4. Một RR và quyền rõ theo report family

Một capture: normalize/authorize → mở **một** `ReadSnapshot::run()` trên mysql_report → underlying proof readers `lock=false`, cùng connection → chọn historical prefixes → Money/BrickMath exact integer strings → tổng trước pagination → explicit public DTO và private manifest → đóng RR, recheck ACL. Không writer/backfill, `assertPosting`, pending bypass hoặc nested RR. `ReportQuery`/`RefundQuery`/`CustomerAccountQuery`/`CashCloseQuery` là facade tự mở snapshot: reuse underlying services hoặc tách capture do caller sở hữu snapshot.

Historical inclusion yêu cầu business posted_at <= as_of **và** primary request_results.posted_at <= as_of. Đây là logical command-completion marker, không khẳng định real commit wall-clock. Terminal alias không đổi primary time. CREATE intent/movement, retained release và registration không có business posted_at riêng: dùng primary completion làm occurred_at, không gán Eloquent created_at của framework thành thời gian nghiệp vụ. Nếu các gate tạo sequence/version prefix không liên tục, fail409; không tự bỏ chứng từ giữa chuỗi. ORIGINAL vẫn dùng exact same-origin-session witness.

Manifest private gồm filters/mode/scope/as_of/data_as_of; receipt ID+revision+hash; count/cutoff; account ending sequence; obligation/intent/payout progression; handover/line/receipt/decision/use versions. Sort canonical, giữ sources tạo số tổng; không đưa raw private cash/account facts lên Livewire/public response. Current proof đầy đủ chưa có nghĩa historical prefix adapter đã tồn tại.

| Family | Quyền đang có, đề xuất dùng tại từng site |
|---|---|
| Revenue | reports.view + sales.view; customer labels/filter thêm customers.view. |
| Collections/refunds | reports.view + payments.view; named customer/recipient thêm customers.view; sale details thêm sales.view. |
| Customer debt/profile | reports.view + payments.view + customers.view. |
| Full cash/count/custody | reports.view + cash.view; customer/account breakdown thêm payments.view + customers.view. |
| Receiver-related custody | Giữ cash.handover và exact actor/site B17; không mở total report chỉ vì có liên quan một dòng. |

Không tự thêm quyền `receivables.view` chưa có. Explicit site IDs phải authorize tất cả; implicit “toàn hệ thống” là các site được cấp, ghi scope rõ. Không suy từ role/periods.manage, không rò qua counts/raw JSON/link; field thiếu quyền phải omit. Customer debt toàn hệ thống cần quyền payments/customer ở mọi site trong scope, không buộc cash.view. Drilldown/export/download recheck current rights.

## 5. Kiểm tra schema, route, strict filters và export

**Dependency xác nhận từ source:** core migration `2026_12_02_210000_create_report_exports_table.php` có native `report_exports_values_check` chỉ cho sáu kind dashboard/sales/stock/costs/waste/transfers; `kind VARCHAR(16)`. Không thấy bảng report_runs hiện có. Thêm financial kinds vào report_exports cần **M12 additive**; không sửa migration đã áp dụng. Đề xuất keys `pay_revenue/pay_collections/pay_receivables/pay_refunds/pay_cash/pay_handovers` đều <=16; forward mở CHECK, rollback từ chối khi còn financial artifacts, giữ nguyên B11 exports. Root đã duyệt keys và M12 additive; schema triển khai theo ownership riêng.

`ReportFilters::KINDS` và allowed fields đang strict; chưa có mode/collector/date family. `ReportingAccess::scope()` default về stock.view: phải thêm financial branches explicit, không để unknown financial kind lọt default. Financial providers/queries/routes full-only; core không bind/query money tables. `ReportLabels`/query dispatch/exports phải hiểu cùng registry kind đã duyệt.

CRM dùng sáu route `/crm/reports/payments/{revenue|collections|receivables|refunds|cash|handovers}` theo 4.13; API financial namespace đề xuất tương ứng, cần chốt contract. Existing `/reports/{kind}` có whereIn sáu kind nên hiện không bắt payments path; vẫn đăng ký static financial route có enum/full guard rõ trước generic khi tích hợp, test route resolution cả hai profiles, không nới generic `{kind}` không giới hạn.

`ReportingAccess::export()` hiện kiểm **created_by=actor + saved permission_requirements + current ACL**; phải giữ owner check và lưu đúng quyền theo financial kind/scope/các fields đã capture. Không chỉ check reports.view lúc download; replay cùng key cũng reauthorize. Cost-only requirements của B11 không được làm thiếu payments/customer/cash rights hoặc ép finance vô lý cần stock.view.

Đã chọn **export A, financial-only**, giữ DTO B11: màn hình trả fingerprint normalized filters/mode/scope/as_of + canonical sources/public result; POST export gửi đúng filters/as_of và expected_source_fingerprint, recapture một RR, khác thì409 stale/no row/file. Hash không chứa volatile data_as_of/pagination; phải chứa nguồn và giá trị hiển thị. Writer giữa GET/POST không được âm thầm đổi CSV; stale cần xem lại mốc mới. Download dùng immutable result_snapshot/source_manifest/csv_content/SHA, không query current money.

Giới hạn20000 sources/rows, CSV5MiB. Không TTL tự xóa trong B18; exports bất biến giữ lại, retention vận hành cấu hình B19.

CSV UTF-8/BOM+fputcsv; server canonical signed numerics tách untrusted text. Encoder hiện đã nhận prefix control/whitespace trước `=+-@` và giữ numeric string; B18 cần regression tab/CR/LF/space/formula/DDE/quotes và checksum, không coi quoting đơn thuần là đủ. Không cắt âm thầm nguồn/rows; vượt giới hạn trả hướng dẫn thu hẹp scope.

## 6. Golden hai ca — expected literal độc lập

**Fixture đang triển khai bằng actual B13–B17 commands**, không raw insert money graph hoặc dùng query/calculator đang test sinh expected. Ca A `04/12→05/12`, B `05/12→06/12`, sau prehistory ngày03/12, cùng site P. Seller S, standalone collector C, keepers K-A/K-B, manager M có đúng quyền/actor riêng.

Tiền sử: debt X0/W300000/R100000/Z1700000, tổng2100000; obligation O0 có nguồn thật đã duyệt trước A còn250000; opening A actual500000. O0 approval không thuộc activity A/B.

1. A bán X10000000,100.000kg; S wholesale checkout tender7000000/change0/retained7000000, credit3000000. C thu Z1700000 và D-W300000 cho W. Tổng retained9000000.
2. A payout O0 actual250000, remit actual8000000 qua receiver confirm. Expected1250000; counted1240000/difference−10000 được duyệt, paired close thật, không pending outgoing.
3. Root handover NEXT_SHIFT740000 K-B + MANAGER500000 M. First actual K-B500000/M450000, outstanding290000. B opening từ actual source500000; late receive240000 tạo source mới FUNDING240000. Manager thiếu50000 xử lý paper, không source.
4. B CUSTOMER-correct D-W300000 từ W sang R chỉ nợ100000: restore W+300000/apply R−100000/O1 refund200000; retained300000 không đổi. A closed nên correction không đổi cash A/B.
5. O1 checkpoint approved paid0/remaining200000; intent100000 pending → actual payout100000; new intent → actual payout100000. Historical refund vẫn200000. B cuối expected=counted540000/difference0. Đã chọn hai lần payout100000 để chứng minh progression.

### 6.1 Receipt/revenue và seller/collector

| Chỉ số | A ORIGINAL | A EFFECTIVE sau B | B activity/new receipts |
|---|---:|---:|---:|
| Revenue / orders / kg | 10000000 / 1 / 100.000 | 10000000 / 1 / 100.000 | 0 / 0 / 0.000 |
| CURRENT_SALE | 7000000 | 7000000 | 0 |
| DEBT_COLLECTION | 2000000 | 1800000 | 0 |
| Classified received | 9000000 | 8800000 | 0 |
| Historical refund received | 0 | 200000 | 0 |
| Retained | 9000000 | 9000000 | 0 |
| Correction debt/refund/retained delta | 0 | Không cộng lại | −200000 / +200000 / 0 |

D-W ORIGINAL W:DEBT300000 → EFFECTIVE R:DEBT100000+REFUND200000. W không còn nhận header300000 trong effective collection; W vẫn có restore entry B. Seller S revenue10m/linked received7m; collector C original2m/effective classified1.8m+historical refund0.2m=retained2m; standalone không tăng order count.

### 6.2 Debt ledger

| Customer | Opening A | A delta | Closing A | B delta | Closing B |
|---|---:|---:|---:|---:|---:|
| X | 0 | +3000000 | 3000000 | 0 | 3000000 |
| W | 300000 | −300000 | 0 | +300000 | 300000 |
| R | 100000 | 0 | 100000 | −100000 | 0 |
| Z | 1700000 | −1700000 | 0 | 0 | 0 |
| **Total** | **2100000** | **+1000000** | **3100000** | **+200000** | **3300000** |

A ledger collection2m không thay bằng effective receipt1.8m. Payout O1 không giảm debt thêm200000. Historical trước correction vẫn3100000, sau correction3300000, độc lập receipt mode.

### 6.3 Refund progression và actual payout

| Mốc | O0 paid/remaining | O1 approved/paid/remaining/reserved/available | Payout ca B lũy kế |
|---|---|---|---:|
| Trước A | 0 / 250000 | Chưa có | 0 |
| Sau A payout250000 | 250000 / 0 | Chưa có | 0 |
| B correction | 250000 / 0 | 200000 / 0 / 200000 / 0 / 200000 | 0 |
| Intent1 pending | 250000 / 0 | 200000 / 0 / 200000 / 100000 / 100000 | 0 |
| Payout1 | 250000 / 0 | 200000 / 100000 / 100000 / 0 / 100000 | 100000 |
| Payout2 | 250000 / 0 | 200000 / 200000 / 0 / 0 / 0 | 200000 |

Obligation opening250000 + approved B200000 − actual paid A/B450000 = closing0. D-W historical received300000 vẫn gồm debt100000+refund200000 sau chi đủ; O1 remaining0 không làm lịch sử còn100000.

### 6.4 Cash/count và custody

| Thành phần | A close | B opening | B funded | B payout1 | B payout2/close |
|---|---:|---:|---:|---:|---:|
| Opening | 500000 | 500000 | 500000 | 500000 | 500000 |
| Customer retained | 9000000 | 0 | 0 | 0 | 0 |
| Funding | 0 | 0 | 240000 | 240000 | 240000 |
| Actual payout | 250000 | 0 | 0 | 100000 | 200000 |
| Actual remittance | 8000000 | 0 | 0 | 0 | 0 |
| Applied retained delta | 0 | 0 | 0 | 0 | 0 |
| **Expected cash** | **1250000** | **500000** | **740000** | **640000** | **540000** |
| Counted / difference | 1240000 / −10000 | Chưa đóng | Chưa đóng | Chưa đóng | 540000 / 0 |

Golden wholesale có change0; CN48 retail750000/change250000 kiểm riêng, không trừ change lần hai; final handover1240000 không là cash event trừ expected1250000; variance−10000 không là payout/debt. B chưa late nhận không được opening740000.

| Custody root checkpoint | NEXT sent/accepted/outstanding | MANAGER sent/accepted/documented/outstanding | Total accepted/documented/outstanding |
|---|---|---|---|
| SENT | 740000 / 0 / 740000 | 500000 / 0 / 0 / 500000 | 0 / 0 / 1240000 |
| First receives | 740000 / 500000 / 240000 | 500000 / 450000 / 0 / 50000 | 950000 / 0 / 290000 |
| Late NEXT receive | 740000 / 740000 / 0 | 500000 / 450000 / 0 / 50000 | 1190000 / 0 / 50000 |
| Paper50000 | 740000 / 740000 / 0 | 500000 / 450000 / 50000 / 0 | 1190000 / 50000 / 0 |

Eligible sources chỉ500000+240000, dùng một lần opening/funding B. Manager actual450000 và paper50000 không là source. Không gọi total1240000 “đã nhận đủ”: actual1190000+documented50000.

## 7. Oracle phụ và bằng chứng kiểm thử triển khai

Các case phụ độc lập, không cộng totals golden chính. Mapping kiểm thử và artifact thực được ghi trong B18-source evidence; không suy kết quả của API/WEB12 từ các ca nguồn này.

| Mã/case | Literal và expected |
|---|---|
| CN11 | Một customer tại4site:1000000+2000000+0+500000=3500000 cùng as_of; một khách/bốn account; từng site mở được, scope thiếu quyền ghi rõ. |
| CN13/14/48 | Receipt700000=400000+300000, không thành1400000; sale10m/checkout7m/debt2m/retained9m/credit3m theo golden; change/payout không trừ hai lần. |
| CN25/54 | Debt T0=1000000; T1 collection200000→800000; T2 adjustment+50000→850000. As_of T0/T1 không đổi bởi T2. |
| CN30/52 | A event1m/count expected1m/counted800k/difference−200k; B sửa retained800k: count A giữ nguyên, effective receipt800k, B correction−200k, payout0/cash B không đổi. |
| CN43/60 | Approved250000 nhưng chưa trả: paid0/remaining250000/cash chưa giảm; D-W300k→debt100k+refund200k rồi actual200k giữ historical300k/remaining0. |
| CN61 | Open event1m→approved retained800k→replay→close: event1m+applied delta−200k, expected800k, payout0; ORIGINAL cutoff dùng revision sửa. |
| RETAINED child | Root500k/release300k/receive200k/document50k: root accepted200k/doc50k/out250k, child out50k, unassigned200k; không SUM sent thành800k. |

Mapping nguồn đã chạy (chi tiết số assertions, artifact/hash trong `evidence/B18-source-20261203.md`):

| Oracle | Test nguồn và kết quả đã xác nhận |
|---|---|
| CN11 | FourSiteReportSnapshotTest: actual200000 collection giữa RR;3500000 cũ/3300000 mới, một khách/bốn ready accounts. |
| CN13/14 | AuxiliaryFinancialReportsTest: một receipt700000=400000 sale+300000 debt; một đơn, cash700000, không1400000. Golden hai ca do root xác minh riêng. |
| CN48 | AuxiliaryFinancialReportsTest xác nhận750000/change250000/retained500000; RetailRefundReportsTest thêm actual return/refund250000: receipt vẫn500000, net revenue/cash/count250000, không trừ change/refund hai lần. |
| CN25/54 | AuxiliaryFinancialReportsTest: actual1m→800k→850k; later adjustment giữ nguyên rows/fingerprint T1 và không đổi cash. |
| CN30/52 | AuxiliaryFinancialReportsTest: post-close1m→800k, count A1m/800k/−200k bất biến, B delta−200k/cash0/payout0. |
| CN43/60 | FinancialDataTest dùng approved200k (cùng invariant của literal250k): unpaid/reserved/actual tách riêng; payout100k+100k không xóa historical300k. Golden O0 approved250k/actual250k do root xác minh riêng. |
| CN61 | AuxiliaryFinancialReportsTest: same-session−200k/replay một lần/close800k/ORIGINALrevision2. |
| RETAINED child | FinancialDataTest:500k/300k/200k/50k, rootout250k/childout50k/unassigned200k, historical capture không đổi. |

[Bằng chứng nguồn và auxiliary](evidence/B18-source-20261203.md) ghi ba target disjoint19/142,6/120,2/47:27case duy nhất/309assertions. [Bằng chứng query/golden của root](evidence/B18-financial-reports-20261203.md) ghi golden1/38PASS nằm trong focused11/94, không cộng lặp. Đây là kết quả từng phạm vi; B18.K1/K2/D1 đã đóng bằng inventory/core/full/API/UI/native cuối trong bằng chứng tổng, không cộng lặp các target.

Test cần đối chiếu ở gate chung: mọi cell literal/source refs; same-timestamp revisions; historical progression; one-RR với writer giữa panels/bốn site; exact scope/redaction/revocation; screen/CSV cùng capture và injection; route/profile+M12 upgrade/down preserving B11 exports. WEB12 phải chọn seller/collector, đổi modes, mở sources, đối chiếu golden/CSV, không chỉ render trang. B12 reports và B14–B17 reconcile không bị mutation. Các ca source có kết quả thực ở bảng mapping trên; API/WEB12/export/schema/regression phải đối chiếu evidence do từng owner cung cấp, không mặc định PASS từ thiết kế.

## 8. Quyết định đã chấp nhận và giao diện triển khai

- ORIGINAL=frozen cutoff/session witness; revision1 drilldown; period/date/actor matrix và activity/cohort labels như trên.
- Full-only pay_* registry/M12 additive CHECK/down guard; strict routes/filters; quyền theo family và owner/current ACL export.
- Historical adapters proof toàn current committed chain rồi chọn prefix; không UUID-order/pending bypass.
- Export A/20000 sources+rows/5MiB/no TTL; golden hai payout100000 và O0 có actual prehistory source.

Bốn service Reporting/Financial/Services/{ReceiptReportData,RefundReportData,CashReportData,HandoverReportData} có cùng `capture(Connection $db,array $filters,?array $periodIds): array{summary:array<string,mixed>,rows:list<array<string,mixed>>,manifest:array<string,mixed>}`. Caller sở hữu một mysql_report RR, truyền site scope đã authorize, normalized mode/as_of/date/actor filters, periodIds=list<string>|null. Services không mở RR/lock/write; root Query owns presentation/redaction/links. Rows tiền là canonical strings, versions/counts là int; manifest private.

| Service | Grain/row_type và prefix |
|---|---|
| ReceiptReportData | RECEIPT theo revision đã chọn + CORRECTION activity riêng; source_id/site/period/shift/time, collector/seller, segments/money, selected version/fingerprint. ORIGINAL như witness trên; EFFECTIVE theo POSTED version prefix tới as_of. |
| RefundReportData | OBLIGATION + PENDING_RETURN; creation/current-at-as_of/intents/payouts tách riêng, fold CREATE/POST/CANCEL theo obligation version sau fullproof. Opening+approved−actualpaid=closing; current balances common as_of không bị receipt mode viết lại. |
| CashReportData | SESSION với basis OPEN/COUNTING/CLOSED/LEGACY_UNAVAILABLE; full cash/reservation proof rồi event+applied correction prefix, hoặc exact count cutoff. Không SUM end balances của ca nối nhau thành live cash. |
| HandoverReportData | HANDOVER_ROOT; full origin/use proof rồi header/line versions, child release, actual receive, decision/use prefix. Children nested; totals chỉ roots; activity_period_id=null, target use period giữ nguyên. |

Thứ tự: source/prefix+literal test → query/access/M12 → export exact snapshot → CRM sáu reports/customer finance/dashboard → feature/concurrency/WEB12/core+full → evidence. Chuỗi kiểm tra này đã hoàn tất local; checklist/acceptance cập nhật từ kết quả thực. B18 DAT không tự đóng G-CRM hoặc Flutter.
