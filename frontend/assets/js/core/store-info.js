import { api } from './api.js';
import { CONFIG } from './config.js';
import { toast } from './ui.js';

let storeInfoPromise;

function fallbackStoreInfo() {
  return { ...CONFIG.STORE_INFO };
}

export async function getStoreInfo() {
  if (!CONFIG.LIVE.store) return fallbackStoreInfo();
  if (!storeInfoPromise) {
    storeInfoPromise = api.get('/store-info').then((data) => {
      const store = data?.store || data;
      if (!store || typeof store !== 'object') throw new Error('Dữ liệu cửa hàng không hợp lệ.');
      const fallback = fallbackStoreInfo();
      return {
        ...fallback,
        ...store,
        name: store.name || fallback.name,
        address: store.address || fallback.address,
        hotline: store.hotline || fallback.hotline,
        hours: store.hours || fallback.hours,
      };
    }).catch(() => {
      storeInfoPromise = null;
      toast('Không lấy được thông tin cửa hàng từ máy chủ; đang dùng thông tin cấu hình.', 'error');
      return fallbackStoreInfo();
    });
  }
  return storeInfoPromise;
}
