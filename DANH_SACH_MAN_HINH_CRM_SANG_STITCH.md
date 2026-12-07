# Danh sách màn hình CRM Sáng — Stitch

**Vòng UI-only hiện tại:** xem [danh sách kiểm kê mới](DANH_SACH_CRM_HIEN_TAI.md) ngày08/12/2026:91frame Sáng trong phạm vi,14route có source,77chờ triển khai, chưa chốt toàn frame. Các tick bên dưới là bằng chứng revision cũ, không phải nghiệm thu vòng viết lại.

Cập nhật **07/12/2026**, kiểm kê trực tiếp bằng Stitch MCP: **91 màn/frame Sáng trên Stitch**. Checklist hiện còn **90 mục trong phạm vi** = 64 màn CRM + 24 màn QA + 2 trạng thái Header, sau khi loại đăng nhập đã hoàn tất. Bản Tối làm sau.

`[x]` = đã chốt phạm vi Sáng có bằng chứng; `[ ]` = chưa chốt. Hiện **19/90** được tích, đều có bằng chứng QA. ST-006/ST-009 đã có nền nhưng còn phần chưa chốt.

## A. 64 màn CRM trong phạm vi

- [x] ST-001 — Dashboard toàn chợ
- [x] ST-002 — Kế hoạch & Danh sách phiếu nhập
- [x] ST-003 — Lô chờ giá & Tất cả lô
- [x] ST-004 — Kỳ vận hành & Duyệt kiểm kê
- [x] ST-005 — Quản lý sản phẩm
- [ ] ST-006 — Khách sỉ & Công nợ
- [x] ST-007 — Đối soát quỹ & Phiếu thu
- [x] ST-008 — Tồn kho toàn chợ
- [ ] ST-009 — Tạo phiếu nhập dự kiến
- [x] ST-010 — Chi tiết phiếu nhập & Đóng thiếu
- [x] ST-011 — Nhập kho trực tiếp
- [x] ST-012 — Điều chỉnh tồn
- [x] ST-013 — Lịch sử điều chỉnh tồn
- [x] ST-014 — Trả hàng & Cấn nợ
- [x] ST-015 — ADM01 Quản lý Sạp
- [x] ST-016 — ADM02 Quản lý Nhân viên
- [x] ST-017 — ADM03 Vai trò & Quyền
- [x] ST-018 — ADM04 Nhà cung cấp
- [x] ST-019 — ADM05 Hồ sơ & Form Khách hàng
- [x] ST-020 — ADM06 Chi tiết & Form Sản phẩm
- [x] ST-021 — ADM07 Danh mục Lý do
- [ ] ST-023 — AUTH02 Tài khoản của tôi
- [ ] ST-024 — FIN01 Đơn bán, Hủy & Sửa giá
- [ ] ST-025 — FIN02 Phiếu thu & Sửa sai
- [ ] ST-026 — FIN04 Quỹ & Nguồn tiền
- [ ] ST-027 — FIN05 Duyệt kiểm quỹ
- [ ] ST-028 — FIN06 Bàn giao & Trách nhiệm
- [ ] ST-029 — FIN07 Nộp tiền quản lý
- [ ] ST-030 — FIN08 Sổ nợ, Nợ đầu & Điều chỉnh
- [ ] ST-031 — FIN09 Chuyển sổ kỳ kế toán
- [ ] ST-032 — INV01 Tồn đầu, Sổ kho & Lịch sử giữ hàng
- [ ] ST-033 — RPT01 Báo cáo & Xuất CSV
- [ ] ST-034 — NTF01 Hộp thư thông báo
- [ ] ST-035 — NTF02 Tùy chọn thông báo đẩy
- [ ] ST-036 — NTF03 Thông báo tổng Admin
- [ ] ST-037 — NTF04 Trạng thái thông báo
- [ ] ST-038 — SYS01 Bộ trạng thái UI & Toast
- [ ] ST-039 — Sửa phiếu thu (Đổi khách hàng — đủ nợ)
- [ ] ST-040 — Sửa phiếu thu (Đổi khách — vượt nợ sinh hoàn tiền)
- [ ] ST-041 — Chuyển sang quản lý tiền · Bước 1: Chuẩn bị
- [ ] ST-042 — Chuyển sang quản lý tiền · Bước 2: Đóng băng cơ sở cũ
- [ ] ST-043 — Tồn đầu · Bước Xem lại & Xác nhận kiểm đếm
- [ ] ST-044 — Tồn đầu · Kết quả Đã ghi sổ
- [ ] ST-045 — Quản lý kỳ · Kích hoạt / Hủy / Bỏ qua sạp / Chặn đóng kỳ
- [ ] ST-046 — Quản trị · Sửa tài khoản & Đổi sạp
- [ ] ST-047 — Tài khoản cá nhân · Đổi mật khẩu
- [ ] ST-048 — Báo cáo Vận hành chi tiết
- [ ] ST-049 — Nhận hàng theo kế hoạch (Form mở)
- [ ] ST-050 — Nhận hàng theo kế hoạch (Xem lại & Kết quả)
- [ ] ST-051 — Tồn đầu · Drawer Thêm/Sửa 1 dòng
- [ ] ST-052 — Báo cáo Tài chính · Doanh thu
- [ ] ST-053 — Báo cáo Tài chính · Thực thu
- [ ] ST-054 — Báo cáo Tài chính · Công nợ
- [ ] ST-055 — Báo cáo Tài chính · Quỹ tiền mặt
- [ ] ST-056 — Báo cáo Tài chính · Bàn giao - Người giữ tiền
- [ ] ST-057 — Báo cáo Vận hành · Tổng quan
- [ ] ST-058 — Báo cáo Vận hành · Bán hàng
- [ ] ST-059 — Báo cáo Vận hành · Tồn kho
- [ ] ST-060 — Báo cáo Vận hành · Hao hụt
- [ ] ST-061 — Báo cáo Vận hành · Điều chuyển cũ (Lịch sử)
- [ ] ST-062 — Báo cáo · Xuất CSV & Trạng thái Số liệu đã thay đổi
- [ ] ST-063 — Báo cáo · Bộ chọn thời gian 4 chế độ
- [ ] ST-064 — Bàn giao · Hoạt động trong khoảng
- [ ] ST-065 — Tồn kho · Chi tiết biến động lô

## B. 24 màn QA bổ sung

- [ ] ST-066 — QA01 · Thông báo tổng — Danh sách
- [ ] ST-067 — QA02 · Thông báo tổng — Soạn
- [ ] ST-068 — QA03 · Thông báo tổng — Xem lại và gửi
- [ ] ST-069 — QA04 · Thông báo tổng — Chi tiết đã gửi
- [ ] ST-070 — QA05 · Trạng thái thông báo — Admin
- [ ] ST-071 — QA06 · Tùy chọn push (8 công tắc)
- [ ] ST-072 — QA07 · Hộp thư — Chi tiết thông báo mở
- [ ] ST-073 — QA08 · Sửa phiếu thu — Form sửa số tiền
- [ ] ST-074 — QA09 · Sửa phiếu thu — Form sửa khách
- [ ] ST-075 — QA10 · Sửa phiếu thu — Preview & Chờ duyệt
- [ ] ST-076 — QA11 · Đảo toàn bộ đơn bán — Modal & Kết quả
- [ ] ST-077 — QA12 · Sửa giá đơn cũ — Form & Preview
- [ ] ST-078 — QA13 · Hồ sơ cũ & Hủy đơn cần đối soát
- [ ] ST-079 — QA14 · Khởi tạo nợ đầu — Form & Xem lại
- [ ] ST-080 — QA15 · Điều chỉnh công nợ — Drawer thật
- [ ] ST-081 — QA16 · Chuyển sang quản lý tiền (3 bước)
- [ ] ST-082 — QA17 · Xác nhận tiền nộp quản lý
- [ ] ST-083 — QA18 · Hủy phiếu nộp chưa giao — Modal
- [ ] ST-084 — QA19 · Bàn giao — Giải quyết trách nhiệm
- [ ] ST-085 — QA20 · Tồn đầu — Nháp, Xem lại & Ghi sổ
- [ ] ST-086 — QA21 · Sổ kho & Lịch sử giữ hàng/hao hụt
- [ ] ST-087 — QA22 · Quản lý kỳ — Tabs mở & Modal
- [ ] ST-088 — QA23 · Nhân viên — Form tạo/sửa tài khoản
- [ ] ST-089 — QA24 · Báo cáo tách bạch & Bộ trạng thái UI

## C. 2 trạng thái Header bổ sung

- [ ] ST-090 — Header · Tìm chức năng
- [ ] ST-091 — Header · Thông báo & Tạo mới

Đăng nhập (ST-022) và quên mật khẩu đã làm xong, được loại khỏi checklist theo yêu cầu KH. Quên mật khẩu không có dòng riêng trong kiểm kê 91 frame CRM Sáng, nên không trừ thêm một mục. Giữ nguyên mã ST của các mục còn lại. Hai frame Header mới chưa có bản Tối trong kết quả MCP hiện tại.

[Chi tiết bằng chứng và phần còn mở](DANH_SACH_MAN_HINH_CRM_STITCH.md) · [Dữ liệu kiểm kê MCP](docs/evidence/CRM-light-inventory-20261207.json) · [Dự án Stitch](https://stitch.google.com/projects/12100456644064816762)
