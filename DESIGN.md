# MarketCRM — nguyên tắc thiết kế CRM Vue.js

**Quyết định KH mới nhất 07/12/2026:** [ngày ca](docs/crm-business-day.md) lấy ngày bắt đầu: 16h 07/12 đến sáng 08/12 là ca ngày 07/12. Nhãn chính/bộ lọc/biểu đồ dùng ngày ca; giữ timestamp mở/đóng và mốc tồn thực tế. Giai đoạn này dựng UI trước, chưa nối backend; làm sidebar/header tái sử dụng trước rồi tuần tự từ ST-001. Font CRM mới là **Inter cho chữ và số**, lịch dùng thư viện có khoảng Từ ngày–Đến ngày. Các hướng dẫn cũ khác với quyết định này nhường ưu tiên cho yêu cầu mới; tick lịch sử không chứng nhận vòng làm lại.

Cập nhật ngày 06/12/2026. Kiến trúc đích: **Laravel backend · Vue.js CRM · Flutter mobile** theo [tài liệu kiến trúc](docs/architecture-laravel-vue-flutter.md). Frontend hiện hành dùng Be Vietnam Pro, palette xanh trầm sáng/tối và CSS riêng từ `UI-AUTH`; `UI-STOCK` mở rộng thành shell và màn tra cứu tồn. Các nguyên tắc dưới đây tiếp tục dùng để review từng module; không coi một màn pilot là nghiệm thu toàn CRM.

Hướng sáng, tinh gọn, xanh trầm từng được chọn cùng [năm prototype](docs/crm-ui-rebuild/prototypes/README.md), [review cũ](docs/evidence/CRM-office-design-review-20261204.md) và [DESIGN đề xuất cũ](docs/crm-ui-rebuild/prototypes/DESIGN.proposed.md) là tham khảo của đợt Livewire. Font, palette, tokens, density, breakpoint, dark/system và component Flux/Blade ở mốc đó cần được xác định/review lại cho Vue. Không tiếp tục source UI dở hoặc suy rằng tick RW cũ đã khóa thiết kế mới. [Plan UI hiện hành](PLAN_VIET_LAI_GIAO_DIEN_CRM.md) và [brief Vue](docs/crm-ui-rebuild/design-brief.md) mô tả bước tiếp theo.

## Phạm vi sản phẩm

CRM là nơi quản lý tại văn phòng, gồm sạp, sản phẩm/nhà cung cấp, nhân viên một sạp, khách sỉ/công nợ, thống kê, nhập kho Admin và giá theo dòng/lô, tồn kho và điều chỉnh có lịch sử/ghi chú. Bán hàng và tác nghiệp tại sạp dùng Flutter theo phạm vi đã chốt; quyền và giao dịch luôn do Laravel kiểm tra. [Phạm vi Admin](docs/crm-admin-scope.md) và [ma trận kênh](docs/crm-office-workflow.md) là chuẩn nghiệp vụ.

Không có POS, giỏ hàng, thao tác bán/thu tiền hoặc mở/chốt ca trong CRM. Header không có sạp thao tác, kỳ/ca/chế độ; mặc định xem tổng trong quyền. Sạp xuất hiện ở bộ lọc trang hoặc thông tin/form quản lý khi nghiệp vụ cần.

Sạp độc lập theo [quyết định bỏ điều chuyển](docs/crm-independent-sites.md). Danh mục dùng chung không làm chung tồn: nhập/lô/tồn/FIFO bán thuộc từng sạp. Không thiết kế menu, KPI hoặc command điều chuyển/trả nguồn/bù/TRANSIT mới. Dữ liệu cũ bảo toàn và audit theo phương án riêng; không tự zero, đóng, nhận, bù hay xóa để giao diện khớp mẫu.

**Trả hàng/hoàn tiền đã chốt: ưu tiên cấn nợ, phần dư hoàn tiền mặt** theo [quy tắc hiện hành](docs/crm-counter-returns.md). Laravel tính R từ đúng dòng/kg thực trả và giao dịch gốc, lấy D là nợ hiện tại hợp lệ của đúng khách tại sạp bán gốc, rồi tự tính **C = min(R, D), F = R − C, nợ sau = D − C**. Không dùng nợ riêng của đơn/nợ sạp khác, chia tỷ lệ hoặc cho nhập tay C/F; D thiếu/chưa xác minh không là 0. Nhân viên có quyền thực hiện qua Flutter tại sạp gốc, không đợi Admin duyệt thường lệ. CRM quản lý danh sách/chi tiết, lịch sử khách và báo cáo; không nhận trả hoặc chi tiền mặt hộ sạp. Contract, nhãn trạng thái/ngoại lệ và UI mới còn cần đặc tả/kiểm chứng, không coi quy tắc đã chốt là runtime đã có.

## Hướng cấu trúc để review

Màn hình phục vụ việc đọc số liệu, tìm đối tượng, kiểm tra căn cứ và thực hiện lệnh quản lý hợp lệ. Không dùng số liệu giả, KPI trang trí hoặc nhiều lớp card khiến dữ liệu chính khó thấy. Review từng họ màn bằng fixture nghiệp vụ và trạng thái thực:

- Tổng quan: bộ lọc cục bộ, số tổng có nguồn/mốc, biểu đồ có dữ liệu tương đương và liên kết báo cáo theo quyền.
- Danh sách: tìm/lọc, dữ liệu, số tổng khi có read model đáng tin, phân trang; trạng thái rỗng phải phân biệt chưa có dữ liệu với lọc không có kết quả.
- Hồ sơ/chứng từ: mã/trạng thái, số tổng, thông tin đối tượng, căn cứ/liên kết và lịch sử; action chỉ hiện khi đúng quyền và domain hỗ trợ.
- Form quản lý: nhóm trường/dòng hàng, validation, tóm tắt tác động và hành động chính; nhập kho/điều chỉnh có chứng từ, không sửa inline số dư.
- Lịch sử trả/hoàn: tìm/lọc, hồ sơ nguồn, R/D trước/C/F/D sau và đối chiếu từng lần thực chi/còn phải hoàn; liên kết sổ khách, đơn và chứng từ.
- Phê duyệt/đối soát còn áp dụng: căn cứ, chênh lệch, bằng chứng và lý do/quyết định theo ma trận hiện hành; không thêm duyệt trả/hoàn thường lệ hoặc phục hồi điều chuyển đã loại.

Hướng sáng, tinh gọn, xanh trầm có thể là phương án mở đầu. Vòng review Vue phải chốt lại navigation, palette semantic, typography tiếng Việt, density, spacing, overflow và responsive. Chưa đặt file token chính thức, đường dẫn component, thư viện UI hoặc kích thước cố định. `backend/resources/css/office/tokens.css`, `components/office`, Flux drawer và `wire:*` chỉ là hiện trạng nguồn cũ, không là contract Vue bắt buộc.

## Dữ liệu và thao tác

Bảng dùng cấu trúc semantic, tiêu đề/caption phù hợp, số căn phải và không cắt dấu/đơn vị. Giữ phân biệt null, 0, số âm, thiếu giá vốn và bị giới hạn quyền. Giá trị tài chính/lượng chính thức do Laravel trả theo domain; định dạng Vue phải giữ precision và không dùng JavaScript float để suy ra số nghiệp vụ. Filter/sort/pagination, URL/history và export thống nhất với contract Laravel được chốt.

Danh sách tồn chính là một dòng `(site_id, product_id)`, cộng đầy đủ lô sau khi áp quyền và trước phân trang. Hai lô 100+100 tại một sạp hiện **Tồn 200 kg**; cùng sản phẩm ở sạp khác vẫn là dòng khác. Khi có tách bán được/tạm giữ, nhãn phải nói rõ nghĩa và phạm vi lọc; tổng không được gọi thành lượng bán được. Lô, FIFO, chứng từ và lịch sử ở chi tiết. Cách mở chi tiết bằng route/drawer/disclosure cần review Vue, không khóa theo prototype cũ.

Admin nhập kho với một sạp/phiếu, sản phẩm, lượng, giá vốn/giá bán dự kiến từng dòng/lô. Điều chỉnh tồn nêu trước/chênh lệch/sau, phân bổ cần thiết, lý do/ghi chú và lịch sử. Không đổi sạp chứng từ/lô đã ghi hoặc tạo cặp điều chỉnh hai sạp để chuyển hàng. Chỉ dựng form khi API/ACL/transaction phù hợp; ảnh mẫu không chứng minh đã có nghiệp vụ server.

Mỗi vùng dữ liệu có full/loading/empty/error; thêm validation, dirty, pending, kết quả chưa rõ, stale và success khi contract nghiệp vụ cần. Kết quả chưa rõ không hiển thị thành công hoặc tự gửi lệnh mới: giữ định danh yêu cầu để tra cứu/retry theo contract. Stale yêu cầu tải/xem lại, không âm thầm ghi đè. Server xác thực lại quyền, dữ liệu, version và idempotency; disable/ẩn nút ở Vue không thay kiểm tra Laravel.

## Lịch sử trả/hoàn và công nợ

Danh sách CRM lọc theo sạp, khách, thời gian hoặc kỳ và trạng thái từ Laravel. Chi tiết gồm phiếu trả/đơn/dòng gốc, sản phẩm/kg thực trả và lũy kế, lý do/tình trạng hàng; R, D trước, C, F và D sau được hiển thị từ snapshot server. D là nợ cộng dồn tại sạp ở lúc ghi sổ, kể cả nợ từ lần mua khác; lần thu/trả về sau không thay cách chia của phiếu đã ghi. Liên kết bút **cấn nợ do trả hàng** riêng với thu nợ bằng tiền, kèm actor/kênh/ngày giờ/ghi chú/căn cứ và audit sửa/đảo.

Tách F phải hoàn, tổng thực chi, còn phải hoàn và từng phiếu chi có người giao/nhận, quỹ/ca, thời điểm. Chưa giao tiền, thiếu quỹ hoặc mất phản hồi không hiển thị đã hoàn. C = 0 không tạo bút giảm nợ 0; F = 0 không tạo phiếu chi. Báo cáo tách giá trị hàng trả/cấn nợ/tiền hoàn thực chi/còn phải hoàn, không ghi C thành thu tiền, giảm nợ lần hai bằng F hoặc trừ doanh thu hai lần. Nhãn/enum trạng thái chi tiết và ngoại lệ được thiết kế từ contract server, không tự dựng workflow từ hình cũ.

Khi D/nguồn/phiên bản đổi, Flutter phải hiển thị preview server mới trước xác nhận; CRM đọc lịch sử kết quả và trạng thái có thật, không tự tính lại bằng nợ hiện tại hoặc sửa C/F. Test mới cần chứng minh quy tắc cấn nợ trước và actual payout; test Admin/manual F/C cũ chỉ là bằng chứng lịch sử. Giữ hồ sơ legacy theo chính sách đã ghi, không áp công thức ngược, tự duyệt/chi hoặc xóa/sửa đè. Lịch sử CRM được thiết kế khi contract/read model sẵn sàng; không thêm POS hoặc hàng chờ duyệt thường lệ.

## Component và accessibility

Sau khi chốt cách tích hợp và thư viện, lập component contract Vue: input/output, sự kiện, state owner, semantics, validation/focus và cách gắn dữ liệu Laravel. Chỉ tạo thành phần thực sự dùng: shell/navigation, heading, filter, table/pagination, record/timeline, form/error, notice/loading/empty/error và command state cho lệnh đã được duyệt. Không tự sinh bulk action, sort, export hoặc giao dịch mới để làm đầy gallery.

Review keyboard/focus-visible, một main/H1, skip-link, nhãn control và lỗi liên kết field. Drawer/dialog có Escape và trả focus phù hợp; vùng cuộn bảng dùng được bằng bàn phím. Kiểm zoom 200%, tiếng Việt dài, số lớn, reduced-motion, responsive và tương phản; không dùng màu làm dấu hiệu duy nhất. Không animate tiền, hàng bảng hoặc biểu đồ để trang trí. Mục tiêu WCAG 2.2 AA cần kiểm chứng trên component và màn thực, không coi thư viện là bằng chứng đạt.

## Review và chuyển đổi

Cần review mẫu Vue cho dashboard, tồn gộp, hồ sơ/chứng từ, form nhập kho/giá và điều chỉnh tồn; bổ sung họ phê duyệt còn áp dụng theo phạm vi. Chốt state grid và component contract mới trước nhân rộng. Dữ liệu thử có nhãn sandbox, không đưa dữ liệu khách/chứng từ thật ra asset public.

Nghiệm thu riêng giao diện Vue, hợp đồng Laravel và client Flutter. Build/component/browser/accessibility của Vue, authorization/validation/transaction/API của Laravel, bảo mật xác thực/private file/export và đối chiếu số liệu đều phải có bằng chứng ở đúng revision. Livewire/Dusk office pilot và token cũ chỉ hỗ trợ đối chiếu phần còn áp dụng, không nghiệm thu Vue. Chỉ quyết định thu hồi source cũ khi có mapping, hết consumer và phương án rollback; lượt cập nhật này không đổi code hoặc database.
