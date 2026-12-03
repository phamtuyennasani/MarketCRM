# B11 — ghi chú thiết kế để tiếp tục

**Ghi chú khảo sát lịch sử, đã được triển khai trong B11.** Nội dung đề xuất bên dưới được giữ để truy nguồn quyết định; hợp đồng hiện hành ở [costs-and-reports](costs-and-reports.md), kết quả chạy ở [bằng chứng B11](evidence/B11-costs-reports-20261202.md). Xem checklist/implementation-progress để biết phần kiểm tra còn mở; ghi chú này không chứng nhận DAT.

Đối chiếu: [checklist B11 và mục 3.5](../PLAN_KY_THUAT_CRM_FLUTTER.md), [nghiệp vụ mục 6/9/11/17](../PLAN_CRM_FLUTTER.md), [CRM mục 4.8 và WEB08](CRM_LARAVEL_IMPLEMENTATION.md). Các tên bảng/service ở phần “đề xuất” bên dưới chưa tồn tại.

## 1. Source và schema có thật

| Có sẵn | Điểm dùng lại / giới hạn |
|---|---|
| `database/migrations/core/2026_12_02_120000_create_inventory_tables.php`, `Models/Lot.php` | `lots`: cost_status PENDING/KNOWN, current_cost_version_id, version; received_local_date/cost_due_timezone/cost_due_days_applied/cost_due_date đã lưu. Lô là nguồn chung cho nhiều điểm, không có một site hiện tại duy nhất. |
| `Models/LotCostVersion.php` | `lot_cost_versions`: unit_cost DECIMAL(18,4), version, recorded_by/recorded_at/reason; UNIQUE(lot_id,version), UNIQUE(lot_id,id), CHECK giá >=0/version>=1. `lots(id,current_cost_version_id)` có composite FK đúng lô. Không có ngày hiệu lực do client nhập. |
| `Inventory/Actions/PostOpeningBalance.php`, `Purchasing/Actions/ReceiveGoods.php` | Đã tạo v1 khi nhập giá ngay lúc OPENING/nhận hàng, chấp nhận 0 khác null. Khi thêm yêu cầu định giá, phải nối cả hai đường này; không chỉ action sửa giá mới. Không gọi lồng một CommandRunner khác. |
| `Inventory/Services/CostDueDate.php` | forReceipt() tính một lần theo ngày lịch UTC+7; isPastDue() so ngày hiện tại > ngày hẹn đã lưu. OPENING có ngày riêng. Dùng Clock, không tính lại hạn bằng cấu hình mới. |
| `Support/Decimal/{DecimalValue,Quantity,UnitPrice,Money}.php` | Quantity(18,3), UnitPrice(18,4); amountFor() trả BigDecimal chính xác DECIMAL(38,7). Money(20,0), fromRoundedDecimal() HALF_UP. Chỉ nhận chuỗi decimal, không float. Tổng nhiều dòng/điểm cần BigDecimal và giới hạn tổng riêng, tránh ép mọi tổng vào độ lớn tối đa của một dòng. |
| `Inventory/Queries/{ReadSnapshot,InventoryQuery,CloseReportQuery}.php` | InventoryQuery đã có tồn lịch sử từ stock_movements + stock_events.posted_at và tổng SITE/TRANSIT. ReadSnapshot dùng mysql_report cùng DB, RR transaction; chưa tự mở explicit READ ONLY/WITH CONSISTENT SNAPSHOT. `Console/Commands/ReconcileInventory.php` có mẫu explicit snapshot chỉ đọc và cleanup khi lỗi. |
| `Inventory/Resources/LotResource.php::make(...,$asOf)` | Đã lọc costs.view, chọn recorded_at DESC/version DESC; hiện dùng cùng $asOf của lượng để chọn giá. B11 phải tách cost_as_of khỏi as_of, tránh vô tình lấy giá cũ khi cần định giá lại tồn cũ bằng giá mới. |
| `2026_12_02_150000_create_stock_count_tables.php`, `Inventory/Services/CloseStockCount.php` | shift_close_snapshots và shift_close_cost_lots đã chụp cost_status/version_id/version_number/recorded_at lúc đóng ca; FK phiên bản đúng lô, một dòng/biên bản/lô. Biên bản chỉ đọc, không cập nhật khi có giá mới. |
| `Inventory/Resources/CloseReportResource.php` | Đọc bản chốt và cost_lots riêng; hiện không có tiền vốn/lãi trong biên bản. Giữ như vậy; mở báo cáo định giá là chế độ khác. |
| `Sales/Services/SaleRevenueSnapshot.php::capture()` | Đã phân biệt bán gốc, VOID, RETURN, PRICE và các delta liên kết; có valid_sales_count/net_sales_amount/source manifest. Dùng làm chuẩn công thức, không join sale_items rồi cộng lặp tổng header. |
| `Identity/Access.php`, `PermissionSeeder.php` | Có costs.view/costs.manage/reports.view theo site và stock.market.view toàn chợ. stock.market.view không cấp quyền vốn, khách hoặc nhà cung cấp. |
| `Notifications/Actions/RecordNotificationEvent.php`, `Notifications/Sources/SourceRegistry.php`, `routes/console.php` | Outbox đã có chống trùng, resolver quyền hiện hành và recovery. Console hiện chỉ schedule crm:recover-notifications. Chưa có nhắc giá, request/run định giá hoặc module Reporting. |

## 2. Chốt giá và chọn phiên bản — đề xuất B11.01–.02

- `PostLotCostVersion` qua CommandRunner: actor, lot_id, request_key, version lô mong đợi, unit_cost dạng chuỗi, reason và site ngữ cảnh đã được phép. Khóa Lot; kiểm lại quyền và version; tăng số phiên bản giá từ lịch sử đúng lô, không dùng lots.version làm số phiên bản giá. Ghi recorded_at từ Clock máy chủ khi giữ khóa, lịch sử append-only; cập nhật current_cost_version_id/cost_status=KNOWN và lots.version cùng transaction. Giá 0 hợp lệ; thiếu giá là không có phiên bản, không chốt giá null để xóa lịch sử. Không yêu cầu ca OPEN và không tạo stock event, đổi FIFO/giá bán/doanh thu.
- Giá dùng chung cả lô ở bốn điểm. Trước code cần chốt policy quản lý: đề xuất costs.manage tại điểm nguồn gốc của lô, hoặc policy rõ ràng cho người được sửa từ điểm có lịch sử lô; không tự cho mọi người có reports.view/stock.market.view sửa giá toàn lô. Nhắc rõ phạm vi áp dụng chung trên form. Dù chọn policy nào, lô hết tồn vẫn được sửa/tra lịch sử bằng nguồn hoặc lịch sử, không đòi tồn hiện tại >0.
- Selector chung nhận cost_as_of độc lập: với từng lô chọn recorded_at <= mốc, ORDER BY recorded_at DESC,version DESC. Giữ cùng mysql_report snapshot với lượng/doanh thu, trả cost_as_of và cost_version_id/version cho chi tiết. Cùng timestamp v1/v2 phải chọn v2. Mặc định cost_as_of là mốc đọc máy chủ, không phải ngày bán và không chỉ tin pointer hiện tại.
- Biên bản đóng ca đọc shift_close_cost_lots; PENDING lúc chốt vẫn PENDING dù về sau có v1/v2. Không backfill giá/lãi vào snapshot cũ. AC62: kỳ bán 2kg giữ nguyên; ba mốc giá cho thiếu giá/20.000đ/24.000đ.

## 3. Yêu cầu nền bền vững — đề xuất B11.03/.08

Đề xuất migration core bổ sung `lot_valuation_requests` và `lot_valuation_runs`; tên/schema cần chốt khi triển khai. Chưa có bảng valuation trong migration hiện tại.

- Request có lot_id + cost_version_id cùng composite FK, UNIQUE(lot_id,cost_version_id), trạng thái PENDING/RUNNING/COMPLETED/FAILED hoặc SUPERSEDED, requested_at, attempts, next_attempt_at, lease_token/lease_until và lỗi ngắn. Tạo/upsert request trong cùng transaction chốt giá, kể cả v1 từ OPENING/ReceiveGoods. Gửi job afterCommit là đường nhanh, scheduler quét request còn chờ/lease hết hạn là đường phục hồi trường hợp chết sau commit trước enqueue. Không dùng cache/queue uniqueness làm bằng chứng duy nhất.
- `RebuildLotValuation` nhận request ID + lot ID + đúng cost version ID, không tự đổi thành giá current khi chạy. Claim lease trong transaction ngắn rồi nhả khóa trước khi đọc/tính. Trùng job, worker chết và lease cũ không được ghi hoàn tất thay worker mới.
- Run lưu request/version giá, data_as_of, cost_as_of, kết quả chính xác, manifest/snapshot nguồn thực tế hoặc dữ liệu đủ tái dựng, fingerprint, completed_at. Khi xuất/đọc lịch sử giữ đúng phiên bản và mốc dữ liệu. UUID hoặc timestamp cao nhất không thay thế manifest nguồn đã nhìn thấy; giao dịch có thể commit lệch thứ tự.
- Publish lấy khóa Lot trước rồi request/run, kiểm lại lease và `lots.current_cost_version_id === requested cost version`. Job v1 chạy sau v2 có thể lưu kết quả lịch sử nhưng không đổi kết quả hiện hành/trạng thái yêu cầu v2. Nếu có pointer current_valuation_run_id thì FK phải đúng lô/phiên bản và lúc chuyển giá mới phải giải phóng pointer cũ trong transaction. Không giữ request lock rồi chờ Lot trong khi action giá giữ Lot rồi ghi request.
- “Giá v2 đã tính” chỉ bảo đảm một run v2 tại data_as_of của run đó. Phát sinh bán mới làm dữ liệu cũ không còn là báo cáo hiện tại. MVP đọc báo cáo trực tiếp từ ledger trong snapshot; cache/export chỉ dùng đúng filters + data_as_of/source manifest + cost-version vector, không dùng mỗi lot/version làm cache cho mọi thời điểm.

Nhắc giá dùng một nguồn tổng hợp/người/ngày Asia/Ho_Chi_Minh, key ổn định và UNIQUE/outbox chống chạy lặp. Chỉ lô PENDING thật sự quá ngày hẹn, kể cả tồn 0. Khi dựng inbox và trước phát push phải kiểm lại quyền costs.view, các điểm/lô còn được xem và lô chưa vừa được chốt giá; không nhúng unit_cost/supplier ngoài quyền vào payload chung. Lô còn hạn trong ngày hẹn không quá hạn. Không để danh sách trong event/source_ref làm nguồn quyền cố định; resolver dựng lại danh sách hiện hành trong phạm vi ngày đó. Đặt hạn gửi của nhắc theo ngày nguồn, tránh queue cũ gửi nhắc hôm qua cùng nhắc ngày mới; các site chụp trong nguồn cũng tiếp tục bị giới hạn bởi quyền hiện hành.

## 4. Nguồn báo cáo và phân loại ledger — B11.04–.05

Dashboard dùng sales + chứng từ POSTED VOID/RETURN/PRICE trong kỳ business_period_id, seller/customer/product chỉ áp dụng đúng báo cáo bán. Số đơn = COUNT(DISTINCT sale_id) của các đơn phù hợp bộ lọc, loại VOID hợp lệ; không cộng số đơn các sản phẩm. Hàng trả ghi lượng/doanh thu vào kỳ nhận trả, không sửa kỳ gốc. Đối soát kho vẫn giữ xuất SALE gốc và hoàn SALE_VOID riêng, không vừa loại xuất gốc vừa cộng hoàn lần nữa.

| stock_events.type | Phân loại lượng/giá trị |
|---|---|
| OPENING, SUPPLIER_RECEIPT | Đầu kỳ/nhập nhà cung cấp riêng; không coi OPENING là phiếu mua. |
| SALE, SALE_VOID, SALE_RETURN | Xuất bán gốc/hoàn do đảo/khách trả riêng; COGS ròng = xuất bán − hoàn đảo − lượng nhận trả, dùng cùng selector giá lô của báo cáo. |
| WASTE, TRANSIT_WASTE | Hao hụt tại SITE/vận chuyển riêng. SALE_RETURN rồi WASTE từ HOLD hoàn COGS một lần và ghi chi phí hỏng riêng; không giữ cả vốn bán và cộng thêm vốn hỏng cho cùng kg trả. |
| CONDITION_CHANGE | Giảm trạng thái nguồn + tăng trạng thái đích; tổng SITE/toàn chợ bằng 0. Không là mua, bán hoặc hao hụt. |
| TRANSFER_DISPATCH, TRANSFER_RECEIPT | SITE nguồn−/TRANSIT+, rồi TRANSIT−/SITE đích+; xuất/nhận riêng, không là mua/bán, tổng hệ thống bảo toàn. |
| TRANSFER_RETURN_RECEIPT | TRANSIT−/SITE nguồn+; cột nhận lại hàng điều chuyển trả nguồn, không là khách trả hoặc nhận NCC. Lập phiếu trả/đóng phần chưa nhận không phải phát sinh kho. |
| COUNT_ADJUSTMENT | Điều chỉnh kiểm kê có dấu; giữ chứng từ và kỳ gốc, không gộp mọi giảm kiểm kê vào hư hỏng thực tế. |
| **COUNT_COMPENSATION** | **B10 mới:** nguồn SITE SELLABLE +q, cột bù sai số/điều chỉnh có liên kết negative count line; không là mua, doanh thu hoặc hoàn bán. Biên bản giảm cũ không sửa; nếu báo cáo net điều chỉnh thì giữ cả dòng âm cũ và dòng bù dương hiện tại. |
| **TRANSFER_ADDITIONAL_DISPATCH** | **B10 mới:** nguồn SITE−q/TRANSIT+q, cột xuất chuyển bổ sung; không gộp vào xuất bán hoặc nhập NCC. |
| **TRANSFER_ADDITIONAL_RECEIPT** | **B10 mới:** TRANSIT−q/đích SITE +q SELLABLE hoặc HOLD, cột nhận chuyển bổ sung; không là khách trả. Cùng hai event bổ sung làm tổng hệ thống bằng 0. |

Ba loại mới dùng source_document_type=`TRANSFER_COMPENSATION_POSTING`, trỏ `TransferCompensationPosting`; nối header `TransferCompensation` để thấy mode/origin/EXCESS và chuỗi chứng từ. AVAILABLE_STOCK chỉ có hai event chuyển; COUNT_CORRECTION thêm COUNT_COMPENSATION. Chỉ header POSTED được tính hiệu lực trong `TransferCompensationState`/`TransferLineState`; WAITING/CANCELLED không có stock event. Báo cáo lượng lấy stock_movements một lần, không cộng tiếp quantity cache/additional_* từ TransferLineState vào cùng tổng.

Tồn lịch sử dùng cùng as_of cho cả bốn SITE và TRANSIT, group location_id/lot_id/condition. `stock_movements.site_id` của dòng TRANSIT là điểm chịu trách nhiệm ghi sự kiện, không biến dòng đó thành tồn SITE; phân biệt location_type. Không cộng bốn bản chốt khác giờ thành tồn cùng mốc. “Hàng quan sát chờ nguồn” là thông tin EXCESS ngoài ledger, không cộng vào tồn lần hai. Lượng/tiền thiếu giá trả rõ số lô/kg chưa định giá; không dùng COALESCE(unit_cost,0) để tạo lãi đầy đủ. Giữ số chính xác đến 7 số lẻ khi tính; HALF_UP khi trình bày VND theo quy tắc công bố, không làm tròn từng lô rồi đổi tổng.

## 5. Rủi ro, thứ tự code và bằng chứng cần có

1. Chốt DTO/policy giá dùng chung, selector cost_as_of và schema request/run; thêm migration/check/FK/index trước. Cần version conflict, append-only, giá 0, thiếu giá, giới hạn DECIMAL/UINT và batch mỗi lô độc lập với request key riêng/kết quả từng dòng.
2. Làm B11.01–.02 cùng action/API/CRM lô chờ giá; nối initial-v1 writers, lookup replay và lịch sử theo quyền. Không cho map/CSV hoặc lỗi batch rò vốn qua dữ liệu của điểm khác. Lô đã bán hết vẫn phải hiện nếu PENDING.
3. Làm B11.03/recovery: test commit thành công nhưng enqueue mất, worker chết/lease hết, duplicate jobs và đảo thứ tự v2→v1→v1. Báo cáo trực tiếp vẫn đúng khi job thất bại/chưa chạy; run không tự đổi lượng/doanh thu.
4. Làm bộ query B11.04–.05 trong snapshot chỉ đọc có as_of/cost_as_of rõ ràng; nâng/hợp nhất ReadSnapshot với cơ chế thực sự READ ONLY, test lỗi giữa nhiều SELECT vẫn cleanup và không đổi default connection khỏi READ COMMITTED. Golden ledger phải có SALE+VOID/RETURN+WASTE, CONDITION_CHANGE, TRANSIT, return-to-source và cả hai mode bù B10.
5. Làm UI/CSV B11.06–.07: bộ lọc/ngày cặp kỳ/trạng thái điểm, thiếu giá/đang cập nhật/mốc run, drilldown chứng từ và version. Export lưu filters/mốc/manifest/version vector/artefact và kiểm lại quyền khi tải. Kiểm tra race bán/điều chuyển hai dòng giữa các SELECT và B11 snapshot toàn chợ.
6. Làm B11.08 trên outbox hiện có: Clock cố định, hết ngày hẹn sang ngày kế, chạy lặp/concurrent một ngày, thay quyền, lô vừa có giá trước gửi, ngày mới có một nhắc mới và OPENING ngày riêng. Không triển khai push production/native trong B11.

Nghiệm thu chính: AC06–AC10, AC35–AC36, AC39, AC56–AC58, AC62, NT08; thêm hồi quy AC37/AC60/AC63–64 và AC68/WEB08 ở các phần bị tác động. Suite dự kiến `tests/Feature/Core/Reporting`, `tests/Concurrency/Core/Reporting`, `tests/Feature/Core/CostReminders` và browser WEB08; chạy core/full trên MySQL 9.6.0 thật, static/OpenAPI/permission/schema và evidence theo checklist. Không ghi DAT từ ghi chú thiết kế hoặc suite chưa có/chưa chạy.
