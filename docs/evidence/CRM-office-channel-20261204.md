# CRM văn phòng và tác nghiệp Flutter — 04/12/2026

Theo quyết định của người dùng, CRM phục vụ quản lý tại văn phòng. Bán hàng và công việc thực tế tại sạp chỉ thực hiện qua Flutter/API. [Ma trận phân luồng hiện hành](../crm-office-workflow.md) xác định rõ các lệnh được giữ trên CRM, gồm quản lý danh mục/kỳ/tồn đầu/nợ đầu/giá nhập, kế hoạch nhập, đối soát và phê duyệt.

## Thay đổi

- Bỏ mục bán/thu nợ và các nút tác nghiệp tại sạp khỏi menu, danh sách và chi tiết. Giữ chứng từ, ảnh, lịch sử, báo cáo và bộ lọc tổng trong quyền; không có bộ chọn sạp chung.
- Các component chỉ tác nghiệp dùng `RequiresFieldApp`: chặn trước mount và mỗi lần hydrate. Trang hỗn hợp kiểm từng quyết định tại máy chủ, gồm lệnh công khai, confirm/retry, sửa form và upload kiểm kê; snapshot cũ không được tiếp tục ghi nghiệp vụ tại sạp.
- URL cũ trả403 với hướng dẫn dùng ứng dụng. CRM vẫn duyệt/trả/hủy kiểm kê, đối soát điều chuyển, duyệt tài chính, sửa phiếu thu và xác nhận/hủy nộp tiền theo ACL gốc. Hủy nộp tiền giữ quyền của người giao/người được ủy quyền; không giới hạn giả thành chỉ người nhận.
- Không sửa domain action, quyền nghiệp vụ, API route, migration hoặc schema. API vẫn yêu cầu token thiết bị và quyền hiện tại; session web không thay thế token thiết bị.
- Các bài browser/Livewire ghi giao dịch tại sạp đã được thay bằng kiểm đọc/duyệt và từ chối lệnh ngoài kênh. Các kiểm thử action/API vẫn giữ nghiệp vụ, decimal, FIFO, idempotency và ledger. Không skip bài cũ để báo đạt.

## Kiểm chứng

Kết quả từng lượt, từng ID và tổng không cộng trùng nằm trong [checks.json](assets/crm-office-channel-20261204/checks.json). Chỉ các ID còn tồn tại trong source hiện hành được tính; lượt lỗi và lượt chạy lại được ghi riêng. Đây là hồi quy theo phạm vi thay đổi, không phải toàn bộ suite backend hoặc toàn bộ ma trận UI16.

Kết quả cuối: **280/280 Feature/API, 3750 assertions**; **38/38 browser, 973 assertions**, không có ID cuối lỗi hoặc skip. Build, Pint toàn repository, PHPStan toàn source0lỗi và diff check đều đạt. Metadata giữ từng lượt ban đầu và kết quả cuối, cùng SHA-256 các file PHP/Blade đã thay đổi.

Feature/API và browser chạy bằng PHP8.4.27 trên MySQL9.6.0 sandbox13316 riêng, schema118bảng/29migration, native FK bật. Browser dùng Headless Shell/ChromeDriver153.0.8010.52, HTTP8014 riêng. Không dùng database ứng dụng để dựng fixture hoặc chạy kiểm thử. Build có cảnh báo tùy chọn `fontaine` giống baseline; không chặn build. Pint toàn repository và PHPStan toàn source được kiểm riêng.

Các tình huống đã kiểm gồm quản lý có đủ quyền vẫn không bán/thu/nhận hàng trên web; URL trực tiếp; snapshot ký hợp lệ cũ; nhập/gửi/chốt/ảnh kiểm kê; quyết định quỹ/giao tiền ngoài kênh; các thao tác duyệt/đối soát văn phòng; đọc tổng và lọc sạp/ACL; cùng hồi quy API kho, điều chuyển và tài chính. Browser kiểm máy tính, tablet và điện thoại; bằng chứng giao diện chính:

- [Đơn bán trên desktop](assets/crm-office-channel-20261204/sale-1440x900.png)
- [Đơn bán trên điện thoại](assets/crm-office-channel-20261204/sale-390x844.png)
- [Kiểm kê đã duyệt tại văn phòng](assets/crm-office-channel-20261204/count-office-approved.png)
- [Chặn URL tác nghiệp tại sạp](assets/crm-office-channel-20261204/field-command-blocked.png)

Các lượt chưa đạt ban đầu được giữ trong metadata: fixture snapshot thiếu release/children/locale; kỳ vọng UI cũ cần đổi; browser dùng nhầm URL hao hụt; một lượt browser bị sandbox lease chặn trước khi chạy; agent tài chính bị môi trường từ chối kết nối MySQL; fixture mở ca tiền chưa bật runtime trong CLI. Bài duyệt hoàn cần blur và chờ cập nhật form xong trước khi bấm nút đang loading. Browser báo cáo golden cần đúng clockHTTP của fixture2026-12-05, không dùng clock thật của server2026-12-04. Kết quả cuối chỉ lấy lượt đã sửa/đúng môi trường; không đổi các lượt lỗi thànhPASS.

## Database và tiến độ

Database nguồn là `marketcrm_dev`, MySQL8.4.13/localhost:3306. Fingerprint schema/dữ liệu chuẩn hóa được đối chiếu trước và sau với manifest của `marketcrm_dev-20261204T041138Z.sql`: canonical `58ae3a128a5291ede277d412c0878303b058bb88a0202c0fbb1d911d554b8de0`. Nguồn không thay đổi; giữ backup đã được xác minh, không tạo SQL trùng và không dọn backup trong hạng mục này.

Đồng bộ Agent.md, plan nghiệp vụ/kỹ thuật, prompt bàn giao, đặc tả Laravel, hướng dẫn UI/API và bảng nghiệm thu theo ma trận mới. Giữ210/278 checkbox, CRM/backend/API210/210 local; số checkbox này không chứng minh Flutter đã có. Flutter vẫn0/68, chưa triển khai hoặc nghiệm thu app/thiết bị. Các bằng chứng WEB/UI trước mốc này giữ tính lịch sử. CI tự động vẫn tạm dừng; không triển khai production trong hạng mục.
