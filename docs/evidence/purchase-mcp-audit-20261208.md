# Rà soát các giao diện còn lại — Kế hoạch và phiếu nhập

Ngày 08/12/2026. Lượt này đọc lại danh sách màn, metadata và HTML trực tiếp bằng MCP Stitch. Có đúng **7 frame Sáng** thuộc nhóm; cả 7 đã có component và router. Không có màn Sáng mới hoặc nguồn thiết kế thay đổi để triển khai bổ sung. SHA256 `trimEnd` của cả 7 HTML khớp lượt trước: [manifest mới](../design/stitch-source/purchase-mcp-audit-20261208.manifest.json), [manifest đối chiếu](../design/stitch-source/purchase-history-20261208.manifest.json).

| Tên màn | UI và router | URL |
| --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] | `/purchase-plans` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] | `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] | `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] | `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] | `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] | `/purchase-plans/receive/review?code=…` |
| ST-003 · Chờ chốt giá phiếu nhập | [x] | `/lot-costs?code=…` |

Các checkbox trên xác nhận đã có giao diện/router, không chứng nhận giống 100% mọi trạng thái. Không sửa lại source hoặc cộng thêm số màn khi thiết kế và triển khai hiện tại đã có đủ. Giữ công việc Báo cáo/Sản phẩm/Inertia đang dở ngoài phạm vi commit này.

## Kiểm tra lại

- [x] MCP: đọc mới đủ 7 nguồn, so SHA256, không có frame Sáng còn thiếu trong nhóm.
- [x] Vue/TypeScript và production build: `npm run ui:check` đạt trong worktree hiện tại, 1124 modules. Build bao gồm cả source Báo cáo đang dở; không đồng nghĩa phần đó đã được nghiệm thu hoặc đưa vào commit này.
- [x] **49/49 kiểm tra đạt**, 0 lỗi: `purchase-plans`, `purchase-flow`, `purchase-pricing`, `purchase-result-context`, `purchase-price-input`, `purchase-pricing-context`, `purchase-history`, `crm-router`, chạy bằng `node --test --test-concurrency=1`. Bao gồm đủ 5 trạng thái; sửa/xóa trước nhận; khóa cấu trúc sau nhận; nhiều NCC; nhận bù/đóng thiếu; phân biệt giá trống và 0; chốt giá theo phạm vi; lịch sử đúng chứng từ; URL trực tiếp và Back/Forward.
- [ ] QA trình duyệt và ảnh đối chiếu mới: Computer Use đã dừng lượt này vì không xác định được URL Chrome đủ chắc chắn để thực thi chính sách. Không tiếp tục thao tác trình duyệt, không tạo ảnh thay thế hoặc tuyên bố có ảnh mới.

[Ảnh đối chiếu đủ 7 màn từ lượt trước](purchase-complete-20261208.md), [tạo/Direct/chốt giá nhiều NCC](purchase-remaining-20261208.md), [bộ lọc và router](purchase-routing-20261208.md), [lịch sử thực nhận và ảnh mới gần nhất](purchase-history-20261208.md) là bằng chứng lịch sử, không phải QA mới của lượt này. Các khác biệt và phạm vi chưa nghiệm thu tại những tài liệu đó vẫn giữ nguyên.

Không gọi backend/API, không truy cập hoặc thay database; không backup/dọn SQL.
