import { api, ApiError } from './api.js';

const CLIENT_AUTH_KEYS = [
  'ms_mock_me',
  'ms_mock_adminAuth',
  'ms_mock_adminPending',
  'ms_mock_adminPendingAt',
  'ms_mock_adminWrong',
];

export async function logout(endpoint, destination) {
  let notice = '';
  try {
    await api.post(endpoint);
  } catch (error) {
    notice = error instanceof ApiError
      ? error.message
      : 'Không thể xác nhận đăng xuất với máy chủ. Trạng thái đăng nhập phía trình duyệt đã được xóa.';
  } finally {
    let cleanupFailed = false;
    CLIENT_AUTH_KEYS.forEach((key) => {
      try {
        localStorage.removeItem(key);
      } catch (error) {
        cleanupFailed = true;
        console.error('Không thể xóa trạng thái xác thực cục bộ:', error);
      }
    });
    if (cleanupFailed) notice ||= 'Không thể xóa toàn bộ trạng thái xác thực cục bộ trên trình duyệt.';
    document.documentElement.dataset.auth = 'out';
    try {
      if (notice) sessionStorage.setItem('ms_logout_notice', notice);
      else sessionStorage.removeItem('ms_logout_notice');
    } catch (error) {
      console.error('Không thể lưu thông báo đăng xuất:', error);
    }
    const loginUrl = new URL(destination, location.href);
    loginUrl.searchParams.set('logged_out', '1');
    location.replace(loginUrl.href);
  }
}

export function consumeLogoutNotice() {
  try {
    const notice = sessionStorage.getItem('ms_logout_notice');
    sessionStorage.removeItem('ms_logout_notice');
    return notice || '';
  } catch (error) {
    console.error('Không thể đọc thông báo đăng xuất:', error);
    return '';
  }
}
