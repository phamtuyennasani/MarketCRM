# ST-009 Sáng — Tạo phiếu nhập dự kiến

Nguồn KH duyệt: [Stitch](https://stitch.google.com/projects/12100456644064816762), frame **CRM Admin · Tạo phiếu nhập dự kiến**, node `node_7552872582893131139`; bản Tối `node_18103444459583826852`. Đọc trực tiếp DOM render/computed style và ảnh ngày 07/12/2026. Nội dung 1280×1024, DPR1,5; [43 vùng nguồn](../evidence/ST-009-source-20261207.json). Không thay đổi thiết kế nguồn.

Shell sidebar256/header64; header có **Danh sách phiếu nhập** với icon `arrow_back`, thay vị trí lệnh xuất CSV trên màn danh sách. H1 **Lập kế hoạch nhập hàng mới**. Mô tả: “Kế hoạch nháp chưa làm tăng tồn kho. Tồn kho chỉ tăng khi sạp kiểm nhận thực tế hoặc khi Admin xác nhận Nhập kho trực tiếp.” Liên kết **Chuyển sang Nhập kho trực tiếp** + icon `add_business` đến màn đích riêng khi được triển khai.

Card trắng, border#c1c8c1, radius16, padding24/gap16. Header gồm mã phiếu mono18/24, badge xám **Kế hoạch nháp · Chưa tăng tồn** và badge xanh **Chống trùng mã lần giao**. Bốn cột bằng nhau/gap12: **Nhà cung cấp \*** (native select), **Sạp nhận (chọn cục bộ) \*** (native select), **Ngày nhận dự kiến \*** (date), **Mã lần giao \*** (text mono). Label gap4; control min-height44/padding8×12/radius12.

Phần **Danh sách mặt hàng dự kiến** có nút **Thêm dòng hàng** cao40/icon `add`. Bảng bốn cột: **Sản phẩm**, **Kg dự kiến**, **Giá vốn dự kiến (tùy chọn)**, **Xóa**. Product native select rộng256; kg rộng128/mono/căn phải; cost rộng176/căn phải/nền#f3f4f0/placeholder **Chưa có giá**; nút xóa40×40/icon `delete`. Th/td padding8×12; border-collapse và thead nền#f3f4f0. Khi hẹp cuộn bảng riêng, không ép chữ hoặc làm tràn trang.

**Ghi chú cho thủ kho sạp** là input một dòng cao44. Footer border-top/padding-top12; tổng mono **Tổng dự kiến: 100,000 kg (1 mặt hàng)** là dữ liệu mẫu, phải tính từ các dòng thật. Hai nút cao44/gap8: trắng **Lưu kế hoạch nháp**, xanh#254b36/trắng/icon `send` **Xem lại & Phát hành chờ sạp nhận**.

Font H1 Plus Jakarta Sans70024/30 tracking−0,2; body Be Vietnam Pro40013/18; title60015/20; label60012/16 tracking0,2; badge60011/14 tracking0,2. Code Source Code Pro70018/24 tracking−0,2; ngày/mã nhập/kg/tổng60014/20. Text#1a1c1a, muted#414843, border#c1c8c1; badge xanh nền#cde9d7/chữ#516a5c; badge xám nền#e8e8e5. Border CSS1px được render0,666667 tại DPR1,5. Các số đo là mẫu đọc được, chưa phải chứng nhận pixel 100%.

## Ánh xạ dữ liệu và phạm vi

Mẫu vẽ mã header `KH-0512-07` và mã lần giao `LG-0512-A3` riêng nhau. Backend native chỉ có một `purchase_plans.code` bắt buộc/duy nhất/toàn bộ, nhập tay, uppercase; chưa có cơ chế auto-number hoặc trường delivery_code cho kế hoạch. Trường **Mã lần giao** ánh xạ vào `code`; header hiển thị cùng mã thật. Không sinh mã giả, thêm trường lưu trữ ngoài contract hoặc dùng mã chứng từ kế hoạch như mã lần giao của phiếu kiểm nhận. Khác biệt này giữ gate toàn phạm vi mở.

Trang create riêng dùng `/crm/purchase-plans/create`, `Crm/PlanCreate`; options `/crm/purchase-plans/create/options?site_id=...`. Sạp phải active, được phân công, có `purchase-plans.manage` + `suppliers.view` + một quyền đọc kết quả native (`purchase-plans.view`/`goods-receipts.view`/`goods-receipts.create`) cùng sạp. Không thêm quyền catalog, yêu cầu ca OPEN, trạng thái tài chính hoặc gate staff/admin chung ngoài native plan writer. Riêng nhánh quyền đọc `goods-receipts.create` vẫn chịu StaffSitePolicy native; không dùng scope UI để bỏ qua quy tắc này. Native select đọc đầy đủ danh mục active trong guard, vượt guard phải báo lỗi, không âm thầm cắt kết quả.

Save/create chỉ có supplier/site/code/expected_date/notes và 1–200 dòng product/qty/optional cost. Kg chuỗi decimal dương3 lẻ; cost tùy chọn không âm4 lẻ; null khác0, thay cost cần `costs.manage`. Dòng mới dùng ngày header; không mở editor/copy rồi làm mất giá/ngày/ghi chú ẩn. Ngày native nhận YYYY-MM-DD trong1000–9999, không tự áp quy tắc tương lai ngoài backend. Các giá trị mẫu không phải dữ liệu mặc định để ghi.

Lưu nháp và gửi là hai command khác nhau qua Office API native: `POST /api/office/v1/purchase-plans` và `POST /{id}/send` body site_id/version. Mỗi bước có key/payload riêng, ý định cố định trước POST, kiểm ACK gốc; nếu chưa rõ kết quả phải GET request-results trước khi cho retry cùng key. Reload không tự POST, tra cứu save thành công không tự gửi. Review trước phát hành dùng payload client đóng băng và ACK gốc, không trình bày như một command atomic hoặc khẳng định đã đọc lại toàn bộ input lưu. Nhánh tra cứu riêng Office chỉ harden save/send bằng kết quả scalar/audit native gốc và quyền đọc hiện tại; không tái dựng original save input hash, không thay PAT. Bản Sáng chưa đóng modal độc lập/bản Tối hoặc ST-010/sửa/copy.

Tài liệu được tạo trong lúc triển khai; checklist chỉ đánh dấu phần đã thực sự kiểm. Chưa chứng nhận toàn frame/cặp 100%. Database ứng dụng nguồn không được truy cập hay thay đổi.
