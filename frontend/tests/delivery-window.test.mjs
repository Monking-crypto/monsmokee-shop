import assert from 'node:assert/strict';
import {
  deliveryTimeOptions,
  normalizeDeliveryWindows,
  suggestedDeliveryWindows,
  validateDeliveryWindow,
} from '../assets/js/core/delivery-window.js';

const windows = [
  { gio_bat_dau: '07:00', gio_ket_thuc: '12:00' },
  { gio_bat_dau: '13:00', gio_ket_thuc: '21:30' },
];
const now = '2026-12-07T10:07';

assert.deepEqual(normalizeDeliveryWindows([...windows, { gio_bat_dau: 'x', gio_ket_thuc: '13:00' }]), [
  { start: 420, end: 720 },
  { start: 780, end: 1290 },
]);
assert.deepEqual(deliveryTimeOptions('2026-12-07', windows, now).slice(0, 3), ['10:15', '10:30', '10:45']);
assert.equal(deliveryTimeOptions('2026-12-07', windows, now).includes('12:00'), false);
assert.equal(deliveryTimeOptions('2026-12-07', windows, now).includes('12:15'), false);
assert.deepEqual(deliveryTimeOptions('2026-12-07', windows, now, {
  kind: 'end',
  startTime: '11:30',
}), ['11:45', '12:00']);
assert.deepEqual(suggestedDeliveryWindows('2026-12-07', windows, now), [
  { from: '10:15', to: '12:00' },
  { from: '13:00', to: '15:00' },
  { from: '15:00', to: '17:00' },
  { from: '17:00', to: '19:00' },
  { from: '19:00', to: '21:00' },
  { from: '21:00', to: '21:30' },
]);

const valid = (from, to, referenceNow = now) => validateDeliveryWindow(from, to, {
  now: referenceNow,
  windows,
});
assert.equal(valid('2026-12-07T10:15', '2026-12-07T12:00'), null);
assert.equal(valid('2026-12-08T13:00', '2026-12-08T16:00'), null);
assert.equal(valid('2026-12-06T10:15', '2026-12-06T11:00')?.field, 'from');
assert.equal(valid('2026-12-09T10:00', '2026-12-09T11:00')?.field, 'from');
assert.equal(valid('2026-12-07T10:15', '2026-12-08T11:00')?.field, 'to');
assert.equal(valid('2026-12-07T10:15', '2026-12-07T10:15')?.field, 'to');
assert.equal(valid('2026-12-07T10:15', '2026-12-07T13:15')?.field, 'to');
assert.equal(valid('2026-12-07T11:30', '2026-12-07T13:00')?.field, 'to');
assert.equal(valid('2026-12-07T09:00', '2026-12-07T10:00')?.field, 'from');
assert.equal(valid('2026-02-30T10:00', '2026-02-30T11:00')?.field, 'from');

console.log('delivery-window.test.mjs: all assertions passed');
