export type NavigationItem = { id: string; label: string; icon: string; badge?: number; keywords?: string };
export type NavigationGroup = { label: string; items: NavigationItem[]; initiallyExpanded?: boolean };
export type CrmUser = { name: string; role: string; initials: string; caption: string };
export type Breadcrumb = { label: string; screenId?: string };
export type CrmNotification = { id: string; title: string; description: string; time: string; group: string; icon: string; tone: 'warning' | 'info' | 'success'; screenId: string; query?: Record<string,string>; unread: boolean };

export const navigation: NavigationGroup[] = [
    { label: 'Tổng quan', initiallyExpanded: true, items: [
        { id: 'ST-001', label: 'Dashboard toàn chợ', icon: 'dashboard' },
        { id: 'ST-004', label: 'Kỳ vận hành & Kiểm kê', icon: 'event_available' },
        { id: 'ST-033', label: 'Báo cáo & Tổng hợp', icon: 'bar_chart' },
    ] },
    { label: 'Kho & Nhập hàng', initiallyExpanded: true, items: [
        { id: 'ST-002', label: 'Kế hoạch & Phiếu nhập', icon: 'receipt_long' },
        { id: 'ST-011', label: 'Nhập kho trực tiếp', icon: 'add_business' },
        { id: 'ST-003', label: 'Chờ chốt giá', icon: 'price_change' },
        { id: 'ST-005', label: 'Quản lý sản phẩm', icon: 'category' },
        { id: 'ST-008', label: 'Tồn kho toàn chợ', icon: 'inventory_2' },
        { id: 'ST-032', label: 'Tồn đầu sổ kho', icon: 'inventory' },
        { id: 'ST-012', label: 'Điều chỉnh tồn', icon: 'tune' },
        { id: 'ST-013', label: 'Lịch sử điều chỉnh', icon: 'history' },
    ] },
    { label: 'Bán hàng & Tài chính', items: [
        { id: 'ST-024', label: 'Đơn bán toàn chợ', icon: 'shopping_bag' },
        { id: 'ST-006', label: 'Khách sỉ & Công nợ', icon: 'group' },
        { id: 'ST-030', label: 'Sổ nợ & Đối soát nợ', icon: 'menu_book' },
        { id: 'ST-025', label: 'Phiếu thu & Chi hoàn', icon: 'payments' },
        { id: 'ST-007', label: 'Đối soát quỹ & Phiếu thu', icon: 'balance' },
        { id: 'ST-014', label: 'Trả hàng & Cấn nợ', icon: 'assignment_return' },
        { id: 'ST-026', label: 'Quỹ tiền & Nguồn tiền', icon: 'account_balance_wallet' },
        { id: 'ST-027', label: 'Duyệt kiểm quỹ', icon: 'fact_check' },
        { id: 'ST-028', label: 'Bàn giao ca', icon: 'handshake' },
        { id: 'ST-029', label: 'Nộp tiền về chủ', icon: 'savings' },
        { id: 'ST-031', label: 'Chuyển sổ đầu kỳ', icon: 'published_with_changes' },
    ] },
    { label: 'Thông báo & Hệ thống', items: [
        { id: 'ST-034', label: 'Hộp thư thông báo', icon: 'notifications' },
        { id: 'ST-035', label: 'Tùy chọn Push', icon: 'notifications_active' },
        { id: 'ST-066', label: 'Thông báo tổng', icon: 'campaign' },
        { id: 'ST-036', label: 'Lượt gửi thông báo', icon: 'mark_email_read' },
        { id: 'ST-070', label: 'Cấu hình thông báo', icon: 'settings_applications' },
        { id: 'ST-038', label: 'Bộ trạng thái UI', icon: 'widgets' },
    ] },
    { label: 'Quản trị', items: [
        { id: 'ST-015', label: 'Sạp', icon: 'store' },
        { id: 'ST-016', label: 'Nhân viên', icon: 'badge' },
        { id: 'ST-017', label: 'Vai trò & Quyền', icon: 'admin_panel_settings' },
        { id: 'ST-018', label: 'Nhà cung cấp', icon: 'local_shipping' },
        { id: 'ST-021', label: 'Danh mục lý do', icon: 'rule' },
        { id: 'ST-023', label: 'Tài khoản', icon: 'manage_accounts' },
    ] },
];
export const demoUser: CrmUser = { name: 'Chú Tư', role: 'Chủ chợ', initials: 'CT', caption: 'Quản trị toàn hệ thống' };
export const quickActions: NavigationItem[] = [
    { id: 'ST-009', label: 'Phiếu nhập', icon: 'add_notes', keywords: 'Chọn sạp trong biểu mẫu' },
    { id: 'ST-092', label: 'Sản phẩm', icon: 'category', keywords: 'Danh mục hàng hóa' },
    { id: 'ST-019', label: 'Khách hàng', icon: 'person_add', keywords: 'Hồ sơ khách sỉ & lẻ' },
];
export const demoNotifications: CrmNotification[] = [
    { id: 'costs', title: '4 lô thiếu giá vốn cần nhập', description: 'Sạp 1 & Sạp 2 · Có 2 lô quá hạn xử lý', time: '5 phút trước', group: 'Kho & Nhập hàng', icon: 'receipt_long', tone: 'warning', screenId: 'ST-003', unread: true },
    { id: 'stock', title: '1 phiếu kiểm kê kho chờ duyệt', description: 'Ca ngày 04/12 · Sạp 3 gửi đối soát', time: '18 phút trước', group: 'Kỳ vận hành', icon: 'inventory_2', tone: 'info', screenId: 'ST-004', unread: true },
    { id: 'cash', title: '1 phiếu kiểm quỹ chờ xác nhận', description: 'Quỹ tiền mặt Sạp 1 · Khớp sổ ca đêm', time: '1 giờ trước', group: 'Tài chính', icon: 'account_balance_wallet', tone: 'success', screenId: 'ST-027', unread: true },
];
