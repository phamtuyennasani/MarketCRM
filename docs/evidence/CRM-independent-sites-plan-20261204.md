# Rà soát plan: sạp độc lập, bỏ điều chuyển hàng

Ngày 04/12/2026, theo xác nhận mới nhất của khách hàng do người dùng cung cấp. Baseline Git trước hạng mục: `10304fa4d8f22acf8f0de2ae2b88da209f2ba11e` trên `main`.

## Kết quả tài liệu

- [Phạm vi chuẩn](../crm-independent-sites.md): danh mục chung; nhập/lô/tồn/FIFO riêng từng sạp. Không điều chuyển hoặc dùng điều chỉnh/nhập giả để chuyển hàng. CRM vẫn tổng hợp và lọc theo sạp.
- Bỏ luồng chuyển/xuất/nhận, TRANSIT, hao hụt vận chuyển giữa sạp, trả nguồn và bù hai đầu trên CRM, Flutter, API và tác vụ nền; không còn ngoại lệ Admin close/apply. Luồng đã bỏ không chuyển sang Flutter.
- Giữ nhập NCC, Admin nhập kho trực tiếp và điều chỉnh tồn có chứng từ/ghi chú, giá theo lô, tồn gộp sản phẩm/sạp, nhân viên một sạp, khách trả ở sạp bán, kiểm kê/hao hụt, tiền/nợ và bàn giao tiền.
- Cập nhật Agent, plan nghiệp vụ/kỹ thuật/UI/rủi ro, phạm vi Admin, ma trận kênh, đặc tả Laravel, prompt bàn giao, DESIGN/brief/hướng dẫn UI, nghiệm thu và tiến độ.
- B09/B10 và các mục RW/B có tham chiếu điều chuyển là lịch sử; giữ ID/tick để truy vết. 73/139/149 và B/RW/Flutter là baseline cũ, không phải mẫu số nghiệm thu mới. Áp overlay trước khi chọn ca kiểm hiện hành; không khôi phục tính năng để chạy test chuyển thành công cũ.

## Kiểm tra tài liệu đã thực hiện

- Đối chiếu bằng Python với `git show HEAD:<file>`: ID, thứ tự và trạng thái checkbox không đổi; B **210/278**, RW **13/46**, Flutter **0/68**. Có kiểm số lượng kỳ vọng, không chấp nhận tập rỗng.
- Hai bảng nghiệm thu trong plan nghiệp vụ và `docs/acceptance.md` giữ nguyên chính xác từng dòng của **149 mã** lịch sử; **18 dòng R-001–R-018** trong bảng đối chiếu nghiệp vụ không đổi.
- Overlay tách **16 mã ngừng toàn phần** (AC13, AC20–AC28, AC37, AC47–AC49, AC63–AC64) và **5 mã ngừng phần ghép** (AC06, AC09, AC56, AC59, MB01). Không lấy phép trừ để tự lập mẫu số mới hoặc đổi DAT/KAD lịch sử.
- Kiểm **545 liên kết file nội bộ trên 16 tài liệu**: không thiếu đích. **3 anchor** trong liên kết mới/đổi tồn tại; không có tham chiếu Markdown tới anchor mục 8 cũ của plan nghiệp vụ.
- `git diff --check` trên 16 tài liệu: **PASS**. Review các nhóm plan kỹ thuật/UI, đặc tả Laravel, nghiệm thu/rủi ro và thiết kế/prompt giữ đúng danh mục chung, tồn riêng và quyền nhập/điều chỉnh Admin; không lấy mô tả lịch sử làm chức năng hiện hành.

Đây là kiểm tĩnh tài liệu, không là test chức năng hoặc kết quả cổng mới. Commit chứa biên bản này xác định revision tài liệu sau baseline nêu trên; chỉ stage tài liệu thuộc hạng mục.

## Phần phải triển khai và kiểm sau

1. Rà và chặn toàn bộ writer cũ: web/Livewire/URL/snapshot, API/token, action, import, job/worker và retry; phân biệt đọc kết quả lịch sử với phát sinh mới. Không dựa riêng vào ẩn menu/quyền client.
2. Kiểm ràng buộc sạp của phiếu nhập/lô mới, số dư/FIFO, đơn và khách trả. Sạp A hết hàng không dùng tồn B; Admin nhập/điều chỉnh A không đổi tồn B.
3. Audit chứng từ, ledger, quan sát chênh lệch, reservation và TRANSIT cũ nếu có, chốt phương án chuyển tiếp/đối chiếu trước rollout. Không tự xóa bảng, zero số, nhận/đóng/bù hoặc bỏ số cũ khỏi báo cáo.
4. Cập nhật menu, màn, KPI, notification/outbox/push và contract/fixture/test trong phạm vi mới. Chốt lại ma trận cổng trước nghiệm thu, giữ dữ liệu/bằng chứng cũ theo quyền.

## Giới hạn

Hạng mục chỉ sửa tài liệu. Chưa sửa source ứng dụng, chạy API/browser/test runtime, migrate/seed hoặc gọi database. Không có bằng chứng runtime đã bỏ điều chuyển hoặc đã triển khai các ngoại lệ Admin mới. Không thay đổi database nguồn nên không tạo SQL, không kiểm restore và không dọn backup cũ. Source UI đang dở trong worktree được giữ ngoài commit này.
