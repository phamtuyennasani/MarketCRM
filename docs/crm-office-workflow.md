# Ranh giới CRM văn phòng và Flutter tại điểm bán

Quyết định mới nhất ngày 04/12/2026: **mỗi sạp nhập/tồn/bán riêng, không điều chuyển hàng giữa sạp** theo [phạm vi sạp độc lập](crm-independent-sites.md). CRM dành cho Admin quản lý, nhập kho trực tiếp và điều chỉnh tồn có lịch sử/ghi chú; nhân viên một sạp tác nghiệp qua Flutter. [Phạm vi Admin](crm-admin-scope.md) nêu chức năng còn giữ. Các quy tắc cũ cho chuyển/trả nguồn/bù hàng trên Flutter hoặc ngoại lệ Admin close/apply đều hết hiệu lực.

**Kiến trúc đích:** Laravel backend/domain/API · Vue.js CRM · Flutter mobile theo [plan hiện hành](architecture-laravel-vue-flutter.md). Livewire/Blade/Flux và test UI cũ là baseline lịch sử đã thu hồi. Backend đã chọn REST JSON `/api/office/v1/*` cho Vue SPA với Sanctum session cookie + CSRF; `/api/v1/*` của mobile giữ PAT/AuthDevice. Vue client, phiên bản/UI kit và deploy frontend chưa triển khai/chốt.

**KH đã chốt trả/hoàn:** [ưu tiên cấn nợ, phần dư hoàn tiền mặt](crm-counter-returns.md). Với R là giá trị hàng trả và D là nợ hiện tại của khách tại sạp bán gốc, Laravel tính C=min(R,D), F=R−C, nợ sau=D−C; không nhập cách chia thủ công hoặc giới hạn theo nợ lúc mua của riêng đơn. Nhân viên có quyền thao tác Flutter tại sạp, không đợi Admin duyệt thường lệ. CRM quản lý lịch sử đơn/dòng trả, nợ trước–cấn–nợ sau, phải hoàn/đã chi/còn lại, người/thời điểm/lý do và chứng từ liên kết. Backend đã có `DEBT_FIRST`, preview/ghi sổ nguyên tử và API lịch sử; Vue và Flutter chưa xây dựng. Hồ sơ cũ giữ `LEGACY_MANUAL_SPLIT`, không tự duyệt/chi hoặc tính lại. Kiểm chứng hiện hành theo checklist ALIGN và bằng chứng đúng revision, tách khỏi nghiệm thu giao diện/thiết bị.

## Phạm vi sản phẩm

CRM là nơi Admin quản lý sạp, sản phẩm, nhà cung cấp, nhân viên, khách sỉ; xem thống kê sản phẩm/đơn hàng/dòng tiền, công nợ; tạo phiếu nhập và nhập kho, cập nhật giá theo lô, điều chỉnh tồn và đối soát/phê duyệt. Flutter là nơi nhân viên bán hàng, thu tiền và thực hiện các tác nghiệp tại sạp trong quyền một sạp được phân công. Backend/API dùng chung bảo đảm FIFO, quyền, phiên bản, idempotency, transaction và ledger cho cả hai kênh.

**CRM không phải POS.** Quyền admin không cho phép bán, thu khách hay chốt ca bằng session web. Lệnh quản lý gồm nhập kho trực tiếp, điều chỉnh tồn riêng tại sạp, tồn/nợ đầu, sửa tài chính và phê duyệt theo ma trận; không còn áp hồ sơ bù điều chuyển. Phân biệt nhập kg trên phiếu nhập/điều chỉnh Admin với nhập số cân kiểm kê tại sạp; nhân viên không dùng form Admin.

“CRM trước, app sau” là thứ tự xây **web quản lý + backend/API**, sau đó Flutter. Trước khi có app, kiểm nghiệp vụ tại sạp bằng action/API trong môi trường thử. Không xây form web bán hàng tạm thời, không xem thử API là nghiệm thu nhân viên sử dụng ứng dụng.

## Phân luồng

| Nghiệp vụ | CRM văn phòng | Flutter qua API |
|---|---|---|
| Tổng quan, tồn, đơn, phiếu thu, lịch sử, báo cáo, ảnh chứng từ | Tra cứu tổng các sạp được cấp quyền; lọc riêng tại trang | Tra cứu theo quyền và ngữ cảnh tác nghiệp |
| Sản phẩm, nhà cung cấp, khách hàng, điểm, tài khoản, quyền và phân công | Quản lý | Tra cứu; tạo khách nhanh theo quyền khi bán |
| Nhân viên và sạp | Tạo/quản lý; mỗi nhân viên và trưởng sạp có đúng một sạp hiện hành, lưu lịch sử đổi sạp | Tác nghiệp tại sạp đang phân công, không tự đổi sạp để bán/thu |
| Kỳ ca toàn chợ, tồn đầu, nợ đầu, chuyển sổ, giá nhập theo lô | Quản lý, khởi tạo và phê duyệt | Đọc dữ liệu được cấp quyền |
| Kế hoạch và phiếu nhập kho | Lập/quản lý kế hoạch, tạo phiếu và Admin xác nhận nhập kho trực tiếp; lưu lô, số lượng, sạp, nhà cung cấp và lịch sử | Nhận hàng theo quyền; đọc phiếu Admin đã ghi, không nhận trùng cùng lần nhập |
| Giá vốn và giá bán dự kiến | Nhập/cập nhật riêng từng sản phẩm/lô nhập, có phiên bản và lịch sử; không đổi đơn đã bán | Đọc giá gợi ý/giá vốn đúng quyền; giá gợi ý không tự thay giá thực bán |
| Điều chỉnh tồn Admin | Lập/xác nhận phiếu tăng/giảm theo sạp/sản phẩm/lô, số trước/sau/chênh lệch, người/thời gian và lý do/ghi chú bắt buộc | Đọc kết quả trong quyền; không dùng quyền nhân viên để gọi lệnh điều chỉnh Admin |
| Bán, thu nợ riêng và tác nghiệp tại sạp | Xem chứng từ và lịch sử | Nhập, xác nhận, preview và ghi giao dịch theo quyền; trả/hoàn theo quy tắc cấn nợ trước bên dưới |
| Tạm giữ/giải tỏa, hao hụt tại sạp | Xem chứng từ và lịch sử | Ghi nhận thực tế và đính kèm bằng chứng |
| Điều chuyển/trả nguồn/bù giữa sạp | Đã loại khỏi phạm vi; không có lệnh ghi kể cả close/apply của Admin. Lịch sử nếu có chỉ đọc/đối chiếu theo phương án chuyển tiếp | Không có tác nghiệp mới; API và entry point writer cũ từ chối `410 INTER_SITE_TRANSFER_DISABLED` |
| Kiểm kê kho | Xem số cân/bằng chứng đã lưu; duyệt, trả sửa hoặc hủy kiểm kê | Bắt đầu, nhập số cân, tải ảnh, gửi duyệt và chốt ca |
| Kiểm đếm quỹ | Xem; duyệt hoặc trả sửa | Bắt đầu, nhập số tiền, gửi duyệt và chốt ca |
| Bàn giao tiền | Xem; giải quyết chênh lệch và trách nhiệm | Lập/gửi, giao tiền, xác nhận thực nhận hoặc báo chênh lệch |
| Nộp tiền quản lý | Xem; người nhận quản lý xác nhận; người có quyền xác minh chưa giao và hủy phiếu theo ACL hiện hành | Người giữ quỹ lập phiếu nộp |
| Phiếu thu sai/sửa sai quản lý | Lập hồ sơ điều chỉnh, phân bổ, duyệt hoặc từ chối theo quyền riêng | Xem kết quả; không dùng quyền trả hàng để sửa phiếu quản lý |
| Tài chính trả hàng | Xem R,D trước,C,F,D sau và sổ nợ, đối soát/audit; không queue Admin duyệt thường lệ | Nhân viên đúng quyền chọn dòng/kg trả, xác nhận preview C=min(R,D), F=R−C từ Laravel tại sạp gốc |
| Hoàn tiền hàng trả | Theo dõi phải hoàn/đã chi/còn lại và từng phiếu chi, actor/thời điểm; không chi tiền hộ sạp | Khi F>0 thực giao/xác nhận tiền mặt, lưu phiếu chi/quỹ; chưa giao hoặc unknown không ghi đã chi. F=0 không tạo phiếu chi |
| Nguồn tiền/quỹ theo ca | Lịch sử và đối soát | Xác nhận tiền thực nhận tại sạp |

Mỗi quyền nghiệp vụ vẫn được kiểm tra theo người dùng, sạp và chứng từ. Quyền bán hàng của vai trò không mở lại chức năng bán trên CRM. Với nghiệp vụ còn áp dụng, không thay đổi domain action hoặc quyền API chỉ để ẩn nút web. Điều chuyển đã bỏ phải chặn ghi ở mọi kênh theo phạm vi mới.

Xác nhận phiếu nộp tiền cho người nhận quản lý là ngoại lệ quản lý được nêu rõ ở trên, không phải chức năng thu tiền khách hoặc xác nhận bàn giao tiền giữa nhân viên tại sạp. Giữ điều kiện người nhận, bằng chứng, trạng thái và ACL của từng lệnh; không dùng ngoại lệ này để mở lại thu/chi tại sạp.

## Hành vi trên web

- Không có bộ chọn sạp chung trên header/sidebar. Các trang đọc mặc định tổng trong quyền, bộ lọc trang không tạo ngữ cảnh tác nghiệp chung.
- Danh sách tồn dùng một dòng sản phẩm/sạp: hai lô 100 + 100 tại cùng sạp thành **Tồn 200 kg**. Gộp trước phân trang, giữ decimal/quyền/mốc đọc và chi tiết lô/FIFO. Không cộng tồn sạp khác để bán; SELLABLE/HOLD riêng. TRANSIT cũ nếu có phải được audit/đối chiếu lịch sử, không thành tồn khả dụng hoặc KPI tác nghiệp mới.
- Chỉ các biểu mẫu quản lý còn hoạt động mới chọn sạp cục bộ hoặc khóa sạp theo chứng từ gốc.
- Menu và chi tiết chứng từ dẫn tới trang đọc hoặc lệnh quản lý được phép, gồm nhập kho và điều chỉnh tồn Admin. CRM không có giỏ hàng, nút bán, thu tiền khách, nhập số cân kiểm kê hoặc mở/chốt ca.
- Laravel phải từ chối URL/command ngoài quyền/kênh ở server; Vue route guard hoặc ẩn nút không thay kiểm quyền. Nhập kho Admin kiểm actor/action riêng, không blanket field-only. Route/public method/snapshot Livewire đã thu hồi cùng giao diện cũ; không phục hồi để dùng cho Vue. Office API là allowlist quản lý, không có lệnh đóng ca hoặc tạo/xác nhận nguồn tiền tại sạp; kiểm cả từ chối sai kênh trong checklist ALIGN.
- API mobile `/api/v1/*` giữ AuthDevice/token/thu hồi thiết bị/idempotency/ledger/sạp. Adapter Office đã dùng REST JSON và session cookie/CSRF; không cho cookie CRM vượt device guard hoặc tạo device giả cho Admin. Laravel dùng chung domain, từ chối writer điều chuyển bằng `410 INTER_SITE_TRANSFER_DISABLED`; trả/hoàn tính cấn nợ trước từ tài khoản hiện tại và có test mới.

## Luồng phối hợp

| Luồng | CRM văn phòng | Flutter tại sạp | Dữ liệu đối chiếu |
|---|---|---|---|
| Nhập hàng | Tạo phiếu, Admin xác nhận nhập kho trực tiếp; quản lý giá từng sản phẩm/lô | Nhận theo quyền hoặc đọc kết quả Admin đã nhập; không ghi lại cùng lần nhận | Kế hoạch nếu có → phiếu nhập/lần nhận → lô/ledger và lịch sử |
| Điều chỉnh tồn | Admin nhập tồn đúng/chênh lệch, phân bổ theo lô, lý do/ghi chú; xác nhận phiếu | Đọc tồn và lịch sử mới trong quyền | Số trước → phiếu/delta/ledger → số sau; không tạo doanh thu/tiền |
| Bán và thu | Xem đơn/thu/nợ/báo cáo; sửa tài chính quản lý đúng quyền | Preview FIFO, bán, thu khi mua/thu nợ; nhận trả theo quy tắc cấn nợ trước | Đơn, cấu phần thu, snapshot lúc mua và sổ nợ; không gán thu nợ cũ vào từng đơn |
| Kiểm kê kho/quỹ | Xem bằng chứng; duyệt hoặc trả sửa, hủy kiểm kê kho theo quyền | Bắt đầu, nhập thực tế, gửi duyệt và chốt sau khi đủ điều kiện | Phiên kiểm kê/đếm, phiên bản, quyết định và bản chốt |
| Trả/hoàn | Danh sách/chi tiết trả, cấn nợ và hoàn; lịch sử khách/sạp/ngày/trạng thái, liên kết đơn/sổ nợ/phiếu chi | Nhận đúng sản phẩm/kg, xác nhận C/F tự động ở sạp gốc, phần dư thực hoàn tiền mặt không đợi Admin thường lệ | Đơn/dòng → phiếu trả R,D trước,C,F,D sau → bút nợ/kho → từng phiếu chi thực tế, còn phải hoàn và audit |

Mỗi action phải ghi rõ **người dùng, kênh, sạp/chứng từ nguồn, quyền, trạng thái đầu vào, lệnh, ảnh hưởng dữ liệu và bằng chứng**. Nhập/điều chỉnh kho Admin chỉ đổi tồn của sạp chứng từ; kiểm kê và giao/chi tiền còn theo ma trận. Không còn giao nhận hàng giữa sạp ở bất kỳ kênh nào. Đổi sạp nhân viên không chuyển lô/đơn/số nợ cũ sang sạp mới.

## Tiêu chí nghiệm thu phạm vi hiện hành

1. CRM mở mặc định dữ liệu tổng trong quyền; lọc sạp chỉ ảnh hưởng truy vấn trang, không chọn sạp ghi ngầm và không tạo header kỳ/ca/mode bán hàng.
2. Menu, nút, Vue route và contract Laravel đúng ma trận; server kiểm quyền/kênh/sạp/resource. Admin nhập kho/điều chỉnh tồn đúng một lần; nhân viên/actor ngoài quyền bị chặn. Kiểm URL/command legacy trong chuyển tiếp và chứng minh không bypass qua payload/retry; bán/thu khách/mở-chốt ca không mở trên CRM.
3. Các biểu mẫu quản lý vẫn thực hiện được đúng quyền: kiểm nguồn, phiên bản, xác nhận, key và audit; đọc lại được kết quả. Không loại bỏ toàn bộ form vì nhầm CRM với hệ thống chỉ đọc.
4. Action/API tại sạp giữ quyền theo thiết bị/người dùng/sạp và các kiểm chứng FIFO, tiền, decimal, idempotency, concurrency, ca và ledger. Guard web không được chặn API hợp lệ còn trong phạm vi hoặc mở thêm quyền API; lệnh điều chuyển đã bỏ phải bị từ chối cả phía API.
5. Từng mã nghiệm thu có bằng chứng phù hợp: **web tra cứu**, **web quyết định quản lý**, **action/API tại sạp**, **Flutter/thiết bị**. Bằng chứng thuộc nhóm này không tự thay cho nhóm khác; kết quả cũ ghi rõ thời điểm/phạm vi.
6. Chỉ bàn giao vận hành tại sạp sau khi luồng Flutter và thiết bị đạt cổng ứng dụng. Không dùng web tác nghiệp hoặc kết quả chặn web để đóng phần Flutter.
7. Kiểm cấn nợ trước với D>R, D=R, 0<D<R, D=0; đơn từng thanh toán đủ nhưng còn nợ đơn khác tại cùng sạp vẫn cấn, nợ sạp khác không cấn. Trả một phần/lũy kế đúng nguồn, nợ không âm; stale/thu nợ đồng thời cần tính lại, retry không ghi/chi lặp. CRM xem R,D trước,C,F,D sau, từng thực chi/còn lại, actor/time/reason và chứng từ; thiếu quỹ/unknown không giả đã chi. Không tự duyệt/chi hoặc tính lại hồ sơ cũ theo policy mới.
8. Kiểm mới các yêu cầu Admin trong [phạm vi chi tiết](crm-admin-scope.md): một nhân viên/một sạp, nhập kho trực tiếp chống trùng CRM–Flutter, giá theo dòng/lô, điều chỉnh tồn có ledger/lịch sử/ghi chú, thống kê và sổ nợ khách khớp chứng từ. Chưa lấy kết quả guard trước thay đổi làm bằng chứng nghiệm thu các ngoại lệ mới.
9. Kiểm FIFO/tồn theo sạp và từ chối mọi lệnh ghi điều chuyển/trả nguồn/bù/close/apply trên web/API/snapshot/retry/tác vụ nền. Giữ chứng từ cũ nếu có, không tự xóa/zero/đóng để chuyển phạm vi. Thông báo/menu mới không dẫn tới điều chuyển; không dùng điều chỉnh Admin để chuyển hàng.

## Kiểm chứng và tiến độ

Các kết quả WEB01–WEB12 và UI16 trước 04/12 là bằng chứng lịch sử của phạm vi cũ. Kiểm thử web tác nghiệp được chuyển thành kiểm thử đọc/duyệt và từ chối lệnh ngoài kênh. Các kiểm thử action/API vẫn kiểm chứng FIFO, tiền, idempotency, phiên bản và các nghiệp vụ tại sạp. Không dùng việc chặn web làm bằng chứng rằng giao diện Flutter đã hoàn tất.

Checklist kỹ thuật B01–B19 vẫn mô tả backend/API cùng CRM quản lý. Flutter B20–B25 vẫn 0/68; chưa có ứng dụng Flutter để nghiệm thu trên thiết bị. [Bằng chứng sửa phân luồng](evidence/CRM-office-channel-20261204.md) ghi kết quả lịch sử trước các bổ sung backend hiện nay; checklist ALIGN và [tiến độ](implementation-progress.md) theo dõi kiểm chứng hiện hành.

Đợt rà soát plan ngày 04/12/2026 thống nhất lại các điều khoản triển khai và nghiệm thu; không tự chứng nhận mọi màn/guard mới đã đạt. Trạng thái B **210/278**, RW **13/46**, Flutter **0/68** giữ nguyên; xem [bằng chứng rà soát](evidence/CRM-management-scope-plan-review-20261204.md). Khi tài liệu cũ mâu thuẫn, áp dụng ma trận này và cập nhật điều khoản liên quan trước khi code.

Sau đó người dùng chốt danh sách nghiệp vụ Admin và xác nhận quyền nhập kho trực tiếp. Quy tắc blanket403 cho nhận hàng của đợt trước chỉ còn là lịch sử; backend mới đã có action/API riêng, cần kiểm theo revision hiện hành trước khi nghiệm thu giao diện. Baseline checklist không tăng từ sửa plan; xem [bằng chứng cập nhật phạm vi Admin](evidence/CRM-admin-scope-plan-20261204.md).

Khách hàng tiếp tục bỏ điều chuyển hàng giữa các sạp. B/RW/Flutter và 149 mã đang lưu là baseline lịch sử; tiêu chí áp dụng mới theo [phạm vi sạp độc lập](crm-independent-sites.md) và [bảng nghiệm thu](acceptance.md), không lấy phần điều chuyển cũ làm yêu cầu phục hồi tính năng.

Lịch sử: từng tạm chờ KH quyết định, nay KH chốt cấn nợ trước/dư hoàn tiền mặt và lưu lịch sử. Quy tắc cũ Admin duyệt/F-C thủ công theo tiền/nợ riêng đơn chỉ để truy vết; test cũ không chứng minh chính sách mới. Kiến trúc Laravel–Vue–Flutter giữ nguyên; contract/ACL/trạng thái backend đã có và cần kiểm hồi quy riêng, không dùng test cũ thay bằng chứng mới.
