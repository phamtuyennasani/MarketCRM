# Nhóm Kế hoạch & Phiếu nhập — giao diện Sáng ngày 08/12/2026

**Đối chiếu dữ liệu mẫu mới nhất:** Danh sách/chi tiết đã căn theo số mặt hàng/NCC và lượng/giá của ví dụ Stitch; 7 nguồn/cache vẫn khớp. 46 kiểm tra + typecheck/build đạt, thêm 2 cặp ảnh và kiểm Chrome nhận bù/đóng thiếu/desktop hẹp. [Checklist hiện hành](../evidence/purchase-stitch-alignment-20261208.md). Không thêm màn mới; nghiệm thu toàn frame vẫn mở.

**Hoàn thiện hiện hành:** cả 7 nguồn mới qua MCP khớp và đủ 7 UI/router. Sửa lỗi giá12.000thành 12đ trên các điểm nhập giá; Chrome Direct2SP/2NCC→khóa cấu trúc→chốt giá→lịch sử/mở lại đúng giá;46 kiểm tra+typecheck/build đạt. [Checklist và ảnh mới](../evidence/purchase-remaining-20261208.md). Không thêm màn hoặc nâng nghiệm thu100%.

**Rà các màn còn lại:** MCP mới vẫn đủ7 frame và nguồn khớp; cả 7đã có UI/router. Chỉnh tiêu đề panel Đóng thiếu20/26, kiểm luồng nhận bù→đủ và chốt giá đúng mã;44kiểm tra+typecheck/build đạt. [Checklist và ảnh mới](../evidence/purchase-group-review-20261208.md). Không tính thêm màn, nghiệm thu100% vẫn mở.

**Đối chiếu tiếp:** cả7nguồn MCP mới vẫn khớp bản lưu; chỉnh token typography form tạo/nhập trực tiếp và chi tiết,44kiểm tra+typecheck/build đạt và2cặp ảnh mới. [Checklist/ảnh](../evidence/purchase-recheck-20261208.md). Không có màn mới còn thiếu trong nhóm; nghiệm thu toàn frame vẫn mở.

**Kiểm lại yêu cầu làm các màn còn lại:** MCP hiện vẫn đủ bảy frame Sáng và cả bảy đã có component/router. Lần rà tiếp theo hoàn thiện trạng thái nháp/chờ nhận/đủ và lỗi ô giá vốn; build/typecheck +44kiểm tra, Chrome nhận đủ và5ảnh. Xem [checklist hiện hành](../evidence/purchase-final-20261208.md). Các giới hạn nghiệm thu toàn frame vẫn giữ mở.

**Cập nhật mới nhất:** đã kiểm trực tiếp cả bảy màn trong nhóm và có bảy cặp ảnh nguồn MCP HTML/CRM tại [bằng chứng đối chiếu](../evidence/purchase-complete-20261208.md). Các dòng browser còn chờ bên dưới là lịch sử checkpoint trước; xem bằng chứng mới để biết phạm vi thực kiểm và phần nghiệm thu còn mở.

Đọc mới trực tiếp Stitch MCP trong project12100456644064816762. HTML nguyên bản tại thư mục stitch-source/ST-xxx-group-20261208.html, SHA256 trong purchase-group-20261208.manifest.json. MCP trả screenshot rỗng; ảnh nguồn nếu render sẽ ghi rõ là render HTML xuất MCP.

| Màn | Frame nguồn | Route |
| --- | --- | --- |
| ST-009 · Tạo phiếu dự kiến | node_7552872582893131139 | /purchase-plans/create |
| ST-010 · Chi tiết & Đóng thiếu | node_2878547557985552307 | /purchase-plans/details/:code |
| ST-011 · Nhập kho trực tiếp | node_7482627216950418255 | /goods-receipts/create |
| ST-049 · Nhận theo kế hoạch | node_17427723991389978215 | /purchase-plans/receive?code=… |
| ST-050 · Xem lại & Kết quả | node_6890109769421790850 | /purchase-plans/receive/review?code=… |

## Nội dung đã triển khai

- [x] ST-009: header/card/form3trường Mã phiếu–lần giao/Sạp/Ngày giao; bảng NCC trước sản phẩm, số lượng, hai giá ban đầu trống, ghi chú dòng, xóa; tổng kg/sản phẩm/NCC; lưu nháp và modal xem lại/phát hành.
- [x] ST-010: heading theo mã/trạng thái,4card lượng/cước, bảng5cột **Sản phẩm & NCC / Dự kiến / Đã nhận / Còn thiếu / Vốn–Bán**, lịch sử nhận và panel đóng thiếu theo frame mới. Thay layout6cột checkpoint cũ theo KH giao theo Stitch mới. Giá ở chế độ xem, nút Cập nhật mở editor và Lưu/Hủy; Nháp/Chờ nhận vẫn thêm/sửa/xóa sản phẩm. Đã nhận khóa cấu trúc. Giữ căn cứ/lý do, chờ giao bù, phát hành nháp.
- [x] ST-011: form Direct dùng chung component với ST-009, ảnh sản phẩm đúng nguồn (SHA trùng asset Dashboard nên tái dùng), giá tùy chọn, ghi chú; trùng mã hiện cảnh báo/link đúng phiếu cũ và khóa xác nhận. Sạp3kiểm kê/sạp4chưa sẵn sàng là fixture khóa, lựa chọn disabled cả chuột/phím. Xác nhận qua xem lại tạo phiếu mock Direct đã nhận, khóa cấu trúc.
- [x] ST-049: đúng phiếu trong query, chọn dòng, Dự kiến/Đã nhận/Còn chờ, kg/SELLABLE–HOLD/giá vốn; kiểm trùng mã, readiness fixture, giải trình nhận thừa; ghi chú lần nhận và xem lại. Thiếu code cho chọn kế hoạch, code không tồn tại không tự mở phiếu khác.
- [x] ST-050: hai panel Xem lại/Kết quả theo frame. Chỉ sau xác nhận mới hiện kết quả; reload không tự ghi hoặc giả thành công khi mất state. Back giữ bản xem lại chưa xác nhận; link chi tiết/đóng thiếu đúng mã.
- [x] Inter, desktop full width, control CSS/focus/disabled/invalid, select có tìm/arrow phải, lịch thư viện, checkbox CSS, animation chung/reduced motion. Lazy load màn con, entry471,93kB.
- [x] Build/typecheck và35test liên quan đạt:18dữ liệu/guard +7flow +10router/render/devfallback. Chạy lại10router/render sau tách bundle.
- [x] Browser đã mở ST-009 qua URL trực tiếp, thấy card/form3trường, bảng NCC trước sản phẩm/giá, tổng và các CTA. [Ảnh CRM](../evidence/assets/purchase-group-20261208/ST-009-crm.jpg).
- [ ] Chưa đủ browser QA/ảnh đối chiếu5màn và nghiệm thu toàn frame: hai lệnh chuyển sang HTML nguồn bị Computer Use báo có thao tác đồng thời trong Chrome; đọc lại AX vẫn ở đúng form tạo, chưa chụp được nguồn và các màn khác. Không dùng ảnh ST-009 để chứng nhận toàn luồng.

## Dữ liệu và quy tắc mô phỏng

Toàn bộ là state phiên frontend: không fetch/POST/Office API, không sửa schema/data tồn/lô/FIFO, không sửa quyền native hoặc mở writer nhận hàng Office. ST-049/050 thể hiện luồng frame Stitch, không chứng nhận hay cấp quyền tác nghiệp thật cho CRM. Refresh khôi phục fixture; mã PTN/LO có DEMO phân biệt kết quả minh họa. Lịch sử fixture không phải chứng từ nguồn.

Khối lượng integer gram; giá chuỗi4lẻ, null khác0, định dạng không làm tròn qua float. Direct nhận đủ lượng từng dòng; theo kế hoạch chỉ tăng lượng dòng đã chọn trong state phiên. HOLD/SELLABLE giữ riêng ở lần nhận. Thừa cần lý do, không bù thiếu mặt hàng khác. Nhận một dòng chuyển lượng chưa biết của dòng còn lại về0đã nhận để tổng không còn null sau khi nhận một phần.

Review snapshot phiếu trước xác nhận; kiểm lại trạng thái/sạp/mã lần giao chặn stale/trùng. Lặp cùng review trả cùng kết quả, không cộng lần hai. Đóng thiếu giữ lượng/giá/cước/chênh lệch, không sinh hao hụt. Sửa giá không tự đổi cờ chốt cước; số chốt dùng cờ dòng checkpoint ST-002.

Form tạo/Direct có giá tùy chọn theo frame mới, mặc định rỗng. Control Mã phiếu/lần giao nhận MÃ-PHIẾU · MÃ-LẦN-GIAO (vế lần giao tùy chọn cho kế hoạch), lưu tách trường trong mock. Direct chỉ nhập mã lần giao, cấp mã phiếu sau xem lại. Không tuyên bố backend có các trường/cơ chế này.

Chỉ tick source ở plan vòng mới, chưa tick5màn khi thiếu browser/cặp ảnh. Backend/DB không thay đổi nên không backup SQL; WIP khác giữ nguyên.


## Bổ sung ST-003 trong nhóm

- [x] Chờ chốt giá phiếu nhập theo HTML MCP mới, nối từ chi tiết và sidebar; [đặc tả/checklist](purchase-pricing-20261208.md). Build/typecheck +40test đạt. Năm frame nhóm tải lại từ MCP ngày08/12 có SHA256 trùng source đã lưu.
- [ ] Cặp ảnh và browser QA đầy đủ của nhóm vẫn cần hoàn thiện, không tự nâng tick source thành nghiệm thu.
