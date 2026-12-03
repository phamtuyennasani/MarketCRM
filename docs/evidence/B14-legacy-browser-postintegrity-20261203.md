# B14 — hồi quy native các luồng CRM cũ bị ảnh hưởng

Ngày 03/12/2026, cùng source ứng dụng sau bản sửa kiểm chứng chứng từ của [B14](B14-ui-browser-postintegrity-20261203.md). Đã chạy ba file được chỉ định: ReceiveAndSell, StaleAndPendingSale và PaymentsFoundation. **Ba ca core đạt 85 assertions trong lượt đầu; ba ca B13 cuối đạt 75 assertions trong lượt riêng sạch.** Không gọi lượt đầu sáu ca là sạch; mọi lần chạy và lỗi helper đều được ghi riêng trong [manifest](B14-legacy-browser-postintegrity-20261203.manifest.json).

Môi trường MySQL 9.6.0/native FK ON, schema `crm96_b14_ui_test`, profile full/private storage/cache; Chrome for Testing và driver 157.0.8103.78. Cờ tiền chỉ bật ở process kiểm thử; fixture core vẫn STOCK_ONLY, fixture B13 chỉ đổi metadata kích hoạt dành cho test. Không dùng dev DB hoặc sửa `.env`. HTTP 8014 và driver 9515 đã giải phóng sau lượt cuối.

## Core FIFO, stale và pending

Lệnh `scripts/php.sh .runtime/b14-browser.php legacy-postintegrity` cùng ba test paths. JUnit `backend/storage/logs/b14-legacy-postintegrity-junit.xml` ghi 6 tests / 110 assertions, trong đó:

| Ca core | Kết quả và oracle |
|---|---|
| ReceiveAndSell: bán 12 kg | PASS 32 assertions: FIFO 8+4 kg, tổng 180.000đ, đúng hai items/một group, tồn 0/26 kg, GET/detail/stock và reconcile khớp. |
| StaleAndPending: hai browser cùng preview | PASS 31 assertions: browser thứ hai bán 1 kg; browser đầu bị stale, giữ 12 kg và key, không chốt lại âm thầm. Review mới đổi key/phân bổ 7+5 kg; post xong đúng hai đơn, tồn 0/25 kg. |
| StaleAndPending: mất body sau server commit | PASS 22 assertions: form/key/input giữ nguyên và khóa thao tác; đổi trạng thái ca CLOSED chỉ là fixture của ca này, retry cùng key vẫn đọc lại đúng đơn cũ, không thêm sale/items/request_result, tồn 0/26 kg. |

Tổng core riêng **3/85**. Ba lỗi còn lại của lượt sáu ca thuộc helper B13 chọn nhầm nút post ẩn, không phải failure của ba ca core. Không sửa source core test hoặc nghiệp vụ ứng dụng.

## B13 nợ đầu và nền quỹ

Lượt cuối:

```text
scripts/php.sh .runtime/b14-browser.php legacy-foundation-reacquired tests/Browser/Payments/PaymentsFoundationTest.php
```

JUnit `backend/storage/logs/b14-legacy-foundation-reacquired-junit.xml`: **3/3 ca, 75 assertions, 0 error/failure/skip**, exit 0. JUnit 33.233525s; giá trị chính xác và SHA-256 nằm trong manifest, terminal 33.407s.

- Nợ đầu 1.000.000đ: native nhập/review/post/reload; một opening/một entry, người chỉ đọc xem được đúng điểm nhưng không ghi hoặc đọc điểm ngoài quyền; reconcile khớp. **32 assertions**.
- Nợ đầu 0đ: vẫn có chứng từ và OPENING entry rõ ràng, account READY/sequence 1, không có cash event. **16 assertions**.
- Native nguồn 25.000đ, phân trang thật, cấp vào quỹ 0 rồi thêm 3.000đ do receiver khác nhận cùng điểm: quỹ 28.000đ/ba events, mỗi nguồn dùng đúng một lần, reload/history giữ đúng số dư, reconcile khớp. **27 assertions**.

Ba chỉnh sửa chỉ thuộc helper test:

1. `postReviewed` dùng selector `financial-command-confirm` có sẵn, thay selector rộng `button[wire:click=post]` vốn nay khớp nút retry đang ẩn trước nút xác nhận mới của shared wrapper.
2. Viewport helper đặt CSS metrics qua CDP rồi assert inner dimensions, thay giả định outer window bằng CSS viewport. Input/click vẫn WebDriver native.
3. `openAndReview` gọi existing `activateBrowser` sau navigation/ready trước khi nhập. Diagnostics của ca hai browser trước sửa ghi trusted focusin và field đã bind/onTop/enabled, nhưng không có keyboard/input event; code/model vẫn rỗng. Không gán DOM/model hoặc gọi action bằng JavaScript.

Các lượt được bảo toàn:

| Artifact | Kết quả |
|---|---|
| `b14-legacy-postintegrity-junit.xml` | Sáu ca: core 3 pass, B13 ba errors tại selector nút ẩn, 110 assertions/43.301s terminal. |
| `b14-legacy-foundation-final-junit.xml` | Sau sửa selector: B13 hai pass, một native-input failure trước review/post, 48 assertions/30.480s. |
| `b14-legacy-two-window-targeted-junit.xml` | Sau reacquire native target: đúng ca hai browser PASS 1/32, 20.615s. |
| `b14-legacy-foundation-reacquired-junit.xml` | Chạy lại đủ ba ca B13 PASS 3/75, 33.407s. |

Không có retry ngẫu nhiên hoặc input fallback; mỗi lượt sau đều gắn một sửa helper dựa trên selector/diagnostics quan sát được. Kết quả sáu ca nêu trên đến từ hai lượt kiểm chứng khác nhau; không có tuyên bố một batch sáu ca cuối sạch.

## Ảnh và phạm vi

Đã xem 13 ảnh và copy khớp byte hash, tên `assets/B14-20261203-legacy-postintegrity-B06-*` hoặc `...-B13-*`; manifest ghi chính xác kích thước từng PNG. Ảnh core giữ nguyên helper outer resize cũ, trên môi trường này là 1280×700 hoặc 768×824; không dùng chúng để chứng minh viewport iPad 768×1024. Bảy ảnh B13 dùng CSS viewport 1440×900/1280×800/768×1024 và assertion không tràn ngang. [B14 native riêng](B14-ui-browser-postintegrity-20261203.md) cũng đã đo đúng ba mốc CSS.

Các ảnh chính: [FIFO](assets/B14-20261203-legacy-postintegrity-B06-sale-tablet.png), [pending sau commit](assets/B14-20261203-legacy-postintegrity-B06-pending-after-commit-desktop.png), [retry qua ca đã đóng](assets/B14-20261203-legacy-postintegrity-B06-retry-committed-sale-tablet.png), [nợ đầu](assets/B14-20261203-legacy-postintegrity-B13-opening-posted-1440x900.png), [người chỉ đọc](assets/B14-20261203-legacy-postintegrity-B13-opening-reader-1280x800.png), [quỹ 28.000đ](assets/B14-20261203-legacy-postintegrity-B13-cash-session-history-768x1024.png).

Biên bản chỉ kiểm hồi quy các luồng bị ảnh hưởng, không thay toàn bộ crm-core browser, full backend regression, pilot hoặc nghiệm thu app/push native. Không tự cập nhật checklist.
