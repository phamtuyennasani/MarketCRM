# B18 — Đối chiếu nghiệm thu báo cáo CRM/API

**B18 K1/K2/D1 và10/10checkbox DAT local. G-CRM vẫn cần B19.** Giữ149mã nghiệm thu và cột Flutter riêng. [Bằng chứng tổng](B18-financial-reports-20261203.md), [nguồn/ca phụ](B18-source-20261203.md), [CSV](B18-financial-exports-20261203.md).

Các test trong bảng thuộc `backend/tests/Feature/Payments/Reporting/`, trừ hai ca concurrency được ghi đường dẫn riêng. Tên method cụ thể nằm trong source; các nhóm chồngID không cộng dồn assertions.

| Mã | Nguồn và oracle đã chạy | Trạng thái chức năng |
|---|---|---|
| CN11 | `ReceivableDataTest::test_cn11_one_customer_four_sites_uses_one_snapshot_and_counts_one_customer_four_ready_accounts`:1000000+2000000+0+500000=3500000,1khách/4READYaccount. `tests/Concurrency/Payments/Reporting/FourSiteReportSnapshotTest` actual writer thu200000 ở điểm4: RR cũ vẫn3500000, RR mới3300000. `UiTest` hồ sơ khách tổng từng điểm/tổng, unknown và thu hồi assignment; source ref tới sổ từng điểm. | DAT CRM/API local |
| CN13 | `AuxiliaryFinancialReportsTest::test_cn13_cn14_single_wholesale_receipt_splits_400000_sale_and_300000_old_debt_without_counting_1400000`:1receipt700000=400000CURRENT_SALE+300000DEBT_COLLECTION, quỹ700000, doanh thu400000, nợ giảm300000. Không cộng header với segments. | Giữ DAT từ B14, bổ sung báo cáo |
| CN14 | `GoldenReportsTest`, `GoldenUiTest`, native WEB12: bán10000000, checkout7000000, thu nợ2000000, giữ9000000, credit mới3000000 của X; seller-linked7000000 và collector2000000 tách đúng. | DAT CRM/API local |
| CN25 | `ReceivableDataTest` và `AuxiliaryFinancialReportsTest::test_cn25_cn54_later_adjustment_850000_does_not_rewrite_1000000_or_800000_historical_debt`: T0=1000000, collection200000 tạiT1→800000. Đọc lại T0 không dùng current balance. | DAT CRM/API local |
| CN30 | `AuxiliaryFinancialReportsTest::test_cn30_cn52_postclose_amount_correction_explains_old_variance_without_rewriting_count_or_new_cash`: count Aexpected1000000/count800000/difference−200000 giữ nguyên, ORIGINAL1000000/EFFECTIVE800000; activityB−200000, quỹB0/payout0. Source ref dẫn quyết định sửa và biên bản ORIGINAL. | DAT CRM/API local |
| CN43 | B16 đã kiểm approved250000/unpaid/cash unchanged. `FinancialDataTest` bổ sung báo cáo actual approved200000/paid0/remaining200000, intent100000 chỉ reserved; sau actual payout100000 hai lần thì remaining0. `GoldenReportsTest` tách nghĩa vụ tiền sử250000/chiA và duyệt200000/chiB theo kỳ. | DAT CRM/API local |
| CN48 | `RetailRefundReportsTest`: tender750000/change250000/receipt retained500000, actual return/refund250000→cash/count250000. ORIGINAL receipt vẫn500000, return giảm doanh thu500000→250000, nợ không giảm thêm. Kế thừa workflow B17; không trừ thừa/payout hai lần. | Giữ DAT từ B17, bổ sung báo cáo |
| CN52 | Cùng actual case CN30; frozen digest của cash_counts/shift_close_snapshots không đổi. Report quỹ A mở biên bản gốc; activityB mở quyết định sửa/phiếu thu; B không có cash-out giả. | DAT CRM/API local |
| CN54 | Actual adjustment+50000 tạiT2→850000, không cash event. T0 vẫn1000000, T1vẫn800000; summary/rows/fingerprint củaT1 giữ nguyên. Period/source theo posted ledger; không thay bằng receipt hiệu lực. | DAT CRM/API local |
| CN60 | `FinancialDataTest` và golden: actual receipt300000, CUSTOMER correction thànhDEBT100000+REFUND200000; payout100000hai lần. Historical retained300000 không đổi; paid200000/remaining0/cashB giảm200000 một lần. | DAT CRM/API local |
| CN61 | `AuxiliaryFinancialReportsTest::test_cn61_open_amount_correction_replay_then_close_freezes_revision_two_and_applies_delta_once`: event gốc1000000 giữ lại; delta−200000 cùng quỹ, replay không delta, countexpected800000/counted800000, ORIGINALrevision2/retained800000, payout0. Zero-effect và same-clock postclose witness kiểm riêng `FinancialDataTest`. | DAT CRM/API local |

Quyền/snapshot/export còn được kiểm bằng `ReportQueryTest`, `ApiTest`, `UiTest`, `ExportTest`, `RefundReportPrivacyTest`, pure CSV vectors và actual hai-process `ReportSnapshotTest`. Payment-only reader không có customer/account/sale/cash identifiers hoặc payout delivery_reference; CSV cùng quy tắc. Implicit scope lọc các điểm đủ quyền, explicit scope thiếu quyền bị từ chối toàn yêu cầu; receiver-related quyền bàn giao không thành quyền báo cáo toàn điểm.

## Phạm vi của kết quả

- Root focused11/94 chứa golden1/38; source-owned27unique/309 qua ba targets19/142+6/120+2/47; không gọi tổng đó là một lượt27.
- Livewire7/132 và golden UI1/64; native WEB12 cuối1/54, giữ attempt lỗi1/34 do sessions hash thuộc hạ tầng HTTP, không sửa nghiệp vụ để bỏ lỗi.
- Export frozen11/93 là lịch sử; một ID ACL được cập nhật sau khi cash_details chỉ còn ở đúng family, target actual collection1/10 là kết quả cuối cho ID đó.
- Hồi quy core1955/16331 và inventory full2667/28383 đã đạt theo ID cuối; hợp đồng HTTP/schema/source inventory ghi trong bằng chứng tổng. Các phần Flutter/native app, activation công khai và toàn bộ139mã G-CRM vẫn theo B19–B25.
