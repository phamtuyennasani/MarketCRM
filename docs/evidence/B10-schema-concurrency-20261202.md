# B10 — Schema trả nguồn, tranh lượng và hợp đồng API

Ngày 02/12/2026, source nền `1baba35` cùng working diff B10 của phiên này. Phạm vi là B10.01–03: dành hàng còn ở TRANSIT để trả nguồn, nguồn nhận từng lần, xác minh và đóng phần chưa nhận. Bù sai số 21/20 kg và xác nhận bù hai đầu B10.04–07 chưa được nghiệm thu trong tài liệu này; không dùng kết quả dưới đây để gọi toàn bộ B10 hoặc cổng CRM đã đạt.

## Môi trường và nguồn

- PHP 8.4.27, MySQL 9.6.0/InnoDB của FlyEnv trên 127.0.0.1:3306. Kết nối ghi READ-COMMITTED, UTC, strict/ONLY_FULL_GROUP_BY, utf8mb4_0900_ai_ci; flush1/sync1.
- Concurrency và hồi quy liên quan chạy trên database mới `marketcrm_cc_test`, tài khoản riêng chỉ được cấp quyền tại schema này. Đã kiểm tài khoản đó không đọc được database dev (MySQL1142). Cấu hình được truyền theo process, gồm mysql_report và database allowlist, không đổi `.env` dev/test/browser. Worker có cấu hình tạm riêng và được dọn sau chạy; không ghi credential vào bằng chứng.
- Các ca Down targeted dùng `marketcrm_test` sau khi agent API/Livewire bàn giao, tách khỏi CC và browser database. Database dev không bị reset hoặc dùng làm fixture.
- Migration `2026_12_02_180000_create_transfer_return_tables.php` bổ sung bốn bảng và mở loại link `RETURN_TO_SOURCE`; không sửa M07 đã áp dụng. UUID ASCII/binary, số kg DECIMAL(18,3), thời điểm DATETIME(6), FK RESTRICT theo đúng dòng/lô/SHORT/hai đầu và ca.
- Header giữ `qty = received_qty + reserved_qty + released_qty`. Chỉ nhận thực tế mới làm giảm TRANSIT và tăng SITE nguồn. Confirmation/closure không tự hoàn kho; phần giải phóng tiếp tục ở TRANSIT tự do. Down từ chối dữ liệu trả nguồn, link hoặc lịch sử stock event trước khi thực hiện DDL.

## Kiểm tra đã thực hiện

Không cộng các batch lặp thành số ca duy nhất mới. Concurrency dùng hai process/PDO connection thật, khóa Site trong transaction nghiệp vụ, chờ và ghi nhận câu lệnh đối thủ tại MySQL PROCESSLIST trước khi thả khóa. Kiểm lại trạng thái đọc sau khóa, request result/audit, số lượng, ledger và đối soát sau hai kết quả.

| Batch | Profile | Kết quả | Artifact runtime |
|---|---|---|---|
| Concurrency: tạo trả ↔ nhận thường, hai tạo trả, hai lần nhận trả, nhận trả ↔ đóng phần dư | core | PASS6 /184 assertions | `b10-concurrency-core-junit.xml` |
| Cùng sáu ca concurrency | full | PASS6 /184 assertions | `b10-concurrency-full-junit.xml` |
| Bổ sung tạo trả ↔ hao hụt TRANSIT, hai thứ tự | core targeted | PASS2 /64 assertions | Phần concurrency trong `b10-ac64-boundary-core-junit.xml` |
| Cùng hai ca AC64 | full targeted | PASS2 /64 assertions | Phần concurrency trong `b10-ac64-boundary-full-junit.xml` |
| Hồi quy B09 functional và engine/count chịu ảnh hưởng, lượt đầu | core | 48PASS /2ERROR,448 assertions; lỗi helper đã sửa bên dưới | `b10-affected-core-junit.xml` |
| Hai TransitBoundary lỗi lượt đầu, sau sửa helper | core targeted | PASS2 /10 assertions | Phần boundary trong `b10-ac64-boundary-core-junit.xml` |
| Cùng hai TransitBoundary sau sửa helper | full targeted | PASS2 /10 assertions | Phần boundary trong `b10-ac64-boundary-full-junit.xml` |
| Down M07 sau migration trả nguồn `180000`, và giữ nguyên lịch sử trả B10 | core targeted | PASS2 /22 assertions | `b10-down-regression-core-junit.xml` |

Sáu ca đầu gồm hai thứ tự tạo reservation/nhận thường, hai mã trả độc lập tranh 1 kg, hai mã lần cân trả độc lập tranh 1 kg, và hai thứ tự nhận trả/đóng phần dư. Chỉ một lệnh ghi được, lệnh thua đọc lại phiên bản và không để request result/audit hoặc bút ghi dở dang. Khi đóng trước, TRANSIT vẫn còn và số được giải phóng trở thành free; khi nhận trước, đúng một kg về nguồn và không còn TRANSIT. `returned_qty` và `return_released_qty` được kiểm trực tiếp.

Hai ca AC64 bổ sung cho tạo phiếu trả và ghi hao hụt TRANSIT cùng tranh 1 kg với hai thứ tự. Chúng dùng đầu đích làm điểm chịu trách nhiệm của hao hụt, khác code phiếu và request key giữa hai process. Không được vừa dành 1 kg vừa ghi mất chính kg đó; SHORT, TRANSIT, reservation, stock event, audit và request result phải khớp sau lệnh thắng/thua. Mỗi profile core/full đã đạt tám ca concurrency duy nhất qua hai batch6+2,248 assertions; không tính hai TransitBoundary là ca concurrency mới. Hai batch targeted chứa cả boundary/concurrency lần lượt PASS4/74 mỗi profile; bảng trên tách đúng2+2 thay vì nhân số ca.

Batch hồi quy50 gồm40 ca B09 functional và10 ca engine/query/count. Hai lỗi đầu xuất hiện trước assertion vì helper kiểm thử tự gọi constructor `StockSourceRegistry` với13 resolver cũ, trong khi B10 bổ sung resolver thứ14. Đã đổi helper sang tạo registry mới bằng container `build()`, giữ toàn bộ resolver production và chỉ đăng ký thêm nguồn FIXTURE. Không bỏ kiểm soát TRANSIT hoặc thay production code để làm xanh. Hai ca bị lỗi đã chạy lại đạt;50 ca duy nhất đều có kết quả PASS tương ứng qua các batch, **không coi là một lượt50 sạch**. Chưa chạy lặp toàn bộ50 trên full profile; có full concurrency riêng.

Down targeted PASS2/22 gồm một ca M07 down/up theo đúng thứ tự migration trả nguồn180000 (16 assertions) và một ca từ chối down khi có lịch sử trả nguồn (6 assertions). Bản dữ liệu persisted được giữ nguyên sau lần từ chối; schema và ledger SITE cũ còn đúng sau down/up. Đây là kiểm tra riêng trên database test, không rollback database dev.

Schema có năm ca kiểm ràng buộc và hai ca down; số liệu toàn bộ feature/API/Livewire được tổng hợp trong [bằng chứng B10](B10-20261202.md). Lượt đầu phát hiện assertion so ảnh chụp model vừa tạo với model đọc lại: generated `discrepancy_type` chỉ có sau đọc DB. Đã sửa lấy bản persisted trước khi thử down, giữ phép so đầy đủ sau thao tác; không nới ràng buộc hoặc xóa dữ liệu để làm test đạt.

PHPStan bốn model mới: PASS0 lỗi. Lint và Pint các file schema/model/test/concurrency được sở hữu: PASS. Các kết quả này không thay thế test database.

## OpenAPI

`docs/openapi.yaml` phiên bản0.10.0 có105 paths,126 operations khớp126 route thực,299 schemas và3020 local refs. Lookup có35 operations, thêm bốn result types của trả nguồn. Schema mô tả input versions/ref, kết quả root JSON, reservation/nhận/giải phóng, quyền theo hai đầu và chuỗi confirmation/closure; chưa khai API bù21/20 không có source.

- Structural checker `scripts/check-openapi.php`: PASS YAML/local refs/operation IDs/exact route coverage.
- Python3.15.2, `openapi-spec-validator`0.9.0 trong venv local bị ignore: formal OpenAPI3.1 PASS.
- SHA-256 source cuối: `a5e493bb03186289da5b22014f57de8eb828557d1ce8dc5c79e3803c31b6469a`.
- Artifact: `backend/storage/logs/b10-openapi-structural.json` và `b10-openapi-formal.log`. Log và JUnit runtime bị ignore; bảng này giữ số liệu để tái chạy bằng cấu hình database thử riêng.

## Phần còn lại

B10.04–07 cần hồ sơ compensation 21/20 có proof kiểm kê, hai đầu xác nhận, điều kiện chờ và ghi nguyên tử toàn chuỗi. Trạng thái và việc tiếp theo lấy tại [tiến độ](../implementation-progress.md); browser có bằng chứng riêng trong [B10 browser](B10-browser-20261202.md). Không suy kết quả remote CI hoặc các cổng G-KHO/G-CRM/G-APP từ kiểm tra local.
