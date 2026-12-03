<!-- Checkpoint cuối: full Core881/10247 và G-KHO đã DAT local; xem B12-warehouse-acceptance-20261203.md. Các số đo/lượt riêng bên dưới giữ đúng thời điểm thực hiện. -->
# B12 — Đo API nghiệp vụ sau restore

Ngày03/12/2026, working tree dựa trên `1baba35`. Đây là phép đo local PHP8.4.27/MySQL9.6.0 native FK ON, schema core. Căn cứ [backup/restore đã đạt](B12-backup-restore-20261203.md), UUID `f5a0328c-99fa-4a66-80fe-f46148c31742`.

## Điều kiện và cách đo

Chỉ chạy sau JSON `verify` PASS/exit0 và marker `VERIFIED` cùng UUID. Proof SHA256 `4d264a74d7b8f3ab50fc713166af152443ef1029941b8fb5e0a4c92974668c76`. Kết nối bị chặn nếu không đúng account/schema `marketcrm_b12_restore_test`; dữ liệu dev không tham gia phép đo.

Từ19:12:39,007696Z đến19:12:44,070280Z ngày02/12 UTC, chạy190 GET qua HTTP Kernel thật với bearer/device đã khôi phục:6 loại chứng từ, mỗi loại10 lần có quyền và10 lần không có quyền;7 ảnh, mỗi ảnh10 lần có quyền. Sáu chứng từ là SALE, RETURN, GOODS_RECEIPT, STOCK_COUNT, WASTE, CONDITION. Đọc đủ response body, kể cả stream ảnh, và gọi kernel terminate; không ghi token/body/query/UUID vào kết quả đo.

Tổng190/190 đúng trạng thái:130 HTTP200,60 HTTP403. Đo bằng `hrtime`, lấy10 mẫu/endpoint; median là trung bình mẫu5–6, p95 nearest-rank ở mẫu10 nên bằng max. Không suy p95 toàn bộ request từ trung bình các p95 endpoint.

| Nhóm | Endpoint / request | Khoảng median từng endpoint | Khoảng p95 từng endpoint | Max |
|---|---:|---:|---:|---:|
| Đọc chứng từ có quyền | 6 /60 | 24,661–39,371ms | 40,686–286,492ms | 286,492ms |
| Chứng từ bị từ chối | 6 /60 | 14,401–18,649ms | 29,150–62,199ms | 62,199ms |
| Đọc ảnh có quyền | 7 /70 | 14,414–18,563ms | 19,278–57,089ms | 57,089ms |

MutationGuard so toàn bộ88 bảng trước/sau:0 insert,0 delete,4 update chỉ các cột sử dụng token/device đúng actor và trong khoảng đo. Chứng từ, ledger, balance, snapshot, giá, audit và request-result không thay đổi. Việc đo diễn ra sau mốc verify cuối, vì vậy timestamps xác thực tại target mới hơn canonical đã xác minh; các file proof/bundle giữ nguyên.

## Artifact và giới hạn

Raw local `.runtime/b12-api-performance.json`, SHA256 `79e90be520e7406ffb09d6b73a61f5e678c30ec7be4f3167be2ce8dd5d7e4fc5`; summary `.runtime/b12-api-performance-summary.json`. Helper gốc có nhãn tải song song gồm browser; nhãn đó được hiệu chỉnh trong summary: thực tế chỉ Core và CoreConcurrency còn chạy trên schema khác, browser đã kết thúc19:09:03Z. Giữ raw và số đo nguyên vẹn.

Đây là thời gian xử lý in-process, gồm middleware/auth, controller, đọc body và terminate; không gồm TCP, tải trên thiết bị hay thời gian thao tác người dùng. Chỉ đo GET nghiệp vụ, không gọi đây là độ trễ chốt đơn. [Full Dusk27/773 và số đo CRM/Livewire](B12-browser-20261203.md) bổ sung bằng chứng ghi nghiệp vụ/UI. Các số liệu độc lập về báo cáo/golden và fixture được ghi ở [B11](B11-costs-reports-20261202.md) và [restore](B12-backup-restore-20261203.md).

Mục tiêu khoảng2 giây của plan vẫn cần đo trên dữ liệu/thiết bị pilot. Bằng chứng này không tự đóng G-KHO; CoreConcurrency72/2191 đã đạt, full Core881 vẫn đang chạy.

## Đối chiếu nguồn sau khi công bố bằng chứng

Sau khi docs/ảnh và test harness thay đổi, đối chiếu read-only lúc19:37:19Z xác nhận759 file ứng dụng/runtime/contract khớp archive f5a:759không đổi,0thêm/0xóa/0sửa. Bao gồm app,bootstrap,config,database,resources,routes,8file Support/Backup của verifier,entrypoint/locks/vite,scripts/schema,workflow vàOpenAPI. Inventory hai phía SHA256 `a9651d604ef87075671ade15e1dadf9dae964be69a86a2f39da0eb7d1dc7582d`; proof local `.runtime/b12-f5a-runtime-compare-20261203.json`, SHA `15f8d581d27ed2db10c7d913d633f26e726fd2011ce896f3687d5e7a12b2bc9d`.

Checksum ZIP được kiểm trước/sau, không extract hoặc ghi đè workspace, không truy cập DB. Đây là đối chiếu có phạm vi của code runtime; full source fingerprint vẫn bao gồm docs/tests và đã đổi. CLI restore tiếp tục yêu cầu đúng toàn bộ source archive, không dùng phép so sánh này để bỏ qua guard.
