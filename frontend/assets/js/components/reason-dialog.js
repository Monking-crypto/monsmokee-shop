import { escapeHtml } from '../core/ui.js';

let activeDialog = null;
let nextDialogId = 0;

export function reasonDialog({
  variant = 'lock',
  title,
  message,
  orderCode = '',
  label,
  fieldName,
  placeholder = '',
  hint = '',
  required = true,
  requiredMessage = '',
  disableUntilValid = false,
  maxLength = 200,
  maxLengthMessage = '',
  suggestions = [],
  cancelText = 'Hủy',
  confirmText = 'Xác nhận',
  busyText = 'Đang xử lý...',
  onBusyChange = () => {},
  onConfirm,
}) {
  const limit = Number.isSafeInteger(maxLength) && maxLength > 0 ? maxLength : 200;
  const reasonField = typeof fieldName === 'string' && fieldName.trim() ? fieldName.trim() : 'ly_do';
  const dialogId = ++nextDialogId;
  const ids = {
    title: `admin-reason-title-${dialogId}`,
    message: `admin-reason-message-${dialogId}`,
    input: `admin-reason-input-${dialogId}`,
    hint: `admin-reason-hint-${dialogId}`,
    error: `admin-reason-error-${dialogId}`,
  };
  if (activeDialog) {
    const closed = activeDialog.close();
    if (!closed) return Promise.resolve({ confirmed: false, blocked: true });
  }
  const previousOverflow = document.body.style.overflow;
  const trigger = document.activeElement;
  const quickReasons = Array.isArray(suggestions) ? suggestions.filter((item) => typeof item === 'string' && item.trim()) : [];
  const dialog = document.createElement('div');
  dialog.className = `admin-reason-dialog admin-reason-dialog--${escapeHtml(variant)}`;
  dialog.innerHTML = `<div class="admin-reason-dialog__scrim" data-reason-close></div>
    <section class="admin-reason-dialog__panel" role="dialog" aria-modal="true"
      aria-labelledby="${ids.title}" aria-describedby="${ids.message}" tabindex="-1">
      <header class="admin-reason-dialog__header">
        <span class="admin-reason-dialog__icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" focusable="false">
            <path d="M12 3.25 21 19H3l9-15.75Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
            <path d="M12 8v5.25M12 16.25v.1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </span>
        <div class="admin-reason-dialog__heading">
          <h2 id="${ids.title}">${escapeHtml(title || 'Xác nhận thao tác')}</h2>
          <p id="${ids.message}">${escapeHtml(message || '')}${orderCode
            ? ` <strong class="admin-reason-dialog__code" title="${escapeHtml(orderCode)}">${escapeHtml(orderCode)}</strong>`
            : ''}</p>
        </div>
      </header>
      <form class="admin-reason-dialog__form" novalidate>
        <label for="${ids.input}">${escapeHtml(label || 'Lý do')}${required ? ' <span aria-hidden="true">*</span>' : ''}</label>
        <textarea id="${ids.input}" data-reason-input ${required ? 'required' : ''}
          aria-describedby="${ids.hint} ${ids.error}" aria-invalid="false"
          placeholder="${escapeHtml(placeholder)}"></textarea>
        <div class="admin-reason-dialog__meta">
          <small id="${ids.hint}">${escapeHtml(hint || `${required ? 'Bắt buộc, ' : ''}tối đa ${limit} ký tự.`)}</small>
          <span data-reason-count>0/${limit}</span>
        </div>
        <small id="${ids.error}" class="admin-reason-dialog__field-error" aria-live="polite"></small>
        ${quickReasons.length ? `<div class="admin-reason-dialog__suggestions" role="group" aria-label="Gợi ý nhanh">
          <span>Gợi ý nhanh</span>
          ${quickReasons.map((suggestion) => `<button type="button" data-reason-suggestion="${escapeHtml(suggestion)}">${escapeHtml(suggestion)}</button>`).join('')}
        </div>` : ''}
        <div class="admin-reason-dialog__api-error" role="alert" data-reason-api-error hidden></div>
        <footer class="admin-reason-dialog__actions">
          <button type="button" class="admin-reason-dialog__back" data-reason-close>${escapeHtml(cancelText)}</button>
          <button type="submit" class="admin-reason-dialog__confirm" data-reason-submit>
            <span data-reason-submit-label>${escapeHtml(confirmText)}</span>
          </button>
        </footer>
      </form>
    </section>`;

  const panel = dialog.querySelector('.admin-reason-dialog__panel');
  const form = dialog.querySelector('form');
  const textarea = dialog.querySelector('[data-reason-input]');
  const fieldError = dialog.querySelector('.admin-reason-dialog__field-error');
  const count = dialog.querySelector('[data-reason-count]');
  const apiError = dialog.querySelector('[data-reason-api-error]');
  const submitButton = dialog.querySelector('[data-reason-submit]');
  const submitLabel = dialog.querySelector('[data-reason-submit-label]');
  const backButton = dialog.querySelector('.admin-reason-dialog__back');
  let sending = false;
  let settled = false;
  submitButton.disabled = disableUntilValid && required;

  if (typeof onConfirm !== 'function') {
    throw new TypeError('reasonDialog requires an onConfirm callback.');
  }
  return new Promise((resolve) => {
    function finish(confirmed) {
      if (settled || (sending && confirmed === false)) return false;
      settled = true;
      activeDialog = null;
      document.body.style.overflow = previousOverflow;
      dialog.classList.remove('is-open');
      const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
      window.setTimeout(() => dialog.remove(), reducedMotion ? 0 : 190);
      if (trigger instanceof HTMLElement && trigger.isConnected) trigger.focus();
      resolve({ confirmed });
      return true;
    }

    activeDialog = { close: () => (sending ? false : finish(false)) };
    document.body.style.overflow = 'hidden';
    document.body.append(dialog);
    requestAnimationFrame(() => dialog.classList.add('is-open'));
    textarea.focus();

    function showReasonError(text) {
      fieldError.textContent = text;
      textarea.setAttribute('aria-invalid', text ? 'true' : 'false');
    }

    function setSending(value) {
      sending = value;
      textarea.disabled = value;
      submitButton.disabled = value || (disableUntilValid && required && !textarea.value.trim());
      backButton.disabled = value;
      dialog.querySelectorAll('[data-reason-suggestion]').forEach((button) => {
        button.disabled = value;
      });
      submitButton.setAttribute('aria-busy', String(value));
      submitLabel.innerHTML = value
        ? `<span class="admin-reason-dialog__spinner" aria-hidden="true"></span> ${escapeHtml(busyText)}`
        : escapeHtml(confirmText);
      onBusyChange(value);
    }

    function updateCount() {
      const characters = Array.from(textarea.value);
      if (characters.length > limit) {
        const cursor = textarea.selectionStart;
        textarea.value = characters.slice(0, limit).join('');
        const nextCursor = Math.min(cursor, textarea.value.length);
        textarea.setSelectionRange(nextCursor, nextCursor);
      }
      const length = Math.min(Array.from(textarea.value).length, limit);
      count.textContent = `${length}/${limit}`;
      count.classList.toggle('is-near-limit', length >= Math.ceil(limit * 0.9));
    }

    textarea.addEventListener('input', () => {
      showReasonError('');
      apiError.hidden = true;
      updateCount();
      if (disableUntilValid) submitButton.disabled = sending || (required && !textarea.value.trim());
    });

    dialog.querySelectorAll('[data-reason-suggestion]').forEach((button) => {
      button.addEventListener('click', () => {
        const current = textarea.value.trimEnd();
        const suggestion = button.dataset.reasonSuggestion;
        const next = current ? `${current}; ${suggestion}` : suggestion;
        if (Array.from(next).length > limit) {
          showReasonError(maxLengthMessage || `Lý do không được vượt quá ${limit} ký tự.`);
          return;
        }
        textarea.value = next;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
        textarea.focus();
      });
    });

    dialog.addEventListener('click', (event) => {
      if (event.target.closest('[data-reason-close]') && !sending) finish(false);
    });
    dialog.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        if (!sending) finish(false);
      } else if (event.ctrlKey && event.key === 'Enter') {
        event.preventDefault();
        if (!sending) form.requestSubmit();
      } else if (event.key === 'Tab') {
        const focusable = [...panel.querySelectorAll('button:not(:disabled), textarea:not(:disabled)')];
        if (!focusable.length) {
          event.preventDefault();
          panel.focus();
          return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    });

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (sending) return;
      const reason = textarea.value.trim();
      const reasonLength = Array.from(reason).length;
      if (required && !reason) {
        showReasonError(requiredMessage || `Vui lòng nhập ${String(label || 'lý do').toLowerCase()}.`);
        textarea.focus();
        return;
      }
      if (reasonLength > limit) {
        showReasonError(maxLengthMessage || `Lý do không được vượt quá ${limit} ký tự.`);
        textarea.focus();
        return;
      }

      showReasonError('');
      apiError.hidden = true;
      setSending(true);
      try {
        await onConfirm({ [reasonField]: reason });
        setSending(false);
        finish(true);
      } catch (error) {
        setSending(false);
        const fieldMessage = typeof error?.errors?.[reasonField] === 'string'
          ? error.errors[reasonField]
          : '';
        showReasonError(fieldMessage);
        apiError.textContent = error instanceof Error
          ? error.message
          : 'Không thể hoàn tất thao tác. Vui lòng thử lại.';
        apiError.hidden = false;
        textarea.focus();
      }
    });
  });
}
