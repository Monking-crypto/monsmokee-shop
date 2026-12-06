import { escapeHtml } from '../core/ui.js';
import { imageUrl } from '../core/catalog.js';
import { formatVnd } from '../core/format.js';
import { getStockLimit } from '../core/stock.js';

let activeDialog;

export function confirmDialog({
  title = 'Xác nhận thao tác',
  message = '',
  confirmText = 'Đồng ý',
  cancelText = 'Hủy',
  product = null,
  quantityMessage = null,
  input = null,
  confirmVariant = 'green',
} = {}) {
  if (activeDialog) activeDialog(false);

  const returnFocus = document.activeElement;

  // Giới hạn số lượng: theo tồn kho nếu API có trả số hợp lệ, nếu không thì tối đa 99 (backend sẽ kiểm tra lại, vượt tồn kho trả 422)
  const stock = getStockLimit(product);
  const maxQuantity = product
    ? (stock !== null ? Math.max(1, Math.min(99, Math.floor(stock))) : 99)
    : 1;

  const dialog = document.createElement('div');
  const reasonInput = input?.variant === 'required-reason';
  const confirmClass = confirmVariant === 'danger'
    ? 'confirm-dialog__confirm--danger'
    : 'ms-btn--green';
  dialog.className = 'confirm-dialog';
  dialog.innerHTML = `<div class="confirm-dialog__scrim" data-cancel></div>
    <section class="confirm-dialog__panel" role="dialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-message" tabindex="-1">
      <h2 id="confirm-title">${escapeHtml(title)}</h2>
      <p id="confirm-message">${escapeHtml(message)}</p>
      ${product ? `<div class="confirm-dialog__product">
        <img src="${escapeHtml(imageUrl(product.hinh_anh))}" alt="" loading="lazy" decoding="async">
        <div><strong>${escapeHtml(product.ten_san_pham)}</strong><span>${formatVnd(product.gia_hieu_luc ?? product.gia_ban)}${product.don_vi_tinh ? ` / ${escapeHtml(product.don_vi_tinh)}` : ''}</span></div>
      </div>
      <label class="confirm-dialog__quantity">Số lượng
        <span class="qty"><button type="button" data-quantity-step="-1" aria-label="Giảm số lượng">−</button>
          <input type="number" min="1" max="${maxQuantity}" value="1" aria-label="Số lượng sản phẩm">
          <button type="button" data-quantity-step="1" aria-label="Tăng số lượng">+</button></span>
      </label>` : ''}
      ${input ? `<label class="confirm-dialog__text-input${reasonInput ? ' confirm-dialog__text-input--reason' : ''}">
        <span>${escapeHtml(input.label)}${input.required ? ' <span class="confirm-dialog__required" aria-hidden="true">*</span>' : ''}</span>
        <textarea data-dialog-input maxlength="${Number(input.maxLength) || 240}" ${input.required ? 'required' : ''} placeholder="${escapeHtml(input.placeholder || '')}"></textarea>
      </label>` : ''}
      <div class="confirm-dialog__actions">
        <button type="button" class="ms-btn ms-btn--ghost" data-cancel>${escapeHtml(cancelText)}</button>
        <button type="button" class="ms-btn ${confirmClass}" data-confirm ${input?.required ? 'disabled' : ''}>${escapeHtml(confirmText)}</button>
      </div>
    </section>`;

  return new Promise((resolve) => {
    let settled = false;
    const finish = (confirmed) => {
      if (settled) return;
      settled = true;
      activeDialog = null;
      const quantity = quantityInput ? normalizeQuantity() : 1;
      const inputValue = dialog.querySelector('[data-dialog-input]')?.value || '';
      dialog.remove();
      returnFocus?.focus?.();
      resolve({ confirmed, quantity, inputValue });
    };
    activeDialog = finish;
    const panel = dialog.querySelector('.confirm-dialog__panel');
    const quantityInput = dialog.querySelector('input[type="number"]');
    const dialogInput = dialog.querySelector('[data-dialog-input]');
    const confirmButton = dialog.querySelector('[data-confirm]');
    dialog.addEventListener('click', (event) => {
      if (event.target.closest('[data-cancel]')) finish(false);
      if (event.target.closest('[data-confirm]')) finish(true);
      const step = event.target.closest('[data-quantity-step]');
      if (step && quantityInput) {
        const next = Number(quantityInput.value) + Number(step.dataset.quantityStep);
        quantityInput.value = String(Math.max(1, Math.min(maxQuantity, next)));
        updateQuantityMessage();
      }
    });
    quantityInput?.addEventListener('input', () => {
      const value = Number(quantityInput.value);
      if (Number.isFinite(value) && value > maxQuantity) quantityInput.value = String(maxQuantity);
      else if (Number.isFinite(value) && value < 1) quantityInput.value = '1';
      updateQuantityMessage();
    });
    quantityInput?.addEventListener('change', normalizeQuantity);
    dialogInput?.addEventListener('input', () => {
      if (input?.required) confirmButton.disabled = !dialogInput.value.trim();
    });
    dialog.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        finish(false);
      } else if (event.key === 'Tab') {
        const focusable = [...panel.querySelectorAll('button:not(:disabled), input:not(:disabled), textarea:not(:disabled)')];
        const first = focusable[0], last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      } else if (event.key === 'Enter' && !event.target.matches('[data-cancel], textarea')) {
        event.preventDefault();
        if (!confirmButton.disabled) finish(true);
      }
    });
    document.body.append(dialog);
    panel.focus();
    (quantityInput || dialogInput || confirmButton).focus();

    function updateQuantityMessage() {
      if (quantityMessage && quantityInput) {
        const value = Number(quantityInput.value);
        const count = Number.isFinite(value) ? Math.max(1, Math.min(maxQuantity, Math.floor(value))) : 1;
        dialog.querySelector('#confirm-message').textContent = quantityMessage(count);
      }
    }

    function normalizeQuantity() {
      const value = Number(quantityInput.value);
      const count = Number.isFinite(value) ? Math.max(1, Math.min(maxQuantity, Math.floor(value))) : 1;
      quantityInput.value = String(count);
      updateQuantityMessage();
      return count;
    }
  });
}