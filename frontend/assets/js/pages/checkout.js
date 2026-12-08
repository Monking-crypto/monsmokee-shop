import { api, ApiError, serverNow } from '../core/api.js';
import { getCart } from '../core/cart.js';
import { escapeHtml, qs, setBusy } from '../core/ui.js';
import { formatVnd, toApiDate } from '../core/format.js';
import { mountHeader } from '../components/header.js';
import { mountFooter } from '../components/footer.js';
import { mountBottomNav } from '../components/bottom-nav.js';
import { isOutOfStock } from '../core/stock.js';
import { mountDateTimeField } from '../components/datetime-field.js';
import { getStoreInfo } from '../core/store-info.js';
import { CONFIG } from '../core/config.js';

const root = qs('#checkout-app');
const form = qs('#checkout-form');
const layout = qs('#checkout-layout');
const pageState = qs('#checkout-state');
const errorBox = qs('#checkout-error');
const previewState = qs('#checkout-preview-state');
const previewContent = qs('#checkout-preview-content');
const submitButton = qs('#checkout-submit');
const nameInput = qs('#checkout-name');
const phoneInput = qs('#checkout-phone');
const addressInput = qs('#checkout-address');
const appointmentInput = mountDateTimeField(qs('#checkout-appointment'), {
  name: 'lich_hen',
  label: 'Ngày và giờ hẹn',
  required: true,
  openTime: '07:00',
  closeTime: '21:30',
  minDate: () => toApiDate(serverNow()),
  minDateTime: () => serverNow(),
});
const noteInput = qs('#checkout-note');
const fulfillmentInputs = [...form.querySelectorAll('[name="hinh_thuc_nhan"]')];
const deliveryPreferenceInputs = [...form.querySelectorAll('[name="kieu_gio_giao"]')];

let customer;
let cart;
let preview;
let orderBusy = false;
let awaitingTotalConfirmation = false;
let requireFreshIdempotencyKey = false;
let previewRequestId = 0;
let fulfillment = localStorage.getItem('ms_fulfillment') === 'pickup'
  ? 'CLICK_COLLECT'
  : 'GIAO_HANG';

function savedAddress() {
  try {
    return JSON.parse(localStorage.getItem('ms_delivery') || 'null');
  } catch {
    return null;
  }
}

function addressText(address) {
  if (!address) return '';
  return address.street
    ? [address.street, address.ward, address.district, address.province].filter(Boolean).join(', ')
    : String(address.short || '');
}

function showPageState(message, isError = false) {
  pageState.textContent = message;
  pageState.className = isError ? 'ms-state checkout-alert--error' : 'ms-state';
  pageState.hidden = false;
  layout.hidden = true;
  root.setAttribute('aria-busy', 'false');
}

function showCheckoutError(message, action = '') {
  errorBox.innerHTML = `${escapeHtml(message)}${action}`;
  errorBox.hidden = false;
}

function clearCheckoutError() {
  errorBox.textContent = '';
  errorBox.hidden = true;
  awaitingTotalConfirmation = false;
  submitButton.disabled = !canSubmit();
}

function fieldError(input, message = '') {
  const field = input.closest('.field');
  field.classList.toggle('is-invalid', Boolean(message));
  input.setAttribute('aria-invalid', message ? 'true' : 'false');
  field.querySelector('.field__error').textContent = message;
}

function clearFieldErrors() {
  [nameInput, phoneInput, addressInput, appointmentInput].forEach((input) => fieldError(input));
}

function updateAddress() {
  const address = savedAddress();
  qs('#checkout-area').textContent = address?.short
    ? `Khu vực giao hàng: ${address.short}`
    : 'Chưa chọn khu vực giao hàng. Hãy chọn khu vực để xem phí ship.';
  addressInput.value = addressText(address);
}

function orderPayload() {
  const expectedTotal = Number(preview?.summary?.tong_thanh_toan);
  const payload = {
    hinh_thuc_nhan: fulfillment,
    ten_nguoi_nhan: nameInput.value.trim(),
    so_dien_thoai: phoneInput.value.trim(),
    phuong_thuc_thanh_toan: 'COD',
    ghi_chu: noteInput.value.trim(),
    tong_tien_ky_vong: expectedTotal,
  };
  if (fulfillment === 'GIAO_HANG') {
    payload.dia_chi = addressInput.value.trim();
    payload.khu_vuc_id = Number(savedAddress()?.khu_vuc_id);
    payload.kieu_gio_giao = form.elements.kieu_gio_giao.value || 'CANG_SOM';
  } else {
    payload.lich_hen = appointmentInput.value;
  }
  return payload;
}

function validateOrder(payload) {
  clearFieldErrors();
  let firstInvalid = null;
  const invalid = (input, message) => {
    fieldError(input, message);
    if (!firstInvalid) firstInvalid = input;
  };

  if (payload.ten_nguoi_nhan.length < 2 || payload.ten_nguoi_nhan.length > 100) {
    invalid(nameInput, 'Họ tên người nhận phải từ 2 đến 100 ký tự.');
  }
  if (!/^0\d{9}$/.test(payload.so_dien_thoai)) {
    invalid(phoneInput, 'Số điện thoại phải có đúng 10 chữ số và bắt đầu bằng 0.');
  }
  if (!Number.isSafeInteger(payload.tong_tien_ky_vong) || payload.tong_tien_ky_vong < 0) {
    showCheckoutError('Chưa có tổng đơn hàng hợp lệ. Vui lòng tính lại trước khi đặt.');
  }
  if (fulfillment === 'GIAO_HANG') {
    if (payload.dia_chi.length < 3 || payload.dia_chi.length > 255) {
      invalid(addressInput, 'Địa chỉ giao hàng phải từ 3 đến 255 ký tự.');
    }
    if (!Number.isInteger(payload.khu_vuc_id) || payload.khu_vuc_id < 1) {
      showCheckoutError('Vui lòng chọn khu vực giao hàng trước khi đặt đơn.');
    }
  } else if (!appointmentInput.validate()
    || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(payload.lich_hen)) {
    if (!firstInvalid) firstInvalid = appointmentInput;
  }

  if (firstInvalid) {
    firstInvalid.focus();
    return false;
  }
  return (Number.isInteger(payload.khu_vuc_id) || fulfillment !== 'GIAO_HANG')
    && Number.isSafeInteger(payload.tong_tien_ky_vong)
    && payload.tong_tien_ky_vong >= 0;
}

function previewPayload() {
  if (fulfillment === 'CLICK_COLLECT') return { hinh_thuc_nhan: fulfillment };
  return {
    hinh_thuc_nhan: fulfillment,
    khu_vuc_id: Number(savedAddress()?.khu_vuc_id),
    kieu_gio_giao: form.elements.kieu_gio_giao.value || 'CANG_SOM',
  };
}

function renderPreview(data) {
  const items = Array.isArray(data?.items) ? data.items : [];
  const summary = data?.summary || {};
  const unavailable = items.some(isOutOfStock);
  const codAvailable = Array.isArray(data?.phuong_thuc_thanh_toan_kha_dung)
    ? data.phuong_thuc_thanh_toan_kha_dung.includes('COD')
    : data?.giao_hang?.cho_phep_cod !== false;
  previewContent.innerHTML = `
    <div class="checkout-summary__items">${items.map((item) => `<div class="checkout-summary__item">
      <span>${escapeHtml(item.ten)} × ${Number(item.so_luong) || 0}</span>
      <strong>${formatVnd(Number(item.thanh_tien) || 0)}</strong>
    </div>`).join('')}</div>
    <div class="checkout-summary__lines">
      <div><span>Tạm tính</span><strong>${formatVnd(Number(summary.tam_tinh) || 0)}</strong></div>
      <div><span>Giảm giá</span><strong>−${formatVnd(Number(summary.so_tien_duoc_giam) || 0)}</strong></div>
      <div><span>Phí giao hàng</span><strong>${formatVnd(Number(summary.phi_ship_tam_tinh) || 0)}</strong></div>
      <div class="checkout-summary__total"><span>Tổng thanh toán</span><strong>${formatVnd(Number(summary.tong_thanh_toan) || 0)}</strong></div>
    </div>
    ${unavailable ? '<p class="checkout-summary__unavailable" role="alert">Có sản phẩm không còn đủ hàng. Vui lòng cập nhật giỏ hàng.</p>' : ''}
    ${!codAvailable ? '<p class="checkout-summary__unavailable" role="alert">Đơn hàng hiện chưa đủ điều kiện thanh toán COD.</p>' : ''}`;
  previewState.textContent = '';
  submitButton.disabled = !canSubmit();
}

function canSubmit() {
  const items = preview?.items;
  const codAvailable = Array.isArray(preview?.phuong_thuc_thanh_toan_kha_dung)
      ? preview.phuong_thuc_thanh_toan_kha_dung.includes('COD')
      : preview?.giao_hang?.cho_phep_cod !== false;
  return !orderBusy
      && !awaitingTotalConfirmation
      && Array.isArray(items)
      && items.length > 0
      && !items.some(isOutOfStock)
      && codAvailable;
}

async function refreshPreview() {
  const requestId = ++previewRequestId;
  preview = null;
  submitButton.disabled = true;
  previewContent.textContent = '';
  const areaId = Number(savedAddress()?.khu_vuc_id);
  if (fulfillment === 'GIAO_HANG' && (!Number.isInteger(areaId) || areaId < 1)) {
    previewState.textContent = 'Chọn khu vực giao hàng để xem phí và tổng đơn hàng.';
    return;
  }
  previewState.textContent = 'Đang tính tổng đơn hàng…';
  try {
    const data = await api.post('/checkout/preview', previewPayload());
    if (requestId !== previewRequestId) return;
    preview = data;
    renderPreview(data);
  } catch (error) {
    if (requestId !== previewRequestId) return;
    previewState.textContent = error instanceof ApiError
      ? error.message
      : 'Không thể tính tổng đơn hàng. Vui lòng thử lại.';
    if (error instanceof ApiError && error.status === 401) {
      location.assign('dang-nhap.html?redirect=thanh-toan.html');
    }
  }
}

function mapValidationErrors(errors) {
  if (!errors || typeof errors !== 'object') return false;
  const controls = {
    ten_nguoi_nhan: nameInput,
    so_dien_thoai: phoneInput,
    dia_chi: addressInput,
    lich_hen: appointmentInput,
  };
  let found = false;
  Object.entries(errors).forEach(([key, message]) => {
    if (controls[key] && typeof message === 'string') {
      fieldError(controls[key], message);
      found = true;
    }
  });
  return found;
}

async function pendingIdempotencyKey(payload) {
  const storageKey = 'ms_pending_order_idempotency_key';
  const signatureBytes = new TextEncoder().encode(JSON.stringify(payload));
  const signatureHash = await globalThis.crypto.subtle.digest('SHA-256', signatureBytes);
  const signature = [...new Uint8Array(signatureHash)]
    .map((byte) => byte.toString(16).padStart(2, '0')).join('');
  const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
  let existing = null;
  try {
    existing = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
  } catch {
    existing = null;
  }
  if (!requireFreshIdempotencyKey
    && existing?.signature === signature
    && uuidPattern.test(existing.key || '')) {
    return existing.key;
  }
  if (!globalThis.crypto?.getRandomValues) throw new Error('Trình duyệt không hỗ trợ tạo mã đặt hàng an toàn.');
  const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
  const key = `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
  sessionStorage.setItem(storageKey, JSON.stringify({ key, signature }));
  requireFreshIdempotencyKey = false;
  return key;
}

async function placeOrder() {
  if (orderBusy) return;
  const payload = orderPayload();
  if (!validateOrder(payload)) return;
  if (!preview) {
    showCheckoutError('Chưa có báo giá mới nhất. Vui lòng chờ tính tổng đơn hàng.');
    return;
  }

  orderBusy = true;
  setBusy(submitButton, true);
  try {
    const idempotencyKey = await pendingIdempotencyKey(payload);
    const result = await api.post('/orders', payload, {
      headers: { 'Idempotency-Key': idempotencyKey },
    });
    const orderCode = result?.order?.ma_don;
    if (typeof orderCode !== 'string' || !orderCode) {
      throw new Error('Máy chủ đã nhận yêu cầu nhưng phản hồi chưa có mã đơn hàng. Hãy thử lại để kiểm tra cùng mã yêu cầu.');
    }
    sessionStorage.removeItem('ms_pending_order_idempotency_key');
    document.dispatchEvent(new CustomEvent('ms:cart', { detail: { count: 0 } }));
    location.assign(`dat-hang-thanh-cong.html?ma_don=${encodeURIComponent(orderCode)}`);
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      location.assign('dang-nhap.html?redirect=thanh-toan.html');
      return;
    }
    if (error instanceof ApiError && error.status === 422) {
      const fieldErrorShown = mapValidationErrors(error.errors);
      showCheckoutError(fieldErrorShown
        ? error.message
        : error.code === 'PRODUCT_UNAVAILABLE'
          ? `${error.message} Vui lòng quay lại giỏ hàng để điều chỉnh số lượng.`
          : error.message,
      '<p><a href="gio-hang.html">Quay lại giỏ hàng</a></p>');
    } else if (error instanceof ApiError && error.status === 409) {
      const currentTotal = Number(error.data?.tong_thanh_toan_moi);
      if (Number.isFinite(currentTotal)) {
        preview = {
          ...preview,
          summary: { ...preview.summary, tong_thanh_toan: currentTotal },
        };
        renderPreview(preview);
        awaitingTotalConfirmation = true;
        submitButton.disabled = true;
        showCheckoutError(
          `${error.message} Tổng mới: ${formatVnd(currentTotal)}.`,
          '<button class="ms-btn ms-btn--green" id="checkout-confirm-total" type="button">Xác nhận tổng mới và đặt lại</button>',
        );
      } else {
        showCheckoutError(error.message);
      }
    } else if (error instanceof ApiError && error.status === 429) {
      showCheckoutError(`Bạn đã đặt quá nhiều đơn. Vui lòng thử lại sau ${error.retryAfterSeconds || 60} giây.`);
    } else {
      showCheckoutError(error instanceof Error ? error.message : 'Không thể đặt hàng. Vui lòng thử lại.');
    }
  } finally {
    orderBusy = false;
    setBusy(submitButton, false);
    submitButton.disabled = !canSubmit();
  }
}

function setFulfillment(value) {
  fulfillment = value;
  localStorage.setItem('ms_fulfillment', value === 'CLICK_COLLECT' ? 'pickup' : 'delivery');
  fulfillmentInputs.forEach((input) => { input.checked = input.value === value; });
  qs('#checkout-delivery-fields').hidden = value !== 'GIAO_HANG';
  qs('#checkout-pickup-fields').hidden = value !== 'CLICK_COLLECT';
  if (value === 'GIAO_HANG') updateAddress();
  refreshPreview();
}

form.addEventListener('submit', (event) => {
  event.preventDefault();
  clearCheckoutError();
  placeOrder();
});

form.addEventListener('input', (event) => {
  const input = event.target;
  if (input.matches('input, textarea') && input.closest('.field')) fieldError(input);
  if (!errorBox.hidden && !awaitingTotalConfirmation) clearCheckoutError();
});

form.addEventListener('change', (event) => {
  if (event.target.name === 'hinh_thuc_nhan') {
    clearCheckoutError();
    setFulfillment(event.target.value);
  } else if (event.target.name === 'kieu_gio_giao') {
    refreshPreview();
  } else if (event.target === appointmentInput) {
    fieldError(appointmentInput);
  }
});

qs('#checkout-change-area').addEventListener('click', () => {
  document.getElementById('delivery-open')?.click();
});

root.addEventListener('click', (event) => {
  if (!event.target.closest('#checkout-confirm-total')) return;
  awaitingTotalConfirmation = false;
  requireFreshIdempotencyKey = true;
  clearCheckoutError();
  placeOrder();
});

document.addEventListener('ms:delivery', () => {
  updateAddress();
  refreshPreview();
});

await Promise.all([
  mountHeader(qs('#site-header')),
  mountFooter(qs('#site-footer')),
  mountBottomNav(qs('#bottom-nav'), 'cart'),
]);

try {
  const store = await getStoreInfo();
  const fallbackHours = /^(\d{2}:\d{2}).*?(\d{2}:\d{2})$/.exec(CONFIG.STORE_INFO.hours || '');
  const isValidStoreTime = (value) => /^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/.test(value || '');
  let openTime = store.openTime;
  let closeTime = store.closeTime;
  if (!isValidStoreTime(openTime) || !isValidStoreTime(closeTime)
    || openTime.slice(0, 5) >= closeTime.slice(0, 5)) {
    openTime = fallbackHours?.[1] || '07:00';
    closeTime = fallbackHours?.[2] || '21:30';
  }
  appointmentInput.setOpeningHours(openTime, closeTime);
  const auth = await api.get('/auth/me');
  customer = auth?.user;
  if (String(customer?.vai_tro || '').toLowerCase() !== 'customer') {
    showPageState('Thanh toán chỉ dành cho tài khoản khách hàng. Vui lòng đăng nhập bằng tài khoản khách.', true);
  } else {
    nameInput.value = customer.ho_ten || '';
    phoneInput.value = customer.so_dien_thoai || '';
    cart = await getCart();
    if (!cart.items.length) {
      showPageState('Giỏ hàng đang trống. Hãy thêm sản phẩm trước khi thanh toán.');
    } else {
      pageState.hidden = true;
      layout.hidden = false;
      root.setAttribute('aria-busy', 'false');
      setFulfillment(fulfillment);
    }
  }
} catch (error) {
  if (error instanceof ApiError && error.status === 401) {
    location.assign('dang-nhap.html?redirect=thanh-toan.html');
  } else {
    showPageState(error instanceof ApiError ? error.message : 'Không thể tải thông tin thanh toán.', true);
  }
}
