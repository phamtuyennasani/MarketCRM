# B11 — Giá nhập theo lô, báo cáo và nhắc giá

Ngày03/12/2026. Working tree trên `main`, HEAD gốc `1baba35`, gồm thay đổi chưa commit. **B11 hoàn tất local** theo các kết quả và giới hạn bên dưới; CI remote chưa được chạy. [G-KHO đã DAT local tạiB12](B12-warehouse-acceptance-20261203.md); G-CRM/G-APP cònCHUA_DAT.

## Checkpoint mới nhất — 03/12/2026

Đóng B11.K1/K2/D1. Đối chiếu discovery hiện tại với các JUnit cho thấy **113/113 testcase Reporting + CostReminders có lượt PASS**, không thiếu mã nào, qua baseline100, tập65 có61 đạt, lượt sạch7 và AC66 riêng1/23. Đây là hợp các kết quả theo testcase, **không phải một lượt113 sạch**; các trường hợp bị ảnh hưởng sửa cuối đã có lượt chạy lại. Các đoạn sau checkpoint giữ lịch sử, không thay thế trạng thái hiện tại.

Lượt Inventory/Purchasing100 đã kết thúc99/100 với một lỗi thật của MySQL9.6 SQL-layer FK: chấp nhận pointer giá thuộc lô khác. Sau cấu hình/restart được người dùng cho phép, `innodb_native_foreign_keys=ON` và FK checks1; cả ORM/raw update sai bị1452, rollback sạch. Lượt native `b12-native-mixed34-20261203.xml` **PASS34/533**,203,823s testcase, gồm toàn bộ7 Inventory Schema,15 ReceiveGoods,9 OpeningPosting,1 valuation down/up và2 reset tests. Giữ nguyên kết quả99/100, không đổi thành PASS100. [Bằng chứng cấu hình và dữ liệu](MYSQL96-native-fk-20261203.md).

Kiểm tra cuối bổ sung: **Unit306/823** (`b12-unit-final-306-junit.xml`), full Dusk **27/773** (`dusk-b12-nativefk-core-final-20261203.xml`, có WEB08 hiện tại), Pint toàn backend và các file thêm sau đó PASS, PHPStan toàn app0, build2,21s. OpenAPI0.11.0 formal/exact routes141/141 PASS. [Browser và thời gian](B12-browser-20261203.md), [backup/restore hoàn chỉnh](B12-backup-restore-20261203.md), [đo API](B12-api-performance-20261203.md).

[FullCore881/10247 terminalPASS](B12-warehouse-acceptance-20261203.md) chứa đủ113Reporting/CostReminders PASS trong cùng lượt sạch;881ID khớpdiscovery/source12fixtures không đổi. [CoreConcurrency72/2191](B12-core-concurrency-20261203.md) cũng đạt, G-KHO đãDATlocal. Lịch sử4run/99of100 giữ nguyên; không dùng discovery/progress thayterminal. Tiếp theoB13.

| Lượt | Kết quả thực chạy |
|---|---|
| Module baseline | `b11-complete-module-final.xml`: PASS100/614,1722,423s; discovery trước các ca bổ sung |
| Chịu ảnh hưởng sửa cuối | `b11-affected65-final.xml`:61/65 đạt,459 assertions,4 errors/0 failures. Audit3 lỗi trong migrate:fresh (1146/1050, chưa vào body); một UI test gọi tiếp Livewire sau403 nên không còn snapshot. Không coi lượt này là PASS65 |
| Chạy lại độc lập | `b11-final-isolated-audit-ui.xml`: PASS7/43,473,707s, gồm cả3 Audit và4 ReportUiFilters, có assertion bổ sung dashboard. DB/account riêng `marketcrm_b11_final_20261203`, không dùng lại sandbox đang chạy. Như vậy65 ca duy nhất đều có lượt đạt qua các tập, không phải một lượt65 sạch |
| Browser hiện tại | `b11-browser-ui-filters-context-final.xml`: PASS1/43,496,345s testcase/496,837s wall. Native empty-site→inbox đúng site có lô→banner context→đổi đúng điểm→nhập giá lô hết hàng/history→lotB HOLD3/SELLABLE27→sales/CSV/audit/revoke; desktop/tablet không page overflow |
| Unit hiện tại | `b12-unit-final-306-junit.xml`: PASS306/823,18,745s wall; JUnit SHA256 `c5d4903be91a44c5ebd31f7c613c13d64719c69ef0d614417af6c18e78034d21` |
| Static/build | Pint whole backend PASS; PHPStan whole app0; build sau sửa Blade2,62s;7 template Blade compile/PHP syntax PASS. OpenAPI formal và exact route141/141 PASS, SHA mới nhất ở phần dưới |
| Hồi quy kho/nhập | Lượt100:99PASS/1failure FK thật; sau nativeON, lượt mixed34/533 PASS có đủ7 Schema từng bao gồm ca lỗi. Hai timeout trước giữ nguyên, không tính PASS |

Lượt browser mở rộng đầu gặp Blade500 vì `@endif` liền sau chữ không được compile. Sửa tối thiểu thành directive riêng dòng, giữ chart/width/labels hiện có. Lượt kế tiếp lỗi readiness khi assert banner biến mất trước khi điều hướng đổi điểm hoàn tất; sửa test đợi đúng DOM. Hai lượt FAIL được giữ tại `b11-browser-ui-filters-final.xml` (0assertions/1error) và `b11-browser-ui-filters-syntax-fixed.xml` (12assertions/1failure), không tính là bằng chứng đạt.

Đã xem ảnh hiện tại [lọc lô HOLD desktop](assets/B11-stock-lot-hold-desktop-final-20261203-mysql96-shell153.png) và [thu hồi quyền giá tablet](assets/B11-sales-report-revoked-tablet-final-20261203-mysql96-shell153.png): nội dung rõ, không tràn ngang, chỉ tiêu giá bị ẩn khi mất quyền. Có9 ảnh hậu tố `final-20261203-mysql96-shell153.png`, giữ6 ảnh lịch sử trước đó. Số3/27 được assert trực tiếp trên DOM, nằm dưới nếp màn hình của hai ảnh lọc kho.

## Môi trường và phạm vi

PHP8.4.27 portable, Laravel13.45, MySQL9.6.0 FlyEnv3306, Node26.13.1/npm11.20.0. Kết nối ghi READ COMMITTED; report riêng REPEATABLE READ, `WITH CONSISTENT SNAPSHOT, READ ONLY`. PHPUnit dùng database/tài khoản riêng; browser dùng `marketcrm_browser_test`; concurrency dùng `marketcrm_cc_test`; phục hồi dùng `marketcrm_migration_recovery_test`. Không fresh/seed giao dịch vào dev.

Implementation và giới hạn được mô tả trong [hợp đồng B11](../costs-and-reports.md). Có PostLotCostVersion, cost selector, durable request/lease/run/row, recovery, sáu loại báo cáo ledger, CSV nguyên tử trong DB, lô chờ giá/bulk/history trên CRM/API và nhắc giá theo ngày UTC+7. App/SDK native và phần tiền/công nợ chưa triển khai.

## Kết quả đã quan sát

| Nhóm | Kết quả | Bằng chứng thực chạy |
|---|---|---|
| Schema giá và down/up | PASS10/72 | `b11-core-valuation-schema-first-junit.xml`; composite FK đúng lô/phiên/đơn giá, exact amount, pointer, lease/status, không rollback dữ liệu đã có |
| Core command/job | 19 ca duy nhất đã đạt qua các lượt; full profile PASS19/142 | `b11-core-cost-jobs-first-junit.xml` có16/17 đạt; replay1/3 và CLI retry2/31 đạt sau sửa assertion JSON; `b11-full-cost-jobs-junit.xml` là lượt sạch19/142 |
| Concurrency giá/job | PASS4/69,98,793s | `b11-core-valuation-concurrency-first-junit.xml`; hai tiến trình/PDO/MySQL thật, quan sát tranh khóa: hai người nhập, duplicate job, v1 kết thúc sau v2, worker hết lease bị fencing |
| Schema export | PASS16/35,109,313s | `b11-export-schema.xml`; JSON shape, metadata/size, FK creator/site, private path/MIME, down từ chối có artifact, empty down/up |
| Nhắc giá | PASS19/109 | Ba class CostReminders trong `b11-reminders-exports.xml`: Dispatch9/41, Reminder6/41, Scheduler4/27; UTC+7 boundary, soldout,0≠null, dedupe, quyền hiện tại, giá vừa nhập, rollback outbox và ngày cũ hết hạn |
| Báo cáo/CRM/export | PASS25/145,394,688s | `b11-report-ui-export-final.xml`: query10, API/Livewire6, CSV9. Giá v1/v2 và missing, tồn quá khứ, bán qua nửa đêm, distinct FIFO, precision, READ ONLY snapshot trước SELECT đầu, scope, lost response/replay, file cache phục hồi và thu hồi quyền |
| Golden100kg | PASS1/26,62,932s | `b11-golden-flow.xml`; nhập tồn100, bán30/trả2/hao3 → bán ròng28/tồn69; HOLD10, chuyển20/nhận19/trả nguồn1; COGS280.000, hao30.000, tồn690.000, lãi gộp86.000. Nhận trả nguồn không cộng trùng |
| Browser WEB08 | PASS1/20,315,844s | `b11-browser-final.xml`, Headless Shell153.0.8010.52 + ChromeDriver tương ứng; thao tác native đăng nhập/nhập giá/review/chốt/history/report/chuẩn bị CSV/xác nhận; desktop1280×900/tablet768×1024; thu hồi giá ẩn vốn/lãi |
| Unit | PASS132/362 | `b11-unit.xml` |
| Vite | PASS | Node26 build,1,51s;5 template Blade compile/PHP syntax đã đạt |

Các file JUnit ở `backend/storage/logs/` là đầu ra local, không nằm trong Git. Các lượt có lỗi được giữ nguyên để không thay lịch sử bằng lượt sạch.

Kiểm bổ sung đã quan sát:4/6 ca trong `b11-report-boundaries.xml` đạt (sửa/đảo/trả hỏng, bốn điểm/cùng kỳ, cost_as_of trên Livewire). Hai ca compensation dùng nhầm actor với token preview của actor khác nên bị chặn đúng; sửa fixture dùng endpoint actor, lượt `b11-compensation-report-final.xml` đạt2/26. Nhật ký thao tác và danh sách chờ giá mở rộng có `b11-audit-cost-ui-final.xml` PASS11/69, gồm3 audit +8 API/Livewire giá, không gộp trùng6 ca UI trước.

Browser có lượt mở rộng `b11-browser-inbox-final.xml` PASS1/22,118,275s: producer nhắc giá thật và inbox mở danh sách đúng site trước khi nhập giá. Lượt cuối bổ sung nhật ký và lượng hàng đang chạy, cùng hồi quy Inventory/Purchasing sau nâng ReadSnapshot/initial-cost hooks. Chỉ cập nhật DAT khi các handle có kết quả terminal phù hợp.

PHPStan whole app0 và Pint whole backend đã đạt. OpenAPI0.11.0 formal validator và exact route coverage141/141 đã đạt;119 paths/343 schemas/3449 references, SHA256 mới nhất `2bc7ca62047f218a5cc7cf4363c7c6cbabb7193ff540f67ca33931e3c2a4d508`. Contract đã bổ sung trường `charts` của dashboard hiện có, gồm tổng VND chính xác trước phân trang và dạng map rỗng; quyền/đường dẫn source vẫn theo snapshot. Build trước đây2,43s; build bổ sung trước browser mới3,63s.6 template Blade/PHP syntax đã đạt.

Module100 ca đã **PASS100/614**,1722,423s, trong `b11-complete-module-final.xml`. Đây là tập được discovery trước các ca bổ sung, không gọi đây là lượt sạch của toàn bộ source mới nhất. Lượt `b11-affected65-final.xml` đang chạy65 ca chịu ảnh hưởng: export scope ngầm sau đổi phân công; hai sản phẩm/hai lô; golden giá v2; source drilldown; audit legacy; site đích khác context; bộ lọc lô/tình trạng; reminder nhiều điểm. Nhật ký từng ca được bật bằng `CRM_TEST_PROGRESS_LOG`, mặc định không bật, không ghi payload/credential.

Unit sau bổ sung biểu đồ và sửa logger đã **PASS136/432**. Logger được thử bằng subprocess5 ca cố ý lỗi setUp/tearDown, exit2 và có5 terminal event duy nhất với3 ERRORED/1 FAILED/1 PASSED; không dùng kết quả fixture cố ý lỗi làm lỗi sản phẩm hoặc bỏ qua lỗi chuẩn bị fixture trong log. Logger bản cũ đang nằm trong tiến trình65/100 đã launch trước sửa; các ca thiếu terminal phải đọc kết quả JUnit cuối, không suy ra PASS từ việc chưa có dòng lỗi.

Hai lượt hồi quy Inventory/Purchasing đã **terminal timeout1800s**, chưa có JUnit hoàn tất, không tính là PASS. Hai fixture OpeningCatalog/OpeningDraft còn tạo lại toàn schema mỗi phương thức được chuyển sang cleanup dữ liệu thật với UsesCommittedTransferDatabase, cùng TestDatabaseGuard/FK-finally như các fixture đã có. Không thay assertion/schema/transaction nghiệp vụ. Lượt100ca mới dùng helper local không áp timeout30 phút và bật progress log; đầu ra `b11-inventory-purchasing-unbounded.xml`. Không dừng hoặc chạy lại một handle đang sống chỉ vì chưa có stdout.

Browser thêm audit ban đầu kiểm payload trước khi `wire:navigate` hoàn tất, ảnh lỗi còn ở màn danh sách. Đã chọn đúng audit nghiệp vụ và đợi URL/DOM chi tiết; lượt `b11-browser-audit-navigation-final.xml` đang chạy. Không tính hai lượt audit lỗi là thành công. Pint whole backend và PHPStan whole app0 đã đạt sau sửa cuối; kết quả backend/DB đang chạy vẫn để mở.

Lượt browser cuối đã **PASS1/24,325,183s**, gồm inbox→danh sách lô hết hàng/chi tiết kg→review giá→chốt→history→báo cáo/CSV desktop-tablet→audit chi tiết→thu hồi quyền giá. File `b11-browser-audit-navigation-final.xml` là kết quả terminal sạch; chờ còn module và hồi quy database. Đã lưu thêm [danh sách chờ giá có lượng hàng](assets/B11-cost-entry-desktop-mysql96-shell153.png) và [audit giá](assets/B11-cost-audit-desktop-mysql96-shell153.png).

## Ảnh trình duyệt

- [Lịch sử giá lô hết hàng](assets/B11-cost-history-desktop-mysql96-shell153.png).
- [Báo cáo và CSV desktop](assets/B11-sales-report-desktop-mysql96-shell153.png).
- [Báo cáo tablet](assets/B11-sales-report-tablet-mysql96-shell153.png).
- [Thu hồi quyền giá trên tablet](assets/B11-sales-report-revoked-tablet-mysql96-shell153.png).

Đã xem ảnh desktop và tablet thu hồi quyền: nội dung đọc được, không tràn ngang; quyền giá bị ẩn còn doanh thu. API/Livewire kiểm ba mốc cost_as_of; lượt browser này không được dùng thay kiểm Flutter/native SDK hoặc nghiệm thu toàn bộ139 mã CRM/API.

## Nâng cấp và phục hồi database

Backup dev trước B11: `.runtime/b11-dev-backup/before-b11-20261202T153041Z.sql`,254.994 byte, SHA256 `20fb13d0a1ba648bde4c72b494607efd9d77eb8eaabf8bb39004e9754342b7d3`. Chỉ file private, không commit dữ liệu/credential. Trước migrate xác nhận lại84 bảng/20 migration và toàn bộ hash hàng vẫn đúng baseline.

Hai migration:

- `2026_12_02_200000_create_lot_valuation_tables.php`, SHA256 `067f3eb4c9fb75fd7b097e681d2629e8c79d2fe60e361f9cd127cbdc84261a78`.
- `2026_12_02_210000_create_report_exports_table.php`, SHA256 `3fefb6d8f7d1342a6fced2ee95ee4445a2bc911b9c4265d6ce88e1995a69ceff`.

Trên account/schema phục hồi riêng: restore84/20 khớp toàn bộ hash; cố tình ném lỗi sau CREATE request tạo trạng thái85/20, chưa ghi migration; reset/restore lại84/20 rồi chạy nguyên hai migration lên88/22.83 bảng cũ ngoài migrations giữ nguyên hash hàng;20 hàng migration cũ không đổi;4 bảng mới rỗng, pointer mới NULL; FK checks=1, temporary credential files=0; `crm:reconcile-inventory` exit0. Kết quả private lưu `.runtime/b11-migration-recovery/results.jsonl`.

Sau đó migrate dev thành **88 bảng/22 migration**,4 bảng mới rỗng. `verify-b11-dev.php after` báo old_table_hash_mismatches=[], old_migration_rows_match=true; đối soát kho0lệch. Không sửa hai migration này sau khi đã áp dụng; thay đổi tiếp phải dùng migration mới. Đây là thử lỗi DDL/nâng cấp, chưa thay bài phục hồi đầy đủ ảnh/APP_KEY/PITR/RPO/RTO ở B12.

## Lỗi đã gặp và sửa

1. Test replay so strict thứ tự key JSON trong PHP/MySQL: đổi so sánh theo giá trị; dữ liệu và kết quả replay không đổi.
2. Fixture khóa account dùng `update(is_active)` trong khi User chỉ fillable name/email/password: đổi fixture sang forceFill/save, giữ kiểm tra revoke thật; reminder19 đã đạt.
3. Export test đếm cả audit nghiệp vụ và `command.completed`: kiểm đúng action nghiệp vụ, không bỏ audit tự động; lượt25ca sạch đã đạt.
4. Browser lần đầu click review khi request tìm lô đang loading: chờ Livewire tìm kiếm hoàn tất và nút hết disabled rồi click native; lượt sau đạt20assertions.
5. Static parallel trên Windows dùng chung result cache bị rename denied; dùng tmpDir riêng. Bootstrap Larastan qua autoload-file trong local runtime. Không suppress/baseline lỗi code.

## Lệnh tái kiểm

Mọi shell trong môi trường này đi qua `rtk`. Dùng PHP portable8.4, không dùng nhầm PHP8.3 toàn cục. Chạy guard trước các suite database; mỗi suite ở đúng schema riêng.

```powershell
rtk proxy ..\.runtime\php84\php.exe artisan crm:assert-test-database --env=testing
rtk proxy ..\.runtime\php84\php.exe artisan test tests/Feature/Core/Reporting
rtk proxy ..\.runtime\php84\php.exe artisan test tests/Concurrency/Core/Reporting
rtk proxy ..\.runtime\php84\php.exe artisan test tests/Feature/Core/CostReminders
rtk proxy ..\.runtime\php84\php.exe vendor/bin/pint --test
rtk proxy ..\.runtime\php84\php.exe vendor/bin/phpstan analyse --autoload-file=vendor/larastan/larastan/bootstrap.php --memory-limit=1G
```

Script `scripts/browser-test.ps1 -Group crm-b11` chọn DB browser riêng; đặt CRM_PHP_BINARY/CHROME_BINARY/DUSK_CHROMEDRIVER_PATH tới bộ portable đã ghi ở môi trường. Chạy build xong hẳn trước Dusk. Không lấy Unit hoặc smoke này làm bằng chứng full backend/G-KHO/G-CRM.
