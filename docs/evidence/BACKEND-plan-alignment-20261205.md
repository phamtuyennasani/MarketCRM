# Đồng bộ backend và plan — 05/12/2026

## Phạm vi và nguồn

Đối chiếu và sửa các lỗi backend/contract đã tìm thấy theo kiến trúc Laravel API, Vue CRM văn phòng và Flutter tác nghiệp tại một sạp. Nguồn là `origin/main` revision `a923f43`; thay đổi nằm trong commit chứa biên bản này, trên nhánh làm việc `codex/backend-plan-alignment`.

Checkout ban đầu đang ở `5bfac45` và có thay đổi UI chưa commit. Đợt sửa dùng worktree sạch từ remote hiện hành, không đưa các thay đổi UI đó vào commit hoặc sửa/xóa chúng. Không phục hồi Livewire, writer điều chuyển, POS Office hoặc luồng duyệt trả hàng thủ công cho chứng từ mới.

## Các lỗi đã sửa

| Checklist | Thay đổi và kiểm chứng chính |
|---|---|
| ALIGN01 | Hai job notification dùng `Queueable::afterCommit()` thay khai báo property không tương thích trait; kiểm nạp/serialize, dispatch qua transaction commit/rollback và không tạo trùng inbox/delivery. Gateway giả lập không chứng minh FCM giao tới thiết bị đúng một lần. |
| ALIGN02 | Bắt lỗi enqueue sau commit, log mã sự kiện/lớp lỗi, giữ kết quả ghi sổ và outbox để phục hồi; test queue lỗi rồi scheduler xử lý lại. |
| ALIGN03 | Chỉ FCM `UNREGISTERED` chứng minh token không còn hợp lệ; HTTP 404 chung là lỗi cấu hình, giữ binding và cho retry. HTTP được giả lập; không gửi FCM thật. |
| ALIGN04 | Bỏ `POST /api/office/v1/shifts/{shift}/close` và `POST /api/office/v1/cash-sources`; kiểm request sai kênh không ghi dữ liệu, giữ API mobile tương ứng. |
| ALIGN05 | Bổ sung trạng thái tài chính hiện tại vào POST/list/detail/recovery trả hàng. Giữ `financial_status`, cách chia settlement và claim kho bất biến; cập nhật trạng thái sau chi thực tế. Replay/recovery che `recipient_reference` khi mất `customers.view`. Giữ chặn writer điều chuyển và đọc lịch sử. |
| ALIGN06 | Bổ sung các quyền quỹ/ca/hàng HOLD vào chính sách nhân viên một sạp; điều chỉnh tồn bắt buộc cả `expected_qty_before` và `expected_balance_version`, từ chối thiếu/null/cũ; read API trả `balance_version`. Chặn đọc siêu dữ liệu giá lô không có lịch sử tại sạp trong quyền. |
| ALIGN07 | Sửa DTO mobile DEBT_FIRST (`settlement_policy`, enum beneficiary, input version/reference, settlement result và current status); Office v1.1.0 có payload cụ thể, filter tổng nhiều sạp, phân trang, cookie/CSRF và schema dùng chung. Thêm generator cùng kiểm tra drift. Response Office chuyển URL ảnh/CSV sang kênh cookie sau command/recovery, giữ claim gốc và URL mobile; kiểm replay hai kênh và ACL nguồn. |
| ALIGN08 | Đồng bộ Agent, hai plan, kiến trúc, scope và handoff; giữ baseline lịch sử B210/278, RW13/46, Flutter0/68. Phân biệt backend với Vue/Flutter và push/thiết bị chưa triển khai/nghiệm thu. |

Office GET detail/PUT danh mục nhận tham số route `{id}` trước default `kind`, sửa lỗi 404 ở cả sản phẩm, nhà cung cấp, khách hàng và lý do; regression HTTP kiểm tạo, đọc, cập nhật, archive và version cũ.

Ba dịch vụ preview token dùng đúng `StringEncrypter`, xử lý sáu lỗi PHPStan. Bộ test cũ cũng được sửa theo scope hiện tại: dùng fixture chứng từ/ledger lịch sử cho báo cáo điều chuyển, fixture manual split chỉ trong database test và khôi phục binding bằng `finally`; luồng trả mới vẫn dùng DEBT_FIRST. Ba nhóm concurrency ghi điều chuyển đã ngừng áp dụng được lưu tại `drafts/retired-transfer-concurrency/`, kèm lý do và coverage thay thế; không mở lại writer để làm test đạt. Kiểm snapshot báo cáo hai tiến trình dùng một transaction điều chỉnh hai lô trong cùng sạp. Inventory bảng của test luôn truyền database hiện tại thay vì liệt kê mọi schema tài khoản có quyền thấy; hai unit regression kiểm SQL metadata và từ chối database rỗng. Ba worker concurrency bán/trả/kiểm kê bỏ biến profile cũ chưa định nghĩa, giữ guard database và kiểm scenario/role.

Các fixture migration cập nhật đúng số file hiện hành: 26 core và 33 toàn bộ, vẫn giữ hash cột cũ, migration row và kiểm native FK/CHECK. Checkpoint M10/B15 tháo và khôi phục đầy đủ dependency DEBT_FIRST, giữ policy, năm CHECK và ID/batch migration gốc; fixture manual split khôi phục cả binding transient và instance dùng chung khi lỗi. Sửa signature/import của adapter lịch sử, thêm unit nạp sớm các adapter còn dùng để tránh PHP fatal cuối suite.

## Môi trường kiểm tra

- PHP CLI `8.4.27`, Composer `2.8.11`; dependencies cài theo `backend/composer.lock`. Chọn executable PHP 8.4 trực tiếp vì shell mặc định hiện trỏ PHP 8.5; `composer check-platform-reqs --no-dev` bằng PHP 8.4 đạt.
- MySQL `9.6.0`, native foreign keys ON, `foreign_key_checks=1`.
- Instance MySQL tạm do đợt kiểm tra sở hữu, port `23316`, hai schema riêng `marketcrm_alignment_test` (suite Core/Payments) và `marketcrm_alignment_races_test` (kiểm tra lại Shifts/Office và concurrency), tài khoản test riêng. Mỗi tiến trình chỉ allowlist đúng schema của nó; guard/lease tách biệt nên hai nhóm có thể chạy song song mà không chia sẻ fixture. Credential và APP_KEY chỉ nằm trong cấu hình private bị Git bỏ qua và thư mục tạm của đợt kiểm tra, không ghi vào bằng chứng.
- OpenAPI/PHPStan chạy với database bị chặn hoặc kết nối offline. Không chạy migration, seed, ghi hoặc reset database ứng dụng nguồn.

## Kiểm tra thực chạy

Lệnh PHPUnit/Pint/PHPStan dưới đây chạy trong `backend`; script OpenAPI chạy từ gốc repository. `php` trong bảng là executable PHP 8.4.27 đã xác minh, không dùng PHP mặc định của shell. Kết quả cuối được đối chiếu bằng inventory hiện hành và từng mã test trong [JSON bằng chứng](BACKEND-plan-alignment-20261205-results.json), không cộng lặp các targeted test.

| Kiểm tra | Kết quả |
|---|---|
| `vendor/bin/pint --test --dirty` | PASS |
| `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` với DB offline | PASS, 0 lỗi |
| `php -d memory_limit=1G vendor/bin/phpunit --testsuite Unit` | PASS một lượt toàn bộ, 1.101 tests / 8.989 assertions |
| Core + Payments: quét rộng, chạy tiếp và chạy lại các ca lỗi | Đủ 1.314/1.314 mã test hiện hành có kết quả cuối PASS; không thiếu hoặc còn ca lỗi |
| CoreConcurrency + PaymentsConcurrency: lượt chính và chạy lại ba worker đã sửa | Đủ 129/129 mã test có kết quả cuối PASS; 3.928 assertions của các kết quả PASS cuối |
| `php scripts/sync-office-openapi.php --check` | PASS, output tái tạo ổn định |
| `php scripts/check-openapi.php` | PASS: mobile 210/210 operation, 184 paths, 604 schemas; Office 177/177 operation, 150 paths, 52 schema riêng |
| Các lỗi trước đó + toàn bộ Office HTTP | PASS, 31 tests / 767 assertions |
| ReturnStockSourceProof sau sửa adapter | PASS, 17 tests / 30 assertions |
| Phần Feature chạy tiếp đầu tiên | 96 PASS / 1 lỗi số migration cũ; đã sửa và chạy lại |
| Phần Feature cuối sau sửa count | PASS, 38 tests / 374 assertions |
| Khôi phục dependency DEBT_FIRST ở checkpoint M10/B15 | PASS, 5 tests / 75 assertions |
| Ba worker concurrency bán/trả/kiểm kê | PASS, 20 tests / 730 assertions sau sửa biến profile cũ |

OpenAPI checker xác minh YAML, tham chiếu local giữa hai tệp, operation ID duy nhất, JSON payload/envelope Office và độ phủ route chính xác với kết nối database bị chặn. Negative tests từ chối remote/missing/outside reference, requestBody/response `$ref` rỗng, JSON thiếu schema và envelope `data` không có cấu trúc. Đây không phải bộ kiểm mọi giá trị runtime theo mọi field DTO; các regression nghiệp vụ/HTTP kiểm riêng các hành vi đã sửa.

Các lượt đầu phát hiện và đã xử lý: fixture cha bị xóa làm suite không discovery được; test manual approval cũ tạo nhầm DEBT_FIRST; so sánh thứ tự key JSON của MySQL; checkpoint B08 chưa tháo/khôi phục migration DEBT_FIRST phụ thuộc; fixture báo cáo chưa chốt kiểm kê để tạo dòng điều chỉnh. Một lượt song song dùng chung tài khoản MySQL cho hai schema làm Laravel liệt kê trùng tên bảng; đã tách user theo schema, giới hạn inventory vào database hiện tại và chạy lại thành công các ca liên quan. Lượt suite rộng đầu dừng do PHP CLI mặc định chỉ 128 MB sau 246 test đạt. Một lượt chẩn đoán chạy PHP 8.5 được dừng chủ động; các cổng kiểm tra cuối chạy lại bằng PHP 8.4.27 và `memory_limit=1G`.

Lượt Core/Payments rộng bằng PHP8.4 ghi nhận 1.159 ca kết thúc (1.135 PASS, 16 error, 8 failure), rồi dừng bởi adapter legacy không khớp interface; JUnit của lượt này chưa hoàn tất nên dùng progress log không chứa payload để giữ đúng danh tính/trạng thái từng ca. Đã sửa lỗi, chạy lại 31 ca, chạy riêng 17 ca source proof, chạy tiếp 97 ca (96 PASS, một count cũ) và lượt cuối 38 ca đạt. Concurrency lượt đầu có 109 PASS/20 error; cả 20 ca được chạy lại đạt sau sửa worker. Vì vậy kết luận 1.314 Feature và 129 concurrency là **độ phủ cuối theo từng mã test qua nhiều lượt**, không tuyên bố một lệnh full-suite duy nhất đã đạt. JSON giữ checksum nguồn, kết quả ban đầu, số inventory và nguồn PASS cuối của từng ca.

## Database, giới hạn và bàn giao

Database ứng dụng nguồn không thay đổi schema/dữ liệu, vì vậy không tạo backup SQL mới và không dọn bộ SQL/manifest hiện hành. DDL/fixture chỉ chạy trong database kiểm thử biệt lập. Sau kiểm tra đã xác minh không còn worker, dừng instance MySQL tạm và xóa datadir, credential cùng `.env.testing` do đợt này tạo. Log kiểm thử được giữ trong `backend/storage/logs` bị Git bỏ qua; JSON bằng chứng được commit.

Kết quả này không thay nghiệm thu Vue UI, Flutter, FCM/APNs trên thiết bị thật hoặc WebSocket qua mạng triển khai. B19 browser/backup fixture còn tham chiếu writer legacy đã thu hồi, được đánh dấu là tài liệu/tool lịch sử; không dùng chúng làm bằng chứng revision hiện hành và không nới guard để chạy. Không tăng checkbox nghiệm thu client hay đổi kết luận CI từ kết quả local.
