import test from 'node:test';
import assert from 'node:assert/strict';
import {
  createOrderAttentionStore,
  detectNewOrders,
  formatWaiting,
  getNextBackoffDelay,
  getPendingCountViews,
  getWaitingLevel,
  mergeNewOrders,
  runAfterOrderChange,
} from '../assets/js/core/order-attention-logic.js';

test('formats waiting time safely and assigns the configured urgency thresholds', () => {
  assert.equal(formatWaiting(0), 'vừa xong');
  assert.equal(formatWaiting(25 * 60 * 1000), '25 phút');
  assert.equal(formatWaiting(26 * 60 * 60 * 1000), '1 ngày 2 giờ');
  assert.equal(formatWaiting(Number.NaN), 'vừa xong');
  assert.equal(getWaitingLevel(14 * 60 * 1000, 15 * 60 * 1000, 60 * 60 * 1000), 'neutral');
  assert.equal(getWaitingLevel(15 * 60 * 1000, 15 * 60 * 1000, 60 * 60 * 1000), 'warning');
  assert.equal(getWaitingLevel(60 * 60 * 1000, 15 * 60 * 1000, 60 * 60 * 1000), 'critical');
});

test('backs off failed requests exponentially up to five minutes', () => {
  assert.deepEqual(
    [1, 2, 3, 4, 5, 6].map((failure) => getNextBackoffDelay(failure, 30_000, 300_000)),
    [30_000, 60_000, 120_000, 240_000, 300_000, 300_000],
  );
});

test('detects only unseen order IDs after the initial snapshot and merges duplicate notifications', () => {
  const existing = [{ id: 8 }, { id: 9 }];
  assert.deepEqual(detectNewOrders([], existing, false), []);
  assert.deepEqual(detectNewOrders(new Set(['8', '9']), existing, true), []);
  assert.deepEqual(
    detectNewOrders(new Set(['8']), [{ id: 9 }, { id: 10 }, { id: 10 }], true).map(({ id }) => id),
    [9, 10],
  );
  assert.deepEqual(mergeNewOrders([{ id: 10, label: 'old' }], [{ id: 10, label: 'new' }, { id: 11 }]), [
    { id: 10, label: 'new' },
    { id: 11 },
  ]);
});

test('keeps badge, bell, tab, and title counts consistent including large values', () => {
  assert.deepEqual(getPendingCountViews(4), {
    count: 4,
    badge: '4',
    bell: '4',
    pendingTab: '4',
    ariaLabel: '4 đơn chờ xử lý',
    title: '4 đơn chờ xử lý',
    documentTitle: '(4) ',
  });
  assert.equal(getPendingCountViews(120).badge, '99+');
  assert.equal(getPendingCountViews(120).bell, '99+');
  assert.equal(getPendingCountViews(120).pendingTab, '99+');
  assert.equal(getPendingCountViews(0).documentTitle, '');
  assert.equal(getPendingCountViews(Number.POSITIVE_INFINITY).count, 0);
});

test('shares pending count, persists empty snapshots, and alerts only for new IDs', async () => {
  const values = new Map([
    ['ms_admin_pending_count_v1', '3'],
    ['ms_admin_pending_ids_v1', '[]'],
  ]);
  const storage = {
    getItem: (key) => values.has(key) ? values.get(key) : null,
    setItem: (key, value) => values.set(key, value),
  };
  const arrivals = [];
  let orders = [{ id: 21 }, { id: 22 }];
  const store = createOrderAttentionStore({
    storage,
    loadPendingOrders: async () => ({ orders, pagination: { total: 7 } }),
    onNewOrders: (newOrders) => arrivals.push(...newOrders.map(({ id }) => id)),
    now: () => new Date('2026-01-01T00:00:00Z'),
  });

  assert.equal(store.getState().pendingCount, 3);
  assert.equal(store.getState().statusCounts.CHO_XU_LY, 3);
  await store.refreshPending();
  assert.deepEqual(arrivals, [21, 22]);
  assert.equal(store.getState().pendingCount, 7);
  assert.equal(store.getState().pendingOrders.length, 2);
  assert.equal(values.get('ms_admin_pending_count_v1'), '7');

  orders = [{ id: 21 }, { id: 22 }, { id: 23 }];
  await store.refreshPending();
  assert.deepEqual(arrivals, [21, 22, 23]);
});

test('does not present an uncached count as zero or announce orders on first load', async () => {
  const arrivals = [];
  let orders = [{ id: 31 }];
  const store = createOrderAttentionStore({
    loadPendingOrders: async () => ({ orders, pagination: { total: orders.length } }),
    onNewOrders: (newOrders) => arrivals.push(...newOrders),
  });

  assert.equal(store.getState().pendingCount, null);
  await store.refreshPending();
  assert.deepEqual(arrivals, []);
  orders = [{ id: 31 }, { id: 32 }];
  await store.refreshPending();
  assert.deepEqual(arrivals.map(({ id }) => id), [32]);
});

test('rejects malformed pending-order responses instead of showing a false zero', async () => {
  const store = createOrderAttentionStore({
    loadPendingOrders: async () => ({ orders: [], pagination: { total: null } }),
  });
  await assert.rejects(store.refreshPending(), /tổng số đơn chờ hợp lệ/);
  assert.equal(store.getState().pendingCount, null);
  assert.ok(store.getState().error instanceof TypeError);
});

test('runs the mutation first and returns refresh failures separately', async () => {
  const calls = [];
  const refreshError = new Error('refresh unavailable');
  const result = await runAfterOrderChange(
    async () => {
      calls.push('change');
      return 'updated';
    },
    async () => {
      calls.push('refresh');
      throw refreshError;
    },
  );

  assert.deepEqual(calls, ['change', 'refresh']);
  assert.equal(result.result, 'updated');
  assert.equal(result.refreshError, refreshError);
});
