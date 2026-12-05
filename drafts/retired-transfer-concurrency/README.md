# Bộ kiểm thử ghi điều chuyển đã ngừng áp dụng

Ba thư mục `Transfers`, `TransferResolutions` và `TransferCompensations` giữ nguyên source kiểm thử trước khi quyết định mỗi sạp độc lập thu hồi mọi writer điều chuyển. Chúng nằm ngoài các testsuite PHPUnit vì các action tương ứng hiện trả `410 INTER_SITE_TRANSFER_DISABLED` và các fixture writer cũ đã được xóa. Không chạy hoặc phục hồi chúng để mở lại writer.

Quyết định hiện hành nằm tại [phạm vi sạp độc lập](../../docs/crm-independent-sites.md). Lịch sử trước khi thu hồi còn trong Git tại commit `fb1b46e`; commit `b19deb6` thu hồi writer.

Coverage đang áp dụng tiếp tục nằm trong:

- `backend/tests/Feature/Core/Transfers/IndependentSitesTransferDisabledTest.php`: writer trả 410, lịch sử đọc được và sạp không bán tồn của sạp khác.
- `backend/tests/Feature/Core/Reporting/CompensationReportTest.php` và `DashboardPerformanceTest.php`: số lịch sử, cấn bù, `as_of`, scope sạp và số query dùng fixture chứng từ/ledger lịch sử, không gọi writer đã thu hồi.
- `backend/tests/Feature/Core/Transfers/CommittedDatabaseResetTest.php`: giao dịch thật và dọn fixture giữa các test dùng lệnh đăng sổ đầu kỳ hiện hành.
- `backend/tests/Concurrency/Core/Reporting/ReportSnapshotConcurrencyTest.php`: hai tiến trình thật xác minh snapshot báo cáo qua một transaction điều chỉnh hai lô trong cùng sạp; không điều chuyển giữa sạp.

Các file này là tư liệu tham khảo, không phải test bị skip trong phạm vi nghiệp vụ hiện hành.
