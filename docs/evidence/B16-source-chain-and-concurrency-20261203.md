# B16 — nguồn tài chính trả hàng, đối soát và tranh chấp hoàn tiền

Ngày xác minh: 2026-12-03. Hồ sơ này ghi phần domain/source/ledger và kiểm thử chuyên biệt của B16. Kết quả toàn bộ backend, schema/phục hồi, API/UI và quyết định nghiệm thu thuộc hồ sơ tổng hợp; không suy ra các kết quả đó từ những bộ kiểm thử dưới đây.

## Nguồn lịch sử và tiến độ hoàn tiền

- `ReceiptCreationState` đọc nguồn M09 và chuỗi sửa B15 đã được chứng minh, có thể chọn revision lịch sử sau khi kiểm tra chuỗi đầy đủ. `ObligationCreationFacts` giữ đúng tập trường tạo nghĩa vụ hoàn cũ: paid = 0, remaining = approved, reserved = 0, version = 1. Cột typed M10 và tiến độ chi sau này không được đưa ngược vào manifest/fingerprint B15.
- `ReturnFinancialState` ghép nguồn hàng đã xác minh, nguồn duyệt tài chính bất biến, cơ sở thanh toán hiện tại và tiến độ nghĩa vụ hoàn đã xác minh. Đọc creation-only độc lập với reader tiến độ để tránh vòng gọi. Đăng ký lại cùng nguồn bị từ chối bằng lỗi domain trước INSERT.
- `RefundObligationState` kiểm tra nguồn tạo CORRECTION hoặc RETURN, mọi intent, payout, sự kiện quỹ, claim và toàn bộ chuỗi version. Projection paid/remaining/reserved/status/version phải khớp kết quả dựng lại. Alias vận chuyển hợp lệ không làm tăng fingerprint tài chính.
- `assertPosting` chỉ chấp nhận đúng claim pending hiện tại được lấy từ `CommandContext` thật trong transaction. Đọc thường và đối soát yêu cầu các claim đã hoàn tất; không có cờ công khai để bỏ qua proof. Ngoại lệ tạo nguồn B15 hoặc B08 cũng gắn đúng operation, actor, site và claim hiện tại.
- Hash claim dùng đúng envelope của CommandRunner: `hash({site_id, payload: normalizedDTO})`. Proof kết quả dùng allowlist đầy đủ của `RefundCommandResult`, gồm site và trạng thái/version lịch sử; không chấp nhận thêm aggregate quỹ. CREATE intent luôn trả trạng thái ban đầu dù intent đã POSTED/CANCELLED.

## Ghi sổ và đối soát

`PostEntry::postReturnDebtCancel` chứng minh nguồn duyệt POSTING và đúng chân giảm nợ trước khi tạo một entry −C. `PostCashEvent::postRefundPayout` chứng minh payout POSTING, chủ intent, claim, người nhận, quỹ và kế hoạch trước khi tạo một sự kiện −actual. Action cha gắn backlink, cập nhật projection và hoàn tất nguồn trong cùng transaction; helper không tự hoàn tất claim của Runner.

`CashReservationState` kiểm tra toàn bộ intent còn chờ của phiên quỹ. Reservation không đổi số dư quỹ hoặc sequence sự kiện. Các cash writer và sửa B15 giữ lại số tiền đã giữ chỗ cùng ngân sách version/sequence cho terminal của các intent còn chờ. `CashProjectionHistory` kiểm lại prefix sự kiện quỹ và các sửa B15 liên quan; vì vậy sửa đồng thời cash_balance_before/after hoặc cash_version_before/after vẫn bị phát hiện dù chênh lệch cục bộ không đổi.

`crm:reconcile-refunds` chạy snapshot chỉ đọc, kiểm tra nguồn và liên kết ngược của resolution, obligation, intent, payout, sự kiện quỹ, entry giảm nợ và claim. Đối soát quỹ/công nợ hiện có nhận diện các nguồn typed mới. Đối soát B15 chỉ xét nghĩa vụ nguồn CORRECTION, tránh nhận nhầm nghĩa vụ RETURN là row mồ côi.

## Kết quả cuối của phạm vi này

Artifact nằm trong `backend/storage/logs/`. Tiền tố `b14-` do runner được dùng lại; tên suite và testcase bên trong là B16.

| Kiểm tra | Kết quả cuối | Artifact JUnit | SHA-256 |
| --- | --- | --- | --- |
| Unit domain/claim/history/progression | 73 tests / 147 assertions, PASS | `b16-refund-domain-junit.xml` | `7eab7d05bcf4ed08b44a342dd1e62498a73d833497dee902ca55098e216f51f4` |
| SourceIntegrity trên MySQL thật | 10 tests / 48 assertions, PASS | `b14-b16-refund-integrity-final-junit.xml` | `552836a86a9bdd427d11619f46c779c571a30e4016fb3b7a9569d1dbc2204938` |
| Hai tiến trình thật | 13 tests / 491 assertions, PASS | `b14-b16-refund-concurrency-final-junit.xml` | `b04cf85b8ce64d1a5c69b724f00c009d009efcc6a6496312cef5c482dee39131` |
| Bổ sung CN41: hai key cùng duyệt một hồ sơ | 1 test / 50 assertions, PASS | `b14-b16-cn41-distinct-approval-junit.xml` | `4e34f2b792229424f7201f6be480084f3acf1154e17c95f9697609423a5f20a4` |
| Bổ sung CN44/CN62 và hai ca hồi quy nguồn/DDL | 4 tests / 153 assertions, PASS | `b14-b16-cn44-cn62-closure-target-junit.xml` | `5369668530c82463473c66c57fcf6d389c45861c58a2d2753da3e63e873d9e81` |

Ba JUnit đầu có đúng 73/10/13 testcase ID duy nhất tương ứng, không failure/error/skip. Metadata và hash của ba lượt này cùng các lượt trung gian được lưu tại `b16-source-concurrency-verification.json` (SHA-256 `7ed983f73910315f0536ed78ca66b6310a366401e4b35b9f975ae81844de357b`). Hai lượt bổ sung có 1 và 4 ID, được ghi riêng bên dưới. Đây là kiểm tra uniqueness của từng JUnit, không thay thế inventory của bộ chạy toàn dự án.

PHPStan level 7 trên 27 đường dẫn main thuộc phần domain/ledger/đối soát: 0 lỗi; kết quả `.runtime/b16-domain-phpstan-result.json`, cache riêng `.runtime/phpstan-b16-domain-cache`. Pint các file đã sửa PASS; ba file bị phát hiện ở lượt Pint toàn backend đã được định dạng lại và chạy `--test` PASS. Không hạ rule hoặc thêm suppression. Các thay đổi định dạng cuối không đổi hành vi.

73 unit không cộng lại các lượt con 43/83 và 30/64. Calculator/DTO/token do tác vụ tổng hợp tích hợp và xác minh riêng; các archive private ban đầu không bị sửa và không được cộng thêm vào kết quả này.

## Kiểm tra sửa dữ liệu và bảo vệ B15

Sáu biến thể dùng action thật để tạo nguồn, sau đó sửa SQL trong phạm vi DDL vẫn cho phép: trạng thái kết quả CREATE, hash CREATE, amount kết quả POST, thêm cash aggregate vào kết quả POST, dịch cả hai số dư lịch sử cùng một lượng và dịch cả hai version lịch sử cùng một lượng. Reader từ chối với DomainError 409; đối soát chuyên biệt báo mismatch và CLI trả thất bại. Digest mọi bảng giữ nguyên sau reader, đối soát và CLI trên dữ liệu đã bị sửa.

Một ca khác chứng minh POST bằng key mới tạo alias hợp lệ nhưng không đổi nghĩa vụ, intent, payout, cash event, cash session, creation projection hoặc progression fingerprint. Đổi hash alias sau đó bị đối soát phát hiện.

Ba ca B15 dùng quyết định trả hàng thật và kiểm tra sửa checkout bị chặn bằng `REFUND_LINKED_RECONCILIATION_REQUIRED` khi C đã áp dụng, khi đang giữ chỗ tiền hoặc khi tiền đã giao. Mọi bảng giữ nguyên sau yêu cầu bị từ chối. Các giới hạn counter ở UINT32/UINT64 được kiểm bằng oracle số nguyên literal trong `RefundPayoutTest`, gồm cash writer và correction phải giữ headroom; không tạo ledger giả gần trần để tuyên bố đã kiểm thử tích hợp các giá trị đó.

## Hai tiến trình thật và lỗi khóa đã khắc phục

13 ca gồm: hai intent tranh một hạn mức; hai POST cùng key; hai POST khác key; POST ↔ CANCEL cả hai thứ tự; duyệt trả hàng ↔ thu nợ cả hai thứ tự; POST ↔ BeginStockCount cả hai thứ tự; thu hồi quyền và tắt runtime khi worker đang chờ; report snapshot xuyên commit; và deadlock do nâng khóa Site FK.

Mỗi ca có hai PID và hai CONNECTION_ID khác nhau, native foreign key ON, worker kết thúc với transaction/report transaction depth bằng 0. Worker chạy READ COMMITTED; report bên trong dùng transaction REPEATABLE READ với consistent snapshot chỉ đọc. 11 ca tranh chấp thông thường quan sát trực tiếp `INSERT request_results` đang chờ trong PROCESSLIST khi worker kia giữ Site. Lượt cuối ghi nhãn `REQUEST_CLAIM_WAIT`, không khẳng định đã quan sát nhãn chờ trực tiếp `SITE_FOR_UPDATE_WAIT`. Barrier dựa trên trạng thái DB/IPC; vòng poll không dùng thời gian ngủ để quyết định thứ tự thắng.

Lượt đầy đủ đầu tiên phát hiện lỗi thật ở graph loader: truy vấn khóa `request_results` bằng OR operation/result_reference có thể chạm claim chưa commit của tiến trình đang chờ FK trên Site do winner giữ. Hai nhánh POST khác key và POST thắng CANCEL bị hết số lần retry. Việc chỉ tăng retry không giải quyết nguồn khóa này.

Sửa cuối giữ nguyên proof đầy đủ: sau Site, chỉ khám phá ID alias đã commit trong snapshot report độc lập; primary claim và claim hiện tại lấy từ ID nguồn đã biết. Writer sau đó current-read/FOR UPDATE đúng hợp các ID đó. Không quét range operation/reference bằng locking read, không đọc pending alias từ transaction khác và không bỏ proof alias. Lượt targeted 6/236 PASS, rồi cả lượt đầy đủ cuối 13/491 PASS sau sửa này. Runner và các action không đổi để né lỗi.

Same-key POST ở lượt cuối quan sát native 1062 rồi trả replay hợp lệ; POST khác key trả cùng immutable result, chỉ một payout và một cash event. POST ↔ CANCEL chỉ có một kết quả terminal; bên thua không giữ claim/audit. Hai preview duyệt/thu nợ không dùng lại số nợ/quỹ cũ sau bên kia commit. BeginStockCount bị chặn bằng `SHIFT_CASH_CLOSE_REQUIRED`, giữ nguyên số stock_count hiện có. Thu hồi quyền/tắt runtime khi chờ không để lại thay đổi tài chính, claim, audit hoặc notification event.

Report trong ca snapshot vẫn thấy paid = 0, reserved = 100000, remaining = 100000, version = 2 sau payout commit; lần đọc mới thấy paid = 100000, remaining = 0, version = 3. Đây là kiểm tra nhất quán snapshot, không phải đọc cache.

Ca nâng khóa đồng bộ sau hai INSERT claim thật. Native PDO ghi nhận lỗi server **1213**, SQL shape `SELECT sites FOR UPDATE`, victim PID **47216**, connection **17244**, claim_attempts **2**. Worker PID 47215/connection 17243 thắng một lần; victim chạy lại toàn transaction rồi nhận `REFUND_PREVIEW_STALE`. Chỉ một intent, reserved = 80000, obligation version = 2; đối soát sạch. Không có kiểm thử 1205 và không suy diễn hệ thống không bao giờ deadlock.

13 record cuối được tách riêng tại `b16-refund-concurrency-final-workers.json`, mode 0600, SHA-256 `b022d91290971f6ecfbc04834b7320233a5b234ab27f38b5cbadcd2afc567b33`. Worker source SHA-256 `0366e3a4fd06ea0e853b64ac91cd927bbcfe1c21c004d659c6011b485c7d9ab8`. File nguồn log private là `.runtime/b14-concurrency-storage/logs/refund-concurrency.jsonl`; log không chứa credential hoặc preview token. PDO error instrumentation bao phủ mọi scenario của lượt cuối.

## Bổ sung CN41 sau kiểm tra độ phủ

Rà checklist phát hiện 13 ca trên chưa trực tiếp cho hai key khác nhau cùng duyệt một RETURN_FINANCIAL_RESOLUTION. Đã thêm `test_cn41_two_distinct_keys_approve_one_return_once_without_duplicate_debt_obligation_or_outbox`, giữ nguyên worker/harness và toàn bộ app, chạy riêng trên slot `ui`: **1/50 PASS**. Đây là lượt bổ sung độc lập; không gọi kết quả là một lượt 14 ca duy nhất. Inventory cuối phải hợp 13 ID trước và ID mới.

Hai actor có preview riêng gắn cùng hồ sơ version 1. PID 49100/connection 20308 giữ Site, quan sát PID 49101/connection 20309 đang chờ INSERT claim thật trong PROCESSLIST. Winner ghi header version 2; loser nhận `RETURN_RESOLUTION_CHANGED` 409 và không giữ claim/audit. Chỉ có một entry RETURN_DEBT_CANCEL −75000, một nghĩa vụ 125000 với paid/reserved 0, đúng một outbox APPROVED và một AVAILABLE. Số dư nợ thay đổi một lần; kho, doanh thu và quỹ không đổi. Cả năm bộ đối soát exit0, native FK1 và transaction depths0 ở hai worker.

Record riêng `b16-cn41-distinct-approval-workers.json`, mode 0600, SHA-256 `3c5b3f080c1b85f8c78cf4038a91a9ebf548dab8222874952ff503758229ed0c`; log gốc `.runtime/b14-ui-storage/logs/refund-concurrency.jsonl`. JUnit không failure/error/skip. Pint file test PASS. Slot UI đã trả sau khi test kết thúc; không có thay đổi app cần chạy lại 13 ca cũ vì phần bổ sung này.

## Bổ sung đúng số tiền CN44 và chặn chi trước duyệt CN62

Lượt `b14-b16-cn44-cn62-closure-target-junit.xml` gồm bốn testcase riêng, không failure/error/skip:

| Testcase | Kết quả |
| --- | --- |
| `RefundConcurrencyTest::test_cn44_two_actual_payouts_compete_for_final_150000_and_lost_post_response_looks_up_one_immutable_result` | 1/59 PASS |
| `PayoutAcceptanceTest::test_cn62_pending_return_cannot_be_used_as_a_payable_then_one_full_delivery_settles_the_real_approved_obligation` | 1/24 PASS |
| `StockDispositionTest::test_cn42_cash_return_restocks_good_goods_destroys_damaged_goods_and_approves_sale_value_without_inventing_unknown_cost` | 1/46 PASS |
| `Core/SaleReturns/DownMigrationTest::test_downgrade_removes_only_b08_waste_and_unbinds_images_without_deleting_earlier_waste_or_files` | 1/24 PASS |

CN44 tạo quyết định hoàn 250000 bằng lệnh thật, giao và ghi lần đầu 100000. Hai actor sau đó cùng preview 150000 còn lại, dùng hai key mới. PID 49694/connection 20754 giữ Site và quan sát PID 49695/connection 20753 chờ INSERT claim thật. Chỉ một intent được giữ 150000; bên kia nhận `REFUND_PREVIEW_STALE` 409, không giữ claim/audit. Obligation có paid 100000, remaining/reserved 150000, version 4; quỹ vẫn 150000 trước khi thực giao lần hai.

Sau lần POST 150000 thật đã commit, test ném lỗi vận chuyển mô phỏng ngoài action để bỏ kết quả trả về, rồi gọi `RequestResultLookup` bằng đúng operation/site/key cũ và gửi lại cùng key. Hai kết quả bằng immutable DTO của payout đã ghi, digest mọi bảng không đổi. Có đúng hai payout 100000/150000, hai cash event tổng −250000, quỹ 0, nghĩa vụ SETTLED với paid 250000, remaining/reserved 0, version 5. Đây là mô phỏng mất phản hồi sau commit tại ranh giới command, không phải bằng chứng trình duyệt bị ngắt mạng khi POST. Cả năm bộ đối soát đạt trước và sau lần chi cuối.

CN62 dùng hồ sơ hàng trả PENDING_REVIEW có thật nhưng chưa có obligation/intent. Thử dùng ID hồ sơ đó thay nguồn typed cho CreatePayoutIntent và POST đều bị từ chối do không có nguồn được duyệt tương ứng; mọi bảng giữ nguyên, không có nghĩa vụ, intent hoặc payout. Sau duyệt F250000/C150000, một intent và một POST thật đưa nghĩa vụ trực tiếp SETTLED, tạo đúng một payout/cash event và quỹ giảm đúng 250000. Biến thể chỉ giảm nợ và phần đã chi cần đối soát có bằng chứng riêng ở BusinessRules/SourceIntegrity, không được suy ra chỉ từ ca này.

Record race riêng `b16-cn44-final-reservation-workers.json`, mode 0600, SHA-256 `55126422f325de06d69370a802cebf6b623e38ce57e192f67e69385263364959`. Native FK1, transaction depths0 và worker SHA giữ nguyên. Lượt này chạy riêng trên slot concurrency sau khi được điều phối; slot đã trả. Pint hai file test PASS; không sửa app/worker. Inventory mới có 15 ID concurrency B16 (13 cũ + CN41 + CN44), thêm một ID Feature CN62; hai ca hồi quy đã có phải dedupe theo ID khi tổng hợp.

## Lượt lỗi đã giữ lại và thay thế

| Artifact giữ nguyên | Kết quả tại thời điểm đó | Nguyên nhân và cách xử lý |
| --- | --- | --- |
| `b14-b16-first-correction-smoke-junit.xml` | 1 test, 1 error | Proof dùng hash payload trần thay vì envelope site/payload thật của Runner. Đã dùng chung `RefundClaimProof::payloadHash` và cập nhật unit theo hợp đồng thật. |
| `b14-b16-workflow-integrated-junit.xml` | 2 tests, 2 failures / 31 assertions | Các bước tiền đã chạy nhưng bộ đối soát cũ chưa nhận nguồn payout/entry mới. Đã nối registry, typed proof và đối soát; không bỏ kiểm tra nguồn. |
| `b14-b16-refund-integrity-first-junit.xml` | 10 tests, 9 PASS + 1 error / 43 assertions | Fixture alias lấy version 2 của intent terminal làm expected version; sửa fixture về version 1 của lệnh POST gốc. |
| `b14-b16-refund-integrity-pre-alias-lock-fix-junit.xml` | 10/48 PASS | Chạy trước sửa graph-loader khóa alias; chỉ là bằng chứng trung gian, đã chạy lại 10/48 sau sửa cuối. |
| `b14-b16-refund-concurrency-first-full-junit.xml` | 13 tests, 9 PASS + 3 failures + 1 error / 342 assertions | Hai nhánh lộ lỗi khóa alias thật; hai assertion BeginStockCount quên stock_count đã có từ opening fixture. Sửa nguồn khóa như mô tả trên và so sánh với số count trước race. |
| `b14-b16-refund-concurrency-focused-fix-junit.xml` | 6/236 PASS | Xác minh tập ảnh hưởng sau sửa nguồn và fixture, trước lượt đầy đủ cuối. |
| `b14-b16-b15-source-integrity-repro-junit.xml` | 1 test, 1 error / 3 assertions | Tái hiện lỗi thật khi CREATE yêu cầu sửa thứ hai trên phiếu đã có nghĩa vụ hoàn B15: reader nhận nhầm nghĩa vụ cũ là creation của claim hiện tại. |
| `b14-b16-b15-origin-create-reject-target-junit.xml` | 2 tests, 1 PASS + 1 error / 19 assertions | Ca B15 gốc đã PASS. Fixture mới ban đầu dùng checkout đã có H, đúng policy hiện tại bị `CORRECTION_REFUND_SOURCE_LOCKED`; thay fixture bằng standalone attribution hợp lệ, không nới policy. |

Các artifact lỗi không được ghi đè thành PASS. Ca lỗi khóa alias ban đầu chưa ghi errno riêng cho mọi nhánh; chỉ có bằng chứng retry exhausted ở hai nhánh đó. Bằng chứng 1213 cụ thể ở trên thuộc ca nâng khóa có instrumentation trực tiếp, không được gán ngược cho mọi lỗi ban đầu. Một lần gọi runner sai tiền tố đường dẫn bị từ chối trước khi khởi động test/DB và không được tính là lượt kiểm thử.

## Hồi quy B15 có nghĩa vụ hoàn cũ sau lượt chạy rộng

Lượt chạy rộng phát hiện `Corrections/SourceIntegrityTest::test_partial_customer_then_amount_keeps_other_attribution_and_historical_refund_source` lỗi khi tạo yêu cầu thứ hai, trước bước duyệt. `EffectiveReceiptState` chỉ được coi nghĩa vụ là creation hiện tại nếu operation thực là APPROVE; CREATE/REJECT không tạo nghĩa vụ mới. Nhánh đọc nghĩa vụ lịch sử nay dùng đúng `CurrentCorrectionClaim`/`CorrectionChainProof` hiện có để chứng minh source, operation, actor, site, trạng thái và claim pending thực của ba lệnh B15. Tiến độ hoàn cũ vẫn đi qua proof chỉ nhận claim đã commit; `CurrentRefundClaim` không bị mở rộng allowlist.

`CashProjectionHistory` chọn đúng FK `create_request_result_id`, `approve_request_result_id` hoặc `reject_request_result_id` và cùng receipt trước khi dùng proof claim hiện tại. Receipt khác vẫn dùng proof đọc thường. Ca mới `Refunds/SourceIntegrityTest::test_create_then_reject_correction_preserves_previously_paid_obligation_and_cash_history` tạo CUSTOMER → AMOUNT có cash delta thật, chi 60000 trên nghĩa vụ 100000, rồi CREATE → REJECT yêu cầu tiếp theo. Root/segments, nghĩa vụ paid 60000/remaining 40000/version 3, lịch sử quỹ và sổ công nợ giữ nguyên; các bộ đối soát đạt. Peer đã đọc độc lập ba reader và ca mới, xác nhận không có ngoại lệ pending chung.

| Lượt sau sửa cuối | Kết quả | SHA-256 |
| --- | --- | --- |
| `b14-b16-b15-b16-source-integrity-post-origin-fix-junit.xml` | 22 tests / 251 assertions, PASS; B15 11/187, B16 11/64 | `254a4aadc70ece87ac35c2dc5daaf7bb4cd1a6a9fd56ab49bae111d8469b27b3` |
| `b16-refund-domain-post-origin-fix-junit.xml` | 73/147 PASS | `fa26202860165083ec85e7f3f7a55d982e9c466311e0cf423ae41aa4e9f98ea0` |
| `b16-b15-current-claim-post-origin-fix-junit.xml` | 9/12 PASS: CREATE/APPROVE/REJECT exact current, ordinary read từ chối pending, wrong actor/site/op/key và old pending | `72b29ccf256a75738dc565edc1e7b5a3e013f59c5ee34559f09944fc565b68d4` |
| `b16-domain-post-origin-fix-phpstan-final.json` | 27 đường dẫn main, PHPStan 0 lỗi | `c10f74fb840de989bba7e9c2dfee7f8419b5d2ac0cc0daf18a4a187f6530aa43` |

Ca paid CREATE/REJECT chạy riêng trước đó đạt 1/18 (`b14-b16-b15-paid-origin-create-reject-target-junit.xml`, SHA-256 `f34250c4d2ae075d8b13087e10b5802cee8ac380561043872f64d8d3635faa64`); lượt 22 ca là kết quả mới nhất theo ID và không cộng assertion của lượt con vào tổng. Hai kiểm tra null dư thừa ở lần PHPStan đầu được bỏ sau khi đọc tài liệu identifier; output lỗi được giữ tại `b16-domain-post-origin-fix-phpstan.json`, không suppression. Pint bốn file sửa PASS. Source/test đã freeze lại sau lượt 22/251 và slot concurrency đã trả. Inventory toàn dự án phải dùng discovery mới có thêm một ID hồi quy và giữ nguyên lỗi baseline đã được thay thế bằng target này.
