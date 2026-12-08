// orders.js - danh sách đơn hàng và lọc theo trạng thái
import { api, serverNow } from '../core/api.js';
import { escapeHtml, qs } from '../core/ui.js';
import { formatDateTime, formatVnd } from '../core/format.js';
import { labelOf, ORDER_RECEIVE_LABELS, ORDER_STATUS_META } from '../core/constants.js';
import { loadOrderStatusCounts, orderWaitingState, statusTabCount } from '../core/order-attention.js';
import { getPendingCountViews } from '../core/order-attention-logic.js';

const root = qs('#admin-page-content');
const attention = window.MSOrderAttention;
const statuses = ['', 'CHO_XU_LY', 'DANG_GIAO', 'CHO_LAY_HANG', 'THANH_CONG', 'DA_HUY'];
const knownStatuses = new Set(statuses);
const urlParams = new URLSearchParams(location.search);
let status = knownStatuses.has(urlParams.get('trang_thai') || '') ? (urlParams.get('trang_thai') || '') : '';
let query = urlParams.get('q') || '';
let page = Math.max(1, Number(urlParams.get('page')) || 1);
let method = ['GIAO_HANG', 'CLICK_COLLECT'].includes(urlParams.get('hinh_thuc_nhan')) ? urlParams.get('hinh_thuc_nhan') : '';
let data = { orders: [], pagination: { total: 0, total_pages: 1 } };
let attentionState = attention?.getState() || { pendingCount: null, pendingOrders: [], statusCounts: {} };
let tableRendered = false;
let summaryError = false;
let newOrdersAvailable = false;
let ageTimer = null;
const pageSize = 20;

function updateUrl() {
  const params = new URLSearchParams();
  if (status) params.set('trang_thai', status);
  if (query) params.set('q', query);
  if (method) params.set('hinh_thuc_nhan', method);
  if (page > 1) params.set('page', String(page));
  history.replaceState(null, '', `${location.pathname}${params.size ? `?${params}` : ''}`);
}

function statusBadge(value) {
  const meta = ORDER_STATUS_META[value];
  const label = meta?.label || 'Không rõ';
  const className = meta?.className || 'unknown';
  const icon = meta?.icon || 'bi-question-circle';
  return `<span class="admin-status admin-status--${className}"><i class="bi ${icon}" aria-hidden="true"></i>${escapeHtml(label)}</span>`;
}

function isAppointmentOverdue(order) {
  if (order.trang_thai !== 'CHO_LAY_HANG' || order.hinh_thuc_nhan !== 'CLICK_COLLECT'
    || typeof order.gio_hen_lay !== 'string') return false;
  const raw = order.gio_hen_lay.trim().replace(' ', 'T');
  const zoned = /(?:Z|[+-]\d{2}:\d{2})$/i.test(raw) ? raw : `${raw}+07:00`;
  const appointment = Date.parse(zoned);
  return Number.isFinite(appointment) && appointment < serverNow().getTime();
}

function getOldestLoadedOrder() {
  return attentionState.pendingOrders.reduce((oldest, order) => {
    const waiting = orderWaitingState(order).milliseconds;
    return waiting !== null && (!oldest || waiting > oldest.waiting) ? { order, waiting } : oldest;
  }, null);
}

function renderAttentionBanner() {
  const banner = qs('#order-attention-banner', root);
  if (!banner) return;
  const count = attentionState.pendingCount;
  if (count === null || count === undefined) {
    banner.className = 'admin-order-attention';
    const message = attentionState.error
      ? 'Chưa tải được số đơn chờ xử lý.'
      : 'Đang tải số đơn chờ xử lý.';
    banner.innerHTML = `<i class="bi bi-arrow-repeat" aria-hidden="true"></i><span>${message}</span>${attentionState.error ? '<button class="admin-button" type="button" data-retry-pending>Tải lại</button>' : ''}`;
    banner.querySelector('[data-retry-pending]')?.addEventListener('click', () => { void attention?.refresh(); });
    return;
  }
  const oldest = getOldestLoadedOrder();
  const oldestWaiting = oldest ? orderWaitingState(oldest.order) : null;
  const level = oldestWaiting?.level || 'neutral';
  banner.className = `admin-order-attention admin-order-attention--${count ? level : 'empty'}`;
  if (!count) {
    banner.innerHTML = '<i class="bi bi-check-circle" aria-hidden="true"></i><span>Không có đơn nào cần xử lý.</span>';
    return;
  }
  const waitingText = oldest
    ? `Đơn chờ lâu nhất trong nhóm vừa tải đã chờ <strong>${escapeHtml(oldestWaiting.label)}</strong>.`
    : 'Đang cập nhật thời gian chờ của các đơn.';
  const retryMessage = attentionState.error
    ? '<small class="admin-order-attention__error">Không cập nhật được số liệu. <button type="button" data-retry-pending>Thử lại</button></small>'
    : '';
  banner.innerHTML = `<i class="bi bi-exclamation-circle" aria-hidden="true"></i>
    <span>Có <strong>${count}</strong> đơn đang chờ xử lý. ${waitingText}${retryMessage}</span>
    <button class="admin-button" type="button" data-open-pending> xử lý ngay </button>`;
  banner.querySelector('[data-open-pending]')?.addEventListener('click', () => selectStatus('CHO_XU_LY'));
  banner.querySelector('[data-retry-pending]')?.addEventListener('click', () => { void attention?.refresh(); });
}

function updateAttentionCounts() {
  root.querySelectorAll('[data-tab-count]').forEach((element) => {
    const tabStatus = element.dataset.tabCount;
    const count = statusTabCount(tabStatus, attentionState);
    element.textContent = count === null ? '' : `(${tabStatus === 'CHO_XU_LY' ? getPendingCountViews(count).pendingTab : count})`;
    element.classList.toggle('is-count-unavailable', count === null);
    element.setAttribute('aria-hidden', String(count === null));
  });
  renderAttentionBanner();
}

function updateWaitingTimes() {
  root.querySelectorAll('[data-order-waiting]').forEach((element) => {
    const waiting = orderWaitingState({ ngay_tao: element.dataset.orderWaiting });
    element.textContent = waiting.label ? `chờ ${waiting.label}` : '';
    element.className = `admin-order-waiting admin-order-waiting--${waiting.level}`;
  });
}

function statusName(key) {
  return ORDER_STATUS_META[key]?.label || '';
}

function render() {
  const orders = Array.isArray(data?.orders) ? data.orders : [];
  const total = Number(data.pagination?.total) || 0;
  const totalPages = Math.max(1, Number(data.pagination?.total_pages) || 1);
  const rows = orders.map((order) => {
    const pending = order.trang_thai === 'CHO_XU_LY';
    const waiting = pending
      ? `<small data-order-waiting="${escapeHtml(order.ngay_tao || '')}" class="admin-order-waiting">${escapeHtml(orderWaitingState(order).label ? `chờ ${orderWaitingState(order).label}` : '')}</small>`
      : '';
    const overdue = isAppointmentOverdue(order)
      ? '<small class="admin-order-overdue"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>Quá giờ hẹn</small>'
      : '';
    return `<tr class="${pending ? 'admin-order-row--pending' : ''}">
      <td><a href="chi-tiet-don-hang.html?id=${encodeURIComponent(order.id)}">${escapeHtml(order.ma_don)}</a></td>
      <td>${escapeHtml(order.ten_khach_hang || '')}<small class="admin-table-sub">${escapeHtml(order.sdt_khach_hang || '')}</small></td>
      <td>${escapeHtml(labelOf(ORDER_RECEIVE_LABELS, order.hinh_thuc_nhan))}${overdue}</td>
      <td>${formatVnd(order.tong_thanh_toan)}</td>
      <td>${statusBadge(order.trang_thai)}</td>
      <td>${escapeHtml(formatDateTime(order.ngay_tao) || '—')}${waiting}</td>
    </tr>`;
  }).join('');
  root.innerHTML = `<div class="admin-breadcrumb">Quản trị <span>/</span> Đơn hàng</div>
    <div id="order-attention-banner" class="admin-order-attention" role="status" aria-live="off"></div>
    ${summaryError ? '<p class="admin-order-count-error" role="status">Không tải được số lượng theo trạng thái. <button type="button" data-retry-counts>Thử lại</button></p>' : ''}
    <nav class="admin-tabs" aria-label="Lọc đơn theo trạng thái">${statuses.map((key) => {
      const label = key ? statusName(key) : 'Tất cả';
      const count = statusTabCount(key, attentionState);
      const pendingTab = key === 'CHO_XU_LY';
      return `<button type="button" class="${status === key ? 'is-active' : ''}${pendingTab && (attentionState.pendingCount || 0) > 0 ? ' admin-tabs__pending' : ''}" data-status="${key}" aria-pressed="${status === key}">
        ${label}<span class="admin-tab-count${pendingTab && (attentionState.pendingCount || 0) > 0 ? ' admin-tab-count--pending' : ''}" data-tab-count="${key}" ${count === null ? 'aria-hidden="true"' : ''}>${count === null ? '' : `(${pendingTab ? getPendingCountViews(count).pendingTab : count})`}</span>
      </button>`;
    }).join('')}</nav>
    <form id="order-search" class="admin-toolbar"><div class="admin-filters">
      <input id="order-query" type="search" value="${escapeHtml(query)}" placeholder="Tìm mã đơn hoặc khách hàng" aria-label="Tìm mã đơn hoặc khách hàng">
      <select id="order-method" aria-label="Hình thức nhận"><option value="">Mọi hình thức nhận</option><option value="GIAO_HANG">Giao hàng</option><option value="CLICK_COLLECT">Nhận tại cửa hàng</option></select>
    </div><button class="admin-button" type="submit">Tìm kiếm</button></form>
    ${newOrdersAvailable ? '<button class="admin-order-refresh-notice" type="button" data-refresh-new-orders><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>Có đơn mới, bấm để làm mới</button>' : ''}
    <div id="order-table-wrap">${rows ? `<div class="admin-table-scroll"><table class="admin-table">
      <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Hình thức nhận</th><th>Tổng tiền</th><th>Trạng thái</th><th>Ngày tạo</th></tr></thead><tbody>${rows}</tbody></table></div>`
      : '<div class="ms-state"><strong>Chưa có đơn hàng</strong>Đơn hàng sẽ hiển thị tại đây khi có dữ liệu phù hợp.</div>'}</div>
    <div class="admin-pagination"><span>${total} đơn hàng · Trang ${page}/${totalPages}</span>
      <div><button class="admin-button" type="button" data-page="${page - 1}" ${page <= 1 ? 'disabled' : ''}>Trước</button>
      <button class="admin-button" type="button" data-page="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>Sau</button></div></div>`;
  qs('#order-method').value = method;
  root.querySelector('#order-search').addEventListener('submit', (event) => {
    event.preventDefault();
    query = qs('#order-query').value.trim();
    method = qs('#order-method').value;
    page = 1;
    updateUrl();
    void load();
  });
  root.querySelectorAll('[data-status]').forEach((button) => button.addEventListener('click', () => {
    selectStatus(button.dataset.status);
  }));
  root.querySelectorAll('[data-page]').forEach((button) => button.addEventListener('click', () => {
    page = Number(button.dataset.page);
    updateUrl();
    void load();
  }));
  root.querySelector('[data-retry-counts]')?.addEventListener('click', refreshStatusCounts);
  root.querySelector('[data-refresh-new-orders]')?.addEventListener('click', () => {
    newOrdersAvailable = false;
    page = 1;
    updateUrl();
    void load();
  });
  tableRendered = true;
  updateAttentionCounts();
}

function selectStatus(nextStatus) {
  if (!knownStatuses.has(nextStatus)) return;
  status = nextStatus;
  page = 1;
  updateUrl();
  void load();
}

async function load() {
  tableRendered = false;
  root.innerHTML = '<div class="admin-table-skeleton"></div>';
  const params = new URLSearchParams({ page: String(page), per_page: String(pageSize) });
  if (status) params.set('trang_thai', status);
  if (query) params.set('q', query);
  if (method) params.set('hinh_thuc_nhan', method);
  try {
    const response = await api.get(`/admin/orders?${params}`);
    const total = response?.pagination?.total;
    const totalPages = response?.pagination?.total_pages;
    if (!Array.isArray(response?.orders) || !Number.isSafeInteger(total) || total < 0
      || !Number.isSafeInteger(totalPages) || totalPages < 0) {
      throw new TypeError('Máy chủ chưa trả danh sách và phân trang đơn hợp lệ.');
    }
    data = {
      orders: response.orders,
      pagination: { ...response.pagination, total, total_pages: totalPages },
    };
    if (status) attention?.setStatusCount(status, data.pagination.total);
    render();
  } catch (error) {
    root.innerHTML = `<div class="ms-state"><strong>Không tải được đơn hàng</strong>${escapeHtml(error.message)}<div class="mt-3"><button id="order-retry" class="admin-button" type="button">Thử lại</button></div></div>`;
    qs('#order-retry').addEventListener('click', () => { void load(); });
  }
}

async function refreshStatusCounts() {
  summaryError = false;
  try {
    await loadOrderStatusCounts(attention);
  } catch {
    summaryError = true;
  }
  if (tableRendered) render();
}

function onNewOrders() {
  const canRefreshInPlace = page === 1 && !query && !method && (!status || status === 'CHO_XU_LY');
  if (canRefreshInPlace) {
    newOrdersAvailable = false;
    void load();
  } else {
    newOrdersAvailable = true;
    if (tableRendered) render();
  }
}

const unsubscribe = attention?.subscribe((state) => {
  attentionState = state;
  if (tableRendered) updateAttentionCounts();
});
window.addEventListener('order:new', onNewOrders);
window.addEventListener('pagehide', () => {
  window.clearInterval(ageTimer);
  unsubscribe?.();
  window.removeEventListener('order:new', onNewOrders);
}, { once: true });

await Promise.all([load(), refreshStatusCounts()]);
ageTimer = window.setInterval(updateWaitingTimes, 60000);
