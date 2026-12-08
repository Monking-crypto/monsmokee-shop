import assert from 'node:assert/strict';
import {
  getAdminStock,
  validateInitialStock,
} from '../assets/js/core/admin-stock.js';

assert.deepEqual(getAdminStock({
  so_luong_ton: 50,
  so_luong_kha_dung: 8,
  so_luong_het_han: 4,
  so_lo: 3,
  muc_ton_toi_thieu: 10,
}), { available: 8, expired: 4, lots: 3, threshold: 10 });
assert.deepEqual(getAdminStock({
  so_luong_ton: 50,
  so_luong_kha_dung: 0,
  so_luong_het_han: 0,
  so_lo: 1,
}), { available: 0, expired: 0, lots: 1, threshold: null });
assert.deepEqual(getAdminStock({ so_luong_ton: 20 }), {
  available: null,
  expired: null,
  lots: null,
  threshold: null,
});
assert.deepEqual(getAdminStock({
  so_luong_kha_dung: '12',
  so_luong_het_han: -1,
  so_lo: 1.5,
}), { available: 12, expired: null, lots: null, threshold: null });
assert.deepEqual(validateInitialStock(0, '', '', '2026-12-06'), {});
assert.deepEqual(validateInitialStock(3, '', '', '2026-12-06'), {
  ngay_san_xuat: 'Ngày sản xuất không hợp lệ.',
  han_su_dung: 'Hạn sử dụng không hợp lệ.',
});
assert.deepEqual(validateInitialStock(3, '2026-12-01', '2026-12-07', '2026-12-06'), {});
assert.deepEqual(validateInitialStock(3, '2026-12-08', '2026-12-07', '2026-12-06'), {
  ngay_san_xuat: 'Ngày sản xuất không được ở tương lai.',
  han_su_dung: 'Hạn sử dụng phải sau ngày sản xuất.',
});
assert.deepEqual(validateInitialStock(3, '2026-12-01', '2026-12-06', '2026-12-06'), {
  han_su_dung: 'Hạn sử dụng phải còn hiệu lực.',
});

console.log('admin-stock.test.mjs: all assertions passed');
