# Theo dõi nghiệm thu CRM/API và Flutter

Căn cứ [plan nghiệp vụ 1.8](../PLAN_CRM_FLUTTER.md) và [checklist kỹ thuật 1.5](../PLAN_KY_THUAT_CRM_FLUTTER.md). Giữ nguyên149 mã, tách kết quả **CRM/API** và **Flutter** để làm CRM trước. Cập nhật ngày02/12/2026; xem bằng chứng [B01](evidence/B01-20261202.md), [B02](evidence/B02-20261202.md), [B03](evidence/B03-20261202.md), [B04](evidence/B04-20261202.md), [B05](evidence/B05-20261202.md), [B06](evidence/B06-20261202.md), [B07](evidence/B07-20261202.md), [B08](evidence/B08-20261202.md), [B09 đang triển khai](evidence/B09-20261202.md). Nhập tồn đầu, mua hàng/thực nhận và bán FIFO đã có action/API/CRM/browser; browser chung vẫn có lỗi thao tác native gián đoạn và cổng toàn bộ còn mở.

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

[Đặc tả Laravel mục 5](CRM_LARAVEL_IMPLEMENTATION.md#5-kế-hoạch-kiểm-thử-laravel-và-giao-diện) quy định test API/action/Livewire và 12 luồng browser WEB01–WEB12. Khi thực hiện, gắn file test/WEB tương ứng vào từng mã AC/CN/NT ở cột bằng chứng; các mã WEB là test kỹ thuật bổ trợ, không thay hoặc tăng số 149 mã nghiệp vụ. Chỉ có test action/API chưa đủ bằng chứng cho mã yêu cầu thao tác giao diện.

## Kho và bán hàng · 69 AC

| Mã | Bước CRM/API | Bước app | CRM/API | Flutter | Tổng | Test và bằng chứng |
|---|---|---|---|---|---|---|
| AC01 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): PurchasePlanCommands/API/UI và ReceivingTest native lập/gửi100kg, stock_events vẫn0 trước nhận |
| AC02 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): ReceiveGoods/API/UI/browser nhận96/100, movement/balance96 và cònchờ4 |
| AC03 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): nhận96 rồi4 tạo2receipt/2lot, stock100, đối soát khớp, browser desktop/tablet |
| AC04 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): replay/current-read, lookup saucommit, unknown response giữ key/payload,2process cùngkey chỉ1lần ghi |
| AC05 | B05 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): nhận101.125/100 cần lýdo, nguyên dựkiến, sốthừa/chênhlệch, outbox; action/API/Livewire |
| AC06 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC07 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC08 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC09 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC10 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC11 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/UI/WEB04 bán12 với2dòng8/4, mộtđơn180000đ, tồnA0/B26 |
| AC12 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): 2process/MySQLconnection tranh lượngcuối, SiteLock, không âm và đốisoát; core6/223/full28/748 |
| AC13 | B06 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): race bán↔xuất kho technicalfixture2chiều đãđạt; chạy lại Transfer thật B09 |
| AC14 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API/UI/WEB05 stale→STOCK_CHANGED, explicitpreview7/5; khôngtựđổiFIFO |
| AC15 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API replay cùngkey qua expiry/CLOSED/lostcreatequyền, khôngghi thêm |
| AC16 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale/API cùngkeyđổi payload trảconflict, header/body khác nhau422, khôngghi thêm |
| AC17 | — | B23 | KAD | CHUA_LAM | CHUA_LAM | — |
| AC18 | B06 | B23 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): API/UI/WEB05 làm mất phản hồi sau committhật; lookup/retry cùngkey/payload nhận đơncũ |
| AC19 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): PostSale AC19 local10/toànchợ60,preview15 bịchặn; full14/92, đốisoátkhớp; khônglấy tồnđiểm khác |
| AC20 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): Action thật xuất20: nguồn0, TRANSIT20, đích0; giữ lô/FIFO. Còn luồng browser và hồi quy B09. |
| AC21 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): Action thật nhận hết20: TRANSIT0, đích20, cùng lô. Còn luồng browser và hồi quy B09. |
| AC22 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): API/Livewire đã kiểm receipt18/20 + inspection SHORT2 không movement; còn ca19/20, cạnh tranh và browser. |
| AC23 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): Action thật nhận12 rồi8: hai receipt, TRANSIT20→8→0, đích0→12→20; còn cạnh tranh/chống vượt và browser. |
| AC24 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): API/Livewire cân21, nhận SELLABLE12/HOLD8, EXCESS1 ngoài balance; Count loại trừ đã kiểm full10/104. Còn browser/hồi quy. |
| AC25 | B10 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC26 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): API/Livewire ghi TRANSIT_WASTE2 từ SHORT2, hồ sơ trách nhiệm/ca và link nguồn; SITE không giảm lần hai. Còn ca1kg, race cap và browser. |
| AC27 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): Smoke xác minh raw attributes lô/fifo_at không đổi; còn bán FIFO thật tại đích sau điều chuyển. |
| AC28 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): Schema/action lưu ca xuất và ca nhận riêng; chưa chạy ca khác kỳ/qua ngày bằng action thật. |
| AC29 | B03 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | Identity Access/Auth/IdentityUi, CatalogApi/Livewire/Image và browser WEB01; quyền theo site đạt ở nền. Còn projection tồn toàn chợ B04 và URL/chứng từ các module. [B03](evidence/B03-20261202.md) |
| AC30 | B03 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | CatalogApi Resource allowlist, private image và Livewire không trả field giá giả gắn vào model. Còn dữ liệu lô/giá/báo cáo thật B05/B11 và phần tiền. [B03](evidence/B03-20261202.md) |
| AC31 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hao hụt đã ghi 3/30 → book27; phát hiện mới2 và actual24 → chỉ WASTE2 + adjustment−1, tổng hao hụt5 |
| AC32 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hai tiến trình bán/nhận thật ↔ Begin cả hai thứ tự, chứng minh MySQL lock wait; cutoff/ledger khớp, COUNTING chặn lệnh thường |
| AC33 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): hai key Close cạnh tranh, replay/currentread và browser mất phản hồi HTTP200 sau commit → cùng key; một snapshot/một lần điều chỉnh |
| AC34 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): Close PENDING cost được, snapshot giữ trạng thái/phiên bản lúc chốt; API/report desktop/tablet chỉ rõ thiếu giá, không coi null bằng0 |
| AC35 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC36 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC37 | B09 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B09](evidence/B09-20261202.md): Action thật đọc market tại các mốc TRANSIT20/8/0: tổng hệ thống luôn20, không Site NULL giả. Còn browser/hồi quy báo cáo. |
| AC38 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): puremath/PostSale/API/UI kg3lẻ và nhiều nhóm/giá, tổng nhóm=tổngdòng=sale, decimalstring |
| AC39 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC40 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Commands core/full22/438 + API/UI21/228 mỗi profile; browser DESTROY sau đóng ca thật ghi ca mới, snapshot cũ bất biến |
| AC41 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): OpeningPosting, ReconcileInventory, DevelopmentOpeningSeederTest; WEB03 ghi/đọc tồn, seed4điểm qua action và đối soát khớp; Flutter chưa làm |
| AC42 | B12 | B25 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC43 | B08 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Commands HOLD2 khi tồn0 rồi Waste một lần đã đạt; API/UI đạt, native mixed/HOLD WEB06 chưa đi qua click mở form |
| AC44 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): ChangeStockCondition cặp SELLABLE/HOLD, tổng không đổi, FIFO chỉ SELLABLE, ACL và nguồn lịch sử; browser HOLD3/27 giữ SELLABLE24 |
| AC45 | B08 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Commands/API/UI chặn VOID sau trả2/10 và cap8 còn lại đã đạt; native xem đơn sau mixed Return trong WEB06 còn chờ |
| AC46 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Concurrency9/326 core/full: VOID↔Return hai thứ tự, 2PID/2connection thật, bên thua409 không ghi thêm; hoàn không vượt nguồn |
| AC47 | B10 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC48 | B10 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC49 | B10 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC50 | B06 | B23 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md) và [B07](evidence/B07-20261202.md): PostSale replay sau CloseShift thật + token hết hạn, trả đúng đơn cũ trước kiểm ca/tồn, current read vẫn bắt buộc |
| AC51 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): hai process cùngsales.post/key chờrequestrow, chỉmộtđơn/sựkiện; lookupowner/currentread |
| AC52 | B06 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B06](evidence/B06-20261202.md): Unit/PostSale/Livewire3.030×12500=37875; tách1.015+2.015→12688+25187, cùngtổng |
| AC53 | B08 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Unit35/64 + Commands22/438 core/full: dòng làm tròn37875 trả lẻ hết, nhiều PRICE basis, net không âm từng phiếu/về0 cuối |
| AC54 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): draft/post thiếu NCC/ngày gốc, giá null, lý do FIFO ước tính; WEB03 có hàng đọc lại tên/lô/lượng và ledger; Flutter chưa làm |
| AC55 | B04 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): replay cùng key, khác key sau READY bị chặn; hai process chỉ một event/lượng tăng; API và WEB03; Flutter chưa làm |
| AC56 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC57 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC58 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC59 | B05 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): test nhận12.350kg lưu cùng lượng vào receipt/lot/movement/balance, không trừ bì nữa. B06 đã kiểm bán12.350kg đúng net và chặn trường bì; vế chuyển kiểm tiếp B09 |
| AC60 | B08 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B08](evidence/B08-20261202.md): Commands/API/UI đảo10→hoàn10 một lần và derived valid/net totals đã đạt; còn dashboard B11 và browser đầy đủ |
| AC61 | B07 | B21 | DAT | CHUA_LAM | CHO_XAC_MINH | [B07](evidence/B07-20261202.md): core-only book27/actual26, chặn bán COUNTING, cancel không ledger, Begin mới/duyệt/chốt lặp → một adjustment−1/snapshot, tồn26/mở ca tiếp; SQL listener không query payments |
| AC62 | B11 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC63 | B10 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC64 | B10 | B21 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| AC65 | B04 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): generated UNIQUE/CHECK, ngày kỳ kề, hai process mởca, không mở lại cặp điểm/kỳ đã CLOSED bằng fixture; WEB03 mởca thật; hồi quy nhãn đủ hai ngày17/71 mỗi profile đạt. Còn ổn định browser chung |
| AC66 | B04 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): ACTIVE/CLOSING cùng tồn tại, ca giữ kỳ, SKIPPED/NOT_OPERATING và điều kiện đóng đã kiểm bằng action/fixture; còn luồng đóng/bán thật B06–B07 và tổng hợp truy ngược |
| AC67 | B04 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B04](evidence/B04-20261202.md): hai OPENING khác key chỉ một ghi, OpenShift chờ READY, tồn0 và header chung qua WEB03; AC67 three-worker SalesA commit khi OpeningB vẫn khóa đã đạt ở [B06](evidence/B06-20261202.md); giữ chờ browser chung |
| AC68 | B05 | B21 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | [B05](evidence/B05-20261202.md): Clock01:00ngày03/12, lô cũhẹn05/12, đổi2→3 chỉ lômới hẹn06/12; service đọc cuối05/đầu06 đúng. OPENING ngàyhẹn riêng B04 đã lưu; kiểm output quáhẹn thực/báocáo B11 còn lại |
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
| CN19 | B13 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN20 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN21 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN22 | B17 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN23 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN24 | B15 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN25 | B18 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN26 | B13 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN27 | B14 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN28 | B13 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| CN29 | B13 | B22 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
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
| NT01 | B03 | B24 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | OutboxTest + NotificationConcurrencyTest: rollback, event key/source hash, unique inbox/sequence/delivery. Gateway fake và nguồn fixture đạt; còn producers trong action nghiệp vụ thật. [B03](evidence/B03-20261202.md) |
| NT02 | B03 | B24 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | OutboxTest + concurrency: chết sau lease commit, mất phản hồi provider, phục hồi/TTL/retry/stale lease đạt. Còn đối chiếu sổ kho/tiền khi nguồn thật có. [B03](evidence/B03-20261202.md) |
| NT03 | B03 | B24 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | InboxApi/NotificationsUi/Outbox: owner/site/current source ACL, unread count, payload chung và route nội bộ đạt với fixture. Còn resolvers giá/kho/tiền thật. [B03](evidence/B03-20261202.md) |
| NT04 | — | B24 | KAD | CHUA_LAM | CHUA_LAM | — |
| NT05 | — | B24 | KAD | CHUA_LAM | CHUA_LAM | — |
| NT06 | B03 | B24 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | InstallationTest + Identity Authentication/Transaction: logout, account/device revoke, binding version/ownership secret/rebind đạt phía server; cần hồi quy khi có producers thật và tích hợp app B24. [B03](evidence/B03-20261202.md) |
| NT07 | B03 | B24 | CHO_XAC_MINH | CHUA_LAM | CHO_XAC_MINH | InboxApi/NotificationsUi: cursor ổn định, watermark HMAC theo user, đọc tất cả không chạm thông báo mới, read_at/unread API đạt; còn tích hợp nguồn thật. App đa thiết bị B24 chưa chạy. [B03](evidence/B03-20261202.md) |
| NT08 | B11 | B24 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| NT09 | B16 | B24 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |
| NT10 | B17 | B24 | CHUA_LAM | CHUA_LAM | CHUA_LAM | — |

## Cổng nghiệm thu theo đợt

| Cổng | Phần đánh giá | Số phần áp dụng | Điều kiện chuyển tiếp |
|---|---|---|---|
| G-KHO / B12 | CRM/API: 67 AC (trừ AC17/AC69), NT01–NT03, NT06–NT08 | 73 | Đạt cùng kiểm tra trình duyệt/restore rồi chuyển CRM tiền |
| G-CRM / B19 | Toàn bộ phần CRM/API ở bảng trên, gồm 64 CN, NT09–NT10 | 139 | Đạt cùng hợp đồng/API bàn giao và restore rồi mới tạo app tại B20 |
| G-APP / B25 | Tổng của 149 mã | 149 mã | Mọi phần áp dụng đạt, thiết bị thật/bản ký/push và tích hợp được xác minh |

G-KHO/G-CRM chỉ đọc cột CRM/API, không đòi các cột Flutter hoặc Tổng phải DAT. G-APP đọc cột Tổng. Số 139 là số phần kiểm tra CRM/API, không phải tuyên bố đã nghiệm thu toàn bộ 139 mã đa nền tảng.
