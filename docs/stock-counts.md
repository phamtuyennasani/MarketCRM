# Hợp đồng kiểm kê và đóng ca kho

B07 triển khai ca `STOCK_ONLY` trên MySQL với migration core. B17 bổ sung điều kiện quỹ cho `STOCK_AND_CASH`; không giả lập đóng quỹ trong lệnh kho hiện tại.

## Quyền và chuyển trạng thái

Đọc chứng từ cần đồng thời `stock.view`, `shifts.view` và phân công điểm hiện tại. Các lệnh mới kiểm tra thêm quyền hành động. Replay kiểm tra quyền đọc hiện tại trước khi trả kết quả cũ, không đòi ca còn mở hoặc quyền ghi cũ.

| Lệnh | Quyền | Điều kiện và kết quả |
|---|---|---|
| BeginStockCount | inventory.count | Ca OPEN, đúng version; chuyển COUNTING và chụp mốc sổ trong cùng transaction |
| SaveStockCount | inventory.count | Phiên DRAFT, đúng version; chỉ sửa số cân, hao hụt mới, lý do, bằng chứng |
| SubmitStockCount | shifts.close.request | DRAFT, tất cả dòng có actual_qty; chuyển SUBMITTED, khóa sửa |
| ReturnStockCount | inventory.adjust | SUBMITTED, bắt buộc lý do; về DRAFT, giữ số đã nhập để sửa |
| ApproveStockCount | inventory.adjust | SUBMITTED, số liệu hợp lệ; APPROVED, lưu approved_version và fingerprint |
| CancelStockCount | inventory.count | Chỉ DRAFT; CANCELLED, ca về OPEN; không phát sinh kho |
| CloseShift | shifts.close | Ca COUNTING và đúng phiên APPROVED/version; ghi kho, snapshot, outbox và CLOSED nguyên tử |

Không bắt buộc hai người khác nhau nếu một tài khoản được cấp đủ quyền. Người nhập, gửi, duyệt và chốt được lưu riêng trong chứng từ/audit. SUBMITTED cần được trả về DRAFT trước khi hủy. APPROVED không còn được sửa trực tiếp.

## Mốc kiểm kê

Mọi lệnh số lượng cùng giữ khóa site rồi shift. Begin chờ lệnh trước hoàn tất, chuyển COUNTING và lấy số dư dưới khóa; lệnh thông thường tới sau bị chặn. Không tạm chuyển ca về OPEN để ghi điều chỉnh.

Tập dòng gồm các lô còn số dư dương tại điểm hoặc có phát sinh trong ca hiện tại, kể cả tồn đã về 0 trong ca; mỗi lô có SELLABLE và HOLD riêng. Balance 0 của lô đã hết từ ca cũ được giữ cho lịch sử, không bắt đếm lại hoặc đưa vào snapshot giá của ca mới. Tồn đầu 0 vẫn có thể kiểm kê và chốt với tập dòng rỗng. Không thêm lô chưa xác minh nguồn qua form kiểm kê.

Máy chủ lưu `source_manifest` với ID sự kiện/chứng từ thật, số dư và version từng balance, tổng phát sinh, số bán và doanh thu tại mốc. UUID v4 hoặc timestamp không làm high-water mark. Sau khi hủy rồi bán tiếp tại cùng thời gian Clock, mốc cũ vẫn giữ nguyên tập sự kiện và tổng đã chụp. Không truy vấn lại toàn bộ chứng từ ca theo timestamp rồi gọi đó là số liệu của mốc cũ.

`source_manifest` và JSON nội bộ không trả thẳng ra API. Resource dùng allowlist; số bán, doanh thu và số đơn yêu cầu thêm `sales.view`. Các liên kết nguồn tiếp tục kiểm quyền tài liệu hiện tại.

## Số cân và phát sinh lúc đóng

| Trường | Quy tắc |
|---|---|
| book_qty | Tồn đã ghi tại Begin, bất biến |
| actual_qty | Kg thực đếm; null là chưa nhập, 0.000 là đã cân và không còn hàng |
| new_waste_qty | Chỉ hao hụt mới phát hiện, từ 0 đến book_qty; cần lý do WASTE |
| expected_qty | book_qty − new_waste_qty, cột generated |
| adjustment_qty | actual_qty − expected_qty; null khi chưa cân, cột generated |
| adjustment_reason_id | Lý do ADJUSTMENT khi chênh khác 0 |
| verification_note | Bắt buộc khi điều chỉnh tăng; người duyệt xác nhận nguồn của lô đã biết |

Hao hụt đã ghi trong ca đã nằm trong book_qty và được hiển thị riêng. Ví dụ tồn sổ 30, đã ghi hao hụt 3: Begin chụp 27. Đếm 24, khai hao hụt mới 2 thì đóng ca ghi WASTE −2 và COUNT_ADJUSTMENT −1; tồn cuối 24.

Close chuyển phiên APPROVED sang POSTING trong transaction hiện tại, không đổi approved_version. Chỉ hai cặp type/source được phép ghi khi COUNTING:

- `WASTE / STOCK_COUNT_WASTE`, nguồn là WasteDocument liên kết phiên đã duyệt.
- `COUNT_ADJUSTMENT / STOCK_COUNT_ADJUSTMENT`, nguồn là InventoryAdjustment liên kết phiên đã duyệt.

Resolver kiểm trạng thái POSTING, người chốt, điểm/ca/kỳ, approved fingerprint và toàn bộ dòng nguồn. Lệnh hao hụt thường `WASTE / WASTE_DOCUMENT` vẫn cần ca OPEN. Mỗi nhóm có lượng khác 0 mới tạo chứng từ/sự kiện; điều chỉnh tổng 0 vẫn giữ các dòng tăng/giảm khác 0. Không tạo sự kiện rỗng khi số cân khớp hoàn toàn.

Nếu một bước ghi sổ, snapshot, outbox, audit hoặc lưu kết quả lỗi, toàn lệnh rollback. Gửi lại cùng operation/key và payload trả biên bản cũ. Key khác sau CLOSED không được chốt lại.

## Biên bản và giá vốn

Biên bản đóng lưu mốc Begin, các dòng thực cân đã duyệt và `close_event_ids` riêng. `cost_snapshot_at` là lúc chốt, tách với `cutoff_at`. Tập lô giá gồm cả lô tồn cuối 0 có phát sinh trong ca.

Mỗi lô giữ PENDING hoặc ID/version/thời gian giá nhìn thấy khi chốt. Giá chưa biết không chặn đóng ca; giá 0 đã xác nhận là KNOWN. Biên bản kho không lưu tiền giá vốn hoặc lợi nhuận. Bổ sung/sửa giá sau đó không viết đè tình trạng giá hoặc fingerprint của biên bản cũ.

Đóng ca không tự đóng kỳ và không lấy calendar lock sau site lock. Việc đóng kỳ tiếp tục qua CloseBusinessPeriod; kỳ CLOSING vẫn chờ từng điểm đóng hoặc xác nhận nghỉ theo hợp đồng B04.

## Kiểm tra và bằng chứng

Xem `tests/Feature/Core/StockCounts`, `tests/Concurrency/Core/StockCounts`, [hợp đồng ảnh private](inventory-images.md) và [tiến độ](implementation-progress.md). Các checkbox và mã nghiệm thu chỉ được cập nhật sau kết quả chạy thật; tài liệu này mô tả hợp đồng triển khai, không tự chứng nhận K1/K2 hoặc cổng CRM đã đạt.
