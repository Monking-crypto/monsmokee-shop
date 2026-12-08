(() => {
  if (window.MSAdminShell) return;

  const TITLES = {
    overview: 'Tổng quan',
    categories: 'Danh mục',
    products: 'Sản phẩm',
    promotions: 'Khuyến mãi',
    orders: 'Đơn hàng',
    'order-detail': 'Chi tiết đơn hàng',
    'stock-in': 'Nhập hàng',
    'stock-history': 'Lịch sử kho',
    'stock-alerts': 'Cảnh báo kho',
    'delivery-areas': 'Khu vực giao hàng',
    customers: 'Khách hàng',
    statistics: 'Thống kê',
    account: 'Tài khoản',
  };
  const NAV = [
    ['overview', 'Tổng quan', 'index.html', 'speedometer2'],
    ['categories', 'Danh mục', 'danh-muc.html', 'grid'],
    ['products', 'Sản phẩm', 'san-pham.html', 'box-seam'],
    ['promotions', 'Khuyến mãi', 'khuyen-mai.html', 'tags'],
    ['delivery-areas', 'Khu vực giao hàng', 'khu-vuc-giao.html', 'geo-alt'],
    ['orders', 'Đơn hàng', 'don-hang.html', 'receipt'],
    ['stock', 'Kho', '', 'archive'],
    ['customers', 'Khách hàng', 'khach-hang.html', 'people'],
    ['statistics', 'Thống kê', 'thong-ke.html', 'bar-chart'],
    ['account', 'Tài khoản', 'tai-khoan.html', 'person-gear'],
  ];
  const STOCK_NAV = [
    ['stock-in', 'Nhập hàng', 'kho-nhap-hang.html'],
    ['stock-history', 'Lịch sử kho', 'kho-lich-su.html'],
    ['stock-alerts', 'Cảnh báo kho', 'kho-canh-bao.html'],
  ];
  const page = document.body.dataset.page || 'overview';
  const title = TITLES[page] || 'Quản trị';
  const active = page === 'order-detail' ? 'orders' : page;
  const keys = {
    collapsed: 'ms_admin_sidebar_collapsed_v1',
    stockOpen: 'ms_admin_stock_open_v1',
    scrollTop: 'ms_admin_sidebar_scroll_v1',
    pendingCount: 'ms_admin_pending_count_v1',
  };
  const read = (storage, key) => {
    try { return storage.getItem(key); } catch { return null; }
  };
  const write = (storage, key, value) => {
    try { storage.setItem(key, value); } catch {}
  };
  const collapsed = read(localStorage, keys.collapsed) === '1';
  const stockOpen = page.startsWith('stock-') || read(localStorage, keys.stockOpen) === '1';
  const savedScrollTop = Number(read(sessionStorage, keys.scrollTop));
  const scrollTop = Number.isFinite(savedScrollTop) && savedScrollTop > 0 ? savedScrollTop : 0;
  const cachedCountValue = read(sessionStorage, keys.pendingCount);
  const cachedCount = cachedCountValue === null ? null : Number(cachedCountValue);
  const hasCachedCount = Number.isFinite(cachedCount) && cachedCount >= 0;
  const initialPendingCount = hasCachedCount ? Math.floor(cachedCount) : 0;
  const initialPendingLabel = initialPendingCount > 99 ? '99+' : String(initialPendingCount);

  document.documentElement.dataset.adminCollapsed = String(collapsed);
  document.documentElement.dataset.adminStockOpen = String(stockOpen);
  document.documentElement.dataset.adminSidebarScroll = String(scrollTop);

  const navigation = NAV.map(([key, label, href, icon]) => {
    if (key === 'stock') {
      return `<li class="admin-nav-group"><button class="admin-nav-group__toggle${active.startsWith('stock-') ? ' is-active' : ''}" type="button" aria-expanded="${stockOpen}" aria-controls="admin-stock-nav"><i class="bi bi-${icon}" aria-hidden="true"></i><span>${label}</span><i class="bi bi-chevron-down admin-nav-group__chevron" aria-hidden="true"></i></button>
        <ul class="admin-subnav" id="admin-stock-nav" ${stockOpen ? '' : 'hidden'}>${STOCK_NAV.map(([childKey, childLabel, childHref]) =>
          `<li><a class="${active === childKey ? 'is-active' : ''}" href="${childHref}">${childLabel}</a></li>`).join('')}</ul></li>`;
    }
    const ordersHref = key === 'orders' && initialPendingCount > 0
      ? 'don-hang.html?trang_thai=CHO_XU_LY'
      : href;
    const badge = key === 'orders'
      ? `<span id="admin-pending-count" class="admin-nav-badge" aria-label="${initialPendingCount} đơn chờ xử lý" title="${initialPendingCount} đơn chờ xử lý"${!hasCachedCount || initialPendingCount === 0 ? ' hidden' : ''}>${hasCachedCount ? initialPendingLabel : ''}</span>`
      : '';
    return `<li><a class="${active === key ? 'is-active' : ''}" href="${ordersHref}"><i class="bi bi-${icon}" aria-hidden="true"></i><span>${label}</span>${badge}</a></li>`;
  }).join('');

  const shell = `<div class="admin-shell${collapsed ? ' is-collapsed' : ''}">
    <div class="admin-scrim" id="admin-scrim"></div>
    <aside class="admin-sidebar${collapsed ? ' is-collapsed' : ''}" id="admin-sidebar">
      <a class="admin-brand" href="index.html"><img src="../assets/img/logo.svg" alt="MON SMOKEE"><span>QUẢN TRỊ</span></a>
      <nav aria-label="Điều hướng quản trị"><ul>${navigation}</ul></nav>
    </aside>
    <div class="admin-main">
      <header class="admin-topbar">
        <button id="admin-menu-toggle" class="admin-icon-btn" type="button" aria-label="Mở menu" aria-expanded="false"><i class="bi bi-list" aria-hidden="true"></i></button>
        <div><h1>${title}</h1><p>MON SMOKEE / ${title}</p></div>
        <form id="admin-quick-search" class="admin-quick-search" role="search">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input type="search" aria-label="Tìm nhanh sản phẩm" placeholder="Tìm nhanh sản phẩm">
        </form>
        <div class="admin-order-notifications">
          <button id="admin-order-bell" class="admin-order-bell" type="button" aria-label="${hasCachedCount ? `Thông báo, ${initialPendingCount} đơn chờ xử lý` : 'Thông báo đơn hàng'}" aria-haspopup="dialog" aria-expanded="false" aria-controls="admin-order-notifications">
            <i class="bi bi-bell" aria-hidden="true"></i>
            <span class="admin-order-bell__badge" data-order-attention-count${!hasCachedCount || initialPendingCount === 0 ? ' hidden' : ''}>${hasCachedCount ? initialPendingLabel : ''}</span>
            <span class="admin-order-bell__error" data-order-attention-error aria-hidden="true" hidden></span>
          </button>
          <button id="admin-order-notifications-backdrop" class="admin-order-notifications__backdrop" type="button" aria-label="Đóng thông báo đơn hàng" hidden></button>
          <section id="admin-order-notifications" class="admin-order-notifications__panel" role="dialog" aria-labelledby="admin-order-notifications-title" hidden>
            <header class="admin-order-notifications__header">
              <div><h2 id="admin-order-notifications-title">${hasCachedCount ? `Đơn cần xử lý (${initialPendingCount})` : 'Đơn cần xử lý'}</h2><p id="admin-order-notifications-updated">Đang kết nối máy chủ</p></div>
              <button id="admin-order-notifications-refresh" class="admin-icon-btn" type="button" aria-label="Làm mới danh sách đơn"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
              <button id="admin-order-notifications-close" class="admin-icon-btn" type="button" aria-label="Đóng thông báo"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </header>
            <div id="admin-order-notifications-list" class="admin-order-notifications__list"></div>
            <label class="admin-order-notifications__sound"><input id="admin-order-sound" type="checkbox"> Âm báo đơn mới</label>
            <footer id="admin-order-notifications-footer" class="admin-order-notifications__footer">
              <a href="don-hang.html?trang_thai=CHO_XU_LY">Xem tất cả đơn chờ xử lý</a>
            </footer>
          </section>
        </div>
        <span class="admin-role" id="admin-role-name">Quản trị tối cao</span>
        <button id="admin-logout" class="admin-logout" type="button"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Đăng xuất</button>
      </header>
      <main class="admin-content" id="admin-page-content" aria-busy="true">
        <div class="admin-shell-loading" role="status" aria-label="Đang tải nội dung quản trị">
          <span class="admin-shell-loading__title"></span><span class="admin-shell-loading__filter"></span><span class="admin-shell-loading__panel"></span>
        </div>
      </main>
    </div>
  </div><div id="admin-order-announcements" class="admin-order-announcements" role="status" aria-live="polite" aria-atomic="true"></div>`;
  if (document.currentScript) document.currentScript.insertAdjacentHTML('beforebegin', shell);
  else document.body.insertAdjacentHTML('afterbegin', shell);
  const shellElement = document.querySelector('.admin-shell');
  const sidebar = document.querySelector('#admin-sidebar');
  const menuButton = document.querySelector('#admin-menu-toggle');
  const scrim = document.querySelector('#admin-scrim');
  const stockToggle = document.querySelector('.admin-nav-group__toggle');
  const stockNav = document.querySelector('#admin-stock-nav');
  let pendingCount = initialPendingCount;
  sidebar.getBoundingClientRect();
  sidebar.scrollTop = scrollTop;
  menuButton.setAttribute('aria-expanded', String(window.matchMedia('(min-width: 901px)').matches && !collapsed));

  function setCollapsed(value) {
    document.documentElement.dataset.adminCollapsed = String(value);
    shellElement.classList.toggle('is-collapsed', value);
    sidebar.classList.toggle('is-collapsed', value);
    write(localStorage, keys.collapsed, value ? '1' : '0');
  }

  function setStockOpen(value) {
    document.documentElement.dataset.adminStockOpen = String(value);
    stockToggle.setAttribute('aria-expanded', String(value));
    stockToggle.classList.toggle('is-active', value && active.startsWith('stock-'));
    stockNav.hidden = !value;
    write(localStorage, keys.stockOpen, value ? '1' : '0');
  }

  function closeMobileMenu() {
    sidebar.classList.remove('is-open');
    scrim.classList.remove('is-visible');
    menuButton.setAttribute('aria-expanded', 'false');
  }

  window.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sidebar.classList.contains('is-open')) closeMobileMenu();
  });
  menuButton.addEventListener('click', () => {
    if (window.matchMedia('(min-width: 901px)').matches) {
      setCollapsed(!shellElement.classList.contains('is-collapsed'));
      menuButton.setAttribute('aria-expanded', String(!shellElement.classList.contains('is-collapsed')));
      return;
    }
    const open = !sidebar.classList.contains('is-open');
    sidebar.classList.toggle('is-open', open);
    scrim.classList.toggle('is-visible', open);
    menuButton.setAttribute('aria-expanded', String(open));
  });
  scrim.addEventListener('click', closeMobileMenu);
  stockToggle.addEventListener('click', () => {
    setStockOpen(stockToggle.getAttribute('aria-expanded') !== 'true');
  });
  document.querySelector('#admin-quick-search').addEventListener('submit', (event) => {
    event.preventDefault();
    const query = event.currentTarget.querySelector('input').value.trim();
    location.assign(`san-pham.html${query ? `?q=${encodeURIComponent(query)}` : ''}`);
  });
  window.addEventListener('pagehide', () => {
    write(sessionStorage, keys.scrollTop, String(sidebar.scrollTop));
  });
  let scrollSavePending = false;
  sidebar.addEventListener('scroll', () => {
    if (scrollSavePending) return;
    scrollSavePending = true;
    requestAnimationFrame(() => {
      scrollSavePending = false;
      write(sessionStorage, keys.scrollTop, String(sidebar.scrollTop));
    });
  }, { passive: true });

  const prefetched = new Set();
  function prefetchNavigation(event) {
    if (navigator.connection?.saveData || prefetched.size >= 2) return;
    const link = event.target.closest('.admin-sidebar a[href]');
    if (!link) return;
    const target = new URL(link.href, location.href);
    const adminDirectory = location.pathname.slice(0, location.pathname.lastIndexOf('/') + 1);
    if (target.origin !== location.origin || !target.pathname.startsWith(adminDirectory)
      || target.pathname === location.pathname || prefetched.has(target.href)) return;
    prefetched.add(target.href);
    const hint = document.createElement('link');
    hint.rel = 'prefetch';
    hint.href = target.href;
    document.head.append(hint);
  }
  document.addEventListener('pointerover', prefetchNavigation, { passive: true });
  document.addEventListener('focusin', prefetchNavigation);
  document.addEventListener('touchstart', prefetchNavigation, { passive: true });

  window.MSAdminShell = {
    page,
    title,
    setPendingCount(value) {
      const count = Number(value);
      if (!Number.isFinite(count) || count < 0) return;
      const normalized = Math.floor(count);
      const increased = normalized > pendingCount;
      pendingCount = normalized;
      write(sessionStorage, keys.pendingCount, String(normalized));
      const badge = document.querySelector('#admin-pending-count');
      badge.textContent = normalized > 99 ? '99+' : String(normalized);
      badge.hidden = normalized === 0;
      badge.setAttribute('aria-label', `${normalized} đơn chờ xử lý`);
      badge.title = `${normalized} đơn chờ xử lý`;
      const ordersLink = document.querySelector('.admin-sidebar nav a[href^="don-hang.html"]');
      if (ordersLink) {
        ordersLink.href = normalized > 0
          ? 'don-hang.html?trang_thai=CHO_XU_LY'
          : 'don-hang.html';
      }
      if (increased) {
        badge.classList.remove('has-new-count');
        requestAnimationFrame(() => badge.classList.add('has-new-count'));
      }
    },
  };
})();
