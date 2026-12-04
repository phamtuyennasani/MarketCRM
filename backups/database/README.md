# Bản sao database CRM

Snapshot đầy đủ schema và dữ liệu của **marketcrm_dev**, lưu dưới dạng SQL không mã hóa theo yêu cầu. Không sao lưu database test/browser hoặc tài khoản và quyền MySQL server.

## Quy định tạo và giữ backup

Chỉ tạo SQL mới khi schema hoặc dữ liệu database ứng dụng nguồn có thay đổi. Hạng mục chỉ sửa code/giao diện/tài liệu mà database nguồn không thay đổi thì bỏ qua backup. Nếu bản gần nhất đã được xác minh bao phủ đúng trạng thái hiện tại, dùng lại bản đó. Khi cần so sánh, dùng fingerprint schema/dữ liệu và danh tính nguồn trong manifest; số dòng hoặc checksum dump không đủ để kết luận database có thay đổi. Chi tiết ở [Agent.md](../../Agent.md).

Sau khi xuất và xác minh thành công SQL mới cùng manifest, xóa SQL và manifest cũ của cùng database trong thư mục này, chỉ giữ bộ mới nhất; cập nhật danh sách và lệnh khôi phục. Thử restore riêng khi môi trường hỗ trợ. Nếu backup hoặc kiểm tra lỗi, giữ nguyên bản cũ. Commit cả bản mới và việc xóa bản cũ, giữ README; các bản đã commit trước đây còn tra được trong lịch sử Git.

Quy định áp dụng từ 03/12/2026. Thư mục hiện chỉ giữ bộ mới nhất đã xác minh; các bộ cũ còn trong lịch sử Git.

## Các bản hiện có

| File | Nội dung |
|---|---|
| [marketcrm_dev-20261204T153312Z.sql](marketcrm_dev-20261204T153312Z.sql) | **Mới nhất — hoàn thiện backend (Mốc 1–6: sạp độc lập, 1 sạp/nhân viên, nhập kho/điều chỉnh tồn Admin, trả hàng cấn nợ trước & SPA API)**, UTC 04/12/2026 15:33:12, MySQL 9.6.0 (Native FK ON), 121 bảng/282 dòng/32 migration, 475135 bytes |
| [marketcrm_dev-20261204T153312Z.manifest.json](marketcrm_dev-20261204T153312Z.manifest.json) | SHA-256 SQL, fingerprint schema/dữ liệu, canonical và kiểm chứng restore |

Ứng dụng dùng schema chung. SHA-256 SQL `04b1bb46c80719c7aedd25ba2682ce0d84753fe4a8f860d9bcafca135b8bf696`, canonical `23c35ca39b2277705f1a2b929d788be0360162ac5aadb8ac7243065c55f57cea`. Restore riêng hai lượt trên MySQL 9.6.0 Native FK ON (`mysql96-native-two-pass-exact-check-v1`) khớp toàn bộ canonical/schema/data/constraints/objects; **457 FK / 210 CHECK** đạt, 0 orphan/vi phạm; `SqlScopeGuard` PASS (888 statements). Nguồn giữ nguyên khi dump và khi xác minh restore xong. Đích kiểm chứng và credential tạm đã dọn.

Đã áp dụng 3 migration mới (`2026_12_04_010000`, `2026_12_04_020000`, `2026_12_04_030000`) lên `marketcrm_dev` và chạy đủ 5 lệnh đối soát (`crm:reconcile-inventory`, `crm:reconcile-receivables`, `crm:reconcile-settlement-corrections`, `crm:reconcile-refunds`, `crm:reconcile-cash`) với 0 sai lệch. Bộ trước (`marketcrm_dev-20261204T041138Z.sql`) còn tại [commit f9dbdff](https://github.com/phamtuyennasani/MarketCRM/tree/f9dbdff/backups/database); chỉ dọn sau khi bộ mới đã được xác minh thành công.

## Khôi phục

Snapshot mới nhất được chụp từ cấu hình thực tế `backend/.env` trên máy đang thao tác: localhost:3306/MySQL 9.6.0 (Native FK ON), schema chung, FK checks 1. Đã khôi phục vào database trống riêng trên cùng server bằng adapter `NativeRestorePlan` (hai lượt + tái dựng CHECK) rồi đối chiếu canonical và toàn bộ 457 FK/210 CHECK thành công. Môi trường triển khai MySQL 9.6.0/native FK ON và các snapshot lịch sử được mô tả trong [cấu hình database](../../docs/database.md).

Tạo database đích trống riêng trước khi import; host/port và credential lấy từ cấu hình private của máy khôi phục. MySQL 9.6/native FK ON dùng adapter [NativeRestorePlan](../../backend/app/Support/Backup/NativeRestorePlan.php): tách cấu trúc/dữ liệu khỏi FK, nhập hai lượt với FOREIGN_KEY_CHECKS=1, rồi dựng lại nguyên CHECK và đối chiếu canonical như [biên bản kiểm chứng full](../../docs/evidence/DATABASE-full-upgrade-20261204.md). Các lệnh thêm FK cùng bảng có thể gom trong một ALTER, giữ nguyên mọi ràng buộc. Artifact SQL gốc giữ nguyên byte/checksum; không nhập thẳng dump có các toggle kiểm tra vào cấu hình native này.

Bộ này là SQL/manifest riêng, không phải full bundle gồm source/ảnh/keys của CLI B12/B19. Dùng [runbook backup/restore](../../docs/backup-restore-cli.md) khi tạo và khôi phục full bundle; runner SQL-only phải thực hiện đủ bước kiểm chứng ở trên. File SQL checkout với LF qua `.gitattributes` để checksum giữ nguyên trên Windows. Dump không có `CREATE DATABASE` hoặc `USE` cố định; mỗi lượt nhập chọn đúng database đích bằng `--database`.

Sau khi khôi phục và kiểm chứng thành công, cấu hình `backend/.env` trỏ tới database đã phục hồi, với `CRM_PAYMENTS_ENABLED=true`, rồi chạy trong `backend/`:

```sh
../scripts/php.sh artisan config:clear
../scripts/php.sh artisan crm:check-database
../scripts/php.sh artisan migrate --force
../scripts/php.sh artisan crm:reconcile-inventory
../scripts/php.sh artisan crm:reconcile-receivables
../scripts/php.sh artisan crm:reconcile-settlement-corrections
../scripts/php.sh artisan crm:reconcile-refunds
../scripts/php.sh artisan crm:reconcile-cash
```

Snapshot mới nhất đã có đủ 32 migration hiện hành (23 core gồm username, 6 payments và 3 migration mới 04/12/2026 cho lịch sử phân công sạp, nhập kho/điều chỉnh tồn Admin và trả hàng cấn nợ trước), với đầy đủ module kho, vận hành và tiền/công nợ. Ứng dụng luôn đăng ký mọi module sau restore; không có cờ chọn schema. Các số dư và chứng từ nghiệp vụ giữ theo snapshot; dữ liệu phát sinh được ghi qua CRM/API.

Snapshot cũ ngày 02/12 được tạo trên MySQL 8.4.13, giữ trạng thái dev **trước M07/B09**: 17 migrations đến `2026_12_02_160000_create_sale_return_tables`.

Ngày 02/12/2026 đã khôi phục snapshot này vào database trống `marketcrm_dev` trên FlyEnv MySQL 9.6.0, cổng 3306: khớp 66 bảng/242 dòng theo từng bảng, không có dòng mồ côi qua 147 khóa ngoại và không có vi phạm 100 CHECK constraints. Sau đó áp dụng M07 cho source hiện tại và đối soát kho không lệch. Đây là kết quả local riêng, không thay bằng chứng gốc 8.4 hoặc nghiệm thu production. Xem [biên bản khôi phục FlyEnv](../../docs/evidence/RESTORE-FlyEnv-20261202.md).

SQL gồm dữ liệu tài khoản ứng dụng, mã băm mật khẩu, quyền, audit, kết quả yêu cầu và tồn DEMO hiện có. Không có `.env`, credential MySQL, APP_KEY hoặc tệp đính kèm private trong bản sao này. Đây là checkpoint database local, chưa thay nghiệm thu backup/restore production B12/B19.

## Kết quả cập nhật FlyEnv ngày 03/12/2026

Đã dùng snapshot mới nhất [marketcrm_dev-20261203T093506Z.sql](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T093506Z.sql) cập nhật database đang dùng `marketcrm_dev` trên localhost:3306/MySQL 9.6.0. Trước ghi có bản dự phòng local đã thử khôi phục; sau ghi cả 88 fingerprint schema/dữ liệu khớp manifest (275 dòng/23 migration), 238 FK/137 CHECK và đối soát kho đều đạt. Profile core giữ nguyên. Dùng lại SQL/manifest này vì đã bao phủ đúng trạng thái sau cập nhật; không tạo snapshot trùng hoặc dọn bản cũ trong lượt này. [Biên bản cập nhật local](../../docs/evidence/RESTORE-FlyEnv-latest-20261203.md).
