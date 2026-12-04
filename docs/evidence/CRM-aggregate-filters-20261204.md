# CRM xem tổng, bỏ bộ chọn sạp chung — 04/12/2026

Theo yêu cầu người dùng, CRM mặc định tổng hợp dữ liệu của tất cả sạp thuộc quyền xem. Khi cần xem riêng, dùng bộ lọc **Sạp** tại từng trang. Đã bỏ bộ chọn sạp khỏi header/sidebar và xóa hai component Context cùng các đăng ký/style không còn dùng. Xóa ba view cũ (hai Context, một Catalog select-site), thêm một picker biểu mẫu dùng chung; giữ nguyên route. Production source không còn đọc hoặc ghi `crm.site_id`.

Biểu mẫu ghi mới yêu cầu chọn sạp cục bộ khi có nhiều sạp hợp quyền; tự chọn khi chỉ có một sạp. Chứng từ đang có lấy sạp từ nguồn. Lựa chọn được kiểm UUID/quyền hiện tại, không tự lấy bộ lọc của trang khác hay session cũ. Sales, nhập, tồn đầu, kho, kiểm kê, ca, điều chuyển và tài chính đều hoạt động theo ngữ cảnh của biểu mẫu/chứng từ. Header biểu mẫu ghi rõ sạp; số liệu đọc vẫn tổng hợp trong quyền.

Giữ `Locked` cho sạp nguồn và nội dung đã kiểm tra, request key, trạng thái pending; gửi lại đúng yêu cầu sau mất phản hồi. Lệnh nghiệp vụ tiếp tục kiểm quyền, ca và version hiện tại. Cash sources và LotCosts cần chọn sạp ngay tại trang trước khi ghi; không cho đổi phạm vi khi còn yêu cầu đã kiểm tra/chưa rõ kết quả. Ảnh sản phẩm trên CRM dùng quyền đọc hiện tại; API vẫn kiểm phạm vi theo contract riêng.

## Kiểm chứng

PHP 8.4, MySQL 9.6.0/native FK ON tại cổng 13316, database/credential/storage riêng từng slot. Browser dùng Chrome Headless Shell và ChromeDriver 153.0.8010.52. Không sửa `.env` hoặc chạy tests vào nguồn dev. Các runner private truyền identity sandbox và guard trước migration/cleanup.

Build frontend và Pint toàn bộ PHP đã sửa đạt; cảnh báo build `fontaine` tùy chọn giống baseline. PHPStan toàn bộ source đạt 0 lỗi sau khi bỏ type check dư và kiểm đúng đầu chứng từ Transfer bằng model hiện tại. Đã compile Blade và parse PHP cho 9 view core và 15 view tài chính/điều chuyển.

Các nhóm đã chọn để kiểm tra:

- Feature Core: Identity, Catalog, Sales, Inventory, Purchasing, Shifts, StockCounts, SaleReturns.
- Feature Transfers, TransferResolutions, TransferCompensations.
- Feature Payments và Core/Reporting: chạy riêng 17 file UI/phạm vi đọc chịu ảnh hưởng; bộ mở rộng được ghi riêng là chưa hoàn tất.
- Browser: B03, OpeningAndShift, TwoSiteReadBrowsing; Transfers, TransferReturns, TransferCompensations, CountAndReturn, SaleReturns; Payments và CostsReportsInbox.

Lượt browser đầu phát hiện lỗi Blade khi bọc `x-slot` trong `@if` tại Catalog và một helper test tồn đầu dùng nhầm GET picker. Đã sửa slot, giữ bộ chọn tồn đầu ngay trong form và kiểm lại. Không bỏ assertion quyền hoặc pending để làm test qua.

Lượt Core đầu chạy 543 tests/6083 assertions: 536 đạt, 7 lỗi đều do slot Catalog trước khi sửa. Chạy lại 10 file UI chịu ảnh hưởng sau khi sửa và bổ sung kiểm tra sạp không có ca OPEN: **94 tests/793 assertions đạt**. Các lỗi ban đầu đều nằm trong lượt chạy lại này; đối chiếu test ID mới nhất cho **544 tests Core khác nhau đều đạt**. Feature Transfers/TransferResolutions/TransferCompensations đạt **150 tests/2598 assertions**. Browser kho/điều chuyển/kiểm kê/trả hàng đạt **13 tests/481 assertions**.

Browser các trang xem tổng và tài chính chạy 27 tests/765 assertions: 26 đạt, một test mở ca nhiều sạp còn giả định sạp chung. Đã sửa test chọn `shift-site` trong biểu mẫu và chạy lại đúng test đạt **1 test/58 assertions**; test gửi lại ca quỹ bằng 0 cũng đạt trong lượt chạy hai test (61 assertions, một lỗi helper focus trước khi sửa). Helper mới gửi Escape/Tab thật, không sửa DOM hoặc state ứng dụng; Tab được phép chuyển sang select kỳ kế tiếp. Đối chiếu test ID mới nhất giữa các lượt cho **40 browser tests khác nhau đều đạt**.

Feature tài chính/báo cáo theo phạm vi thay đổi đạt **82 tests/1194 assertions**, gồm 17 file đã sửa, bộ chọn nhiều sạp, quyền bị thu hồi, nguồn pending và lọc giá lô. Bộ mở rộng Payments + Core/Reporting dừng sau khi nhóm này đạt; 550 tests đã hoàn tất đều đạt, nhưng không tính là full-suite PASS. Runner private báo ProcessSignaledException khi nhận SIGINT do chủ động dừng; database test riêng và dữ liệu nguồn không bị ảnh hưởng.

[Bảng kết quả máy đọc được](assets/crm-aggregate-filters-20261204/checks.json) ghi từng JUnit, checksum và số test khác nhau theo kết quả mới nhất. Các JUnit dùng basename riêng, không ghi đè giữa runner feature/browser. Artifact local nằm tại `backend/storage/logs/b14-no-global-*-junit.xml`, tiến độ feature ở `b18-no-global-*.jsonl`, tiến độ browser ở `b14-no-global-*-progress.jsonl`. Tên lượt: `core-feature`, `core-final-feature`, `transfer-feature`, `finance-focused-feature`, `command-browser`, `final-browser`, `cash-open-final-browser`, `cash-open-verified-browser`, cùng hậu tố `20261204`. Không cộng các lần chạy lại vào số test khác nhau.

Kiểm tra browser xác nhận tổng tồn của hai sạp hợp quyền là 45 kg; lọc sạp B còn 7 kg, mở trang khác lại xem tổng. Sạp ngoài quyền không xuất hiện. Kiểm tra picker biểu mẫu bán hàng gửi GET cục bộ, hiển thị đúng sạp đã chọn và không tạo lựa chọn chung. Các ảnh dưới đã được xem trực tiếp:

- [Dashboard mặc định xem tổng, desktop 1440×1000](assets/crm-aggregate-filters-20261204/dashboard-total-desktop.png).
- [Dashboard lọc riêng sạp B](assets/crm-aggregate-filters-20261204/dashboard-site-filter.png).
- [Danh mục với bộ lọc tại trang, tablet 768×1024](assets/crm-aggregate-filters-20261204/catalog-tablet.png).
- [Danh mục trên điện thoại 390×844](assets/crm-aggregate-filters-20261204/catalog-mobile.png).
- [Chọn sạp cục bộ khi tạo chứng từ](assets/crm-aggregate-filters-20261204/document-local-site-picker.png).

## Database nguồn

Nguồn thực tế là `marketcrm_dev`, localhost:3306, MySQL 8.4.13, 118 bảng/281 dòng/29 migration, schema chung. Không chạy migration, seed hay giao dịch nguồn trong hạng mục này. Canonical từ lúc bắt đầu đến khi xác minh backup giữ nguyên; so với backup trước chỉ bảng `sessions` khác, các bảng nghiệp vụ/users/quyền/phân công khớp.

Theo Agent.md, đã lưu trạng thái chưa được backup và khôi phục thử vào database trống riêng:

| Kiểm tra | Kết quả |
|---|---|
| SQL mới | [marketcrm_dev-20261204T041138Z.sql](../../backups/database/marketcrm_dev-20261204T041138Z.sql) |
| Manifest | [marketcrm_dev-20261204T041138Z.manifest.json](../../backups/database/marketcrm_dev-20261204T041138Z.manifest.json) |
| Kích thước / SHA-256 SQL | 468376 bytes / `969e7de52f6ac985ed08adea3dd7bb75fe9712145af3f7ec04c43aa313e2a78e` |
| Canonical nguồn/restore | `58ae3a128a5291ede277d412c0878303b058bb88a0202c0fbb1d911d554b8de0` |
| Restore schema/data/constraints/objects | Khớp hoàn toàn |
| SQL scope / integrity | PASS, 1104 statements; 446 FK/206 CHECK; 0 orphan/vi phạm |
| Nguồn khi dump và xác minh | Không thay đổi |
| Database xác minh và credential tạm | Đã dọn |

Chỉ xóa bộ SQL/manifest cũ sau khi restore, canonical, checksum và integrity đạt. Bộ trước còn tại [commit 3c7635d](https://github.com/phamtuyennasani/MarketCRM/tree/3c7635d756c14a4dd990f2f6414cdf29ace54fa6/backups/database). [README hiện hành](../../backups/database/README.md) đã cập nhật. Không đưa `.env`, APP_KEY hoặc credential kết nối vào Git.

Đã cập nhật B03.05, UI02.01–02.02 và hướng dẫn/đặc tả CRM. Checklist giữ 210/278, CRM 210/210, UI 45/45, Flutter 0/68. Đây là kiểm chứng local; chưa chạy CI remote hoặc production.
