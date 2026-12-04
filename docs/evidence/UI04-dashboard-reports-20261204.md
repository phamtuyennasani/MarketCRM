# UI04: dashboard và báo cáo hoạt động

Ngày04/12/2026, tiếp tục từ nền giao diện `5974a84`.

## Thay đổi

Dashboard và sáu loại báo cáo hoạt động dùng chung page-header, bộ lọc, notice, trạng thái rỗng và số liệu theo token sage. Loại dashboard, sales, stock, costs, waste, transfers giữ các bộ lọc riêng, mốc đọc dữ liệu/chọn giá, tổng và liên kết chứng từ. Có active tab/aria-current, control44px và card số dùng tabular figures.

Biểu đồ vẫn dùng SVG/CSS và helper hiện hành, không thêm thư viện, query hoặc polling. Dương dùng accent, âm dùng danger, HOLD/thiếu giá dùng warning; trạng thái không chỉ biểu thị bằng màu. Số tổng lớn trong donut được căn lại để không vỡ nhiều dòng. Khung chờ tiếp tục không hiển thị số0 giả; dashboard còn tải report bằng `defer`.

Không sửa controller, Livewire class, query, formatter, action, quyền hoặc export service. Bộ component/chart và hook wire/Dusk giữ nguyên dữ liệu và điều kiện thực thi.

## Kiểm tra

- [76 ảnh](assets/crm-ui-reports-20261204/screens.json):6 loại×2 theme×6 viewport, cộng2 ảnh alias `/crm/reports/dashboard` và2 ảnh vùng biểu đồ. Viewport1440×900,1280×720,1024×768,768×1024,390×844,320×640. Tất cả body không tràn ngang. Fixture có2 sạp, tên tiếng Việt dài,34 lô, số kg lớn, SELLABLE/HOLD và giá chưa đủ. Đã xem desktop, mobile và vùng biểu đồ sáng/tối.
- Feature/Livewire21 test/196 assertions: bộ lọc, quyền thu hồi, không nạp option ngoài loại báo cáo, query batching, lịch sử chốt kỳ, trả/đảo/chỉnh giá, snapshot CSV, kiểm scope và tính toàn vẹn tài nguyên tải xuống.
- Unit biểu đồ4 test/22 assertions: giữ số lớn chính xác, số âm cùng trục/đường0, null khác0, dữ liệu rỗng không tạo cột giả và khoảng chia trục dễ đọc.
- [Kết quả test](assets/crm-ui-operational-reports-tests-20261204.json), [số đo HTTP](assets/crm-ui-reports-20261204/summary.json). Không so median với fixture UI00 một sạp; test hiệu suất hiện hành kiểm riêng batching/options. Log HTTP còn giữ lần render Blade chưa đạt, sau đó sửa cách đặt conditional trong slot và chụp lại đủ76 ảnh.
- Browser4 test/157 assertions đạt: Bootstrap, NavigationFeedback, TwoSiteReadBrowsing, CostsReportsInbox. Kiểm đăng nhập/màn rỗng, phản hồi menu trước response, report tải sau khung trang, bộ lọc không đổi sạp thao tác, bổ sung giá và xuất CSV; quyền bị thu hồi chặn truy cập/tải dữ liệu. Tổng29 test/375 assertions đạt, không lỗi/failure/skipped.
- Build, Pint và hook source155 view đạt. UI04 đạt gate local; chưa nghiệm thu UI05–UI16 hoặc production.

Chỉ thao tác database MySQL thử biệt lập, session/cache/storage riêng. Database ứng dụng không thay đổi; không backup SQL. Các báo cáo tài chính thuộc UI15; UI04 chỉ đồng bộ vùng liên kết theo quyền trên dashboard.
