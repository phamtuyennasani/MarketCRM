# Prompt giao việc MarketCRM — Laravel · Vue.js · Flutter

## Phạm vi hiện hành

Đọc [kiến trúc đích](docs/architecture-laravel-vue-flutter.md) trước các lệnh bootstrap hoặc kết quả lịch sử. **Backend Laravel · CRM Vue.js · app Flutter** đã được xác nhận. Livewire/Blade/Flux hiện có là baseline để kiểm và chuyển tiếp, không phải frontend đích. Hướng sáng, tinh gọn, xanh trầm và demo cũ chỉ là tham chiếu chờ rà soát thiết kế Vue.

**Trả hàng/hoàn tiền — CHO_KH_CHOT:** toàn bộ luồng, actor/kênh/duyệt, trả một phần, cách tính tiền hoàn/giảm nợ và thời điểm kho–tiền–nợ đều chờ KH xác nhận. Phương án Admin duyệt và nhân viên xử lý ngay từng được đề xuất đều không là mặc định. Không code/rollout/migrate luồng này hoặc tự duyệt/chi hồ sơ cũ. Xem [trạng thái trả/hoàn](docs/crm-counter-returns.md).

Yêu cầu hiện tại là cập nhật plan. Không tự cài Vue, sửa source UI đang dở hoặc đổi database trong hạng mục tài liệu. Khi được giao triển khai, dùng khối sau cùng yêu cầu cụ thể của phiên đó.

## Prompt triển khai sau khi phạm vi được giao

```text
Làm việc trong repository MarketCRM hiện tại. Xác định gốc bằng Git và các file plan, đọc Agent.md và git status/diff; giữ thay đổi ngoài phạm vi của người dùng. Không reset, force-push hoặc stage lẫn source đang dở.

Căn cứ theo thứ tự:
1. Yêu cầu mới nhất của người dùng và Agent.md.
2. docs/architecture-laravel-vue-flutter.md; docs/crm-counter-returns.md.
3. docs/crm-independent-sites.md, docs/crm-admin-scope.md, docs/crm-office-workflow.md.
4. PLAN_CRM_FLUTTER.md, PLAN_KY_THUAT_CRM_FLUTTER.md, docs/CRM_LARAVEL_IMPLEMENTATION.md.
5. PLAN_VIET_LAI_GIAO_DIEN_CRM.md, DESIGN.md, docs/crm-ui-rebuild/design-brief.md.
6. docs/implementation-progress.md, overlay docs/acceptance.md và bằng chứng đúng revision/phạm vi.

Công nghệ đích: Laravel backend/domain/API, Vue.js CRM, Flutter mobile. Giữ domain dùng chung trên Laravel; Vue/Flutter không tự tính hoặc ghi FIFO/ledger/quyền/số dư. Không tạo lại dự án/DB hoặc chọn phiên bản từ các lệnh Livewire lịch sử.
Trước khi viết source Vue, hoàn tất VUE-01: ghi quyết định SPA/API hay Inertia, phiên bản/dependency phù hợp source, tổ chức/build/deploy và auth/contract CRM. Các mục này chưa được người dùng chọn. Chuẩn bị phương án có căn cứ trước khi cần quyết định; không tự coi một phương án đã duyệt. Mọi lựa chọn kỹ thuật mới phải có kiểm chứng phù hợp.
Auth CRM phải có server authorization, sạp/resource scope và CSRF/CORS phù hợp cách tích hợp. API Flutter hiện có gắn AuthDevice/token/thu hồi thiết bị; không dùng token mobile giả cho Admin hoặc cho cookie CRM vượt device guard. Có thể dùng adapter riêng nhưng phải gọi cùng domain action, không nhân đôi thuật toán nghiệp vụ.

CRM là hệ thống quản lý của Admin văn phòng, không có POS. Admin quản lý sạp, sản phẩm/NCC, nhân viên đúng một sạp hiện hành, khách sỉ; xem tổng sản phẩm/đơn/dòng tiền và công nợ/lịch sử ghi-trả nợ. Admin nhập kho trực tiếp, cập nhật giá vốn/giá bán dự kiến từng sản phẩm/lô và điều chỉnh tồn có lịch sử/lý do/ghi chú. Không blanket-block hai lệnh Admin này bằng field-only guard.
CRM không có bán/thu khách/nhập số cân kiểm kê/mở-chốt ca tại sạp. Nhân viên thực hiện tác nghiệp còn áp dụng trên Flutter qua Laravel theo đúng sạp. CRM mặc định xem tổng trong quyền, bộ lọc sạp tại trang; không có header chọn sạp/kỳ/ca/mode bán.
Tồn danh sách một dòng sản phẩm/sạp, gộp lô trước paginate; 100+100 tại cùng sạp thành Tồn 200. Lô/FIFO/lịch sử nằm trong chi tiết, giữ precision/SELLABLE-HOLD/as_of/quyền.
Mỗi sạp nhập/tồn/bán riêng. Danh mục chung không là kho chung. Bỏ điều chuyển/trả nguồn/bù/TRANSIT ở mọi kênh, kể cả Admin close/apply; không dùng hai phiếu điều chỉnh/nhập giả/đổi sạp chứng từ thay điều chuyển. Audit và bảo toàn dữ liệu cũ trước cutover, không tự xóa/zero/đóng/bù hồ sơ.
Trả hàng/hoàn tiền CHO_KH_CHOT toàn bộ; không chọn mặc định actor, gate duyệt, F/C, cấn nợ trước, tỷ lệ hay phân bổ thu nợ theo đơn. Không triển khai phần này dựa vào test/plan cũ, không tự approve/post/chi pending. Đọc lịch sử được giữ đúng quyền; cập nhật plan không đổi runtime.

Thứ tự: VUE-01 kiến trúc/phạm vi → VUE-02 Laravel contract/auth → VUE-03 thiết kế/foundation Vue → VUE-04 pilot nhập Admin/tồn gộp/nhân viên một sạp → VUE-05 module/QA → VUE-06 cutover/rollback. Lập và nghiệm thu CRM/backend còn áp dụng trước, rồi Flutter; không tự bắt đầu B20 từ DAT cũ. Các module độc lập có thể tiếp tục lập plan trong khi trả/hoàn chờ KH.
Không coi các ID B/RW lịch sử là checklist Vue mới. Giữ nguyên B278 (210 tick), RW46 (13 tick), Flutter68 (0 tick), 149 dòng nghiệm thu và 18 mã rủi ro; bổ sung trạng thái/tiêu chí hiện hành riêng, không sửa số đếm để trông hoàn tất.

Mỗi hạng mục được giao:
- Đối chiếu source, contract, quyền/kênh/sạp, dữ liệu và thay đổi ngoài phạm vi. Ghi đầu vào/đầu ra/tiêu chí trước khi nối UI.
- Laravel kiểm nguồn, version, decimal, khóa, idempotency và transaction/ledger. Nhập Admin–Flutter không nhận hai lần; điều chỉnh tồn phải có chứng từ và nguồn tăng hợp lệ.
- Vue nối contract đã kiểm, có loading/empty/error/stale/unknown, xác nhận và đọc lại kết quả. Không tick từ mock/ảnh hoặc ẩn nút mà chưa kiểm server.
- Tài liệu: kiểm link, tính nhất quán, IDs/tick/diff. Source: chạy kiểm Laravel/API/quyền/hồi quy phù hợp, Vue type/component/contract, build và browser luồng quản lý; concurrency dùng MySQL test riêng khi cần. Kiểm scope/role/CSRF hoặc device guard, retry/unknown và dữ liệu giữ nguyên khi bị từ chối. Suite cũ không thay bằng chứng Vue.
- Giữ nguồn DB riêng khỏi test/browser/fixture. Chỉ migration/ghi DB thật trong phạm vi được giao; không gọi DB để kiểm tài liệu.
- Ghi bằng chứng thực chạy, cập nhật tiến độ/checklist phù hợp. Sau hạng mục lớn commit và push, kiểm remote theo Agent.md. Chỉ backup SQL/dọn bộ cũ khi DB nguồn thật sự đổi và bản mới được xác minh.

Cuối phiên báo đầu ra thực có, kiểm tra thực chạy, phần chờ, commit/nhánh/remote và tình trạng DB. Không gọi triển khai xong nếu chỉ đổi plan hoặc source chưa kiểm. Không tự phục hồi luồng đã bỏ hoặc phạm vi đang CHO_KH_CHOT.
```

## Prompt tiếp tục rà soát plan

```text
Tiếp tục rà soát plan MarketCRM theo yêu cầu mới nhất và kiến trúc Laravel backend · Vue.js CRM · Flutter mobile. Đọc Agent.md, plan kiến trúc, trạng thái trả/hoàn, tiến độ và git diff. Giữ trả hàng/hoàn tiền CHO_KH_CHOT, source UI đang dở và mọi dữ liệu hiện hữu; không tự code/cài framework/chạy app hoặc DB. Cập nhật tài liệu liên quan và kiểm tính nhất quán, links, checklist/IDs; commit và push theo Agent.md khi hoàn tất.
```
