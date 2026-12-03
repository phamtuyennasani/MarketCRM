# Giá nhập và báo cáo — B11

Trạng thái03/12/2026: B11 hoàn tất local trên MySQL9.6.0 với native InnoDB FK ON. [Bằng chứng](evidence/B11-costs-reports-20261202.md) phân biệt113 testcase có lượt PASS qua nhiều tập với một lượt toàn bộ sạch; fullDusk27/773 đã đạt. Checklist duy nhất ở [plan kỹ thuật](../PLAN_KY_THUAT_CRM_FLUTTER.md); [fullCore881/10247 vàG-KHO đã đạt tạiB12](evidence/B12-warehouse-acceptance-20261203.md).

## 1. Giá của một lô dùng chung các điểm

`POST /api/v1/lots/{lot}/costs` nhận `site_id`, `version` hiện tại của lô, `unit_cost` dạng chuỗi thập phân không âm tối đa4 chữ số lẻ và `reason` không trống tối đa500 ký tự. Dùng `Idempotency-Key` hoặc `request_key`; nếu có cả hai thì phải giống nhau. Không nhận thời điểm hiệu lực do client gửi.

- `0` là đã biết giá. Không dùng `null` hoặc chuỗi trống để thay thế giá chưa biết.
- Cần `costs.manage` tại điểm có nguồn nhập/tồn đầu đã chốt hoặc có lịch sử sổ kho của lô. Không đòi hỏi còn tồn hoặc có ca OPEN; lô đã bán hết vẫn được bổ sung giá.
- Giá áp dụng cho toàn bộ lô ở mọi điểm bán, kể cả phần đã bán/điều chuyển. UI giải thích phạm vi này trước khi lưu.
- Khóa lô, kiểm version, thêm phiên giá tăng dần, cập nhật phiên hiện hành, audit, request result và yêu cầu tính vốn trong cùng transaction. Ghi actor, thời điểm máy chủ UTC và lý do; không sửa phiên cũ.
- Đổi giá không sửa số lượng, giá bán, doanh thu, FIFO hoặc snapshot chốt ca. Pointer kết quả tính vốn cũ được xóa khi đổi phiên; job mới không tăng version nghiệp vụ của lô.
- Giá ban đầu khi nhận hàng/tồn đầu cũng tạo yêu cầu tính vốn trong transaction gốc, giữ version ban đầu của lô bằng1.

`GET /lot-costs?site_id=...` mặc định liệt kê PENDING, kể cả hết hàng. Có `status=PENDING|KNOWN|ALL`, `search`, `product_id`, `overdue`, phân trang. Quyền nhập giá cho phép tìm lô và xem kết quả lệnh mình đã gửi; giá lịch sử/giá hiện hành chỉ hiện với `costs.view`. `stock.market.view` không cấp quyền giá.

Danh sách có ngày nhận đã lưu, bộ lọc `supplier_id`, `from_date`, `to_date`; lọc NCC cần quyền xem NCC. Trong quyền kho có lượng nhập tại điểm, bán sau đảo, khách trả, hao và tồn theo ledger trong cùng snapshot. TRANSIT của chuyến liên quan chỉ hiện khi có cả quyền kho/điều chuyển tại điểm. Không dùng tổng kg toàn lô để giả làm số lượng của riêng điểm nhận điều chuyển.

`GET /lots/{lot}/costs?site_id=...` trả lịch sử bất biến trong quyền xem giá và trạng thái yêu cầu tính vốn hiện tại. CRM ở `/crm/lot-costs` và `/crm/lot-costs/{lot}`.

`POST /lot-costs/bulk` nhận `{site_id,rows:[{lot_id,version,unit_cost,reason,request_key}]}`, tối đa50 lô, không trùng lô/key. Mỗi dòng chạy một transaction và key riêng. Response HTTP200 có `data[]` chứa `index`, `lot_id`, `request_key`, `status` và `result` hoặc `error` từng dòng. Một dòng lỗi không đảo các dòng đã lưu. Khi chưa rõ kết quả, giữ nguyên nội dung/key dòng đó để gửi lại hoặc tra `/request-results` với operation `inventory.lot-cost.post`.

## 2. Yêu cầu tính vốn bền vững

Ba bảng `lot_valuation_requests`, `lot_valuation_runs`, `lot_valuation_rows` lưu yêu cầu, kết quả phiên giá cụ thể và manifest bút ghi. Composite FK kiểm đúng lô/phiên giá; dòng snapshot giữ đơn giá và giá trị chính xác `qty_delta × unit_cost` ở7 chữ số lẻ.

Worker claim lease trong transaction ngắn rồi thả khóa trước khi đọc sổ. Tính bằng report snapshot READ ONLY. Khi publish, khóa Lot trước request, kiểm token/lease và ghi run/dòng một lần. Job phiên cũ vẫn có thể lưu kết quả lịch sử, chỉ được gắn `lots.current_valuation_run_id` nếu phiên đó vẫn là `current_cost_version_id`. Job lặp hoặc lease cũ không được đè kết quả của worker mới.

Ghi yêu cầu và commit giá không phụ thuộc enqueue thành công. `crm:recover-lot-valuations` phục hồi PENDING, FAILED đến hạn, RUNNING hết lease và các lô KNOWN thiếu yêu cầu do nâng cấp từ dữ liệu cũ. Scheduler mỗi phút. Sau tối đa5 lần lỗi tự động, giữ FAILED để xử lý nguồn; operator dùng `--retry-failed` sau khi sửa căn nguyên. Kết quả job là lịch sử/cache theo snapshot nguồn; báo cáo trực tiếp vẫn đọc ledger, không tái dùng lượng tồn cũ chỉ vì cùng phiên giá.

## 3. Hai mốc thời gian độc lập

- `as_of`: chỉ đọc phát sinh kho/doanh thu đã ghi tới mốc này, chung cho SITE/TRANSIT và các điểm trong phạm vi.
- `cost_as_of`: chọn phiên giá có `recorded_at ≤ mốc`, sắp `recorded_at DESC, version DESC`. Cùng timestamp thì lấy version lớn hơn. Mặc định là thời điểm hiện tại, độc lập với `as_of`.
- `data_as_of`: mốc máy chủ đọc snapshot báo cáo. Một báo cáo nhiều SQL chạy trên kết nối `mysql_report`, cùng database, REPEATABLE READ và `WITH CONSISTENT SNAPSHOT, READ ONLY`; luôn commit/rollback khi kết thúc. Kết nối ghi giữ READ COMMITTED.

Ví dụ bán2kg khi chưa có giá và chốt ca: truy cùng `as_of`, trước khi nhập giá thì giá vốn chưa xác định; tại phiên10.000đ/kg là20.000đ; sau phiên12.000đ/kg là24.000đ. Biên bản ca gốc vẫn giữ PENDING. Báo cáo chốt ca đọc snapshot riêng, không bị restatement.

API kho cũ `/inventory/balances` và `/inventory/movements` cũng chọn giá bằng `cost_as_of`; `as_of` chỉ lọc số lượng. Tồn toàn chợ công khai theo quyền kho không nhận/trả thông tin giá.

## 4. Báo cáo và quyền

`GET /api/v1/reports/{kind}`, CRM `/crm/reports/{kind}`; `kind=dashboard|sales|stock|costs|waste|transfers`. Landing `/crm/dashboard` hiển thị báo cáo phù hợp quyền; tài khoản chưa có quyền báo cáo giữ màn hình khởi đầu.

Filter chung: `site_ids[]`, sản phẩm/lô/nhà cung cấp, trạng thái SELLABLE/HOLD, `as_of`, `cost_as_of`, `include_costs`, phân trang. `business_period_id` hoặc cặp `from_period_id`/`to_period_id` dành cho báo cáo có phần bán. Không chọn kỳ nghĩa là toàn bộ lịch sử trong snapshot, hiển thị rõ phạm vi; UI mặc định chọn kỳ mới nhất. Bộ lọc người bán/khách chỉ áp dụng phần bán, không thay nghĩa tồn toàn điểm. Kỳ ca giữ nhãn hai ngày; không cắt tự động ở0h. Nhập xuất có `from_at` để phân tồn trước mốc và phát sinh trong khoảng.

Mỗi điểm được chọn cần `reports.view` và quyền nghiệp vụ của loại báo cáo. Không có điểm riêng tư trong scope hoặc trạng thái ca trả về. Xem doanh thu cần `sales.view`; kho/hao hụt cần `stock.view`; điều chuyển cần quyền tương ứng; báo cáo vốn cần cả quyền giá. Lọc/hiện thông tin khách, nhà cung cấp cần quyền xem tương ứng.

Nếu thiếu `costs.view` tại bất kỳ điểm đã chọn, báo cáo lượng/bán vẫn trả theo quyền nghiệp vụ nhưng lược toàn bộ tiền vốn, lãi và vector phiên giá; không cộng một phần rồi gọi đó là tổng toàn hệ thống. Loại `costs` yêu cầu đủ quyền và từ chối nếu thiếu. Tồn TRANSIT chỉ cộng khi cả hai đầu nằm trong phạm vi được chọn; toàn4 điểm cộng mỗi phát sinh một lần. Phần thừa chưa được đối soát là quan sát riêng, không tự cộng vào sổ tồn.

Số đơn được đếm distinct sale ID trong bộ lọc, không đếm dòng FIFO. Tách bán gốc, đảo đơn, khách trả và điều chỉnh giá; giá vốn ròng đảo lại phần đã bán khi trả/đảo, hao hụt hỏng tính chi phí riêng. Bảng nhập xuất tồn phân loại riêng OPENING, nhập nhà cung cấp, điều chuyển/nhận trả nguồn, đổi tình trạng, kiểm kê và các bút bù sai số; không cộng thêm cache điều chuyển lên ledger lần nữa.

Các số kg là decimal3, giá/kg decimal4, tích giá trị và tổng chính xác decimal7. Chỉ làm tròn HALF_UP về VND tại ranh giới đầu ra. Không dùng float. Khi thiếu giá, tổng giá vốn/lãi toàn bộ là `null`, có số đã biết và lượng/số lô thiếu; không dùng0 giả định. Giá0 vẫn tính là đủ giá. Hiển thị trạng thái kỳ/điểm, bộ lọc, các mốc và link chứng từ trong quyền hiện tại.

## 5. CSV có thể đối chiếu lại

`POST /reports/{kind}/exports` cùng filter và key idempotency tạo snapshot/CSV private. `GET /report-exports/{export}` tải file. Lưu bộ lọc, ba mốc, vector phiên giá, kết quả và manifest nguồn; không trả path private hoặc JSON nội bộ. CSV không phụ thuộc trang đang xem và bảo vệ nội dung ô có thể bị đọc thành công thức.

CSV gốc (`csv_content`) được lưu trong database cùng snapshot/request result/audit để commit nguyên tử và đi theo database backup. File `storage/app/private/reports/{id}.csv` chỉ là cache có thể tạo lại; trước tải kiểm checksum của artifact, tạo lại cache nếu thiếu/sai, rồi kiểm quyền lần cuối. Export vượt20.000 dòng nguồn được từ chối rõ để chọn phạm vi hẹp hơn; không cắt âm thầm hoặc xuất một trang rồi gọi đó là toàn bộ.

Tải lại kiểm chủ export và quyền hiện tại trên toàn bộ scope gốc, gồm quyền nghiệp vụ, giá/khách/nhà cung cấp nếu nội dung đã chứa dữ liệu tương ứng. Thu hồi một phần quyền chặn tải bản cũ; không phục vụ file cache ngoài quyền. Tra kết quả bằng operation `reports.export.create`, đúng chủ lệnh và điểm context gốc.

## 6. Nhắc giá sau ngày hẹn

Giữ ngày hẹn đã lưu từ lúc thực nhận: ngày lịch UTC+7 của lần nhận cộng mặc định2 ngày. Quá hạn từ0h ngày kế tiếp sau ngày hẹn. Không suy theo ngày của kỳ ca, không tính lại khi điều chuyển hoặc đổi config. Lô hết hàng chưa có giá vẫn cần nhắc.

`crm:remind-overdue-lot-costs` chạy mỗi15 phút, job `RemindOverdueLotCosts`. Một digest/người/ngày UTC+7 dùng unique event key, outbox và recipient snapshot bền vững. Người nhận có quyền nhập **hoặc** xem giá tại điểm liên quan, cùng quyền hộp thư và trạng thái hoạt động phù hợp.

Trước khi gửi push, đọc hộp thư hoặc mở nguồn, kiểm lại quyền, ngày local và danh sách lô còn thiếu giá. Vừa nhập0 hoặc giá dương thì bỏ lô; không còn lô thì bỏ gửi. Nhắc cũ hết hiệu lực khi qua ngày, không dồn gửi sang ngày mới. Push chỉ chứa nội dung chung, không có giá nhập, nhà cung cấp hay tiền.

## 7. Kiểm tra và giới hạn

Nhật ký CRM ở `/crm/audit` và `/{audit}`: quản trị `identity.manage`, kèm đầy đủ quyền đọc nghiệp vụ core tại điểm của payload. Có actor/operation/request key/source/time và before/after; payload global không được dùng để bỏ qua quyền domain. Redact lại token/password/thông tin liên hệ cả dữ liệu legacy trước hiển thị. Đây là trang chỉ đọc, không có nút sửa audit hoặc áp lại lệnh.

Các nhóm cần chứng minh: nullable/0, lô hết hàng, nhiều điểm, giá v2 trước job v1, hai worker/lease, hai mốc độc lập, snapshot ca bất biến, distinct order/FIFO, giờ qua đêm, các loại phát sinh kho, precision/làm tròn, ACL và CSV, nhắc ngày hẹn/dedupe/giá vừa bổ sung, native browser CRM và nâng cấp/khôi phục schema.

B11.K1/K2/D1 đã đóng theo [kết quả local](evidence/B11-costs-reports-20261202.md), gồm bản sửa cấu hình native FK và các ca bị ảnh hưởng được chạy lại. Toàn bộCore881/10247 vàG-KHO đã đạt tạiB12. B13–B19 triển khai phần tiền/công nợ; chỉ sauG-CRM mới triển khaiFlutter.
