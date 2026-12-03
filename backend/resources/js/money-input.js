// Keep decimal strings exact: money can exceed JavaScript's safe integer range.
export function formatMoney(value, trimFraction = false) {
    const text = value == null ? '' : String(value);
    const match = text.match(/^(-?)(\d*)(?:\.(\d*))?$/);
    if (!match || text === '' || text === '-') return text;

    const integer = (match[2] || '0').replace(/^0+(?=\d)/, '');
    const fraction = trimFraction ? (match[3] || '').replace(/0+$/, '') : match[3];
    return match[1] + integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')
        + (fraction !== undefined && (!trimFraction || fraction !== '') ? ',' + fraction : '');
}

export function parseMoney(value) {
    const text = String(value).trim().replace(/\s*(?:₫|đ|VND)$/i, '').replace(/\s/g, '');
    if (!/^-?[\d.]*,?\d*$/.test(text)) return text;

    // A comma always marks the fractional part; never silently discard it.
    const canonical = text.replace(/\./g, '').replace(',', '.');
    return canonical.replace(/^(-?)0+(?=\d)/, '$1').replace(/^(-?)\./, '$10.');
}

export function normalizeMoneyPaste(value, precision) {
    const text = String(value).trim().replace(/\s*(?:₫|đ|VND)$/i, '').trim();
    // Detect ungrouped spreadsheet decimals before removing thousands separators.
    // Integer-money fields must never turn a pasted 1000.00 into 100000.
    if (/^-?\d+\.\d+$/.test(text)
        && (!/^-?\d{1,3}(?:\.\d{3})+$/.test(text) || /^-?0\./.test(text))) {
        if (precision === 0 && /^0+$/.test(text.split('.')[1])) {
            return formatMoney(text.split('.')[0]);
        }
        return formatMoney(text);
    }
    return text;
}

function caretAfterFormatting(raw, formatted, position) {
    const count = raw.slice(0, position).replace(/[^\d,-]/g, '').length;
    if (count === 0) return 0;
    let seen = 0;
    for (let index = 0; index < formatted.length; index++) {
        if (/[\d,-]/.test(formatted[index]) && ++seen === count) return index + 1;
    }
    return formatted.length;
}

export function moneyInput(wire, path, precision = 0, live = false) {
    let timer;
    return {
        display: '',
        lastCanonical: undefined,
        sync() {
            const value = wire.$get(path);
            if (value === this.lastCanonical) return;
            this.lastCanonical = value;
            this.display = formatMoney(value, true);
        },
        beforeInput(event) {
            const input = event.target;
            const start = input.selectionStart;
            if (event.isComposing || start !== input.selectionEnd) return;
            // Delete the adjacent digit when the caret touches a grouping dot.
            // Otherwise the dot is reinserted and forward Delete gets stuck.
            if (event.inputType === 'deleteContentForward' && input.value[start] === '.') {
                event.preventDefault();
                input.setRangeText('', start, start + 2, 'start');
                this.update(event);
            } else if (event.inputType === 'deleteContentBackward' && start > 0 && input.value[start - 1] === '.') {
                event.preventDefault();
                input.setRangeText('', Math.max(0, start - 2), start, 'start');
                this.update(event);
            }
        },
        update(event) {
            if (event.isComposing) return;
            const input = event.target;
            const raw = input.value;
            const start = input.selectionStart ?? raw.length;
            const end = input.selectionEnd ?? start;
            const canonical = parseMoney(raw);
            const formatted = formatMoney(canonical);
            this.lastCanonical = canonical;
            this.display = formatted;
            input.value = formatted;
            input.setSelectionRange(caretAfterFormatting(raw, formatted, start), caretAfterFormatting(raw, formatted, end));
            wire.$set(path, canonical, false);
            if (live) {
                clearTimeout(timer);
                timer = setTimeout(() => wire.$commit(), 150);
            }
        },
        paste(event) {
            if (!event.clipboardData) return;
            event.preventDefault();
            const input = event.target;
            input.setRangeText(normalizeMoneyPaste(event.clipboardData.getData('text'), precision),
                input.selectionStart, input.selectionEnd, 'end');
            this.update(event);
        },
        destroy() {
            clearTimeout(timer);
        },
    };
}
