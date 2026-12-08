# Danh sách màn CRM Sáng — vòng frontend hiện tại

Đối chiếu trực tiếp danh sách Stitch MCP ngày08/12/2026 với component thực tế của từng route Vue. “Có source” chỉ xác nhận component đã dựng; checkbox nghiệm thu vẫn để trống khi chưa đủ QA/ảnh đối chiếu.

Toàn project **244 screen**; **91 CRM Sáng**, **89 CRM Tối**. Vòng UI-only có **91/91 route có source**, **0 chờ triển khai**, **0 nghiệm thu toàn frame**.

ST-022 đăng nhập không còn trên MCP hiện tại; không thêm lại vào phạm vi. Frame mới **Thêm sản phẩm mới (Modal)** được đặt mã **ST-092** để giữ nguyên các mã cũ, URL `/products/create`, được theo dõi cùng nhóm ST-005/ST-020 theo trạng thái source trong bảng. Số mục hiện tại là91, thay mốc90 của kiểm kê trước.

ST-004/ST-087 hiện có cùng nội dung main trong HTML MCP, dùng chung component; ST-045 là bố cục thao tác riêng. Hai trạng thái Header đã có source trên Dashboard hiện tại với panel tương ứng mở; QA hình ảnh vẫn còn chờ.

Nhóm **Kế hoạch và phiếu nhập** đã đủ7UI/router (ST-002/003/009/010/011/049/050). [Đối chiếu MCP và hoàn thiện URL danh sách](docs/evidence/purchase-list-context-20261208.md): cả7nguồn không đổi, giữ bộ lọc/trang qua router;51/51kiểm tra và build đạt. [Ảnh lịch sử gần nhất](docs/evidence/purchase-history-20261208.md); QA/ảnh mới và nghiệm thu toàn frame vẫn mở.

Nhóm **Sổ nợ và Quỹ tiền** đã có thêm 4 UI/router (ST-026/030/079/080). [Checklist và ảnh đối chiếu](docs/evidence/debt-funds-ui-20261208.md); nghiệm thu toàn frame vẫn mở.

Nhóm **Bàn giao và trách nhiệm** đã có thêm3 UI/router (ST-028/064/084). [Checklist và ảnh đối chiếu](docs/evidence/handoffs-ui-20261208.md); ST-056 báo cáo cha và xuất CSV còn chờ, nghiệm thu toàn frame vẫn mở.

Nhóm **Báo cáo tài chính và tổng hợp** thêm9UI/router (ST-033/052/053/054/055/056/062/063/089). [Checklist](docs/evidence/financial-ui-20261208.md); source có, browser QA và ảnh còn chờ vì Computer Use không xác định được URL. Sáu frame vận hành ST-048/057–061 hiện đã có source ở nhóm dưới.

Nhóm **Báo cáo vận hành** có thêm6UI/router ST-048/057/058/059/060/061; toàn nhóm Báo cáo15frame đã có source. [Checklist/source và QA còn chờ](docs/evidence/operations-ui-20261208.md); chưa nghiệm thu100%.

Nhóm **Thông báo** thêm11UI/router ST-034/035/036/037/066–072; header cùng hộp thư, phát hành và retry chỉ state phiên. [Checklist và QA còn chờ](docs/evidence/notifications-ui-20261208.md); chưa nghiệm thu100%.

Nhóm **Tài khoản, bộ trạng thái và Header** thêm5UI/router ST-023/047/038/090/091. [Checklist và QA còn chờ](docs/evidence/system-views-ui-20261208.md); chưa nghiệm thu100%.

Nhóm **Chuyển sang quản lý tiền** thêm4UI/router ST-031/041/042/081 theo MCP mới; source toàn CRM đủ91/91, không còn route chờ triển khai. [Checklist và giới hạn](docs/evidence/cutover-ui-20261208.md);268/268kiểm tra toàn frontend và build đạt. QA native, ảnh mới và nghiệm thu100% còn chờ.

| Mã | Tên | URL | Source | Nghiệm thu Sáng |
| --- | --- | --- | --- | --- |
| ST-001 | CRM Admin · Dashboard toàn chợ | `/dashboard` | Có | [ ] |
| ST-002 | CRM Admin · Kế hoạch & Danh sách phiếu nhập | `/purchase-plans` | Có | [ ] |
| ST-003 | CRM Admin · Lô chờ giá & Tất cả lô | `/lot-costs` | Có | [ ] |
| ST-004 | CRM Admin · Kỳ vận hành & Duyệt kiểm kê | `/business-periods` | Có | [ ] |
| ST-005 | CRM Admin · Quản lý sản phẩm | `/products` | Có | [ ] |
| ST-006 | CRM Admin · Khách sỉ & Công nợ | `/customers` | Có | [ ] |
| ST-007 | CRM Admin · Đối soát quỹ & Phiếu thu | `/cash-reconciliation` | Có | [ ] |
| ST-008 | CRM Admin · Tồn kho toàn chợ | `/inventory` | Có | [ ] |
| ST-009 | CRM Admin · Tạo phiếu nhập dự kiến | `/purchase-plans/create` | Có | [ ] |
| ST-010 | CRM Admin · Chi tiết phiếu nhập & Đóng thiếu | `/purchase-plans/details/:code?` | Có | [ ] |
| ST-011 | CRM Admin · Nhập kho trực tiếp | `/goods-receipts/create` | Có | [ ] |
| ST-012 | CRM Admin · Điều chỉnh tồn | `/inventory/adjustments/create` | Có | [ ] |
| ST-013 | CRM Admin · Lịch sử điều chỉnh tồn | `/inventory/adjustments` | Có | [ ] |
| ST-014 | CRM Admin · Trả hàng & Cấn nợ | `/returns` | Có | [ ] |
| ST-015 | CRM Admin · ADM01 Quản lý Sạp | `/sites` | Có | [ ] |
| ST-016 | CRM Admin · ADM02 Quản lý Nhân viên | `/employees` | Có | [ ] |
| ST-017 | CRM Admin · ADM03 Vai trò & Quyền | `/roles` | Có | [ ] |
| ST-018 | CRM Admin · ADM04 Nhà cung cấp | `/suppliers` | Có | [ ] |
| ST-019 | CRM Admin · ADM05 Hồ sơ & Form Khách hàng | `/customers/details/:id?` | Có | [ ] |
| ST-020 | CRM Admin · ADM06 Chi tiết & Form Sản phẩm | `/products/details/:id?` | Có | [ ] |
| ST-021 | CRM Admin · ADM07 Danh mục Lý do | `/reasons` | Có | [ ] |
| ST-023 | CRM Admin · AUTH02 Tài khoản của tôi | `/account` | Có | [ ] |
| ST-024 | CRM Admin · FIN01 Đơn bán, Hủy & Sửa giá | `/sales` | Có | [ ] |
| ST-025 | CRM Admin · FIN02 Phiếu thu & Sửa sai | `/receipts` | Có | [ ] |
| ST-026 | CRM Admin · FIN04 Quỹ & Nguồn tiền | `/cash-funds` | Có | [ ] |
| ST-027 | CRM Admin · FIN05 Duyệt kiểm quỹ | `/cash-counts` | Có | [ ] |
| ST-028 | CRM Admin · FIN06 Bàn giao & Trách nhiệm | `/handoffs` | Có | [ ] |
| ST-029 | CRM Admin · FIN07 Nộp tiền quản lý | `/cash-deposits` | Có | [ ] |
| ST-030 | CRM Admin · FIN08 Sổ nợ, Nợ đầu & Điều chỉnh | `/debt-ledger` | Có | [ ] |
| ST-031 | CRM Admin · FIN09 Chuyển sổ kỳ kế toán | `/accounting-periods` | Có | [ ] |
| ST-032 | CRM Admin · INV01 Tồn đầu, Sổ kho & Lịch sử giữ hàng | `/opening-stock` | Có | [ ] |
| ST-033 | CRM Admin · RPT01 Báo cáo & Xuất CSV | `/reports` | Có | [ ] |
| ST-034 | CRM Admin · NTF01 Hộp thư thông báo | `/notifications` | Có | [ ] |
| ST-035 | CRM Admin · NTF02 Tùy chọn thông báo đẩy | `/notifications/preferences` | Có | [ ] |
| ST-036 | CRM Admin · NTF03 Thông báo tổng Admin | `/broadcasts` | Có | [ ] |
| ST-037 | CRM Admin · NTF04 Trạng thái thông báo | `/notifications/status` | Có | [ ] |
| ST-038 | CRM Admin · SYS01 Bộ trạng thái UI & Toast | `/ui-states` | Có | [ ] |
| ST-039 | CRM · Sửa phiếu thu (Đổi khách hàng — đủ nợ) | `/receipts/corrections/customer` | Có | [ ] |
| ST-040 | CRM · Sửa phiếu thu (Đổi khách — vượt nợ sinh hoàn tiền) | `/receipts/corrections/customer-refund` | Có | [ ] |
| ST-041 | CRM · Chuyển sang quản lý tiền · Bước 1: Chuẩn bị | `/accounting-periods/prepare` | Có | [ ] |
| ST-042 | CRM · Chuyển sang quản lý tiền · Bước 2: Đóng băng cơ sở cũ | `/accounting-periods/freeze` | Có | [ ] |
| ST-043 | CRM · Tồn đầu · Bước Xem lại & Xác nhận kiểm đếm | `/opening-stock/review` | Có | [ ] |
| ST-044 | CRM · Tồn đầu · Kết quả Đã ghi sổ | `/opening-stock/result` | Có | [ ] |
| ST-045 | CRM · Quản lý kỳ · Kích hoạt / Hủy / Bỏ qua sạp / Chặn đóng kỳ | `/business-periods/actions` | Có | [ ] |
| ST-046 | CRM · Quản trị · Sửa tài khoản & Đổi sạp | `/employees/edit` | Có | [ ] |
| ST-047 | CRM · Tài khoản cá nhân · Đổi mật khẩu | `/account/password` | Có | [ ] |
| ST-048 | CRM · Báo cáo Vận hành chi tiết | `/reports/operations/details` | Có | [ ] |
| ST-049 | CRM · Nhận hàng theo kế hoạch (Form mở) | `/purchase-plans/receive` | Có | [ ] |
| ST-050 | CRM · Nhận hàng theo kế hoạch (Xem lại & Kết quả) | `/purchase-plans/receive/review` | Có | [ ] |
| ST-051 | CRM · Tồn đầu · Drawer Thêm/Sửa 1 dòng | `/opening-stock/line` | Có | [ ] |
| ST-052 | CRM · Báo cáo Tài chính · Doanh thu | `/reports/finance/revenue` | Có | [ ] |
| ST-053 | CRM · Báo cáo Tài chính · Thực thu | `/reports/finance/receipts` | Có | [ ] |
| ST-054 | CRM · Báo cáo Tài chính · Công nợ | `/reports/finance/debt` | Có | [ ] |
| ST-055 | CRM · Báo cáo Tài chính · Quỹ tiền mặt | `/reports/finance/cash` | Có | [ ] |
| ST-056 | CRM · Báo cáo Tài chính · Bàn giao - Người giữ tiền | `/reports/finance/handoffs` | Có | [ ] |
| ST-057 | CRM · Báo cáo Vận hành · Tổng quan | `/reports/operations` | Có | [ ] |
| ST-058 | CRM · Báo cáo Vận hành · Bán hàng | `/reports/operations/sales` | Có | [ ] |
| ST-059 | CRM · Báo cáo Vận hành · Tồn kho | `/reports/operations/inventory` | Có | [ ] |
| ST-060 | CRM · Báo cáo Vận hành · Hao hụt | `/reports/operations/losses` | Có | [ ] |
| ST-061 | CRM · Báo cáo Vận hành · Điều chuyển cũ (Lịch sử) | `/reports/operations/legacy-transfers` | Có | [ ] |
| ST-062 | CRM · Báo cáo · Xuất CSV & Trạng thái Số liệu đã thay đổi | `/reports/export` | Có | [ ] |
| ST-063 | CRM · Báo cáo · Bộ chọn thời gian 4 chế độ | `/reports/date-filter` | Có | [ ] |
| ST-064 | CRM · Bàn giao · Hoạt động trong khoảng | `/handoffs/activity` | Có | [ ] |
| ST-065 | CRM · Tồn kho · Chi tiết biến động lô | `/inventory/lots/movements` | Có | [ ] |
| ST-066 | QA01 · Thông báo tổng — Danh sách | `/broadcasts/list-preview` | Có | [ ] |
| ST-067 | QA02 · Thông báo tổng — Soạn | `/broadcasts/create` | Có | [ ] |
| ST-068 | QA03 · Thông báo tổng — Xem lại và gửi | `/broadcasts/review` | Có | [ ] |
| ST-069 | QA04 · Thông báo tổng — Chi tiết đã gửi | `/broadcasts/details` | Có | [ ] |
| ST-070 | QA05 · Trạng thái thông báo — Admin | `/notifications/status/admin` | Có | [ ] |
| ST-071 | QA06 · Tùy chọn push (8 công tắc) | `/notifications/preferences/preview` | Có | [ ] |
| ST-072 | QA07 · Hộp thư — Chi tiết thông báo mở | `/notifications/details` | Có | [ ] |
| ST-073 | QA08 · Sửa phiếu thu — Form sửa số tiền | `/receipts/corrections/amount` | Có | [ ] |
| ST-074 | QA09 · Sửa phiếu thu — Form sửa khách | `/receipts/corrections/customer/edit` | Có | [ ] |
| ST-075 | QA10 · Sửa phiếu thu — Preview & Chờ duyệt | `/receipts/corrections/review` | Có | [ ] |
| ST-076 | QA11 · Đảo toàn bộ đơn bán — Modal & Kết quả | `/sales/reversal` | Có | [ ] |
| ST-077 | QA12 · Sửa giá đơn cũ — Form & Preview | `/sales/price-correction` | Có | [ ] |
| ST-078 | QA13 · Hồ sơ cũ & Hủy đơn cần đối soát | `/sales/legacy-review` | Có | [ ] |
| ST-079 | QA14 · Khởi tạo nợ đầu — Form & Xem lại | `/debt-ledger/opening` | Có | [ ] |
| ST-080 | QA15 · Điều chỉnh công nợ — Drawer thật | `/debt-ledger/adjustments/create` | Có | [ ] |
| ST-081 | QA16 · Chuyển sang quản lý tiền (3 bước) | `/accounting-periods/wizard` | Có | [ ] |
| ST-082 | QA17 · Xác nhận tiền nộp quản lý | `/cash-deposits/confirm` | Có | [ ] |
| ST-083 | QA18 · Hủy phiếu nộp chưa giao — Modal | `/cash-deposits/cancel` | Có | [ ] |
| ST-084 | QA19 · Bàn giao — Giải quyết trách nhiệm | `/handoffs/resolution` | Có | [ ] |
| ST-085 | QA20 · Tồn đầu — Nháp, Xem lại & Ghi sổ | `/opening-stock/wizard` | Có | [ ] |
| ST-086 | QA21 · Sổ kho & Lịch sử giữ hàng/hao hụt | `/inventory/ledger` | Có | [ ] |
| ST-087 | QA22 · Quản lý kỳ — Tabs mở & Modal | `/business-periods/review` | Có | [ ] |
| ST-088 | QA23 · Nhân viên — Form tạo/sửa tài khoản | `/employees/form` | Có | [ ] |
| ST-089 | QA24 · Báo cáo tách bạch & Bộ trạng thái UI | `/reports/states` | Có | [ ] |
| ST-090 | CRM · Header · Tìm chức năng | `/ui/header/search` | Có | [ ] |
| ST-091 | CRM · Header · Thông báo & Tạo mới | `/ui/header/notifications` | Có | [ ] |
| ST-092 | CRM Admin · Thêm sản phẩm mới (Modal) | `/products/create` | Có | [ ] |

Kiểm kê máy đọc: [JSON](docs/evidence/CRM-current-ui-audit-20261208.json). Nguồn MCP: [catalog](docs/design/stitch-source/catalog-20261208.json). Chạy lại từ thư mục backend: `node scripts/audit-crm-screens.mjs`. Không kế thừa19tick QA revision Inertia cũ vào vòng UI-only.
