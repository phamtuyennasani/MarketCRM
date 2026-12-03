# B13 / M08 — hợp đồng nền công nợ và quỹ

**Trạng thái: DA_CODE / DAT_LOCAL, ngày 03/12/2026.** B13 hoàn tất: Payments/PaymentsConcurrency87/623, browser3/75, phục hồi M08 có dữ liệu core thật, hồi quy core954/12442 và full954/12453 đều đạt đủIDs/0skip; đối chiếu và native preflight cuối đạt. [Bằng chứng tổng hợp](evidence/B13-payments-foundation-20261203.md) ghi scope, source và artifact. Đã đóng B13.K1/K2/D1; G-CRM vẫn chưa đạt. Chỉ kích hoạt tiền thực tế sau nghiệm thu B19.

Căn cứ: [plan nghiệp vụ mục 24](../PLAN_CRM_FLUTTER.md#24-phần-2-thanh-toán-và-công-nợ-khách-hàng), [B13 trong plan kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md#b13--schema-tiền-chuyển-nợ-đầu-và-nền-quỹ) và [đặc tả Laravel mục 4.9](CRM_LARAVEL_IMPLEMENTATION.md#49-b13b14--nợ-đầu-tài-khoản-khách-nguồn-quỹ-và-thu-tiền). Không cần hỏi lại các quyết định nghiệp vụ đã chốt.

## 1. Phạm vi và nguyên tắc cố định

- Một khách chung toàn hệ thống, tối đa một tài khoản mỗi cặp khách/điểm. Tổng nợ là phép cộng các điểm trong quyền; không có tài khoản tổng thứ năm.
- Nợ cộng dồn, không tạo bảng phân bổ khoản thu nợ về đơn cũ, kể cả bảng ẩn. B13 không triển khai công thức checkout D/S/P hoặc receipt/components của B14.
- Nợ chưa xác nhận khác nợ0. Nợ đầu kể cả0 phải có chứng cứ khởi tạo phù hợp. Không biến đơn STOCK_ONLY thành nợ hoặc tự coi đã trả tiền.
- Một phiên quỹ dùng chung cho một ca/điểm; một người chịu trách nhiệm, từng thao tác vẫn có người thực hiện. Nguồn tiền đã xác nhận chỉ dùng một lần trong OPENING hoặc FUNDING.
- Công nợ, thu/chi tiền thật, doanh thu và kho có nguồn riêng. Nhập giá lô muộn không sửa tiền/nợ. Điều chỉnh nợ hoặc phê duyệt hoàn không tự sinh cash event.
- M08 gồm account, opening, adjustment, receivable ledger, cash source/session/use/event và các bảng hỗ trợ cutover/provenance. Receipt, sửa phiếu, nghĩa vụ hoàn, payout, đếm/bàn giao và báo cáo tiền đầy đủ thuộc bước sau.

## 2. Nền đã đọc và kiểu dữ liệu phải giữ

Đã đối chiếu các migration core thực tế: [users](../backend/database/migrations/core/0001_01_01_000000_create_users_table.php), [request_results](../backend/database/migrations/core/2026_12_02_060000_create_request_results_table.php), [identity](../backend/database/migrations/core/2026_12_02_080000_create_identity_tables.php), [catalog](../backend/database/migrations/core/2026_12_02_090000_create_catalog_tables.php) và [shifts](../backend/database/migrations/core/2026_12_02_110000_create_shifts_tables.php).

| Dữ liệu | Hợp đồng M08 |
|---|---|
| UUID/FK đến users, sites, customers, shifts, business_periods, request_results | CHAR(36), charset ascii, collation ascii_bin; không đổi sang bigint hoặc UUID binary riêng |
| Tiền và delta tiền | DECIMAL(20,0), JSON/PHP dùng chuỗi qua Money; balance/amount không âm, signed_amount có dấu; không float |
| Version/sequence | Version unsigned integer ≥1; sequence unsigned BIGINT; xuất chuỗi nếu có thể vượt integer chính xác của client |
| Timestamp | UTC DATETIME(6); mốc nghiệp vụ theo ca/kỳ đã lưu, không suy kỳ từ ngày UTC |
| shifts.operating_mode | VARCHAR(24), ascii/ascii_bin; core đã có STOCK_ONLY và STOCK_AND_CASH |
| FK lịch sử | RESTRICT UPDATE/DELETE; không cascade xóa chứng từ hoặc đổi scope |
| Runtime DB | MySQL9.6.0/InnoDB, native FK ON, session FOREIGN_KEY_CHECKS=1; guard và raw negative tests bắt buộc |

Core đã có UNIQUE shifts `(site_id,id,business_period_id)` với tên `shifts_site_id_period_unique`, và UNIQUE `(site_id,business_period_id)`. Dùng đúng thứ tự tham chiếu; không mở ca tiền thứ hai trong kỳ đã có ca kho, không sửa migration core đã áp dụng.

Các điểm nối hiện có: [CommandRunner](../backend/app/Support/Commands/CommandRunner.php), [Money](../backend/app/Support/Decimal/Money.php), [CalendarLocks](../backend/app/Modules/Shifts/CalendarLocks.php), [ShiftCommands](../backend/app/Modules/Shifts/ShiftCommands.php), [ReadSnapshot](../backend/app/Modules/Inventory/Queries/ReadSnapshot.php), [SaveCatalogEntry](../backend/app/Modules/Catalog/SaveCatalogEntry.php), [DomainServiceProvider](../backend/app/Providers/DomainServiceProvider.php). M08 hiện là [create_payments_foundation_tables](../backend/database/migrations/payments/2026_12_03_000000_create_payments_foundation_tables.php); các lớp nền tiền đã có source, nghiệp vụ B14–B19 còn theo bước riêng.

## 3. Cutover theo điểm và activation epoch

Full schema không đồng nghĩa được thu tiền. Bảng `site_payment_settings` mặc định disabled; ca đã mở giữ nguyên operating_mode. B13 chuẩn bị schema/state/guards; quy trình admission và kích hoạt thật thuộc B19.

| State của đợt/điểm | Kho STOCK_ONLY | Nợ đầu | Khách mới tự READY0 | Giao dịch tiền |
|---|---|---|---|---|
| PREPARING | Tiếp tục quy trình core hiện có | Chuẩn bị/preview, chưa post final opening trên sổ còn biến động | Không; giữ NOT_INITIALIZED | Disabled |
| LEGACY_FROZEN | Ca kho cuối CLOSED; policy full chặn mở ca STOCK_ONLY mới và phát sinh legacy mới tại điểm | Xác nhận một opening/account, kể cả0, theo final cutoff/basis bất biến | Không; muốn biết0 dùng explicit opening0 | Disabled |
| ACTIVE | Ca cũ không đổi mode; ca mới đủ điều kiện do server chọn cash mode | Account chưa khởi tạo vẫn bị chặn, có luồng explicit verification riêng | Chỉ đúng predicate ở mục4 | Chỉ ca OPEN STOCK_AND_CASH, capability bật và account READY |

`receivable_cutover_batches` lưu id/site/code/version/state, mốc đề xuất khi PREPARING, `final_cutoff_at`, người/thời điểm freeze, legacy shift, close snapshot và fingerprint/basis tham chiếu; khi ACTIVE có `activation_epoch_id`, người/thời điểm kích hoạt và kỳ bắt đầu đủ điều kiện. `site_payment_settings` lưu selected batch/site, enabled=false mặc định và version. Bảo vệ chỉ một batch đang được chọn vận hành tại điểm dưới site lock; các batch khác không được tự dùng để khởi tạo hoặc kích hoạt.

**Freeze:** khóa CalendarLocks → site → period/shift; đợi writer đang giữ site hoàn tất, yêu cầu ca legacy cuối CLOSED và không còn OPEN/COUNTING. Chụp final cutoff và nguồn/basis của phần legacy đã đóng, rồi lưu LEGACY_FROZEN và write barrier cùng transaction. Không sửa bản chốt kho. Chứng cứ sổ cũ phải bao gồm một lần mọi khoản bán/thu ngoài CRM tới final cutoff; tổng đơn UNKNOWN không chứng minh số nợ.

**Post opening trước activation:** khóa site/batch/account, yêu cầu đúng frozen basis/version/cutoff và xác nhận thủ công hiện hành, rồi ghi opening + ledger + READY + audit/result nguyên tử. Dữ liệu chuẩn bị trong PREPARING không phải một opening ledger. Sau khi có final initialization, không tự unfreeze, đổi batch hoặc cho chạy lại legacy để tạo khoảng trống.

**Activate tại B19:** cùng thứ tự khóa, đọc lại frozen basis, không có legacy phát sinh sau freeze/ca legacy đang mở; cập nhật ACTIVE, epoch, capability và audit nguyên tử. Nếu mở ca tiền ngay thì quỹ/nguồn/event đầu ca nằm cùng outer transaction; nếu mở sau, server phải thấy epoch ACTIVE và chọn mode đúng, không có khoảng cho mở thêm ca STOCK_ONLY ở điểm đã kích hoạt. Kỳ mới tuân calendar và UNIQUE(site,period) hiện có.

Không bắt mọi account phải READY để bật một điểm: account còn NOT_INITIALIZED tiếp tục bị chặn. Explicit initialization muộn trong ACTIVE phải chứng minh account chưa từng khởi tạo/giao dịch tiền, giữ đúng legacy basis và đối chiếu mọi khoảng ngoài sổ một lần; không được dùng shortcut khách mới hoặc đổi cutoff âm thầm. Nếu không chứng minh được thì dừng để xác minh, không tự suy số tiền.

Nếu một phương án đã post opening/READY quá sớm rồi tiếp tục có legacy UNKNOWN, activation phải báo lỗi reconfirmation riêng. Không reset READY, tạo opening thứ hai hoặc cộng toàn bộ đơn UNKNOWN thành nợ. Thiết kế M08 mặc định tránh trường hợp này bằng cách chỉ post final opening sau freeze. Hủy đợt chỉ được phép khi chưa có initialization history; sau đó cần workflow điều chỉnh có nguồn, không hủy lịch sử.

## 4. Account và chứng cứ khởi tạo

`customer_site_accounts`: id/customer/site, UNIQUE(customer_id,site_id), UNIQUE(id,customer_id,site_id), balance, version, last_sequence, initialization_status/origin, initialized_by/at và reference tới batch/chứng cứ khởi tạo bất biến. Không đổi customer/site của account sau tạo.

| Trạng thái/origin | Chứng cứ | Ledger khởi tạo |
|---|---|---|
| NOT_INITIALIZED | Chưa có xác nhận | balance nội bộ0, sequence0; không entry; chưa được tính D=0 |
| READY / LEGACY_OPENING | Một POSTED opening/account, batch/final cutoff/source note/người xác nhận | Một OPENING entry, kể cả amount0; sequence1 |
| READY / NEW_CUSTOMER_ZERO | Native creation proof đúng ACTIVE epoch của điểm, không legacy/import/UNKNOWN gap | Không giả opening sổ cũ; balance0/sequence0 trước giao dịch đầu |

CHECK: NOT_INITIALIZED bắt balance0/sequence0 và các trường final origin/actor/time/reference NULL; READY bắt đầy đủ metadata theo đúng origin. Native0 và opening0 đều là lịch sử, không phải account rỗng để reset hoặc drop.

API đọc account NOT_INITIALIZED trả `balance=null` kèm trạng thái; READY0 trả `balance="0"`. Số0 nội bộ không được chảy vào settlement. Missing account cũng chưa chứng minh không nợ. Tổng trong quyền phải đánh dấu PARTIAL khi còn account/điểm chưa xác nhận, phân biệt tổng đã biết với tổng nợ đầy đủ; không cộng unknown như0 hoặc lộ điểm ngoài quyền.

M08 thêm `customer_financial_provenance` ở payments để lưu dấu tạo theo customer/site: creation command reference, origin NATIVE_NEW/LEGACY_IMPORT/PRE_CUTOVER_UNKNOWN, observed financial state, selected batch/epoch lúc tạo, người/thời điểm và reference bất biến. UNIQUE(customer_id,site_id); FK customer/site, request_results.id và batch/site. Không dùng cột created_at đơn lẻ hoặc lần upsert thiếu row làm bằng chứng mới. SaveCatalogEntry hiện không có provenance/import marker, vì vậy cần hook có core-null implementation.

Auto READY0 chỉ khi đồng thời:

1. Create mới thực sự đã quan sát tài chính ACTIVE và đúng epoch của điểm dưới site/settings/batch lock; có native-new origin và command proof, không phải import/update/backfill.
2. Không có legacy STOCK_ONLY/UNKNOWN hoặc dấu legacy/import của khách tại điểm; đọc persisted shift mode/source history dưới cùng site lock với các writer.
3. Account chưa từng khởi tạo; tạo proof/account/READY/audit trong một transaction. Creation proof không được sửa để gắn epoch mới sau này.

Khách tạo sau một mốc đề xuất nhưng site còn PREPARING/FROZEN vẫn NOT_INITIALIZED sau activation cho đến explicit opening, kể cả xác nhận0. Customer global tạo không có context tài chính của điểm không được chế ra ACTIVE proof. Proof ở A không tự khởi tạo B có epoch khác. Backfill chạy lại chỉ tạo account thiếu ở trạng thái unknown, giữ nguyên mọi READY/provenance cũ và không ghi entry.

## 5. Nguồn và ledger công nợ — chốt khóa ngay M08

`opening_receivables` lưu account/customer/site, code, batch/final cutoff/basis, amount≥0, source note không trắng, actor/time và trạng thái nội bộ POSTING rồi POSTED. **UNIQUE(account_id) vô điều kiện**: batch mới/key mới/balance trở lại0 không mở lại quyền nhập nợ đầu. Source amount0 vẫn có document và entry. Opening không cần fake shift; shift_id/period_id của entry đều NULL. Không tạo sale, stock event hoặc tiền thu.

`receivable_adjustments` là nguồn tăng/giảm có signed_amount≠0, lý do/căn cứ, admin duyệt, account/site và ca/kỳ xử lý hiện hành. Giảm không vượt balance. Không dùng adjustment thay phiếu thu, payout hoặc để né cutover; không thêm ngoại lệ NULL-shift tùy tiện.

`receivable_entries` lưu account/customer/site, sequence, entry_type, signed_amount, balance_before/after, source_type/source_id/**source_leg**, actor, shift/period, posted_at và reversal reference nếu có. Chốt hai UNIQUE từ M08:

```text
UNIQUE(account_id, sequence)
UNIQUE(source_type, source_id, source_leg)
```

`source_leg` là vai trò server quy định, NOT NULL ASCII/binary. M08 dùng OPENING và ADJUSTMENT. Không dùng account_id làm lối thoát dedupe, không đợi B15 đổi khóa. `source_id` luôn là UUID chứng từ bất biến của lần quyết định: B15 dùng UUID correction riêng, không tái dùng receipt ID cho mọi phiên.

Ví dụ hai lần sửa một receipt: correctionC1 có RESTORE_WRONG_CUSTOMER và APPLY_CORRECT_CUSTOMER; correctionC2 có UUID khác cùng hai vai trò. Hai account/cùng entry_type hợp lệ không bị chặn; đăng lại cùng leg vào account khác vẫn bị unique/proof chặn. Cặp leg tạo nguyên tử; không sửa account_id entry cũ. Đây là các vế ghi sổ của quyết định, không phải phân bổ thu nợ về hóa đơn.

CHECK bắt balance trước/sau≥0, after=before+signed; chỉ OPENING được amount0. SALE_CREDIT dương, DEBT_COLLECTION/RETURN_DEBT_CANCEL âm; ADJUSTMENT/REVERSAL khác0 khi module nguồn đã hỗ trợ. Shift/period chỉ được paired NULL cho OPENING, còn lại đầy đủ và đúng FK scope. Source chưa triển khai bị registry từ chối, không cho client chọn enum để gọi generic writer. Reversal có self-FK/scope; không đặt unique toàn cục làm cản nhiều quyết định sửa từng phần hợp lệ về sau.

## 6. Nguồn tiền, sử dụng và sổ quỹ

| Bảng | Hợp đồng nền |
|---|---|
| cash_sources | id/site/code, source_kind, confirmed_amount, người giao/nhận/xác nhận, thời điểm/căn cứ/version; nguồn CONFIRMED bất biến; UNIQUE(site,code), UNIQUE(id,site) |
| cash_sessions | id/site/shift/period, responsible_user, state/version, opening_amount, posted_balance, last_sequence, opening_event_id, opened/closed metadata; UNIQUE(shift_id), UNIQUE(id,site,shift,period) |
| cash_source_uses | id/source/site/session/shift/period, purpose OPENING/FUNDING, amount, actor/time/state và event liên kết; **UNIQUE(cash_source_id)** chung hai purpose |
| cash_events | id/session/site/shift/period, sequence, type/signed_amount, source_type/source_id, actor/event_at/posted_at; UNIQUE(session,sequence), UNIQUE(source_type,source_id,event_type) |

MANAGER_FUNDING_RECEIPT phải amount>0 và xác nhận thực nhận, không phải dự toán. ZERO_OPENING_COUNT phải amount0, không cần người giao giả, người nhận tự xác nhận đã đếm0; tạo và tiêu thụ cùng command mở ca, bind đúng shift/period. Không dùng biên bản đếm0 cũ cho ca mới. Cả hai có receiver/confirmed_by hợp lệ; actor thực hiện khác người thực giao/nhận phải được lưu rõ, không giả danh người nhận.

**Một nguồn được sử dụng trọn số đã xác nhận đúng một lần.** amount của use=source.confirmed_amount kiểm dưới source lock; OPENING/FUNDING cùng tranh một unique nguồn. Source CONFIRMED chưa dùng là hợp lệ, không bắt có cash event ngay. B17 mỗi lần thực nhận thêm có source con mới; SENT/chưa nhận không khả dụng, không tiêu thụ một source cũ nhiều lần theo số dư giả.

Event identity được chốt:

- OPENING: `source_type=CASH_SESSION`, `source_id=session.id`; **một event tổng** amount=SUM(OPENING uses)=header.opening_amount. Nhiều opening uses cùng liên kết event này; không UNIQUE(cash_event_id) trên toàn use table.
- FUNDING: `source_type=CASH_SOURCE_USE`, `source_id=use.id`; mỗi funding use có một event đúng amount. Cấp giữa ca yêu cầu ca/quỹ OPEN; FUNDING0 không hợp lệ.
- Quỹ0: đúng một ZERO source/use và một OPENING0 event, sequence1, balance0. Mở dương: ít nhất một source dương, không trộn zero-count source vào nhóm dương.

M08 `posted_balance=SUM(cash_events.signed_amount)`; OPENING đã nằm trong tổng, không cộng header thêm lần nữa. Header là snapshot/projection cùng nguồn. Một phiếu thu tương lai có hai components vẫn chỉ một event retained; giảm nợ, sửa phân loại, duyệt hoàn không sinh cash movement. B15 bổ sung effective-source overlay cho đúng nguồn/kỳ gốc, không đổi quy tắc event gốc hoặc tạo cash-out giả ở ca hiện tại.

Cash session/use được phép POSTING nội bộ để nối FK vòng, sau đó bắt buộc finalize OPEN/POSTED với event_id đầy đủ trong outer transaction. Trạng thái người dùng của session vẫn OPEN/COUNTING/CLOSED. Không trả thành công hoặc commit nghiệp vụ thiếu quỹ/event/use; reconcile coi POSTING còn lại sau commit là lỗi. Source, event, projection, shift, audit/result cùng rollback khi lỗi.

## 7. FK thật và kiểm liên bảng trong transaction

Mọi cột UUID và chuỗi khóa dưới đây giữ đúng type/charset/collation ở mục2; cột scope tài chính NOT NULL. Không chỉ kiểm tên FK trong metadata; phải thử raw SQL sai dữ liệu trên MySQL/native thật. MATCH SIMPLE có thể bỏ kiểm khi một cột NULL, nên CHECK paired-null và yêu cầu reference theo từng nhánh là bắt buộc.

| Child tuple | Parent tuple/unique phải có |
|---|---|
| account customer_id/site_id | customers.id, sites.id |
| opening/adjustment/entry `(account_id,customer_id,site_id)` | accounts UNIQUE(id,customer_id,site_id) |
| settings/opening/account/provenance `(cutover_batch_id,site_id)` | batches UNIQUE(id,site_id) |
| account native proof `(native_provenance_id,customer_id,site_id,cutover_batch_id,native_activation_epoch_id,native_provenance_origin)` | provenance UNIQUE(id,customer_id,site_id,cutover_batch_id,activation_epoch_id,origin); nhánh NEW bắt epoch không NULL và origin=NATIVE_NEW |
| account legacy opening `(opening_receivable_id,id,customer_id,site_id,cutover_batch_id)` | opening UNIQUE(id,account_id,customer_id,site_id,cutover_batch_id) |
| entry/adjustment và zero source `(site_id,shift_id,business_period_id)` khi có ca | shifts UNIQUE(site_id,id,business_period_id) hiện có |
| use/event `(cash_session_id,site_id,shift_id,business_period_id)` | sessions UNIQUE(id,site_id,shift_id,business_period_id) |
| use `(cash_source_id,site_id)` | sources UNIQUE(id,site_id) |
| use event/reference `(cash_event_id,cash_session_id,site_id,shift_id,business_period_id,purpose)` | events UNIQUE(id,cash_session_id,site_id,shift_id,business_period_id,event_type) |

Mode của session được bảo vệ vật lý bằng **cột thường** `expected_operating_mode VARCHAR(24) ascii/ascii_bin NOT NULL DEFAULT 'STOCK_AND_CASH'`, CHECK luôn bằng STOCK_AND_CASH; không dùng generated column trong hợp đồng này. Payments migration thêm supporting UNIQUE mới trên shifts `(site_id,id,business_period_id,operating_mode)`, rồi FK session `(site_id,shift_id,business_period_id,expected_operating_mode)` vào đúng tuple. Không sửa applied core migration, không dựa vào khả năng FK của generated column chưa thử. State OPEN/COUNTING/CLOSED và quyền actor vẫn phải kiểm dưới khóa, không thể thay bằng FK mode.

Implementation thêm `cash_sessions.opening_event_type` là cột thường VARCHAR(24) ascii/ascii_bin, default/CHECK OPENING; FK header gồm opening_event_id/session/site/shift/period/type vào event. Không cho gắn FUNDING làm event đầu ca. Các cột copy epoch/origin của native account do server ghi, có CHECK/FK đầy đủ; không để NULL bỏ qua kiểm FK và không nhận chúng từ người dùng.

Generic `source_type/source_id/source_leg` tự nó **không phải FK tới chứng từ**. M08 chọn typed nullable links:

- Entry có opening_receivable_id hoặc receivable_adjustment_id, FK thật vào parent cùng account/customer/site; CHECK đúng một nhánh source_type, typed_id=source_id và leg hợp lệ. Không để cả hai NULL cho source M08.
- OPENING event có FK session và CHECK source_type/id bằng session; FUNDING event có typed source_use_id/FK cùng session/site/shift/period và CHECK bằng source_id. Use có event scope FK; opening_event_id của header trỏ đúng event của session. Purpose/event type và tổng nhiều dòng kiểm lại trong typed resolver/reconcile.
- Các FK vòng thêm sau khi đã tạo đủ bảng; POSTING là trạng thái xây liên kết trong một transaction. Module sau thêm typed link cho parent thực của mình và mở rộng CHECK/registry; không đổi uniqueness semantic leg đã chốt.

Sự bằng nhau của confirmed amount/use amount, sum opening uses, đầy đủ hai vế correction, ACTIVE epoch/provenance và quyền hiện tại là các invariant cross-table được kiểm dưới khóa và reconcile; không tuyên bố chúng đã được một FK generic bảo vệ.

## 8. Transaction, permission và core-null policy

Thứ tự chung: CommandRunner claim → calendar nếu thay kỳ/mở ca/cutover → sites tăng dần → period/shifts → cash_sessions → accounts tăng dần → typed sources theo loại/ID → stock resources. Account chưa có được bảo vệ bằng site lock + UNIQUE(customer,site), không dựa vào khóa một hàng chưa tồn tại ở READ COMMITTED. Sửa nhầm khách phải khóa cả hai account trước nguồn.

`Receivables/PostEntry` và `Cash/PostEvent` là internal writer duy nhất, yêu cầu outer transaction; resolver đọc nguồn persisted, so trạng thái/actor/scope/leg set/amount/version đầy đủ. Không có endpoint ghi ledger tùy ý, không gọi CommandRunner lồng. Lỗi1205/1213 rollback toàn command rồi retry có giới hạn; replay thành công kiểm current read ACL trước điều kiện ca/version mới. Request/audit/result cùng commit với nghiệp vụ.

Nhập nợ đầu/cutover/adjustment chỉ admin hoặc quyền quản trị riêng được cấp rõ. Source-confirm/open/fund có quyền site-scoped riêng, không tự cấp cho toàn staff từ quyền bán/thu. Các quyền đã seed như payments.view/receive/correct không mặc nhiên cho phép đặt balance. Resource/export/result lookup chỉ trả account/số dư/chứng cứ ở site current-authorized; proof có site khác không được lộ qua lỗi chi tiết.

Lệnh cấp quỹ mới cần **cả `cash.sessions.fund` và `cash.view`** tại điểm, cùng điều kiện ACTIVE/runtime enabled và ca/quỹ OPEN. Kết quả mở/cấp quỹ có `posted_balance`, nên replay và lookup của đúng chủ lệnh/site luôn cần `cash.view` hiện tại; quyền ghi riêng không thay thế quyền đọc số dư tổng. Lệnh đã commit được tra lại mà không cần giữ quyền ghi, ca OPEN hoặc ACTIVE/runtime enabled mới. Riêng xác nhận nguồn `cash.sources.confirm` chỉ trả nguồn thực nhận của chính người xác nhận, không có aggregate quỹ: replay/lookup giữ quy tắc `cash.view` **hoặc** `cash.sources.confirm` hiện tại, đồng thời vẫn bắt đúng chủ lệnh và scope điểm. Đọc danh sách/chi tiết nguồn hoặc phiên quỹ luôn cần `cash.view`.

Core/full dùng bindings thay thế: core `NullPaymentInformation`, `NullCustomerFinancialInitialization`, `StockOnlyShiftModePolicy`; full đăng ký implementation tiền khi profile phù hợp. Core không khởi tạo model payments, eager-load quan hệ tiền, gọi observer truy vấn payments hoặc Schema::hasTable trên request. Core-only schema tiếp tục phục vụ mọi STOCK_ONLY flow. Khi thiếu settlement snapshot, payment status vẫn UNKNOWN_PRE_CUTOVER kể cả sale sau một cutoff đã đề xuất, không suy từ total hoặc loại khách hiện tại.

Admission B19 phải bảo đảm chỉ writer/web/worker full tương thích hoạt động trên DB đang cutover. Old core writer không được tiếp tục ghi và bỏ qua full-only freeze barrier. Đây là yêu cầu drain/deploy đúng phiên bản/profile, không thêm payment-table query vào core. Không ép site core khác thành cash mode, không đổi mode lịch sử để làm test đi qua.

## 9. Đường triển khai sau G-KHO

| Đường dẫn dự kiến | Trách nhiệm |
|---|---|
| `backend/database/migrations/payments/` | M08, supporting indexes/FKs theo dependency; core không load đường này |
| `backend/app/Modules/Receivables/Actions/` | PostOpeningReceivable, adjustment có nguồn, internal PostEntry |
| `backend/app/Modules/Receivables/Sources/` | Typed proof/registry; exact source legs và completeness |
| `backend/app/Modules/Cash/Actions/`, `Sources/` | Confirmed source, mở/fund session và internal PostEvent/proof |
| `backend/app/Modules/Payments/` | Cutover/provenance/full adapters; không tạo receipt/checkout trước B14 |
| `backend/app/Console/Commands/ReconcileReceivables.php`, `ReconcileCash.php` | Đối chiếu chỉ đọc, snapshot thống nhất, nonzero khi lệch |
| `backend/app/Livewire/OpeningReceivables/`, `CashSessions/` | Chuẩn bị/xem/chốt trong đúng state và quyền; schema full không tự bật tiền |
| `backend/tests/Feature/Payments/Opening/`, `tests/Concurrency/Payments/Opening/` | Business/schema/upgrade và process races thật |

Giữ endpoint mở ca hiện có và server chọn mode; không tạo đường chốt bán tiền riêng hoặc client force_cash_mode. Prepare/freeze/activation metadata được M08 chuẩn bị, nhưng thao tác bật thật và admission runbook hoàn thiện/kiểm tại B19. UI/API và OpenAPI B13 đã triển khai, liên kết kiểm chứng ở bằng chứng tổng hợp; B14 checkout/receipt chưa được suy ra từ các bảng hoặc primitive B13.

## 10. Reconcile hai chiều và đối chiếu projection

Cả hai CLI chạy bằng một ReadSnapshot trên mysql_report cùng actual DB, REPEATABLE READ/consistent read-only snapshot. Không sửa số dư, tạo nguồn còn thiếu hoặc backfill trong reconcile. Core-only trả thông báo module không khả dụng trước mọi payments query.

Receivables kiểm: initialization origin/reference hợp lệ; một opening/account kể cả0; native0 proof đúng epoch; NOT_INITIALIZED không ledger; nguồn POSTED có đúng toàn bộ entry/leg và mọi entry có nguồn hợp lệ; sequence liên tục/balance_before-after; projection=SUM(signed entries). Account native0 chưa trade hợp lệ với sequence0, không bị coi là thiếu OPENING.

Cash kiểm: session đúng shift/site/period/mode; đúng một OPENING event kể cả0; header=event=SUM(OPENING uses); mỗi FUNDING use đúng một event; source use unique/full confirmed amount; sequence liên tục và posted_balance=SUM(events). Nguồn CONFIRMED chưa dùng không phải lỗi; use đã ghi nhưng thiếu event hoặc source/event không đúng hai chiều là lỗi. Chứng từ trạng thái POSTING còn committed, vế dư/thiếu, amount/scope sai hoặc unsupported type đều khiến exit khác0.

Đối chiếu sau B15 phải bổ sung effective-source invariants riêng và giữ original ledger/projection đúng định nghĩa; không lén thay công thức sum M08 khi bắt đầu sửa phiếu.

## 11. Ma trận kiểm chứng bắt buộc

Đây là ma trận kiểm tổng thể, không coi mọi dòng đã đạt. Toàn bộ Payments/PaymentsConcurrency87/623, browser3/75, recoveryM08 và hồi quy core954/12442/full954/12453 đã PASS; B13.K1/K2/D1 đóng theo [bằng chứng tổng hợp](evidence/B13-payments-foundation-20261203.md). Những nhánh lifecycle activation/freeze orchestration thuộc B19 và checkout READY thuộc B14 vẫn kiểm ở bước tương ứng. Sau lượt schema14/110 chỉ thêm PHPDoc kiểu array cho helper migration, không đổi SQL/control flow.

| Nhóm | Kịch bản và oracle |
|---|---|
| CN19/CN28 | Opening1.000.000 và0, READY/version/entry nguyên tử; không đổi sale/order/kg/revenue/cash; unknown bị chặn dù khách đưa đủ tiền |
| Native0 | ACTIVE epoch/native-new/no UNKNOWN hợp lệ tạo READY0 một lần; PREPARING/import/global thiếu site/different epoch không được tự READY |
| Gap cutoff | Khách tạo sau cutoff đề xuất rồi mua STOCK_ONLY không biến thành READY0; manual post khi legacy còn chạy bị chặn; activation dùng basis cũ lỗi reconfirmation |
| CN26 | Upgrade core có nhiều đơn trước/sau ngày cutoff; thiếu snapshot vẫn UNKNOWN; không cộng tổng đơn vào nợ; backfill lặp không thêm entry/đổi READY |
| CN29 | Hai process/key khác nhau, kể cả batch khác, cùng account opening chỉ một success; retry/replay không nhân chứng từ, revoke vẫn chặn kết quả |
| Cash0/nhiều nguồn | OPENING0 có source/use/event sequence1; mở dương nhiều source chỉ một event tổng; balance không cộng header thêm lần nữa |
| Source race | Hai opens/shift; OPENING-vs-FUNDING và FUNDING-vs-FUNDING cùng source với key khác; chỉ một use/event đúng nghĩa |
| Raw FK/CHECK | Sai account/customer/site, session/shift/period/mode, typed source/leg, NULL bypass, source/site; đúng1452 hoặc CHECK error và rollback sạch trên nativeON |
| Source identity B15 | Hai semantic legs cùng entry_type/khác account, rồi correction UUID mới; key đủ dùng ngay M08, duplicate leg không được redirect account |
| Typed writer | Gọi trực tiếp với nguồn lạ/sai amount/actor/state bị từ chối; POSTED source không tái ghi với key mới; reconcile phát hiện cả source thiếu entry lẫn entry mất nguồn |
| Fault/atomicity | Lỗi sau entry/event/projection/use/audit/request-result: rollback toàn bộ, retry cùng key đúng một lần; không để ca cash-mode thiếu quỹ |
| Activation race | Freeze vs legacy writer/OpenShift; activate vs customer create: serialized theo site/calendar, proof epoch/mode không có khoảng hở; ca cũ giữ nguyên |
| Profile | Core thật không có payments tables; exercise CRUD/shift/sale/return/close/report/replay, query listener bắt mọi payments SQL; Core/CoreConcurrency hồi quy cả core/full |
| Reconcile/down | Sai ledger nhưng tổng bù trừ vẫn bị phát hiện theo legs/sequence; lịch sử0 vẫn chặn destructive down; empty down/up đúng dependency |

## 12. Migration, nâng cấp và recovery

Thứ tự: supporting cutover/settings/provenance → accounts → opening/adjustment → receivable entries → cash sources/sessions/uses/events → add FK vòng/supporting mode FK khi parent đủ. Không sửa migration core đã áp dụng. Các CHECK/unique theo state phải có raw tests, không chỉ schema metadata. Global/source linkage và type/collation được ghi trong docs/database.md lúc triển khai thực.

Upgrade từ core có fixture committed phải giữ nguyên core business rows/hash, mode/ca đã chốt, sale/stock/snapshot/cost history. Dữ liệu mới chỉ thuộc payments; settings disabled mặc định, legacy accounts NOT_INITIALIZED. Bổ sung index trên shifts không rewrite historical mode. Core chỉ load core; full load cả hai, repeated migrate/backfill không tạo opening hoặc thu tiền.

Down phải từ chối mọi lịch sử tài chính đã xác nhận, kể cả opening0/native READY0/unused CONFIRMED source/balance hiện tại0. Không drop account hoặc ledger chỉ vì tổng tiền0. Empty down bỏ FK vòng trước parent/index đúng thứ tự và phải dựng lại được, không tháo constraint core ngoài phạm vi payments mới thêm.

MySQL DDL không được coi là rollback transaction nguyên tử. Trước apply thật có SQL/ảnh/keys/source bundle/manifest; khi fault sau CREATE mà migration chưa ghi record, giữ partial schema/evidence và dùng recovery procedure có owner/identity guard trên bản sao riêng. Chứng minh restore baseline canonical rồi forward M08 hoàn chỉnh, old core hashes không đổi, reconcile nợ/quỹ/kho0lệch, FK1/nativeON; không tự migrate:fresh hoặc drop dev để retry. Đổi source/schema thì tạo bundle UUID mới, không sửa READY hoặc bỏ sourceFingerprint guard của backup cũ.

Đây là hợp đồng thiết kế để review trước khi triển khai. Receipt/checkout/sửa thu/F-C/refund/payout/count/handover/native push/app vẫn theo bước được phân công; tài liệu không mở rộng hoặc rút ngắn các cổng nghiệm thu.
