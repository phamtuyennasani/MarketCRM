# B15 — nguồn thông báo sửa phiếu thu

Ngày 03/12/2026. Phạm vi bằng chứng: producer/resolver/đăng ký category và test thông báo B15. **Chưa nghiệm thu action sửa phiếu, API/CRM, gate B15, native push hoặc Flutter.** Các action tạo/duyệt/từ chối được người điều phối triển khai riêng; test ở đây dùng workflow fixture vật lý, không gọi chúng là nghiệp vụ đã chạy.

## Source và quyền

Ba lớp mới tại `backend/app/Modules/Payments/Corrections/Notifications/`:

- `CorrectionNotifications::requested/posted/rejected(SettlementCorrection)` bắt buộc cùng transaction nghiệp vụ; ref chỉ có correction UUID và workflow version cố định1/2. Key SHA-256(type|id|transitionVersion), ghi lặp giữ nguyên snapshot recipients, không thêm người có quyền về sau.
- `CorrectionNotificationSource` đọc lại row thật, kiểm exact site/root/source revision, trạng thái/version workflow, POSTED posting marker và claim đúng operation/actor/site/document. Producer được nhận claim còn pending trong transaction của Runner; resolver lịch sử/dispatch yêu cầu claim đã hoàn tất. Create claim luôn thuộc requested_by; approve/reject claim thuộc đúng người quyết định.
- `CorrectionSourceResolver` yêu cầu payments.view+notifications.view và site assignment hiện tại. Yêu cầu chờ gửi nhóm có payments.correct. Kết quả gửi người yêu cầu và nhóm quản trị sửa phiếu, không gửi mọi người đọc tiền. Thu hồi payments.correct chặn thông báo yêu cầu; người yêu cầu vẫn đọc kết quả khi chỉ quyền write bị thu hồi nhưng quyền read còn đủ. Thu hồi read/site chặn chi tiết inbox hiện có.

`PaymentsServiceProvider::boot` chỉ đăng ký ba types và thêm category `finance` trong profile full; core giữ năm categories cũ, không đăng ký resolver tiền. Cờ runtime tiền tắt không xóa quyền đọc lịch sử. Có source revision mới làm yêu cầu cũ hết actionable/deliverable; thông báo kết quả lịch sử vẫn hợp lệ khi root tiến tiếp. Nội dung hiển thị cố định, không có money/debt/evidence/recipient/profile trong outbox ref hoặc nội dung; route cố định `/crm/settlement-corrections/{id}`. Push mặc định vẫn tắt, test bind FakePushGateway, không gửi mạng/email/push thật.

Operation đã chốt: `payments.settlement-corrections.create`, `.approve`, `.reject`. Requested version1; POSTED/REJECTED version2 là **workflow version**, độc lập source revision2/3/... . Việc cùng người lập và duyệt không bị cấm thêm. `refund.approve` do action yêu cầu khi thật sự tạo obligation, không được dùng thay payments.correct/read cho nhóm nhận thông báo.

## Kiểm thử

Lệnh từ gốc repository, private runner/credentials không đưa vào Git:

```text
scripts/php.sh .runtime/verify-b14.php ui full b15-notifications-source-final tests/Feature/Payments/Corrections/NotificationsTest.php
```

Runner B14 hiện có được tái sử dụng cho slot UI MySQL9.6/nativeFKON, storage/cache riêng; tên log có prefix `b14-b15` chỉ phản ánh tên runner, không phải cộng kết quả vào B14. Không sửa `.env` hoặc DB dev. Lượt cuối **15 ca / 155 assertions PASS**, 0 failure/error/skip, exit0; JUnit23.729117s/terminal23.732s.

Artifact: `backend/storage/logs/b14-b15-notifications-source-final-junit.xml`, SHA-256 `a0b592b38533d262caa7c0c479d7d26380f1b31f52dae0c753a0ef47e546fe3c`.

| Test/nhóm trong `tests/Feature/Payments/Corrections/NotificationsTest.php` | Bằng chứng |
|---|---|
| `test_finance_sources_register_only_for_full_and_core_resolves_without_financial_sql` | Registry/category full; core không đăng ký, trực tiếp resolve bị chặn trước SQL |
| `test_requested_snapshots_only_current_approvers_and_dedup_does_not_add_later_recipients` | Đúng quyền/site; không OR quyền duyệt thay read; refund.approve đơn lẻ không vào nhóm; ref/key chính xác, không lộ reason/evidence; snapshot recipients bất biến |
| `test_results_notify_requester_and_approvers_but_require_current_read_scope` ×2 | POSTED/REJECTED; requester mất write vẫn đọc kết quả; người đọc tiền chung không có inbox; revocation payments.view/site chặn detail404; kết quả resolved nhưng deliverable |
| `test_result_requires_the_exact_decision_claim_owner_operation_and_document` ×2 | Approve/reject bị giả actor, operation hoặc result_reference đều không xem/gửi được; khôi phục claim đúng thì hợp lệ |
| `test_completed_request_history_survives_later_source_revisions_while_stale_requests_stop_reminding` | Cùng root qua hai approval; source revision lên3 nhưng event workflow version2 cũ vẫn là lịch sử; pending request base cũ ngừng nhắc |
| `test_source_claim_identity_and_exact_reference_are_required_after_commit` ×5 | Create claim sai actor/op/site/document hoặc chưa finalize đều bị chặn sau commit |
| `test_wrong_site_extra_fields_and_noninteger_transition_versions_cannot_resolve` | Site khác, ref thừa field, version chuỗi hoặc sai version bị chặn; thu hồi quyền sửa không còn xem yêu cầu |
| `test_real_outbox_insert_rolls_back_with_its_physical_workflow_and_retry_creates_one_event` | Đã thấy INSERT outbox thật rồi ném fault; hash mọi bảng sau rollback bằng trước; thử lại còn đúng một event |
| `test_producer_refuses_execution_outside_a_transaction` | Không cho phát producer ngoài transaction nghiệp vụ |

Fixture receipt/nợ/quỹ nguồn B14 được tạo qua actions thật; các root/header/marker/claim correction chỉ là **fixture workflow vật lý FK/CHECK ON**, giữ rõ ranh giới chưa có proof tiền/chain/action. Không tắt FK hoặc đổi guard để tạo fixture. Sau khi root nối actions thật phải kiểm thêm outbox trong action TX và fault/replay thực, không dùng15ca này thay toàn B15. POSTED producer phải được gọi sau khi marker và root tip đã ghi.

## Kiểm tĩnh và lịch sử lượt chạy

Scoped PHPStan level7 cho ba lớp notifications/provider/config: **PASS0** với `--memory-limit=1G`; Pint và `git diff --check` đạt. Lượt PHPStan đầu dừng vì CLI128MiB, không tính PASS. Lượt kế tiếp phát hiện guard `is_array` trên property đã được PHPDoc xác định list; producer đọc decoded attribute qua `getAttribute` rồi kiểm runtime như các producer hiện có, không thêm ignore/baseline/cast. Chạy lại scoped PHPStan0 và đủ15ca trên source cuối như trên.

Các lượt trước giữ riêng: `b14-b15-notifications-junit.xml`13/133 và `b14-b15-notifications-final-junit.xml`15/155. Không cộng rerun thành số ca duy nhất. Ba source notification SHA-256 của bản cuối:

| File | SHA-256 |
|---|---|
| `CorrectionNotificationSource.php` | `6b7ea02ca98588f1e3bc726f3b58d9e2a01e76365fff8562ac65bb15c9e2c386` |
| `CorrectionNotifications.php` | `98a1ba5bf9a339b4c2096d76c19bd8d206a520aa2e802f42d92800ab1f27c2c7` |
| `CorrectionSourceResolver.php` | `5e0ef4235504bc0186f1c07cf9b98ab5e839f1a723f51c08f428ff88ebb5a44d` |

Provider có phần bindings do agent domain sở hữu cùng file; bằng chứng này chỉ ghi phần boot đăng ký thông báo, không chứng nhận toàn bộ bindings hoặc routes tương lai. API/resource/query/Livewire/OpenAPI còn chuẩn bị riêng trong `.runtime/b15-api-draft`, ngoài autoload; strict adapter mới qua lint/Pint, chưa chạy DB/API test, chưa đăng ký endpoint.
