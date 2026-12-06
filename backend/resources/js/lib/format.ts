// Keep decimal strings intact: quantities and money must never pass through a float.
export function quantity(value: string | null | undefined): string {
    if (value == null || !/^-?\d+(\.\d+)?$/.test(value)) return '—';
    const [whole = '0', fraction = ''] = value.split('.');
    const trimmed = fraction.replace(/0+$/, '');
    return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (trimmed ? `,${trimmed}` : '');
}
export function timestamp(value: string | null | undefined): string {
    if (!value) return 'Chưa có mốc cập nhật';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return 'Chưa có mốc cập nhật';
    return new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh' }).format(date);
}
