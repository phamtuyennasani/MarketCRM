# Chuyển PHP CLI và Composer sang PHP 8.4 — 04/12/2026

Yêu cầu: Composer chạy bằng PHP 8.4 trên máy Windows/FlyEnv hiện tại.

## Nguyên nhân và thay đổi

Composer là phiên bản 2.8.1; PHP thực thi Composer trước thay đổi là 8.3.30. `composer.bat` gọi `php` trên PATH. Junction `FlyEnv-Data/env/php` đang trỏ vào `FlyEnv-Data/app/php-8.3.30`, trong khi PHP 8.4.28 đã được cài tại `FlyEnv-Data/app/php-8.4.28`.

Đã đổi riêng junction PHP mặc định sang bản 8.4.28, giữ nguyên hai thư mục cài đặt. Không sửa PATH hoặc `composer.bat`. Các terminal dùng cùng đường dẫn PHP của FlyEnv nhận bản mới qua junction; không cần mở lại terminal chỉ để nạp PATH.

`backend/composer.json` đã yêu cầu `~8.4.0` và đặt `config.platform.php=8.4.27`. Bản 8.4.27 là mục tiêu giải dependency; `composer check-platform-reqs` kiểm tra runtime thật. Không sửa yêu cầu PHP, dependency, `composer.lock` hoặc cài lại package. Phiên bản Composer vẫn 2.8.1.

## Kiểm tra thực chạy

| Lệnh trong backend | Kết quả |
|---|---|
| `php -v` | PHP 8.4.28 CLI, exit 0 |
| `composer --version` | Composer 2.8.1, PHP 8.4.28, exit 0 |
| `composer validate --strict --no-check-publish` | composer.json hợp lệ, exit 0 |
| `composer check-platform-reqs` | Toàn bộ 21 yêu cầu runtime/extension đạt, PHP 8.4.28, exit 0 |
| `php artisan --version` | Laravel Framework 13.45.0, exit 0 |

Trước thay đổi, platform check thất bại vì PHP 8.3.30 không đáp ứng yêu cầu PHP >=8.4.1 của symfony/clock. Đã kiểm tra PHP 8.4.28 bằng executable trực tiếp trước khi đổi junction; script khôi phục junction cũ nếu các kiểm tra sau đổi thất bại.

Không chạy migration, seed, HTTP hoặc lệnh ghi database. Database ứng dụng không thay đổi; bỏ qua backup SQL và dọn bộ cũ. Checklist nghiệp vụ giữ 210/278, CRM 210/210 local, Flutter 0/68; không đổi trạng thái CI hoặc nghiệm thu app.

Tham chiếu: [Composer platform dependencies](https://getcomposer.org/doc/articles/composer-platform-dependencies.md), [kiểm tra runtime thật](https://getcomposer.org/doc/03-cli.md#check-platform-reqs), [FlyEnv PHP CLI version switching](https://flyenv.com/features/php).
