# Bàn giao API CRM cho ứng dụng

**Trạng thái hợp đồng backend ngày 05/12/2026:**
- Tác nghiệp tại sạp thực hiện qua Flutter mobile dùng `/api/v1/*` (`Authorization: Bearer` + `AuthDevice`).
- CRM web mới (Vue.js SPA) kết nối qua **REST JSON API thuần `/api/office/v1/*`** với xác thực **Sanctum SPA Cookie + CSRF** (`web` guard session, tách biệt hoàn toàn khỏi `/api/v1/*`), đã gỡ bỏ hoàn toàn giao diện Livewire/Blade/Fortify legacy. Xem mục **CRM Vue SPA API (`/api/office/v1/*`)** bên dưới.
- Toàn bộ lệnh ghi điều chuyển hàng giữa các sạp bị chặn vĩnh viễn (`410 INTER_SITE_TRANSFER_DISABLED`); chỉ giữ tra cứu lịch sử chỉ đọc. Trả hàng khách áp dụng quy tắc **cấn nợ trước (`C = min(R, D)`, `F = R - C`)** tại quầy không đợi Admin duyệt thường lệ. Flutter B20–B25 chưa triển khai.

API mobile `/api/v1/*`, OpenAPI **0.20.0**: [openapi.yaml](openapi.yaml) (210 operation). API CRM Vue SPA `/api/office/v1/*`, OpenAPI **1.1.0**: [office-openapi.yaml](office-openapi.yaml) (177 operation sau khi loại lệnh đóng ca và ghi nguồn quỹ khỏi kênh Office). Schema dùng chung của Office tham chiếu tệp cục bộ `openapi.yaml`; kiểm tra cấu trúc, tham chiếu và độ phủ route qua `scripts/check-openapi.php`. Kết quả của revision đang sửa được ghi riêng tại [tiến độ](implementation-progress.md) và checklist ALIGN; [B19/G-CRM DAT local](evidence/B19-crm-acceptance-20261203.md) là bằng chứng lịch sử ngày 03/12. Tài liệu này mô tả backend đã có; giao diện Vue, cache/SDK push và kiểm chứng native Android/iPhone/iPad thuộc các bước client chưa triển khai.

## Môi trường và dữ liệu thử B19 đã quan sát (lịch sử)

Native B19 chạy tại **http://127.0.0.1:8014**, HTTP process `CRM_PAYMENTS_ENABLED=true`, PHP8.4.27/MySQL9.6 native FK ON. Đây là HTTP server và database test tạm do harness sở hữu, được dừng/dọn sau lượt chạy; không phải staging đang mở cho máy/thiết bị khác. Trên máy khác lấy URL từ cấu hình của môi trường được dựng, không hardcode loopback hoặc đường dẫn máy người viết vào app.

[Metadata không chứa secret](evidence/assets/B19-native-environment.json) giữ nguồn/version/entrypoint và lượt native positive1/58 PASS. Hai điểm ở lượt đó:

| Điểm/actor | Định danh thực của fixture |
|---|---|
| Điểm chuyển sổ | `01a23ac6-bf4f-7a87-9342-5d681888cd1c` |
| Điểm khác chưa chuyển | `01a23ac6-c164-737c-908a-625936928993` |
| Quản lý được phân công | `khuyen10@example.com`, user `01a23ac6-bf4b-7c39-997a-dedcbc4d0e4a` |
| Người giao tiền vật lý | `thoi.trinh@example.org`, user `01a23ac6-c162-7595-8b5e-a1538aa2935d`; assignment không tự cấp quyền vận hành |

UUID/email trên là dữ liệu tổng hợp của **một lần chạy**, không dùng làm seed cố định. Lượt tiếp sinh ID mới; client lấy sites/permissions và context từ API. Secret của lượt đã quan sát nằm tại file local bị gitignore `.runtime/b19-native-handoff/verified-select-exit-fixture.json`, mode0600, theo metadata. Chỉ người có quyền trên máy thử được lấy trực tiếp; không chép mật khẩu/token/APP_KEY/config DB vào tài liệu, Git hoặc URL. Tài khoản có thể đã bị teardown; các định danh này không dùng để đăng nhập hoặc làm fixture cho revision hiện hành.

Các entrypoint browser Livewire và runner browser dùng trong B19 đã được gỡ cùng UI legacy ở revision `e555168`; không dùng chúng làm hướng dẫn chạy hiện hành. [Bằng chứng cutover hai điểm](evidence/B19-cutover-source-and-concurrency-20261203.md) và metadata ở trên lưu điều kiện của các lượt lịch sử, không chứng minh Vue SPA hoặc revision hiện tại. [Fixture backup B19](../scripts/backup/fixture.php) và [runbook lịch sử](backup-restore-cli.md) còn phụ thuộc các writer legacy/điều chuyển đã thu hồi hoặc chặn; công cụ này chưa được nghiệm thu ở revision hiện hành và không dùng để tạo fixture hiện hành. Không chạy lại theo bằng chứng B19 hoặc nới production/backup guard để khôi phục luồng cũ. Chuẩn bị backend API trên máy khác theo [operations](operations.md), dùng database/account test biệt lập, PHP8.4 và lockfiles; fixture và bộ kiểm chứng UI mới cần được xác minh riêng khi triển khai Vue.

## Xác thực, quyền và hạn đọc

`POST /auth/login` nhận `username`, `password`, `device_name` và `platform`. Giá trị platform gồm `android`, `ios`, `ipados`. Username được chuẩn hóa chữ thường và bỏ khoảng trắng đầu cuối, dài từ 1 đến 64 ký tự, bắt đầu bằng chữ ASCII hoặc số và dùng `a-z`, `0-9`, dấu chấm, gạch dưới, gạch ngang. Client cũ có thể gửi `email` thay cho `username`. Gửi đồng thời cả hai trường trả lỗi validation.

Đăng nhập thành công trả 201, cấp opaque Bearer token, UUID thiết bị từ server, user gồm `username`, sites, permissions, `server_time` và `offline_read_until`. Không coi token là JWT hoặc nhận actor/quyền từ client. Office dùng session cookie + CSRF; Fortify/UI legacy đã gỡ. API mobile dùng PAT gắn AuthDevice và từ chối cookie/transient token. Tài khoản bật 2FA không dùng API password login hiện hành.

Gửi `Authorization: Bearer …`, `Accept: application/json`; JSON ghi dùng Content-Type phù hợp. Nếu gửi `X-Device-ID` phải khớp thiết bị token. GET `/me` trả `data` user cùng device/sites/permissions hiện tại và cấp lại hạn đọc sau xác thực. GET `/sites`, `/me/permissions` đọc phạm vi riêng. Tên role không tạo quyền ngầm; assignment điểm và quyền nguồn được kiểm lại khi đọc/ghi/replay/tải ảnh/CSV.

`offline_read_until=min(server_time+TTL, persisted PAT expiry, device expiry)`, UTC6. TTL `CRM_OFFLINE_READ_TTL_MINUTES` mặc định480,0–1440;0 khóa đọc cache ngay. Chỉ login/GET `/me` online thành công cấp lại hạn; response private/no-store. Cache phải tách theo user/device/site, giữ đúng các trường được phép đọc, mã hóa dữ liệu/nháp và khóa ngoài SQLite. Client dùng thời gian trôi đơn điệu, không tự tăng hạn bằng đồng hồ máy; hết hạn/reboot/đổi đồng hồ không chứng minh được thì khóa đọc. Nối mạng kiểm phiên/quyền trước đọc lại hoặc gửi nháp. [Kiểm backend lease](evidence/B19-offline-read-lease-20261203.md); chưa kiểm cách app thực hiện.

Logout chỉ thu hồi thiết bị hiện tại; DELETE `/auth/devices/{id}` chỉ chính chủ. Khóa tài khoản/đổi mật khẩu/giảm quyền hoặc phân công qua quản trị thu hồi phiên theo hợp đồng. App dọn cache/khóa nháp đúng chủ khi đổi tài khoản; không chuyển lệnh chờ của A sang B.

## Kiểu dữ liệu và xử lý lệnh

Tiền đồng, giá/kg, kg và sequence dùng **chuỗi decimal/integer theo từng schema**, không JSON float. Không ép null thành0: giá chưa biết, nợ NOT_INITIALIZED và available cash không khả dụng là trạng thái khác số0. Timestamp UTC có6microseconds ở DTO mới; kỳ kinh doanh độc lập ngày lịch, múi giờ hiển thị Asia/Ho_Chi_Minh. Bộ lọc thời gian theo cận đã quy định trong schema, không tự đổi end-exclusive thành ngày bao gồm.

Phân trang theo schema từng endpoint: các danh sách nghiệp vụ dùng `page/per_page` (thường mặc định1/25, tối đa100), có `data/pagination/filters/as_of` theo hợp đồng riêng. Inbox `/notifications` dùng `cursor/next_cursor`, `through_sequence` và watermark; `per_page` chỉ giới hạn số dòng, không dùng `page`. `/sites` và `/me/permissions` trả `data`, không bọc paginator chung. Không trộn các trang của hai `as_of` hoặc watermark thành một snapshot đã đối chiếu. Chỉ gửi field allowlist; lấy version/fingerprint/token preview từ lần đọc/xem lại hiện tại.

Lệnh ghi gửi `Idempotency-Key` hoặc body `request_key`; có cả hai phải khớp chính xác. Giữ operation/key/payload/token và chủ sở hữu từ lúc người dùng xem lại. Không đổi key khi timeout/mất body. GET `/request-results` dùng operation/request_key/site_id cùng owner:

| Kết quả | Cách xử lý |
|---|---|
|200 đã commit|Dùng snapshot kết quả đã ghi sổ; các field trạng thái hiện tại bổ sung theo schema được đọc lại theo quyền hiện hành. Đọc GET chứng từ/quỹ khi cần chi tiết hiện tại|
|202 `REQUEST_IN_PROGRESS`|Giữ key/input, theo Retry-After rồi tra lại; không ghi lệnh mới|
|404 chưa tìm thấy/không xác định được kết quả hợp lệ|Không kết luận chắc chưa ghi; giữ key/input để tra hoặc retry đúng yêu cầu khi có quyền|
|409 payload/key conflict|Không sửa payload rồi gửi cùng key; đối chiếu lệnh gốc trước|
|409 stale version/fingerprint/token hết hạn đã rollback rõ|Giữ nháp, người dùng chủ động đọc/xem lại/xác nhận mới|
|401/403|Kiểm phiên/quyền hiện tại, khóa dữ liệu tương ứng; không đổi owner của pending command|
|422|Hiển thị `details.errors`, giữ nội dung để sửa và xem lại|

Lỗi chung có code/message/details/request_id; ghi `X-Request-ID` cùng operation/key/site vào log client đã loại secret. Không log token, payload push nhạy cảm, dữ liệu khách/quỹ hoặc manifest nội bộ. Các mã cụ thể ở OpenAPI/source; không suy mọi lỗi409 đều cho phép tự preview/retry.

Riêng phiếu trả, `financial_status` kho và `settlement.status`/cách chia C–F trong kết quả lệnh là snapshot bất biến tại lúc ghi sổ. Field `effective_financial_status` bổ sung trên POST, replay, recovery, list và detail là trạng thái tài chính hiện tại đã kiểm chứng, chỉ trả khi còn `payments.view`; field này có thể thay đổi sau mỗi lần chi thực tế mà không viết lại claim gốc. Replay/recovery kiểm quyền hiện tại và ẩn `settlement.recipient_reference` khi mất `customers.view`.

## Luồng tích hợp minh họa

1. Đăng nhập, GET `/me`, đọc `single_site_required`/`assigned_site_id`: nhân viên tác nghiệp dùng đúng sạp được phân công; tài khoản quản lý lọc theo phạm vi sites được phép. Tải ca hiện tại/kỳ và context. Mọi module dùng schema chung; mode của mỗi ca do server lưu, không lấy mode từ cấu hình app.
2. Schema kho/tiền thống nhất giữ mode từng ca `STOCK_ONLY` hoặc `STOCK_AND_CASH`; đọc và tác nghiệp theo trạng thái/kỳ do server trả. Mọi lệnh ghi điều chuyển liên sạp đã đóng với `410 INTER_SITE_TRANSFER_DISABLED`; lịch sử cũ chỉ đọc.
3. Chuyển sổ: POST `/receivable-cutovers` → freeze đúng ca/snapshot/version → POST `/opening-receivables` xác nhận0/dương → activate kỳ sau. Operations `payments.cutover.prepare|freeze|activate` có replay/lookup. Không tự suy nợ từ đơn legacy; UNKNOWN_PRE_CUTOVER giữ rõ nguồn chưa biết.
4. GET `/shifts/opening-context?site_id=…`. BLOCKED hiển thị blocked_reason, không fallback STOCK_ONLY. CASH cần opening kể cả0; POST `/shifts/open` ghi ca/quỹ nguyên tử. Tập UUID nguồn là set canonical; đổi thứ tự không tạo lệnh khác. CASH result nested `cash_session`; version ngoài của ca, bên trong của quỹ. Lookup trả initial cash prefix, không thay bằng số dư sau cấp quỹ.
5. Bán preview→review→POST. Khách lẻ trả đủ; khách sỉ account READY. NOT_INITIALIZED khác READY0. Thu độc lập tạo phiếu/phân bổ riêng; đọc snapshot lúc mua và settlement hiện tại riêng, không viết lại đơn gốc.
6. Sửa phiếu/nhầm khách bằng correction có review/duyệt và nguồn. Trả hàng mới dùng `DEBT_FIRST`: preview/xác nhận ghi nhận trả và cấn nợ nguyên tử, phần dư tạo nghĩa vụ hoàn; không đợi Admin duyệt thường lệ và không tự xác nhận tiền đã chi. Hồ sơ `LEGACY_MANUAL_SPLIT` cũ giữ luồng duyệt riêng, không áp dụng ngược quy tắc mới. Payout intent dành quỹ, actual confirmation mới chi, hủy giải phóng phần dành. Đọc remaining/reserved/available riêng, không trừ lặp.
7. COUNTING khóa cả kho/tiền tại cùng mốc. Duyệt/chốt giữ ORIGINAL; EFFECTIVE có overlay được chứng minh. Bàn giao NEXT_SHIFT thực nhận mới cấp nguồn; giấy bàn giao/giao quản lý/tranh chấp chưa giải quyết không tự cấp quỹ. Các lệnh điều chuyển/trả/bù liên sạp đều trả `410`; lịch sử giữ nguyên sạp và nguồn chứng từ.
8. Sáu báo cáo `/reports/payments/{kind}` và CSV dùng cùng filter/as_of/quyền nguồn; report_exports là artifact bất biến, private disk chỉ cache. Tải CSV có owner/current ACL; thiếu quyền quỹ không lộ chi tiết quỹ qua báo cáo/biên bản.

Các payload cụ thể dùng OpenAPI, không sao chép ID/token/preview giữa fixture hoặc tài khoản. [Operations](operations.md) có route CRM/quyền và thứ tự chuyển sổ; [B19 contract](b19-crm-acceptance-contract.md) có DTO/lock/proof chi tiết.

## Thông báo và liên kết an toàn

GET `/notifications`, unread-count/detail và PUT read/read-all quản lý inbox; không coi push là xác nhận ghi sổ. GET/PUT `/me/notification-preferences` (8 danh mục: `purchase`, `transfer`, `cost`, `stocktake`, `shift`, `sales`, `announcement`, `finance`); PUT/DELETE `/me/push-installations/{installationId}` gắn cài đặt vào đúng `AuthDevice`/owner với `binding_version`, không đồng nhất `installationId`/FCM token với token đăng nhập.

### Hướng dẫn Flutter truyền FCM token sang backend lưu trữ

1. **Sinh `installationId` cục bộ:** tạo 1 UUID v4 cho mỗi bản cài app và lưu trong `flutter_secure_storage`.
2. **Lấy FCM token trên máy:** dùng `firebase_core` + `firebase_messaging`; xin quyền thông báo OS, lấy token qua `FirebaseMessaging.instance.getToken()` (trên iOS/iPadOS chờ APNs token sẵn sàng).
3. **Gửi lên backend để lưu:** gọi `PUT /api/v1/me/push-installations/{installationId}` với `Authorization: Bearer <access_token>` và `X-Device-ID: <device.id>`:
   ```json
   {
     "platform": "android",
     "fid": "<FCM registration token từ FirebaseMessaging.instance.getToken()>",
     "permission_status": "authorized",
     "binding_secret": "<tùy chọn: chỉ gửi khi tái sử dụng installationId sau đổi tài khoản>"
   }
   ```
   - Backend lưu trường `fid` vào `push_installations` và `FcmHttpV1PushGateway` truyền trực tiếp giá trị `fid` này vào `message.token` khi gửi FCM HTTP v1.
   - Phản hồi `200 OK` trả `{ "installation_id", "binding_version", "binding_secret" }` — lưu `binding_secret` trong secure storage (không ghi log).
4. **Cập nhật & thu hồi vòng đời:**
   - Gọi lại `PUT` ngay khi `FirebaseMessaging.instance.onTokenRefresh` đổi token hoặc khi `permission_status` trên OS thay đổi lúc app resume.
   - Trước khi đăng xuất (`POST /api/v1/auth/logout`), gọi `DELETE /api/v1/me/push-installations/{installationId}`. Khi đổi tài khoản trên cùng thiết bị, tạo `installationId` UUID mới (hoặc truyền `binding_secret` cũ nếu dùng lại ID đã thu hồi).
   - Nếu gặp `422` do trùng `fid` với bản cài khác trên cùng Firebase project, gọi `FirebaseMessaging.instance.deleteToken()` rồi `getToken()` để xin token mới.
5. **Nhận push & mở chi tiết:**
   - Payload FCM từ server luôn không nhạy cảm: `notification: { "title": "MarketCRM", "body": "Bạn có thông báo mới" }`, `data: { "notification_id": "<uuid>", "link_token": "<64-hex>" }` (Android channel ID mặc định: `marketcrm_alerts`).
   - App nhận `notification_id` (từ `onMessage` / `onMessageOpenedApp` / `getInitialMessage`) rồi gọi `GET /api/v1/notifications/{notification_id}` để lấy `source.title`, `source.body`, `source.route` theo quyền hiện tại, sau đó điều hướng màn hình đọc (ví dụ: `/crm/payment-receipts/{id}` cho phiếu thu sạp, `/crm/notifications/announcements/{id}` cho thông báo tổng Admin, `/crm/return-financial-resolutions/{id}` hoặc `/crm/refund-obligations/{id}`).

NT09 mở GET hồ sơ `/return-financial-resolutions/{id}` hoặc `/refund-obligations/{id}` theo current ACL. NT10 mở GET chứng từ bàn giao/biên nhận/xử lý trách nhiệm qua source resolver; route nhận từ DTO nguồn được allowlist. Link chỉ điều hướng tới màn đọc, không tự duyệt, chi, nhận tiền hoặc xử lý thiếu. Nguồn đã đổi/không còn quyền hiển thị trạng thái thích hợp; không dùng push payload làm số dư hay quyền ghi.

Backend có gateway FCM HTTP v1 `FcmHttpV1PushGateway` (bật qua `.env`: `PUSH_ENABLED=true`, `PUSH_DRIVER=fcm`, `FCM_PROJECT_ID`, `FCM_CREDENTIALS_PATH`/`FCM_CREDENTIALS_JSON`, `PUSH_DISPATCH_AFTER_COMMIT=true` và queue worker), cùng kiểm thử RS256 JWT, OAuth2 cache và outbox. Chỉ lỗi provider xác nhận token `UNREGISTERED` mới thu hồi binding; HTTP404 cấu hình giữ binding và cần sửa cấu hình trước retry. Enqueue lỗi sau commit được log để scheduler khôi phục outbox mà không đổi kết quả nghiệp vụ đã commit. Các hồi quy của revision này chờ checklist ALIGN/bằng chứng tương ứng; tích hợp SDK Flutter, quyền OS, foreground/background/terminated và thử trên máy Android/iPhone/iPad thật thuộc bước B24–B25. Payload push không chứa thông tin khách, số tiền/số dư/giá vốn. Cài lại/đổi tài khoản phải xử lý binding và inbox đúng chủ; `PROVIDER_ACCEPTED` không đồng nghĩa đã nhận/đọc.

## CRM Vue SPA API (`/api/office/v1/*`)

Tách riêng hoàn toàn khỏi `/api/v1/*` của Flutter (`routes/office-api.php`, 177 route dưới prefix `/api/office/v1`, middleware `web` + `auth:web` + `active`).

- **Xác thực & CORS:**
  - Client Vue gọi `GET /sanctum/csrf-cookie` trước các lệnh ghi, gửi `credentials: 'include'` (`withCredentials: true`), `Accept: application/json`, `X-XSRF-TOKEN`. Cấu hình origin SPA qua biến môi trường `OFFICE_SPA_ORIGINS` (`config/cors.php`, mặc định `http://localhost:5173,http://127.0.0.1:5173`) và `SANCTUM_STATEFUL_DOMAINS` (`config/sanctum.php`).
  - `POST /api/office/v1/auth/login` nhận `username` (chuẩn hóa chữ thường, không yêu cầu/không phát sinh `AuthDevice`), `password`, tùy chọn `remember`; trả `200` cùng hồ sơ user, danh sách `sites` và `permissions`. `POST /auth/logout`, `GET /auth/me`, `PUT /auth/password`, `GET /request-results`.
  - Mọi request `/api/*` chưa xác thực đều trả JSON `401` (không redirect HTML). Khóa tài khoản, đổi mật khẩu hoặc giảm quyền/sạp tự động vô hiệu hóa phiên hiện tại.
- **Ảnh và CSV private:** các trường `url`, `image_url`, `download_url` do Office trả dùng đường dẫn đọc `/api/office/v1/*`, tải bằng chính session cookie và kiểm ACL nguồn hiện tại. Điều này áp dụng cả upload, tra cứu kết quả và replay lệnh tạo từ kênh khác; claim/snapshot gốc giữ nguyên. Mobile tiếp tục nhận URL `/api/v1/*` và yêu cầu PAT/AuthDevice; URL không thay quyền truy cập.
- **Đọc tổng đa sạp mặc định:** Toàn bộ endpoint danh sách kho (`GET /inventory/products`, `/inventory/balances`, `/inventory/movements`), kế hoạch/phiếu nhập, đơn bán, trả hàng, quyết toán cấn nợ, sổ nợ, phiếu thu, ca/quỹ, lịch sử điều chuyển và báo cáo đều cho phép bỏ trống `site_id` để tổng hợp theo toàn bộ sạp trong phạm vi quyền của user, hoặc lọc `site_id` cụ thể tại từng màn.
- **Các nhóm endpoint mới cho Admin & quản trị văn phòng:**
  - **Quản trị nhân sự & 1 sạp/nhân viên:** `GET/POST/PUT /sites`, `/users` (tự chặn phân công nhiều sạp với vai trò tác nghiệp sạp `STAFF_SINGLE_SITE_REQUIRED`, trả kèm `site_assignment_history`), `/roles`, `GET /permissions`. Hồ sơ phiên `GET /auth/me` (cả `/api/office/v1/auth/me` và `/api/v1/me`) trả tường minh `single_site_required` và `assigned_site_id`.
  - **Danh mục & hồ sơ khách sỉ liên sạp:** `GET/POST/PUT /products|suppliers|customers|reasons`, `GET /customers/{customer}/profile` (tổng hợp xuyên sạp đầy đủ `opening_debt_amount`, `sales_amount`, `returns_amount`, `return_debt_cancel_amount`, `return_refund_amount`, `paid_at_checkout_amount`, `debt_added_amount`, `debt_collection_amount`, `adjustment_amount`, `settlement_correction_amount`, `current_debt` và sổ nợ chi tiết giàu ngữ cảnh).
  - **Nhập kho trực tiếp, giá dự kiến theo lô & điều chỉnh tồn độc lập:** `POST /goods-receipts/direct` và `POST /purchase-plans/{plan}/receive` (chặn nhân viên 1 sạp, chống trùng bằng `delivery_ref` 409 `GOODS_RECEIPT_DELIVERY_REF_CONFLICT`), `GET/POST /lots/{lot}/sale-prices`, `GET/POST /stock-adjustments` & `GET /stock-adjustments/{adjustment}` (tách riêng `data.summary.flows.admin_adjustment_qty` trong `GET /reports/stock`). Kênh Flutter `/api/v1/*` chỉ mở quyền đọc `GET /lots/{lot}/sale-prices`, `GET /stock-adjustments` và `GET /stock-adjustments/{adjustment}`.
  - **Tra cứu trả hàng cấn nợ trước & báo cáo tài chính:** `GET /returns/{return}` (nhúng trực tiếp `financial_resolution` khi có quyền `payments.view`), `GET /return-financial-resolutions` (lọc `customer_id`, `sale_id`, `settlement_policy`, `from_at`, `to_at`), `GET /refund-obligations`, `GET /reports/payments/{kind}` và xuất/tải CSV qua `POST /reports/payments/{kind}/exports`, `GET /reports/payments/exports/{export}`.
- **Thông báo Firebase Cloud Messaging (FCM HTTP v1) & Thông báo tổng Admin:**
  - **Cấu hình FCM HTTP v1 (`config/notifications.php`):** đặt `PUSH_ENABLED=true`, `PUSH_DRIVER=fcm`, `PUSH_PROJECT=<fcm_project_id>`, `FCM_PROJECT_ID=<fcm_project_id>`, và trỏ `FCM_CREDENTIALS_PATH` tới tệp Firebase Service Account JSON private (hoặc `FCM_CREDENTIALS_JSON` dạng JSON/base64, không commit vào Git). Bật `PUSH_DISPATCH_AFTER_COMMIT=true` kèm queue worker để bắn push ngay sau commit (vẫn có `crm:recover-notifications` chạy định kỳ làm lưới an toàn). Dùng `php artisan crm:retry-push-config-errors` hoặc `POST /api/office/v1/notifications/push/retry-config-errors` để gửi lại các delivery lỗi cấu hình sau khi cập nhật key.
  - **Tự động bắn thông báo khi bán hàng (`sale.posted`) & lập phiếu thu nợ (`payment-receipt.posted`):** mỗi khi sạp ghi sổ đơn bán mới (`PostSale`, gồm cả đơn thu tiền và đơn bán chịu 100%, tránh bắn trùng 2 toast lúc checkout) hoặc lập phiếu thu nợ riêng (`PostSettlement::finishCollection`), backend tự ghi sự kiện thông báo vào outbox (cùng transaction) gửi tới tất cả tài khoản quản lý/trưởng sạp đang phụ trách sạp đó (có `notifications.view`, `sales.view`/`payments.view` và quyền quản lý sạp). Payload FCM và WebSocket giữ dạng không nhạy cảm, không lộ tên khách hay số tiền; mở chi tiết qua `/crm/sales/{id}` hoặc `/crm/payment-receipts/{id}` theo quyền hiện tại.
  - **Admin gửi thông báo tổng (`admin.announcement`, category `announcement`):** `POST /api/office/v1/notifications/announcements` (chỉ Admin `identity.manage`, hỗ trợ `scope_type`: `ALL_SITES`, `SELECTED_SITES`, `SELECTED_USERS`, chống gửi trùng bằng `Idempotency-Key`), `GET /api/office/v1/notifications/announcements`, `GET /api/office/v1/notifications/announcements/{announcement}` (kèm thống kê đọc/push) và `GET /api/office/v1/notifications/push/status`.
- **Thông báo real-time CRM Web qua Laravel Reverb (`WebSocket` + Toast):**
  - Chạy daemon `php artisan reverb:start` và đặt trong `backend/.env`: `BROADCAST_CONNECTION=reverb`, `NOTIFICATIONS_BROADCAST_REALTIME=true`, `PUSH_DISPATCH_AFTER_COMMIT=true`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`.
  - Sau khi đăng nhập SPA, Vue gọi `GET /api/office/v1/notifications/realtime-config` để nhận cấu hình Echo (`enabled`, `key`, `ws_host`, `ws_port`, `force_tls`, `auth_endpoint: "/api/office/v1/broadcasting/auth"`, `channel: "office.user.{userId}"`, `event: "office.notification.received"`).
  - Xác thực kênh private dùng `POST /api/office/v1/broadcasting/auth` bằng chính Sanctum SPA Cookie + `X-XSRF-TOKEN`; `routes/channels.php` chặn đăng ký chéo tài khoản (`403`).
  - Mọi sự kiện vào hộp thư — gồm **đơn bán mới tại sạp** (`sale.posted`, category `sales`, áp dụng cho cả đơn thu tiền và đơn bán chịu 100%, mở `/crm/sales/{id}`), **phiếu thu nợ riêng** (`payment-receipt.posted`, category `finance`, mở `/crm/payment-receipts/{id}`), **thông báo tổng Admin** (`admin.announcement`, category `announcement`), kiểm kê, sửa phiếu thu, hoàn tiền và bàn giao quỹ — đều phát ngay `OfficeNotificationReceived` (`notification` + `unread_count`) sau DB commit để Vue bật toast tức thì và cập nhật badge chuông.
  - **Hợp đồng OpenAPI riêng:** xem [office-openapi.yaml](office-openapi.yaml) (177 operation) song song với [openapi.yaml](openapi.yaml) (210 operation cho Flutter `/api/v1/*`); schema chung dùng `$ref` tới tệp `openapi.yaml` cục bộ để kiểm tra offline.
  - **Tách kênh nghiêm ngặt:** không mở các endpoint tác nghiệp POS/sạp (`POST /sales`, `POST /shifts/open`, `POST /shifts/{shift}/close`, `POST /payment-receipts`, `POST /cash-counts`, các lệnh ghi `/cash-sources`, `POST /transfers`, `POST /returns`...) trên `/api/office/v1/*`. Office chỉ đọc ca/nguồn quỹ theo quyền; lệnh tác nghiệp tương ứng thuộc kênh mobile.
