# ST-001-A — Dashboard bản Sáng: nền chức năng và bố cục

Ngày kiểm: 07/12/2026. Base source: `5b617a6699e02d27c6527f8460a0ea9b3179a596`. Revision của mốc là commit chứa tài liệu này; hash từng file source được lưu trong [kết quả kiểm chứng](assets/ST-001-light-20261207/checks.json).

**Chưa nghiệm thu frame đạt 100%.** Mốc này chốt phần triển khai chức năng và khung đã kiểm; các phần còn chờ vẫn giữ trong checklist. Không chốt cả cặp Sáng/Tối hoặc toàn bộ CRM.

Các kết quả ở đây là trạng thái tại mốc nền. Đối chiếu ảnh attachment, chi tiết cảnh báo và control đã được bổ sung ở [ST-001-C](ST-001-light-controls-20261207.md); không diễn giải phần “còn chờ” lịch sử bên dưới là kết quả mới nhất.

## Mẫu chuẩn và phạm vi source

Đọc trực tiếp [Stitch](https://stitch.google.com/projects/12100456644064816762), frame `CRM Admin · Dashboard toàn chợ`, node `node_8221554280129981611`, source `screens/crm-dashboard/CrmDashboard.html`. Lưu [typography/token/bố cục gốc](../design/stitch-ST-001-light.md); không dùng trang Reports WIP để thay thiết kế.

Vue `Crm/Dashboard` có shell bản Sáng, dropdown tìm kiếm/phân trang, 5 KPI, bảng sạp, đầu việc, dải mặt hàng và CSV. Các route GET nằm trong middleware Office web/session hiện có:

Trang chính `/` mở Dashboard này khi người dùng có giao quyền báo cáo/bán hàng tại cùng sạp; tài khoản chỉ có một trong hai quyền giữ trang Welcome. Không phụ thuộc navigation hoặc Reports WIP.

| Route | Vai trò |
|---|---|
| `/crm/dashboard` | Trang Inertia và metadata bộ lọc |
| `/crm/dashboard/data` | Snapshot số liệu theo quyền |
| `/crm/dashboard/sites` | Sạp tìm kiếm/phân trang |
| `/crm/dashboard/periods` | Kỳ hợp lệ theo sạp/cutoff, tìm kiếm/phân trang |
| `/crm/dashboard/export` | CSV của dữ liệu đang xem, có fingerprint |

Giữ các source WIP khác ngoài mốc. Bốn service cũ chỉ thêm tùy chọn có default giữ nguyên: bỏ source refs khi Dashboard không cần, ràng buộc nguồn stock/cost theo completion, và lọc receipt theo kỳ gốc trước limit. Không đổi schema hoặc thêm writer.

## Dữ liệu và quyền

- Admission là giao `reports.view` và `sales.view` trên từng sạp được phân công. Section phải đủ quyền trên toàn phạm vi đã chọn, không ghép các tổng thiếu sạp. Kiểm lại quyền sau snapshot.
- Thu ngay/nợ mới lấy immutable checkout đã chứng minh, gồm mua thiếu 100%; không suy tiền thu từ doanh thu ròng. Thu nợ theo receipt EFFECTIVE/kỳ gốc; cấn nợ chỉ RETURN/kỳ ghi sổ, không gộp VOID.
- Tài chính và tồn/giá dùng cutoff thống nhất theo command đã hoàn tất. Nguồn kho lịch sử chưa đủ căn cứ trả unavailable, không xóa/bỏ âm thầm tồn cũ. Legacy sale thiếu settlement để trống chân tiền, không biến thành 0.
- Ca, người phụ trách và biên bản đang chờ là CURRENT_STATE. Chỉ SUBMITTED mới là chờ duyệt; COUNTING chưa submit hiển thị đang kiểm kê. Cảnh báo hoàn còn phải chi xét mọi kỳ tại cutoff. Quá hạn giá theo ngày hẹn/timezone đã lưu.
- Tồn mặt hàng là tại sạp, SELLABLE + HOLD; lịch sử TRANSIT vẫn xem riêng trong báo cáo. Lượng bán là ròng sau void/trả. Tổng header bao trùm toàn bộ phạm vi, không cộng riêng 4 thẻ xem trước.
- CSV có BOM, chống công thức, kiểm quyền/fingerprint khi đọc lại; source đổi trả JSON409. Nội dung gồm 5 KPI, trang 4 sạp đang xem, đầu việc và 4 mặt hàng preview, kèm các tổng toàn phạm vi; không tuyên bố xuất hết mọi trang. Vận hành được đọc lại tại lúc xuất và ghi nhãn hiện tại.

## Kiểm trực tiếp trong browser

Browser dùng session/CSRF thật trên `http://127.0.0.1:18010`; fixture biệt lập có 6 sạp, 4 mặt hàng và domain command thực. Không dùng dữ liệu hard-code để thay response backend. Số QA: doanh thu531.000đ, thu lúc bán390.000đ, nợ mới156.000đ, thu nợ100.000đ, cấn nợ15.000đ; 4 OPEN, 1 COUNTING có SUBMITTED và 1 CLOSED. Đây là số kiểm thử, không phải số vận hành.

Tại viewport 1280×1024, các rect quan sát từ DOM Vue khớp các rect đo trực tiếp trong frame Stitch:

| Vùng | x / y | Rộng / cao |
|---|---|---|
| Main | 256 / 64 | 1024 / 960 |
| Tiêu đề và hành động | 280 / 88 | 976 / 70 |
| Bộ lọc | 280 / 174 | 976 / 65,333 |
| Năm KPI | 280 / 255,333 | 976 / 91,333 |
| Bảng sạp và đầu việc | 280 / 362,667 | 976 / 436,667 |
| Mặt hàng | 280 / 815,333 | 976 / 154,667 |
| Link sidebar đầu tiên | 16 / 98 | 223,333 / 40 |

Đã quan sát font/họ icon, màu, bo góc và tỷ lệ; chỉnh viền nút nhập trực tiếp về 0 theo source gốc. Tìm sạp qua API, ArrowDown/Enter chọn và trả focus về trigger đạt. Menu 390×844 mở đúng, Shift+Tab vòng trong menu, workspace inert, Escape đóng và trả focus; trang không tràn ngang. Bảng có overflow ngang cục bộ theo nội dung. CSS có reduced-motion; chưa ghi nhận một lượt browser emulation riêng cho thiết lập này.

## Kiểm tự động

| Kiểm | Kết quả |
|---|---|
| 10 ca contract Dashboard | PASS10 tests /97 assertions |
| Hồi quy actual CSV, logical cutoff và 2 report cũ | PASS4 targets /27 assertions |
| ACL và actual CSV trên checkout sạch | PASS2 tests /23 assertions |
| Trang chính theo giao quyền trên checkout sạch | PASS1 test /25 assertions; đủ quyền vào Dashboard, reports-only/sales-only giữ Welcome |
| PHPStan12 file ứng dụng | PASS0 lỗi |
| Pint | PASS |
| TypeScript/Vite workspace | PASS |
| TypeScript/Vite checkout sạch | PASS; chỉ chứa source ST-001 trên base đã ghi |
| Decimal tiền lớn hơn MAX_SAFE_INTEGER, số âm, null, qty, UTC+7 | PASS7 assertions |

Checkout sạch được tạo tại `.runtime/st001-checkout`, giữ đúng source commit độc lập với Warehouse/Finance/Reports/System WIP. Kiểm ACL và CSV trên checkout này được ghi riêng trong checks.json; dependency vendor copy thật, không trỏ classmap App/Tests về WIP.

## Phần còn chờ trước tick nghiệm thu Sáng

- Fixture hiện chưa có ảnh attachment, đang hiển thị fallback48×48. Chưa đối chiếu trạng thái có ảnh với bốn ảnh mẫu. Không đánh dấu đã đạt 100% về hình ảnh.
- Các trang đích chưa hoàn thiện được báo rõ khi chọn; không coi các nút đó đã hoàn tất workflow. Tiếp tục theo thứ tự màn đã giao, ghi rõ phụ thuộc khi chốt màn.
- Các nội dung động thay số/ngày/tên demo bằng số backend thật. Caption quá hạn diễn đạt theo hạn giá đã lưu để không áp cứng2ngày cho dữ liệu legacy; cần giữ sự khác biệt này khi đối chiếu trạng thái.
- Bản Tối chưa triển khai; pending/error/unavailable được dựng và kiểm backend, vẫn cần đối chiếu hết frame/trạng thái liên quan khi nghiệm thu hình thức.

Giữ ST-001 và tổng0/89 cặp chưa tick. Database ứng dụng nguồn không thay đổi. Không backup/dọn SQL; dữ liệu mới chỉ ở database test/browser. Vấn đề clock lệch vài mili giây giữa close snapshot và shift khi chuẩn bị cutover được lưu theo dõi ở tiến độ ST-041/ST-042; không sửa ledger/proof cũ để làm fixture qua.
