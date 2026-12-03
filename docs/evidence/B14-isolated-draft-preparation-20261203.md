# B14 — chuẩn bị mã nháp biệt lập

Checkpoint 03/12/2026: **STAGING_ONLY / CHUA_GHEP_CODE / CHUA_MIGRATE / CHUA_NGHIEM_THU_B14**. [B13 đã hoàn tất local](B13-payments-foundation-20261203.md), gồm core954/12442 vàfull954/12453. Bản nháp chuẩn bị trong `.runtime/b14-draft` được lưu tách riêng tại [drafts/b14](../../drafts/b14/), chưa áp dụng vào `backend/`; không đánh dấu checkbox B14 hoặc thay đổi cổng G-CRM. [Hợp đồng B14](../b14-payments-checkout-contract.md) là căn cứ tiếp tục sau checkpoint sao lưu/commit.

## Source và cách ly

Giai đoạn chuẩn bị dùng working diff trên `1baba35`, giữ nguyên công việc có sẵn. Tree staging cuối có **76file:75backend và1OpenAPI**, gồm34 bản sửa so với source hiện có và42file mới chưa áp dụng. Bản nháp có M09/ba model, typed source và writer quỹ/nợ, stage/finalize settlement, calculator, context trước khóa kho, token, shared PreviewSale/PostSale, adapter core/full, lookup, thu nợ độc lập, API/query/CRM và các test nháp. Archive nằm ngoài backend autoload; không gọi đây là chức năng CRM đã chạy. Mọi original SHA phải kiểm lại khi ghép sau checkpoint.

**Checkpoint lịch sử43file, trước các bổ sung sau đó:** bốn manifest ghi original SHA hoặc NULL với file mới. Combined manifest `.runtime/b14-draft/combined-manifest.json`, SHA256 `e5d68146b597b2044cc66892677a832ad248c821e5da1e0df89b99f0b4d6c8de`, đối chiếu21 file nguồn thật giữ nguyên SHA và22 file mới chưa được tạo trong backend ở thời điểm đó. Manifest nguồn root23file SHA `2dd54e18f4528228812d549902fea9a7290bfc78238faea9b0ae3e579d60946f`; schema10file SHA `fd09740bb05c1062d560762160a429a84b8aa4c8596568b44f105454a0975438`; cash/receivables9file SHA `91cba12cac7dd6567d82f27fdbfc733e9d65b4a269433277d89c13ffc7d661e0`. Token test có manifest riêng; các hash này giữ làm lịch sử, không đại diện toàn bộ76file hiện tại.

Các file PHP thuộc checkpoint manifest đã lint; root22PHP được định dạng bằng Pint chỉ trong staging. Phần bổ sung sau đó gồm API/query, test API/query/UI và OpenAPI0.14.0 draft; OpenAPI formal3.1, parser và88schema vectors đạt, chưa đối chiếu route ứng dụng sau ghép. Chưa chạy PHPStan toàn ứng dụng với bản nháp, migration hoặc kiểm thử feature/concurrency/browser B14. Không suy mọi file mới đã có cùng mức kiểm chứng với checkpoint43file hoặc hai lượt unit dưới đây; source CRM vẫn ở B13.

## Unit đã chạy thật, không bootstrap Laravel hoặc database

PHP8.4.27/PHPUnit12.5.45; bootstrap chỉ prepend PSR-4 của draft vào Composer. Dùng `--no-configuration`, không load `.env`, không boot Laravel, không dùng extension/migration của bộ test ứng dụng. Artifact/cache/JUnit đặt tại C-private riêng. Mỗi lượt có discovery không rỗng, đối chiếu đủ unique IDs với JUnit, exit0 và không error/failure/skip.

| Lượt cuối | Kết quả | JUnit SHA256 |
|---|---|---|
| `math-context-32837864fa` | **50ca/416assertions PASS** | `aa6c4fe1db1a19e995e2e835915e5be6a579c0dc8a4b5f7550848ea6fcb90172` |
| `sale-token-9bdcb46382` sau Pint | **71ca/226assertions PASS** | `1e230a0bca315bb06891c80d30008727c5996845ddc800f11f1f7c60f1ddea54` |

Lệnh local từ gốc repo:

```powershell
rtk proxy .runtime/php84/php.exe .runtime/run-b14-draft-unit.php all
rtk proxy .runtime/php84/php.exe .runtime/run-b14-token-unit.php
```

Hai lượt độc lập, không gọi là full suite CRM đã đạt. Artifact gốc tại `C:/Users/Admin/AppData/Local/Temp/marketcrm-b14-draft-unit-math-context-32837864fa` và `C:/Users/Admin/AppData/Local/Temp/marketcrm-b14-draft-unit-sale-token-9bdcb46382`. Giữ các lượt trước riêng, gồm lần unit41đã chạy nhưng bước xuất summary vướng private ACL trên ổ W; runner sau đó xuất metadata công khai bằng file writer phù hợp và có terminal exit0 riêng.

50ca bao phủ 26 literal vectors đã chốt (oracle SHA `123550e4b3dbbc5e6d08f5cc5e7a46e311e64e31ea97e8ccc1ac37f09cbc144b`), input/precision, total từ hai lô, giới hạn UINT32/UINT64, zero delta không bump counter và DTO không lộ tổng quỹ. Không suy atomic rollback DB từ calculator không có database.

71ca pin legacy payload bảy key/token tám claim và schema tiền mười claim, context stale trước tính lại, actor/site/shift/cart/stock/settlement, MAC, shape/type và TTL. SaleData trong các unit này dùng private constructor qua Reflection với fixture chuẩn; chưa chứng minh validation `SaleData::from`, PostSale hoặc replay nâng cấp qua database.

## Môi trường chuẩn bị và việc còn lại

Checkpoint provision đã giữ database nâng cấp M08 có dữ liệu `marketcrm_b14_full_20261203_7da7f6d838` ở99bảng/23migration và runner database mới `marketcrm_b14_full_20261203_d2207af2a9` ở**0bảng**, restricted user/private FS/APP_KEY riêng; native FK/FK1, exact grants và18protected-schema denials đạt. Chưa migrate M09 hoặc chạy PHPUnit ứng dụng. Đây là trạng thái đã kiểm tại thời điểm provision; khi tiếp tục phải chạy lại guard/ownership/preflight, không dựa đường dẫn hoặc biến gate để tự chứng nhận môi trường hay B13.

Hai terminal954B13 đã đủ scope/0skip và checklist B13 đã đóng; **B14 vẫn0/11**. Khi tiếp tục sau checkpoint sao lưu/commit, review archive và đối chiếu lại original SHA trước ghép draft. Sau đó kiểm M09 sạch/nâng cấp/down/recovery, shared PostSale và thu nợ độc lập qua Laravel/API/Livewire, typed proof/ACL/reconcile, fault rollback, hai process và browser. Các kiểm tra nháp hiện tại không thay các kiểm tra này. Cờ tiền thực tế tiếp tục tắt đến B19; Flutter chưa bắt đầu.
