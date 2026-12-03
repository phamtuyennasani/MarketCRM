# B15 — nguồn sửa phiếu, ghi sổ và kiểm tra đồng thời

Ngày xác minh: 2026-12-03. Hồ sơ này ghi phạm vi nguồn/domain/ledger và các kiểm thử chuyên biệt. Kết quả rộng của B15, API/UI, schema, phục hồi và quyết định nghiệm thu được ghi ở hồ sơ tổng hợp riêng.

## Phần đã triển khai

- `EffectiveReceiptState` đọc nguồn M09 qua `PaymentSourceProof`, dựng revision 1 bằng ID phiếu/component và kiểm tra toàn bộ chuỗi POSTED, marker, tip, manifest, segment, ledger và nghĩa vụ hoàn. Xem trước không tạo root hoặc anchor; materialize giữ nguyên fingerprint.
- `read(..., lock: true)` dùng current reads sau khi caller đã giữ Site và toàn bộ customer/account theo thứ tự. `assertPosting` lấy đúng claim pending thật trong transaction của CommandRunner; chỉ claim hiện tại được ngoại lệ trước lúc Runner hoàn tất. Đọc thường/đối soát không chấp nhận ngoại lệ này.
- `PrepareCorrectionPlan` dùng calculator số nguyên; sửa một phần giữ nguyên phần của khách khác và nguồn hoàn cũ. Chuỗi về 0, lặp 0 rồi tăng lại dùng beneficiary/ancestor đã xác minh, không tạo segment bằng 0. Số dư âm bị từ chối.
- `PostEntry::postCorrection` nhận ID chân điều chỉnh đã lưu; `PostCorrectionEntry` chứng minh nguồn POSTING, claim duyệt, kế hoạch, tài khoản/counter hiện tại và absence của entry trước khi ghi. Action cha gắn backlink và hoàn tất cả graph trong cùng transaction.
- Đối soát công nợ/quỹ gọi proof chuỗi sửa. Projection quỹ bằng tổng sự kiện tiền cộng chênh lệch sửa hợp lệ áp dụng vào cùng phiên quỹ còn OPEN; sequence sự kiện không tăng vì sửa số liệu. `crm:reconcile-settlement-corrections` kiểm tra graph hai chiều trong snapshot chỉ đọc, gồm các row bị tách nguồn.
- `CorrectionCommandResult` là allowlist dùng chung cho writer, lookup/replay và proof. Claim đã POSTED phải khớp đầy đủ DTO lịch sử, gồm status/version, receipt/site/kind/source versions, thời gian UTC có sáu chữ số phần giây; trường thừa bị từ chối. Kết quả CREATE vẫn PENDING_APPROVAL/version 1 dù nguồn sau đó đã POSTED hoặc REJECTED.
- Token REQUEST/APPROVAL có hạn 300 giây, ràng buộc người/điểm/ca/nội dung/nguồn/context/plan bằng identity và hash. Aggregate quỹ không nằm trong claims. Core dùng null reader và không resolve financial DB adapter.

## Kết quả cuối cùng sau siết proof claim

Các artifact dưới đây nằm trong `backend/storage/logs/`. Tên bắt đầu bằng `b14-` là quy ước của runner dùng lại; nội dung là các ca B15 ghi trong bảng.

| Phạm vi | Kết quả | Artifact JUnit | SHA-256 |
| --- | --- | --- | --- |
| Main unit Math + domain + staged proof | 170 tests / 1.019 assertions, PASS | `b15-domain-staged-junit.xml` | `d074afd74ba7cbf23d0a8dcf24860b6f6c31df6935b8bbd0430a729cffcf6c99` |
| SourceIntegrity trên MySQL thật | 11 tests / 187 assertions, PASS | `b14-b15-integrity-final-junit.xml` | `ed14c4e0f903f73eb7a1fc3df7236d8807a22d420ee14cc746e632eb8ffee508` |
| Hai tiến trình thật | 13 tests / 550 assertions, PASS | `b14-b15-concurrency-final-junit.xml` | `19e2767839fc9b3ef6bb05838aa6df46437ba9287cbd48e6794209840466534f` |

Discovery đối chiếu toàn bộ test ID với JUnit: 170/11/13 ID duy nhất, không thiếu hoặc thừa, không failure/error/skip. Danh sách và metadata được lưu trong `b15-domain-staged-discovery.xml`, `b15-source-integrity-discovery.xml`, `b15-concurrency-discovery.xml` và `b15-source-chain-verification.json`. Pint các file thuộc phạm vi này PASS. PHPStan toàn bộ dự án do tác vụ tổng hợp chạy sau lúc freeze nguồn.

170 unit gồm 77 ca calculator, 80 ca domain/DTO/token/graph và 13 ca staged proof. Không cộng thêm 77/848 của calculator nháp hoặc 63/129 của domain nháp vào tổng này. Hai archive `.runtime/b15-draft` và `.runtime/b15-domain-draft` được kiểm lại với manifest: 0 byte mismatch; chúng phản ánh thời điểm freeze ban đầu, không đại diện cho mọi hardening đã ghép vào main sau đó.

## Những gì kiểm thử dữ liệu thật chứng minh

`SourceIntegrityTest` dùng B13 opening, B14 receipt và các action B15 thật. Bảy thay đổi SQL vẫn hợp DDL — hash root, factual request, posting-account evidence, after-manifest, payload/operation của claim và actor ledger — đều bị ba bộ đối soát phát hiện. Projection tài khoản/quỹ sai lệch được bộ đối soát tương ứng phát hiện, trong khi nguồn lịch sử vẫn giữ ý nghĩa riêng. Đọc và CLI giữ nguyên digest của mọi bảng.

Các ca tích hợp cũng xác minh sửa khách một phần rồi sửa tiền chỉ tác động phần được chọn, giữ nguyên khách còn lại và một nghĩa vụ hoàn lịch sử; chuỗi 0 → 0 → dương có parent revision cũ đúng beneficiary và chạy được khi native FK bật. Sự kiện tiền, phiếu gốc, snapshot bán và lịch sử kho giữ nguyên.

Kiểm tra chéo độc lập đã tái hiện ba lỗi payload lịch sử CREATE/APPROVE/REJECT bị đổi status trong khi giữ document_id (`b14-b15-historical-result-repro-junit.xml`). Sau khi dùng chung DTO allowlist, bộ ReviewRegression của tác vụ schema đã PASS 8/176. Đây là kiểm tra độc lập, không cộng vào ba hàng kết quả của tác vụ này.

## Hai tiến trình và giới hạn bằng chứng

13 ca gồm hai yêu cầu duyệt cùng base, replay cùng key, duyệt ↔ từ chối hai thứ tự, sửa ↔ thu nợ hai thứ tự, hai sửa khách ngược chiều, report snapshot xuyên thời điểm commit, sửa ↔ BeginStockCount hai thứ tự, thu hồi quyền ghi và vô hiệu hóa runtime tại barrier, cùng ca Site-FK lock upgrade.

Mỗi ca có hai PID và hai CONNECTION_ID khác nhau. Worker chạy native FK ON, không còn transaction hoặc report transaction sau kết thúc. Các nhánh thua không giữ claim/audit/outbox hoặc phát sinh tiền; chỉ có kết quả thắng và cả ba bộ đối soát sạch. Ca ngược chiều ghi nhận cùng thứ tự ID tài khoản trong SQL FOR UPDATE. BeginStockCount bị chặn bằng `SHIFT_CASH_CLOSE_REQUIRED`; không tạo kiểm kê tiền giả.

11 ca có contention thông thường quan sát trực tiếp `INSERT request_results` trong PROCESSLIST khi tiến trình còn lại giữ Site FOR UPDATE. Đây là chờ khóa FK trên Site; tập cuối không ghi nhận nhãn `SITE_FOR_UPDATE_WAIT` trực tiếp. Worker chỉ poll điều kiện DB; không dùng thời gian ngủ để chọn người thắng. Report dùng transaction `REPEATABLE READ`, `WITH CONSISTENT SNAPSHOT, READ ONLY`; ca preview giữ nguyên root/split/account trước commit, trong khi preview mới thấy kết quả sau commit.

Ca upgrade đồng bộ sau hai INSERT claim thật, rồi PDO quan sát lỗi server 1213 tại `SELECT sites FOR UPDATE`. Ở lần cuối, victim PID 23671, connection 9549, có hai lần claim; retry chạy lại toàn transaction rồi bị từ chối do source version đã thay đổi. Không có marker, entry hoặc nghĩa vụ hoàn trùng. Bằng chứng này chứng minh xử lý deadlock/retry; không khẳng định hệ thống không thể deadlock và không thay thế kiểm thử 1205.

Proof worker cuối có SHA-256 `88dd056aea87a7ed3281de3c469c8c0cd684bd43361cc08ea82819bc1455b3f7`. 13 dòng cuối của `.runtime/b14-commands-storage/logs/correction-concurrency.jsonl` ứng với lượt đầy đủ cuối, mode 0600; không có preview token hoặc credential. Configuration tạm và thư mục race được dọn hết. Không có worker còn sống tại lúc bàn giao.

## Lượt lỗi đã được thay thế

Lượt concurrency 13 ca ban đầu có 12 PASS và một ERROR ở fixture vô hiệu hóa runtime: fixture chỉ đặt `enabled=false` nhưng chưa xóa activation tuple mà CHECK M08 yêu cầu. Đã sửa fixture đầy đủ, chạy targeted 2/75 PASS rồi chạy lại đầy đủ. Không hạ constraint hoặc sửa Runner để né lỗi. Các lượt smoke, targeted và lượt đầy đủ trước hardening claim không được cộng vào kết quả cuối.
