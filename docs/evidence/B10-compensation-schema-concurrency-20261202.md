# B10.04–07: schema, OpenAPI và concurrency bù sai số

Ngày kiểm: 02/12/2026. Bằng chứng local cho phần schema và concurrency của hồ sơ bù sai số; không thay thế các kiểm tra functional/API/CRM/trình duyệt trong bằng chứng tổng hợp B10.

## Môi trường và phạm vi

- Windows, PHP 8.4.27, FlyEnv MySQL 9.6.0/InnoDB tại `127.0.0.1:3306`.
- Các lượt dưới đây chỉ dùng schema riêng `marketcrm_cc_test`, với application user riêng chỉ có quyền trên schema đó. Guard được chạy trước mỗi suite và trong từng worker; không chạy test/reset/seed trên database phát triển.
- Connection ghi READ-COMMITTED, UTC, strict SQL và `ONLY_FULL_GROUP_BY`. Hai worker dùng cùng profile và FrozenClock của fixture, hai PID/kết nối MySQL khác nhau.
- Profile `core` và `full` được kiểm riêng. Profile full không đồng nghĩa đã nghiệm thu phần tiền/công nợ.

## Schema và model

Migration mới `2026_12_02_190000_create_transfer_compensation_tables.php` tạo:

1. `transfer_compensations`: hồ sơ EXCESS theo dòng điều chuyển, mode AVAILABLE_STOCK hoặc COUNT_CORRECTION, mã ổn định duy nhất trên dòng gốc, lượng, tình trạng nhận, version, WAITING/POSTING/POSTED/CANCELLED, lý do chờ, snapshot ghi sổ và metadata áp dụng/hủy.
2. `transfer_compensation_confirmations`: lịch sử xác nhận SOURCE/DESTINATION, fingerprint căn cứ, người xác nhận và sequence duy nhất theo hồ sơ/đầu. Không gắn ca hiện tại vào căn cứ để việc đổi ca đơn thuần không tự làm mất xác nhận.
3. `transfer_compensation_postings`: chứng từ COUNT_CORRECTION/SUPPLEMENT_DISPATCH/SUPPLEMENT_RECEIPT. Khóa ngoại ràng buộc cùng hồ sơ, transfer, lượng, đúng đầu, đúng ca/kỳ, tình trạng nhận và người xác nhận của đầu ghi sổ.

Khóa ngoại của căn cứ kiểm kê giữ đúng điểm nguồn/lô/sản phẩm/SELLABLE. Tính âm, trạng thái kiểm kê/ca gốc, sự kiện/movement gốc và lượng chưa được bù được kiểm thêm bằng typed proof nghiệp vụ. Dòng xuất gốc giữ nguyên; reader cộng chứng từ bổ sung POSTED để tính lượng hiệu lực. Ba bước có sự kiện riêng, được ghi trong một transaction. Hồ sơ đang POSTING không xuất hiện như lịch sử điều chuyển đã hoàn tất.

Các CHECK bao gồm coupling mode/correction, lượng dương, version, JSON wait reasons/snapshot, metadata áp dụng/hủy và tình trạng từng bước. `COMPENSATION_RECEIPT` được bổ sung vào liên kết chênh lệch. Down migration kiểm lịch sử trước mọi DDL, từ chối xóa hồ sơ/chứng từ hoặc typed ledger; migration đã áp dụng trước đó không bị sửa. Hai bài kiểm empty down/up M07/M08 đã bổ sung thứ tự rollback/forward 190000.

Ba model khai báo tên bảng tường minh, casts và relations. Fixtures schema là đồ thị khóa ngoại tổng hợp, không được tính như bằng chứng ghi kho bằng action thật.

## Kết quả schema và rollback

| Lượt | Kết quả thực tế | Assertions | Thời gian |
|---|---|---:|---:|
| Core đầu: 7 schema mới, 3 down mới, 2 empty down cũ | 4 PASS, 8 ERROR do model chọn bảng số ít | 227 toàn lượt | 590.171 s |
| Core retry đúng 8 ca ảnh hưởng sau sửa model table | 8/8 PASS | 259 | 178.438 s |

Bốn ca PASS lượt đầu: empty compensation down/up (8 assertions), typed-ledger refusal (8), empty return down/up (5), empty M07 down/up (16). Chúng không phụ thuộc ánh xạ model đã sửa. Tổng **12 ca unique đều có PASS qua 4+8 lượt**, với **296 assertions trong các kết quả PASS**; không gọi đây là một batch 12 ca sạch.

Artifacts local:

- `backend/storage/logs/b10-compensation-schema-core-junit.xml`
- `backend/storage/logs/b10-compensation-schema-core-retry-junit.xml`

Không chạy lại toàn bộ schema/down trên full; migration core đã được tạo trong lượt concurrency full.

## Concurrency bằng action và MySQL thật

`tests/Concurrency/Core/TransferCompensations` dùng fixture từ `tests/Feature/Core/TransferCompensations/TransferCompensationTestCase.php`: nhập đầu kỳ 21 kg → xuất 20 → đích cân 21/ghi sổ 20 và giữ EXCESS 1 → nguồn kiểm kê/chốt giảm 1 → mở ca nguồn kỳ sau. Hai tài khoản riêng xác nhận hai đầu. Căn cứ đóng ca được tạo bằng action thật, không chỉnh SQL để giả trạng thái CLOSED.

Bảy ca cho mỗi profile:

1. Hai resolve với key khác nhau trên cùng hồ sơ: chỉ một chuỗi POSTED; bên sau bị xung đột version.
2. Hai hồ sơ cùng EXCESS và dòng kiểm kê: một POSTED, hồ sơ còn lại WAITING, không phát sinh thêm chứng từ/sự kiện.
3. Hai transfer có EXCESS riêng dùng chung một dòng điều chỉnh âm: tổng bù không vượt 1 kg; hồ sơ sau chờ do hết capacity gốc, dù EXCESS riêng vẫn còn.
4. Resolve trước BeginStockCount tại nguồn: kiểm kê chụp số dư sau chuỗi.
5. BeginStockCount tại nguồn trước resolve: hồ sơ WAITING với SOURCE_SHIFT_COUNTING, không ghi bước nào.
6. Resolve trước BeginStockCount tại đích: kiểm kê chụp 21 kg, không còn EXCESS chờ.
7. BeginStockCount tại đích trước resolve: hồ sơ WAITING với DESTINATION_SHIFT_COUNTING, số ghi sổ vẫn 20 kg và EXCESS vẫn 1 kg.

Harness quan sát SQL contender thực sự chờ Site SELECT FOR UPDATE hoặc khóa ngoại của request claim bằng MySQL PROCESSLIST. Kiểm tra các worker khác PID/connection, đọc lại sau khóa, transaction level 0 khi trả kết quả, request/audit không nhân đôi, đúng số chứng từ/movement và `crm:reconcile-inventory` khớp sau từng ca. Config/token/credential chỉ ở thư mục tạm private; INSERT values bị loại khỏi evidence log và thư mục tạm được dọn sau mỗi ca.

| Lượt | Kết quả | Assertions | Thời gian |
|---|---|---:|---:|
| Core đầu, trùng lúc source fingerprint/history proof được cập nhật | 2 PASS, 5 FAIL (kỳ vọng POSTED nhưng nhận WAITING) | 150 | 76.068 s |
| Core mới hoàn toàn sau khi chốt source proof | **7/7 PASS** | **271** | **164.035 s** |
| Full trên source proof đã chốt | **7/7 PASS** | **271** | **168.125 s** |

Lượt đầu được chạy lại vì source facts của tiến trình cha và worker có thể khác nhau trong lúc cập nhật; log ghi SOURCE_CONFIRMATION_REQUIRED/DESTINATION_CONFIRMATION_REQUIRED. Không dùng lượt đó làm acceptance. Các lượt PASS mới dùng tiến trình mới và không sửa source giữa lúc chạy.

Artifacts local:

- `backend/storage/logs/b10-compensation-concurrency-core-junit.xml` — lượt đầu chưa đạt.
- `backend/storage/logs/b10-compensation-concurrency-core-final-junit.xml` — core final PASS.
- `backend/storage/logs/b10-compensation-concurrency-full-junit.xml` — full PASS.
- `backend/storage/logs/transfer-compensation-concurrency.jsonl` — dấu vết process/connection/khóa theo từng lượt và scenario.

Lệnh dùng runner local, process-local database override và guard, không sửa `.env`:

```powershell
rtk proxy .runtime/php84/php.exe .runtime/run-cc-tests.php core tests/Concurrency/Core/TransferCompensations --log-junit=storage/logs/b10-compensation-concurrency-core-final-junit.xml
rtk proxy .runtime/php84/php.exe .runtime/run-cc-tests.php full tests/Concurrency/Core/TransferCompensations --log-junit=storage/logs/b10-compensation-concurrency-full-junit.xml
```

Runner/config trong `.runtime` là tài nguyên local ignored. Cần provision test schema/user riêng trên máy mới; không tái sử dụng credential của database phát triển.

## Hồi quy các luồng dùng chung sau compensation

Sau các lượt final concurrency, chạy một batch core gồm đúng 16 file functional bị ảnh hưởng bởi `TransferLineState`, `StockSourceRegistry` và `TransferResource`. Không chọn các lớp Schema/Down đã được kiểm riêng ở trên. Số liệu lấy từ JUnit thực chạy:

| Nhóm | Cases PASS | Assertions |
|---|---:|---:|
| B09 Transfers functional | 40 | 363 |
| B10 Return functional, gồm replay/authorization UI mới | 32 | 344 |
| Inventory TransitBoundary/TransitQueries và StockCounts TransferObservations | 10 | 94 |
| **Tổng một batch core sạch** | **82/82** | **801** |

Thời gian **349.575 s**. Không có lỗi hoặc ca bỏ qua cần sửa. Guard đã PASS trước batch; chỉ dùng `marketcrm_cc_test`, không chạy song song suite khác trên schema này. Không lặp full 82 ca trong checkpoint này; full gate rộng hơn thuộc B12. Artifact local: `backend/storage/logs/b10-compensation-affected-core-junit.xml`.

## OpenAPI và kiểm tra tĩnh

`docs/openapi.yaml` version **0.10.1** mô tả 8 endpoint compensation, 39 operation lookup, response WAITING HTTP 200, preview và token, xác nhận hai đầu, hồ sơ/căn cứ/chuỗi chứng từ và movement detail. Transfer detail có danh sách hồ sơ, quyền theo điểm và lượng bổ sung; discrepancy links có đúng loại và ID hồ sơ nullable. Command snapshot có `posted_at` nullable; preview có `transfer_version`. NotificationSource có producer và route compensation thật.

- Structural checker: **PASS 134/134 operations**, 113 paths, 327 schemas, 3275 local references.
- Formal OpenAPI 3.1 validator: **PASS**, `openapi-spec-validator 0.9.0` trong venv local riêng.
- SHA256 OpenAPI: `6eb2bfd18536dfe9a8b775cda705dfb964893a453b251e7ab5eca03a7ea79960`.
- PHP syntax/Pint của migration, models và tests sở hữu: PASS. PHPStan ba model mới: 0 errors. `git diff --check`: PASS.
- Logs local: `backend/storage/logs/b10-compensation-openapi-structural.json`, `backend/storage/logs/b10-compensation-openapi-formal.log`.

Xem [bằng chứng tổng hợp B10](B10-20261202.md) và [checkpoint schema/concurrency trả nguồn trước đó](B10-schema-concurrency-20261202.md). Các kiểm tra functional, API/Livewire, notification, fault injection và Dusk được báo riêng; bằng chứng này không tự đóng các cổng G-KHO/G-CRM hoặc phạm vi Flutter/pilot.
