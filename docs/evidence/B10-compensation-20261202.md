# B10.04–B10.07 — đối soát và bù sai số21/20kg

Ngày02/12/2026, Windows `W:\PhuocCho`, HEAD `1baba35` cộng working diff trước đó và phần triển khai compensation. Không commit/push hoặc gọi CI remote là đã đạt. [Trả nguồn B10.01–.03](B10-20261202.md) là checkpoint trước; bằng chứng này bổ sung phần còn lại B10.

## Nguồn và hành vi

- Migration mới190000,3models/tables,5actions và shared command orchestration. AVAILABLE_STOCK ghi2stage; COUNT_CORRECTION ghi3stage/event riêng trong một outer CommandRunner. Các DTO chỉ nhận ý định, phiên bản, căn cứ và signed preview, không nhận stock lines tùy ý.
- Hai đầu xác nhận fingerprint riêng. Workflow/confirmation/currentShift/cost không tự làm stale căn cứ; đổi nguồn chỉ nguồn xác minh lại. Apply kiểm lại quyền/active của người xác nhận, currentOPEN STOCK_ONLY shifts và mọi phiên bản/cap trước ghi.
- WAITING có nguyên nhân theo từng đầu khi thiếu ca, COUNTING, xác nhận cũ hoặc hết lượng. Không có bút kho từng phần; mở ca/đọc GET không tự áp dụng. Cùng key đã trả WAITING tiếp tục trả snapshot cũ; muốn áp dụng cần preview/yêu cầu mới.
- Typed proof kiểm dispatch/receipt gốc, count/adjustment âm và snapshot CLOSED, actual movements, giới hạn lũy kế và đúng prefix của chuỗi. Stage POSTING bị loại khỏi reader. Original transfer line, receipt, negative count và close snapshot không bị sửa.
- EXCESS được giải bằng typed link COMPENSATION_RECEIPT; reader cộng additional dispatched/received. Không cho hoàn tất khi vẫn còn TRANSIT, reservation hoặc SHORT/EXCESS.
- CRM có lập/confirm/preview/apply/cancel, trạng thái chờ, căn cứ gốc trong quyền, từng stage và movement detail. API8route mới; OpenAPI0.10.1 có134operations và39lookupoperations. Link xử lý SHORT phân biệt nhận thường/hao hụt/nguồn nhận trả, không gán nhãn trả nguồn thành hao hụt.
- Bốn producer compensation đã tích hợp outbox nguyên tử và recipient snapshot/currentACL. Không dùng kết quả gateway fake để gọi native push đã đạt.

Contract: [transfer-compensations](../transfer-compensations.md). Source chính ở `app/Modules/Transfers/TransferCompensationCommands.php`, `Services/TransferCompensation*`, `Actions/ResolveTransferDifference.php`, `app/Livewire/TransferResolutions/Compensations/`, `Queries/TransferCompensationQuery.php`, controller cùng routes và request lookup.

## Môi trường và kiểm tra chung

PHP8.4.27, Laravel13.45/Livewire4.4.10, FlyEnv MySQL9.6.0/InnoDB3306. Node26.13.1/npm11.20.0. Browser dùng Chrome Headless Shell/ChromeDriver153.0.8010.52. Dev/test/browser/CC/recovery tách schema và tài khoản; shell qua RTK, không reset dev.

| Tập thực chạy | Kết quả và artifact |
|---|---|
| PHPStan toàn app | PASS0errors sau integration cuối |
| Pint toàn backend | PASS; files test/browser mới cũng PASS |
| Unit | PASS132/362, `b10-compensation-unit-final-junit.xml` |
| `npm run build` | PASS3,15s; cảnh báo fontaine tùy chọn như trước |
| PHP lint sau compile Blade riêng | PASS7view liên quan; artifact ignored `.runtime/lint-b10-views.php` |
| OpenAPI structural/route + formal3.1 | PASS134/134,113paths,327schemas; [schema evidence](B10-compensation-schema-concurrency-20261202.md) ghi SHA/runtime/refs cuối |
| Schema/down |12ca duy nhất có PASS qua4+8,296assertions; không gọi một lượt12sạch |
| Concurrency core | PASS7/271,164,035s, `b10-compensation-concurrency-core-final-junit.xml` |
| Concurrency full | PASS7/271,168,125s, `b10-compensation-concurrency-full-final-junit.xml` |
| Hồi quy core ảnh hưởng | PASS82/801 trong một batch349,575s: B0940/363, trả nguồn32/344, kho/count10/94; `b10-compensation-affected-core-junit.xml` |

Các raw JUnit/log ở `backend/storage/logs/` ignored. Fullprofile không đồng nghĩa phần tiền đã được triển khai/nghiệm thu. Chưa chạy full82 hoặc toàn suite backend9.6 tại gate B12/B19.

## Chức năng, API, Livewire và thông báo

Smoke đầu PASS4/173. Sau đó source bổ sung kiểm lịch sử dispatch/receipt và chạy fresh process toàn41ca:40PASS/1ERROR,757assertions,350,538s. Lỗi ở fixture positive count cần verification_note theo B07, chưa tới assertion compensation; chỉ sửa fixture.

Target sau sửa gồm positive-origin1/5 và notifications3/27: PASS4/32,60,889s, `b10-compensation-core-origin-notifications-final-junit.xml`. Tổng44ca chức năng duy nhất có PASS qua hai tập40+4,789assertions; không nói đây là một full44sạch. Lượt positive-only đã khởi động rồi dừng để đổi batch được giữ là ABORTED, không cộng PASS.

Tập bổ sung MixedSourcesTest PASS1/68,52,200s, `b10-compensation-mixed-return-final-junit.xml`: cùng transfer có RETURN dành1kg và EXCESS1kg. Sau bù, nguồn0/đích20/TRANSIT1/reserved1/SHORT1/EXCESS0 vẫn DISCREPANCY; chỉ khi nguồn nhận trả1kg mới thành nguồn1/đích20/TRANSIT0/reserved0/SHORT0/EXCESS0/COMPLETED. D_gốc20/D_hiệu_lực21/additional1/accepted20/returned1, snapshot cũ và reconcile đều đúng. Tổng chức năng compensation cuối là45ca duy nhất/857assertions qua ba tập40+4+1, không phải một full45sạch.

Các ca dùng actions thật:21→dispatch20→declared21/accepted20→source count1/actual0→close−1→mở ca mới→hai đầu xác nhận→+1bù/−1xuất/+1đích. Kết quả nguồn0/đích21/TRANSIT0/EXCESS0; count/snapshot/dispatch/receipt/lot gốc giữ nguyên. Có hai thứ tự xác nhận, AVAILABLE/HOLD,0,4+0,6, replay, stable code, cancel, shared cap hai transfer, noOPEN/COUNTING hai đầu, shift rollover không tự stale, only-source evidence change, read/lookup scoped và direct typed event từ POSTEDchild bị từ chối.

Bốn điểm fault sau correction/dispatch/receipt/audit+outbox chứng minh rollback toàn chain/request/audit/ledger. API và Livewire kiểm actor chỉ thuộc một đầu, stale giữ nội dung, no GET side effects, initial403 trước gửi mới và unknown/lost-response retry dùng cùng key; không cần WRITE còn hiệu lực để đọc lại kết quả đã commit.

Notifications kiểm4producer được đăng ký, recipient đúng đầu và không thêm người xuất hiện sau snapshot, source confirmation stale được resolve mà không ghi kho/gửi nhắc cũ, posted một event và inbox/deep link kiểm lại quyền hiện tại.

## Trình duyệt

`scripts/browser-test.ps1 -Group crm-b10-compensation` trên browserDB riêng: PASS3/81,403,422s, `dusk-b10-compensation-first-junit.xml`. Ba ca native WebDriver, hai browser sessions/hai tài khoản chỉ một điểm:

1. Lập/confirm hai đầu/apply đầy đủ; mở child receipt và biên bản chốt cũ; kiểm hash cũ và reconcile.
2. Source COUNTING giữ chờ, hủy kiểm kê rồi đọc/preview/tiếp tục cùng xác nhận còn hợp lệ; không tự ghi khi vừa mở điều kiện.
3. Thu hồi quyền SOURCE đã xác nhận, hồ sơ chờ; người thay thế xác minh lại rồi áp dụng đúng một lần.

Hồi quy cũ chỉ chọn đúng TransfersTest và TransferReturnsTest qua groups/filter, discovery5ca trước chạy. PASS5/139,171,918s: Return2/71 và Transfers3/68; `dusk-b10-compensation-legacy-final-junit.xml`. Cùng ba ca mới là8ca duy nhất/220assertions qua hai lượt, không gọi fullcrm-core26 đã chạy. Runner đã dọn cổng8001/9515; FlyEnv của người dùng vẫn chạy.

Sáu ảnh final được copy từ lượt3PASS; đã xem ảnh desktop hồ sơ và tablet child posting, không tràn ngang hoặc lộ giá/manifest kỹ thuật:

- [Hồ sơ đã ghi](assets/B10-compensation-mysql96-shell153-posted-desktop.png)
- [Nhận bổ sung tablet](assets/B10-compensation-mysql96-shell153-receipt-tablet.png)
- [Biên bản gốc](assets/B10-compensation-mysql96-shell153-original-close-desktop.png)
- [Chờ kiểm kê](assets/B10-compensation-mysql96-shell153-wait-counting-desktop.png)
- [Tiếp tục](assets/B10-compensation-mysql96-shell153-resumed-tablet.png)
- [Xác nhận thay thế](assets/B10-compensation-mysql96-shell153-reconfirmed-desktop.png)

## Migration và phục hồi

Backup trước190000: `.runtime/b10-dev-backup/before-b10-20261202T145151Z.sql`,236920bytes, SHA256 `cbb3060d2f4d9af2363f03f998e4cfa7211f5833700e00b1e4bb442a0576ea21`. Private/ignored, không đưa credential hoặc dữ liệu dev mới vào Git.

Dev migrate PASS7s từ81bảng/19migrations thành84/20. Ba bảng mới trống; hash chuẩn hóa và số dòng của80bảng cũ ngoài migrations giữ nguyên. `crm:reconcile-inventory` PASS0sai lệch. Không sửa migration đã áp dụng.

[Recovery evidence](B10-compensation-ddl-recovery-20261202.md) trên schema/user riêng chứng minh: restore81/19 khớp toàn81hash; tiêm lỗi sau CREATEheader làm82/19 không có recordmigration; guarded reset/restore lại81/19; chạy forward không đổi190000 thành84/20;80oldtables/19oldmigrationrows giữ nguyên,3bảng mới trống, kho0lệch/FK1/tempclient0. User thử bị từ chối cả4database khác. Đây recovery DDL B10; private images/keys/PITR/RPO/RTO của gate B12 chưa được gọi là đạt.

## Lịch sử lỗi và phạm vi

- Schema lượt đầu12ca:4PASS/8ERROR do Eloquent pluralizer coi compensation là danh từ không đổi số nhiều. Ba model khai báo `$table` tường minh;8ca ảnh hưởng chạy lại PASS8/259;4ca đã PASS giữ số liệu37assertions. Không đổi schema constraint để làm xanh.
- Concurrency đầu có5WAITING ngoài kỳ vọng vì class parent nạp trước khi hash căn cứ được mở rộng, worker nạp source mới. Giữ lượt7=2PASS/5FAIL; fresh process sau source ổn định PASS7/271 core và full. Không sửa kỳ vọng để che version mismatch.
- Functional fixture/error/ABORTED được giữ như mô tả; các tập chạy lại cụ thể có kết quả riêng.

Đã đóng B10.01–.07/K1/K2/D1 trong phạm vi local, checklist110/278, riêng CRM110/210. AC47–AC49 áp dụng CRM/API có bằng chứng đầy đủ; AC63 còn báo cáo nhập xuất tồn B11. Các cổng G-KHO/G-CRM/G-APP vẫn CHUA_DAT, Flutter chưa bắt đầu. Điểm tiếp tục B11.01 là cập nhật phiên giá nhập dưới khóa lô; [B11 notes](../b11-design-notes.md) chỉ là phân tích CHUA_LAM, chưa có implementation B11. Mục tiêu tiếp tục toàn plan vẫn đang active, không đánh dấu toàn CRM hoàn thành.
