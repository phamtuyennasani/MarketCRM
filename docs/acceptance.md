# Theo dõi nghiệm thu CRM/API và Flutter

Căn cứ [plan nghiệp vụ1.9](../PLAN_CRM_FLUTTER.md) và [checklist kỹ thuật1.6](../PLAN_KY_THUAT_CRM_FLUTTER.md). Giữ nguyên149mã vàtách CRM/API–Flutter. Cập nhật03/12/2026: **B01–B13 hoàn tất local,G-KHO DAT,73/73phầnCRM/API core đạt**. [Nghiệm thuB12](evidence/B12-warehouse-acceptance-20261203.md) cóCore881/10247,Concurrency72/2191,browser/viewport/V1 vàrestore. [Nền tiền B13](evidence/B13-payments-foundation-20261203.md) đạt87/623, browser3/75, recoveryM08 và hồi quy core954/12442/full954/12453; CN19/CN29 DAT, CN26/CN28 còn phạm vi checkout/activation cần kiểm tiếp. G-CRM/G-APP cònCHUA_DAT; B14–B19 vàFlutter chưa hoàn tất. Giữ bằng chứng8.4/lượt lỗi riêng, không suy CIremote/thiết bị/pilot đã đạt.

## Cách đánh giá

- CHUA_LAM: chưa có test/implementation của phần được giao.
- DA_CO_TEST: đã có test hoặc runbook, chưa chạy đủ phạm vi.
- KHONG_DAT: đã chạy và còn lỗi.
- CHO_XAC_MINH: có phần đã kiểm tra nhưng thiếu bằng chứng bắt buộc còn lại.
- DAT: đủ kết quả mong đợi cho phần tương ứng, có test/bằng chứng ở source và môi trường xác định.
- KAD: không áp dụng cho phần đó theo phạm vi dưới đây, không được dùng để bỏ qua kiểm tra chưa làm.

Mỗi hàng có bước chủ trì CRM/API và bước chủ trì app. Cột tổng chỉ DAT khi mọi phần áp dụng của mã đạt; một kết quả API/gateway fake không thay kiểm tra client/native. Khi một phần KAD, cột tổng theo phần còn lại. Bằng chứng ghi đường dẫn test/runbook và file docs/evidence cho từng phần, có thể nhiều link trong cùng ô.

AC17 và AC69 chỉ kiểm tra dữ liệu offline app; MB01–MB06 chỉ kiểm tra app/thiết bị; NT04–NT05 chỉ kiểm tra client/native. Mười mã này có CRM/API=KAD. NT01–NT03, NT06–NT10 có kiểm tra server/CRM ở đợt đầu và kiểm tra tích hợp app ở đợt sau. Các AC/CN còn lại kiểm chứng quy tắc trên CRM/API trước, rồi thao tác hoặc kết quả/quyền tương ứng trên app; không tự mở quyền admin trên app để chạy test.

Bước chủ trì tạo test sớm nhất khi có phụ thuộc. Nếu một mã cần kịch bản tích hợp của bước sau thì giữ trạng thái chờ phần đó, cổng nghiệm thu kiểm tra đầy đủ. Đổi code ảnh hưởng mã đã DAT phải chạy lại phần bị ảnh hưởng.

G-KHO tại B12 chỉ kiểm core kho/bán/giá/báo cáo/thông báo hiện hành:67AC và6NT backend/CRM. Quyền, ledger và nguồn thông báo tiền được mở rộng B13–B19 rồi kiểm lại trước G-CRM; không đặt điều kiện G-KHO phải chờ phần tiền chưa được phép bắt đầu. Các dòng CRM/API core đã đủ hồi quy được cập nhật DAT; Flutter và phần tiền chưa làm giữ trạng thái tương ứng.

[Đặc tả Laravel mục 5](CRM_LARAVEL_IMPLEMENTATION.md#5-kế-hoạch-kiểm-thử-laravel-và-giao-diện) quy định test API/action/Livewire và 12 luồng browser WEB01–WEB12. Khi thực hiện, gắn file test/WEB tương ứng vào từng mã AC/CN/NT ở cột bằng chứng; các mã WEB là test kỹ thuật bổ trợ, không thay hoặc tăng số 149 mã nghiệp vụ. Chỉ có test action/API chưa đủ bằng chứng cho mã yêu cầu thao tác giao diện.

## Kho và bán hàng · 69 AC

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| AC01 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): PurchasePlanCommands/API/UI và ReceivingTest native lập/gửi100kg, stock_events vẫn0 trước nhận |
| AC02 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): ReceiveGoods/API/UI/browser nhận96/100, movement/balance96 và cònchờ4 |
| AC03 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): nhận96 rồi4 tạo2receipt/2lot, stock100, đối soát khớp, browser desktop/tablet |
| AC04 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): replay/current-read, lookup saucommit, unknown response giữ key/payload,2process cùngkey chỉ1lần ghi |
| AC05 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): nhận101.125/100 cần lýdo, nguyên dựkiến, sốthừa/chênhlệch, outbox; action/API/Livewire |
| AC06 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): lô thiếu giá vẫn bán/chuyển/chốt; golden và module113testcase có lượt PASS. [full Dusk27/773](evidence/B12-browser-20261203.md) trên native FK ON. |
| AC07 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): hạn giá lưu theo ngày lịch UTC+7, quá hạn chỉ nhắc; null khác0, không khóa bán. ReceiveGoods15ca trong mixed34/533 và [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC08 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): lô hết hàng chưa có giá vẫn trong danh sách; NativeWEB08 trong [full Dusk27/773](evidence/B12-browser-20261203.md) nhập giá và xem lịch sử thành công. |
| AC09 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): giá cùng lô/phiên qua nhiều điểm, ledger và doanh thu bất biến; goldenv2/source drilldown có lượt PASS; [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC10 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): duplicate/out-of-order/fenced worker, current v2 và cost_as_of v1, lý do/history có lượt PASS; [restore/verify B12](evidence/B12-backup-restore-20261203.md) phục hồi3requests/3runs/39rows. |
| AC11 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/UI/WEB04 bán12 với2dòng8/4, mộtđơn180000đ, tồnA0/B26 |
| AC12 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): 2process/MySQLconnection tranh lượngcuối, SiteLock, không âm và đốisoát; core6/223/full28/748 |
| AC13 | B06/B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): hai process/connection thật PostSale↔DispatchTransfer ở cả hai thứ tự; core/full concurrency8/211 mỗi profile, không âm hoặc ghi trùng, sổ khớp |
| AC14 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API/UI/WEB05 stale→STOCK_CHANGED, explicitpreview7/5; khôngtựđổiFIFO |
| AC15 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API replay cùngkey qua expiry/CLOSED/lostcreatequyền, khôngghi thêm |
| AC16 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API cùngkeyđổi payload trảconflict, header/body khác nhau422, khôngghi thêm |
| AC17 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| AC18 | B06 | B23 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): API/UI/WEB05 làm mất phản hồi sau committhật; lookup/retry cùngkey/payload nhận đơncũ |
| AC19 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale AC19 local10/toànchợ60,preview15 bịchặn; full14/92, đốisoátkhớp; khônglấy tồnđiểm khác |
| AC20 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): xuất20 nguồn0/TRANSIT20/đích0; [browser cuối](evidence/B09-browser-windows-20261202.md) native dispatch và hồi quy Inventory đạt |
| AC21 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): nhận đủ20, TRANSIT0/đích20/cùng lô; [browser cuối](evidence/B09-browser-windows-20261202.md) ghi nhận thực tế và đối chiếu DB |
| AC22 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): Boundary nhận19/20 báo kiểm xong còn1, không tự waste; API/UI/notification và cạnh tranh đạt; [browser inspection](evidence/B09-browser-windows-20261202.md) không tự giảm TRANSIT |
| AC23 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): nhận12+8, business receipt_ref, hai key/tranh nhận, replay sau khóa ca; [browser pending/retry](evidence/B09-browser-windows-20261202.md) chỉ một lần ghi |
| AC24 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md) và [browser cuối](evidence/B09-browser-windows-20261202.md): cân21, ghi SELLABLE12/HOLD8 và quan sát1 ngoài sổ; hồi quy kiểm kê21−1 giữ20, không adjustment ảo |
| AC25 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | Trả1kg chỉ tăng nguồn theo thực nhận0,4+0,6kg, giữ lô/FIFO, reservation và idempotency;32functional qua các tập, race core/full và [Dusk cuối2/71](evidence/B10-browser-20261202.md) đạt. [B10.01–.03](evidence/B10-20261202.md) |
| AC26 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): literal waste1/replay, receive↔waste tranh cap cả hai thứ tự core/full; [browser waste](evidence/B09-browser-windows-20261202.md) chứng từ/ca/trách nhiệm và SITE không trừ lại |
| AC27 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): BoundaryTest nhận lô mới trước rồi lô cũ; PostSale tại đích thực xuất8+4, tổng180000, giữ lô/fifo_at; core/full functional PASS |
| AC28 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): xuất kỳ cũ, nguồn đóng/mở kỳ mới, đích nhận12 ở kỳ cũ rồi đóng/mở kỳ mới và nhận8; ca/kỳ riêng, replay cũ không ghi thêm |
| AC29 | B03 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC30 | B03 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC31 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hao hụt đã ghi 3/30 → book27; phát hiện mới2 và actual24 → chỉ WASTE2 + adjustment−1, tổng hao hụt5 |
| AC32 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hai tiến trình bán/nhận thật ↔ Begin cả hai thứ tự, chứng minh MySQL lock wait; cutoff/ledger khớp, COUNTING chặn lệnh thường |
| AC33 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hai key Close cạnh tranh, replay/currentread và browser mất phản hồi HTTP200 sau commit → cùng key; một snapshot/một lần điều chỉnh |
| AC34 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): Close PENDING cost được, snapshot giữ trạng thái/phiên bản lúc chốt; API/report desktop/tablet chỉ rõ thiếu giá, không coi null bằng0 |
| AC35 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): một đơn hai sản phẩm/hai lô vẫn1đơn, filter không nhân dòng; ReportQueries/exports/goldenv2 đạt; [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC36 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): stock as_of đọc ledger với một consistent snapshot, khác current balance; queries/API/Livewire đạt; hai snapshot race dispatch/receive2/52 đạt. |
| AC37 | B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): market/SITE/TRANSIT/as_of tại20/8/0 giữ tổng20; hồi quy TransitQueries và [browser](evidence/B09-browser-windows-20261202.md) phân biệt nhận/quan sát ngoài sổ |
| AC38 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): puremath/PostSale/API/UI kg3lẻ và nhiều nhóm/giá, tổng nhóm=tổngdòng=sale, decimalstring |
| AC39 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): báo cáo theo business_period_id và nhãn hai ngày, không cắt00:00; queries/API/Livewire và [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC40 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Commands core/full22/438 + API/UI21/228 mỗi profile; browser DESTROY sau đóng ca thật ghi ca mới, snapshot cũ bất biến |
| AC41 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): OpeningPosting, ReconcileInventory, DevelopmentOpeningSeederTest; WEB03 ghi/đọc tồn, seed4điểm qua action và đối soát khớp; Flutter chưa làm |
| AC42 | B12 | B25 | DAT | CHUA_LAM | CHO_XAC_MINH | [restore/verify B12](evidence/B12-backup-restore-20261203.md): backup→restore-check→verify cùngUUIDf5a,88bảng/7ảnh,6chứng từ+ACL,238FK/137CHECK không lỗi; crypto/CSV/outbox/valuation/worker phục hồi, verify cuối0mutation. App/thiết bị còn B25. |
| AC43 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08 nền](evidence/B08-20261202.md): HOLD2 khi tồn0 rồi Waste một lần; API/UI đạt, [browser9.6 cuối](evidence/B09-browser-windows-20261202.md) mixed/DESTROY native và DB đối chiếu đã qua |
| AC44 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): ChangeStockCondition cặp SELLABLE/HOLD, tổng không đổi, FIFO chỉ SELLABLE, ACL và nguồn lịch sử; browser HOLD3/27 giữ SELLABLE24 |
| AC45 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08 nền](evidence/B08-20261202.md): VOID sau trả2/10 bị chặn/cap8 còn lại; [browser9.6 cuối](evidence/B09-browser-windows-20261202.md) native mixed return rồi đọc lại đơn đã qua |
| AC46 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Concurrency9/326 core/full: VOID↔Return hai thứ tự, 2PID/2connection thật, bên thua409 không ghi thêm; hoàn không vượt nguồn |
| AC47 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | COUNT_CORRECTION dùng actions thật, nguồn0/đích21/TRANSIT0,3typed events nguyên tử, giữ snapshot/phiếu gốc và giới hạn bù;45functional/concurrency core+full/browser3đạt. [B10](evidence/B10-compensation-20261202.md) |
| AC48 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | WAITING rõ từng đầu khi thiếu ca/COUNTING/confirmationstale;0bút kho, preview/resume mới giữ ký còn hiệu lực và kiểm ACL/ca lại. Races/source-destcounting/native2actors đạt. [B10](evidence/B10-compensation-20261202.md) |
| AC49 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | TRANSIT0+EXCESS1 khôngcomplete; bù0,4còn0,6 vẫnchờ. Mixed1case bùxong nhưngT1/reserved1/SHORT1 chỉcomplete sau nguồn nhận trả1; không đếmtrùng quan sát. [B10](evidence/B10-compensation-20261202.md) |
| AC50 | B06 | B23 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md) và [B07](evidence/B07-20261202.md): PostSale replay sau CloseShift thật + token hết hạn, trả đúng đơn cũ trước kiểm ca/tồn, current read vẫn bắt buộc |
| AC51 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): hai process cùngsales.post/key chờrequestrow, chỉmộtđơn/sựkiện; lookupowner/currentread |
| AC52 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): Unit/PostSale/Livewire3.030×12500=37875; tách1.015+2.015→12688+25187, cùngtổng |
| AC53 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Unit35/64 + Commands22/438 core/full: dòng làm tròn37875 trả lẻ hết, nhiều PRICE basis, net không âm từng phiếu/về0 cuối |
| AC54 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): draft/post thiếu NCC/ngày gốc, giá null, lý do FIFO ước tính; WEB03 có hàng đọc lại tên/lô/lượng và ledger; Flutter chưa làm |
| AC55 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): replay cùng key, khác key sau READY bị chặn; hai process chỉ một event/lượng tăng; API và WEB03; Flutter chưa làm |
| AC56 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): lô OPENING đã bán/chuyển được bổ sung giá cùng lô, không ghi thêm số lượng/doanh thu; commands/goldenv2 và [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC57 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): bốn điểm dùng cùng kỳ, giữ giờ thực tế; ReportQueries và AC66 riêng1/23 đã đạt. [FullCore881/10247 tạiB12 đã đạt](evidence/B12-warehouse-acceptance-20261203.md). |
| AC58 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): ca giữ kỳ cũ qua00:00/đóng muộn, snapshot và báo cáo truy lại đúng kỳ; ReportQueries/PeriodClosure1/23 và [full Dusk27/773](evidence/B12-browser-20261203.md) đạt. |
| AC59 | B05/B06/B09 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md), [B06](evidence/B06-20261202.md), [B09 MySQL9.6](evidence/B09-mysql96-20261202.md): nhận/bán kg tịnh và chuyển thực12.350kg, giữ đúng ba số lẻ vào receipt/balance/TRANSIT, không trừ bì; vế chuyển core/full PASS |
| AC60 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md) và [B11](evidence/B11-costs-reports-20261202.md): CorrectedSalesReport2/18, golden và dashboard loại đơn đảo đã PASS; [full Dusk27/773](evidence/B12-browser-20261203.md) kiểm đảo/replay không nhân kho. |
| AC61 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): core-only book27/actual26, chặn bán COUNTING, cancel không ledger, Begin mới/duyệt/chốt lặp → một adjustment−1/snapshot, tồn26/mở ca tiếp; SQL listener không query payments |
| AC62 | B11 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): snapshot thiếu giá cố định; cost_as_of thiếu/v1/v2 cho2kg và quyền drilldown đúng. [restore/verify B12](evidence/B12-backup-restore-20261203.md) kiểm snapshot/cost markers không đổi. |
| AC63 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B10](evidence/B10-20261202.md) và [B11](evidence/B11-costs-reports-20261202.md): xuất20/nhận19/trả1, reportSITE+TRANSIT/golden không cộng trùng; [full Dusk27/773](evidence/B12-browser-20261203.md) trả nguồn và [restore/verify B12](evidence/B12-backup-restore-20261203.md) giữ chuỗi chứng từ. |
| AC64 | B10 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | Cân0,4+0,6kg, replay mỗi lần cân và đóng dư0,6giữTRANSIT đạt;8race/248assertions mỗi profile core/full qua6+2cases, gồm lập trả↔nhận thường/hao hụt cả2thứtự, tranh kg cuối và nhận trả↔đóng dư. [B10](evidence/B10-20261202.md), [race](evidence/B10-schema-concurrency-20261202.md) |
| AC65 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC66 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC67 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| AC68 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): ReceiveGoods15ca native trong mixed34/533, saved received_local_date/cost_due_days_applied/cost_due_date, overdue boundary và OPENING ngàyhẹn riêng đạt; không tính lại hạn lô cũ. |
| AC69 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |

## Tiền và công nợ · 64 CN

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| CN01 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN02 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN03 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN04 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN05 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN06 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN07 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN08 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN09 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN10 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN11 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN12 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN13 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN14 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN15 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN16 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN17 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN18 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN19 | B13 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B13 hoàn tất](evidence/B13-payments-foundation-20261203.md): nợ đầu không tăng doanh thu/đơn/kg/thu tiền,87/623/browser3/75/hồi quy954mỗi profile đạt |
| CN20 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN21 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN22 | B17 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN23 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN24 | B15 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN25 | B18 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN26 | B13 | B22 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B13 upgrade/provenance/UNKNOWN](evidence/B13-receivables-20261203.md); activation thật/checkout kiểm tiếp B14–B19 |
| CN27 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN28 | B13 | B22 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B13 null≠READY0](evidence/B13-receivables-20261203.md); luồng checkout kiểm tiếp B14 |
| CN29 | B13 | B22 | DAT | CHUA_LAM | CHO_XAC_MINH | [B13 hoàn tất](evidence/B13-payments-foundation-20261203.md): hai process/key khác chỉ nhập nợ đầu một lần, replay/current ACL vàbrowser đạt; core/full954mỗi profile đạt |
| CN30 | B18 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN31 | B15 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN32 | B15 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN33 | B15 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN34 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN35 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN36 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN37 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN38 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN39 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN40 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN41 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN42 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN43 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN44 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN45 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN46 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN47 | B17 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN48 | B17 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN49 | B17 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN50 | B17 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN51 | B17 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN52 | B18 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN53 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN54 | B18 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN55 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN56 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN57 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN58 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN59 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN60 | B18 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN61 | B18 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN62 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN63 | B17 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN64 | B16 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |

## Thiết bị và giao diện · 6 MB

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| MB01 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB02 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB03 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB04 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB05 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| MB06 | — | B25 | KAD | CHUA_LAM | CHUA_LAM | — |

## Thông báo · 10 NT

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| NT01 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT02 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT03 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT04 | — | B24 | KAD | CHUA_LAM | CHUA_LAM | — |
| NT05 | — | B24 | KAD | CHUA_LAM | CHUA_LAM | — |
| NT06 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT07 | B03 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B12/G-KHO](evidence/B12-warehouse-acceptance-20261203.md): full Core881/10247 và CoreConcurrency72/2191 PASS,0missing/skip; fullDusk27/773 +viewport1/110, real-stock lifecycle, haiđiểmV1 và restore/verify đã đạt. Phạm vi CRM/API core; phần tiền được mở rộng B13–B19, Flutter/native còn chờ. |
| NT08 | B11 | B24 | DAT | CHUA_LAM | CHO_XAC_MINH | [B11](evidence/B11-costs-reports-20261202.md): UTC+7 daily dedupe, soldout/null/0, giá vừa nhập và quyền hiện tại;23reminder tests có lượt PASS; scheduler thật sau [restore/verify B12](evidence/B12-backup-restore-20261203.md) không nhân nghiệp vụ. Flutter/native chưa làm. |
| NT09 | B16 | B24 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| NT10 | B17 | B24 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |

## Cổng nghiệm thu theo đợt

| Cổng | Phần đánh giá | Số phần áp dụng | Điều kiện chuyển tiếp |
|---|---|---|---|
| G-KHO / B12 | CRM/API: 67 AC (trừ AC17/AC69), NT01–NT03, NT06–NT08 | 73 | Đạt cùng kiểm tra trình duyệt/restore rồi chuyển CRM tiền |
| G-CRM / B19 | Toàn bộ phần CRM/API ở bảng trên, gồm 64 CN, NT09–NT10 | 139 | Đạt cùng hợp đồng/API bàn giao và restore rồi mới tạo app tại B20 |
| G-APP / B25 | Tổng của 149 mã | 149 mã | Mọi phần áp dụng đạt, thiết bị thật/bản ký/push và tích hợp được xác minh |

G-KHO/G-CRM chỉ đọc cột CRM/API, không đòi các cột Flutter hoặc Tổng phải DAT. G-APP đọc cột Tổng. Số 139 là số phần kiểm tra CRM/API, không phải tuyên bố đã nghiệm thu toàn bộ 139 mã đa nền tảng.
