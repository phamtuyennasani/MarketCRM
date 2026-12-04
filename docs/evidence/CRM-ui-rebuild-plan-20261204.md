# Bằng chứng lập kế hoạch viết lại giao diện CRM

Ngày 04/12/2026, múi giờ Asia/Ho_Chi_Minh. Source được audit: `c1e98e1ded3b4839b057d9f5f1318d0ea554c5bf`. Phạm vi của mốc này là **lập kế hoạch và tài liệu thiết kế**, chưa triển khai giao diện.

## Yêu cầu và quyết định

Người dùng yêu cầu CRM hiện đại, chuyên nghiệp; viết lại toàn bộ frontend thay vì chỉ sửa CSS, dùng Hallmark hoặc skill thiết kế hiện đại. Sau câu hỏi tùy chọn, người dùng chọn **“Sáng, tinh gọn, xanh trầm (đề xuất)”**. CRM tiếp tục là hệ quản lý văn phòng; bán hàng và tác nghiệp tại sạp qua Flutter/API.

Đã đọc `Agent.md`, ma trận phân luồng, plan UI cũ, source CSS/layout/view, dependency và hạ tầng browser. Skill đã đọc: Hallmark v2.0.0 cùng app-screen/redesign/craft/theme; `redesign-existing-projects` để audit. Đối chiếu `design-taste-frontend` v2 cho thấy skill này tự loại dashboard/data table khỏi phạm vi; không dùng quy tắc landing page của nó cho CRM. Yêu cầu viết lại của người dùng ưu tiên hơn hướng sửa từng phần của skill audit.

Hallmark pre-flight được lưu ở [`.hallmark/preflight.json`](../../.hallmark/preflight.json). Đã chạy `node <hallmark>/scripts/theme.mjs deal --genre modern-minimal --prompt <brief văn phòng>` và xem cả ba ảnh local Dusk/Coral/Sport. Chọn tính tiết chế/sáng của Coral làm tham chiếu chất liệu, giữ anchor xanh MarketCRM và cấu trúc ứng dụng riêng; không scaffold hoặc tạo CSS/theme ứng dụng.

## Đầu ra

- [Plan RW00–RW11](../../PLAN_VIET_LAI_GIAO_DIEN_CRM.md): 46 mục với audit/plan/brief đã xong 3 mục; 0 màn UI mới được triển khai.
- [Design brief](../crm-ui-rebuild/design-brief.md): shell/IA, density, token ứng viên, 5 màn mẫu, component contract và state.
- [Inventory](../crm-ui-rebuild/inventory.json): 147 GET, 160 Blade/103 livewire Blade; route/view có wave phụ trách và hash source.
- Plan UI cũ được đánh dấu lịch sử; plan kỹ thuật, prompt, tiến độ và hướng dẫn giao diện được thêm điểm tiếp tục cho yêu cầu mới. Không sửa các checkbox B01–B25.

Inventory route tái sử dụng metadata từ `CRM-ui-refactor-inventory-20261204.json`, source revision `0d207df760cbf1b8343c3d2402a7107d1c2f4f89`. Đã dùng `git diff --exit-code <revision> -- backend/routes backend/config/fortify.php backend/app/Providers/FortifyServiceProvider.php` để xác nhận các file đăng ký tương ứng không đổi. Không gọi Artisan/ứng dụng để thu lại router. Các feature/mode/quyền/state runtime vẫn phải xác minh tại RW00.03–05.

Phân loại source: 23 mẫu URL field-only bị chặn, 2 mẫu hỗn hợp theo decision, 112 mẫu còn lại ở nhóm UI/auth có kiểm quyền/ngữ cảnh, 8 resource private, 1 JSON hỗ trợ, 1 redirect. Không suy ra 112 màn văn phòng độc lập hoặc đang bật trên mọi môi trường. Decision cash-count chỉ approve/return; handover line chỉ resolve. Kiểm thử runtime không nằm trong mốc lập kế hoạch.

## Kiểm tra kế hoạch

Kết quả định lượng và hash tài liệu nằm trong [checks JSON](assets/CRM-ui-rebuild-plan-checks-20261204.json). Kiểm tra bằng Python/JSON/source/Git, không boot ứng dụng:

1. JSON parse; tổng kind/channel/wave bằng 147; route name không trùng; tất cả route có phase hợp lệ.
2. Đếm lại Blade từ filesystem, so tên/hash với inventory; 160 tổng, 103 livewire.
3. So metadata route với inventory gốc và hash file đăng ký; giữ URI, action, constraint, middleware.
4. Kiểm mã RW00–RW11 và checkbox RW duy nhất, 3/46; checklist B giữ 210/278.
5. Kiểm local Markdown link trong tài liệu mới và tham chiếu mới; `git diff --check`.
6. Diff chỉ có tài liệu/metadata, không có file runtime/test/schema/dependency hoặc SQL thay đổi.

Hai lượt review agent độc lập đã rà phạm vi module/kiến trúc. Đã bổ sung thao tác kế hoạch nhập **sao chép** và **đóng phần còn thiếu** từ source; giữ đủ quản lý được phép bên cạnh các lệnh thực nhận bị chặn. Review inventory được ghi cùng kết quả cuối, không coi review source là browser/API PASS.

## Giới hạn và điểm tiếp tục

Chưa chạy build, Pint, PHPStan, PHPUnit/Dusk hoặc sloplint/render trong lượt này vì không có UI/runtime thay đổi. Không tái sử dụng kết quả 280 Feature/API/38 browser của commit phân luồng làm kết quả cho frontend mới. Ảnh đã xem là ảnh lịch sử được ghi rõ nguồn gốc, không thay ảnh baseline hiện hành.

Chưa có mockup chi tiết, `DESIGN.md` khóa, component mới hoặc giao diện Flutter. **Tiếp theo RW00.03** khi triển khai UI; vẫn cần thiết kế và review 5 pilot trước khi nhân rộng. CI/deploy chưa chạy; không hứa thời hạn khi chưa mở rộng inventory và kiểm mẫu.

Không gọi web nguồn, không query/ghi DB, không migrate/seed/restore và không khởi động sandbox. Công việc này không thay schema/dữ liệu ứng dụng, do đó không tạo SQL mới hoặc dọn backup cũ. Kết luận này dựa trên phạm vi thao tác không chạm database, không phải một lượt fingerprint DB mới.
