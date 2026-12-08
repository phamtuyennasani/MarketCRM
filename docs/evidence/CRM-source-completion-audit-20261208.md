# Đối chiếu phạm vi mục tiêu CRM sau khi đủ source

Mục tiêu giữ nguyên: **check trên stich các màn hình CRM nào chưa làm thì triển khai và nối router.** Phạm vi theo KH: frame Stitch đã duyệt, UI-only Sáng desktop full width, Inter, sidebar/header dùng chung, router URL gốc, control có CSS/search/date library/animation; có checklist và ảnh đối chiếu trước khi nghiệm thu toàn màn. Đăng nhập/quên/đặt lại mật khẩu đã có, Tối/mobile làm sau.

## Kiểm nguồn và triển khai

| Yêu cầu | Bằng chứng đã kiểm | Trạng thái |
| --- | --- | --- |
| Kiểm kê trực tiếp MCP Stitch | `list_screens` mới:244screen;91CRM Sáng/89Tối; tên/resource khớp catalog. Bốn frame cuối được tải HTML mới, kiểm raw SHA256 và cache. | Đạt theo lượt kiểm này |
| Danh sách Tên–checklist, không lấy tick lịch sử làm nghiệm thu mới | [Danh sách hiện tại](../../DANH_SACH_CRM_HIEN_TAI.md),91dòng source riêng và checkbox nghiệm thu trống | Đạt theo source |
| Có component thật cho mọi route Sáng trong catalog | [Audit thực thi import từng component](CRM-current-ui-audit-20261208.json):91/91source,0PendingScreen trong catalog; fallback URL lạ vẫn riêng | Đạt theo source |
| Nối router và sidebar, URL không có `/crm` | [Danh mục URL](../crm-frontend-routes.md); full frontend268/268 gồm router/Back/Forward/context; bốn route cuối dùng Cutover và parent ST-031 | Đạt theo phạm vi các kiểm tra |
| Hoàn thiện bốn frame cuối còn thiếu | [Cutover checklist](cutover-ui-20261208.md), ST-031/041/042/081; chuẩn bị–đóng băng–kích hoạt, nợ đầu theo đúng đợt/sạp, readonly sau ghi | Đạt source; QA hình ảnh còn chờ |
| Dùng shell/header, Inter và control dùng chung | Source Cutover sử dụng shell ngoài RouterView, UiSelect/DateField/UiDialog/toast; font và token CSS theo MCP, animation/reduced motion | Đã kiểm source, chưa chứng nhận trải nghiệm native toàn CRM |
| Chưa nối backend | Diff của hạng mục chỉ UI TypeScript/Vue/CSS/test/docs; các action là state phiên, không gọi API/DB | Đạt theo phạm vi lượt này |
| Không làm thêm Tối/mobile/auth | Bốn source mới thuộc Sáng desktop, không thêm route auth hay module mobile | Đạt theo lượt này |

## Điều kiện còn thiếu để kết luận hoàn tất toàn bộ yêu cầu

| Yêu cầu | Bằng chứng hiện tại | Kết luận |
| --- | --- | --- |
| Giống thiết kế100% ở mọi màn/trạng thái được yêu cầu | Có nguồn và tài liệu khác biệt theo nhóm; audit vẫn0frame nghiệm thu. Build/SSR không chứng minh pixel, spacing, focus hoặc tương tác trình duyệt. | Chưa đạt/thiếu bằng chứng trực tiếp |
| Checklist hoàn thành đi cùng hai ảnh Stitch/CRM | Một số nhóm có ảnh lịch sử và kiểm theo nhánh; bốn frame cuối chưa có cặp ảnh mới. MCP không trả screenshot asset ở bốn frame này. | Chưa đủ phạm vi toàn bộ |
| QA desktop rộng/hẹp, bàn phím, select/date/dialog, reduced motion | Có kiểm source/setup và các lượt native trước trong từng tài liệu; chưa có kiểm mới đầy đủ cho bốn frame cuối và toàn bộ91frame. | Chưa đạt toàn bộ |
| Nghiệm thu vòng Sáng | Không chuyển tick của revision cũ hay trạng thái có source thành nghiệm thu100%. | Giữ mở |

Các lượt Computer Use trước đã lặp lại lỗi không xác định được URL Chrome đủ chắc chắn; nguồn/browser và ảnh native phải được kiểm tiếp khi công cụ truy cập trình duyệt hoạt động. Không dùng ảnh dựng hoặc renderer khác để thay bằng chứng bị thiếu. **Không đánh dấu mục tiêu hoàn tất từ mốc91/91source hoặc268test đạt.**

Database ứng dụng không truy cập/không đổi, không backup/dọn SQL. WIP ngoài phạm vi không đưa vào commit hạng mục.
