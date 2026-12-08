import { getStockQuantity } from './stock.js';

const CATEGORY_ICONS = {
  'banh-keo': 'cookie',
  'mi-goi': 'cup-hot',
  bia: 'cup-straw',
  sua: 'cup-straw',
  'nuoc-giai-khat': 'droplet',
  've-sinh-gia-dinh': 'house',
  'do-cung': 'flower1',
  'cham-soc-ca-nhan': 'person-heart',
  'gia-vi': 'basket',
  'thuoc-la': 'dash-circle',
  'do-dung-gia-dinh': 'house-heart',
  trung: 'egg',
  kem: 'snow',
};

function objectOrEmpty(value) {
  return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
}

function integer(value, fallback = 0) {
  if (typeof value === 'number') return Number.isSafeInteger(value) ? value : fallback;
  if (typeof value === 'string' && /^-?\d+$/.test(value.trim())) {
    const parsed = Number(value);
    return Number.isSafeInteger(parsed) ? parsed : fallback;
  }
  return fallback;
}

function money(value) {
  return Math.max(0, integer(value));
}

export function toCategoryView(raw) {
  const category = objectOrEmpty(raw);
  return {
    ...category,
    id: integer(category.id),
    ten_danh_muc: String(category.ten_danh_muc ?? category.ten ?? ''),
    slug: String(category.slug ?? ''),
    icon: String(category.icon || CATEGORY_ICONS[category.slug] || 'box'),
    thu_tu: integer(category.thu_tu),
  };
}

export function toProductView(raw) {
  const product = objectOrEmpty(raw);
  const category = product.danh_muc && typeof product.danh_muc === 'object'
    ? toCategoryView(product.danh_muc)
    : null;
  const basePrice = money(product.gia_goc ?? product.gia_ban ?? product.gia);
  const effectivePrice = money(product.gia_ban_hieu_luc ?? product.gia_hieu_luc ?? product.gia ?? basePrice);
  const discount = integer(product.phan_tram_giam);
  const image = product.anh ?? product.hinh_anh ?? product.anh_thumb ?? null;
  const thumbnail = product.anh_thumb ?? product.hinh_anh_thumb ?? image;
  const stockQuantity = getStockQuantity(product);
  const result = {
    ...product,
    id: integer(product.id),
    ten_san_pham: String(product.ten_san_pham ?? product.ten ?? ''),
    gia: money(product.gia ?? product.gia_ban ?? basePrice),
    gia_ban: money(product.gia_ban ?? product.gia ?? basePrice),
    gia_goc: basePrice,
    gia_ban_hieu_luc: effectivePrice,
    gia_hieu_luc: effectivePrice,
    phan_tram_giam: discount,
    nhan_khuyen_mai: product.nhan_khuyen_mai ?? null,
    anh: image,
    anh_thumb: thumbnail,
    hinh_anh: image,
    hinh_anh_thumb: thumbnail,
    so_luong_ton: stockQuantity,
    con_hang: typeof product.con_hang === 'boolean'
      ? product.con_hang
      : stockQuantity === null ? undefined : stockQuantity > 0,
    danh_muc: category || {
      id: integer(product.danh_muc_id),
      ten_danh_muc: String(product.ten_danh_muc ?? ''),
      slug: String(product.danh_muc_slug ?? ''),
    },
  };
  if (Array.isArray(product.lo_hang)) {
    result.lo_hang = product.lo_hang.map((batch) => ({
      ...objectOrEmpty(batch),
      id: integer(batch.id),
      so_luong_nhap: integer(batch.so_luong_nhap),
      so_luong_con: integer(batch.so_luong_con),
    }));
  }
  return result;
}

export function toPromotionView(raw) {
  const promotion = objectOrEmpty(raw);
  return {
    ...promotion,
    id: integer(promotion.id),
    phan_tram_giam: integer(promotion.phan_tram_giam),
    so_tien_giam_toi_da: promotion.so_tien_giam_toi_da == null
      ? null
      : money(promotion.so_tien_giam_toi_da),
    products: Array.isArray(promotion.products) ? promotion.products.map(toProductView) : [],
  };
}

export function toDeliveryAreaView(raw) {
  const area = objectOrEmpty(raw);
  return {
    ...area,
    id: integer(area.id),
    tinh: String(area.tinh ?? ''),
    quan_huyen: String(area.quan_huyen ?? ''),
    phuong_xa: String(area.phuong_xa ?? ''),
    khoang_cach_km: Number.isFinite(Number(area.khoang_cach_km)) ? Number(area.khoang_cach_km) : null,
    ...(area.ho_tro === undefined ? {} : { ho_tro: integer(area.ho_tro) }),
  };
}

export function toShippingQuoteView(raw) {
  const quote = objectOrEmpty(raw);
  return {
    ...quote,
    phi_ship_tam_tinh: money(quote.phi_ship_tam_tinh),
    mien_phi: quote.mien_phi === true,
    ly_do: typeof quote.ly_do === 'string' ? quote.ly_do : '',
    cho_phep_cod: quote.cho_phep_cod === true,
    ly_do_khong_cod: typeof quote.ly_do_khong_cod === 'string' ? quote.ly_do_khong_cod : null,
    khoang_cach_km: Number.isFinite(Number(quote.khoang_cach_km)) ? Number(quote.khoang_cach_km) : null,
    giao_duoc: quote.giao_duoc === true,
  };
}

export function toStoreInfoView(raw) {
  const store = objectOrEmpty(raw?.store ?? raw);
  const windows = Array.isArray(store.khung_gio_nhan_click_collect)
    ? store.khung_gio_nhan_click_collect.map((window) => ({
      gio_bat_dau: String(window?.gio_bat_dau ?? ''),
      gio_ket_thuc: String(window?.gio_ket_thuc ?? ''),
    }))
    : [];
  return {
    name: String(store.ten_cua_hang ?? store.name ?? ''),
    address: String(store.dia_chi ?? store.address ?? ''),
    hotline: store.hotline ?? store.phone ?? null,
    openTime: String(store.gio_mo_cua ?? store.open_time ?? ''),
    closeTime: String(store.gio_dong_cua ?? store.close_time ?? ''),
    hours: [store.gio_mo_cua ?? store.open_time, store.gio_dong_cua ?? store.close_time]
      .filter(Boolean)
      .join(' – '),
    openDays: String(store.ngay_hoat_dong ?? store.open_days ?? ''),
    clickCollectWindows: windows,
  };
}

export function toUserView(raw) {
  const user = objectOrEmpty(raw);
  return {
    ...user,
    id: integer(user.id),
    ho_ten: String(user.ho_ten ?? ''),
    so_dien_thoai: String(user.so_dien_thoai ?? ''),
    email: String(user.email ?? ''),
    vai_tro: String(user.vai_tro ?? ''),
  };
}

export function toPaginationView(raw, itemCount = 0) {
  const pagination = objectOrEmpty(raw);
  const page = Math.max(1, integer(pagination.page, 1));
  const perPage = Math.max(1, integer(pagination.per_page, Math.max(itemCount, 1)));
  const total = Math.max(0, integer(pagination.total, itemCount));
  const totalPages = Math.max(1, integer(pagination.total_pages, Math.ceil(total / perPage)));
  return {
    page,
    per_page: perPage,
    total,
    total_pages: totalPages,
    has_more: typeof pagination.has_more === 'boolean' ? pagination.has_more : page < totalPages,
  };
}

export function toOrderListItemView(raw) {
  const order = objectOrEmpty(raw);
  const orderCode = String(order.ma_don ?? order.ma_don_hang ?? '');
  const total = money(order.tong_thanh_toan ?? order.tong);
  const shipping = money(order.phi_ship_tam_tinh ?? order.phi_van_chuyen);
  return {
    ...order,
    id: integer(order.id),
    ma_don: orderCode,
    ma_don_hang: orderCode,
    tong_tien_hang: money(order.tong_tien_hang),
    so_tien_duoc_giam: money(order.so_tien_duoc_giam),
    phi_ship_tam_tinh: shipping,
    phi_van_chuyen: shipping,
    tong_thanh_toan: total,
    tong: total,
    trang_thai: String(order.trang_thai ?? ''),
  };
}

export function toReviewResponseView(raw) {
  const data = objectOrEmpty(raw);
  const sourceSummary = objectOrEmpty(data.summary);
  const sourceCounts = objectOrEmpty(sourceSummary.so_luong_theo_sao);
  const reviews = (Array.isArray(data.reviews) ? data.reviews : []).map((rawReview) => {
    const review = objectOrEmpty(rawReview);
    return {
      id: integer(review.id),
      ten_hien_thi: typeof review.ten_hien_thi === 'string' ? review.ten_hien_thi : '',
      so_sao: Math.min(5, Math.max(0, integer(review.so_sao))),
      binh_luan: typeof review.binh_luan === 'string' ? review.binh_luan : '',
      ngay_tao: typeof review.ngay_tao === 'string' ? review.ngay_tao : '',
    };
  });
  const distribution = Object.fromEntries([1, 2, 3, 4, 5].map((stars) => [
    String(stars),
    Math.max(0, integer(sourceCounts[String(stars)])),
  ]));
  const average = sourceSummary.diem_trung_binh;

  return {
    ...data,
    reviews,
    summary: {
      diem_trung_binh: typeof average === 'number' && Number.isFinite(average) ? average : null,
      tong_so: Math.max(0, integer(sourceSummary.tong_so)),
      so_luong_theo_sao: distribution,
    },
    pagination: toPaginationView(data.pagination, reviews.length),
  };
}

export function toOrderView(raw) {
  const order = objectOrEmpty(raw);
  const summary = objectOrEmpty(order.summary);
  const orderCode = String(order.ma_don ?? order.ma_don_hang ?? '');
  const shipping = money(summary.phi_ship_tam_tinh ?? summary.phi_van_chuyen);
  return {
    ...order,
    id: integer(order.id),
    ma_don: orderCode,
    ma_don_hang: orderCode,
    items: Array.isArray(order.items) ? order.items.map((item) => ({
      ...objectOrEmpty(item),
      san_pham_id: integer(item.san_pham_id),
      so_luong: integer(item.so_luong),
      gia_goc: money(item.gia_goc),
      gia_ban_hieu_luc: money(item.gia_ban_hieu_luc ?? item.gia_chot),
      thanh_tien: money(item.thanh_tien),
    })) : [],
    lich_su: Array.isArray(order.lich_su) ? order.lich_su : [],
    summary: {
      ...summary,
      tong_tien_hang: money(summary.tong_tien_hang),
      so_tien_duoc_giam: money(summary.so_tien_duoc_giam),
      phi_ship_tam_tinh: shipping,
      phi_van_chuyen: shipping,
      tong_thanh_toan: money(summary.tong_thanh_toan),
    },
  };
}

export function toCartView(raw) {
  const cart = objectOrEmpty(raw);
  const items = (Array.isArray(cart.items) ? cart.items : []).map((item) => {
    const entry = objectOrEmpty(item);
    const quantity = integer(entry.so_luong);
    const price = money(entry.gia_ban_hieu_luc ?? entry.don_gia);
    const product = toProductView(entry.san_pham || {
      id: entry.san_pham_id,
      ten_san_pham: entry.ten,
      anh_thumb: entry.anh_thumb,
      don_vi_tinh: entry.don_vi_tinh,
      gia_ban: entry.gia_goc,
      gia_goc: entry.gia_goc,
      gia_ban_hieu_luc: price,
      phan_tram_giam: entry.phan_tram_giam,
      con_hang: entry.con_hang,
    });
    if (typeof entry.con_hang === 'boolean') product.con_hang = entry.con_hang;
    return {
      ...entry,
      san_pham: product,
      so_luong: quantity,
      don_gia: price,
      thanh_tien: money(entry.thanh_tien ?? price * quantity),
      con_hang: typeof entry.con_hang === 'boolean' ? entry.con_hang : product.con_hang,
      canh_bao: typeof entry.canh_bao === 'string' ? entry.canh_bao : '',
    };
  });
  const summary = objectOrEmpty(cart.summary);
  const count = items.reduce((total, item) => total + item.so_luong, 0);
  return {
    ...cart,
    items,
    count,
    tam_tinh: money(cart.tam_tinh ?? summary.tam_tinh),
    giam_gia: money(cart.giam_gia ?? summary.so_tien_duoc_giam),
    phi_ship_tam_tinh: cart.phi_ship_tam_tinh == null ? null : money(cart.phi_ship_tam_tinh),
    tong: money(cart.tong ?? summary.tong_tien_hang),
  };
}

function normalizeArray(data, key, mapper) {
  if (!data || typeof data !== 'object') return data;
  return {
    ...data,
    [key]: Array.isArray(data[key]) ? data[key].map(mapper) : [],
  };
}

export function fromApiResponse(path, raw, method = 'GET') {
  const route = path.split('?')[0];
  if (method === 'GET' && /^\/products\/\d+\/reviews$/.test(route)) return toReviewResponseView(raw);
  if (route === '/categories' || route === '/admin/categories') {
    return normalizeArray(raw, 'categories', toCategoryView);
  }
  if (route === '/products' || /^\/products\/\d+$/.test(route) || /^\/products\/\d+\/suggestions$/.test(route)) {
    if (route === '/products') {
      const data = normalizeArray(raw, 'products', toProductView);
      return { ...data, pagination: toPaginationView(data?.pagination, data?.products?.length || 0) };
    }
    if (route.endsWith('/suggestions')) {
      return normalizeArray(raw, 'suggestions', toProductView);
    }
    return raw && typeof raw === 'object'
      ? { ...raw, product: raw.product ? toProductView(raw.product) : raw.product }
      : raw;
  }
  if (route === '/promotions/active' || route === '/admin/promotions') {
    return normalizeArray(raw, 'promotions', toPromotionView);
  }
  if (route === '/shipping/areas' || route === '/admin/delivery-areas') {
    return normalizeArray(raw, 'areas', toDeliveryAreaView);
  }
  if (route === '/shipping/quote') return toShippingQuoteView(raw);
  if (route === '/store-info') return toStoreInfoView(raw);
  if (route === '/cart') return toCartView(raw);
  if (/^\/admin\/products(?:\?.*)?$/.test(path)) {
    const data = normalizeArray(raw, 'products', toProductView);
    return { ...data, pagination: toPaginationView(data?.pagination, data?.products?.length || 0) };
  }
  if (/^\/admin\/products\/\d+$/.test(route)) {
    return raw && typeof raw === 'object'
      ? { ...raw, product: raw.product ? toProductView(raw.product) : raw.product }
      : raw;
  }
  if (route === '/auth/me' || route === '/admin/me') {
    return raw && typeof raw === 'object'
      ? { ...raw, user: raw.user ? toUserView(raw.user) : raw.user }
      : raw;
  }
  if (route === '/admin/dashboard') {
    const data = objectOrEmpty(raw);
    const kpi = objectOrEmpty(data.kpi);
    const warnings = objectOrEmpty(data.canh_bao_kho);
    return {
      ...data,
      kpi: {
        ...kpi,
        doanh_thu_hom_nay: money(kpi.doanh_thu_hom_nay),
        doanh_thu_thang: money(kpi.doanh_thu_thang),
      },
      don_hang_moi: Array.isArray(data.don_hang_moi)
        ? data.don_hang_moi.map(toOrderListItemView)
        : [],
      doanh_thu_7_ngay: Array.isArray(data.doanh_thu_7_ngay) ? data.doanh_thu_7_ngay.map((item) => ({
        ...objectOrEmpty(item),
        tien_hang: money(item.tien_hang),
        tong_thanh_toan: money(item.tong_thanh_toan),
        doanh_thu: money(item.doanh_thu),
      })) : [],
      top_ban_chay: Array.isArray(data.top_ban_chay) ? data.top_ban_chay.map((item) => ({
        ...objectOrEmpty(item),
        so_luong_ban: integer(item.so_luong_ban),
      })) : [],
      canh_bao_kho: {
        ...warnings,
        sap_het: Array.isArray(warnings.sap_het) ? warnings.sap_het.map(toProductView) : [],
        can_han: Array.isArray(warnings.can_han) ? warnings.can_han.map(toProductView) : [],
      },
    };
  }
  if (route === '/admin/orders') {
    const data = normalizeArray(raw, 'orders', toOrderListItemView);
    return { ...data, pagination: toPaginationView(data?.pagination, data?.orders?.length || 0) };
  }
  if (/^\/orders\/\d+$/.test(route) || /^\/admin\/orders\/\d+$/.test(route)) {
    return raw && typeof raw === 'object'
      ? { ...raw, order: raw.order ? toOrderView(raw.order) : raw.order }
      : raw;
  }
  if (route === '/checkout/preview') {
    const data = objectOrEmpty(raw);
    const summary = objectOrEmpty(data.summary);
    return {
      ...data,
      items: Array.isArray(data.items) ? data.items.map((item) => ({
        ...objectOrEmpty(item),
        san_pham_id: integer(item.san_pham_id),
        so_luong: integer(item.so_luong),
        gia_goc: money(item.gia_goc),
        gia_ban_hieu_luc: money(item.gia_ban_hieu_luc),
        thanh_tien: money(item.thanh_tien),
      })) : [],
      summary: {
        ...summary,
        tam_tinh: money(summary.tam_tinh),
        so_tien_duoc_giam: money(summary.so_tien_duoc_giam),
        tong_tien_hang: money(summary.tong_tien_hang),
        phi_ship_tam_tinh: money(summary.phi_ship_tam_tinh),
        tong_thanh_toan: money(summary.tong_thanh_toan),
      },
    };
  }
  if (route === '/orders' && method === 'GET') {
    const data = normalizeArray(raw, 'orders', toOrderListItemView);
    return { ...data, pagination: toPaginationView(data?.pagination, data?.orders?.length || 0) };
  }
  if (route === '/orders' && method === 'POST') {
    return raw && typeof raw === 'object'
      ? { ...raw, order: raw.order ? toOrderView(raw.order) : raw.order }
      : raw;
  }
  if (/^\/admin\/promotions\/\d+$/.test(route)) {
    const data = objectOrEmpty(raw);
    return {
      ...data,
      products: Array.isArray(data.products) ? data.products.map(toProductView) : [],
      promotion: data.promotion ? toPromotionView(data.promotion) : data.promotion,
    };
  }
  return raw;
}

export function toCategoryRequest(raw) {
  const data = objectOrEmpty(raw);
  return {
    ten_danh_muc: data.ten_danh_muc,
    thu_tu: integer(data.thu_tu, -1),
  };
}

export function toProductRequest(raw) {
  const data = objectOrEmpty(raw);
  return {
    ...data,
    ...(data.danh_muc_id === undefined ? {} : { danh_muc_id: integer(data.danh_muc_id, -1) }),
    ...(data.gia === undefined ? {} : { gia: integer(data.gia, -1) }),
  };
}

export function toPromotionRequest(raw) {
  const data = objectOrEmpty(raw);
  return {
    ...data,
    ...(data.phan_tram_giam === undefined ? {} : { phan_tram_giam: integer(data.phan_tram_giam, -1) }),
    ...(data.so_san_pham === undefined ? {} : { so_san_pham: integer(data.so_san_pham, -1) }),
    ...(data.so_tien_giam_toi_da == null ? {} : { so_tien_giam_toi_da: integer(data.so_tien_giam_toi_da, -1) }),
    ...(data.trang_thai === undefined ? {} : { trang_thai: integer(data.trang_thai, -1) }),
    ...(Array.isArray(data.san_pham_ids)
      ? { san_pham_ids: data.san_pham_ids.map((id) => integer(id, -1)) }
      : {}),
  };
}

export function toDeliveryAreaRequest(raw) {
  const data = objectOrEmpty(raw);
  return {
    ...data,
    ...(data.khoang_cach_km === undefined ? {} : { khoang_cach_km: Number(data.khoang_cach_km) }),
    ...(data.ho_tro === undefined ? {} : { ho_tro: integer(data.ho_tro, -1) }),
  };
}

export function toProfileRequest(raw) {
  const data = objectOrEmpty(raw);
  return { ho_ten: data.ho_ten };
}

export function toOrderRequest(raw) {
  const data = objectOrEmpty(raw);
  const allowedFields = [
    'hinh_thuc_nhan',
    'ten_nguoi_nhan',
    'so_dien_thoai',
    'dia_chi',
    'khu_vuc_id',
    'kieu_gio_giao',
    'phuong_thuc_thanh_toan',
    'ghi_chu',
    'tong_tien_ky_vong',
    'lich_hen',
  ];
  const body = Object.fromEntries(allowedFields
    .filter((key) => data[key] !== undefined)
    .map((key) => [key, data[key]]));
  if (body.khu_vuc_id !== undefined) body.khu_vuc_id = integer(body.khu_vuc_id, -1);
  if (body.tong_tien_ky_vong !== undefined) body.tong_tien_ky_vong = integer(body.tong_tien_ky_vong, -1);
  return body;
}

export function toApiRequest(path, raw, method = 'GET') {
  if (raw === null || raw === undefined || typeof raw !== 'object'
    || (typeof FormData !== 'undefined' && raw instanceof FormData)) return raw;
  const route = path.split('?')[0];
  if (/^\/admin\/categories\/\d+\/visibility$/.test(route)) {
    return { trang_thai: integer(raw.trang_thai, -1) };
  }
  if (/^\/admin\/promotions\/\d+\/status$/.test(route)) {
    return { trang_thai: integer(raw.trang_thai, -1) };
  }
  if (/^\/admin\/delivery-areas\/\d+\/status$/.test(route)) {
    return { ho_tro: integer(raw.ho_tro, -1) };
  }
  if (/^\/admin\/products\/\d+\/cross-sell$/.test(route)) {
    return {
      san_pham_ids: Array.isArray(raw.san_pham_ids)
        ? raw.san_pham_ids.map((id) => integer(id, -1))
        : [],
    };
  }
  if (/^\/admin\/categories(?:\/\d+)?$/.test(route)) return toCategoryRequest(raw);
  if (/^\/admin\/products(?:\/\d+)?$/.test(route)) return toProductRequest(raw);
  if (/^\/admin\/promotions(?:\/\d+)?$/.test(route)) return toPromotionRequest(raw);
  if (/^\/admin\/delivery-areas(?:\/\d+)?$/.test(route)) return toDeliveryAreaRequest(raw);
  if ((route === '/profile' && method === 'PUT') || (route === '/admin/me' && method === 'PUT')) {
    return toProfileRequest(raw);
  }
  if (route === '/checkout/preview') {
    return {
      hinh_thuc_nhan: raw.hinh_thuc_nhan,
      ...(raw.khu_vuc_id === undefined ? {} : { khu_vuc_id: integer(raw.khu_vuc_id, -1) }),
      ...(raw.kieu_gio_giao === undefined ? {} : { kieu_gio_giao: raw.kieu_gio_giao }),
    };
  }
  if (route === '/orders' && method === 'POST') return toOrderRequest(raw);
  if (route === '/shipping/quote') {
    return {
      khu_vuc_id: integer(raw.khu_vuc_id, -1),
      tien_hang_sau_giam: integer(raw.tien_hang_sau_giam, -1),
    };
  }
  if (route === '/cart/items') {
    return {
      san_pham_id: integer(raw.san_pham_id, -1),
      so_luong: integer(raw.so_luong, -1),
    };
  }
  if (/^\/cart\/items\/\d+$/.test(route)) return { so_luong: integer(raw.so_luong, -1) };
  return raw;
}
