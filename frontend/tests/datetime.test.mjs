import assert from 'node:assert/strict';

const nativeDateTimeFormat = Intl.DateTimeFormat;
let defaultLocale = 'en-US';
Intl.DateTimeFormat = function DateTimeFormat(locales, options) {
  return new nativeDateTimeFormat(locales ?? defaultLocale, options);
};
Object.setPrototypeOf(Intl.DateTimeFormat, nativeDateTimeFormat);
Intl.DateTimeFormat.prototype = nativeDateTimeFormat.prototype;

const {
  formatDate,
  formatDateTime,
  formatTime,
  fromApiDate,
  fromApiDateTime,
  parseDateVN,
  toApiDate,
  toApiDateTime,
} = await import('../assets/js/core/format.js');

assert.equal(formatDate('2026-12-05'), '05/12/2026');
assert.equal(formatDateTime('2026-12-05T00:47:00Z'), '05/12/2026 07:47');
assert.equal(formatTime('2026-12-05 13:47:00'), '13:47');

defaultLocale = 'vi-VN';
assert.equal(formatDate('2026-12-05'), '05/12/2026');
assert.equal(formatDateTime('2026-12-05T00:47:00Z'), '05/12/2026 07:47');

assert.deepEqual(parseDateVN('05/12/2026'), { y: 2026, m: 12, d: 5 });
assert.deepEqual(parseDateVN('29/02/2028'), { y: 2028, m: 2, d: 29 });
for (const value of ['29/02/2027', '31/04/2026', '1/1/2026', 'abc']) {
  assert.equal(parseDateVN(value), null, `${value} must be rejected`);
}

assert.equal(toApiDate('05/12/2026'), '2026-12-05');
assert.equal(toApiDate('1/1/2026'), '');
assert.equal(toApiDateTime('05/12/2026 13:47'), '2026-12-05T13:47');
assert.equal(toApiDateTime('1/1/2026 13:47'), '');
assert.equal(toApiDateTime('2026-12-05 13:47:00'), '2026-12-05T13:47');
assert.equal(fromApiDate('2026-12-05'), '05/12/2026');
assert.equal(fromApiDateTime('2026-12-05T13:47'), '05/12/2026 13:47');
assert.equal(formatDate('invalid'), '');
assert.equal(formatTime('invalid'), '');
assert.equal(formatDateTime('invalid'), '');

console.log('datetime.test.mjs: all assertions passed');
