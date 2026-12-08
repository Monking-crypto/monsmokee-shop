// order-detail.js - chi tiết và thao tác xử lý đơn hàng theo API Admin
import { api, ApiError } from '../core/api.js';
import { escapeHtml, qs, toast } from '../core/ui.js';
import { formatDate, formatDateTime, formatVnd } from '../core/format.js';
import { labelOf, ORDER_STATUS_LABELS, ORDER_STATUS_META, ORDER_RECEIVE_LABELS, PAYMENT_METHOD_LABELS } from '../core/constants.js';
import { confirmDialog } from '../components/confirm-dialog.js';
import { reasonDialog } from '../components/reason-dialog.js';
import { runAfterOrderChange } from '../core/order-attention-logic.js';

const root = qs('#admin-page-content');
const id = new URLSearchParams(location.search).get('id');
let order = null;
let busy = false;
let cancelDialogOpen = false;
let activeDeliveryDialog = null;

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

function localDateTimeValue(value = new Date()) {
  return new Date(value.getTime() - value.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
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

function openDeliveryWindowDialog(mode) {
  if (busy || activeDeliveryDialog || order.hinh_thuc_nhan !== 'GIAO_HANG') return;
  const isUpdate = mode === 'update';
  const returnFocus = document.activeElement;
  const dialog = document.createElement('div');
  const now = new Date();
  const tomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
  const maxDateTime = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}T23:59`;
  dialog.className = 'admin-delivery-dialog';
  dialog.innerHTML = `<div class="admin-delivery-dialog__scrim" data-delivery-close></div>
    <section class="admin-delivery-dialog__panel" role="dialog" aria-modal="true"
      aria-labelledby="admin-delivery-title" aria-describedby="admin-delivery-description" tabindex="-1">
      <h2 id="admin-delivery-title">${isUpdate ? 'Sửa khung giờ giao' : 'Xác nhận và lên lịch giao'}</h2>
      <p id="admin-delivery-description">Đơn ${escapeHtml(order.ma_don)} · Khách chọn: <strong>${escapeHtml(deliveryPreferenceLabel(order.kieu_gio_giao))}</strong></p>
      <form class="admin-delivery-dialog__form" novalidate>
        <label for="delivery-window-from">Giao từ *</label>
        <input id="delivery-window-from" name="gio_giao_du_kien_tu" type="datetime-local" required
          min="${localDateTimeValue(now)}" max="${maxDateTime}" value="${escapeHtml(dateTimeInputValue(order.gio_giao_du_kien_tu))}"
          aria-describedby="delivery-window-from-error">
        <small class="admin-delivery-dialog__field-error" id="delivery-window-from-error" aria-live="polite"></small>
        <label for="delivery-window-to">Giao đến *</label>
        <input id="delivery-window-to" name="gio_giao_du_kien_den" type="datetime-local" required
          min="${localDateTimeValue(now)}" max="${maxDateTime}" value="${escapeHtml(dateTimeInputValue(order.gio_giao_du_kien_den))}"
          aria-describedby="delivery-window-to-error">
        <small class="admin-delivery-dialog__field-error" id="delivery-window-to-error" aria-live="polite"></small>
        <label for="delivery-window-note">Ghi chú giao <span>(không bắt buộc)</span></label>
        <textarea id="delivery-window-note" name="ghi_chu_giao" rows="3" maxlength="255"
          placeholder="Ví dụ: Gọi trước khi giao">${escapeHtml(order.ghi_chu_giao || '')}</textarea>
        <div class="admin-delivery-dialog__meta"><span>Khung giờ cần nằm trong giờ hoạt động hôm nay hoặc ngày mai.</span><span data-delivery-note-count>${Array.from(order.ghi_chu_giao || '').length}/255</span></div>
        <p class="admin-delivery-dialog__api-error" role="alert" data-delivery-api-error hidden></p>
        <footer class="admin-delivery-dialog__actions">
          <button type="button" class="admin-button" data-delivery-close>Quay lại</button>
          <button type="submit" class="ms-btn ms-btn--green" data-delivery-submit>
            <span data-delivery-submit-label>${isUpdate ? 'Cập nhật khung giờ' : 'Xác nhận đơn và xuất kho'}</span>
          </button>
        </footer>
      </form>
    </section>`;

  const panel = dialog.querySelector('.admin-delivery-dialog__panel');
  const form = dialog.querySelector('form');
  const fromInput = form.elements.gio_giao_du_kien_tu;
  const toInput = form.elements.gio_giao_du_kien_den;
  const noteInput = form.elements.ghi_chu_giao;
  const fromError = dialog.querySelector('#delivery-window-from-error');
  const toError = dialog.querySelector('#delivery-window-to-error');
  const apiError = dialog.querySelector('[data-delivery-api-error]');
  const submitButton = dialog.querySelector('[data-delivery-submit]');
  const submitLabel = dialog.querySelector('[data-delivery-submit-label]');
  const cancelButton = dialog.querySelector('[data-delivery-close]:not(.admin-delivery-dialog__scrim)');
  const noteCount = dialog.querySelector('[data-delivery-note-count]');
  const previousOverflow = document.body.style.overflow;
  const submitText = submitLabel.textContent;
  let sending = false;
  let closing = false;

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
    form.querySelectorAll('input,textarea,button').forEach((input) => { input.disabled = value; });
    submitButton.setAttribute('aria-busy', String(value));
    submitLabel.innerHTML = value
      ? '<span class="admin-delivery-dialog__spinner" aria-hidden="true"></span> Đang xử lý...'
      : submitText;
  }

  function showFieldError(input, target, message) {
    target.textContent = message;
    input.setAttribute('aria-invalid', String(Boolean(message)));
  }

  activeDeliveryDialog = { close };
  document.body.style.overflow = 'hidden';
  document.body.append(dialog);
  requestAnimationFrame(() => dialog.classList.add('is-open'));
  fromInput.focus();

  noteInput.addEventListener('input', () => {
    const characters = Array.from(noteInput.value);
    if (characters.length > 255) {
      noteInput.value = characters.slice(0, 255).join('');
    }
    noteCount.textContent = `${Math.min(characters.length, 255)}/255`;
  });
  dialog.addEventListener('click', (event) => {
    if (event.target.closest('[data-delivery-close]')) close();
  });
  dialog.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      close();
    } else if (event.ctrlKey && event.key === 'Enter') {
      event.preventDefault();
      form.requestSubmit();
    } else if (event.key === 'Tab') {
      const focusable = [...panel.querySelectorAll('input:not(:disabled),textarea:not(:disabled),button:not(:disabled)')];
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
    if (sending || closing) return;
    const from = fromInput.value;
    const to = toInput.value;
    showFieldError(fromInput, fromError, '');
    showFieldError(toInput, toError, '');
    apiError.hidden = true;
    let invalid = false;
    if (!from) {
      showFieldError(fromInput, fromError, 'Chọn thời điểm bắt đầu giao.');
      invalid = true;
    }
    if (!to) {
      showFieldError(toInput, toError, 'Chọn thời điểm kết thúc giao.');
      invalid = true;
    } else if (from && to <= from) {
      showFieldError(toInput, toError, 'Thời điểm kết thúc phải sau thời điểm bắt đầu.');
      invalid = true;
    }
    if (invalid) {
      (fromError.textContent ? fromInput : toInput).focus();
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
        showFieldError(fromInput, fromError, errors.gio_giao_du_kien_tu);
      }
      if (errors && typeof errors.gio_giao_du_kien_den === 'string') {
        showFieldError(toInput, toError, errors.gio_giao_du_kien_den);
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
      fromInput.focus();
    }
  });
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
