import { mountHeader } from '../components/header.js';
import { mountFooter } from '../components/footer.js';
import { mountBottomNav } from '../components/bottom-nav.js';

await Promise.all([
  mountHeader(document.querySelector('#site-header')),
  mountFooter(document.querySelector('#site-footer')),
  mountBottomNav(document.querySelector('#bottom-nav'), 'cart'),
]);

const orderCode = new URLSearchParams(location.search).get('ma_don');
document.querySelector('#order-code').textContent = orderCode || 'Không có mã đơn';
