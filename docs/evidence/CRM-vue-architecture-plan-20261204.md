# Cập nhật plan Laravel–Vue–Flutter và trả/hoàn chờ KH

Ngày 04/12/2026, baseline Git `19b8b53968bff2550ae651ba2595aff7cda4d4de`, nhánh `main`.

## Yêu cầu và kết quả tài liệu

Người dùng xác nhận Laravel backend, Vue.js CRM, Flutter mobile; trả hàng/hoàn tiền đợi KH chốt. Đã lập [kiến trúc đích](../architecture-laravel-vue-flutter.md) và sáu giai đoạn VUE-01–VUE-06; [hồ sơ trả/hoàn](../crm-counter-returns.md) chuyển toàn bộ luồng sang CHO_KH_CHOT. Không mặc định phương án Admin duyệt, nhân viên xử lý ngay, F/C thủ công, cấn nợ trước hoặc phân bổ thanh toán theo đơn. Chờ actor/kênh/duyệt, nhận trả một phần, tiền/nợ, thời điểm ghi kho/doanh thu/quỹ và trạng thái.

Plan nghiệp vụ/kỹ thuật/UI, đặc tả Laravel, Agent/README/prompt, DESIGN/brief, ma trận/phạm vi Admin/sạp độc lập, hướng dẫn UI, nghiệm thu/rủi ro và tiến độ được cập nhật đồng bộ. Source Livewire/Blade/Flux và bằng chứng cũ được phân loại legacy; giữ để khảo sát/chuyển tiếp, không tính là Vue đã hoàn thành. Bước tiếp theo là quyết định tích hợp/auth/contract và review thiết kế, không tự khôi phục công việc source UI đã dừng.

Giữ các nghiệp vụ Admin đã chốt và bỏ điều chuyển giữa sạp. Không tự reset, migrate, duyệt, chi, zero, đóng hoặc xóa dữ liệu/chứng từ lịch sử; cập nhật tài liệu không tuyên bố runtime đã thay đổi.

## Đối chiếu source chỉ đọc

Đọc package metadata hiện có và cấu trúc source: backend Laravel có Livewire/Blade/Flux, `backend/package.json` chưa có dependency Vue tại mốc này. Không cài/gỡ package, thay lock/config hoặc source. Chưa chọn SPA/API hay Inertia, phiên bản/UI kit, cấu trúc repository/deploy, auth CRM hoặc bộ công cụ frontend. Laravel vẫn giữ domain và mọi kiểm quyền; hợp đồng Office/auth/CSRF phải thiết kế theo lựa chọn tích hợp, không dùng cookie CRM thay token AuthDevice mobile hoặc tạo device token giả cho Admin.

## Kiểm tra tài liệu

Kiểm tĩnh thực chạy trên 19 tài liệu Markdown của hạng mục:

| Kiểm tra | Kết quả |
|---|---|
| Checklist B so với baseline Git | PASS: 278 ID đúng thứ tự/trạng thái, 210 tick; chỉ cập nhật diễn đạt phạm vi |
| Flutter B20–B25 | PASS: giữ 68 mục, 0 tick |
| Checklist RW so với baseline Git | PASS: nguyên văn 46 dòng đúng thứ tự/trạng thái, 13 tick |
| Nghiệm thu trong plan nghiệp vụ và docs/acceptance.md | PASS: mỗi file nguyên văn 149 dòng mã/status/evidence lịch sử |
| Mapping R trong plan nghiệp vụ và báo cáo rủi ro | PASS: mỗi file nguyên văn 18 dòng lịch sử |
| Liên kết nội bộ | PASS: 624 liên kết tới file/thư mục tồn tại và 14 anchor Markdown hợp lệ |
| git diff --check | PASS trên toàn bộ tài liệu thuộc hạng mục |

Các review chéo tập trung trạng thái trả/hoàn, ranh giới Laravel–Vue–Flutter, auth và chỉ dẫn legacy. Đã sửa các điểm tìm thấy: auth/repo cũ không mặc định cho Vue, các đoạn trả/hoàn ngoài bảng lịch sử không là policy triển khai và NT09/ca ghép payout không còn là gate hiện hành. Đây không phải kết quả test runtime/API/UI/Flutter; không chạy lại suite ứng dụng cho thay đổi chỉ có tài liệu.

## Giới hạn và database

Hạng mục chỉ sửa Markdown, không gọi ứng dụng/API/browser/database, không chạy migration/seed hoặc test ghi dữ liệu. Không xác minh dữ liệu nghiệp vụ đang có hoặc runtime đã chặn writer cũ. Database ứng dụng nguồn không thay đổi bởi hạng mục này; theo Agent.md không tạo SQL/manifest mới hoặc dọn backup cũ. Thay đổi source/UI/JSON đang có trong worktree từ đợt trước được giữ ngoài commit này.
