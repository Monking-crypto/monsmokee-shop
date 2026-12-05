// format.js - định dạng tiền, ngày, bỏ dấu tiếng Việt
const vnd = new Intl.NumberFormat('vi-VN');
const HCMC_TIME_ZONE = 'Asia/Ho_Chi_Minh';
const DATETIME_PARTS_FORMATTER = new Intl.DateTimeFormat('en-GB', {
  timeZone: HCMC_TIME_ZONE,
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
});

export const formatVnd = (n) => {
  const value = Number(n);
  return `${vnd.format(Number.isSafeInteger(value) ? value : 0)}đ`;
};

function isValidDateParts(year, month, day) {
  const date = new Date(Date.UTC(year, month - 1, day));
  return date.getUTCFullYear() === year
    && date.getUTCMonth() + 1 === month
    && date.getUTCDate() === day;
}

export function parseDateVN(value) {
  const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(String(value ?? '').trim());
  if (!match) return null;
  const [, dayText, monthText, yearText] = match;
  const y = Number(yearText);
  const m = Number(monthText);
  const d = Number(dayText);
  return isValidDateParts(y, m, d) ? { y, m, d } : null;
}

function parseIsoDate(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  if (!match) return null;
  const [, yearText, monthText, dayText] = match;
  const y = Number(yearText);
  const m = Number(monthText);
  const d = Number(dayText);
  return isValidDateParts(y, m, d) ? { y, m, d } : null;
}

function datePartsFromDate(date) {
  if (!(date instanceof Date) || Number.isNaN(date.getTime())) return null;
  const parts = DATETIME_PARTS_FORMATTER.formatToParts(date);
  const result = Object.fromEntries(parts
    .filter((part) => part.type !== 'literal')
    .map((part) => [part.type, part.value]));
  return { y: Number(result.year), m: Number(result.month), d: Number(result.day),
    hour: Number(result.hour), minute: Number(result.minute) };
}

function formatApiDate(parts) {
  return `${String(parts.y).padStart(4, '0')}-${String(parts.m).padStart(2, '0')}-${String(parts.d).padStart(2, '0')}`;
}

function localDateTimeParts(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/.exec(value);
  if (!match) return null;
  const [, yearText, monthText, dayText, hourText, minuteText, secondText = '00'] = match;
  const parts = { y: Number(yearText), m: Number(monthText), d: Number(dayText),
    hour: Number(hourText), minute: Number(minuteText), second: Number(secondText) };
  if (!isValidDateParts(parts.y, parts.m, parts.d)
    || parts.hour > 23 || parts.minute > 59 || parts.second > 59) return null;
  return parts;
}

function hasTime(value) {
  if (value instanceof Date) return !Number.isNaN(value.getTime());
  return /(?:T|\s)\d{2}:\d{2}/.test(String(value ?? '').trim());
}

export function toApiDate(value) {
  if (value instanceof Date) {
    const parts = datePartsFromDate(value);
    return parts ? formatApiDate(parts) : '';
  }
  const raw = String(value ?? '').trim();
  const vnParts = parseDateVN(raw);
  if (vnParts) return formatApiDate(vnParts);
  if (raw.includes('/')) return '';
  const isoParts = parseIsoDate(raw);
  if (isoParts) return formatApiDate(isoParts);
  const localParts = localDateTimeParts(raw);
  if (localParts) return formatApiDate(localParts);
  const parsed = new Date(raw);
  const parts = datePartsFromDate(parsed);
  return parts ? formatApiDate(parts) : '';
}

export function toApiDateTime(value) {
  if (!hasTime(value)) return '';
  if (value instanceof Date) {
    const parts = datePartsFromDate(value);
    return parts ? `${formatApiDate(parts)}T${String(parts.hour).padStart(2, '0')}:${String(parts.minute).padStart(2, '0')}` : '';
  }
  const raw = String(value ?? '').trim();
  const vnMatch = /^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}):(\d{2})$/.exec(raw);
  if (vnMatch) {
    const [, day, month, year, hour, minute] = vnMatch;
    const dateParts = parseDateVN(`${day}/${month}/${year}`);
    if (!dateParts || Number(hour) > 23 || Number(minute) > 59) return '';
    return `${formatApiDate(dateParts)}T${hour}:${minute}`;
  }
  if (raw.includes('/')) return '';
  const localParts = localDateTimeParts(raw);
  if (localParts) {
    return `${formatApiDate(localParts)}T${String(localParts.hour).padStart(2, '0')}:${String(localParts.minute).padStart(2, '0')}`;
  }
  const parsed = new Date(raw);
  const parts = datePartsFromDate(parsed);
  return parts ? `${formatApiDate(parts)}T${String(parts.hour).padStart(2, '0')}:${String(parts.minute).padStart(2, '0')}` : '';
}

export function fromApiDate(value) {
  const apiDate = toApiDate(value);
  const parts = parseIsoDate(apiDate);
  return parts
    ? `${String(parts.d).padStart(2, '0')}/${String(parts.m).padStart(2, '0')}/${String(parts.y).padStart(4, '0')}`
    : '';
}

export function fromApiDateTime(value) {
  const apiDateTime = toApiDateTime(value);
  return apiDateTime ? `${fromApiDate(apiDateTime)} ${apiDateTime.slice(11, 16)}` : '';
}

export function formatDate(value, withTime = false) {
  if (withTime) return formatDateTime(value);
  return fromApiDate(value);
}

export function formatTime(value) {
  const dateTime = toApiDateTime(value);
  return dateTime ? dateTime.slice(11, 16) : '';
}

export function formatDateTime(value) {
  return fromApiDateTime(value);
}

export function formatPromotionDate(value) {
  return hasTime(value) ? formatDateTime(value) : formatDate(value);
}

export function removeAccents(s) {
  return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D');
}
export const normalizeKeyword = (s) => removeAccents(s).toLowerCase().replace(/\s+/g, ' ').trim();
export function maskEmail(email) {
  const [u = '', d = ''] = String(email).split('@');
  return `${u.slice(0, 2)}***@${d}`;
}
