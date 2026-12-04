# Plan trả hàng cấn nợ trước và lịch sử CRM

Ngày 04/12/2026, baseline Git `a8204a82d452edb25fa2cecb612a15ab28c8d433`, nhánh `main`.

## Quyết định và phạm vi thay đổi

KH chốt trả hàng ưu tiên cấn nợ, phần dư hoàn tiền mặt; hệ thống ghi lịch sử để CRM quản lý. [Quy tắc hiện hành](../crm-counter-returns.md) thay checkpoint chờ KH và manual F/C theo tiền/nợ lúc mua của riêng đơn.

R là giá trị hàng thực trả theo dòng/lượng gốc; D là nợ hiện tại hợp lệ của đúng khách tại sạp bán gốc. Laravel tính **C=min(R,D), F=R−C, nợ sau=D−C**, khóa/kiểm version và source; không cấn nợ sạp khác hoặc giới hạn bằng nợ gốc riêng đơn. Giữ yêu cầu người dùng trước đó về thao tác Flutter tại sạp, không chờ Admin duyệt thường lệ. CRM Vue quản lý lịch sử, không POS/chi hộ.

Plan nghiệp vụ/kỹ thuật/UI, đặc tả Laravel, design/brief/UI guide, ma trận kênh/phạm vi Admin/sạp độc lập, Agent/README/prompt, kiến trúc, nghiệm thu/rủi ro và tiến độ được đồng bộ. Lịch sử bắt buộc: nguồn đơn/dòng/sản phẩm/kg/R/lũy kế/lý do, nợ trước-C-sau, khoản phải hoàn/từng thực chi/còn lại, actor/kênh/thiết bị/ngày giờ/kỳ và chứng từ liên kết. Tách C khỏi thu nợ bằng tiền, F khỏi đã chi, không giảm nợ/doanh thu hai lần.

## Kiểm chứng tài liệu

Kiểm tĩnh và review chéo tập trung công thức/scope, ví dụ trả một phần, nợ từ đơn khác cùng sạp, lịch sử bất biến và nghĩa vụ hoàn so với tiền thực chi.

| Kiểm tra thực chạy | Kết quả |
|---|---|
| 4 ví dụ Su su200.000đ trong canonical | PASS: C=min(R,D), F=R−C, D sau=D−C, C+F=R với D300.000/200.000/150.000/0đ |
| B/Flutter so baseline Git | PASS:278 ID đúng thứ tự/trạng thái,210 tick; Flutter68 mục/0 tick |
| RW so baseline Git | PASS: nguyên văn46 dòng đúng thứ tự/trạng thái,13 tick |
| Nghiệm thu trong plan nghiệp vụ và docs/acceptance.md | PASS: mỗi file nguyên văn149 dòng mã/status/evidence lịch sử |
| Mapping R trong plan nghiệp vụ và báo cáo rủi ro | PASS: mỗi file nguyên văn18 dòng lịch sử |
| Liên kết19 tài liệu thuộc hạng mục | PASS:624 liên kết file/thư mục và14 anchor Markdown |
| Diff tài liệu | PASS: git diff --check |
| Source/UI/JSON/asset ngoài hạng mục | PASS:154 fingerprint trước/sau giống nhau |

Review chéo không phát hiện mâu thuẫn cần sửa về debt-first, scope khách/sạp, tách phải hoàn/thực chi và lịch sử bất biến. Đây là kiểm toán tài liệu và số học minh họa, không phải bằng chứng runtime/API/UI/Flutter hoặc test triển khai thuật toán. Không chạy suite ứng dụng cho thay đổi chỉ có tài liệu.

## Phần triển khai còn lại

Đặc tả contract/ACL/state/khóa/version/transaction, trạng thái mất phản hồi/thiếu quỹ và sửa sai/chuyển tiếp; triển khai và test mới trước nghiệm thu. Đọc nợ thiếu/chưa xác minh không thành0; stale cần đọc/tính/xác nhận lại; retry không ghi/chi lặp. D/C/F đã ghi không tự tính lại từ nợ hôm nay hoặc áp ngược vào hồ sơ cũ. Các bảng/test lịch sử giữ nguyên ID/status/evidence, không chứng minh debt-first đã chạy.

Kiến trúc Laravel–Vue–Flutter, scope CRM quản lý, Admin nhập/điều chỉnh kho, nhân viên một sạp và bỏ điều chuyển giữ nguyên. SPA/Inertia, phiên bản/UI kit/auth/deploy chưa được chốt ở hạng mục này.

## Database và source ngoài phạm vi

Chỉ sửa Markdown, không chạy ứng dụng/API/browser/database hoặc migration/seed/test ghi dữ liệu. Database ứng dụng không thay đổi bởi hạng mục này; không backup SQL/manifest hoặc dọn backup cũ theo Agent.md. Trước thay đổi đã lưu fingerprint 154 file source/UI/JSON/asset đang sửa hoặc chưa tracked trong worktree để đối chiếu giữ nguyên; chỉ stage tài liệu thuộc hạng mục khi hoàn tất. Không khảo sát hoặc tự duyệt/chi/sửa dữ liệu nghiệp vụ cũ.
