import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';

const source = readFileSync(new URL('../../resources/js/crm/lot-pricing.ts', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } });
const { parsePriceInput, priceInput, priceChanged } = await import('data:text/javascript;base64,' + Buffer.from(compiled.outputText).toString('base64'));

test('Vietnamese thousands separators never change a price by a factor of one thousand', () => {
    for (const [input, expected] of [
        ['14.000', '14000'], ['14000', '14000'], ['14.000,0001', '14000.0001'],
        ['1.234.567,89', '1234567.89'], ['0', '0'], ['0,0001', '0.0001'],
        [' 15.000,1200 ', '15000.12'], ['99.999.999.999.999,9999', '99999999999999.9999'],
    ]) assert.equal(parsePriceInput(input), expected, input);
});

test('ambiguous grouping, negative values and values outside DECIMAL(18,4) are rejected', () => {
    for (const input of ['', '1.2', '14.00', '14.000.00', '1,23456', '-1', '1e3', 'Infinity',
        '1,2,3', '100000000000000', '100.000.000.000.000', '14 000', '14.000đ']) {
        assert.equal(parsePriceInput(input), null, input);
    }
});

test('stored prices round-trip exactly through the approved Vietnamese input format', () => {
    for (const [stored, display, canonical] of [
        ['14000.0000', '14.000', '14000'], ['14000.0001', '14.000,0001', '14000.0001'],
        ['0.0000', '0', '0'], ['0.0001', '0,0001', '0.0001'],
        ['99999999999999.9999', '99.999.999.999.999,9999', '99999999999999.9999'],
    ]) {
        assert.equal(priceInput(stored), display);
        assert.equal(parsePriceInput(priceInput(stored)), canonical);
    }
    assert.equal(priceInput(null), '');
});

test('known zero remains distinct from an unknown price and unchanged prices are not reposted', () => {
    assert.equal(priceChanged('0', null), true);
    assert.equal(priceChanged('0', '0.0000'), false);
    assert.equal(priceChanged('', null), false);
    assert.equal(priceChanged('', '0.0000'), true);
    assert.equal(priceChanged('14.000', '14000.0000'), false);
    assert.equal(priceChanged('14.000,0001', '14000.0000'), true);
    assert.equal(priceChanged('abc', '14000.0000'), true);
});
