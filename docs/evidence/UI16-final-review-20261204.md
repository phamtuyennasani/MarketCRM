# UI16 — Nghiệm thu và bàn giao giao diện CRM

Ngày04/12/2026, tiếp tục từ UI15 `88f13ca`. Hoàn thành45/45 hạng mục UI00–UI16 local. Phong cách Soft Minimalism, xanh sage, khung làm việc toàn chiều rộng, form gọn theo nhiệm vụ, bảng cuộn riêng, theme sáng/tối/theo thiết bị và trạng thái có nhãn chữ đã được áp dụng xuyên suốt CRM. Giữ mẫu đăng nhập420px, minh họa quầy chợ lớn hòa nền, quên mật khẩu và bốn trang lỗi đã chốt.

## Phạm vi và source

[Inventory cuối](assets/crm-ui-final-inventory-20261204.json) đối chiếu147 GET web:137 mẫu route UI,8 resource/tải xuống,1 JSON hỗ trợ,1 redirect.155 Blade ban đầu được giữ; thêm7 component CRM, tổng162. Phân loại cuối:113 view nghiệp vụ,32 component/layout dùng chung,7 template tính năng đang tắt,5 fallback lỗi,3 layout thay thế được giữ và2 template không có consumer runtime (`welcome`, `catalog/select-site`) được giữ. Hai nhóm báo cáo đều đủ6 kind; các alias/decision theo inventory gốc giữ nguyên.

So Git với baseline `0d207df` xác nhận modules giao dịch, models, database guards, migration, routes/config, concurrency và test support không đổi. Refactor vẫn giữ wire/event/selector của155 view theo checker multiset. Sửa lỗi UUID hồ sơ và passkey URL được ghi riêng tại [AUTH account guards](AUTH-account-guards-20261204.md); query close-report của ca đã có bằng chứng UI10.

Rà liên kết bằng chứng phát hiện UI04/UI15 trùng tên JSON kết quả. Kết quả UI04 được lấy nguyên byte từ commit `c7e5b999`, kiểm lại29 test/375 assertions và lưu tên riêng `crm-ui-operational-reports-tests-20261204.json`; sửa liên kết UI04, giữ nguyên kết quả UI15. Các liên kết local của UI00–UI15 được kiểm tồn tại trước bàn giao.

Đợt chốt chuẩn hóa số tiền trên các vùng xác nhận/quỹ/hoàn tiền, trạng thái tiếng Việt, tiêu đề cài đặt và giờ nghiệp vụ trên các chứng từ còn hiển thị ISO thô. Formatter không chuyển số tiền sang float; null/chuỗi rỗng vẫn khác0đ, giữ số âm, số lớn và phần thập phân. Timestamps giữ microsecond, qua đúng ranh giới ngày theo `crm.business_timezone`. Input/payload/API/enum/mã yêu cầu không đổi. Thanh tiến trình Livewire dùng token xanh; bỏ đoạn CSS comment đã hết tác dụng. Không thêm dependency hoặc polling.

## Kiểm tra thực chạy

[Từng test và mọi lượt thử](assets/crm-ui-final-tests-20261204.json) dùng kết quả cuối theo exact test ID:

| Nhóm | Test / assertions | Kết quả |
|---|---:|---|
|Unit|1041 /3940|PASS|
|Feature UI/auth/quyền và các consumer liên quan|224 /2382|PASS|
|Native browser Core + Payments|51 /1469|PASS cuối|
|Ma trận vai trò/viewport/theme/bàn phím|1 /388|PASS|
|Đối chiếu hiệu suất cùng session driver|1 /230|PASS|

Feature chọn theo class UI, Authentication, ProfileUpdate, OperatingContext, GoldenReports, RefundCommandReview, PreviewPresentation và QuantityPresentation trên cả Core/Payments. Bao phủ binding/validation/quyền, xem trước→xác nhận, null/zero, stale/pending/replay và đọc chứng từ. Các bằng chứng UI04–UI15 trong [plan](../../PLAN_REFACTOR_GIAO_DIEN_CRM.md) giữ kiểm riêng trạng thái, số tiền lớn/âm, dữ liệu dài, hai đầu điều chuyển và các bước chốt/bàn giao. Không cộng các lượt module lịch sử thành số test duy nhất của đợt cuối.

Native browser giữ thao tác thật cho nhập→nhận kho→bán→thu/sửa thu→trả/hoàn→kiểm kê/chốt→bàn giao/chuyển sổ, báo cáo/export/checksum, quyền và mất phản hồi sau commit. Lượt51 ban đầu có46 đạt và5 error:4 ca chờ chuỗi trạng thái POSTED/REJECTED cũ; chỉ cập nhật kỳ vọng hiển thị sang nhãn tiếng Việt. Một ca hoàn tiền có click không phát request Livewire; giữ nguyên ca và chạy lại đạt, chưa quy kết nguyên nhân. Lượt nhóm hoàn tiền/sửa phiếu thu7/7 đạt; metadata giữ cả lượt lỗi và đạt. Không gọi kết quả gộp là một lượt51 sạch.

Hai lượt broad có vòng fresh/down/up schema không liên quan được dừng sau466 feature và3 concurrency đã hoàn tất; [metadata INCOMPLETE](assets/crm-ui-final-incomplete-attempts-20261204.json) ghi phạm vi và ca còn chạy. Các lượt này không được tính PASS hoặc cộng vào bảng trên. Mã giao dịch/migration/worker không đổi đã được kiểm bằng Git; kết quả concurrency lịch sử vẫn tra riêng tại [schema chung](DATABASE-single-schema-20261204.md), không gán thành một lượt concurrency mới đã hoàn tất.

PHP8.4.27, MySQL9.6.0/native FK ON và Chrome Headless Shell/ChromeDriver153. Toàn bộ fixture, session, cache và storage test dùng tài khoản/schema riêng; guard đạt và tài khoản test bị từ chối truy cập `marketcrm_dev`. Unit thời gian chạy độc lập bằng config repository, không cần database. Mailer=array; không gửi email thật.

Build staging/manifest cuối đạt (`app-CPq_q11N.css`); giữ các asset cũ khi publish để tránh khoảng trống manifest. PHPStan0, Pint toàn backend, hook155 view và22 cặp màu semantic AA đạt. OpenAPI kiểm cấu trúc/tham chiếu và đối chiếu route207/207 đạt với kết nối DB bị chặn; đây không phải full formal validator. Không đổi dependency/lockfile.

## Ảnh, bàn phím và hiệu suất

[117 ảnh và metrics](assets/crm-ui-final-review-native-20261204/screens.json), [so baseline](assets/crm-ui-final-review-native-20261204/summary.json):4 vai trò manager/leader/staff/restricted,5 trang tham chiếu,4 cỡ sáng giống UI00; thêm tối390px cho mỗi vai trò, manager320/1024 tối/2560px và2 trạng thái theo thiết bị.117 ảnh đều đạt `scrollWidth <= clientWidth`. Menu và trang403 trực tiếp đúng vai trò; Tab→skip-link→Enter đưa focus vào main; tiêu đề Giao diện và thanh tiến trình đúng theme. Các luồng dirty form/navigation/focus đã có kiểm native trong bộ Core.

Đối chiếu cùng session file: cả10 nhóm route/status không tăng query max;80 cặp giữ số hàng bảng và không tăng round-trip Livewire.12 cặp dashboard của leader/staff/restricted tăng từ9 lên10 resource; trace trình duyệt ghi font Instrument Sans500 (21652bytes) dùng cho phân cấp chữ mới, asset có tên hash trong bộ font đã khóa. Các trang còn lại không tăng resource; giữ font500 để thống nhất chữ/nhãn và dùng lại cùng URL tĩnh, không thêm thư viện hoặc API/polling. Median HTTP local ở lượt cùng session nằm trong421.46–683.45ms, ghi nhận để đối chiếu, không suy thành tuyên bố tăng tốc. Lượt117 ảnh dùng session database có thêm2–3 query trên các route cần đăng nhập và3–4 query ở login so với baseline file; giữ các số đo này riêng để thể hiện đúng chi phí cấu hình phiên thực tế.

Baseline UI00 dùng session file, còn117 ảnh nghiệm thu dùng session database đúng cấu hình CRM để giữ kiểm thu hồi phiên. [80 ảnh/metrics đối chiếu](assets/crm-ui-final-perf-file-20261204/screens.json) và [summary session file](assets/crm-ui-final-perf-file-20261204/summary.json) là lượt riêng với cùng fixture/4 vai trò/5 trang/4 kích thước sáng như UI00. [Phân tích hiệu suất](assets/crm-ui-final-performance-20261204.json) tách chi phí session khỏi query giao diện; không dùng session file để kết luận thu hồi phiên database. Không sửa cấu hình session ứng dụng.

Các lượt ma trận đầu dừng trước ảnh đầu do selector body lặp và sai chữ ký API WebDriver trong test mới. Đã kiểm native Tab/Enter độc lập với API đang cài, sửa riêng thao tác bàn phím; giữ nguyên assertion focus và toàn bộ ma trận. Metadata giữ mọi lượt lỗi và chạy lại.

CLS cao nhất ghi được là0.000348. UI00 chưa ghi CLS nên không khẳng định mức tăng/giảm so baseline. HTTP timings là quan sát local, không phải benchmark được kiểm soát. Không thêm truy vấn/polling trang trí. Các ảnh desktop/tablet/mobile được xem trực tiếp trước bàn giao; fallback lỗi và auth có bằng chứng riêng UI14 và đợt thiết kế đã chốt.

## Database nguồn và bàn giao

[Đối chiếu source](assets/crm-ui-source-final-20261204.json):118 bảng/281 dòng/29 migration,446FK/206CHECK đạt,0orphan/vi phạm. Sáu lệnh chỉ đọc `check-database`, reconcile inventory/receivables/settlement-corrections/refunds/cash đều exit0; snapshot trước/sau không đổi. So với backup trước, fingerprint dòng của `sessions` thay đổi; các bảng khác giữ nguyên. Không suy đoán nguồn gốc hoạt động phiên. Refactor không seed, migrate hoặc tạo giao dịch trên nguồn.

Theo Agent.md đã tạo [SQL mới](../../backups/database/marketcrm_dev-20261204T021637Z.sql) / [manifest](../../backups/database/marketcrm_dev-20261204T021637Z.manifest.json),468609bytes, SHA256 `2abfa5dfc3619ad728b853e08afd5639520ced13001e8c0a2eb078a2c661c2c6`. Restore vào database riêng khớp toàn bộ canonical/schema/data/constraints/objects,446FK/206CHECK đạt; nguồn không đổi khi dump và khi xác minh restore xong. Đích và credential kiểm chứng đã dọn; chỉ sau PASS mới dọn bộ SQL/manifest cũ, giữ bộ mới nhất. Bộ trước vẫn tra tại commit88f13ca.

[Xác minh dọn sandbox](assets/crm-ui-cleanup-final-20261204.json):5 nhóm thử đã xóa schema/account/credential riêng,0 schema/0 account/0 profile tạm còn lại trong phạm vi nhiệm vụ. Fingerprint nguồn sau toàn bộ kiểm thử/dọn vẫn khớp backup và checksum SQL đúng manifest.

[Hướng dẫn giao diện](../ui-guide.md) và [vận hành](../operations.md) đã cập nhật. Checklist UI45/45, checklist nghiệp vụ vẫn210/278 (CRM210/210 local, Flutter0/68). Source/checklist/bằng chứng/SQL được commit và push main theo Agent.md; SHA remote được xác minh ở cuối quy trình. Bốn file người dùng đang xóa giữ ngoài commit.

Đây là nghiệm thu local. CI tự động vẫn tạm dừng theo cấu hình workflow_dispatch; không kích hoạt run mới và không sửa kết quả CI lịch sử. Chưa triển khai hoặc kiểm production. Hoàn tác UI bằng revert commit liên quan và build lại assets theo runbook, không reset sổ giao dịch.
