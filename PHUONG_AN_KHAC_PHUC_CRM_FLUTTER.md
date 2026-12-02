# Phương án khắc phục rủi ro CRM và Flutter

> Tài liệu này đề xuất cách sửa các rủi ro được liệt kê trong `PLAN_RUI_RO_CRM_FLUTTER.md` và làm rõ các quyết định cần đưa vào đặc tả trước khi lập trình.
>
> Nguyên tắc chung: không sửa trực tiếp sổ kho, sổ công nợ hoặc sổ tiền; mọi thay đổi đi qua chứng từ bất biến, có người thực hiện, lý do, quyền hạn, mã yêu cầu và liên kết nguồn.

## 1. Mục tiêu sau khắc phục

Hệ thống cần đạt năm điều kiện nền tảng:

1. Phần 1 có thể chạy độc lập với phần 2, không phụ thuộc bảng quỹ hoặc công nợ.
2. Mỗi số liệu báo cáo có một nguồn chuẩn và một mốc thời gian/phiên bản rõ ràng.
3. Tồn kho, công nợ và tiền mặt không thể bị ghi hai lần hoặc âm do gửi lại, đồng thời hoặc sửa sai.
4. Các nghiệp vụ điều chuyển, trả hàng và hoàn tiền có state machine hoàn chỉnh.
5. Mọi quy tắc quan trọng được bảo vệ ở backend/database và được kiểm thử, không chỉ được mô tả trên giao diện.

## 2. Quyết định P0 phải chốt trước khi code

| ID | Quyết định | Phương án đề xuất |
|---|---|---|
| D-001 | Chốt ca phần 1 | Chỉ kiểm kê kho và khóa giao dịch tồn |
| D-002 | Chốt ca phần 2 | Kiểm kê kho + kiểm đếm quỹ + đối soát tiền/nợ |
| D-003 | Giá vốn trong biên bản ca | Không đưa lãi gộp vào snapshot phần 1; báo cáo giá vốn có `cost_as_of` riêng |
| D-004 | Trả điều chuyển | Dùng resolution type `RETURN_TO_SOURCE` trong workflow điều chuyển, có chứng từ con và API riêng |
| D-005 | Sổ tiền mặt | `cash_events` là sổ tiền mặt; phiếu thu/chi là nguồn nghiệp vụ liên kết, không cộng hai lần |
| D-006 | Trạng thái thanh toán | Tạo settlement state machine riêng, không suy luận từ một vài cột phiếu thu |
| D-007 | Trả hàng và công nợ | Admin xác nhận F/C, nhưng bắt buộc giới hạn, bằng chứng, quyền duyệt và kiểm tra phiên bản |
| D-008 | Kỳ ca | Kỳ ca không chồng lấn; mỗi điểm có state machine riêng trong kỳ chung |

## 3. Phương án sửa phạm vi phần 1 và phần 2

### 3.1 Phần 1 độc lập

Phần 1 chỉ bao gồm:

- danh mục và phân quyền;
- phiếu nhập dự kiến và thực nhận;
- lô, tồn, HOLD/SELLABLE;
- bán hàng và FIFO;
- điều chuyển và đối soát hàng;
- hao hụt, kiểm kê và chốt kho;
- báo cáo số lượng, doanh thu và tồn;
- nháp offline nhưng không chốt giao dịch khi mất mạng.

`POST /shifts/{id}/close` ở phần 1 chỉ kiểm tra:

- phiên kiểm kê đã hoàn tất;
- chênh lệch kho đã được duyệt hoặc có trạng thái cho phép đóng;
- không còn giao dịch tồn đang xử lý;
- các yêu cầu idempotent đang chạy đã kết thúc;
- không có điều kiện khóa kho chưa xử lý.

Không đọc hoặc yêu cầu `cash_sessions`, `cash_counts`, `cash_handovers` hay `customer_site_accounts` khi phần 2 chưa bật.

### 3.2 Phần 2 mở rộng chốt ca

Khi bật phần 2, ca chỉ đóng thành công khi cả hai nhóm hợp lệ:

- chốt kho theo quy tắc phần 1;
- chốt tiền theo phiên quỹ: dự kiến, thực đếm, chênh lệch, lý do và phê duyệt.

Bàn giao tiền là trạng thái riêng sau khi đóng ca. Ca có thể `CLOSED` nhưng `handover` vẫn `PENDING`. Ca sau chỉ được dùng số tiền đã được người nhận xác nhận hoặc nguồn cấp quỹ hợp lệ khác.

## 4. State machine đề xuất

### 4.1 Kỳ ca chung

```text
DRAFT -> ACTIVE -> CLOSED
             \-> CANCELLED nếu chưa có ca hoặc giao dịch
```

Ràng buộc:

- `start_date < end_date`;
- với mặc định hiện tại, `end_date = start_date + 1 ngày`;
- các kỳ không được chồng lấn theo lịch nghiệp vụ;
- không đổi nhãn hoặc ngày sau khi có ca phát sinh;
- chỉ một kỳ `ACTIVE` được dùng làm kỳ hiện hành theo cấu hình.

### 4.2 Ca tại điểm

```text
NOT_OPENED -> OPEN -> COUNTING -> CLOSED
                    \-> OPEN nếu hủy phiên kiểm kê trước khi ghi sổ
```

Khi bật phần 2, bổ sung trạng thái bàn giao riêng:

```text
CLOSED -> HANDOVER_PENDING -> HANDOVER_COMPLETED
                         \-> HANDOVER_DISPUTED
```

Ràng buộc:

- mỗi điểm chỉ có một ca `OPEN` hoặc `COUNTING`;
- không nhận, bán, xuất/nhận điều chuyển hoặc điều chỉnh tồn khi `COUNTING`;
- không mở ca mới nếu ca cũ chưa `CLOSED`;
- nếu bàn giao bắt buộc cho tiền đầu ca, ca mới chỉ mở sau khi có nguồn tiền đã xác nhận;
- nhiều ca trong cùng một kỳ chỉ được cho phép nếu báo cáo và thứ tự nghiệp vụ đã được định nghĩa.

### 4.3 Phiếu trả điều chuyển

Đề xuất dùng một workflow con của `transfer_resolutions`:

```text
OPEN -> PENDING_SOURCE_CONFIRMATION -> PENDING_DESTINATION_CONFIRMATION
     -> POSTED -> CLOSED
```

Các loại resolution tối thiểu:

```text
RECEIVE_SHORT
RECEIVE_EXTRA_UNVERIFIED
RETURN_TO_SOURCE
TRANSIT_WASTE
DISPATCH_CORRECTION
RECLASSIFY_INVENTORY_ADJUSTMENT
```

`RETURN_TO_SOURCE` phải ghi:

- transfer và transfer line gốc;
- lô, sản phẩm và lượng trả;
- điểm gửi/điểm nhận;
- người lập, người gửi trả, người nhận lại;
- ca và kỳ ca ở từng đầu;
- lượng TRANSIT giảm;
- lượng tồn tại nguồn chỉ tăng khi nguồn xác nhận nhận lại;
- idempotency key riêng;
- chứng từ liên kết với chênh lệch gốc.

API đề xuất:

```text
POST /transfers/{id}/resolutions
POST /transfers/{id}/returns
POST /transfers/{id}/returns/{returnId}/receive
GET  /transfers/{id}/resolutions
```

Có thể gộp hai endpoint POST nếu muốn, nhưng loại xử lý phải được biểu diễn rõ trong payload và database.

## 5. Phương án giá vốn và báo cáo sau chốt

### 5.1 Tách ba loại thời điểm

Mỗi giá vốn cần phân biệt:

- `cost_recorded_at`: thời điểm người dùng chốt giá;
- `cost_effective_version`: phiên bản giá hiện hành của lô;
- `report_cost_as_of`: mốc giá vốn mà báo cáo chọn để tính.

`fifo_at` chỉ phục vụ thứ tự hàng, không được dùng thay cho thời điểm định giá.

### 5.2 Hai chế độ báo cáo

**Biên bản đã chốt:** giữ nguyên số lượng, doanh thu, hao hụt, điều chuyển và trạng thái tại mốc đóng ca. Nếu chưa có giá nhập, hiển thị giá vốn chưa đầy đủ.

**Báo cáo sau đối soát:** được tính lại theo giá vốn có hiệu lực đến `as_of`; phải hiển thị phiên bản giá, thời điểm tính và số lô còn thiếu giá.

Khuyến nghị không đưa lãi gộp vào snapshot chốt ca phần 1. Nếu phần 2 cần lãi gộp trong biên bản, phải lưu `cost_version_id` cho từng dòng giá vốn tại mốc chốt.

### 5.3 Hạn bổ sung giá

Dùng ngày nghiệp vụ UTC+7 làm nguồn:

```text
cost_due_date = business_received_date + configured_calendar_days
```

Lưu cả:

- ngày nhận nghiệp vụ;
- timestamp UTC;
- múi giờ cấu hình;
- số ngày cấu hình đã dùng;
- người thay đổi cấu hình.

Không tính lại hạn cũ khi cấu hình mới thay đổi.

## 6. Phương án settlement và công nợ

### 6.1 Trạng thái thanh toán của đơn

Tạo bảng hoặc aggregate `sale_settlements` với các trạng thái:

```text
NOT_APPLICABLE
UNPAID
PARTIALLY_PAID
PAID
CORRECTION_PENDING
```

Quy tắc:

- khách lẻ phải chuyển thẳng sang `PAID` khi chốt;
- khách sỉ có thể `UNPAID`, `PARTIALLY_PAID` hoặc `PAID`;
- phần thiếu của đơn tạo `SALE_CREDIT`;
- thu nợ sau này không đổi trạng thái lịch sử của đơn thành đã thanh toán;
- trạng thái đơn bán và trạng thái thanh toán là hai aggregate khác nhau.

### 6.2 Ràng buộc phiếu thu

`CHECKOUT`:

- phải có sale;
- có thể không có customer nếu là khách lẻ;
- khách sỉ phải có customer và account READY;
- `CURRENT_SALE` phải bằng phần tiền thu cho đơn mới;
- tổng phiếu bằng tiền khách đưa trừ tiền thừa.

`DEBT_COLLECTION`:

- bắt buộc customer và site;
- không có sale;
- chỉ giảm công nợ tại đúng site;
- không tạo doanh thu hoặc số đơn;
- tiền vượt số nợ phải trả lại, không tạo số dư âm hoặc trả trước.

### 6.3 Xử lý trả hàng có công nợ

Gọi:

```text
R = giá trị phần hàng trả được xử lý
F = phần xác nhận đã thanh toán, lập nghĩa vụ hoàn
C = phần xác nhận chưa thanh toán, giảm công nợ
```

Bắt buộc:

```text
F >= 0
C >= 0
F + C = R
refund_amount = F
debt_cancel_amount = C
```

Giới hạn:

- tổng giá trị trả không vượt phần bán chưa trả/đảo;
- tổng `debt_cancel_amount` không vượt phần nợ lúc mua còn hợp lệ sau sửa sai;
- không vượt số dư công nợ hiện tại tại đúng điểm;
- nếu vượt, giữ `PENDING_REVIEW`, không tự đổi phần giảm nợ thành hoàn tiền;
- hồ sơ thiếu căn cứ phải yêu cầu admin bổ sung, không tự chốt.

## 7. Phương án sổ tiền mặt

### 7.1 Nguồn chuẩn

- `payment_receipts`: chứng từ thu nghiệp vụ.
- `refund_payouts`: chứng từ chi hoàn.
- `cash_events`: sổ tiền mặt duy nhất dùng để tính quỹ.
- `cash_counts`: ảnh chụp kiểm đếm tại mốc khóa.
- `cash_handovers`: giao nhận quyền giữ tiền sau khi đếm.

Mỗi phiếu thu/chi thành công tạo đúng một nhóm `cash_events` tương ứng trong cùng transaction. Báo cáo quỹ chỉ đọc `cash_events`, không cộng trực tiếp lại `payment_receipts`.

Báo cáo doanh thu và công nợ đọc `sales`, `receipt_components` và `receivable_entries`, không đọc số dư quỹ để suy ngược doanh thu.

### 7.2 Công thức quỹ

```text
expected_cash_end =
    opening_cash_received
  + customer_cash_retained
  + fund_in_received
  - refund_cash_paid
  - fund_out_delivered
```

Trong đó `customer_cash_retained` đã trừ tiền thừa ngay tại phiếu thu. Không trừ tiền thừa lần thứ hai.

Sửa phiếu thu:

- nếu phiên quỹ còn mở, cập nhật nguồn hiệu lực đúng một lần;
- nếu phiên quỹ đã đóng, tạo adjustment/audit reference, không giả lập dòng tiền mới;
- nếu phát sinh nghĩa vụ trả khách, tạo `refund_obligation`; chỉ khi giao tiền thật mới tạo cash outflow.

## 8. Phương án tồn đầu kỳ và chuyển đổi

Mỗi điểm có trạng thái go-live riêng:

```text
NOT_READY -> OPENING_IN_PROGRESS -> READY_TO_OPERATE
```

`OPENING` chỉ được ghi khi điểm chưa có giao dịch vận hành. Khóa theo `site_id`, không khóa toàn bộ hệ thống.

Ràng buộc:

- một nguồn OPENING chỉ post một lần;
- gửi lại cùng mã trả chứng từ cũ;
- mã khác nhau vẫn bị chặn bằng unique business key;
- sau `READY_TO_OPERATE`, mọi sửa sai đi qua inventory adjustment;
- nếu bốn điểm go-live khác ngày, mỗi điểm vẫn có OPENING và kỳ ca riêng trong phạm vi được phép.

## 9. Phương án bảo vệ offline

Flutter chỉ lưu cục bộ:

- dữ liệu đọc gần nhất có thời hạn;
- nháp bán chưa chốt;
- metadata cần để hiển thị lại màn hình.

Không lưu offline kết quả “đã chốt” nếu server chưa trả kết quả. Khi mất phản hồi, ứng dụng phải tra `request_key` trước khi gửi lại.

Biện pháp bắt buộc:

- mã hóa dữ liệu nhạy cảm trong SQLite hoặc mã hóa lớp dữ liệu;
- token ở secure storage;
- xóa hoặc khóa dữ liệu của tài khoản cũ khi logout/thu hồi thiết bị;
- nháp gắn với `user_id` và `site_id`;
- test đổi tài khoản trên cùng thiết bị;
- không hiển thị giá vốn hoặc dữ liệu khách ngoài quyền trong cache.

## 10. Phương án state machine cho trả tiền

### Payment receipt

```text
DRAFT -> RECEIVED -> POSTED
                  \-> CORRECTION_PENDING -> POSTED_WITH_CORRECTION
```

Không cho chuyển thẳng từ `DRAFT` sang báo cáo thực thu.

### Refund obligation

```text
NONE -> APPROVED_PENDING_PAYOUT -> PARTIALLY_PAID -> SETTLED
                                   \-> CANCELLED_BY_CORRECTION
```

`APPROVED` không có nghĩa là đã chi tiền. Chỉ `refund_payouts` thành công mới làm giảm quỹ.

### Cash handover

```text
DRAFT -> SENT -> ACCEPTED
              \-> PARTIALLY_ACCEPTED
              \-> DISPUTED
```

Một nguồn bàn giao chỉ được dùng mở quỹ ca sau một lần.

## 11. Thứ tự triển khai đề xuất

### Giai đoạn 0 — Chốt hợp đồng

Đầu ra:

- state machine ca, kỳ, quỹ, thanh toán, trả hàng và điều chuyển;
- ERD có constraint;
- công thức báo cáo;
- ma trận quyền;
- quyết định P0 được phê duyệt.

Không viết giao diện trước khi hoàn thành giai đoạn này.

### Giai đoạn 1 — Vertical slice kho

Chỉ triển khai một sản phẩm, một nhà cung cấp, hai điểm và một kỳ ca:

- nhận hai lần tạo hai lô;
- bán FIFO qua hai lô;
- sổ kho và số dư;
- chốt kho phần 1;
- request key và khóa đồng thời.

Điều kiện đạt: sổ kho khớp sau mọi AC cơ bản.

### Giai đoạn 2 — Điều chuyển

Bổ sung:

- dispatch;
- transit;
- receive một hoặc nhiều lần;
- receive thiếu/thừa;
- `RETURN_TO_SOURCE`;
- đối soát liên kết.

Chỉ mở rộng sang bốn điểm sau khi hai điểm chạy đúng cả luồng đủ, thiếu, thừa và trả nguồn.

### Giai đoạn 3 — Giá vốn và báo cáo

Bổ sung:

- cost versions;
- hạn giá theo ngày nghiệp vụ;
- báo cáo snapshot và as-of;
- job tính lại có kiểm tra version;
- test lô đã bán hết, đã chuyển và chưa có giá.

### Giai đoạn 4 — Flutter offline

Bổ sung sau khi API phần kho ổn định:

- cache có quyền;
- nháp bán;
- request lookup;
- retry an toàn;
- xử lý stale preview;
- logout và thu hồi thiết bị.

### Giai đoạn 5 — Phần 2 thanh toán và công nợ

Thứ tự:

1. opening receivables và account READY;
2. sổ công nợ;
3. thu độc lập;
4. bán kèm thu tiền;
5. quỹ và kiểm đếm;
6. trả hàng, giảm nợ và nghĩa vụ hoàn;
7. chi hoàn và bàn giao;
8. báo cáo sau đối soát.

## 12. Kịch bản kiểm thử bổ sung

Các test sau cần bổ sung vào AC/CN hiện có:

| Mã | Tình huống | Kết quả bắt buộc |
|---|---|---|
| FIX01 | Đóng ca phần 1 khi chưa bật phần 2 | Chỉ kiểm tra kho, không yêu cầu phiên quỹ |
| FIX02 | Đóng ca phần 2 khi quỹ còn chờ bàn giao | Ca có thể đóng nhưng handover pending; ca sau không dùng tiền chưa nhận |
| FIX03 | Bổ sung giá sau khi ca đã khóa | Snapshot tồn/doanh thu không đổi; báo cáo giá vốn ghi rõ cost version |
| FIX04 | Gửi trả điều chuyển rồi gửi lại cùng request key | Một chứng từ trả và một lần giảm TRANSIT |
| FIX05 | Hai request khác mã cùng trả một lượng điều chuyển | Chỉ một request thành công; request còn lại bị giới hạn |
| FIX06 | Phiếu DEBT_COLLECTION không có khách | HTTP 422, không tạo tiền hoặc entry |
| FIX07 | CHECKOUT khách sỉ không có customer | HTTP 422, không tạo đơn hoặc công nợ |
| FIX08 | `confirmed_paid_amount` khác `refund_amount` | Từ chối transaction |
| FIX09 | Kỳ ca chồng lấn | Không cho ACTIVE đồng thời |
| FIX10 | Hai ca cùng điểm cùng trạng thái OPEN | Constraint/transaction từ chối một ca |
| FIX11 | Trả hàng với C lớn hơn nợ hiện tại | Giữ pending review, không giảm nợ âm |
| FIX12 | Sửa phiếu thu sau khi quỹ đã đóng | Không tạo cash outflow giả; tạo liên kết đối soát |
| FIX13 | Đổi tài khoản trên thiết bị có nháp cũ | Không nhìn thấy hoặc gửi được nháp của người cũ |
| FIX14 | Job giá vốn cũ chạy sau job giá mới | Không ghi đè phiên bản giá mới |
| FIX15 | Điểm 2 chưa go-live nhưng điểm 1 đã vận hành | Cho phép OPENING riêng điểm 2, không ảnh hưởng điểm 1 |

## 13. Tiêu chí go/no-go

### Không được pilot nếu còn một trong các điều kiện sau

- Có thể ghi tồn âm hoặc ghi một giao dịch hai lần.
- Chưa xác định nguồn chuẩn của sổ tiền mặt.
- Chưa có workflow trả điều chuyển.
- Chưa chốt snapshot giá vốn.
- Chưa có quyền và constraint cho trả hàng/giảm nợ.
- Chưa có test mất phản hồi sau khi server đã commit.
- Chưa có cách khôi phục database, file ảnh và lịch sử chứng từ.

### Có thể pilot hai điểm khi

- AC phần nhận, bán, FIFO, điều chuyển, giá và chốt kho đạt.
- FIX01–FIX05, FIX09, FIX10, FIX13 và FIX14 đạt.
- Sổ kho đối chiếu được theo từng lô và từng điểm.
- Người vận hành đã được đào tạo về nhãn lô, hàng HOLD, hàng TRANSIT và mất mạng.

### Có thể mở phần 2 khi

- Tài khoản khách tại điểm đều có trạng thái `READY` hoặc được chặn rõ.
- Sổ công nợ khớp số dư đầu, tăng, giảm và cuối kỳ.
- Tiền giữ lại khớp hai cấu phần thu.
- Tiền hoàn đã chi khớp nghĩa vụ và cash events.
- Chốt quỹ, bàn giao và gửi lại không nhân tiền.
- CN01–CN56 cùng các test bị ảnh hưởng của phần 1 đều đạt.

## 14. Kết luận

Phương án an toàn nhất là triển khai theo vertical slice phần 1, khóa chặt sổ kho và kỳ ca trước, sau đó mới thêm điều chuyển nâng cao, offline và phần thanh toán. Không nên xử lý các rủi ro P0 bằng quy ước giao diện hoặc hướng dẫn miệng; chúng phải trở thành state machine, constraint, transaction boundary và test nghiệm thu trong mã nguồn.
