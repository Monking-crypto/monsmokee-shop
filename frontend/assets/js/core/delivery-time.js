import { formatDate, formatTime } from './format.js';
import { normalizeDeliveryWindows } from './delivery-window.js';

const API_DATETIME_PATTERN = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2})(?::\d{2})?$/;
const TIME_PATTERN = /^([01]\d|2[0-3]):([0-5]\d)$/;

function canonicalDateTime(value) {
  if (typeof value !== 'string') return '';
  const match = API_DATETIME_PATTERN.exec(value.trim());
  if (!match) return '';
  const [, date, hour, minute] = match;
  const [year, month, day] = date.split('-').map(Number);
  const parsedDate = new Date(Date.UTC(year, month - 1, day));
  if (parsedDate.getUTCFullYear() !== year
    || parsedDate.getUTCMonth() + 1 !== month
    || parsedDate.getUTCDate() !== day) return '';
  return `${date}T${hour}:${minute}`;
}

function minutesOfDay(value) {
  const match = TIME_PATTERN.exec(value);
  return match ? Number(match[1]) * 60 + Number(match[2]) : null;
}

function formatTimeOfDay(minutes) {
  return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

function nextDate(value) {
  const [year, month, day] = value.split('-').map(Number);
  const tomorrow = new Date(Date.UTC(year, month - 1, day + 1));
  return `${String(tomorrow.getUTCFullYear()).padStart(4, '0')}-${String(tomorrow.getUTCMonth() + 1).padStart(2, '0')}-${String(tomorrow.getUTCDate()).padStart(2, '0')}`;
}

function emptyResult(status) {
  return {
    status,
    requestedAt: '',
    isPast: false,
    isWithinBusinessHours: null,
    suggestedWindow: null,
    canPrefill: false,
  };
}

export function normalizeRequestedDeliveryTime(order, {
  now,
  windows = [],
  durationMinutes = 60,
} = {}) {
  if (!order || !Object.hasOwn(order, 'gio_mong_muon_nhan')) return emptyResult('missing');
  const rawValue = order.gio_mong_muon_nhan;
  if (rawValue === null || (typeof rawValue === 'string' && !rawValue.trim())) {
    return emptyResult('empty');
  }
  const requestedAt = canonicalDateTime(rawValue);
  if (!requestedAt) return emptyResult('invalid');

  const current = canonicalDateTime(now);
  const isPast = Boolean(current && requestedAt < current);
  const requestedTime = requestedAt.slice(11, 16);
  const requestedMinute = minutesOfDay(requestedTime);
  const businessWindows = normalizeDeliveryWindows(windows);
  const matchingWindow = businessWindows.find((window) =>
    requestedMinute >= window.start && requestedMinute < window.end);
  const isWithinBusinessHours = businessWindows.length
    ? Boolean(matchingWindow)
    : null;
  const length = Number.isInteger(durationMinutes) && durationMinutes > 0
    ? durationMinutes
    : 60;
  const endMinute = matchingWindow
    ? Math.min(requestedMinute + length, matchingWindow.end)
    : null;
  const suggestedWindow = matchingWindow
    ? {
      from: requestedAt,
      to: `${requestedAt.slice(0, 10)}T${formatTimeOfDay(endMinute)}`,
    }
    : null;

  return {
    status: 'provided',
    requestedAt,
    isPast,
    isWithinBusinessHours,
    suggestedWindow,
    canPrefill: Boolean(suggestedWindow && !isPast),
  };
}

export function deliveryDayLabel(value, now) {
  const requestedAt = canonicalDateTime(value);
  const current = canonicalDateTime(now);
  if (!requestedAt || !current) return '';
  if (requestedAt.slice(0, 10) === current.slice(0, 10)) return 'hôm nay';
  if (requestedAt.slice(0, 10) === nextDate(current.slice(0, 10))) return 'ngày mai';
  return '';
}

export function formatExpectedDelivery(from, to) {
  const start = canonicalDateTime(from);
  const end = canonicalDateTime(to);
  if (!start || !end) return '';
  const startDate = formatDate(start);
  const endDate = formatDate(end);
  if (!startDate || !endDate) return '';
  if (start.slice(0, 10) === end.slice(0, 10)) {
    return `Dự kiến giao: từ ${formatTime(start)} đến ${formatTime(end)} ngày ${startDate}`;
  }
  return `Dự kiến giao: từ ${formatTime(start)} ngày ${startDate} đến ${formatTime(end)} ngày ${endDate}`;
}
