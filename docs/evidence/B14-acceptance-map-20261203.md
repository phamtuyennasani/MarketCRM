# B14 — đối chiếu tiêu chí CRM/API

Ngày 03/12/2026. Đối chiếu [plan gốc, CN01–CN64](../../PLAN_CRM_FLUTTER.md), [B14.01–.08 và phân công nghiệm thu](../../PLAN_KY_THUAT_CRM_FLUTTER.md), [hợp đồng B14](../b14-payments-checkout-contract.md) với source test và artifact đã chạy. Đây là đề xuất cho người điều phối cập nhật `docs/acceptance.md`; tài liệu này không tự tick checklist, không nghiệm thu Flutter, pilot hoặc kích hoạt tiền thật B19.

Trong **24 tiêu chí giao B14**, đề xuất **21 DAT**, **3 CHO_XAC_MINH** cho toàn tiêu chí: **CN11, CN14, CN59**. Phần nguồn số liệu/snapshot của B14 trong ba tiêu chí này đã đạt; tổng hợp nhiều điểm/báo cáo B18 và hồ sơ sửa B15 còn chờ. **CN17 DAT trong phạm vi B14**, bắt buộc kiểm lại sau workflow chốt quỹ hoàn chỉnh B17.

## Bằng chứng được dùng

Các lượt dưới đây dùng PHP 8.4, MySQL 9.6/native FK ON, sandbox/storage/cache riêng. Cờ tiền chỉ bật trong fixture/process kiểm thử; không sửa `.env` hoặc database dev. Các số ca có phần trùng nhau giữa lượt cũ và lượt bổ sung, không cộng thành một lượt chạy duy nhất.

| Phạm vi | Kết quả đã đọc từ JUnit | Artifact trong `backend/storage/logs/` |
|---|---|---|
| Unit calculator/context/token | 121 ca / 642 assertions PASS | `b14-math-tokens-unit-junit.xml` |
| Schema, upgrade, down | 20 / 154 PASS | `b14-schema-junit.xml` |
| Command, replay, rollback sau ghi thật | 28 / 594 PASS | `b14-commands-final-junit.xml` |
| Hai process thật và deadlock | 9 / 348 PASS | `b14-concurrency-final-junit.xml` |
| Literal business oracles, bản cuối | **6 / 69 PASS** | `b14-business-final-junit.xml`; thay số 4/50 của lượt trước |
| Kiểm chứng dữ liệu nguồn đã lưu | 17 / 131 PASS | `b14-source-integrity-final-junit.xml` |
| API/query/Livewire/CN10 sau hardening | 26 / 651 PASS | `b14-ui-postintegrity-junit.xml` |
| Toàn file API sau bổ sung sáu ca CN57 | **18 / 448 PASS** | `b14-cn57-adapter-junit.xml`; gồm 12 ca API đã có trong lượt 26 ở trên |
| Native WEB09 sau hardening | 4 / 138 PASS | `b14-native-postintegrity-final-junit.xml` |
| Native core cũ bị ảnh hưởng | 3 ca core / 85 assertions PASS trong lượt sáu ca có ba lỗi helper B13 | `b14-legacy-postintegrity-junit.xml`; không gọi toàn lượt sáu ca là sạch |
| Native B13, lượt cuối sạch sau sửa helper | 3 / 75 PASS | `b14-legacy-foundation-reacquired-junit.xml` |
| Toàn Unit Backup sau sửa fixture macOS | **83 / 151 PASS** | `b14-backup-portability-final-junit.xml` |

Mỗi lượt PASS độc lập ở trên có 0 failure/error/skip. Chi tiết PID/connection, lock wait, fault và giới hạn có trong [command/concurrency](B14-command-concurrency-20261203.md); screenshot/hash và native input có trong [API/native sau hardening](B14-ui-browser-postintegrity-20261203.md), [hồi quy browser cũ](B14-legacy-browser-postintegrity-20261203.md). [Recovery M09](B14-m09-recovery-20261203.md) ghi đủ sáu phase baseline → dump → fault → restore → forward → verify, dữ liệu cũ bảo toàn, 320 FK/163 CHECK và ba reconcile đạt.

**Hồi quy rộng:** lượt core đầu có 1.382 ca, 1.380 pass và hai lỗi Unit Backup do đường dẫn temp macOS; không đổi tên lượt đó thành một broad run sạch sau khi sửa. Theo inventory cuối do root chốt sau các lượt liên quan, **core 1.382/full 1.579 exact test IDs đều có kết quả cuối, không missing/fail/skip**, PHPStan 0 lỗi và Pint toàn backend PASS. Đây là tổng hợp kết quả mới nhất theo từng ID sau rerun, **không phải tuyên bố đã chạy lại toàn bộ core/full thành hai lượt sạch duy nhất**. Sáu ca CN57 mới nằm trong discovery full 1.579; không lấy discovery full cũ thay cho bản cuối.

## Đối chiếu từng tiêu chí

Các tên file viết tắt trong bảng trỏ tới danh mục phương thức chính xác ở phần tiếp theo. `DAT` là phần CRM/API local đã kiểm; không thay gate tiền thực.

| Mã | Đề xuất CRM/API | Bằng chứng và ranh giới |
|---|---|---|
| CN01 | **DAT** | Unit vector `retail_exact` đúng S/P 400k; native `CheckoutTest:169` chốt retail 400k, snapshot PAID/credit 0, receipt không khách, quỹ chỉ tăng 400k, account wholesale giữ nguyên. |
| CN02 | **DAT** | Unit vector `retail_underpaid` đúng S400k/P250k trả `RETAIL_PAYMENT_INSUFFICIENT`/422; native `CheckoutTest:169` kiểm cùng nhánh với P100k: chưa có sale/nút xác nhận, sau sửa P400k mới chốt được. Không suy rollback SQL từ calculator; oracle không phát sinh sale có ở native. |
| CN03 | **DAT** | `CommandsTest:44`, dataset `unpaid`, và `ApiTest:131`: D1m/S400k/P0 → D1.4m, snapshot UNPAID/credit400k, kho vẫn xuất đúng FIFO; không receipt/component/cash event 0. Native `CheckoutTest:146` kiểm giao diện P0. |
| CN04 | **DAT** | `CommandsTest:44`, dataset `partial`; `ApiTest:103` và native `CheckoutTest:55`: paid250k/credit150k/D1.15m, FIFO hai lô 8+2, một snapshot và một receipt CURRENT_SALE250k. |
| CN05 | **DAT** | `CommandsTest:44`, dataset `exact sale`: paid400k, credit0, old-paid0, D giữ1m, đúng một bộ chứng từ; replay không ghi thêm. |
| CN06 | **DAT** | `CommandsTest:44`, dataset `sale then debt`: paid400k, DEBT_COLLECTION300k, D700k, một receipt700k/một cash event, hai components. |
| CN07 | **DAT** | `CommandsTest:44`, dataset `sale debt change`: paid400k/old-paid1m/change100k/D0, retained1.4m, không trả trước; các ledger reconcile. |
| CN08 | **DAT** | `BusinessOraclesTest:62`: D1.15m thu500k → D650k; hash sale/group/item/stock/snapshot giữ nguyên. API độc lập `ApiTest:150` không tạo đơn, kg hoặc doanh thu. |
| CN09 | **DAT** | Cùng `BusinessOraclesTest:62`: tiếp thu700k khi D650k → retained650k/change50k/D0; tổng quỹ1.15m đúng hai receipts. Native `CheckoutTest:55` kiểm thu dư và tiền thừa qua UI. |
| CN10 | **DAT** | `SiteIsolationTest:27`: cùng khách, nợ đầu thật D1=1m/D2=0; tại điểm2 S400k/P700k → trả300k/D2=0. Tám bảng của điểm1 giữ nguyên đầy đủ row/cột, D1 vẫn1m; không DEBT_COLLECTION/SALE_CREDIT tại điểm2, ba reconcile đạt. |
| CN11 | **CHO_XAC_MINH** | CN10 đã chứng minh tách điểm, nhưng chưa có CRM tổng bốn điểm 1m/2m/0/500k=3.5m cùng mốc và drilldown. `CustomerAccountQuery` hiện yêu cầu `site_id`, trả theo tài khoản/điểm. **B18** phải nghiệm thu tổng hợp; không đánh DAT toàn CN11 từ hai điểm độc lập. |
| CN12 | **DAT** | `BusinessOraclesTest:62` có hai lần thu cộng dồn; `CommandsTest:85` và `ApiTest:150` xác nhận collection `sale_id=NULL`, chỉ DEBT_COLLECTION, giảm đúng account; sale/snapshot/stock cũ giữ nguyên. Không phân bổ ẩn vào hóa đơn cũ. |
| CN13 | **DAT** | `CommandsTest:44`, dataset `sale then debt`: component400k+300k, receipt/cash event chỉ700k. `BusinessOraclesTest:79` đối chiếu độc lập tổng sale, receipts và CUSTOMER_RECEIPT; không cộng header với components hai lần. Báo cáo sau sửa kiểm tiếp ở B18. |
| CN14 | **CHO_XAC_MINH** | **Nguồn B14 DAT** ở `BusinessOraclesTest:79`: sale10m/paid7m/new-credit3m, thu riêng2m, receipts/cash9m và D3m. Chưa nghiệm thu màn hình/API báo cáo ca thể hiện đủ các chỉ tiêu và chế độ sau sửa; phần đó thuộc **B18**. |
| CN15 | **DAT** | `BusinessOraclesTest:98`: thu lúc01:00 địa phương dùng period/shift đang mở, không date lịch để gán kỳ; sales/snapshot cũ không đổi. Fixture dùng ca03/12→04/12 và01:00 ngày04/12, cùng ranh giới nghiệp vụ với ví dụ02/12→03/12 trong plan. |
| CN16 | **DAT** | `ApiTest:172`, `CommandsTest:85`, native `CheckoutTest:55`: thu hết aggregate đưa account0; snapshot vẫn paid250k/credit150k/PARTIALLY_PAID, các hàng sale/kho không đổi. UI ghi rõ đây là lịch sử lúc mua và hướng số nợ hiện tại sang tài khoản tại điểm, không gọi credit150k là dư nợ riêng của đơn. |
| CN17 | **DAT — phạm vi B14** | `BusinessOraclesTest:45` cho checkout và `CommandsTest:197` cho collection: cùng key/result qua expiry, CLOSED và runtime off, hash không đổi. Native `CheckoutTest:55` mất body sau commit thật rồi lookup đúng key; native legacy pending còn kiểm retry sau fixture CLOSED. **B17 bắt buộc rerun với workflow đóng quỹ/ca công khai thật**, không coi fixture cập nhật CLOSED là nghiệm thu workflow đó. |
| CN18 | **DAT** | `CheckoutConcurrencyTest:25`: hai process/PDO thật cùng D650k/P700k; winner giữ650k/trả50k, loser đợi lock rồi stale, D0, một receipt/cash event/entry, không claim/audit thừa. UI stale giữ tiền/khách và cần review mới ở `UiTest:191`, native `CheckoutTest:120`. |
| CN20 | **DAT** | `QueryTest:36` authorize điểm trước khi đọc amount/components/snapshot; `ApiTest:237/:266/:290` kiểm current read revocation, links theo từng quyền, site ngoài quyền bị403. `Opening/FinanceSurfacesTest:25/:39` kiểm API nợ điểm khác và thu hồi site; API tổng không hỗ trợ không tạo đường rò aggregate. Không cash.view vẫn thu được nhưng không nhận aggregate quỹ (`ApiTest:222`). |
| CN21 | **DAT** | `BusinessOraclesTest:113` gọi `PostLotCostVersion` thật hai lần sau bán; giá vốn20000→21000 nhưng hash sales/prices/items/snapshot/receipts/components/account/receivable/cash giữ nguyên, ba reconcile đạt. |
| CN23 | **DAT** | `ApiTest:103` hash tất cả bảng qua preview không đổi; `UiTest:34` review chưa post không có receipt/cash/debt writes; `UiTest:55` NO_COLLECTION không key/source. Fault `CommandsTest:227` chứng minh graph đang POSTING không thoát transaction khi chưa hoàn tất. B14 không có phiếu thu nháp public được tính là thực thu. |
| CN27 | **DAT** | `BusinessOraclesTest:22` đúng literal D1m/S400k/P1.5m, cạnh tranh thu300k: token cũ trả SETTLEMENT_PREVIEW_STALE, hash toàn bộ bảng không đổi; preview mới D700k/change400k, xác nhận mới mới post. Concurrency `:54` kiểm hai thứ tự race thật; `UiTest:210`/native stale giữ input và bắt review mới. |
| CN57 | **DAT** | Sáu ca HTTP bổ sung tại `ApiTest:25/:54/:87` kiểm cả preview và POST có token thật: thiếu khách thu nợ, cố gắn sale thật, thiếu khách sỉ, receipt CHECKOUT giả trỏ sale khác cùng điểm, component DEBT_COLLECTION cho retail đều422; khách sỉ hợp lệ chưa READY409 ACCOUNT_NOT_INITIALIZED. Sau mỗi request hash tất cả bảng giữ nguyên. Schema FK/CHECK và proof tiếp tục bảo vệ các liên kết persisted. Chi tiết lượt18/448 ở dưới. |
| CN59 | **CHO_XAC_MINH** | **Nhánh B14 DAT**: `ApiTest:172`/native `CheckoutTest:55` giữ partial snapshot khi account0; `SchemaUpgradeTest:69`, `Opening/CustomerFinancialProvenanceTest:35` và recovery M09 giữ legacy UNKNOWN_PRE_CUTOVER, không suy nợ từ sale cũ. **Đọc số gốc/phiên bản đã duyệt khi hồ sơ sửa đang chờ thuộc B15**, chưa được gọi là đạt toàn CN59. |

## Tham chiếu test chính xác

Đường dẫn dưới đây tính từ gốc repository; số dòng là source tại lúc chốt map. Tên phương thức là định danh ổn định khi file dịch dòng.

| File | Phương thức/dataset được viện dẫn |
|---|---|
| [Unit/Payments/CalculateSettlementTest.php](../../backend/tests/Unit/Payments/CalculateSettlementTest.php) | `test_literal_business_oracle`; `test_literal_rejection_oracle`. [Fixture](../../backend/tests/Fixtures/Payments/settlement-vectors.json): `retail_exact`, `retail_underpaid`, các literal D/S/P. |
| [Feature/Payments/Checkout/CommandsTest.php](../../backend/tests/Feature/Payments/Checkout/CommandsTest.php) | `test_checkout_posts_exact_split_once_with_original_fifo_and_one_snapshot` + `wholesaleAmounts`; `test_standalone_collection_reduces_aggregate_debt_without_rewriting_partial_sale_or_stock`; `test_committed_collection_replays_after_token_expiry_closed_readiness_and_runtime_disabled`; `test_fault_after_real_write_rolls_back_all_tables_and_retry_replay_posts_one_complete_graph`. |
| [BusinessOraclesTest.php](../../backend/tests/Feature/Payments/Checkout/BusinessOraclesTest.php) | `test_cn27_exact_preview_rejects_changed_debt_and_requires_confirmation_of_four_hundred_thousand_change`; `test_cn17_checkout_replays_the_exact_original_result_after_closure_expiry_and_runtime_disable`; `test_cn08_cn09_repeated_standalone_payments_return_excess_and_leave_sales_and_stock_unchanged`; `test_cn14_revenue_and_receipt_components_have_independent_literal_totals`; `test_cn15_one_am_collection_uses_the_open_shift_period_instead_of_calendar_date`; `test_cn21_late_cost_revision_preserves_original_sale_receipts_debt_and_cash`. |
| [ApiTest.php](../../backend/tests/Feature/Payments/Checkout/ApiTest.php) | `test_existing_sales_api_posts_partial_payment_with_the_original_two_lot_fifo`; `test_zero_payment_still_posts_a_known_unpaid_snapshot_and_credit_without_a_zero_receipt_or_cash_event`; `test_standalone_partial_collection_changes_no_sale_revenue_quantity_stock_or_checkout_snapshot`; `test_original_partial_checkout_paid_credit_and_status_stay_frozen_after_aggregate_debt_is_fully_collected`; `test_staff_without_cash_view_can_checkout_and_collect_but_never_receives_cash_aggregates`; `test_revoking_payment_read_blocks_get_preview_replay_and_lookup_even_when_write_remains`; `test_receipt_profile_and_source_sale_links_follow_separate_current_permissions`; `test_receipt_get_list_filters_and_scope_are_read_only_with_bounded_pagination`. Ba phương thức CN57 ghi riêng bên dưới. |
| [QueryTest.php](../../backend/tests/Feature/Payments/Checkout/QueryTest.php) | `test_direct_receipt_reads_are_pure_and_do_not_initialize_any_missing_customer_account`; `test_foreign_receipt_scope_is_authorized_before_fetching_money_components_or_snapshot`; `test_history_read_does_not_require_current_operational_enable_or_active_site`. |
| [UiTest.php](../../backend/tests/Feature/Payments/Checkout/UiTest.php) | `test_review_posts_one_collection_and_links_immutable_receipt_pages_without_cash_aggregate`; `test_zero_collection_preview_has_no_confirmation_key_or_source`; `test_stale_collection_keeps_customer_money_and_requires_explicit_new_review`; `test_wholesale_selection_and_stale_sale_keep_cart_money_until_explicit_repreview`; các pending/lookup/read/write/site-revocation cases trong cùng lượt26/651. |
| [SiteIsolationTest.php](../../backend/tests/Feature/Payments/Checkout/SiteIsolationTest.php) | `test_cn10_checkout_returns_surplus_at_second_site_without_collecting_debt_at_first_site`. |
| [CheckoutConcurrencyTest.php](../../backend/tests/Concurrency/Payments/Checkout/CheckoutConcurrencyTest.php) | `test_two_collectors_wait_on_actual_database_lock_then_reject_the_old_account_and_cash_preview`; `test_checkout_and_collection_cannot_silently_replace_confirmed_change` (hai thứ tự); `test_same_collection_key_waits_and_replays_exactly_one_receipt_cash_event_and_entry`; `test_real_site_fk_upgrade_deadlock_retries_the_entire_losing_command_then_rejects_its_stale_preview`; `test_checkout_preview_keeps_account_session_stock_and_split_in_one_snapshot_across_collection_commit`. |
| [SchemaTest.php](../../backend/tests/Feature/Payments/Checkout/SchemaTest.php) | `test_anonymous_retail_still_has_nonnullable_sale_site_shift_period_kind_and_session_fks`; `test_retail_cannot_add_debt_component_or_fabricate_a_wholesale_context`; `test_kind_account_customer_and_sale_links_reject_cross_scope_or_missing_required_members`; `test_finalized_models_and_components_cannot_be_mutated_or_deleted`. |
| [SourceIntegrityTest.php](../../backend/tests/Feature/Payments/Checkout/SourceIntegrityTest.php) | `test_a_valid_hex_fingerprint_from_another_preview_does_not_prove_the_checkout`; `test_nullable_retail_customer_cannot_drop_the_original_sale_customer`; `test_direct_replay_does_not_return_a_result_that_disagrees_with_its_persisted_source`; `test_direct_sale_replay_requires_the_result_to_belong_to_the_same_command`. |
| [SchemaUpgradeTest.php](../../backend/tests/Feature/Payments/Checkout/SchemaUpgradeTest.php) | `test_m08_money_and_core_history_survive_m09_without_synthetic_receipts_debt_or_backfill`. |
| [Opening/FinanceSurfacesTest.php](../../backend/tests/Feature/Payments/Opening/FinanceSurfacesTest.php) | `test_full_api_unknown_get_and_missing_account_context_are_read_only_and_scoped`; `test_cn19_cn29_api_zero_opening_lookup_replay_and_current_scope_revocation`. Nền B13 có bằng chứng riêng và được kiểm trong inventory hồi quy. |
| [Opening/CustomerFinancialProvenanceTest.php](../../backend/tests/Feature/Payments/Opening/CustomerFinancialProvenanceTest.php) | `test_cn26_stock_only_sales_before_and_after_proposed_cutoff_stay_unknown_without_debt_backfill`; `test_core_null_policies_make_no_financial_queries_during_customer_create_update_and_information`. |
| [Browser/Payments/CheckoutTest.php](../../backend/tests/Browser/Payments/CheckoutTest.php) | `test_native_partial_checkout_then_collection_response_loss_preserves_snapshot_and_writes_once`; `test_native_stale_collection_keeps_input_and_requires_a_new_review`; `test_native_zero_checkout_creates_credit_without_zero_receipt_and_zero_collection_cannot_post`; `test_native_retail_requires_full_payment_and_never_changes_wholesale_account`. |

## Khoảng trống CN57 đã được bổ sung

Audit đầu phát hiện schema errno1452/3819 và action409 chưa thay được oracle **HTTP422 + không ghi sổ**. Được người điều phối giao bổ sung test API, không sửa ứng dụng. Ba phương thức mới tạo sáu test IDs:

1. `test_cn57_collection_rejects_missing_customer_or_client_sale_link_without_any_write` — hai datasets: bỏ `customer_id`; chèn `sale_id` của sale thật cùng điểm vào collection.
2. `test_cn57_checkout_rejects_missing_customer_or_client_receipt_sources_without_any_write` — ba datasets: bỏ khách WHOLESALE; client đòi receipt CHECKOUT gắn sale thật khác cùng điểm; client thêm DEBT_COLLECTION cho retail. DTO public không nhận receipt/components do client tự chỉ định; persisted FK/proof kiểm thêm trường hợp giả mạo bên dưới adapter.
3. `test_cn57_uninitialized_wholesale_account_returns_http_409_without_sale_stock_or_money_writes` — khách WHOLESALE tồn tại nhưng không có account READY; preview và post đều409 ACCOUNT_NOT_INITIALIZED, không tự tạo account.

Mỗi ca lấy token preview hợp lệ trước khi sửa payload, kiểm cả endpoint preview lẫn POST và so hash **mọi row/cột của mọi bảng** trước/sau từng request, chỉ bỏ đúng cột last-used/last-seen do auth HTTP. Vì thế token thiếu/hỏng không che lỗi nguồn, và receipt/debt/cash/stock/request_results/audit đều phải giữ nguyên. Sáu ca là bổ sung test; không cần fix adapter hoặc domain.

Lệnh cuối, exit0:

```text
scripts/php.sh .runtime/verify-b14.php ui full cn57-adapter tests/Feature/Payments/Checkout/ApiTest.php
```

Toàn file **18/448**, JUnit15.606810s/terminal15.610s, 0 failure/error/skip. `ApiTest.php` qua Pint và `git diff --check`.

| Artifact/source | SHA-256 |
|---|---|
| `backend/storage/logs/b14-cn57-adapter-junit.xml` | `d2ec83e2092cbdb4cc6e64a7a779433b1e9e8270fa377b8d739fd5aa4c2d187e` |
| `backend/tests/Feature/Payments/Checkout/ApiTest.php` | `225ba1aa0a58ca3d94b665c993ed38187ab6bfe3b1ea3ca32c9be67873c1b759` |

Lượt26/651 và native4/138/manifest trước vẫn giữ nguyên lịch sử; source hash ApiTest trong manifest trước là bản **trước sáu ca bổ sung**, không tự gọi nó là hash source mới. Kết quả API18/448 này bổ sung và chạy lại toàn file API, không thay lượt Livewire/query/CN10 bằng một lượt mới chưa chạy.

## Sửa fixture đường dẫn temp macOS

Hai lỗi Unit Backup trong broad core đầu được tái hiện riêng: **11 ca, 9 pass/2 fail, 21 assertions** tại `b14-backup-portability-before-junit.xml`. `sys_get_temp_dir()` trả đường dẫn `/var/...`, trong khi `/var` là symlink tới `/private/var`; guard đường dẫn private từ chối ancestor symlink đúng thiết kế.

Chỉ hai file test đổi, **12 dòng thêm/3 dòng xóa**:

- [BackupDiagnosticsTest.php](../../backend/tests/Unit/Backup/BackupDiagnosticsTest.php): canonicalize gốc temp bằng `realpath(sys_get_temp_dir())`, assert có kết quả, rồi tạo child ngẫu nhiên như trước.
- [RestoreGuardNativeForeignKeysTest.php](../../backend/tests/Unit/Backup/RestoreGuardNativeForeignKeysTest.php): cùng cách ở hai fixtures; thêm assertion lỗi native-OFF đúng thông điệp `native InnoDB foreign keys ON`, tránh test vượt qua do bị chặn nhầm tại guard đường dẫn trước đó.

Không sửa app Backup/RestoreGuard/PrivatePaths, không cho phép symlink/junction, không hạ native-FK guard. Toàn `tests/Unit/Backup` sau sửa **83/151 PASS**, 0 failure/error/skip, JUnit0.051437s; Pint hai file và diff check đạt. SHA-256 `b14-backup-portability-final-junit.xml`: `b788467e21d2c6560f796a41b832c52432fc604bb2a43929c63c349c3a98851f`. Kết quả này sửa hai test IDs lỗi trong inventory, không biến artifact broad ban đầu thành PASS.

## Phạm vi còn chờ và quyết định đóng B14

Không còn khoảng trống adapter CN57 vừa phát hiện sau lượt18/448. Các B14.01–.08 có test riêng đạt về tính tiền, READY/retail, typed source, cùng PostSale/FIFO, ledger nguyên tử, rollback sau ghi thật, replay và concurrency. Root chốt K1/K2/D1 từ inventory, reconcile, OpenAPI/static checks và các biên bản liên quan; map này giữ ba tiêu chí toàn phần còn chờ đúng bước phụ trách:

- **B15:** hồ sơ sửa đang chờ, số gốc và phiên bản đã duyệt trong CN59; chưa suy từ snapshot bất biến B14.
- **B17:** kiểm lại CN17 qua workflow chốt quỹ/ca thực; fixture CLOSED và guard count/close hiện tại chỉ chứng minh replay/readiness, chưa chứng minh cutoff/kiểm quỹ/bàn giao B17.
- **B18:** CN11 tổng nợ bốn điểm cùng mốc/drilldown; CN14 báo cáo doanh thu/thu khi bán/thu nợ/thực thu/nợ mới. Nguồn ledger B14 đã đúng, UI/report API tương lai vẫn cần nghiệm thu riêng; CN13 cũng kiểm lại sau corrections.
- **B19 và app:** activation production/pilot, thiết bị Flutter/iPad thật và thông báo app chưa thuộc bằng chứng B14.

Giới hạn bằng chứng cần giữ nguyên: real concurrency đã quan sát errno1213 và whole-command retry, **chưa có real1205**; không yêu cầu giả lập thêm để gọi hai errno đều đã quan sát. Native WEB09 bốn ca đã bấm partial/P0/retail/thu riêng và tiền thừa thu riêng; **chưa có ca native riêng bấm checkout WHOLESALE P700k hoặc P1.5m để xem trực tiếp hai cấu phần/tiền thừa checkout**. Hai biến thể này có command/literal oracle thực và một graph được kiểm đầy đủ; không ghi rằng mọi tổ hợp D/S/P đều đã qua native. CSS viewport768×1024 được đo trong browser, không thay iPad thật/Flutter.
