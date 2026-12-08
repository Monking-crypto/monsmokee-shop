export function buildCheckoutOrderPayload({
  fulfillment,
  name,
  phone,
  paymentMethod,
  note,
  expectedTotal,
  address,
  areaId,
  deliveryPreference,
  appointment,
}) {
  const payload = {
    hinh_thuc_nhan: fulfillment,
    ten_nguoi_nhan: name,
    so_dien_thoai: phone,
    phuong_thuc_thanh_toan: paymentMethod,
    ghi_chu: note,
    tong_tien_ky_vong: expectedTotal,
  };
  if (fulfillment === 'GIAO_HANG') {
    payload.dia_chi = address;
    payload.khu_vuc_id = areaId;
    payload.kieu_gio_giao = deliveryPreference;
  } else {
    payload.lich_hen = appointment;
  }
  return payload;
}
