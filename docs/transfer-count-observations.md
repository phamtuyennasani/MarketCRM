# B09 — TRANSIT, báo cáo kho và hàng quan sát trong kiểm kê

Phần này mô tả source đã triển khai; kết quả dưới đây chỉ chứng minh engine/query/count trong phạm vi được nêu, chưa thay thế nghiệm thu toàn bộ điều chuyển B09.

## Vị trí và phạm vi ghi sổ

`StockLocation` có hai kiểu: SITE thuộc một điểm, TRANSIT thuộc một phiếu và không có `site_id`. `StockMovement.site_id` vẫn là điểm chịu trách nhiệm của phát sinh/ca, không có nghĩa hàng đang nằm tại SITE đó. Dispatch ghi cặp SITE−/TRANSIT+ trong ca nguồn; receipt ghi TRANSIT−/SITE+ trong ca đích.

`PostStockEvent` chỉ cho TRANSIT đối với ba cặp event/source đã có resolver nguồn thật:

| Event | Source |
|---|---|
| TRANSFER_DISPATCH | TRANSFER |
| TRANSFER_RECEIPT | TRANSFER_RECEIPT |
| TRANSIT_WASTE | TRANSFER_TRANSIT_WASTE |

Caller không được gửi `location_type` hoặc cờ bypass. Sau khi resolver chứng minh source, engine khóa location và tự ghi type. Composite FK bảo đảm type khớp location; generated `site_location_id` giữ ràng buộc SITE đúng điểm, còn ca/kỳ vẫn được ràng buộc theo điểm chịu trách nhiệm. Nguồn thường không được dùng TRANSIT. Không có ngoại lệ COUNTING mới.

## Báo cáo

`InventoryQuery` lọc SITE rõ ràng cho balances, availability, movements, lịch sử `as_of` và phạm vi đọc lot tại điểm. Cặp dispatch không được tự triệt tiêu trong báo cáo tồn nguồn.

Market đọc trong cùng `ReadSnapshot`, trả `sites[]` chỉ chứa các SITE thật và thêm:

- `transit.sellable_qty`, `transit.hold_qty`, `transit.updated_at`: lượng đang vận chuyển tổng hợp theo sản phẩm.
- `system_stock_qty`: tổng SITE + TRANSIT đã ghi sổ, giữ decimal string.

Không đưa hàng quan sát EXCESS vào `stock_balances` hoặc tổng đã ghi sổ. Projection toàn chợ vẫn không có danh tính lô, nhà cung cấp, source hay giá vốn.

`StockCountBook` chỉ dùng SITE cho tập dòng đếm, tổng movement tại điểm và `source_manifest`. Trách nhiệm trung chuyển của ca được chụp riêng trong `cutoff_totals.transit_responsibility_movements` và `transit_source_manifest` bằng IDs thật. `crm:reconcile-inventory` tiếp tục đối chiếu mọi location; không lọc bỏ TRANSIT.

## Kiểm kê có hàng quan sát EXCESS

`StockCountObservations` chạy dưới Site lock, chụp các discrepancy EXCESS/OPEN còn unresolved tại điểm nhận. Manifest giữ ID, version, transfer/line, lot, vị trí quan sát và lượng unresolved; không tự gán condition SELLABLE hoặc HOLD cho hàng chưa xác minh.

Mỗi lot liên quan có một `stock_count_physical_lots` gồm `excluded_qty` và `observation_manifest` frozen, `physical_qty` có thể chưa nhập và `separation_confirmed`. Lot chỉ có observation vẫn được mở hai dòng đếm SITE với book 0.

Save nhận `physical_lots[{lot_id,physical_qty,separation_confirmed}]`; không nhận excluded/source manifest từ client. Khi có observation, request legacy chỉ gửi actual phải bị từ chối. Draft có thể giữ số cân chưa đầy đủ, nhưng Submit/Approve/Close cần đủ số cân và xác nhận đã nhận diện/tách riêng hàng quan sát. Server kiểm:

```text
raw physical >= frozen excluded
SUM(actual SELLABLE/HOLD của lot) = raw physical − frozen excluded
```

`actual_qty` giữ nghĩa lượng đối chiếu book; generated adjustment và công thức snapshot chốt không thay đổi. Ví dụ book 20, EXCESS 1, cân toàn bộ 21 thì actual hợp lệ là 20, không tạo điều chỉnh tăng 1.

Save/Submit/Approve/Close kiểm lại manifest và frozen exclusion; approval fingerprint chứa toàn bộ physical inputs. Khi nguồn hoặc phần loại trừ khác mốc, trả `STOCK_COUNT_OBSERVATIONS_CHANGED`, giữ sổ và yêu cầu hủy bản nháp để bắt đầu lại. Close copy các physical rows vào `shift_close_snapshots.physical_lots`; biên bản cũ NULL đọc thành danh sách rỗng, biên bản đã đóng không tính lại từ discrepancy hiện tại.

API/CRM hiển thị số cân toàn bộ, phần loại trừ và vị trí cần tách riêng. `PhysicalCountResource` chỉ trả source IDs khi người đọc hiện còn `transfers.view` tại điểm; không trả nguyên manifest nội bộ.

## Kiểm chứng đã chạy

- `TransferObservationsTest` 7 ca: Begin/Save/Submit/Approve/Close thật; 21−1=20; observation-only lot; actual-only legacy/forged exclusion bị chặn; draft và xác nhận tách riêng; nguồn/version thay đổi; fingerprint; API/Livewire/current source ACL.
- `TransitBoundaryTest` 2 ca: ordinary test source có proof vẫn không được dùng TRANSIT; không nhận caller `location_type`; SITE type được engine tự ghi.
- `TransitQueriesTest` 1 ca: fixture ledger riêng để kiểm SITE/current/as_of/market totals, cutoff không triệt tiêu và reconcile. Fixture query này không được dùng làm bằng chứng dispatch/receipt action thật.
- Full profile: **10/104 PASS**, `backend/storage/logs/b09-engine-count-full-junit.xml`, 171.410 giây. Lượt core đầu có 8 ca pass, 2 lỗi assertion gọi trùng tên relation `InventoryAdjustment::count`; đã đổi sang `query()->count`, targeted core **2/24 PASS**, `b09-engine-count-core-targeted-junit.xml`. Chưa ghi toàn bộ core 10 bản cuối đạt.
- Owned app/model/factory PHPStan: **0 lỗi**; Pint đạt. View cache và lint 616 compiled views đạt tại lượt kiểm tra.

## Phần còn chờ ở lần bàn giao B09

Đã dừng mở rộng code để cập nhật checklist và bàn giao bản B09 đang triển khai. Không có harness điều chuyển dở dang: thư mục `tests/Concurrency/Core/Transfers` chưa được tạo. Chưa chạy concurrency B09; các kết quả concurrency B08 không thay thế được bằng chứng này.

- Chạy lại toàn bộ 10 ca engine/query/count bản cuối trên core và các regression bị ảnh hưởng sau khi source/actions ổn định.
- Kiểm chứng AC13 bằng Sale và Dispatch thật, cả hai thứ tự. Bổ sung hai receipt tranh phần cuối; receipt/Begin hai thứ tự; waste/receipt tranh TRANSIT tự do; hai dispatch ngược chiều; thu hồi quyền ghi khi inspection hoặc receipt chỉ có EXCESS đang đợi Site lock. Cần hai process/connection thật, bằng chứng PROCESSLIST và đối chiếu claim/audit/outbox/ledger/reconcile sau kết thúc.
- Điều tra giả thuyết `CommandRunner` INSERT `request_results` có FK tới Site trước khi handler khóa hai Site theo thứ tự. Hai lệnh ngược chiều có thể giữ khóa FK ở hai đầu rồi tranh khóa cập nhật. Hiện mới có nhận xét từ source, **chưa có tái hiện deadlock 1213 hoặc bằng chứng retry thực tế**; không coi đây là lỗi đã được chứng minh hoặc đã sửa. Chưa thay đổi Runner.
- Hoàn tất bằng chứng báo cáo AC37 từ dispatch/receipt thật trong cùng snapshot, browser và kiểm tra chung. Chưa đóng B09.K1/B09.K2 hoặc nghiệm thu toàn B09 bằng các test giới hạn của tài liệu này.

Các lớp test có business history M07 dùng `Tests\Support\UsesCommittedTransferDatabase`: `TestDatabaseGuard` trước migrate:fresh setup/cleanup trên database test riêng. Production down vẫn từ chối xóa lịch sử; không đổi guard để làm test xanh. Regression các module cũ và source/actions/concurrency/browser điều chuyển được ghi riêng khi thực chạy.
