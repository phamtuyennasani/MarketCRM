import { readonly, ref } from 'vue';

const currentToast = ref<{ message: string; tone: 'success' | 'error'; id: number } | null>(null);
let toastTimer: ReturnType<typeof setTimeout> | undefined;
let sequence = 0;
export const toast = readonly(currentToast);
export function dismissToast() {
    clearTimeout(toastTimer);
    currentToast.value = null;
}
export function notify(message: string, tone: 'success' | 'error' = 'success') {
    clearTimeout(toastTimer);
    currentToast.value = { message, tone, id: ++sequence };
    toastTimer = setTimeout(dismissToast, 5000);
}

export type LocalOption = { id: string; label: string; keywords?: string; disabled?: boolean };
export function searchText(value: string) {
    return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLocaleLowerCase('vi').trim();
}
