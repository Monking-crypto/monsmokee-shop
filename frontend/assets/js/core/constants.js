export const STOCK_TRANSACTION_LABELS = Object.freeze({
  NHAP_KHO: 'Nhập hàng',
  BAN_HANG: 'Bán hàng',
  HUY_DON: 'Hủy đơn',
  DIEU_CHINH: 'Điều chỉnh tồn kho',
  TON_DAU_KY: 'Tồn đầu kỳ',
});

export const STOCK_REFERENCE_LABELS = Object.freeze({
  PHIEU_NHAP: 'Phiếu nhập',
  DON_HANG: 'Đơn hàng',
  DIEU_CHINH: 'Điều chỉnh',
});

export const ORDER_STATUS_LABELS = Object.freeze({
  CHO_XU_LY: 'Chờ xử lý',
  DANG_GIAO: 'Đang giao',
  CHO_LAY_HANG: 'Chờ lấy hàng',
  THANH_CONG: 'Thành công',
  DA_HUY: 'Đã hủy',
  cho_xu_ly: 'Chờ xử lý',
  dang_giao: 'Đang giao',
  cho_lay_hang: 'Chờ lấy hàng',
  thanh_cong: 'Thành công',
  da_huy: 'Đã hủy',
});

export const ORDER_STATUS_META = Object.freeze({
  CHO_XU_LY: Object.freeze({ label: 'Chờ xử lý', icon: 'bi-clock-history', className: 'cho_xu_ly' }),
  DANG_GIAO: Object.freeze({ label: 'Đang giao', icon: 'bi-truck', className: 'dang_giao' }),
  CHO_LAY_HANG: Object.freeze({ label: 'Chờ lấy hàng', icon: 'bi-bag-check', className: 'cho_lay_hang' }),
  THANH_CONG: Object.freeze({ label: 'Thành công', icon: 'bi-check-circle', className: 'thanh_cong' }),
  DA_HUY: Object.freeze({ label: 'Đã hủy', icon: 'bi-x-circle', className: 'da_huy' }),
});

export const ORDER_RECEIVE_LABELS = Object.freeze({
  COD: 'Giao hàng',
  CLICK_COLLECT: 'Nhận tại cửa hàng',
  GIAO_HANG: 'Giao hàng',
  delivery: 'Giao hàng',
  cod: 'Giao hàng',
  click_collect: 'Nhận tại cửa hàng',
});

export const PAYMENT_METHOD_LABELS = Object.freeze({
  COD: 'Thanh toán khi nhận hàng (COD)',
  cod: 'Thanh toán khi nhận hàng (COD)',
});

export const USER_ROLE_LABELS = Object.freeze({
  Admin: 'Quản trị viên',
  Customer: 'Khách hàng',
  admin: 'Quản trị viên',
  customer: 'Khách hàng',
});

export const PROMOTION_TYPE_LABELS = Object.freeze({
  THU_SAU: 'Siêu sale Thứ 6',
  CAN_HAN: 'Cận hạn',
  KHAC: 'Khác',
});

export const RECEIPT_STATUS_LABELS = Object.freeze({
  HOAN_THANH: 'Hoàn thành',
  DA_HUY: 'Đã hủy',
});

const warnedCodes = new Set();

export function labelOf(map, code) {
  const raw = String(code ?? '').trim();
  if (!raw) return '';
  if (Object.prototype.hasOwnProperty.call(map, raw)) return map[raw];
  const upper = raw.toUpperCase();
  if (Object.prototype.hasOwnProperty.call(map, upper)) return map[upper];

  if (typeof location !== 'undefined'
    && (location.hostname === 'localhost' || location.hostname === '127.0.0.1')
    && !warnedCodes.has(raw)) {
    warnedCodes.add(raw);
    console.warn(`Chưa có nhãn tiếng Việt cho mã: ${raw}`);
  }
  return raw.replace(/_/g, ' ').toLowerCase().replace(/(^| )(\p{L})/gu,
    (_, prefix, letter) => `${prefix}${letter.toUpperCase()}`);
}
