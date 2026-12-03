# Checkpoint source và database ngày 03/12/2026

## Checklist đã hoàn thành

- B01–B13 hoàn tất local: **143/278 checkbox** toàn dự án; CRM/backend/API **143/210**, Flutter **0/68**.
- G-KHO đạt 73/73 mục áp dụng cho kho/API. G-CRM và G-APP chưa hoàn tất.
- B13 có bằng chứng tích hợp 87 tests/623 assertions, browser 3/75, phục hồi migration M08 và hồi quy core 954/12442, full 954/12453, không lỗi hoặc bỏ qua. Xem [bằng chứng B13](B13-payments-foundation-20261203.md).
- B14 còn **0/11 mục**. [76 file nháp](../../drafts/b14/README.md) được bảo toàn ngoài backend đang chạy, có manifest SHA-256; chưa ghép, chạy migration hoặc kiểm thử tích hợp B14.

Trạng thái chi tiết nằm trong [checklist kỹ thuật](../../PLAN_KY_THUAT_CRM_FLUTTER.md), [tiến độ](../implementation-progress.md) và [nghiệm thu](../acceptance.md). Lưu nháp vào Git không thay đổi kết quả nghiệm thu.

## Backup database đầy đủ

Theo yêu cầu đưa nguyên database backup lên Git, repository chứa [file SQL](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T002852Z.sql) và [manifest](https://github.com/phamtuyennasani/MarketCRM/blob/9279920ee8d597bdfd4489865b10ed2615c80460/backups/database/marketcrm_dev-20261203T002852Z.manifest.json).

| Nội dung | Kết quả |
|---|---|
| Database nguồn | `marketcrm_dev`, FlyEnv MySQL 9.6.0, native foreign keys bật |
| Thời điểm chụp | 03/12/2026 00:28:52 UTC, tức 07:28:52 giờ Việt Nam |
| Phạm vi | Toàn bộ schema và dữ liệu database: 88 bảng, 251 dòng, 22 migrations core |
| Kích thước SQL | 266.508 bytes |
| SHA-256 SQL | `2f6c544e12f69900e135decf212b52e0c2b4af37eca67aa64fdc90d5dd7c7cfb` |
| Khôi phục độc lập | Đạt; hash chuẩn hóa schema/dữ liệu nguồn và bản restore giống nhau |
| Kiểm tính toàn vẹn | 238 khóa ngoại, 137 CHECK; 0 dòng mồ côi, 0 vi phạm |
| Kiểm phạm vi SQL | 658 statements, scope guard đạt |
| Database nguồn | Giữ nguyên trong thời gian chụp, không migrate hoặc khởi động lại MySQL |
| Tài nguyên xác minh | Database/tài khoản restore tạm đã được dọn sau kiểm tra |

Đây là backup SQL của database ứng dụng. File đính kèm private, `.env`, APP_KEY và cấu hình/tài khoản MySQL server được lưu riêng theo quy trình vận hành, không nằm trong SQL. Snapshot dev chưa bật payments; không dùng kết quả local này thay nghiệm thu triển khai production. Xem [hướng dẫn khôi phục](../../backups/database/README.md).
