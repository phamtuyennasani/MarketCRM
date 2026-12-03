# B16 — phục hồi M10 từ baseline B15 có lịch sử tài chính

Ngày 03/12/2026. **Baseline → dump → partial DDL → DROP/import restore → forward → independent read-only verify đều PASS.** MySQL 9.6.0, native InnoDB FK, sandbox riêng của slot `commands`, port 13316. Không truy cập DB dev, `.env`, schema của agent khác hoặc thay đổi global server.

Bằng chứng này xác nhận **khả năng phục hồi migration M10**, không thay thế source gate B16, kiểm thử workflow hoàn tiền/chi tiền hoặc nghiệm thu production. Trong diễn tập không tạo RETURN resolution, payout intent hay payout; khoản phải hoàn B15 là nguồn có thật để kiểm tra backfill typed FK. Không đánh dấu checklist từ tài liệu này.

## Nguồn baseline và bước chuẩn bị

Kiểm tra ban đầu thấy sandbox đang có 25 migration, 109 bảng, 26 dòng và **chưa có lịch sử bán/thu/sửa B15**. Đã chụp canonical và tạo dump owner-only của trạng thái này trước mọi mutation; không gọi đây là baseline tài chính có dữ liệu.

- Canonical ban đầu: `fcc15b062f52ccdfb4a707db47860bf687c1f443fdadda0bd13336e2065a6488`.
- Dump ban đầu: 320.884 byte, SHA-256 `f03603e69b8066dc4bc6e4f5f0fb4e431be84bd35ac8174b4baf8d59c51e83c4`.
- Artifact ban đầu giữ riêng tại `.runtime/b16-ddl-recovery-20261203`; không dùng lại dump đó cho phép restore tài chính dưới đây.

Sau khi giữ baseline ban đầu, fixture xác minh canonical còn khớp rồi chỉ chạy forward M10. Các chứng từ tài chính được tạo bằng action/CommandRunner thật, có preview token khi yêu cầu:

1. Tồn đầu 38 kg; ca STOCK_ONLY bán sỉ 12 kg/180.000đ, kiểm kê/phê duyệt/chốt ca có snapshot thật.
2. `PostOpeningReceivable` ghi nợ đầu 1.000.000đ; hai nguồn quỹ 100.000đ và 25.000đ được xác nhận, mở phiên quỹ rồi funding bằng lệnh thật.
3. Checkout trả một phần: đơn 400.000đ, nhận 250.000đ, snapshot paid 250.000đ/credit 150.000đ. Một đơn bán sỉ khác 160.000đ được trả đủ; có receipt và settlement riêng.
4. Thu nợ chung 300.000đ, sau đó duyệt sửa số thực nhận của phiếu đó còn 200.000đ. Quyết định này phục hồi nợ 100.000đ, không tạo nghĩa vụ hoàn.
5. Checkout bán lẻ 40.000đ trả đủ; duyệt sửa số thực nhận thành 140.000đ với người nhận tham chiếu đã xác minh. Quyết định này tạo đúng nghĩa vụ CORRECTION 100.000đ, paid 0, reserved 0, remaining 100.000đ, version 1.

Bước chuẩn bị đầu đã dừng tại một assertion sai vì giả định bước 4 sẽ tạo nghĩa vụ hoàn. Lịch sử hợp lệ đã commit được giữ nguyên; fixture nối tiếp thêm bước 5 bằng lệnh thật, không sửa lại chứng từ/claim/ledger hoặc xóa lịch sử để làm assertion đạt. Archive chuẩn bị chưa thành công `.runtime/b16-m10-recovery-20261203` vẫn giữ riêng. Fixture nối tiếp **1 test / 40 assertions PASS**, gồm đối soát và guarded down.

Sau khi kiểm chứng các nguồn và 5 bộ đối soát trên M10, ba bảng mới đều rỗng, không có nguồn RETURN hay progression; gọi **down M10 đúng guard hiện có**, giữ nghĩa vụ CORRECTION B15 ở trạng thái ban đầu. Sau down có đúng checkpoint B15/25 migration và các constraint B15; đây là baseline mới được dump cho diễn tập. Không dùng `migrate:fresh`, không fake tài chính bằng schema fixtures. Catalog/quyền và metadata cutover ACTIVE dùng test helper hiện có; metadata B19 này không là bằng chứng kích hoạt production.

Baseline tài chính có **109 bảng / 363 dòng / 25 migration**: sales 4, payment_receipts 4, sale_settlement_snapshots 3, receivable_entries 4, cash_events 6, settlement_corrections 2, settlement_correction_postings 2, refund_obligations 1. Nợ hiện tại 950.000đ, quỹ 875.000đ. Quét 356 FK/175 CHECK: orphan 0, violation 0.

## Guard và thực thi

- Private root cuối `.runtime/b16-m10-recovery-final-20261203` mode 0700; SQL/JSON/log/helper/fixture mode 0600, nằm trong Git ignore. Kiểm cuối: 0 path mở quyền group/others, 0 client `.cnf` tạm còn lại. Repository chỉ nhận metadata/checksum này.
- Account hạn chế đúng một schema: global USAGE và grant schema riêng, không GRANT OPTION/quyền quản trị/grant schema khác. `TestDatabaseGuard`, physical `TestSandboxLease`, port/server UUID/account/FK identity và state/owner/hash được kiểm tra; xác minh lease trước từng DROP.
- Owner manifest khóa byte 26 migration và 2 helper/fixture của lần cuối, tổng 28 file. So sánh 25 migration đã áp dụng với baseline trước B16: **0 mismatch**. Không sửa M08/M09/B15 để diễn tập.
- Phase giữ FK1. Chỉ connection DROP tạm session FK0 và trả FK1 trong `finally`; import dùng cặp FK tắt/bật chuẩn của mysqldump. Không nới native schema guard hoặc thay global FK.
- Cache/storage riêng, không worker/scheduler. Verify chạy tiến trình mới với `mysql` và `mysql_report` session transaction READ ONLY; listener từ chối DML/DDL.

Đã chờ exit0 từng lệnh:

```text
scripts/php.sh .runtime/b16-m10-recovery-final.php baseline
scripts/php.sh .runtime/b16-m10-recovery-final.php dump
scripts/php.sh .runtime/b16-m10-recovery-final.php fault
scripts/php.sh .runtime/b16-m10-recovery-final.php restore
scripts/php.sh .runtime/b16-m10-recovery-final.php forward
scripts/php.sh .runtime/b16-m10-recovery-final.php verify
```

| Phase | Bảng / dòng / migration | Kết quả | elapsed_ms |
|---|---|---|---:|
| baseline | 109 / 363 / 25 | Lịch sử lệnh thật, guarded empty-M10 down; 356 FK/175 CHECK đạt | 788.093 |
| dump | 109 / 363 / 25 | Dump mới 462.805 byte; SqlScopeGuard 832 statement đạt; nguồn không đổi | 1182.295 |
| fault | 110 / 363 / 25 | Fault sau CREATE M10 đầu tiên đã commit; chưa ghi migration M10 | 469.605 |
| restore | 109 / 363 / 25 | DROP thực + mysql import chính dump đã chốt; canonical bằng baseline | 2598.991 |
| forward | 112 / 364 / 26 | Chạy M10 một lần; toàn bộ cột/dòng cũ giữ nguyên; backfill typed CORRECTION đúng | 3086.957 |
| verify | 112 / 364 / 26 | 7 nguồn thanh toán, 4 receipt chain, 5 reconcile và toàn bộ FK/CHECK đạt; mutation 0 | 1751.008 |

Thời gian phase đo sau bootstrap/guard/lease, không gồm child PHPUnit chuẩn bị fixture; không là wall-clock toàn CLI hay cam kết RTO/RPO.

Fault `B16_M10_RECOVERY_INJECTED_AFTER_FIRST_CREATE` ném sau CREATE `return_financial_resolutions`, trước các bảng intent/payout và trước migration record M10. Tất cả cột/dòng lịch sử cũ và 25 migration row vẫn khớp baseline.

Restore kiểm byte/SHA/ACL/SQL scope của dump và đúng partial inventory trước DROP; không có FK chéo schema. Sau DROP target phải rỗng, rồi MySQL client import **chính file dump đã lưu**. Canonical sau import bằng baseline cả rows, DDL/columns, constraints/indexes, migrations, attachments/crypto và object inventory. Không dùng migration dựng lại bảng thay cho restore.

Forward không tổng hợp quyết định tài chính hoặc progression: ba bảng M10 mới rỗng. CORRECTION obligation được backfill `settlement_correction_id=source_id`, `return_financial_resolution_id=NULL`; amount/beneficiary/claim và mọi cột cũ không đổi. Chỉ thêm migration row M10.

## Kiểm chứng độc lập chỉ đọc

- `PaymentSourceProof` kiểm 4 POSTED receipt + 3 settlement snapshot thật.
- `ReceiptCreationState` và `EffectiveReceiptState` kiểm 4 receipt chain, gồm hai quyết định B15 và nghĩa vụ CORRECTION.
- `crm:reconcile-inventory`, `crm:reconcile-receivables`, `crm:reconcile-cash`, `crm:reconcile-settlement-corrections`, `crm:reconcile-refunds` đều exit0, có log private riêng.
- Sau forward, `DatabaseSnapshot::integrity` quét toàn bộ **386 native FK / 185 enforced CHECK**, orphan 0, violation 0. CHECK lấy từ exact named SHOW CREATE theo parser hiện có.
- Canonical forward/verify giống nhau và listener ghi **0 mutation**. State cuối VERIFIED; đây là dữ liệu B15 có nghĩa vụ dương và lịch sử stock/cash/receivable dương, không chỉ kiểm tra các bảng rỗng.

Canonical digest baseline/restored: `b505148c0be1e6a2839f2a277d17790df78a35a618439f0b0310e0f4ded2c38c`.
Canonical digest forward/verify: `b65ab840898712da9dc76b86a45c6f6ded6962127cd28b5bef1a46f700ae13cb`.

## Checksum

SHA dưới đây là hash byte của file, khác compact canonical digest. Mọi artifact ở private root cuối trừ helper/fixture ghi rõ; không đưa SQL hoặc private log vào Git.

| Artifact | Byte | SHA-256 |
|---|---:|---|
| `evidence/baseline-canonical.json` | 1.814.773 | `f4bd65a46de85b936458ea4fcf29da50edb5cb1b1eaeabb2b875ac3d30a870d4` |
| `sql/b15-before-m10.sql` | 462.805 | `418d4c2cc8585f12eab72d903ebccc673337cbe5f7face44c21192691821d124` |
| `evidence/partial-canonical.json` | 1.816.108 | `59c9466c6c5b16af16ad65b91e378a9990853a85f9e664cf23e4e9d8dd5bc949` |
| `evidence/restored-canonical.json` | 1.814.773 | `f4bd65a46de85b936458ea4fcf29da50edb5cb1b1eaeabb2b875ac3d30a870d4` |
| `evidence/forward-canonical.json` | 2.054.563 | `9fc08de7bcb45b2dd136087d4cd2387b953efea0a14be7ba4cc2ab73244a90a4` |
| `evidence/verify-canonical.json` | 2.054.563 | `9fc08de7bcb45b2dd136087d4cd2387b953efea0a14be7ba4cc2ab73244a90a4` |
| `evidence/fixture-junit.xml` | 598 | `136fd7996ccc4a41bf2486a9b03aed7c5845c841f5b299fb4ffcc890724e8f53` |
| `state.json` | 293 | `71c0a5e969fa27a7006661b7972dac97d2d3c92641b4bf9fa9766a40d5d96df3` |

Migration M10 `backend/database/migrations/payments/2026_12_03_030000_create_return_refund_tables.php` SHA `cd4e174898af7573ffa58ff79f40d1ae75b643ebf1f1e37babf58acf63a59e95`.
Protected M08 SHA `e2adef1abaab1e9c2ec460e03cf2d8f0cb5d86f2c4402521e93d1694327c5a86`; M09 SHA `bed4a61b728905e16e274d0940f8e3bfb68d04dad40e2438309f329dce881f6a`; B15 SHA `39a56a972f4628da9094ddbb9365694b923a1ddc0c6343aea7a7f78f2ca7f854` đều giữ nguyên.

Private helper `.runtime/b16-m10-recovery-final.php` SHA `1943eeea0f9c70328cbb7233d4ca96ac2c3d7ecba733c930f50887c23ee9a938`; fixture `.runtime/B16RecoveryContinuationTest.php` SHA `996d3c6fe32060bcf0f676cd27a404e4e4d88df906730714f017d793e08712ad`.

| Phase result | SHA-256 |
|---|---|
| baseline | `47f3d184984d68a3fb076aafa739adb8bd22f09c36757b5ab89bb3fe7895c424` |
| dump | `e3de4e8c7c5b515dd02c44e59255b0ac742a50b2459a071b2e0b8bf1bd5a1230` |
| fault | `0f6452405fbb4d473594f745d9c2e1d8e88ce2374a0bd578e942886556992488` |
| restore | `7201518683aaa849bc82ee6028bf21b34696c74d2e28f6d8b81e520615719742` |
| forward | `88931589d880b18a19923cddf6f1a5c6d82d91d686afd59dea876e215a5f7ccf` |
| verify | `4c071b47c5e3c091d25f8c117e291433773dc226105c2f21dc48c77c4c2a8582` |

Sandbox `commands` đang được giữ ở trạng thái VERIFIED để bàn giao. Chỉ tái sử dụng sau khi điều phối; private dump/canonical/evidence vẫn giữ nguyên nếu DB được dùng lại. Lần diễn tập khác phải có owner/private root/baseline mới. Đây không phải bản backup dữ liệu thật để đưa vào Git hay quy trình khôi phục production.
