# B14 — API, CRM và native sau kiểm chứng chặt chứng từ

Ngày 03/12/2026. Sau bản sửa `PaymentSourceProof`, replay trực tiếp và `CheckoutResultLookup`, lượt cuối **API/query/Livewire/CN10 đạt 26/651**; **native WEB09 đạt 4/138**. Cả hai process exit 0, không failure/error/skip. [Manifest mới](B14-ui-browser-postintegrity-20261203.manifest.json) ghi hash source, JUnit và bảy ảnh của lượt này. [Biên bản trước](B14-checkout-ui-browser-20261203.md), manifest và ảnh trước được giữ nguyên; không dùng kết quả trước thay lượt sau sửa.

## API, Livewire và CN10

Sandbox MySQL 9.6.0/native FK ON, schema `crm96_b14_ui_test`, private storage/cache; không đổi `.env` hoặc database vận hành. Lệnh:

```text
scripts/php.sh .runtime/verify-b14.php ui full ui-postintegrity tests/Feature/Payments/Checkout/ApiTest.php tests/Feature/Payments/Checkout/QueryTest.php tests/Feature/Payments/Checkout/UiTest.php tests/Feature/Payments/Checkout/SiteIsolationTest.php
```

`backend/storage/logs/b14-ui-postintegrity-junit.xml`: **26 ca, 651 assertions, JUnit 25.239447s/terminal 25.249s**, exit 0. Ca CN10 cũng đã chạy riêng **1/49**, JUnit 11.207799s/terminal 11.210s; ca này đã nằm trong 26 ca, không cộng thành 27.

[SiteIsolationTest.php](../../backend/tests/Feature/Payments/Checkout/SiteIsolationTest.php) tạo cùng một khách với hai tài khoản:

- Điểm 1 xác nhận nợ đầu 1.000.000đ; điểm 2 xác nhận nợ đầu 0đ bằng `PostOpeningReceivable` thật. Tồn đầu, ca kho, kiểm đếm/duyệt/chốt và snapshot của cả hai điểm đều qua action thật. Chỉ metadata chuyển sổ ACTIVE là fixture B19; hai quỹ 0 mở qua caller nội bộ kiểm thử.
- Tại điểm 2, API preview và post S=400.000đ/P=700.000đ trả lại 300.000đ, thực giữ 400.000đ, trả nợ cộng dồn 0đ, tài khoản điểm 2 còn 0đ.
- Tất cả row/cột của tám bảng tại điểm 1 giữ nguyên: account, receivable entry, nợ đầu, receipt, snapshot thanh toán, cash event, cash session và sales. Nợ điểm 1 vẫn 1.000.000đ/quỹ 0; quỹ điểm 2 tăng 400.000đ.
- Chỉ một component CURRENT_SALE 400.000đ, không sinh SALE_CREDIT hoặc DEBT_COLLECTION. Có một customer/hai accounts/hai chứng từ nợ đầu. Receipt và snapshot gắn đúng điểm 2; GET receipt giữ số nợ 0đ/tiền thừa 300.000đ.
- Reconcile inventory/cash/receivables đều exit 0. Không tắt FK, không sửa trực tiếp số dư hoặc tạo ledger giả để làm fixture.

**CN11 vẫn CHO_XAC_MINH.** Hiện `CustomerAccountQuery` và CRM chỉ đọc theo site/account; chưa có màn hình tổng nợ bốn điểm 1m/2m/0/0.5m thành 3.5m với cùng mốc as_of và drilldown. CN10 chứng minh công nợ tách điểm, không thay kiểm chứng tổng hợp CRM của B18.

## Native WEB09 sau sửa

Lệnh private harness:

```text
scripts/php.sh .runtime/b14-browser.php native-postintegrity-final
```

`backend/storage/logs/b14-native-postintegrity-final-junit.xml`: **4 ca, 138 assertions, JUnit 37.090803s/terminal 37.262s**, exit 0. Chrome for Testing/driver 157.0.8103.78; input/select/click native, không fallback nhập liệu. Cờ tiền true chỉ ở process kiểm thử. CSS viewport được đo đúng 1440×900/1280×800/768×1024, không tràn ngang; không tuyên bố iPad thật hoặc Flutter đã nghiệm thu.

Bốn ca giữ toàn bộ oracle nghiệp vụ của [lượt trước](B14-checkout-ui-browser-20261203.md): wholesale partial FIFO 8+2 kg, snapshot 250k/150k bất biến sau thu hết nợ; mất body sau commit rồi lookup cùng key không ghi thêm; stale do thu nợ khác phải review mới; P=0 không receipt/event 0, NO_COLLECTION không key/post; retail thiếu bị từ chối và trả đủ chỉ thu đúng tiền đơn. Mỗi ca reconcile cả ba sổ đều exit 0.

Lượt `native-postintegrity` ngay trước có 3 pass / 118 assertions và 1 error tại helper login chờ dialog đổi lại chính site duy nhất, chưa vào ca stale. Helper cuối dùng đúng `SiteSwitcher::mount`: tự chọn site duy nhất đã phân công, assert option/model hiện hành; không bấm đổi lại cùng site. Không đổi source ứng dụng hoặc nội dung kiểm thử thanh toán. JUnit/output/server/diagnostics của lượt lỗi được giữ riêng; lượt cuối chạy lại đủ 4 ca.

Bảy ảnh mới được xem trực tiếp và copy khớp byte hash, tách tên `B14-20261203-postintegrity-mysql96-cft157-*`:

- [FIFO/input/tổng đơn 1440×900](assets/B14-20261203-postintegrity-mysql96-cft157-checkout-partial-review-1440x900.png).
- [Sau body loss, giữ key/khóa nội dung 1280×800](assets/B14-20261203-postintegrity-mysql96-cft157-collection-lost-response-1280x800.png).
- [Phiếu thu nợ và tiền thừa 768×1024](assets/B14-20261203-postintegrity-mysql96-cft157-collection-receipt-768x1024.png).
- [Snapshot sale sau thu nợ 768×1024](assets/B14-20261203-postintegrity-mysql96-cft157-sale-snapshot-after-collection-768x1024.png).
- [Review mới sau stale 1440×900](assets/B14-20261203-postintegrity-mysql96-cft157-collection-stale-new-review-1440x900.png).
- [Thu nợ 0 không post 768×1024](assets/B14-20261203-postintegrity-mysql96-cft157-zero-collection-no-confirm-768x1024.png).
- [Retail trả đủ 1440×900](assets/B14-20261203-postintegrity-mysql96-cft157-retail-paid-1440x900.png).

Hồi quy native FIFO/stale/pending/core cũ và nền B13 đã có [biên bản riêng](B14-legacy-browser-postintegrity-20261203.md): core 3/85 và lượt B13 cuối 3/75; các lượt lỗi được giữ riêng. Biên bản không thay schema/upgrade/recovery, source-integrity backend/concurrency, OpenAPI, hồi quy đầy đủ, pilot hoặc activation B19; không tự cập nhật checklist.
