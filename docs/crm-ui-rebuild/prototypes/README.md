# Bộ mẫu CRM văn phòng

Đây là năm màn HTML/CSS/JavaScript có thể chỉnh sửa, dùng fixture ngoại tuyến để review cấu trúc trước khi nhân rộng production. Hướng sáng, graphite, xanh trầm theo ba concept; tồn kho dùng quy tắc V2. Không có kết nối ứng dụng, database hoặc giao dịch.

Mở `index.html` trực tiếp trong browser. Bộ điều khiển trên cùng chuyển màn, trạng thái và sáng/tối/theo thiết bị; tất cả select và menu dùng được bằng bàn phím. Có thể giữ URL như `index.html?screen=stock&state=full&theme=light`.

| `screen` | Mẫu | Desktop | Tablet | Mobile |
|---|---|---|---|---|
| `overview` | Tổng quan, dải số, chart + queue, bảng theo sạp | [Ảnh](captures/overview-desktop-light.png) | [Ảnh](captures/overview-tablet-light.png) | [Ảnh](captures/overview-mobile-light.png) |
| `stock` | Một sản phẩm tại một sạp, tổng tồn trước phân trang | [Ảnh](captures/stock-desktop-light.png) | [Ảnh](captures/stock-tablet-light.png) | [Ảnh](captures/stock-mobile-light.png) |
| `receipt` | Chứng từ đã ghi sổ, căn cứ, phân bổ, quản lý sửa | [Ảnh](captures/receipt-desktop-light.png) | [Ảnh](captures/receipt-tablet-light.png) | [Ảnh](captures/receipt-mobile-light.png) |
| `purchase` | Form kế hoạch và hàng dự kiến, summary/gửi | [Ảnh](captures/purchase-desktop-light.png) | [Ảnh](captures/purchase-tablet-light.png) | [Ảnh](captures/purchase-mobile-light.png) |
| `approval` | Đối chiếu, bằng chứng, lý do, quyết định duyệt | [Ảnh](captures/approval-desktop-light.png) | [Ảnh](captures/approval-tablet-light.png) | [Ảnh](captures/approval-mobile-light.png) |

Mỗi màn có `full`, `loading`, `empty`, `error`, `restricted`. Kế hoạch và kiểm kê có thêm `pending` (chưa rõ kết quả) và `stale` (hồ sơ vừa thay đổi). Pending/stale không được gán cho overview, tồn kho hoặc chứng từ đã ghi sổ.

Ảnh bổ sung: [overview dark](captures/overview-desktop-dark.png), [duyệt dark](captures/approval-desktop-dark.png), [pending](captures/approval-pending-desktop-light.png), [stale](captures/approval-stale-desktop-light.png), [hai lô 100 + 100 kg trong chi tiết](captures/stock-lot-detail-desktop-light.png).

Ví dụ state đọc: [form đang tải](captures/purchase-loading-desktop-light.png), [filter tồn kho không có kết quả](captures/stock-empty-desktop-light.png), [lỗi tải chứng từ](captures/receipt-error-desktop-light.png). Skeleton bám cấu trúc từng họ màn: overview có chart/queue, stock có table, record/form/approval giữ hai vùng nội dung và quyết định.

## Tệp và phạm vi

| Tệp | Vai trò |
|---|---|
| `index.html` | Shell bản mẫu, bộ điều khiển, native dialogs, fallback không JavaScript |
| `prototype.css` | Token sáng/tối, density và responsive riêng; không import stylesheet production |
| `prototype.js` | Năm screen fixture, state chuyển tại client, giữ giá trị khi mô phỏng pending |
| `DESIGN.proposed.md` | Contract đề xuất để root review và khóa; chưa phải hệ đã nghiệm thu |
| `capture.mjs` | Capture + DOM/layout/keyboard smoke checks qua Chrome DevTools Protocol, không package ngoài |
| `captures/validation.json` | Kết quả chính xác của lần chạy gần nhất, browser và các giới hạn đã đo |

## Kiểm tra đã thực hiện

`node --check prototype.js` và `node --check capture.mjs` kiểm cú pháp. `node capture.mjs` dùng Chrome headless binary đã có ở `.runtime/browsers/153.0.8010.52/` hoặc `CHROME_PATH`, mở `file://` vào prototype, tạo profile tạm rồi xóa sau chạy. Không khởi động application server hoặc đọc DB.

Ma trận 96 render gồm: 29 tổ hợp screen/state × 3 viewport (1440×900, 768×1024, 390×844); năm màn dark desktop; system-light/system-dark mobile; laptop 1280×800 và wide 2560×1440. Mỗi render kiểm một H1, không tràn body/main, không metric bị clip, control có label, table có caption. Horizontal scroll bên trong table được chấp nhận và ghi lại. 23 PNG gồm full desktop viewport, full-height tablet/mobile và ví dụ bổ sung.

Smoke checks riêng: mở hai-lô stock dialog; Escape đóng; mobile menu focus đi vào, Escape đóng và trả trigger; gửi form chuyển pending và khóa form/action, giữ ghi chú; reload với script disabled vẫn đọc được overview/table; runtime không exception và không có network request ngoài `file:`/`data:`.

Hallmark `sloplint.mjs ... --genre modern-minimal --scope app --render`: **static clean, 0 FAIL/REFLEX/WARN**. Render tier của Hallmark không chạy vì thiếu `puppeteer-core`; kiểm render/capture ở đây dùng CDP script riêng, không ghi là Hallmark render PASS. Palette được tính tương phản trong `DESIGN.proposed.md`; chưa phải audit WCAG đầy đủ.

## Giới hạn cần hiểu khi review

Các filter minh họa vị trí/kiểu control, không lọc dữ liệu backend. Chỉ “Chi tiết” Bắp cải có ví dụ hai lô; các đích khác mở annotation rõ ràng. Không có upload thật, export, sort, bulk action, phân quyền hoặc request key thật. Primary trên kế hoạch/duyệt chỉ vào pending; không có toast thành công giả. `stale` tải lại fixture, không resolve concurrency của domain.

Số fixture và metadata chỉ để kiểm cấu trúc, không chứng minh số kinh doanh. Text “chưa xác định” khác với 0. Giá trị form được giữ trong bộ nhớ qua preview state/theme/menu; reload reset. Tổng dòng và summary đang là fixture cố định, không phải máy tính kế hoạch. Dirty guard, lỗi server, idempotency, quyền, private evidence, zoom 200%, screen reader, soft keyboard và IME phải được xác nhận trong production có binding thật.

Font không lấy từ CDN. Capture dùng system fallback; cần kiểm self-host Instrument Sans trong ứng dụng thật. Nhãn và controls của workbench ở ngoài màn sản phẩm, không đưa vào layout production. Không có ảnh PII hoặc hồ sơ thật.
