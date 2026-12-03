# B14 — kiểm chứng API, CRM và checkout qua trình duyệt

Ngày 03/12/2026. Bản ghép API/query/Livewire cuối đạt **25/25 ca, 603 assertions**; trình duyệt native đạt **4/4 ca, 138 assertions**. Cả hai process exit 0, không failure/error/skip. Biên bản này giới hạn ở phạm vi dưới đây, không tự đánh dấu checklist, toàn bộ B14, pilot hoặc kích hoạt tiền thực.

## Môi trường và source

- PHP 8.4.27; MySQL 9.6.0/InnoDB, `innodb_native_foreign_keys=1`, `foreign_key_checks=1`; schema riêng `crm96_b14_ui_test`, profile `full`. Cấp quyền/schema/storage/cache kiểm thử riêng; không dùng database vận hành.
- `CRM_PAYMENTS_ENABLED=true` chỉ truyền cho hai process HTTP/PHPUnit của lượt browser. Mặc định ứng dụng và `.env` không thay đổi; không mở đường kích hoạt B19.
- Chrome for Testing và ChromeDriver **157.0.8103.78**, headless. Input/select/click qua WebDriver native; không gán giá trị DOM, không gọi Livewire action bằng JavaScript, không có fallback nhập liệu hoặc retry ngẫu nhiên.
- CSS viewport 1440×900, 1280×800 và 768×1024 được đặt rõ qua CDP `Emulation.setDeviceMetricsOverride`, sau đó kiểm `innerWidth/innerHeight`; mỗi ảnh có assertion không tràn ngang. Đây là kiểm thử responsive của CRM, chưa phải ứng dụng Flutter hoặc iPad thật.
- JavaScript dùng để quan sát trạng thái ký sẵn, đợi binding/paint và cố ý làm mất một phản hồi HTTP **sau khi đã nhận body thật từ server**. Fault không giả lập input, kết quả hoặc trạng thái nghiệp vụ.
- HTTP riêng 8014 và driver 9515 đã được xác nhận không còn listener sau lượt cuối. Vite build đạt bằng Node 26.0.0; Blade compile và PHPStan phần source ứng dụng thuộc ownership này đạt.

26 file API/query/CRM/test được đối chiếu cả hash source gốc và hash draft trước ghép; archive `drafts/b14` được giữ nguyên. [Manifest bằng chứng](B14-checkout-ui-browser-20261203.manifest.json) lưu SHA-256 của 27 source cuối (gồm test native), hai JUnit và cả bảy ảnh. Mọi ảnh copy khớp byte hash ảnh gốc, đã xem trực tiếp.

## API, query và Livewire

Lệnh cuối trong sandbox riêng:

```text
scripts/php.sh .runtime/verify-b14.php ui full ui-final tests/Feature/Payments/Checkout/ApiTest.php tests/Feature/Payments/Checkout/QueryTest.php tests/Feature/Payments/Checkout/UiTest.php
```

JUnit `backend/storage/logs/b14-ui-final-junit.xml`: **25 tests / 603 assertions / 22.919371s**, terminal 22.925s. SHA-256 `e683fb93051731b1d3530f61d7f48262645572031aa34b2247ec7ac0ad7dec13`.

Các ca thực hiện checkout trả thiếu/P0, thu nợ riêng không đổi doanh thu hoặc kho, snapshot lúc mua bất biến, replay/key conflict, khách sỉ ngừng mua được trả nợ cũ nhưng không lập đơn mới, DTO của nhân viên không có số dư tổng quỹ, current ACL theo quyền xem tiền/khách/đơn và site. Query bounded/read-only không tự tạo tài khoản, chặn site trước khi fetch tiền, vẫn đọc lịch sử khi điểm/capability đã tắt. Livewire giữ input/key khi mất phản hồi, đổi điểm chỉ lookup yêu cầu cũ, đọc/ghi bị thu hồi, stale phải review mới, key conflict không ghi trùng; lookup thành công xóa số tiền cũ để không dùng lại. Lịch sử quỹ hiển thị đúng “Thu tiền khách”.

## WEB09 qua trình duyệt native

Test source: [CheckoutTest.php](../../backend/tests/Browser/Payments/CheckoutTest.php), group `crm-b14`. JUnit `backend/storage/logs/b14-native-junit.xml`: **4 tests / 138 assertions / 35.085856s**, terminal 35.254s. SHA-256 `e41a7e80368a147406e02ef7bbda102009b0b0ff69f5fc754b442e02b27ecb97`.

| Ca native | Oracle kiểm chứng |
|---|---|
| Khách sỉ D=1.000.000đ, S=400.000đ, P=250.000đ; sau đó đưa 1.200.000đ trả nợ; mất body sau commit rồi tra kết quả cùng key | Đơn xuất FIFO 8+2 kg, tồn 0/28 kg; lúc mua trả 250.000đ, cộng nợ 150.000đ, nợ 1.150.000đ, một phiếu thu 250.000đ. Thu nợ giữ 1.150.000đ, trả lại 50.000đ, nợ 0. Sau body loss toàn bộ signed state/key giữ nguyên; lookup không đổi hash receipt/component/snapshot/cash/account/receivable/request-result, tổng đúng hai phiếu. Snapshot lúc mua và hash toàn bộ sales/stock/lot vẫn nguyên; quỹ 1.400.000đ. |
| Thu nợ 500.000đ sau preview; process test khác thực thu 100.000đ trước khi native xác nhận | Post cũ bị stale, input/code còn nguyên, không tạo phiếu cho yêu cầu cũ. Review mới đổi key, đọc D=900.000đ, thu 500.000đ còn 400.000đ. Đúng hai phiếu cho hai lệnh thực, không có đơn bán. |
| Checkout khách sỉ P=0; tiếp tục preview thu nợ P=0 | Xuất hàng thật và cộng nợ 400.000đ, snapshot chưa trả, không có receipt/event tiền 0. Quỹ vẫn 0, chỉ có OPENING event; thu nợ 0 là NO_COLLECTION, không có key hoặc nút post, không tạo phiếu. |
| Khách lẻ đưa 100.000đ cho đơn 400.000đ, sau đó sửa đủ 400.000đ | Lần thiếu bị từ chối trước tạo đơn. Khi đủ, đơn PAID lúc mua, thu 400.000đ, receipt không gắn khách sỉ, tài khoản nợ sỉ 1.000.000đ không thay đổi. |

Mỗi ca kết thúc bằng reconcile inventory, cash và receivables, cả ba exit 0. Setup tạo tồn đầu, ca kho, kiểm đếm/duyệt/chốt và nợ đầu bằng action thật. `LEGACY_FROZEN`/`ACTIVE`/epoch là metadata fixture dành cho kiểm thử; quỹ 0 dùng caller nội bộ `Tests/Support/CashOpeningCommand`. Không mô tả các bước setup đó là UI công khai hoặc activation B19 đã hoàn thành.

## Ảnh đã kiểm tra

- [FIFO checkout, input và tổng đơn 1440×900](assets/B14-20261203-mysql96-cft157-checkout-partial-review-1440x900.png).
- [Mất phản hồi sau commit, giữ key và khóa nội dung 1280×800](assets/B14-20261203-mysql96-cft157-collection-lost-response-1280x800.png).
- [Phiếu thu nợ, thực thu và tiền thừa 768×1024](assets/B14-20261203-mysql96-cft157-collection-receipt-768x1024.png).
- [Đơn vẫn giữ snapshot 250.000đ/150.000đ sau thu hết nợ 768×1024](assets/B14-20261203-mysql96-cft157-sale-snapshot-after-collection-768x1024.png).
- [Review mới sau stale, D 900.000đ → 400.000đ 1440×900](assets/B14-20261203-mysql96-cft157-collection-stale-new-review-1440x900.png).
- [Thu nợ 0 không có xác nhận ghi sổ 768×1024](assets/B14-20261203-mysql96-cft157-zero-collection-no-confirm-768x1024.png).
- [Khách lẻ trả đủ và lô FIFO 1440×900](assets/B14-20261203-mysql96-cft157-retail-paid-1440x900.png).

## Lượt trước và giới hạn

API/Livewire lượt đầu 25 ca có 23 pass, 2 assertion fail / 594 assertions: `assertSeeInOrder` đọc raw Livewire JSON Unicode, và expected text lookup cũ. Đổi sang assertion HTML của Livewire và thông báo hiện hành; lượt cuối chạy lại đủ 25 ca đạt.

Browser lượt đầu 4 ca có 0 pass / 48 assertions, 3 errors + 1 failure: hai helper bấm xác nhận điểm trước khi `wire:confirm` sẵn sàng; một helper so outer window với CSS viewport; assertion retail dùng nhầm tên DTO derived như cột snapshot. Đã đợi binding xác nhận, đặt/đo đúng CSS viewport và assert cột paid/credit thật. Lượt cuối chạy đủ 4 ca đạt; không sửa nghiệp vụ ứng dụng để làm test qua. JUnit/output/server/input-diagnostics và ảnh lỗi lần đầu được giữ riêng trong log/`.runtime`.

Bằng chứng này không thay kiểm chứng M09 sạch/nâng cấp/recovery, cạnh tranh hai process, fault rollback backend, OpenAPI và hồi quy toàn bộ. Không khẳng định native iOS/Android, push notification hoặc nghiệp vụ B15–B19 đã đạt.
