# B15 — sửa phiếu thu: nghiệm thu local

Ngày03/12/2026; source nền `fb1b46e` cùng working diff B14 đã chốt [checkpoint1138file](B14-source-20261203.sha256). **DAT_LOCAL**. B15 đóng.01–.08/K1/K2/D1, tổng165/278, CRM165/210. [Checkpoint B15](B15-source-20261203.sha256)1242file có SHA256 `bf6ed001e38549f458e6995d171b82954953cdcc316f733e79315989af1111ef`. Tiếp B16.01; G-CRM và Flutter còn chờ.

## Đã tích hợp và kiểm

- Calculator thuần5class tại `backend/app/Modules/Payments/Corrections/Math/`, literalfixture37vectors và Unit77test. Không gọi Laravel application/database trong phép tính; giữ bản chuẩn bị biệt lập cùng manifest không sửa, chỉ chuyển namespace khi ghép.
- Lượt integrated cuối **77/848 PASS**,0failure/error/skip; JUnit `backend/storage/logs/b14-b15-math-integrated-junit.xml`. Bootstrap isolation được chạy trong process riêng để không phụ thuộc Application còn lại từ test khác. PHPStan scoped0lỗi (`b15-math-phpstan.json`), Pint đạt. Chưa dùng kết quả calculator thay cho chứng minh SQL/writer.
- Phép tính bao gồm CN31/CN32, đổi một phần danh tính, standalone/checkout amount, zero-context, overflow/intermediate rộng, quỹ chỉ tăng version khi delta khác0 và không tăng event sequence.

| Phạm vi tích hợp | Kết quả | Artifact / giới hạn |
|---|---|---|
| Math + graph/token + staged/result proof | PASS170/1019 | `backend/storage/logs/b15-domain-staged-junit.xml`; gồm77math+80domain/DTO/token/graph+13staged; không thay kiểm SQL |
| Schema/model native FK | PASS19/217 mới | `b14-b15-schema-final-junit.xml` có31/290 gồm19B15+12nền; clean/upgrade và quét FK/CHECK0vi phạm |
| Hồi quy schema B14/M08 | PASS trong batch38/358 | `b14-b15-schema-upgrade-junit.xml`; empty-down đúng thứ tự B15→M09; migration M08/M09 bất biến |
| Workflow tạo/duyệt/từ chối/replay | PASS5/80 | `b14-b15-workflow-initial-junit.xml`; CN31/CN32, nguồn và quỹ không ghi trùng |
| Closed/new shift, stale, checkout, retail | PASS6/64 sau sửa | `b14-b15-decisions-retail-fix-junit.xml`; giữ lỗi đầu5/6 riêng, không tính như lượt sạch |
| Atomicity sau SQL thật | PASS22/489 | `b14-b15-atomicity-junit.xml`; root/anchor/header/effect/entry/account/cash/refund/marker/tip/audit/outbox/result rollback hash mọi bảng; retry/replay đúng một bộ |
| Privileged persisted tamper + reconcile | PASS11/187 | `b14-b15-integrity-final-junit.xml`; 7loại tamper còn hợpDDL bị phát hiện, H copy và zero→positive; không claim exploit HTTP |
| Hai process thật, sau siết full result DTO | PASS13/550 | [Source/locks](B15-source-chain-and-reconciliation-20261203.md); PID/PDO riêng, Site-FK contention, actual1213 và whole-TX retry; không claim đã quan sát1205 |
| Review độc lập: ACL/privacy/historical claim | PASS8/176 | `b14-b15-review-regression-final-junit.xml`; giữ repro lỗi riêng và xác minh cả CREATE/APPROVE/REJECT |
| API/query/Livewire và account attribution | PASS35/1554 | [API/CRM](B15-api-ui-20261203.md); gồm22B15+13query/UIB14, original/effective, MULTIPLE và phần đúng khách |
| UI sau visual review nhãn hai tài khoản | PASS5/89 | `b14-b15-effect-label-ui-junit.xml`; tên/mã đúng từng chân tăng/giảm, thu hồi customers.view ẩn tên và UUID |
| CN59 gốc/đã duyệt/đang chờ sau thu nợ | PASS1/30 | `b14-b15-cn59-acceptance-final-junit.xml`; chỉ sửa key của fixture sau lượt đầuERROR, không sửa ứng dụng |
| Native browser và khung desktop/tablet | PASS5/131 +targets2/61 | [API/browser](B15-api-ui-20261203.md); labels cuối kiểm từng effect-row CN31/partial; các lượt focus lỗi giữ riêng, không claim helper ổn định |
| Thông báo | PASS15/155 | [Bằng chứng](B15-notifications-20261203.md); actor/op/claim/site/current ACL, dedup, lịch sử và rollback |
| Phục hồi migration thực | PASS | [Bằng chứng](B15-ddl-recovery-20261203.md);102→109bảng,356FK/175CHECK, restore canonical byte-identical,0violation/mutation |

Toàn backend PHPStan0lỗi (`b15-final-isolated-phpstan.json`), Pint đạt (`b15-visual-final-pint.json`), build Vite đạt (`b15-visual-final-build.log`). Lượt static đầu diễn ra giữa lúc viết helper UI còn `method.notFound`; sau khi helper hoàn chỉnh chạy lại đạt. Pint đầu chỉ còn formatting của CorrectionRejectionData; đã format, không đổi logic. Một lượt PHPStan tổng gặp hỏng result cache khi chạy song song với private config; giữ artifact lỗi, chạy lại bằng tmpDir riêng đạt, không suppress/baseline. [OpenAPI0.15](B15-openapi-validation-20261203.md) đạt formal3.1 và exact core141/full166operations. Nhãn view và customer labels có kiểm tra lại riêng bằng native/UI sau thay đổi.

Hồi quy rộng thực chạy hai lượt sạch,0failure/error/skip: **core1552/14935**, **full1870/20888**, lần lượt543,309s và996,613s. [Inventory cuối](B15-regression-inventory-20261203.json) đối chiếu discovery: core1552/1552, full1871/1871uniqueIDs,0missing/lỗi còn lại. Full cuối có thêm CN59 mới1/30 và UI5/89 mạnh hơn sau visual review; tổng20945assertions tính theo ID cuối. Không gọi union1871 là một lượt full duy nhất. Các batch riêng ở bảng có phần test chồng nhau, không cộng tổng.

Decisions phát hiện bug thật ở retail: vòng lặp DEBT_COLLECTION lượng0 đọc account null trước khi lọc phần0. Đã bỏ phần0 trước đọc account và guard không có nợ retail, rồi chạy lại toàn6case đạt. Test anonymous excess xác nhận obligation có người nhận, chưa chi, không tạo account/entry; snapshot và nguồn gốc bất biến. Test nguồn CLOSED dùng readiness fixture có ghi rõ giới hạn; B17 vẫn phải chạy workflow kiểm đếm/đóng quỹ thật, B18 vẫn phải kiểm báo cáo kỳ gốc/ca xử lý.

Review độc lập tái hiện hai vấn đề khác: preview của khách lẻ có hồ sơ còn lộ customer/account/CUSTOMER-beneficiary IDs khi người đọc không có customers.view; source proof chỉ đối chiếu document_id của result claim nên không phát hiện status lịch sử bị SQL đặc quyền làm sai. Đã dùng presenter allowlist có current ACL và DTO result lịch sử dùng chung giữa writer/replay/proof, reject trường thừa. Tái hiện lỗi cũ giữ nguyên; privacy2/113 và bộ review8/176 sau sửa đạt. Đây là hardening dữ liệu đã lưu, không ghi là exploit HTTP. Visual review còn sửa nhãn delta0 bị mô tả thành CLOSED và bổ sung tên/code của đúng khách bên cạnh mỗi chân nợ; UI5/89 và native2/61 kiểm từng chân tăng/giảm đạt sau sửa.

## Quyết định đóng và điểm tiếp tục

API/query/Livewire/OpenAPI, hai process, review, hồi quy và native có bằng chứng phù hợp để đóng11checkbox B15 local. [Map nghiệm thu](B15-acceptance-map-20261203.md) đối chiếu CN24/CN31–CN33 và phần CN59 bổ sung. EffectiveReceiptState/chain proof/token, context khóa Site→ca/quỹ→khách/tài khoản theo ID→receipt/root, workflow và bốn reconcilers đã có code/test riêng; không dùng projection tự chứng minh chính nó. Typed financial file upload chưa có: evidence_refs khác[] bị422, căn cứ ghi rõ trong lý do, không nhận UUID như chứng cứ đã đính kèm.

Browser harness vẫn có lỗi focus SELECT gián đoạn trước preview ở các lượt chụp bổ sung, dù5ca và2target có PASS bằng input thật; không tuyên bố WebDriver clear/pointer/globalkeys đã sửa dứt điểm. Giữ15attempts, ảnh và diagnostic ở [manifest](assets/B15-api-ui-manifest.json), SHA256 `39142535c606fe73506f2047b9518cf9a1443a360d1b079f4e259816b6739a38`. Đây là giới hạn automation local có ghi rõ, không phải lỗi source/ledger đang bị bỏ qua; native fixtures đã thực hiện các luồng và xác minh kết quả. Không mở native app hoặc suy đã thử iPad thật.

Từ lúc bắt đầu broad đến checkpoint có thay đổi UI labels/label-map, UiTest/browser assertions/helper, thêm CN59 test và format DTO rejection; các phần hành vi đổi có targeted UI/native riêng. Manifest1242file dùng git NUL-delimited để tính cả5view settings tên Unicode; snapshot plain-path đầu broad bỏ sót5tên này nhưng chúng không thay đổi. Kiểm archive76file và24migration checkpoint B14:0byte mismatch. Recovery dùng checkpoint schema trước sửa PHPDoc/format của B15migration; DDL không đổi, giữ đúng hash lịch sử trong biên bản recovery.

Tiếp B16.01 và hợp đồng trả/hoàn theo24.12. Phải bổ sung typed RETURN resolutions, nghĩa vụ/progression, intent dành tiền, payout/cash source, guard sửa nguồn sau giảm nợ/chi/dành tiền và chạy lại B15; không dùng chứng cứ calculator nháp để tick B16. Chốt quỹ/bàn giao B17, báo cáo B18 và G-CRM B19 còn chưa đạt.

Chỉ schema/user sandbox MySQL9.6.0/native FK ON riêng được phép reset cho kiểm thử; database dev không migrate/reset/seed. Tiền thực tiếp tục mặc định tắt đến B19. Không mở generic adjustment, không sửa event/snapshot/receipt gốc, không gọi một khoản hoàn là đã chi.
