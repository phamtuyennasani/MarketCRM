# Plan rủi ro CRM và Flutter

> **Hồ sơ lịch sử v1.3 — 02/12/2026.** Các mục 1–8 giữ nguyên nội dung rà soát các mâu thuẫn, điểm chưa hợp lý và rủi ro triển khai của `PLAN_CRM_FLUTTER.md` phiên bản 1.3.
>
> Mục đích tại thời điểm đó là tạo danh sách rủi ro để xử lý trước khi viết migration, API, giao diện CRM và ứng dụng Flutter. Trạng thái R-001–R-018 và các điều kiện “trước migration” bên dưới là ghi nhận lịch sử, không phải kết luận rằng những hạng mục đã triển khai hiện vẫn thiếu hoặc phải quay lại bước đầu.

**Kiến trúc mới nhất từ 04/12/2026:** **Laravel backend, Vue.js CRM, Flutter mobile** theo [quyết định kiến trúc](docs/architecture-laravel-vue-flutter.md). Laravel giữ domain/query/action/API, xác thực/phân quyền và bất biến dữ liệu; giao diện CRM chuyển sang Vue theo thiết kế còn phải chốt. Không chọn SPA/Inertia, Vue version hoặc UI library ở tài liệu này. Livewire/Blade/Flux/Dusk UI là bằng chứng triển khai cũ, không chứng minh Vue đã chạy.

**Trả hàng/hoàn tiền — CHO_KH_CHOT:** theo [phạm vi chờ khách hàng](docs/crm-counter-returns.md), actor/kênh, manual F/C/công thức tiền, approval, quyền, trạng thái và hợp đồng chưa chốt. Cả luồng Admin duyệt cũ và đề xuất nhân viên xử lý ngay chỉ là tham chiếu/dự thảo, không là mặc định hoặc fallback. Không triển khai/rollout/migrate/nghiệm thu phần này, không tự duyệt/ghi nợ/chi hồ sơ cũ. Phần Admin/danh mục/nhập-điều chỉnh/tồn/báo cáo đọc độc lập vẫn tiếp tục; không dừng toàn CRM vì quyết định trả/hoàn đang chờ.

**Sạp độc lập tiếp tục áp dụng:** [phạm vi hiện hành](docs/crm-independent-sites.md) bỏ toàn bộ điều chuyển hàng giữa sạp trên CRM/Admin, API và Flutter, gồm trả/đóng dư và bù/APPLY. Mỗi sạp nhập/tồn/bán riêng; catalogue sản phẩm/NCC chung và thống kê nhiều sạp của Admin vẫn được phép. Admin tiếp tục nhập kho trực tiếp và điều chỉnh tồn có lịch sử/ghi chú theo [phạm vi Admin](docs/crm-admin-scope.md); một nhân viên thuộc một sạp hiện hành. Quyền nhập/điều chỉnh không dùng để giả lập chuyển hàng. Đây là quyết định phạm vi, chưa xác nhận đã chặn runtime hoặc đã khảo sát dữ liệu điều chuyển trong database.

**Giới hạn hồ sơ lịch sử:** R-003 và R-010 trong mục 1–8 vẫn giữ nguyên tình huống/trạng thái của v1.3. Các điều kiện triển khai hoặc pilot điều chuyển/trả nguồn/bù/TRANSIT của hồ sơ đó không còn là điều kiện chuyển tiếp hiện hành. Dùng overlay tại [bảng nghiệm thu](docs/acceptance.md#overlay-phạm-vi-ngừng-điều-chuyển-hàng-giữa-sạp) và mục 9 bên dưới; không xóa mã, nâng DAT hay thay các tổng lịch sử.

R-004, R-009 và R-016 giữ nguyên lịch sử để truy vết, không tự đóng hoặc dùng chúng để chọn actor/manual F/C/approval/status cho phần đang CHO_KH_CHOT. Quy tắc công nợ cộng dồn và nghiệp vụ độc lập không tự thay đổi từ việc chờ. Hồ sơ sửa sai/hoàn/nợ phụ thuộc quyết định trả mới giữ chờ phần tương ứng; phần quản lý độc lập và đọc/audit vẫn làm riêng theo quyền. Không tự duyệt/chi/giảm nợ legacy PENDING_REVIEW/APPROVED_PENDING_PAYOUT hoặc reset dữ liệu.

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

Mục này áp dụng kiến trúc [Laravel backend · Vue.js CRM · Flutter mobile](docs/architecture-laravel-vue-flutter.md), [sạp độc lập](docs/crm-independent-sites.md) và [trả/hoàn CHO_KH_CHOT](docs/crm-counter-returns.md). Mục 1–8 là hồ sơ v1.3. Chưa chọn SPA/Inertia, Vue version, UI library hoặc bộ công cụ frontend; chưa có nghiệm thu kiến trúc mới. Quyết định chờ trả/hoàn không chặn các phần Admin/danh mục/kho/báo cáo đọc độc lập.

### 9.1 Bốn phạm vi nghiệm thu

| Kênh | Trách nhiệm | Giới hạn khi dùng bằng chứng |
|---|---|---|
| **Office read** | Vue tra cứu tổng trong quyền, filter cục bộ, chứng từ/lịch sử, báo cáo, ảnh/thông báo; đọc/audit trả/hoàn cũ và điều chuyển cũ nếu có | Laravel kiểm scope và dữ liệu. Chưa chốt actor/approval/math/status trả mới; tra cứu không ghi/duyệt/chi hộ. Dusk/Livewire cũ không là Vue PASS |
| **Office management** | Vue cho danh mục/quyền, nhân viên một sạp, khách sỉ, kỳ/tồn-nợ đầu/chuyển sổ, kế hoạch/nhập kho Admin, giá lô và điều chỉnh có chứng từ thuộc phần đã chốt | Office contract/auth/server ACL cần thiết kế và kiểm; không mặc định quyền phía client. Phần sửa sai/hoàn/nợ phụ thuộc quyết định trả mới giữ CHO_KH_CHOT. Không có CLOSE/APPLY điều chuyển |
| **Field API** | Laravel server/action/API và AuthDevice cho nghiệp vụ tại sạp còn đã chốt; giữ scope, proof, decimal, ledger, version/idempotency/concurrency | Không dùng auth CRM thay token/thiết bị Flutter. Phần trả/hoàn/đảo phụ thuộc quyết định mới giữ CHO_KH_CHOT, không áp luồng Admin hay staff cũ làm mặc định; điều chuyển ngừng mọi đường ghi khi triển khai |
| **Flutter device** | Giao diện/tích hợp/offline/bảo mật/push/native cho phần tác nghiệp tại sạp còn đã chốt | Trả/hoàn chờ khách hàng, không code theo actor/manual F/C/approval/status nháp. Vẫn cần bằng chứng model/OS/build/môi trường; server PASS hoặc UI legacy không nghiệm thu thay thiết bị |

Một mã AC/CN có thể gồm phần độc lập, phần đã retire và phần CHO_KH_CHOT. Xem [overlay nghiệm thu](docs/acceptance.md); không mở quyền cho app hoặc web để khớp kịch bản cũ. Laravel giữ kiểm actor/kênh/sạp/chứng từ cho mọi Office/mobile request; router guard, menu và state Vue chỉ là giao diện, không cấp quyền.

### 9.2 Rủi ro hiện hành và tiêu chí cần kiểm

CB là mã rủi ro bổ sung, không thêm mã vào bộ 149 tiêu chí hoặc đổi 18 dòng R lịch sử. Các dòng sau là rủi ro/tiêu chí thiết kế và kiểm tương lai, không khẳng định đang có lỗi runtime hoặc đã PASS.

| Mã | Rủi ro / mức | Điều kiện cần kiểm để đóng |
|---|---|---|
| CB-01 | **P0:** Frontend mới hoặc URL/snapshot legacy ghi ngoài quyền/kênh | Laravel kiểm từng query/command và nguồn/sạp; Office không có POS. Kiểm cả gọi thẳng Office contract, payload giả và entry point cũ còn phục vụ. Lệnh bị từ chối không ghi chứng từ/sổ; auth/UI Vue không thay kiểm server |
| CB-02 | **P1:** Phần trả/hoàn chờ làm dừng toàn bộ quản lý hoặc vô tình chọn workflow cũ | Tách việc Admin/danh mục/nhập-điều chỉnh/tồn/báo cáo đọc độc lập khỏi CHO_KH_CHOT. Không áp blanket field-only cho nhập kho/điều chỉnh Admin; không mặc định Admin duyệt hoặc staff tự xác nhận trả mới |
| CB-03 | **P1:** Filter hoặc state Vue trở thành sạp thao tác/quyền ghi | Không có bộ chọn sạp chung trên header/sidebar. Trang đọc mặc định tổng trong quyền, filter cục bộ; form quản lý chọn/khóa sạp theo nguồn. Server không tin site/role/version từ client, lọc không đổi sạp chứng từ |
| CB-04 | **P0:** Dùng quyền nhập/điều chỉnh Admin để chuyển hàng hoặc giả lập thao tác ngoài scope | Nhập/điều chỉnh có nguồn, chứng từ, lý do/ghi chú trong một sạp; không dùng cặp tăng/giảm hai sạp, phiếu nhập giả hoặc đổi sạp lô/chứng từ. Quyền Admin không mở điều chuyển hoặc quyết định trả/hoàn đang chờ |
| CB-05 | **P0:** Đổi frontend làm mất quyền thiết bị/sạp hoặc bất biến API | Giữ Policy/ACL, token/AuthDevice/thu hồi, decimal, ledger, preview/version, cap và replay/idempotency/concurrency của phần còn áp dụng ở Laravel. Không sao chép thuật toán/quyền sang Vue hoặc dùng cookie CRM như token Flutter |
| CB-06 | **P1:** Dùng DAT/baseline lịch sử để công bố Vue hoặc phạm vi mới đã đạt | Giữ nguyên 149 dòng/status/evidence và R-001–R-018; B210/278, RW13/46, Flutter0/68, 73/139 phần và 149 mã chỉ là baseline cũ. Không đổi mẫu số/tick hoặc cộng số test khác phạm vi; bằng chứng mới ghi source/build/kênh/môi trường/ngày/phần chờ |
| CB-07 | **P1:** Server hoặc UI web cũ PASS bị dùng thay nghiệm thu Flutter | Giữ baseline Flutter0/68; khi triển khai phần đã chốt cần thiết bị/build/push/offline/đổi tài khoản/thu hồi/mất phản hồi thật. Không thêm luồng điều chuyển hoặc trả/hoàn CHO_KH_CHOT để đóng cổng app; không suy app đã có từ API |
| CB-08 | **P0:** CRM Vue và Flutter ghi trùng lần nhập hoặc dùng ca giả cho Admin | Giữ định danh nghiệp vụ nguồn/lần nhận ngoài request key; kiểm hai kênh/khác key/tranh chấp không nhân tồn. Mốc ghi sổ quản lý đúng schema/cutoff/ca khóa, không tạo/mượn ca POS hoặc bỏ proof; domain action tại Laravel |
| CB-09 | **P0:** Điều chỉnh tồn sửa thẳng balance, thiếu ghi chú hoặc lạm dụng writer kiểm kê | Phiếu Admin có before/delta/after, actor/time/sạp/sản phẩm/lô/trạng thái, nguồn tăng hợp lệ và lý do/ghi chú. Ledger/balance/audit nguyên tử, không âm/trùng/stale; source links/reconcile/report biết loại chứng từ, không làm giả doanh thu/tiền |
| CB-10 | **P1:** Nhân viên có nhiều sạp hoặc giữ quyền cũ sau phân công lại | Một nhân viên/trưởng sạp có đúng một phân công hiện hành; Admin được xem/quản lý nhiều sạp. Kiểm server cho create/update/import/API, revoke/nháp/retry; không đổi sạp hàng/đơn/nợ lịch sử khi chuyển phân công |
| CB-11 | **P0:** Điều chuyển còn đường ghi qua API/Flutter/Admin CLOSE/APPLY hoặc tác vụ nền | Kiểm tạo/sửa/hủy/xuất/nhận/kiểm hàng/hao hụt vận chuyển/trả/nhận trả/đóng dư/lập-hủy-xác minh-APPLY bù ở mọi entry point, token/request/URL/snapshot/job cũ. Chốt hợp đồng từ chối/lookup/retry, không ghi thêm; không hướng dẫn sang Flutter cho chức năng đã bỏ |
| CB-12 | **P0:** Tự zero/close/xóa TRANSIT/reservation hoặc bỏ số cũ khỏi đối chiếu | Chưa kết luận database có dữ liệu điều chuyển hay không. Nếu có thì giữ chứng từ/lô/giá/ledger/snapshot/reservation/chênh lệch/liên kết; audit và phương án riêng trước rollout, không tự close/cancel/nhận/bù/điều chỉnh hai sạp |
| CB-13 | **P1:** Catalogue/thống kê chung bị hiểu thành tồn dùng chung | Sản phẩm/NCC chung nhưng receipt/lot/tồn/FIFO thuộc sạp nhận; nhân viên chỉ lấy SELLABLE của sạp mình, Admin xem tổng không có quyền bán chéo. Lịch sử/thông báo điều chuyển cũ nếu cần chỉ đọc đúng quyền |
| CB-14 | **P0:** Triển khai trả/hoàn trước khi khách hàng chốt | CHO_KH_CHOT actor/kênh, quyền, sản phẩm/kg, thời điểm ghi kho/doanh thu, approval, manual F/C/math và status/contract. Luồng Admin và staff cũ đều là tham chiếu nháp, không fallback/default. Chỉ đóng sau quyết định, thiết kế và bằng chứng đúng chính sách được chốt |
| CB-15 | **P0:** Chọn công thức tiền ngầm hoặc bỏ giới hạn khi chờ chính sách | Không tự manual F/C, debt-first, chia tỷ lệ hoặc autoallocate thu nợ; không suy công nợ cộng dồn thành phần đã trả của từng đơn. Giữ nguồn/proof, cap lượng/tiền/nợ/quỹ, version/idempotency/concurrency và nguyên tắc chưa giao tiền không ghi đã chi; expected result chờ quyết định |
| CB-16 | **P0:** Quyết định chờ hoặc đổi stack tự duyệt/ghi/chi hồ sơ legacy | Không batch-approve/post/giảm nợ/chi hoặc đổi status PENDING_REVIEW/APPROVED_PENDING_PAYOUT. Giữ source/schema/chứng từ/ledger/phiếu chi/căn cứ; đọc/audit để chuẩn bị câu hỏi và kế hoạch chuyển tiếp, không coi runtime đã tắt hoặc hồ sơ đã giải quyết |
| CB-17 | **P1:** Livewire/Blade/Flux/Dusk/ảnh/tokens cũ bị coi là Vue đã nghiệm thu | Tách bằng chứng UI legacy khỏi Laravel server có thể tái kiểm chứng; Vue cần màn mẫu/trạng thái/binding/bộ kiểm phù hợp riêng sau khi chọn kiến trúc. Không coi Flux/wire/Blade hoặc bộ CSS cũ là component contract bắt buộc; chưa chọn version/UI library |
| CB-18 | **P0:** Office API/auth/session/CSRF và mobile token bị trộn hoặc để client cấp quyền | Chốt cách tích hợp CRM trước: auth/session/cookie/CSRF/CORS nếu liên quan, logout/revoke/expiry và hợp đồng Office. Không dùng token mobile giả cho Admin hoặc tự cho AuthDevice nhận cookie CRM. Kiểm gọi trực tiếp/bỏ router guard/sửa payload vẫn bị Laravel ACL từ chối đúng scope |
| CB-19 | **P0:** Chuyển giao legacy/Vue tạo writer trùng hoặc lỗ quyền ở tài sản riêng | Thiết kế URL/endpoint/asset/auth/export/upload/private images và rollback; giữ action/query/domain một nguồn ở Laravel, kiểm actor/kênh/sạp mỗi request. Gỡ legacy sau khi đủ consumer/bằng chứng; không reset/seed hoặc đổi dữ liệu vì chuyển frontend |

### 9.3 Điều kiện chuyển tiếp hiện tại

1. **Trước thiết kế/triển khai Vue:** chốt cách tích hợp và Office contract/auth từ source, không tự chọn SPA/Inertia/version/UI library. Tách phần đã chốt độc lập khỏi trả/hoàn CHO_KH_CHOT; giữ no-transfer. Bước này chưa được nghiệm thu chỉ từ việc đổi plan.
2. **Trước nghiệm thu Office Vue:** có màn mẫu và bằng chứng UI Vue thực cho Admin/danh mục/nhập-điều chỉnh/tồn/báo cáo đọc, trạng thái/filter/decimal/quyền; Laravel kiểm Office request và lỗi trực tiếp. Dusk/Livewire/Blade/Flux cũ không thay bằng chứng đó; server/domain/API test vẫn theo revision/phạm vi thực chạy.
3. **Trước chấp nhận ranh giới server/retirement:** kiểm auth/CSRF/session CRM tách AuthDevice Flutter, server ACL và mọi đường ghi điều chuyển kể cả CLOSE/APPLY/snapshot/job cũ. Giữ chứng từ/ledger; nếu có TRANSIT/reservation thì audit/phương án chuyển tiếp riêng, không tự zero/đóng/xóa.
4. **Với trả/hoàn:** giữ CHO_KH_CHOT cho actor/math/approval/status/contract, không code/rollout/migrate hoặc nghiệm thu theo hai đề xuất cũ. Sau khách hàng chốt mới cập nhật expected result, giới hạn, transaction/khôi phục và ca kiểm. Đọc/audit lịch sử và công việc độc lập không bị chặn.
5. **Trước Flutter/pilot/cổng hiện hành:** chỉ phần đã chốt có bằng chứng phù hợp, gồm thiết bị thật/bản ký/offline/push/tích hợp khi áp dụng. Không yêu cầu điều chuyển/trả nguồn/bù/TRANSIT hoặc chọn luồng trả nháp để đóng cổng; phần chờ không được tuyên bố đạt. Không lấy 73/139/149 hay B/RW/Flutter baseline làm mẫu số mới.

G-KHO/B12 và G-CRM/B19 ghi DAT local 03/12/2026 theo [nghiệm thu lịch sử](docs/acceptance.md); chúng không chứng minh Vue, Flutter hoặc quyết định trả/hoàn mới đã đạt. Giữ số liệu và giới hạn bằng chứng, chỉ bổ sung kết quả thực chạy ở đúng phần được giao.

### 9.4 Ghi nhận đóng rủi ro theo kênh

Rủi ro hiện hành chỉ đóng khi có quyết định/phạm vi, xử lý tại lớp chịu trách nhiệm và bằng chứng đúng kênh. Laravel server vẫn là nơi bảo vệ quyền/bất biến; Vue/Flutter cần bằng chứng frontend riêng. Trả/hoàn CHO_KH_CHOT không tự đóng bằng manual F/C, Admin approve hoặc staff confirm cũ; phần độc lập có thể nghiệm thu riêng khi đủ bằng chứng. Điều chuyển đã retire kiểm từ chối và bảo toàn lịch sử, không phục hồi workflow để đóng R-003/R-010.

Ghi ID rủi ro/mã AC-CN-MB-NT liên quan, phần đã chốt/retire/chờ, kênh, source/build, môi trường, ngày, kết quả và phần còn thiếu. Không đổi 18 dòng R hoặc 149 dòng nghiệm thu lịch sử, không tick/recount B210/278, RW13/46, Flutter0/68. Mục 9 là tiêu chí, không tự tạo PASS, không xác nhận runtime đã chuyển Vue/chặn tác nghiệp hoặc dữ liệu tồn đọng đã được giải quyết.
