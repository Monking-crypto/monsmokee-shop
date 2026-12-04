// catalog.js - adapters for the public catalog API response envelopes
import { api } from './api.js';
import { CONFIG } from './config.js';

const PLACEHOLDER_IMAGE = new URL('../../img/placeholder-product.svg', import.meta.url).href;
let categoriesPromise;

export async function getCategories() {
  if (!categoriesPromise) {
    categoriesPromise = api.get('/categories').then((data) => {
      const categories = Array.isArray(data) ? data : data?.categories;
      return Array.isArray(categories) ? categories : [];
    }).catch((error) => {
      categoriesPromise = null;
      throw error;
    });
  }
  return categoriesPromise;
}

export async function getProducts(query = new URLSearchParams()) {
  const params = query instanceof URLSearchParams ? query : new URLSearchParams(query);
  if (!params.has('page')) params.set('page', '1');
  if (!params.has('per_page')) params.set('per_page', '12');
  if (CONFIG.LIVE.catalog && !['newest', 'price_asc', 'price_desc'].includes(params.get('sort'))) {
    params.delete('sort');
  }
  const suffix = params.toString();
  const data = await api.get(`/products${suffix ? `?${suffix}` : ''}`);
  return {
    products: Array.isArray(data?.products) ? data.products : [],
    pagination: data?.pagination || {
      page: 1, per_page: 12, total: 0, total_pages: 1, has_more: false,
    },
  };
}

export function imageUrl(path) {
  const value = String(path || '').trim();
  if (!value || value === 'placeholder-product.svg' || value.endsWith('/placeholder-product.svg')) {
    return PLACEHOLDER_IMAGE;
  }
  if (/^(https?:)?\/\//i.test(value)) return value;
  if (/^uploads\//i.test(value)) {
    const backendRoot = CONFIG.API_BASE.replace(/\/public\/api\/?$/, '');
    return new URL(value, `${backendRoot}/`).href;
  }
  return value;
}

export function daysUntilExpiry(value, now = new Date()) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))) return 0;
  const expiry = value.split('-').map(Number);
  const expiryUtc = Date.UTC(expiry[0], expiry[1] - 1, expiry[2]);
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Ho_Chi_Minh',
    year: 'numeric',
    month: 'numeric',
    day: 'numeric',
  }).formatToParts(now).filter((part) => part.type !== 'literal')
    .map((part) => [part.type, Number(part.value)]));
  const todayUtc = Date.UTC(parts.year, parts.month - 1, parts.day);
  return Math.ceil((expiryUtc - todayUtc) / 86400000);
}
