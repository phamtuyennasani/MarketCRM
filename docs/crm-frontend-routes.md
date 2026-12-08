# URL và điều hướng CRM frontend

Chuyển sang quản lý tiền: ST-031/ST-081 cùng card kích hoạt, ST-041 form chuẩn bị, ST-042 đóng băng. Cả4route giữ sidebar ST-031 và `code/site`; ST-079 nhận `cutover/site` để khởi tạo đúng nợ đầu của đợt đã đóng băng. Query lỗi không chọn đợt khác; kết quả ACTIVE và cơ sở cũ chỉ xem. [Checklist bốn frame](evidence/cutover-ui-20261208.md).

ST-002 `/purchase-plans` giữ `q/site/status/page` trong URL; mở trực tiếp, tải lại và Back/Forward khôi phục phạm vi. Đổi bộ lọc về trang 1, tìm kiếm thay mục lịch sử hiện tại, URL lặp/sai không mở rộng phạm vi. Đổi URL đóng xác nhận xóa cũ. Nhóm phiếu nhập đủ 7 UI/router theo MCP mới; không cộng màn mới. [Checklist và kiểm tra](evidence/purchase-list-context-20261208.md).


Tài khoản `/account` và `/account/password` dùng chung form theo2main MCP giống nhau; chỉ kiểm constraint, không đổi credential/session. `/ui-states` có6nhóm báo cáo/15trạng thái và CSV đúng6nhóm. `/ui/header/search` và `/ui/header/notifications` dùng Dashboard hiện tại, mở đúng panel của CrmHeader; menu tạo mới dùng chung HeaderQuickActions. Rời preview đóng panel, route con tài khoản/sidebar Dashboard active đúng cha. [Checklist5frame](evidence/system-views-ui-20261208.md).

Thông báo: ST-034/072 hộp thư và chi tiết `id`; ST-035/071 tùy chọn8push; ST-036 lượt gửi; ST-037 ví dụ kết nối; ST-066 danh sách bản tin, ST-067 soạn, ST-068 review theo `request`, ST-069 chi tiết theo `code`, ST-070 cấu hình/retry. Query lỗi không tự mở hồ sơ khác. Router/sidebar/header đã nối; hộp thư cùng số chưa đọc, review/unknown giữ nguyên request. Chưa có gửi push/backend thật. [Checklist11màn](evidence/notifications-ui-20261208.md).

Báo cáo vận hành: ST-057 Tổng quan, ST-058 Bán hàng, ST-059 Tồn kho, ST-048 Giá vốn, ST-060 Hao hụt và ST-061 lịch sử điều chuyển đã có source riêng theo family trong OperationalReport. Cả6giữ sidebar ST-033; tab/URL gửi đúng bộ lọc áp dụng. `detail` mở panel biến động kho, `record` mở chứng từ thuộc snapshot; page/detail không tạo capture mới. ST-062 xuất toàn bộ kết quả của capture. Không có writer điều chuyển. [Checklist6màn](evidence/operations-ui-20261208.md).

Nhóm Báo cáo: ST-033 mở tổng hợp thật, ST-052/053/054/055/056/089 dùng FinancialReport theo family; ST-062 xuất snapshot phiên, ST-063 chọn4mode. Giữ sidebar Báo cáo active, URL lọc/record/page; ALL bỏ ngày ca/from/to. Chứng từ nguồn mở readonly trong cùng snapshot, không trỏ nhầm fixture quản lý. Xuất ST-064 giữ đúng nguồn activity. [Source9màn và QA còn chờ](evidence/financial-ui-20261208.md).

ST-050 hỗ trợ `/purchase-plans/receive/review?code=…&receipt=…` để xem đúng chứng từ đã nhận từ lịch sử/cảnh báo trùng. Query phải khớp phiếu và sạp; chế độ này không xác nhận lại. Không có `receipt` giữ luồng xem lại/xác nhận phiên hiện tại. [Bằng chứng](evidence/purchase-history-20261208.md).

Bàn giao `/handoffs` giữ `site/code/event/asof`; `/handoffs/resolution` giữ mã/sạp, active sidebar Bàn giao ca; `/handoffs/activity` active Báo cáo, giữ `site/mode/cutoff/from/to/firstDay/lastDay/basis/page`. Link gốc/chứng từ giữ đúng mốc lịch sử chỉ đọc. Bàn giao phát sinh trong khoảng chuyển đúng ST-056; các báo cáo/CSV hiện đã có source, QA native còn chờ. [Checklist3màn](evidence/handoffs-ui-20261208.md).

Chốt giá `/lot-costs` giữ `code/tab/site/supplier/missing` trong URL; Back/Forward/Reload khôi phục phạm vi, số đếm và lịch sử cùng phiếu/sạp/NCC. Xem tất cả phiếu chỉ bỏ `code`, đổi phạm vi đóng review đang mở. [Checklist nhóm 7 màn](evidence/purchase-routing-20261208.md).

**Cập nhật 08/12:** ST-026/030/079/080 đã có Quỹ tiền, Sổ nợ, form nợ đầu và drawer điều chỉnh thật ở frontend. URL/context giữ nguồn Phiếu thu, form con active sidebar Sổ nợ. [Checklist/router và ảnh](evidence/debt-funds-ui-20261208.md).

Quyết định KH 07/12/2026: URL trực tiếp ở gốc, **không có tiền tố `/crm`**, không dùng mã Stitch hoặc hash làm URL chính. Vue Router4.6.5 chỉ phục vụ entry frontend review, chưa nối backend/API hoặc thay điều hướng Inertia hiện có.

Dashboard: `/dashboard`; kế hoạch & phiếu nhập: `/purchase-plans`. Tất cả mục sidebar, logo, breadcrumb home, tìm chức năng, tạo mới, thông báo, tài khoản và link chuyển màn từ Dashboard/ST-002 dùng RouterLink hoặc router.push. Link thật hỗ trợ mở tab mới; Back/Forward, active sidebar, breadcrumb và title theo route. Các hành động tại chỗ như xuất CSV/lọc/chuyển chế độ/cuộn đến hàng đợi giữ là thao tác tại trang.

Mỗi route có tên ổn định theo mã ST. Kiểm kê hiện tại91/91route có source đang review,0route còn chờ triển khai; danh sách từng màn và component tại [audit hiện tại](../DANH_SACH_CRM_HIEN_TAI.md). Có source/route không đồng nghĩa đã nghiệm thu. Tạo, Direct, nhận, đóng thiếu, điều chỉnh tồn và các quyết định kiểm quỹ/phiếu nộp chỉ là state phiên minh họa, không gọi backend/API. Đăng nhập/quên/đặt lại mật khẩu không thuộc router review này.

Phiếu thu `/receipts` dùng `site/kind/from/to/q/page/code/context`; sửa tiền `/receipts/corrections/amount`, sửa khách `/receipts/corrections/customer/edit` giữ mã phiếu. Các route xem lại `review/customer/customer-refund` giữ `request/context/code`, trở lại form bằng `draft`; tất cả giữ sidebarST-025. Hai snapshot minh họa `standard/refund` độc lập. Gửi chưa đổi nợ/quỹ, duyệt có xác nhận; link Sổ nợ/Quỹ giữ context nhưng màn đích chưa triển khai. [Checklist/ảnh/giới hạn](evidence/receipts-ui-20261208.md).

Đơn bán dùng `/sales` với `site/from/to/kind/status/q/page/code`; ngày ca tính theo ngày bắt đầu. `/returns` dùng `tab/site/code` tách trả tự động, lịch sử chia thủ công và hủy đơn. `/sales/reversal?code=…`, `/sales/price-correction?code=…` giữ sidebar Đơn bán; `/sales/legacy-review?code=…` giữ Trả hàng. Liên kết sổ nợ giữ đúng khách và sạp gốc. Các quyết định chỉ cập nhật state phiên, không ghi tiền/tồn thật. Đổi query giữ focus control đang thao tác; đổi đường dẫn trang/chứng từ chuyển focus main. [Checklist và ảnh](evidence/sales-ui-20261208.md).

Quản trị dùng `/sites`, `/suppliers`, `/reasons`, `/roles` với `?new=1` hoặc `?id=…`; tài khoản `/employees` và `/employees/edit?id=…` dùng cùng form theo hai nguồn MCP có main giống nhau. `/employees/form` là frame tạo tài khoản và danh sách bên phải; cả ba giữ sidebar Nhân viên active. Mở tồn đầu từ Sạp giữ đúng `code` qua router. Các thay đổi danh mục/tài khoản/quyền chỉ là phiên minh họa. [Checklist và ảnh](evidence/admin-ui-20261208.md).

Tồn đầu dùng `/opening-stock` hoặc `/opening-stock/wizard`, giữ `?code=…` qua các bước review/result/line; sửa dòng có `line`, thêm lô mới có `mode=new`. ST-043/044/051/085/086 giữ sidebar Tồn đầu sổ kho active. Sổ kho `/inventory/ledger` dùng `site/product/lot/date/page/before`; `?opening=…` xem riêng chứng từ bootstrap đã xác nhận trong phiên, không gộp lẫn17lô vận hành. [Checklist/ảnh và giới hạn](evidence/opening-ui-20261208.md).

Tồn kho dùng `site/product/page/pair` ở `/inventory`; chi tiết lô `/inventory/lots/movements?lot=…` giữ link về tồn kho hoặc lịch sử theo `from`. Điều chỉnh nhận `lot` hoặc `reference`, xem lại chưa ghi; xác nhận mô phỏng mở `/inventory/adjustments?code=DC-DEMO-…`, lịch sử chỉ đọc và sửa sai tạo phiếu tham chiếu. ST-065 giữ sidebar Tồn kho toàn chợ active. [Checklist và ảnh](evidence/inventory-ui-20261208.md).

Nhóm quỹ dùng `?code=…` để giữ đúng chứng từ ở `/cash-counts`, `/cash-deposits`, `/cash-deposits/confirm`, `/cash-deposits/cancel`. ST-029/ST-082 chung nội dung theo hai frame MCP giống nhau; confirm/cancel giữ sidebar Nộp tiền về chủ. Phiếu không tồn tại có trạng thái rõ, đổi mã không giữ kết quả trước. [Checklist và ảnh](evidence/cash-ui-20261208.md).

Chi tiết /purchase-plans/details/PN-0312-01?action=close-short; sửa/phát hành nháp mở đúng chi tiết theo code; nhận /purchase-plans/receive?code=…, xem lại /purchase-plans/receive/review?code=…. Mã/thao tác là context frontend, không phải request ghi native. Chi tiết/nhận/xem lại giữ sidebar Kế hoạch & Phiếu nhập active; Nhập trực tiếp giữ mục riêng.

`/` và entry cũ `/crm.html` chuyển về Dashboard; `/crm.html#ST-002` chuyển về `/purchase-plans`. URL lạ có trang không tìm thấy và link về Dashboard. Vite dev và preview có HTML fallback cho URL mở trực tiếp/tải lại; assets/module/API không bị rewrite thành trang CRM. Khi triển khai ngoài Vite, host tĩnh cần fallback các URL giao diện về `public/crm-ui/crm.html`, giữ assets dưới `/crm-ui/`; chưa cấu hình deploy hoặc route Laravel trong hạng mục này. [Cơ chế history của Vue Router](https://router.vuejs.org/guide/essentials/history-mode).

## Danh mục route

| Mã | Màn hình | URL |
|---|---|---|
| ST-001 | Dashboard toàn chợ | `/dashboard` |
| ST-002 | Kế hoạch & Danh sách phiếu nhập | `/purchase-plans` |
| ST-003 | Chờ chốt giá phiếu nhập | `/lot-costs` |
| ST-004 | Kỳ vận hành & Duyệt kiểm kê | `/business-periods` |
| ST-005 | Quản lý sản phẩm | `/products` |
| ST-006 | Khách sỉ & Công nợ | `/customers` |
| ST-007 | Đối soát quỹ & Phiếu thu | `/cash-reconciliation` |
| ST-008 | Tồn kho toàn chợ | `/inventory` |
| ST-009 | Tạo phiếu nhập dự kiến | `/purchase-plans/create` |
| ST-010 | Chi tiết phiếu nhập & Đóng thiếu | `/purchase-plans/details/:code?` |
| ST-011 | Nhập kho trực tiếp | `/goods-receipts/create` |
| ST-012 | Điều chỉnh tồn | `/inventory/adjustments/create` |
| ST-013 | Lịch sử điều chỉnh tồn | `/inventory/adjustments` |
| ST-014 | Trả hàng & Cấn nợ | `/returns` |
| ST-015 | ADM01 Quản lý Sạp | `/sites` |
| ST-016 | ADM02 Quản lý Nhân viên | `/employees` |
| ST-017 | ADM03 Vai trò & Quyền | `/roles` |
| ST-018 | ADM04 Nhà cung cấp | `/suppliers` |
| ST-019 | ADM05 Hồ sơ & Form Khách hàng | `/customers/details/:id?` |
| ST-020 | Chi tiết & Form Sản phẩm | `/products/details/:id?` |
| ST-021 | ADM07 Danh mục Lý do | `/reasons` |
| ST-023 | AUTH02 Tài khoản của tôi | `/account` |
| ST-024 | FIN01 Đơn bán, Hủy & Sửa giá | `/sales` |
| ST-025 | FIN02 Phiếu thu & Sửa sai | `/receipts` |
| ST-026 | FIN04 Quỹ & Nguồn tiền | `/cash-funds` |
| ST-027 | FIN05 Duyệt kiểm quỹ | `/cash-counts` |
| ST-028 | FIN06 Bàn giao & Trách nhiệm | `/handoffs` |
| ST-029 | FIN07 Nộp tiền quản lý | `/cash-deposits` |
| ST-030 | FIN08 Sổ nợ, Nợ đầu & Điều chỉnh | `/debt-ledger` |
| ST-031 | FIN09 Chuyển sổ kỳ kế toán | `/accounting-periods` |
| ST-032 | INV01 Tồn đầu, Sổ kho & Lịch sử giữ hàng | `/opening-stock` |
| ST-033 | RPT01 Báo cáo & Xuất CSV | `/reports` |
| ST-034 | NTF01 Hộp thư thông báo | `/notifications` |
| ST-035 | NTF02 Tùy chọn thông báo đẩy | `/notifications/preferences` |
| ST-036 | NTF03 Thông báo tổng Admin | `/broadcasts` |
| ST-037 | NTF04 Trạng thái thông báo | `/notifications/status` |
| ST-038 | SYS01 Bộ trạng thái UI & Toast | `/ui-states` |
| ST-039 | Sửa phiếu thu (Đổi khách hàng — đủ nợ) | `/receipts/corrections/customer` |
| ST-040 | Sửa phiếu thu (Đổi khách — vượt nợ sinh hoàn tiền) | `/receipts/corrections/customer-refund` |
| ST-041 | Chuyển sang quản lý tiền · Bước 1: Chuẩn bị | `/accounting-periods/prepare` |
| ST-042 | Chuyển sang quản lý tiền · Bước 2: Đóng băng cơ sở cũ | `/accounting-periods/freeze` |
| ST-043 | Tồn đầu · Bước Xem lại & Xác nhận kiểm đếm | `/opening-stock/review` |
| ST-044 | Tồn đầu · Kết quả Đã ghi sổ | `/opening-stock/result` |
| ST-045 | Quản lý kỳ · Kích hoạt / Hủy / Bỏ qua sạp / Chặn đóng kỳ | `/business-periods/actions` |
| ST-046 | Quản trị · Sửa tài khoản & Đổi sạp | `/employees/edit` |
| ST-047 | Tài khoản cá nhân · Đổi mật khẩu | `/account/password` |
| ST-048 | Báo cáo Vận hành chi tiết | `/reports/operations/details` |
| ST-049 | Nhận hàng theo kế hoạch (Form mở) | `/purchase-plans/receive` |
| ST-050 | Nhận hàng theo kế hoạch (Xem lại & Kết quả) | `/purchase-plans/receive/review` |
| ST-051 | Tồn đầu · Drawer Thêm/Sửa 1 dòng | `/opening-stock/line` |
| ST-052 | Báo cáo Tài chính · Doanh thu | `/reports/finance/revenue` |
| ST-053 | Báo cáo Tài chính · Thực thu | `/reports/finance/receipts` |
| ST-054 | Báo cáo Tài chính · Công nợ | `/reports/finance/debt` |
| ST-055 | Báo cáo Tài chính · Quỹ tiền mặt | `/reports/finance/cash` |
| ST-056 | Báo cáo Tài chính · Bàn giao - Người giữ tiền | `/reports/finance/handoffs` |
| ST-057 | Báo cáo Vận hành · Tổng quan | `/reports/operations` |
| ST-058 | Báo cáo Vận hành · Bán hàng | `/reports/operations/sales` |
| ST-059 | Báo cáo Vận hành · Tồn kho | `/reports/operations/inventory` |
| ST-060 | Báo cáo Vận hành · Hao hụt | `/reports/operations/losses` |
| ST-061 | Báo cáo Vận hành · Điều chuyển cũ (Lịch sử) | `/reports/operations/legacy-transfers` |
| ST-062 | Báo cáo · Xuất CSV & Trạng thái Số liệu đã thay đổi | `/reports/export` |
| ST-063 | Báo cáo · Bộ chọn thời gian 4 chế độ | `/reports/date-filter` |
| ST-064 | Bàn giao · Hoạt động trong khoảng | `/handoffs/activity` |
| ST-065 | Tồn kho · Chi tiết biến động lô | `/inventory/lots/movements` |
| ST-066 | QA01 · Thông báo tổng — Danh sách | `/broadcasts/list-preview` |
| ST-067 | QA02 · Thông báo tổng — Soạn | `/broadcasts/create` |
| ST-068 | QA03 · Thông báo tổng — Xem lại và gửi | `/broadcasts/review` |
| ST-069 | QA04 · Thông báo tổng — Chi tiết đã gửi | `/broadcasts/details` |
| ST-070 | QA05 · Trạng thái thông báo — Admin | `/notifications/status/admin` |
| ST-071 | QA06 · Tùy chọn push (8 công tắc) | `/notifications/preferences/preview` |
| ST-072 | QA07 · Hộp thư — Chi tiết thông báo mở | `/notifications/details` |
| ST-073 | QA08 · Sửa phiếu thu — Form sửa số tiền | `/receipts/corrections/amount` |
| ST-074 | QA09 · Sửa phiếu thu — Form sửa khách | `/receipts/corrections/customer/edit` |
| ST-075 | QA10 · Sửa phiếu thu — Preview & Chờ duyệt | `/receipts/corrections/review` |
| ST-076 | QA11 · Đảo toàn bộ đơn bán — Modal & Kết quả | `/sales/reversal` |
| ST-077 | QA12 · Sửa giá đơn cũ — Form & Preview | `/sales/price-correction` |
| ST-078 | QA13 · Hồ sơ cũ & Hủy đơn cần đối soát | `/sales/legacy-review` |
| ST-079 | QA14 · Khởi tạo nợ đầu — Form & Xem lại | `/debt-ledger/opening` |
| ST-080 | QA15 · Điều chỉnh công nợ — Drawer thật | `/debt-ledger/adjustments/create` |
| ST-081 | QA16 · Chuyển sang quản lý tiền (3 bước) | `/accounting-periods/wizard` |
| ST-082 | QA17 · Xác nhận tiền nộp quản lý | `/cash-deposits/confirm` |
| ST-083 | QA18 · Hủy phiếu nộp chưa giao — Modal | `/cash-deposits/cancel` |
| ST-084 | QA19 · Bàn giao — Giải quyết trách nhiệm | `/handoffs/resolution` |
| ST-085 | QA20 · Tồn đầu — Nháp, Xem lại & Ghi sổ | `/opening-stock/wizard` |
| ST-086 | QA21 · Sổ kho & Lịch sử giữ hàng/hao hụt | `/inventory/ledger` |
| ST-087 | QA22 · Quản lý kỳ — Tabs mở & Modal | `/business-periods/review` |
| ST-088 | QA23 · Nhân viên — Form tạo/sửa tài khoản | `/employees/form` |
| ST-089 | QA24 · Báo cáo tách bạch & Bộ trạng thái UI | `/reports/states` |
| ST-090 | Header · Tìm chức năng | `/ui/header/search` |
| ST-091 | Header · Thông báo & Tạo mới | `/ui/header/notifications` |
| ST-092 | Thêm sản phẩm mới (Modal) | `/products/create` |

ST-003 đọc HTML MCP mới ngày08/12: nội dung Chờ chốt giá phiếu nhập, giữ URL `/lot-costs`. Từ chi tiết dùng `/lot-costs?code=…`; lọc đúng phiếu và có link bỏ phạm vi. Sidebar mở màn thật, không trang chờ.


ST-004/ST-087 có danh sách kỳ/form/participant, ST-045 thao tác. Hai route con giữ sidebar ST-004 active và query period/site; không có writer ca. ST-092 là frame modal thêm sản phẩm mới trên MCP, đã có source. Catalog hiện91URL,91có source,0chờ triển khai; [audit đối chiếu MCP và component](../DANH_SACH_CRM_HIEN_TAI.md).

Nhóm sản phẩm: ST-005/ST-092 dùng chung catalog làm nền, ST-092 mở native dialog. ST-020 nhận ID ổn định trong /products/details/:id?, thiếu/unknown không tự chọn sản phẩm khác. Các link dòng/headerquickcreate dùng route; child routes giữ ST-005 active.


Nhóm khách hàng: `/customers?customer=customer-1&site=2&q=…&page=…` giữ context chọn khách/lọc sạp; Hồ sơ & Sổ cái mở `/customers/details/customer-1?site=2`. `/customers/details?mode=create` mở form mới. Thiếu ID không tự mở khách đầu tiên, ID lạ có trạng thái không tìm thấy. ST-019 giữ sidebar Khách sỉ & Công nợ active; form chỉ cập nhật metadata mock, công nợ và hạn mức chỉ đọc. [Bằng chứng](evidence/customers-ui-20261208.md).
