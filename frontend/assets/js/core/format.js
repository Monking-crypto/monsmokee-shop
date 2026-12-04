// format.js - định dạng tiền, ngày, bỏ dấu tiếng Việt
const vnd = new Intl.NumberFormat('vi-VN');
export const formatVnd = (n) => {
  const value = Number(n);
  return `${vnd.format(Number.isSafeInteger(value) ? value : 0)}đ`;
};

function parseDate(value) {
  if (value instanceof Date) return value;
  const raw = String(value ?? '').trim();
  if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) return new Date(`${raw}T00:00:00+07:00`);
  if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(?::\d{2})?$/.test(raw)) {
    return new Date(`${raw.replace(' ', 'T')}+07:00`);
  }
  return new Date(raw);
}

export function formatDate(value, withTime = false) {
  const d = parseDate(value);
  if (Number.isNaN(d.getTime())) return '';
  return new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Ho_Chi_Minh',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    ...(withTime ? { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' } : {}),
  }).format(d).replace(',', '');
}
export function formatPromotionDate(value) {
  if (value === null || value === undefined || value === '') return '';
  const raw = value instanceof Date ? value.toISOString() : String(value).trim();
  const localMatch = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?$/.exec(raw);
  if (localMatch) {
    const [, year, month, day, hour, minute] = localMatch;
    const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
    if (date.getUTCFullYear() !== Number(year)
      || date.getUTCMonth() + 1 !== Number(month)
      || date.getUTCDate() !== Number(day)
      || (hour !== undefined && (Number(hour) > 23 || Number(minute) > 59))) return '';
    const formattedDate = `${day}/${month}/${year}`;
    return hour === undefined ? formattedDate : `${formattedDate} ${hour}:${minute}`;
  }

  const date = new Date(raw);
  if (Number.isNaN(date.getTime())) return '';
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Ho_Chi_Minh',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(date).filter((part) => part.type !== 'literal')
    .map((part) => [part.type, part.value]));
  const formattedDate = `${parts.day}/${parts.month}/${parts.year}`;
  return /[T ]\d{2}:\d{2}/.test(raw)
    ? `${formattedDate} ${parts.hour}:${parts.minute}`
    : formattedDate;
}
export function removeAccents(s) {
  return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D');
}
export const normalizeKeyword = (s) => removeAccents(s).toLowerCase().replace(/\s+/g, ' ').trim();
export function maskEmail(email) {
  const [u = '', d = ''] = String(email).split('@');
  return `${u.slice(0, 2)}***@${d}`;
}
