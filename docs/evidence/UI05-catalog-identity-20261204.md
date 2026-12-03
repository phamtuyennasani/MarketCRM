# UI05: danh mục và quản trị

Ngày04/12/2026, tiếp tục từ `c7e5b99`.

## Phạm vi

Đồng bộ index/create/edit/show của products, suppliers, customers, reasons và ba màn sites/users/roles. Tổng19 mẫu route dùng4 Blade nghiệp vụ chung. Dùng page-header, table, status-badge, notice, empty-state và form-actions của CRM; form danh mục rộng tối đa800px trong vùng làm việc đầy chiều ngang. Thông tin chi tiết cho phép xuống dòng với địa chỉ/ghi chú dài, upload ảnh có vùng control44px.

Màn quản trị đặt editor trước danh sách trong DOM; desktop đặt editor bên phải, tablet/điện thoại hiện trước bảng. Tab từ nút tạo đi thẳng vào trường đầu tiên. Vai trò, phân công điểm và trạng thái cho phép đăng nhập vẫn là các trường riêng; mật khẩu sửa tiếp tục để trống mặc định. Mô tả người dùng nêu tài khoản được cấp quyền truy cập hệ thống.

Giữ wire/model/action/key, request key, trạng thái pending/conflict, xác nhận trùng điện thoại, các formatter và URL ảnh/chứng từ. Không sửa controller, Livewire class, action hoặc policy. View `catalog/select-site` đã phân loại không có consumer hiện hành ở UI00 được giữ đến UI16.

## Kiểm tra

- Feature/Livewire46 test/289 assertions đạt: CRUD, ngừng dùng, duplicate/stale, giữ giá trị nhập, quyền sau khi form đã mở, tài khoản khóa/đổi mật khẩu, scope xem theo sạp, ảnh riêng tư và replay/rollback upload. [Danh sách và kết quả](assets/crm-ui-catalog-tests-20261204.json).
- [66 ảnh](assets/crm-ui-catalog-20261204/screens.json): mọi trạng thái index/create/edit/show của4 danh mục và index/create/edit của3 loại quản trị; sáng desktop1440×900, tối mobile390×844, thêm768×1024,1280×720,1024×768,320×640,2560×1440 cho các mẫu. Tên Việt dài, danh mục nhiều hàng, hồ sơ đang/ngừng dùng, form nhiều checkbox và ảnh qua resource riêng đều có mẫu. Đây là ma trận theo loại màn, không phải mọi tích Descartes của theme/viewport.
- Native mobile: Tab vào editor, gửi mã trùng để nhận lỗi, sửa mã và lưu điểm mới thành công; xác nhận hàng thật trong database thử. Giữ nguyên khóa tạm readonly của Livewire trong khi hoàn tất response; công cụ nhập đợi control được mở khóa, không thay giá trị bằng JavaScript.
- Phát hiện nhãn `sr-only` ở cột thao tác thoát containing block và làm body tràn ngang. Wrapper bảng đặt `position: relative` để nhãn vẫn dành cho screen reader và nằm trong vùng cuộn. Tất cả66 ảnh cuối không tràn ngang body. Chưa đạt ở các lượt chuẩn bị không được tính vào bộ cuối.
- Browser B03:5 test/75 assertions đạt với session database: scope/menu/direct URL, tài khoản khóa, tạo/sửa/ngừng sản phẩm, trùng số điện thoại tạo hồ sơ riêng, thông báo và thiết lập. Tổng51 test/364 assertions, không lỗi/failure/skipped.
- Build, Pint và kiểm hook source155 view đạt. UI05 đạt gate local; chưa nghiệm thu UI06–UI16 hoặc production.

Lượt B03 đầu dùng session file của công cụ chụp: tài khoản bị khóa được chặn403 ở request đầu, còn test mong302 về login sau khi session database bị thu hồi. Đã đối chiếu `SESSION_DRIVER=database` của CRM và giữ nguyên middleware/test assertion; lượt hồi quy cuối dùng session database trong sandbox. Bộ ảnh vẫn dùng session file riêng như baseline; không dùng nó để kết luận hành vi thu hồi phiên database.

Ảnh sản phẩm trong fixture dùng bản sao asset quầy chợ hiện có, lưu bằng action upload vào storage thử riêng để kiểm resource; không thay asset sản phẩm của ứng dụng. Database MySQL thử, session/cache/storage biệt lập; database nguồn không thay đổi, không backup SQL.
