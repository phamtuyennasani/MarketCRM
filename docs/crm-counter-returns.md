# Khách trả hàng ngay tại sạp, không chờ Admin duyệt

Quyết định ngày 04/12/2026: trả hàng thường được xử lý khi khách đang ở sạp, nên **nhân viên có quyền phải hoàn thành nhận trả và xử lý tiền/nợ ngay trên Flutter tại sạp đã bán**, không chờ Admin duyệt trên CRM. Tài liệu này thay yêu cầu Admin xác nhận tài chính trước mọi lần trả/hủy đơn trong plan cũ. Đây là cập nhật thiết kế, **chưa sửa hoặc nghiệm thu runtime**.

## Trải nghiệm tại sạp

1. Nhân viên mở đơn gốc, chọn sản phẩm và số kg khách thực trả; cho trả toàn bộ hoặc một phần của một hay nhiều sản phẩm. Ghi tình trạng hàng, lý do và bằng chứng nếu có. Sạp khác không nhận/hoàn thay.
2. Flutter hiển thị giá trị trả theo dòng bán gốc, số còn được trả, thông tin đã thu/ghi nợ, số dư khách tại sạp và phần tiền hoàn/giảm nợ để nhân viên xác nhận theo quyền. Không phải gửi hồ sơ chờ Admin.
3. Nhân viên xác nhận nhận hàng và tài chính ngay trong cùng luồng trên app. Backend kiểm quyền/sạp/nguồn/phiên bản, ghi nhận kho, giảm doanh thu đúng một lần, giảm nợ hợp lệ và lập khoản phải hoàn nếu có. Hàng tốt về đúng lô/FIFO, hàng cần kiểm tra vào HOLD, hàng hỏng nhận rồi hao hụt liên kết; không nhập lại hoặc trừ hàng hai lần.
4. Khi giao tiền thật, nhân viên xác nhận chi tiền mặt; phiếu chi, quỹ và số còn phải hoàn cập nhật đúng một lần. Có thể hoàn đủ ngay trong lượt trả hoặc chi nhiều lần khi có nguồn quỹ hợp lệ. Thiếu quỹ, ca khóa hoặc mất mạng không được ghi đã hoàn; giữ rõ trạng thái còn phải chi/unknown và tra cứu cùng mã yêu cầu. Đây là điều kiện vận hành, không phải bước chờ Admin duyệt.

## Quy tắc tiền giữ nguyên trong lượt đổi kênh

Bỏ người duyệt Admin không tự thay chính sách tiền đã có. Giữ công nợ cộng dồn theo khách/sạp, không tự phân bổ các lần thu nợ vào từng đơn hoặc chia thanh toán theo tỷ lệ từng sản phẩm. Nhân viên có quyền tại sạp xác nhận phần đã thanh toán được hoàn tiền F và phần thực còn nợ được giảm C, có căn cứ/ghi chú; **F >= 0, C >= 0, F + C = giá trị hàng trả**. Đơn trả một phần/đã thanh toán một phần không tự ưu tiên cấn nợ hoặc suy F/C từ số dư tổng.

- Đơn đã trả đủ: hoàn tiền phần hàng trả, giữ nguyên nợ của các đơn khác.
- Đơn chưa trả: giảm phần nợ thực còn của giá trị hàng trả, không phát tiền mặt cho phần chưa thanh toán.
- Đã trả một phần hoặc đã thu nợ về sau: nhân viên xác nhận F/C tại sạp từ căn cứ hiện có. Giới hạn theo lượng/giá trị còn được trả, phần thanh toán/nợ hợp lệ của đơn sau sửa sai, các lần đã xử lý và số dư nợ thực tại sạp. Thiếu căn cứ thì thể hiện ngoại lệ cần đối chiếu, không tự đoán hoặc đổi phần giảm nợ thiếu thành tiền hoàn.

Nếu sau đó chốt quy tắc tự động khác cho trường hợp thanh toán một phần, phải cập nhật chính sách và ca nghiệm thu riêng; quyết định không chờ Admin không tự cho phép đổi sang ưu tiên cấn tổng nợ của khách.

### Ví dụ của người dùng

Đơn Su su 200.000đ + cà chua 300.000đ = 500.000đ; trả toàn bộ Su su thì giá trị trả **200.000đ**, cà chua còn 300.000đ. Đơn gốc vẫn lưu 500.000đ và có phiếu trả 200.000đ liên kết.

| Thanh toán đã xác minh | Xử lý ngay tại sạp |
|---|---|
| Đã trả đủ 500.000đ | Nhân viên hoàn 200.000đ, không giảm nợ đơn khác |
| Chưa trả, phần nợ còn đủ | Nhân viên xác nhận giảm nợ 200.000đ; phần nợ của đơn còn 300.000đ |
| Đã trả 250.000đ | Nhân viên xác nhận phần hoàn/giảm nợ của 200.000đ tại sạp theo căn cứ; không phải đợi Admin hoặc tự chia 50/50 |

## CRM và quyền

CRM có danh sách/chi tiết trả hàng theo sạp, khách, đơn, sản phẩm/kg, giá trị trả, tình trạng hàng, số giảm nợ, số phải hoàn/đã chi/còn lại, người thao tác/thời gian/lý do và lịch sử nguồn. Admin giám sát, đối soát, truy vết và sửa sai bằng chứng từ quản lý theo quyền; không có nút duyệt thường lệ để nhân viên được tiếp tục trả, và CRM không nhận hàng hoặc chi tiền hộ tại sạp.

Nhân viên vẫn cần quyền nhận trả, xác nhận tài chính và chi hoàn tại chính sạp được phân công; không phải mọi tài khoản đều mặc nhiên được hoàn tiền. Thiết kế ACL/role/API cần cho phép nhân viên được phân quyền hoàn thành luồng tại sạp mà không yêu cầu role Admin. Sửa sai quản lý sau giao dịch và hoàn tiền thừa do sửa phiếu thu là nghiệp vụ riêng, không tự bỏ các phê duyệt đó.

## Hợp đồng, dữ liệu và nghiệm thu cần bổ sung

- Thiết kế preview/confirm tài chính tại sạp và kết quả hiển thị trong cùng luồng nhận trả; bỏ điều kiện Admin/PENDING_REVIEW bắt buộc. Tên route/status mới phải được chốt theo source, không chỉ nới Policy hoặc tự gắn Admin vào nhân viên. Nếu dùng nghĩa vụ hoàn, phải được xác lập bởi xác nhận tại sạp, không phụ thuộc một lần approve CRM.
- Khóa đơn/dòng bán/phiếu trả/tài khoản/quỹ và giới hạn tổng đã trả/đảo, số giảm nợ và số hoàn. Request key, version và quyền hiện tại áp dụng cho preview/confirm/intent/chi/retry; hai thiết bị hoặc request khác mã không nhận/giảm nợ/hoàn hai lần. Chốt kế hoạch giao dịch/khôi phục giữa kho, tài chính và chi thực tế; không lấy mất phản hồi làm lý do tạo lần trả mới.
- Giữ trạng thái hàng và trạng thái tiền riêng: đã nhận hàng không đồng nghĩa đã chi, xác nhận tài chính không đồng nghĩa đã giao tiền. Không sửa biên bản ca cũ; trả sau khóa ghi ca hiện tại và giữ đơn/ca nguồn.
- Không tự duyệt, tự ghi giảm nợ hoặc tự chi các hồ sơ PENDING_REVIEW/APPROVED_PENDING_PAYOUT cũ. Audit nguồn/phiên bản/lần chi và chốt chuyển tiếp trước rollout; lịch sử duyệt cũ giữ để đọc, không là yêu cầu phục hồi gate Admin.
- Kiểm đủ ví dụ Su su/cà chua với trả toàn phần Su su và một phần kg; khách trả đủ/chưa trả/trả một phần; lịch sử thu nợ sau mua; quyền nhân viên hợp lệ và sai sạp/thiếu quyền; retry/tranh chấp/thiếu quỹ/ca khóa; CRM đọc khớp phiếu/kho/doanh thu/nợ/quỹ và không có lệnh POS.

Giữ 149 mã nghiệm thu và B/RW/Flutter làm baseline lịch sử; dùng overlay tại [nghiệm thu](acceptance.md), không đổi tick/status từ sửa plan. [Sạp độc lập](crm-independent-sites.md), Admin nhập kho/điều chỉnh và các nghiệp vụ tiền khác vẫn giữ phạm vi của chúng. [Tiến độ](implementation-progress.md); [bằng chứng cập nhật plan](evidence/CRM-counter-returns-plan-20261204.md).
