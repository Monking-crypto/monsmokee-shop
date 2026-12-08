export function formatWaiting(milliseconds) {
  const value = Number(milliseconds);
  const minutes = Number.isFinite(value) ? Math.max(0, Math.floor(value / 60000)) : 0;
  if (minutes < 1) return 'vừa xong';

  const hours = Math.floor(minutes / 60);
  const days = Math.floor(hours / 24);
  if (days) return `${days} ngày${hours % 24 ? ` ${hours % 24} giờ` : ''}`;
  if (hours) return `${hours} giờ${minutes % 60 ? ` ${minutes % 60} phút` : ''}`;
  return `${minutes} phút`;
}

export function getWaitingLevel(milliseconds, warningMs, criticalMs) {
  if (milliseconds >= criticalMs) return 'critical';
  if (milliseconds >= warningMs) return 'warning';
  return 'neutral';
}

export function getNextBackoffDelay(failureCount, baseDelay, maximumDelay) {
  const exponent = Math.max(0, Math.floor(Number(failureCount) || 0) - 1);
  return Math.min(maximumDelay, baseDelay * (2 ** exponent));
}

export function detectNewOrders(previousIds, orders, hasLoaded) {
  if (!hasLoaded) return [];
  const known = previousIds instanceof Set ? previousIds : new Set(previousIds || []);
  const detected = new Set();
  return (Array.isArray(orders) ? orders : []).filter((order) => {
    const id = String(order?.id ?? '');
    if (!id || known.has(id) || detected.has(id)) return false;
    detected.add(id);
    return true;
  });
}

export function mergeNewOrders(currentOrders, incomingOrders) {
  const merged = new Map();
  for (const order of [...(currentOrders || []), ...(incomingOrders || [])]) {
    const id = String(order?.id ?? '');
    if (id) merged.set(id, order);
  }
  return [...merged.values()];
}

export function getPendingCountViews(value) {
  const numeric = Number(value);
  const count = Number.isFinite(numeric) ? Math.max(0, Math.floor(numeric)) : 0;
  const label = count > 99 ? '99+' : String(count);
  return {
    count,
    badge: label,
    bell: label,
    pendingTab: label,
    ariaLabel: `${count} đơn chờ xử lý`,
    title: `${count} đơn chờ xử lý`,
    documentTitle: count ? `(${count}) ` : '',
  };
}

export async function runAfterOrderChange(change, refresh) {
  const result = await change();
  try {
    await refresh();
    return { result, refreshError: null };
  } catch (refreshError) {
    return { result, refreshError };
  }
}

export function createOrderAttentionStore({
  loadPendingOrders,
  onNewOrders = () => {},
  storage = null,
  now = () => new Date(),
} = {}) {
  const listeners = new Set();
  const state = {
    pendingCount: null,
    pendingOrders: [],
    statusCounts: {
      CHO_XU_LY: null,
      DANG_GIAO: null,
      CHO_LAY_HANG: null,
      THANH_CONG: null,
      DA_HUY: null,
    },
    lastUpdated: null,
    error: null,
    loading: true,
  };
  let hasLoaded = false;
  let previousIds = new Set();
  try {
    const cachedCountValue = storage?.getItem('ms_admin_pending_count_v1');
    const cachedCount = Number(cachedCountValue);
    if (cachedCountValue !== null && cachedCountValue !== undefined
      && cachedCountValue !== '' && Number.isFinite(cachedCount) && cachedCount >= 0) {
      state.pendingCount = Math.floor(cachedCount);
      state.statusCounts.CHO_XU_LY = state.pendingCount;
    }
    const savedIds = storage?.getItem('ms_admin_pending_ids_v1');
    const cached = JSON.parse(savedIds || '[]');
    if (Array.isArray(cached)) previousIds = new Set(cached.map(String));
    hasLoaded = savedIds !== null && savedIds !== undefined;
  } catch {
    hasLoaded = false;
  }

  function publish() {
    const snapshot = {
      ...state,
      pendingOrders: [...state.pendingOrders],
      statusCounts: { ...state.statusCounts },
    };
    listeners.forEach((listener) => listener(snapshot));
  }

  function subscribe(listener) {
    listeners.add(listener);
    listener({
      ...state,
      pendingOrders: [...state.pendingOrders],
      statusCounts: { ...state.statusCounts },
    });
    return () => listeners.delete(listener);
  }

  async function refreshPending() {
    if (typeof loadPendingOrders !== 'function') {
      throw new TypeError('loadPendingOrders must be a function');
    }
    state.loading = true;
    state.error = null;
    publish();
    try {
      const response = await loadPendingOrders();
      if (!Array.isArray(response?.orders)) {
        throw new TypeError('API chưa trả danh sách đơn chờ hợp lệ.');
      }
      const rawTotal = response?.pagination?.total;
      if (!Number.isSafeInteger(rawTotal) || rawTotal < 0) {
        throw new TypeError('API chưa trả tổng số đơn chờ hợp lệ.');
      }
      const orders = response.orders.slice(0, 5);
      const total = rawTotal;
      const newOrders = detectNewOrders(previousIds, orders, hasLoaded);
      previousIds = new Set(orders
        .filter((order) => order?.id !== null && order?.id !== undefined && String(order.id) !== '')
        .map((order) => String(order.id)));
      hasLoaded = true;
      state.pendingCount = total;
      state.pendingOrders = orders;
      state.statusCounts.CHO_XU_LY = total;
      state.lastUpdated = now();
      state.error = null;
      state.loading = false;
      try {
        storage?.setItem('ms_admin_pending_count_v1', String(total));
        storage?.setItem('ms_admin_pending_ids_v1', JSON.stringify([...previousIds]));
      } catch {
        // Session storage is optional; the in-memory state remains authoritative.
      }
      publish();
      if (newOrders.length) onNewOrders(newOrders);
      return state;
    } catch (error) {
      state.error = error;
      state.loading = false;
      publish();
      throw error;
    }
  }

  function setStatusCounts(rawCounts) {
    const counts = rawCounts && typeof rawCounts === 'object' ? rawCounts : {};
    for (const key of ['DANG_GIAO', 'CHO_LAY_HANG', 'THANH_CONG', 'DA_HUY']) {
      const rawValue = counts[key];
      const value = rawValue === null || rawValue === undefined || rawValue === ''
        ? Number.NaN
        : Number(rawValue);
      state.statusCounts[key] = Number.isFinite(value) && value >= 0 ? Math.floor(value) : null;
    }
    const rawPending = counts.CHO_XU_LY;
    const pending = rawPending === null || rawPending === undefined || rawPending === ''
      ? Number.NaN
      : Number(rawPending);
    state.statusCounts.CHO_XU_LY = state.pendingCount !== null
      ? state.pendingCount
      : Number.isFinite(pending) && pending >= 0 ? Math.floor(pending) : null;
    publish();
  }

  function setStatusCount(status, count) {
    if (!Object.prototype.hasOwnProperty.call(state.statusCounts, status)) return;
    if (count === null || count === undefined || count === '') return;
    const value = Number(count);
    if (Number.isFinite(value) && value >= 0) state.statusCounts[status] = Math.floor(value);
    if (status === 'CHO_XU_LY' && state.pendingCount !== null) {
      state.statusCounts.CHO_XU_LY = state.pendingCount;
    }
    publish();
  }

  return {
    getState: () => ({
      ...state,
      pendingOrders: [...state.pendingOrders],
      statusCounts: { ...state.statusCounts },
    }),
    subscribe,
    refreshPending,
    setStatusCounts,
    setStatusCount,
  };
}
