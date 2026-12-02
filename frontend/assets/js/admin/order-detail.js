// order-detail.js - chi tiết và thao tác xử lý đơn hàng theo API Admin
import { api, ApiError } from '../core/api.js';
import { escapeHtml, qs, toast } from '../core/ui.js';
import { formatDate, formatVnd } from '../core/format.js';
import { confirmDialog } from '../components/confirm-dialog.js';

const root = qs('#admin-page-content');
const id = new URLSearchParams(location.search).get('id');
const labels = {
  CHO_XU_LY: 'Chờ xử lý',
  DANG_GIAO: 'Đang giao',
  CHO_LAY_HANG: 'Chờ lấy hàng',
  THANH_CONG: 'Thành công',
  DA_HUY: 'Đã hủy',
};
let order = null;
let busy = false;

function receiveMethodLabel(value) {
  return value === 'CLICK_COLLECT' ? 'Nhận tại cửa hàng' : 'Giao hàng';
}

function addressLabel(address) {
  if (!address || typeof address !== 'object') return '—';
  if (address.loai === 'CUA_HANG') return address.dia_chi || 'Nhận tại cửa hàng';
  return [address.chi_tiet, address.phuong_xa, address.quan_huyen, address.tinh]
    .filter(Boolean)
    .join(', ') || '—';
}

function renderAllocations(line) {
  const allocations = (Array.isArray(order.lo_hang_da_tru) ? order.lo_hang_da_tru : [])
    .filter((allocation) => Number(allocation.chi_tiet_don_hang_id) === Number(line.chi_tiet_don_hang_id));
  if (!allocations.length) return '<small class="admin-table-sub">Chưa xuất kho</small>';
  return `<ul class="admin-order-batches">${allocations.map((allocation) => `<li>
    Lô #${Number(allocation.lo_hang_id)} · ${Number(allocation.so_luong_tru)} sản phẩm
    · NSX ${escapeHtml(allocation.ngay_san_xuat || '—')}
    · HSD ${escapeHtml(allocation.han_su_dung || '—')}
  </li>`).join('')}</ul>`;
}

function nextAction() {
  if (order.trang_thai === 'CHO_XU_LY') {
    return { endpoint: 'confirm', label: 'Xác nhận đơn và xuất kho theo FEFO' };
  }
  if (order.trang_thai === 'DANG_GIAO' || order.trang_thai === 'CHO_LAY_HANG') {
    return { endpoint: 'complete', label: 'Hoàn tất đơn hàng' };
  }
  return null;
}

function render() {
  const action = nextAction();
  const customer = order.khach_hang || {};
  const recipient = order.nguoi_nhan || {};
  const summary = {
    subtotal: Number(order.tong_tien_hang) || 0,
    discount: Number(order.so_tien_duoc_giam) || 0,
    shipping: Number(order.phi_van_chuyen) || 0,
    total: Number(order.tong_thanh_toan) || 0,
  };
  const items = Array.isArray(order.items) ? order.items : [];
  const history = Array.isArray(order.lich_su) ? order.lich_su : [];
  const cancellable = !['THANH_CONG', 'DA_HUY'].includes(order.trang_thai);
  root.innerHTML = `<div class="admin-breadcrumb"><a href="don-hang.html">Đơn hàng</a> <span>/</span> ${escapeHtml(order.ma_don)}</div>
    <div class="admin-detail-toolbar"><div><h2>${escapeHtml(order.ma_don)}</h2>
      <span class="admin-status admin-status--${escapeHtml(String(order.trang_thai || '').toLowerCase())}">${escapeHtml(labels[order.trang_thai] || order.trang_thai)}</span></div>
      <a class="admin-button" href="don-hang.html">Quay lại danh sách</a></div>
    <div class="admin-order-grid">
      <section class="admin-panel"><h3>Thông tin đơn hàng</h3>
        <dl class="admin-definition">
          <dt>Khách hàng</dt><dd>${escapeHtml(customer.ho_ten || '')}</dd>
          <dt>Số điện thoại khách</dt><dd>${escapeHtml(customer.so_dien_thoai || '')}</dd>
          <dt>Người nhận</dt><dd>${escapeHtml(recipient.ho_ten || '')}</dd>
          <dt>Số điện thoại nhận</dt><dd>${escapeHtml(recipient.so_dien_thoai || '')}</dd>
          <dt>Hình thức nhận</dt><dd>${receiveMethodLabel(order.hinh_thuc_nhan)}</dd>
          <dt>Địa chỉ / nơi nhận</dt><dd>${escapeHtml(addressLabel(order.dia_chi_nhan))}</dd>
          <dt>Giờ hẹn lấy hàng</dt><dd>${order.gio_hen_lay ? formatDate(order.gio_hen_lay, true) : '—'}</dd>
          <dt>Phương thức thanh toán</dt><dd>${escapeHtml(order.phuong_thuc_thanh_toan || '—')}</dd>
          <dt>Ngày tạo</dt><dd>${formatDate(order.ngay_tao, true)}</dd>
          <dt>Kho đã trừ</dt><dd>${order.da_tru_kho ? 'Đã trừ' : 'Chưa trừ'}</dd>
          ${order.ly_do_huy ? `<dt>Lý do hủy</dt><dd>${escapeHtml(order.ly_do_huy)}</dd>` : ''}
          ${order.ghi_chu ? `<dt>Ghi chú</dt><dd>${escapeHtml(order.ghi_chu)}</dd>` : ''}
        </dl>
        <div class="admin-order-actions">
          ${action ? `<button id="order-status" class="ms-btn ms-btn--green" type="button" ${busy ? 'disabled' : ''}>${action.label}</button>` : ''}
          ${cancellable ? `<button id="order-cancel" class="admin-button admin-button--danger" type="button" ${busy ? 'disabled' : ''}>Hủy đơn hàng</button>` : ''}
        </div>
      </section>
      <section class="admin-panel"><h3>Sản phẩm trong đơn</h3>
        <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Sản phẩm / Lô FEFO</th><th>Đơn giá</th><th>Số lượng</th><th>Thành tiền</th></tr></thead>
          <tbody>${items.map((item) => `<tr><td>${escapeHtml(item.ten_san_pham)}${renderAllocations(item)}</td><td>${formatVnd(item.gia_chot)}</td><td>${Number(item.so_luong) || 0}</td><td>${formatVnd(item.thanh_tien)}</td></tr>`).join('')}</tbody></table></div>
        <dl class="admin-order-totals"><dt>Tiền hàng</dt><dd>${formatVnd(summary.subtotal)}</dd>
          <dt>Giảm giá</dt><dd>−${formatVnd(summary.discount)}</dd>
          <dt>Phí vận chuyển</dt><dd>${formatVnd(summary.shipping)}</dd>
          <dt>Tổng thanh toán</dt><dd>${formatVnd(summary.total)}</dd></dl>
      </section>
      <section class="admin-panel"><h3>Lịch sử trạng thái</h3>
        ${history.length ? `<ol class="admin-order-history">${history.map((entry) => `<li>
          <strong>${escapeHtml(labels[entry.trang_thai_moi] || entry.trang_thai_moi || 'Cập nhật')}</strong>
          <span>${formatDate(entry.ngay_tao, true)}</span>
          ${entry.nguoi_thuc_hien ? `<small>${escapeHtml(entry.nguoi_thuc_hien)}</small>` : ''}
          ${entry.ghi_chu ? `<small>${escapeHtml(entry.ghi_chu)}</small>` : ''}
        </li>`).join('')}</ol>` : '<p class="admin-empty">Chưa có lịch sử trạng thái.</p>'}
      </section>
    </div>`;
  qs('#order-status')?.addEventListener('click', updateStatus);
  qs('#order-cancel')?.addEventListener('click', cancelOrder);
}

function reportActionError(error) {
  if (error instanceof ApiError && error.status === 409 && error.code === 'INSUFFICIENT_STOCK') {
    const shortages = Array.isArray(error.errors?.san_pham_thieu) ? error.errors.san_pham_thieu : [];
    const details = shortages.map((item) =>
      `${item.ten_san_pham}: cần ${item.can}, còn ${item.con}`).join('; ');
    toast(details ? `Không đủ tồn kho để xác nhận đơn. ${details}` : error.message, 'error');
    return;
  }
  toast(error instanceof Error ? error.message : 'Không thể cập nhật đơn hàng.', 'error');
}

async function updateStatus() {
  const action = nextAction();
  if (!action || busy) return;
  const { confirmed } = await confirmDialog({
    title: action.endpoint === 'confirm' ? 'Xác nhận và xuất kho?' : 'Hoàn tất đơn hàng?',
    message: action.endpoint === 'confirm'
      ? `Xác nhận đơn ${order.ma_don}. Kho sẽ được trừ theo lô FEFO trong giao dịch.`
      : `Đánh dấu đơn ${order.ma_don} đã hoàn tất?`,
    confirmText: action.endpoint === 'confirm' ? 'Xác nhận đơn' : 'Hoàn tất đơn',
  });
  if (!confirmed) return;
  busy = true;
  render();
  try {
    await api.patch(`/admin/orders/${encodeURIComponent(id)}/${action.endpoint}`, {});
    toast(action.endpoint === 'confirm' ? 'Đã xác nhận đơn và xuất kho theo FEFO.' : 'Đã hoàn tất đơn hàng.');
  } catch (error) {
    reportActionError(error);
  } finally {
    busy = false;
    await load();
  }
}

async function cancelOrder() {
  if (busy) return;
  const { confirmed, inputValue } = await confirmDialog({
    title: 'Hủy đơn hàng?',
    message: `Nhập lý do hủy đơn ${order.ma_don}.`,
    input: { label: 'Lý do hủy', placeholder: 'Nhập lý do', required: true, maxLength: 255 },
    confirmText: 'Hủy đơn hàng',
  });
  if (!confirmed) return;
  busy = true;
  render();
  try {
    await api.patch(`/admin/orders/${encodeURIComponent(id)}/cancel`, { ly_do: inputValue.trim() });
    toast('Đã hủy đơn hàng.');
  } catch (error) {
    reportActionError(error);
  } finally {
    busy = false;
    await load();
  }
}

async function load() {
  if (!id || !/^[1-9]\d*$/.test(id)) {
    root.innerHTML = '<div class="ms-state"><strong>Thiếu mã đơn hàng hợp lệ</strong>Hãy quay lại danh sách đơn hàng.</div>';
    return;
  }
  root.innerHTML = '<div class="admin-table-skeleton"></div>';
  try {
    const data = await api.get(`/admin/orders/${encodeURIComponent(id)}`);
    order = data?.order;
    if (!order || typeof order !== 'object') throw new Error('Máy chủ chưa trả về chi tiết đơn hợp lệ.');
    render();
  } catch (error) {
    root.innerHTML = `<div class="ms-state"><strong>Không tải được đơn hàng</strong>${escapeHtml(error instanceof Error ? error.message : 'Vui lòng thử lại.')}<div class="mt-3"><a class="admin-button" href="don-hang.html">Quay lại danh sách</a></div></div>`;
  }
}

await load();
