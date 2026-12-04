# Cập nhật plan nghiệp vụ Admin CRM — 04/12/2026

## Căn cứ

Tại checkpoint `e57ba775eea19256e5d2131e44bfdc59b3692295`, người dùng liệt kê nghiệp vụ Admin và xác nhận bằng câu trả lời: **Admin được nhập kho trực tiếp**. Phạm vi mới tại [crm-admin-scope.md](../crm-admin-scope.md) và [ma trận](../crm-office-workflow.md) thay quy tắc cấm toàn bộ nhận hàng web của đợt trước. Hạng mục này chỉ sửa plan/tài liệu, không triển khai UI hoặc backend mới.

## Nội dung đã thống nhất

- Admin quản lý sạp, sản phẩm, nhà cung cấp, nhân viên và khách sỉ; nhân viên/trưởng sạp có một sạp hiện hành, Admin quản lý các sạp toàn hệ thống trong quyền. Bốn sạp là dữ liệu ban đầu, không giới hạn tạo sạp.
- Admin tạo và xác nhận nhập kho trực tiếp, quản lý giá vốn/giá bán dự kiến từng sản phẩm/lô; phiếu đã ghi phải chống lặp và chống nhận trùng giữa CRM–Flutter.
- Admin điều chỉnh tồn tăng/giảm bằng phiếu có số trước/sau/chênh lệch, sạp/sản phẩm/lô/trạng thái, actor/thời gian, lý do và ghi chú; ghi ledger/balance nguyên tử, giữ lịch sử.
- CRM xem thống kê sản phẩm/đơn/dòng tiền, hồ sơ khách sỉ và sổ ghi/trả nợ/số còn lại; giữ phân biệt tiền hàng, tiền thực thu, nợ và điều chỉnh.
- Giữ bán/thu tiền khách, chi hoàn, kiểm kê thực tế tại sạp và mở/chốt ca trên Flutter. Ngoại lệ nhập/điều chỉnh Admin không mở các lệnh đó trên web.

## Đối chiếu source chỉ đọc

`User::sites()` dùng BelongsToMany; `user_sites` và IdentityAdministration hiện cho 0–n phân công, chưa thực thi quy tắc một sạp cho nhân viên. Admin đang có nhiều membership, nên không thể thêm unique user trên toàn bộ bảng mà không phân biệt loại người dùng/lịch sử.

`Purchasing/ReceiveForm` đang dùng guard field-only. Cần chuyển sang kiểm đúng actor/action cho Admin nhập kho mà không mở nhận web cho nhân viên, không bỏ kiểm quyền API hoặc chống trùng.

InventoryAdjustment hiện có stock_count/line nguồn và CountPostingSourceProof gắn COUNTING/POSTING chốt ca; chưa phải điều chỉnh Admin độc lập. Khi triển khai phải thiết kế nguồn/kỳ ghi sổ/schema/action/ledger/classification/report/source links/reconcile phù hợp, không bỏ source proof hoặc dùng ca giả. Kết quả này là audit source, không phải kiểm database/runtime.

## Kiểm tra và trạng thái

Kết quả thực chạy bằng Python stdlib/đối chiếu `git show HEAD:<file>` và Git, sau khi tích hợp 14 tài liệu:

| Kiểm tra | Kết quả |
|---|---|
| Toàn bộ IDs, thứ tự và trạng thái checkbox | B giữ 210/278, RW 13/46, Flutter 0/68; không đổi tick |
| Bảng nghiệp vụ plan gốc và bảng nghiệm thu | Giữ nguyên toàn bộ 149 dòng ở mỗi bảng, gồm nội dung/trạng thái/bằng chứng |
| Rủi ro lịch sử | Giữ nguyên toàn bộ 18 dòng R-001–R-018 |
| Liên kết file nội bộ | 512 liên kết, 0 đích thiếu; liên kết heading mới đến tiêu chí Admin được kiểm tồn tại |
| `git diff --check` | PASS |
| Review chéo | Đã đóng hai phát hiện: đánh dấu mô hình plan/shift/kiểm kê cũ là baseline cần mở rộng cho context quản lý; sửa công thức tổng kho, mốc tồn, kỳ và công nợ sang mọi sạp trong scope, giữ số 4 cho dữ liệu ban đầu/ví dụ |

Không có kết quả test runtime mới trong hạng mục này. Các kiểm tra trên chứng minh tính nhất quán tài liệu, không chứng minh yêu cầu Admin mới đã được triển khai.

Không gọi ứng dụng/API/browser hoặc database nguồn; không thay schema/dữ liệu, không tạo SQL và không xóa backup cũ. Không commit các thay đổi UI đang dở trong worktree. Các yêu cầu mới đang chờ triển khai và kiểm chứng đúng kênh.
