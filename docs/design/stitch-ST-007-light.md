# ST-007 Sáng — Đối soát quỹ & Phiếu thu

Nguồn KH duyệt: [Stitch](https://stitch.google.com/projects/12100456644064816762), node `node_7816645071992686315`, “CRM Admin · Đối soát quỹ & Phiếu thu”. Trích DOM render/computed styles ở 1280×1024 ngày 07/12/2026. Bản Tối `node_10140221143462602662` chưa triển khai/QA. Đây là đặc tả nguồn, không phải chứng nhận hoàn tất.

## Nội dung và cấu trúc

Shell chuẩn sidebar256/header64. H1 **Đối soát quỹ & Tra cứu phiếu thu**. Mô tả: “Tra cứu phiếu thu bán hàng, thu nợ từ POS sạp; duyệt hoặc trả sửa kiểm quỹ và xác nhận phiếu nộp tiền khi đúng người nhận quản lý.” Link đầu trang icon `assignment_return`, **Xem lịch sử trả hàng & phiếu chi**, href nguồn `../crm-tra-hang-can-no/CrmTraHangCanNo.html` (ST-014). Header có **Xuất CSV**.

| KPI | Giá trị mẫu | Caption mẫu | Màu giá trị |
|---|---|---|---|
| Thực thu bán hàng | 46.200.000đ | Thu ngay tại các sạp | on-surface `#1a1c1a` |
| Thu nợ khách sỉ | 6.400.000đ | 8 phiếu thu nợ tại sạp | secondary `#4b6456` |
| Đã thực chi hoàn trả hàng | 20.000đ | Chi trực tiếp tại sạp (còn 30.000đ) | tertiary `#69361d` |
| Chờ duyệt quỹ / nộp tiền | 2 phiếu | 1 kiểm quỹ · 1 nộp tiền về Chú Tư | warning `#b45309` |

Lưới dưới chia5/7 cột. Trái gồm hai card xếp dọc:

- **Duyệt kiểm quỹ sạp**, badge **Chờ duyệt**. Article mẫu `KQ-0512-03 · Sạp 3`, “Thu Hà · Khớp sổ quỹ 8.100.000đ”, số `8.100.000đ` màu primary. Footer hai nút **Trả sửa**, icon `check` + **Duyệt kiểm quỹ**.
- **Xác nhận phiếu nộp tiền**, badge **Đúng người nhận**. Article `NT-0512-04 · Sạp 4`, “Người nộp: Quốc Bảo → Người nhận: Chú Tư”, số `8.900.000đ`. Footer “Khớp người nhận quản lý (Chú Tư)” + icon `verified` và **Xác nhận đã nhận tiền**.

Phải: H2 **Tra cứu phiếu thu & chi tại sạp**, fixed select **Tất cả loại phiếu / Thu bán hàng / Thu nợ khách sỉ / Chi hoàn trả hàng** và chọn sạp **Tất cả sạp**. Không có ô tìm kiếm hoặc control chọn kỳ trong mainframe. Sạp là dữ liệu, cần SearchSelect remote20 dòng với tìm kiếm theo chuẩn repo. Bảng có bốn cột **Mã phiếu & Giờ**, **Nội dung & Người lập**, **Sạp**, **Số tiền**:

| Mã / thời điểm | Nội dung / mô tả | Sạp | Số tiền |
|---|---|---|---|
| PT-0512-12 / 06:40 · 05/12 | Thu nợ Chị Lan / Lập bởi Minh Tuấn (POS) | Sạp 1 · Khu A | +1.800.000đ |
| PC-0512-01 / 06:15 · 05/12 | Chi hoàn trả hàng · Chị Lan / Đợt 1 (20k / 50k phải hoàn) · Minh Tuấn | Sạp 1 · Khu A | -20.000đ |
| BH-0512-41 / 05:55 · 05/12 | Thu bán hàng (12 đơn tiền mặt) / Lập bởi Hoàng Nam (POS) | Sạp 2 · Khu A | +4.650.000đ |

Nội dung dòng chi hoàn là link cùng đích ST-014. Thu có dấu+, chi có dấu−; không tự gộp12 đơn thành một dòng giả nếu native không có chứng từ nhóm đó. Footer **Hiển thị 1–3 / 24 phiếu trong kỳ**, **Trước**, **Sau**, ba dòng/trang. Số mẫu chỉ phục vụ đối chiếu hình thức.

## Số đo nguồn (CSS pixel)

| Vùng | x | y | rộng | cao |
|---|---:|---:|---:|---:|
| Main | 256 | 64 | 1024 | 960 |
| Heading row | 280 | 88 | 976 | 70 |
| H1 | 280 | 88 | 672 | 30 |
| Mô tả | 280 | 122 | 672 | 36 |
| Link lịch sử | 1008,1875 | 114 | 247,8125 | 44 |
| KPI grid | 280 | 174 | 976 | 125,333336 |
| Mỗi KPI | 280/528/776/1024 | 174 | 232 | 125,333336 |
| Lưới dưới | 280 | 315,333344 | 976 | 417,333344 |
| Cột trái | 280 | 315,333344 | 397,333344 | 416,666687 |
| Card kiểm quỹ | 280 | 315,333344 | 397,333344 | 191,333344 |
| Header kiểm quỹ | 296,666687 | 332 | 364 | 26 |
| Article kiểm quỹ | 296,666687 | 370 | 364 | 120 |
| Nội dung kiểm quỹ | 309,333344 | 382,666687 | 338,666687 | 38 |
| Actions kiểm quỹ | 309,333344 | 428,666687 | 338,666687 | 48,666668 |
| Nút trả sửa | 431,40625 | 437,333344 | 71,125 | 40 |
| Nút duyệt | 510,53125 | 437,333344 | 137,46875 | 40 |
| Card nộp tiền | 280 | 522,666687 | 397,333344 | 209,333344 |
| Header nộp tiền | 296,666687 | 539,333374 | 364 | 26 |
| Article nộp tiền | 296,666687 | 577,333374 | 364 | 138 |
| Nội dung nộp tiền | 309,333344 | 590 | 338,666687 | 56 |
| Actions nộp tiền | 309,333344 | 654 | 338,666687 | 48,666668 |
| Nút xác nhận | 468,052094 | 662,666687 | 179,947922 | 40 |
| Card phiếu | 693,333374 | 315,333344 | 562,666687 | 417,333344 |
| Header phiếu | 710 | 332 | 529,333374 | 40 |
| H2 phiếu | 710 | 339 | 279,322937 | 26 |
| Select loại phiếu | 1004,666687 | 332 | 127,333336 | 40 |
| Select sạp | 1140 | 332 | 99,333336 | 40 |
| Bảng phiếu | 710,666687 | 384,666687 | 528 | 278 |
| Header bảng | 710,666687 | 384,666687 | 528 | 32,333336 |
| Dòng1 | 710,666687 | 417 | 528 | 62,666668 |
| Dòng2 | 710,666687 | 479,666687 | 528 | 100,666672 |
| Dòng3 | 710,666687 | 580,333374 | 528 | 82,333336 |
| Footer phiếu | 710 | 675,333374 | 529,333374 | 40,666668 |

Bốn cột rộng `108,15625 / 213,145844 / 98,291672 / 108,40625`. Main padding24/gap16; cột trái gap16; card padding16/gap12/border `#c1c8c1`/radius16. Article nền `#f3f4f0`, padding12/gap8/radius12. Actions border-top/padding-top8/gap8; nút padding4×12, min-height40, radius12; primary `#254b36`/trắng. Filters min-height40/padding4×8/radius12/gap8; footer nút min-height32/label11/14/padding0×8.

Typography dùng chung: H1 Plus Jakarta Sans700 24/30, H2 700 20/26; body Be Vietnam Pro400 13/18, label600 12/16, title600 15/20. KPI và amount lớn Source Code Pro700 18/24; mã/tiền bảng600 14/20; chữ phụ bảng13/18. Giữ wrap tự nhiên của các dòng mẫu; không thu nhỏ chữ để nhét native nội dung dài. Với viewport nhỏ, giữ bảng cuộn ngang riêng và stack card, không cho trang tràn ngang.

Đối chiếu live DOM bổ sung cùng frame Sáng: link lịch sử nền trắng `#ffffff`, border CSS `1px solid #c1c8c1` (computed `0.666667px` ở DPR1.5), gap4; chiều rộng nguồn247.8125px. H2 của các card dùng `letter-spacing:-0.1px`; H2 phiếu nguồn rộng279.322937px. Bảng phiếu có TH padding8px đều các phía, TD padding12px dọc/8px ngang. Tiền thu dương màu `#15803d`, chi hoàn âm `#ba1a1a`; link nội dung chi hoàn màu primary `#254b36`. Bản candidate đầu từng có sai khác nền/viền/gap, tracking, padding và các màu này; source measurements không phải bằng chứng bản rebuild cuối đã đối chiếu. Cần root rebuild và kiểm lại browser sau hiệu chỉnh.

## Hợp đồng triển khai

Trang riêng `/crm/payment-receipts`, activeKey `payment-receipts`; không phục hồi Finance CRUD WIP. Quyền từng phần độc lập: phiếu thu/chi cần `payments.view`; kiểm quỹ cần `cash.view`; lệnh kiểm quỹ thêm `cash.count.approve`; phiếu nộp liên quan theo `cash.view` hoặc quyền `cash.remit` và đúng bên chứng từ. Xác nhận chỉ actor là người nhận có `cash.remit`, đúng ca OPEN/cash session và financial epoch hiện tại. Không tự thêm hoặc suy đoán role quản lý ngoài contract native. Danh tính khách và link đơn cần thêm `customers.view` / `sales.view`; không truy vấn danh bạ để lấp UUID bị che.

Đọc cùng snapshot, proof native và kiểm lại quyền primary trước trả/CSV. Ba KPI tiền và bảng thuộc kỳ ACTIVE duy nhất có participant trong quyền phiếu; không có kỳ thì unavailable, không fallback lịch sử khác để vẫn ghi “trong kỳ”. Một dòng/native receipt, một dòng/actual return refund payout; mixed checkout tính một lần, phân biệt retained với phần bán/thu nợ/refund payable. Dùng EFFECTIVE source tại cutoff, không cộng correction delta lần hai. Thu nợ gồm cấu phần thu nợ của mixed receipt; bảng lọc sale/debt theo kind native. Chi hoàn KPI/row chỉ payout thực tế thuộc RETURN, không coi obligation/pending review/VOID/correction refund là đã thực chi trả hàng. Phần còn phải hoàn là return obligations đã chứng minh ở mọi kỳ, khác với số chi trong kỳ. Queue kiểm quỹ/nộp tiền hiện tại qua mọi kỳ, tách với kỳ bảng phiếu. Mỗi queue hiển thị chứng từ cũ nhất, KPI đếm toàn queue trong quyền.

Ba writer đã có Office API, không thêm writer mới:

1. `POST /api/office/v1/cash-counts/{id}/approve`, operation `cash.counts.approve`, body chỉ `expected_version`.
2. `POST /api/office/v1/cash-counts/{id}/return`, operation `cash.counts.return`, body `expected_version`, lý do thật của người dùng (trim/nonblank/≤2000 ký tự/≤4000 byte UTF-8/không NUL). Không tự sinh lý do. Trả sửa chuyển DRAFT; duyệt chuyển APPROVED, không đóng ca/ghi tiền.
3. Nộp tiền: `POST /api/office/v1/cash-fund-movements/{id}/confirm-preview`, rồi `/confirm`. Payload schema1/expected_version/expected_shift_id/actual_amount/remainder_not_delivered/reason; confirm thêm preview_token. Số thực nhận dương ≤số phiếu, checkbox phần còn chưa giao đúng khi nhận thiếu. Giữ actor/người nhận và native preview; không tự xác nhận số mẫu.

Các lệnh dùng Idempotency-Key và GET request-results actor/key/operation/site theo native. Lưu payload/key bất biến trước POST; không autoPOST khi reload, không đổi version/ca/số tiền trong yêu cầu chưa rõ kết quả. 202/404 chưa phải bằng chứng lệnh thất bại; giữ khả năng tra cứu và retry cùng ý định khi được kiểm chứng. Storage hỏng chặn ghi mới, không xóa raw record. Ghi và recovery dùng CSRF/session Office, không mở PAT.

Form lý do/preview phải đối chiếu frame liên quan **ST-027 FIN05** (`node_18345072881579270091`) và **ST-082 QA17** (`node_10168082880511160734`) trước khi chốt hình thức; mainframe chỉ có nút mở. Các trang ST-014/ST-027/ST-082 đầy đủ và bản Tối chưa tự được đóng bởi mốc ST-007. Guard nguồn/ma trận giới hạn rõ, không giả tổng cắt cụt hoặc dữ liệu chưa biết bằng0. Chỉ test/browser DB được phép ghi khi QA lệnh; database ứng dụng nguồn không thay đổi.

## Hai form liên quan đã đọc trực tiếp

Đã đọc body/DOM của cả hai frame trên. Chúng là **panel trong trang**, không phải frame modal độc lập. ST-007 dùng lại phần card/form đã duyệt trong dialog để hoàn tất lệnh nội trang; không dùng việc này để chứng nhận đúng vị trí toàn trang ST-027/ST-082 hoặc một modal chưa có mẫu riêng.

**ST-027:** H1 “Duyệt phiếu kiểm quỹ”; phần chi tiết H2 “Phiếu kiểm quỹ KQ-0512-03 · Sạp 3”, mô tả người đếm/thời điểm và badge Chờ duyệt. Ba số mẫu: sổ8.650.000đ / đếm8.600.000đ / lệch−50.000đ. Bảng mệnh giá mẫu500.000×10=5.000.000;200.000×12=2.400.000;100.000×10=1.000.000;50.000×4=200.000. Giải trình nhân viên: “Thiếu 50.000đ tiền lẻ thối khách đầu giờ, đang kiểm tra lại cuống phiếu thu.” Tất cả phải lấy native denominations/reason, không hardcode mẫu. Phần chi tiết là DIV col-span7 trong grid12 gap16, card trắng/border#c1c8c1/radius16/padding16/gap12; grid toàn vùng `[280,174,976,523.333374]`.

Control quyết định thực tế là **input type=text**, không phải textarea: label “Ghi chú quyết định (bắt buộc nếu trả đếm lại hoặc hủy)”, placeholder “Nhập lý do duyệt / yêu cầu đếm lại / hủy phiếu...”, min-height44/padding ngang12/nền trắng/border#c1c8c1/radius12/Be Vietnam Pro13/18. Nút nguồn “Trả đếm lại”, icon `check_circle` + “Duyệt kiểm quỹ”. ST-007 không thêm Hủy phiếu hoặc ghi chú duyệt mà API không nhận/lưu; input lý do chỉ áp dụng lệnh trả sửa.

**QA17:** H1 “Xác nhận tiền nộp về chủ chợ”, mô tả chỉ người nhận được chỉ định được xác nhận; không tự tạo phiếu/nguồn tiền trên CRM. Card xác nhận là SECTION col-span7, `[264,354.666687,572,374.666687]` trong shell compact240/56 của frame đó. Dùng lại card rộng572 trong dialog ST-007; main ST-007 vẫn shell chuẩn256/64.

Card trắng/border#c1c8c1/radius16/padding16/gap12. H2 “Xác nhận phiếu PN-0512-01 (Thực nhận thiếu)” dùng Be Vietnam Pro60018/24, cạnh badge đỏ “Chưa giao:2.000.000đ”. Grid ba ô nền#f3f4f0/padding12/gap8/radius12: **Tiền dự kiến nộp**, **Tiền thực nhận \***, **Chênh lệch chưa giao**. Tiền Source Code Pro70014/20; input thực nhận trắng/min-height40/padding ngang8/radius12/text primary. Mẫu10.000.000đ /8.000.000đ /2.000.000đ chỉ dùng QA hình thức; vận hành để người nhận nhập số thật.

Checkbox20×20, label “Tôi xác nhận2.000.000đ còn lại thực sự chưa được giao \*”, bao đỏ border#ba1a1a/nền rgba(255,218,214,.2)/padding12/gap8/radius12; label12/16 weight600. Input lý do **type=text**, label “Lý do chênh lệch chưa giao \*”, trắng/min-height44/padding ngang12/border#c1c8c1/radius12/font13/18. Mẫu lý do trong thiết kế không được tự điền thành lời xác nhận của người dùng. Full amount vẫn cần lý do theo native contract; không suy từ prototype partial mà bỏ constraint backend.

Footer border-top/padding-top8/gap12; note “Khi bỏ tick xác nhận hoặc thiếu lý do, nút Xác nhận sẽ bị khóa.” Nút **Xác nhận thực nhận** cao40/padding ngang16/primary/trắng/label12/16. Nút “Khóa (nếu chưa tick)” trong mẫu là minh họa disabled state, không thêm một thao tác giả. Preview native trước confirm là bắt buộc; kết quả server và intent người dùng phải khớp, không tự POST khi reload.

### Preview hết hạn sau yêu cầu chưa rõ kết quả

Native confirm loại `preview_token` khỏi canonical business payload trước CommandRunner. Vì vậy sau GET404 và lỗi preview hết hạn/stale xác định, UI có thể cho người dùng **xem lại cùng yêu cầu** để lấy token vận chuyển mới. Giữ nguyên actor/site/chứng từ/operation/key/schema/version/ca/số thực nhận/checkbox/lý do; kiểm lại toàn bộ preview, lưu token trước gửi và yêu cầu bấm xác nhận rõ ràng. Không autoPOST, không sinh key/ý định mới; các lỗi người nhận/quyền/phiên bản/proof vẫn giữ yêu cầu để tra cứu. Đây là ngoại lệ token vận chuyển, không cho sửa business payload của lệnh chưa rõ kết quả.
