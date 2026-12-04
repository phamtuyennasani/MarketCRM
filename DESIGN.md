# MarketCRM — hệ thiết kế CRM văn phòng

Khóa ngày 04/12/2026 sau review năm prototype và màn tồn kho có dữ liệu sandbox. Hướng người dùng chọn: **sáng, tinh gọn, xanh trầm**. [Review](docs/evidence/CRM-office-design-review-20261204.md), [bộ mẫu và giới hạn](docs/crm-ui-rebuild/prototypes/README.md), [đặc tả chi tiết](docs/crm-ui-rebuild/prototypes/DESIGN.proposed.md). Đây là chuẩn để triển khai tiếp, không phải tuyên bố toàn bộ CRM đã chuyển đổi.

## Công việc và cấu trúc

CRM phục vụ quản lý, tra cứu tổng và phê duyệt tại văn phòng. Bán hàng, thu tiền và thực hiện tại sạp qua Flutter/API theo [ma trận kênh](docs/crm-office-workflow.md). Không có sạp thao tác, kỳ/ca/chế độ bán hàng trong header. Sạp chỉ ở filter trang hoặc form quản lý.

Chữ ký thị giác: dải tổng phẳng → bảng số liệu/căn cứ → vùng quyết định. Không hero, trend giả, dashboard card lặp hay card lồng nhau. Mỗi họ màn có bố cục phục vụ công việc riêng:

- Tổng quan: filter, dải số thực, biểu đồ có bảng tương đương, liên kết hàng chờ theo quyền.
- Danh sách: heading, tìm/lọc, tổng nếu có query đáng tin, bảng, phân trang.
- Chứng từ: mã/trạng thái, số tổng, metadata, căn cứ, phân bổ và lịch sử.
- Form quản lý: metadata, nhóm trường/dòng hàng, tóm tắt và action có căn cứ.
- Phê duyệt: đối chiếu/bằng chứng bên trái; lý do/quyết định bên phải. Số thực tế chỉ đọc.

## Token và mật độ

Nguồn chính thức là `backend/resources/css/office/tokens.css`. Mọi màu/font dùng token `--office-*`; alias `--crm-*` chỉ phục vụ adapter tương thích. Prototype có màu neutral hơi khác; production tokens là chuẩn. Chữ graphite, canvas sáng, surface trung tính, một màu nhấn xanh; dark dùng bảng token riêng và giữ theme system của Flux.

Instrument Sans tự host 400/500/600, một family. Body16px; bảng/control desktop14px; input mobile16px; H1 28px, H2 18–20px; số tổng24px. Dùng tabular numerals. Không tracked capitals, chữ nghiêng trang trí hay dấu chấm giữa metadata.

Sidebar248px, nhóm nhiệm vụ tối đa hai cấp: Tổng quan; Kho và điều chuyển; Đơn hàng và nhập hàng; Tiền và công nợ; Báo cáo; Danh mục; Quản trị. Hộp thư/tài khoản cố định ở cuối. Nhóm không quyền không render, nhóm hiện hành mở; không cắt mất tên menu. Flux drawer ở breakpoint1024px để giữ đúng primitive đã cài.

Workspace max1600px, gutter32/24/16px. Spacing theo4px; section24–32px. Bảng ưu tiên chiều rộng dữ liệu, row khoảng45–48px, form row cao theo nội dung. Border control dùng `--office-control-rule`, tách khỏi separator `--office-rule`. Radius control6px, panel10px. Control desktop38–40px; pointer coarse44px trở lên. Không dùng opacity đơn độc cho disabled.

## Component và trạng thái

`components/office` là contract dùng chung: page-heading/filter-toolbar/table/pagination; record-header/record-section/timeline/approval-panel; input/select/textarea/form-actions; notice/empty-state/skeleton/status-badge; financial-command. Attributes `wire:*`, name, dusk và validation chuyển tới đúng native control. Input/Select/Textarea merge ARIA, error ghi đè invalid và liên kết error ID; caller dùng form-field trực tiếp phải nối ARIA tương ứng.

Bảng có caption, vùng cuộn được đặt tên/focusable, số căn phải và không ellipsis. Hiện gợi ý khi thật sự cần cuộn ngang; giữ cột nhận dạng ở bảng tồn trên mobile. Không biến toàn row thành nút. Numeric display dùng formatter chuỗi chính xác, không JS float; không làm tròn để vừa cột.

Mỗi vùng dữ liệu có full/loading/empty/error. Skeleton giữ hình và chiều cao vùng dữ liệu; loading không cho thao tác payload cũ. Empty chỉ dẫn thay filter hoặc action thực được phép. Lỗi có hướng khắc phục. Form/approval có validation, readonly, dirty, pending/unknown, stale và success khi domain hỗ trợ; không tạo state giao dịch cho màn đọc.

Unknown giữ nguyên request key/payload, khóa command, chỉ lookup/retry cùng yêu cầu. Stale buộc xem lại; không tự gửi tiếp. Giữ state machine của financial-command và money-input. Không bật lại command field-only qua template hay signed snapshot cũ.

## Tồn kho và tương tác

Danh sách tồn chính là một dòng `(site_id, product_id)`; cộng mọi lô trước paginate. Hai lô100+100 tại một sạp thành **Tồn200kg**. Tổng tại sạp gồm SELLABLE+HOLD, loại TRANSIT. Giữ scope, decimal, as_of và mốc cập nhật. Lô/FIFO/lịch sử chỉ trong chi tiết, không đẩy người đọc tới từng lô để biết tổng.

Chi tiết tồn dùng vùng disclosure inline thay modal của prototype: không sao chép dữ liệu giao dịch, mở focus/cuộn tới căn cứ, đóng trả focus trigger. Filter giữ URL; filter thay đổi không giành focus. Mọi drawer/dialog dùng primitive có Escape/focus-return; không tự tạo trap mới.

Skip-link tới `#crm-main-content`, một main/H1, focus-visible tức thời. Micro motion120ms chỉ phục vụ state, reduced-motion tắt chuyển động. Không animate số/chart/table; override transition-all/height của primitive trong office bundle. Kiểm light/dark/system, desktop/tablet/mobile, bàn phím, zoom và số lớn trong các wave thực tế; token contrast không thay audit accessibility toàn sản phẩm.

## Rollout và ngoại lệ

Giữ stack Laravel/Livewire/Blade/Flux hiện có. Resolver phía server chuyển view và shell cùng module; mỗi request một bundle. Qua ranh giới presentation dùng full navigation để tránh giữ stylesheet cũ. Không tạo URL v2, route debug công khai hay quyền ở client.

Workbench là fixture ngoại tuyến, không chuyển control preview/số minh họa sang production. Token và cấu trúc trên đã khóa; các wave phải review state/binding/quyền thực trước khi bật. Chưa có chứng nhận screen reader, soft keyboard/IME hay WCAG toàn CRM. Mọi thay đổi hệ thống sau mốc này cập nhật component/token và bằng chứng, không sửa CSS riêng để lách contract.
