# Hệ thiết kế giao diện CRM

Phong cách: Soft Minimalism, xanh lá/sage, dành cho người quản lý sạp chợ. Phạm vi triển khai và trạng thái nằm tại [plan UI00–UI16](../PLAN_REFACTOR_GIAO_DIEN_CRM.md).

## Nền tảng

Giữ Flux/Livewire, font Instrument Sans tự host và icon Heroicons hiện có. Token của vùng làm việc nằm trong `resources/css/design-tokens.css`, giới hạn bằng `.crm-app`; `crm.css` chứa khung ứng dụng, control và các kiểu trình bày nghiệp vụ. Auth và fallback lỗi tiếp tục hoạt động độc lập.

Nền chính `--crm-page`, panel `--crm-surface`, sidebar `--crm-sage`, nhấn nhẹ `--crm-soft`; chữ `--crm-ink`/`--crm-muted`; viền trang trí `--crm-line`, viền control `--crm-control-line`; CTA `--crm-accent` và chữ `--crm-on-accent`. Theme tối ghi đè vai trò tương ứng. Đỏ/vàng chỉ mang ý nghĩa nguy hiểm/cảnh báo, không dùng để trang trí. `scripts/ui/check-contrast.py` đo các cặp token chữ/control/focus; cần kiểm thêm trạng thái thực sau render.

Control bo10px, section14px, spacing4/8/12/16/24/32/48px. H1 khoảng25–30px, nội dung14–16px, input điện thoại16px; dữ liệu tiền/kg dùng tabular figures và formatter hiện hành. Trang dùng hết vùng làm việc, form đơn giản có thể giới hạn800px; auth420px. Hạn chế panel lồng panel.

## Component trình bày

| Component | API | Lưu ý |
|---|---|---|
| `x-crm.page-header` | title, description; slot context/actions | Một h1, hành động chính đi cùng tiêu đề |
| `x-crm.section` | title, description; slot actions | Nhóm nghiệp vụ có ý nghĩa; không áp lên từng trường |
| `x-crm.table` | label; slot thead/tbody | Wrapper cuộn ngang riêng, chuyển tiếp attribute lên vùng cuộn |
| `x-crm.status-badge` | tone neutral/success/warning/danger | Trạng thái bằng chữ, không chỉ màu |
| `x-crm.empty-state` | title, description, icon | Dữ liệu rỗng thực tế; hành động chỉ khi có quyền |
| `x-crm.notice` | tone; slot nội dung | role alert cho lỗi, status cho thông tin; attribute caller có thể ghi đè |
| `x-crm.form-actions` | slot | Giữ nguyên nút Flux, wire action, disabled/pending |

Component bổ sung khi có consumer thực. Không đưa logic đọc dữ liệu, tính tổng, quyền hoặc điều khiển giao dịch vào component trình bày.

## Hợp đồng tương tác

Giữ tên trường, wire binding/action/key, Alpine events, dirty/pending marker, route, Dusk selector. `scripts/ui/check-bindings.py` đối chiếu các hook source với baseline; kết quả này không thay cho test nghiệp vụ. Nếu cần đổi hook, phải có phân tích consumer, lý do và test riêng.

CRM mặc định xem tổng các sạp trong quyền; bộ lọc Sạp giới hạn dữ liệu tại từng trang. Không có bộ chọn sạp chung trên header/sidebar. Lệnh ghi chọn sạp trong biểu mẫu hoặc lấy từ chứng từ nguồn. Preview stale/pending không được gộp thành trạng thái tải chung. Xác nhận phải cho thấy sạp, ca và tổng kg/tiền đang ghi. Chứng từ thành công có mã và đường dẫn; lỗi chưa rõ kết quả giữ request key/payload.

| Thuật ngữ hiển thị | Ý nghĩa giữ nguyên |
|---|---|
| Sạp của chứng từ | Ngữ cảnh cục bộ của lệnh ghi, giữ cùng nội dung đã kiểm tra/request key khi đang chờ kết quả |
| Sạp trong bộ lọc | Phạm vi dữ liệu đọc tại trang; không đổi ngữ cảnh chứng từ đang xử lý |
| Điểm / ca tại điểm | Nhãn nghiệp vụ hiện hành của site và shift; giữ trong chứng từ và menu |
| Kỳ ca toàn chợ | Business period chung; khác ca đang mở ở từng điểm |
| Kho và tiền / Chỉ kho | Operating mode hiện hành, không suy từ quyền xem báo cáo |

Chưa thay đồng loạt nhãn Điểm thành Sạp trong nghiệp vụ. Skip-link đến main, focus được chuyển vào main sau điều hướng Livewire được chấp nhận; điều hướng hủy hoặc history giữ hành vi hiện hành. Drawer dùng Flux; không tạo cơ chế overlay thứ hai.

## Kiểm tra

Tối thiểu sáng/tối, keyboard/focus, native input, bảng dài và thông báo lỗi; body không tràn ngang, bảng cuộn trong wrapper. Phân biệt controls disabled/loading với quyền bị chặn. Theme đổi màu không thay dữ liệu trong snapshot; không thêm polling/truy vấn để trang trí.
