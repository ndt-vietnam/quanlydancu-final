/* ============================================================
 * src/js/date-dmy.js - Chuyển mọi <input type="date"> sang định dạng dd/mm/yyyy
 * Vai trò : Trình duyệt hiển thị input date theo locale máy (có thể là mm/dd/yyyy). File này
 *           ép hiển thị dd/mm/yyyy theo thói quen Việt Nam. Được nạp ở các trang có form ngày.
 * Phụ thuộc: CSS các lớp .dmy-wrap, .dmy-block, .dmy-text, .dmy-btn, .dmy-native, .dmy-invalid;
 *            DOM API (MutationObserver, HTMLInputElement). Không phụ thuộc file JS khác.
 * Luồng chính:
 *   1. Quét mọi input[type=date] hiện có (scan) và theo dõi phần tử thêm động (MutationObserver).
 *   2. Với mỗi input: giữ input gốc (ẩn) làm nơi lưu giá trị ISO 'YYYY-MM-DD' để form/API
 *      không phải sửa; tạo thêm ô text dd/mm/yyyy + nút lịch 📅 cho người dùng nhập.
 *   3. Đồng bộ hai chiều giữa ô text (dd/mm/yyyy) và input gốc (YYYY-MM-DD).
 * ============================================================ */
(function () {
  'use strict';

  // ---------------- Hàm tiện ích chuyển đổi định dạng ----------------
  // Lấy getter/setter "value" gốc của HTMLInputElement. Cần vì bên dưới ta ghi đè thuộc tính
  // value trên từng input; dùng bộ gốc này để đọc/ghi giá trị thật mà không gây đệ quy.
  const valDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

  /**
   * Đổi 'YYYY-MM-DD' (chuẩn input date) sang 'dd/mm/yyyy'.
   * @param {string} iso Chuỗi ngày ISO.
   * @return {string} Chuỗi dd/mm/yyyy, hoặc '' nếu rỗng/sai định dạng.
   */
  function isoToDmy(iso) {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
    return `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}`;
  }

  /**
   * Đổi 'dd/mm/yyyy' sang 'YYYY-MM-DD' và kiểm tra ngày có thật hay không.
   * @param {string} dmy Chuỗi người dùng nhập.
   * @return {string|null} Chuỗi ISO, hoặc null nếu không hợp lệ.
   */
  function dmyToIso(dmy) {
    // Regex: đúng 2 số / 2 số / 4 số; nhóm 1=ngày, 2=tháng, 3=năm
    const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec((dmy || '').trim());
    if (!m) return null;
    const dd = +m[1], mm = +m[2], yyyy = +m[3];
    // Giới hạn khoảng năm và tháng/ngày hợp lý trước
    if (yyyy < 1900 || yyyy > 2100 || mm < 1 || mm > 12 || dd < 1 || dd > 31) return null;
    // Tạo Date rồi so lại: JS tự "tràn" ngày (31/02 -> 03/03) nên khác nghĩa là ngày không tồn tại
    const d = new Date(yyyy, mm - 1, dd);
    if (d.getFullYear() !== yyyy || d.getMonth() + 1 !== mm || d.getDate() !== dd) return null;
    return `${m[3]}-${m[2]}-${m[1]}`;
  }

  /**
   * Tự chèn dấu '/' khi gõ: chỉ giữ chữ số (tối đa 8) rồi chia dd/mm/yyyy.
   * @param {string} raw Nội dung ô text hiện tại.
   * @return {string} Chuỗi đã định dạng (có thể chưa đủ 10 ký tự).
   */
  function formatDigits(raw) {
    const d = raw.replace(/\D/g, '').slice(0, 8);
    if (d.length <= 2) return d;
    if (d.length <= 4) return `${d.slice(0, 2)}/${d.slice(2)}`;
    return `${d.slice(0, 2)}/${d.slice(2, 4)}/${d.slice(4)}`;
  }

  /**
   * Nâng cấp một input date: bọc trong span, thêm ô text dd/mm/yyyy và nút chọn lịch.
   * @param {HTMLInputElement} native Input type="date" gốc.
   */
  function enhance(native) {
    // Cờ data-dmy-init tránh xử lý trùng một input nhiều lần
    if (!native || native.dataset.dmyInit) return;
    native.dataset.dmyInit = '1';

    // ---------------- Dựng giao diện: wrapper + ô text + nút lịch ----------------
    const wrap = document.createElement('span');
    wrap.className = 'dmy-wrap';
    if (native.classList.contains('form-control') && !native.style.maxWidth && !native.style.width) {
      wrap.classList.add('dmy-block');
    }
    if (native.style.maxWidth) wrap.style.maxWidth = native.style.maxWidth;
    if (native.style.width) wrap.style.width = native.style.width;

    const text = document.createElement('input');
    text.type = 'text';
    text.className = (native.className || 'form-control') + ' dmy-text';
    text.placeholder = 'dd/mm/yyyy';
    text.maxLength = 10;
    text.inputMode = 'numeric';
    text.autocomplete = 'off';
    text.value = isoToDmy(valDesc.get.call(native));
    if (native.required) text.required = true;
    if (native.disabled) text.disabled = true;

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'dmy-btn';
    btn.title = 'Chọn ngày';
    btn.setAttribute('aria-label', 'Chọn ngày');
    btn.textContent = '📅';
    btn.disabled = native.disabled;

    native.parentNode.insertBefore(wrap, native);
    wrap.appendChild(text);
    wrap.appendChild(btn);
    wrap.appendChild(native);

    // Ẩn input gốc (đổi class, bỏ khỏi thứ tự Tab, ẩn với trình đọc màn hình) nhưng vẫn giữ trong form
    native.className = 'dmy-native';
    native.tabIndex = -1;
    native.setAttribute('aria-hidden', 'true');

    // ---------------- Ghi đè thuộc tính value của input gốc ----------------
    // Đồng bộ khi code JS gán native.value = 'YYYY-MM-DD' hoặc ''
    Object.defineProperty(native, 'value', {
      configurable: true,
      get() { return valDesc.get.call(native); },
      set(v) {
        valDesc.set.call(native, v ?? '');
        text.value = isoToDmy(valDesc.get.call(native));
        text.classList.remove('dmy-invalid');
      },
    });

    // ---------------- Người dùng gõ vào ô text ----------------
    // Mỗi lần gõ: tự định dạng; khi đủ & hợp lệ thì ghi ISO vào input gốc và phát sự kiện 'change'
    // để các script khác (lọc, tính toán...) phản ứng như với input date thật.
    text.addEventListener('input', () => {
      const formatted = formatDigits(text.value);
      if (text.value !== formatted) text.value = formatted;

      const cur = valDesc.get.call(native);
      if (formatted === '') {
        text.classList.remove('dmy-invalid');
        if (cur !== '') {
          valDesc.set.call(native, '');
          native.dispatchEvent(new Event('change', { bubbles: true }));
        }
        return;
      }
      const iso = dmyToIso(formatted);
      if (iso) {
        text.classList.remove('dmy-invalid');
        if (cur !== iso) {
          valDesc.set.call(native, iso);
          native.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }
    });

    // ---------------- Rời ô nhập: kiểm tra lần cuối ----------------
    // Sai định dạng/ngày không tồn tại -> đánh dấu lỗi (.dmy-invalid) và xóa giá trị gốc để không gửi ngày sai
    text.addEventListener('blur', () => {
      const v = text.value.trim();
      if (v === '') {
        text.classList.remove('dmy-invalid');
        valDesc.set.call(native, '');
        return;
      }
      const iso = dmyToIso(v);
      if (!iso) {
        text.classList.add('dmy-invalid');
        valDesc.set.call(native, '');
      } else {
        text.classList.remove('dmy-invalid');
      }
    });

    // ---------------- Phím Enter ----------------
    // Ô text không nằm trong form thì chuyển tiếp Enter sang input gốc (để script lọc/tìm kiếm bắt được)
    text.addEventListener('keydown', e => {
      if (e.key === 'Enter' && !text.form) {
        native.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
      }
    });

    // ---------------- Chọn ngày từ lịch gốc -> cập nhật ô text ----------------
    native.addEventListener('change', () => {
      text.value = isoToDmy(valDesc.get.call(native));
      text.classList.remove('dmy-invalid');
    });

    // ---------------- Nút 📅: mở bộ chọn lịch của trình duyệt ----------------
    btn.addEventListener('click', () => {
      try {
        // showPicker() là API mới; trình duyệt cũ dùng focus + click làm phương án dự phòng
        if (typeof native.showPicker === 'function') native.showPicker();
        else { native.focus(); native.click(); }
      } catch (e) {
        native.focus();
      }
    });
  }

  // ---------------- Quét DOM & khởi động ----------------
  /**
   * Nâng cấp root (nếu là input date) và mọi input date con của nó.
   * @param {Node} root Nút DOM cần quét.
   */
  function scan(root) {
    if (!root || root.nodeType !== 1) return;
    if (root.matches && root.matches('input[type="date"]')) enhance(root);
    if (root.querySelectorAll) root.querySelectorAll('input[type="date"]').forEach(enhance);
  }

  /** Quét lần đầu, rồi theo dõi nút DOM thêm sau (modal, form dựng bằng JS) để nâng cấp tiếp. */
  function start() {
    scan(document.body);
    new MutationObserver(muts => {
      muts.forEach(m => m.addedNodes.forEach(scan));
    }).observe(document.body, { childList: true, subtree: true });
  }

  // Chờ DOM sẵn sàng nếu script chạy sớm; ngược lại chạy ngay
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
