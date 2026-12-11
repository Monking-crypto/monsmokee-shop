// product-card.js - thẻ sản phẩm và xác nhận trước khi thêm vào giỏ
import { ApiError } from '../core/api.js';
import { addCartItem } from '../core/cart.js';
import { escapeHtml, toast } from '../core/ui.js';
import { formatVnd, formatDate } from '../core/format.js';
import { labelOf, PROMOTION_TYPE_LABELS } from '../core/constants.js';
import { daysUntilExpiry, imageUrl } from '../core/catalog.js';
import { getStockLimit, getStockQuantity, isOutOfStock } from '../core/stock.js';
import { confirmDialog } from './confirm-dialog.js';

const productRecords = new Map();

function normalizeProduct(product) {
  const category = product.danh_muc || {};
  const image = product.anh_thumb || product.hinh_anh || product.anh || '';
  return {
    ...product,
    ten_san_pham: product.ten_san_pham || product.ten || 'Sản phẩm',
    gia_ban: Number(product.gia_goc ?? product.gia_ban ?? product.gia) || 0,
    gia_hieu_luc: Number(product.gia_ban_hieu_luc ?? product.gia_hieu_luc ?? product.gia_ban ?? product.gia) || 0,
    hinh_anh: image,
    don_vi_tinh: product.don_vi_tinh || '',
    hsd: product.hsd || product.han_su_dung || '',
    nhan_khuyen_mai: product.nhan_khuyen_mai || null,
    danh_muc_id: product.danh_muc_id ?? category.id,
    danh_muc_slug: product.danh_muc_slug || category.slug || '',
  };
}

export function productCard(product, options = {}) {
  const item = normalizeProduct(product);
  const recordKey = `${item.id}:${item.gia_hieu_luc}:${item.phan_tram_giam}`;
  productRecords.set(recordKey, item);
  const sale = Number(item.phan_tram_giam) > 0;
  const priceDiffers = item.gia_hieu_luc !== item.gia_ban;
  const showOldPrice = options.showOldPriceWhenDifferent ? priceDiffers : sale;
  const showSaleStyle = sale || (options.showOldPriceWhenDifferent && priceDiffers);
  const stockQuantity = getStockQuantity(item);
  const stockLimit = getStockLimit(item);
  const out = isOutOfStock(item);
  const price = item.gia_hieu_luc;
  const expiryDays = Number(item.near_expiry_days) || daysUntilExpiry(item.hsd);
  const promotionFlag = item.nhan_khuyen_mai === 'THU_SAU'
    ? `<span class="pc__flag pc__flag--friday">${escapeHtml(labelOf(PROMOTION_TYPE_LABELS, item.nhan_khuyen_mai))}</span>`
    : item.nhan_khuyen_mai === 'CAN_HAN'
      ? `<span class="pc__flag pc__flag--expiry">${escapeHtml(labelOf(PROMOTION_TYPE_LABELS, item.nhan_khuyen_mai))}</span>`
      : sale ? `<span class="pc__flag">-${Number(item.phan_tram_giam)}%</span>` : '';
  const flag = item.sap_dien_ra
    ? '<span class="pc__flag pc__flag--soon">Sắp diễn ra</span>'
    : promotionFlag;
  const urgency = options.nearExpiry
    ? `<span class="expiry-days expiry-days--${expiryDays <= 3 ? 'urgent' : expiryDays <= 7 ? 'soon' : 'later'}">Còn ${expiryDays} ngày</span>`
    : '';
  const stock = options.showStock
    ? `<span class="pc__stock">${out ? 'Hết hàng' : stockLimit !== null && stockQuantity !== null ? `Còn ${stockQuantity} sản phẩm` : item.con_hang === true ? 'Còn hàng' : ''}</span>`
    : '';
  const rank = options.rank
    ? `<span class="best-rank${options.rank <= 3 ? ' best-rank--top' : ''}" aria-label="Hạng ${options.rank}">${options.rank}</span>`
    : '';
  const sold = options.showSold ? `<span class="best-sold">Đã bán ${compactCount(item.luot_ban)}</span>` : '';
  const cls = ['pc', options.nearExpiry && 'pc--near-expiry', options.rank && 'pc--ranked', options.rank <= 3 && 'pc--rank-top', out && 'is-out-of-stock'].filter(Boolean).join(' ');
  const href = `chi-tiet-san-pham.html?id=${encodeURIComponent(item.id)}`;
  const categoryKey = options.categoryKey || item.danh_muc_slug || item.danh_muc_id || '';
  const image = imageUrl(item.hinh_anh);
  const priceMarkup = options.saleLayout
    ? `<span class="shelf-tag__current">${formatVnd(price)}</span>${showOldPrice ? `<s class="shelf-tag__old">${formatVnd(item.gia_ban)}</s>` : ''}`
    : `<span class="shelf-tag__price">${formatVnd(price)}</span>${showOldPrice ? `<s class="shelf-tag__old">${formatVnd(item.gia_ban)}</s>` : ''}`;
  return `<article class="${cls}" data-id="${escapeHtml(item.id)}" data-product-key="${escapeHtml(recordKey)}" data-category-key="${escapeHtml(categoryKey)}">
    ${rank}
    <a class="pc__media" href="${href}" tabindex="-1" aria-hidden="true">
      <img src="${escapeHtml(image)}" alt="" loading="lazy" decoding="async" width="200" height="200">${flag}${out ? '<span class="pc__soldout">Hết hàng</span>' : ''}</a>
    <div class="pc__body">
      <a class="pc__name ms-line-clamp-2" href="${href}">${escapeHtml(item.ten_san_pham)}</a>
      ${urgency}
      <span class="pc__unit">${escapeHtml(item.don_vi_tinh)}</span>
      ${options.showHsd && item.hsd ? `<span class="pc__hsd">HSD: ${formatDate(item.hsd)}</span>` : ''}
      ${stock}
      ${sold}
      <div class="pc__foot">
        <div class="shelf-tag${showSaleStyle ? ' is-sale' : ''}" aria-label="${escapeHtml(`Giá khuyến mãi ${formatVnd(price)}${showOldPrice ? `, giá gốc ${formatVnd(item.gia_ban)}` : ''}`)}">${priceMarkup}</div>
        <div class="pc__action"><button class="pc__add" type="button" data-add ${out ? 'disabled' : ''} aria-label="Thêm ${escapeHtml(item.ten_san_pham)} vào giỏ">${out ? 'Hết hàng' : 'Thêm'}</button></div>
      </div></div></article>`;
}

function compactCount(value) {
  const count = Number(value) || 0;
  return count >= 1000 ? `${(count / 1000).toLocaleString('vi-VN', { maximumFractionDigits: 1 })}k` : String(count);
}

export const productSkeletons = (count = 5) => Array.from({ length: count }, () =>
  '<div class="ms-skeleton" style="aspect-ratio:3/4" aria-hidden="true"></div>').join('');

export function bindProductCards(root = document) {
  root.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-add]');
    if (!button || button.disabled) return;
    const card = button.closest('.pc');
    const product = productRecords.get(card?.dataset.productKey);
    if (!product) {
      toast('Không tìm thấy thông tin sản phẩm. Vui lòng tải lại trang.', 'error');
      return;
    }
    const { confirmed, quantity } = await confirmDialog({
      title: 'Thêm vào giỏ hàng?',
      message: `Bạn có chắc chắn muốn thêm 1 × ${product.ten_san_pham} vào giỏ hàng?`,
      product,
      quantityMessage: (count) => `Bạn có chắc chắn muốn thêm ${count} × ${product.ten_san_pham} vào giỏ hàng?`,
      confirmText: 'Thêm vào giỏ',
    });
    if (!confirmed) return;
    try {
      const result = await addCartItem(product.id, quantity);
      document.dispatchEvent(new CustomEvent('ms:cart', { detail: { count: result.count } }));
      toast('Đã thêm vào giỏ hàng');
    } catch (error) {
      if (error instanceof ApiError && error.status === 501) return;
      if (error instanceof ApiError && error.status) toast(error.message, 'error');
    }
  });
}
