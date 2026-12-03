# B13 — kiểm thử CRM nợ đầu và nền quỹ

Checkpoint 03/12/2026. Lượt cuối **PASS 3/3 ca, 75 assertions, không lỗi hoặc bỏ qua, process exit 0**. Đây là kiểm chứng kỹ thuật bằng dữ liệu giả lập trên môi trường local; không phải xác nhận pilot của người quản lý và không cho phép kích hoạt tiền thực tế trước B19.

## Môi trường và bằng chứng gốc

- Windows; PHP 8.4.27; MySQL 9.6.0/InnoDB, `innodb_native_foreign_keys=ON`, session FK checks bật; profile `full`.
- Database riêng `marketcrm_b13_full_20261203_6526408b3f`, tài khoản chỉ được cấp schema kiểm thử riêng. Private storage, local disk, compiled views và năm cache paths nằm dưới `C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-full-browser-6526408b3f`.
- `CRM_PAYMENTS_ENABLED=true` chỉ được truyền cho process kiểm thử riêng để chạy fixture; mặc định ứng dụng vẫn false. Không sửa `.env` vận hành hoặc `.env.browser` cũ.
- Chrome Headless Shell và ChromeDriver cùng bản **153.0.8010.52**; thao tác input/select/click qua WebDriver native. JavaScript chỉ quan sát trạng thái, đợi Livewire/paint và đo viewport; không gán giá trị form hoặc gọi action thay người dùng.
- HTTP riêng `127.0.0.1:8001`, driver riêng `127.0.0.1:9515`. Hai cổng đã được xác nhận không còn listener sau lượt chạy; server/driver do launcher tạo đã dọn. Server 8000, database vận hành và các schema kiểm thử khác không được sử dụng.
- Build Vite terminal PASS; CSS `app-mRYNfJ46.css`. Source chart/width được giữ nguyên.
- Recorder HTTP tắt. Artifact/JUnit/screenshot của lượt trước và raw timing B12 được giữ nguyên.

Test source: [PaymentsFoundationTest.php](../../backend/tests/Browser/Payments/PaymentsFoundationTest.php). Group `crm-b13`, discovery đúng **3** trường hợp. SHA-256 test source:

```text
e3f19c6460f8828f56b5beb4b5997f5b9e50397e6f57d5945e5b1754818f3f00
```

Lượt cuối `payments-browser-r2`, UTC 02/12/2026 21:44:03 → 21:53:47, tương ứng sáng 03/12 tại múi giờ nghiệp vụ. PHPUnit terminal **582.585 giây**; tổng thời gian trong JUnit **582.121941 giây**, gồm tạo schema lần đầu. JUnit gốc:

```text
C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-full-browser-6526408b3f/storage/logs/payments-browser-r2-junit.xml
SHA-256 f3781a7bbdbc10f75dd8fe2caa284558d4aae1d5f94ed6596d4cc21f14613972
```

[Manifest](B13-payments-browser-20261203.manifest.json) ghi kích thước và hash của cả bảy ảnh đã xem trực tiếp; byte hash ảnh copy khớp ảnh gốc.

## Phạm vi nghiệp vụ đã thực hiện

| Ca thực tế qua CRM | Oracle và kết quả |
|---|---|
| Nợ đầu 1.000.000đ: nhập → kiểm tra → xác nhận → tải lại; người khác chỉ đọc cùng điểm và thử mở điểm ngoài quyền | Bước kiểm tra chưa tạo chứng từ/entry; sau xác nhận có đúng một opening và một entry, số dư 1.000.000đ. Tải lại không có form nhập lần nữa. Người chỉ đọc xem được chứng từ, truy cập sai điểm nhận 403. Không đổi số đơn, kho hoặc cash event; reconcile công nợ 0. **32 assertions**. |
| Nợ đầu bằng 0: nhập và xác nhận rõ ràng → tải lại | Có một chứng từ và một OPENING entry số tiền `"0"`, account READY, sequence `"1"`; không sinh cash event. Reconcile công nợ 0. **16 assertions**. |
| Xác nhận thực nhận 25.000đ → phân trang nguồn → cấp quỹ → cấp thêm nguồn 3.000đ do người khác nhận cùng điểm → xem lại lịch sử | Nguồn chưa được tạo ở bước kiểm tra; dùng trang 2 thật để thấy nguồn cũ. Quỹ mở 0 có đúng một OPENING0; hai nguồn được cấp native qua CRM, kể cả receiver khác người phụ trách quỹ. Cuối cùng số dư **28.000đ**, ba events (0 + 25.000 + 3.000), mỗi nguồn đã cấp chỉ một use. Tải lại giữ đúng số dư; reconcile quỹ 0. **27 assertions**. |

Setup sử dụng các action thật để nhập tồn đầu, mở ca kho, kiểm đếm, duyệt và chốt kho, tạo `ShiftCloseSnapshot` hợp lệ. Metadata `LEGACY_FROZEN`/`ACTIVE` và epoch là **fixture chỉ dành cho kiểm thử**. Quỹ 0 được mở bằng caller nội bộ `Tests/Support/CashOpeningCommand`; không gọi hoặc bổ sung đường kích hoạt/mở ca tiền công khai. Các nguồn dùng để kiểm tra phân trang và nguồn 3.000đ của người nhận khác được chuẩn bị bằng action thật. Những bước setup này không được mô tả là thao tác UI của người dùng.

Nợ đầu, xác nhận nguồn 25.000đ và cả hai lần cấp tiền được thao tác trực tiếp trên CRM bằng input/select/review/post. Không có checkout, thu nợ khách, phân bổ về hóa đơn, hoàn tiền hoặc bàn giao quỹ trong lượt B13 này.

## Ảnh desktop và tablet

Các viewport được xác nhận bằng `window.innerWidth/innerHeight`; document không vượt chiều ngang viewport. Ba mốc theo đặc tả CRM mục 3.1 là **1440×900, 1280×800, 768×1024**. Không dùng kích thước cửa sổ thay cho kích thước viewport.

Nợ đầu có tiền, desktop 1440×900:

![Nợ đầu đã xác nhận](assets/B13-20261203-mysql96-shell153-opening-posted-1440x900.png)

Sổ nợ, tablet 768×1024:

![Sổ nợ tại điểm](assets/B13-20261203-mysql96-shell153-opening-ledger-768x1024.png)

Tài khoản chỉ đọc, 1280×800:

![Người chỉ đọc xem chứng từ](assets/B13-20261203-mysql96-shell153-opening-reader-1280x800.png)

Nợ đầu 0 có chứng từ, 1280×800:

![Nợ đầu bằng không](assets/B13-20261203-mysql96-shell153-opening-zero-1280x800.png)

Biên nhận tiền mặt và các nguồn cùng điểm, 1440×900:

![Nguồn tiền đã thực nhận](assets/B13-20261203-mysql96-shell153-cash-sources-1440x900.png)

Trang 2 thật của danh sách nguồn, 768×1024:

![Phân trang nguồn tiền](assets/B13-20261203-mysql96-shell153-cash-sources-page2-768x1024.png)

Lịch sử quỹ, 768×1024:

![Quỹ theo sổ 28000 đồng](assets/B13-20261203-mysql96-shell153-cash-session-history-768x1024.png)

## Lượt thiết lập trước và thay đổi đã kiểm chứng

Lượt `payments-browser-final` trước đó giữ nguyên JUnit SHA-256 `b906b9bf06fa887b9479fb222835b39ba274de78bf0e23d6c145aab38096bc61`. Ba ca dừng tại helper `waitForLivewireToLoad` ở bước đăng nhập, chưa kiểm chứng nghiệp vụ. Nguyên nhân: launcher đặt PHPUnit ở `APP_ENV=browser`, trong khi bản Livewire đã cài chỉ đăng ký các Dusk macro ở `testing`. Lượt R2 giữ HTTP ở `browser`, chạy PHPUnit ở `testing`, cùng database/full profile/private filesystem; preflight xác nhận cả hai macro cần thiết đã đăng ký.

Lượt đầu còn ghi `ExitCode=null` do cách đọc process bất đồng bộ trên Windows; không được coi là thành công. Launcher R2 giữ process handle, kiểm tra trước bằng child process trả mã 7, và đã thu **exit 0 thực** từ PHPUnit.

Sau khi lượt đầu kết thúc, bỏ điều kiện UI bắt receiver của nguồn phải bằng người phụ trách quỹ. Điều kiện nghiệp vụ vẫn là nguồn dương, chưa dùng và đúng điểm; domain không thay đổi. Lượt R2 kiểm trực tiếp nguồn 3.000đ do người khác nhận cùng điểm qua chọn nguồn và xác nhận cấp tiền native.

Biên bản này chỉ bổ sung bằng chứng browser B13; không tự đánh dấu checklist hoặc gate. Bằng chứng backend công nợ và schema nằm trong [B13 receivables](B13-receivables-20261203.md) và [B13 schema](B13-schema-foundation-20261203.md).
