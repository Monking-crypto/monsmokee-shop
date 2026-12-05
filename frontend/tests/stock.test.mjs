import assert from 'node:assert/strict';
import { fromApiResponse } from '../assets/js/core/adapters.js';
import { getStockState, isOutOfStock } from '../assets/js/core/stock.js';

const cases = [
  ['Budweiser availability without a quantity', { con_hang: true }, 'in', false],
  ['Aji-ngon unavailable', { con_hang: false }, 'out', true],
  ['zero quantity without availability', { so_luong_ton: 0 }, 'out', true],
  ['positive quantity without availability', { so_luong_ton: 5 }, 'in', false],
  ['missing stock information', {}, 'unknown', false],
  ['string quantity is not authoritative', { so_luong_ton: '5' }, 'unknown', false],
  ['availability takes precedence over a conflicting quantity', { con_hang: true, so_luong_ton: 0 }, 'in', false],
];

for (const [description, product, expectedState, expectedOut] of cases) {
  assert.equal(getStockState(product), expectedState, description);
  assert.equal(isOutOfStock(product), expectedOut, description);
}

const response = fromApiResponse('/products', {
  products: [{ id: 34, ten_san_pham: 'Bia Budweiser', con_hang: true }],
});
const adaptedBudweiser = response.products[0];
assert.equal(adaptedBudweiser.so_luong_ton, null, 'the public adapter must not invent a stock quantity');
assert.equal(getStockState(adaptedBudweiser), 'in', 'the product card must treat Budweiser as in stock');
assert.equal(isOutOfStock(adaptedBudweiser), false, 'the product card must not show Budweiser as sold out');

console.log(`Passed ${cases.length + 3} stock state assertions.`);
