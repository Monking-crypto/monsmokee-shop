import { fromApiDate, toApiDate } from './format.js';

export function isoDateFromDisplay(value) {
  return toApiDate(value);
}

export function displayDateFromIso(value) {
  return fromApiDate(value);
}

export function formatDateInput(event) {
  const input = event.currentTarget;
  const oldValue = input.value;
  const oldCaret = input.selectionStart ?? oldValue.length;
  const digitsBeforeCaret = oldValue.slice(0, oldCaret).replace(/\D/g, '').length;
  const digits = oldValue.replace(/\D/g, '').slice(0, 8);
  let value = digits;
  if (digits.length > 2) value = `${digits.slice(0, 2)}/${digits.slice(2)}`;
  if (digits.length > 4) value = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
  input.value = value;

  let caret = 0;
  let counted = 0;
  while (caret < value.length && counted < digitsBeforeCaret) {
    if (/\d/.test(value[caret])) counted += 1;
    caret += 1;
  }
  if (value[caret] === '/' && (digitsBeforeCaret === 2 || digitsBeforeCaret === 4)) caret += 1;
  input.setSelectionRange(caret, caret);
}
