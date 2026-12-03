import assert from 'node:assert/strict';
import test from 'node:test';
import { formatMoney, moneyInput, normalizeMoneyPaste, parseMoney } from '../../resources/js/money-input.js';

test('Vietnamese money round trips exact integers above the safe Number range', () => {
    for (const canonical of ['0', '1000', '123456789', '99999999999999999999', '-123456789']) {
        assert.equal(parseMoney(formatMoney(canonical)), canonical);
    }
    assert.equal(formatMoney('99999999999999999999'), '99.999.999.999.999.999.999');
});

test('per-kilogram prices retain four decimal places without rounding', () => {
    assert.equal(formatMoney('12345678901234.5678'), '12.345.678.901.234,5678');
    assert.equal(parseMoney('12.345.678.901.234,5678'), '12345678901234.5678');
    assert.equal(formatMoney('12500.5000', true), '12.500,5');
    assert.equal(formatMoney('12500.0000', true), '12.500');
    assert.equal(formatMoney('12500.5000'), '12.500,5000');
});

test('blank, zero, and incomplete decimal editing remain distinguishable', () => {
    assert.equal(parseMoney(''), '');
    assert.equal(formatMoney(null), '');
    assert.equal(parseMoney('000'), '0');
    assert.equal(parseMoney(',5'), '0.5');
    assert.equal(parseMoney('-,5'), '-0.5');
    assert.equal(parseMoney('1.250,'), '1250.');
    assert.equal(formatMoney('1250.'), '1.250,');
});

test('currency pastes accept Vietnamese grouping and canonical decimal prices', () => {
    assert.equal(parseMoney(' 1.234.567 ₫ '), '1234567');
    assert.equal(parseMoney('1 234 567 VND'), '1234567');
    assert.equal(normalizeMoneyPaste('12500.50', 4), '12.500,50');
    assert.equal(normalizeMoneyPaste('0.125', 4), '0,125');
    assert.equal(normalizeMoneyPaste('12.500', 4), '12.500');
    assert.equal(normalizeMoneyPaste('12.500,5 đ', 4), '12.500,5');
    assert.equal(normalizeMoneyPaste('1000.00', 0), '1.000');
    assert.equal(normalizeMoneyPaste('1000.50', 0), '1.000,50');
});

test('invalid or overprecise values are kept for validation instead of silently changing their amount', () => {
    assert.equal(parseMoney('1e6'), '1e6');
    assert.equal(parseMoney('1,2,3'), '1,2,3');
    assert.equal(parseMoney('100,50'), '100.50');
    assert.equal(parseMoney('12.500,12345'), '12500.12345');
});

function fixture(initial = '', live = false) {
    let value = initial;
    const updates = [];
    let commits = 0;
    const wire = {
        $get: () => value,
        $set: (path, next, network) => { value = next; updates.push({ path, next, network }); },
        $commit: () => { commits++; },
    };
    const controller = moneyInput(wire, 'form.amount', 4, live);
    const input = {
        value: '', selectionStart: 0, selectionEnd: 0,
        setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; },
        setRangeText(text, start, end, selectionMode = 'end') {
            this.value = this.value.slice(0, start) + text + this.value.slice(end);
            this.selectionStart = this.selectionEnd = selectionMode === 'start' ? start : start + text.length;
        },
    };
    return { controller, input, updates, get value() { return value; }, get commits() { return commits; },
        serverUpdate(next) { value = next; controller.sync(); } };
}

test('input controller separates grouped display from deferred canonical payload', () => {
    const f = fixture('12500.0000');
    f.controller.sync();
    assert.equal(f.controller.display, '12.500');
    assert.equal(f.updates.length, 0);
    f.input.value = '1234567';
    f.input.selectionStart = f.input.selectionEnd = 7;
    f.controller.update({ target: f.input });
    assert.equal(f.input.value, '1.234.567');
    assert.equal(f.input.selectionStart, 9);
    assert.equal(f.value, '1234567');
    assert.deepEqual(f.updates.at(-1), { path: 'form.amount', next: '1234567', network: false });
    f.serverUpdate('7654321.2500');
    assert.equal(f.controller.display, '7.654.321,25');
});

test('editing within an amount and deleting its grouping separator preserve the caret', () => {
    const f = fixture('12345');
    f.input.value = '12345';
    f.input.selectionStart = f.input.selectionEnd = 2;
    f.controller.update({ target: f.input });
    assert.equal(f.input.value, '12.345');
    assert.equal(f.input.selectionStart, 2);
    f.input.value = '1.02345';
    f.input.selectionStart = f.input.selectionEnd = 3;
    f.controller.update({ target: f.input });
    assert.equal(f.input.value, '102.345');
    assert.equal(f.input.selectionStart, 2);
});

test('pasting replaces the selected range and stores the exact canonical price', () => {
    const f = fixture();
    f.input.value = '9.999';
    f.input.selectionStart = 0;
    f.input.selectionEnd = 5;
    let prevented = false;
    f.controller.paste({ target: f.input, clipboardData: { getData: () => '12500.5678' }, preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(f.input.value, '12.500,5678');
    assert.equal(f.value, '12500.5678');
});

test('forward Delete and Backspace remove the adjacent digit across grouping separators', () => {
    for (const [inputType, caret, expected] of [
        ['deleteContentForward', 2, '1245'],
        ['deleteContentBackward', 3, '1345'],
    ]) {
        const f = fixture('12345');
        f.input.value = '12.345';
        f.input.selectionStart = f.input.selectionEnd = caret;
        let prevented = false;
        f.controller.beforeInput({ target: f.input, inputType, preventDefault() { prevented = true; } });
        assert.equal(prevented, true);
        assert.equal(f.value, expected);
        assert.equal(f.input.value, formatMoney(expected));
    }
});

test('range deletion and composition use normal input handling', () => {
    const f = fixture('12345');
    f.input.value = '12.345';
    f.input.selectionStart = 1;
    f.input.selectionEnd = 4;
    let prevented = false;
    f.controller.beforeInput({ target: f.input, inputType: 'deleteContentForward', preventDefault() { prevented = true; } });
    assert.equal(prevented, false);
    f.input.selectionStart = f.input.selectionEnd = 2;
    f.controller.beforeInput({ target: f.input, isComposing: true, inputType: 'deleteContentForward', preventDefault() { prevented = true; } });
    assert.equal(prevented, false);
});

test('live changes debounce commits and removal cancels a pending commit', async () => {
    const f = fixture('', true);
    for (const value of ['1', '12', '123']) {
        f.input.value = value;
        f.input.selectionStart = f.input.selectionEnd = value.length;
        f.controller.update({ target: f.input });
    }
    await new Promise(resolve => setTimeout(resolve, 190));
    assert.equal(f.commits, 1);
    f.controller.update({ target: f.input });
    f.controller.destroy();
    await new Promise(resolve => setTimeout(resolve, 190));
    assert.equal(f.commits, 1);
});
