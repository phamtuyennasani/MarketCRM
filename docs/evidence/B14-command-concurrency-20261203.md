# B14 — kiểm chứng lệnh và cạnh tranh hai tiến trình

Ngày 03/12/2026. Bằng chứng giới hạn ở các test dưới đây; không thay kết quả schema/API/CRM/browser, hồi quy toàn ứng dụng hoặc gate B14. Không cập nhật checklist từ tài liệu này.

## Môi trường và phạm vi

PHP 8.4 qua `scripts/php.sh`; MySQL 9.6 native foreign keys ON tại sandbox riêng. Hai slot test `commands` và `concurrency` có database, storage, cache và tài khoản hạn chế riêng; không sửa `.env` hoặc database dev. Fixture mở tồn/ca/kiểm kê/chốt kho, nhập nợ đầu và mở phiên quỹ dùng lệnh thật; metadata ACTIVE là fixture B19. Việc bật runtime trong test không cho phép vận hành tiền thật trước B19.

Các file kiểm thử:

- `backend/tests/Feature/Payments/Checkout/CheckoutCommandTestCase.php`, `CommandsTest.php`.
- `backend/tests/Concurrency/Payments/Checkout/CheckoutConcurrencyTest.php`, `CheckoutProcessHarness.php`, `ObservedStatement.php`, `worker.php`.

## Kết quả cuối

| Phạm vi | Kết quả | Thời gian JUnit | Artifact / SHA-256 |
|---|---|---|---|
| Commands, full | **28 ca / 594 assertions PASS** | 28.053997 s | `backend/storage/logs/b14-commands-final-junit.xml`; `43a6b7388c439b98077658ebf2b437f6efb0b7df6fd07105e6d1565a6e0fffa6` |
| Concurrency, full | **9 ca / 348 assertions PASS** | 17.113331 s | `backend/storage/logs/b14-concurrency-final-junit.xml`; `260d4f606723de52a5f4ed4c1afde9d49e30d5a7295472ac47b79da97fb1557d` |

Cả hai artifact có 0 failure, 0 error, 0 skipped. Discovery từ các phương thức và data providers có 28/28 và 9/9 unique IDs; không dùng suite rỗng làm bằng chứng. Sáu file test/harness qua Pint. Đây không phải kết quả PHPStan hoặc full regression.

Lệnh từ gốc repository (runner sandbox local ignored):

```sh
scripts/php.sh .runtime/verify-b14.php commands full commands-final tests/Feature/Payments/Checkout/CommandsTest.php
scripts/php.sh .runtime/verify-b14.php concurrency full concurrency-final tests/Concurrency/Payments/Checkout
```

## Những gì được chứng minh

Commands dùng literal oracle D=1.000.000/S=400.000 với P=0/250.000/400.000/700.000/1.500.000; kiểm FIFO thật hai lô 8+2, split, snapshot, versions và replay không ghi thêm. Thu nợ độc lập trả lại tiền thừa, không đổi sale/stock/revenue hoặc snapshot thanh toán ban đầu. S=0 có snapshot PAID, chỉ thu nợ cũ nếu có, không component/receipt 0đ. NO_COLLECTION không cấp token và post không để lại claim. Wholesale thiếu READY bị chặn dù trả đủ. D tối đa với đơn mới trả đủ không bị lỗi vì phép cộng trung gian không cần thiết; tràn số dư thật bị chặn.

13 điểm lỗi được tiêm **sau câu SQL ghi thực tế**: sale, item, receipt, component, snapshot, stock movement, cash event, receivable entry, account projection, cash projection, finalize snapshot, audit và request result. Hash tất cả bảng sau rollback khớp trước lệnh; retry cùng input/key thành công một bộ, replay không ghi thêm; inventory/cash/receivables reconcile đạt. Không mock FIFO, calculator hoặc typed source proof để tạo kết quả mong muốn.

Concurrency có 2 process/PID và 2 MySQL connection riêng, fixture đã commit, READ COMMITTED cho writer, frozen clock giống nhau và transaction level trở về 0. Bảy race tuần tự hóa bằng Site lock có PROCESSLIST quan sát request claim hoặc SELECT Site FOR UPDATE đang chờ; filesystem signals chọn thứ tự dựa trên khóa thật, polling không dùng thời gian ngủ để giả định bên thắng.

| Kịch bản | Kết quả trọng tâm |
|---|---|
| Collect / collect | Chỉ một lần thu; người đến sau đọc D/quỹ đã commit và nhận SETTLEMENT_PREVIEW_STALE; không claim/audit/receipt/event/entry thừa |
| Checkout / collect, hai thứ tự | Tiền thừa đã xác nhận 100.000 không bị thay âm thầm; bản cũ stale; preview mới cho tiền thừa checkout 1.100.000 |
| Cùng key collect | Chờ transaction đầu rồi replay đúng một receipt, cash event và debt entry |
| Preview / collection commit | Preview giữ account/session/split/stock cùng snapshot RR cũ, không ghép D mới với session cũ; preview sau commit phản ánh bộ mới |
| Money / core BeginCount, hai thứ tự | Core count bị SHIFT_CASH_CLOSE_REQUIRED, không đổi ca tiền thành COUNTING; thu nợ vẫn commit đúng một lần |
| Readiness đổi trong lúc chờ | Controller giữ Site rồi đổi session sang COUNTING; collector chờ đọc lại và bị CASH_SESSION_COUNTING, không ghi sổ. Đây chỉ là fixture readiness, không nghiệm thu B17 |
| Deadlock FK nâng cấp khóa | Hai INSERT request_results thật giữ FK shared lock trước Site FOR UPDATE, MySQL phát sinh 1213; Runner retry toàn lệnh, sau đó victim từ chối preview stale |

Ở lượt cuối deadlock, worker A PID 7822 có 2 lần claim và PDO báo **1213 thật** tại SELECT sites FOR UPDATE; worker B PID 7823 có 1 lần claim và commit. D còn 900.000, quỹ tăng 100.000, chỉ một receipt/event/entry; loser không có claim hoặc audit. `ObservedStatement` chỉ quan sát và ném lại PDOException từ server, không tạo lỗi giả. Kết quả chứng minh retry giữ toàn vẹn; không tuyên bố loại bỏ deadlock hoặc thay đổi CommandRunner.

Proof JSONL nằm ở `.runtime/b14-concurrency-storage/logs/checkout-concurrency.jsonl`, mode 0600. Có đủ chín scenario cuối. Artifact giữ PID/connection, shape SQL đã bỏ bindings, versions và kết quả; kiểm key không có preview_token/password/username. Không giữ nguyên PROCESSLIST INSERT vì có token. File cấu hình có credentials/token chỉ nằm trong thư mục 0700/file 0600 và bị xóa sau worker.

## Lượt chưa đạt đã được thay thế

Lượt Commands đầu 28 ca có 27 pass/591 assertions và 1 error ở **fixture** replay: raw UPDATE shift CLOSED thiếu closed_by/closed_at, bị CHECK chặn. Đã bổ sung metadata hợp lệ cho shift và cash session; targeted replay **1/5 PASS**, sau đó toàn bộ Commands cuối **28/594 PASS**. Không hạ CHECK hoặc production guard để làm test xanh. Fixture CLOSED trong test chỉ chứng minh replay qua trạng thái đóng; không thay quy trình chốt quỹ B17.

Concurrency đầu **8/305 PASS**, sau đó bổ sung ca deadlock thật targeted **1/44 PASS**, rồi chạy đủ bản cuối **9/348 PASS**. Không cộng các lượt chạy lại thành số ca riêng.

## Giới hạn

Chưa có ca timeout 1205 thật trong phạm vi này; 1213 đã có bằng chứng thực. Không dùng kết quả này thay test sửa phiếu/hoàn tiền B15–B17, full migration/recovery, source-forgery riêng, permissions/API/Livewire/browser hoặc hồi quy core/full. Các slot đã kết thúc exit 0 và nhả cho người điều phối; không có worker còn chạy từ harness.
