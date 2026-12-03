# B14 — hợp đồng checkout và thu nợ tiền mặt

Trạng thái: **DAT_LOCAL**, ngày 03/12/2026. **B01–B14 đã đạt phạm vi kỹ thuật local; G-CRM còn mở.** Đã kiểm hash gốc/nháp, review và ghép schema, domain, API/CRM cùng các test vào backend; [archive B14](../drafts/b14/) giữ nguyên byte lịch sử, ngoài autoload. Kết quả và giới hạn lấy tại [bằng chứng tích hợp](evidence/B14-checkout-20261203.md), gồm native browser, hồi quy và phục hồi M09. Chỉ dùng MySQL9.6/native FK riêng cho kiểm thử, không migrate hoặc seed database dev. Cờ vận hành tiền tiếp tục mặc định tắt đến B19.

[Checkpoint chuẩn bị biệt lập](evidence/B14-isolated-draft-preparation-20261203.md): unit phép tính/context50/416 và token71/226 đã chạy riêng; schema và các luồng ghi sổ mới là draft, chưa kiểm trên database. Không tick checklist từ kết quả chuẩn bị này.

Căn cứ nghiệp vụ: [plan gốc](../PLAN_CRM_FLUTTER.md), mục 24.1–24.11; [kế hoạch kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md), B14.01–.08; [đặc tả CRM](CRM_LARAVEL_IMPLEMENTATION.md), 4.4/4.9 và WEB09; [nền M08](b13-payments-foundation-contract.md). Quy tắc cộng dồn theo khách/điểm, ưu tiên đơn mới, trả tiền thừa và không phân bổ thu nợ về hóa đơn cũ đã được chốt, không cần hỏi lại nghiệp vụ.

## 1. Phạm vi và quyết định đã chốt

B14 bổ sung ba bảng đầu của M09, phép tính thanh toán, thu nợ độc lập, và mở rộng **cùng** PreviewSale/PostSale đang chạy FIFO. CRM/API cần xem phiếu thu, nhập tiền khách đưa, xem bản tính và xác nhận. Sửa thu, sửa nhầm khách, quyết định F/C, nghĩa vụ/chi hoàn, kiểm đếm và bàn giao hoàn chỉnh thuộc B15–B19; không dựng trước các chức năng này trong B14.

| Quyết định | Hợp đồng |
|---|---|
| Trạng thái tại lần mua | Canonical `payment_status_at_checkout`; giữ `payment_status` là alias cùng nghĩa snapshot gốc. Không tên nào biểu thị số nợ hiện tại còn lại của riêng đơn |
| Thu tiền vào quỹ | Event `CUSTOMER_RECEIPT`, source `PAYMENT_RECEIPT`. Một receipt có hai cấu phần vẫn chỉ một event bằng tiền thực giữ |
| Retail/wholesale | Trong ca tiền, RETAIL không được gắn hồ sơ WHOLESALE. UI chọn hồ sơ sỉ phải chuyển sang wholesale và yêu cầu account READY, kể cả trả đủ |
| Quyền | Lệnh mới cần quyền write tương ứng và `payments.view`; checkout cần thêm `sales.view`. Replay/lookup cần current read/scope, không lấy quyền write thay quyền xem dư nợ. Staff không cần `cash.view` nếu DTO không trả aggregate quỹ |

Open/fund của M08 vẫn cần `cash.view` vì trả `posted_balance`. Ngoại lệ kết quả xác nhận nguồn riêng của chính người xác nhận ở B13 không được áp dụng cho receipt/settlement có số dư nợ trong B14.

Đọc sale ca tiền có dữ liệu settlement cần cả sales.view và payments.view tại điểm; sales STOCK_ONLY cũ tiếp tục dùng quyền đọc kho/bán hàng tương ứng. Không trả trạng thái giả UNKNOWN cho sale ca tiền chỉ vì người đọc thiếu quyền tiền. Receipt/sale summary dùng các số lúc mua, không thay bằng số dư tài khoản hiện tại.

## 2. Hiện trạng nguồn và điểm mở rộng

- [PreviewSale](../backend/app/Modules/Sales/Actions/PreviewSale.php) đọc một [ReadSnapshot](../backend/app/Modules/Inventory/Queries/ReadSnapshot.php) trên mysql_report; [PostSale](../backend/app/Modules/Sales/Actions/PostSale.php) dùng outer [CommandRunner](../backend/app/Support/Commands/CommandRunner.php), operation `sales.post`. Không thêm đường chốt bán tiền độc lập.
- [SaleAllocation](../backend/app/Modules/Sales/Services/SaleAllocation.php) đang chặn mode khác STOCK_ONLY và khóa sản phẩm/khách trước lô. Tách context/khóa khỏi phần tính để khóa ca/quỹ/tài khoản trước nguồn và tồn, nhưng tiếp tục dùng duy nhất AllocateFifo/AllocateGroupAmount.
- [SalePreviewToken](../backend/app/Modules/Sales/Services/SalePreviewToken.php) hiện ràng actor/site/shift/cart/stock, TTL 300 giây. Giữ token schema cũ cho STOCK_ONLY; thêm schema tiền với đủ account/session/settlement.
- [PostEntry](../backend/app/Modules/Receivables/Actions/PostEntry.php) và [PostCashEvent](../backend/app/Modules/Cash/Actions/PostCashEvent.php) hiện chỉ nhận nguồn M08. B14 mở rộng typed registry/proof/permission và reconcile theo nguồn; không chuyển mọi nguồn mới thành adjustment hoặc funding.
- [PaymentInformation](../backend/app/Modules/Payments/Contracts/PaymentInformation.php), FullPaymentInformation và SaleResource phải đọc snapshot gốc. NullPaymentInformation và core policy tiếp tục không query bảng payments.
- [Migration M08](../backend/database/migrations/payments/2026_12_03_000000_create_payments_foundation_tables.php) và applied core migrations bất biến. M09 thêm supporting indexes/FKs và thay CHECK cần mở rộng bằng migration mới.

## 3. Đầu vào, thứ tự ưu tiên và phép tính

D là số dư READY của khách tại **đúng điểm** ngay trước lệnh; S là tổng đơn đã xác nhận sau phân bổ/làm tròn; P là tiền mặt khách đưa. D không cộng nợ ở điểm khác. Tiền VND là chuỗi nguyên, không float; dùng Money/BigInteger exact. Kg/đơn giá vẫn theo Quantity/UnitPrice và thuật toán làm tròn nhóm đã có.

Wholesale:

```text
paid = min(P, S)
credit = S - paid
rest = P - paid
old_paid = min(rest, D)
change = rest - old_paid
retained = paid + old_paid
debt_after = D + credit - old_paid
```

`CURRENT_SALE=paid`, `DEBT_COLLECTION=old_paid`. Sổ nợ chỉ tăng `credit`; CURRENT_SALE không giảm nợ vì số đã trả chưa từng được cộng vào nợ. credit và old_paid không đồng thời dương. Thu nợ là giảm số dư cộng dồn, kể cả nợ phát sinh sớm hơn trong cùng ca, không chọn hoặc đối trừ từng hóa đơn cũ.

Retail: phải P≥S, paid=S, credit=old_paid=0, change=P−S, retained=S. Không cần tài khoản công nợ, không tự tạo khách ẩn danh mang nợ. Hồ sơ retail đang hoạt động có thể được chọn để lưu lịch sử; hồ sơ wholesale không được dùng trong nhánh retail của ca tiền.

Thu nợ độc lập: S không tồn tại; old_paid=min(P,D), change=P−old_paid, retained=old_paid, debt_after=D−old_paid. Không tạo sale, stock event, doanh thu, kg hoặc snapshot bán. D=0 hoặc P=0 có kết quả **NO_COLLECTION**, không receipt/component/entry/event 0đ. Preview giải thích không có khoản cần thu và không cấp token để post; post từ chối `NOTHING_TO_COLLECT` 409, không ghi sổ.

WHOLESALE và thu độc lập bắt buộc account READY đúng customer/site, kể cả P≥S hoặc S=0. Thiếu account hay NOT_INITIALIZED trả `ACCOUNT_NOT_INITIALIZED` 409, không coi D=0 và không tự khởi tạo trong checkout. Đọc dữ liệu chưa khởi tạo trả balance=null. Khởi tạo legacy/native vẫn theo M08 và activation epoch.

Người dùng đã xác nhận: khách sỉ bị tắt hồ sơ/ngừng mua vẫn được trả nợ cũ nếu có account READY và người thu có đúng quyền. Checkout mới vẫn bắt khách đang hoạt động. Tắt hồ sơ không xóa công nợ hoặc chặn thu hồi nợ cũ.

## 4. Precision và overflow

Giới hạn mỗi số tiền cần lưu: **M = `99999999999999999999`**, DECIMAL(20,0). Inputs D/S/P và quỹ hiện tại đều trong 0..M. Input âm, float, dạng khoa học hoặc vượt precision bị từ chối. S là tổng xác nhận của các nhóm; không nhân hoặc làm tròn lại mỗi lô để tạo tổng thanh toán mới.

Không tính D+S làm trung gian, không debit toàn bộ S rồi credit phần đã trả. Chọn nhánh: credit>0 thì kiểm D+credit≤M; old_paid>0 thì dùng D−old_paid; không có delta thì giữ D. Vì vậy D=M, S=1, P=1 hoặc D=S=P=M vẫn hợp lệ nếu quỹ cuối không vượt M. Không được từ chối chỉ vì D+S vượt 20 chữ số.

Kiểm toàn bộ giá trị thật cần lưu trước tạo sale/nguồn/sổ: debt_after, retained, cash posted balance sau thu, tổng nhóm/đơn, sequence UINT64 và version UINT32. Overflow số tiền thật trả 422 có trường/lý do; account/cash không clamp và không bỏ bớt phần nợ/thu. Lỗi quỹ không trả số aggregate quỹ cho người thiếu `cash.view`. Tràn quỹ cũng rollback sale, stock và giảm nợ. Phép tính nội bộ rộng hơn để kiểm giới hạn không đồng nghĩa lưu số 21 chữ số.

Account version/sequence chỉ tăng khi thực sự có entry dương hoặc âm; thu đủ riêng đơn mới không tạo entry 0 hoặc bump account giả. Cash version/sequence chỉ tăng khi có retained>0. Snapshot lưu version trước/sau thực tế, không giả sử mọi sale đều thay đổi tài khoản/quỹ.

## 5. P=0, S=0 và lịch sử thanh toán

Mỗi sale mới trong ca STOCK_AND_CASH có **đúng một** immutable settlement snapshot, kể cả P=0. WHOLESALE S>0/P=0: paid0, creditS, UNPAID, receipt_id=NULL; chỉ có SALE_CREDIT, không receipt/cash event 0đ.

| Điều kiện snapshot | `payment_status_at_checkout` |
|---|---|
| credit=0, kể cả S=0 | PAID |
| credit>0 và paid=0 | UNPAID |
| credit>0 và paid>0 | PARTIALLY_PAID |
| Đơn STOCK_ONLY/đơn trước mốc không có dữ liệu settlement | UNKNOWN_PRE_CUTOVER |

S=0 vẫn có lượng hàng bán hợp lệ với giá 0 theo core. Retail trả lại toàn P, không thu. Wholesale có thể trả nợ cũ bằng P: receipt CHECKOUT chỉ có DEBT_COLLECTION dương, không CURRENT_SALE 0; snapshot vẫn PAID. Nếu không còn D, trả lại toàn P, không receipt. Các số0 vẫn có mặt trong DTO tính toán; chỉ bỏ dòng component/entry/event 0 khỏi sổ.

Snapshot paid/credit giữ nguyên khi khách trả hết nợ cộng dồn về sau. Không gắn nhãn đơn cũ còn nợ riêng bằng credit ban đầu. Missing snapshot trên sale ca tiền mới là invariant lỗi cần phát hiện, không suy PAID hoặc UNPAID từ số dư hiện tại. Giá nhập đến muộn không đổi settlement, receipt hoặc công nợ.

## 6. M09: bảng, kiểu dữ liệu và trạng thái

M09 ở B14 tạo `payment_receipts`, `receipt_components`, `sale_settlement_snapshots`; các bảng correction/refund của cùng nhóm M09 được triển khai ở bước B15 có nhu cầu. Migration mới không backfill receipt hoặc suy nợ từ sales cũ.

UUID theo parent thực: CHAR(36), ASCII/ascii_bin; sale_kind VARCHAR(20), ASCII/ascii_bin. Money DECIMAL(20,0); version UNSIGNED INT; sequence giữ UNSIGNED BIGINT/string như M08. Timestamp UTC microsecond. Enum/context là cột thường ASCII/ascii_bin có CHECK, **không dựa vào FK generated column**. Model finalized ledger/snapshot/receipt bất biến; chỉ cho POSTING→POSTED trong outer transaction và không hard delete lịch sử.

| Bảng | Trường bắt buộc và nullable |
|---|---|
| payment_receipts | id; code VARCHAR64 globally UNIQUE; kind VARCHAR24 CHECKOUT/DEBT_COLLECTION; method=CASH; site_id/shift_id/business_period_id/cash_session_id; sale_kind_context VARCHAR20 RETAIL/WHOLESALE/NONE; sale_id nullable; customer_id/account_id nullable theo nhánh; amount_tendered/change_amount/retained_amount; debt_before/debt_after; account_version_before/after nullable chỉ khi không có account; received_at/posted_by/posted_at; status POSTING/POSTED; version1; request_result_id NOT NULL; cash_event_id và debt_entry_id nullable trong transient; cash_event_type regular VARCHAR24=CUSTOMER_RECEIPT; notes nullable; timestamps6 |
| receipt_components | id; receipt_id; receipt_kind/sale_kind_context copy không-null; kind CURRENT_SALE/DEBT_COLLECTION; amount>0; timestamps6; UNIQUE(receipt_id,kind) |
| sale_settlement_snapshots | id; UNIQUE(sale_id); site/shift/period/session; sale_kind; customer/account nullable theo nhánh; receipt_id nullable iff retained=0; receipt_kind regular VARCHAR24=CHECKOUT; total_at_checkout/amount_tendered/change_amount/retained_amount; paid_at_checkout/debt_added_at_checkout/debt_collection_amount; debt_before/debt_after; account_version_before/after nullable chỉ retail; cash_session_version_before/after; preview_fingerprint CHAR64; request_result_id NOT NULL; actor_id/posted_at; status POSTING/POSTED, version1; credit_entry_id nullable iff chưa post hoặc credit=0; timestamps6 |

Các id nguồn do server cấp. Không nhận source_type/source_leg, delta, component amount, balance, account_version_after hoặc người ghi sổ từ client. request_result_id là current claimed request, chưa posted, đúng actor/site/operation; snapshot và receipt của một checkout cùng claim.

### CHECK, unique và trạng thái final

- Receipt retained>0; tendered=change+retained; các tiền không âm. CHECKOUT có sale_id, sale_kind_context RETAIL/WHOLESALE; DEBT_COLLECTION có sale_id=NULL và sale_kind_context=NONE, customer/account không-null.
- RETAIL customer có thể NULL, account/versions=NULL, debt_before=debt_after=0; không có cấu phần trả nợ. WHOLESALE bắt customer/account/versions không-null, không cho NULL bỏ qua FK.
- Mỗi sale tối đa một receipt gốc: UNIQUE(payment_receipts.sale_id), NULL cho standalone. Mỗi sale ca tiền đúng một snapshot: UNIQUE(snapshot.sale_id), writer/finalizer/reconcile kiểm presence theo mode. Một receipt được tối đa một snapshot sử dụng: UNIQUE(snapshot.receipt_id).
- Component amount>0. CURRENT_SALE chỉ CHECKOUT; DEBT_COLLECTION chỉ standalone hoặc CHECKOUT/WHOLESALE. Cột copy receipt_kind/sale_kind_context phải được FK tới header, không tin copy do client gửi.
- Snapshot total=paid+credit, retained=paid+debt_collection, tendered=change+retained, debt_after=debt_before+credit−debt_collection, mọi tiền không âm. Retail credit=debt_collection=0 và paid=total; account-null và version-null đi cùng nhau. Row CHECK không thay phép tính server của min/ưu tiên đơn mới.
- Receipt POSTED bắt cash_event_id không-null; debt_collection dương bắt đúng DEBT_COLLECTION entry. Snapshot POSTED credit>0 bắt credit_entry_id; credit=0 không có entry. Writer kiểm số liệu từ component trước finalize. DB không thể dùng CHECK trên một dòng thay cho tổng child rows.
- POSTING chỉ để nối immediate FK, không là trạng thái nghiệp vụ đã thành công. Không commit còn POSTING; reconcile coi mọi nguồn POSTING đã lọt commit là lỗi. Không báo thành công trước khi source, tất cả sổ, projections, audit/outbox nếu có và request result cùng commit.

### FK scope thật và các lối NULL cần chặn

Core sales hiện có UNIQUE(id,site_id), chưa có tuple đầy đủ. M09 thêm supporting UNIQUE mới vào sales; M08 đã có cash_sessions(id,site,shift,period), accounts(id,customer,site), shifts(site,id,period,mode). Không sửa applied core migration.

1. Receipt và snapshot → cash_session theo `(cash_session_id,site_id,shift_id,business_period_id)` toàn bộ không-null. Session đã có regular expected mode FK STOCK_AND_CASH. Writer kiểm shift/session OPEN cùng period và ACTIVE epoch; FK mode không thay kiểm state/quyền.
2. CHECKOUT receipt và mọi snapshot → sale bằng tuple **không chứa nullable customer**: `(sale_id,site_id,shift_id,business_period_id,sale_kind_context)` → sales `(id,site_id,shift_id,business_period_id,sale_kind)`, với snapshot dùng sale_kind. Child checkout sale_id bắt buộc. Vì thế khách lẻ vô danh vẫn không thể gắn sai đơn cùng điểm/khác ca/kỳ/loại bán.
3. Thêm FK customer-scope riêng `(sale_id,customer_id,site_id,shift_id,business_period_id)` tới supporting parent tuple; wholesale bắt mọi phần tử không-null. Retail có customer vẫn phải khớp, retail anonymous chỉ bỏ kiểm quan hệ khách chứ không bỏ scope FK ở mục2.
4. Account FK `(account_id,customer_id,site_id)` tới account; CHECK bắt account/customer có mặt ở wholesale/standalone và NULL ở retail. Không dùng account của điểm hoặc khách khác.
5. Snapshot → receipt bằng tuple gồm receipt_id/sale_id/customer-kind/scope/session và kind CHECKOUT; phần kiểm scope chính không chứa nullable customer. Khi retained>0 bắt receipt_id; khi0 phải NULL. Tách FK customer-account bổ sung nếu cần, không để NULL customer vô hiệu hóa scope chính.
6. Components → receipt có một FK header id thật và FK tuple `(receipt_id,receipt_kind,sale_kind_context)` không-null. Parent tuple copy được UNIQUE hỗ trợ. CHECK cấm DEBT_COLLECTION/RETAIL kể cả raw SQL; không chỉ ẩn nút trong UI.
7. Mở typed nullable links mới trên receivable_entries: sale_settlement_snapshot_id hoặc payment_receipt_id; FK cùng account/customer/site/shift/period tới source. CHECK source_type/source_id/source_leg/entry_type và đúng một typed branch, các link M08 phải NULL ở branch B14. Hai loại B14 luôn có shift/period không-null.
8. Cash event thêm payment_receipt_id typed FK cùng cash_session/site/shift/period. CUSTOMER_RECEIPT bắt source_type=PAYMENT_RECEIPT, source_id=payment_receipt_id, signed_amount>0, cash_source_use_id=NULL. Các branch M08 không có receipt link.
9. Các back-reference cash_event_id/debt_entry_id/credit_entry_id phải trỏ đúng event/entry **của chính source**, không chỉ cùng quỹ/tài khoản. Thêm parent supporting tuples có typed source id nếu dùng reciprocal FK; cột copy event type là cột thường đúng VARCHAR24. Không dùng back-reference làm proof thay kiểm amount/sequence.

Những FK/index mới phải qua raw SQL tests trên MySQL native FK ON, đúng type/collation parent. Đây là hợp đồng phải triển khai/kiểm, chưa phải tuyên bố M09 đã chạy. Không tuyên bố generic source_type/id là FK, hoặc FK có nullable customer đã bảo vệ cả anonymous scope.

Với retail, FK customer phụ cũng không ngăn được trường hợp sale có customer nhưng receipt/snapshot cố đặt customer=NULL. Source proof, finalizer và reconcile phải so equality chính xác, kể cả NULL; có test nguồn giả mạo xóa customer. Không thêm hoặc backfill customer scope key vào sales cũ chỉ để giải quyết quan hệ này, và không công bố FK nullable đã bảo vệ equality đó.

## 7. Nguồn ghi sổ và thứ tự nối chứng từ

| Sổ | Typed source / source id | Semantic leg hoặc event | Delta |
|---|---|---|---|
| Receivable | SALE_SETTLEMENT_SNAPSHOT / UUID snapshot | SALE_CREDIT | +credit khi>0 |
| Receivable | PAYMENT_RECEIPT / UUID receipt | DEBT_COLLECTION | −old_paid khi>0 |
| Cash | PAYMENT_RECEIPT / UUID receipt | CUSTOMER_RECEIPT | +retained khi>0 |

Giữ UNIQUE receivable(source_type,source_id,source_leg), UNIQUE cash(source_type,source_id,event_type) và account/session sequence. Registry quy định leg; writer chỉ nhận identity nguồn persisted và derive amount/account/scope. Không receivable CURRENT_SALE, không entry0, không nguồn cash_sources/cash_source_uses cho thu khách. Nguồn mở/cấp/bàn giao quỹ M08 có ý nghĩa riêng.

Một checkout thông thường có tối đa một receivable leg không-zero: SALE_CREDIT hoặc DEBT_COLLECTION; một receipt có thể có cả hai component CURRENT_SALE và DEBT_COLLECTION. Standalone chỉ một component/entry DEBT_COLLECTION.

Thứ tự khả thi trong một outer transaction:

1. Khóa và chuẩn bị tất cả facts; xác nhận preview và toàn bộ limit **trước business writes**.
2. Checkout tạo sale/groups/items; tạo receipt POSTING nếu retained>0 và đủ components; tạo snapshot POSTING, receipt_id nếu có. Standalone chỉ tạo receipt/components POSTING, không sale/snapshot.
3. Checkout post đúng SALE stock event từ persisted sale, cùng phân bổ đã xác nhận; tiếp tục các typed ledger writer trong cùng transaction. Standalone bỏ bước stock.
4. Receipt source proof kiểm full persisted plan/claim/actor/scope/components và predecessor cần thiết; post cash event CUSTOMER_RECEIPT, post DEBT_COLLECTION nếu có. Snapshot source post SALE_CREDIT nếu có. Mỗi writer kiểm source còn POSTING, không nhận tùy ý amount hay account.
5. Gắn đúng back-references, kiểm event/entry counts/amounts/projection/receipt-snapshot scope; finalize POSTED. Audit và CommandRunner result cùng commit. Không gọi nested public CollectDebt/FundCashSession/PostSale hoặc nested CommandRunner.

Immediate FK cycle được giải bằng nullable back-reference khi POSTING, rồi finalize trong outer transaction như M08. Source proof không đòi một document chưa thể tạo do FK vòng; finalizer bắt toàn bộ chuỗi trước commit. Proof lịch sử/read không đòi source đang POSTING hoặc ca hiện tại OPEN. Gọi typed writer trực tiếp với source POSTED, claim operation khác, source giả hoặc amount/scope mâu thuẫn phải bị từ chối.

B15 dùng UUID correction bất biến mới cho từng quyết định/phiên bản và semantic legs riêng, không tái dùng receipt UUID làm nguồn của mọi lần sửa, không sửa entry cũ. Không có bảng phân bổ ẩn khoản thu nợ vào đơn.

## 8. Khóa, preview và replay

Thứ tự chung: CommandRunner claim → calendar nếu nghiệp vụ thật cần đổi kỳ/cutover → Site → settings/batch → Shift → CashSession → Customer/accounts theo thứ tự ổn định → typed sources → stock locations/lots/balances. Các nhánh M08 và core cùng tuân thủ quy ước; tách context trong Allocation để không chèn lock account sau lô. Giá vốn không tham gia settlement locks/fingerprint.

Site lock chung đồng bộ với begin-count/close. B14 chặn lệnh mới khi shift hoặc session không OPEN, kể cả P=0 chỉ ghi tăng nợ. B17 sẽ hoàn thiện cutoff kho/quỹ/nợ chung; B14 không để core count/close xử lý ca tiền như ca kho khi phần quỹ chưa hoàn tất. Không tự chuyển lệnh sang ca mới sau rollover.

Preview chạy trong **một readonly RR snapshot**: stock/FIFO/S, READY account/D/version, shift/session/version/state và ACTIVE epoch cùng mốc. Không gọi PaymentRuntime::active() có FOR UPDATE trong report readonly; dùng equivalent readonly check cùng snapshot. Preview không ghi request_results, ledger hoặc source nháp.

Token tiền TTL300s được xác thực, bind actor/site/shift/mode/epoch, normalized cart/P, stock allocation/S, account id/version/D, session id/version/state và toàn bộ split/change/debt_after. Không nhúng aggregate cash balance vào DTO của người không có cash.view. Permission luôn kiểm lại từ nguồn hiện tại; token không cấp quyền.

New command đọc lại dưới khóa và so token. Đổi account/stock/settlement cần xác nhận lại trả `SETTLEMENT_PREVIEW_STALE` 409, không sale/stock/receipt/entry/event một phần. Bản tính mới chỉ trả đúng scope, sau rollback hoặc qua preview readonly mới; người dùng xác nhận lại và dùng request key mới. Ca/quỹ COUNTING/CLOSED trả lỗi readiness cụ thể, không recompute tiền thừa âm thầm. Token hết hạn không được tự đổi key/gửi lại như đã xác nhận.

Replay thành công: kiểm active actor/device, đúng chủ lệnh/site/payload, current read ACL **trước** phiên bản, runtime active, ca hoặc token expiry. Checkout cần current sales.view + payments.view; standalone cần payments.view; thêm khách/nguồn drilldown chỉ trong quyền đọc liên quan. Không OR write thay quyền xem số dư; không yêu cầu cash.view khi result không có aggregate quỹ. Giữ nguyên stored snapshot kết quả, không chạy lại handler hoặc cập nhật nợ. Sai nội dung cùng key conflict; key khác cùng business source vẫn bị uniqueness/proof chặn.

Yêu cầu payments.view ở trên áp dụng cho kết quả checkout ca tiền có settlement/công nợ. Lệnh STOCK_ONLY cũ tiếp tục dùng sales.view và scope hiện tại, không phát sinh yêu cầu quyền tiền hoặc truy vấn bảng tiền chỉ để replay sau nâng cấp.

**Tương thích replay core:** SaleData::payload cho STOCK_ONLY cũ phải giữ nguyên key/value đã hash; không thêm amount_tendered:null, settlement:null hoặc schema mới vào canonical payload khi input không có tiền. DTO có thể nhận field tiền chỉ ở full nhưng handler phải từ chối nếu ca STOCK_ONLY; core không bỏ qua field tiền như thể đã thu. Lệnh cũ dùng token schema1 vẫn replay qua CommandRunner mà không kiểm token lại. Có fixture nâng cấp/replay thực để bảo vệ điều này.

## 9. API, resources và CRM

Giữ POST `/sales/preview` và `/sales`; thêm `amount_tendered` ở nhánh tiền, vẫn dùng cùng cart/FIFO. Field này bắt buộc cho lệnh mới ca tiền, kể cả giá trị chuỗi0. Ca và mode lấy từ server, không nhận force_cash_mode.

Thêm full-only POST `/debt-collections/preview`, POST `/debt-collections`, GET `/payment-receipts`, GET `/payment-receipts/{receipt}`. Operation ghi độc lập: `payments.debt-collections.post`; checkout tiếp tục `sales.post`. Không thêm endpoint public ghi ledger. Input thu độc lập: site_id, expected_shift_id, customer_id, amount_tendered, code/notes tùy chọn; post thêm preview_token. Chọn session duy nhất theo shift trên server, token bind session identity/version; không cho client chọn quỹ của ca khác.

Preview money object tối thiểu: account_id/account_version, debt_before, total_sale (null khi thu độc lập), amount_tendered, paid_at_checkout, debt_added_at_checkout, debt_collection_amount, change_amount, retained_amount, debt_after, cash_session_id/cash_session_version, payment_status_at_checkout và token/expires. Retail số debt=0 là quy ước tính toán, account_id/version=NULL. Không trả cash_before/cash_after/posted_balance cho staff chỉ có quyền thu.

Checkout result document_id vẫn là sale, bổ sung snapshot_id, receipt_id nullable, cash_event_id nullable, entry ids và split đã commit; standalone document_id là receipt, type PAYMENT_RECEIPT. Version nguồn tách account/session version. Đọc danh sách/chi tiết phiếu kiểm current payments.view đúng site; chỉ lộ hồ sơ khách trong quyền customers.view. Result lookup thêm đúng operation/typed allowlist cùng implementation, không trả result_payload tự do.

CRM bán hiển thị nhãn **Thu tại lúc mua**, hai số paid/credit gốc, nợ hiện tại ở account riêng; receipt có tiền đưa/thừa/thực giữ và hai cấu phần. Chọn hồ sơ sỉ chuyển sang wholesale; form giữ input khi lỗi hoặc stale và đánh dấu số tiền/lô đã đổi. Timeout/202/404 lookup giữ key/payload và cho tra lại; lỗi stale đã xác định chỉ đổi key sau khi người dùng chấp nhận preview mới. Không thao tác ghi khi offline.

Không sửa OpenAPI trong lượt thiết kế này. Khi code B14 phải đồng bộ API/resource/query/lookup/OpenAPI, full-only profile và direct API/Livewire tests, không chỉ sửa giao diện.

## 10. Ca, lịch sử, trả hàng và ranh giới core/full

Thu tại01:00 ngày03/12 thuộc kỳ02/12→03/12 đang thực thu, kể cả nợ từ ca cũ; không sửa doanh thu kỳ đơn gốc. Snapshot lịch sử và biên bản ca đã khóa không bị các lần thu hoặc giá nhập muộn viết đè.

Core-only schema không có M08/M09 vẫn chạy STOCK_ONLY; core không eager-load/query/Schema::hasTable bảng tiền, kể cả đọc sale, preview, post, replay và count/close/report. Full chạy nhánh theo **mode lưu trên ca**, không dựa flag mới để viết lại ca cũ. Full flag tắt/epoch chưa active chặn lệnh tiền mới, nhưng không chặn current-authorized history/replay đã commit. Admission B19 chặn old core writers bỏ qua freeze barrier; B14 không kích hoạt production hoặc ép mode.

B16 admin xác nhận F đã trả và C còn nợ bằng chứng cứ, F+C đúng giá trị xử lý và giới hạn lũy kế; không suy F/C từ D hiện tại hoặc tự phân bổ các lần thu cũ về đơn. Nhận hàng, phê duyệt giảm nợ/nghĩa vụ hoàn và chi thật là các bước riêng. B14 không tự cấn, hoàn tiền hoặc giảm nợ từ sale return/void. Cash-mode return/void/price-correction còn thiếu quy tắc tài chính phải fail closed đến bước tương ứng; không mở đường kho thuần làm lệch tiền. Chưa mở rộng quyết định sửa giá tài chính khi chưa có quy tắc đã chốt.

StockCountCommands hiện chặn mode khác STOCK_ONLY. Giữ guard này đến B17; B14 kiểm việc từ chối begin-count/close trên ca tiền và readiness COUNTING/CLOSED riêng, không gọi thay đổi trạng thái bằng SQL là đã nghiệm thu luồng kiểm quỹ/bàn giao B17.

## 11. Oracle độc lập và test bắt buộc sau triển khai

Bộ chuẩn local ignored: `.runtime/b14-settlement-vectors.json`, SHA-256 `123550e4b3dbbc5e6d08f5cc5e7a46e311e64e31ea97e8ccc1ac37f09cbc144b`. Có **26 literal vectors**: 22 kết quả hợp lệ (gồm hai NO_COLLECTION) và bốn từ chối nguyên tử; chưa phải tests B14. Tiền là chuỗi, expected outputs ghi sẵn, không lấy từ calculator tương lai. Khi tạo unit tests, đưa oracle vào fixture test được version control và giữ nguồn expected độc lập.

Với D=1.000.000, S=400.000:

| P | paid | credit | old_paid | change | debt_after | Receipt / trạng thái |
|---:|---:|---:|---:|---:|---:|---|
| 0 | 0 | 400.000 | 0 | 0 | 1.400.000 | Không receipt / UNPAID |
| 250.000 | 250.000 | 150.000 | 0 | 0 | 1.150.000 | Một receipt / PARTIALLY_PAID |
| 400.000 | 400.000 | 0 | 0 | 0 | 1.000.000 | Một receipt / PAID |
| 700.000 | 400.000 | 0 | 300.000 | 0 | 700.000 | Một receipt, hai component / PAID |
| 1.500.000 | 400.000 | 0 | 1.000.000 | 100.000 | 0 | Một receipt, hai component / PAID |

| Nhóm oracle còn lại | Ca và kết quả trọng tâm |
|---|---|
| Retail | S=400.000, P=400.000 hoặc500.000 đều giữ400.000; P=250.000 từ chối cả sale/stock/receipt |
| Standalone | D=1.150.000/P=500.000 còn650.000; D=P=650.000 hết nợ; D=650.000/P=700.000 trả50.000; D=0/P=50.000 hoặc D=500.000/P=0 đều không thu, không chứng từ |
| S=0 | Wholesale D=1.000.000/P=0 giữ D; P=250.000 thu nợ250.000 với receipt CHECKOUT chỉ một component; D=0/P=100.000 trả lại toàn bộ; retail P=0 hoặc100.000 không thu; tất cả checkout có snapshot PAID |
| Giới hạn hợp lệ | D=M/S=1/P=1; D=S=P=M; D=M−1/S=1/P=0; quỹ=M−1 thu1; S=0/D=P=M thu hết nợ bằng một component |
| Lỗi giới hạn thật | D=M/S=1/P=0 tràn nợ; quỹ=M thu1 ở checkout hoặc standalone tràn quỹ; mọi biến động sale/stock/receipt/cash/entry/snapshot bằng0 |

Các phép kiểm JSON/precision/đẳng thức số dư đã kiểm dữ liệu oracle; không thay test calculator, endpoint hoặc transaction tương lai. Chỉ assertions từ kết quả chạy B14 mới là evidence implementation.

Test phải bao phủ:

- Unit 26 vectors và làm tròn nhóm/FIFO hai lô, không mirror implementation; thêm sequence/version limits, input string/negative/float/scientific, retail không nợ, số tối đa thật và intermediate overflow không cần thiết.
- Schema/native FK thật: receipt sai đơn cùng điểm, sai khách/ca/quỹ/mode/account; anonymous NULL escape; retail debt component; source id/type/leg; zero receipt/event; duplicate sale/snapshot/source; immediate-FK POSTING chain và model immutability.
- Feature/action/API/Livewire: P0 vẫn snapshot+credit; NOT_INITIALIZED dù trả đủ; S0 chỉ thu nợ; nợ từng điểm; thu độc lập không doanh thu/kg/đơn; snapshot partial giữ nguyên khi trả hết aggregate; giá nhập thay đổi không ảnh hưởng. Kiểm CN01–18/20/21/23/27/57/59.
- Hai process thật: collect-vs-collect, checkout-vs-collect làm đổi tiền thừa CN27, count/close-vs-money, duplicate key/source, lease/lock waits và whole-command retry1205/1213. Preview nhiều query không thấy nửa transaction.
- Fault sau sale/items, stock, receipt/components, cash event, receivable entry/projection, snapshot finalize, audit/outbox và RequestResult cuối: tất cả rollback, retry+replay đúng một bộ; source forged/POSTED không thể gọi typed writer để ghi thêm.
- Replay qua closed shift/token expiry/runtime disabled; revoke payments.view/sales.view/site assignment chặn lookup/replay mà không rò balance. Staff không cash.view vẫn thu được nhưng không có aggregate quỹ; write-only không đọc được nợ.
- Core schema thật và full STOCK_ONLY: zero payments SQL trong core, replay payload hash cũ không đổi; upgrade dữ liệu cũ giữ hash và UNKNOWN, không synthetic receipt/debt/cash. Shared Inventory/Count/Sales/Returns/Transfers/Reporting regressions và source drilldown theo current ACL.
- Browser WEB09 desktop/tablet: retail, wholesale P0/partial/two-components/change, thu độc lập, stale giữ input/reconfirm, timeout lookup, receipt/source drilldown, nhãn thu lúc mua tách nợ hiện tại.

## 12. Migration/recovery và trình tự triển khai

Sau B13 gate: M09 schema/supporting FK tests → CalculateSettlement và oracle unit → typed receipt/snapshot/cash/receivable proof + reconcile → preview/collect độc lập → shared Sales/context/FIFO integration → API/CRM/resource/lookup/OpenAPI → fault/concurrency/core/full/browser regression. Runtime enabled vẫn false tới B19.

Clean core/full, upgrade từ dữ liệu M08/core cũ và empty down/up phải được kiểm riêng. Down preflight trước bất kỳ DDL: từ chối nếu có nguồn/receipt/component/snapshot hoặc ledger B14, kể cả zero-total snapshot không có cash. Không drop typed links/đổi CHECK làm mồ côi history; M08 còn dữ liệu hợp lệ phải giữ nguyên khi down M09 rỗng.

Khi thêm M09, fixture `Opening/SchemaUpgradeTest::coreBaseline()` phải chọn rõ checkpoint core/M08. Không tiếp tục giả định rollback --step=1 luôn gỡ M08, và không nới down guard có lịch sử để làm fixture chạy qua. Source descriptor của PostEntry phải phân biệt Opening, Adjustment, SALE_CREDIT và DEBT_COLLECTION; không áp quyền/approver/operation của Adjustment cho mọi nguồn mới.

DDL MySQL có thể commit từng phần. Không sửa applied migrations, không blind skip object có sẵn hoặc retry up trên trạng thái dở dang. Chuẩn bị SQL/canonical backup được review trước nâng cấp, kiểm actual scope/native/ownership/lease, giữ partial proof và phục hồi đúng schema riêng trước forward. Supporting parent indexes là schema thay đổi có chủ đích, không gọi core DDL byte-identical. Dữ liệu/modes/snapshot/cost history cũ và migration prefix phải giữ nguyên; chỉ thêm đúng bảng/migration B14. SQL-only drill không thay full DB/files/keys/worker/scheduler backup của B12.

Tài liệu này không tick plan/checklist/acceptance hoặc công bố B14 đã làm. B13 đã hoàn tất hồi quy; B14 vẫn chỉ là bản nháp biệt lập, chưa ghép vào CRM hoặc migrate. Khi tiếp tục từ [archive B14](../drafts/b14/), phải review, kiểm lại original SHA với checkout hiện tại rồi mới ghép mã và chạy kiểm thử/migration trên schema biệt lập; không dùng kết quả unit nháp thay nghiệm thu tích hợp.
