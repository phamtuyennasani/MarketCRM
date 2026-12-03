# B17 — bản nháp phép tính chốt quỹ và bàn giao

**DRAFT_NOT_APPLIED.** Chưa ghép vào backend/autoload, chưa có migration, writer, quyền, API hoặc UI B17; không đánh dấu checklist B17. Các file này nằm ngoài discovery PHPUnit của backend và ngoài checkpoint nguồn B16. Căn cứ: plan nghiệp vụ 24.11, CN47–CN51/CN63 và hướng bàn giao schema của B17.

Namespace riêng `DraftB17`. Bootstrap chỉ nạp Composer autoload có sẵn, `Money` DECIMAL(20,0) và Brick Math; không bootstrap Laravel hoặc kết nối DB. Cấu hình test/static riêng, cache riêng dưới `.runtime/`.

## Dữ liệu và kết quả

`CashCountData::from` nhận đúng bảy tổng nguồn **đã được server chứng minh**, không nhận tổng do client tự khai:

- `opening_amount`: nguồn thực nhận dùng mở quỹ đúng một lần.
- `retained_receipts_amount`: tiền khách thực giữ lại đã trừ tiền thừa.
- `funding_amount`: nguồn cấp thêm thực nhận, không lặp nguồn đã làm đầu ca.
- `actual_payout_amount`: tổng tiền hoàn thực chi, không dùng approved/reserved.
- `actual_remittance_amount`: tiền nộp/rút giữa ca đã thực giao, có chứng từ riêng.
- `applied_same_origin_correction_delta`: chênh có dấu của nguồn chính ca này khi còn mở, được tính một lần; không lấy sửa lịch sử của ca khác.
- `counted_amount`: số tiền thực đếm không âm.

`CashCountCalculator::calculate` trả expected/count/difference cùng `requires_variance_reason` và `requires_variance_approval`. Cả thiếu và thừa đều cần lý do/duyệt. Đây là cờ yêu cầu cho writer tương lai, không phải quyền duyệt hoặc chứng cứ đã duyệt. Kết quả luôn có cash_delta/debt_delta = 0: không bù chênh bằng giao dịch tiền, doanh thu hoặc nợ khách.

`HandoverCalculator::allocate` nhận counted/next_shift/manager/retained. Tổng ba phần phải bằng **thực đếm**, không phải expected. Phân chia cuối ca không trừ thêm vào công thức quỹ đã đếm; số 0 hợp lệ nhưng writer không cần tạo dòng bàn giao bằng 0.

`HandoverProgressData` chứa sent/actual accepted/documented responsibility. Outstanding = sent − accepted − documented, luôn không âm. `accept` chỉ nhận số thực nhận dương và không vượt outstanding; `documentResolution` chỉ ghi phần đã có biên bản xử lý trách nhiệm, không tạo tiền. Không tự biến phần thiếu thành hao hụt hàng hoặc nợ khách. Plan chỉ trả boolean `resolved` và `accepted_in_full`, chưa áp đặt enum workflow mới.

`cash_source_amount` của `accept` là số **thực nhận có thể làm căn cứ**; domain typed tương lai còn phải chứng minh đúng người nhận/đích và eligibility. Receipt nộp quản lý không trở thành nguồn cấp quỹ tại sạp. `documentResolution` luôn trả cash_source_amount = 0 dù toàn bộ trách nhiệm đã được giải quyết. Không dùng boolean resolved thay cho accepted_in_full hoặc bằng chứng nhận thêm tiền.

## Giới hạn số và trách nhiệm khi ghép

Input phải là chuỗi số nguyên canonical, không dấu cộng, số 0 thừa, `-0`, số thực, float, scientific notation hoặc khoảng trắng. Chỉ correction delta được âm. Từng input và mọi số tiền cuối được lưu phải nằm trong DECIMAL(20,0). Dùng BigInteger cho tổng trung gian để phép cộng lớn rồi trừ lại hợp lệ không bị từ chối sớm. Expected âm bị chặn, không clamp về 0.

Phần chưa triển khai và bắt buộc ở B17 main: source/cutoff proof, current pending intent/reservation proof, khóa và phiên bản workflow, actor/recipient/destination, reason/approval của variance, receipt/decision identity và idempotency, unique sử dụng nguồn giữa OPENING/FUNDING, ghi sổ cash-out typed và snapshot đóng kho/quỹ nguyên tử. Không tăng cash.version/sequence của projection tài chính chỉ vì chuyển COUNTING/CLOSED; cần version workflow riêng. Không lấy paid0 của manifest B15 bất biến làm số đã chi hiện tại.

## Kiểm tra bản nháp

```sh
scripts/php.sh backend/vendor/bin/phpunit --configuration drafts/b17/phpunit.xml
scripts/php.sh backend/vendor/bin/phpstan analyse --configuration drafts/b17/phpstan.neon --memory-limit=512M
scripts/php.sh backend/vendor/bin/pint --test drafts/b17/math/src drafts/b17/math/tests drafts/b17/math/bootstrap.php drafts/b17/math/fixtures.php
```

Kết quả cuối: **56 tests / 144 assertions PASS**, PHPStan level 8 **0 lỗi**, Pint PASS. Artifact riêng `math/junit.xml` và `math/phpstan-final.json`; checksum trong `manifest.json`. Các số này không được cộng vào inventory B16.

Oracle literal gồm CN47 expected1250000/count1240000/difference−10000; CN48 giữ tiền thừa ở đúng nguồn; CN49 allocation500000+740000=1240000; CN63 nhận400000 rồi nhận100000; biên bản100000 đóng trách nhiệm nhưng không tạo nguồn tiền. Có zero allocation, wide intermediate hợp lệ, overflow thật, expected âm, prefix sai, overaccept/overdocument, nhận0 bị chặn và input không đúng định dạng. Không có DB/Laravel hoặc kiểm thử giao dịch B17 trong kết quả này.
