# B09 — Hợp đồng API và giao diện điều chuyển

Trạng thái: **đã nối source B09; các kịch bản API/UI/notifications core đã có lượt PASS, full/Dusk chưa chạy**. Tài liệu này bổ sung [thiết kế nguồn, schema và khóa](transfers-design.md), [plan gốc mục8](../PLAN_CRM_FLUTTER.md) và [đặc tả Laravel4.7](CRM_LARAVEL_IMPLEMENTATION.md). API/CRM/notifications đã có implementation; nghiệm thu chỉ lấy từ artifact thực chạy, không suy từ thiết kế này. Đường dẫn và field cụ thể theo routes, DTO và OpenAPI hiện hành.

## 1. Đọc dữ liệu và giới hạn hai đầu

Mọi query/resource kiểm current `transfers.view` và assignment ở ít nhất một đầu của đúng phiếu. Không yêu cầu một nhân viên có quyền ở cả nguồn và đích. Tài khoản chỉ ở nguồn không được nhận thay đích; tài khoản chỉ ở đích không được xuất thay nguồn. Điểm inactive vẫn đọc được lịch sử theo current ACL, còn writer kiểm điều kiện vận hành ở đầu thực sự thao tác.

List bắt buộc `site_id` thuộc phạm vi xem của actor; `direction=OUTGOING|INCOMING|ALL` chỉ áp dụng trong điểm đó. Bộ lọc counterpart/status/product/lot/date/search không được mở rộng sang phiếu ngoài phạm vi. Không lấy tất cả phiếu rồi lọc ở trình duyệt. Search escape `%`, `_` và escape character như query hiện có; ngày UTC API và giờ nhập CRM theo `Asia/Ho_Chi_Minh`; invalid date giữ nội dung và báo lỗi.

Counterpart chỉ trả `id/code/name` cần để hiểu chứng từ. Quyền xem điều chuyển không mở số dư riêng, sổ kho khác, chi tiết mua, giá vốn, nhà cung cấp, khách hoặc ảnh của đầu kia. Link tới lot/stock/shift report chỉ xuất hiện nếu actor có quyền riêng tại đầu tương ứng; việc bỏ link không thay authorization của URL đích. Resource chỉ dùng allowlist; không trả raw model/loaded relations/source manifest/private path hoặc cost fields.

**Danh sách điểm nhận cho nguồn lập phiếu:** `GET /api/v1/transfer-options?site_id={source}` xác thực `transfers.view` + `transfers.create` + `stock.view` tại nguồn, trả `source_site`, `destinations` chỉ `id/code/name` và `lots` SELLABLE dương tại nguồn. Query chỉ nhận `site_id`. Không dùng `Access::sites()` để yêu cầu actor assigned đích, vì người lập chỉ cần quyền nguồn. Đích chưa có ca mở vẫn có thể nhận hàng vào TRANSIT; UI ghi rằng nhận vào kho đích cần ca hợp lệ sau đó. Dispatch không chọn đích inactive; không tự thay đích khi điểm bị khóa sau xuất.

**Ca hiển thị:** nguồn/đích lưu snapshot label của ca đã xuất/đã nhận trên chứng từ. Chỉ current shift của đầu actor được phép thao tác được dùng để mở form; không yêu cầu hai đầu cùng kỳ hoặc cùng OPEN. Selected site trên shell phải đúng đầu của lệnh mới. Trong khi pending, retry/lookup luôn dùng scope đã đóng băng của lệnh cũ.

## 2. Các màn và quyền

| Màn / component dự kiến | Nội dung và nút | Điều kiện |
|---|---|---|
| `/crm/transfers` · `Transfers/Index` | Lọc chuyển đi/đến, trạng thái, điểm đối tác, sản phẩm/lô/ngày; mã, nguồn→đích, ca xuất, kg xuất/nhận/TRANSIT/quan sát, người cần xử lý; phân trang | `transfers.view` tại selected site; không lấy tổng ngoài scope |
| `/crm/transfers/create`, `/{transfer}/edit` · `Transfers/Form` | Điểm gửi cố định từ selected site, chọn đích, ghi chú, sản phẩm/lô/kg dự kiến; gợi ý FIFO nhưng người gửi chọn lô thực; Lưu nháp/Đọc lại | `transfers.view` + `transfers.create` + `stock.view` tại nguồn; nháp không cần ca, chưa giữ tồn |
| `/{transfer}` · `Transfers/Show` | Header trạng thái/version/nguồn/đích; sổ lượng theo dòng; tab nhận/kiểm xong/chênh lệch/hao hụt/lịch sử; nguồn dẫn tới chứng từ thực | Đọc theo một đầu; mỗi nút dùng permissions từ server theo đầu thao tác |
| `/{transfer}/dispatch` · `Transfers/DispatchForm` | Lô và kg nháp, SELLABLE nguồn hiện có, ca nguồn; Xem trước/Xác nhận xuất | `transfers.create` + `stock.view` tại nguồn; source OPEN, mode STOCK_ONLY hoặc STOCK_AND_CASH/READY; đích COUNTING không chặn xuất |
| `/{transfer}/receive` · `Transfers/ReceiveForm` | Mã lần cân ổn định; dòng chuyển, số cân lần này, phân bổ SELLABLE/HOLD, phần chưa xác minh/vị trí/lý do; checkbox đã kiểm xong cả chuyến; Xem trước/Xác nhận nhận | `transfers.receive` tại đích, đích OPEN, mode STOCK_ONLY hoặc STOCK_AND_CASH/READY; nguồn CLOSED/COUNTING vẫn nhận được |
| `/{transfer}/inspection` · `Transfers/InspectionForm` | Tổng từng dòng đã xuất/nhận/hao/TRANSIT, các lần nhận và phần lệch đã khai; lý do/căn cứ; Xem lại/Xác nhận đã kiểm xong | `transfers.receive` tại đích, ca đích OPEN; dùng chứng từ inspection thật khi không nhận thêm kg |
| `/{transfer}/transit-waste` · `Transfers/TransitWasteForm` | Chọn SHORT đúng dòng, số TRANSIT tự do, điểm chịu trách nhiệm/ca, kg mất/hỏng thật, lý do WASTE và căn cứ; Xem trước/Xác nhận | `transfers.reconcile` + `wastage.create` tại điểm chịu trách nhiệm, điểm đó là một trong hai đầu và OPEN; không ghi thay đầu không được phân công |
| `/crm/transfer-discrepancies`, `/{discrepancy}` · `Transfers/Discrepancies/Index`, `Show` | SHORT/EXCESS, nguồn, lần cân/inspection, kg khai/đã xử lý/còn mở, vị trí quan sát, các chứng từ giải thích, người cần tiếp tục | Current transfer read ACL; B09 chỉ mở nhận bổ sung/inspection/waste phù hợp |

Chi tiết DRAFT có Sửa nháp/Hủy nháp theo version. Sau dispatch không có nút Hủy để hoàn kho. Không hiển thị nút RETURN_TO_SOURCE, nhận trả nguồn, bù21/20 hoặc đóng phần dư khi B10 chưa có source/action/route thực.

Tất cả writer vẫn bắt buộc quyền xem phiếu tại đầu thao tác. Tên role không thay permission; manager cũng cần assignment đúng điểm. UI không dùng việc ẩn nút để bảo vệ action.

## 3. Dữ liệu đọc chuẩn hóa cho màn hình

`TransferQuery::listing/show` chạy trong `ReadSnapshot`, dùng `TransferLineState` chung với actions/resolvers, không cộng lại từ các request rời. Các field dưới đây theo Resource đang triển khai; hợp đồng đầy đủ ở [OpenAPI0.9](openapi.yaml):

| Nhóm | Field tối thiểu |
|---|---|
| Header | id/code/status/version, source_site và destination_site `id/code/name`, created actor/time, notes, dispatch `actor/time/shift/period`, inspection cuối, permissions và trạng thái thao tác được phép |
| Dòng gốc | transfer_line_id/line_no/lot_id/product_id, product `id/code/name`, lot `id/lot_code/fifo_at/fifo_date_estimated`, planned_qty, dispatched_qty |
| Lượng có nguồn | accepted_qty, sellable_qty, hold_qty, transit_waste_qty, transit_qty, reserved_qty, free_qty, excess_qty, short_qty; header totals dùng cùng11 tên lượng |
| Receipt | id/code/receipt_ref/posted_at/poster, shift_id/period đích, inspection_completed, total_declared_qty/total_accepted_qty/total_excess_qty; mỗi dòng transfer_line_id và allocations theo condition; command result có inspection_id nullable |
| Inspection | id/code/posted_at/poster/shift_id/period, notes, lines có transit_qty/free_qty/accepted_qty/represented_short_qty/short_qty; không trả manifest nội bộ; đọc được lần báo kiểm xong có0movement |
| Discrepancy | id/type/status/version, transfer_id/transfer_line_id/lot_id/product_id, declared_qty/unresolved_qty, observed_location đối với EXCESS, reason và links có nguồn; Resource không trả raw receipt/inspection manifest |
| Waste | id/code/time/actor, responsibility_site/shift/period, origin SHORT/line/lot, qty/reason, stock event link nếu được xem |

`reserved_qty` bằng `0.000` trong B09; không có field `returned_to_source_qty` hoặc action trả nguồn. Không nhận counter từ client, không tuyên bố B10 đã làm; không ngụ ý chưa nhận đã về kho nguồn.

Tổng phải tách rõ **tồn SITE**, **hàng đang chuyển**, **hàng quan sát chưa xác minh**. TRANSIT là location riêng gắn phiếu; không trình bày là tồn đích. EXCESS nằm ngoài số dư và không có stock condition; chỉ phần accepted mới phân vào SELLABLE/HOLD. Nhãn số cân không dùng từ “đã nhận vào kho”.

## 4. API hiện hành và interface action

| Method dưới `/api/v1` | Mục đích |
|---|---|
| GET `/transfer-options?site_id={source}` | Nhãn nguồn/đích active và lô SELLABLE tại nguồn, không cấp quyền dữ liệu đích |
| GET `/transfers`, GET `/transfers/{transfer}` | List/detail theo scope một đầu |
| POST `/transfers`, PATCH `/transfers/{transfer}` | Create/Update DRAFT; update cần version |
| POST `/transfers/{transfer}/cancel` | Hủy DRAFT với version và lý do |
| POST `/transfers/{transfer}/dispatch/preview`, POST `/transfers/{transfer}/dispatch` | Preview rồi xuất nháp dưới khóa nguồn |
| POST `/transfers/{transfer}/receipts/preview`, POST `/transfers/{transfer}/receipts` | Xác nhận một lần cân và phần nhận vào sổ |
| POST `/transfers/{transfer}/inspections` | Báo kiểm xong cả chuyến khi không nhận thêm kg |
| POST `/transfers/{transfer}/transit-wastes/preview`, POST `/transfers/{transfer}/transit-wastes` | Ghi mất/hỏng thật từ SHORT/TRANSIT |
| GET `/transfer-discrepancies`, GET `/transfer-discrepancies/{discrepancy}` | Khai báo thiếu/thừa và lịch sử nguồn xử lý |

Operation catalog là `TransferOperationCatalog::source`, dùng chung CRM/API qua route `GET /transfer-options`. Output gồm `source_site{id,code,name}`, `destinations[{id,code,name}]`, `lots[{lot_id,lot_code,product,available_qty,fifo_at,fifo_date_estimated}]`. Không trả số dư hoặc chứng từ đích; cap ghi sổ hiện tại được action kiểm lại, không lấy catalog làm cam kết giữ tồn.

Interface theo quy ước hiện có: preview `handle(User $actor, string $transferId, array $input): array`; writer `handle(User $actor, string $transferId, string $requestKey, array $input): array`; create không có transferId. Controller chỉ lấy strict body/header-key rồi gọi action, không chứa phép cộng/khóa/ledger. Livewire gọi cùng action và query; không dùng HTTP nội bộ hoặc tự update model.

HTTP protected dùng bearer token gắn AuthDevice, current ACL; cookie CRM không thay token API. Mỗi writer có operation thật trong CommandRunner/RequestResultLookup, hash gồm route source và normalized payload. Request key ASCII1–128, header/body nếu cùng có phải khớp; sai shape422, cùng key khác nội dung409. Replay sau source thay đổi/ca đóng/token preview hết hạn/mất quyền ghi vẫn đòi current quyền xem kết quả.

### 4.1 Lập và xuất nháp

Create input: `source_site_id`, `destination_site_id`, `notes` nullable, `lines[{lot_id,qty}]` gồm1–300 dòng, lot không lặp, qty chuỗi dương tối đa3 số lẻ. Product lấy từ lot/server; không nhận `product_id`, `gross/tare`, `fifo_at`, cost, actor, dispatch time, shift/period giả hoặc status. Update dùng cùng payload và `version`; nguồn cố định sau tạo. Cancel chỉ nhận `version`, `reason` không trắng tối đa2000 ký tự. Mọi lệnh ghi có thể thêm `request_key` ở body theo quy tắc header/body ở trên.

Dispatch preview input chỉ gồm `version`, `expected_shift_id`. Dispatch post thêm `preview_token` và request key; `source_fingerprint` là output, không phải input hợp lệ. Nội dung lô/kg đã lưu trong nháp; nếu muốn đổi thì sửa nháp trước, không xuất một payload khác âm thầm. Preview hiển thị SOURCE SELLABLE−q / TRANSIT+q, destination SITE chưa tăng. Preview không giữ tồn; token300 giây gắn actor/phiếu/payload/nguồn/ca/tồn. Chốt kiểm lại lot/current availability/nguồn dưới khóa; thiếu tồn hoặc phiên bản thay đổi trả409, giữ nháp cho người dùng xem lại.

### 4.2 Một lần cân, một dòng quan sát

Receipt preview dùng đúng DTO dưới đây. Receipt post thêm `preview_token` từ cùng bản xem trước và request key; không nhận `source_fingerprint` hoặc tên version khác:

```json
{
  "version": 2,
  "expected_shift_id": "uuid-ca-dich",
  "receipt_ref": "uuid-mot-lan-can",
  "inspection_completed": true,
  "notes": "Đã kiểm hết chuyến",
  "lines": [
    {
      "transfer_line_id": "uuid-dong-chuyen",
      "declared_qty": "21.000",
      "allocations": [
        {"condition": "SELLABLE", "qty": "19.000"},
        {"condition": "HOLD", "qty": "1.000"}
      ],
      "observed_location": "Khay riêng tại điểm nhận",
      "reason": "Một kg còn chờ xác minh nguồn"
    }
  ]
}
```

`declared_qty` là số cân vật lý lần này. `accepted_qty = SUM(allocations.qty)` do server tính; `excess_qty = declared − accepted`. Mỗi original transfer line chỉ xuất hiện một lần trong receipt; allocations tối đa2, mỗi condition tối đa một lần và qty>0. Không lặp số cân theo từng condition. Qty đều là chuỗi net kg tối đa3 số lẻ, không trừ bì lần nữa. Không nhận lot_id hoặc source/destination do client tùy đổi ở receipt.

Trong ví dụ trên: cân21, nhận20 gồm SELLABLE19/HOLD1, quan sát chờ1; TRANSIT giảm20 và tổng SITE đích chỉ tăng20. EXCESS1 không tăng HOLD hoặc tồn bán được. Nếu toàn bộ cân chưa xác minh, allocations rỗng/accepted0 chỉ hợp lệ khi action cho phép receipt quan sát; không tạo stock event rỗng.

UI có một ô Số cân thực tế, hai ô Kg nhận SELLABLE/HOLD và phần dư read-only. Có thể gợi ý phân bổ ban đầu theo free TRANSIT khi người dùng yêu cầu, nhưng preview phải hiển thị rõ toàn bộ declared/accepted/excess và người nhận xác nhận. Khi source đổi hoặc không đủ cap, không tự giảm accepted rồi chốt. Nếu excess>0, bắt buộc vị trí giữ riêng và lý do. Field “HOLD” không dùng thay cho phần chưa có nguồn.

`receipt_ref` là chuỗi ASCII in được không whitespace dài1–128 ký tự, không bắt buộc UUID. Ref được tạo trước xác nhận cho cùng lần cân, giữ nguyên qua retry/lookup và unique theo transfer ngoài request key. Replay cùng key/payload trả snapshot đã commit theo current read ACL. Key mới gửi ref đã dùng trả409 `TRANSFER_RECEIPT_REF_CONFLICT`, `details.document_id` trỏ receipt cũ, không tạo receipt/stock mới; điều hướng vẫn cần current ACL. UI không tự quay ref để tránh xung đột.

### 4.3 Báo kiểm xong và hao hụt

`inspection_completed` ở receipt nghĩa là **đã kiểm xong cả chuyến**, không chỉ dòng cân vừa nhập; phải là boolean JSON thật. Khi true, notes tối đa2000 ký tự và bắt buộc nếu còn TRANSIT sau đợt nhận. Form đối chiếu detail toàn phiếu với preview các dòng của đợt cân; preview receipt không trả thêm các dòng không gửi. Receipt kèm flag tạo inspection thật/SHORT/link trong cùng transaction. Standalone `POST /transfers/{transfer}/inspections` nhận `version`, `expected_shift_id` ca đích hiện tại, `reason` không trắng tối đa2000 ký tự và request key; **không có preview endpoint/token hoặc fingerprint input**. Server khóa nguồn và chụp toàn bộ line + receipt/discrepancy manifest để tính thiếu. Chưa cân thêm thì không tạo receipt0kg giả.

Nhận19/20 rồi kiểm xong: SITE đích19, TRANSIT1, SHORT1, phiếu DISCREPANCY. Không tự ghi waste để hết hàng đang đi. Nhận bổ sung phải giảm SHORT chưa giải quyết cùng nguồn/transaction, không ghi đè khai báo gốc. Kiểm xong lại không tạo thêm SHORT cho cùng1kg.

Waste preview input: `version`, `expected_shift_id`, `transfer_line_id`, `discrepancy_id`, `responsibility_site_id`, `qty`, `reason_id`, `notes` nullable. Waste post thêm `preview_token` và request key; không nhận fingerprint. Chỉ SHORT OPEN cùng phiếu/dòng và free TRANSIT được dùng, qty không vượt cả free lẫn unresolved; điểm chịu trách nhiệm phải một trong hai đầu, actor đủ reconcile+wastage tại đó. Preview cho biết **TRANSIT−q; SITE không giảm thêm** và ca/kỳ chịu trách nhiệm. EXCESS không có nút giải quyết bằng waste này. Phiếu COMPLETED không nhận/báo kiểm xong/ghi waste mới; replay lịch sử vẫn áp dụng current read ACL.

## 5. Pending, lỗi và thay đổi quyền

Mỗi form tách nội dung đang nhập, preview server, confirmedInput, requestKey và business receipt_ref nếu có. Preview/confirmedInput/source IDs/key dùng Locked trên Livewire; payload server có strict allowlist dù client không được sửa Locked. Sửa field trước chốt xóa preview, cần xem lại. Form không tự tạo key mới khi đang chưa rõ kết quả.

Post chuyển trạng thái chưa xác định trước gửi, đóng băng form và hiển thị Retry cùng nội dung/Tra kết quả. Mất body sau commit vẫn giữ tất cả input/token/key/ref. Lookup chỉ xem kết quả, không replay một thao tác khác. Known validation/conflict rollback thì mở nhập lại, giữ nội dung và yêu cầu xem lại; request-in-progress/key conflict/timeout không tự coi rollback.

Lệnh mới bị chặn khi selected site đổi hoặc ca/source version thay đổi. Pending retry/lookup vẫn dùng điểm/căn cứ đã đóng băng của lệnh cũ; không chuyển payload sang shell site mới. Thu hồi quyền ghi không chặn xem kết quả đã commit nếu còn quyền đọc; thu hồi assignment/quyền đọc chặn cả URL/JSON/Livewire/lookup/notification detail. UI ghi đúng lỗi hiện tại, không giải phóng pending bằng việc reset local state.

| Tình huống | Kỳ vọng API/UI |
|---|---|
| Float, scale>3, qty âm/0 không hợp lệ, extra fields, dòng/condition trùng | 422 + field errors; giữ nhập, không claim/ledger |
| Draft/source/version/basis/cap thay đổi | 409 + cần đọc lại/xem lại; không tự sửa số cân hoặc accepted |
| Đầu ghi sổ COUNTING/CLOSED/chưa có ca | 409 + đúng đầu cần mở ca; điểm đối tác chỉ có TRANSIT không bị buộc mở ca |
| Receipt_ref đã dùng với key mới | 409 TRANSFER_RECEIPT_REF_CONFLICT + details.document_id; không tạo thêm receipt/event; hiển thị liên kết đúng nguồn khi có quyền |
| Role/assignment không đủ | 403; không lộ chứng từ/ảnh/manifest/giá vốn |
| Chưa có phiếu/lần nhận/lệch | Empty state theo scope và nút có quyền; không hiển thị số mock |

Tên error code cụ thể theo DTO/actions hiện hành; UI hiển thị thông báo từ domain, không tự suy lỗi hoặc thay phân bổ.

## 6. Kiểm kê và hàng quan sát thừa

B09 phải mở rộng cả Count UI/API theo [thiết kế mục5.2](transfers-design.md), để cân21 gồm20 đã ghi sổ và1 quan sát không sinh adjustment+1. Tại Begin, freeze observation IDs/version/lot/location/unresolved trong cutoff. Màn đếm hiển thị tách Kg vật lý, Kg quan sát chưa xác minh đã loại trừ và Kg đối chiếu sổ.

`physical_lots[{lot_id,physical_qty,separation_confirmed}]` nhập số cân thô toàn lô và xác nhận đã tách riêng. `excluded_qty` chỉ đọc từ manifest server; `actual_qty` vẫn là số đối chiếu sổ nhập ở các dòng SELLABLE/HOLD. Server bắt buộc `physical_qty = SUM(actual_qty của lô) + excluded_qty`, không tự gán EXCESS vào một condition hoặc nhận excluded từ client. Hàng quan sát phải được nhận diện, giữ riêng và xác nhận đã loại trừ trước gửi duyệt; nếu không nhận diện được thì giữ DRAFT. Dòng book0/observed>0 vẫn cần xuất hiện khi đếm; raw null khác0. Detail/CloseReport trả physical_lots allowlist, transfer/discrepancy IDs chỉ có khi current transfers.view tại điểm.

Biên bản cũ không có field mới vẫn đọc được với legacy fallback; không backfill/sửa snapshot đã chốt. Biên bản mới copy nguyên physical/excluded/actual và observation manifest tại cutoff, projection công khai chỉ trả trường được phép. Xử lý observation không được đi qua điểm COUNTING; chờ OPEN rồi kiểm lại nguồn/phiên bản.

## 7. Kiểm thử trước nghiệm thu

| Nhóm | Bằng chứng bắt buộc |
|---|---|
| API/ACL | Source-only actor lập/xuất, destination-only actor nhận; nguồn không nhận thay đích; scope list/detail/lookup/URL/Livewire/notification; counterpart chỉ cần code/name, không lộ balance/cost/private relation |
| Dispatch | Nháp không giữ tồn; lựa chọn đúng lô, thiếu tồn409; đích COUNTING vẫn xuất, nguồn COUNTING bị chặn; preview stale, selected site đổi, canceled/draft versions |
| Receipt | 12rồi8, receipt_ref/request key replay, hai condition không lặp cân, SOURCE ca cũ CLOSED nhưng đích kỳ mới OPEN, qty12.350 không trừ bì |
| Thiếu/thừa | 19+inspection→SHORT1, standalone kiểm xong không có event0kg; cân21 accepted20+EXCESS1 không bán được; check-complete toàn chuyến, không nhân SHORT |
| Waste | SHORT1→TRANSIT−1, no SITE decrease lần hai; trách nhiệm source/dest dưới đúng quyền/ca; race cap và wrong discrepancy không ghi |
| Count | Book20+observed1 cân21→actual20/adjustment0; chống giả excluded và đổi observation trong COUNTING; biên bản cũ giữ nguyên |
| Pending/browser | Mất HTTP body sau commit dispatch/receipt giữ payload/key/ref rồi tra/retry đúng một lần; error giữ nội dung; native desktop/tablet hai tài khoản hai đầu, không JS input fallback |
| Thông báo | Thật từ transition/source persisted, current ACL/TTL/preferences/typed route; click chỉ mở nguồn, không tự nhận/hao hụt; gateway fake không chứng minh native push |

AC20–24/26–28/37 và chạy lại AC13/AC59 vế chuyển cần gắn artifact thực theo plan. Không dùng API/Livewire PASS để tuyên bố browser K2 đạt; hạn chế native input chung vẫn phải ghi nhận nếu còn. B10 và Flutter giữ nguyên cổng sau CRM.
