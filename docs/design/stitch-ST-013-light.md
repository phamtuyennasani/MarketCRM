# ST-013 Sáng · Lịch sử điều chỉnh tồn

Nguồn là **CRM Admin · Lịch sử điều chỉnh tồn**, node Sáng `node_5785618858674572727`, node Tối `node_4281760514669989323`, thuộc [Stitch project 12100456644064816762](https://stitch.google.com/projects/12100456644064816762). Đọc trực tiếp `get_screen`/`download_file` qua MCP Stitch; HTML gốc SHA-256 `244eeee8f0eb6e77414755201c03359e9b58038b6ffeff947d6cf01bc943ab2d`. Source không cung cấp PNG; ảnh tham chiếu được render từ HTML gốc bằng trình duyệt, không phải ảnh MCP.

## Bố cục nguồn

Frame desktop 1280×1024, đo tại DPR 1.5 sau khi font tải: sidebar 256, topbar 64, main padding 24/gap 16. Nội dung hữu dụng 976 px. Hàng tiêu đề y=88 cao70; H1 **Lịch sử điều chỉnh tồn kho**, mô tả rộng672 và nút **Lập phiếu điều chỉnh mới** cao44. Hai thẻ trắng chia6/6, rộng480 mỗi thẻ, gap16, bắt đầu y174; trái cao294.667, phải307.333. Thẻ padding16, radius16, gap12, viền `#C1C8C1`.

Danh sách có lọc sạp và loại cao40. Bảng ba cột **Mã phiếu & Sạp**, **Lô & Sản phẩm**, **Chênh lệch**; nguồn rộng445.333, phân bổ148.615/199.771/96.948. Hai dòng cao62.667/62.333, padding12×8; dòng chọn `rgba(205,233,215,.3)`. Footer có số lượng và **Trước/Sau** cao32. Nguồn trình bày hai chứng từ/trang.

Chi tiết: header title20/26 và người lập13/18, badge **Đã khóa sổ (Bất biến)** cao22; khối trước/chênh/sau3cột, padding12/gap8, cao59.333; lý do/căn cứ nhãn12/16, đoạn13/18 trong nền thấp; footer link **Xem dòng sổ kho liên kết →** và nút36 **Lập phiếu sửa sai tham chiếu**. Dữ liệu nhiều dòng, ghi chú và căn cứ thực phải hiển thị đầy đủ; không giả sử mọi chứng từ chỉ có một lô như mẫu.

| Thành phần | Token nguồn |
| --- | --- |
| Nền / trắng / nền thấp / nền cao | `#F9FAF6` / `#FFFFFF` / `#F3F4F0` / `#E8E8E5` |
| Chữ / chữ phụ / viền | `#1A1C1A` / `#414843` / `#C1C8C1` |
| Primary / giảm / tăng | `#254B36` / `#BA1A1A` / `#15803D` |
| H1 / H2 | Plus Jakarta Sans700 24/30 −.2px /20/26 −.1px |
| Body / tên sản phẩm | Be Vietnam Pro400 13/18 /600 15/20 |
| Label / label nhỏ | Be Vietnam Pro600 12/16 /11/14 |
| Mã và số / mã lô | Source Code Pro600 14/20 /500 12/16 |
| Control | radius12; cao40/44/36/32 theo vai trò |

## Thích nghi desktop

Frame là mốc đối chiếu, không giới hạn chiều rộng ứng dụng. Main và hai thẻ giãn theo viewport; trường chọn và bảng phân phối theo dữ liệu. Tên sản phẩm ưu tiên bề rộng; mã dài được xuống dòng, số giữ cùng dòng và có cuộn ngang cục bộ khi cần. Không kéo nút hay trường số thành các khối quá rộng. Chỉ làm và QA bản Sáng desktop trong hạng mục này; nghiệm thu cặp Sáng/Tối 100% vẫn chưa hoàn tất.

## Contract triển khai

| GET | Nội dung |
| --- | --- |
| `/crm/stock-adjustments` | Inertia `Crm/StockAdjustmentHistory`, user/navigation/initialFilters. |
| `/crm/stock-adjustments/data` | Snapshot chứng từ nguyên bản đã đối chiếu, hai chứng từ/trang, mọi dòng và chi tiết. |
| `/crm/stock-adjustments/sites` | SearchSelect sạp trong quyền, `search/page/per_page=20`, bao gồm sạp ngừng hoạt động. |
| `/crm/stock-adjustments/export` | CSV mọi dòng thuộc mọi chứng từ khớp lọc; cần `expected_source_fingerprint`. |

Filters allowlist `site_id` nullableUUID, `kind=all|decrease|increase|reference`, page1..1000000 và `selected_id` nullableUUID. Giảm/tăng khớp bất kỳ dòng mang dấu tương ứng, không dựa tổng phiếu; reference khớp FK. Phiếu được chọn phải nằm trong toàn bộ kết quả trong quyền và bộ lọc, server tự chọn trang chứa nó; nếu không404.

DTO gồm `as_of`, `filters`, `scope:{site_ids,selected_site,label}`, `records:{rows,pagination:{page,last_page,total,per_page:2}}`, `detail`, `source_fingerprint`, `create_url`. Mỗi document giữ native `id/code/site_id/site/reason_id/reason/reason_text/notes/reference_adjustment_id/status/version/posted_by/posted_at/lines`, thêm `summary:{qty_before,qty_delta,qty_after}`, `reference`, `referenced_by`, `stock_event_id`, các movement gốc và URL nội bộ đã xác minh. Mỗi line giữ `id/line_no/lot_id/lot_code/product/condition/qty_before/qty_delta/qty_after/lot_balance_version_before/source_basis/notes`. Các số là decimal3 chính xác, không floating point. `_export_documents` và `_access_scope` chỉ dùng nội bộ server khi xuất.

HistoryAccess chỉ cần stock.view theo phân công, không bắt active/READY/Admin/shift/catalog. HistorySource đọc trong ReadSnapshot do caller cung cấp, không lồng Office query public; đối chiếu result của doc.posted_by, audit, event, movement và tham chiếu cùng sạp, không đọc balance hiện tại hoặc quyền hiện tại của creator. Final fresh viewer ACL sau snapshot và sau CSV. Nguồn sai409, vượt20.000 đầu vào422; HMAC không chứa giờ render/trang/selection. Header text và label hiện tại không được gọi là ảnh chụp tên/ghi chú đã đóng băng từ quá khứ.

Writer native không đổi: `POST /api/office/v1/stock-adjustments`, operation `inventory.admin-adjustment.post`. CTA sửa sai mở ST-012 với FK thật, site khớp parent đã proof, mọi số/version đọc mới và phân bổ lại thủ công; không sửa phiếu cũ. ST-008 nhận linked_adjustment_id để trình bày event/movement gốc riêng với số hiện tại. Mất quyền ghi nhưng còn stock.view: createGET chuyển về lịch sử; journal cùng actor được GET typed result để phục hồi, không gửi lại lệnh từ trang lịch sử. Schema1 không FK vẫn tương thích, schema mới kiểm FK trong payload/context/ACK. Xem [bằng chứng scoped Sáng](../evidence/ST-013-light-20261207.md).
