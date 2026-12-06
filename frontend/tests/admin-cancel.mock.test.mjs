import assert from 'node:assert/strict';

const storage = new Map();
globalThis.location = {
  pathname: '/monsmokee-shop/frontend/admin/chi-tiet-don-hang.html',
  origin: 'http://localhost',
  hostname: 'localhost',
};
globalThis.localStorage = {
  getItem: (key) => storage.get(key) ?? null,
  setItem: (key, value) => storage.set(key, String(value)),
  removeItem: (key) => storage.delete(key),
};

const { handle, setMockAdminAuthenticated } = await import('../assets/js/core/mock.js');
setMockAdminAuthenticated(true);
const orders = await handle('GET', '/admin/orders?page=1&per_page=20');
assert.ok(orders.success);
const order = orders.data.items.find((item) =>
  ['cho_xu_ly', 'dang_giao', 'cho_lay_hang'].includes(item.trang_thai));
assert.ok(order);

const path = `/admin/orders/${order.id}/cancel`;
const emptyReason = await handle('PATCH', path, { ly_do: '   ' });
assert.equal(emptyReason.status, 422);
assert.ok(emptyReason.errors.ly_do);

const longReason = await handle('PATCH', path, { ly_do: 'x'.repeat(256) });
assert.equal(longReason.status, 422);
assert.ok(longReason.errors.ly_do);

const unicodeLongReason = await handle('PATCH', path, { ly_do: '🌋'.repeat(256) });
assert.equal(unicodeLongReason.status, 422);

const reason = '🌋'.repeat(255);
const cancelled = await handle('PATCH', path, { ly_do: reason });
assert.ok(cancelled.success);
assert.equal(cancelled.data.ly_do_huy, reason);
assert.equal(cancelled.data.trang_thai, 'da_huy');

const repeatedCancel = await handle('PATCH', path, { ly_do: 'Test' });
assert.equal(repeatedCancel.status, 422);
setMockAdminAuthenticated(false);

console.log(`admin-cancel.mock.test.mjs: all assertions passed (mock order ${order.id})`);
