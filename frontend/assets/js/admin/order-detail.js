// order-detail.js - chi tiết và thao tác xử lý đơn hàng theo API Admin
import { api, ApiError } from '../core/api.js';
import { escapeHtml, qs, toast } from '../core/ui.js';
import { formatDate, formatDateTime, formatVnd } from '../core/format.js';
import { labelOf, ORDER_STATUS_LABELS, ORDER_RECEIVE_LABELS, PAYMENT_METHOD_LABELS } from '../core/constants.js';
import { confirmDialog } from '../components/confirm-dialog.js';

const root = qs('#admin-page-content');
const id = new URLSearchParams(location.search).get('id');
let order = null;
let busy = false;
let activeCancelDialog = null;

function receiveMethodLabel(value) {
  return labelOf(ORDER_RECEIVE_LABELS, value);
}

function addressLabel(address) {
  if (!address || typeof address !== 'object') return '—';
  if (address.loai === 'CUA_HANG') return address.dia_chi || 'Nhận tại cửa hàng';
  return [address.chi_tiet, address.phuong_xa, address.quan_huyen, address.tinh]
    .filter(Boolean)
    .join(', ') || '—';
}

function renderAllocations(line) {
  const allocations = (Array.isArray(order.lo_hang_da_tru) ? order.lo_hang_da_tru : [])
    .filter((allocation) => Number(allocation.chi_tiet_don_hang_id) === Number(line.chi_tiet_don_hang_id));
  if (!allocations.length) return '<small class="admin-table-sub">Chưa xuất kho</small>';
  return `<ul class="admin-order-batches">${allocations.map((allocation) => `<li>
    Lô #${Number(allocation.lo_hang_id)} · ${Number(allocation.so_luong_tru)} sản phẩm
    · NSX ${formatDate(allocation.ngay_san_xuat) || '—'}
    · HSD ${formatDate(allocation.han_su_dung) || '—'}
  </li>`).join('')}</ul>`;
}

function nextAction() {
  if (order.trang_thai === 'CHO_XU_LY') {
    return { endpoint: 'confirm', label: 'Xác nhận đơn và xuất kho theo FEFO' };
  }
  if (order.trang_thai === 'DANG_GIAO' || order.trang_thai === 'CHO_LAY_HANG') {
    return { endpoint: 'complete', label: 'Hoàn tất đơn hàng' };
  }
  return null;
}

function render() {
  const action = nextAction();
  const customer = order.khach_hang || {};
  const recipient = order.nguoi_nhan || {};
  const summary = {
    subtotal: Number(order.tong_tien_hang) || 0,
    discount: Number(order.so_tien_duoc_giam) || 0,
    shipping: Number(order.phi_van_chuyen) || 0,
    total: Number(order.tong_thanh_toan) || 0,
  };
  const items = Array.isArray(order.items) ? order.items : [];
  const history = Array.isArray(order.lich_su) ? order.lich_su : [];
  const cancellable = !['THANH_CONG', 'DA_HUY'].includes(order.trang_thai);
  root.innerHTML = `<div class="admin-breadcrumb"><a href="don-hang.html">Đơn hàng</a> <span>/</span> ${escapeHtml(order.ma_don)}</div>
    <div class="admin-detail-toolbar"><div><h2 tabindex="-1">${escapeHtml(order.ma_don)}</h2>
      <span class="admin-status admin-status--${escapeHtml(String(order.trang_thai || '').toLowerCase())}">${escapeHtml(labelOf(ORDER_STATUS_LABELS, order.trang_thai))}</span></div>
      <a class="admin-button" href="don-hang.html">Quay lại danh sách</a></div>
    <div class="admin-order-grid">
      <section class="admin-panel"><h3>Thông tin đơn hàng</h3>
        <dl class="admin-definition">
          <dt>Khách hàng</dt><dd>${escapeHtml(customer.ho_ten || '')}</dd>
          <dt>Số điện thoại khách</dt><dd>${escapeHtml(customer.so_dien_thoai || '')}</dd>
          <dt>Người nhận</dt><dd>${escapeHtml(recipient.ho_ten || '')}</dd>
          <dt>Số điện thoại nhận</dt><dd>${escapeHtml(recipient.so_dien_thoai || '')}</dd>
          <dt>Hình thức nhận</dt><dd>${receiveMethodLabel(order.hinh_thuc_nhan)}</dd>
          <dt>Địa chỉ / nơi nhận</dt><dd>${escapeHtml(addressLabel(order.dia_chi_nhan))}</dd>
          <dt>Giờ hẹn lấy hàng</dt><dd>${order.gio_hen_lay ? formatDateTime(order.gio_hen_lay) : '—'}</dd>
          <dt>Phương thức thanh toán</dt><dd>${escapeHtml(labelOf(PAYMENT_METHOD_LABELS, order.phuong_thuc_thanh_toan) || '—')}</dd>
          <dt>Ngày tạo</dt><dd>${formatDateTime(order.ngay_tao)}</dd>
          <dt>Kho đã trừ</dt><dd>${order.da_tru_kho ? 'Đã trừ' : 'Chưa trừ'}</dd>
          ${order.ly_do_huy ? `<dt>Lý do hủy</dt><dd>${escapeHtml(order.ly_do_huy)}</dd>` : ''}
          ${order.ghi_chu ? `<dt>Ghi chú</dt><dd>${escapeHtml(order.ghi_chu)}</dd>` : ''}
        </dl>
        <div class="admin-order-actions">
          ${action ? `<button id="order-status" class="ms-btn ms-btn--green" type="button" ${busy ? 'disabled' : ''}>${action.label}</button>` : ''}
          ${cancellable ? `<button id="order-cancel" class="admin-button admin-button--danger" type="button" ${busy ? 'disabled' : ''}>Hủy đơn hàng</button>` : ''}
        </div>
      </section>
      <section class="admin-panel"><h3>Sản phẩm trong đơn</h3>
        <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Sản phẩm / Lô FEFO</th><th>Đơn giá</th><th>Số lượng</th><th>Thành tiền</th></tr></thead>
          <tbody>${items.map((item) => `<tr><td>${escapeHtml(item.ten_san_pham)}${renderAllocations(item)}</td><td>${formatVnd(item.gia_chot)}</td><td>${Number(item.so_luong) || 0}</td><td>${formatVnd(item.thanh_tien)}</td></tr>`).join('')}</tbody></table></div>
        <dl class="admin-order-totals"><dt>Tiền hàng</dt><dd>${formatVnd(summary.subtotal)}</dd>
          <dt>Giảm giá</dt><dd>−${formatVnd(summary.discount)}</dd>
          <dt>Phí vận chuyển</dt><dd>${formatVnd(summary.shipping)}</dd>
          <dt>Tổng thanh toán</dt><dd>${formatVnd(summary.total)}</dd></dl>
      </section>
      <section class="admin-panel"><h3>Lịch sử trạng thái</h3>
        ${history.length ? `<ol class="admin-order-history">${history.map((entry) => `<li>
          <strong>${escapeHtml(labelOf(ORDER_STATUS_LABELS, entry.trang_thai_moi) || 'Cập nhật')}</strong>
          <span>${formatDateTime(entry.ngay_tao)}</span>
          ${entry.nguoi_thuc_hien ? `<small>${escapeHtml(entry.nguoi_thuc_hien)}</small>` : ''}
          ${entry.ghi_chu ? `<small>${escapeHtml(entry.ghi_chu)}</small>` : ''}
        </li>`).join('')}</ol>` : '<p class="admin-empty">Chưa có lịch sử trạng thái.</p>'}
      </section>
    </div>`;
  qs('#order-status')?.addEventListener('click', updateStatus);
  qs('#order-cancel')?.addEventListener('click', cancelOrder);
}

function reportActionError(error) {
  if (error instanceof ApiError && error.status === 409 && error.code === 'INSUFFICIENT_STOCK') {
    const shortages = Array.isArray(error.errors?.san_pham_thieu) ? error.errors.san_pham_thieu : [];
    const details = shortages.map((item) =>
      `${item.ten_san_pham}: cần ${item.can}, còn ${item.con}`).join('; ');
    toast(details ? `Không đủ tồn kho để xác nhận đơn. ${details}` : error.message, 'error');
    return;
  }
  toast(error instanceof Error ? error.message : 'Không thể cập nhật đơn hàng.', 'error');
}

async function updateStatus() {
  const action = nextAction();
  if (!action || busy) return;
  const { confirmed } = await confirmDialog({
    title: action.endpoint === 'confirm' ? 'Xác nhận và xuất kho?' : 'Hoàn tất đơn hàng?',
    message: action.endpoint === 'confirm'
      ? `Xác nhận đơn ${order.ma_don}. Kho sẽ được trừ theo lô FEFO trong giao dịch.`
      : `Đánh dấu đơn ${order.ma_don} đã hoàn tất?`,
    confirmText: action.endpoint === 'confirm' ? 'Xác nhận đơn' : 'Hoàn tất đơn',
  });
  if (!confirmed) return;
  busy = true;
  render();
  try {
    await api.patch(`/admin/orders/${encodeURIComponent(id)}/${action.endpoint}`, {});
    toast(action.endpoint === 'confirm' ? 'Đã xác nhận đơn và xuất kho theo FEFO.' : 'Đã hoàn tất đơn hàng.');
  } catch (error) {
    reportActionError(error);
  } finally {
    busy = false;
    await load();
  }
}

function cancelOrder() {
  if (busy || activeCancelDialog) return;

  const returnFocus = document.activeElement;
  const dialog = document.createElement('div');
  dialog.className = 'admin-cancel-dialog';
  dialog.innerHTML = `<div class="admin-cancel-dialog__scrim" data-cancel-close></div>
    <section class="admin-cancel-dialog__panel" role="dialog" aria-modal="true"
      aria-labelledby="admin-cancel-title" aria-describedby="admin-cancel-subtitle" tabindex="-1">
      <header class="admin-cancel-dialog__header">
        <span class="admin-cancel-dialog__icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" focusable="false">
            <path d="M12 3.25 21 19H3l9-15.75Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
            <path d="M12 8v5.25M12 16.25v.1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </span>
        <div class="admin-cancel-dialog__heading">
          <h2 id="admin-cancel-title">Hủy đơn hàng</h2>
          <p id="admin-cancel-subtitle">Bạn sắp hủy đơn <strong class="admin-cancel-dialog__code" title="${escapeHtml(order.ma_don)}">${escapeHtml(order.ma_don)}</strong></p>
        </div>
      </header>
      <form class="admin-cancel-dialog__form" novalidate>
        <label for="admin-cancel-reason">Lý do hủy <span aria-hidden="true">*</span></label>
        <textarea id="admin-cancel-reason" required
          aria-describedby="admin-cancel-hint admin-cancel-reason-error"
          aria-invalid="false" placeholder="Ví dụ: Khách yêu cầu hủy, hết hàng..."></textarea>
        <div class="admin-cancel-dialog__meta">
          <small id="admin-cancel-hint">Bắt buộc, tối đa 255 ký tự.</small>
          <span data-cancel-count>0/255</span>
        </div>
        <small id="admin-cancel-reason-error" class="admin-cancel-dialog__field-error" aria-live="polite"></small>
        <div class="admin-cancel-dialog__suggestions" role="group" aria-label="Gợi ý lý do hủy">
          <span>Gợi ý nhanh</span>
          ${['Hết hàng', 'Khách yêu cầu hủy', 'Không liên hệ được khách', 'Sai thông tin đơn']
            .map((suggestion) => `<button type="button" data-cancel-suggestion="${escapeHtml(suggestion)}">${escapeHtml(suggestion)}</button>`).join('')}
        </div>
        <div class="admin-cancel-dialog__api-error" role="alert" data-cancel-api-error hidden></div>
        <footer class="admin-cancel-dialog__actions">
          <button type="button" class="admin-cancel-dialog__back" data-cancel-close>Quay lại</button>
          <button type="submit" class="admin-cancel-dialog__confirm" data-cancel-submit>
            <span data-cancel-submit-label>Xác nhận hủy đơn</span>
          </button>
        </footer>
      </form>
    </section>`;

  const panel = dialog.querySelector('.admin-cancel-dialog__panel');
  const form = dialog.querySelector('form');
  const textarea = dialog.querySelector('#admin-cancel-reason');
  const reasonError = dialog.querySelector('#admin-cancel-reason-error');
  const count = dialog.querySelector('[data-cancel-count]');
  const apiError = dialog.querySelector('[data-cancel-api-error]');
  const submitButton = dialog.querySelector('[data-cancel-submit]');
  const submitLabel = dialog.querySelector('[data-cancel-submit-label]');
  const backButton = dialog.querySelector('.admin-cancel-dialog__back');
  const previousOverflow = document.body.style.overflow;
  const state = { sending: false };
  activeCancelDialog = { state, close };
  document.body.style.overflow = 'hidden';
  document.body.append(dialog);
  requestAnimationFrame(() => dialog.classList.add('is-open'));
  textarea.focus();

  function setReasonError(message) {
    reasonError.textContent = message;
    textarea.setAttribute('aria-invalid', message ? 'true' : 'false');
  }

  function close(force = false) {
    if (state.sending && !force) return;
    if (activeCancelDialog?.state !== state) return;
    activeCancelDialog = null;
    document.body.style.overflow = previousOverflow;
    dialog.classList.remove('is-open');
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    window.setTimeout(() => dialog.remove(), reducedMotion ? 0 : 190);
    if (returnFocus instanceof HTMLElement && returnFocus.isConnected) returnFocus.focus();
  }

  function setSending(sending) {
    state.sending = sending;
    textarea.disabled = sending;
    submitButton.disabled = sending;
    backButton.disabled = sending;
    dialog.querySelectorAll('[data-cancel-suggestion]').forEach((button) => {
      button.disabled = sending;
    });
    submitLabel.innerHTML = sending
      ? '<span class="admin-cancel-dialog__spinner" aria-hidden="true"></span> Đang hủy...'
      : 'Xác nhận hủy đơn';
    if (sending) submitButton.setAttribute('aria-busy', 'true');
    else submitButton.removeAttribute('aria-busy');
  }

  textarea.addEventListener('input', () => {
    const characters = Array.from(textarea.value);
    if (characters.length > 255) {
      const cursor = textarea.selectionStart;
      textarea.value = characters.slice(0, 255).join('');
      const nextCursor = Math.min(cursor, textarea.value.length);
      textarea.setSelectionRange(nextCursor, nextCursor);
    }
    setReasonError('');
    apiError.hidden = true;
    const length = Math.min(characters.length, 255);
    count.textContent = `${length}/255`;
    count.classList.toggle('is-near-limit', length >= 230);
  });
  dialog.querySelectorAll('[data-cancel-suggestion]').forEach((button) => {
    button.addEventListener('click', () => {
      const current = textarea.value.trimEnd();
      const suggestion = button.dataset.cancelSuggestion;
      const next = current ? `${current}; ${suggestion}` : suggestion;
      if (Array.from(next).length > 255) {
        setReasonError('Lý do hủy không được vượt quá 255 ký tự.');
        return;
      }
      textarea.value = next;
      textarea.dispatchEvent(new Event('input', { bubbles: true }));
      textarea.focus();
    });
  });
  dialog.addEventListener('click', (event) => {
    if (event.target.closest('[data-cancel-close]')) close();
  });
  dialog.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      close();
    } else if (event.ctrlKey && event.key === 'Enter') {
      event.preventDefault();
      form.requestSubmit();
    } else if (event.key === 'Tab') {
      const focusable = [...panel.querySelectorAll(
        'button:not(:disabled), textarea:not(:disabled)',
      )];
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
    if (state.sending) return;
    const reason = textarea.value.trim();
    const reasonLength = Array.from(reason).length;
    if (!reason) {
      setReasonError('Vui lòng nhập lý do hủy đơn.');
      textarea.focus();
      return;
    }
    if (reasonLength > 255) {
      setReasonError('Lý do hủy không được vượt quá 255 ký tự.');
      textarea.focus();
      return;
    }

    setReasonError('');
    apiError.hidden = true;
    setSending(true);
    busy = true;
    const cancelButton = qs('#order-cancel');
    if (cancelButton) cancelButton.disabled = true;
    try {
      await api.patch(`/admin/orders/${encodeURIComponent(id)}/cancel`, { ly_do: reason });
      setSending(false);
      busy = false;
      close(true);
      toast('Đã hủy đơn hàng.');
      await load();
      qs('.admin-detail-toolbar h2')?.focus();
    } catch (error) {
      busy = false;
      if (cancelButton) cancelButton.disabled = false;
      setSending(false);
      const fieldMessage = error instanceof ApiError && typeof error.errors?.ly_do === 'string'
        ? error.errors.ly_do
        : '';
      setReasonError(fieldMessage);
      apiError.textContent = error instanceof ApiError
        ? error.message
        : 'Không thể hủy đơn hàng. Vui lòng thử lại.';
      apiError.hidden = false;
      textarea.focus();
    }
  });
}

async function load() {
  if (!id || !/^[1-9]\d*$/.test(id)) {
    root.innerHTML = '<div class="ms-state"><strong>Thiếu mã đơn hàng hợp lệ</strong>Hãy quay lại danh sách đơn hàng.</div>';
    return;
  }
  root.innerHTML = '<div class="admin-table-skeleton"></div>';
  try {
    const data = await api.get(`/admin/orders/${encodeURIComponent(id)}`);
    order = data?.order;
    if (!order || typeof order !== 'object') throw new Error('Máy chủ chưa trả về chi tiết đơn hợp lệ.');
    render();
  } catch (error) {
    root.innerHTML = `<div class="ms-state"><strong>Không tải được đơn hàng</strong>${escapeHtml(error instanceof Error ? error.message : 'Vui lòng thử lại.')}<div class="mt-3"><a class="admin-button" href="don-hang.html">Quay lại danh sách</a></div></div>`;
  }
}

await load();
