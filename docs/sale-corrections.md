# B08 — Đảo đơn, trả hàng và sửa giá bán

Trạng thái: **B08 đã có code, K1/D1; K2 browser còn mở**. Schema/models, action, API/CRM và nguồn kho/ảnh đã triển khai theo contract dưới đây. Kết quả từng profile và giới hạn nghiệm thu ghi tại [bằng chứng B08](evidence/B08-20261202.md). B08 mở rộng **M05 — Bán** bằng migration `backend/database/migrations/core/2026_12_02_160000_create_sale_return_tables.php`. M07 dành cho điều chuyển B09.

Nguồn yêu cầu: [plan gốc, mục 7/9/11/24.12](../PLAN_CRM_FLUTTER.md), [checklist B08](../PLAN_KY_THUAT_CRM_FLUTTER.md#b08--đảo-đơn-trả-hàng-và-sửa-giá-bán), [đặc tả Laravel 4.6 và WEB06](CRM_LARAVEL_IMPLEMENTATION.md). Giá trị trả, sửa giá và giá trị giảm doanh thu ở đây chưa tạo khoản thu, giảm nợ, nghĩa vụ hoàn hoặc chi tiền; phần tài chính sẽ nối tại B13–B16.

## 1. Phạm vi và quyết định đã chốt

- `VoidSale` chỉ đảo toàn bộ đơn trong chính ca bán còn `OPEN`, có quyền `sales.reverse`, lý do và `confirmed_not_delivered=true`. Chưa có trả/điều chỉnh lượng, chưa đảo, người xác nhận chịu trách nhiệm toàn bộ hàng chưa giao. Không bổ sung trạng thái giao hàng giả định khi hệ thống chưa có luồng giao hàng.
- `ReceiveSaleReturn` chỉ nhận tại **điểm bán gốc**, vào ca hiện tại đang `OPEN` của điểm đó. Đơn/ca gốc có thể đã đóng. Giữ `sale_item_id`, mã lô, nguồn và `fifo_at`; không tạo lô mới, không sửa đơn hoặc biên bản cũ.
- Cùng một dòng bán được trả nhiều phần trong một chứng từ, với các disposition `SELLABLE`, `HOLD`, `DESTROY`. Không lặp cặp `(sale_item_id, disposition)`. Kiểm tổng mọi phần trước khi ghi.
- `DESTROY` nhận vào `HOLD` trước, rồi hao hụt đúng lượng đó trong cùng transaction. Không bỏ qua bút nhận và không trừ hàng hai lần.
- `AdjustSalePrice` dùng quyền mới `sales.prices.correct`, có phạm vi điểm, chỉ seed cho manager. Cần lý do và xác nhận rõ giá trị đã xem trước. Quyền chỉnh giá không đi kèm mặc định với quyền bán, trả hoặc đảo.
- Sửa giá cũng cần ca hiện tại `OPEN`. `COUNTING` chặn sửa giá để mốc doanh thu kiểm kê được cố định. Bổ sung giá vốn B11 là nghiệp vụ riêng.
- Sửa giá chỉ định giá lại **lượng còn được trả**. Mỗi lần tạo một price basis bất biến; không tính lại các phiếu trả đã ghi trước đó.
- Toàn bộ Sale gốc, kể cả `status` và `version`, cùng `sale_items.qty`, `line_amount`, `rounding_allocation` và giá tại lần bán giữ nguyên. Trạng thái hiển thị `VOIDED` được suy từ chứng từ VOID đã POSTED, không update Sale. Tiền trả gốc vẫn tuân thủ B08.04; tiền trả ròng dùng basis hiệu lực và điều chỉnh doanh thu liên kết.

Không mở trả khác điểm, mở lại/sửa ca đã đóng hoặc ghi giao dịch mới vào ca cũ. Nhận trả và sửa giá có thể tham chiếu đơn trong ca đã đóng nhưng phải ghi vào ca hiện tại OPEN. Tiền mặt, công nợ, thanh toán tự động và app nằm ngoài B08.

## 2. Công thức tiền gốc, phiên giá và tiền trả ròng

### 2.1 Biến theo từng SaleItem

| Biến | Ý nghĩa |
|---|---|
| `Q` | Kg bán gốc, bất biến, lớn hơn 0 |
| `A` | `sale_items.line_amount` gốc, số đồng nguyên không âm |
| `r` | Tổng kg đã hoàn hợp lệ của dòng gốc |
| `B(r)` | `HALF_UP(A × r / Q, 0)`, tiền trả gốc lũy kế |
| `r0` | Kg đã trả ngay trước lúc lập basis mới |
| `q` | `Q − r0`, lượng thuộc basis mới, lớn hơn 0 |
| `E` | Số tiền hiệu lực còn lại ngay trước sửa giá |
| `T` | Số tiền còn lại sau sửa giá, được phân bổ cho dòng, không âm |
| `x` | Kg đã trả trong basis, bằng `r − r0` |
| `N(x)` | `HALF_UP(T × x / q, 0)`, tiền trả ròng lũy kế trong basis |

Không có sửa giá thì dùng basis ảo `r0=0`, `q=Q`, `T=A`; chưa cần lưu một hàng basis ban đầu.

Với một phần trả đưa `r_before` đến `r_after`:

```text
base_return_amount = B(r_after) − B(r_before)
net_return_amount  = N(x_after) − N(x_before)
linked_revenue_delta = base_return_amount − net_return_amount

revenue_effect = −base_return_amount + linked_revenue_delta
               = −net_return_amount
```

`base_return_amount` và `net_return_amount` đều không âm. `linked_revenue_delta` là số đồng có dấu; từng phần có thể đổi dấu do phần dư làm tròn. Không ép nó theo dấu hoặc hạn mức tuyệt đối của một correction cha riêng lẻ. Các giới hạn là lượng gốc, tiền gốc lũy kế và tiền ròng lũy kế của basis đang hiệu lực.

Khi trả hết `q`, `N(q)=T` chính xác. Khi sửa giá tiếp, lấy `E=T_old−N(x_used)` của basis cũ, chụp `r0/q/T` mới rồi ghi chênh lệch `T−E`. Các basis/return cũ không sửa. Tổng doanh thu còn lại về 0 khi toàn bộ lượng được hoàn hợp lệ.

### 2.2 Nhóm giá và nhiều disposition

Preview sửa giá nhận `sale_group_id` và `new_unit_price`. Máy chủ xác định lượng còn lại trên từng SaleItem, tính `HALF_UP(total_remaining_qty × new_unit_price, 0)` của nhóm, rồi dùng largest remainder/FIFO ổn định để phân bổ `T` xuống từng dòng lô. Dùng thứ tự FIFO gốc và `sale_items.line_no` làm khóa phụ ổn định. Không nhân rồi làm tròn riêng các dòng để suy ngược tổng khách xác nhận.

Preview trả chuẩn hóa các fragment theo `SaleItem.line_no`, sau đó `SELLABLE → HOLD → DESTROY`. Sau khi kiểm tổng fragment không vượt phần còn lại, tăng `virtual_returned_qty` và `virtual_basis_consumed_qty` lần lượt. Mỗi fragment lấy hiệu hai giá trị lũy kế ở công thức trên và lưu trạng thái trước/sau. Chia một lượng thành nhiều fragment không làm đổi tổng tiền của lần trả; việc gán một đồng làm tròn giữa các disposition đi theo thứ tự máy chủ này.

### 2.3 Trường hợp cần kiểm thử độc lập

| Tình huống | Kết quả cần giữ |
|---|---|
| Không sửa giá, các lần trả lẻ | Base bằng net; lần cuối nhận đúng `A` còn lại |
| `Q=10`, `A=100`; đã trả 3; sửa 7 kg còn từ 10 xuống 8/kg | `E=70,T=56,delta=-14`; trả tiếp 3 có base30/net24/link+6; trả nốt4 có base40/net32/link+8 |
| Cùng dữ liệu, tăng 7 kg còn lên 12/kg | `T=84,delta=+14`; trả3 net36/link−6; trả4 net48/link−8 |
| `Q=10,A=100`; C1 nâng tổng lên120; trả2; C2 sửa8kg còn xuống8/kg | C1 delta+20; return1 base20/net24/link−4; C2 `E=96,T=64,delta=-32`; return2 3kg base30/net24/link+6; return3 5kg base50/net40/link+10; doanh thu cuối0 |
| `Q=10,A=2`; sửa tổng còn1; trả3 rồi2 rồi5 | Net lũy kế từ basis là0,1,1: các lần net0,1,0, không có tiền trả âm |
| Giá bán hoặc giá mới bằng0 | Base/net được bằng0; vẫn nhận đúng kg và lưu chứng từ |
| Nhiều fragment cùng SaleItem | Tổng lượng và base/net bằng tính lũy kế một lần; không vượt cap do tách SELLABLE/HOLD/DESTROY |
| Đảo sau sửa giá, chưa trả | Hoàn đủ kg gốc, hủy hiệu lực toàn bộ net còn lại; doanh thu cuối0 |

Không phân bổ riêng `HALF_UP(price_delta × returned_qty / Q)` rồi cộng vào base. Ví dụ `Q10/A2`, delta−1, trả3 rồi2 có thể cho base1 rồi0 nhưng delta0 rồi−1, sinh phiếu trả−1. Công thức net basis tránh lỗi này.

`AllocateReturnAmount` dùng `Quantity`, `Money`, Brick Math và phép chia với `HALF_UP` tường minh. Đầu vào decimal chỉ nhận chuỗi; từ chối float, quá scale, âm, tràn DECIMAL và lịch sử lũy kế không khớp. Không cắt hoặc clamp phần vượt cap.

### 2.4 Interface pure math dùng chung

Các class đặt tại `App\Modules\Sales\Services`, không query DB, không Clock/token/auth. PHP nhận array có PHPDoc shape; mọi quantity/money/unit price trong input và output là `string`, ID là `string`, số thứ tự/version là `int`. Không nhận Eloquent model để tránh trạng thái lazy-loaded hoặc khác snapshot.

- `AllocateReturnAmount::cumulative(string $originalQty, string $originalAmount, string $returnedQty): string` trả tiền gốc lũy kế B(r), kiểm 0≤r≤Q và A≥0.
- `AllocateReturnAmount::allocate(array $items, array $fragments): array` kiểm cap toàn bộ trước, chuẩn hóa thứ tự fragment rồi trả `items` và `totals`. Item state do action dựng dưới Sale lock: `sale_item_id`, `sale_group_id`, `lot_id`, `product_id`, `line_no`, `fifo_at`, `original_qty`, `original_amount`, `returned_qty`, `returned_original_amount`, `price_basis` nullable, `basis_consumed_qty`, `basis_returned_amount`. Basis gồm `id`, `basis_version`, `returned_qty_at_basis`, `eligible_qty`, `original_returned_amount_at_basis`, `target_remaining_amount`. `returned_original_amount` phải khớp B(r); consumed/returned của basis phải khớp x/N(x). Với basis ảo, consumed bằng r và basis returned bằng B(r).
- Fragment input chỉ cần `sale_item_id`, `qty`, `disposition`; `input_index` của output trỏ về dòng DTO để action lấy notes/reason đã validate, không cho client đưa metadata tiền. Output mỗi dòng có `line_no` của phiếu mới, source IDs, `price_basis_id`, `qty`, disposition/condition, `original_returned_qty_before/after`, `basis_consumed_before/after`, `allocated_return_amount`, `effective_return_amount`, `linked_revenue_delta`. Totals dùng đúng bốn cột header: `total_qty`, `total_original_amount`, `total_effective_amount`, `price_reversal_delta`.
- `AllocatePriceCorrection::allocate(array $groups, array $items): array`: groups là list `{sale_group_id,new_unit_price}`, không trùng nhóm. Items dùng state như trên. Chỉ chọn các dòng còn eligible_qty>0 trong nhóm được yêu cầu; nhóm không còn lượng thì từ chối. Output `groups`, `items`, `totals`; mỗi item là fields PRICE basis ở mục3.2, kèm `sale_item_id`, `sale_group_id`, `lot_id`, `product_id`. Totals là `affected_qty` và `total_revenue_delta`; groups lưu remaining_qty/confirmed_amount/new_unit_price/rounding_rule. Ghi `exact_amount` và `rounding_allocation` theo cùng quy tắc largest remainder/FIFO, không giả balance IDs để gọi allocator bán gốc.

Các tổng và lượng được chuẩn hóa về đúng scale lưu. Lịch sử không khớp/cap vượt phải từ chối; action phân biệt lỗi input422 với xung đột nguồn409, không âm thầm sửa lại tiền cũ. Hai allocator dùng cùng item state được đọc một lần; preview và post dựng lại state dưới cùng quy tắc khóa và so fingerprint.

## 3. Schema M05 mở rộng — bốn bảng

Tất cả UUID `CHAR(36) ascii_bin`, timestamp UTC `DATETIME(6)`, FK `RESTRICT`. Kg `DECIMAL(18,3)`, đơn giá `DECIMAL(18,4)`, tiền `DECIMAL(20,0)`; các delta tiền có dấu. Mọi snapshot/basis/correction đã ghi sổ là append-only qua action của module.

### 3.1 `sale_corrections`

Header chung: `id`, `code` unique, `sale_id`, `site_id`, `shift_id`, `business_period_id`, `type` (`VOID`/`PRICE`), `status=POSTED`, `version=1`, `created_by`, `approved_by/approved_at`, `posted_by/posted_at`, `reason`, `source_fingerprint`, `groups_snapshot` JSON, `created_at/updated_at`.

- `site_id` phải là điểm của đơn gốc; composite scope của ca ghi nhận phải cùng điểm/kỳ. Ca gốc lấy qua Sale, không thay ca gốc bằng ca hiện tại.
- `confirmed_not_delivered` bắt buộc true cho `VOID`, NULL cho `PRICE`.
- `affected_qty` là lượng được tác động, không phải lượng nhập/xuất để cộng báo cáo.
- `total_revenue_delta` có dấu: PRICE là tổng `T−E`; VOID là âm net còn lại.
- VOID lưu `base_void_amount`, `effective_void_amount`, `linked_void_delta=base−effective`; PRICE để ba trường VOID này NULL.
- PRICE bắt buộc `approved_by/at`; người có `sales.prices.correct` xác nhận trực tiếp sau preview. Không mặc định yêu cầu hai người hoặc server-saved draft khi plan chưa yêu cầu.
- Cột sinh `void_sale_id` bằng `sale_id` khi type VOID, còn lại NULL; UNIQUE chặn hai mã yêu cầu khác nhau đảo cùng đơn.
- UNIQUE `(id,type)` phục vụ FK loại dòng. Không thêm FK sang payments.

### 3.2 `sale_correction_lines`

Chung: `id`, `sale_correction_id`, `correction_type`, `sale_id`, `sale_group_id`, `sale_item_id`, `lot_id`, `product_id`, `line_no`, timestamps. FK compound phải giữ đúng Sale/SaleItem/lô/sản phẩm; `(sale_correction_id,correction_type)` khớp header.

PRICE line là immutable basis: `basis_version`, `previous_basis_id` nullable, `returned_qty_at_basis`, `eligible_qty`, `original_returned_amount_at_basis`, `effective_remaining_before`, `target_remaining_amount`, `new_unit_price`, `exact_amount`, `rounding_allocation`, `amount_delta`. UNIQUE `(sale_item_id,basis_version)` cho PRICE; previous basis phải cùng SaleItem và loại PRICE. Dùng integer version của basis, không dùng MAX(UUID).

VOID line lưu `qty` đúng lượng gốc, `allocated_original_amount`, `effective_void_amount`, `linked_void_delta` và `price_basis_id` nullable để giải thích giá trị hiệu lực được hủy. Các trường chỉ dành cho PRICE hoặc VOID là nullable, có CHECK theo `correction_type`; không tạo basis giả từ VOID.

CHECK cần có: PRICE `eligible_qty>0`, tiền còn lại/target không âm, `amount_delta=target−before`, `exact_amount=eligible_qty×new_unit_price` với scale7, `rounding_allocation` thuộc0/1 và `target_remaining_amount=FLOOR(exact_amount)+rounding_allocation`, version>=1; VOID qty>0, base/net không âm và linked=base−net. Tổng header/nhóm và cap liên chứng từ kiểm trong action dưới khóa nguồn.

Không bắt buộc cột consumed mutable. Có thể lấy tổng các return fragment đã POSTED tham chiếu basis dưới cùng Sale lock; mỗi fragment giữ before/after để truy vết. Khi chọn persist projection để tối ưu, projection phải được cập nhật trong cùng transaction và đối chiếu lại từ chứng từ nguồn.

### 3.3 `sale_returns`

`id`, `code` unique, `sale_id`, `site_id`, ca/kỳ hiện tại, `status` (`POSTING` nội bộ → `POSTED` trong cùng transaction), `version=1`, `created_by`, `posted_by/at`, `reason`, `attachment_ids` JSON list UUID, `source_fingerprint`, `total_qty`, `total_original_amount`, `total_effective_amount`, `price_reversal_delta`, `financial_status=PENDING_REVIEW`, timestamps.

CHECK tiền gốc/net>=0, `price_reversal_delta=total_original_amount−total_effective_amount`; qty>0. `PENDING_REVIEW` là trạng thái chờ xử lý phần tài chính sau này, không chứng minh đã hoàn tiền hoặc đã giảm nợ. Không query hay FK bảng payments từ core.

### 3.4 `sale_return_lines`

`id`, `sale_return_id`, `sale_id`, `site_id`, `sale_item_id`, `lot_id`, `product_id`, `location_id`, `line_no`, `disposition`, `condition`, `qty`, `original_returned_qty_before/after`, `price_basis_id` nullable, `basis_consumed_before/after`, `allocated_return_amount` (base), `effective_return_amount` (net), `linked_revenue_delta`, `waste_reason_id` nullable, `notes`, timestamps.

UNIQUE `(sale_return_id,line_no)` và `(sale_return_id,sale_item_id,disposition)`. FK compound bảo vệ dòng bán/lô/sản phẩm gốc và basis thuộc đúng SaleItem. `condition` là SELLABLE cho disposition SELLABLE; HOLD cho HOLD hoặc DESTROY. DESTROY cần lý do WASTE hợp lệ; không ghi trạng thái kho DESTROY vào stock_balances.

CHECK qty>0; before>=0; after=before+qty; base/net>=0; linked=base−net. Máy chủ kiểm tổng hoàn do trả/đảo không vượt từng dòng bán và xác minh lũy kế tiền gốc/basis trước khi ghi.

### 3.5 Mở rộng bảng có sẵn

- Thêm UNIQUE composite phù hợp trên SaleItem và CorrectionLine trước khi tạo FK dòng con.
- WasteDocument thêm `sale_return_id` nullable UNIQUE và `sale_return_version`; CHECK cặp source/version cùng có/cùng NULL, và không đồng thời với `stock_count_id`. Tạo bảng Return trước rồi mới thêm FK nguồn hao hụt.
- WasteDocumentLine thêm `sale_return_line_id` nullable UNIQUE, FK compound tới ReturnLine `(id,lot_id,product_id)`. Mỗi fragment DESTROY giữ một dòng riêng và chuỗi before/after, kể cả cùng lô nhưng khác SaleItem/lý do. Thay unique bucket cũ bằng cột sinh `normal_lot_id=lot_id` khi không có return-line, NULL khi có; UNIQUE `(waste_document_id,normal_lot_id,condition)` giữ luật normal/count và cho phép các fragment trả riêng. Movement nguồn vẫn gộp đúng bucket.
- Ảnh trả hàng private có purpose `SALE_RETURN_IMAGE`, bind tới `SALE_RETURN`. Mở rộng allowlist `attachments.bound_source_type` bằng migration B08; không sửa DDL M06 đã áp dụng. Không dùng arbitrary URL/path từ client.
- Không sửa qty, tiền, lô, FIFO hoặc ca/kỳ gốc của Sale. Hợp đồng preview dùng fingerprint nguồn hiện tại; không dựa mỗi `Sale.version=1` để phát hiện return/correction mới.

## 4. Action, khóa và nguồn ghi kho

Thứ tự chung: claim idempotency → Site → current Shift → Sale → SaleItems theo ID ổn định → child sources/basis → attachment/reason khi cần → Location → Lot → Balance. Không lấy Calendar lock sau Site. Tất cả writer liên quan cùng Sale tuân thủ khóa Sale/SaleItems, kể cả trả khác fragment và sửa giá không sinh movement.

1. Parse allowlist, UUID site tồn tại, chuỗi decimal và shape. Xác định scope nguồn trước FK claim. `CommandRunner` kiểm replay/actor/hash trước handler mới.
2. Handler kiểm quyền hiện tại, điểm active/READY, ca đúng điểm và đang OPEN; xác minh Sale cùng điểm. Preview phải khớp payload, actor, source fingerprint và basis/returned totals hiện tại.
3. Dưới khóa SaleItems, tính lại lượng đã hoàn từ chứng từ POSTED, trạng thái VOID và basis hiệu lực. Kiểm toàn bộ cap trước khi ghi một fragment.
4. Ghi header/lines/basis, stock events, balances và audit trong cùng transaction. Một lỗi ở bất kỳ bước nào rollback cả claim/result. B08 chưa có producer thông báo mới; quyết định tài chính và thông báo tương ứng nối tại B16.
5. Callback replay chỉ kiểm quyền XEM hiện tại của nguồn/kết quả. Không yêu cầu còn quyền ghi, ca còn mở hoặc token còn hạn. API lookup chỉ đăng ký operation thật đã có projection/ACL.

| Action | Loại event / source | Quy tắc |
|---|---|---|
| VoidSale | `SALE_VOID` / `SALE_CORRECTION` | Đủ mọi dòng gốc vào SELLABLE, một lần; resolver từ chối correction PRICE |
| ReceiveSaleReturn | `SALE_RETURN` / `SALE_RETURN` | Đúng tổng fragment và condition đã lưu, cùng lô/điểm/ca của phiếu nhận |
| Hủy ngay hàng trả | `WASTE` / `SALE_RETURN_WASTE` | Nguồn WasteDocument liên kết Return, chỉ phần DESTROY; phải có event nhận vào HOLD trước trong cùng TX |
| AdjustSalePrice | Không có stock event | Chỉ thêm basis/correction doanh thu, không đụng balance |

Không mở rộng ngoại lệ COUNTING của PostStockEvent. Các nguồn B08 vẫn cần ca OPEN. Normal `WASTE_DOCUMENT` resolver phải từ chối WasteDocument đã liên kết Return, tương tự nguồn hao hụt kiểm kê riêng.

## 5. API và giao diện

Các route dưới đây đã có source trong `backend/routes/sale-corrections-api.php` và `sale-return-images-api.php`; schema chi tiết trong `docs/openapi.yaml`. Mọi API protected dùng auth/device thực, current ACL và resource allowlist hiện có; JSON/multipart không nhận field ngoài danh sách. Header `Idempotency-Key` và body `request_key` dùng cùng quy tắc strict hiện hành; nếu cùng có phải giống nhau. Kết quả kiểm thử được ghi riêng trong bằng chứng B08.

| Method / API dưới `/api/v1` | Payload / kết quả chính |
|---|---|
| POST `sales/{sale}/void` | `site_id`, `expected_shift_id`, `reason`, `confirmed_not_delivered=true`, source fingerprint đã đọc; trả correction/event ID và số gốc/net |
| POST `sales/{sale}/returns/preview` | `site_id`, `expected_shift_id`, reason, fragment `sale_item_id/qty/disposition`, notes/ảnh; server trả thứ tự chuẩn, cap, base/net/linked và token |
| POST `sales/{sale}/returns` | Frozen input của preview + `preview_token`; trả Return và source event IDs |
| GET `returns` / `returns/{return}` | Danh sách và chi tiết có nguồn Sale/ca gốc, ca nhận, fragment, tiền gốc/net và trạng thái tài chính chờ |
| POST `sales/{sale}/price-corrections/preview` | `site_id`, `expected_shift_id`, reason, `groups[{sale_group_id,new_unit_price}]`; server tính remaining qty/T/E/delta/basis |
| POST `sales/{sale}/price-corrections` | Frozen input + `preview_token`, xác nhận rõ nội dung xem trước; tạo correction/basis được phê duyệt |
| GET `sale-corrections` / `sale-corrections/{correction}` | VOID/PRICE, nguồn, basis chain và signed revenue delta, không trả giá vốn |

Preview read-only, dùng Clock UTC và Crypt TTL300 như bán gốc. Token gắn actor/site/sale/ca, payload chuẩn, source fingerprint, basis IDs và server allocations. Post kiểm lại bên trong handler sau replay. Client không được gửi actor, source lot khác, tiền trả tùy ý, consumed counters hoặc pricing snapshot tự dựng.

Fingerprint gồm nguồn SaleItem bất biến và tập child/basis IDs+versions/returned totals đã POSTED, được dựng/sort phía server dưới khóa. Không dùng wall-clock hoặc UUID làm high-water mark. Khi source thay đổi, trả 409 yêu cầu xem lại preview và giữ nội dung nhập; không tự đổi tiền rồi chốt.

CRM theo đặc tả 4.6: từ Sales/Show mở VoidForm, Returns/Form và PriceCorrectionForm; có danh sách/chi tiết returns/corrections. Hiển thị kg bán/đã hoàn/còn lại, lô gốc, tình trạng, tiền gốc, điều chỉnh giá liên kết và tiền trả ròng. Không ghi “đã hoàn tiền” sau nhận kho. Pending đóng băng payload/key/preview, có retry/lookup cùng key; kết quả chưa xác định không được tạo key mới.

## 6. Quyền đã chốt

- Xem theo `sales.view` và assignment tại điểm gốc; dữ liệu khách vẫn cần `customers.view`, không có role bypass. Đọc lịch sử không bị chặn chỉ vì điểm đã ngừng hoạt động.
- Đảo: `sales.reverse`; nhận trả: `sales.return`; sửa/duyệt giá: `sales.prices.correct`, chỉ manager được seed mặc định và vẫn phải assigned site.
- Fragment DESTROY bắt buộc đồng thời `sales.return` và `wastage.create` tại điểm gốc, kèm lý do WASTE đang active. Thiếu một quyền thì từ chối toàn bộ chứng từ; không tự đổi fragment sang HOLD.
- Upload/bind ảnh trả dùng owner/site/purpose và current read ACL riêng cho SaleReturn; không dùng quyền kiểm kê để mở ảnh trả.
- Preview/Post price cùng một người có quyền xác nhận; nếu cần quy trình hai người phải bổ sung state/operation cụ thể, không suy ra từ tên role.

## 7. Ảnh hưởng báo cáo và cutoff B07

Giữ các cột gross/qty/count không âm theo ý nghĩa đã công bố; không đưa net âm vào `cutoff_sales_amount` đang CHECK>=0. Chụp các phần cấu thành doanh thu vào `cutoff_totals`: raw/valid sales, VOID, returns base/net, PRICE signed deltas, linked reversals và `net_sales_amount` có dấu. Ca chỉ nhận trả có thể có net âm.

Đối soát theo nguồn:

```text
net_revenue = raw_original_sales_amount
            + price_correction_delta
            − void_base_amount
            − return_base_amount
            + linked_void_delta
            + linked_return_delta
```

KPI số đơn/kg bán hợp lệ loại đơn VOID; nếu gross đã loại VOID thì phải collapse cả chuỗi giá của đơn VOID, không trừ VOID lần hai. Lượng khách trả tách SELLABLE/HOLD, không cộng đảo đơn vào lượng khách trả. DESTROY có receipt vào HOLD và WASTE riêng để lượng trả/hao hụt và giá vốn sau này không bị ghi hai lần.

`source_manifest` kho không chứa PRICE vì PRICE không có movement. Tại Begin, chụp thêm `revenue_source_manifest` trong cutoff_totals với Sale/Return/Correction IDs+versions và số liệu thực của ca. Close copy nguyên. Không dựng lại snapshot đã chốt từ timestamp, trạng thái mới của đơn hoặc basis hiện hành. Trả/sửa sau ca đóng nằm ca/kỳ hiện tại, giữ liên kết ca gốc; không sửa report cũ.

## 8. Thứ tự code và kiểm thử sau snapshot B07

1. Giữ tên field/API theo contract và quyền đã chốt; tạo migration M05 bổ sung, models/factories, source composite FK và CHECK nullable theo loại. Kiểm core/full, độc lập payments.
2. Viết pure `AllocateReturnAmount` và allocator net basis/fragment. Dùng các trường hợp ở mục 2, gồm nhiều phiên giá, số 0, min/max, cap, tràn, float và các phần dư ±1.
3. PreviewReturn/PreviewPrice dưới snapshot đọc nhất quán, token và source fingerprint. PostVoid/PostReturn/PostPrice dùng chung khóa nguồn và replay contract.
4. Nối ba stock source resolver thật, nguồn WASTE liên kết, attachment private, audit và lookup operation đã đăng ký. Không tạo production fixture resolver; B08 chưa thêm producer outbox.
5. API/query/resource/CRM, validation/loading/empty/errors, quyền URL/Livewire/JSON, current selected site và pending state. Cập nhật OpenAPI từ route thực.
6. Feature: AC40/43/45/53/60, original closed shift, VOID sau PRICE, mixed disposition, chưa biết giá vốn, server rejects forged basis/net/source, replay sau đóng ca/mất quyền ghi, callback mất quyền đọc, lỗi sau receipt/waste/basis rollback toàn bộ. Đối soát kho mỗi flow.
7. Concurrency hai tiến trình thật: VOID↔Return khác key (AC46), hai Return tranh phần cuối, PRICE↔Return hai thứ tự, Return/PRICE↔Begin; chứng minh Site/Sale lock wait bằng MySQL, cap và cutoff đúng, loser không có claim/audit. Không tuyên bố kiểm producer outbox chưa có.
8. Browser WEB06: HOLD không bán được, đếm/hủy/chốt thực, nhận trả sau ca đóng giữ nguồn, đơn đã trả không có nút đảo, mixed disposition và mất phản hồi sau commit retry cùng key. Ảnh desktop/tablet và kết quả native input được ghi riêng; không nhận suite chưa chạy là đạt.

Tài liệu này mô tả contract triển khai; trạng thái checklist, AC, K1/K2 và cổng nghiệm thu lấy từ bằng chứng thực chạy, không suy ra từ thiết kế.
