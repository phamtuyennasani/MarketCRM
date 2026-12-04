# Trả hàng và hoàn tiền — CHO_KH_CHOT

**Quyết định mới nhất ngày 04/12/2026:** người dùng yêu cầu phần trả hàng/hoàn tiền **đợi khách hàng chốt**. Tài liệu này thay trạng thái “trả tại sạp không chờ Admin” trước đó bằng phạm vi **đang chờ quyết định**, không chốt thay cách chia tiền, người thực hiện, phê duyệt hoặc trạng thái nghiệp vụ.

## Phạm vi đang chờ

- Quy trình nhận trả toàn bộ/một phần từng sản phẩm/kg, thời điểm ghi nhận kho/doanh thu và quan hệ với đơn nguồn.
- Ai được nhận trả, xác nhận tài chính hoặc chi tiền; có/không bước phê duyệt, ngoại lệ cần đối soát.
- Đơn đã trả đủ/chưa trả/đã trả một phần hoặc đã thu nợ về sau: tính tiền hoàn/giảm nợ, căn cứ và cách xử lý nợ cộng dồn.
- Thời điểm thực chi, thiếu quỹ, ca khóa, trạng thái chưa rõ, sửa/hủy phiếu, lịch sử và chuyển tiếp hồ sơ cũ.

Ví dụ đã nêu để khách hàng quyết định: đơn Su su 200.000đ + cà chua 300.000đ, khách trả riêng Su su. Không tự coi các bảng tiền hoặc F/C của phiên thảo luận trước là quy tắc đã được duyệt cho trường hợp này.

## Hướng dẫn trong lúc chờ

Không triển khai/rollout/migrate hoặc nghiệm thu trả/hoàn theo phương án Admin duyệt cũ hay nhân viên xử lý ngay vừa đề xuất. Không tự chọn F/C thủ công, cấn nợ trước, chia tỷ lệ hoặc phân bổ thu nợ vào đơn. Không thêm nút/API ghi, nới quyền hoặc auto-approve/post/giảm nợ/chi hồ sơ đang chờ.

Giữ nguyên source, schema, chứng từ/ledger/phiếu chi/căn cứ cũ; chỉ rà/đọc để chuẩn bị câu hỏi và đánh giá tác động. Quyết định chờ không có nghĩa dữ liệu được reset, chức năng runtime đã tắt hoặc hồ sơ tồn đọng đã được xử lý. Khi khách hàng chốt cần cập nhật contract/actor/nguồn/quyền/giới hạn/transaction và ca nghiệm thu trước khi code.

Hai phương án đã trao đổi lưu tại [commit 19b8b53](https://github.com/phamtuyennasani/MarketCRM/blob/19b8b53968bff2550ae651ba2595aff7cda4d4de/docs/crm-counter-returns.md), chỉ để đối chiếu lịch sử, không là fallback vận hành hoặc chính sách mặc định.

Các phần độc lập đã chốt của CRM quản lý vẫn giữ: sạp, sản phẩm/NCC, nhân viên một sạp, nhập kho Admin/giá theo lô, tồn gộp/điều chỉnh có lịch sử, khách sỉ, thống kê và công nợ trong scope đã chốt. Trả hàng nhà cung cấp và điều chuyển giữa sạp không tự được mở lại.

Kiến trúc mới: [Laravel backend · Vue.js CRM · Flutter mobile](architecture-laravel-vue-flutter.md). Đây là cập nhật plan, chưa có thay đổi source ứng dụng hoặc database. [Tiến độ](implementation-progress.md); [nghiệm thu theo phạm vi](acceptance.md).
