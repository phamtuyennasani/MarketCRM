# Kế hoạch kỹ thuật triển khai CRM và Flutter

- [x] **UI-CUTOVER-SOURCE42 — 08/12/2026:** Thêm bốn frame ST-031/041/042/081 theo MCP mới: chuẩn bị, đóng băng và kích hoạt; ST-031/081 cùng main dùng chung Cutover. Router giữ code/site và sidebar ST-031; khởi tạo nợ đầu đúng đợt/sạp trước hoặc sau kích hoạt, không ép khách chưa khởi tạo thành0. Typecheck/build và toàn bộ frontend268/268kiểm tra đạt; audit91/91source,0pending,0nghiệm thu toàn frame. QA native/bốn cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/cutover-ui-20261208.md). Không backend/API/DB.

- [x] **UI-PURCHASE-CONTEXT41 — 08/12/2026:** Rà mới MCP đủ 7 frame Sáng của nhóm Kế hoạch và phiếu nhập; nguồn không đổi, đã đủ UI/router. Hoàn thiện ST-002 giữ q/site/status/page trong URL, Back/Forward/reload, URL lỗi và đóng xác nhận xóa khi đổi phạm vi. Typecheck/build và 51/51 kiểm tra đạt. Không tăng số màn: 87/91 source, 4 pending, 0 nghiệm thu toàn frame. [Checklist/giới hạn](docs/evidence/purchase-list-context-20261208.md). Không backend/API/DB.


- [x] **UI-SYSTEM-SOURCE40 — 08/12/2026:** Thêm source5frame ST-023/047/038/090/091 theo MCP: form tài khoản chung,6nhóm tổng hợp/15trạng thái UI, Dashboard với search hoặc thông báo mở và mẫu Tạo mới/Giao diện. Header/menu tái sử dụng, không dựng Dashboard mock khác. Password chỉ kiểm constraint rồi xóa input; CSV6nhóm giữ phạm vi và guard snapshot. Typecheck/build,53kiểm tra và7kiểm tra sau guard CSV đạt. Audit87/91source,4pending,0nghiệm thu toàn frame. QA native/5cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/system-views-ui-20261208.md). Không backend/API/DB hoặc đổi mật khẩu thật.

- [x] **UI-NOTIFICATIONS-SOURCE39 — 08/12/2026:** Thêm source11frame ST-034/035/036/037/066–072 theo HTML MCP mới: hộp thư/chi tiết,8tùy chọn push, lượt gửi, kết nối, danh sách/soạn/xem lại/chi tiết thông báo tổng và cấu hình. Nối router/sidebar/header cùng số chưa đọc; đọc không duyệt chứng từ, chưa rõ kết quả giữ cùng request, retry chỉ lỗi cấu hình còn hạn. Typecheck/build,22kiểm tra và11notifications sau guard đạt. Audit82/91source,9pending,0nghiệm thu toàn frame. QA native/11cặp ảnh còn chờ. [Checklist/giới hạn](docs/evidence/notifications-ui-20261208.md). Không backend/API/DB hoặc gửi thông báo thật.

- [x] **UI-OPERATIONS-SOURCE38 — 08/12/2026:** Thêm source 6 frame ST-048/057/058/059/060/061 theo HTML MCP mới: Tổng quan, Bán hàng, Tồn kho, Giá vốn, Hao hụt và Điều chuyển cũ chỉ đọc. Nối router/sidebar Báo cáo, bộ lọc bán/kho độc lập, mốc giá riêng, truy nguyên lô/chứng từ và CSV toàn kết quả. Typecheck/build và46/46kiểm tra đạt. Audit71/91source,20pending,0nghiệm thu toàn frame. QA native và6cặp ảnh còn chờ vì Computer Use dừng do không xác định được URL Chrome. [Checklist/giới hạn](docs/evidence/operations-ui-20261208.md). Không backend/API/DB.

- [x] **UI-PURCHASE-RECHECK37 — 08/12/2026:** Rà mới MCP đủ 7 frame Sáng Kế hoạch và phiếu nhập; SHA256 khớp, không có frame thiếu UI/router hoặc thiết kế mới. Chạy lại 49/49 kiểm tra purchase/router và typecheck/build đạt. Không thay source giao diện đã đủ; lưu manifest/checklist. QA và ảnh mới chờ vì Computer Use dừng do không xác định được URL Chrome. [Bằng chứng](docs/evidence/purchase-mcp-audit-20261208.md). Không backend/API/DB.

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

- [x] **UI-INVENTORY-GROUP22 — 08/12/2026:** đọc4frame MCP ST-008/012/013/065; dựng tổng quan/FIFO, phân bổ điều chỉnh, lịch sử bất biến/tham chiếu và14nhóm biến động lô; nối sidebar/router/context. Fixture gram nguyên17lô/12cặp khớp1.797,5kg; không điều chuyển hoặc ghi DB. Build/typecheck+24kiểm tra đạt,13inventory chạy lại sau chỉnh cuối; Chrome lọc/rỗng/giảm/tăng có căn cứ/tham chiếu/1280,13ảnh gồm4cặp nguồn/CRM. Audit25source/91,66pending, chưa nâng nghiệm thu100%. [Bằng chứng](docs/evidence/inventory-ui-20261208.md).

- [x] **UI-CASH-GROUP21 — 08/12/2026:** đối chiếu MCP5frame ST-007/027/029/082/083; KPI/tra cứu, duyệt kiểm quỹ, nhận/hủy tiền nộp theo context, guard quyền/sạp/người nhận/ca/snapshot và trạng thái phiên. Nối sidebar/router; không sửa quỹ/ghi sổ. Build/typecheck+25kiểm tra đạt, Chrome lọc/rỗng/trả đếm lại/nhận thiếu/hủy/readonly và16ảnh gồm5cặp nguồn/CRM. Audit21source/91,70pending; nghiệm thu100% còn mở. [Bằng chứng](docs/evidence/cash-ui-20261208.md).

- [x] **UI-PURCHASE-FOLLOWUP20 — 08/12/2026:** tải lại cả7nguồn MCP, không có frame/route còn thiếu trong nhóm. Kiểm Chrome thêm/sửa/xóa dòng nháp, phát hành, Direct thành công và chốt2dòng; bổ sung dialog xem lại giá từng dòng, lưu đúng giá đã xem, đóng context khi đổi phiếu/bộ lọc. Build/typecheck và31kiểm tra phiếu nhập đạt; thêm4ảnh. [Bằng chứng/phạm vi](docs/evidence/purchase-followup-20261208.md). Không nâng nghiệm thu100%, không backend/API/DB.

- [x] **UI-CUSTOMER-GROUP19 — 08/12/2026:** đọc MCP ST-006/ST-019, dựng danh sách/KPI/profile/sổ nợ chỉ đọc và form tạo/sửa/trùng SĐT, null khác0, guard unique/duplicate/version và metadata-only; nối `/customers` và `/customers/details/:id?` vào sidebar/router. Build/typecheck+23kiểm tra đạt,12customer chạy lại sau sửa; Chrome tìm/lọc sạp/duplicate/tạo/sửa/Hủy,2cặp ảnh vàdesktop1280. Audit16source/91,75pending, không nâng nghiệm thu100%. [Bằng chứng](docs/evidence/customers-ui-20261208.md).

- [x] **UI-PURCHASE-QA18 — 08/12/2026:** đối chiếu lại bảy nguồn MCP và chụp bảy cặp Stitch HTML/CRM; kiểm URL/CTA, required, nhận một phần/xem lại/kết quả, trùng lần giao, đóng thiếu giữ lượng, desktop1280/rộng. Chỉnh bảng nhận/panel đóng thiếu/tiêu đề/focus lỗi, toast trên native dialog và sau điều hướng; kết quả ST-050 gắn đúng review/phiếu. Build/typecheck +64 kiểm tra cũ và1 regression mới đạt qua hai lượt. Checklist triển khai nhóm đã cập nhật, nghiệm thu100% toàn frame còn mở. [Bằng chứng](docs/evidence/purchase-complete-20261208.md).

- [x] **UI-PRODUCT-GROUP17 — 08/12/2026:** ST-005 danh sách/KPI; ST-020 form chi tiết; ST-092 modal thêm mới theo MCP, ảnh đúng SHA, chọn/upload preview local, required/trùng/stale và trạng thái. Catalog nối bộ chọn phiếu nhập, giữ snapshot đã nhận; router/quick create dùng URL thật. Build/typecheck +62test đạt, audit14source/91; browser/cặp ảnh/fullframe còn chờ. [Chi tiết](docs/design/products-20261208.md).

- [x] **UI-PERIOD-QA16 — 08/12/2026:** browser mock tạo/kích hoạt/hủy/skip/close; lịch sai/đúng/select bàn phím; desktop1280/rộng,3cặp ảnh MCP HTML–CRM và ảnh sau hoàn tất. Sửa nhãn readonly/đã đóng, format ngày và breadcrumb; build/typecheck mới,17router/render rồi6period-render đạt. Chưa chứng nhận100% mọi trạng thái/focus/reduced motion. [Bằng chứng](docs/evidence/business-periods-ui-20261208.md).

- [x] **UI-PERIOD-GROUP15 — 08/12/2026:** ST-004/ST-087 danh sách kỳ/form nháp/participant, ST-045 bốn card thao tác theo MCP mới; nhãn ngày ca, date+1ngày/mã/trùng lịch, guard mock activate/cancel/skip/close/version, context router chỉ đọc. Build/typecheck +52test đạt, audit91frame Sáng↔91route (11source/80pending). Browser/ảnh toàn frame còn chờ. [Chi tiết](docs/design/business-periods-20261208.md).

- [x] **UI-PURCHASE-PRICING14 — 08/12/2026:** nhóm Kế hoạch/Phiếu nhập thêm ST-003 Chờ chốt giá theo HTML MCP mới, bảng gom sản phẩm/giá hàng loạt/lịch sử, chọn và lọc, xác nhận/snapshot, nối sidebar/chi tiết. Build/typecheck +40test đạt. Source5frame nhóm tải lại SHA trùng; browser/cặp ảnh còn chờ. [Đặc tả](docs/design/purchase-pricing-20261208.md).

- [x] **UI-PURCHASE-GROUP13 — 08/12/2026:** đọc lại5frame ST-009/010/011/049/050 từ MCP, cập nhật tạo/chi tiết và thêm Direct/nhận/xem lại-kết quả. Form chung, mã/NCC theo dòng/giá tùy chọn, chống trùng, giải trình thừa, snapshot và xác nhận mock không cộng đôi; router/context/history. Build/typecheck +35test đạt. Browser/cặp ảnh/fullframe còn chờ. [Đặc tả](docs/design/purchase-group-20261208.md).

- [x] **UI-ST002-SPACING12 — 08/12/2026:** theo ảnh KH, tăng khoảng cách giữa cột Dự kiến/Nhận và Chốt cước thành44px qua padding hai phía, nới cột cước16%, giữ canh header/body. Chỉ CSS; browser sau chỉnh chưa chốt.

- [x] **UI-ST002-STITCH11 — 08/12/2026:** lấy lại frame ST-002 qua MCP, dựng KPI phẳng/bảy cột mới/NCC theo mặt hàng/tiến độ cước từng dòng, 5 phiếu và số trang. Giữ5 trạng thái/quyền xóa-sửa-đóng thiếu, nối Sửa/Phát hành đúng phiếu mock; build/typecheck/test dữ liệu-router-render đạt. Chưa tick toàn màn trước browser/cặp ảnh. [Nguồn/khác biệt có chủ ý](docs/design/stitch-ST-002-refresh-20261208.md).

- [x] **UI-PURCHASE-FORMS10 — 08/12/2026:** tách chín cột/ngày giao, mũi tên select bên phải; tạo phiếu nhiều NCC theo dòng với ngày thư viện/xem lại/lưu mock/router; chi tiết sáu cột và tiến độ ST-010. KH chốt năm trạng thái, chỉ Nháp/Chờ nhận được sửa-xóa; Nhận thiếu có form Đóng thiếu giữ nguyên lượng. Build/typecheck + 24 test đạt, frontend phiên; chưa nối backend hoặc nghiệm thu toàn frame. [Đặc tả](docs/design/purchase-ui-20261208.md).

- [x] **UI-PURCHASE-EDIT09 — 07/12/2026:** chưa nhận được xóa phiếu/thêm-sửa-xóa sản phẩm; đã nhận chỉ xem ở danh sách và cập nhật giá bán/vốn trong chi tiết. Có xác nhận, select tìm kiếm, kiểm số lượng/giá, state phiên minh họa dùng chung và guard trước lệnh. Build/typecheck + test dữ liệu/guard/render theo hai trạng thái đạt; chưa gọi backend, chưa nghiệm thu toàn màn. [Ma trận](docs/design/ST-010-purchase-details-ui.md).

- [x] **UI-PURCHASE-DETAIL08 — 07/12/2026:** bỏ Dòng hàng/bảng bung trong ST-002; mỗi phiếu mở ST-010 read-only theo code với sáu cột KH yêu cầu, giá nhập/bán trống. Trạng thái danh sách/chi tiết/lọc còn Mới tạo/Đã nhận hàng. Source UI-only; không tick workflow ghi/close-short hoặc toàn màn. [Thiết kế](docs/design/ST-010-purchase-details-ui.md).

- [x] **UI-ST002-LIST07 — 07/12/2026:** theo KH, bảng chính đúng bảy cột (Mã/Lần giao, Sạp, Dự kiến/Thực nhận, Trạng thái, Chốt cước bán, Chốt cước vốn, Thao tác); cước là Đã chốt/Chưa chốt. Dữ liệu dòng hỗ trợ nhiều sản phẩm/NCC, tìm kiếm/chi tiết dòng, không đặt NCC đại diện cả phiếu. KPI gọn24px/icon26px/min116px. Build/typecheck + 6 test ST-002 đạt; chỉ source UI, chưa nghiệm thu toàn màn hoặc nối backend. [Thiết kế cập nhật](docs/design/ST-002-multi-supplier.md).

- [x] **UI-ST002-KPI — 07/12/2026:** theo yêu cầu KH làm nổi bật bốn KPI: số Inter34px/700, đơn vị nhỏ, icon nền màu/viền trên theo trạng thái, caption tách cấp, nhấn đỏ nhẹ Nhận thiếu. Giữ bốn cột full width và giá trị theo bộ lọc. Typecheck/build đạt; chưa nghiệm thu toàn ST-002.

- [x] **UI-FRONTEND-ROUTES — 07/12/2026:** Vue Router4 cho entry UI-only theo KH; URL gốc `/dashboard`, `/purchase-plans` và 88 route dự kiến khác; sidebar/header/các link Dashboard/ST-002 đi router, có context phiếu, Back/Forward, mở trực tiếp/reload và fallback không tìm thấy. Typecheck/build + 33 test đạt. [Danh mục](docs/crm-frontend-routes.md). Chưa nối backend hoặc chứng nhận các màn chưa dựng.

- [x] **UI-ST002-SIDEBAR — 07/12/2026:** mở sẵn nhóm Kho & Nhập hàng để thấy mục Kế hoạch & Phiếu nhập; click chuyển ST-002 ngay, đồng bộ hash/active/breadcrumb, Back/Forward dùng cùng điều hướng. Typecheck/build đạt; browser cuối còn chờ.

- [x] **UI-ST002-SOURCE — 07/12/2026:** dựng ST-002 bản Sáng UI-only từ HTML Stitch MCP mới (1440×1024), dùng chung shell/Inter, 14 phiếu minh họa, bốn KPI, lọc tìm kiếm không dấu/Sạp/trạng thái, phân trang và trạng thái rỗng. Điều hướng ST-001/ST-002 có hash/back/forward. Typecheck/build + 25 test đạt; browser và ảnh đối chiếu mới còn chờ, chưa nghiệm thu ST-002.

- [x] **UI-DASH-CASH06 — 07/12/2026:** Thực thu có Tổng hợp/Theo sạp, bảng thu bán/thu nợ/tổng thực thu/chi hoàn và tổng cộng. Theo cùng khoảng ngày ca + sạp, chi hoàn tách khỏi tổng thu; khi một trong hai box mở bảng thì xếp hàng riêng full width. Typecheck/build + 22 test đạt, browser cuối còn chờ; dữ liệu minh họa, chưa nối backend.

- [x] **UI-DASH-LAYOUT05 — 07/12/2026:** bỏ stretch/space-between làm giãn box Thực thu; khi xem dư nợ Theo sạp, hai box xếp thành các hàng full width riêng, Thực thu cao theo nội dung. Tổng hợp giữ hai cột căn đầu. Build/typecheck đạt; trực quan Chrome cuối chưa xác nhận.

- [x] **UI-DASH-DEBT04 — 07/12/2026:** Biến động dư nợ theo ngày ca đang xem và bộ lọc Sạp; chọn nhiều ngày dùng ngày cuối, không cộng số dư. Có Tổng hợp/Theo sạp với bảng đối soát năm chỉ tiêu và tổng cộng. Typecheck/build + 18 test đạt; chưa nối backend, chưa xác nhận browser cuối/toàn ST-001. [Quy tắc](docs/dashboard-time-scope.md).

- [x] **UI-DASH-REVIEW03 — 07/12/2026:** source tiến độ chốt ca lấy đúng ngày đang xem và sạp đã chọn, khoảng nhiều ngày dùng ngày cuối và ghi rõ ngày; không dùng snapshot ngày khác khi thiếu dữ liệu. Thêm ẩn/hiện từng line, giữ lựa chọn giữa Tuần/Tháng/Quý và cân padding liên kết cả bốn KPI. Typecheck/build + 13 test đạt; browser cuối còn chờ, chưa nghiệm thu toàn ST-001. [Chi tiết](docs/implementation-progress.md).

- [x] **UI-DASH-TREND02 — 07/12/2026:** source biểu đồ Tuần/Tháng/Quý độc lập với bộ lọc Dashboard, một line tổng hệ thống và mỗi sạp một line; tổng được cộng từ các sạp theo cùng ngày/nhóm tuần. Xem [quy tắc](docs/dashboard-time-scope.md). Chưa nối backend hoặc đóng nghiệm thu toàn ST-001.

**Vòng UI đang thực hiện:** [kế hoạch giao diện Stitch mới](PLAN_GIAO_DIEN_CRM_STITCH.md) theo dõi source foundation/ST-001 đang review và checklist nghiệm thu mới; dữ liệu fixture, chưa nối backend. [Phạm vi thời gian Dashboard](docs/dashboard-time-scope.md) thay các nhãn “kỳ” cũ tại Dashboard.

**Quyết định KH mới nhất 07/12/2026:** [ngày ca](docs/crm-business-day.md) lấy ngày bắt đầu: 16h 07/12 đến sáng 08/12 là ca ngày 07/12. Nhãn chính/bộ lọc/biểu đồ dùng ngày ca; giữ timestamp mở/đóng và mốc tồn thực tế. Giai đoạn này dựng UI trước, chưa nối backend; làm sidebar/header tái sử dụng trước rồi tuần tự từ ST-001. Font CRM mới là **Inter cho chữ và số**, lịch dùng thư viện có khoảng Từ ngày–Đến ngày. Các hướng dẫn cũ khác với quyết định này nhường ưu tiên cho yêu cầu mới; tick lịch sử không chứng nhận vòng làm lại.

**Kiến trúc đích được người dùng xác định ngày 04/12/2026, cập nhật 05/12/2026: Backend Laravel · CRM Laravel Inertia + Vue · app mobile Flutter.** Đọc [kiến trúc và kế hoạch chuyển tiếp](docs/architecture-laravel-vue-flutter.md) trước khi giao việc. Laravel sở hữu domain, phân quyền, transaction, ledger và API; Vue là giao diện quản lý văn phòng; Flutter là giao diện tác nghiệp tại sạp. Người dùng giao dựng trước đăng nhập/quên mật khẩu bằng Inertia 3 + Vue 3, Vite/TypeScript và CSS xanh trầm riêng theo Stitch trong `backend/`; không dùng UI kit, Vue Router hoặc Pinia riêng cho lát cắt này. Web dùng session guard `web` + CSRF. Giữ Office REST `/api/office/v1/*` (177 operation) và mobile `/api/v1/*` (210 operation, PAT/AuthDevice). UI legacy đã thu hồi; các màn nghiệp vụ CRM, deployment production và Flutter còn chờ, kiểm chứng auth riêng ở checklist `UI-AUTH`.

**Trả hàng đã chốt: ưu tiên cấn nợ, dư hoàn tiền mặt, lưu lịch sử CRM.** Laravel tính giá trị hàng trả R của đúng dòng/kg, nợ hiện tại D của đúng khách tại sạp bán gốc, C = min(R, D), F = R − C, nợ sau = D − C. Nhân viên đủ quyền xử lý trên Flutter tại sạp gốc, không chờ Admin thường lệ; CRM quản lý/tra cứu/đối soát lịch sử. Backend đã có contract/action/migration `DEBT_FIRST`, tách hồ sơ cũ `LEGACY_MANUAL_SPLIT` và không tự xử lý dữ liệu cũ. Đối chiếu/kiểm chứng hiện hành theo checklist ALIGN bên dưới, không dùng kết quả policy cũ hoặc việc sửa tài liệu để đóng nghiệm thu mới. [Quy tắc hiện hành](docs/crm-counter-returns.md).

**Cách đọc phần kỹ thuật cũ:** B01–B25, source path `app/Livewire`, Blade/Flux, bootstrap starter, bảng route và lệnh test Livewire/Dusk bên dưới là baseline/mapping triển khai cũ. Chúng giúp xác định domain, quyền và bằng chứng cần chuyển tiếp; không phải hướng dẫn xây CRM Vue hoặc bằng chứng Vue đã hoạt động. Giữ nguyên ID, trạng thái và thứ tự 278 checkbox (Flutter 68), B **210/278**, RW **13/46**, Flutter **0/68**. Trước khi tiếp tục phải ánh xạ từng mục còn áp dụng sang target và ghi tiêu chí mới; không chạy lại bootstrap hoặc tick thêm vì đã cập nhật tài liệu.

**Checkpoint frontend legacy đầu ngày 04/12/2026 (lịch sử trước khi thu hồi UI):** Giữ baseline lịch sử RW **13/46** của phạm vi cũ: đã có [DESIGN.md](DESIGN.md), năm prototype, foundation và pilot tồn kho gộp theo sản phẩm/sạp. Bằng chứng sandbox của checkpoint trước khi dừng: inventory35tests/375assertions; presentation4/52; signed-snapshot/office guards6/69; native2/421 với117ảnh vai trò/theme/viewport, chưa tính các pilot đang làm dở. Rollout mới giới hạn sandbox, chưa chuyển mặc định toàn CRM; UI dở chưa nghiệm thu. RW00.04/05 runtime matrix, RW02 gallery/QA và các pilot RW04 còn mở, không tiếp tục code trong lượt rà soát này. Không thay B210/278 hoặc Flutter0/68; không coi bản rà soát là người dùng đã duyệt mọi đề xuất UI. [Bằng chứng checkpoint](docs/evidence/CRM-office-foundation-20261204.md).

**Lịch sử lập kế hoạch trước triển khai, ngày 04/12/2026:** theo [plan RW00–RW11](PLAN_VIET_LAI_GIAO_DIEN_CRM.md) và [design brief](docs/crm-ui-rebuild/design-brief.md), hướng sáng, tinh gọn, xanh trầm đã được người dùng chọn. Khi đó đã hoàn thành lập kế hoạch, audit source và brief (3/46 mục RW), chưa triển khai UI mới; điểm tiếp tục khi đó là RW00.03. Đây là mốc lịch sử, không thay trạng thái RW hiện hành ở đầu tài liệu. Checklist UI riêng không đổi checkbox nghiệp vụ B01–B25 (210/278) hoặc Flutter (0/68), không dùng UI00–UI16 cũ làm bằng chứng hoàn thành. B20.01 thuộc phạm vi Flutter riêng. [Bằng chứng lập plan](docs/evidence/CRM-ui-rebuild-plan-20261204.md).

**Lịch sử ảnh demo 04/12/2026:** [3 concept desktop](docs/crm-ui-rebuild/concepts/20261204/README.md) được tạo để người dùng xem trước. Tại mốc này chưa phê duyệt hoặc code UI, RW là 3/46 và B01–B25 là 210/278; đây không phải trạng thái triển khai hiện hành. [Bằng chứng](docs/evidence/CRM-ui-concepts-20261204.md).

**Lịch sử chốt cách xem tồn 04/12/2026:** danh sách gộp theo sản phẩm/sạp, cộng các lô trước phân trang; 100 kg lô A + 100 kg lô B → một dòng Tồn 200 kg, chi tiết mới xem lô. Tại mốc sửa brief/plan và [ảnh demo v2](docs/crm-ui-rebuild/concepts/20261204/02-ton-kho-v2.png) chưa sửa query/UI, RW là 3/46 và B là 210/278. Pilot triển khai sau đó thuộc checkpoint legacy 13/46 ở đầu tài liệu. [Bằng chứng](docs/evidence/CRM-stock-grouped-design-20261204.md).

**Phân luồng hiện hành từ 04/12/2026:** Admin CRM quản lý toàn bộ sạp, tra cứu, phê duyệt, nhập kho trực tiếp và điều chỉnh tồn có chứng từ/lịch sử/ghi chú theo [phạm vi Admin đã chốt](docs/crm-admin-scope.md) và [ma trận](docs/crm-office-workflow.md). Nhân viên và trưởng sạp mỗi người đúng một sạp tác nghiệp; bán hàng và vận hành tại sạp qua Flutter/API. Các checkbox B01–B19 bao gồm backend/API, không yêu cầu mở POS trên CRM. Backend hiện có action/API riêng cho nhập kho/điều chỉnh Admin và ràng buộc nhân viên một sạp; kiểm hồi quy theo checklist ALIGN, không lấy guard hoặc UI cũ làm bằng chứng. Các kết quả web cũ là lịch sử; [bằng chứng phân luồng trước quyết định Admin](docs/evidence/CRM-office-channel-20261204.md) chỉ chứng minh phạm vi khi chạy. Flutter giữ 0/68.

**Sạp độc lập, phạm vi mới nhất:** theo [quyết định bỏ điều chuyển hàng giữa sạp](docs/crm-independent-sites.md), mỗi sạp nhập, giữ lô/tồn và bán riêng; sản phẩm/NCC/khách sỉ dùng danh mục chung. Loại điều chuyển, xuất/nhận chuyển, trả nguồn, bù hai đầu và TRANSIT khỏi phạm vi triển khai tiếp theo của CRM, Flutter/API và tác vụ nền, kể cả Admin close/apply/cancel. Không mở lại theo B09/B10 hoặc bằng chứng cũ. Mỗi nhân viên dùng app tại một sạp; FIFO chỉ lấy SELLABLE của sạp đó. Không dùng hai phiếu điều chỉnh tăng/giảm, đổi sạp lô/chứng từ hoặc phiếu nhập giả để lách điều chuyển. Nhập NCC và bàn giao tiền vẫn giữ theo quyền/kênh; khách trả/hoàn ưu tiên cấn nợ tại sạp gốc, dư hoàn tiền mặt và lưu lịch sử CRM.

**Trả/hoàn — cấn nợ trước:** theo [quy tắc KH đã chốt](docs/crm-counter-returns.md), nợ D là số dư đã xác minh hiện tại của khách/sạp bán gốc, gồm nợ từ đơn khác tại cùng sạp; không lấy nợ sạp khác hoặc cap theo nợ/tiền đã trả lúc mua của đơn. Laravel tự chia C=min(R,D), F=R−C; không nhập tay, chia tỷ lệ thanh toán hoặc gán thu nợ cũ ngược về đơn. Ghi cố định R/D trước/C/F/D sau và liên kết kho/doanh thu/sổ nợ/nghĩa vụ; chỉ phiếu chi xác nhận thực giao mới là tiền đã hoàn. Giữ quyền/sạp/version/idempotency/quỹ, không auto-approve/pay hoặc tính lại hồ sơ cũ khi đổi plan.

Giữ nguyên mã và trạng thái checkbox B/RW cùng **B 210/278, RW 13/46, Flutter 0/68 làm baseline lịch sử của phạm vi cũ**, không phải tiến độ hoặc mẫu số phạm vi mới; chưa tự tính mẫu số thay thế. Bằng chứng cũ chỉ chứng minh revision/phạm vi đã chạy, không chứng minh yêu cầu Admin, sạp độc lập, giao diện mới hoặc Flutter đã đạt. Danh mục/tiêu chí hiện hành được đối chiếu ở checklist ALIGN và các phần ghép tại mục 7.1–7.2 trước nghiệm thu client. Tồn đầu vẫn được lập/ghi sổ trên CRM; admin nhập kho trực tiếp và điều chỉnh tồn độc lập có chứng từ; nộp tiền giữ confirm/cancel đúng ACL. Ngoại lệ nhập/điều chỉnh kho chỉ dành cho admin, không mở POS hoặc thu/chi khách trên CRM cho nhân viên/trưởng sạp.

Nếu có ledger/chứng từ/TRANSIT điều chuyển cũ, giữ nguyên lịch sử và lập audit/phương án chuyển tiếp riêng trước rollout; chưa kết luận dữ liệu thực tế có hay không. Không xóa, đưa về 0, tự nhận/đóng/bù hoặc bỏ lượng cũ khỏi đối chiếu. Khả năng đọc lịch sử đúng quyền phải được chốt trong contract, không khôi phục lệnh ghi điều chuyển.

Phiên bản 1.6 và checkpoint 02–03/12/2026 là baseline lịch sử của Laravel/Livewire/Blade/Tailwind/MySQL; target mới là Laravel backend, Vue.js CRM và Flutter mobile theo [kiến trúc hiện hành](docs/architecture-laravel-vue-flutter.md). Căn cứ nghiệp vụ giữ 149 mã AC/CN/MB/NT để truy vết, không đồng nghĩa toàn bộ ca cũ còn áp dụng. B01–B19 và G-KHO/G-CRM từng đạt local tại revision lịch sử; phải thiết kế tích hợp Vue, ánh xạ scope và nghiệm thu lại phần còn áp dụng trước B20–B25. Không tiếp tục B09/B10/B21.06; trả/hoàn cần contract/bằng chứng mới theo cấn nợ trước. [Kế hoạch nghiệp vụ](PLAN_CRM_FLUTTER.md).

Phạm vi tiếp theo hoàn thiện backend/API cho kho riêng từng sạp, bán, giá, thu chi, công nợ, chốt/bàn giao tiền và báo cáo; CRM cung cấp màn quản lý, tra cứu và phê duyệt trong phạm vi đó. Mốc G-KHO kiểm chứng nền kho, G-CRM kiểm chứng CRM văn phòng và backend/API theo từng kênh. Sau G-CRM mới tạo dự án Flutter và tích hợp điện thoại Android, iPhone, iPad, offline và push.

## 0. Cách giao checklist cho AI coding

Dùng [prompt bàn giao](PROMPT_AI_CODING_CRM_FLUTTER.md) để bắt đầu hoặc tiếp tục. Checklist B01–B25 cho backend/API, CRM quản lý và Flutter nằm ở mục 5 và 6 của tài liệu này; checklist viết lại giao diện RW00–RW11 nằm riêng trong [plan giao diện](PLAN_VIET_LAI_GIAO_DIEN_CRM.md). Hai checklist có phạm vi độc lập, không chuyển tick hoặc cộng tổng cho nhau. Các tổng và trạng thái hiện có là baseline lịch sử; mục bị loại vẫn giữ ID/tick để truy vết, không trở thành việc phải triển khai hoặc điều kiện mở lại tính năng. [Bảng tiến độ](docs/implementation-progress.md) ghi trạng thái từng bước, việc bị chặn và mục tiếp theo. [Bảng nghiệm thu](docs/acceptance.md) có đủ 149 mã để gắn test và bằng chứng thực chạy.

**Đọc bắt buộc khi tiếp tục:** [kiến trúc Laravel–Vue–Flutter](docs/architecture-laravel-vue-flutter.md) và [đặc tả Laravel, mục 0](docs/CRM_LARAVEL_IMPLEMENTATION.md#0-hướng-triển-khai-laravel-và-crm-vue). Mục 1–6 cũ của đặc tả là bản đồ source/route/test Livewire để chuyển tiếp, không là hướng dẫn bootstrap hoặc viết giao diện Vue. Giữ 25 bước/278 checkbox làm lịch sử, ánh xạ tiêu chí mới trước khi code.

Nếu mô tả UI hoặc kịch bản web lịch sử còn yêu cầu POS trên CRM, áp dụng [phạm vi Admin hiện hành](docs/crm-admin-scope.md) và [ma trận phân luồng](docs/crm-office-workflow.md). Admin được nhập kho trực tiếp và điều chỉnh tồn có chứng từ; nhân viên/trưởng sạp không được dùng ngoại lệ đó để bán, nhận/xuất, thu tiền, nhập kiểm kê hoặc mở/chốt ca trên web. Giữ action/API của nghiệp vụ còn áp dụng cho Flutter; điều chuyển bị loại ở mọi kênh, không hướng người dùng sang app để thực hiện; kiểm actor, quyền, sạp và từng public method thay vì chặn blanket mọi lệnh nhận kho hoặc phục hồi toàn bộ form tác nghiệp cũ.

### 0.1 Quy tắc thực hiện

1. Đọc yêu cầu mới nhất của người dùng, plan nghiệp vụ, quy ước kỹ thuật ở mục 1–3, đặc tả Laravel và bước sẽ làm. Báo cáo tester cùng đề xuất cũ dùng để hiểu nguyên nhân, không thay quy tắc đã tích hợp trong plan gốc 1.9.
2. Kiểm tra source và git status thực tế trước khi code. Nếu đã có phần triển khai, đối chiếu với checklist rồi tiếp tục từ mục còn thiếu. Giữ các thay đổi đang có của người dùng.
3. Mỗi dòng có mã Bxx.yy là một đầu việc độc lập để theo dõi. Chỉ đổi [ ] thành [x] khi đã có file hoặc hành vi yêu cầu và kiểm tra tương ứng đạt. Không tick toàn bộ bước chỉ vì đã tạo khung thư mục.
4. Đợt CRM/backend làm schema/ràng buộc → action → API/Policy/Resource → màn CRM tra cứu/quản lý được phép → test theo kênh → tài liệu. Nghiệp vụ tại sạp được kiểm qua action/API, không thêm bước nhập giao dịch trên CRM. Đợt app làm API client → state/repository → màn hình Flutter → offline/push → test thiết bị. B01–B19 không tạo scaffold, source, CI mobile hoặc luồng native; chỉ chuẩn bị hợp đồng API cho app.
5. Code đi theo phụ thuộc mục 4. G-KHO tại B12 phải đạt trước phần tiền; G-CRM tại B19 phải đạt trước B20. CRM được kiểm tra bằng trình duyệt/API và gateway fake, không phụ thuộc app, APNs, signing hoặc máy di động. Trong đợt app, thiếu các đầu vào đó ghi CHO_XAC_MINH và tiếp tục phần độc lập; G-APP tại B25 vẫn cần kiểm tra thật.
6. Khi một checkbox không thể hoàn thành, ghi nguyên nhân cụ thể, phần đã code, dữ liệu/công cụ còn thiếu và đầu việc có thể tiếp tục trong bảng tiến độ. Chỉ hỏi người dùng khi thiếu quyết định nghiệp vụ hoặc đầu vào không thể lấy từ repository/môi trường.
7. Kết thúc mỗi bước hoặc phiên làm việc bằng cập nhật checkbox, trạng thái AC/CN/MB/NT, file bằng chứng và mã việc tiếp theo. Báo kết quả lệnh thực chạy, kể cả lỗi hoặc mục chưa chạy.

### 0.1.1 Yêu cầu Admin, sạp độc lập và trả hàng cấn nợ trước

[Phạm vi Admin và tiêu chí nghiệm thu](docs/crm-admin-scope.md) là chuẩn nghiệp vụ. Backend có implementation cho các nhóm dưới đây; checklist ALIGN theo dõi kiểm chứng hiện hành riêng. Giữ checkbox B/RW lịch sử, không coi tick cũ là bằng chứng cho quyết định mới.

- **B03/RW05–RW09 — quản lý sạp:** bốn sạp là dữ liệu/phạm vi ban đầu, không phải giới hạn cứng. Admin tạo/sửa/quản lý trạng thái sạp; sạp mới phải xuất hiện đúng trong phân quyền, phân công, bộ lọc và báo cáo động theo quyền, tham gia kỳ đúng trạng thái. Giữ quy trình tồn đầu/READY trước vận hành; không tự ghi tồn đầu, mở/chốt ca hoặc chuyển READY thay người có quyền chỉ để sạp mới xuất hiện trong UI.
- **B03/B20 — một nhân viên một sạp:** áp dụng cả staff và leader; admin quản lý toàn bộ sạp. Source giữ `User::sites()`/`user_sites` cho Admin nhiều sạp; `StaffSitePolicy` ràng buộc nhân viên/trưởng sạp đúng một sạp hoạt động và auth trả `single_site_required`/`assigned_site_id`. Lựa chọn đơn của UI sẽ được tích hợp khi dựng Vue/Flutter. Chuyển sạp lưu lịch sử cũ/mới, admin/thời gian/ghi chú và thu hồi phiên/quyền cũ; thêm role không được lách giới hạn khi tác nghiệp với tư cách nhân viên. Kiểm dữ liệu 0 hoặc nhiều sạp trước khi chuyển, không tự chọn/xóa phân công hoặc thêm unique `user_id` toàn cục làm mất phạm vi admin.
- **B05/RW07 — admin nhập kho trực tiếp:** cần luồng phiếu nhập theo sạp/NCC, nhiều dòng sản phẩm, lượng, giá vốn và giá bán dự kiến theo dòng/lô; giá vốn null khác 0, sửa giá có lịch sử, không đổi đơn cũ. Nháp chưa tăng tồn; xác nhận mới ghi chứng từ/lô/ledger/audit đúng một lần. Chống nhận trùng cùng lần nhập giữa CRM và Flutter bằng định danh nghiệp vụ, không chỉ request key riêng từng thiết bị. `PostAdminDirectReceipt`/Office API phân loại actor: Admin hợp lệ, staff/leader bị từ chối; route/public method/snapshot UI legacy đã thu hồi. Không buộc admin mở/chốt ca POS; source ghi theo mốc quản lý riêng và kiểm sạp sẵn sàng/COUNTING, cần đối chiếu cutoff/ca đã khóa trong hồi quy, không dùng ca giả hoặc bỏ khóa. Domain/schema đã có, kiểm chứng theo revision hiện hành và ALIGN; không suy hoàn tất từ form nhận cũ.
- **B07/RW06 — admin điều chỉnh tồn độc lập:** chứng từ có sạp, sản phẩm/lô/SELLABLE-HOLD, số trước/chênh/sau, actor/thời gian, lý do/ghi chú bắt buộc; phân bổ đủ chênh lệch theo lô, không tự đổi FIFO hoặc gồm TRANSIT. Ghi event/movement/balance/audit nguyên tử, khóa version, không âm tồn/ghi lặp hoặc sửa số dư trực tiếp; sai số cần xem lại, sửa sai bằng chứng từ điều chỉnh bù/đảo liên kết trong cùng sạp, không tăng/giảm hai sạp để chuyển hàng. `InventoryAdjustment` vẫn thuộc kiểm kê; luồng quản lý độc lập dùng `AdminStockAdjustment` + `PostAdminStockAdjustment`, nguồn `ADMIN_STOCK_ADJUSTMENT`, bắt `source_basis` cho tăng tồn, sạp sẵn sàng và không COUNTING. Không nới proof kiểm kê hoặc buộc mở/chốt ca; cập nhật báo cáo, lịch sử/liên kết, đối chiếu và hồi quy. Nhập kho/điều chỉnh không tự tạo doanh thu hoặc dòng tiền.

- **B09/B10/B21.06/RW06.03–.04 — ngoài phạm vi mới:** giữ nguyên ID/trạng thái và bằng chứng lịch sử; không triển khai, nhân rộng menu, pilot, thông báo hoặc QA luồng điều chuyển. Writer API/domain cũ đã từ chối `410 INTER_SITE_TRANSFER_DISABLED`, kể cả Admin; giữ audit route/action/job/import/retry và không phục hồi snapshot legacy; kiểm tồn/FIFO/nhập và điều chỉnh không vượt sạp. Kiểm hồi quy writer bị chặn và lịch sử còn đọc theo checklist ALIGN, không dùng test chuyển thành công cũ.

- **B08/B16/B21/B22/RW07–RW08 — trả/hoàn cấn nợ trước:** giữ ID/tick/evidence baseline; đối chiếu contract/ACL hiện có và tiêu chí theo C=min(R,D), F=R−C. Flutter nhân viên đủ quyền nhận từng sản phẩm/kg tại sạp bán gốc và xác nhận không chờ Admin thường lệ; Laravel kiểm nguồn/lũy kế/quyền/nợ/version và ghi nhất quán. CRM đọc R/D trước/C/F/D sau, chứng từ nợ/chi thực tế/lịch sử và báo cáo. Backend đã có `DEBT_FIRST` và migration chính sách; audit pending/đã ghi trước phương án chuyển tiếp, không tự duyệt/chi/tính lại record cũ. Vue/Flutter chưa có màn nhận trả/lịch sử để nghiệm thu.

### 0.1.2 Checklist ALIGN — đối chiếu backend với plan ngày 05/12/2026

Checklist này theo dõi riêng đợt bảo trì backend/contract hiện hành, không cộng vào **B 210/278**, **RW 13/46** hoặc **Flutter 0/68**. Giữ ô chưa đánh dấu cho tới khi có implementation và kiểm chứng đúng revision; kết quả lệnh, lỗi và phần còn chờ ghi tại [tiến độ](docs/implementation-progress.md) cùng bằng chứng. Không dùng checklist này để tuyên bố Vue/Flutter/thiết bị thật đã đạt.

- [x] **ALIGN01** Hai notification job nạp/serialize được, dispatch sau commit hoạt động khi bật cấu hình, rollback không enqueue; worker không tạo trùng inbox/delivery và gateway giả lập xử lý theo contract. Kiểm này không bảo đảm FCM giao tới thiết bị đúng một lần.
- [x] **ALIGN02** Lỗi enqueue sau business commit được log, giữ kết quả nghiệp vụ và outbox cho scheduler phục hồi, không trả lỗi thất bại giả cho chứng từ đã ghi.
- [x] **ALIGN03** FCM phân biệt `404` do endpoint/project với `UNREGISTERED`; lỗi cấu hình giữ binding/token và retry sau sửa, token không hợp lệ thực sự mới bị thu hồi.
- [x] **ALIGN04** Office chỉ có lệnh quản lý: không đóng ca hoặc tạo/xác nhận nguồn tiền thực nhận; mobile hợp lệ vẫn giữ, request sai kênh không ghi dữ liệu.
- [x] **ALIGN05** Writer điều chuyển/trả nguồn/bù bị từ chối, lịch sử giữ nguyên; trả `DEBT_FIRST` dùng nợ hiện tại đúng khách/sạp, giữ ACL/version/replay và hồ sơ legacy, không lách giới hạn qua trạng thái/chứng từ cũ.
- [x] **ALIGN06** Nhân viên một sạp/lịch sử/thu hồi phiên, nhập kho Admin/`delivery_ref`, giá theo lô, điều chỉnh tồn có nguồn và báo cáo/sổ nợ/hồ sơ khách khớp hợp đồng hiện hành.
- [x] **ALIGN07** Hai OpenAPI khớp route/DTO/quyền hiện hành: mobile 210 operation, Office 177 operation; các schema dùng chung tham chiếu file local `openapi.yaml`, resolve được offline và kiểm độ phủ không che lỗi auth/channel. URL ảnh/CSV và replay/recovery trả đúng kênh xác thực, giữ claim bất biến và ACL nguồn.
- [x] **ALIGN08** Agent/plan/kiến trúc/scope/handoff phân biệt code backend hiện có, baseline lịch sử và Vue/Flutter/thiết bị còn chờ; notification `sale.posted`/category `sales`, cấu hình queue/FCM/Reverb và giới hạn kiểm chứng đồng bộ source.

Đã kiểm chứng **ALIGN 8/8** theo [biên bản](docs/evidence/BACKEND-plan-alignment-20261205.md) và [kết quả từng mã test](docs/evidence/BACKEND-plan-alignment-20261205-results.json). Core/Payments và concurrency được đối chiếu đủ inventory qua quét rộng và các lượt chạy tiếp/chạy lại; không phải một lệnh full-suite duy nhất đều xanh.

### 0.1.3 Đồng bộ môi trường local — 05/12/2026

- [x] **LOCAL01** Đồng bộ checkout `MarketCRM` lên `main` từ revision `80eb2bf`, xóa source/tool UI cũ còn trong draft và CI, dọn asset/package/cache/snapshot UI local theo danh sách đã kiểm kê; Composer khớp lock, backend JSON/route, Unit, PHPStan và OpenAPI đạt. Giữ cấu hình riêng, dữ liệu và backup; database nguồn không thay đổi. [Bằng chứng và phạm vi kiểm tra](docs/evidence/LOCAL-backend-sync-20261205.md).

Mốc môi trường này độc lập với **B 210/278**, **RW 13/46**, **Flutter 0/68** và **ALIGN 8/8**; không thay nghiệm thu client hoặc kết quả CI remote.

### 0.1.5 UI-STOCK — shell CRM và tra cứu tồn Vue, 06/12/2026

#### UI-STITCH — checklist theo thiết kế KH đã duyệt, 07/12/2026

**Cách đánh dấu hiện hành:** theo yêu cầu KH ngày 07/12/2026, checklist chính theo dõi bản Sáng; bản Tối làm sau và không chặn tick Sáng. [Checklist màn hình](DANH_SACH_MAN_HINH_CRM_STITCH.md) hiện **19/90 Sáng trong phạm vi** (A **19/64**, B **0/24**, C **0/2**); Tối theo dõi riêng **0/88**, sau khi loại đăng nhập đã hoàn tất. Kiểm kê Stitch gốc vẫn là 91 Sáng/89 Tối. Các gate hình thức, workflow, phục hồi và production còn mở vẫn giữ trong bằng chứng, không tự đóng B/RW/UI-CRM/Flutter.

- [x] **UI-STITCH-INVENTORY** Kiểm kê mới trực tiếp bằng Stitch MCP: 91 frame Sáng, 89 frame Tối trong 244 screen toàn project; thêm ST-090/ST-091 cho hai trạng thái Header. Lập [danh sách Tên – checklist](DANH_SACH_MAN_HINH_CRM_SANG_STITCH.md) và [bằng chứng kiểm kê](docs/evidence/CRM-light-inventory-20261207.json).
- [x] **UI-STITCH-LIGHT-TRACK** Đồng bộ quy tắc và tick 19 màn Sáng đã có bằng chứng (ST-001–005, ST-007–008, ST-010–021); ST-006/ST-009 còn gate Sáng nên giữ trống. Không dùng bản Tối chưa làm để bỏ tick Sáng.
- [x] **UI-STITCH23A** Đăng nhập ST-022 và quên mật khẩu đã hoàn tất, loại khỏi checklist làm tiếp theo yêu cầu KH. Quên mật khẩu không có dòng riêng trong kiểm kê 91 frame CRM, nên checklist còn 90 mục. Giữ nguyên mã ST; không làm lại hai giao diện này. Tiếp theo ST-023 Sáng — Tài khoản của tôi.
- [ ] **UI-STITCH-DARK** Thực hiện và đối chiếu các frame Tối sau đợt Sáng; theo dõi riêng, không đổi trạng thái Sáng đã chốt.

<details>
<summary>Nhật ký UI-STITCH trước khi tách checklist Sáng/Tối</summary>

Các ghi chú “master [ ]” hoặc “0/89 cặp” bên dưới là trạng thái lịch sử theo tiêu chí cũ; dùng bảng Sáng hiện hành phía trên để tiếp tục công việc. Giữ nguyên kết quả kiểm và các gate còn mở.

- [x] **UI-STITCH01** Lập [danh sách màn hình CRM](DANH_SACH_MAN_HINH_CRM_STITCH.md): 65 cặp CRM + 24 cặp QA = 89 cặp Sáng/Tối, tổng 178 frame. Ghi yêu cầu giống 100% thiết kế Stitch đã được KH duyệt, tiêu chí tick theo từng cặp và tách bằng chứng chức năng lịch sử khỏi nghiệm thu hình thức. Hiện chưa chốt cặp nào đạt 100%; không tick màn chỉ vì có code/build/test. Không thay baseline B/RW/Flutter hoặc tự đóng UI-CRM02–06.
- [x] **UI-STITCH02A** Nền ST-001 bản Sáng: Vue riêng theo HTML/token/khung đo trực tiếp từ Stitch, snapshot Dashboard theo quyền và cutoff, 5 KPI, bảng sạp 4 dòng/trang, đầu việc, mặt hàng và CSV trang đang xem. Backend10/97, hồi quy4/27, PHPStan/Pint và build/typecheck đạt trong [bằng chứng](docs/evidence/ST-001-light-foundation-20261207.md). Đây là mốc chức năng và bố cục, **chưa phải nghiệm thu frame 100%**; database nguồn không thay đổi.
- [x] **UI-STITCH02B** Đối chiếu ST-001 Sáng về hình thức và điều khiển tại trang: frame gốc1280×1024, font/token/icon, bốn ảnh attachment, bốn đầu việc có dữ liệu, lọc/phân trang/CSV và phản hồi lỗi; responsive/bàn phím/reduced motion đã kiểm theo [bằng chứng](docs/evidence/ST-001-light-controls-20261207.md). Đây là phạm vi để chuyển tuần tự sang ST-002 Sáng; không chứng nhận workflow màn đích hoặc toàn bộ cặp Sáng/Tối100%.
- [x] **UI-STITCH02C** Chi tiết cảnh báo và control nội trang ST-001 Sáng: mã lô/sạp/biên bản/khoản hoàn theo snapshot, che tên khách theo quyền, CSV cùng chi tiết; sửa reset kỳ, ngày lỗi, dropdown retry, hủy export và focus. Đã đối chiếu trạng thái có bốn ảnh attachment, lỗi/tải lại, mobile và reduced motion; [bằng chứng và phần còn chờ](docs/evidence/ST-001-light-controls-20261207.md). Không thay tick nghiệm thu100% hoặc database nguồn.
- [ ] **UI-STITCH02D** Chốt ST-001 toàn phạm vi100% khi đủ bản Tối và các liên kết/workflow đích ST-003/004/009/011/014/023/027 cùng navigation liên quan. Sau mỗi màn đích, nối và kiểm lại liên kết Dashboard tương ứng; giữ cặp ST-001 chưa tick và không tự đóng UI-CRM05 trước khi đủ chứng cứ.
- [x] **UI-STITCH03A** ST-002 Sáng — Kế hoạch & Danh sách phiếu nhập: đối chiếu đúng frame, bốn KPI/bảng chung/bộ lọc/CSV; backend snapshot theo quyền và chứng cứ nguồn, phân loại nhập trực tiếp bằng command, không nhân đôi. QA browser/CSV/tài khoản chỉ đọc, mobile/bàn phím/reduced motion và hồi quy shell Dashboard đạt; frontend và backend đã kiểm trên checkout biệt lập theo [bằng chứng](docs/evidence/ST-002-light-20261207.md). Chốt phạm vi trình bày/control tại trang để làm tiếp ST-003 Sáng; database nguồn không đổi.
- [ ] **UI-STITCH03B** Hoàn tất cặp ST-002100%: bản Tối và toàn bộ workflow đích. Tạo mới ST-009, chi tiết/đóng thiếu ST-010 và nhập trực tiếp ST-011 đã nối/kiểm native theo phạm vi Sáng riêng; **Xem chi tiết** tới ST-010, CTA nhập trực tiếp theo quyền server. Sửa/phát hành phiếu cũ, cancel/copy/edit và nhận theo kế hoạch ST-049/ST-050 còn chờ. Giữ cặp ST-002 chưa tick và không tự đóng UI-CRM02/UI-CRM05 bằng các mốc thành phần.
- [x] **UI-STITCH04A** ST-003 Sáng — Lô chờ giá & Tất cả lô: hai tab, lọc sạp/NCC/lô hết hàng, sửa giá vốn và giá gợi ý với phiên bản riêng, lịch sử và CSV theo quyền. Đối chiếu12vùng1280×1024; kiểm native lưu từng phần, mất phản hồi trước/sau ghi, tải lại/tra cứu/gửi lại không trùng, giá0 và4số lẻ, reader/mobile/phím/lỗi/rỗng/staleCSV. Backend8/258, Node4/4 và frontend typecheck/build biệt lập đạt theo [bằng chứng](docs/evidence/ST-003-light-20261207.md).14bảng bảo vệ giữ nguyên; database nguồn không đổi. Nối/kiểm đích ST-003 từ Dashboard/ST-002; tiếp theo ST-004 Sáng.
- [ ] **UI-STITCH04B** Chốt ST-003 toàn phạm vi100% khi đủ bản Tối và bằng chứng hình thức của mọi trạng thái thuộc màn. Màn xem lại bổ sung dùng token chung, chưa được đối chiếu với một frame modal độc lập trên Stitch; không dùng mốc04A để tick cặp hoặc tự đóng UI-CRM02–06.

- [x] **UI-STITCH05A** ST-004 Sáng — Kỳ vận hành: sidebar accordion 240 px/header 56 px đúng frame, bảng 5 trạng thái, nháp qua đêm và sạp tham gia có phân trang/snapshot/quyền. Native create/recovery không tạo trùng, nhãn hai ngày chỉ đọc; QA14 vùng1280×1024, reader/mobile/phím/focus/lỗi/rỗng/retry/reduced motion và hồi quy shell đạt; backend9 ca/193 assertion, static và typecheck/build biệt lập đạt theo [bằng chứng](docs/evidence/ST-004-light-20261207.md).14 bảng bảo vệ giữ nguyên; database nguồn không đổi. Chốt phạm vi tại trang Sáng để làm tiếp ST-005.
- [ ] **UI-STITCH05B** Chốt ST-004 toàn phạm vi100% khi đủ bản Tối và workflow đích ST-045/QA22b/chi tiết ca/duyệt kiểm kê. Frame chính hiện là lịch kỳ/tạo nháp/sạp; không tự dựng bảng duyệt hoặc chuyển cảnh báo kiểm kê Dashboard sang trang chưa có duyệt. Giữ cặp ST-004 chưa tick và các gate UI-CRM/Flutter.

- [x] **UI-STITCH06A** ST-005 Sáng — Quản lý sản phẩm: shell chuẩn, bốn KPI toàn danh mục, bảng bốn dòng/sáu cột, ảnh riêng tư, search/trạng thái và CSV đầy đủ. Snapshot/quyền/chứng cứ số lượng native, thiếu dữ liệu giữ null; bán sau hủy trước trả, không trộn tồn đầu/điều chuyển. 18 vùng/sáu cột đối chiếu nguồn, reader/mobile/phím/focus/lỗi/rỗng/retry/409/reduced motion đạt; backend 6 ca/148 assertion, static và frontend typecheck/build biệt lập đạt theo [bằng chứng](docs/evidence/ST-005-light-20261207.md). 20 bảng không đổi; database nguồn không đổi. Chốt phạm vi nội trang Sáng để tiếp ST-006, không chứng nhận quy mô production.
- [ ] **UI-STITCH06B** Chốt ST-005 toàn phạm vi100% khi đủ bản Tối và workflow ST-020 Chi tiết & Form Sản phẩm. Main hiện chỉ tổng hợp; chưa thêm editor/upload/modal ngoài frame. Giữ cặp ST-005 chưa tick và các gate UI-CRM/Flutter; giới hạn guard 20.000 nguồn và ảnh QA 48 px theo bằng chứng, không coi là xác minh production.

- [x] **UI-STITCH07A** ST-006 Sáng — nền Khách sỉ & Công nợ: shell chuẩn, bốn KPI, danh sách ba khách/trang và hồ sơ từng sạp; công nợ từ ledger đã đối chiếu nguồn, snapshot và quyền đọc đầy đủ, unknown giữ null. Search/chọn khách/lọc sạp 20 dòng/CSV toàn kết quả có HMAC và final grant recheck; không có writer thu/chi hoặc editor khác mẫu.23 vùng bố cục, native reader/CSV, mobile/phím/lỗi/rỗng/retry/409/reduced motion đạt; backend 6 ca/214 assertion qua hai lượt, formatter 26 ca, static và clean frontend build/typecheck đạt theo [bằng chứng](docs/evidence/ST-006-light-20261207.md). 29 bảng QA không đổi, database nguồn không đổi. Lưu mốc tích hợp/nền Sáng; không đóng nghiệm thu hình thức100%.
- [ ] **UI-STITCH07B** Chốt ST-006 100%: hoàn thiện hai màu trạng thái của mẫu, dữ liệu/policy hạn mức chưa có trong backend, ST-019 hồ sơ/form và bản Tối. Hạn mức/tỷ lệ/cảnh báo native hiện null; không dựng chính sách tín dụng từ số mẫu hoặc tự thiết kế lại. Bảng phải được cuộn ngang riêng thay clipping nguồn; giới hạn 20.000 nguồn/khách-sạp chưa phải chứng nhận production. Giữ cặp ST-006 và các gate UI-CRM/Flutter chưa tick.
- [x] **UI-STITCH08A** ST-007 Sáng — Đối soát quỹ & Phiếu thu: dựng đúng shell/bốn KPI/hai card/bảng ba dòng; EFFECTIVE receipt và actual RETURN payout theo kỳ/phạm vi, queue hiện tại riêng, snapshot/proof/HMAC/kiểm lại quyền. Ba lệnh Office có preview/lý do/đúng người nhận và durable recovery GET-first; UI native đã kiểm mất kết nối/mất phản hồi/reload, trả/duyệt không ghi quỹ, nhận thiếu80k/100k chỉ một event −80k.36 vùng/bốn cột, reader/CSV/mobile/phím/toast/lỗi/retry/409/reduced motion, backend 9 ca/365 assertion, static và isolated typecheck/build đạt theo [bằng chứng](docs/evidence/ST-007-light-20261207.md). 36 bảng được đối chiếu, giữ immutable ledger cũ; database nguồn không đổi. Chốt phạm vi nội trang Sáng để tiếp ST-008.
- [ ] **UI-STITCH08B** Chốt ST-007 toàn phạm vi 100%: ST-014 Sáng đã nối lịch sử trả/chi ở15A; toàn phạm vi ST-014/Tối, toàn trang ST-027/QA17, modal độc lập theo đúng frame và bản Tối còn chờ. Hai control có sai số hình học dưới 0,021 px; chưa có pixel-diff toàn frame/kiểm quy mô production. Không dùng panel nhúng hoặc build/test để tick cặp Sáng/Tối hay các gate UI-CRM/Flutter.
- [x] **UI-STITCH09A** ST-008 Sáng — Tồn kho toàn chợ: shell chuẩn/ba KPI/bảng sản phẩm × sạp bốn dòng và toàn bộ lô FIFO nội trang, không giá/ảnh/TRANSIT. Snapshot đối chiếu cache/ledger mọi khóa, đếm lô đúng sạp, nguồn/ngày thiếu không giả; quyền đọc/điều chỉnh độc lập, CSV đủ kết quả lọc có HMAC và kiểm quyền cuối. 35 vùng/12 cột, native CSV 24 dòng từ trang hai, reader bốn dòng, ba dòng lô không cắt, mobile/menu/focus/Tab/Escape/reduced motion/lỗi/retry/409 đạt. Backend 8 ca/318 assertion, static và isolated typecheck/build đạt theo [bằng chứng](docs/evidence/ST-008-light-20261207.md). 58 bảng giữ nguyên; database nguồn không đổi. Chốt phạm vi nội trang Sáng để tiếp ST-009.
- [ ] **UI-STITCH09B** Chốt ST-008 toàn phạm vi 100%: sáu vùng heading/actions còn sai số chữ dưới 0,198 px, chưa có pixel-diff toàn frame; ST-012 Sáng đã nối native theo mốc13A, ST-013 Sáng đã nối lịch sử/phiếu tham chiếu/sổ kho gốc và phục hồi sau mất quyền ghi theo mốc14A; bản Tối còn chờ. Mẫu ba lô nhưng hai dòng chi tiết không được dùng để cắt dữ liệu thật; giới hạn nguồn 20.000 chưa là chứng nhận production. Giữ cặp ST-008 và các gate UI-CRM/Flutter mở.

- [x] **UI-STITCH10A** ST-009 Sáng — nền form tạo kế hoạch: đúng43 vùng DOM, bốn cột/native select/bảng/kg/giá vốn/ghi chú/footer, header quay lại và điều hướng theo nguồn. Chooser đủ active trong guard, quyền native cùng sạp, decimal3/4 lẻ/null0, hai lệnh save/send và journal theo actor/key/body; UI đã kiểm cắt Request save/GET404/retry và cắt Response200 send/GET phục hồi SENTv2, không autoPOST/autoSend. Tài khoản ba quyền không catalog/cost vẫn lưu; required/trùng sản phẩm/review/phím/options500/retry/mobile/menu/reduced motion đạt. Backend9 ca/404 assertion, static/helper và isolated typecheck/build đạt theo [bằng chứng](docs/evidence/ST-009-light-20261207.md).63 bảng chỉ append kế hoạch/kết quả/audit/thông báo, mọi dòng cũ/tồn/quỹ giữ nguyên; database nguồn không đổi. Tiếp ST-010 Sáng.
- [ ] **UI-STITCH10B** Chốt ST-009 toàn phạm vi100%: nguồn vẽ hai mã nhưng native một mã, header hiện mã thật; pixel-diff toàn frame, bản Tối/modal độc lập/sửa-copy/màn đích và production scale còn chờ. Recovery chứng minh scalar result/audit gốc cùng quyền đọc hiện tại, không tái dựng hash input save; PAT native không đổi. Giữ cặp ST-009, tổng0/89 và các gate UI-CRM/Flutter mở.

- [x] **UI-STITCH11A** ST-010 Sáng — Chi tiết phiếu nhập & Đóng thiếu: đúng58 vùng nguồn tại1280×1024/DPR1,5, sai số DOM0 lượt cuối/đủ ba font; bốn KPI, bảng/lịch sử và form lý do/căn cứ theo [đặc tả](docs/design/stitch-ST-010-light.md). Snapshot native giữ phần thiếu từng dòng và mask theo quyền, không lấy overage bù dòng khác; receipt riêng chỉ đọc/không giả dự kiến. Native close một reason≤1.000 ký tự, journal cố định theo actor/document/key/body, UI đã kiểm Requestfail→GET404→retry cùng yêu cầu và Response200fail→reload/GET phục hồi CLOSED_SHORTv4/giữ4kg/không POST thêm. Required/Wait không POST, ST-011 nhận chỉ toast; ST-002 chi tiết và exact-lot focus ST-003 trang2/input được nối, không ghi giá. Reader/native receipt/mobile/menu/phím/focus/500retry/reduced motion đạt; backend12 ca/472 assertion, Pint9/PHPStan mức7 trên7 app/helper7/SFC và isolated check/build đạt theo [bằng chứng](docs/evidence/ST-010-light-20261207.md).63 bảng chỉ đổi kế hoạch fixture+1 result+2 audit, ledger/kho/quỹ/bán/phiếu nhận cùng dòng cũ khác giữ nguyên; database nguồn không truy cập/không đổi. Chốt phạm vi nội trang Sáng để tiếp ST-011.
- [ ] **UI-STITCH11B** Chốt ST-010 toàn phạm vi100%: chưa pixel-diff toàn frame hoặc bản Tối; nhận theo kế hoạch ST-049/ST-050/cancel/copy/edit ngoài phạm vi, guard20.000 chưa chứng nhận production. Typed Office recovery chỉ chứng minh original scalar result/native audit/current grants, không tái dựng original input hash; PAT không đổi. Giữ masterST-010 chưa tick, tổng0/89 cặp và các gate UI-CRM/Flutter mở.

Đính chính cross-reference cũ: ST-011 là **Nhập kho trực tiếp**, còn nhận theo kế hoạch là **ST-049/ST-050**. Cụm “ST-011 nhận chỉ toast” ở mốc11A là nhãn sai của luồng nhận kế hoạch; kết quả12/472,63 bảng và các bằng chứng lịch sử không thay đổi. Theo yêu cầu mới trong `Agent.md`, CRM hiện chỉ desktop, dùng toàn bộ viewport sau sidebar; số đo1280 là tham chiếu và mobile cũ là bằng chứng lịch sử, không đặt gate mobile cho mốc hiện tại.

- [x] **UI-STITCH12A** ST-011 Sáng — Nhập kho trực tiếp: nguồn gốc Stitch MCP `node_7482627216950418255`/HTML SHA9552c85c50c242dfc1bed3eb28ef9c1bcbe82992f16a3edaac527a78cb2fe075, [đặc tả](docs/design/stitch-ST-011-light.md), bốn trường/năm cột/duplicate blocked đúng mẫu, null0/ngày tham chiếu/FIFO server/gate Admin native.69/72 vùng khớp; ba footer-width lệch0,458312988CSSpx/max<0,5, không gọi72exact/100%. QA co giãn1366/1440/1600/1920/2560: document/table không tràn, input trong cột; product240,1979→598,3959px, caps kg200/condition184/giá256/date320/mã400, confirm240,7917px. Ảnh1440/1920 cân đối/duplicate native không POST;1280 vẫn product120/kg112, quy tắc mới từ1281. Không mở việc hoặc QA mobile CRM. UI native receipt200kg/hai dòng120SELLABLEnullcost+80HOLDknown0; cắt trước ghi→GET404→retry cùng key/body, cắt sau commit→GET200 phục hồi, không POST thêm.9 ca/288 assertion lượt đầu (8 mới273+1 native action15), Pint7/PHPStan mức7 trên6 app/npmcheck PASS theo [bằng chứng](docs/evidence/ST-011-light-20261207.md). Wrap120ASCII tại1366/1920/2560 PASS bằng override GET chỉ trình bày duplicate/không POST, text trước link/nút/không tràn/confirm disabled; không coi là ca tạo phiếu native120 ký tự. Clean build/publish exit0, assets `DirectReceipt-C0694esp.js`/`DirectReceipt-CBCUFYWx.css`; đã kiểm CSS URL và xóa override/reload form native rỗng.66 bảng giữ nguyên mọi dòng cũ; database nguồn không truy cập/không đổi, không backup SQL.
- [ ] **UI-STITCH12B** Chốt ST-011 toàn phạm vi100%: bản Tối/pixel-diff toàn frame/modal độc lập và chứng nhận quy mô guard20.000 còn chờ; typed Office recovery chứng minh original result/native audit/stock/current read, không tái dựng original input hash và không mở PAT. Giữ masterST-011 chưa tick, tổng0/89 cặp và các gate UI-CRM/Flutter; viewport1280 là tham chiếu, desktop phải giãn theo màn hình trừ sidebar, mobile CRM chưa thuộc yêu cầu hiện tại.

- [x] **UI-STITCH13A** ST-012 Sáng — Điều chỉnh tồn Admin: nguồn Stitch MCP `node_13052883942406886214`, HTML SHA256 `4c5885ee64862c7b038f1bba668e4744c1377ca877451cd54959b1f80ff53c9b`, [đặc tả](docs/design/stitch-ST-012-light.md)/[72 vùng nguồn](docs/evidence/ST-012-source-20261207.json). Form7/5, TARGET/DELTA tổng→qty_delta từng lô, đối chiếu SITE ledger/cache đầy đủ; tình trạng chưa có khóa chỉ là0/v0 sau proof, mọi dòng tăng cần căn cứ kể cả net giảm/bằng0. Gate native nonstaff+inventory.adjust+stock.view/READY/không COUNTING, không thêm catalog/shifts/OPEN/financial. Nguồn1280 có70/72 vùng khớp, hai độ rộng stale lệch0,197937CSSpx; presentation GET version2(actual1) rồi POST native409 không commit/khóa form, không phải pixel100%. Native30kg/hai lô→review25,5/−4,5, required/sum/basis/phím/inert/Escape và explicit reload/focus main đạt. Success flow cắt Request trước ghi→reload không autoPOST/retry khóa→GET404→retry cùng key/body byte-identical; ResponseHTTP200 sau commit bị cắt→reload→GET200 original strict12ACK, không POST thêm, HOLD22,5/−4,5/18 và aggregate30→25,5.66 bảng chỉ một balance cũ đổi22,5→18/version+1, thêm1doc/1line/1event/1movement/1result/2audit; dòng cũ khác/cash/sales/notifications không đổi. Desktop5width1366–2560 native không tràn, product225,677→508,625px/caps240/allocation80→160; hugeqty GET-only/noPOST cuộn bảng cục bộ1366, không tràn trang. Focus lô ban đầu/reduced0s PASS. Backend10 ca/251 assertion duy nhất (8 mới223+2 native28) qua3lượt trung thực, sáu app không đổi; Pint7/PHPStan mức7 trên6app, fullnpmcheck và CSS-only finalbuild PASS, asset `StockAdjustment-W_FFkLM3.js`. [Bằng chứng](docs/evidence/ST-012-light-20261207.md)/[checks](docs/evidence/ST-012-light-checks-20261207.json). Desktop toàn chiều rộng/control hợp lý, không mobile CRM; database nguồn không truy cập/không đổi, không backup SQL.
- [ ] **UI-STITCH13B** Chốt ST-012 toàn phạm vi100%: pixel-diff toàn frame, bản Tối và guard20.000 ở quy mô production còn chờ. ST-013 Sáng đã nối FK/ledger gốc và khép gap reload sau mất write bằng GET-only recovery ở14A; các số kiểm13A vẫn là lịch sử tại revision cũ. Typed recovery chứng minh original result/audit/posting/current read, không original input hash/PAT. Không dùng số đo DOM/test chức năng để tick masterST-012/cặp Sáng-Tối; giữ0/89 cặp và các gate UI-CRM/Flutter hiện có.

- [x] **UI-STITCH14A** ST-013 Sáng — Lịch sử điều chỉnh tồn: nguồn Stitch MCP `node_5785618858674572727`, hai thẻ6/6/2 chứng từ mỗi trang và mọi dòng gốc; stock.view theo phân công kể cả inactive/staff, snapshot/proof/freshACL, lọc dấu theo từng dòng, CSV toàn kết quả có HMAC. ST-008 linked event gốc và ST-012 FK thật/schema1 tương thích, native mất response200 rồi mất write→reload history→GET strictACK không POST thêm; phiếu cũ giữ nguyên,66 bảng chỉ1phiếu mới/1line/1event/1movement/1result/2audit+1balance đổi, finalQA không ghi thêm.26/28 vùng nguồn khớp trong0,001CSSpx, hai header con lệch0,458313; desktop1366/1920/2560 full width và control/cột/số lớn/tên dài co giãn hợp lý, chỉ cuộn cục bộ khi cần. Reader/CSV/search/Escape/lỗi500/retryfocus/reduced0s/cleanup đạt. Backend11/288 ngay lượt đầu, static/helper/fullnpmcheck+CSSbuild cuối đạt,18hash sạch khớp;35WIP/3route/38Office test giữ nguyên. [Bằng chứng](docs/evidence/ST-013-light-20261207.md)/[checks](docs/evidence/ST-013-light-checks-20261207.json). Không mobile CRM, database nguồn không truy cập/không đổi, không SQL backup.
- [ ] **UI-STITCH14B** Chốt ST-013/cặp Sáng-Tối100%: bản Tối, whole-frame pixel-diff/hai sai số header con và chứng nhận20.000 nguồn production còn chờ. Không dùng scoped14A để tick master89 cặp hoặc đóng B/RW/Flutter/UI-CRM; tổng0/89 cặp.


- [x] **UI-STITCH15A** ST-014 Sáng — Trả hàng & Cấn nợ: Vue riêng5/7/ba nhóm/3hồ sơ mỗi trang, bảy KPI và đủ dòng trả/hủy/đơn/phiếu chi; snapshot/proof bất biến/freshACL, quyền sales/payments/customer/cash độc lập, CSV33cột mọi kết quả và HMAC. Native R390.000/D341.000/C341.000/F49.000, paid20.000/rem29.000, reserved10.000 không thành đã chi; VOID pending/stock-only/F0 giữ đúng unknown/zero. Link ST-006 đúng khách/sạp tự tới trang có khách, ngữ cảnh đơn gốc chỉ đọc. Browser3reader/nhóm/phân trang/search/Escape/Arrow/CSV/trạng thái500-409/retryfocus/reduced0s đạt,66bảng không đổi sau UI.38/43vùng trong0,001CSSpx; hai width title/facts lệch46,229157 do prototype thiếu caption, ba vùng nhỏ dưới0,146 và payoutcols tối đa13,197923; không pixel100%. Desktop1366/1920/2560 fullwidth, tên/cột/control/số lớn co giãn và cuộn cục bộ hợp lý, không mobile CRM. PHPUnit10distinct/313 qua initial2PASS+8fixturefail rồi chỉ retry8PASS,7app giữ nguyên; PHPStan7app mức7/Pint/helper8/fullnpmcheck+build cuối đạt,13hash main/clean khớp, asset ReturnReview-DmS5pvuC.js.35WIP/3route/38Office test giữ nguyên; database nguồn không truy cập/không đổi, không backup SQL. [Bằng chứng](docs/evidence/ST-014-light-20261207.md)/[checks](docs/evidence/ST-014-light-checks-20261207.json).
- [ ] **UI-STITCH15B** Chốt ST-014/cặp Sáng-Tối100%: bản Tối, whole-frame pixel-diff/các sai số hình học và chữ đã ghi, ST-019/ST-024 cùng chứng nhận guard20.000 ở production còn chờ. Không dùng scoped15A để tick master89cặp hoặc đóng B/RW/Flutter/UI-CRM; tổng0/89cặp.

- [x] **UI-STITCH16A** ST-015 Sáng — ADM01 Quản lý Sạp: nguồn `node_10230593262711736773`, danh sách3 sạp/trang/form tạo-sửa hai thẻ7/5, không KPI/CSV. `identity.manage` toàn cục kể cả0 phân công/inactive; trạng thái khởi tạo chỉ đọc, nháp tồn đầu theo `opening-balances.manage` tại sạp được phân công. Laravel chuẩn hóa/hash; Office POST/PUT native và GET phục hồi ACK gốc5 trường. Browser tạo mất phản hồi HTTP200→GET200/v1; sửa Request bị hủy→GET404→retry cùng key/body/v2; native409 qua fault phiên bản GET giữ input. Proof75 projection cũ được bảo vệ giữ nguyên, chỉ thêm1 sạp/2 claim/4 audit; auth-only loại riêng, không claim mọi trường raw bất biến.32/32 box1280 khớp6 số lẻ, bốn cột còn lệch tối đa9,822922px; desktop1366/1920/2560 full width/control hợp lý,403 mô phỏng/retryfocus đạt. Backend10/237 ngay lượt đầu, PHPStan6 app mức7/Pint7/helper9/SFC/full TypeScript/clean build/CSS parse cuối đạt; assets `Sites-CCTYw0tc.js`/`Sites-DkLO92I0.css`. Journal chỉ có bằng chứng helper/static, chưa chứng minh full document reload khi unknown. [Bằng chứng](docs/evidence/ST-015-light-20261207.md)/[checks](docs/evidence/ST-015-light-checks-20261207.json).35WIP/3 route/38 dòng Office test giữ nguyên; không mobile CRM, không sửa native writer, database nguồn không truy cập/không đổi, không SQL backup.
- [ ] **UI-STITCH16B** Chốt ST-015/cặp Sáng-Tối100%: bản Tối `node_17261894792176389935`, whole-frame pixel-diff/sai số bốn cột, full document reload khi unknown, màn tồn đầu QA20/ST-032 và chứng nhận guard20.000 production còn chờ. Không dùng scoped16A để tick master89 cặp hoặc đóng B/RW/Flutter/UI-CRM; tổng0/89 cặp.

- [x] **UI-STITCH17A** ST-016 Sáng — ADM02 Quản lý Nhân viên, đúng frame EDIT-only `node_18111355230430897674`: form7/lịch sử5, picker phân trang; không mở danh bạ/create QA23/KPI/CSV. Global `identity.manage`, snapshot/freshACL, native PUT/version/idempotency và giữ phân công hợp lệ/Staff policy. Prepare+lookup POST chỉ đọc dùng proof mã hóa; journal không password/native input hash, ACK7 giữ globalNULL/site_ids/bool gốc, không dựng input từ audit. Hai native UI PUT v2→v4 có phục hồi lost200 và Request-abort→404→manual retry cùng key/body/proof; hai409 không commit/giữ input. Proof75 bảng: chỉ fixture v2→v4, phân công B→A,1 history/2 result/4 audit theo phạm vi cho phép, các projection cũ khác giữ nguyên. Bản cuối38/41 vùng1280 khớp, ba font-metric dưới0,18px; desktop1366/1920/2560 full width/control hợp lý, dữ liệu trình bày GET-only dài không tràn. Dirty403→mask→Retry native v4 không PUT;500 lịch sử→một alert/0 input→Retry native đạt. Backend10/418 qua initial/retry một lỗi fixture,6app không đổi; actual-SFC auth4/69, PHPStan6 app mức7/Pint7/helper9/TypeScript/SFC/clean build đạt. Assets `Users-5VUprOh1.js`/`Users-CrS9te5e.css`. Native writes trên asset trước; bản sửa control/auth cuối được kiểm actual-SFC/browser chỉ đọc, không thêm native writes. [Bằng chứng](docs/evidence/ST-016-light-20261207.md)/[checks](docs/evidence/ST-016-light-checks-20261207.json).35WIP/3 route/38 dòng Office test giữ nguyên; không mobile CRM, database nguồn không truy cập/không đổi, không SQL backup.
- [ ] **UI-STITCH17B** Chốt ST-016/cặp Sáng-Tối100%: bản Tối `node_2187474737269589353`, whole-frame pixel-diff/ba sai số chữ, live đổi mật khẩu và full document reload khi unknown, QA23 create và chứng nhận guard20.000 production còn chờ. Không dùng scoped17A để tick master89 cặp hoặc đóng B/RW/Flutter/UI-CRM; tổng0/89 cặp. Tiếp theo ST-017 Sáng — ADM03 Vai trò & Quyền.

- [x] **UI-STITCH18A** ST-017 Sáng — ADM03 Vai trò & Quyền: nguồn `node_9428342281736177120`, form tạo/sửa và55quyền/4nhóm2×2, rolepicker20/snapshot/freshglobalidentity.manage/kể cả0phân công. Ba transferwriter retired disabled giữ selection; native role fullreplacement/version/idempotency/authrevocation giữ nguyên, prepare/recovery chỉ đọc/ACK5gốc. Hai UIcommit/4attempts final5x09: create lost200→GET200/v1, edit Requestabort→404→reprepare/samekey/bytebody→v2,409giữ stale/Hủy đọc lại.75projection/count after/final giống nhau,1role/2claim/4audit và1pivotbỏ/fixturev2, userbusiness/oldother giữ nguyên/auth-only ngoại lệ ghi rõ.48/49 vùng1280 khớp, Review residual dưới0,15px; template/CSS không đổi qua guard, không claim remeasure49 mới. GET-only stress1366/1920/2560/control hợp lý/no docoverflow, modal/toast/focus/reducedmotion đạt. Dirty403→mask/Retry native focusmain;500 sau fullreload trên component mới initialBODY rồi Retrymain/0writers; cleanup tab bàn giao/native screenshot đạt. Backend10/574 ngay lượt đầu8/568+2/6,Stan6mức7/Pint6app+test/helper10/actualSFC7/153/fullcleancheck-build đạt; assets `Roles-5x09Ql9n.js`/`Roles-BT27Dk8z.css`. [Bằng chứng](docs/evidence/ST-017-light-20261207.md)/[checks](docs/evidence/ST-017-light-checks-20261207.json).35WIP/3route/38OfficeSpa ngoài phạm vi, nguồn không truy cập/không đổi/noSQLbackup.
- [ ] **UI-STITCH18B** Chốt ST-017/cặp Sáng-Tối100%: Tối `node_9653879187261927793`, whole-frame pixel-diff/Review residual, live full document reload khi native còn unknown và chứng nhận20.000 production còn chờ. MasterST-017 `[ ]`/0trên89cặp; không mobile CRM hoặc đóng B/RW/Flutter/UI-CRM. Tiếp ST-018 Sáng — ADM04 Nhà cung cấp.

- [x] **UI-STITCH19A** ST-018 Sáng — ADM04 Nhà cung cấp: nguồn `node_10934556135964033396`, hai panel/danh sách3cột/form7trường/Lưu-Hủy, không KPI/CSV/công nợ/thanh toán NCC. Shared catalog native suppliers.manage kể cả0phân công/reader suppliers.view; literal search/page20/chọn UUID riêng, readonly prepare/hash/ACK8-entry11/GET recovery+freshACL/frozenjournal. UI2commit/4request quan sát riêng: lost200→GET/v1, Requestabort→GET404→manualsamekey/bytebody→v2 INACTIVE, native409 giữ7draft/Hủyfresh. ReadonlyDTO/synthetic403 không DB revocation, bounded lookup0writer;75projection proof thêm1supplier/2claim/4audit+fixturev2, oldother/userbusiness giữ nguyên/auth exceptions rõ. Final37/40box1280/ba TH max0,322922px; wide1366/1920/2560 longGET-only không tràn/controls fluid, phoneCDP32; DOM403/500/toast/Enter/cleanup đạt trong phạm vi ghi chứng cứ. Backendinitial10/316,Stan6level7/Pint7/helper10/83+actualSFC9/201/full vue-tsc+Vite cuối PASS, assets `Suppliers-CVbyswmc.js`/`Suppliers-DYcAunVy.css`. [Bằng chứng](docs/evidence/ST-018-light-20261207.md)/[checks](docs/evidence/ST-018-light-checks-20261207.json).35WIP/3Warehouse routes/38OfficeSpa giữ ngoài phạm vi; sourceDBkhôngtruycập/khôngđổi/noSQLbackup. Chốt scoped Light desktop implementation, không nghiệm thu fullpair.
- [ ] **UI-STITCH19B** Chốt ST-018/cặp Sáng-Tối100%: Tối `node_1782903539392867247`, whole-frame pixel-diff/ba TH residual, full UNKNOWN document reload và guard20.000 production chưa chốt. Page.reload/tab.reload gặp beforeunload tự dismiss/không Document mới; mockSFC không thay browser proof. MasterST-018 [ ]/0trên89cặp; không đóng B/RW/Flutter/UI-CRM hoặc làm mobile. Tiếp ST-019 Sáng — ADM05 Hồ sơ & Form Khách hàng.

- [x] **UI-STITCH20A** ST-019 Sáng — ADM05 Hồ sơ & Form Khách hàng: hai panel/7field/nativeglobalNULL, metadata/debt độc lập/READY0/unknown/subtotal/ledger20/snapshot-proof-finalACL. Readonlyprepare/hash/actualboolconsent/GET originalACK8-entry11; native2commit/lost200/Requestabort→GET404→manualsamekey+bytebody, duplicate409/chọn hồ sơ và version409giữ7draft/Hủyfresh.75projection proof thêm1customer/2claim/4audit+fixtureA-v2, oldother/userbusiness/remembertokens giữ nguyên. Final48/51box1280trong0,001CSSpx,3semanticresidual tối đa21,875px; wide1366/1920/2560/caps320-260/longwrap2-2-1/reduced0s/phím/cleanup đạt trong phạm vi. Backend14/496/351802ms,Stan7/Pint9+copyPint1,helper12/66+actualSFC12/215/fulltypecheck18092ms/Vite2313ms PASS; assets `CustomerProfile-B20cxCJS.js`/`CustomerProfile-BFdVfhmC.css`. [Bằng chứng](docs/evidence/ST-019-light-20261207.md)/[checks](docs/evidence/ST-019-light-checks-20261207.json). Chỉ scoped Light desktop implementation; không financialwriter/nativebrowserDBrevocation/toast5s timing claim. SourceDBkhôngtruycập/khôngđổi/noSQLbackup.
- [ ] **UI-STITCH20B** Chốt ST-019/cặp Sáng-Tối100%: Tối `node_6756915766742529071`, whole-frame pixel-diff/3semanticwidthresidual, full UNKNOWN document reload và guard20.000production còn mở. Tab.reload bị beforeunload dismiss,0Document request; actualSFC không thay liveproof. MasterST-019 [ ]/0trên89cặp; không đóng B/RW/UI-CRM/Flutter/mobile. Tiếp ST-020 Sáng — ADM06 Chi tiết & Form Sản phẩm.
- [x] **UI-STITCH21A** ST-020 Sáng — ADM06 Chi tiết & Form Sản phẩm: source54/list4cols-page2/category20/form6field/Inter240×72/kgreadonly/ảnh64. Globalcatalogmanage/assignedcatalogview/snapshot/finalACL; saveProduct và uploadẢnh nativeACK8/key riêng, durableGETfirst/noautoSave/noDelete. UI4commit createv1/upload1/linkv2/removeSavev3, lost200→typedGET và abort→404→manualsamekey+byteJSON; native409 giữ6draft/Hủyfresh.75projection+privatefiles chỉ1Product1Attachment4claim8audit1file, oldother giữ nguyên/auth-only rõ. Backend20/573firstnative/283486ms,initialStan2prePHPUnit0giữ/fixrawgetAttribute,guard14/Stan9level7/Pint11; helper11/73+actualSFC15/215/full8138/2371ms PASS, assets `ProductManagement-D97S7DAU.js`/`ProductManagement-wCjZDQpb.css`. Actual53/54boxtrong0,001/filter0,5px residual; wide1366/1920/2560longGET nooverflow/caps320-160-260. [Bằng chứng](docs/evidence/ST-020-light-20261207.md)/[checks](docs/evidence/ST-020-light-checks-20261207.json). SourceDBkhôngtruycập/khôngđổi/noSQLbackup.
- [ ] **UI-STITCH21B** Chốt ST-020/cặp Sáng-Tối100%: Tối `node_14491085025783453972`, whole-frame/pixel-diff/filter0,5px, fullUNKNOWNdocumentreload và20.000production còn mở. Reloadbeforeunloadauto-dismiss/0Document; actualSFC không thay liveproof. MasterST-020 [ ]/0trên89cặp; không đóng B/RW/UI-CRM/Flutter/mobile. Tiếp ST-021 Sáng — ADM07 Danh mục Lý do.
- [x] **UI-STITCH22A** ST-021 Sáng — ADM07 Danh mục Lý do: form bốn trường, bảng hai dòng, quyền native và snapshot/scope cuối. Hai lệnh UI native tạo v1 rồi đổi loại/ngừng sử dụng v2; proof 76 bảng chỉ tăng một Lý do, hai claim và bốn audit. Backend 10/317, Pint 7/PHPStan 6 mức 7, helper/SFC/full check/build đạt; đối chiếu 49/49 vùng trong sai số 0,001 CSS px. [Bằng chứng](docs/evidence/ST-021-light-20261207.md) / [checks](docs/evidence/ST-021-light-checks-20261207.json). Database nguồn không truy cập/không đổi, không backup SQL.
- [ ] **UI-STITCH22B** ST-021 toàn cặp: bản Tối, whole-frame/pixel-diff và production 20.000 còn mở. Reload toàn tài liệu khi UNKNOWN vẫn còn mở; kiểm tra state SFC không thay thế bằng chứng browser. Giữ master ST-021 [ ], tổng 0/89; không đóng các gate B/RW/UI-CRM/Flutter hoặc mở mobile. Tiếp ST-022 Sáng — AUTH01 Đăng nhập CRM.

Đính chính phụ thuộc UI-STITCH07B/ST-006 và15B/ST-014: ST-019 nay có code/liên kết và scoped20A theo bằng chứng mới; không giữ stub “đang hoàn thiện”, không sửa các số QA lịch sử và không coi liveCTA ST-006 đã được click riêng.

Bổ sung QA chỉ đọc cuối cho13A: actor có đúng inventory.adjust+stock.view, không identity/shifts/catalog, vào sidebar/page/tìm lý do và review DELTA−0,001 (25,5→25,499; lô đầu18→17,999) rồi hủy không POST. ST-008 native HOLD25,5/hai lô có latest điều chỉnh−4,5 ở lô đầu18, lô sau7,5 giữ receipt gốc; link đúng lô thứ hai giữ site/product/HOLD/lot2 và focus ô thứ hai, không tự nhập amount/phân bổ. Header giữ site/product, không bịa lô. Snapshot500 mô phỏng khóa confirm/xóa dòng stale; retry native SELLABLE0/hai lô0 có proof/focus main rồi HOLD25,5 fresh, không POST. Cleanup/full actor/native form phục hồi; proof66 bảng cuối giống proof sau ghi sổ, không có tác dụng ghi thêm, nguồn1280 vẫn70/72. Xem correction tại [thiết kế ST-008](docs/design/stitch-ST-008-light.md) và [bằng chứng lịch sử ST-008](docs/evidence/ST-008-light-20261207.md); các số kiểm ban đầu giữ nguyên.

Các checkbox UI-AUTH/UI-STOCK/UI-CRM01 đã đóng bên dưới là mốc chức năng theo bằng chứng/revision cũ; trạng thái giống 100% thiết kế được theo dõi riêng ở checklist UI-STITCH. Các thay đổi UI đang dở chưa được nghiệm thu theo yêu cầu này.

</details>

#### UI-CRM — hoàn thiện các màn quản lý Vue theo yêu cầu tiếp 06/12/2026

Giữ baseline B/RW/Flutter; theo dõi riêng các màn Vue hiện hành, không khôi phục điều chuyển, POS hoặc tài chính trả hàng thủ công.

- [x] **UI-CRM01** Nền bảng/hồ sơ/form/lookup dùng chung; sạp, nhân sự/phân công, vai trò/quyền, sản phẩm, NCC, khách và lý do. Build/typecheck/PHPStan/Pint, server95assertions và browser session/CRUD sản phẩm/lookup một sạp đạt trong [phạm vi kiểm chứng](docs/evidence/UI-CRM01-foundation-20261207.md); kiểm rộng/media còn theo UI-CRM06.
- [ ] **UI-CRM02** Kho và mua hàng: lô/lịch sử, tồn đầu, kế hoạch nhập, nhập Admin, giá vốn/giá gợi ý và điều chỉnh tồn có chứng từ; ảnh/private files, pending/stale/idempotency.
- [ ] **UI-CRM03** Tra cứu đơn/thu/trả/hoàn, hồ sơ khách/sổ nợ, kỳ/ca, quỹ/kiểm đếm/bàn giao/nộp tiền và chuyển sổ; đủ liên kết chứng từ và lịch sử, phân biệt DEBT_FIRST/legacy.
- [ ] **UI-CRM04** Biểu mẫu/quyết định quản lý còn được ma trận cho phép: nợ đầu/điều chỉnh nợ, sửa phiếu thu, duyệt kiểm kê/quỹ, xử lý chênh lệch/nộp tiền và kỳ/chuyển sổ; preview/version/request key, không mở thao tác tại sạp.
- [ ] **UI-CRM05** Tổng quan, báo cáo đang áp dụng/bảng tương đương/export, thông báo/thiết lập thông báo/tài khoản, nhật ký và các trang lỗi; private links theo session.
- [ ] **UI-CRM06** Nghiệm thu trên Vue/API thật và fixture biệt lập: build/typecheck/backend/security, responsive/theme/keyboard/focus/reduced motion, các trạng thái form/read/command; kiểm kê đủ màn theo contract, cập nhật tài liệu và push xác minh từng mốc.

Người dùng giao tiếp tục UI/UX Vue theo yêu cầu dự án. Lát cắt đầu sau xác thực ánh xạ phần shell của VUE-03 và phần đọc tồn của VUE-04/RW06.01; không đóng cả pilot nhập/điều chỉnh kho. Giữ baseline **B210/278, RW13/46, Flutter0/68, ALIGN8/8**. [Contract và bằng chứng](docs/evidence/UI-STOCK-vue-20261206.md).

- [x] **UI-STOCK01** Shell Vue dùng chung, trang chính, điều hướng theo quyền server, đăng xuất, theme, responsive và focus; giữ navigation chỉ tới màn đã có.
- [x] **UI-STOCK02** Laravel web adapter đọc `InventoryQuery::productBalancesForSites`: tổng mặc định trong quyền, gộp trước phân trang, tổng/bán được/tạm giữ, tên sạp theo dữ liệu đã cấp quyền; bộ lọc URL và lookup sạp tìm kiếm/phân trang trên server.
- [x] **UI-STOCK03** Kiểm adapter với session, guest, quyền/sạp hiện tại, thu hồi quyền, validation và tổng tồn; auth/Office18/18,577assertions trên MySQL test biệt lập đạt theo bằng chứng.
- [x] **UI-STOCK04** Build/typecheck/PHPStan/Pint và browser assets Vue production thật với fixture sandbox: sáng/tối, laptop/iPad/mobile, bàn phím/focus, tải/rỗng/lỗi503/403/retry/phân trang/refresh đạt. Reduced motion/forced colors rà source, chưa mô phỏng; backend/browser end-to-end với session thật và production còn chờ, không suy toàn pilot đã đạt.

### 0.1.4 UI-AUTH — đăng nhập và khôi phục mật khẩu Inertia Vue, 05/12/2026

Đây là lát cắt frontend được người dùng giao riêng sau khi duyệt thiết kế Stitch; không phải yêu cầu vẽ thêm trên Stitch. Giữ nguyên các số lịch sử **B 210/278**, **RW 13/46**, **Flutter 0/68** và **ALIGN 8/8**. Chỉ đánh dấu khi có kết quả kiểm chứng thực tế trong [tiến độ](docs/implementation-progress.md) và bằng chứng; hoàn thành auth không đồng nghĩa các màn quản lý CRM đã triển khai.

- [x] **UI-AUTH01** Foundation mới trong `backend/`: Inertia 3, Vue 3, Vite/TypeScript, root Blade nạp Inertia và CSS riêng theo thiết kế xanh trầm; không phục hồi UI legacy hoặc thêm UI kit/router/store riêng khi chưa cần.
- [x] **UI-AUTH02** Đăng nhập username/mật khẩu, remember, ẩn/hiện mật khẩu, validation/trạng thái gửi và đăng xuất hoạt động với session `web`/CSRF; giữ kiểm active/2FA, throttle và thu hồi phiên. Trang sau đăng nhập chỉ xác nhận phiên, chưa có dashboard nghiệp vụ.
- [x] **UI-AUTH03** Quên mật khẩu và đặt lại qua email/token Laravel, thông báo chung không lộ tài khoản, xử lý lỗi/gửi lại/token không hợp lệ và mật khẩu xác nhận; lưu qua model để thu hồi phiên/token theo cơ chế hiện có, không thay schema.
- [x] **UI-AUTH04** Build/typecheck, kiểm auth và hồi quy Office/mobile phù hợp; mở trang Vue thực để kiểm sáng/tối, responsive, bàn phím và trạng thái lỗi. Ghi kết quả từng phạm vi và phần còn chờ; xác minh database nguồn không thay đổi hoặc backup đúng `Agent.md` nếu có thay đổi.
- [x] **UI-AUTH05** Checkbox dùng chung có tick động, hover/focus và vùng bấm rõ; hiệu ứng vào trang, form và chuyển màn giữ layout Inertia, hỗ trợ giảm chuyển động/forced colors. Liên kết hover đổi màu, không gạch chân. Build/typecheck và kiểm Chrome sáng/tối, bàn phím, iPad/điện thoại đạt theo [bằng chứng](docs/evidence/UI-AUTH-motion-20261205.md); không thay database.
- [x] **UI-AUTH06** Trên mobile ≤760px, dùng ảnh bên trái PC làm nền mờ cho layout auth dùng chung, giữ form rõ và cuộn tự nhiên; hỗ trợ sáng/tối và ẩn nền trong forced colors. Build/typecheck, review source và phạm vi quan sát Chrome theo [bằng chứng](docs/evidence/UI-AUTH-mobile-background-20261205.md); không thay database.
- [x] **UI-AUTH07** Thay popup required mặc định bằng một toast tiếng Việt trên login/forgot/reset; ẩn chữ lỗi client dưới ô nhập để không thông báo trùng, giữ mô tả cho screen reader, viền lỗi và focus ô đầu tiên. Toast tự tắt sau5giây, tính lại khi có lỗi mới; có chuyển động, sáng/tối, nút đóng và live region; giữ validation Laravel. Build/typecheck và kiểm Chrome theo [bằng chứng](docs/evidence/UI-AUTH-validation-toast-20261205.md); không thay database.
- [x] **UI-AUTH08** Đổi chọn giao diện thành ba nút icon sáng/tối/theo thiết bị, có trạng thái chọn, tooltip và nhãn accessible; giữ lưu lựa chọn và theo theme hệ thống. Header mobile tự xuống hàng khi cần. Build/typecheck, review và Chrome kiểm chuột/bàn phím, reload, viewport 320/375px theo [bằng chứng](docs/evidence/UI-AUTH-theme-icons-20261205.md); không thay database.

### 0.1.5 Quy chuẩn giao diện cho agent — 05/12/2026

- [x] **UI-RULE01** Bổ sung `Agent.md` hướng dẫn CRM có animation, CSS cho control biểu mẫu, select dữ liệu có tìm kiếm, accessibility, responsive/sáng tối và kiểm tra trước bàn giao. Giữ các yêu cầu đã chốt về toast 5 giây và hover không gạch chân. Đây là quy định cho các lần phát triển tiếp theo, không đánh dấu các màn/component chưa triển khai là hoàn thành. [Tiến độ và kiểm chứng](docs/implementation-progress.md#ui-rule01--quy-chuẩn-giao-diện-cho-agent--05122026).

### 0.2 Đường dẫn và bằng chứng

Các đường dẫn dưới đây tính từ gốc repository. Phần “Tạo/sửa” nêu file hoặc thư mục chính cần triển khai, cho phép thêm file phụ trợ khi có chức năng cụ thể. Các file source/test chưa tồn tại là đầu ra phải viết ở bước tương ứng. Không tạo file test rỗng để đáp ứng tên đường dẫn.

Lệnh `php artisan`, `composer`, `vendor/bin/pint` và `npm` chạy trong backend. Lệnh `flutter` và `dart` chạy trong mobile. Các thư mục test ghi trong từng bước phải chứa test thật và số ca chạy phải lớn hơn 0. Mã AC/CN/MB/NT đặt trong tên test hoặc metadata và được liên kết ở docs/acceptance.md.

Trước integration_test, chạy `flutter devices`, chọn đúng máy trong docs/devices.md và đặt biến `TEST_DEVICE_ID` bằng ID thực tế trong phiên shell. Chạy lại trên từng máy thuộc kịch bản, ghi API URL/môi trường thử đã cấu hình. Thiếu máy hoặc dịch vụ thì giữ kiểm tra tương ứng ở trạng thái chờ.

B01 tạo health/smoke test và cấu hình test. Từ B02, test lỗi, rollback và tranh chấp dùng MySQL 9.6.0 thật trong database riêng. Migration mới phải được thử cả database sạch và bản nâng cấp có dữ liệu của bước trước. Trước lệnh có thể xóa/tạo lại schema, xác minh connection thực tế là database kiểm thử biệt lập.

Mỗi bước lưu bằng chứng vào `docs/evidence/Bxx-YYYYMMDD-HHMM.md`, gồm source revision hoặc mô tả working diff, phiên bản môi trường, lệnh, kết quả, mã nghiệm thu liên quan và phần còn chờ. Một lệnh chưa chạy giữ trạng thái chưa kiểm tra. Kết quả chạy với gateway fake chỉ chứng minh hành vi backend, không thay kết quả FCM/APNs và thiết bị thật.

**Rà soát 03/12/2026:** giữ210/278 theo nghiệm thu local, nhưng CI remote hiện KHONG_DAT và database đang dùng chỉ bật core; Flutter vẫn0/68. [Chi tiết CI, runtime và lượt test local bị chặn](docs/evidence/CRM-completion-audit-20261203.md). Không coi toàn bộ dự án hoặc điều kiện kiểm tra trên CI đã hoàn tất.

**Triển khai database 04/12/2026:** database đang dùng đã chuyển full, bật thu chi/công nợ,118bảng/29migration; bảo toàn dữ liệu cũ, kiểm tra và backup restore đạt. [Biên bản nâng full](docs/evidence/DATABASE-full-upgrade-20261204.md). Tổng checklist giữ210/278; kết quả CI và app vẫn theo phạm vi riêng.

**CI/CD 04/12/2026:** tạm dừng chạy tự động khi push/PR theo yêu cầu; chỉ giữ chạy thủ công. [Bằng chứng](docs/evidence/CI-paused-20261204.md). Checklist không đổi.

**Thống nhất database 04/12/2026:** code/config/công cụ chỉ còn một schema đầy đủ, bỏ lựa chọn core/full. Các module kho, thu chi/công nợ, hoàn tiền và báo cáo luôn được nạp; migration đã áp dụng và dữ liệu nguồn được giữ nguyên. [Bằng chứng kiểm tra và backup](docs/evidence/DATABASE-single-schema-20261204.md). Checklist vẫn 210/278.

**Debugbar local 04/12/2026:** Đã tạo lại package discovery bằng PHP8.4.28, khôi phục provider/năm route Debugbar; `/login` có mã khởi tạo, CSS và JavaScript đều HTTP200. PHP mặc định trên PATH là8.3.30 và bị platform check chặn; dùng đúng PHP8.4 cho Artisan/Composer. [Bằng chứng và backup phiên khách](docs/evidence/DEBUGBAR-20261204.md). Giữ tổng checklist nghiệp vụ210/278.

**PHP CLI và Composer 04/12/2026:** đã chuyển PHP mặc định của FlyEnv từ 8.3.30 sang 8.4.28. `php`, Composer 2.8.1 và Artisan đều dùng đúng PHP 8.4; Composer validate/platform check đạt. Không đổi dependency hoặc database, không backup SQL; tổng checklist giữ 210/278. [Bằng chứng](docs/evidence/PHP-CLI-Composer-20261204.md).

### 0.3 Kế hoạch kỹ thuật cho target Laravel–Vue–Flutter

Mục này và [đặc tả Laravel mục 0](docs/CRM_LARAVEL_IMPLEMENTATION.md#0-hướng-triển-khai-laravel-và-crm-vue) là chỉ dẫn hiện hành; lệnh/component/test Livewire trong baseline dưới chỉ dùng để kiểm kê và ánh xạ.

| Lớp | Trách nhiệm và việc cần thiết kế |
|---|---|
| Laravel domain | Action/query/DTO/Policy, transaction/locks, decimal/FIFO, ledger/balance/audit/outbox, version/idempotency và kết quả đã commit. Giữ một nguồn nghiệp vụ cho hai client; rà action cũ theo scope mới, không dời policy/công thức xuống Vue/Flutter |
| Laravel adapter cho office | Web auth mới bằng Inertia/session `web`/CSRF; giữ REST JSON `/api/office/v1/*` với Sanctum cookie/CSRF, controller Office, nguồn actor/kênh, ACL và lookup/result. Deployment production còn cần kiểm; office và mobile giữ middleware/token riêng |
| Vue CRM | Shell/navigation/pages/components quản lý văn phòng, tổng trong quyền + lọc sạp tại trang, dữ liệu read model và lệnh Admin hợp lệ. Client giữ chuỗi kg/tiền, version/request key, trạng thái validation/forbidden/stale/pending; server quyết định dữ liệu được đọc và tác động ghi |
| Flutter | API/device token và tác nghiệp một sạp theo contract riêng; giữ B20–B25 và Flutter0/68 lịch sử. Không suy app đã đạt từ Laravel/Vue test; trả/hoàn cấn nợ trước, dư hoàn tiền mặt và có lịch sử CRM |

Ngày 05/12 đã chọn Inertia 3 + Vue 3/Vite/TypeScript trong `backend/`, CSS riêng theo Stitch, không cần Vue Router/Pinia riêng cho auth. Lát cắt được giao hiện tại là đăng nhập/quên mật khẩu; tiếp tục audit route/source/consumer trước từng module nghiệp vụ và kiểm production deploy/cutover/rollback riêng. Office dùng session/cookie; kiểm CSRF trên mutation và origin/CORS/cookie; hợp đồng mobile `AuthDevice`/token/revoke vẫn độc lập. Không cấp device token cho Vue để lách office ACL hoặc dùng session CRM vượt guard mobile. Mọi list/detail/export/attachment/command/replay kiểm quyền và sạp hiện tại phía Laravel; client filter, route guard và nút ẩn không thay kiểm server.

Contract target phải mô tả query/filter/sort/pagination allowlist, tổng và snapshot/as_of, decimal dạng chuỗi/null, field nhạy cảm, nguồn attachment, version và lỗi validation/403/conflict/stale/unknown. Đối với command Admin nhập kho/điều chỉnh, chốt nguồn và kỳ/mốc quản lý, cutoff/COUNTING, transaction/idempotency và chống nhập trùng cùng lần nhận CRM–Flutter; không dùng ca giả hoặc endpoint cộng tồn riêng. Office/mobile có contract OpenAPI riêng và [handoff](docs/api-handoff.md); đối chiếu endpoint/DTO thực tế trước nối client và cập nhật đồng thời khi đổi source.

Chuyển theo lát cắt: contract Laravel có test → mẫu Vue được review → component/page có trạng thái thật → browser/auth/ACL → hồi quy backend và số liệu → cutover có rollback. Tồn gộp `(site_id, product_id)` trước phân trang, nhập kho Admin và điều chỉnh tồn có lịch sử là các pilot thuộc scope đã chốt. Backend đã thu hồi Livewire, không vận hành hai UI song song. Kiểm URL/asset legacy bị gỡ, attachment Office, job/retry và giữ proof/CSRF/Policy khi nối Vue.

Nghiệm thu tách Laravel domain/adapter/API, Vue component/contract/navigation/browser, và Flutter unit/widget/device. Laravel kiểm quyền/sạp, validation, rollback/replay/concurrency; Vue/browser kiểm deep link/refresh, auth hết hạn, dữ liệu tải/rỗng/lỗi, stale/pending và lệnh bị từ chối không sinh chứng từ. Công cụ Vue/browser runner chưa chọn; Dusk/Livewire/ảnh cũ chỉ chứng minh revision cũ, không thay bằng chứng Vue. Trả/hoàn và ca ghép cần test cấn nợ trước/actual payout/lịch sử mới; test Admin/F-C thủ công cũ không chứng minh target. Đợt bảo trì hiện hành sửa backend/test và đồng bộ tài liệu; kết quả thực chạy được ghi riêng tại tiến độ/bằng chứng, không tự chứng nhận từ nội dung plan.

## 1. Công nghệ và môi trường

**Checkpoint lịch sử 03/12/2026:** Checklist **210/278**, CRM **210/210**. B01–B19 hoàn tất local; **G-KHO và G-CRM DAT**. [Nghiệm thu B19](docs/evidence/B19-crm-acceptance-20261203.md): 139 phần CRM/API đạt, hồi quy core 2.006/full 2.772 ID, browser WEB01–WEB12 đủ 46/46, restore core/full, OpenAPI0.19.0, API handoff và runbook đã kiểm. [Source và lineage](docs/evidence/assets/B19-regression-source-lineage.json) xác định đúng các lượt/target; không cộng trùng ID. Điểm tiếp theo **B20.01**; Flutter **0/68**, G-APP chưa đạt. Tiền thực mặc định tắt; database dev không migrate/reset/seed. [Tiến độ](docs/implementation-progress.md).

**Mốc B17 trước B18:** B01–B17 hoàn tất local, **G-KHO DAT**. Khi đó checklist188/278, CRM188/210. [B17](docs/evidence/B17-cash-close-20261203.md) đóng11/11: core1925/16281 sạch; [inventory full2539/26162](docs/evidence/B17-regression-inventory-20261203.json) đạt theoIDcuối từ broad2531/26021 cùng targets, không gọi union là một lượt frozen2539. Target103/951 và pending guidance2/52 chồngID đều đạt; native2/44 và affected1/25 đạt sau sửa riêng helper bàn phím, giữ lượt lỗi1/9. OpenAPI0.17/core141/full198, PHPStan0/Pint/build/Node11/11 và hai recovery M11 exactcanonical đạt. 26migration cũ giữ nguyên. [Map CN/NT](docs/evidence/B17-acceptance-map-20261203.md) đóng phần CRM/API chốt/bàn giao; các báo cáo tổng hợp triển khai tạiB18 theo [hợp đồng](docs/b18-financial-reports-contract.md).

**Checkpoint B09 trước đó 02/12/2026:** B03.K2–B09.K2 đã đóng trong phạm vi lịch sử tại revision khi đó sau khi Unit/Pint/PHPStan/build, kiểm tra backend B09/hồi quy liên quan và toàn bộ Dusk crm-core21/21 (577 assertions) đạt trên MySQL9.6.0 + Headless Shell153.0.8010.52. Khi đó100/278 mục. Các đoạn ghi số liệu8.4 hoặc lỗi browser cũ bên dưới là lịch sử; xem [kiểm chứng9.6](docs/evidence/B09-mysql96-20261202.md) và [browser cuối](docs/evidence/B09-browser-windows-20261202.md). Không suy toàn bộ suite backend9.6, CI remote, G-KHO/G-CRM hoặc Flutter đã đạt.

Ngày 02/12/2026 người dùng quyết định chuyển từ MySQL 8.4 LTS sang MySQL **9.6.0 của FlyEnv** cho phát triển và kiểm thử. CI khóa image `mysql:9.6.0`. Đây là nhánh Innovation, không gọi là LTS. Bằng chứng đã chạy trên 8.4.13 bên dưới được giữ làm lịch sử; hồi quy 9.6 phải có kết quả riêng trước khi đóng các cổng. [Release notes MySQL 9.6](https://dev.mysql.com/doc/relnotes/mysql/9.7/en/news-9-6-0.html)

### 1.1 Bộ công nghệ dùng để bắt đầu

| Thành phần | Quyết định kỹ thuật | Thời điểm kiểm chứng |
|---|---|---|
| Backend và API | PHP 8.4, Laravel 13.x, REST dưới /api/v1 | Cài bản vá tương thích, ghi chính xác vào composer.lock và phiên bản runtime của CI |
| CRM | Laravel Inertia 3 + Vue 3, Vite/TypeScript, CSS riêng theo Stitch | Chốt ngày 05/12 cho auth trước; không thêm UI kit hoặc Vue Router/Pinia riêng. Nghiệp vụ/deployment production và nghiệm thu toàn CRM còn chờ; Livewire/Flux là baseline đã gỡ |
| MySQL | MySQL 9.6.0, InnoDB, utf8mb4 cho local, CI và staging | Kiểm tra server và mysql client, hai database riêng cho phát triển và kiểm thử. Khóa 9.6.0; kết quả CI phải được xác minh riêng |
| Xác thực | Office dùng Sanctum session cookie/CSRF và CORS; mobile giữ hợp đồng PAT/AuthDevice riêng | Không dùng token AuthDevice/mobile để lách quyền office hoặc session office để vượt device guard; xác minh cả revoke, scope, replay và lỗi xác thực |
| Việc nền | Queue database của Laravel, worker và scheduler riêng | Job chạy sau commit, lỗi job hiện trong giám sát và có thể chạy lại |
| Số thập phân | brick/math ở PHP, API truyền kg và tiền bằng chuỗi | Đúng HALF_UP và phân bổ phần lẻ ở ví dụ 37.875đ |
| Flutter | Android, iPhone và iPad; phiên bản máy đã khảo sát là Flutter 3.44.1/Dart 3.12.1 | B20 kiểm tra lại và khóa SDK/pubspec.lock, Android/Xcode, OS tối thiểu theo plugin và máy thực dùng |
| Giao diện thích ứng | LayoutBuilder, MediaQuery.sizeOf, NavigationBar/NavigationRail, form dùng chung ViewModel | B20 shell, B21–B23 màn hình và mốc 599/600, 839/840, dọc/ngang/cửa sổ iPad |
| Push và hộp thư | Hộp thư/outbox MySQL; gateway gửi FCM HTTP v1; app firebase_core/firebase_messaging và APNs | B03 làm server/CRM với gateway fake; B24 khóa SDK, cấu hình Firebase/APNs và thử push thật |
| Trạng thái Flutter | ViewModel theo tính năng, ChangeNotifier/Listenable của SDK, repository cho API và local | B20–B23 kiểm tra tải/lỗi/gửi lệnh và tra kết quả qua API thật |
| Kết nối và điều hướng | http và go_router | B20 chọn bản tương thích SDK, khóa sau smoke test |
| Dữ liệu trên máy | sqflite, flutter_secure_storage, cryptography | B20 bảo vệ token; B23 mã hóa SQLite, kiểm tra khóa/nháp và hạn đọc |
| Ảnh chứng từ | Laravel private filesystem trong local, private object storage hoặc volume có sao lưu ở staging | Truy cập qua kiểm tra quyền, giới hạn dung lượng và kiểm tra khôi phục |

Các phiên bản PHP/Laravel/MySQL và starter Livewire trong bảng/checkpoint cũ là thông tin nền backend đã có. Từ 05/12, frontend auth dùng Inertia 3 + Vue 3/Vite/TypeScript và session/CSRF theo yêu cầu mới; phiên bản cụ thể lấy từ lockfile, kết quả build/runtime được ghi tại bằng chứng UI-AUTH. Deployment production và các màn nghiệp vụ còn chờ; không tạo lại backend bằng starter Livewire.

MySQL dùng DECIMAL cho kg và tiền. Ràng buộc duy nhất theo trạng thái được thực hiện bằng cột sinh STORED và UNIQUE, chi tiết ở mục 3.1. Dùng MySQL 9.6.0/InnoDB cho kiểm thử transaction và các môi trường triển khai. [DECIMAL](https://dev.mysql.com/doc/refman/8.4/en/precision-math-decimal-characteristics.html) · [Generated columns](https://dev.mysql.com/doc/refman/8.4/en/create-table-generated-columns.html)

Flutter tổ chức view, ViewModel và repository theo tính năng. Phần ghi sổ yêu cầu API online, dữ liệu local hỗ trợ đọc và lưu nháp theo nghiệp vụ 1.9. [Flutter architecture](https://docs.flutter.dev/app-architecture/recommendations) · [Online-only writing](https://docs.flutter.dev/app-architecture/design-patterns/offline-first)

### 1.2 Kết quả kiểm tra máy lúc lập kế hoạch

- Có PHP 8.4.27 từ Herd và Composer 2.10.2. PHP có pdo_mysql, bcmath, sodium và pcntl.
- Có Flutter 3.44.1 stable, Dart 3.12.1 và Node 26.0.0. B01 phải build starter để chốt Node phù hợp với engines của các package.
- Có mysql client 8.4.13 và mysqld trong PATH. B01 xác minh kết nối, phiên bản server thực dùng, quyền tài khoản ứng dụng và cấu hình của từng connection.
- Khi bắt đầu B01, repository chỉ chứa tài liệu; hiện backend đã có, không khởi tạo lại. Mobile và CI Android/iOS chỉ được tạo tại B20 sau G-CRM.

Ngày 02/12/2026 đã chạy kiểm tra SQL trên một MySQL 8.4.13 tạm biệt lập. Các mẫu cột sinh + UNIQUE ở mục 3.1, CHECK ngày kỳ, FK RESTRICT, phép tính DECIMAL, snapshot REPEATABLE READ và rollback toàn bộ sau timeout 1205 đều đạt. Instance và dữ liệu thử đã được dọn. Đây là kiểm chứng phương án database, các kịch bản nghiệp vụ AC/CN vẫn chờ triển khai và chạy trên ứng dụng.

Pilot app tại B25 cần điện thoại Android, iPhone và iPad thật. B20 ghi model/OS, kiểm tra Xcode, công cụ dependency iOS, Apple Developer team, bundle ID và provisioning; B24 hoàn thiện APNs. Android pilot cần Google Play services phù hợp với FCM. Chốt OS tối thiểu từ giao của SDK, plugin và thiết bị thực tế, rồi đưa vào cấu hình build và ma trận kiểm thử. Các tài khoản, chứng thư và thiết bị là đầu vào cần có khi triển khai, chưa được xác minh trong lần cập nhật tài liệu này. [Flutter iOS deployment](https://docs.flutter.dev/deployment/ios) · [FCM setup](https://firebase.google.com/docs/cloud-messaging/flutter/get-started)

### 1.3 Khởi tạo Laravel và cấu hình phải bàn giao

**B01 dưới đây là quy trình bootstrap lịch sử:** các bước tải starter Laravel/Livewire, migrate và test mô tả nền cũ. Backend đã tồn tại; không chạy lại create-project hoặc reset DB. Target Vue cần thiết kế tích hợp trước, theo [đặc tả mục 0](docs/CRM_LARAVEL_IMPLEMENTATION.md#0-hướng-triển-khai-laravel-và-crm-vue); mục 1 cũ chỉ phục vụ kiểm kê/mapping môi trường và source.

**Mapping test/route lịch sử:** PHPUnit/Livewire, Dusk, `/crm/*`, `/api/v1/*`, `app/Livewire` và Blade là nền đã dùng. Target giữ kiểm thử Laravel domain/API phù hợp; test Vue component/contract/navigation/browser, route/build/auth và repository layout phải được thiết kế riêng, không coi Livewire test là bằng chứng Vue. Giữ tắt đăng ký công khai; office ACL và CSRF/auth không đồng nhất với token thiết bị Flutter.

Ứng dụng dùng một schema đầy đủ; `DomainServiceProvider` luôn nạp migrations/core và migrations/payments. Không còn `CRM_SCHEMA_PROFILE` hoặc binding service dự phòng theo phiên bản database. Hai thư mục migration giữ lịch sử và tổ chức nghiệp vụ. Mode STOCK_ONLY/STOCK_AND_CASH lưu trên ca, không thay lịch sử. Test có database guard, database/browser riêng và fixture concurrency đã commit; session/queue/cache và UUID/FK giữ kiểu framework cần.

## 2. Cấu trúc repository và trách nhiệm mã nguồn

**Cây thư mục legacy:** source Laravel/Livewire/Blade dưới đây là inventory nền cũ; chưa quyết định vị trí Vue, repo hoặc deploy target. Không tạo layout/component theo cây này trước thiết kế tích hợp mục 0.3.

Tạo cấu trúc theo từng bước. B01–B19 tạo backend/docs và module tiền từ B13. Toàn bộ mobile và workflow CI mobile được tạo từ B20. Cây dưới mô tả đích cuối của dự án.

```text
MarketCRM/
  backend/
    app/
      Http/Controllers/Api/V1/
      Http/Requests/
      Http/Resources/
      Livewire/
      Models/
      Policies/
      Modules/
        Identity/
        Catalog/
        Purchasing/
        Inventory/
        Sales/
        Transfers/                  # Source lịch sử; ngoài phạm vi mới, không scaffold/rollout lại
        Shifts/
        Reporting/
        Notifications/
        Audit/
        Payments/
        Cash/
        Receivables/
      Support/
    database/
      migrations/core/
      migrations/payments/
      factories/
      seeders/
    routes/
    tests/
      Unit/
      Feature/
      Concurrency/
  mobile/
    lib/
      app/
      core/api/
      core/storage/
      core/adaptive/
      core/notifications/
      features/
        notifications/
    test/
    integration_test/
  docs/
    openapi.yaml
    database.md
    acceptance.md
    operations.md
    devices.md
    notifications.md
    api-handoff.md
```

**Ranh giới target:** adapter Laravel cho CRM Vue và API Flutter dùng chung action/query/DTO/Policy còn áp dụng; Laravel duy nhất ghi transaction/chứng từ/ledger/audit/outbox. Adapter Office REST/cookie-CSRF đã có, không gọi HTTP vòng lại hoặc tái dùng mobile PAT để lách Office ACL. Client không thực thi policy hoặc công thức ghi sổ. Admin nhập/điều chỉnh tồn là lệnh quản lý riêng, staff/leader không có quyền qua web; tác nghiệp bán/thu/chốt ca giữ ở Flutter. Source Livewire trong cây thư mục trên chỉ là migration inventory, không là cấu trúc Vue phải tạo.

| Module | Trách nhiệm ghi |
|---|---|
| Inventory | Ghi stock_events, stock_movements và cập nhật stock_balances trong cùng giao dịch |
| Purchasing | Phiếu dự kiến, lần thực nhận và tạo lô, gọi Inventory để tăng tồn |
| Sales | Đơn, nhóm bán, phân bổ lô, đảo và trả, gọi Inventory để ghi lượng |
| Transfers · lịch sử, ngoài phạm vi mới | Source/bảng cũ cần giữ để audit và đối chiếu; không cấp lệnh ghi mới, kể cả Admin hoặc Flutter/API |
| Shifts | Kỳ chung, trạng thái từng điểm, ca, kiểm kê và bản chốt |
| Notifications | Outbox sự kiện, hộp thư, số thứ tự theo người nhận, thiết bị, tùy chọn nhận và lịch sử phát push |
| Payments | Phiếu thu, cấu phần, sửa phiếu, quyết định tài chính và nghĩa vụ hoàn |
| Receivables | Ghi receivable_entries và số dư tài khoản khách tại điểm |
| Cash | Phiên quỹ, cash_events, phần tiền dành cho lần chi, kiểm đếm và bàn giao |

Action cấp cao giữ transaction chung. Các hàm ghi sổ bên trong tham gia transaction đó. Một lần chốt bán phần 2 chỉ thành công khi toàn bộ đơn, kho, thu, quỹ, nợ và kết quả mã yêu cầu cùng commit.

## 3. Quy ước kỹ thuật cần có trước luồng ghi đầu tiên

### 3.1 Kiểu dữ liệu và ràng buộc

| Dữ liệu | Lưu và truyền |
|---|---|
| Khóa nội bộ | UUID lưu CHAR(36) CHARACTER SET ascii COLLATE ascii_bin, API trả chuỗi chuẩn. PK và FK cùng kiểu/collation. Mã hiển thị có unique riêng |
| Kg | DECIMAL(18,3), API dạng "12.350". Từ chối đầu vào vượt độ chính xác hoặc giới hạn |
| Đơn giá bán và giá vốn | DECIMAL(18,4). Giá vốn chưa biết là null |
| Tiền ghi sổ VND | DECIMAL(20,0), API dạng "37875" |
| Tiền dòng trước phân bổ | DECIMAL(38,7), giữ độ chính xác từ kg nhân đơn giá |
| Thời điểm | DATETIME(6), ứng dụng ghi giá trị UTC và connection dùng time_zone='+00:00'. API trả ISO 8601 có múi giờ |
| Ngày kỳ và ngày hẹn giá | DATE. Ngày hẹn của nhập mới lấy từ ngày lịch nhận tại Asia/Ho_Chi_Minh |
| Phiên bản | Số nguyên tăng dưới khóa, dùng cho preview, sửa chứng từ và công nợ |

DATETIME(6) không tự lưu hoặc chuyển múi giờ. Backend chuẩn hóa UTC trước khi ghi và gắn UTC khi đọc, còn nhãn ngày kỳ được tính riêng theo Asia/Ho_Chi_Minh. [MySQL date/time types](https://dev.mysql.com/doc/refman/8.4/en/datetime.html)

Tính bằng BigDecimal/BigInteger từ chuỗi, kiểm tra giới hạn trước khi ghi DECIMAL. Chuẩn hóa dấu phẩy hoặc dấu chấm trên Flutter thành chuỗi decimal chuẩn trước khi gửi. Tiền trên màn hình xác nhận lấy từ preview máy chủ. Các phép tính mẫu của client chỉ phục vụ nhập liệu. [brick/math](https://github.com/brick/math)

Dùng foreign key cho quan hệ nguồn, UNIQUE cho sự kiện nghiệp vụ và CHECK được ENFORCED cho giá trị trên cùng dòng. Các trường bắt buộc có NOT NULL, gồm trạng thái, ngày kỳ và tiền đã xác minh ở quyết định được duyệt. Các tổng liên bảng như tổng tiền nhóm, tổng lượng nhận trả, tổng giảm nợ hoặc chi hoàn được kiểm tra dưới khóa nguồn trong action. [MySQL CHECK constraints](https://dev.mysql.com/doc/refman/8.4/en/create-table-check-constraints.html)

FK tham chiếu đầy đủ PK hoặc UNIQUE của bảng nguồn. Composite FK theo site/shift/period có UNIQUE đầy đủ tương ứng trên bảng được tham chiếu, ví dụ UNIQUE(site_id, id) trên shifts. Các khóa UUID dùng cùng charset/collation. Quan hệ chứng từ dùng RESTRICT cho xóa và đổi khóa. [MySQL foreign keys](https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html)

Các giới hạn theo trạng thái dùng cột sinh STORED dưới đây. UNIQUE cho phép nhiều giá trị NULL, còn khóa sinh có giá trị thực thì phải duy nhất. Trạng thái và mã kỹ thuật dùng collation phân biệt hoa/thường, đầu vào được chuẩn hóa trước ghi. [MySQL indexes](https://dev.mysql.com/doc/refman/8.4/en/create-index.html)

| Giới hạn | Cột sinh và UNIQUE |
|---|---|
| Một kỳ ACTIVE | active_slot = CASE WHEN status='ACTIVE' THEN 1 ELSE NULL END, kiểu TINYINT, UNIQUE(active_slot) |
| Ngày bắt đầu của kỳ chưa hủy | live_start_date = CASE WHEN status<>'CANCELLED' THEN start_date ELSE NULL END, kiểu DATE, UNIQUE(live_start_date). CHECK(end_date = DATE_ADD(start_date, INTERVAL 1 DAY)) |
| Một ca OPEN hoặc COUNTING tại điểm | active_site_id = CASE WHEN status IN ('OPEN','COUNTING') THEN site_id ELSE NULL END, cùng CHAR(36)/ascii_bin với site_id, UNIQUE(active_site_id). Có thêm UNIQUE(site_id, business_period_id) |
| Một OPENING kho đã ghi tại điểm | posted_site_id = CASE WHEN status='POSTED' THEN site_id ELSE NULL END, UNIQUE(posted_site_id) |
| Một lần nhập nợ đầu tài khoản | posted_account_id = CASE WHEN status='POSTED' THEN account_id ELSE NULL END, UNIQUE(posted_account_id), cùng khóa và trạng thái READY |
| Một quyết định tài chính hiệu lực trên hồ sơ trả/đảo | effective_slot = CASE WHEN is_effective=1 THEN 1 ELSE NULL END, UNIQUE(source_type, source_id, effective_slot). Hai cột nguồn bắt buộc có giá trị |

Cột sinh chỉ phục vụ ràng buộc và được MySQL tính khi ghi các trường nguồn. Khi kích hoạt kỳ mới, chuyển ACTIVE cũ sang CLOSING trước rồi mới bật kỳ mới, cùng transaction và khóa lịch. Khi thay quyết định hiệu lực, giải phóng khóa hiệu lực của bản cũ trước rồi ghi bản mới trong cùng transaction. Kiểm thử cả hai request tranh khóa và hai ca đã CLOSED tại cùng điểm nhưng khác kỳ.

Migration tách thành core và payments. Chứng từ đã ghi sổ và ledger có quyền ghi được giới hạn trong module sở hữu. MySQL DDL có implicit commit, vì vậy chia bước tạo/đổi schema và backfill dữ liệu thành migration riêng, có điểm tiếp tục khi lỗi. Các migration dữ liệu thật đi theo hướng thêm cấu trúc và backfill có thể chạy lại. Mọi migration thay dữ liệu phải đối chiếu tổng trước và sau. [MySQL implicit commit](https://dev.mysql.com/doc/refman/8.4/en/implicit-commit.html)

### 3.2 Thứ tự migration và baseline schema lịch sử

Bảng sau ghi cấu trúc đã thiết kế/triển khai ở phạm vi cũ. M07 chỉ là lịch sử, không phải yêu cầu tạo hoặc phục hồi điều chuyển trong phạm vi mới; giữ dữ liệu/FK cũ và chốt phương án chuyển tiếp sau audit, không tự drop/reset.

| Nhóm | Bảng chính và phụ thuộc |
|---|---|
| M01 · Nền tảng | users, roles, permissions, user_sites, sites, token thiết bị, request_results, audit_logs, attachments, queue. Sau identity thêm push_installations, notification_events, notification_cursors, notification_inbox, notification_deliveries, notification_preferences. Khóa role/site sau khi tạo đầy đủ bảng nguồn |
| M02 · Danh mục và ca | products, suppliers, customers, business_periods, business_period_sites, shifts. Thêm cột sinh STORED và UNIQUE cho kỳ ACTIVE, nhãn kỳ chưa hủy và ca OPEN/COUNTING theo mục 3.1 |
| M03 · Nền kho và tồn đầu | opening_balances, lots, lot_cost_versions, opening_balance_lines, stock_locations, stock_balances, stock_events, stock_movements. Tạo lots trước bảng phiên bản giá, rồi bổ sung FK current_cost_version_id. FK nguồn nhận hàng được bổ sung ở M04 |
| M04 · Mua và nhận | purchase_plans, purchase_plan_lines, goods_receipts, goods_receipt_lines, lot_sale_price_suggestions. Thêm FK lô → dòng thực nhận |
| M05 · Bán | sales, sale_groups, sale_items, sale_corrections, sale_returns, sale_return_lines |
| M06 · Kiểm kê | waste_documents/lines, stock_condition_changes/lines, stock_counts/lines, inventory_adjustments/lines, shift_close_snapshots, shift_close_cost_lots |
| M07 · Điều chuyển — lịch sử, ngoài phạm vi mới | Baseline cũ: transfers/lines, transfer_receipts/lines, transfer_discrepancies, transfer_resolutions/links, transfer_return_receipts, transfer_compensations/confirmations/postings; FK stock_locations.transfer_id và vị trí TRANSIT. Giữ nguyên để audit/đối chiếu, không tạo phát sinh mới |
| M08 · Phần 2 cơ sở | customer_site_accounts, opening_receivables, receivable_entries, receivable_adjustments, cash_sessions, cash_events, cash_sources, cash_source_uses |
| M09 · Thu và sửa | payment_receipts, receipt_components, sale_settlement_snapshots, settlement_corrections, correction_refund_sources, refund_obligations. Nghĩa vụ hoàn có trước nghiệp vụ sửa phiếu |
| M10 · Trả và chi | return_financial_resolutions, refund_payout_intents, refund_payouts. Liên kết refund_obligations đã có từ M09 |
| M11 · Chốt tiền | cash_counts, cash_handovers và chứng từ giải quyết phần tranh chấp |

M01–M07 nằm trong core, M08–M11 nằm trong payments. Mỗi nhóm có thể gồm nhiều migration theo bước code cần dùng. M01 được hoàn thiện qua B01–B03, danh mục trong M02 làm ở B03 rồi bổ sung kỳ và ca ở B04. Các chỉ mục, FK và kiểm tra tổng được bổ sung cùng bước sử dụng bảng. Các bảng nguồn tạo trước quan hệ vòng. M03 chỉ có vị trí SITE đến khi M07 được áp dụng. SQL cho mỗi migration và khóa nghiệp vụ được ghi trong docs/database.md ngay khi triển khai nhóm đó.

### 3.3 Giao dịch, khóa và mã yêu cầu

Luồng ghi dùng thứ tự sau.

1. Xác thực tài khoản, trạng thái thiết bị và quyền truy cập phạm vi kết quả.
2. Chuẩn hóa dữ liệu, xác định operation và Idempotency-Key. Hash gồm nội dung nghiệp vụ, điểm, chứng từ và các phiên bản đã xác nhận.
3. Tra request_results. Cùng operation/key và payload đã thành công thì trả chứng từ cũ. Khác payload trả REQUEST_KEY_CONFLICT. Quyền xem hiện tại vẫn áp dụng.
4. Với mã mới, mở transaction và chiếm unique(operation, request_key). Lưu actor, phạm vi và payload_hash. Cạnh tranh cùng mã phải chờ transaction đầu hoặc trả REQUEST_IN_PROGRESS sau thời gian chờ có giới hạn.
5. Khóa các tài nguyên theo thứ tự chung ở bảng dưới, đọc lại ca và phiên bản.
6. Kiểm tra điều kiện nghiệp vụ, ghi chứng từ, ledger, số dư và audit.
7. Lưu kết quả thành công cùng transaction, commit rồi trả phản hồi.

request_results lưu result_reference cùng bản kết quả của lần ghi, gồm ID chứng từ, số lượng/tiền, trạng thái tại lần ghi và các phiên bản đã dùng. Replay lấy kết quả này rồi áp dụng quyền hiện tại. Trang chi tiết chứng từ có thể hiển thị thêm các sự kiện sửa về sau.

Thao tác kho ghi trong một sạp giữ khóa site và các nguồn theo thứ tự ổn định; số sạp lấy động, bốn sạp chỉ là dữ liệu ban đầu. Nhập NCC, bán, khách trả cùng sạp, kiểm kê và điều chỉnh phải giữ tính tuần tự/cutoff trong sạp đó. Không có lệnh khóa hai sạp để chuyển hàng hoặc ghi mới TRANSIT. Luồng Admin nhập/điều chỉnh cần thiết kế mốc quản lý và điều kiện COUNTING/cutoff riêng, không tạo ca POS giả. Quy tắc khóa điều chuyển cũ chỉ còn là căn cứ audit lịch sử, không là yêu cầu triển khai lại.

| Thứ tự | Tài nguyên |
|---|---|
| 1 | Khóa lịch dùng chung nếu thao tác thay kỳ hoặc mở ca, rồi sites theo ID |
| 2 | shifts và cash_sessions liên quan |
| 3 | customer_site_accounts theo ID trong phần 2 |
| 4 | Chứng từ nguồn theo loại và ID, gồm đơn/dòng gốc, phiếu nhập/điều chỉnh cùng sạp, quyết định tài chính, nghĩa vụ hoặc lần chi; nguồn điều chuyển cũ chỉ phục vụ audit lịch sử |
| 5 | stock_locations, lots và stock_balances theo thứ tự ổn định |

Thao tác mở, đóng kỳ và mở ca phải dùng cùng khóa lịch. Đóng ca tại điểm chỉ cập nhật ca, việc đánh dấu kỳ CLOSED thực hiện bằng lệnh riêng theo thứ tự trên. Điều này tránh khóa điểm trước rồi chờ khóa lịch. Khóa lô dùng cho cập nhật giá và chụp phiên bản, giữ theo thứ tự ID.

Connection ghi dùng READ COMMITTED, khai báo rõ trong cấu hình và xác minh sau khi kết nối. Mọi đường nhập/bán/điều chỉnh cùng giữ khóa site đến commit, kể cả lúc chưa có dòng stock_balance. Đọc lại điều kiện nghiệp vụ sau khi đã giữ đủ khóa. Dùng SELECT ... FOR UPDATE trong transaction cho dòng cần cập nhật. Truy vấn khóa có chỉ mục theo site, nguồn và thứ tự FIFO để giới hạn lượng dòng bị khóa. [MySQL locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html)

Deadlock 1213/SQLSTATE 40001 và lock wait timeout 1205 phải thoát action, rollback toàn bộ transaction rồi mới thử lại. InnoDB thường chỉ rollback câu lệnh bị timeout, nên không được bắt lỗi rồi tiếp tục ghi trong transaction đó. Tổng tối đa 3 lần thực thi, có khoảng chờ ngắn thay đổi, giữ nguyên key và payload. Hết giới hạn trả lỗi có thể thử lại, không công bố thành công khi chưa commit. [MySQL error handling](https://dev.mysql.com/doc/refman/8.4/en/innodb-error-handling.html)

Duplicate key 1062 được phân loại theo tên constraint. Nếu trùng request_results, rollback lần tranh mã rồi đọc kết quả đã commit bằng transaction mới, kiểm tra actor, quyền và payload_hash trước khi replay. Trùng khóa nghiệp vụ trả lỗi phù hợp như kỳ/ca đã tồn tại. Hết thời gian chờ mã yêu cầu trả REQUEST_IN_PROGRESS. Khi mất kết nối quanh commit, coi kết quả là chưa xác định và tra lại bằng cùng key trước khi thực hiện tiếp.

request_results thành công sống cùng thời gian lưu chứng từ. Nếu transaction rollback thì mã mới đó có thể thử lại với nội dung cũ. GET kết quả có thể trả chưa thấy mã trong lúc transaction đầu chưa commit. Client chờ hoặc gửi lại cùng key. Hết timeout chỉ biểu thị chưa rõ kết quả, client giữ nguyên mã cho đến khi tra được kết quả hoặc lỗi xác định.

### 3.4 Hợp đồng API và màn hình

docs/openapi.yaml được cập nhật theo từng module. Mọi endpoint ghi mô tả actor/kênh/quyền, điều kiện ca hoặc mốc quản lý, key, payload, success, lỗi 422/409 và gửi lại. Với tác nghiệp tại sạp, expected_shift_id phát hiện đổi ca ngoài ý muốn; máy chủ lấy ca thật từ sạp phân công và suy business_period_id từ ca. Với nhập kho/điều chỉnh tồn Admin, thiết kế hợp đồng mốc/kỳ quản lý theo [phạm vi Admin](docs/crm-admin-scope.md), không buộc mở ca POS hoặc dùng ca giả; vẫn kiểm COUNTING/cutoff/ca đã khóa. Action Admin riêng đã có, không tự bỏ điều kiện ca của action tác nghiệp tại sạp.

| Dạng phản hồi | Nội dung tối thiểu |
|---|---|
| Ghi thành công | operation, request_key, document_id, trạng thái, site_id, shift_id, business_period_id, thời điểm ghi và kết quả nghiệp vụ |
| 202 | REQUEST_IN_PROGRESS, operation, request_key và khoảng chờ tra lại |
| 409 | Mã nghiệp vụ, thông báo tiếng Việt, phiên bản mới hoặc preview mới khi được phép xem |
| 422 | Mã lỗi dữ liệu và lỗi theo từng trường |
| Danh sách/báo cáo | data, phân trang, bộ lọc thực dùng, mốc dữ liệu, quyền và trạng thái hoàn chỉnh |

Preview bán qua API trả danh sách lô, version số dư, tiền nhóm và token gắn actor/site/ca/payload/thời hạn. PostSale tính lại dưới khóa; thay phân bổ/tiền cần Flutter xác nhận lại và giữ request key trước gửi. CRM chỉ đọc đơn/FIFO đã ghi; Vue form quản lý phải giữ key/version khi pending theo contract được thiết kế. Cơ chế Livewire form cũ chỉ là tham chiếu, không mở bán trên web.

Token thiết bị/Sanctum và AuthDevice thuộc hợp đồng mobile hiện có, tiếp tục kiểm tài khoản/sạp/quyền/revoke. Office auth/ACL/CSRF đã có trong adapter REST; không mặc định mọi endpoint office nhận mobile token hoặc session CRM thay token thiết bị. Resource/export/ảnh và command/replay kiểm scope hiện tại tại Laravel; contract client không được cấp thêm quyền.

#### 3.4.1 Contract trả hàng cấn nợ trước và lịch sử CRM

Quyết định KH tại [quy tắc trả hàng](docs/crm-counter-returns.md) đã được thể hiện trong endpoint/schema `DEBT_FIRST`; giữ contract server sau khi nối client:

| Giá trị | Nguồn và quy tắc server |
|---|---|
| R | Giá trị đúng sản phẩm/dòng/kg thực trả của đơn gốc, kiểm lượng/giá trị trả lũy kế; trả Su su 200.000đ trong đơn 500.000đ chỉ có R=200.000đ |
| D trước | Nợ hiện tại đã xác minh của đúng khách tại sạp bán gốc, đọc/kiểm version dưới khóa khi ghi. Gồm nợ từ đơn khác cùng sạp; không dùng dư nợ toàn hệ thống, nợ riêng đơn hoặc cache client |
| C | `min(R, D trước)`, cấn nợ tự động; không cho nhập tay hoặc giới hạn theo khoản chưa trả lúc mua của đơn |
| F | `R − C`, phần phải hoàn tiền mặt; nợ sau=`D trước − C`. Khách không có công nợ hợp lệ có D=0; thiếu/chưa khởi tạo dữ liệu không phải 0 |

R=C+F, C/F/nợ sau không âm. Ví dụ R=200.000đ: D=300.000đ → C=200.000đ/F=0/nợ sau100.000đ; D=150.000đ → C=150.000đ/F=50.000đ/nợ sau0; D=0 → C=0/F=200.000đ. Đơn đã thanh toán đủ vẫn cấn nợ đơn khác còn tại cùng sạp; nợ sạp khác không tham gia. Không phân bổ thu nợ cộng dồn ngược về từng đơn, không sửa snapshot thanh toán đơn gốc.

Nhân viên đủ quyền nhận từng dòng/kg và xác nhận qua Flutter tại sạp gốc, không chờ Admin thường lệ. Preview Laravel trả R/D trước/C/F/D sau, nguồn/version; client không sửa phép chia. Khi bán/thu nợ/trả đồng thời làm đổi nợ hoặc nguồn, server kiểm lại dưới khóa, trả stale/preview mới và yêu cầu xác nhận lại, không âm nợ. Ghi chứng từ trả, phần kho/doanh thu theo contract nguồn/tình trạng, giảm nợ C, nghĩa vụ F, audit/outbox/result nhất quán và replay đúng một lần. Không tự xem mọi hàng trả là SELLABLE. C=0 không tạo bút giảm nợ 0; F=0 không tạo phiếu chi. Giữ cố định phép chia sau ghi; thu nợ về sau không viết lại phiếu trả cũ.

F là khoản **phải hoàn**, không phải tiền đã giao. Chỉ xác nhận thực giao tiền mới ghi phiếu chi/cash event và tăng đã hoàn; thiếu quỹ/chưa giao/unknown giữ phần còn phải hoàn hoặc trạng thái cần xác minh, không ghi cash event giả hay bắt Admin duyệt lại phép chia. Intent/reservation, ca/cutoff, nguồn quỹ, người nhận và cancel/confirm/recovery dùng API/state hiện có; giữ giới hạn/idempotency và chống hai lần chi cùng nghĩa vụ.

CRM Vue đọc danh sách/chi tiết theo khách/sạp/thời gian/trạng thái và export trong quyền: đơn/dòng/lượng/tình trạng/lũy kế/R; D trước/C/D sau và bút sổ nợ; F/đã chi/còn phải hoàn, từng phiếu chi/quỹ/ca/người nhận; actor/device/kênh/thời gian/lý do/request/result và lịch sử sửa/đảo. Mỗi phát sinh có ID nguồn liên kết, mở được từ đơn/phiếu trả/tài khoản khách. Báo cáo tách giá trị hàng trả, cấn nợ, thu nợ bằng tiền, hoàn thực chi và còn phải hoàn; C không là thu tiền, F không giảm nợ lần hai hoặc trừ doanh thu hai lần. GET/deep link không ghi giao dịch; CRM không có POS/chi hộ sạp.

Audit dữ liệu/contract/state/guard cũ và thiết kế chuyển tiếp trước rollout. Giữ hồ sơ đã ghi/pending/obligation/intent/chi và ledger, không tự tính lại C/F, approve/pay/chuyển trạng thái hoặc nhận kho lại theo công thức mới. Chứng từ sai xử lý bằng sửa/đảo có quyền/lý do/liên kết và đối chiếu tiền thực, không sửa/xóa đè lịch sử. Mapping B08/B16/B18/B21/B22/WEB10/NT09 phải có test mới theo mục 7.1; backend đã có API/migration cho chính sách mới; không tăng tick baseline hoặc chứng nhận client từ việc cập nhật tài liệu.

### 3.5 Báo cáo, định giá và việc nền

Nguồn chuẩn theo nghiệp vụ 1.9 gồm stock_movements cho kho, sales và chứng từ giảm doanh thu cho bán, receivable_entries cho nợ, cash_events cùng các sửa nguồn hợp lệ cho quỹ. Bảng số dư được đối chiếu với ledger bằng lệnh chỉ đọc.

Một báo cáo gồm nhiều câu SQL dùng connection đọc riêng vào cùng database, đặt REPEATABLE READ trước khi bắt đầu transaction và mở WITH CONSISTENT SNAPSHOT, READ ONLY. Toàn bộ truy vấn báo cáo là consistent read trong transaction đó, không xen locking read hoặc ghi dữ liệu. Kết thúc bằng commit/rollback kể cả khi xuất lỗi, không để thiết lập này làm đổi connection ghi của request/worker sau. Biên bản chốt được ghi trong transaction nghiệp vụ đang giữ khóa ca và điểm. Báo cáo toàn hệ thống dùng chung snapshot và mốc as_of cho các sạp trong quyền, tổng hợp tồn riêng từng sạp. TRANSIT cũ nếu có phải có phương án audit/đối chiếu riêng trước rollout; không tự bỏ số cũ, đưa về 0 hoặc tính thành tồn bán được. Báo cáo định giá nhận thêm cost_as_of, chọn phiên bản từng lô trong cùng snapshot đọc. [MySQL transaction isolation](https://dev.mysql.com/doc/refman/8.4/en/innodb-transaction-isolation-levels.html)

Lệnh nghiệp vụ ghi posted_at từ máy chủ sau khi lấy khóa và ngay trong lần ghi sổ. Chứng từ bán, kho và tiền cùng thao tác có chung mốc ghi. Bản chốt lưu ID/sequence nguồn thuộc phạm vi và số đã chụp. Xuất báo cáo lưu bộ lọc, mốc đọc, phiên bản giá và kết quả xuất để có thể truy lại đúng số đã gửi.

Job chạy sau commit, nhận ID nguồn và phiên bản cần xử lý. Job giá vốn chỉ công bố kết quả hiện hành khi phiên bản yêu cầu còn khớp current_cost_version_id. Kết quả cũ có thể phục vụ truy vấn lịch sử theo phiên bản. Mỗi lô lưu trạng thái/yêu cầu tính lại bền vững trong cùng transaction chốt giá, scheduler tìm phần còn chờ để phục hồi cả trường hợp đã commit nhưng tiến trình chết trước khi đưa job vào queue. [Laravel transactions](https://laravel.com/docs/13.x/database#database-transactions) · [Jobs and transactions](https://laravel.com/docs/13.x/queues#jobs-and-database-transactions)

Báo cáo hiện tại của MVP truy vấn trực tiếp từ ledger. Kết quả tính nền dùng cho bản xuất hoặc dữ liệu có mốc chụp rõ, gắn cả phiên bản giá và mốc dữ liệu. Cache chỉ dùng lại cho đúng bộ lọc, mốc dữ liệu và bộ phiên bản đó. Một kết quả đúng giá nhưng thiếu phát sinh bán mới phải được tính lại cho mốc mới.

Ảnh được upload qua bước riêng, trả attachment_id thuộc tài khoản và phạm vi điểm. Khi chốt, xác thực rồi gắn ảnh vào chứng từ. Dọn tệp tạm quá hạn bằng job, giữ ảnh đã gắn theo chính sách lưu chứng từ.

### 3.6 Flutter trên điện thoại và iPad

AppShell dùng kích thước cửa sổ qua MediaQuery.sizeOf, từng vùng dùng LayoutBuilder. Các mức mặc định là dưới 600, 600–839 và từ 840 logical pixel, theo nghiệp vụ 13.1. Layout có thể thu về một cột nếu cỡ chữ hoặc chiều cao không đủ. ViewModel, repository, draft_id và request_key nằm ngoài nhánh widget thay đổi theo kích thước. Các biến thể bố cục dùng chung form và validation. [Flutter adaptive layout](https://docs.flutter.dev/ui/adaptive-responsive/general)

| Hạng mục | Yêu cầu code |
|---|---|
| Điều hướng | NavigationBar khi hẹp, NavigationRail khi đủ rộng. Route và bản ghi đang chọn giữ nguyên khi thay bố cục |
| Bán/thu tiền | Chọn sản phẩm bên cạnh giỏ khi đủ rộng, tóm tắt tiền luôn truy cập được. Form một cột khi hẹp. Trên iPad không kéo ô nhập trải hết chiều rộng |
| Danh sách/chi tiết | Nhận NCC, kiểm kê và hộp thư dùng hai vùng khi đủ chỗ; app tác nghiệp tại sạp phân công duy nhất, không có menu điều chuyển. Mở chứng từ từ push đi qua cùng router và policy |
| Nhập liệu | SafeArea, viewInsets và cuộn tới ô đang focus. Bàn phím kg lẻ, bàn phím ngoài, dấu phẩy/dấu chấm và text scale 200% được thử |
| Khôi phục | Lưu nháp trước thay ngữ cảnh/đi background, giữ trạng thái gửi khi resize. Resume tra request_key trước khi cho gửi lại |
| Apple target | Runner hỗ trợ iPhone và iPad, dọc/ngang và đa nhiệm theo OS được hỗ trợ. Không đặt yêu cầu toàn màn hình để né bố cục iPad |
| Ảnh và tệp | Luồng chụp/chọn ảnh có xử lý từ chối quyền, hủy picker và phục hồi form. Tệp tạm gắn đúng tài khoản/điểm |

B20 tạo shell/build sau G-CRM, B21–B22 làm màn hình, B23 kiểm tra offline/giao diện, B24 làm push và B25 nghiệm thu bản ký trên máy thật. docs/devices.md lưu model, OS thấp nhất được hỗ trợ, một OS mới trong đợt phát hành, kích thước cửa sổ, cỡ chữ, phiên bản build và kết quả. Không dùng riêng kết quả simulator để xác nhận push và secure storage trên bản phát hành.

### 3.7 Hộp thư và push

Giai đoạn CRM triển khai inbox, outbox, quyền và hợp đồng thiết bị trên server; cấu hình phát push production chưa bật. Việc nhận push, xin quyền native và điều hướng app được thực hiện tại B24 sau khi CRM đã đạt G-CRM.

**Gateway và thiết bị (đã hoàn tất phía backend ngày 04/12/2026).** Dùng `firebase_core` + `firebase_messaging` trên Flutter; phía Laravel đã triển khai `FcmHttpV1PushGateway` dùng HTTP client + ký JWT RS256 OAuth2 (`https://www.googleapis.com/auth/firebase.messaging`, không cần thêm package) gửi trực tiếp tới FCM HTTP v1 (`/v1/projects/{project}/messages:send`), hỗ trợ cả Android (`channel_id` mặc định `marketcrm_alerts`) và iOS/APNs (`apns-priority: 10`). Bật chạy thật bằng `PUSH_ENABLED=true`, `PUSH_DRIVER=fcm`, `PUSH_DISPATCH_AFTER_COMMIT=true`, `PUSH_PROJECT`/`FCM_PROJECT_ID` và `FCM_CREDENTIALS_PATH` (hoặc `FCM_CREDENTIALS_JSON`) ngoài Git. **Lưu ý quan trọng cho team Flutter:** trường `fid` trong API `PUT /api/v1/me/push-installations/{installationId}` lưu **FCM registration token** lấy từ `FirebaseMessaging.instance.getToken()` (và cập nhật qua `onTokenRefresh`), vì `FcmHttpV1PushGateway` truyền trực tiếp `$address->fid` vào `message.token` của FCM HTTP v1. Sanctum vẫn xác thực người dùng và phiên thiết bị (`auth.device`). [FCM Flutter registration](https://firebase.google.com/docs/cloud-messaging/flutter/get-started) · [FCM Message API](https://firebase.google.com/docs/reference/fcm/rest/v1/projects.messages)

| Bảng core | Trường và ràng buộc cần có |
|---|---|
| push_installations | installation_id UUID, user_id và auth_device_id đang liên kết, platform, environment/project, fid (FCM registration token), fid_hash, binding_version, ownership_secret_hash, permission_status, last_seen_at, revoked_at. UNIQUE(project, fid_hash). Cập nhật địa chỉ hoặc đổi tài khoản tăng binding_version |
| notification_events | id, event_key CHAR(64)/ascii_bin duy nhất, type, source_type/id/version, site_ids và recipient_ids chụp lúc phát sinh, created_at, available_at, expires_at, trạng thái và lease. event_key là hash nội dung định danh sự kiện nghiệp vụ, không lấy thời gian chạy job |
| notification_cursors | user_id duy nhất, last_sequence. Worker khóa dòng người nhận, cấp sequence rồi ghi inbox trong cùng transaction để mốc đọc phản ánh thứ tự đã commit |
| notification_inbox | id, event_id, user_id, recipient_sequence, category, source_ref, created_at, read_at, resolved_at. UNIQUE(event_id, user_id) và UNIQUE(user_id, recipient_sequence). Nội dung chi tiết được dựng theo quyền hiện tại |
| notification_deliveries | inbox_id, installation_id, binding_version, status, attempts, next_attempt_at, lease_until, provider_message_id, error_code. UNIQUE(inbox_id, installation_id, binding_version) |
| notification_preferences | user_id, category (`purchase`, `transfer`, `cost`, `stocktake`, `shift`, `sales`, `announcement`, `finance`), push_enabled. UNIQUE(user_id, category). Quyền hệ điều hành vẫn áp dụng độc lập |
| notification_announcements | id, code duy nhất, scope_type (`ALL_SITES`/`SELECTED_SITES`/`SELECTED_USERS`), site_ids, target_user_ids, title, body, version, created_by. Lưu các thông báo tổng Admin gửi từ CRM (`/api/office/v1/notifications/announcements`) |

**Hợp đồng cụ thể để team Flutter truyền FCM token sang backend lưu trữ:**

1. **Đăng ký / cập nhật token:** `PUT /api/v1/me/push-installations/{installationId}` (`installationId` là UUID v4 sinh một lần cho bản cài app, lưu trong `flutter_secure_storage`).
   - Headers: `Authorization: Bearer <access_token>`, `X-Device-ID: <device.id>`, `Accept: application/json`, `Content-Type: application/json`.
   - Request JSON:
     ```json
     {
       "platform": "android",
       "fid": "<FCM registration token từ FirebaseMessaging.instance.getToken()>",
       "permission_status": "authorized",
       "binding_secret": "<tùy chọn: chỉ bắt buộc khi tài khoản/thiết bị mới tái sử dụng installationId đã thu hồi>"
     }
     ```
     - `platform`: `android` | `ios` | `ipados`.
     - `fid`: chuỗi ASCII in được tối đa 2048 ký tự (`/\A[!-~]+\z/`), **duy nhất theo `(project, fid_hash)`**; nếu trả `422` trùng `fid` từ phiên cũ chưa thu hồi, gọi `FirebaseMessaging.instance.deleteToken()` rồi `getToken()` để xin token mới hoặc thu hồi phiên cũ.
     - `permission_status`: `authorized` | `provisional` | `denied` | `not_determined` (backend chỉ tạo delivery push cho `authorized` hoặc `provisional`, nhưng app vẫn nên gửi `denied`/`not_determined` để đồng bộ trạng thái).
   - Response `200 OK`:
     ```json
     {
       "installation_id": "<uuid>",
       "binding_version": 1,
       "binding_secret": "<64-hex secret — lưu vào flutter_secure_storage, không ghi log>"
     }
     ```
2. **Khi nào Flutter phải gọi lại `PUT`:**
   - Ngay sau khi đăng nhập thành công (`POST /api/v1/auth/login`) và có kết quả xin quyền thông báo + FCM token (trên iOS/iPadOS cần có APNs token trước).
   - Khi `FirebaseMessaging.instance.onTokenRefresh` phát ra token mới.
   - Khi ứng dụng quay lại foreground và trạng thái quyền OS (`permission_status`) thay đổi so với lần đồng bộ trước.
3. **Thu hồi & đổi tài khoản:**
   - Khi người dùng bấm đăng xuất online: gọi `DELETE /api/v1/me/push-installations/{installationId}` (`200 {"revoked": true}`) rồi mới gọi `POST /api/v1/auth/logout`. Backend cũng tự thu hồi mọi `push_installations` của thiết bị khi logout, khóa user, đổi mật khẩu hoặc bị thu hồi thiết bị.
   - Khi đổi tài khoản trên cùng máy: **nên sinh `installationId` UUID mới** (hoặc gửi kèm `binding_secret` của bản cài đã thu hồi nếu tái sử dụng cùng `installationId`), đồng thời gọi `deleteToken()` + `getToken()` nếu cần bảo đảm tách biệt hoàn toàn giữa 2 user.
   - Khi thiết bị báo lỗi `UNREGISTERED` ở backend: `SendPushDelivery` tự thu hồi `push_installations`; lần kế app mở lên và `onTokenRefresh`/`getToken()` gửi lại `PUT` sẽ tự phục hồi liên kết với `binding_version` mới.
4. **Xử lý tin nhận từ Firebase trên Flutter:**
   - Payload FCM backend gửi luôn không nhạy cảm: `notification: {title: "MarketCRM", body: "Bạn có thông báo mới"}`, `data: {notification_id: "<uuid>", link_token: "<64-hex>"}`.
   - Foreground (`onMessage`), background/terminated (`onMessageOpenedApp` / `getInitialMessage`): lấy `notification_id`, kiểm tra đã đăng nhập đúng phiên, gọi `GET /api/v1/notifications/{notification_id}` để nhận `source.title`, `source.body`, `source.route` (đã kiểm quyền hiện tại trên server) rồi hiển thị/điều hướng. Các nguồn gồm đơn bán mới cho quản lý sạp (`type: sale.posted`, `category: sales`, `route: /crm/sales/{id}`, gồm cả bán chịu 100%, thay thông báo phiếu thu CHECKOUT để tránh trùng), phiếu thu nợ riêng (`type: payment-receipt.posted`, `category: finance`, `route: /crm/payment-receipts/{id}`) và thông báo tổng Admin (`type: admin.announcement`, `category: announcement`, `route: /crm/notifications/announcements/{id}`).
   - Tạo sẵn Android Notification Channel có ID khớp `FCM_ANDROID_CHANNEL_ID` (mặc định `marketcrm_alerts`, importance `HIGH`).

Các FK identity được tạo sau users và sites. Nguồn chứng từ dùng loại được liệt kê rõ và resolver của module sở hữu. Adapter tiền/nợ chỉ đăng ký khi payments đã bật; schema core và worker core không truy vấn bảng payments. Mỗi loại sự kiện có recipient resolver, điều kiện còn cần xử lý, template và route trong docs/notifications.md, bám bảng nghiệp vụ 13.3.

**Luồng phát bền vững.** Action ghi RecordNotificationEvent trong cùng transaction với chứng từ. Trường hợp rollback không có sự kiện. Sau commit có thể đánh thức worker ngay, scheduler mỗi phút tìm việc pending hoặc lease quá hạn để khôi phục khi enqueue bị mất. Worker nhận lease trong transaction ngắn, tạo inbox theo từng người còn quyền và tạo delivery cho các bản cài hợp lệ. Gọi FCM ngoài transaction giữ khóa. Kiểm tra lại binding_version, phiên thiết bị, quyền, tùy chọn push và trạng thái nguồn ngay trước gửi.

Khi dịch vụ nhận yêu cầu, lưu PROVIDER_ACCEPTED cùng message ID, không đổi read_at. Lỗi tạm thời 429/5xx retry theo Retry-After hoặc exponential backoff có jitter, tối đa 10 lần và trong expires_at. UNREGISTERED vô hiệu địa chỉ. INVALID_ARGUMENT phải phân biệt lỗi payload trước khi loại địa chỉ. Lỗi cấu hình xác thực được cảnh báo để sửa và chạy lại. Mất phản hồi sau gửi có thể làm push lặp; hộp thư chống trùng bằng constraint, client khử lặp banner theo notification_id, nghiệp vụ không chạy từ callback. [FCM registration maintenance](https://firebase.google.com/docs/cloud-messaging/manage-tokens)

Mặc định push hết hạn sau 24 giờ hoặc sớm hơn khi việc cần xử lý đã kết thúc. TTL áp dụng cho việc gửi push; outbox được phục hồi muộn vẫn tạo hộp thư cho sự kiện nghiệp vụ nếu người nhận còn quyền, rồi bỏ delivery hết hạn. Hộp thư giữ lịch sử và liên kết tới trạng thái mới nhất. Nhắc giá dùng event_key theo nhóm/người/ngày Asia/Ho_Chi_Minh, gộp các lô quá hạn đang thiếu giá. Scheduler và worker kiểm tra lại điều kiện, không phát lại một nhắc đã phát trong cùng ngày. Các mặc định TTL/retry được cấu hình và đo ở pilot.

**Quyền và vòng đời tài khoản.** API lấy user_id từ Sanctum, ràng buộc installation với phiên thiết bị hiện hành, không cho ghi đè registration của thiết bị khác. Đổi tài khoản trên cùng bản cài phải kết thúc liên kết cũ rồi gắn liên kết mới với version mới. Logout/thu hồi token/khóa tài khoản vô hiệu thiết bị nhận cùng phạm vi. Đăng xuất offline xóa dữ liệu/banners trên máy, hủy đăng ký phía SDK khi thực hiện được và đồng bộ thu hồi khi nối mạng. Push đã được nhà cung cấp nhận có thể đến muộn nên payload chỉ gồm lời nhắc chung, notification_id và mã liên kết không chứa thông tin nghiệp vụ. Không dùng topic do client tự đăng ký để phân quyền điểm. API hộp thư, số chưa đọc, nguồn và ảnh đều kiểm tra quyền hiện tại.

**API và giao diện.** GET /notifications phân trang theo cursor ổn định, lọc nhóm/điểm/trạng thái đọc và trả unread_count cùng through_sequence theo người nhận. PUT /notifications/read-all nhận mốc máy chủ đã cấp, cập nhật các mục còn quyền có sequence không lớn hơn mốc. Các mục được tạo sau mốc vẫn chưa đọc. PUT read từng mục là idempotent. CRUD thiết bị và thiết lập dùng endpoint tại mục 16 của plan gốc, không yêu cầu ca mở và không ghi ledger. Router ánh xạ notification_id qua GET detail có quyền, không điều hướng theo URL tùy ý trong payload.

Flutter xin quyền trong ngữ cảnh giải thích sau đăng nhập, xử lý trạng thái chưa hỏi, đã cấp, từ chối và thay đổi trong Settings. Foreground dùng onMessage để tải hộp thư và hiển thị một banner trong app. Background dùng thông báo hệ thống với payload alert chung. Xử lý getInitialMessage và onMessageOpenedApp qua hàng đợi điều hướng sau khởi tạo, xác thực và kiểm tra chủ sở hữu. Callback nền chỉ hỗ trợ cập nhật tín hiệu, không ghi kho/tiền hoặc phụ thuộc vào việc chạy nền để đồng bộ đủ. Khi mở/resume/có mạng, tải hộp thư; CRM làm mới định kỳ khi tab đang hoạt động. [FCM message handling](https://firebase.google.com/docs/cloud-messaging/flutter/receive-messages)

Thông báo đang đến không đổi điểm hoặc thay form đang nhập. Khi người dùng chạm để mở, lưu nháp, kiểm tra quyền nguồn và hiển thị rõ điểm/ca của chứng từ trước thao tác. Số chưa đọc lấy từ server sau đồng bộ, không tự tăng từ số push nhận được. Cache hộp thư tuân theo B23. Android có channel theo nhóm và quyền thông báo phù hợp OS; iPhone/iPad có Push Notifications capability, background modes theo cấu hình Firebase và APNs đúng môi trường. Bí mật OAuth, APNs và khóa ký nằm ngoài repository/app.

## 4. Thứ tự thực hiện và baseline lịch sử

Bảng B01–B25 giữ mã/phụ thuộc lịch sử để truy vết. Phạm vi mới bỏ B09/B10 và phần điều chuyển ghép trong B21/B25; không dùng chúng làm phụ thuộc phải phục hồi. Trước khi code lại phải xác định công việc/tiêu chí còn áp dụng theo [sạp độc lập](docs/crm-independent-sites.md); chưa tính mẫu số tiến độ mới.

Thứ tự bắt buộc là **CRM quản lý và backend/API trước, app sau**. Backend/API gồm cả kho và tiền/công nợ; CRM chỉ cung cấp phần tra cứu/quản lý/phê duyệt được phép trong các module đó. API được xây cùng CRM để Flutter tích hợp sau đó. B01–B19 không tạo dự án Flutter hoặc CI mobile. B20 chỉ bắt đầu khi G-CRM tại B19 có bằng chứng đạt.

Các phần “kho” và “tiền” là hai module nghiệp vụ trong đợt CRM, không phải hai đợt xen kẽ CRM/app. Việc triển khai production được xử lý bằng runbook riêng; G-CRM là nghiệm thu chức năng và kỹ thuật trên môi trường thử, không đòi app hoặc dữ liệu vận hành thật.

| Bước | Nội dung | Phụ thuộc | Đợt |
|---|---|---|---|
| B01 | Nền tảng Laravel, CRM, MySQL và CI backend | Có kế hoạch này | CRM/backend/API |
| B02 | Dựng nền xử lý lệnh và kiểm thử giao dịch | B01 | CRM/backend/API |
| B03 | Đăng nhập, danh mục, quyền và nền thông báo | B01, B02 | CRM/backend/API |
| B04 | Kỳ ca, sổ kho và tồn đầu từng điểm | B02, B03 | CRM/backend/API |
| B05 | Phiếu dự kiến, thực nhận và tạo lô | B04 | CRM/backend/API |
| B06 | Preview và bán FIFO | B05 | CRM/backend/API |
| B07 | HOLD, hao hụt, kiểm kê và đóng ca kho | B06 | CRM/backend/API |
| B08 | Trả từng dòng/kg tại sạp gốc, nền kho/doanh thu và lịch sử | B07; contract mới theo cấn nợ trước B16 | Laravel domain/API + CRM đọc/audit |
| B09 | Lịch sử — điều chuyển, ngoài phạm vi mới | Không còn là phụ thuộc triển khai | Baseline lịch sử |
| B10 | Lịch sử — trả nguồn/bù điều chuyển, ngoài phạm vi mới | Không còn là phụ thuộc triển khai | Baseline lịch sử |
| B11 | Giá vốn và báo cáo kho riêng từng sạp | Nền kho/nhập/bán/điều chỉnh còn áp dụng; không B09/B10 | CRM/backend/API |
| B12 | Nghiệm thu CRM kho và phục hồi dữ liệu | B11 | CRM/backend/API |
| B13 | Schema tiền, chuyển nợ đầu và nền quỹ | B12 đạt G-KHO | CRM/backend/API |
| B14 | Thu nợ và bán kèm thu | B13 | CRM/backend/API |
| B15 | Sửa phiếu thu và sửa nhầm khách | B14 | CRM/backend/API |
| B16 | Cấn nợ tự động C=min(R,D), dư F=R−C; lịch sử và hoàn tiền thực tế | B08, nợ hiện tại khách/sạp, contract/ACL mới | Laravel/API + Flutter tác nghiệp; Vue quản lý/đối soát |
| B17 | Chốt quỹ, bàn giao và ca tiếp theo | B16 | CRM/backend/API |
| B18 | Báo cáo tiền, nợ và phiên bản sau sửa | B17 | CRM/backend/API |
| B19 | Nghiệm thu toàn bộ CRM và chốt API cho app | B18 | CRM/backend/API |
| B20 | Khởi tạo Flutter sau nghiệm thu CRM | B19 đạt G-CRM | Flutter |
| B21 | Ứng dụng Flutter cho kho, bán hàng và báo cáo | B20 | Flutter |
| B22 | Ứng dụng Flutter cho tiền, công nợ và bàn giao | B21 | Flutter |
| B23 | Offline, phục hồi và hoàn thiện giao diện điện thoại/iPad | B22 | Flutter |
| B24 | Hộp thư app và push FCM/APNs | B23 | Flutter |
| B25 | Nghiệm thu CRM–app, bản ký và pilot thiết bị | B24 | Flutter |

Giữ đủ 149 mã nghiệm thu làm baseline lịch sử, phân loại mã hoặc phần ghép bị bỏ theo bảng nghiệm thu và theo dõi phần còn áp dụng ở CRM/API và Flutter riêng; không gọi 149 là mẫu số phạm vi mới. B12 là G-KHO, B19 là G-CRM, B25 là G-APP. Chi tiết phần kiểm tra áp dụng ở mục 7.1. Những hạng mục native chưa làm không cản trở nghiệm thu CRM.

Mốc 10–14 tuần của plan cũ không dùng làm tổng thời lượng cho lịch tuần tự này. Ước lượng CRM sau B01/B07, phần tiền trước B13 và app sau G-CRM dựa trên hợp đồng đã chốt. Không giảm phạm vi iPhone/iPad/push để bù thời gian.

Mã bước đã được sắp xếp lại trong bản 1.4 khi chưa có checkbox code hoàn tất: B01–B11 vẫn là nền/kho, B12 là nghiệm thu CRM kho, B13–B19 là tiền và nghiệm thu CRM, B20–B25 là app. Dùng mã giữ nguyên để truy vết khi tiếp tục phần còn áp dụng, không tiếp tục B09/B10 hoặc điều chuyển ghép trong mục khác. Mỗi thay đổi có thể review riêng; tên nhánh tuân theo quy ước của repository hoặc công cụ đang dùng.

## 5. Checklist CRM và backend trước

**Baseline 210/278:** giữ toàn bộ ID/tick/thứ tự; file Livewire, lệnh scaffold và bộ test trong các bước là lịch sử/mapping. Chỉ giao code sau ánh xạ target Laravel/Vue và tiêu chí mới; không bootstrap lại, tick Vue từ test cũ hoặc coi trả/hoàn policy cũ là target đã đạt.

Checklist B01–B19 giữ nguyên ID/tick của baseline lịch sử, không chứng minh hoàn tất phạm vi mới. Nền CRM/API còn áp dụng phải được nghiệm thu trước app; B09/B10 dưới đây là bản lưu lịch sử, mọi mô tả/lệnh/đầu ra trong hai mục đó không được thực hiện để phục hồi điều chuyển. Các lệnh ở mục còn áp dụng chạy trong backend, trừ khi có chỉ dẫn khác. Kiểm tra CRM/API áp dụng là phần riêng trong bảng nghiệm thu, không cần client Flutter để đóng bước.

### B01 · Nền tảng Laravel, CRM, MySQL và CI backend

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 1 (bootstrap/MySQL/local), 3 (layout) và 5 (test/CI).

**Đầu vào:** Đọc mục 0–3, plan nghiệp vụ 14–18 và thứ tự CRM trước/app sau. Khi bắt đầu B01 repository chỉ có tài liệu; hiện source nền đã có trong `backend/`, không khởi tạo lại.

**Tạo/sửa chính**

- Backend: `backend/composer.json`, `backend/.env.example`, `backend/phpunit.xml`, `backend/config/database.php`, `backend/routes/api.php`, `backend/database/migrations/core/`.
- CRM/CI: `backend/app/Livewire/`, `backend/resources/views/livewire/`, `backend/routes/crm.php`, `backend/config/crm.php`, `backend/app/Providers/DomainServiceProvider.php`, `.github/workflows/backend.yml`.
- Tài liệu/test: `docs/database.md`, `docs/operations.md`, `docs/openapi.yaml`, `backend/tests/Feature/Core/Bootstrap/`, `backend/tests/DuskTestCase.php`, `backend/tests/Browser/`.

**Checklist code**

- [x] **B01.01** Kiểm tra PHP/pdo_mysql, Composer, Node và MySQL server/client. Khóa PHP/Laravel/Livewire, Node và MySQL 9.6.0 sau khi build starter thành công.
- [x] **B01.02** Khởi tạo backend bằng starter chính thức theo lệnh ở đặc tả Laravel mục 1.1, dùng PHP 8.4/Laravel 13/Livewire 4/PHPUnit; kiểm tra scripts trước migrate. Cấu hình session login, tắt tự đăng ký, tạo layout/sidebar/header context theo mục 3 và route health. Giữ tài liệu/source đang có.
- [x] **B01.03** Đưa migration starter vào migrations/core, đăng ký DomainServiceProvider luôn nạp cả migration nền/kho và payments, dùng một schema. (Điều chỉnh kiến trúc 04/12/2026.) Đồng bộ UUID/PK/FK và tokenable_id tham chiếu user; giữ session ID/queue/cache theo framework như mục 1.3. Tạo DB dev/test/browser riêng, .env.example và config/crm.php theo đặc tả mục 1.2 trước lần migrate đầu tiên.
- [x] **B01.04** Cấu hình InnoDB, utf8mb4, collation đúng loại trường, strict SQL mode, UTC và READ COMMITTED cho connection ghi. Báo cáo dùng connection/snapshot theo mục 3.5. Ghi kiểm chứng vào docs/database.md.
- [x] **B01.05** Cấu hình private disk, queue database, worker, scheduler, locale tiếng Việt, log có request ID và health không lộ secret.
- [x] **B01.06** Tạo CI PHP/MySQL, npm ci/build, Pint và browser smoke Dusk với Chrome/DB biệt lập theo đặc tả mục 5.4. Cài dependency từ lockfile, khóa phiên bản; thêm job full khi B13 bắt đầu.
- [x] **B01.07** Định nghĩa Unit, Core, CoreConcurrency, Payments và PaymentsConcurrency trong phpunit.xml; Dusk cấu hình riêng. TestCase nạp migration theo profile và có crm:assert-test-database cùng guard trước reset ở hook test. Concurrency/browser dùng fixture đã commit, connection/process riêng.
- [x] **B01.08** Tạo Bootstrap tests cho health, cấu hình MySQL, profile và đăng nhập CRM; Dusk smoke login/layout trên browser thật. Một suite chưa có test giữ trạng thái chưa có, không dùng kết quả rỗng để đánh dấu đạt.
- [x] **B01.09** Ghi hướng dẫn clone sạch từ lockfile, URL mở CRM, bốn tiến trình web/Vite/worker/scheduler và cách chạy test tại đặc tả mục 1/5. Ghi cấu hình Herd nếu sử dụng. Để cấu hình native, signing và CI mobile ở B20. Bổ sung cách chọn PHP8.4 và tạo lại package discovery khi Debugbar local không xuất hiện; [kiểm chứng 04/12/2026](docs/evidence/DEBUGBAR-20261204.md).

Đầu ra CRM/API là CRM mở được trên trình duyệt, API health và MySQL test chạy đúng cấu hình, CI backend hoạt động.

Bằng chứng B01: [kiểm tra local](docs/evidence/B01-20261202.md). Workflow đã viết và checks tương ứng đạt local; CI remote chưa chạy, không ghi nhận là đã đạt trên GitHub.

**Kiểm tra và cập nhật tiến độ**

- [x] **B01.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/Bootstrap
vendor/bin/pint --test
npm run build
```

- [x] **B01.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B01.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Nền tảng CRM/API có thể dựng lại từ lockfile. Bước này không có điều kiện về Flutter, Xcode, APNs hoặc máy di động.

### B02 · Dựng nền xử lý lệnh và kiểm thử giao dịch

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 2 (cấu trúc action) và 5.2 (rollback/replay/concurrency).

**Đầu vào:** B01 đã có backend/CRM, MySQL test và health. Đọc mục 3.1–3.3 và plan gốc 15–17.

**Tạo/sửa chính**

- Backend: `backend/app/Support/Decimal/`, `backend/app/Support/Clock/`, `backend/app/Support/Commands/`, `backend/app/Support/Errors/`, `backend/app/Modules/Audit/`.
- Dữ liệu: `backend/app/Models/RequestResult.php`, `backend/database/migrations/core/`.
- Test: `backend/tests/Unit/Shared/`, `backend/tests/Feature/Core/Shared/`, `backend/tests/Concurrency/Core/Shared/`.

**Checklist code**

- [x] **B02.01** Tạo Quantity và Money dùng phép tính chính xác, parser decimal, rule HALF_UP và giới hạn của kiểu lưu.
- [x] **B02.02** Tạo clock có thể thay bằng thời gian cố định trong test. Chuẩn hóa lỗi nghiệp vụ, response, pagination và log theo request_key.
- [x] **B02.03** Tạo request_results với unique(operation, request_key), actor, scope, payload_hash, result_reference, result_payload và thời gian.
- [x] **B02.04** Viết xử lý dùng chung cho lệnh ghi theo mục 3.3. Controller và Livewire dùng cùng lớp action, nhưng Livewire chỉ gọi lệnh quản lý được phép sau kiểm kênh; lệnh tại sạp giữ ở backend/API cho Flutter. Thử rollback giữa chừng và mất phản hồi sau commit bằng action kiểm thử.
- [x] **B02.05** Thêm cơ chế audit trong transaction, lọc token và dữ liệu nhạy cảm khỏi log.
- [x] **B02.06** Dựng bộ test đồng thời bằng ít nhất hai connection/process MySQL, có điểm hẹn để hai lệnh thật sự tranh khóa. Test riêng deadlock, lock wait timeout, duplicate key và mất phản hồi quanh commit theo mục 3.3.
- [x] **B02.07** Xây tiện ích test hai process có barrier và fixture đã commit. Lỗi 1205 phải rollback cả phần đã ghi trước câu lệnh lỗi; retry dùng transaction mới, cùng key và payload.

Đầu ra CRM/API là nền thực thi lệnh và test cho cùng key/cùng payload, cùng key/khác payload, rollback, chạy đồng thời và retry. Test API nghiệp vụ cụ thể sẽ gắn AC15, AC16, AC50 và AC51 ở các bước sử dụng nền này.

**Kiểm tra và cập nhật tiến độ**

- [x] **B02.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Unit/Shared
php artisan test tests/Feature/Core/Shared
php artisan test tests/Concurrency/Core/Shared
```

- [x] **B02.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B02.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Cùng key tạo một kết quả, khác payload bị từ chối, rollback không lưu kết quả thành công, mất phản hồi sau commit tra được kết quả cũ. Số học không đi qua float và test đồng thời thật đã qua.

Bằng chứng B02: [kết quả MySQL và hồi quy](docs/evidence/B02-20261202.md), [hợp đồng lệnh](docs/commands.md), [OpenAPI nền](docs/openapi.yaml).

### B03 · Đăng nhập, danh mục, quyền và nền thông báo

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.1 (auth/danh mục/quyền/inbox), WEB01–WEB02.

**Đầu vào:** B01/B02 đã có nền lệnh và MySQL test. Đọc plan gốc 3, 4, 13.3, 16, 18 và mục 3.7 ở đây; thực hiện phần backend/CRM của thông báo.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Identity/`, `backend/app/Modules/Catalog/`, `backend/app/Modules/Notifications/`, `backend/app/Policies/`, `backend/app/Http/`, `backend/database/seeders/DevelopmentSeeder.php`.
- CRM: `backend/app/Livewire/Catalog/`, `backend/app/Livewire/Notifications/`.
- Test backend: `backend/tests/Feature/Core/Identity/`, `backend/tests/Feature/Core/Catalog/`, `backend/tests/Feature/Core/Notifications/`, `backend/tests/Concurrency/Core/Notifications/`.

**Checklist code**

- [x] **B03.01** Tạo users, roles, permissions, user_sites, sites, products, suppliers, customers và token thiết bị. Seed bốn điểm, một quản lý, người dùng riêng từng điểm và bộ dữ liệu thử.
- [x] **B03.02** Đăng nhập web/API bằng username và mật khẩu, đăng xuất, API login/logout/me, danh sách điểm và quyền. Quản trị username tại `/crm/users`, unique không phân biệt hoa/thường, migration cấp tên cho tài khoản cũ và xử lý trùng. Tài khoản bị khóa được thu hồi phiên/token, mỗi API vẫn kiểm tra active. API còn hỗ trợ email cho client cũ. [Kiểm chứng username 03/12/2026](docs/evidence/USERNAME-login-20261203.md). Giao diện đăng nhập dành cho người quản lý sạp chợ: trang toàn chiều rộng, form gọn 420px, minh họa lớn hòa nền, bỏ ba mục tính năng bên dưới và thông báo tiếng Việt về quyền truy cập hệ thống; [kiểm tra 04/12/2026](docs/evidence/LOGIN-design-20261204.md). Màn quên mật khẩu đồng bộ thiết kế, có trạng thái gửi thành công/lỗi/gửi lại; [kiểm tra khôi phục](docs/evidence/FORGOT-PASSWORD-design-20261204.md). Đã đổi mật khẩu toàn bộ 9 tài khoản local theo yêu cầu ngày 04/12/2026, xác minh 9/9 và backup/restore riêng thành công; [bằng chứng vận hành](docs/evidence/USERS-password-reset-20261204.md).
- [x] **B03.03** Tạo Policies theo hành động và site. Quyền xem tồn toàn chợ chỉ trả sản phẩm, số tồn và mốc cập nhật trong phạm vi đã chốt.
- [x] **B03.04** CRUD danh mục trên CRM, ngừng dùng danh mục đã có giao dịch, cảnh báo khách trùng số điện thoại.
- [x] **B03.05** CRM có menu theo quyền và trạng thái người dùng. Màn hình tra cứu mặc định hiển thị tổng tất cả sạp được cấp quyền và có bộ lọc riêng tại màn hình. Đã bỏ bộ chọn sạp chung và cụm sạp/kỳ/ca/chế độ trên header theo yêu cầu ngày 04/12/2026; lệnh ghi chọn sạp tại biểu mẫu hoặc lấy từ chứng từ gốc, xem [kiểm chứng CRM xem tổng](docs/evidence/CRM-aggregate-filters-20261204.md). Đã thử thu hồi session web và token API bằng API client/test. Checkpoint lịch sử của đợt UI cũ: hoàn thành45/45 hạng mục [refactor UI00–UI16](PLAN_REFACTOR_GIAO_DIEN_CRM.md), đủ147 route/162 view-component, sáng/tối/theo thiết bị, auth và fallback403/404/500/503 không cần assets. [Nghiệm thu UI16](docs/evidence/UI16-final-review-20261204.md) có117 ảnh, hồi quy UI/auth/quyền/native và giới hạn local/CI/production. Sửa lỗi UUID hồ sơ/passkey URL được ghi riêng tại [AUTH guards](docs/evidence/AUTH-account-guards-20261204.md); giữ trạng thái nghiệm thu nghiệp vụ.
- [x] **B03.06** Xác định Resource allowlist cho dữ liệu trả về, tạo test quyền qua URL, API và action gọi từ Livewire.
- [x] **B03.07** Tạo các bảng thông báo thuộc M01 và PushGateway có bản fake cho test. Viết RegisterPushInstallation, RevokePushInstallation, RecordNotificationEvent, DispatchNotificationEvent, SendPushDelivery và RecoverNotificationOutbox theo mục 3.7. Gateway fake phục vụ test; cấu hình gửi push thật và SDK native thực hiện tại B24.
- [x] **B03.08** Viết recipient resolver, API hộp thư/cursor/số chưa đọc/đánh dấu đọc, tùy chọn theo nhóm và trang hộp thư CRM. API đăng ký/thu hồi installation được thử bằng client HTTP giả lập, chưa triển khai client Flutter.
- [x] **B03.09** Dựng lỗi giả lập rollback, crash sau commit, FCM timeout/429/5xx, registration hết hiệu lực và hai worker cạnh tranh. Đối chiếu event, inbox, delivery và quyền sau khi retry.
- [x] **B03.10** Đăng ký source resolver theo module với registry chỉ core. Fixture dùng cho kiểm thử; trang CRM sử dụng API/action và dữ liệu thật của database thử.
- [x] **B03.11** Gắn logout/khóa tài khoản/thu hồi thiết bị vào việc hủy liên kết push và quyền dữ liệu. Thử request trực tiếp tới ID thuộc điểm khác, cả API, Livewire, số chưa đọc và ảnh.

Đầu ra CRM/API là bộ người dùng thử có phân quyền rõ, hộp thư hoạt động và nền push phục hồi được. Chạy AC29, AC30, NT01–NT03, NT06 và NT07 với sự kiện thử; mở rộng sang sự kiện thật khi từng module hoàn tất. Bộ lọc sạp tại trang tra cứu, lựa chọn sạp trong biểu mẫu quản lý và hộp thư dùng action/query thật theo quyền. CRM không có màn chọn sạp chung tạo ngữ cảnh tác nghiệp.

**Kiểm tra và cập nhật tiến độ**

- [x] **B03.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/Identity
php artisan test tests/Feature/Core/Catalog
php artisan test tests/Feature/Core/Notifications
php artisan test tests/Concurrency/Core/Notifications
```

- [x] **B03.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B03.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Seed bốn điểm và tài khoản theo vai trò chạy được. API/CRM cùng policy, người khác điểm không đọc được dữ liệu. Hộp thư/outbox qua gateway fake và vòng đời liên kết thiết bị phía server được kiểm tra, chưa tính là đạt push native.

**Lịch sử trước lượt Headless Shell153:** Bằng chứng B03: [API, Livewire, browser và outbox](docs/evidence/B03-20261202.md). B03.03 hoàn tất projection toàn chợ từ ledger/balance B04, có API test chỉ trả product/lượng/mốc và chặn đọc lô ngoài quyền. B03.K2 còn mở vì suite browser chung chưa chạy lặp ổn định: lượt mới7/8 ca đạt/111assertions, mã khách B03 vẫn rỗng sau native type trước submit. B04 được tiếp tục theo đầu vào identity/catalog đã đạt. WEB02 sẽ bổ sung lịch sử giao dịch ở B05 trở đi; resolver/producer thật bổ sung theo module, push native ở B24. Các mã nghiệm thu tích hợp còn CHO_XAC_MINH trong bảng nghiệm thu.

### B04 · Kỳ ca, sổ kho và tồn đầu từng điểm

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.2 (kỳ/ca/OPENING/kho), WEB03.

**Đầu vào:** B02 và B03 phần identity/catalog đã có schema, policy và test. Đọc plan gốc 4, 9, 10, 15 và 17.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Shifts/Actions/`, `backend/app/Modules/Inventory/Actions/`, `backend/app/Console/Commands/ReconcileInventory.php`, `backend/database/migrations/core/`.
- CRM: `backend/app/Livewire/Shifts/`, `backend/app/Livewire/Inventory/`.
- Test: `backend/tests/Feature/Core/Shifts/`, `backend/tests/Feature/Core/Inventory/`, `backend/tests/Concurrency/Core/Shifts/`.

**Checklist code**

- [x] **B04.01** Tạo migration M02/M03, cột sinh STORED + UNIQUE cho kỳ ACTIVE, nhãn kỳ chưa hủy, ca OPEN/COUNTING và OPENING đã ghi tại điểm theo mục 3.1. Thêm UNIQUE(site_id, business_period_id), CHECK ngày kết thúc và FK đầy đủ.
- [x] **B04.02** Viết CreateBusinessPeriod, ActivateBusinessPeriod, SkipPeriodSite, OpenShift và CloseBusinessPeriod. Hỗ trợ kỳ cũ CLOSING khi kỳ mới ACTIVE.
- [x] **B04.03** Tạo Inventory/PostStockEvent. Nhận các dòng có dấu, kiểm tra nguồn, quyền, ca, lượng và cập nhật ledger cùng balance dưới khóa.
- [x] **B04.04** Tạo PostOpeningBalance với một OPENING đã ghi sổ tại điểm. Xử lý điểm tồn 0, lô chưa biết nguồn, fifo_at ước tính và giá null.
- [x] **B04.05** Cùng transaction chốt đầu chuyển điểm sang READY_TO_OPERATE. OpenShift giữ cùng khóa site để chặn mở ca trước khi hoàn tất tồn đầu.
- [x] **B04.06** CRM quản lý kỳ ca/tồn đầu và xem lịch sử ca/tồn theo quyền; mở ca thực tế chỉ qua Flutter/API.
- [x] **B04.07** Viết lệnh đối chiếu inventory từ tổng stock_movements tới stock_balances. Lệnh báo rõ location, lot, condition, số sổ và số balance.
- [x] **B04.08** Lệnh crm:reconcile-inventory chỉ đọc, dùng cùng snapshot khi đối chiếu ledger và balance, trả mã thoát khác 0 nếu lệch. Seed tồn đầu qua action, không sửa trực tiếp bảng số dư.

Đầu ra CRM/API là nền kho có thể nhận một sự kiện đúng một lần và đối chiếu được. Chạy AC41, AC54, AC55, AC65, AC66 và AC67. Các ca chốt trong fixture của bước này được dùng để kiểm tra unique và kỳ; action/API chốt ca được kiểm ở B07, UI chốt ca thuộc Flutter B21. CRM chỉ quản lý kỳ/tồn đầu, xem ca và thực hiện quyết định quản lý được phép.

**Kiểm tra và cập nhật tiến độ**

- [x] **B04.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/Shifts
php artisan test tests/Feature/Core/Inventory
php artisan test tests/Concurrency/Core/Shifts
php artisan crm:reconcile-inventory --env=testing
```

- [x] **B04.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B04.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Các ràng buộc ca/kỳ và OPENING chịu được hai lệnh cạnh tranh. Điểm chưa READY không mở ca, điểm tồn 0 có xác nhận riêng, đối chiếu toàn bộ fixture không lệch.

**Lịch sử trước lượt Headless Shell153:** Bằng chứng [B04](docs/evidence/B04-20261202.md): Unit/Core337/2531, full modules112/1069, concurrency17/291 mỗi profile, WEB03 riêng2/42 đạt. B04.K2 còn mở vì suite browser chung7/8/111 vẫn lỗi native input ở B03 trước submit; không coi toàn bước hoặc G-KHO đã đạt. Seed DEMO qua action và đối soát đã chạy local, không dùng số dư thật. B05 có thể tiếp tục phần nhận hàng độc lập trên nền action/ledger đã kiểm tra; AC66/67 còn ca tích hợp ở B06–B07.

### B05 · Phiếu dự kiến, thực nhận và tạo lô

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 2.3 (ví dụ ReceiveGoods) và 4.3 (form nhập/thực nhận).

**Đầu vào:** B04 cho phép tồn đầu, mở ca và ghi sổ kho. Đọc plan gốc 5, 6, 13.3 và API thực nhận ở mục 16.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Purchasing/`, `backend/app/Modules/Inventory/Services/CostDueDate.php`, `backend/app/Http/Controllers/Api/V1/Purchasing/ReceiptImagesController.php`, `backend/database/migrations/core/`.
- CRM: `backend/app/Livewire/Purchasing/`.
- Test: `backend/tests/Feature/Core/Purchasing/`, `backend/tests/Concurrency/Core/Purchasing/`.

**Checklist code**

- [x] **B05.01** Tạo M04, các trạng thái phiếu dự kiến và API tạo, gửi, nhận từng lần, đóng thiếu.
- [x] **B05.02** Viết ReceiveGoods. Mỗi sản phẩm trong lần nhận tạo một lot mới, ghi accepted_qty và tăng đúng tồn điểm bằng Inventory/PostStockEvent.
- [x] **B05.03** Nhận thiếu giữ phần còn chờ hoặc quản lý đóng thiếu. Nhận thừa nhà cung cấp lưu số cân, lý do và cảnh báo.
- [x] **B05.04** Lưu origin_received_at, fifo_at, received_local_date, cấu hình hạn giá tại lần nhận và cost_due_date. Giữ phân biệt null và 0.
- [x] **B05.05** Checkpoint trước quyết định Admin: CRM lập/gửi kế hoạch nhập, xem thực nhận và chi tiết lô; Flutter/API nhập số cân/nhận hàng và tra kết quả mất phản hồi. Backend nhập kho trực tiếp Admin là phần bổ sung được đối chiếu riêng tại mục 0.1.1 và checklist ALIGN; giữ mã lần nhận/idempotency, không mở lệnh nhận web cho staff/leader.
- [x] **B05.06** Thêm upload ảnh riêng và liên kết attachment_id theo quyền. Kiểm tra thao tác nhận có thể hoàn thành khi ảnh là tùy chọn.
- [x] **B05.07** Ghi outbox cho gửi phiếu, nhận lệch và hoàn tất phiếu cùng transaction. Thử rollback sau tạo lô, replay lần nhận và quyền attachment khác điểm; không phát thông báo từ lần nhận bị rollback.

Đầu ra CRM/API là nhận hai đợt tạo hai lô và ledger khớp. Chạy AC01–AC05, AC59 và AC68 với clock cố định.

**Kiểm tra và cập nhật tiến độ**

- [x] **B05.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/Purchasing
php artisan test tests/Concurrency/Core/Purchasing
php artisan crm:reconcile-inventory --env=testing
```

- [x] **B05.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B05.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Hai lần nhận có hai chứng từ/lô đúng lượng, thiếu/thừa được phân loại, ảnh tùy chọn không chặn nhận. Ngày hẹn dùng UTC+7 đúng AC68, lô giá null khác giá 0, ledger và balance khớp.

**Lịch sử trước lượt Headless Shell153:** Bằng chứng [B05](docs/evidence/B05-20261202.md): M04, Purchasing action/API/CRM, ảnh private và nguồn outbox thực đã có. Profile full108/986 và concurrency22/525 đạt; core UI/ảnh37/326 đạt. Browser phần nhận96+4 riêng2/45 đạt; browser chung lượt10ca còn lỗi nhập mã OPENING và mở form mua hàng, đang xử lý harness và chạy lại. Giữ K2 mở đến khi có kết quả hồi quy ổn định; không suy G-KHO/G-CRM đã đạt. AC59 mới kiểm nhận hàng, bán/chuyển kiểm tiếp B06/B09; cảnh báo giá bổ sung B11.

### B06 · Preview và bán FIFO

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.4 (màn bán FIFO), WEB04–WEB05.

**Đầu vào:** B05 có hai lô thử ở cùng điểm. Đọc plan gốc 7, 9, 15–17 và ví dụ làm tròn.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Sales/Actions/`, `backend/app/Modules/Sales/Services/AllocateFifo.php`, `backend/app/Modules/Sales/Services/AllocateGroupAmount.php`, `backend/database/migrations/core/`.
- CRM: `backend/app/Livewire/Sales/`.
- Test: `backend/tests/Unit/Sales/`, `backend/tests/Feature/Core/Sales/`, `backend/tests/Concurrency/Core/Sales/`.

**Checklist code**

- [x] **B06.01** Tạo M05 cho sales, sale_groups, sale_items. Lưu sale_kind và kiểm tra WHOLESALE bắt buộc có hồ sơ khách.
- [x] **B06.02** Viết AllocateFifo theo fifo_at rồi lot_id, chỉ lấy SELLABLE tại điểm. Khi bán, khóa site rồi đọc lại toàn bộ tập lô đủ điều kiện.
- [x] **B06.03** Tính tiền nhóm bằng HALF_UP(qty × unit_price, 0). Tiền dòng lô lấy phần nguyên, phân bổ đồng còn lại theo phần lẻ lớn nhất, nếu bằng nhau theo FIFO và khóa dòng.
- [x] **B06.04** PreviewSale trả nhóm, từng lô, số lượng, tiền và token xác nhận. PostSale kiểm tra lại preview dưới khóa rồi ghi đơn, xuất kho và request result nguyên tử.
- [x] **B06.05** Đơn nháp được sửa trước khi chốt. Bản đã chốt chỉ đọc và đi qua nghiệp vụ đảo/trả ở B08.
- [x] **B06.06** CRM tra cứu đơn và phân bổ FIFO đã ghi, không có giỏ hàng hoặc lệnh bán. Chọn khách/sản phẩm/kg/giá, preview và xác nhận/STOCK_CHANGED thuộc Flutter/API.
- [x] **B06.07** Test hai người bán kg cuối, bán cạnh tranh với xuất kho kiểm thử, và hai request cùng key.
- [x] **B06.08** Tạo fixture 8 kg lô A, 30 kg lô B và đơn 12 kg; test tổng tiền nhóm bằng tổng dòng sau phân bổ. Thử preview đổi FIFO, khách sỉ thiếu hồ sơ và lượng vượt tồn.
- [x] **B06.09** Kiểm tra action/API bán mất phản hồi sau commit, gửi lại cùng mã sau khi ca đóng và quyền đọc kết quả hiện tại; CRM chỉ tra cứu kết quả trong quyền, không gửi lệnh bán. Hoàn thành phần backend/API và CRM tra cứu áp dụng của AC18 và AC50; Flutter kiểm độc lập tại B23.

Đầu ra CRM/API là một đơn lấy 8 kg từ lô A và 4 kg từ lô B, có đúng hai dòng lô và một đơn. Chạy phần CRM/API của AC11–AC16, AC18, AC19, AC38, AC50–AC52. Phần AC13 liên quan điều chuyển chỉ giữ bằng chứng lịch sử, không chờ B09; kiểm tranh chấp FIFO của bán/nhập/điều chỉnh trong cùng sạp theo phạm vi còn áp dụng.

**Kiểm tra và cập nhật tiến độ**

- [x] **B06.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Unit/Sales
php artisan test tests/Feature/Core/Sales
php artisan test tests/Concurrency/Core/Sales
php artisan crm:reconcile-inventory --env=testing
```

- [x] **B06.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B06.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Chốt 12 kg tạo một đơn với dòng 8/4 kg, không âm kho khi tranh lượng cuối. Cùng key trả đúng đơn cũ, preview đổi yêu cầu xác nhận lại và giao diện đọc tiền chuẩn từ server.

**Lịch sử trước lượt Headless Shell153:** Implementation B06 gồm nháp form trước chốt (không thêm draft CRUD), M05 chỉ ba bảng bán gốc; schema đảo/trả thêm ở B08. Unit FIFO/làm tròn29/182, schema8/162 mỗi profile, API/UI20/202 mỗi profile và sáu cạnh tranh core6/223 đã đạt. Hồi quy toàn Unit/Core527/4337, full concurrency28/748, fresh full84 (83PASS,1lỗi import test đã sửa và chạy lại PostSale14/92 PASS), global PHPStan0/Pint/build đạt. Browser WEB04–05 riêng3/84 đạt; suite chung13 vẫn có native input gián đoạn nên K2 còn mở. K1/D1 đã có [bằng chứng](docs/evidence/B06-20261202.md); B07 tiếp tục trên nền action/ledger đã kiểm. AC13 còn chạy lại với Transfer thật B09, AC50 luồng đóng ca thật B07. [Tiến độ](docs/implementation-progress.md) là điểm tiếp tục, chưa có G-KHO/G-CRM.

### B07 · HOLD, hao hụt, kiểm kê và đóng ca kho

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.5 (HOLD/hao hụt/kiểm kê/chốt).

**Đầu vào:** B06 chốt bán và test cạnh tranh đạt. Đọc plan gốc 9, 10 và quy tắc STOCK_ONLY.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Inventory/Actions/`, `backend/app/Modules/Shifts/Actions/`, `backend/database/migrations/core/`.
- CRM: `backend/app/Livewire/StockCounts/`.
- Test: `backend/tests/Feature/Core/StockCounts/`, `backend/tests/Concurrency/Core/StockCounts/`.

**Checklist code**

- [x] **B07.01** Tạo M06. Viết ChangeStockCondition với cặp giảm/tăng cùng lô, PostWaste và hồ sơ điều chỉnh từ kiểm kê có nguồn. Chứng từ admin điều chỉnh tồn độc lập chưa được chứng minh bởi checkpoint này; triển khai bổ sung theo mục 0.1.1.
- [x] **B07.02** BeginStockCount giữ khóa site/shift, chờ lệnh trước hoàn tất, chuyển COUNTING rồi chụp số dư và mốc sổ.
- [x] **B07.03** Chặn lệnh kho thông thường trong COUNTING. Lưu số cân, hao hụt mới phát hiện và chênh lệch dự kiến trong phiên kiểm kê.
- [x] **B07.04** CancelStockCount chỉ hủy phiên chưa chốt, đưa ca về OPEN. Lần kiểm kê tiếp theo chụp mốc mới.
- [x] **B07.05** CloseShift kiểm tra phiên đã duyệt, ghi các khoản hao hụt/chênh của phiên đúng một lần, lưu snapshot cùng phiên bản giá từng lô rồi đóng ca trong transaction.
- [x] **B07.06** Đóng ca STOCK_ONLY chạy trên cơ sở dữ liệu chỉ có migration core. Giá vốn chưa biết được ghi thành tình trạng thiếu giá.
- [x] **B07.07** CRM xem số cân/bằng chứng đã lưu và duyệt/trả sửa/hủy kiểm kê theo quyền. Bắt đầu/nhập số cân/gửi/chốt chỉ qua Flutter/API; giữ test bán cạnh tranh với kiểm kê và gửi chốt hai lần ở backend/API.
- [x] **B07.08** Ghi outbox khi gửi duyệt, duyệt và chốt ca. Chạy AC61 trên database chỉ core; kiểm tra không query bảng cash/payments. Biên bản chốt lưu tình trạng/phiên bản giá tại lúc chốt.

Đầu ra CRM/API là mốc trình diễn đầu tiên từ nhận hai lô → bán FIFO → đối chiếu → chốt kho. Chạy AC31–AC34, AC44 và AC61. Lưu thời gian hoàn thành thực tế để đánh giá lại dự báo phần 1.

**Kiểm tra và cập nhật tiến độ**

- [x] **B07.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/StockCounts
php artisan test tests/Concurrency/Core/StockCounts
php artisan crm:reconcile-inventory --env=testing
```

- [x] **B07.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B07.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Luồng nhận hai lô → bán → kiểm kê → chốt chạy được. COUNTING chặn lệnh thường, chỉ điều chỉnh của phiên đã duyệt được ghi khi chốt, retry không nhân đôi và core không phụ thuộc payments.

### B08 · Đảo đơn, trả hàng và sửa giá bán

**Overlay trả hàng đã chốt:** Laravel tính R từ đúng dòng/kg trả hợp lệ và kiểm lũy kế; tài chính theo C=min(R,D), F=R−C tại B16. Nhân viên đủ quyền thực hiện trên Flutter tại sạp gốc, CRM đọc lịch sử. Checkbox/công thức/action/state/test dưới đây giữ baseline lịch sử, cần đối chiếu contract/kho/tình trạng/lô và nguồn mới; không mặc định hàng trả luôn bán được hoặc dùng test cũ làm nghiệm thu cấn nợ trước. Chưa code/DB/runtime trong lượt sửa plan.

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.6 (đảo/trả/sửa giá), WEB06.

**Đầu vào:** B07 có đơn/ca mở và đóng cùng snapshot. Đọc plan gốc 7, 9 và quy tắc trả/đảo.

**Lịch sử trước lượt Headless Shell153:** **Contract triển khai B08:** [Blueprint đảo/trả/sửa giá](docs/sale-corrections.md) chốt mở rộng M05 bằng migration riêng sau B07; M07 vẫn dành cho điều chuyển B09. Tiền trả gốc giữ công thức lũy kế trên `sale_items.line_amount` bất biến. Sửa giá chỉ áp dụng lượng còn lại và tạo price basis bất biến; tiền trả ròng tính lũy kế trên số tiền còn lại của basis, kèm signed linked revenue adjustment bằng tiền gốc trừ tiền ròng. Cách này giữ từng phiếu trả không âm và trả hết về doanh thu ròng 0, kể cả nhiều lần sửa giá. Hỗ trợ nhiều tình trạng của cùng dòng bán trong một lần trả, thứ tự máy chủ ổn định; chỉ nhận tại điểm bán gốc trong ca hiện tại OPEN. Quyền sửa giá riêng `sales.prices.correct` có phạm vi điểm, mặc định chỉ manager. COUNTING chặn cả sửa giá để giữ cutoff; doanh thu ròng có dấu và nguồn PRICE không có movement được chụp riêng trong cutoff JSON. Schema, action, API/CRM và nguồn đã có code; trạng thái thực chạy lấy tại [bằng chứng B08](docs/evidence/B08-20261202.md), B08.01–.07/K1/D1 đã tick. Commands core/full22/438, API/UI mỗi profile21/228, concurrency mỗi profile9/326, schema10/313, ảnh/nguồn18/117 và nguồn guard-final7/47 đã đạt. Browser riêng2/3/55, mixed native click còn lỗi; B08.K2 giữ mở.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Sales/Actions/`, `backend/app/Modules/Sales/Services/AllocateReturnAmount.php`, `backend/database/migrations/core/`.
- CRM: `backend/app/Livewire/Returns/`, `backend/app/Livewire/Sales/Corrections/`, `Sales/VoidForm`, `Sales/PriceCorrectionForm`.
- Test: `backend/tests/Unit/SaleReturns/`, `backend/tests/Feature/Core/SaleReturns/`, `backend/tests/Concurrency/Core/SaleReturns/`.

**Checklist code**

- [x] **B08.01** Viết VoidSale, chỉ đảo toàn bộ trong ca đang mở khi chưa giao hàng và chưa có trả/điều chỉnh lượng.
- [x] **B08.02** Viết ReceiveSaleReturn khóa đơn cùng dòng gốc, giới hạn lượng lũy kế và giữ mã lô/fifo_at.
- [x] **B08.03** Hàng tốt vào SELLABLE, hàng cần kiểm tra vào HOLD. Hàng hủy ngay ghi nhận trả và hao hụt HOLD liên kết cùng transaction.
- [x] **B08.04** Tính tiền trả theo lượng trả lũy kế của dòng gốc. Số tiền lũy kế bằng HALF_UP(line_amount × returned_qty / original_qty, 0), số lần này bằng số lũy kế mới trừ phần đã ghi. Lần trả hết nhận phần tiền còn lại.
- [x] **B08.05** Ghi giảm doanh thu tại ca nhận trả, liên kết ca/đơn gốc. Điều chỉnh chỉ giá dùng chứng từ loại riêng có giá trị tăng/giảm và quyền duyệt.
- [x] **B08.06** Tick giữ baseline CRM/API cũ, chưa chứng minh yêu cầu mới. Target: Flutter nhân viên đủ quyền nhận trả toàn bộ/một phần đúng sản phẩm/kg tại sạp gốc, server kiểm lượng/lô/tình trạng/version và tính C=min(R,D), F=R−C theo B16, không chờ Admin thường lệ. CRM quản lý/chứng từ/lịch sử, không có POS hoặc chi tiền mặt; contract kho/API cần thiết kế và bằng chứng mới.
- [x] **B08.07** Giữ luồng STOCK_ONLY chỉ tạo bút ghi kho/doanh thu của phần 1. Lưu đủ nguồn để B16 nối quyết định tài chính, nhưng không tạo phụ thuộc vào schema payments ở bước này.

Đầu ra CRM/API là các lần trả có cả kg và tiền khớp tới lần cuối. Chạy AC40, AC43, AC45, AC46, AC53 và AC60, gồm cạnh tranh đảo/trả bằng hai mã khác nhau.

**Kiểm tra và cập nhật tiến độ**

- [x] **B08.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Unit/SaleReturns
php artisan test tests/Feature/Core/SaleReturns
php artisan test tests/Concurrency/Core/SaleReturns
php artisan crm:reconcile-inventory --env=testing
```

- [x] **B08.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B08.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Tổng kg trả không vượt bán, tổng tiền trả lũy kế tới lần cuối bằng tiền gốc. Hàng tốt/HOLD/hủy giữ đúng lô; đảo và trả tranh cùng nguồn chỉ ghi phần hợp lệ.

### B09 · Lịch sử — điều chuyển cơ bản, ngoài phạm vi mới

**Bản lưu lịch sử:** toàn bộ hướng dẫn, checkbox đã tick, lệnh kiểm tra và điều kiện hoàn tất dưới đây mô tả phạm vi cũ. Không triển khai/rollout/QA lại điều chuyển trên CRM hoặc Flutter/API theo mục này. Không xóa dữ liệu cũ; audit/chuyển tiếp riêng theo [sạp độc lập](docs/crm-independent-sites.md).

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.7 (xuất/nhận/TRANSIT).

**Đầu vào:** B08 đã xử lý hoàn lượng theo nguồn. Đọc plan gốc 8, 9, 13.3 và các đầu ca của điều chuyển.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Transfers/Actions/`, `backend/app/Http/Controllers/Api/V1/Transfers/TransfersController.php`, `backend/app/Http/Controllers/Api/V1/Transfers/TransferDiscrepanciesController.php`, `backend/database/migrations/core/`.
- CRM: `backend/app/Livewire/Transfers/`.
- Test: `backend/tests/Feature/Core/Transfers/`, `backend/tests/Concurrency/Core/Transfers/`.

**Checklist code**

- [x] **B09.01** Tạo M07, vị trí TRANSIT gắn phiếu và bảng receipt từng lần nhận.
- [x] **B09.02** DispatchTransfer giảm SELLABLE tại nguồn, tăng TRANSIT cùng lô, lưu ca xuất. Giữ nguyên mã lô và fifo_at.
- [x] **B09.03** ReceiveTransfer kiểm tra quyền điểm đích, ca đích, dòng gốc và lượng TRANSIT tự do. Ghi giảm TRANSIT/tăng đích cùng transaction.
- [x] **B09.04** Lưu số cân thực tế riêng. Phần nhận vượt nguồn đã xác minh đi vào discrepancy với vị trí quan sát và lượng unresolved.
- [x] **B09.05** Ghi hao hụt vận chuyển dưới quyền và ca của điểm chịu trách nhiệm được lưu trên hồ sơ, liên kết dòng chuyển. Kiểm tra cùng giới hạn TRANSIT tự do.
- [x] **B09.06** CRM tra cứu phiếu điều chuyển, lịch sử hai đầu và hồ sơ thiếu/thừa. Lập/xuất/nhận/kiểm hàng/hao hụt thực tế chỉ qua Flutter/API.
- [x] **B09.07** Gắn thông báo xuất/nhận/lệch theo đầu cần thao tác. Chạy lại AC13 với DispatchTransfer thật, thử đích COUNTING và hai điểm mở ca khác kỳ.

Checkpoint mới 02/12/2026: **B09.01–.07/K1/K2/D1 đã đạt trong phạm vi local**; xem [bằng chứng9.6](docs/evidence/B09-mysql96-20261202.md). Core51/839 gồm API/Livewire/notification/schema/down, concurrency core8/211, full functional40/363, full concurrency8/211 và hồi quy Inventory/StockCounts10/94 đều PASS. Full không chạy lặp11schema/down đã kiểm ở core. AC13 dùng PostSale/DispatchTransfer thật; COUNTING, nhận qua kỳ và FIFO tại đích đã kiểm. K2 đóng sau Dusk toàn bộ21/577 PASS trên Headless Shell153 và các kiểm tra chung đạt. B10.01 là mục tiếp theo; các cổng G-KHO/G-CRM vẫn chưa đạt. [Checkpoint cũ](docs/evidence/B09-20261202.md) và [API/Livewire cũ](docs/evidence/B09-api-ui-20261202.md) giữ nguyên lịch sử8.4.

Đầu ra CRM/API là gửi 20 kg và nhận 12 rồi 8 kg, qua kỳ vẫn đối chiếu được. Chạy AC20–AC24, AC26–AC28 và AC37. Chạy lại AC13 với xuất điều chuyển thật.

**Kiểm tra và cập nhật tiến độ**

- [x] **B09.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/Transfers
php artisan test tests/Concurrency/Core/Transfers
php artisan test tests/Concurrency/Core/Sales
php artisan crm:reconcile-inventory --env=testing
```

- [x] **B09.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B09.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Nguồn giảm bằng TRANSIT tăng, nhận 12+8 kg giải phóng đúng 20 kg. Lượng quan sát thừa chưa xác minh không thành tồn bán được, giữ nguyên lot/fifo_at và đối chiếu cả hai đầu.

### B10 · Lịch sử — trả nguồn/bù điều chuyển, ngoài phạm vi mới

**Bản lưu lịch sử:** toàn bộ hướng dẫn, checkbox đã tick, lệnh kiểm tra và điều kiện hoàn tất dưới đây không còn là yêu cầu triển khai. Loại cả đóng phần trả, tạo/xác nhận/apply/resolve/cancel bù của Admin, CRM và Flutter/API. Giữ hồ sơ/ledger/TRANSIT cũ để audit, không tự nhận/đóng/bù hoặc đưa lượng về 0.

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.7 (trả nguồn/đối soát), WEB07.

**Đầu vào:** B09 có TRANSIT, receipt và discrepancy. Đọc toàn bộ quy trình trả nguồn/bù 21/20 kg ở plan gốc 8 và 17.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Transfers/Actions/ResolveTransferDifference.php`, `backend/app/Modules/Transfers/TransferCompensationCommands.php`, `backend/app/Modules/Transfers/Services/TransferCompensation*`, `backend/database/migrations/core/`.
- CRM: `backend/app/Livewire/TransferResolutions/`.
- Test: `backend/tests/Feature/Core/TransferResolutions/`, `backend/tests/Feature/Core/TransferCompensations/`, `backend/tests/Concurrency/Core/TransferResolutions/`, `backend/tests/Concurrency/Core/TransferCompensations/`.

**Checklist code**

- [x] **B10.01** CreateTransferReturn dành lượng trên dòng TRANSIT, lưu mã phiếu trả ổn định, người giao và ca đích. Khóa dòng gốc với các lệnh nhận và hao hụt.
- [x] **B10.02** ReceiveTransferReturn sử dụng receipt_ref cho một lần cân, chỉ nguồn xác nhận kg thực nhận. Giảm TRANSIT và tăng nguồn cùng transaction, giảm lượng dành.
- [x] **B10.03** CloseTransferReturnRemainder xác minh hai đầu và xử lý phần chưa nhận bằng chứng từ, lưu lượng còn ở TRANSIT.
- [x] **B10.04** Viết hồ sơ bù sai số 21/20 kg. Hai bên xác nhận phiên bản nguồn. Khi đủ điều kiện, ghi bù kiểm kê, xuất bổ sung và nhận bổ sung cùng transaction.
- [x] **B10.05** Xử lý điểm đang kiểm kê hoặc chưa có ca bằng trạng thái chờ. Khi tiếp tục, kiểm tra lại quyền, ca và các phiên bản được xác nhận.
- [x] **B10.06** Màn hình một hồ sơ dẫn tới tất cả chứng từ. Chỉ cho hoàn tất khi TRANSIT, lượng quan sát và mọi chênh lệch đã được giải quyết.
- [x] **B10.07** Gắn outbox cho yêu cầu trả nguồn, các xác nhận và kết quả đối soát. Dựng fixture hai tài khoản đại diện hai đầu; khi căn cứ thay đổi, xác nhận cũ phải bị yêu cầu làm lại.

Đầu ra CRM/API là gửi trả 1 kg vẫn được theo dõi tại TRANSIT đến khi nguồn nhận. Chạy AC25, AC47–AC49, AC63 và AC64. Hai người vận hành thử cả nhận đủ, nhận thiếu và đóng phần dư.

**Kiểm tra và cập nhật tiến độ**

- [x] **B10.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/TransferResolutions
php artisan test tests/Feature/Core/TransferCompensations
php artisan test tests/Concurrency/Core/TransferResolutions
php artisan test tests/Concurrency/Core/TransferCompensations
php artisan crm:reconcile-inventory --env=testing
```

- [x] **B10.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B10.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Trả 1 kg còn nằm ở TRANSIT đến khi nguồn nhận; cân 0,4+0,6 kg ghi đúng từng receipt_ref. Bù 21/20 kg có chuỗi chứng từ truy vết, thiếu một điều kiện thì toàn bộ chuỗi chờ hoặc rollback.

### B11 · Giá vốn và báo cáo phần 1

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.8 (giá/dashboard/báo cáo/audit), WEB08.

**Đầu vào hiện hành:** nền kho/nhập NCC/bán/khách trả và điều chỉnh trong từng sạp; không phụ thuộc B09/B10. Đọc phạm vi Admin, sạp độc lập và mục 3.5 ở đây; nguồn điều chuyển cũ nếu có cần phương án đối chiếu riêng.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Inventory/Actions/PostLotCostVersion.php`, `backend/app/Modules/Inventory/Jobs/RebuildLotValuation.php`, `backend/app/Modules/Notifications/Jobs/RemindOverdueLotCosts.php`, `backend/app/Modules/Reporting/Queries/`, `backend/routes/console.php`.
- CRM: `backend/app/Livewire/Reports/`.
- Test: `backend/tests/Feature/Core/Reporting/`, `backend/tests/Concurrency/Core/Reporting/`, `backend/tests/Feature/Core/CostReminders/`.

**Checklist code**

- [x] **B11.01** PostLotCostVersion khóa lot, ghi phiên bản tăng dần, người nhập và lý do. Giá 0 hợp lệ, null biểu thị thiếu giá.
- [x] **B11.02** Viết truy vấn chọn phiên bản theo cost_as_of. Biên bản chốt đọc snapshot riêng.
- [x] **B11.03** Viết RebuildLotValuation theo phiên bản cùng cơ chế khôi phục yêu cầu còn chờ ở mục 3.5. Test job cũ chạy sau job mới.
- [x] **B11.04** Dashboard bán tính số đơn distinct, lượng và doanh thu theo kỳ. Bảng nhập xuất tồn dùng phát sinh gốc, đảo, trả và nhận lại nguồn theo đúng cột.
- [x] **B11.05** Baseline lịch sử truy vấn as_of từng gồm TRANSIT và SELLABLE/HOLD. Phạm vi mới báo cáo SELLABLE/HOLD từng sạp; giá vốn khách trả hoàn lại phần đã bán, hao hụt tại sạp tính riêng. TRANSIT cũ chỉ audit/đối chiếu theo phương án riêng, không phát sinh mới hoặc tự loại số.
- [x] **B11.06** CRM có lô chờ giá, nhập giá nhiều lô, báo cáo, mở chứng từ và CSV trong quyền. Phiên bản mỗi lô được xử lý độc lập, nhập nhiều dòng trả kết quả rõ cho từng lô.
- [x] **B11.07** CRM hiển thị tình trạng đủ/thiếu giá trong quyền, mốc cập nhật và trạng thái kỳ/điểm.
- [x] **B11.08** Viết scheduler nhắc giá và recovery job giá vốn, đăng ký lịch chạy trong backend/routes/console.php. Test quá hạn theo clock cố định, một nhắc/người/ngày và lô vừa được chốt giá trước lúc gửi.

Đầu ra CRM/API là báo cáo đối chiếu được với ledger và bản chốt, nhắc giá đúng người và ngày. Chạy AC06–AC10, AC35, AC36, AC39, AC56–AC58, AC62 và NT08.

**Kiểm tra và cập nhật tiến độ**

- [x] **B11.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/Reporting
php artisan test tests/Concurrency/Core/Reporting
php artisan test tests/Feature/Core/CostReminders
```

- [x] **B11.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B11.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Giá v1/v2 và báo cáo cost_as_of đúng, biên bản cũ không đổi, job cũ không đè mới. Tổng các sạp dùng snapshot nhất quán; TRANSIT trong bằng chứng cũ là lịch sử, cần audit/đối chiếu riêng trước rollout; nhắc giá đúng quyền/ngày.

### B12 · Nghiệm thu CRM kho và phục hồi dữ liệu

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 5 (test/CI), WEB01–WEB08 và G-KHO.

**Đầu vào:** B01–B11 có implementation và kiểm tra liên quan đã qua. Đây là mốc G-KHO trên CRM/API, trước khi thêm tiền và công nợ.

**Tạo/sửa chính**

- Test: `backend/tests/Feature/Core/`, `backend/tests/Concurrency/Core/`, `backend/tests/Browser/Core/`.
- Vận hành: `scripts/backup-restore-check.sh`, `docs/operations.md`, `docs/openapi.yaml`.
- Bằng chứng: `docs/acceptance.md`, `docs/evidence/`, `docs/implementation-progress.md`.

**Checklist code**

- [x] **B12.01** Chạy schema chỉ core và nghiệm thu phần CRM/API của AC01–AC69, ngoại trừ AC17/AC69 dành cho offline app. Chạy phần backend/CRM của NT01–NT03 và NT06–NT08. Cột Flutter giữ CHUA_LAM.
- [x] **B12.02** Giữ bằng chứng Dusk WEB01–WEB08 trước 04/12 làm baseline lịch sử. Tiêu chí chờ kiểm theo phạm vi mới: mỗi tài khoản vận hành một sạp riêng; CRM tồn đầu, Admin nhập/điều chỉnh kho, quản lý giá, tra cứu và duyệt kiểm kê; action/API nhận NCC hai lô → bán FIFO → khách trả/đảo tại sạp bán → kiểm kê/chốt. Kiểm sạp A không lấy tồn B, mọi lệnh điều chuyển bị từ chối ở mọi kênh/actor và không ghi ledger. Browser kiểm quyền/quyết định quản lý; ghi bằng chứng mới riêng, tick cũ không chứng minh đã đạt.
- [x] **B12.03** Baseline lịch sử về migration sạch/nâng cấp, rollback, replay qua ca đóng và cạnh tranh. Phạm vi mới kiểm các nghiệp vụ còn áp dụng trong cùng sạp; phần AC13 điều chuyển chỉ lưu lịch sử, không chạy lại để phục hồi luồng đã bỏ.
- [x] **B12.04** Giữ đối chiếu hai điểm/TRANSIT, bù 21/20 kg và trả từng lần của baseline lịch sử. Phạm vi mới đối chiếu ledger/balance/snapshot riêng từng sạp và tổng trong quyền; dữ liệu điều chuyển/TRANSIT cũ nếu có phải audit/phương án riêng, không xóa/zero/tự đóng hoặc bỏ khỏi đối chiếu. Chưa có bằng chứng mới thì không tuyên bố G-KHO hiện hành đạt.
- [x] **B12.05** Đo các thao tác CRM/API, quyền trên trang/URL/export/ảnh và số liệu báo cáo bằng fixture có tổng kỳ vọng độc lập.
- [x] **B12.06** Thử backup/restore DB cùng ảnh vào đích biệt lập, đọc lại chứng từ và kiểm tra quyền. Ghi cách phục hồi worker/scheduler và outbox.
- [x] **B12.07** Chốt OpenAPI của phần kho, fixture và bằng chứng CRM. Chỉ khi G-KHO đạt mới chuyển B13; thiết bị và SDK app thuộc B20–B25.

Đầu ra baseline lịch sử từng là 73 phần CRM/API (67 AC và 6 NT), cùng browser/restore; không dùng tổng này làm điều kiện phạm vi mới. Cần chốt tiêu chí còn áp dụng, bổ sung Admin nhập/điều chỉnh và cách ly sạp, từ chối điều chuyển trước khi nghiệm thu lại G-KHO. Phần app/native vẫn chờ đợt app.

**Kiểm tra và cập nhật tiến độ**

- [x] **B12.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test --testsuite=Unit
php artisan test --testsuite=Core
php artisan test --testsuite=CoreConcurrency
php artisan crm:reconcile-inventory --env=testing
vendor/bin/pint --test
npm run build
```

- [x] **B12.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B12.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md. [Cập nhật database FlyEnv từ snapshot mới nhất 03/12/2026](docs/evidence/RESTORE-FlyEnv-latest-20261203.md): đã kiểm bản dự phòng, khôi phục và đối chiếu schema/dữ liệu; giữ tổng checklist.
- [x] **B12.V1** Thực hiện kịch bản hai điểm ở môi trường thử: action/API tạo giao dịch tại sạp, CRM tra cứu/đối chiếu và thực hiện lệnh quản lý được phép. Lưu tài khoản/điểm, chứng từ, kết quả từng kênh và người kiểm tra; kết quả web tác nghiệp trước 04/12 là lịch sử. Không yêu cầu thiết bị di động để đóng phần CRM/backend/API, không dùng mốc này làm bằng chứng UI Flutter.

**Điều kiện hoàn tất:** G-KHO đạt khi phần CRM tra cứu/quản lý, backend/API tại sạp, từ chối lệnh sai kênh, đối chiếu và restore có bằng chứng đúng revision. Browser chỉ kiểm luồng văn phòng; giao dịch tại sạp được kiểm qua action/API. Đây là nghiệm thu CRM/backend/API kho, chưa tuyên bố nghiệm thu app; các lượt web tác nghiệp cũ được giữ nguyên là lịch sử.

### B13 · Schema tiền, chuyển nợ đầu và nền quỹ

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.9 (nợ đầu/tài khoản/nguồn quỹ) và profile full ở mục 1.2.

**Đầu vào:** G-KHO tại B12 đã đạt. Đọc plan gốc 24.1, 24.2, 24.8, 24.9 và 24.11.

**Tạo/sửa chính**

- Backend: `backend/database/migrations/payments/`, `backend/app/Modules/Receivables/Actions/`, `backend/app/Modules/Cash/Actions/`.
- Đối chiếu/CRM: `backend/app/Console/Commands/ReconcileReceivables.php`, `backend/app/Console/Commands/ReconcileCash.php`, `backend/app/Livewire/OpeningReceivables/`, `backend/app/Livewire/CashSessions/`.
- Test: `backend/tests/Feature/Payments/Opening/`, `backend/tests/Concurrency/Payments/Opening/`.

**Checklist code**

- [x] **B13.01** Thêm migrations/payments M08, cấu hình khả năng bật phần 2 theo điểm và operating_mode đã lưu trên ca.
- [x] **B13.02** Tạo customer_site_accounts với unique(customer_id, site_id), balance, version và initialization_status. Tài khoản khách cũ bắt đầu NOT_INITIALIZED.
- [x] **B13.03** PostOpeningReceivable ghi số nợ đã đối chiếu kể cả 0, nguồn sổ cũ, cutoff_at và chuyển READY trong một transaction. Unique khởi tạo theo account bảo vệ cả hai mã yêu cầu khác nhau.
- [x] **B13.04** Khách mới sau mốc được tạo READY với 0 và dấu vết tạo mới. Đơn phần 1 thiếu dữ liệu thanh toán hiển thị UNKNOWN_PRE_CUTOVER.
- [x] **B13.05** Tạo Receivables/PostEntry và Cash/PostEvent làm nơi ghi duy nhất cho ledger tương ứng. Balance/version được cập nhật cùng giao dịch.
- [x] **B13.06** Tạo cash_sources và cash_source_uses để ghi số thực nhận và một lần sử dụng nguồn. Mở phiên quỹ bằng nguồn đã xác nhận, gắn một quỹ với một ca.
- [x] **B13.07** Viết lệnh đối chiếu nợ và tiền. API/CRM vẫn phục vụ ca STOCK_ONLY trên schema chỉ core. Chỉ kích hoạt thực tế tại B19 sau khi các luồng tiền đã đạt.
- [x] **B13.08** Xây lệnh đối chiếu chỉ đọc crm:reconcile-receivables và crm:reconcile-cash, snapshot thống nhất, trả mã khác 0 nếu lệch. Test nâng cấp từ fixture phần 1 và giữ đơn cũ UNKNOWN_PRE_CUTOVER.

Đầu ra CRM/API là nâng schema có thể chạy lại an toàn và tài khoản/nguồn quỹ khởi tạo đúng một lần. Chạy CN19, CN26, CN28 và CN29 trên dữ liệu chuyển từ phần 1.

**Kiểm tra và cập nhật tiến độ**

- [x] **B13.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Payments/Opening
php artisan test tests/Concurrency/Payments/Opening
php artisan test --testsuite=Core
php artisan crm:reconcile-receivables --env=testing
php artisan crm:reconcile-cash --env=testing
```

- [x] **B13.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B13.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Nợ đầu/tài khoản READY và nguồn tiền chỉ được ghi/tiêu thụ một lần. Schema core vẫn chạy độc lập; dữ liệu tiền chỉ dùng môi trường thử cho đến cổng B19.

### B14 · Thu nợ và bán kèm thu

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.4/4.9 (checkout/thu nợ/phiếu thu), WEB09.

**Đầu vào:** B13 có account, cash session và ledger. Đọc plan gốc 24.3–24.5 và API/validation mục 24.8.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Payments/Services/CalculateSettlement.php`, `backend/app/Modules/Payments/Actions/`, `backend/app/Modules/Sales/Actions/`, `backend/database/migrations/payments/`.
- CRM: `backend/app/Livewire/Payments/`.
- Test: `backend/tests/Unit/Payments/`, `backend/tests/Feature/Payments/Checkout/`, `backend/tests/Concurrency/Payments/Checkout/`.

**Checklist code**

- [x] **B14.01** Tạo M09 cho phiếu thu, cấu phần và snapshot thanh toán. Viết CalculateSettlement nhận D, S, P và trả toàn bộ cấu phần theo công thức gốc.

B14 đạt kỹ thuật local: [bằng chứng](docs/evidence/B14-checkout-20261203.md), [bản đồ nghiệm thu](docs/evidence/B14-acceptance-map-20261203.md). Schema/upgrade/down20/154, Unit121/642, commands28/594, concurrency9/348, business6/69, integrity17/131, API/UI26/651 cùng API18/448 bổ sung6case, native4/138 và phục hồi M09 đạt. Hồi quy core1382/full1579 đủ IDs qua broad+targeted. Giữ mở CN11/tổng hợp và phần báo cáo CN14 ởB18, phần correction CN59 ởB15; CN17 phải kiểm lại workflow B17. Archive và database dev giữ nguyên.
- [x] **B14.02** PreviewDebtCollection và CollectDebt khóa ca/quỹ rồi tài khoản. Ghi receipt, cấu phần DEBT_COLLECTION, cash event và receivable entry trong một transaction.
- [x] **B14.03** Mở rộng PreviewSale/PostSale đang có. Với ca STOCK_AND_CASH, đọc tài khoản, so account_version và preview, rồi ghi đơn, kho, receipt nếu có, quỹ, nợ và snapshot cùng transaction.
- [x] **B14.04** Checkout khách lẻ bắt buộc đủ tiền. Khách sỉ bắt buộc account READY kể cả thu đủ. Khoản thiếu tạo SALE_CREDIT. Lượt P bằng 0 chỉ ghi tăng nợ và snapshot.
- [x] **B14.05** Enforce loại phiếu và liên kết. CHECKOUT cùng đơn/khách/điểm/ca, DEBT_COLLECTION độc lập có khách và sale_id trống.
- [x] **B14.06** CRM xem phiếu thu, đơn, Thu tại lúc mua và tài khoản hiện tại riêng biệt. Thu nợ riêng và bán kèm tiền đưa/tiền thừa/nợ sau chỉ qua Flutter/API.
- [x] **B14.07** Test giao dịch cạnh tranh làm đổi tiền thừa và bản xem trước. Replay lệnh thành công qua ca đã đóng trả chứng từ cũ.
- [x] **B14.08** Test lỗi giữa kho/receipt/cash/receivable và request_results. Đơn phần 2 dùng cùng PostSale có dispatch theo operating_mode, không nhân bản thuật toán FIFO hoặc tạo đường chốt riêng.

Đầu ra CRM/API là tiền thật giữ lại khớp hai cấu phần và công nợ khớp ledger. Chạy CN01–CN18, CN20, CN21, CN23, CN27, CN57 và CN59. Kiểm thử lại CN17 sau khi chốt tiền hoàn chỉnh ở B17.

**Kiểm tra và cập nhật tiến độ**

- [x] **B14.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Unit/Payments
php artisan test tests/Feature/Payments/Checkout
php artisan test tests/Concurrency/Payments/Checkout
php artisan crm:reconcile-receivables --env=testing
php artisan crm:reconcile-cash --env=testing
```

- [x] **B14.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B14.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** D/S/P và tiền thừa đúng tất cả trường hợp, thu độc lập không tăng doanh thu/kho. Cạnh tranh làm đổi nợ phải trả stale preview; replay qua ca đóng vẫn ra một bộ chứng từ.

### B15 · Sửa phiếu thu và sửa nhầm khách

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.10 (preview/yêu cầu/duyệt sửa thu).

**Đầu vào:** B14 có receipt, components, settlement snapshot và tài khoản thử. Đọc plan gốc 24.5, 24.6, 24.8 và 24.9.

**Tạo/sửa chính**

- Backend: `backend/database/migrations/payments/`, `backend/app/Modules/Payments/Actions/`.
- CRM: `backend/app/Livewire/SettlementCorrections/`.
- Test: `backend/tests/Feature/Payments/Corrections/`, `backend/tests/Concurrency/Payments/Corrections/`.

**Checklist code**

- [x] **B15.01** Tạo workflow PENDING_APPROVAL, POSTED và REJECTED cho settlement_corrections. Lưu source_version, previous_correction_id và chênh lệch từng cấu phần.
- [x] **B15.02** Duyệt dưới khóa nguồn và tài khoản. Chỉ một bản sửa có hiệu lực kế tiếp cho một phiên bản. Sửa tiếp phải dựa trên phiên bản đã duyệt gần nhất.
- [x] **B15.03** Nếu sửa thu tiền của chính ca đang mở, tính quỹ từ cash event gốc cộng chênh lệch tiền giữ lại đúng một lần. Nếu nguồn thuộc ca đóng, chỉ ghi đối soát cho nguồn cũ và phát sinh nợ ở ca xử lý theo quy tắc.
- [x] **B15.04** Sửa khách của phiếu thu nợ độc lập bằng cặp entry phục hồi nợ khách sai và giảm nợ khách đúng. Khóa hai tài khoản theo ID tăng dần.
- [x] **B15.05** Phần vượt nợ khách đúng tạo correction_refund_sources và refund_obligation. Tiền nhận lịch sử gồm phần thu hợp lệ và nguồn phải hoàn.
- [x] **B15.06** Với nguồn đã có chứng từ sửa, khóa và đối soát cả chuỗi. B16 bổ sung kiểm tra các quyết định trả, giảm nợ, chi hoàn và intent đang dành tiền ngay khi các nghiệp vụ đó được thêm.
- [x] **B15.07** CRM có form yêu cầu sửa, preview và duyệt. Màn hình gốc, báo cáo và hồ sơ khách cho biết phiên bản đang có hiệu lực.
- [x] **B15.08** Gắn thông báo yêu cầu/kết quả duyệt đúng quyền. Có fixture nguồn gốc đã CLOSED và nguồn còn OPEN; kiểm tra phần sửa tiền thực giữ và phần chỉ đổi phân loại có tác động quỹ khác nhau.

Tiến độ B15:11/11checkbox đạt local; [bằng chứng](docs/evidence/B15-corrections-20261203.md), [map CN24/CN31–CN33/CN59](docs/evidence/B15-acceptance-map-20261203.md) và [inventory](docs/evidence/B15-regression-inventory-20261203.json). Workflow5/80, Decisions6/64, atomicity22/489, integrity11/187, notifications15/155, concurrency13/550, review8/176, API/UI35/1554 và native5/131 +targets2/61 đã đạt riêng; core1552/full1870 sạch, CN59 mới1/30 và UI5/89 bổ sung sau visual review. Lỗi input focus của harness chưa được tuyên bố ổn định; giữ mọi attempt. Fixture CLOSED chưa thay nghiệm thu workflow B17; báo cáo tổng B18 giữ mở. Tiếp B16.01.

Đầu ra CRM/API là dữ liệu sửa có đúng kỳ gốc, kỳ xử lý và phiên bản. Chạy CN24 và CN31–CN33. CN30, CN52 và CN61 được hoàn thiện với kiểm đếm và báo cáo thật ở B17–B18. Các test nguồn đã chi hoàn chạy cùng B16.

**Kiểm tra và cập nhật tiến độ**

- [x] **B15.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Payments/Corrections
php artisan test tests/Concurrency/Payments/Corrections
php artisan crm:reconcile-receivables --env=testing
php artisan crm:reconcile-cash --env=testing
```

- [x] **B15.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B15.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Nguồn gốc bất biến, mỗi phiên bản có tối đa một bản sửa kế tiếp. Sửa nhầm khách khóa đúng hai tài khoản, phần vượt thành nghĩa vụ hoàn, không ghi sai một khoản chi tiền ở ca xử lý.

### B16 · Trả hàng cấn nợ trước, dư hoàn tiền mặt và lịch sử CRM

**Quyết định hiện hành đã chốt:** [trả hàng ưu tiên cấn nợ](docs/crm-counter-returns.md). Laravel tính R từ đúng dòng/kg, D là nợ hiện tại đã xác minh của đúng khách/sạp gốc, C=min(R,D), F=R−C, nợ sau=D−C. D gồm nợ từ đơn khác tại cùng sạp, không cap theo snapshot nợ/đã thu của đơn, không cấn sang sạp khác. Nhân viên đủ quyền xác nhận trên Flutter tại sạp bán gốc, không chờ Admin thường lệ; CRM quản lý/đọc lịch sử. Backend đã có contract/state/API/migration `DEBT_FIRST`, giữ hồ sơ cũ theo chính sách cũ; ID/tick/checkpoint vẫn là lịch sử, kiểm chứng mới theo ALIGN, không thay nghiệm thu Vue/Flutter.

**Đặc tả target:** mục 4.11/WEB10 của [đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md) bổ sung preview tự động, sổ nợ/nghĩa vụ/chi thực tế và read model lịch sử. Route/component/test cũ chỉ là mapping cần audit; không phục hồi gate Admin hoặc F/C thủ công để khớp test. Chưa giả định endpoint hoặc migration mới đã tồn tại.

**Đầu vào:** B15 có chuỗi sửa và refund_obligations, B08 có chứng từ trả/đảo. Đọc plan gốc 24.8, 24.9 và 24.12.

**Tạo/sửa chính**

- Backend: `backend/database/migrations/payments/`, `backend/app/Modules/Payments/Actions/`, `backend/app/Modules/Cash/Actions/`.
- CRM lịch sử: `backend/app/Livewire/ReturnFinancialResolutions/`, `backend/app/Livewire/RefundPayouts/`; kiểm kê route/component/guard và khả năng đọc/audit theo ACL. Không là cấu trúc Vue hoặc chỉ định actor/approval cho luồng mới.
- Test: `backend/tests/Feature/Payments/Refunds/`, `backend/tests/Concurrency/Payments/Refunds/`.

**Checklist code**

- [x] **B16.01** Giữ baseline M10/PENDING_REVIEW và dữ liệu cũ. Target xác nhận trả hợp lệ trên Flutter không chờ Admin thường lệ, tạo nguồn kho/doanh thu và tài chính liên kết theo contract được thiết kế; không tự chuyển pending hoặc post/nhận kho lại record cũ.
- [x] **B16.02** Preview Laravel trả dòng/kg còn được trả, R, D trước, C=min(R,D), F=R−C, D sau, nguồn và version; Flutter hiển thị cấn nợ/phải hoàn riêng, không cho sửa C/F. D chưa khởi tạo/thiếu dữ liệu không được mặc định 0; nợ/version đổi phải đọc/tính/xác nhận lại.
- [x] **B16.03** Thay F/C thủ công/paid-at-order caps của baseline bằng tính tự động dưới khóa khách/sạp gốc: C=min(R,D), F=R−C. D là dư nợ hiện tại, gồm nợ đơn khác tại cùng sạp dù đơn trả đã thanh toán đủ; không cấn khác sạp hoặc gán thu nợ ngược về đơn. Laravel kiểm actor/quyền/device/site/source/quantity/version/idempotency.
- [x] **B16.04** Ghi nguồn trả, kho/doanh thu theo contract, bút giảm nợ C và nghĩa vụ phải hoàn F nhất quán; lưu R/D trước/C/F/D sau và các ID ledger/result/audit. C=0 không tạo bút giảm nợ 0, F=0 không sinh phiếu chi. C không là thu tiền, F không giảm nợ lần hai; giữ snapshot đơn gốc và phép chia của chứng từ sau ghi sổ.
- [x] **B16.05** Rà CreatePayoutIntent/giữ tiền và contract mới: nếu F>0, nguồn nghĩa vụ phải hoàn liên kết phiếu trả, quỹ/ca/người nhận và request/result. Khóa kiểm số còn phải hoàn/khả dụng, hai intent không dành vượt; không biến nghĩa vụ thành đã chi hoặc cấn nợ thêm khi thiếu quỹ.
- [x] **B16.06** Chi thực tế do nhân viên đủ quyền trên Flutter: chỉ xác nhận đã giao đúng tiền/người nhận mới tạo phiếu chi/cash event và tăng đã hoàn, nguyên tử với result. Intent/retry/lost response cùng lần chi không được trả hai lần; CRM chỉ đọc/đối soát lịch sử, không chi hộ sạp.
- [x] **B16.07** Phải hoàn khác đã hoàn: thiếu quỹ, chưa giao hoặc chưa rõ kết quả giữ số còn phải hoàn/trạng thái phù hợp, không giả cash event hoặc tự giải phóng khi timeout. Chi tiết state/confirm/cancel/ca/cutoff và tác động kiểm kê cần thiết kế, giữ guard/proof và audit record cũ.
- [x] **B16.08** CRM Vue đọc danh sách/chi tiết theo khách/sạp/thời gian/trạng thái: đơn/dòng/kg/lũy kế/R, D trước/C/D sau, F/đã chi/còn phải hoàn, người/thiết bị/kênh/thời gian/lý do/request/result; mở sổ nợ/phiếu chi/audit liên kết. Không sửa/xóa đè C/F hoặc bật form POS/chi tiền trên CRM.
- [x] **B16.09** Bổ sung test mới cho D>R, D=R, 0<D<R, D=0, trả riêng sản phẩm/lũy kế, đơn đã trả đủ còn nợ đơn khác cùng sạp, nợ khác sạp, stale/account chưa xác minh, thu nợ/trả đồng thời, retry/unknown và chi thực tế. NT09/WEB10/CN liên quan phản ánh cấn nợ trước/lịch sử; test Admin/F-C thủ công cũ không là bằng chứng target.

Checkpoint lịch sử B16: **DA_CODE / DAT / DAT**,12/12checkbox đạt local; [hợp đồng](docs/b16-return-refunds-contract.md), [bằng chứng](docs/evidence/B16-refunds-20261203.md), [map CN/NT](docs/evidence/B16-acceptance-map-20261203.md). M10/typed source, RETURN/VOID pending, duyệt F/C, intent/actual payout, API/Livewire và NT09 đã được kiểm bằng lệnh thực. Source-change guards, atomicity và hai process đạt. Core1843/16068 sạch; inventory full2341/24286 đạt theoIDcuối sau bốn target đúngprofile. Lỗi B15 tạo/từ chối sửa tiếp khi đã có nghĩa vụ được sửa bằng proof từngoperation, không mở rộng pending exemption của refund; affected22/251 và API/CRM27/321 sau sửa đạt. Checklist177/278. B16.07 đóng phần pending/non-delivery và barrier hiện hành; COUNTING/close/cutoff thật cùng cash-out mới nối tạiB17, CN45 vẫnCHO_XAC_MINH. CN43 giữ phần báo cáo tổng hợp chờB18. Không suy report tổng/push/Flutter đã đạt từ query server.

Đầu ra B16 mới cần contract/ACL/transaction/đọc lịch sử và bằng chứng cấn nợ trước, hoàn dư thực tế đúng một lần. CN34–CN46, CN53, CN55, CN56, CN58, CN62, CN64, NT09 và WEB10 giữ mã để ánh xạ; bổ sung ca theo mục 7.1, không tự tính mẫu số hoặc tick từ đợt sửa plan. Audit dữ liệu legacy, không áp công thức mới ngược vào hồ sơ đã ghi hoặc tự duyệt/chi pending.

**Kiểm tra và cập nhật tiến độ**

- [x] **B16.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Payments/Refunds
php artisan test tests/Concurrency/Payments/Refunds
php artisan test tests/Feature/Payments/Corrections
php artisan crm:reconcile-inventory --env=testing
php artisan crm:reconcile-receivables --env=testing
php artisan crm:reconcile-cash --env=testing
```

- [x] **B16.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B16.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất target:** test/bằng chứng mới chứng minh C=min(R,D), F=R−C và D sau không âm, đúng khách/sạp, không nhập tay/cap theo đơn; nhận trả một phần/lũy kế và ledger/audit nguyên tử, stale/replay/concurrency không sai số hoặc ghi trùng. Phải hoàn và thực chi tách rõ, CRM truy được toàn chuỗi và report đúng; phương án pending/đã ghi legacy được audit/chuyển tiếp có kiểm soát. Chưa nghiệm thu từ tài liệu hoặc test policy cũ.

### B17 · Chốt quỹ, bàn giao và ca tiếp theo

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.12 (đếm/chốt/bàn giao), WEB11.

Tiến độ B17 hiện hành: **DA_CODE / DAT / DAT**,11/11 mục local; [hợp đồng](docs/b17-cash-close-contract.md), [bằng chứng](docs/evidence/B17-cash-close-20261203.md) và inventory cuối ở cuối bước. M11, transaction, concurrency, native và recovery đã kiểm. Archive `drafts/b17/math/` giữ nguyên; ghi chú triển khai từng phần trong evidence là lịch sử.

**Đầu vào:** B16 có intent/payout và các guard tiền, B07 có chốt STOCK_ONLY. Đọc plan gốc 24.11 và quy tắc COUNTING.

**Tạo/sửa chính**

- Backend: `backend/database/migrations/payments/`, `backend/app/Modules/Shifts/Actions/`, `backend/app/Modules/Cash/Actions/`.
- CRM: `backend/app/Livewire/CashCounts/`, `backend/app/Livewire/CashHandovers/`.
- Test: `backend/tests/Feature/Payments/CashClose/`, `backend/tests/Concurrency/Payments/CashClose/`.

**Checklist code**

- [x] **B17.01** Tạo M11 và mở rộng BeginStockCount để kiểm tra intent tiền chưa giải quyết trước khi lấy mốc.
- [x] **B17.02** Chuyển kho/quỹ sang COUNTING dưới cùng khóa, chụp ledger, phiên bản điều chỉnh và nợ tại mốc. Lệnh tiền hoặc nợ mới bị chặn trong trạng thái này.
- [x] **B17.03** Nhập thực đếm, tính difference, yêu cầu lý do và đúng quyền duyệt. CloseShift ghi chênh kho đã duyệt, snapshot kho/quỹ và trạng thái CLOSED cùng transaction.
- [x] **B17.04** Tạo cash_handovers từ số thực đếm. Tổng để lại, nộp quản lý và còn giữ bằng counted_amount.
- [x] **B17.05** Người nhận tự xác nhận đủ/thiếu/tranh chấp. Từng phần đã thực nhận có nguồn riêng, unique lần sử dụng áp dụng chung cho mở quỹ và cấp giữa ca.
- [x] **B17.06** Xử lý phần thiếu bằng receipt/chứng từ con dưới khóa dòng bàn giao. Số nhận thêm khi ca sau đã mở trở thành nguồn cấp thực nhận của ca đó.
- [x] **B17.07** Test nhận bàn giao sau đóng ca, nhận một phần, dùng nguồn hai lần, cùng người giữ qua hai ca và cạnh tranh thu/chi với kiểm kê.
- [x] **B17.08** CRM đối chiếu/duyệt hoặc trả kiểm đếm, xem bàn giao và giải quyết trách nhiệm. Nhập thực đếm, gửi/chốt/giao/nhận thực tế chỉ qua Flutter/API; nguồn vẫn dùng một lần. Giữ outbox NT10 và hồi quy CN17/CN45/AC61.

Đầu ra CRM/API là ca CLOSED và trạng thái bàn giao riêng, nguồn tiền qua ca truy vết đủ, thông báo đúng các bên. Chạy CN22, CN47–CN51, CN63 và NT10, chạy lại CN17 và CN45.

**Kiểm tra và cập nhật tiến độ**

- [x] **B17.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Payments/CashClose
php artisan test tests/Concurrency/Payments/CashClose
php artisan test --testsuite=Core
php artisan crm:reconcile-cash --env=testing
```

- [x] **B17.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B17.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Chốt kho/quỹ nguyên tử, tiền đang chờ xác minh được chặn trước kiểm kê. Tổng phân chia bằng thực đếm, phần đã nhận tạo đúng nguồn tiền một lần, nhận thiếu không tự chuyển cả tiền sang ca sau.

Tiến độ B17: **DA_CODE / DAT / DAT**,11/11checkbox đạt local; [bằng chứng](docs/evidence/B17-cash-close-20261203.md), [inventory](docs/evidence/B17-regression-inventory-20261203.json) và [map](docs/evidence/B17-acceptance-map-20261203.md). Checklist188/278; tiếpB18.01.

### B18 · Báo cáo tiền, nợ và phiên bản sau sửa

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 4.13 (báo cáo tiền/nợ/quỹ), WEB12.

**Đầu vào:** B14–B17 có receipt, correction, refund, cash count và handover thật. Đọc plan gốc 24.6, 24.7 và 24.8.

**Tạo/sửa chính**

- Backend: `backend/app/Modules/Reporting/Queries/`, `backend/app/Http/Resources/`.
- CRM: `backend/app/Livewire/Reports/Payments/`, `backend/app/Livewire/CustomerAccounts/`.
- Test: `backend/tests/Feature/Payments/Reporting/`, `backend/tests/Concurrency/Payments/Reporting/`.

**Checklist code**

- [x] **B18.01** Viết truy vấn doanh thu, CURRENT_SALE hiệu lực, DEBT_COLLECTION hiệu lực, tiền nhận phải hoàn, nghĩa vụ còn chờ và chi thật theo kỳ tương ứng.
- [x] **B18.02** Công nợ lấy sổ posted_at/sequence theo account, ghi sửa sai ở ca xử lý. Nợ tại một mốc chung bốn điểm dùng cùng as_of.
- [x] **B18.03** Quỹ dự kiến trong ca mở lấy cash event và chênh hiệu lực của nguồn, quỹ đã chốt đọc cash_counts. Bàn giao đọc người đang giữ và số đã nhận.
- [x] **B18.04** Baseline hồ sơ khách tổng từng sạp và hệ thống giữ ACL/nguồn/as_of. Target thêm lịch sử trả/cấn nợ/hoàn: R/D trước/C/F/D sau, đã chi/còn phải hoàn và chứng từ nguồn; tách giá trị hàng trả, cấn nợ, thu nợ bằng tiền, hoàn thực chi. Không sửa số dư hoặc phép chia đã ghi khi thu nợ về sau; cần bằng chứng mới.
- [x] **B18.05** CSV có cùng bộ lọc, snapshot đọc và phiên bản như báo cáo. Chọn người bán hoặc người thu đúng chỉ số.
- [x] **B18.06** Chạy trường hợp nhận 300.000đ, sau sửa có 100.000đ thu nợ và 200.000đ phải hoàn, sau đó chi đủ. Kiểm tra nguồn nhận lịch sử, số còn chờ và quỹ ca chi.
- [x] **B18.07** Dựng bộ dữ liệu golden cho hai ca, một phiếu sửa, một lần chi hoàn và một bàn giao thiếu. Mỗi chỉ số có truy vấn nguồn và tổng mong đợi độc lập; CSV đối chiếu cùng snapshot với màn hình.

Đầu ra CRM/API là đầu kỳ + phát sinh = cuối kỳ theo từng ledger, cả trước và sau sửa. Chạy CN25, CN30, CN52, CN54, CN60 và CN61, đối chiếu lại CN13, CN14 và CN48.

**Kiểm tra và cập nhật tiến độ**

- [x] **B18.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Payments/Reporting
php artisan test tests/Concurrency/Payments/Reporting
php artisan crm:reconcile-receivables --env=testing
php artisan crm:reconcile-cash --env=testing
```

- [x] **B18.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B18.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Doanh thu, thu đã phân loại, tiền nhận phải hoàn và tiền thực chi không cộng trùng. Số nợ khớp ledger, quỹ/biên bản gốc phân biệt sau đối soát, lọc người bán/người thu đúng ý nghĩa.

Checkpoint lịch sử khi chốt B18: **10/10checkbox DAT local**. Khi đó checklist **198/278**, CRM198/210; [bằng chứng](docs/evidence/B18-financial-reports-20261203.md), [inventory](docs/evidence/B18-regression-inventory-20261203.json) và [map](docs/evidence/B18-acceptance-map-20261203.md) đã chốt. B19 còn12mục; G-CRM chưa đạt.

### B19 · Nghiệm thu toàn bộ CRM và chốt API cho app

**Hướng dẫn code và UI:** [Đặc tả Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md), mục 5 (test/CI), WEB01–WEB12 và G-CRM.

**Phân rã từ source hiện tại:** [Chuyển sổ công khai, mở ca tiền nguyên tử, upgrade/concurrency, full restore và API handoff](docs/b19-crm-acceptance-contract.md). Đây là chuẩn bị kỹ thuật; chỉ thực thi và đánh dấu B19 sau khi B18 đạt. Không bỏ riêng blocker mở ca mà thiếu cash/source proof trong cùng transaction.

**Đầu vào:** B01–B18 đã có CRM/API cho kho, tiền, công nợ và báo cáo. G-KHO đã đạt; hoàn thành mốc G-CRM trước khi tạo dự án Flutter.

**Tạo/sửa chính**

- Test: `backend/tests/Feature/Payments/Upgrade/`, `backend/tests/Feature/Core/`, `backend/tests/Feature/Payments/`, `backend/tests/Concurrency/`, `backend/tests/Browser/`.
- Vận hành/hợp đồng: `scripts/`, `docs/operations.md`, `docs/openapi.yaml`, `docs/api-handoff.md`.
- Bằng chứng: `docs/acceptance.md`, `docs/evidence/`, `docs/implementation-progress.md`.

**Checklist code**

- [x] **B19.01** Baseline lịch sử đã chạy Unit/Core/CoreConcurrency trên core và core + payments, nghiệm thu 139 phần CRM/API của phạm vi cũ. Khi triển khai lại, phân loại suite/tiêu chí còn áp dụng trước hồi quy, không phục hồi điều chuyển để đạt test cũ và không tính 139 là mẫu số mới.
- [x] **B19.02** Kiểm trình duyệt cho CRM quản lý/tra cứu/phê duyệt và chặn URL/lệnh Livewire tác nghiệp tại sạp; kiểm toàn bộ nghiệp vụ tại sạp bằng action/API. WEB01–WEB12 tác nghiệp trước 04/12 là bằng chứng lịch sử, thay bằng ma trận kênh hiện hành tại docs/crm-office-workflow.md.
- [x] **B19.03** Dry run nâng từ dữ liệu phần kho sang phần tiền: cutoff, nợ đầu kể cả 0, READY, nguồn quỹ, UNKNOWN_PRE_CUTOVER và chuyển ca STOCK_ONLY → STOCK_AND_CASH. Có kiểm tra nâng cấp chạy lại an toàn.
- [x] **B19.04** Đối chiếu inventory, receivables và cash cho tình huống sửa nhầm khách, hoàn từng phần, quỹ đang dành tiền và bàn giao thiếu. Khôi phục bản sao có cả nợ/tiền/ảnh, đọc lại lịch sử.
- [x] **B19.05** Chốt docs/openapi.yaml cho auth/quyền, ca/mode, toàn bộ nghiệp vụ, mã yêu cầu, decimal string, pagination, offline_read_until, notifications và installation. Bổ sung test hợp đồng request/response/error; không dùng app làm điều kiện để kiểm tra API.
- [x] **B19.06** Tạo docs/api-handoff.md gồm URL môi trường thử, cách lấy tài khoản/secret ngoài repo, fixture hai điểm, luồng minh họa, mã lỗi, phiên bản API và các route theo quyền để app tích hợp.
- [x] **B19.07** Hoàn thành runbook vận hành/cutover/rollback ứng dụng tương thích schema, log và giám sát. Ghi rõ dữ liệu thật/chạy production là đợt vận hành riêng; G-CRM dùng môi trường thử đã đối chiếu.
- [x] **B19.08** Giữ bằng chứng G-CRM/139 phần CRM/API của baseline lịch sử, không suy đạt scope mới. Cổng hiện hành cần tiêu chí còn áp dụng đã chốt, bằng chứng Admin nhập/điều chỉnh, một nhân viên một sạp, từ chối ghi điều chuyển mọi kênh, đúng sổ/quyền/API và restore; audit dữ liệu cũ nếu có. Tách bằng chứng theo mục 7.1–7.2; chỉ khi cổng mới đạt mới bắt đầu B20.01, không coi Flutter/RW đã hoàn tất.

Đầu ra CRM/API là CRM/API hoàn chỉnh cho cả kho và tiền, có hợp đồng để app sử dụng. G-CRM là điều kiện bắt đầu B20; các cột Flutter/MB/native vẫn để chưa kiểm tra.

**Kiểm tra và cập nhật tiến độ**

- [x] **B19.K1** Viết và chạy test của bước, gắn các mã CRM/API được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test --testsuite=Unit
php artisan test --testsuite=Core
php artisan test --testsuite=CoreConcurrency
php artisan test --testsuite=Payments
php artisan test --testsuite=PaymentsConcurrency
php artisan crm:reconcile-inventory --env=testing
php artisan crm:reconcile-receivables --env=testing
php artisan crm:reconcile-cash --env=testing
vendor/bin/pint --test
npm run build
```

- [x] **B19.K2** Chạy kiểm tra chung mục 8 cho phạm vi CRM/API, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra trình duyệt/gateway fake có bằng chứng riêng, không yêu cầu native.
- [x] **B19.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột CRM/API trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md. [Triển khai database full đang dùng 04/12/2026](docs/evidence/DATABASE-full-upgrade-20261204.md): giữ dữ liệu cũ, đối soát, thử restore và lưu backup full.
- [x] **B19.V1** Nghiệm thu các màn hình CRM bằng tài khoản theo vai trò và hai điểm trong môi trường thử, ghi nguồn dữ liệu/phiên bản/người đối chiếu. Việc đưa vào production không phải điều kiện để bắt đầu viết app.

**Điều kiện hoàn tất:** Chỉ bắt đầu B20 khi G-CRM đã DAT. Lỗi hoặc cấu hình native, signing và APNs được xử lý trong đợt app, không được dùng để kết luận CRM chưa có chức năng.

Checkpoint lịch sử B19 ngày 03/12/2026: **12/12 checkbox DAT local**, tổng **210/278**, CRM **210/210**, **G-CRM DAT**. [Hồ sơ nghiệm thu](docs/evidence/B19-crm-acceptance-20261203.md) nối map139, exact-ID inventories, browser/vai trò/hai điểm, upgrade, backup/restore, hợp đồng API và runbook tại revision đó. Công cụ bàn giao cuối đạt2/77, cleanup6checks/12assertions; các lượt lỗi và source checkpoints giữ nguyên. Browser tác nghiệp trong hồ sơ này là lịch sử trước phân luồng; nghiệm thu hiện hành theo B19.02 và mục 7.1–7.2. **Điểm tiếp tục khi đó B20.01** thuộc phạm vi Flutter; app chưa bắt đầu,0/68, không thay điểm tiếp tục checklist RW riêng.

## 6. Checklist app sau nghiệm thu CRM

B20–B25 là checklist lịch sử giữ nguyên 0/68; phần còn áp dụng chỉ bắt đầu sau khi G-CRM được xác minh lại đúng phạm vi mới. B21.06 bị loại, không tạo app hoặc QA điều chuyển. App một sạp dùng backend/API đã được kiểm chứng và cùng dữ liệu nghiệp vụ mà CRM tra cứu/đối soát; các lệnh tại sạp không cần từng có form thực hiện trên CRM. Các điều chỉnh backend phát hiện khi tích hợp cần test hồi quy và cập nhật hợp đồng.

### B20 · Khởi tạo Flutter sau nghiệm thu CRM

**Đầu vào:** G-CRM tại B19 đã DAT và docs/api-handoff.md có hợp đồng/fixture dùng được. Đọc plan gốc 13 và mục 3.6 trước khi tạo mobile.

**Tạo/sửa chính**

- Flutter: `mobile/pubspec.yaml`, `mobile/lib/app/app.dart`, `mobile/lib/app/app_shell.dart`, `mobile/lib/app/router.dart`, `mobile/lib/core/api/`, `mobile/lib/features/auth/`, `mobile/lib/features/sites/`.
- Native/CI: `mobile/android/`, `mobile/ios/`, `.github/workflows/mobile.yml`.
- Tài liệu/test: `docs/devices.md`, `mobile/test/app/`, `mobile/test/features/auth/`, `mobile/integration_test/auth_flow_test.dart`.

**Checklist code**

- [ ] **B20.01** Xác nhận G-CRM đã đạt bằng file bằng chứng và bảng tiến độ. Kiểm tra Flutter/Dart, Android SDK, Xcode, dependency iOS và thiết bị Android/iPhone/iPad. Ghi model/OS và khóa SDK/OS tối thiểu theo kết quả build.
- [ ] **B20.02** Tạo Flutter app trong mobile với Android và iOS cho iPhone/iPad. Khóa dependencies, app ID/bundle ID và API URL theo môi trường; cấu hình ký/entitlement được ghi rõ.
- [ ] **B20.03** Tạo API client, DTO decimal string, lỗi 401/403/409/422/202, pagination và kiểu request_result theo OpenAPI. Không sao chép thuật toán ghi sổ từ backend.
- [ ] **B20.04** Dựng AppShell một/hai vùng, NavigationBar/NavigationRail và router theo mục 3.6. Giữ state ngoài nhánh layout đổi theo kích thước, thử 599/600 và 839/840 logical pixel.
- [ ] **B20.05** Làm đăng nhập bằng username và mật khẩu/đăng xuất; nhận và khóa sạp tác nghiệp duy nhất của staff/leader từ server, header sạp/ca/mode, menu theo quyền, secure storage cho token và xử lý thu hồi phiên/chuyển phân công. Không có chọn sạp tác nghiệp khác cho nhân viên; admin quản lý toàn bộ sạp trên CRM. Dùng API đúng hợp đồng một nhân viên một sạp đã được kiểm.
- [ ] **B20.06** Tạo CI Flutter analyze/test, Android build và job macOS build iOS simulator. Chọn máy qua TEST_DEVICE_ID khi chạy integration_test.
- [ ] **B20.07** Chạy health/login/me trên Android và iOS simulator, layout iPad dọc/ngang/cửa sổ hẹp. Kiểm tra khả năng ký trên thiết bị thật, ghi đầu vào còn thiếu vào docs/devices.md.
- [ ] **B20.08** Tạo sổ theo dõi lỗi tích hợp với API. Nếu hợp đồng không khớp, sửa backend kèm test hồi quy và cập nhật docs/api-handoff.md trước khi tiếp tục phần phụ thuộc.

Đầu ra là nền app Android/iPhone/iPad đăng nhập được vào backend thật, CI mobile và shell thích ứng. Các luồng nghiệp vụ chuyển sang B21/B22.

**Kiểm tra và cập nhật tiến độ**

- [ ] **B20.K1** Viết và chạy test của bước, gắn các mã Flutter và hồi quy backend được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `mobile/`.

```sh
flutter analyze
flutter test test/app
flutter test test/features/auth
flutter test integration_test/auth_flow_test.dart -d "$TEST_DEVICE_ID"
flutter build apk --debug
flutter build ios --simulator
```

- [ ] **B20.K2** Chạy kiểm tra chung mục 8 cho phạm vi app và backend bị ảnh hưởng, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra máy thật/push chỉ đạt khi đã thực chạy đúng thiết bị/dịch vụ.
- [ ] **B20.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột Flutter trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** App nền và API client có kiểm tra đạt. Phần chưa có signing/máy thật được ghi CHO_XAC_MINH và phải được xử lý trước B25; không làm lại CRM hoặc thay cấu trúc nghiệp vụ để né lỗi tích hợp.

### B21 · Ứng dụng Flutter cho kho, bán hàng và báo cáo

**Đầu vào:** B20 có auth/router/API client; nền kho và API phải có bằng chứng phạm vi sạp độc lập. Fixture có hai sạp để kiểm cách ly, mỗi nhân viên chỉ dùng sạp phân công; không dùng B09/B10 làm điều kiện.

**Tạo/sửa chính**

- Flutter: `mobile/lib/features/catalog/`, `shifts/`, `inventory/`, `receiving/`, `sales/`, `stock_count/`, `sale_returns/`, `reports/` dưới `mobile/lib/features/`.
- Test: `mobile/test/features/`, `mobile/integration_test/stock_flow_test.dart`; kiểm cách ly hai sạp bằng luồng nhận/bán tại từng sạp. Không tạo/chạy `transfer_flow_test.dart` theo phạm vi mới.
- Tài liệu: `docs/api-handoff.md`, `docs/devices.md`, `docs/acceptance.md`.

**Checklist code**

- [ ] **B21.01** Làm danh mục/tra cứu, tồn điểm và toàn chợ trong quyền, mở ca tại sạp phân công duy nhất và trạng thái READY/OPEN/COUNTING/CLOSED theo API. Hiển thị rõ sạp, mốc dữ liệu và mode ca; quyền đọc tồn toàn chợ không cấp quyền tác nghiệp sạp khác.
- [ ] **B21.02** Làm nhận nhà cung cấp: dự kiến/thực nhận, nhận từng đợt, thiếu/thừa, upload ảnh riêng và chi tiết lô. Một lần cân giữ mã yêu cầu qua mất phản hồi.
- [ ] **B21.03** Làm bán: khách, sản phẩm, kg/giá, preview FIFO và tiền máy chủ, xác nhận, tra kết quả. Preview đổi phải yêu cầu xác nhận lại. App không quyết định tồn hoặc tiền ghi sổ.
- [ ] **B21.04** Làm HOLD/SELLABLE, hao hụt, kiểm kê, gửi duyệt/duyệt/chốt trong quyền; COUNTING hiển thị đúng và xử lý lỗi từ máy chủ.
- [ ] **B21.05** Làm nhận trả toàn bộ/một phần đúng sản phẩm/kg tại sạp gốc trên Flutter theo quyền, không chờ Admin thường lệ. Preview Laravel hiển thị R/D trước/C=min(R,D)/F=R−C/D sau và lịch sử/lũy kế, không sửa tay C/F; xác nhận online giữ version/request key. Contract kho/tình trạng/lô/API cần thiết kế trước code; B22 nối cấn nợ/nghĩa vụ/chi thực tế và CRM đọc lịch sử.
- [ ] **B21.06** Lịch sử — luồng điều chuyển/nhận chuyển/trả nguồn/bù hai đầu đã loại khỏi phạm vi mới. Giữ ID và trạng thái baseline, không triển khai màn/API/menu/push/pilot/QA hoặc đổi tick để tính lại tiến độ; không mở lại theo B09/B10.
- [ ] **B21.07** Làm trang tồn, lịch sử, dashboard và báo cáo trong quyền, thiếu giá/giá 0 và bộ lọc kỳ/as_of/cost_as_of. Giá nhạy cảm chỉ lấy từ Resource được cấp quyền.
- [ ] **B21.08** Mỗi form có bố cục điện thoại và iPad, trạng thái tải/lỗi/rỗng/chờ kết quả, mã yêu cầu giữ trước gửi. Tách repository để B23 bổ sung lưu bền vững và offline.
- [ ] **B21.09** Chạy AC còn áp dụng cho nhận NCC hai lô → bán → trả riêng sản phẩm/kg → kiểm kê/báo cáo tại một sạp trên Android/iPhone/iPad, đối chiếu CRM/ledger/lịch sử. Thêm kiểm C=min(R,D), F=R−C và D đúng khách/sạp; A không dùng tồn/nợ B, không điều chuyển. Lỗi backend có test hồi quy, API đạt không thay bằng chứng app.

Đầu ra là luồng kho/bán/báo cáo một sạp trên app dùng cùng dữ liệu với CRM. Chỉ kiểm phần app của AC còn áp dụng sau khi phân loại phạm vi mới; không dùng dải AC lịch sử để phục hồi điều chuyển; AC42 kiểm tra sau restore tại B25, các mã offline ở B23.

**Kiểm tra và cập nhật tiến độ**

- [ ] **B21.K1** Viết và chạy test của bước, gắn các mã Flutter và hồi quy backend được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `mobile/`.

```sh
flutter analyze
flutter test test/features
flutter test integration_test/stock_flow_test.dart -d "$TEST_DEVICE_ID"
```

- [ ] **B21.K2** Chạy kiểm tra chung mục 8 cho phạm vi app và backend bị ảnh hưởng, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra máy thật/push chỉ đạt khi đã thực chạy đúng thiết bị/dịch vụ.
- [ ] **B21.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột Flutter trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Người dùng trong quyền thực hiện được luồng kho trên app và thấy kết quả tương ứng ở CRM. Mã/phiên bản/ca từ API được giữ đúng, không có thuật toán ghi sổ riêng trong Flutter.

### B22 · Ứng dụng Flutter cho tiền, công nợ và bàn giao

**Đầu vào:** B21 có bán/chốt/trả, CRM tiền B13–B19 và hợp đồng API đã đạt. Đọc phạm vi màn hình Flutter ở plan gốc 24.7.

**Tạo/sửa chính**

- Flutter: `mobile/lib/features/payments/`, `customer_accounts/`, `refunds/`, `cash_close/` và mở rộng `sales/`, `sale_returns/`, `reports/`.
- Test: `mobile/test/features/payments/`, `customer_accounts/`, `refunds/`, `cash_close/` dưới `mobile/test/features/`.
- Integration: `mobile/integration_test/checkout_flow_test.dart`, `mobile/integration_test/refund_flow_test.dart`, `mobile/integration_test/cash_handover_flow_test.dart`.

**Checklist code**

- [ ] **B22.01** Hiển thị tài khoản khách tại điểm, nợ hiện tại/lịch sử, NOT_INITIALIZED/READY và quyền người dùng. Phân biệt Thu tại lúc mua với trạng thái tài khoản hiện tại.
- [ ] **B22.02** Mở rộng bán với tiền đưa, thu đơn/thu nợ, tiền thừa và nợ sau từ preview. Gửi account_version và expected_shift_id, xử lý SETTLEMENT_PREVIEW_STALE mà không tự đổi số nhân viên đang xác nhận.
- [ ] **B22.03** Làm thu nợ độc lập với mã yêu cầu riêng, chứng từ thu và tra kết quả sau mất phản hồi. Trường hợp không còn nợ không tạo phiếu thu mới.
- [ ] **B22.04** Làm xem chuỗi sửa phiếu, nguồn gốc/kỳ xử lý và kết quả sửa sai quản lý theo quyền trên CRM. Phần giao nhau với trả/hoàn cần kiểm contract cấn nợ trước và source-change/ledger; sửa sai quản lý là luồng riêng, không thêm gate Admin cho trả thường lệ hoặc tự sửa C/F đã ghi.
- [ ] **B22.05** Làm cấn nợ trước và hoàn dư trên Flutter: Laravel tính C=min(R,D hiện tại khách/sạp gốc), F=R−C, không cap nợ đơn/paid-at-order hoặc cho nhập tay. Xác nhận không chờ Admin thường lệ, ghi nợ/nghĩa vụ/lịch sử đúng một lần; F>0 chỉ tăng đã chi khi thực giao. Pending/thiếu quỹ/unknown không giả đã chi hoặc tự hủy; intent/result/version/ACL và chi tiết state/API phải được thiết kế/kiểm.
- [ ] **B22.06** Làm kiểm đếm/chốt kho/quỹ, bàn giao, người nhận xác nhận từng phần/thiếu, theo dõi nguồn tiền và ca kế tiếp. Mode STOCK_ONLY vẫn dùng luồng kho.
- [ ] **B22.07** Hoàn thiện màn hồ sơ khách/báo cáo trong quyền, tách thu mới/điều chỉnh/chi thực tế. Dùng hợp đồng Laravel trong quyền, không cộng tổng bằng dữ liệu cache thiếu.
- [ ] **B22.08** Phân loại CN01–CN64 và kiểm mobile theo cấn nợ trước, đặc biệt D>R/=R/0<D<R/=0, đơn đã thanh toán đủ còn nợ đơn khác cùng sạp, nợ khác sạp, thu nợ/trả đồng thời, stale/retry/unknown và actual payout. Dựng nguồn bằng action/API đúng quyền, không Admin approve/F-C thủ công; CRM đọc before/after/phiếu chi/audit, không tự đổi evidence hoặc tick baseline.

Đầu ra là bán/thu/nợ/trả cấn nợ trước/hoàn dư/chốt/bàn giao trên app khớp CRM và sổ Laravel. Quyền/sạp, giá trị trả/nợ/version/quỹ do server kiểm; phần phải hoàn khác đã giao tiền. Contract/state/API/migration cần thiết kế và bằng chứng mới, không tính đạt B22/G-APP từ test Admin/F-C thủ công hoặc sửa tài liệu.

**Kiểm tra và cập nhật tiến độ**

- [ ] **B22.K1** Viết và chạy test của bước, gắn các mã Flutter và hồi quy backend được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Lệnh dưới là mapping dự kiến trong `mobile/` sau khi viết test theo contract cấn nợ trước; `test/features/refunds` và `integration_test/refund_flow_test.dart` phải có ca tự động C/F và chi thực tế mới. Không dùng test policy cũ hoặc suite chưa viết làm nghiệm thu target.

```sh
flutter analyze
flutter test test/features/payments
flutter test test/features/customer_accounts
flutter test test/features/refunds
flutter test test/features/cash_close
flutter test integration_test/checkout_flow_test.dart -d "$TEST_DEVICE_ID"
flutter test integration_test/refund_flow_test.dart -d "$TEST_DEVICE_ID"
flutter test integration_test/cash_handover_flow_test.dart -d "$TEST_DEVICE_ID"
```

- [ ] **B22.K2** Chạy kiểm tra chung mục 8 cho phạm vi app và backend bị ảnh hưởng, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra máy thật/push chỉ đạt khi đã thực chạy đúng thiết bị/dịch vụ.
- [ ] **B22.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột Flutter trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.

**Điều kiện hoàn tất:** Hai client CRM và app đọc cùng sổ, cùng phiên bản. Retry và lỗi mạng không tạo thu/chi lần hai; UI thể hiện đầy đủ trạng thái tiền chưa rõ kết quả.

### B23 · Offline, phục hồi và hoàn thiện giao diện điện thoại/iPad

**Đầu vào:** B21/B22 đã có toàn bộ form dùng API thật. Đọc plan gốc 13, AC17/18/50/69 và MB01–MB05.

**Tạo/sửa chính**

- Flutter: `mobile/lib/core/storage/`, `mobile/lib/core/adaptive/`, `mobile/lib/app/router.dart` và các feature đang có.
- Test: `mobile/test/core/storage/`, `mobile/test/adaptive/`, `mobile/integration_test/offline_recovery_test.dart`, `mobile/integration_test/device_layout_test.dart`.
- Bằng chứng: `docs/devices.md`, `docs/acceptance.md`, `docs/evidence/`.

**Checklist code**

- [ ] **B23.01** Lưu cache/nháp/pending_requests trong SQLite, mã hóa nội dung nhạy cảm AES-GCM, khóa theo tài khoản ở secure storage và xác thực owner/site/schema. Migration local giữ dữ liệu nháp/mã chờ qua nâng cấp.
- [ ] **B23.02** Lưu operation, key và payload đã xác nhận trước gửi; khởi động lại tra kết quả cũ trước. Reconnect cho nháp chưa gửi phải lấy preview mới và người dùng xác nhận.
- [ ] **B23.03** Áp dụng offline_read_until từ máy chủ, cache expiry, thời gian trôi qua và xử lý reboot/đổi đồng hồ theo mục 13.2. Mất mạng chỉ đọc dữ liệu còn quyền và lưu nháp, không báo đã ghi sổ.
- [ ] **B23.04** Logout/đổi tài khoản xóa cache đọc, khóa nháp và pending theo chủ sở hữu; khi đăng nhập lại phải kiểm tra quyền mới. Thử trích SQLite và backup với dữ liệu mẫu.
- [ ] **B23.05** Kiểm tra layout 599/600, 839/840, dọc/ngang/cửa sổ iPad, bàn phím ngoài, text scale 200%, SafeArea và focus. Giữ form/mã gửi khi resize và khi chuẩn bị điều hướng từ thông báo.
- [ ] **B23.06** Hoàn thiện chụp/chọn ảnh và xử lý từ chối quyền/hủy picker, liên kết ảnh đúng chủ/điểm và khôi phục form.
- [ ] **B23.07** Chạy AC17, AC18, AC50, AC69 và MB01–MB05 trên máy thật với API thử. Thử mất mạng trước gửi, sau commit, đóng app/nâng cấp app, thu hồi quyền và gửi lại sau ca đóng.

Đầu ra là nháp/phản hồi được phục hồi an toàn và giao diện dùng được trên ba nhóm thiết bị cho nghiệp vụ còn áp dụng; giữ 149 mã baseline để truy vết, không phục hồi nháp/lệnh điều chuyển đã bỏ.

**Kiểm tra và cập nhật tiến độ**

- [ ] **B23.K1** Viết và chạy test của bước, gắn các mã Flutter và hồi quy backend được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `mobile/`.

```sh
flutter analyze
flutter test test/core/storage
flutter test test/adaptive
flutter test integration_test/offline_recovery_test.dart -d "$TEST_DEVICE_ID"
flutter test integration_test/device_layout_test.dart -d "$TEST_DEVICE_ID"
```

- [ ] **B23.K2** Chạy kiểm tra chung mục 8 cho phạm vi app và backend bị ảnh hưởng, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra máy thật/push chỉ đạt khi đã thực chạy đúng thiết bị/dịch vụ.
- [ ] **B23.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột Flutter trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.
- [ ] **B23.V1** Chạy AC17/18/50/69 và MB01–MB05 trên Android, iPhone, iPad thật; ghi model/OS, dữ liệu thử, phép kiểm tra cache và kết quả qua các trạng thái mạng.

**Điều kiện hoàn tất:** Không lẫn nháp hoặc dữ liệu giữa tài khoản, không ghi sổ offline hoặc nhân đôi sau retry. Các kiểm tra máy thật còn thiếu giữ CHO_XAC_MINH.

### B24 · Hộp thư app và push FCM/APNs

**Đầu vào:** Backend đã có outbox/hộp thư, `FcmHttpV1PushGateway` (gửi FCM HTTP v1), nguồn `sale.posted` (category `sales`, gồm đơn bán chịu 100%), `payment-receipt.posted` (thu nợ riêng; CHECKOUT không phát trùng) và `admin.announcement` (Admin gửi thông báo tổng). Kiểm chứng hồi quy của revision hiện hành theo checklist ALIGN; gateway fake/HTTP fake không chứng minh thiết bị nhận push thật. App có auth, các route nghiệp vụ và lớp storage từ B20–B23. Team Flutter thực hiện đăng ký/đồng bộ FCM registration token qua `PUT /api/v1/me/push-installations/{installationId}` (truyền token vào trường `fid`) và thu hồi qua `DELETE` đúng hợp đồng tại mục 3.7 và [api-handoff.md](docs/api-handoff.md).

**Tạo/sửa chính**

- Flutter: `mobile/lib/features/notifications/`, `mobile/lib/core/notifications/notification_coordinator.dart`, `mobile/lib/app/router.dart`, `mobile/android/`, `mobile/ios/`.
- Backend tích hợp: `backend/app/Modules/Notifications/Gateways/`, cấu hình credentials ngoài repo, `docs/notifications.md`.
- Test: `mobile/test/features/notifications/`, `mobile/test/core/notifications/`, `mobile/integration_test/notification_flow_test.dart`; test hồi quy Notifications phía backend.

**Checklist code**

- [ ] **B24.01** Xác minh Firebase theo môi trường, firebase_core/firebase_messaging, cơ chế FID và adapter FCM HTTP v1 theo bộ SDK đã khóa. Cấu hình APNs, capability/background modes, Android channels và signing; bí mật nằm ngoài repo/app.
- [ ] **B24.02** Làm đăng ký/thay/thu hồi installation theo phiên thiết bị, binding_version và permission. Đồng bộ khi đăng nhập, đổi tài khoản, logout offline/online và resume.
- [ ] **B24.03** Làm hộp thư, lọc theo nhóm/điểm, số chưa đọc, đọc từng mục/đọc tất cả theo through_sequence, cài đặt push. Dùng cùng server với CRM và áp dụng cache/mã hóa của B23.
- [ ] **B24.04** Xin quyền sau giải thích, xử lý cấp/từ chối/thay đổi Settings. Foreground hiển thị một banner; background/đã đóng dùng alert chung và getInitialMessage/onMessageOpenedApp.
- [ ] **B24.05** Điều hướng notification_id sau xác thực/kiểm tra chủ sở hữu/quyền. Giữ nháp, hiển thị điểm/ca của nguồn; push hoặc callback nền không xác nhận kho/tiền.
- [ ] **B24.06** Bật gateway thật trên môi trường thử và kiểm tra retry, lỗi địa chỉ, hết TTL, outbox recovery và thông báo đến muộn. Dedupe banner/hộp thư, số chưa đọc lấy từ server.
- [ ] **B24.07** Chạy đầy đủ NT01–NT10 với nguồn kho/tiền thật ở môi trường thử, gồm đọc trên điện thoại rồi iPad, đổi tài khoản, tắt quyền, force-stop và nội dung màn khóa. API/CRM regression chạy khi có sửa backend.
- [ ] **B24.08** Hoàn thành tài liệu cấu hình/khôi phục/cảnh báo push và ghi rõ provider accepted khác read_at. Thiếu credential hoặc thiết bị là CHO_XAC_MINH, không coi fake gateway là push đã đạt.

Đầu ra là hộp thư app đồng bộ CRM, push trên Android/iPhone/iPad đúng người/quyền và xử lý được mất mạng/đổi tài khoản. Hoàn tất phần app của NT01–NT10.

**Kiểm tra và cập nhật tiến độ**

- [ ] **B24.K1** Viết và chạy test của bước, gắn các mã Flutter và hồi quy backend được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test tests/Feature/Core/Notifications
php artisan test tests/Concurrency/Core/Notifications
```

Chạy trong `mobile/`.

```sh
flutter analyze
flutter test test/features/notifications
flutter test test/core/notifications
flutter test integration_test/notification_flow_test.dart -d "$TEST_DEVICE_ID"
```

- [ ] **B24.K2** Chạy kiểm tra chung mục 8 cho phạm vi app và backend bị ảnh hưởng, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra máy thật/push chỉ đạt khi đã thực chạy đúng thiết bị/dịch vụ.
- [ ] **B24.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột Flutter trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.
- [ ] **B24.V1** Thử gửi/nhận/chạm push với FCM/APNs thật trên Android, iPhone, iPad, đủ foreground/background/khởi động mới, quyền bị tắt và đăng xuất offline. Lưu cùng nguồn chứng từ và phiên bản môi trường.

**Điều kiện hoàn tất:** NT01–NT10 được phân loại theo scope mới; NT09 cần contract/test thông báo trả cấn nợ trước/phải hoàn/thực chi và deep link lịch sử mới, không queue Admin thường lệ. Các thông báo có bằng chứng app tương ứng, không rò nội dung nhạy cảm qua màn khóa, không mở chứng từ sai tài khoản và không phát sinh nghiệp vụ từ thông báo.

### B25 · Nghiệm thu CRM–app, bản ký và pilot thiết bị

**Đầu vào:** B19 G-CRM đã đạt, B20–B24 có code/test và các đầu vào thiết bị/signing đầy đủ. Đây là mốc G-APP cuối cùng.

**Tạo/sửa chính**

- Test: `mobile/integration_test/`, `backend/tests/Feature/`, `backend/tests/Concurrency/`.
- Phát hành: `.github/workflows/mobile.yml`, signing/secret theo môi trường, `docs/operations.md`.
- Bằng chứng: `docs/acceptance.md`, `docs/devices.md`, `docs/evidence/`, `docs/implementation-progress.md`.

**Checklist code**

- [ ] **B25.01** Chạy hồi quy core riêng và core + payments, kiểm tra hợp đồng API giữ tương thích với CRM. Chạy toàn bộ widget/integration app bằng dữ liệu thử đã đối chiếu.
- [ ] **B25.02** Đóng mọi phần CRM/API và Flutter còn áp dụng sau khi phân loại 149 mã baseline lịch sử; phần điều chuyển đã bỏ không là điều kiện nghiệm thu. Nếu một mã có hai phần, chỉ ghi DAT toàn bộ khi cả hai đã đạt; các phần không áp dụng có lý do xác định từ đầu.
- [ ] **B25.03** Build Android App Bundle/APK và iOS IPA có ký đúng môi trường. Cài bản release trên Android/iPhone/iPad thật, chạy MB06 gồm clean install và nâng cấp với nháp/pending requests.
- [ ] **B25.04** Chạy pilot hai sạp độc lập: nhập NCC/bán/trả một phần cấn nợ trước/hoàn dư thực tế/sửa phiếu/thu/chốt/bàn giao, CRM quản lý đối chiếu lịch sử. Kiểm cạnh tranh/quyền/cách ly tồn–nợ–đơn, C=min(R,D), F=R−C, chưa giao không ghi đã chi và retry không chi trùng; không điều chuyển hoặc dùng điều chỉnh để lách. Chỉ pilot khi contract/state và test target đã đạt.
- [ ] **B25.05** Thử kết nối mất sau commit, force-stop, quyền bị thu hồi, push chậm/lặp, chuyển màn hình/resize và app nâng cấp. Đối chiếu số liệu CRM sau từng nhóm lỗi.
- [ ] **B25.06** Kiểm tra restore dữ liệu/ảnh và ứng dụng có thể kết nối lại đúng chứng từ, nguồn quỹ, pending và hộp thư. Hoàn thiện hướng dẫn nhân viên và quản lý theo nền tảng.
- [ ] **B25.07** Lập hồ sơ phát hành gồm app/build/schema/API, môi trường và người đối chiếu. Chỉ chuyển chạy thật theo runbook khi các điều kiện nghiệm thu và đầu vào vận hành đã đạt.

Đầu ra là bộ CRM + app được nghiệm thu đúng phạm vi mới, release có ký và hồ sơ phân loại 149 mã lịch sử kèm bằng chứng cho từng phần còn áp dụng; không tự tính mẫu số mới.

**Kiểm tra và cập nhật tiến độ**

- [ ] **B25.K1** Viết và chạy test của bước, gắn các mã Flutter và hồi quy backend được phân công ở mục 7.1. Ghi số ca, kết quả và lỗi còn lại, không tính suite rỗng hoặc chưa chạy là đạt.

Chạy trong `backend/`.

```sh
php artisan test --testsuite=Unit
php artisan test --testsuite=Core
php artisan test --testsuite=CoreConcurrency
php artisan test --testsuite=Payments
php artisan test --testsuite=PaymentsConcurrency
php artisan crm:reconcile-inventory --env=testing
php artisan crm:reconcile-receivables --env=testing
php artisan crm:reconcile-cash --env=testing
```

Chạy trong `mobile/`.

```sh
flutter analyze
flutter test
flutter test integration_test -d "$TEST_DEVICE_ID"
flutter build appbundle --release
flutter build ipa --release
```

- [ ] **B25.K2** Chạy kiểm tra chung mục 8 cho phạm vi app và backend bị ảnh hưởng, sửa lỗi rồi chạy lại tập liên quan. Kiểm tra máy thật/push chỉ đạt khi đã thực chạy đúng thiết bị/dịch vụ.
- [ ] **B25.D1** Cập nhật hợp đồng/tài liệu thay đổi, cột Flutter trong docs/acceptance.md, bằng chứng docs/evidence và điểm tiếp tục trong docs/implementation-progress.md.
- [ ] **B25.V1** Nghiệm thu MB06 và pilot tích hợp trên ba nhóm máy thật. Ghi người thực hiện, build/OS, điểm/ca, kết quả tiền/kho/nợ và các bước phát hành vận hành được giao.

**Điều kiện hoàn tất:** G-APP chỉ DAT khi mọi tiêu chí còn áp dụng theo bảng phạm vi mới có bằng chứng (149 mã giữ để truy vết lịch sử, chưa tính mẫu số mới), mọi lỗi sai số/quyền/ghi trùng đã sửa và chạy lại, bản ký/thiết bị/push/restore được xác minh. Không gộp kết quả simulator thành kết quả máy thật.

## 7. Kế hoạch kiểm thử và bằng chứng

### 7.1 Phân công nghiệm thu theo CRM/API và app

Giữ đủ 149 mã nghiệp vụ và bảng phân công lịch sử bên dưới để truy vết, không coi là mẫu số nghiệm thu phạm vi mới. B09/B10 và phần điều chuyển ghép trong B21 hoặc mã khác bị loại ở mọi kênh; phân loại từng mã/phần ghép theo [sạp độc lập](docs/crm-independent-sites.md) và bảng nghiệm thu trước khi triển khai, không tự tính tổng mới. Cột CRM/API là nhóm theo dõi kỹ thuật, không có nghĩa mọi giao dịch đều có biểu mẫu trên CRM. Trong bằng chứng của mỗi mã, phân loại phần áp dụng theo bốn kênh sau; phần không áp dụng ghi lý do theo [ma trận phân luồng](docs/crm-office-workflow.md), không tạo thêm mã hoặc thay trạng thái checkbox chỉ vì chỉnh mô tả kế hoạch.

| Phần nghiệm thu | Bằng chứng cần có |
|---|---|
| CRM tra cứu | Browser trên Vue thật, đọc chứng từ/tổng trong quyền, bộ lọc trang, ảnh/export private; không chọn sạp thao tác chung. Livewire/browser cũ là baseline, chưa chứng minh Vue |
| Lệnh quản lý CRM | Laravel adapter/ACL và UI Vue cho command được phép: Admin nhập/điều chỉnh kho, từ chối staff/leader, chống trùng CRM–Flutter, history/ledger và pending/stale/replay. Trả cấn nợ trước do Flutter thực hiện, CRM đọc R/D trước/C/F/D sau và lịch sử chi; không có queue Admin thường lệ hoặc POS/chi hộ sạp |
| Nghiệp vụ tại sạp qua backend/API | Action/API kiểm giao dịch, FIFO/tiền/kg, ledger, cạnh tranh/retry và sạp phân công duy nhất. Web chặn lệnh ngoài ma trận và actor thiếu quyền qua URL/public method/snapshot, không ghi giao dịch; không coi nhập/điều chỉnh kho Admin hợp lệ là field-only |
| Client Flutter | Phần B20–B25 còn áp dụng kiểm tương tác/tích hợp app một sạp trên thiết bị; API/browser đạt không thay kết quả này; giữ 0/68 là baseline lịch sử |

Ngoại lệ quản lý phải có trường hợp được phép và bị từ chối riêng: admin nhập kho trực tiếp và điều chỉnh tồn có chứng từ; tồn đầu create/edit/save/post; nộp tiền confirm/cancel theo ACL người nhận/người xác minh; kiểm kê duyệt/trả/hủy, kiểm đếm quỹ duyệt/trả và bàn giao resolve. Hai ngoại lệ kho Admin và ràng buộc staff/leader một sạp đã có backend, cần kiểm hồi quy đúng revision theo [phạm vi Admin](docs/crm-admin-scope.md). Kiểm admin toàn bộ sạp, staff/leader bị từ chối lệnh quản lý mới, phân công 0/nhiều sạp, phiên cũ sau đổi sạp, sai quyền/sạp, trạng thái thay đổi và snapshot cũ; không suy quyền từ class hoặc tên confirm/cancel. Tách bằng chứng CRM tra cứu, lệnh quản lý, backend/API và Flutter; API đạt không thay browser quản lý hoặc thao tác app.

| Bước | Kịch bản CRM/API | Kịch bản Flutter |
|---|---|---|
| B03 | AC29–AC30, NT01–NT03, NT06–NT07 | — |
| B04 | AC41, AC54–AC55, AC65–AC67 | — |
| B05 | AC01–AC05, AC59, AC68 | — |
| B06 | AC11–AC16, AC18–AC19, AC38, AC50–AC52 | — |
| B07 | AC31–AC34, AC44, AC61 | — |
| B08 | AC40, AC43, AC45–AC46, AC53, AC60 | — |
| B09 · lịch sử, ngoài phạm vi mới | AC20–AC24, AC26–AC28, AC37 — giữ mapping cũ, không kiểm luồng điều chuyển | — |
| B10 · lịch sử, ngoài phạm vi mới | AC25, AC47–AC49, AC63–AC64 — giữ mapping cũ, không kiểm luồng trả/bù | — |
| B11 | AC06–AC10, AC35–AC36, AC39, AC56–AC58, AC62, NT08 | — |
| B12 | AC42 | — |
| B13 | CN19, CN26, CN28–CN29 | — |
| B14 | CN01–CN18, CN20–CN21, CN23, CN27, CN57, CN59 | — |
| B15 | CN24, CN31–CN33 | — |
| B16 | CN34–CN46, CN53, CN55–CN56, CN58, CN62, CN64, NT09 | — |
| B17 | CN22, CN47–CN51, CN63, NT10 | — |
| B18 | CN25, CN30, CN52, CN54, CN60–CN61 | — |
| B21 | — | Mapping lịch sử AC01–AC16, AC19–AC41, AC43–AC49, AC51–AC68; loại phần điều chuyển, giữ phần ghép còn áp dụng theo bảng nghiệm thu |
| B22 | — | CN01–CN64 |
| B23 | — | AC17–AC18, AC50, AC69, MB01–MB05 |
| B24 | — | NT01–NT10 |
| B25 | — | AC42, MB06 |

**Baseline lịch sử của các cổng, không phải tổng phạm vi mới:** G-KHO tại B12 từng xét 67 AC áp dụng cho CRM/API (ngoại trừ AC17 và AC69) cùng NT01–NT03, NT06–NT08, tổng 73 phần kiểm tra. G-CRM tại B19 bổ sung 64 CN, NT09–NT10, tổng 139 phần CRM/API. Sáu MB, AC17/AC69 và NT04/NT05 không áp dụng cho cổng CRM, được thực hiện trong đợt app.

G-APP tại B25 chỉ đóng các phần còn áp dụng sau khi bảng phạm vi mới được chốt; 149 mã và các tổng 73/139 ở trên chỉ giữ lịch sử, chưa có mẫu số thay thế. AC42 được thực hiện lại để kiểm tra app sau phục hồi. AC/CN thao tác chỉ dành cho admin trên CRM vẫn có kiểm tra tích hợp hoặc quyền tương ứng trên app; không mở thêm quyền quản trị chỉ để chạy test. B21–B25 chạy cùng dữ liệu nguồn, backend và app đúng phiên bản.

Trả/hoàn và ca ghép cần bằng chứng mới theo [quy tắc cấn nợ trước](docs/crm-counter-returns.md): Laravel tự tính C=min(R,D), F=R−C; D là nợ hiện tại khách/sạp gốc gồm đơn khác cùng sạp, không cap theo nợ/đã trả của đơn, không cấn sạp khác. Flutter nhân viên đủ quyền xác nhận không chờ Admin thường lệ; CRM đọc nguồn/lượng/lũy kế, D trước/C/F/D sau, sổ nợ/nghĩa vụ/chi thực tế và audit. Mẫu ca mapping bổ sung bên dưới không đổi149ID hoặc tick, test policy cũ chỉ là lịch sử.

#### 7.1.1 Ma trận kiểm mới cho trả cấn nợ trước và lịch sử

Đây là yêu cầu test cần viết/chạy sau thiết kế contract, không là kết quả hoặc ID thay thế 149 mã. Ánh xạ phần lượng/nguồn vào B08/B21 và AC trả còn áp dụng; tài chính vào B16/B22 và CN34–CN46/CN liên quan; history/report vào B18/WEB10/WEB12; outbox/deep link vào NT09. Bảng nghiệm thu phải ghi phần Laravel/API, Vue và Flutter riêng.

| Ca cần kiểm | Kết quả mong đợi |
|---|---|
| R=200.000đ; D=300.000/200.000/150.000/0 | C/F lần lượt 200.000/0; 200.000/0; 150.000/50.000; 0/200.000. D sau 100.000/0/0/0; không bút giảm nợ 0 hoặc phiếu chi F=0 |
| Đơn trả đã thanh toán đủ, khách còn nợ đơn khác cùng sạp | Vẫn dùng D hiện tại và cấn trước, không paid-at-order/unpaid-order caps; không sửa snapshot đơn hoặc gán lần thu nợ cũ ngược về đơn |
| Chỉ có nợ ở sạp B; trả tại A | D_A=0 hợp lệ → hoàn R, nợ B giữ nguyên; đổi site/account/source trong payload hoặc replay không vượt ACL. Tài khoản A thiếu/chưa khởi tạo không được coi 0 |
| Chỉ trả Su su trong đơn Su su200.000+cà chua300.000 | R=200.000, giữ phần cà chua; nhiều lần trả không vượt lượng/giá trị còn lại, nguồn/lô/tình trạng theo contract, không nhận kho/doanh thu hai lần |
| Preview cũ và thu nợ/trả/bán đồng thời cùng khách/sạp | Khóa/version giữ D hiện tại, stale yêu cầu preview/xác nhận lại, không âm nợ hoặc cấn vượt; hai giao dịch có before/after/sequence khớp sổ |
| Lỗi giữa kho/doanh thu/nợ/nghĩa vụ/audit/result; retry/unknown | Rollback toàn bộ hoặc replay đúng kết quả đã commit bằng key cũ; payload đổi không dùng lại key, không ghi thêm kho/nợ/nghĩa vụ |
| F>0, thiếu quỹ/chưa giao/unknown; hai lần chi tranh phần cuối | F phải hoàn khác đã chi; không cash event giả, không chi vượt nghĩa vụ/quỹ, không tự hủy khi chưa rõ; thực giao xác nhận đúng một lần mới tăng đã hoàn |
| CRM hồ sơ khách/phiếu trả/sổ nợ/phiếu chi/audit/CSV | Đúng R/D trước/C/F/D sau, F=đã chi+còn hợp lệ; C khác thu nợ tiền, không giảm nợ/doanh thu hai lần. Scope/as_of/filter/private asset đúng; thu nợ sau không đổi phép chia đã ghi |
| Legacy đã ghi/pending/intent/quỹ và old URL/snapshot | Giữ số/nguồn/chính sách lịch sử và ACL; không tự tính lại C/F, approve/pay/nhận kho hoặc chạy tiếp workflow do đổi plan |

### 7.2 Các lớp kiểm thử

- Unit kiểm tra FIFO, làm tròn nhóm/lũy kế trả, công thức D/S/P và cấn nợ tự động C=min(R,D), F=R−C, hạn giá/trạng thái. Giá trị kỳ vọng tính độc lập; không dùng paid-at-order/manual F-C làm oracle cho policy mới.
- Feature/API kiểm tra quyền, input, loại phiếu, ca, idempotency, transaction rollback và JSON theo OpenAPI.
- Integration database chạy MySQL 9.6.0/InnoDB thật cho cột sinh STORED + UNIQUE, CHECK, FK, DECIMAL, snapshot và đối chiếu ledger.
- Concurrency dùng process/connection riêng với dữ liệu đã commit trước khi chạy, dựng điểm hẹn ở vị trí cần tranh khóa. Đối chiếu kết quả sau khi cả hai transaction kết thúc.
- CRM target cần test Vue component/contract/navigation và browser trên assets Vue thật sau khi chọn công cụ tích hợp; Laravel test kiểm adapter/Policy/domain/API cho đọc và lệnh Admin. PHPUnit/Livewire/Dusk cùng WEB01–WEB12 cũ là baseline, không là bằng chứng Vue. Test browser phải kiểm tổng/lọc sạp, role/scope, deep link, auth/CSRF theo thiết kế, loading/empty/validation/stale/pending và từ chối sai kênh không sinh chứng từ. Đọc [đặc tả mục 0](docs/CRM_LARAVEL_IMPLEMENTATION.md#0-hướng-triển-khai-laravel-và-crm-vue); chưa chọn bộ công cụ Vue/browser và không mở form POS để khớp test cũ.
- Từ B20, Flutter chạy unit/widget tests theo chiều rộng/text scale và integration_test trên Android/iPhone/iPad thật. Có ngắt phản hồi sau commit, xoay/resize, nâng cấp app và mở lại.
- Thông báo CRM/API dùng gateway fake để thử outbox/retry/quyền trong CI, bổ sung NT09 theo kết quả trả/cấn nợ/phải hoàn/thực chi và deep link lịch sử, không tạo queue Admin thường lệ hoặc tự giao dịch từ thông báo. B24 kiểm FCM/APNs thật trên app; state/payload backend theo mục 3.7 và OpenAPI, cần tích hợp/kiểm client; provider accepted không là đã nhận/đọc.
- Nghiệm thu vận hành sau khi có app dùng hai người, mỗi người tại một sạp độc lập qua Flutter, không có luồng chuyển hàng giữa hai sạp; có số cân và số tiền thực đếm; văn phòng đối soát/phê duyệt trên CRM. Lưu build/API revision, dữ liệu kỳ, chứng từ và người xác nhận. Trước B20 chỉ kiểm backend/API cùng CRM văn phòng trên fixture thử, không coi là đã nghiệm thu tác nghiệp bằng app hoặc vận hành thật.

### 7.3 Kiểm thử kỹ thuật bổ sung

1. Transaction nhận hàng hoặc bán thất bại ngay sau khi ghi ledger nhưng trước balance. Sau rollback, mọi bảng trở về trạng thái trước lệnh.
2. Nhập NCC vào sạp đồng thời với preview/chốt bán tại chính sạp đó; không lấy lô sạp khác. PostSale nhìn thấy tập FIFO hợp lệ khi đang giữ khóa.
3. Cùng một request key, người dùng bị giảm quyền trước khi tra lại. Kết quả chỉ trả dữ liệu trong quyền hiện tại.
4. Job giá vốn bị mất lúc tiến trình chết sau commit. Scheduler khôi phục yêu cầu còn chờ và giữ đúng phiên bản.
5. Snapshot nhiều truy vấn giữa lúc Admin nhập NCC hoặc điều chỉnh nhiều dòng tại một sạp. Báo cáo thấy đủ transaction và tổng các sạp trong quyền; không đổi số dư sạp khác. TRANSIT lịch sử nếu có được audit/đối chiếu riêng, không tự xóa số.
6. Từ schema có dữ liệu phần 1 nâng lên phần 2, đơn cũ thiếu thông tin vẫn có trạng thái phù hợp và nợ đầu chỉ ghi một lần.
7. Thiết kế và test hai payout intent tranh số còn phải hoàn/quỹ, hoặc correction/thu nợ/trả đồng thời: khóa nguồn/account/obligation/quỹ theo contract, không vượt nghĩa vụ/âm quỹ/âm nợ hoặc đổi D trước/C/F/D sau đã ghi. Lost response giữ cùng intent/result; chỉ thực giao xác nhận mới là chi, không tự giải phóng pending chưa rõ. Audit và giữ dữ liệu legacy, không autoapprove/pay do plan mới.
8. SQLite được copy khỏi thiết bị thử, log và backup được kiểm tra với dữ liệu mẫu. Dữ liệu khách và nháp nhạy cảm ở dạng mã hóa.
9. Hai lệnh cùng mở kỳ ACTIVE hoặc mở ca OPEN/COUNTING tại một điểm chỉ có một lệnh thành công. Hai ca CLOSED khác kỳ cùng tồn tại được. Ngày kỳ sai, trùng OPENING đã ghi và hai quyết định tài chính hiệu lực cùng nguồn đều bị DB từ chối.
10. Sau lock wait timeout 1205 tại bước giữa, action rollback cả phần đã ghi trước đó. Retry cùng key chỉ ghi một bộ chứng từ. Sau deadlock 1213, toàn bộ lệnh được thực thi lại trong transaction mới.
11. Connection mới và connection được worker dùng lại có đúng SQL mode, timezone, charset/collation và isolation. Báo cáo REPEATABLE READ không làm connection ghi tiếp theo đổi khỏi READ COMMITTED.
12. Migration DDL lỗi giữa chừng được khôi phục hoặc tiếp tục theo hướng dẫn của nhóm migration, backfill chạy lại không nhân đôi dữ liệu và các tổng ledger giữ nguyên.

### 7.4 Lệnh kiểm tra dự kiến khi đã có source

Các suite Unit, Core, CoreConcurrency, Payments và PaymentsConcurrency đã có trong phpunit.xml. Tên Core nhóm nghiệp vụ nền/kho; tất cả dùng schema chung 118 bảng / 29 migration. PHPUnit, browser và các lượt song song có database/account/storage riêng, được guard bằng danh tính kết nối thực. Fixture nâng cấp lịch sử trong tests/Support/Legacy chỉ phục vụ kiểm bảo toàn dữ liệu, không tạo chế độ ứng dụng cũ.

CI/CD tự động tạm dừng ngày04/12/2026; workflow chỉ chạy `workflow_dispatch`, có một job backend và một job browser. Không tính suite rỗng hoặc kiểm tra chưa chạy là đạt. Chạy tuần tự trong backend với cấu hình test biệt lập:

```sh
composer install
php artisan config:clear
php artisan crm:assert-test-database --env=testing
php artisan migrate --env=testing
npm ci
npm run build
php artisan test --testsuite=Unit,Core,Payments
php artisan test --testsuite=CoreConcurrency,PaymentsConcurrency
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
```

Browser dùng database/HTTP server/assets riêng. `bash scripts/browser-test.sh` mặc định chạy toàn bộ Dusk; có thể truyền một group để chọn nghiệp vụ. Khi gọi PHPUnit trực tiếp trên môi trường browser đã chuẩn bị:

```sh
php vendor/bin/phpunit --configuration=phpunit.dusk.xml
```

WEB01–WEB12 đã có từ phạm vi cũ; phân loại phần còn áp dụng sang đọc/quản lý/duyệt/từ chối theo ma trận hiện hành, giữ nghiệp vụ một sạp ở action/API. Ca điều chuyển chỉ là bằng chứng lịch sử; không chạy lại luồng thành công hoặc mở API để đáp ứng suite cũ, thay bằng tiêu chí từ chối mọi lệnh ghi theo phạm vi mới. Kết quả từng lượt phải được ghi cùng source revision, kênh và môi trường thực, không suy từ bằng chứng lịch sử hoặc khôi phục web tác nghiệp để suite cũ đạt.

Các lệnh mobile chỉ bắt đầu từ B20 sau G-CRM và sau khi khóa SDK/dependencies.

```sh
flutter pub get
dart format --output=none --set-exit-if-changed .
flutter analyze
flutter test
flutter test integration_test -d "$TEST_DEVICE_ID"
flutter build apk --release
```

Chạy integration_test từ đợt app với thiết bị trong docs/devices.md và API đã bàn giao. Job macOS được tạo ở B20, chạy analyze/test, build iOS simulator và kiểm tra giao diện iPhone/iPad.

```sh
flutter build ios --simulator
```

Trước pilot app B25, job phát hành có signing hợp lệ tạo Android App Bundle/APK và iOS IPA cho TestFlight theo môi trường đã cấu hình. Cài bản ký trên Android, iPhone và iPad thật để chạy MB06 và kiểm tra push. Các lệnh này là đầu ra cần thiết lập khi có source và signing, chưa được thực thi trong lần lập plan.

```sh
flutter build appbundle --release
flutter build ipa --release
```

## 8. Cách nhận một bước là hoàn tất

Mỗi bước áp dụng các kiểm tra chung sau cho phần thực sự thay đổi, cùng test riêng ở K1 của bước.

| Phần thay đổi | Kiểm tra chung để đánh dấu K2 |
|---|---|
| PHP/backend | Chạy test đúng thư mục của bước, Unit bị ảnh hưởng và `vendor/bin/pint --test` trong backend. Có test quyền, dữ liệu sai, rollback và replay cho lệnh ghi |
| CRM Vue | Build theo lockfile được chọn; test component/contract/navigation và browser thực Vue, đủ/thiếu quyền và deep link. Laravel test adapter/ACL/auth/CSRF/validation/stale/replay và không sinh chứng từ khi bị từ chối. Công cụ/browser runner chờ thiết kế; Livewire test cũ không thay nghiệm thu Vue |
| Flutter, từ B20 | Trong mobile chạy `dart format --output=none --set-exit-if-changed .`, `flutter analyze`, test feature/layout bị ảnh hưởng. Luồng tích hợp phải dùng API thật |
| Migration | Database test sạch và nâng cấp từ dữ liệu bước trước, kiểm tra constraints, schema chỉ core hoặc core + payments theo phạm vi |
| Thay đổi ledger | Lệnh đối chiếu và test concurrency thật, kể cả rollback giữa các bảng và mất phản hồi sau commit |
| Thông báo | CRM kiểm tra outbox/quyền/retry/dedupe bằng gateway fake; B24/B25 kiểm tra native/push thật. Thiếu APNs không chặn cổng CRM |

B12/B19 chạy đầy đủ suite backend phù hợp; B25 chạy cả backend và app theo mục 7.4. Trong các bước khác, mở rộng test khi sửa code dùng chung hoặc có nghi ngờ hồi quy; kết quả bị ảnh hưởng phải được chạy lại sau sửa.

Để nhận một bước hoàn tất, đối chiếu thêm các đầu ra sau.

- Migration, cách phục hồi khi DDL lỗi và backfill chạy lại đã thử trên MySQL thử, dữ liệu nâng cấp có đối chiếu. Chỉ dùng down migration khi đã chứng minh an toàn cho dữ liệu của bước đó.
- Action nghiệp vụ dùng chung ở backend; API kiểm quyền và trạng thái, CRM chỉ gọi action quản lý được phép sau kiểm kênh. Lệnh tại sạp tiếp tục có API cho Flutter và bị chặn trên web kể cả khi người dùng có quyền nghiệp vụ.
- Hợp đồng request/response/lỗi được kiểm chứng trên CRM/API; trong đợt app thêm bằng chứng Flutter xử lý thành công, pending, stale preview và retry.
- Test được gắn đúng mã AC/CN/MB/NT, có test lỗi và đồng thời khi hành vi thay đổi số dư.
- Ledger và balance khớp sau thành công, gửi lặp và rollback.
- Đợt CRM/backend trình diễn trên trình duyệt cho tra cứu/quản lý/phê duyệt và qua action/API cho giao dịch tại sạp, kèm bằng chứng chặn sai kênh. Đợt app trình diễn tác nghiệp trên điện thoại/iPad, thông báo và đối chiếu kết quả với CRM bằng tài khoản của dữ liệu thử.

[docs/acceptance.md](docs/acceptance.md) dùng CHUA_LAM, DA_CO_TEST, KHONG_DAT, CHO_XAC_MINH và DAT. DAT phải có phiên bản source, môi trường và bằng chứng đủ phạm vi. [docs/implementation-progress.md](docs/implementation-progress.md) tách trạng thái code, kiểm tra và hoàn tất để không lẫn phần đã viết với phần đã nghiệm thu. Giữ mã checkbox ổn định khi làm qua nhiều phiên.

## 9. Vận hành và phát hành

| Hạng mục | Bước chuẩn bị | Đầu ra trước pilot |
|---|---|---|
| Cấu hình | B01 | .env.example, cấu hình quyền, lưu secret ngoài repository, DB tách môi trường |
| Worker và scheduler | B01, B11 | Process tự khởi động lại, job quá hạn/failed có cảnh báo, thử hồi phục job giá vốn |
| Thiết bị và phát hành app | B20, B23–B25 | Ma trận Android/iPhone/iPad, OS tối thiểu, CI macOS, signing, bản cài thử và nâng cấp đã kiểm tra |
| Push và hộp thư | B03 backend/CRM; B24–B25 push thật | Firebase/APNs đúng môi trường, quyền thiết bị, outbox có phục hồi, cảnh báo pending quá lâu/lỗi credentials; theo dõi provider accepted tách khỏi read_at |
| Log và giám sát | B02, B12 | Tra theo request_key, document_id, site/shift và phiên bản. Theo dõi thời gian chờ khóa, 409, lỗi transaction và lệch sổ |
| Sao lưu | B12, B19 | Bản backup MySQL nhất quán cho các bảng InnoDB, tệp đính kèm, khóa cần giải mã server và manifest đối chiếu. DDL tạm dừng trong lúc lấy logical backup. Có bản khôi phục đã đọc được chứng từ và ảnh |
| Mục tiêu phục hồi | Trước B12 | Ghi RPO và RTO được vận hành chọn, cấu hình lịch backup và binary log cho PITR nếu cần. Kiểm tra phục hồi tới mốc chọn, đo thời gian restore thực tế |
| Triển khai | B12 | Build theo lockfile, migration kiểm soát, restart worker, healthcheck và smoke test tại hai điểm |
| Chuyển phần tiền trên CRM | B19 | Bản sao đã dry run, tài khoản READY, nguồn tiền, ca mới đúng mode và lịch sử chuyển đổi |
| Hướng dẫn sạp | B12, B19 | Nhãn lô, nhận NCC, trả đúng sản phẩm/kg, preview R/nợ hiện tại/cấn nợ/hoàn dư tự động, tiền phải hoàn khác đã chi, giữ request key khi mất phản hồi; chốt/bàn giao. Hướng dẫn chỉ phát hành sau contract/UI/test target, không dùng F/C thủ công hoặc gate Admin cũ |

Trong local và CI, các bước setup dùng database thử riêng. Mỗi đợt phát hành có bản ứng dụng có thể quay lại tương thích với schema hiện hành. Thay đổi dữ liệu sau ghi sổ thực hiện qua nghiệp vụ sửa sai đã định nghĩa.

## 10. Công việc bắt đầu ngay ở lần code đầu tiên

Giao AI coding [prompt triển khai](PROMPT_AI_CODING_CRM_FLUTTER.md) cùng [kiến trúc Laravel–Vue–Flutter](docs/architecture-laravel-vue-flutter.md) và [đặc tả mục 0](docs/CRM_LARAVEL_IMPLEMENTATION.md#0-hướng-triển-khai-laravel-và-crm-vue). Điểm tiếp theo là hoàn tất checklist ALIGN và bằng chứng backend/contract hiện hành; sau đó chốt phiên bản/UI kit/deploy Vue và mapping B/RW còn áp dụng trước khi dựng frontend. Không tự bắt đầu Vue/Flutter từ việc sửa plan. Không bootstrap lại backend, phục hồi điều chuyển hoặc coi trả/hoàn policy cũ là target đã đạt. G-CRM cũ không cho phép tự bắt đầu app; phải nghiệm thu lại target và phạm vi mới.

Đợt app B20–B25 dùng OpenAPI, fixture và docs/api-handoff.md của CRM. Tạo mobile và CI Android/iOS ở B20. Khi tiếp tục phải đọc bảng tiến độ và source hiện tại; không dựa vào mã bước của plan cũ.

## 11. Tài liệu tham khảo triển khai

- Hợp đồng nghiệp vụ, 149 kịch bản AC/CN/MB/NT và đối chiếu 18 rủi ro nằm trong kế hoạch gốc. [PLAN_CRM_FLUTTER.md](PLAN_CRM_FLUTTER.md)
- Phiên bản Flutter/Dart dùng cho môi trường phải được ghi vào cấu hình SDK của dự án và CI. [Flutter SDK archive](https://docs.flutter.dev/install/archive)
- HTTP và điều hướng app sử dụng các package được chọn, khóa bản tương thích qua pubspec.lock ở B20 sau G-CRM. [http](https://pub.dev/packages/http) · [go_router](https://pub.dev/packages/go_router)
- Logical backup InnoDB dùng consistent snapshot, phối hợp thời điểm DDL và lưu mốc binary log khi cần phục hồi tới thời điểm chọn. [MySQL mysqldump](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html)
