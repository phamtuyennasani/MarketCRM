# B14 — bản nháp chưa áp dụng

Checkpoint ngày03/12/2026, được lưu để tiếp tục sau yêu cầu backup/commit. **Không phải mã đang chạy của CRM; chưa chạy migration hoặc kiểm thử tích hợp B14.** Backend hiện hành nằm ở `../../backend`, OpenAPI hiện hành là0.13.0 tại `../../docs/openapi.yaml`.

Thư mục này bảo toàn76file nháp (75backend +1OpenAPI), gồm34bản sửa dự kiến và42file mới. Có schema M09, calculator, typed writers/proof, shared checkout FIFO, thu nợ riêng, query/API/CRM, bộ test và OpenAPI0.14.0 nháp. Không được dùng số file hoặc syntax lint để đánh dấu checklist B14 hoàn tất.

[manifest.json](manifest.json) ghi SHA của từng bản nháp và source gốc tương ứng, cùng SHA source thực tại checkpoint. 63file PHP đã qua syntax lint; Blade chưa được chứng minh render đúng. Hai lượt unit riêng trước đó đạt50/416 (calculator/context) và71/226 (payload/token); các kết quả và giới hạn được ghi trong [bằng chứng chuẩn bị](../../docs/evidence/B14-isolated-draft-preparation-20261203.md). Feature/concurrency/browser B14 chưa chạy. Một số file được sửa bổ sung sau các lượt unit này, nên phải kiểm lại tập liên quan khi ghép.

Quy tắc người dùng đã xác nhận: khách sỉ bị tắt hồ sơ vẫn trả được nợ cũ tại điểm có tài khoản READY; bán hàng mới vẫn yêu cầu hồ sơ đang hoạt động. Không phân bổ ẩn khoản thu nợ vào các hóa đơn cũ. Tiền thực tế chưa được kích hoạt trước B19.

Khi tiếp tục:

1. Đọc [hợp đồng B14](../../docs/b14-payments-checkout-contract.md) và [tiến độ](../../docs/implementation-progress.md).
2. Review diff với source hiện hành, kiểm `original_sha256`; không chép đè toàn bộ thư mục hoặc nới guard để khớp hash.
3. Ghép vào backend sau review, đồng bộ các source/interface/lookup/view/routes cùng nhau; giữ applied core/M08 migrations nguyên trạng.
4. Chạy M09 sạch/nâng cấp/down/recovery trên database kiểm thử riêng, rồi static/unit/API/Livewire/fault/concurrency/browser và hồi quy phù hợp. Không migrate/fresh/seed database phát triển để thử nháp.

Đây là bản lưu source, không có `.env`, credential, SQL hoặc khóa ứng dụng. `.gitattributes` giữ nguyên byte của checkpoint để SHA không đổi theo cấu hình xuống dòng của máy khác. Thư mục nằm ngoài Composer autoload, Laravel migration paths và các testsuite hiện hành.
