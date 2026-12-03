# B12 — bằng chứng backup và khôi phục local

Ngày 03/12/2026, workspace `W:/PhuocCho`. **Chuỗi backup → restore-check → verify đã PASS trên fixture biệt lập.** Tài liệu ghi bằng chứng phần backup/restore; không tự đóng checkbox B12, K1/K2, G-KHO hoặc G-CRM. Nghiệm thu toàn bộ CRM/API, browser, concurrency và hiệu năng có hồ sơ riêng do owner checklist tổng hợp.

## Kết quả cuối và thời gian

Backup ID của chuỗi cuối: **`f5a0328c-99fa-4a66-80fe-f46148c31742`**. Ba phase chạy tuần tự, mỗi phase đợi terminal và dùng đúng UUID đã nhận; cả ba `status=PASS`, `exit_code=0`. Thời điểm trong bảng là **UTC ngày 02/12/2026**, tương ứng rạng sáng 03/12 ở UTC+7.

| Phase | Bắt đầu UTC | Kết thúc UTC | Thời lượng CLI | Kết quả |
|---|---|---|---:|---|
| backup | 19:04:11.490557 | 19:04:52.635392 | 41 146 ms | 88 bảng, 548 dòng, 22 migration, 7 ảnh/721 byte; bundle READY |
| restore-check | 19:06:50.110189 | 19:08:21.647587 | 91 538 ms | Canonical DB/ảnh/khóa khớp trước recovery; ứng dụng và recovery PASS |
| verify | 19:10:13.546483 | 19:10:55.545579 | 42 002 ms | 88 bảng/598 dòng sau recovery; BR01–13 PASS; không ghi dữ liệu |

Quiesce/lock window do backup đo: **33 864 ms**. Tổng thời gian thực thi ba CLI là 174 686 ms; khoảng từ timestamp bắt đầu backup đến hoàn tất verify là khoảng 404 055 ms, gồm thời gian operator kiểm kết quả giữa các phase. Đây là phép đo local trên fixture nhỏ, không phải RPO/RTO hoặc thời gian gián đoạn production được cam kết.

Đích có marker `VERIFIED`, đúng backup ID, tham chiếu run restore đã kiểm chứng. Không còn tiến trình backup/verifier sau terminal. Đã bàn giao đích cho owner đo hiệu năng sau verify; phép đo tiếp theo không được gộp vào canonical của lần verify này.

## Môi trường, cô lập và dữ liệu thử

- PHP 8.4.27 portable; Laravel 13.45; MySQL client/server **9.6.0 FlyEnv**, `127.0.0.1:3306`; InnoDB, `innodb_native_foreign_keys=ON`, `FOREIGN_KEY_CHECKS=1` ở các bước business/verification.
- Profile **core/STOCK_ONLY**. Nguồn `marketcrm_b12_source_test`, account riêng `marketcrm_b12_source@127.0.0.1`; đích `marketcrm_b12_restore_test`, account riêng `marketcrm_b12_restore@127.0.0.1`. Account chỉ có quyền schema mình sở hữu; 8 kiểm tra từ chối truy cập dev/test/browser/CC đã đạt khi provision.
- Private root nguồn/đích tách biệt, ngoài repository; env, cache Laravel, storage, logs và key bundle tách biệt. Đích dùng testing/loopback, database queue, private local disk, session/cache array và gateway push bị tắt. Không dùng DB dev/main-test/CC/browser để import hoặc recovery.
- Manifest ghi session capture raw PDO `REPEATABLE-READ`, `+00:00`, `sql_mode=NO_ENGINE_SUBSTITUTION`, charset `utf8mb4`, collation `utf8mb4_general_ci`. Đây là metadata kết nối backup, không phải SQL mode của kết nối ứng dụng. Ứng dụng/worker dùng cấu hình Laravel riêng; kiểm runtime/native nằm trong hồ sơ liên quan.
- Nguồn fixture có `admission_closed=true`, không có web/worker/scheduler đang chạy. Backup giữ read lock toàn bộ 88 bảng trong lúc chụp DB/ảnh, kiểm source artifact không đổi, rồi nhả lock và xác minh trạng thái nguồn trong finally. Đây là nguồn kiểu `NO_SERVICES`, chưa phải proof drain/restart service manager production.

Fixture được tạo qua action nghiệp vụ thật, không chỉ chèn balance kỳ vọng: 2 điểm bán, 3 tài khoản, 6 chứng từ có ảnh và một upload chưa bind. Có 7 file đủ 6 purpose: PRODUCT_IMAGE, GOODS_RECEIPT_IMAGE, WASTE_IMAGE, STOCK_COUNT_IMAGE, STOCK_CONDITION_IMAGE và SALE_RETURN_IMAGE. ID, token mã hóa, FID/hash, kỳ vọng chứng từ/ảnh chỉ nằm trong manifest private; tài liệu không chứa dữ liệu khách hàng hoặc secret.

Luồng hàng gồm tồn đầu nhiều lô, bán FIFO qua hai lô, đảo bán, trả hàng hỏng, HOLD/release/hao hụt, nhận nhà cung cấp 12,350 kg, chuyển 20/khai nhận 21, kiểm kê âm 1 kg và bù COUNT_CORRECTION sau ca đóng, chuyển nhận thiếu và trả nguồn từng đợt 0,4 + 0,6 kg, cùng hàng còn TRANSIT. Tổng hàng kỳ vọng độc lập **58,350 kg**. Có snapshot chốt ca và dòng điều chỉnh âm bất biến; giá pending/0/v1/v2, durable valuation requests, CSV chuẩn trong DB, FID mã hóa thật, notification/delivery và lease hết hạn.

Nguồn được xây với mốc nghiệp vụ lịch sử 26–30/11/2026. Verifier, queue worker và scheduler dùng **SystemClock thực**; không giả định child process thừa hưởng FrozenClock từ parent.

## Archive và fingerprint đã đóng băng

HEAD nền trong manifest: `1baba351f6dfd42a9b460ff1efab1156af714533`, working tree có thay đổi chưa commit. Đây là kết quả local, không phải remote CI hoặc release đã phát hành.

| Artifact/chỉ dấu | Byte | SHA-256 |
|---|---:|---|
| database.sql | 548 408 | `98002601cc3cd8cc1b48709f9e17abe0c74fc6c02c7f244f21e1bb4c78fe58a4` |
| source.zip | 6 971 867 | `996ddd1868f89dac70ddd36533f6f68ac594049e519c410c58103fdb7f9b0225` |
| manifest.json | 1 113 417 | `0b1b102f5243fdc3701b07a16597eb2dc378cb3dc1b3926a47b28d67b9aad051` |
| Source fingerprint | — | `2058cd90f816f61af7634e0dce463b765994cdb6f212d4983650305cfc5fb690` |
| Dirty diff của HEAD | — | `432d67634842e8f724e7138e9c3ca69ee60abcab2d7510fc022c1c9061b680bd` |
| composer.lock | — | `d82c45a6c84465ac7c8d0db8dd2a428429bad0ea1f93fe956196b8d4d2e501dc` |
| package-lock.json | — | `8dc9c8160b168ef8773c53b3d6e9904abd418b6920fec35c02e104fdf2b715bd` |
| post-recovery-canonical.json | 1 108 839 | `99ccb4d75888cf59e6bcae9fa2c360262741017cd09f9a4976a8ba384a191be1` |

Source zip chụp file tracked/untracked không bị ignore theo bộ lọc BackupBundle; không đóng gói env, runtime, SQL, key/cnf, vendor, node_modules, storage hoặc backups. Lockfiles/code snapshot được giữ để truy lại source đã kiểm. Canonical dùng `typed-base64-columns-sort-row-sha256-v1`; so tập bảng, schema, constraints/objects, tập dòng/count/hash và migration rows.

Source được freeze trong toàn bộ chuỗi cuối. Sau terminal, freeze được gỡ để cập nhật tài liệu/công việc tiếp theo; **checkout hiện tại sẽ có fingerprint khác archive**. Không chạy lại verify UUID cũ trên checkout mới rồi bỏ qua guard, không sửa manifest/READY cũ. Khi kiểm lại cần đúng frozen artifact/môi trường phù hợp hoặc backup UUID mới với preflight đầy đủ.

## Lệnh đã chạy và kết quả BR01–13

Các lệnh chạy từ gốc repository bằng argv, không truyền password/key trên command line. `PRIVATE_CONFIG` dưới đây là tham số đường dẫn file private ở phần artifact, không phải shell variable chứa credential.

```text
rtk proxy W:/PhuocCho/.runtime/php84/php.exe scripts/backup-restore-check.php preflight --config PRIVATE_CONFIG
rtk proxy W:/PhuocCho/.runtime/php84/php.exe scripts/backup-restore-check.php backup --config PRIVATE_CONFIG
rtk proxy W:/PhuocCho/.runtime/php84/php.exe scripts/backup-restore-check.php restore-check --config PRIVATE_CONFIG --backup-id f5a0328c-99fa-4a66-80fe-f46148c31742
rtk proxy W:/PhuocCho/.runtime/php84/php.exe scripts/backup-restore-check.php verify --config PRIVATE_CONFIG --backup-id f5a0328c-99fa-4a66-80fe-f46148c31742
```

Preflight nguồn READY đã PASS 3 837 ms trước diễn tập; identity/native/paths/ACL được guard lại trong chuỗi cuối. Dump 708 statements được scope scanner chấp nhận, không CREATE DATABASE/USE chéo schema. Options trong manifest: `--single-transaction`, routines/events/triggers, hex-blob, `--set-gtid-purged=OFF`, `--no-tablespaces`, `--skip-add-locks`. Client credentials dùng file private tạm, xóa sau sử dụng.

| Check | Bằng chứng thực chạy của chuỗi cuối |
|---|---|
| BR01 — identity/guard | Nguồn/đích/account/path riêng, đích rỗng trước import; native ON, session FK1; marker gắn đúng backup/run. Không fallback sang dev hoặc sandbox khác. |
| BR02 — canonical | Restore khớp 88 bảng/548 dòng/22 migration và DDL/constraints/objects trước recovery. Kiểm **238 FK, 137 CHECK, 0 orphan, 0 violation**; giữ canonical sau recovery làm mốc verify. |
| BR03 — file private | 7 ảnh/721 byte, đủ 6 purpose và upload chưa bind; so byte/size/SHA, không public storage link. |
| BR04 — quyền/chứng từ/ảnh | Application: 7 lần đọc ảnh được phép, 7 bị từ chối, 6 đọc chứng từ và 6 bị từ chối; tổng28 HTTP requests. Kiểm body thật gồm StreamedResponse, không chỉ status/file exists. |
| BR05 — khóa/FID | Giữ cipher AES-256-CBC và 2 key current/previous đúng chuỗi/thứ tự; FID phục hồi khớp hash kỳ vọng. Key sai phải ném lỗi; không in plaintext, không key:generate. |
| BR06 — kho/bản chốt | Đối soát0 lệch; 9 bucket kỳ vọng và11 balance rows thực tế gồm bucket0; tổng58,350 kg. Hai hàng frozen (snapshot chốt và điều chỉnh nguồn) giữ digest. Ledger gốc/trả nguồn/bù sai số không bị sửa hoặc cộng trùng. |
| BR07 — giá/báo cáo | 3 mốc cost_as_of đúng; pending khác0, v1/v2 đúng; current pointer khớp; frozen giữ nguyên. Valuation kiểm tiếp ở BR11. |
| BR08 — replay | Replay một lệnh bán đã commit khi ca gốc CLOSED, cùng operation/key/payload và quyền hiện tại; trả chứng từ/kết quả cũ, **0 stock event mới**. |
| BR09 — CSV | 1 artifact chuẩn trong DB; bỏ cache ở đích rồi tải tái tạo đúng checksum,1 lần bị từ chối khi không có quyền; **0 thay đổi report_exports**. |
| BR10 — notification | Xử lý19 event còn lại lần đầu, lần hai0; tổng20 event completed,1 delivery; không nhân đôi; kiểm current ACL/recipient/TTL; external push calls=0. |
| BR11 — valuation | 3 requests completed,3 run và **39 valuation rows** được kiểm exact movement set/qty×unit_cost/amount/current pointer; failed_jobs=0. Hai worker process thật; lặp không thêm run/effect. |
| BR12 — worker/scheduler | 2 worker/2 scheduler process thật,4 native commands, đúng private target env/runtime/cwd; lặp không thêm hiệu ứng, external push calls=0. Kiểm registration và dữ liệu sau chạy, không chỉ exit0. |
| BR13 — bundle/IO | Schema/checksum/READY/source fingerprint/SQL scope/path guards đạt trước sử dụng; staging publish atomically khi hoàn chỉnh. Có negative unit/schema/ACL/crypto proof riêng; các lượt lỗi được giữ, không sửa READY để vượt guard. |

`verify` đọc thuần: không HTTP auth usage write, replay POST, recover, worker, scheduler, migrate hoặc import. Nó kiểm canonical sau recovery và proof trước đó; bộ đếm HTTP/replayed/regenerated của phase này bằng0 là đúng thiết kế, không thay cho application đã chạy.

## Mutation guard — kiểm mọi bảng, allowlist theo dòng/cột

Verifier chụp tập bảng/mọi hàng trước-sau từng phase, không bỏ qua cả bảng một cách mù. Token/device/event/request/run/installation phải đúng fixture hoặc liên kết nguồn đã kiểm.

| Phase | Bảng kiểm | Insert cho phép | Update cho phép | Delete cho phép | Nội dung được phép |
|---|---:|---:|---:|---:|---|
| application | 88 | 0 | 6 | 0 | Chỉ thời điểm sử dụng token/device của đúng3 actor, trong thời gian phase |
| recovery | 88 | 53 | 24 | 3 | Run/rows đúng request; notification/inbox/delivery/cursor đúng nguồn/người nhận; lease/status; xóa đúng3 queue jobs valuation gốc |
| verify | 88 | 0 | 0 | 0 | Không thay đổi bất kỳ hàng nào |

Recovery chỉ được đổi `lots.current_valuation_run_id`/`updated_at` khi publish run mới của đúng lot/current cost version. Không được đổi `lots.version`, current cost pointer/unit cost, stock fields, chứng từ gốc, ledger/movements/balances, count/snapshot, cost versions, report_exports, request_results hoặc audit. Oracle kiểm tập movement/delta/amount, không chỉ status COMPLETED. Inbox kiểm current ACL, chữ ký nguồn/TTL, recipient/installation binding; không gửi gateway ngoài.

Sau recovery598 dòng so với548 dòng nguồn: tăng ròng50, đúng53 insert −3 delete được allowlist/kiểm chứng. Verify đối chiếu đủ598 dòng,0 mutation. Benchmark của root chạy sau bàn giao target, có hồ sơ riêng; không thay đổi mốc proof/canonical đã lưu của chuỗi này.

## Lượt lỗi và xử lý được giữ lại

Không gộp lượt lỗi thành một lượt xanh, patch bundle READY hoặc tự reset/retry để vượt guard. Mỗi lần sửa helper được kiểm riêng, freeze lại; chain sau dùng UUID mới.

| Attempt | Kết quả thật | Chẩn đoán và xử lý |
|---|---|---|
| Source build đầu | Lỗi trước migration,0 bảng | Laravel trên Windows xem cache C:/... như relative. Sửa bootstrap hỗ trợ drive absolute; C:relative vẫn relative. Native child cache path5/35 đạt trước thử lại; không patch vendor. |
| Source fixture đầu sau migration | Dừng vì action nhận thiếu thiếu notes | Validation từ chối đúng. Bổ sung notes đúng command, giữ business rule. Cleanup nguồn fixture được owner cho phép riêng, có canonical/file inventory và exact schema/account/build marker; xóa fixture, giữ88 bảng/22 migration/calendar singleton, phục hồi FK1. Không migrate:fresh/dev reset. Build lại đạt548 dòng/7 ảnh. |
| `b0d708ae-4e64-4d24-809b-986a6eeb9460` | backup FAILED exit3,9 574 ms; BR13 FAIL, trước SQL | CHECK_CLAUSE MySQL9.6 có literal escape, không ghép thẳng vào NOT CHECK. Dùng parser quote/paren-aware lấy đúng CHECK từ SHOW CREATE theo tên, giữ metadata/hash. Staging lỗi giữ nguyên. |
| ACL negative probe riêng | Check từ chối Everyone:R; Apply ban đầu không sửa được | Sửa Windows module path và persist DACL mới bằng native FileInfo/DirectoryInfo API thay Set-Acl cần SeSecurityPrivilege. C-temp proof: Apply0 → grant Everyone:R → Check2 → repair Apply0 → Check0; không dùng source/target data để thử. |
| `6ef4083f-efc9-4217-9e12-a62c138ec40e` | backup READY/PASS; restore FAILED exit3,6 232 ms, trước import | Published relative-path schema dùng Unicode escape PCRE không nhận. Đổi thành hex range dùng chung ECMA/Python/PCRE; mọi pattern compile và manifest thật đạt PHP/Python Draft202012/FormatChecker. UUID ứng dụng chấp nhận v7. Target0 bảng/không marker; giữ READY cũ. |
| `422d3819-1b4f-480c-af59-0f177ab74289` | backup READY/PASS; restore FAILED exit5,81 250 ms | Canonical/ảnh/crypto PASS; application đọc ảnh sai body. CLI top-level ghi BR12 fail, lỗi con ở application BR04. Read-only probe HTTP200 StreamedResponse, content-type/disk/hash/quyền đúng; getContent=false, sendContent103 byte/hash đúng. Auth probe rollback,88 bảng không đổi. Chưa recovery. |
| Sửa body reader | Unit7/16 PASS | ResponseBody đọc BinaryFileResponse/StreamedResponse/plain đúng byte; output buffer/finally, partial exception không leak stdout. Không đổi controller/policy. Whole Unit306/823 đạt trước chain cuối; test-only process lease patch độc lập5/61 terminal trước freeze. |
| `f5a0328c-99fa-4a66-80fe-f46148c31742` | backup/restore-check/verify PASS0 | Chain cuối của tài liệu này; không reset/retry sau khi bắt đầu. |

### Cleanup target cũ có kiểm soát

Sau attempt422, target88 bảng/548 dòng/22 migration,9 file (7 ảnh + CSV cache + marker RESTORING). Owner review và cho phép một plan chỉ dọn đúng target attempt422 sở hữu, không phải permission reset chung.

- Plan SHA-256: `df5cab3eb0c36b40edf39a64126f9ca7f7bd0e23e0a04c2a6f6ef12d9f98ba07`.
- Canonical trước cleanup SHA: `fa9f72b1619dadf7018361597f5abbf0410f1278b8acfccab250580f3cce2055`; file inventory SHA: `9ca95f84bf3b7f7cdd2bf62f0049d6b52077fc09f760444a750ee2442fe27578`; marker SHA: `5b4afb603dcb9ee809a652082b7a66e0a4705ba9d291a1860c405844ded1d45d`.
- Helper kiểm lại canonical/hash/marker/identity/owner/exact root trước mỗi phase, dùng chính `BackupBundle::resetOwned` với UUID422. Chỉ in-memory config bật reset cho lời gọi được duyệt; private config gốc giữ `allow_reset_owned_target=false`. Không bypass fingerprint ở restore, không patch marker/READY.
- Cleanup riêng tạm tắt FK trên đúng target connection, phục hồi1 trong finally; native vẫn ON. Action/business/verification không tắt FK.
- Sau cleanup: target0 bảng/0 root entries, không marker, native1/FK1. Nguồn vẫn88 bảng/548 dòng/22 migration,7 ảnh; canonical/constraints/objects/file hashes không đổi. Old bundle/config/evidence giữ nguyên. Có proof này mới bắt đầu UUIDf5a.

## Yêu cầu native FK của MySQL9.6

MySQL9.6 FlyEnv3306 phải có `innodb_native_foreign_keys=ON`, không chỉ `FOREIGN_KEY_CHECKS=1`. Trước đó đã tái hiện lô A trỏ phiên giá lô B vẫn được chấp nhận bởi SQL-layer FK. Người dùng cho phép đổi cấu hình/graceful restart; dev được backup/so trước-sau, không thay version/datadir hoặc seed né lỗi. [Biên bản riêng](MYSQL96-native-fk-20261203.md).

Bundle6ef/422/f5a đều chụp sau switch nativeON; f5a manifest lưu boolean true. Guard yêu cầu native thật; unit/schema/CI helpers cũng kiểm. Read-only integrity sau switch238FK/137CHECK/0orphan/0violation và UPDATE sai bị1452 là proof bổ trợ, không thay canonical của bundle này. CLI không tự restart shared server; startup configuration theo đúng owner vận hành.

## Artifact private và cách truy lại

Private root local: `C:/Users/Admin/AppData/Local/Temp/marketcrm-b12-d5672a9a8b521af3`, gọi tắt `PRIVATE_ROOT`. Git chỉ lưu đường dẫn/hash/count; không commit SQL/ảnh/config/env/keys/token/FID/raw diagnostic. Pointer `.runtime/b12-private-pointer.json` bị ignore.

| Đường dẫn dưới PRIVATE_ROOT | Nội dung |
|---|---|
| `config.json` | PRIVATE_CONFIG thực dùng, không in credential |
| `bundles/f5a0328c-99fa-4a66-80fe-f46148c31742/` | database.sql, source.zip, manifest.json, READY, files/ |
| `keys/` | Key bundle riêng,2 key, owner-only; không nằm source archive |
| `expected-fixture.json` | IDs/oracle và payload mã hóa của fixture |
| `evidence/f5a0328c-99fa-4a66-80fe-f46148c31742-backup-f1544d33.json` | PASS/exit0/timestamps/counts backup |
| `evidence/f5a0328c-99fa-4a66-80fe-f46148c31742-restore-check-c4e08f0a.json` | Canonical, application/recovery PASS |
| `evidence/f5a0328c-99fa-4a66-80fe-f46148c31742-verify-5bc53814.json` | Final PASS/exit0, BR01–13, pure0-mutation |
| `work/restore-check-f5a0328c-99fa-4a66-80fe-f46148c31742-3c8795270d75/` | application/recovery proofs/pass markers, post-recovery-canonical, worker/scheduler logs |
| `evidence/owned-target-cleanup-422d3819-1b4f-480c-af59-0f177ab74289-d754deac1b56/` | Approved plan, trước/sau canonical/marker/file inventory |
| `evidence/source-intact-after-cleanup-190313-ba5161db.json` | Source không đổi/target rỗng/FK1 trước chain cuối |
| `work/restore-check-422d3819-1b4f-480c-af59-0f177ab74289-19890a50dde5/` | Failure và read-only stream diagnostic cũ |

Giữ evidence JSON b0d/6ef/422, staging b0d và READY6ef/422. Raw diagnostic chỉ private; public reason cố định/đường dẫn diagnostic, không dump error body/credential. READY publish bằng staging/atomic rename; không dùng bundle lỗi restore.

## Phạm vi và giới hạn

Đã kiểm local trọn DB + ảnh private + current/previous keys + frozen source artifact; canonical trước recovery; crypto/wrong-key, quyền chứng từ/ảnh, FIFO/transit/count/return/compensation, cost_as_of, CSV regeneration, replay và native worker/scheduler/outbox/valuation recovery không nhân đôi. Negative tests hỗ trợ gồm mutation guard, ACL repair, schema/pattern/UUID, SQL scope, diagnostics, unlock-failure vẫn resume, body reader/no stdout leak và Windows cache paths. [Hồ sơ harness riêng](B12-harness-and-cli-static-20261203.md) giữ checkpoint trước đó.

Không chứng nhận service manager/traffic drain production, remote object store/off-site copy, PITR/binlog recovery, remote CI, FCM/APNs thật hoặc phát hành Flutter. RPO/RTO số, lịch/retention và hạ tầng production/pilot chưa được chốt trong plan; không suy cam kết từ fixture nhỏ/outage local. Không thay nghiệm thu Core/Concurrency/browser/phân quyền toàn hệ thống, không tự mở gate phần tiền/app.

Tham chiếu: [hợp đồng backup](../b12-backup-contract.md), [CLI/schema/cách dùng](../../scripts/backup/README.md), [vận hành](../operations.md), [plan kỹ thuật](../../PLAN_KY_THUAT_CRM_FLUTTER.md). Sau cập nhật tài liệu, giữ frozen archive làm bằng chứng; không tái xác nhận UUID cũ bằng checkout đã đổi.
