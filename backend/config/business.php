<?php
declare(strict_types=1);

$storeHotline = Env::get('STORE_HOTLINE', null);

return [
  'store' => [
    'name' => 'MON SMOKEE',
    'address' => '423 Quang Trung, Phường Phú Hải, TP. Đồng Hới',
    'phone' => \App\Services\StoreHotline::normalize($storeHotline),
    'lat' => null,
    'lng' => null,
    'open_time' => '07:00',
    'close_time' => '21:30',
    'open_days' => 'Thứ 2 đến Chủ nhật',
    'open_iso_weekdays' => [1, 2, 3, 4, 5, 6, 7],
    'province' => 'Quảng Bình',
    'district' => 'TP. Đồng Hới',
    'ward' => 'Phường Phú Hải',
    'click_collect_windows' => [
      ['open' => '07:00', 'close' => '12:00'],
      ['open' => '13:00', 'close' => '21:30'],
    ],
  ],
  'otp' => [
    'length' => 6,
    'ttl_seconds' => 300,
    'max_wrong_attempts' => 5,
    'resend_cooldown_seconds' => 60,
    'max_sends_per_hour' => 5,
  ],
  'password' => ['min_length' => 8],
  'password_change' => ['max_fail' => 5, 'lock_minutes' => 15],
  'password_reset_ticket' => ['ttl_seconds' => 600],
  'login' => ['max_fail' => 5, 'lock_minutes' => 15],
  'shipping' => [
    'cod_min_order' => 50000,
    'free_ship_min_order' => 150000,
    'free_ship_max_km' => 2.5,
    'fee_default' => 15000,
    'max_service_km' => 6.0,
    'fee_manual_max' => 100000,
    'delivery_min_order' => 50000,
  ],
  'click_collect' => ['auto_cancel_hours' => 48],
  'orders' => [
    'idempotency_ttl_seconds' => 600,
    'max_per_window' => 5,
    'rate_window_seconds' => 600,
  ],
  'delivery_window' => [
    'days_ahead' => 1,
    'max_duration_hours' => 3,
    'start_past_tolerance_seconds' => 120,
  ],
  'order_notifications' => [
    'customer_cancelled' => true,
    'store_cancelled' => true,
    'automatic_cancelled' => true,
    'confirmed' => true,
    'delivery_window_updated' => true,
    'completed' => false,
  ],
  'reviews' => [
    'max_create_per_window' => 5,
    'rate_window_seconds' => 900,
  ],
  'promotion' => [
    'friday_percent' => 10,
    'friday_product_count' => 10,
    'near_expiry_days' => 10,
    'near_expiry_percent' => 50,
    'friday_iso_weekday' => 5,
  ],
  'stock' => ['low_stock_threshold_default' => 10],
  'cart' => ['max_qty_per_line' => 99],
  'service_area' => ['province' => 'Quảng Bình', 'district' => 'TP. Đồng Hới'],
];