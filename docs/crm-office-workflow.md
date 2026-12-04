# Ranh giới CRM văn phòng và Flutter tại điểm bán

Quyết định mới nhất ngày 04/12/2026: **mỗi sạp nhập/tồn/bán riêng, không điều chuyển hàng giữa sạp** theo [phạm vi sạp độc lập](crm-independent-sites.md). CRM dành cho Admin quản lý, nhập kho trực tiếp và điều chỉnh tồn có lịch sử/ghi chú; nhân viên một sạp tác nghiệp qua Flutter. [Phạm vi Admin](crm-admin-scope.md) nêu chức năng còn giữ. Các quy tắc cũ cho chuyển/trả nguồn/bù hàng trên Flutter hoặc ngoại lệ Admin close/apply đều hết hiệu lực.

**Kiến trúc đích:** Laravel backend/domain/API · Vue.js CRM · Flutter mobile theo [plan hiện hành](architecture-laravel-vue-flutter.md). Livewire/Blade/Flux và test UI cũ chỉ là baseline legacy. Chưa chọn SPA/Inertia, phiên bản, UI kit hoặc auth/deploy CRM; chưa có triển khai Vue trong hạng mục này.

**Trả hàng/hoàn tiền — CHO_KH_CHOT:** [toàn bộ nghiệp vụ đang đợi KH xác nhận](crm-counter-returns.md), gồm người/kênh thực hiện, bước duyệt, trả một phần, tiền hoàn/giảm nợ, thời điểm ghi kho–nợ–tiền và trạng thái. Các phương án Admin duyệt hoặc nhân viên xử lý ngay trước đó chỉ là dự thảo/lịch sử, không là mặc định. Không code luồng mới hoặc tự duyệt/chi hồ sơ cũ; bảo toàn dữ liệu hiện hữu.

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
| Bán, thu nợ riêng và tác nghiệp tại sạp còn áp dụng | Xem chứng từ và lịch sử | Nhập, xác nhận, preview, ghi giao dịch theo quyền; trả/hoàn chờ KH chốt riêng |
| Tạm giữ/giải tỏa, hao hụt tại sạp | Xem chứng từ và lịch sử | Ghi nhận thực tế và đính kèm bằng chứng |
| Điều chuyển/trả nguồn/bù giữa sạp | Đã loại khỏi phạm vi; không có lệnh ghi kể cả close/apply của Admin. Lịch sử nếu có chỉ đọc/đối chiếu theo phương án chuyển tiếp | Không có tác nghiệp mới; API và entry point cũ phải từ chối ghi sau triển khai |
| Kiểm kê kho | Xem số cân/bằng chứng đã lưu; duyệt, trả sửa hoặc hủy kiểm kê | Bắt đầu, nhập số cân, tải ảnh, gửi duyệt và chốt ca |
| Kiểm đếm quỹ | Xem; duyệt hoặc trả sửa | Bắt đầu, nhập số tiền, gửi duyệt và chốt ca |
| Bàn giao tiền | Xem; giải quyết chênh lệch và trách nhiệm | Lập/gửi, giao tiền, xác nhận thực nhận hoặc báo chênh lệch |
| Nộp tiền quản lý | Xem; người nhận quản lý xác nhận; người có quyền xác minh chưa giao và hủy phiếu theo ACL hiện hành | Người giữ quỹ lập phiếu nộp |
| Phiếu thu sai/sửa sai quản lý | Lập hồ sơ điều chỉnh, phân bổ, duyệt hoặc từ chối theo quyền riêng | Xem kết quả; không dùng quyền trả hàng để sửa phiếu quản lý |
| Tài chính trả/đảo đơn | CHO_KH_CHOT: chưa chốt actor, duyệt, tiền/nợ hoặc trạng thái | CHO_KH_CHOT: không mặc định nhân viên tự xác nhận F/C |
| Hoàn tiền hàng trả | CHO_KH_CHOT; lịch sử hiện hữu được bảo toàn, không tự duyệt/chi | CHO_KH_CHOT; chưa chốt thao tác hoặc thời điểm chi |
| Nguồn tiền/quỹ theo ca | Lịch sử và đối soát | Xác nhận tiền thực nhận tại sạp |

Mỗi quyền nghiệp vụ vẫn được kiểm tra theo người dùng, sạp và chứng từ. Quyền bán hàng của vai trò không mở lại chức năng bán trên CRM. Với nghiệp vụ còn áp dụng, không thay đổi domain action hoặc quyền API chỉ để ẩn nút web. Điều chuyển đã bỏ phải chặn ghi ở mọi kênh theo phạm vi mới.

Xác nhận phiếu nộp tiền cho người nhận quản lý là ngoại lệ quản lý được nêu rõ ở trên, không phải chức năng thu tiền khách hoặc xác nhận bàn giao tiền giữa nhân viên tại sạp. Giữ điều kiện người nhận, bằng chứng, trạng thái và ACL của từng lệnh; không dùng ngoại lệ này để mở lại thu/chi tại sạp.

## Hành vi trên web

- Không có bộ chọn sạp chung trên header/sidebar. Các trang đọc mặc định tổng trong quyền, bộ lọc trang không tạo ngữ cảnh tác nghiệp chung.
- Danh sách tồn dùng một dòng sản phẩm/sạp: hai lô 100 + 100 tại cùng sạp thành **Tồn 200 kg**. Gộp trước phân trang, giữ decimal/quyền/mốc đọc và chi tiết lô/FIFO. Không cộng tồn sạp khác để bán; SELLABLE/HOLD riêng. TRANSIT cũ nếu có phải được audit/đối chiếu lịch sử, không thành tồn khả dụng hoặc KPI tác nghiệp mới.
- Chỉ các biểu mẫu quản lý còn hoạt động mới chọn sạp cục bộ hoặc khóa sạp theo chứng từ gốc.
- Menu và chi tiết chứng từ dẫn tới trang đọc hoặc lệnh quản lý được phép, gồm nhập kho và điều chỉnh tồn Admin. CRM không có giỏ hàng, nút bán, thu tiền khách, nhập số cân kiểm kê hoặc mở/chốt ca.
- Laravel phải từ chối URL/command ngoài quyền/kênh ở server; Vue route guard hoặc ẩn nút không thay kiểm quyền. Nhập kho Admin kiểm actor/action riêng, không blanket field-only. Khi chuyển tiếp, giữ kiểm soát route/public method/snapshot legacy cho tới khi retirement; không coi mount/hydrate Livewire là kiến trúc Vue. Đây là yêu cầu cần triển khai/kiểm, không là bằng chứng runtime đã đạt.
- API mobile `/api/v1/*` của nghiệp vụ còn áp dụng giữ AuthDevice/token, thu hồi thiết bị, idempotency, ledger và sạp. Thiết kế adapter/contract/auth cho Vue riêng theo lựa chọn tích hợp chưa chốt; không cho cookie CRM vượt mobile device guard hoặc tạo token mobile giả cho Admin. Laravel dùng chung domain action và kiểm quyền từng resource. Writer điều chuyển cũ phải bị chặn khi triển khai; trả/hoàn chờ KH chốt.

## Luồng phối hợp

| Luồng | CRM văn phòng | Flutter tại sạp | Dữ liệu đối chiếu |
|---|---|---|---|
| Nhập hàng | Tạo phiếu, Admin xác nhận nhập kho trực tiếp; quản lý giá từng sản phẩm/lô | Nhận theo quyền hoặc đọc kết quả Admin đã nhập; không ghi lại cùng lần nhận | Kế hoạch nếu có → phiếu nhập/lần nhận → lô/ledger và lịch sử |
| Điều chỉnh tồn | Admin nhập tồn đúng/chênh lệch, phân bổ theo lô, lý do/ghi chú; xác nhận phiếu | Đọc tồn và lịch sử mới trong quyền | Số trước → phiếu/delta/ledger → số sau; không tạo doanh thu/tiền |
| Bán và thu | Xem đơn, phiếu thu, nợ và báo cáo; sửa tài chính quản lý còn áp dụng theo quyền | Preview FIFO, bán, thu khi mua/thu nợ; trả/hoàn chờ KH chốt | Đơn, cấu phần thu, snapshot lúc mua và sổ nợ |
| Kiểm kê kho/quỹ | Xem bằng chứng; duyệt hoặc trả sửa, hủy kiểm kê kho theo quyền | Bắt đầu, nhập thực tế, gửi duyệt và chốt sau khi đủ điều kiện | Phiên kiểm kê/đếm, phiên bản, quyết định và bản chốt |
| Trả/hoàn | CHO_KH_CHOT toàn bộ; giữ đọc lịch sử đúng quyền, không mặc định queue Admin | CHO_KH_CHOT toàn bộ; không mặc định xử lý ngay tại sạp | Chốt nguồn/dòng/lượng/tiền/nợ/duyệt/trạng thái trước contract, UI và test mới |

Mỗi action phải ghi rõ **người dùng, kênh, sạp/chứng từ nguồn, quyền, trạng thái đầu vào, lệnh, ảnh hưởng dữ liệu và bằng chứng**. Nhập/điều chỉnh kho Admin chỉ đổi tồn của sạp chứng từ; kiểm kê và giao/chi tiền còn theo ma trận. Không còn giao nhận hàng giữa sạp ở bất kỳ kênh nào. Đổi sạp nhân viên không chuyển lô/đơn/số nợ cũ sang sạp mới.

## Tiêu chí nghiệm thu phạm vi hiện hành

1. CRM mở mặc định dữ liệu tổng trong quyền; lọc sạp chỉ ảnh hưởng truy vấn trang, không chọn sạp ghi ngầm và không tạo header kỳ/ca/mode bán hàng.
2. Menu, nút, Vue route và contract Laravel đúng ma trận; server kiểm quyền/kênh/sạp/resource. Admin nhập kho/điều chỉnh tồn đúng một lần; nhân viên/actor ngoài quyền bị chặn. Kiểm URL/command legacy trong chuyển tiếp và chứng minh không bypass qua payload/retry; bán/thu khách/mở-chốt ca không mở trên CRM.
3. Các biểu mẫu quản lý vẫn thực hiện được đúng quyền: kiểm nguồn, phiên bản, xác nhận, key và audit; đọc lại được kết quả. Không loại bỏ toàn bộ form vì nhầm CRM với hệ thống chỉ đọc.
4. Action/API tại sạp giữ quyền theo thiết bị/người dùng/sạp và các kiểm chứng FIFO, tiền, decimal, idempotency, concurrency, ca và ledger. Guard web không được chặn API hợp lệ còn trong phạm vi hoặc mở thêm quyền API; lệnh điều chuyển đã bỏ phải bị từ chối cả phía API.
5. Từng mã nghiệm thu có bằng chứng phù hợp: **web tra cứu**, **web quyết định quản lý**, **action/API tại sạp**, **Flutter/thiết bị**. Bằng chứng thuộc nhóm này không tự thay cho nhóm khác; kết quả cũ ghi rõ thời điểm/phạm vi.
6. Chỉ bàn giao vận hành tại sạp sau khi luồng Flutter và thiết bị đạt cổng ứng dụng. Không dùng web tác nghiệp hoặc kết quả chặn web để đóng phần Flutter.
7. Trả/hoàn CHO_KH_CHOT: chưa viết tiêu chí mặc định nhân viên tự xử lý hoặc Admin duyệt, chưa chốt F/C/giảm nợ/thời điểm kho–tiền. Chốt lại tiêu chí sau quyết định KH; không dùng bất kỳ phương án cũ để triển khai hoặc tự approve/chi hồ sơ pending. Module độc lập không phụ thuộc quyết định này vẫn lập plan/kiểm riêng.
8. Kiểm mới các yêu cầu Admin trong [phạm vi chi tiết](crm-admin-scope.md): một nhân viên/một sạp, nhập kho trực tiếp chống trùng CRM–Flutter, giá theo dòng/lô, điều chỉnh tồn có ledger/lịch sử/ghi chú, thống kê và sổ nợ khách khớp chứng từ. Chưa lấy kết quả guard trước thay đổi làm bằng chứng nghiệm thu các ngoại lệ mới.
9. Kiểm FIFO/tồn theo sạp và từ chối mọi lệnh ghi điều chuyển/trả nguồn/bù/close/apply trên web/API/snapshot/retry/tác vụ nền. Giữ chứng từ cũ nếu có, không tự xóa/zero/đóng để chuyển phạm vi. Thông báo/menu mới không dẫn tới điều chuyển; không dùng điều chỉnh Admin để chuyển hàng.

## Kiểm chứng và tiến độ

Các kết quả WEB01–WEB12 và UI16 trước 04/12 là bằng chứng lịch sử của phạm vi cũ. Kiểm thử web tác nghiệp được chuyển thành kiểm thử đọc/duyệt và từ chối lệnh ngoài kênh. Các kiểm thử action/API vẫn kiểm chứng FIFO, tiền, idempotency, phiên bản và các nghiệp vụ tại sạp. Không dùng việc chặn web làm bằng chứng rằng giao diện Flutter đã hoàn tất.

Checklist kỹ thuật B01–B19 vẫn mô tả backend/API cùng CRM quản lý. Flutter B20–B25 vẫn 0/68; chưa có ứng dụng Flutter để nghiệm thu trên thiết bị. [Bằng chứng sửa phân luồng](evidence/CRM-office-channel-20261204.md) ghi kết quả thực chạy của đợt này.

Đợt rà soát plan ngày 04/12/2026 thống nhất lại các điều khoản triển khai và nghiệm thu; không tự chứng nhận mọi màn/guard mới đã đạt. Trạng thái B **210/278**, RW **13/46**, Flutter **0/68** giữ nguyên; xem [bằng chứng rà soát](evidence/CRM-management-scope-plan-review-20261204.md). Khi tài liệu cũ mâu thuẫn, áp dụng ma trận này và cập nhật điều khoản liên quan trước khi code.

Sau đó người dùng chốt danh sách nghiệp vụ Admin và xác nhận quyền nhập kho trực tiếp. Quy tắc blanket403 cho nhận hàng của đợt trước chỉ còn là lịch sử; yêu cầu mới phải triển khai và nghiệm thu riêng. Baseline checklist không tăng từ sửa plan; xem [bằng chứng cập nhật phạm vi Admin](evidence/CRM-admin-scope-plan-20261204.md).

Khách hàng tiếp tục bỏ điều chuyển hàng giữa các sạp. B/RW/Flutter và 149 mã đang lưu là baseline lịch sử; tiêu chí áp dụng mới theo [phạm vi sạp độc lập](crm-independent-sites.md) và [bảng nghiệm thu](acceptance.md), không lấy phần điều chuyển cũ làm yêu cầu phục hồi tính năng.

Lịch sử: từng đề xuất nhân viên xử lý trả ngay tại sạp, sau đó người dùng chuyển toàn bộ trả/hoàn sang **CHO_KH_CHOT**. Không phục hồi cả phương án Admin duyệt lẫn staff xử lý ngay từ test cũ. Kiến trúc hiện hành Laravel–Vue–Flutter; kết quả Livewire/Dusk không nghiệm thu Vue.
