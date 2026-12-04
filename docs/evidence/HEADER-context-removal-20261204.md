# Bỏ cụm thông tin ca trên header, 04/12/2026

Đây là mốc trung gian tại [commit 3c7635d](https://github.com/phamtuyennasani/MarketCRM/tree/3c7635d756c14a4dd990f2f6414cdf29ace54fa6). Yêu cầu tiếp theo đã bỏ luôn bộ chọn sạp chung và chuyển sạp ghi vào từng biểu mẫu; xem [kết quả CRM xem tổng](CRM-aggregate-filters-20261204.md). SQL/manifest của mốc này còn trong commit trên.

## Kết quả

Theo yêu cầu người dùng, đã bỏ hàng **Sạp thao tác / Đổi sạp / Kỳ ca / Ca tại điểm / Chế độ** khỏi header chung. Desktop không còn topbar, nội dung bắt đầu ngay đầu vùng làm việc. Tablet/mobile chỉ giữ thanh 56px với nút mở menu và hộp thư theo quyền.

Bộ chọn sạp nằm gọn ở cuối sidebar, ngay trên tài khoản. Menu có vùng cuộn riêng để bộ chọn sạp/tài khoản luôn truy cập được; bỏ spacer dư vì nav đã tự giãn. Giữ component SiteSwitcher, phân công sạp, chọn tự động khi chỉ có một sạp, xác nhận trước khi đổi và tải lại trang. Các form vẫn dùng đúng `crm.site_id` và kiểm quyền/chống đổi sạp trong lúc gửi lệnh. Bộ lọc tra cứu vẫn độc lập. Kỳ, ca và chế độ được xem tại các trang kỳ/ca; không còn component OperatingContext/poll trên layout chung.

Source đổi tại layout app/sidebar, CSS shell và nhãn option rỗng của bộ chọn sạp. Browser tests được cập nhật để xem trạng thái tại trang chi tiết ca, đo đúng topbar đang hiển thị và đổi sạp qua sidebar ở màn hình nhỏ. Không đổi action nghiệp vụ, API, schema hoặc migration.

## Kiểm chứng thực chạy

PHP 8.4, sandbox MySQL 9.6.0/native FK ON tại cổng 13316; credential/database riêng từng slot, không dùng dev. Browser dùng Chrome Headless Shell và ChromeDriver 153.0.8010.52 đã có sẵn. Cấu hình `.env` ứng dụng không thay đổi.

| Kiểm tra | Kết quả |
|---|---|
| `npm run build` trong backend | PASS; có thông báo package fontaine tùy chọn như các lượt trước |
| Pint ba file browser đã sửa | PASS |
| IdentityUiTest + Sales/DocumentListScopeTest | 19 tests, 140 assertions, PASS |
| Bootstrap + B03 + OpeningAndShift + TwoSiteReadBrowsing + CostsReportsInbox | 10 tests, 265 assertions, PASS |
| Lượt cuối sau khi bỏ spacer dư: Bootstrap + B03 | 6 tests, 93 assertions, PASS |
| `git diff --check` | PASS |

Các lượt browser cuối kiểm đăng nhập/đăng xuất, menu và URL theo quyền, đổi sạp desktop/tablet/điện thoại, giữ phân công, hủy đổi sạp khi đang có nháp, mở ca, tra cứu nhiều sạp độc lập ngữ cảnh giao dịch, báo cáo/CSV và quyền bị thu hồi. Lượt cuối bổ sung đổi sạp ở 390×844; không cộng các test trùng thành số test mới. Ảnh đã xem trực tiếp để kiểm header được bỏ, footer vừa sidebar và giao diện tablet/mobile.

- [Desktop 1280×900](assets/header-context-removal-20261204/desktop-1280x900.png)
- [Tablet 768×1024](assets/header-context-removal-20261204/tablet-768x1024.png)
- [Điện thoại 390×844](assets/header-context-removal-20261204/mobile-390x844.png)

Lệnh từ gốc repository dùng các runner private có sẵn; đường dẫn test là nguồn được commit:

```sh
scripts/php.sh .runtime/verify-b18-final.php commands full header-sidebar-20261204 \
  tests/Feature/Core/Identity/IdentityUiTest.php \
  tests/Feature/Core/Sales/DocumentListScopeTest.php
scripts/php.sh .runtime/b19-shell153-browser.php header-sidebar-20261204 \
  tests/Browser/Core/BootstrapTest.php tests/Browser/Core/B03Test.php \
  tests/Browser/Core/OpeningAndShiftTest.php tests/Browser/Core/TwoSiteReadBrowsingTest.php \
  tests/Browser/Core/CostsReportsInboxTest.php
scripts/php.sh .runtime/b19-shell153-browser.php header-sidebar-final-20261204 \
  tests/Browser/Core/BootstrapTest.php tests/Browser/Core/B03Test.php
```

JUnit lượt cuối `backend/storage/logs/b14-header-sidebar-final-20261204-junit.xml` hợp lệ, đạt 6/93. Runner feature và browser đầu chạy song song nhưng dùng cùng basename `b14-header-sidebar-20261204-junit.xml`, làm file đầu còn đuôi dữ liệu dư sau `</testsuites>` và không hợp lệ XML; giữ artifact lỗi này, không dùng làm bằng chứng JUnit của cả hai lượt. Kết quả feature 19/140 và browser 10/265 lấy từ stdout riêng của hai runner cùng progress `b18-header-sidebar-20261204.jsonl` / `b14-header-sidebar-20261204-progress.jsonl`.

Kết nối test mặc định từ `.env.testing` tại cổng 13306 chưa chạy nên lượt kiểm danh tính ban đầu báo Connection refused; đã khởi động lại sandbox MySQL 9.6 riêng hiện có và dùng runner/credential slot. Không đổi server ứng dụng MySQL 8.4.13 ở cổng 3306. Không chạy full suite, CI remote hoặc production cho thay đổi này.

## Database nguồn và backup

Không migrate, seed hoặc ghi dữ liệu nghiệp vụ trên nguồn trong hạng mục UI. Đối chiếu manifest trước (`marketcrm_dev-20261204T033628Z`) phát hiện chỉ `cache` và `sessions` thay đổi; fingerprint toàn bộ bảng khác, gồm users, vai trò, phân công và sổ nghiệp vụ, khớp. Không suy đoán nguồn gốc hoạt động phiên/cache. Theo Agent.md, đã backup trạng thái nguồn thực tế thay vì bỏ qua thay đổi này.

| Kiểm tra backup | Kết quả |
|---|---|
| Nguồn | `marketcrm_dev`, localhost:3306, MySQL 8.4.13, FK checks 1 |
| SQL/manifest mới | `marketcrm_dev-20261204T035743Z.sql` / `.manifest.json` |
| Phạm vi | 118 bảng, 281 dòng, 29 migration; schema chung |
| Kích thước / SHA-256 SQL | 468224 bytes / `e42e55e336d08a82be82751f43016c99dae9e9b74d80d5b4707840e62d7ffcf1` |
| Canonical | `b6843136a0dce85aac0b0f35a3b863765411c8b1370ba8d1468eeadd1f596f8b` |
| Restore riêng và so canonical/schema/data/constraints/objects | PASS |
| SQL scope / ràng buộc | 1104 statements, 446 FK, 206 CHECK; 0 orphan/vi phạm |
| Nguồn trong lúc dump/kiểm chứng | Không thay đổi |
| Database xác minh và credential tạm | Đã dọn |

Chỉ sau xác minh mới xóa SQL/manifest cũ của cùng database, giữ bộ mới nhất. Bản trước còn tại [commit 99d717d](https://github.com/phamtuyennasani/MarketCRM/tree/99d717d37186b38115f339daac16489974af74b8/backups/database); [README hiện hành](../../backups/database/README.md).

Đã cập nhật B03.05/UI02.01, tiến độ và hướng dẫn giao diện. Tổng checklist vẫn 210/278, UI 45/45, Flutter 0/68. Kết quả local không thay cho CI/production.
