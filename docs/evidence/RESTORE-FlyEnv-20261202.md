# Khôi phục database vào FlyEnv và chuyển MySQL 9.6

Ngày 02/12/2026, người dùng yêu cầu nhập bản SQL có sẵn vào MySQL FlyEnv và xác nhận chuyển dự án sang phiên bản 9.6.0 đang chạy. Source nền `1baba35` cùng working diff của phiên này; thay đổi môi trường không thay quy tắc kho, FIFO, tiền hoặc công nợ.

## Nguồn và đích

- Nguồn: `backups/database/marketcrm_dev-20261202T104008Z.sql`, được tạo trên MySQL 8.4.13, schema trước M07.
- SHA-256: `0132039f85127d6372561ca0eced706cd297fe1df5c2b14228af150e431cc302`, 177.357 bytes, khớp manifest.
- Git checkout Windows ban đầu đổi LF thành CRLF. Đã kiểm checksum sau chuẩn hóa trước nhập, khôi phục đúng byte LF của nguồn và thêm `.gitattributes` để giữ checksum cho SQL. Không sửa câu lệnh hoặc dữ liệu của dump.
- Đích: `marketcrm_dev`, MySQL 9.6.0 do FlyEnv quản lý, localhost:3306. Đã xác minh đích trống trước nhập; không ghi đè database có dữ liệu.
- `.env` dùng cấu hình FlyEnv do người dùng cung cấp; không lưu credential hoặc APP_KEY trong tài liệu/Git.

## Kiểm chứng trước nâng cấp schema

Import bằng MySQL client từ file SQL đã kiểm checksum, exit 0. File cấu hình client chứa credential chỉ nằm trong runtime bị ignore và được gỡ sau import. Kiểm dữ liệu bằng transaction REPEATABLE READ/READ ONLY:

| Nội dung | Kết quả |
|---|---|
| Tập bảng và số dòng từng bảng | Khớp 66/66 bảng, 242/242 dòng |
| Khóa ngoại | Kiểm 147 FK, 0 dòng mồ côi |
| CHECK constraints | Kiểm 100 CHECK, đều ENFORCED, 0 vi phạm |
| Migrations | 17 bản ghi khớp manifest, M07 còn chờ |
| `artisan crm:reconcile-inventory` | PASS, kho khớp sổ, 0 sai lệch |

Đối chiếu lần này xác minh số dòng, khóa ngoại, CHECK và sổ kho; không nhận là phép so hash nội dung từng bảng/schema giống kết quả restore 8.4 lịch sử. MySQL đích khác phiên bản nguồn.

## Nâng cấp cho source hiện tại

Chạy bằng PHP 8.4.27 trong backend:

```text
artisan config:clear
artisan migrate:status --path=database/migrations/core
artisan crm:reconcile-inventory
artisan migrate --path=database/migrations/core --no-interaction
artisan crm:reconcile-inventory
```

M07 `2026_12_02_170000_create_transfer_tables` hoàn tất khoảng 9 giây, không seed lại dữ liệu. Đối soát kho sau nâng cấp tiếp tục PASS. Kiểm chỉ đọc sau nâng cấp: 77 bảng, 11 bảng mới đều rỗng, 66 bảng cũ giữ số dòng ngoại trừ migrations tăng 1; tổng 243 dòng và 18 migrations.

## Môi trường kiểm thử và tài liệu

Tạo riêng `marketcrm_test` và `marketcrm_browser_test` trên FlyEnv từ trạng thái chưa có dữ liệu; mỗi database có tài khoản chỉ được cấp quyền trên chính database đó. Đã kiểm trực tiếp hai tài khoản không đọc được `marketcrm_dev.users` (MySQL 1142). Hai file môi trường thử dùng 127.0.0.1:3306 và guard đạt; chúng không dùng tài khoản root của dev.

Connection thử thực tế: MySQL 9.6.0, InnoDB, READ-COMMITTED, time_zone +00:00, strict/ONLY_FULL_GROUP_BY, utf8mb4_0900_ai_ci, flush1/sync1. Instance 8.4 tạm do phiên này tạo ở13306/13307 đã shutdown graceful; giữ data, không thay đổi process FlyEnv.

Plan nghiệp vụ 1.9, checklist kỹ thuật 1.6, prompt, README, tài liệu vận hành, bootstrap assertion và CI được chuyển sang 9.6.0. Image CI khóa `mysql:9.6.0`, không dùng latest. Helper Bash kiểm phiên bản server/binary và từ chối tự nâng data directory cũ. [MySQL 9.6 release notes](https://dev.mysql.com/doc/relnotes/mysql/9.7/en/news-9-6-0.html), [Docker image 9.6.0](https://hub.docker.com/layers/library/mysql/9.6.0/images/sha256-a0a8658e3ccc3896b4bd0a615d274265ab0f539a48513e76de47278324f4a86b).

Các kết quả kiểm thử 8.4 trong tài liệu cũ giữ nguyên lịch sử. Hồi quy 9.6, browser và B09 theo [bằng chứng MySQL 9.6](B09-mysql96-20261202.md); không suy nghiệm thu toàn bộ từ việc restore thành công. G-KHO/G-CRM/G-APP và CI remote vẫn cần kiểm chứng riêng.
