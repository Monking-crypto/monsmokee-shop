import { api } from '../core/api.js';
import { escapeHtml, qs } from '../core/ui.js';
import { formatDate, formatVnd } from '../core/format.js';

const root = qs('#admin-page-content');
let charts = [];

function dateString(date) {
  const year = date.getUTCFullYear();
  const month = String(date.getUTCMonth() + 1).padStart(2, '0');
  const day = String(date.getUTCDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function render(report, days) {
  const revenue = Array.isArray(report.revenue?.series) ? report.revenue.series : [];
  const products = Array.isArray(report.products?.products) ? report.products.products : [];
  const statuses = report.orders.don_theo_trang_thai || {};
  root.innerHTML = `<div class="admin-breadcrumb">Quản trị <span>/</span> Thống kê</div>
    <div class="admin-toolbar admin-report-toolbar"><div><p>Báo cáo doanh thu và hoạt động bán hàng.</p>
      <label class="admin-field">Khoảng thời gian<select id="report-range"><option value="7" ${days === 7 ? 'selected' : ''}>7 ngày gần nhất</option><option value="30" ${days === 30 ? 'selected' : ''}>30 ngày gần nhất</option></select></label></div>
      <button id="report-export" class="admin-button" type="button" disabled>Xuất báo cáo</button></div>
    <section class="admin-kpis admin-report-kpis">
      <article class="admin-kpi"><div><span>Doanh thu hôm nay</span><strong>${formatVnd(report.dashboard.kpi?.doanh_thu_hom_nay)}</strong></div></article>
      <article class="admin-kpi"><div><span>Doanh thu tháng</span><strong>${formatVnd(report.dashboard.kpi?.doanh_thu_thang)}</strong></div></article>
      <article class="admin-kpi"><div><span>Đơn chờ xử lý</span><strong>${Number(report.dashboard.kpi?.don_cho_xu_ly) || 0}</strong></div></article>
      <article class="admin-kpi"><div><span>Đơn hoàn tất tạo trong kỳ</span><strong>${Number(statuses.THANH_CONG) || 0}</strong></div></article>
    </section>
    <div class="admin-dashboard-grid">
      <section class="admin-panel admin-chart-panel"><h2>Doanh thu theo ngày</h2>
        ${revenue.length ? '<canvas id="report-revenue" aria-label="Biểu đồ doanh thu theo ngày"></canvas>' : '<p class="admin-empty">Chưa có dữ liệu doanh thu.</p>'}</section>
      <section class="admin-panel admin-chart-panel"><h2>Top 5 sản phẩm bán chạy</h2>
        ${products.length ? '<canvas id="report-products" aria-label="Biểu đồ sản phẩm bán chạy"></canvas>' : '<p class="admin-empty">Chưa có dữ liệu sản phẩm bán ra.</p>'}</section>
      <section class="admin-panel admin-panel--wide"><div class="admin-panel__head"><h2>Chi tiết doanh thu</h2><span>${revenue.length} ngày</span></div>
        ${revenue.length ? `<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Ngày</th><th>Tiền hàng</th><th>Tổng thanh toán</th></tr></thead>
          <tbody>${[...revenue].reverse().map((entry) => `<tr><td>${formatDate(entry.ngay)}</td><td>${formatVnd(entry.tien_hang)}</td><td>${formatVnd(entry.tong_thanh_toan)}</td></tr>`).join('')}</tbody></table></div>` : '<p class="admin-empty">Chưa có dữ liệu trong khoảng thời gian này.</p>'}</section>
    </div>`;
  qs('#report-range').addEventListener('change', (event) => load(Number(event.currentTarget.value)));
  charts.forEach((chart) => chart.destroy());
  charts = [];
  if (!window.Chart) {
    root.querySelectorAll('.admin-chart-panel canvas').forEach((canvas) => {
      canvas.insertAdjacentHTML('afterend', '<p class="admin-empty">Không tải được thư viện biểu đồ.</p>');
    });
    return;
  }
  if (revenue.length) charts.push(new window.Chart(qs('#report-revenue'), {
    type: 'line',
    data: { labels: revenue.map((entry) => formatDate(entry.ngay)), datasets: [{ label: 'Tổng thanh toán', data: revenue.map((entry) => entry.tong_thanh_toan), borderColor: '#1e9e4a', backgroundColor: 'rgba(30,158,74,.12)', fill: true, tension: .3 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } },
  }));
  if (products.length) charts.push(new window.Chart(qs('#report-products'), {
    type: 'bar',
    data: { labels: products.map((entry) => entry.ten_san_pham), datasets: [{ label: 'Đã bán', data: products.map((entry) => entry.so_luong_ban), backgroundColor: '#2fbf6a', borderRadius: 6 }] },
    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true } } },
  }));
}

async function load(days = 7) {
  root.innerHTML = '<div class="admin-table-skeleton"></div>';
  const parts = new Intl.DateTimeFormat('en', {
    timeZone: 'Asia/Ho_Chi_Minh',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date());
  const date = Object.fromEntries(parts.map((part) => [part.type, part.value]));
  const end = new Date(Date.UTC(Number(date.year), Number(date.month) - 1, Number(date.day)));
  const start = new Date(end);
  start.setUTCDate(start.getUTCDate() - days + 1);
  const from = dateString(start);
  const to = dateString(end);
  const range = `from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`;
  try {
    const [dashboard, revenue, products, orders] = await Promise.all([
      api.get('/admin/dashboard'),
      api.get(`/admin/statistics/revenue?${range}&group=day`),
      api.get(`/admin/statistics/top-products?${range}&limit=5&sort=quantity`),
      api.get(`/admin/statistics/orders?${range}`),
    ]);
    render({ dashboard, revenue, products, orders }, days);
  } catch (error) {
    root.innerHTML = `<div class="ms-state"><strong>Không tải được báo cáo</strong>${escapeHtml(error.message)}<div class="mt-3"><button id="statistics-retry" class="admin-button" type="button">Thử lại</button></div></div>`;
    qs('#statistics-retry').addEventListener('click', () => load(days));
  }
}

await load();
