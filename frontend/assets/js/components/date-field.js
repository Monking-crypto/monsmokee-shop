import { fromApiDate, parseDateVN, toApiDate } from '../core/format.js';
import { formatDateInput } from '../core/date-input.js';

const WEEKDAYS = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
const MONTHS = ['Tháng 1', 'Tháng 2', 'Tháng 3', 'Tháng 4', 'Tháng 5', 'Tháng 6',
  'Tháng 7', 'Tháng 8', 'Tháng 9', 'Tháng 10', 'Tháng 11', 'Tháng 12'];
const calendars = new Set();
let outsideClickListenerAdded = false;

function registerCalendar(root, calendar, close) {
  calendars.add({ root, calendar, close });
  if (outsideClickListenerAdded) return;
  document.addEventListener('click', (event) => {
    calendars.forEach((instance) => {
      if (!instance.root.isConnected) {
        calendars.delete(instance);
      } else if (!instance.root.contains(event.target) && !instance.calendar.hidden) {
        instance.close(true);
      }
    });
  });
  outsideClickListenerAdded = true;
}

function partsFromApiDate(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  return match ? { year: Number(match[1]), month: Number(match[2]), day: Number(match[3]) } : null;
}

function apiDateFromParts(year, month, day) {
  return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function shiftDate(value, days) {
  const parts = partsFromApiDate(value);
  if (!parts) return '';
  const date = new Date(Date.UTC(parts.year, parts.month - 1, parts.day + days));
  return apiDateFromParts(date.getUTCFullYear(), date.getUTCMonth() + 1, date.getUTCDate());
}

function boundsFor(options) {
  const min = typeof options.min === 'function' ? options.min() : options.min;
  const max = typeof options.max === 'function' ? options.max() : options.max;
  return { min: toApiDate(min), max: toApiDate(max) };
}

function defineValue(root, getValue, setValue) {
  Object.defineProperty(root, 'value', { configurable: true, get: getValue, set: setValue });
}

function buildDateControl(root, options = {}) {
  const id = root.id || `ms-date-${Math.random().toString(36).slice(2)}`;
  const name = options.name || root.dataset.name || '';
  const label = options.label || root.getAttribute('aria-label') || 'Ngày';
  const required = options.required === true;
  const inputId = `${id}-display`;
  root.classList.add('ms-date-field');
  root.setAttribute('data-date-field', '');
  root.innerHTML = `<div class="ms-date-field__control">
      <input id="${inputId}" class="ms-date-field__input" type="text" inputmode="numeric"
        autocomplete="off" placeholder="dd/mm/yyyy" maxlength="10" aria-label="${label}"
        aria-describedby="${id}-error"
        aria-required="${required}" ${required ? 'required' : ''}>
      <button class="ms-date-field__toggle" type="button" aria-label="Mở lịch" aria-haspopup="dialog"
        aria-expanded="false" aria-controls="${id}-calendar"><i class="bi bi-calendar3" aria-hidden="true"></i></button>
    </div>
    <div id="${id}-calendar" class="ms-date-calendar" role="dialog" aria-label="Chọn ngày" hidden>
      <div class="ms-date-calendar__heading">
        <button type="button" data-calendar-prev aria-label="Tháng trước">‹</button>
        <strong data-calendar-month></strong>
        <button type="button" data-calendar-next aria-label="Tháng sau">›</button>
      </div>
      <div class="ms-date-calendar__week" role="row">${WEEKDAYS.map((day) => `<span role="columnheader">${day}</span>`).join('')}</div>
      <div class="ms-date-calendar__days" role="grid"></div>
      <div class="ms-date-calendar__actions">
        <button type="button" data-calendar-today>Hôm nay</button>
        ${required ? '' : '<button type="button" data-calendar-clear>Xóa</button>'}
      </div>
    </div>
    <small id="${id}-error" class="ms-date-field__error" aria-live="polite"></small>`;

  const input = root.querySelector('.ms-date-field__input');
  const toggle = root.querySelector('.ms-date-field__toggle');
  const calendar = root.querySelector('.ms-date-calendar');
  const daysContainer = root.querySelector('.ms-date-calendar__days');
  const error = root.querySelector('.ms-date-field__error');
  const hidden = name ? document.createElement('input') : null;
  if (hidden) {
    hidden.type = 'hidden';
    hidden.name = name;
    root.append(hidden);
  }

  let value = '';
  let selectedDate = '';
  let cursorDate = '';
  let shownYear = new Date().getFullYear();
  let shownMonth = new Date().getMonth() + 1;

  const inRange = (date) => {
    const { min, max } = boundsFor(options);
    return (!min || date >= min) && (!max || date <= max);
  };
  const setError = (message) => {
    error.textContent = message;
    input.setAttribute('aria-invalid', message ? 'true' : 'false');
  };
  const emitChange = () => {
    if (hidden) hidden.value = value;
    root.dispatchEvent(new Event('change', { bubbles: true }));
  };
  const setDate = (date, notify = true) => {
    const parsed = toApiDate(date);
    value = parsed && inRange(parsed) ? parsed : '';
    selectedDate = value;
    input.value = value ? fromApiDate(value) : '';
    if (value) {
      const parts = partsFromApiDate(value);
      shownYear = parts.year;
      shownMonth = parts.month;
    }
    setError('');
    if (notify) emitChange();
  };
  const dateError = () => {
    if (!input.value.trim()) return required ? 'Ngày không hợp lệ (dd/mm/yyyy)' : '';
    const date = toApiDate(input.value);
    if (!date) return 'Ngày không hợp lệ (dd/mm/yyyy)';
    const { min, max } = boundsFor(options);
    if (min && date < min) return `Ngày phải từ ${fromApiDate(min)} trở đi`;
    if (max && date > max) return `Ngày phải đến ${fromApiDate(max)}`;
    return '';
  };
  const validate = () => {
    const message = dateError();
    setError(message);
    if (!message) {
      value = input.value.trim() ? toApiDate(input.value) : '';
      selectedDate = value;
      if (hidden) hidden.value = value;
    }
    return !message;
  };

  function renderCalendar() {
    const label = `${MONTHS[shownMonth - 1]}, ${shownYear}`;
    root.querySelector('[data-calendar-month]').textContent = label;
    const firstWeekday = new Date(Date.UTC(shownYear, shownMonth - 1, 1)).getUTCDay();
    const offset = (firstWeekday + 6) % 7;
    const daysInMonth = new Date(Date.UTC(shownYear, shownMonth, 0)).getUTCDate();
    const todayValue = toApiDate(options.today ? options.today() : new Date());
    const cells = [];
    for (let index = 0; index < 42; index += 1) {
      const day = index - offset + 1;
      if (day < 1 || day > daysInMonth) {
        cells.push('<span class="ms-date-calendar__empty" role="gridcell"></span>');
        continue;
      }
      const date = apiDateFromParts(shownYear, shownMonth, day);
      const isToday = date === todayValue;
      const isSelected = date === selectedDate;
      const disabled = !inRange(date);
      const isCursor = date === cursorDate;
      const classes = [
        'ms-date-calendar__day',
        isToday ? 'is-today' : '',
        isSelected ? 'is-selected' : '',
        disabled ? 'is-disabled' : '',
      ].filter(Boolean).join(' ');
      cells.push(`<button type="button" class="${classes}" role="gridcell"
        data-calendar-date="${date}" aria-label="${day} ${MONTHS[shownMonth - 1]} ${shownYear}"
        aria-current="${isToday ? 'date' : 'false'}" aria-selected="${isSelected}"
        ${disabled ? 'disabled' : ''} tabindex="${isCursor ? '0' : '-1'}">${day}</button>`);
    }
    daysContainer.innerHTML = cells.join('');
  }

  function openCalendar(focusDate = '') {
    const anchor = partsFromApiDate(focusDate || selectedDate || toApiDate(options.today ? options.today() : new Date()));
    if (anchor) {
      shownYear = anchor.year;
      shownMonth = anchor.month;
      cursorDate = apiDateFromParts(anchor.year, anchor.month, anchor.day);
    }
    renderCalendar();
    calendar.hidden = false;
    toggle.setAttribute('aria-expanded', 'true');
    const cursor = daysContainer.querySelector('[tabindex="0"]:not(:disabled)')
      || daysContainer.querySelector('.ms-date-calendar__day:not(:disabled)');
    cursor?.focus();
  }

  function closeCalendar(returnFocus = false) {
    calendar.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
    if (returnFocus) input.focus();
  }

  function moveCursor(days) {
    const start = cursorDate || selectedDate || toApiDate(options.today ? options.today() : new Date());
    let next = shiftDate(start, days);
    const direction = Math.sign(days);
    for (let attempt = 0; next && !inRange(next) && attempt < 366; attempt += 1) {
      next = shiftDate(next, direction);
    }
    const parts = partsFromApiDate(next);
    if (!parts || !inRange(next)) return;
    cursorDate = next;
    shownYear = parts.year;
    shownMonth = parts.month;
    renderCalendar();
    daysContainer.querySelector(`[data-calendar-date="${cursorDate}"]`)?.focus();
  }

  input.addEventListener('input', (event) => {
    formatDateInput(event);
    value = toApiDate(input.value);
    selectedDate = value;
    if (hidden) hidden.value = value;
    setError('');
    root.dispatchEvent(new Event('input', { bubbles: true }));
    emitChange();
  });
  input.addEventListener('blur', () => validate());
  input.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      openCalendar();
      moveCursor(event.key === 'ArrowDown' ? 1 : -1);
    } else if (event.key === 'Enter' && calendar.hidden) {
      event.preventDefault();
      if (parseDateVN(input.value)) validate();
      else openCalendar();
    } else if (event.key === 'Escape' && !calendar.hidden) {
      event.preventDefault();
      closeCalendar(true);
    }
  });
  toggle.addEventListener('click', () => {
    if (calendar.hidden) openCalendar();
    else closeCalendar(true);
  });
  root.querySelector('[data-calendar-prev]').addEventListener('click', () => {
    shownMonth -= 1;
    if (shownMonth < 1) { shownMonth = 12; shownYear -= 1; }
    renderCalendar();
  });
  root.querySelector('[data-calendar-next]').addEventListener('click', () => {
    shownMonth += 1;
    if (shownMonth > 12) { shownMonth = 1; shownYear += 1; }
    renderCalendar();
  });
  root.querySelector('[data-calendar-today]').addEventListener('click', () => {
    const today = toApiDate(options.today ? options.today() : new Date());
    if (today && inRange(today)) setDate(today);
    closeCalendar(true);
  });
  root.querySelector('[data-calendar-clear]')?.addEventListener('click', () => {
    setDate('');
    closeCalendar(true);
  });
  daysContainer.addEventListener('click', (event) => {
    const button = event.target.closest('[data-calendar-date]');
    if (!button || button.disabled) return;
    setDate(button.dataset.calendarDate);
    closeCalendar(true);
  });
  daysContainer.addEventListener('keydown', (event) => {
    const moves = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
    if (Object.hasOwn(moves, event.key)) {
      event.preventDefault();
      moveCursor(moves[event.key]);
    } else if (event.key === 'Escape') {
      event.preventDefault();
      closeCalendar(true);
    }
  });
  registerCalendar(root, calendar, closeCalendar);

  defineValue(root, () => {
    const date = toApiDate(input.value);
    return date && inRange(date) ? date : '';
  }, (next) => setDate(next, false));
  root.focus = () => input.focus();
  root.setBounds = (bounds = {}) => {
    if (Object.hasOwn(bounds, 'min')) options.min = bounds.min;
    if (Object.hasOwn(bounds, 'max')) options.max = bounds.max;
    value = root.value;
    selectedDate = value;
    if (hidden) hidden.value = value;
    if (!calendar.hidden) renderCalendar();
    validate();
  };
  root.validate = validate;
  root.dateInput = input;
  root.hiddenInput = hidden;
  if (options.value) setDate(options.value, false);
  return root;
}

export function mountDateField(root, options = {}) {
  return buildDateControl(root, options);
}

export { buildDateControl };
