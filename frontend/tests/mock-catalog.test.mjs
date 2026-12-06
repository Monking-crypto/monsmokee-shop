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

const { handle, setMockAdminAuthenticated } = await import('../assets/js/core/mock.js');
const assertPublicProduct = (product) => {
  assert.equal(typeof product.con_hang, 'boolean');
  assert.equal(Object.hasOwn(product, 'so_luong_ton'), false);
  assert.equal(Object.hasOwn(product, 'so_luong_kha_dung'), false);
  assert.equal(Object.hasOwn(product, 'so_luong_het_han'), false);
  assert.equal(Object.hasOwn(product, 'so_lo'), false);
};

const list = await handle('GET', '/products?page=1&per_page=50');
assert.ok(list.success);
assert.ok(list.data.products.length > 0);
list.data.products.forEach(assertPublicProduct);
assert.ok(list.data.products.some((product) => product.con_hang === false));

const detail = await handle('GET', `/products/${list.data.products[0].id}`);
assert.ok(detail.success);
assertPublicProduct(detail.data.product);

setMockAdminAuthenticated(true);
const adminProducts = await handle('GET', '/admin/products?page=1&per_page=20');
assert.ok(adminProducts.success);
assert.ok(adminProducts.data.products.length > 0);
adminProducts.data.products.forEach((product) => {
  assert.equal(Number.isSafeInteger(product.so_luong_kha_dung), true);
  assert.equal(Number.isSafeInteger(product.so_luong_het_han), true);
  assert.equal(Number.isSafeInteger(product.so_lo), true);
});
const today = new Date();
const shiftDate = (offset) => {
  const date = new Date(today.getFullYear(), today.getMonth(), today.getDate() + offset);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};
const mockProduct = {
  danh_muc_id: 1,
  gia: 1000,
  don_vi_tinh: 'gói',
};
const zeroStock = await handle('POST', '/admin/products', {
  ...mockProduct,
  ten: 'test_zero_stock_product',
  so_luong_ton: 0,
});
assert.ok(zeroStock.success);
const missingLotDates = await handle('POST', '/admin/products', {
  ...mockProduct,
  ten: 'test_missing_lot_dates',
  so_luong_ton: 2,
});
assert.equal(missingLotDates.success, false);
assert.equal(missingLotDates.status, 422);
assert.ok(missingLotDates.errors.ngay_san_xuat);
assert.ok(missingLotDates.errors.han_su_dung);
const positiveStock = await handle('POST', '/admin/products', {
  ...mockProduct,
  ten: 'test_initial_lot_product',
  so_luong_ton: 2,
  ngay_san_xuat: shiftDate(-1),
  han_su_dung: shiftDate(10),
});
assert.ok(positiveStock.success);
const putStock = await handle('PUT', `/admin/products/${zeroStock.data.id}`, {
  ten: 'test_zero_stock_product',
  so_luong_ton: 0,
});
assert.equal(putStock.success, false);
assert.equal(putStock.status, 422);
console.log(`Admin mock stock contract assertions passed (IDs: ${zeroStock.data.id}, ${positiveStock.data.id}).`);
setMockAdminAuthenticated(false);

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
