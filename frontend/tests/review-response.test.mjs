import assert from 'node:assert/strict';
import { fromApiResponse } from '../assets/js/core/adapters.js';

const response = {
  reviews: [{
    id: 1,
    ten_hien_thi: 'M***',
    so_sao: 5,
    binh_luan: '[nội dung đã ẩn]',
    ngay_tao: '2026-12-06 09:00:00',
  }],
  summary: {
    diem_trung_binh: 5,
    tong_so: 1,
    so_luong_theo_sao: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 1 },
  },
  pagination: { page: 1, per_page: 10, total: 1, total_pages: 1 },
};

const populated = fromApiResponse('/products/33/reviews?page=1&per_page=10', response);
assert.deepEqual(populated.reviews, response.reviews);
assert.equal(populated.summary.diem_trung_binh, 5);
assert.equal(populated.summary.tong_so, 1);
assert.deepEqual(populated.summary.so_luong_theo_sao, { 1: 0, 2: 0, 3: 0, 4: 0, 5: 1 });
assert.deepEqual(populated.pagination, {
  page: 1,
  per_page: 10,
  total: 1,
  total_pages: 1,
  has_more: false,
});

const empty = fromApiResponse('/products/44/reviews', {
  reviews: [],
  summary: { diem_trung_binh: null, tong_so: 0, so_luong_theo_sao: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 } },
  pagination: { page: 1, per_page: 10, total: 0, total_pages: 0 },
});
assert.deepEqual(empty.reviews, []);
assert.equal(empty.summary.diem_trung_binh, null);
assert.equal(empty.summary.tong_so, 0);
assert.deepEqual(empty.summary.so_luong_theo_sao, { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 });

const missing = fromApiResponse('/products/45/reviews', {
  reviews: [null, { ten_hien_thi: null, so_sao: 'invalid', binh_luan: null, ngay_tao: null }],
  summary: null,
});
assert.deepEqual(missing.reviews, [
  { id: 0, ten_hien_thi: '', so_sao: 0, binh_luan: '', ngay_tao: '' },
  { id: 0, ten_hien_thi: '', so_sao: 0, binh_luan: '', ngay_tao: '' },
]);
assert.deepEqual(missing.summary, {
  diem_trung_binh: null,
  tong_so: 0,
  so_luong_theo_sao: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 },
});
assert.deepEqual(missing.pagination, {
  page: 1,
  per_page: 2,
  total: 2,
  total_pages: 1,
  has_more: false,
});

const createdReview = { review: { id: 2, so_sao: 4, binh_luan: 'Test' } };
assert.deepEqual(fromApiResponse('/products/33/reviews', createdReview, 'POST'), createdReview);

console.log('review-response.test.mjs: all assertions passed');
