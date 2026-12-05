import assert from 'node:assert/strict';

const storage = new Map();
globalThis.location = {
  pathname: '/monsmokee-shop/frontend/index.html',
  origin: 'http://localhost',
  hostname: 'localhost',
};
globalThis.localStorage = {
  getItem: (key) => storage.get(key) ?? null,
  setItem: (key, value) => storage.set(key, String(value)),
  removeItem: (key) => storage.delete(key),
};

const { handle } = await import('../assets/js/core/mock.js');
const assertPublicProduct = (product) => {
  assert.equal(typeof product.con_hang, 'boolean');
  assert.equal(Object.hasOwn(product, 'so_luong_ton'), false);
};

const list = await handle('GET', '/products?page=1&per_page=50');
assert.ok(list.success);
assert.ok(list.data.products.length > 0);
list.data.products.forEach(assertPublicProduct);
assert.ok(list.data.products.some((product) => product.con_hang === false));

const detail = await handle('GET', `/products/${list.data.products[0].id}`);
assert.ok(detail.success);
assertPublicProduct(detail.data.product);

const suggestions = await handle('GET', `/products/${list.data.products[0].id}/suggestions`);
assert.ok(suggestions.success);
suggestions.data.suggestions.forEach(assertPublicProduct);

const home = await handle('GET', '/home');
home.data.friday_sale.products.forEach(assertPublicProduct);
home.data.near_expiry.forEach(assertPublicProduct);
home.data.best_sellers.forEach(assertPublicProduct);
home.data.suggested.forEach(assertPublicProduct);
home.data.sections.forEach((section) => section.products.forEach(assertPublicProduct));

storage.set('ms_dev_friday', '1');
const promotion = await handle('GET', '/promotions/active');
promotion.data.promotions.flatMap((item) => item.products).forEach(assertPublicProduct);

console.log('Passed mock public catalog shape assertions.');
