import { readonly, ref, shallowRef } from 'vue';

export const dialogHost = shallowRef<HTMLDialogElement | null>(null);
let dialogStack: HTMLDialogElement[] = [];
export function registerDialog(dialog: HTMLDialogElement) { dialogStack = [...dialogStack.filter(item => item !== dialog), dialog]; dialogHost.value = dialog; }
export function unregisterDialog(dialog: HTMLDialogElement) { dialogStack = dialogStack.filter(item => item !== dialog && item.isConnected && item.open); dialogHost.value = dialogStack.at(-1) ?? null; }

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
