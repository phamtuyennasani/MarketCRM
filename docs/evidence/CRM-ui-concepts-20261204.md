# Demo ảnh giao diện CRM, 04/12/2026

Source trước khi tạo concept: `8b3bebf916615ee1278adfd74529ded60a82e3b8`. Yêu cầu người dùng: tạo vài ảnh demo để xem phù hợp trước khi triển khai.

Đã tạo **3 ảnh riêng** bằng built-in `image_gen`: tổng quan quản lý, bảng tồn kho và duyệt kiểm kê. Áp brief sáng/tinh gọn/xanh trầm, ranh giới văn phòng/Flutter và skill `imagegen`. Không dùng CLI/API key, không chỉnh ảnh bằng code và không dựng UI ứng dụng trong lượt này.

[Xem toàn bộ ảnh](../crm-ui-rebuild/concepts/20261204/README.md), [prompt](../crm-ui-rebuild/concepts/20261204/prompts.json), [manifest](../crm-ui-rebuild/concepts/20261204/manifest.json).

## Kiểm tra đã thực hiện

- Xem cả ba kết quả do image tool trả về: toàn màn desktop, tiếng Việt và nhãn dữ liệu minh họa; cùng hệ màu, shell và ngôn ngữ hình ảnh.
- Đối chiếu cơ bản ranh giới kênh: không có global site picker, bán/thu tiền, nhập số cân, upload kiểm đếm hoặc mở/chốt ca. Sạp trong filter trang hoặc metadata hồ sơ; panel kiểm kê là ý kiến/quyết định quản lý.
- Kiểm PNG header, kích thước **1568×1003** từng ảnh và SHA-256 sau copy; bản gốc ở vùng generated images được giữ nguyên.
- Kiểm tổng số minh họa trong dashboard/bảng tồn/kiểm kê, JSON parse, local link và `git diff --check`. Review agent độc lập chỉ là visual/source review, không thay test ứng dụng.

Copy, icon, canh cột và định dạng bằng chứng trong ảnh vẫn cần tinh chỉnh khi triển khai. Dòng PDF của ảnh kiểm kê là minh họa layout, không thay hợp đồng upload hiện có. Không coi ảnh raster là pixel spec hoặc các control trong ảnh đã hoạt động.

## Tiến độ và giới hạn

Chưa có phản hồi chấp thuận thiết kế từ người dùng. Checklist RW **3/46** giữ nguyên; RW01.02 còn thiếu hai họ màn mẫu và các state/breakpoint/review. Chưa khóa `DESIGN.md`, chưa code giao diện hoặc chạy build/PHPUnit/browser/sloplint cho UI mới.

Không boot/call web ứng dụng, không query hoặc ghi database; không sửa runtime/test/dependency/schema. Không backup SQL hoặc dọn bản cũ. B01–B25 vẫn **210/278**, Flutter **0/68**. Lưu mốc bằng commit/push theo `Agent.md`.
