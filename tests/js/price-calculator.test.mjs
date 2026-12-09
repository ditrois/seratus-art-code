import test from 'node:test';
import assert from 'node:assert/strict';
import { formatCurrency, formatDimension, formatNumber, unformatNumber, parseNumber, calculateVolume, calculateProductPrices } from '../../resources/js/lib/price-calculator.mjs';

test('IDR display and grouped input values retain existing behavior', () => {
  assert.match(formatCurrency(123456), /Rp\s*123,456/);
  assert.equal(formatNumber(123456), '123,456');
  assert.equal(formatNumber(0), '');
  assert.equal(formatNumber(null), '');
  assert.equal(unformatNumber('Rp 123,456'), '123456');
  assert.equal(unformatNumber(''), '');
  assert.equal(formatDimension('1a23.4.5'), '123.45');
  assert.equal(formatDimension('1234.5'), '1,234.5');
});

test('number parsing accepts formatted strings, numbers, empty and invalid input', () => {
  for (const [input, expected] of [['1,234.5', 1234.5], [123, 123], ['', 0], ['invalid', 0], [null, 0], [undefined, 0], [false, 0]]) {
    assert.equal(parseNumber(input), expected);
  }
});

test('local and abroad formulas preserve rounding and shipping treatment', () => {
  assert.deepEqual(calculateProductPrices('100,000', '20,000', '30,000', '10,000'), { local: 200000, abroad: 370000 });
  assert.deepEqual(calculateProductPrices('', '', '', ''), { local: 0, abroad: 0 });
  assert.deepEqual(calculateProductPrices(50000, 0, 0, 0), { local: 90000, abroad: 130000 });
});

test('volume compares actual and volumetric weights including packaging', () => {
  assert.equal(calculateVolume('10', '20', '30', 6000, 0, 6, 6, 6), '2496');
  assert.equal(calculateVolume('10', '20', '30', 5000, 0, 6, 6, 6), '2995');
  assert.equal(calculateVolume('10', '20', '30', 6000, '4,000', 6, 6, 6), 4000);
  assert.equal(calculateVolume('0', '20', '30', 6000, 1000, 6, 6, 6), 0);
  assert.equal(calculateVolume('10', '0', '30', 6000, 1000, 6, 6, 6), 0);
  assert.equal(calculateVolume('10', '20', '', 6000, 1000, 6, 6, 6), 0);
});
