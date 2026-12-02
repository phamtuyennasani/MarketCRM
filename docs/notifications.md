# Hộp thư và outbox thông báo

B03 triển khai máy chủ và CRM; B05 đã nối nguồn mua hàng thực vào outbox. Gateway thật FCM/APNs, SDK Flutter, quyền native và kiểm thử nhận push trên Android/iPhone/iPad thuộc B24. `DisabledPushGateway` là mặc định; `FakePushGateway` chỉ được bind tường minh trong kiểm thử. Không có producer, endpoint hay resolver nghiệp vụ giả trong production.

## Tích hợp một nguồn nghiệp vụ

Module sở hữu đăng ký `SourceResolver` vào singleton `SourceRegistry`. Core không đăng ký adapter tiền/nợ và không query bảng payments. Khi triển khai mỗi module cần bổ sung resolver, producer cùng transaction và test quyền hiện tại cho các nhóm sau:

| Nhóm | Điểm phát trong module | Người nhận và điều kiện |
|---|---|---|
| `purchase` | Gửi phiếu dự kiến, thực nhận lệch, hoàn tất phiếu (B05) | Người được nhận tại điểm, người lập và quản lý có quyền nguồn; ngừng nhắc khi việc đã hoàn tất |
| `transfer` | Xuất/nhận điều chuyển, lệch, trả nguồn và đối soát (B08–B10) | Đúng đầu nguồn/đích và người giải quyết theo quyền hiện tại |
| `cost` | Lô quá hẹn thiếu giá (B11) | Người được nhập/xem giá; hash định danh gồm nhóm/người/ngày Asia/Ho_Chi_Minh, gộp lô trước khi ghi event |
| `stocktake`, `shift` | Gửi duyệt, kết quả duyệt, chốt ca (B07) | Người duyệt, người gửi và quản lý đúng điểm |
| `finance`, `cash_handover` | Luồng tài chính và bàn giao quỹ (B14+) | Chỉ thêm category/resolver sau khi module payments được bật; kiểm tra quyền duyệt/chi và trạng thái nguồn |

### Nguồn Purchasing đã triển khai ở B05

`PurchasingNotifications` ghi ba loại sau qua `RecordNotificationEvent` trong transaction của action; `PurchasingSourceResolver` được đăng ký khi khởi động ứng dụng. Source reference chỉ gồm id/version, không chụp NCC, giá hoặc ghi chú nhạy cảm vào payload.

| Loại | Tập người nhận tại lúc ghi | Quyền đọc lại hiện tại |
|---|---|---|
| `purchase-plan.sent` | User active được phân công điểm, có notifications.view và goods-receipts.view hoặc goods-receipts.create | Được phân công điểm và có purchase-plans.view, goods-receipts.view hoặc goods-receipts.create |
| `purchase-plan.completed` | User active được phân công điểm, có notifications.view và purchase-plans.view | purchase-plans.view tại điểm |
| `goods-receipt.discrepancy` | User active được phân công điểm, có notifications.view, purchase-plans.manage và goods-receipts.view | goods-receipts.view tại điểm |

Mã event là SHA-256 của type/id/version. Ghi lặp không mở rộng snapshot người nhận; rollback nhận hàng không để lại event/inbox. Resolver đọc chứng từ thật và kiểm version/site/trạng thái; dữ liệu giả, nguồn mất hoặc quyền bị thu hồi bị chặn. Phiếu đã gửi còn SENT/PARTIAL mới cần xử lý và được nhắc. Hoàn tất và chênh lệch là kết quả, vẫn có thể gửi push trong TTL nếu nguồn còn hợp lệ và người nhận còn quyền, dù inbox đã resolved; điều này thực hiện yêu cầu nhóm nhập hàng ở plan gốc13.3. B07 điều chỉnh hợp đồng này từ hành vi B05 trước đó chỉ lưu kết quả vào inbox. Không coi provider accepted là đã đọc.

Interface resolver: `recipientIds(sourceRef, siteIds)` chụp danh sách người nhận phía server; `canView(user, sourceRef, siteIds)` kiểm tra quyền nguồn hiện tại; `describe(...)` dựng title/body/route hiện tại, không trả HTML hay URL ngoài. `isActionable(sourceRef)` biểu thị còn việc cần xử lý và quyết định resolved_at; `isDeliverable(sourceRef)` quyết định sự kiện còn hiệu lực để gửi push. Hai trạng thái độc lập: kết quả duyệt/chốt có thể resolved nhưng vẫn deliverable. Lớp chung vẫn kiểm TTL, active site/account/device, preference, binding version và quyền nguồn ngay trước gửi. Resolver phải kiểm tra đầy đủ quyền nghiệp vụ tại các điểm liên quan, đặc biệt nguồn có nhiều điểm. Điểm ngừng hoạt động vẫn cho đọc lịch sử nếu còn quyền, nhưng không phát push mới.

### Nguồn kiểm kê và chốt ca B07

`StockCountNotifications` nằm trong `Inventory/Notifications`, được gọi sau khi persist transition trong cùng transaction. Producer đọc lại bản ghi dưới khóa; event key SHA-256 của type/id/transition-version. Gọi lặp giữ nguyên snapshot người nhận, không thêm người mới được gán sau đó.

| Loại / category | Người nhận có notifications.view và quyền đọc tại điểm | Điều kiện push còn hiệu lực |
|---|---|---|
| `stock-count.submitted` / stocktake | Người có inventory.adjust để duyệt | Đúng version đang SUBMITTED |
| `stock-count.approved` / stocktake | Người gửi và người có inventory.adjust hoặc shifts.close | approved_version được giữ, nguồn APPROVED/POSTING/POSTED; đây là kết quả không cần thao tác |
| `stock-count.returned` / stocktake | Người gửi | Đúng version DRAFT đã được trả lại; gửi duyệt lại thì ngừng nhắc cũ |
| `shift.closed` / shift | Người gửi kiểm kê và người có inventory.adjust hoặc shifts.close | Snapshot version1, đúng count đã POSTED và ca CLOSED |

Đọc nguồn và ảnh B07 yêu cầu cả stock.view và shifts.view tại điểm thực tế. Quyền ghi không thay thế quyền đọc; thu hồi quyền duyệt vẫn có thể giữ quyền đọc lịch sử nếu hai quyền đọc còn hiệu lực. Route do resolver dựng cố định tới `/crm/stock-counts/{id}` hoặc `/crm/shifts/{id}/close-report`. Nội dung thông báo không kèm ghi chú, lý do trả lại, kg, ảnh, thông tin người hay giá vốn; muốn xem chi tiết phải tải nguồn theo quyền hiện tại. Push native thật vẫn thuộc B24; kiểm thử máy chủ dùng gateway fake.

Gọi `RecordNotificationEvent::record(eventKey, type, category, sourceRef, siteIds, recipientIds?, expiresAt?)` **trong cùng transaction với chứng từ**. `sourceRef` cần `id`, `version`; `siteIds` phải chứa UUID điểm. `eventKey` là SHA-256 định danh chuyển trạng thái nghiệp vụ ổn định, không chứa thời điểm chạy worker. Dùng lại key với nội dung khác bị từ chối. Rollback chứng từ đồng thời xóa event. Không enqueue trực tiếp từ callback nhận push và không tạo event từ lần replay command.

`DispatchNotificationEvent::dispatch(id)` claim lease ngắn rồi tạo inbox trong transaction tiếp theo. Khóa cursor của từng người, tăng sequence cùng transaction tạo inbox; unique event/user và user/sequence ngăn trùng. Khôi phục event sau TTL vẫn tạo lịch sử nếu người nhận còn quyền; không tạo push hết hạn. Nguồn đã hết việc được giữ trong lịch sử với trạng thái resolved.

## API dùng chung với Flutter

Tất cả endpoint dưới `/api/v1`, yêu cầu Sanctum PAT cùng AuthDevice còn hiệu lực. CRM gọi cùng service qua phiên web; đăng ký installation chỉ dành cho phiên thiết bị.

| Endpoint | Nội dung |
|---|---|
| `PUT /me/push-installations/{installationId}` | UUID bản cài; body `platform=android/ios/ipados`, `fid`, `permission_status=authorized/provisional/denied/not_determined`; account/device lấy từ phiên đang xác thực |
| `DELETE /me/push-installations/{installationId}` | Chỉ account/device đang sở hữu; thu hồi idempotent và hủy delivery chưa gửi |
| `GET /notifications` | Filter category/site_id/read (`read` hoặc `unread`), per_page mặc định25/tối đa100 và cursor ký theo user/filter |
| `GET /notifications/{id}` | Chỉ chủ sở hữu còn quyền nguồn; nội dung dựng theo trạng thái hiện tại |
| `GET /notifications/unread-count` | Đếm lại theo quyền hiện tại, không lấy số push được chấp nhận |
| `PUT /notifications/{id}/read` | Idempotent; không chạy nghiệp vụ nguồn |
| `PUT /notifications/read-all` | Body `through_sequence` và `watermark` nhận từ list; chỉ đọc các dòng còn quyền, sequence không vượt mốc |
| `GET/PUT /me/notification-preferences` | Response/body `preferences` là map category => boolean; chỉ thay lựa chọn push của user hiện hành |

List trả `data`, `next_cursor`, `through_sequence`, `watermark`, `unread_count`. Mỗi dòng có id, recipient_sequence, category, created_at/read_at/resolved_at, site_ids và source {title, body, route}. Cursor giữ nguyên snapshot sequence khi lật trang; các dòng đến sau không chen vào snapshot. Watermark HMAC ràng buộc user/sequence, không chấp nhận mốc tự tăng hoặc token của người khác. Đọc tất cả vẫn kiểm tra quyền từng dòng. Router dùng notification_id và tải detail sau xác thực; không điều hướng theo URL từ push.

PUT trả `binding_secret` HMAC từ khóa máy chủ và installation/account/device hiện hành. Client lưu cùng installation_id ở vùng bảo mật, cách ly dữ liệu tài khoản. Server chỉ lưu hash; cùng chủ sở hữu có thể lấy lại secret khi retry sau mất response. Đổi account/device tạo secret mới và vô hiệu secret của chủ cũ. Đổi FID hoặc đổi account/device tăng binding_version và hủy delivery của liên kết cũ. Rebind qua thiết bị/tài khoản mới cần liên kết cũ đã bị thu hồi **và** binding_secret đúng; biết UUID/FID không đủ chiếm bản cài. Không có secret thì tạo UUID bản cài mới và FID mới theo SDK, không ghi đè bản cài cũ. FID lưu encrypted và unique theo project/hash; hash tương đương unique(project,fid) mà không lưu địa chỉ thô trong index/log.

## Gửi, lỗi và phục hồi

`SendPushDelivery::send(id)` phải chạy ở transaction level0. Claim delivery trong transaction ngắn, sau commit đọc lại binding version/account/device/token, quyền nguồn, quyền điểm, permission OS, preference và trạng thái nguồn, rồi gọi gateway **ngoài transaction**. Payload chỉ có alert chung “Bạn có thông báo mới”, notification_id và link_token HMAC; không chứa tên khách, số tiền, số dư, giá vốn hay URL nghiệp vụ. Provider accepted chỉ lưu `PROVIDER_ACCEPTED` và message ID; không đổi read_at.

Mỗi delivery unique theo inbox/installation/binding_version. Retry TIMEOUT, 429 và 5xx dùng exponential backoff có jitter, tôn trọng Retry-After, tối đa10 lần và không vượt TTL mặc định24giờ. UNREGISTERED hoặc INVALID_ARGUMENT được gateway xác nhận là lỗi địa chỉ sẽ thu hồi binding; INVALID_ARGUMENT của payload không thu hồi thiết bị. Lỗi401/403/cấu hình dừng ở `CONFIGURATION_ERROR`, ghi cảnh báo không có địa chỉ nhận. Sau khi sửa cấu hình, operator gọi `RecoverNotificationOutbox::retryConfigurationFailures()` rồi chạy recovery; không sửa trực tiếp trạng thái inbox.

`RecoverNotificationOutbox::run(limit=100)` tìm event pending/lease quá hạn và delivery đến hạn/SENDING quá lease. Scheduler gọi mỗi phút; có thể chạy command recovery thủ công sau restart. Crash giữa claim và fanout được phục hồi sau lease. Mất phản hồi sau provider nhận có thể làm push lặp: client khử lặp banner theo notification_id, inbox vẫn unique và không chạy lại giao dịch nguồn. Không thể dùng push làm bằng chứng đã nhận/đã đọc.

Listener đồng bộ `RevokeNotificationInstallations::device/account` chạy trong transaction của Identity events DeviceRevoked/AccountAccessRevoked. Logout chỉ thu hồi thiết bị hiện hành; khóa tài khoản/giảm quyền/thu hồi toàn tài khoản hủy các binding liên quan. Registration khóa AuthDevice trước installation để không làm sống lại liên kết khi logout đang diễn ra. Push đã được provider nhận vẫn có thể đến muộn; payload chung hạn chế lộ dữ liệu và detail luôn kiểm tra chủ sở hữu/quyền hiện tại.

## Kiểm thử và giới hạn nghiệm thu

Feature suite dùng database MySQL allowlist và fixtures commit thật vì gateway phải ngoài transaction. Kiểm tra rollback, event-key replay, TTL muộn, cursor/watermark, quyền hiện tại, fake provider accepted khác read, timeout/429/5xx, giới hạn retry, INVALID_ARGUMENT/UNREGISTERED, cấu hình, binding ownership và revoke atomic. Concurrency suite mở hai PHP process độc lập; barrier fail khi thiếu tín hiệu, SHOW PROCESSLIST chứng minh worker thứ hai chờ khóa MySQL thật, và process exit75 mô phỏng chết sau commit lease. Core/full phải chạy riêng, không chạy trùng database với suite khác.

Các lệnh kiểm chứng và kết quả thực tế được cập nhật trong hồ sơ tiến độ sau khi chạy. Tài liệu này không tuyên bố push native đã đạt. B24 phải chốt SDK/FCM/APNs thật, mapping Retry-After và INVALID_ARGUMENT từ provider, nhận foreground/background/terminated, logout offline và rebind trên thiết bị thật.
