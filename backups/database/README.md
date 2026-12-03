# Bản sao database CRM

Snapshot đầy đủ schema và dữ liệu của **marketcrm_dev**, lưu dưới dạng SQL không mã hóa theo yêu cầu. Không sao lưu database test/browser hoặc tài khoản và quyền MySQL server.

## Quy định tạo và giữ backup

Chỉ tạo SQL mới khi schema hoặc dữ liệu database ứng dụng nguồn có thay đổi. Hạng mục chỉ sửa code/giao diện/tài liệu mà database nguồn không thay đổi thì bỏ qua backup. Nếu bản gần nhất đã được xác minh bao phủ đúng trạng thái hiện tại, dùng lại bản đó. Khi cần so sánh, dùng fingerprint schema/dữ liệu và danh tính nguồn trong manifest; số dòng hoặc checksum dump không đủ để kết luận database có thay đổi. Chi tiết ở [Agent.md](../../Agent.md).

Sau khi xuất và xác minh thành công SQL mới cùng manifest, xóa SQL và manifest cũ của cùng database trong thư mục này, chỉ giữ bộ mới nhất; cập nhật danh sách và lệnh khôi phục. Thử restore riêng khi môi trường hỗ trợ. Nếu backup hoặc kiểm tra lỗi, giữ nguyên bản cũ. Commit cả bản mới và việc xóa bản cũ, giữ README; các bản đã commit trước đây còn tra được trong lịch sử Git.

Quy định mới áp dụng từ03/12/2026. Danh sách dưới phản ánh các file đang có; các bản cũ được dọn ở lần backup thành công kế tiếp.

## Các bản hiện có

| File | Nội dung |
|---|---|
| [marketcrm_dev-20261203T093506Z.sql](marketcrm_dev-20261203T093506Z.sql) | **Mới nhất**, ngày 03/12/2026 lúc 09:35:06 UTC (16:35:06 giờ Việt Nam). Sau migration username, MySQL 8.4.13, 88 bảng, 275 dòng, 23 migrations, 287.858 bytes |
| [marketcrm_dev-20261203T093506Z.manifest.json](marketcrm_dev-20261203T093506Z.manifest.json) | SHA-256 SQL, hash schema và dữ liệu từng bảng, kết quả khôi phục và kiểm tra tính toàn vẹn |
| [marketcrm_dev-20261203T093124Z.sql](marketcrm_dev-20261203T093124Z.sql) | Trước migration username, ngày 03/12/2026 lúc 09:31:24 UTC (16:31:24 giờ Việt Nam). MySQL 8.4.13, 88 bảng, 274 dòng, 22 migrations, 287.576 bytes |
| [marketcrm_dev-20261203T093124Z.manifest.json](marketcrm_dev-20261203T093124Z.manifest.json) | Kết quả snapshot và khôi phục độc lập trước khi bổ sung username |
| [marketcrm_dev-20261203T092408Z.sql](marketcrm_dev-20261203T092408Z.sql) | Ngày 03/12/2026 lúc 09:24:08 UTC (16:24:08 giờ Việt Nam). MySQL 8.4.13, 88 bảng, 274 dòng, 22 migrations, 287.576 bytes |
| [marketcrm_dev-20261203T092408Z.manifest.json](marketcrm_dev-20261203T092408Z.manifest.json) | SHA-256 SQL, hash schema và dữ liệu từng bảng, kết quả khôi phục và kiểm tra tính toàn vẹn |
| [marketcrm_dev-20261203T091338Z.sql](marketcrm_dev-20261203T091338Z.sql) | Ngày 03/12/2026 lúc 09:13:38 UTC (16:13:38 giờ Việt Nam). MySQL 8.4.13, 88 bảng, 274 dòng, 22 migrations, 287.576 bytes |
| [marketcrm_dev-20261203T091338Z.manifest.json](marketcrm_dev-20261203T091338Z.manifest.json) | SHA-256 SQL, hash schema và dữ liệu từng bảng, kết quả khôi phục và kiểm tra tính toàn vẹn |
| [marketcrm_dev-20261203T002852Z.sql](marketcrm_dev-20261203T002852Z.sql) | Snapshot 03/12/2026 lúc 00:28:52 UTC (07:28:52 giờ Việt Nam), MySQL 9.6.0, 88 bảng / 251 dòng / 22 migrations / 266.508 bytes |
| [marketcrm_dev-20261203T002852Z.manifest.json](marketcrm_dev-20261203T002852Z.manifest.json) | Metadata và kết quả khôi phục của snapshot 00:28:52 UTC |
| [marketcrm_dev-20261202T104008Z.sql](marketcrm_dev-20261202T104008Z.sql) | Snapshot ngày02/12/2026 lúc10:40:08UTC (17:40:08 giờ Việt Nam), 66 bảng / 242 dòng / 177.357bytes |
| [marketcrm_dev-20261202T104008Z.manifest.json](marketcrm_dev-20261202T104008Z.manifest.json) | SHA-256, phiên bản nguồn/MySQL, danh sách migrations, số dòng và hash dữ liệu/schema từng bảng, kết quả khôi phục |

Snapshot mới nhất chứa nguyên schema và dữ liệu database dev, được đưa vào Git theo yêu cầu. SHA-256 của SQL là `d8e4d336e52ac2c12a10cf2906b6e0f29ee74df007f488ef8fc1c4a4af457cdd`. Đã import vào database trống riêng trên MySQL 8.4.13 và đối chiếu schema, dữ liệu chuẩn hóa khớp hoàn toàn. Kiểm tra 238 khóa ngoại và 137 CHECK constraints đạt, với 0 dòng mồ côi và 0 vi phạm. Bộ kiểm phạm vi SQL đạt với 834 statements. Database xác minh và file cấu hình client tạm đã được dọn sau kiểm tra. Manifest ghi phiên bản máy chủ thực tế tại thời điểm chụp. Migration username giữ nguyên toàn bộ thuộc tính cũ của 9 tài khoản, mật khẩu, quyền và dữ liệu các bảng khác; số dòng tăng 1 do ghi nhận migration mới. [Kiểm chứng](../../docs/evidence/USERNAME-login-20261203.md).

Snapshot 00:28:52 UTC có SHA-256 `2f6c544e12f69900e135decf212b52e0c2b4af37eca67aa64fdc90d5dd7c7cfb`. Kết quả khôi phục trên MySQL 9.6.0 được lưu trong [checkpoint trước](../../docs/evidence/CHECKPOINT-20261203.md).

Snapshot cũ ngày 02/12 đã được import riêng, đối chiếu toàn bộ schema/số dòng/hash dữ liệu, kiểm 147 khóa ngoại và 100 CHECK constraints; chạy `crm:reconcile-inventory` không có sai lệch. File cũ hiện còn trong thư mục; sau lần backup thành công kế tiếp, tra bản này qua lịch sử Git.

## Khôi phục

Snapshot mới nhất được chụp từ cấu hình `backend/.env` đang chạy MySQL 8.4.13 tại cổng 3306 và đã được thử khôi phục trên cùng phiên bản. Cấu hình triển khai ứng dụng hiện hành dùng MySQL 9.6.0 với `innodb_native_foreign_keys=ON`, chi tiết trong [cấu hình database](../../docs/database.md).

Tạo database đích trống trước khi import. Thay `TEN_TAI_KHOAN_MYSQL`, host và port bằng cấu hình máy đích. Ví dụ dưới dùng cổng 3306 và Bash, dùng được trong Git Bash trên Windows. `--password` yêu cầu nhập mật khẩu. File SQL được checkout với LF qua `.gitattributes` để checksum giữ nguyên trên Windows.

```sh
mysql --host=127.0.0.1 --port=3306 --user=TEN_TAI_KHOAN_MYSQL --password \
  --execute="CREATE DATABASE marketcrm_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
mysql --host=127.0.0.1 --port=3306 --user=TEN_TAI_KHOAN_MYSQL --password \
  --database=marketcrm_restore < backups/database/marketcrm_dev-20261203T093506Z.sql
```

Host/port và tài khoản dùng cấu hình của máy khôi phục. Dump không có `CREATE DATABASE` hoặc `USE` cố định, nên database đích được chọn bằng `--database`. Cấu hình `backend/.env` trỏ tới database đã phục hồi, rồi chạy trong `backend/`:

```sh
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan crm:reconcile-inventory
../scripts/php.sh artisan migrate --path=database/migrations/core
../scripts/php.sh artisan crm:reconcile-inventory
```

Snapshot mới nhất đã có 23 migrations core hiện hành, gồm username. Các migration phần payments chưa áp dụng trên database dev này; việc B13 đã nghiệm thu code không có nghĩa module tiền được bật trên dev. Khôi phục phải giữ đúng chế độ module của snapshot; chỉ nâng cấp/bật payments theo quy trình triển khai tương ứng. Không seed lại để thay thế dữ liệu snapshot.

Snapshot cũ ngày 02/12 được tạo trên MySQL 8.4.13, giữ trạng thái dev **trước M07/B09**: 17 migrations đến `2026_12_02_160000_create_sale_return_tables`.

Ngày 02/12/2026 đã khôi phục snapshot này vào database trống `marketcrm_dev` trên FlyEnv MySQL 9.6.0, cổng 3306: khớp 66 bảng/242 dòng theo từng bảng, không có dòng mồ côi qua 147 khóa ngoại và không có vi phạm 100 CHECK constraints. Sau đó áp dụng M07 cho source hiện tại và đối soát kho không lệch. Đây là kết quả local riêng, không thay bằng chứng gốc 8.4 hoặc nghiệm thu production. Xem [biên bản khôi phục FlyEnv](../../docs/evidence/RESTORE-FlyEnv-20261202.md).

SQL gồm dữ liệu tài khoản ứng dụng, mã băm mật khẩu, quyền, audit, kết quả yêu cầu và tồn DEMO hiện có. Không có `.env`, credential MySQL, APP_KEY hoặc tệp đính kèm private trong bản sao này. Đây là checkpoint database local, chưa thay nghiệm thu backup/restore production B12/B19.

## Kết quả cập nhật FlyEnv ngày 03/12/2026

Đã dùng snapshot mới nhất `marketcrm_dev-20261203T093506Z.sql` cập nhật database đang dùng `marketcrm_dev` trên localhost:3306/MySQL 9.6.0. Trước ghi có bản dự phòng local đã thử khôi phục; sau ghi cả 88 fingerprint schema/dữ liệu khớp manifest (275 dòng/23 migration), 238 FK/137 CHECK và đối soát kho đều đạt. Profile core giữ nguyên. Dùng lại SQL/manifest này vì đã bao phủ đúng trạng thái sau cập nhật; không tạo snapshot trùng hoặc dọn bản cũ trong lượt này. [Biên bản cập nhật local](../../docs/evidence/RESTORE-FlyEnv-latest-20261203.md).
