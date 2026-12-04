# Rà soát phạm vi plan CRM quản lý — 04/12/2026

## Yêu cầu và phạm vi đợt này

Người dùng cập nhật yêu cầu khách hàng: **CRM là nơi quản lý, không phải nơi bán hàng**. Rà soát tài liệu tại checkpoint `5afd6857efca3a6d05bde9b4d00658d93ccaa539`. Dừng tiếp tục đợt viết UI; giữ các thay đổi code đang dở ngoài commit tài liệu này. Không thay đổi runtime, quyền domain/API hoặc dữ liệu.

## Kết quả rà soát

Các tài liệu đã có ghi chú văn phòng nhưng phần triển khai chi tiết còn yêu cầu form nhận/bán/thu/chốt trên Livewire, header sạp thao tác, demo POS và Dusk tác nghiệp web. Đã sửa các điều khoản đó trong plan nghiệp vụ, checklist kỹ thuật, đặc tả Laravel và prompt; đồng bộ plan UI, brief, nghiệm thu và báo cáo rủi ro.

- [Ma trận chuẩn](../crm-office-workflow.md) phân biệt web tra cứu, quyết định quản lý, giao dịch tại sạp qua API và giao diện Flutter.
- CRM quản lý danh mục, kế hoạch nhập, giá vốn, tồn/nợ đầu, chứng từ, đối soát, phê duyệt và báo cáo tổng trong quyền. Không có giỏ bán, thu tiền khách, cân/nhận/xuất thực tế hoặc mở/chốt ca.
- Giữ ngoại lệ quản lý có kiểm soát: đóng phần trả điều chuyển, lập/áp/hủy bù sau xác minh, duyệt sửa tài chính, duyệt kiểm kê/quỹ và xác nhận/hủy nộp tiền quản lý theo ACL. Các ngoại lệ này không cho phép làm thay nhân viên tại sạp.
- Không có global site selector hoặc header sạp/kỳ/ca/mode bán. Filter sạp thuộc từng trang, biểu mẫu quản lý lấy sạp cục bộ/chứng từ nguồn. Danh sách tồn gộp sản phẩm/sạp trước paginate, drill-down xem lô; giữ SELLABLE/HOLD/TRANSIT tách biệt.
- “CRM trước” là web quản lý + backend/API đủ nghiệp vụ. Không xây web POS tạm thời khi chưa có Flutter. Không suy API đạt hoặc web403 thành Flutter đạt.

## Checklist và bằng chứng

Giữ nguyên mọi mã và trạng thái checkbox: B **210/278**, RW **13/46**, Flutter **0/68**. Giữ đủ **149 mã nghiệp vụ** (69 AC, 64 CN, 6 MB, 10 NT) và trạng thái nghiệm thu lịch sử. Không thêm tick thực thi từ tài liệu mới.

Khi triển khai, mỗi action phải có actor/kênh/sạp hoặc chứng từ nguồn/quyền/trạng thái/lệnh/ảnh hưởng dữ liệu/bằng chứng. Kiểm web đọc/quản lý bằng browser; kiểm URL, public Livewire action, snapshot cũ và retry từ chối lệnh tại sạp mà không ghi nghiệp vụ. Action/API giữ FIFO, decimal, ledger, phiên bản, idempotency và quyền thiết bị. Flutter cần kết quả thiết bị riêng trước pilot sạp.

## Kiểm tra tài liệu

Kết quả thực chạy sau khi tích hợp tài liệu:

| Kiểm tra | Kết quả |
|---|---|
| `git diff --check` | PASS, không lỗi whitespace |
| Đối chiếu Python stdlib với `git show HEAD:<file>` | B giữ nguyên 278 IDs/thứ tự/trạng thái, 210 đã tick; RW giữ nguyên 46 IDs/thứ tự/trạng thái, 13 đã tick; Flutter 0/68 |
| Bảng nghiệp vụ trong plan gốc và bảng nghiệm thu | Mỗi bảng giữ nguyên toàn bộ 149 dòng, gồm nội dung/trạng thái/bằng chứng hiện có |
| Rủi ro lịch sử | Giữ nguyên toàn bộ 18 dòng R-001–R-018; tiêu chí ranh giới kênh bổ sung riêng |
| Liên kết file nội bộ trong 12 tài liệu | 484 liên kết được kiểm, 0 đích thiếu |
| Review chéo | Đối chiếu các điều khoản triển khai, nghiệm thu và ngoại lệ quản lý; đã sửa confirm bù không tự áp chuỗi, ngoại lệ nộp tiền quản lý và cách hiểu mode ca trên schema đầy đủ |

Không chạy test runtime hoặc gọi database trong hạng mục tài liệu này; kết quả test ở bằng chứng cũ không được tính là thực chạy lại. Kiểm tra liên kết xác nhận đích file, không thay kiểm nội dung bằng chứng runtime.

## Database và giới hạn

Chỉ đọc source/tài liệu, sửa tài liệu và thao tác Git. Không gọi ứng dụng, query hoặc ghi database nguồn, không thay schema/dữ liệu nên không tạo SQL mới và không xóa bộ backup cũ. Rà soát plan không chứng minh mọi module UI đang dở đã đúng kênh; các điều kiện đó phải có kiểm chứng riêng khi người dùng yêu cầu tiếp tục triển khai.
