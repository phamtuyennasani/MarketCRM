# MarketCRM — nguyên tắc thiết kế CRM Vue.js

Cập nhật ngày 04/12/2026. Kiến trúc đích: **Laravel backend · Vue.js CRM · Flutter mobile** theo [tài liệu kiến trúc](docs/architecture-laravel-vue-flutter.md). Đây là yêu cầu và hướng review thiết kế mới, **chưa khóa hệ thiết kế Vue hoặc nghiệm thu màn Vue**.

Hướng sáng, tinh gọn, xanh trầm từng được chọn cùng [năm prototype](docs/crm-ui-rebuild/prototypes/README.md), [review cũ](docs/evidence/CRM-office-design-review-20261204.md) và [DESIGN đề xuất cũ](docs/crm-ui-rebuild/prototypes/DESIGN.proposed.md) là tham khảo của đợt Livewire. Font, palette, tokens, density, breakpoint, dark/system và component Flux/Blade ở mốc đó cần được xác định/review lại cho Vue. Không tiếp tục source UI dở hoặc suy rằng tick RW cũ đã khóa thiết kế mới. [Plan UI hiện hành](PLAN_VIET_LAI_GIAO_DIEN_CRM.md) và [brief Vue](docs/crm-ui-rebuild/design-brief.md) mô tả bước tiếp theo.

## Phạm vi sản phẩm

CRM là nơi quản lý tại văn phòng, gồm sạp, sản phẩm/nhà cung cấp, nhân viên một sạp, khách sỉ/công nợ, thống kê, nhập kho Admin và giá theo dòng/lô, tồn kho và điều chỉnh có lịch sử/ghi chú. Bán hàng và tác nghiệp tại sạp dùng Flutter theo phạm vi đã chốt; quyền và giao dịch luôn do Laravel kiểm tra. [Phạm vi Admin](docs/crm-admin-scope.md) và [ma trận kênh](docs/crm-office-workflow.md) là chuẩn nghiệp vụ.

Không có POS, giỏ hàng, thao tác bán/thu tiền hoặc mở/chốt ca trong CRM. Header không có sạp thao tác, kỳ/ca/chế độ; mặc định xem tổng trong quyền. Sạp xuất hiện ở bộ lọc trang hoặc thông tin/form quản lý khi nghiệp vụ cần.

Sạp độc lập theo [quyết định bỏ điều chuyển](docs/crm-independent-sites.md). Danh mục dùng chung không làm chung tồn: nhập/lô/tồn/FIFO bán thuộc từng sạp. Không thiết kế menu, KPI hoặc command điều chuyển/trả nguồn/bù/TRANSIT mới. Dữ liệu cũ bảo toàn và audit theo phương án riêng; không tự zero, đóng, nhận, bù hay xóa để giao diện khớp mẫu.

**Trả hàng/hoàn tiền: CHO_KH_CHOT toàn phần** theo [sổ quyết định](docs/crm-counter-returns.md). Chưa chốt actor, kênh, phê duyệt, chính sách từng phần, cách chia hoàn/giảm nợ hoặc trạng thái. Không thiết kế nút, hàng chờ, form, thuật toán hoặc component tài chính cho phần này theo phương án Admin duyệt hay nhân viên Flutter xử lý ngay trước đây. Không tự mặc định F/C thủ công hoặc xử lý hồ sơ pending. Quyền đọc/lịch sử nếu cần cũng phải xác định contract, không coi là mô hình UI cuối cùng đã duyệt.

## Hướng cấu trúc để review

Màn hình phục vụ việc đọc số liệu, tìm đối tượng, kiểm tra căn cứ và thực hiện lệnh quản lý hợp lệ. Không dùng số liệu giả, KPI trang trí hoặc nhiều lớp card khiến dữ liệu chính khó thấy. Review từng họ màn bằng fixture nghiệp vụ và trạng thái thực:

- Tổng quan: bộ lọc cục bộ, số tổng có nguồn/mốc, biểu đồ có dữ liệu tương đương và liên kết báo cáo theo quyền.
- Danh sách: tìm/lọc, dữ liệu, số tổng khi có read model đáng tin, phân trang; trạng thái rỗng phải phân biệt chưa có dữ liệu với lọc không có kết quả.
- Hồ sơ/chứng từ: mã/trạng thái, số tổng, thông tin đối tượng, căn cứ/liên kết và lịch sử; action chỉ hiện khi đúng quyền và domain hỗ trợ.
- Form quản lý: nhóm trường/dòng hàng, validation, tóm tắt tác động và hành động chính; nhập kho/điều chỉnh có chứng từ, không sửa inline số dư.
- Phê duyệt/đối soát còn áp dụng: căn cứ, chênh lệch, bằng chứng và lý do/quyết định theo ma trận hiện hành; không suy ra quyền cho trả/hoàn đang chờ hoặc điều chuyển đã loại.

Hướng sáng, tinh gọn, xanh trầm có thể là phương án mở đầu. Vòng review Vue phải chốt lại navigation, palette semantic, typography tiếng Việt, density, spacing, overflow và responsive. Chưa đặt file token chính thức, đường dẫn component, thư viện UI hoặc kích thước cố định. `backend/resources/css/office/tokens.css`, `components/office`, Flux drawer và `wire:*` chỉ là hiện trạng nguồn cũ, không là contract Vue bắt buộc.

## Dữ liệu và thao tác

Bảng dùng cấu trúc semantic, tiêu đề/caption phù hợp, số căn phải và không cắt dấu/đơn vị. Giữ phân biệt null, 0, số âm, thiếu giá vốn và bị giới hạn quyền. Giá trị tài chính/lượng chính thức do Laravel trả theo domain; định dạng Vue phải giữ precision và không dùng JavaScript float để suy ra số nghiệp vụ. Filter/sort/pagination, URL/history và export thống nhất với contract Laravel được chốt.

Danh sách tồn chính là một dòng `(site_id, product_id)`, cộng đầy đủ lô sau khi áp quyền và trước phân trang. Hai lô 100+100 tại một sạp hiện **Tồn 200 kg**; cùng sản phẩm ở sạp khác vẫn là dòng khác. Khi có tách bán được/tạm giữ, nhãn phải nói rõ nghĩa và phạm vi lọc; tổng không được gọi thành lượng bán được. Lô, FIFO, chứng từ và lịch sử ở chi tiết. Cách mở chi tiết bằng route/drawer/disclosure cần review Vue, không khóa theo prototype cũ.

Admin nhập kho với một sạp/phiếu, sản phẩm, lượng, giá vốn/giá bán dự kiến từng dòng/lô. Điều chỉnh tồn nêu trước/chênh lệch/sau, phân bổ cần thiết, lý do/ghi chú và lịch sử. Không đổi sạp chứng từ/lô đã ghi hoặc tạo cặp điều chỉnh hai sạp để chuyển hàng. Chỉ dựng form khi API/ACL/transaction phù hợp; ảnh mẫu không chứng minh đã có nghiệp vụ server.

Mỗi vùng dữ liệu có full/loading/empty/error; thêm validation, dirty, pending, kết quả chưa rõ, stale và success khi contract nghiệp vụ cần. Kết quả chưa rõ không hiển thị thành công hoặc tự gửi lệnh mới: giữ định danh yêu cầu để tra cứu/retry theo contract. Stale yêu cầu tải/xem lại, không âm thầm ghi đè. Server xác thực lại quyền, dữ liệu, version và idempotency; disable/ẩn nút ở Vue không thay kiểm tra Laravel.

## Component và accessibility

Sau khi chốt cách tích hợp và thư viện, lập component contract Vue: input/output, sự kiện, state owner, semantics, validation/focus và cách gắn dữ liệu Laravel. Chỉ tạo thành phần thực sự dùng: shell/navigation, heading, filter, table/pagination, record/timeline, form/error, notice/loading/empty/error và command state cho lệnh đã được duyệt. Không tự sinh bulk action, sort, export hoặc giao dịch mới để làm đầy gallery.

Review keyboard/focus-visible, một main/H1, skip-link, nhãn control và lỗi liên kết field. Drawer/dialog có Escape và trả focus phù hợp; vùng cuộn bảng dùng được bằng bàn phím. Kiểm zoom 200%, tiếng Việt dài, số lớn, reduced-motion, responsive và tương phản; không dùng màu làm dấu hiệu duy nhất. Không animate tiền, hàng bảng hoặc biểu đồ để trang trí. Mục tiêu WCAG 2.2 AA cần kiểm chứng trên component và màn thực, không coi thư viện là bằng chứng đạt.

## Review và chuyển đổi

Cần review mẫu Vue cho dashboard, tồn gộp, hồ sơ/chứng từ, form nhập kho/giá và điều chỉnh tồn; bổ sung họ phê duyệt còn áp dụng theo phạm vi. Chốt state grid và component contract mới trước nhân rộng. Dữ liệu thử có nhãn sandbox, không đưa dữ liệu khách/chứng từ thật ra asset public.

Nghiệm thu riêng giao diện Vue, hợp đồng Laravel và client Flutter. Build/component/browser/accessibility của Vue, authorization/validation/transaction/API của Laravel, bảo mật xác thực/private file/export và đối chiếu số liệu đều phải có bằng chứng ở đúng revision. Livewire/Dusk office pilot và token cũ chỉ hỗ trợ đối chiếu phần còn áp dụng, không nghiệm thu Vue. Chỉ quyết định thu hồi source cũ khi có mapping, hết consumer và phương án rollback; lượt cập nhật này không đổi code hoặc database.
