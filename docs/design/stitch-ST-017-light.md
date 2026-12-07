# ST-017 Sáng · ADM03 Vai trò & Quyền

Nguồn [Stitch đã duyệt](https://stitch.google.com/projects/12100456644064816762): Sáng `node_9428342281736177120`, Tối `node_9653879187261927793`, desktop1280×1024. HTML MCP nguyên bản70919bytes, SHA256 `900fb27114efcbaf4a6fee69ed6e41ff801e04384e426bfb9789d2b9d04ea2be`. Đã xem nguồn trong browser và đo49 vùng; đây là mốc thiết kế, chưa chứng minh implementation100%.

## Bố cục nguồn

Shell sidebar240/topbar56, nhóm Quản trị mở và Vai trò & Quyền được chọn. Main padding24/gap16, có scrollbar dọc ngay trên frame gốc. H1 “Vai trò & Phân quyền” Jakarta70024/30; mô tả BeVietnam13/18 bên dưới, CTA Tạo vai trò mới40px bên phải.

Form trắng border/rounded16/padding16, metadata bốn cột: mã vai trò, tên vai trò, số thành viên, số quyền đã chọn. Input40px; mã SourceCodePro50012/16, tên BeVietnam13/18. Bên dưới là ma trận hai cột, bốn nhóm theo thứ tự: Quản trị/Danh mục/Báo cáo; Kho/Giá vốn/Nhập/Điều chuyển; Bán hàng/Ca; Tiền/Quỹ/Công nợ. Mỗi nhóm có heading BeVietnam60015/20, nền #F3F4F0, padding8, danh sách cao tối đa384px/cuộn riêng. Row gồm checkbox16px dạng tròn, tên/quyền-code hai dòng và nhãn toàn hệ thống/theo sạp bên phải. Footer dưới fold có Xem lại thay đổi và Lưu vai trò40px.

Tại1280, main bbox1040 nhưng client1025 do scrollbar; heading/form rộng976,666687px, form cao1036px. Metadata rộng943,333374px, bốn ô226,833344px. Ma trận943,333374×872; mỗi nhóm465,666687×430. Giữ cơ cấu, typography, màu, viền và khoảng đệm; khi desktop rộng hơn thì tên/nội dung quyền nhận thêm không gian, mã/counter/control có giới hạn hợp lý. Không đóng khung1280px, không làm/QA mobile CRM.

## Dữ liệu và hành vi

55 quyền,6 toàn hệ thống/49 theo sạp,31 lựa chọn và3 thành viên là dữ liệu mẫu của nguồn. Triển khai dùng danh mục/flag/số thành viên thật. Bốn nhóm dùng thứ tự code gốc; quyền mở rộng chưa có trong nguồn xuất hiện ở nhóm trung tính Quyền khác, không bị bỏ hoặc gán sai lĩnh vực. Ba quyền transfers.create/receive/reconcile khóa theo nguồn vì điều chuyển đã ngừng; nếu hồ sơ cũ đã chọn thì vẫn giữ nguyên ID và trạng thái chọn, không tự xóa khi lưu. Không thêm permission writer hoặc khôi phục writer điều chuyển.

Màn hỗ trợ tạo/sửa vai trò, không thêm trạng thái active, mô tả, xóa role hoặc gán người/sạp. Trang vào có picker vai trò tìm kiếm/phân trang và không tự chọn bản ghi đầu; chọn UUID mở form nguồn, CTA mở tạo. Mã mẫu KE_TOAN_CHO khác contract native lowercase ASCII; hiển thị mã thật và chuẩn hóa lowercase khi chuẩn bị lưu. Sạp vẫn được gán tại hồ sơ nhân viên.

Global identity.manage không đòi phân công sạp. Native POST/PUT nhận code/name/full permission_ids và version khi sửa, giữ validation/version/idempotency/transaction/audit. Xóa bất kỳ quyền cũ thu hồi phiên của mọi user thuộc role dù có role khác; thêm quyền/đổi tên/mã đơn thuần không thu hồi. Chỉ role.version tăng; không tự sửa phân công người dùng khi đổi mã staff/leader. Tự mất identity.manage bị final authorizer native403 và rollback toàn lệnh.

Hai nút footer mở cùng hộp xem lại code/tên/quyền thêm-bớt và tác động thu hồi phiên có thật; chỉ nút Lưu trong hộp mới gửi lệnh. Quay lại giữ bản nhập; Hủy thay đổi phục hồi baseline để điều hướng được. Required/constraint dùng một toast tiếng Việt/focus/viền lỗi, không bubble native.

Prepare chỉ đọc chuẩn hóa body cố định3/4trường và hash đúng native. Role không chứa credential; journal giữ body/hash/key an toàn, không cần proof mã hóa như tài khoản. Tra cứu GET chỉ đọc kiểm claim owner/globalNULL/hash, typed result, hai audit và input gốc dựng lại từ audit đầy đủ, kể cả thứ tự permission IDs. Trả ACK5 nguyên bản, không thay bằng role hiện tại.202 không ghi;404 chỉ cho retry chủ động cùng key/body sau prepare lại; xung đột key/intent giữ ngữ cảnh cần xử lý. VERSION_CONFLICT sau retry update chỉ kết thúc unknown khi details.version native là số nguyên hợp lệ lớn hơn phiên bản gốc: phục hồi nội dung lệnh đã đóng băng, bỏ journal khớp và giữ bản nhập stale để Hủy/tải lại. Nếu thiếu/sai kiểu hoặc version hiện tại không lớn hơn thì vẫn unknown, vì phiên bản yêu cầu ở tương lai có thể hợp lệ về sau.422 sau retry vẫn unknown vì một bản gửi cũ có thể còn chờ trước bước claim và constraint có thể hết xung đột sau đó. Không tự writer/newkey sau reload.

401/403/419 che ngữ cảnh cũ và invalidate mọi request; bản nhập chưa gửi cùng baseline được xóa để Retry đọc hoạt động. Journal lệnh đã gửi giữ unknown; ACK đến muộn sau mất quyền không được xóa journal hoặc phục hồi dữ liệu. Chỉ fresh read và lookup chủ động mới xác nhận kết quả. ReadSnapshot và fresh primary ACL kiểm mọi outcome; guard20.000 là giới hạn đọc, chưa chứng nhận production. Tối/whole-frame100% theo dõi riêng.
