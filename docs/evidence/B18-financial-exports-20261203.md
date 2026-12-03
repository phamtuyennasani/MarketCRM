# B18 — artifact và CSV tài chính

Ngày 03/12/2026. Bằng chứng cục bộ cho `FinancialReportExportService`, `FinancialReportCsv` và hai test file tương ứng; không thay toàn bộ gate B18, nghiệm thu HTTP/UI hoặc B19 activation. Lượt feature tests ban đầu dùng DB sandbox `schema`; targeted addendum dùng `concurrency`, đều MySQL 9.6/native FK bật, không dùng DB dev.

## Lượt chốt ban đầu

- `Tests\Feature\Payments\Reporting\ExportTest`: **11 tests / 93 assertions PASS**, `backend/storage/logs/b14-b18-export-freeze-junit.xml`. Fixtures gọi commands B13 mở nợ, B14 checkout/thu nợ thật; activation metadata dùng helper kiểm thử hiện có, không phải public B19 activation.
- `Tests\Unit\Payments\Reporting\CsvTest`: **19 tests / 23 assertions PASS**, `backend/storage/logs/b18-csv-final-junit.xml`; pure serializer không dùng DB.
- Scoped PHPStan level 7/cache riêng/1 GiB: **0 errors**; Pint PASS. Artifacts `backend/storage/logs/b18-export-phpstan.json` và `b18-export-pint.json`.

New command `financial-reports.export.create` nhận fingerprint từ báo cáo vừa xem và normalized filters. Nó đọc lại cùng nguồn đầy đủ trong một report snapshot; fingerprint sai trả `FINANCIAL_REPORT_STALE` và rollback claim. Artifact, full safe result snapshot, source manifest, CSV bytes, SHA-256 và audit nằm trong cùng outer transaction. Không tạo file trước commit; download dựng hoặc sửa cache từ bytes bền vững trong DB bằng temporary file 0600 và atomic rename.

Final feature vectors chứng minh:

- Dữ liệu nợ thật 1.000.000, full snapshot/filters/source fingerprint và CSV có cùng checksum; không đưa private manifest/storage/snapshot vào public metadata.
- Stale sau actual collection không đổi hash mọi bảng, không tạo request/audit/artifact/file.
- Direct replay giữ nguyên artifact sau collection về sau; implicit site replay không đổi context khi actor được thêm điểm bán. Cùng key khác payload bị từ chối.
- Metadata/download/replay kiểm owner và quyền hiện tại, gồm optional `cash.view` đã được chốt lúc capture; file cache có sẵn không vượt quyền. Full artifact không đọc/tải/replay được trong core runtime.
- Sáu kind được tạo từ actual checkout và collection. Trang màn hình per_page=1 và export all rows có cùng source fingerprint; artifact giữ toàn bộ hàng, summary/scalar types và đúng kind. Refund/handover trong vector này không có lịch sử phát sinh; vector không thay nghiệm thu riêng workflow refund/handover.
- Fault ngay sau insert ReportExport rollback toàn bộ row/claim/audit, không để file.
- Private `source_manifest.export_request` ràng buộc actual claim id/operation/key/actor/site/enveloped payload hash với artifact. Copy committed result sang claim khác cùng owner/site bị phát hiện ở lookup và direct replay. Đây là kiểm corruption bằng raw SQL có đặc quyền, không mô tả một API sửa committed request.
- Durable CSV bị sửa bị từ chối dù cache cũ còn tồn tại. Re-encode từ snapshot kiểm nội dung CSV với checksum/metadata; JSON object key order của MySQL không đổi bytes. Không đọc lại live financial sources khi tải artifact lịch sử.

Serializer giữ UTF-8 BOM/CRLF, quotes/newlines/tiếng Việt, số tiền 20 chữ số và dấu âm bằng string, không dùng float. Text code có số 0 đầu giữ kiểu text. Text bắt đầu bằng công thức được thêm apostrophe kể cả sau whitespace/control/BOM prefix; numeric fields đi đường canonical riêng. Unknown amount khác số 0. Các vector row cap **20.000 được nhận / 20.001 bị từ chối** và encoded byte cap **5 MiB** thực chạy ở pure serializer, gồm quoting expansion; không tạo 20.001 chứng từ tài chính trong DB để chứng minh cap.

Các file owned của lượt 11/93 được chốt trong private `.runtime/b18-export-freeze.json`, xác minh **0 mismatch** tại lượt đó; manifest này được giữ nguyên làm checkpoint lịch sử. Schema M12 và 27 migration trước đó giữ nguyên; schema evidence ghi riêng ở `B18-schema-20261203.md`. Không tick checklist từ tài liệu này.


## Addendum — quyền quỹ của artifact báo cáo thu tiền

Sau khi phạm vi optional `cash_details` được giới hạn cho các nhóm báo cáo có chi tiết quỹ, ca ACL được đổi từ `pay_receivables` sang `pay_collections`. Chỉ fixture/assertions của một test thay đổi; hai service và pure CSV tests giữ nguyên bytes so với checkpoint ban đầu.

- Exact target `ExportTest::test_metadata_download_and_replay_require_owner_and_current_saved_optional_cash_scope`: **1 test / 10 assertions PASS**, 22.055 giây, artifact `backend/storage/logs/b14-b18-export-cash-acl-junit.xml`. Chạy riêng trên private sandbox `concurrency`, native FK bật.
- Fixture gọi actual collection 100.000 và đóng kiểm quỹ/kiểm kho bằng commands thật. Artifact chứa đúng `cash_count_id` và drilldown source reference, lưu requirement `cash.view`. Sau khi tạo cache, owner khác bị từ chối; thu hồi quyền hiện tại chặn metadata/download/direct same-key replay và không thay hash bảng.
- Scoped PHPStan **0 errors**, Pint PASS sau thay đổi test. Private `.runtime/b18-export-cash-acl-freeze.json` ghi checksum mới; không ghi đè manifest/artifact 11/93 lịch sử. Lượt targeted này là bằng chứng bổ sung cho policy hiện tại, không tự tuyên bố đã chạy lại toàn bộ 11 feature cases.
