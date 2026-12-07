# Quy định làm việc cho AI coding

**Điều hướng frontend review mới — 07/12/2026:** KH yêu cầu mọi link dùng router và URL trực tiếp `/dashboard`, `/purchase-plans`… không có tiền tố `/crm`. Riêng entry UI-only dùng Vue Router4, chưa gọi backend/API; xem [danh mục route](docs/crm-frontend-routes.md). Quyết định này cập nhật giới hạn “không cài Vue Router riêng” của lát cắt cũ bên dưới; không thay adapter/điều hướng Inertia đang có.

**Vòng UI đang thực hiện:** [kế hoạch giao diện Stitch mới](PLAN_GIAO_DIEN_CRM_STITCH.md) theo dõi source foundation/ST-001 đang review và checklist nghiệm thu mới; dữ liệu fixture, chưa nối backend. [Phạm vi thời gian Dashboard](docs/dashboard-time-scope.md) thay các nhãn “kỳ” cũ tại Dashboard.

**Quyết định KH mới nhất 07/12/2026:** [ngày ca](docs/crm-business-day.md) lấy ngày bắt đầu: 16h 07/12 đến sáng 08/12 là ca ngày 07/12. Nhãn chính/bộ lọc/biểu đồ dùng ngày ca; giữ timestamp mở/đóng và mốc tồn thực tế. Giai đoạn này dựng UI trước, chưa nối backend; làm sidebar/header tái sử dụng trước rồi tuần tự từ ST-001. Font CRM mới là **Inter cho chữ và số**, lịch dùng thư viện có khoảng Từ ngày–Đến ngày. Các hướng dẫn cũ khác với quyết định này nhường ưu tiên cho yêu cầu mới; tick lịch sử không chứng nhận vòng làm lại.

Áp dụng cho mọi AI coding làm việc trong repository MarketCRM. Xác định thư mục gốc từ Git và dùng đường dẫn tương đối từ repository để các máy cùng áp dụng được.

## Phân luồng ứng dụng

**Kiến trúc đã xác nhận (cập nhật 06/12/2026):** Laravel backend/domain/API · CRM Laravel Inertia + Vue · Flutter mobile theo [plan kiến trúc](docs/architecture-laravel-vue-flutter.md). Người dùng đã giao tiếp tục UI/UX Vue theo yêu cầu dự án; sau xác thực, lát cắt tiếp theo là shell CRM và tra cứu tồn gộp sản phẩm/sạp. Dùng Inertia 3, Vue 3, Vite/TypeScript và CSS riêng theo thiết kế xanh trầm trên Stitch, không cài UI kit hoặc Vue Router/Pinia riêng cho lát cắt này. Web dùng session guard `web` + CSRF; giữ Office REST JSON `/api/office/v1/*` và mobile `/api/v1/*` PAT/AuthDevice. Backend đã gỡ UI Livewire/Flux/Fortify/Dusk legacy; root Blade mới chỉ nạp ứng dụng Inertia. Frontend có xác thực, trang chính và tra cứu tồn; các màn quản lý khác còn chờ triển khai. Không phục hồi UI cũ hoặc tự bắt đầu Flutter. Deployment production và các module tiếp theo cần kiểm chứng riêng.

CRM dành cho Admin quản lý tại văn phòng theo [phạm vi Admin](docs/crm-admin-scope.md) và [ma trận phân luồng](docs/crm-office-workflow.md). Backend có action/API cho **nhập kho trực tiếp**, **điều chỉnh tồn bằng chứng từ có lịch sử, lý do, ghi chú** và ràng buộc nhân viên một sạp; không áp guard field-only chung cho hai lệnh quản lý này. Không thêm giỏ hàng, bán/thu tiền khách, xuất bán, nhập số cân kiểm kê, giao nhận tiền tại sạp hoặc mở/chốt ca trên Office API/CRM. Laravel kiểm quyền/kênh/sạp ở mọi entry point; Vue không tự quyết định quyền hoặc ghi sổ. Không phục hồi writer/route/snapshot Livewire đã thu hồi hoặc mở thêm quyền API Flutter. CRM mặc định xem tổng trong quyền, chỉ chọn sạp tại bộ lọc trang hoặc biểu mẫu quản lý cần sạp. Đối chiếu bằng chứng theo revision; backend có code không đồng nghĩa Vue/Flutter hoặc thiết bị thật đã nghiệm thu.

**Sạp độc lập:** [bỏ điều chuyển hàng giữa sạp](docs/crm-independent-sites.md) ở cả CRM, Flutter, API và tác vụ nền. Backend chặn writer cũ bằng `410 INTER_SITE_TRANSFER_DISABLED`, gồm trả nguồn, bù hai đầu và ngoại lệ Admin close/apply; không phục hồi theo plan/test cũ. Sản phẩm/NCC dùng danh mục chung, nhưng phiếu nhập/lô/tồn và FIFO bán thuộc từng sạp. Admin điều chỉnh tồn không được dùng để chuyển hàng giữa sạp. Giữ lịch sử và audit dữ liệu cũ trước phương án chuyển tiếp, không tự xóa/zero/đóng chứng từ hoặc loại số cũ khỏi đối chiếu; đọc lịch sử không được phát sinh thao tác ghi.

**Trả hàng đã được KH chốt và có backend:** ưu tiên cấn nợ hiện tại của đúng khách tại sạp bán gốc, phần dư hoàn tiền mặt theo [quy tắc trả/hoàn](docs/crm-counter-returns.md). Laravel tính C = min(R, D), F = R − C, nợ sau = D − C; không nhập F/C tùy ý hoặc cap theo nợ/tiền đã thu của riêng đơn. API tại sạp cho nhân viên đủ quyền xử lý không đợi Admin duyệt thường lệ; Flutter client chưa triển khai. Office API cung cấp lịch sử đơn/dòng trả, nợ trước–cấn–nợ sau, phải hoàn/đã chi/còn phải hoàn, người/thời điểm/lý do và chứng từ liên kết để Vue hiển thị sau này. Giữ phân biệt `DEBT_FIRST` và hồ sơ `LEGACY_MANUAL_SPLIT`; không tự tính lại/duyệt/chi hồ sơ cũ. Phải kiểm contract/quyền/trạng thái và chuyển tiếp ở revision bàn giao.

## Quy chuẩn giao diện CRM

Áp dụng cho mọi màn hình/component CRM viết mới hoặc chỉnh sửa sau này, theo Laravel Inertia + Vue và CSS riêng hiện hành. Dùng component dùng chung để giữ nhất quán giữa các trang.

**Phạm vi giao diện hiện tại theo yêu cầu người dùng ngày 07/12/2026:** ưu tiên bản Sáng trên desktop, nội dung CRM dùng toàn bộ chiều rộng khả dụng của màn hình sau sidebar và khoảng đệm. Kích thước frame Stitch là mốc tham chiếu để giữ bố cục, màu, font và control, không phải giới hạn chiều rộng trang khi triển khai. Form, bảng và các khối chính phải giãn theo viewport desktop, không đóng khung ở 1280px. Các phần tử bên trong cũng phải phân bổ kích thước hợp lý theo không gian và loại dữ liệu: cột tên/sản phẩm được ưu tiên bề rộng, ô chọn/ô nhập co giãn trong cột, trường số/ngày và nút có giới hạn vừa đủ đọc và thao tác; không giữ máy móc mọi chiều rộng pixel của frame hoặc kéo dài tất cả control bằng nhau. CRM chưa cần làm hoặc QA mobile ở thời điểm này; không mở thêm hạng mục mobile cho đợt hiện tại. Các kiểm chứng mobile đã có vẫn là bằng chứng lịch sử, không thay đổi phạm vi Flutter riêng.

- **Stitch đã được KH duyệt — bắt buộc giống 100%:** lấy từng frame của [dự án Stitch](https://stitch.google.com/projects/12100456644064816762) làm mẫu triển khai và nghiệm thu, không tự thiết kế lại hoặc thay bằng bố cục CRUD chung. Giữ đúng bố cục, tỷ lệ, typography, màu, spacing, control, bảng, tab, form và modal/drawer của cả Sáng/Tối; dùng dữ liệu thật theo quyền và không mở nghiệp vụ trái ma trận. Theo dõi kiểm kê MCP hiện tại **91 frame Sáng + 89 frame Tối = 180 frame CRM/QA** trong [checklist màn hình](DANH_SACH_MAN_HINH_CRM_STITCH.md); hai frame Header bổ sung chưa có bản Tối. Theo yêu cầu mới nhất ngày 07/12/2026, checklist chính chỉ đánh dấu **bản Sáng**: tick khi đã triển khai/kiểm tra phạm vi Sáng có bằng chứng. Đăng nhập (ST-022) và quên mật khẩu đã hoàn tất, loại khỏi checklist làm tiếp; kiểm kê gốc vẫn giữ 91 frame Sáng nhưng phạm vi triển khai còn 90 mục (quên mật khẩu không có dòng riêng). **Bản Tối làm sau, theo dõi riêng và không chặn tick Sáng.** Các sai khác hình thức, workflow phụ thuộc và gate còn mở vẫn giữ rõ trong bằng chứng; tick tiến độ Sáng không tự chứng nhận toàn cặp Sáng/Tối đạt 100%.

- **CRM có animation:** thêm hiệu ứng vào trang/chuyển màn, mở/đóng modal, dropdown và phản hồi hover/focus/nhấn, loading, đổi trạng thái. Chuyển động nhẹ, có mục đích và đồng bộ nhịp; ưu tiên `transform`/`opacity`, không làm giật layout, chạy hiệu ứng lặp gây xao nhãng hoặc cản thao tác. Tôn trọng `prefers-reduced-motion`, dọn timer/listener khi unmount và giữ focus khi chuyển màn.
- **Control phải được CSS:** input, textarea, checkbox, radio button, switch, select, button và các control khác phải có kiểu dáng riêng đồng bộ về màu, viền, bo góc, khoảng cách và kích thước; không để giao diện mặc định của trình duyệt. Có trạng thái hover, focus-visible, checked/selected, disabled, loading và lỗi khi phù hợp; áp dụng bản Sáng desktop trong đợt hiện tại; bản Tối làm sau, CRM mobile chưa thuộc phạm vi. Giữ phần tử HTML đúng ngữ nghĩa, label, điều khiển bàn phím và thông báo accessible; có thể dùng control native làm nền cho CSS, giữ fallback native khi forced colors cần để dễ dùng.
- **Select có tìm kiếm:** select/combobox chọn danh mục hoặc danh sách dữ liệu phải có ô tìm kiếm (khách hàng, nhà cung cấp, sản phẩm, nhân viên, sạp…). Hỗ trợ bàn phím, focus/đóng bằng Escape, lựa chọn hiện tại, xóa lựa chọn nếu cho phép và trạng thái loading/lỗi/rỗng/không có kết quả. Danh sách lớn tìm kiếm/phân trang qua API theo quyền hiện có, không tải toàn bộ dữ liệu chỉ để lọc ở client; tránh kết quả request cũ ghi đè kết quả mới. Với vài lựa chọn cố định như sáng/tối/theo thiết bị, dùng nhóm icon/radio/segmented control đã CSS nếu rõ ràng hơn, không bắt buộc ô tìm kiếm vô ích.
- **Phản hồi biểu mẫu:** dùng toast tiếng Việt cho lỗi required/constraint thay bubble mặc định; mỗi lần chỉ một thông báo trực quan cho cùng lỗi, vẫn có viền lỗi, mô tả accessible và focus ô cần sửa. Toast tự tắt sau 5 giây, lỗi mới tính lại thời gian và có nút đóng; giữ validation/ủy quyền phía Laravel. Không gạch chân liên kết khi hover, dùng đổi màu/focus rõ.
- **Kiểm trước bàn giao UI:** chạy build/typecheck phù hợp, kiểm trực tiếp desktop co giãn, bản Sáng, chuột/bàn phím, trạng thái biểu mẫu và giảm chuyển động trong phạm vi thay đổi; bản Tối theo dõi ở đợt sau. Ghi rõ phần thực kiểm và phần còn chờ; không thêm thư viện animation/UI chỉ để thay thế component đang đáp ứng yêu cầu.

## Tự lưu mốc sau mỗi hạng mục lớn

Sau khi hoàn thành một hạng mục lớn, tự thực hiện đầy đủ quy trình dưới đây trước khi chuyển sang hạng mục lớn tiếp theo hoặc kết thúc phiên.

Hạng mục lớn gồm một bước Bxx trong plan, một tính năng hoàn chỉnh, một nhóm sửa lỗi hoặc một đợt tối ưu có kết quả kiểm tra. Mỗi hạng mục có thể gồm nhiều file và nhiều checkbox.

1. Chạy kiểm tra phù hợp với phần đã làm và xử lý các lỗi phát hiện được.
2. Cập nhật checkbox đã hoàn thành trong `PLAN_KY_THUAT_CRM_FLUTTER.md`, tiến độ trong `docs/implementation-progress.md` và bằng chứng liên quan. Ghi kết quả thực chạy và phần còn chờ.
3. Xác định database ứng dụng nguồn có thay đổi schema hoặc dữ liệu hay không. Chỉ khi có thay đổi mới tự backup thành file SQL trong `backups/database/`, theo hướng dẫn tại `backups/database/README.md`. Nếu database không thay đổi, bỏ qua bước backup và dọn bản cũ.
4. Khi có backup mới: kiểm tra bản backup, tạo manifest; sau khi xác minh thành công, xóa các bản SQL và manifest cũ của cùng database trong thư mục, chỉ giữ bộ mới nhất, rồi cập nhật README.
5. Commit source, checklist và tài liệu thuộc hạng mục vừa hoàn thành. Nếu có backup mới, commit cả SQL/manifest mới và việc xóa các bản cũ.
6. Push commit lên remote và nhánh đang theo dõi, rồi kiểm tra remote đã nhận đúng commit.
7. Báo ngắn gọn hạng mục hoàn thành, kết quả kiểm tra, mã commit và nhánh đã push. Nếu có backup, ghi file SQL mới; nếu bỏ qua, ghi rõ database không thay đổi.

Người dùng đã cho phép tự backup SQL không mã hóa khi database thay đổi, xóa bản backup cũ sau khi bản mới được xác minh thành công, commit và push theo quy trình này. Chủ động thực hiện mỗi lần đến mốc hoàn thành.

## Khi nào cần backup

- Xét database ứng dụng nguồn đang dùng trong workspace hoặc database được người dùng chỉ định. Thay đổi ở database test/browser, fixture và database xác minh tạm không làm phát sinh backup cho database nguồn.
- Thay đổi thực tế gồm migration/DDL đã áp dụng, seed/import hoặc thêm/sửa/xóa dữ liệu trên database nguồn. Chỉ sửa source, giao diện, tài liệu hoặc viết migration chưa chạy trên nguồn thì không cần backup nếu database nguồn vẫn giữ nguyên.
- Khi cần đối chiếu với bản backup gần nhất, dùng fingerprint chuẩn hóa của schema và dữ liệu cùng danh tính database trong manifest. Không chỉ dựa vào số dòng, số migration hoặc checksum file SQL, vì dữ liệu có thể đổi mà số dòng giữ nguyên và dump có thể khác timestamp.
- Nếu đã có bản backup được xác minh bao phủ đúng trạng thái hiện tại của nguồn, dùng lại bản đó; không tạo thêm một bản trùng trạng thái. Nếu chưa xác định được trạng thái nguồn sau một thao tác ghi, kiểm tra lại trước khi kết luận không cần backup.
- Với hạng mục chỉ sửa tài liệu, nếu xác nhận database nguồn không thay đổi thì bỏ qua backup và dọn bản cũ.

## Yêu cầu cho bản backup

- Nguồn mặc định là database dev của MarketCRM đang dùng trong workspace. Lấy thông tin từ cấu hình kết nối thực tế và xác minh tên database, host, port, phiên bản MySQL. Với môi trường khác, dùng database đã được người dùng chỉ định cho nhiệm vụ.
- Sao lưu đầy đủ schema và dữ liệu ứng dụng bằng công cụ phù hợp với máy chủ. Với InnoDB, dùng snapshot nhất quán như `mysqldump --single-transaction`.
- Đặt tên `<database>-<YYYYMMDDTHHMMSSZ>.sql` theo UTC.
- Kiểm tra lệnh xuất thành công, SQL có nội dung và phạm vi đúng database nguồn. Lưu file `.manifest.json` cùng tên, gồm thời điểm, database, phiên bản MySQL, profile, số migration đã áp dụng, kích thước và SHA-256 của SQL, cùng kết quả xác minh thực tế.
- Thử khôi phục vào database trống riêng khi môi trường hỗ trợ và ghi kết quả. Đích xác minh phải tách khỏi database đang sử dụng.
- Ghi file SQL hoàn chỉnh rồi mới đưa vào Git. Dùng cấu hình credential riêng của từng máy và giữ credential trong vùng private.
- Chỉ sau khi SQL mới và manifest đã được kiểm tra thành công mới xóa các bộ SQL/manifest cũ của cùng database trong `backups/database/`. Nếu xuất, kiểm tra hoặc khôi phục thử thất bại, giữ nguyên bản cũ và xử lý lỗi trước khi dọn.
- Chỉ một tiến trình được backup/dọn bản cũ của cùng database tại một thời điểm; phối hợp với các agent khác để tránh xóa file đang được tạo hoặc xác minh.
- Thư mục chỉ giữ bộ SQL và manifest mới nhất của mỗi database sau lần backup thành công. Giữ README và các file hướng dẫn; cập nhật danh sách/đường dẫn backup hiện hành. Bằng chứng cần tham chiếu SQL cũ phải dẫn tới commit Git còn chứa file đó. Không viết lại lịch sử hoặc force-push để xóa chúng.
- Chỉ đưa bản SQL ứng dụng cùng manifest vào `backups/database/`. Giữ `.env`, mật khẩu kết nối, APP_KEY, private key và cấu hình client MySQL trong vùng private.

## Yêu cầu khi commit và push

- Rà `git status` và diff, stage các thay đổi thuộc hạng mục. Chỉ stage SQL/manifest mới và việc xóa bản cũ khi có backup mới đã được xác minh. Giữ các thay đổi ngoài phạm vi của người dùng để xử lý theo công việc tương ứng.
- Viết commit message mô tả kết quả đã hoàn thành. Xác định remote và nhánh từ Git hiện tại, dùng cấu hình upstream nếu có.
- Push theo luồng Git thông thường. Khi remote có thay đổi mới, fetch và tích hợp phù hợp với lịch sử nhánh, chạy lại kiểm tra phần bị ảnh hưởng rồi thử push tiếp.
- Giữ lịch sử Git của người dùng. Force-push, reset hoặc xóa dữ liệu cần chỉ dẫn rõ ràng của người dùng.
- Nếu backup, commit hoặc push lỗi, tự chẩn đoán và thử khắc phục trong phạm vi đã được giao. Khi cần đầu vào hoặc quyền truy cập mới, ghi rõ bước đã thành công, bước còn chờ và nguyên nhân cụ thể. Chỉ báo push thành công sau khi xác minh remote.
