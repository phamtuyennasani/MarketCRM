# ST-021 Sáng — Danh mục Lý do

Nguồn đã đọc mới từ Stitch project `12100456644064816762`: Sáng `node_14273875993984203629`, Tối `node_6537163542844143682` chỉ tham chiếu. HTML37.578byte/SHA `699598bb9214aa266137c06f5c940d704bf654ebbdafc9c1645d62064b0f7a95`; catalog244frame tổng, không đổi89cặp CRM. [49 vùng nguồn](../evidence/ST-021-source-20261207.json) được đo thực sau fonts.ready, không phải nghiệm thu ứng dụng.

Desktop reference1440×1024: sidebar240/header72, main1200/padding24/gap16. Lưới12track có11gap16: danh sách span7 rộng665,333374; form span5 rộng470,666687. Không dùng lưới hai track7fr/5fr vì lệch2,6667px. Cardpadding16/radius16/gap12; bảng4cột mã/tên/loại/trạng thái,2hàng; không bodysearch/filter/KPI/CSV/ảnh. Form4field dọc, tiêu đề “Tạo / Sửa Lý do”, footer Hủy/Lưu trực tiếp, không Review modal.

Inter: H1 700/24/30; title600/15/20; body400/13/18; label600/11/14/letter0,2; TH đo thực700/11/14. Mã Source Code Pro500/12/16. Input/select40px, radius12/padding8; selectpaddingright40. Nút Hủy/Lưu40px, footergap8. Primary#0F5132; surface#F2F6F3; border#BFCBC2. PillWASTE#FFDAD6/#93000A, ADJUSTMENT#CBEFE6/#0B4F47, active#DCFCE7/#14532D; pillfont600/11/14/padding4×8. Headerhover/press180ms và reduced-motion theo nguồn.

Nguồn chỉ có2loại `WASTE|ADJUSTMENT`, không Trả hàng/HOLD; backend native đúng4field `code/name/type/is_active`, metadata chung theo `catalog.manage` hoặc assigned `catalog.view`, không thêm sạp/ghi chú/ảnh/stock/giá vào form. Không xóa cứng; trạng thái dùng lưu trữ. Nguồn mẫu có mã HH-DAP/DC-CAN, không được gán mẫu này làm dữ liệu nghiệp vụ thật ngoài fixture sandbox.

Theo yêu cầu desktop fullwidth, lưới chính giãn theo viewport. Giữ tỷ lệ/geometry tại1440, phía trên reference cho tên form/bảng ưu tiên không gian; mã/enum/trạng thái/nút có kích thước theo nội dung. Không dùng clamp chứa phần trăm trên col; kiểm native cả hai type và inactive với mã40/tên200. CRMmobile chưa thuộc phạm vi. Badge3/vai trò trong prototype là mẫu, không giả số/quyền hiện tại.

Tại1280: main1040/list572/form404, bảng538,666687; document không tràn ngang. Screenshot1440CSSclip đã phát inline/xem; metrics được dọn. Còn chờ code/API/browser QA cùng frame, trước khi tick scoped Sáng; không tick whole-pair/pixel100 từ nguồn hoặc build.
