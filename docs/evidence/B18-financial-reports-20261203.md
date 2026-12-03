# B18 — Báo cáo tài chính CRM

Ngày03/12/2026. **DA_CODE / DAT local / DAT**,10/10checkbox; checklist198/278, CRM198/210. B18.K1/K2/D1 và WEB12 đã đạt; G-CRM cònB19. HEAD gốc `fb1b46eed38081a29d56ca9bd21abe41aa8689fc`, working tree gồm các bước chưa commit trước đó và B18; không dùng HEAD như thể toàn bộ code đã nằm trong commit.

## Phạm vi đã có kết quả

Sáu báo cáo full-only gồm doanh thu, thu tiền, công nợ, nghĩa vụ/chi hoàn, quỹ và bàn giao. Query dùng một `mysql_report` REPEATABLE READ cho toàn bộ capture, kiểm quyền trước và sau đọc. Tiền là chuỗi số nguyên; công nợ dùng posted ledger/sequence, receipt dùng ORIGINAL hoặc EFFECTIVE, quỹ chốt dùng biên bản đã lưu. Unknown account là null/chưa khởi tạo, không phải số0.

Export yêu cầu fingerprint của báo cáo đang xem và bộ lọc/as_of tương ứng. Server chụp lại một RR, từ chối stale trước khi lưu artifact; artifact bất biến giữ nội dung CSV/checksum trong DB. Phân trang không đổi fingerprint. Quyền đọc lại kiểm chủ sở hữu, quyền đã chụp và quyền hiện hành.

| Kiểm chứng | Kết quả thực | Artifact / chi tiết |
|---|---|---|
| Query/ACL/privacy, công nợ lịch sử/bốn điểm, golden hai ca | **11 tests / 94 assertions PASS**,59.593s | `backend/storage/logs/b14-b18-root-focused-junit.xml` |
| Golden riêng sau sửa fixture | **1 / 38 PASS**,42.758s | `b14-b18-golden-second-junit.xml`; có trong11case trên, không cộng hai lần |
| Nguồn/prefix, hai tiến trình | **19 / 142 PASS** | [Source evidence](B18-source-20261203.md) |
| M12 core/full | **34 / 132**, **64 / 429 PASS** | [Schema evidence](B18-schema-20261203.md) |
| Export/CSV | **11 / 93**, **19 / 23 PASS** | [Export evidence](B18-financial-exports-20261203.md) |
| Mốc nghiệp vụ và mốc hoàn tất khác nhau | **2 / 33 PASS** | `b14-b18-revenue-window-junit.xml`; actual advancing Clock |
| API sáu loại, strict filters, ACL, replay/lookup/download | **11 / 1034 PASS** | `b14-b18-api-initial-junit.xml`; giao diện/hợp đồng cuối ghi riêng khi hoàn tất |
| Livewire, frozen export/mất phản hồi, hồ sơ khách theo từng điểm/tổng | **7 / 132 PASS** | `b14-b18-ui-profile-limit-final-junit.xml` |
| Golden trên sáu màn Livewire | **1 / 64 PASS** | `b14-b18-golden-ui-initial-junit.xml` |
| Các báo cáo B11 bị ảnh hưởng bởi shared source/export guard | **90 / 640 PASS**,93.864s | `b14-b18-b11-affected-junit.xml`, full profile |
| Core toàn bộ Unit/Core/CoreConcurrency | **1955 / 16331 PASS**,0failure/error/skip | `b14-b18-core-regression-junit.xml`; JUnit690.924s/CLI693.497s |
| API/UI/golden UI coherent cuối | **20 / 1385 PASS**,77.272s | `b14-b18-api-ui-coherent-final-junit.xml`:API12/1191+Ui7/131+GoldenUi1/63; thay các ID cùng tên ở targets trước |
| WEB12 native golden | **1 / 54 PASS**,87.169s | `b14-b18-native-business-hash-fixed-junit.xml`; giữ lượt lỗi1/34 do hash sessions hạ tầng |
| Quyền cash option sau điều chỉnh đúng family | **1 / 10 PASS**,22.055s | `b14-b18-export-cash-acl-junit.xml`; thay một ID trong frozen Export11/93 |
| Literal bổ sung và bốn điểm với writer thật | **6 / 120 PASS** | `b14-b18-auxiliary-final-fixed-junit.xml`; source evidence chi tiết |
| Payout privacy query/HTTP/CSV và retail kèm actual refund | **2 / 47 PASS** | `b14-b18-privacy-cn48-first-junit.xml`; source evidence chi tiết |
| Cash DATES sau tái hiện lỗi | **5 / 74 PASS**, affected **20 / 325 PASS** | `b14-b18-cash-date-window-first-fix-junit.xml`, `b14-b18-cash-date-window-affected-junit.xml`; affected chứa5ID đầu, không cộng chồng |
| Debt window readiness sau tái hiện lỗi | Focused **12 / 97 PASS**, boundaries **6 / 24 PASS** | `b14-b18-debt-window-fixed-junit.xml`, `b14-b18-debt-window-boundaries-junit.xml`; có ID chồng với root/golden trước |
| Giải thích cash DATES trên UI | **1 / 65 PASS** | `b14-b18-cash-date-ui-final-junit.xml`; sau sửa reader/nhãn, trước lượt toàn Reporting cuối |
| Toàn Reporting sau bản sửa window cuối | **109 / 2203 PASS**,311.106s | `b14-b18-reporting-post-window-final-junit.xml`; Unit/Reporting11 + Feature/Payments/Reporting96 + Concurrency/Payments/Reporting2; không gồm19 Unit/Payments/Reporting cũ nằm trong broad |
| Full broad lịch sử | **2653 / 28066**,2652PASS/1failure,2347.477s | `b14-b18-full-regression-junit.xml`; failure ExportTest line94 dùng fixture pay_receivables cũ mong cash.view, đã được thay bằng actual collection có count ở source cuối. Không gọi broad này là sạch |
| Inventory kết quả cuối theo ID | **core1955/16331; full2667/28383 PASS** | [Inventory](B18-regression-inventory-20261203.json): discovery2667,0missing/nonpassing/unexpected/invalid;109 Reporting final override95ID cũ và thêm14ID. Một failure broad được giữ và thay bằng kết quả đúng ID sau sửa fixture |

Scoped PHPStan root app + bốn file test mới:0lỗi, `.runtime/b18-root-final-static.json`; scoped Pint PASS. Whole backend PHPStan/Pint cuối sau cả hai window fixes đều đạt (`.runtime/b18-global-static-final.json`, `.runtime/b18-global-pint-final.json`), build761ms và Node frontend11/11 đạt. 27migration cũ0mismatch. [Backend1582file cuối](B18-source-20261203.sha256), SHA`accec65f7f58a6be78cce17f2d5aab394501c8f2f1caddb667db4bc9a6100fde`, gồm hai file test mới và bốn file sửa so với1580file trước window fixes. Manifest1580/SHA`2c4792e54941b549ca6dd1230b5804e32fdd35211f8c7139be4806c83d07cc2d` giữ trong `.runtime/b18-source-before-window-fixes.sha256`; bằng chứng UI giữ checkpoint riêng. Broad bắt đầu trước privacy/window fixes và một test ACL thích ứng; kết quả affected cuối được ghi riêng, không gọi đó là một lượt full frozen duy nhất.

Môi trường PHP8.4.27, MySQL9.6.0/native FK ON sandbox13316; mỗi nhóm dùng database/storage riêng. Không migrate/reset/seed database dev. Các JUnit trên nằm trong `backend/storage/logs/` và được gitignore.

## Oracle độc lập của golden

Fixture chỉ gọi actual B13–B17 commands, không insert graph tiền hoặc dùng calculator đang test để sinh expected. Kỳ A04→05/12, B05→06/12, prehistory03/12; seller, collector, hai keeper và manager là các actor riêng.

- Doanh thu A10000000/1đơn/100.000kg; thu bán7000000, thu nợ gốc2000000, giữ lại9000000. EFFECTIVE thu nợ1800000 + nhận lịch sử phải hoàn200000, giữ lại vẫn9000000. Seller-linked7000000, standalone collector2000000.
- Công nợ A2100000 +1000000 =3100000; B3100000 +200000 =3300000. Snapshot trước sửa vẫn3100000. Chi hoàn không giảm công nợ lần nữa.
- Nghĩa vụ tiền sử250000 được chi trong A; B tạo nghĩa vụ200000, actual payout100000 hai lần. Còn phải hoàn200000→100000→0; intent pending dành100000 nhưng chưa giảm quỹ.
- Quỹ A expected1250000/count1240000/difference−10000; B opening500000 +funding240000 −actual payout200000 =540000. Count A không bị sửa theo báo cáo hiệu lực. Không cộng end balance hai ca thành quỹ sống.
- Bàn giao gốc1240000 =actual received1190000 +paper decision50000; outstanding0, NEXT_SHIFT dùng740000 một lần. Paper không là tiền thực nhận.
- CSV actual được parse lại, đối chiếu bốn tổng receipt với màn hình, fingerprint và checksum bằng artifact đã lưu. Sau toàn bộ query, row digest nguồn không đổi; inventory/receivables/cash reconcile đạt.

## Lỗi phát hiện và cách xử lý

1. Golden lần đầu nhận tender7250000 trong wholesale sale10000000 thì hệ thống giữ đúng7250000; fixture mong giữ7000000 là sai. Đổi fixture tender7000000/change0, giữ nguyên các tổng oracle9000000/credit3000000. Không thay logic tiền để ép expected. Giữ `b14-b18-golden-first-junit.xml` (1failure/6assertions).
2. ORIGINAL receipt đã ẩn cash_count_id nhưng liên kết nguồn còn đưa UUID ra ngoài khi thiếu cash.view. Presenter nay kiểm cùng cash_details trước khi tạo reference; actual collection→paired close→payment-only reader chứng minh không còn count UUID trong toàn response.
3. Revenue đã dùng window end làm mốc completion, bỏ sót sale ghi trước cuối cửa sổ nhưng command hoàn tất sau đó. Giữ global as_of riêng cho completion; posted_at vẫn lọc cửa sổ `[from_at,to_at)`. Regression bằng actual checkout/advancing Clock kiểm cả trước mốc completion và đúng exclusive end.
4. Optional cash_details chỉ áp dụng các family có chi tiết quỹ; doanh thu/công nợ không phát sinh yêu cầu cash.view không cần thiết cho artifact. Quyền nguồn quyết định F/C dùng safe detail payments.view theo query hiện hành.
5. Nested payout có delivery_reference là thông tin người nhận. Bổ sung cùng customer_details guard như chi tiết phiếu hoàn hiện có. Lỗi được tìm khi review DTO/OpenAPI sau lúc bắt đầu broad; cần target privacy cuối và ghi provenance, không gọi broad là source bất biến từ đầu.
6. Cash DATES từng đưa cả ca B sau exclusive to vào cửa sổ A. Repro1failure/7assertions giữ riêng; nay cohort gồm opening/event/applied correction/count begin/cancel/close trong `[from,to)`, position/count vẫn tại common as_of, summary flow chỉ trong cửa sổ. Năm ca kiểm unrelated B, inclusive/exclusive event, count không cash movement, cancel và correction không event đều đạt.
7. Nợ đầu xác nhận ngày05/12 làm cửa sổ02/12 hiện known0, hoặc back-project1000000 vào kỳ legacy. Repro1failure/4assertions giữ riêng; nay initialization và primary completion phải tới trước exclusive end của cửa sổ, capped bằng as_of. Kỳ dùng end_date/timezone đã lưu. Boundary exact end/before end/primary completion muộn và local midnight đã đạt; số dư cũ chưa biết giữ null/unknown/completefalse.

## Kết luận và điểm tiếp tục

- [API/UI evidence](B18-api-ui-20261203.md) đã chốt: OpenAPI0.18/SHA`dcf6a1a3a251723c0185bdb3c09ecd7e0044109cd15f31d1b67be16f0f30d48a`, formal3.1, core141/full201,39/39actual samples trên20schemas và12/12negative vectors đạt.20/1385 và native1/54 trước late window fixes, UI1/65 sau; provenance tách rõ.
- Full broad2653 có một lỗi fixture cũ nêu trong bảng; final Reporting109/2203 sạch. [Inventory theo ID](B18-regression-inventory-20261203.json) chọn kết quả cuối tường minh, full2667/2667 và core1955/1955, không missing/duplicate/invalid/nonpassing. Không cộng các nhóm chồng nhau thành một lượt full frozen duy nhất.
- Final1582source/27migration cũ đã đối chiếu0mismatch trước bắt đầu B19; PHPStan0/Pint/build/Node11/11 đạt. API/UI manifest89records kiểm0mismatch. [Acceptance map](B18-acceptance-map-20261203.md) đã chốt; CRM/API137DAT,2CHO_XAC_MINH(CN26/CN28 thuộc public cutover B19),10KAD. Flutter chưa làm.
- Đóng B18.K1/K2/D1,10/10 local. Tiếp12mụcB19: public cutover/opening, upgrade/concurrency/full restore, toàn bộ139CRM/API và API handoff. G-CRM chưa đạt; tiền thực mặc định tắt, không tạoFlutter trước cổng này. Không commit/push hoặc sửa database dev trong bước này.
