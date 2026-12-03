# B16 · Hợp đồng duyệt trả và chi hoàn

Trạng thái 03/12/2026: **DAT_LOCAL**.12/12checkbox B16 đã kiểm và cập nhật; core1843/16068, inventory full2341/24286 theoIDcuối và các target sau sửa đạt. Chưa bật tiền thực, chưa triển khai Flutter. Checklist duy nhất tại B16 trong plan kỹ thuật; CN43/CN45 còn phần báo cáo/kiểm đếm ởB18/B17.

Luồng RETURN/VOID trong ca tiền ghi kho và giảm doanh thu đúng một lần, đồng thời tạo quyết định PENDING_REVIEW. Duyệt là command riêng. Admin xác nhận phần đã trả/chưa trả còn lại của cả đơn và cặp F/C của chứng từ hiện tại; F+C bằng toàn bộ giá trị trả. Khoản thu nợ cũ không trở thành tiền trả cho đơn. C không vượt nợ hiện tại hoặc căn cứ chưa trả đã chứng minh. Với đơn cũ, phần giảm nợ cần nguồn nợ đầu POSTED đúng khách/điểm, trần từng đơn và tổng đã sử dụng cùng nguồn; hoàn phần đã trả dùng chứng cứ riêng, không tạo nợ đầu giả.

Duyệt tạo RETURN_DEBT_CANCEL nếu C>0 và nghĩa vụ nếu F>0 trong một transaction. F=0 kết thúc quyết định; giá trị trả bằng0 vẫn phải có quyết định hợp lệ, không tạo bút toán rỗng. Header quyết định giữ trạng thái tại lúc duyệt. Trạng thái tài chính hiện tại được suy ra từ nghĩa vụ đã chứng minh.

Trước khi giao tiền, CreatePayoutIntent dành tiền đồng thời trên nghĩa vụ và quỹ. Số có thể dành là số còn lại trừ tổng intent PENDING_CONFIRMATION. Chỉ người nhận giao tiền được xác nhận thực chi. Nếu thực chi nhỏ hơn số dành, phải xác nhận phần chênh chưa giao và ghi lý do; nếu chưa rõ, giữ nguyên intent chờ xác minh. Hủy cần xác nhận toàn bộ chưa giao. Không tự hết hạn hoặc tự giải phóng tiền.

POST ghi đúng một payout/cash event theo số thực chi, kết thúc intent và cập nhật nghĩa vụ nguyên tử. Retry cùng intent chỉ trả kết quả lịch sử khi actor và toàn bộ nội dung xác nhận khớp. Request key khác có thể lưu kết quả tra lại cùng nguồn; không tạo thêm lần chi hoặc thay primary claim.

Nguồn CORRECTION B15 và RETURN B16 đều dùng nghĩa vụ có định danh typed. Manifest B15 giữ projection tại lúc tạo nghĩa vụ; kiểm tra số đã chi/đang dành hiện tại là bằng chứng riêng, bắt buộc trên luồng đọc và đối soát thông thường. Không thay fingerprint lịch sử sau một lần chi hợp lệ.

Khóa theo Site → cấu hình → ca/quỹ → khách/tài khoản đã phát hiện và sắp thứ tự → nguồn/chứng từ → quyết định/nghĩa vụ → intent/payout/claim. Sau khi chờ khóa phải kiểm tra lại quyền, runtime và dữ liệu hiện tại. Không phát hiện rồi khóa thêm tài khoản ngoài tập đã chốt.

Preview có thời hạn300giây, ràng buộc người/điểm/ca/nội dung/nguồn/tài khoản/phần tiền đang dành/bản tính bằng hash. Token không chứa số dư tài khoản hoặc tổng quỹ dạng thô. Public DTO dùng allowlist, quyền xem khách được kiểm tra hiện tại. Payload idempotency B16 là DTO nghiệp vụ đã chuẩn hóa; preview_token được kiểm tra khi xử lý command mới, không thuộc payload hash lịch sử.

M10 tạo return_financial_resolutions, refund_payout_intents, refund_payouts; mở rộng FK typed của refund_obligations, receivable_entries và cash_events. Migration không tạo quyết định tài chính hoặc bút toán cho dữ liệu cũ. Chứng từ cũ được đăng ký bằng command riêng, không phát sinh do GET/preview. Core dùng null bridge và không đăng ký handler tiền.

Các command: payments.return-resolutions.register, payments.return-resolutions.approve, payments.refund-payout-intents.create, payments.refund-payouts.post, payments.refund-payout-intents.cancel. Result là allowlist lịch sử tối thiểu; không serialize projection số dư hiện tại. API và CRM đã nối luồng đăng ký rõ nguồn cũ, duyệt, dành tiền và xác nhận chi/hủy; GET không tự tạo quyết định hoặc backfill chứng từ.

CRM hiển thị lượng chứng từ hiện tại, tổng lượng đã nhận trả và lượng còn có thể trả từ stock prefix đã chứng minh. Preview của hồ sơ pending dùng prefix hiện tại; hồ sơ đã duyệt giữ lượng tại prefix quyết định, có nhãn rõ để không gọi đó là lượng hiện tại sau các lần trả tiếp. Có sales.view mới thấy toàn bộ object quantities. Chứng cứ receipt hiển thị code/link và revision đã dùng, chỉ khi còn customers.view; không đưa raw manifest/hash vào public DTO. Detail và lịch sử ghi rõ người lập, người duyệt, người thực chi bằng tên và ID truy vết.

FinancialCommandForm giữ request key/normalized payload trong live page khi kết quả chưa rõ và chặn bỏ bản đang chờ. Intent đã commit được lưu trên máy chủ và mở bằng URL/ID trước giao tiền; lịch sử nghĩa vụ cho tra lại. B16 chưa triển khai client journal xuyên hard-refresh/browser-close hoặc offline; không suy chứng minh đó từ test mất phản hồi trong cùng trang. Flutter có yêu cầu lưu bền riêng ởB23.

Trước B17, BeginStockCount của ca STOCK_AND_CASH bị chặn bởi cash-close barrier. B16 kiểm các guard COUNTING/CLOSED/quỹ thiếu và POST↔BeginCount dưới Site, nhưng chưa thực hiện workflow COUNTING/chốt quỹ/cutoff. B17 phải thay barrier bằng bridge đầy đủ, chứng minh current progression, chặn mọi intent còn chờ trước cutoff và áp dụng reservation/headroom cho cash-out mới. CN45 giữ CHO_XAC_MINH đến lượt tích hợp đó. Báo cáo tổng nghĩa vụ/chi thực tế được nghiệm thu B18; NT09 ở đây là server/outbox/gateway fake, push thật ởB24.

Chi tiết kiểm tra, các lượt lỗi và giới hạn tại [bằng chứng B16](evidence/B16-refunds-20261203.md), [map CN/NT](evidence/B16-acceptance-map-20261203.md), [nguồn/đối soát/concurrency](evidence/B16-source-chain-and-concurrency-20261203.md), [recovery M10](evidence/B16-ddl-recovery-20261203.md) và [OpenAPI](evidence/B16-openapi-validation-20261203.md). [Inventory cuối](evidence/B16-regression-inventory-20261203.json) giữ cả lỗi baseline và bằng chứng thay thế đúngID/profile; G-CRM tạiB19 vẫn là cổng cho phép bắt đầu app.
