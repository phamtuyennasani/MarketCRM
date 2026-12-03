# B19.V1 — Vai trò quyền, hai điểm và nguồn đối chiếu CRM

Ngày 03/12/2026. **B19.V1 DAT_LOCAL / G-CRM DAT_LOCAL.** Người đối chiếu kỹ thuật: Codex automated technical verification, đọc source, JUnit, metadata và evidence đã lưu. [Backend inventory](B19-regression-inventory-20261203.json) và [browser inventory](B19-browser-inventory-20261203.json) đã chốt đúng source/profile/exact ID. Không có chữ ký pilot hoặc xác nhận vận hành bằng tiền/hàng thật trong hồ sơ này. Không chạy test mới, không truy cập DB và không sửa backend khi lập tài liệu.

Căn cứ [B19.V1](../../PLAN_KY_THUAT_CRM_FLUTTER.md), [đặc tả WEB01–WEB12](../CRM_LARAVEL_IMPLEMENTATION.md) và [map139 CRM/API](B19-acceptance-map-20261203.md). Tài khoản “theo vai trò” được đối chiếu bằng **permission set + assignment + actor của chứng từ**, không yêu cầu ba tên role cố định và không yêu cầu mọi tài khoản chạy mọi màn hình. API, Livewire và native là các loại bằng chứng khác nhau.

## 1. Nguồn và phiên bản

- [Backend manifest](B19-source-20261203.sha256) gồm **1634 file**, SHA256 `43750467c201a3750dcf998745b7cfbae5b541f342732ca3efadc9a29aec7805`; [lineage](assets/B19-regression-source-lineage.json) là `VERIFIED_FINAL_TARGETS`,12 delta test/support và0 delta product/config/schema sau broad launch. Raw broad core **2006/16463 PASS**; full shards A **2006/16501**, B **260/3719**, C **506/9441**, đều PASS. Ba full shards có2772 disjoint IDs/29661 raw assertions. Sau đúng target248 IDs từng profile, [latest-per-ID inventory](B19-regression-inventory-20261203.json) đạt core **2006/16464**, full **2772/29662**, không thiếu/trùng/overlap/unexpected/invalid. Không gọi ba shards là một broad process.
- [B12.V1 hai điểm](B12-two-sites-20261203.md) có actual actor/site/document IDs và manifest riêng của lượt core. Đây là nguồn native lịch sử, không được mô tả như đã mở ca tiền sau public cutover.
- [B19 native metadata](assets/B19-native-environment.json) ghi source hashes, entrypoint, actual synthetic IDs, môi trường full và positive1/58. URL `http://127.0.0.1:8014` chỉ tồn tại trong vòng đời harness; không phải staging đang mở. Secret lấy theo [API handoff](../api-handoff.md), không ghi vào tài liệu này.
- [B19 cutover/source](B19-cutover-source-and-concurrency-20261203.md), [public opening](B19-public-opening-20261203.md) và [CASH/mixed transfers](B19-transfer-modes-20261203.md) xác minh public admission, source use và kho/tiền tương thích; command setup không được gọi là thao tác native.
- [Backup/restore core/full](B19-backup-restore-20261203.md) đã đạt actual backup → fresh-target restore → application/recovery → fresh-process verify; năm reconcile, sáu same-key HTTP replay, hai CSV tài chính, ảnh/FID và verify0mutation. [OpenAPI0.19.0](B19-openapi-20261203.md), [API handoff](../api-handoff.md) và [runbook](../operations.md) đã kiểm riêng, không còn chờ restore/handoff để lập hồ sơ vai trò. Handoff giữ đúng cursor notifications và các list không phân trang.

## 2. Ma trận capability actors và quyền đã kiểm

Tên method dưới đây là exact ID; namespace `Tests\Feature\` tương ứng đường dẫn dưới `backend/tests/Feature/`. Actor tạo bằng factory là synthetic. Các helper tạo một role mới với đúng permissions truyền vào, gán actor vào đúng site, không suy quyền từ tên role:

- [CutoverApiTestCase::adapterActor](../../backend/tests/Feature/Payments/Cutover/CutoverApiTestCase.php).
- [CheckoutApiTestCase::paymentActor](../../backend/tests/Feature/Payments/Checkout/CheckoutApiTestCase.php).
- [CashCloseApiTestCase::cashActor](../../backend/tests/Feature/Payments/CashClose/CashCloseApiTestCase.php).

| Actor/phạm vi | Quyền hoặc assignment thực | Exact test ID và kiểm chứng |
|---|---|---|
| Nhân viên ca, một điểm được gán | `shifts.view`, `shifts.open`; manager setup được gán hai điểm | `Tests\Feature\Core\Shifts\ShiftsUiTest::test_staff_crm_sees_only_assigned_site_and_cannot_call_admin_actions`: CRM chỉ hiện điểm mình, không hiện điểm khác, gọi close kỳ bị403. `Tests\Feature\Core\Shifts\ShiftsApiTest::test_staff_list_detail_and_current_hide_other_sites_and_personal_data`: list/detail/current lọc điểm, không lộ email manager; đọc điểm ngoài và close kỳ bị403. |
| Quản lý lịch chung không tự được đọc ca điểm | Quyền calendar riêng, thiếu quyền/assignment nguồn | `Tests\Feature\Core\Shifts\ShiftsApiTest::test_global_calendar_management_does_not_grant_site_shift_documents_or_actor_details`: quyền toàn cục không trở thành quyền chứng từ/actor tại điểm. |
| Actor chuyển sổ giới hạn | Chỉ `payments.cutover.manage`, assigned site | `Tests\Feature\Payments\Cutover\ApiTest::test_cutover_read_permissions_site_isolation_and_profile_revocation_never_expose_private_account_facts`: đọc batch được nhưng không có accounts/customer ID/125000; foreign site403; full actor có account; thu hồi customers.view thì che account; detach assignment thì403. |
| Actor chỉ xem ca, không xem quỹ | Chỉ `shifts.view`, assigned site | `Tests\Feature\Payments\Cutover\ApiTest::test_public_zero_opening_has_new_zero_evidence_and_cash_sidecar_requires_current_cash_view`: shift/current không cash sidecar, opening context403. Full actor thấy initial cash version1; thu hồi cash.view thì sidecar biến mất. |
| Người bán/thu nợ không được xem aggregate quỹ | `payments.view`, `payments.receive`, `sales.view`, `sales.create`, `customers.view`; không `cash.view` | `Tests\Feature\Payments\Checkout\ApiTest::test_staff_without_cash_view_can_checkout_and_collect_but_never_receives_cash_aggregates`: actual checkout/collection được; receipt/result không aggregate; GET cash session403. |
| Người đọc phiếu chỉ có quyền thanh toán | Chỉ `payments.view`; sau đó cấp/thu hồi `customers.view`, `sales.view` | `Tests\Feature\Payments\Checkout\ApiTest::test_receipt_profile_and_source_sale_links_follow_separate_current_permissions`: không customer/sale IDs hoặc tên khi thiếu quyền; cấp từng quyền chỉ mở đúng nhánh; thu hồi che lại. |
| Actor mất quyền đọc nhưng còn quyền ghi | `payments.receive`/`sales.create` còn, `payments.view` bị thu hồi | `Tests\Feature\Payments\Checkout\ApiTest::test_revoking_payment_read_blocks_get_preview_replay_and_lookup_even_when_write_remains`: GET/preview/replay/lookup đều403; digest nghiệp vụ không đổi. |
| Người nhận bàn giao chỉ xem phần mình | Chỉ `cash.handover`, assigned site | `Tests\Feature\Payments\CashClose\ApiTest::test_receiver_only_http_partial_receipt_preserves_wallet_and_immutable_replay_and_hides_other_allocations`: chỉ một line, không counted/count graph/500000; tự nhận300000/400000, nguồn300000/outstanding100000; wallet/debt cũ giữ nguyên; detach site403. |
| Người nhận bàn giao dùng CRM | Chỉ `cash.handover`, assigned site | `Tests\Feature\Payments\CashClose\UiTest::test_receiver_pages_and_livewire_partial_receipt_use_self_confirmation_without_full_wallet`: các màn list/show/receive không lộ tổng500000; form tên giver/receiver đúng; actual receive300000 tạo phần còn100000. |
| Người nhận nộp quản lý không có quyền xem quỹ | Chỉ `cash.remit`, exact recipient | `Tests\Feature\Payments\CashClose\ApiTest::test_recipient_only_remittance_partial_confirmation_uses_private_cash_token_and_no_cash_aggregate`: reserved200000/actual150000, xác minh50000 chưa giao; preview/result không cash balance/version/account/manifest; replay không chi thêm. |
| Người nhận xử lý mất phản hồi trên CRM | Chỉ `cash.remit`, không `cash.view` | `Tests\Feature\Payments\CashClose\UiTest::test_recipient_without_cash_view_resolves_lost_real_confirmation_by_original_key_without_wallet_data`: mất body sau commit thật, giữ key/input, lookup actual150000; không lộ wallet350000, không tạo movement thứ hai. |
| Người xử lý trách nhiệm và người chịu trách nhiệm là hai vai trò | Resolver `cash.view` + `cash.handover.resolve`; người được gán không tự có quyền tiền | `Tests\Feature\Payments\CashClose\UiTest::test_responsibility_form_allows_current_resolver_to_select_assigned_staff_without_granting_them_cash_permissions`: CRM chọn nhân sự cùng điểm, không mở quyền tiền cho người đó. |
| Người đọc báo cáo thanh toán giới hạn | `reports.view`, `payments.view`; không customer/sale/cash rights | `Tests\Feature\Payments\Reporting\ApiTest::test_payment_reporter_without_profile_sales_or_cash_rights_gets_only_safe_money_and_cannot_expand_scope`; `Tests\Feature\Payments\Reporting\UiTest::test_payment_only_livewire_reader_cannot_see_customer_names_or_gain_rights_by_switching_family`: safe money, không nâng quyền qua đổi family. |
| Người export báo cáo thiếu quyền khách | `reports.view`, `reports.export`, `payments.view`; không `customers.view` | `Tests\Feature\Payments\Reporting\RefundReportPrivacyTest::test_actual_payout_delivery_reference_is_customer_private_in_nested_http_report_and_durable_csv`: actual payout delivery reference bị che mọi nhánh/CSV; full reader có positive control. |
| Người dùng CRM có quyền bị thu hồi khi trang đang mở | Full actor rồi mất `customers.view` và `cash.view` | `Tests\Feature\Payments\Cutover\UiTest::test_current_profile_and_cash_permissions_are_rechecked_on_existing_crm_pages`: account progress và cash sidecar biến mất; GET không ghi nghiệp vụ. |

Những dòng trên chứng minh capability controls ở API/CRM bằng nguồn cụ thể. Các exact Feature methods trong hồ sơ đã khớp latest PASS của full inventory, kể cả ba CASH/mixed transfer datasets; các Browser methods khớp browser inventory. Tổng24 fully qualified methods được đối chiếu đúng loại nguồn, không tính datasets thành method mới. B19 native mới dùng manager để thao tác nghiệp vụ, không giả người giao vật lý là một actor có quyền tiền.

## 3. Hai điểm và chứng từ thực của từng loại bằng chứng

### Native hai operator — nguồn B12.V1 đã có manifest

Run `b12-v1-two-sites-20261203-r2`, profile core, MySQL9.6/native FK1, PHP8.4.27, Headless Shell/ChromeDriver153.0.8010.52. Exact ID: `Tests\Browser\Core\TransferReturnsTest::test_two_endpoint_operators_reserve_one_kg_and_source_weighs_point_four_then_point_six_without_duplication`, **1/39 PASS**.

| Nhận diện synthetic | ID/phạm vi thật của lượt |
|---|---|
| Operator nguồn nhận trả | `01a23858-a2ae-7241-abb1-2ff047537392`, manager chỉ gán WEB-FIFO |
| Operator đích lập trả | `01a23858-a2d8-70d4-920a-a6ba9725ac89`, manager chỉ gán WEB-RETURN-DEST |
| Điểm nguồn / điểm đích | `01a23858-9f25-7c93-b433-fd4566c48dff` / `01a23858-a04b-73e7-8830-8c3efeb6d1a8` |
| Phiếu trả CRM | `TR-20261203-259AC06245FB`, ID `01a23858-cbea-71ba-afd9-0841828126bd` |
| Thực nhận nguồn |0.400 SELLABLE +0.600 HOLD, hai receipt/posted_by đúng operator nguồn |

Hai browser sessions độc lập. Lập trả chỉ reserve, chưa tăng nguồn; sau hai lần nhận, TRANSIT/reserved0, nguồn SELLABLE10.400/HOLD0.600, đích19.000; lôB bảo toàn30kg, lôA8kg không đổi. Reconcile inventory PASS, collector read-only/digest trước=sau. [Manifest](B12-two-sites-20261203.manifest.json), ảnh và JUnit/hash nằm trong [biên bản gốc](B12-two-sites-20261203.md).

### Two-site API và actual public cutover/upgrade — không gọi là native

- `Tests\Feature\Payments\Checkout\SiteIsolationTest::test_cn10_checkout_returns_surplus_at_second_site_without_collecting_debt_at_first_site`: cùng khách, điểm1 debt1000000/điểm2 READY0; tại điểm2 bán400000/đưa700000/trả300000. Exact rows tám bảng của điểm1 giữ nguyên, cash1=0/cash2=400000; không thu nợ điểm1. Đây là fixture full B14 có admission nội bộ lịch sử, không thay public upgrade B19.
- `Tests\Feature\Payments\Upgrade\TwoSiteCutoverUpgradeTest::test_actual_core_two_site_history_upgrades_then_public_cutover_and_financial_commands_replay_without_synthetic_debt`: **1/137 PASS**, actual child core22 trên hai điểm → full28, giữ core rows/hash. Public prepare/freeze/debt125000 và0/activate/CASH opening0; khách chưa xác nhận vẫn NOT_INITIALIZED/null và sale cũ UNKNOWN. ĐiểmA checkout/collect/count/close/handover thật, điểmB vẫn OPEN; migrate/replay không thêm entry/use/event. Năm reconcile sạch. [Bằng chứng](B19-cutover-source-and-concurrency-20261203.md).
- `Tests\Feature\Payments\Transfers\CashTransferTest::test_public_cash_and_mixed_endpoints_dispatch_receive_and_compensate_without_money_changes`: ba datasets CASH→STOCK_ONLY, STOCK_ONLY→CASH, CASH→CASH từ public cutover/opening thật, hai đầu query/command/source proof cùng admission; stock thay đúng, money/debt digest không đổi. [Bằng chứng7 ca mới và hồi quy](B19-transfer-modes-20261203.md).

### Native B19 — record công khai không có secret

[Metadata](assets/B19-native-environment.json) của lượt positive xác định manager `01a23ac6-bf4b-7c39-997a-dedcbc4d0e4a`; điểm chuyển sổ `01a23ac6-bf4f-7a87-9342-5d681888cd1c`; điểm khác chưa chuyển `01a23ac6-c164-737c-908a-625936928993`; người giao vật lý `01a23ac6-c162-7595-8b5e-a1538aa2935d`. Người giao chỉ có assignment, không role tiền; không phải actor đăng nhập thứ hai của native này.

- `Tests\Browser\Payments\CutoverAndCashOpeningTest::test_actual_prepare_freeze_zero_and_positive_opening_activate_and_public_cash_open`: **1/58 PASS**, prepare→freeze→explicit debt0/+125000→activate→tự xác nhận nguồn quản lý250000→public CASH open. Metadata giữ source hashes và ảnh desktop1440×900/tablet viewport768×1024.
- `Tests\Browser\Payments\CutoverAndCashOpeningTest::test_public_zero_cash_open_lost_response_keeps_exact_key_and_payload_for_read_only_lookup`: **1/19 PASS** trong attempt `b14-b19-native-w3c-select-junit.xml`. Attempt này có hai IDs, ID positive còn lỗi; chỉ dùng kết quả PASS của ID zero, không gọi cả attempt2 là sạch. Positive được rerun riêng1/58 ở trên.
- Tracked portable entrypoint chạy lại đúng hai B19 IDs: `browser-b19-portable-entrypoint-junit.xml` **2/77 PASS**. Đây là một lượt hai IDs sạch; hai targets lịch sử1/58 và1/19 ở trên vẫn giữ provenance riêng, không bị đổi thành một lượt cũ đạt2/77.
- [Fresh union WEB01–WEB12](B19-browser-inventory-20261203.json) đạt **46/46 latest IDs PASS,1455 assertions**. Batch45 giữ31PASS/6failures/8errors; focus8 đã terminal4PASS/4errors/199assertions, Bootstrap viewport target1error/8assertions. Target format/viewport6/249 và WEB12 riêng1/54 đã PASS. Matching Shell/driver153 recheck19 helper caller IDs đạt17PASS/2stale errors; test-only navigation barrier được kiểm lại bằng cả ba Compensation IDs đạt3/82 PASS. Exact override order giữ toàn bộ attempts, không gọi đây là một clean46 broad run. Không suy điểm thứ hai đã thao tác tiền hoặc hai actors đã đăng nhập từ metadata setup.

## 4. JUnit đã đọc trực tiếp và provenance

Artifact dưới `backend/storage/logs/`, runtime ignored; evidence này chỉ tham chiếu, không sao chép credential/config/output nhạy cảm.

| Artifact | Profile/kết quả đã có | SHA256 |
|---|---|---|
| `b14-b19-ui-api-ui-blocked-candidate-junit.xml` | full10/283 PASS, gồm4 API +6 UI | `c8c82bdd0d8bce8240d38fb470b4de326e1404088dbec1448249e6dc2ba4648e` |
| `b14-b19-ui-api-candidate-final-junit.xml` | full1/8 PASS; latest-period/same-clock candidate | `d82f082d0f0f0df9c3c3cd08f63a031f1145d615e42d24b65fd53921dc172e8b` |
| `b14-b19-ui-core-affected-junit.xml` | core14/132 PASS, gồm scoped staff/calendar/source-surface IDs | `ed099daef3159eec35482fe6449c65feb63c406fe0da925782ec43640c6d2f25` |
| `b14-cn57-adapter-junit.xml` | full B14 historical18/448 PASS; có staff-no-cash-view ID136 assertions | `d2ec83e2092cbdb4cc6e64a7a779433b1e9e8270fa377b8d739fd5aa4c2d187e` |
| `b14-b17-cash-close-final-junit.xml` | full B17 historical103/951 PASS; có receiver-only API/CRM IDs | `206a9ba0e46db7d4faa97978ac30c9df605b2e6c98fbede92e64cbfcd4a4e816` |
| `b14-b19-native-select-exit-junit.xml` | full native1/58 PASS | `dea66d668d227dc66ad9ccdd9d825c7fd1b579048b476149501a9f4a52ad7bb6` |
| `b14-b19-native-w3c-select-junit.xml` | full native2/25,1PASS/1FAIL; chỉ zero ID1/19 được dùng | `d1a9801356b4926c41bf7f3f9a7f7d0a3f31e3cecf18514f480b21ede22a1e5e` |
| `browser-b19-portable-entrypoint-junit.xml` | full native2/77 PASS, cả hai public B19 IDs | `6ddfc9f0144bf1354c5158341e211b68ec94ceca054ccf792b65aa0bfe63916a` |
| `b14-b19-corrections-format-viewport-final-junit.xml` | full native scoped6/249 PASS | `0f7892118afe9041c0cb8573f28680d227b2ffe10494713364c77b1654bbfc4e` |
| `b14-b19-web12-final-junit.xml` | full native WEB12 riêng1/54 PASS | `f99d0de554d8bbdefd4c1ee099eb60409b4824a0c59afe5b59f5ce4cc8133535` |
| `b14-b19-core-regression-junit.xml` | core broad2006/16463 PASS | `3a6097fa27a0c7b2ad32f3e610df987cefe4b6577793fdc2d5a0e2b25649a7f7` |
| `b14-b19-full-core-shard-junit.xml` | full shard A2006/16501 PASS | `ade1805eb23ced71b437ddc4d1a56b64dc25f948ec07383355b65c0b8f2e46ba` |
| `b14-b19-full-refunds-reporting-shard-junit.xml` | full shard B260/3719 PASS | `77141c0a9f1986cf26095f323f0c8178a7fc709542169ddfc66afc3b33031947` |
| `b14-b19-full-payments-shard-junit.xml` | full shard C506/9441 PASS | `f65878520b154fe4def14a3d48af2519f03e1221207333cf9d3171c85beee760` |
| `b14-b19-native-focus-targeted-junit.xml` | native8/199,4PASS/4ERROR; original errors giữ nguyên | `dd9739d92f2a6f5e0562120fd099e15a0d79520e58ee7c78676565385c0d3036` |
| `b14-b19-native-bootstrap-viewport-junit.xml` | native1/8 ERROR; original attempt giữ nguyên | `6cbb1e1492d9ccddd9554e888b1594703bd13dbf2160835553eff07bc539f536` |
| `b14-b19-native-shell153-callers-junit.xml` | native19/489,17PASS/2ERROR; immutable caller checkpoint | `e5c07b2b92162afca4137b60e1340efbc4fb67281ea3ffa0a2a78788f1598cd4` |
| `b14-b19-native-shell153-navigation-final-junit.xml` | native3/82 PASS,105.121501s; exact three Compensation IDs | `44a03a43b9ec4dc21e7dc60bb724e4899a9606080e5368850a41c96661958b10` |

Hai full API/CRM targets B19 là 11 unique IDs, không chồng; core14 là profile khác. Các B14/B17 artifacts giữ source checkpoint lịch sử và được liên kết với [B14 map](B14-acceptance-map-20261203.md), [B17 API/CRM](B17-api-ui-20261203.md); B18 restricted reporting với [B18 map](B18-acceptance-map-20261203.md), [API/CRM](B18-api-ui-20261203.md). [Backend inventory](B19-regression-inventory-20261203.json) và [browser inventory](B19-browser-inventory-20261203.json) xác nhận latest IDs/source cuối; JSON công khai trỏ full per-ID reports private bằng path/hash. Browser inventory giữ tám artifacts theo explicit override order; các failure/error ban đầu vẫn được ghi, latest46 đều PASS. Không cộng targets/native/core/full thành một broad run.

## 5. Đối chiếu màn hình với inventory cuối

| Luồng màn hình | Nguồn đã có | Đối chiếu cuối |
|---|---|---|
| WEB01–WEB02 identity/catalog/scope | [B12 browser](B12-browser-20261203.md); exact `Tests\Browser\Core\B03Test::test_web01_staff_selects_only_assigned_sites_and_menu_and_direct_urls_enforce_permissions`, `::test_web01_locked_account_cannot_continue_an_existing_browser_session`, hai WEB02 manager/staff IDs trong cùng file. | Latest native IDs PASS trong inventory; tên file thực B03Test khác tên gợi ý trong đặc tả. |
| WEB03 opening/period/shift | B12 native; B19 core14/132; [public CASH opening](B19-public-opening-20261203.md), native positive/zero ở trên. | Native/backend IDs PASS; public CASH admission qua commands thật, không thay bằng ca CASH từ factory. |
| WEB04–WEB06 receive/FIFO/stale/pending/return/count | B12 native/source; B16 tài chính return và B17 paired close có map riêng. | Latest Core/Payments browser IDs PASS; ảnh/lượt lỗi được giữ và scoped overrides xác định đúng ID. |
| WEB07 transfer/return/compensation hai đầu | B12.V1 actual hai operator ở trên; B19 CASH/mixed7 +23 old races, core21/412. | Latest native PASS, gồm three-ID Compensation navigation target3/82. Các7 ca CASH là Feature, không phải7 native hoặc23 CASH races. |
| WEB08 costs/reports/inbox | B12 native WEB08, restore/CSV và scoped costs permissions; [B19 core/full restore](B19-backup-restore-20261203.md) đã PASS. | Latest native PASS; actual inner viewport assertion và lineage tách khỏi product code. |
| WEB09 checkout/collection | [B14 map](B14-acceptance-map-20261203.md), [B19 public opening](B19-public-opening-20261203.md), staff-no-cash-view capability ở trên. | Native/backend current IDs PASS, read restrictions được kiểm theo quyền hiện tại. |
| WEB10 correction/refund/F/C/actual payout | [B15](B15-acceptance-map-20261203.md), [B16](B16-api-ui-20261203.md), current actor/beneficiary/privacy tests. | Latest native/backend PASS; approval/reservation không được tính thành actual payout. |
| WEB11 count/remittance/handover | [B17 API/CRM/native](B17-api-ui-20261203.md), receiver-only capability cases ở trên; full restore giữ frozen count/custody/pending facts. | Native/backend latest IDs PASS, count/custody/reservations đã được restore và đọc lại. |
| WEB12 money/debt/refund/cash/custody reports/CSV | [B18 map](B18-acceptance-map-20261203.md), [B18 API/CRM](B18-api-ui-20261203.md), limited reporter/private delivery-reference controls; fresh FrozenClock WEB12 riêng1/54 PASS. | Exact ID/source khớp browser/backend inventories; không suy thiết bị thật. |

Kết luận: **B19.V1 DAT_LOCAL** theo capability actors, hai điểm, chứng từ/source/version/người đối chiếu và latest inventories đã nối đầy đủ. Core2006/full2772/backend latest cùng browser46/46 đã PASS; restore, OpenAPI, handoff và runbook có bằng chứng riêng. Đây là union exact IDs theo provenance, không phải một clean46 broad hoặc mọi role chạy mọi màn native. [Gate tổng B19](B19-crm-acceptance-20261203.md) đã chốt sau portable runner cuối2/77 PASS; primary plan/acceptance/progress ghi G-CRM DAT local, điểm tiếp theo B20.01. [Map139](B19-acceptance-map-20261203.md) giữ ranh giới CRM/API và các phần app KAD; không thêm yêu cầu tên role cố định, pilot production hoặc thiết bị thật vào G-CRM.
