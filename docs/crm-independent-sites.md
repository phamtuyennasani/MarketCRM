# Sạp độc lập: bỏ điều chuyển hàng giữa các sạp

Quyết định mới nhất của khách hàng được người dùng xác nhận ngày 04/12/2026: **không chuyển sản phẩm/hàng giữa các sạp; sạp nào bán hàng của sạp đó**. Áp dụng cho CRM, Flutter, API và tác vụ nền. Tài liệu này thay mọi yêu cầu điều chuyển còn trong plan/contract cũ, gồm ngoại lệ Admin đóng trả nguồn hoặc áp bù điều chuyển. Đây là cập nhật phạm vi, **chưa triển khai hoặc kiểm chứng runtime**.

## Quy tắc hiện hành

| Nội dung | Phạm vi |
|---|---|
| Danh mục | Sản phẩm, nhà cung cấp và khách sỉ vẫn dùng danh mục chung; cùng sản phẩm có thể bán ở nhiều sạp |
| Nhập hàng | Phiếu nhập thuộc một sạp; Admin được nhập trực tiếp trên CRM, nhân viên nhận qua Flutter theo quyền. Nhà cung cấp giao nhiều sạp thì mỗi sạp có phiếu/lô và số lượng riêng |
| Lô và tồn | Lô nhập mới và số dư thuộc sạp nhận; không chuyển lô, chuyển số dư hoặc tạo kho chung để các sạp cùng xuất bán. Gộp lô chỉ trong cùng sản phẩm/sạp tại danh sách tồn |
| Bán hàng | Nhân viên có một sạp hiện hành; FIFO chỉ lấy SELLABLE của chính sạp đó. Sạp A hết hàng không được lấy tồn sạp B, kể cả cùng mã sản phẩm |
| Điều chỉnh tồn | Admin sửa sai trong từng sạp bằng phiếu có lịch sử/lý do/ghi chú. Không dùng hai phiếu tăng/giảm, đổi sạp trên chứng từ/lô hoặc phiếu nhập giả để luân chuyển hàng giữa sạp |
| Đơn và khách trả | Đơn giữ sạp bán gốc và lịch sử; [trả/hoàn CHO_KH_CHOT](crm-counter-returns.md) về actor/duyệt/lượng/tiền/nợ/thời điểm ghi, không mặc định xử lý ngay hay Admin duyệt |
| Tiền và công nợ | Giữ sổ tiền/nợ theo khách và sạp, lịch sử ghi/trả nợ và số còn lại. Không tự chuyển hoặc bù nợ giữa sạp; bàn giao tiền theo ca là nghiệp vụ riêng, không bị bỏ cùng điều chuyển hàng |
| CRM tổng hợp | Admin vẫn xem tổng toàn hệ thống, lọc từng sạp và so sánh sản phẩm/đơn/dòng tiền/công nợ. Tổng tồn là cộng tồn các sạp để thống kê, không tạo quyền bán từ kho của sạp khác |

Không thay đổi quyền Admin quản lý sạp/sản phẩm/NCC/nhân viên/khách sỉ, nhập kho trực tiếp, giá vốn/giá bán dự kiến theo sản phẩm/lô hoặc điều chỉnh tồn có chứng từ. Việc phân công lại nhân viên không di chuyển hàng, đơn hay số nợ lịch sử sang sạp mới.

## Các chức năng loại khỏi phạm vi

- Tạo/sửa/hủy nháp và xuất/nhận điều chuyển hàng giữa sạp; nhận nhiều lần, khai báo thiếu/thừa hoặc kiểm hàng điều chuyển.
- Kho/hàng đang chuyển `TRANSIT`, hao hụt vận chuyển giữa sạp và các KPI/công việc chờ nhận chuyển.
- Trả điều chuyển về nguồn, xác nhận phần còn lại và đóng phần trả chưa nhận.
- Hồ sơ bù điều chuyển, xác minh hai đầu, preview/apply/resolve/cancel chuỗi bù và chứng từ con.
- Menu, nút, biểu mẫu, thông báo, tác vụ push và luồng Flutter/API ghi mới cho các nghiệp vụ trên. Không giữ riêng một ngoại lệ điều chuyển cho Admin.

HOLD/SELLABLE trong cùng sạp, nhập NCC, hao hụt/kiểm kê và bàn giao tiền vẫn theo [phạm vi Admin](crm-admin-scope.md) và [ma trận kênh](crm-office-workflow.md). Trả/hoàn chờ KH chốt riêng, không là luồng đã duyệt.

## Tác động thiết kế và triển khai

1. **Giao diện:** bỏ nhóm/đích điều chuyển, trả nguồn, bù hai đầu và cột chờ chuyển trong màn tác nghiệp hiện hành của CRM/Flutter. Nhóm kho tập trung tồn/lô, nhập, điều chỉnh, kiểm kê và lịch sử từng sạp. Bộ lọc xem tổng không đổi sạp ghi.
2. **Quyền và hợp đồng:** mọi lệnh ghi điều chuyển phải bị từ chối trên web, API, URL cũ, snapshot, retry và entry point nền sau khi triển khai. Không hướng dẫn “dùng Flutter” cho chức năng đã bỏ ở cả hai kênh. Chốt cách trả lỗi/khả năng đọc kết quả lịch sử trong contract; không nhận command mới chỉ vì role/quyền cũ còn tồn tại.
3. **Dữ liệu nguồn:** ràng buộc sạp của phiếu nhận/lô mới và scope tồn bán tại server; kiểm mọi đường đổi sạp, import và điều chỉnh. Không đổi sạp của lô/chứng từ đã ghi, không clone nguồn nhập để bán ở sạp khác. Thiết kế migration/proof/query phù hợp dữ liệu thực tế khi được triển khai.
4. **Báo cáo hiện hành:** nhập/xuất/tồn của sạp không có phát sinh điều chuyển mới. Đối chiếu tồn từ số đầu và chứng từ/ledger tăng–giảm hợp lệ; giữ đầy đủ số liệu trả/đảo lịch sử nếu có. Quy tắc ghi kho cho trả/hoàn mới đang CHO_KH_CHOT, không tự áp công thức cũ làm yêu cầu hiện hành. Tổng hệ thống là tổng các sạp cùng mốc đọc/quyền; đơn/nợ/tiền tách đúng nguồn.
5. **Lịch sử:** không xóa bảng, ledger, chứng từ hoặc bằng chứng cũ vì bỏ chức năng. Nếu có dữ liệu điều chuyển/TRANSIT đang tồn tại, phải audit và lập phương án chuyển tiếp/đối chiếu riêng trước rollout. Không giả định TRANSIT bằng 0, tự nhận/đóng/bù hoặc bỏ số cũ khỏi đối chiếu để làm báo cáo mới khớp. Màn xem lịch sử nếu cần là chỉ đọc, không khôi phục quy trình điều chuyển.

## Nghiệm thu theo phạm vi mới

- Hai sạp cùng sản phẩm có tồn riêng. Sạp A có 0, sạp B có 200: nhân viên A không bán được bằng hàng B; sửa site/lot/version trong payload hoặc replay không vượt scope.
- Hai lô 100 + 100 tại A hiển thị Tồn 200 tại A; hàng B không gộp vào dòng A. Admin xem tổng/lọc vẫn khớp sổ từng sạp.
- Admin nhập/điều chỉnh tại A chỉ thay đổi chứng từ/ledger/tồn A; không sinh movement hoặc thay số dư B. Điều chỉnh không là đường điều chuyển thay thế.
- Các lệnh điều chuyển/trả nguồn/bù/đóng phần còn lại bị từ chối ở mọi kênh/actor, kể cả Admin, token cũ, URL/snapshot và retry; không tạo thêm chứng từ, movement, tồn hay sự kiện nghiệp vụ.
- Nhập NCC, bán FIFO, giá theo lô, kiểm kê/hao hụt và tiền/nợ độc lập tiếp tục kiểm trong một sạp. Trả/hoàn chờ KH chốt; không tự nghiệm thu actor/duyệt/tác động mới theo contract cũ. Không bỏ module còn áp dụng vì từng dùng chung module với điều chuyển.
- Thông báo/menu/bộ lọc thao tác không còn điều chuyển. Dữ liệu điều chuyển lịch sử nếu có vẫn đọc/đối chiếu được đúng quyền, không tự tạo thay đổi vật lý khi mở trang hoặc phát lại job.

Giữ **149 mã** và kết quả nghiệm thu cũ để đối chiếu lịch sử; dùng [bảng phạm vi nghiệm thu](acceptance.md) đánh dấu kịch bản điều chuyển đã bỏ và phần ghép còn giữ. B **210/278**, RW **13/46**, Flutter **0/68** là baseline của phạm vi cũ, không phải mẫu số hoặc mức hoàn tất được tính lại cho yêu cầu mới. Không tick thêm, tự tuyên bố đạt G-KHO/G-CRM/G-APP hiện hành hoặc lấy test điều chuyển cũ làm điều kiện phải phục hồi tính năng. Chốt lại danh mục công việc/tiêu chí áp dụng trước khi tiếp tục triển khai.

[Tiến độ và phần chờ](implementation-progress.md); [bằng chứng sửa plan](evidence/CRM-independent-sites-plan-20261204.md).
