# Đổi mật khẩu toàn bộ tài khoản local, 04/12/2026

## Phạm vi và kết quả

Người dùng yêu cầu đặt lại mật khẩu cho toàn bộ tài khoản của hệ thống. Lượt thực hiện hoàn tất lúc 03:36:15 UTC (10:36:15 giờ Việt Nam), trên database ứng dụng `marketcrm_dev` từ cấu hình thực tế của backend, localhost:3306, MySQL 8.4.13. Schema có 118 bảng/29 migration; không migrate, seed hoặc nâng phiên bản server.

Đã cập nhật đủ 9 tài khoản: `manager`, `leader.1`–`leader.4`, `staff.1`–`staff.4`. Mật khẩu được truyền cho model User để cast `hashed` tạo mã băm riêng cho từng tài khoản. Mọi cập nhật nằm trong một transaction, khóa các dòng user theo ID, tăng version và cập nhật timestamp. Event của model gọi `AccountAccessRevoker`, bao gồm thu hồi phiên, token, thiết bị và đăng ký push liên quan. Không lưu mật khẩu rõ vào bằng chứng, source hoặc Git.

## Kiểm chứng thực chạy

Runner PHP 8.4 dùng `backend/vendor/autoload.php` và bootstrap ứng dụng, chỉ kết nối database dev đã kiểm danh tính. Kết quả trước khi commit transaction:

- 9 tài khoản được cập nhật, 9/9 `Hash::check` khớp mật khẩu mới; 9 mã băm khác nhau.
- Tên, username, email, active, thuộc tính tài khoản khác không đổi; version mỗi user tăng đúng 1.
- Phiên web của 9 tài khoản: 0 trước, 0 sau; token API của các tài khoản này: 0 trước, 0 sau. Sau cập nhật còn 0 thiết bị và 0 đăng ký push đang hoạt động của các tài khoản này.
- Snapshot canonical trước/sau: chỉ bảng `users` thay đổi. Mọi fingerprint schema và các bảng khác, gồm vai trò, phân công điểm và dữ liệu nghiệp vụ, giữ nguyên.
- Canonical sau cập nhật: `760a452d2eede3c580f78008811dc2a8b02e352f4edd90a43f4ff5d6699ebdef`.

Không sửa source ứng dụng và không tạo lượt đăng nhập kiểm tra làm phát sinh phiên mới; xác minh mật khẩu trực tiếp bằng hasher của ứng dụng. Không chạy lại suite backend hoặc browser cho thao tác dữ liệu này; kết quả trên là kiểm chứng thực tế của giao dịch và snapshot.

## Backup và restore

Chạy SQL-only runner riêng trong `.runtime/` bằng `scripts/php.sh`, dựa trên `export-dev-sql.php`, dùng client MySQL 8.4.13 khớp server. Runner giữ khóa backup của database, xuất bằng `mysqldump --single-transaction --quick`, kiểm SQL scope, tạo database đích riêng ngẫu nhiên và import để kiểm chứng. Cấu hình credential tạm có quyền 0600 và đã xóa; database xác minh đã dọn. Không đưa credential MySQL, APP_KEY hoặc tệp private vào SQL.

| Kiểm tra | Kết quả |
|---|---|
| SQL và manifest | `marketcrm_dev-20261204T033628Z.sql` / `.manifest.json` |
| Phạm vi | Toàn bộ schema và dữ liệu ứng dụng; 118 bảng, 279 dòng, 29 migration |
| Kích thước SQL | 467613 bytes |
| SHA-256 SQL | `725c81f9ca9e104b4a4b251a3f377290acb9641521e2a1e19c94f3ba49d629ca` |
| SQL scope | PASS, 1104 statements |
| Canonical nguồn và bản restore | Khớp schema/dữ liệu/constraints/objects |
| Khóa ngoại | 446 kiểm tra, 0 orphan |
| CHECK | 206 kiểm tra, 0 vi phạm |
| Nguồn trong lúc dump và kiểm chứng restore | Không thay đổi |

Sau khi xác minh thành công mới dọn bộ cũ. Bản UI16 còn trong [commit f0ef0bc](https://github.com/phamtuyennasani/MarketCRM/tree/f0ef0bce6a2a7d4dcd17d74a15b1209a281520b7/backups/database). Xem [backup hiện hành](../../backups/database/README.md).

Checklist B03.02 được bổ sung bằng chứng vận hành; tổng vẫn 210/278, CRM 210/210 local, Flutter 0/68. Kết quả giới hạn ở database local được cấu hình, không xác nhận môi trường khác hoặc CI/production.
