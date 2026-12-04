# Theo dõi nghiệm thu CRM/API và Flutter

**Yêu cầu mới nhất — trả hàng tại sạp không chờ Admin:** theo [phạm vi trả hàng](crm-counter-returns.md), nhân viên có quyền tại sạp bán gốc chọn từng sản phẩm/kg, xác nhận tài chính và xử lý hoàn/giảm nợ trên Flutter khi đủ điều kiện, không qua cổng Admin duyệt thường lệ. CRM tra cứu/audit và sửa sai quản lý theo quyền. Giữ cách xác nhận phần hoàn F/phần giảm nợ C có căn cứ của chính sách hiện có, đổi actor sang nhân viên được phân quyền; không tự áp ưu tiên trừ nợ hoặc autoallocate. Đã trả đủ → hoàn tiền, chưa trả → giảm nợ vẫn giữ. Đây là cập nhật tài liệu, **chưa triển khai hoặc nghiệm thu runtime**.

**Sạp độc lập tiếp tục áp dụng:** [quyết định hiện hành](crm-independent-sites.md) bỏ điều chuyển hàng giữa sạp trên mọi kênh, gồm CRM/Admin, API và Flutter. Mỗi sạp nhập, tồn và bán riêng; danh mục sản phẩm/nhà cung cấp chung và thống kê nhiều sạp của Admin vẫn được phép. Nhân viên thuộc một sạp hiện hành. Phần điều chuyển trong các mã dưới đây ngừng áp dụng theo overlay, không đổi trạng thái lịch sử. Đây là cập nhật plan, **chưa xác nhận đã chặn runtime hoặc đã rà database**.

**Phạm vi Admin còn áp dụng:** [phạm vi Admin](crm-admin-scope.md) cho phép Admin nhập kho trực tiếp trên CRM, cập nhật giá vốn/giá bán dự kiến từng sản phẩm/lô và điều chỉnh tồn có lịch sử/ghi chú. Nhân viên/trưởng sạp thuộc một sạp hiện hành. Các kết quả cũ về từ chối mọi nhận hàng web không còn là tiêu chí hiện hành; cần kiểm dương tính cho Admin, âm tính cho nhân viên và chống trùng CRM–Flutter. Quyền này không cho nhập thay điều chuyển, đóng trả dư hay áp chuỗi bù điều chuyển. Yêu cầu mới **chưa nghiệm thu**, không thay 149 dòng lịch sử hoặc tăng checkbox B/RW.

**Phân luồng từ 04/12/2026:** CRM web chỉ quản lý, tra cứu và phê duyệt theo [ma trận hiện hành](crm-office-workflow.md). Nghiệm thu hiện tại phân biệt **Office read**, **Office management**, **Field API** và **Flutter device** như mục dưới đây. Cột CRM/API trong bảng lịch sử gộp phần web và server/API; DAT ở cột này không tự chứng minh cả bốn kênh đã đạt. Các dẫn chứng UI bán/thu/nhận/đếm trước mốc này là lịch sử; nghiệm thu web hiện hành phải kiểm tra đọc/duyệt và từ chối tác nghiệp ngoài kênh. [Đợt chỉnh luồng](evidence/CRM-office-channel-20261204.md) ghi bằng chứng đã chạy trong phạm vi của đợt đó. Các bằng chứng action/API vẫn áp dụng cho quy tắc tương ứng; Flutter giữ CHUA_LAM cho tới khi triển khai và kiểm thiết bị.

Căn cứ [plan nghiệp vụ1.9](../PLAN_CRM_FLUTTER.md) và [checklist kỹ thuật1.6](../PLAN_KY_THUAT_CRM_FLUTTER.md). Giữ149mã và cộtCRM/API–Flutter. **Mốc lịch sử 03/12/2026:** **B01–B19 hoàn tất local; G-KHO và G-CRM DAT, G-APP CHUA_DAT**. CRM/API có **139 DAT,10 KAD**; [map139](evidence/B19-acceptance-map-20261203.md) và [nghiệm thu B19](evidence/B19-crm-acceptance-20261203.md) nối bằng chứng cuối: core2006/full2772 ID, browser46/46, upgrade/cutover, restore core/full, OpenAPI/handoff/runbook. Flutter chưa triển khai; cột tổng vẫn theo mọi phần áp dụng, không suy CI remote/physical devices/pilot đã đạt. Mốc này không cho phép tiếp tục web POS và không nghiệm thu thay giao diện CRM sau khi đổi phạm vi. Đợt rà soát tài liệu này giữ nguyên mọi dòng, trạng thái, số liệu và bằng chứng lịch sử; không ghi thêm kết quả chạy phần mềm.

## Cách đánh giá

- CHUA_LAM: chưa có test/implementation của phần được giao.
- DA_CO_TEST: đã có test hoặc runbook, chưa chạy đủ phạm vi.
- KHONG_DAT: đã chạy và còn lỗi.
- CHO_XAC_MINH: có phần đã kiểm tra nhưng thiếu bằng chứng bắt buộc còn lại.
- DAT: đủ kết quả mong đợi cho phần tương ứng, có test/bằng chứng ở source và môi trường xác định.
- KAD: không áp dụng cho phần đó theo phạm vi dưới đây, không được dùng để bỏ qua kiểm tra chưa làm.

Mỗi hàng giữ bước chủ trì CRM/API và bước chủ trì app để đối chiếu lịch sử. Một mã có thể gồm nhiều phần thuộc các kênh khác nhau; phải xác định từng lệnh, quyết định hoặc đầu ra theo ma trận hiện hành trước khi kiểm tra. Cột tổng chỉ DAT khi mọi phần áp dụng của mã đạt; một kết quả API/gateway fake không thay kiểm tra client/native. Khi một phần KAD, cột tổng theo phần còn lại. Bằng chứng mới ghi rõ kênh, phạm vi, ngày chạy, môi trường, đường dẫn test/runbook và file docs/evidence; có thể nhiều link trong cùng ô. Không diễn giải DAT lịch sử thành kết quả kiểm lại giao diện hoặc ranh giới kênh mới.

AC17 và AC69 chỉ kiểm tra dữ liệu offline app; MB01–MB06 chỉ kiểm tra app/thiết bị; NT04–NT05 chỉ kiểm tra client/native. Mười mã này có CRM/API=KAD. NT01–NT03, NT06–NT10 có kiểm tra server/CRM ở đợt đầu và kiểm tra tích hợp app ở đợt sau. Với các AC/CN còn lại, chỉ phần còn áp dụng theo overlay mới kiểm chứng quy tắc nền bằng action/API, phần web đọc hoặc quản lý được phép bằng kiểm thử Office tương ứng, rồi thao tác hoặc kết quả/quyền tương ứng trên app. Không cần tái tạo thao tác tại sạp trên web để nghiệm thu và không tự mở quyền admin trên app để chạy test.

Bước chủ trì tạo test sớm nhất khi có phụ thuộc. Nếu một mã cần kịch bản tích hợp của bước sau thì giữ trạng thái chờ phần đó, cổng nghiệm thu kiểm tra đầy đủ. Đổi code ảnh hưởng mã đã DAT phải chạy lại phần bị ảnh hưởng.

Tại mốc lịch sử B12, G-KHO chỉ kiểm core kho/bán/giá/báo cáo/thông báo của phạm vi khi đó:67AC và6NT backend/CRM. Quyền, ledger và nguồn thông báo tiền được mở rộng B13–B19 rồi kiểm lại trước G-CRM; G-KHO khi đó không phải chờ phần tiền của đợt sau. Các dòng CRM/API core đã đủ hồi quy được cập nhật DAT tại mốc tương ứng; kết quả phần tiền ở B19 và trạng thái Flutter được giữ đúng trong bảng. Hai cổng này không quyết định kênh nào được nhập giao dịch theo yêu cầu mới.

[Đặc tả Laravel mục 5](CRM_LARAVEL_IMPLEMENTATION.md#5-kế-hoạch-kiểm-thử-laravel-và-giao-diện) quy định test API/action/Livewire và 12 luồng browser WEB01–WEB12. WEB01–WEB12 và UI16 trước 04/12 thuộc phạm vi lịch sử; kịch bản mới tuân thủ phân luồng văn phòng. Khi thực hiện, gắn file test/WEB tương ứng vào từng mã AC/CN/NT ở cột bằng chứng; các mã WEB là test kỹ thuật bổ trợ, không thay hoặc tăng số 149 mã nghiệp vụ. Test action/API chứng minh quy tắc nền; phần yêu cầu giao diện cần bằng chứng đúng giao diện Office hoặc Flutter tương ứng.

## Overlay phạm vi: ngừng điều chuyển hàng giữa sạp

Overlay này ưu tiên hơn các mô tả tác nghiệp/duyệt điều chuyển cũ. **Ngừng toàn phần** nghĩa là tình huống điều chuyển không còn là yêu cầu vận hành mới; **ngừng phần ghép** nghĩa là chỉ bỏ bước điều chuyển, giữ các bước độc lập còn lại. Hai nhãn không phải trạng thái DAT/KAD mới. Giữ nguyên 149 dòng ID/status/evidence, các tổng lịch sử và số checkbox B/RW; không lấy 139/149 hoặc phép trừ các mã dưới đây làm mẫu số nghiệm thu hiện hành.

| Mã lịch sử | Phạm vi ngừng áp dụng | Phần còn cần xem xét |
|---|---|---|
| **AC13** | Toàn tình huống tranh chấp bán với xuất điều chuyển | Quy tắc bán không âm vẫn áp dụng ở AC12; không cần dựng lại lệnh điều chuyển để nghiệm thu |
| **AC20–AC28** | Toàn các tình huống xuất/nhận nhiều đợt, nhận thiếu/thừa, trả nguồn, hao hụt vận chuyển, FIFO lô chuyển và chuyển qua ca/kỳ | Chỉ đọc hồ sơ cũ theo quyền nếu dữ liệu tồn tại; nhận hàng NCC, FIFO và hao hụt tại chính sạp không bị loại |
| **AC37** | Toàn tình huống báo cáo hàng đang chuyển/TRANSIT | Thống kê tồn nhiều sạp của Admin vẫn áp dụng; dữ liệu TRANSIT lịch sử nếu có phải giải thích riêng, không tạo mới để kiểm hoặc tự bỏ khỏi đối chiếu |
| **AC47–AC49** | Toàn chuỗi bù sai số điều chuyển, xác minh hai đầu, chờ áp chuỗi và hoàn tất phiếu còn thiếu/thừa | Không còn quyền Admin lập/hủy/chấp thuận/APPLY chuỗi bù. Lịch sử và liên kết nguồn nếu có chỉ được bảo toàn để tra cứu |
| **AC63–AC64** | Toàn tình huống trả điều chuyển, reservation, nhận trả nhiều lần, tranh lượng TRANSIT và đóng phần dư | Admin CLOSE phần trả dư cũng ngừng áp dụng; không đóng/hủy để tự giải phóng reservation hoặc làm sạch tồn cũ |
| **AC06** — ghép | Bỏ bước chuyển lô thiếu giá | Giữ bán/chốt tại sạp, thiếu giá khác 0 và quy tắc không khóa nghiệp vụ còn áp dụng |
| **AC09** — ghép | Bỏ bước chuyển cùng lô qua nhiều sạp | Giữ bổ sung giá, version/lịch sử và bất biến số lượng/doanh thu của sạp sở hữu lô; không dùng chung tồn/lô chỉ vì catalogue chung |
| **AC56** — ghép | Bỏ bước chuyển lô OPENING | Giữ bổ sung giá cho lô đầu kỳ đã bán tại sạp, không đổi số lượng/giá bán/mốc ca |
| **AC59** — ghép | Bỏ phần nhập kg cho điều chuyển | Giữ nhận NCC và bán kg tịnh ba số lẻ, không trừ bì hai lần |
| **MB01** — ghép | Bỏ bước chuyển hàng trong luồng thiết bị | Giữ nhận → bán → kiểm kê tại chính sạp trên các thiết bị yêu cầu |
| **NT01–NT03, NT06–NT10** — sự kiện ghép nếu có | Nếu kịch bản/fixture dùng sự kiện điều chuyển/trả điều chuyển/bù/TRANSIT thì bỏ phần phát sinh mới và push/deep link có tác dụng ghi hoặc phê duyệt của sự kiện đó | Không retire toàn mã NT; giữ commit/outbox/dedupe/ACL, inbox và push của nghiệp vụ còn áp dụng. Thông báo điều chuyển cũ nếu tồn tại chỉ mở lịch sử có kiểm quyền, không chạy lệnh cũ |

Có 16 mã AC ngừng toàn tình huống và 5 mã AC/MB ngừng phần ghép nêu trên; đây là phân loại phạm vi, không phải cách tính một bộ nghiệm thu mới. NT04–NT05 vẫn kiểm hành vi native cho sự kiện còn áp dụng, không cần tạo sự kiện điều chuyển. NT09 giữ sự kiện sửa sai/tài chính trả khách còn áp dụng theo overlay trả hàng bên dưới; không giữ hàng chờ Admin duyệt trả thường lệ. NT10 bàn giao quỹ vẫn giữ nghiệp vụ tiền. Chữ “trả” hoặc “bàn giao” không tự làm mã đó thành điều chuyển hàng. AC44 là đổi SELLABLE/HOLD **trong cùng sạp**, không phải điều chuyển; AC19/AC29, AC57/AC66/AC67 và CN01–CN64 tiếp tục áp dụng đúng phần quyền, báo cáo, kỳ và tiền/nợ sau các overlay hiện hành.

Điều kiện phải kiểm khi triển khai retirement: chặn mọi ghi điều chuyển trên CRM lẫn API/Flutter, kể cả tạo/sửa/hủy nháp, xuất, nhận, kiểm hàng, hao hụt vận chuyển, trả/nhận trả/đóng dư và lập/hủy/xác minh/APPLY bù. Kiểm URL, mount/hydrate, lệnh công khai/snapshot cũ, API ghi và nháp/deep link Flutter cũ; quyền Admin hay quyền bán cũ không mở lại các lệnh này. Các lần retry/lookup phải theo hợp đồng retirement được đặc tả, không tạo thêm bút ghi hoặc chạy tiếp workflow cũ.

Nếu database đã có chứng từ, reservation, chênh lệch hoặc TRANSIT thì giữ lịch sử, snapshot, giá/lô và các liên kết đối chiếu; chưa có kết luận database hiện có hay không có dữ liệu này. Không tự zero, close/cancel, xóa, sửa sổ hay tạo điều chỉnh Admin hai sạp để giả lập chuyển hàng. Xử lý dữ liệu tồn tại cần khảo sát và kế hoạch riêng, không nằm trong lượt sửa plan này.

Cổng/pilot hiện hành chỉ kiểm phần còn áp dụng của bộ mã và các yêu cầu Admin/sạp độc lập mới. Không yêu cầu thực hiện điều chuyển, trả nguồn, bù hoặc tạo TRANSIT để đóng cổng; thay vào đó cần bằng chứng retirement và bảo toàn lịch sử. Không sửa DAT/CHUA_LAM của các dòng lịch sử để giả định đã nghiệm thu yêu cầu mới.

## Overlay phạm vi: trả hàng tại sạp không chờ Admin

Overlay theo [quyết định trả hàng](crm-counter-returns.md) thay các bước Admin duyệt trả/duyệt nghĩa vụ hoàn thường lệ trong mô tả cũ, không thay 149 dòng/status/evidence lịch sử. Không phải cơ chế tự duyệt hồ sơ cũ hoặc nới quyền cho mọi nhân viên. Chỉ người có quyền nhận trả/xác nhận tài chính/chi tương ứng ở **sạp bán gốc** dùng Flutter/API; CRM chỉ xem/audit và xử lý hồ sơ sửa sai quản lý theo quyền, không chèn cổng review thường lệ vào giao dịch mới.

Nhân viên chọn các sản phẩm và kg thực trả, căn cứ đơn/dòng/lô gốc, tình trạng hàng và số đã trả trước. Xác nhận tài chính của người có quyền thay bước chờ Admin: đơn đã trả đủ thì hoàn tiền, đơn chưa trả thì giảm nợ theo nguồn/hạn mức; ghi hoàn thực tế chỉ khi đã giao tiền và đủ điều kiện ca/quỹ. Thiếu quyền/căn cứ, quá kg/giá trị, stale version, vượt dư nợ hoặc quỹ không đủ vẫn bị chặn hoặc giữ trạng thái đúng nguyên nhân, không giả lập đã chi để hoàn tất ngay.

**Quy tắc tiền giữ nguyên khi đổi kênh:** nhân viên có quyền xác nhận phần đã thanh toán được hoàn F và phần thực còn nợ được giảm C từ căn cứ/ghi chú; F ≥ 0, C ≥ 0, F + C = giá trị hàng trả. Đơn đã trả một phần hoặc có thu nợ về sau vẫn xác nhận F/C có căn cứ, không tự ưu tiên cấn nợ hoặc chia theo tỷ lệ từng sản phẩm. Giữ công nợ cộng dồn theo khách/sạp, giới hạn nguồn đơn sau sửa sai và các lần đã xử lý; không tự phân bổ thu nợ về đơn. Thiếu căn cứ là ngoại lệ cần đối chiếu, không tự đổi phần giảm nợ thiếu thành tiền hoàn. Nếu sau này có quyết định tự động khác thì cập nhật chính sách/ca nghiệm thu riêng; đề xuất đó không chặn phạm vi hiện tại.

Ví dụ phải kiểm khi triển khai: đơn Su su 200.000đ + cà chua 300.000đ, trả hết Su su có giá trị trả 200.000đ và cà chua còn 300.000đ; đơn gốc 500.000đ vẫn truy vết được. Đã trả đủ thì hoàn 200.000đ, giữ nợ đơn khác; chưa trả và đủ dư nợ hợp lệ thì giảm 200.000đ. Nếu đã trả 250.000đ, nhân viên xác nhận F/C của phần trả theo căn cứ, không tự chia 50/50 hoặc cấn tổng nợ. Kiểm thêm trả một phần kg và các lần trả trước.

| Mã/nhóm lịch sử | Phần thay trong nghiệm thu hiện hành | Phần vẫn phải kiểm |
|---|---|---|
| **AC40, AC43, AC45–AC46, AC53, AC60** | Trả/đảo và số thực nhận tại sạp gốc qua Flutter; không thêm vòng Admin duyệt thường lệ | Chọn sản phẩm/kg, nguồn đơn/lô, tình trạng hàng, số còn được trả, làm tròn và lũy kế; một lần hoàn kho/giảm doanh thu, snapshot cũ bất biến |
| **CN34–CN43, CN46, CN53, CN58, CN64** | Nhân viên có quyền xác nhận tài chính tại sạp; các bước “Admin duyệt”, “chờ duyệt” và “duyệt nghĩa vụ” thường lệ của phạm vi cũ không còn là gate mới | Giữ xác nhận F/C có căn cứ, version, tổng giá trị và giới hạn nguồn/nợ/hoàn; trả một phần không tự chia theo tỷ lệ hoặc cấn tổng nợ. Dữ liệu thanh toán cũ không rõ vẫn cần căn cứ, không tự suy hoặc tự duyệt |
| **CN44–CN45, CN62** | Chi hoàn từ kết quả tài chính hợp lệ tại sạp, không phải chờ một Admin duyệt riêng trước chi thường lệ | Chỉ chi khi đã xác nhận hợp lệ, đủ quyền/ca/quỹ, intent và bằng chứng giao thực tế; giữ reserved/paid/remaining, chống hai người chi phần cuối, lookup/retry không nhân phiếu |
| **CN55** | Không từ chối người nhận trả chỉ vì không phải Admin; phải có quyền trả/tài chính/chi tương ứng tại sạp bán gốc | Từ chối người thiếu quyền, sai sạp/nguồn, token bị thu hồi và phương thức ngoài phạm vi; không mở quyền quản lý chung trên Flutter |
| **CN24, CN30–CN33, CN52, CN54, CN56, CN59–CN61** | CRM vẫn có hồ sơ sửa sai/đối soát quản lý theo quyền; không dùng hồ sơ này làm phê duyệt thường lệ cho trả mới | Giữ nguồn/revision/audit, số trước-sau, lịch sử nợ/quỹ và giới hạn nguồn đã giảm nợ/đã chi; không sửa đè hoặc hủy đơn giản nghĩa vụ đã có giao dịch |
| **NT09** — phần ghép | Không tạo công việc chờ Admin duyệt cho giao dịch trả mới hợp lệ | Thông báo kết quả trả/hoàn/giảm nợ và sửa sai còn áp dụng theo quyền, trạng thái mới nhất và dedupe; mở thông báo không xác nhận/chi hộ |

Khi triển khai phải kiểm cả thao tác hợp lệ của nhân viên có quyền tại sạp gốc không chờ Admin và từ chối người/sạp/nguồn sai; server giữ proof, cap kg/tiền lũy kế, version/preview, idempotency và concurrency. Kiểm trả đủ/chưa trả/trả một phần/thu nợ về sau theo xác nhận F/C hiện có, đối chiếu kho, doanh thu, nợ và tiền thực chi theo chứng từ. Chưa có triển khai/bằng chứng app-thiết bị thì không tự ghi DAT cho luồng mới; các mã lịch sử vẫn nguyên trạng.

Không batch-approve, chuyển trạng thái hoặc tự chi/giảm nợ cho hồ sơ legacy đang PENDING_REVIEW/APPROVED_PENDING_PAYOUT hoặc thiếu căn cứ chỉ vì đổi chính sách. Giữ hồ sơ và bằng chứng, khảo sát và lập phương án chuyển tiếp riêng. Sửa sai quản lý sau giao dịch và hoàn tiền thừa do sửa phiếu thu là nghiệp vụ riêng, không tự bỏ các phê duyệt đó. Overlay sạp độc lập/no-transfer vẫn áp dụng: nhận trả tại sạp bán gốc không được dùng như chuyển hàng giữa sạp.

## Phân loại nghiệm thu hiện hành theo kênh

Bốn nhãn dưới đây phân loại **phần kiểm tra**, không tạo thêm mã AC/CN/MB/NT và không phải bốn nhóm loại trừ nhau. Bộ mã vẫn là 69 AC, 64 CN, 6 MB và 10 NT, tổng 149 mã. Khi một mã ghép cả chuẩn bị, tác nghiệp và duyệt, chỉ từng phần được phép xuất hiện ở kênh tương ứng.

| Kênh | Phạm vi nghiệm thu hiện tại | Bằng chứng cần có khi kiểm phần bị thay đổi |
|---|---|---|
| **Office read** | Tổng quan, tồn, đơn, nhận hàng, thu/chi, lịch sử, báo cáo, ảnh và thông báo trong quyền. Đọc các đầu ra tương ứng của AC/CN và NT01–NT03, NT06–NT10; không nhập giao dịch tại sạp để tạo dữ liệu kiểm tra web. | Trang mặc định tổng các sạp trong quyền; bộ lọc sạp chỉ cục bộ. Danh sách/chi tiết, liên kết nguồn, số liệu và phân quyền khớp dữ liệu nền; không lộ giá/tiền ngoài quyền, không có lệnh tác nghiệp tại sạp. |
| **Office management** | Quản lý danh mục, nhân viên một sạp, khách sỉ; kỳ/tồn-nợ đầu/chuyển sổ; kế hoạch và phiếu nhập kho trực tiếp Admin; giá vốn/giá bán dự kiến theo lô; điều chỉnh tồn có chứng từ và sửa sai quản lý còn áp dụng theo overlay/[ma trận](crm-office-workflow.md). | Admin được nhập kho/điều chỉnh/sửa sai đúng quyền, phiên bản, căn cứ và lịch sử; không làm gate duyệt trả/duyệt hoàn thường lệ. Nhân viên không dùng lệnh Admin. Bán/thu khách/xuất bán/kiểm kê thực tế/chi tiền/mở-chốt ca ngoài kênh vẫn bị từ chối; không còn CLOSE/APPLY hay ghi điều chuyển. |
| **Field API** | Server/action/API cho nghiệp vụ còn áp dụng tại sạp, gồm nhân viên có quyền nhận trả từng sản phẩm/kg, xác nhận tài chính và hoàn/giảm nợ tại sạp bán gốc không chờ Admin. Nhận NCC/bán/thu/đảo/chỉnh giá đơn, số cân, ca/quỹ vẫn theo quyền. 67 AC/64 CN/8 NT chỉ là cách chia phạm vi lịch sử. | Giữ quyền một sạp, token, proof, preview/version, decimal, cap lượng/nợ/quỹ, idempotency, ledger và concurrency. Nhân viên xác nhận F/C có căn cứ theo quy tắc hiện có, không tự autoallocate/debt-first. API ghi điều chuyển phải chặn khi triển khai; session web không thay token thiết bị, API PASS không xác nhận Flutter đã có. |
| **Flutter device** | Phần Flutter còn áp dụng của bộ 149 mã theo overlay và quyền: giao diện tại sạp, tích hợp, offline, lưu trữ bảo mật, push và native. AC17/AC69, MB01–MB06, NT04–NT05 chỉ có phần này; MB01 bỏ bước chuyển hàng. | B20–B25 vẫn 0/68 ở baseline checklist, chưa có ứng dụng để nghiệm thu thiết bị. Giữ CHUA_LAM lịch sử; khi triển khai cần bằng chứng đúng phần còn áp dụng và việc từ chối workflow điều chuyển cũ, gồm model/OS/build và môi trường API/push. |

Các mã ghép cần đọc ranh giới như sau:

| Nhóm kịch bản | Office management / Office read | Field API / Flutter device |
|---|---|---|
| AC01–AC05: kế hoạch và nhận hàng | Quản lý kế hoạch; Admin tạo/xác nhận phiếu nhập kho trực tiếp, xem lô/lịch sử/chênh lệch | Nhân viên nhận đúng quyền một sạp; không xác nhận lại cùng lần nhập Admin đã ghi, kiểm chống trùng giữa hai kênh |
| AC06–AC10, AC56, AC62, AC68; CN21: giá vốn | Quản lý giá lô, lý do/lịch sử; đọc thiếu giá, phiên bản và báo cáo | Tác nghiệp vẫn tuân thủ quy tắc lô thiếu giá; đọc giá theo quyền. Giá lô quản lý khác với chỉnh giá đơn bán tại sạp |
| AC41, AC54–AC55, AC67; CN19, CN26, CN28–CN29: khởi tạo | Quản lý tồn/nợ đầu, xác nhận 0 và chuyển sổ; tra cứu nguồn | Kiểm điều kiện sẵn sàng khi mở ca/bán, không tự nhập lại số đầu trong tác nghiệp |
| AC25, AC47–AC49, AC63–AC64: điều chuyển đã ngừng | Chỉ tra cứu lịch sử nếu có; CLOSE phần trả dư và lập/hủy/chấp thuận/APPLY bù đều ngừng áp dụng | Không tạo/nhận trả/cân/xác minh hoặc ghi điều chuyển mới; API và Flutter phải từ chối khi triển khai, không chuyển các bước cũ sang app |
| AC31–AC34, AC61, AC65–AC66; CN22, CN45, CN47, CN49–CN51, CN63: kỳ, kiểm kê và quỹ | Quản lý kỳ chung; đọc, duyệt/trả sửa/hủy kiểm kê theo ma trận; xử lý chênh lệch/trách nhiệm bàn giao | Mở/chốt ca, bắt đầu kiểm kê, nhập số cân/tiền, gửi duyệt, lập/giao/xác nhận bàn giao và tiếp nhận nguồn tiền thực tế |
| CN24, CN30–CN33, CN52, CN54, CN56, CN59–CN61: sửa sai quản lý | Hồ sơ sửa sai/đối soát theo quyền, revision/căn cứ/audit; không là vòng duyệt trả mới thường lệ | Xem kết quả theo quyền; mọi chi thực tế vẫn có intent/xác nhận và chỉ tính khi giao tiền |
| AC40, AC43, AC45–AC46, AC53, AC60; CN34–CN46, CN53, CN55, CN58, CN62, CN64: trả tại sạp gốc | Tra cứu/audit và sửa sai quản lý theo quyền; không duyệt trả/duyệt nghĩa vụ hoàn thường lệ | Nhân viên có quyền chọn sản phẩm/kg, xác nhận F/C có căn cứ và hoàn/giảm nợ không chờ Admin; giữ cap/version/proof. Xác nhận tài chính không đồng nghĩa đã giao tiền |

Các phần chưa liệt kê riêng theo overlay sạp độc lập trước, rồi bốn nhãn và ma trận nghiệp vụ; không mặc định thành lệnh web hoặc API được phép. Danh mục sản phẩm/NCC chung không chia sẻ tồn hoặc tạo quyền bán sạp khác. Ngoại lệ như người nhận xác nhận phiếu nộp tiền quản lý phải kiểm đúng quyền/chứng từ trong ma trận; không mở rộng sang xác nhận bàn giao hoặc nguồn tiền tại sạp.

Khi nghiệm thu thay đổi phân luồng, cần cả kiểm tra web dương tính cho đọc/quản lý hợp lệ và âm tính cho URL cũ, mount/hydrate, lệnh Livewire công khai, snapshot cũ. Lệnh bị chặn không được ghi giao dịch. Kiểm lại API/action bị ảnh hưởng riêng; giữ Flutter chờ cho đến khi có bằng chứng thiết bị. Đây là tiêu chí phải kiểm, không phải kết quả chạy mới của đợt rà soát tài liệu.

## Nghiệm thu bổ sung theo phạm vi Admin mới

Trạng thái: **CHỜ TRIỂN KHAI/ĐỐI CHIẾU VÀ KIỂM CHỨNG** theo [các trường hợp Admin phải nghiệm thu](crm-admin-scope.md#các-trường-hợp-phải-nghiệm-thu-bổ-sung). Không dùng DAT lịch sử để đóng các thay đổi mới; các tiêu chí dưới đây không cộng vào bộ 149 mã hoặc tạo thêm tick B/RW trong lượt sửa plan.

| Phần cần kiểm mới | Bằng chứng bắt buộc |
|---|---|
| Nhân viên một sạp | Create/update/import/API từ chối 0 hoặc hơn 1 sạp cho nhân viên; Admin giữ phạm vi quản lý toàn hệ thống; chuyển sạp thu hồi quyền cũ và giữ lịch sử/chứng từ |
| Nhập kho Admin | Browser Admin tạo phiếu nhiều sản phẩm, xác nhận tạo lô/ledger/balance đúng một lần; nhân viên/snapshot ngoài quyền bị chặn, API Flutter hợp lệ vẫn chạy; cùng lần nhận CRM–Flutter không nhân đôi |
| Giá theo dòng/lô | Giá vốn và giá bán dự kiến riêng từng sản phẩm/lần nhập, có version/lý do/người/thời gian; null khác 0, không thay giá bán đơn đã ghi |
| Điều chỉnh tồn Admin | Ví dụ 200 → 180 tạo phiếu −20 có lô/trạng thái/số trước-sau/actor/thời gian/lý do/ghi chú; kiểm tăng có nguồn hợp lệ, thiếu ghi chú, âm tồn, stale version, retry/tranh chấp; ledger/balance/report/source link cùng đúng |
| Thống kê, khách sỉ và nợ | CRUD giữ lịch sử; tổng sản phẩm/đơn/dòng tiền khớp chi tiết/CSV, nhập kho/điều chỉnh không tạo dòng tiền giả; nợ đầu + nợ mới − trả nợ − giảm nợ ± điều chỉnh khớp số dư theo khách/sạp và tổng |
| Sạp độc lập, không điều chuyển | Mỗi sạp có phiếu nhập/tồn/bán riêng, nhân viên đúng một sạp; Admin thống kê nhiều sạp, dùng catalogue sản phẩm/NCC chung nhưng không dùng tồn sạp khác. CRM/Admin/API/Flutter từ chối mọi ghi điều chuyển, CLOSE trả dư và APPLY bù; nếu có dữ liệu cũ thì chỉ bảo toàn/đọc trong quyền, không tự zero/close |

Kiểm thiết kế kỳ/mốc ghi sổ quản lý cho nhập và điều chỉnh kho; không mở ca POS giả, ghi vào kỳ đã khóa hoặc bỏ guard của writer kiểm kê để hoàn thành form. Luồng điều chỉnh tồn độc lập chưa được chứng minh bởi test chốt kiểm kê hiện có.

## Kho và bán hàng · 69 AC

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| AC01 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): PurchasePlanCommands/API/UI và ReceivingTest native lập/gửi100kg, stock_events vẫn0 trước nhận |
| AC02 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): ReceiveGoods/API/UI/browser nhận96/100, movement/balance96 và cònchờ4 |
| AC03 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): nhận96 rồi4 tạo2receipt/2lot, stock100, đối soát khớp, browser desktop/tablet |
| AC04 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): replay/current-read, lookup saucommit, unknown response giữ key/payload,2process cùngkey chỉ1lần ghi |
| AC05 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): nhận101.125/100 cần lýdo, nguyên dựkiến, sốthừa/chênhlệch, outbox; action/API/Livewire |
| AC06 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): lô thiếu giá vẫn bán/chuyển/chốt; golden và module113testcase có lượt PASS. [full Dusk27/773](evidence/B12-browser-20261203.md) trên native FK ON. |
| AC07 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): hạn giá lưu theo ngày lịch UTC+7, quá hạn chỉ nhắc; null khác0, không khóa bán. ReceiveGoods15ca trong mixed34/533 và [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC08 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): lô hết hàng chưa có giá vẫn trong danh sách; NativeWEB08 trong [full Dusk27/773](evidence/B12-browser-20261203.md) nhập giá và xem lịch sử thành công. |
| AC09 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): giá cùng lô/phiên qua nhiều điểm, ledger và doanh thu bất biến; goldenv2/source drilldown có lượt PASS; [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC10 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): duplicate/out-of-order/fenced worker, current v2 và cost_as_of v1, lý do/history có lượt PASS; [restore/verify B12](evidence/B12-backup-restore-20261203.md) phục hồi3requests/3runs/39rows. |
| AC11 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/UI/WEB04 bán12 với2dòng8/4, mộtđơn180000đ, tồnA0/B26 |
| AC12 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): 2process/MySQLconnection tranh lượngcuối, SiteLock, không âm và đốisoát; core6/223/full28/748 |
| AC13 | B06/B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): hai process/connection thật PostSale↔DispatchTransfer ở cả hai thứ tự; core/full concurrency8/211 mỗi profile, không âm hoặc ghi trùng, sổ khớp |
| AC14 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API/UI/WEB05 stale→STOCK_CHANGED, explicitpreview7/5; khôngtựđổiFIFO |
| AC15 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API replay cùngkey qua expiry/CLOSED/lostcreatequyền, khôngghi thêm |
| AC16 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API cùngkeyđổi payload trảconflict, header/body khác nhau422, khôngghi thêm |
| AC17 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| AC18 | B06 | B23 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): API/UI/WEB05 làm mất phản hồi sau committhật; lookup/retry cùngkey/payload nhận đơncũ |
| AC19 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale AC19 local10/toànchợ60,preview15 bịchặn; full14/92, đốisoátkhớp; khônglấy tồnđiểm khác |
| AC20 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): xuất20 nguồn0/TRANSIT20/đích0; [browser cuối](evidence/B09-browser-windows-20261202.md) native dispatch và hồi quy Inventory đạt |
| AC21 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): nhận đủ20, TRANSIT0/đích20/cùng lô; [browser cuối](evidence/B09-browser-windows-20261202.md) ghi nhận thực tế và đối chiếu DB |
| AC22 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): Boundary nhận19/20 báo kiểm xong còn1, không tự waste; API/UI/notification và cạnh tranh đạt; [browser inspection](evidence/B09-browser-windows-20261202.md) không tự giảm TRANSIT |
| AC23 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): nhận12+8, business receipt_ref, hai key/tranh nhận, replay sau khóa ca; [browser pending/retry](evidence/B09-browser-windows-20261202.md) chỉ một lần ghi |
| AC24 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md) và [browser cuối](evidence/B09-browser-windows-20261202.md): cân21, ghi SELLABLE12/HOLD8 và quan sát1 ngoài sổ; hồi quy kiểm kê21−1 giữ20, không adjustment ảo |
| AC25 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | Trả1kg chỉ tăng nguồn theo thực nhận0,4+0,6kg, giữ lô/FIFO, reservation và idempotency;32functional qua các tập, race core/full và [Dusk cuối2/71](evidence/B10-browser-20261202.md) đạt. [B10.01–.03](evidence/B10-20261202.md) |
| AC26 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): literal waste1/replay, receive↔waste tranh cap cả hai thứ tự core/full; [browser waste](evidence/B09-browser-windows-20261202.md) chứng từ/ca/trách nhiệm và SITE không trừ lại |
| AC27 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): BoundaryTest nhận lô mới trước rồi lô cũ; PostSale tại đích thực xuất8+4, tổng180000, giữ lô/fifo_at; core/full functional PASS |
| AC28 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): xuất kỳ cũ, nguồn đóng/mở kỳ mới, đích nhận12 ở kỳ cũ rồi đóng/mở kỳ mới và nhận8; ca/kỳ riêng, replay cũ không ghi thêm |
| AC29 | B03 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC30 | B03 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC31 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hao hụt đã ghi 3/30 → book27; phát hiện mới2 và actual24 → chỉ WASTE2 + adjustment−1, tổng hao hụt5 |
| AC32 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hai tiến trình bán/nhận thật ↔ Begin cả hai thứ tự, chứng minh MySQL lock wait; cutoff/ledger khớp, COUNTING chặn lệnh thường |
| AC33 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hai key Close cạnh tranh, replay/currentread và browser mất phản hồi HTTP200 sau commit → cùng key; một snapshot/một lần điều chỉnh |
| AC34 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): Close PENDING cost được, snapshot giữ trạng thái/phiên bản lúc chốt; API/report desktop/tablet chỉ rõ thiếu giá, không coi null bằng0 |
| AC35 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): một đơn hai sản phẩm/hai lô vẫn1đơn, filter không nhân dòng; ReportQueries/exports/goldenv2 đạt; [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC36 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): stock as_of đọc ledger với một consistent snapshot, khác current balance; queries/API/Livewire đạt; hai snapshot race dispatch/receive2/52 đạt. |
| AC37 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): market/SITE/TRANSIT/as_of tại20/8/0 giữ tổng20; hồi quy TransitQueries và [browser](evidence/B09-browser-windows-20261202.md) phân biệt nhận/quan sát ngoài sổ |
| AC38 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): puremath/PostSale/API/UI kg3lẻ và nhiều nhóm/giá, tổng nhóm=tổngdòng=sale, decimalstring |
| AC39 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): báo cáo theo business_period_id và nhãn hai ngày, không cắt00:00; queries/API/Livewire và [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC40 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Commands core/full22/438 + API/UI21/228 mỗi profile; browser DESTROY sau đóng ca thật ghi ca mới, snapshot cũ bất biến |
| AC41 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): OpeningPosting, ReconcileInventory, DevelopmentOpeningSeederTest; WEB03 ghi/đọc tồn, seed4điểm qua action và đối soát khớp; Flutter chưa làm |
| AC42 | B12 | B25 | DAT | CHUA_LAM | CHO_XAC_MINH | [restore/verify B12](evidence/B12-backup-restore-20261203.md): backup→restore-check→verify cùngUUIDf5a,88bảng/7ảnh,6chứng từ+ACL,238FK/137CHECK không lỗi; crypto/CSV/outbox/valuation/worker phục hồi, verify cuối0mutation. App/thiết bị còn B25. |
| AC43 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08 nền](evidence/B08-20261202.md): HOLD2 khi tồn0 rồi Waste một lần; API/UI đạt, [browser9.6 cuối](evidence/B09-browser-windows-20261202.md) mixed/DESTROY native và DB đối chiếu đã qua |
| AC44 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): ChangeStockCondition cặp SELLABLE/HOLD, tổng không đổi, FIFO chỉ SELLABLE, ACL và nguồn lịch sử; browser HOLD3/27 giữ SELLABLE24 |
| AC45 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08 nền](evidence/B08-20261202.md): VOID sau trả2/10 bị chặn/cap8 còn lại; [browser9.6 cuối](evidence/B09-browser-windows-20261202.md) native mixed return rồi đọc lại đơn đã qua |
| AC46 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Concurrency9/326 core/full: VOID↔Return hai thứ tự, 2PID/2connection thật, bên thua409 không ghi thêm; hoàn không vượt nguồn |
| AC47 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | COUNT_CORRECTION dùng actions thật, nguồn0/đích21/TRANSIT0,3typed events nguyên tử, giữ snapshot/phiếu gốc và giới hạn bù;45functional/concurrency core+full/browser3đạt. [B10](evidence/B10-compensation-20261202.md) |
| AC48 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | WAITING rõ từng đầu khi thiếu ca/COUNTING/confirmationstale;0bút kho, preview/resume mới giữ ký còn hiệu lực và kiểm ACL/ca lại. Races/source-destcounting/native2actors đạt. [B10](evidence/B10-compensation-20261202.md) |
| AC49 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | TRANSIT0+EXCESS1 khôngcomplete; bù0,4còn0,6 vẫnchờ. Mixed1case bùxong nhưngT1/reserved1/SHORT1 chỉcomplete sau nguồn nhận trả1; không đếmtrùng quan sát. [B10](evidence/B10-compensation-20261202.md) |
| AC50 | B06 | B23 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md) và [B07](evidence/B07-20261202.md): PostSale replay sau CloseShift thật + token hết hạn, trả đúng đơn cũ trước kiểm ca/tồn, current read vẫn bắt buộc |
| AC51 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): hai process cùngsales.post/key chờrequestrow, chỉmộtđơn/sựkiện; lookupowner/currentread |
| AC52 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): Unit/PostSale/Livewire3.030×12500=37875; tách1.015+2.015→12688+25187, cùngtổng |
| AC53 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Unit35/64 + Commands22/438 core/full: dòng làm tròn37875 trả lẻ hết, nhiều PRICE basis, net không âm từng phiếu/về0 cuối |
| AC54 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): draft/post thiếu NCC/ngày gốc, giá null, lý do FIFO ước tính; WEB03 có hàng đọc lại tên/lô/lượng và ledger; Flutter chưa làm |
| AC55 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): replay cùng key, khác key sau READY bị chặn; hai process chỉ một event/lượng tăng; API và WEB03; Flutter chưa làm |
| AC56 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): lô OPENING đã bán/chuyển được bổ sung giá cùng lô, không ghi thêm số lượng/doanh thu; commands/goldenv2 và [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC57 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): bốn điểm dùng cùng kỳ, giữ giờ thực tế; ReportQueries và AC66 riêng1/23 đã đạt. [FullCore881/10247 tạiB12 đã đạt](evidence/B12-warehouse-acceptance-20261203.md). |
| AC58 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): ca giữ kỳ cũ qua00:00/đóng muộn, snapshot và báo cáo truy lại đúng kỳ; ReportQueries/PeriodClosure1/23 và [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC59 | B05/B06/B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md), [B06](evidence/B06-20261202.md), [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): nhận/bán kg tịnh và chuyển thực12.350kg, giữ đúng ba số lẻ vào receipt/balance/TRANSIT, không trừ bì; vế chuyển core/full PASS |
| AC60 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md) và [B11](evidence/B11-costs-reports-20261202.md): CorrectedSalesReport2/18, golden và dashboard loại đơn đảo đã PASS; [full Dusk27/773](evidence/B12-browser-20261203.md) kiểm đảo/replay không nhân kho. |
| AC61 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Core2/18 và full branch STOCK_ONLY: actual begin/render/close không SQL tiền; paired money close được kiểm riêng trong B17. |
| AC62 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): snapshot thiếu giá cố định; cost_as_of thiếu/v1/v2 cho2kg và quyền drilldown đúng. [restore/verify B12](evidence/B12-backup-restore-20261203.md) kiểm snapshot/cost markers không đổi. |
| AC63 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B10](evidence/B10-20261202.md) và [B11](evidence/B11-costs-reports-20261202.md): xuất20/nhận19/trả1, reportSITE+TRANSIT/golden không cộng trùng; [full Dusk27/773](evidence/B12-browser-20261203.md) trả nguồn và [restore/verify B12](evidence/B12-backup-restore-20261203.md) giữ chuỗi chứng từ. |
| AC64 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | Cân0,4+0,6kg, replay mỗi lần cân và đóng dư0,6giữTRANSIT đạt;8race/248assertions mỗi profile core/full qua6+2cases, gồm lập trả↔nhận thường/hao hụt cả2thứtự, tranh kg cuối và nhận trả↔đóng dư. [B10](evidence/B10-20261202.md), [race](evidence/B10-schema-concurrency-20261202.md) |
| AC65 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC66 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC67 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC68 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): ReceiveGoods15ca native trong mixed34/533, saved received_local_date/cost_due_days_applied/cost_due_date, overdue boundary và OPENING ngàyhẹn riêng đạt; không tính lại hạn lô cũ. |
| AC69 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |

## Tiền và công nợ · 64 CN

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| CN01 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN02 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN03 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN04 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN05 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN06 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN07 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN08 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN09 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN10 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN11 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Bốn điểm1000000+2000000+0+500000=3500000,1khách/4READY; writer thật thu200000 tại điểm4: RR cũ3500000, mới3300000; profile/drilldown/currentACL đạt. |
| CN12 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN13 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. [B18](evidence/B18-acceptance-map-20261203.md): actual receipt700000=400000sale+300000debt; không đếm header/segments trùng. |
| CN14 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Golden hai ca: bán10000000/thu9000000/credit3000000; seller-linked7000000 và collector2000000; ORIGINAL/EFFECTIVE, UI/native/CSV đạt. |
| CN15 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN16 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN17 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Paired close thật rồi replay sale+collection sau expiry/runtime-off; canonical results và toàn DB digest giữ nguyên. |
| CN18 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN19 | B13 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B13 hoàn tất](evidence/B13-payments-foundation-20261203.md): nợ đầu không tăng doanh thu/đơn/kg/thu tiền,87/623/browser3/75/hồi quy954mỗi profile đạt |
| CN20 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN21 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN22 | B17 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Hai process thu nợ↔Begin hai thứ tự, cutoff nhất quán và không tiền/nợ ghi sau COUNTING. |
| CN23 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN24 | B15 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B15](evidence/B15-acceptance-map-20261203.md): Sửa amount bằng revision liên kết, immutable nguồn, một next-tip; atomicity và concurrent approve đạt local. |
| CN25 | B18 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Ledger lịch sử T0=1000000, T1thu200000→800000; không dùng currentbalance. Late opening không back-project vào kỳ cũ; boundary UTC6/timezone đạt. |
| CN26 | B13 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B19 actual core22→full28 hai điểm](evidence/B19-cutover-source-and-concurrency-20261203.md): 1/137, giữ hash mọi dữ liệu core, legacy UNKNOWN, explicit nợ125000/0 và replay không tự tạo/cộng trùng nợ |
| CN27 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): Nguồn, phép tính, hành vi và test-ID cụ thể xem bản đối chiếu B14; phạm vi CRM/API local. |
| CN28 | B13 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B19 source/upgrade](evidence/B19-cutover-source-and-concurrency-20261203.md): NOT_INITIALIZED/balance=null khác explicit READY0; activate không tự khởi tạo mọi account, checkout giữ admission/provenance |
| CN29 | B13 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B13 hoàn tất](evidence/B13-payments-foundation-20261203.md): hai process/key khác chỉ nhập nợ đầu một lần, replay/current ACL vàbrowser đạt; core/full954mỗi profile đạt |
| CN30 | B18 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Count Aexpected1000000/count800000/diff−200000 bất biến; ORIGINAL1000000/EFFECTIVE800000, activityB−200000/quỹB0, source drilldown đạt. |
| CN31 | B15 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B15](evidence/B15-acceptance-map-20261203.md): Chuyển khoản thu300k, khách đúng1m→700k/khách sai700k→1m, quỹ không thu thêm; hai account nguyên tử. |
| CN32 | B15 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B15](evidence/B15-acceptance-map-20261203.md): Giảm nợ đúng100k, nguồn phải hoàn200k/paid0, phục hồi khách sai và không tạo payout. |
| CN33 | B15 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B15](evidence/B15-acceptance-map-20261203.md): Customer correction CHECKOUT bị409 cả preview/POST, mọi bảng giữ nguyên. |
| CN34 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): C400000/F0, không payout; kho/doanh thu một lần |
| CN35 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): F400000/C0, nợ khác300000 giữ nguyên |
| CN36 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): F250000/C150000, đúng từng chân |
| CN37 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): thu nợ thực, admin chọn receipt/revision và xác nhận, không phân bổ ngầm |
| CN38 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): PENDING_REVIEW cùng kho/doanh thu; chưa có entry/obligation trước duyệt |
| CN39 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): dư nợ100000 không cho C150000; stale buộc xem lại |
| CN40 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): R100000/F60000/C40000; lũy kế/làm tròn |
| CN41 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): hai key/two PID duyệt cùngv1: một quyết định, một entry/O; B08 không nhận hàng hai lần |
| CN42 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): SELLABLE3kg, HOLD2kg→WASTE2kg; F/C theo giá bán, cost NULL/PENDING_COST |
| CN43 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Nghĩa vụ200000/paid0/reserved100000 không giảm quỹ; actual payout100000 hai lần→remaining0; tách tiền sử250000/chiA và duyệt200000/chiB. |
| CN44 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): actual100000+150000, tranh phần cuối, mất phản hồi POST→lookup/replay một phiếu |
| CN45 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Unknown outgoing chặn begin; verified non-delivery/cancel rồi actual COUNTING/CLOSED chặn chi mới; nghĩa vụ chờ giữ nguyên. |
| CN46 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): checkout700000 gồm sale400000 + thu nợ cũ300000; chỉ F400000 |
| CN47 | B17 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Actual500000+9000000−250000−8000000=1250000, đếm1240000/thiếu10000 có lý do+duyệt, không event bù. |
| CN48 | B17 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17](evidence/B17-acceptance-map-20261203.md), [B18](evidence/B18-acceptance-map-20261203.md): tender750000/change250000/retained500000; actual return/refund250000→cash/count250000, originalreceipt500000 và nợ không giảm lần hai. |
| CN49 | B17 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Actual allocation500000+740000=1240000, mỗi receiver tự nhận; không cash event cho final allocation. |
| CN50 | B17 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Source CLOSED, partial receipt chỉ tạo nguồn thực nhận, outstanding/tranh chấp tách riêng; không mở lại ca cũ. |
| CN51 | B17 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Receive replay và native source-use UNIQUE chung OPENING/FUNDING; hai process cùng nguồn chỉ một lần dùng. |
| CN52 | B18 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Frozen cash_counts/shift_close_snapshots không đổi sau sửa; report quỹ mở biên bản gốc, activity mở quyết định sửa; không cash-out giả. |
| CN53 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): entry ở ca duyệtA, chi thực ởB, doanh thu không ghi lại; CLOSED/openB là readiness fixture |
| CN54 | B18 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Adjustment+50000 tạiT2→850000 không cash event; T0vẫn1000000/T1vẫn800000 và fingerprint lịch sử giữ nguyên. |
| CN55 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): current ACL/sai điểm/nhân viên nhận hàng/owner intent và CASH-only |
| CN56 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): nguồn đã C/reserved/paid bị chặn sửa đơn giản; giữ lịch sử, đối soát liên kết |
| CN57 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md): API18/448 gồm6case bổ sung: HTTP422/409 và hash toàn bộ bảng không đổi. |
| CN58 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): 50/50 bị422; đúng60/40 mới duyệt một lần |
| CN59 | B14 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B14](evidence/B14-acceptance-map-20261203.md) giữ partial/legacy UNKNOWN; [B15](evidence/B15-acceptance-map-20261203.md) CN59 literal1/30: gốc250k/effective200k/pending190k, sourcev2 và account0 sau thu cộng dồn; đọc không mutation. |
| CN60 | B18 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Receipt300000→CUSTOMER correction DEBT100000+REFUND200000; actual payout100000 hai lần giữ historicalretained300000, remaining0/cash giảm200000 một lần. |
| CN61 | B18 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B18 map](evidence/B18-acceptance-map-20261203.md), [inventory](evidence/B18-regression-inventory-20261203.json): Same-origin correction1000000→800000/replay không delta; closeexpected800000/count800000/ORIGINALrevision2; source/prefix/same-clock và query đạt. |
| CN62 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): trước duyệt bị chặn; full250000 một payout; F0 không payout; không hủy lịch sử đã chi |
| CN63 | B17 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Actual400000 receipt→opening400000→late100000 receipt→funding100000, replay không delta, count/snapshot gốc nguyên. |
| CN64 | B16 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): nguồn cũ đăng ký explicit; typed opening đúng khách/điểm/cap, thiếu căn cứ bị chặn |

## Thiết bị và giao diện · 6 MB

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| MB01 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB02 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB03 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB04 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB05 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB06 | — | B25 | KAD | CHUA_LAM | CHUA_LAM | — |

## Thông báo · 10 NT

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| NT01 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT02 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT03 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT04 | — | B24 | KAD | CHUA_LAM | CHUA_LAM | — |
| NT05 | — | B24 | KAD | CHUA_LAM | CHUA_LAM | — |
| NT06 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT07 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT08 | B11 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): UTC+7 daily dedupe, soldout/null/0, giá vừa nhập và quyền hiện tại;23reminder tests có lượt PASS; scheduler thật sau [restore/verify B12](evidence/B12-backup-restore-20261203.md) không nhân nghiệp vụ. Flutter/native chưa làm. |
| NT09 | B16 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B16 map](evidence/B16-acceptance-map-20261203.md), [API/CRM](evidence/B16-api-ui-20261203.md): lệnh thật/outbox8/57, current ACL/dedup/rollback; creationv1 AVAILABLE cảB15; core không handler tiền; app/push thật còn đợt sau |
| NT10 | B17 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B17 map](evidence/B17-acceptance-map-20261203.md): Bốn typed NT10, immutable recipients+current ACL, positive inbox/dispatch và rollback outbox; không auto-receive/consume. Chưa push thiết bị. |

## Cổng nghiệm thu theo đợt và giới hạn lịch sử

| Cổng | Phần đánh giá | Số phần áp dụng | Điều kiện chuyển tiếp |
|---|---|---|---|
| G-KHO / B12 | CRM/API: 67 AC (trừ AC17/AC69), NT01–NT03, NT06–NT08 | 73 | Mốc lịch sử: đạt cùng kiểm tra trình duyệt/restore rồi chuyển CRM tiền |
| G-CRM / B19 | Toàn bộ phần CRM/API ở bảng trên, gồm 64 CN, NT09–NT10 | 139 | Mốc lịch sử: đạt cùng hợp đồng/API bàn giao và restore rồi mới tạo app tại B20 |
| G-APP / B25 | Tổng của 149 mã | 149 mã | Baseline lịch sử; khi nghiệm thu hiện hành áp dụng overlay, giữ kiểm thiết bị thật/bản ký/push và tích hợp của phần còn áp dụng |

G-KHO/G-CRM chỉ đọc cột CRM/API trong phạm vi tại thời điểm nghiệm thu, không đòi các cột Flutter hoặc Tổng phải DAT. G-APP đọc cột Tổng của phần còn áp dụng khi đối chiếu overlay. Số 139 là số phần kiểm tra CRM/API lịch sử, không phải tuyên bố đã nghiệm thu toàn bộ 139 mã đa nền tảng hoặc mẫu số active hiện nay. Kết quả G-KHO/G-CRM cũ không cấp quyền web POS, không chứng minh giao diện CRM viết lại đã nghiệm thu và không hoàn tất Flutter. Phần thay đổi hiện nay phải bổ sung bằng chứng Office read/Office management/Field API và retirement đúng phạm vi; G-APP vẫn cần Flutter device của phần còn áp dụng. Không yêu cầu pilot điều chuyển/trả nguồn/bù/TRANSIT hoặc Admin duyệt trả thường lệ; phải kiểm nhân viên tại sạp xác nhận F/C có căn cứ theo chính sách hiện có. Không đổi 149 dòng hay các tổng B/RW lịch sử.
