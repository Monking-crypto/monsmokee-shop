import { api } from './api.js';

export async function getCart() {
  return api.get('/cart');
}

export async function addCartItem(productId, quantity) {
  await api.post('/cart/items', { san_pham_id: productId, so_luong: quantity });
  return getCart();
}

export async function updateCartItem(productId, quantity) {
  await api.patch(`/cart/items/${productId}`, { so_luong: quantity });
  return getCart();
}

export async function removeCartItem(productId) {
  await api.del(`/cart/items/${productId}`);
  return getCart();
}

export async function clearCart() {
  await api.del('/cart');
  return getCart();
}
