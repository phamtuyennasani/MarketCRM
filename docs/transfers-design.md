# B09 — Điều chuyển, nhận từng đợt và TRANSIT

Trạng thái: **đang triển khai B09 sau snapshot B08**. Migration M07, models/factories và kiểm thử schema đang được tích hợp; action/API/CRM do các nhánh triển khai theo contract dưới đây. Kết quả runtime ghi riêng trong evidence, không coi thiết kế là nghiệm thu. Tài liệu không đánh dấu checklist hoặc mã nghiệm thu đạt. Phạm vi là CRM/backend/API Laravel/MySQL, schema core; chưa tạo Flutter hoặc phụ thuộc payments.

Căn cứ: [plan gốc mục 8, 9, 13.3, 15–17](../PLAN_CRM_FLUTTER.md), [B09/B10](../PLAN_KY_THUAT_CRM_FLUTTER.md), [đặc tả Laravel 4.7](CRM_LARAVEL_IMPLEMENTATION.md), R-003/R-010 và phương án D-004. Bản plan gốc đã cập nhật là nguồn ưu tiên so với API/state đề xuất cũ trong phương án khắc phục.

## 1. Quyết định và ranh giới B10

- B09 có lập/sửa/hủy nháp, xuất theo lô đã xác nhận, nhận nhiều đợt vào SELLABLE/HOLD, báo kiểm xong thiếu/thừa, hao hụt vận chuyển, lịch sử hai đầu và thông báo thật.
- Một vị trí TRANSIT cho mỗi phiếu đã xuất; không có Site/Shift giả, không tạo lô mới. Giữ lot_id, mã lô, fifo_at, nguồn nhập và giá vốn gốc.
- Khóa cả hai Site theo ID tăng dần. Chỉ đầu thực sự thao tác cần ca OPEN: nguồn khi xuất, đích khi nhận/kiểm xong, điểm chịu trách nhiệm khi ghi hao hụt. Không yêu cầu hai đầu cùng ca/kỳ hoặc một tài khoản có quyền ghi cả hai đầu.
- Nguồn được xuất chuyến mới vào TRANSIT khi đích COUNTING. Nhận vào đích phải chờ đích OPEN. COUNTING tại đầu ghi sổ chặn nghiệp vụ thường; không thêm bypass vào PostStockEvent.
- Số cân quan sát tách khỏi lượng được nhận vào sổ. Phần vượt chưa xác minh không vào stock_balances, kể cả HOLD, và không được bán.
- Nhận thiếu chưa phải hao hụt. Phần chưa nhận vẫn ở TRANSIT tới khi nhận bổ sung, ghi hao hụt có căn cứ hoặc xử lý B10.
- RETURN_TO_SOURCE, nhận trả nguồn, đóng phần dư, bù 21/20 kg và xác nhận hai bên thuộc B10. B09 lưu đủ nguồn để nối tiếp, không hiển thị action chưa có.
- Form có thể gợi ý FIFO nhưng người gửi xác nhận lô thực chuyển. Không tự đổi lô sau preview hoặc xuất HOLD chưa giải tỏa.

## 2. Nguồn chuẩn của lượng và trạng thái

Theo từng TransferLine, dưới khóa nguồn:

```text
D = dispatched_qty của dòng gốc đã xuất
R = SUM(accepted_qty của receipt POSTED)
W = SUM(qty của transit waste POSTED)
B = SUM(qty nguồn thực nhận lại), bổ sung từ B10
T = D − R − W − B
P = lượng còn dành cho phiếu trả đang hiệu lực, bổ sung từ B10
F = T − P
```

Luôn D/R/W/B/P >= 0, T >= 0, 0 <= P <= T. Nhận thường và hao hụt chỉ dùng F; nhận trả nguồn B10 dùng phần dành trên chính phiếu. Tổng T cùng lô phải khớp balance tại TRANSIT. B09 cho một dòng mỗi lô trong một phiếu, vẫn kiểm đối chiếu thay vì coi balance là nguồn độc lập.

`TransferLineState` là nơi duy nhất dựng tổng, manifest và fingerprint cho action/query/resolver. B09 chưa có chứng từ trả nguồn nên B=P=0 bên trong service, không nhận counter từ client. Root đã đồng ý giới hạn giai đoạn này. B10 thêm migration M07 tiếp theo và reader của các chứng từ trả thật vào cùng service **trước khi bật API trả**; bắt buộc test receive/waste/return cùng tranh phần dành. Không dùng Schema::hasTable để lặng lẽ bỏ kiểm tra.

Chứng từ POSTED giữ nguyên dispatched/accepted/qty. Nếu header có cache tổng, cập nhật trong cùng transaction và kiểm lại từ nguồn; cap dùng nguồn, không dùng cache. Gộp cap của mọi allocation theo original line trước phép cộng, tránh tràn Quantity bởi các số riêng hợp lệ.

| Trạng thái Transfer | Điều kiện |
|---|---|
| DRAFT | Chưa xuất, không giữ tồn; sửa theo version hoặc hủy |
| CANCELLED | Chỉ từ DRAFT, không event xuất; trạng thái cuối của nháp |
| POSTING | Nội bộ transaction dispatch; đủ nguồn xuất trước resolver, không trả thành công ra API |
| IN_TRANSIT | Đã xuất, chưa nhận/xử lý, còn TRANSIT |
| PARTIALLY_RECEIVED | Có nhận hợp lệ, còn đang giao và chưa có chênh lệch cần xử lý |
| DISCREPANCY | Có thiếu/thừa/quan sát chưa xác minh; có thể còn hoặc hết TRANSIT |
| COMPLETED | TRANSIT=0, không còn lượng dành và không còn chênh lệch/quan sát mở |

Không suy COMPLETED chỉ từ received_total=dispatched_total. Receipt/waste có POSTING nội bộ để chứng minh nguồn trước ledger, rồi POSTED trước commit; API không công bố POSTING thành công. `inspection_completed` là xác nhận của đích, không suy từ kg hoặc thời gian. Receipt bổ sung sau báo thiếu giảm unresolved SHORT tương ứng bằng link trong cùng transaction, giữ declaration gốc.

## 3. Schema M07 và model contract

Tạo migration core mới sau B08, **không sửa DDL M03 đã áp dụng**. Giữ UUID ASCII/binary, DECIMAL(18,3), UTC DATETIME(6), version unsigned>=1, restrict delete/update, CHECK và composite FK như repo. Không dùng float.

### 3.1 Bảng nghiệp vụ B09

| Model/bảng | Trường và ràng buộc chính |
|---|---|
| Transfer / transfers | id/code unique; source_site_id/destination_site_id khác nhau; status/version; created_by/notes; dispatched_by/at, dispatch_shift_id/period nullable trước xuất, immutable dispatched_version; cancelled_by/at/reason; unique identity `(id,source_site_id,destination_site_id)` |
| TransferLine / transfer_lines | transfer_id/line_no unique; lot_id/product_id composite FK; planned_qty>0; dispatched_qty nullable trước xuất, >0 sau xuất; unique `(transfer_id,lot_id)`; unique identity `(transfer_id,id,lot_id,product_id)` |
| TransferReceipt / transfer_receipts | code unique; transfer_id/destination_site_id; receiver/posted actor/time; destination shift/period; status/version1; stable receipt_ref cho một lần cân; unique `(transfer_id,receipt_ref)`; inspection_completed; notes/source_fingerprint; total_declared_qty/total_accepted_qty/total_excess_qty |
| TransferReceiptLine / transfer_receipt_lines | receipt_id/transfer_id/original transfer_line_id/lot/product; line_no unique; **một dòng mỗi original line mỗi lần cân**; declared_qty>0; accepted_qty>=0; excess_qty>=0; CHECK declared=accepted+excess; original composite FK; observed_location/reason bắt buộc nếu excess>0 |
| TransferReceiptAllocation / transfer_receipt_allocations | receipt_line_id/line_no; condition SELLABLE/HOLD; qty>0; unique `(receipt_line_id,condition)`; sum qty=accepted_qty dưới khóa; chỉ allocation được ghi vào tồn đích |
| TransferInspection / transfer_inspections | id/code/transfer/destination shift/period/actor/time; source_fingerprint và manifest; version1; notes; chứng từ immutable báo đã kiểm xong, có thể không có receipt |
| TransferInspectionLine / transfer_inspection_lines | inspection_id/original transfer_line_id; T/free và tổng nhận tại mốc; short_qty và phần đã được discrepancy đại diện; source manifest/version; unique `(inspection_id,transfer_line_id)` |
| TransferDiscrepancy / transfer_discrepancies | transfer/line/lot/product; type SHORT/EXCESS; originating receipt_line_id hoặc inspection_line_id; declared_qty ban đầu>0; unresolved_qty trong[0,declared]; OPEN/RESOLVED; destination_site_id; observed_location bắt buộc cho EXCESS; lý do/actor/shift/period/time/version |
| TransferDiscrepancyLink / transfer_discrepancy_links | discrepancy_id, typed persisted source document/line, qty>0; unique nguồn xử lý; B09 có RECEIVE_ADDITIONAL/TRANSIT_WASTE, B10 mở loại có resolver thật; không nhận arbitrary type/id từ client |
| TransferTransitWaste / transfer_transit_wastes | code unique; transfer/line/lot/product; responsibility_site_id là một trong hai đầu; responsibility_shift_id/period; qty>0; active WASTE reason; source_fingerprint; actor/time/status/version1; discrepancy_id SHORT cùng dòng; notes |

Nếu một đợt cân chia SELLABLE/HOLD, declared_qty chỉ lưu một lần ở receipt_line, hai allocation con cộng bằng accepted_qty. Không lặp số cân trên hai condition. Receipt excess-only có accepted=0 và không có allocation/event; inspection 0 kg dùng chứng từ inspection riêng, không tạo receipt giả0kg.

Inspection là **cấp toàn Transfer**: khóa/đọc tất cả lines và manifest receipt/waste/discrepancy trước khi xác nhận, tạo inspection_lines đầy đủ. Nếu receipt cuối có inspection_completed=true, tạo inspection thật cùng transaction. Nếu nhận19 rồi báo kiểm xong mà không nhận thêm, standalone inspection tạo SHORT1 và không event kho.

Không tạo nhiều SHORT đại diện cùng phần thiếu. Inspection mới kiểm các declaration chưa giải: chỉ tạo phần tăng chưa được đại diện, hoặc trả lỗi yêu cầu xem lại. SHORT không tự giảm TRANSIT. Nhận bổ sung/waste giảm unresolved qua links đã chứng minh; tổng xử lý không vượt declared. Các tổng liên bảng được bảo vệ bằng locks/state/proof, không tuyên bố CHECK đơn giản đủ kiểm.

### 3.2 stock_locations và stock_movements

Hiện M03 chỉ cho SITE, site_id NOT NULL và movement FK `(site_id,location_id)`. M07 phải mở đầy đủ:

**stock_locations**

- site_id nullable; thêm transfer_id nullable FK transfers, unique transfer_id.
- CHECK `(type=SITE AND site_id IS NOT NULL AND transfer_id IS NULL) OR (type=TRANSIT AND site_id IS NULL AND transfer_id IS NOT NULL)`.
- Giữ unique site_id và `(site_id,id)` cho bảng SITE hiện có; thêm unique `(id,type)`.
- Tạo TRANSIT khi dispatch trong transaction, sau khóa hai Site; không tạo Site/Shift giả.

**stock_movements**

- Giữ site_id/shift_id/business_period_id là **điểm chịu trách nhiệm của phát sinh**. Dispatch: cả SITE−/TRANSIT+ mang ca nguồn. Receipt: cả TRANSIT−/SITE+ mang ca đích. Waste: ca responsibility_site đã lưu trên nguồn.
- Thêm location_type default SITE/backfill; FK `(location_id,location_type)` → stock_locations `(id,type)`, CHECK SITE/TRANSIT.
- Thay FK cũ bằng generated `site_location_id=IF(location_type=SITE,location_id,NULL)` và FK `(site_id,site_location_id)` → stock_locations `(site_id,id)`. SITE vẫn không thể gắn sai điểm; TRANSIT không bị ép thuộc điểm nào.
- PostStockEvent đọc location đã khóa để ghi location_type, không nhận lựa chọn từ caller/API. Resolver chứng minh TRANSIT thuộc đúng phiếu và đúng điểm/ca trách nhiệm.
- Giữ FK `(site_id,shift_id,business_period_id)` và quy tắc OPENING. Không làm shift nullable cho TRANSIT thường. Giữ ledger index location/lot/condition; thêm index phục vụ type/site/shift khi cần.

Root đã đồng ý phương án này. Không chỉ xóa FK cũ rồi nới kiểm tra trong PHP.

**Down:** kiểm guard trước mọi mutation. Có movement TRANSIT hoặc Transfer/receipt/waste đã ghi sổ thì từ chối rollback, kể cả balance đã về0; hướng dẫn restore/forward migration. Không xóa lịch sử để ép lại SITE. Down chỉ được khi bảng mới chưa có nghiệp vụ cần giữ và không có TRANSIT balance/history; kiểm down→up giữ nguyên dữ liệu SITE cũ.

## 4. Interfaces, quyền, khóa và nguồn ledger

### 4.1 Interfaces để chia việc

```php
CreateTransfer::handle(User $actor, string $key, array $input): array
UpdateTransfer::handle(User $actor, string $transferId, string $key, array $input): array
CancelTransfer::handle(User $actor, string $transferId, string $key, array $input): array
PreviewTransferDispatch::handle(User $actor, string $transferId, array $input): array
DispatchTransfer::handle(User $actor, string $transferId, string $key, array $input): array
PreviewTransferReceipt::handle(User $actor, string $transferId, array $input): array
ReceiveTransfer::handle(User $actor, string $transferId, string $key, array $input): array
CompleteTransferInspection::handle(User $actor, string $transferId, string $key, array $input): array
PreviewTransitWaste::handle(User $actor, string $transferId, array $input): array
RecordTransitWaste::handle(User $actor, string $transferId, string $key, array $input): array
TransferLineState::read(Transfer $transfer, bool $lock = false, ?string $excludeSourceId = null): array
```

State trả source_fingerprint, line states D/R/W/B/T/P/F, original labels, current discrepancy manifest, receipt/waste IDs+versions, TRANSIT identity/balances. Không dùng time/UUID làm high-water mark. Source proof có thể loại chính nguồn POSTING đang kiểm để tính trạng thái trước ghi.

### 4.2 Thứ tự khóa

```text
CommandRunner claim
→ hai Site theo ID tăng dần
→ Shift đầu đang thao tác, theo ID nếu nhiều ca
→ Transfer → TransferLine theo ID
→ nguồn con Receipt/Inspection/Discrepancy/Resolution theo loại/ID
→ Reason/attachment nếu có
→ StockLocation theo ID → Lot theo ID → Balance theo location/lot/condition
→ docs/ledger/audit/outbox/result, COMMIT
```

Không gọi StockMutationLocks::scope cho một Site rồi lấy Site còn lại; hai chuyến ngược chiều có thể đảo thứ tự. Tạo TransferLocks lấy đủ Site trước rồi kiểm lại source, ca, quyền, tồn. Không lấy Calendar lock sau Site. BeginStockCount và các writer cùng Site serialization; PostStockEvent lấy lại các khóa đã giữ theo cùng thứ tự. Preview/query dùng ReadSnapshot riêng, không locking read trong report transaction.

| Action | Quyền và đầu ca |
|---|---|
| Create/Update/Cancel | transfers.view + transfers.create tại nguồn; chưa cần ca cho nháp; sửa/hủy cần version |
| Dispatch | transfers.view + transfers.create + stock.view tại nguồn, expected_shift_id nguồn OPEN, mode STOCK_ONLY hoặc STOCK_AND_CASH; source READY; đích active, không bắt đích OPEN |
| Receive/Inspection | transfers.view + transfers.receive tại đích, expected_shift_id đích OPEN, mode STOCK_ONLY hoặc STOCK_AND_CASH; nguồn có thể CLOSED/COUNTING |
| Transit waste | transfers.view + transfers.reconcile + wastage.create tại responsibility_site là một trong hai đầu, expected_shift_id tại đó OPEN, mode STOCK_ONLY hoặc STOCK_AND_CASH; SHORT cùng dòng, reason/căn cứ |

Không role bypass. Manager vẫn cần assignment ở đầu thao tác. Actor chỉ có quyền nhận tại nguồn không được xác nhận đích. Đọc lịch sử cho actor có transfers.view tại ít nhất một đầu được phân công; không yêu cầu cả hai. Resource không mở stock/customer/supplier/cost đầu kia; giá vốn mặc định không trả. Điểm inactive vẫn cho đọc lịch sử theo current ACL; ghi mới kiểm trạng thái theo đầu cần thao tác.

Destination catalog riêng theo quyền create tại nguồn: allowlist id/code/name của Site active khác nguồn, không đòi actor được assigned đích. Không dùng Access::sites chỉ trả Site đã assigned khiến tài khoản nguồn không chọn được đích; không trả stock/ca/giá vốn từ catalog này.

B19 mở rộng admission đúng hai chế độ ca: `STOCK_ONLY` và `STOCK_AND_CASH`. Hai đầu được khác chế độ; chỉ đầu thao tác phải OPEN như bảng trên. Đây là nghiệp vụ số lượng kho, không tạo cash event, receipt thanh toán hoặc receivable entry; core không thêm phụ thuộc hoặc query bảng tiền. COUNTING/CLOSED, ACL sau wait, version, cap và typed source proof giữ nguyên. Xem [bằng chứng B19](evidence/B19-transfer-modes-20261203.md).

### 4.3 Stock source contracts

| Event / source | Proof và movements |
|---|---|
| TRANSFER_DISPATCH / TRANSFER | Transfer dispatched/POSTING đúng actor/version và origin lines; SITE nguồn SELLABLE−q, TRANSIT phiếu SELLABLE+q, tổng từng lô0 |
| TRANSFER_RECEIPT / TRANSFER_RECEIPT | Receipt POSTING đúng actor/đích/ca/origin/cap; TRANSIT SELLABLE−accepted, SITE đích condition+allocation; tổng từng lô0 |
| TRANSIT_WASTE / TRANSFER_TRANSIT_WASTE | Waste đúng SHORT/reason/ca/actor/điểm trách nhiệm, qty<=free trước nguồn; chỉ TRANSIT−q, không trừ SITE thêm |

Resolver siteIds lấy cả hai Site từ nguồn persisted, recheck scope dưới khóa. So bộ dòng chính xác location/lot/condition/qty/shift/period, không chỉ so tổng. PostStockEvent cho TRANSIT chỉ với typed source allowlist đã chứng minh; ordinary source không dùng được TRANSIT. Không có bool allow_transit hoặc bypass COUNTING từ caller.

Unique event/type/source hiện có chặn một nguồn ghi hai lần. Các nguồn POSTING phải được đối chiếu trạng thái trước chính nguồn đó; không tính nó vào consumed rồi cap hai lần. Lỗi phải thoát outer transaction, rollback claim/docs/ledger/audit/outbox/result. CommandRunner retry toàn bộ; StockEvent không retry nested transaction. Fault sau dòng/event đầu hoặc trước outbox phải rollback sạch và cùng key retry đúng một bộ.

## 5. DTO nhận, thiếu/thừa và kiểm kê EXCESS

### 5.1 DTO chốt theo một lần cân

```text
receipt_ref: stable UUID cho một lần cân
expected_shift_id: ca đích
version, source_fingerprint
lines: [
  { transfer_line_id, declared_qty:string,
    allocations:[{condition:SELLABLE|HOLD, qty:string}],
    observed_location?:string, reason?:string }
]
inspection_completed:boolean, notes?:string
preview_token khi POST
```

Mỗi original line chỉ một lần trong lines; tối đa hai allocations, mỗi condition một lần. accepted=sum allocations, excess=declared−accepted. Server kiểm accepted<=declared và accepted<=F, tính lại dưới khóa. excess>0 bắt buộc observed_location/lý do và hiển thị riêng. Không nhận lot/ca nguồn/period/actor/movement IDs/accepted counters từ client.

UI preview có thể gợi ý min(free,declared), nhưng người dùng xác nhận lượng và condition; không tự cắt số cân hoặc tự ghi nhận lượng mới khi nguồn thay đổi. Phần declared mà chưa chấp nhận vẫn EXCESS chờ xác minh. Excess-only không có stock event. Decimal/scale/float/unknown field lỗi422; cap/source/ca/version thay đổi lỗi409, giữ nội dung để xem lại.

Ví dụ: gửi20, nhận12 rồi8 → hai receipt/ref/event, T20→8→0. Gửi20, nhận19+kiểm xong → SITE19/TRANSIT1/SHORT1. Khai21, accepted20 → SITE20/EXCESS1/T0, vẫn DISCREPANCY. Không cộngEXCESS vào HOLD hoặc bán được1 trước xác minh.

### 5.2 Count khi còn quan sát chưa xác minh

Phải làm cùng B09. Chỉ lưu discrepancy rồi cho stock20/cân21 tạo adjustment+1 sẽ tạo tồn chưa có nguồn và bù trùng khi B10 xử lý.

- BeginStockCount trong Site lock chụp pending EXCESS tại đích: IDs/version/reported lot/observed_location/unresolved_qty. Lưu riêng trong cutoff_totals.transfer_observations, không cộng book_qty hoặc stock_balances.
- EXCESS chưa có condition stock chính thức. **Không tự gán observation vào HOLD/SELLABLE.** Màn kiểm kê có khối hàng quan sát tại khu giữ riêng, bên cạnh dòng đếm stock theo lot/condition.
- Với lot có EXCESS, bổ sung số cân vật lý tổng theo lot gồm các condition đã ghi sổ và quan sát tách riêng. Server kiểm `physical_total_qty = SUM(actual_qty SELLABLE/HOLD) + frozen_observation_qty`. Client không được tự giảm/0 observation để tăng actual stock.
- Lưu số cân tổng, manifest observation và xác nhận đã tách riêng vào hồ sơ kiểm kê (bảng stock_count_physical_lots theo count/lot, có composite count/site FK và fingerprint). StockCountLine.actual_qty tiếp tục là lượng đã ghi sổ theo condition, không đổi nghĩa cho count cũ.
- Fingerprint Submit/Approve/Close bao gồm physical totals/observation manifest. Có EXCESS mà thiếu số cân tổng/xác nhận nhận diện thì giữ DRAFT, không approve. Source observation thay đổi sau Begin phải bị phát hiện; không tạo adjustment từ dữ liệu đó.
- Writer tạo/resolve observation dùng cùng Site lock và không thay observation tại đích COUNTING. Close copy nguyên dữ liệu; biên bản cũ không tính lại sau B10.
- Test book20+observed1, physical21 và actual stock20 → adjustment0, EXCESS1 ngoài kho. Nếu client gửi actual21 với physical21 thì từ chối vì tổng22; không giảm observation để vượt. Sau B10 nhận bổ sung1 và EXCESS0, book21 không tăng lần hai.

## 6. API, CRM và replay

Đường dưới /api/v1, chỉ tính route thật đã code vào OpenAPI coverage:

| Route | Action |
|---|---|
| GET /transfers, GET /transfers/{transfer} | List/show theo một đầu có quyền, pagination/filter |
| GET /transfers/create-options?source_site_id=... | Source-authorized destination catalog và dữ liệu form allowlist |
| POST /transfers | Create DRAFT |
| PATCH /transfers/{transfer} | Update DRAFT + version |
| POST /transfers/{transfer}/cancel | Cancel DRAFT + reason/version |
| POST /transfers/{transfer}/dispatch/preview, POST /dispatch | Preview/Dispatch |
| POST /transfers/{transfer}/receipts/preview, POST /receipts | Preview/Receive; optional inspection cùng transaction |
| POST /transfers/{transfer}/inspections | Complete inspection, không receipt0kg |
| POST /transfers/{transfer}/transit-wastes/preview, POST /transit-wastes | Preview/RecordTransitWaste |
| GET /transfer-discrepancies, GET /{discrepancy} | Declaration/remaining/observed/source links, chưa có action B10 |

Preview Crypt/Clock TTL300 theo quy ước hiện có, gắn actor/transfer/kind/normalized input/source fingerprint/allocation/current shift version. Post kiểm lại sau replay và đầy đủ locks. Current source/ca thay đổi trả409; không tự sửa allocation rồi chốt.

Operation riêng: transfers.create/update/cancel/dispatch, transfers.receipt.post, transfers.inspection.complete, transfers.transit-waste.post; đồng bộ trước code. Mọi operation có RequestResultLookup typed source/projection/current ACL. Replay trả kết quả lần ghi trước token hết hạn/ca đóng/mất quyền ghi, vẫn cần quyền XEM hiện tại. Không lộ payload/private notes khi lookup.

receipt_ref là khóa lần cân bổ sung, độc lập request_key. Khác key nhưng cùng ref không được tăng kho lần hai: trả409 TRANSFER_RECEIPT_REF_CONFLICT với reference an toàn sau current ACL; client tra chứng từ cũ. Không tự replay nội dung khác. Khác key/ref vẫn chịu cùng cap/locks.

CRM có list/create/show, dispatch, receive, inspection, transit-waste và discrepancy list/show. Hiển thị kg xuất/đã nhận/condition/TRANSIT/dành/free/quan sát/unresolved, ca/kỳ hai đầu và người cần thao tác. Không gọi TRANSIT là tồn tại đích. Nhập kg tịnh, không có gross/tare. Nháp sửa/hủy; phiếu đã xuất không có nút hủy hoàn kho.

Fresh post kiểm selected site/ca của đầu thao tác. Pending giữ frozen payload/key/source; retry/lookup dùng cùng key kể cả UI đã chọn điểm khác nếu current ACL vẫn cho phép. Kết quả chưa xác định không tạo key mới. Validation/loading/empty/errors/pagination và desktop/tablet theo shell hiện có. Không tạo UI trả nguồn/resolve giả ở B09.

## 7. Các query/cutoff bị ảnh hưởng

Movement.site_id ở TRANSIT là trách nhiệm, không phải nơi tồn. Nếu group chỉ site_id, dispatch−20/+20 sẽ triệt tiêu và báo nguồn không giảm.

| File/query hiện có | Thay đổi bắt buộc |
|---|---|
| InventoryQuery::ledgerBuilder/movements/historical balanceBuilder | Filter location_type SITE cho sổ tại điểm. Ledger TRANSIT riêng theo transfer ACL |
| InventoryQuery::balanceBuilder current/lot history/balances | SITE rõ ràng; lịch sử chỉ TRANSIT không mở stock lot ngoài quyền |
| InventoryQuery::market current/as_of | Group SITE thành điểm; TRANSIT thành tổng riêng theo product/condition, không render site_id=null thành điểm giả. Tổng hệ thống=SITE+TRANSIT; quan sát EXCESS riêng, không cộng. Giữ projection không lot/NCC/cost |
| StockCountBook::capture activityLotIds/movements | SITE cho tập dòng đếm và nhập/xuất tại điểm. Không đưa TRANSIT vào dòng đếm; recorded_waste_qty SITE không gộp TRANSIT_WASTE |
| StockCountBook source_manifest/cutoff_totals | Tách stock SITE với trách nhiệm TRANSIT; thêm transfer totals/observations theo IDs thực, không high-water timestamp |
| Save/Submit/Approve/Close/Fingerprint/assertCurrent | Physical totals/observation contract mục5.2, old snapshots giữ nguyên |
| StockOperationCatalog/StockMutationLocks::stock/SaleAllocation | Giữ SITE/SELLABLE; không tự thấy TRANSIT trong khả dụng bán/xuất |
| StockLocation/Movement models/factories/PostStockEvent | Nullable site, type server-derived, typed proof; factory SITE cũ vẫn hợp lệ, TRANSIT không fake Site |
| ReconcileInventory | Giữ group(location_id,lot_id,condition) **bao gồm TRANSIT**, không thêm SITE filter. Bổ sung allocation reconciliation D−R−W−B==balance khi cần; chỉ đọc |
| CloseReportQuery/resources/Blade/B11 report/CSV | Typed transfer totals/observations allowlist; legacy-key fallback, không tính lại biên bản đã đóng; costs theo quyền riêng |

AC37 đọc một ReadSnapshot: nguồn20 → xuất SITE0/TRANSIT20 → nhận12 SITEđích12/TRANSIT8 → nhận8 SITEđích20/TRANSIT0; tổng20 tại mỗi mốc. Hao1 thì tổng19 cùngwaste1 giải thích. Không ghép nhiều HTTP requests khác snapshot để chứng minh báo cáo atomic.

## 8. Producer/outbox/thông báo

Có producer thật transfer.dispatched, transfer.received, transfer.discrepancy trong cùng transaction docs/ledger/audit/result. Event key theo transition bất biến: transferID+dispatched_version, receiptID+version1, discrepancyID+declaration_version. Không dùng current Transfer.version để sản xuất lại lịch sử thành key khác. Snapshot recipient IDs từ server; gọi lại producer giữ recipients gốc.

- Xuất: người có transfers.receive/view/notifications.view tại đích; quản lý đúng quyền/assignment theo việc cần xử lý.
- Nhận: người đúng quyền nguồn cần biết kết quả và quản lý hai đầu. Event kết quả có thể deliverable nhưng không actionable.
- Lệch: transfers.reconcile/view/notifications.view tại hai đầu; unresolved>0 là việc cần tiếp tục. Không tạo event từ query.
- Resolver typed persisted source, canonical Site IDs hai đầu/version/status; current canView khi inbox/describe/push/deeplink. Thu hồi quyền/assignment có hiệu lực ngay.
- Push plain text chung, internal route allowlist; không kg/NCC/cost/notes/ảnh/arbitrary URL. Tôn trọng preferences/TTL86400/device engine. Inbox history không mất khi push TTL hết.
- Fake gateway kiểm replay/recovery/ACL/outbox rollback, không tuyên bố FCM/APNs/native iPad đạt.

## 9. Thứ tự code và bằng chứng yêu cầu

1. Snapshot B08 trước app/schema B09. Chốt tênfield/source/operation và schema physical totals/observation.
2. M07 + models/factories + Schema/Down tests core/full; StockLocation/Movement/PostStockEvent có typed proof, giữ composite SITE guard.
3. State/math/locks/fingerprint/preview; cap trước cộng, scale/float/max/duplicate/mixed condition. Draft CRUD/dispatch; actual source−/TRANSIT+, rollback/replay, đích COUNTING vẫn xuất được.
4. Receipt/inspection/discrepancy/waste + nguồn/lookup. Mỗi bước reconciliation location và allocation, giữ FIFO; 12+8/19thiếu/21thừa/HOLD/responsibility site/không trừ bì.
5. Count observation cùng query/report filters, test20book+1observed/cân21 không phantom; old snapshots không bị viết lại.
6. API/resource/CRM/OpenAPI/outbox/current ACL/pending, không query payments. Chạy lại module cũ bị ảnh hưởng, không lặp toàn suite khi không có lý do mới; full gates theo plan B12/B19.
7. Concurrency2 process thật, Site wait qua PROCESSLIST, PID/connection riêng, source reread sau khóa, loser không claim/audit/outbox/ledger. Không sleep giả thứ tự.
8. Native Dusk CRM hai đầu/nhận nhiều đợt/thừa/hao/pending, desktop/tablet. Không JS input fallback/thay model; giữ K2 mở nếu harness còn lỗi, ghi bằng chứng thật.
9. Evidence/checklist/AC/progress theo profile/lệnh/artifact thực; dev migrate không seed giao dịch; dev reconcile; snapshot B09 trước B10. G-KHO/G-CRM chờ đủ đầu vào B10–B12/B19.

| AC/rủi ro | Kiểm chứng bắt buộc |
|---|---|
| AC20 | Dispatch20: nguồn−20/TRANSIT+20/đích0; event atomic; samekey replay |
| AC21 | Receive20: TRANSIT0/đích20, same lot, đúng quyền/ca đích |
| AC22 | Receive19+inspection: đích19/T1/SHORT1, chưa completed, không tự waste |
| AC23 | Refs12+8, replay từng lần, cap phần cuối và hai writer tranh lượng |
| AC24 | Declared21/accepted20/EXCESS1; không bán được1; count không tăng trùng |
| AC26 | SHORT1→waste1, đúng responsibility permission/shift; chỉ TRANSIT−1; retry/rollback |
| AC27 | Chuyển lot cũ rồi bán tại đích theo fifo_at gốc |
| AC28 | Ca/kỳ nguồn cũ đóng, đích ca/kỳ khác mở; mỗi đầu đúng nguồn kỳ |
| AC37 | Cùng snapshot SITE+TRANSIT bảo toàn ở mọi mốc, EXCESS không cộng |
| AC13 | PostSale↔DispatchTransfer thật cùng SELLABLE/lot, hai thứ tự, không âm/overallocate |
| AC59 chuyển | 12.350kg xuyên DTO/line/ledger/balance/receipt; không gross/tare/trừ bì thêm |
| R-003/B10 | Chưa đóng rủi ro trả nguồn ở B09. B10 thêm reservation/reader/source/test AC25/63/64 trước bật API |
| R-010 | Hai người vận hành thấy đủ nguồn/đích/đã nhận/free/observed/unresolved/việc cần làm, current ACL và notify đúng đầu |

Concurrency tối thiểu: Sale↔Dispatch hai chiều; haiDispatch tranh nguồn; haiReceipt tranh phần cuối; Receipt↔Waste hai chiều; Dispatch↔Begin nguồn hai chiều; Receive↔Begin đích hai chiều; haiTransfer ngược chiều không đảo Site locks; Waste↔Begin tại điểm trách nhiệm; samekey dispatch/receipt đợi/replay; kháckey cùngreceipt_ref không trùng cân. B10 thêm return/reservation/resolution races, không tính chưa chạy là đạt.

## 10. Contract đã chốt khi chia code

- Root đã chốt receipt_line + allocations và DTO mục5.1 để các nhánh dùng chung, tránh cân lặp khi chia condition; inspection cấp toàn phiếu có inspection_lines.
- Root đã chốt physical totals/observations ở bảng stock_count_physical_lots `(stock_count_id,lot_id)` unique, site_id có composite FK tới count, physical_qty nullable khi chưa cân, excluded_qty, observation_manifest và separation_confirmed boolean; fingerprint chứa toàn bộ. Không gán EXCESS vào condition stock ngẫu nhiên. Bảng/core DTO/UI/tests phải làm cùng B09.
- Responsibility_site_id bắt buộc một trong hai đầu, actor có reconcile+wastage tại đó; source immutable. Không đổi scope để né COUNTING.
- Root đã đồng ý location_type/FK/server-derived và reserved0 nội bộ B09→reader B10. Schema/engine/query/count phải triển khai cùng nhau, không chỉ nới một CHECK.
- Kết quả test đang chạy chưa được dùng để đánh dấu AC trong tài liệu này. Chốt các tên/field trên trước code và lưu thay đổi contract, không tuyên bố thiết kế là test đã đạt.

### 10.1 Source schema hiện tại

Migration: `backend/database/migrations/core/2026_12_02_170000_create_transfer_tables.php`. Models/factories của 10 loại Transfer và StockCountPhysicalLot đã được tạo; relation nguồn dùng `transfer`, `transferLine`, `receipt`, `receiptLine`, `inspection`, `inspectionLine`. Transfer có `sourceSite`, `destinationSite`, `dispatchShift`, `dispatchPeriod`, `creator`, `dispatcher`, `lines`, `receipts`, `inspections`, `discrepancies`, `transitWastes`.

Các tên field cuối: Receipt/Inspection dùng `site_id` là đích, `shift_id`, `business_period_id`; Transfer dùng `dispatch_shift_id`, `dispatch_business_period_id`; Waste dùng `responsibility_site_id`, `shift_id`, `business_period_id`. Discrepancy dùng `destination_site_id`, `transfer_receipt_line_id` hoặc `transfer_inspection_line_id` loại trừ nhau. Request version theo quy ước hiện có là `version`, không tạo tên `expected_transfer_version` riêng. Không có cache inspection_completed_by/at trên Transfer; trạng thái xác nhận lấy từ inspection POSTED.

`stock_count_physical_lots` có `stock_count_id`, `site_id`, `lot_id`, `excluded_qty`, `observation_manifest`, `physical_qty` nullable, `separation_confirmed`. Snapshot thêm `shift_close_snapshots.physical_lots` JSON nullable để legacy giữ NULL; Close copy các bản ghi vật lý vào field này, không sửa cutoff đã frozen.

Schema/Down có kiểm chứng riêng ở `backend/tests/Feature/Core/Transfers/SchemaTest.php` và `DownMigrationTest.php`. Tại thời điểm tích hợp schema, 8 schema +3 down tests đã pass11/476 trên mỗi profile core/full; kết quả chỉ chứng minh ràng buộc/rollback schema, chưa chứng minh action/UI/concurrency hoặc toàn B09.
