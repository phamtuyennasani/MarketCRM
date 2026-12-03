# B17 — Source chain, remittance reservations and process concurrency

Ngày: 2026-12-03. Phạm vi: nguồn nộp quỹ giữa ca, hạn mức chung với hoàn tiền, nguồn bàn giao NEXT_SHIFT, đối soát và các kiểm thử tài chính bị ảnh hưởng. Đây là bằng chứng kiểm thử có phạm vi; không thay thế nghiệm thu toàn bộ B17.

## Kết quả hiện hành

- **45 ID kiểm thử DB khác nhau / 1238 assertions: PASS**. Tập chọn là 30 ca workflow/atomicity/concurrency, 6 ca cuộc đua cũ được cập nhật theo B17 và 9 ca readiness/đối soát cũ. Target HANDOVER 1/39 chạy sau chỉ ghi đè cùng một ID (39 assertions thay cho 38 ở suite trước); không cộng thành ca mới.
- **298 unit tests / 1.157 assertions: PASS**, gồm 23 ca mới về số học/claim nộp quỹ và 275 ca hồi quy Refunds. Không khởi tạo DB cho các unit tests này.
- PHPStan level 7 trên 34 file app thuộc phạm vi: 0 lỗi; cache riêng `.runtime/phpstan-b17-movements-cache`, memory limit 1G. Pint `--test` app/tests thuộc phạm vi: PASS.
- Tất cả DB tests dùng MySQL 9.6 sandbox có native FK bật, DB/storage/cache riêng, qua test guard. Không dùng DB phát triển hoặc kích hoạt tiền thật.

## Các bất biến đã kiểm tra

1. Lập khoản chờ nộp chỉ giữ hạn mức; không đổi posted balance, financial cash version hoặc event sequence. Số tiền đang dành và chỗ dành cho lần ghi sổ cuối được cộng với các refund intents.
2. Chỉ đúng người nhận đang có `cash.remit` tại điểm được xác nhận. Số thực nhận dương không vượt khoản chờ. Nhận thiếu yêu cầu xác minh phần dư chưa giao; cash event âm chỉ bằng số thực nhận, toàn bộ reservation của lần giao kết thúc được giải phóng.
3. Hủy chỉ khi đã xác minh chưa giao. Người giao có `cash.remit`, hoặc người được phân quyền `cash.view + cash.remit + cash.handover.resolve`, có thể hủy. Không dựa vào tên role để suy ra quyền.
4. Reader thường và reconcile chỉ nhận claim đã commit, đúng nguyên minimal result DTO. Ngoại lệ pending là kiểu nội bộ, gắn chính xác actual command/actor/site/key/hash, primary source field và phase; không có cờ bypass công khai.
5. Receipt NEXT_SHIFT phải chứng minh origin count đã POSTED, ca/quỹ nguồn đã CLOSED, người nhận thực tế, amount và claim gốc. MANAGER receipt không tạo nguồn sử dụng tại điểm. Target khác phiên nguồn, cùng site và ancestry hữu hạn không chu trình.
6. Đối soát kiểm tra source → event và event → source; HANDOVER còn kiểm tra committed OPENING/FUNDING result/claim qua `uses()`. Đường đọc này không gọi lại current target Reservation nên không tạo vòng phụ thuộc.
7. Pending outgoing chặn bắt đầu kiểm quỹ và hoàn tác toàn bộ begin. Khi số tiền đã được xác nhận thực nhận, begin lấy đúng cutoff; khoản thu/sửa phiếu đến sau COUNTING không được ghi tiền vào mốc đã khóa.
8. Năm fault injections chạy sau thao tác SQL thật: insert cash event, update cash projection, finalize movement, insert audit, finalize outer request. Mỗi lần rollback mọi bảng về digest trước đó; cùng request key thử lại ghi đúng một cash event.

## Bằng chứng hai tiến trình

Suite 30/941 có 19 race cases. Hai worker boot Laravel độc lập, PID/PDO connection khác nhau, writer READ COMMITTED, native FK=1; writer/report transaction level đều về 0. Thứ tự do barrier và điều kiện DB quan sát được quyết định; các lần polling chỉ đợi điều kiện, không chọn bên thắng bằng thời gian ngủ.

18 cuộc đua thường quan sát `INSERT request_results` của bên B trong PROCESSLIST trong khi bên A đang giữ Site FOR UPDATE. Với native FK bật, claim đang chờ parent Site lock; log chỉ lưu SQL shape đã lược bindings. Trường hợp riêng `upgrade_retry` đồng bộ hai insert claim giữ shared FK Site rồi nâng khóa: MySQL trả **1213 thực tế**, CommandRunner thử lại toàn lệnh. Tổng claim attempts là 3, chỉ một movement/claim cuối cùng được commit. Same-key replay còn ghi nhận errno 1062 từ unique claim và trả về đúng kết quả đã lưu. **Không có bằng chứng 1205 và không tuyên bố đã kiểm chứng 1205.**

| Scenario | PID A / B | PDO A / B | Quan sát |
|---|---|---|---|
| `movement_cap` | 58260 / 58261 | 23622 / 23623 | REQUEST_CLAIM_WAIT |
| `upgrade_retry` | 58262 / 58263 | 23632 / 23631 | errno 1213 |
| `outgoing_union` | 58264 / 58265 | 23640 / 23641 | REQUEST_CLAIM_WAIT |
| `outgoing_union` | 58266 / 58267 | 23650 / 23649 | REQUEST_CLAIM_WAIT |
| `movement_terminal` | 58269 / 58270 | 23661 / 23660 | REQUEST_CLAIM_WAIT |
| `movement_terminal` | 58276 / 58277 | 23675 / 23674 | REQUEST_CLAIM_WAIT |
| `movement_same_key` | 58278 / 58279 | 23686 / 23687 | REQUEST_CLAIM_WAIT; errno 1062 |
| `movement_count` | 58280 / 58281 | 23696 / 23695 | REQUEST_CLAIM_WAIT |
| `movement_count` | 58291 / 58292 | 23703 / 23702 | REQUEST_CLAIM_WAIT |
| `movement_acl_wait` | 58305 / 58306 | 23710 / 23709 | REQUEST_CLAIM_WAIT |
| `collection_count` | 58310 / 58311 | 23715 / 23714 | REQUEST_CLAIM_WAIT |
| `collection_count` | 58319 / 58320 | 23720 / 23719 | REQUEST_CLAIM_WAIT |
| `reservation_count` | 58323 / 58324 | 23725 / 23724 | REQUEST_CLAIM_WAIT |
| `reservation_count` | 58325 / 58326 | 23734 / 23733 | REQUEST_CLAIM_WAIT |
| `reservation_count` | 58327 / 58328 | 23740 / 23741 | REQUEST_CLAIM_WAIT |
| `reservation_count` | 58337 / 58338 | 23750 / 23749 | REQUEST_CLAIM_WAIT |
| `handover_receipt_cap` | 58339 / 58340 | 23760 / 23761 | REQUEST_CLAIM_WAIT |
| `retained_release_cap` | 58341 / 58342 | 23777 / 23776 | REQUEST_CLAIM_WAIT |
| `handover_funding_once` | 58344 / 58345 | 23781 / 23782 | REQUEST_CLAIM_WAIT |
| `handover_funding_once` | 58968 / 58969 | 23943 / 23944 | REQUEST_CLAIM_WAIT |

Dòng cuối là target HANDOVER sau khi bổ sung kiểm chứng target claim vào reconcile; cùng ID của suite trước. Các cuộc đua gồm hai khoản nộp giành một quỹ, refund/remit hai thứ tự, confirm/cancel hai thứ tự, same-key confirm, count/confirm, collect/count, refund hoặc remit reservation/count, thu hồi ACL sau khi chờ khóa, hai lần nhận bàn giao, hai lần release tiền giữ lại và hai khóa yêu cầu dùng một nguồn HANDOVER.

## Tương thích kiểm thử trước B17

Ba method trong Checkout/Corrections/Refunds từng yêu cầu blocker tạm `SHIFT_CASH_CLOSE_REQUIRED`. Nay vẫn chạy cả hai thứ tự với assertions đầy đủ: count thật được tạo và bind `CashCount.begin_request_result_id`; collection/correction sau COUNTING bị từ chối; count trước pending payout bị từ chối, payout thực tế vẫn ghi đúng một lần. Không skip hoặc nới assertion theo nhiều mã lỗi. Các readiness fixtures cũ trong `ShiftAndCashTest` được giữ nguyên và chạy lại; chúng không được gọi là bằng chứng lifecycle thực tế.

OPENING và FUNDING vào cùng site có điều kiện vòng đời ngược nhau (chưa có ca mở / có ca đang mở). Trường hợp sử dụng nguồn hai lần được kiểm qua hai request FUNDING đồng thời trên đúng một receipt thực tế; OPENING/FUNDING origin proof còn có bộ kiểm thử riêng do schema/source owner thực hiện.

## Artifacts và các lần chạy trước

| Artifact (backend/storage/logs/) | PASS / tests | Assertions | Fail / Error | SHA-256 |
|---|---:|---:|---:|---|
| `b17-movement-pure-first-junit.xml` | 13 / 13 | 35 | 0 / 0 | `3a9c83b5f04233065bc9c56550eb4f76eb582385df997b0388c317c9222c909c` |
| `b17-movement-refund-pure-junit.xml` | 288 / 288 | 1143 | 0 / 0 | `783def66595675a608e3eb8a58109d229575833dad90681c294762c3732fb282` |
| `b17-movement-refund-pure-final-junit.xml` | 298 / 298 | 1157 | 0 / 0 | `29b0328fc90508f6bdbfb5b6a14eee4585fbeae724355e9f4785dacccae559ec` |
| `b14-b17-movements-first-junit.xml` | 0 / 6 | 30 | 1 / 5 | `f3cd13616a6886a1b613f3cf02cdd8f8d3a931e3d1885885f8884091b4dc716c` |
| `b14-b17-movements-second-junit.xml` | 3 / 6 | 91 | 2 / 1 | `41e51b796f6590fa328181f9fde2b7688e5b1c49742cfb4ef4d59e4169d7c020` |
| `b14-b17-movements-third-junit.xml` | 6 / 6 | 118 | 0 / 0 | `d1fd12940fe3165f30b72561e622cdb4c46546701022706dc9aa912049efdd8d` |
| `b14-b17-movement-feature-and-races-first-junit.xml` | 14 / 15 | 423 | 1 / 0 | `85772cfd0ec05de9b1feec9125ed774d3b1203f7563676abdf906d794708e361` |
| `b14-b17-movement-races-second-junit.xml` | 17 / 18 | 634 | 0 / 1 | `10b234389c5ab5145496ffaa6ba49d35092eeaaed8075b8dfbc49a78da676121` |
| `b14-b17-movement-feature-atomic-races-junit.xml` | 30 / 30 | 941 | 0 / 0 | `6cc018edb30b6b99361cff7da6ed7f8f7ed29a25a789fe6a53dacf62f7939128` |
| `b14-b17-handover-reconcile-final-junit.xml` | 1 / 1 | 39 | 0 / 0 | `d2d5ef0904c47c9bb237d433776f0b55f5fb174c8f4fa1894651c2035f499072` |
| `b14-b17-legacy-count-races-adapted-junit.xml` | 9 / 12 | 410 | 3 / 0 | `6592b797459ef90e6b9c3e057aa6bfda497d9a9801480548933b9c704904055a` |
| `b14-b17-legacy-count-races-final-junit.xml` | 6 / 6 | 253 | 0 / 0 | `add10d68def2bf6766b8c35ded2a1014a9bd80e2d8692103bf57381c5a2988fe` |
| `b14-b17-legacy-financial-readiness-reconcile-junit.xml` | 9 / 9 | 43 | 0 / 0 | `4bcf238f92db475e980a5fde17437716aa885d5a0a7232ecdfda9e2092529be1` |

Các artifact lỗi vẫn giữ nguyên:

- `movements-first`: lỗi source proof dùng so sánh array cho scalar đã được sửa; hai fixture chưa tạo obligation thực và một expected error label sai cũng được thay bằng căn cứ command thật/assertion đúng.
- `movements-second`: scalar proof đã sửa; count helper thuộc root đọc nhầm key receipt và hai fixture zero-debt collection không hợp lệ. Root sửa helper; fixture dùng CUSTOMER correction thật để tạo obligation.
- `feature-and-races-first`: refund phản hồi `REFUND_PREVIEW_STALE` sau thay đổi reservation, thay vì label insufficient giả định trong test; giữ fail cũ và sửa kỳ vọng đúng strict preview.
- `movement-races-second`: thiếu import DB trong assertion cuối của test funding; hai command/race thực tế đã chạy. Chỉ sửa test import.
- `legacy-count-races-adapted`: helper Checkout cũ mặc định mọi committed command tạo PaymentReceipt, trong khi count tạo CashCount; một assertion nhầm tên trạng thái pending correction. Đã sửa test theo nguồn thực tế, không đổi app.
- PHPStan lần đầu giữ tại `b17-movements-first-phpstan.json`: class HandoverSourceProof đang được owner triển khai và union DTO branches chưa được narrowing đúng. Class thật đã hoàn tất; branches đã tách theo kiểu DTO. Không thêm ignore, stub hoặc bypass.
- Lần kiểm Pint đầu báo format-only của Registry; đã định dạng lại và final `--test` PASS. Các artifact JUnit lỗi ở trên không bị ghi đè bởi kết quả cuối.

Manifest phạm vi, artifact hashes và 45 latest DB IDs nằm trong ignored artifact `backend/storage/logs/b17-source-chain-owned-manifest.json`. Đây không phải manifest của toàn backend. Proof đã lược token/bindings/credentials tại `backend/storage/logs/b17-movement-concurrency-final-proof.json`.

- Owned manifest SHA-256: `3364d57b8e72f114c5ae66d1d6a97f77952e6ad4bb6d7f1d7c1e647fdaf8913e`.
- Private final proof SHA-256: `6b1f8d8e913761a9d81d947f8bba38a982afd53e5e09a05bfcdc3bfdbc8b09c3`.

- `backend/storage/logs/b17-movements-final-phpstan.json` SHA-256: `c10f74fb840de989bba7e9c2dfee7f8419b5d2ac0cc0daf18a4a187f6530aa43`.
- `backend/storage/logs/b17-movements-final-pint.json` SHA-256: `cd1a94fc2cf6a965b86e1a4809d6c7fb9148b1ee374e1010ed2ac96ff4876ec2`.

## Bổ sung đối soát count và custody sau checkpoint trên

Sau manifest phạm vi 45 file ở trên, rà soát phát hiện trường hợp chỉ phân bổ RETAINED/MANAGER chưa tạo eligible source nên chưa được vòng source của đối soát kiểm tra hết. `CashReconciliation` được bổ sung đọc **mọi** `CashCountState` và `CashHandoverState` trong cùng RR, thu mismatch theo chứng từ và trả thêm `counts.cash_counts` / `counts.cash_handovers`. Không suy rằng mọi phiên CLOSED cũ phải có count M11.

Ba data sets của `ReconciliationTest::test_count_and_custody_without_an_eligible_source_are_reconciled_read_only` đã PASS **3/24 assertions**, bao phủ sửa cutoff count, sửa sent fingerprint RETAINED và sửa projection actual MANAGER receipt. Mỗi ca chứng minh dữ liệu hợp lệ đối soát đúng, dữ liệu bị can thiệp bị phát hiện, và cả hai lần đọc không ghi DB.

Artifact gộp `b14-b17-business-reconcile-first-junit.xml` là **6 PASS / 79 assertions / 1 error trên 7 ca**, không được ghi là cả suite đạt: ca CN47 của fixture retail thiếu recipient reference khi duyệt trả tiền, ngoài ba ca reconciliation này; root sở hữu fixture và chạy lại tập cuối. Kết quả này không cộng vào tổng45 ca đã chốt ở đầu tài liệu. Manifest45 file được giữ nguyên như checkpoint trước bổ sung; source SHA hiện tại của `CashReconciliation.php` là `71c98ed7569c8867b6a9b1484fd5da9cf5d842ab9946d4216be9f39e1d1a941a`.

Ignored addendum `backend/storage/logs/b17-reconciliation-custody-addendum.json` giữ artifact/source hash và từng data set; SHA-256 `b2f4b0647cd4da2356d5876e614a35040f13adcab33ee4f7f1824a9b7a3af1f9`. Root chạy kiểm tra rộng và lập checkpoint toàn backend sau bổ sung này; không dùng hash checkpoint cũ để khẳng định source mới chưa đổi.
