# Ảnh trả hàng B08

Source đã được viết; kết quả kiểm thử thực chạy được ghi riêng trong bằng chứng B08. Tài liệu này không thay cho kết quả MySQL/API/browser.

Ảnh thuộc purpose cố định `SALE_RETURN_IMAGE`, nguồn `SALE_RETURN`. Upload và claim yêu cầu tài khoản active, assignment tại điểm, `sales.view` và `sales.return`, điểm active. Không yêu cầu quyền tồn kho hoặc kiểm kê để tải ảnh trả.

| Thao tác | Endpoint | Route name |
|---|---|---|
| Upload | `POST /api/v1/sale-return-images` | `sales.sale-return-images.store` |
| Đọc qua API | `GET /api/v1/sale-return-images/{attachment}` | `sales.sale-return-images.show` |
| Đọc qua CRM | `GET /crm/sale-return-images/{attachment}` | `crm.sale-return-images.show` |

API dùng `auth:sanctum`, tài khoản active và thiết bị API hợp lệ; CRM dùng session đã xác thực, `auth.session` và tài khoản active. API upload chỉ nhận `site_id`, `image`, `request_key` tùy chọn; `Idempotency-Key` tuân thủ hợp đồng chung, nếu có cả header/body phải giống nhau. Operation là `sales.sale-return-image.store`.

JPEG/PNG/WebP tối đa 3072 KiB, chiều rộng/cao tối đa 6000 px. Máy chủ chọn UUID, MIME và đường dẫn trên disk private `local`; client không chọn owner, purpose, binding, disk hay path. Kết quả chỉ gồm `document_id`, `attachment_id`, `mime_type`, `size`, URL đọc có kiểm quyền và metadata lệnh chung. Khi cùng key và cùng byte ảnh được thử lại, không tạo file/Attachment thứ hai.

`StoreSaleReturnImage::handle(User, UploadedFile, requestKey, siteId): array` ghi Attachment, audit và kết quả lệnh trong transaction. Khi DB rollback chắc chắn, file mới không có Attachment được xóa. Lỗi chưa xác định kết quả commit giữ file để đối soát; không xóa file của lần upload đã ghi thành công.

`SaleReturnAttachments::claim(User, siteId, attachmentIds, returnId): void` chỉ chạy trong transaction nhận trả. Header Return phải đang `POSTING`, đúng actor/điểm và có cùng manifest ảnh. Danh sách tối đa 10 UUID khác nhau; khóa Attachment theo ID ổn định rồi kiểm owner/site/purpose và binding một lần. Một ảnh không được chuyển sang Return thứ hai. Rollback nhận trả cũng rollback binding.

Ảnh chưa gắn chỉ owner còn quyền upload được xem. Ảnh đã gắn chỉ đọc khi Return `POSTED`, binding khớp header/điểm, ID còn trong manifest và người đọc có `sales.view` hiện tại tại điểm gốc. Không yêu cầu người đọc là uploader hoặc còn quyền nhận trả. Lịch sử tại điểm ngừng hoạt động vẫn đọc được nếu assignment/quyền còn hiệu lực.

Endpoint stream kiểm lại path theo prefix private và UUID thực, trả `private, no-store`, `nosniff`, MIME máy chủ và disposition inline. Dữ liệu SaleReturn chỉ xuất metadata ảnh đã qua cùng policy; không xuất storage path. Ảnh Return giữ purpose gốc kể cả có phần `DESTROY`; chứng từ hao hụt liên kết không biến ảnh trả thành ảnh hao hụt thường.

Kiểm thử: `backend/tests/Feature/Core/SaleReturns/ImagesTest.php` kiểm API/CRM, current ACL, owner/site/purpose, manifest, transaction rollback, replay, nguồn đã chốt, device revoke, DTO/MIME/size/dimensions và đường dẫn private.
