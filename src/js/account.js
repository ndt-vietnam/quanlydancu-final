/* ============================================================
 * src/js/account.js - Menu tài khoản trên header & Đổi mật khẩu
 * Vai trò : Script dùng chung cho layout (header/sidebar) của mọi trang sau khi đăng nhập.
 * Phụ thuộc: Các phần tử DOM theo id: btn-menu-toggle, sidebar-backdrop, header-user-menu,
 *            header-user-trigger, user-dropdown, modal-change-pwd (data-api = URL API đổi mật khẩu),
 *            form-change-pwd, pwd-old/pwd-new/pwd-confirm, pwd-msg, pwd-submit; CSS .sidebar-collapsed,
 *            .sidebar-mobile-open, .open. Gọi API bằng fetch (JSON).
 * Luồng chính:
 *   1. Thu gọn/mở sidebar (nhớ trạng thái bằng localStorage trên máy tính, overlay trên di động).
 *   2. Mở/đóng dropdown người dùng trên header.
 *   3. Modal đổi mật khẩu: kiểm tra phía client -> POST JSON tới API -> hiển thị kết quả.
 * ============================================================ */
(function () {
  'use strict';

  // ---------------- Nút thu gọn / mở menu sidebar ----------------
  const toggleBtn = document.getElementById('btn-menu-toggle');
  const backdrop = document.getElementById('sidebar-backdrop');
  // Màn hình <= 900px coi là di động: sidebar dạng trượt (overlay) thay vì thu gọn
  const isMobile = () => window.innerWidth <= 900;

  if (toggleBtn) {
    // Khôi phục trạng thái thu gọn đã lưu (chỉ áp dụng trên máy tính)
    if (!isMobile() && localStorage.getItem('sidebar_collapsed') === '1') {
      document.body.classList.add('sidebar-collapsed');
    }

    toggleBtn.addEventListener('click', () => {
      if (isMobile()) {
        document.body.classList.toggle('sidebar-mobile-open');
      } else {
        const collapsed = document.body.classList.toggle('sidebar-collapsed');
        // Lưu lại để lần tải trang sau giữ nguyên lựa chọn
        localStorage.setItem('sidebar_collapsed', collapsed ? '1' : '0');
      }
    });

    // Bấm vào nền mờ, nhấn Escape hoặc phóng to màn hình -> đóng sidebar di động
    if (backdrop) {
      backdrop.addEventListener('click', () => {
        document.body.classList.remove('sidebar-mobile-open');
      });
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        document.body.classList.remove('sidebar-mobile-open');
      }
    });

    window.addEventListener('resize', () => {
      if (!isMobile()) {
        document.body.classList.remove('sidebar-mobile-open');
      }
    });
  }

  // ---------------- Dropdown người dùng trên header ----------------
  const menu = document.getElementById('header-user-menu');
  const trigger = document.getElementById('header-user-trigger');
  const dropdown = document.getElementById('user-dropdown');

  if (menu && trigger && dropdown) {
    // Mở/đóng dropdown và đồng bộ class 'open' + thuộc tính aria-expanded (trợ năng)
    const setOpen = (open) => {
      dropdown.hidden = !open;
      menu.classList.toggle('open', open);
      trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    trigger.addEventListener('click', (e) => {
      // stopPropagation để click này không bị listener "click ngoài menu" bên dưới đóng ngay
      e.stopPropagation();
      setOpen(dropdown.hidden);
    });

    // Hỗ trợ bàn phím: Enter/Space mở menu
    trigger.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        setOpen(dropdown.hidden);
      }
    });

    // Click ra ngoài menu hoặc nhấn Escape -> đóng
    document.addEventListener('click', (e) => {
      if (!menu.contains(e.target)) setOpen(false);
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') setOpen(false);
    });
  }

  // ---------------- Modal Đổi mật khẩu ----------------
  const openBtn = document.getElementById('btn-open-change-pwd');
  const modal = document.getElementById('modal-change-pwd');
  const form = document.getElementById('form-change-pwd');
  const msgEl = document.getElementById('pwd-msg');
  const submitBtn = document.getElementById('pwd-submit');

  // Trang không có modal đổi mật khẩu (vd. trang đăng nhập) -> dừng tại đây
  if (!openBtn || !modal || !form) return;

  /**
   * Hiển thị/ẩn thông báo trong modal.
   * @param {string} text Nội dung; rỗng = ẩn.
   * @param {string} type 'error' | 'success' (thành lớp CSS bổ sung).
   */
  const showMsg = (text, type) => {
    if (!text) {
      msgEl.hidden = true;
      msgEl.textContent = '';
      msgEl.className = 'pwd-alert';
      return;
    }
    msgEl.hidden = false;
    msgEl.textContent = text;
    msgEl.className = 'pwd-alert ' + type;
  };

  // Mở modal: đóng dropdown, xóa dữ liệu cũ, focus vào ô mật khẩu cũ
  const openModal = () => {
    if (dropdown) {
      dropdown.hidden = true;
      menu.classList.remove('open');
      trigger.setAttribute('aria-expanded', 'false');
    }
    form.reset();
    showMsg('', '');
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
    const oldInput = document.getElementById('pwd-old');
    if (oldInput) oldInput.focus();
  };

  // Đóng modal (giữ nguyên nội dung form; openModal sẽ reset lần sau)
  const closeModal = () => {
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
  };

  openBtn.addEventListener('click', openModal);

  // Các cách đóng: nút có data-close-pwd, click lên nền modal, phím Escape
  modal.querySelectorAll('[data-close-pwd]').forEach((btn) => {
    btn.addEventListener('click', closeModal);
  });

  modal.addEventListener('click', (e) => {
    if (e.target === modal) closeModal();
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modal.classList.contains('open')) {
      closeModal();
    }
  });

  // ---------------- Gửi form đổi mật khẩu ----------------
  // Client chỉ kiểm tra cơ bản (đủ trường, khớp nhau); quy tắc độ mạnh/mật khẩu cũ đúng do server quyết định.
  form.addEventListener('submit', async (e) => {
    e.preventDefault(); // chặn submit truyền thống, dùng fetch
    showMsg('', '');

    const old_password = document.getElementById('pwd-old').value;
    const new_password = document.getElementById('pwd-new').value;
    const confirm_password = document.getElementById('pwd-confirm').value;

    if (!old_password || !new_password || !confirm_password) {
      showMsg('Vui lòng nhập đầy đủ mật khẩu cũ, mật khẩu mới và nhập lại mật khẩu mới.', 'error');
      return;
    }
    if (new_password !== confirm_password) {
      showMsg('Nhập lại mật khẩu mới không khớp.', 'error');
      return;
    }

    // Khóa nút trong lúc chờ để tránh bấm gửi nhiều lần
    submitBtn.disabled = true;
    submitBtn.textContent = 'Đang xử lý...';
    try {
      // URL API lấy từ thuộc tính data-api của modal (tránh hard-code đường dẫn)
      const res = await fetch(modal.dataset.api, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ old_password, new_password, confirm_password }),
      });
      const json = await res.json(); // API trả { success, message }
      if (!json.success) {
        showMsg(json.message || 'Đổi mật khẩu thất bại.', 'error');
        return;
      }
      showMsg(json.message || 'Đổi mật khẩu thành công.', 'success');
      form.reset();
      setTimeout(closeModal, 1200); // để người dùng kịp đọc thông báo rồi tự đóng
    } catch (err) {
      showMsg('Không thể kết nối máy chủ. Vui lòng thử lại.', 'error');
    } finally {
      // Luôn mở lại nút dù thành công hay lỗi
      submitBtn.disabled = false;
      submitBtn.textContent = 'Xác nhận';
    }
  });
})();
