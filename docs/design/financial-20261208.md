# Báo cáo tài chính — nguồn Stitch và phạm vi frontend

Ngày08/12/2026. Mục tiêu toàn thread vẫn là kiểm kê, triển khai các màn CRM còn thiếu và nối router; mốc này thêm source cho9frame, không thu hẹp mục tiêu về nhóm này.

Nguồn lấy mới trực tiếp bằng `list_screens`, `get_screen`, `download_file` của MCP Stitch, project12100456644064816762. Danh sách vẫn244screen. [Manifest9nguồn](stitch-source/financial-20261208.manifest.json) giữ SHA256 raw UTF-8 đúng từng HTML trả về; cache render được chép nguyên bytes. MCP không cung cấp screenshot asset.

| Frame | Component | URL |
| --- | --- | --- |
| ST-033 · Báo cáo & Tổng hợp | ReportsHome | `/reports` |
| ST-052 · Doanh thu | FinancialReport | `/reports/finance/revenue` |
| ST-053 · Thực thu | FinancialReport | `/reports/finance/receipts` |
| ST-054 · Công nợ | FinancialReport | `/reports/finance/debt` |
| ST-055 · Quỹ tiền mặt | FinancialReport | `/reports/finance/cash` |
| ST-056 · Bàn giao - Người giữ tiền | FinancialReport | `/reports/finance/handoffs` |
| ST-089 · Hoàn tiền | FinancialReport | `/reports/states` |
| ST-062 · Xuất CSV | ReportExport | `/reports/export` |
| ST-063 · Bộ chọn thời gian | ReportTimeFilter | `/reports/date-filter` |

Các báo cáo tài chính dùng cùng filtercard/tab/cơ sở và khung bảng đúng cấu trúc nhóm nguồn, với số KPI, cột, ghi chú và chứng từ riêng từng báo cáo. Không dùng một bảng CRUD thay cho các báo cáo. Inter cho chữ/số, CSS riêng, dữ liệu chọn có search, lịch dùng OpeningMomentField/Vue Datepicker, full width desktop và reduced motion.

## Phạm vi dữ liệu

- Một ngày ca / khoảng ngày ca theo metadata, hai đầu bao gồm. Khoảng ngày-giờ dùng [Từ, Đến); cutoff bao gồm. ALL không gửi trường ngày ca/from/to. Không suy ca bằng mốc16giờ cố định. Fixture lưu thời điểm đầu/cuối từng ca để tính số dư qua đêm.
- Query chỉ giữ dimensions hợp lệ của từng family. Người bán/thu là giao các điều kiện, thu nợ độc lập không tự có người bán. Phân bổ nhiều khách lấy segments, không gán cả receipt cho một khách. Correction activity chọn riêng theo ngày xử lý, không cộng lại vào KPI hiệu lực của receipt gốc.
- Thực giữ = thu bán + thu nợ + historical refund đã nhận. Payout không giảm receipt history lần hai. Công nợ dùng prefix và trạng thái khởi tạo tại cuối cửa sổ; tài khoản chưa biết giữ null, tổng chưa hoàn tất công khai phần đã biết.
- Nghĩa vụ hoàn, actual payout và reservation tách riêng theo mốc. Cash DATES chọn phiên có hoạt động trong khoảng; số dư/available của phiên vẫn tại cutoff chung, không cộng ending balances thành KPI. Chênh đếm không là biến động quỹ hoặc nợ.
- Số gốc chỉ có với source set lưu đúng lúc chốt: fixture Sạp1/ca03. Không lấy receipt revision1 hoặc chỉ dùng timestamp để giả lập snapshot. Thiếu snapshot, mốc trước chốt hoặc phạm vi không đủ thì unavailable. Snapshot đóng không nhận thêm nguồn ghi sau đó, kể cả cùng wall-clock.
- Chứng từ mở bằng query `record` trên cùng báo cáo, giữ đúng filter/cutoff và public snapshot. Không link mã prototype trùng sang một chứng từ khác trong fixture màn quản lý. Nguồn tại báo cáo chỉ đọc.
- ST-064 xuất từ chính handoffRecords và adapter hoạt động cũ, không dùng cohort mẫu ST-056. Quy trách nhiệm không là tiền thực nhận.

## CSV

Bản mở báo cáo được chụp riêng trước phân trang, giữ toàn bộ rows và fingerprint của filter chuẩn hóa/kết quả/source versions. Export recheck owner/quyền/sạp và dựng lại nguồn tại cùng cutoff để so sánh trước khi tạo artifact và trước tải xuống. Không tự thay capture cũ bằng capture mới. URL chỉ chứa ID capture trong phiên, không nhét dữ liệu nguồn vào URL.

CSV dùng UTF-8 BOM, CRLF, quote/escape, số nguyên/tiền giữ chuỗi chính xác, signed numeric không biến thành text; text có formula prefix được chặn. SHA-256 tính từ chính bytes tạo tệp; metadata hiển thị số dòng/kích thước/hash thật. Giới hạn20.000dòng/5MiB; Blob URL được thu hồi khi tạo tệp mới hoặc unmount. Không backend/API.

## Sai khác công khai với prototype

- ST-053 có phép tính receipt không khớp hợp đồng B18: không sao chép4,6triệu trong prototype thành kết quả sai. Fixture giữ thu bán2,5triệu, thu nợ2,3triệu, historical refund150nghìn, thực giữ4,95triệu; obligation phát sinh200nghìn ở báo cáo Hoàn tiền là chỉ số khác.
- ST-054 có một khách chưa khởi tạo; tổng closing chưa xác định, phần đã biết7,85triệu được ghi rõ thay cho một tổng hoàn tất.
- ST-055 nguồn có KPI chênh−50nghìn nhưng hàng CLOSED expected=count4,2triệu. Fixture dùng expected4,25triệu/count4,2triệu/difference−50nghìn để thống nhất công thức, không sửa quỹ.
- ST-033 summary7ngày là snapshot mẫu riêng của prototype, khác bộ chứng từ chi tiết. Bổ sung2hàng mẫu Sạp4/5 để bảng đối chiếu với tổng548,2/432,6/115,6triệu;3hàng đầu giữ số nguồn. Chọn ca/tháng chuyển sang báo cáo chi tiết với bộ lọc thật. Các link nhóm vận hành hiện còn chờ các frame ST-048/057–061 ở mốc sau.
- ST-062 giữ lưới4thẻ nhưng trạng thái hiển thị theo quá trình thực tế. Không hiển thị đồng thời lỗi máy chủ giả hoặc tệp14,8KB/hash giả như dữ liệu thật.
- ST-063 dùng ngày ca theo yêu cầu KH, bố cục đứng trong shell chung, thêm link áp dụng vào Hoàn tiền. Không làm Tối/mobile/backend.

Các sai khác và việc có source không tự chứng nhận100% toàn frame. [Kiểm tra và phần còn chờ](../evidence/financial-ui-20261208.md).
