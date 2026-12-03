# Nâng database đang dùng lên đầy đủ chức năng — 04/12/2026

Thực hiện đêm 03–04/12/2026 theo yêu cầu nâng database hiện tại để dùng toàn bộ thu chi/công nợ, giữ nguyên dữ liệu, kiểm tra rồi backup/push. Source nền `178daa5`, nhánh `main`. Các file người dùng đang xóa được giữ nguyên và không đưa vào commit của hạng mục.

## Cấu hình và kết quả triển khai

Database thực tế `marketcrm_dev`, FlyEnv MySQL 9.6.0 tại localhost:3306, native FK ON/FK checks1. Đã chuyển cấu hình private của ứng dụng:

```dotenv
CRM_SCHEMA_PROFILE=full
CRM_PAYMENTS_ENABLED=true
```

| Nội dung | Trước | Sau |
|---|---:|---:|
| Bảng ứng dụng | 88 | 118 |
| Migration đã áp dụng | 23 | 29 |
| Tổng dòng tại checkpoint | 276 | 304 |
| Module tiền | Tắt | Bật |
| Khóa ngoại / CHECK | 238 / 137 | 446 / 206 |

Sáu forward migration hiện có trong `database/migrations/payments` đã áp dụng, gồm nền công nợ/quỹ, thu tiền/checkout, sửa phiếu, hoàn tiền, kiểm đếm/bàn giao và báo cáo tài chính. Bổ sung 11 permission còn thiếu và 11 liên kết cho role manager, đạt đủ 17 quyền tài chính. Các quyền cũ, vai trò khác và người dùng hiện có được giữ nguyên. Không chạy DevelopmentSeeder hoặc reset database đang dùng.

Tất cả module và các route tiền đã được đăng ký ở ứng dụng đang chạy; route inventory ghi nhận 138 route CRM. Các màn công nợ, phiếu thu, quỹ, chuyển sổ, hoàn tiền, kiểm đếm và bàn giao đều có route. Health `http://marketcrm.local/up` trả 200; chế độ bảo trì đã tắt. Số dư đầu và các chứng từ tiền được nhập qua nghiệp vụ CRM; giữ nguyên lịch sử và các khoản đang có.

## Bảo toàn dữ liệu và quy trình nâng

1. Bật bảo trì để ổn định dữ liệu; chụp snapshot nhất quán và lưu SQL trước nâng cấp trong vùng private có ACL. Bản dự phòng: `C:/Users/Admin/AppData/Local/MarketCRM/full-database-upgrade-20261203/marketcrm_dev-before-full-20261203T165335Z.sql`; cấu hình máy/APP_KEY chỉ lưu private.
2. Restore SQL dự phòng vào database riêng, xác minh canonical/schema/data/constraints/objects khớp hoàn toàn; 238 FK/137 CHECK đạt.
3. Trên bản sao, áp dụng đủ 6 migration và bổ sung permission theo cách thêm mới/`syncWithoutDetaching`. Đối chiếu mọi dòng theo các cột cũ, kiểm ràng buộc và chạy năm reconcile trước khi nâng nguồn.
4. Trên `marketcrm_dev`, chỉ đổi hai cờ cấu hình nêu trên, clear config cache và chạy forward `artisan migrate --force --no-interaction`. Dùng cùng quy trình bổ sung permission; kiểm lại và mở CRM.

Phép so sánh dùng multiset SHA-256 của từng dòng theo đúng toàn bộ cột trước nâng cấp, có phân biệt NULL và byte dữ liệu. **88/88 bảng cũ giữ nguyên mọi dòng và giá trị cũ.** Những dòng bổ sung được phép và đã kiểm: migrations+6, permissions+11, role_permission+11. Tổng tăng 28 dòng đúng với 304 dòng sau nâng. Tài khoản, username/password hash, phiên, quyền cũ, khách hàng, hàng hóa, lô và số liệu kho đều được bao phủ bởi phép so này. Các index/FK/CHECK bổ sung là schema nâng cấp được dự kiến.

## Đối soát trên database đang dùng

Các lệnh chạy bằng PHP 8.4.28 với cấu hình full trên đúng nguồn; mỗi lệnh exit 0:

| Lệnh | Kết quả |
|---|---|
| `crm:reconcile-inventory` | Kho khớp sổ, không sai lệch |
| `crm:reconcile-receivables` | Công nợ khớp nguồn/số dư |
| `crm:reconcile-settlement-corrections` | Chuỗi sửa phiếu và nghĩa vụ hoàn khớp nguồn |
| `crm:reconcile-refunds` | Nguồn trả, công nợ và tiến độ chi hoàn khớp |
| `crm:reconcile-cash` | Quỹ khớp nguồn/sổ |

Integrity kiểm 446 FK và206 CHECK,0 orphan/vi phạm. Các lệnh tương ứng cũng đã đạt trên bản sao nâng thử. Thời điểm hoàn tất nâng nguồn `2026-12-03T16:58:40+00:00`.

## Kiểm thử chức năng riêng biệt

Tạo database và tài khoản chỉ có quyền trên database kiểm thử riêng. Đã kiểm tài khoản đó bị MySQL1142 khi đọc `marketcrm_dev.users`; guard môi trường thử đạt. Credentials chỉ nằm trong vùng private; không tạo lại `.env.testing` hoặc các file người dùng đã xóa. Source và cache/storage của từng lượt được kiểm soát bằng environment tường minh.

[Inventory exact test ID](assets/DATABASE-full-upgrade-20261204-tests.json): **79/79 ID đạt theo kết quả cuối, 973 assertions**, gồm đăng nhập/Identity UI, nâng core có lịch sử qua full và replay chuyển sổ hai điểm, nợ đầu0/dương, checkout/phiếu thu, sửa phiếu, hoàn tiền, kiểm đếm/bàn giao và báo cáo tiền.

| Lượt | Kết quả |
|---|---|
| Targeted 9 file, `full-database-upgrade-junit.xml` | 79 ID: 65 PASS, 14 FAIL, 0 error/skip, 911 assertions |
| Auth/Identity với storage riêng, `full-database-upgrade-auth-junit.xml` | 25/25 PASS, 143 assertions, 0 error/failure/skip |
| Latest result mỗi exact ID | 79/79 PASS, 973 assertions; 25 ID của lượt sau ghi đè đúng các ID trùng |

Lượt đầu chạy khi ứng dụng nguồn đang bảo trì nên 14 ca HTTP nhận 503 hoặc không có kết quả session mong đợi. Sau khi tách `LARAVEL_STORAGE_PATH` và cache riêng, chạy lại cả hai lớp bị ảnh hưởng, 25 ca đạt. Giữ artifact lượt lỗi và ghi hash trong inventory; không cộng thành 104 test hoặc gọi đây là một lượt 79 sạch. Đây là kiểm thử mục tiêu local, không gán thành toàn suite 2772hoặc CI remote đã đạt; lỗi CI cũ được ghi trong biên bản rà soát trước vẫn thuộc hạng mục riêng.

## Backup full và khôi phục kiểm chứng

- [SQL mới](https://github.com/phamtuyennasani/MarketCRM/blob/d197ed42c9eb663642d8ca46176e4e09e385bc97/backups/database/marketcrm_dev-20261203T165940Z.sql) và [manifest](https://github.com/phamtuyennasani/MarketCRM/blob/d197ed42c9eb663642d8ca46176e4e09e385bc97/backups/database/marketcrm_dev-20261203T165940Z.manifest.json), profile full/runtime tiền bật.
- Snapshot UTC `20261203T165940Z`, 486296bytes; SHA-256 `d49c51c82d1250ea42562f7adcd36a643a3c8757e560c5313749cc444bac1269`.
- 118 bảng/304 dòng/29 migration, canonical `36c3797348ea81b4a229f2dbcdba939070fe873426ddd4005faa3315a8c5e424`.
- Mysqldump 9.6 dùng `--single-transaction`, giữ đầy đủ schema/data; SQL scope 1104 statements PASS.
- Restore vào database trống riêng trên MySQL 9.6.0, giữ native FK ON/FK checks1; toàn bộ canonical, schema/data, constraint metadata và objects khớp. Kiểm 446 FK/206 CHECK đạt.
- Hậu kiểm nguồn khớp toàn bộ fingerprint của backup đã xác minh; profile full, payments=true, native/FK1 và không còn bảo trì.

Các database/tài khoản test, database nâng thử/restore và client credential tạm đã dọn. SQL/config dự phòng trước nâng cấp giữ private để phục hồi khi cần. Sau khi SQL/manifest full được xác minh thành công, chỉ giữ bộ mới nhất trong `backups/database/`; bộ core trước đó còn ở [commit178daa5](https://github.com/phamtuyennasani/MarketCRM/tree/178daa5fbbcdf0ae66d54234676635813f8d6d97/backups/database), các link bằng chứng được chuyển về đúng lịch sử.

Checklist giữ 210/278 (CRM 210/210 đã nghiệm thu local, Flutter 0/68). Hạng mục này triển khai database full đang dùng, không đánh dấu Flutter, thiết bị thật hoặc nghiệm thu production đã hoàn tất.
