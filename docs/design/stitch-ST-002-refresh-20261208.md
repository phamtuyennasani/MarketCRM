# ST-002 — danh sách phiếu nhập theo Stitch mới ngày 08/12/2026

Nguồn KH yêu cầu làm lại: project `12100456644064816762`, frame Sáng **CRM Admin · Kế hoạch & Danh sách phiếu nhập**, `node_15445459965038870615`, 1440×1024. Đọc lại qua `get_screen` và `download_file` ngày 08/12/2026. [HTML xuất nguyên bản](stitch-source/purchase-list-20261208.html). MCP trả screenshot rỗng; ảnh nguồn nếu có sẽ ghi rõ là render HTML xuất MCP, không phải ảnh screenshot API.

## Bố cục mới thay checkpoint chín cột

- H1, mô tả nhiều sản phẩm/nhiều NCC và hai CTA theo bản mới. CTA dùng router thực đến ST-009/ST-011, màn chưa dựng vẫn có trang chờ riêng.
- Bốn KPI trắng/phẳng: Kế hoạch nháp, Chờ sạp nhận, Đã nhận & Nhập trực tiếp, Nhận thiếu cần đóng. Padding16/radius16, nhãn12/16, số18/24; bỏ icon, nền tint, viền trên và caption của phiên bản cũ.
- Card danh sách padding16/gap12. Search khoảng288px, hai select có tìm kiếm và arrow về phải. KPI/filter/count dựa toàn kết quả, không chỉ trang hiện tại.
- Bảy cột đúng nguồn: **Mã phiếu & Lần giao | NCC theo mặt hàng | Sạp nhận | Dự kiến / Nhận | Chốt cước | Trạng thái phiếu | Thao tác**. Header px6/py8, hàng px6/py12; tên NCC tóm tắt hai tên, title chứa danh sách đầy đủ. Khối lượng tối đa3lẻ, bỏ số0 lẻ thừa theo mẫu.
- Cước Vốn/Bán xếp dọc, gồm trạng thái và số dòng đã chốt/tổng dòng. Nền xám khi0, vàng khi chốt một phần, xanh khi đủ. Đếm cờ từng dòng, không suy từ giá vốn/bán; giữ fallback cờ phiếu cho fixture cũ chưa có cờ dòng. Dòng mới luôn chưa chốt, sửa giá không đổi cước.
- Năm phiếu/trang và nút số1/2/3, prev/next chỉ icon. Có aria-current, disabled, lọc trả về trang1, xóa cap trang còn hợp lệ.
- CSS riêng `purchase-list.css` giới hạn `.st-purchase-list`, không kéo thay đổi sang form tạo/chi tiết. Inter cả số theo chỉ đạo KH, full width desktop; bảng cuộn riêng khi thiếu chỗ, không bó rộng trang theo frame.

## Hành vi được giữ

Nguồn mới ghi Nháp/Đã nhận hàng; trạng thái nghiệp vụ vẫn giữ5 loại KH chốt: Nháp chưa áp dụng, Chờ sạp nhận, Nhập trực tiếp, Nhận thiếu, Đã nhận đủ. Badge danh sách dùng nhãn ngắn theo mẫu, title đầy đủ; bộ lọc phân biệt5 loại.

Nháp có **Sửa / Phát hành**, đi đúng chi tiết theo mã và hỗ trợ xác nhận phát hành vào state phiên. Không tạo nhầm phiếu mới. Nhận thiếu có **Đóng thiếu** vào đúng panel theo mã; đóng rồi bỏ lệnh và giữ lượng thiếu để đối soát. Các phiếu còn lại có **Xem chi tiết**. Mã phiếu luôn là link chi tiết. Thêm icon xóa có xác nhận ở Nháp/Chờ sạp nhận để giữ yêu cầu KH trước đó; Direct/đã nhận/nhận thiếu không có nút xóa hoặc sửa cấu trúc. Đây là bổ sung có chủ ý so với một CTA trong frame.

Fixture14 phiếu giữ số lượng chứng từ, KPI2/4/7/1 và lượng của các phiếu; bộ3dòng hiện có được giữ, nên số NCC/sản phẩm/tiến độ cước có thể khác dữ liệu chữ của frame. Bổ sung cờ cước mỗi dòng để minh họa chốt một phần. Không gắn số2/2 cứng của bản vẽ vào dữ liệu3dòng.

## Kiểm chứng

Build/typecheck và 26 test dữ liệu/guard/router/render đạt ở checkpoint. Kiểm thêm cước theo dòng, tách giá/cước, thêm dòng chưa chốt, phát hành đúng phiếu/không nhận hàng/chặn phát hành lần hai. Browser/ảnh đối chiếu ghi riêng khi thực hiện, chưa dùng source để tick nghiệm thu toàn ST-002.

Chỉ frontend dữ liệu phiên; refresh khôi phục fixture. Không API/backend/database, không backup SQL; không sửa WIP khác.



Ngày08/12, KH yêu cầu tăng khoảng cách Dự kiến/Nhận–Chốt cước: số lượng padding phải24px, cước padding trái20px (khoảng cách nội dung44px), cột cước16% thay14%; mã/NCC nhường mỗi cột1%. Áp dụng cả header và body để giữ đường căn. Đã quan sát giao diện desktop và mở bộ lọc trạng thái; [ảnh CRM](../evidence/assets/ST-002-refresh-20261208/crm-list.jpg) chụp trước chỉnh khoảng cách. Chrome báo có thao tác người dùng, nên chưa xác nhận nhập lọc/phân trang hoặc chụp được ảnh nguồn đối chiếu. Không dùng ảnh cũ để nghiệm thu khoảng cách mới.
