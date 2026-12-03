# B10 — phục hồi sau lỗi DDL migration 190000

**Kết quả: DAT local cho phép thử phục hồi migration B10.** Ngày 02/12/2026, 15:00:54–15:03:08 UTC, trên MySQL **9.6.0/FlyEnv**, InnoDB, 127.0.0.1:3306, PHP **8.4.27** ZTS x64 qua `.runtime/php84/php.exe`. Không sửa production source, migration 190000 đã áp dụng, hoặc các file môi trường của ứng dụng.

## Phạm vi và cách ly

- Database thử duy nhất: `marketcrm_migration_recovery_test`; tài khoản riêng `marketcrm_migration_recovery@127.0.0.1`. Tên user ngắn hơn tên schema do giới hạn độ dài tài khoản MySQL.
- Tạo mới từ schema rỗng; GRANT ALL chỉ cho tên schema đã escape các dấu gạch dưới. Guard kiểm DATABASE(), CURRENT_USER(), VERSION(), port, không có global privilege ngoài USAGE và không có schema grant khác.
- Kết nối vào `marketcrm_dev`, `marketcrm_test`, `marketcrm_browser_test`, `marketcrm_cc_test` bằng tài khoản phục hồi đều bị từ chối **1044**. Không reset, import hay chạy migration trên các database đó trong phép thử này.
- Credential và helper ở `.runtime/`, đã kiểm tra Git ignore. Mỗi lần import tạo client.cnf tạm với secret ngoài command line; finally xóa tệp. Không đưa SQL dump, dữ liệu hàng hoặc secret vào evidence.

## Nguồn khôi phục và đối chiếu

Backup trước nâng cấp được cung cấp tại `.runtime/b10-dev-backup/before-b10-20261202T145151Z.sql`, **236.920 byte**, SHA-256:

```text
cbb3060d2f4d9af2363f03f998e4cfa7211f5833700e00b1e4bb442a0576ea21
```

Checksum đã khớp trước mỗi import. Dump là bản một database, không dùng `--databases`; kiểm nội dung không có USE, CREATE/DROP/ALTER DATABASE, SOURCE hoặc tên bảng qualified để chuyển phạm vi. Import bằng mysql.exe **9.6.0** với `--database=marketcrm_migration_recovery_test --binary-mode`, không sửa tên database trong dump.

Manifest chuẩn: `.runtime/b10-comp-dev-before.json`, **81 bảng / 19 migration**. Thu thập SELECT * trong một transaction READ ONLY/REPEATABLE READ, sắp xếp key từng row, SHA-256 của PHP serialize(row), sắp xếp hash dòng rồi hash danh sách; đây là cùng thuật toán/types với manifest gốc. So cả số dòng và hash, không chỉ so tổng kho hoặc số bảng.

## Lệnh thực chạy

Từ `W:/PhuocCho`; helper riêng chỉ cho phép tên schema/user nêu trên, không thay env file. Raw kết quả an toàn nằm ở `.runtime/b10-migration-recovery/results.jsonl`; manifest và log import riêng cũng nằm trong thư mục đó.

```powershell
rtk proxy W:\PhuocCho\.runtime\php84\php.exe -l .runtime\b10-migration-recovery.php
rtk proxy W:\PhuocCho\.runtime\php84\php.exe .runtime\b10-migration-recovery.php provision
rtk proxy W:\PhuocCho\.runtime\php84\php.exe .runtime\b10-migration-recovery.php restore
rtk proxy W:\PhuocCho\.runtime\php84\php.exe .runtime\b10-migration-recovery.php fault-up
rtk proxy W:\PhuocCho\.runtime\php84\php.exe .runtime\b10-migration-recovery.php reset-restore
rtk proxy W:\PhuocCho\.runtime\php84\php.exe .runtime\b10-migration-recovery.php forward
rtk proxy W:\PhuocCho\.runtime\php84\php.exe .runtime\b10-migration-recovery.php verify-after
```

| Bước | Quan sát thực tế |
|---|---|
| Provision | MySQL 9.6.0:3306, schema 0 bảng; deny cả 4 schema khác; dump checksum/scope PASS. |
| Import ban đầu | 81 bảng, migrations 19; **toàn bộ 81 số dòng/hash bằng manifest trước nâng cấp**. |
| Gây lỗi DDL | QueryExecuted hook ném `B10_RECOVERY_INJECTED_AFTER_HEADER_CREATE` ngay sau CREATE TABLE transfer_compensations thực thi. Artisan migrate bị ngắt trước khi ghi migration record. |
| Xác minh trạng thái lỗi | **82 bảng**, header transfer_compensations tồn tại; transfer_compensation_confirmations chưa tồn tại; migrations vẫn **19**, migration mới chưa được ghi nhận. Đây là implicit-commit DDL còn lại thực tế. |
| Khôi phục | Guard lại đúng schema/user; session tạm FOREIGN_KEY_CHECKS=0 khi DROP các bảng trong **schema thử được viết rõ trong SQL**; finally bật lại 1. Import nguyên backup trước nâng cấp. Kết quả trở về **81/19, toàn bộ 81 hash/số dòng giống ban đầu**. |
| Chạy tiến lại | Artisan migrate chỉ path `database/migrations/core/2026_12_02_190000_create_transfer_compensation_tables.php`, không chỉnh migration. Kết quả **84 bảng / 20 migration**. |
| Bảo toàn dữ liệu | **80 bảng cũ ngoài migrations giữ nguyên số dòng/hash**; riêng **19 dòng migration cũ cũng giữ nguyên hash**, thêm đúng một record 190000. Ba bảng mới rỗng. |
| Đối chiếu cuối | `crm:reconcile-inventory` exit **0**, old_table_hash_mismatches=[], FOREIGN_KEY_CHECKS=**1**, tệp client.cnf tạm còn lại **0**. Lượt verify-after mới cũng exit 0. |

Ba bảng mới là `transfer_compensations`, `transfer_compensation_confirmations`, `transfer_compensation_postings`. Cơ chế khôi phục đã chứng minh là **khôi phục cả schema thử từ backup trước nâng cấp rồi chạy tiến lại**. Không suy rằng chạy lại trực tiếp up() trên DDL dở sẽ tự thành công và không dùng down() làm cách đảo một migration chưa được ghi nhận.

## Giới hạn

Đây là bằng chứng K2 về một điểm lỗi DDL của B10 trên bản sao riêng, không phải B12 backup/restore hoàn chỉnh. Chưa nghiệm thu khôi phục ảnh/attachment, khóa ứng dụng/mã hóa, PITR, RPO/RTO, hoặc mọi vị trí lỗi có thể có trong migration. Schema thử và credential riêng được giữ private để review; không đổi database vận hành sang tài khoản phục hồi.
