# Cập nhật plan: trả hàng ngay tại sạp

Ngày 04/12/2026. Baseline trước hạng mục: `779c040c6c432e7186acc2a7ae440fec6c5e159b` trên `main`. Người dùng xác nhận thao tác trả hàng thường diễn ra ngay tại sạp và không thể chờ Admin duyệt; sau đó yêu cầu tiếp tục.

## Kết quả thiết kế

- [Phạm vi chuẩn](../crm-counter-returns.md) cho nhân viên được phân quyền nhận từng sản phẩm/kg, xác nhận tài chính và chi hoàn trên Flutter tại sạp bán gốc, không chờ Admin thường lệ. CRM đọc/audit và sửa sai quản lý riêng, không nhận trả hoặc giao tiền hộ.
- Ví dụ Su su 200.000đ + cà chua 300.000đ: trả riêng Su su chỉ xử lý 200.000đ, giữ đơn gốc 500.000đ và phiếu trả liên kết; cà chua còn 300.000đ. Giá trị trả dùng giá/làm tròn gốc, hàng về đúng lô/FIFO/tình trạng.
- Giữ F/C thủ công theo căn cứ, giới hạn và mô hình nợ cộng dồn hiện có, chỉ đổi actor từ Admin sang nhân viên có quyền tại sạp. Chưa tự áp quy tắc cấn nợ trước, chia tỷ lệ hoặc phân bổ các lần thu vào từng đơn. Thay đổi người/kênh xác nhận không tự cho phép đổi chính sách tiền; nếu có quyết định tự động khác phải cập nhật riêng.
- Giữ kiểm quyền/sạp/nguồn/phiên bản/lượng/nợ/quỹ, idempotency, khóa đồng thời, payout intent và phân biệt xác nhận tài chính với tiền đã thực giao. Phê duyệt sửa phiếu quản lý và hoàn dư do sửa sai vẫn riêng.
- Cập nhật Agent, plan nghiệp vụ/kỹ thuật/UI/rủi ro, Laravel, ma trận kênh/phạm vi Admin, prompt, DESIGN/brief/hướng dẫn, overlay nghiệm thu và tiến độ. Giữ nguyên ID/tick/status/evidence lịch sử, không công bố các cổng mới đã đạt.

## Kiểm tra tài liệu đã thực hiện

- Python đối chiếu `git show HEAD:<file>` với working tree, có assert số lượng kỳ vọng: B **210/278**, RW **13/46**, Flutter **0/68**, ID/thứ tự/trạng thái checkbox không đổi.
- Hai bảng plan nghiệp vụ và `docs/acceptance.md` giữ nguyên chính xác **149 dòng** nghiệm thu lịch sử; **18 dòng** R-001–R-018 trong bảng đối chiếu nghiệp vụ không đổi. Overlay trả tại sạp thay tiêu chí actor/gate hiện hành, không đổi trạng thái lịch sử.
- **571 liên kết file nội bộ trên 17 tài liệu** và **2 anchor trong liên kết mới/đổi** đều có đích hợp lệ.
- `git diff --check` trên 17 tài liệu: **PASS**. Review chéo chỉ đọc các mục 7/24.5/24.8/24.9/24.12, canonical, ma trận và phạm vi Admin không phát hiện blocker: bỏ gate Admin thường lệ, giữ tiền theo căn cứ/hạn mức, source/FIFO/quyền/nợ/quỹ/idempotency và audit hồ sơ cũ; sửa sai quản lý vẫn riêng.

Đây là kiểm tĩnh tài liệu, không xác nhận chức năng/API/Flutter đã chạy. Commit chứa biên bản này xác định revision tài liệu sau baseline nêu trên; chỉ stage tài liệu thuộc hạng mục.

## Phần phải triển khai và kiểm sau

1. Contract/API/Policy/proof cho nhân viên được cấp quyền xác nhận trả/hoàn tại sạp; bỏ gate Admin thường lệ nhưng không mở quyền cho mọi nhân viên hoặc cho session CRM. Chốt trạng thái và ranh giới giao dịch/phục hồi trong cùng luồng Flutter.
2. Kiểm trả toàn bộ/một phần từng sản phẩm, đủ/chưa/đã trả một phần và thu nợ về sau; sai quyền/sạp/nguồn/version, tranh chấp/retry/unknown, quỹ thiếu/ca khóa; CRM đọc số đúng phiếu/kho/doanh thu/nợ/quỹ.
3. Audit hồ sơ PENDING_REVIEW/APPROVED_PENDING_PAYOUT cũ và các lần chi/căn cứ; chốt chuyển tiếp trước rollout, không tự approve/post/chi. Test cũ Admin duyệt trả không còn là yêu cầu tái tạo gate; test sửa sai quản lý vẫn còn giá trị trong scope riêng.

## Giới hạn

Chỉ sửa tài liệu. Không sửa source ứng dụng, chạy API/browser/test runtime, migrate/seed hoặc gọi database. Chưa có bằng chứng luồng mới hoạt động hoặc các hồ sơ cũ được chuyển tiếp. Database nguồn không thay đổi do hạng mục này, không tạo SQL/restore/dọn backup. Thay đổi UI đang dở giữ ngoài commit.
