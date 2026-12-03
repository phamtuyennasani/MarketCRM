# B13 — nợ đầu, provenance và CRM/API, 03/12/2026

Working diff sau `1baba35`, PHP8.4.27/MySQL9.6.0/nativeFKON. Chưa hoàn tất B13 hoặc kích hoạt tiền thật; các database kiểm thử riêng có user chỉ được truy cập schema của mình, private storage/cache/views và guard trước DDL. Không thay dữ liệu `marketcrm_dev`.

## Receivables cuối cùng

**33tests/205assertions PASS**,232.230s,exit0,0failure/error/skip:28feature +5tranh chấp hai PHP process thật. Test feature ở `tests/Feature/Payments/Opening/OpeningReceivablesTest.php`, `CustomerFinancialProvenanceTest.php`; concurrency ở `tests/Concurrency/Payments/Opening/OpeningConcurrencyTest.php`. Database `marketcrm_b13_full_20261203_849749dfd6`, private root `C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-full-receivables-849749dfd6`.

Runner `.runtime/run-b13-receivables-tests.php`, phase `receivables-final-33`. JUnit `storage/logs/receivables-final-33-junit.xml` trong private root, SHA256 `b5db3af420bf3e1cec0d683428b2d612107cb7143df090c9f06a629657074758`.

Đã kiểm: nợ đầu1.000.000đ và0đ, một chứng từ/entry/account, không thay doanh thu/kg/đơn/tiền mặt; hai mã yêu cầu và replay cùng mã không nhân nợ; quyền đọc hiện tại khi replay; chống ghi ở PREPARING/căn cứ đổi/ca cũ chưa khóa; tài khoản thiếu hoặc NOT_INITIALIZED giữ balance=null khi đọc. Khách đã ngừng mua vẫn được đối chiếu nợ lịch sử bằng quyền quản trị.

Native READY0 cần chứng cứ tạo khách trong ACTIVE đúng site/epoch, command còn pending, chưa có lịch sử UNKNOWN; không suy từ created_at hoặc proposed cutoff. Tạo khách global/nhập cũ/còn vận hành STOCK_ONLY không tự READY0. Recheck quyền ghi sau khi đợi site lock. Core/null và saleStatus không tự truy vấn bảng tiền. Điều chỉnh có nguồn/proof, không âm dư nợ; reconcile phát hiện sai/thiếu nguồn, leg, sequence và projection, không sửa dữ liệu.

Các lỗi smoke đã sửa và giữ artifact: so sánh DATETIME mất microseconds khi bind cutoff; test so mảng PHP với JSON MySQL khác thứ tự key; fixture tạo hai kỳ ACTIVE và fixture closed_at mất microseconds. Production guard hiện so UTC DATETIME(6) tường minh và fingerprint với snapshot gốc. Lượt33cuối kiểm toàn bộ source đã sửa; không cộng dồn các smoke lỗi thành PASS.

## CRM/API và profile boundary

`FinanceSurfacesTest.php`8ca + `PaymentsBoundaryTest.php`1ca trên full: **9/81 PASS**,101.794s,exit0,0skip/problem. Database `marketcrm_b13_full_20261203_fc95b18401`, phase `surfaces-final`; JUnit SHA256 `b5e5a5fe9e0036e2e648116db6ed468a9e4593fecb2fd11219f17bd397bd4de3`.

Các hành vi đã chạy qua HTTP/Livewire: đọc nợ chưa xác định không tạo account, scope theo site, chốt nợ0/replay/result lookup và revoke; preview chưa ghi sổ, ghi bằng nội dung đã xác nhận; đổi điểm làm việc bị chặn; ghi nhận tiền quỹ bằng người nhận thực tế; escape chứng cứ HTML; funding/replay chỉ cộng event một lần; đọc lịch sử quỹ; public mở ca tôn trọng freeze và chưa cho kích hoạt cash trước B19. Sources/sessions có phân trang, hiển thị nguồn đã dùng vào quỹ nào.

Lượt `surfaces-first` trước đó7/8qua, một fixture dùng property kỳ không tồn tại; sửa fixture rồi chạy lại đủ9ca. Lỗi tên method authorize của component mới được phát hiện khi bootstrap trong lượt cash đầu; đã đổi thành assertReadAccess, PHPStan toàn repo hiện0lỗi.

Core-only `PaymentsBoundaryTest.php`: **1/14 PASS**,112.843s, schema không có bảng tiền. Query listener kiểm luồng tạo khách/mở ca/bán/đọc đơn/kiểm kê/chốt ca không truy vấn bất cứ bảng tiền nào. Account balance chưa biết=null; routes tiền không đăng ký. JUnit `boundary-first-junit.xml` trong root `C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-core-12179ff32a`, SHA256 `f84ddd21f264980f26221d990853b46d7027ec8679e571d71b57a5fe01a79651`.

## Kiểm tra chung và giới hạn

Unit306/823 PASS,16.565s, JUnit SHA256 `181b81f910c0617dae7518c0ba4319cf820e13ebe8755269c9f18f748b3a2002`; Pint --test PASS; PHPStan toàn bộ0lỗi; build qua npm/vp PASS3.38s. Lệnh gọi trực tiếp vite/bin/vite.js trước đó sai vì dự án dùng vite-plus; đã chạy đúng script build. Build có cảnh báo fontaine tùy chọn, không lỗi build.

OpenAPI0.13.0 bản cuối sau sửa mô tả ACL: formal validator0.9.0 PASS,30schema vectors đạt; structural/local-reference/profile-aware exact route coverage PASS: core141/141 vàfull152/152,129paths/380schemas/3785references, kiểm route không được truy cập DB. SHA256 `edadb36fa796ac4c9b3cad70241beb7cf9e6bb5dbf36526a4eb29a2a56af02e5`; proof `.runtime/b13-cash-acl-doc-proof.json` SHA256 `bd8e66cef1c680ae3888e25c455785d54ba29eb02df63fa2002ebfe5ea9fd634`. Revision mô tả chỉ đổi4đoạn quyền Fund/lookup, schema shape không đổi. Bản trước còn có2negative profile-boundary đạt trong `.runtime/b13-schema-openapi-proof.json`, giữ nguyên bằng chứng. CI đã thêm matrix core/full cho cả backend và browser bằng service MySQL riêng từng job, chưa chạy remote.

[Browser B13](B13-payments-browser-20261203.md) đã đạt3/75 qua thao tác native và7ảnh desktop/tablet. Lượt tổng hợp cuối87/623 với quyền đọc quỹ/audit và diễn tập recoveryM08 đã PASS theo [bằng chứng B13](B13-payments-foundation-20261203.md). Các lỗi fixture audit chọn trùng business/command.completed đã được sửa và giữ lượt lỗi riêng, không cộng lượt lỗi thành full PASS.

Hồi quy đầy đủ đã đạt core954/12442 vàfull954/12453, mỗi lượt exit0, đủ954uniqueIDs/0skip; các đối chiếu cuối có trong [tổng hợp B13](B13-payments-foundation-20261203.md). B13.01–.08/K1/K2/D1 hoàn tất local; G-CRM vẫn mở. CN19/CN29 CRM/API DAT, CN26/CN28 giữ CHO_XAC_MINH cho phần checkout/activation tích hợp B14–B19, không suy toàn bộ CRM tiền đã nghiệm thu.
