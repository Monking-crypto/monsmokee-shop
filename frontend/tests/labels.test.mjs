import assert from 'node:assert/strict';
import {
  labelOf,
  ORDER_STATUS_LABELS,
  PAYMENT_METHOD_LABELS,
  PROMOTION_TYPE_LABELS,
  STOCK_TRANSACTION_LABELS,
  USER_ROLE_LABELS,
} from '../assets/js/core/constants.js';

const backendTransactionTypes = ['NHAP_KHO', 'BAN_HANG', 'HUY_DON', 'DIEU_CHINH', 'TON_DAU_KY'];
for (const type of backendTransactionTypes) {
  assert.ok(STOCK_TRANSACTION_LABELS[type], `${type} must have a Vietnamese label`);
  assert.equal(labelOf(STOCK_TRANSACTION_LABELS, type), STOCK_TRANSACTION_LABELS[type]);
}

assert.equal(labelOf(ORDER_STATUS_LABELS, 'CHO_XU_LY'), 'Chờ xử lý');
assert.equal(labelOf(PAYMENT_METHOD_LABELS, 'COD'), 'Thanh toán khi nhận hàng (COD)');
assert.equal(labelOf(PROMOTION_TYPE_LABELS, 'THU_SAU'), 'Siêu sale Thứ 6');
assert.equal(labelOf(USER_ROLE_LABELS, 'Admin'), 'Quản trị viên');
assert.equal(labelOf({}, 'MA_CHUA_BIET'), 'Ma Chua Biet');

console.log('labels.test.mjs: all assertions passed');
