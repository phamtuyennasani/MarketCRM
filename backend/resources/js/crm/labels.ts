import { quantity, timestamp } from '../lib/format';
import { object } from './types';
export const labels: Record<string, string> = { id: 'Mã hồ sơ', code: 'Mã', name: 'Tên', status: 'Trạng thái', type: 'Loại', version: 'Phiên bản', created_at: 'Ngày tạo', updated_at: 'Cập nhật', posted_at: 'Ghi sổ', notes: 'Ghi chú', site: 'Sạp', site_id: 'Sạp', product: 'Sản phẩm', supplier: 'Nhà cung cấp', customer: 'Khách hàng', phone: 'Điện thoại', address: 'Địa chỉ', contact: 'Người liên hệ', category: 'Nhóm sản phẩm', unit: 'Đơn vị', is_active: 'Đang hoạt động', username: 'Tên đăng nhập', email: 'Email', roles: 'Vai trò', permissions: 'Quyền nghiệp vụ', sites: 'Sạp', users: 'Nhân sự', users_count: 'Số tài khoản', location_note: 'Vị trí và ghi chú', opening_status: 'Khởi tạo kho', ready_at: 'Sẵn sàng từ', single_site_required: 'Giới hạn một sạp', site_assignment_history: 'Lịch sử phân công', from_site: 'Sạp trước', to_site: 'Sạp sau', changed_by: 'Người thay đổi', changed_at: 'Thời điểm', note: 'Ghi chú', image_url: 'Ảnh sản phẩm', lines: 'Dòng hàng', actor: 'Người thực hiện', quantity: 'Số lượng', qty: 'Số lượng (kg)', summary: 'Tổng hợp', data_as_of: 'Mốc dữ liệu', as_of: 'Mốc dữ liệu' };
export const states: Record<string, string> = { ACTIVE: 'Hoạt động', INACTIVE: 'Ngừng hoạt động', READY: 'Sẵn sàng', NOT_READY: 'Chưa khởi tạo', DRAFT: 'Bản nháp', POSTED: 'Đã ghi sổ', CANCELLED: 'Đã hủy', OPEN: 'Đang mở', CLOSED: 'Đã đóng', PENDING: 'Đang chờ', APPROVED: 'Đã duyệt', REJECTED: 'Từ chối', RETURNED: 'Trả sửa', SUBMITTED: 'Chờ duyệt', SENT: 'Đã gửi', RECEIVED: 'Đã nhận', COMPLETED: 'Hoàn tất', PARTIAL: 'Một phần', SELLABLE: 'Bán được', HOLD: 'Tạm giữ', WHOLESALE: 'Khách sỉ', RETAIL: 'Khách lẻ', WASTE: 'Hao hụt', ADJUSTMENT: 'Điều chỉnh', DEBT_FIRST: 'Ưu tiên cấn nợ', LEGACY_MANUAL_SPLIT: 'Chính sách lịch sử', KNOWN: 'Đã xác định', UNKNOWN: 'Chưa xác định' };
export function fieldLabel(key: string): string { return labels[key] ?? key.replace(/_/g, ' '); }
export function display(value: unknown, type?: string): string {
    if (value == null || value === '') return '—';
    if (type === 'date') return timestamp(String(value));
    if (type === 'number') return quantity(String(value));
    if (typeof value === 'boolean') return value ? 'Có' : 'Không';
    if (Array.isArray(value)) return value.map(item => typeof item === 'object' ? String(object(item).name ?? object(item).code ?? '') : String(item)).filter(Boolean).join(', ') || '—';
    if (typeof value === 'object') { const row = object(value); return String(row.name ?? row.code ?? row.id ?? '—'); }
    return states[String(value)] ?? String(value);
}
