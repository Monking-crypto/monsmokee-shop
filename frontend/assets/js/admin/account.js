// account.js - hiển thị thông tin Admin từ phiên hiện tại
import { api, ApiError } from '../core/api.js';
import { escapeHtml, qs, setBusy, toast } from '../core/ui.js';
import { labelOf, USER_ROLE_LABELS } from '../core/constants.js';

const root = qs('#admin-page-content');

function showFormErrors(form, errors) {
  form.querySelectorAll('.admin-field small').forEach((small) => { small.textContent = ''; });
  if (!errors) return false;
  let shown = false;
  Object.entries(errors).forEach(([field, message]) => {
    const input = form.elements[field];
    if (!input) return;
    const small = input.closest('.admin-field')?.querySelector('small');
    if (small) {
      small.textContent = String(message);
      shown = true;
    }
  });
  return shown;
}

function bindProfileForm() {
  const form = qs('#account-profile-form');
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    showFormErrors(form, null);
    const submit = qs('#account-profile-submit');
    setBusy(submit, true);
    try {
      const data = await api.put('/admin/me', {
        ho_ten: form.elements.ho_ten.value.trim(),
        email: form.elements.email.value.trim(),
        so_dien_thoai: form.elements.so_dien_thoai.value.trim(),
      });
      if (data?.user) {
        form.elements.ho_ten.value = data.user.ho_ten || '';
        form.elements.email.value = data.user.email || '';
        form.elements.so_dien_thoai.value = data.user.so_dien_thoai || '';
        window.dispatchEvent(new CustomEvent('ms:admin-profile-updated', {
          detail: { ho_ten: data.user.ho_ten || '' },
        }));
      }
      toast('Đã lưu thông tin tài khoản');
    } catch (error) {
      if (error instanceof ApiError && [404, 405].includes(error.status)) {
        toast('Tính năng này chưa được backend hỗ trợ.', 'info');
        return;
      }
      showFormErrors(form, error instanceof ApiError ? error.errors : null);
      toast(error?.message || 'Không thể lưu thông tin tài khoản', 'error');
    } finally {
      setBusy(submit, false);
    }
  });
}

function bindPasswordForm() {
  const form = qs('#account-password-form');
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    showFormErrors(form, null);
    const submit = qs('#account-password-submit');
    const currentPassword = form.elements.mat_khau_hien_tai.value;
    const newPassword = form.elements.mat_khau_moi.value;
    const confirmation = form.elements.xac_nhan_mat_khau_moi.value;
    const validationErrors = {};
    if (!currentPassword) validationErrors.mat_khau_hien_tai = 'Vui lòng nhập mật khẩu hiện tại.';
    if (!newPassword) {
      validationErrors.mat_khau_moi = 'Vui lòng nhập mật khẩu mới.';
    } else if (!/^(?=.*[a-z])(?=.*\d).{8,}$/.test(newPassword)) {
      validationErrors.mat_khau_moi = 'Mật khẩu mới cần ít nhất 8 ký tự, gồm chữ thường và số.';
    } else if (newPassword === currentPassword) {
      validationErrors.mat_khau_moi = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
    }
    if (!confirmation) {
      validationErrors.xac_nhan_mat_khau_moi = 'Vui lòng xác nhận mật khẩu mới.';
    } else if (newPassword !== confirmation) {
      validationErrors.xac_nhan_mat_khau_moi = 'Xác nhận mật khẩu mới không khớp.';
    }
    const invalidField = Object.keys(validationErrors)[0];
    if (invalidField) {
      showFormErrors(form, validationErrors);
      form.elements[invalidField].focus();
      return;
    }
    setBusy(submit, true);
    try {
      await api.patch('/admin/me/password', {
        mat_khau_hien_tai: currentPassword,
        mat_khau_moi: newPassword,
        xac_nhan_mat_khau_moi: confirmation,
      });
      form.reset();
      toast('Đã đổi mật khẩu thành công');
    } catch (error) {
      if (error instanceof ApiError && [404, 405].includes(error.status)) {
        toast('Tính năng này chưa được backend hỗ trợ.', 'info');
        return;
      }
      const fieldErrorShown = showFormErrors(form, error instanceof ApiError ? error.errors : null);
      if (!(error instanceof ApiError && error.status === 422 && fieldErrorShown)) {
        toast(error?.message || 'Không thể đổi mật khẩu', 'error');
      }
    } finally {
      setBusy(submit, false);
    }
  });
}

async function loadAccount() {
  root.innerHTML = `<div class="admin-breadcrumb">Quản trị <span>/</span> Tài khoản</div>
    <div class="admin-account-grid"><section class="admin-panel"><h2>Thông tin tài khoản</h2>
      <div class="admin-table-skeleton" aria-label="Đang tải thông tin tài khoản"></div>
    </section></div>`;
  try {
    const data = await api.get('/admin/me');
    const user = data?.user;
    if (!user || typeof user !== 'object') throw new Error('Máy chủ không trả về thông tin tài khoản hợp lệ.');
    root.innerHTML = `<div class="admin-breadcrumb">Quản trị <span>/</span> Tài khoản</div>
      <div class="admin-account-grid">
        <section class="admin-panel">
          <h2>Thông tin tài khoản</h2>
          <form id="account-profile-form" class="admin-account-password">
            <label class="admin-field" for="account-name">Họ tên
              <input id="account-name" name="ho_ten" value="${escapeHtml(user.ho_ten || '')}" autocomplete="name" required maxlength="100">
              <small></small>
            </label>
            <label class="admin-field" for="account-email">Email
              <input id="account-email" name="email" type="email" value="${escapeHtml(user.email || '')}" autocomplete="email" required maxlength="150">
              <small></small>
            </label>
            <label class="admin-field" for="account-phone">Số điện thoại
              <input id="account-phone" name="so_dien_thoai" value="${escapeHtml(user.so_dien_thoai || '')}" autocomplete="tel" inputmode="numeric" pattern="0[0-9]{9}" minlength="10" maxlength="10" title="Số điện thoại phải có 10 chữ số và bắt đầu bằng 0" required>
              <small></small>
            </label>
            <div class="admin-field"><span>Vai trò</span><strong>${escapeHtml(labelOf(USER_ROLE_LABELS, user.vai_tro))}</strong></div>
            <button id="account-profile-submit" class="ms-btn ms-btn--green" type="submit">Lưu thông tin</button>
          </form>
        </section>
        <section class="admin-panel">
          <h2>Đổi mật khẩu</h2>
          <form id="account-password-form" class="admin-account-password" novalidate>
            <label class="admin-field" for="account-old-password">Mật khẩu hiện tại
              <input id="account-old-password" name="mat_khau_hien_tai" type="password" autocomplete="current-password" required>
              <small></small>
            </label>
            <label class="admin-field" for="account-new-password">Mật khẩu mới
              <input id="account-new-password" name="mat_khau_moi" type="password" autocomplete="new-password" minlength="8" required>
              <small></small>
            </label>
            <label class="admin-field" for="account-confirm-password">Nhập lại mật khẩu mới
              <input id="account-confirm-password" name="xac_nhan_mat_khau_moi" type="password" autocomplete="new-password" required>
              <small></small>
            </label>
            <p class="admin-muted">Mật khẩu mới phải có ít nhất 8 ký tự, gồm chữ thường và chữ số.</p>
            <button id="account-password-submit" class="ms-btn ms-btn--green" type="submit">Cập nhật mật khẩu</button>
          </form>
        </section>
      </div>`;
    bindProfileForm();
    bindPasswordForm();
  } catch (error) {
    root.innerHTML = `<div class="ms-state"><strong>Không tải được thông tin tài khoản</strong>${escapeHtml(error.message)}<div class="mt-3"><button id="account-retry" class="ms-btn ms-btn--green" type="button">Thử lại</button></div></div>`;
    qs('#account-retry').addEventListener('click', loadAccount);
  }
}

await loadAccount();
