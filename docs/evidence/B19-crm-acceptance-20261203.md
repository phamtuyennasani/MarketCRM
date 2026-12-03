# B19 — nghiệm thu CRM/backend/API, 03/12/2026

**G-CRM DAT_LOCAL — B01–B19 hoàn tất, CRM210/210, checklist210/278.** Nghiệp vụ, hồi quy, browser, restore, hợp đồng API và công cụ bàn giao cuối đã đạt. Primary plan/acceptance/progress đã cập nhật; bước tiếp theo B20.01, Flutter0/68. Người kiểm tra: Codex, đối chiếu bằng lệnh, HTTP, browser và artifact thực; không phải chữ ký pilot của quản lý.

## Phạm vi đã hoàn thiện

CRM dùng Laravel/Livewire và MySQL, đủ kho, mua/bán FIFO, điều chuyển/trả/bù hàng, kiểm kê/chốt, giá vốn, thu và sửa phiếu, công nợ, duyệt và chi hoàn, quỹ/bàn giao, báo cáo/CSV, phân quyền và thông báo backend. [Map139](B19-acceptance-map-20261203.md) đối chiếu **67 AC +64 CN +8 NT =139 phần CRM/API**, không thiếu hoặc trùng mã. [Bảng149](../acceptance.md) giữ10 phần KAD trên CRM/API: AC17, AC69, MB01–06, NT04–05. Các cột Flutter chưa nghiệm thu.

Những điểm tích hợp được hoàn thiện tại B19:

- [Chuyển sổ công khai và nâng cấp hai điểm](B19-cutover-source-and-concurrency-20261203.md): core22→full28, giữ dữ liệu/migration cũ; prepare/freeze, nợ đầu0/dương, activate và nguồn tiền thật. Legacy UNKNOWN không tự thành nợ0; migrate/replay lần nữa không sinh hiệu ứng trùng. Có bảy races hai PID, rollback, source/snapshot tamper và current ACL.
- [Mở ca/quỹ nguyên tử](B19-public-opening-20261203.md): một outer transaction, nguồn dùng một lần, ZERO_OPENING_COUNT, rollback/replay/lookup giữ kết quả gốc. Core/null không truy vấn tiền; server quyết định mode. Handover actual receipts và cạnh tranh mở/cấp quỹ đã kiểm.
- [Điều chuyển khi ca CASH](B19-transfer-modes-20261203.md): gỡ blocker chỉ cho STOCK_ONLY; allowlist đúng STOCK_ONLY/STOCK_AND_CASH ở hai đầu, kể cả mixed. Giữ COUNTING, khóa, version, fingerprint và quyền; thao tác hàng không ghi tiền/nợ.
- [Hạn đọc offline của backend](B19-offline-read-lease-20261203.md): login/GET me cấp server_time/offline_read_until theo TTL và PAT/device expiry, quyền/điểm hiện tại, private/no-store. Việc app thực hiện cache/clock/journal thuộc B23.

## Hồi quy backend theo exact ID và profile

[Inventory chính thức](B19-regression-inventory-20261203.json) đọc discovery2.772 ID, completed JUnit và source lineage. Core và full chạy trên DB riêng, native FK ON, FOREIGN_KEY_CHECKS=1. Không cộng hai profile thành một suite.

| Profile / lượt | Test ID | Assertions | Kết quả |
|---|---:|---:|---|
| Core broad: Unit/Core/CoreConcurrency |2.006|16.463|PASS,0 failure/error/skip|
| Full shard A: Unit/Core/CoreConcurrency |2.006|16.501|PASS,0 failure/error/skip|
| Full shard B: Refunds/Reporting |260|3.719|PASS,0 failure/error/skip|
| Full shard C: phần Payments còn lại và toàn PaymentsConcurrency |506|9.441|PASS,0 failure/error/skip|
| Core target sau support delta |248|585|PASS, chọn lại đúng ID core|
| Full target sau support delta |248|584|PASS, chọn lại đúng ID full|
| **Core: latest result từng ID** |**2.006**|**16.464**|**PASS**|
| **Full: latest result từng ID** |**2.772**|**29.662**|**PASS**|

Ba full shards có tập ID rời nhau. Target248 mỗi profile gồm Backup+Shared246/566 và Core Payments2; không cộng chúng thành test mới. Inventory chọn assertion/result mới nhất cho mỗi ID đúng profile; vì vậy tổng assertions sau targets khác tổng broad. Thiếu/trùng/overlap/unexpected/invalid artifact đều0. Đây là nhiều tiến trình broad và target có provenance, không phải một tiến trình full2.772.

## Browser WEB01–WEB12 và vai trò/hai điểm

[Inventory browser](B19-browser-inventory-20261203.json): **46/46 exact IDs PASS,1.455 assertions latest**,0 missing/unexpected/invalid. [Biên bản và ảnh](B19-api-ui-20261203.md), [hồ sơ vai trò/hai điểm](B19-role-two-site-20261203.md) ghi user/site/chứng từ synthetic, quyền thực và source. B12.V1 có hai operator/hai browser session trên hai điểm; B19 có public upgrade hai điểm, CASH/mixed admission, capability/API/Livewire privacy và native kho/tiền. Không gọi actor chỉ được gán giao tiền vật lý là actor đã đăng nhập có quyền tiền.

Lượt broad45 trên CfT157 có31PASS/6FAIL/8ERROR và được giữ nguyên. Năm assertion tiền cũ được sửa theo định dạng hiển thị; một ca report đo inner viewport bằng CDP. Native actions dùng W3C, không JS setValue/focus hoặc retry click/command. So sánh runtime bằng matching Headless Shell/driver153 đã chạy lại19 caller IDs:17PASS/2 stale-element errors. Hai lỗi còn lại là test không đợi SPA navigation sau đổi điểm; dùng macro waitForNavigate hiện có rồi chạy lại cả3 caller IDs:3/82 PASS. WEB12 FrozenClock riêng1/54, portable B19 hai ca2/77 và các target đều có JUnit riêng. Runner tracked cuối sau cleanup/path fixes cũng2/77 PASS trên Shell153 trong33.484573s, hash5file trước/sau không đổi, HTTP/driver ports đã đóng; đây là hai ID được chọn lại lần cuối, không thêm vào46.

Inventory áp dụng thứ tự artifact được ghi rõ, giữ toàn bộ lượt lỗi, đếm mỗi ID một lần. Đây là union nhiều lượt/browser runtime có kiểm source, không phải một lượt46 sạch. Viewport desktop/tablet không phải kiểm iPad vật lý.

## Hợp đồng API, restore và vận hành

- [OpenAPI0.19.0](B19-openapi-20261203.md):181 paths,207 full operations/142 core,596 schemas/5.918 local refs. Structural route comparison và OpenAPI3.1 formal validation PASS;35 HTTP samples thực/17 schemas PASS,18 negative vectors bị từ chối. Có auth/device/current permissions, decimal/UTC6, pagination theo endpoint, offline lease, inbox/installations và error/idempotency.
- [API handoff](../api-handoff.md) có URL/fixture ephemeral, quyền, cách lấy secret ngoài Git, entrypoint portable, luồng tích hợp và xử lý202/404/mất phản hồi. Inbox dùng cursor/watermark, không áp paginator trang chung. Không hứa có staging đang mở thường trực hoặc hardcode đường dẫn máy vào app.
- [Backup→restore→verify core/full](B19-backup-restore-20261203.md) đều exit0. Core88 bảng/22 migrations/238 FK/137 CHECK; full118/28/446/206. Nợ0/dương/UNKNOWN, sửa nhầm khách, actual payout từng phần, pending/reserved/available, bàn giao thiếu,7 ảnh/6 purpose, FID current/previous keys, ORIGINAL/EFFECTIVE CSV được phục hồi và đọc qua ứng dụng. Năm reconcile, sáu HTTP replay/lookup,28 image/ACL checks, worker/scheduler recovery đạt; verify cuối INSERT/UPDATE/DELETE đều0.
- [Operations](../operations.md), [database](../database.md), [backup CLI](../backup-restore-cli.md) có cutover, forward migration, rollback ứng dụng tương thích schema, idempotency recovery, log/monitoring và lệnh đối soát. Chạy production/data thật, PITR/RPO/RTO/offsite và service manager là đợt vận hành riêng.
- [Runner portable](../../scripts/browser-isolated.md):6 checks/12 assertions bằng child giả PASS cho đường dẫn, exit, timeout, orphan, parent SIGKILL, ownership tamper và prerequisite; PHPStan/lint/Pint/help sạch. Actual crm-b19 cuối2/77 PASS với đúng công cụ đã chốt, cleanup chỉ nhóm tiến trình sở hữu.
- [Static/build](B19-static-20261203.json):PHPStan level7 lỗi0, Pint PASS, build PASS, Node11/11 PASS.27 migration trước B18 không đổi byte; hiện22 core+6 payments. Database dev không migrate/reset/seed.

## Source và giới hạn của bằng chứng

[Manifest cuối](B19-source-20261203.sha256): **1.634 file**, SHA-256 `43750467c201a3750dcf998745b7cfbae5b541f342732ca3efadc9a29aec7805`.

[Lineage](assets/B19-regression-source-lineage.json) giữ manifest lúc bắt đầu broad, backup checkpoint bất biến và checkpoint19 native callers. Sau broad launch có12 path delta, **toàn bộ thuộc tests**,0 delta app/config/schema. Gồm Pint whitespace, bounded full-only notification drain của verifier và các sửa test browser đã chạy lại đúng caller. Core verifier hai lượt giữ nguyên. Inventory kiểm hash hiện tại và exact delta trước khi PASS.

Actual backup CLI chạy trên [checkpoint riêng bất biến](B19-source-backup-checkpoint-20261203.sha256), SHA7d3fb91b…b10a5, source fingerprint d343bc00…25b54b; backend ứng dụng giống bản cuối, các sửa browser sau đó không bị gán vào source.zip cũ. Strict source-version/canonical/MutationGuard vẫn giữ, không nới bằng HEAD hoặc bỏ fingerprint.

Bằng chứng local dùng PHP8.4.27/MySQL9.6.0 native FK ON; CI remote, production, Flutter, FCM/APNs delivery và Android/iPhone/iPad thật chưa được suy là đã kiểm. Sau G-CRM, điểm code tiếp theo là **B20.01** theo thứ tự CRM trước, app sau.
