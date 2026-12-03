# Bản sao database CRM

Snapshot đầy đủ schema và dữ liệu của **marketcrm_dev**, lưu dưới dạng SQL không mã hóa theo yêu cầu. Không sao lưu database test/browser hoặc tài khoản và quyền MySQL server.

| File | Nội dung |
|---|---|
| [marketcrm_dev-20261203T002852Z.sql](marketcrm_dev-20261203T002852Z.sql) | **Mới nhất:** snapshot 03/12/2026 lúc 00:28:52 UTC (07:28:52 giờ Việt Nam), MySQL 9.6.0, 88 bảng / 251 dòng / 22 migrations / 266.508 bytes |
| [marketcrm_dev-20261203T002852Z.manifest.json](marketcrm_dev-20261203T002852Z.manifest.json) | SHA-256, tổng số bảng/dòng, hash chuẩn hóa schema/dữ liệu và kết quả restore riêng của snapshot mới nhất |
| [marketcrm_dev-20261202T104008Z.sql](marketcrm_dev-20261202T104008Z.sql) | Snapshot ngày02/12/2026 lúc10:40:08UTC (17:40:08 giờ Việt Nam), 66 bảng / 242 dòng / 177.357bytes |
| [marketcrm_dev-20261202T104008Z.manifest.json](marketcrm_dev-20261202T104008Z.manifest.json) | SHA-256, phiên bản nguồn/MySQL, danh sách migrations, số dòng và hash dữ liệu/schema từng bảng, kết quả khôi phục |

Snapshot mới nhất chứa nguyên schema và dữ liệu database dev, được đưa vào Git theo yêu cầu. SHA-256 của SQL là `2f6c544e12f69900e135decf212b52e0c2b4af37eca67aa64fdc90d5dd7c7cfb`. Đã import vào database trống riêng và đối chiếu schema/dữ liệu chuẩn hóa khớp hoàn toàn; kiểm 238 khóa ngoại và 137 CHECK constraints, không có dòng mồ côi hoặc vi phạm. Database nguồn giữ nguyên trong thời gian chụp; database/tài khoản restore tạm đã được dọn sau khi kiểm tra đạt. Xem [checkpoint](../../docs/evidence/CHECKPOINT-20261203.md).

Snapshot cũ ngày 02/12 đã được import riêng, đối chiếu toàn bộ schema/số dòng/hash dữ liệu, kiểm 147 khóa ngoại và 100 CHECK constraints; chạy `crm:reconcile-inventory` không có sai lệch. File cũ được giữ để tra lịch sử.

## Khôi phục

Snapshot mới nhất được tạo trên MySQL 9.6.0 theo FlyEnv, với `innodb_native_foreign_keys=ON`. Chuẩn bị máy đích theo [cấu hình database](../../docs/database.md), tạo một database trống rồi import; thay `TEN_TAI_KHOAN_MYSQL`, host và port bằng cấu hình máy đích. Ví dụ dưới dùng cổng FlyEnv 3306 và Bash (có thể dùng Git Bash trên Windows). `--password` yêu cầu nhập mật khẩu, không ghi mật khẩu vào lệnh hoặc Git. File SQL được checkout với LF qua `.gitattributes` để checksum giữ nguyên trên Windows.

```sh
mysql --host=127.0.0.1 --port=3306 --user=TEN_TAI_KHOAN_MYSQL --password \
  --execute="CREATE DATABASE marketcrm_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
mysql --host=127.0.0.1 --port=3306 --user=TEN_TAI_KHOAN_MYSQL --password \
  --database=marketcrm_restore < backups/database/marketcrm_dev-20261203T002852Z.sql
```

Host/port và tài khoản dùng cấu hình của máy khôi phục. Dump không có `CREATE DATABASE` hoặc `USE` cố định, nên database đích được chọn bằng `--database`. Cấu hình `backend/.env` trỏ tới database đã phục hồi, rồi chạy trong `backend/`:

```sh
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan crm:reconcile-inventory
../scripts/php.sh artisan migrate --path=database/migrations/core
../scripts/php.sh artisan crm:reconcile-inventory
```

Snapshot mới nhất đã có 22 migrations core hiện hành. Các migration phần payments chưa áp dụng trên database dev này; việc B13 đã nghiệm thu code không có nghĩa module tiền được bật trên dev. Khôi phục phải giữ đúng chế độ module của snapshot; chỉ nâng cấp/bật payments theo quy trình triển khai tương ứng. Không seed lại để thay thế dữ liệu snapshot.

Snapshot cũ ngày 02/12 được tạo trên MySQL 8.4.13, giữ trạng thái dev **trước M07/B09**: 17 migrations đến `2026_12_02_160000_create_sale_return_tables`.

Ngày 02/12/2026 đã khôi phục snapshot này vào database trống `marketcrm_dev` trên FlyEnv MySQL 9.6.0, cổng 3306: khớp 66 bảng/242 dòng theo từng bảng, không có dòng mồ côi qua 147 khóa ngoại và không có vi phạm 100 CHECK constraints. Sau đó áp dụng M07 cho source hiện tại và đối soát kho không lệch. Đây là kết quả local riêng, không thay bằng chứng gốc 8.4 hoặc nghiệm thu production. Xem [biên bản khôi phục FlyEnv](../../docs/evidence/RESTORE-FlyEnv-20261202.md).

SQL gồm dữ liệu tài khoản ứng dụng, mã băm mật khẩu, quyền, audit, kết quả yêu cầu và tồn DEMO hiện có. Không có `.env`, credential MySQL, APP_KEY hoặc tệp đính kèm private trong bản sao này. Đây là checkpoint database local, chưa thay nghiệm thu backup/restore production B12/B19.
