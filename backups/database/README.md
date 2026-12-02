# Bản sao database CRM

Snapshot đầy đủ schema và dữ liệu của **marketcrm_dev**, lưu dưới dạng SQL không mã hóa theo yêu cầu. Không sao lưu database test/browser hoặc tài khoản và quyền MySQL server.

| File | Nội dung |
|---|---|
| [marketcrm_dev-20261202T104008Z.sql](marketcrm_dev-20261202T104008Z.sql) | Snapshot ngày02/12/2026 lúc10:40:08UTC (17:40:08 giờ Việt Nam), 66 bảng / 242 dòng / 177.357bytes |
| [marketcrm_dev-20261202T104008Z.manifest.json](marketcrm_dev-20261202T104008Z.manifest.json) | SHA-256, phiên bản nguồn/MySQL, danh sách migrations, số dòng và hash dữ liệu/schema từng bảng, kết quả khôi phục |

Đã import SQL vào database tạm riêng, đối chiếu toàn bộ schema/số dòng/hash dữ liệu, kiểm147 khóa ngoại và100 CHECK constraints; chạy `crm:reconcile-inventory` không có sai lệch. Database tạm đã được xóa; database nguồn giữ nguyên.

## Khôi phục

Chạy từ thư mục gốc repository với MySQL8.4. Tạo một database trống bằng tài khoản có quyền phù hợp, rồi import; thay `TEN_TAI_KHOAN_MYSQL` bằng tài khoản trên máy đích. `--password` yêu cầu nhập mật khẩu, không ghi mật khẩu vào lệnh hoặc Git.

```sh
mysql --host=127.0.0.1 --port=13306 --user=TEN_TAI_KHOAN_MYSQL --password \
  --execute="CREATE DATABASE marketcrm_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
mysql --host=127.0.0.1 --port=13306 --user=TEN_TAI_KHOAN_MYSQL --password \
  --database=marketcrm_restore < backups/database/marketcrm_dev-20261202T104008Z.sql
```

Host/port và tài khoản dùng cấu hình của máy khôi phục. Dump không có `CREATE DATABASE` hoặc `USE` cố định, nên database đích được chọn bằng `--database`. Cấu hình `backend/.env` trỏ tới database đã phục hồi, rồi chạy trong `backend/`:

```sh
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan crm:reconcile-inventory
../scripts/php.sh artisan migrate --path=database/migrations/core
../scripts/php.sh artisan crm:reconcile-inventory
```

Snapshot giữ nguyên trạng thái dev **trước M07/B09**: đã áp dụng17 migrations đến `2026_12_02_160000_create_sale_return_tables`; migration `170000_create_transfer_tables` được chạy sau khôi phục để dùng source hiện tại. Không seed lại để thay thế dữ liệu snapshot.

SQL gồm dữ liệu tài khoản ứng dụng, mã băm mật khẩu, quyền, audit, kết quả yêu cầu và tồn DEMO hiện có. Không có `.env`, credential MySQL, APP_KEY hoặc tệp đính kèm private trong bản sao này; bảng attachments hiện0 dòng. Đây là checkpoint database local, chưa thay nghiệm thu backup/restore production B12/B19.
