# Nền lệnh dùng chung B02

API controller và Livewire component gọi cùng action PHP. Action xác thực tài khoản/thiết bị, chuẩn hóa decimal và tạo `CommandContext` từ actor/site do server xác định. Quyền xem kết quả hiện tại áp dụng khi replay; quyền ghi và điều kiện nghiệp vụ mới được kiểm trong handler. Không lấy actor ID tùy ý từ payload. `CommandRunner` sở hữu transaction ngoài cùng; không bọc nó trong `DB::transaction()` khác.

## Quy tắc thực thi

`CommandRunner::run($context, $payload, $handler, $authorizeResult)` trả array kết quả. Payload hash bao gồm site và toàn bộ dữ liệu đã chuẩn hóa. Object keys được sắp xếp đệ quy, list giữ thứ tự; không tự biến chuỗi decimal khác nhau thành cùng giá trị. Action chuẩn hóa bằng Quantity/UnitPrice/Money trước khi hash. Float/object bị từ chối.

Nếu `site_id` đến từ body hoặc đường dẫn và được dùng trong `CommandContext`, DTO/action kiểm `uuid` cùng `exists:sites,id` trước khi gọi runner. UUID đúng định dạng nhưng không tồn tại phải trả 422 theo trường `site_id`, tránh lỗi FK khi runner chiếm mã trong `request_results`. Đây chỉ là kiểm tra tham chiếu: quyền ghi, điểm hoạt động/READY, trạng thái ca và phiên bản vẫn kiểm trong handler sau bước replay. Không đưa các điều kiện vận hành vào rule `exists`, vì kết quả đã ghi phải tra lại được khi điểm ngừng hoạt động hoặc ca đã đóng. Site lấy từ chứng từ nguồn có FK thì phải đọc được chứng từ nguồn trước khi dựng context.

Kết quả đã commit được tra trước điều kiện nghiệp vụ mới. Replay kiểm actor/site/hash và callback quyền xem hiện tại; callback phải ném `AuthorizationException` khi không được phép. Không tính lại đơn theo trạng thái ca hiện tại để thay kết quả cũ. Kết quả phải có `document_id`; action cung cấp các trường trạng thái, ca/kỳ, thời điểm và dữ liệu đúng quyền của module.

Với key mới, runner chiếm `request_results_operation_key_unique`, chạy handler, kiểm quyền kết quả, lưu result và audit cùng transaction. Handler giữ thứ tự khóa ở plan kỹ thuật; mọi ghi ledger/balance/outbox nằm trong transaction này. Không gửi email/push/HTTP hay tác động bên ngoài có thể lặp trong handler; thông báo đi qua outbox B03.

- 1062 chỉ replay khi lỗi xảy ra lúc chiếm đúng constraint của request key. Trùng business unique phải trả lỗi theo module.
- 1205/1213 thoát toàn transaction, rollback cả ghi trước timeout và retry transaction mới; tối đa tổng 3 lần, có jitter. Không tiếp tục transaction đang lỗi.
- Tranh key chưa xong trả 202 `REQUEST_IN_PROGRESS`; giữ nguyên key khi chờ/tra lại.
- Hết retry nghiệp vụ trả 503 `COMMAND_RETRY_EXHAUSTED`. Mất kết nối không tự chạy lại handler khi chưa biết commit thành công hay chưa; gửi lại cùng key để tra/replay.
- Không giữ kết quả thành công/audit nếu handler hoặc quyền kết quả lỗi. Thành công/replay đều chỉ có một audit `command.completed` trong DB cho lần ghi.

`AuditWriter` chỉ ghi khi đã có transaction, lọc secret/phone/email/address đệ quy. Logger có operation/key/actor/site trong phạm vi lệnh, ghi sự kiện `command.completed`/`command.failed` và dọn context trong `finally`. Log sink lọc hai pha: che field/context trước nội suy placeholder, rồi lọc lại message/context sau nội suy. Lọc Bearer/token/email trong chuỗi và bỏ cả prefix lẫn SQL/binding của lỗi database; giữ SQLSTATE, errno và mã tra cứu an toàn. Không đưa toàn request hoặc thông tin khách vào message tự do.

## Số học và thời gian

Quantity(18,3), UnitPrice(18,4), Money(20,0) immutable và chỉ nhận chuỗi decimal thường; từ chối float, exponent, dấu phẩy, vượt precision/range. Signed values phục vụ ledger; giới hạn không âm/khác 0 kiểm tại action. API/Resource luôn truyền chúng bằng chuỗi.

`UnitPrice::amountFor(Quantity)` giữ DECIMAL(38,7). `Money::fromRoundedDecimal()` mới thực hiện HALF_UP rõ ràng ở tổng nhóm; không làm tròn mỗi lô trước khi phân bổ. `Clock` được bind SystemClock UTC; test thay instance bằng clock cố định. `BusinessCalendar` tính ngày riêng theo `crm.business_timezone`, không đổi timezone lưu DB.

## HTTP và kiểm thử

`ApiResponse::command` dùng metadata context do server cung cấp; `ApiResponse::paginated` dùng PageParameters đã validate, filters đã kiểm quyền và as_of UTC microseconds. Lỗi API có code/message/details/request_id; validation theo trường, 202 có Retry-After. Health giữ response tối thiểu riêng. Xem [OpenAPI nền](openapi.yaml). Các route `_contract` chỉ được đăng ký trong test, không tồn tại trên ứng dụng thật.

B03 Catalog và upload ảnh nhận `Idempotency-Key` header hoặc `request_key` trong body JSON/multipart. Nếu gửi cả hai phải cùng chuỗi chính xác; header-only/body-only replay chung context và payload. Key phải là chuỗi ASCII in được, không whitespace, dài1–128 ký tự; missing/empty/null/array/bool/number, multi-value header hoặc mismatch trả422 tại request_key. Query request_key không phải transport hợp lệ. IdentityAdministration nhận key từ Livewire/action. Các lệnh quản trị site/user/role kiểm version và unique trong handler, nên replay được tra trước điều kiện phiên bản/mã duy nhất hiện tại. Quyền xem kết quả vẫn phải hợp lệ khi replay; không lấy snapshot quyền lúc ghi làm quyền hiện tại.

Mọi helper thuộc transaction lệnh, gồm User update và thu hồi phiên/token/push binding, tham gia transaction đang có thay vì mở transaction/savepoint mới. Chỉ helper gọi độc lập tại level0 mới tự mở transaction nguyên tử. Laravel chuyển lỗi concurrency xảy ra ở transaction level>1 thành DeadlockException, có thể khiến runner không nhận MySQL QueryException1205/1213 để thử lại toàn lệnh. Không bắt lỗi giữa action rồi tiếp tục ghi trong transaction đã lỗi; để lỗi thoát về runner sở hữu outer transaction.

Trong `backend/`:

```sh
../scripts/php.sh artisan test --testsuite=Unit,Core
../scripts/php.sh artisan test --testsuite=CoreConcurrency
CRM_SCHEMA_PROFILE=full ../scripts/php.sh artisan test --testsuite=CoreConcurrency
```

Core Feature của runner dùng DatabaseMigrations/fixture đã commit, không dùng outer transaction của RefreshDatabase. Harness concurrency mở hai PHP process, mỗi process bootstrap Laravel/MySQL độc lập, barrier có timeout/run ID và config tạm riêng 0600. Cạnh tranh key phải quan sát INSERT thật đang chờ trong MySQL; deadlock/timeout phải ghi nhận mã 1213/1205 thật. Fixture được dọn; không chạy đồng thời suite khác reset cùng DB test. Profile core/full được truyền nguyên tới worker, không ép full thành core.

## Tra cứu kết quả B07–B09

`GET /api/v1/request-results` đăng ký **31 operation**: bảy Purchasing, `sales.post`, chín lệnh chứng từ/kiểm kê B07, ba upload ảnh kho, bốn lệnh B08 và bảy lệnh điều chuyển B09. Query bắt buộc `operation`, `request_key`, `site_id`; field hoặc operation lạ422. Lookup kiểm chủ lệnh/actor, đúng site scope và quyền đọc nguồn hiện tại. Không dùng model/actor do client chỉ định. Không tìm thấy kết quả404 là chưa xác định, phải giữ key và payload để tra lại hoặc gửi lại cùng lệnh; không kết luận rằng lệnh chưa commit. Lệnh còn chạy trả202 `REQUEST_IN_PROGRESS` và `Retry-After: 1`.

B07 dùng `inventory.condition-change.post`, `inventory.waste.post`, `inventory.stock-count.begin/save/submit/approve/return/cancel`, `shifts.close`; ảnh dùng `inventory.waste-image.store`, `inventory.stock-count-image.store`, `inventory.stock-condition-image.store`. Close trả `document_id` của snapshot và `shift_id` riêng. Replay/read của chứng từ kho cần `stock.view` cùng `shifts.view`; upload result đi qua private image policy hiện tại. Không trả source manifest hoặc giá vốn trong command result.

B08 thêm `sales.void`, `sales.return.receive`, `sales.price-correction.post`, `sales.sale-return-image.store`. Đảo/trả/đổi giá đọc theo current `sales.view` tại điểm bán gốc; ảnh trả hàng dùng private image policy hiện tại. Snapshot kết quả không được tính lại theo giá, số đã trả hoặc ca hiện tại.

B09 thêm `transfers.create`, `transfers.update`, `transfers.cancel`, `transfers.dispatch`, `transfers.receipt.post`, `transfers.inspection.complete`, `transfers.transit-waste.post`. Scope lookup của create/update/cancel/dispatch là nguồn; receipt/inspection là đích; transit-waste là `responsibility_site_id`. Phải là chủ lệnh và có current `transfers.view` tại ít nhất một đầu của đúng phiếu đang được phân công; không đòi quyền ghi hoặc cả hai đầu. Lookup xác thực chứng từ/loại/điểm nguồn thật rồi trả allowlist kết quả gốc, không raw result_payload.

Dispatch/receipt/waste mới cần `version`, `expected_shift_id` và `preview_token` cùng payload đã xem; standalone inspection dùng `version`, `expected_shift_id`, `reason`, không token. Preview không chiếm request key. Replay cùng key/payload được xét trước điều kiện version/ca/trạng thái/token hiện tại; kể cả phiếu đã COMPLETED hoặc token hết hạn vẫn trả snapshot nếu còn quyền đọc. `receipt_ref` là business unique theo phiếu: key mới dùng lại ref trả409 `TRANSFER_RECEIPT_REF_CONFLICT` kèm `details.document_id`; không replay bằng ref và không tạo thêm lần cân.
