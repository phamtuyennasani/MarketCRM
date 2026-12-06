import { ref } from 'vue';
import { object, type Data } from './types';
export class ApiError extends Error {
    constructor(public status: number, public body: Data) { super(String(body.message ?? 'Không thể tải dữ liệu. Vui lòng thử lại.')); }
}
export async function api(path: string, options: RequestInit = {}): Promise<Data> {
    if (!path.startsWith('/api/office/v1/') && !path.startsWith('/crm/')) throw new Error('Đường dẫn không hợp lệ.');
    const headers = new Headers(options.headers); headers.set('Accept', 'application/json'); headers.set('X-Requested-With', 'XMLHttpRequest');
    if (options.body && !(options.body instanceof FormData)) headers.set('Content-Type', 'application/json');
    if (options.method && options.method !== 'GET') {
        const token = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
        if (token) headers.set('X-XSRF-TOKEN', decodeURIComponent(token));
    }
    const response = await fetch(path, { ...options, headers, credentials: 'same-origin', cache: 'no-store' });
    const body = object(await response.json().catch(() => ({})));
    if (!response.ok || response.redirected) throw new ApiError(response.redirected ? 401 : response.status, body);
    return body;
}
export function message(error: unknown): string {
    if (error instanceof ApiError) {
        if ([401, 419].includes(error.status)) return 'Phiên làm việc hết hạn. Vui lòng đăng nhập lại.';
        if (error.status === 403) return 'Bạn chưa có quyền thực hiện thao tác trong phạm vi này.';
        if (error.status === 404) return 'Không tìm thấy hồ sơ hoặc hồ sơ không còn trong quyền truy cập.';
        if (error.status >= 500) return 'Kết nối bị gián đoạn. Vui lòng thử lại.';
    }
    return error instanceof Error ? error.message : 'Không thể kết nối. Vui lòng thử lại.';
}
export const toast = ref<{ text: string; kind: 'error' | 'success'; sequence: number } | null>(null);
let toastTimer: ReturnType<typeof setTimeout> | undefined;
let sequence = 0;
export function notify(text: string, kind: 'error' | 'success' = 'error') { clearTimeout(toastTimer); toast.value = { text, kind, sequence: ++sequence }; toastTimer = setTimeout(clearToast, 5000); }
export function clearToast() { clearTimeout(toastTimer); toast.value = null; }
export function queryString(values: Data): string { const query = new URLSearchParams(); Object.entries(values).forEach(([key,value]) => { if (value !== '' && value != null) query.set(key, String(value)); }); return query.toString(); }
