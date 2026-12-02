# Ảnh chứng từ kho và kiểm kê B07

Ảnh nằm trên disk local private. Ba mục đích server cố định là WASTE_IMAGE, STOCK_COUNT_IMAGE và STOCK_CONDITION_IMAGE. Không dùng route ảnh danh mục hoặc ảnh nhận hàng để mở ảnh B07.

| Mục đích | API POST / GET id | CRM GET id | Operation |
|---|---|---|---|
| WASTE_IMAGE | `/api/v1/waste-images[/{attachment}]` | `/crm/waste-images/{attachment}` | inventory.waste-image.store |
| STOCK_COUNT_IMAGE | `/api/v1/stock-count-images[/{attachment}]` | `/crm/stock-count-images/{attachment}` | inventory.stock-count-image.store |
| STOCK_CONDITION_IMAGE | `/api/v1/stock-condition-images[/{attachment}]` | `/crm/stock-condition-images/{attachment}` | inventory.stock-condition-image.store |

POST nhận site_id, image và Idempotency-Key hoặc request_key; nếu cả hai có mặt phải giống nhau. JPEG/PNG/WebP tối đa3MB, mỗi chiều tối đa6000px. Không nhận purpose/path/disk/owner/binding từ client. Mỗi operation giữ request key cùng fingerprint byte ảnh; retry trả cùng attachment, đổi nội dung cùng key bị từ chối. Response chỉ document_id/attachment_id/mime_type/size/url cùng metadata lệnh; không trả đường dẫn lưu trữ.

Tải ảnh mới cần tài khoản/điểm active, được phân công tại điểm, cả stock.view và shifts.view cùng quyền tương ứng wastage.create, inventory.count hoặc hold.create/hold.release. Ảnh chưa gắn chỉ người tải còn quyền tạo được đọc. Ảnh đã gắn dùng quyền đọc chứng từ thực tế, không phụ thuộc uploader hay quyền ghi cũ; điểm đã ngừng hoạt động vẫn đọc lịch sử khi còn được phân công và đủ quyền đọc.

Action chứng từ persist header trước, rồi gọi `InventoryAttachments::claim(actor, siteId, purpose, attachmentIds, sourceType, sourceId)` trong chính transaction đó. Source type allowlist WASTE_DOCUMENT/STOCK_COUNT/STOCK_CONDITION_CHANGE phải đúng purpose. Helper khóa attachments theo id tăng dần, kiểm cùng điểm và owner của ảnh mới, rồi lưu bound_source_type/id. Một ảnh chỉ thuộc một chứng từ; cạnh tranh phải đợi khóa và người thua bị từ chối. Ảnh đã gắn cùng chứng từ được giữ khi một editor khác đủ quyền sửa hồ sơ. Không mở transaction lồng.

Header attachment_ids là manifest hiện tại tối đa10 UUID; binding chỉ đổi từ chưa gắn sang một nguồn. Bỏ ảnh khỏi nháp không làm ảnh được tái sử dụng cho nguồn khác, và URL ảnh đó không còn mở được khi không nằm trong manifest. Thay manifest phải qua action kiểm DRAFT; SUBMITTED/APPROVED/POSTED chỉ đọc. Ảnh kiểm kê giữ STOCK_COUNT_IMAGE khi CloseShift tạo chứng từ hao hụt, đọc qua nguồn kiểm kê thay vì đổi purpose hay nhân bản ảnh.

GET xác thực lại source/site/purpose/manifest và quyền hiện tại; site_id hay purpose trên query không mở rộng quyền. Chỉ serve đường dẫn sinh bởi server khớp UUID và thư mục purpose. Response private,no-store, nosniff; URL API cần PAT/AuthDevice hiện hành, URL CRM dùng phiên web. Không đính PAT vào URL và không tạo public storage symlink cho ảnh.

Ảnh lỗi rollback được dọn khi chắc chắn bản ghi chưa commit. Kết quả commit chưa xác định giữ file cho đối soát; không xóa một ảnh có thể đã commit chỉ vì client chưa nhận response. Đọc thông báo hoặc ảnh không tự ghi kho/duyệt/chốt. Kết quả kiểm thử chỉ ghi trong bằng chứng sau khi chạy, tài liệu này mô tả hợp đồng triển khai.
