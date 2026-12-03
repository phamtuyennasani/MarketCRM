# B19 — Đối chiếu 139 phần nghiệm thu CRM/API

Ngày 03/12/2026. **MAP139_DAT_LOCAL / HO_SO_V1_DAT_LOCAL / G-CRM DAT_LOCAL.** Bản đồ này đọc [149 hàng nghiệm thu](../acceptance.md), các map B12/B14–B18 và evidence B19; không thay đổi trạng thái trong primary plan/checklist. [Inventory backend cuối](B19-regression-inventory-20261203.json) đạt core **2006/2006 PASS,16464 latest assertions** và full **2772/2772 PASS,29662 latest assertions**. [Inventory browser](B19-browser-inventory-20261203.json) đạt **46/46 exact IDs PASS,1455 latest assertions** theo thứ tự overrides đã công bố, không phải một clean46 broad run. Backup/restore core/full, OpenAPI, handoff và runbook đã đạt local. [Gate tổng B19](B19-crm-acceptance-20261203.md) đã chốt sau portable smoke cuối2/77 PASS; primary plan chuyển điểm tiếp tục B20.01.

## Phạm vi và cách đọc

149 mã gồm 69 AC + 64 CN + 6 MB + 10 NT. CRM/API áp dụng **139 phần = 67 AC + 64 CN + 8 NT**. Mười phần KAD trên CRM/API giữ nguyên: **AC17, AC69, MB01–MB06, NT04, NT05**. Flutter/thiết bị/push thật chưa được nghiệm thu; KAD không chuyển thành DAT đa nền tảng.

Mỗi hàng dưới đây xác định bằng chứng chức năng CRM/API ở checkpoint tương ứng; hai inventory cuối nối exact test ID/profile và các rerun bị ảnh hưởng với source B19 hiện hành. Không cộng các lượt chồng ID hoặc hai profile thành một suite mới. Một method có nhiều dataset được ghi rõ trong map nguồn. [Source manifest1634 file](B19-source-20261203.sha256) có SHA256 `43750467c201a3750dcf998745b7cfbae5b541f342732ca3efadc9a29aec7805`; [lineage](assets/B19-regression-source-lineage.json) là `VERIFIED_FINAL_TARGETS`,12 delta test/support và0 delta product/config/schema so với lúc bắt đầu broad. Backup giữ checkpoint bất biến riêng, product code giống nhau.

Các phụ thuộc từng để chờ đã có bằng chứng sau đó: B14 CN11/CN14 → B18; B14 CN59 → B15; B14 CN17 → lifecycle thật B17; B16 CN43 → báo cáo B18; B16 CN45 → COUNTING/CLOSED thật B17. Vì vậy không lấy trạng thái chờ lịch sử trong map cũ làm trạng thái chức năng hiện tại.

## Kho, bán hàng và vận hành — 67 AC

| Mã | Bằng chứng CRM/API hiện có | Bổ sung hoặc ranh giới B19 |
|---|---|---|
| AC01 | [B05](B05-20261202.md): lập/gửi dự kiến 100 kg, chưa ghi tồn trước nhận. | Giữ kho độc lập với tiền. |
| AC02 | [B05](B05-20261202.md): thực nhận 96/100, stock 96, chờ 4. | [Inventory B19](B19-regression-inventory-20261203.json) xác nhận source cuối theo exact ID/profile. |
| AC03 | [B05](B05-20261202.md): nhận 96 rồi 4, hai receipt/lô, stock 100. | Action/API/CRM/native đã có. |
| AC04 | [B05](B05-20261202.md): cùng key, lookup mất phản hồi và hai process chỉ ghi một lần. | Current read vẫn bắt buộc. |
| AC05 | [B05](B05-20261202.md): nhận thừa 101.125/100 cần lý do, giữ dự kiến và chênh lệch. | Outbox cùng giao dịch. |
| AC06 | [B11](B11-costs-reports-20261202.md), [B12 browser](B12-browser-20261203.md): thiếu giá vẫn bán/chuyển/chốt. | Không biến null giá thành 0. |
| AC07 | [B11](B11-costs-reports-20261202.md): hạn giá UTC+7, quá hạn chỉ nhắc. | Không khóa vận hành kho. |
| AC08 | [B11](B11-costs-reports-20261202.md), [WEB08](B12-browser-20261203.md): lô hết hàng thiếu giá vẫn được bổ sung. | Lịch sử giá đọc lại được. |
| AC09 | [B11](B11-costs-reports-20261202.md): cập nhật giá cùng lô/phiên qua nhiều điểm. | Không đổi quantity/revenue/ledger gốc. |
| AC10 | [B11](B11-costs-reports-20261202.md), [restore B12](B12-backup-restore-20261203.md): worker fenced, current/as_of và lịch sử giá. | Full restore B19 còn cần chốt. |
| AC11 | [B06](B06-20261202.md): FIFO 12 kg từ hai lô 8+4, một đơn 180000. | Checkout tiền kế thừa FIFO. |
| AC12 | [B06](B06-20261202.md): hai PID tranh lượng cuối, không âm và đối soát. | Chờ inventory B19. |
| AC13 | [B09](B09-mysql96-20261202.md): PostSale ↔ Dispatch cả hai thứ tự. | [B19 modes](B19-transfer-modes-20261203.md) chạy lại 8 races full; 7 ca CASH/mixed riêng. |
| AC14 | [B06](B06-20261202.md): stale FIFO trả STOCK_CHANGED, phải preview lại 7/5. | Không tự đổi lượng nhân viên xác nhận. |
| AC15 | [B06](B06-20261202.md): replay sau hết token/đóng ca/mất quyền ghi. | Quyền đọc hiện tại vẫn kiểm. |
| AC16 | [B06](B06-20261202.md): cùng key đổi payload bị conflict; key header/body khác bị 422. | Không ghi thêm. |
| AC18 | [B06](B06-20261202.md): API/CRM/WEB05 mất phản hồi sau commit, lookup/retry đúng đơn cũ. | Không suy journal offline/hard refresh của app. |
| AC19 | [B06](B06-20261202.md): local 10/toàn chợ 60, preview 15 tại điểm bị chặn. | Không bán tồn điểm khác. |
| AC20 | [B09](B09-mysql96-20261202.md): xuất 20 → nguồn 0/TRANSIT 20/đích 0. | [B19](B19-transfer-modes-20261203.md): admission CASH/mixed, tiền/nợ không đổi. |
| AC21 | [B09](B09-mysql96-20261202.md): nhận đủ 20, giữ lô, TRANSIT 0/đích 20. | [B19](B19-transfer-modes-20261203.md): thực nhận trên CASH/mixed. |
| AC22 | [B09](B09-mysql96-20261202.md): nhận 19/20 và inspection còn 1, không tự waste. | [B19](B19-transfer-modes-20261203.md): CASH inspection rồi explicit waste. |
| AC23 | [B09](B09-mysql96-20261202.md): nhận 12+8, hai key tranh cap, replay sau khóa ca. | [B19](B19-transfer-modes-20261203.md): 8 receipt/transfer races hồi quy. |
| AC24 | [B09](B09-mysql96-20261202.md): cân 21, book 20 và observation 1; count không tăng ảo. | [B19](B19-transfer-modes-20261203.md): EXCESS 1 và AVAILABLE_STOCK compensation thật. |
| AC25 | [B10 return](B10-20261202.md): lập trả chưa tăng nguồn; thực nhận 0.4+0.6 mới ghi kho. | [B19](B19-transfer-modes-20261203.md): CASH trả 5/nhận 3/đóng dư 2. |
| AC26 | [B09](B09-mysql96-20261202.md): explicit TRANSIT waste, replay, receive ↔ waste. | [B19](B19-transfer-modes-20261203.md): waste 1 tại CASH, không trừ SITE lần hai. |
| AC27 | [B09](B09-mysql96-20261202.md): nhận lô mới trước, bán tại đích vẫn FIFO 8+4. | Giữ lot/fifo_at trong modes mới. |
| AC28 | [B09](B09-mysql96-20261202.md): nguồn/đích đổi kỳ riêng, receipt 12+8 đúng ca/kỳ. | Replay không phụ thuộc ca hiện tại. |
| AC29 | [B12/G-KHO](B12-warehouse-acceptance-20261203.md): kỳ/ca/site lifecycle và hồi quy core. | [B19 public opening](B19-public-opening-20261203.md): ca CASH + quỹ trong một transaction. |
| AC30 | [B12/G-KHO](B12-warehouse-acceptance-20261203.md): period/shift admission, hai điểm và đóng ca thực. | [B19 cutover](B19-cutover-source-and-concurrency-20261203.md): mode/epoch và Calendar → Site races. |
| AC31 | [B07](B07-20261202.md): hao hụt cũ 3, mới 2, adjustment −1; không đếm hao hụt hai lần. | Paired cash count kiểm riêng B17. |
| AC32 | [B07](B07-20261202.md): bán/nhận ↔ Begin hai thứ tự với observed lock wait. | [B17](B17-acceptance-map-20261203.md): thu tiền ↔ Begin và pending outgoing. |
| AC33 | [B07](B07-20261202.md): hai Close keys, một snapshot; mất phản hồi native/replay. | Cash count/version cùng close ở [B17](B17-acceptance-map-20261203.md). |
| AC34 | [B07](B07-20261202.md): chốt khi giá PENDING, snapshot giữ trạng thái/version. | Không dùng giá đến sau để sửa biên bản gốc. |
| AC35 | [B11](B11-costs-reports-20261202.md): nhiều sản phẩm/lô vẫn một đơn, filter không nhân dòng. | Tách revenue khỏi receipt KPI ở [B18](B18-acceptance-map-20261203.md). |
| AC36 | [B11](B11-costs-reports-20261202.md): stock as_of từ ledger, một RR và hai snapshot races. | Không thay bằng current balance. |
| AC37 | [B09](B09-mysql96-20261202.md): SITE/TRANSIT/as_of bảo toàn tổng 20. | [B19](B19-transfer-modes-20261203.md): query/source proof theo hai mode. |
| AC38 | [B06](B06-20261202.md): kg 3 lẻ, tổng dòng/nhóm/đơn cùng decimal string. | Không dùng float. |
| AC39 | [B11](B11-costs-reports-20261202.md): business period qua 00:00, nhãn hai ngày. | [B18](B18-acceptance-map-20261203.md): kỳ/as_of/date và completion marker tiền. |
| AC40 | [B08](B08-20261202.md): sửa/trả sau đóng ca ghi ca mới, snapshot cũ bất biến. | [B16/B17](B16-acceptance-map-20261203.md): tài chính xử lý riêng khỏi stock return. |
| AC41 | [B04](B04-20261202.md): tồn đầu qua action, seed bốn điểm và đối soát. | Cutover tiền không tái nhập tồn. |
| AC42 | [B12 restore](B12-backup-restore-20261203.md): cùng backup UUID, ảnh/private files/CSV và verify không mutation. | [B19 restore core/full](B19-backup-restore-20261203.md) đã PASS: năm reconcile, sáu same-key HTTP replay, hai CSV tài chính, ảnh/FID và verify0mutation trên release khớp checkpoint. |
| AC43 | [B08](B08-20261202.md), [native B09](B09-browser-windows-20261202.md): HOLD khi tồn 0 rồi waste một lần. | Không trộn mất kho với chi hoàn. |
| AC44 | [B07](B07-20261202.md): cặp SELLABLE/HOLD tổng không đổi, FIFO chỉ SELLABLE. | ACL/source history được kiểm. |
| AC45 | [B08](B08-20261202.md): VOID sau trả 2/10 chỉ còn cap 8. | [B16](B16-acceptance-map-20261203.md): PENDING_REVIEW riêng sau stock. |
| AC46 | [B08](B08-20261202.md): VOID ↔ return hai PID, loser không ghi, cap nguồn. | Không suy payout từ return. |
| AC47 | [B10 compensation](B10-compensation-20261202.md): COUNT_CORRECTION typed events nguyên tử, giữ snapshot/nguồn. | [B19](B19-transfer-modes-20261203.md): AVAILABLE_STOCK tại ba CASH/mixed datasets. |
| AC48 | [B10 compensation](B10-compensation-20261202.md): WAITING/confirmation/current ACL/counting hai đầu. | [B19](B19-transfer-modes-20261203.md): COUNTING/revocation vẫn từ chối, không claim/event. |
| AC49 | [B10 compensation](B10-compensation-20261202.md): EXCESS/reserved/SHORT giải quyết độc lập, partial không tự complete. | [B19](B19-transfer-modes-20261203.md): EXCESS 1 → compensation, TRANSIT bảo toàn. |
| AC50 | [B06](B06-20261202.md), [B07](B07-20261202.md): replay sau CloseShift thật/hết token trước readiness mới. | [B17](B17-acceptance-map-20261203.md): paired close và runtime-off replay. |
| AC51 | [B06](B06-20261202.md): cùng sales.post/key, một đơn/event; owner/current read lookup. | [B19 opening](B19-public-opening-20261203.md): cùng nguyên tắc cho shift + cash. |
| AC52 | [B06](B06-20261202.md): 3.030×12500=37875, tách 1.015+2.015 vẫn cùng tổng. | Literal rounding, không tự làm tròn từng bước sai. |
| AC53 | [B08](B08-20261202.md): trả lẻ hết dòng 37875, nhiều price basis, net về 0. | [B16](B16-acceptance-map-20261203.md): cap F/C theo giá trị trả. |
| AC54 | [B04](B04-20261202.md): opening thiếu NCC/ngày gốc/giá có lý do FIFO ước tính. | Không giả chứng từ mua lịch sử. |
| AC55 | [B04](B04-20261202.md): opening cùng key replay, khác key sau READY bị chặn; hai PID. | Tách khỏi opening nợ/quỹ của B13/B19. |
| AC56 | [B11](B11-costs-reports-20261202.md): bổ sung giá lô opening đã bán/chuyển, không tăng kho/revenue. | History/version giữ nguyên. |
| AC57 | [B11](B11-costs-reports-20261202.md), [B12](B12-warehouse-acceptance-20261203.md): bốn điểm cùng kỳ, giờ thực riêng. | Public cutover theo từng điểm, kỳ ACTIVE chung. |
| AC58 | [B11](B11-costs-reports-20261202.md): ca qua đêm/đóng muộn vẫn gắn kỳ cũ. | Report date không thay period. |
| AC59 | [B05](B05-20261202.md), [B06](B06-20261202.md), [B09](B09-mysql96-20261202.md): kg tịnh ba lẻ, chuyển 12.350, không trừ bì. | Admission hai mode không đổi decimal/cap. |
| AC60 | [B08](B08-20261202.md), [B11](B11-costs-reports-20261202.md): dashboard/reports loại đơn đảo, replay không nhân kho. | Revenue không cộng thêm receipt/cash. |
| AC61 | [B17 map](B17-acceptance-map-20261203.md): core begin/render/close 2/18, không SQL tiền. | [B19](B19-transfer-modes-20261203.md) core21/412; [public opening](B19-public-opening-20261203.md) full/null bridge. |
| AC62 | [B11](B11-costs-reports-20261202.md), [B12 restore](B12-backup-restore-20261203.md): original missing cost/cost_as_of và quyền drilldown. | Biên bản gốc không đổi theo valuation mới. |
| AC63 | [B10](B10-20261202.md), [B11](B11-costs-reports-20261202.md): xuất20/nhận19/trả1, SITE+TRANSIT không cộng trùng. | [B19](B19-transfer-modes-20261203.md): CASH partial-return và 8 races return hồi quy. |
| AC64 | [B10](B10-20261202.md), [races](B10-schema-concurrency-20261202.md): nhận trả 0.4+0.6/replay/đóng dư giữ TRANSIT. | [B19](B19-transfer-modes-20261203.md): CASH nhận3/đóng dư2, kho/tiền bảo toàn. |
| AC65 | [B04](B04-20261202.md), [B12/G-KHO](B12-warehouse-acceptance-20261203.md): opening và lifecycle tích hợp đã hồi quy. | Không thay legacy sales thành khoản nợ tự động. |
| AC66 | [B11](B11-costs-reports-20261202.md), [B12/G-KHO](B12-warehouse-acceptance-20261203.md): period closure/report integrated AC66. | Chờ broad B19 cho source cuối. |
| AC67 | [B04](B04-20261202.md), [B12/G-KHO](B12-warehouse-acceptance-20261203.md): opening/lifecycle integrated AC67. | Core/full giữ profile riêng. |
| AC68 | [B11](B11-costs-reports-20261202.md): saved received_local_date/cost_due_days/date, boundary và opening due date. | Không tính lại hạn lô cũ khi đổi cấu hình. |

## Tiền và công nợ — 64 CN

| Mã | Bằng chứng CRM/API hiện có | Oracle hoặc phần tích hợp đã bổ sung |
|---|---|---|
| CN01 | [B14](B14-acceptance-map-20261203.md) | Retail S/P400000, PAID/credit0; native WEB09. |
| CN02 | [B14](B14-acceptance-map-20261203.md) | Retail thiếu tiền bị 422; sửa tiền rồi mới chốt, không sale trước đó. |
| CN03 | [B14](B14-acceptance-map-20261203.md) | D1000000/S400000/P0 → D1400000; không zero receipt/event. |
| CN04 | [B14](B14-acceptance-map-20261203.md) | P250000 → paid250000/credit150000/D1150000, nguyên FIFO. |
| CN05 | [B14](B14-acceptance-map-20261203.md) | P400000 → paid400000/credit0, nợ cũ1000000 giữ nguyên. |
| CN06 | [B14](B14-acceptance-map-20261203.md) | P700000 = sale400000 + debt300000, D700000. |
| CN07 | [B14](B14-acceptance-map-20261203.md) | P1500000 → retained1400000/change100000/D0. |
| CN08 | [B14](B14-acceptance-map-20261203.md) | Thu500000 từ D1150000 →650000, không sửa sale/kho. |
| CN09 | [B14](B14-acceptance-map-20261203.md) | Thu tiếp700000 → retained650000/change50000/D0. |
| CN10 | [B14](B14-acceptance-map-20261203.md) | SiteIsolationTest: D1=1000000/D2=0; bán400000/đưa700000 tại điểm2 trả300000. |
| CN11 | [B18](B18-acceptance-map-20261203.md) | Một khách/bốn READY accounts 1000000+2000000+0+500000; writer thật giữa RR: cũ3500000/mới3300000. |
| CN12 | [B14](B14-acceptance-map-20261203.md) | Thu nợ độc lập sale_id NULL, không phân bổ hóa đơn cũ hoặc tăng revenue/kg. |
| CN13 | [B14](B14-acceptance-map-20261203.md), [B18](B18-acceptance-map-20261203.md) | Một receipt700000 với hai components400000/300000, không cộng trùng header. |
| CN14 | [B18](B18-acceptance-map-20261203.md) | Golden bán10000000/thu9000000/credit3000000, seller7000000/collector2000000; UI/native/CSV. |
| CN15 | [B14](B14-acceptance-map-20261203.md) | Thu01:00 thuộc ca/kỳ đang mở, không tự chuyển theo ngày lịch. |
| CN16 | [B14](B14-acceptance-map-20261203.md) | Account về0 sau thu nhưng snapshot lúc mua paid250000/credit150000 giữ nguyên. |
| CN17 | [B17](B17-acceptance-map-20261203.md) | Paired close thật, expiry/runtime-off rồi replay sale+collection; digest không đổi. |
| CN18 | [B14](B14-acceptance-map-20261203.md) | Hai PID tranh D650000/P700000: một thu650000/trả50000, loser stale. |
| CN19 | [B13](B13-payments-foundation-20261203.md) | Nợ đầu không tăng doanh thu/đơn/kg/receipt/cash. |
| CN20 | [B14](B14-acceptance-map-20261203.md), [B18](B18-acceptance-map-20261203.md) | Current read/site/customer/cash permissions, links tách quyền; B19 API mở rộng cutover và cash sidecar. |
| CN21 | [B14](B14-acceptance-map-20261203.md) | Giá vốn20000→21000 không sửa sale/payment/debt/cash. |
| CN22 | [B17](B17-acceptance-map-20261203.md) | Collection ↔ Begin hai thứ tự, cutoff tuần tự và COUNTING từ chối ghi sau mốc. |
| CN23 | [B14](B14-acceptance-map-20261203.md) | Preview/read không writes; real SQL faults rollback graph POSTING. |
| CN24 | [B15](B15-acceptance-map-20261203.md) | Amount300000→200000, debt700000→800000, net cash−100000; lịch sử gốc bất biến. |
| CN25 | [B18](B18-acceptance-map-20261203.md) | T0 debt1000000/T1 thu200000→800000; late opening không back-project vào kỳ cũ. |
| CN26 | [B19 cutover/upgrade](B19-cutover-source-and-concurrency-20261203.md) | Actual hai điểm core22→full28 giữ mọi core row/hash, legacy UNKNOWN, không tự sinh nợ; exact ID bên dưới. |
| CN27 | [B14](B14-acceptance-map-20261203.md) | Preview cũ stale sau thu300000; preview mới D700000/change400000 phải xác nhận lại. |
| CN28 | [B13](B13-payments-foundation-20261203.md), [B19](B19-cutover-source-and-concurrency-20261203.md) | NOT_INITIALIZED/balance null khác explicit READY0; activate không khởi tạo mọi khách; exact IDs bên dưới. |
| CN29 | [B13](B13-payments-foundation-20261203.md) | Hai key/PID không nhập nợ đầu lần hai, kể cả sau explicit0; replay/current ACL. |
| CN30 | [B18](B18-acceptance-map-20261203.md) | Count A expected1000000/count800000/diff−200000 giữ nguyên; effective800000, activity B−200000/cashB0. |
| CN31 | [B15](B15-acceptance-map-20261203.md) | Wrong-customer300000: khách đúng1000000→700000, khách sai700000→1000000, không thu thêm tiền. |
| CN32 | [B15](B15-acceptance-map-20261203.md) | Khách đúng100000→0, phục hồi khách sai, obligation200000/paid0; không auto payout. |
| CN33 | [B15](B15-acceptance-map-20261203.md) | CHECKOUT customer correction bị409 cả preview/write, whole DB không đổi. |
| CN34 | [B16](B16-acceptance-map-20261203.md) | Return C400000/F0, không obligation/payout dương. |
| CN35 | [B16](B16-acceptance-map-20261203.md) | Return F400000/C0, nợ khác300000 giữ nguyên. |
| CN36 | [B16](B16-acceptance-map-20261203.md) | Return F250000/C150000, đúng từng chân. |
| CN37 | [B16](B16-acceptance-map-20261203.md) | Admin chứng minh tiền thu sau bằng receipt revision/narrative, không tự phân bổ collection vào sale. |
| CN38 | [B16](B16-acceptance-map-20261203.md) | Stock return/VOID tạo PENDING_REVIEW cùng outer claim, chưa C/F trước approve. |
| CN39 | [B16](B16-acceptance-map-20261203.md) | Current debt100000 không cho C150000; stale cần review mới. |
| CN40 | [B16](B16-acceptance-map-20261203.md) | Return100000 yêu cầu exact F60000/C40000; pair khác dù cùng tổng vẫn sai. |
| CN41 | [B16](B16-acceptance-map-20261203.md) | Hai distinct keys/PID approve một resolution: một debt leg/obligation/outbox, không ghi đôi. |
| CN42 | [B16](B16-acceptance-map-20261203.md) | StockDispositionTest: SELLABLE3/HOLD2 rồi waste2, R200000/F125000/C75000, cost PENDING. |
| CN43 | [B16](B16-acceptance-map-20261203.md), [B18](B18-acceptance-map-20261203.md) | Approved chưa là paid; intent chỉ reserved; actual100000 hai lần mới giảm obligation/cash200000. |
| CN44 | [B16](B16-acceptance-map-20261203.md) | Actual100000+150000; hai PID tranh reservation cuối150000; mất actual POST response → lookup/replay không chi đôi. |
| CN45 | [B17](B17-acceptance-map-20261203.md) | Unknown outgoing chặn Begin; verified cancel rồi begin thật; COUNTING/CLOSED không payout. |
| CN46 | [B16](B16-acceptance-map-20261203.md) | Checkout700000=currentsale400000+olddebt300000, chỉ hoàn giá trị sale400000. |
| CN47 | [B17](B17-acceptance-map-20261203.md) | 500000+9000000−250000−8000000=1250000; counted1240000/diff−10000 được duyệt, không event bù. |
| CN48 | [B17](B17-acceptance-map-20261203.md), [B18](B18-acceptance-map-20261203.md) | Retail tender750000/change250000/retained500000; actual refund250000 → cash/count250000, không trừ thừa hai lần. |
| CN49 | [B17](B17-acceptance-map-20261203.md) | NEXT_SHIFT500000+MANAGER740000=counted1240000; receiver tự nhận, MANAGER không cash source. |
| CN50 | [B17](B17-acceptance-map-20261203.md) | Closed source nhận400000/500000 còn100000; dispute/paper riêng, không mở lại ca nguồn. |
| CN51 | [B17](B17-acceptance-map-20261203.md), [B19 opening](B19-public-opening-20261203.md) | Receive/replay và UNIQUE source-use chung OPENING/FUNDING; actual hai PID chỉ một use. |
| CN52 | [B18](B18-acceptance-map-20261203.md) | Sửa sau chốt giải thích variance, không sửa count/snapshot hoặc tạo cash-out giả tại B. |
| CN53 | [B16](B16-acceptance-map-20261203.md), [B17](B17-acceptance-map-20261203.md) | Approve A, actual payout B, nguồn return/revenue cũ giữ nguyên; actual lifecycle đã kiểm bổ sung. |
| CN54 | [B18](B18-acceptance-map-20261203.md) | Adjustment+50000 tại T2 →850000, không cash event; T0/T1 vẫn1000000/800000. |
| CN55 | [B16](B16-acceptance-map-20261203.md) | Runtime/site/current ACL, owner intent và CASH-only; receiver không được impersonate. |
| CN56 | [B16](B16-acceptance-map-20261203.md) | Nguồn đã C/reserved/paid từ chối sửa đơn giản, không xóa lịch sử/liên kết. |
| CN57 | [B14](B14-acceptance-map-20261203.md) | API18/448: missing/wrong customer/receipt source bị422, uninitialized wholesale409; whole DB không đổi. |
| CN58 | [B16](B16-acceptance-map-20261203.md) | F50/C50 bị422, exact60/40 mới approve một lần. |
| CN59 | [B15](B15-acceptance-map-20261203.md) | Gốc250000/effective200000/sourcev2/pending190000, account0; pending không có after và read không mutation. |
| CN60 | [B18](B18-acceptance-map-20261203.md) | Receipt300000 → DEBT100000+REFUND200000; hai actual100000 giữ historical retained300000. |
| CN61 | [B18](B18-acceptance-map-20261203.md) | Same-session1000000→800000/replay; close expected800000/ORIGINALv2; zero-effect same-clock witness riêng. |
| CN62 | [B16](B16-acceptance-map-20261203.md) | Trước approve không payout; full250000 một actual post; F0 không chi; không hủy lịch sử đã giao. |
| CN63 | [B17](B17-acceptance-map-20261203.md) | Actual receipt400000→opening400000; late receipt100000 chưa tăng cash đến FUNDING→500000. |
| CN64 | [B16](B16-acceptance-map-20261203.md) | Legacy explicit registration, typed opening đúng khách/điểm/per-sale/global cap; không suy nợ/paid từ thiếu dữ liệu. |

### Định danh trực tiếp CN26/CN28

- `Tests\Feature\Payments\Upgrade\TwoSiteCutoverUpgradeTest::test_actual_core_two_site_history_upgrades_then_public_cutover_and_financial_commands_replay_without_synthetic_debt`: artifact `b14-b19-cutover-upgrade-first-junit.xml`, **1/137 PASS**. Child app core22 thật tạo hai điểm/legacy sales/closed stock snapshots; full28 giữ exact core hashes, explicit debt125000/0, legacy UNKNOWN, public CASH opens rồi checkout/collect/count/handover/replay. Năm reconcile sạch, FK1/TX0. Đây là upgrade thật, không chỉ fixture khởi đầu ở full.
- `Tests\Feature\Payments\Opening\OpeningReceivablesTest::test_cn19_cn28_legacy_opening_including_zero_is_exactly_one_document_entry_and_ready_account`, dataset **explicit zero**, và `::test_missing_account_and_explicit_not_initialized_are_unknown_until_verified`: [B13](B13-payments-foundation-20261203.md).
- `Tests\Feature\Payments\Checkout\CommandsTest::test_wholesale_requires_ready_account_even_when_customer_tenders_the_full_sale_price` và `Tests\Feature\Payments\Checkout\ApiTest::test_cn57_uninitialized_wholesale_account_returns_http_409_without_sale_stock_or_money_writes`: NOT_INITIALIZED không được coi như READY0.
- `Tests\Feature\Payments\Checkout\SiteIsolationTest::test_cn10_checkout_returns_surplus_at_second_site_without_collecting_debt_at_first_site`: explicit READY0 tại điểm2 vẫn bán400000/nhận700000/trả300000, không chạm debt1000000 tại điểm1.
- `Tests\Feature\Payments\Cutover\SourceIntegrityTest::test_activation_requires_active_later_unused_period_and_does_not_initialize_unknown_customers`: activation không tự tạo READY cho khách chưa xác nhận. Nằm trong coherent owned **40/305 PASS**; không cộng lại vào upgrade1/137.

## Thông báo server/CRM — 8 NT

| Mã | Bằng chứng CRM/API hiện có | Ranh giới client/thiết bị |
|---|---|---|
| NT01 | [B12/G-KHO](B12-warehouse-acceptance-20261203.md): outbox chỉ sau commit, rollback/replay không thêm nghiệp vụ/inbox; [B16](B16-acceptance-map-20261203.md)/[B17](B17-acceptance-map-20261203.md) bổ sung nguồn tiền. | Không thay push thật. |
| NT02 | [B12/G-KHO](B12-warehouse-acceptance-20261203.md): worker retry/crash windows, inbox dedup; restore chạy worker không nhân nghiệp vụ. | Provider fake chỉ chứng minh server retry. |
| NT03 | [B12/G-KHO](B12-warehouse-acceptance-20261203.md), [B16](B16-api-ui-20261203.md), [B17](B17-api-ui-20261203.md): current scope/ACL, unread và safe payload. | Không suy màn khóa vật lý. |
| NT06 | [B12/G-KHO](B12-warehouse-acceptance-20261203.md): installation/session/version/revoke trên server; [B19 lease](B19-offline-read-lease-20261203.md) kiểm persisted device/PAT expiry. | Offline logout/reinstall/client cache còn B23–B24. |
| NT07 | [B12/G-KHO](B12-warehouse-acceptance-20261203.md): read_at/unread/read-all đến mốc server, item mới không bị đọc nhầm. | Đồng bộ điện thoại/iPad thật chưa kiểm. |
| NT08 | [B11](B11-costs-reports-20261202.md), [B12 restore](B12-backup-restore-20261203.md): nhắc giá UTC+7 daily dedup/current permission, lô vừa có giá bị loại. | Scheduler không thay kiểm push client. |
| NT09 | [B16](B16-acceptance-map-20261203.md): requested/approved/available actual commands/outbox8/57, rollback/dedup/current ACL và core isolation. | FCM/APNs/installation thiết bị còn B24. |
| NT10 | [B17](B17-acceptance-map-20261203.md): sent/received/discrepancy/resolved, immutable audience/current ACL, dispatch/inbox/rollback thật. | Không auto-receive/consume; chưa push vật lý. |

## Các lớp tích hợp B19 không được bỏ qua

- [Chuyển sổ/source/upgrade](B19-cutover-source-and-concurrency-20261203.md): owned40/305, upgrade1/137 và old consumers25/158 là các tập riêng. Prepare → freeze actual latest stock close/server cutoff → explicit debt0/dương → activation; replay/rollback và bảy races hai PID. Có native1213/retry thực; không có bằng chứng1205.
- [Mở ca công khai](B19-public-opening-20261203.md): full17/111, actual handover opening1/13 và sáu races6/108. Canonical UUID/source-set; một outer transaction; nguồn HANDOVER chỉ tiêu thụ một lần; lookup giữ initial opening prefix sau khi quỹ đổi trạng thái. Core/null không query tiền.
- [Điều chuyển sau activation](B19-transfer-modes-20261203.md): blocker CASH đã sửa và kiểm **full30/1014, core21/412 PASS**. Full gồm **7 ca CASH/mixed mới** và **23 races STOCK_ONLY cũ**; không gọi 23 races đó là CASH races. Exact money/debt digests giữ nguyên quanh tác vụ kho; năm reconcile PASS.
- [Offline read lease](B19-offline-read-lease-20261203.md): core21/113 và full21/113 riêng, GET `/me` current permissions/device/sites, UTC6 server_time/offline_read_until min theo TTL/device/PAT. AC17/AC69 vẫn KAD CRM/API; chưa chứng minh cache, monotonic clock hoặc offline journal trên Flutter.
- [Backup/restore core/full](B19-backup-restore-20261203.md): backup → restore vào hai đích mới → application/recovery → fresh-process verify đều exit0. Full giữ literal debt/cash/reservations/partial handover, năm reconcile, sáu HTTP replay, hai CSV và private ảnh/FID; verify core88/full118 bảng đều0mutation. Đây là release/source-bound local proof, không tự xác nhận RPO/RTO hoặc service manager production.
- [OpenAPI0.19.0](B19-openapi-20261203.md) đã structural/formal PASS,35/35 mẫu HTTP thực và18/18 negative schema vectors. [API handoff](../api-handoff.md), [operations](../operations.md) và [backup CLI](../backup-restore-cli.md) đã hoàn tất; pagination theo từng schema, notifications dùng cursor, sites/permissions không phân trang. Không đổi API để khớp tài liệu.

## B19.V1 — vai trò, hai điểm và hồ sơ còn cần chốt

JUnit API/CRM đã đọc trực tiếp, mỗi lượt không failure/error/skip:

| Artifact trong `backend/storage/logs/` | Profile/kết quả | SHA256 |
|---|---|---|
| `b14-b19-ui-api-ui-blocked-candidate-junit.xml` | full, 10/283 PASS | `c8c82bdd0d8bce8240d38fb470b4de326e1404088dbec1448249e6dc2ba4648e` |
| `b14-b19-ui-api-candidate-final-junit.xml` | full, 1/8 PASS; exact latest-period/same-clock freeze candidate ID | `d82f082d0f0f0df9c3c3cd08f63a031f1145d615e42d24b65fd53921dc172e8b` |
| `b14-b19-ui-core-affected-junit.xml` | core, 14/132 PASS | `ed099daef3159eec35482fe6449c65feb63c406fe0da925782ec43640c6d2f25` |

Hai full targets cung cấp 11 ID API/CRM hiện tại; target core là profile riêng, không cộng thành một suite full. Fresh core và cả ba full shards đã terminal PASS như bảng dưới. Counts ở đây là raw artifacts, tách khỏi latest-per-ID inventory sau scoped overrides.

| Broad artifact trong `backend/storage/logs/` | Profile/phạm vi | Kết quả terminal |
|---|---|---|
| `b14-b19-core-regression-junit.xml` | core | 2006 tests /16463 assertions PASS |
| `b14-b19-full-core-shard-junit.xml` | full shard A | 2006 tests /16501 assertions PASS |
| `b14-b19-full-refunds-reporting-shard-junit.xml` | full shard B | 260 tests /3719 assertions PASS |
| `b14-b19-full-payments-shard-junit.xml` | full shard C | 506 tests /9441 assertions PASS |

Bốn broad JUnit đều failure/error/skip0. Raw core là2006/16463; ba full shards có2772 disjoint IDs/29661 assertions. Mỗi profile chọn thêm đúng target248 IDs đã chạy lại, nên latest assertions tăng1 thành core16464/full29662 mà số ID không tăng. [Inventory cuối](B19-regression-inventory-20261203.json) kiểm missing/duplicate/shard-overlap/unexpected/invalid đều0; không trộn profile hoặc gọi các shards là một tiến trình broad.

[Inventory browser cuối](B19-browser-inventory-20261203.json) giữ original batch45=31PASS/6failures/8errors, focus8=4PASS/4errors và Bootstrap target1error. Batch Shell153 gồm19 caller IDs đạt17PASS/2 stale-element errors; target cuối cả ba Compensation IDs đạt3/82 PASS sau khi test đợi đúng `livewire:navigated`. Chỉ thay kết quả của đúng IDs theo override order; latest46/46 PASS/1455 assertions,0missing/nonpassing/unexpected/invalid. Lỗi ban đầu không bị xóa, không có product change và không mô tả đây là một clean46 broad run.

| Phần cần đối chiếu | Bằng chứng đã thấy | Kết luận tại thời điểm lập map |
|---|---|---|
| Hai operator/hai điểm trên CRM kho | [B12.V1](B12-two-sites-20261203.md), native1/39; hai browser session/manager chỉ gán điểm riêng, actual document/actor IDs, manifest và reconcile. | Bằng chứng core lịch sử rõ; không tự thay toàn bộ CRM tiền B19. |
| Hai điểm upgrade và CASH admission | Upgrade1/137 ở trên, public opening races và [CASH/mixed transfers](B19-transfer-modes-20261203.md). | Backend integration có thực; không gọi các bước command là thao tác browser. |
| API hiện tại phân quyền/điểm | `Cutover\ApiTest::test_cutover_read_permissions_site_isolation_and_profile_revocation_never_expose_private_account_facts`; `::test_public_zero_opening_has_new_zero_evidence_and_cash_sidecar_requires_current_cash_view`; `Checkout\ApiTest::test_staff_without_cash_view_can_checkout_and_collect_but_never_receives_cash_aggregates` trong [B14 map](B14-acceptance-map-20261203.md). | Cutover-only actor thiếu customers.view không thấy account; foreign site bị403; shifts-only không cash sidecar; full reader thấy rồi bị che sau revoke. Đây là các vai trò quyền thực, không chỉ nhãn role. |
| CRM current permissions/pending | `Cutover\UiTest::test_current_profile_and_cash_permissions_are_rechecked_on_existing_crm_pages`; lost-response prepare/public-open và stale freeze review giữ input/key. [B17 CRM](B17-api-ui-20261203.md) có receiver-only không cash.view và nhãn giver/receiver thật. | Có kiểm Livewire/role capabilities; không suy mọi role đã chạy toàn bộ màn native. |
| Native B19 và nguồn fixture | [Metadata B19](assets/B19-native-environment.json): hai site IDs, manager + physical_giver, source hashes. [API/UI evidence](B19-api-ui-20261203.md) giữ positive1/58 và zero-loss1/19 lịch sử; tracked portable entrypoint chạy đúng hai IDs đạt2/77; union browser cuối46/46 theo inventory. | Metadata không nói actor thứ hai đã thao tác native; URL hết vòng đời sau harness, không phải staging thường trực. Từng artifact/source được phân biệt, không lấy setup metadata thay một actor đăng nhập. |
| Hồ sơ vai trò toàn bộ WEB01–WEB12 tại B19 | B12 V1 cung cấp actual hai operator/hai điểm; B19 API/CRM và B14/B17 cung cấp capability actors ở các hàng trên. [Hồ sơ V1 cuối](B19-role-two-site-20261203.md) nối run/source/actor/site/người đối chiếu với hai inventory. | **DAT_LOCAL trong phạm vi B19.V1**:24 fully qualified methods trong hồ sơ khớp inventory đúng loại backend/browser, các datasets có kết quả riêng. Không yêu cầu ba tên role cố định hoặc mỗi actor chạy mọi màn; không suy pilot production. |

B19.V1 yêu cầu tài khoản theo vai trò và hai điểm trong môi trường thử, không đòi pilot production hoặc ba tên role admin/trưởng điểm/nhân viên. Actor có permission set và assignment rõ là căn cứ hợp lệ. Danh tính synthetic, quyền thực, chứng từ và người kiểm tra phải truy được trong hồ sơ; không đưa password/token vào evidence tracked. Nếu dùng union nhiều lượt, nêu rõ lượt nào bảo đảm từng role/site và source nào bị thay sau lượt đó. Nguồn lịch sử B12 không được mô tả thành ca tiền sau cutover; nguồn API/Livewire không được mô tả thành thao tác native.

## Các điều kiện G-CRM đã hoàn tất

1. **B19.01/K2 đã đủ bằng chứng local:** [inventory backend](B19-regression-inventory-20261203.json) chốt core2006/16464 và full2772/29662 latest-per-ID PASS; raw counts và target248 của từng profile được giữ riêng. Missing/duplicate/shard-overlap/unexpected/invalid đều0, lineage nguồn cuối sạch. Các số B12–B18 trong map vẫn là checkpoint lịch sử.
2. **B19.02/V1 đã đủ bằng chứng local:** [inventory browser](B19-browser-inventory-20261203.json) đạt46/46 latest IDs/1455 assertions và [hồ sơ vai trò/hai điểm](B19-role-two-site-20261203.md) nối capability actors, nguồn/site/version/người đối chiếu. Original failures/errors và exact later targets được giữ nguyên; không gọi đây là một clean46 broad run. Browser viewport không phải iPad vật lý hoặc Flutter.
3. **B19.04 đã đủ bằng chứng local:** [backup/restore core/full cuối](B19-backup-restore-20261203.md) đạt cả backup/restore/verify, typed source/projection/literal balances, năm reconcile, sáu same-key HTTP replay, hai CSV tài chính, private ảnh/FID và0mutation khi verify. Không dùng restore kho B12 thay full B19; source release và những delta test sau capture được ghi riêng.
4. **B19.05–.07 đã đủ bằng chứng local:** [OpenAPI](B19-openapi-20261203.md), [API handoff](../api-handoff.md), [operations](../operations.md) và [backup CLI](../backup-restore-cli.md) đã kiểm. URL/IDs thuộc fixture ephemeral có metadata, secret lấy ngoài Git; runbook phân biệt rollback tương thích schema với production riêng. Pagination mô tả đúng từng schema/cursor. Các phần app/FCM/APNs thật và chính sách vận hành production không được suy DAT từ kết quả local.
5. **B19.08/D1 DAT_LOCAL:** [Gate tổng](B19-crm-acceptance-20261203.md) đã nối mọi evidence với source1634 cuối, portable runner cuối2/77 PASS, cleanup6checks/12assertions và primary plan/acceptance/progress. G-CRM DAT local; điểm tiếp tục B20.01, Flutter0/68.

Kiểm bản đồ: **139 mã riêng biệt**, không lặp, không chứa 10 mã KAD; đủ 67 AC/64 CN/8 NT. Bản đồ không thêm mã nghiệm thu mới cho public cutover, lease hoặc WEB test.
