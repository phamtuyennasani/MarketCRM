# B13 — schema nền công nợ và quỹ, 03/12/2026

Trạng thái **kiểm chứng từng phần, chưa hoàn tất B13**. Làm trên working diff sau baseline `1baba35`; giữ nguyên các thay đổi có sẵn. PHP8.4.27, MySQL9.6.0 FlyEnv3306, native FK ON, session FK ON. Không migrate/seed/fresh database phát triển và không kích hoạt thu tiền tại điểm bán.

## Kết quả đã chạy

SchemaFoundation12ca và SchemaUpgrade2ca: **14tests/110assertions PASS**, exit0, không failure/error/skip,220.179s. Database và tài khoản riêng `marketcrm_b13_full_20261203_fc95b18401`, storage/view/bootstrap/cache trong thư mục riêng trên C, guard danh tính/quyền chạy trước DDL. Không dùng tài khoản test này cho schema khác.

Lệnh thực chạy từ gốc repo (runner local bị gitignore):

```powershell
rtk proxy .runtime/php84/php.exe .runtime/run-b13-tests.php run full schema-first-fixed tests/Feature/Payments/Opening/SchemaFoundationTest.php tests/Feature/Payments/Opening/SchemaUpgradeTest.php
```

JUnit: `C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-full-fc95b18401/storage/logs/schema-first-fixed-junit.xml`, SHA256 `d9ef92a7c63807813015ba5832ba883e087622d459c10e7e6aa5a46eab23c4c4`. Progress: `backend/storage/logs/b13-full-schema-first-fixed-fc95b18401.jsonl`.

Phạm vi: M08 tạo11bảng, unique tài khoản khách/điểm, ledger/source/semantic-leg, scope FK thật và CHECK chống NULL bypass; cash-session FK tới đúng mode STOCK_AND_CASH/ca/điểm/kỳ; chu trình FK session/use/event hoàn tất trong cùng transaction; native-zero cần proof đúng epoch/origin. Raw inserts sai bị MySQL từ chối. Empty down/up đúng dependency; down có lịch sử kể cả0 bị chặn. Upgrade core→full giữ hash dữ liệu nghiệp vụ core và không tự sinh nợ hoặc thu tiền.

Partial-DDL test chứng minh MySQL đã để lại một phần schema sau fault và retry bị từ chối an toàn. **Chưa thay thế kiểm chứng backup→restore→forward-migrate/reconcile toàn bộ M08**. Partial schema chỉ thuộc database kiểm thử được guard; không xóa dữ liệu phát triển để chạy lại.

Lần discovery `schema-first` trước đó lỗi helper trùng visibility và trait conflict, chưa chạy DDL/test. Đã sửa fixture rồi chạy lại toàn bộ14ca; giữ log lỗi gốc.

## Phần còn chờ tại thời điểm chốt schema

Receivables, Cash, process races, API/Livewire, browser, core-only boundary và hồi quy Core/CoreConcurrency trên cả core/full còn đang chạy hoặc chưa chạy đủ. Các lỗi phát hiện trong smoke được giữ bằng chứng và chạy lại với nhãn riêng, không cộng dồn thành full PASS. Chưa tick B13.K1/K2/D1 hoặc đổi G-CRM.

Cập nhật cuối sau checkpoint schema: [tổng hợp B13](B13-payments-foundation-20261203.md) xác nhận87/623Payments/Concurrency, browser3/75, SQL recoveryM08 và hồi quy core954/12442/full954/12453 PASS, đủIDs/0skip. B13.K1/K2/D1 đã đóng; G-CRM vẫn chưa đạt. Đoạn còn chờ ở trên là lịch sử tại thời điểm chốt schema, không phải trạng thái B13 hiện tại.

Public mở ca đã dùng policy core/full: core/PREPARING tiếp tục STOCK_ONLY; LEGACY_FROZEN bị khóa; ACTIVE không được âm thầm quay về kho cũ. B13 chặn public cash opening bằng `PAYMENTS_ACTIVATION_PENDING`; primitive mở quỹ hiện chỉ được kiểm qua caller riêng trong tests. B19 phải nối mở ca/quỹ nguyên tử cùng admission và các luồng tài chính đã nghiệm thu.
