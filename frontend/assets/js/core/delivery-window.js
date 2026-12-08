const TIME_PATTERN = /^([01]\d|2[0-3]):([0-5]\d)$/;
const DATETIME_PATTERN = /^(\d{4}-\d{2}-\d{2})T(\d{2}):(\d{2})$/;
const MINUTE_STEP = 15;

export const FALLBACK_DELIVERY_WINDOWS = [
  { gio_bat_dau: '07:00', gio_ket_thuc: '12:00' },
  { gio_bat_dau: '13:00', gio_ket_thuc: '21:30' },
];

function parseDateTime(value) {
  const match = DATETIME_PATTERN.exec(String(value ?? ''));
  if (!match) return null;
  const [, date, hour, minute] = match;
  const [year, month, day] = date.split('-').map(Number);
  const parsedDate = new Date(Date.UTC(year, month - 1, day));
  if (parsedDate.getUTCFullYear() !== year
    || parsedDate.getUTCMonth() + 1 !== month
    || parsedDate.getUTCDate() !== day) return null;
  return {
    date,
    minuteOfDay: Number(hour) * 60 + Number(minute),
    timestamp: Date.UTC(year, month - 1, day, Number(hour), Number(minute)),
  };
}

function parseTime(value) {
  const match = TIME_PATTERN.exec(String(value ?? ''));
  return match ? Number(match[1]) * 60 + Number(match[2]) : null;
}

function formatTime(minutes) {
  return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

function ceilToStep(minutes) {
  return Math.ceil(minutes / MINUTE_STEP) * MINUTE_STEP;
}

function dateAfter(date, days) {
  const [year, month, day] = date.split('-').map(Number);
  const next = new Date(Date.UTC(year, month - 1, day + days));
  return `${String(next.getUTCFullYear()).padStart(4, '0')}-${String(next.getUTCMonth() + 1).padStart(2, '0')}-${String(next.getUTCDate()).padStart(2, '0')}`;
}

export function normalizeDeliveryWindows(windows) {
  if (!Array.isArray(windows)) return [];
  return windows.map((window) => ({
    start: parseTime(window?.gio_bat_dau),
    end: parseTime(window?.gio_ket_thuc),
  })).filter((window) => window.start !== null
    && window.end !== null
    && window.end > window.start)
    .sort((left, right) => left.start - right.start);
}

export function deliveryTimeOptions(date, windows, now, { kind = 'start', startTime = '' } = {}) {
  const parsedNow = parseDateTime(now);
  if (!parsedNow || !/^\d{4}-\d{2}-\d{2}$/.test(date)) return [];
  const parsedWindows = normalizeDeliveryWindows(windows);
  const startMinute = parseTime(startTime);
  let selectedWindowIndex = -1;
  if (kind === 'end' && startMinute !== null) {
    selectedWindowIndex = parsedWindows.findIndex((window) =>
      startMinute >= window.start && startMinute < window.end);
    if (selectedWindowIndex < 0) return [];
  }

  const results = [];
  parsedWindows.forEach((window, index) => {
    if (kind === 'end' && index !== selectedWindowIndex) return;
    let first = kind === 'end' ? startMinute + MINUTE_STEP : window.start;
    let last = kind === 'end'
      ? Math.min(window.end, startMinute + 180)
      : window.end - MINUTE_STEP;
    if (kind !== 'end' && date === parsedNow.date) {
      first = Math.max(first, ceilToStep(parsedNow.minuteOfDay));
    }
    for (let minute = first; minute <= last; minute += MINUTE_STEP) {
      results.push(formatTime(minute));
    }
  });
  return results;
}

export function suggestedDeliveryWindows(date, windows, now, limit = 8) {
  const parsedNow = parseDateTime(now);
  if (!parsedNow || !/^\d{4}-\d{2}-\d{2}$/.test(date)) return [];
  const parsedWindows = normalizeDeliveryWindows(windows);
  const suggestions = [];
  parsedWindows.forEach((window) => {
    let start = date === parsedNow.date
      ? Math.max(window.start, ceilToStep(parsedNow.minuteOfDay))
      : window.start;
    while (start < window.end && suggestions.length < limit) {
      const end = Math.min(start + 120, window.end);
      if (end > start) {
        suggestions.push({ from: formatTime(start), to: formatTime(end) });
      }
      start += 120;
    }
  });
  return suggestions;
}

export function validateDeliveryWindow(fromValue, toValue, {
  now,
  windows,
  maxDurationHours = 3,
  daysAhead = 1,
  toleranceSeconds = 120,
} = {}) {
  const from = parseDateTime(fromValue);
  const to = parseDateTime(toValue);
  const current = parseDateTime(now);
  if (!from) return { field: 'from', message: 'Chọn ngày và giờ bắt đầu hợp lệ.' };
  if (!to) return { field: 'to', message: 'Chọn ngày và giờ kết thúc hợp lệ.' };
  if (!current) return { field: 'from', message: 'Không xác định được giờ hiện tại.' };
  if (from.date !== to.date) {
    return { field: 'to', message: 'Giờ bắt đầu và kết thúc phải cùng ngày.' };
  }
  const lastAllowedDate = dateAfter(current.date, daysAhead);
  if (from.date !== current.date && from.date !== lastAllowedDate) {
    return { field: 'from', message: 'Chỉ có thể lên lịch hôm nay hoặc ngày mai.' };
  }
  if (from.timestamp < current.timestamp - toleranceSeconds * 1000) {
    return { field: 'from', message: 'Giờ bắt đầu không được nằm trong quá khứ.' };
  }
  const durationMinutes = (to.timestamp - from.timestamp) / 60000;
  if (durationMinutes <= 0) {
    return { field: 'to', message: 'Giờ kết thúc phải sau giờ bắt đầu.' };
  }
  if (durationMinutes > maxDurationHours * 60) {
    return { field: 'to', message: `Khung giờ giao không được dài quá ${maxDurationHours} giờ.` };
  }
  const fromMinute = from.minuteOfDay;
  const toMinute = to.minuteOfDay;
  const withinOneWindow = normalizeDeliveryWindows(windows).some((window) =>
    fromMinute >= window.start && fromMinute < window.end && toMinute <= window.end);
  if (!withinOneWindow) {
    return { field: 'to', message: 'Khung giờ giao phải nằm trọn trong giờ hoạt động của cửa hàng.' };
  }
  return null;
}
