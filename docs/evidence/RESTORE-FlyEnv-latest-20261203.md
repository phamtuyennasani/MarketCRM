# Cập nhật database FlyEnv từ snapshot mới nhất — 03/12/2026

Theo yêu cầu người dùng, khôi phục snapshot mới nhất trong repository vào database ứng dụng đang dùng. Source nền `95982c1`, nhánh `main`; `git pull --ff-only` xác nhận đã cập nhật trước khi thực hiện. Phiên này không sửa mã ứng dụng hoặc thay đổi checklist tính năng.

## Nguồn và đích thực tế

- Nguồn: [marketcrm_dev-20261203T093506Z.sql tại commit 9279920](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T093506Z.sql), tạo lúc 09:35:06 UTC (16:35:06 giờ Việt Nam), MySQL 8.4.13, profile core. Bộ này được chuyển sang tham chiếu lịch sử sau lần backup đã xác minh lúc 16:39:43 UTC cùng ngày.
- SQL 287.858 bytes; SHA-256 `d8e4d336e52ac2c12a10cf2906b6e0f29ee74df007f488ef8fc1c4a4af457cdd`, khớp manifest. Bộ kiểm phạm vi SQL đạt với 834 statements, không có lệnh chọn/đổi database hoặc thao tác server ngoài phạm vi.
- Đích: `marketcrm_dev`, cấu hình thực tế `backend/.env`, localhost:3306, MySQL 9.6.0 của FlyEnv, profile core. Config cache không tồn tại.
- PHP thực chạy 8.4.28. `crm:check-database` xác nhận native foreign keys ON và session foreign_key_checks=1.

## Dự phòng và kiểm tra trước ghi

Trước thay đổi, đích có 88 bảng, 251 dòng và 22 migration. So với snapshot mới nhất, chỉ `migrations`, `sessions` và `users` khác fingerprint; 85 bảng còn lại khớp cả schema và dữ liệu. Snapshot mới chứa migration username và 25 session thay cho 2 session trước cập nhật.

Đã xuất SQL dự phòng bằng mysqldump 9.6.0 với `--single-transaction --skip-lock-tables --routines --triggers --events --hex-blob --no-tablespaces --set-gtid-purged=OFF --column-statistics=0`. Bản dự phòng nằm ngoài Git trong thư mục local được hạn chế ACL: `C:/Users/Admin/AppData/Local/MarketCRM/restore-latest-20261203/marketcrm_dev-before-20261203T161955Z.sql`. SHA-256 `643d2b702833688d411fdb269345c0b31ab158a870b1cc9a7cdb284ed731e6ab`. Đã khôi phục vào database trống riêng; toàn bộ fingerprint bảng, metadata ràng buộc và objects khớp trạng thái trước cập nhật; 238 FK và 137 CHECK đạt.

Snapshot mới nhất cũng được khôi phục vào database trống riêng trên chính MySQL 9.6.0 đích. Cả 88 fingerprint schema/dữ liệu từng bảng khớp manifest nguồn 8.4.13; 238 FK/137 CHECK đều đạt, không có dòng mồ côi hoặc vi phạm.

Sử dụng `NativeRestorePlan` hiện có để tách cấu trúc/dữ liệu và thêm nguyên các FK sau khi dữ liệu đã có; dựng lại nguyên CHECK theo SQL gốc. Các lệnh thêm FK cùng bảng được gom trong một ALTER để giảm số lần dựng bảng. Không sửa artifact SQL gốc. Native FK và FOREIGN_KEY_CHECKS giữ ON/1 trong quá trình import, không đổi cấu hình server.

## Cập nhật và hậu kiểm

Sau khi kiểm tra source chưa thay đổi, bật bảo trì Laravel tạm thời, khôi phục vào đúng `marketcrm_dev`, rồi đối chiếu với database kiểm chứng. Không seed hoặc bật module payments. Thời điểm hoàn tất import: `2026-12-03T16:23:55+00:00`.

| Kiểm tra | Kết quả |
|---|---|
| Tập bảng và fingerprint schema/dữ liệu | 88/88 khớp manifest |
| Dữ liệu | 275 dòng |
| Migration core | 23/23 đã chạy, gồm username; không có migration còn chờ |
| Khóa ngoại | 238, 0 orphan |
| CHECK constraints | 137, 0 vi phạm; đều enforced |
| Native foreign keys / session FK checks | ON / 1 |
| `artisan crm:reconcile-inventory` | PASS, kho khớp sổ, 0 sai lệch |
| Trạng thái sau các CLI chỉ đọc | Toàn bộ snapshot vẫn khớp database kiểm chứng |

Các lệnh ứng dụng chạy bằng binary PHP 8.4.28 của FlyEnv, trong `backend/`:

```text
artisan crm:check-database
artisan migrate:status --path=database/migrations/core --no-ansi
artisan crm:reconcile-inventory
```

Database kiểm chứng của phiên và cấu hình client chứa credential tạm đã được dọn; trạng thái bảo trì trước phiên được phục hồi. Bản SQL dự phòng local giữ lại để có thể quay về trạng thái trước cập nhật. Xác minh hoàn tất lúc `2026-12-03T16:24:38+00:00`.

Database ứng dụng đã thay đổi do restore, nhưng SQL/manifest mới nhất đang có bao phủ chính xác trạng thái sau cập nhật và đã được xác minh trên máy đích. Theo `Agent.md`, dùng lại bộ này; không tạo snapshot trùng hoặc dọn các SQL/manifest cũ trong lượt không tạo backup repository mới. Tổng checklist giữ 210/278 (CRM 210/210, app 0/68). Đây là cập nhật database local, không thay nghiệm thu production hoặc kiểm thử toàn bộ ứng dụng.
