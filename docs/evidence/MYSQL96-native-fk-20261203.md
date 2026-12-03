# MySQL9.6 — sửa chế độ kiểm tra khóa ngoại

Ngày03/12/2026, workspace `W:/PhuocCho`, PHP8.4.27/MySQL9.6.0 FlyEnv3306. **Đã áp dụng và đối chiếu dữ liệu**, chưa suy ra G-KHO/G-CRM hoặc toàn bộ test backend đã đạt.

## Lỗi được tái hiện

Hồi quy `b11-inventory-purchasing-unbounded.xml` kết thúc99/100,1067 assertions,2940,607s, một failure tại `Inventory/SchemaTest::test_opening_source_is_exclusive_and_cost_pointer_must_belong_to_its_own_lot`. Với `FOREIGN_KEY_CHECKS=1`, UPDATE lô A trỏ phiên giá của lô B vẫn được chấp nhận khi pointer valuation NULL. Metadata có cả FK2 cột và FK3 cột; không phải lỗi fillable hoặc thiếu FK.

Probe độc lập trên CC sandbox đã tái hiện cả Eloquent và raw UPDATE, stored_wrong_pointer=true; toàn bộ transaction rollback, không ghi dữ liệu dev. Server khi đó `innodb_native_foreign_keys=0`. Hình dạng lỗi khớp [báo cáo MySQL121438](https://bugs.mysql.com/bug.php?id=121438); MySQL9.6 chuyển mặc định xử lý FK lên SQL layer, có lựa chọn native tại startup. [Release notes9.6](https://dev.mysql.com/doc/relnotes/mysql/9.7/en/news-9-6-0.html).

Instance riêng dùng cùng binary9.6.0, cổng13307/data directory private, nativeON/FK1:11 kiểm tra đạt,5 UPDATE sai bị1452 và6 trường hợp hợp lệ/NULL được chấp nhận. Strict/UTC/READ COMMITTED/flush1/sync_binlog1 đã kiểm. Instance này biệt lập với FlyEnv3306, không dùng dữ liệu dev để thử.

## Backup và thao tác được xác nhận

Người dùng xác nhận trực tiếp: **“Cho phép cập nhật và khởi động lại”**. Đã chuẩn bị SQL và bản config byte exact trước khi hỏi; không thay đổi phiên bản/data directory hoặc áp dụng migration để né lỗi.

- SQL trước switch:88 bảng/251 hàng/22 migrations; snapshot nhất quán, GTID OFF, no-tablespaces và SQL scope kiểm đúng. Bản đầu266.508byte, SHA256 `b916cd61d4ee65a879ab55c97ab6563d7491cc40ad70cad768ac2e08a9ed4d88`.
- SQL fresh ngay trước shutdown266.508byte, SHA256 `8d61be2d8f5a37a37874dbf278bf379d8c8449fb4b1ba3aa08a35a343f8db3ef`; giữ cả hai file private.
- Config cũ185byte SHA256 `537a4a7b597003888bcec63cf23541bed6115366b1707106559636ba4c022db8`. Config mới215byte SHA256 `913e407689c30a37e636272d819d7f40060dae352e89e9be49d30f0629b2fffd`, chỉ thêm `innodb_native_foreign_keys=ON` trong `[mysqld]`, UTF8/noBOM/LF.
- Apply atomic. Operator post-check ban đầu dùng nhầm tên method .NET, dừng trước shutdown; đã xác nhận lại actual hash, owner/group và inherited ACL từ đúng parent trước khi tiếp tục. Không apply lặp hoặc chép ACL thư mục backup private lên config FlyEnv.
- Graceful mysqladmin shutdown yêu cầu18:19:17UTC, xác nhận18:19:19. FlyEnv không tự lên trong bounded wait; start hidden bằng originalargv/cwd lúc18:20:11. Server ready18:20:23, kiểm chứng hoàn tất18:20:26. Không kill process.

Private SQL/config/state nằm dưới `C:/Users/Admin/AppData/Local/Temp/marketcrm-native-fk-fix-20261202T175912Z-b4f7367159c5`; pointer `.runtime/native-fk-review-pointer.json` bị Git ignore. Không commit credentials/SQL/key hoặc raw trace.

## Kết quả sau restart

Server9.6.0/3306, cùng serverUUID/data directory/mysql.pid; native1, session/global FK1, UTC/strict session, flush1/sync_binlog1. Toàn88 bảng cùng row/schema hashes, constraints/objects và22 migration khớp snapshot fresh. Kiểm238 FK/137 CHECK:0 orphan,0 violation. Có chấp nhận runtime sessions thay đổi khi UI còn poll, nhưng so sánh fresh cuối thực tế cả sessions cũng không đổi. Không rollback dữ liệu/phiên truy cập.

PHP dev8000 PID10076/5588 và instance native13307 giữ nguyên. Server3306 mới PID19908/launcher1184. Temporary credential files=0.

Root chạy lại probe cùng code sau restart: Eloquent và raw UPDATE đều bị **1452**, transaction rollback sạch. `php artisan crm:check-database` exit0, hiển thị9.6.0/ON/1. Ca Schema và full backend thích hợp vẫn cần chạy trong nghiệm thu; không xóa hoặc đổi lượt99/100 thành PASS100.

## Ngăn tái diễn

TestDatabaseGuard kiểm native sau khi xác minh môi trường/host/schema thực. Read-only CLI preflight có thông báo cố định, không lộ endpoint/credentials. Backup rawPDO guard yêu cầu nativeON/FK1; ngoại lệ FK0 chỉ trong owned-target cleanup, native vẫn ON và finally phục hồi FK1. Manifest ghi boolean native thực.

Unit policy/guard-order/diagnostic20/99, PHPStan và Pint đạt. CI kiểm container ID/image/owner, cấu hình nativeON và restart đúng container job;5 tình huống mock Docker đạt, Bash/YAML kiểm tĩnh đạt. **Remote CI chưa chạy**. Không wire policy vào mọi kết nối dev trước khi xử lý server; vận hành/release cần thực thi preflight và giữ cấu hình startup đã kiểm.
