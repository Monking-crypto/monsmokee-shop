// orders.js - danh sách đơn hàng và lọc theo trạng thái
import { api } from '../core/api.js';
import { escapeHtml, qs } from '../core/ui.js';
import { formatDate, formatVnd } from '../core/format.js';

const root = qs('#admin-page-content');
const statuses = [
  ['', 'Tất cả'], ['CHO_XU_LY', 'Chờ xử lý'], ['DANG_GIAO', 'Đang giao'],
  ['CHO_LAY_HANG', 'Chờ lấy hàng'], ['THANH_CONG', 'Thành công'], ['DA_HUY', 'Đã hủy'],
];
let status = '';
let query = '';
let page = 1;
let method = '';
let data = { orders: [], pagination: { total: 0, total_pages: 1 } };
const pageSize = 20;

function statusName(key) {
  return statuses.find(([value]) => value === String(key || '').toUpperCase())?.[1] || key;
}

function render() {
  const orders = Array.isArray(data?.orders) ? data.orders : [];
  const total = Number(data.pagination?.total) || 0;
  const totalPages = Math.max(1, Number(data.pagination?.total_pages) || 1);
  const rows = orders.map((order) => `<tr>
    <td><a href="chi-tiet-don-hang.html?id=${encodeURIComponent(order.id)}">${escapeHtml(order.ma_don)}</a></td>
    <td>${escapeHtml(order.ten_khach_hang || '')}<small class="admin-table-sub">${escapeHtml(order.sdt_khach_hang || '')}</small></td>
    <td>${order.hinh_thuc_nhan === 'CLICK_COLLECT' ? 'Nhận tại cửa hàng' : 'Giao hàng'}</td>
    <td>${formatVnd(order.tong_thanh_toan)}</td>
    <td><span class="admin-status admin-status--${escapeHtml(String(order.trang_thai || '').toLowerCase())}">${escapeHtml(statusName(order.trang_thai))}</span></td>
    <td>${formatDate(order.ngay_tao, true)}</td>
  </tr>`).join('');
  root.innerHTML = `<div class="admin-breadcrumb">Quản trị <span>/</span> Đơn hàng</div>
    <nav class="admin-tabs" aria-label="Lọc đơn theo trạng thái">${statuses.map(([key, label]) =>
      `<button type="button" class="${status === key ? 'is-active' : ''}" data-status="${key}" aria-pressed="${status === key}">${label}${key === status ? ` (${total})` : ''}</button>`).join('')}</nav>
    <form id="order-search" class="admin-toolbar"><div class="admin-filters">
      <input id="order-query" type="search" value="${escapeHtml(query)}" placeholder="Tìm mã đơn hoặc khách hàng" aria-label="Tìm mã đơn hoặc khách hàng">
      <select id="order-method" aria-label="Hình thức nhận"><option value="">Mọi hình thức nhận</option><option value="GIAO_HANG">Giao hàng</option><option value="CLICK_COLLECT">Nhận tại cửa hàng</option></select>
    </div><button class="admin-button" type="submit">Tìm kiếm</button></form>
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
    load();
  });
  root.querySelectorAll('[data-status]').forEach((button) => button.addEventListener('click', () => {
    status = button.dataset.status; page = 1; load();
  }));
  root.querySelectorAll('[data-page]').forEach((button) => button.addEventListener('click', () => {
    page = Number(button.dataset.page); load();
  }));
}

async function load() {
  root.innerHTML = '<div class="admin-table-skeleton"></div>';
  const params = new URLSearchParams({ page: String(page), per_page: String(pageSize) });
  if (status) params.set('trang_thai', status);
  if (query) params.set('q', query);
  if (method) params.set('hinh_thuc_nhan', method);
  try {
    const response = await api.get(`/admin/orders?${params}`);
    data = {
      orders: Array.isArray(response?.orders) ? response.orders : [],
      pagination: response?.pagination && typeof response.pagination === 'object'
        ? response.pagination
        : { total: 0, total_pages: 1 },
    };
    render();
  }
  catch (error) {
    root.innerHTML = `<div class="ms-state"><strong>Không tải được đơn hàng</strong>${escapeHtml(error.message)}<div class="mt-3"><button id="order-retry" class="admin-button" type="button">Thử lại</button></div></div>`;
    qs('#order-retry').addEventListener('click', load);
  }
}

await load();
