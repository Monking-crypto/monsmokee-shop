import assert from 'node:assert/strict';
import { toApiRequest } from '../assets/js/core/adapters.js';

const preference = 'TRONG_NGAY_HOAC_NGAY_MAI';
assert.deepEqual(toApiRequest('/checkout/preview', {
  hinh_thuc_nhan: 'GIAO_HANG',
  khu_vuc_id: 3,
  kieu_gio_giao: preference,
}, 'POST'), {
  hinh_thuc_nhan: 'GIAO_HANG',
  khu_vuc_id: 3,
  kieu_gio_giao: preference,
});
assert.deepEqual(toApiRequest('/checkout/preview', {
  hinh_thuc_nhan: 'CLICK_COLLECT',
}, 'POST'), {
  hinh_thuc_nhan: 'CLICK_COLLECT',
});

const order = toApiRequest('/orders', {
  hinh_thuc_nhan: 'GIAO_HANG',
  ten_nguoi_nhan: 'Test Customer',
  so_dien_thoai: '0900000000',
  kieu_gio_giao: preference,
}, 'POST');
assert.equal(order.kieu_gio_giao, preference);
assert.equal('kieu_gio_giao' in toApiRequest('/orders', {
  hinh_thuc_nhan: 'CLICK_COLLECT',
  ten_nguoi_nhan: 'Test Customer',
  so_dien_thoai: '0900000000',
  lich_hen: '2026-12-08T10:00',
}, 'POST'), false);

console.log('order-delivery-adapter.test.mjs: all assertions passed');
