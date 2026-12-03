# B15 — đối chiếu tiêu chí CRM/API

Ngày03/12/2026. Căn cứ [nghiệp vụ](../../PLAN_CRM_FLUTTER.md), [B15](../../PLAN_KY_THUAT_CRM_FLUTTER.md) và [hợp đồng](../b15-settlement-corrections-contract.md). Đây là phạm vi CRM/API local; Flutter, G-CRM và kích hoạt tiền thực chưa được nghiệm thu.

## Kết quả theo mã

| Mã | CRM/API | Bằng chứng trực tiếp |
|---|---|---|
| CN24 | DAT | `WorkflowTest::test_open_amount_approval_posts_only_the_net_debt_and_one_cash_projection_delta`: receipt300k→effective200k, nợ700k→800k, quỹ chỉ giảm100k, event/snapshot/kho gốc không đổi. `DecisionTest::test_only_one_pending_request_can_extend_a_source_revision_and_another_stale_request_can_be_rejected` và concurrency cùng base bảo vệ chỉ một revision kế tiếp. Atomicity22ca tiêm lỗi sau SQL thật chứng minh không ghi một phần. |
| CN31 | DAT | `WorkflowTest::test_customer_correction_uses_literal_cn31_cn32_balances_and_never_creates_a_cash_payout`, dataset `CN31 all valid`: khách đúng nợ1m→700k, khách sai700k→1m, tiền lịch sử300k không ghi lần hai. Concurrency ngược chiều kiểm thứ tự khóa account và stale loser. |
| CN32 | DAT | Cùng phương thức, dataset `CN32 refund source remains unpaid`: khách đúng100k→0, khách sai700k→1m, refund source/obligation200k, paid0/remaining200k. API `test_cn32_customer_correction_creates_unpaid_obligation_without_a_payout` kiểm DTO và ledger thật. Không ghi cash payout hoặc bù nợ điểm khác. |
| CN33 | DAT | `ApiTest::test_cn33_checkout_cannot_change_customer_in_preview_or_write`: preview và POST đều409 `CHECKOUT_CUSTOMER_CORRECTION_FORBIDDEN`, hash mọi bảng không đổi. Customer route không tách khách khỏi đơn CHECKOUT. |
| CN59 | DAT | Phần partial/legacy UNKNOWN đã đạt ở [B14](B14-acceptance-map-20261203.md). B15 bổ sung `AcceptanceTest::test_cn59_pending_revision_keeps_original_partial_checkout_and_latest_approved_state_after_debt_is_collected`: đơn400k/paid250k/credit150k, thu hết nợ cộng dồn; sửa đã duyệt paid200k rồi thu nợ phát sinh50k; yêu cầu tiếp theo190k còn PENDING. Sale/detail và correction/detail cùng giữ gốc250k, effective200k/source_version2, đề xuất190k không có `after`; account0 và đọc không mutation. |

## Artifact trực tiếp

Artifact nằm trong `backend/storage/logs/`; prefix `b14-` là runner được dùng lại, không đổi nội dung các lượt B14 lịch sử.

| Phạm vi | Kết quả | Artifact |
|---|---|---|
| Workflow/CN31/CN32 | 5/80 PASS | `b14-b15-workflow-initial-junit.xml` |
| Decisions/stale/CLOSED/retail | 6/64 PASS | `b14-b15-decisions-retail-fix-junit.xml` |
| API/query/CRM/account cùng hồi quy query/UI B14 | 35/1554 PASS | `b14-b15-api-ui-account-final-junit.xml` |
| CN59 nguyên bộ gốc/đã duyệt/đang chờ | 1/30 PASS | `b14-b15-cn59-acceptance-final-junit.xml` |
| Atomicity sau SQL thật | 22/489 PASS | `b14-b15-atomicity-junit.xml` |
| Full historical result DTO/privacy/current ACL | 8/176 PASS | `b14-b15-review-regression-final-junit.xml` |
| Hai process thật | 13/550 PASS | `b14-b15-concurrency-final-junit.xml` |
| Tamper persisted/reconcile hai chiều | 11/187 PASS | `b14-b15-integrity-final-junit.xml` |

Mỗi dòng PASS có0failure/error/skip. Các nhóm có test trùng nhau; không cộng các lượt riêng thành một lần suite rộng. Unit170/1019 và evidence nguồn/lock waits/1213 được ghi ở [source proof](B15-source-chain-and-reconciliation-20261203.md); thông báo15/155 ở [notifications](B15-notifications-20261203.md). Native và hồi quy cuối lấy từ [biên bản tổng hợp](B15-corrections-20261203.md).

Lượt CN59 đầu1ca ERROR6assertions dùng nhầm key `sale_id` trong kết quả command thay vì `document_id`. Chỉ sửa test; lượt cuối1/30đạt, artifact lỗi `b14-b15-cn59-acceptance-junit.xml` được giữ. Các lỗi và fix retail/privacy/result DTO có artifact trước/sau riêng, không đổi kết quả cũ thành PASS.

## Quyền và ranh giới còn lại

Preview/GET kiểm current permissions; khách lẻ có hồ sơ nhưng người đọc thiếu customers.view không được nhận customer/account/CUSTOMER-beneficiary IDs ở nhóm con. Scope ngoài điểm bị chặn trước khi đọc tiền. Lookup sau mất body dùng đúng claim của actor/operation/site, trả kết quả lịch sử tối thiểu; CREATE không biến thành kết quả APPROVE khi replay.

Nguồn CLOSED ở B15 là readiness fixture có ghi rõ trong source test, chưa thay workflow kiểm đếm/chốt/bàn giao B17. CN17 phải được kiểm lại bằng lệnh đóng quỹ thật. CN30/CN52/CN61 cùng CN11/CN14 chờ B17–B18; báo cáo tổng chưa được suy từ receipt/detail. B16 phải bổ sung source/proof/lock cho RETURN resolutions, payout và reservation trước khi mở chi, đồng thời chạy lại correction sau giảm nợ/chi hoàn/dành tiền. Không có phiếu chi hoặc intent công khai ở B15.
