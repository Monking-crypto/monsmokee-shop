// product-detail.js - thông tin chi tiết sản phẩm
import { api, ApiError } from '../core/api.js';
import { addCartItem } from '../core/cart.js';
import { escapeHtml, qs, setBusy, toast } from '../core/ui.js';
import { formatDate, formatVnd } from '../core/format.js';
import { imageUrl } from '../core/catalog.js';
import { getStockState } from '../core/stock.js';
import { mountHeader } from '../components/header.js';
import { mountFooter } from '../components/footer.js';
import { mountBottomNav } from '../components/bottom-nav.js';
import { confirmDialog } from '../components/confirm-dialog.js';
import { bindProductCards, productCard } from '../components/product-card.js';

const root = qs('#product-detail-app');
const id = new URLSearchParams(location.search).get('id');
let reviewPage = 1;
let ownReviewExists = false;
let reviewDraft = { stars: 5, comment: '' };
const reviewChannel = typeof BroadcastChannel === 'function'
  ? new BroadcastChannel('monsmokee-product-reviews')
  : null;

reviewChannel?.addEventListener('message', (event) => {
  if (Number(event.data?.productId) !== Number(id)) return;
  reviewPage = 1;
  loadReviews();
});
window.addEventListener('pagehide', () => reviewChannel?.close(), { once: true });

function renderLoading() {
  root.setAttribute('aria-busy', 'true');
  root.innerHTML = '<div class="detail-skeleton" aria-hidden="true"><div></div><div></div></div>';
}

function renderState(title, message, error = false) {
  root.setAttribute('aria-busy', 'false');
  root.innerHTML = `<section class="detail-state${error ? ' detail-state--error' : ''}">
    <span class="detail-state__icon"><i class="bi ${error ? 'bi-exclamation-circle' : 'bi-box-seam'}" aria-hidden="true"></i></span>
    <h1>${escapeHtml(title)}</h1>
    <p>${escapeHtml(message)}</p>
    <div class="detail-state__actions">
      ${error ? '<button class="ms-btn ms-btn--green" id="detail-retry" type="button">Thử lại</button>' : ''}
      <a class="ms-btn ms-btn--green" href="san-pham.html">Tiếp tục mua sắm</a>
    </div>
  </section>`;
  qs('#detail-retry')?.addEventListener('click', loadProduct);
}

function renderProduct(product) {
  const originalPrice = Number(product.gia_goc ?? product.gia_ban ?? product.gia);
  const currentPrice = Number(product.gia_ban_hieu_luc ?? product.gia_hieu_luc ?? product.gia_ban ?? product.gia);
  const discount = Math.max(0, Number(product.phan_tram_giam) || 0);
  const stockState = getStockState(product);
  const available = stockState !== 'out';
  const stockLabel = stockState === 'out' ? 'Hết hàng'
    : stockState === 'in' ? 'Còn hàng' : 'Tình trạng hàng sẽ được xác nhận khi đặt hàng';
  const category = product.danh_muc && typeof product.danh_muc === 'object' ? product.danh_muc : {};
  const categoryName = category.ten_danh_muc || product.ten_danh_muc || '';
  const image = imageUrl(product.anh || product.hinh_anh || product.anh_thumb);
  const description = String(product.mo_ta || '').trim();
  const safeName = escapeHtml(product.ten_san_pham || product.ten || 'Sản phẩm');

  root.dataset.productId = String(product.id ?? id);
  root.setAttribute('aria-busy', 'false');
  root.innerHTML = `<nav class="detail-breadcrumb" aria-label="Đường dẫn">
      <a href="index.html">Trang chủ</a><i class="bi bi-chevron-right" aria-hidden="true"></i>
      <a href="san-pham.html${category.slug ? `?category=${encodeURIComponent(category.slug)}` : ''}">${escapeHtml(categoryName || 'Sản phẩm')}</a>
      <i class="bi bi-chevron-right" aria-hidden="true"></i><span>${safeName}</span>
    </nav>
    <article class="detail-layout">
      <div class="detail-gallery">
        <div class="detail-gallery__image"><img id="detail-image" src="${escapeHtml(image)}" alt="${safeName}" loading="lazy" decoding="async"></div>
      </div>
      <section class="detail-info" aria-labelledby="detail-title">
        ${categoryName ? `<a class="detail-category" href="san-pham.html${category.slug ? `?category=${encodeURIComponent(category.slug)}` : ''}">${escapeHtml(categoryName)}</a>` : ''}
        <h1 id="detail-title">${safeName}</h1>
        <div class="detail-meta">
          ${product.don_vi_tinh ? `<span>Đơn vị: ${escapeHtml(product.don_vi_tinh)}</span>` : ''}
          <span class="detail-stock${stockState === 'out' ? ' is-out' : ''}"><i class="bi ${stockState === 'out' ? 'bi-x-circle-fill' : 'bi-check-circle-fill'}" aria-hidden="true"></i> ${stockLabel}</span>
        </div>
        <div class="detail-price">
          <strong class="detail-price__current">${formatVnd(currentPrice)}</strong>
          ${discount > 0 ? `<del class="detail-price__old">${formatVnd(originalPrice)}</del><span class="detail-price__discount">-${discount}%</span>` : ''}
        </div>
        <section class="detail-description" aria-labelledby="detail-description-title">
          <h2 id="detail-description-title">Thông tin sản phẩm</h2>
          <p>${description ? escapeHtml(description).replace(/\r?\n/g, '<br>') : 'Thông tin mô tả cho sản phẩm hiện chưa được cập nhật.'}</p>
        </section>
        <section class="detail-order" aria-label="Thêm sản phẩm vào giỏ hàng">
          <div class="detail-order__controls">
            <label for="detail-quantity">Số lượng</label>
            <div class="detail-quantity">
              <button type="button" data-quantity="-1" aria-label="Giảm số lượng" ${available ? '' : 'disabled'}>−</button>
              <input id="detail-quantity" type="number" min="1" max="99" value="1" inputmode="numeric" ${available ? '' : 'disabled'}>
              <button type="button" data-quantity="1" aria-label="Tăng số lượng" ${available ? '' : 'disabled'}>+</button>
            </div>
          </div>
          <div class="detail-order__actions">
            <button id="detail-add" class="ms-btn ms-btn--green" type="button" ${available ? '' : 'disabled'}><i class="bi bi-cart-plus" aria-hidden="true"></i> ${available ? 'Thêm vào giỏ hàng' : 'Sản phẩm hết hàng'}</button>
            <a class="detail-order__cart" href="gio-hang.html" aria-label="Xem giỏ hàng"><i class="bi bi-cart3" aria-hidden="true"></i></a>
          </div>
          <p class="detail-order__notice">Giá và tình trạng hàng có thể thay đổi theo thời điểm đặt hàng.</p>
        </section>
      </section>
    </article>
    <section id="product-suggestions" class="ms-section" aria-labelledby="product-suggestions-title" hidden></section>`;

  const imageElement = qs('#detail-image');
  imageElement.addEventListener('error', () => {
    if (imageElement.src.endsWith('/assets/img/placeholder-product.svg')) return;
    imageElement.src = imageUrl('placeholder-product.svg');
  }, { once: true });

  const quantityInput = qs('#detail-quantity');
  root.querySelectorAll('[data-quantity]').forEach((button) => {
    button.addEventListener('click', () => {
      const next = Number(quantityInput.value) + Number(button.dataset.quantity);
      quantityInput.value = String(Math.max(1, Math.min(99, Number.isFinite(next) ? next : 1)));
    });
  });
  quantityInput.addEventListener('change', () => {
    const quantity = Number(quantityInput.value);
    quantityInput.value = String(Math.max(1, Math.min(99, Number.isInteger(quantity) ? quantity : 1)));
  });
  qs('#detail-add').addEventListener('click', addToCart);
}

async function loadSuggestions(productId) {
  try {
    const data = await api.get(`/products/${encodeURIComponent(productId)}/suggestions`);
    if (new URLSearchParams(location.search).get('id') !== String(productId)
      || root.dataset.productId !== String(productId)) return;

    const suggestions = Array.isArray(data?.suggestions) ? data.suggestions : [];
    if (!suggestions.length) return;

    const section = qs('#product-suggestions');
    if (!section) return;
    section.innerHTML = `<div class="ms-section__head"><h2 id="product-suggestions-title" class="ms-section__title">Sản phẩm mua kèm</h2></div>
      <div class="ms-grid">${suggestions.map((product) => productCard(product, {
        showOldPriceWhenDifferent: true,
      })).join('')}</div>`;
    section.hidden = false;
    bindProductCards(section);
  } catch (error) {
    const failure = error instanceof ApiError
      ? { status: error.status, code: error.code }
      : 'network error';
    console.warn('Không tải được sản phẩm mua kèm.', failure);
  }
}

function renderReviews(data, user, authError = '') {
  const summary = data?.summary || {};
  const reviews = Array.isArray(data?.reviews) ? data.reviews : [];
  const averageValue = summary.diem_trung_binh;
  const average = typeof averageValue === 'number' && Number.isFinite(averageValue)
    ? averageValue.toLocaleString('vi-VN', { maximumFractionDigits: 2 })
    : 'Chưa có';
  const count = Number.isSafeInteger(summary.tong_so) ? Math.max(0, summary.tong_so) : 0;
  const distribution = summary.so_luong_theo_sao || {};
  const pagination = data?.pagination || { page: 1, total_pages: 1 };
  const reviewRoot = document.createElement('section');
  reviewRoot.className = 'detail-reviews';
  reviewRoot.id = 'product-reviews';
  reviewRoot.setAttribute('aria-live', 'polite');
  reviewRoot.innerHTML = `<div class="detail-reviews__heading"><div><p class="orders-eyebrow">ĐÁNH GIÁ SẢN PHẨM</p>
    <h2>Khách hàng nói gì?</h2></div><div class="detail-reviews__average"><strong>${escapeHtml(average)}</strong>
      <span>${count ? `${count} đánh giá` : 'Chưa có đánh giá'}</span></div></div>
    <div class="detail-reviews__distribution" aria-label="Phân bố số lượng đánh giá theo sao">
      ${[5, 4, 3, 2, 1].map((stars) => {
        const starCount = Number.isSafeInteger(distribution[String(stars)])
          ? Math.max(0, distribution[String(stars)])
          : 0;
        return `<div class="detail-reviews__distribution-row"><span>${stars} sao</span>
          <progress max="${Math.max(count, 1)}" value="${starCount}" aria-label="${stars} sao: ${starCount} đánh giá">${starCount}</progress>
          <span>${starCount}</span></div>`;
      }).join('')}
    </div>
    ${count === 0 ? '<p class="detail-reviews__empty">Sản phẩm chưa có đánh giá.</p>'
      : reviews.length ? `<div class="detail-reviews__list">${reviews.map((review) => {
      const stars = Math.max(0, Math.min(5, Number(review.so_sao) || 0));
      return `<article class="detail-review">
      <div class="detail-review__head"><strong>${escapeHtml(review.ten_hien_thi)}</strong><span>${'★'.repeat(stars)}${'☆'.repeat(5 - stars)}</span></div>
      ${review.binh_luan ? `<p>${escapeHtml(review.binh_luan).replace(/\r?\n/g, '<br>')}</p>` : '<p class="detail-review__empty">Khách hàng không để lại nhận xét.</p>'}
      <small>${escapeHtml(formatDate(review.ngay_tao))}</small>
    </article>`;
    }).join('')}</div>` : '<p class="detail-reviews__empty">Chưa có đánh giá hiển thị trên trang này.</p>'}
    ${Number(pagination.total_pages) > 1 ? `<div class="detail-reviews__pagination">
      <button id="review-prev" class="ms-btn ms-btn--ghost" type="button" ${reviewPage <= 1 ? 'disabled' : ''}>Trước</button>
      <span>Trang ${reviewPage}/${Number(pagination.total_pages)}</span>
      <button id="review-next" class="ms-btn ms-btn--ghost" type="button" ${reviewPage >= Number(pagination.total_pages) ? 'disabled' : ''}>Sau</button>
    </div>` : ''}
    ${user ? `<form id="review-form" class="detail-review-form" novalidate>
      <h3>${ownReviewExists ? 'Cập nhật đánh giá của bạn' : 'Để lại đánh giá'}</h3>
      <p>Chỉ có thể đánh giá sản phẩm đã mua trong đơn hàng hoàn tất.</p>
      <label for="review-stars">Số sao</label><select id="review-stars" name="so_sao" required>
        <option value="5" ${reviewDraft.stars === 5 ? 'selected' : ''}>5 sao - Rất hài lòng</option><option value="4" ${reviewDraft.stars === 4 ? 'selected' : ''}>4 sao</option><option value="3" ${reviewDraft.stars === 3 ? 'selected' : ''}>3 sao</option><option value="2" ${reviewDraft.stars === 2 ? 'selected' : ''}>2 sao</option><option value="1" ${reviewDraft.stars === 1 ? 'selected' : ''}>1 sao</option>
      </select><small class="field-error" id="review-stars-error"></small>
      <label for="review-comment">Nhận xét (không bắt buộc)</label>
      <textarea id="review-comment" name="binh_luan" rows="4" maxlength="1000" placeholder="Chia sẻ trải nghiệm của bạn">${escapeHtml(reviewDraft.comment)}</textarea>
      <small class="field-error" id="review-comment-error"></small>
      <div class="detail-review-form__actions">
        <button class="ms-btn ms-btn--green" id="review-submit" type="submit">${ownReviewExists ? 'Cập nhật đánh giá' : 'Gửi đánh giá'}</button>
        ${ownReviewExists ? '<button class="ms-btn ms-btn--ghost" id="review-delete" type="button">Xóa đánh giá</button>' : ''}
      </div>
    </form>` : authError
      ? `<p class="detail-reviews__notice">${escapeHtml(authError)}</p>`
      : '<p class="detail-reviews__notice"><a href="dang-nhap.html">Đăng nhập</a> để gửi đánh giá sau khi mua sản phẩm.</p>'}`;
  qs('#product-detail-app').append(reviewRoot);
  qs('#review-form')?.addEventListener('submit', submitReview);
  qs('#review-delete')?.addEventListener('click', deleteReview);
  qs('#review-prev')?.addEventListener('click', () => { reviewPage -= 1; loadReviews(); });
  qs('#review-next')?.addEventListener('click', () => { reviewPage += 1; loadReviews(); });
}

async function loadReviews() {
  const existing = qs('#product-reviews');
  if (existing) existing.innerHTML = '<div class="detail-reviews__loading">Đang tải đánh giá…</div>';
  try {
    const data = await api.get(`/products/${encodeURIComponent(id)}/reviews?page=${reviewPage}&per_page=10`);
    let user = null;
    let authError = '';
    try {
      user = (await api.get('/auth/me'))?.user || null;
    } catch (error) {
      if (!(error instanceof ApiError) || error.status !== 401) {
        authError = 'Chưa kiểm tra được trạng thái đăng nhập để gửi đánh giá.';
      }
    }
    qs('#product-reviews')?.remove();
    renderReviews(data, user, authError);
  } catch (error) {
    const target = qs('#product-reviews');
    if (target) target.innerHTML = `<p class="detail-reviews__notice">Không tải được đánh giá. ${escapeHtml(error.message)} <button id="review-retry" class="admin-button" type="button">Thử lại</button></p>`;
    else {
      const section = document.createElement('section');
      section.className = 'detail-reviews';
      section.id = 'product-reviews';
      section.innerHTML = `<h2>Đánh giá sản phẩm</h2><p class="detail-reviews__notice">Không tải được đánh giá. ${escapeHtml(error.message)} <button id="review-retry" class="admin-button" type="button">Thử lại</button></p>`;
      root.append(section);
    }
    qs('#review-retry')?.addEventListener('click', loadReviews);
  }
}

async function submitReview(event) {
  event.preventDefault();
  const button = qs('#review-submit');
  const stars = Number(qs('#review-stars').value);
  const comment = qs('#review-comment').value.trim();
  reviewDraft = { stars, comment };
  qs('#review-stars-error').textContent = '';
  qs('#review-comment-error').textContent = '';
  if (!Number.isInteger(stars) || stars < 1 || stars > 5) {
    qs('#review-stars-error').textContent = 'Chọn số sao từ 1 đến 5.';
    return;
  }
  setBusy(button, true);
  let submitted = false;
  try {
    const path = `/products/${encodeURIComponent(id)}/reviews${ownReviewExists ? '/me' : ''}`;
    if (ownReviewExists) {
      await api.put(path, { so_sao: stars, binh_luan: comment });
      toast('Đã cập nhật đánh giá.');
    } else {
      await api.post(path, { so_sao: stars, binh_luan: comment });
      ownReviewExists = true;
      toast('Cảm ơn bạn đã gửi đánh giá.');
    }
    reviewPage = 1;
    submitted = true;
  } catch (error) {
    if (error instanceof ApiError && error.status === 409 && error.code === 'REVIEW_ALREADY_EXISTS') {
      ownReviewExists = true;
      toast('Bạn đã đánh giá sản phẩm này rồi. Nhập nội dung mới để cập nhật.');
      await loadReviews();
      return;
    }
    if (error instanceof ApiError && error.status === 404 && error.code === 'REVIEW_NOT_FOUND') {
      ownReviewExists = false;
      toast('Không tìm thấy đánh giá để cập nhật. Bạn có thể gửi đánh giá mới.', 'error');
      await loadReviews();
      return;
    }
    if (error instanceof ApiError && error.status === 422) {
      qs('#review-stars-error').textContent = error.errors?.so_sao || '';
      qs('#review-comment-error').textContent = error.errors?.binh_luan || '';
      if (!error.errors?.so_sao && !error.errors?.binh_luan) toast(error.message, 'error');
    } else if (error instanceof ApiError && error.status === 403 && error.code === 'REVIEW_NOT_ALLOWED') {
      toast('Bạn chỉ có thể đánh giá sản phẩm đã mua trong đơn hàng hoàn tất.', 'error');
    } else if (error instanceof ApiError && error.status === 429 && error.code === 'REVIEW_RATE_LIMITED') {
      toast('Bạn đã gửi quá nhiều đánh giá, vui lòng thử lại sau.', 'error');
    } else {
      toast(error instanceof ApiError ? error.message : 'Không thể gửi đánh giá.', 'error');
    }
  } finally {
    setBusy(button, false);
  }
  if (submitted) await loadReviews();
}

async function deleteReview() {
  const { confirmed } = await confirmDialog({
    title: 'Xóa đánh giá?',
    message: 'Đánh giá của bạn sẽ bị xóa khỏi sản phẩm.',
    confirmText: 'Xóa đánh giá',
  });
  if (!confirmed) return;
  try {
    await api.del(`/products/${encodeURIComponent(id)}/reviews/me`);
    ownReviewExists = false;
    reviewDraft = { stars: 5, comment: '' };
    toast('Đã xóa đánh giá.');
    await loadReviews();
  } catch (error) {
    toast(error instanceof ApiError ? error.message : 'Không thể xóa đánh giá.', 'error');
  }
}

async function addToCart(event) {
  const quantity = Number(qs('#detail-quantity').value);
  if (!Number.isInteger(quantity) || quantity < 1 || quantity > 99) {
    toast('Số lượng phải từ 1 đến 99.', 'error');
    return;
  }
  const button = event.currentTarget;
  setBusy(button, true);
  try {
    const result = await addCartItem(Number(id), quantity);
    document.dispatchEvent(new CustomEvent('ms:cart', { detail: { count: result.count } }));
    toast('Đã thêm vào giỏ hàng');
  } catch (error) {
    if (error instanceof ApiError && error.status === 501) return;
    toast(error instanceof ApiError ? error.message : 'Không thể thêm sản phẩm vào giỏ. Vui lòng thử lại.', 'error');
  } finally {
    setBusy(button, false);
  }
}

async function loadProduct() {
  if (!id || !/^[1-9]\d*$/.test(id)) {
    renderState('Không tìm thấy sản phẩm', 'Đường dẫn sản phẩm không hợp lệ.');
    return;
  }
  renderLoading();
  try {
    const data = await api.get(`/products/${encodeURIComponent(id)}`);
    if (!data?.product || typeof data.product !== 'object') {
      renderState('Không tìm thấy sản phẩm', 'Sản phẩm có thể đã bị ẩn hoặc không còn tồn tại.');
      return;
    }
    renderProduct(data.product);
    void loadSuggestions(id);
    await loadReviews();
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) {
      renderState('Không tìm thấy sản phẩm', 'Sản phẩm có thể đã bị ẩn hoặc không còn tồn tại.');
      return;
    }
    renderState('Chưa tải được sản phẩm', error instanceof ApiError ? error.message : 'Không thể kết nối máy chủ. Vui lòng thử lại.', true);
  }
}

await mountHeader(qs('#site-header'));
mountFooter(qs('#site-footer'));
mountBottomNav(qs('#bottom-nav'), 'category');
await loadProduct();
