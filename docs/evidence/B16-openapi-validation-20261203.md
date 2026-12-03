# B16 — kiểm tra OpenAPI0.16.0

Ngày03/12/2026. Hợp đồng API được đối chiếu với route, HTTP adapter/DTO, query/presenter, minimal historical results và nguồn B15 hiện hành. Đây là bằng chứng hợp đồng; không thay toàn bộ kiểm thử nghiệp vụ hoặc thiết bị.

## Phạm vi thay đổi

Thêm15operations full-only: đăng ký rõ nguồn RETURN/VOID cũ, danh sách/chi tiết quyết định, preview/duyệt F/C, danh sách/chi tiết nghĩa vụ, preview/tạo intent và xem/xác nhận/hủy lần giao tiền. Path identities không được nhận lại trong body. Request key là transport; payload lịch sử không chứa preview_token. Mọi tiền là chuỗi nguyên, version là integer, text bị giới hạn cả ký tự và byte UTF-8.

Các public DTO tách trạng thái lúc tạo và tiến độ paid/reserved/remaining hiện tại. Nghĩa vụ CORRECTION B15 được ghép current sidecar mà không sửa manifest/fingerprint creation. Sale detail có map `RETURN|UUID`/`VOID|UUID`, giữ checkout gốc. `quantities` lấy từ stock prefix đã chứng minh và chỉ hiện khi có sales.view; `evidence_receipts` chỉ hiện với customers.view, giữ revision đã dùng làm chứng cứ. Không công khai raw manifest, claim, hash hoặc tổng quỹ qua refund DTO.

Review nguồn đã sửa ba điểm trước khi chốt: obligation.source không bắt buộc hai typed IDs nội bộ không có trong historical projection; cash event payout chấp nhận số âm và bắt buộc nguồn REFUND_PAYOUT; registration GET nêu rõ quyền sales.view. RETURN_DEBT_CANCEL chỉ cho số âm. CREATE/replay/terminal alias giữ result lịch sử tối thiểu, không sinh lần chi mới.

## Kết quả thực chạy

| Kiểm tra | Kết quả |
|---|---|
| YAML, local references, operation IDs và profile metadata | PASS |
| Exact routes core, bootstrap chặn mọi DB connector | 141 documented =141 registered |
| Exact routes full, bootstrap chặn mọi DB connector | 181 documented =181 registered |
| Formal OpenAPI3.1, openapi-spec-validator | PASS |
| Request/response thật qua HTTP, JSON Schema2020-12 + format checker | 26mẫu/20schema,0lỗi |
| Actual cash payout âm và ba biến thể contract sai | Chấp nhận actual âm; từ chối dương,0và sai source_type |
| git diff --check | PASS |

Tổng156paths,181operations,464component schemas,4786local references. Request-result operations core41/full54. Semantic round-trip so sánh bản0.15 trước chỉnh xác nhận chỉ các path/schema được liệt kê trong private merge manifest thay đổi (14path groups/42schemas, có cả phần mới và phần mở rộng).

Probe HTTP dùng synthetic fixture từ action thật trong sandbox MySQL9.6.0/native FK ON: RETURN→duyệt→dành100000→actual60000→hủy lần dành65000; đọc lại sau terminal và dưới người chỉ có payments.view. Lượt probe cuối1/30 PASS cùng năm đối soát. Có capture quỹ thật chứa event−60000. Payload được lưu private0600, không đưa token/synthetic customer data vào tài liệu; hash sample `06c721499dca45e1e9125b3652a6fdaad3e56c1d4c195965b448d2c06869abae`. Probe bổ sung không nằm trong repository test discovery và không cộng vào số ca hồi quy toàn dự án. Lượt đầu25mẫu/19schema cũng đạt; lượt cuối mở rộng cash detail, không ghi đè artifact cũ.

26mẫu không bao phủ mọi tổ hợp hoặc mọi endpoint mới, ví dụ POST đăng ký nguồn cũ được kiểm trong API/workflow riêng. Các mẫu sai số tiền/source ở bảng là kiểm JSON Schema offline; không gọi chúng là thử server ghi sai tiền. PHP/HTTP tests kiểm validation và quyền riêng.

Lệnh structural: `scripts/php.sh scripts/check-openapi.php`. Formal/JSON Schema dùng Python runtime riêng tại `.runtime/openapi-tools`, không đọc `.env` hoặc dùng database dev. Artifacts trong `backend/storage/logs/`:

- `b16-openapi-structural-validation.json`
- `b16-openapi-formal-validation.json`
- `b14-b16-openapi-actual-final-contract-junit.xml`
- `b16-openapi-actual-final-contract-validation.json`
- `b16-openapi-negative-cash-validation.json`

SHA256 của `docs/openapi.yaml` đã kiểm: `1e9184eccd26c7da8cc3f68fb8ae4c3c8fe7eb62ab31939e106ead0dbb4578e4`. B17 closing, B18 báo cáo tổng, B19 activation/handoff và Flutter/push/native thiết bị còn các bước riêng.
