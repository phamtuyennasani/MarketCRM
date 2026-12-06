# ST-004 — đặc tả frame Sáng đã duyệt

Nguồn: [Stitch CRM](https://stitch.google.com/projects/12100456644064816762), frame `node_1697960533184082941`, `screens/crm-ky-ca/CrmKyCa.html`, đọc trực tiếp DOM và computed style ở 1280×1024 ngày 07/12/2026. Tên canvas là “CRM Admin · Kỳ vận hành & Duyệt kiểm kê”; nội dung hiện tại của frame chính là lịch kỳ, tạo kỳ nháp và sạp tham gia.

## Khung và chữ

- Sidebar rộng 240 px, padding 12 px; logo 36 px, gap 8 px. Năm nhóm menu dạng accordion, chỉ Tổng quan mở mặc định. Nhãn nhóm viết hoa11/14, đậm 600, tracking.55px; link cao40px, padding4×8px, gap 4 px giữa link. Footer tài khoản nằm cuối sidebar.
- Header cao 56 px, padding ngang24px, phạm vi quyền và badge đồng bộ. Frame này không có nút Xuất CSV trên header.
- Main bắt đầu tại240,56, padding 24 px, gap 16 px. Nền `#F9FAF6`; panel trắng, viền `#C1C8C1`, bo 16 px. Font thân Be Vietnam Pro13/18; mono Source Code Pro12/16. H1 Plus Jakarta Sans700 24/30, tracking−.2px; h2 bảng Be Vietnam Pro600 18/24, h2 dưới 15/20.
- H1 đầy đủ: “Quản lý Kỳ vận hành (Kỳ qua đêm: Ngày kết thúc = Ngày bắt đầu + 1 ngày)”. Mô tả: “Mỗi kỳ là 1 đêm vận hành liên tiếp (end_date = start_date + 1 ngày). Nhãn kỳ tự sinh đầy đủ hai ngày, chỉ đọc (không có ô Tên kỳ tự do). CRM không mở/chốt ca nhân viên.”
- Nút xanh bên phải cao40px, bo 12 px, icon `tune`: “Thao tác kỳ (Kích hoạt / Hủy / Đóng)”. Nguồn trỏ sang frame riêng `crm-qa22b-quan-ly-ky-thao-tac`, không phải modal nằm trong ST-004.

## Danh sách kỳ

Panel tại264,196, rộng992px, cao272.667px với năm dòng mẫu; padding 16 px, gap 12 px. Tiêu đề “Danh sách Kỳ vận hành (đủ 5 trạng thái · Chuỗi kỳ qua đêm 1 ngày)”. Bảng không có hộp/toolbar phụ, overflow ngang; header11/14 đậm 700, tracking.2px, padding8×12px. Nhãn kỳ mono đậm 700, mã kỳ mono 500.

| Cột | Rộng mẫu (px) |
| --- | ---: |
| Nhãn kỳ (Tự sinh, chỉ đọc) | 246.25 |
| Mã kỳ | 96.938 |
| Trạng thái | 171.208 |
| Tiến độ sạp | 241.552 |
| Thao tác | 202.719 |

Năm pill: Nháp (`#EEEEEA/#414843`), Đang hoạt động (`#DCFCE7/#14532D`), Đang đóng (`#854D31/#FFC8B0`), Đã đóng (`#CDE9D7/#516A5C`), Đã hủy (`#FFDAD6/#93000A`). Chữ 11/14 đậm 600, tracking.2px, padding4×8px, bo tròn. Dòng ACTIVE có nền `rgba(243,244,240,.6)`.

Tiến độ/lệnh mẫu tương ứng: Chưa kích hoạt / Kích hoạt · Hủy nháp; số sạp chốt / Đóng kỳ · Bỏ qua sạp; chờ sạp chốt / Đang đối soát; số sạp hoàn tất / Chỉ đọc; Hủy từ bản nháp / dấu gạch. Danh sách thật phân trang5 dòng; chỉ hiện điều khiển phân trang khi cần. Chọn nhãn kỳ tải panel sạp mà không thay đổi kỳ.

## Hai panel dưới

Grid 12 cột gap 16 px, tại264,484.667, rộng992px; form 5 cột, sạp 7 cột, căn đầu.

Form có tiêu đề “Tạo / Lưu kỳ Nháp mới (1 ngày qua đêm)”, padding 16 px, gap 12 px. Hai hàng hai ô, gap 8 px; label11/14 đậm 600, gap 4 px. Input cao40px, bo 12 px, padding ngang8px, mono12/16:

1. Ngày bắt đầu * — ngày có thể sửa.
2. Ngày kết thúc (+1 ngày) * — ngày có thể sửa; Laravel bắt buộc bằng ngày kế tiếp.
3. Nhãn kỳ tự sinh (chỉ đọc) — đủ hai ngày `dd/mm/yyyy → dd/mm/yyyy`, nền `#EEEEEA`.
4. Mã kỳ (tùy chọn) — không tự đặt mã trùng mẫu; bỏ trống để backend sinh.

Notice nền error-container25%, viền, bo 12 px, padding 8 px, đỏ13/18: “Kiểm tra hợp lệ: Bắt buộc Ngày kết thúc = Ngày bắt đầu + 1 ngày và không trùng ngày với kỳ chưa hủy (trừ kỳ Đã hủy).” Footer căn phải, padding trên 4 px; nút “Lưu bản nháp” cao40px, padding ngang16px.

Panel sạp padding 16 px, gap 8 px. Header gồm h2 “Chi tiết sạp tham gia · [nhãn kỳ]”15/20 và caption “Danh sách động theo sạp đang cấu hình”13/18. Hàng padding dọc4px, chia viền, tên đậm; bên phải pill và chú giải gap 8 px. Mẫu gồm Đã chốt ca / Xem ca (chỉ đọc), Chưa mở ca / Chưa phát sinh ca, Chưa hoạt động / Sạp mới chưa sẵn sàng, Đã bỏ qua / Lý do sửa chữa. Dữ liệu thực còn có OPEN/COUNTING; không đổi chúng thành CLOSED để giống mẫu.

## Hợp đồng nghiệp vụ và giới hạn nghiệm thu

- Chỉ `periods.manage` toàn hệ thống được tạo nháp. Đọc chỉ có `shifts.view` nhận các sạp thuộc quyền và ghi rõ mẫu số một phần. Mẫu số dựa participant đã chụp khi tạo kỳ, loại SKIPPED/NOT_OPERATING, không thay bằng số sạp đang active hôm nay.
- Tạo nháp dùng Office session/CSRF và native command; không kích hoạt/mở/chốt ca. Ngày tính theo lịch, Laravel kiểm lại quy tắc qua đêm và trùng ngày. Giữ key/body khi chưa xác định kết quả; tra cứu Office riêng cho `shifts.period.create`, context toàn hệ thống `site_id=null`; mobile admission giữ nguyên.
- Lệnh kích hoạt/hủy/đóng/bỏ qua và chi tiết ca phải theo frame đích khi đến lượt. Frame chính hiện không có bảng kiểm kê hay modal duyệt/trả. Không tự dựng các phần ấy trong ST-004 hoặc chuyển cảnh báo duyệt kiểm kê Dashboard sang một trang chưa có chức năng duyệt.
- Chỉ tick phạm vi Sáng đã thực kiểm trong bằng chứng. Giữ cặp ST-004 chưa hoàn tất cho đến khi đủ Sáng/Tối và workflow liên quan trong [checklist](../../DANH_SACH_MAN_HINH_CRM_STITCH.md).
