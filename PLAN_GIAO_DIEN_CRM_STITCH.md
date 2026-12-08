# Vòng viết lại giao diện CRM theo Stitch

- [x] **UI-CUTOVER-SOURCE42 — 08/12/2026:** Thêm bốn frame ST-031/041/042/081 theo MCP mới: chuẩn bị, đóng băng và kích hoạt; ST-031/081 cùng main dùng chung Cutover. Router giữ code/site và sidebar ST-031; khởi tạo nợ đầu đúng đợt/sạp trước hoặc sau kích hoạt, không ép khách chưa khởi tạo thành0. Typecheck/build và toàn bộ frontend268/268kiểm tra đạt; audit91/91source,0pending,0nghiệm thu toàn frame. QA native/bốn cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/cutover-ui-20261208.md). Không backend/API/DB.
- [ ] **UI-CUTOVER-QA42:** Chờ QA native và bốn cặp ảnh mới; toàn bộ91màn hiện có source nhưng chưa đóng nghiệm thu hình ảnh.

- [x] **UI-PURCHASE-CONTEXT41 — 08/12/2026:** Rà mới MCP đủ 7 frame Sáng của nhóm Kế hoạch và phiếu nhập; nguồn không đổi, đã đủ UI/router. Hoàn thiện ST-002 giữ q/site/status/page trong URL, Back/Forward/reload, URL lỗi và đóng xác nhận xóa khi đổi phạm vi. Typecheck/build và 51/51 kiểm tra đạt. Không tăng số màn: 87/91 source, 4 pending, 0 nghiệm thu toàn frame. [Checklist/giới hạn](docs/evidence/purchase-list-context-20261208.md). Không backend/API/DB.
- [ ] **UI-PURCHASE-QA41:** Chờ QA native và ảnh mới của lượt hoàn thiện điều hướng danh sách.


- [x] **UI-SYSTEM-SOURCE40 — 08/12/2026:** Thêm source5frame ST-023/047/038/090/091 theo MCP: form tài khoản chung,6nhóm tổng hợp/15trạng thái UI, Dashboard với search hoặc thông báo mở và mẫu Tạo mới/Giao diện. Header/menu tái sử dụng, không dựng Dashboard mock khác. Password chỉ kiểm constraint rồi xóa input; CSV6nhóm giữ phạm vi và guard snapshot. Typecheck/build,53kiểm tra và7kiểm tra sau guard CSV đạt. Audit87/91source,4pending,0nghiệm thu toàn frame. QA native/5cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/system-views-ui-20261208.md). Không backend/API/DB hoặc đổi mật khẩu thật.
- [ ] **UI-SYSTEM-QA40:** QA desktop/keyboard/focus/CSV/reduced-motion và5cặp ảnh chưa hoàn tất; không nhập mật khẩu thật vào prototype.

- [x] **UI-NOTIFICATIONS-SOURCE39 — 08/12/2026:** Thêm source11frame ST-034/035/036/037/066–072 theo HTML MCP mới: hộp thư/chi tiết,8tùy chọn push, lượt gửi, kết nối, danh sách/soạn/xem lại/chi tiết thông báo tổng và cấu hình. Nối router/sidebar/header cùng số chưa đọc; đọc không duyệt chứng từ, chưa rõ kết quả giữ cùng request, retry chỉ lỗi cấu hình còn hạn. Typecheck/build,22kiểm tra và11notifications sau guard đạt. Audit82/91source,9pending,0nghiệm thu toàn frame. QA native/11cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/notifications-ui-20261208.md). Không backend/API/DB hoặc gửi thông báo thật.
- [ ] **UI-NOTIFICATIONS-QA39:** Chờ QA desktop rộng/hẹp, keyboard/reduced-motion và11cặp ảnh; không chứng nhận100% từ test source.

- [x] **UI-OPERATIONS-SOURCE38 — 08/12/2026:** Thêm source 6 frame ST-048/057/058/059/060/061 theo HTML MCP mới: Tổng quan, Bán hàng, Tồn kho, Giá vốn, Hao hụt và Điều chuyển cũ chỉ đọc. Nối router/sidebar Báo cáo, bộ lọc bán/kho độc lập, mốc giá riêng, truy nguyên lô/chứng từ và CSV toàn kết quả. Typecheck/build và46/46kiểm tra đạt. Audit71/91source,20pending,0nghiệm thu toàn frame. QA native và6cặp ảnh còn chờ vì Computer Use dừng do không xác định được URL Chrome. [Checklist/giới hạn](docs/evidence/operations-ui-20261208.md). Không backend/API/DB.
- [ ] **UI-OPERATIONS-QA38:** QA desktop rộng/hẹp, bàn phím/reduced motion và6cặp ảnh nguồn/CRM chưa thực hiện; không kế thừa tick từ source.

- [x] **UI-FINANCIAL-SOURCE36 — 08/12/2026:** Thêm source9frame ST-033/052/053/054/055/056/062/063/089 theo HTML MCP mới, nối router/sidebar Báo cáo và chứng từ. Bộ lọc4mode, Số gốc/Hiệu lực, prefix/null và CSV toàn kết quả có fingerprint/quyền/SHA256; ST-064 xuất đúng activity riêng. Typecheck/build và34kiểm tra đạt. Audit65/91source,26pending,0nghiệm thu toàn frame. Computer Use dừng vì không xác định được URL Chrome; QA native và9cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/financial-ui-20261208.md). Không backend/API/DB.

- [x] **UI-PURCHASE-HISTORY35 — 08/12/2026:** Rà mới MCP đủ7frame Sáng của nhóm, HTML khớp và7UI/router đã có. Hoàn thiện lịch sử thực nhận ST-050 theo code/receipt, nối từ chi tiết và cảnh báo trùng; chỉ xem, giữ lượng/giá/phần chờ tại từng lần nhận. Căn chỉnh bảng ST-049 theo Stitch và lượng nguyên trong chi tiết. Typecheck/build,49kiểm tra và16kiểm tra sau chỉnh cuối đạt; Chrome3cặp nguồn/CRM,10ảnh gồm desktop hẹp/focus/URL sai. [Checklist và giới hạn](docs/evidence/purchase-history-20261208.md). Không cộng frame mới hoặc chứng nhận100%; không backend/API/DB.

- [x] **UI-HANDOFFS34 — 08/12/2026:** Thêm3frame ST-028/064/084 theo Stitch MCP: lịch sử bàn giao, hoạt động trong khoảng và giải quyết trách nhiệm. Nối sidebar/router/chứng từ/mốc dữ liệu; quy trách nhiệm một phần hoặc toàn phần không tăng thực nhận/quỹ/nợ. Lịch và báo cáo giữ cutoff, ngày ca theo metadata, nguồn cũ không cộng đôi. Typecheck/build và37kiểm tra đạt; Chrome3cặp nguồn/CRM,17ảnh gồm kết quả, lịch và desktop hẹp. Audit56/91source,35pending,0nghiệm thu toàn frame. [Checklist và giới hạn](docs/evidence/handoffs-ui-20261208.md). Chưa nối backend/API/DB; ST-056và nhóm báo cáo/xuất CSV làm tiếp.

- [x] **UI-PURCHASE-ROUTING33 — 08/12/2026:** Rà mới đủ 7 frame Sáng qua Stitch MCP, nguồn/cache khớp và cả nhóm đã có UI/router. Hoàn thiện ST-003: số đếm và lịch sử cùng phạm vi phiếu/sạp/NCC; bộ lọc/tab lưu URL, Back/Reload giữ đúng, đổi phạm vi đóng review ngay. Typecheck/build và47kiểm tra đạt; Chrome kiểm các màn, nhận bù4kg→đủ, 8ảnh gồm3cặp nguồn/CRM. [Checklist và giới hạn](docs/evidence/purchase-routing-20261208.md). Không cộng màn mới hoặc chứng nhận100%; không backend/API/DB.

- [x] **UI-DEBT-FUNDS32 — 08/12/2026:** Thêm 4 frame ST-026/030/079/080 theo Stitch MCP mới: Quỹ tiền, Sổ nợ, form nợ đầu và drawer điều chỉnh; nối router/sidebar/khách/sạp/context. Nợ đầu0đ chỉ ghi một lần, điều chỉnh riêng không đổi quỹ, snapshot/stale/mã trùng và phạm vi được kiểm lại. Link Phiếu thu giữ đúng nguồn/context; loại quỹ đã chốt khỏi tổng hiện tại. Typecheck/build và35kiểm tra đạt; Chrome4cặp nguồn/CRM,16ảnh gồm kết quả/desktop hẹp. Audit53/91source,38pending,0nghiệm thu toàn frame. [Checklist và giới hạn](docs/evidence/debt-funds-ui-20261208.md). Chưa nối backend/API/DB.

- [x] **UI-PURCHASE-ALIGN31 — 08/12/2026:** Đọc mới đủ 7 frame Sáng qua Stitch MCP, nguồn/cache khớp và 7 UI/router đã có. Chỉnh fixture trang đầu đúng 5 phiếu, 2/2/3/2/2 mặt hàng/NCC; chi tiết PN-0312-01 đúng Su su 60/56 kg, Cà rốt 40/40 kg và tiến độ vốn/bán 1/2 · 2/2. Typecheck/build và 46 kiểm tra đạt; Chrome nhận bù→đủ, link chốt giá đúng mã, lọc/đóng thiếu giữ 96 kg, desktop hẹp và 9 ảnh gồm 2 cặp nguồn/CRM. [Checklist và giới hạn](docs/evidence/purchase-stitch-alignment-20261208.md). Không tăng số màn hoặc chứng nhận 100%, không backend/API/DB.

- [x] **UI-RECEIPTS-GROUP30 — 08/12/2026:** Thêm 6 frame ST-025/039/040/073/074/075 theo MCP mới: phiếu thu/chi, form sửa tiền/khách và ba biến thể xem lại/duyệt; nối router/sidebar/context. Giữ gốc/hiệu lực, snapshot/phiên bản và lý do; nghĩa vụ hoàn chưa thực chi, quỹ gốc đã chốt không sửa. Hai snapshot Cô Ba 3,1/1,3 triệu độc lập. Typecheck/build và 26 kiểm tra đạt; Chrome sáu cặp nguồn/CRM, 19 ảnh gồm lỗi/duyệt/kết quả/desktop 1267 px. Audit 49/91 source, 42 pending, 0 nghiệm thu toàn frame. [Checklist và giới hạn](docs/evidence/receipts-ui-20261208.md). Link đích Sổ nợ/Quỹ còn chờ; không backend/API/DB.

- [x] **UI-PURCHASE-FINISH29 — 08/12/2026:** Đã đọc mới MCP đủ 7 frame Sáng của nhóm Kế hoạch/Phiếu nhập, nguồn khớp và đủ 7 UI/router; không cộng màn mới. Hoàn thiện cách nhập giá Việt Nam trên tạo/Direct/nhận/chi tiết/chốt giá để 12.000 không thành 12đ; giữ chuỗi 4 số lẻ, blank/0, snapshot xem lại. Chrome nhập 2 SP/2 NCC, 20 kg→chi tiết khóa cấu trúc→chốt giá→lịch sử/mở lại đúng 12.000,1234đ. Typecheck/build và 46 kiểm tra đạt;2 cặp nguồn/CRM và ảnh kết quả. [Checklist/ảnh/giới hạn](docs/evidence/purchase-remaining-20261208.md). Chưa chứng nhận100% toàn frame, không backend/API/DB.

- [x] **UI-SALES-GROUP28 — 08/12/2026:** thêm5frame ST-014/024/076/077/078 theo nguồn MCP mới: đơn bán/FIFO, trả hàng và snapshot nợ, đảo đơn, sửa giá ca kho cũ và đối soát hủy; nối router/sidebar đúng chứng từ. Có guard/review/state phiên, tách nghĩa vụ hoàn khỏi thực chi, thiếu dữ liệu không coi là0. Sửa shell giữ focus khi đổi query; native gõ từng phím và tab mũi tên đạt. Typecheck/build,14sales/shell và11router đạt; Chrome5cặp nguồn/CRM,19ảnh gồm desktop1267px. Audit43source/91,48pending,0nghiệm thu toàn frame. [Checklist và giới hạn](docs/evidence/sales-ui-20261208.md). Không backend/API/DB.

- [x] **UI-PURCHASE-REVIEW27 — 08/12/2026:** rà mới MCP đủ7frame nhóm Kế hoạch/Phiếu nhập, HTML khớp và UI/router đã có; không tính màn mới. Sửa override tiêu đề panel Đóng thiếu từ18→20px đúng headline-md. Typecheck/build+44kiểm tra đạt; Chrome tạo/Direct/chi tiết/nhận4kg→xem lại→đủ100kg/khóa cấu trúc/chốt giá đúng mã, thêm4ảnh. [Checklist và ảnh](docs/evidence/purchase-group-review-20261208.md). Nghiệm thu100% còn mở, không backend/API/DB.

- [x] **UI-ADMIN-GROUP26 — 08/12/2026:** thêm7frame ST-015/016/017/018/021/046/088 theo MCP;5component chính và router/sidebar, form danh mục/nhân viên, lịch sử đổi sạp,55quyền và review. Guard snapshot/unique/một sạp/password và READY theo tồn đầu; chỉ state phiên. Typecheck/build+28kiểm tra đạt,11admin chạy lại sau chỉnh cuối; Chrome7cặp ảnh và QA quyền/đổi sạp/email/NCC/desktop1267px. Audit38source/91,53pending; chưa nghiệm thu100%. [Checklist/ảnh](docs/evidence/admin-ui-20261208.md). Không backend/API/DB.

- [x] **UI-PURCHASE-RECHECK25 — 08/12/2026:** MCP mới xác nhận cả7nguồn trong nhóm vẫn khớp và7router đã có; chỉnh typography form tạo/nhập trực tiếp và tiêu đề chi tiết đúng token Stitch. Typecheck/build và44kiểm tra đạt; Chrome mở từ danh sách, chi tiết đúng mã và2cặp ảnh sau chỉnh. [Checklist/ảnh](docs/evidence/purchase-recheck-20261208.md). Không tính màn mới, nghiệm thu100% vẫn mở; không backend/API/DB.

- [x] **UI-OPENING-GROUP24 — 08/12/2026:** thêm6frame ST-032/043/044/051/085/086 theo MCP, danh sách nháp nhiều dòng/form lô/xác nhận kiểm đếm/kết quả chỉ đọc/sổ kho và lịch sử. Router/sidebar giữ chứng từ; guard lô+tình trạng, FIFO, null/0, lệch số đếm, sạp rỗng0kg và chống ghi lặp trong phiên. Build/typecheck+27kiểm tra đạt,6opening-route chạy lại sau chỉnh cuối; Chrome và17ảnh gồm6cặp nguồn/CRM. Audit31source/91,60pending; desktop hẹp/100%toàn frame còn mở. [Bằng chứng](docs/evidence/opening-ui-20261208.md). Không backend/API/DB.

- [x] **UI-PURCHASE-STATE23 — 08/12/2026:** kiểm lại MCP đủ7frame/route trong nhóm, nguồn không đổi; hoàn thiện nhãn Đã nhận đủ, card nháp/chờ nhận/rỗng và focus/viền lỗi đúng ô giá vốn khi nhận. Build/typecheck+44kiểm tra đạt; Chrome sửa phiếu chờ nhận và nhận nốt4kg→đủ100kg, khóa cấu trúc/cập nhật KPI đúng; thêm5ảnh. [Checklist/ảnh/phạm vi](docs/evidence/purchase-final-20261208.md). Không tính thành màn mới, chưa nâng nghiệm thu100%; không backend/API/DB.

- [x] **UI-CUSTOMER-GROUP19 — 08/12/2026:** ST-006/ST-019 theo MCP: danh sách/KPI/công nợ theo sạp, form/duplicate chọn khách cũ hoặc xác nhận khác người, sổ chỉ đọc, router đúng khách/sạp. Build/typecheck,23 kiểm tra và12 nhóm khách chạy lại; Chrome và2cặp ảnh+1280px. Kiểm kê16/91source,75pending; nghiệm thu toàn frame còn mở. [Checklist và ảnh](docs/evidence/customers-ui-20261208.md).

- [x] **Nhóm Kế hoạch và phiếu nhập — QA18, 08/12/2026:** đủ bảy màn ST-002/003/009/010/011/049/050 và router; đối chiếu lại MCP, bảy cặp ảnh, kiểm nhận một phần/kết quả/trùng mã/đóng thiếu/desktop1280. Chỉnh bố cục và context kết quả, toast chung; build/typecheck +64 kiểm tra cũ và1 regression mới đạt qua hai lượt. [Checklist và ảnh](docs/evidence/purchase-complete-20261208.md); chưa chứng nhận100% mọi trạng thái toàn frame.

- [x] Nhóm sản phẩm ST-005/ST-020/ST-092 có source theo MCP mới, modal đúng route/ảnh/header, form kg/category/state và lookup phiếu nhập dùng chung. Build/typecheck +62test đạt; [phạm vi](docs/design/products-20261208.md). [Kiểm kê](DANH_SACH_CRM_HIEN_TAI.md):14source/91,77chờ triển khai; chưa tick toàn màn trước browser/ảnh.

- [x] **UI-PERIOD-QA16 — 08/12/2026:** browser mock tạo/kích hoạt/hủy/skip/close; lịch sai/đúng/select bàn phím; desktop1280/rộng,3cặp ảnh MCP HTML–CRM và ảnh sau hoàn tất. Sửa nhãn readonly/đã đóng, format ngày và breadcrumb; build/typecheck mới,17router/render rồi6period-render đạt. Chưa chứng nhận100% mọi trạng thái/focus/reduced motion. [Bằng chứng](docs/evidence/business-periods-ui-20261208.md).

- [x] ST-004/ST-045/ST-087 có source nhóm kỳ theo MCP mới: danh sách năm trạng thái/form nháp/participant và bốn card xác nhận, nhãn ngày ca, guard và link router giữ kỳ/sạp. Build/typecheck +52test đạt. [Phạm vi](docs/design/business-periods-20261208.md); chưa tick nghiệm thu toàn màn. Kiểm kê hiện tại [11source/91frame Sáng](DANH_SACH_CRM_HIEN_TAI.md); còn80màn chưa triển khai, gồm modal sản phẩm mới ST-092.

- [x] Nhóm phiếu nhập bổ sung ST-003 Chờ chốt giá theo nội dung MCP mới: lọc/chọn dòng/giá hàng loạt/lịch sử, nối sidebar và chi tiết đúng mã; build/typecheck +40test đạt. [Phạm vi](docs/design/purchase-pricing-20261208.md). Chưa tick nghiệm thu toàn màn trước browser/ảnh.

Cập nhật 07/12/2026. Theo chỉ đạo mới: **giao diện trước, chưa nối backend**; sidebar/header dùng chung trước, rồi lần lượt từ ST-001. Đăng nhập/quên/đặt lại mật khẩu đã có, không làm lại. Bản Sáng desktop full width; Tối/mobile CRM làm sau.

## Yêu cầu đã chốt

- Lấy HTML/frame mới trực tiếp Stitch MCP; lưu nguồn và các điều chỉnh KH sau khi duyệt. Không tự thay bằng CRUD chung.
- Inter cho chữ và số, đủ bộ ký tự tiếng Việt; CSS rõ ràng, focus/outline/shadow và animation nhẹ, reduced motion.
- Select dữ liệu có tìm kiếm; ngày dùng thư viện Vue Datepicker, chọn Từ ngày–Đến ngày, lịch Việt và Áp dụng/Hủy.
- Ngày ca lấy ngày bắt đầu; chiều hôm nay đến sáng mai tính là hôm nay. Xem [quy tắc](docs/crm-business-day.md).
- Dashboard chỉ giữ Sạp + Khoảng ngày ca. Bỏ dropdown ca trùng và ba nhãn cạnh H1. Các box theo [phạm vi thời gian](docs/dashboard-time-scope.md).
- Biểu đồ có ba khoảng Tuần/Tháng/Quý cố định riêng, độc lập với bộ lọc Sạp/ngày Dashboard. Một line tổng hệ thống và mỗi sạp một line; tổng bằng tổng các sạp, màu/chú giải nhất quán, bấm chế độ vẽ lại biểu đồ mà không đổi bộ lọc trang.
- Hoàn tất mỗi màn: build/typecheck, kiểm tương tác desktop, checklist và hai ảnh gốc Stitch/CRM; commit/push theo Agent.md. Không đánh dấu toàn màn chỉ vì source/build đạt.

## Foundation và các chỉnh sửa hiện tại

- [x] Có source Vue riêng cho sidebar/header và entry frontend không gọi Laravel/API.
- [x] Source dùng Inter cho chữ/số và thư viện lọc khoảng ngày.
- [x] Sửa SVG theo chiều rộng, nhãn ngày ca, filter stacking; bỏ control/badge KH yêu cầu.
- [x] Source có biểu đồ nhiều line tổng hệ thống/từng sạp, Tuần/Tháng/Quý độc lập và kiểm tổng hợp/rào ngày bằng node:test. Đây là tiến độ code, chưa chốt browser toàn màn.
- [x] Bấm chú giải ẩn/hiện từng đường, giữ lựa chọn khi đổi chế độ; căn đều padding chân KPI. Tiến độ chốt ca tính theo đúng ngày/sạp đang xem, trạng thái thiếu dữ liệu/nghỉ ca rõ ràng. Source/build và test đạt; chưa chốt toàn màn.
- [x] Biến động dư nợ theo ngày ca đang xem, đầu ca/cuối ca; thêm Tổng hợp/Theo sạp và bảng năm chỉ tiêu có tổng cộng theo bộ lọc Sạp. Source/build + test đối soát đạt, browser cuối còn chờ.
- [x] Sửa bố cục Thực thu bị kéo cao theo bảng dư nợ: Theo sạp xếp các box thành hàng full width riêng, Tổng hợp hai cột căn đầu; nội dung Thực thu giữ khoảng cách cố định, không giãn dọc. Browser cuối còn chờ.
- [x] Thực thu có Tổng hợp/Theo sạp, bốn cột thu bán/thu nợ/tổng thực thu/chi hoàn và tổng cộng theo khoảng ngày/sạp. Một trong hai box mở bảng đều xếp hàng full width; source/build + 22 test đạt, browser cuối còn chờ.
- [x] ST-002 có source UI-only theo HTML Stitch MCP mới: shell dùng chung, bốn KPI, bảng 14 phiếu minh họa, tìm/lọc/phân trang/rỗng. Chưa tick dòng nghiệm thu ST-002 khi thiếu browser/cặp ảnh; không kế thừa tick revision backend cũ.
- [x] Sidebar mở sẵn Kho & Nhập hàng, bấm Kế hoạch & Phiếu nhập mở ST-002 ngay và cập nhật breadcrumb/active/hash; chưa chốt QA toàn màn.
- [x] Theo KH cập nhật: dùng Vue Router và URL gốc `/dashboard`, `/purchase-plans` (thay hash ở checkpoint trước); toàn bộ link chuyển màn dùng route, các màn chưa dựng có trang chờ riêng. [90 URL dự kiến](docs/crm-frontend-routes.md), không đồng nghĩa 90 màn đã làm.
- [x] KH yêu cầu làm nổi bật bốn KPI ST-002: số lớn/đậm, icon/viền màu trạng thái và nền nhẹ, giữ Inter/bố cục bốn cột/dữ liệu bộ lọc. Đây là điều chỉnh hình thức được KH yêu cầu sau frame Stitch; chưa nghiệm thu toàn màn.
- [x] KH cập nhật danh sách phiếu đúng bảy cột, hai trạng thái chốt cước Đã/Chưa chốt; nhiều sản phẩm/NCC nằm trong dòng chi tiết, không thêm cột NCC/sản phẩm ở bảng chính. KPI thu nhỏ24px/icon26px/min116px theo phản hồi. [Chi tiết](docs/design/ST-002-multi-supplier.md); chưa tick nghiệm thu toàn màn.
- [x] Theo KH chốt tiếp, bỏ Dòng hàng; mở trang chi tiết sáu cột qua router, hai giá trống, đúng code phiếu. Trạng thái hiển thị/lọc còn Mới tạo/Đã nhận hàng; chưa nghiệm thu toàn ST-002/ST-010 hoặc nối backend.
- [x] KH chốt thao tác theo trạng thái: chưa nhận xóa phiếu/thêm-sửa-xóa sản phẩm; đã nhận chỉ xem và sửa hai giá trong chi tiết. Source có dialog xác nhận, form searchable, state phiên và guard; chưa chốt browser/toàn frame hoặc backend.
- [ ] Chốt browser QA đầy đủ cho sidebar/header, lịch và chuyển chế độ mới nhất; các lượt trước bị dừng bởi Computer Use.
- [ ] Có đủ ảnh đối chiếu mới cho toàn ST-001; chưa tuyên bố 100% frame hoặc đã nối backend.

- [x] 08/12/2026: đọc lại ST-009/ST-010 qua MCP; source tạo phiếu nhiều NCC, chi tiết/đóng thiếu, năm trạng thái KH mới nhất; bảng chín cột và mũi tên select phải. [Chi tiết/phạm vi](docs/design/purchase-ui-20261208.md). Build/typecheck + 24 test đạt; ảnh/browser theo bằng chứng riêng.

- [x] ST-002 làm lại theo frame mới ngày08/12 qua MCP: KPI phẳng, NCC theo mặt hàng, gộp cước có tiến độ từng dòng, bảy cột/5phiếu/số trang; giữ ma trận thao tác KH. [Đặc tả](docs/design/stitch-ST-002-refresh-20261208.md). Source/build/test đạt; chưa chốt nghiệm thu toàn màn.

- [x] Nhóm Kế hoạch & Phiếu nhập: source đủ ST-009/010/011/049/050 theo MCP mới, form tạo/Direct chung, chi tiết5cột/lịch sử/đóng thiếu, nhận/xem lại/kết quả theo context;35test/build đạt. [Phạm vi](docs/design/purchase-group-20261208.md). Chưa tick toàn màn trước QA/ảnh đối chiếu.

- [x] 08/12/2026 — kiểm bổ sung nhóm Kế hoạch & Phiếu nhập: MCP7nguồn không đổi, route đủ7màn; Chrome thêm/sửa/xóa/phát hành nháp, Direct thành công, chốt hàng loạt. Dialog xem lại giá từng dòng và context guard đã bổ sung; build/typecheck+31kiểm tra đạt. [Bằng chứng](docs/evidence/purchase-followup-20261208.md). Nghiệm thu toàn frame tiếp tục mở.

## Checklist vòng mới — 0/91 màn được chốt

- [x] 08/12/2026 — rà lại các màn còn lại của nhóm Kế hoạch và phiếu nhập: MCP đủ 7 frame Sáng, HTML mới khớp SHA256 đã lưu; đã có đủ UI/router, không cộng màn mới. 49/49 kiểm tra purchase/router và typecheck/build đạt. [Bằng chứng](docs/evidence/purchase-mcp-audit-20261208.md).
- [ ] QA và ảnh đối chiếu mới cho lượt rà lại nhóm phiếu nhập: Computer Use dừng vì không xác định được URL Chrome; giữ các khác biệt và nghiệm thu toàn frame mở.

- [x] Source nhóm tồn kho ST-008/012/013/065 theo MCP mới, sidebar/router/context và state phiên; build/typecheck+24kiểm tra,13inventory chạy lại,13ảnh gồm4cặp nguồn/CRM. [Bằng chứng](docs/evidence/inventory-ui-20261208.md). Toàn vòng25source/91,66pending; nghiệm thu toàn frame bên dưới tiếp tục mở.

- [x] Source nhóm quỹ ST-007/027/029/082/083, sidebar/router/context và guard mô phỏng theo MCP mới; build/typecheck+25kiểm tra,16ảnh gồm5cặp nguồn/CRM. [Bằng chứng](docs/evidence/cash-ui-20261208.md). Toàn vòng21source/91,70pending; các dòng nghiệm thu toàn frame bên dưới tiếp tục mở.

Các tick 19/90 trong checklist cũ là tiến độ của revision trước. Không chuyển chúng thành nghiệm thu vòng viết lại này. Danh sách sau giữ mã và thứ tự:

- [ ] ST-001 — Dashboard toàn chợ
- [ ] ST-002 — Kế hoạch & Danh sách phiếu nhập
- [ ] ST-003 — Lô chờ giá & Tất cả lô
- [ ] ST-004 — Kỳ vận hành & Duyệt kiểm kê
- [ ] ST-005 — Quản lý sản phẩm
- [ ] ST-006 — Khách sỉ & Công nợ
- [ ] ST-007 — Đối soát quỹ & Phiếu thu
- [ ] ST-008 — Tồn kho toàn chợ
- [ ] ST-009 — Tạo phiếu nhập dự kiến
- [ ] ST-010 — Chi tiết phiếu nhập & Đóng thiếu
- [ ] ST-011 — Nhập kho trực tiếp
- [ ] ST-012 — Điều chỉnh tồn
- [ ] ST-013 — Lịch sử điều chỉnh tồn
- [ ] ST-014 — Trả hàng & Cấn nợ
- [ ] ST-015 — ADM01 Quản lý Sạp
- [ ] ST-016 — ADM02 Quản lý Nhân viên
- [ ] ST-017 — ADM03 Vai trò & Quyền
- [ ] ST-018 — ADM04 Nhà cung cấp
- [ ] ST-019 — ADM05 Hồ sơ & Form Khách hàng
- [ ] ST-020 — ADM06 Chi tiết & Form Sản phẩm
- [ ] ST-021 — ADM07 Danh mục Lý do
- [ ] ST-023 — AUTH02 Tài khoản của tôi
- [ ] ST-024 — FIN01 Đơn bán, Hủy & Sửa giá
- [ ] ST-025 — FIN02 Phiếu thu & Sửa sai
- [ ] ST-026 — FIN04 Quỹ & Nguồn tiền
- [ ] ST-027 — FIN05 Duyệt kiểm quỹ
- [ ] ST-028 — FIN06 Bàn giao & Trách nhiệm
- [ ] ST-029 — FIN07 Nộp tiền quản lý
- [ ] ST-030 — FIN08 Sổ nợ, Nợ đầu & Điều chỉnh
- [ ] ST-031 — FIN09 Chuyển sổ kỳ kế toán
- [ ] ST-032 — INV01 Tồn đầu, Sổ kho & Lịch sử giữ hàng
- [ ] ST-033 — RPT01 Báo cáo & Xuất CSV
- [ ] ST-034 — NTF01 Hộp thư thông báo
- [ ] ST-035 — NTF02 Tùy chọn thông báo đẩy
- [ ] ST-036 — NTF03 Thông báo tổng Admin
- [ ] ST-037 — NTF04 Trạng thái thông báo
- [ ] ST-038 — SYS01 Bộ trạng thái UI & Toast
- [ ] ST-039 — Sửa phiếu thu (Đổi khách hàng — đủ nợ)
- [ ] ST-040 — Sửa phiếu thu (Đổi khách — vượt nợ sinh hoàn tiền)
- [ ] ST-041 — Chuyển sang quản lý tiền · Bước 1: Chuẩn bị
- [ ] ST-042 — Chuyển sang quản lý tiền · Bước 2: Đóng băng cơ sở cũ
- [ ] ST-043 — Tồn đầu · Bước Xem lại & Xác nhận kiểm đếm
- [ ] ST-044 — Tồn đầu · Kết quả Đã ghi sổ
- [ ] ST-045 — Quản lý kỳ · Kích hoạt / Hủy / Bỏ qua sạp / Chặn đóng kỳ
- [ ] ST-046 — Quản trị · Sửa tài khoản & Đổi sạp
- [ ] ST-047 — Tài khoản cá nhân · Đổi mật khẩu
- [ ] ST-048 — Báo cáo Vận hành chi tiết
- [ ] ST-049 — Nhận hàng theo kế hoạch (Form mở)
- [ ] ST-050 — Nhận hàng theo kế hoạch (Xem lại & Kết quả)
- [ ] ST-051 — Tồn đầu · Drawer Thêm/Sửa 1 dòng
- [ ] ST-052 — Báo cáo Tài chính · Doanh thu
- [ ] ST-053 — Báo cáo Tài chính · Thực thu
- [ ] ST-054 — Báo cáo Tài chính · Công nợ
- [ ] ST-055 — Báo cáo Tài chính · Quỹ tiền mặt
- [ ] ST-056 — Báo cáo Tài chính · Bàn giao - Người giữ tiền
- [ ] ST-057 — Báo cáo Vận hành · Tổng quan
- [ ] ST-058 — Báo cáo Vận hành · Bán hàng
- [ ] ST-059 — Báo cáo Vận hành · Tồn kho
- [ ] ST-060 — Báo cáo Vận hành · Hao hụt
- [ ] ST-061 — Báo cáo Vận hành · Điều chuyển cũ (Lịch sử)
- [ ] ST-062 — Báo cáo · Xuất CSV & Trạng thái Số liệu đã thay đổi
- [ ] ST-063 — Báo cáo · Bộ chọn thời gian 4 chế độ
- [ ] ST-064 — Bàn giao · Hoạt động trong khoảng
- [ ] ST-065 — Tồn kho · Chi tiết biến động lô
- [ ] ST-066 — QA01 · Thông báo tổng — Danh sách
- [ ] ST-067 — QA02 · Thông báo tổng — Soạn
- [ ] ST-068 — QA03 · Thông báo tổng — Xem lại và gửi
- [ ] ST-069 — QA04 · Thông báo tổng — Chi tiết đã gửi
- [ ] ST-070 — QA05 · Trạng thái thông báo — Admin
- [ ] ST-071 — QA06 · Tùy chọn push (8 công tắc)
- [ ] ST-072 — QA07 · Hộp thư — Chi tiết thông báo mở
- [ ] ST-073 — QA08 · Sửa phiếu thu — Form sửa số tiền
- [ ] ST-074 — QA09 · Sửa phiếu thu — Form sửa khách
- [ ] ST-075 — QA10 · Sửa phiếu thu — Preview & Chờ duyệt
- [ ] ST-076 — QA11 · Đảo toàn bộ đơn bán — Modal & Kết quả
- [ ] ST-077 — QA12 · Sửa giá đơn cũ — Form & Preview
- [ ] ST-078 — QA13 · Hồ sơ cũ & Hủy đơn cần đối soát
- [ ] ST-079 — QA14 · Khởi tạo nợ đầu — Form & Xem lại
- [ ] ST-080 — QA15 · Điều chỉnh công nợ — Drawer thật
- [ ] ST-081 — QA16 · Chuyển sang quản lý tiền (3 bước)
- [ ] ST-082 — QA17 · Xác nhận tiền nộp quản lý
- [ ] ST-083 — QA18 · Hủy phiếu nộp chưa giao — Modal
- [ ] ST-084 — QA19 · Bàn giao — Giải quyết trách nhiệm
- [ ] ST-085 — QA20 · Tồn đầu — Nháp, Xem lại & Ghi sổ
- [ ] ST-086 — QA21 · Sổ kho & Lịch sử giữ hàng/hao hụt
- [ ] ST-087 — QA22 · Quản lý kỳ — Tabs mở & Modal
- [ ] ST-088 — QA23 · Nhân viên — Form tạo/sửa tài khoản
- [ ] ST-089 — QA24 · Báo cáo tách bạch & Bộ trạng thái UI
- [ ] ST-090 — Header · Tìm chức năng
- [ ] ST-091 — Header · Thông báo & Tạo mới

- [ ] ST-092 — Thêm sản phẩm mới (Modal), frame mới trên MCP ngày08/12/2026; làm cùng ST-005/ST-020.
