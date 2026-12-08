import { api } from '../core/api.js';
import { escapeHtml, qs, toast } from '../core/ui.js';
import { formatDateTime, formatVnd } from '../core/format.js';
import { labelOf, ORDER_STATUS_LABELS } from '../core/constants.js';
import { confirmDialog } from '../components/confirm-dialog.js';
import { reasonDialog } from '../components/reason-dialog.js';

const root = qs('#admin-page-content');
const pageSize = 20;
let customers = [];
let pagination = { page: 1, total: 0, total_pages: 1 };
let query = '';
let status = '';
let sort = 'ngay_tao';
let detailId = null;

function renderDetail(data) {
  const customer = data.customer;
  const statistics = data.statistics || {};
  const statuses = statistics.don_theo_trang_thai || {};
  const recentOrders = Array.isArray(data.recent_orders) ? data.recent_orders : [];
  const active = Number(customer.trang_thai) === 1;
  return `<section class="admin-panel admin-customer-detail">
    <div class="admin-panel__head"><h2>${escapeHtml(customer.ho_ten)}</h2><button class="admin-button" id="customer-detail-close" type="button">Đóng</button></div>
    <dl class="admin-definition">
      <dt>Mã khách hàng</dt><dd>${escapeHtml(customer.ma_khach_hang)}</dd>
      <dt>Số điện thoại</dt><dd>${escapeHtml(customer.so_dien_thoai)}</dd>
      <dt>Email</dt><dd>${escapeHtml(customer.email)}</dd>
      <dt>Ngày tạo</dt><dd>${formatDateTime(customer.ngay_tao)}</dd>
      <dt>Trạng thái</dt><dd>${active ? 'Đang hoạt động' : 'Đã khóa'}</dd>
      ${customer.ly_do_khoa ? `<dt>Lý do khóa</dt><dd>${escapeHtml(customer.ly_do_khoa)}</dd>` : ''}
      <dt>Tổng đơn</dt><dd>${Number(statistics.tong_don) || 0}</dd>
      <dt>Đơn hoàn tất</dt><dd>${Number(statuses.THANH_CONG) || 0}</dd>
      <dt>Tổng chi</dt><dd>${formatVnd(statistics.tong_chi)}</dd>
      <dt>Đánh giá</dt><dd>${Number(statistics.so_danh_gia) || 0}</dd>
    </dl>
    <h3>Đơn hàng gần đây</h3>
    ${recentOrders.length ? `<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Mã đơn</th><th>Ngày tạo</th><th>Trạng thái</th><th>Tổng</th></tr></thead><tbody>
      ${recentOrders.map((order) => `<tr><td>${escapeHtml(order.ma_don)}</td><td>${formatDateTime(order.ngay_tao)}</td><td>${escapeHtml(labelOf(ORDER_STATUS_LABELS, order.trang_thai))}</td><td>${formatVnd(order.tong_thanh_toan)}</td></tr>`).join('')}
    </tbody></table></div>` : '<p class="admin-empty">Khách hàng chưa có đơn hàng.</p>'}
  </section>`;
}

function render() {
  const rows = (Array.isArray(customers) ? customers : []).map((customer) => {
    const active = Number(customer.trang_thai) === 1;
    return `<tr><td><strong>${escapeHtml(customer.ho_ten)}</strong><small class="admin-table-sub">${escapeHtml(customer.ma_khach_hang)}</small></td>
      <td>${escapeHtml(customer.so_dien_thoai)}</td><td>${escapeHtml(customer.email)}</td><td>${Number(customer.so_don) || 0}</td>
      <td>${formatVnd(customer.tong_chi)}</td><td>${customer.last_order ? formatDateTime(customer.last_order) : '—'}</td>
      <td><span class="admin-status">${active ? 'Đang hoạt động' : 'Đã khóa'}</span></td>
      <td class="admin-table-actions"><button class="admin-button" type="button" data-profile="${customer.id}">Hồ sơ</button>
        <button class="admin-button ${active ? 'admin-button--danger' : ''}" type="button" data-lock="${customer.id}" data-active="${active}">${active ? 'Khóa' : 'Mở khóa'}</button></td></tr>`;
  }).join('');
  root.innerHTML = `<div class="admin-breadcrumb">Quản trị <span>/</span> Khách hàng</div>
    <div class="admin-toolbar"><p>${pagination.total} khách hàng</p>
      <div class="admin-filters"><input id="customer-search" type="search" value="${escapeHtml(query)}" placeholder="Tên, email hoặc số điện thoại" aria-label="Tìm khách hàng">
        <select id="customer-status" aria-label="Lọc trạng thái"><option value="">Mọi trạng thái</option><option value="1" ${status === '1' ? 'selected' : ''}>Đang hoạt động</option><option value="0" ${status === '0' ? 'selected' : ''}>Đã khóa</option></select>
        <select id="customer-sort" aria-label="Sắp xếp"><option value="ngay_tao" ${sort === 'ngay_tao' ? 'selected' : ''}>Mới tạo</option><option value="tong_chi" ${sort === 'tong_chi' ? 'selected' : ''}>Tổng chi</option></select>
        <button class="admin-button" id="customer-search-submit" type="button">Lọc</button></div></div>
    ${rows ? `<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Khách hàng</th><th>Số điện thoại</th><th>Email</th><th>Số đơn</th><th>Tổng chi</th><th>Đơn gần nhất</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>${rows}</tbody></table></div>` : '<div class="ms-state"><strong>Không tìm thấy khách hàng</strong>Thử đổi từ khóa hoặc bộ lọc.</div>'}
    <div class="admin-pagination"><span>Trang ${pagination.page}/${Math.max(1, pagination.total_pages)}</span>
      <div><button class="admin-button" id="customer-prev" type="button" ${pagination.page <= 1 ? 'disabled' : ''}>Trước</button>
      <button class="admin-button" id="customer-next" type="button" ${pagination.page >= pagination.total_pages ? 'disabled' : ''}>Sau</button></div></div>
    ${detailId ? '<div id="customer-detail" class="mt-3"><div class="admin-table-skeleton"></div></div>' : ''}`;
  qs('#customer-search-submit').addEventListener('click', () => {
    query = qs('#customer-search').value.trim();
    status = qs('#customer-status').value;
    sort = qs('#customer-sort').value;
    pagination.page = 1;
    load();
  });
  qs('#customer-search').addEventListener('keydown', (event) => {
    if (event.key === 'Enter') qs('#customer-search-submit').click();
  });
  qs('#customer-prev').addEventListener('click', () => { pagination.page -= 1; load(); });
  qs('#customer-next').addEventListener('click', () => { pagination.page += 1; load(); });
  root.querySelectorAll('[data-profile]').forEach((button) => button.addEventListener('click', () => showCustomer(button.dataset.profile)));
  root.querySelectorAll('[data-lock]').forEach((button) => button.addEventListener('click', () => changeLock(button)));
  qs('#customer-detail-close')?.addEventListener('click', () => { detailId = null; render(); });
}

async function showCustomer(id) {
  detailId = id;
  render();
  try {
    const data = await api.get(`/admin/customers/${encodeURIComponent(id)}`);
    const target = qs('#customer-detail');
    if (target) target.innerHTML = renderDetail(data);
    qs('#customer-detail-close')?.addEventListener('click', () => { detailId = null; render(); });
  } catch (error) {
    const target = qs('#customer-detail');
    if (target) target.innerHTML = `<div class="ms-state"><strong>Không tải được hồ sơ</strong>${escapeHtml(error.message)}</div>`;
  }
}

async function changeLock(button) {
  const id = button.dataset.lock;
  const active = button.dataset.active === 'true';
  if (active) {
    await reasonDialog({
      variant: 'lock',
      title: 'Khóa tài khoản khách?',
      message: 'Khách hàng sẽ không thể đăng nhập trong thời gian bị khóa.',
      fieldName: 'ly_do',
      label: 'Lý do khóa',
      placeholder: 'Nhập lý do khóa tài khoản...',
      hint: 'Bắt buộc, tối đa 255 ký tự.',
      required: true,
      requiredMessage: 'Vui lòng nhập lý do khóa.',
      disableUntilValid: true,
      maxLength: 255,
      maxLengthMessage: 'Lý do khóa không được vượt quá 255 ký tự.',
      suggestions: [],
      cancelText: 'Hủy',
      confirmText: 'Khóa tài khoản',
      busyText: 'Đang khóa...',
      onConfirm: async (body) => {
        await api.patch(`/admin/customers/${encodeURIComponent(id)}/lock`, body);
        toast('Đã khóa tài khoản khách.');
        await load();
        if (detailId === id) await showCustomer(id);
      },
    });
    return;
  } else {
    const result = await confirmDialog({
      title: 'Mở khóa tài khoản?',
      message: 'Khách hàng có thể đăng nhập lại sau khi mở khóa.',
      confirmText: 'Mở khóa',
    });
    if (!result.confirmed) return;
  }
  try {
    await api.patch(`/admin/customers/${encodeURIComponent(id)}/unlock`, {});
    toast('Đã mở khóa tài khoản khách.');
    await load();
    if (detailId === id) await showCustomer(id);
  } catch (error) {
    toast(error.message || 'Không thể cập nhật trạng thái tài khoản.', 'error');
  }
}

async function load() {
  root.innerHTML = '<div class="admin-table-skeleton"></div>';
  const params = new URLSearchParams({
    page: String(pagination.page),
    per_page: String(pageSize),
    sort,
    order: 'desc',
  });
  if (query) params.set('q', query);
  if (status !== '') params.set('trang_thai', status);
  try {
    const result = await api.get(`/admin/customers?${params}`);
    customers = Array.isArray(result?.customers) ? result.customers : [];
    pagination = result.pagination || pagination;
    render();
  } catch (error) {
    root.innerHTML = `<div class="ms-state"><strong>Không tải được khách hàng</strong>${escapeHtml(error.message)}<div class="mt-3"><button id="customer-retry" class="admin-button" type="button">Thử lại</button></div></div>`;
    qs('#customer-retry').addEventListener('click', load);
  }
}

await load();
