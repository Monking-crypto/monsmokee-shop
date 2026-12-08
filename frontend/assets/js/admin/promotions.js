import { api, ApiError, serverNow } from '../core/api.js';
import { escapeHtml, qs, toast } from '../core/ui.js';
import { formatVnd, fromApiDate, normalizeKeyword, toApiDate } from '../core/format.js';
import { mountDateField } from '../components/date-field.js';
import { confirmDialog } from '../components/confirm-dialog.js';
import { getAdminStock } from '../core/admin-stock.js';

const root = qs('#admin-page-content');
let products = [];
let promotion = null;
let selectedIds = [];
let saving = false;

function localDate(offsetDays = 0) {
  const [year, month, day] = toApiDate(serverNow()).split('-').map(Number);
  const date = new Date(Date.UTC(year, month - 1, day + offsetDays));
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
}

function nextFriday() {
  const today = localDate();
  const [year, month, day] = today.split('-').map(Number);
  const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay();
  return localDate((5 - weekday + 7) % 7);
}

function productName(product) {
  return product.ten_san_pham || product.ten || '';
}

function productPrice(product) {
  return Number(product.gia_ban ?? product.gia) || 0;
}

function promotionInputDate(value, fallback) {
  return fromApiDate(value) || fromApiDate(fallback);
}

function payloadFromForm(startDate, endDate) {
  const data = new FormData(qs('#promotion-form'));
  return {
    ma_khuyen_mai: String(data.get('ma_khuyen_mai') || '').trim(),
    ten_chuong_trinh: String(data.get('ten_chuong_trinh') || '').trim(),
    loai: 'THU_SAU',
    phan_tram_giam: 10,
    so_san_pham: 10,
    so_tien_giam_toi_da: null,
    ngay_bat_dau: startDate,
    ngay_ket_thuc: endDate,
    trang_thai: qs('#promotion-enabled').checked ? 1 : 0,
    san_pham_ids: selectedIds,
  };
}

function render() {
  const date = nextFriday();
  const current = promotion || {
    ma_khuyen_mai: `THU-SAU-${date.replace(/-/g, '')}`,
    ten_chuong_trinh: 'Siêu sale Thứ 6',
    loai: 'THU_SAU',
    phan_tram_giam: 10,
    so_san_pham: 10,
    ngay_bat_dau: date,
    ngay_ket_thuc: date,
    trang_thai: 0,
  };
  const startDisplay = promotionInputDate(current.ngay_bat_dau, date);
  const endDisplay = promotionInputDate(current.ngay_ket_thuc, date);
  const selected = new Set(selectedIds);
  root.innerHTML = `<div class="admin-breadcrumb">Quản trị <span>/</span> Khuyến mãi</div>
    <section class="admin-promo-card"><div class="admin-promo-head"><div><p class="admin-eyebrow">CHƯƠNG TRÌNH THỨ SÁU</p>
      <h2>Siêu sale Thứ 6 — giảm 10%</h2><p>Chọn tối đa 10 sản phẩm; chương trình chạy theo lịch giờ Việt Nam.</p>
      <a href="../sieu-sale-thu-6.html" target="_blank" rel="noopener">Xem trang khách</a>
      <span class="admin-status">${promotion ? `Đã chọn ${Number(promotion.so_san_pham_da_chon) || 0}/${Number(promotion.so_san_pham) || 10}` : 'Chưa tạo chương trình'}</span></div>
      <label class="admin-switch"><input id="promotion-enabled" type="checkbox" ${Number(current.trang_thai) === 1 ? 'checked' : ''}><span>Chương trình đang bật</span></label></div>
      <form id="promotion-form" class="admin-form-grid" novalidate>
        <label class="admin-field">Mã khuyến mãi<input name="ma_khuyen_mai" maxlength="30" value="${escapeHtml(current.ma_khuyen_mai || '')}" required></label>
        <label class="admin-field">Tên chương trình<input name="ten_chuong_trinh" maxlength="150" value="${escapeHtml(current.ten_chuong_trinh || '')}" required></label>
        <label class="admin-field">Ngày bắt đầu<div id="promotion-date-ngay_bat_dau"></div><small data-error="ngay_bat_dau"></small></label>
        <label class="admin-field">Ngày kết thúc<div id="promotion-date-ngay_ket_thuc"></div><small data-error="ngay_ket_thuc"></small></label>
        <div class="admin-promo-actions admin-field--wide"><button id="promotion-random" class="admin-button" type="button">Chọn ngẫu nhiên 10</button>
          <button id="promotion-save" class="ms-btn ms-btn--green" type="submit">Lưu chương trình</button>
          <span id="promotion-selected-count">${selected.size}/10 sản phẩm ghim</span>
          <input id="promotion-search" type="search" placeholder="Tìm sản phẩm" aria-label="Tìm sản phẩm khuyến mãi"></div>
      </form>
      <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Chọn</th><th>Sản phẩm</th><th>Danh mục</th><th>Giá bán</th><th>Tồn kho</th></tr></thead>
      <tbody>${products.map((product) => {
        const stock = getAdminStock(product);
        const expiryNote = stock.expired > 0 ? `<small class="admin-product-expired-note">${stock.expired} đã hết hạn</small>` : '';
        return `<tr data-promotion-row><td><input type="checkbox" data-promotion-product="${Number(product.id)}" ${selected.has(Number(product.id)) ? 'checked' : ''} aria-label="Chọn ${escapeHtml(productName(product))}"></td>
          <td>${escapeHtml(productName(product))}</td><td>${escapeHtml(product.ten_danh_muc || '')}</td><td>${formatVnd(productPrice(product))}</td><td>${stock.available ?? '—'}${expiryNote}</td></tr>`;
      }).join('')}</tbody></table></div>
    </section>`;
  root.querySelectorAll('[data-promotion-product]').forEach((box) => box.addEventListener('change', updateSelection));
  bindPromotionDateInputs(current.ngay_bat_dau || startDisplay, current.ngay_ket_thuc || endDisplay);
  qs('#promotion-random').addEventListener('click', chooseRandom);
  qs('#promotion-save').form.addEventListener('submit', save);
  qs('#promotion-search').addEventListener('input', (event) => {
    const query = normalizeKeyword(event.target.value);
    root.querySelectorAll('[data-promotion-row]').forEach((row) => {
      row.hidden = !normalizeKeyword(row.textContent).includes(query);
    });
  });
}

function bindPromotionDateInputs(startValue, endValue) {
  const form = qs('#promotion-form');
  const start = mountDateField(qs('#promotion-date-ngay_bat_dau'), {
    name: 'ngay_bat_dau', label: 'Ngày bắt đầu', required: true, value: startValue,
  });
  const end = mountDateField(qs('#promotion-date-ngay_ket_thuc'), {
    name: 'ngay_ket_thuc', label: 'Ngày kết thúc', required: true, value: endValue,
  });
  const clearError = (name) => {
    form.querySelector(`[data-error="${name}"]`).textContent = '';
    const field = form.querySelector(`#promotion-date-${name}`);
    field.dateInput.setAttribute('aria-invalid', 'false');
    field.removeAttribute('aria-invalid');
  };
  const updateBounds = () => {
    if (start.value) end.setBounds({ min: start.value });
    else end.setBounds({ min: '' });
    if (end.value) start.setBounds({ max: end.value });
    else start.setBounds({ max: '' });
  };
  start.addEventListener('change', () => { clearError('ngay_bat_dau'); updateBounds(); });
  end.addEventListener('change', () => { clearError('ngay_ket_thuc'); updateBounds(); });
  updateBounds();
}

function showDateError(name, message) {
  const form = qs('#promotion-form');
  const input = form.querySelector(`#promotion-date-${name}`);
  form.querySelector(`[data-error="${name}"]`).textContent = message;
  input.setAttribute('aria-invalid', 'true');
  input.dateInput.setAttribute('aria-invalid', 'true');
  input.focus();
}

function updateSelection(event) {
  const checked = [...root.querySelectorAll('[data-promotion-product]:checked')];
  if (checked.length > 10) {
    event.target.checked = false;
    toast('Chỉ được ghim tối đa 10 sản phẩm', 'error');
  }
  selectedIds = [...root.querySelectorAll('[data-promotion-product]:checked')]
    .map((input) => Number(input.dataset.promotionProduct));
  qs('#promotion-selected-count').textContent = `${selectedIds.length}/10 sản phẩm ghim`;
}

async function load() {
  const [productData, promotionData] = await Promise.all([
    api.get('/admin/products?page=1&per_page=50'),
    api.get('/admin/promotions?loai=THU_SAU&per_page=50'),
  ]);
  if (!Array.isArray(productData.products) || !Array.isArray(promotionData.promotions)) {
    throw new Error('Dữ liệu sản phẩm hoặc khuyến mãi không hợp lệ.');
  }
  products = productData.products;
  promotion = promotionData.promotions[0] || null;
  selectedIds = [];
  if (promotion) {
    const details = await api.get(`/admin/promotions/${Number(promotion.id)}`);
    if (!Array.isArray(details.products)) throw new Error('Danh sách sản phẩm khuyến mãi không hợp lệ.');
    selectedIds = details.products.map((product) => Number(product.id));
  }
  render();
}

async function chooseRandom() {
  if (!promotion) {
    const candidates = products.filter((product) => getAdminStock(product).available > 0
      && Number(product.trang_thai) === 1);
    selectedIds = candidates.sort(() => Math.random() - 0.5).slice(0, 10)
      .map((product) => Number(product.id));
    render();
    return;
  }
  const button = qs('#promotion-random');
  button.disabled = true;
  try {
    await api.post(`/admin/promotions/${Number(promotion.id)}/random-products`);
    toast('Đã chọn lại sản phẩm ngẫu nhiên');
    await load();
  } catch (error) {
    toast(error.message || 'Không thể chọn sản phẩm ngẫu nhiên.', 'error');
  } finally {
    const currentButton = qs('#promotion-random');
    if (currentButton) currentButton.disabled = false;
  }
}

async function save(event) {
  event.preventDefault();
  if (saving) return;
  const form = qs('#promotion-form');
  form.querySelectorAll('[data-error]').forEach((node) => { node.textContent = ''; });
  ['ngay_bat_dau', 'ngay_ket_thuc'].forEach((name) => {
    const field = form.querySelector(`#promotion-date-${name}`);
    field.removeAttribute('aria-invalid');
    field.dateInput.setAttribute('aria-invalid', 'false');
  });
  const startDate = String(form.elements.ngay_bat_dau.value || '');
  const endDate = String(form.elements.ngay_ket_thuc.value || '');
  if (!startDate) {
    showDateError('ngay_bat_dau', 'Vui lòng nhập ngày bắt đầu hợp lệ theo dd/mm/yyyy.');
    return;
  }
  if (!endDate) {
    showDateError('ngay_ket_thuc', 'Vui lòng nhập ngày kết thúc hợp lệ theo dd/mm/yyyy.');
    return;
  }
  if (endDate < startDate) {
    showDateError('ngay_ket_thuc', 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.');
    return;
  }
  const button = qs('#promotion-save');
  const payload = payloadFromForm(startDate, endDate);
  const enabling = payload.trang_thai === 1 && Number(promotion?.trang_thai) !== 1;
  if (enabling) {
    const { confirmed } = await confirmDialog({
      title: 'Bật Siêu sale Thứ 6?',
      message: 'Chương trình sẽ được hiển thị theo lịch đã chọn khi đủ sản phẩm hợp lệ.',
      confirmText: 'Bật chương trình',
    });
    if (!confirmed) {
      qs('#promotion-enabled').checked = false;
      return;
    }
  }
  saving = true;
  button.disabled = true;
  try {
    if (promotion) {
      await api.put(`/admin/promotions/${Number(promotion.id)}`, payload);
    } else {
      const created = await api.post('/admin/promotions', payload);
      if (!Number(created?.id)) throw new Error('Máy chủ chưa trả mã khuyến mãi hợp lệ.');
    }
    toast('Đã lưu chương trình khuyến mãi');
    await load();
  } catch (error) {
    if (error instanceof ApiError && error.errors) {
      ['ngay_bat_dau', 'ngay_ket_thuc'].forEach((field) => {
        if (typeof error.errors[field] === 'string') showDateError(field, error.errors[field]);
      });
      const messages = Object.values(error.errors).filter((value) => typeof value === 'string');
      if (messages.length) toast(messages.join(' '), 'error');
      else toast(error.message, 'error');
    } else {
      toast(error.message || 'Không thể lưu chương trình khuyến mãi.', 'error');
    }
  } finally {
    saving = false;
    const currentButton = qs('#promotion-save');
    if (currentButton) currentButton.disabled = false;
  }
}

load().catch((error) => {
  root.innerHTML = `<div class="ms-state"><strong>Không tải được chương trình</strong>${escapeHtml(error.message)}</div>`;
});
