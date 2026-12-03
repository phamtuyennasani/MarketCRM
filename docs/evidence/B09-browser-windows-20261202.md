# B09 · Chuẩn bị và kiểm tra browser trên Windows

Ngày 02/12/2026. Bằng chứng gồm lịch sử các lượt thất bại hoặc bị dừng, sửa harness và lượt browser cuối **PASS21/577**. K2 và cổng được tổng hợp cùng các kiểm tra backend tại bảng tiến độ; không suy cổng G-KHO/G-CRM đạt chỉ từ browser.

## Môi trường và phần đã xác minh

- Lượt cuối: PHP8.4.27 portable, MySQL9.6.0 FlyEnv, Headless Shell/ChromeDriver153.0.8010.52, Windows10.0.19045. Source dựa trên revision `1baba35` và working diff ngày02/12/2026.
- Môi trường lượt đầu: Chrome và ChromeDriver cùng158.0.8127.91. Các kết quả của runtime đó được giữ riêng bên dưới.
- ChromeDriver lấy từ Chrome for Testing chính thức, khớp build Chrome đã cài.
- Một smoke WebDriver biệt lập với HTML thử đã thực hiện 10 lần điều hướng → native sendKeys → native click; cả 10 lần DOM nhận đúng. Smoke này không dùng CRM hoặc database, không thay thế Dusk/WEB01–WEB07.
- `scripts/browser-test.ps1` đã qua PowerShell parser; `php -l` qua toàn bộ 13 file PHP trong `tests/Browser` và `tests/DuskTestCase.php`; `git diff --check` đạt.
- Negative test giữ một TCP listener trên 9515: script từ chối với thông báo port bị chiếm trước khi reset database hoặc khởi động HTTP server. Script không tự dừng process khác đang chiếm port.
- Guard xác minh database browser riêng đạt trước những lần thử Dusk. Không dùng database dev hoặc dữ liệu thật.

## Thay đổi harness

Thêm script PowerShell tương đương script Bash cho Windows: chọn PHP 8.4 bằng `CRM_PHP_BINARY`, kiểm tra `.env.browser`, port 8001/9515 và guard database; khởi động HTTP server riêng; chạy PHPUnit Dusk theo group/filter; luôn dọn cây HTTP server do script tạo khi kết thúc. `LogJunit` là đường dẫn tính từ `backend/`.

Chuyển riêng Dusk sang `DatabaseTruncation` có sẵn trong Laravel: migrate schema thật một lần cho mỗi connection/profile, rồi truncate dữ liệu giữa các ca. Fixture vẫn được commit để HTTP process đọc được. Không bọc browser case trong transaction chưa commit. `SupportDatabaseSafety` giữ guard trước mọi reset; thay host/port/database/profile buộc migrate lại và xóa table cache.

Giữ bảng `calendar_locks` khỏi truncation vì migration tạo sẵn singleton id1 để khóa lịch; ứng dụng chỉ khóa hàng này, không sửa nội dung. Bảng `migrations` được framework giữ tự động. Không giữ dữ liệu fixture nghiệp vụ. Đã bỏ `DatabaseMigrations` và reset trait cũ khỏi các lớp browser để không vừa truncate vừa fresh ở cùng ca. Core/Feature/Concurrency không được thay reset trong thay đổi này.

## Những lượt đầu chưa có kết quả nghiệm thu

Lượt đầu dùng MySQL 8.4.13/InnoDB với datadir trên W:, port13306, dừng có kiểm soát khi đang migration đầu vì DDL rất chậm. Lượt tiếp dùng instance test trên ổ C:, port13307, cũng dừng để chuyển harness reset. Lượt harness truncation đầu dừng trong bootstrap để hoàn thiện ngoại lệ singleton và theo yêu cầu chuyển sang MySQL FlyEnv của người dùng.

Các lượt trên chưa hoàn thành test, không có số test PASS được công bố; log hoặc file JUnit chưa hoàn chỉnh không là bằng chứng đạt. Đã dừng đúng process PHPUnit/ChromeDriver/HTTP server của các lượt thử, giữ nguyên source. Tại checkpoint ban đầu đó, lỗi native input từng gặp ở CfT157 chưa được tái kiểm chứng trên CRM/Chrome158; các lượt hoàn tất tiếp theo được ghi ở phần dưới. Không sửa UI ứng dụng hay thêm fallback JavaScript nhập/click.

Các lượt hoàn tất sau khi chuyển MySQL FlyEnv được ghi riêng bên dưới. Lệnh dùng database/account browser biệt lập và guard:

```powershell
$env:CRM_PHP_BINARY = (Resolve-Path '.runtime/php84/php.exe').Path
$env:CHROME_BINARY = (Resolve-Path '.runtime/chrome153/chrome-headless-shell-win64/chrome-headless-shell.exe').Path
$env:DUSK_CHROMEDRIVER_PATH = (Resolve-Path '.runtime/chrome153/chromedriver-win64/chromedriver.exe').Path
$env:DUSK_INPUT_DIAGNOSTICS = '1'
$env:DUSK_DIAGNOSTICS_RUN = 'windows153-shell-mysql96-core-final'
.\scripts\browser-test.ps1 -Group crm-core -LogJunit storage/logs/dusk-windows153-shell-mysql96-core-final-junit.xml
```

Chỉ cập nhật K2 hoặc nghiệm thu sau khi đọc output hoàn tất, JUnit, screenshot và các đối chiếu dữ liệu tương ứng. Ba ca B09 có source: draft/xuất/nhận mixed và thừa; mất phản hồi sau commit/retry; kiểm xong không tự mất kho và hao hụt có chứng từ riêng. Kết quả sau chuyển môi trường được ghi ở phần tiếp theo.

## MySQL 9.6 FlyEnv và lỗi native focus đã tái hiện

Theo lựa chọn mới của người dùng, test browser chuyển sang MySQL 9.6.0 FlyEnv tại 127.0.0.1:3306. Database/user `marketcrm_browser_test` riêng, guard đạt; tài khoản browser không được cấp quyền database dev. Runtime xác minh InnoDB, READ-COMMITTED, UTC, strict mode, flush log và sync binlog bằng 1. Các phiên bản MySQL 8.4 ở phần đầu là lịch sử những lượt bị dừng, không phải chuẩn đang dùng.

| Lượt | Kết quả | Artifact |
|---|---|---|
| Toàn `crm-core` trước sửa focus | 21 test, 19 PASS, 1 failure, 1 error; 438 assertions, 402.212s | `backend/storage/logs/dusk-windows158-mysql96-core-run1-junit.xml` |
| B05/B07 sau bổ sung `Page.bringToFront` trong ready | 2 test, 1 PASS, 1 error; 37 assertions, 144.928s | `backend/storage/logs/dusk-windows158-mysql96-activation-targeted-junit.xml` |
| B05/B07 sau native CDP focus emulation cho headless | 2 PASS, 145 assertions, 243.838s | `backend/storage/logs/dusk-windows158-mysql96-focus-targeted-junit.xml` |
| Toàn `crm-core` với CDP focus emulation | 21 test, 15 PASS, 1 failure, 5 errors; 457 assertions, 370.295s | `backend/storage/logs/dusk-windows158-mysql96-core-focus-final-junit.xml` |

Run1 đạt riêng B03 5/74, B01 1/5, B04 2/42, B06 sale 1/31 + stale/pending 2/53, B08 3/88 và B09 3/68. Không dùng các kết quả module để gọi toàn bộ K2 đạt khi vẫn còn hai lỗi browser chung.

Hai lỗi đã tái hiện là B07 textarea lý do còn rỗng sau `type`, và B05 link tạo phiếu được WebDriver ACK nhưng không có pointer/click tới DOM. Observer cho thấy trang và Alpine đã sẵn sàng, không có HTTP500/SQL error ở bước lỗi. Sau thêm `Page.bringToFront` trong helper ready, B05 qua nhưng B07 bị chính assertion `document.hasFocus()` chặn. Đây là bằng chứng lỗi trạng thái focus/input của lượt headless đó; chưa có chứng cứ sai ledger trong các bước dừng này.

Đã thử `Emulation.setFocusEmulationEnabled(true)` chỉ cho headless. [Chrome DevTools Protocol chính thức](https://chromedevtools.github.io/devtools-protocol/tot/Emulation/#method-setFocusEmulationEnabled) mô tả lệnh mô phỏng trang focused/active. Targeted qua nhưng full vẫn lỗi mất input và chờ dialog; vì vậy **đã bỏ thử nghiệm CDP focus emulation khỏi source**. Không set giá trị form, sửa Livewire model, dispatch input/click JavaScript hoặc tự thử lại thao tác thất bại. Giữ assertion focus/visibility, readiness và các `assertInputValue`/SQL đối chiếu. Dusk tiếp tục gửi phím, chọn và click qua WebDriver. Observer read-only và ảnh lỗi cũ được giữ.

Snapshot observer cuối hai ca targeted đều focus/visibility đúng; log observer được tạo lại theo mỗi document nên snapshot trang chứng từ sau chuyển trang không giữ đầy đủ lịch sử input của cả ca. Không suy số sự kiện native toàn ca từ snapshot cuối đó. Scoped Pint cho 8 file browser/base đã sửa đạt, PHP syntax và PowerShell parser đạt.

Lượt full Chrome158 sau thử focus kết thúc có 6 lỗi: Bootstrap logout sau resize bị `element not interactable`; B06 input kg rỗng; B05 không chuyển tới form; cả 3 ca B09 dừng vì native confirm không xuất hiện. Kết quả này không được gộp với kết quả module ở run1 để tạo một lượt xanh.

## Kiểm chứng Chrome for Testing 153 độc lập

[Chromium issue 571158512](https://issues.chromium.org/issues/571158512) mô tả headless có lúc ACK input nhưng không chuyển trusted event vào DOM dù trang visible/focused; báo cáo có dữ liệu Windows và Linux. Metadata ghi build154, chưa xác định phiên bản bắt đầu lỗi. Vì vậy153 là một ứng viên kiểm chứng, không tự coi là phiên bản đã biết chắc không lỗi chỉ từ metadata.

Đã tải portable Chrome và ChromeDriver **153.0.8010.52** cùng build từ [manifest milestone chính thức](https://googlechromelabs.github.io/chrome-for-testing/latest-versions-per-milestone-with-downloads.json), tách trong `.runtime/chrome153/`, không thay bản Chrome158 của người dùng. Hai archive Windows:

- [Chrome win64 153.0.8010.52](https://storage.googleapis.com/chrome-for-testing-public/153.0.8010.52/win64/chrome-win64.zip).
- [ChromeDriver win64 153.0.8010.52](https://storage.googleapis.com/chrome-for-testing-public/153.0.8010.52/win64/chromedriver-win64.zip).

Minimal native probe 153 đạt10/10. Target B05/B06/B09 đạt **8 test, 197 assertions, 200.098s**, artifact `backend/storage/logs/dusk-windows153-mysql96-targeted-junit.xml`. Source không có CDP focus emulation, JavaScript gán input hoặc retry. B06 có click thật vào ô kg và kiểm tra activeElement trước gõ để phản ánh thao tác người dùng sau chọn sản phẩm. Bootstrap đợi DOM/dashboard và nút logout visible; không thay assertion nghiệp vụ.

Lượt gọi target đầu có 0 test do PHPUnit12 yêu cầu lặp `--group` thay vì một group chứa dấu phẩy; không tính là đạt. Script PowerShell đã tách danh sách group thành các cờ tương ứng; `--list-tests` xác minh đúng8 trước chạy lại.

Full Chrome153 thường kết thúc **21 test, 16 PASS, 1 failure, 4 errors; 499 assertions, 354.149s**, artifact `backend/storage/logs/dusk-windows153-mysql96-core-final-junit.xml`. B09 và B06 qua nhưng B01 logout, B04 input/confirm, B05 reader focus và B08 mixed vẫn lỗi. Không coi Chrome153 thường là runtime đã qua full suite chỉ dựa vào target8.

B01 còn có vấn đề readiness sau resize desktop → tablet → desktop: nút sidebar có thể được WebDriver coi displayed khi vẫn đang chuyển vị trí. Đã bổ sung đợi rect nằm trong viewport, hit-test đúng nút/descendant và rect ổn định qua hai animation frame trước click. Không bỏ bước resize hoặc logout, không thêm sleep/retry hành động. B06 click thật ô kg rồi kiểm tra activeElement trước gõ; trace lỗi trước không có trusted key/input vào ô nên chưa có cơ sở sửa model ứng dụng.

## Đối chiếu Headless Shell cùng Blink153

Theo [tài liệu Chrome chính thức](https://developer.chrome.com/docs/automation-and-testing/headless-chrome-shell#can-i-use-this-with-selenium-webdriver-chromedriver), Headless Shell hỗ trợ Selenium/WebDriver/ChromeDriver. Đã tải [chrome-headless-shell win64 153.0.8010.52](https://storage.googleapis.com/chrome-for-testing-public/153.0.8010.52/win64/chrome-headless-shell-win64.zip), dùng cùng ChromeDriver153.0.8010.52. Đây là binary kiểm thử riêng, không thay browser của người dùng.

Probe độc lập đạt 10/10 input/click với kiểm tra `event.isTrusted=true`, resize WindowRect1280×900 → 768×1024 → 1280×900 đúng, native confirm được WebDriver đọc và accept thật. Không CDP focus emulation, không gán input bằng JavaScript. Target B05/B06/B09 đạt **8 test, 197 assertions, 168.710s**: `backend/storage/logs/dusk-windows153-shell-mysql96-targeted-junit.xml`.

## Kết quả đầy đủ cuối cùng

Full shell kết thúc **PASS21/21 test, 577 assertions, 376.181s, exit0**, artifact `backend/storage/logs/dusk-windows153-shell-mysql96-core-final-junit.xml`. Không có failure/error hoặc snapshot failure mới trong lượt này. Không chạy lặp ngẫu nhiên để thay kết quả; đây là lượt chạy sau thay đổi harness và runtime đã nêu, với fixture/database browser biệt lập.

| Nhóm | Test | Assertions | Kết quả |
|---|---:|---:|---|
| B03 login/scope/catalog/inbox | 5 | 74 | PASS |
| B01 bootstrap responsive/logout | 1 | 5 | PASS |
| B07 HOLD/count/cancel/approve/close/pending | 2 | 171 | PASS |
| B04 opening/shift/stock/ledger | 2 | 42 | PASS |
| B06 sale FIFO | 1 | 31 | PASS |
| B05 purchasing/receiving/reader ACL | 2 | 45 | PASS |
| B08 mixed return/DESTROY pending/PRICE0 | 3 | 88 | PASS |
| B06 stale/pending | 2 | 53 | PASS |
| B09 transfer/mixed/excess/pending/inspection/waste | 3 | 68 | PASS |
| Tổng | 21 | 577 | PASS |

Đã mở kiểm ảnh từ chính lượt cuối rồi chép mới, không ghi đè ảnh lịch sử:

- [Xuất20kg vào TRANSIT trên desktop](assets/B09-mysql96-shell153-dispatched-desktop.png).
- [Tablet nhận20kg gồm SELLABLE12/HOLD8, quan sát thừa1kg tách ngoài sổ](assets/B09-mysql96-shell153-mixed-tablet.png).
- [Tablet sau kiểm xong và hao hụt2kg, TRANSIT còn18kg](assets/B09-mysql96-shell153-waste-tablet.png).

Các nguồn Sale/lô và sổ kho được đối chiếu trong từng ca, không dùng screenshot thay assertion DB. Kết quả đủ cho phần browser hiện có B01–B09 trên runtime đã kiểm; không khẳng định mọi bản Chrome headless đều ổn hoặc không bao giờ flaky. CI Linux cần chạy workflow riêng để xác minh. Đây là responsive web, không chứng minh native iPad/Flutter hoặc push; B10/B11, WEB07 đầy đủ/WEB08 và các cổng sau vẫn theo checklist.
