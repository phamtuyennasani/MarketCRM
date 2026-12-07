# Tồn đầu và sổ kho — bằng chứng frontend Sáng, 08/12/2026

Đợt triển khai tiếp mục tiêu rà các màn CRM còn thiếu trên Stitch và nối router. Thêm sáu route có component thật: ST-032/043/044/051/085/086. [Đặc tả và dữ liệu](../design/opening-20261208.md), [manifest nguồn MCP](../design/stitch-source/opening-20261208.manifest.json).

## Checklist và ảnh đối chiếu

Ảnh nguồn là **Chrome render HTML xuất từ MCP Stitch**, vì cả sáu screenshot asset đều rỗng. Ảnh CRM là ứng dụng Vue đang chạy, chụp bằng Computer Use. Checkbox xác nhận phạm vi triển khai/kiểm tra dưới đây, không chứng nhận100% mọi trạng thái của frame.

| Tên | UI/router | Ảnh Stitch MCP HTML | Ảnh CRM |
| --- | --- | --- | --- |
| ST-032 · Tồn đầu, Sổ kho & Lịch sử giữ hàng | [x] | [Nguồn](assets/opening-20261208/ST-032-stitch-html.jpg) | [CRM](assets/opening-20261208/ST-032-crm.jpg) |
| ST-043 · Xem lại & Xác nhận kiểm đếm | [x] | [Nguồn](assets/opening-20261208/ST-043-stitch-html.jpg) | [CRM](assets/opening-20261208/ST-043-crm.jpg) |
| ST-044 · Kết quả Đã ghi sổ | [x] | [Nguồn](assets/opening-20261208/ST-044-stitch-html.jpg) | [CRM](assets/opening-20261208/ST-044-crm.jpg) |
| ST-051 · Thêm/Sửa1dòng | [x] | [Nguồn](assets/opening-20261208/ST-051-stitch-html.jpg) | [CRM](assets/opening-20261208/ST-051-crm.jpg) |
| ST-085 · Nháp, Xem lại & Ghi sổ | [x] | [Nguồn](assets/opening-20261208/ST-085-stitch-html.jpg) | [CRM](assets/opening-20261208/ST-085-crm.jpg) |
| ST-086 · Sổ kho & Lịch sử giữ hàng/hao hụt | [x] | [Nguồn](assets/opening-20261208/ST-086-stitch-html.jpg) | [CRM](assets/opening-20261208/ST-086-crm.jpg) |

## Kiểm trực tiếp trong Chrome

- [x] Mở URL tồn đầu, bước nháp/ST-085 qua RouterLink và form thêm/sửa dòng. Sidebar giữ Tồn đầu sổ kho active; link giữ mã chứng từ.
- [x] Nháp3dòng1.250kg, giá12.000/null/18.500, SELLABLE/HOLD đúng mẫu. Lịch mở tháng/ngày và bộ chọn giờ06:00nổi phía trên bảng; Escape đóng. [Ảnh chọn giờ](assets/opening-20261208/opening-time-picker.jpg).
- [x] ST-051 xem trước thêm200kg HOLD vào LOT-CT-01, tổng1.450kg. Sản phẩm/NCC/FIFO/ngày nhận/giá/hẹn giá khóa theo lô; dropdown tình trạng có SELLABLE đã tồn tại bị disabled và HOLD hợp lệ. Hủy trở lại nháp vẫn3dòng1.250kg.
- [x] Bước xem lại ban đầu chưa tích xác nhận, nút Ghi sổ khóa. Nhập1.200kg hiện−50kg và tiếp tục khóa; trả1.250kg và tích kiểm đếm mới mở nút. [Ảnh lệch](assets/opening-20261208/ST-043-mismatch.jpg). Màu checkbox checked đã sửa sau khi quan sát selector readonly ảnh hưởng checkbox.
- [x] Xác nhận phiếuSạp4: kết quả1.250kg/3dòng/3lô, trạng thái Sẵn sàng và chỉ đọc, không còn nút lưu/ghi lại. Link sổ kho mở đúng ba dòng550/450/250kg từ chính chứng từ. [Ảnh sổ tồn đầu](assets/opening-20261208/opening-posted-ledger.jpg).
- [x] Tìm “Sạp5” trong select, chọn Down/Enter: router/metadata/chuyển bước giữ đúng TD-SAP5-01. Kiểm đếm0và tích xác nhận được hoàn tất; kết quả0dòng/0lô ghi rõ không tạo lô kho. [Ảnh sạp rỗng](assets/opening-20261208/opening-empty-posted.jpg).
- [x] Sổ kho vận hành hiển thị17lô/6dòng trang đầu, không có−0ở cột giảm. Ngày05/12hiện nhận HOLD22,5kg và hai chứng từ giảm/bù4,5kg, số cuối22,5kg.
- [x] Ngày04/12/lôLOT-CT-01hiện đầu100+tăng57−giảm43=cuối114kg, lịch sử hao hụt115−3=112kg với nguồnHH-0412-01. [Ảnh lịch sử hao hụt](assets/opening-20261208/ST-086-loss-history.jpg). Tìm mã không tồn tại cho bảng0dòng và lịch sử rỗng.

Đã chụp17ảnh hợp lệ, gồm6cặp nguồn/CRM và5ảnh trạng thái bổ sung. [Kích thước/SHA256](assets/opening-20261208/manifest.json). Cửa sổ rộng thay đổi chiều cao trong phiên; không dùng kích thước ảnh làm khẳng định viewport. Thử thu cửa sổ chưa tạo được chiều rộng desktop hẹp, không tính là QA1280; ảnh thử không được đưa vào bằng chứng.

## Kiểm tra bằng mã

- [x] `npm run ui:check`: typecheck và production build đạt; chạy lại sau chỉnh form/select/nhãn cuối.
- [x] `node --test --test-concurrency=1 tests/Frontend/opening-stock.test.mjs tests/Frontend/opening-routes.test.mjs tests/Frontend/crm-router.test.mjs`: **27/27 đạt**, không fail/skip. Gồm10domain,6opening-route/render/setup và11router/deep-link.
- [x] Sau chỉnh template cuối, chạy lại `opening-routes.test.mjs`: **6/6 đạt**, gồm thông báo sạp rỗng không tạo lô. Không cộng6lần chạy lại thành test mới.
- [x] Kiểm guard sửa/xóa/snapshot/quyền/sạpReady, tổng lệch/xác nhận riêng/postlặp, null/0/FIFO/ngày sai, cặp lô+tình trạng, tổng ngày và mốc trước, lịch sử không đổi loại chứng từ. SSR/render không thay thế browser.
- [x] `scripts/audit-crm-screens.mjs`: **31/91có source,60chờ triển khai,0nghiệm thu toàn frame**. Kiểm component thực, không chỉ meta.ready. [Danh sách hiện tại](../../DANH_SACH_CRM_HIEN_TAI.md).

Chưa hoàn tất QA desktop hẹp, mọi nhánh thêm/sửa/xóa/new-lot bằng chuột, focus toàn luồng và reduced motion trực tiếp; nghiệm thu100% giữ mở. Bootstrap tồn đầu và fixture vận hành tách riêng như đặc tả để không gộp mã lô khác sạp. Không backend/API/DB/SQL backup; giữ WIP sản phẩm và Inertia ngoài phạm vi. Tiếp tục các nhóm CRM còn thiếu theo kiểm kê91frame, không coi sáu frame này là hoàn tất toàn mục tiêu.
