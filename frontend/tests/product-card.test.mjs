import assert from 'node:assert/strict';

globalThis.location = {
  pathname: '/monsmokee-shop/frontend/chi-tiet-san-pham.html',
  origin: 'http://localhost',
};

const { productCard } = await import('../assets/js/components/product-card.js');

const discounted = productCard({
  id: 11,
  ten_san_pham: '<img src=x onerror=alert(1)>',
  gia_goc: 1500,
  gia_ban_hieu_luc: 1200,
  phan_tram_giam: 0,
  anh_thumb: 'placeholder-product.svg',
  con_hang: true,
}, { showOldPriceWhenDifferent: true });

assert.match(discounted, /chi-tiet-san-pham\.html\?id=11/);
assert.match(discounted, /<s class="shelf-tag__old">1\.500đ<\/s>/);
assert.match(discounted, /&lt;img src=x onerror=alert\(1\)&gt;/);

const fullPriceAndOutOfStock = productCard({
  id: 12,
  ten_san_pham: 'Product',
  gia_goc: 1000,
  gia_ban_hieu_luc: 1000,
  phan_tram_giam: 0,
  con_hang: false,
}, { showOldPriceWhenDifferent: true });

assert.doesNotMatch(fullPriceAndOutOfStock, /shelf-tag__old/);
assert.match(fullPriceAndOutOfStock, /pc__soldout/);
assert.match(fullPriceAndOutOfStock, /data-add disabled/);

console.log('Product card recommendation assertions passed.');
