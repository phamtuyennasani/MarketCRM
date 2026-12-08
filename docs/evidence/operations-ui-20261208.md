# Báo cáo vận hành — source và router

Ngày 08/12/2026. Đọc mới đủ sáu metadata/HTML bằng MCP Stitch, nguồn không thay đổi so với bản chuẩn bị. [Manifest raw SHA256](../design/stitch-source/operations-20261208.manifest.json) và [đặc tả triển khai](../design/operations-20261208.md). Toàn nhóm Báo cáo15frame đã có source; checklist source khác checklist nghiệm thu hình ảnh.

| Màn | Source và router | QA native và ảnh mới |
| --- | --- | --- |
| ST-057 · Tổng quan | [x] | [ ] |
| ST-058 · Bán hàng | [x] | [ ] |
| ST-059 · Tồn kho | [x] | [ ] |
| ST-048 · Giá vốn & Lãi gộp | [x] | [ ] |
| ST-060 · Hao hụt | [x] | [ ] |
| ST-061 · Điều chuyển cũ | [x] | [ ] |

## Đã kiểm

- [x] `npm run ui:check`: Vue/TypeScript và build đạt,1124modules, entry494,34kB. Worktree có WIP Sản phẩm riêng; kết quả build không chứng nhận các thay đổi ngoài commit.
- [x] **46/46 kiểm tra đạt**,0lỗi: `reports-operations`, `reports-financial`, `crm-router`, `handoffs` bằng `node --test --test-concurrency=1`. Sau lượt35kiểm tra ban đầu, đã tách bảng vốn9cột và sửa bộ chọn lô đến/đi; chạy lại đủ46đạt.
- [x] Sáu route render cấu trúc thật, sidebar ST-033, SSR có KPI/bảng riêng; panel kho và lịch sử chỉ đọc, URL lỗi không tự mở lô/chứng từ khác.
- [x] Golden fixture:18đơn duy nhất/245kg/4,55triệu doanh thu/2,94triệu vốn/1,61triệu lãi;314kg tồn/274SELLABLE/40HOLD;10kg hao sạp và4kg hao vận chuyển cũ; lịch sử gửi180/nhận165/trả5/thiếu10/đang đi0kg.
- [x] Bộ lọc bán và kho độc lập; mốc lượng và mốc giá độc lập; prefix đúng tại mốc; tồn đầu ghi sổ/bán đảo/bù kiểm kê/chuyển tình trạng/điều chuyển cũ khớp tồn cuối. Giá0,4số lẻ, phiên cùng timestamp và giá trống có kiểm riêng.
- [x] Quyền giá vốn được loại khỏi cột/KPI/chứng từ/vector nguồn khi thiếu quyền; lịch sử điều chuyển đòi quyền hai đầu. Số tiền BigInt, không dùng float cho tính vốn.
- [x] CSV23dòng dù trang chỉ hiện8; thay page/detail giữ capture; đổi giá liên quan làm snapshot stale, giá tương lai không làm stale; mất quyền chặn xuất.
- [x] Audit component/catalog: **71/91** source, **20** pending, **0** nghiệm thu toàn frame. Không chuyển tick lịch sử thành nghiệm thu vòng mới.
- [x] CSS Inter riêng, header trắng/bảng dense/sticky cột đầu theo nguồn; select tìm kiếm, lịch thư viện, biểu đồ transition transform và reduced-motion có source. Đây là kiểm source, không thay QA thao tác thật.

## Phần còn chờ

- [ ] Computer Use thấy hai cửa sổ Chrome nhưng `getApp` dừng vì không xác định được URL đủ chắc chắn để thực thi chính sách. Đã dừng toàn bộ CUA lượt này; không thử đường vòng. Không chụp được6cặp ảnh mới. Chín màn Tài chính của lượt trước cũng còn chờ QA native.
- [ ] Chưa kiểm trực tiếp desktop rộng/hẹp, cuộn/sticky, mọi select/date/dialog, keyboard/focus, Back/Reload, tải CSV và reduced motion trên trình duyệt cho nhóm mới.
- [ ] Chưa chứng nhận giống100% mọi frame. Khác biệt có chủ đích theo KH: Inter thay monospace, ngày ca thay kỳ; mốc không áp dụng bị khóa. Dữ liệu tiến độ được suy từ event, bảng vốn tách đúng9cột; giá/null và chứng từ phải nhất quán dù snapshot minh họa nguồn có giới hạn.
- [ ] Nút nguồn thiếu giá chỉ mở trạng thái nguồn tại mốc; chưa có writer nhập giá gắn cùng lô của fixture báo cáo. Các nguồn bán/kho của prototype là lát cắt độc lập, không khẳng định đối soát toàn hệ thống thực.

MCP không trả screenshot asset; HTML/cache chỉ phục vụ đối chiếu sau, không gọi là ảnh canvas Stitch hoặc bằng chứng browser. Raw HTML giữ whitespace để bảo toàn SHA256, không áp whitespace cleanup lên các file nguồn thiết kế.

Database không truy cập/không thay đổi; không backend/API/SQL backup. Chỉ stage source báo cáo, test, nguồn thiết kế/checklist của mốc này; giữ WIP Inertia/Sản phẩm ngoài phạm vi. Mục tiêu toàn CRM vẫn đang thực hiện, còn20màn chưa triển khai và QA chưa hoàn tất.
