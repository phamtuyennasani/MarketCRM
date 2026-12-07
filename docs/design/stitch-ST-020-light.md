# ST-020 Sáng — Chi tiết & Form Sản phẩm

Nguồn đã duyệt: [Stitch](https://stitch.google.com/projects/12100456644064816762), Sáng `node_15876595415482115278`, Tối `node_14491085025783453972`. HTML 873.519 byte, SHA-256 `e06837288357d7fa00bccc47246cde9ce03ca7422042befc186d7ff951b9b900`. [54 vùng nguồn](../evidence/ST-020-source-20261207.json) được đo ở1440×1024 sau khi font tải xong; đây là bằng chứng nguồn, chưa phải nghiệm thu ứng dụng.

Giữ sidebar240/topbar72, Inter và Source Code Pro, palette xanh trầm của mẫu. Main1200px sau sidebar, content1152px; hai panel568px/gap16. H1 24/30, body13/18, title15/20, label11/14; input40px/bo12, cardpadding16/bo16. Desktop dùng toàn bộ chiều rộng; tên sản phẩm nhận phần rộng, mã/đơn vị/trạng thái/nút có giới hạn phù hợp. Không mở việc mobile.

Trang có heading/nút Thêm sản phẩm, dải giải thích xử lý dữ liệu cũ và nhãn lưu trữ bằng trạng thái. Panel trái tìm mã/tên, lọc nhóm hàng và bảng bốn cột Sản phẩm/Nhóm hàng/Đơn vị/Trạng thái. Hai dòng là dữ liệu tham chiếu; runtime cần tìm/phân trang theo quyền và chọn UUID rõ ràng, không tự chọn dòng đầu. Nhóm hàng là chuỗi tự do nullable≤100 ký tự; bộ lọc danh sách cần tìm kiếm/phân trang, không tạo taxonomy/UUID giả.

Panel phải có code/name/category/unit/is_active và image_attachment_id: bốn trường đầu theo hai cặp, đơn vị kg chỉ đọc, trạng thái, cụm ảnh64px và nút Tải ảnh/Thay ảnh/Bỏ ảnh. Footer Hủy/Lưu sản phẩm có sẵn trong nguồn. Không thêm giá, tồn kho, nhà cung cấp, mô tả hoặc ghi chú ngoài native Product contract.

Upload ảnh và lưu Product là hai lệnh native riêng. Mẫu ghi JPG/PNG/WebP tối đa2MB; native chặn3MiB/6000×6000 nên giới hạn giao diện2MiB được giữ chặt hơn. Bỏ ảnh chỉ gỡ liên kết khi lưu Product, không xóa file/attachment hoặc lịch sử. Khi chưa biết kết quả upload/lưu, giữ nguyên key/hash/lệnh và tra cứu trước khi gửi lại; không tự tạo ảnh hoặc liên kết mới. File phải được chọn lại rõ ràng nếu cần retry sau reload, rồi đối chiếu đúng byte/MIME/size.

Raw native ACK lưu URL PAT, còn Office HTTP chuyển các URL tài nguyên hợp lệ sang kênh Office sau khi command hoàn tất. Typed recovery phải chứng minh kết quả raw gốc rồi trình bày đúng kênh, giữ nguyên claim/audit. Bằng chứng upload ACK8 khác schema Product-save ACK8; không dựng status/version/posted_at cho upload.

Chưa tick UI-STITCH21A/21B hoặc master ST-020. Cần triển khai, kiểm backend/build/browser, đối chiếu nguồn và chứng minh tác động dữ liệu/file trước khi chốt phần Sáng; nghiệm thu toàn cặp100% theo gate riêng.
