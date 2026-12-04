# Plan rủi ro CRM và Flutter

> **Hồ sơ lịch sử v1.3 — 02/12/2026.** Các mục 1–8 giữ nguyên nội dung rà soát các mâu thuẫn, điểm chưa hợp lý và rủi ro triển khai của `PLAN_CRM_FLUTTER.md` phiên bản 1.3.
>
> Mục đích tại thời điểm đó là tạo danh sách rủi ro để xử lý trước khi viết migration, API, giao diện CRM và ứng dụng Flutter. Trạng thái R-001–R-018 và các điều kiện “trước migration” bên dưới là ghi nhận lịch sử, không phải kết luận rằng những hạng mục đã triển khai hiện vẫn thiếu hoặc phải quay lại bước đầu.

**Áp dụng hiện tại từ 04/12/2026:** CRM phục vụ văn phòng theo [ma trận phân luồng](docs/crm-office-workflow.md), gồm quyền nhập kho/điều chỉnh tồn Admin được bổ sung bên dưới. Dùng [mục 9](#9-rà-soát-hiện-hành-ranh-giới-kênh-từ-04122026) cho rủi ro và điều kiện nghiệm thu hiện hành; phần lịch sử không quyết định quyền mới hoặc mở bán/thu khách/kiểm kê/mở-chốt ca trên CRM.

**Yêu cầu mới nhất — trả tại sạp không chờ Admin:** theo [quyết định trả hàng](docs/crm-counter-returns.md), nhân viên có quyền tại sạp bán gốc nhận từng sản phẩm/kg, xác nhận tài chính và thực hiện hoàn/giảm nợ qua Flutter/API, không qua cổng Admin duyệt thường lệ. CRM tra cứu/audit và sửa sai quản lý theo quyền. Giữ chính sách xác nhận F/C có căn cứ, chỉ đổi actor sang nhân viên được phân quyền: đã trả đủ → hoàn tiền, chưa trả → giảm nợ; trả một phần/thu nợ về sau vẫn xác nhận theo nguồn và hạn mức. Không tự áp debt-first, chia tỷ lệ sản phẩm, thay công nợ cộng dồn hoặc autoallocate. Chưa có nghiệm thu runtime cho thay đổi này.

**Sạp độc lập tiếp tục áp dụng:** [phạm vi hiện hành](docs/crm-independent-sites.md) bỏ toàn bộ điều chuyển hàng giữa sạp trên CRM/Admin, API và Flutter, gồm trả/đóng dư và bù/APPLY. Mỗi sạp nhập/tồn/bán riêng; catalogue sản phẩm/NCC chung và thống kê nhiều sạp của Admin vẫn được phép. Admin tiếp tục nhập kho trực tiếp và điều chỉnh tồn có lịch sử/ghi chú theo [phạm vi Admin](docs/crm-admin-scope.md); một nhân viên thuộc một sạp hiện hành. Quyền nhập/điều chỉnh không dùng để giả lập chuyển hàng. Đây là quyết định phạm vi, chưa xác nhận đã chặn runtime hoặc đã khảo sát dữ liệu điều chuyển trong database.

**Giới hạn hồ sơ lịch sử:** R-003 và R-010 trong mục 1–8 vẫn giữ nguyên tình huống/trạng thái của v1.3. Các điều kiện triển khai hoặc pilot điều chuyển/trả nguồn/bù/TRANSIT của hồ sơ đó không còn là điều kiện chuyển tiếp hiện hành. Dùng overlay tại [bảng nghiệm thu](docs/acceptance.md#overlay-phạm-vi-ngừng-điều-chuyển-hàng-giữa-sạp) và mục 9 bên dưới; không xóa mã, nâng DAT hay thay các tổng lịch sử.

R-004, R-009 và R-016 cũng giữ nguyên lịch sử; các câu yêu cầu Admin duyệt trả thường lệ không còn quy định kênh cho giao dịch mới. Rủi ro căn cứ thanh toán, công nợ cộng dồn, giới hạn và state machine vẫn cần kiểm theo actor tại sạp, giữ xác nhận F/C có căn cứ. Nếu sau này đổi sang chính sách tự động thì cần quyết định/ca nghiệm thu riêng; không coi đề xuất đó là blocker của phạm vi hiện tại hoặc tự đánh dấu đã xử lý.

Hồ sơ sửa sai quản lý sau giao dịch và hoàn tiền thừa do sửa phiếu thu vẫn là nghiệp vụ riêng theo quyền, không tự bỏ phê duyệt của chúng. Không tự duyệt/chi/giảm nợ cho hồ sơ legacy PENDING_REVIEW/APPROVED_PENDING_PAYOUT khi đổi luồng trả thường lệ.

[Plan nghiệp vụ mục 25](PLAN_CRM_FLUTTER.md#25-đối-chiếu-rủi-ro-và-bằng-chứng-nghiệm-thu) đối chiếu R-001–R-018 với quyết định và kịch bản; [bảng nghiệm thu](docs/acceptance.md), [checklist kỹ thuật](PLAN_KY_THUAT_CRM_FLUTTER.md) và [tiến độ](docs/implementation-progress.md) ghi bằng chứng triển khai theo mốc. Không tự đổi trạng thái lịch sử thành “đã đóng” chỉ từ quyết định thiết kế. Đợt rà soát tài liệu này không chạy phần mềm và không xác nhận kết quả runtime mới.

## 1. Tóm tắt điều hành

Plan gốc có nền tảng nghiệp vụ tốt ở các phần FIFO, sổ kho bất biến, chống ghi trùng, điều chuyển giữ mã lô, kỳ ca dùng chung và phân biệt doanh thu với tiền thực thu. Tuy vậy, một số điểm nếu đem triển khai ngay có thể dẫn đến sai phạm vi, số dư không đối chiếu được hoặc phải sửa lại mô hình dữ liệu giữa chừng.

Các rủi ro ưu tiên cao nhất là: phạm vi chốt ca và quỹ giữa phần 1 và phần 2 chưa tách rõ; giá vốn có thể thay đổi sau khi chốt nhưng chưa xác định snapshot; nghiệp vụ trả điều chuyển chưa có chứng từ và API hoàn chỉnh; công nợ cộng dồn khiến xử lý hàng trả phụ thuộc phán đoán của admin; nguồn chuẩn của sổ tiền mặt chưa được xác định; và trạng thái thanh toán của đơn chưa được mô hình hóa đầy đủ.

Không nên bắt đầu lập trình toàn bộ trước khi các rủi ro P0 được quyết định và chuyển thành ràng buộc dữ liệu, trạng thái chứng từ, API contract và kịch bản nghiệm thu.

## 2. Thang mức độ

| Mức | Ý nghĩa | Cách xử lý |
|---|---|---|
| P0 - Chặn triển khai | Có thể làm sai tồn, tiền, công nợ hoặc khiến hai phần của hệ thống hiểu khác nhau | Phải quyết định trước migration/API đầu tiên |
| P1 - Cao | Có thể gây sai báo cáo, khó đối soát hoặc phải sửa mô hình khi vận hành | Phải có thiết kế và test trước pilot |
| P2 - Trung bình | Có thể gây lỗi vận hành, trải nghiệm hoặc tăng chi phí bảo trì | Hoàn tất trước khi mở rộng 4 điểm |
| P3 - Thấp | Cải tiến hoặc tài liệu hóa, chưa chặn MVP | Đưa vào backlog có thời hạn |

## 3. Danh sách rủi ro tổng hợp

| ID | Rủi ro | Mức | Nhóm | Trạng thái |
|---|---|---:|---|---|
| R-001 | Phần 1 yêu cầu chốt quỹ dù phần 2 mới có quỹ | P0 | Phạm vi/ca | Chưa xử lý |
| R-002 | Biên bản chốt ca và giá vốn cập nhật sau chốt chưa có quy tắc snapshot | P0 | Báo cáo/giá vốn | Chưa xử lý |
| R-003 | Trả điều chuyển có trong công thức nhưng thiếu chứng từ và API | P0 | Điều chuyển | Chưa xử lý |
| R-004 | Công nợ cộng dồn không tự xác định được phần tiền của đơn trả hàng | P0 | Công nợ/trả hàng | Chưa xử lý |
| R-005 | Nguồn chuẩn của sổ tiền mặt và cách chống đếm hai lần chưa đủ rõ | P0 | Thanh toán/quỹ | Chưa xử lý |
| R-006 | Trạng thái thanh toán của đơn chưa được mô hình hóa riêng | P1 | Dữ liệu/API | Chưa xử lý |
| R-007 | Thiếu ràng buộc điều kiện giữa loại phiếu và dữ liệu liên quan | P1 | Dữ liệu | Chưa xử lý |
| R-008 | Kỳ ca và ca chưa có đầy đủ quy tắc chống chồng lấn/trùng | P1 | Ca/báo cáo | Chưa xử lý |
| R-009 | Các trường tài chính trả hàng có thể lệch nhau | P1 | Trả hàng | Chưa xử lý |
| R-010 | Đối soát điều chuyển phức tạp và khó thao tác thực tế | P1 | Điều chuyển/vận hành | Chưa xử lý |
| R-011 | Tồn đầu kỳ chưa rõ phạm vi khóa theo từng điểm | P1 | Dữ liệu chuyển đổi | Chưa xử lý |
| R-012 | Hạn bổ sung giá chưa quy định rõ ngày lịch và múi giờ | P1 | Giá vốn/thời gian | Chưa xử lý |
| R-013 | Offline lưu dữ liệu khách trên thiết bị nhưng thiếu chính sách bảo vệ | P1 | Bảo mật/mobile | Chưa xử lý |
| R-014 | Ước lượng phần 1 quá lạc quan so với phạm vi | P1 | Tiến độ | Chưa xử lý |
| R-015 | Phần 1 và phần 2 trộn lẫn trong cùng đặc tả | P2 | Tài liệu/phạm vi | Cần tách tài liệu |
| R-016 | Thiếu trạng thái và ràng buộc chi tiết cho chứng từ thanh toán | P2 | Thanh toán | Chưa xử lý |
| R-017 | Thiếu quy tắc kỳ ca khi điểm mở muộn, đóng muộn hoặc bỏ ca | P2 | Vận hành/báo cáo | Chưa xử lý |
| R-018 | Kiểm thử giá nhập sau 2 ngày và các phiên bản định giá chưa có cách mô phỏng | P2 | Kiểm thử | Chưa xử lý |

## 4. Chi tiết rủi ro

### R-001 — Phạm vi chốt ca và quỹ bị trộn giữa phần 1 và phần 2

**Tham chiếu:** mục 1, mục 10 và mục 24.11 của plan gốc.

**Mô tả:** Phần 1 chưa bao gồm thu tiền và quỹ, nhưng mục 10 lại nói MVP chặn mở ca mới khi ca cũ chưa hoàn tất chốt kho và quỹ. Mục 24.11 sau đó mới mô tả phiên quỹ và bàn giao tiền.

**Tác động:** Backend không biết `close shift` của phần 1 cần kiểm tra những gì. Nếu triển khai theo cách hiểu phần 2, phần 1 sẽ bị phụ thuộc vào bảng quỹ chưa tồn tại. Nếu triển khai theo cách hiểu phần 1, khi bật phần 2 có thể phải thay đổi state machine của ca.

**Dấu hiệu phát hiện:** Không xác định được điều kiện tối thiểu để `POST /shifts/{id}/close` thành công trong từng phiên bản.

**Mức:** P0.

**Điều kiện đóng rủi ro:** Đặc tả riêng state machine chốt ca phần 1 và phần 2; có test cho cả hai chế độ.

### R-002 — Giá vốn thay đổi sau chốt nhưng snapshot báo cáo chưa rõ

**Tham chiếu:** mục 6, mục 10, mục 11 và mục 24.6.

**Mô tả:** Giá nhập có thể được bổ sung hoặc sửa sau khi ca đã khóa. Plan đồng thời nói biên bản chốt ca không thay đổi và báo cáo giá vốn lịch sử dùng giá chốt mới nhất.

**Tác động:** Cùng một ca có thể có hai lãi gộp khác nhau mà không biết đâu là số tại thời điểm chốt, đâu là số tính lại. Người vận hành có thể coi báo cáo sau đối soát là số đã được chốt.

**Dấu hiệu phát hiện:** Không có khái niệm rõ ràng về `cost_as_of`, `cost_snapshot_version` hoặc chế độ báo cáo giá vốn tại thời điểm khóa ca.

**Mức:** P0.

**Điều kiện đóng rủi ro:** Quy định biên bản đóng ca có hoặc không chứa giá vốn; nếu có thì lưu phiên bản giá; nếu không thì tất cả màn hình phải gắn nhãn “tính lại sau đối soát”.

### R-003 — Trả điều chuyển chưa có chứng từ hoàn chỉnh

**Tham chiếu:** mục 8, mục 9, mục 15 và mục 16.

**Mô tả:** Plan có sự kiện trả điều chuyển và công thức giảm hàng đang chuyển bằng lượng trả về nguồn, nhưng chưa có bảng, trạng thái và endpoint riêng cho nghiệp vụ này. `transfer_resolutions` mới được mô tả chung.

**Tác động:** Không thể bảo đảm hàng TRANSIT giảm đúng một lần, nguồn chỉ tăng sau khi xác nhận nhận lại, và hai điểm cùng tham chiếu cùng một lần trả.

**Mức:** P0.

**Điều kiện đóng rủi ro:** Chọn mô hình chứng từ trả điều chuyển riêng hoặc mở rộng `transfer_resolutions` với loại xử lý, người gửi, người nhận, ca hai đầu, lượng gửi trả, lượng nhận lại và trạng thái idempotent.

### R-004 — Công nợ cộng dồn làm xử lý trả hàng phụ thuộc admin

**Tham chiếu:** mục 24.1, 24.2, 24.3 và 24.12.

**Mô tả:** Khoản thu nợ không được phân bổ về đơn cũ. Khi khách trả một đơn, admin phải tự xác nhận phần đã thanh toán để hoàn tiền và phần chưa thanh toán để giảm nợ.

**Tác động:** Hệ thống không thể tự kiểm chứng phần giảm nợ có thuộc đúng đơn hay không. Hai người có thể đưa ra kết quả khác nhau cho cùng một lịch sử thu nợ.

**Mức:** P0.

**Điều kiện đóng rủi ro:** Bắt buộc căn cứ, ghi chú và người duyệt; có giới hạn theo số nợ ghi nhận tại lần mua; có báo cáo các quyết định thủ công; không cho tự động hoàn tất khi thiếu bằng chứng.

### R-005 — Nguy cơ đếm tiền hai lần giữa phiếu thu và sổ quỹ

**Tham chiếu:** mục 24.5, 24.6, 24.8 và 24.11.

**Mô tả:** Plan có `payment_receipts`, `receipt_components` và `cash_events`, đồng thời yêu cầu báo cáo không cộng trùng. Nhưng chưa xác định rõ bảng nào là nguồn chuẩn cho từng loại báo cáo.

**Tác động:** Có thể cộng phiếu thu rồi cộng lại `cash_events`, hoặc vừa dùng phiên bản phiếu có hiệu lực vừa cộng chênh lệch sửa sai lần nữa.

**Mức:** P0.

**Điều kiện đóng rủi ro:** Quy định `payment_receipts` là nguồn nghiệp vụ, `cash_events` là sổ tiền mặt; mỗi dòng tiền chỉ sinh một cash event; tài liệu hóa công thức báo cáo và kiểm thử đối chiếu.

### R-006 — Trạng thái thanh toán của đơn chưa tách rõ trong mô hình

**Tham chiếu:** mục 7, mục 15 và mục 24.8.

**Mô tả:** Plan yêu cầu trạng thái đơn và trạng thái thu tiền độc lập, nhưng bảng `sales` chưa có trạng thái thanh toán và chưa có entity settlement có state machine hoàn chỉnh.

**Tác động:** Khó lọc đơn chưa trả, trả một phần, đã trả đủ và khách lẻ; dễ suy luận khác nhau giữa CRM, Flutter và báo cáo.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Thêm `payment_status` hoặc bảng settlement chính thức với các trạng thái và lịch sử chuyển trạng thái.

### R-007 — Thiếu ràng buộc điều kiện giữa loại phiếu và dữ liệu

**Tham chiếu:** mục 15 và mục 24.8.

**Mô tả:** Một số quy tắc mới chỉ nằm trong văn bản: khách sỉ phải có khách hàng; `DEBT_COLLECTION` phải có khách và không có đơn; khách lẻ không được phát sinh nợ; `CHECKOUT` phải gắn đúng đơn.

**Tác động:** Dữ liệu không hợp lệ có thể được tạo qua API dù giao diện không cho phép.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Bổ sung validation máy chủ, constraint cơ sở dữ liệu nếu phù hợp và bộ test lỗi 422/409.

### R-008 — Kỳ ca và ca chưa có đầy đủ ràng buộc chống trùng

**Tham chiếu:** mục 10, mục 15 và mục 24.11.

**Mô tả:** Plan quy định một ca hoạt động hoặc kiểm kê tại một điểm, nhưng chưa nói rõ kỳ ca có được chồng lấn không, một điểm có thể có nhiều ca trong cùng kỳ không, hoặc một ca có được mở lại sau khi đóng hay không.

**Tác động:** Báo cáo theo kỳ có thể đếm trùng hoặc bỏ sót; giao dịch có thể gắn vào ca không còn hợp lệ.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Đặc tả state machine của `business_periods` và `shifts`, unique/exclusion constraint, quy tắc mở lại và quy tắc xử lý điểm bỏ ca.

### R-009 — Các trường tài chính trả hàng có thể lệch nhau

**Tham chiếu:** mục 24.8 và mục 24.12.

**Mô tả:** `return_financial_resolutions` lưu cả phần xác nhận đã trả/chưa trả và phần hoàn tiền/giảm nợ, nhưng chưa có ràng buộc bắt buộc hai cặp này bằng nhau.

**Tác động:** Có thể tạo nghĩa vụ hoàn hoặc giảm nợ khác với quyết định admin đã xác nhận.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Áp dụng ràng buộc `refund_amount = confirmed_paid_amount`, `debt_cancel_amount = confirmed_unpaid_amount` và tổng bằng `return_value`.

### R-010 — Đối soát điều chuyển khó thao tác và khó đào tạo

**Tham chiếu:** mục 8, đặc biệt ví dụ ghi xuất 20 kg nhưng thực tế gửi 21 kg.

**Mô tả:** Quy trình sửa có thể phải hoàn điều chỉnh cũ, xuất bổ sung, nhận bổ sung và phân loại lại chênh lệch.

**Tác động:** Nhân viên dễ thao tác sai thứ tự; người vận hành khó hiểu tại sao có nhiều chứng từ kỹ thuật cho một chênh lệch vật lý.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Tạo một workflow đối soát có hướng dẫn từng bước, trạng thái chờ, quyền xác nhận hai đầu và nhật ký liên kết tự động.

### R-011 — Tồn đầu kỳ chưa rõ khóa theo từng điểm

**Tham chiếu:** mục 4, mục 15 và mục 24.9.

**Mô tả:** Plan nói OPENING phải được ghi trước khi điểm bắt đầu vận hành, nhưng chưa phân biệt khóa khởi tạo toàn hệ thống với khóa khởi tạo từng điểm.

**Tác động:** Một điểm đã vận hành có thể vô tình bị chặn do điểm khác chưa nhập tồn, hoặc ngược lại có thể nhập OPENING lần hai cho cùng điểm.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Dùng khóa theo `site_id`, trạng thái go-live riêng từng điểm và constraint chỉ một chứng từ OPENING hợp lệ cho mỗi nguồn/lô/điểm.

### R-012 — Hạn bổ sung giá chưa rõ quy tắc ngày và múi giờ

**Tham chiếu:** mục 2, mục 6 và mục 18.

**Mô tả:** Timestamp lưu UTC nhưng hạn giá tính theo “ngày nhận cộng 2 ngày theo lịch”.

**Tác động:** Lô nhận gần nửa đêm có thể bị xác định ngày có giá khác nhau giữa backend, CRM và Flutter.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Tính hạn từ ngày nghiệp vụ UTC+7, lưu ngày nguồn và công thức/cấu hình đã dùng; không suy ra lại từ timestamp khi báo cáo.

### R-013 — Dữ liệu offline trên Flutter chưa có chính sách bảo vệ đầy đủ

**Tham chiếu:** mục 13, mục 14 và mục 18.

**Mô tả:** SQLite lưu nháp và dữ liệu đọc gần nhất, có thể bao gồm khách hàng, số điện thoại, giá bán và tồn, nhưng chưa có quy định mã hóa, xóa khi đăng xuất hoặc xử lý thiết bị mất.

**Tác động:** Rò rỉ thông tin khách hàng và dữ liệu vận hành; dữ liệu người dùng cũ có thể còn trên thiết bị dùng chung.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Mã hóa database hoặc dữ liệu nhạy cảm, secure storage cho khóa, xóa/khóa dữ liệu khi logout hoặc thu hồi thiết bị, và test đổi tài khoản trên cùng máy.

### R-014 — Tiến độ phần 1 có nguy cơ không thực tế

**Tham chiếu:** mục 19 và mục 20.

**Mô tả:** 10–14 tuần bao gồm nhiều nghiệp vụ có tính sổ cái và đồng thời cao, cùng 60 kịch bản nghiệm thu. Phần điều chuyển, báo cáo và offline được ước lượng ngắn.

**Tác động:** Dễ cắt giảm kiểm thử hoặc giao một hệ thống chưa đủ an toàn cho dữ liệu tồn.

**Mức:** P1.

**Điều kiện đóng rủi ro:** Chia pilot thành các mốc có thể chạy được, đánh giá lại sau vertical slice đầu tiên và không coi tất cả AC là cùng mức ưu tiên.

### R-015 — Phần 1 và phần 2 trộn trong cùng plan

**Tham chiếu:** mục 1, mục 7, mục 10, mục 11 và mục 24.

**Mô tả:** Quy tắc phần 2 xuất hiện xen kẽ trong nhiều mục phần 1.

**Tác động:** Developer có thể triển khai thanh toán trước khi nền tảng kho ổn định hoặc hiểu sai điều kiện hoàn tất MVP.

**Mức:** P2.

**Điều kiện đóng rủi ro:** Giữ plan tổng quan, đồng thời tách thành đặc tả phần 1, đặc tả phần 2 và tài liệu giao diện chung.

### R-016 — Thiếu state machine chi tiết cho thanh toán, sửa phiếu và hoàn tiền

**Tham chiếu:** mục 24.5, 24.8, 24.11 và 24.12.

**Mô tả:** Các trạng thái như nháp, đã nhận, đã ghi sổ, chờ sửa, chờ hoàn, đã duyệt và đã chi được nhắc đến nhưng chưa có bảng chuyển trạng thái và điều kiện chuyển đầy đủ.

**Tác động:** Có thể cho chi hoàn trước duyệt, đóng ca khi giao dịch còn pending hoặc sửa cùng một phần nhiều lần.

**Mức:** P2.

**Điều kiện đóng rủi ro:** Viết state diagram và bảng transition cho payment receipt, return resolution, refund obligation, cash session và cash handover.

### R-017 — Thiếu quy tắc vận hành cho điểm mở/đóng không đồng nhất

**Tham chiếu:** mục 2, mục 10, mục 11 và mục 21.

**Mô tả:** Bốn điểm có giờ mở đóng khác nhau nhưng chưa có quy tắc đầy đủ cho điểm mở muộn, đóng muộn, bỏ kỳ hoặc chưa chốt khi toàn hệ thống xem báo cáo.

**Tác động:** Người dùng có thể hiểu “toàn chợ đã chốt” trong khi một điểm chưa chốt hoặc đang có dữ liệu chờ xử lý.

**Mức:** P2.

**Điều kiện đóng rủi ro:** Báo cáo phải hiển thị trạng thái từng điểm; quy định rõ `NOT_OPENED`, `OPEN`, `COUNTING`, `CLOSED`, `PENDING_HANDOVER` và ảnh hưởng của từng trạng thái.

### R-018 — Kiểm thử thời gian và định giá chưa có cơ chế mô phỏng

**Tham chiếu:** mục 6, mục 19 và mục 20.

**Mô tả:** Nhiều test phụ thuộc việc chờ hai ngày hoặc chạy job cập nhật giá vốn, nhưng chưa có yêu cầu clock abstraction, seed dữ liệu hoặc cách chạy job tại thời điểm giả lập.

**Tác động:** Không kiểm thử đáng tin cậy hạn giá, báo cáo giá vốn và việc job chạy lại không ghi đè phiên bản mới.

**Mức:** P2.

**Điều kiện đóng rủi ro:** Dùng clock injectable trong backend, dữ liệu test có ngày cố định và test job idempotent theo phiên bản giá.

## 5. Rủi ro không nên giải quyết bằng giao diện

Các vấn đề sau phải được bảo vệ ở backend và database, không chỉ ẩn nút trên màn hình: chốt quỹ và ca; giới hạn số lượng trả/đảo; số dư công nợ không âm; một lần nhận hoặc trả điều chuyển; một lần chi hoàn; idempotency; phiên bản preview; khóa đồng thời; quyền theo điểm; và phân loại khách sỉ/khách lẻ.

## 6. Điều kiện trước khi bắt đầu migration

Trước migration đầu tiên cần có quyết định được ký xác nhận cho: state machine ca và quỹ; snapshot giá vốn; mô hình trả điều chuyển; mô hình settlement; nguồn chuẩn của cash ledger; giới hạn công nợ khi trả hàng; quy tắc kỳ ca; và khóa OPENING theo từng điểm.

## 7. Điều kiện trước pilot hai điểm

Pilot chỉ nên bắt đầu khi các luồng sau đã có test tự động và đối chiếu sổ: nhận hai lần tạo hai lô; bán FIFO qua hai lô; xuất và nhận điều chuyển; nhận thiếu; xử lý trả nguồn; bổ sung giá sau thời hạn; chốt ca phần 1; và gửi lại cùng mã yêu cầu sau mất phản hồi.

Phần thanh toán chỉ nên pilot sau khi các test thu lúc bán, thu nợ, sửa phiếu, trả hàng có phần đã trả/chưa trả, chi hoàn và bàn giao quỹ đều đối chiếu được với sổ nguồn.

## 8. Tiêu chí chấp nhận việc đóng rủi ro

Một rủi ro chỉ được đánh dấu đã đóng khi có đủ ba thứ: quyết định nghiệp vụ được ghi trong đặc tả; ràng buộc hoặc xử lý ở backend/database; và ít nhất một test tự động hoặc test nghiệm thu chứng minh kết quả.

## 9. Rà soát hiện hành: ranh giới kênh từ 04/12/2026

Mục này là tiêu chí áp dụng cho thay đổi hiện nay. Mục 1–8 vẫn là hồ sơ v1.3; chỉ các phần còn áp dụng sau overlay sạp độc lập mới được đặt vào kênh hiện hành để kiểm tra. Điều chuyển không được chuyển từ web sang Flutter: phải ngừng ghi trên mọi kênh khi triển khai. Quyền nghiệp vụ và trạng thái chứng từ của các nghiệp vụ còn áp dụng vẫn được bảo vệ; việc nghỉ điều chuyển phải chặn cả server/API, không chỉ ẩn chức năng web.

### 9.1 Bốn phạm vi nghiệm thu

| Kênh | Trách nhiệm | Giới hạn khi dùng bằng chứng |
|---|---|---|
| **Office read** | Tra cứu tổng trong quyền, chi tiết/lịch sử, báo cáo, ảnh/thông báo; đọc/audit trả/hoàn/giảm nợ tại sạp; điều chuyển cũ chỉ tra cứu nếu có | Kiểm số liệu, nguồn và quyền; không biến tra cứu trả hàng thành hàng chờ Admin duyệt thường lệ. Không mở lệnh điều chuyển từ lịch sử; lọc/tổng không cấp quyền lấy tồn sạp khác |
| **Office management** | Danh mục/quyền, nhân viên một sạp, khách sỉ, kỳ/tồn-nợ đầu/chuyển sổ, kế hoạch/nhập kho Admin, giá lô, điều chỉnh tồn và hồ sơ sửa sai quản lý còn áp dụng | Không có gate duyệt trả/duyệt nghĩa vụ hoàn thường lệ cho giao dịch mới. Sửa sai vẫn có quyền/căn cứ/revision/audit riêng. Nhập/điều chỉnh không giả lập chuyển hàng; CLOSE/APPLY điều chuyển ngừng áp dụng |
| **Field API** | Server/action/API cho nghiệp vụ tại sạp, gồm nhân viên có quyền nhận từng sản phẩm/kg, xác nhận tài chính và hoàn/giảm nợ tại sạp bán gốc không chờ Admin | Giữ xác nhận F/C có căn cứ, proof, cap kg/giá trị/nguồn/nợ/quỹ, preview/version, idempotency, ledger và concurrency; không tự debt-first/autoallocate. API ghi điều chuyển phải từ chối khi triển khai; session web không thay token, API PASS không chứng minh Flutter |
| **Flutter device** | Giao diện tại chính sạp, trả và xử lý tài chính không chờ Admin theo quyền; tích hợp/offline/bảo mật/push/native của phần còn áp dụng | Kiểm trên thiết bị actor tại sạp gốc, đủ quyền/căn cứ và xác nhận giao tiền thực tế; không tự cấp quyền quản lý. Không có luồng điều chuyển hoặc ghi từ nháp/deep link cũ; vẫn cần model/OS/build/môi trường |

Một mã AC/CN có thể đi qua nhiều kênh, ví dụ văn phòng lập kế hoạch rồi Flutter nhận NCC; với trả khách, nhân viên có quyền nhận hàng/xác nhận tài chính/hoàn hoặc giảm nợ tại sạp gốc, CRM đọc/audit và sửa sai quản lý khi có hồ sơ đúng quyền. Không thêm bước văn phòng duyệt thường lệ, không tự cấp quyền admin cho app. Xem [overlay trả tại sạp](docs/acceptance.md#overlay-phạm-vi-trả-hàng-tại-sạp-không-chờ-admin) và [phân loại mã ghép](docs/acceptance.md#phân-loại-nghiệm-thu-hiện-hành-theo-kênh).

### 9.2 Rủi ro phát sinh từ quyết định phân kênh

CB là mã rủi ro bổ sung, không thêm mã vào bộ 149 tiêu chí nghiệp vụ và không thay R-001–R-018. Các dòng dưới đây mô tả rủi ro cần kiểm và điều kiện đóng, không khẳng định đang có lỗi runtime hoặc đã PASS. Kết quả phải trỏ đến bằng chứng thực chạy riêng.

| Mã | Rủi ro / mức | Điều kiện cần kiểm để đóng |
|---|---|---|
| CB-01 | **P0:** URL, hydrate hoặc snapshot cũ thực hiện lệnh ngoài quyền/kênh | Admin được nhập kho/điều chỉnh tồn theo ma trận mới; nhân viên không dùng lệnh Admin. Bán/thu khách/xuất bán/kiểm kê thực tế/giao nhận tiền/mở-chốt ca vẫn bị chặn trên CRM kể cả admin. Lệnh điều chuyển, kể cả CLOSE/APPLY quản lý cũ, bị chặn trên mọi kênh khi triển khai. Kiểm mount/hydrate, từng lệnh công khai, retry/upload; từ chối không ghi chứng từ/sổ |
| CB-02 | **P1:** Chặn rộng làm mất nghiệp vụ hợp lệ hoặc giữ nhầm cổng duyệt cũ | Kiểm dương tính cho quản lý còn áp dụng và nhân viên đủ quyền trả/xác nhận tài chính/hoàn-giảm nợ tại sạp gốc không chờ Admin. CRM sửa sai quản lý theo quyền, không làm gate trả thường lệ; lịch sử điều chuyển chỉ đọc, không phê duyệt/đóng dư/bù |
| CB-03 | **P1:** Bộ lọc sạp tiếp tục đóng vai trò bộ chọn thao tác toàn hệ thống, gây thiếu dữ liệu tổng hoặc dùng nhầm sạp | Header/sidebar không có bộ chọn sạp chung. Trang đọc mặc định tổng trong quyền; bộ lọc chỉ ảnh hưởng trang. Form quản lý chọn sạp cục bộ hoặc khóa theo chứng từ gốc; URL/liên kết không lấy bộ lọc làm quyền hoặc ngữ cảnh bán |
| CB-04 | **P0:** Dùng quyền nhập kho/điều chỉnh Admin để giả lập chuyển hàng hoặc các xác nhận thực tế khác | Nhập NCC/điều chỉnh tại sạp phải có nguồn và ghi chú đúng loại, không tạo cặp giảm/tăng hai sạp để thay điều chuyển. Trả/bù/xác minh hai đầu điều chuyển ngừng toàn bộ, không chuyển sang Flutter. Số cân kiểm kê và chi hoàn khách vẫn qua Flutter/API; ngoại lệ xác nhận nộp tiền quản lý giữ đúng quyền/chứng từ |
| CB-05 | **P0:** Tách kênh làm yếu ACL/API hoặc giữ đường ghi điều chuyển cho token cũ | Kiểm current ACL một sạp của nhân viên, token và thu hồi thiết bị; role có quyền bán không mở bán web hoặc mở điều chuyển. API còn áp dụng giữ hợp đồng/preview/replay/idempotency/sổ; API ghi điều chuyển phải từ chối theo hợp đồng retirement, không ghi tiếp vì request cũ từng hợp lệ |
| CB-06 | **P1:** Dùng DAT lịch sử, phần đã retire hoặc demo để công bố nghiệm thu mới | Bằng chứng ghi ngày/môi trường/kênh. Giữ 149 mã, 139 DAT/10 KAD CRM/API và các trạng thái Flutter/Tổng lịch sử; không dùng các tổng này làm mẫu số active mới hoặc đổi số checkbox B/RW. Áp dụng overlay để bỏ phần điều chuyển khỏi gate, bổ sung bằng chứng retirement/lịch sử và phần còn áp dụng; G-KHO/G-CRM cũ không tự đóng yêu cầu mới |
| CB-07 | **P1:** Bỏ web tác nghiệp nhưng chưa có Flutter dùng được, hoặc bắt triển khai luồng điều chuyển đã bỏ để đóng app | Giữ baseline B20–B25 0/68 và trạng thái lịch sử. Khi có app, chạy phần còn áp dụng của AC17/AC69, MB01–MB06, NT04–NT05 và tích hợp các mã khác; MB01 bỏ bước chuyển. Kiểm offline/đổi tài khoản/thu hồi/mất phản hồi/push và từ chối nháp/deep link ghi điều chuyển cũ; không dùng API PASS để thay thiết bị |
| CB-08 | **P0:** CRM và Flutter cùng ghi một lần nhập hoặc dùng sai ca để mở form Admin | Kiểm định danh lần nhận/chứng từ nguồn và nhận đồng thời khác request key không nhân đôi tồn; giữ lô/giá từng dòng. Thiết kế mốc ghi sổ quản lý phù hợp schema/cutoff/ca khóa, không tạo/mượn ca POS giả hoặc bỏ proof để nhập |
| CB-09 | **P0:** Điều chỉnh tồn bằng sửa balance, bỏ ghi chú hoặc lạm dụng writer kiểm kê | Phiếu Admin độc lập có before/delta/after, actor/time/sạp/sản phẩm/lô/trạng thái, lý do + ghi chú bắt buộc và nguồn tăng hợp lệ. Ledger/balance/audit nguyên tử, không âm/trùng/stale; báo cáo/reconcile/source links biết loại mới; không làm giả doanh thu, phiếu NCC hay dòng tiền |
| CB-10 | **P1:** Nhân viên vẫn có nhiều sạp hoặc giữ quyền cũ sau chuyển sạp | Mỗi nhân viên/trưởng sạp đúng một phân công hiện hành, Admin giữ phạm vi quản lý nhiều sạp. Kiểm form/action/API/import và chuyển sạp/thu hồi/nháp/retry; chứng từ cũ không bị đổi sạp, chuyển dữ liệu có kế hoạch và giữ lịch sử |
| CB-11 | **P0:** Bỏ menu điều chuyển nhưng còn đường ghi trên API/Flutter, Admin CLOSE hoặc compensation APPLY | Kiểm mọi lệnh tạo/sửa/hủy/xuất/nhận/kiểm hàng/hao hụt vận chuyển/trả/nhận trả/đóng dư/lập-hủy-xác minh-APPLY bù qua URL, mount/hydrate, snapshot, API, job và nháp/deep link cũ. Đặc tả kết quả từ chối/lookup/retry và chứng minh không tạo thêm bút ghi; quyền/token hợp lệ không mở lại workflow đã retire |
| CB-12 | **P0:** Xóa hoặc tự zero/close dữ liệu TRANSIT/reservation cũ để bỏ tính năng | Chưa có kết luận DB có dữ liệu điều chuyển hay không. Khi khảo sát phải bảo toàn chứng từ, lô/giá, ledger, snapshot, reservation, chênh lệch và liên kết báo cáo; chỉ đọc lịch sử trong quyền. Không tự close/cancel/xóa/điều chỉnh hai sạp; mọi xử lý dữ liệu tồn tại cần kế hoạch riêng được duyệt |
| CB-13 | **P1:** Catalogue hoặc thống kê nhiều sạp bị hiểu thành tồn dùng chung | Danh mục sản phẩm/NCC có thể chung nhưng phiếu nhập, lô/tồn và bán gắn sạp sở hữu. Nhân viên chỉ dùng sạp hiện hành; Admin xem tổng/lọc nhiều sạp không tạo quyền lấy tồn sạp khác. Thông báo điều chuyển cũ chỉ dẫn lịch sử nếu có, không phát sinh mới hoặc ghi/phê duyệt khi mở |
| CB-14 | **P0:** Luồng trả vẫn chờ Admin, hoặc bỏ duyệt bằng cách mở quyền quản lý cho mọi nhân viên | Người có quyền trả/tài chính/chi tương ứng tại sạp bán gốc xử lý trên Flutter không cần Admin duyệt thường lệ; người thiếu quyền/sai sạp vẫn bị chặn. CRM chỉ đọc/audit và sửa sai quản lý theo quyền; không nhét bước duyệt lại vào thông báo, queue hoặc hợp đồng API |
| CB-15 | **P0:** Bỏ gate Admin làm bỏ proof/cap hoặc ghi hoàn tiền chưa giao | Kiểm sản phẩm/kg còn được trả theo đơn/dòng/lô, tình trạng, lũy kế/làm tròn, preview/version và concurrency; kho/doanh thu chỉ ghi một lần. Xác nhận tài chính hợp lệ không đồng nghĩa đã chi; giữ intent/reservation, số đã/còn hoàn, giới hạn nợ/ca/quỹ và bằng chứng giao thực tế. Retry/lookup không nhân chứng từ |
| CB-16 | **P0:** Đổi chính sách chia tiền hoặc tự duyệt legacy pending chỉ vì đổi actor | Giữ nhân viên xác nhận F/C có căn cứ: F/C không âm, tổng bằng giá trị trả và trong cap nguồn/nợ/hoàn; đã trả đủ → hoàn, chưa trả → giảm nợ. Không tự debt-first/chia tỷ lệ sản phẩm/autoallocate; chính sách tự động khác cần quyết định riêng, không chặn scope hiện tại. Không tự duyệt/chi/giảm nợ cho PENDING_REVIEW/APPROVED_PENDING_PAYOUT hoặc nguồn thiếu chứng cứ cũ; giữ lịch sử và phương án chuyển tiếp riêng |

### 9.3 Điều kiện chuyển tiếp hiện tại

1. **Trước khi nghiệm thu CRM viết lại:** áp dụng overlay sạp độc lập và trả tại sạp rồi phân loại màn hình/lệnh. Kiểm Admin nhập/điều chỉnh có lịch sử/ghi chú, dữ liệu tổng/bộ lọc và quyền một sạp; trả mới chỉ đọc/audit/sửa sai quản lý, không có cổng Admin duyệt thường lệ. Điều chuyển cũ chỉ tra cứu nếu có, không phê duyệt/CLOSE/APPLY.
2. **Trước khi chấp nhận retirement ở server:** kiểm từ chối ghi điều chuyển trên web và API/Flutter, kể cả snapshot/token/request/nháp cũ và các lệnh quản lý trước đây được phép; đối chiếu không ghi thêm. Kiểm hồi quy nghiệp vụ còn áp dụng riêng, không mở lại điều chuyển để lấy PASS. Nếu có dữ liệu lịch sử thì có kế hoạch bảo toàn/đối chiếu; không tự zero hoặc đóng phiếu.
3. **Trước pilot nhiều sạp độc lập:** mỗi sạp tự nhận NCC, bán FIFO, trả khách/hao hụt, kiểm kê, ca/quỹ theo quyền; Admin nhập/điều chỉnh và xem tổng. Nhân viên đủ quyền nhận sản phẩm/kg, xác nhận F/C có căn cứ và hoàn/giảm nợ tại sạp bán gốc không chờ Admin; kiểm trả đủ/chưa trả/trả một phần/thu nợ về sau, proof/cap/version/retry/sổ và giao tiền thực tế. Không yêu cầu chính sách tự động mới, điều chuyển/trả nguồn/bù/TRANSIT hoặc phê duyệt trả thường lệ từ mục 7 lịch sử.
4. **Trước nghiệm thu Flutter/G-APP:** đủ phần còn áp dụng theo overlay của bộ 149 mã lịch sử, cùng yêu cầu retirement mới; không lấy 139/149 làm mẫu số active hay đổi checkbox. Thiết bị thật/bản ký/offline/push/tích hợp vẫn cần bằng chứng. Flutter chưa triển khai và G-APP CHUA_DAT ở mốc đang ghi nhận; tài liệu phạm vi hoặc API PASS không thay điều kiện này.

G-KHO tại B12 và G-CRM tại B19 đã ghi DAT ở mốc local 03/12/2026 theo [bảng nghiệm thu](docs/acceptance.md). Đây là bằng chứng lịch sử của phạm vi khi đó; không cấp quyền web POS, không xác nhận CRM viết lại và không hoàn tất Flutter. Giữ nguyên số liệu và giới hạn của từng bằng chứng, bổ sung kiểm tra hiện hành ở đúng kênh khi có kết quả thực chạy.

### 9.4 Ghi nhận đóng rủi ro theo kênh

Muốn kết luận một rủi ro hiện hành đã đóng phải có quyết định/phạm vi, xử lý tại lớp chịu trách nhiệm và bằng chứng đúng kênh. Với nghiệp vụ còn áp dụng cần kiểm dương tính đúng actor/kênh và hồi quy API/action; với trả mới cần nhân viên có quyền tại sạp gốc xác nhận F/C có căn cứ và xử lý không chờ Admin, không bỏ proof/cap hoặc tự áp chính sách tiền mới. Với điều chuyển đã retire cần kiểm âm tính mọi kênh và bảo toàn lịch sử nếu có, không chạy lại để đóng R-003/R-010. Phần Flutter/native còn áp dụng cần bằng chứng thiết bị riêng, giữ chờ khi chưa triển khai.

Ghi rõ ID rủi ro, mã AC/CN/MB/NT liên quan, phần còn áp dụng/ngừng toàn phần/ngừng phần ghép, kênh, source/build, môi trường, ngày chạy, kết quả và phần còn chờ. Không sửa trạng thái snapshot R-001–R-018 để phản ánh một đợt mới; R-003/R-010 giữ lịch sử, phần nghiệp vụ điều chuyển không còn là blocker triển khai mới. Retirement không có nghĩa dữ liệu cũ đã được xử lý. Nối quyết định sạp độc lập, overlay nghiệm thu và bằng chứng hiện hành; mục 9 không tự tạo PASS hoặc đóng rủi ro.
