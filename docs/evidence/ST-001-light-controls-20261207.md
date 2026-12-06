# ST-001-C — Dashboard Sáng: chi tiết cảnh báo và control nội trang

Ngày kiểm: 07/12/2026. Base: `fea101e0fecba026235f93209690960505720c2f`. Revision của mốc là commit chứa tài liệu này. Tiếp nối [mốc nền ST-001-A](ST-001-light-foundation-20261207.md); vẫn chỉ làm ST-001, chưa triển khai ST-002. Đóng phạm vi **trình bày bản Sáng và điều khiển tại trang**, chưa đóng toàn bộ workflow/cặp Sáng-Tối100%.

## Kết quả triển khai

Bốn đầu việc lấy thêm chi tiết từ cùng snapshot Laravel: tối đa hai mã lô quá hạn và số còn lại; sạp/sản phẩm/chênh lệch của kiểm kê SUBMITTED hoặc kiểm quỹ; tên sạp giữ HOLD; nghĩa vụ hoàn/đã chi/còn lại của khoản hoàn lâu nhất chưa chi. Tiền hoàn là trạng thái tại cutoff của mọi kỳ, không lấy dòng phát sinh trong riêng kỳ đang xem. Nhãn “hoàn trả hàng” chỉ dùng khi mọi khoản chưa chi đều là RETURN thực; VOID/sửa phiếu thu hoặc phạm vi trộn dùng “hoàn tiền”, không bỏ nghĩa vụ để khớp chữ mẫu.

Tên khách chỉ xuất hiện khi đủ `customers.view` trên toàn phạm vi; manage-only và payments-only không mở tên. Kiểm lại quyền sau snapshot. Cảnh báo và navigation lô giá dùng `costs.view` đúng với Office list API. CSV có cùng chi tiết được che theo quyền, cùng trạng thái COUNTING/SUBMITTED và fingerprint bao gồm preview.

Đổi sạp/ngày xóa kỳ cũ, trả trang về 1 để server chọn kỳ hợp lệ. Ngày lịch sử dùng cuối ngày UTC+7 với microsecond. Ngày lỗi có một toast Việt tự đóng sau 5 giây, mô tả accessible, viền đỏ và focus về ô ngày. Lỗi tải có một banner/Retry; retry phục hồi focus. CSV chụp bộ lọc bất biến và hủy khi đổi bộ lọc, phân trang hoặc unmount. Dropdown dùng một điểm focus ảo, có lựa chọn xóa và retry đúng trang tải thêm. Bảng có vùng cuộn bằng bàn phím.

## Đối chiếu Stitch và ảnh attachment

Mẫu vẫn là [frame Dashboard trong Stitch](https://stitch.google.com/projects/12100456644064816762), node `node_8221554280129981611`; không thiết kế lại. Đã xem cạnh nhau frame render gốc và Vue ở 1280×1024. Bảy vùng lớn tiếp tục khớp rect của [đặc tả](../design/stitch-ST-001-light.md). Ô ngày sửa đúng rộng 134px, `appearance:none`, số tabular, font Source Code Pro12/16 w500.

Bốn ảnh Su su/Cà rốt/Bắp cải/Khoai tây được chụp nguyên vùng 48×48 từ frame render đã duyệt, không resize/chỉnh ảnh. Đây là **thumbnail dùng QA**, không phải bản gốc 512px hoặc asset hard-code trong sản phẩm. Đã đưa qua `StoreProductImage` và `SaveCatalogEntry` thật ở `marketcrm_browser_test`, giữ nguyên trường sản phẩm. Dashboard trả URL attachment Office; bốn ảnh HTTP200, bytes/SHA trùng, private/no-store/nosniff; anonymous401. Replay giữ attachment và version. Source ứng dụng không chứa các URL attachment fixture.

Đã bổ sung một phiếu RETURN thật qua domain trong database browser: giá trị390.000đ, DEBT_FIRST cấn341.000đ còn dư nợ0đ, nghĩa vụ hoàn49.000đ chưa chi. Cả bốn đầu việc có dữ liệu, preview hiện đúng khách/phải hoàn49.000đ/đã chi0đ/còn49.000đ. Bảy rect và chiều cao bốn ô cảnh báo vẫn khớp; sau khi font/ảnh tải đủ, bốn ảnh48×48 đều hiển thị. Replay không thêm bản ghi, không sửa chứng cứ cũ. Các số này chỉ phục vụ QA, không phải số vận hành hoặc số demo hard-code.

| Thumbnail QA | Ảnh chụp nguyên48×48 | Bytes |
|---|---|---:|
| Su su | ![Su su](assets/ST-001-light-controls-20261207/ST001-SP-01.jpg) | 814 |
| Cà rốt | ![Cà rốt](assets/ST-001-light-controls-20261207/ST001-SP-02.jpg) | 886 |
| Bắp cải | ![Bắp cải](assets/ST-001-light-controls-20261207/ST001-SP-03.jpg) | 829 |
| Khoai tây | ![Khoai tây](assets/ST-001-light-controls-20261207/ST001-SP-04.jpg) | 939 |

## Kiểm trực tiếp trong browser

| Ca kiểm | Kết quả quan sát |
|---|---|
| Ảnh thật và bố cục | 4/4 ảnh tải đủ48×48 qua URL backend; 7 rect ở1280×1024 khớp frame gốc |
| Phân trang sạp | Sau hiển thị5–6/6, Trước/Sau theo biên trang |
| Ngày trước kỳ đã chọn | Request bỏ kỳ cũ, page1, cutoff `23:59:59.999999+07:00`; không404, KPI ghi chưa có kỳ |
| Ngày rỗng | Một toast, viền đỏ, `aria-invalid`/`aria-describedby`, focus ngày; toast tự tắt, sửa hợp lệ xóa lỗi |
| Chọn/xóa sạp bằng phím | ArrowDown/Enter chọn, ArrowUp/Enter xóa; active-descendant đúng, trả focus trigger; Escape đóng |
| Tải thêm dropdown lỗi | Fault injection UI: trang1 có20 lựa chọn, trang2 trả503; Retry vẫn gọi trang2, kết quả21 lựa chọn +1 xóa, không trùng/mất, focus ô tìm |
| CSV409 | Fault injection UI: không file, một banner tải lại, không toast trùng; nút xuất bị khóa đến khi tải lại |
| CSV403 / HTTP200 sai định dạng | Fault injection UI: một toast Việt phù hợp, không tải HTML/thông báo Forbidden nguyên bản |
| CSV thật | HTTP200 `text/csv`; file `tong-quan-toan-cho-2026-12-07.csv`, BOM,1976bytes,33dòng; có khoản hoàn49000 và nhãn chờ duyệt/đang bán/đã chốt |
| Data500 và retry | Fault injection UI: một banner, không toast trùng/nhãn thiếu quyền sai; retry lỗi focus Retry, thành công focus main |
| Hủy CSV đang chờ | Giữ request bằng interception rồi phân trang; request cũ `ERR_ABORTED/canceled`, nút về XuấtCSV, không toast hoàn thành cũ |
| Sạp A chậm → sạp B | Giữ request A bằng interception, chọn B; A bị hủy `ERR_ABORTED`, chỉ B được hiển thị; request mới bỏ kỳ cũ |
| Tìm không có kết quả | API thật trả rỗng, hiển thị thông báo; Escape trả focus, chọn Tất cả trở về phạm vi6sạp |
| Mobile390×844 | Không tràn ngang trang; drawer modal/workspace inert; menu chưa làm đóng và trả focus; Shift+Tab vòng từ brand về account; Escape đóng |
| Cuộn bảng bằng phím | Vùng bảng nhận focus, ArrowRight tăng scrollLeft0→40, trang giữ bề rộng390 |
| Reduced motion | Browser emulation `reduce`: sidebar/toast transition và animation0s; đã khôi phục thiết lập/viewport sau kiểm |

Fault injection chỉ kiểm phản hồi UI, không thay chứng cứ domain và không được ghi thành kiểm response thật của backend. Các pattern interception đã được gỡ. Bản Tối chưa triển khai. Các đích chưa có màn Stitch tiếp tục báo đang hoàn thiện; không coi toast đó là workflow thành công.

## Kiểm tự động và checkout biệt lập

[Kết quả, hash source và JUnit](assets/ST-001-light-controls-20261207/checks.json) ghi rõ revision kiểm, phạm vi và từng lượt; các lượt có ca trùng nhau, không cộng thành tổng số test riêng biệt.

| Phạm vi | Kết quả |
|---|---|
| Refund mọi kỳ/quyền, correction/mixed, unavailable và CSV/fingerprint | PASS5 targets /76 assertions |
| Sau bổ sung batch phân loại RETURN/VOID | PASS2 targets /23 assertions |
| Cảnh báo vận hành và quyền xem giá | PASS1 target /22 assertions tại mốc query vận hành cuối |
| Checkout biệt lập: CSV thật + positive RETURN/privacy | PASS2 tests /30 assertions |
| PHPStan5 file ứng dụng thay đổi | PASS0 lỗi |
| Pint6 file backend/test | PASS |
| TypeScript + Vite trên checkout biệt lập | PASS |
| Hash20 source nền Dashboard main ↔ checkout | Khớp trước/sau test; không kéo source WIP khác vào kiểm |
| Checklist89 cặp/178 frame, link tài liệu và diff | PASS;0 cặp được tick hoàn tất |

Checkout ở baseline `5b617a6` cộng đúng source nền/refinement ST-001; vendor copy thật, App/Tests autoload từ checkout. Guard xác nhận `APP_ENV=testing` và database thực `marketcrm_test`; không dùng database nguồn hoặc browser cho các test này. Không chạy lại full suite. Build cuối đã được dùng để kiểm browser, giữ nguyên hot file/Vite đang chạy của người dùng.

## Phạm vi còn chờ

Đã chốt hình thức và control tại trang bản Sáng sau đối chiếu thực tế và rà độc lập; có thể chuyển tuần tự sang ST-002 Sáng. Cặp Sáng/Tối vẫn `[ ]`, tổng0/89 cặp; chưa chốt ST-001 toàn phạm vi100%. Các ca local đã kiểm được ghi cụ thể phía trên; không suy ra đã kiểm mọi biến thể lỗi401/419/offline, hủy export khi unmount hoặc mọi tổ hợp quyền từ các ca đại diện. Đây không phải blocker local mới sau khi đã kiểm nhánh lỗi/hủy tương đương và rà source. Màn đích thuộc các ST riêng: ST-003/004/009/011/014/023/027 và các mục navigation còn pending. Không coi toast “đang hoàn thiện” là workflow đã xong; quản lý phụ thuộc riêng và nối/kiểm lại khi mỗi màn đích được triển khai. Bản Tối thực hiện trong đợt Tối theo yêu cầu làm Sáng trước.

Chỉ thay source/fixture test/browser. Database ứng dụng nguồn không đổi, không backup/dọn SQL. Giữ nguyên WIP khác và file môi trường bị xóa trước đó.
