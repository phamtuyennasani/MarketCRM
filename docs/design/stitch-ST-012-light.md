# ST-012 Sáng · Điều chỉnh tồn Admin

**Bổ sung tại mốc ST-013 Sáng:** nút lịch sử đã điều hướng thật; ST-012 nhận `reference_adjustment_id` cùng sạp đã xác minh và chuyển FK vào phiếu mới, không tự đảo số cũ. Schema1 journal không FK vẫn tương thích. Khi mất quyền ghi nhưng còn stock.view, full reload trang tạo chuyển sang lịch sử để GET phục hồi cùng owner/key/body; đã kiểm native mất response200 rồi thu hồi write, không POST lại. Thay thế giới hạn403 ở mốc ST-012 cũ bằng [bằng chứng ST-013](../evidence/ST-013-light-20261207.md); các số kiểm cũ phía dưới vẫn là lịch sử tại revision đó.

Nguồn thiết kế là màn **CRM Admin · Điều chỉnh tồn**, Stitch `node_13052883942406886214` thuộc [project 12100456644064816762](https://stitch.google.com/projects/12100456644064816762). Node Tối `node_2041472985761390798` nằm ngoài hạng mục này. HTML gốc SHA-256 `4c5885ee64862c7b038f1bba668e4744c1377ca877451cd54959b1f80ff53c9b`, font và 72 vùng nguồn được ghi trong [ST-012-source-20261207.json](../evidence/ST-012-source-20261207.json). Các số đo đó mô tả nguồn, không phải kết quả QA của bản triển khai.

## Bố cục và token nguồn

Giữ shell Stitch sidebar 256 px, topbar 64 px, main padding 24 px và khoảng cách khối 16 px. H1 **Điều chỉnh tồn kho có chứng từ**, mô tả tính bất biến của chứng từ đã ghi sổ và liên kết **Về Tồn kho toàn chợ**. Banner tồn vừa thay đổi chỉ xuất hiện khi có bằng chứng stale hoặc conflict thực tế; không hiển thị thường trực dữ liệu mẫu.

Nội dung chia 7/5: thẻ biểu mẫu bên trái, thẻ **Lô sẵn có của sạp & Phân bổ thủ công** bên phải. Thẻ trắng, viền mảnh, radius 16 px, padding 16 px, gap 12 px. Hàng đầu chọn một sạp, một sản phẩm, một tình trạng. Hai chế độ **Số tồn đúng** và **Chênh lệch** dùng chung số tồn trước, chênh lệch tổng và bảng phân bổ thủ công theo lô. Lý do và căn cứ nguồn cùng hàng; ghi chú bắt buộc bên dưới. Bảng bốn cột: lô, tồn trước, phân bổ, tồn sau; nút **Xác nhận & Ghi sổ ngay** dưới bảng. ST-013 lịch sử và các màn modal độc lập không được tính hoàn tất bởi trang này.

| Thành phần | Token nguồn |
| --- | --- |
| Nền / trắng / nền thấp | `#F9FAF6` / `#FFFFFF` / `#F3F4F0` |
| Chữ / chữ phụ / viền | `#1A1C1A` / `#414843` / `#C1C8C1` |
| Primary / lỗi | `#254B36` / `#BA1A1A` |
| Banner stale | `rgba(255,218,214,.4)` |
| H1 | Plus Jakarta Sans 700, 24/30, tracking −0.2 px |
| H2 | Plus Jakarta Sans 700, 20/26, tracking −0.1 px |
| Body | Be Vietnam Pro 400, 13/18 |
| Label | Be Vietnam Pro 600, 12/16, tracking 0.2 px |
| Số tổng | Source Code Pro 700, 18/24 |
| Nhập số / phân bổ | Source Code Pro 600, 14/20 / 500, 12/16 |
| Control / nút xác nhận | radius 12 px; cao 44 px / 48 px |

Viewport 1280×1024 là tham chiếu nguồn. Theo yêu cầu mới nhất, main, hai thẻ và bảng phải trải theo không gian desktop còn lại; độ rộng control/cột phải điều chỉnh hợp lý theo nội dung và giới hạn số học, không giữ cố định khung 1280. Không có yêu cầu thực hiện hoặc QA CRM mobile trong hạng mục hiện tại. Product và reason dùng SearchSelect có tìm kiếm, trigger giữ kiểu nguồn 44 px/13 px/radius 12; site và condition dùng native select. CSS ứng dụng không phụ thuộc Tailwind runtime của HTML nguồn.

## Tuyến và DTO đọc

Component `Crm/StockAdjustment`, controller `StockAdjustmentCreateController`:

| GET | Nội dung |
| --- | --- |
| `/crm/stock-adjustments/create` | Trang; query tùy chọn `site_id`, `product_id`, `condition`, `lot_id`. `lot_id` cần `product_id`; UUID và tình trạng được kiểm tra chặt. |
| `/crm/stock-adjustments/create/options` | `site_id` bắt buộc, `product_id` tùy chọn; metadata sạp, trạng thái chặn, `selected_product`, tình trạng và giới hạn. |
| `/crm/stock-adjustments/create/products` | SearchSelect theo sạp, `search`, `page`, `per_page=20`; chỉ sản phẩm có lô liên quan SITE đó, kể cả sản phẩm ngừng hoạt động hoặc lô đã hết tồn. |
| `/crm/stock-adjustments/create/reasons` | Cùng phân trang/tìm kiếm; chỉ lý do đang hoạt động loại `ADJUSTMENT`; label chính xác là tên lý do. |
| `/crm/stock-adjustments/create/snapshot` | `site_id`, `product_id`, `condition`; toàn bộ lô đủ điều kiện, không cắt ngầm theo phân trang. |

Trang truyền `user:{id,name,username}`, `navigationKeys`, danh sách sạp, `initialSiteId`, `initialProductId`, `initialCondition`, `initialLotId` và `inventoryUrl`. Sạp mặc định là sạp sẵn sàng đầu tiên, nếu không có thì sạp được phép đầu tiên; lựa chọn bị chặn vẫn giải thích rõ trạng thái. Tên sạp dùng hậu tố `(Sẵn sàng)`, `(Đang kiểm kê · Khóa)` hoặc `(Chưa sẵn sàng · Khóa)`.

Options trả `as_of`, `site:{id,code,name,label}`, `can_post`, `blocked_reason`, `block_code`, `selected_product`, `conditions` và `limits`. Lookup trả `data:[{id,label}]` cùng `pagination:{page,last_page,total,per_page:20}`; tìm kiếm `%`/`_` được hiểu là ký tự, không là wildcard tùy ý.

Snapshot trả `as_of`, `site`, `product`, `condition`, trạng thái ghi sổ, `total_qty_before` dạng chuỗi chính xác, `source_fingerprint` và `lots`:

```text
{id,lot_code,origin_received_at:null|ISO6Z,fifo_at:null|ISO6Z,
 qty_before:decimal3,balance_version:int,balance_exists:bool}
```

Toàn bộ cache và SITE ledger của sạp/sản phẩm được đối chiếu trong một `mysql_report` ReadSnapshot bằng `InventoryStockSource`, bao gồm các khóa số dư bằng 0. Chỉ khi lô thực sự liên quan sạp và tình trạng chưa từng có khóa cache/ledger mới trình bày `0.000`/version `0`; không biến thiếu cache của khóa ledger đã có thành 0. Giữ các luồng SITE lịch sử hợp lệ; không mở luồng TRANSIT. Ngày nhận gốc nullable không được suy ra từ FIFO. Lô sắp theo FIFO, rồi UUID; bảng phải trình bày đầy đủ các lô nằm trong giới hạn nguồn.

Giới hạn nguồn là 20.000 bản ghi mỗi tập đầu vào đã đối chiếu, kiểm tra trước khi nạp toàn bộ. Vượt giới hạn trả `422 STOCK_ADJUSTMENT_SOURCE_LIMIT`; nguồn không khớp trả `409 STOCK_ADJUSTMENT_SOURCE_INCONSISTENT`. HMAC fingerprint gắn actor, scope và các dữ kiện nguồn, không gồm giờ render. Đây là dấu nguồn cho biểu mẫu, không phải preview token native và không gửi vào POST. Quyền, tài khoản và trạng thái sạp được kiểm tra lại trên primary sau snapshot.

## Quyền và ranh giới nghiệp vụ

Admission là nonstaff theo `StaffSitePolicy`, sạp được phân công đang hoạt động với cả `inventory.adjust` và `stock.view`. `staff`/`leader` bị chặn theo native, kể cả khi gắn vai trò khác; custom role chỉ có hai quyền này không bị ép thêm `identity.manage`. Không thêm `catalog.view`, `shifts.view`, quyền NCC/giá, ca OPEN hay financial READY. Ghi mới cần sạp `READY_TO_OPERATE` và không có shift `COUNTING`; lựa chọn bị chặn không được biến thành quyền ghi.

Lô phải đã thuộc chính SITE được chọn qua lịch sử hoặc số dư; không tạo lô mới, chuyển sạp hoặc thay tình trạng bằng phiếu này. UI chọn một sản phẩm và một tình trạng; native vẫn giữ hợp đồng nhiều dòng lô/tình trạng của nó. Liên kết Tồn kho toàn chợ dùng quyền đọc native; lịch sử ST-013 còn ngoài phạm vi và không mở generic WIP.

## Ghi sổ và phân bổ chính xác

Writer giữ nguyên: `POST /api/office/v1/stock-adjustments`, operation `inventory.admin-adjustment.post`, `Idempotency-Key` cho một ý định đóng băng. Không có native preview/token, draft, sửa hoặc xóa chứng từ đã POSTED.

Biểu mẫu gửi `site_id`, `reason_id` đã chọn, `reason_text` bằng tên lý do, ghi chú header bắt buộc và các dòng phân bổ khác 0. Mỗi dòng gồm `lot_id`, `condition`, `qty_delta`, `expected_qty_before`, `expected_balance_version` và `source_basis` nullable. Code do server cấp khi không truyền. Không gửi ngày, product_id, tổng mục tiêu, preview token hay version của lô thay cho version số dư.

**TARGET là ý định tổng tại client**, được chuyển thành tổng chênh lệch rồi phân bổ thủ công thành `qty_delta` cho từng lô. Tổng các phân bổ phải bằng chênh lệch mong muốn; mỗi tồn sau phải không âm và nằm trong `DECIMAL(18,3)`. Native cũng có `target_qty` từng dòng nhưng UI này thống nhất gửi delta. Không dùng floating point để tính số lượng. Tổng nhiều lô có thể lớn hơn giới hạn một dòng; kiểm tra từng dòng vẫn bắt buộc.

Nếu **bất kỳ dòng nào tăng** thì cần căn cứ nguồn, kể cả tổng phiếu giảm hoặc bằng 0. Header reason_text theo native 3–500 ký tự, notes 3–5000 ký tự; source_basis tối đa 500. Dòng native tối đa 200, cặp `(lot_id,condition)` không trùng. Backend khóa và so lại cả số tồn lẫn version: `STOCK_BALANCE_CHANGED` hoặc `STOCK_BALANCE_VERSION_CONFLICT` trả 409; âm tồn `STOCK_INSUFFICIENT`; chênh lệch dòng bằng 0 bị 422. Điều chỉnh tham chiếu là chứng từ mới, không sửa ngược chứng từ cũ; control tham chiếu không thuộc nguồn ST-012 hiện tại.

## Kết quả và phục hồi lệnh

ACK Office chính xác 12 trường:

```text
document_id,code,site_id,status=POSTED,version=1,
reference_adjustment_id,stock_event_id,posted_by,posted_at,lines,
operation,request_key
```

Mỗi dòng ACK giữ `line_no,lot_id,product_id,condition,qty_before,qty_delta,qty_after,lot_balance_version_before,source_basis,notes`. Không có balance version sau hay số tổng do server trả riêng. FE đối chiếu kết quả với lệnh và snapshot đã đóng băng.

`OfficeStockAdjustmentResultLookup` chỉ được dispatch trên `RequestResultLookup::handleOffice` cho operation này; PAT không được mở thêm. GET kết quả xác minh claim đúng actor/site/key, schema scalar gốc, document và dòng bất biến, audit nghiệp vụ cùng `command.completed`, event nguồn và khóa idempotency, toàn bộ SITE movements phù hợp với dòng chứng từ. Kết quả cũ không phụ thuộc số dư hiện tại sau các giao dịch tiếp theo. Chỉ cần `stock.view` hiện tại để phục hồi sau mất quyền ghi hoặc thay vai trò; kiểm tra lại quyền sau snapshot, kể cả trạng thái pending/missing.

Claim đang xử lý hợp lệ trả 202; thiếu hoặc bằng chứng không khớp trả `404 REQUEST_RESULT_NOT_FOUND`; mất quyền trả 403. Phục hồi là đọc, không POST tự động. Sau mất phản hồi phải giữ nguyên actor/site/key/body và tra GET trước khi cho retry cùng lệnh. Conflict tồn đã xác định yêu cầu đọc lại snapshot và xem lại ý định mới. Không tự bỏ journal vì 202/403/419 hay kết quả chưa xác định. Proof này xác minh **kết quả gốc và provenance audit/posting**, không chứng minh lại original canonical input hash: lựa chọn delta/target ban đầu không được lưu như payload gốc.

## Phạm vi xác minh

Đối chiếu nguồn1280×1024 hiện có70/72 vùng DOM khớp, riêng độ rộng `stale_content` và `stale_text` lệch0,197937CSSpx. Root dùng GET chỉ trình bày một ID lô native thật với mã/số liệu nguồn `CR-041226-002`, tồn22,5/mục tiêu18/phân bổ−4,5 nhưng version2 thay actual1; POST native thực trả409 `STOCK_BALANCE_VERSION_CONFLICT`, không commit. Vì sau409 form/confirm phải khóa đến khi reload, trạng thái control khác mẫu đang còn mở; đây là đối chiếu hình học với một conflict thật, không phải chứng nhận toàn frame pixel100% hoặc chứng minh ghi mới thành công.

Native snapshot30kg/hai lô được xem lại mục tiêu25,5/chênh lệch−4,5 với một dòng đổi. Required/tổng phân bổ/căn cứ cho dòng tăng trong net giảm focus đúng; modal xem lại, bàn phím, inert và Escape không POST. Reload rõ ràng trả native30, xóa amount/phân bổ và focus main.

Bài native success cắt Request trước ghi, reload giữ journal không autoPOST và retry khóa. GET404 `REQUEST_RESULT_NOT_FOUND` mới mở retry cùng key/body giống từng byte, giữ expected_qty_before22,5/version1. ResponseHTTP200 sau commit bị cắt; reload vẫn khóa retry, GET200 trả strict12ACK gốc không POST thêm. Chứng từ `DC-20261207-114D62886D23`/`01a24e79-26d1-7d43-b4b0-b36b45591618`, posted2026-12-07T03:08:12.368585Z, một dòng HOLD22,5/−4,5/18/version-before1/source_basis null; aggregate30→25,5. Result heading được focus và biểu mẫu chuyển readonly.

Proof66 bảng chỉ thay đúng một balance cũ22,5→18/version+1, thêm1document/1line/1event/1movement/1result/2audit, mọi dòng cũ khác và cash/sales/notifications giữ nguyên; không có append ngoài danh sách đó. Đây là tác dụng kho đúng của phiếu, không phải kiểm tất cả balance đều không đổi.

### Desktop co giãn và số lượng lớn

Các quy tắc mở rộng từ1281 giữ nguồn1280. Product trigger lấp field; site/condition/amount giới hạn240px, allocation80–160px, nút confirm240px. CSS cuối `bf527408…` dùng kích thước auto/min-content, chiều rộng lô tối thiểu120px và cuộn ngang cục bộ cho bảng khi nội dung cần thêm chỗ.

| Viewport | Product | Form | Panel phân bổ | Bảng native client/scroll |
| --- | --- | --- | --- | --- |
| 1366 | 225,677 | 612,833 | 433,167 | 399/399 |
| 1440 | 243,208 | 656 | 464 | 429/429 |
| 1600 | 281,115 | 749,333 | 530,667 | 496/496 |
| 1920 | 356,958 | 936 | 664 | 629/629 |
| 2560 | 508,625 | 1309,333 | 930,667 | 896/896 |

Mọi số đo trên theo CSS px; document scroll bằng viewport. Bài GET chỉ trình bày `999999999999999.999` **không POST** kiểm các số cực lớn:1366 bảng399/579, input80/lô120;1920 bảng629/629, input94,7604/lô155,354;2560 bảng896/896, input160/lô331,292. Text nằm trong từng ô, không tràn trang; không dùng bài trình bày đó để tuyên bố đã ghi số cực lớn bằng native. Input của lô initial được focus khi enabled; reduced motion0s đạt.

Backend đạt10 ca/251 assertion duy nhất (8 mới223+2 native28) qua ba lượt lưu riêng: initial10 có4 pass/6 assertion fail; retry6 có5 pass/1 lỗi helper fixture; retry1 pass17. Không đổi sáu app trong các lượt sửa test, không cộng assertion của thử nghiệm thất bại vào tổng pass. Pint7/PHPStan mức7 trên6app, full npm check sau sửa Vue và build CSS-only cuối PASS; asset `StockAdjustment-W_FFkLM3.js`. Xem [bằng chứng ST-012](../evidence/ST-012-light-20261207.md) và [checks](../evidence/ST-012-light-checks-20261207.json).

### Quyền tối thiểu, đường vào và lỗi đọc cuối

Actor chỉ có inventory.adjust+stock.view, không identity/shifts/catalog, mở sidebar/page, tìm lý do và review DELTA−0,001 từ25,5→25,499/lô đầu18→17,999 rồi hủy, không POST. ST-008 native theo đúng bộ lọc đọc HOLD25,5/hai lô: lô đầu18 có latest điều chỉnh−4,5, lô sau7,5 vẫn có latest receipt gốc. Link mã lô thứ hai mở ST-012 đúng site/product/condition/lot2 và focus phân bổ thứ hai; amount/cả hai phân bổ rỗng. CTA header giữ site/product hiện tại, không tự chọn lot_id. Cả focus lô đầu và lô thứ hai đã được kiểm riêng trên input native enabled, không phân bổ tự động.

Snapshot500 mô phỏng khóa confirm và xóa các dòng stale. Retry đọc native SELLABLE0/hai lô0 có proof/focus main, chuyển HOLD đọc mới25,5, không POST. Kết thúc đã xóa fetch/media/viewport overrides, khôi phục full actor và form native HOLD25,5/hai dòng/amount trống. Proof66 bảng cuối giữ đúng một balance cũ thay đổi và cùng1doc/1line/1event/1movement/1result/2audit, không ghi thêm qua các ca này. Số đo nguồn1280 vẫn70/72 như trên; user hot file được giữ nguyên.

UI-STITCH13A `[x]` theo scoped QA Sáng,13B `[ ]`; masterST-012 vẫn `[ ]` và tổng0/89 cặp. Chưa có tuyên bố khớp toàn khung, hoàn tất bản Tối, ST-013 hoặc chứng nhận guard20.000 quy mô production. Full reload trang tạo sau mất quyền ghi vẫn403 dù typed API recovery chỉ cần stock.view; khả năng UI phục hồi qua reload sau mất quyền ghi chưa được đóng. Viewport1280 vẫn là tham chiếu, desktop dùng hết không gian sau sidebar với các control/cột co giãn hợp lý; không có việc/QA mobile CRM. Không có thay đổi schema, truy cập/thay đổi database ứng dụng nguồn hay backup/dọn SQL.
