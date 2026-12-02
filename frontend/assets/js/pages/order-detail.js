import { api } from '../core/api.js';
import { confirmDialog } from '../components/confirm-dialog.js';
import { mountHeader } from '../components/header.js';
import { mountFooter } from '../components/footer.js';
import { mountBottomNav } from '../components/bottom-nav.js';
import { escapeHtml, qs, toast } from '../core/ui.js';
import { formatDate, formatVnd } from '../core/format.js';

const root = qs('#customer-order-detail');
const id = new URLSearchParams(location.search).get('id');
const statusLabels = {
  CHO_XU_LY: 'Chờ xác nhận',
  DANG_GIAO: 'Đang giao',
  CHO_LAY_HANG: 'Chờ lấy hàng',
  THANH_CONG: 'Hoàn tất',
  DA_HUY: 'Đã hủy',
};
let order;

function renderAddress(address) {
  if (!address || typeof address !== 'object') return '—';
  if (address.loai === 'CUA_HANG') return address.dia_chi || 'Nhận tại cửa hàng';
  return [address.chi_tiet, address.phuong_xa, address.quan_huyen, address.tinh].filter(Boolean).join(', ') || '—';
}

function render() {
  const summary = order.summary || {};
  const canCancel = order.trang_thai === 'CHO_XU_LY';
  const items = Array.isArray(order.items) ? order.items : [];
  const history = Array.isArray(order.lich_su) ? order.lich_su : [];
  root.setAttribute('aria-busy', 'false');
  root.innerHTML = `<div class="orders-detail-toolbar"><a href="don-hang.html"><i class="bi bi-arrow-left" aria-hidden="true"></i> Quay lại đơn hàng</a>
    <span class="customer-order-status">${escapeHtml(statusLabels[order.trang_thai] || order.trang_thai)}</span></div>
    <section class="customer-order-detail-card">
      <h2>Đơn ${escapeHtml(order.ma_don)}</h2>
      <p>Đặt lúc ${formatDate(order.ngay_tao, true)}</p>
      <dl class="customer-order-detail__definition">
        <dt>Người nhận</dt><dd>${escapeHtml(order.ten_nguoi_nhan || '')}</dd>
        <dt>Số điện thoại</dt><dd>${escapeHtml(order.so_dien_thoai || '')}</dd>
        <dt>Hình thức nhận</dt><dd>${order.hinh_thuc_nhan === 'CLICK_COLLECT' ? 'Nhận tại cửa hàng' : 'Giao hàng'}</dd>
        <dt>Địa chỉ / cửa hàng</dt><dd>${escapeHtml(renderAddress(order.dia_chi))}</dd>
        ${order.lich_hen ? `<dt>Giờ hẹn nhận</dt><dd>${formatDate(order.lich_hen, true)}</dd>` : ''}
        <dt>Thanh toán</dt><dd>${escapeHtml(order.phuong_thuc_thanh_toan || '—')}</dd>
        ${order.ghi_chu ? `<dt>Ghi chú</dt><dd>${escapeHtml(order.ghi_chu)}</dd>` : ''}
      </dl>
      <h3>Sản phẩm</h3>
      <div class="customer-order-items">${items.map((item) => `<div class="customer-order-item">
        <span>${escapeHtml(item.ten)} <small>× ${Number(item.so_luong) || 0}</small></span>
        <strong>${formatVnd(item.thanh_tien)}</strong></div>`).join('')}</div>
      <dl class="customer-order-summary">
        <dt>Tiền hàng</dt><dd>${formatVnd(summary.tong_tien_hang)}</dd>
        <dt>Giảm giá</dt><dd>−${formatVnd(summary.so_tien_duoc_giam)}</dd>
        <dt>Phí vận chuyển</dt><dd>${formatVnd(summary.phi_van_chuyen)}</dd>
        <dt>Tổng thanh toán</dt><dd>${formatVnd(summary.tong_thanh_toan)}</dd>
      </dl>
      ${history.length ? `<h3>Lịch sử đơn hàng</h3><ol class="customer-order-history">${history.map((entry) => `<li>
        <strong>${escapeHtml(statusLabels[entry.trang_thai_moi] || entry.trang_thai_moi || 'Cập nhật')}</strong>
        <span>${formatDate(entry.ngay_tao, true)}</span></li>`).join('')}</ol>` : ''}
      ${canCancel ? '<button class="ms-btn ms-btn--ghost" id="customer-order-cancel" type="button">Hủy đơn hàng</button>' : ''}
    </section>`;
  qs('#customer-order-cancel')?.addEventListener('click', cancelOrder);
}

async function cancelOrder() {
  const result = await confirmDialog({
    title: 'Hủy đơn hàng?',
    message: 'Chỉ đơn đang chờ xác nhận mới có thể hủy. Bạn có muốn tiếp tục?',
    confirmText: 'Hủy đơn hàng',
  });
  if (!result.confirmed) return;
  const button = qs('#customer-order-cancel');
  button.disabled = true;
  try {
    await api.patch(`/orders/${encodeURIComponent(id)}/cancel`, {});
    toast('Đã hủy đơn hàng.');
    await loadOrder();
  } catch (error) {
    toast(error.message || 'Không thể hủy đơn hàng.', 'error');
    await loadOrder();
  }
}

async function loadOrder() {
  if (!id || !/^[1-9]\d*$/.test(id)) {
    root.innerHTML = '<section class="orders-panel orders-panel--error"><h2>Đường dẫn đơn hàng không hợp lệ</h2><a href="don-hang.html">Quay lại đơn hàng</a></section>';
    return;
  }
  root.setAttribute('aria-busy', 'true');
  root.innerHTML = '<div class="orders-skeleton" aria-hidden="true"><div></div></div>';
  try {
    const data = await api.get(`/orders/${encodeURIComponent(id)}`);
    order = data.order;
    if (!order) throw new Error('Máy chủ chưa trả về chi tiết đơn hợp lệ.');
    render();
  } catch (error) {
    root.setAttribute('aria-busy', 'false');
    root.innerHTML = `<section class="orders-panel orders-panel--error"><h2>Không tải được đơn hàng</h2><p>${escapeHtml(error.message)}</p>
      <a class="ms-btn ms-btn--ghost" href="don-hang.html">Quay lại đơn hàng</a></section>`;
  }
}

await mountHeader(qs('#site-header'));
mountFooter(qs('#site-footer'));
mountBottomNav(qs('#bottom-nav'));
await loadOrder();
