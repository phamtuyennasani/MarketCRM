# Đối soát nhận thừa và bù kiểm kê — B10.04–B10.07

Contract thực thi tiếp sau [trả nguồn B10.01–.03](transfer-returns.md). Kết quả kiểm thử phải được ghi vào evidence trước khi đóng checklist; tài liệu này không thay bằng chứng nghiệm thu.

## Hai trường hợp nguồn

- `AVAILABLE_STOCK`: nguồn xác minh hàng gửi thêm còn đủ tồn SELLABLE. Ghi xuất bổ sung từ nguồn sang TRANSIT rồi nhận bổ sung tại đích.
- `COUNT_CORRECTION`: nguồn đã chốt một điều chỉnh kiểm kê âm cho chính lượng xuất thiếu chứng từ. Hồ sơ dẫn dòng điều chỉnh âm đã POSTED, đúng nguồn/lô/SELLABLE, phiên kiểm kê POSTED, ca gốc CLOSED và movement gốc. Ghi bù phần sai tại ca hiện tại, xuất bổ sung, nhận bổ sung. Không sửa dữ liệu hay snapshot cũ.

Ví dụ nguồn21kg, thực gửi21 nhưng ghi xuất20; đích cân21 nhưng chỉ nhận vào sổ20, quan sát1kg ngoài tồn. Nguồn kiểm kê0 và đã điều chỉnh−1kg. Trước đối soát: nguồn0/đích20/TRANSIT0/EXCESS1. Chuỗi mới: bù+1nguồn; xuất−1nguồn/+1TRANSIT; nhận−1TRANSIT/+1đích. Sau đối soát:0/21/0/0. Không dùng xuất thêm từ tồn0 để thay cho việc sửa điều chỉnh sai có căn cứ.

## Hồ sơ và xác nhận

`transfer_compensations` giữ ý định bất biến: mã ổn định duy nhất trên dòng điều chuyển, EXCESS gốc, lô/sản phẩm/hai đầu, chế độ, dòng điều chỉnh âm nếu có, kg cần xử lý, tình trạng nhận SELLABLE/HOLD và lý do. Hồ sơ không dành hoặc tạo thêm hàng khi mới lập.

Mỗi đầu xác minh căn cứ của mình bằng `transfer_compensation_confirmations`, lưu actor, site/endpoint, plan_version, sequence, fingerprint và ghi chú. SOURCE cần quyền xem/đối soát/xuất/tồn tại nguồn; COUNT_CORRECTION thêm quyền điều chỉnh. DESTINATION cần xem/đối soát/nhận tại đích. Người kích hoạt chuỗi chỉ cần quyền đối soát tại đầu đang thao tác; không tự có quyền xác nhận thay đầu kia.

Hai fingerprint độc lập:

- SOURCE: ý định, dòng xuất gốc, bucket nguồn, dòng/phiên bản/chứng từ điều chỉnh và biên bản chốt gốc, movement gốc, lượng đã bù và còn được bù.
- DESTINATION: ý định, đúng EXCESS, receipt line/số cân/vị trí quan sát, lượng còn xử lý và bucket nhận.

Không đưa confirmation của đầu kia, trạng thái workflow, toàn bộ Transfer.version, giá vốn hoặc ca hiện tại vào hai fingerprint. Vì vậy lưu xác nhận không tự làm nó hết hiệu lực, và một đầu đổi ca đơn thuần không buộc đầu kia xác nhận lại. Nếu căn cứ nguồn thay đổi thì SOURCE phải xác minh lại; thay đổi quan sát đích thì DESTINATION xác minh lại. Quyền và trạng thái hoạt động của cả hai người xác nhận vẫn được kiểm lại lúc áp dụng.

## Chờ và tiếp tục

Lập hồ sơ và xác nhận căn cứ được phép khi một đầu chưa có ca hoặc đang kiểm kê, vì chưa ghi kho. Query tính `wait_reasons` hiện hành gồm endpoint/site/code/message; không tự chạy chuỗi khi vừa đủ điều kiện.

Preview cho biết các bước sắp ghi, ca hiện tại và mọi lý do đang chờ. Signed token300giây gắn actor/hồ sơ/nội dung và snapshot. Resolve kiểm lại dưới khóa; chưa sẵn sàng hoặc xác nhận hết hiệu lực thì lưu WAITING, không có stage/event kho. Khi được ghi kho, phải có hai ca OPEN hiện tại, mỗi ca thuộc đúng `STOCK_ONLY` hoặc `STOCK_AND_CASH` (hai đầu được khác chế độ), đúng snapshot và các xác nhận hợp lệ. Ca không cần chung kỳ kinh doanh; mỗi stage lưu ca/kỳ thật của đầu chịu trách nhiệm.

Kết quả WAITING đã commit vẫn là snapshot của yêu cầu đó. Retry cùng key không tự chuyển thành ghi kho khi ca mở sau này. Người vận hành đọc lại, preview và gửi yêu cầu tiếp tục mới. Hồ sơ chưa POSTED có thể hủy bằng lý do/người/thời gian riêng, không ghi đè lý do gốc. Hồ sơ đã POSTED không hủy bằng cách xóa chuỗi.

## Ba loại chứng từ và nguyên tử

`transfer_compensation_postings` có UNIQUE(hồ_sơ,stage) và mã chứng từ riêng. Chế độ COUNT có ba stage, AVAILABLE có hai stage:

| Stage | Stock event | Bút ghi |
|---|---|---|
| COUNT_CORRECTION | COUNT_COMPENSATION | +q SOURCE SELLABLE, tham chiếu dòng điều chỉnh âm gốc |
| SUPPLEMENT_DISPATCH | TRANSFER_ADDITIONAL_DISPATCH | −q SOURCE SELLABLE/+q TRANSIT SELLABLE |
| SUPPLEMENT_RECEIPT | TRANSFER_ADDITIONAL_RECEIPT | −q TRANSIT SELLABLE/+q DESTINATION SELLABLE hoặc HOLD |

Source type chung `TRANSFER_COMPENSATION_POSTING` có resolver/proof theo từng stage. Stage đầu kiểm nguồn gốc và giới hạn; stage sau kiểm chính xác các event/movement tiền nhiệm và trạng thái bucket sau tiền nhiệm. Posting snapshot do server lập lưu căn cứ/confirmations/ca/bucket trước chuỗi. Không đưa lượng do các stage của chính chuỗi vừa tạo vào phép kiểm fingerprint ban đầu.

PostStockEvent chạy dưới danh tính người xác nhận đúng đầu; stage.posted_by lưu người đó, created_by và header.applied_by lưu người kích hoạt. Toàn bộ stage docs,2/3events, link giải EXCESS, cập nhật trạng thái/ledger, audit, request result và outbox nằm trong một outer CommandRunner. Không gọi lồng các public action DispatchTransfer/ReceiveTransfer/CloseShift. Lỗi ở bất kỳ bước nào phải rollback toàn bộ.

Lượng bù lũy kế không vượt trị tuyệt đối dòng điều chỉnh âm gốc; lượng nhận bổ sung không vượt EXCESS chưa giải quyết. Khóa hai Site theo thứ tự trước ca/transfer/hồ sơ/căn cứ, rồi locations/lots/balances theo protocol chung. Hai hồ sơ tranh cùng EXCESS hoặc cùng dòng điều chỉnh không được cùng dùng một lượng.

## Reader và truy vết

Giữ `transfer_lines.dispatched_qty`, receipt line và biên bản gốc bất biến. Reader cộng thêm stage của hồ sơ POSTED:

`D_hiệu_lực = D_gốc + xuất_bổ_sung`; `R_hiệu_lực = R_gốc + nhận_bổ_sung`.

`TRANSIT = D_hiệu_lực − R_hiệu_lực − hao_hụt_vận_chuyển − nguồn_nhận_trả`.

Nhận bổ sung giải đúng EXCESS bằng link `COMPENSATION_RECEIPT`; không gọi logic nhận thêm cho SHORT để xử lý quan sát thừa. Phiếu điều chuyển chỉ COMPLETED khi hết TRANSIT, reservation và mọi SHORT/EXCESS. Stage POSTING hoặc metadata hồ sơ chờ không được cộng vào tồn.

CRM có một hồ sơ dẫn tới phiếu điều chuyển, khai báo nhận thừa, kiểm kê/biên bản chốt gốc trong quyền xem và từng chứng từ bù/xuất/nhận. Trang posting chi tiết hiển thị mỗi movement theo lô/vị trí/tình trạng/kg. Giữ mã lô, FIFO và giá vốn gốc.

## Endpoint hiện hành

API dưới `/api/v1`, auth/device và Idempotency-Key theo nền hiện có. Input/query dùng allowlist; kg là chuỗi thập phân, không nhận movement tùy ý từ client.

| Endpoint | Mục đích |
|---|---|
| GET `/transfers/{transfer}/compensation-options?site_id=…` | EXCESS và các dòng điều chỉnh âm liên quan đúng nguồn/lô; yêu cầu quyền đối soát ở điểm thao tác |
| POST `/transfers/{transfer}/compensations` | Lập ý định, common version là phiên bản Transfer |
| GET `/transfers/{transfer}/compensations/{compensation}` | Cùng read snapshot: căn cứ đã lược dữ liệu, fingerprints, xác nhận, trạng thái chờ và stage docs |
| POST `…/{compensation}/confirm` | Xác nhận own endpoint theo basis_fingerprint/ghi chú |
| POST `…/{compensation}/preview` | Preview chuỗi/readiness và cấp signed token, không ghi kho |
| POST `…/{compensation}/resolve` | Lưu WAITING hoặc áp dụng toàn chuỗi; replay trước điều kiện ghi hiện tại |
| POST `…/{compensation}/cancel` | Hủy hồ sơ chưa áp dụng, giữ lịch sử |
| GET `…/{compensation}/postings/{posting}` | Đọc đúng child/stage/event/movements thuộc hồ sơ trong quyền xem |

Các lệnh sau lập dùng version của hồ sơ. Registry lookup thêm `transfers.compensation.create`, `.confirm`, `.resolve`, `.cancel`. Replay/lookup chỉ cần quyền đọc hiện tại tại ít nhất một đầu, không đòi ca cũ hoặc quyền ghi còn hiệu lực. Response WAITING/POSTED của lệnh gốc không bị viết lại khi hồ sơ được tiếp tục sau đó.

Migration mới190000 mở rộng core sau180000; M07 và migration trả nguồn đã áp dụng không bị sửa. Down từ chối lịch sử compensation/event/link trước DDL. Kiểm thử schema/down chỉ chạy database được guard, không rollback/reset dev.

B19 giữ nguyên chuỗi bù kho trong ca tiền: chỉ thay allowlist mode, không ghi quỹ hoặc nợ. Snapshot token vẫn lưu exact mode/version của từng ca và source proof kiểm lại nguyên vẹn. [Kiểm thử B19](evidence/B19-transfer-modes-20261203.md) gồm CASH↔STOCK_ONLY, CASH↔CASH và hồi quy hai tiến trình hiện có.
