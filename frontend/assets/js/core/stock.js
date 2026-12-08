export function getStockQuantity(product) {
  const quantity = product?.so_luong_ton;
  return typeof quantity === 'number' && Number.isFinite(quantity) ? quantity : null;
}

export function getStockLimit(product) {
  const quantity = getStockQuantity(product);
  if (quantity === null) return null;
  if (product?.con_hang === true && quantity <= 0) return null;
  return quantity;
}

export function getStockState(product) {
  if (typeof product?.con_hang === 'boolean') return product.con_hang ? 'in' : 'out';
  const quantity = getStockQuantity(product);
  if (quantity === null) return 'unknown';
  return quantity > 0 ? 'in' : 'out';
}

export function isOutOfStock(product) {
  return getStockState(product) === 'out';
}
