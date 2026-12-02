# Nguồn ghi kho đảo và trả hàng B08

Ba resolver được đăng ký tường minh trong `StockSourceRegistry`. Không thêm cờ client hoặc ngoại lệ `COUNTING`; cả ba nguồn cần ca hiện tại `OPEN` theo `PostStockEvent`.

| Event | Source | Bằng chứng |
|---|---|---|
| `SALE_VOID` | `SALE_CORRECTION` | Correction `VOID/POSTED`, actor ghi sổ, xác nhận chưa giao, cùng Sale/điểm/ca/kỳ gốc |
| `SALE_RETURN` | `SALE_RETURN` | Return `POSTING`, actor nhận, Sale gốc, toàn bộ fragment và tổng đã lưu |
| `WASTE` | `SALE_RETURN_WASTE` | WasteDocument liên kết Return `POSTING`, đúng version/actor, đúng mọi fragment `DESTROY` và event nhận đã tồn tại |

Resolver kiểm lại scope sau khi khóa Sale trước Return/Correction, khóa dòng theo thứ tự ổn định và so toàn bộ movement theo bucket site/location/lot/condition. Thiếu, thừa, lặp, sai dấu, sai tình trạng hoặc sai ca/kỳ đều bị từ chối. Không lấy dữ liệu client làm nguồn chứng minh và không tạo lô/FIFO mới.

VOID phải có đủ mọi SaleItem gốc, đúng kg và tiền gốc, không có Return đã POSTED. Rebuild `SaleCorrectionState` loại trừ chính VOID hiện tại để kiểm source fingerprint, basis và tiền hiệu lực bị đảo. Chứng từ PRICE không được dùng làm nguồn nhập lại kho.

Return phải giữ SaleItem/lô/sản phẩm, location tại điểm bán gốc và lượng lũy kế trước/sau không vượt lượng bán. `SELLABLE` vào SELLABLE; `HOLD` và `DESTROY` vào HOLD. Rebuild trạng thái từ lịch sử đã POSTED và chạy cùng allocator để đối chiếu từng fragment, basis, tiền base/net/linked, thứ tự server và source fingerprint. Header `POSTING` hiện tại được loại khỏi lịch sử, sau đó action chuyển `POSTED` chỉ khi toàn bộ nhận/hao hụt thành công.

Với DESTROY, proof yêu cầu event thực `SALE_RETURN/SALE_RETURN` cùng actor và đúng toàn bộ movement nhận trước khi cho phép WASTE. Một số dư HOLD tồn tại từ trước không thay cho bằng chứng này. Mỗi WasteLine giữ `sale_return_line_id` riêng, đúng reason của fragment, qty, nguồn và chuỗi before/after bắt đầu từ số dư HOLD hiện tại. Movement có thể gộp bucket nhưng không làm mất reason từng fragment. Normal `WASTE_DOCUMENT` từ chối mọi header hoặc dòng đã liên kết Return/kiểm kê, kể cả header thường bị giả để chứa dòng nguồn dẫn xuất.

PostStockEvent chỉ tham gia transaction của action. Header/fragment, bút nhận, hao hụt, số dư, audit, binding ảnh và kết quả request cùng rollback nếu một proof thất bại. Replay được CommandRunner xử lý trước handler mới bằng current read ACL; không đăng ký push mới hay truy vấn schema payments tại B08.

Kiểm thử riêng `backend/tests/Feature/Core/SaleReturns/StockSourcesTest.php` dùng action thực để tạo nguồn, đối chiếu movement, lý do/chain của nhiều DESTROY cùng lô, money/fingerprint giả mạo, PRICE giả VOID và thử hủy bằng HOLD cũ trước khi event nhận được ghi. Kết quả thực chạy được ghi trong bằng chứng B08, không suy ra từ việc source đã hiện hữu.

`backend/tests/Concurrency/Core/SaleReturns` có 9 tình huống hai tiến trình: VOID/Return theo hai thứ tự, hai Return tranh lượng cuối, PRICE/Return theo hai thứ tự và Return/PRICE cạnh tranh Begin theo hai thứ tự mỗi loại. Harness dùng fixture đã commit, barrier có timeout và MySQL PROCESSLIST để chứng minh chờ khóa Site; kiểm kết quả chứng từ, rollback claim/audit/ledger và snapshot doanh thu theo thứ tự thực. Không dùng sleep để chọn bên thắng hoặc exception giả làm bằng chứng cạnh tranh.
