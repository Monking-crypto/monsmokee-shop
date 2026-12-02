// orders.js - lịch sử đơn hàng thành viên
import { api, ApiError } from '../core/api.js';
import { escapeHtml, qs } from '../core/ui.js';
import { formatDate, formatVnd } from '../core/format.js';
import { mountHeader } from '../components/header.js';
import { mountFooter } from '../components/footer.js';
import { mountBottomNav } from '../components/bottom-nav.js';

const root = qs('#orders-app');
const statuses = [
  ['', 'Tất cả đơn hàng'],
  ['CHO_XU_LY', 'Chờ xác nhận'],
  ['DANG_GIAO', 'Đang giao'],
  ['CHO_LAY_HANG', 'Chờ lấy hàng'],
  ['THANH_CONG', 'Hoàn tất'],
  ['DA_HUY', 'Đã hủy'],
];
let status = '';
let page = 1;
let pagination = { total: 0, total_pages: 1 };
let orders = [];

function renderGuest() {
  root.setAttribute('aria-busy', 'false');
  root.innerHTML = `<section class="orders-panel">
    <span class="orders-panel__icon"><i class="bi bi-person-lock" aria-hidden="true"></i></span>
    <h2>Đăng nhập để xem đơn hàng</h2>
    <p>Đăng nhập tài khoản để theo dõi các đơn hàng của bạn.</p>
    <div class="orders-panel__actions">
      <a class="ms-btn ms-btn--green" href="dang-nhap.html?redirect=don-hang.html">Đăng nhập</a>
      <a class="ms-btn ms-btn--ghost" href="san-pham.html">Tiếp tục mua sắm</a>
    </div>
  </section>`;
}

function renderError(message) {
  root.setAttribute('aria-busy', 'false');
  root.innerHTML = `<section class="orders-panel orders-panel--error">
    <span class="orders-panel__icon"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></span>
    <h2>Chưa tải được đơn hàng</h2><p>${escapeHtml(message)}</p>
    <button class="ms-btn ms-btn--green" id="orders-retry" type="button">Thử lại</button>
  </section>`;
  qs('#orders-retry').addEventListener('click', loadOrders);
}

function render() {
  root.setAttribute('aria-busy', 'false');
  const rows = orders.map((order) => `<article class="customer-order-card">
    <div class="customer-order-card__head"><div><span>Mã đơn</span><strong>${escapeHtml(order.ma_don)}</strong></div>
      <span class="customer-order-status">${escapeHtml(statuses.find(([key]) => key === order.trang_thai)?.[1] || order.trang_thai)}</span></div>
    <div class="customer-order-card__meta"><span>${formatDate(order.ngay_tao, true)}</span>
      <span>${order.hinh_thuc_nhan === 'CLICK_COLLECT' ? 'Nhận tại cửa hàng' : 'Giao hàng'}</span></div>
    <div class="customer-order-card__total"><span>Tổng thanh toán</span><strong>${formatVnd(order.tong_thanh_toan)}</strong></div>
    <a class="ms-btn ms-btn--ghost" href="chi-tiet-don-hang.html?id=${encodeURIComponent(order.id)}">Xem chi tiết</a>
  </article>`).join('');
  root.innerHTML = `<div class="customer-orders-toolbar"><label for="orders-status">Lọc đơn hàng</label>
    <select id="orders-status">${statuses.map(([key, label]) => `<option value="${key}" ${status === key ? 'selected' : ''}>${label}</option>`).join('')}</select>
    <span>${Number(pagination.total) || 0} đơn hàng</span></div>
    ${rows ? `<div class="customer-orders-list">${rows}</div>` : '<section class="orders-panel"><span class="orders-panel__icon"><i class="bi bi-receipt" aria-hidden="true"></i></span><h2>Chưa có đơn hàng</h2><p>Các đơn hàng của bạn sẽ hiển thị tại đây sau khi đặt hàng.</p><a class="ms-btn ms-btn--green" href="san-pham.html">Khám phá sản phẩm</a></section>'}
    <div class="customer-orders-pagination"><button id="orders-prev" class="ms-btn ms-btn--ghost" type="button" ${page <= 1 ? 'disabled' : ''}>Trước</button>
      <span>Trang ${page}/${Math.max(1, Number(pagination.total_pages) || 1)}</span>
      <button id="orders-next" class="ms-btn ms-btn--ghost" type="button" ${page >= Number(pagination.total_pages) ? 'disabled' : ''}>Sau</button></div>`;
  qs('#orders-status').addEventListener('change', (event) => {
    status = event.currentTarget.value;
    page = 1;
    loadOrders();
  });
  qs('#orders-prev').addEventListener('click', () => { page -= 1; loadOrders(); });
  qs('#orders-next').addEventListener('click', () => { page += 1; loadOrders(); });
}

async function loadOrders() {
  root.setAttribute('aria-busy', 'true');
  root.innerHTML = '<div class="orders-skeleton" aria-hidden="true"><div></div></div>';
  try {
    const user = await api.get('/auth/me');
    if (!user?.user) {
      renderGuest();
      return;
    }
    const params = new URLSearchParams({ page: String(page), per_page: '10' });
    if (status) params.set('trang_thai', status);
    const data = await api.get(`/orders?${params}`);
    orders = Array.isArray(data?.orders) ? data.orders : [];
    pagination = data.pagination || { total: orders.length, total_pages: 1 };
    render();
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      renderGuest();
      return;
    }
    renderError(error instanceof ApiError ? error.message : 'Không thể kết nối máy chủ. Vui lòng thử lại.');
  }
}

await mountHeader(qs('#site-header'));
mountFooter(qs('#site-footer'));
mountBottomNav(qs('#bottom-nav'));
await loadOrders();
