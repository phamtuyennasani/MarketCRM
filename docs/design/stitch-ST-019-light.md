# ST-019 Sáng — Hồ sơ & Form Khách hàng

Nguồn đã duyệt: [Stitch](https://stitch.google.com/projects/12100456644064816762), frame Sáng `node_5727774692371034589`, Tối `node_6756915766742529071`. HTML gốc 39.166 byte, SHA-256 `a123e773de08c47e565edf8c5f9f4d628488adf9589ad1b94bc8bc1ab14debf5`. [51 vùng nguồn](../evidence/ST-019-source-20261207.json) là kết quả đo trang tham chiếu, chưa phải nghiệm thu ứng dụng.

Frame này dùng **Inter** và **Source Code Pro**, sidebar 240px, topbar 72px; khác theme của ST-018. Màu chính `#0F5132`, nền `#F2F6F3`, nền thấp `#E8F0EB`, chữ `#161D18`, chữ phụ `#3D4941`, viền `#BFCBC2`, lỗi `#BA1A1A`. Inter được lưu nguyên byte từ stylesheet Google Fonts của mẫu, kèm OFL và provenance trong `backend/resources/fonts/inter/`; không thêm dependency.

Ở 1280×1024, main `[240,72,1040,952]`, heading `[264,96,992,70]`, grid `[264,182,992,478.666687]`. Hai cột 488px, gap 16px; form cao 478,666687px khi cảnh báo trùng xuất hiện, panel công nợ cao 230px. H1 Inter700 24/30; body400 13/18; title600 15/20; label600 11/14; TH700 11/14. Input/select cao 40px, bo 12px; card bo 16px/padding16. Nút cảnh báo cao36px, cảnh báo padding12/gap8/viền lỗi/nền lỗi25%.

Form có đúng bảy trường: mã, tên, điện thoại tùy chọn, loại khách, địa chỉ, trạng thái, ghi chú. Native dùng `type=WHOLESALE|RETAIL`, không dùng `customer_type`. Cảnh báo trùng SĐT có hai lựa chọn: chọn hồ sơ đã có hoặc xác nhận khác người; không tự gộp. Mẫu không có nút lưu thông thường. Runtime bổ sung Lưu/Hủy có điều kiện khi có bản nhập, ẩn hàng nút này trong bước quyết định trùng SĐT; bố cục mặc định không có khối cố định mới. Nhãn xác nhận phụ thuộc tạo/sửa.

Panel phải chỉ đọc công nợ theo sạp và sổ biến động ba cột Chứng từ/Loại/Biến động. READY0 khác chưa khởi tạo; không có quyền khác chưa khởi tạo. Tổng phần READY là **phần đã biết** nếu còn sạp chưa xác minh hoặc chưa có quyền; không trình bày thành tổng đầy đủ. Mã chứng từ trong mẫu là văn bản, không gắn liên kết. Không thêm hạn mức tín dụng, chỉnh nợ, thu/chi, khởi tạo nợ hay writer tài chính vào hồ sơ.

Tạo/sửa danh mục dùng native Office API với `site_id=null`, bảy trường và cờ `confirm_duplicate_phone` được đóng băng cùng hash/key; bộ lọc sạp của panel đọc không trở thành ngữ cảnh ghi. Cảnh báo chỉ xuất hiện theo phản hồi native. Xác nhận khác người là ý định mới sau lỗi trùng đã xác định; không đổi cờ hoặc key của lệnh còn chưa rõ kết quả.

Desktop dùng toàn bộ chiều rộng sau sidebar/khoảng đệm. Mã, điện thoại, loại và trạng thái có giới hạn phù hợp; tên, địa chỉ, ghi chú và bảng nhận phần rộng còn lại. Không triển khai hoặc QA mobile trong đợt này. Scope/grant, thông tin tài khoản và badge runtime phải lấy từ dữ liệu thật; số3/balance/tên trong frame là ví dụ thiết kế.

Triển khai dùng lại điều hướng/toast của `StitchLayout` qua slot header có fallback giữ nguyên các màn cũ; biến thể mới được CSS riêng. Header giữ chuyển màu/nhấn 180ms của nguồn; nút trong form có phản hồi nhẹ theo quy chuẩn dự án, tôn trọng giảm chuyển động. Nhãn xác nhận khi sửa được rút thành “Xác nhận khác người để lưu” để hai nút vừa hàng ở frame tham chiếu.

[Bằng chứng triển khai Sáng](../evidence/ST-019-light-20261207.md) và [checks](../evidence/ST-019-light-checks-20261207.json) phân biệt phần đã kiểm với nghiệm thu toàn cặp. UI-STITCH20A chỉ ghi nhận scoped Light desktop implementation;20B/master ST-019 và gate100% vẫn mở. Các chữ về phần nợ đã xác minh, trạng thái nút theo bản nhập/quyền và nhãn xác nhận tạo/sửa phải phản ánh backend thật.
