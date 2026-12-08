# Danh sách và checklist màn hình CRM theo Stitch

- [x] **UI-CUTOVER-SOURCE42 — 08/12/2026:** Thêm bốn frame ST-031/041/042/081 theo MCP mới: chuẩn bị, đóng băng và kích hoạt; ST-031/081 cùng main dùng chung Cutover. Router giữ code/site và sidebar ST-031; khởi tạo nợ đầu đúng đợt/sạp trước hoặc sau kích hoạt, không ép khách chưa khởi tạo thành0. Typecheck/build và toàn bộ frontend268/268kiểm tra đạt; audit91/91source,0pending,0nghiệm thu toàn frame. QA native/bốn cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/cutover-ui-20261208.md). Không backend/API/DB.
- [ ] **UI-CUTOVER-QA42:** Chờ QA native và bốn cặp ảnh mới, chưa chứng nhận100% mọi trạng thái toàn frame.

- [x] **UI-PURCHASE-CONTEXT41 — 08/12/2026:** Rà mới MCP đủ 7 frame Sáng của nhóm Kế hoạch và phiếu nhập; nguồn không đổi, đã đủ UI/router. Hoàn thiện ST-002 giữ q/site/status/page trong URL, Back/Forward/reload, URL lỗi và đóng xác nhận xóa khi đổi phạm vi. Typecheck/build và 51/51 kiểm tra đạt. Không tăng số màn: 87/91 source, 4 pending, 0 nghiệm thu toàn frame. [Checklist/giới hạn](docs/evidence/purchase-list-context-20261208.md). Không backend/API/DB.
- [ ] **UI-PURCHASE-QA41:** Chờ QA native và ảnh mới; không dùng các ảnh lịch sử để tick nghiệm thu lượt này.


- [x] **UI-SYSTEM-SOURCE40 — source/router UI-only:** Thêm source5frame ST-023/047/038/090/091 theo MCP: form tài khoản chung,6nhóm tổng hợp/15trạng thái UI, Dashboard với search hoặc thông báo mở và mẫu Tạo mới/Giao diện. Header/menu tái sử dụng, không dựng Dashboard mock khác. Password chỉ kiểm constraint rồi xóa input; CSV6nhóm giữ phạm vi và guard snapshot. Typecheck/build,53kiểm tra và7kiểm tra sau guard CSV đạt. Audit87/91source,4pending,0nghiệm thu toàn frame. QA native/5cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/system-views-ui-20261208.md). Không backend/API/DB hoặc đổi mật khẩu thật.
- [ ] **UI-SYSTEM-QA40:** Chờ5cặp ảnh và QA native, chưa chốt100% toàn frame.

- [x] **UI-NOTIFICATIONS-SOURCE39 — source/router UI-only:** Thêm source11frame ST-034/035/036/037/066–072 theo HTML MCP mới: hộp thư/chi tiết,8tùy chọn push, lượt gửi, kết nối, danh sách/soạn/xem lại/chi tiết thông báo tổng và cấu hình. Nối router/sidebar/header cùng số chưa đọc; đọc không duyệt chứng từ, chưa rõ kết quả giữ cùng request, retry chỉ lỗi cấu hình còn hạn. Typecheck/build,22kiểm tra và11notifications sau guard đạt. Audit82/91source,9pending,0nghiệm thu toàn frame. QA native/11cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/notifications-ui-20261208.md). Không backend/API/DB hoặc gửi thông báo thật.
- [ ] **UI-NOTIFICATIONS-QA39:** QA native và11cặp ảnh còn chờ.

- [x] **UI-OPERATIONS-SOURCE38 — source/router UI-only:** Thêm source 6 frame ST-048/057/058/059/060/061 theo HTML MCP mới: Tổng quan, Bán hàng, Tồn kho, Giá vốn, Hao hụt và Điều chuyển cũ chỉ đọc. Nối router/sidebar Báo cáo, bộ lọc bán/kho độc lập, mốc giá riêng, truy nguyên lô/chứng từ và CSV toàn kết quả. Typecheck/build và46/46kiểm tra đạt. Audit71/91source,20pending,0nghiệm thu toàn frame. QA native và6cặp ảnh còn chờ vì Computer Use dừng do không xác định được URL Chrome. [Checklist/giới hạn](docs/evidence/operations-ui-20261208.md). Không backend/API/DB.
- [ ] **UI-OPERATIONS-QA38:** Chờ QA native và6cặp ảnh, chưa chốt100% toàn frame.

- [x] **UI-FINANCIAL-SOURCE36 — source/router UI-only:** Thêm source9frame ST-033/052/053/054/055/056/062/063/089 theo HTML MCP mới, nối router/sidebar Báo cáo và chứng từ. Bộ lọc4mode, Số gốc/Hiệu lực, prefix/null và CSV toàn kết quả có fingerprint/quyền/SHA256; ST-064 xuất đúng activity riêng. Typecheck/build và34kiểm tra đạt. Audit65/91source,26pending,0nghiệm thu toàn frame. Computer Use dừng vì không xác định được URL Chrome; QA native và9cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/financial-ui-20261208.md). Không backend/API/DB.
- [ ] **UI-FINANCIAL-QA36:** QA desktop rộng/hẹp, bàn phím/reduced motion và9cặp ảnh nguồn/CRM chưa thực hiện; không kế thừa tick từ source.

- [x] **UI-PURCHASE-HISTORY35 — vòng UI-only Sáng:** Rà mới MCP đủ7frame Sáng của nhóm, HTML khớp và7UI/router đã có. Hoàn thiện lịch sử thực nhận ST-050 theo code/receipt, nối từ chi tiết và cảnh báo trùng; chỉ xem, giữ lượng/giá/phần chờ tại từng lần nhận. Căn chỉnh bảng ST-049 theo Stitch và lượng nguyên trong chi tiết. Typecheck/build,49kiểm tra và16kiểm tra sau chỉnh cuối đạt; Chrome3cặp nguồn/CRM,10ảnh gồm desktop hẹp/focus/URL sai. [Checklist và giới hạn](docs/evidence/purchase-history-20261208.md). Không cộng frame mới hoặc chứng nhận100%; không backend/API/DB.

**Vòng UI-only hiện tại:** xem [danh sách kiểm kê mới](DANH_SACH_CRM_HIEN_TAI.md) ngày08/12/2026:91frame Sáng, **91route có source,0chờ triển khai,0nghiệm thu toàn frame**. Các tick lịch sử bên dưới không chứng nhận vòng viết lại; QA native và ảnh mới còn mở.

Cập nhật ngày **07/12/2026**.

**KH đã duyệt thiết kế Stitch. Yêu cầu triển khai: giống 100% thiết kế đã duyệt.** Đây là mẫu chuẩn để thực hiện và nghiệm thu, không phải ảnh tham khảo để tự thiết kế lại.

Nguồn: [Dự án Stitch](https://stitch.google.com/projects/12100456644064816762), tên dự án hiện tại **Flutter App UI Design**. Danh sách bên dưới chỉ kiểm kê phần **CRM web**, không tính Flutter Mobile/iPad, bảng design system, tài liệu hoặc ảnh đính kèm trên canvas.

## Số lượng đã đếm trực tiếp trên canvas

| Nhóm | Số màn/trạng thái khác tên | Bản Sáng | Bản Tối | Tổng frame |
|---|---:|---:|---:|---:|
| 65 màn CRM đã kiểm kê trước | 65 | 65 | 65 | 130 |
| Frame bổ sung QA01–QA24 | 24 | 24 | 24 | 48 |
| Header CRM bổ sung | 2 | 2 | 0 | 2 |
| **Tổng hiện tại** | **91** | **91** | **89** | **180** |

Mỗi dòng ở mục A/B/C theo dõi **một màn hoặc trạng thái bản Sáng** trong đợt hiện tại. 89 màn cũ có hai frame thiết kế Sáng/Tối; hai trạng thái Header mới hiện chỉ có bản Sáng. Bản Tối được làm sau và theo dõi riêng, không chặn tick bản Sáng. Các form, modal, drawer, bước xem lại và kết quả là các trạng thái riêng theo tên trên Stitch; không đồng nghĩa có 91 module hoặc 180 URL ứng dụng.

Đối chiếu Stitch MCP ở mốc ST-011: cả89 tên bản Sáng trong checklist khớp trong242 screen của project;242 không phải số màn CRM hoặc số cặp nghiệm thu. **Đính chính liên kết nghiệp vụ:** ST-011 là **Nhập kho trực tiếp**; nhận hàng theo kế hoạch là **ST-049/ST-050**. Các ghi chú cũ gọi luồng nhận kế hoạch là ST-011 được hiểu theo đính chính này; số kiểm thử và bằng chứng lịch sử giữ nguyên.

**Kiểm kê mới qua Stitch MCP ngày 07/12/2026:** 244 screen toàn project, trong đó **91 frame CRM Sáng + 89 frame CRM Tối = 180 frame CRM/QA**. So với danh sách cũ có thêm hai frame Header (ST-090/ST-091). Không lọc chỉ `DESKTOP` vì bộ chọn thời gian ST-063 thiếu metadata thiết bị. [Danh sách gọn Tên – checklist](DANH_SACH_MAN_HINH_CRM_SANG_STITCH.md) · [Bằng chứng MCP](docs/evidence/CRM-light-inventory-20261207.json).

## Quy tắc đánh dấu hiện hành — bản Sáng trước

Theo yêu cầu mới nhất ngày **07/12/2026**: “check list hết, vì giao diện tối làm sau”. Checkbox chính ở mục A/B/C chỉ theo dõi tiến độ **bản Sáng**; bản Tối làm trong đợt riêng.

- `[x]`: đã triển khai và kiểm tra phạm vi bản Sáng được ghi trong bằng chứng, Không chờ bản Tối mới tick Sáng.
- `[ ]`: chưa triển khai/chưa kiểm đủ phạm vi Sáng hoặc còn phần chưa chốt. ST-006 và ST-009 đã có nền nhưng vẫn giữ trống vì các gate riêng của bản Sáng.
- Thiết kế Stitch đã duyệt vẫn là chuẩn: giữ bố cục, typography, màu, spacing và control; dùng dữ liệu Laravel theo quyền. Không tự thêm nghiệp vụ hoặc số liệu mẫu vào vận hành.
- CRM hiện chỉ desktop: trang, bảng, form và phần tử bên trong giãn hợp lý theo viewport; không đóng khung theo chiều rộng frame và không mở việc mobile.
- Các sai khác hình thức, workflow phụ thuộc, pixel-diff, phục hồi hoặc kiểm tải còn mở trong bằng chứng vẫn phải theo dõi. Tick tiến độ Sáng không tự đóng những gate đó hay chứng nhận toàn bộ cặp Sáng/Tối đạt 100%.
- Sau mỗi màn: kiểm tra phù hợp, cập nhật checklist/bằng chứng, commit, push và xác minh remote. Ghi riêng kết quả bản Tối khi đến đợt đó.

## Tiến độ bản Sáng hiện tại

| Nhóm | Đã tích bản Sáng | Phần còn lại |
|---|---:|---|
| A — 64 màn CRM trong phạm vi | **19/64** | 2 màn đã có nền còn gate; 43 màn chưa chốt theo frame riêng |
| B — 24 màn QA bổ sung | **0/24** | 24 màn chưa chốt theo frame riêng |
| C — 2 trạng thái Header bổ sung | **0/2** | 2 frame chưa chốt riêng |
| **Tổng bản Sáng trong phạm vi** | **19/90** | **71 màn còn lại** |

Đã tích **19 màn Sáng có QA** (ST-001–005, ST-007–008, ST-010–021). **Đăng nhập ST-022 và quên mật khẩu đã hoàn tất, loại khỏi checklist theo yêu cầu KH.** Quên mật khẩu không có dòng riêng trong kiểm kê 91 frame CRM Sáng; vì vậy phạm vi còn **90 mục**, không phải 89. ST-006/ST-009 vẫn chưa chốt. Giữ nguyên mã ST; tiếp theo **ST-023 Sáng — Tài khoản của tôi**.

**130 frame nhóm A** là tổng thiết kế Sáng/Tối của 65 màn cũ. Tổng hiện tại có **180 frame CRM/QA**: 91 Sáng, 89 Tối; đây là số lượng thiết kế, không phải số frame đã hoàn thành.

## A. 64 màn CRM trong phạm vi — đã loại đăng nhập

- [x] **ST-001 — CRM Admin · Dashboard toàn chợ** — [Bằng chứng bản Sáng](docs/evidence/ST-001-light-controls-20261207.md).
- [x] **ST-002 — CRM Admin · Kế hoạch & Danh sách phiếu nhập** — [Bằng chứng bản Sáng](docs/evidence/ST-002-light-20261207.md).
- [x] **ST-003 — CRM Admin · Lô chờ giá & Tất cả lô** — [Bằng chứng bản Sáng](docs/evidence/ST-003-light-20261207.md).
- [x] **ST-004 — CRM Admin · Kỳ vận hành & Duyệt kiểm kê** — [Bằng chứng bản Sáng](docs/evidence/ST-004-light-20261207.md).
- [x] **ST-005 — CRM Admin · Quản lý sản phẩm** — [Bằng chứng bản Sáng](docs/evidence/ST-005-light-20261207.md).
- [ ] **ST-006 — CRM Admin · Khách sỉ & Công nợ** — Đã có nền Sáng; còn gate màu trạng thái/hạn mức trong nhật ký.
- [x] **ST-007 — CRM Admin · Đối soát quỹ & Phiếu thu** — [Bằng chứng bản Sáng](docs/evidence/ST-007-light-20261207.md).
- [x] **ST-008 — CRM Admin · Tồn kho toàn chợ** — [Bằng chứng bản Sáng](docs/evidence/ST-008-light-20261207.md).
- [ ] **ST-009 — CRM Admin · Tạo phiếu nhập dự kiến** — Đã có nền Sáng; còn khác biệt mã giữa mẫu và backend trong nhật ký.
- [x] **ST-010 — CRM Admin · Chi tiết phiếu nhập & Đóng thiếu** — [Bằng chứng bản Sáng](docs/evidence/ST-010-light-20261207.md).
- [x] **ST-011 — CRM Admin · Nhập kho trực tiếp** — [Bằng chứng bản Sáng](docs/evidence/ST-011-light-20261207.md).
- [x] **ST-012 — CRM Admin · Điều chỉnh tồn** — [Bằng chứng bản Sáng](docs/evidence/ST-012-light-20261207.md).
- [x] **ST-013 — CRM Admin · Lịch sử điều chỉnh tồn** — [Bằng chứng bản Sáng](docs/evidence/ST-013-light-20261207.md).
- [x] **ST-014 — CRM Admin · Trả hàng & Cấn nợ** — [Bằng chứng bản Sáng](docs/evidence/ST-014-light-20261207.md).
- [x] **ST-015 — CRM Admin · ADM01 Quản lý Sạp** — [Bằng chứng bản Sáng](docs/evidence/ST-015-light-20261207.md).
- [x] **ST-016 — CRM Admin · ADM02 Quản lý Nhân viên** — [Bằng chứng bản Sáng](docs/evidence/ST-016-light-20261207.md).
- [x] **ST-017 — CRM Admin · ADM03 Vai trò & Quyền** — [Bằng chứng bản Sáng](docs/evidence/ST-017-light-20261207.md).
- [x] **ST-018 — CRM Admin · ADM04 Nhà cung cấp** — [Bằng chứng bản Sáng](docs/evidence/ST-018-light-20261207.md).
- [x] **ST-019 — CRM Admin · ADM05 Hồ sơ & Form Khách hàng** — [Bằng chứng bản Sáng](docs/evidence/ST-019-light-20261207.md).
- [x] **ST-020 — CRM Admin · ADM06 Chi tiết & Form Sản phẩm** — [Bằng chứng bản Sáng](docs/evidence/ST-020-light-20261207.md).
- [x] **ST-021 — CRM Admin · ADM07 Danh mục Lý do** — [Bằng chứng bản Sáng](docs/evidence/ST-021-light-20261207.md).
- [ ] **ST-023 — CRM Admin · AUTH02 Tài khoản của tôi** — Màn tiếp theo của đợt bản Sáng.
- [ ] **ST-024 — CRM Admin · FIN01 Đơn bán, Hủy & Sửa giá**
- [ ] **ST-025 — CRM Admin · FIN02 Phiếu thu & Sửa sai**
- [ ] **ST-026 — CRM Admin · FIN04 Quỹ & Nguồn tiền**
- [ ] **ST-027 — CRM Admin · FIN05 Duyệt kiểm quỹ**
- [ ] **ST-028 — CRM Admin · FIN06 Bàn giao & Trách nhiệm**
- [ ] **ST-029 — CRM Admin · FIN07 Nộp tiền quản lý**
- [ ] **ST-030 — CRM Admin · FIN08 Sổ nợ, Nợ đầu & Điều chỉnh**
- [ ] **ST-031 — CRM Admin · FIN09 Chuyển sổ kỳ kế toán**
- [ ] **ST-032 — CRM Admin · INV01 Tồn đầu, Sổ kho & Lịch sử giữ hàng**
- [ ] **ST-033 — CRM Admin · RPT01 Báo cáo & Xuất CSV**
- [ ] **ST-034 — CRM Admin · NTF01 Hộp thư thông báo**
- [ ] **ST-035 — CRM Admin · NTF02 Tùy chọn thông báo đẩy**
- [ ] **ST-036 — CRM Admin · NTF03 Thông báo tổng Admin**
- [ ] **ST-037 — CRM Admin · NTF04 Trạng thái thông báo**
- [ ] **ST-038 — CRM Admin · SYS01 Bộ trạng thái UI & Toast**
- [ ] **ST-039 — CRM · Sửa phiếu thu (Đổi khách hàng — đủ nợ)**
- [ ] **ST-040 — CRM · Sửa phiếu thu (Đổi khách — vượt nợ sinh hoàn tiền)**
- [ ] **ST-041 — CRM · Chuyển sang quản lý tiền · Bước 1: Chuẩn bị**
- [ ] **ST-042 — CRM · Chuyển sang quản lý tiền · Bước 2: Đóng băng cơ sở cũ**
- [ ] **ST-043 — CRM · Tồn đầu · Bước Xem lại & Xác nhận kiểm đếm**
- [ ] **ST-044 — CRM · Tồn đầu · Kết quả Đã ghi sổ**
- [ ] **ST-045 — CRM · Quản lý kỳ · Kích hoạt / Hủy / Bỏ qua sạp / Chặn đóng kỳ**
- [ ] **ST-046 — CRM · Quản trị · Sửa tài khoản & Đổi sạp**
- [ ] **ST-047 — CRM · Tài khoản cá nhân · Đổi mật khẩu**
- [ ] **ST-048 — CRM · Báo cáo Vận hành chi tiết**
- [ ] **ST-049 — CRM · Nhận hàng theo kế hoạch (Form mở)**
- [ ] **ST-050 — CRM · Nhận hàng theo kế hoạch (Xem lại & Kết quả)**
- [ ] **ST-051 — CRM · Tồn đầu · Drawer Thêm/Sửa 1 dòng**
- [ ] **ST-052 — CRM · Báo cáo Tài chính · Doanh thu**
- [ ] **ST-053 — CRM · Báo cáo Tài chính · Thực thu**
- [ ] **ST-054 — CRM · Báo cáo Tài chính · Công nợ**
- [ ] **ST-055 — CRM · Báo cáo Tài chính · Quỹ tiền mặt**
- [ ] **ST-056 — CRM · Báo cáo Tài chính · Bàn giao - Người giữ tiền**
- [ ] **ST-057 — CRM · Báo cáo Vận hành · Tổng quan**
- [ ] **ST-058 — CRM · Báo cáo Vận hành · Bán hàng**
- [ ] **ST-059 — CRM · Báo cáo Vận hành · Tồn kho**
- [ ] **ST-060 — CRM · Báo cáo Vận hành · Hao hụt**
- [ ] **ST-061 — CRM · Báo cáo Vận hành · Điều chuyển cũ (Lịch sử)**
- [ ] **ST-062 — CRM · Báo cáo · Xuất CSV & Trạng thái Số liệu đã thay đổi**
- [ ] **ST-063 — CRM · Báo cáo · Bộ chọn thời gian 4 chế độ**
- [ ] **ST-064 — CRM · Bàn giao · Hoạt động trong khoảng**
- [ ] **ST-065 — CRM · Tồn kho · Chi tiết biến động lô**

## B. 24 màn/trạng thái bổ sung mã QA — 48 frame

- [ ] **ST-066 — QA01 · Thông báo tổng — Danh sách**
- [ ] **ST-067 — QA02 · Thông báo tổng — Soạn**
- [ ] **ST-068 — QA03 · Thông báo tổng — Xem lại và gửi**
- [ ] **ST-069 — QA04 · Thông báo tổng — Chi tiết đã gửi**
- [ ] **ST-070 — QA05 · Trạng thái thông báo — Admin**
- [ ] **ST-071 — QA06 · Tùy chọn push (8 công tắc)**
- [ ] **ST-072 — QA07 · Hộp thư — Chi tiết thông báo mở**
- [ ] **ST-073 — QA08 · Sửa phiếu thu — Form sửa số tiền**
- [ ] **ST-074 — QA09 · Sửa phiếu thu — Form sửa khách**
- [ ] **ST-075 — QA10 · Sửa phiếu thu — Preview & Chờ duyệt**
- [ ] **ST-076 — QA11 · Đảo toàn bộ đơn bán — Modal & Kết quả**
- [ ] **ST-077 — QA12 · Sửa giá đơn cũ — Form & Preview**
- [ ] **ST-078 — QA13 · Hồ sơ cũ & Hủy đơn cần đối soát**
- [ ] **ST-079 — QA14 · Khởi tạo nợ đầu — Form & Xem lại**
- [ ] **ST-080 — QA15 · Điều chỉnh công nợ — Drawer thật**
- [ ] **ST-081 — QA16 · Chuyển sang quản lý tiền (3 bước)**
- [ ] **ST-082 — QA17 · Xác nhận tiền nộp quản lý**
- [ ] **ST-083 — QA18 · Hủy phiếu nộp chưa giao — Modal**
- [ ] **ST-084 — QA19 · Bàn giao — Giải quyết trách nhiệm**
- [ ] **ST-085 — QA20 · Tồn đầu — Nháp, Xem lại & Ghi sổ**
- [ ] **ST-086 — QA21 · Sổ kho & Lịch sử giữ hàng/hao hụt**
- [ ] **ST-087 — QA22 · Quản lý kỳ — Tabs mở & Modal**
- [ ] **ST-088 — QA23 · Nhân viên — Form tạo/sửa tài khoản**
- [ ] **ST-089 — QA24 · Báo cáo tách bạch & Bộ trạng thái UI**

## C. 2 trạng thái Header bổ sung — 2 frame Sáng

- [ ] **ST-090 — CRM · Header · Tìm chức năng**
- [ ] **ST-091 — CRM · Header · Thông báo & Tạo mới**

## Bản Tối — làm sau

**Bản Tối trong phạm vi: 0/88 frame** sau khi loại đăng nhập đã hoàn tất; kiểm kê gốc vẫn có 89 frame Tối. Hai trạng thái Header bổ sung chưa có frame Tối trong kết quả MCP hiện tại. Giao diện Tối hoặc theme cũ đã có không tự được tính là đã đối chiếu đúng frame mới.

- [ ] Triển khai và đối chiếu riêng 88 frame bản Tối trong phạm vi sau đợt bản Sáng. Khi làm đến từng màn, ghi bằng chứng và tiến độ Tối riêng; không đổi lại tick Sáng đã hoàn tất.

## Bằng chứng và các gate còn mở

Các dòng Sáng đã tích ở mục A liên kết tới bằng chứng tương ứng. Đăng nhập/quên mật khẩu đã hoàn tất và được loại khỏi phạm vi làm tiếp; giữ [bằng chứng chức năng UI-AUTH](docs/evidence/UI-AUTH-inertia-vue-20261205.md).

Nhật ký dưới đây giữ nguyên số đo, kết quả kiểm thử, revision và các gate còn mở. Những câu “master vẫn `[ ]`”, “0/89 cặp” hoặc yêu cầu đủ hai theme là **cách ghi tại mốc lịch sử trước khi tách checklist Sáng/Tối**; trạng thái hiện hành nằm ở mục A/B/C phía trên. Không sửa bằng chứng cũ thành một lượt nghiệm thu mới.

<details>
<summary>Nhật ký triển khai và bằng chứng trước khi đổi cách đánh dấu</summary>

### Triển khai bản Sáng trước — ST-001

Theo yêu cầu mới nhất, thực hiện **từng màn một**, bản Sáng trước. Các tick sau là công việc thành phần, không thay tick nghiệm thu một frame hoặc cặp Sáng/Tối.

- [x] Đọc trực tiếp HTML render, token và thông số frame Dashboard gốc; lưu [đặc tả trích mẫu](docs/design/stitch-ST-001-light.md).
- [x] Dựng Dashboard Vue riêng, kết nối snapshot Laravel, 5 KPI tách bạch, sạp phân trang, đầu việc, mặt hàng và CSV có đối chiếu nguồn.
- [x] Kiểm backend, build/typecheck trên checkout sạch và đối chiếu bố cục 1280×1024; kiểm tìm kiếm/chọn sạp bằng bàn phím và menu mobile 390×844. Xem [bằng chứng ST-001-A](docs/evidence/ST-001-light-foundation-20261207.md).
- [x] Bổ sung chi tiết bốn cảnh báo theo backend/quyền; kiểm trạng thái có bốn ảnh attachment, lỗi ngày/tải lại, dropdown tải thêm lỗi, CSV stale/hủy, mobile và giảm chuyển động. Xem [bằng chứng ST-001-C](docs/evidence/ST-001-light-controls-20261207.md).
- [x] Đối chiếu bản Sáng về hình thức và điều khiển tại trang: frame gốc1280×1024, bốn ảnh, cả bốn đầu việc có dữ liệu, CSV thật, bộ lọc, lỗi và khả năng truy cập. Phạm vi này hoàn tất để làm tiếp ST-002 Sáng; không đồng nghĩa các workflow màn đích đã xong.
- [ ] Chốt ST-001 toàn phạm vi100%: nối và kiểm các màn đích khi đến lượt triển khai; bổ sung bản Tối và đủ bằng chứng trước khi tick cặp.
- [ ] Triển khai và đối chiếu bản Tối sau đợt bản Sáng.

**ST-001 vẫn `[ ]`; tiến độ nghiệm thu vẫn 0/89 cặp.** Đã chốt phạm vi trình bày/control nội trang bản Sáng; phần phụ thuộc và bản Tối chưa được coi hoàn thành.

### ST-002 bản Sáng — Kế hoạch & Danh sách phiếu nhập

- [x] Đọc đúng frame `node_15445459965038870615`, ghi [thông số thiết kế](docs/design/stitch-ST-002-light.md); giữ bốn KPI và một bảng chung, không dùng bố cục Warehouse WIP.
- [x] Kết nối snapshot Laravel theo quyền, phân biệt kế hoạch và phiếu thực nhận, không đếm trùng kế hoạch tổng hợp của nhập trực tiếp; tìm kiếm/lọc/phân trang/CSV có fingerprint.
- [x] QA bản Sáng1280×1024 khớp các vùng đo của Stitch, mobile390×844/bàn phím/reduced motion, lỗi/retry/hủy CSV, tài khoản chỉ đọc và CSV che dữ liệu; kiểm hồi quy shell Dashboard. Xem [bằng chứng ST-002](docs/evidence/ST-002-light-20261207.md).
- [ ] Hoàn tất toàn bộ workflow đích: tạo mới ST-009, chi tiết/đóng thiếu ST-010 và nhập trực tiếp ST-011 đã nối, kiểm native theo phạm vi Sáng riêng; **Xem chi tiết** mở đúng ST-010, CTA nhập trực tiếp theo quyền server. Sửa/phát hành phiếu cũ, cancel/copy/edit và nhận theo kế hoạch ST-049/ST-050 còn chờ; nút nhận chưa có màn đích vẫn thông báo đang hoàn thiện.
- [ ] Triển khai/đối chiếu bản Tối và chốt đủ toàn phạm vi trước tick cặp ST-002.

**ST-002 vẫn `[ ]`; tổng vẫn0/89 cặp.** Đã chốt trình bày/control tại trang bản Sáng; ST-003 Sáng được thực hiện tiếp bên dưới.

### ST-003 bản Sáng — Lô chờ giá & Tất cả lô

- [x] Đọc trực tiếp đúng frame `node_11790908618843363945`, đo bố cục, typography, control và bo góc thực tế; lưu [đặc tả](docs/design/stitch-ST-003-light.md) và [số đo nguồn](docs/evidence/ST-003-light-source-20261207.json).
- [x] Dựng đúng hai tab, bộ lọc, bảng sửa giá vốn/giá bán dự kiến và lịch sử bằng backend theo quyền; giữ giá0 khác giá thiếu và phiên bản riêng cho hai loại giá.
- [x] Kiểm xem lại/lưu từng phần, kết quả chưa rõ, tải lại và tra cứu cùng mã yêu cầu; ba command native không nhân đôi phiên bản,14bảng kho/bán/tiền/nợ/phiếu nhập/snapshot giữ nguyên.
- [x] QA trình bày/control nội trang Sáng:12vùng đối chiếu1280×1024, bộ giá VN, CSV đủ dòng/che quyền, tài khoản chỉ xem, mobile390×844, bàn phím/focus, lỗi/rỗng/retry/stale409 và reduced motion. Nối/kiểm liên kết từ Dashboard/ST-002. Xem [bằng chứng ST-003](docs/evidence/ST-003-light-20261207.md); modal xem lại dùng token chung, chưa có frame modal độc lập để chứng nhận hình thức100%.
- [ ] Triển khai/đối chiếu bản Tối và đủ toàn phạm vi trước tick cặp ST-003.

**ST-003 vẫn `[ ]`; tổng vẫn0/89 cặp.** Đã chốt trình bày/control nội trang Sáng theo phạm vi bằng chứng; bản Tối và nghiệm thu toàn phạm vi còn chờ. ST-004 Sáng được thực hiện tiếp bên dưới.

### ST-004 bản Sáng — Kỳ vận hành

- [x] Đọc đúng frame `node_1697960533184082941`, lưu [đặc tả](docs/design/stitch-ST-004-light.md) và [số đo nguồn](docs/evidence/ST-004-light-source-20261207.json); sidebar accordion 240 px/header 56 px, không tự thêm bảng duyệt kiểm kê hoặc CSV ngoài frame hiện tại.
- [x] Kết nối bảng 5 trạng thái, tạo nháp qua đêm và sạp tham gia; snapshot/phân trang theo quyền, mẫu số participant đã lưu, không lấy số sạp đang active thay lịch sử.
- [x] Tạo nháp native với nhãn hai ngày chỉ đọc; giữ key/body qua reload, GET kết quả gốc và gửi lại an toàn. Ba kỳ DRAFT v1/ba claim, mỗi kỳ11 participant/0 ca;14 bảng bảo vệ không đổi.
- [x] QA14 vùng1280×1024, màu/chữ/form, reader/mobile/phím/focus/reduced motion, rỗng/500/retry và hồi quy shell ST-002; backend9 ca/193 assertion cùng typecheck/build biệt lập đạt theo [bằng chứng](docs/evidence/ST-004-light-20261207.md). Đây là phạm vi trình bày/control nội trang Sáng, không phải chứng nhận pixel-diff toàn frame.
- [ ] Triển khai/đối chiếu ST-045/QA22b thao tác kỳ, chi tiết ca và workflow duyệt kiểm kê khi đến lượt; các liên kết đích hiện thông báo đang hoàn thiện.
- [ ] Triển khai/đối chiếu bản Tối và đủ toàn phạm vi trước tick cặp ST-004.

**ST-004 vẫn `[ ]`; tổng vẫn0/89 cặp.** Đã chốt phạm vi Sáng nêu trên; ST-005 Sáng được thực hiện tiếp bên dưới. Database nguồn không đổi.

### ST-005 bản Sáng — Quản lý sản phẩm

- [x] Đọc đúng frame `node_13399800429392200724`, lưu [đặc tả](docs/design/stitch-ST-005-light.md) và [số đo nguồn](docs/evidence/ST-005-light-source-20261207.json); shell chuẩn 256/64, bốn KPI và bảng sáu cột, không tự thêm form ngoài frame.
- [x] Kết nối danh mục chung một dòng/sản phẩm, lượng theo quyền và chứng cứ native; nhập NCC, bán sau hủy trước trả, hao hụt tại sạp không đếm trùng. Snapshot/grand KPI không lẫn tổng trang hoặc kết quả lọc; thiếu quyền/bằng chứng giữ null.
- [x] Tìm kiếm/trạng thái/phân trang bốn dòng, ảnh Office riêng tư và CSV toàn bộ kết quả lọc có fingerprint; reader chỉ xem metadata, không lộ lượng hoặc quyền sửa.
- [x] QA 18 vùng và sáu cột 1280×1024, bốn ảnh, số ba lẻ; native CSV 9 dòng từ trang 2 và CSV reader che 27 ô lượng, mobile/phím/focus/rỗng/500/retry/409/reduced motion. Backend 6/148, static và build/typecheck biệt lập đạt theo [bằng chứng](docs/evidence/ST-005-light-20261207.md). 20 bảng bảo vệ không đổi. Guard quy mô và ảnh QA được ghi rõ, không chứng nhận pixel-diff/production.
- [x] Đã nối và kiểm scoped ST-020 [UI-STITCH21A](docs/evidence/ST-020-light-20261207.md): Thêm→`/crm/products/create`, Chi tiết→`/crm/products/manage` không chọn ngầm hồ sơ, Chỉnh sửa→đúng UUID; cả3CTA đã QA thực sau dataready. Không tự chốt master ST-005 hoặc bản Tối; các số kiểm lịch sử giữ nguyên.
- [ ] Triển khai/đối chiếu bản Tối và đủ toàn phạm vi trước tick cặp ST-005.

**ST-005 vẫn `[ ]`; tổng vẫn 0/89 cặp.** Đã chốt phạm vi Sáng nêu trên; ST-006 Sáng được triển khai tiếp bên dưới. Database nguồn không đổi.

### ST-006 bản Sáng — Khách sỉ & Công nợ

- [x] Đọc đúng frame `node_9931807622039103933`, lưu [đặc tả](docs/design/stitch-ST-006-light.md) và [23 vùng nguồn](docs/evidence/ST-006-source-20261207.json); dựng hai card theo shell chuẩn 256/64, giữ cỡ chữ gốc.
- [x] Kết nối danh mục WHOLESALE một dòng/khách, công nợ theo sạp từ ledger/proof native cùng snapshot; thiếu quyền hoặc tài khoản chưa khởi tạo giữ null. Không lấy sales trừ receipts hoặc trừ cấn nợ hai lần.
- [x] Search/phân trang 3 dòng, chọn khách nội trang, tra cứu sạp 20 dòng và CSV đủ kết quả lọc có fingerprint/kiểm lại quyền; metadata reader không thấy số tiền, tài khoản hoặc nút thêm.
- [x] QA 23 vùng ở1280×1024: 22 vùng khớp trong 1e-6 px, rộng bảng phải lệch 0,010437 px; phím/mobile 390, giảm chuyển động, chọn khách/500/rỗng/retry/CSV409 và hai CSVnative đạt. Backend 6 ca/214 assertion qua hai lượt, formatter 26 ca, static và build/typecheck biệt lập đạt theo [bằng chứng](docs/evidence/ST-006-light-20261207.md). 29 bảng giữ nguyên sau baseline fixture; database nguồn không đổi.
- [ ] Đóng nghiệm thu hình thức Sáng 100%: màu dư nợ dòng khách thứ hai và số dư sạp đầu của mẫu còn cần khớp theo ngữ nghĩa trạng thái; backend chưa có hạn mức/risk policy nên không tự đặt ngưỡng. Hạn mức/tỷ lệ/cảnh báo native vẫn null; dữ liệu hạn mức của Stitch chỉ dùng đối chiếu trình bày.
- [x] Đã nối ST-019 theo code và scoped tests: Thêm→`/crm/customers/create`, Hồ sơ→đúng UUID +site; xem [UI-STITCH20A](docs/evidence/ST-019-light-20261207.md). Không khẳng định đã click riêng các CTA ST-006 trong live browser; không đóng gate toàn cặp.
- [ ] Triển khai/đối chiếu bản Tối và đủ toàn phạm vi trước tick cặp ST-006.

**ST-006 vẫn `[ ]`; tổng vẫn 0/89 cặp.** Đã lưu mốc nền Sáng và tích hợp backend; gate nghiệm thu giữ mở. Tiếp theo ST-007 Sáng theo thứ tự plan, không coi build/test hoặc số đo bố cục là chứng nhận pixel 100%. Không backup/dọn SQL vì database nguồn không đổi.

### ST-007 bản Sáng — Đối soát quỹ & Phiếu thu

- [x] Đọc trực tiếp frame `node_7816645071992686315`, lưu [đặc tả](docs/design/stitch-ST-007-light.md), [36 vùng nguồn](docs/evidence/ST-007-source-20261207.json) và hai panel liên quan ST-027/QA17. Shell chuẩn 256/64, bốn KPI, hai card hàng chờ và bảng bốn cột/ba dòng, giữ đúng màu số thu/chi và control nguồn.
- [x] Kết nối snapshot/proof native và quyền từng phần: phiếu EFFECTIVE một dòng/chứng từ, mixed không đếm trùng, chỉ actual RETURN payout là đã chi; nghĩa vụ còn phải hoàn và queue hiện tại tách khỏi kỳ ACTIVE của bảng. Thiếu dữ liệu giữ unavailable; CSV toàn kết quả lọc có HMAC và kiểm lại quyền cuối nhánh.
- [x] Duyệt/trả sửa kiểm quỹ và xác nhận phiếu nộp đúng người nhận bằng Office API sẵn có. Lý do thật, số thực nhận/checkbox/preview, key và ý định bền qua reload; tra cứu trước retry, không tự POST. Phục hồi đã kiểm trực tiếp cả mất kết nối trước ghi và mất phản hồi sau ghi.
- [x] QA 36 vùng 1280×1024: 34 vùng khớp tới 1e-6 px, hai control lọc lệch tối đa0,021 px; bốn cột khớp. Reader/native CSV, mobile 390/phím/focus/menu/reduced motion, required toast, rỗng/500/retry/CSV409 đạt. Backend 9 ca/365 assertion, static và clean frontend typecheck/build đạt theo [bằng chứng](docs/evidence/ST-007-light-20261207.md). Kiểm 36 bảng: trả/duyệt không ghi tiền hoặc đóng ca; nhận 80k trên phiếu 100k chỉ có một cash event −80k, giữ 20k chưa giao và toàn bộ ledger cũ.
- [ ] ST-014 Sáng đã nối lịch sử trả/chi theo15A bên dưới; chốt toàn phạm vi ST-014/Tối, toàn trang ST-027/QA17 và nghiệm thu modal độc lập khi có đúng frame còn chờ; việc dùng lại panel trong dialog không đóng các frame đó.
- [ ] Triển khai/đối chiếu bản Tối và đủ toàn phạm vi trước tick cặp ST-007; số đo hình học không thay pixel-diff toàn frame hoặc chứng nhận quy mô production.

**ST-007 vẫn `[ ]`; tổng vẫn 0/89 cặp.** Đã chốt phạm vi nội trang Sáng có bằng chứng; tiếp theo ST-008 Sáng. Database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL.

### ST-008 bản Sáng — Tồn kho toàn chợ

- [x] Đọc trực tiếp frame `node_13161139648518740960`, lưu [đặc tả](docs/design/stitch-ST-008-light.md) và [35 vùng nguồn](docs/evidence/ST-008-source-20261207.json). Shell 256/64, ba KPI, bảng bảy cột/bốn dòng và chi tiết lô năm cột ngay dưới; không thay bằng trang CRUD hoặc thêm ảnh/giá/TRANSIT ngoài mẫu.
- [x] Kết nối tồn SITE theo sản phẩm × sạp, đối chiếu đủ cache với ledger kể cả khóa 0/missing; đếm distinct(sạp,lô), giữ cả SELLABLE/HOLD và hiển thị mọi dòng lô dương theo FIFO native. Metadata/ngày nhận/biến động gần nhất cùng snapshot; thiếu ngày nhận giữ trống, không thay bằng FIFO ước tính. Quyền `stock.view` theo sạp, capability điều chỉnh theo native; đọc không sinh ghi sổ.
- [x] Chọn sản phẩm/sạp qua tìm kiếm tiếng Việt và phân trang API 20 dòng, chọn chi tiết/focus, phân trang bốn dòng và CSV toàn bộ kết quả lọc có HMAC/kiểm lại quyền. Giữ API web cũ; liên kết Dashboard `condition=HOLD` đưa focus/thông báo rõ, không lọc ẩn hoặc làm SELLABLE thành 0 giả.
- [x] QA 35 vùng 1280×1024: 29 vùng khớp tới 1e-6 px, sáu vùng heading/actions còn sai số tối đa 0,198 px; 12 cột hai bảng khớp. CSV thật từ trang hai đủ 24 dòng/4.557kg, reader bốn dòng/842kg; ba dòng chi tiết thật không bị cắt theo hai dòng mẫu. Mobile 390, vòng Tab/Escape, focus menu sau transition, reduced motion, lỗi 500/retry/CSV409 đạt. Backend 8 ca/318 assertion qua hai lượt, static và build/typecheck biệt lập đạt theo [bằng chứng](docs/evidence/ST-008-light-20261207.md); 58 bảng bảo vệ không đổi.
- [ ] Khớp toàn frame Sáng 100%: xử lý sai số chữ heading/actions còn lại và đối chiếu đầy đủ; chưa có pixel-diff toàn frame hoặc chứng nhận quy mô production.
- [ ] Hoàn tất các màn đích: ST-012 Sáng đã nối form/snapshot và kiểm native ghi sổ/phục hồi theo phạm vi bên dưới; ST-013 Sáng đã nối lịch sử/phiếu tham chiếu/sổ kho gốc và phục hồi sau mất quyền ghi theo mốc14A; bản Tối còn chờ. Không dùng phần lô nội trang để đóng các màn đích hoặc tick cặp Sáng/Tối.

**ST-008 vẫn `[ ]`; tổng vẫn 0/89 cặp.** Đã chốt phạm vi nội trang Sáng có bằng chứng; tiếp theo ST-009 Sáng. Database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL.

### ST-009 bản Sáng — Tạo phiếu nhập dự kiến

- [x] Đọc trực tiếp frame `node_7552872582893131139`, lưu [đặc tả](docs/design/stitch-ST-009-light.md) và [43 vùng nguồn](docs/evidence/ST-009-source-20261207.json). Form bốn cột, native select, bảng sản phẩm/kg/giá vốn, ghi chú/footer và trạng thái điều hướng theo nguồn; không thay bằng Warehouse CRUD WIP.
- [x] Nối nút tạo từ ST-002, chooser native theo quyền sạp/active, decimal3/4 lẻ/null khác0; không ép quyền catalog, ca OPEN hoặc tài chính READY ngoài writer native. Lưu nháp và gửi tách biệt, journal cố định theo actor/key/body; mất phản hồi phải tra cứu trước retry, không tự POST hoặc tự gửi sau khôi phục.
- [x] QA43/43 vùng1280×1024 khớp số DOM, fonts loaded; Enter/review/Tab/Escape, required/trùng sản phẩm, options500/retry, mobile390/cuộn bảng/menu bấm thật/focus/reduced motion đạt. Save cắt Request/reload/GET404/retry giữ nguyên yêu cầu; Send cắt ResponseHTTP200/reload/GET phục hồi SENTv2; actor ba quyền lưu được không catalog/cost. Backend9 ca/404 assertion, static/helper và isolated typecheck/build đạt theo [bằng chứng](docs/evidence/ST-009-light-20261207.md).
- [x] Đối chiếu63 bảng: chỉ thêm2 kế hoạch/3 dòng/3 kết quả/6 audit/1 sự kiện thông báo; mọi dòng cũ, tồn/quỹ/bán/phiếu nhận giữ nguyên. Database nguồn không truy cập/không đổi.
- [ ] Chốt toàn phạm vi100%: mẫu có hai mã trong khi native chỉ có một mã; hiện header dùng đúng mã thật. Chưa có pixel-diff toàn frame, bản Tối/modal độc lập/sửa-copy/ST-010/màn nhập trực tiếp và kiểm tải production còn chờ. Không tick cặp bằng số đo hoặc test chức năng.

**ST-009 vẫn `[ ]`; tổng vẫn0/89 cặp.** Đã hoàn thành nền Sáng/create theo phạm vi có bằng chứng; tiếp ST-010 Sáng. Không backup/dọn SQL vì database nguồn không đổi.

### ST-010 bản Sáng — Chi tiết phiếu nhập & Đóng thiếu

- [x] Đọc đúng frame `node_2878547557985552307`, lưu [đặc tả](docs/design/stitch-ST-010-light.md) và [58 vùng nguồn](docs/evidence/ST-010-source-20261207.json). Shell256/64, bốn KPI, bảng/lịch sử bên trái và form đóng thiếu bên phải; chữ, số tabular, tiền tố lô và nút chờ đúng nguồn. Đối chiếu58/58 vùng DOM1280×1024/DPR1,5 sai số0 ở lượt cuối, đủ ba font; không suy thành chứng nhận pixel-diff toàn frame.
- [x] Snapshot/chứng cứ native tính phần thiếu theo từng dòng, nhận vượt mặt hàng này không bù thiếu mặt hàng khác; supplier/history/giá có mask riêng. Reader chỉ `purchase-plans.view` vẫn thấy100/96/4 nhưng không lộ NCC/lịch sử/lô/giá/action, không biến dữ liệu thiếu quyền thành0. Phiếu thực nhận liên kết mở riêng chỉ có96 thực nhận, dự kiến/còn thiếu là— và không có form đóng.
- [x] Đóng thiếu native với một `reason` kết hợp lý do/căn cứ≤1.000 ký tự; journal theo actor/document/key/body. UI kiểm cắt Request→reload không autoPOST→GET404→retry đúng key/body, rồi cắt ResponseHTTP200→reload/GET phục hồi `CLOSED_SHORT`v4 không POST thêm, giữ4kg thiếu. Wait và required không POST; nhận theo kế hoạch ST-049/ST-050 chỉ thông báo đang hoàn thiện (đính chính mã màn, giữ nguyên kết quả mốc ST-010).
- [x] Nối **Xem chi tiết** từ ST-002; link giá vốn server focus đúng lô PENDING tại ST-003 trang2/input rỗng được focus, không ghi giá. QA mobile390/client375/scroll375, bảng308/528 cuộn riêng, mã native dài/hai CTA xếp rộng342,666px; menu chuột/phím/focus trap/brand/account/Escape, lỗi500/retry focus main và reduced motion0s đạt theo [bằng chứng](docs/evidence/ST-010-light-20261207.md).
- [x] Backend12 ca/472 assertion duy nhất (8 mới312 +2 ST-00983 +1 PAT23 +1 danh sách cũ54), Pint9 tệp/PHPStan mức7 trên7 tệp app, helper7/SFC và isolated typecheck/build đạt.63 bảng chỉ cập nhật kế hoạch fixture qua close-short, thêm1 request result/2 audit; mọi dòng cũ khác và kho/quỹ/bán/phiếu nhận giữ nguyên. Database nguồn không truy cập/không đổi, không backup/dọn SQL.
- [ ] Chốt toàn phạm vi100%: pixel-diff toàn frame và bản Tối chưa làm; nhận theo kế hoạch ST-049/ST-050/cancel/copy/edit ngoài phạm vi. Guard20.000 nguồn chưa phải chứng nhận quy mô production; typed recovery chứng minh original result/audit/quyền hiện tại, không tái dựng original input hash.

**ST-010 vẫn `[ ]`; tổng vẫn0/89 cặp.** Đã chốt phạm vi nội trang Sáng có bằng chứng; tiếp theo ST-011 Sáng theo plan, không tự đóng các gate UI-CRM/Flutter.

### ST-011 bản Sáng — Nhập kho trực tiếp

- [x] Đọc nguồn gốc bằng Stitch MCP đúng `node_7482627216950418255`, HTML SHA256 `9552c85c50c242dfc1bed3eb28ef9c1bcbe82992f16a3edaac527a78cb2fe075`; lưu [đặc tả](docs/design/stitch-ST-011-light.md) và [72 vùng nguồn](docs/evidence/ST-011-source-20261207.json). Giữ form bốn trường, bảng năm cột, giá null khác0, trạng thái trùng mã giao bị khóa và link phiếu đã nhận; không thay bằng generic Warehouse WIP.
- [x] Kết nối chooser theo gate Admin native/sạp READY/không COUNTING, NCC và ảnh nullable theo quyền; ngày chứng từ chỉ tham chiếu, FIFO/thời điểm ghi kho theo server. Duplicate site+delivery-ref binary xuyên FIELD/OFFICE có proof và kiểm quyền cuối. Typed Office recovery cho đúng direct operation, không mở PAT hoặc nhầm nhận kế hoạch ST-049/ST-050.
- [x] QA nguồn1280×1024 có69/72 vùng khớp, ba độ rộng footer lệch0,458312988CSSpx, tối đa dưới0,5px; không gọi72 vùng exact hoặc100%. Desktop1440/1920/2560 không tràn/main giãn đầy phần còn lại sau sidebar. Theo yêu cầu mới, không mở việc/QA mobile CRM trong mốc này. Xem [bằng chứng](docs/evidence/ST-011-light-20261207.md).
- [x] Kiểm yêu cầu làm rõ07/12/2026 trên desktop1366/1440/1600/1920/2560: document không tràn, table không tràn và từng input nằm trong cột. Select sản phẩm tăng240,1979→598,3959px, ô kg/condition/giá giới hạn200/184/256, date320/mã giao400, confirm giữ240,7917px. Ảnh1440/1920 cân đối, duplicate hai dòng native không POST. Tại1280 vẫn product120/kg112; số69/72 nguồn giữ nguyên, không gọi100%.
- [x] Wrap120 ký tự ASCII tại1366/1920/2560 qua override GET chỉ kiểm trình bày duplicate, không POST: document/warning/footer không tràn, text trước link/nút, confirm disabled. Clean build/publish exit0 với assets `DirectReceipt-C0694esp.js`/`DirectReceipt-CBCUFYWx.css`, URL CSS native cuối được xác minh. Đã xóa override/reset viewport, reload form native supplier enabled/duplicate0/mã giao rỗng. Không dùng bài trình bày để tuyên bố đã tạo phiếu native120 ký tự.
- [x] UI native tạo receipt HTTP200:120 SELLABLE/giá vốn null +80 HOLD/giá vốn known0, tổng200kg/hai lô. Cắt trước ghi→GET404→retry cùng key/body, cắt sau commit→GET200 phục hồi đúng kết quả, không POST thêm.9 ca/288 assertion lượt đầu (8 mới273 +1 native action15), Pint7/PHPStan mức7 trên6 app PASS; npm check PASS rồi final build sau sửa CSS-only PASS.66 bảng giữ mọi dòng cũ nguyên vẹn; database nguồn không truy cập/không đổi, không backup SQL.
- [ ] Hoàn tất toàn phạm vi100%: bản Tối, pixel-diff toàn frame và modal/trạng thái độc lập chưa đủ chứng cứ. Guard20.000 chưa chứng nhận quy mô production; recovery chứng minh original result/audit/stock/current rights, không tái dựng original input hash. Nhận theo kế hoạch ST-049/ST-050 giữ gate riêng.

**ST-011 vẫn `[ ]`; tổng vẫn0/89 cặp.** Nền/native, desktop co giãn, wrap trình bày và build/smoke cuối đã có bằng chứng trong phạm vi Sáng; UI-CRM/Flutter, bản Tối và nghiệm thu toàn cặp giữ nguyên.

### ST-012 bản Sáng — Điều chỉnh tồn Admin

- [x] Đọc nguồn gốc Stitch MCP `node_13052883942406886214`, HTML SHA256 `4c5885ee64862c7b038f1bba668e4744c1377ca877451cd54959b1f80ff53c9b`; lưu [đặc tả](docs/design/stitch-ST-012-light.md) và [72 vùng nguồn](docs/evidence/ST-012-source-20261207.json). Form7/12/bảng phân bổ5/12, một sản phẩm/tình trạng, TARGET hoặc DELTA tổng và phân bổ thủ công theo lô; product/reason có tìm kiếm, không thay bằng Warehouse WIP.
- [x] Snapshot đối chiếu đủ SITE cache/ledger, kể cả khóa0 và lô hết tồn; chỉ tình trạng chưa từng có khóa trên lô liên quan thật mới là0/version0. Giữ quyền nonstaff+inventory.adjust+stock.view, READY/không COUNTING, không ép catalog/shifts/financial/ca OPEN. TARGET của UI được chuyển thành qty_delta từng lô; mọi dòng tăng cần căn cứ dù tổng giảm/bằng0. Typed Office ACK12 trường/proof original result-audit-posting/current stock.view, không mở PAT hoặc tuyên bố tái dựng input hash.
- [x] Đối chiếu hình học1280×1024:70/72 vùng khớp; `stale_content`/`stale_text` lệch độ rộng0,197937CSSpx. GET chỉ trình bày một ID lô thật theo mã/số liệu nguồn22,5→18/phân bổ−4,5 và version2 thay actual1; POST native trả409 `STOCK_BALANCE_VERSION_CONFLICT`, không commit. Banner/khóa form/confirm sau409 là hành vi an toàn thật, khác trạng thái control còn mở của mẫu; không gọi toàn frame pixel100%.
- [x] Tồn native30kg/hai lô được xem lại25,5/−4,5 với một dòng đổi; required/tổng phân bổ/căn cứ dòng tăng trong tổng giảm focus đúng, modal review/phím/inert/Escape không POST. Tải lại rõ ràng trả native30, xóa amount/phân bổ và focus main. Backend10 ca/251 assertion duy nhất (8 mới223+2 native28) qua ba lượt: đầu10 có4 pass/6 assertion fail, retry6 có5 pass/1 helper-fixture error, retry1 pass17; sáu app không đổi. Không cộng assertion của ca thử lỗi vào tổng pass.
- [x] Native success/recovery: cắt Request trước ghi→reload journal không autoPOST/retry khóa→GET404 mới mở retry cùng key và body giống từng byte (tồn22,5/version1). Retry commit HTTP200 bị cắt Response→reload khóa retry→GET200 strict12ACK gốc, không POST thêm. Một dòng HOLD22,5/−4,5/18, aggregate30→25,5, result heading được focus và form chỉ đọc. Proof66 bảng chỉ đổi đúng một balance cũ22,5→18/version+1; thêm đúng1doc/1line/1event/1movement/1result/2audit, mọi dòng cũ khác và cash/sales/notifications giữ nguyên.
- [x] Desktop1366/1440/1600/1920/2560: document không tràn, product trigger lấp field225,677→508,625px, form612,833→1309,333 và panel phải433,167→930,667; bảng native client=scroll399/429/496/629/896px. Caps site/condition/amount240, allocation80→160, confirm240. GET chỉ trình bày số cực lớn999999999999999.999, không POST:1366 bảng399/579 cuộn cục bộ,1920/2560 không cần cuộn, text nằm trong ô/không tràn trang. Focus lô ban đầu vào input native đang enabled, reduced motion0s đạt. Full npm check sau sửa Vue và build CSS-only cuối PASS, asset `StockAdjustment-W_FFkLM3.js`; nguồn1280 không đổi. Xem [bằng chứng](docs/evidence/ST-012-light-20261207.md) và [checks](docs/evidence/ST-012-light-checks-20261207.json).
- [x] QA chỉ đọc cuối: actor tối thiểu có đúng inventory.adjust+stock.view, không identity/shifts/catalog, vào sidebar/page/search lý do và review DELTA−0,001 từ25,5→25,499/lô đầu18→17,999 rồi hủy, không POST. ST-008 đọc lại HOLD25,5/hai lô, lô đầu18 có latest điều chỉnh−4,5/lô sau7,5 giữ receipt gốc; click đúng lô thứ hai tới ST-012 đúng site/product/condition/lot và focus ô phân bổ thứ hai, amount/cả hai phân bổ rỗng. CTA header giữ site/product, không tự chọn lô. Snapshot500 mô phỏng xóa dòng cũ/khóa confirm; retry về SELLABLE0/hai lô0 có proof/focus main, chuyển HOLD đọc mới25,5, không POST. Dọn overrides/viewport, khôi phục full actor/form native; proof66 bảng cuối giữ đúng các thay đổi/appends đã nêu, không phát sinh thêm.
- [ ] Chốt toàn phạm vi100%: pixel-diff toàn frame, bản Tối, ST-013 và chứng nhận guard20.000 quy mô production còn chờ. Desktop phải giãn cả form/bảng/control hợp lý theo viewport sau sidebar; không mở việc hoặc QA mobile CRM trong mốc này.

**UI-STITCH13A `[x]` theo phạm vi Sáng nêu trên;13B `[ ]`, masterST-012 vẫn `[ ]`, tổng0/89 cặp.** Tại mốc13A cũ, full reload sau mất quyền ghi còn403; giới hạn này đã được sửa/kiểm native ở ST-013 Sáng/14A bên dưới, GET phục hồi không POST lại. QA actor tối thiểu/lỗi/entry cuối đã có bằng chứng; không mở rộng sang các gate còn chờ. Database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL.

### ST-013 bản Sáng — Lịch sử điều chỉnh tồn

- [x] Đọc frame Stitch MCP `node_5785618858674572727`, HTML SHA256 `244eeee8f0eb6e77414755201c03359e9b58038b6ffeff947d6cf01bc943ab2d`, [đặc tả](docs/design/stitch-ST-013-light.md)/[28 vùng nguồn](docs/evidence/ST-013-source-20261207.json). Vue riêng hai thẻ6/6, sạp có tìm kiếm, loại, hai chứng từ/trang và đủ mọi dòng/ghi chú/căn cứ; không thay bằng Warehouse WIP.
- [x] Backend stock.view theo phân công kể cả sạp inactive/staff; ReadSnapshot đối chiếu result của creator/audit/event/movements gốc, không so với balance hiện tại hay quyền hiện tại của creator. Final fresh viewer ACL, fail-closed409/guard20.000, tổng decimal chính xác; loại tăng/giảm theo bất kỳ dòng, phiếu net0 không mất. CSV mọi kết quả/mọi dòng, HMAC độc lập trang/selection, BOM/CRLF/26cột/chống công thức và stale409.
- [x] Liên kết ST-008 trình bày event/dòng gốc riêng với tồn hiện tại; ST-012 mở phiếu mới có FK cùng sạp đã xác minh, không tự đảo số/version cũ; schema1 journal không FK vẫn tương thích. Native UI+0,125 từ19→19,125, response200 bị cắt, thu hồi write cònstock.view, reload→history→GET strictACK không POST thêm, journal được dọn và quan hệ tự tới trang2/phiếu cũ22,5/−4,5/18. Role fixture khôi phục;66 bảng chỉ1doc/1line/1event/1movement/1result/2audit và1balance đổi, phiếu cũ giữ nguyên; proof cuối không ghi thêm.
- [x] Đối chiếu1280×1024/DPR1.5 sau font tải:26/28 vùng trong0,001CSSpx, hai độ rộng header con lệch+0,458313. Màu chênh lệch đỏ và filter98/148,667 đã kiểm lại. Native desktop1366/1920/2560 full width; site241,667→320/loại240; tên dài tự xuống dòng, số lớn nowrap/nằm trong ô, bảng/khối tổng cuộn cục bộ1366 và lấp card1920/2560. GET trình bày số/mã mẫu và cực lớn không POST. Reader/search/Escape/CSV/500/retry-focus/reduced0s/cleanup đạt; không QA mobile/Tối.
- [x] PHPUnit11/288 ngay lượt đầu (8mới199+2ST-01272+1native17), PHPStan8app mức7/Pint/helper5+8/fullnpmcheck và các CSS build cuối đạt; asset `StockAdjustmentHistory-CXcMOCug.js`,8hashfrontend/10PHP khớp clean checkout. [Bằng chứng](docs/evidence/ST-013-light-20261207.md)/[checks](docs/evidence/ST-013-light-checks-20261207.json).35WIP cùng3route/38Office test ngoài phạm vi giữ nguyên; database nguồn không truy cập/không đổi, không backup/dọn SQL.
- [ ] Chốt toàn phạm vi100%: pixel-diff toàn frame, hai sai số header con, bản Tối và chứng nhận giới hạn nguồn ở production còn chờ. UI-STITCH14A `[x]` theo scoped Sáng;14B/masterST-013 `[ ]`, tổng0/89 cặp. Không tự đóng B/RW/Flutter/UI-CRM.

### ST-014 bản Sáng — Trả hàng & Cấn nợ

- [x] Đọc Stitch MCP `node_5139677274564046650`, [đặc tả](docs/design/stitch-ST-014-light.md)/[43 vùng nguồn](docs/evidence/ST-014-source-20261207.json). Hai thẻ5/7, ba nhóm, sạp tìm kiếm, ba hồ sơ/trang, đủ mọi dòng trả/hủy/đơn và phiếu chi; desktop full width với thành phần bên trong co giãn hợp lý, không làm/QA mobile CRM.
- [x] sales.view/payments.view theo sạp độc lập; customers.view cho D/danh tính/người nhận/delivery reference, cash.view cho liên kết phiên quỹ/ca/kỳ. Một snapshot/proof nguyên bản/freshACL; R/D/C/F/nợ sau giữ mốc, paid/remaining lấy thực chi, khoản giữ chỗ không là đã chi. Không tự đăng ký/duyệt/chia/chi hồ sơ cũ; CSV33cột mọi CASE/LINE/PAYOUT có HMAC, BOM/CRLF/chống công thức và stale409.
- [x] Native nhóm4/1/1/hai trang, R390.000/D341.000/C341.000/F49.000/paid20.000/rem29.000/reserved10.000/available19.000; F0/stock-only/VOID pending không giả dữ kiện. Xem đầy đủ đơn gốc/hàng/lý do/người/thời điểm và financial audit, thu gọn đúng focus; link ST-006 đúng khách/sạp tự tới trang chứa khách. CSV xuất trang2 vẫn đủ4CASE+7LINE+1PAYOUT;3reader masks,500/409/retryfocus/search/Escape/Arrow/reduced0s/cleanup đạt.66bảng giữ nguyên qua UI.
- [x] Đối chiếu1280 có38/43vùng trong0,001CSSpx; các sai số width/content được ghi riêng, không tuyên bốpixel100%. Desktop1366/1920/2560 với tên/mã dài/số18chữ số không tràn trang, bộ lọc163,917→230,396→240px và số cuộn cục bộ. Đo prototypeGET riêng với chứng cứ nghiệp vụ native; không bịa ảnh biên nhận/tiền cọc.
- [x] PHPUnit10ca distinct/313assertions đạt; giữ initial2PASS+8fixturefail/129raw và retry8PASS/243, chỉ sửa fixture Clock/Carbon/childsnapshot,7app không đổi. PHPStan7app mức7/Pint/helper8/fullnpmcheck+build cuối đạt;9PHP+4frontend khớp clean, asset `ReturnReview-DmS5pvuC.js`. [Bằng chứng](docs/evidence/ST-014-light-20261207.md)/[checks](docs/evidence/ST-014-light-checks-20261207.json).35WIP/3route/38Office test giữ nguyên; database nguồn không truy cập/không đổi, không backup/dọn SQL.
- [ ] Chốt toàn phạm vi100%: whole-frame pixel-diff, width title/facts và ba sai số nhỏ/cột payout, bản Tối, ST-019/ST-024 và chứng nhận20.000 nguồn production còn chờ. UI-STITCH15A `[x]` theo scoped Sáng;15B/masterST-014 `[ ]`, tổng0/89cặp. Không tự đóng B/RW/Flutter/UI-CRM.

Đính chính phụ thuộc sau mốc ST-014: ST-019 đã có scoped Sáng [20A](docs/evidence/ST-019-light-20261207.md); không thay các số kiểm lịch sử hoặc tự đóng toàn bộ ST-019/ST-024/cặp Tối.

### ST-015 bản Sáng — ADM01 Quản lý Sạp

- [x] Đọc nguồn Sáng `node_10230593262711736773` trong project `12100456644064816762`; lưu [đặc tả](docs/design/stitch-ST-015-light.md)/[32 vùng nguồn](docs/evidence/ST-015-source-20261207.json). Vue riêng hai thẻ7/5, danh sách3 sạp/trang và form tạo/sửa; không thêm KPI hoặc CSV.
- [x] Snapshot danh bạ toàn cục theo `identity.manage`, kể cả0 phân công và sạp inactive; kiểm lại quyền hiện tại. `NOT_READY`/`OPENING_IN_PROGRESS`/`READY_TO_OPERATE` chỉ đọc, độc lập hoạt động; mã nháp tồn đầu chỉ hiện theo `opening-balances.manage` tại sạp được phân công, không lấy `stock.view` thay quyền.
- [x] Office POST/PUT native không đổi; chuẩn hóa ý định/hash tại Laravel, GET riêng trả ACK gốc5 trường theo owner/key/globalNULL/body/audit. Browser tạo mất phản hồi sau HTTP200→GET200/ACKv1; sửa Request bị hủy→GET404→retry thủ công cùng key/body/ACKv2. Native409 qua fault phiên bản GET giữ input; lọc inactive đạt. Journal có9 nhóm helper/static; chưa chứng minh full document reload khi unknown.
- [x] Proof75 bảng: projection nghiệp vụ/identity cũ được bảo vệ giữ nguyên, chỉ thêm1 sạp/2 claim/4 audit. Sạp mới v2/inactive/`NOT_READY`/`ready_at=null`; auth-only `users.remember_token`/`updated_at` loại riêng, không claim mọi trường raw bất biến. Lượt khôi phục đăng nhập cuối sau proof chỉ thay đổi auth, không thêm writer nghiệp vụ.
- [x] CSS cuối đo32/32 box1280×1024 khớp nguồn tới6 chữ số thập phân, screenshot đã xem; không phải pixel-diff100%. Bốn cột bảng còn lệch tối đa9,822922 CSSpx. Desktop1366/1920/2560 không tràn document; từ1800px cột trạng thái/ngày/thao tác136/176/144px, tên giãn. GET403 mô phỏng che dữ liệu/form/nhãn đang chọn, một alert; retry native đưa focus main.
- [x] Backend10 ca/237 assertion ngay lượt đầu (8 mới223 +2 native14); PHPStan6 app mức7 không lỗi/Pint7/helper9/SFC/full TypeScript và clean build/CSS parse cuối đạt. Assets `Sites-CCTYw0tc.js`/`Sites-DkLO92I0.css`; [bằng chứng](docs/evidence/ST-015-light-20261207.md)/[checks](docs/evidence/ST-015-light-checks-20261207.json).35WIP/3 route/38 dòng Office test giữ ngoài phạm vi; database nguồn không truy cập/không đổi, không backup/dọn SQL.
- [ ] Chốt toàn phạm vi100%: sai số bốn cột, whole-frame pixel-diff, full reload unknown, bản Tối `node_17261894792176389935`, QA20/ST-032 và chứng nhận20.000 production còn chờ. UI-STITCH16A `[x]` theo scoped Sáng;16B/masterST-015 `[ ]`, tổng0/89 cặp. Không làm/QA mobile CRM hoặc tự đóng B/RW/Flutter/UI-CRM.

### ST-016 bản Sáng — ADM02 Quản lý Nhân viên

- [x] Đọc nguồn Sáng `node_18111355230430897674`; lưu [đặc tả](docs/design/stitch-ST-016-light.md)/[41 vùng nguồn](docs/evidence/ST-016-source-20261207.json). Frame là **Sửa tài khoản & Đổi sạp**: form7/lịch sử5, chọn nhân viên qua API phân trang, không tự thêm bảng danh bạ, KPI, CSV hoặc form tạo QA23.
- [x] Snapshot/kiểm lại quyền `identity.manage` toàn cục, kể cả0 phân công; role/site đầy đủ và lịch sử sạp có nguồn. Giữ ràng buộc Staff/Leader một sạp, ưu tiên manager của custom role, các phân công inactive/nhiều sạp hợp lệ và native PUT/version/idempotency; không tự xóa ID khi đổi vai trò.
- [x] Prepare/tra cứu POST chỉ đọc dùng proof mã hóa ràng buộc input native; journal không chứa password hoặc native input hash. ACK7 giữ `site_id=null` và `site_ids/single_site_required` gốc, không suy bool hoặc email/password từ audit. Browser hai native PUT v2→v4: mất phản hồi200→tra cứu200 cùng ACK; Request bị hủy→tra cứu404→prepare lại với proof cũ→retry thủ công cùng key/body/proof. Hai native409 qua fault phiên bản GET giữ input, không commit.
- [x] Proof75 bảng giữ các projection cũ ngoài thay đổi cho phép: tài khoản fixture v2→v4, chuyển phân công B→A, thêm1 lịch sử/2 result/4 audit; password/role/email/username được giữ nguyên. Native writes dùng asset trước sửa control/auth cuối; bản cuối chỉ kiểm đọc, không ghi thêm.
- [x] Bản cuối1280×1024 có38/41 vùng nguồn khớp, ba sai số font-metric dưới0,18 CSSpx; chưa pixel-diff toàn frame. QA dữ liệu trình bày GET-only tại1366/1920/2560 không tràn document với H1 281 ký tự, nhãn role/site160 và note1000; ô email/password/trạng thái có giới hạn hợp lý. Dirty403 che bản nhập rồi Retry đọc native v4 không PUT; GET500 từ lịch sử đã tải cho một alert/0 input, Retry về dữ liệu native trang2 rồi trang1.
- [x] Backend10 ca/418 assertion duy nhất qua initial/retry, lỗi fixture version factory giữ log và chỉ chạy lại ca ảnh hưởng;6app không đổi. PHPStan6 app mức7/Pint7/helper9/TypeScript/SFC/clean build đạt; actual-SFC auth4ca/69 assertion kiểm phản hồi prepare/PUT/lookup đến muộn và phục hồi quyền. Assets `Users-5VUprOh1.js`/`Users-CrS9te5e.css`; [bằng chứng](docs/evidence/ST-016-light-20261207.md)/[checks](docs/evidence/ST-016-light-checks-20261207.json).35WIP/3 route/38 dòng Office test giữ ngoài phạm vi; database nguồn không truy cập/không đổi, không backup/dọn SQL.
- [ ] Chốt toàn phạm vi100%: ba sai số chữ/whole-frame pixel-diff, bản Tối `node_2187474737269589353`, QA23 tạo tài khoản, live đổi mật khẩu và full document reload khi unknown cần kiểm riêng; lần thử reload không tạo Document request nên chưa được chứng minh. Guard20.000 chưa chứng nhận production. UI-STITCH17A `[x]` theo scoped Sáng EDIT-only;17B/masterST-016 `[ ]`, tổng0/89 cặp. Không làm/QA mobile CRM hoặc tự đóng B/RW/Flutter/UI-CRM.

**Tiếp theo: ST-017 Sáng — ADM03 Vai trò & Quyền**, giữ nguyên nguyên tắc một màn mỗi lần và gate cặp Sáng/Tối.

### ST-017 bản Sáng — ADM03 Vai trò & Quyền

- [x] Đọc nguồn Sáng `node_9428342281736177120`, lưu [đặc tả](docs/design/stitch-ST-017-light.md)/[49 vùng nguồn](docs/evidence/ST-017-source-20261207.json). Form tạo/sửa, metadata4cột,55quyền/4nhóm2×2 đúng12/17/9/17 và dialog xem lại; không thêm permission CRUD, xóa/trạng thái role hoặc gán user.
- [x] Global `identity.manage` kể cả0phân công; picker20/chọn chính xác, snapshot/freshACL, danh mục/scope/count thật và quyền lạ nhóm trung tính. Ba writer điều chuyển retired bị khóa nhưng giữ ID đã chọn; không mở lại nghiệp vụ. Native POST/PUT/full replacement/version/idempotency không đổi; bỏ quyền cũ thu hồi auth mọi thành viên, self-loss quản trị rollback. Prepare/GET recovery chỉ đọc ràng buộc full safe input/audit/native claim và ACK5 gốc.
- [x] Hai native UI writes trên asset cuối5x09: tạo emptyrolev1 mất phản hồi200→GET200 đúng ACK; sửa fixture bỏ chỉ catalog.view/giữ retiredselected, Request bị hủy trước backend→GET404→reprepare→retry cùng key/body/ACKv2. Native409version1vs2 giữ bản nhập stale/fieldsetkhóa, Hủy tải nativev2;4writer attempts/2commit, không auto replay.
- [x] Proof75projection/count cuối giống after đầu: thêm1role/2claim/4audit, fixtureRolev2 và bỏ1permissionpivot; userbusiness và projection cũ khác giữ nguyên. Ba synthetic remember-token hash xoay, auth-only loại riêng; sessions2→2/devices0→0/tokens0→0, không claim mọi field raw75bảng bất biến.
- [x] Lượt geometry hoàn tất48/49 vùng1280 khớp; Review dx−0,145874/dwidth+0,145828px. Template/CSS byte-identical qua guard cuối, không có phép đo49 browser mới sau lượt recheck bị pause. GET-only code100/name160/permission160-code100/member2147483647 tại1366/1920/2560 không tràn document, bốn list384px cuộn riêng. Modal/phím/toast/reduced0s đạt; dirty403 che dữ liệu/Retry native focusmain, GET500 freshcomponent sau fullreload có initialfocusBODY rồi Retry focusmain. Tab bàn giao cleanup/nativev2/1trên55/3member/screenshot đã kiểm; tab lỗi cũ để unmarked, không bypass đóng.
- [x] Backend10/574 ngay lượt đầu (8mới568 +2native6), PHPStan6app mức7/Pint6app+test/helper10/fullcleanTypeScript/build đạt. Actual-SFC7nhóm/153assertion giữ unknown cho422 và VERSION_CONFLICT thiếu/string/equal/less; chỉ strictuintserverversion lớn hơn bản gửi mới terminal/phục hồi frozenB. Assets `Roles-5x09Ql9n.js`/`Roles-BT27Dk8z.css`; [bằng chứng](docs/evidence/ST-017-light-20261207.md)/[checks](docs/evidence/ST-017-light-checks-20261207.json).35WIP/3route/38OfficeSpa giữ nguyên; nguồn không truy cập/không đổi, không SQL backup.
- [ ] Chốt toàn phạm vi100%: Tối `node_9653879187261927793`, whole-frame pixel-diff/Review residual, browser full document reload khi native còn unknown và guard20.000 production còn chờ. UI-STITCH18A `[x]` theo scoped Sáng;18B/masterST-017 `[ ]`,0/89. Không mobile CRM hoặc đóng B/RW/Flutter/UI-CRM; tiếp ST-018 Sáng — ADM04 Nhà cung cấp.

### ST-018 bản Sáng — ADM04 Nhà cung cấp

- [x] Triển khai nội trang Sáng theo `node_10934556135964033396`, [đặc tả](docs/design/stitch-ST-018-light.md)/[40 vùng nguồn](docs/evidence/ST-018-source-20261207.json): shell240/56, danh sách3cột và form7trường, Lưu/Hủy trực tiếp; không Review/KPI/CSV/công nợ/thanh toán NCC. Global suppliers.manage kể cả0phân công/reader native suppliers.view, search literal code/name/contact/phone/page20/chọn UUID độc lập. Native writer/version/idempotency không đổi; readonly prepare/GET recovery originalACK8-entry11, journal actor-bound/frozenbody/currentACL.
- [x] Native UI2commit/4request quan sát riêng: create lost200→GET originalACK8/v1; edit Requestabort→GET404→readonlyDTO không CTA/Save/retry→manualmatchingprepare/samekey+bytebody→v2 INACTIVE/null3field. Native409 từ formv1/currentv2 giữ đủ7draft, khóa fieldset/Save/Hủyfresh. Readonly là DTO override+synthetic403, không DB permission revocation; bounded readonly range141–153 không truncated/0writer, không suy global history bị cắt.75projection proof chỉ thêm1supplier/2claim/4audit+đổi1fixturev2; oldother/userbusiness giữ nguyên/auth-only ngoại lệ ghi rõ.
- [x] Đo lại cuối37/40box1280 khớp, ba TH max0,322922px; anchorinline/fontloaded700 loại giả thuyết button/font, không pixel100. GET-only longdata1366/1920/2560 không tràn document/table, code/phone/status cap hữu ích/tên-liênhệ giãn; CDP xác nhận phone32 dù proxy che10. Enter chọn hồ sơ; dirty aria-disabled bị driver từ chối, không claim handler-dispatch; toaststatus1/focuscode/5044ms, DOM403/500 che0form/0row/noCTA/Retryfocus. Native bàn giao sạch/Fetchcleared/screenshot đã xem.
- [x] Backendinitial10/316 (8mới304+2native12), Stan6mức7/Pint7, pure10/83+actualSFC9/201 riêng, fullclean vue-tsc/Vite cuối đạt; assets `Suppliers-CVbyswmc.js`/`Suppliers-DYcAunVy.css`. [Bằng chứng](docs/evidence/ST-018-light-20261207.md)/[checks](docs/evidence/ST-018-light-checks-20261207.json).35WIP/3route/38OfficeSpa giữ ngoài phạm vi; source DB không truy cập/không đổi/noSQLbackup.
- [ ] Chốt toàn phạm vi100%: Tối `node_1782903539392867247`, whole-frame pixel-diff/ba TH residual, full document reload khi native UNKNOWN và production20.000 còn mở. Cả Page.reload/tab.reload bị beforeunload auto-dismiss/không Document mới, actualSFC không thay live proof. **UI-STITCH19A [x] chỉ scoped Light implementation;19B/masterST-018 [ ],0/89cặp.** Không đóng B/RW/Flutter/UI-CRM/mobile; tiếp ST-019 Sáng — ADM05 Hồ sơ & Form Khách hàng.

### ST-019 bản Sáng — ADM05 Hồ sơ & Form Khách hàng

- [x] Theo nguồn `node_5727774692371034589`/[51vùng](docs/evidence/ST-019-source-20261207.json), hai panel/shell240×72/7field, Inter và Source Code Pro đúng token;7font Inter nguyên byte/OFL. Metadata/debt grant độc lập, READY0/unknown/subtotal đúng; snapshot/proof/finalACL, ledger20dòng/trang, không financial writer.
- [x] Native globalNULL create/update, readonlyprepare/hash/GET recovery ACK8-entry11 +actualboolconsent; UI2commit, duplicate409/chọn hồ sơ, lost200→GETv1 và Requestabort→GET404→samekey+bytebody/v2 RETAILinactive. Native409 giữ7draft/Hủyfresh; không auto replay/merge/khởi tạo công nợ.
- [x] Proof75protectedprojection chỉ thêm1customer/2claim/4audit và đổi fixtureA; oldother/userbusiness giữ nguyên/remembertokens không đổi, auth-only exclusions rõ. Backendinitial14/496/351802ms, Stan7/Pint9 +copylabelPint1, helper12/66+actualSFC12/215/fulltypecheck18092ms và Vite2313ms PASS; assets `CustomerProfile-B20cxCJS.js`/`CustomerProfile-BFdVfhmC.css`.
- [x] Geometry48/51trong0,001CSSpx; form/warning/9ô bảng khớp. Confirmwidth−21,875px do nhãn update; title/total khoảng20,052124px do “Đã xác minh” khi unknown, không pixel100. Desktop1366/1920/2560 longGET/CDP không tràn, caps320/260/nút dài2/2/1hàng; reducednone/0s, dirtynav/EnterCancel/CtrlK/Escape/cleanup đạt. Requiredtoast hiện/focus/rồi vắng, không đo chính xác5s; readonlyDTO/synthetic403 không DBrevocation thật.
- [ ] Gate toàn phạm vi: bản Tối, whole-frame/pixel-diff, UNKNOWN full-document reload0Document và production20.000. **UI-STITCH20A [x] scoped Light;20B/masterST-019 [ ],tổng0/89cặp.** [Bằng chứng](docs/evidence/ST-019-light-20261207.md)/[checks](docs/evidence/ST-019-light-checks-20261207.json). Không đóng B/RW/UI-CRM/Flutter/mobile. Tiếp ST-020 Sáng — ADM06 Chi tiết & Form Sản phẩm.35WIP/3Warehouse routes/38OfficeSpa giữ ngoài phạm vi; sourceDBkhôngtruycập/khôngđổi/noSQLbackup.

### ST-020 bản Sáng — ADM06 Chi tiết & Form Sản phẩm

- [x] Theo source `node_15876595415482115278`/[54vùng](docs/evidence/ST-020-source-20261207.json), shell240/72/Inter, list4cột/page2/categorylookup20 và form6field/kgreadonly/ảnh64/Lưu-Hủy. Không auto-first; category thực/UUID độc lập; globalcatalogmanage hoặc assignedcatalogview, snapshot/finalexactACL. ST0053CTA nối create/manage/UUID, giữ read/KPI/CSV.
- [x] Hai native command/ACK8/key riêng: ProductglobalNULL6/7field và imagebyte/serverMIME/2MiB, upload chỉ stageFK/RemoveNULLkhôngDelete. UI4commit gồm createv1 lost200→GETACK8, uploadlost200→GETImageACK8/Productv1NULL, linkRequestabort→GET404→samekey+byteJSON/v2, RemoveexplicitSavev3INACTIVE/categoryNULL/imageNULL. Native409 giữ6draft/khóaSave/Hủyfresh; noautoreplay.
- [x] Proof75protectedprojection+privatefile chỉ thêm1Product/1Attachment/4claim/8audit/1file, oldother/privatefile giữ nguyên; auth-only exclusions rõ. Backend20/573firstnative (15mới510+5native63),guard14/Pint11/Stan9level7; initialStan2prePHPUnit0 được giữ/fixrawgetAttribute. Helper11/73+actualSFC15/215/fulltypecheck8138ms/Vite2371ms, assets `ProductManagement-D97S7DAU.js`/`ProductManagement-wCjZDQpb.css` PASS.
- [x] Actualgeometry53/54trong0,001CSSpx, filterX+0,5/width−0,5px giữ rõ;1280form/imagekhớp, full1440CDPscreenshot xem/fontsloaded. LongGET1366/1920/2560 code40/name200/category100 nooverflow/input40/caps320-160-260; GET-only layout không nativebusinessproof. Requiredtoast/focus/rồivắng, không claim exact5s.
- [ ] Gate toàn phạm vi: Tối, whole-frame/pixel-diff/filter0,5px, UNKNOWN full-documentreload0Document và production20.000. **UI-STITCH21A [x] scopedLight;21B/masterST-020 [ ],tổng0/89cặp.** [Bằng chứng](docs/evidence/ST-020-light-20261207.md)/[checks](docs/evidence/ST-020-light-checks-20261207.json). Không đóng B/RW/UI-CRM/Flutter/mobile; tiếp ST-021 Sáng — ADM07 Danh mục Lý do. SourceDBkhôngtruycập/khôngđổi/noSQLbackup;35WIP/3routes/38OfficeSpa giữ ngoài phạm vi.

### ST-021 bản Sáng — ADM07 Danh mục Lý do

- [x] UI-STITCH22A: triển khai Sáng desktop theo source 49 vùng, bảng hai dòng và form bốn trường native. Quyền đọc/quản lý, snapshot và kiểm tra scope cuối được giữ đúng hợp đồng.
- [x] Browser thực hiện tạo WASTE đang sử dụng v1 và cập nhật ADJUSTMENT ngừng sử dụng v2. Proof 76 bảng chỉ tăng một Lý do, hai claim, bốn audit; không thêm file hay thay đổi dòng nghiệp vụ cũ khác.
- [x] Backend 10/317, Pint 7/PHPStan 6 mức 7; helper 9/63, SFC 14/166 và full check/build đạt. Browser đo 49/49 vùng trong sai số 0,001 CSS px; kiểm tra desktop rộng và tương tác được ghi riêng trong bằng chứng.
- [ ] UI-STITCH22B: bản Tối, whole-frame/pixel-diff và chứng nhận production còn mở. Reload toàn tài liệu khi UNKNOWN vẫn còn mở; kiểm tra state SFC không thay thế bằng chứng browser. Master ST-021 vẫn [ ], tổng 0/89. [Bằng chứng](docs/evidence/ST-021-light-20261207.md) / [checks](docs/evidence/ST-021-light-checks-20261207.json). Tiếp ST-022 Sáng — AUTH01 Đăng nhập CRM.

Các mốc chức năng đã có bằng chứng từ trước vẫn được giữ, nhưng không tự chuyển thành tick nghiệm thu giao diện 100%:

| Phần đã có | Bằng chứng chức năng lịch sử | Trạng thái theo checklist này |
|---|---|---|
| Đăng nhập và khôi phục mật khẩu Vue | [UI-AUTH](docs/evidence/UI-AUTH-inertia-vue-20261205.md), các bổ sung UI-AUTH trong plan kỹ thuật | Có chức năng; ST-022 còn chờ đối chiếu đúng cặp frame CRM trên Stitch |
| Shell và tồn kho gộp sản phẩm/sạp | [UI-STOCK](docs/evidence/UI-STOCK-vue-20261206.md) | Có chức năng; ST-008 còn chờ đối chiếu 100% bố cục và trạng thái |
| Sạp, nhân sự, vai trò, sản phẩm, NCC, khách, lý do | [UI-CRM01](docs/evidence/UI-CRM01-foundation-20261207.md) | Có nền chức năng; các dòng liên quan còn chờ hoàn thiện theo đúng từng frame |
| Kho, tài chính, báo cáo và hệ thống đang bổ sung | Working tree chưa chốt của lượt triển khai bị dừng | Đang làm; chưa nghiệm thu theo Stitch |

</details>

## Liên kết theo dõi

- [Plan kỹ thuật: UI-STITCH, UI-AUTH, UI-STOCK và UI-CRM](PLAN_KY_THUAT_CRM_FLUTTER.md).
- [Tiến độ và phạm vi kiểm chứng](docs/implementation-progress.md).
- [Hướng dẫn bắt buộc cho agent](Agent.md).
- [Ma trận CRM văn phòng / Flutter](docs/crm-office-workflow.md).

Các tick B/RW, UI-AUTH, UI-STOCK và UI-CRM01 lịch sử giữ nguyên ý nghĩa và revision của bằng chứng cũ. Không dùng các tick đó để tuyên bố 89 cặp trên đã giống 100% Stitch. Việc cập nhật cách đánh dấu này chỉ sửa tài liệu; không truy cập hoặc thay đổi database ứng dụng nguồn, không phát sinh backup hoặc dọn SQL.
