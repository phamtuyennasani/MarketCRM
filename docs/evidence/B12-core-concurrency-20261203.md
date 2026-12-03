<!-- Checkpoint cuối: full Core881/10247 và G-KHO đã DAT local; xem B12-warehouse-acceptance-20261203.md. Các số đo/lượt riêng bên dưới giữ đúng thời điểm thực hiện. -->
# B12 — CoreConcurrency trên MySQL9.6 native FK

Ngày03/12/2026; working tree dựa trên `1baba35`. **Terminal PASS72/72,2191 assertions**, exit0,0error/0failure/0skip. CLI2333,052s; tổng testcase JUnit2333,022125s. Schema/account riêng `marketcrm_cc_test`, core profile, MySQL9.6.0 FlyEnv3306 với native InnoDB FK ON và session FK checks1.

Chạy bằng helper private cấu hình DB riêng, guard trước PHPUnit; không timeout cưỡng bức. JUnit local `backend/storage/logs/b12-concurrency-final-20261203.xml`, SHA256 `1768a39f4951a4d0611ac86e04316c727a85a4e21aed4dfc246544aaa7877919`. Discovery72 và kết quả72 testcase duy nhất khớp; không tính discovery là kết quả chạy.

| Class | Ca / assertions |
|---|---:|
| OpeningConcurrency | 4 /141 |
| NotificationConcurrency | 3 /34 |
| ReceiveGoodsConcurrency | 5 /244 |
| LotValuationConcurrency | 4 /70 |
| ReportSnapshotConcurrency | 2 /52 |
| SaleReturnConcurrency | 9 /326 |
| SaleConcurrency | 6 /235 |
| CommandConcurrency | 5 /61 |
| ShiftConcurrency | 5 /73 |
| AttachmentClaimConcurrency | 1 /15 |
| StockCountConcurrency | 5 /210 |
| TransferCompensationConcurrency | 7 /271 |
| TransferReturnConcurrency | 8 /248 |
| TransferConcurrency | 8 /211 |

Các worker dùng tiến trình/PDO/MySQL thật, dữ liệu đã commit, tranh khóa và các barrier được test quan sát. Bộ này bao gồm AC67 ba worker bán tại A trong khi hai OPENING tranh tại B, điểm tồn0; báo cáo giữ snapshot trước/sau dispatch/receive; FIFO với lô nhập/chuyển đến; bán/kiểm kê; replay, deadlock, mất phản hồi; TRANSIT,21/20kg, trả nguồn và bù sai. Kết quả reconcile/assertion thuộc từng ca, không suy ra từ số lượng test.

Lượt72 đã khởi chạy trước bản sửa lease riêng của CommandConcurrencyTest; tiến trình giữ reset lease từ các fixture đầu. Source sau sửa đã có lượt độc lập5/61 trên schema/account mới (`b12-command-lease-isolated-junit.xml`, SHA `6707b332fb14444589f14439695d15579c70cfb457551795bd755ddbc71ab41a`), bảo vệ cả chạy class riêng. Không gộp thành77 testcase duy nhất.

Sau terminal đã chuyển các fixture nghiệp vụ sang cleanup committed đã có, giữ nguyên assertion và worker. ShiftConcurrency5 đã chạy lại trong [affected174/1181](B12-committed-fixtures-20261203.md) trên schema và storage/cache riêng; lượt72 gốc giữ nguyên. Đây là thay đổi test harness, không sửa thuật toán nghiệp vụ/transaction để làm race xanh.

[FullCore881/10247 đã đạt](B12-warehouse-acceptance-20261203.md). Kết quả72 không tự đóng G-KHO; cần toàn bộ core, [browser](B12-browser-20261203.md), [restore](B12-backup-restore-20261203.md) và đối chiếu acceptance.
