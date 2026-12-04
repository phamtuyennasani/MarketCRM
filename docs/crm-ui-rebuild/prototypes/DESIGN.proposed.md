# MarketCRM — đề xuất khóa hệ thiết kế văn phòng

Ngày 04/12/2026. Trạng thái: **đã dựng prototype, chờ review để khóa ở `DESIGN.md` gốc**. Tài liệu này không chứng nhận toàn bộ CRM đã chuyển sang giao diện mới. Nguồn định hướng: `Agent.md`, `PLAN_VIET_LAI_GIAO_DIEN_CRM.md`, `docs/crm-ui-rebuild/design-brief.md` và ba concept desktop, trong đó tồn kho dùng bản V2.

## 1. Ý tưởng xuyên suốt

CRM là bàn làm việc để đọc số liệu, xem căn cứ và ra quyết định quản lý. Đặc trưng hình ảnh là **dải số tổng phẳng → bảng đối chiếu dễ quét → vùng quyết định có căn cứ**. Không đưa phong cách landing page vào ứng dụng: không hero, headline lớn, hiệu ứng đếm số hay nhiều card giống nhau.

Nền gần trắng, sidebar trung tính, chữ graphite. Xanh trầm dành cho định vị hiện tại, liên kết và hành động chính. Quyền và trạng thái domain quyết định control được hiển thị; phong cách thiết kế không tạo thêm lệnh.

CRM tổng hợp trong phạm vi quyền. Sạp nằm ở bộ lọc trang hoặc metadata hồ sơ; không có “sạp thao tác”, kỳ/ca/chế độ bán hàng ở header. Bán hàng, thu tiền, nhận hàng thực tế, nhập số cân, upload bằng chứng kiểm kê và mở/chốt ca thuộc ứng dụng Flutter tại sạp.

## 2. Cấu trúc và mật độ

| Vùng | Contract |
|---|---|
| Sidebar | 248px desktop; brand đầu, nhóm nhiệm vụ, con thụt vào, hộp thư/tài khoản cuối; menu cuộn độc lập. Active nền xanh nhạt + chữ đậm, luôn kèm tên. |
| Workspace | Gutter 32px desktop, 24px tablet, 16px mobile. Table dùng rộng; measure tối đa 1680px của prototype là giới hạn chống giãn ở 2560px, production có thể chốt 1600px nếu bảng dài vẫn đối chiếu được. |
| Page heading | Một H1 28px; breadcrumb 13–14px nếu cần; mô tả 16px; status cạnh mã. Không đặt primary action xa nội dung mà nó tác động. |
| Dải số | Hairline ngang và vạch cột, không bốn card bọc riêng. Nhãn 13–14px; số 24–25px tabular; đơn vị rõ. Tablet/mobile xuống hai cột khi cần. |
| Table | Header nền trung tính; dữ liệu 14px desktop; row đọc khoảng 45–48px, editor có control có thể 64–68px. Số căn phải, không rút gọn precision để vừa cột. |
| Record/form | Desktop khoảng 70/30: dữ liệu chính bên trái, căn cứ quyết định/tổng hợp bên phải. Không card lồng card; aside là một vùng nền nhẹ. |
| Khoảng cách | 4, 8, 12, 16, 24, 32, 48px. Section cách nhau 24–32px; không tăng padding để bù nội dung thiếu. |
| Control | Bo 6px, panel độc lập 10px. Vùng bấm thiết yếu 44px, coarse pointer 44–48px; desktop có thể 38–40px với vùng tương tác phù hợp. |

Các nhóm menu văn phòng: Tổng quan; Kho và điều chuyển; Đơn hàng và nhập hàng; Tiền và công nợ; Báo cáo; Danh mục; Quản trị. Sidebar thực tế phải dùng resolver quyền/route của ứng dụng, không copy danh sách fixture.

## 3. Token màu, chữ và chuyển động

Production dùng namespace `--office-*`; alias `--crm-*` chỉ hỗ trợ chuyển đổi template cũ. Prototype độc lập dùng tên ngắn trong `prototype.css` để không ảnh hưởng ứng dụng. Không ghi hex hoặc font-family trực tiếp trong component.

| Vai trò | Prototype sáng | Prototype tối | Token production tương ứng |
|---|---|---|---|
| Canvas | `#f5f6f4` | `#131a16` | `--office-canvas` |
| Workspace | `#fcfdfb` | `#18221c` | `--office-surface` |
| Sidebar | `#f0f3ef` | `#1b2820` | `--office-surface-subtle` hoặc token sidebar riêng |
| Nền khu phụ | `#edf1ed` | `#243128` | `--office-surface-subtle` |
| Chữ chính | `#1f2924` | `#edf3ed` | `--office-ink` |
| Chữ phụ | `#56635b` | `#b0c0b4` | `--office-ink-secondary`, `--office-muted` |
| Hairline | `#d6ddd7` | `#415548` | `--office-rule` |
| Viền input | `#7a8b7f` | `#7d9685` | **`--office-control-rule` đề xuất bổ sung** |
| Nhấn | `#286047` | `#a6d9b5` | `--office-accent` |
| Hover nhấn | `#1d4d36` | `#c1e8cc` | `--office-accent-hover` |
| Selected/success nền | `#e3eee5` | `#263f30` | `--office-accent-soft` |
| Chữ trên nhấn | `#ffffff` | `#14231a` | `--office-on-accent` |
| Cảnh báo / nền | `#805413` / `#fff4de` | `#f2cb87` / `#3c321f` | `--office-warning`, `--office-warning-soft` |
| Nguy hiểm / nền | `#b42323` / `#fff0ed` | `#ffb2a9` / `#402a26` | `--office-danger`, `--office-danger-soft` |
| Focus | `#286047` | `#a6d9b5` | `--office-focus` |

Bảng production đang được xây song song có chênh nhỏ ở neutral/semantic hex; giữ vai trò và đo lại theo cặp thực tế trước khi khóa. Viền hairline không thay cho viền control: `#d6ddd7` đủ làm separator trang, không đủ để nhận diện input trên nền gần trắng.

Tỷ lệ tương phản tính theo công thức WCAG của palette prototype:

| Cặp | Sáng | Tối |
|---|---:|---:|
| Chữ chính / workspace | 14,69:1 | 14,52:1 |
| Chữ phụ / workspace | 6,18:1 | 8,60:1 |
| Chữ phụ / nền khu phụ | 5,52:1 | 7,15:1 |
| Link / workspace | 7,21:1 | 10,29:1 |
| Active / nền selected | 6,18:1 | 7,20:1 |
| Chữ primary / primary | 7,36:1 | 10,28:1 |
| Chữ warning / warning nền | 6,02:1 | 8,19:1 |
| Chữ danger / danger nền | 5,91:1 | 7,73:1 |
| Viền control / workspace | 3,53:1 | 5,12:1 |

Đây là kiểm tra các cặp token, không phải chứng nhận WCAG toàn sản phẩm. Disabled không dùng để diễn đạt thông tin duy nhất; status luôn có chữ, không chỉ màu. Link dữ liệu cần underline hoặc dấu hiệu tương tác độc lập với màu.

Font ưu tiên `Instrument Sans` tự host 400/500/600; fallback `-apple-system, BlinkMacSystemFont, Segoe UI, sans-serif`. Prototype không tải font hoặc asset từ Internet; capture dùng font hệ thống. Production cần kiểm font tự host, glyph tiếng Việt và tabular figures trên môi trường thật. Body/input mobile 16px, dữ liệu desktop 14px, meta 12–13px chỉ khi là thông tin phụ. H1 28px desktop/25px mobile, H2 20px, số chứng từ chính tối đa 36px. Không tracked capitals, không font display riêng.

Micro transition 120ms; chuyển lớp tối đa khoảng 200ms; focus tức thời. Chỉ đổi màu/trạng thái ngắn; không animate table row, số tiền hoặc chart. `prefers-reduced-motion: reduce` tắt animation/transition. Dark dùng token riêng, system lấy `prefers-color-scheme`; không đảo màu hoặc thêm glow.

## 4. Năm họ màn đã dựng

| Màn | Cấu trúc chủ đạo | Chức năng mô phỏng / giới hạn |
|---|---|---|
| Tổng quan | Heading → filter → metric strip → chart + queue links → table theo sạp | Fixture doanh thu có bảng tương đương chart; không trend hay count chờ giả. Các liên kết hàng chờ là đích quản lý có điều kiện quyền. |
| Tồn kho | Heading → tìm/lọc → tổng → table → pager → detail | **Một dòng `(site_id, product_id)`**. Bắp cải 100 + 100 = 200 kg tại Sạp A. Lô chỉ trong dialog chi tiết chỉ đọc. |
| Phiếu thu | Record header/meta → tiền lớn → căn cứ → phân bổ → timeline; quản lý chứng từ cạnh phải | Hồ sơ đã ghi sổ chỉ đọc. Chỉ dẫn tới hồ sơ sửa thu; không nút thu tiền hoặc sửa ledger. |
| Kế hoạch nhập | Metadata → form nhóm → line editor dự kiến → ghi chú; summary/gửi bên phải | Giá thiếu hiển thị “Chưa có giá/Chưa xác định”. Gửi chỉ chuyển ví dụ pending; không nhận hàng thực tế. |
| Duyệt kiểm kê | Metadata → ba số đối chiếu → bảng chỉ đọc → bằng chứng/timeline; quyết định bên phải | Người duyệt chỉ thêm ý kiến xử lý. Không nhập lại số đếm, upload ảnh hoặc khởi tạo kiểm kê. |

### Contract tồn kho bắt buộc

Áp quyền/scope sạp trước phép cộng; nhóm toàn bộ lô trước phân trang. Không gộp các trang lô đã lấy ở client. Một sản phẩm tại hai sạp là hai dòng khác nhau. `SITE` tổng = `SELLABLE + HOLD`; không cộng `TRANSIT`. Nếu lọc tình trạng, nhãn/tổng phải chỉ rõ phạm vi lọc. Số kg decimal 3 chữ số, theo cùng `as_of`/snapshot. Giữ tổng, bán được và tạm giữ là ba đại lượng khác nhau. Chi tiết/FIFO/lịch sử/source dùng endpoint private có kiểm quyền.

Dialog chi tiết ở prototype là lựa chọn hình ảnh có thể review, không yêu cầu biến toàn bộ lịch sử thành modal. Production có thể dùng route chi tiết cho dữ liệu dài; trở về giữ filter/page hợp lệ.

## 5. State và tương tác

| State | Áp dụng | Contract |
|---|---|---|
| Full | Cả 5 | Giữ thứ tự đọc; số, đơn vị, scope và thời gian rõ. |
| Loading | Cả 5 | Skeleton có hình gần table/summary, một status dễ đọc; không hiển thị số 0 tạm. |
| Empty | Cả 5 | Phân biệt filter rỗng với chưa có hồ sơ. Có bước đi đúng quyền; không thêm thao tác tại sạp. |
| Read error | Cả 5 | Nói rõ lỗi tải, giữ hướng xử lý, chỉ retry read. Không áp retry giao dịch tự động. |
| Restricted | Cả 5 | Không render dữ liệu bị cấm; thông báo quyền ngắn, lối về hợp lệ. |
| Chưa rõ kết quả | Kế hoạch, duyệt | Khóa nội dung/hành động mới. Giữ cùng payload và key, tra kết quả hoặc retry cùng lệnh qua adapter thật. Không báo thành công trước khi biết kết quả. |
| Stale | Kế hoạch, duyệt | Khóa quyết định cũ, tải lại căn cứ và yêu cầu xem/xác nhận lại. Không chỉ đóng cảnh báo rồi gửi payload cũ. |

Workbench giữ giá trị form đang xem qua đổi state/theme/menu trong phiên; khi chuyển sang pending, control bị khóa và ghi chú sửa trước đó còn nguyên. Đây là mô phỏng UI trong bộ nhớ: không có request key thật, idempotency ledger, gửi mạng hoặc persistence sau reload. Production phải dùng command adapter hiện có, giữ đúng kết quả domain.

Native validation làm ví dụ `required`; production phải bổ sung error summary, `aria-invalid`, liên kết từng lỗi, focus trường lỗi đầu, dirty navigation và server validation. Không coi kiểm tra prototype là test hoàn tất command workflow.

Mỗi vùng công việc có một primary. Lệnh nguy hiểm như hủy, trả sửa phải có lý do/xác nhận hậu quả theo domain; prototype hiện mở annotation, không thực thi. Điều kiện hiển thị sao chép/đóng phần thiếu trong kế hoạch chỉ là ghi chú cho trạng thái hỗ trợ, không mặc định cấp lệnh khi hồ sơ nháp.

## 6. Component contract cho production

Không copy nguyên HTML fixture vào production. Chuyển cấu trúc sang `components/office/`, giữ binding/route/quyền hiện hành.

| Component | API và trách nhiệm |
|---|---|
| Shell / navigation | Menu từ resolver quyền, active route, disclosure state, mobile drawer. Không tự đọc/chuyển global site. |
| `page-heading`, `record-header` | Title, description, breadcrumb, status, metadata, action slot; một H1, mã không cắt mất nghĩa. |
| `filter-toolbar`, `filter-chip` | Control canonical, apply/reset, applied values, URL state, count khi read model thật hỗ trợ. Chỉ scope trang. |
| `table`, `table-cell`, `pagination` | Caption, column scope, header liên quan, numeric/units/null, row actions, server pager. Không tự thêm sort/export/bulk. |
| `status-badge`, `notice` | Semantic tone + nội dung; status/read-error/command-state không tráo nghĩa. `aria-live` tiết chế. |
| `record-section`, `document-timeline` | Read-only source/evidence/events từ backend; không dựng audit event thay ledger. |
| `form-field` | Chuyển tiếp name/id/binding/required/disabled/error/hint. Một canonical input, không nhân đôi form cho mobile. |
| `form-actions`, `approval-panel` | Actions được phép theo quyền và state; rationale, confirmation, focus và lock command. |
| `empty-state`, `skeleton` | Empty vì filter/permission/no-data khác nhau; skeleton không chen số giả. |

Attribute forwarding phải giữ `wire:*`, `x-*`, `aria-*`, `data-*`, validation và form association. Không để wrapper làm mất nghĩa table/label/control. Alias CSS cũ được ghi nhận và bỏ dần khi màn đã chuyển.

## 7. Responsive và bàn phím

Desktop ≥960px có sidebar; dưới 960px dùng drawer. Prototype giữ hai cột record ở 768px để kiểm density, mobile <720px xếp một cột theo DOM: hồ sơ → đối chiếu → bằng chứng/lịch sử → quyết định. Production có thể xếp một cột record sớm hơn khi nhãn dài hoặc nội dung không còn đủ measure.

Bảng nhiều cột cuộn trong vùng được đặt tên/focusable; cột nhận dạng sticky trên mobile, số không bị ellipsis. Line editor ưu tiên cho sản phẩm và ô số dự kiến cùng xuất hiện ở viewport 390px; cột giá kế tiếp cuộn ngang. Không để table kéo tràn body; có lời nhắc cuộn và dấu hiệu phần còn lại, hỗ trợ cuộn bàn phím. Text/form reflow không phụ thuộc table scroll. Prototype đã đo 390, 768, 1280, 1440 và 2560px; cần kiểm zoom 200%, IME và soft keyboard ở production.

Skip link trước navigation, một main, heading/label chuẩn, focus-visible 2px và offset. Dialog dùng native modal: focus đi vào, Escape đóng, focus trả trigger. Nút không vô hiệu hóa focus outline; disabled dùng native semantics. Không làm cả row click khiến không chọn được chữ. Không dùng icon thay label thiết yếu.

## 8. Ranh giới nghiệm thu

Prototype chứa fixture công khai, không PII hoặc chứng từ thật. Nhãn bản mẫu và điều khiển preview nằm ngoài màn sản phẩm; chúng không chuyển sang production. Không public workbench thành route debug production.

Ảnh concept là tham chiếu hướng; HTML/CSS editable mới là đặc tả bố cục/state có thể đối chiếu. Capture ở `captures/` có manifest kiểm tra; ảnh đẹp không chứng nhận backend, quyền, command, tồn hoặc tải dữ liệu đúng.

Trước khi khóa root `DESIGN.md`, reviewer cần xác nhận: năm họ màn khác nhau và phù hợp nghiệp vụ; thứ tự dữ liệu/decision; tổng tồn 200 kg một dòng; palette/control contrast; desktop/mobile/dark; không field-only actions; các khoảng cách hợp lý. Sau khi khóa, mọi thay đổi hệ thống phải cập nhật token/component và ghi lý do, không sửa CSS rải rác để lách contract.
