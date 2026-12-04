# Prompt giao việc MarketCRM — Laravel · Vue.js · Flutter

## Phạm vi hiện hành

Đọc [kiến trúc đích](docs/architecture-laravel-vue-flutter.md) trước các lệnh bootstrap hoặc kết quả lịch sử. **Backend Laravel · CRM Vue.js · app Flutter** đã được xác nhận. Livewire/Blade/Flux hiện có là baseline để kiểm và chuyển tiếp, không phải frontend đích. Hướng sáng, tinh gọn, xanh trầm và demo cũ chỉ là tham chiếu chờ rà soát thiết kế Vue.

**Trả hàng đã được KH chốt:** ưu tiên cấn nợ hiện tại của đúng khách tại sạp bán gốc, phần dư hoàn tiền mặt theo [quy tắc trả/hoàn](docs/crm-counter-returns.md). Laravel tính C = min(R, D), F = R − C, nợ sau = D − C; không nhập F/C tùy ý hoặc cap theo nợ/tiền đã thu của riêng đơn. Nhân viên có quyền xử lý tại sạp qua Flutter, không đợi Admin duyệt thường lệ theo yêu cầu trước đó. CRM theo dõi lịch sử đơn/dòng trả, nợ trước–cấn–nợ sau, phải hoàn/đã chi/còn phải hoàn, người/thời điểm/lý do và chứng từ liên kết. Chưa triển khai runtime; không tự tính lại/duyệt/chi hồ sơ cũ, cần thiết kế contract/quyền/trạng thái và chuyển tiếp có kiểm chứng.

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
Trả/hoàn đã chốt cấn nợ trước: R là giá trị đúng dòng/kg được trả, D là nợ hiện tại hợp lệ của khách tại sạp bán gốc; C=min(R,D), F=R-C, nợ sau=D-C. Có thể cấn nợ từ lần mua khác tại cùng sạp dù đơn trả từng thanh toán đủ; không cấn nợ sạp khác, không cap theo tiền/nợ gốc của đơn hoặc cho nhập C/F thủ công. Nhân viên có quyền qua Flutter xử lý tại sạp, không đợi Admin duyệt thường lệ. Laravel kiểm nguồn/lượng/role/site/version, khóa tài khoản, idempotency, transaction và lưu R,Dtrước,C,F,Dsau bất biến; thiếu/chưa xác minh nợ không coi bằng0. Tiền phải hoàn khác đã chi: lưu khoản phải hoàn và từng phiếu chi thực tế, còn phải hoàn, unknown/retry; không fakecash hoặc chi lặp. CRM có danh sách/chi tiết và lịch sử từ đơn trả, sổ nợ, quỹ, actor/thời gian/lý do, bộ lọc/báo cáo; cấn nợ không là thu tiền và tiền hoàn không giảm nợ lần hai. Đặc tả chi tiết state/contract/sửa sai trước code; audit chuyển tiếp legacy, không tự tính lại/duyệt/chi hồ sơ cũ.

Thứ tự: VUE-01 kiến trúc/phạm vi → VUE-02 Laravel contract/auth, gồm tính và lịch sử cấn nợ trước → VUE-03 thiết kế/foundation Vue → VUE-04 pilot quản lý → VUE-05 module/QA gồm CRM lịch sử trả/hoàn và test server/API → VUE-06 cutover/rollback. Lập và nghiệm thu CRM/backend còn áp dụng trước, rồi Flutter; không tự bắt đầu B20 từ DAT cũ.
Không coi các ID B/RW lịch sử là checklist Vue mới. Giữ nguyên B278 (210 tick), RW46 (13 tick), Flutter68 (0 tick), 149 dòng nghiệm thu và 18 mã rủi ro; bổ sung trạng thái/tiêu chí hiện hành riêng, không sửa số đếm để trông hoàn tất.

Mỗi hạng mục được giao:
- Đối chiếu source, contract, quyền/kênh/sạp, dữ liệu và thay đổi ngoài phạm vi. Ghi đầu vào/đầu ra/tiêu chí trước khi nối UI.
- Laravel kiểm nguồn, version, decimal, khóa, idempotency và transaction/ledger. Nhập Admin–Flutter không nhận hai lần; điều chỉnh tồn phải có chứng từ và nguồn tăng hợp lệ.
- Vue nối contract đã kiểm, có loading/empty/error/stale/unknown, xác nhận và đọc lại kết quả. Không tick từ mock/ảnh hoặc ẩn nút mà chưa kiểm server.
- Tài liệu: kiểm link, tính nhất quán, IDs/tick/diff. Source: chạy kiểm Laravel/API/quyền/hồi quy phù hợp, Vue type/component/contract, build và browser luồng quản lý; concurrency dùng MySQL test riêng khi cần. Kiểm scope/role/CSRF hoặc device guard, retry/unknown và dữ liệu giữ nguyên khi bị từ chối. Suite cũ không thay bằng chứng Vue.
- Giữ nguồn DB riêng khỏi test/browser/fixture. Chỉ migration/ghi DB thật trong phạm vi được giao; không gọi DB để kiểm tài liệu.
- Ghi bằng chứng thực chạy, cập nhật tiến độ/checklist phù hợp. Sau hạng mục lớn commit và push, kiểm remote theo Agent.md. Chỉ backup SQL/dọn bộ cũ khi DB nguồn thật sự đổi và bản mới được xác minh.

Cuối phiên báo đầu ra thực có, kiểm tra thực chạy, phần chờ kỹ thuật, commit/nhánh/remote và tình trạng DB. Không gọi triển khai xong nếu chỉ đổi plan/source chưa kiểm; không tự phục hồi luồng đã bỏ hoặc tự áp chính sách mới hồi tố vào hồ sơ cũ.
```

## Prompt tiếp tục rà soát plan

```text
Tiếp tục rà soát plan MarketCRM theo yêu cầu mới nhất, Laravel backend · Vue.js CRM · Flutter mobile và quy tắc trả hàng cấn nợ trước, dư hoàn tiền mặt; ghi lịch sử cho CRM. Đọc Agent.md, plan kiến trúc, quy tắc trả/hoàn, tiến độ và git diff. Giữ source UI đang dở/dữ liệu hiện hữu; chỉ cập nhật tài liệu trong đợt plan, không tự code/cài framework/chạy app hoặc DB. Kiểm links/checklist/IDs, commit và push theo Agent.md khi hoàn tất.
```
