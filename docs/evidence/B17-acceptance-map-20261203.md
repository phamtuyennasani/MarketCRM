# B17 — Đối chiếu nghiệm thu CRM/API

**Các mã bên dưới đạt phần CRM/API local.** Target cuối `b14-b17-cash-close-final-junit.xml` đạt **103/951** cùng target2/52 sau sửa riêng lời hướng dẫn pending (cùng hai ID, không cộng chồng); core broad đạt **1925/16281**. B17.K2 đã đạt: inventoryfull2539/26162, nativeaffected1/25 và hai recovery exactcanonical; [inventory](B17-regression-inventory-20261203.json) là union theoID cuối, không phải một lượt frozen full duy nhất. Các kết quả này không đóng G-CRM, Flutter hoặc public activation B19.

| Mã | Bằng chứng thực tế | Kết quả CRM/API |
|---|---|---|
| CN17 | `BusinessAcceptanceTest` tạo sale và collection bằng commands thật, paired count/approve/close, tắt runtime và hết hạn token rồi replay cả hai. Kết quả gốc và digest toàn DB giữ nguyên; không thêm tiền hoặc giảm nợ lần hai. | DAT |
| CN22 | `MovementConcurrencyTest::test_collection_and_begin_count_capture_one_serial_cutoff_without_late_cash`, cả hai thứ tự, PID/PDO riêng và observed Site/claim wait. Collection trước mốc được chụp; collection sau COUNTING bị từ chối không delta. | DAT |
| CN45 | Actual unknown refund/remittance chặn begin và rollback. `BusinessAcceptanceTest` xác minh chưa giao rồi cancel thật, begin thật; preview payout bị chặn trong COUNTING và CLOSED thật, nghĩa vụ125000 còn nguyên/paid0/reserved0. Approved unpaid obligation không intent được chuyển ca. | DAT |
| CN47 | Actual opening500000 + retained9000000 − payout250000 − remittance8000000 = expected1250000; counted1240000, difference−10000 có lý do/duyệt. Không cash/debt/revenue event bù chênh. | DAT |
| CN48 | Cùng literal trên có tender750000/change250000/retained500000 và refund riêng250000; cutoff chỉ cộng retained và trừ payout một lần. Source/counter/reconcile đều đạt. Báo cáo tổng hợp vẫn thuộc B18. | DAT |
| CN49 | Actual allocation NEXT_SHIFT500000 + MANAGER740000 = counted1240000. Mỗi receiver tự nhận đúng phần; MANAGER không source, NEXT_SHIFT có source. Digest cash events/session/debt/count giữ nguyên qua SEND/RECEIVE, không trừ allocation lần hai. | DAT |
| CN50 | Source count/shift/cash đã đóng; nhận400000/500000 giữ outstanding100000. Dispute và paper resolution riêng, không mở lại ca nguồn, phần chưa nhận không thành source. | DAT |
| CN51 | Same-key receive không thêm receipt/source. Native UNIQUE source-use chung OPENING/FUNDING; hai process cạnh tranh cùng HANDOVER source chỉ một FUNDING; committed use/claim/source corruption được phát hiện. | DAT |
| CN63 | Một actual flow: nhận400000→mở quỹ400000→nhận thêm100000→quỹ vẫn400000 tới lúc actual FUNDING→quỹ500000. Replay từng receipt/funding không delta, hai use OPENING/FUNDING riêng; count và close snapshot gốc giữ nguyên. | DAT |
| NT10 | Bốn typed events sent/received/discrepancy/resolved. Source/recipient snapshot và current ACL được kiểm; positive inbox/dispatch đạt, người mới không vào snapshot cũ và người mất assignment bị chặn. Outbox rollback cùng receipt/source/claim khi lỗi sau ghi thật. Không auto-receive/consume, không tiền trong message. | DAT |
| AC61 | `CashCloseSurfaceTest` core2/18 PASS; STOCK_ONLY begin/render/close không SQL tài chính, full/null route/resolver isolation. Full branch hai ID cũng có PASS trong broad; phần tiền paired close kiểm riêng trong target cuối. | DAT, giữ phần kho |

Các test math/schema/source có phạm vi chồng nhau, không cộng thành một suite mới. Test readiness CLOSED cũ vẫn mang nhãn readiness; các mã lifecycle B17 dùng lệnh thực. Raw SQL chỉ phục vụ fault/corruption có nhãn rõ. Mở quỹ ca sau gọi admission nội bộ B13 trong sandbox, chưa nghiệm thu kích hoạt công khai B19.

[Workflow và checkpoint](B17-cash-close-20261203.md), [source/concurrency](B17-source-chain-and-concurrency-20261203.md), [schema/source](B17-schema-and-sources-20261203.md), [API/CRM/browser](B17-api-ui-20261203.md), [OpenAPI](B17-openapi-validation-20261203.md).
