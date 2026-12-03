# B17 — OpenAPI và đối chiếu HTTP

Ngày: 2026-12-03. Hợp đồng: `docs/openapi.yaml`, OpenAPI 3.1.0, API **0.17.0**. Phạm vi là hợp đồng và các HTTP mẫu có kiểm chứng; không thay thế toàn bộ nghiệm thu B17 hoặc bật vận hành tiền thật.

## Kết quả cuối

| Kiểm tra | Kết quả |
|---|---|
| OpenAPI specification validator | PASS, OpenAPI 3.1.0 |
| Local references / operation IDs / profile metadata | PASS, 5.273 references |
| Route bootstrap core, chặn mọi DB connector | 141 documented = 141 registered |
| Route bootstrap full, chặn mọi DB connector | 198 documented = 198 registered |
| Actual HTTP probe cuối | 1 test / 86 assertions, PASS |
| JSON Schema Draft 2020-12 + format checker trên HTTP mẫu | 98/98 PASS, 43 schemas |
| Schema phản ví dụ và enum/mapping verb | 27/27 bị từ chối đúng |
| `git diff --check -- docs/openapi.yaml` | PASS |

SHA-256 tài liệu cuối: `0224cd0ff28009dd1020642d33c94a3ebcdd4a63e9c3472fedbe7f87a946832d`.

## Phạm vi thay đổi

So với bản 0.16.0 chụp riêng tại `.runtime/b17-openapi-base.yaml`:

- Thêm **17 route patterns**, từ 156 lên 173 paths. Full từ 181 lên 198 HTTP operations; core giữ nguyên 141.
- Sửa mô tả/schema của 3 path sẵn có: `/request-results`, `/shifts/{shift}/counts`, `/shifts/{shift}/close`.
- Thêm 50 schemas, sửa 9 schemas; tổng 514. Các path/schema không thuộc tập thay đổi giữ nguyên nội dung ngữ nghĩa.
- Request-result registry giữ core41, full từ54 lên **68**: thêm 4 `cash.counts.*`, 7 `cash.handovers.*`, 3 `cash.fund-movements.*`. Kết quả từng operation là allowlist DTO tối thiểu, có operation discriminator, không trả manifest hoặc tổng quỹ.
- Dynamic route giữ đúng pattern Laravel `{verb}`. Enum path, body choices, mô tả và `x-request-schema-by-verb` / `x-result-schema-by-verb` chỉ rõ input/result của từng verb. `save/submit/return/approve`, `save/send`, và `release/receive/dispute/resolve` không được biến thành route patterns giả. Body union không tự biểu diễn được quan hệ với giá trị path parameter; mapping theo verb được ghi rõ và HTTP probe gửi đúng từng cặp.
- B07 Begin/Close bổ sung cash sidecars theo full profile; Begin trả đủ count ID/version/cutoff fingerprint. Close nhận cash count ID/version theo cặp và yêu cầu đúng APPROVED count khi STOCK_AND_CASH. Core/STOCK_ONLY không nhận cash fields; việc áp dụng phụ thuộc trạng thái server, được ghi rõ cùng `x-full-only-properties`.
- `CashSource` và schema chi tiết được bổ sung `HANDOVER_RECEIPT`. Chỉ NEXT_SHIFT thực nhận tạo nguồn; MANAGER và xử lý trách nhiệm bằng chứng từ không tạo nguồn cấp quỹ. Chi tiết bàn giao phân biệt nguồn chưa dùng và nguồn đã được dùng đúng một lần.
- `CashEvent` có `MID_SHIFT_REMITTANCE` / `CASH_FUND_MOVEMENT` và **signed_amount âm nghiêm ngặt**. Reservation/cancel và bàn giao sau đóng không tạo cash event. Count difference và correction delta cũng dùng signed schema, không ép thành tiền không âm.
- Count draft mới có `denominations=null`; sau lưu là list. Schema phản ánh dữ liệu thật. Dữ liệu người nhận chỉ được xem không có counted total/count graph/draft allocations của toàn quỹ; schema có điều kiện cấm các trường đó khi `permissions.full_view=false`.
- Bổ sung mô tả NT10 `cash-handover.sent/received/discrepancy/resolved`, quyền và typed source hiện hành.

Không sửa API hoặc hành vi ứng dụng để làm khớp schema.

## HTTP đã thực hiện

Private probe chạy Laravel HTTP kernel qua Sanctum/device middleware và controller thật, dùng dữ liệu do commands thật tạo trên MySQL 9.6 sandbox có native FK. DB/storage/cache riêng qua guard; không dùng DB phát triển. Không có response/resource giả tạo để thay kết quả HTTP.

1. Lập khoản dành nộp quỹ; full/receiver-only query; người nhận xem preview riêng, xác nhận thực nhận150000 từ khoản200000, same-key replay, query trạng thái POSTED. Session detail có đúng event `-150000`.
2. Lập khoản khác rồi hủy với xác nhận chưa giao; không cash event. Capture create/cancel DTO và query hiện hành.
3. GET ca chưa kiểm đếm trả null, Begin qua HTTP tạo paired count và cash sidecar; save340000/submit/return, query difference `-10000`, lưu lại350000 với denominations, submit/approve; chốt qua HTTP với cả stock count và cash count. Query count POSTED.
4. Create/save/send bàn giao; full và receiver-only list/detail/line. Người nhận thực nhận150000 từ dòng250000; replay; query phần còn thiếu. Dispute100000 rồi người có quyền ghi trách nhiệm100000; query paper resolution không coi số đó là actual receipt.
5. Release50000 từ RETAINED thành dòng MANAGER depth1; người nhận xác nhận50000, kết quả không có eligible cash source.
6. NEXT_SHIFT thực nhận150000 tạo source; HTTP source detail trước/sau sử dụng. Một phiên quỹ mới thực sự dùng source đó qua internal opening harness; HTTP cash session/handover detail chứng minh target use. Đây là kiểm chứng B17 source/use, **không phải nghiệm thu public opening/activation B19**.
7. GET `/request-results` ngay sau từng command, bao phủ đủ14 operation mới. Tra lại các kết quả create/save sau khi chứng từ đã đóng/nhận/tiêu thụ nguồn để kiểm chứng snapshot lịch sử không bị đổi theo trạng thái hiện hành.

Các raw samples có opaque preview tokens nên giữ riêng trong ignored log, mode0600; không chép payload/token/credential vào tài liệu này.

## Thử sai và kết quả được giữ

| Artifact | Kết quả / ý nghĩa |
|---|---|
| `b14-b17-openapi-http-first-junit.xml` | 1 error / 49 assertions; private probe dùng sai namespace `Periods` thay vì `Shifts` tại helper tạo kỳ tiếp theo. Chỉ sửa probe. |
| `b14-b17-openapi-http-second-junit.xml` | PASS1/61; 73 captured samples. |
| `b17-openapi-validation-first.json` | Formal spec PASS, 68/73 samples PASS; 5 lỗi schema do initial denominations null và flattened CashSourceDetail còn enum cũ. Sửa tài liệu. |
| `b17-openapi-validation-second.json` | PASS73/73 sau sửa schema. |
| `b14-b17-openapi-http-final-junit.xml` | PASS1/86; thêm actual immutable request-result lookups. Đây là lần cuối của cùng một private test ID, không cộng thành3 test khác nhau. |
| `b17-openapi-validation.json` | Final PASS98/98, format checker bật. |
| `b17-openapi-negative-validation.json` | Final27/27; kiểm identity injection, numeric/negative/overflow money, string version, receiver aggregate leak, pending/posted state, thiếu cash sidecar, MANAGER không source và negative typed remittance event. Đây là schema checks, không gọi là27 HTTP tests. |

Không có lần thử thất bại nào bị ghi thành PASS; các artifact cũ được giữ.

## Cách chạy và dấu vết

Các helper riêng, ngoài backend autoload/discovery:

```sh
.runtime/openapi-tools/bin/python .runtime/merge-b17-openapi.py
scripts/php.sh .runtime/verify-b17-openapi-probe.php concurrency full b17-openapi-http-final ../.runtime/B17OpenApiProbeTest.php
.runtime/openapi-tools/bin/python .runtime/validate-b17-openapi.py
.runtime/openapi-tools/bin/python .runtime/b17-openapi-negative-checks.py
scripts/php.sh scripts/check-openapi.php
.runtime/openapi-tools/bin/python .runtime/b17-openapi-manifest.py
```

Giữ nguyên B16 merge base/helpers/evidence. B17 base riêng SHA-256: `1e9184eccd26c7da8cc3f68fb8ae4c3c8fe7eb62ab31939e106ead0dbb4578e4`.

Ignored manifest đầy đủ `backend/storage/logs/b17-openapi-semantic-manifest.json` lưu **từng path/schema thay đổi**, semantic hash trước/sau, toàn bộ artifact/helper hashes và kết quả profile. SHA-256: `d4ac5dca7ec68528c606dc6a45c14f0351d8d599869d14002545027824a7b7f2`.

Các artifact kết quả nằm tại `backend/storage/logs/`. Final instance report SHA-256: `3c07caf40c3d29ab849982ab5956d4bdb087cd559756b51e66f9207544bd3f42`; negative report SHA-256: `b7d2eb006f1b4a8d533e8c0db0792e42677590670aab195dec33dde2445c9bd0`.
