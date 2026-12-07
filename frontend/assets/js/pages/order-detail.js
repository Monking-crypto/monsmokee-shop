import { api, ApiError } from '../core/api.js';
import { confirmDialog } from '../components/confirm-dialog.js';
import { mountHeader } from '../components/header.js';
import { mountFooter } from '../components/footer.js';
import { mountBottomNav } from '../components/bottom-nav.js';
import { escapeHtml, qs, toast } from '../core/ui.js';
import { formatDateTime, formatVnd } from '../core/format.js';
import { labelOf, ORDER_STATUS_LABELS, ORDER_RECEIVE_LABELS, PAYMENT_METHOD_LABELS } from '../core/constants.js';

const root = qs('#customer-order-detail');
const id = new URLSearchParams(location.search).get('id');
let order;
const reviewedProductIds = new Set();
const reviewChannel = typeof BroadcastChannel === 'function'
  ? new BroadcastChannel('monsmokee-product-reviews')
  : null;

window.addEventListener('pagehide', () => reviewChannel?.close(), { once: true });

function renderAddress(address) {
  if (!address || typeof address !== 'object') return '—';
  if (address.loai === 'CUA_HANG') return address.dia_chi || 'Nhận tại cửa hàng';
  return [address.chi_tiet, address.phuong_xa, address.quan_huyen, address.tinh].filter(Boolean).join(', ') || '—';
}

function deliveryPreferenceLabel(value) {
  return value === 'TRONG_NGAY_HOAC_NGAY_MAI'
    ? 'Giao trong ngày hoặc ngày mai'
    : 'Càng sớm càng tốt';
}

function cancellationActorLabel(value) {
  if (value === 'KHACH') return 'Khách hủy';
  if (value === 'CUA_HANG') return 'Cửa hàng hủy';
  if (value === 'HE_THONG') return 'Hệ thống tự hủy';
  return '';
}

function render() {
  const summary = order.summary || {};
  const canCancel = order.trang_thai === 'CHO_XU_LY';
  const canReview = order.trang_thai === 'THANH_CONG';
  const isPickup = order.hinh_thuc_nhan === 'CLICK_COLLECT';
  const items = Array.isArray(order.items) ? order.items : [];
  const history = Array.isArray(order.lich_su) ? order.lich_su : [];
  root.setAttribute('aria-busy', 'false');
  root.innerHTML = `<div class="orders-detail-toolbar"><a href="don-hang.html"><i class="bi bi-arrow-left" aria-hidden="true"></i> Quay lại đơn hàng</a>
    <span class="customer-order-status">${escapeHtml(labelOf(ORDER_STATUS_LABELS, order.trang_thai))}</span></div>
    <section class="customer-order-detail-card">
      <h2>Đơn ${escapeHtml(order.ma_don)}</h2>
      <p>Đặt lúc ${formatDateTime(order.ngay_tao)}</p>
      <dl class="customer-order-detail__definition">
        <dt>Người nhận</dt><dd>${escapeHtml(order.ten_nguoi_nhan || '')}</dd>
        <dt>Số điện thoại</dt><dd>${escapeHtml(order.so_dien_thoai || '')}</dd>
        <dt>Hình thức nhận</dt><dd>${escapeHtml(labelOf(ORDER_RECEIVE_LABELS, order.hinh_thuc_nhan))}</dd>
        <dt>Địa chỉ / cửa hàng</dt><dd>${escapeHtml(renderAddress(order.dia_chi))}</dd>
        ${isPickup
          ? `<dt>Giờ hẹn nhận</dt><dd>${order.lich_hen ? formatDateTime(order.lich_hen) : '—'}</dd>`
          : `<dt>Thời gian giao mong muốn</dt><dd>${escapeHtml(deliveryPreferenceLabel(order.kieu_gio_giao))}</dd>
            <dt>Khung giờ giao dự kiến</dt><dd>${order.gio_giao_du_kien_tu && order.gio_giao_du_kien_den
              ? `${formatDateTime(order.gio_giao_du_kien_tu)} – ${formatDateTime(order.gio_giao_du_kien_den)}`
              : 'Chờ cửa hàng xác nhận'}</dd>
            ${order.ghi_chu_giao ? `<dt>Ghi chú giao</dt><dd>${escapeHtml(order.ghi_chu_giao)}</dd>` : ''}`}
        ${order.trang_thai === 'DA_HUY' ? `
          ${order.ly_do_huy ? `<dt>Lý do hủy</dt><dd>${escapeHtml(order.ly_do_huy)}</dd>` : ''}
          ${order.thoi_diem_huy || order.ngay_huy ? `<dt>Thời điểm hủy</dt><dd>${formatDateTime(order.thoi_diem_huy || order.ngay_huy)}</dd>` : ''}
          ${cancellationActorLabel(order.nguoi_huy_loai) ? `<dt>Người hủy</dt><dd>${escapeHtml(cancellationActorLabel(order.nguoi_huy_loai))}</dd>` : ''}
        ` : ''}
        <dt>Thanh toán</dt><dd>${escapeHtml(labelOf(PAYMENT_METHOD_LABELS, order.phuong_thuc_thanh_toan) || '—')}</dd>
        ${order.ghi_chu ? `<dt>Ghi chú</dt><dd>${escapeHtml(order.ghi_chu)}</dd>` : ''}
      </dl>
      <h3>Sản phẩm</h3>
      <div class="customer-order-items" id="customer-order-items">${items.map((item) => {
        const productId = Number(item.san_pham_id);
        const hasReviewAction = canReview && Number.isInteger(productId) && productId > 0;
        const reviewed = reviewedProductIds.has(productId);
        return `<div class="customer-order-item">
          <span>${escapeHtml(item.ten)} <small>× ${Number(item.so_luong) || 0}</small></span>
          <strong>${formatVnd(item.thanh_tien)}</strong>
          ${hasReviewAction ? `<button class="ms-btn ms-btn--ghost customer-order-review" type="button"
            data-review-product="${productId}" ${reviewed ? 'disabled' : ''}>${reviewed ? 'Đã đánh giá' : 'Đánh giá'}</button>` : ''}
        </div>`;
      }).join('')}</div>
      <dl class="customer-order-summary">
        <dt>Tiền hàng</dt><dd>${formatVnd(summary.tong_tien_hang)}</dd>
        <dt>Giảm giá</dt><dd>−${formatVnd(summary.so_tien_duoc_giam)}</dd>
        <dt>Phí vận chuyển</dt><dd>${formatVnd(summary.phi_van_chuyen)}</dd>
        <dt>Tổng thanh toán</dt><dd>${formatVnd(summary.tong_thanh_toan)}</dd>
      </dl>
      ${history.length ? `<h3>Lịch sử đơn hàng</h3><ol class="customer-order-history">${history.map((entry) => `<li>
        <strong>${escapeHtml(labelOf(ORDER_STATUS_LABELS, entry.trang_thai_moi) || 'Cập nhật')}</strong>
        <span>${formatDateTime(entry.ngay_tao)}</span></li>`).join('')}</ol>` : ''}
      ${canCancel ? '<button class="ms-btn ms-btn--ghost" id="customer-order-cancel" type="button">Hủy đơn hàng</button>' : ''}
    </section>`;
  qs('#customer-order-cancel')?.addEventListener('click', cancelOrder);
  root.querySelectorAll('[data-review-product]').forEach((button) => {
    button.addEventListener('click', () => {
      const product = items.find((item) => Number(item.san_pham_id) === Number(button.dataset.reviewProduct));
      if (product && !reviewedProductIds.has(Number(product.san_pham_id))) {
        openReviewDialog(product, button);
      }
    });
  });
  if (location.hash === '#customer-order-items') {
    requestAnimationFrame(() => root.querySelector('#customer-order-items')?.scrollIntoView({ block: 'start' }));
  }
}

function updateReviewButtons(productId) {
  root.querySelectorAll(`[data-review-product="${productId}"]`).forEach((button) => {
    button.textContent = 'Đã đánh giá';
    button.disabled = true;
  });
}

function openReviewDialog(product, trigger) {
  const productId = Number(product.san_pham_id);
  if (!Number.isInteger(productId) || productId < 1 || reviewedProductIds.has(productId)) return;
  const returnFocus = trigger;
  const dialog = document.createElement('div');
  dialog.className = 'order-review-dialog';
  dialog.innerHTML = `<div class="order-review-dialog__scrim" data-review-close></div>
    <section class="order-review-dialog__panel" role="dialog" aria-modal="true"
      aria-labelledby="order-review-title" aria-describedby="order-review-product" tabindex="-1">
      <h2 id="order-review-title">Đánh giá sản phẩm</h2>
      <p class="order-review-dialog__product" id="order-review-product">${escapeHtml(product.ten)}</p>
      <form class="order-review-dialog__form" novalidate>
        <fieldset class="order-review-dialog__rating">
          <legend>Chọn số sao <span aria-hidden="true">*</span></legend>
          <div class="order-review-dialog__stars" role="radiogroup" aria-label="Số sao đánh giá"
            aria-describedby="order-review-stars-error">
            ${[1, 2, 3, 4, 5].map((rating) => `<button type="button" role="radio" aria-checked="false"
              tabindex="${rating === 1 ? '0' : '-1'}" data-review-star="${rating}" aria-label="${rating} sao">★</button>`).join('')}
          </div>
          <small class="order-review-dialog__field-error" id="order-review-stars-error" aria-live="polite"></small>
        </fieldset>
        <label for="order-review-comment">Nhận xét <span>(không bắt buộc)</span></label>
        <textarea id="order-review-comment" aria-invalid="false"
          aria-describedby="order-review-comment-hint order-review-comment-error"
          placeholder="Chia sẻ trải nghiệm của bạn..." rows="4"></textarea>
        <div class="order-review-dialog__meta"><small id="order-review-comment-hint">Tối đa 500 ký tự.</small>
          <span data-review-count>0/500</span></div>
        <small class="order-review-dialog__field-error" id="order-review-comment-error" aria-live="polite"></small>
        <p class="order-review-dialog__api-error" role="alert" data-review-api-error hidden></p>
        <div class="order-review-dialog__actions">
          <button class="ms-btn ms-btn--ghost" type="button" data-review-close>Hủy</button>
          <button class="ms-btn ms-btn--green" type="submit" data-review-submit>Gửi đánh giá</button>
        </div>
      </form>
    </section>`;

  const panel = dialog.querySelector('.order-review-dialog__panel');
  const form = dialog.querySelector('form');
  const starButtons = [...dialog.querySelectorAll('[data-review-star]')];
  const starsError = dialog.querySelector('#order-review-stars-error');
  const comment = dialog.querySelector('#order-review-comment');
  const commentError = dialog.querySelector('#order-review-comment-error');
  const count = dialog.querySelector('[data-review-count]');
  const apiError = dialog.querySelector('[data-review-api-error]');
  const cancelButton = dialog.querySelector('[data-review-close]:not(.order-review-dialog__scrim)');
  const submitButton = dialog.querySelector('[data-review-submit]');
  const submitLabel = submitButton.textContent;
  const previousOverflow = document.body.style.overflow;
  let selectedRating = 0;
  let sending = false;
  let closing = false;

  function paintStars(value) {
    starButtons.forEach((button) => {
      const rating = Number(button.dataset.reviewStar);
      button.classList.toggle('is-active', rating <= value);
      button.setAttribute('aria-checked', String(rating === selectedRating));
      button.tabIndex = rating === (selectedRating || 1) ? 0 : -1;
    });
  }

  function setRating(value, focus = false) {
    selectedRating = value;
    paintStars(value);
    starsError.textContent = '';
    dialog.querySelector('.order-review-dialog__rating').setAttribute('aria-invalid', 'false');
    if (focus) starButtons[value - 1].focus();
  }

  function setSending(value) {
    sending = value;
    starButtons.forEach((button) => { button.disabled = value; });
    comment.disabled = value;
    cancelButton.disabled = value;
    submitButton.disabled = value;
    submitButton.setAttribute('aria-busy', String(value));
    if (value) panel.focus();
    submitButton.innerHTML = value
      ? '<span class="order-review-dialog__spinner" aria-hidden="true"></span> Đang gửi...'
      : submitLabel;
  }

  function close(force = false) {
    if (closing || (sending && !force)) return;
    closing = true;
    document.body.style.overflow = previousOverflow;
    dialog.classList.remove('is-open');
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    window.setTimeout(() => dialog.remove(), reducedMotion ? 0 : 180);
    if (returnFocus.isConnected) returnFocus.focus();
  }

  starButtons.forEach((button) => {
    button.addEventListener('click', () => setRating(Number(button.dataset.reviewStar)));
    button.addEventListener('pointerenter', () => paintStars(Number(button.dataset.reviewStar)));
    button.addEventListener('focus', () => paintStars(Number(button.dataset.reviewStar)));
    button.addEventListener('keydown', (event) => {
      let next = Number(button.dataset.reviewStar);
      if (event.key === 'ArrowRight' || event.key === 'ArrowUp') next = Math.min(5, next + 1);
      else if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') next = Math.max(1, next - 1);
      else if (event.key === 'Home') next = 1;
      else if (event.key === 'End') next = 5;
      else return;
      event.preventDefault();
      setRating(next, true);
    });
  });
  dialog.querySelector('.order-review-dialog__stars').addEventListener('pointerleave', () => paintStars(selectedRating));
  comment.addEventListener('input', () => {
    const characters = Array.from(comment.value);
    if (characters.length > 500) {
      const cursor = comment.selectionStart;
      comment.value = characters.slice(0, 500).join('');
      const nextCursor = Math.min(cursor, comment.value.length);
      comment.setSelectionRange(nextCursor, nextCursor);
    }
    count.textContent = `${Math.min(characters.length, 500)}/500`;
    commentError.textContent = '';
    comment.setAttribute('aria-invalid', 'false');
    apiError.hidden = true;
  });
  dialog.addEventListener('click', (event) => {
    if (event.target.closest('[data-review-close]')) close();
  });
  dialog.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      close();
    } else if (event.key === 'Tab') {
      const focusable = [...panel.querySelectorAll('button:not(:disabled), textarea:not(:disabled)')]
        .filter((element) => element.tabIndex >= 0);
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
    if (sending || closing) return;
    if (!selectedRating) {
      starsError.textContent = 'Vui lòng chọn số sao trước khi gửi.';
      dialog.querySelector('.order-review-dialog__rating').setAttribute('aria-invalid', 'true');
      starButtons[0].focus();
      return;
    }
    starsError.textContent = '';
    apiError.hidden = true;
    setSending(true);
    try {
      await api.post(`/products/${encodeURIComponent(productId)}/reviews`, {
        so_sao: selectedRating,
        binh_luan: comment.value.trim(),
      });
      reviewChannel?.postMessage({ productId });
      reviewedProductIds.add(productId);
      updateReviewButtons(productId);
      setSending(false);
      close(true);
      toast('Cảm ơn bạn đã gửi đánh giá.');
    } catch (error) {
      setSending(false);
      if (error instanceof ApiError && error.status === 409 && error.code === 'REVIEW_ALREADY_EXISTS') {
        reviewedProductIds.add(productId);
        updateReviewButtons(productId);
        close(true);
        toast('Bạn đã đánh giá sản phẩm này rồi.');
        return;
      }
      if (error instanceof ApiError && error.status === 422) {
        starsError.textContent = error.errors?.so_sao || '';
        commentError.textContent = error.errors?.binh_luan || '';
        dialog.querySelector('.order-review-dialog__rating')
          .setAttribute('aria-invalid', String(Boolean(starsError.textContent)));
        comment.setAttribute('aria-invalid', String(Boolean(commentError.textContent)));
      }
      apiError.textContent = error instanceof ApiError && error.status === 403 && error.code === 'REVIEW_NOT_ALLOWED'
        ? 'Chỉ có thể đánh giá sản phẩm đã mua trong đơn hàng hoàn tất.'
        : error instanceof ApiError && error.status === 429 && error.code === 'REVIEW_RATE_LIMITED'
          ? 'Bạn đã gửi quá nhiều đánh giá. Vui lòng thử lại sau.'
          : error instanceof ApiError
            ? error.message
            : 'Không thể gửi đánh giá. Vui lòng thử lại.';
      apiError.hidden = false;
      comment.focus();
    }
  });

  document.body.style.overflow = 'hidden';
  document.body.append(dialog);
  requestAnimationFrame(() => dialog.classList.add('is-open'));
  starButtons[0].focus();
}

async function cancelOrder() {
  const result = await confirmDialog({
    title: 'Hủy đơn hàng?',
    message: 'Chỉ đơn đang chờ xác nhận mới có thể hủy. Bạn có muốn tiếp tục?',
    confirmText: 'Hủy đơn hàng',
  });
  if (!result.confirmed) return;
  const button = qs('#customer-order-cancel');
  button.disabled = true;
  try {
    await api.patch(`/orders/${encodeURIComponent(id)}/cancel`, {});
    toast('Đã hủy đơn hàng.');
    await loadOrder();
  } catch (error) {
    toast(error.message || 'Không thể hủy đơn hàng.', 'error');
    await loadOrder();
  }
}

async function loadOrder() {
  if (!id || !/^[1-9]\d*$/.test(id)) {
    root.innerHTML = '<section class="orders-panel orders-panel--error"><h2>Đường dẫn đơn hàng không hợp lệ</h2><a href="don-hang.html">Quay lại đơn hàng</a></section>';
    return;
  }
  root.setAttribute('aria-busy', 'true');
  root.innerHTML = '<div class="orders-skeleton" aria-hidden="true"><div></div></div>';
  try {
    const data = await api.get(`/orders/${encodeURIComponent(id)}`);
    order = data.order;
    if (!order) throw new Error('Máy chủ chưa trả về chi tiết đơn hợp lệ.');
    render();
  } catch (error) {
    root.setAttribute('aria-busy', 'false');
    root.innerHTML = `<section class="orders-panel orders-panel--error"><h2>Không tải được đơn hàng</h2><p>${escapeHtml(error.message)}</p>
      <a class="ms-btn ms-btn--ghost" href="don-hang.html">Quay lại đơn hàng</a></section>`;
  }
}

await mountHeader(qs('#site-header'));
mountFooter(qs('#site-footer'));
mountBottomNav(qs('#bottom-nav'));
await loadOrder();
