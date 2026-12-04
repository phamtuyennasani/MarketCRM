# Prompt giao việc cho AI coding: CRM trước, app sau

## Ưu tiên khi làm lại giao diện CRM

**Trả hàng tại quầy:** đọc [docs/crm-counter-returns.md](docs/crm-counter-returns.md). Nhân viên có quyền tại sạp bán gốc nhận sản phẩm/kg, xác nhận phần hoàn tiền F/giảm nợ C theo căn cứ và xử lý ngay trên Flutter, không chờ Admin duyệt thông thường. CRM đọc/đối soát/audit; sửa sai quản lý là nghiệp vụ riêng, không mở POS/chi tiền mặt trên CRM. Giữ nợ cộng dồn, không tự cấn nợ trước, chia tỷ lệ hoặc phân bổ lần thu theo từng đơn; giữ proof/giới hạn/quỹ/version/idempotency. Hồ sơ pending cũ phải đối chiếu chuyển tiếp, không tự approve/post/chi. Đây là thiết kế chưa nghiệm thu runtime, không đổi tick/bằng chứng lịch sử.

**Phạm vi mới nhất:** đọc [docs/crm-independent-sites.md](docs/crm-independent-sites.md) trước mọi mô tả cũ. Mỗi sạp nhập/tồn/bán riêng; bỏ điều chuyển hàng, trả nguồn, bù và TRANSIT trên CRM/Admin, API, Flutter lẫn tác vụ nền, kể cả Admin CLOSE phần trả dư và APPLY chuỗi bù. Catalogue sản phẩm/NCC có thể chung; phiếu nhập/lô/tồn và FIFO chỉ thuộc sạp sở hữu. Không dùng hai phiếu điều chỉnh, nhập giả hoặc đổi sạp lô/chứng từ để thay điều chuyển. Đây là cập nhật phạm vi, chưa triển khai/kiểm chứng runtime hoặc khảo sát dữ liệu cũ.

**Phạm vi Admin còn áp dụng:** đọc [docs/crm-admin-scope.md](docs/crm-admin-scope.md). Người dùng cho phép Admin nhập kho trực tiếp và điều chỉnh tồn bằng phiếu có lịch sử/ghi chú, quản lý giá vốn/giá bán dự kiến theo từng sản phẩm/lô; mỗi nhân viên/trưởng sạp thuộc một sạp hiện hành. CRM quản lý sạp, sản phẩm/NCC/nhân viên/khách sỉ, thống kê sản phẩm/đơn/dòng tiền và sổ công nợ. Các yêu cầu mới chưa được nghiệm thu; không áp lại guard cấm nhận hàng chung của đợt trước.

Yêu cầu viết lại toàn bộ frontend ngày 04/12/2026 dùng [PLAN_VIET_LAI_GIAO_DIEN_CRM.md](PLAN_VIET_LAI_GIAO_DIEN_CRM.md), checklist RW00–RW11 và [design brief](docs/crm-ui-rebuild/design-brief.md). Hướng đã chọn: sáng, tinh gọn, xanh trầm; Hallmark scope app. Baseline lịch sử đã commit: **13/46 RW**, gồm foundation và pilot tồn gộp; các thay đổi UI đang dở trong worktree chưa được tính hoàn tất. Người dùng chuyển ưu tiên sang rà soát phạm vi **CRM quản lý**; không tự tiếp tục đợt UI đã dừng chỉ vì prompt này còn liệt kê việc tiếp theo. B **210/278**, Flutter **0/68** cũng là baseline phạm vi cũ, không tính lại mẫu số hoặc mức hoàn tất cho yêu cầu mới. UI00–UI16 là lịch sử; các hướng dẫn B20 bên dưới áp dụng cho công việc Flutter riêng.

Dùng cùng [checklist kỹ thuật 1.6](PLAN_KY_THUAT_CRM_FLUTTER.md), [tiến độ](docs/implementation-progress.md) và [bảng nghiệm thu theo nền tảng](docs/acceptance.md). Dùng khối dưới đây để giao việc cho bất kỳ công cụ AI coding nào có quyền truy cập repository.

## Prompt bắt đầu

```text
Bạn triển khai dự án MarketCRM trong repository của dự án đang mở.
Đầu tiên, kiểm tra workspace và tự xác định thư mục gốc dự án bằng cách tìm PLAN_CRM_FLUTTER.md và PROMPT_AI_CODING_CRM_FLUTTER.md. Không mặc định thư mục làm việc hiện tại là thư mục gốc.
Mọi đường dẫn trong prompt đều tương đối từ thư mục gốc repository đó; lệnh được chạy trong thư mục do từng bước chỉ dẫn. Không giả định tên tài khoản, hệ điều hành hoặc vị trí clone trên máy.

Yêu cầu bắt buộc: LÀM TOÀN BỘ CRM TRƯỚC, SAU ĐÓ MỚI LÀM APP.
“CRM trước” nghĩa là web quản lý cùng backend/API đủ nghiệp vụ còn áp dụng về kho từng sạp, bán, tiền, công nợ và báo cáo; không có web POS. “App sau” triển khai giao diện tại chính sạp theo hợp đồng API đã kiểm.
Phân luồng bắt buộc: đọc docs/crm-counter-returns.md, docs/crm-independent-sites.md, docs/crm-admin-scope.md và docs/crm-office-workflow.md trước đặc tả UI. Sạp độc lập ưu tiên hơn các mô tả điều chuyển cũ. Admin được nhập kho trực tiếp và điều chỉnh tồn qua chứng từ quản lý trên CRM; nhân viên có một sạp, không dùng form Admin. Bán/thu khách/chi hoàn/mở-chốt ca vẫn qua Flutter/API. Nhân viên có quyền nhận trả và xác nhận F/C có căn cứ, giảm nợ/hoàn ngay tại sạp bán gốc, không có bước/hàng chờ Admin duyệt trả thông thường. CRM đọc/audit và giữ sửa sai quản lý theo quyền riêng. Không đổi nợ cộng dồn sang cấn nợ trước, chia tỷ lệ hoặc tự phân bổ thu theo đơn; giữ proof, hạn mức, ca/quỹ/version/idempotency. Pending cũ không tự approve/post/chi. Kiểm chống nhận trùng CRM–Flutter, ledger/history, ghi chú điều chỉnh bắt buộc.
Không có điều chuyển hàng/trả nguồn/bù/TRANSIT trên mọi kênh, kể cả Admin CLOSE/APPLY; khi triển khai phải chặn mọi đường ghi web/API/Flutter/tác vụ nền, URL/snapshot/token/nháp/retry cũ. Không hướng dẫn dùng Flutter cho tính năng đã bỏ. Catalogue sản phẩm/NCC chung không chia sẻ tồn: mỗi phiếu nhập/lô/FIFO gắn một sạp; không lấy tồn sạp khác hoặc giả lập chuyển bằng hai phiếu điều chỉnh/nhập giả/đổi sạp chứng từ.
Nếu có dữ liệu điều chuyển/TRANSIT/reservation cũ, bảo toàn chứng từ/ledger/lô/giá/snapshot và liên kết để tra cứu trong quyền. Chưa có kết luận database có hay không có dữ liệu này; không tự zero, close/cancel, xóa hoặc áp bù. Khảo sát và phương án chuyển tiếp riêng trước rollout; cập nhật plan không chứng minh runtime đã chặn.

Đọc:
0. Agent.md — quy định làm việc, tự backup database, commit và push sau mỗi hạng mục lớn hoàn thành.
0a. docs/crm-independent-sites.md — phạm vi sạp độc lập và retirement điều chuyển; ưu tiên hơn các danh sách endpoint/UI/mốc cũ.
0b. docs/crm-counter-returns.md — trả hàng/tài chính ngay tại sạp trên Flutter không gate Admin; giữ quy tắc tiền và audit hồ sơ cũ.
1. PLAN_CRM_FLUTTER.md — nghiệp vụ hiện hành.
2. PLAN_KY_THUAT_CRM_FLUTTER.md — checklist 25 bước, mã Bxx.yy/K1/K2/D1/V1.
3. docs/CRM_LARAVEL_IMPLEMENTATION.md — bắt buộc: lệnh bootstrap Laravel/MySQL, file phải viết, pattern action/API/Livewire, route/field/nút/quyền từng màn và cách test/CI.
4. docs/implementation-progress.md — trạng thái và cổng chuyển đợt.
5. docs/acceptance.md — giữ 149 mã lịch sử và overlay mã retire toàn phần/phần ghép; bằng chứng tách web tra cứu, web quyết định quản lý, action/API tại sạp và Flutter/thiết bị.
6. Mục 25 của plan gốc khi cần hiểu rủi ro. Báo cáo tester/khắc phục cũ không thay quy tắc đã tích hợp.

Thứ tự thực hiện:
- B01–B11: nền tảng, CRM quản lý kho/kế hoạch/giá/đối soát còn áp dụng/báo cáo và API nhập NCC/bán tại chính sạp; không triển khai lại điều chuyển của checklist cũ.
- B12: đạt G-KHO trên CRM/API.
- B13–B18: CRM nợ đầu, sửa sai/phê duyệt quản lý còn áp dụng, tra cứu/audit trả hàng và báo cáo; API xác nhận tài chính trả tại quầy không gate Admin, thu/chi/đếm/chốt/bàn giao.
- B19: đạt G-CRM và bàn giao OpenAPI cùng fixture.
- Chỉ sau G-CRM mới bắt đầu B20–B25: tạo Flutter, các màn kho/tiền, offline/iPad, push và nghiệm thu app.
Đây là khung bước lịch sử để định vị công việc, không yêu cầu làm lại bước đã hoàn thành hoặc các test/ID/checkbox điều chuyển đã retire. Cổng hiện hành áp dụng overlay và yêu cầu mới; không dùng DAT lịch sử để tự công bố phạm vi mới đã đạt.
Trong B01–B19 không tạo mobile/, source Flutter, CI mobile hoặc luồng native; chuẩn bị API và server contracts để app dùng sau.

Công nghệ/phạm vi cố định:
- CRM viết bằng PHP 8.4 + Laravel 13 + Livewire 4 + Blade/Tailwind. Dự án nằm trong backend/, dùng starter chính thức và PHPUnit. Làm bootstrap theo đặc tả mục 1, chuẩn hóa MySQL/UUID trước lần migrate đầu.
- Livewire class + Blade gọi query/action quản lý trong ma trận, gồm nhập kho/điều chỉnh tồn Admin; không gọi HTTP vòng lại ứng dụng hoặc ghi ledger trong component. Kiểm actor/action từng lệnh, snapshot và retry; không chặn blanket ReceiveGoods cũng không mở các lệnh POS cho nhân viên. API giữ quyền thiết bị và phân công một sạp.
- MySQL 9.6.0/InnoDB theo quyết định dùng FlyEnv ngày 02/12/2026; transaction/concurrency test chạy MySQL thật trong DB test riêng. Không thay kết quả lịch sử trên 8.4 thành kết quả đã chạy trên 9.6.
- Một schema đầy đủ hiện hành; STOCK_ONLY và STOCK_AND_CASH là mode nghiệp vụ của ca, không là selector core/full. Schema core riêng chỉ thuộc fixture nâng cấp và bằng chứng lịch sử; không tạo lại hai cấu hình database.
- Giữ FIFO chỉ trong sạp sở hữu, decimal chính xác, idempotency, khóa, phiên bản và giới hạn kho/nợ/quỹ; thống kê nhiều sạp của Admin không tạo quyền dùng tồn chéo sạp.
- Đợt app bắt buộc Android, iPhone và iPad, offline an toàn và push FCM/APNs.
- CRM có hộp thư/outbox và backend push contract; dùng gateway fake để kiểm tra. APNs/signing/SDK native thực hiện ở đợt app và không chặn nghiệm thu CRM.

Mỗi bước:
1. Đọc source/git status thực tế, giữ thay đổi của người dùng, đối chiếu overlay rồi chọn công việc còn áp dụng có đủ phụ thuộc. Không tick, bỏ tick, đổi số hoặc tái tạo checkbox/ID/test điều chuyển chỉ để khớp baseline.
2. Code đúng phạm vi được giao. Ghi rõ actor/kênh/sạp nguồn/quyền/trạng thái/lệnh và bằng chứng trước khi nối UI. Backend đi schema → action → API/Policy/Resource → test; web chỉ nối query và quyết định quản lý, app dùng hợp đồng đã nghiệm thu.
3. Với CRM, thực hiện đủ màn tra cứu và biểu mẫu quản lý được phép, gồm Admin tạo/xác nhận phiếu nhập và điều chỉnh tồn có lịch sử; không tạo web bán/thu khách/chi hoàn hoặc duyệt trả thông thường. Trả hàng chỉ đọc kết quả/nguồn/lần chi/audit, tách sửa sai quản lý theo quyền. Kiểm menu/route, trường/bảng, nút, quyền, validation/loading/empty/pending/stale và đọc lại chứng từ. Trang chỉ đọc vẫn là đầu ra hợp lệ với nghiệp vụ Flutter khác; không tick UI khi mới có endpoint/mock hoặc chưa kiểm ngoại lệ Admin mới.
4. Chạy kiểm tra phù hợp thay đổi: tài liệu kiểm tính nhất quán/link/IDs/diff; code chạy K1/K2 PHPUnit/API/Livewire, MySQL/concurrency khi liên quan, build và Dusk của luồng còn áp dụng đã nối. WEB01–08/WEB01–12 theo overlay/ma trận hiện hành; web POS, gate Admin trả thông thường và test điều chuyển cũ là lịch sử, không phục hồi tính năng để làm chúng PASS. Kiểm mới cho nhân viên xác nhận F/C/giảm nợ/hoàn tại sạp gốc không gate Admin, giới hạn server và CRM chỉ đọc/audit; hồ sơ pending cũ không tự duyệt/chi. Kiểm từ chối ghi điều chuyển ở mọi kênh, bảo toàn lịch sử nếu có, quyền một sạp và hồi quy nghiệp vụ còn áp dụng. Suite rỗng/chưa chạy không tính đạt.
5. Chỉ tick công việc còn áp dụng có đầu ra và kiểm tra thực tế. Giữ 149 dòng/status/evidence lịch sử ở docs/acceptance.md; bổ sung bằng chứng mới đúng kênh và overlay, không đổi trạng thái mã retire thành DAT/KAD để tuyên bố hoàn tất.
6. Lưu bằng chứng docs/evidence, cập nhật tiến độ/cổng và checkbox tiếp theo.
7. Sau mỗi hạng mục lớn hoàn thành, cập nhật checklist/tiến độ, commit và push theo Agent.md. Chỉ backup SQL và dọn bộ cũ khi database nguồn thực sự thay đổi; không gọi/ghi database chỉ để kiểm tài liệu.
8. Tiếp tục việc có đủ phụ thuộc, không hỏi xác nhận cho từng file hoặc lựa chọn thông thường trong plan.

73 phần G-KHO/B12, 139 phần G-CRM/B19 và bộ 149 mã G-APP/B25 là baseline nghiệm thu lịch sử, không phải mẫu số active sau khi bỏ điều chuyển. Giữ số liệu/bằng chứng cũ, áp dụng overlay của docs/acceptance.md và yêu cầu Admin/sạp độc lập mới để xác định phần phải kiểm. Gate/pilot hiện hành không yêu cầu điều chuyển/trả nguồn/bù/TRANSIT hoặc Admin CLOSE/APPLY; cần bằng chứng retirement và phần còn áp dụng. Không đòi app hoàn tất để đóng CRM; chỉ bắt đầu B20 sau khi điều kiện CRM/API còn áp dụng đã được xác minh. Flutter/thiết bị cần bằng chứng riêng, không tự đạt từ DAT CRM lịch sử.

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
Đọc yêu cầu mới nhất, Agent.md, docs/crm-counter-returns.md, docs/crm-independent-sites.md, docs/crm-admin-scope.md, docs/crm-office-workflow.md, overlay docs/acceptance.md, tiến độ, git diff, checklist và bằng chứng hiện tại. Không tự khôi phục công việc đã dừng, gate Admin trả hàng thông thường hoặc test/ID/checkbox điều chuyển đã retire; giữ nguyên các số đếm lịch sử. Nhân viên có quyền xác nhận F/C có căn cứ và hoàn/giảm nợ ngay trên Flutter tại sạp gốc, CRM đọc/audit và giữ sửa sai quản lý riêng; hồ sơ chờ cũ không tự approve/post/chi. Mọi ghi điều chuyển/Admin CLOSE/APPLY phải ngừng ở mọi kênh khi triển khai; lịch sử nếu có không tự zero/close/xóa. Sau mỗi hạng mục lớn hoàn thành, cập nhật checklist/tiến độ, commit và push; chỉ backup database nếu nguồn có thay đổi theo Agent.md.
Giữ thứ tự CRM trước, app sau; khi G-CRM chưa DAT chỉ thực hiện B01–B19.
Cập nhật đúng cột nghiệm thu và mã việc tiếp theo.
```

## Các mốc bàn giao

| Đợt | Bước | Kết quả |
|---|---|---|
| CRM quản lý kho và API | B01–B12 | Web kế hoạch/nhập Admin/điều chỉnh/tồn/giá/duyệt/báo cáo còn áp dụng; API nhận NCC/bán/kiểm kê/chốt tại chính sạp, retirement điều chuyển và G-KHO theo overlay |
| CRM quản lý tiền và API | B13–B19 | Web nợ đầu/sửa sai quản lý/đối soát/audit/báo cáo; API trả hàng/xác nhận F/C/giảm nợ/hoàn tại sạp gốc không gate Admin, thu/chi/quỹ/bàn giao; G-CRM và hợp đồng bàn giao |
| App | B20–B25 | Flutter ba nhóm thiết bị, nghiệp vụ, offline, push, bản ký và G-APP |

278 mục B và 46 mục RW là mẫu số baseline lịch sử, không tính lại sau quyết định mới. Trạng thái lịch sử lấy từ checklist/tiến độ/bằng chứng; công việc và gate hiện hành phải đối chiếu overlay sạp độc lập. Không phục hồi điều chuyển hoặc sửa số ID/checkbox để giữ mẫu số cũ; cập nhật bằng chứng yêu cầu mới khi có kết quả thực chạy.
