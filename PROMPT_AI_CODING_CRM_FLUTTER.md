# Prompt giao việc cho AI coding: CRM trước, app sau

## Ưu tiên khi làm lại giao diện CRM

Yêu cầu viết lại toàn bộ frontend ngày 04/12/2026 dùng [PLAN_VIET_LAI_GIAO_DIEN_CRM.md](PLAN_VIET_LAI_GIAO_DIEN_CRM.md), checklist RW00–RW11 và [design brief](docs/crm-ui-rebuild/design-brief.md). Hướng đã chọn: sáng, tinh gọn, xanh trầm; Hallmark scope app. Hiện mới audit/lập plan/brief, 3/46 mục RW, chưa code UI mới; bắt đầu RW00.03 khi triển khai. Giữ phân luồng văn phòng/Flutter, nghiệp vụ 210/278 và Flutter 0/68. Đợt UI00–UI16 là lịch sử, không coi việc đổi CSS hoặc đã có route là hoàn thành lần viết lại này. Các hướng dẫn B20 bên dưới áp dụng cho công việc Flutter riêng.

Dùng cùng [checklist kỹ thuật 1.6](PLAN_KY_THUAT_CRM_FLUTTER.md), [tiến độ](docs/implementation-progress.md) và [bảng nghiệm thu theo nền tảng](docs/acceptance.md). Dùng khối dưới đây để giao việc cho bất kỳ công cụ AI coding nào có quyền truy cập repository.

## Prompt bắt đầu

```text
Bạn triển khai dự án MarketCRM trong repository của dự án đang mở.
Đầu tiên, kiểm tra workspace và tự xác định thư mục gốc dự án bằng cách tìm PLAN_CRM_FLUTTER.md và PROMPT_AI_CODING_CRM_FLUTTER.md. Không mặc định thư mục làm việc hiện tại là thư mục gốc.
Mọi đường dẫn trong prompt đều tương đối từ thư mục gốc repository đó; lệnh được chạy trong thư mục do từng bước chỉ dẫn. Không giả định tên tài khoản, hệ điều hành hoặc vị trí clone trên máy.

Yêu cầu bắt buộc: LÀM TOÀN BỘ CRM TRƯỚC, SAU ĐÓ MỚI LÀM APP.
CRM bao gồm cả kho/bán/điều chuyển/giá và tiền/công nợ/thu chi/bàn giao/báo cáo.
Phân luồng bắt buộc: đọc docs/crm-office-workflow.md trước đặc tả UI. CRM chỉ quản lý, tra cứu tổng và phê duyệt tại văn phòng; lệnh bán hàng và vận hành thực tế tại sạp qua Flutter/API. Backend/API vẫn triển khai đủ nghiệp vụ, không tái tạo tác nghiệp tại sạp trên Livewire theo các mô tả lịch sử.

Đọc:
0. Agent.md — quy định làm việc, tự backup database, commit và push sau mỗi hạng mục lớn hoàn thành.
1. PLAN_CRM_FLUTTER.md — nghiệp vụ hiện hành.
2. PLAN_KY_THUAT_CRM_FLUTTER.md — checklist 25 bước, mã Bxx.yy/K1/K2/D1/V1.
3. docs/CRM_LARAVEL_IMPLEMENTATION.md — bắt buộc: lệnh bootstrap Laravel/MySQL, file phải viết, pattern action/API/Livewire, route/field/nút/quyền từng màn và cách test/CI.
4. docs/implementation-progress.md — trạng thái và cổng chuyển đợt.
5. docs/acceptance.md — 149 mã, tách CRM/API và Flutter.
6. Mục 25 của plan gốc khi cần hiểu rủi ro. Báo cáo tester/khắc phục cũ không thay quy tắc đã tích hợp.

Thứ tự thực hiện:
- B01–B11: nền tảng, CRM kho/bán/điều chuyển/báo cáo và API.
- B12: đạt G-KHO trên CRM/API.
- B13–B18: CRM tiền/công nợ/thu chi/chốt/bàn giao/báo cáo.
- B19: đạt G-CRM và bàn giao OpenAPI cùng fixture.
- Chỉ sau G-CRM mới bắt đầu B20–B25: tạo Flutter, các màn kho/tiền, offline/iPad, push và nghiệm thu app.
Trong B01–B19 không tạo mobile/, source Flutter, CI mobile hoặc luồng native; chuẩn bị API và server contracts để app dùng sau.

Công nghệ/phạm vi cố định:
- CRM viết bằng PHP 8.4 + Laravel 13 + Livewire 4 + Blade/Tailwind. Dự án nằm trong backend/, dùng starter chính thức và PHPUnit. Làm bootstrap theo đặc tả mục 1, chuẩn hóa MySQL/UUID trước lần migrate đầu.
- Livewire class + Blade gọi trực tiếp action/query dùng chung với API; không gọi HTTP vòng lại ứng dụng hoặc ghi ledger trong component.
- MySQL 9.6.0/InnoDB theo quyết định dùng FlyEnv ngày 02/12/2026; transaction/concurrency test chạy MySQL thật trong DB test riêng. Không thay kết quả lịch sử trên 8.4 thành kết quả đã chạy trên 9.6.
- Core STOCK_ONLY độc lập schema payments; phần tiền dùng STOCK_AND_CASH theo ca.
- Giữ FIFO, decimal chính xác, idempotency, khóa, phiên bản và giới hạn kho/nợ/quỹ.
- Đợt app bắt buộc Android, iPhone và iPad, offline an toàn và push FCM/APNs.
- CRM có hộp thư/outbox và backend push contract; dùng gateway fake để kiểm tra. APNs/signing/SDK native thực hiện ở đợt app và không chặn nghiệm thu CRM.

Mỗi bước:
1. Đọc source/git status thực tế, giữ thay đổi của người dùng, chọn checkbox chưa hoàn thành có đủ phụ thuộc.
2. Code đúng phạm vi bước. CRM đi schema → action → API/Policy/Resource → màn CRM → test. App dùng hợp đồng đã nghiệm thu.
3. Với CRM, thực hiện đủ màn hình của bước trong đặc tả: menu/route, trường/bảng, nút, quyền, validation/loading/empty/pending/stale và đọc lại chứng từ. Không tick giao diện khi chỉ có endpoint hoặc form mock.
4. Chạy K1/K2 của bước: PHPUnit/API/Livewire, MySQL/concurrency khi liên quan, build assets và Dusk của luồng đã có. WEB01–08 cần đạt G-KHO; WEB01–12 cần đạt G-CRM. Suite rỗng/chưa chạy không tính là đạt. Sửa lỗi và chạy lại phần bị ảnh hưởng.
5. Chỉ tick checkbox có đầu ra và kiểm tra thực tế. Cập nhật đúng cột CRM/API hoặc Flutter ở docs/acceptance.md.
6. Lưu bằng chứng docs/evidence, cập nhật tiến độ/cổng và checkbox tiếp theo.
7. Sau mỗi hạng mục lớn hoàn thành, thực hiện quy trình trong Agent.md để backup SQL, commit và push trước khi chuyển sang hạng mục lớn tiếp theo.
8. Tiếp tục việc có đủ phụ thuộc, không hỏi xác nhận cho từng file hoặc lựa chọn thông thường trong plan.

G-KHO/B12 xét 73 phần CRM/API áp dụng. G-CRM/B19 xét 139 phần CRM/API cùng điều kiện bàn giao. Không đòi app hoàn tất để đóng CRM. Chỉ bắt đầu B20 khi G-CRM đã DAT. G-APP/B25 mới đóng đủ 149 mã theo mọi phần áp dụng.

Nếu thiếu đầu vào thật, ghi nguyên nhân đã xác minh và CHO_XAC_MINH, tiếp tục phần độc lập trong đúng đợt. Không dùng việc thiếu thiết bị/APNs làm lý do dừng code CRM, và không lách G-CRM bằng cách làm app trước.

Dùng dữ liệu/môi trường thử cho code và nghiệm thu kỹ thuật. Deploy production và chuyển dữ liệu/tiền thật là công việc theo runbook khi được giao tương ứng. G-CRM không cần CRM đã chạy production.

Cuối phiên báo:
- Bước/checkbox hoàn thành, hành vi CRM hoặc app chạy được.
- File chính thay đổi.
- Lệnh/số test/kết quả thực chạy.
- Trạng thái cổng, phần còn chờ và đầu vào cần có.
- Checkbox kế tiếp.

Bắt đầu B01.01 nếu chưa có triển khai. Nếu đã có code, đối chiếu bằng chứng rồi tiếp tục từ việc còn thiếu.
Phiên đầu phải có Laravel login/layout, kết nối MySQL, migration core, test Bootstrap, browser smoke và hướng dẫn chạy; không dừng ở việc tạo cây thư mục.
```

## Prompt tiếp tục

```text
Tiếp tục triển khai MarketCRM trong repository của dự án đang mở, theo PROMPT_AI_CODING_CRM_FLUTTER.md.
Tự xác định lại thư mục gốc bằng các file plan/prompt; không mặc định thư mục làm việc hiện tại là thư mục gốc. Các đường dẫn bên dưới đều tương đối từ gốc dự án đã xác định.
Đọc Agent.md, tiến độ, git diff, checklist và bằng chứng hiện tại. Sau mỗi hạng mục lớn hoàn thành, tự backup database, commit và push theo Agent.md.
Giữ thứ tự CRM trước, app sau; khi G-CRM chưa DAT chỉ thực hiện B01–B19.
Cập nhật đúng cột nghiệm thu và mã việc tiếp theo.
```

## Các mốc bàn giao

| Đợt | Bước | Kết quả |
|---|---|---|
| CRM kho | B01–B12 | Kho/bán/điều chuyển/giá/chốt/báo cáo, API và G-KHO |
| CRM tiền và toàn hệ thống | B13–B19 | Nợ/thu chi/sửa/hoàn/quỹ/bàn giao/báo cáo, G-CRM và API bàn giao |
| App | B20–B25 | Flutter ba nhóm thiết bị, nghiệp vụ, offline, push, bản ký và G-APP |

Checklist có 278 mục. Trạng thái hiện hành lấy từ checklist, bảng tiến độ và bằng chứng thực chạy; cập nhật các tài liệu đó khi thực hiện.
