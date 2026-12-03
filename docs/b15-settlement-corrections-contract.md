# B15 — hợp đồng sửa phiếu thu và sửa nhầm khách

**DAT_LOCAL — 03/12/2026.** Schema/domain/workflow/API/query/CRM đã tích hợp và kiểm; B15.01–.08/K1/K2/D1 đạt trong phạm vi local. [Bằng chứng](evidence/B15-corrections-20261203.md) ghi hồi quy core1552/full1870, targeted CN59/UI, native và giới hạn focus automation. Runtime tiền vẫn mặc định tắt đến B19; B16–B18 còn phụ thuộc và chưa làm Flutter.

Căn cứ ưu tiên: [plan gốc 24.5, 24.6, 24.8, 24.9](../PLAN_CRM_FLUTTER.md), [B15.01–.08](../PLAN_KY_THUAT_CRM_FLUTTER.md), [đặc tả CRM 4.10](CRM_LARAVEL_IMPLEMENTATION.md), [hợp đồng B14](b14-payments-checkout-contract.md). Bảng/field và các giới hạn bên dưới phản ánh source B15 đã ghép; những phần B16–B18 được ghi rõ là phụ thuộc tiếp theo.

## 1. Phạm vi và những quyết định đã có căn cứ

1. Nguồn là `payment_receipts` POSTED của B14, loại CHECKOUT hoặc DEBT_COLLECTION, trong cùng điểm. Không sửa số dư bằng form tự do, không sửa đè receipt/component/snapshot/event/entry gốc.
2. Yêu cầu sửa có workflow PENDING_APPROVAL → POSTED hoặc REJECTED. Chỉ POSTED thay hiệu lực. Nhiều yêu cầu có thể cùng chờ trên một revision, nhưng chỉ một được duyệt nối tiếp revision đó. Yêu cầu stale phải xem lại và lập yêu cầu mới, không tự chuyển căn cứ.
3. Sửa số tiền là xác minh lại tiền khách thực đưa/tiền thừa **đã thực trả ở lần nhận cũ**, có bằng chứng. Việc hiện tại mới nhận thêm tiền dùng CollectDebt; hiện tại mới trả tiền dùng nghĩa vụ/chi hoàn B16. Chứng từ sửa không chứng minh một lần thu/chi mới.
4. Đổi khách chỉ áp dụng thu nợ độc lập, có thể đổi một phần còn được sửa. CHECKOUT không được đổi khách riêng; không đổi khách trên sale để vượt guard. Không chuyển nợ/thu hộ giữa điểm.
5. Dư nợ không âm. Nếu sửa CHECKOUT có delta công nợ không thể áp dụng do các lần thu/điều chỉnh đã phát sinh sau đó, trả lỗi có hướng dẫn đối soát, không clamp, không tự chọn phiếu khác hoặc suy phần F/C. Đây là từ chối nghiệp vụ đã có căn cứ tại 24.9, không là câu hỏi xin quyền mới.
6. WHOLESALE P=0 không có receipt; endpoint sửa receipt không có nguồn để sửa. Nhận tiền về sau dùng CollectDebt, giữ nguyên snapshot UNPAID lúc mua. Sửa lịch sử P=0 không được tự mở thành đường tạo receipt lùi ngày trong B15.
7. RETAIL phải còn được thanh toán đủ sau sửa. Yêu cầu làm phần thu của đơn thấp hơn tổng đơn bị từ chối và hướng dẫn xử lý chứng từ thay thế; B15 không tự tạo nợ retail hoặc thay đổi đơn/kho.
8. Admin được phép lập rồi duyệt trong một transaction bằng cùng service; không đặt thêm điều kiện hai người khác nhau khi plan không yêu cầu. UI mặc định tách yêu cầu và duyệt để review được dữ liệu.

Không đưa trả/đảo hàng, chi hoàn, payout intents, kiểm đếm/bàn giao hoặc sửa giá trị đơn vào B15. B16 bổ sung khóa/reader của return resolutions, payouts và reservations thật trước khi bật các nhánh đó. Không dùng `Schema::hasTable` để lặng lẽ bỏ đối soát.

## 2. Hiện trạng schema B14 cần giữ nguyên

M09 B14 hiện có đúng ba bảng `payment_receipts`, `receipt_components`, `sale_settlement_snapshots`; CHECK/typed FKs bảo vệ sale/session/account scope, source và back-reference. Có một receipt gốc mỗi sale, một snapshot mỗi sale ca tiền, source models đã POSTED bất biến. B14 `request_results` và `cash_events`/`receivable_entries` cũng không được viết lại.

`sale_settlement_snapshots.account_version_*` và `cash_session_version_*` là mốc lịch sử, không đổi khi duyệt sửa. `payment_status_at_checkout` vẫn lấy snapshot gốc; UI bổ sung phần “Sau đối soát” với revision riêng, không thay ý nghĩa trường cũ.

`cash_events` chỉ có sequence và signed_amount, không có balance_before/after. B14 cash reconcile đang tính SUM(events)=posted_balance. B15 phải mở rộng công thức và mọi reader/writer dùng projection cùng một đợt; không chỉ đổi posted_balance rồi bỏ reconcile đỏ. `CashSession.version` có thể tăng do sửa mà `last_sequence` không tăng: B14 đã có test bảo vệ version khác sequence.

Không sửa M08/M09 đã áp dụng. Tạo migration payments tiếp theo thuộc nhóm M09, giữ CHAR(36) ASCII/ascii_bin theo parent, DECIMAL(20,0), UTC DATETIME(6), FK RESTRICT và supporting UNIQUE đầy đủ. Không dùng foreign key tới generated column.

## 3. Revision nguồn và lịch sử hiệu lực

Phân biệt ba version:

- `receipt.version=1` là version chứng từ gốc, không bump.
- `source_version` là revision **hiệu lực** của chuỗi sửa: gốc=1, sau sửa đầu=2. Đây là version optimistic của correction.
- `settlement_corrections.version` là version workflow của yêu cầu chờ/duyệt/từ chối.

Tạo projection `settlement_correction_roots` duy nhất mỗi receipt: `id, receipt_id, site_id, source_version, latest_correction_id nullable, manifest_fingerprint, timestamps`. Có thể tạo lazily trong lần gửi yêu cầu đầu bằng unique receipt_id; không backfill giao dịch hoặc thay receipt gốc. Root chỉ đổi tip/version dưới khóa, dựng lại được từ history POSTED.

Mỗi POSTED correction giữ `source_version` trước và `result_source_version=source_version+1`, `previous_correction_id` đúng tip trước đó. Một posting marker `settlement_correction_postings(correction_id UNIQUE, root_id, source_version, result_source_version)` có UNIQUE(root_id,source_version) để hai approval khác key không cùng nối một version. FK root/receipt/site và parent correction dùng tuple không-null; service/proof vẫn kiểm continuity, không chỉ kiểm UUID tồn tại.

PENDING/REJECTED không chiếm unique posting marker, không được chọn làm tip. Toàn bộ effective query bắt đầu từ root đã xác minh hoặc revision gốc khi chưa có root, chỉ dùng history POSTED. `as_of` chọn tip POSTED theo posting order/time cùng một ReadSnapshot, không dùng latest updated_at hoặc receipt.version.

## 4. Phân bổ danh tính khi sửa một phần

Một receipt 300.000 chuyển 100.000 từ B sang A vẫn còn 200.000 của B. Không đặt một `effective_customer_id=A` cho cả receipt, không giảm nợ A 300.000 và không chuyển toàn bộ lịch sử sang A.

Lưu snapshot các **attribution segments** ở từng revision trong `settlement_correction_segments`:

| Field | Quy tắc |
|---|---|
| id, root_id, correction_id nullable, receipt_id, site_id | UUID server; composite scope FK; correction_id NULL chỉ cho anchor revision1 dựng từ component gốc, non-null ở revision>=2 |
| revision, line_no | Revision hiệu lực mới; UNIQUE(root_id,revision,line_no) |
| parent_segment_id nullable, origin_segment_id, receipt_component_id nullable | Theo dõi phần nguồn; anchor revision1 có FK component thật, parent NULL và origin=self; segment mới giữ origin và parent đúng scope |
| kind | CURRENT_SALE, DEBT_COLLECTION hoặc REFUND_PAYABLE |
| amount | >0; money string ở API; không có segment 0 |
| customer_id nullable, account_id nullable | DEBT_COLLECTION phải đúng READY account/customer/site; CURRENT_SALE giữ đúng customer/sale kind; REFUND_PAYABLE có người có quyền nhận xác định |
| correction_refund_source_id nullable | Bắt buộc cho REFUND_PAYABLE; source lịch sử, không phải remaining obligation |

Mỗi correction giữ **toàn bộ snapshot phân bổ mới** cùng before manifest/fingerprint và child lineage. Segment không đổi được copy với parent trỏ segment trước; khi chỉ đổi danh tính, segment bị chia có các child cộng đúng số tiền cha. Với sửa amount, lineage lưu thêm signed amount delta đã chứng minh; tổng child của phần bị sửa bằng tổng parent cộng đúng delta, không yêu cầu bằng parent khi tiền thực giữ được xác minh lại. Approval kiểm tổng các phần danh tính bị tiêu thụ không vượt lượng hiện có, amount delta đúng plan và việc giữ nguyên các phần không chọn. ID client chỉ chọn segment đang có hiệu lực; server tự tạo tất cả child, delta và amount. Anchors revision1 có thể materialize cùng root từ component B14 nhưng không làm thay đổi hiệu lực PENDING hoặc bất kỳ số dư nào.

`EffectiveReceiptState` là reader duy nhất để dựng segments, tổng cấu phần, phần còn được sửa và fingerprint; action/query/notification/reconcile dùng chung. Với revision gốc chưa có correction, reader dựng segments từ components thật. Không coi bảng projection là nguồn độc lập có thể tự đặt số.

Resource trả `effective_attributions[]`, `effective_customer_id` chỉ khi mọi phần DEBT_COLLECTION có cùng một khách và không mâu thuẫn beneficiary. Nếu nhiều khách, trả `effective_customer_id=null`, `effective_customer_scope=MULTIPLE` và danh sách phần, không hiển thị như khách vô danh. Hồ sơ khách tính đúng segment thuộc khách đó, không cộng lại header receipt một lần nữa.

Đây là phân bổ **danh tính tiền trên chính một phiếu thu đã bị chọn nhầm**, không là bảng phân bổ thu nợ cộng dồn vào các hóa đơn cũ.

## 5. Phép tính và đối chiếu delta

Tất cả tính bằng Money/BigInteger, không float. Input/value lưu trong 0..M, M=99999999999999999999; delta lưu trong −M..M. Intermediate rộng để kiểm trước khi lưu. Kiểm account/cash balance, UINT32 version và UINT64 sequence thật; zero delta không tạo entry hoặc bump giả.

Đặt phiên bản hiện hành có R0 tiền giữ lại, C0 thu đơn mới, L0 thu nợ, H0 tiền nhận phải hoàn; `R0=C0+L0+H0`. Bản mới có R1/C1/L1/H1, luôn `R1=C1+L1+H1` và `P1=change1+R1`. Tất cả thành phần không âm. Delta ΔR=R1−R0, tương tự từng thành phần, nên `ΔR=ΔC+ΔL+ΔH`. Không coi H1 là số còn chờ hoàn; payouts về sau không làm giảm H1 lịch sử.

### 5.1 Sửa nhầm khách thu nợ độc lập

Chọn segment DEBT_COLLECTION của khách B còn hiệu lực, q>0 không vượt lượng còn được sửa; khách A khác B, cùng điểm và account READY. Khách đã inactive vẫn có thể nhận sửa một khoản trả nợ cũ nếu hồ sơ/account hợp lệ, giống policy thu nợ B14; không tạo sale mới.

```text
restore_B = q
valid_A = min(q, current_debt_A)
refund_A = q − valid_A
debt_B_after = current_debt_B + q
debt_A_after = current_debt_A − valid_A
ΔR = 0
```

Giữ nguyên các phần còn lại của B. Tạo DEBT_COLLECTION segment cho A nếu valid_A>0, REFUND_PAYABLE segment cho A nếu refund_A>0. Ghi một entry phục hồi nợ B và một entry giảm nợ A nếu nonzero, đúng posting shift/period hiện tại. B hoặc A tràn/NOT_INITIALIZED thì rollback toàn bộ; không clamp B hoặc tự mở account.

Refund source/obligation tạo cùng transaction nếu refund_A>0, không cash event và không ghi payout. Chỉ đổi phân loại nên quỹ giữ nguyên, kể cả source session đang OPEN. Không dùng số dư A lúc phiếu gốc để bỏ qua current_debt_A đã được khóa.

### 5.2 Sửa số tiền của standalone còn một attribution chưa vướng refund

Chọn đúng revision/segment của một khách, giữ identity. Với khoản hiện hành L0 và dư nợ hiện tại D, bỏ hiệu ứng thu cũ về mặt tính toán rồi áp khoản đã xác minh:

```text
available_debt = D + L0
L1 = min(R1, available_debt)
H1 = R1 − L1
debt_delta = L0 − L1
debt_after = D + debt_delta
```

`available_debt` là intermediate, không ghi một entry restore rồi apply trên cùng account nếu làm tràn tạm thời. Ghi net delta nonzero duy nhất và giữ before/after decomposition trên chứng từ. Không reset số dư lịch sử hoặc coi mọi nợ sau đó thuộc phiếu cũ. Nếu nhiều attributions, request phải chọn rõ các segment và các số tiền thực tế được xác minh; không tự phân bổ delta tiền giữa nhiều khách. UI v1 hướng dẫn chọn một phần có căn cứ hoặc dùng các yêu cầu riêng, không nhận danh sách delta tài khoản tùy ý.

### 5.3 Sửa số tiền CHECKOUT

Giữ S bằng tổng đơn gốc đã xác nhận và giữ customer/sale scope. Số tiền thực giữ lại mới là factual input có bằng chứng; ưu tiên đơn mới. Nhánh amount v1 yêu cầu H0=0; source đã có refund dùng guard mục6. Derive đầy đủ:

```text
C1 = min(R1, S)
credit1 = S − C1
credit_delta = credit1 − credit0
debt_before_corrected_collection = current_debt + L0 + credit_delta
require debt_before_corrected_collection >= 0
L1 = min(R1 − C1, debt_before_corrected_collection)
H1 = R1 − C1 − L1
collection_delta = L1 − L0
net_debt_delta = credit_delta − collection_delta
debt_after = current_debt + net_debt_delta
```

`debt_before_corrected_collection` là intermediate có thể rộng hơn M; chỉ kiểm giới hạn số sẽ thực lưu và net entry cuối, không tạo các entry hoàn nguyên tạm làm tràn sai. Phần L1 kiểm current debt sau khi hoàn nguyên đúng ảnh hưởng L0 và thay credit của nguồn; không tự xem nợ đang còn của khách là nợ riêng đơn. Chỉ post khi toàn bộ net effect và effective S=C1+credit1 được chứng minh, dư nợ cuối trong giới hạn và không phải phân loại lại receipt khác. Nếu intermediate nêu trên âm, việc sửa cần giảm nợ đã được xử lý bởi chứng từ khác: trả `CORRECTION_DEBT_CONFLICT` 409, kèm hướng dẫn admin đối soát các chứng từ đã thu/điều chỉnh; không tự tạo F/C hay trừ nợ âm. Không tùy chọn một split khác chỉ để giữ đẳng thức.

Ví dụ được suy ra đầy đủ: S=400.000, C0=250.000, credit0=150.000, L0=0, current debt=1.150.000; sửa thực giữ 200.000 → C1=200.000, credit1=200.000, debt delta +50.000, debt_after=1.200.000. Doanh thu/stock S giữ nguyên.

Với retail S>0, R1<S bị từ chối `RETAIL_SETTLEMENT_INCOMPLETE` 422; không tạo account/credit. R1 vượt S nhưng phần vượt chưa trả không giả thành tiền thừa đã trả; excess phải có nguồn REFUND_PAYABLE rõ ràng, không CURRENT_SALE>S hoặc customer prepayment. Retail anonymous phải có recipient_reference có căn cứ cho nghĩa vụ, không tự tạo hồ sơ khách mang nợ.

## 6. Tiền nhận phải hoàn và phần đã xử lý

`correction_refund_sources` lưu `id, correction_id, segment_id, receipt_id, site_id, customer_id nullable, recipient_reference nullable, amount>0, created_at`; source amount lịch sử bất biến. Mỗi correction v1 xử lý một beneficiary của khoản cần hoàn, UNIQUE(correction_id) ở refund source. `refund_obligations` được tạo trong B15 trước API chi B16: `id, source_type=CORRECTION, source_id=correction_id, correction_refund_source_id, site_id, sale_id nullable, customer_id nullable, recipient_reference nullable, approved_amount, paid_amount=0, remaining_amount=approved_amount, reserved_amount=0, version=1, status=APPROVED_PENDING_PAYOUT, approved_by, approved_at, request_result_id`.

UNIQUE(source_type,source_id) theo quyết định nguồn, UNIQUE(correction_refund_source_id), FK exact cùng correction/site/beneficiary và CHECK `approved=paid+remaining`, 0<=reserved<=remaining. Không cho client đặt paid/remaining/reserved hoặc tùy ý type/source. Lưu recipient rõ khi không có customer. B16 thêm payouts/intents thật và kiểm nguồn RETURN bằng migration riêng, không tạo các bảng chi giả ở B15.

Phần đã chuyển thành REFUND_PAYABLE không còn là DEBT_COLLECTION có thể “sửa lại lần đầu”. B15 reader đưa toàn bộ refund source/obligation/version vào fingerprint; không tiêu thụ lại segment đã xử lý. Có thể sửa phần độc lập còn lại của receipt nếu không đụng phần đã chuyển loại và manifest chứng minh được. Yêu cầu thay beneficiary, hủy/giảm nghĩa vụ hoặc sửa phần đã có nghĩa vụ bị `CORRECTION_REFUND_SOURCE_LOCKED` ở B15; xử lý qua quy trình đối soát nghĩa vụ khi B16 bổ sung. Không tự reset obligation hoặc giảm source lịch sử để làm sửa tiếp vừa số.

B16 trước khi mở chi bắt buộc thêm current paid/reserved/payout/intent manifests vào reader và locks của B15. Có payout/intent ở revision chưa được reader hỗ trợ phải fail closed. Không coi `remaining=0` là nguồn lịch sử đã biến mất.

## 7. Quỹ ca đang mở và nguồn ca đã đóng

**Nguồn chính ca đang OPEN:** nếu source receipt cash session trùng session thao tác đang OPEN, cập nhật `CashSession.posted_balance += ΔR` đúng một lần, version+1 khi ΔR≠0; giữ `last_sequence` và cash event gốc. Correction lưu `cash_projection_applied=true`, affected session, version/balance before/after. ΔR=0 không thay projection/counter. Quỹ cuối không âm/vượt M; về B16 phải kiểm số khả dụng sau reservations thật.

**Nguồn đã CLOSED:** không sửa posted_balance/version/sequence của session gốc, không đổi opening/posted balance của session hiện tại do ΔR và không tạo cash event âm/dương giả. Lưu `cash_projection_applied=false`, original session/period và current posting session/period để báo cáo đối soát gốc và bảng sửa ở ca xử lý. Các debt effects vẫn ghi ca xử lý hiện tại.

**Nguồn COUNTING:** không sửa mới trong lúc cutoff đang được chốt. Trả readiness error và yêu cầu hủy kiểm kê nháp hoặc xử lý sau đóng theo phiên bản mới; không chen correction vào snapshot đang duyệt. B17 phải khóa chung Site/session/root trước freeze và lưu manifest correction versions.

Công thức cho session hiện tại:

```text
cash_posted_balance = SUM(cash_events.signed_amount)
                    + SUM(POSTED correction.ΔR đã cash_projection_applied vào session này)
```

Chỉ lấy một lần delta từng revision trên chuỗi đã chứng minh. Không vừa thay event gốc thành effective amount vừa cộng delta. Đối với session CLOSED, công thức projection giữ cutoff thực đã ghi; bản xem “sau đối soát” có công thức riêng cộng cả correction sau cutoff để giải thích, không viết lại biên bản. Cash reconcile phải phân biệt hai mode này.

## 8. Các bảng/chỉ mục và nguồn sổ đề xuất

Ngoài root/segments/posting marker/refund ở trên, `settlement_corrections` cần:

| Nhóm | Fields |
|---|---|
| Identity | id, code unique, root_id, receipt_id, site_id, kind AMOUNT/CUSTOMER, source_version, result_source_version nullable, previous_correction_id nullable, version |
| Scope gốc | original_shift_id, origin_period_id, original_cash_session_id, sale_id nullable, receipt_kind; copy protected by composite FK |
| Scope xử lý | posting_shift_id/period_id/cash_session_id khi duyệt, expected shift của preview; source ca cũ không thay những field này |
| Request | normalized_requested_changes JSON có strict schema/version, before_manifest JSON, before_fingerprint, requested_by/at, request_reason, evidence_refs, create_request_result_id |
| Money | amount_tendered_before/after, change_before/after, retained_before/after, signed deltas retained/current_sale/debt_collection/refund; paid/credit hiệu lực cho CHECKOUT; không-null khi chuẩn bị post |
| Decision | status, approved_by/at nullable, rejected_by/at/reason nullable, approve_request_result_id nullable, preview_fingerprint, posted_at nullable |
| Cash effect | cash_projection_applied, cash_effect_session_id nullable, cash_delta, cash_version_before/after nullable, projection_before/after nullable; chỉ hiện aggregate cho người có cash.view |

`settlement_correction_account_effects`: `id, correction_id, line_no, account_id, customer_id, site_id, posting_shift_id, posting_period_id, kind, signed_amount!=0, balance_before/after, version_before/after, sequence_before/after, entry_id nullable`. Một net effect/account/correction; UNIQUE(correction_id,account_id), UNIQUE(correction_id,line_no), UNIQUE(entry_id); FK account/customer/site và posting shift/site/period. Lý do/đối chiếu trước-sau có ở correction, không nhận arbitrary effects từ API.

Mở typed link mới ở `receivable_entries`: `settlement_correction_id`, `settlement_correction_effect_id`, `correction_effect_no` nullable; source_type=SETTLEMENT_CORRECTION, source_id=correction_id, source_leg=`ACCOUNT_EFFECT:{line_no}`, entry_type=CORRECTION. Composite FK effect/header/account/customer/site/posting shift/period, UNIQUE(effect_id) và source-leg unique. CHECK đòi branch correction có đủ link, amount nonzero và các typed links M08/B14 NULL. Back-reference effect.entry_id trỏ đúng entry của chính effect; transient NULL giải immediate FK cycle trước finalize.

Đây là nguồn sửa tài chính riêng, không gọi `PostAdjustment` công khai rồi gắn source bằng chuỗi, không sửa `reversal_of_id` của entry cũ hoặc dùng generic polymorphic id như FK. Enum CORRECTION bổ sung bằng migration mới; không giả định M09 B14 hiện đã chấp nhận.

Root/source/request/actor/currency/scope immutable; POSTED correction/effects/segments/refund source không update hoặc delete. Chỉ projection root tip, account/cash counters và obligation progression được thay dưới action tương ứng. Pending request chỉ được đổi workflow; thay số yêu cầu bằng request mới có liên kết, không âm thầm sửa trước khi admin duyệt.

## 9. Thứ tự khóa, preview, approve và replay

Giữ một outer CommandRunner, không gọi nested public CollectDebt/PostSale/FundCashSession. Thứ tự mới:

```text
request claim → Site → settings/batch → current Shift → CashSession
→ Customers theo ID → Accounts theo ID → receipt/root
→ correction chain/segments theo revision/id
→ refund sources/obligations theo ID → pending correction/effects → posting marker
```

Các truy vấn discovery source trước khóa chỉ lấy IDs/scope để quyết định quyền; sau khi khóa phải đọc lại và so manifest. Không khóa receipt/root trước account rồi đi lấy account theo nhánh khác. Hai khách swap ngược chiều phải cùng canonical account order. Đồng bộ với core begin/count/close bằng Site lock. Source session cũ CLOSED chỉ đọc immutable scope; không lấy khóa update ngược về một session khác sau khi đã khóa accounts. Nếu cần lock nhiều session ở extension tương lai, phải sort toàn bộ session IDs trước accounts.

`PreviewSettlementCorrection` và `PreviewCorrectionApproval` đều chạy một readonly RR snapshot trên mysql_report, không PaymentRuntime.active FOR UPDATE. Token TTL300 bind actor/site/current shift/mode/activation epoch, request kind/numbers/source segment IDs, root tip/version/chain fingerprint, both account IDs/versions/balances, source/current session states/versions, refund manifest và toàn bộ plan/deltas. Không cấp token từ một source invalid graph. Không lộ account khác điểm hoặc cash aggregate nếu thiếu quyền đọc.

Approval dưới khóa:

1. Kiểm current actor/read+write ACL sau Site wait, runtime active/current shift+session OPEN, pending request.version, root/source version và current manifest.
2. Confirm token/context **trước** tính lại trên số dư mới; khác thì CORRECTION_PREVIEW_STALE 409, không âm thầm sửa số admin xác nhận.
3. Derive plan server, kiểm precision/counters/current debt/nonnegative/cash availability, segment remaining/lineage, receipt CHECKOUT/customer invariants và refund source guard.
4. Lưu internal POSTING source/effects/segments/obligation nếu cần cùng pending approve claim, không commit trạng thái trung gian. Có thể dùng transient POSTING giống B14; chỉ ba trạng thái nghiệp vụ nói ở mục1 được trả cho UI.
5. Post typed receivable effects, áp cash projection khi đúng điều kiện và gắn backrefs. Finalize header POSTED, insert unique posting marker có FK cố định POSTED, rồi đổi root tip/version/fingerprint và kiểm graph đầy đủ. Tất cả ở cùng outer transaction; pending claim hiện tại chỉ được chấp nhận qua proof nội bộ có exact operation/key/actor/site, đọc lịch sử luôn đòi claim POSTED.
6. Audit, notification outbox và RequestResult cùng commit; bất kỳ lỗi nào rollback toàn bộ. Pending request còn nguyên khi approve lỗi.

Replay/lookup đã thành công kiểm current payments.view/scope và actor ownership trước readiness/token/shift/version, giống B14. Không cần giữ quyền write hoặc runtime active; không trả raw result_payload. Cùng key khác body conflict; key khác cùng version không thể post hai lần. Reject là lệnh idempotent riêng, không giữ money source/ledger/outbox approval giả.

Deadlock/timeout retry vẫn do Runner sở hữu toàn transaction. B14 đã chứng minh Site FK claim có thể tạo deadlock1213 và retry an toàn; B15 cần test thật với hai account ngược chiều, không chỉ kiểm chuỗi SQL ORDER BY. Không đổi claim hashing/replay core vì thêm correction.

## 10. Quyền, API, CRM và thông báo

Đọc nguồn và correction cần payments.view đúng site; customer drilldown cần customers.view; sale drilldown cần sales.view; quỹ aggregate cần cash.view. Tạo/duyệt/từ chối cần payments.correct mặc định admin; tạo nghĩa vụ còn cần refund.approve. Không tự mở permissions cho trưởng điểm chỉ vì họ xem hoặc thu được. Không OR write thay quyền đọc số dư.

Full-only API dự kiến:

| Endpoint | Chức năng |
|---|---|
| POST /payment-receipts/{receipt}/corrections/preview | Chuẩn bị sửa tiền, input factual P/change + reason/evidence, expected_source_version và selected segments |
| POST /payment-receipts/{receipt}/corrections | Tạo PENDING_APPROVAL bằng token đã xác nhận và Idempotency-Key |
| POST /payment-receipts/{receipt}/customer-corrections/preview | Chọn segment thu nợ, correction_amount, correct_customer_id cùng điểm, không arbitrary account/site |
| POST /payment-receipts/{receipt}/customer-corrections | Tạo yêu cầu nhầm khách; chặn CHECKOUT |
| POST /settlement-corrections/{id}/approval-preview | Admin xem lại plan từ source/tài khoản/ca hiện tại |
| POST /settlement-corrections/{id}/approve | version, expected_source_version, expected_shift_id, preview_token; key riêng |
| POST /settlement-corrections/{id}/reject | version, reason; key riêng, không money effects |
| GET /settlement-corrections, /{id} | Phạm vi site/ACL, workflow/history/source/effective attribution |
| GET /payment-receipts/{receipt}/settlement-state | Số gốc, số hiệu lực, danh tính từng phần và lịch sử yêu cầu; dùng được trước khi có root, không materialize khi đọc |

Các field delta/effect/account IDs/scope/approver/posted_at/obligation source do server dựng. Schema input strict reject fields lạ; money strings, UUID và bool đúng kiểu. Mã lỗi tối thiểu: CORRECTION_SOURCE_VERSION_CONFLICT, CORRECTION_PREVIEW_STALE, CORRECTION_STATE_INVALID, CORRECTION_AMOUNT_EXCEEDED, CORRECTION_DEBT_CONFLICT, CORRECTION_REFUND_SOURCE_LOCKED, CHECKOUT_CUSTOMER_CORRECTION_FORBIDDEN, RETAIL_SETTLEMENT_INCOMPLETE, ACCOUNT_NOT_INITIALIZED và readiness/permission hiện hành.

B15 hiện lưu căn cứ đối chiếu bằng nội dung lý do bắt buộc. `evidence_refs` chỉ nhận danh sách rỗng; danh sách khác rỗng bị `CORRECTION_EVIDENCE_NOT_SUPPORTED`422, không coi UUID tùy ý hoặc ảnh nhận hàng là chứng cứ tài chính đã đính kèm. Nếu bổ sung upload phải có typed storage, scope/quyền/ownership và reader riêng trước khi mở field này; DTO chuẩn hóa UUID không thay kiểm chứng storage.

CRM dùng `/crm/settlement-corrections`, `/crm/payment-receipts/{receipt}/corrections/create`, `/crm/settlement-corrections/{correction}` và `/{correction}/approve` hoặc `/reject`; component Index/Form/Show/DecisionForm cùng CommandForm dùng chung. Form hiển thị gốc/hiệu lực hiện tại/đề xuất cạnh nhau, ca gốc/ca xử lý, phần của từng khách, delta nợ từng account, delta quỹ thực áp dụng, phần phải hoàn. Ghi rõ “Sửa số liệu”, “Chưa chi hoàn” và số tiền thực nhận lịch sử; không hiển thị như một lần chi hoặc lần thu mới. Giữ input khi stale, yêu cầu xác nhận preview mới bằng key mới sau kết quả đã xác định. Timeout/202/404 giữ nguyên payload/key để lookup.

Chi tiết receipt/sale ghép settlement trong cùng report snapshot; snapshot lúc mua giữ nguyên. Hồ sơ tài khoản có `receipt_history` phân trang, tính riêng DEBT_COLLECTION/REFUND_PAYABLE từ các segment hiện tại của đúng khách. Receipt chia cho nhiều khách trả `MULTIPLE`, không gán toàn bộ retained cho customer ở header gốc. Preview và query dùng allowlist; thiếu customers.view bỏ customer/account/CUSTOMER-beneficiary IDs ở mọi lớp con, thiếu sales.view bỏ liên kết sale, thiếu cash.view bỏ projection quỹ tổng. Không trả raw manifest, posting plan hoặc payload claim.

Result CREATE/APPROVE/REJECT là DTO lịch sử tối thiểu dùng chung giữa writer, replay và proof. CREATE giữ PENDING_APPROVAL/version1 sau mọi quyết định tiếp theo; source proof kiểm đầy đủ scope, phiên bản, trạng thái, UTC6 và trường thừa. Route adapter không nhận receipt_id/kind/correction_id trong body; danh tính nguồn lấy đúng từ đường dẫn.

Thông báo outbox có nguồn typed correction: `settlement-correction.requested` cho admin còn payments.correct+payments.view đúng site; `settlement-correction.posted/rejected` cho người yêu cầu và nhóm liên quan còn read scope. Event key gồm correction UUID + workflow transition version; replay không phát lại. Outbox chỉ lưu identity/scope, resolver kiểm current ACL, không đẩy số dư hoặc tiền mặt nhạy cảm ra lock screen. Chuỗi rejected/stale không tạo notification approved. Đồng bộ matrix13.3, typed resolver/route và OpenAPI khi code.

## 11. Báo cáo và reconcile phải làm cùng writer

Phiếu giữ tab gốc và revision hiệu lực, cùng before/after/reason/approver. Tổng nhận sau đối soát dùng R1 theo **kỳ thực thu gốc**, sum C/L/H từ effective segments đúng một lần. Ca xử lý liệt kê delta số liệu riêng, không cộng ΔR vào thu mới hoặc chi mới. Snapshot/biên bản ca đóng bất biến; trả as_of và revision đã dùng.

Sổ nợ dùng entry CORRECTION theo posting shift/period hiện tại; không gán lùi nợ lịch sử. Khi lọc khách, cộng segment/effect của đúng khách, không gán toàn receipt có nhiều attribution cho từng khách. Refund source H lịch sử không giảm khi payout B16; outstanding obligation hiển thị riêng, không bù ngầm vào account.balance.

`ReconcileReceivablesQuery` mở branch typed correction/effect, kiểm nguồn→entry và entry→nguồn, signed amount, posting scope, sequence/versions và projection. `CashReconciliation` giữ proof B14 gốc rồi cộng đúng marker cash_projection_applied, kiểm delta từng root/revision/source-session và stale tip/fingerprint. Thêm `SettlementCorrectionReconciliation` đối chiếu chain continuity, duplicate/missing markers, snapshots segments, before/after totals, account effects, refund source/obligation, decision claim/audit và không còn POSTING. Không lấy chỉ projection/root bảng để tự xác nhận chính nó.

## 12. Literal test vectors cần đưa vào fixture trước khi code

Tiền dưới đây là VND, expected ghi sẵn; calculator mới không tạo oracle.

| Case | Trước và yêu cầu | Kết quả bắt buộc |
|---|---|---|
| CN31 | Sai B đã thu300k; A còn1m, B còn700k; đổi đủ300k | A700k, B1m; R300k; L_A300k; H0; Δcash0; hai entry +300kB/−300kA |
| CN32 | Như trên nhưng A chỉ còn100k | A0, B1m; L_A100k, H_A200k; obligation200k chưa chi; R300k; Δcash0 |
| Partial identity | A 1m, B 700k, receipt 300k; đổi 100k | A 900k, B 800k; segments A 100k + B 200k; R 300k, MULTIPLE; không gán cả 300k cho A |
| No correct debt | A0, B700k; đổi300k | A0, B1m; L_A0, H_A300k; không entry0, không account âm |
| Same wrong/correct customer | Chọn B→B | 422 không có sự sửa identity; không claim/ledger |
| Restore overflow | B đang M, chuyển thêm1 về B | PAYMENT_LIMIT_EXCEEDED422; A/B/root/refund/quỹ bất biến |
| Reuse segment | Đã sửa100k ở version1, gửi yêu cầu cũ trên1 | 409 version conflict, không thêm entry/refund |
| Open amount down | Standalone R0=1m, D=500k; factual R1=800k, cùng ca OPEN | debt 700k, ΔR −200k, cash projection −200k một lần; original event 1m, không payout |
| Closed amount down CN30 | Số như trên, source CLOSED, ca B OPEN | debt 700k ở B; quỹ A/B không đổi; effective thu A 800k; B delta −200k; snapshot A nguyên |
| Amount up with available debt | Standalone R0=300k, D=100k, R1=500k | available 400k, L1=400k, H1=100k, debt 0; ΔR +200k; cash áp dụng chỉ nếu source cùng ca OPEN |
| Checkout amount down | S 400k, paid 250k/credit 150k, current D 1.15m; R1=200k | paid_eff 200k/credit_eff 200k, D 1.2m; ΔR −50k, S/stock/snapshot gốc giữ nguyên |
| Debt already collected | S 400k, paid 250k/credit 150k, D 0; sửa paid 400k cần debt −150k | CORRECTION_DEBT_CONFLICT 409; không tự F/C, không refund gán tùy ý, không D âm |
| Retail short | S 400k, corrected R 300k | RETAIL_SETTLEMENT_INCOMPLETE 422; không nợ retail |
| CHECKOUT customer CN33 | Đổi khách bất kỳ trên CHECKOUT | Bị chặn cả API/action/Livewire/raw source proof; gốc và ledgers giữ nguyên |
| P0 source | Sale UNPAID không receipt, sau đó khách đưa 400k | Dùng CollectDebt bình thường; không tạo receipt CHECKOUT lùi/sửa snapshot UNPAID |
| Zero net classification | Chỉ chuyển attribution/refund, R1=R0 | Không cash event, không tăng cashsequence/version; H source giữ sau payout tương lai |

Thêm malformed string/float/scientific/negative, unknown fields, source khácsite/account, anonymous NULL escapes, PENDING/REJECTED không ảnh hưởng số, no-op, full correction về0 khi standalone, S0 CHECKOUT chỉ thu nợ, UINT32/UINT64 limits và pure intermediate overflow không lưu.

## 13. Test atomicity, concurrency và hồi quy

- Schema native FK ON: scope/source/account/receipt/session/parent/root, duplicate approved successor, null bypass, segment/refund beneficiary, source branch/reversal/source leg, model immutability; clean/upgrade/empty down/history guard và partial DDL recovery.
- Fault sau request/root, effects, entry/projection, cash projection, segment/refund/obligation, posting marker/root tip, source finalize, audit/outbox, RequestResult: hash tất cả bảng về trước lệnh; retry/replay đúng một bộ.
- Hai process thật: approve/approve cùng base khác key; cùng key replay; approve/reject; correction/collect cùng account; hai customer swaps ngược chiều; correction/checkout làm stale; correction/Begin/close readiness; sửa phần đồng thời với tạo nghĩa vụ. PROCESSLIST hoặc lỗi thật 1213/1205, PID/connection khác nhau, canonical locks và loser không nguồn/sổ/outbox thừa.
- RR preview không ghép root cũ/account mới hoặc refund manifest nửa transaction; report/reconcile đọc cùng mốc. Replay qua CLOSED/runtime off/token expiry, revoke current view/site chặn; không cash aggregate khi thiếu cash.view.
- B16 khi thêm payout/intent/return phải chạy lại nguồn đã trả một phần, phần đã reserved và repeated correction, không chờ B18 mới phát hiện xử lý trùng. B17/B18 mới hoàn thiện CN30/CN52/CN61 bằng quy trình cash count/reports thật; B15 readiness fixtures không được ghi là gate đó đạt.
- Core-only không query M08/M09; full STOCK_ONLY và old sale/token/payload replay giữ nguyên; B14 vectors/FIFO/action/API/UI/cash/receivable regressions giữ kết quả. Browser CRM desktop/tablet bao phủ partial attribution, CN31/32/33, stale giữ input, admin approve/reject, nguồn CLOSED và không có payout giả.

## 14. Trình tự thực hiện sau gate B14

1. Snapshot/checkpoint B14 cùng manifests/schema/version/evidence; giữ archive B14 không chỉnh.
2. Review contract này, lập migration mới và literal fixtures; chốt schema FK/check/source/segment trước writer, kiểm clean/upgrade/downguard trên sandbox riêng.
3. Viết EffectiveReceiptState + CorrectionPlan calculator thuần với oracle; root projection reader và chain/source proof không có đường bypass.
4. Typed account effects/receivable registry/proof; source-refund/obligation; cash projection correction reader+writer+reconcile cùng đợt. Không sửa B14 immutable event/snapshot.
5. Preview/Create/ApprovalPreview/Approve/Reject, CommandRunner/lookup allowlist, ACL/current context, audit/notification outbox; meaningful fault tests trước API.
6. API/resource/query/OpenAPI và Livewire CRM dùng chung actions; original/effective/attribution/obligation views rõràng.
7. Hai process/native FK/recovery/core/full/shared regression/browser, đối chiếu totals và provenance. Chỉ update B15 checklist/acceptance theo kết quả chạy thật, giữ gate sau B16–B19 chưa đạt.

Không có quyết định nghiệp vụ mới cần hỏi để triển khai phạm vi receipt correction nêu trên. Những nhánh bị từ chối là giới hạn có căn cứ từ plan: debt âm, đổi khách CHECKOUT, sửa lịch sử P0 không receipt và thay nghĩa vụ đã được xử lý. Mọi mở rộng các nhánh đó phải có đặc tả riêng; không tự mở bằng generic adjustment hoặc source bypass.
