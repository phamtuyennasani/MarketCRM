# Tiến độ triển khai CRM trước, app sau

Căn cứ [plan kỹ thuật1.6](../PLAN_KY_THUAT_CRM_FLUTTER.md) và [plan nghiệp vụ1.9](../PLAN_CRM_FLUTTER.md). Cập nhật03/12/2026: **B01–B13 hoàn tất local, G-KHO DAT**. B13 đạt87/623, browser3/75, recoveryM08, hồi quy core954/12442/full954/12453 và các đối chiếu cuối. CRM còn phần tiền/công nợ B14–B19; G-CRM/G-APP chưa đạt.

## Điểm tiếp tục

- Checkpoint hiện tại: **B01–B13 CRM/backend/API hoàn tất local**. [B13](evidence/B13-payments-foundation-20261203.md) đã đóng.01–.08/K1/K2/D1 với87/623, browser3/75, recoveryM08 và core954/12442/full954/12453 đủIDs/0skip; native preflight và reconcile cuối đạt. **B14 mới là staging-only**, để tiếp tục sau checkpoint sao lưu/commit. Không bật tiền thực trướcB19.
- [Nghiệm thu B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): **73/73 phần CRM/API kho/thông báo áp dụng DAT**.149 mã nghiệp vụ và278checkbox giữ nguyên; chưa suy Flutter đã đạt từ backend.
- Hồi quy tại mốc B12 **881/10247 PASS**,0error/failure/skip,881unique IDs đúngdiscovery,12fixture hashes không đổi; [full72concurrency](evidence/B12-core-concurrency-20261203.md), Unit306/823, Pint/PHPStan0/build/OpenAPI141/141 đạt. [Affected174/1181 và fixture isolation](evidence/B12-committed-fixtures-20261203.md); lượt Core trước sửa fixture SUPERSEDED_STOPPED giữ riêng114case partial, không dùng như fullPASS. B13 đã chạy lại954ca mỗi profile và đạt.
- [Browser](evidence/B12-browser-20261203.md): full27/773 gốc +WEB08target1/110 đúng1440×900/1280×800/768×1024. [V1 hai điểm](evidence/B12-two-sites-20261203.md): native1/39 +collector/privacy/reconcile0, actualsynthetic IDs, manifest/ảnh; người kiểm tra Codex, chưa phải chữ ký pilot của quản lý.
- [Backup→restore→verify](evidence/B12-backup-restore-20261203.md) cùngUUIDf5a:7ảnh/6purpose,6chứng từ+ACL,crypto/CSV,238FK/137CHECK không lỗi,39valuationrows/3requests/3runs,worker/scheduler/outbox; verify cuối0mutation. [Đo190API GET](evidence/B12-api-performance-20261203.md) chỉ4authusageupdates, không đổi nghiệp vụ.759runtime files khớp archive, CLIfullsourcefingerprint không được nới.
- [B11](evidence/B11-costs-reports-20261202.md):113Reporting/CostReminders đã có PASS trong cùng fullCore881 hiện tại. Giữ lịch sử4run và99/100FKbug trước nativeON; sau [restart được người dùng cho phép](evidence/MYSQL96-native-fk-20261203.md), wrongpointer bị1452, schema7 và toàn bộ881 đạt. Data dev giữ hash qua restart; không fresh/seed dev.
- MySQL**9.6.0 FlyEnv3306/native FK ON**, PHP8.4.27, Node26.13.1/npm11. CIremote chưa chạy; localtechnical gate không là cam kếtRPO/RTO/pilot/SLA hoặc nghiệm thu push/native devices.
- Có câu hỏi tùy chọn đang chờ về sửa **giá bán của đơn đã chốt sau khi bật tiền**; không chặn M08. Core hiện chỉ hỗ trợpricecorrection ởSTOCK_ONLY. Phương án chưa cần giữ giá đơn đã giao; trả/hủy chỉ theo hàng thực tế. Không tự mở thêm luồng tài chính khi chưa chốt phạm vi.
- AppB20–B25 **CHUA_BAT_DAU**; chỉ sau **G-CRM tạiB19 DAT** mới tạo Flutter/CI mobile.
- [B14 được chuẩn bị biệt lập](evidence/B14-isolated-draft-preparation-20261203.md), lưu tách backend tại [drafts/b14](../drafts/b14/): tree staging76file, gồm34 bản sửa và42file mới, **chưa áp dụng vào source CRM/chưa migrate/chưa kiểm tích hợp**. Checkpoint43file và unit phép tính/context50/416, token71/226 là bằng chứng lịch sử của các lượt riêng, không phải chứng nhận toàn bộ tree hiện tại. Checklist143/278 sau khi đóng B13; B14 vẫn0/11 checkbox.
## Quy tắc trạng thái

Checklist chi tiết duy nhất ở PLAN_KY_THUAT_CRM_FLUTTER.md. Bảng này ghi trạng thái để tiếp tục qua nhiều phiên.

| Trường | Giá trị và điều kiện |
|---|---|
| Code | CHUA_LAM, DANG_LAM, DA_CODE. DA_CODE khi toàn bộ checkbox số của bước có implementation và kiểm tra phù hợp |
| Kiểm tra | CHUA_CHAY, DANG_CHAY, KHONG_DAT, CHO_XAC_MINH, DAT. DAT khi K1/K2/V1 nếu có đạt đúng phạm vi của đợt |
| Hoàn tất | CHUA_DAT hoặc DAT. Chỉ DAT khi code DA_CODE, kiểm tra DAT, D1 và điều kiện hoàn tất đầy đủ |
| Bằng chứng | File docs/evidence chứa source revision/working diff, môi trường, lệnh và kết quả thực chạy |

B01–B19 nghiệm thu phần CRM/API. Các cột Flutter chưa làm không cản trở G-KHO/G-CRM; lỗi API, sai ledger hoặc sai quyền phải được sửa trước khi chuyển bước phụ thuộc. B20–B25 chỉ bắt đầu sau G-CRM. Trong đợt app có thể tiếp tục việc độc lập khi thiếu signing/thiết bị, nhưng không đánh dấu kiểm tra thật là đã đạt.

## Checklist tại checkpoint 03/12/2026

Đã đánh dấu **143/278 hạng mục**, gồm cả code, kiểm tra và tài liệu; không phải143 tính năng đã nghiệm thu. Riêng CRM B01–B19 là **143/210**, còn67 mục; app có68 mục và chưa bắt đầu. B13 đã đóng.01–.08/K1/K2/D1. B11/B12 đã đóng theo [nghiệm thu G-KHO](evidence/B12-warehouse-acceptance-20261203.md). FullDusk27/773 được bổ sung targetWEB08 riêng1/110 xác minh1440×900/1280×800/768×1024, giữ artifact gốc. Checklist duy nhất ở plan kỹ thuật; G-KHO DAT local, G-CRM/G-APP còn mở.

| Phạm vi | Đã đánh dấu | Còn lại |
|---|---|---|
| B01–B02 | 22/22 | Hoàn tất local; kết quả remote CI chưa xác minh |
| B03–B08 | 68/68 | K2 đóng sau browser toàn bộ21/577 và kiểm tra chung đã đạt |
| B09 | 10/10 | Hoàn tất phạm vi điều chuyển cơ bản local; B10 còn trả nguồn/đối soát |
| B10 | 10/10 | Hoàn tất local trả nguồn/đối soát21/20kg, WAITING, confirmations, typed chain, UI/API/outbox và kiểm tra phù hợp |
| B11 | 11/11 | Hoàn tất local giá vốn/báo cáo/CSV/audit/nhắc giá; hồi quy đầy đủ đã đạt ở B12 |
| B12 | 11/11 | Hoàn tất local: fullCore881/10247,concurrency72/2191,browser/viewport/V1,restore và73CRM/API đạt |
| B13–B25 | 11/146 | B13 hoàn tất local; tiếp B14, Flutter chỉ làm sau G-CRM |

## Các cổng chuyển giai đoạn

| Cổng | Bước | Điều kiện | Trạng thái | Bằng chứng |
|---|---|---|---|---|
| G-KHO | B12 | 73 phần CRM/API của kho và thông báo áp dụng, luồng trình duyệt, đối chiếu/restore đạt | DAT | [Nghiệm thu local](evidence/B12-warehouse-acceptance-20261203.md) |
| G-CRM | B19 | 139 phần CRM/API áp dụng, đầy đủ kho/tiền/báo cáo, API bàn giao và restore đạt | CHUA_DAT | — |
| G-APP | B25 | Mọi phần áp dụng của 149 mã đạt, bản ký/thiết bị/push và tích hợp CRM–app đã thử | CHUA_DAT | — |

## Theo dõi 25 bước

| Bước | Đợt | Nội dung | Phụ thuộc | Code | Kiểm tra | Hoàn tất | Bằng chứng |
|---|---|---|---|---|---|---|---|
| B01 | CRM | Nền tảng Laravel, CRM, MySQL và CI backend | Tài liệu | DA_CODE | DAT (local) | DAT | [B01 lịch sử](evidence/B01-20261202.md); [bootstrap9.6](evidence/B09-mysql96-20261202.md)13/142; CI remote chưa chạy |
| B02 | CRM | Dựng nền xử lý lệnh và kiểm thử giao dịch | B01 | DA_CODE | DAT (local) | DAT | [B02](evidence/B02-20261202.md) |
| B03 | CRM | Đăng nhập, danh mục, quyền và nền thông báo | B01, B02 | DA_CODE | DAT (local) | DAT | [B03 nền8.4](evidence/B03-20261202.md); projection đã có; [browser9.6](evidence/B09-browser-windows-20261202.md) đóng K2 |
| B04 | CRM | Kỳ ca, sổ kho và tồn đầu từng điểm | B02, B03 identity/catalog | DA_CODE | DAT (local) | DAT | [B04 nền8.4](evidence/B04-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md) WEB03 mở/tồn/ledger; K2 đóng |
| B05 | CRM | Phiếu dự kiến, thực nhận và tạo lô | B04 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B05 nền8.4](evidence/B05-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md) lập/gửi/nhận96+4 và quyền đọc; K2 đóng |
| B06 | CRM | Preview và bán FIFO | B05 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B06 nền8.4](evidence/B06-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md) FIFO/stale/pending, [AC13 thực](evidence/B09-mysql96-20261202.md); K2 đóng |
| B07 | CRM | HOLD, hao hụt, kiểm kê và đóng ca kho | B06 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B07 nền8.4](evidence/B07-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md) HOLD/count/cancel/approve/close/pending; K2 đóng |
| B08 | CRM | Đảo đơn, trả hàng và sửa giá bán | B07 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B08 nền8.4](evidence/B08-20261202.md); [browser9.6](evidence/B09-browser-windows-20261202.md); AC60 dashboard đã kiểm ở [B11](evidence/B11-costs-reports-20261202.md), fullDusk27/773 đạt |
| B09 | CRM | Điều chuyển cơ bản và nhận từng đợt | B08 actions đã kiểm | DA_CODE | DAT (local) | DAT | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): core51/839, concurrency8/211 mỗi profile, full functional40/363, hồi quy10/94; [browser21/577](evidence/B09-browser-windows-20261202.md) đóng K2 |
| B10 | CRM | Trả nguồn và đối soát điều chuyển | B09 | DA_CODE | DAT (local) | DAT | [B10 đầy đủ](evidence/B10-compensation-20261202.md), [trả nguồn](evidence/B10-20261202.md);45functional qua các tập,concurrency7mỗi profile,regression82/801,browser8/220qua2lượt,DDLrecovery đạt |
| B11 | CRM | Giá vốn và báo cáo phần 1 | B10 | DA_CODE | DAT (local) | DAT | [Contract](costs-and-reports.md), [kết quả local](evidence/B11-costs-reports-20261202.md);113testcase có PASS qua nhiều lượt, fullDusk27/773 và mixed34/533 sau nativeON |
| B12 | CRM | Nghiệm thu CRM kho và phục hồi dữ liệu | B11 | DA_CODE | DAT (local) | DAT | [G-KHO73/73](evidence/B12-warehouse-acceptance-20261203.md),Core881/10247,Concurrency72/2191,browser/restore/đốichiếu đạt |
| B13 | CRM | Schema tiền, chuyển nợ đầu và nền quỹ | B12 / G-KHO | DA_CODE | DAT (local) | DAT | [87/623, browser3/75, recovery và hai lượt954](evidence/B13-payments-foundation-20261203.md) |
| B14 | CRM | Thu nợ và bán kèm thu | B13 | DANG_LAM | CHUA_CHAY | CHUA_DAT | **STAGING_ONLY**: [archive](../drafts/b14/), [chuẩn bị biệt lập](evidence/B14-isolated-draft-preparation-20261203.md); chưa ghép source/chưa migrate, kiểm tích hợp khi tiếp tục |
| B15 | CRM | Sửa phiếu thu và sửa nhầm khách | B14 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B16 | CRM | Duyệt hàng trả và chi hoàn | B15 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B17 | CRM | Chốt quỹ, bàn giao và ca tiếp theo | B16 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B18 | CRM | Báo cáo tiền, nợ và phiên bản sau sửa | B17 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B19 | CRM | Nghiệm thu toàn bộ CRM và chốt API cho app | B18 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B20 | APP | Khởi tạo Flutter sau nghiệm thu CRM | B19 / G-CRM | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B21 | APP | Ứng dụng Flutter cho kho, bán hàng và báo cáo | B20 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B22 | APP | Ứng dụng Flutter cho tiền, công nợ và bàn giao | B21 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B23 | APP | Offline, phục hồi và hoàn thiện giao diện điện thoại/iPad | B22 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B24 | APP | Hộp thư app và push FCM/APNs | B23 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |
| B25 | APP | Nghiệm thu CRM–app, bản ký và pilot thiết bị | B24 | CHUA_LAM | CHUA_CHAY | CHUA_DAT | — |

## Việc đang bị chặn

G-KHO đã đạt; không có đầu vào nghiệp vụ đang thiếu cho M08/B13. Câu hỏi tùy chọn về sửa giá bán sau chốt thuộc phần mở rộng về sau, không chặn nền tài khoản/nợ đầu/quỹ. CIremote và pilot thật chưa chạy.

| Checkbox | Đợt | Vấn đề đã xác minh | Đầu vào cần có | Việc có thể tiếp tục | Cập nhật |
|---|---|---|---|---|---|

## Nhật ký phiên và đổi mã

Ngày03/12/2026, chốt G-KHO (kết quả cuối): fullCore881/10247 exit0,0error/failure/skip,881IDs đúngdiscovery/source12file không đổi; Concurrency72/2191,Unit306/823,browser27/773+viewport1/110,V1native1/39+collector,restoref5a BR01–13 vàfinalreadonlychecks đạt. B12.01–.07/K1/K2/D1/V1 hoàn tất,132/278,CRM132/210;73/73phầnCRM/API coreDAT,G-KHODATlocal. TiếpB13.01; G-CRM/G-APP chưa đạt.

Checkpoint lịch sử03/12/2026, trước khi chốt toàn bộB12: theo phép người dùng, thêm `innodb_native_foreign_keys=ON` và restart gracefully MySQL9.6.0 FlyEnv3306 sau backup; đối chiếu88bảng/251dòng/22migrations dev trước-sau không đổi. Cả raw/ORM sai pointer bị1452; mixed34/533 đạt. Đóng B11 theo113testcase có lượt PASS và kiểm tra chung. B12 full Dusk27/773 đạt, Unit306/823, OpenAPI141/141, Pint/PHPStan/build đạt. Backup/restore/verify f5a đã phục hồi7ảnh, quyền6chứng từ, crypto, CSV, kho/snapshot,20events,39valuationrows/3requests/3runs và2worker+2scheduler; verify88bảng không mutation. Benchmark190GET chỉ đổi4metadata xác thực. Đóng B12.02/.05/.06; checklist124/278, CRM124/210. Core881 còn chạy, Concurrency72/2191 đã đạt; G-KHO vẫn CHUA_DAT. Giữ mọi attempt lỗi và artifact riêng; CI remote/app chưa chạy.

Ngày02/12/2026, chốt browser local: Headless Shell + ChromeDriver153.0.8010.52/MySQL9.6.0 đạt toàn bộ crm-core21/21,577assertions; target8/197 trước đó đạt. Đóng B03.K2–B09.K2, checklist100/278, B01–B09 DAT trong phạm vi local. Giữ kết quả Chrome158/153 thường thất bại riêng, bỏ CDP focus thử nghiệm, dùng WebDriver input/click/confirm thật. CI đổi sang binary Headless Shell153 khớp driver và MySQL9.6.0, mới kiểm cú pháp/cấu hình local, remote chưa xác minh. Source backend phần B09 không phát hiện lỗi production; hồi quy Inventory/StockCounts10/94 và toàn bộ static/build đã đạt. B10.01 là việc tiếp theo; G-KHO/G-CRM/G-APP vẫn CHUA_DAT. [Browser và ảnh](evidence/B09-browser-windows-20261202.md), [backend9.6](evidence/B09-mysql96-20261202.md).

Ngày02/12/2026, phiên Windows/FlyEnv: Đối chiếu prompt/checklist/source, chuyển MySQL sang9.6.0 theo người dùng và khôi phục SQL vào database trống rồi nâng M07, giữ nguyên snapshot và dữ liệu cũ. Đánh thêm B09.07/K1, tổng93/278. CoreTransfers51/839, concurrencycore8/211, fullfunctional40/363, concurrencyfull8/211 PASS. Full không lặp11schema/down đã chạycore. Unit132/362, PHPStan0, Pint/build/OpenAPIstructural121/121 đạt. Browser158 có các lượt module PASS nhưng fullsuite còn lỗi native input; thử runtime CfT riêng, K2/các cổng giữ mở. Chi tiết ở [MySQL9.6](evidence/B09-mysql96-20261202.md), [browser](evidence/B09-browser-windows-20261202.md), [restore](evidence/RESTORE-FlyEnv-20261202.md). Không bắt đầu Flutter.

Ngày02/12/2026: Chốt checkpoint source CRM và cập nhật checklist91/278 theo yêu cầu commit/push. B09.01–.06/D1 đã đánh dấu; .07/K1/K2 giữ mở. Schema11/476 mỗi profile, engine/countfull10/104 và smoke thật20→12+8 PASS1/26. API/UI/notifications25ca lượt đầu23PASS/247assertions, hai lỗi test đã sửa và có targeted UI1/15 + rollback1/6 PASS; không gọi đây là một lượt25 sạch. Toàn backend PHPStan0/Pint, Unit132/362, Composer validate, build và OpenAPI0.9 exact121/121/formal đạt. Chưa chạy full API/UI, B09 concurrency/Dusk/hồi quy; M07 chưa migrate dev. Chi tiết tại [B09](evidence/B09-20261202.md) và [API/UI](evidence/B09-api-ui-20261202.md). B09 và các cổng vẫn CHUA_DAT; không bắt đầu Flutter.

Ngày02/12/2026: B08.01–.07/K1/D1 đã code/kiểm, [snapshot693file](evidence/B08-source-20261202.sha256) trước B09 (SHA256 `1e8a975c3671da92ecf5cdf753dd6f20f447ceb2626c7a2a9d3d55fd5ea76f12`). Commands22/438, schema10/313, API/UI21/228, concurrency9/326 và nguồn guard-final7/47 mỗi profile, Unit35/64, ảnh/nguồn18/117 mỗi profile; fullB08+shared76/1011. Global app PHPStan0/Pint/build và OpenAPI0.8 exact106/106/formal validator đạt. Browser2/3/55 một lượt: DESTROY pending/retry và PRICE0 đạt; native mở mixed Return không tới DOM, K2 còn mở. AC40/46/53 CRM/API DAT; AC43/45 chờ WEB06 mixed, AC60 chờ dashboard B11/browser. M05 bổ sung đã migrate dev, đối soát0lệch; không seed giao dịch. B09 đang chốt M07/TRANSIT/nhận nhiều đợt và quan sát thừa tách ngoài sổ; chưa có Flutter.

Ngày02/12/2026: B07.01–.08/K1/D1 đã có implementation và [snapshot626file](evidence/B07-source-20261202.sha256) trước B08. Nền Unit/Core551/4423, fullAPI/UI/history23/323, targetedcore4/63 và fullstaleBegin1/14, core/fullconcurrency34/970 mỗi profile đạt. Schema9/522 và ảnh/thông báo69/530 mỗi profile, fullaction/schema/concurrency41/1052; PHPStan0/Pint/build và OpenAPI0.7.0 95/95routes đạt. Browser B07 riêng2/171 một lượt, sáu ảnh desktop/tablet; K2 chung B03–B07 vẫn mở. M06 migrate local, đối soát dev0lệch. B08 tiếp theo đảo/trả/sửa giá theo blueprint, giữ Sale gốc và biên bản cũ; chưa có Flutter.

Ngày02/12/2026: B06.01–.09/K1/D1 đã code/kiểm và chốt [manifest525file](evidence/B06-source-20261202.sha256) trước B07. Toàn Unit/Core527/4337, full concurrency28/748 đạt; fresh full84 chỉ lỗi test AC19 thiếu import, đã sửa và chạy lại PostSale14/92 PASS. Notifications32/237 và cả ba unknownsite API regression đạt ở process mới; PHPStan toàn backend0/Pint/build đạt. Browser WEB04/05 riêng3/84 đạt, common13 cuối9/13/180 vẫn có native input gián đoạn; đã dừng thử runtime ngẫu nhiên và giữ K2 mở. OpenAPI0.6.0 có73operations/57paths/148schemas. M05 đã migrate local, không seed đơn dev. B07 bắt đầu M06/HOLD/hao hụt/kiểm kê/chốt kho; source_manifest do server chụp tại Begin, không dùng UUIDhighwater hoặc cutoff timestamp để truy ngược một lần đếm đã hủy. G-KHO/G-CRM chưa đạt, chưa có Flutter.

Ngày02/12/2026: B05.01–.07 đã code M04, phiếu dự kiến/API/CRM, nhận nhiều đợt, một lô/sản phẩm/lần nhận, ảnh private, nguồn ledger và outbox thực. Full action/API + hồi quy kho108/986; full concurrency22/525; core UI/ảnh37/326; full UI/ảnh/nhận52/461 đạt. Browser B05 riêng2/45 đã chạy native nhận96+4 và đọc theo quyền trên desktop/tablet. Suite chung10ca lượt sau có8pass/119assertions, lỗi OPENING input và mở form dự kiến; đang sửa readiness/Chrome input harness, chưa tick K2. OpenAPI0.5.0 có69 operations/54paths/131schemas, formal validation và đối chiếu route đạt. M04 đã migrate local, không seed nhận hàng vào dữ liệu dev. Prompt giao việc xác định root từ repository, không hardcode đường dẫn máy hoặc tên AI. B06 bắt đầu phần độc lập trên action kho/nhận đã kiểm; vẫn CRM trước, chưa tạo Flutter.

Ngày02/12/2026: B04 đã có kỳ/ca, draft/post tồn đầu, lô dùng chung, giá null/FIFO ước tính, READY nguyên tử, query tồn/lịch sử/snapshot, API/CRM và đối soát READ ONLY. Unit/Core337/2531, full Inventory+Shifts112/1069, concurrency17/291 mỗi profile, WEB03 riêng2/42 đạt. Demo seed qua action đã chạy local, bốn điểm READY, đối soát khớp; chạy lại giữ nguyên. Đã sửa quyền xóa giá/hẹn giá, kiểm danh mục active lúc post và labels/scope dữ liệu lô. B03.03 đã tick; B03.K2/B04.K2 giữ mở vì suite browser chung có lỗi native input trước submit (7/8/111). B05 mới chuẩn bị thuật toán hạn giá8/17, chưa tick checkbox B05. G-KHO/G-CRM/G-APP chưa đạt.

Ngày 02/12/2026: B03 đã có auth web/API gắn thiết bị, CRUD/quyền/ảnh private, seed 4 điểm/9 tài khoản cùng danh mục DEMO, inbox/preferences/outbox và gateway fake. Unit/Core225/1336, concurrency8/95 đạt; targeted header-key3/140 và hồi quy full B03 modules111/821 + concurrency8/95 đạt. Browser từng đạt5/53; suite mở rộng6ca lượt cuối5/6 đạt/72assertions, residual thao tác native checkbox trước submit; mở lại B03.K2, chưa kết luận ổn định từ lượt6/76 trước đó. Giữ B03.03 chưa tick cho projection toàn chợ B04; AC29/30 và NT còn chờ tích hợp nguồn thật. B04 đang triển khai, G-KHO/G-CRM/G-APP vẫn CHUA_DAT.

Ngày 02/12/2026: B01/B02 đã triển khai và kiểm tra local. Unit/Core117 tests/637 assertions, concurrency5/61 và browser1/5 đạt; hồi quy Core/full75/562, concurrency/full5/61 đạt. B03.01 là bước tiếp theo. Xem bằng chứng để phân biệt nền Laravel với nghiệm thu nghiệp vụ.

Bản kỹ thuật 1.4 đổi lịch từ 20 bước xen kẽ thành 25 bước tuần tự khi chưa có checkbox nào được hoàn thành. Các mã hiện tại là căn cứ thực hiện; không dùng B12/B20 của bản cũ để chọn việc.

Bản kỹ thuật 1.5/nghiệp vụ 1.8 bổ sung đặc tả Laravel: bootstrap, cấu trúc code, màn hình theo module và 12 luồng browser. Giữ nguyên 25 bước/278 checkbox và 149 mã nghiệm thu. Trạng thái code/kiểm tra hiện tại lấy ở bảng trên và bằng chứng từng bước. Dusk WEB01–WEB08 thuộc G-KHO, WEB01–WEB12 thuộc G-CRM.

Mỗi phiên ghi ngày giờ, checkbox đã xử lý, file thay đổi, test/bằng chứng, trạng thái cổng và checkbox tiếp theo. Nếu sửa backend khi tích hợp app, ghi cả kết quả hồi quy CRM.

## Mẫu bằng chứng

Tạo docs/evidence/Bxx-YYYYMMDD-HHMM.md khi thực hiện, ghi dữ liệu thực tế.

- Bước, đợt và các checkbox xử lý.
- Branch/commit hoặc mô tả/hash working diff.
- Phiên bản môi trường và database test; trình duyệt ở đợt CRM, model/OS/build ở đợt app.
- File source/test thay đổi.
- Lệnh, thư mục chạy, số test, kết quả/mã thoát và log cần giữ.
- Mã nghiệm thu, phần CRM/API hay Flutter, gateway fake hay thật.
- Đối chiếu ledger/balance, quyền và retry khi liên quan.
- Kiểm tra chưa chạy, nguyên nhân/đầu vào còn thiếu.
- Trạng thái cổng và mã việc tiếp theo.

Không đưa credential/token hoặc dữ liệu khách thật vào log bàn giao.
