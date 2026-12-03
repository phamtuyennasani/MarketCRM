# Quy định làm việc cho AI coding

Áp dụng cho mọi AI coding làm việc trong repository MarketCRM. Xác định thư mục gốc từ Git và dùng đường dẫn tương đối từ repository để các máy cùng áp dụng được.

## Tự lưu mốc sau mỗi hạng mục lớn

Sau khi hoàn thành một hạng mục lớn, tự thực hiện đầy đủ quy trình dưới đây trước khi chuyển sang hạng mục lớn tiếp theo hoặc kết thúc phiên.

Hạng mục lớn gồm một bước Bxx trong plan, một tính năng hoàn chỉnh, một nhóm sửa lỗi hoặc một đợt tối ưu có kết quả kiểm tra. Mỗi hạng mục có thể gồm nhiều file và nhiều checkbox.

1. Chạy kiểm tra phù hợp với phần đã làm và xử lý các lỗi phát hiện được.
2. Cập nhật checkbox đã hoàn thành trong `PLAN_KY_THUAT_CRM_FLUTTER.md`, tiến độ trong `docs/implementation-progress.md` và bằng chứng liên quan. Ghi kết quả thực chạy và phần còn chờ.
3. Tự backup database ứng dụng hiện tại thành file SQL trong `backups/database/`, theo hướng dẫn tại `backups/database/README.md`.
4. Kiểm tra bản backup, tạo manifest và cập nhật danh sách bản sao lưu.
5. Commit source, checklist, tài liệu và bản backup thuộc hạng mục vừa hoàn thành.
6. Push commit lên remote và nhánh đang theo dõi, rồi kiểm tra remote đã nhận đúng commit.
7. Báo ngắn gọn hạng mục hoàn thành, file SQL, kết quả kiểm tra, mã commit và nhánh đã push.

Người dùng đã cho phép tự backup SQL không mã hóa, commit và push theo quy trình này. Chủ động thực hiện mỗi lần đến mốc hoàn thành.

## Yêu cầu cho bản backup

- Nguồn mặc định là database dev của MarketCRM đang dùng trong workspace. Lấy thông tin từ cấu hình kết nối thực tế và xác minh tên database, host, port, phiên bản MySQL. Với môi trường khác, dùng database đã được người dùng chỉ định cho nhiệm vụ.
- Sao lưu đầy đủ schema và dữ liệu ứng dụng bằng công cụ phù hợp với máy chủ. Với InnoDB, dùng snapshot nhất quán như `mysqldump --single-transaction`.
- Đặt tên `<database>-<YYYYMMDDTHHMMSSZ>.sql` theo UTC và giữ các bản trước để tra lịch sử.
- Kiểm tra lệnh xuất thành công, SQL có nội dung và phạm vi đúng database nguồn. Lưu file `.manifest.json` cùng tên, gồm thời điểm, database, phiên bản MySQL, profile, số migration đã áp dụng, kích thước và SHA-256 của SQL, cùng kết quả xác minh thực tế.
- Thử khôi phục vào database trống riêng khi môi trường hỗ trợ và ghi kết quả. Đích xác minh phải tách khỏi database đang sử dụng.
- Ghi file SQL hoàn chỉnh rồi mới đưa vào Git. Dùng cấu hình credential riêng của từng máy và giữ credential trong vùng private.
- Chỉ đưa bản SQL ứng dụng cùng manifest vào `backups/database/`. Giữ `.env`, mật khẩu kết nối, APP_KEY, private key và cấu hình client MySQL trong vùng private.

## Yêu cầu khi commit và push

- Rà `git status` và diff, stage các thay đổi thuộc hạng mục cùng bản backup. Giữ các thay đổi ngoài phạm vi của người dùng để xử lý theo công việc tương ứng.
- Viết commit message mô tả kết quả đã hoàn thành. Xác định remote và nhánh từ Git hiện tại, dùng cấu hình upstream nếu có.
- Push theo luồng Git thông thường. Khi remote có thay đổi mới, fetch và tích hợp phù hợp với lịch sử nhánh, chạy lại kiểm tra phần bị ảnh hưởng rồi thử push tiếp.
- Giữ lịch sử Git của người dùng. Force-push, reset hoặc xóa dữ liệu cần chỉ dẫn rõ ràng của người dùng.
- Nếu backup, commit hoặc push lỗi, tự chẩn đoán và thử khắc phục trong phạm vi đã được giao. Khi cần đầu vào hoặc quyền truy cập mới, ghi rõ bước đã thành công, bước còn chờ và nguyên nhân cụ thể. Chỉ báo push thành công sau khi xác minh remote.
