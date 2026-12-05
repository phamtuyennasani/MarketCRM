# Rà soát chức năng thiết kế CRM trên Stitch — 05/12/2026

## Phạm vi và trạng thái

Đối chiếu thiết kế CRM văn phòng với nghiệp vụ hiện hành tại repository revision `a4f7abe`. Project Stitch được người dùng mở và đã truy cập bằng đúng tài khoản chủ sở hữu: [MarketCRM, project 12100456644064816762](https://stitch.google.com/u/1/projects/12100456644064816762?pli=1).

Đây là biên bản rà soát thiết kế. Không phải bằng chứng Vue đã được lập trình, nối API, kiểm browser hoặc nghiệm thu vận hành. Không thay kết quả kiểm backend, Flutter, thiết bị thật hoặc CI. Giữ nguyên các baseline B210/278, RW13/46, Flutter0/68 và ALIGN8/8; không cộng số frame vào checklist triển khai.

**Trạng thái tại lúc lập biên bản:** đã rà bộ 20 frame ban đầu, thuộc 10 họ màn với hai giao diện sáng/tối. Đã gửi yêu cầu chỉnh sửa đầu tiên và đính kèm bản `PLAN_CRM_FLUTTER.md` hiện hành. Stitch đang tạo/chỉnh thiết kế; chưa quan sát và xác nhận kết quả sau yêu cầu. Các khoảng trống trong bảng dưới đây mô tả bộ ban đầu, không phải kết luận cuối về sản phẩm do Stitch tạo tiếp.

## Nguồn yêu cầu

Áp dụng các mục hiện hành; bảng nghiệm thu hoặc UI Livewire cũ chỉ dùng truy vết lịch sử khi không mâu thuẫn với phạm vi mới.

- **G:** [Agent.md](../../Agent.md), mục Phân luồng ứng dụng: CRM quản lý văn phòng, ngoại lệ nhập/điều chỉnh kho Admin, sạp độc lập và trả cấn nợ trước.
- **A:** [Phạm vi Admin](../crm-admin-scope.md), dòng 13–27 (nhóm chức năng), 31–35 (nhân viên một sạp), 39–57 (nhập/giá/điều chỉnh), 61–65 (báo cáo và công nợ).
- **W:** [Ma trận Office/Flutter](../crm-office-workflow.md), dòng 19–38 (quyền từng kênh), 42–51 (ngoại lệ nộp tiền và hành vi web), 57–75 (phối hợp/nghiệm thu).
- **K:** [Kiến trúc Laravel–Vue–Flutter](../architecture-laravel-vue-flutter.md), dòng 21–40 (ranh giới/xác thực/trả hàng), 46–51 (thiết kế và chuyển tiếp Vue).
- **P:** [Plan nghiệp vụ](../../PLAN_CRM_FLUTTER.md), mục 1.1–1.2: CRM quản lý, không giới hạn cứng bốn sạp; phần ngoài phạm vi tại dòng 63.
- **T:** [Plan kỹ thuật](../../PLAN_KY_THUAT_CRM_FLUTTER.md), mục 0.3 và 7.1: contract, trạng thái giao diện, lệnh quản lý và tách nghiệm thu CRM/API/Flutter.
- **H:** [API handoff](../api-handoff.md), dòng 105–130: xác thực Office, quản trị/danh mục, nhập/giá/điều chỉnh, tra cứu trả/hoàn, xuất CSV và thông báo.
- **R:** [Quy tắc trả/hoàn](../crm-counter-returns.md), dòng 9–17 (công thức/bất biến), 34–54 (ranh giới và lịch sử CRM).
- **C:** [Office routes](../../backend/routes/office-api.php), [Office OpenAPI](../office-openapi.yaml) và [SalesReturnsController](../../backend/app/Http/Controllers/Office/V1/SalesReturnsController.php): đối chiếu các lệnh thực sự được Office cung cấp, gồm hủy đơn/sửa giá, quyết toán manual/VOID, điều chỉnh công nợ, quản lý kỳ và kế hoạch nhập. Quyền/trạng thái hiển thị lệnh đơn theo [SaleResource](../../backend/app/Modules/Sales/Resources/SaleResource.php); điều kiện giá theo [SaleReturnFinancialService](../../backend/app/Modules/Payments/Refunds/Services/SaleReturnFinancialService.php), duyệt tài chính theo [RefundContexts](../../backend/app/Modules/Payments/Refunds/Services/RefundContexts.php).

## Inventory ban đầu

20 frame là hai biến thể sáng/tối của 10 họ dưới đây; chưa được tính thành 20 luồng nghiệp vụ đầy đủ.

| Họ màn đã thấy | Phạm vi có thể đối chiếu | Phần chưa được chứng minh bởi một frame |
|---|---|---|
| Dashboard | Tổng quan | Công thức KPI, drilldown, bộ lọc/quyền và báo cáo đầy đủ |
| Danh sách kế hoạch nhập | List kế hoạch | Toàn bộ trạng thái/lọc/phân trang và lệnh đúng quyền |
| Tạo kế hoạch nhập | Form kế hoạch | Không đồng nghĩa form phiếu nhập trực tiếp/xác nhận ghi kho |
| Chi tiết kế hoạch nhập | Detail kế hoạch | Lần nhận, chống trùng, lô/ledger và trạng thái thất bại |
| Giá theo lô | Danh sách/chỉnh giá | Đủ giá vốn/giá bán dự kiến, thiếu giá, version và lịch sử |
| Kỳ/duyệt kiểm kê | Kỳ và giao diện duyệt | Không chứng minh có màn kiểm kê/đếm quỹ và mọi quyết định quản lý riêng |
| Sản phẩm | Danh mục sản phẩm | Tạo/sửa/chi tiết/ảnh/trạng thái/lịch sử đầy đủ |
| Khách hàng/công nợ | Danh mục khách và số nợ | Profile liên sạp, ledger trước/sau, nợ đầu và các loại phát sinh |
| Đối soát quỹ | Tổng quan tiền/quỹ | Không chứng minh có màn phiên quỹ, đếm quỹ, bàn giao hoặc nộp tiền riêng |
| Tồn kho | Tồn sản phẩm | Gộp đúng sản phẩm/sạp, chi tiết lô, biến động, phiếu điều chỉnh và lịch sử |

## Ma trận 30 nhóm chức năng phải bao phủ

Mỗi dòng là một nhóm nghiệp vụ; có thể cần nhiều frame list/detail/form hoặc tab. “Có họ màn” chỉ xác nhận inventory ban đầu có màn liên quan, không xác nhận mọi hành vi hoặc trạng thái đã đủ. “Chưa thấy màn riêng” là khoảng trống thiết kế phải bổ sung hoặc chỉ rõ màn nào đáp ứng trước khi đóng rà soát.

| ID | Nhóm/màn và luồng bắt buộc | Đối chiếu bộ 20 frame ban đầu | Nguồn |
|---|---|---|---|
| CRM01 | Đăng nhập bằng username/mật khẩu, đăng xuất, đổi mật khẩu; phiên hết hạn/thu hồi và thiếu quyền | Chưa thấy màn riêng cho xác thực/tài khoản | H:109–112; K:28 |
| CRM02 | Dashboard tổng trong quyền; lọc sạp/kỳ/ngày; tách lượng hàng, doanh thu, tiền thực thu và drilldown | Có Dashboard; cần kiểm KPI, lọc và liên kết chi tiết | A:18,61; W:21 |
| CRM03 | Sạp: list/detail/tạo/sửa/trạng thái, sẵn sàng và lịch sử; cho phép thêm ngoài bốn sạp ban đầu | Chưa thấy màn riêng | A:15,27; P:35–37 |
| CRM04 | Nhân viên: list/detail/tạo/sửa/khóa; staff/leader đúng một sạp; đổi sạp có ghi chú/lịch sử | Chưa thấy màn riêng | A:17,31–35; H:116 |
| CRM05 | Vai trò và quyền: list/tạo/sửa, gán quyền/phạm vi; không suy quyền từ tên role | Chưa thấy màn riêng | W:22; H:116 |
| CRM06 | Sản phẩm: list/detail/tạo/sửa/tìm kiếm/trạng thái, ảnh và lịch sử liên quan | Có Sản phẩm; chưa chứng minh đủ detail/form/trạng thái | A:16; H:117 |
| CRM07 | Nhà cung cấp: list/detail/tạo/sửa/tìm kiếm/trạng thái, liên kết phiếu nhập | Chưa thấy màn riêng | A:16; H:117 |
| CRM08 | Khách/khách sỉ: list/detail/tạo/sửa/trạng thái; profile tổng/từng sạp, mua/trả/thu/nợ và chứng từ | Có Khách hàng/công nợ; cần bổ sung hoặc chỉ rõ profile, form và lịch sử | A:22,63; H:117 |
| CRM09 | Danh mục lý do: list/detail/tạo/sửa/trạng thái cho chứng từ | Chưa thấy màn riêng | H:117 |
| CRM10 | Kế hoạch nhập: list/detail/lập/sửa theo NCC/sạp/ngày, nhiều sản phẩm; gửi, hủy, đóng thiếu hoặc sao chép theo quyền/trạng thái; nháp chưa tăng tồn | Có ba họ list/tạo/detail kế hoạch; cần kiểm đủ các quyết định và ranh giới với ghi kho | A:39; W:25; C |
| CRM11 | Phiếu nhập Admin: list/detail/tạo trực tiếp hoặc nhận kế hoạch; review/xác nhận nhiều dòng kg/giá, định danh lần nhận/chống trùng | Chưa thấy màn riêng; form kế hoạch không thay luồng xác nhận nhập kho | A:39–47; H:118 |
| CRM12 | Giá lô: giá vốn/giá bán dự kiến riêng từng dòng/lô; bổ sung/sửa, thiếu giá khác 0, phiên bản/lý do/lịch sử | Có Giá theo lô; cần đối chiếu đủ hai loại giá và lịch sử | A:20,41; W:26 |
| CRM13 | Tồn/lô: một dòng sạp + sản phẩm, gộp trước phân trang; SELLABLE/HOLD riêng; drilldown lô/FIFO | Có Tồn kho; cần kiểm gộp và thêm/kiểm chi tiết lô | A:51; W:47 |
| CRM14 | Điều chỉnh tồn Admin: list/detail/lập/review/xác nhận, trước/delta/sau, phân bổ lô, nguồn tăng tồn, lý do/ghi chú, lịch sử bù/đảo | Chưa thấy form hoặc lịch sử điều chỉnh riêng | A:49–57; H:118 |
| CRM15 | Sổ biến động kho, HOLD/giải tỏa và hao hụt: list/detail, ảnh/căn cứ, liên kết nguồn; CRM chỉ xem tác nghiệp tại sạp | Chưa thấy màn lịch sử riêng; không suy đủ từ danh sách tồn | W:21,29 |
| CRM16 | Tồn đầu: lập/sửa/lưu/ghi sổ đúng quyền, trạng thái khởi tạo/sẵn sàng và lịch sử | Chưa thấy màn riêng | W:24; T:7.1 |
| CRM17 | Kỳ toàn chợ: tạo/kích hoạt/hủy/đóng kỳ, bỏ qua sạp khi đủ điều kiện; ca có list/calendar/detail/báo cáo chốt và người phụ trách/trạng thái, không mở/chốt ca POS | Có họ Kỳ/duyệt kiểm kê; cần tách các quyết định quản lý kỳ với ca chỉ đọc | W:24,31–32; K:21; C |
| CRM18 | Kiểm kê kho: list/detail số cân/bằng chứng; duyệt, trả sửa hoặc hủy theo quyền; không nhập cân thực tế | Có họ Kỳ/duyệt kiểm kê; cần kiểm đủ detail và ba quyết định | W:31,60; T:7.1 |
| CRM19 | Kiểm đếm quỹ: list/detail thực đếm/chênh lệch/bằng chứng; duyệt hoặc trả sửa | Chưa thấy màn riêng; Đối soát quỹ không tự chứng minh luồng duyệt | W:32,60 |
| CRM20 | Nguồn tiền và phiên quỹ: list/detail/lịch sử/đối soát; không tạo hoặc xác nhận nguồn thực nhận tại sạp | Có Đối soát quỹ; chưa thấy màn nguồn/phiên quỹ riêng | W:38; H:130 |
| CRM21 | Bàn giao tiền: list/detail giao–nhận/chênh lệch, giải quyết chênh lệch và trách nhiệm theo quyền | Chưa thấy màn riêng | W:33 |
| CRM22 | Nộp tiền quản lý: list/detail; đúng người nhận quản lý xác nhận; xác minh chưa giao/hủy theo ACL | Chưa thấy màn riêng | W:34,42 |
| CRM23 | Đơn bán: list/detail, khách/sạp/dòng kg/lô, thu lúc mua/nợ phát sinh, hàng trả và lịch sử sửa; hủy/đảo đơn hoặc preview–xác nhận điều chỉnh giá khi server cho phép, có lý do/chứng từ liên kết | Chưa thấy màn riêng hoặc luồng sửa/hủy quản lý; không được gắn nhãn toàn bộ nhóm là chỉ xem. Sửa giá đơn hiện giới hạn STOCK_ONLY chưa chuyển sổ; hủy chỉ khi đúng ca bán gốc còn mở/chưa trả hàng và đủ quyền/điều kiện | W:59; C |
| CRM24 | Phiếu thu: list/detail CHECKOUT/thu nợ, cấu phần thu, khách có hiệu lực, liên kết sổ nợ; không lập thu khách | Chưa thấy màn riêng | W:21,28,35 |
| CRM25 | Sửa sai phiếu thu: list/detail/lập hồ sơ, phân bổ/preview, duyệt hoặc từ chối đúng quyền; giữ chứng từ gốc | Chưa thấy màn riêng | W:35 |
| CRM26 | Trả/cấn nợ/hoàn: list/detail trả, quyết toán và nghĩa vụ; R/D trước/C/F/D sau bất biến, trạng thái tài chính hiện tại, đã chi/còn lại, từng phiếu chi và audit. Hồ sơ manual/VOID đủ điều kiện có luồng đăng ký/preview/duyệt riêng theo contract | Chưa thấy màn riêng. DEBT_FIRST mới không có nhập F/C hay duyệt thường lệ; vẫn phải phân biệt LEGACY_MANUAL_SPLIT, gồm VOID mới có thể chờ duyệt, không tự duyệt/chi hoặc tính lại hồ sơ cũ | A:9,76; R:44–54; C |
| CRM27 | Sổ công nợ: list tài khoản/ledger theo thời gian, loại tăng/giảm, dư trước/sau, sạp/actor/nguồn; tách cấn nợ với thu tiền; form điều chỉnh công nợ có lý do/căn cứ và xác nhận theo quyền | Có Khách hàng/công nợ nhưng chưa thấy ledger hoặc form điều chỉnh riêng/đầy đủ | A:63–65; C |
| CRM28 | Nợ đầu và chuyển sổ: xem ngữ cảnh/ghi nợ đầu; hồ sơ chuyển sổ có chuẩn bị, đóng băng căn cứ cũ và kích hoạt theo trạng thái/quyền, không mở quyền sửa tự do số dư | Chưa thấy màn riêng | W:24; C |
| CRM29 | Báo cáo/CSV: nhập–bán–tồn–hao–điều chỉnh, đơn/doanh thu, thu–nợ–hoàn–quỹ; tổng khớp detail/CSV | Chưa thấy màn báo cáo/export riêng; Dashboard không thay báo cáo | A:61,86; H:119 |
| CRM30 | Thông báo: inbox/detail/badge/read/read-all/preferences, toast/deep link; thông báo tổng list/detail/soạn/đối tượng/thống kê đọc, trạng thái gửi theo quyền | Chưa thấy màn riêng | H:76,120–128 |

## Các sửa đổi về phạm vi cần kiểm trên toàn bộ thiết kế

1. CRM quản lý văn phòng: không có giỏ hàng/POS, tạo đơn bán, thu tiền khách/thu nợ, chi hoàn hộ sạp, mở/chốt ca, nhập số cân kiểm kê hoặc xác nhận giao nhận tiền giữa nhân viên tại sạp. Vẫn có lệnh quản lý hủy/đảo đơn, điều chỉnh giá, sửa phiếu thu hoặc công nợ theo quyền/trạng thái server; không xóa các lệnh này vì nhầm với POS. Người nhận quản lý xác nhận nộp tiền là ngoại lệ riêng, không mở rộng sang các lệnh tác nghiệp bị cấm.
2. Admin phải hoàn thành được nhập kho trực tiếp và điều chỉnh tồn bằng chứng từ. Không ép chuyển sang Flutter hoặc mở ca POS; không biến CRM thành hệ thống chỉ đọc. Tăng tồn cần nguồn hợp lệ; điều chỉnh có lý do/ghi chú, trước/sau và phân bổ lô.
3. Bỏ mọi lệnh chuyển hàng/trả nguồn/bù hai đầu và ngoại lệ close/apply của Admin. Lịch sử nếu có chỉ đọc/đối chiếu; không tự đóng/xóa hoặc dùng hai phiếu điều chỉnh để chuyển hàng.
4. Không có bộ chọn sạp tác nghiệp/kỳ/ca/mode trên header/sidebar. Mặc định đọc tổng trong quyền; lọc sạp ở từng trang, form quản lý chọn sạp cục bộ hoặc khóa theo nguồn. Danh sách tồn gộp sản phẩm/sạp, không một dòng mỗi lô ở màn tổng.
5. Nhân viên và trưởng sạp chỉ một phân công sạp hiện hành; form dùng một lựa chọn, có lịch sử đổi sạp và thu hồi quyền cũ. Admin quản lý nhiều sạp theo quyền; bốn sạp không là giới hạn tạo mới.
6. Trả hàng mới DEBT_FIRST do Flutter tại sạp gốc thực hiện; Laravel tính C=min(R,D), F=R−C. CRM xem lịch sử/đối soát, không nhập tay C/F hoặc đưa nhóm này vào queue Admin duyệt thường lệ. Phải hoàn khác đã chi; thể hiện số đã chi/còn lại và từng phiếu chi. Giữ hồ sơ `LEGACY_MANUAL_SPLIT` và VOID tách biệt: Office còn lệnh đăng ký/preview/duyệt khi đủ quyền/căn cứ/trạng thái, gồm VOID mới vẫn theo luồng manual. Không tự duyệt/chi, áp công thức mới lên hồ sơ cũ hoặc duyệt lại DEBT_FIRST.
7. Không tự thêm công nợ NCC, trả hàng NCC, quản lý chi phí/kế toán tổng hợp, kho trung tâm, khuyến mại, hóa đơn điện tử, tích hợp cân/máy in hoặc xác nhận ngân hàng tự động. Các phần này ngoài phạm vi theo P:63; tên “dòng tiền” không mở thêm chức năng ERP.

Ngoài trạng thái đầy đủ, thiết kế cần loading/rỗng/lỗi/403/hết phiên; form có validation, preview–confirm, stale và pending/unknown–tra kết quả. Mọi detail có đường tới nguồn/lịch sử/actor/thời điểm/lý do phù hợp; ảnh/CSV private và deep link không vượt quyền. Các trường kỹ thuật như request key/version được client xử lý theo contract; chỉ hiện cho người dùng khi giúp giải quyết trạng thái, không biến chúng thành dữ liệu nghiệp vụ phải tự nhập.

**Giới hạn form theo contract hiện hành:** phiếu nhập trực tiếp và điều chỉnh tồn ghi sổ ngay khi xác nhận, không có API lưu nháp/duyệt/hủy phiếu riêng. Nhập trực tiếp mỗi sản phẩm một dòng, kg dương, giá vốn có thể chưa biết; không có upload ảnh phiếu nhập hoặc thanh toán NCC từ form này. Ngày nhập người dùng chọn không được hứa hẹn sửa ngược thời điểm ghi kho/FIFO. Điều chỉnh chỉ dùng lô đã thuộc đúng sạp; tăng tồn cần căn cứ nguồn, nhập đúng một trong số tồn đúng hoặc chênh lệch; không tự tạo lô/phân bổ FIFO hoặc đảo tự động. Sửa sai là phiếu mới tham chiếu phiếu cũ. Sửa phiếu thu dùng lý do văn bản, contract hiện từ chối tệp chứng cứ; không thiết kế upload ảnh/PDF cho hồ sơ này.

## Yêu cầu đã gửi Stitch và phần chờ quan sát

Yêu cầu đầu tiên đã đính kèm plan nghiệp vụ hiện hành, yêu cầu sửa toàn bộ 20 frame cũ theo các ranh giới trên và bổ sung bốn họ màn sau, mỗi họ có cả sáng/tối:

| Họ màn được yêu cầu thêm | Số biến thể được yêu cầu | Trạng thái |
|---|---:|---|
| Phiếu nhập kho trực tiếp Admin | 2 | Đã yêu cầu; chưa kiểm kết quả |
| Form điều chỉnh tồn Admin | 2 | Đã yêu cầu; chưa kiểm kết quả |
| Lịch sử/chi tiết điều chỉnh tồn | 2 | Đã yêu cầu; chưa kiểm kết quả |
| Lịch sử trả/cấn nợ/hoàn theo DEBT_FIRST | 2 | Đã yêu cầu; chưa kiểm kết quả |

Đây là yêu cầu thêm 8 frame, không phải bằng chứng đã có 28 frame hoặc đã đóng các khoảng trống. Chưa kết luận các nhóm còn lại trong ma trận đã được tạo. Cần cập nhật sau khi Stitch hoàn tất: inventory frame thực tế, các chi tiết sửa đã quan sát, nhóm còn thiếu, tính nhất quán sáng/tối và liên kết giữa list/detail/form. Nghiệm thu thiết kế vẫn tách khỏi triển khai Vue, hợp đồng runtime và thử thiết bị.

Đợt lập biên bản chỉ ghi tài liệu, không sửa source/backend, không thao tác database nguồn và không tạo/dọn backup SQL.

Kiểm tra tài liệu tại checkpoint STITCH01: đủ 30 mã CRM duy nhất, 14 liên kết nguồn local tồn tại và `git diff --check` đạt. Chưa chạy lại test backend vì không đổi source hoặc contract.
