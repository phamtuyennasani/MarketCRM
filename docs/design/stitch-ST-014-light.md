# ST-014 Sáng · Trả hàng & Cấn nợ

Nguồn thiết kế: **CRM Admin · Trả hàng & Cấn nợ**, node Sáng `node_5139677274564046650`, node Tối `node_12321186156197973502`, [Stitch project 12100456644064816762](https://stitch.google.com/projects/12100456644064816762). HTML lấy trực tiếp qua MCP, SHA-256 `86d8fd76aaba06063b1cc89c1c66b91493038f775249823ddd2e0127205c8a56`. Source không cung cấp PNG; tham chiếu được render từ HTML nguyên bản. [43 vùng nguồn](../evidence/ST-014-source-20261207.json) là số đo thiết kế, chưa phải kết quả triển khai.

## Bố cục và control

Sidebar256/topbar64, mainpadding24/gap16. H1 **Trả hàng, Cấn nợ & Đối soát hủy đơn**, mô tả và liên kết40px **Đối soát quỹ & Phiếu thu**. Ba tab40px: **Trả hàng & Cấn nợ**, **Hồ sơ cũ · Chia thủ công**, **Hủy đơn cần đối soát**. Mẫu có số4/2/2 và ba card trộn loại ngay trong tab đầu; triển khai tab đầu là tổng quan mọi hồ sơ được phép xem, hai tab sau là các nhóm lọc cụ thể. Số trên tab lấy dữ kiện trong quyền và bộ lọc sạp, độc lập trang, không gán số mẫu hoặc suy phân loại từ tài chính không được xem.

Nội dung chia5/7, thẻ trắngradius16/padding16/gap12. Trái có H2, bộ lọc sạp36px và ba card mỗi trang; cardpadding12/radius12/gap4, code14/20 mono, caption13/18, badge11/14. Card chọn nền secondary40%, legacy nền thấp, hủy cần đối soát nền error25%. Bổ sung phân trang thật khi cần mà không cắt ngầm hồ sơ.

Phải có header phiếu/người nhận/sạp/đơn gốc/dòng trả và trạng thái. Bảy KPI chia4cột: R, D, C, nợ sau; hàng tiếp F, đã thực chi, phần còn phải hoàn chiếm2cột. Số18/24 mono700, label11/14; D/C có thể xuống hai dòng như mẫu. Bảng mọi phiếu chi4cột, ghi rõ ai/thời điểm/số thực chi và dữ kiện chứng từ có thật. Callout hồ sơ VOID cần đối soát độc lập với phiếu đang chọn, có mở đơn gốc; footer trạng thái và link công nợ đúng khách/sạp.

Giữ token/font trong sourceJSON. Nền `#F9FAF6`, trắng/low `#FFFFFF/#F3F4F0`, border `#C1C8C1`, primary `#254B36`, error `#BA1A1A`, success `#15803D`, warning `#FEF3C7/#78350F`. Desktop phải giãn main/card/bảng, tên sản phẩm và mã dài tự xuống dòng, số tiền/số lượng không vỡ chữ và cuộn cục bộ khi quá lớn, control/nút có giới hạn phù hợp. Frame1280 không là max-width trang. Không làm hoặc QA mobile CRM trong đợt này.

## Ranh giới dữ liệu và hành vi

Trang chỉ đọc theo [quy tắc trả/cấn nợ](../crm-counter-returns.md) và [ma trận Office](../crm-office-workflow.md). Không tạo phiếu trả tại quầy, không chi tiền, duyệt chia thủ công hoặc sửa hồ sơ từ giao diện này. DEBT_FIRST là policy thật, khác basis_kind CHECKOUT/LEGACY; không tự áp công thức mới lên hồ sơ cũ.

Số R,D,C,F,nợ sau thuộc mốc hồ sơ gốc; D không được thay bằng số nợ hiện tại. Đã chi và còn phải hoàn lấy tiến triển nghĩa vụ hiện tại qua mọi kỳ. Khoản giữ chỗ chưa phải thực chi; remaining không là available sau giữ chỗ. R có thể hợp lệ bằng0 ở dòng nhỏ; không đổi thiếu dữ liệu/quyền thành0. F0 đã chứng minh có thể không có nghĩa vụ; hồ sơ chưa duyệt chưa biết F thì paid/remaining không được giả0.

Trả hàng thật là RETURN; hủy đơn là SaleCorrection VOID và resolution.source_kind VOID. Nghĩa vụ source_type RETURN trỏ resolution, có thể thuộc RETURN hoặc VOID. source_type CORRECTION của sửa phiếu thu không tự trở thành hủy đơn. Nhóm hủy chỉ nhận hồ sơ VOID đang chờ hoặc nghĩa vụ còn phải hoàn đã chứng minh. Hồ sơ legacy/stock-only không tự đăng ký, duyệt, backfill hay trả tiền.

sales.view hoặc payments.view tại từng sạp tạo phạm vi đọc, kể cả sạp inactive. Phần vật lý/đơn/dòng cần sales.view; tiền cần payments.view; customer/D/recipient cần customers.view đúng quyền native; cash context cần cash.view. Các quyền là độc lập và phải cùng sạp: payments+customers có thể đọc D dù không có sales; payments-only không được xem danh tính/đơn/kg/nợ/cash refs. Không suy policy hoặc count nhóm từ tài chính đã bị che. Không có API ảnh phiếu chi native; không gắn chữ/cờ “có ảnh biên nhận” từ mẫu khi không có chứng cứ, và không gọi ảnh hàng trả là ảnh phiếu chi.

Một ReadSnapshot cho list/detail/counts/payouts/source facts, typed native proofs lịch sử và số thực chi; guard20.000 trước khi nạp nguồn và final fresh primary ACL. CSV mọi hồ sơ lọc cùng mọi dòng/mọi payout, loại dòng rõ CASE/LINE/PAYOUT, HMAC không phụ thuộc trang/selection/clock, kiểm lại quyền khi trả file. Không cộng nợ lịch sử qua các hồ sơ thành số dư hiện tại.

Mở đơn gốc là ngữ cảnh chỉ đọc có chứng cứ trong ST-014, không tự tuyên bố ST-024 đã triển khai. Link công nợ tới ST-006 giữ đúng khách/sạp, lựa chọn khách tự tới đúng trang thay vì rơi về người đầu trang. Sổ cái đầy đủ ST-019 và bản Tối vẫn có gate nghiệm thu riêng.
