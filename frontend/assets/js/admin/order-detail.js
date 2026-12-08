// order-detail.js - chi tiết và thao tác xử lý đơn hàng theo API Admin
import { api, ApiError, serverNow } from '../core/api.js';
import { escapeHtml, qs, toast } from '../core/ui.js';
import { formatDate, formatDateTime, formatVnd, toApiDate, toApiDateTime } from '../core/format.js';
import { labelOf, ORDER_STATUS_LABELS, ORDER_STATUS_META, ORDER_RECEIVE_LABELS, PAYMENT_METHOD_LABELS } from '../core/constants.js';
import { confirmDialog } from '../components/confirm-dialog.js';
import { reasonDialog } from '../components/reason-dialog.js';
import { runAfterOrderChange } from '../core/order-attention-logic.js';
import { mountDateField } from '../components/date-field.js';
import { getStoreInfo } from '../core/store-info.js';
import {
  deliveryTimeOptions,
  FALLBACK_DELIVERY_WINDOWS,
  normalizeDeliveryWindows,
  suggestedDeliveryWindows,
  validateDeliveryWindow,
} from '../core/delivery-window.js';

const root = qs('#admin-page-content');
const id = new URLSearchParams(location.search).get('id');
let order = null;
let busy = false;
let cancelDialogOpen = false;
let activeDeliveryDialog = null;
let openingDeliveryDialog = false;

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

function dateTimeInputValue(value) {
  return typeof value === 'string' ? value.replace(' ', 'T').slice(0, 16) : '';
}

function deliveryPreferenceLabel(value) {
  if (value === 'TRONG_NGAY_HOAC_NGAY_MAI') return 'Giao trong ngày hoặc ngày mai';
  return 'Càng sớm càng tốt';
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
  const isDelivery = order.hinh_thuc_nhan === 'GIAO_HANG';
  const canEditDeliveryWindow = isDelivery && order.trang_thai === 'DANG_GIAO';
  const statusMeta = ORDER_STATUS_META[order.trang_thai];
  root.innerHTML = `<div class="admin-breadcrumb"><a href="don-hang.html">Đơn hàng</a> <span>/</span> ${escapeHtml(order.ma_don)}</div>
    <div class="admin-detail-toolbar"><div><h2 tabindex="-1">${escapeHtml(order.ma_don)}</h2>
      <span class="admin-status admin-status--${escapeHtml(statusMeta?.className || 'unknown')}"><i class="bi ${escapeHtml(statusMeta?.icon || 'bi-question-circle')}" aria-hidden="true"></i>${escapeHtml(statusMeta?.label || labelOf(ORDER_STATUS_LABELS, order.trang_thai))}</span></div>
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
          ${order.hinh_thuc_nhan === 'CLICK_COLLECT'
            ? `<dt>Giờ hẹn lấy hàng</dt><dd>${order.gio_hen_lay ? formatDateTime(order.gio_hen_lay) : '—'}</dd>`
            : `<dt>Khách chọn thời gian</dt><dd>${escapeHtml(deliveryPreferenceLabel(order.kieu_gio_giao))}</dd>
              <dt>Khung giờ giao dự kiến</dt><dd>${order.gio_giao_du_kien_tu && order.gio_giao_du_kien_den
                ? `${formatDateTime(order.gio_giao_du_kien_tu)} – ${formatDateTime(order.gio_giao_du_kien_den)}`
                : 'Chưa xác nhận'}</dd>
              ${order.ghi_chu_giao ? `<dt>Ghi chú giao</dt><dd>${escapeHtml(order.ghi_chu_giao)}</dd>` : ''}`}
          <dt>Phương thức thanh toán</dt><dd>${escapeHtml(labelOf(PAYMENT_METHOD_LABELS, order.phuong_thuc_thanh_toan) || '—')}</dd>
          <dt>Ngày tạo</dt><dd>${formatDateTime(order.ngay_tao)}</dd>
          <dt>Kho đã trừ</dt><dd>${order.da_tru_kho ? 'Đã trừ' : 'Chưa trừ'}</dd>
          ${order.ly_do_huy ? `<dt>Lý do hủy</dt><dd>${escapeHtml(order.ly_do_huy)}</dd>` : ''}
          ${order.ghi_chu ? `<dt>Ghi chú</dt><dd>${escapeHtml(order.ghi_chu)}</dd>` : ''}
        </dl>
        <div class="admin-order-actions">
          ${action ? `<button id="order-status" class="ms-btn ms-btn--green" type="button" ${busy ? 'disabled' : ''}>${action.label}</button>` : ''}
          ${canEditDeliveryWindow ? `<button id="order-delivery-window" class="admin-button" type="button" ${busy ? 'disabled' : ''}>Sửa khung giờ giao</button>` : ''}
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
  qs('#order-delivery-window')?.addEventListener('click', () => openDeliveryWindowDialog('update'));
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

function reportAttentionRefresh(outcome) {
  if (!outcome.refreshError) return;
  console.warn('Đơn đã cập nhật nhưng không làm mới được số liệu đơn chờ.', outcome.refreshError);
  toast('Đơn đã cập nhật, nhưng thông báo đơn chờ chưa làm mới được.', 'warning');
}

async function updateStatus() {
  const action = nextAction();
  if (!action || busy) return;
  if (action.endpoint === 'confirm' && order.hinh_thuc_nhan === 'GIAO_HANG') {
    openDeliveryWindowDialog('confirm');
    return;
  }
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
    const outcome = await runAfterOrderChange(
      () => api.patch(`/admin/orders/${encodeURIComponent(id)}/${action.endpoint}`, {}),
      () => window.MSOrderAttention?.refresh() ?? Promise.resolve(),
    );
    reportAttentionRefresh(outcome);
    toast(action.endpoint === 'confirm' ? 'Đã xác nhận đơn và xuất kho theo FEFO.' : 'Đã hoàn tất đơn hàng.');
  } catch (error) {
    reportActionError(error);
  } finally {
    busy = false;
    await load();
  }
}

async function openDeliveryWindowDialog(mode) {
  if (busy || activeDeliveryDialog || openingDeliveryDialog || order.hinh_thuc_nhan !== 'GIAO_HANG') return;
  openingDeliveryDialog = true;
  const isUpdate = mode === 'update';
  const returnFocus = document.activeElement;
  let storeInfo;
  try {
    storeInfo = await getStoreInfo();
  } catch (error) {
    openingDeliveryDialog = false;
    toast(error instanceof Error ? error.message : 'Không tải được giờ hoạt động cửa hàng.', 'error');
    return;
  }
  openingDeliveryDialog = false;
  if (!root.isConnected || busy || activeDeliveryDialog) return;

  const windows = normalizeDeliveryWindows(storeInfo.clickCollectWindows).length
    ? storeInfo.clickCollectWindows
    : FALLBACK_DELIVERY_WINDOWS;
  const today = toApiDate(serverNow());
  const tomorrow = shiftApiDate(today, 1);
  const existingFrom = dateTimeInputValue(order.gio_giao_du_kien_tu);
  const existingTo = dateTimeInputValue(order.gio_giao_du_kien_den);
  const initialDate = existingFrom.slice(0, 10) || today;
  const dialog = document.createElement('div');
  dialog.className = 'admin-delivery-dialog';
  dialog.innerHTML = `<div class="admin-delivery-dialog__scrim" data-delivery-close></div>
    <section class="admin-delivery-dialog__panel" role="dialog" aria-modal="true"
      aria-labelledby="admin-delivery-title" aria-describedby="admin-delivery-description" tabindex="-1">
      <header class="admin-delivery-dialog__header">
        <div><span class="admin-delivery-dialog__eyebrow">${isUpdate ? 'CẬP NHẬT LỊCH GIAO' : 'XÁC NHẬN ĐƠN HÀNG'}</span>
          <h2 id="admin-delivery-title">${isUpdate ? 'Sửa khung giờ giao' : 'Xác nhận và lên lịch giao'}</h2>
          <p id="admin-delivery-description">Đơn <strong>${escapeHtml(order.ma_don)}</strong></p></div>
        <button type="button" class="admin-delivery-dialog__icon-close" data-delivery-close aria-label="Đóng hộp thoại">×</button>
      </header>
      <form class="admin-delivery-dialog__form" novalidate>
        <aside class="admin-delivery-dialog__request" aria-label="Yêu cầu giao hàng của khách">
          <span class="admin-delivery-dialog__request-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
          <div><strong>Khách chưa chọn giờ cụ thể</strong>
           <p>Ưu tiên: <b>${escapeHtml(deliveryPreferenceLabel(order.kieu_gio_giao))}</b>.
             Cửa hàng xác nhận khung giờ dự kiến bên dưới.</p></div>
        </aside>
        <section class="admin-delivery-dialog__section" aria-labelledby="delivery-window-suggestions-title">
          <div class="admin-delivery-dialog__section-heading"><div><h3 id="delivery-window-suggestions-title">Khung giờ gợi ý</h3>
           <p>Chọn nhanh một khung phù hợp với giờ hoạt động.</p></div></div>
          <div class="admin-delivery-dialog__suggestions" data-delivery-suggestions></div>
        </section>
        <section class="admin-delivery-dialog__section admin-delivery-dialog__schedule" aria-label="Thời gian giao dự kiến">
          <div class="admin-delivery-dialog__date">
           <label for="delivery-window-date-display">Ngày giao <span>*</span></label>
           <div id="delivery-window-date" data-name="ngay_giao"></div>
          </div>
          <div class="admin-delivery-dialog__times">
           <div><label for="delivery-window-from">Giao từ <span>*</span></label>
             <select id="delivery-window-from" aria-describedby="delivery-window-from-error">
               <option value="">Chọn giờ bắt đầu</option></select>
             <small class="admin-delivery-dialog__field-error" id="delivery-window-from-error" aria-live="polite"></small></div>
           <span class="admin-delivery-dialog__time-separator" aria-hidden="true">đến</span>
           <div><label for="delivery-window-to">Giao đến <span>*</span></label>
             <select id="delivery-window-to" aria-describedby="delivery-window-to-error">
               <option value="">Chọn giờ kết thúc</option></select>
             <small class="admin-delivery-dialog__field-error" id="delivery-window-to-error" aria-live="polite"></small></div>
          </div>
          <p class="admin-delivery-dialog__summary" data-delivery-summary aria-live="polite">Chọn ngày và giờ để xem tóm tắt lịch giao.</p>
        </section>
        <section class="admin-delivery-dialog__section admin-delivery-dialog__note">
          <label for="delivery-window-note">Ghi chú giao <span>(không bắt buộc)</span></label>
          <textarea id="delivery-window-note" name="ghi_chu_giao" rows="2" maxlength="255"
           placeholder="Ví dụ: Gọi trước khi giao">${escapeHtml(order.ghi_chu_giao || '')}</textarea>
          <div class="admin-delivery-dialog__meta"><span>Tối đa 255 ký tự</span>
           <span data-delivery-note-count>${Array.from(order.ghi_chu_giao || '').length}/255</span></div>
          <small class="admin-delivery-dialog__field-error" id="delivery-window-note-error" aria-live="polite"></small>
        </section>
        <p class="admin-delivery-dialog__api-error" role="alert" data-delivery-api-error tabindex="-1" hidden></p>
        <footer class="admin-delivery-dialog__actions">
          <button type="button" class="admin-button" data-delivery-close>Đóng</button>
          <button type="submit" class="ms-btn ms-btn--green" data-delivery-submit>
            <span data-delivery-submit-label>${isUpdate ? 'Cập nhật khung giờ' : 'Xác nhận đơn và xuất kho'}</span>
          </button>
        </footer>
      </form>
    </section>`;

  const panel = dialog.querySelector('.admin-delivery-dialog__panel');
  const form = dialog.querySelector('form');
  const dateField = mountDateField(dialog.querySelector('#delivery-window-date'), {
    label: 'Ngày giao',
    required: true,
    min: today,
    max: tomorrow,
    value: initialDate,
  });
  const dateInput = dateField.dateInput;
  const fromInput = form.querySelector('#delivery-window-from');
  const toInput = form.querySelector('#delivery-window-to');
  const noteInput = form.querySelector('#delivery-window-note');
  const suggestions = dialog.querySelector('[data-delivery-suggestions]');
  const summary = dialog.querySelector('[data-delivery-summary]');
  const fromError = dialog.querySelector('#delivery-window-from-error');
  const toError = dialog.querySelector('#delivery-window-to-error');
  const noteError = dialog.querySelector('#delivery-window-note-error');
  const apiError = dialog.querySelector('[data-delivery-api-error]');
  const submitButton = dialog.querySelector('[data-delivery-submit]');
  const submitLabel = dialog.querySelector('[data-delivery-submit-label]');
  const noteCount = dialog.querySelector('[data-delivery-note-count]');
  const previousOverflow = document.body.style.overflow;
  const submitText = submitLabel.textContent;
  let sending = false;
  let closing = false;

  function currentTime() {
    return toApiDateTime(serverNow());
  }

  function setFieldError(input, target, message) {
    target.textContent = message;
    input.setAttribute('aria-invalid', String(Boolean(message)));
  }

  function refreshEndOptions(preferred = toInput.value) {
    const times = deliveryTimeOptions(dateField.value, windows, currentTime(), {
      kind: 'end',
      startTime: fromInput.value,
    });
    toInput.innerHTML = `<option value="">Chọn giờ kết thúc</option>${times.map((time) =>
      `<option value="${time}">${time}</option>`).join('')}`;
    toInput.value = times.includes(preferred) ? preferred : '';
    toInput.disabled = !fromInput.value || !times.length;
  }

  function refreshStartOptions(preferred = '') {
    const times = deliveryTimeOptions(dateField.value, windows, currentTime());
    fromInput.innerHTML = `<option value="">Chọn giờ bắt đầu</option>${times.map((time) =>
      `<option value="${time}">${time}</option>`).join('')}`;
    fromInput.value = times.includes(preferred) ? preferred : '';
    refreshEndOptions();
  }

  function renderSuggestions() {
    const options = suggestedDeliveryWindows(dateField.value, windows, currentTime());
    if (!options.length) {
      suggestions.innerHTML = '<span class="admin-delivery-dialog__suggestion-empty">Không còn khung giờ phù hợp trong ngày này.</span>';
      return;
    }
    const dayLabel = dateField.value === toApiDate(serverNow()) ? 'Hôm nay' : 'Ngày mai';
    suggestions.innerHTML = options.map((option) => `<button type="button"
      class="admin-delivery-dialog__suggestion" data-delivery-from="${option.from}" data-delivery-to="${option.to}">
      <span>${dayLabel}</span><strong>${option.from} – ${option.to}</strong></button>`).join('');
  }

  function updateSummary() {
    const date = dateField.value;
    const from = fromInput.value;
    const to = toInput.value;
    if (!date || !from || !to) {
      summary.textContent = 'Chọn ngày và giờ để xem tóm tắt lịch giao.';
      return;
    }
    const fromValue = `${date}T${from}`;
    const toValue = `${date}T${to}`;
    const startMinutes = Number(from.slice(0, 2)) * 60 + Number(from.slice(3, 5));
    const endMinutes = Number(to.slice(0, 2)) * 60 + Number(to.slice(3, 5));
    const duration = endMinutes - startMinutes;
    summary.innerHTML = `<i class="bi bi-calendar-check" aria-hidden="true"></i>
      <span><strong>${escapeHtml(formatDateTime(fromValue))} – ${escapeHtml(formatDateTime(toValue))}</strong>
      <small>Thời lượng dự kiến ${Math.floor(duration / 60)} giờ ${duration % 60 ? `${duration % 60} phút` : ''}</small></span>`;
  }

  function refreshSchedule({ from = '', to = '' } = {}) {
    refreshStartOptions(from);
    refreshEndOptions(to);
    renderSuggestions();
    updateSummary();
  }

  function close(force = false) {
    if (closing || (sending && !force)) return;
    closing = true;
    activeDeliveryDialog = null;
    document.body.style.overflow = previousOverflow;
    dialog.classList.remove('is-open');
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    window.setTimeout(() => dialog.remove(), reducedMotion ? 0 : 190);
    if (returnFocus instanceof HTMLElement && returnFocus.isConnected) returnFocus.focus();
  }

  function setSending(value) {
    sending = value;
    form.querySelectorAll('input,select,textarea,button').forEach((input) => { input.disabled = value; });
    if (!value) toInput.disabled = !fromInput.value || toInput.options.length <= 1;
    submitButton.setAttribute('aria-busy', String(value));
    submitLabel.innerHTML = value
      ? '<span class="admin-delivery-dialog__spinner" aria-hidden="true"></span> Đang xử lý...'
      : submitText;
  }

  activeDeliveryDialog = { close };
  document.body.style.overflow = 'hidden';
  document.body.append(dialog);
  requestAnimationFrame(() => dialog.classList.add('is-open'));
  refreshSchedule({
    from: existingFrom.slice(11, 16),
    to: existingTo.slice(11, 16),
  });
  dateInput.focus();

  noteInput.addEventListener('input', () => {
    const characters = Array.from(noteInput.value);
    if (characters.length > 255) {
      noteInput.value = characters.slice(0, 255).join('');
    }
    noteCount.textContent = `${Math.min(characters.length, 255)}/255`;
    noteError.textContent = '';
    noteInput.setAttribute('aria-invalid', 'false');
    apiError.hidden = true;
  });
  dateField.addEventListener('change', () => {
    setFieldError(fromInput, fromError, '');
    setFieldError(toInput, toError, '');
    apiError.hidden = true;
    refreshSchedule();
  });
  fromInput.addEventListener('change', () => {
    setFieldError(fromInput, fromError, '');
    setFieldError(toInput, toError, '');
    apiError.hidden = true;
    refreshEndOptions();
    updateSummary();
  });
  toInput.addEventListener('change', () => {
    setFieldError(toInput, toError, '');
    apiError.hidden = true;
    updateSummary();
  });
  suggestions.addEventListener('click', (event) => {
    const button = event.target.closest('[data-delivery-from]');
    if (!button) return;
    refreshSchedule({ from: button.dataset.deliveryFrom, to: button.dataset.deliveryTo });
    setFieldError(fromInput, fromError, '');
    setFieldError(toInput, toError, '');
    apiError.hidden = true;
  });
  dialog.addEventListener('click', (event) => {
    if (event.target.closest('[data-delivery-close]')) close();
  });
  dialog.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      const calendar = dialog.querySelector('.ms-date-calendar:not([hidden])');
      if (calendar && event.target.closest('.ms-date-field')) {
        dateField.querySelector('.ms-date-field__toggle').click();
        return;
      }
      close();
    } else if (event.ctrlKey && event.key === 'Enter') {
      event.preventDefault();
      form.requestSubmit();
    } else if (event.key === 'Tab') {
      const focusable = [...panel.querySelectorAll('input:not(:disabled),select:not(:disabled),textarea:not(:disabled),button:not(:disabled)')]
        .filter((element) => element.getClientRects().length > 0);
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
  }, true);
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (sending || closing) return;
    setFieldError(fromInput, fromError, '');
    setFieldError(toInput, toError, '');
    setFieldError(noteInput, noteError, '');
    apiError.hidden = true;
    const dateValid = dateField.validate();
    const date = dateField.value;
    const from = fromInput.value ? `${date}T${fromInput.value}` : '';
    const to = toInput.value ? `${date}T${toInput.value}` : '';
    const validation = dateValid ? validateDeliveryWindow(from, to, {
      now: currentTime(),
      windows,
      toleranceSeconds: 0,
    }) : { field: 'date', message: '' };
    if (!dateValid || validation) {
      if (validation?.field === 'from') setFieldError(fromInput, fromError, validation.message);
      if (validation?.field === 'to') setFieldError(toInput, toError, validation.message);
      (validation?.field === 'to' ? toInput : validation?.field === 'from' ? fromInput : dateInput).focus();
      return;
    }

    setSending(true);
    busy = true;
    try {
      const body = {
        gio_giao_du_kien_tu: from,
        gio_giao_du_kien_den: to,
        ghi_chu_giao: noteInput.value.trim() || null,
      };
      const outcome = await runAfterOrderChange(
        () => api.patch(
          `/admin/orders/${encodeURIComponent(id)}/${isUpdate ? 'delivery-window' : 'confirm'}`,
          body,
        ),
        () => window.MSOrderAttention?.refresh() ?? Promise.resolve(),
      );
      reportAttentionRefresh(outcome);
      setSending(false);
      busy = false;
      close(true);
      toast(isUpdate ? 'Đã cập nhật khung giờ giao.' : 'Đã xác nhận đơn và xuất kho theo FEFO.');
      await load();
    } catch (error) {
      busy = false;
      setSending(false);
      const errors = error instanceof ApiError ? error.errors : null;
      if (errors && typeof errors.gio_giao_du_kien_tu === 'string') {
        setFieldError(fromInput, fromError, errors.gio_giao_du_kien_tu);
      }
      if (errors && typeof errors.gio_giao_du_kien_den === 'string') {
        setFieldError(toInput, toError, errors.gio_giao_du_kien_den);
      }
      if (errors && typeof errors.ghi_chu_giao === 'string') {
        setFieldError(noteInput, noteError, errors.ghi_chu_giao);
      }
      apiError.textContent = error instanceof ApiError
        && error.status === 409
        && error.code === 'ORDER_INVALID_TRANSITION'
        ? 'Trạng thái đơn đã thay đổi; không thể cập nhật khung giờ này.'
        : error instanceof Error ? error.message : 'Không thể cập nhật khung giờ giao.';
      apiError.hidden = false;
      if (error instanceof ApiError && error.status === 409 && error.code === 'ORDER_INVALID_TRANSITION') {
        await load();
      }
      (fromError.textContent ? fromInput : toError.textContent ? toInput : noteError.textContent ? noteInput : apiError).focus();
    }
  });
}

function shiftApiDate(value, days) {
  const [year, month, day] = value.split('-').map(Number);
  const shifted = new Date(Date.UTC(year, month - 1, day + days));
  return `${String(shifted.getUTCFullYear()).padStart(4, '0')}-${String(shifted.getUTCMonth() + 1).padStart(2, '0')}-${String(shifted.getUTCDate()).padStart(2, '0')}`;
}

async function cancelOrder() {
  if (busy || cancelDialogOpen) return;
  cancelDialogOpen = true;
  try {
    await reasonDialog({
      variant: 'cancel',
      title: 'Hủy đơn hàng',
      message: 'Bạn sắp hủy đơn',
      orderCode: order.ma_don,
      fieldName: 'ly_do',
      label: 'Lý do hủy',
      placeholder: 'Ví dụ: Khách yêu cầu hủy, hết hàng...',
      hint: 'Bắt buộc, tối đa 255 ký tự.',
      required: true,
      requiredMessage: 'Vui lòng nhập lý do hủy đơn.',
      maxLength: 255,
      maxLengthMessage: 'Lý do hủy không được vượt quá 255 ký tự.',
      suggestions: ['Hết hàng', 'Khách yêu cầu hủy', 'Không liên hệ được khách', 'Sai thông tin đơn'],
      cancelText: 'Quay lại',
      confirmText: 'Xác nhận hủy đơn',
      busyText: 'Đang hủy...',
      onBusyChange: (sending) => {
        busy = sending;
        const cancelButton = qs('#order-cancel');
        if (cancelButton) cancelButton.disabled = sending;
      },
      onConfirm: async (payload) => {
        const outcome = await runAfterOrderChange(
          () => api.patch(`/admin/orders/${encodeURIComponent(id)}/cancel`, payload),
          () => window.MSOrderAttention?.refresh() ?? Promise.resolve(),
        );
        reportAttentionRefresh(outcome);
        toast('Đã hủy đơn hàng.');
        await load();
        qs('.admin-detail-toolbar h2')?.focus();
      },
    });
  } finally {
    busy = false;
    cancelDialogOpen = false;
  }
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
