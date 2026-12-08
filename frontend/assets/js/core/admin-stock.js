import { toApiDate } from './format.js';

function nonNegativeInteger(value) {
  if (value === null || value === undefined || value === '') return null;
  const quantity = Number(value);
  return Number.isSafeInteger(quantity) && quantity >= 0 ? quantity : null;
}

export function getAdminStock(product) {
  return {
    available: nonNegativeInteger(product?.so_luong_kha_dung),
    expired: nonNegativeInteger(product?.so_luong_het_han),
    lots: nonNegativeInteger(product?.so_lo),
    threshold: nonNegativeInteger(product?.muc_ton_toi_thieu),
  };
}

export function validateInitialStock(quantity, manufactureDate, expiryDate, today) {
  const errors = {};
  if (!Number.isSafeInteger(quantity) || quantity < 0 || quantity > 2147483647) {
    errors.so_luong_ton = 'Tồn kho ban đầu phải là số nguyên từ 0 đến 2.147.483.647.';
    return errors;
  }
  if (quantity === 0) return errors;

  const manufacture = toApiDate(manufactureDate);
  const expiry = toApiDate(expiryDate);
  if (!manufacture) errors.ngay_san_xuat = 'Ngày sản xuất không hợp lệ.';
  else if (manufacture > today) errors.ngay_san_xuat = 'Ngày sản xuất không được ở tương lai.';
  if (!expiry) errors.han_su_dung = 'Hạn sử dụng không hợp lệ.';
  else if (expiry <= today) errors.han_su_dung = 'Hạn sử dụng phải còn hiệu lực.';
  else if (manufacture && expiry <= manufacture) errors.han_su_dung = 'Hạn sử dụng phải sau ngày sản xuất.';
  return errors;
}
