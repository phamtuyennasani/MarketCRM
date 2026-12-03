# B19 — backup và restore core/full, 2026-12-03

**DAT_LOCAL cho hai profile trên release backend cuối đã đối chiếu.** Backup → import vào DB đích mới → application/recovery → verify bằng tiến trình mới đều exit0. Đây là evidence chạy thực của [B19](../b19-crm-acceptance-contract.md) và [CLI](../backup-restore-cli.md); không thay gate production hoặc broad regression do root tổng hợp.

## Release và quyền sở hữu

- Release private `.runtime/b19-backup-release-current` được copy từ main, kiểm byte trước/sau giống nhau; source inventory có **2,110 file**. Ba `.env.*.example` được copy thêm chỉ để đối chiếu checkpoint, vẫn bị loại khỏi source bundle theo guard hiện hành.
- Toàn bộ **1,634 entry** của [backup backend checkpoint bất biến](B19-source-backup-checkpoint-20261203.sha256) đều bằng byte trong release. SHA-256 file checkpoint: `7d3fb91bb1875f1a8ed8aa8400f2d4d14b4982c7e683be9f79f23f1fb25b10a5`. Đây là backend có Auth lease và Transfer CASH fixes cuối, không phải snapshot backup cũ.
- Source fingerprint do chính CLI tính cho **cả core và full**: `d343bc00f68a710af3d9ca41bc652d93a7a804f45e26ebd82e4d135ed425b54b`. Check này vẫn bắt buộc trước import; không dùng HEAD thay nội dung dirty/untracked hoặc bỏ guard source-version.
- Snapshot docs/scripts được chốt cùng release. Evidence này và các cập nhật docs sau thời điểm copy không được tuyên bố đã nằm trong source.zip. Đợt copy đầu bị loại vì docs/script đổi giữa hai lần hash; không dùng release bị loại.
- Sau capture, một tập browser tests và `tests/DuskTestCase.php` có delta test-only theo [source lineage](assets/B19-regression-source-lineage.json); chúng không nằm trong source.zip này. Không có delta product/backup hoặc support Backup sau capture. Lineage ghi các thay đổi kiểm thử và final gate riêng, không gán chúng vào fingerprint backup.
- PHP8.4.27; client/server MySQL9.6.0, port13316; native FK GLOBAL `ON`, session `FOREIGN_KEY_CHECKS=1`. Hai nguồn fixture và **hai đích mới** dùng restricted account chỉ có quyền schema của mình; guard kiểm server/schema/account/grants thực. Không dùng DB dev hoặc bốn DB kiểm thử chung.
- Nguồn tái sử dụng dữ liệu fixture hợp lệ từ business commands thật; không reset hoặc chèn giả trạng thái tài chính. Artifact/config/key/dump ở `.runtime` private, không đưa SQL, key, credential, token hoặc dữ liệu CRM thật vào Git.

Core bundle: `7c08e6c5-d641-461c-84c3-e7228df893ca`. Full bundle: `f4156081-063e-447e-ab5e-308c81843c11`.

## Kết quả CLI cuối

Thời gian dưới đây là millisecond local trong lúc broad test khác cùng chạy; không phải RTO/SLA production. `rows` ở backup/restore là trước recovery; verify đọc baseline sau recovery.

| Profile / phase | Status / exit | ms | Bảng | Dòng |
|---|---|---:|---:|---:|
| core / backup | PASS / 0 | 5,956 | 88 | 570 |
| core / restore | PASS / 0 | 28,634 | 88 | 570 |
| core / verify | PASS / 0 | 3,867 | 88 | 620 |
| full / backup | PASS / 0 | 6,170 | 118 | 860 |
| full / restore | PASS / 0 | 74,416 | 118 | 860 |
| full / verify | PASS / 0 | 11,569 | 118 | 949 |

Core có **22 migrations / 238 native FK / 137 enforced CHECK**. Full có **28 migrations / 446 native FK / 206 enforced CHECK**, gồm M12 financial export kinds. Cả hai: **orphan 0, CHECK violation 0**, view/trigger/routine/event đều 0. Mỗi bundle có 7 attachment files, tổng 721 byte, đủ 6 purpose; mọi size/hash được kiểm trước và sau copy.

CLI `verify` cuối chỉ đối chiếu canonical/proof/file/key và đọc nghiệp vụ; không import, migrate, reset hoặc chạy lại recovery. MutationGuard cuối: core88 bảng và full118 bảng, **INSERT 0 / UPDATE 0 / DELETE 0**. Marker VERIFIED liên kết đúng backup/schema/server/account và checksum application/recovery/post-recovery proof.

## Fixture full và kiểm chứng nghiệp vụ

Dữ liệu tài chính được dựng qua public commands: prepare cutover → count/close kho legacy → freeze → opening receivable dương/0 → activate → public `shifts.open`. Không dựng ACTIVE metadata hoặc cash opening thành công bằng SQL. Ngoài chứng từ tài chính, fixture kho/ảnh/identity B12 vẫn giữ descriptor và các kiểm tra cũ.

- WHOLESALE 400.000đ, thu250.000đ, ghi nợ150.000đ; thu nợ nhầm khách300.000đ rồi duyệt chuyển sang khách thực có nợ100.000đ, phát sinh nghĩa vụ hoàn200.000đ.
- Intent 100.000đ được xác nhận actual60.000đ, phần40.000đ chưa giao được xác nhận rõ. Nghĩa vụ còn140.000đ; intent mới pending40.000đ vẫn tồn tại sau restore.
- RETURN 2,500kg có R 100.000đ, F 62.500đ, C 37.500đ; nghĩa vụ RETURN 62.500đ chưa chi. Tài khoản gốc có số dư literal 1.112.500đ; khách đúng và tài khoản opening 0 có số dư 0. Khách UNKNOWN vẫn không có READY account/receivable entry; UNKNOWN không bị đổi thành0.
- Remittance 100.000đ nhận thực80.000đ; paired cash/stock count đóng ca thật với counted410.000đ. Handover NEXT_SHIFT 300.000đ và MANAGER 110.000đ được SENT thật; NEXT_SHIFT nhận200.000đ rồi50.000đ, làm opening/funding ca sau. MANAGER nhận100.000đ và document responsibility10.000đ, không sinh nguồn tiền để mở ca.
- Ca sau có posted 250.000đ, pending refund 40.000đ + remittance 50.000đ: reserved 90.000đ / available 160.000đ. Ca trước CLOSED, ca sau OPEN. Pending correction, obligations, claims, cash/source-use và counter/version snapshot được đối chiếu nguyên trạng.

Application proof full đạt năm reconcile: inventory, receivables, cash, settlement corrections, refunds; tám nhóm source/projection, hai cash sessions và hai refund obligations được đọc qua typed proof/current progression. Số dư literal và version/sequence đã chốt trong descriptor được kiểm sau restore.

BR08 gửi lại **6 same-key HTTP POST thực** và kiểm lookup/result gốc: prepare cutover, public open của hai ca, sale, debt collection và partial payout confirm. Core stock replay cũ cũng đạt; không thêm stock event, tiền, nợ, claim hoặc source-use. Auth token/device last-used có 6 cập nhật được allowlist trong application phase; mọi bảng tài chính được so trước/sau và không có thay đổi.

BR09 xóa riêng cache CSV dẫn xuất: 1 core export + 2 financial exports ORIGINAL/EFFECTIVE đều tạo lại đúng authoritative CSV/hash; actor không có quyền bị từ chối trước khi cache được dựng. Export rows không thay đổi. BR04 thực hiện28 HTTP checks cho attachment/document đọc được và bị từ chối. BR07 giữ3 cost-as-of markers, current pointer và khác biệt missing/zero;2 frozen close rows giữ nguyên.

## Native restore và recovery

Raw mysqldump giữ nguyên byte. Adapter `mysql96-native-two-pass-exact-check-v1` sinh stream structure/data rồi native `ALTER ADD` FK, loại đúng bốn toggle FK/UNIQUE tiêu chuẩn khỏi stream thực thi. Không chạy `FOREIGN_KEY_CHECKS=0`. Sau FK ADD, tái tạo đúng CHECK gốc để giữ charset introducer/SHOW CREATE metadata; canonical toàn bảng/cột/dòng/index/constraint/objects phải bằng nguồn trước application. Tất cả native FK được ADD và CHECK được kiểm dữ liệu thực.

Hai profile đều chạy thật **2 worker + 2 scheduler processes / 4 real commands**, valuation3 requests /3 runs /39 rows, failed jobs 0 và duplicate effects 0. Push gateway disabled; external push calls 0. Nguồn là isolated fixture, `processes=[]`, admission đã đóng: đây không phải diễn tập service-manager/webserver production.

Core notification recovery giữ nguyên nhánh hai lượt B12:20 fixture events,1 terminal delivery, lượt đầu19events và lượt sau0, digest không đổi. Full có38 fixture events/3 terminal deliveries; lượt đầu37events,2 drain passes xử lý2 delivery vừa tạo, rồi thêm lượt độc lập0events/0deliveries và digest không đổi. Pending không bị xóa hay đánh dấu hoàn thành giả.

Trong đợt cũ, verifier full yêu cầu delivery mới hoàn tất ngay lượt dispatch nên báo lỗi khi `next_attempt_at` được ghi sau cutoff của lượt đó. Bản sửa **chỉ test support** `ApplicationVerifier.php`: full drain hữu hạn tối đa10 lượt, chỉ dừng ở0events/0deliveries + cùng digest, sau đó independent unchanged pass; strict stableNotifications và MutationGuard vẫn giữ. Core hai lượt giữ nguyên. SHA trước `8e689ac5a99bf0fc1452201c770342c5b3f688a5c77545132abbcfa8bb7fa464` → sau `a7f4cb6607370d811bd939c43d53079c5f091e12015ba723690fa29fe68485b3`; lint/Pint đạt.

Các đợt cũ được giữ nguyên: core 33f2ff0a… đạt; full c87ad1e6… giữ lỗi verifier ban đầu; full 1951dbeb… đạt trên release cũ cộng bản sửa. Full đợt trước có 952 dòng sau recovery; đợt cuối này 949. Chênh lệch đúng 1 notification event +1 inbox +1 delivery, không có chênh lệch số dòng bảng khác. Đây là số quan sát từng lượt recovery thực, không dùng tổng dòng hậu recovery cố định làm oracle; mỗi đợt có baseline canonical riêng và kiểm không thêm hiệu ứng trùng.

## Kiểm tra từ chối trên bundle cuối

Bốn negative controls đã chạy trước import full cuối; target còn0 bảng và canonical không đổi ở cả bốn lần. Nội dung bị đổi phục hồi nguyên byte trước lượt thành công.

| Control | Check từ chối / exit | Target mutation |
|---|---|---:|
| Checkout/source inventory khác bundle | BR02 /7 | 0 |
| Raw SQL bị thêm byte | BR13 /5 | 0 |
| APP_KEY đích khác exact key bundle | BR05 /5 | 0 |
| Native restore lease đang có owner khác | BR01 /2 | 0 |

BR05 dương giải mã encrypted FID và kiểm hash; negative decrypt bằng key sai phải bị từ chối. Hai key strings AES-256-CBC gồm current và previous được giữ đúng thứ tự, không sinh key thay thế. Bundle/key tách riêng.

## Canonical và checksum artifact private

Canonical hash dưới đây dùng `DatabaseSnapshot::hash` trên `tables/constraints/objects`; baseline phải bằng nguồn trước recovery, còn post-recovery là baseline cho verify độc lập.

| Profile | Baseline trước recovery | Baseline sau recovery |
|---|---|---|
| core | `a7602ad754893eaf4d82b2725f3e3a70123117ba37916b012588120043e4ac01` | `ed954c2cc739b56507aa8421da8caec3798c04c5776f9ff4d2d93147a36b85ca` |
| full | `959ee3ac54e72553965b8bae8703127c013dc9f2690697f49a21db26a199342f` | `ebb53dbbdcc49411df880d2a96cc2038b420fa3002973ed869e6bbc719c690f1` |

Raw SQL và stream dẫn xuất giữ private; chỉ size/hash xuất hiện tại đây.

| Artifact | Byte | SHA-256 |
|---|---:|---|
| core: raw mysqldump | 551,126 | `81dbbabca4e5b56651243075691e4b67849889df33f0ac80ec9196c97bf4950b` |
| core: structure + data | 510,169 | `3d7a59ac9056377f957816dbc29417c4f99ee5b7eef289acf4f7008ebb8dd68b` |
| core: native FK ADD | 49,996 | `b7b3ff6494896b2fe1584ac7bd07f0fa2e3e7225067ed00684a2acd2256daac1` |
| core: original CHECK clauses | 38,177 | `d94e4d4d125666afe3f9d64f0d5cac2b90dc8fc50c0f9eae93b87eacf68d98d2` |
| full: raw mysqldump | 1,072,807 | `33492d323e92c311a0df443114e0f08fd4ce948bb0dcdc1610625ff412eb8ef6` |
| full: structure + data | 990,260 | `d538af1e4fa8e1238b5ea52231242d2fb0a0a38ddf4cac12187d893d2101e774` |
| full: native FK ADD | 99,575 | `c91506d1a877a7381da255c4dc28b3b68c45f9f955642e8bda18eef93597fdbb` |
| full: original CHECK clauses | 99,194 | `1851b465344fa5fcf034ad6751fa90a8050b3553373b1273d7427984bdc5d641` |

Artifact nằm dưới `.runtime/b19-current-core` hoặc `.runtime/b19-current-full`; `manifest.json` trong bundle tương ứng, các proof/canonical trong work của lượt thành công, CLI JSON trong evidence.

| Artifact | Byte | SHA-256 |
|---|---:|---|
| core: `manifest.json` | 1,113,516 | `c7d6c759bdf200301b0ef61ac0d5e5c29f5dcaea36e636a9b2a7a5917878c2c9` |
| core: `native-restore-result.json` | 1,189 | `320c0dc78c69a621638daa1139f4a4eb4ac2f695394ea5c9eff824013ca5e396` |
| core: `application-proof.json` | 1,718 | `a4296ee3d575b2a394535235b17b024679c6b63fffbfca647692a6b9ee313227` |
| core: `recovery-proof.json` | 1,343 | `16395451f2ef2042eff6d94258cb478413628966698b43b44b63c58a3e2bcf19` |
| core: `post-recovery-canonical.json` | 1,108,839 | `e2910991d28100b949c9c21ff4a21473335ffd605b15fbceedc39c491688c5fa` |
| core: `restore-cli.json` | 2,026 | `d0473ea53ed95f4c6c8988b5f5e6016f36908c1356dcea89963cf768301174ea` |
| core: `verify-cli.json` | 1,680 | `19a83103d3c075261feab376fe8c7f7ef9532839943b270150fcd424a2c6e11e` |
| full: `manifest.json` | 2,336,496 | `83c98f69960f02581af18b224101b2e96bb91a9167e01efa874c4baf56ccb584` |
| full: `native-restore-result.json` | 1,191 | `ff9f4b893409e48d65023543eb9d270647611cbad6973917f4e4a6d26bb7a9c9` |
| full: `application-proof.json` | 2,101 | `e89c720afe2a73c4909e5ec121ef9071c1a284555655ea629a9cc9f975ce3669` |
| full: `recovery-proof.json` | 1,457 | `016cc4120a9c13411faa5c225d39b6301f6e71ea97f157417e3ee94ed9538712` |
| full: `post-recovery-canonical.json` | 2,331,691 | `a505c2b8db69dbf5edcad6037051505e13be95e8db1c9e0455f3f55246168e4d` |
| full: `restore-cli.json` | 2,326 | `69fed33119a0f2b0f0aa4344ad2260b9806a9acca61c3e8efd23f985bddda664` |
| full: `verify-cli.json` | 1,921 | `e21cb7de2a952e1207849de886be35c33012ba7d51e418aeb3b8f1542cd86c6b` |

Các metadata controls/capture private còn lại:

| Metadata | SHA-256 |
|---|---|
| `negative-gates.json` | `a63639af01e3fb4b1e4af43a79f1391bf48223458c679308c84d38a58bd83153` |
| `release-source-files.json` | `3e946fdc2f9e5c36f41f822487e530b1c69905550738b48e014a57c26eb04635` |

Final post-support-delta targets đã chạy cả hai profile, mỗi profile gồm **Backup + Shared 246 tests/566 assertions** và **Core Payments CutoverSurface 2 tests**; không cộng lặp 246 vào toàn bộ 248. Tất cả errors/failures/skipped đều 0.

| Profile | Tests | Assertions | JUnit giây | SHA-256 JUnit |
|---|---:|---:|---:|---|
| core | 248 | 585 | 9.704625 | `48c7c9d2771bf4f0fafaf5ab39668e9e571ec05209bd750c1cbc2acd08a6343e` |
| full | 248 | 584 | 20.238897 | `ca517e46bbf37a12742bb1c7bed4eddcaabfc4b5cb45db6126b6921c3a60cdf0` |

Artifacts: `backend/storage/logs/b14-b19-post-verifier-{core,full}-junit.xml`. Wrapper durations tương ứng 9.730s /20.274s khác thời gian nội bộ JUnit. Scoped backup PHPStan level 7 lỗi 0 và Pint PASS; support delta cũng lint/Pint đạt. Những kết quả scoped này không thay broad regression do root tổng hợp. [Backup checkpoint bất biến](B19-source-backup-checkpoint-20261203.sha256) và actual CLI cuối xác định đúng code đã kiểm; snapshot khác phải có fingerprint riêng.

Bằng chứng này đạt restore local và application correctness trong phạm vi fixture đã nêu. RPO/RTO, retention/offsite encryption/PITR, production service manager, lịch diễn tập vận hành và nghiệm thu thiết bị thật không được suy ra từ các thời gian local hoặc profile sandbox.
