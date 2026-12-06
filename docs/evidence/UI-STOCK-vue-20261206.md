# UI-STOCK — shell CRM và tra cứu tồn Vue, 06/12/2026

Working diff từ `bddb1fa92a054d4176aa8a6609e06587a8d47bab`. Yêu cầu tiếp tục UI/UX Vue; lát cắt là khung quản lý và tồn gộp, ánh xạ một phần VUE-03/VUE-04 và RW06.01. Không thay số baseline B210/278, RW13/46, Flutter0/68, ALIGN8/8.

## Phạm vi và contract

- `OfficeLayout.vue`: shell, sidebar desktop/menu mobile, trang chính và tồn kho, tài khoản/đăng xuất, bộ chọn theme hiện hành. Menu kho lấy `canViewStock` từ Laravel; endpoint vẫn kiểm lại quyền.
- `GET /crm/inventory`: Inertia `Inventory/Index`, user public fields, `filters {site_id, condition, page}`, `selectedSite`. Session `web`, middleware active và Inertia no-store. `/` giữ component `Auth/Welcome` nhưng dùng shell mới.
- `GET /crm/inventory/data`: JSON `data`, `summary {qty,sellable_qty,hold_qty}`, `pagination`, `filters`, `as_of`; `site` thêm vào từng dòng sau khi read model đã áp quyền. Dùng `OfficeSiteScope`, `InventoryFilters`, `PageParameters`, `InventoryQuery::productBalancesForSites`; không tính lại lượng ở Vue. Gộp theo sản phẩm/sạp và tổng toàn bộ kết quả trước phân trang cùng snapshot server. Decimal giữ chuỗi khi định dạng, phân biệt thiếu với 0.
- `GET /crm/inventory/sites?search=&page=`: lookup chỉ sạp có `stock.view`, tìm tên/mã server, tối đa20 kết quả/trang và `hasMore`; không tải toàn bộ danh sách về client. Không yêu cầu quyền quản trị danh mục chỉ để lọc tồn.
- Client cố định25 dòng/trang; bộ lọc sạp/trạng thái và trang nằm trong URL Inertia, hỗ trợ tải lại/history. Request kho và lookup có AbortController/generation, dọn khi unmount; có tải/rỗng/lỗi/session hết hạn/quyền đổi và thử lại. Tổng được bỏ khi tải/lỗi để không hiển thị dữ liệu cũ thành dữ liệu mới.
- Không thêm dependency, UI kit/router/store, command ghi, POS hoặc điều chuyển. Office/mobile REST giữ contract hiện hữu. Nhập/điều chỉnh kho, chi tiết lô và các module khác chưa nằm trong lát cắt.

## Kiểm chứng

- `npm run check`: typecheck và production build đạt; kiểm lại sau sửa chiều rộng nút làm mới/caption và focus menu.
- PHPStan level7 hai controller web: 0 lỗi. Pint controller/routes/test và diff check đạt.
- Máy local ban đầu thiếu package `inertiajs/inertia-laravel` dù lockfile đã ghi v3.8.0. Cài đúng package khóa, tạo lại optimized autoload và package discovery; không nâng dependency. PHPStan trước đồng bộ báo class Inertia không tồn tại, sau đồng bộ đạt. Giữ lỗi môi trường này tách khỏi kết quả cuối.
- Backend auth/Office: **18/18,577assertions đạt**, MySQL9.6.0 native FK, database biệt lập `marketcrm_test`, PHP8.4.27. Lệnh `php vendor/bin/phpunit tests/Feature/Core/Web/InertiaAuthenticationTest.php tests/Feature/Core/Office/OfficeSpaApiTest.php --log-junit=storage/logs/ui-stock-20261206.xml`; PHP dùng runtime8.4.27. [Kết quả từng ca và checksum JUnit](UI-STOCK-vue-20261206-results.json). Test bổ sung kiểm guest/lookup tìm kiếm/current ACL/thu hồi sạp/quyền, route Inertia, validation và tổng gộp150kg của hai lô tại cùng sạp. Lượt chạy259,337giây gồm rebuild schema test122bảng; không phải thời gian API.
- Browser tích hợp Codex, assets Vue production thật với fixture HTTP sandbox riêng: 31 dòng, hai sạp, tổng6.200kg. Thực kiểm laptop1280×800, iPad768×1024, mobile375×812 sáng/tối; không tràn ngang trang, bảng cuộn ngang cục bộ. Tìm SAP-B và ArrowDown/Enter chọn sạp còn3.000kg, focus H1, URL giữ sạp. Bộ lọc HOLD cho trạng thái rỗng; trang2 có26–31/31 và tổng vẫn6.200kg, reload giữ trang/theme; menu mobile và điều hướng home/kho hoạt động. Đây là dữ liệu thử, không chứng minh dữ liệu nguồn hoặc backend/browser end-to-end thật.
- Sandbox ban đầu dùng markup data-page cũ nên Vue không mount; sửa fixture sang script JSON của Inertia3 rồi kiểm lại trên port18008 đạt. Hai lỗi console ở port18006 được giữ là lỗi fixture ban đầu; không có lỗi mới trong lượt port18008 đã quan sát.
- Lượt cuối port18009 nạp manifest động của build cuối: Escape trong menu mobile đóng và trả focus về nút mở menu; mô phỏng HTTP503 trên fixture cho thông báo lỗi, gỡ toàn bộ số tổng/bảng cũ; HTTP403 cho thông báo quyền đã thay đổi; bỏ lỗi rồi bấm Thử lại phục hồi6.200kg. Không sửa endpoint/domain để tạo lỗi thử. Giữ một preview sandbox tại port18009 trong Codex.
- Reduced motion/forced colors rà CSS và ngữ nghĩa; chưa mô phỏng media, HTTP401/session thật và zoom200%. Không tính SMTP, production/CI hoặc thiết bị Flutter là đã đạt.

## Database và bàn giao

Không chạy migration/seed/ghi nghiệp vụ lên `marketcrm_dev`. Chỉ database test biệt lập được rebuild/fixture để kiểm; preview HTTP sandbox không kết nối database. Database ứng dụng nguồn không thay đổi, bỏ qua backup SQL và dọn backup cũ theo Agent.md. Thay đổi xóa `backend/.env.testing.example` có sẵn trước đợt này giữ ngoài commit.

Điểm tiếp theo: chi tiết lô/lịch sử trong tồn, sau đó pilot nhập kho/giá và điều chỉnh tồn bằng chứng từ theo ACL hiện hành; không đánh dấu cả RW06.01 hoặc toàn VUE-04 từ màn đọc này.
