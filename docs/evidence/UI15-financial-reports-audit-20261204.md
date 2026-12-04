# UI15 — Báo cáo tài chính và nhật ký

Ngày04/12/2026, tiếp tục từ UI14 `b809c88`.

Rà6 Blade báo cáo/nhật ký, đổi5 view và CSS; customer-links giữ contract cũ. Đồng bộ header,6 tab có aria-current, bộ lọc, vùng tổng tiền, dòng chi tiết/nested, tổng hợp theo khách và xuất CSV. Audit index/show dùng bảng CRM, mã dài ngắt dòng và JSON trước/sau có thể cuộn riêng. Vùng số liệu và nút xuất không đẩy body rộng hơn viewport; không thêm biểu đồ hoặc số liệu minh họa.

Giữ6 kind revenue/collections/receivables/refunds/cash/handovers, phiên ORIGINAL/EFFECTIVE, mốc dữ liệu/phạm vi, các nhánh thiếu dữ liệu và quyết định nguồn. Không đổi PHP, query, enum, filter binding, command/key/fingerprint, source link, quyền hoặc export endpoint. Biên bản gốc và dữ liệu sau đối soát vẫn có ý nghĩa riêng.

## Kiểm tra thực chạy

- [Kết quả và các lượt thử](assets/crm-ui-reports-tests-20261204.json):38 ca cuối/670 assertions, không error/failure/skipped.35 feature gồm UI6 báo cáo, golden, export/snapshot/checksum/quyền, refund privacy, audit tài chính và core audit/export; thêm1 unit ACL và2 ca browser.
- Browser gồm ma trận riêng và luồng B18 canonical kế thừa qua fixture private trong cùng schema/driver lifecycle. [SHA/AST xác nhận](assets/crm-ui-reports-canonical-20261204.json) giữ nguyên body và assertion của test B18; chỉ đổi namespace/class fixture và visibility helper để bổ sung capture. Giữ native inputs/click/filter, ORIGINAL→EFFECTIVE, người bán/người thu, nguồn hoàn, sáu report, mất phản hồi sau commit CSV, tra đúng mã, kiểm SHA file tải và reconcile. HTTP thử dùng Clock cố định05/12/2026 10:05Z để xem đồ thị golden tới05/12 10:03Z; không sửa Clock production.
- Ma trận đọc đủ6 kind×2 phiên, header/tổng/chi tiết mở rộng; tên sạp/khách dài trong giới hạn160/200 ký tự, tổng hợp khách, audit index/show/JSON dài, bộ lọc rỗng và mốc trước mở nợ. So digest mọi bảng trừ session trước/sau đọc, không tạo export; reconcile đạt. Không coi việc chụp ảnh là xác nhận hoặc áp dụng giao dịch.
- Lượt feature đầu có34/35 ca đạt; ca cache CSV dừng ở assertion POSIX0600 trên Windows (PHP trả0666). Test đã đổi riêng nhánh Windows sang verifier NTFS ACL có sẵn, giữ kiểm owner và từ chối allow rule ngoài current user/SYSTEM/Administrators; nhánh POSIX vẫn kiểm0600. Unit cố tình cấp Everyone quyền đọc rồi kiểm từ chối/khôi phục ACL đạt4 assertions; chạy lại chính ca cache đạt, giữ nguyên các kiểm sửa file hỏng/xóa cache/checksum/snapshot/digest phía sau. Không sửa writer tài chính hoặc bỏ qua ca này. JSON giữ lượt lỗi và lượt đạt.
- [64 ảnh ma trận](assets/crm-ui-reportsui-native-20261204/screens.json): sáng1440×900/tối390×844, thêm320×640,768×1024,1280×720,1024×768,2560×1440; mọi ảnh đạt `scrollWidth <= clientWidth`. Thêm4 ảnh B18 native mới `flow-`, tổng68 ảnh.
- Build staging/manifest cuối, Pint, hook155 view và diff-check đạt. UI15 đạt local; UI16, CI/production còn chờ.

Database nguồn không thay đổi; test dùng MySQL/phiên/storage riêng, không backup SQL.
