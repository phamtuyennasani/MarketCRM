// UI uses Vietnamese separators. Domain drafts keep their existing decimal contract.
export const purchasePriceHelp = 'Giá: 12.000 = 12 nghìn đồng; dùng dấu phẩy cho tối đa 4 số lẻ.';

export function purchasePriceFromInput(value: string): string | null {
    const text = value.trim();
    if (!text) return null;
    if (!/^(?:0|[1-9]\d{0,13}|[1-9]\d{0,2}(?:\.\d{3}){1,4})(?:,\d{1,4})?$/.test(text)) {
        throw new Error('Giá không âm: dấu chấm tách hàng nghìn, dấu phẩy cho tối đa 4 số lẻ.');
    }
    const [whole, fraction = ''] = text.replaceAll('.', '').split(',');
    if (whole!.length > 14) throw new Error('Giá tối đa 14 chữ số phần nguyên.');
    return `${whole}.${fraction.padEnd(4, '0')}`;
}

export function purchasePriceInputIsValid(value: string) {
    try { purchasePriceFromInput(value); return true; } catch { return false; }
}

export function purchasePriceToInput(value: string | null | undefined): string {
    if (value == null) return '';
    const [whole, fraction = ''] = value.split('.');
    const digits = fraction.replace(/0+$/, '');
    return whole!.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (digits ? `,${digits}` : '');
}

export function purchasePriceToDraft(value: string): string {
    return purchasePriceFromInput(value)?.replace('.', ',') ?? '';
}
