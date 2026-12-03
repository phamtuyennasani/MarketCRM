# Trả hàng đang chuyển về nguồn — B10.01–B10.03

Đây là phần mở rộng B09 bằng migration `2026_12_02_180000_create_transfer_return_tables.php`. Migration M07 đã áp dụng được giữ nguyên. B10.04–.07 đã bổ sung [đối soát21/20kg](transfer-compensations.md) bằng migration190000; [bằng chứng hoàn tất local B10](evidence/B10-compensation-20261202.md) ghi kết quả và giới hạn. Cả180000/190000 là phần mở rộng nhóm core điều chuyển, không phải schema tiền M08 của plan.

B19: ca thao tác nhận đúng hai chế độ `STOCK_ONLY|STOCK_AND_CASH`; hai đầu được khác chế độ. Trả nguồn và đóng phần chưa nhận chỉ thay đổi lượng/reservation kho, không phát sinh chi hoàn, cash event hoặc nợ. Điều kiện OPEN/version/căn cứ/quyền sau wait giữ nguyên. [Bằng chứng ca tiền](evidence/B19-transfer-modes-20261203.md).

## Số lượng và chứng từ

Một `transfer_resolutions` loại `RETURN_TO_SOURCE` gắn một dòng điều chuyển và một khai báo thiếu SHORT. Chỉ điểm đích có quyền đối soát lập trả trong ca mở. Mã phiếu ổn định, người giao, lý do, ca và kỳ được lưu. Mã phiếu duy nhất trên dòng gốc, kể cả yêu cầu có idempotency key khác.

`qty = received_qty + reserved_qty + released_qty`. Lượng còn dành được suy và kiểm từ các chứng từ con, so lại với cache; không tin số đếm do client gửi. Lập trả chỉ dành lượng, không tạo stock event. Lượng TRANSIT tự do bằng lượng còn chuyển trừ tổng lượng dành. Nhận thường, lập trả khác và hao hụt không dùng được phần dành; phân bổ giải quyết SHORT cũng loại phần dành của từng chênh lệch.

Nguồn nhận từng lần cân bằng `receipt_ref` ổn định, duy nhất trong hồ sơ. Mỗi lần có số kg net và tình trạng SELLABLE/HOLD, ca/kỳ/người nhận riêng. Typed stock source kiểm lại nguồn, quyền, ca, phần dành và toàn cặp movement trước khi `PostStockEvent` ghi giảm TRANSIT/tăng đúng lô tại nguồn. Tất cả cùng request result, audit và outbox trong transaction của CommandRunner. Giữ nguyên lô và FIFO gốc.

Ví dụ xuất20kg, đích nhận19kg và lập trả1kg: đích19, TRANSIT1, reserved1. Nguồn cân0,4 rồi0,6kg có hai receipt_ref: nguồn tăng1, TRANSIT0, reserved0. Replay trả lại chứng từ gốc sau kiểm quyền đọc hiện tại; không cần ca cũ còn mở và không cộng kho lại.

## Đóng phần chưa nhận

Điểm nguồn xác minh số chưa nhận và căn cứ, tạo confirmation bất biến. Confirmation lưu fingerprint nguồn, phiên bản hồ sơ, số đã nhận/còn dành, ca và phiên bản ca. Xác nhận không đổi lượng hoặc phiên bản nguồn nên không tự làm mất hiệu lực chính nó.

Điểm đích ghi lý do và chọn confirmation để đóng. Server kiểm lại fingerprint, phiên bản, lượng, ca nguồn còn mở đúng phiên bản, trạng thái nguồn và quyền hiện tại của người đã xác minh. Nếu có lần nhận mới, thay ca, kiểm kê hoặc thu hồi quyền, cần nguồn xác minh lại. Đóng có chứng từ liên kết confirmation và hồ sơ; chưa nhận lần nào thì CANCELLED, đã nhận một phần thì CLOSED_WITH_REMAINDER.

Nếu đã nhận0,4kg rồi đóng0,6kg, lượng0,6 vẫn ở TRANSIT và SHORT chưa giải quyết. Chỉ giải phóng reservation để tiếp tục nhận thường, lập trả mới hoặc ghi hao hụt có căn cứ. Không tự tăng kho nguồn, không xóa chênh lệch và không coi toàn chuyến hoàn tất.

## API và CRM

Các API dưới `/api/v1` dùng auth/device, quyền hiện tại và Idempotency-Key như B09. Mọi command có `version` của transfer và `expected_shift_id`; command sau lập có thêm `resolution_version`.

| API | Thao tác |
|---|---|
| POST `/transfers/{transfer}/resolutions` | CreateTransferReturn: type, code, transfer_line_id, discrepancy_id, qty, handed_over_by, reason |
| GET `/transfers/{transfer}/resolutions/{resolution}` | Cùng snapshot: phiếu gốc, hồ sơ trả, các receipt/event, confirmations và closure |
| POST `…/{resolution}/receipts` | ReceiveTransferReturn tại nguồn: receipt_ref, qty, condition, notes |
| POST `…/{resolution}/confirm-remainder` | ConfirmTransferReturnRemainder tại nguồn: proof_note |
| POST `…/{resolution}/close-remainder` | CloseTransferReturnRemainder tại đích: confirmation_id, reason |

Registry tra kết quả có4operation: `transfers.return.create`, `transfers.return.receive`, `transfers.return.confirm-remainder`, `transfers.return.close-remainder`. Lookup kiểm actor, điểm và nguồn chứng từ hiện tại; kết quả là snapshot lệnh gốc, trạng thái hiện tại đọc bằng GET detail.

CRM mở từ phiếu điều chuyển → Trả hàng về nguồn. Hồ sơ có liên kết phiếu gốc/chênh lệch, ca lập/nhận trong quyền xem, lịch sử cân, xác minh và đóng dư. API trả stock_event_id từng receipt để truy vết; CRM chưa có trang chi tiết stock event riêng. Form giữ mã phiếu/lần cân khi chưa rõ kết quả, cho tra hoặc thử lại cùng yêu cầu. Khi nguồn thay đổi cần đọc lại và kiểm tra nội dung; mất mạng không chốt offline.

## Ràng buộc và phạm vi

- Các lệnh khóa cùng hai Site theo thứ tự, ca thao tác, transfer và dòng nguồn, rồi hồ sơ/chênh lệch; nhận thường và hao hụt dùng cùng nguồn khóa.
- FK composite giữ đúng dòng/lô/sản phẩm/SHORT/hai điểm/ca; CHECK giữ trạng thái và phương trình kg; unique giữ mã phiếu, lần cân và một closure trên hồ sơ.
- Mọi lỗi trong stock/audit/outbox làm rollback cả lệnh. Retry deadlock thuộc outer CommandRunner, không lồng transaction vào public action.
- Safe down từ chối khi đã có lịch sử trả hoặc typed stock event. Không reset development database để thử migration.
- Đây là trả lượng còn TRANSIT. Hàng đã nhận vào SITE đích muốn gửi ngược phải dùng điều chuyển mới.
