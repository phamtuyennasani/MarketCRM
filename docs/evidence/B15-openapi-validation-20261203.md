# B15 — kiểm tra OpenAPI 0.15.0

Ngày: 2026-12-03. Phạm vi bằng chứng này là hợp đồng API và độ khớp route; không thay thế kiểm thử workflow, browser, concurrency hoặc nghiệm thu vận hành.

## Nguồn đã đối chiếu

- `backend/routes/payments-api.php`: 10 operations B15, chỉ profile `full`.
- `SettlementCorrectionsController`, `CorrectionHttpInput` và các DTO request/approval/rejection: path identity, allowlist, phiên bản, token và transport request key.
- `CorrectionPreviewPresentation`, `SettlementCorrectionQuery`, `PaymentReceiptQuery`, `SaleQuery`, `CustomerAccountQuery`: trường public, dữ liệu gốc/hiệu lực và nested redaction theo quyền hiện tại.
- `CorrectionCommandResult`, `CorrectionResults`, `CorrectionResultLookup`: minimal historical result và ba operation tra cứu mới.
- Producer/resolver thông báo B15: category `finance`, requested/posted/rejected; không đưa raw source payload vào public DTO.

`docs/openapi.yaml` giữ các contract core hiện có; thêm settlement-state, preview/lập yêu cầu sửa số tiền hoặc nhầm khách, danh sách/chi tiết, approval-preview/approve/reject. Phiếu thu chi tiết bắt buộc có `settlement`; chi tiết sale có trường này khi full, có receipt và có quyền đọc tiền. Account history tách tổng phiếu và phần phân bổ đúng khách, không tự gán toàn bộ phiếu cho từng khách.

Các trường customer/account/beneficiary, sale link và cash aggregate có điều kiện theo đúng quyền đọc riêng. Request không nhận raw manifests, effects hoặc route identities từ client. CREATE replay giữ PENDING_APPROVAL/version 1 kể cả nguồn đã được duyệt hoặc từ chối về sau. Nghĩa vụ B15 chưa chi và chưa dành tiền; payout/intents thuộc B16.

## Kết quả thực chạy

| Kiểm tra | Kết quả |
|---|---|
| Parse YAML, local references, operation ID duy nhất, profile metadata | PASS |
| Exact route equality core | 141 documented = 141 registered; không thiếu/thừa |
| Exact route equality full | 166 documented = 166 registered; không thiếu/thừa |
| Route export | Bootstrap riêng từng profile, private caches; database connectors bị chặn |
| Formal OpenAPI 3.1 (`openapi-spec-validator`) | PASS |
| `git diff --check -- docs/openapi.yaml` | PASS |

Tổng: 143 paths, 166 operations, 431 component schemas, 4.350 local references. Request-result operations: core 41/full 49. Mười operations B15 đều chỉ đăng ký ở profile full. Semantic comparison với bản 0.14.0 trước chỉnh xác nhận chỉ thay các path/schema đã được liệt kê trong private merge manifest; nội dung phần còn lại được giữ nguyên. Dùng diff `--histogram` hoặc `--minimal` để đọc phần thêm mới vì file có nhiều block schema giống nhau.

Lệnh kiểm tra structural/route:

```sh
scripts/php.sh scripts/check-openapi.php
```

Formal validation dùng runtime Python riêng trong `.runtime/openapi-tools`; không truy cập DB và không sử dụng migration để export routes. Không đọc/ghi `.env`, không migrate hoặc sửa dữ liệu CRM cho việc kiểm tra này.

Artifacts local, không chứa credentials hoặc SQL:

- `backend/storage/logs/b15-openapi-structural-validation.json`
- `backend/storage/logs/b15-openapi-formal-validation.json`

SHA-256 của `docs/openapi.yaml` đã kiểm: `945ee91830eba3c73bacadbb90d0460e50626c9714cdae0faee2e40f347b8027`.

Các kết quả trên chỉ chứng minh phiên bản tài liệu và route ở hash này. Không dùng bằng chứng này để đánh dấu B16/B17/B19, app Flutter, native push hoặc pilot đã hoàn tất.
