# Chốt thiết kế tồn kho gộp theo sản phẩm/sạp

Ngày 04/12/2026. Source đầu vào `4c9803c88bdaa7a7ae8ac2b0ad3bef7521f12be9`. Người dùng phản hồi ảnh tồn: tại cùng một sạp không cần tách 100 kg lô A và 100 kg lô B ở danh sách, cần hiện tổng 200 kg.

Đã cập nhật plan/brief và [ảnh tồn v2](../crm-ui-rebuild/concepts/20261204/02-ton-kho-v2.png) bằng built-in `image_gen` edit, giữ nguyên shell/phong cách. Bản v1 vẫn giữ làm lịch sử, gallery hiện v2. [Prompt](../crm-ui-rebuild/concepts/20261204/02-ton-kho-v2.prompt.json) và [manifest/hash](../crm-ui-rebuild/concepts/20261204/manifest.json) lưu cùng bộ demo.

## Quy tắc đã ghi nhận

- Một dòng theo `(site_id, product_id)`, không theo tên/lô; nhiều sạp không trộn vào nhau.
- Gộp đủ lô trước phân trang, áp quyền trước cộng; tổng/phân trang tính ở cấp nhóm.
- Tồn tại `SITE` gồm SELLABLE/HOLD, giữ các lượng riêng; không cộng TRANSIT. Khi lọc tình trạng phải rõ phạm vi tổng.
- Chi tiết mới xem lô/FIFO/lịch sử; giữ decimal 3 chữ số và mốc `as_of`.

Review source độc lập xác nhận `InventoryQuery::balancesForSites()` hiện trả từng lô/tình trạng, còn `availability()` có grouping sản phẩm cho một sạp. Không suy rằng query hiện đã đáp ứng danh sách tổng nhiều sạp. Đã thêm phần read query vào kế hoạch, cùng các ca cần kiểm khi code: nhiều lô vượt một trang, cùng tên khác ID, khác sạp, HOLD/TRANSIT, scope, decimal và lịch sử.

## Kiểm tra ở mốc thiết kế

Đã xem ảnh v2: Sạp A có 4 sản phẩm, một dòng Bắp cải **200,000 kg**, không có mã lô/dòng lô trong danh sách. Tổng mẫu 1.270,500 kg = 1.185,500 bán được + 85,000 tạm giữ; từng dòng/tổng khớp. Đã kiểm PNG decode/hash, JSON, local links, diff và checklist giữ RW3/46, B210/278.

Chỉ sửa tài liệu/ảnh, **không sửa runtime/query/test/schema/API**; không boot ứng dụng, gọi web hoặc query database. UI đang chạy vẫn theo source cũ, chưa nghiệm thu aggregation thực tế. Không chạy build/app tests và không tạo/dọn SQL backup; Flutter vẫn0/68.
