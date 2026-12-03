<!-- Checkpoint cuối: full Core881/10247 và G-KHO đã DAT local; xem B12-warehouse-acceptance-20261203.md. Các số đo/lượt riêng bên dưới giữ đúng thời điểm thực hiện. -->
# B12 — Fixture giao dịch và thời gian hồi quy

Ngày03/12/2026, MySQL9.6.0/native FK ON. **Affected174/174 PASS,1181 assertions**, exit0,0error/failure/skip;169Core +5ShiftConcurrency. CLI481,279s, tổng testcase481,232517s. Không thay assertion hoặc transaction nghiệp vụ.

## Thay đổi có giới hạn

Mười file fixture chuyển từ fresh/rollback schema từng method sang `UsesCommittedTransferDatabase` đã được dùng ở547 Core cases. Phạm vi: CatalogTestCase, ShiftsTestCase, OperatingContextTest, ba Identity cases, SaleReturns/Images, StockCounts/InventoryImages/Notifications và CommandRunnerTest. Các leaf classes vẫn dùng Illuminate test base, không thêm outer transaction; CommandRunner giữ transaction/commit/retry thật.

ExportSchemaTest và ValuationSchemaTest bỏ invalidation áp cả class; mọi down/up trong đúng3method DDL được bọc `TestSchemaLifecycle::runDdl`, invalidate trước và trong finally kể cả rollback bị từ chối.22case còn lại chỉ thử DML/CHECK/FK, dùng cleanup committed. Các Down/schema khác giữ nguyên.

Giữ test database guard trước cleanup, reset lease theo serverUUID/schema, FK checks được khôi phục1, calendar singleton và shared inventory/generation. Không thêm global DDL interception, không sửa worker hoặc nguồn app. Discovery vẫn Core881/Concurrency72; không giảm testcase.

## Cách ly và kết quả

Schema/account mới `marketcrm_b12_fast_20261203_b50eb96471`, native ON,7negative read probes tới dev/test/browser/CC/B12source/restore/final. Toàn bộ storage, local fake disk, compiled views và config/package/services/events/routes cache đặt trong Ctemp riêng có owner marker. Log tiến độ dùng basename riêng; không xóa hoặc ghi chồng file của lượt cũ.

Private JUnit `C:/Users/Admin/AppData/Local/Temp/marketcrm-b12-committed-b50eb96471/storage/logs/affected-junit.xml`, SHA256 `25b26c3668b6c4f84188738a9fa0ad6da9fac3fb6875ca3a72de223b79687ac7`. Metadata pointer local `.runtime/committed-fast-pointer.json`; credentials không ghi vào bằng chứng. Lint12file/Pint scoped PASS; unit helper21/41 PASS.

169Core cases và5ShiftConcurrency đã đạt, gồm25schema/cost/export và các ca permission, ảnh, rollback/replay. [FullCore881/10247 trên source sau chuyển fixture đã PASS](B12-warehouse-acceptance-20261203.md), với storage/cache/schema riêng.

Lượt Core trước đổi fixture (schema `marketcrm_b11_final_20261203`,PHPUnit21768) đã được **SUPERSEDED_STOPPED** khi lượt nguồn mới10492 hoạt động và đã qua các nhóm tương ứng. Kiểm PID/executable/command/creation và0child trước khi dừng đúng tiến trình thử thuộc phiên này; không dừng MySQL,server8000 hoặc lượt hiện tại. Có114case hoàn tất/PASS,khôngfailure trong progress, nhưng **không có kết quả full881**, không tính PASS hoặc lỗi sản phẩm. Tool wrapper exit1 do dừng tiến trình. Raw log vẫn nguyên; `.runtime/b12-superseded-core-20261203.json` lưu lý do/metadata/trạng thái. Việc thu hồi xảy ra vì source fixture đã được thay thế, không dùng một mốc timeout làm kết luận kiểm thử.

Đây là kết quả hồi quy, không dùng481giây làm độ trễ người dùng. [CRM/API timings](B12-api-performance-20261203.md) và [full CoreConcurrency72/2191](B12-core-concurrency-20261203.md) là bằng chứng riêng. G-KHO đãDATlocal theo [bằng chứng tổng hợp](B12-warehouse-acceptance-20261203.md).
