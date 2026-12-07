# Tồn kho và điều chỉnh tồn — Stitch MCP, 08/12/2026

Đã đọc nguồn mới qua MCP của ST-008/012/013/065 trong project12100456644064816762. [Manifest HTML/SHA](stitch-source/inventory-20261208.manifest.json). Các frame không có screenshot asset từ MCP, ảnh nguồn được chụp Chrome render HTML xuất từ MCP.

Bản lưu ST-065 bỏ khoảng thụt lề trên các dòng trống để qua kiểm whitespace Git; không đổi markup/nội dung. Manifest giữ SHA trước chuẩn hóa và SHA file đã lưu.

| Frame | URL | Source triển khai |
| --- | --- | --- |
| ST-008 | `/inventory` | Ba KPI, bảng7cột theo sản phẩm/sạp, lọc tìm kiếm/phân trang/rỗng, panel các lô FIFO và link chi tiết |
| ST-012 | `/inventory/adjustments/create` | Form/phân bổ7:5, hai cách nhập, lý do/căn cứ/ghi chú, xem lại và xác nhận |
| ST-013 | `/inventory/adjustments` | Lịch sử và chi tiết6:6, bộ lọc, trước/chênh/sau, chứng từ tham chiếu, link sổ kho |
| ST-065 | `/inventory/lots/movements` | Hai mốc tồn đầu,4KPI và14dòng đối chiếu theo hai cột, link chứng từ |

Giữ màu/token/khoảng đệm/bảng/control theo HTML. Chữ và số đều Inter thay font mono của nguồn theo KH. Full width desktop, kích thước control theo dữ liệu; panel xếp xuống hàng ở desktop hẹp. Select có tìm kiếm và floating, radio chọn chế độ thành hai nút pill theo mẫu, modal dùng component chung; focus/error/disabled và reduced motion có CSS. Không làm mobile/Dark trong đợt này.

## Dữ liệu và quy tắc mô phỏng

- Lượng lưu bằng gram nguyên, UI nhập kg tối đa3số lẻ. Hai cách nhập là tồn đúng hoặc chênh lệch, chỉ một cách có hiệu lực; không làm tròn ngầm giá trị nhập. Mỗi lô chỉ thuộc một sản phẩm/sạp/tình trạng SELLABLE hoặc HOLD.
- Chỉ điều chỉnh lô sẵn có đúng phạm vi. Tổng phân bổ phải đúng chênh lệch, cùng chiều; không lô âm, không lặp lô, không điều chuyển sạp hoặc đổi tình trạng qua phiếu số lượng.
- Cần quyền/sạp sẵn sàng, lý do và ghi chú. Tăng tồn cần căn cứ. Snapshot giữ lượng/version/phạm vi lô; dữ liệu đổi phải tải lại và phân bổ lại. Không chấp nhận phiếu0kg hoặc xác nhận lặp.
- Xem lại chưa ghi state. Xác nhận thành công mới thêm chứng từ/lịch sử và dòng sổ kho phiên, cập nhật đúng lô và điều hướng tới chứng từ. Phiếu đã xác nhận chỉ đọc; sửa sai tạo phiếu mới tham chiếu đúng sạp/sản phẩm/tình trạng, giữ nguyên phiếu gốc, không tự đảo lượng.
- Mã lô/chứng từ không tồn tại hiện thông báo, không tự mở phiếu khác. Đổi context xóa bản xem lại và dữ liệu form cũ. Bảng lọc/KPI và trạng thái rỗng cùng một phạm vi; URL giữ site/product/page/pair hoặc code/reference/lot.
- Sổ kho tách tồn trước mốc từ với bút toán tồn đầu trong khoảng, cộng các biến động đúng lô để khớp tồn cuối. Điều chuyển cũ chỉ là dòng tra cứu lịch sử, không mở writer.
- Chỉ `inventory-review.ts` giữ fixture phiên. Không API/DB/ghi sổ thật. Các mã DC-DEMO chỉ tồn tại trong phiên; tải lại trang khôi phục fixture. Chưa nối tồn này với writer nhận hàng/giá/POS hoặc snapshot backend.

## Dữ liệu mẫu chưa nhất quán giữa các frame

1. ST-008 ghi tổng14lô và12dòng sản phẩm/sạp; riêng4dòng đầu đã có9lô,8dòng sau cần ít nhất8lô nữa. Fixture vì vậy có17lô thực,12cặp; KPI đếm từ lô thật. Giữ tổng1.797,5kg = SELLABLE1.760 + HOLD37,5kg, hai lô HOLD.
2. Cà rốt Sạp2 ghi3lô nhưng panel nguồn chỉ vẽ2. UI hiển thị đủ3lô (140+100SELLABLE,22,5HOLD) để khớp262,5kg.
3. ST-013 có phiếu DC-0512-03 giảm HOLD22,5→18, còn ST-008/012 đang dùng22,5. Fixture thêm phiếu bù DC-0512-04 (+4,5, có căn cứ/tham chiếu) để tồn hiện tại22,5 có lịch sử đối chiếu, không sửa mất phiếu cũ. Hai chứng từ đầu danh sách giữ thứ tự hiển thị của mẫu Stitch; người xem tra cứu được phiếu bù riêng.
4. Banner“tồn vừa thay đổi” của ST-012 chỉ báo lỗi khi snapshot thực sự thay đổi. Ban đầu là thông báo kiểm lại tồn; không giả lập lỗi stale hoặc trạng thái ghi sổ thành công sớm.

Link tới ST-014/024/059/060/086 nối router đúng context nhưng các màn đó vẫn chờ triển khai. Không coi toàn workflow tồn đầu/báo cáo/POS đã hoàn tất. [Checklist và ảnh](../evidence/inventory-ui-20261208.md).
