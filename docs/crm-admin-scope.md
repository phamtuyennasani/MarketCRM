# Phạm vi nghiệp vụ Admin CRM

Cập nhật theo yêu cầu người dùng ngày 04/12/2026, sau đợt rà soát tại commit `e57ba77`. Người dùng xác nhận **Admin được nhập kho trực tiếp trên CRM**. Tài liệu này và [ma trận kênh](crm-office-workflow.md) thay các điều khoản cũ cấm toàn bộ nhận hàng trên web. Backend đã có action/API cho nhập trực tiếp, giá theo lô, điều chỉnh tồn độc lập và nhân viên một sạp. Tài liệu mô tả hợp đồng hiện hành; giao diện Vue chưa xây dựng, kết quả kiểm chứng theo checklist ALIGN trong plan kỹ thuật.

**Quyết định tiếp theo của khách hàng:** [sạp độc lập, không điều chuyển hàng](crm-independent-sites.md). Danh mục sản phẩm/NCC có thể dùng chung; mỗi sạp nhập, giữ tồn và bán hàng của mình. Bỏ trả nguồn/bù hai đầu/TRANSIT và mọi ngoại lệ điều chuyển của Admin; các lệnh quản lý khác bên dưới vẫn giữ.

**Kiến trúc đích:** Laravel backend/domain/API · Vue.js CRM · Flutter mobile theo [plan hiện hành](architecture-laravel-vue-flutter.md). Livewire/Blade/Flux và test UI cũ là baseline lịch sử đã thu hồi. Backend đã chọn REST JSON `/api/office/v1/*` cho Vue SPA với Sanctum session cookie + CSRF; `/api/v1/*` của mobile giữ PAT/AuthDevice. Vue client, phiên bản/UI kit và deploy frontend chưa triển khai/chốt.

**KH đã chốt trả/hoàn:** [ưu tiên cấn nợ, phần dư hoàn tiền mặt](crm-counter-returns.md). Với R là giá trị hàng trả và D là nợ hiện tại của khách tại sạp bán gốc, Laravel tính C=min(R,D), F=R−C, nợ sau=D−C; không nhập cách chia thủ công hoặc giới hạn theo nợ lúc mua của riêng đơn. Nhân viên có quyền thao tác Flutter tại sạp, không đợi Admin duyệt thường lệ. CRM quản lý lịch sử đơn/dòng trả, nợ trước–cấn–nợ sau, phải hoàn/đã chi/còn lại, người/thời điểm/lý do và chứng từ liên kết. Backend đã có `DEBT_FIRST`, preview/ghi sổ nguyên tử và API lịch sử; Vue và Flutter chưa xây dựng. Hồ sơ cũ giữ `LEGACY_MANUAL_SPLIT`, không tự duyệt/chi hoặc tính lại. Kiểm chứng hiện hành theo checklist ALIGN và bằng chứng đúng revision, tách khỏi nghiệm thu giao diện/thiết bị.

## Các nhóm chức năng

| Nhóm | Nghiệp vụ Admin trên CRM |
|---|---|
| Sạp | Tạo, sửa, xem danh sách/chi tiết, quản lý trạng thái sạp và nhân viên thuộc sạp |
| Sản phẩm và nhà cung cấp | Tạo, sửa, tìm kiếm, quản lý trạng thái, thông tin và lịch sử liên quan; không xóa mất chứng từ đã phát sinh |
| Nhân viên | Tạo tài khoản, sửa thông tin/quyền, khóa/mở; mỗi nhân viên có đúng một sạp đang được phân công |
| Thống kê | Xem toàn hệ thống và lọc sạp/thời gian: sản phẩm, lượng nhập/bán/tồn, đơn hàng/doanh thu và dòng tiền |
| Phiếu nhập hàng | Lập phiếu theo nhà cung cấp và sạp nhận, nhiều dòng sản phẩm; Admin xác nhận nhập kho trực tiếp, sinh lô và tăng tồn |
| Giá theo lô nhập | Nhập/cập nhật giá vốn và giá bán dự kiến cho từng sản phẩm trong lần nhập; xem phiên bản, người sửa, thời gian và lý do |
| Tồn kho | Xem tồn gộp sản phẩm/sạp, chi tiết lô; lập và ghi phiếu điều chỉnh tăng/giảm tồn có ghi chú và lịch sử đầy đủ |
| Khách sỉ | Tạo, sửa, tìm kiếm, quản lý hồ sơ/trạng thái, xem lịch sử mua và các sạp có giao dịch |
| Công nợ | Tiền hàng/đã thanh toán/nợ đầu/phát sinh, lịch sử ghi-trả nợ và cấn nợ do hàng trả: D trước,C,D sau, phiếu trả liên kết; tiền phải hoàn/đã chi/còn lại xem riêng, không trừ nợ hai lần |

Các luồng đối soát/phê duyệt quản lý độc lập giữ theo ma trận. Trả thường lệ cấn nợ trước/dư hoàn tiền mặt qua Flutter tại sạp, không đợi Admin duyệt; CRM quản lý/đối soát lịch sử. Điều chuyển/trả nguồn/bù hai đầu đã bỏ. CRM không có bán/giỏ hàng/thu khách/chi hoàn hộ sạp hoặc mở/chốt ca; nhập/điều chỉnh tồn Admin ghi tại sạp chứng từ.

Số **4 sạp** trong plan và fixture cũ là phạm vi ban đầu, không phải giới hạn cố định. Sạp Admin tạo mới phải xuất hiện đúng quyền trong phân công, bộ lọc, thống kê và quản lý kỳ; chỉ tác nghiệp sau khi hoàn tất điều kiện khởi tạo/sẵn sàng. Ngừng sạp giữ lịch sử và xử lý chứng từ đang mở, không xóa sạp đã có giao dịch.

## Nhân viên thuộc một sạp

- Tài khoản nhân viên, gồm nhân viên bán hàng và trưởng sạp, chỉ có **một phân công sạp hiện hành**; biểu mẫu dùng một lựa chọn, không dùng multiselect. Sạp là bắt buộc khi tạo/kích hoạt tài khoản nhân viên.
- Admin quản lý/xem các sạp trong quyền toàn hệ thống, không bị ép thành tài khoản nhân viên một sạp. Một người không được dùng thêm role để lách giới hạn phân công khi tác nghiệp với tư cách nhân viên.
- Đổi sạp phải lưu lịch sử sạp cũ/mới, thời điểm, Admin thực hiện và ghi chú. Thu hồi quyền tác nghiệp sạp cũ trong phiên/API/thiết bị; nháp và yêu cầu đang chờ phải được xử lý theo chủ sở hữu/quyền hiện tại. Chứng từ lịch sử giữ nhân viên và sạp tại thời điểm phát sinh.
- Server kiểm lại phân công cho mọi lệnh, kể cả gọi trực tiếp, import, retry hoặc sửa payload. Quyền tra cứu tồn toàn chợ nếu được cấp không mở quyền bán/thu/ghi kho ở sạp khác.
- Trước khi áp dụng cần rà các phân công nhiều sạp đang có và lập phương án chuyển đổi có kiểm soát; không tự chọn một sạp hoặc xóa lịch sử trong đợt sửa plan.

## Phiếu nhập kho và giá

Admin chọn nhà cung cấp, sạp nhận, ngày nhận và các dòng sản phẩm, kg tịnh, giá vốn có thể chưa biết, giá bán dự kiến và ghi chú. Có thể khởi tạo hoặc liên kết kế hoạch nhập bằng các action nghiệp vụ phù hợp; UI Admin phải hoàn thành được việc tạo phiếu và nhập kho, không bị buộc chuyển sang Flutter. Lưu nháp/kế hoạch chưa tăng tồn; **xác nhận nhập kho** mới tạo chứng từ đã ghi sổ, lô và phát sinh tăng kho.

Mỗi sản phẩm trong một lần nhận tạo một lô thuộc sạp nhận; một phiếu có thể chứa nhiều sản phẩm/lô. Cùng NCC giao hai sạp thì mỗi sạp có phiếu/lô riêng, không dùng chung tồn bán. Giá vốn và giá bán dự kiến gắn đúng dòng/lô, không dùng một giá chung cả phiếu hoặc ghi đè giá mặc định sản phẩm. Giá vốn trống khác 0; giữ bổ sung giá và báo cáo thiếu giá. Giá vốn có phiên bản định giá; giá bán dự kiến chỉ gợi ý cho giao dịch tiếp theo, không thay giá bán/doanh thu đơn đã ghi.

Ghi sổ nguyên tử chứng từ → lô → stock event/movement → balance → audit/result. Double click, retry hoặc mất phản hồi phải trả đúng phiếu cũ, không nhân đôi tồn. Nếu cùng một đợt nhận được xử lý từ CRM và Flutter, phải dùng định danh lần nhận/chứng từ nguồn, giới hạn còn nhận và cơ chế chống trùng nghiệp vụ; không chỉ dựa vào request key riêng của từng thiết bị. Flutter đọc được kết quả Admin đã ghi, không xác nhận lần hai cho cùng lần nhập; lần nhận bổ sung có chứng từ riêng.

Tài khoản nhân viên không được dùng form/URL/action nhập kho Admin, kể cả snapshot cũ. API Flutter giữ quyền nhận NCC theo sạp được phân công. Ngoại lệ Admin không mở xuất bán hoặc thu tiền trên web; điều chuyển đã bỏ ở mọi kênh.

Không buộc Admin mở/chốt ca POS để nhập kho. `PostAdminDirectReceipt` ghi với kênh `OFFICE`, không gắn ca POS; kiểm sạp sẵn sàng và chặn COUNTING. Hợp đồng mốc quản lý/schema cần được giữ khi bảo trì và kiểm hồi quy. Nếu trạng thái không cho ghi phải trả lý do rõ ràng, không tự mở ca, dùng ca giả, sửa kỳ cũ hoặc bỏ khóa để nhập bằng được.

## Điều chỉnh tồn bằng chứng từ quản lý

Danh sách chính vẫn gộp theo `(sạp, sản phẩm)`: lô A 100 kg + lô B 100 kg tại cùng sạp hiển thị **Tồn 200 kg**. Admin mở **Điều chỉnh tồn**, xem số trước, nhập tồn đúng hoặc chênh lệch, ghi lý do/ghi chú bắt buộc, xem lại rồi xác nhận. Nhiều lô phải chỉ rõ phân bổ theo lô và SELLABLE/HOLD, khớp tổng chênh lệch; không đổi FIFO hoặc chuyển tồn giữa sạp. Dữ liệu TRANSIT cũ nếu có chỉ được xử lý theo phương án chuyển tiếp riêng, không làm nguồn tăng tồn Admin.

Phiếu lưu mã, sạp/sản phẩm/lô/trạng thái, số trước, số sau, chênh lệch, người thực hiện, thời điểm ghi sổ, lý do, ghi chú và liên kết căn cứ nếu có. Lịch sử xem được từ tồn, lô và phiếu; chứng từ đã ghi sổ không sửa/xóa đè. Sửa sai bằng phiếu bù/đảo có liên kết, giữ dấu vết ban đầu.

Backend khóa và kiểm lại version/số hiện tại trước khi ghi, không cho tồn âm hoặc ghi lặp; sai số do giao dịch vừa phát sinh phải yêu cầu xem lại. Ghi ledger/balance cùng transaction, không `UPDATE qty` rời chứng từ. Điều chỉnh có dòng riêng trong báo cáo, không phải đơn bán/phiếu NCC/doanh thu/dòng tiền. Không tạo lô nhập giả, đổi sạp lô hoặc dùng phiếu giảm A/tăng B để thay điều chuyển đã bỏ.

Đây là luồng Admin riêng, không buộc nhân viên bắt đầu kiểm kê hoặc chốt ca mới thực hiện được. `PostAdminStockAdjustment` dùng nguồn `ADMIN_STOCK_ADJUSTMENT`, không gắn biên bản kiểm kê/ca POS; tăng tồn phải có `source_basis`, sạp phải sẵn sàng và không COUNTING. Giữ kiểm nguồn, version và ledger riêng; không tái sử dụng writer kiểm kê để bỏ guard. Kiểm hồi quy theo contract ở revision bàn giao.

## Thống kê, khách sỉ và công nợ

Dashboard/báo cáo mặc định toàn hệ thống trong quyền, lọc sạp và kỳ/thời gian ngay trên trang. Thống kê sản phẩm, đơn hàng và dòng tiền là ba nhóm rõ ràng; đơn nhiều lô không nhân số đơn. Doanh thu/tiền hàng khác tiền thực thu; nhập kho hoặc điều chỉnh tồn không tự phát sinh tiền trả nhà cung cấp, chi phí tiền mặt hay dòng tiền khác chưa có chứng từ.

Hồ sơ khách sỉ có tổng và chi tiết từng sạp: tiền hàng mua trong kỳ, hàng trả/điều chỉnh riêng, tiền trả khi mua, tiền trả nợ, nợ đầu, nợ phát sinh và nợ còn lại. Sổ công nợ sắp theo thời gian, có loại ghi nợ/trả nợ/điều chỉnh, số tăng/giảm, số dư trước/sau, sạp, người thực hiện, thời gian, ghi chú và chứng từ nguồn.

**Sổ nợ:** nợ đầu + phát sinh tăng − phát sinh giảm hợp lệ = nợ còn lại, đối chiếu chứng từ/ledger. Trả hàng dùng nợ hiện tại D của khách tại sạp bán gốc để tự tính C=min(R,D), nợ sau=D−C; F=R−C là tiền phải hoàn, chỉ thực chi mới ghi giảm quỹ. Lưu D trước/C/D sau và từng phiếu trả/chi; cấn nợ không là thu tiền. Không tự bù giữa sạp, nhập C/F thủ công, cap C theo nợ lúc mua của riêng đơn, gán thu nợ cộng dồn ngược vào đơn hoặc tính lại cách chia đã ghi từ số dư hôm nay. Không coi tài khoản thiếu/chưa xác minh là D=0.

## Đối chiếu và thứ tự triển khai

Phạm vi Admin và **cấn nợ trước, dư hoàn tiền mặt/lịch sử trả** đã được xác nhận. Contract backend hiện có ở [API handoff](api-handoff.md) và hai OpenAPI; kiểm đối chiếu trước khi nối Vue. Giữ B210/278, RW13/46, Flutter0/68 và 149 mã lịch sử; checklist ALIGN riêng theo dõi đợt bảo trì, không tăng tick từ sửa plan. Các nhóm cần đối chiếu:

1. Đối chiếu từng nhóm Admin với source, route, quyền, schema và kiểm thử hiện có; lập danh sách đáp ứng/cần sửa/cần thêm, cập nhật inventory UI.
   Loại các màn/lệnh điều chuyển khỏi scope mới, audit dữ liệu lịch sử và chốt cách từ chối lệnh ghi cũ ở mọi kênh; không tự xóa hoặc tự đóng chứng từ còn tồn đọng.
2. Kiểm `StaffSitePolicy`, lịch sử đổi sạp và thu hồi phiên; audit dữ liệu hiện có trước chuyển tiếp, không tự sửa phân công cũ.
3. Kiểm nhập kho Admin/giá theo dòng-lô và `delivery_ref`; giữ từ chối nhân viên ngoài quyền, route legacy đã thu hồi và chống nhận trùng CRM–Flutter.
4. Kiểm chứng từ điều chỉnh tồn Admin độc lập với kiểm kê/chốt ca, ledger, lịch sử và tranh chấp/retry.
5. Kiểm contract cấn nợ trước và audit: nhân viên Flutter tại sạp gốc, không đợi Admin duyệt thường lệ; server tính theo D hiện tại/khóa/version, giữ nợ không âm và chống trả/chi lặp. CRM có danh sách/chi tiết/lọc trả, sổ nợ trước–cấn–sau, phiếu chi/còn phải hoàn. Audit hồ sơ cũ riêng, không tự duyệt/chi hoặc hồi tố số chia.
6. Đối chiếu API thống kê, khách sỉ và công nợ theo chỉ số/công thức trên; thiết kế/nối giao diện Vue và nghiệm thu từng luồng Admin ở đợt frontend riêng.

## Các trường hợp phải nghiệm thu bổ sung

- Tạo/sửa/khóa sạp, sản phẩm, nhà cung cấp và khách sỉ giữ nguyên lịch sử chứng từ. Tạo sạp ngoài bốn sạp ban đầu vẫn xuất hiện đúng quyền ở phân công/bộ lọc/báo cáo, không tác nghiệp khi chưa sẵn sàng.
- Tạo nhân viên bắt buộc đúng một sạp; từ chối không có/hơn một sạp và lách bằng API/payload. Chuyển sạp thu hồi quyền cũ, chứng từ cũ giữ đúng sạp.
- Admin xác nhận phiếu nhập nhiều sản phẩm trên CRM tạo đúng lô/tồn; nhân viên không dùng form Admin; retry và nhận đồng thời CRM–Flutter không nhân đôi lần nhận.
- Hai lô cùng sản phẩm có giá vốn/giá bán dự kiến riêng; sửa giá có lịch sử, không đổi đơn đã chốt; thiếu giá được biểu thị đúng.
- Admin đổi tồn 200 thành 180 bằng phiếu −20, xem được số trước/sau, người/thời gian/lý do/ghi chú và phân bổ lô; thiếu ghi chú, âm tồn, version cũ hoặc thiếu quyền bị từ chối. Tăng tồn có căn cứ và nguồn hợp lệ; gửi lặp không tăng/giảm hai lần.
- Báo cáo tổng khớp chi tiết/CSV/ledger, gồm điều chỉnh tồn; không coi nhập kho/điều chỉnh tồn là dòng tiền hoặc doanh thu.
- Khách có nợ đầu 1.000.000đ, mua thêm 400.000đ trả ngay 250.000đ, trả nợ tiếp 300.000đ: tiền hàng mới 400.000đ, nợ mới 150.000đ, nợ còn 850.000đ; hồ sơ/sổ hiển thị được từng bước và sạp phát sinh.
- Bán/thu khách/chi hoàn/mở-chốt ca trên CRM vẫn bị chặn; các API Flutter hợp lệ vẫn hoạt động theo quyền một sạp và dữ liệu hiện hành.
- Sạp A hết hàng không được bán bằng tồn B; nhập/điều chỉnh A không thay tồn B. Các lệnh điều chuyển/trả nguồn/bù/close/apply cũ bị từ chối trên cả CRM và Flutter/API; dữ liệu cũ vẫn được bảo toàn và đối chiếu.

- Trả riêng Su su 200.000đ trong đơn có cà chua: D=300.000đ → cấn200.000đ, hoàn0, còn nợ100.000đ; D=150.000đ → cấn150.000đ, hoàn50.000đ; D=0 → hoàn200.000đ. Giữ đúng dòng/lượng và đơn gốc. CRM xem đủ nguồn/nợ trước-sau/thực chi/actor/thời điểm/lý do; thiếu quỹ/unknown không ghi đã hoàn. Kiểm thêm trả lũy kế, nợ đơn khác cùng sạp, không cấn chéo sạp và retry/concurrency.
