# B13 — nền công nợ và quỹ tiền mặt

Cập nhật03/12/2026: **B13 hoàn tất local, gồm.01–.08/K1/K2/D1.** Hai lượt hồi quy954ca mỗi profile đã đạt, các kiểm tra cuối và đối chiếu đủIDs/0skip hoàn tất. Checklist143/278, CRM143/210. G-CRM chưa đạt, chưa bật thu tiền thực tế và chưa tạo Flutter. Bằng chứng kiểm thử dùng working diff trên baseline `1baba35`, giữ nguyên các thay đổi có sẵn. Giai đoạn kiểm thử này chưa commit/push; yêu cầu sao lưu database rồi commit/push của người dùng là checkpoint tiếp theo, không phải kết quả đã được công bố ở đây.

## Source và phạm vi

M08 thêm11bảng và các supporting indexes/FKs qua migration payments riêng. Tài khoản khách/điểm có unique, version, sequence, initialization origin và proof; nợ đầu kể cả0 ghi đúng một lần. Native READY0 cần creation command đúng site/epoch ACTIVE và không có lịch sử UNKNOWN; khách cũ/khách import/missing account không tự coi như nợ0. Ca STOCK_ONLY và các đơn thiếu settlement vẫn UNKNOWN_PRE_CUTOVER.

Receivables/PostEntry và Cash/PostCashEvent là internal typed writers, không có endpoint ghi delta tùy ý. Chứng từ, entry/event, balance/version, audit và request result cùng transaction. Cash source đã thực nhận chỉ dùng một lần cho OPENING/FUNDING; nguồn cùng điểm có thể do người khác nhận, mỗi nguồn vẫn có người nhận/xác nhận thật. Cash session gắn một ca, đúng mode/site/period; OPENING là một event tổng, không cộng header lần nữa.

Core dùng các adapter null không truy vấn bảng tiền. Full dùng policy dưới site lock: chưa chuyển sổ tiếp tục STOCK_ONLY, LEGACY_FROZEN bị chặn, ACTIVE không lùi về kho cũ. Public mở ca tiền còn bị `PAYMENTS_ACTIVATION_PENDING` đến B19; primitive mở quỹ được kiểm bằng caller test cùng outer command thật. Không có public activation/freeze/open-cash-session endpoint ở B13.

CRM/API full có nợ đầu, tài khoản/sổ nợ, nguồn tiền và quỹ theo ca; đọc không tự tạo account. Preview giữ nội dung và request key; timeout/retry giữ nguyên yêu cầu; đổi điểm không âm thầm ghi vào điểm cũ. Sources/sessions có phân trang. Các action yêu cầu quyền write tương ứng; kết quả quỹ và replay cần cash.view hiện tại. Chỉ xác nhận biên nhận nguồn của chính lệnh được giữ ngoại lệ view OR own write vì không trả aggregate quỹ.

Đã sửa lỗ hổng audit: quyền quản trị và xem kho không tự mở before/after chứa tiền. Audit kiểm thêm current cash.view/payments.view theo nguồn, kể cả native provenance ghi dưới operation catalog; core profile đọc audit cũ trên full DB vẫn che payload tiền mà không truy vấn bảng payments.

## Kiểm thử tổng hợp source cuối

Lệnh từ gốc repo, runner local gitignored:

```powershell
rtk proxy .runtime/php84/php.exe .runtime/run-b13-qa-tests.php run full payments-integrated-final --testsuite=Payments,PaymentsConcurrency
```

**87tests/623assertions PASS**,1118.463s,exit0,0failure/error/skip. MySQL9.6.0/nativeFKON, PHP8.4.27, schema/user riêng `marketcrm_b13_full_20261203_8796cca898`, storage/views/bootstrap/cache đều ở C-private. Guard danh tính/quyền chạy trước DDL. Không dùng database phát triển hoặc database của lượt hồi quy đang chạy.

JUnit gốc: `C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-full-qa-8796cca898/storage/logs/payments-integrated-final-junit.xml`, SHA256 `be8c4187a0a9dfb76ff3f159c0565933b9019ad57321e84e6a2dafc1f5bed2d1`. Discovery SHA256 `bd26fbaece93ddbe2122eca6b7cab46cf433bb79c92a5f42f98218212021a183`; independent verifier đối chiếu đủ87unique IDs, không thừa/thiếu.19file Cash frozen giữ đúng checksum sau chạy.

| Nhóm | Kết quả trong cùng lượt87 |
|---|---|
| Schema/upgrade | 14ca: FK/CHECK native thật, NULL escapes, mode/session/source typed links, empty down/up và partial-DDL/retry refusal |
| Opening/provenance | 28feature +5realprocess: nợ1.000.000/0, native0/unknown gap, typed source, replay/current ACL, giảm nợ không âm |
| CRM/API và audit | 8FinanceSurfaces +3FinancialAuditAccess: scope/read-only GET, preview/post, work-site switch, source/fund/lookup, revoke và core-on-full audit protection |
| Cash | 29ca/230assertions:14command,4atomicity,6reconcile,5concurrency; gồm strict read ACL mới và stale ZERO claim rejection |

Các process races là hai PHP process/transaction thật. Read-only observer chỉ thu P_S của đúng QA schema, site và worker connection IDs:4physical matched waits cho5scenarios; scenario snapshot đọc nhất quán không cần chặn writer. Ba trường hợp cùng nguồn có request claim FK yêu cầu shared lock S trên Sites.PRIMARY, chờ exclusive lock X do process còn lại giữ. Request claim này là chỗ tranh chấp thực tế trước SELECT FOR UPDATE. Các kết quả SourceUse/event/balance và one-use uniqueness vẫn là oracle nghiệp vụ. [Chi tiết Cash và observer](B13-cash-20261203.md).

Giữ các lượt lỗi trước riêng: tên method component trùng authorize; smoke microseconds/canonical JSON/fixture ACTIVE; browser APP_ENV/macros/Windows ExitCode; cash harness chờ sai chỗ khóa và barrier tự gây S→X upgrade wait; audit fixture chọn cả business audit và command.completed. Đã sửa rồi kiểm lại trong scope phù hợp, không cộng dồn các lượt lỗi thành full PASS. Lượt87 cuối đủ toàn bộ Payments/PaymentsConcurrency với source đã sửa.

## Browser và phục hồi

- [Browser3/75](B13-payments-browser-20261203.md) PASS qua thao tác native,7ảnh ở1440×900/1280×800/768×1024, không overflow; gồm nguồn do receiver khác cùng điểm, quỹ0+25000+3000=28000. HTTP8001/driver9515 đã dừng. Actor/data synthetic; chưa phải pilot hoặc Flutter.
- [M08 recovery](B13-m08-upgrade-recovery-20261203.md) cả5phase dump/fault/restore/forward/verify PASS. Baseline có88bảng/330dòng/22migration, FIFO2lô/TRANSIT3kg/2cađóng/2phiên giá/12valuationrows; fault thực89bảng, restore đúng canonical ban đầu, forward99bảng/331dòng/23migration.87rowdigests/85schemas và22migrationrows cũ giữ nguyên;11bảng tài chính mới rỗng.297FK/155CHECK không vi phạm; native/FK1, appRC/UTC/STRICT/durability1/1, finalverify0mutation. Đây là SQL-only DDL recovery, không thay kiểm chứng full bundle/ảnh/keys của B12.
- Sau lượt87, ba CLI reconcile inventory/receivables/cash chạy riêng trên QA đều exit0. Sau cleanup fixture, các lệnh này là sanity check; các tình huống ledger có dữ liệu đã kiểm trong87ca, không dùng database rỗng thay cho test nghiệp vụ.

## Hồi quy và kiểm tra cuối

| Profile riêng | Kết quả | JUnit SHA256 |
|---|---|---|
| core | **954ca/12442assertions PASS** | `084bd28ed72b0d60fc8fe07a416619e2307d1f4ba84cddbc3ec465c2e01a253f` |
| full | **954ca/12453assertions PASS** | `f1a4462fad3fb60563fe680046aa12285f8c8a2fba692b4d0784534ce4d473de` |

Cả hai exit0,0error/failure/skip,954uniqueIDs đúng discovery mỗi lượt, gồm882Core+72CoreConcurrency. Discovery chung SHA `0ea83db45a99bf8bbde88bc62dab28f8c74179918b6b690f2e8ba7037e2e80d6`. Root đã thu terminal đúng hai exec gốc, không dùng kết quả process con thay kết quả thật. MySQL9.6.0/nativeFKON, schema/user/FS riêng; không đổi source ứng dụng để triển khai B14 trong lúc các lượt này chạy.

JUnit tại `C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-core-12179ff32a/storage/logs/regression-core-junit.xml` và `C:/Users/Admin/AppData/Local/Temp/marketcrm-b13-full-fc95b18401/storage/logs/regression-full-junit.xml`. Các helper local `verify-b13-phase.php` và `verify-b13-test-terminals.php` đã đối chiếu hash/IDs thật; terminal integrity tổng hợp PASS. Core có inventory reconcile0; full có inventory/receivables/cash reconcile0. Native preflight cuối cả hai xác nhận9.6.0/nativeON/FK1. Đây là sanity sau cleanup; không thay các ledger histories thực đã kiểm trong các test.

## Kiểm tra chung và ranh giới

Unit306/823, Pint --test, PHPStan toàn bộ0 và scoped các file sửa sau đó, npm/vp build đều đã đạt. [Chi tiết và bằng chứng trước đó](B13-receivables-20261203.md). OpenAPI0.13.0 SHA `edadb36fa796ac4c9b3cad70241beb7cf9e6bb5dbf36526a4eb29a2a56af02e5`: formal validator/30schema vectors và exact offline route coverage core141/full152 đạt,129paths/380schemas/3785refs. CI đã cấu hình core/full cho backend/browser; remote chưa chạy.

B13.K1/K2/D1 đã đóng; CN19/CN29 CRM/API DAT. CN26/CN28 còn phần checkout/activation tích hợp B14–B19 nên giữ CHO_XAC_MINH, không suy toàn bộ CRM đã nghiệm thu. CRM vẫn còn thu tiền/checkout, sửa thu, hoàn tiền, chốt/bàn giao và báo cáo B14–B19. [B14 được chuẩn bị biệt lập](B14-isolated-draft-preparation-20261203.md) trong thời gian hồi quy; chỉ sau cổng B13 này mới ghép source và chạy migration thử B14. Remote CI, pilot và native app chưa nghiệm thu.
