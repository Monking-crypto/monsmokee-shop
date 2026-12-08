import { api, serverNow } from './api.js';
import { CONFIG } from './config.js';
import { escapeHtml, qs } from './ui.js';
import { formatDateTime, formatVnd } from './format.js';
import { labelOf, ORDER_RECEIVE_LABELS } from './constants.js';
import {
  createOrderAttentionStore,
  formatWaiting,
  getNextBackoffDelay,
  getPendingCountViews,
  getWaitingLevel,
  mergeNewOrders,
} from './order-attention-logic.js';

const COUNT_KEY = 'ms_admin_pending_count_v1';
const SOUND_KEY = 'ms_admin_order_sound_v1';
const WAITING_CLOCK = new Intl.DateTimeFormat('en-GB', {
  timeZone: 'Asia/Ho_Chi_Minh',
  hour: '2-digit',
  minute: '2-digit',
  second: '2-digit',
  hourCycle: 'h23',
});

function readCachedCount() {
  try {
    const cached = sessionStorage.getItem(COUNT_KEY);
    const count = Number(cached);
    return cached !== null && cached !== '' && Number.isFinite(count) && count >= 0
      ? Math.floor(count)
      : null;
  } catch {
    return null;
  }
}

function getSessionStorage() {
  try {
    return window.sessionStorage;
  } catch {
    return null;
  }
}

function parseServerDateTime(value) {
  if (typeof value !== 'string') return null;
  const raw = value.trim().replace(' ', 'T');
  if (!raw) return null;
  const zoned = /(?:Z|[+-]\d{2}:\d{2})$/i.test(raw) ? raw : `${raw}+07:00`;
  const timestamp = Date.parse(zoned);
  return Number.isFinite(timestamp) ? timestamp : null;
}

function serverClock(date) {
  return date instanceof Date && Number.isFinite(date.getTime())
    ? WAITING_CLOCK.format(date)
    : '—';
}

function detailUrl(order) {
  return `chi-tiet-don-hang.html?id=${encodeURIComponent(order.id)}`;
}

function orderWait(order, nowMs) {
  const createdAt = parseServerDateTime(order.ngay_tao);
  return createdAt === null ? null : Math.max(0, nowMs - createdAt);
}

function notificationRow(order, nowMs) {
  const wait = orderWait(order, nowMs);
  const level = wait === null
    ? 'neutral'
    : getWaitingLevel(wait, CONFIG.ORDER_ATTENTION_WARNING_MS, CONFIG.ORDER_ATTENTION_CRITICAL_MS);
  const method = order.hinh_thuc_nhan;
  const icon = method === 'CLICK_COLLECT' ? 'bi-shop' : 'bi-truck';
  const methodLabel = labelOf(ORDER_RECEIVE_LABELS, method) || 'Đơn hàng';
  const customer = order.ten_khach_hang || order.ten_nguoi_nhan || 'Khách hàng';
  const waitingLabel = wait === null ? 'Chưa rõ thời gian' : `chờ ${formatWaiting(wait)}`;
  return `<a class="admin-order-notifications__item" href="${detailUrl(order)}">
    <span class="admin-order-notifications__method" aria-label="${escapeHtml(methodLabel)}" title="${escapeHtml(methodLabel)}"><i class="bi ${icon}" aria-hidden="true"></i></span>
    <span class="admin-order-notifications__item-main">
      <strong title="${escapeHtml(customer)}">${escapeHtml(customer)}</strong>
      <span class="admin-order-notifications__item-meta"><span title="${escapeHtml(order.ma_don)}">${escapeHtml(order.ma_don || '—')}</span><span>${formatVnd(order.tong_thanh_toan)}</span></span>
    </span>
    <span class="admin-order-notifications__waiting admin-order-notifications__waiting--${level}">${escapeHtml(waitingLabel)}</span>
  </a>`;
}

function playOrderSound() {
  const AudioContext = window.AudioContext || window.webkitAudioContext;
  if (!AudioContext) return;
  try {
    const context = new AudioContext();
    const oscillator = context.createOscillator();
    const gain = context.createGain();
    oscillator.type = 'sine';
    oscillator.frequency.value = 880;
    gain.gain.setValueAtTime(0.0001, context.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.12, context.currentTime + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, context.currentTime + 0.22);
    oscillator.connect(gain);
    gain.connect(context.destination);
    oscillator.start();
    oscillator.stop(context.currentTime + 0.23);
    oscillator.addEventListener('ended', () => context.close(), { once: true });
  } catch (error) {
    console.warn('Không thể phát âm báo đơn hàng mới.', error);
  }
}

export function startOrderAttention({ page } = {}) {
  const store = createOrderAttentionStore({
    loadPendingOrders: () => api.get('/admin/orders?trang_thai=CHO_XU_LY&page=1&per_page=5'),
    storage: getSessionStorage(),
    now: serverNow,
    onNewOrders: (orders) => window.dispatchEvent(new CustomEvent('order:new', { detail: { orders } })),
  });
  let timer = null;
  let failureCount = 0;
  let stopped = false;
  let request = null;
  const baseDelay = CONFIG.ORDER_ATTENTION_REFRESH_MS;
  const maxDelay = CONFIG.ORDER_ATTENTION_MAX_RETRY_MS;

  function schedule(delay) {
    clearTimeout(timer);
    timer = null;
    if (!stopped && document.visibilityState === 'visible') {
      timer = window.setTimeout(() => { void refresh(); }, delay);
    }
  }

  function refresh() {
    if (stopped) return Promise.resolve(null);
    if (request) return request;
    request = store.refreshPending()
      .then(() => {
        failureCount = 0;
      })
      .catch((error) => {
        if (error?.status === 401) {
          stopped = true;
          clearTimeout(timer);
          timer = null;
          return;
        }
        failureCount += 1;
      })
      .finally(() => {
        request = null;
        if (!stopped) {
          const delay = failureCount
            ? getNextBackoffDelay(failureCount, baseDelay, maxDelay)
            : baseDelay;
          schedule(delay);
        }
      });
    return request;
  }

  function onVisibilityChange() {
    if (document.visibilityState === 'hidden') {
      clearTimeout(timer);
      timer = null;
    } else {
      void refresh();
    }
  }
  function onFocus() {
    if (document.visibilityState === 'visible') void refresh();
  }
  function stop() {
    stopped = true;
    clearTimeout(timer);
    document.removeEventListener('visibilitychange', onVisibilityChange);
    window.removeEventListener('focus', onFocus);
    window.removeEventListener('pagehide', stop);
  }
  document.addEventListener('visibilitychange', onVisibilityChange);
  window.addEventListener('focus', onFocus);
  window.addEventListener('pagehide', stop, { once: true });
  window.MSOrderAttention = {
    ...store,
    page,
    refresh,
    stop,
  };
  void refresh();
  return window.MSOrderAttention;
}

export function bindOrderAttentionUI(attention) {
  const bell = qs('#admin-order-bell');
  const panel = qs('#admin-order-notifications');
  const list = qs('#admin-order-notifications-list');
  const title = qs('#admin-order-notifications-title');
  const updated = qs('#admin-order-notifications-updated');
  const refreshButton = qs('#admin-order-notifications-refresh');
  const closeButton = qs('#admin-order-notifications-close');
  const backdrop = qs('#admin-order-notifications-backdrop');
  const footer = qs('#admin-order-notifications-footer');
  const soundToggle = qs('#admin-order-sound');
  const toastRegion = qs('#admin-order-announcements');
  const errorIndicator = bell?.querySelector('[data-order-attention-error]');
  if (!bell || !panel || !list || !toastRegion) return () => {};

  let currentState = attention.getState();
  let lastCount = readCachedCount() ?? 0;
  let toastTimer = null;
  let interacted = false;
  let recentNewOrders = [];

  function renderCount(count) {
    const known = count !== null && count !== undefined && Number.isFinite(Number(count));
    const view = getPendingCountViews(known ? count : 0);
    if (known) window.MSAdminShell?.setPendingCount(view.count);
    bell.setAttribute('aria-label', known ? `Thông báo, ${view.ariaLabel}` : 'Thông báo đơn hàng');
    const badges = document.querySelectorAll('[data-order-attention-count]');
    badges.forEach((badge) => {
      badge.textContent = known ? view.badge : '';
      badge.hidden = !known || view.count === 0;
    });
    if (document.title) {
      const base = `${window.MSAdminShell?.title || 'Quản trị'} | MON SMOKEE`;
      document.title = `${view.documentTitle}${base}`;
    }
    if (known && view.count > lastCount && bell.dataset.initialized === 'true') {
      bell.classList.remove('has-new-count');
      requestAnimationFrame(() => bell.classList.add('has-new-count'));
    }
    if (known) lastCount = view.count;
    bell.dataset.initialized = 'true';
  }

  function renderPanel(state) {
    const count = state.pendingCount;
    title.textContent = count === null ? 'Đơn cần xử lý' : `Đơn cần xử lý (${count})`;
    updated.textContent = state.lastUpdated
      ? `Cập nhật lúc ${serverClock(state.lastUpdated)}`
      : 'Đang kết nối máy chủ';
    refreshButton.disabled = state.loading;
    refreshButton.setAttribute('aria-label', state.loading ? 'Đang cập nhật' : 'Làm mới danh sách đơn');

    if (state.loading && !state.pendingOrders.length) {
      list.innerHTML = Array.from({ length: 3 }, () => '<div class="admin-order-notifications__skeleton" aria-hidden="true"></div>').join('');
    } else if (state.error && !state.pendingOrders.length) {
      list.innerHTML = '<div class="admin-order-notifications__message">Không tải được, thử lại</div>';
    } else if (!state.pendingOrders.length) {
      list.innerHTML = '<div class="admin-order-notifications__empty"><i class="bi bi-check-circle" aria-hidden="true"></i><span>Không có đơn nào cần xử lý</span></div>';
    } else {
      const nowMs = serverNow().getTime();
      list.innerHTML = state.pendingOrders.map((order) => notificationRow(order, nowMs)).join('');
    }
    if (state.error && state.pendingOrders.length) {
      list.insertAdjacentHTML('afterbegin', '<div class="admin-order-notifications__stale">Không cập nhật được. <button type="button" data-notification-retry>Thử lại</button></div>');
      list.querySelector('[data-notification-retry]')?.addEventListener('click', () => { void attention.refresh(); });
    }
    const others = Math.max(0, (count ?? 0) - state.pendingOrders.length);
    footer.innerHTML = `${others ? `<span>và ${others} đơn khác</span>` : ''}<a href="don-hang.html?trang_thai=CHO_XU_LY">Xem tất cả đơn chờ xử lý</a>`;
  }

  function openPanel() {
    panel.hidden = false;
    backdrop.hidden = false;
    bell.setAttribute('aria-expanded', 'true');
    renderPanel(currentState);
    void attention.refresh();
    panel.querySelector('a,button,input')?.focus();
  }

  function closePanel(returnFocus = false) {
    if (panel.hidden) return;
    panel.hidden = true;
    backdrop.hidden = true;
    bell.setAttribute('aria-expanded', 'false');
    if (returnFocus) bell.focus();
  }

  bell.addEventListener('click', () => {
    if (panel.hidden) openPanel();
    else closePanel();
  });
  closeButton?.addEventListener('click', () => closePanel(true));
  backdrop?.addEventListener('click', () => closePanel(true));
  refreshButton?.addEventListener('click', () => { void attention.refresh(); });
  document.addEventListener('pointerdown', (event) => {
    interacted = true;
    if (!panel.hidden && !panel.contains(event.target) && !bell.contains(event.target)) closePanel();
  });
  document.addEventListener('keydown', (event) => {
    interacted = true;
    if (event.key === 'Escape' && !panel.hidden) {
      event.preventDefault();
      closePanel(true);
    }
  });
  try {
    soundToggle.checked = localStorage.getItem(SOUND_KEY) === '1';
  } catch {
    soundToggle.checked = false;
  }
  soundToggle.addEventListener('change', () => {
    try {
      localStorage.setItem(SOUND_KEY, soundToggle.checked ? '1' : '0');
    } catch (error) {
      console.warn('Không thể lưu tùy chọn âm báo đơn hàng.', error);
    }
  });

  const unsubscribe = attention.subscribe((state) => {
    currentState = state;
    renderCount(state.pendingCount);
    if (errorIndicator) errorIndicator.hidden = !state.error;
    bell.title = state.error
      ? 'Không cập nhật được số đơn chờ xử lý'
      : state.pendingCount === null ? 'Thông báo đơn hàng' : getPendingCountViews(state.pendingCount).title;
    bell.setAttribute('aria-label', state.error
      ? `Thông báo đơn hàng. ${state.pendingCount ?? 'Chưa rõ'} đơn chờ xử lý; không cập nhật được`
      : state.pendingCount === null ? 'Thông báo đơn hàng' : `Thông báo, ${state.pendingCount} đơn chờ xử lý`);
    if (!panel.hidden) renderPanel(state);
  });

  function showNewOrderToast(orders) {
    recentNewOrders = mergeNewOrders(recentNewOrders, orders);
    if (soundToggle.checked && interacted) playOrderSound();
    const newest = recentNewOrders.reduce((latest, order) => {
      const latestCreated = parseServerDateTime(latest?.ngay_tao) ?? Number.NEGATIVE_INFINITY;
      const currentCreated = parseServerDateTime(order?.ngay_tao) ?? Number.NEGATIVE_INFINITY;
      return currentCreated > latestCreated ? order : latest;
    }, recentNewOrders[0]);
    const message = recentNewOrders.length === 1
      ? `Có đơn mới: ${newest.ten_khach_hang || newest.ten_nguoi_nhan || 'Khách hàng'}, ${formatVnd(newest.tong_thanh_toan)}`
      : `Có ${recentNewOrders.length} đơn mới`;
    toastRegion.innerHTML = `<div class="admin-order-toast">
      <span>${escapeHtml(message)}</span>
      <a class="admin-button" href="${detailUrl(newest)}">${recentNewOrders.length === 1 ? 'Xem' : 'Xem đơn mới nhất'}</a>
      <button type="button" aria-label="Đóng thông báo"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>`;
    toastRegion.querySelector('button')?.addEventListener('click', () => {
      window.clearTimeout(toastTimer);
      toastRegion.replaceChildren();
      recentNewOrders = [];
    });
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
      toastRegion.replaceChildren();
      recentNewOrders = [];
    }, 8000);
  }
  window.addEventListener('order:new', (event) => {
    if (Array.isArray(event.detail?.orders) && event.detail.orders.length) {
      showNewOrderToast(event.detail.orders);
    }
  });
  window.addEventListener('pagehide', () => {
    unsubscribe();
    window.clearTimeout(toastTimer);
  }, { once: true });

  return unsubscribe;
}

export function loadOrderStatusCounts(attention) {
  return api.get('/admin/orders/summary').then((summary) => {
    const counts = summary?.so_don_theo_trang_thai;
    if (counts && typeof counts === 'object') attention.setStatusCounts(counts);
    else throw new Error('API chưa trả số đơn theo trạng thái.');
    return counts;
  });
}

export function orderWaitingState(order, now = serverNow()) {
  const wait = orderWait(order, now.getTime());
  return {
    milliseconds: wait,
    label: wait === null ? '' : formatWaiting(wait),
    level: wait === null
      ? 'neutral'
      : getWaitingLevel(wait, CONFIG.ORDER_ATTENTION_WARNING_MS, CONFIG.ORDER_ATTENTION_CRITICAL_MS),
  };
}

export function statusTabCount(status, state) {
  if (!status) {
    const counts = Object.values(state.statusCounts).filter(Number.isFinite);
    if (counts.length !== Object.keys(state.statusCounts).length) return null;
    return counts.reduce((total, count) => total + count, 0);
  }
  if (status === 'CHO_XU_LY') return state.pendingCount ?? state.statusCounts.CHO_XU_LY;
  return state.statusCounts[status] ?? null;
}
