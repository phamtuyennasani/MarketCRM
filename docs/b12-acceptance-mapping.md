# B12 — Đối chiếu nghiệm thu CRM kho đã đạt local

Mốc rà soát: ngày 03/12/2026, PHP 8.4.27, MySQL 9.6.0 FlyEnv với native FK ON, working tree dựa trên `1baba35`. Bản này đối chiếu yêu cầu, mã kiểm thử và các artifact đã terminal; **không tự đổi trạng thái trong checklist hoặc acceptance**. Lượt cập nhật mapping này chỉ đọc bằng chứng và sửa tài liệu, không chạy database, test hay browser.

Owner đã đóng B12/G-KHO trong phạm vi local CRM/API sau kết quả terminal: **73/73 phần CRM/API áp dụng DAT**, checklist **132/278**, riêng CRM **132/210**; giữ nguyên 149 mã nghiệm thu. Full Core **881/10247** và CoreConcurrency **72/2191** đã PASS. Full browser 27/773 giữ scope gốc, target WEB08 **1/110** bổ sung đúng ba viewport và V1 R2 **1/39** có collector/provenance riêng. B11 trước đó có 113 testcase đều có lượt PASS qua bốn tập, không phải một lượt 113 sạch; full Core cuối nay chứa đủ 113 ca trong cùng lượt sạch. **Phần tiền/công nợ B13–B19 và Flutter chưa DAT; G-CRM/G-APP còn mở.**

## 1. Phạm vi cổng và cách đọc bằng chứng

- G-KHO/B12 gồm **67 AC** (AC01–AC69, trừ AC17 và AC69 dành cho offline app) cùng **NT01, NT02, NT03, NT06, NT07, NT08**: tổng **73 phần CRM/API**. Mapping này đi sâu vào 9 AC và 5 NT từng còn thiếu bằng chứng; trạng thái phần CRM/API và trạng thái gate được giữ riêng. NT08 đã có bằng chứng B11 nhưng vẫn thuộc bộ 73.
- Quyền, kho, bán, điều chuyển, giá, báo cáo và thông báo của **core hiện hành** phải được kiểm đủ trước B13. Các nguồn quỹ, thu tiền, công nợ và thông báo tiền chưa triển khai được mở rộng ở B13–B19, không trở thành điều kiện ngược khiến G-KHO phải chờ phần tiền.
- Flutter, logout offline, thông báo màn khóa thực, điện thoại/iPad và FCM/APNs thật theo các cột app/B23–B25. Gateway fake và hai API device kiểm chứng phần server; không được gọi đó là nghiệm thu thiết bị.
- Có test source chỉ chứng minh **đã viết**. JUnit rỗng/chưa hoàn tất, lượt timeout, lượt có lỗi và dữ liệu trước khi source đổi không được gọi là một lượt sạch của source cuối. Một testcase đã PASS trong batch có lỗi chỉ được dẫn cho đúng phần đó, kèm giới hạn của batch.
- Kết quả MySQL 8.4 trong bằng chứng B03–B08 giữ nguyên giá trị lịch sử. Chưa tìm thấy lượt 9.6 phù hợp thì ghi cần chạy lại; không chuyển thành PASS 9.6 bằng suy luận.

Nguồn chuẩn: [plan nghiệp vụ — mục 21](../PLAN_CRM_FLUTTER.md), [plan kỹ thuật — B12 và mục 7.1](../PLAN_KY_THUAT_CRM_FLUTTER.md), [bảng acceptance](acceptance.md), [đặc tả CRM — WEB01–WEB08](CRM_LARAVEL_IMPLEMENTATION.md).

## 2. Sổ bằng chứng đã đọc

Raw JUnit nằm trong `backend/storage/logs/` và bị Git ignore. Đường dẫn dưới đây là artifact local để người chạy đối chiếu; bằng chứng Markdown là bản được lưu trong repository. Không cộng các tập chồng testcase thành số ca duy nhất mới.

| Mã dẫn | Kết quả đã quan sát | Phạm vi và giới hạn |
|---|---|---|
| E01 | [B03](evidence/B03-20261202.md), [B04](evidence/B04-20261202.md), [B05](evidence/B05-20261202.md), [B06](evidence/B06-20261202.md) | Có baseline quyền, notifications, calendar, OPENING, nhận hàng và race ba worker; phần MySQL 8.4 không thay lượt 9.6 của B12. |
| E02 | [B09 MySQL 9.6](evidence/B09-mysql96-20261202.md): core Transfers **51/839**, concurrency **8/211**, hồi quy kho/count **10/94** | `mysql96-core-transfers-junit.xml`, `mysql96-core-transfer-concurrency-junit.xml`, `mysql96-core-transfer-regression-junit.xml`. Transfers/Notifications riêng **8/50**; chưa phải toàn Core/Notifications. |
| E03 | [Browser 9.6](evidence/B09-browser-windows-20261202.md): **21/577** | `dusk-windows153-shell-mysql96-core-final-junit.xml`; WEB01–WEB07 ở source B09. B10/B11 có các lượt bổ sung riêng, chưa gọi đây là full browser source cuối. |
| E04 | [B10 trả nguồn](evidence/B10-20261202.md): **32 testcase chức năng duy nhất/344 assertions qua nhiều tập**, concurrency core **6/184** và bổ sung AC64 riêng | Có replay lập/nhận, scope hai đầu, kho/TRANSIT. `b10-core-api-ui-final-junit.xml` sạch **13/155**; `b10-core-functional-final-junit.xml` có lỗi nên không được gọi toàn batch PASS. |
| E05 | [B10 compensation](evidence/B10-compensation-20261202.md): chức năng **45 ca duy nhất/857 qua ba tập**, hồi quy core **82/801**, browser mới **3/81**, browser cũ **5/139** | `b10-compensation-affected-core-junit.xml` sạch; các bộ source thật và quyền được mở rộng sau B09. Không suy full Core hoặc full browser mới nhất. |
| E06 | [B11](evidence/B11-costs-reports-20261202.md): `b11-complete-module-final.xml` **100/614, 0 lỗi** | Discovery trước các ca bổ sung cuối. Có `CorrectedSalesReportTest` **2/18**, golden **1/26**, reminders **19/109**. |
| E07 | `b11-affected65-final.xml`: **65/459, 4 errors, 0 failures** | Không phải lượt sạch. Trong đó golden v2 **1/32**, SourceDrilldownAccess **1/50**, LotCostsUiApi **9/65**, CostReminders **23/132** đã PASS. Ba Audit lỗi ở setup migration; UI403 lỗi do gửi tiếp request sau phản hồi đã mất snapshot. Không tự quy các lỗi DDL cho một process khác khi chưa có bằng chứng owner/database. |
| E08 | `b11-final-isolated-audit-ui.xml`: **7/43, 0 lỗi** | Lượt sạch cho Audit/UI sau xử lý tương ứng. Giữ riêng khỏi E07; sau thay đổi chart/source vẫn cần chạy tập chịu ảnh hưởng ở cổng. |
| E09 | `b11-browser-ui-filters-context-final.xml`: **1/43, 0 lỗi**, JUnit 496,344932 giây | Native WEB08: inbox nhiều điểm, đích khác context, giá lô hết hàng, history, lô/HOLD3/SELLABLE27, sales/CSV/audit/revoke; desktop/tablet không tràn ngang. 9 ảnh đã xem, lưu `assets/B11-*-final-20261203-mysql96-shell153.png`. Hai lượt lỗi trước được giữ riêng. |
| E10 | `b12-report-period-snapshot-20261203.xml`: **2 report snapshot races PASS/52 assertions, 1 ERROR ở AC66 dùng helper clock cũ** | Batch có 3 testcase, không phải 3 ca sạch. Hai race giữ snapshot SITE/TRANSIT trước/sau commit đã PASS; AC66 được kiểm lại riêng ở E12. |
| E11 | [Backup → restore-check → verify B12](evidence/B12-backup-restore-20261203.md): cả ba phase **PASS/exit0**, UUID `f5a0328c-99fa-4a66-80fe-f46148c31742`, BR01–13 PASS | Canonical trước recovery **88 bảng/548 dòng**, sau recovery **88 bảng/598 dòng**; 7 file đủ 6 purpose và unbound, 238 FK/137 CHECK, 0 orphan/violation. Final verify có **0 mutation**. Đúng frozen source archive và cặp schema/storage B12 riêng; không phải nghiệm thu service manager production. [Hợp đồng](b12-backup-contract.md), [CLI](backup-restore-cli.md). |
| E12 | `b12-ac66-final-isolated.xml`: **1/23 PASS**, 0 lỗi | AC66 source cuối dùng Clock đã sửa, chạy riêng sau E10; không sửa kết quả ERROR cũ thành PASS. |
| E13 | `b12-real-stock-source-lifecycle-20261203.xml`: **5/163 PASS**, 0 lỗi | `RealStockSourceLifecycleTest`: NT02 crash/lease/retry/lost response từ transfer thật, NT06 revoke/logout/rebind hai trường hợp, NT07 hai AuthDevice và watermark; so nghiệp vụ kho trước/sau. Gateway fake và API device chỉ chứng minh phần server. |
| E14 | `b12-native-mixed34-20261203.xml`: **34/533 PASS** sau restart FlyEnv3306 native ON | Có 7 Inventory Schema, 15 ReceiveGoods, 9 OpeningPosting, 1 valuation down/up, 2 reset tests. Giữ nguyên lượt Inventory/Purchasing100 cũ **99 PASS/1 failure FK thật** của MySQL9.6 SQL-layer, không đổi thành PASS100. [Bằng chứng native FK](evidence/MYSQL96-native-fk-20261203.md). |
| E15 | `b12-unit-final-306-junit.xml`: **306/823 PASS**, 0 lỗi | Whole Unit cuối, có 7 ca response body thật cho verifier. Unit không thay integration database, browser hoặc restore. |
| E16 | [Full browser B12](evidence/B12-browser-20261203.md): `dusk-b12-nativefk-core-final-20261203.xml` **27/773 PASS**, 0 failure/error/skip | WEB01–WEB08 trên browser schema riêng ở desktop 1280×900/tablet 768×1024. Full27 là baseline trước assertions viewport bổ sung ở E21, không gọi là full trên test source mới. HTTP/driver đã cleanup; server8000 giữ nguyên. Không suy Flutter/FCM/APNs/thiết bị thật từ browser. |
| E17 | [API nghiệp vụ sau restore](evidence/B12-api-performance-20261203.md): **190/190 GET đúng trạng thái**, 130 HTTP200/60 HTTP403 | 6 loại chứng từ và 7 ảnh; chỉ 4 update metadata sử dụng token/device được MutationGuard cho phép, 0 insert/delete và không đổi nghiệp vụ. Phép đo sau final verify, không gộp vào canonical 0 mutation của E11; đo in-process local, không phải độ trễ chốt đơn/pilot. |
| E18 | [B11 đóng local](evidence/B11-costs-reports-20261202.md): **113/113 testcase đều có lượt PASS qua bốn tập** | Baseline100, tập65 có61 đạt, lượt sạch7 và AC66 riêng 1/23; có testcase chồng nhau. Không cộng thành một lượt 113 sạch; lỗi/lượt cũ giữ nguyên. E19 bổ sung đủ113 ca trong cùng full Core sạch hiện tại. |
| E19 | [Full Core cuối](evidence/B12-warehouse-acceptance-20261203.md): `b12-core-current-final-20261203.xml` **881/10247 PASS**, exit0, 0 failure/error/skip | 881 unique IDs khớp discovery, 0 missing/extra/duplicate; 12 file fixture giữ nguyên hash trong toàn lượt. JUnit SHA256 `785515b32b1b07ae369da22c60fa0d98e49c089d43a793610d8688e57069d8da`; CLI3975,269s. Sandbox/account/storage riêng, MySQL9.6/nativeFK ON, profile core. |
| E20 | [CoreConcurrency cuối](evidence/B12-core-concurrency-20261203.md): **72/2191 PASS**, exit0, 0 failure/error/skip | JUnit `b12-concurrency-final-20261203.xml`, SHA256 `1768a39f4951a4d0611ac86e04316c727a85a4e21aed4dfc246544aaa7877919`; 72 unique IDs đúng discovery. Command lease mới có target5/61; 5 Shift races sau đổi fixture PASS trong [affected174/1181](evidence/B12-committed-fixtures-20261203.md), không cộng thành ca mới hoặc tuyên bố whole72 chạy lại. |
| E21 | [WEB08 ba viewport](evidence/B12-browser-20261203.md#target-bổ-sung-ba-viewport-và-dashboardchart): **1/110 PASS**, exit0 | `dusk-b12-web08-viewports-20261203.xml`, SHA256 `889ea9b8215bd9b7a5bd4b2d9477b85f0cf7cf6e95266b1b3e49c89a4263d7a5`; kiểm 1440×900,1280×800,768×1024 và dashboard/chart. Cùng ca có trong E16, không là ca thứ28. 62 artifact full27 cũ giữ nguyên byte. |
| E22 | [V1 hai tài khoản/hai điểm R2](evidence/B12-two-sites-20261203.md): native **1/39 PASS**, collector/privacy/reconcile PASS | `dusk-b12-v1-two-sites-20261203-r2.xml`, SHA256 `0fdbc1120b1ecf1fa870dc8cc3a7754135c949c3afa486a634024b78a5e5c9c7`; actual synthetic actor/site/document IDs, ảnh cùng lượt và manifest SHA `656f4f0bc55812aee0700b31e76b5d4f43ec0a4767a5c400390fadb44bf46072`. Collector đọc trước teardown, ledger/balance hashes trước=sau. R1 thiếu manifest không dùng nghiệm thu; R2 là target ca đã có, không cộng thêm ca. Người kiểm tra là Codex, không thay chữ ký pilot hàng thật. |
| E23 | [Đối soát cuối và source scope](evidence/B12-warehouse-acceptance-20261203.md#kiểm-tra-database-sau-full-core): ba CLI **exit0**, canonical trước=sau | `crm:assert-test-database`, `crm:check-database`, `crm:reconcile-inventory` trên đúng own sandbox: native1/FK1/RC/UTC/strict/core,88tables/22migrations; proof SHA `ff88f4b8b27c9671d4dbf2979e1e7931d4df08b403b54acedde5f95184bc7cba`. Sau cleanup còn22migration+calendar1, nên reconcile trống chỉ sanity; history có dữ liệu nằm trong testcase/E11/E22. Source comparison lúc02/12 19:37:19Z xác nhận759 runtime files khớp archive, inventory SHA `a9651d604ef87075671ade15e1dadf9dae964be69a86a2f39da0eb7d1dc7582d`; đây là checkpoint trước B13, không tuyên bố source mới về sau vẫn khớp hoặc nới full-fingerprint guard. |
| E24 | [Lượt Core cũ thay fixture](evidence/B12-committed-fixtures-20261203.md): **SUPERSEDED_STOPPED**,114 case completed PASS | Không có full JUnit/kết quả881, không phải full PASS hoặc lỗi nghiệp vụ. Root dừng đúng own PID sau khi lượt mới thay thế; giữ raw logs và schema cũ. Chỉ E19 làm bằng chứng full Core cuối. |

Các lượt Inventory/Purchasing timeout và failure thật cũ giữ nguyên dù E14/E19 đã kiểm lại. E19/E20 lấy kết quả terminal và JUnit, không suy PASS từ discovery/progress. [Checkpoint nghiệm thu](evidence/B12-warehouse-acceptance-20261203.md) liên kết bằng chứng đầy đủ; source archive E11 giữ nguyên theo phạm vi đóng băng, không được dùng fingerprint hiện tại để giả khớp bundle cũ.

## 3. Mapping AC

### AC29 — Giới hạn điểm, URL và tra tồn toàn chợ

**Yêu cầu:** từ chối hành động ngoài điểm được phân công; quyền tra toàn chợ chỉ mở phép chiếu kho hạn chế, không mở nguồn, khách/NCC hoặc giá.

Source kiểm chứng:

- [Identity](../backend/tests/Feature/Core/Identity/): `AccessTest`, `IdentityAdministrationTest`, `IdentityUiTest`, `AuthenticationTest`; quyền hiện tại thay stale relations, URL/admin actions, gỡ phân công và device/session revoke.
- [CatalogApiTest](../backend/tests/Feature/Core/Catalog/CatalogApiTest.php): `test_ac29_shared_catalog_lookup_requires_permission_and_current_site_assignment`; cùng CatalogLivewire/Image cho direct component và URL ảnh.
- [Inventory/ApiTest](../backend/tests/Feature/Core/Inventory/ApiTest.php): `test_market_permission_only_returns_product_and_site_quantities_without_lot_or_source_access`, shared-origin private draft; [UiTest](../backend/tests/Feature/Core/Inventory/UiTest.php) kiểm market-only/current revoke.
- Các API/UI/ảnh của Purchasing, Sales, SaleReturns, StockCounts; Transfers, TransferResolutions và TransferCompensations kiểm quyền đọc một đầu so với quyền ghi đúng đầu, cả replay/lookup.
- [SourceDrilldownAccessTest](../backend/tests/Feature/Core/Reporting/SourceDrilldownAccessTest.php), `ReportQueriesTest`, `ReportExportsTest`, `AuditUiTest`, `ReportUiFiltersTest`: nguồn báo cáo/ảnh/CSV/audit/picker không nâng quyền.

**Đã có:** E02/E04/E05 cho các module điều chuyển; E07 có SourceDrilldown **1/50**, E08/E09 và E18 cho B11; E16 browser và E17 quyền đọc chứng từ/ảnh sau restore. E19 là full matrix core cuối sạch; E21/E22 bổ sung viewport và hai operator native.

**Kết luận CRM/API core: DAT.** E19 bao phủ direct API, direct Livewire, URL ảnh, request-result, CSV cũ sau revoke và endpoint đối diện; E16/E21/E22 đủ browser theo phạm vi B12. Quyền tiền/khách-nợ/quỹ được mở rộng tại B13–B19, không giữ AC29 core để chờ chúng.

### AC30 — Không lộ giá nhập hoặc lãi ngoài quyền

**Yêu cầu:** kiểm dữ liệu trả về, không chỉ nút/HTML; gồm tồn, lô, nguồn, báo cáo và file xuất.

Source chính: `CatalogApiTest::test_ac30_resource_allowlist_excludes_future_cost_attributes_from_list_and_detail`; `Inventory/ApiTest::test_costs_and_supplier_fields_are_whitelisted_per_site_on_every_detail_projection`; Inventory UI draft/market; `ReportQueriesTest::test_costs_redact_completely_without_permission_but_sales_remain_available`; `ReportExportsTest` hai ca owner/current-cost và quantity-only CSV; `LotCostsUiApiTest`, `AuditUiTest`, `ReportUiFiltersTest`.

**Đã có:** E01 baseline; E06/E07/E08/E18 các phần báo cáo/CSV/nguồn; E09 và E16 browser thu hồi `costs.view` vẫn thấy doanh thu nhưng không thấy vốn/lãi.

**Kết luận CRM/API core: DAT.** E19 bao phủ Inventory/Purchasing/Sales/cost history/report/export/audit và HTML/snapshot. Các assertion nhiều điểm giữ nguyên: một điểm mất `costs.view` thì không trả tổng vốn/lãi hoặc vector giá một phần; `stock.market.view` không mở giá. Người có `costs.manage` đọc kết quả chính lệnh nhập giá của họ không tự có quyền đọc lịch sử/giá tồn. Những trường tiền chưa có không là điều kiện của G-KHO.

### AC42 — Backup và restore môi trường thử

**Yêu cầu:** sau phục hồi đọc được dữ liệu, file và lịch sử chứng từ, đúng quyền và đúng source.

**Đã có:** E11 là chuỗi MySQL backup → restore-check → verify hoàn chỉnh, BR01–13 PASS, cùng UUID `f5a0328c-99fa-4a66-80fe-f46148c31742`. E15 là bằng chứng Unit bổ trợ; không dùng parser/crypto/path/control thay cho integration restore.

**Đã thực chạy trên cặp schema/storage B12 riêng:**

1. Source artifact đóng băng, bundle READY chứa SQL/manifest/source và key bundle riêng. Fixture có hai điểm/ba actors, nghiệp vụ/lịch sử và 7 ảnh đủ 6 purpose, gồm upload chưa bind.
2. Nguồn admission đóng và không có service đang chạy; giữ read lock theo adapter rồi khôi phục trạng thái nguồn. Target dùng account riêng không có quyền dev/test/browser/CC. Canonical **trước recovery** khớp 88 bảng/548 dòng/22 migration, file hashes, 238 FK/137 CHECK, 0 orphan/violation.
3. Bootstrap từ frozen source/khóa đúng; API chứng từ/ảnh có cả allow và deny. FID giải mã khớp hash với khóa đúng/current-previous, khóa sai bị từ chối; không sinh khóa mới khi restore.
4. Xóa đúng cache CSV ở target rồi tải tái tạo đúng byte/checksum từ artifact DB; ledger/balance SITE/TRANSIT, snapshot ca, giá pending/0/v1/v2 và chứng từ con được đối chiếu.
5. Recovery và hai child worker/scheduler lượt lặp trên bản sao kiểm request/outbox/valuation, không nhân stock/chứng từ/inbox. Canonical sau recovery là 88 bảng/598 dòng; final `verify` chỉ đọc có 0 mutation, không import/reset/recover lần hai. Đây là restart worker có kiểm soát ở target; nguồn NO_SERVICES không chứng minh drain/restart service manager production.
6. Đã lưu thời gian backup 41.146ms, restore-check 91.538ms, verify 42.002ms và cửa sổ quiesce/lock 33.864ms trong E11. Số đo local không tự trở thành cam kết RPO/RTO/retention/PITR production.

**Kết luận CRM/API: DAT.** E11 là diễn tập AC42 terminal; E17 đo API sau verify và ghi riêng 4 update metadata xác thực. Checkout sau cập nhật docs/tests khác full fingerprint archive; E23 xác nhận 759 runtime files vẫn khớp, không bỏ source guard để verify bundle cũ trên checkout mới. G-KHO đã đạt local với E19/E20; việc app kết nối lại sau restore thuộc B25.

### AC65 — Kỳ chung và chỉ một ca cho cặp điểm/kỳ

**Yêu cầu:** chặn kỳ trùng, kỳ sai 2 ngày; nhận kỳ kề; race mở cùng điểm chỉ một ca; ca đã đóng không được mở lại trong cùng kỳ.

Source: [Shifts/SchemaTest](../backend/tests/Feature/Core/Shifts/SchemaTest.php) các ca live-date/adjacent/closed-pair; `ShiftCommandsTest` nhãn đủ hai ngày, open/not-ready, one-site-period không reopen; [ShiftConcurrencyTest](../backend/tests/Concurrency/Core/Shifts/ShiftConcurrencyTest.php) hai process create/activate/open/open-vs-skip; lifecycle đóng thật ở StockCounts và AC66.

**Đã có:** E01 có Shifts concurrency **5 ca** trong baseline 8.4; E16 có WEB03 trên MySQL9.6 native ON. E19/E20 là schema/commands/API/UI và 5 races terminal 9.6; 5 races sau đổi fixture được chạy lại trong affected174/1181.

**Kết luận CRM/API core: DAT.** E19/E20 cùng target5 sau đổi fixture đủ bằng chứng hiện hành; browser E16 bổ trợ, không thay UNIQUE/CHECK hoặc hai process.

### AC66 — Điểm đóng muộn, kỳ cũ/mới và tỷ lệ 1/2 → 2/2

**Yêu cầu:** A giữ kỳ cũ CLOSING, B đã chốt/mở kỳ mới, C SKIPPED, D NOT_OPERATING; bán đúng kỳ, báo cáo kỳ cũ 1/2 rồi 2/2, truy được từng ca và bản chốt B không bị đổi.

Source mới: [PeriodClosureReportTest](../backend/tests/Feature/Core/Reporting/PeriodClosureReportTest.php), `test_ac66_late_site_keeps_its_old_period_while_another_sells_in_the_next_and_closure_excludes_skipped_and_unready_sites`. Fixture dùng Save/PostOpening, OpenShift, sale, count/close và CloseBusinessPeriod thật; so raw B close snapshot trước/sau. Source clock đã được owner sửa bằng injected `Clock`.

**Đã có:** E12 target AC66 sau sửa clock **PASS1/23**, giữ nguyên snapshot B qua hai kỳ, participation và tỷ lệ chốt 1/2 → 2/2. Hai report snapshot races trong E10 **PASS2/52**, nhưng batch E10 vẫn có 1 ERROR helper clock cũ; không gọi cả 3 ca sạch. `ReportQueriesTest` bốn điểm mở khác giờ là bằng chứng bổ trợ, không thay AC66 xuyên hai kỳ.

**Kết luận CRM/API core: DAT.** E19 có AC66; E20 có hai report snapshot races. Proof riêng E12/E10 giữ đúng kết quả lịch sử. Có thể truy `sites[].shift_id`/API close-report đúng ca trong quyền; fixture dùng action thật, không sửa SQL trạng thái trực tiếp.

### AC67 — A bán trong lúc B tranh OPENING; READY và tồn đầu 0

Source: [OpeningConcurrencyTest](../backend/tests/Concurrency/Core/Inventory/OpeningConcurrencyTest.php) 4 races gồm hai key khác nhau, mở ca chờ READY, cùng key replay; [SaleConcurrencyTest](../backend/tests/Concurrency/Core/Sales/SaleConcurrencyTest.php), `test_ac67_sale_at_a_commits_while_two_openings_contend_at_b_then_b_and_explicit_zero_site_open_in_the_same_period` có ba worker/connection, A bán commit trước khi thả khóa B, B chỉ một OPENING, điểm zero được xác nhận không có movement và mở cùng kỳ.

**Đã có:** E01/B04 và B06 ghi kết quả 8.4; E14 OpeningPosting trên native 9.6 **9/74 PASS**; E16 WEB03 có READY và tồn đầu0. E20 bao gồm OpeningConcurrency và AC67 ba worker terminal PASS.

**Kết luận CRM/API core: DAT.** E20 có barrier/lock observations, PID/connection, kết quả command và reconcile cho OPENING/AC67. Không dùng một race bán/điều chuyển ở E02 thay OPENING/READY hoặc thêm global lock nghiệp vụ để làm race xanh.

### AC68 — Hẹn giá theo ngày thực nhận UTC+7 và snapshot cấu hình

Source: [ReceiveGoodsTest](../backend/tests/Feature/Core/Purchasing/ReceiveGoodsTest.php), `test_ac68_uses_actual_local_receipt_day_and_saves_cost_terms_without_rewriting_old_lots_after_configuration_changes`: nhận 03/12 01:00, lô cũ hẹn 05/12, đổi 2→3 chỉ lô mới hẹn 06/12; clock cuối 05/đầu 06. [CostDueDateTest](../backend/tests/Unit/Core/CostDueDateTest.php); OpeningDraft có ngày hẹn riêng; CostReminders/ReminderTest kiểm đầu ngày kế tiếp, không lấy nhãn kỳ.

**Đã có:** E14 ReceiveGoods **15/135 PASS**, gồm testcase AC68 thực nhận/lưu snapshot cấu hình trên native 9.6; E06 nhắc giá 19/109, E07 routing 23/132 và E18 B11 đã đóng local. E09/E16 kiểm danh sách quá hẹn vẫn có lô hết hàng. Receipt và reminder là hai bằng chứng riêng, không suy snapshot SUPPLIER_RECEIPT từ fixture OPENING.

**Kết luận CRM/API core: DAT.** E19 bao gồm ReceiveGoods và CostReminders; proof receipt riêng E14 và Unit8/17 trong E15 bổ trợ. AC68 giữ `received_local_date/cost_due_days_applied/cost_due_date` và overdue ba mốc; không yêu cầu chờ thời gian thật hai ngày.

### AC60 — Đảo đơn không nhân hoàn kho và dashboard loại đơn đảo

Source: SaleReturns command/API/UI/concurrency, browser `SaleReturnsTest`; [CorrectedSalesReportTest](../backend/tests/Feature/Core/Reporting/CorrectedSalesReportTest.php), `test_ac60_void_is_a_separate_flow_and_removes_the_order_without_counting_a_customer_return` kiểm orders0, sold0, return0, net revenue0, tồn10, SALE10/VOID10/RETURN0.

**Đã có:** E06 và `b11-report-boundaries.xml` có CorrectedSalesReport **2/18**, E18 B11 đã đóng local; E16 full browser WEB06 có luồng đảo/trả hàng, E11 restore có lịch sử đảo và snapshot. Không để ghi chú cũ “chờ dashboard B11” trở thành thiếu source giả.

**Kết luận CRM/API core: DAT.** E19 chứa testcase này; E16/E11 đủ browser/restore theo phạm vi B12. Không cộng các lượt chồng testcase thành ca mới.

### AC63 — Trả nguồn giữ TRANSIT đến khi nhận và báo cáo không cộng hai lần

Source: [TransferResolutions/CommandsTest](../backend/tests/Feature/Core/TransferResolutions/CommandsTest.php) có reserve1, nhận0.4+0.6, replay lập sau ca đích đóng, replay nhận sau ca nguồn đóng, stable code/ref; API/Livewire lost-response/lookup; `TransferReturnConcurrencyTest` và browser `TransferReturnsTest` hai người vận hành. [ReportGoldenFlowTest](../backend/tests/Feature/Core/Reporting/ReportGoldenFlowTest.php) xuất20/nhận19/trả nguồn1, tổng69 không đổi, nguồn có `transfer_return_in_qty=1`, TRANSIT từ1 về0 và luồng gốc tách riêng.

**Đã có:** E04/E05 chứng minh lệnh/khóa; E06 golden **1/26**, E07 golden v2 **1/32** đã PASS đúng testcase (batch E07 không sạch), E18 đóng B11 local. E16 full browser có trả nguồn 0,4+0,6; E11 restore đối chiếu lịch sử/trả nguồn/chứng từ con và không cộng trùng kho. Không nói browser đã thử mất phản hồi cả hai bước nếu source browser không có thao tác đó; proof replay hai bước nằm ở command/API/Livewire.

**Kết luận CRM/API core: DAT.** E19/E20 có bộ lệnh replay, golden/reconcile; E16/E22 có trả0,4+0,6 native hai operator và E11 có phục hồi. Không cộng tồn TRANSIT từ cache điều chuyển vào tổng ledger lần nữa.

## 4. Mapping NT backend/CRM

### NT01 — Commit/rollback/replay tạo một outbox và một inbox/người

Source nền: [OutboxTest](../backend/tests/Feature/Core/Notifications/OutboxTest.php), các ca transaction-required, rollback+same-key, duplicate dispatch/recipient-sequence; [NotificationConcurrencyTest](../backend/tests/Concurrency/Core/Notifications/NotificationConcurrencyTest.php) race event lease.

Source thật: Purchasing/Notifications, ReceiveGoods rollback sau outbox; StockCounts/Notifications; Transfers/Notifications `test_rollback_keeps_dispatch_stock_transition_and_outbox_atomic`; TransferCompensations/Notifications; CostReminders/Scheduler rollback daily claim.

**Đã có:** nền E01 8.4; E02/E05 Transfers **8/50**, compensation **3/27**; E06/E07 reminders; E13 nguồn transfer thật và E11 recovery sau restore đều đối chiếu stock/chứng từ/movement. **Kết luận CRM/API core: DAT.** E19/E20 chứa full Core/Notifications,3 concurrency engine cases9.6 và producers Purchasing/StockCounts/B09–B11. Nguồn tiền bổ sung sau B13, không là blocker core.

### NT02 — Crash/recovery không nhân inbox hoặc kho

`NotificationConcurrencyTest::test_process_dies_after_committed_event_lease_and_another_recovers_after_expiry` dùng hai process với exit75 sau lease commit. `OutboxTest::test_lost_response_leaves_lease_then_recovery_can_repeat_push_but_not_inbox` cho phép push lặp khi mất phản hồi nhưng inbox chỉ1; cùng tests retry/TTL/stale lease/provider accepted không tự read.

Transfers/Notifications `test_completed_dispatch_resolves_reminder_without_push_but_receipt_stays_deliverable` dùng nguồn thật, so stock/movement/request/audit counts trước-sau gửi. Đây là proof nguồn thật bổ trợ; không nói ca crash generic đã chạy trên nguồn transfer thật.

**Đã có:** [RealStockSourceLifecycleTest](../backend/tests/Feature/Core/Notifications/RealStockSourceLifecycleTest.php), `test_nt02_real_transfer_outbox_survives_process_death_after_commit_then_retry_and_lost_provider_response_without_reposting_stock`, thuộc E13 **5/163 PASS**. Worker riêng chết sau commit lease; recovery trước/sau expiry, retry và mất phản hồi provider không tạo lại stock/chứng từ/inbox. E11 đã thử recovery trên bản restore và verify cuối 0 mutation.

**Kết luận CRM/API core: DAT.** E19/E20 chứa engine/crash races9.6; E13/E11 bổ trợ nguồn kho thật và restore. Phần tiền mở rộng ở B19.

### NT03 — Owner/site/current ACL, unread và payload chung

Source: `InboxApiTest` owner/revoked-source count/detail/read; `NotificationsUiTest` mở màn rồi revoke; `OutboxTest` payload chung, provider call ngoài transaction. Real-source suites Purchasing, StockCounts, Transfers, Compensation và CostReminders kiểm scope/version/expiry và no late history. Reminder routing nhiều điểm có 4 ca PASS trong E07; E09 browser inbox mở đúng điểm và cost revoke có hiệu lực.

**Đã có:** E13 ghép lifecycle nguồn thật với quyền/device; E16 full browser inbox/direct URL/current revoke; E17 API chứng từ/ảnh có allow và deny sau restore. **Kết luận CRM/API core: DAT.** E19/E20 có engine/API/UI/resolvers9.6, forged event site/ref, unread sau mất quyền và allowlist raw JSON/HTML/payload. FCM/APNs/màn khóa thực thuộc B24; phần tiền chưa triển khai không chặn payload core chung.

### NT06 — Logout/revoke/rebind và cách ly tài khoản

Source: [InstallationTest](../backend/tests/Feature/Core/Notifications/InstallationTest.php) encrypted FID, binding_version, account/device owner, secret sau revoke/rebind, duplicate FID và delivery cancellation khi logout; Identity/AuthenticationTest và IdentityTransactionTest kiểm atomic revocation/session/device.

**Đã có:** baseline E01; E16 full browser locked account/logout. E13 có `test_nt06_pending_real_transfer_delivery_cannot_cross_accounts_after_device_revocation_and_rebind`, chạy cả logout và revoke trong lượt **5/163 PASS**: delivery transfer thật đang chờ bị vô hiệu, bind B không đọc inbox/link A và binding cũ không sống lại.

**Kết luận CRM/API core: DAT.** E19 chứa Installation/Authentication/IdentityTransaction9.6; E13 có ghép nguồn kho thật. Logout offline/cài lại máy thật thuộc B23/B24; server chỉ vô hiệu sau khi nhận yêu cầu, không hứa thu hồi push đã bay.

### NT07 — read_at/unread và watermark giữa hai API device

Source: [InboxApiTest](../backend/tests/Feature/Core/Notifications/InboxApiTest.php) read-all theo server watermark, mục mới hơn giữ unread, cursor ký theo user/filter và read một mục lặp không đổi read_at; [NotificationsUiTest](../backend/tests/Feature/Core/Notifications/NotificationsUiTest.php) dùng watermark được render trước đó.

**Đã có:** E13 dùng nguồn transfer thật, cùng user/hai `AuthDevice`: A lấy watermark ở event1, event2 tạo sau cutoff, B đọc/read-all theo watermark A, A đọc lại thấy read_at/unread đồng bộ và event2 vẫn unread; so kho/chứng từ không đổi. Lượt **5/163 PASS** này thay ghi chú thiếu integration cũ. E09/E16 browser là bằng chứng bổ trợ, không thay kiểm hai API device.

**Kết luận CRM/API core: DAT.** E19 có API/UI9.6, integration nguồn thật E13 và các race E20 bổ trợ. Hai API device đủ phần server, không tuyên bố đã kiểm điện thoại/iPad thật của B24.

## 5. Checkpoint cuối và giới hạn nghiệm thu

Không chạy lệnh trong lúc một owner khác giữ cùng sandbox. Guard, exclusive reset lease và fixture lifecycle phải được xác minh trước full run; không thay constraint, transaction thật hoặc assertion để rút thời gian.

| Tập | Đường dẫn/test cụ thể | Mục đích |
|---|---|---|
| Quyền core cuối | `tests/Feature/Core/Identity`, `Catalog`, `Inventory`, `Purchasing`, `Sales`, `SaleReturns`, `StockCounts`, `Transfers`, `TransferResolutions`, `TransferCompensations`, `Reporting` | E19 terminal881/10247,0missing/error/failure/skip. Bao phủ AC29/30 API/Livewire/ảnh/lookup/CSV/audit/current scope; không lặp riêng khi không có thay đổi ảnh hưởng. |
| Calendar/READY | `tests/Feature/Core/Shifts`; `tests/Concurrency/Core/Shifts/ShiftConcurrencyTest.php`; `tests/Concurrency/Core/Inventory/OpeningConcurrencyTest.php`; AC67 trong `tests/Concurrency/Core/Sales/SaleConcurrencyTest.php` | E19/E20 terminal trên native9.6; process/barrier/lock evidence giữ nguyên.5Shift races sau đổi fixture PASS trong affected174/1181; WEB03 E16 bổ trợ. |
| Kỳ/report mới | `PeriodClosureReportTest`; `ReportSnapshotConcurrencyTest` | E19/E20 đạt aggregate cuối. AC66 target1/23 E12 và2snapshot races/52 E10 giữ riêng; không đổi E10 có1ERROR thành3ca sạch. |
| Hẹn giá | AC68 trong `ReceiveGoodsTest`; `CostDueDateTest`; `CostReminders` | E19 đạt toàn Core; receipt15/135 E14, Unit8/17 E15 và B11 E18 là proof bổ trợ. Snapshot config/UTC+7/OPENING giữ riêng. |
| Báo cáo bổ sung | `CorrectedSalesReportTest`, `ReportGoldenFlowTest`, RTO command/API/UI và `TransferReturnConcurrencyTest` | AC60/63 có E19/E20 aggregate, B11/golden, browser E16/E22 và restore E11. Không cộng TRANSIT/cache hai lần. |
| Notification engine và nguồn thật | Core/Notifications, Identity, CoreConcurrency/Notifications và các producer nghiệp vụ | E19/E20 đạt engine/API/UI/producers. RealStockSourceLifecycle5/163 E13 cho NT02/06/07 và restore recovery E11 bổ trợ; nguồn tiền chưa thuộc checkpoint này. |
| Browser hiện hành | `scripts/browser-test.ps1 -Group crm-core`, DB browser riêng | E16full27/773 baseline, E21targetWEB08 1/110 đủ1440×900/1280×800/768×1024, E22V1R2native1/39+collector/provenance. Các target chồng ca cũ, không cộng thành29ca hoặc full trên test source mới. |
| Phục hồi | CLI/config/fixture/verifier theo [backup contract](b12-backup-contract.md), cặp B12 source/restore riêng | E11 terminal đủ BR01–13; source archive/SQL/keys/files và canonical trước/sau recovery giữ private. Final verify 0 mutation; API đo sau đó ghi riêng E17. |
| Unit và API local | Whole Unit; GET có quyền/không quyền trên bản restore | E15 terminal 306/823 PASS; E17 terminal 190 GET đúng trạng thái với 4 auth metadata updates. Không dùng số đo này thay full Core/Concurrency hoặc pilot. |

E19 có JUnit336525bytes, SHA nêu ở sổ bằng chứng; coverage proof `.runtime/b12-core-coverage-and-freeze-proof.json` SHA `f9f120450880caceda0abb4062556d8e113257aa603b742eef9320bcd45a84ca` xác nhận đúng881ID và12fixture hashes. E23 dùng own env/account/storage của lượt này; canonical trước/sau ba CLI cùng SHA `db4e48d3c101ee40b9fc1c961862f9b1b0b789bd36796276df4e35d1a6c627fe`. Sandbox sau cleanup chỉ còn23dòng nên đối chiếu cuối không thay bằng chứng kho có dữ liệu trong các flow, restore và V1.

[Acceptance](acceptance.md), [checklist kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md) và [tiến độ](implementation-progress.md) do owner cập nhật: **G-KHO DAT local**,73/73phầnCRM/API core,132/278checkbox (CRM132/210, app0/68). Mốc này cho phép bắt đầu **B13/M08**; câu hỏi tùy chọn về sửa giá trong chế độ thu tiền không chặn nền nợ đầu/quỹ. Chưa bật tiền thực trướcB19; phần tiền và app vẫn phải qua G-CRM/G-APP riêng. CI remote, RPO/RTO production, chữ ký vận hành hàng thật và native push/thiết bị thật chưa được suy thành DAT từ technical gate local.
