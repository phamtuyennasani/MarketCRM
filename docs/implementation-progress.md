# Tiến độ triển khai CRM trước, app sau

## Chuyển sang quản lý tiền — bốn frame cuối có source — 08/12/2026

**UI-CUTOVER-SOURCE42 — 08/12/2026:** Thêm bốn frame ST-031/041/042/081 theo MCP mới: chuẩn bị, đóng băng và kích hoạt; ST-031/081 cùng main dùng chung Cutover. Router giữ code/site và sidebar ST-031; khởi tạo nợ đầu đúng đợt/sạp trước hoặc sau kích hoạt, không ép khách chưa khởi tạo thành0. Typecheck/build và toàn bộ frontend268/268kiểm tra đạt; audit91/91source,0pending,0nghiệm thu toàn frame. QA native/bốn cặp ảnh còn chờ. [Checklist/giới hạn](evidence/cutover-ui-20261208.md). Không backend/API/DB.

## Kế hoạch và phiếu nhập — hoàn thiện URL danh sách — 08/12/2026

**UI-PURCHASE-CONTEXT41 — 08/12/2026:** Rà mới MCP đủ 7 frame Sáng của nhóm Kế hoạch và phiếu nhập; nguồn không đổi, đã đủ UI/router. Hoàn thiện ST-002 giữ q/site/status/page trong URL, Back/Forward/reload, URL lỗi và đóng xác nhận xóa khi đổi phạm vi. Typecheck/build và 51/51 kiểm tra đạt. Không tăng số màn: 87/91 source, 4 pending, 0 nghiệm thu toàn frame. [Checklist/giới hạn](evidence/purchase-list-context-20261208.md). Không backend/API/DB.


## Tài khoản, bộ trạng thái và Header — source/router — 08/12/2026

Thêm source5frame ST-023/047/038/090/091 theo MCP: form tài khoản chung,6nhóm tổng hợp/15trạng thái UI, Dashboard với search hoặc thông báo mở và mẫu Tạo mới/Giao diện. Header/menu tái sử dụng, không dựng Dashboard mock khác. Password chỉ kiểm constraint rồi xóa input; CSV6nhóm giữ phạm vi và guard snapshot. Typecheck/build,53kiểm tra và7kiểm tra sau guard CSV đạt. Audit87/91source,4pending,0nghiệm thu toàn frame. QA native/5cặp ảnh còn chờ. [Checklist/giới hạn](evidence/system-views-ui-20261208.md). Không backend/API/DB hoặc đổi mật khẩu thật.

## Thông báo CRM — source và router — 08/12/2026

Thêm source11frame ST-034/035/036/037/066–072 theo HTML MCP mới: hộp thư/chi tiết,8tùy chọn push, lượt gửi, kết nối, danh sách/soạn/xem lại/chi tiết thông báo tổng và cấu hình. Nối router/sidebar/header cùng số chưa đọc; đọc không duyệt chứng từ, chưa rõ kết quả giữ cùng request, retry chỉ lỗi cấu hình còn hạn. Typecheck/build,22kiểm tra và11notifications sau guard đạt. Audit82/91source,9pending,0nghiệm thu toàn frame. QA native/11cặp ảnh còn chờ. [Checklist/giới hạn](evidence/notifications-ui-20261208.md). Không backend/API/DB hoặc gửi thông báo thật.

## Báo cáo vận hành — source và router, chờ QA native — 08/12/2026

Thêm source 6 frame ST-048/057/058/059/060/061 theo HTML MCP mới: Tổng quan, Bán hàng, Tồn kho, Giá vốn, Hao hụt và Điều chuyển cũ chỉ đọc. Nối router/sidebar Báo cáo, bộ lọc bán/kho độc lập, mốc giá riêng, truy nguyên lô/chứng từ và CSV toàn kết quả. Typecheck/build và46/46kiểm tra đạt. Audit71/91source,20pending,0nghiệm thu toàn frame. QA native và6cặp ảnh còn chờ vì Computer Use dừng do không xác định được URL Chrome. [Checklist/giới hạn](evidence/operations-ui-20261208.md). Không backend/API/DB.

## Rà lại các màn còn lại trong nhóm Kế hoạch và phiếu nhập — 08/12/2026

MCP hiện có đúng 7 frame Sáng trong nhóm; tải mới cả 7 HTML và đối chiếu SHA256 đều khớp lượt trước. Đã đủ 7 component/router, không có màn mới để cộng thêm hoặc cần dựng lại. Bộ purchase/router 49/49 đạt, typecheck/build đạt. Giữ nghiệm thu toàn frame và ảnh mới mở vì Computer Use dừng do không xác định được URL Chrome; các ảnh trước chỉ là bằng chứng lịch sử. [Checklist và nguồn mới](evidence/purchase-mcp-audit-20261208.md). Không backend/API/DB; giữ WIP ngoài nhóm.

## Báo cáo tài chính — source và router, chờ browser QA — 08/12/2026

Thêm source9frame ST-033/052/053/054/055/056/062/063/089 theo HTML MCP mới, nối router/sidebar Báo cáo và chứng từ. Bộ lọc4mode, Số gốc/Hiệu lực, prefix/null và CSV toàn kết quả có fingerprint/quyền/SHA256; ST-064 xuất đúng activity riêng. Typecheck/build và34kiểm tra đạt. Audit65/91source,26pending,0nghiệm thu toàn frame. Computer Use dừng vì không xác định được URL Chrome; QA native và9cặp ảnh còn chờ. [Checklist/giới hạn](evidence/financial-ui-20261208.md). Không backend/API/DB.

## Lịch sử thực nhận và căn chỉnh phiếu nhập — 08/12/2026

Rà mới MCP đủ7frame Sáng của nhóm, HTML khớp và7UI/router đã có. Hoàn thiện lịch sử thực nhận ST-050 theo code/receipt, nối từ chi tiết và cảnh báo trùng; chỉ xem, giữ lượng/giá/phần chờ tại từng lần nhận. Căn chỉnh bảng ST-049 theo Stitch và lượng nguyên trong chi tiết. Typecheck/build,49kiểm tra và16kiểm tra sau chỉnh cuối đạt; Chrome3cặp nguồn/CRM,10ảnh gồm desktop hẹp/focus/URL sai. [Checklist và giới hạn](evidence/purchase-history-20261208.md). Không cộng frame mới hoặc chứng nhận100%; không backend/API/DB.

## Bàn giao và trách nhiệm theo Stitch MCP — 08/12/2026

Thêm3frame ST-028/064/084 theo Stitch MCP: lịch sử bàn giao, hoạt động trong khoảng và giải quyết trách nhiệm. Nối sidebar/router/chứng từ/mốc dữ liệu; quy trách nhiệm một phần hoặc toàn phần không tăng thực nhận/quỹ/nợ. Lịch và báo cáo giữ cutoff, ngày ca theo metadata, nguồn cũ không cộng đôi. Typecheck/build và37kiểm tra đạt; Chrome3cặp nguồn/CRM,17ảnh gồm kết quả, lịch và desktop hẹp. Audit56/91source,35pending,0nghiệm thu toàn frame. [Checklist và giới hạn](evidence/handoffs-ui-20261208.md). Chưa nối backend/API/DB; ST-056và nhóm báo cáo/xuất CSV làm tiếp.

## Hoàn thiện nhóm Kế hoạch và phiếu nhập — 08/12/2026

Rà mới đủ 7 frame Sáng qua Stitch MCP, nguồn/cache khớp và cả nhóm đã có UI/router. Hoàn thiện ST-003: số đếm và lịch sử cùng phạm vi phiếu/sạp/NCC; bộ lọc/tab lưu URL, Back/Reload giữ đúng, đổi phạm vi đóng review ngay. Typecheck/build và47kiểm tra đạt; Chrome kiểm các màn, nhận bù4kg→đủ, 8ảnh gồm3cặp nguồn/CRM. [Checklist và giới hạn](evidence/purchase-routing-20261208.md). Không cộng màn mới hoặc chứng nhận100%; không backend/API/DB.

## Sổ nợ và Quỹ tiền theo Stitch MCP — 08/12/2026

Thêm 4 frame ST-026/030/079/080 theo Stitch MCP mới: Quỹ tiền, Sổ nợ, form nợ đầu và drawer điều chỉnh; nối router/sidebar/khách/sạp/context. Nợ đầu0đ chỉ ghi một lần, điều chỉnh riêng không đổi quỹ, snapshot/stale/mã trùng và phạm vi được kiểm lại. Link Phiếu thu giữ đúng nguồn/context; loại quỹ đã chốt khỏi tổng hiện tại. Typecheck/build và35kiểm tra đạt; Chrome4cặp nguồn/CRM,16ảnh gồm kết quả/desktop hẹp. Audit53/91source,38pending,0nghiệm thu toàn frame. [Checklist và giới hạn](evidence/debt-funds-ui-20261208.md). Chưa nối backend/API/DB.

## Căn chỉnh nhóm Kế hoạch và phiếu nhập với Stitch — 08/12/2026

Đọc mới đủ 7 frame Sáng qua Stitch MCP, nguồn/cache khớp và 7 UI/router đã có. Chỉnh fixture trang đầu đúng 5 phiếu, 2/2/3/2/2 mặt hàng/NCC; chi tiết PN-0312-01 đúng Su su 60/56 kg, Cà rốt 40/40 kg và tiến độ vốn/bán 1/2 · 2/2. Typecheck/build và 46 kiểm tra đạt; Chrome nhận bù→đủ, link chốt giá đúng mã, lọc/đóng thiếu giữ 96 kg, desktop hẹp và 9 ảnh gồm 2 cặp nguồn/CRM. [Checklist và giới hạn](evidence/purchase-stitch-alignment-20261208.md). Không tăng số màn hoặc chứng nhận 100%, không backend/API/DB.

## Phiếu thu và sửa sai theo Stitch MCP — 08/12/2026

Thêm 6 frame ST-025/039/040/073/074/075 theo MCP mới: phiếu thu/chi, form sửa tiền/khách và ba biến thể xem lại/duyệt; nối router/sidebar/context. Giữ gốc/hiệu lực, snapshot/phiên bản và lý do; nghĩa vụ hoàn chưa thực chi, quỹ gốc đã chốt không sửa. Hai snapshot Cô Ba 3,1/1,3 triệu độc lập. Typecheck/build và 26 kiểm tra đạt; Chrome sáu cặp nguồn/CRM, 19 ảnh gồm lỗi/duyệt/kết quả/desktop 1267 px. Audit 49/91 source, 42 pending, 0 nghiệm thu toàn frame. [Checklist và giới hạn](evidence/receipts-ui-20261208.md). Link đích Sổ nợ/Quỹ còn chờ; không backend/API/DB.

## Hoàn thiện nhóm Kế hoạch và phiếu nhập — 08/12/2026

Đã đọc mới MCP đủ 7 frame Sáng của nhóm Kế hoạch/Phiếu nhập, nguồn khớp và đủ 7 UI/router; không cộng màn mới. Hoàn thiện cách nhập giá Việt Nam trên tạo/Direct/nhận/chi tiết/chốt giá để 12.000 không thành 12đ; giữ chuỗi 4 số lẻ, blank/0, snapshot xem lại. Chrome nhập 2 SP/2 NCC, 20 kg→chi tiết khóa cấu trúc→chốt giá→lịch sử/mở lại đúng 12.000,1234đ. Typecheck/build và 46 kiểm tra đạt;2 cặp nguồn/CRM và ảnh kết quả. [Checklist/ảnh/giới hạn](evidence/purchase-remaining-20261208.md). Chưa chứng nhận100% toàn frame, không backend/API/DB.

## Đơn bán, trả hàng và sửa sai theo Stitch MCP — 08/12/2026

Triển khai5frame ST-014/024/076/077/078 theo HTML mới và router thật: danh sách/KPI/chi tiết FIFO, trả tự động chỉ xem/snapshot nợ, lịch sử chia thủ công, đảo đơn, sửa giá đơn ca kho cũ và đối soát hủy. Guard snapshot/phạm vi/điều kiện nghiệp vụ; bản xem lại cố định, giữ giá gốc và lịch sử, nghĩa vụ hoàn không tự ghi thực chi; thiếu tiền đã thu để trống và chặn duyệt. Sửa shell để query lọc/tab không lấy focus về main. Typecheck/build đạt,14sales/shell và11router đạt; Chrome tìm/lọc/lịch, các form lỗi→review→kết quả, keyboard gõ từng phím/tab mũi tên và desktop1267px;19ảnh gồm5cặp nguồn/CRM. [Checklist, ảnh và giới hạn](evidence/sales-ui-20261208.md). Audit43source/91,48pending,0nghiệm thu toàn frame. Không backend/API/DB/SQL; WIP khác giữ ngoài commit.

## Rà các giao diện còn lại nhóm Kế hoạch và phiếu nhập — 08/12/2026

MCP mới xác nhận đủ7frame Sáng, nguồn khớp và UI/router đã có; không thêm số màn. Sửa tiêu đề panel Đóng thiếu theo headline-md20/26; build/typecheck+44kiểm tra đạt. Chrome kiểm tạo/Direct/chi tiết và nhận bù4kg qua xem lại→đủ100kg, khóa cấu trúc, chốt giá giữ đúng mã. Thêm4ảnh; [checklist và giới hạn](evidence/purchase-group-review-20261208.md). Không chứng nhận100%, không backend/API/DB/SQL; WIP khác giữ nguyên.

## Quản trị theo Stitch MCP — 08/12/2026

Thêm7frame ST-015/016/017/018/021/046/088: danh mục Sạp/NCC/Lý do đúng panel, form tạo/sửa nhân viên và lịch sử đổi sạp, ma trận55quyền/4nhóm và review. Main016/046giống nhau; sidebar/URL/query giữ đúng bản ghi. Guard snapshot/unique/một sạp/mật khẩu, không hard delete hoặc bật READY tay; mở đúng nháp tồn đầu. Chỉ mô phỏng phiên, không tạo tài khoản/quyền thật. Typecheck/build+28kiểm tra đạt,11admin chạy lại; Chrome7cặp ảnh, đổi quyền/đổi sạp/email sai/NCC thiếu phone và desktop1267px. [Bằng chứng/giới hạn](evidence/admin-ui-20261208.md). Audit38source/91,53pending,0nghiệm thu toàn frame. Không backend/API/DB/SQL; WIP khác giữ nguyên.

## Đối chiếu lại nhóm Kế hoạch và phiếu nhập — 08/12/2026

Đọc mới MCP đủ7frame Sáng, SHA256 nội dung khớp nguồn hiện có sau bỏ whitespace cuối; không có màn/route mới còn thiếu trong nhóm. Chỉnh title-md15/20 ở form tạo/nhập trực tiếp và headline-md20/26 ở chi tiết theo token Stitch. Typecheck/build+44kiểm tra đạt; Chrome mở từ danh sách→tạo và chi tiết đúng mã,2cặp ảnh nguồn HTML/CRM sau chỉnh. [Checklist, ảnh và giới hạn](evidence/purchase-recheck-20261208.md). Không nâng nghiệm thu100%, không nối API/backend/DB, giữ WIP khác ngoài commit.

## Tồn đầu và sổ kho theo MCP — 08/12/2026

Thêm6frame ST-032/043/044/051/085/086, cùng component cho hai main nháp giống nhau. Form nhiều lô/SELLABLE-HOLD/giá trống và0/FIFO ước tính, kiểm đếm riêng/khóa lệch/sạp rỗng0kg, post phiên chỉ đọc và sổ theo ngày/mốc. Nối router/sidebar/context; sổ vận hành đối soát fixture Inventory, bootstrap tồn đầu xem theo chứng từ riêng để không cộng lẫn mã lô khác sạp. Lịch sử HOLD/hàng trả/hao hụt giữ đúng loại và nguồn. Build/typecheck+27kiểm tra đạt,6route/render chạy lại sau chỉnh cuối; Chrome hủy dòng/duplicate disabled/lịch/kiểm đếm1250vs1200/sạp rỗng/select bàn phím/rỗng và17ảnh gồm6cặp nguồn/CRM. [Checklist và giới hạn](evidence/opening-ui-20261208.md). Audit31source/91,60pending; desktop hẹp/100%toàn frame còn mở. Không backend/API/DB/SQL, giữ WIP khác.

## Kiểm lại phần còn thiếu nhóm Kế hoạch và phiếu nhập — 08/12/2026

MCP hiện đủ7frame Sáng và7router đã có source; cả7HTML tải lại khớp bản lưu, không có màn mới để thêm. Hoàn thiện nhãn Đã nhận đủ, card nháp/chờ nhận/rỗng và lỗi giá vốn focus đúng ô theo ID dòng. Build/typecheck+44kiểm tra đạt. Chrome sửa phiếu chờ nhận, giá−1 bị chặn/0đ hợp lệ, xem lại chưa báo thành công, nhận nốt4kg→đủ100kg và khóa cấu trúc; danh sách/KPI cập nhật đúng. Thêm5ảnh; [checklist và bằng chứng](evidence/purchase-final-20261208.md), liên kết7cặp Stitch/CRM trước. Không nâng số màn đã làm hoặc nghiệm thu100%, không backend/API/DB/SQL; WIP tồn đầu/sản phẩm/Inertia giữ nguyên.

## Tồn kho và điều chỉnh tồn theo MCP — 08/12/2026

Thêm ST-008/012/013/065 từ4nguồn MCP: tổng quan3KPI/bảng7cột/FIFO, form phân bổ7:5, lịch sử6:6 giữ chứng từ gốc và14nhóm biến động. Router/sidebar/query chọn đúng lô/phiếu, tìm kiếm/filter/rỗng/phân trang; snapshot/phân bổ/tồn không âm/lý do/căn cứ/ngăn lặp trong phiên minh họa. Dùng17lô thực thay14cứng không khớp mẫu; tổng1.797,5kg, SELLABLE1.760/HOLD37,5. Build/typecheck+24kiểm tra đạt,13inventory chạy lại sau chỉnh CSS/template cuối. Chrome giảm22,5→18 rồi bù18→22,5 có căn cứ/reference, lọc/rỗng/khóa sạp kiểm kê/1280;13ảnh gồm4cặp nguồn/CRM. [Chi tiết/giới hạn](evidence/inventory-ui-20261208.md). Audit25source/91,66pending; chưa chốt100%, không backend/API/DB/SQL, giữ WIP khác.

## Đối soát quỹ và phiếu nộp theo MCP — 08/12/2026

Triển khai ST-007/027/029/082/083 theo5nguồn MCP Sáng: KPI/tra cứu/queue, kiểm quỹ chỉ đọc mệnh giá và duyệt/trả/hủy, nhận tiền đúng người nhận với xác minh phần chưa giao, hủy phiếu giữ chứng từ. ST-029/082 main giống nhau dùng chung component; nối5router và sidebar đúng mục. Source mẫu chênh nhau thì lấy chi tiết mệnh giá đúng8,6/8,65triệu và pending tính từ state. Build/typecheck+25kiểm tra đạt; Chrome lọc/rỗng/trả đếm lại/nhận thiếu/readonly/hủy/1280,16ảnh gồm5cặp Stitch HTML/CRM. [Bằng chứng và giới hạn](evidence/cash-ui-20261208.md). Audit21source/91,70chờ; không nâng nghiệm thu100%, ST-014/026 còn chờ. Không backend/API/DB/SQL, giữ WIP khác.

## Bổ sung các nhánh nhóm Kế hoạch và phiếu nhập — 08/12/2026

Đọc MCP và tải lại7nguồn Sáng, đều trùng bản lưu: nhóm đã đủ7component/route. Kiểm trực tiếp thêm/sửa/xóa sản phẩm nháp, phát hành, nhập trực tiếp25,5kg giữ hai giá trống/khóa cấu trúc, chốt hai dòng riêng. Bổ sung dialog xem lại giá theo từng sản phẩm/NCC/phiếu/sạp; lưu chính giá đã xem, hủy context khi đổi phiếu hoặc bộ lọc. Build/typecheck+31kiểm tra phiếu nhập đạt, thêm4ảnh và manifest. [Checklist/ảnh/giới hạn](evidence/purchase-followup-20261208.md). Không nâng nghiệm thu100%, không API/backend/DB/SQL; giữ WIP khác.

## Khách sỉ và hồ sơ khách hàng theo MCP — 08/12/2026

Thêm ST-006 danh sách/KPI/bảng nợ từng sạp và ST-019 form hồ sơ/cảnh báo trùng số/sổ nợ chỉ đọc, bám hai layout Stitch mới. Router chọn đúng khách/sạp, sidebar active; tạo/sửa metadata trong phiên, không thu nợ/sửa hạn mức/ghi công nợ. Fixture18khách đối soát đúng48,65triệu; null khác0; trùng SĐT có chọn hồ sơ cũ hoặc xác nhận khác người, version guard giữ dữ liệu. Build/typecheck+23kiểm tra đạt;12customer chạy lại sau chỉnh cuối. Browser tìm không dấu/lọc sạp/link/required/duplicate/tạo/sửa/Hủy;2cặp ảnh và1280px. [Checklist/ảnh/giới hạn](evidence/customers-ui-20261208.md). Audit16source/91,75pending; nghiệm thu toàn frame vẫn mở. Không backend/API/DB/SQL, giữ WIP khác.

## Hoàn thiện nhóm Kế hoạch và phiếu nhập — 08/12/2026

Đã đối chiếu MCP lại ST-002/003/009/010/011/049/050, đủ giao diện và router trong nhóm, có bảy cặp ảnh nguồn HTML Stitch/CRM. Browser kiểm required, nhận một phần tới kết quả, chặn trùng mã, đóng thiếu giữ dự kiến/thực nhận, desktop1280/rộng. Chỉnh tỷ lệ panel2:1, bảng nhận căn phải và chia cột, tiêu đề; kết quả chỉ theo review/phiếu hiện tại; toast trên native dialog và phát sau điều hướng. Build/typecheck đạt,64 kiểm tra cũ +1 regression mới đạt qua hai lượt. [Checklist/ảnh/giới hạn](evidence/purchase-complete-20261208.md). Chưa nâng nghiệm thu toàn frame lên100%; không backend/API/DB/SQL, giữ WIP khác.

## Nhóm sản phẩm theo MCP mới — 08/12/2026

ST-005 danh sách/KPI, ST-020 form chi tiết, ST-092 modal thêm theo frame mới; native dialog/ảnh/các trường đúng source, Inter/full width, select search, code/name/category/kgreadonly/status, local image MIME/header/decode/dims/size. Bốn ảnh SHA trùng asset nên tái dùng nguyên byte. Mock create/update/archive/version, không hard delete hoặc thêm giá lô. Catalog dùng chung với selector phiếu nhập, inactive không thêm mới, giữ snapshot đã nhận. Route /products, /products/details/:id?, /products/create; headerquickcreate mở modal thật. Build/typecheck +62test đạt, audit14source/91 (77pending); browser/ảnh/fullframe còn chờ. [Nguồn/giới hạn](design/products-20261208.md). Không backend/API/DB/SQL, giữ WIP khác.

## Browser QA nhóm kỳ vận hành — 08/12/2026

Chrome mới truy cập được, đã kiểm mock tạo/kích hoạt/hủy/bỏ qua/đóng, lỗi ngày và lý do, searchable dropdown Down/Enter, readonly ca; desktop1280/rộng,3cặp ảnh nguồn HTML Stitch/CRM. Sau QA sửa nhãn đã đóng/readonly/date/breadcrumb; build/typecheck mới và17router/render rồi6period-render đạt. [Bằng chứng/mốc ảnh/giới hạn](evidence/business-periods-ui-20261208.md). Lượt chụp lại batch cuối lỗi công cụ/reset runtime, giữ ảnh thực đã xem, không tuyên bố100%. Không API/DB/SQL, WIP khác giữ nguyên.

## Nhóm Kỳ vận hành và kiểm kê lại MCP — 08/12/2026

ST-004/ST-087 cùng bố cục danh sách/form nháp/participant dùng một component; ST-045 bốn card xác nhận theo source mới. Ngày ca lấy ngày bắt đầu; ngày kết thúc+1, mã/ngày trùng guard; kích hoạt chuyển kỳ trước Closing, hủy chỉ nháp, skip cần lý do/chưa mở ca, đóng kỳ khóa khi còn ca chưa hoàn tất. Không mở/chốt ca thay sạp. Router giữ kỳ/sạp; xem ca chỉ đọc; Inter/full width, library dates và searchable select. Build/typecheck +52test đạt; browser/cặp ảnh còn chờ. [Nguồn/giới hạn](design/business-periods-20261208.md).

Audit trực tiếp244screen MCP:91CRM Sáng/89Tối, login ST-022 đã vắng khỏi catalog và modal sản phẩm mới được thêm ST-092. Source11route/91, pending80, nghiệm thu toàn frame0. [Danh sách có trạng thái](../DANH_SACH_CRM_HIEN_TAI.md); script kiểm component thật, không chỉ đếm meta.ready. Không API/DB, không backup SQL; WIP khác giữ nguyên.

## Bổ sung Chờ chốt giá trong nhóm phiếu nhập — 08/12/2026

Source đã push main e9eada0. QA mới chưa lấy được ảnh: Chrome minimized, gọi launch_app rồi getApp vẫn minimized; browser connector chưa khả dụng trong chat. Đây là giới hạn kiểm chứng trình duyệt, không phải dấu nghiệm thu; source/checklist vẫn tách riêng.

ST-003 theo HTML MCP mới, gom sản phẩm đã nhận từ phiếu để nhập/chốt hai giá hàng loạt; hai tab/bộ lọc/table/history theo nguồn, Inter/full width. Có select tìm kiếm/portal, checkbox dòng, dialog/toast/focus, batch atomic/snapshot/replay, giữ số lượng/sản phẩm/NCC. Nối `/lot-costs` từ sidebar và chi tiết qua querycode; danh sách/chi tiết phản ánh cờ chốt theo dòng. Build/typecheck +40test đạt; source5frame còn lại đọc mới SHA trùng. Browser/cặp ảnh chưa đủ để chốt100%. [Phạm vi](design/purchase-pricing-20261208.md). Không API/DB, không backup SQL, giữ WIP ngoài phạm vi.

## Nhóm Kế hoạch & Phiếu nhập — 08/12/2026

KH giao làm các màn còn lại trong nhóm; đọc lại5frame MCP ST-009/010/011/049/050, lưu nguồn. Form chung bố cục mới3trường/NCC trước sản phẩm/giá tùy chọn/tổng và xem lại; chi tiết4KPI/bảng5cột/lịch sử/panel đóng thiếu, giá Xem–Sửa–Lưu/Hủy. Thêm Direct chống trùng/khóa sạp fixture, nhận theo kế hoạch/SELLABLE-HOLD/giải trình thừa và trang xem lại-kết quả có context router. Snapshot/stale/duplicate/replay kiểm trong state phiên; không hiện thành công trước xác nhận, không cộng đôi, code thiếu không tự mở phiếu khác. [Đặc tả + nguồn + giới hạn](design/purchase-group-20261208.md).

Build/typecheck +35test đạt, chạy lại10router/render/fallback sau lazy load; entry471,93kB. Browser đã thấy/chụp ST-009 (form3trường/bảng NCC–sản phẩm/giá/tổng/CTA); chuyển sang nguồn hai lần bị Computer Use báo thao tác đồng thời trong Chrome. Chưa chốt cặp ảnh5màn hoặc100%frame. Không gọi API/backend/DB, không thêm writer Office; mã/lịch sử DEMO chỉ minh họa, refresh reset. Không backup SQL vì DB nguồn không đổi. WIP khác giữ nguyên.

## Làm lại ST-002 theo frame Stitch mới — 08/12/2026

Đọc lại get_screen/download_file của node15445459965038870615 và lưu HTML nguồn. Dựng lại giao diện bằng CSS scoped riêng: KPI trắng phẳng/số18, bảy cột NCC theo mặt hàng, Dự kiến/Nhận và cước hai dòng có n/N, badge theo nguồn, năm phiếu/trang và nút số. Nút Nháp mở đúng chi tiết có xác nhận phát hành mock, không tạo phiếu mới; giữ xóa Nháp/Chờ nhận bằng icon xác nhận và khóa cấu trúc ở các trạng thái đã nhận. Cước dựa cờ dòng, tách khỏi hai giá. Fixture giữ14phiếu/KPI2-4-7-1 và lượng cũ; không giả dữ liệu3dòng là2/2. [Đặc tả/nguồn và khác biệt](design/stitch-ST-002-refresh-20261208.md).

Build/typecheck và26test liên quan đạt. Browser đã thấy danh sách mới/KPI/phân trang số và mở bộ lọc trạng thái; lưu ảnh CRM trước chỉnh khoảng cách. Lệnh nhập lọc/chuyển tab nguồn bị Chrome báo thao tác người dùng, chưa chốt tương tác/cặp ảnh. KH yêu cầu tăng khoảng cách cột số lượng–cước: padding24/20px và nới cước16%, áp dụng cả header/body; ảnh hiện có chưa chứng nhận chỉnh này. Chỉ state phiên/frontend, không gọi backend/API/database nên không backup SQL. WIP ngoài phạm vi giữ nguyên.

## Tạo/chi tiết phiếu, chín cột và năm trạng thái — 08/12/2026

Đọc lại ST-009/ST-010 trực tiếp Stitch MCP và lưu HTML nguyên bản. Triển khai route tạo phiếu thật, form nhiều sản phẩm/NCC theo dòng, lịch thư viện, lượng/ghi chú, tổng, lưu nháp và xem lại phát hành vào state phiên. Chi tiết có tiến độ, ngày giao, bảng sáu cột và form Đóng thiếu theo KH mới nhất. Danh sách tách Mã/Ngày giao và Dự kiến/Thực nhận, status/cước căn giữa, select arrow phải. Năm trạng thái được lọc riêng, chỉ Nháp/Chờ sạp nhận được xóa/sửa cấu trúc; Direct/Đã đủ/Nhận thiếu khóa cấu trúc. Đóng thiếu mock không đổi lượng/giá/cước và không chạy lần hai; giá nháp giữ khi đóng thiếu. [Đặc tả](design/purchase-ui-20261208.md).

Build/typecheck + 24 test dữ liệu/guard/router/render đạt. Chưa gọi API/backend, không thay DB nên không backup SQL. Browser và ảnh đối chiếu cập nhật sau lượt kiểm thực tế; không chuyển tick lịch sử sang nghiệm thu vòng mới. Các WIP ngoài phạm vi giữ nguyên.

## Thao tác phiếu nhập theo trạng thái nhận hàng — 07/12/2026

KH chốt tiếp: bỏ Sửa/Phát hành/Đóng thiếu khỏi danh sách. Phiếu chưa nhận có Xem chi tiết/Xóa phiếu (xác nhận), đã nhận chỉ Xem chi tiết. Chi tiết chưa nhận có Thêm/Sửa/Xóa sản phẩm, chọn sản phẩm/NCC bằng select tìm kiếm, lượng kg3lẻ và ghi chú; giữ bảng sáu cột, thao tác dòng đặt trong ô sản phẩm. Đã nhận, gồm nhận thiếu, khóa cấu trúc/số lượng/NCC/ghi chú và chỉ cho cập nhật giá vốn/giá bán. Giá ban đầu trống, có thể để trống hoặc nhập0, tối đa4lẻ, lưu chuỗi không qua float. Lưu giá không đổi cờ chốt cước. [Ma trận/giới hạn](design/ST-010-purchase-details-ui.md).

Thêm state bộ nhớ dùng chung cho danh sách/chi tiết; thao tác thành công cập nhật số dòng/tổng/KPI, xóa phiếu cap lại trang. Các reducer bất biến kiểm trạng thái ngay trước lệnh, chặn cả xóa/sửa khi nhận một phần và cập nhật giá khi chưa nhận, kiểm toàn bộ giá trước khi đổi state. Form lỗi dùng toast đơn/focus/viền/aria, không bubble native. Chỉ mô phỏng UI, reload khôi phục fixture; không API/network writer, không sửa backend/schema/database và không backup SQL. Các WIP khác giữ nguyên.

Build/typecheck và 22 test (14 dữ liệu/guard, 8 routing/dev HTML/render) đạt ở checkpoint. Test xác nhận thêm/sửa/xóa chưa nhận, khóa phiếu đã/nhận một phần, giá0/null/4lẻ/âm/exponent, không đổi các trường ngoài giá, không cập nhật dở khi lỗi/stale và render đúng control theo hai trạng thái. Đã kiểm tra trực tiếp Chrome: danh sách chỉ có nút xóa ở phiếu chưa nhận; mở chi tiết chưa nhận thấy Thêm/Sửa/Xóa và mở được form thêm; mở phiếu đã nhận thấy sáu ô giá, không có thao tác cấu trúc và nút Lưu giá đang khóa khi chưa đổi dữ liệu. [Ảnh phiếu đã nhận](evidence/assets/purchase-receipt-actions-20261207/received-detail.jpg). Đây là kiểm tra hiển thị/mở form; các lệnh lưu/xóa được kiểm bằng test, chưa nghiệm thu thao tác toàn màn/cặp ảnh Stitch–CRM toàn ST-002/ST-010.

## Bỏ bung Dòng hàng, mở chi tiết sáu cột và hai trạng thái — 07/12/2026

KH yêu cầu bỏ nút Dòng hàng ở bảng chính. Đã gỡ nút/state/bảng con/CSS tương ứng; giữ đúng bảy cột và hai badge chốt cước. Mọi phiếu, gồm nháp, có link Xem chi tiết thật đến `/purchase-plans/details/:code`; giữ lệnh sửa/đóng thiếu hiện có theo phạm vi cũ. Trang PurchaseDetails mới đọc đúng phiếu, hiển thị sáu cột **Tên sản phẩm — Số lượng nhập — Nhà cung cấp — Giá nhập — Giá bán — Ghi chú**. Giá nhập/bán để trống, null khác0; không suy từ hai cột cước. Có thông tin sạp/tham chiếu, tổng lượng, link về danh sách và trạng thái code thiếu/không tìm thấy. Số lượng trên phiếu mới tạo dùng dự kiến, phiếu đã nhận dùng thực nhận, caption phân biệt rõ. [Đặc tả](design/ST-010-purchase-details-ui.md).

KH chốt tiếp Trạng thái chỉ gồm **Mới tạo / Đã nhận hàng**. Áp dụng cả badge ở danh sách/chi tiết và bộ lọc, không còn bốn nhãn cũ trong control này. Fixture chưa nhận là Mới tạo; đã nhận dương, kể cả nhận thiếu, là Đã nhận hàng. Giữ lượng thiếu và các KPI độc lập, không đổi cước hoặc dữ liệu tồn. Trang chi tiết chỉ đọc UI; form tạo nhiều NCC/nhập giá/ghi chú/chốt/đóng thiếu chưa nối backend hoặc chứng nhận hoàn tất.

Build/typecheck và 16 test dữ liệu/routing đạt, gồm đúng code, giữ nhà cung cấp từng dòng, giá null, số lượng theo loại phiếu, hai trạng thái/lọc và Back/Forward. Chưa có đủ ảnh đối chiếu/browser toàn ST-010. Không truy cập/thay đổi backend/API/database, không backup SQL; các WIP khác giữ nguyên.

## ST-002 — bảng bảy cột, nhiều nhà cung cấp và KPI gọn — 07/12/2026

KH chỉnh tiếp sau bản KPI nổi bật: giảm hai lần về số24px/icon26px/min-height116px, giữ các màu trạng thái. Bản34px đã được quan sát Chrome và có ảnh trước đó; không dùng ảnh đó chứng nhận kích thước cuối. Lượt quan sát bản gọn bị người dùng nhấn Escape.

Yêu cầu mới: phiếu có nhiều sản phẩm từ nhiều NCC. Refactor fixture thành dòng sản phẩm/NCC/gram dự kiến/thực nhận, tổng hợp từ dòng; không giữ một NCC đại diện trên đầu phiếu. Sau đó KH chốt bảng chính chỉ gồm **Mã phiếu & Lần giao — Sạp nhận — Dự kiến/Thực nhận — Trạng thái — Chốt cước bán — Chốt cước vốn — Thao tác**. Hai cột cước là badge Đã chốt/Chưa chốt theo câu trả lời KH, độc lập với tồn kho; không tự đổi nghĩa thành giá bán/vốn. Nút Dòng hàng nằm trong Thao tác, mở bảng con sản phẩm/NCC/số lượng. Tìm kiếm tra cả các dòng bị thu gọn; KPI dựa toàn kết quả lọc, số thiếu không bù giữa các sản phẩm. [Quy tắc/thiết kế cập nhật](design/ST-002-multi-supplier.md).

Build/typecheck và 6 test ST-002 đạt (bộ KPI14phiếu giữ nguyên, tìm không dấu/NCC/SKU, lọc, nhiều NCC, bảo toàn tổng, thiếu theo dòng, hai trạng thái cước). Chưa triển khai form tạo nhiều NCC hoặc gọi writer native, chưa nghiệm thu toàn ST-002; backend/API/database không đổi, không backup SQL. Các WIP khác giữ nguyên. Chỉ tick tiến độ source, không chuyển tick lịch sử sang nghiệm thu vòng mới.

## Làm nổi bật bốn KPI ST-002 — 07/12/2026

Theo ảnh/yêu cầu KH, bốn KPI cũ thiếu phân cấp do số nhỏ và nhẹ gần giống mô tả. Giữ bốn cột giãn theo desktop, Inter, nhãn và số liệu theo bộ lọc; đổi riêng hình thức: số34px/700 và đơn vị13px/500 cùng baseline, header13px/600 với icon36px nền nhẹ, viền trên3px màu trạng thái, caption12px và nhấn lượng kg. Nháp xanh xám, Chờ nhận hổ phách, Xác nhận xanh lá, Nhận thiếu đỏ trên nền ấm nhạt; shadow xanh rất nhẹ. Dùng Material Symbols đang có, không thêm dependency, ảnh hoặc font khác. Card là thông tin, không giả tương tác click/hover.

Đây là thay đổi hình thức KH yêu cầu sau khi xem bản dựng; snapshot HTML Stitch gốc được giữ nguyên để truy vết. Typecheck/build đạt, không đổi aggregation/fixture/router/backend/API/database và không backup SQL. Chưa dùng thay đổi source này để tick nghiệm thu toàn ST-002; browser/cặp ảnh đối chiếu cuối vẫn theo checklist.

## Router frontend và URL không có tiền tố — 07/12/2026

Theo KH chốt tiếp, thay điều hướng hash/placeholder dialog của checkpoint trước bằng Vue Router4.6.5 (pin lockfile), riêng entry UI-only. URL gốc `/dashboard`, `/purchase-plans`, `/products`… không `/crm` và không `#ST-xxx`. [Danh mục 90 route](crm-frontend-routes.md) gắn tên ST ổn định; hiện chỉ ST-001/ST-002 có giao diện source đang review, các route khác có trang đang hoàn thiện, không giả đã triển khai.

Sidebar mở sẵn Tổng quan/Kho & Nhập hàng; Dashboard/logo, Kế hoạch & Phiếu nhập và toàn bộ menu dùng RouterLink. Header tìm chức năng bằng chuột/phím, tạo mới, thông báo và tài khoản dùng router; active/breadcrumb/title/focus theo route. Các link báo cáo/tồn/chốt ca/hàng đợi trên Dashboard và CTA ST-002 đều có route đích. Chi tiết/sửa nháp/đóng thiếu giữ code/action trong params/query; route chi tiết giữ active mục cha. Giữ hành động tại chỗ như lọc, xuất CSV, cuộn đến hàng đợi ở trang hiện tại.

Vite dev/preview có fallback URL HTML mở trực tiếp hoặc reload vào entry frontend; assets/module/API không bị đổi sang trang. Entry cũ chuyển về URL mới, có 404 frontend. Backend/Inertia/API/database không truy cập/thay đổi, không backup SQL; các WIP khác giữ nguyên. Chưa cấu hình hosting production hoặc chứng nhận các route tương lai là UI hoàn tất.

Typecheck/build và 33 test node đạt: 25ca dữ liệu trước đó, 7ca router/dev HTTP (tính cả nhóm cha), 1ca preview bản build. Kiểm 90 route không trùng/tên đúng, Dashboard/ST-002 ready, context code/action, Back/Forward, entry cũ/404; dev/preview trả HTML khi mở URL trực tiếp và tải được module/bundle. Preview test phát hiện base asset sai khi command serve, đã sửa nhận isPreview và kiểm lại đạt. Server đang chạy18032 cũng trả200 và đúng entry cho `/dashboard`, `/purchase-plans`. Browser trực quan cuối vẫn chờ do các lần trước Computer Use chặn URL Windows.

## Nối ST-002 vào sidebar dễ bấm — 07/12/2026

Nhóm Kho & Nhập hàng mở sẵn cùng Tổng quan để mục **Kế hoạch & Phiếu nhập** hiển thị ngay. Sidebar nhận cấu hình `initiallyExpanded` theo nhóm, không gắn mã màn hình vào component dùng chung. Click ST-002 cập nhật screen ngay trong handler, rồi đồng bộ hash, breadcrumb và aria-current; không đợi hashchange để render. Handler hashchange chỉ xử lý khi route thật sự khác, giữ Back/Forward và mở trực tiếp `crm.html#ST-002`. Nhóm đang active tự mở như trước.

Typecheck/build đạt; chưa xác nhận lại browser do các lượt trước công cụ chặn URL Windows. Source UI-only, không thay backend/API/database, không backup SQL; chưa tick nghiệm thu toàn ST-002.

## Vòng UI mới ST-002 — source giao diện trước — 07/12/2026

Theo yêu cầu tiếp tục màn sau Dashboard, dựng `ui/screens/PurchasePlans.vue` và fixture riêng, chưa gọi backend. Đọc trực tiếp Stitch MCP node `node_15445459965038870615` hiện 1440×1024, lưu [HTML nguồn](design/stitch-source/ST-002.html). Đây là revision thiết kế mới với shell sidebar240/header72/Inter, khác hồ sơ QA1280/sidebar256/font cũ; không dùng bằng chứng cũ nghiệm thu vòng mới.

Giữ H1, mô tả, hai CTA, bốn KPI và bảng chung sáu cột/bốn dòng mỗi trang. Fixture14phiếu cho đúng 2nháp, 4chờ/530kg, 7xác nhận (5sạp +2trực tiếp), 1thiếu/4kg và bốn dòng mẫu đầu. Các KPI dùng toàn kết quả lọc, không riêng trang; tìm mã/lần giao/NCC có bỏ dấu, select Sạp/trạng thái có tìm kiếm, phân trang reset khi lọc, rỗng có xóa lọc. Số cân lưu gram nguyên, hiển thị3lẻ; Inter cả chữ và số theo KH. Cột giãn theo desktop và cuộn bảng cục bộ khi cần.

App mới thực sự chuyển ST-001/ST-002, breadcrumb/active sidebar và hash/back/forward cập nhật. Nút tạo/sửa/phát hành/chi tiết/đóng thiếu trỏ thông báo màn đích ST-009/010/011 đang hoàn thiện; không giả giao dịch hoặc chứng nhận các workflow đó. Không thêm CSV ngoài frame mới.

Typecheck/build và 25 test node đạt ở checkpoint (3ca ST-002 +22 Dashboard), kiểm KPI/fixture, tìm không dấu, lọc kết hợp và tổng trên toàn kết quả. Chuẩn bị HTML tham chiếu từ MCP ở server local để chụp đối chiếu; browser và cặp ảnh mới chưa xác nhận, giữ ST-002 vòng mới chưa nghiệm thu. Backend/API/database không truy cập/thay đổi, không backup SQL. Giữ các WIP khác nguyên trạng.

## Cấu phần thực thu theo từng sạp — 07/12/2026

Theo KH, tách box Thực thu thành component CashComposition có **Tổng hợp / Theo sạp**. Tổng hợp giữ thanh tỷ trọng và hai khoản thu; Theo sạp hiển thị bảng thu bán/thu nợ/tổng thực thu/chi hoàn, sáu sạp fixture và tổng cộng. Cả hai dùng chung khoảng ngày ca inclusive và bộ lọc Sạp trên Dashboard. Tổng thực thu = thu bán + thu nợ, chi hoàn riêng, không trừ vào tổng; nhãn vẫn phân biệt tổng thu với số dư quỹ. Bỏ diễn giải hồ sơ hoàn tĩnh khỏi footer vì không còn đúng cho mọi khoảng/sạp.

Cộng các ngày đúng phạm vi từ fixture 03–04/12; ngày/sạp thiếu dữ liệu hoặc thiếu một phần khoảng thì báo chưa có dữ liệu đầy đủ, không hiển thị tổng thiếu như tổng hoàn chỉnh. Sạp có số 0 vẫn là dữ liệu hợp lệ, không chia 0 khi vẽ tỷ trọng. CashView và DebtView độc lập; chỉ cần một box chọn Theo sạp thì hai box xếp hàng full width riêng, không kéo giãn box cạnh bên. Hai box cùng Tổng hợp trở lại hai cột căn đầu.

`ui:check` (vue-tsc + Vite) và **22 test node** đạt: thêm 4 test thực thu (tổng/bảng, nhiều ngày và một sạp, số 0, thiếu ngày/sạp); giữ 18 test dư nợ/chốt ca/doanh thu. Chưa thực hiện lại Chrome sau các lượt người dùng nhấn Escape; chưa có cặp ảnh đối chiếu mới, ST-001 vẫn chưa nghiệm thu toàn màn. Chỉ fixture/UI, không truy cập hoặc thay đổi backend/API/database; không backup SQL.

## Giữ box Thực thu gọn khi mở bảng từng sạp — 07/12/2026

Theo ảnh KH, grid `items-stretch` làm box Thực thu cao bằng bảng dư nợ, còn `justify-between` đẩy header/thanh/ghi chú ra xa nhau. Đổi hàng này thành căn đầu, bỏ space-between ở box Thực thu. Chế độ dư nợ được đưa lên Dashboard bằng v-model: Tổng hợp giữ hai box cạnh nhau, Theo sạp cho hai box chiếm hàng full width riêng; bảng sáu sạp có đủ bề rộng và không ép box Thực thu tăng chiều cao. Các phần trong Thực thu vẫn cách nhau theo gap của thiết kế, không thêm dữ liệu hoặc thay phạm vi tính.

`ui:check` (vue-tsc + Vite) đạt. Thay đổi bố cục/control thuần frontend, không thay aggregation đã kiểm ở 18 test checkpoint trước; không thêm test lặp lại CSS. Chưa điều khiển lại Chrome sau các lần người dùng nhấn Escape, chưa có ảnh mới xác nhận bố cục này. Checklist chỉ ghi tiến độ source, ST-001 vẫn chưa nghiệm thu toàn màn. Backend/API/database không đổi, không backup SQL.

## Biến động dư nợ theo ngày và từng sạp — 07/12/2026

Theo hai yêu cầu KH tiếp theo, box **Biến động dư nợ ngày dd/MM/yyyy** dùng ngày ca đang xem (ngày cuối nếu chọn khoảng), ghi rõ đối soát đầu ca đến cuối ca. Fixture riêng 03/12 và 04/12 có số dư liên tục từng sạp; không lấy chỉ tiêu nhiều ngày hoặc ngày gần nhất thay thế khi thiếu dữ liệu. Số dư đầu ca + nợ mới − thu nợ − cấn trả = số dư cuối ca. Bán gốc/trả hàng/doanh thu ròng và nợ phát sinh ghi cùng phạm vi ngày/sạp.

Thêm **Tổng hợp / Theo sạp** trong box. Tổng hợp giữ năm ô đối soát; Theo sạp có sáu hàng fixture, cột đầu ca/nợ mới/thu nợ/cấn trả/cuối ca và tổng cộng. Chọn một sạp trên bộ lọc Dashboard giới hạn cả bảng lẫn tổng hợp; số 0 khác với chưa có dữ liệu. Table giãn theo khối, cuộn ngang cục bộ khi thiếu bề rộng, Inter và màu theo các chỉ tiêu cũ.

`ui:check` (vue-tsc + Vite) và **18 test node** đạt: 9 doanh thu, 4 chốt ca, 5 dư nợ. Test đối chiếu từng cột của bảng bằng tổng hợp, liên tục dư nợ từng sạp qua hai ngày, rào ngày/sạp và số 0/thiếu dữ liệu. Browser đã đọc nhãn tiến độ chốt ca ngày 04/12 và 40% ở checkpoint trước; thao tác tiếp bị người dùng nhấn Escape. Không thực hiện lại điều khiển Chrome ở lượt này; tương tác/ảnh đối chiếu mới của box dư nợ vẫn chờ, không tick toàn ST-001. Backend/API/database không truy cập hoặc thay đổi, không backup SQL. Giữ nguyên WIP Warehouse/Finance/Reports/System ngoài phạm vi.

## Ngày đang xem, chú giải và chân KPI — 07/12/2026

Box đổi thành **Tiến độ chốt ca ngày dd/MM/yyyy**, lấy snapshot đúng ngày ca và sạp của bộ lọc. Chọn khoảng nhiều ngày dùng ngày cuối, caption ghi rõ; không cộng dồn tiến độ nhiều ngày. Cả số đã chốt/mẫu số/tỷ lệ/thanh/nhóm tên và badge còn lại được tính từ cùng nguồn. Sạp nghỉ ca không vào mẫu số; nếu toàn bộ nghỉ thì không tính tỷ lệ. Ngày/sạp thiếu dữ liệu báo chưa có dữ liệu, không tái dùng snapshot ngày trước. Fixture riêng có 03/12 và 04/12 để review, không đại diện trạng thái vận hành thật.

Chú giải biểu đồ là button ẩn/hiện từng line, có aria-pressed/focus bàn phím; mục ẩn mờ và gạch chữ, trục tự co theo các line còn hiện. Ẩn tổng không thay số tổng hệ thống; lựa chọn giữ qua Tuần/Tháng/Quý. Cả bốn footer KPI dùng padding trên/dưới 12px và bỏ padding đáy trùng trên card.

`npm run ui:check` (vue-tsc + Vite) và 13 test node đạt: 9 aggregation doanh thu + 4 chọn ngày/sạp, loại nghỉ ca, thiếu dữ liệu. Chrome đã quan sát ẩn Tổng hệ thống và Sạp 1, đổi Tháng vẫn giữ hai mục ẩn và ngày lọc 04/12; [ảnh](evidence/assets/CRM-trend-toggle-20261207/month-hidden.jpg). Lượt kiểm ẩn tất cả/bàn phím bị công cụ lỗi rồi reset; lượt sau người dùng nhấn Escape. Chưa xác nhận trực quan bản tiến độ và padding mới nhất, chưa tick toàn ST-001. Database/API/backend không đổi, không backup SQL.

## Biểu đồ nhiều đường và phạm vi độc lập — 07/12/2026

Theo KH chốt tiếp, **thay quyết định dùng chung khoảng ngày tại checkpoint trước**: biểu đồ xu hướng có Tuần/Tháng/Quý riêng, không lấy bộ lọc Sạp/ngày Dashboard và không thay `dateRange` khi bấm chế độ. Nguồn biểu đồ có một line Tổng hệ thống và một line cho mỗi sạp (fixture sáu sạp); cộng tổng từ các sạp ở từng điểm, chung bucket thời gian và giữ màu giữa các chế độ. Line tổng đậm hơn, chú giải đủ tên, tooltip ghi đúng sạp/ngày/giá trị. Bỏ vùng tô để không che các line thấp.

Đây vẫn là nguồn minh họa giao diện; backend/API/database không đổi, không backup SQL. `ui:check` (TypeScript + Vite) và 9 ca `node:test` đạt, gồm ngày qua tháng/năm, tổng sạp bằng tổng hệ thống, số 0, gộp tuần và màu nhất quán giữa các chế độ. Browser cuối và ảnh đối chiếu toàn ST-001 vẫn theo checklist vòng mới, không dùng tick này để chốt toàn màn.

## Vòng UI mới — foundation và rà soát Dashboard — 07/12/2026

Có entry Vue frontend riêng `backend/crm.html`, `npm run ui:dev`/`ui:check`, chưa gọi backend/API/database. Tách CrmShell/CrmSidebar/CrmHeader và control dùng chung. Lấy HTML ST-001 hiện tại trực tiếp Stitch MCP, giữ snapshot gốc; Dashboard là bản đang review, chưa chốt toàn màn.

Các điều chỉnh KH: Inter cho chữ/số, lịch Vue Datepicker 14.1.0 lọc khoảng ngày; ca chiều đến sáng hôm sau lấy ngày bắt đầu; bỏ dropdown chọn ca và ba badge cạnh H1; biểu đồ theo chiều rộng và có Tuần/Tháng/Quý dùng cùng khoảng ngày Dashboard. Nhãn box phân biệt phát sinh trong khoảng/số dư cuối khoảng/hàng đợi hiện tại theo [review](dashboard-time-scope.md). Mã aggregation chỉ cho dữ liệu minh họa UI, không ghi sổ hoặc xác định quyền.

Full `ui:check` (vue-tsc + Vite) và 7 ca node:test đạt ở checkpoint. Browser cũ quan sát SVG giãn, chữ chốt, dropdown Sạp/Kỳ nổi trên KPI; đó là kiểm trước các sửa mới nhất, không chuyển thành QA cuối. Các lần kiểm lịch/Inter sau bị Computer Use dừng vì không xác định chắc URL Windows. Chưa có đủ cặp ảnh đối chiếu mới, chưa tick hoàn thành ST-001/sidebar/header. [Checklist vòng mới](../PLAN_GIAO_DIEN_CRM_STITCH.md) giữ 0/90; các tick lịch sử dưới đây giữ nguyên revision.

Database nguồn không truy cập/thay đổi, không backup hoặc dọn SQL. Các WIP Warehouse/Finance/Reports/System, route và test Office ngoài hạng mục giữ nguyên, không stage vào mốc UI này.


## Loại đăng nhập và quên mật khẩu đã hoàn tất — 07/12/2026

Theo yêu cầu KH, bỏ đăng nhập ST-022 khỏi cả hai checklist làm tiếp và không thêm quên mật khẩu thành đầu việc mới. Quên mật khẩu không có dòng riêng trong kiểm kê 91 frame CRM Sáng. Phạm vi hiện tại: **90 mục Sáng, 19 đã tích, 71 chưa chốt** (A 19/64, B 0/24, C 0/2); Tối làm sau với 88 frame trong phạm vi. Kiểm kê Stitch gốc 91 Sáng/89 Tối và bằng chứng cũ giữ nguyên. Không đánh lại mã ST; mục tiếp theo vẫn ST-023 — Tài khoản của tôi.

Chỉ cập nhật 5 tài liệu, không sửa ứng dụng hoặc database, không tạo/dọn backup SQL. Các tổng ở các mốc cũ bên dưới là lịch sử trước khi loại nhóm xác thực đã hoàn tất.

## Cập nhật checklist bản Sáng trước, bản Tối làm sau — 07/12/2026

Kiểm kê mới trực tiếp bằng Stitch MCP có **91 frame CRM Sáng và 89 frame Tối**, tổng 180 frame CRM/QA trong 244 screen toàn project. Có thêm ST-090/ST-091 cho hai trạng thái Header; hai frame này chưa có bản Tối. Đã lập [danh sách Tên – checklist](../DANH_SACH_MAN_HINH_CRM_SANG_STITCH.md) và [bằng chứng MCP](evidence/CRM-light-inventory-20261207.json).

Theo yêu cầu KH, checkbox chính ở [danh sách màn hình](../DANH_SACH_MAN_HINH_CRM_STITCH.md) nay theo dõi riêng bản Sáng: **20/91** (nhóm A **20/65**, nhóm B **0/24**, nhóm C Header **0/2**). Bản Tối theo dõi riêng **0/89** và làm sau; không dùng việc chưa có Tối để giữ trống màn Sáng đã chốt.

Đã tích 19 màn Sáng có route, Vue và bằng chứng QA đã commit: ST-001–005, ST-007–008, ST-010–021. ST-022 được tích theo yêu cầu giữ giao diện đăng nhập hiện có, không làm lại và không coi là một lượt QA Stitch mới. ST-006 và ST-009 đã có nền Sáng nhưng còn gate nên vẫn trống; nhóm A còn thêm 43 màn ST-023–065 chưa chốt theo frame riêng. Màn tiếp theo: **ST-023 Sáng — Tài khoản của tôi**.

Chỉ thay cách theo dõi và tài liệu hướng dẫn. Số đo, kết quả test, revision và các gate còn mở ở bằng chứng lịch sử giữ nguyên; các số “0/89 cặp” ở mốc cũ không phải tiến độ Sáng hiện hành. Không sửa ứng dụng, không truy cập/thay đổi database nguồn và không backup/dọn SQL. Giữ nguyên 35 WIP, 3 dòng route Warehouse và 38 dòng OfficeSpa ngoài phạm vi.

## UI-STITCH22A — ST-021 ADM07 Danh mục Lý do Sáng — 07/12/2026

Đã chốt phạm vi Sáng desktop: danh mục dùng chung với bốn trường code/name/type/is_active, hai loại WASTE/ADJUSTMENT, hai dòng mỗi trang và lựa chọn hồ sơ độc lập. Không thêm bộ lọc, trường nghiệp vụ hoặc writer ngoài native. Quyền và snapshot được kiểm tra lại khi trả dữ liệu.

Browser tạo một Lý do WASTE đang sử dụng v1 rồi đổi sang ADJUSTMENT/ngừng sử dụng v2. Proof 76 bảng chỉ tăng một Lý do, hai claim và bốn audit; dòng cũ khác, file riêng và remember token giữ nguyên trong phạm vi đối chiếu. Backend 10 ca/317 assertion, Pint 7/PHPStan 6 mức 7; helper 9/63, SFC 14/166 và full frontend check/build đều đạt.

Browser đối chiếu 49/49 vùng trong sai số 0,001 CSS px, kiểm tra desktop rộng và tương tác theo [bằng chứng](evidence/ST-021-light-20261207.md)/[checks](evidence/ST-021-light-checks-20261207.json). Reload toàn tài liệu khi UNKNOWN vẫn còn mở; kiểm tra state SFC không thay thế bằng chứng browser. UI-STITCH22A [x]; 22B và master ST-021 [ ], tổng 0/89. Bản Tối, whole-frame/pixel-diff và production chưa chốt. Database nguồn không đổi, không backup SQL; 35 WIP/3 route Warehouse/38 dòng OfficeSpa được giữ ngoài phạm vi. Tiếp ST-022 Sáng — AUTH01 Đăng nhập CRM.

## UI-STITCH21A — ST-020 ADM06 Chi tiết & Form Sản phẩm Sáng — 07/12/2026

Chốt scopedLight desktop implementation theo [source54](evidence/ST-020-source-20261207.json), shell240/72/Inter/list4cột-page2/categorylookup20 và form6field/kgreadonly/ảnh64/Lưu-Hủy. Globalcatalogmanage hoặc assignedcatalogview/snapshot/finalexactACL, không auto-first. ST005 Add/Details/Edit nối create/manage/UUID; không thêm giá/tồn/NCC/notes/description/KPI/CSV vào form.

ProductSave và imageUpload là hai command/key/ACK8 riêng; image không status/version/time, serverMIME/bytes chuẩn/readonlyprepare2MiB. Upload chỉ stageFK, explicitSave mới link, RemoveNULLkhôngDelete. NativeUI4commit: createv1lost200→GEToriginalACK8; JPEG625524Buploadlost200→GETImageACK8/Productv1NULL; linkabort→GET404→matchingprepare/cùngkey+byteJSON/v2/ảnh1024; RemoveUIstageNULLrồiSavev3INACTIVE/categoryNULL/imageNULL. Native409 formv2/current3 giữ6draft/khóaSave/Hủyfresh.75protectedprojection+privatefile chỉ thêm1Product1Attachment4claim8audit1file; oldother/privatefiles giữ nguyên, auth-only exclusions rõ. FullUNKNOWNdocumentreload vẫn mở: beforeunloadautodismiss/0Document, actualSFC không thay thế.

Backend20/573/283486msfirstnative (15mới510+5native63),guard14App/bothactualtestDB/Pint11/Stan9app-level7 PASS; initialStan2prePHPUnit0 giữ nguyên và rootfixrawgetAttribute. LeaseRELEASED. Helper11/73+actualSFC15/215/strictTS-SFC-CSS/fullvue-tsc8138ms/Vite2371ms PASS; build cuối gồm CSS co giãn bảng,11PHP khớp lượt backend đã chạy; assets `ProductManagement-D97S7DAU.js`/`ProductManagement-wCjZDQpb.css`.

Actualgeometry53/54trong0,001CSSpx; searchablecategoryfilter X+0,5/width−0,5px, không pixel100.1280form/imagekhớp;1440CDPscreenshot/fonts xem. LongGET1366/1920/2560code40/name200/category100 nooverflow/input40/caps320-160-260, GET-onlylayoutkhôngnativebusinessproof. Toastrequired/focuspm-code/rồivắng, chưa đoexact5s. [Bằng chứng](evidence/ST-020-light-20261207.md)/[checks](evidence/ST-020-light-checks-20261207.json).

**21A[x] scopedLight;21B/masterST-020[ ],0/89cặp.** Tối, fullframe/pixel-diff/filterresidual, UNKNOWNreload vàproduction20.000 mở; không mobile/đóng B/RW/UI-CRM/Flutter. Tiếp **ST-021 Sáng — ADM07 Danh mục Lý do**.35WIP/3Warehouse routes/38OfficeSpa giữ ngoài phạm vi; sourceDBkhôngtruycập/khôngđổi/noSQLbackup.

## UI-STITCH20A — ST-019 ADM05 Hồ sơ & Form Khách hàng Sáng — 07/12/2026

Chốt scoped Light desktop implementation theo [nguồn51vùng](evidence/ST-019-source-20261207.json): shell240/72, hai panel/7field, Inter/Source Code Pro đúng token, font nguyên byte/OFL. NativeglobalNULL metadata create/update không tự mở account/ledger; customers.manage hoặc assignedcustomers.view xem metadata, tài chính đòi customers.view+payments.view từng sạp. READY0/unknown/NO_PERMISSION/knownsubtotal không trộn; một snapshot/proof/finalACL, ledger20dòng. ST006 Add/profile và ST014 links đã nối code/tests tới đúng ST019 UUID+site, kể cả RETAIL; không claim click live riêng CTA ST006.

Native UI2commit: duplicatefalse409 rồi explicittrue/create lost200→GET originalACK8/v1; update Requestabort→GET404→matchingprepare/cùngkey+bytebody→v2 RETAILinactive/phone-addressNULL. Native409 giữ7draft/Hủyfresh. Proof75protectedprojection thêm1customer/2claim/4audit và đổi fixtureA; oldother/userbusiness/remembertokens giữ nguyên, auth-only exclusions không bị gọi là mọi rawfield bất biến. Requiredtoast/focus/rồi vắng đã thấy nhưng chưa đo chính xác5s; readonlyDTO/synthetic403 là mô phỏng, không nativeDBrevocation.

Final1280 geometry48/51trong0,001CSSpx; form478,666687/warning133,333344 và9ô bảng khớp. Confirmwidth−21,875px do nhãn update; debt-title/total khoảng20,052124px do “Đã xác minh” khi sạp unknown. Wide1366/1920/2560 longGET/CDP code40/name200/phone32/address500/notes5000 không tràn document/table, input40px nằm trong field, codecap320/phone-type-statuscap260/nút dài2-2-1hàng. Dirtynav/EnterCancel/CtrlK/Escape/collapse/reducednone-0s đạt. Bàn giao nativeA-v2 sạch journal/override/media/viewport; ảnh full1920CDPclip xuất inline, không claim filePNG local.

Backendinitial14/496/351802ms (mới8/392+Catalog2/11+Provenance2/19+ReturnReview2/74),guard10App/bothactualtestDB/Stan7/Pint9 PASS. Sửa đúng1nhãn lỗi sau lượt đầu, giữ artifacts và scopedlint/Pint1, không rerun nghiệp vụ vì chữ. Helper12/66+actualSFC12/215/strictTS-SFC-CSS/fulltypecheck18092ms/Vite2313ms PASS; assets `CustomerProfile-B20cxCJS.js`/`CustomerProfile-BFdVfhmC.css`. [Bằng chứng](evidence/ST-019-light-20261207.md)/[checks](evidence/ST-019-light-checks-20261207.json).

**20A[x] scopedLight;20B/masterST-019[ ],0/89cặp.** Tối, whole-frame/pixel-diff/3residual, fullUNKNOWNdocumentreload và production20.000 còn mở. Tab.reload bị beforeunload dismiss tạo0Document, không suy từ actualSFC. Không mở mobile hoặc đóng B/RW/UI-CRM/Flutter. Tiếp **ST-020 Sáng — ADM06 Chi tiết & Form Sản phẩm**.35WIP/3Warehouse routes/38OfficeSpa giữ ngoài phạm vi; sourceDBkhôngtruycập/khôngđổi/noSQLbackup.

## UI-STITCH19A — ST-018 ADM04 Nhà cung cấp Sáng — 07/12/2026

Chốt **scoped Light desktop implementation**, không nghiệm thu toàn cặp100%. Theo [nguồn](design/stitch-ST-018-light.md) `node_10934556135964033396`/[40 vùng](evidence/ST-018-source-20261207.json): shell240/56, danh sách3cột/form7field/Lưu-Hủy trực tiếp, không Review/KPI/CSV/công nợ hoặc thanh toán NCC. Native suppliers.manage kể cả0phân công/assignedread suppliers.view; search literal code/name/contact/phone/page20/chọn UUID độc lập. Readonly prepare/nativehash/GET recovery originalACK8-entry11, journal actor/body/key bất biến; không đổi Office writer/schema/quy tắc phone thành của khách hàng.

Native browser2commit/4writerrequest được quan sát riêng: CREATE lost200→GET originalACK8/v1; EDIT Requestabort trước backend→GET404→DTOreadonly không CTA/Save/retry→managerDTOphục hồi→manualmatchingprepare+samekey/body byte-identical→v2 INACTIVE/nullphone-contact-notes. Readonly/synthetic403 không phải DB permission revocation. Native409 formversion1/current2 giữ cả7draft, khóa fieldset/Save/Hủyfreshv2. Create/update hai NCC khác nhau, không claim browser originalACK sau sửa muộn cùng record; backendcase kiểm sauv3. Global Network buffer bị cắt, không suy zero-writer toàn phiên; chỉ bounded range141–153 không truncated/0writer.

Proof75protectedprojection: thêm đúng1supplier/2request_result/4audit, đổi fixtureNCCv2; oldother/userbusiness giữ nguyên. Auth remember_token/updated_at loại riêng, remember tokens không đổi/sessions2→2/devices0→0/tokens0→0, không claim raw75field. Exact-source C QA copy/helper11hash giữ freeze/privatebrowserguard sau W max30/max180 và coldI/O; không coi workaround hoặc thời gian máy là latency/scaleproduction.

Final1280 có37/40boxexact; ba TH max0,322922px giữ nguyên sau inlineanchor/font700loaded nên giả thuyết button/font bị loại. WideGET-only1366/1920/2560 không tràn document/table, form531/808/1128px/code≤320/phone≤260/status320, tên-liênhệ giãn; đủmaxlength7field, phoneCDP32 dù proxyche10. Enter chọn/focusform; dirtyaria-disabled bị driver từ chối, không chứng nhận clickhandlerdispatch. Required một toaststatus/focuscode/5044ms; dirty403/GET500 che0form/0row/noCTA/Retryfocus. Native restore/Fetchcleared/0pending/0recovery/clean/screenshot bàn giao đã kiểm.

Backendinitial **10case/316assertion** (8mới304+2native12),PHPUnit447375ms/runner450868ms,guardactual2testconns/Stan6level7/Pint7 PASS. Pure10nhóm/83assertion và actualSFC9nhóm/201assertion riêng; strictTS/SFC/CSS/full vue-tsc137331ms/Vite53964ms PASS; assets `Suppliers-CVbyswmc.js`/`Suppliers-DYcAunVy.css`. [Bằng chứng](evidence/ST-018-light-20261207.md)/[checks](evidence/ST-018-light-checks-20261207.json).

**UI-STITCH19A [x] scoped Light;19B/masterST-018 [ ],tổng0/89cặp.** Tối `node_1782903539392867247`,whole-frame pixel100/baTHresidual,full UNKNOWN document reload và production20.000 giữ mở. Hai reloadmethod bị beforeunload auto-dismiss/không Document mới; SFCmockrestore không substitute. Không mobile CRM hoặc tự đóng B/RW/Flutter/UI-CRM. Tiếp **ST-019 Sáng — ADM05 Hồ sơ & Form Khách hàng**.35WIP/3Warehouse routes/38OfficeSpa ngoài phạm vi; sourceDBkhôngtruycập/khôngđổi/noSQLbackup.

## UI-STITCH18A — ST-017 ADM03 Vai trò & Quyền Sáng — 07/12/2026

Đã chốt phần nội trang Sáng theo [nguồn](design/stitch-ST-017-light.md) `node_9428342281736177120`/[49 vùng](evidence/ST-017-source-20261207.json): shell240/56, metadata4 cột, form tạo/sửa role, ma trận55 quyền/4 nhóm2×2 theo thứ tự12/17/9/17 và dialog xem lại. Global identity.manage kể cả0 phân công; picker20/chọn đúng UUID, snapshot/freshACL, tên/scope/count thật và quyền lạ ở nhóm trung tính. Ba transfer writer retired bị khóa nhưng giữ selection; không thêm permission CRUD, xóa/trạng thái role, gán user hoặc mở lại điều chuyển.

Native full replacement/version/idempotency/transaction/auth revocation không đổi. Prepare/GET lookup chỉ đọc chứng minh full safe input theo claim và2 audit, giữ native order IDs/ACK5 globalNULL gốc. Bỏ quyền cũ thu hồi auth mọi member kể cả role khác cấp lại; thêm quyền/tên/code không tự thu hồi, tự mất quản trị rollback. Unknown giữ key/body;422 hoặc VERSION_CONFLICT thiếu/string/equal/less giữ journal. Chỉ strictuint server version lớn hơn bản gửi mới đóng unknown, phục hồi frozenB để không thay bản nhập bằng currentC.

Trên final asset5x09, UI tạo empty rolev1 từ uppercase/outerspaces/tên Unicode/0permission: mất phản hồi200 sau commit→GET200 original ACK5, không native writer lúc lookup;57/57 input khóa khi unknown. Sửa fixture bỏ chỉ catalog.view/giữ retired selected: RequestPUT hủy trước backend→GET404→manual reprepare200→PUT cùng key/body byte-identical/ACKv2. Ca409 native version1vs2 giữ bản nhập stale; input khóa qua fieldset dù own.disabled=false, Hủy tải nativev2. Tổng4 writer attempts/2 commit; native cuối selected1/55/member3/retired selected1/0 recovery panel.

Proof75 projection/count sau toàn bộ readonlyQA và409 byte-identical lượt after đầu: thêm1role/2claim/4audit, fixtureRolev2 và bỏ đúng1permission pivot. User business/PW/roles/sites và các projection cũ khác giữ nguyên. Ba synthetic remember-token hash xoay, remember_token/updated_at loại riêng; sessions2→2/devices0→0/tokens0→0. Không claim mọi field raw75 bảng bất biến. Bốn native command chuẩn bị fixture trước baseline không tính là UI writes.

Lượt geometry1280 hoàn tất có48/49 vùng khớp, Review dx−0,145874/dwidth+0,145828px. Nguồn live720/scroll202 bị loại; lượt reread49 cuối bị pause không tính PASS. ProofFS template/CSS byte-identical qua version guard bảo toàn mốc hình học cũ, không tạo phép đo49 browser mới hoặc pixel100%. Stress GET-only xác nhận DOM code100/name160/permission name160-code100/member2147483647; desktop1366/1920/2560 không tràn document, form1062,667→1616,667→2256,667px. Tên nhận phần giãn, code≤400/member240/selected260; bốn list384px cuộn riêng, label/scope không đè. Modal720/client719=scroll719, ShiftTab/Tab/Escape/focus footerSave, required một AX/visual toast/5s/focus code và reduced motion0s đạt. Không làm/QA mobile CRM.

Dirty prepare403 chặn trước backend:1alert/0input/0dialog, không counter cũ, focus Retry; Retry nativeNameBv2/1trên55/57input/focus main/0native writer. GET500 **sau full document reload từ trang populated, fresh component**:1alert/0input/initial focusBODY; Retry nativev2/selected1/focus main/0alert/0writer. Đây không phải same-instance refresh hoặc browser reload khi native unknown. Tab bàn giao đã xem screenshot native, dọn Fetch/media/reset viewport và phục hồi rolev2/1trên55/member3. Tab lỗi data-URL cũ không đóng được qua API cho phép được để unmarked, không bypass. Điều hướng mới từng timeout sau pause, sau đó chính tab được xác minh khỏe; không restart server/replay writer/sửa source để hồi phục. ClassLoader30s/WIP session cascade được ghi riêng.

Backend **10 ca/574 assertion ngay lượt đầu** (8 mới568 +2 native6), PHPStan6 app mức7/0lỗi, Pint6 app+test/helper10/strictTS/SFC/full clean check-build đạt.7PHP main/clean và route7 scope khớp, native IdentityAdministrationTest byte-baseline; actual-SFC7 nhóm/153 assertion,6/84 và6/89 lịch sử giữ nguyên. Assets `Roles-5x09Ql9n.js`/`Roles-BT27Dk8z.css`; [bằng chứng](evidence/ST-017-light-20261207.md)/[checks](evidence/ST-017-light-checks-20261207.json).

**UI-STITCH18A `[x]` theo scoped Sáng;18B/masterST-017 `[ ]`, tổng0/89 cặp.** Bản Tối `node_9653879187261927793`, whole-frame pixel-diff/Review residual, browser full document reload khi native unknown và guard20.000 production giữ mở; không đóng B/RW/Flutter/UI-CRM. Tiếp **ST-018 Sáng — ADM04 Nhà cung cấp**.35WIP/3Warehouse routes/38OfficeSpa lines ngoài phạm vi; database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL.

## UI-STITCH17A — ST-016 ADM02 Quản lý Nhân viên Sáng — 07/12/2026

Đã triển khai đúng [nguồn Sáng](design/stitch-ST-016-light.md) `node_18111355230430897674`: shell240/56, **Sửa tài khoản & Đổi sạp**, form7/lịch sử5 và picker tài khoản/phân trang API. Không có bảng danh bạ, KPI, CSV hoặc form tạo QA23. Global `identity.manage` vẫn hợp lệ khi0 phân công; role/site đọc toàn cục kể cả inactive. Snapshot/freshACL, policy Staff/Leader dù kèm Admin và custom role/manager, giữ các ID/phân công inactive hợp lệ; lịch sử chỉ dùng sạp/actor/time/note đã lưu, không bịa role lịch sử.

Native PUT Office không đổi. Laravel prepare chuẩn hóa full input và trả proof mã hóa có xác thực; journal chỉ giữ metadata không password/native input hash, cờ có password và opaque proof. Tra cứu POST chỉ đọc giải mã/so native claim cùng audit an toàn, trả ACK7 gốc: `site_id=null`, `site_ids/single_site_required` không tính lại theo role hiện tại. Audit đã che email và không lưu password/bool nên không coi đây là chứng minh dựng full input từ audit. Prepare lại với proof cũ chỉ trả cùng proof khi full input khớp, kể cả password có khoảng trắng.

Browser hai native PUT cho fixture v2→v4: đổi phân công B→A rồi metadata. Lost200→lookup200 cùng ACK7, không PUT trong lookup; Request-abort→lookup404→manual reprepare header proof gốc/cùng proof trả về→retry cùng key/body đạt v4. Hai native409 do fault GET phiên bản giữ input và không commit. Proof75 bảng chỉ cho phép fixture v2→v4, xóa pivotB/thêmA,1 lịch sử/2 result/4 audit; password/role/email/username giữ nguyên, các projection cũ khác giữ nguyên. Proof helper dùng các body không password đã quan sát rồi prepare lại để kiểm claim; bằng chứng UI gốc dùng cipher của journal, không gộp hai nguồn này. Các native writes chạy trên asset trước sửa control/auth cuối; bản cuối kiểm lại chỉ đọc, không thêm native writes.

Bản cuối1280×1024:38/41 vùng khớp, ba font-metric còn dưới0,18 CSSpx, không chứng nhận pixel-diff100%. Desktop1366/1920/2560 dùng toàn chiều rộng sau sidebar, override GET-only có H1 281 ký tự/role-site160/note1000 không tràn document, không ghi những giá trị dài này vào bản ghi native; email/password/trạng thái được giới hạn hợp lý. Sau sửa hai lỗi auth-transition, actual-SFC4ca/69 assertion kiểm dirty prepare403→mask/Retry GET, prepare200 trễ không PUT/journal, PUT/lookup ACK trễ giữ unknown và fresh read/explicit lookup phục hồi. Browser bản cuối dirty403 che bản nhập→Retry native v4/không PUT; GET500 từ lịch sử đã tải→một alert/0 editor input→Retry native trang2 rồi trang1. Không làm/QA mobile CRM.

Backend **10 ca/418 assertion duy nhất**:8 mới388 +2 native30. Initial9 ca đạt/387 assertion và một lỗi fixture15 assertion (factoryactor chưa refresh version DB); chỉ retry ca đó đạt31, giữ initial XML/stdout,6app không đổi. PHPStan6 app mức7 không lỗi/Pint7/helper9/TypeScript/SFC/clean build đạt; assets cuối `Users-5VUprOh1.js`/`Users-CrS9te5e.css`. Xem [bằng chứng](evidence/ST-016-light-20261207.md)/[checks](evidence/ST-016-light-checks-20261207.json).

**UI-STITCH17A `[x]` theo scoped Sáng EDIT-only;17B/masterST-016 `[ ]`, tổng0/89 cặp.** Bản Tối `node_2187474737269589353`, whole-frame pixel-diff/ba sai số chữ, live đổi mật khẩu, full document reload khi unknown và QA23 create còn chờ. Lần thử reload có xử lý beforeUnload nhưng không tạo Document request nên chưa chứng minh live reload; password chỉ có bằng chứng PHPUnit/helper, không browser write. Guard20.000 chưa chứng nhận production; không tự đóng B/RW/Flutter/UI-CRM. Tiếp theo **ST-017 Sáng — ADM03 Vai trò & Quyền**.35WIP/3 route/38 dòng Office test giữ ngoài phạm vi; database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL.

## UI-STITCH16A — ST-015 ADM01 Quản lý Sạp Sáng — 07/12/2026

Đã triển khai theo [nguồn Sáng](design/stitch-ST-015-light.md) `node_10230593262711736773`: shell240/56, hai thẻ7/5, danh sách3 sạp/trang và form tạo/sửa; không KPI/CSV. `identity.manage` cho danh bạ toàn cục kể cả0 phân công/inactive. Snapshot/kiểm lại quyền giữ trạng thái khởi tạo native chỉ đọc, độc lập hoạt động; nháp tồn đầu chỉ theo `opening-balances.manage` tại sạp được phân công. QA20/ST-032 còn thông báo đang triển khai, không mở WIP hoặc ghi trạng thái khởi tạo.

Ý định lưu được Laravel chuẩn hóa/hash, native Office POST/PUT không đổi. Browser tạo mất phản hồi sau HTTP200 rồi GET200 nhận ACKv1; sửa bị hủy Request, GET404 rồi retry thủ công cùng key/body đạt ACKv2. Native409 do fault GET phiên bản giữ input; lọc inactive đạt. Proof75 bảng giữ các projection nghiệp vụ/identity cũ được bảo vệ, chỉ thêm1 sạp/2 claim/4 audit; sạp mới v2/inactive/NOT_READY/ready_at null. `users.remember_token`/`updated_at` loại theo auth-only; sessions2→2/devices0→0/tokens0→0 ghi riêng, không phải hash mọi trường raw. Khôi phục đăng nhập cuối sau proof chỉ đổi auth, không thêm writer nghiệp vụ. Journal/helper9 đạt kiểm tĩnh; lần thử reload khi unknown không tạo Document request, nên chưa chứng minh phục hồi qua tải lại toàn trang.

CSS cuối đo32/32 box1280×1024 khớp nguồn tới6 chữ số thập phân, screenshot đã xem; bốn cột bảng còn lệch tối đa9,822922 CSSpx, không tuyên bố pixel100%. Desktop1366/1920/2560 không tràn document; list613,219→945,333→1318,667px và form433,448→670,667→937,333px giãn theo viewport. Từ1800px cột trạng thái/ngày/thao tác136/176/144px, tên giãn; code/operation giới hạn400/320px, search407,969→560→560px và lọc163,917→220→220px. GET403 mô phỏng có một alert, che dữ liệu cũ/form/nhãn đang chọn; retry native đưa focus main. Đã dọn Fetch/media/viewport và khôi phục tài khoản đầy đủ quyền; không làm/QA mobile CRM.

Backend10 ca/237 assertion ngay lượt đầu (8 mới223 +2 native14); PHPStan6 app mức7 không lỗi/Pint7/helper9/SFC/full TypeScript và clean build/CSS parse cuối đạt. Assets `Sites-CCTYw0tc.js`/`Sites-DkLO92I0.css`; [bằng chứng](evidence/ST-015-light-20261207.md)/[checks](evidence/ST-015-light-checks-20261207.json). UI-STITCH16A `[x]` theo scoped Sáng;16B/masterST-015 `[ ]`,0/89 cặp. Bản Tối `node_17261894792176389935`, whole-frame pixel-diff/sai số bốn cột, full reload unknown, QA20/ST-032 và chứng nhận20.000 production giữ mở. Không tự đóng B/RW/Flutter/UI-CRM; tiếp theo ST-016 Sáng.35WIP/3 route/38 dòng Office test giữ ngoài phạm vi; database nguồn không truy cập/không đổi, không backup/dọn SQL.

## UI-STITCH15A — ST-014 Trả hàng & Cấn nợ Sáng — 07/12/2026

ST-014 Sáng — Trả hàng & Cấn nợ: Vue riêng5/7/ba nhóm/3hồ sơ mỗi trang, bảy KPI và đủ dòng trả/hủy/đơn/phiếu chi; snapshot/proof bất biến/freshACL, quyền sales/payments/customer/cash độc lập, CSV33cột mọi kết quả và HMAC. Native R390.000/D341.000/C341.000/F49.000, paid20.000/rem29.000, reserved10.000 không thành đã chi; VOID pending/stock-only/F0 giữ đúng unknown/zero. Link ST-006 đúng khách/sạp tự tới trang có khách, ngữ cảnh đơn gốc chỉ đọc. Browser3reader/nhóm/phân trang/search/Escape/Arrow/CSV/trạng thái500-409/retryfocus/reduced0s đạt,66bảng không đổi sau UI.38/43vùng trong0,001CSSpx; hai width title/facts lệch46,229157 do prototype thiếu caption, ba vùng nhỏ dưới0,146 và payoutcols tối đa13,197923; không pixel100%. Desktop1366/1920/2560 fullwidth, tên/cột/control/số lớn co giãn và cuộn cục bộ hợp lý, không mobile CRM. PHPUnit10distinct/313 qua initial2PASS+8fixturefail rồi chỉ retry8PASS,7app giữ nguyên; PHPStan7app mức7/Pint/helper8/fullnpmcheck+build cuối đạt,13hash main/clean khớp, asset ReturnReview-DmS5pvuC.js.35WIP/3route/38Office test giữ nguyên; database nguồn không truy cập/không đổi, không backup SQL.

Đã phân biệt tham chiếu giao tiền/định danh người nhận thuộc customers.view với liên kết phiên quỹ/sự kiện tiền/ca/kỳ thuộc cash.view theo đúng native. Bản cuối sửa một câu empty-state để không khẳng định thiếu quyền khi hồ sơ stock-only chưa có resolution; fullcheck/build và browser native đã kiểm lại.

[Bằng chứng](evidence/ST-014-light-20261207.md)/[checks](evidence/ST-014-light-checks-20261207.json). UI-STITCH15A `[x]` theo scoped Sáng;15B/masterST-014 `[ ]`,0/89cặp. Bản Tối, whole-frame pixel-diff/các sai số ghi trong checks, ST-019/ST-024 và productionbound giữ mở. Không tự đóng B/RW/Flutter/UI-CRM. Tiếp theo ST-015 Sáng theo plan/backend; database nguồn không truy cập/không đổi, không SQL backup/dọn bản cũ.

## UI-STITCH14A — ST-013 Lịch sử điều chỉnh tồn Sáng — 07/12/2026

Đã triển khai lịch sử theo [đặc tả Stitch](design/stitch-ST-013-light.md): hai thẻ6/6, sạp có tìm kiếm/loại, hai chứng từ mỗi trang và mọi dòng lô/sản phẩm, số trước–chênh–sau nguyên bản, lý do/căn cứ/người lập/thời điểm và quan hệ phiếu. stock.view theo phân công đủ đọc cả inactive/staff; source đối chiếu result/audit/event/movement gốc trong một ReadSnapshot, không so với balance hiện tại hoặc quyền hiện tại của creator. Lọc giảm/tăng theo bất kỳ dòng, giữ phiếu hỗn hợp net0; CSV mọi kết quả/mọi dòng26cột/BOM/CRLF/chống công thức/HMAC và fresh ACL.

ST-012 lập phiếu tham chiếu bằng FK cùng sạp đã xác minh, số/version hiện tại và phân bổ mới; schema1 không FK còn đọc được. ST-008 từ lịch sử hiển thị event/dòng gốc riêng với tồn hiện tại; các nút lịch sử đã nối thật. Native UI phiếu mới19/+0,125/19,125, response200 bị cắt rồi role fixture mất write cònstock.view: reload trang tạo về lịch sử, GET strictACK phục hồi cùng owner/key/body, không POST lại; focus đúng phiếu, reload không còn journalnotice. Quan hệ về phiếu cũ tự chuyển trang2 và vẫn22,5/−4,5/18. Đã khép gap403 qua reload nêu ở mốc13A cũ, giữ quyền nativePOST không đổi; khôi phục role fixture đúng hai quyền.

Proof66 bảng trước phiếu: chỉ đọc/lọc/CSV không đổi. Sau phiếu UI thêm1doc/1line/1event/1movement/1result/2audit, đúng1balance cũ đổi19→19,125/version+1; phiếu gốc và mọi dòng cũ khác/cash/sales/notifications giữ nguyên. Proof66 sau toàn bộ QA nguồn/số lớn/lỗi/cleanup không có ghi thêm. Source database không truy cập/không đổi, không backup/dọn SQL.

26/28 vùng1280×1024/DPR1.5 sau font tải khớp trong0,001CSSpx; detail_h2/detail_meta rộng294,875 thay294,416687, lệch0,458313. Màu chênh lệch đỏ và filter98/148,667 đã sửa/kiểm lại. Chưa whole-frame pixel100%. Bài GET-only số/mã mẫu tách biệt nghiệp vụ native. Native desktop1366/1920/2560 không tràn, thẻ523/800/1120, site241,667→320, loại240. Số cực lớn/mã60/tên180 ký tự: tên xuống dòng, số nowrap trong ô, bảng488/563 rồi765/765 và1085/1085, summary488/552 rồi tự lấp thẻ; không POST dữ liệu trình bày. Reader/search/Escape/CSV/500/retryfocus/reduced0s/cleanup đạt; trả fullactor/native3phiếu tại1747px, không override còn lại. Không QA mobile/Tối.

PHPUnit11/288 sạch ngay lượt đầu (8mới199+2ST-01272+1native17); guardactualmysql/mysql_report marketcrm_test và18hash app/frontend sạch khớp. PHPStan8app mức7/Pint/helper5+8/fullnpmcheck và CSS build cuối đạt; asset StockAdjustmentHistory-CXcMOCug.js. Giữ35WIP/3route/38Office test ngoài phạm vi. [Bằng chứng](evidence/ST-013-light-20261207.md)/[checks](evidence/ST-013-light-checks-20261207.json). UI-STITCH14A `[x]` theo scoped Sáng;14B/masterST-013 `[ ]`,0/89 cặp; pixel-diff/Tối/productionbound và B/RW/Flutter/UI-CRM giữ mở.

## UI-STITCH13A — ST-012 Điều chỉnh tồn Admin Sáng — 07/12/2026

Đã triển khai form theo [đặc tả](design/stitch-ST-012-light.md) và [72 vùng nguồn](evidence/ST-012-source-20261207.json): Stitch MCP `node_13052883942406886214`, HTML SHA256 `4c5885ee64862c7b038f1bba668e4744c1377ca877451cd54959b1f80ff53c9b`. Form bên trái7/12, bảng phân bổ bên phải5/12, một sản phẩm/tình trạng; TARGET hoặc DELTA là ý định tổng của UI được phân bổ thủ công thành qty_delta từng lô. Product/reason có tìm kiếm; snapshot đọc đầy đủ lô liên quan SITE, đối chiếu cả khóa0 cache/ledger trước khi cho0/version0 ở tình trạng chưa có khóa. Mọi phân bổ tăng cần căn cứ dù tổng giảm/bằng0; không chuyển sạp hay đổi tình trạng bằng writer này.

Gate native nonstaff+inventory.adjust+stock.view tại sạp active/READY/không COUNTING, không ép catalog/shifts/OPEN/financial. ACK Office12 trường, mỗi dòng10 trường được đối chiếu với lệnh đóng băng; recovery kiểm original scalar result/native audit/event/movement và quyền đọc hiện tại, không tái dựng original input hash hoặc mở PAT. Journal giữ actor/site/key/body/qty/version, GET404 xác định mới mở retry; lỗi tồn đã xác định phải reload rồi xem lại.

QA hình học nguồn1280×1024 có70/72 vùng khớp, hai độ rộng `stale_content`/`stale_text` lệch0,197937CSSpx. Một GET chỉ trình bày ID lô thật theo mã/số liệu mẫu22,5→18/phân bổ−4,5 nhưng version2 thay actual1; POST native trả409 `STOCK_BALANCE_VERSION_CONFLICT`, không commit. Banner khóa form/confirm sau conflict là hành vi an toàn native, khác control còn mở ở mẫu; bài này không chứng minh whole-frame pixel100% hay một lần ghi sổ thành công. Native30kg/hai lô được review25,5/−4,5 với một dòng đổi; required/tổng phân bổ/căn cứ dòng tăng trong net giảm focus đúng, modal/phím/inert/Escape không POST. Reload rõ ràng đọc native30, xóa amount/phân bổ và focus main.

Native success/recovery đã kiểm riêng sau bài stale: cắt Request trước ghi→reload journal không tự POST, nút retry khóa→GET native404 `REQUEST_RESULT_NOT_FOUND`→retry cùng key và body giống từng byte, giữ baseline22,5/version1. ResponseHTTP200 sau commit bị cắt→reload vẫn khóa retry→GET native200 original strict12ACK, không POST thêm. Phiếu `DC-20261207-114D62886D23` (`01a24e79-26d1-7d43-b4b0-b36b45591618`), posted2026-12-07T03:08:12.368585Z, một dòng HOLD22,5/−4,5/18/version-before1/source_basis null; aggregate30→25,5. Result heading được focus, form giữ readonly theo chứng từ.

Proof66 bảng PASS: chỉ đúng một stock balance cũ đổi22,5→18/version+1; thêm1doc/1line/1event/1movement/1request_result/2audit. Mọi dòng cũ khác, cash/sales/notifications giữ nguyên và không có append khác. Không diễn đạt thành mọi dòng kho cũ đều bất biến vì balance được cập nhật là tác dụng đúng của lệnh.

Desktop1366/1440/1600/1920/2560: product trigger lấp field225,677/243,208/281,115/356,958/508,625px; form612,833/656/749,333/936/1309,333, panel phải433,167/464/530,667/664/930,667. Document scroll bằng viewport, bảng native client=scroll399/429/496/629/896; caps site/condition/amount240, allocation80→160, confirm240. GET chỉ trình bày số lớn999999999999999.999, không POST:1366 bảng399/579 cuộn cục bộ, input80/lô120;1920 bảng629/629/input94,7604/lô155,354;2560 bảng896/896/input160/lô331,292. Text nằm trong ô, không tràn trang. Focus lô ban đầu vào input native enabled và reduced motion0s đạt. Nguồn1280 không đổi; CSS cuối `bf527408…` dùng auto/min-content và cuộn bảng cục bộ, không bóp cột số.

Backend **10 ca/251 assertion duy nhất** (8 mới223+2 native28) qua ba lượt trung thực: initial10 có4 pass/6 assertion fail; retry6 có5 pass/1 lỗi helper fixture; retry1 pass17. Sáu app giữ nguyên; không cộng assertion của thử nghiệm thất bại vào số pass. Pint7/PHPStan mức7 trên6app, full npm check sau sửa Vue và build CSS-only cuối PASS; asset `StockAdjustment-W_FFkLM3.js`. Xem [bằng chứng](evidence/ST-012-light-20261207.md) và [checks](evidence/ST-012-light-checks-20261207.json).

QA chỉ đọc cuối đạt với actor tối thiểu có đúng inventory.adjust+stock.view, không identity/shifts/catalog: sidebar/page/search lý do, DELTA−0,001 review25,5→25,499 và lô đầu18→17,999 rồi hủy, không POST. ST-008 native sau ghi có HOLD25,5/hai lô, lô đầu18/latest điều chỉnh−4,5, lô sau7,5/latest receipt gốc. Click link mã lô thứ hai giữ chính xác site/product/HOLD/lot2, focus phân bổ thứ hai; cả hai ô phân bổ và amount rỗng. CTA header giữ site/product mà không tự chọn lô; focus lô initial đã kiểm riêng cả lô đầu và lô thứ hai.

Snapshot500 mô phỏng khóa confirm và không giữ các dòng tồn cũ; retry khôi phục native SELLABLE0/hai lô0 có proof, focus main; chuyển HOLD đọc mới25,5, không POST. Fetch/media/viewport overrides được dọn; full actor/native form HOLD25,5/hai dòng/amount rỗng được phục hồi. Proof66 bảng cuối `.runtime/st012-browser-after-final.json` vẫn đúng một balance cũ thay đổi và cùng danh sách append, không có ghi thêm sau role/error/link QA. Source70/72/sai số hai vùng giữ nguyên; không sửa user hot file. Correction current entry được ghi tại [thiết kế ST-008](design/stitch-ST-008-light.md) và nối thêm vào [bằng chứng lịch sử ST-008](evidence/ST-008-light-20261207.md), không thay các số cũ.

**UI-STITCH13A `[x]` theo scoped QA Sáng;13B `[ ]`, masterST-012 `[ ]`, tổng0/89 cặp.** Desktop dùng toàn bộ không gian sau sidebar, cả form/bảng/control co giãn hợp lý; không mở việc hoặc QA mobile CRM. Pixel-diff toàn frame, Tối, ST-013 và chứng nhận guard20.000 production giữ mở; không đổi B/RW/Flutter hoặc các gate UI-CRM. Full reload trang tạo sau mất quyền ghi vẫn403 dù typed API recovery chỉ cần stock.view; không coi UI phục hồi qua reload trong trường hợp đó hoàn tất. Database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL.

## UI-STITCH12A — ST-011 Nhập kho trực tiếp Sáng — 07/12/2026

Đã triển khai phạm vi Sáng theo [đặc tả](design/stitch-ST-011-light.md) và [72 vùng nguồn](evidence/ST-011-source-20261207.json). Nguồn đọc trực tiếp Stitch MCP đúng `node_7482627216950418255`, HTML SHA256 `9552c85c50c242dfc1bed3eb28ef9c1bcbe82992f16a3edaac527a78cb2fe075`; cả89 tên bản Sáng của checklist khớp trong242 screen toàn project. Form bốn trường/bảng năm cột, giá trống khác0, ảnh nullable theo quyền, badge không cần ca và duplicate site+delivery-ref có proof/link phiếu thật; ngày chứng từ chỉ tham chiếu, receipt/FIFO theo Clock server.

Đối chiếu nguồn1280×1024: **69/72 vùng khớp**, ba độ rộng footer lệch0,458312988CSSpx, tối đa dưới0,5px; không gọi72exact hoặc pixel100%. Desktop1440/1920/2560 không tràn, main/form/bảng giãn đầy phần viewport còn lại sau sidebar. Theo [yêu cầu hiện hành](../Agent.md), CRM đợt này chỉ desktop, không mở việc hoặc QA mobile; các mốc mobile đã ghi trước đây là lịch sử, không bị xóa hoặc dùng để đặt thêm gate mới.

**Bổ sung yêu cầu07/12/2026 đã QA co giãn desktop:** tại1366/1440/1600/1920/2560, document scroll bằng viewport, table client bằng scroll và từng input nằm trong cột. Select sản phẩm lần lượt240,1979/262,3958/310,3958/406,3958/598,3959px; ô kg tăng160,9167/174,2396 rồi giới hạn200, condition140,3646/152,2083/177,8125 rồi184, mỗi ô giá160,92/174,24/203,03 rồi256. Date đầu phiếu giới hạn320/mã giao400; confirm giữ kích thước nội dung240,7917px. Ảnh1440/1920 cân đối; hai dòng native/duplicate vẫn khóa và không POST. Tại1280 quy tắc mở rộng không áp dụng/product120/kg112, giữ bằng chứng69/72 trước đó; các quy tắc mới từ1281. Xem bảng số đo trong [đặc tả](design/stitch-ST-011-light.md).

Wrap chuỗi120 ASCII tại1366/1920/2560 PASS qua **override GET chỉ kiểm trình bày trạng thái duplicate**, không POST/không tạo phiếu native với mã120 ký tự. Document không tràn; warning scrollWidth≤clientWidth/text trước link; footer title cao80px/không tràn/text trước nút, confirm disabled. Các ca ghi/recovery200kg ở đoạn dưới vẫn là native độc lập. CSS cuối SHA256 `0c8a6704e2bf1db0c64570839f73a07454c96d348b86a0b8ade08af20e1e295b`; clean build/publish exit0, assets `DirectReceipt-C0694esp.js`/`DirectReceipt-CBCUFYWx.css`, CSS URL cuối đã được fetch xác minh. Sau xóa fetch pattern/reset viewport/reload native: supplier enabled, duplicate0 và mã giao rỗng. QA bổ sung chỉ đọc, database nguồn không truy cập/không đổi.

UI native tạo receipt HTTP200 gồm120kg SELLABLE/giá vốn null và80kg HOLD/giá vốn known0, tổng200kg/hai dòng/hai lô. Giả lập mất kết nối trước ghi→GET404 mới cho retry cùng key/body; retry bị cắt phản hồi sau commit→GET200 phục hồi original ACK, không POST thêm hoặc sinh phiếu thứ hai. Gate Admin/READY/không COUNTING, chooser NCC, quyền ảnh/giá, null0 và typed Office recovery theo native; không mở PAT, không suy original input hash từ result/audit.66 bảng proof giữ mọi dòng cũ nguyên vẹn; database ứng dụng nguồn không truy cập/không đổi, không tạo backup SQL.

Lượt kiểm nền đạt **9 ca/288 assertion** (8 mới273 +1 native action15); Pint7 tệp, PHPStan mức7 trên6 app PASS. `npm check` PASS trước CSS-only cuối; clean build/publish và smoke bổ sung đạt như trên, không đổi JS/TS/PHP đóng băng. Chi tiết và giới hạn ở [bằng chứng ST-011](evidence/ST-011-light-20261207.md). Bản Tối, pixel-diff toàn frame, modal/trạng thái độc lập và guard20.000 ở quy mô production còn chờ. **UI-STITCH12A đã tick theo scoped QA Sáng,12B chưa tick; masterST-011 vẫn `[ ]`, tổng0/89 cặp**; B/RW/Flutter và các gate UI-CRM giữ nguyên.

Đính chính mã màn áp dụng cho các cross-reference cũ bên dưới: **ST-011 là Nhập kho trực tiếp; Nhận hàng theo kế hoạch là ST-049/ST-050**. Các số kiểm thử/ảnh/bằng chứng của mốc trước vẫn giữ nguyên. Workflow ST-002 hiện đã nối createST-009, detail/closeST-010 và directST-011 theo quyền server; nhận kế hoạch/sửa/copy và nghiệm thu đủ hai theme vẫn theo gate riêng.

## UI-STITCH11A — ST-010 Chi tiết phiếu nhập & Đóng thiếu Sáng — 07/12/2026

Đã chốt phạm vi nội trang Sáng theo [đặc tả nguồn](design/stitch-ST-010-light.md) và [58 vùng trích mẫu](evidence/ST-010-source-20261207.json): shell256/64, bốn KPI, vùng bảng/lịch sử chiếm7/12 grid bên trái và panel đóng thiếu5/12 bên phải. Lượt cuối1280×1024/DPR1,5 có58/58 vùng DOM sai số0, đủ ba font. Đã sửa khoảng trắng H1, số tabular, tiền tố **Lô** và màu chữ primary của nút chờ. Đây là đối chiếu hình học/token, chưa là pixel-diff toàn frame.

Snapshot đọc kế hoạch/phiếu nhận/lô/chứng cứ native, tính remaining bằng tổng phần dương từng dòng, không để overage bù thiếu dòng khác. Reader chỉ `purchase-plans.view` thấy đúng100/96/4, NCC/lịch sử/lô/giá/action bị ẩn thay vì giả0; nút quay về danh sách chỉ mở khi có quyền ST-002 thực. Phiếu thực nhận liên kết mở riêng có96kg thực nhận, dự kiến/còn thiếu—, không form ghi. Dòng ST-002 **Xem chi tiết** đã tới ST-010 thật. CTA giá vốn dùng URL server focus đúng lô PENDING tại ST-003 trang2, input được focus/rỗng, không có ghi giá.

Writer duy nhất là close-short với một reason kết hợp lý do/căn cứ≤1.000 ký tự. Fixture native100/96/4, PARTIALv3: cắt Request→reload không autoPOST→GET404 mới cho retry đúng key/body; retry bị cắt ResponseHTTP200 sau ghi→reload/GET lấy original `CLOSED_SHORT`v4, không POST thêm và vẫn giữ4kg thiếu. Required lý do/căn cứ focus đúng trường và không POST; **Giữ trạng thái chờ giao bù** thông báo đúng chưa lưu quyết định/không POST, **Nhận hàng theo kế hoạch** còn là toast của ST-049/ST-050 chưa triển khai (đính chính mã màn từng ghi ST-011). Typed Office recovery kiểm result/audit gốc/quyền hiện tại, không tái dựng original input hash, không mở PAT thêm.

Mobile390 có client375/scroll375, bảng308/528 cuộn riêng; mã native dài thật và hai CTA xếp dọc rộng342,666px. Menu được hit-test/bấm thật, focus mở/trap/brand/account/Escape; reduced motion0s và data500/retry về focus main đạt. Backend12 ca/472 assertion duy nhất:8 mới312,2 hồi quyST-00983,1 PAT23,1 danh sách cũ54; Pint9 tệp, PHPStan mức7 trên7 app, helper7/SFC và isolated frontend typecheck/build đạt theo [bằng chứng](evidence/ST-010-light-20261207.md). Revision nguồn `3a557b0cdf9f7fb6735d118622e513a98893e1d9`; asset cuối `PlanDetail-y9nz7OKd.js`.

Đối chiếu63 bảng browser chỉ có kế hoạch fixture được cập nhật qua close-short,1 request result và2 audit mới; mọi dòng cũ khác, stock/cash/sales/receipts không đổi. Database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL. Các mốc trước giữ nguyên ý nghĩa lịch sử; trạng thái workflow ST-002 hiện đã bao gồm tạo mớiST-009 và chi tiết/đóng thiếuST-010 trong phạm vi Sáng, còn các đích khác theo gate riêng.

Gate toàn phạm vi mở: pixel-diff toàn frame, bản Tối, nhận theo kế hoạch ST-049/ST-050/cancel/copy/edit và chứng nhận guard20.000 ở quy mô production. **UI-STITCH11A đã tick,11B chưa tick; masterST-010 vẫn `[ ]`, tổng0/89 cặp**. Giữ B210/278, RW13/46, Flutter0/68 và các gate UI-CRM; tiếp ST-011 Sáng theo plan.

## UI-STITCH10A — ST-009 Tạo phiếu nhập dự kiến Sáng — 07/12/2026

Đã dựng form create theo [Stitch nguồn](design/stitch-ST-009-light.md): shell256/64, bốn trường đầu phiếu, native select, bảng kg/giá vốn tùy chọn, ghi chú/footer; link tạo từ ST-002 và header quay lại.43/43 vùng DOM1280×1024 khớp, font loaded; đã sửa trạng thái nền điều hướng và header mobile che nút menu từ ảnh/hit-test thật. Desktop không đổi sau sửa mobile;390px không tràn trang, bảng cuộn riêng, pointer/phím/focus/menu/reduced motion đạt.

Options đủ danh mục active trong guard với giao quyền native theo sạp, không ép catalog/ca OPEN/tài chính READY. Save/send dùng hai command Office sẵn có, key/body cố định và journal theo actor; Enter chỉ mở review. Save mất mạng trước ghi→reload/GET404/retry giữ nguyên yêu cầu; Send bị cắt phản hồiHTTP200 sau ghi→reload/GET phục hồi đúngSENTv2, không autoPOST hoặc tự gửi. Actor tối thiểu ba quyền vẫn lưu1.234kg, không catalog/cost, giá trống khác0. Options500/retry, required/trùng sản phẩm và review Tab/Escape đạt.

Backend9 ca/404 assertion duy nhất (7 mới377 +2 PAT27), Pint6/PHPStan7 trên5 app/helper/SFC/clean frontend typecheck-build đạt theo [bằng chứng](evidence/ST-009-light-20261207.md). Lỗi fixture `is_active` lượt đầu giữ log, chỉ chạy lại ca ảnh hưởng, không sửa app.63 bảng browser: thêm2 kế hoạch/3 dòng/3 kết quả/6 audit/1 notification event; mọi dòng cũ/tồn/quỹ/bán/phiếu nhận giữ nguyên. Database nguồn không truy cập/không đổi, không backup/dọn SQL; WIP khác giữ nguyên ngoài commit.

Gate toàn phạm vi vẫn mở: hai mã mẫu/một mã native, chưa pixel-diff toàn frame, Tối/modal độc lập/sửa-copy/màn đích/production scale. Typed Office recovery kiểm result/audit gốc, không tái dựng input hash; PAT không đổi. **ST-009 vẫn chưa tick, tổng0/89**; tiếp ST-010 Sáng theo plan.

## UI-STITCH09A — ST-008 Tồn kho toàn chợ Sáng — 07/12/2026

Đã chốt phạm vi nội trang Sáng theo [frame nguồn](design/stitch-ST-008-light.md): shell 256/64, ba KPI, bảng sản phẩm × sạp bốn dòng và phần lô FIFO ngay dưới. Adapter riêng giữ contract API cũ, đối chiếu mọi khóa SITE cache/ledger trong một snapshot, đếm distinct(sạp,lô), giữ SELLABLE/HOLD và lịch sử SITE hợp lệ. Không cộng TRANSIT, thêm giá/ảnh hoặc đoán ngày nhận từ FIFO ước tính. Chọn sản phẩm/sạp/chi tiết và CSV đủ kết quả lọc có fingerprint/kiểm quyền cuối; lệnh điều chỉnh chưa được mở ngoài màn đích.

Native browser có tổng 4.557kg = 4.521 SELLABLE + 36 HOLD, 27 lô/24 dòng/6 trang; CSV từ trang hai đủ 24 dòng/bảy cột. Reader chỉ `stock.view` tại A02: 842kg = 836 + 6, CSV bốn dòng, lookup một sạp và không thấy lệnh điều chỉnh. Chi tiết Bắp cải A02 có ba dòng/hai tình trạng, cùng lô không đếm đôi; không cắt hai dòng theo mẫu. Dashboard HOLD cũ chỉ focus/thông báo rõ, vẫn hiện đầy đủ lượng của cả hai tình trạng.

Đã đối chiếu 35 vùng/12 cột ở 1280×1024: 29 vùng khớp tới 1e-6 px, sáu vùng heading/actions còn sai số chữ tối đa 0,198 px. Màu, badge và căn cột được đọc trực tiếp; vòng Tab/Escape và focus menu mobile đã sửa sau khi phát hiện focus rơi về body lúc transition. Reader, mobile 390, cuộn bảng bằng phím, reduced motion, 500/retry/CSV409 đạt. Backend 8 ca/318 assertion gồm sáu ca mới và hai ca adapter cũ; lỗi Unicode SQL3988 ở lượt đầu đã sửa và chỉ chạy lại ca lookup, giữ log ban đầu. Static và frontend typecheck/build biệt lập đạt theo [bằng chứng](evidence/ST-008-light-20261207.md); 58 bảng bảo vệ giữ nguyên sau QA.

Chưa chứng nhận toàn frame/cặp 100%, ST-012/ST-013, bản Tối và quy mô production còn chờ. Tổng 0/89 cặp và các gate UI-CRM/Flutter giữ mở; tiếp theo ST-009 Sáng. Database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL; giữ nguyên WIP khác ngoài commit.

## UI-STITCH08A — ST-007 Đối soát quỹ & Phiếu thu Sáng — 07/12/2026

Đã chốt phạm vi nội trang Sáng theo [frame nguồn](design/stitch-ST-007-light.md): shell 256/64, bốn KPI, hai card kiểm quỹ/nộp tiền và bảng bốn cột/ba dòng. Phiếu thu EFFECTIVE và actual RETURN payout được chứng minh native tại snapshot; kỳ ACTIVE của bảng tách khỏi queue hiện tại và nghĩa vụ còn phải hoàn. Quyền từng phần, danh tính khách/đơn, CSV toàn kết quả/HMAC và kiểm lại quyền cuối nhánh được giữ chặt.

Ba lệnh Office sẵn có đã nối đầy đủ. Browser đã thử return mất kết nối trước POST → reload → GET404 → gửi lại cùng key; approve và confirm mất phản hồi sau HTTP200 → reload → GET kết quả gốc. Kiểm quỹ450k giữ cutoff/số đếm, DRAFT v4 rồi native gửi lại SUBMITTED v6 và APPROVED v7, không đóng ca/ghi tiền. Phiếu100k nhận 80k, còn 20k chưa giao, một event −80k và quỹ 590k → 510k. Bằng chứng36 bảng xác nhận ledger cũ giữ nguyên.

QA 36 vùng 1280×1024: 34 vùng khớp tới 1e-6 px, hai control lọc lệch tối đa0,021 px; bốn cột khớp. Đã sửa padding/màu/link đúng DOM nguồn; toast trong dialog hiển thị/đóng được và giữ focus input. Reader, hai CSV native 3 dòng/7 cột, mobile 390/menu/phím/focus/reduced motion, rỗng/500/retry/CSV409 đạt. Backend 9 ca/365 assertion qua hai lượt (lượt đầu8 ca đạt và một kỳ vọng pending sai; chỉ chạy lại ca đó), static và frontend typecheck/build biệt lập đạt. Xem [bằng chứng và giới hạn](evidence/ST-007-light-20261207.md).

ST-014, toàn trang ST-027/QA17, modal độc lập và bản Tối còn chờ; không chứng nhận pixel-diff toàn frame hoặc quy mô production. Cặp ST-007 và các gate UI-CRM/Flutter giữ mở, tổng 0/89 cặp. Tiếp theo ST-008 Sáng. Database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL; giữ WIP khác ngoài commit.

## UI-STITCH07A — ST-006 Khách sỉ & Công nợ Sáng — 07/12/2026

Đã triển khai nền Sáng và kết nối backend theo [frame hiện tại](design/stitch-ST-006-light.md): shell 256/64, bốn KPI, danh sách WHOLESALE ba dòng, hồ sơ công nợ theo sạp, search/chọn khách/tra cứu sạp 20 dòng và CSV toàn kết quả. Danh mục chung khác quyền tài chính; chỉ đọc số tiền khi đủ quyền ở toàn phạm vi đã chọn, account chưa khởi tạo giữ null. Ledger được đối chiếu native tại một snapshot và kiểm lại quyền cuối nhánh. Kỳ phát sinh phải là ACTIVE duy nhất có participant trong quyền; không tự chọn kỳ không liên quan hoặc đoán chuỗi xen kỳ.

QA 23 vùng 1280×1024 sau khi đủ ba font:22 vùng khớp trong 1e-6 px, bảng phải rộng lệch 0,010437 px; ba cột trái khớp, sáu cột phải lệch tối đa khoảng 0,021 px. Có cuộn ngang/phím thay clipping nguồn. Native3 khách/1 account READY: sạp A01 có nợ đầu 300k + mua 546k − thu khi mua 390k − thu nợ 100k − cấn/điều chỉnh 356k = 0; các account khác unknown, tổng không cộng thiếu. Hai CSV3 dòng/7 cột phân biệt0/null và reader che tài chính. Mobile390, chọn khách/focus, rỗng/500/retry/409, menu/Escape và reduced motion đạt; 29 bảng giữ nguyên. Backend 6 ca/214 assertion qua hai lượt (giữ log lỗi fixture đầu và ca lookup được bổ sung), formatter 26 ca, static và frontend build/typecheck biệt lập đạt; xem [bằng chứng/giới hạn](evidence/ST-006-light-20261207.md).

Chưa chứng nhận Sáng 100%: hai màu trạng thái của mẫu còn chờ ngữ nghĩa phù hợp; backend chưa có hạn mức/risk policy nên không tự đặt ngưỡng, limit/tỷ lệ/cảnh báo native vẫn null. ST-019 và bản Tối còn chờ. Tổng 0/89 cặp, các gate UI-CRM/Flutter giữ mở; tiếp theo ST-007 Sáng sau mốc này. Database ứng dụng nguồn không truy cập/không đổi, không backup/dọn SQL; giữ WIP khác ngoài commit.

Đính chính phụ thuộc mốc ST-006 ở trên: ST-019 nay đã có scoped20A và liên kết theo code/tests; các số QA/màu trạng thái/hạn mức/bản Tối của ST-006 giữ nguyên lịch sử và gate. Xem [mốc mới](evidence/ST-019-light-20261207.md).

## UI-STITCH06A — ST-005 Quản lý sản phẩm Sáng — 07/12/2026

Đã chốt phần trình bày/control nội trang theo [frame hiện tại](design/stitch-ST-005-light.md): shell chuẩn 256/64, bốn KPI, bảng bốn dòng/sáu cột, ảnh, tìm kiếm/trạng thái và CSV. Danh mục dùng chung một dòng/sản phẩm; lượng nhận/bán/hao hụt cần quyền và chứng cứ riêng. Bán sau hủy, trước khách trả; không cộng tồn đầu/điều chỉnh/điều chuyển vào nhập NCC hoặc đếm lặp hao hụt. KPI toàn danh mục, bảng/CSV theo bộ lọc, cùng snapshot và final grant recheck; fingerprint HMAC chặn CSV cũ.

Đối chiếu 18 vùng và sáu cột 1280×1024 khớp nguồn, bốn attachment QA hiển thị 40 px, lượng giữ ba số lẻ. Browser native 9 sản phẩm/8 active/1 tạm ngưng, lượng 271/28/0 kg; CSV từ trang 2 đủ 9 dòng, reader che 27 ô lượng và không có Add/Edit. Mobile 390×844, bảng cuộn riêng bằng phím, menu/focus/Escape/reduced motion, rỗng/500/retry và CSV 409 đạt. 20 bảng giữ nguyên sau baseline fixture. Backend 6 ca/148 assertion đạt lần đầu; static và frontend typecheck/build biệt lập đạt; xem [bằng chứng/giới hạn](evidence/ST-005-light-20261207.md).

ST-020 thêm/sửa/ảnh, bản Tối và toàn cặp còn chờ; không dùng mốc này để đóng UI-CRM/Flutter hoặc chứng nhận quy mô production. Guard 20.000 bản ghi trả 422 khi vượt, không xuất tổng cắt cụt. Tổng vẫn0/89 cặp; tiếp theo ST-006 Sáng. Database ứng dụng nguồn không đổi, không backup/dọn SQL. Giữ WIP khác ngoài commit.

## UI-STITCH05A — ST-004 Kỳ vận hành Sáng — 07/12/2026

Đã chốt phạm vi trình bày/control nội trang Sáng theo [đúng frame hiện tại](design/stitch-ST-004-light.md): sidebar accordion 240 px/header 56 px, bảng kỳ 5 trạng thái, form tạo nháp một đêm và sạp tham gia. Snapshot đọc tối thiểu, phân trang5 kỳ/4 sạp và mẫu số theo participant đã lưu; reader chỉ thấy sạp được phân quyền. Không thêm bảng duyệt kiểm kê/CSV hoặc modal ngoài mẫu; thao tác kỳ thuộc ST-045/QA22b còn chờ.

Native QA tạo3 kỳ DRAFT v1/3 claim, mỗi kỳ11 participant/0 ca. Đã kiểm mất phản hồi 200 sau ghi rồi reload/GET không POST lại; lỗi trước máy chủ rồi reload/GET/gửi lại cùng key/body không tạo trùng.14 bảng kho/bán/tiền/nợ/ca/phiếu nhập/snapshot và claim cũ giữ nguyên; GET recovery không ghi. Office global-create recovery ràng buộc actor/key/audit/kỳ và quyền hiện tại, không mở PAT.

Đối chiếu14 vùng1280×1024, màu/chữ/form; reader/mobile/phím/focus, cuộn nội dung, loading/rỗng/500/retry/reduced motion và hồi quy shell ST-002 đạt. Backend9 ca/193 assertion qua hai lượt (7 ca đầu đạt; sửa fixture vị trí kho rồi2 ca đạt), static và frontend typecheck/build biệt lập đạt; xem [bằng chứng/giới hạn](evidence/ST-004-light-20261207.md).

Chưa tick cặp ST-004: bản Tối và các workflow đích còn chờ; tổng 0/89 cặp. Tiếp theo ST-005 Sáng. Giữ WIP ngoài phạm vi và các gate B/RW/Flutter/UI-CRM. Database ứng dụng nguồn không đổi; không backup/dọn SQL.

## UI-STITCH04A — ST-003 Lô chờ giá & Tất cả lô Sáng — 07/12/2026

Đã chốt phạm vi trình bày/control nội trang Sáng theo [frame Stitch](design/stitch-ST-003-light.md): hai tab, lọc sạp/NCC/lô hết hàng, bảng sửa hai loại giá, lịch sử và CSV.12vùng đo ở1280×1024 khớp bố cục nguồn; đối chiếu nội dung tương đương bằng DTO hình thức tạm với ID lô không tồn tại, tách rõ khỏi kiểm nghiệp vụ native. Không đưa dữ liệu mẫu vào UI vận hành. Đã nối và kiểm link từ cảnh báo Dashboard và menu ST-002.

Adapter Laravel dùng snapshot, phân quyền đọc/che lượng/NCC, chứng cứ giá ban đầu từ tồn đầu/phiếu nhập và lịch sử command. Lô nhiều sạp cũ không đếm trùng; giá vốn dùng chung lô, giá gợi ý có phiên bản theo sạp. CSV xuất toàn bộ lô lọc trong cùng snapshot, khác với các CSV Dashboard/ST-002 có phạm vi riêng. Office được bổ sung tra cứu command giá gợi ý với kiểm chủ sở hữu/nguồn/quyền hiện tại và kiểm lại cuối nhánh; PAT không mở operation mới.

QA native đã ghi giá vốn14000.0001 và giá gợi ý0; thử mất mạng trước lệnh giá gợi ý, phục hồi/gửi lại cùng key; thử mất phản hồi200 sau ghi rồi tải lại/tra cứu thành công mà không POST lại. Chỉ sinh1phiên bản giá vốn,2phiên bản giá gợi ý và3claim hoàn tất;14bảng kho/bán/tiền/nợ/phiếu nhập/snapshot giữ fingerprint cũ. Kiểm CSV27lô từ trang2, CSV reader5lô che đúng, mobile390×844, focus/menu/cuộn bảng/phím/reduced motion, validation/rỗng/500/retry và409khóa ghi tới lúc đọc lại. Backend8ca/258assertion, Node4ca, static checks và typecheck/build checkout biệt lập đạt; xem [bằng chứng và giới hạn](evidence/ST-003-light-20261207.md).

Chưa tick cặp ST-003: bản Tối còn chờ; modal xem lại chức năng dùng token chung nhưng chưa có frame modal độc lập để đối chiếu hình thức100%. Tổng nghiệm thu vẫn0/89cặp; tiếp theo ST-004 Sáng. Giữ WIP ngoài phạm vi và các gate B/RW/Flutter/UI-CRM. Database ứng dụng nguồn không đổi, không backup/dọn SQL.

## UI-STITCH03A — ST-002 Kế hoạch & Danh sách phiếu nhập Sáng — 07/12/2026

Đã chốt trình bày và control tại trang theo [frame Stitch đo trực tiếp](design/stitch-ST-002-light.md): bốn KPI, bảng chung bốn dòng/trang, tìm/lọc sạp/trạng thái và CSV. Tách `StitchLayout` dùng chung với Dashboard, giữ bảy rect Dashboard và nối link ST-002; quyền menu/logo không ép người chỉ đọc kế hoạch vào Dashboard403. Badge lô giá dùng counter Office hiện tại khi không có prop, luôn ưu tiên số cutoff Dashboard.

Adapter Laravel chỉ đọc phân biệt plan, receipt theo kế hoạch và Admin direct dựa claim command/chứng cứ ledger; không nhân đôi kế hoạch tổng hợp. KPI tổng theo toàn bộ kết quả lọc, thông tin NCC/receipt và tìm kiếm được gate theo quyền; unknown giữ lịch sử/null thay vì0. CSV cùng snapshot/masking, stale409 và chống công thức. Không thêm schema/writer/field-only workflow.

Browser đạt hình thức1280×1024 (cả khung bảng/footer), mobile390×844, phím/focus/reduced motion, tìm/phân trang/shortage, CSV thật và lỗi/hủy export; tài khoản chỉ có plan.view không thấy Dashboard/NCC/mã giao/KPI receipt, CSV cũng che đúng. Bảy ca backend đã đạt qua hai lượt (lượt đầu6/178, một fixture sai mã; sửa riêng target1/32), kiểm CSV biệt lập1/19, frontend typecheck/build và static checks đạt theo [bằng chứng đầy đủ](evidence/ST-002-light-20261207.md).

Màn đích ST-009/ST-010/ST-011 và bản Tối còn chờ; ST-002 toàn phạm vi chưa tick, tổng0/89 cặp. Tiếp theo ST-003 Sáng. Giữ nguyên WIP cũ ngoài commit và các gate B/RW/Flutter/UI-CRM; chỉ dữ liệu test/browser thay đổi, database ứng dụng nguồn không đổi, không backup/dọn SQL.

## UI-STITCH02C — chi tiết và thao tác Dashboard Sáng — 07/12/2026

Bổ sung bốn cảnh báo theo cùng snapshot: mã lô quá hạn, sạp/sản phẩm/chênh lệch kiểm kê, sạp giữ HOLD và nghĩa vụ hoàn còn phải chi. Tên khách cần `customers.view`; quyền giá khớp Office API. Phân loại RETURN/VOID/sửa phiếu thu đúng caption, không đổi hoặc bỏ khoản hoàn. CSV có cùng preview và trạng thái chờ duyệt; dữ liệu mới nằm trong fingerprint.

Đã sửa reset kỳ khi đổi sạp/ngày, validation ngày/toast/focus, retry và focus lỗi tải, hủy export cũ, dropdown clear/tải thêm lỗi và vùng cuộn bảng bằng phím. Browser đạt các ca có ảnh thật qua attachment Office, dropdown trang2 lỗi/retry, snapshot409, data500/retry, hủy CSV bằng phân trang, mobile390×844 và reduced motion. Các ca fault injection UI được ghi riêng với bằng chứng backend trong [ST-001-C](evidence/ST-001-light-controls-20261207.md).

Ảnh QA là screenshot48×48 từ frame Stitch đã duyệt, không phải file gốc512px; chỉ gắn bằng domain trong database browser. Bảy vùng bố cục1280×1024 khớp frame gốc, ô ngày sửa134px. **Đã chốt UI-STITCH02B về trình bày và điều khiển tại trang bản Sáng**; có khoản hoàn thật49.000đ và CSV tải thành công. Phân biệt các phụ thuộc màn đích với phần Dashboard này: các workflow đích và bản Tối vẫn pending, cặp ST-001 chưa tick100%, tổng vẫn0/89. Màn kế tiếp là ST-002 Sáng, chưa triển khai trong commit này. Database nguồn không thay đổi, không backup/dọn SQL. Giữ WIP khác ngoài mốc.

## UI-STITCH02A — nền Dashboard ST-001 bản Sáng — 07/12/2026

Đã triển khai route `/crm/dashboard` và read model riêng, không kéo các trang Warehouse/Finance/Reports/System WIP vào mốc này. Lấy trực tiếp token/HTML đang render và kích thước từ [frame Stitch](design/stitch-ST-001-light.md), dùng font/icon đúng họ và các vùng giao diện riêng cho Dashboard. Bảy vùng đo chính tại 1280×1024 khớp khung gốc; đã kiểm tìm/chọn sạp bằng bàn phím, focus, menu mobile và không tràn ngang trang tại 390×844.

Backend phân biệt doanh thu ròng, thu ngay lúc bán, nợ mới, thu nợ và cấn nợ trả hàng. Số tài chính/tồn theo cùng cutoff có kiểm command hoàn tất; ca/duyệt là trạng thái hiện tại có nhãn; dữ liệu thiếu quyền/chứng cứ trả null. CSV có fingerprint nguồn và 409 khi đổi dữ liệu, chỉ xuất trang đang xem cùng các tổng toàn phạm vi. Đã xử lý query quyền lặp theo dòng bán và lọc receipt đúng kỳ trước giới hạn lịch sử. Kiểm Dashboard10/97, hồi quy4/27, PHPStan12file/Pint và build/typecheck đạt; [bằng chứng và giới hạn](evidence/ST-001-light-foundation-20261207.md).

**Tại mốc ST-001-A chưa chốt ST-001 đạt 100%**: lúc đó fixture mặt hàng chưa có attachment; phần kiểm ảnh và control được bổ sung ở ST-001-C phía trên. Các màn đích chưa triển khai được báo rõ khi chọn. Cặp Sáng/Tối vẫn `[ ]`, toàn bộ vẫn0/89 cặp nghiệm thu; các tick B/RW/Flutter và UI-CRM02–06 giữ nguyên.

Chỉ tạo/kiểm dữ liệu trong `marketcrm_browser_test` và sandbox test, không ghi database nguồn; không backup hoặc dọn SQL. Khi chuẩn bị fixture phát hiện CloseShift dùng hai thời điểm `Clock::now()` khác nhau có thể khiến LegacySnapshotProof từ chối cutover; giữ nguyên snapshot cũ, dùng clock cố định trong fixture. Đây là vấn đề cần xử lý/kiểm lại ở ST-041/ST-042, chưa sửa writer hoặc nới kiểm chứng nguồn trong ST-001.

## UI-STITCH01 — danh sách và tiêu chí nghiệm thu màn hình — 07/12/2026

Đã lập [DANH_SACH_MAN_HINH_CRM_STITCH.md](../DANH_SACH_MAN_HINH_CRM_STITCH.md) với đủ 65 cặp frame CRM và 24 cặp QA, tổng 89 cặp Sáng/Tối = 178 frame, theo lần đếm trực tiếp trên canvas Stitch. KH đã duyệt thiết kế và yêu cầu triển khai giống 100%; đã ghi thành quy định trong `Agent.md` và liên kết ở plan kỹ thuật.

Checklist hoàn tất giao diện hiện **0/89 cặp đạt 100% được xác nhận**. Các mốc UI-AUTH/UI-STOCK/UI-CRM01 đã có bằng chứng chức năng vẫn giữ lịch sử, không tự chuyển thành nghiệm thu hình thức từng frame. Phần UI bổ sung trong working tree còn dở và lệch mẫu; hạng mục này chỉ chốt tài liệu, không chốt hoặc commit các thay đổi source đó.

Kiểm chứng hạng mục tài liệu: kiểm đủ ST-001–ST-089, 65 tên CRM/24 tên QA không trùng, tổng frame và trạng thái checkbox khớp; kiểm liên kết nội bộ và diff. Không chạy lại test ứng dụng cho thay đổi tài liệu. Database ứng dụng nguồn không thay đổi bởi hạng mục này; không backup hoặc dọn SQL. Giữ B210/278, RW13/46, Flutter0/68 và các gate UI chưa hoàn tất.

## UI-CRM01 — nền màn quản lý/danh mục — 07/12/2026

Đã thêm list/detail/create/edit cho sạp, nhân sự, vai trò, sản phẩm, NCC, khách và lý do trên component dùng chung; navigation/quyền từ Laravel, lookup tìm kiếm/phân trang server và giới hạn staff/leader một sạp. Form có toast tiếng Việt, focus/lỗi accessible, loading, version/stale và replay nguyên request khi chưa rõ kết quả. Theo [bằng chứng](evidence/UI-CRM01-foundation-20261207.md), build/typecheck/PHPStan0/Pint đạt; server targeted1/1,95assertions; browser session/CSRF thật tạo/sửa sản phẩm version1→2, validation, lookup/chuột/Escape và form375px tối đạt. Media/zoom và kiểm rộng còn theo UI-CRM06. Đã sửa blur và pointer khi popup đóng sau lỗi browser quan sát được.

Chỉ cập nhật schema/fixture database browser biệt lập; database nguồn không thay đổi nên không backup/dọn SQL. B/RW/Flutter giữ baseline; tiếp UI-CRM02, chưa hoàn tất toàn bộ CRM.

## UI-STOCK — shell CRM và tra cứu tồn Vue — 06/12/2026

Hoàn thành **UI-STOCK01–04** theo [contract/bằng chứng](evidence/UI-STOCK-vue-20261206.md) và [18 kết quả backend](evidence/UI-STOCK-vue-20261206-results.json). Dùng tiếp Inertia3/Vue3/CSS xanh trầm: trang chính sau login, shell/navigation theo quyền server và tồn gộp sản phẩm/sạp. Mặc định tổng trong quyền, lọc sạp có tìm kiếm/phân trang server và trạng thái hàng, tổng/bán được/tạm giữ; URL giữ bộ lọc/trang, lượng định dạng từ chuỗi decimal. Có loading/rỗng/lỗi/403/hết phiên/thử lại, chống request cũ ghi đè; giữ auth/CSRF và kiểm quyền Laravel.

Build/typecheck, PHPStan0, Pint/diff check đạt; auth/Office **18/18,577assertions** trên PHP8.4.27/MySQL9.6 nativeFK database test biệt lập. Đồng bộ vendor local thiếu Inertia đúng lockfile, không nâng dependency. Browser Codex kiểm assets Vue thật với HTTP fixture sandbox: laptop1280×800/iPad768×1024/mobile375×812 sáng/tối, tìm/chọn sạp bằng bàn phím, focus, menu mobile/Escape, trạng thái rỗng, phân trang/reload/theme, lỗi503/403 và retry đạt. Tổng31dòng6.200kg không đổi ở trang2, lọcSAP-B còn3.000kg. Browser với session/backend thật, reduced-motion/forced-colors mô phỏng, zoom200%, production/CI còn chờ; không dùng fixture thay nghiệm thu dữ liệu nguồn.

Database ứng dụng nguồn không thay đổi, không backup/dọn SQL. Giữ **B210/278,RW13/46,Flutter0/68,ALIGN8/8**; chỉ đóng lát cắt đọc tồn, chưa đóng cả RW06.01/VUE-04. Tiếp chi tiết lô/lịch sử, rồi pilot nhập kho/giá và điều chỉnh tồn theo quyền. Giữ ngoài commit việc xóa `.env.testing.example` có sẵn từ trước.

## UI-RULE01 — quy chuẩn giao diện cho agent — 05/12/2026

Đã cập nhật mục Quy chuẩn giao diện CRM trong `Agent.md` theo yêu cầu: CRM có animation nhẹ và phản hồi tương tác; CSS đồng bộ input/textarea/checkbox/radio/switch/select/button cùng các trạng thái; select dữ liệu có ô tìm kiếm, danh sách lớn dùng API theo quyền. Nhóm vài lựa chọn cố định có thể dùng icon/radio đã CSS. Giữ ngữ nghĩa, bàn phím/focus, reduced motion, sáng/tối/mobile; ghi lại toast một thông báo tự tắt 5 giây và hover không gạch chân đã chốt.

Bằng chứng là diff tài liệu tại mốc này: rà đủ yêu cầu người dùng, tính nhất quán với Inertia/Vue/CSS riêng và phạm vi CRM, kiểm `git diff --check` và liên kết checklist/bằng chứng đạt; review độc lập không phát hiện mâu thuẫn, đã làm rõ select dữ liệu phải có tìm kiếm. Không sửa runtime hoặc coi các control/màn hình tương lai đã triển khai. Chỉ thay tài liệu nên không chạy lại build/backend/browser. Database ứng dụng nguồn không thay đổi, không backup/dọn SQL; giữ B210/278, RW13/46, Flutter0/68, ALIGN8/8.

## UI-AUTH08 — bộ icon chọn giao diện — 05/12/2026

Theo [bằng chứng](evidence/UI-AUTH-theme-icons-20261205.md), thay dropdown bằng ba nút icon mặt trời, mặt trăng và màn hình. Chế độ đang chọn có nền/viền và icon fill, kèm tooltip, nhãn accessible và `aria-pressed`; giữ lưu lựa chọn và listener theme thiết bị. Nhóm icon không co nhỏ, header mobile tự xuống hàng khi thiếu chỗ.

`npm run check`, diff check và review độc lập đạt. Chrome kiểm click sáng/tối, reload giữ tối, Tab + Space chọn theo thiết bị; quan sát đủ ba icon ở 375×667 và 320px, trả về desktop/sáng khi kết thúc. Chưa mô phỏng đổi theme OS hoặc forced colors trong lượt browser này; đã rà source. Database nguồn không thay đổi, không backup/dọn SQL; giữ B210/278, RW13/46, Flutter0/68, ALIGN8/8.

## UI-AUTH07 — toast kiểm tra biểu mẫu — 05/12/2026

Bổ sung theo yêu cầu tiếp: toast tự tắt sau5giây, lỗi mới tính lại thời gian; hủy timer khi nhập lại/đóng/submit hợp lệ/unmount. Chỉ trả focus khi nó đang nằm trong toast, không cướp focus ô nhập. Build/typecheck, diff check và review đạt; Chrome quan sát toast hiện rồi tự gỡ, focus vẫn ở username. Database không thay đổi.

Sửa phản hồi trùng sau `bb96410`: khi validation client sai, chỉ hiện một toast; chữ lỗi tại ô được ẩn trực quan nhưng giữ ID/mô tả cho screen reader, viền lỗi và focus. Cờ client được xóa trước submit hợp lệ để lỗi Laravel vẫn hiện như trước; link khôi phục trong phần lỗi client cũng ẩn để không tạo Tab vô hình. Build/typecheck, diff check và review đạt; Chrome hard reload/submit login rỗng xác nhận không còn chữ lỗi dưới ô. Database không thay đổi.

Theo [bằng chứng](evidence/UI-AUTH-validation-toast-20261205.md), `ValidatedForm.vue` dùng chung cho login/forgot/reset: `novalidate` tắt bubble trình duyệt, kiểm constraint input trước khi phát submit, hiển thị một toast tiếng Việt cùng lỗi tại ô và focus ô đầu tiên. Giữ required/email/minlength/maxlength hiện có, không trim mật khẩu hoặc đổi kiểm tra Laravel. Toast có live region, nút đóng trả focus về ô lỗi, chuyển động opacity/transform và reduced motion; mobile input16px để tránh focus zoom.

`npm run check`, diff check và review độc lập đạt. Chrome kiểm login rỗng, Enter khi chỉ có username, lặp lỗi, đóng/điều hướng; forgot rỗng/email sai đều hiện toast tiếng Việt và focus đúng, không còn bubble native sau hard reload. Quan sát theme tối và375×667; bản cuối bổ sung font16px/focus khi đóng được build và rà source, chưa kiểm lại browser do Chrome bị chuyển tab. Không gửi credential/reset email hoặc đổi database nguồn; không backup/dọn SQL. Giữ B210/278,RW13/46,Flutter0/68,ALIGN8/8.

## UI-AUTH06 — nền ảnh mờ trên mobile — 05/12/2026

Theo [bằng chứng](evidence/UI-AUTH-mobile-background-20261205.md), layout auth dùng lại ảnh chợ trên PC làm nền cố định dưới760px, blur12px và giảm opacity theo sáng/tối. Lớp ảnh trang trí không nhận tương tác, không chặn cuộn hoặc focus; vùng blur được clip riêng, forced colors ẩn ảnh. Chữ phụ mobile được tăng tương phản, không thêm animation filter hoặc dependency.

`npm run check` và diff check đạt; review độc lập không phát hiện lỗi. Chrome quan sát login sáng375×667 hiển thị nền mờ, không tràn ngang; việc kiểm browser tiếp bị gián đoạn do Chrome chuyển sang tab khác, nên không tính sáng/tối/scroll/reset form đầy đủ là kết quả mới. Bản cuối được rà source và tính tương phản chữ phụ. Database nguồn không thay đổi, không backup/dọn SQL; giữ B210/278,RW13/46,Flutter0/68,ALIGN8/8.

## UI-AUTH05 — checkbox và hiệu ứng giao diện — 05/12/2026

Hoàn thiện theo yêu cầu tiếp: bỏ toàn bộ gạch chân hover trên liên kết, dùng đổi màu cho `.text-link`. Rà `backend/resources` không còn rule underline/border-bottom cho hover; `npm run check` và diff check đạt. Chỉ sửa CSS, database không thay đổi.

Theo [bằng chứng](evidence/UI-AUTH-motion-20261205.md), checkbox mới dùng chung có bo góc, tick động, vùng bấm44px, focus bàn phím và màu sáng/tối; forced colors trả về input native. Thêm hiệu ứng vào trang, ảnh/tiêu đề/form theo nhịp, hover/nhấn nút và Vue Transition khi chuyển màn. Layout Inertia được giữ để ảnh không chạy lại mỗi lần điều hướng; không key theo URL hoặc lỗi validation, hỗ trợ `prefers-reduced-motion` tắt chuyển động.

`npm run check` (typecheck + production build) và diff check đạt. Chrome thực kiểm chọn/bỏ chọn bằng chuột/Space, Tab, sáng/tối, điều hướng login/forgot và focus tiêu đề; xem iPad1024×768/điện thoại375×667, mô phỏng reduced motion và forced colors đạt. Không đổi Laravel/API/dependency hoặc database nguồn, không backup/dọn SQL; giữ B210/278,RW13/46,Flutter0/68,ALIGN8/8. Mốc này bổ sung UI-AUTH05 vào bốn mục auth trước; không tính lại34 test backend của mốc UI-AUTH01–04 thành kết quả mới.

## UI-AUTH — đăng nhập và khôi phục mật khẩu Laravel Inertia Vue — 05/12/2026

Hoàn thành **UI-AUTH01–04** theo [biên bản](evidence/UI-AUTH-inertia-vue-20261205.md) và [34 kết quả test](evidence/UI-AUTH-inertia-vue-20261205-results.json). Dựng frontend mới trong `backend/` bằng Inertia3/Vue3/Vite/TypeScript; làm lại login theo màn iPad trên Stitch: ảnh chợ bên trái, form bên phải, theme sáng/tối và một cột trên điện thoại. Quên/đặt lại mật khẩu dùng chung layout; trang sau login chỉ xác nhận phiên, các module quản lý còn chờ.

- Username/password, remember, hiện/ẩn mật khẩu, validation/loading, logout dùng session `web`/CSRF; giữ logic Office active/2FA/throttle. Laravel broker khôi phục mật khẩu qua email/token, phản hồi chung chống lộ tài khoản, đổi mật khẩu thu hồi truy cập cũ. Sửa redirect419/429 với no-store/no-referrer và chặn external Referer; không đổi Office/mobile API.
- Build/typecheck đạt; PHPStan level7 toàn bộ **0 lỗi**, Pint, Composer validate/platform PHP8.4.27 và OpenAPI **210/210 mobile +177/177 Office** đạt. Lượt cuối MySQL9.6 native FK trong database test biệt lập **34/34,619 assertions**: web10/207,Office7/309,mobile17/103. Chrome thực kiểm desktop/iPad/mobile, theme, link, focus/required và toggle. SMTP thật, browser đăng nhập/reset tài khoản thật, production và CI remote chưa nghiệm thu.
- Workflow thủ công bổ sung npm ci/typecheck/build; README và hướng dẫn kiến trúc phản ánh Inertia auth mới. Không phục hồi UI legacy. Database nguồn không thay đổi; không backup SQL hoặc dọn backup cũ. Giữ **B210/278,RW13/46,Flutter0/68,ALIGN8/8**.

## Đồng bộ checkout local với backend main — 05/12/2026

Hoàn thành **LOCAL01** theo [biên bản](evidence/LOCAL-backend-sync-20261205.md). Thư mục `MarketCRM` đã fast-forward từ `5bfac45` lên backend `main` tại `80eb2bf`, sau khi bỏ 46 thay đổi UI chưa commit và xóa 108 file UI untracked theo yêu cầu. Dọn thêm draft Livewire/Blade, công cụ và hook browser/npm CI đã hết nguồn; xóa asset, dependency, compiled view và snapshot UI local theo allowlist, giữ phần backend cùng dữ liệu/backup/cấu hình riêng.

- Composer cài đúng 132 package trong lockfile, không còn Livewire/Flux/Fortify/Dusk/Chisel/Passkeys; package discovery và health JSON HTTP200 đạt, không còn route UI cũ.
- Kiểm tra tại chính checkout local bằng PHP8.4.27: Unit **1.101/1.101 (8.988 assertions)**, PHPStan **0 lỗi**, Composer platform check và OpenAPI **210/210 mobile + 177/177 Office** đạt; Office schema đã đồng bộ. YAML/workflow giữ kiểm tra backend, bỏ browser/Node/npm và vẫn chỉ chạy thủ công; chưa chạy CI remote trong mốc này.
- Database nguồn không thay đổi; không migration/seed/cache-clear database, không tạo hoặc dọn backup SQL. Cấu hình `.env*` riêng giữ nguyên. Giữ **B210/278, RW13/46, Flutter0/68, ALIGN8/8**.

## Đồng bộ backend với plan và sửa lỗi hồi quy — 05/12/2026

Đợt bảo trì từ `origin/main` revision `a923f43`, theo checklist ALIGN01–ALIGN08 và [biên bản kiểm chứng](evidence/BACKEND-plan-alignment-20261205.md). Các mốc dưới đây giữ kết quả lịch sử tại revision tương ứng; số route Office hiện hành là **177**, OpenAPI **1.1.0**, sau khi thu hồi hai lệnh tác nghiệp sai kênh.

- Sửa job/queue sau commit, phục hồi outbox khi enqueue lỗi và phân biệt HTTP404 cấu hình FCM với token `UNREGISTERED`.
- Siết ranh giới Office, quyền nhân viên một sạp và baseline điều chỉnh tồn; read API có `balance_version`, chặn lộ thông tin giá lô khác sạp.
- Trả trạng thái tài chính hiện tại của phiếu trả qua POST/list/detail/recovery, giữ settlement/claim kho bất biến và kiểm quyền hiện tại cả khi replay; URL ảnh/CSV Office dùng đúng kênh cookie; sửa DTO mobile DEBT_FIRST và hợp đồng Office có schema cụ thể, filter tổng nhiều sạp, phân trang, cookie/CSRF.
- Sửa route xem/cập nhật cả bốn danh mục Office và fixture/test lịch sử sau khi bỏ writer điều chuyển, đổi chính sách trả hàng; khôi phục đúng binding, policy/check/migration record và kiểm sớm interface adapter cũ. Giữ kiểm tra proof, transaction, báo cáo và concurrency hiện hành.
- Hoàn thành **ALIGN 8/8**. PHP8.4.27: Unit **1.101/1.101 (8.989 assertions)**; inventory hiện hành có **1.314/1.314 Core/Payments** và **129/129 concurrency** đạt sau quét rộng, chạy tiếp và chạy lại các ca lỗi. Đây là kết quả tổng hợp theo từng mã test, không phải một lượt full-suite duy nhất đều xanh; [JSON bằng chứng](evidence/BACKEND-plan-alignment-20261205-results.json) ghi nguồn từng ca và các lượt lỗi ban đầu. PHPStan **0 lỗi**, Pint và OpenAPI **210/210 mobile + 177/177 Office** đạt.
- Database nguồn không thay đổi, không tạo backup SQL hoặc dọn backup hiện hành. Checkout UI cũ chưa commit được giữ nguyên; đợt sửa dùng worktree sạch. Giữ baseline B210/278, RW13/46, Flutter0/68; chưa nghiệm thu Vue/Flutter hoặc FCM/WebSocket trên thiết bị/mạng triển khai.

## Mốc 8 backend: thông báo real-time CRM Web qua Laravel Reverb (`WebSocket` + Toast) & sự kiện `sale.posted` — 05/12/2026

- **Cài đặt & cấu hình Laravel Reverb (WebSocket chính chủ Laravel):**
  - Cài `laravel/reverb` (`^1.14`, `v1.14.0`) vào `backend/composer.json` / `composer.lock`, cấu hình [config/reverb.php](../backend/config/reverb.php), [config/broadcasting.php](../backend/config/broadcasting.php) (`default: BROADCAST_CONNECTION`, hỗ trợ `reverb`, `log`, `null`), đăng ký `channels: routes/channels.php` trong [bootstrap/app.php](../backend/bootstrap/app.php), và cập nhật [backend/.env.example](../backend/.env.example) với bộ biến `BROADCAST_CONNECTION`, `NOTIFICATIONS_BROADCAST_REALTIME`, `REVERB_*`.
  - Tạo kênh private [routes/channels.php](../backend/routes/channels.php) (`office.user.{userId}`, ràng buộc guard `web`, kiểm tra `is_active` trực tiếp dưới DB, khớp đúng chủ tài khoản và quyền `NotificationAccess::authorize`), chặn tuyệt đối đăng ký chéo giữa các user (`403`).
- **Phát sóng real-time sau commit (`OfficeNotificationReceived`) & sự kiện bán hàng (`sale.posted`):**
  - Tạo event [OfficeNotificationReceived.php](../backend/app/Modules/Notifications/Events/OfficeNotificationReceived.php) (`ShouldBroadcastNow`, kênh `PrivateChannel('office.user.'.$userId)`, tên sự kiện `office.notification.received`) và `NotificationInboxService::presentForBroadcast()` tái kiểm tra current ACL, chỉ gửi payload `notification` (đã làm sạch, không lộ tên khách/số tiền/giá vốn) + `unread_count`.
  - Gắn phát sóng an toàn trong `DB::afterCommit(...)` tại [DispatchNotificationEvent.php](../backend/app/Modules/Notifications/Actions/DispatchNotificationEvent.php) (bọc `try/catch` + `Log::warning`, lỗi Reverb không làm hỏng ghi sổ inbox hay gửi FCM).
  - Tạo [SaleNotifications.php](../backend/app/Modules/Sales/Notifications/SaleNotifications.php) + [SaleSourceResolver.php](../backend/app/Modules/Sales/Notifications/SaleSourceResolver.php) (`sale.posted`, danh mục `sales`, route `/crm/sales/{id}`), gắn vào [PostSale.php](../backend/app/Modules/Sales/Actions/PostSale.php) và bỏ phát trùng `payment-receipt.posted` trong `PostSettlement::finishCheckout()` (giữ nguyên ở `finishCollection()` cho phiếu thu nợ riêng) — đảm bảo 1 đơn bán (kể cả bán chịu 100%) = 1 toast, 1 phiếu thu nợ = 1 toast, không double-toast.
- **Mở 2 endpoint Office SPA & đồng bộ OpenAPI / tài liệu:**
  - Bổ sung `POST /api/office/v1/broadcasting/auth` (trả chữ ký Pusher/Reverb `auth`, trả `503` nếu broadcaster chưa bật, `401`/`403` JSON nếu chưa đăng nhập hoặc khác chủ kênh) và `GET /api/office/v1/notifications/realtime-config` (không lộ `REVERB_APP_SECRET`, `Cache-Control: private, no-store`), đồng thời bổ sung `realtime_enabled`/`realtime_broadcaster`/`reverb_configured` cho `GET /api/office/v1/notifications/push/status`.
  - Đồng bộ [docs/openapi.yaml](openapi.yaml) (thêm danh mục `sales`, 210/210 route), [docs/office-openapi.yaml](office-openapi.yaml) (**179/179** route) và hướng dẫn tích hợp Laravel Echo/Reverb tại [docs/api-handoff.md](api-handoff.md).
- **Kiểm chứng thực chạy:**
  - Pint **đạt**, PHPStan level 7 **0 lỗi**, `scripts/check-openapi.php` **PASS** (`mobile_v1` 210/210 + `office_v1` 179/179), `php artisan reverb:start --help` khởi động bình thường.
  - Toàn bộ **38/38** test trong `tests/Feature/Core/Notifications/` **đạt (511 assertions)**: `FirebasePushAndBroadcastTest` (**5/5, 140 assertions** gồm `sale.posted`, `payment-receipt.posted`, `OfficeNotificationReceived`, `realtime-config`, xác thực kênh private + cách ly chéo user) và 4 bộ hồi quy `InboxApiTest` + `InstallationTest` + `OutboxTest` + `RealStockSourceLifecycleTest` (**33/33, 371 assertions**).
  - Không thay đổi schema hay dữ liệu `marketcrm_dev` (giữ nguyên 33 migration / 122 bảng và bộ backup SQL đã kiểm chứng `marketcrm_dev-20261204T165905Z.sql`).

## Mốc 7 backend: Firebase Cloud Messaging (FCM HTTP v1), thông báo phiếu thu quản lý sạp & thông báo tổng Admin — 04/12/2026

- **Firebase Cloud Messaging HTTP v1 (`FcmHttpV1PushGateway`):**
  - Triển khai [FcmHttpV1PushGateway.php](../backend/app/Modules/Notifications/Gateways/FcmHttpV1PushGateway.php) không cần thêm dependency bên ngoài: đọc Service Account JSON qua `FCM_CREDENTIALS_PATH` hoặc `FCM_CREDENTIALS_JSON`, ký JWT RS256 bằng OpenSSL, cache OAuth2 access token (`https://www.googleapis.com/auth/firebase.messaging`), gửi payload FCM HTTP v1 chuẩn cho cả Android (`priority: HIGH`, `ttl`, `channel_id`) và iOS/APNs (`apns-priority: 10`, `apns-expiration`, `sound: default`), và ánh xạ đầy đủ mã lỗi (`UNREGISTERED` / `INVALID_ARGUMENT` tự thu hồi `PushInstallation`, `429` theo `Retry-After`, `5xx`/`TIMEOUT` retry theo backoff, `401`/`403` ghi `CONFIGURATION_ERROR`).
  - Bổ sung cấu hình `config/notifications.php`, `.env.example`, binding động theo `PUSH_ENABLED` + `PUSH_DRIVER=fcm` trong `CrmServiceProvider`, cặp queued job sau commit (`ProcessNotificationEventJob`, `SendPushDeliveryJob` khi bật `PUSH_DISPATCH_AFTER_COMMIT=true`) và lệnh `php artisan crm:retry-push-config-errors`.
- **Tự động bắn thông báo cho quản lý sạp khi tạo phiếu thu (`payment-receipt.posted`):**
  - Tạo `PaymentReceiptNotifications` + `PaymentReceiptSourceResolver`, gắn trực tiếp trong transaction của `PostSettlement::finishCheckout()` và `PostSettlement::finishCollection()` và đăng ký tại `PaymentsServiceProvider`.
  - Tự động gửi thông báo inbox + FCM push tới toàn bộ tài khoản quản lý/trưởng sạp đang hoạt động tại sạp phát sinh phiếu thu (không bắn cho nhân viên thường hay sạp khác, giữ payload push không nhạy cảm không lộ tên khách/số tiền, mở chi tiết qua `/crm/payment-receipts/{id}` theo quyền hiện tại).
- **Admin gửi thông báo tổng (`admin.announcement`, category `announcement`):**
  - Thêm migration `2026_12_04_040000_create_notification_announcements_table.php` (`notification_announcements` có CHECK constraint), model `NotificationAnnouncement`, `SendAdminAnnouncement` (idempotent qua `CommandRunner` + `AuditWriter`, hỗ trợ `ALL_SITES`, `SELECTED_SITES`, `SELECTED_USERS`, chặn nhân viên 1 sạp), `AnnouncementSourceResolver`, `AnnouncementQuery`.
  - Mở 5 endpoint mới trên `/api/office/v1/*`: `GET/POST /notifications/announcements`, `GET /notifications/announcements/{announcement}`, `GET /notifications/push/status`, `POST /notifications/push/retry-config-errors` (tổng 177 route Office).
  - Đồng bộ [docs/openapi.yaml](openapi.yaml) (thêm category `announcement`, 210/210 route), [docs/office-openapi.yaml](office-openapi.yaml) (177/177 route) và [docs/api-handoff.md](api-handoff.md).
- **Kiểm chứng & xoay vòng backup `marketcrm_dev`:**
  - Pint **đạt**, PHPStan level 7 **0 lỗi**, `scripts/check-openapi.php` **PASS** (210/210 `/api/v1/*` + 177/177 `/api/office/v1/*`), `FirebasePushAndBroadcastTest` (**4/4 đạt, 111 assertions** gồm ký RS256 JWT thật, cache OAuth2, gửi thông báo tổng, bắn FCM tự động khi lập phiếu thu bán hàng & thu nợ, tự thu hồi token `UNREGISTERED` và đối soát `cash`/`receivables`), cùng `UnifiedDatabaseTest` + `InboxApiTest` + `OutboxTest` (**27/27 đạt**).
  - Migrate `marketcrm_dev` lên **33 migration / 122 bảng / 283 dòng**, chạy đủ 5 `crm:reconcile-*` đạt **0 sai lệch**, xuất & xác minh restore biệt lập 2 lượt bộ backup mới [marketcrm_dev-20261204T165905Z.sql](../backups/database/marketcrm_dev-20261204T165905Z.sql) (SHA-256 `2eee0a58a200093a69ae3185869bc50667897eaaca3e3578b5b50dcc391e9f20`, canonical `4bec1fcd6a84ee1f5ee59abde9d1a2309c667654274555073f81694157bf3cd4`, **458 FK / 212 CHECK** đạt 0 orphan/vi phạm) và dọn bộ backup cũ `marketcrm_dev-20261204T153312Z.sql`.

## Hoàn thiện chốt 100% Backend & đồng bộ OpenAPI 2 kênh — 04/12/2026

- **4 điểm chốt cuối sau rà soát đối chiếu toàn bộ plan:**
  1. **Hồ sơ khách sỉ xuyên sạp (`CustomerProfileQuery`):** bổ sung `opening_debt_amount` (`total_opening_debt_amount`), `adjustment_amount` (`total_adjustment_amount`) và `settlement_correction_amount` (`total_settlement_correction_amount`) theo từng sạp và tổng hợp toàn hệ thống, khép kín đầy đủ đối chiếu mọi loại bút sổ trong `receivable_entries`.
  2. **Route chỉ đọc & siêu dữ liệu 1 sạp cho Flutter (`/api/v1/*`):** mở `GET /api/v1/lots/{lot}/sale-prices`, `GET /api/v1/stock-adjustments`, `GET /api/v1/stock-adjustments/{adjustment}` (chỉ đọc, `POST` trả `405`) và bổ sung `single_site_required` + `assigned_site_id` cho `/api/v1/auth/login`, `/api/v1/me` và `/api/office/v1/auth/login`, `/api/office/v1/auth/me`.
  3. **Liên kết trực tiếp quyết toán trả hàng trên `GET /returns/{return}` (`SaleDocumentQuery`):** tự nhúng `financial_resolution` đầy đủ trong cùng snapshot đọc khi người gọi có quyền `payments.view`.
  4. **Đồng bộ OpenAPI cả 2 kênh:** cập nhật [docs/openapi.yaml](openapi.yaml) lên `0.20.0` (210/210 route `/api/v1/*`), tạo mới [docs/office-openapi.yaml](office-openapi.yaml) `1.0.0` (172/172 route `/api/office/v1/*`), mở rộng [scripts/check-openapi.php](../scripts/check-openapi.php) kiểm chứng cả 2 spec cùng lúc và cập nhật [docs/api-handoff.md](api-handoff.md).
- **Kiểm tra thực chạy:** Pint **đạt**, PHPStan level 7 **0 lỗi**, `scripts/check-openapi.php` **đạt** (210/210 `/api/v1/*` + 172/172 `/api/office/v1/*`), cùng toàn bộ các ca `OfficeSpaApiTest`, `AuthenticationTest` và `DebtFirstCustomerReturnTest` (35/35 ca kiểm thử liên quan) đều **đạt**.
- Database nguồn (`marketcrm_dev`) không thay đổi schema hoặc dữ liệu trong đợt chỉnh sửa read-API & tài liệu này nên giữ nguyên bộ backup SQL đã kiểm chứng (`marketcrm_dev-20261204T153312Z.sql`).

## Mốc 6 backend: migrate `marketcrm_dev`, chạy đủ 5 đối soát & backup SQL đã kiểm chứng restore — 04/12/2026

- **Áp dụng migration lên database nguồn (`marketcrm_dev`, MySQL 9.6.0 Native FK ON):**
  - Chạy `artisan config:clear`, `artisan package:discover`, `artisan crm:check-database` (PASS, MySQL 9.6.0 / `innodb_native_foreign_keys = ON` / `foreign_key_checks = 1`) và `artisan migrate --force` thành công cả 3 migration mới (`2026_12_04_010000`, `2026_12_04_020000`, `2026_12_04_030000`) -> **32 migration / 121 bảng / 282 dòng**.
  - Chạy đủ 5 lệnh đối soát trên `marketcrm_dev` đều **0 sai lệch**: `crm:reconcile-inventory`, `crm:reconcile-receivables`, `crm:reconcile-settlement-corrections`, `crm:reconcile-refunds`, `crm:reconcile-cash`.
- **Backup SQL & kiểm chứng restore biệt lập (`backups/database/`):**
  - Tạo snapshot mới [marketcrm_dev-20261204T153312Z.sql](../backups/database/marketcrm_dev-20261204T153312Z.sql) (475.135 bytes, LF, SHA-256 `04b1bb46c80719c7aedd25ba2682ce0d84753fe4a8f860d9bcafca135b8bf696`) và [manifest](../backups/database/marketcrm_dev-20261204T153312Z.manifest.json).
  - Kiểm tra `SqlScopeGuard` **PASS** (888 statements), restore biệt lập hai lượt theo `NativeRestorePlan` (`mysql96-native-two-pass-exact-check-v1`) vào database tạm riêng rồi đối chiếu toàn bộ canonical (`23c35ca39b2277705f1a2b929d788be0360162ac5aadb8ac7243065c55f57cea` khớp tuyệt đối), **457 FK / 210 CHECK** đạt 0 orphan/vi phạm, nguồn không đổi trong suốt quá trình dump và kiểm chứng, database tạm và tệp thông tin đăng nhập tạm đã dọn sạch.
  - Chỉ sau khi kiểm chứng PASS mới xóa bộ cũ `marketcrm_dev-20261204T041138Z.sql` + `.manifest.json` và cập nhật [README backup](../backups/database/README.md) theo đúng `Agent.md`.
- **Kết quả tổng thể Backend thuần:** Toàn bộ 6 mốc backend (gỡ bỏ giao diện legacy, chặn điều chuyển liên sạp, nhân viên 1 sạp + lịch sử, Admin nhập kho trực tiếp + giá bán dự kiến theo lô + điều chỉnh tồn độc lập, trả hàng cấn nợ trước `C = min(R, D)` + hồ sơ khách sỉ xuyên sạp, REST JSON API `/api/office/v1/*` Sanctum SPA Cookie + CSRF và đồng bộ database dev) đã hoàn tất, kiểm chứng và sẵn sàng làm nền để dựng giao diện CRM Vue.js mới.

## Mốc 5 backend: hoàn thiện REST JSON API `/api/office/v1/*` cho CRM Vue SPA — 04/12/2026

- **Kiến trúc xác thực & CORS cho Vue SPA:**
  - Cấu hình `bootstrap/app.php` mount `routes/office-api.php` dưới prefix `/api/office/v1` với middleware `web` + `auth:web` + `active`, đồng thời trả JSON `401` cho mọi request `/api/*` chưa đăng nhập (`redirectGuestsTo`).
  - Cập nhật `config/sanctum.php` (bổ sung `localhost:5173`, `127.0.0.1:5173`) và tạo `config/cors.php` (`paths: ['api/office/*', 'sanctum/csrf-cookie']`, `supports_credentials: true`, biến môi trường `OFFICE_SPA_ORIGINS`).
  - Tách biệt hoàn toàn khỏi `/api/v1/*` của Flutter (`PAT` + `AuthDevice`), không phát hành hoặc đòi hỏi `AuthDevice` cho phiên đăng nhập CRM web.
- **Triển khai 172 endpoint REST JSON qua 10 controller Office V1 (`app/Http/Controllers/Office/V1/`):**
  - `OfficeSiteScope`, `AuthController` (`login`/`logout`/`me`/`updatePassword`/`requestResult`), `IdentityController` (quản trị sạp, nhân sự 1 sạp + lịch sử đổi sạp, vai trò, quyền), `CatalogController` (sản phẩm/NCC/khách/lý do + `GET /customers/{customer}/profile` xuyên sạp), `InventoryController` (tồn gộp `products`, tồn lô, biến động, tồn đầu, giá vốn + bulk, giá bán dự kiến theo lô, điều chỉnh tồn Admin độc lập, đọc hao hụt/chuyển trạng thái), `PurchasingController` (kế hoạch nhập + Admin nhập kho trực tiếp `POST /goods-receipts/direct` & nhận kế hoạch `POST /purchase-plans/{plan}/receive`), `SalesReturnsController` (tra cứu đơn/trả hàng/quyết toán cấn nợ `DEBT_FIRST`/nghĩa vụ hoàn/lệnh chi + sửa sai/hủy đơn quản lý + hồ sơ legacy), `OperationsController` (kỳ, ca, duyệt kiểm kê, chuyển sổ, sổ nợ giàu ngữ cảnh, phiếu thu, sửa phiếu thu, nguồn quỹ/phiên quỹ/duyệt đếm quỹ/bàn giao/nộp quỹ, lịch sử điều chuyển chỉ đọc), `ReportsController` (báo cáo vận hành + tài chính + xuất/tải CSV) và `NotificationsController`.
  - Hỗ trợ mặc định đọc tổng toàn bộ các sạp trong quyền khi không truyền `site_id` (`InventoryFilters`, `StockOperationFilters`, `StockCountQuery`, `StockDocumentQuery`) và hỗ trợ tải ảnh đính kèm qua đường dẫn `/api/office/v1/*` trong `AttachmentController`.
  - Đã bổ sung tài liệu bàn giao SPA API tại [api-handoff.md](api-handoff.md).
- Kiểm tra thực chạy: `artisan route:list --path=api/office --json` xác nhận đúng **172 route**, PHPStan level 7 **0 lỗi**, Pint **đạt**, Unit test **1.040/1.040 đạt (3.936 assertions)**, `OfficeSpaApiTest` **3/3 đạt (102 assertions)** bao phủ xác thực Cookie/CSRF, tách kênh POS, nhân viên 1 sạp + tự thu hồi phiên, nhập kho trực tiếp + chống trùng `delivery_ref`, giá bán dự kiến theo lô, điều chỉnh tồn tách `admin_adjustment_qty` và đọc tổng đa sạp.

## Mốc 4 backend: trả hàng cấn nợ trước (`C = min(R, D)`), làm giàu sổ nợ & hồ sơ khách sỉ liên sạp — 04/12/2026

- **Schema & bảo toàn lịch sử (`2026_12_04_030000_add_debt_first_return_settlement_support.php`):**
  - Thêm cột `settlement_policy` (`LEGACY_MANUAL_SPLIT` mặc định cho hồ sơ cũ / `DEBT_FIRST` cho trả hàng mới) vào `return_financial_resolutions`, giữ nguyên toàn bộ 34 FK và toàn bộ chứng từ/sổ cũ.
  - Bổ sung ràng buộc CHECK ở mức MySQL bảo đảm `refund_amount + debt_cancel_amount = return_value`, `account_balance_after = account_balance_before - debt_cancel_amount >= 0`, và `(refund_amount = 0 OR account_balance_after = 0)` — không thể hoàn tiền mặt khi khách vẫn còn nợ tại sạp.
- **Quyết toán trả hàng cấn nợ trước tại quầy không đợi Admin duyệt:**
  - `PreviewSaleReturn` trả khối `debt_first_settlement` (`R`, `D` trước, `C = min(R, D)`, `F = R - C`, `D` sau, `account_version`, `requires_cash_payout`, `beneficiary_kind`, `recipient_reference`), không cho nhập tay cách chia `C/F`, chặn 409 `ACCOUNT_NOT_INITIALIZED` nếu tài khoản khách sỉ chưa xác nhận nợ đầu (không coi thiếu dữ liệu là 0).
  - `SaleCorrectionCommands` + `SaleReturnFinancialService` + `ReturnResolutionPosting::settleDebtFirst()` + `PostReturnDebtCancel` thực hiện nguyên tử trong 1 transaction: kiểm lại `account_version` / preview token (409 `RETURN_ACCOUNT_CHANGED` / `SALE_CORRECTION_CHANGED` khi công nợ biến động đồng thời), chỉ ghi `receivable_entries` (`RETURN_DEBT_CANCEL`) khi `C > 0`, chỉ tạo `refund_obligations` khi `F > 0` (tách biệt **phải hoàn** với **thực chi** — quỹ tiền mặt giữ nguyên tới lúc xác nhận chi), không cấn chéo sạp, cho phép đơn đã thanh toán đủ vẫn cấn vào nợ cũ từ đơn khác tại cùng sạp, và nhân viên có quyền `sales.return` + `payments.view` thực hiện ngay không cần `refund.approve`.
  - Cập nhật chuỗi chứng minh nguồn và đối soát (`ReturnFinancialSourceProof::approvedDebtFirst()`, `ReturnStockSourceProof`, `RefundProgressionProof`, `RefundNotificationSource`) và bảo toàn `VOID` + `RegisterReturnResolution` (`LEGACY_MANUAL_SPLIT`), chặn `ApproveReturnResolution` duyệt lại hồ sơ `DEBT_FIRST`.
- **Tra cứu CRM, báo cáo & hồ sơ khách sỉ liên sạp:**
  - Mở rộng `RefundQuery` (lọc `customer_id`, `sale_id`, `settlement_policy`, `from_at`, `to_at`; trả đủ `debt_before/after`, `debt_cancel_amount`, `refund_amount`, `paid_amount`, `remaining_refund_amount`, `creator/approver`, `sale_code`, `source_code`, `return_lines`) và `RefundReportData` (tách `return_value_total`, `debt_cancel_amount`, `approved_amount`, `actual_paid_amount`, `closing_remaining_amount`).
  - Tạo `ReceivableLedgerEnricher` làm giàu sổ nợ (`CustomerAccountQuery` + `CustomerProfileQuery`) với `actor`, `source_code`, `note`, `sale_id`, `entry_label` (phân biệt rõ **Cấn nợ do trả hàng** với **Thu nợ bằng tiền**), và tạo `CustomerProfileQuery` tổng hợp hồ sơ khách sỉ xuyên sạp theo quyền.
- Kiểm tra thực chạy: PHPStan level 7 **0 lỗi**, Pint **đạt**, `DebtFirstCustomerReturnTest` (**4/4 đạt, 134 assertions** gồm đối soát `crm:reconcile-refunds`, `crm:reconcile-receivables`, `crm:reconcile-inventory`, `CashReconciliation`), cùng `UnifiedDatabaseTest`, `WorkflowTest`, `QueryTest`, `LegacyWorkflowTest` (tổng **16/16 đạt**).
- `marketcrm_dev` sẽ được migrate một lần cùng bộ kiểm chứng + backup SQL sau khi hoàn tất API `/api/office/v1/*` ở Mốc 5.

## Mốc 3 backend: nhân viên 1 sạp, Admin nhập kho trực tiếp, giá bán dự kiến theo lô & điều chỉnh tồn độc lập — 04/12/2026

- **Nhân viên 1 sạp + lịch sử đổi sạp (`StaffSitePolicy`, `IdentityAdministration`, `Access`, `IdentityQuery`):**
  - Thêm migration `2026_12_04_010000_create_user_site_assignment_histories_table.php` và model `UserSiteAssignmentHistory`.
  - Chặn phân công nhiều sạp cho `staff`/`leader` hoặc mọi vai trò có quyền tác nghiệp sạp kể cả khi ghép nhiều vai trò (`STAFF_SINGLE_SITE_REQUIRED`), tự ghi lịch sử đổi sạp (`previous_site_ids`, `new_site_ids`, `changed_by`, `note`, `changed_at`), và thu hồi phiên/token/thiết bị khi giảm sạp.
  - Bổ sung `Access::assertNoMultiSiteStallConflict()` chặn ghi tác nghiệp sạp ở runtime nếu tài khoản single-site cũ chưa có đúng 1 sạp, và tạo `IdentityQuery` phục vụ đọc danh sách/chi tiết sạp, người dùng (kèm lịch sử phân công sạp), vai trò và quyền.
- **Admin nhập kho trực tiếp, giá bán dự kiến theo lô và điều chỉnh tồn độc lập:**
  - Thêm migration `2026_12_04_020000_add_admin_inventory_and_direct_receipt_tables.php` (cho phép `goods_receipts.shift_id`/`business_period_id` null với `receipt_channel = 'OFFICE'`, thêm `delivery_ref` duy nhất theo `(site_id, delivery_ref)`, thêm cột `reason` cho `lot_sale_price_suggestions`, mở rộng `stock_movements_shift_check`, tạo bảng `admin_stock_adjustments` và `admin_stock_adjustment_lines`).
  - Triển khai `PostAdminDirectReceipt` (`handle()` nhập kho trực tiếp không cần ca POS và `receivePlan()` xác nhận kế hoạch nhập từ CRM, chặn nhân viên 1 sạp, chống nhập trùng với Flutter bằng version kế hoạch và `delivery_ref` 409 `GOODS_RECEIPT_DELIVERY_REF_CONFLICT`), đồng thời bổ sung `delivery_ref` vào `ReceiveGoods` của Flutter.
  - Triển khai `PostLotSalePriceSuggestion` và `LotSalePriceQuery` quản lý giá bán dự kiến theo lô có phiên bản, lý do và lịch sử, không chạm đơn đã bán.
  - Triển khai `PostAdminStockAdjustment`, `AdminStockAdjustmentQuery` và `AdminStockAdjustmentStockSourceResolver`: ghi sổ tăng/giảm tồn theo lô (`before_qty`/`delta_qty`/`after_qty`), bắt buộc lý do & ghi chú, bắt buộc `source_basis` khi tăng tồn, chặn lô khác sạp, chặn khi sạp đang kiểm kê `COUNTING`, không sửa đơn bán cũ và tách cột riêng `admin_adjustment_qty` trong báo cáo tồn kho (`StockReportData`, `LedgerClassification`, `ReportLabels`).
- Kiểm tra thực chạy: PHPStan level 7 **0 lỗi**, Pint **đạt**, `SingleSiteStaffTest` + `AdminInventoryOperationsTest` (**7/7 đạt, 69 assertions**), cùng `UnifiedDatabaseTest`, `IdentityAdministrationTest`, `GoodsReceiptsApiTest`, `ReportGoldenFlowTest` (tổng 27/27 ca kiểm thử liên quan đều đạt).
- `marketcrm_dev` chưa áp dụng migration trong mốc này (sẽ migrate cùng đợt sau khi hoàn tất trả hàng cấn nợ trước và tạo backup SQL mới theo `Agent.md`).

## Mốc 2 backend: chặn toàn bộ lệnh ghi điều chuyển hàng giữa các sạp — 04/12/2026

- Đã triển khai `App\Modules\Transfers\Services\InterSiteTransferDisabled` (HTTP `410`, mã `INTER_SITE_TRANSFER_DISABLED`) chặn toàn bộ 19 lệnh ghi/preview điều chuyển, trả nguồn, bù hai đầu ở cả controller API (`TransfersController`, `TransferReturnsController`, `TransferCompensationsController`), các command hub domain (`TransferDraftCommands`, `TransferPostingCommands`, `TransferReturnCommands`, `TransferCompensationCommands`, `TransferPreviews`, `PreviewTransferCompensation`) và lớp sổ kho `PostStockEvent` (6 loại `TRANSIT_SOURCES`).
- Giữ nguyên schema, bảng dữ liệu và các đường dẫn tra cứu lịch sử chỉ đọc (`GET /api/v1/transfers`, `/transfers/{id}`, `/transfer-discrepancies`, `/resolutions/{id}`, `/compensations/{id}`) cùng đối soát tồn kho `crm:reconcile-inventory`. Gỡ `transfers.create` / `transfers.receive` khỏi bộ quyền mặc định của `leader`/`staff` trong `PermissionSeeder`.
- Đã kiểm tra thực chạy: PHPStan level 7 **0 lỗi**, Pint **đạt**, 15/15 ca kiểm thử mới & cập nhật (`IndependentSitesTransferDisabledTest`, `ReportGoldenFlowTest`, `ReminderTest`, `RealStockSourceLifecycleTest`, 325 assertions) **đạt**.
- Database nguồn (`marketcrm_dev`) không thay đổi schema hoặc dữ liệu trong đợt này nên bỏ qua backup SQL.

## Mốc 1 backend thuần: chốt SPA API + xóa sạch giao diện legacy — 04/12/2026

Theo chỉ đạo mới nhất của người dùng (**hoàn thiện backend trước, xóa toàn bộ phần giao diện cũ**, kết nối Vue SPA qua **REST JSON API `/api/office/v1/*`** với xác thực **Sanctum SPA Cookie + CSRF**):

- Đã xóa toàn bộ lớp giao diện legacy trong `backend/`: `app/Livewire/` (147 file), `resources/views|css|js/`, `routes/crm.php`, `routes/*-crm.php`, `routes/settings.php`, `app/Support/Crm/`, `app/Actions/Fortify/`, `app/Providers/FortifyServiceProvider.php`, `app/Concerns/`, `app/Http/Requests/LoginRequest.php`, `app/Console/Commands/InstallFeaturesCommand.php`, `config/crm_ui.php`, `config/fortify.php`, `backend/package.json`, `vite.config.js`, `public/build/`, `tests/Browser/` (181 file), `tests/Frontend/`, các test Feature thuần Livewire/UI và script Dusk trong `scripts/`.
- Đã gỡ các gói Composer cũ (`livewire/livewire`, `livewire/flux`, `livewire/blaze`, `laravel/chisel`, `laravel/fortify`, `laravel/dusk` và phụ thuộc kèm theo, tổng 27 gói), giữ nguyên lõi domain `app/Modules/`, toàn bộ migration, API `/api/v1/*` và hơn 200 file test API/Unit.
- Đã chuyển `RateLimiter::for('login')` vào `AppServiceProvider`, bổ sung `User::hasEnabledTwoFactorAuthentication()` độc lập với Fortify và khắc phục 6 cảnh báo type hẹp mới từ PHPStan 2.4.
- Kiểm tra thực chạy: PHPStan level 7 **0 lỗi**, Pint **đạt**, Unit test **1.040/1.040 đạt** (3.932 assertions), các bộ Feature test API đã rà soát (`UnifiedDatabaseTest`, `CatalogImageTest`, `AuthenticationTest`, `IdentityAdministrationTest`, `IdentityTransactionTest`, `CutoverSurfaceTest`, `LotCostsUiApiTest`, `SaleReturns/ImagesTest`, `ShiftsApiTest`, `InventoryImagesTest`, `TransferObservationsTest`, `MultiSiteReadTest`, `FinanceSurfacesTest`, `QuantityPresentationTest`, `Refunds/QueryTest`) đều **đạt**.
- Database nguồn (`marketcrm_dev`) không thay đổi schema hoặc dữ liệu trong đợt này nên bỏ qua backup SQL và giữ nguyên bộ backup hiện có.
- Tiếp theo: triển khai tuần tự 5 hạng mục nghiệp vụ backend mới (chặn ghi điều chuyển, nhân viên 1 sạp + lịch sử đổi sạp, Admin nhập kho trực tiếp + giá bán dự kiến theo lô + điều chỉnh tồn độc lập, trả hàng cấn nợ trước `C = min(R, D)` + lịch sử đối soát) và bộ endpoint `/api/office/v1/*`.

## KH chốt trả hàng cấn nợ trước, dư hoàn tiền mặt — 04/12/2026

KH đã xác nhận: **trả hàng ưu tiên cấn nợ, phần dư trả tiền mặt; hệ thống ghi lịch sử để CRM quản lý**. Đã cập nhật [quy tắc trả/hoàn](crm-counter-returns.md), plan nghiệp vụ/kỹ thuật/UI, đặc tả Laravel, thiết kế/brief, ma trận kênh, phạm vi Admin/sạp độc lập, Agent/README/prompt, nghiệm thu/rủi ro và kiến trúc. Mục này thay trạng thái trả/hoàn CHO_KH_CHOT của checkpoint trước bên dưới.

Với R là giá trị đúng sản phẩm/kg trả và D là nợ hiện tại đã xác minh của khách tại sạp bán gốc: **C=min(R,D), F=R−C, nợ sau=D−C**. D có thể gồm nợ từ đơn khác tại cùng sạp, không cấn chéo sạp hoặc cap bằng nợ/tiền lúc mua của riêng đơn; không nhập cách chia thủ công. Giữ yêu cầu thao tác Flutter tại sạp, nhân viên có quyền không đợi Admin duyệt thường lệ. Laravel kiểm nguồn/lượng/quyền/sạp/version/khóa/idempotency; CRM Vue quản lý danh sách/chi tiết/lọc/báo cáo và lịch sử đơn/dòng trả, R, nợ trước-C-sau, phải hoàn/đã chi/còn lại, actor/thời điểm/lý do, chứng từ kho/nợ/chi.

Tiền phải hoàn chưa là tiền đã chi: mỗi lần thực giao cần phiếu chi/quỹ và audit; F0 không phiếu chi, C không thu nợ bằng tiền. Giữ cách chia đã ghi sổ và lịch sử cũ, không tự tính lại/duyệt/chi hồ sơ pending; cần thiết kế state/contract/ACL/chuyển tiếp và test mới trước code. Bằng chứng Admin/manual F-C cũ không chứng minh policy debt-first.

**Chỉ cập nhật plan, chưa triển khai runtime**. Giữ Laravel backend · Vue.js CRM · Flutter mobile và các quyết định tích hợp còn mở, giữ bỏ điều chuyển hàng. Baseline B210/278, RW13/46, Flutter0/68,149 dòng nghiệm thu và18 dòng R nguyên trạng ID/tick/status/evidence. [Bằng chứng, kiểm tra và giới hạn](evidence/CRM-return-debt-first-plan-20261204.md).

Không gọi app/API/browser/database hoặc cài dependency; không thay đổi database ứng dụng nên không backup SQL/dọn bộ cũ. Source UI đang dở giữ nguyên ngoài commit tài liệu.

## Chốt stack Laravel–Vue–Flutter; trả/hoàn chờ KH — 04/12/2026

Người dùng xác nhận **Backend Laravel · CRM Vue.js · app mobile Flutter** và yêu cầu **trả hàng/hoàn tiền đợi KH chốt**. Đã tạo [plan kiến trúc hiện hành](architecture-laravel-vue-flutter.md), thay [trạng thái trả/hoàn](crm-counter-returns.md), đồng bộ plan nghiệp vụ/kỹ thuật/UI, đặc tả Laravel, design/brief, ma trận kênh, phạm vi Admin, prompt, nghiệm thu/rủi ro và hướng dẫn repository.

Laravel giữ domain/API/quyền/sạp/FIFO/transaction/ledger; Vue là CRM quản lý văn phòng, Flutter là client tại sạp. Chưa chọn SPA/Inertia, phiên bản/UI kit, auth CRM hoặc cấu trúc repo/deploy. Lộ trình **VUE-01–VUE-06** là kế hoạch mới, chưa có bước được nghiệm thu; phải đối chiếu contract server và review thiết kế mới trước mở rộng UI. Source Livewire/Blade/Flux, demo hướng sáng/xanh trầm và test Dusk cũ chỉ là baseline/tham chiếu, không chứng minh Vue đã triển khai. Không tự tiếp tục code UI đang dở hoặc B20 từ checkpoint cũ.

Trả/hoàn **CHO_KH_CHOT toàn luồng**: actor/kênh, duyệt, nhận/trả một phần, cách tính tiền hoàn/giảm nợ, thời điểm kho–doanh thu–nợ–tiền và trạng thái. Hai phương án Admin duyệt và nhân viên xử lý ngay trước đó đều là lịch sử/dự thảo; không dùng như mặc định hoặc fallback. Không tự approve/post/chi hoặc sửa hồ sơ cũ. Module Admin độc lập vẫn lập plan theo phạm vi đã chốt: quản lý sạp/danh mục/nhân viên một sạp/khách sỉ, nhập kho trực tiếp/giá, tồn gộp/điều chỉnh lịch sử và thống kê/công nợ. Quyết định không điều chuyển giữa sạp vẫn giữ.

**Chỉ cập nhật tài liệu:** không cài Vue/dependency, sửa source/JSON, gọi app/API/browser/database hoặc chuyển runtime. B **210/278**, RW **13/46**, Flutter **0/68**, 149 dòng nghiệm thu và 18 dòng R giữ nguyên làm lịch sử; không tick hoặc lấy DAT cũ làm nghiệm thu kiến trúc mới. Các ghi nhận trả/hoàn và stack trước bên dưới đã được mục này thay thế ở phần liên quan. [Bằng chứng, kiểm tra và giới hạn](evidence/CRM-vue-architecture-plan-20261204.md).

Database nguồn không thay đổi bởi hạng mục này; không backup SQL hoặc dọn bộ cũ. Source UI đang dở tiếp tục giữ ngoài commit tài liệu.

## Trả hàng ngay tại sạp, không chờ Admin — 04/12/2026

Người dùng chỉ rõ khách thường trả hàng ngay tại sạp nên không thể đợi Admin duyệt. Đã cập nhật [luồng trả/hoàn tại sạp](crm-counter-returns.md): nhân viên có quyền trên Flutter chọn từng sản phẩm/kg của đơn gốc, nhận toàn bộ hoặc một phần, xác nhận tiền hoàn/giảm nợ và chi ngay tại sạp bán gốc. CRM xem hồ sơ/kết quả/lịch sử, audit và sửa sai quản lý riêng; không có queue duyệt thường lệ hoặc POS/chi tiền hộ. Ví dụ Su su 200.000đ + cà chua 300.000đ, trả Su su thì chỉ xử lý 200.000đ; đơn gốc và phần cà chua giữ nguyên.

Giữ chính sách tiền hiện có: phần đã thanh toán được hoàn, phần thực còn nợ được giảm; nhân viên được cấp quyền xác nhận F/C có căn cứ tại sạp thay Admin, F+C bằng giá trị trả. Đợt này đổi người/kênh xác nhận, không tự áp chính sách cấn nợ trước/chia tỷ lệ/phân bổ thu nợ cộng dồn vào đơn; chính sách tự động khác nếu có sẽ cập nhật riêng. Phê duyệt sửa phiếu thu/hoàn dư do sửa sai quản lý vẫn riêng. Thiếu quyền/nguồn/phiên bản/lượng/nợ/quỹ hoặc ca khóa không được bỏ guard để ghi thành công.

Đã đồng bộ plan nghiệp vụ/kỹ thuật/UI, đặc tả Laravel, ma trận kênh, phạm vi Admin, prompt/thiết kế/hướng dẫn và overlay nghiệm thu/rủi ro. Hồ sơ duyệt cũ phải audit/chuyển tiếp riêng; không auto-approve, tự giảm nợ hoặc chi. **Chỉ cập nhật tài liệu, chưa code/kiểm runtime**; giữ baseline B **210/278**, RW **13/46**, Flutter **0/68**, 149 dòng nghiệm thu và 18 dòng R lịch sử, không tick hoặc lấy DAT cũ làm kết quả luồng mới. [Bằng chứng và phần phải triển khai](evidence/CRM-counter-returns-plan-20261204.md).

Không gọi ứng dụng/API/browser/database và không thay đổi database nguồn; không backup SQL/dọn bộ cũ. Source UI đang dở được giữ ngoài commit tài liệu.

## Sạp độc lập, bỏ điều chuyển hàng — 04/12/2026

Khách hàng xác nhận **sạp nào nhập/tồn/bán tại sạp đó, không chuyển hàng giữa sạp**. Đã cập nhật [phạm vi sạp độc lập](crm-independent-sites.md), plan nghiệp vụ/kỹ thuật/UI, đặc tả Laravel, ma trận kênh, prompt, thiết kế và overlay nghiệm thu/rủi ro. Bỏ tạo/xuất/nhận chuyển, TRANSIT, hao hụt vận chuyển giữa sạp, trả nguồn và bù hai đầu ở CRM, Flutter, API và tác vụ nền; bỏ cả ngoại lệ Admin close/apply. Danh mục sản phẩm/NCC/khách sỉ vẫn chung; phiếu nhập/lô mới và FIFO bán thuộc từng sạp. Tồn gộp một dòng sản phẩm/sạp và thống kê tổng giữ nguyên, tổng hệ thống không thành kho dùng chung.

Giữ Admin quản lý sạp/danh mục/nhân viên một sạp/khách sỉ, nhập kho trực tiếp, giá theo sản phẩm/lô, điều chỉnh tồn có lịch sử/ghi chú và thống kê/công nợ. Điều chỉnh không được giả lập giảm sạp A/tăng sạp B để chuyển hàng. Nhập NCC, khách trả tại sạp bán, HOLD/SELLABLE cùng sạp, hao hụt/kiểm kê và bàn giao tiền vẫn có phạm vi riêng.

**Chỉ cập nhật plan, chưa sửa hoặc nghiệm thu runtime.** Khi triển khai cần rà toàn bộ writer cũ ở web/API/job/import/retry, chặn phát sinh điều chuyển ở mọi actor, kiểm source site của lô/tồn/FIFO và audit dữ liệu điều chuyển/TRANSIT đang có trước rollout. Không tự xóa, zero, nhận, đóng hay bù hồ sơ cũ. Kết quả/bảng/contract cũ giữ làm lịch sử, không là chỉ dẫn phục hồi tính năng đã bỏ. Các ghi nhận trước bên dưới có phạm vi tại thời điểm đó và được quyết định mới này thay thế ở phần điều chuyển.

Giữ nguyên ID/thứ tự/trạng thái B **210/278**, RW **13/46**, Flutter **0/68**, 149 dòng nghiệm thu và 18 dòng rủi ro lịch sử. Đây là baseline cũ, không là mẫu số hoặc tỷ lệ hoàn thành tính lại cho phạm vi mới; không tick thêm từ sửa tài liệu. Ma trận nghiệm thu hiện hành phải áp overlay bỏ ca chuyển và thêm ca cô lập sạp/từ chối writer cũ trước khi triển khai.

Kiểm tĩnh, review chéo và giới hạn được ghi ở [bằng chứng cập nhật plan](evidence/CRM-independent-sites-plan-20261204.md). Không gọi ứng dụng/API/browser/database, không thay đổi database nguồn và không backup SQL/dọn bộ cũ. Phần source UI đang dở giữ nguyên ngoài commit tài liệu.

## Chốt nghiệp vụ Admin CRM — 04/12/2026

Người dùng chốt [phạm vi Admin](crm-admin-scope.md): tạo/quản lý sạp, sản phẩm, nhà cung cấp, nhân viên một sạp và khách sỉ; thống kê sản phẩm/đơn hàng/dòng tiền; phiếu nhập, giá vốn/giá bán dự kiến theo sản phẩm/lô; tồn kho và công nợ/lịch sử ghi-trả nợ. Đã trả lời rõ **Admin được nhập kho trực tiếp trên CRM**. Admin cũng được điều chỉnh tồn bằng phiếu có số trước/sau/chênh lệch, actor/thời gian, lý do và ghi chú; giữ ledger/history. Bốn sạp là phạm vi ban đầu, không là giới hạn tạo mới.

Đã cập nhật ma trận, quy định Agent, plan/đặc tả kỹ thuật/UI, prompt và tiêu chí nghiệm thu/rủi ro. Các điều khoản cấm toàn bộ nhận hàng web trong đợt trước chỉ còn là lịch sử. Bán/thu khách/chi hoàn/kiểm kê tại sạp/mở-chốt ca vẫn thuộc Flutter. Giá dự kiến không sửa giá đơn cũ; công nợ vẫn cộng dồn theo khách/sạp, phân biệt tiền hàng, tiền thu và nợ hiện tại.

Đối chiếu source chỉ đọc xác định phần cần triển khai: `user_sites`/Identity hiện hỗ trợ nhiều sạp; ReceiveForm đang field-only; InventoryAdjustment/proof hiện gắn kiểm kê/chốt, chưa phải điều chỉnh Admin độc lập. Cần thiết kế mốc ghi sổ quản lý, phân công một sạp, guard Admin, chống nhập trùng CRM–Flutter và nguồn/ledger/báo cáo điều chỉnh trước khi nối UI. **Chưa code hoặc nghiệm thu yêu cầu mới**, giữ B **210/278**, RW **13/46**, Flutter **0/68** và 149 dòng nghiệm thu lịch sử. Phần UI đang dở tiếp tục được giữ ngoài commit tài liệu.

Kiểm tra tài liệu/IDs/trạng thái/liên kết/diff và review chéo được ghi trong [bằng chứng cập nhật Admin](evidence/CRM-admin-scope-plan-20261204.md). Không gọi ứng dụng hoặc database, không thay đổi schema/dữ liệu nguồn, không backup SQL/dọn bộ cũ.

## Rà soát plan: CRM là hệ thống quản lý — 04/12/2026

Theo yêu cầu khách hàng được người dùng cập nhật, chuyển ưu tiên từ triển khai UI sang rà soát phạm vi. CRM phục vụ văn phòng: thống kê tổng, tra cứu, danh mục, kế hoạch, đối soát và quyết định quản lý. Nhận/bán/thu/chi/cân/xuất/giao nhận/mở và chốt ca thuộc Flutter/API. CRM không có POS hoặc ngữ cảnh sạp thao tác chung; chỉ lọc sạp tại trang và chọn sạp có căn cứ trong biểu mẫu quản lý. Tồn chính tiếp tục gộp sản phẩm/sạp, lô nằm trong chi tiết.

Đã thống nhất [ma trận kênh](crm-office-workflow.md), plan nghiệp vụ, checklist kỹ thuật, đặc tả Laravel, plan UI, prompt bàn giao, nghiệm thu và rủi ro. Giữ các lệnh quản lý hợp lệ: tồn/nợ đầu, kế hoạch nhập, giá vốn, sửa tài chính, duyệt kiểm kê/quỹ, đóng phần trả điều chuyển, lập/áp/hủy hồ sơ bù và xác nhận/hủy phiếu nộp quản lý theo ACL. Đổi tiêu chí web tác nghiệp cũ thành web đọc/quản lý + từ chối lệnh ngoài kênh; chứng minh nghiệp vụ tại sạp bằng action/API và nghiệm thu giao diện riêng trên Flutter.

Checkpoint giữ **B 210/278, RW 13/46, Flutter 0/68**; không thêm tick từ việc chỉnh plan. G-KHO/G-CRM và các số test ở mục cũ là kết quả lịch sử tại revision đã chạy, không tự nghiệm thu toàn bộ UI/kênh hiện tại. Phần UI đang dở trong worktree giữ nguyên, chưa nghiệm thu và không nằm trong commit rà soát này. Mục foundation bên dưới là checkpoint trước khi chuyển ưu tiên, không phải lệnh tiếp tục triển khai tự động.

Hạng mục này chỉ sửa tài liệu; kiểm diff, liên kết nội bộ, mã/trạng thái checklist và tính nhất quán phân luồng. Không chạy ứng dụng, API, browser hoặc lệnh database; không thay đổi database nguồn, không backup SQL và không dọn bộ backup cũ. [Bằng chứng và phần cần kiểm khi triển khai](evidence/CRM-management-scope-plan-review-20261204.md).

## Viết lại CRM — foundation và tồn gộp, 04/12/2026

Đã khóa [DESIGN.md](../DESIGN.md) sau bộ năm prototype và review desktop/mobile/dark; tạo shell, nhóm menu theo nhiệm vụ, token/theme và component office riêng. Resolver server chọn đúng view/shell, mỗi request một bundle, full navigation ở ranh giới cũ/mới. Pilot tồn kho có một dòng sản phẩm/sạp, cộng lô trước paginate, tổng toàn bộ kết quả lọc và chi tiết lô/FIFO/lịch sử; giữ decimal, as_of và ACL. Định dạng Việt Nam dùng chuỗi chính xác.

RW **13/46**; B **210/278**, Flutter **0/68** giữ nguyên. UI mới hiện bật trong sandbox, chưa chuyển mặc định toàn CRM. Kế hoạch nhập, duyệt kiểm kê và chi tiết phiếu thu đang triển khai; overview, gallery đầy đủ, runtime matrix toàn bộ và các wave còn lại chưa đóng.

Kết quả foundation: inventory35tests/375assertions; presentation4/52; office guards/signed snapshot6/69; native2tests/421assertions và117ảnh vai trò/theme/viewport; prototype96render checks. Build/Pint/PHPStan đạt. Hallmark CSS do dự án sở hữu0FAIL/REFLEX/WARN; entry còn11finding từ vendor Flux đã override runtime, render tier không chạy do thiếu Puppeteer. Không gọi đó là Hallmark render PASS hay audit WCAG toàn sản phẩm. [Bằng chứng và giới hạn](evidence/CRM-office-foundation-20261204.md).

Nguồn localhost3306/MySQL8.4.13 có canonical `c920976651adf8fa805d3d5d67e681286319776aa0338e804f58748b12bd92d4` giống trước/sau hạng mục. Chỉ cache/sessions đã khác backup từ đầu lượt; công việc này không ghi nguồn, không cần SQL mới. Test/browser dùng sandbox13316 riêng.

## Thiết kế tồn kho gộp theo sản phẩm tại sạp, 04/12/2026

Theo phản hồi người dùng, danh sách tồn chính dùng một dòng cho `(site_id, product_id)`, cộng các lô; 100+100 kg thành **Tồn 200 kg**. Lô/FIFO/lịch sử nằm trong chi tiết. Đã cập nhật plan/brief, ảnh demo v2, prompt và manifest; [xem demo](crm-ui-rebuild/concepts/20261204/README.md), [bằng chứng](evidence/CRM-stock-grouped-design-20261204.md). Read model khi triển khai phải gộp trước paginate, giữ quyền/decimal/as-of, tách HOLD và không cộng TRANSIT vào tồn tại sạp.

Đây là chốt thiết kế và sửa ảnh, chưa sửa query hoặc UI đang chạy; RW3/46, B210/278, Flutter0/68 giữ nguyên. Đã kiểm ảnh/file/tổng minh họa/link/diff; không gọi ứng dụng/database, không backup SQL.

## Ba ảnh demo CRM để xem trước, 04/12/2026

Đã tạo [3 ảnh desktop riêng](crm-ui-rebuild/concepts/20261204/README.md) theo yêu cầu: tổng quan, tồn kho, duyệt kiểm kê; built-in `image_gen`, cùng hướng sáng/tinh gọn/xanh trầm. Mỗi ảnh 1568×1003, có nhãn dữ liệu minh họa; lưu prompt, SHA-256 và giới hạn trong manifest. Đã xem ảnh và kiểm file/JSON/link/diff, [bằng chứng](evidence/CRM-ui-concepts-20261204.md). Chưa có phê duyệt, chưa code giao diện hoặc khóa thiết kế; RW giữ3/46, B giữ210/278, Flutter0/68. Chỉ bổ sung ảnh/tài liệu, không gọi ứng dụng hay database; không backup SQL.

## Kế hoạch viết lại toàn bộ frontend CRM, 04/12/2026

Người dùng yêu cầu giao diện CRM hiện đại, chuyên nghiệp và viết lại toàn bộ phần trình bày, đã chọn **sáng, tinh gọn, xanh trầm**. Đã lập [kế hoạch RW00–RW11](../PLAN_VIET_LAI_GIAO_DIEN_CRM.md), [design brief](crm-ui-rebuild/design-brief.md) và [inventory source](crm-ui-rebuild/inventory.json): 147 GET web/160 Blade, gồm 103 livewire Blade. Metadata route được kế thừa từ inventory đã commit sau khi xác nhận file đăng ký không đổi; phân loại source gồm URL bị chặn và decision hỗn hợp, không gọi toàn bộ 137 mẫu UI là màn văn phòng hoạt động.

Đã hoàn thành **3/46 mục RW** (audit, kế hoạch, brief), **0 màn UI mới đã triển khai**. Plan bao gồm shell/điều hướng mới, component/template mới, 5 pilot văn phòng, mọi module/auth/error, QA và thu hồi UI cũ theo wave. Đợt UI00–UI16 45/45 giữ làm lịch sử. B01–B25 giữ **210/278**, Flutter **0/68**. Điểm tiếp tục của yêu cầu UI: **RW00.03**; Flutter riêng vẫn B20.01.

Chỉ sửa tài liệu/metadata; không boot ứng dụng, gọi web nguồn hoặc query/ghi database. Không thay runtime source, chưa chạy build/test/render của UI mới; kiểm tra của mốc này là tính nhất quán kế hoạch, inventory, link và diff, ghi tại [bằng chứng](evidence/CRM-ui-rebuild-plan-20261204.md). Database không thay đổi do công việc này, không backup SQL hoặc dọn backup cũ.

Căn cứ [plan nghiệp vụ1.9](../PLAN_CRM_FLUTTER.md) và [checklist kỹ thuật1.6](../PLAN_KY_THUAT_CRM_FLUTTER.md). Cập nhật 03/12/2026: **B01–B19 hoàn tất local; G-KHO và G-CRM DAT**. Flutter0/68 chưa bắt đầu; G-APP chưa đạt.

## Tách CRM văn phòng và tác nghiệp Flutter — 04/12/2026

CRM chỉ phục vụ quản lý, tra cứu tổng và phê duyệt tại văn phòng theo [ma trận phân luồng](crm-office-workflow.md). Đã bỏ menu/nút bán, thu tiền, nhận/xuất thực tế, nhập số cân và mở/chốt ca. URL cũ, lệnh Livewire từ snapshot cũ, retry và upload tác nghiệp đều bị chặn tại máy chủ. Giữ biểu mẫu quản lý/kế hoạch, duyệt kiểm kê/quỹ, đối soát, sửa phiếu thu và tài chính trả/hoàn; domain action, quyền nghiệp vụ và API cho Flutter không thay đổi.

Hồi quy theo phạm vi đạt **280 Feature/API khác nhau, 3750 assertions** và **38 browser khác nhau, 973 assertions**; số liệu lấy kết quả cuối theo ID, không cộng trùng rerun. Build, Pint toàn repository, PHPStan toàn source0lỗi và diff check đạt. Đã kiểm desktop/tablet/điện thoại, tổng và bộ lọc trong quyền, lệnh ngoài kênh và luồng phê duyệt còn được phép. Các lỗi fixture/harness và lượt chạy lại được ghi riêng, không gọi đây là full-suite backend hoặc toàn bộ ma trận UI16. [Bằng chứng, ảnh và kết quả từng ID](evidence/CRM-office-channel-20261204.md).

Database nguồn MySQL8.4.13/localhost:3306 khớp canonical của backup đã xác minh `marketcrm_dev-20261204T041138Z.sql`, không thay đổi schema/dữ liệu; không tạo SQL mới hoặc dọn bản cũ. Sandbox MySQL9.6.0/13316 và HTTP/browser thử đã dừng sau kiểm chứng. Đã đồng bộ plan/checklist và tài liệu bàn giao theo kênh mới; giữ210/278, backend/API/CRM quản lý210/210 local, Flutter0/68. Flutter chưa triển khai; không suy app đã hoạt động từ các kiểm thử server này.

## CRM xem tổng, bỏ bộ chọn sạp chung — 04/12/2026

Theo yêu cầu mới, đã bỏ luôn bộ chọn sạp khỏi header/sidebar và xóa phụ thuộc `crm.site_id` trong production source. CRM mặc định tổng các sạp trong quyền xem; cần xem riêng thì lọc tại từng trang. Lệnh ghi chọn sạp cục bộ trong biểu mẫu hoặc lấy sạp từ chứng từ nguồn, giữ khóa nội dung/request key/pending và kiểm quyền hiện tại. Đã cập nhật toàn bộ kho, bán, nhập, ca, điều chuyển, tài chính và ảnh danh mục; sạp chưa mở ca trả lỗi ngay tại trường kiểm kê.

Build/Pint và PHPStan toàn bộ source đạt; Core có 544 tests khác nhau đạt sau khi sửa slot Catalog và chạy lại nhóm UI. Feature điều chuyển 150 tests/2598 assertions và nhóm 17 file tài chính/báo cáo 82 tests/1194 assertions đạt. Browser kho/điều chuyển đạt 13/481; tổng cộng 40 browser tests khác nhau đạt, gồm tra cứu và tài chính, sau khi sửa các helper chọn sạp cục bộ. [Bằng chứng, ảnh và kết quả từng lượt](evidence/CRM-aggregate-filters-20261204.md). Nguồn không thay đổi trong hạng mục; chỉ `sessions` khác backup trước nên đã backup trạng thái chưa được bao phủ, restore riêng và kiểm toàn bộ canonical/446 FK/206 CHECK thành công. Bộ mới `marketcrm_dev-20261204T041138Z.sql`; chỉ dọn bộ cũ sau xác minh. Checklist giữ 210/278, CRM 210/210, UI 45/45, Flutter 0/68.

## Bỏ cụm thông tin ca trên header — 04/12/2026 (mốc trước)

Theo yêu cầu người dùng, đã bỏ hàng Sạp thao tác/Đổi sạp/Kỳ ca/Ca tại điểm/Chế độ khỏi header. Desktop không còn topbar; tablet/mobile chỉ giữ nút mở menu và hộp thư. Bộ chọn sạp chuyển gọn xuống cuối sidebar để các form ghi vẫn có ngữ cảnh sạp; giữ xác nhận đổi sạp, kiểm quyền và chống đổi sạp khi đang xác nhận giao dịch. Kỳ/ca/chế độ vẫn có tại màn nghiệp vụ. Sidebar có vùng menu cuộn riêng và không che bộ chọn sạp/tài khoản.

Build/Pint và feature IdentityUi + DocumentListScope 19 tests/140 assertions đạt; browser Bootstrap/B03/OpeningAndShift/TwoSiteRead/CostsReports 10 tests/265 assertions đạt. Sau khi chốt vùng cuộn sidebar, chạy lại Bootstrap/B03 đạt 6 tests/93 assertions, gồm đổi sạp tại 768×1024 và 390×844. [Bằng chứng và kết quả cuối](evidence/HEADER-context-removal-20261204.md). Chỉ fingerprint `cache`/`sessions` của nguồn khác backup gần nhất; không ghi nghiệp vụ hoặc migrate/seed nguồn trong hạng mục UI. Backup `marketcrm_dev-20261204T035743Z.sql` đã restore riêng, khớp canonical và đạt 446 FK/206 CHECK; chỉ dọn bản cũ sau xác minh. Checklist giữ 210/278, UI 45/45, Flutter 0/68.

## Đổi mật khẩu toàn bộ tài khoản local — 04/12/2026

Theo yêu cầu người dùng, đã đổi mật khẩu của cả 9 tài khoản trong `marketcrm_dev` bằng model User, trong một transaction; từng tài khoản có mã băm riêng và cả 9 mật khẩu mới được xác minh thành công. Luồng thu hồi truy cập của ứng dụng đã chạy; sau đổi không còn phiên, token, thiết bị hay đăng ký push đang hoạt động của các tài khoản này. Đối chiếu trước/sau chỉ bảng `users` thay đổi; schema, tên đăng nhập, trạng thái, vai trò, điểm và dữ liệu nghiệp vụ giữ nguyên. Không ghi mật khẩu rõ vào tài liệu hoặc Git.

Kết nối thực tế tại lượt này là localhost:3306/MySQL 8.4.13, 118 bảng/279 dòng/29 migration. Backup `marketcrm_dev-20261204T033628Z.sql` đã restore riêng, khớp toàn bộ canonical và đạt 446 FK/206 CHECK, không orphan hoặc vi phạm; nguồn không đổi trong lúc backup/kiểm chứng. Chỉ sau xác minh mới dọn bộ SQL/manifest cũ. [Bằng chứng](evidence/USERS-password-reset-20261204.md), [backup hiện hành](../backups/database/README.md). Checklist giữ 210/278, CRM 210/210 local và Flutter 0/68.

## PHP CLI và Composer dùng PHP 8.4 — 04/12/2026

Đã chuyển junction PHP mặc định của FlyEnv từ 8.3.30 sang 8.4.28; `php -v` và `composer --version` xác nhận PHP 8.4.28. Composer 2.8.1 giữ nguyên; `composer validate --strict --no-check-publish`, toàn bộ 21 yêu cầu trong `composer check-platform-reqs` và `php artisan --version` đều đạt. Không sửa dependency hoặc lockfile. [Bằng chứng và nguyên nhân](evidence/PHP-CLI-Composer-20261204.md). Checklist giữ 210/278, CRM 210/210 local, Flutter 0/68; database không thay đổi, không backup SQL.

## Sửa hồ sơ và xác nhận mật khẩu, 04/12/2026

Sửa validator hồ sơ nhận ID chuỗi và component passkey còn dựng URL khi tính năng tắt. Hai lỗi được phát hiện bằng thao tác/HTTP thật trong UI14, tách commit khỏi giao diện.5 test/57 assertions, Pint/PHPStan đạt; unique email và yêu cầu xác nhận mật khẩu vẫn giữ. [Bằng chứng](evidence/AUTH-account-guards-20261204.md). Checklist nghiệp vụ210/278 giữ nguyên; database nguồn không đổi, không backup SQL.

## Hoàn thành refactor giao diện CRM, 04/12/2026

Đã hoàn thành45/45 hạng mục [UI00–UI16](../PLAN_REFACTOR_GIAO_DIEN_CRM.md), đồng bộ Soft Minimalism xanh sage cho toàn CRM. Inventory cuối147 route/162 view-component, khung toàn chiều rộng, form gọn theo nhiệm vụ, theme sáng/tối/theo thiết bị, đủ nhóm kho–nhập–bán–công nợ–quỹ–báo cáo và tài khoản/auth/trang lỗi. Giữ contract/quyền/ledger, tính năng auth đang tắt và mẫu đăng nhập đã chốt. [Hướng dẫn giao diện](ui-guide.md), [biên bản UI16](evidence/UI16-final-review-20261204.md); bằng chứng từng nhóm nằm trong plan.

Đợt chốt đạt Unit1041/3940, feature UI/auth/quyền224/2382, native browser51 ca cuối/1469 và ma trận1/388 với117 ảnh. PHPStan0/Pint/build, hook155 view,22 cặp màu và OpenAPI207/207 đạt local. Các lượt lỗi/rerun và broad DDL dừng giữa chừng được ghi riêng, không tính là full-suite PASS. CI tự động vẫn tạm dừng, production chưa triển khai/kiểm. Checklist nghiệp vụ210/278, CRM210/210 local và Flutter0/68 giữ nguyên.

Nguồn chỉ khác fingerprint dòng `sessions` so backup trước; các bảng nghiệp vụ không đổi. Đã tạo `marketcrm_dev-20261204T021637Z.sql`, restore riêng khớp canonical/schema/data/constraints,446FK/206CHECK và sáu lệnh chỉ đọc đạt. Chỉ dọn bộ SQL/manifest cũ sau xác minh thành công, giữ bộ mới nhất theo Agent.md. Không seed/migrate/giao dịch trên nguồn trong refactor. [Backup hiện hành](../backups/database/README.md).

## Mốc lập kế hoạch refactor giao diện CRM, 04/12/2026

Mốc lịch sử trước triển khai; kết quả hiện hành xem UI16 bên trên. Đã lập [plan UI00–UI16](../PLAN_REFACTOR_GIAO_DIEN_CRM.md) theo Soft Minimalism và phong cách đăng nhập/trang lỗi đã chốt. Kiểm kê router thực và155 Blade:137 mẫu route UI,8 tài nguyên/tải xuống,1 endpoint hỗ trợ,1 redirect; toàn bộ147 bản ghi đã có phase phụ trách. Có định hướng token/component,17 giai đoạn, ma trận nghiệp vụ, gate nghiệm thu và quy trình hoàn tác. UI00.01 hoàn thành kiểm kê source; bước tiếp theo UI00.02 chụp baseline theo vai trò trên sandbox. Chưa triển khai refactor UI nghiệp vụ; checklist B01–B25 giữ210/278. Metadata chạy với0 query, không thay database ứng dụng, không backup SQL.

## Sửa Debugbar local — 04/12/2026

Đã xác nhận `.env` đúng nhưng cache package discovery thiếu provider Debugbar; không có route `_debugbar`. Chạy lại `artisan package:discover` bằng PHP8.4.28 khôi phục đủ năm route. GET `/login` trả200 và chứa mã khởi tạo Debugbar; CSS113549bytes và JavaScript194735bytes đều200. Lệnh `php` trên PATH dùng8.3.30, bị Composer platform check chặn, nên hướng dẫn vận hành yêu cầu chọn đúng PHP8.4. Không sửa source nghiệp vụ hoặc dependency; checklist giữ210/278. HTTP kiểm tra có ghi phiên khách, vì vậy cập nhật SQL/manifest và chỉ dọn bộ cũ sau khi khôi phục riêng đạt. [Bằng chứng và kết quả backup](evidence/DEBUGBAR-20261204.md).

## Thiết kế lại đăng nhập cho người quản lý sạp chợ, 04/12/2026

Đã bổ sung giao diện lỗi404/403/500/503 với tông xanh, minh họa quầy chợ, thông báo tiếng Việt và điều hướng về trang chủ. Layout có CSS riêng trong HTML, không cần Vite/Livewire hoặc truy vấn database; hỗ trợ sáng/tối và điện thoại. Build/Pint,28 trường hợp bố cục (4 trang×7 viewport),4 mã HTTP/JSON, bàn phím, tương phản và503 bảo trì prerender riêng đều đạt. Giữ Retry-After và API error envelope; không hiển thị exception nội bộ. [Ảnh và kết quả trang lỗi](evidence/ERROR-PAGES-design-20261204.md). B03.05 bổ sung bằng chứng; checklist210/278 giữ nguyên. Database ứng dụng không đổi, không backup SQL.

Đã sửa mô tả trên layout xác thực chung thành “Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống.”, áp dụng cho đăng nhập và quên mật khẩu. Hướng dẫn xin tài khoản chuyển sang liên hệ quản trị viên để cấp quyền truy cập. Pint và kiểm tra source đạt; đây là sửa nội dung hiển thị, không thay logic phân quyền hoặc database, không backup SQL.

Màn `/forgot-password` đã đồng bộ bố cục Soft Minimalism, form420px, xanh lá và minh họa quầy chợ hiện hành. Có hướng dẫn email, trạng thái đang gửi/thành công/lỗi, chặn gửi lặp và đường quay về đăng nhập. Build/Pint và WebDriver7 viewport cùng8 kiểm tra tương tác đạt; kiểm tra POST Fortify trên SQLite dùng riêng, mailer=array, tạo token và chặn gửi lại trong thời gian chờ. [Ảnh và bằng chứng quên mật khẩu](evidence/FORGOT-PASSWORD-design-20261204.md). Database ứng dụng không đổi, không backup SQL; giữ checklist210/278.

Đăng nhập có bố cục toàn chiều rộng, màu xanh lá, minh họa quầy chợ hòa nền và nội dung hàng hóa/công nợ/thu chi. Điều chỉnh theo ảnh phản hồi: thu form về420px, phóng minh họa theo phần trống bên trái, bỏ ba mục tính năng dưới ảnh. Build/Pint và WebDriver7 kích thước320–2560px đạt, kiểm tra bàn phím, hiện mật khẩu, ghi nhớ và khôi phục mật khẩu; desktop/laptop không cần cuộn. Điện thoại ưu tiên form; nhãn, hiện mật khẩu và lỗi xác thực dùng tiếng Việt. Giữ luồng xác thực và các kiểm tra quyền hiện hành. Đã bổ sung bằng chứng vào B03.02, không thay tổng checklist210/278. [Ảnh và kết quả kiểm tra](evidence/LOGIN-design-20261204.md). Database ứng dụng không thay đổi, bỏ qua backup SQL.

## Thống nhất một schema database — 04/12/2026

Đã bỏ lựa chọn core/full khỏi config, provider, service bindings, route/menu, worker kiểm thử và script vận hành. Mọi lần `artisan migrate` đều nạp 29 migration; schema gồm đủ 118 bảng kho và tài chính. Giữ nguyên nội dung migration đã áp dụng và dữ liệu `marketcrm_dev`; các bản ghi STOCK_ONLY cũ vẫn giữ ý nghĩa nghiệp vụ. `CRM_PAYMENTS_ENABLED` mặc định true, chỉ là công tắc tạm dừng lệnh ghi tiền.

Unit1039/3928, focused93/1154 và races42/1517 đạt; PHPStan0/Pint/build/OpenAPI207 đạt. Backup schema chung đã restore riêng và khớp nguồn,446FK/206CHECK đạt. Workflow chỉ chạy thủ công, còn một job backend và một job browser, không còn matrix schema. [Biên bản và kết quả kiểm tra hiện hành](evidence/DATABASE-single-schema-20261204.md). Checklist 210/278, CRM 210/210 local và Flutter 0/68 giữ nguyên.

## Tạm dừng CI/CD tự động — 04/12/2026

Theo yêu cầu người dùng, workflow CRM chỉ giữ workflow_dispatch, bỏ trigger push/pull_request. Commit Git và mở PR không tự chạy pipeline; có thể chạy thủ công khi cần. [Bằng chứng](evidence/CI-paused-20261204.md). Lỗi CI lịch sử không được đổi thành PASS. Ứng dụng đã thống nhất schema duy nhất; xem biên bản bên trên. Checklist vẫn 210/278. Database không có thao tác ghi trong hạng mục này.

## Database đang dùng đã nâng đầy đủ chức năng — 04/12/2026

Đã chuyển `marketcrm_dev` trên FlyEnv3306/MySQL9.6.0 sang **full**, bật `CRM_PAYMENTS_ENABLED=true`: **118 bảng/304 dòng/29 migration**. Sáu forward migration và11permission/11grant bổ sung cho manager;88bảng cũ giữ nguyên từng dòng/từng cột, tài khoản/mật khẩu/quyền cũ và kho không đổi. Năm reconcile và446FK/206CHECK đạt; CRM đã mở lại, health200 và các route tiền hiện diện. Targeted79ID/973assertions đạt theo kết quả cuối sau khi chạy lại nhóm HTTP bị bảo trì chặn trong storage riêng. [Biên bản, giới hạn và inventory](evidence/DATABASE-full-upgrade-20261204.md).

Tại mốc nâng, backup [marketcrm_dev-20261203T165940Z.sql](https://github.com/phamtuyennasani/MarketCRM/blob/d197ed42c9eb663642d8ca46176e4e09e385bc97/backups/database/marketcrm_dev-20261203T165940Z.sql) cùng manifest đã restore riêng và so canonical khớp; nguồn hậu kiểm khớp backup. Chỉ giữ bộ mới nhất sau xác minh; core cũ tham chiếu commit178daa5. File cấu hình private, các file người dùng đang xóa và dữ liệu nghiệp vụ cũ được giữ nguyên. Checklist vẫn210/278, app0/68; trạng thái CI trước đó không được suy là đã đạt từ kiểm tra local này.

## Rà soát mức hoàn thành và CI — 03/12/2026

Kiểm đếm thực tế vẫn **210/278**: CRM/API B01–B19 210/210 đã nghiệm thu local, Flutter B20–B25 0/68; bảng nghiệp vụ CRM/API 139 DAT/10 KAD. CRM đang chạy tại `marketcrm.local`, health200; database hiện tại là core, chưa bật payments. **CI remote KHONG_DAT**: lượt mới nhất `47078600806` có backend core/full lỗi kiểm PHP8.4.27 so với runtime8.4.28, browser full không có test được chạy; browser core đạt. Lượt rà UI local 273 ID bị guard chặn sau khi môi trường test bị xóa trong lúc người dùng chỉnh dự án; chưa có lượt mới PASS và không sửa thay đổi của người dùng. [Biên bản rà soát](evidence/CRM-completion-audit-20261203.md). Cần hoàn tất CI và cấu hình test trước khi khẳng định kiểm tra trên source hiện tại đã đạt; điểm app tiếp theo vẫn B20.01.

Database phát sinh phiên Chrome mới trong hoạt động người dùng. Đã backup snapshot nguồn đang dùng thành `marketcrm_dev-20261203T163943Z.sql`/marketcrm_dev-20261203T163943Z.manifest.json: 88 bảng/276 dòng/23 migration, restore riêng và 238 FK/137 CHECK đạt. Chỉ sau xác minh mới dọn các bộ SQL/manifest cũ, giữ bộ mới nhất; link lịch sử chuyển về commit9279920. Không áp migration hoặc bật payments.

## Cập nhật database FlyEnv từ snapshot mới nhất — 03/12/2026

Đã khôi phục `marketcrm_dev-20261203T093506Z.sql` vào database đang dùng `marketcrm_dev` trên FlyEnv MySQL 9.6.0/localhost:3306, giữ profile core. Trước ghi đã tạo và khôi phục thử bản dự phòng local; snapshot mới cũng được kiểm chứng riêng. Sau cập nhật: 88 bảng/275 dòng/23 migration, cả 88 fingerprint schema/dữ liệu khớp manifest, 238 FK và 137 CHECK đạt, đối soát kho không lệch. Database xác minh/credential tạm đã dọn và ứng dụng thoát bảo trì. Dùng lại SQL/manifest đã bao phủ đúng trạng thái mới, không tạo snapshot trùng hoặc dọn bản cũ. [Biên bản và lệnh thực chạy](evidence/RESTORE-FlyEnv-latest-20261203.md). Tổng checklist giữ 210/278; tiếp B20.01.

## Cập nhật quy định backup — 03/12/2026

Đã đồng bộ `AGENTS.md`, `Agent.md` và hướng dẫn backup: chỉ backup khi schema/dữ liệu database ứng dụng nguồn có thay đổi. Sau khi bản mới được xác minh thành công, xóa SQL/manifest cũ của cùng database trong thư mục, chỉ giữ bộ mới nhất; bản cũ còn trong lịch sử Git. Cập nhật checklist, commit và push sau hạng mục lớn tiếp tục áp dụng. Lượt này chỉ sửa tài liệu; đối chiếu fingerprint schema/dữ liệu của dev core với manifest `marketcrm_dev-20261203T093506Z` xác nhận không thay đổi, nên không tạo backup mới hoặc dọn bản cũ. Tổng checklist giữ210/278. Đã rà tính nhất quán của quy định và kiểm tra diff.

## Bổ sung username — 03/12/2026

**Hoàn tất đăng nhập web/API bằng username và mật khẩu**, quản trị username tại `/crm/users`, chuẩn hóa và kiểm trùng không phân biệt hoa/thường. Đã cập nhật checklist B03.02 và yêu cầu app B20.05; giữ tổng210/278. [Bằng chứng và lệnh kiểm thử](evidence/USERNAME-login-20261203.md) ghi web/offline20/118, API core18/109 và full18/109, data/admin/upgrade username43/350, payments schema/upgrade full51/617 và core reporting18/95, native browser9/114, Pint/PHPStan0/build/OpenAPI đều PASS theo phạm vi thay đổi.

Đã backup trước rồi áp dụng riêng migration username vào dev core MySQL8.4.13/cổng3306. Cả9 tài khoản hiện có được cấp username từ email (`manager`, `leader.1`–`leader.4`, `staff.1`–`staff.4`), mọi thuộc tính cũ/mật khẩu/quyền và dữ liệu bảng khác khớp trước thay đổi. Dev hiện88 bảng/275 dòng/23 migration. [SQL sau thay đổi](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T093506Z.sql) và [manifest](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T093506Z.manifest.json) đã restore riêng và kiểm tra schema/dữ liệu/238FK/137CHECK đạt. API vẫn hỗ trợ email cho client cũ; email liên hệ và reset mật khẩu tiếp tục dùng email. Flutter chưa triển khai.

## Điểm tiếp tục

- **Điểm tiếp tục: B20.01.** CRM B01–B19 đã hoàn tất **210/210 mục**, tổng **210/278**. [Nghiệm thu B19/G-CRM](evidence/B19-crm-acceptance-20261203.md) đạt local:139 phần CRM/API, [backend inventory](evidence/B19-regression-inventory-20261203.json) core2006/16464 và full2772/29662 latest assertions, [browser inventory](evidence/B19-browser-inventory-20261203.json)46/46/1455. Mỗi ID chỉ tính một lần đúng profile; các broad/targets và lỗi ban đầu được giữ riêng. Upgrade hai điểm, restore core/full, OpenAPI0.19.0, API handoff, runbook và công cụ bàn giao cuối đều PASS. Flutter0/68 chưa triển khai trong đợt CRM; tiền thực mặc định tắt.
- [Nghiệm thu B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): **73/73 phần CRM/API kho/thông báo áp dụng DAT**.149 mã nghiệp vụ và278checkbox giữ nguyên; chưa suy Flutter đã đạt từ backend.
- Hồi quy tại mốc B12 **881/10247 PASS**,0error/failure/skip,881unique IDs đúngdiscovery,12fixture hashes không đổi; [full72concurrency](evidence/B12-core-concurrency-20261203.md), Unit306/823, Pint/PHPStan0/build/OpenAPI141/141 đạt. [Affected174/1181 và fixture isolation](evidence/B12-committed-fixtures-20261203.md); lượt Core trước sửa fixture SUPERSEDED_STOPPED giữ riêng114case partial, không dùng như fullPASS. B13 đã chạy lại954ca mỗi profile và đạt.
- [Browser](evidence/B12-browser-20261203.md): full27/773 gốc +WEB08target1/110 đúng1440×900/1280×800/768×1024. [V1 hai điểm](evidence/B12-two-sites-20261203.md): native1/39 +collector/privacy/reconcile0, actualsynthetic IDs, manifest/ảnh; người kiểm tra Codex, chưa phải chữ ký pilot của quản lý.
- [Backup→restore→verify](evidence/B12-backup-restore-20261203.md) cùngUUIDf5a:7ảnh/6purpose,6chứng từ+ACL,crypto/CSV,238FK/137CHECK không lỗi,39valuationrows/3requests/3runs,worker/scheduler/outbox; verify cuối0mutation. [Đo190API GET](evidence/B12-api-performance-20261203.md) chỉ4authusageupdates, không đổi nghiệp vụ.759runtime files khớp archive, CLIfullsourcefingerprint không được nới.
- [B11](evidence/B11-costs-reports-20261202.md):113Reporting/CostReminders đã có PASS trong cùng fullCore881 hiện tại. Giữ lịch sử4run và99/100FKbug trước nativeON; sau [restart được người dùng cho phép](evidence/MYSQL96-native-fk-20261203.md), wrongpointer bị1452, schema7 và toàn bộ881 đạt. Data dev giữ hash qua restart; không fresh/seed dev.
- Kiểm thử hiện tại: **MySQL9.6.0/native FK ON sandbox13316**, PHP8.4.27, Node26.13.1/npm11; database dev được cập nhật riêng migration username sau backup như mục mới nhất, giữ dữ liệu hiện có. Các mốc FlyEnv3306 bên dưới là lịch sử môi trường của từng lượt. CIremote chưa chạy; kết quả local không thay pilot hoặc nghiệm thu push/native devices.
- Có câu hỏi tùy chọn đang chờ về sửa **giá bán của đơn đã chốt sau khi bật tiền**; không chặn M08. Core hiện chỉ hỗ trợpricecorrection ởSTOCK_ONLY. Phương án chưa cần giữ giá đơn đã giao; trả/hủy chỉ theo hàng thực tế. Không tự mở thêm luồng tài chính khi chưa chốt phạm vi.
- AppB20–B25 **CHUA_BAT_DAU**,0/68. Điều kiện **G-CRM tạiB19 DAT local** đã đạt; checklist kế tiếp là **B20.01**. Native Android/iPhone/iPad, offline client và push FCM/APNs thật sẽ kiểm ở đợt app.
- [Archive B14](../drafts/b14/)76file và24migration tại checkpoint B14 giữ nguyên byte. [B15](evidence/B15-corrections-20261203.md) đạt core1552/14935 và full1870/20888 trong hai lượt sạch; inventory full1871/1871 còn gồm CN59 mới1/30 và UI5/89 targeted, không phải một lượt1871. Native5/131 +effect-label targets2/61 đạt; lỗi focus automation thỉnh thoảng vẫn còn và mọi attempt được giữ. PHPStan0/Pint/build/OpenAPIcore141/full166, phục hồi356FK/175CHECK đạt. SandboxMySQL9.6.0/nativeFKON port13316; database dev8.4 không migrate/reset/seed. B15 giữ checkpoint165/278 lịch sử. B16 đóng12/12: checklist177/278, CRM177/210; core1843/16068, inventory full2341/24286 và affected27/321 sau reader-fix đạt. Archive76file và25migration checkpointB15 không đổi byte.
## Quy tắc trạng thái

Checklist chi tiết duy nhất ở PLAN_KY_THUAT_CRM_FLUTTER.md. Bảng này ghi trạng thái để tiếp tục qua nhiều phiên.

| Trường | Giá trị và điều kiện |
|---|---|
| Code | CHUA_LAM, DANG_LAM, DA_CODE. DA_CODE khi toàn bộ checkbox số của bước có implementation và kiểm tra phù hợp |
| Kiểm tra | CHUA_CHAY, DANG_CHAY, KHONG_DAT, CHO_XAC_MINH, DAT. DAT khi K1/K2/V1 nếu có đạt đúng phạm vi của đợt |
| Hoàn tất | CHUA_DAT hoặc DAT. Chỉ DAT khi code DA_CODE, kiểm tra DAT, D1 và điều kiện hoàn tất đầy đủ |
| Bằng chứng | File docs/evidence chứa source revision/working diff, môi trường, lệnh và kết quả thực chạy |

B01–B19 nghiệm thu phần CRM/API. Các cột Flutter chưa làm không cản trở G-KHO/G-CRM; lỗi API, sai ledger hoặc sai quyền phải được sửa trước khi chuyển bước phụ thuộc. B20–B25 chỉ bắt đầu sau G-CRM. Trong đợt app có thể tiếp tục việc độc lập khi thiếu signing/thiết bị, nhưng không đánh dấu kiểm tra thật là đã đạt.

## Checklist tại checkpoint 03/12/2026

Đã đánh dấu **210/278 hạng mục**, gồm code, kiểm tra và tài liệu; không phải210tính năng riêng. CRM B01–B19 **210/210**, B19 **12/12**; app **0/68**. G-KHO và G-CRM DAT local, G-APP chưa đạt. Checklist duy nhất ở plan kỹ thuật; tiếp **B20.01**.

| Phạm vi | Đã đánh dấu | Còn lại |
|---|---|---|
| B01–B02 | 22/22 | Hoàn tất local; kết quả remote CI chưa xác minh |
| B03–B08 | 68/68 | K2 đóng sau browser toàn bộ21/577 và kiểm tra chung đã đạt |
| B09 | 10/10 | Hoàn tất phạm vi điều chuyển cơ bản local; B10 còn trả nguồn/đối soát |
| B10 | 10/10 | Hoàn tất local trả nguồn/đối soát21/20kg, WAITING, confirmations, typed chain, UI/API/outbox và kiểm tra phù hợp |
| B11 | 11/11 | Hoàn tất local giá vốn/báo cáo/CSV/audit/nhắc giá; hồi quy đầy đủ đã đạt ở B12 |
| B12 | 11/11 | Hoàn tất local: fullCore881/10247,concurrency72/2191,browser/viewport/V1,restore và73CRM/API đạt |
| B13–B25 | 78/146 | B13–B19 hoàn tất local; G-CRM DAT. Flutter0/68; điểm tiếp tục B20.01 |

## Các cổng chuyển giai đoạn

| Cổng | Bước | Điều kiện | Trạng thái | Bằng chứng |
|---|---|---|---|---|
| G-KHO | B12 | 73 phần CRM/API của kho và thông báo áp dụng, luồng trình duyệt, đối chiếu/restore đạt | DAT | [Nghiệm thu local](evidence/B12-warehouse-acceptance-20261203.md) |
| G-CRM | B19 | 139 phần CRM/API áp dụng, đầy đủ kho/tiền/báo cáo, API bàn giao và restore đạt | DAT (local) | [Nghiệm thu B19](evidence/B19-crm-acceptance-20261203.md) |
| G-APP | B25 | Mọi phần áp dụng của 149 mã đạt, bản ký/thiết bị/push và tích hợp CRM–app đã thử | CHUA_DAT | — |

## Theo dõi 25 bước

| Bước | Đợt | Nội dung | Phụ thuộc | Code | Kiểm tra | Hoàn tất | Bằng chứng |
|---|---|---|---|---|---|---|---|
| B01 | CRM | Nền tảng Laravel, CRM, MySQL và CI backend | Tài liệu | DA_CODE | DAT (local) | DAT | [B01 lịch sử](evidence/B01-20261202.md); [bootstrap9.6](evidence/B09-mysql96-20261202.md)13/142; CI remote chưa chạy |
| B02 | CRM | Dựng nền xử lý lệnh và kiểm thử giao dịch | B01 | DA_CODE | DAT (local) | DAT | [B02](evidence/B02-20261202.md) |
| B03 | CRM | Đăng nhập, danh mục, quyền và nền thông báo | B01, B02 | DA_CODE | DAT (local) | DAT | [B03 nền8.4](evidence/B03-20261202.md); projection đã có; [browser9.6](evidence/B09-browser-windows-20261202.md) đóng K2 |
| B04 | CRM | Kỳ ca, sổ kho và tồn đầu từng điểm | B02, B03 identity/catalog | DA_CODE | DAT (local) | DAT | [B04 nền8.4](evidence/B04-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md) WEB03 mở/tồn/ledger; K2 đóng |
| B05 | CRM | Phiếu dự kiến, thực nhận và tạo lô | B04 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B05 nền8.4](evidence/B05-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md) lập/gửi/nhận96+4 và quyền đọc; K2 đóng |
| B06 | CRM | Preview và bán FIFO | B05 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B06 nền8.4](evidence/B06-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md) FIFO/stale/pending, [AC13 thực](evidence/B09-mysql96-20261202.md); K2 đóng |
| B07 | CRM | HOLD, hao hụt, kiểm kê và đóng ca kho | B06 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B07 nền8.4](evidence/B07-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md) HOLD/count/cancel/approve/close/pending; K2 đóng |
| B08 | CRM | Đảo đơn, trả hàng và sửa giá bán | B07 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B08 nền8.4](evidence/B08-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md); AC60 dashboard đã kiểm ở [B11](evidence/B11-costs-reports-20261202.md), fullDusk27/773 đạt |
| B09 | CRM | Điều chuyển cơ bản và nhận từng đợt | B08 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): core51/839, concurrency8/211 mỗi profile, full functional40/363, hồi quy10/94; [browser21/577](evidence/B09-browser-windows-20261202.md) đóng K2 |
| B10 | CRM | Trả nguồn và đối soát điều chuyển | B09 | DA_CODE | DAT (local) | DAT | [B10 đầy đủ](evidence/B10-compensation-20261202.md), [trả nguồn](evidence/B10-20261202.md);45functional qua các tập,concurrency7mỗi profile,regression82/801,browser8/220qua2lượt,DDLrecovery đạt |
| B11 | CRM | Giá vốn và báo cáo phần 1 | B10 | DA_CODE | DAT (local) | DAT | [Contract](costs-and-reports.md), [kết quả local](evidence/B11-costs-reports-20261202.md);113testcase có PASS qua nhiều lượt, fullDusk27/773 và mixed34/533 sau nativeON |
| B12 | CRM | Nghiệm thu CRM kho và phục hồi dữ liệu | B11 | DA_CODE | DAT (local) | DAT | [G-KHO73/73](evidence/B12-warehouse-acceptance-20261203.md),Core881/10247,Concurrency72/2191,browser/restore/đốichiếu đạt |
| B13 | CRM | Schema tiền, chuyển nợ đầu và nền quỹ | B12 / G-KHO | DA_CODE | DAT (local) | DAT | [87/623, browser3/75, recovery và hai lượt954](evidence/B13-payments-foundation-20261203.md) |
| B14 | CRM | Thu nợ và bán kèm thu | B13 | DA_CODE | DAT (local) | DAT | [B14](evidence/B14-checkout-20261203.md), [acceptance](evidence/B14-acceptance-map-20261203.md); giới hạnB15/B17/B18 ghi riêng; archive giữ nguyên |
| B15 | CRM | Sửa phiếu thu và sửa nhầm khách | B14 | DA_CODE | DAT (local) | DAT | [Bằng chứng](evidence/B15-corrections-20261203.md); 11/11checkbox, CN24/CN31–CN33/CN59 đạt, giới hạn B16–B18/browser harness ghi riêng |
| B16 | CRM | Duyệt hàng trả và chi hoàn | B15 | DA_CODE | DAT (local) | DAT | [Bằng chứng](evidence/B16-refunds-20261203.md), [map](evidence/B16-acceptance-map-20261203.md), [inventory](evidence/B16-regression-inventory-20261203.json);12/12, CN43/CN45 còn phần B18/B17 đã ghi rõ |
| B17 | CRM | Chốt quỹ, bàn giao và ca tiếp theo | B16 | DA_CODE | DAT (local) | DAT | [Bằng chứng](evidence/B17-cash-close-20261203.md), [inventory](evidence/B17-regression-inventory-20261203.json), [map](evidence/B17-acceptance-map-20261203.md);11/11, native và hai recovery đã đạt |
| B18 | CRM | Báo cáo tiền, nợ và phiên bản sau sửa | B17 | DA_CODE | DAT (local) | DAT | [Bằng chứng](evidence/B18-financial-reports-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json), [map](evidence/B18-acceptance-map-20261203.md);10/10,137CRM/API DAT, cònCN26/CN28 ởB19 |
| B19 | CRM | Nghiệm thu toàn bộ CRM và chốt API cho app | B18 | DA_CODE | DAT (local) | DAT | 12/12; [nghiệm thu](evidence/B19-crm-acceptance-20261203.md), [core2006/full2772](evidence/B19-regression-inventory-20261203.json), [browser46/46](evidence/B19-browser-inventory-20261203.json), restore/OpenAPI/handoff/runbook và công cụ chạy thử PASS |
| B20 | APP | Khởi tạo Flutter sau nghiệm thu CRM | B19 / G-CRM | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B21 | APP | Ứng dụng Flutter cho kho, bán hàng và báo cáo | B20 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B22 | APP | Ứng dụng Flutter cho tiền, công nợ và bàn giao | B21 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B23 | APP | Offline, phục hồi và hoàn thiện giao diện điện thoại/iPad | B22 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B24 | APP | Hộp thư app và push FCM/APNs | B23 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B25 | APP | Nghiệm thu CRM–app, bản ký và pilot thiết bị | B24 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |

## Việc đang bị chặn

G-KHO và G-CRM đã đạt local; không có blocker còn mở trong phạm vi CRM B01–B19. Câu hỏi tùy chọn về sửa giá bán sau chốt thuộc phần mở rộng về sau, không chặn nền tài khoản/nợ đầu/quỹ. CI remote đã kiểm tra: **KHONG_DAT** ở lượt47078600806 (backend core/full lỗi kiểm phiên bản PHP, browser full không chạy test); browser core đạt. Pilot thật chưa có bằng chứng mới. Xem [rà soát hiện tại](evidence/CRM-completion-audit-20261203.md).

| Checkbox | Đợt | Vấn đề đã xác minh | Đầu vào cần có | Việc có thể tiếp tục | Cập nhật |
|---|---|---|---|---|---|

## Nhật ký phiên và đổi mã

Ngày 03/12/2026, bổ sung quy định làm việc tại `Agent.md`, cùng `AGENTS.md` và prompt dẫn tới quy định. Sau mỗi hạng mục lớn hoàn thành, AI tự cập nhật checklist, backup SQL, xác minh, commit và push. Snapshot lúc 16:24:08 giờ Việt Nam đạt khôi phục riêng và đối chiếu 88 bảng, 274 dòng, 238 khóa ngoại, 137 CHECK. [Backup và manifest](../backups/database/README.md).

Ngày 03/12/2026, sao lưu database dev lúc 16:13:38 giờ Việt Nam. SQL gồm 88 bảng, 274 dòng và 22 migrations core trên MySQL 8.4.13. Khôi phục vào database riêng đạt đối chiếu schema và dữ liệu, 238 khóa ngoại, 137 CHECK và kiểm phạm vi SQL. [Bản SQL và manifest](../backups/database/README.md).

Kiểm tra trước commit đạt PHPUnit Unit 1.037 ca và 3.919 assertions, PHPStan 0 lỗi, Pint và build frontend.

Ngày 03/12/2026, tách phạm vi xem CRM khỏi sạp thao tác. Dashboard, báo cáo và danh sách kho, nhập, bán, điều chuyển, ca và tài chính mặc định lấy tất cả sạp trong quyền xem. Bộ lọc **Sạp** thu hẹp kết quả tại màn hình. Thử nghiệm trình duyệt xác nhận hai sạp được phân công có tổng tồn 45 kg, chọn riêng sạp thứ hai còn 7 kg và chọn **Tất cả sạp** trở lại 45 kg. Bộ kiểm thử xác nhận quyền xem, lọc trái quyền, lịch sử và giữ đúng sạp cho lệnh ghi trên MySQL core và full. [Đặc tả giao diện CRM](CRM_LARAVEL_IMPLEMENTATION.md#31-layout-menu-và-thành-phần-dùng-chung).

Hồi quy trên MySQL đạt 66 ca kho và danh mục, 114 ca danh sách chứng từ ở mỗi profile. Profile full đạt các lượt 48 ca tài chính và báo cáo, 18 ca quỹ, 9 ca bộ lọc tài chính và 7 ca nhật ký. Trình duyệt đạt 8 ca core và 1 ca báo cáo tài chính. PHPStan, Pint và build frontend đạt.

Ngày 03/12/2026, bổ sung phản hồi ngay khi bấm menu và tải số liệu dashboard sau giao diện đầu tiên. Trung vị GET đầu trên cấu hình kho giảm từ 52 xuống 15 ms. [Đo chuyển màn và hồi quy](evidence/CRM-performance-20261203.md#phản-hồi-khi-chuyển-màn).

Ngày 03/12/2026, tối ưu hiệu suất sau G-CRM. Gom truy vấn quyền và đối chiếu hàng thừa, tải bộ lọc theo màn hình. Trong cấu hình kho, trung vị dashboard giảm từ 139 xuống 52 ms và báo cáo tồn kho từ 117 xuống 49 ms. [Số đo và kiểm thử](evidence/CRM-performance-20261203.md).

Ngày 03/12/2026, chốt B19/G-CRM local:12/12 mục, checklist210/278, CRM210/210. Core broad2006/16463 và ba full shards2772/29661 PASS; latest-ID inventories sau targets đúng profile là2006/16464 và2772/29662. Browser46/46/1455 sau các scoped reruns, giữ mọi lỗi cũ và source lineage12test-only/0product. Restore core/full,139 map/roles, OpenAPI0.19.0, runbook/API handoff đạt; runner portable cuối2/77 cùng process cleanup6checks/12assertions PASS. Điểm tiếp theo B20.01; Flutter0/68, G-APP chưa đạt; không migrate/reset/seed dev hoặc suy CI remote/production/thiết bị thật đã kiểm. [Hồ sơ](evidence/B19-crm-acceptance-20261203.md).

Ngày03/12/2026, chốt G-KHO (kết quả cuối): fullCore881/10247 exit0,0error/failure/skip,881IDs đúngdiscovery/source12file không đổi; Concurrency72/2191,Unit306/823,browser27/773+viewport1/110,V1native1/39+collector,restoref5a BR01–13 vàfinalreadonlychecks đạt. B12.01–.07/K1/K2/D1/V1 hoàn tất,132/278,CRM132/210;73/73phầnCRM/API coreDAT,G-KHODATlocal. TiếpB13.01; G-CRM/G-APP chưa đạt.

Checkpoint lịch sử03/12/2026, trước khi chốt toàn bộB12: theo phép người dùng, thêm `innodb_native_foreign_keys=ON` và restart gracefully MySQL9.6.0 FlyEnv3306 sau backup; đối chiếu88bảng/251dòng/22migrations dev trước-sau không đổi. Cả raw/ORM sai pointer bị1452; mixed34/533 đạt. Đóng B11 theo113testcase có lượt PASS và kiểm tra chung. B12 full Dusk27/773 đạt, Unit306/823, OpenAPI141/141, Pint/PHPStan/build đạt. Backup/restore/verify f5a đã phục hồi7ảnh, quyền6chứng từ, crypto, CSV, kho/snapshot,20events,39valuationrows/3requests/3runs và2worker+2scheduler; verify88bảng không mutation. Benchmark190GET chỉ đổi4metadata xác thực. Đóng B12.02/.05/.06; checklist124/278, CRM124/210. Core881 còn chạy, Concurrency72/2191 đã đạt; G-KHO vẫn CHUA_DAT. Giữ mọi attempt lỗi và artifact riêng; CI remote/app chưa chạy.

Ngày02/12/2026, chốt browser local: Headless Shell + ChromeDriver153.0.8010.52/MySQL9.6.0 đạt toàn bộ crm-core21/21,577assertions; target8/197 trước đó đạt. Đóng B03.K2–B09.K2, checklist100/278, B01–B09 DAT trong phạm vi local. Giữ kết quả Chrome158/153 thường thất bại riêng, bỏ CDP focus thử nghiệm, dùng WebDriver input/click/confirm thật. CI đổi sang binary Headless Shell153 khớp driver và MySQL9.6.0, mới kiểm cú pháp/cấu hình local, remote chưa xác minh. Source backend phần B09 không phát hiện lỗi production; hồi quy Inventory/StockCounts10/94 và toàn bộ static/build đã đạt. B10.01 là việc tiếp theo; G-KHO/G-CRM/G-APP vẫn CHUA_DAT. [Browser và ảnh](evidence/B09-browser-windows-20261202.md), [backend9.6](evidence/B09-mysql96-20261202.md).

Ngày02/12/2026, phiên Windows/FlyEnv: Đối chiếu prompt/checklist/source, chuyển MySQL sang9.6.0 theo người dùng và khôi phục SQL vào database trống rồi nâng M07, giữ nguyên snapshot và dữ liệu cũ. Đánh thêm B09.07/K1, tổng93/278. CoreTransfers51/839, concurrencycore8/211, fullfunctional40/363, concurrencyfull8/211 PASS. Full không lặp11schema/down đã chạycore. Unit132/362, PHPStan0, Pint/build/OpenAPIstructural121/121 đạt. Browser158 có các lượt module PASS nhưng fullsuite còn lỗi native input; thử runtime CfT riêng, K2/các cổng giữ mở. Chi tiết ở [MySQL9.6](evidence/B09-mysql96-20261202.md), [browser](evidence/B09-browser-windows-20261202.md), [restore](evidence/RESTORE-FlyEnv-20261202.md). Không bắt đầu Flutter.

Ngày02/12/2026: Chốt checkpoint source CRM và cập nhật checklist91/278 theo yêu cầu commit/push. B09.01–.06/D1 đã đánh dấu; .07/K1/K2 giữ mở. Schema11/476 mỗi profile, engine/countfull10/104 và smoke thật20→12+8 PASS1/26. API/UI/notifications25ca lượt đầu23PASS/247assertions, hai lỗi test đã sửa và có targeted UI1/15 + rollback1/6 PASS; không gọi đây là một lượt25 sạch. Toàn backend PHPStan0/Pint, Unit132/362, Composer validate, build và OpenAPI0.9 exact121/121/formal đạt. Chưa chạy full API/UI, B09 concurrency/Dusk/hồi quy; M07 chưa migrate dev. Chi tiết tại [B09](evidence/B09-20261202.md) và [API/UI](evidence/B09-api-ui-20261202.md). B09 và các cổng vẫn CHUA_DAT; không bắt đầu Flutter.

Ngày02/12/2026: B08.01–.07/K1/D1 đã code/kiểm, [snapshot693file](evidence/B08-source-20261202.sha256) trước B09 (SHA256 `1e8a975c3671da92ecf5cdf753dd6f20f447ceb2626c7a2a9d3d55fd5ea76f12`). Commands22/438, schema10/313, API/UI21/228, concurrency9/326 và nguồn guard-final7/47 mỗi profile, Unit35/64, ảnh/nguồn18/117 mỗi profile; fullB08+shared76/1011. Global app PHPStan0/Pint/build và OpenAPI0.8 exact106/106/formal validator đạt. Browser2/3/55 một lượt: DESTROY pending/retry và PRICE0 đạt; native mở mixed Return không tới DOM, K2 còn mở. AC40/46/53 CRM/API DAT; AC43/45 chờ WEB06 mixed, AC60 chờ dashboard B11/browser. M05 bổ sung đã migrate dev, đối soát0lệch; không seed giao dịch. B09 đang chốt M07/TRANSIT/nhận nhiều đợt và quan sát thừa tách ngoài sổ; chưa có Flutter.

Ngày02/12/2026: B07.01–.08/K1/D1 đã có implementation và [snapshot626file](evidence/B07-source-20261202.sha256) trước B08. Nền Unit/Core551/4423, fullAPI/UI/history23/323, targetedcore4/63 và fullstaleBegin1/14, core/fullconcurrency34/970 mỗi profile đạt. Schema9/522 và ảnh/thông báo69/530 mỗi profile, fullaction/schema/concurrency41/1052; PHPStan0/Pint/build và OpenAPI0.7.0 95/95routes đạt. Browser B07 riêng2/171 một lượt, sáu ảnh desktop/tablet; K2 chung B03–B07 vẫn mở. M06 migrate local, đối soát dev0lệch. B08 tiếp theo đảo/trả/sửa giá theo blueprint, giữ Sale gốc và biên bản cũ; chưa có Flutter.

Ngày02/12/2026: B06.01–.09/K1/D1 đã code/kiểm và chốt [manifest525file](evidence/B06-source-20261202.sha256) trước B07. Toàn Unit/Core527/4337, full concurrency28/748 đạt; fresh full84 chỉ lỗi test AC19 thiếu import, đã sửa và chạy lại PostSale14/92 PASS. Notifications32/237 và cả ba unknownsite API regression đạt ở process mới; PHPStan toàn backend0/Pint/build đạt. Browser WEB04/05 riêng3/84 đạt, common13 cuối9/13/180 vẫn có native input gián đoạn; đã dừng thử runtime ngẫu nhiên và giữ K2 mở. OpenAPI0.6.0 có73operations/57paths/148schemas. M05 đã migrate local, không seed đơn dev. B07 bắt đầu M06/HOLD/hao hụt/kiểm kê/chốt kho; source_manifest do server chụp tại Begin, không dùng UUIDhighwater hoặc cutoff timestamp để truy ngược một lần đếm đã hủy. G-KHO/G-CRM chưa đạt, chưa có Flutter.

Ngày02/12/2026: B05.01–.07 đã code M04, phiếu dự kiến/API/CRM, nhận nhiều đợt, một lô/sản phẩm/lần nhận, ảnh private, nguồn ledger và outbox thực. Full action/API + hồi quy kho108/986; full concurrency22/525; core UI/ảnh37/326; full UI/ảnh/nhận52/461 đạt. Browser B05 riêng2/45 đã chạy native nhận96+4 và đọc theo quyền trên desktop/tablet. Suite chung10ca lượt sau có8pass/119assertions, lỗi OPENING input và mở form dự kiến; đang sửa readiness/Chrome input harness, chưa tick K2. OpenAPI0.5.0 có69 operations/54paths/131schemas, formal validation và đối chiếu route đạt. M04 đã migrate local, không seed nhận hàng vào dữ liệu dev. Prompt giao việc xác định root từ repository, không hardcode đường dẫn máy hoặc tên AI. B06 bắt đầu phần độc lập trên action kho/nhận đã kiểm; vẫn CRM trước, chưa tạo Flutter.

Ngày02/12/2026: B04 đã có kỳ/ca, draft/post tồn đầu, lô dùng chung, giá null/FIFO ước tính, READY nguyên tử, query tồn/lịch sử/snapshot, API/CRM và đối soát READ ONLY. Unit/Core337/2531, full Inventory+Shifts112/1069, concurrency17/291 mỗi profile, WEB03 riêng2/42 đạt. Demo seed qua action đã chạy local, bốn điểm READY, đối soát khớp; chạy lại giữ nguyên. Đã sửa quyền xóa giá/hẹn giá, kiểm danh mục active lúc post và labels/scope dữ liệu lô. B03.03 đã tick; B03.K2/B04.K2 giữ mở vì suite browser chung có lỗi native input trước submit (7/8/111). B05 mới chuẩn bị thuật toán hạn giá8/17, chưa tick checkbox B05. G-KHO/G-CRM/G-APP chưa đạt.

Ngày 02/12/2026: B03 đã có auth web/API gắn thiết bị, CRUD/quyền/ảnh private, seed 4 điểm/9 tài khoản cùng danh mục DEMO, inbox/preferences/outbox và gateway fake. Unit/Core225/1336, concurrency8/95 đạt; targeted header-key3/140 và hồi quy full B03 modules111/821 + concurrency8/95 đạt. Browser từng đạt5/53; suite mở rộng6ca lượt cuối5/6 đạt/72assertions, residual thao tác native checkbox trước submit; mở lại B03.K2, chưa kết luận ổn định từ lượt6/76 trước đó. Giữ B03.03 chưa tick cho projection toàn chợ B04; AC29/30 và NT còn chờ tích hợp nguồn thật. B04 đang triển khai, G-KHO/G-CRM/G-APP vẫn CHUA_DAT.

Ngày 02/12/2026: B01/B02 đã triển khai và kiểm tra local. Unit/Core117 tests/637 assertions, concurrency5/61 và browser1/5 đạt; hồi quy Core/full75/562, concurrency/full5/61 đạt. B03.01 là bước tiếp theo. Xem bằng chứng để phân biệt nền Laravel với nghiệm thu nghiệp vụ.

Bản kỹ thuật 1.4 đổi lịch từ 20 bước xen kẽ thành 25 bước tuần tự khi chưa có checkbox nào được hoàn thành. Các mã hiện tại là căn cứ thực hiện; không dùng B12/B20 của bản cũ để chọn việc.

Bản kỹ thuật 1.5/nghiệp vụ 1.8 bổ sung đặc tả Laravel: bootstrap, cấu trúc code, màn hình theo module và 12 luồng browser. Giữ nguyên 25 bước/278 checkbox và 149 mã nghiệm thu. Trạng thái code/kiểm tra hiện tại lấy ở bảng trên và bằng chứng từng bước. Dusk WEB01–WEB08 thuộc G-KHO, WEB01–WEB12 thuộc G-CRM.

Mỗi phiên ghi ngày giờ, checkbox đã xử lý, file thay đổi, test/bằng chứng, trạng thái cổng và checkbox tiếp theo. Nếu sửa backend khi tích hợp app, ghi cả kết quả hồi quy CRM.

## Mẫu bằng chứng

Tạo docs/evidence/Bxx-YYYYMMDD-HHMM.md khi thực hiện, ghi dữ liệu thực tế.

- Bước, đợt và các checkbox xử lý.
- Branch/commit hoặc mô tả/hash working diff.
- Phiên bản môi trường và database test; trình duyệt ở đợt CRM, model/OS/build ở đợt app.
- File source/test thay đổi.
- Lệnh, thư mục chạy, số test, kết quả/mã thoát và log cần giữ.
- Mã nghiệm thu, phần CRM/API hay Flutter, gateway fake hay thật.
- Đối chiếu ledger/balance, quyền và retry khi liên quan.
- Kiểm tra chưa chạy, nguyên nhân/đầu vào còn thiếu.
- Trạng thái cổng và mã việc tiếp theo.

Không đưa credential/token hoặc dữ liệu khách thật vào log bàn giao.
