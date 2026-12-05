import { fromApiDateTime, toApiDateTime } from '../core/format.js';
import { buildDateControl } from './date-field.js';

function parseTime(value) {
  const match = /^(\d{2}):(\d{2})/.exec(String(value ?? ''));
  if (!match) return null;
  const hour = Number(match[1]);
  const minute = Number(match[2]);
  return hour < 24 && minute < 60 ? { hour, minute } : null;
}

function slotValues(options) {
  const step = Math.max(1, Number(options.minuteStep) || 15);
  const windows = Array.isArray(options.windows) && options.windows.length
    ? options.windows
    : [{ start: options.openTime || '00:00', end: options.closeTime || '23:59' }];
  const slots = new Set();
  windows.forEach((window) => {
    const start = parseTime(window.gio_bat_dau || window.start || options.openTime);
    const end = parseTime(window.gio_ket_thuc || window.end || options.closeTime);
    if (!start || !end) return;
    const startMinutes = start.hour * 60 + start.minute;
    const endMinutes = end.hour * 60 + end.minute;
    for (let minutes = startMinutes; minutes <= endMinutes; minutes += step) {
      slots.add(`${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`);
    }
  });
  return [...slots].sort();
}

export function mountDateTimeField(root, options = {}) {
  const id = root.id || `ms-datetime-${Math.random().toString(36).slice(2)}`;
  const name = options.name || root.dataset.name || '';
  root.classList.add('ms-date-time-field');
  root.setAttribute('role', 'group');
  if (options.label) root.setAttribute('aria-label', options.label);
  root.innerHTML = `<div class="ms-date-time-field__date" data-date-slot></div>
    <fieldset class="ms-date-time-field__time">
      <legend>Giờ nhận</legend>
      <label>Giờ<select data-hour aria-label="Giờ"><option value="">Giờ</option></select></label>
      <span aria-hidden="true">:</span>
      <label>Phút<select data-minute aria-label="Phút"><option value="">Phút</option></select></label>
    </fieldset>
    <small class="ms-date-time-field__error" aria-live="polite"></small>`;

  const dateHost = root.querySelector('[data-date-slot]');
  dateHost.id = `${id}-date`;
  const hourSelect = root.querySelector('[data-hour]');
  const minuteSelect = root.querySelector('[data-minute]');
  const error = root.querySelector('.ms-date-time-field__error');
  const hidden = name ? document.createElement('input') : null;
  if (hidden) {
    hidden.type = 'hidden';
    hidden.name = name;
    root.append(hidden);
  }
  const dateControl = buildDateControl(dateHost, {
    label: options.dateLabel || options.label || 'Ngày',
    required: options.required,
    min: options.minDate,
    max: options.maxDate,
    today: options.today,
  });
  const getSlots = () => slotValues(options);
  let slots = [];

  function minDateTime() {
    const current = options.minDateTime?.();
    if (!current) return '';
    if (current instanceof Date) {
      const rounded = new Date(current.getTime());
      if (rounded.getSeconds() || rounded.getMilliseconds()) rounded.setMinutes(rounded.getMinutes() + 1);
      rounded.setSeconds(0, 0);
      return toApiDateTime(rounded);
    }
    return toApiDateTime(current);
  }

  function refreshSlots(preferredTime = `${hourSelect.value}:${minuteSelect.value}`) {
    slots = getSlots();
    const selectedDate = dateControl.value;
    const earliest = minDateTime();
    const minDate = earliest ? earliest.slice(0, 10) : '';
    const minTime = earliest ? earliest.slice(11, 16) : '';
    const available = slots.filter((time) => !(selectedDate && selectedDate === minDate && time < minTime));
    const hours = [...new Set(available.map((time) => time.slice(0, 2)))];
    const wantedHour = preferredTime.slice(0, 2);
    const wantedMinute = preferredTime.slice(3, 5);
    hourSelect.innerHTML = `<option value="">Giờ</option>${hours.map((hour) =>
      `<option value="${hour}">${hour}</option>`).join('')}`;
    hourSelect.value = hours.includes(wantedHour) ? wantedHour : '';
    const minutes = available.filter((time) => time.slice(0, 2) === hourSelect.value)
      .map((time) => time.slice(3, 5));
    minuteSelect.innerHTML = `<option value="">Phút</option>${minutes.map((minute) =>
      `<option value="${minute}">${minute}</option>`).join('')}`;
    minuteSelect.value = minutes.includes(wantedMinute) ? wantedMinute : '';
  }

  function selectedTime() {
    return hourSelect.value && minuteSelect.value
      ? `${hourSelect.value}:${minuteSelect.value}`
      : '';
  }

  function currentValue() {
    const date = dateControl.value;
    const time = selectedTime();
    if (!date || !time || !slots.includes(time)) return '';
    const candidate = `${date}T${time}`;
    const earliest = minDateTime();
    return earliest && candidate < earliest ? '' : toApiDateTime(candidate);
  }

  function syncValue(notify = true) {
    const value = currentValue();
    if (hidden) hidden.value = value;
    error.textContent = '';
    root.setAttribute('aria-invalid', 'false');
    if (notify) root.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function validate() {
    const dateValid = dateControl.validate();
    const date = dateControl.value;
    const time = selectedTime();
    const value = currentValue();
    const message = !dateValid ? '' : (!time || !value ? 'Chưa chọn giờ' : '');
    error.textContent = message;
    root.setAttribute('aria-invalid', message || !dateValid ? 'true' : 'false');
    syncValue(false);
    return dateValid && Boolean(value);
  }

  dateHost.addEventListener('change', () => {
    refreshSlots();
    syncValue();
  });
  hourSelect.addEventListener('change', () => {
    refreshSlots(`${hourSelect.value}:${minuteSelect.value}`);
    syncValue();
  });
  minuteSelect.addEventListener('change', () => syncValue());

  Object.defineProperty(root, 'value', {
    configurable: true,
    get: currentValue,
    set(value) {
      const formatted = fromApiDateTime(value);
      if (!formatted) {
        dateControl.value = '';
        refreshSlots('');
        hourSelect.value = '';
        minuteSelect.value = '';
      } else {
        const [date, time] = formatted.split(' ');
        dateControl.value = date;
        refreshSlots(time);
        hourSelect.value = time.slice(0, 2);
        refreshSlots(time);
        minuteSelect.value = time.slice(3, 5);
      }
      syncValue(false);
    },
  });
  root.focus = () => dateControl.focus();
  root.validate = validate;
  root.setOpeningHours = (openTime, closeTime) => {
    options.openTime = openTime;
    options.closeTime = closeTime;
    refreshSlots();
    syncValue();
  };
  root.setBounds = (bounds = {}) => {
    if (Object.hasOwn(bounds, 'minDate')) options.minDate = bounds.minDate;
    if (Object.hasOwn(bounds, 'maxDate')) options.maxDate = bounds.maxDate;
    if (Object.hasOwn(bounds, 'minDateTime')) options.minDateTime = bounds.minDateTime;
    dateControl.setBounds({ min: options.minDate, max: options.maxDate });
    refreshSlots();
    syncValue();
  };
  root.hourSelect = hourSelect;
  root.minuteSelect = minuteSelect;
  refreshSlots('');
  if (options.value) root.value = options.value;
  return root;
}
