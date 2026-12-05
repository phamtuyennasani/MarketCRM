# Trả hàng: ưu tiên cấn nợ, phần dư hoàn tiền mặt

**KH đã chốt ngày 04/12/2026:** khi khách trả hàng, giá trị hàng trả **ưu tiên cấn nợ; phần dư trả lại bằng tiền mặt**. Hệ thống lưu đầy đủ lịch sử để CRM quản lý. Quyết định này thay trạng thái CHO_KH_CHOT và mọi cách chia tiền theo phần đã trả/chưa trả của đơn hoặc F/C nhập thủ công trước đây. Backend đã triển khai preview/ghi sổ `DEBT_FIRST`, lịch sử nợ–trả–phải hoàn và contract API. Vue/Flutter chưa xây dựng; nghiệm thu backend hiện hành theo checklist ALIGN và bằng chứng đúng revision, không suy thiết bị thật đã đạt.

## Quy tắc tài chính hiện hành

Với một lần trả toàn bộ hoặc một phần các dòng/số kg của đơn gốc:

- **R**: giá trị hàng thực trả, tính tại Laravel từ đúng dòng/lượng và giá trị giao dịch gốc; không lấy toàn bộ đơn khi chỉ trả một sản phẩm. Kiểm tổng lượng/giá trị đã trả trước đó để không trả vượt.
- **D**: số dư nợ hiện tại hợp lệ của **đúng khách tại sạp bán gốc**, đọc và khóa/kiểm phiên bản tại lúc ghi sổ. Là nợ cộng dồn tại sạp, có thể từ các lần mua khác; không là số nợ riêng của đơn và không cấn sang sạp khác.
- **C = min(R, D)**: số tiền cấn nợ.
- **F = R − C**: số tiền phải hoàn bằng tiền mặt.
- **Nợ sau = D − C**, luôn không âm; **R = C + F**. Khách không có công nợ hợp lệ tại sạp, gồm khách lẻ, có D = 0 và hoàn tiền mặt toàn bộ R.

Không cho người thao tác tự đổi C/F để hoàn tiền trước khi còn nợ, không giới hạn C bằng phần nợ lúc mua của chính đơn, không chia theo tỷ lệ tiền đã thu và không phân bổ các lần thu nợ cộng dồn ngược về từng đơn. Đơn gốc/snapshot thanh toán giữ nguyên; ghi chứng từ trả và phát sinh giảm nợ có liên kết riêng.

D phải là số dư đã xác minh, không coi dữ liệu thiếu/chưa khởi tạo là 0. Nếu tài khoản hoặc phiên bản đã đổi do bán/thu nợ/trả đồng thời thì phải đọc lại, tính lại preview và xác nhận kết quả hiện tại; không dùng số nợ cache của Flutter hoặc cho âm nợ. Sau khi đã ghi sổ, giữ cố định D trước/C/F/D sau của lần trả; lần thu nợ về sau không viết lại cách chia của chứng từ cũ.

## Ví dụ trả một phần

Đơn gốc: **Su su 200.000đ + cà chua 300.000đ = 500.000đ**. Khách chỉ trả Su su hợp lệ, nên R = 200.000đ; phần cà chua và đơn gốc được giữ để truy vết.

| Nợ hiện tại tại sạp D | Cấn nợ C | Phải hoàn tiền mặt F | Nợ sau |
|---:|---:|---:|---:|
| 300.000đ | 200.000đ | 0đ | 100.000đ |
| 150.000đ | 150.000đ | 50.000đ | 0đ |
| 0đ | 0đ | 200.000đ | 0đ |
| 200.000đ | 200.000đ | 0đ | 0đ |

Dù đơn này từng thanh toán đủ, nếu khách vẫn nợ từ các lần mua khác tại cùng sạp thì vẫn cấn nợ trước theo D hiện tại. Nợ ở sạp khác không được dùng để cấn.

## Thực hiện tại sạp và ranh giới CRM

Giữ yêu cầu người dùng đã nêu trước khi chờ KH: khách trả tại sạp, **không đợi Admin duyệt thường lệ**. Nhân viên có quyền thực hiện qua Flutter tại sạp bán gốc; Laravel kiểm actor/quyền/sạp/đơn/dòng/lượng, tính preview C/F và ghi sổ. CRM Vue dùng để quản lý, theo dõi và đối soát, không là POS hoặc nơi chi tiền mặt hộ sạp. Quyền sửa sai quản lý là luồng riêng có căn cứ, không tự cho phép sửa C/F đã ghi.

Contract backend hiện hành; Vue/Flutter cần tích hợp và nghiệm thu theo trình tự:

1. Chọn đơn gốc và đúng sản phẩm/kg nhận trả, lý do và tình trạng hàng; đọc lịch sử đã trả. Cách đưa hàng vào lô/tình trạng kho và chứng từ phải được đặc tả từ source, không mặc định mọi hàng nhận lại đều bán được.
2. Laravel trả preview R, D trước, C, F, D sau, nguồn/phiên bản; Flutter hiển thị rõ **cấn nợ** và **tiền mặt phải trả**, không cho nhập tay cách chia.
3. Xác nhận có mạng; kiểm lại nguồn/lượng/nợ/phiên bản/quyền, khóa và idempotency. Chứng từ trả, phần kho/doanh thu theo nguồn, bút ghi giảm nợ C và khoản phải hoàn F được ghi nhất quán, có liên kết và audit. Không tăng nợ âm, tạo tiền trả trước hay ghi tiền mặt cho C. C = 0 không tạo bút giảm nợ 0; F = 0 không sinh phiếu chi.
4. **Phải hoàn khác đã hoàn:** chỉ lúc xác nhận thực giao tiền mới ghi phiếu chi/sự kiện quỹ và cộng số đã hoàn. Thiếu quỹ, mất phản hồi hoặc chưa giao tiền phải giữ phần còn phải hoàn/trạng thái chưa rõ phù hợp, không ghi đã chi hoặc bắt Admin duyệt lại phép chia thường lệ. Chi lặp hoặc retry không được trả tiền hai lần.
5. CRM đọc được kết quả và chuỗi lịch sử từ đơn/phiếu trả/sổ nợ/phiếu chi. Sau khi ghi sổ không sửa/xóa đè; sai sót cần chứng từ sửa/đảo có lý do, quyền, liên kết và đối chiếu khoản tiền thực giao. Giữ contract trạng thái/ngoại lệ ở hai OpenAPI và kiểm ca thử đúng revision; không coi việc đồng bộ plan là nghiệm thu giao diện.

## Lịch sử bắt buộc để CRM quản lý

| Nhóm | Dữ liệu cần lưu và hiển thị |
|---|---|
| Nguồn trả | Mã phiếu trả, đơn/dòng gốc, khách, sạp bán, sản phẩm/kg từng dòng, lượng/giá trị trả lũy kế, R và lý do/tình trạng hàng |
| Cấn nợ | D trước, C, D sau; bút sổ nợ và tài khoản khách/sạp, mốc/phiên bản dùng tính, liên kết phiếu trả. Loại phát sinh rõ **cấn nợ do trả hàng**, khác **thu nợ bằng tiền** |
| Hoàn tiền mặt | F phải hoàn, từng lần thực chi, đã hoàn, còn phải hoàn; mã phiếu chi, quỹ/ca, người giao/người nhận và ngày giờ xác nhận. Không ghi đã chi chỉ vì đã ghi phiếu trả |
| Audit | Người/thiết bị/kênh thao tác theo quyền, ngày giờ/kỳ ghi sổ của mỗi sự kiện, ghi chú/căn cứ, request/result và lịch sử sửa/đảo liên kết; chứng từ gốc bất biến |
| Đối chiếu | R = C + F; F = đã chi + còn phải hoàn sau các sửa hợp lệ. Mỗi bút nợ/tiền/kho gắn một nguồn, gửi lặp không tạo thêm phát sinh |

CRM cần danh sách và chi tiết trả/hoàn, lọc khách/sạp/thời gian/trạng thái, liên kết đơn gốc và mở được lịch sử cấn nợ/thực chi. Hồ sơ khách/sổ nợ thể hiện từng phát sinh và dư trước/sau; báo cáo tách **giá trị hàng trả**, **cấn nợ**, **tiền hoàn thực chi**, **còn phải hoàn**. Cấn nợ không là phiếu thu tiền, tiền hoàn không giảm nợ lần hai, giá trị trả không bị trừ doanh thu hai lần vì có cả cấn nợ và hoàn tiền. Phạm vi hiển thị/export/private attachment theo quyền Laravel.

## Chuyển tiếp và bằng chứng

Bảo toàn schema/chứng từ/ledger/nghĩa vụ hoàn/phiếu chi cũ. Không tự áp công thức mới ngược vào hồ sơ đã ghi, tự duyệt/chi hồ sơ pending hoặc xóa số dư lịch sử. Phải audit dữ liệu, phân loại hồ sơ đã chốt/còn chờ và có phương án chuyển tiếp rõ trước rollout; lịch sử theo chính sách cũ cần chỉ rõ căn cứ, không gắn nhãn như đã xử lý theo quy tắc mới.

Contract server hiện có và `DebtFirstCustomerReturnTest` phải được đối chiếu/chạy ở revision bàn giao cho D > R, D = R, 0 < D < R, D = 0, trả một phần/lũy kế, đơn đã thanh toán nhưng còn nợ khác tại cùng sạp, nợ khác sạp, phiên bản cũ, tài khoản chưa xác minh, đồng thời thu nợ/trả, retry/unknown và chi tiền thực tế. Không dùng test Admin/F-C thủ công cũ làm bằng chứng đã triển khai cấn nợ trước.

Giữ B210/278, RW13/46, Flutter0/68, 149 dòng nghiệm thu và 18 mã rủi ro như baseline lịch sử; theo dõi nghiệm thu quy tắc mới bằng checklist ALIGN riêng; không đổi tick baseline từ sửa tài liệu. [Kiến trúc Laravel–Vue–Flutter](architecture-laravel-vue-flutter.md) giữ nguyên. Không mở lại điều chuyển giữa sạp hoặc trả NCC. [Tiến độ](implementation-progress.md); [nghiệm thu](acceptance.md).
