# B12 — Nghiệm thu CRM kho / G-KHO

Ngày03/12/2026. Working tree dựa trên `main/1baba35`, chưa commit; PHP8.4.27, Laravel13.45, MySQL9.6.0 FlyEnv với native InnoDB FK ON. **B12 hoàn tất và G-KHO DAT trong phạm vi local CRM/API.** Phần tiền/công nợ B13–B19 và Flutter chưa được nghiệm thu bởi mốc này.

## Kết quả cuối

| Phạm vi | Kết quả terminal và căn cứ |
|---|---|
| Core hiện tại | **881/881 PASS,10247 assertions**, exit0,0error/failure/skip; CLI3975,269s, testcase3974,955814s. `backend/storage/logs/b12-core-current-final-20261203.xml`,336525bytes,SHA256 `785515b32b1b07ae369da22c60fa0d98e49c089d43a793610d8688e57069d8da` |
| Độ đầy đủ | 881 unique IDs khớp discovery,0missing/extra;12file fixture giữ nguyên hash trong toàn lượt. Proof `.runtime/b12-core-coverage-and-freeze-proof.json`,SHA `f9f120450880caceda0abb4062556d8e113257aa603b742eef9320bcd45a84ca` |
| Đồng thời | [CoreConcurrency72/2191](B12-core-concurrency-20261203.md) trên MySQL thật;5Command cases chạy riêng5/61 sau sửa lease;5Shift cases chạy lại trong [affected174/1181](B12-committed-fixtures-20261203.md) sau đổi fixture, không cộng thành testcase mới |
| Unit/static/build | Unit306/823; Pint toàn backend và scoped files sửa sau đó PASS; PHPStan toàn app0; Vite2,21s. Runtime759file vẫn khớp archive đã restore, thay đổi sau đó chỉ docs/tests |
| Browser | [Full27/773](B12-browser-20261203.md) WEB01–08; targetWEB08 riêng1/110 bổ sung đúng1440×900,1280×800,768×1024/chart. Full27 gốc trước assertionaddition được giữ nguyên |
| Hai điểm | [Biên bản V1](B12-two-sites-20261203.md): targetnative1/39, actualsynthetic actor/site/document IDs, collector/privacy PASS, reconcile0, ledger/balance hash trước=sau khi lấy metadata |
| Khôi phục | [Backup→restore-check→verify](B12-backup-restore-20261203.md), UUIDf5a0328c-99fa-4a66-80fe-f46148c31742;88tables/548rows→598sau recovery,7ảnh/6purpose,6chứng từ+ACL,crypto/CSV,238FK/137CHECK0lỗi; verify cuối0mutation |
| Đo thao tác | [190GET nghiệp vụ](B12-api-performance-20261203.md) đúng130HTTP200/60HTTP403;4authusageupdates/0businesschanges. CRM/Livewire timings và2request>2s được ghi riêng; không gọi đây là pilotSLA |
| Hợp đồng API | OpenAPI0.11.0 formal validator PASS,141/141operations khớp route,119paths/343schemas/3449refs; SHA `2bc7ca62047f218a5cc7cf4363c7c6cbabb7193ff540f67ca33931e3c2a4d508` |

## Kiểm tra database sau full Core

Trên đúng env/account/storage riêng `marketcrm_b12_fast_20261203_b50eb96471`, cả `crm:assert-test-database`, `crm:check-database`, `crm:reconcile-inventory` đều exit0. Actual MySQL9.6.0:3306/native1/FK1/READ-COMMITTED/UTC/STRICT_TRANS_TABLES/utf8mb4/profilecore;88bảng/22migrations.

Canonical trước/sau ba lệnh giống nhau, SHA `db4e48d3c101ee40b9fc1c961862f9b1b0b789bd36796276df4e35d1a6c627fe`. Proof `.runtime/b12-core-final-readonly-proof.json`,SHA `ff88f4b8b27c9671d4dbf2979e1e7931d4df08b403b54acedde5f95184bc7cba`. Sandbox còn23rows=22migrations+calendar1 sau cleanup. **Đối chiếu trống cuối suite chỉ là sanity check**; bằng chứng có hàng/ledger/snapshot/TRANSIT lấy từ các testcase, restore và V1, không thay bằng con số0 của sandbox trống.

## Điều kiện B12

Phần CRM/API áp dụng của67AC (trừ AC17/AC69 thuộc offline app) và6NT backend/CRM đều DAT: **73/73**. FullCore hiện tại bao gồm cả113Reporting/CostReminders; AC66 bốn điểm/kỳ cũ-mới, AC68 ngày hẹn giá và real-stock notifications đã qua trong cùng lượt sạch. AC65/67 và các race khác có thêm72concurrency thực. Quyền tiền/nguồn tài chính được mở rộng ở B13–B19, không trở thành điều kiện ngược của G-KHO.

- B12.01/K1/K2: full suites, currentACL, validation/rollback/replay, raw constraints và lệnh đối soát đạt.
- B12.02/V1: WEB01–08, hai browser operators, lost-response/stale/currentACL, viewport và biên bản có nhận diện được lưu.
- B12.03: clean core schema trên9.6/native, dữ liệu nâng cấp và DDL fault recovery củaB10/B11 giữ bằng chứng gốc; các down/up/refusal có dữ liệu và ca AC13 bán/điều chuyển thật đã chạy lại trong bộ hiện tại. [B11](B11-costs-reports-20261202.md), [B10](B10-compensation-20261202.md), [nativeFK](MYSQL96-native-fk-20261203.md).
- B12.04: case21/20kg, đếm thiếu/thừa/trả0.4+0.6, SITE+TRANSIT và snapshot không sửa lại được kiểm bằng totals độc lập và reconcile trong các flow, không cộng cache vào ledger lần nữa.
- B12.05/.06/.07/D1: timings/golden, DB+ảnh/crypto/ACL/worker recovery, OpenAPI/fixtures/bằng chứng và acceptance/checklist đã cập nhật.

## Lịch sử và giới hạn của mốc

Giữ nguyên99/100Inventory/Purchasing trước sửa FK thật; sau user cho phép restartnativeON, raw/ORM sai pointer bị1452 và full881 hiện tại đã đạt. Giữ các timeout/browser lỗi/verifier lỗi và bundle cũ, không đổi chúng thành PASS. Lượt Core trước thay fixture đã được SUPERSEDED_STOPPED với114case có PASS nhưng không kết quả full; chỉ lấy881 hiện tại làm bằng chứng full.

Không fresh/seed data dev; MySQL3306/server8000 được giữ, browser8001/9515 đã dọn. Source archive f5a giữ nguyên; fullfingerprint đã đổi khi công bố docs/tests, CLI vẫn yêu cầu đúng matching source, không nới guard. RPO/RTO production chưa định lượng, CI remote chưa chạy, chưa có chữ ký vận hành bằng hàng thật/thiết bị/push native. Những phần đó không được tự suy thành DAT từ technical gate local này.

Điểm tiếp tục là **B13/M08** theo [contract đang thiết kế](../b13-payments-foundation-contract.md). Chưa bật giao dịch tiền thực tế; chỉ activation ởB19 sau khi các luồng tiền đạt. G-CRM/G-APP vẫn CHUA_DAT.
