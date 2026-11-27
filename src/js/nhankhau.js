/* ============================================================
 * src/js/nhankhau.js - Giao diện quản lý Hộ gia đình & Nhân khẩu
 * Vai trò : Điều khiển toàn bộ UI phía client cho module Hộ & Nhân khẩu
 *           (tìm kiếm, phân trang, mở rộng xem thành viên, modal thêm/sửa/xóa
 *           nhân khẩu, tạo/tách/sửa/xóa hộ, xuất Excel).
 * Phụ thuộc: window.NK_CFG = { ap, xa, tinh } do trang PHP xuất ra;
 *            endpoint ../api/nhan_khau.php và ../api/export.php.
 * Luồng chính: Khởi tạo tiện ích & component form -> gắn sự kiện bộ lọc/nút
 *              chức năng -> gọi loadList(1) tải danh sách -> thao tác qua
 *              modal gọi API và đồng bộ lại bảng.
 * ============================================================ */
(function () {
  'use strict';

  // ---------------- Cấu hình & danh mục cố định ----------------
  const API = '../api/nhan_khau.php';
  // Cấu hình địa bàn (ấp, xã, tỉnh) của cán bộ đang đăng nhập để điền mặc định
  const CFG = window.NK_CFG;
  // Bộ đếm sinh hậu tố tên radio group duy nhất, tránh trùng khi mở nhiều AddressField
  let uid = 0;

  // Danh sách gợi ý mối quan hệ với chủ hộ (chọn "Khác" để nhập tự do)
  const REL = ['Chủ hộ', 'Ông', 'Bà', 'Cha', 'Mẹ', 'Vợ', 'Chồng', 'Con', 'Cháu', 'Anh', 'Chị', 'Em', 'Khác'];
  // Ánh xạ mã loại cư trú trong DB sang nhãn hiển thị tiếng Việt
  const CU_TRU = { thuong_tru: 'Thường trú', tam_tru: 'Tạm trú', khai_bao: 'Khai báo' };
  // Ánh xạ mã loại nhà ở trong DB sang nhãn hiển thị tiếng Việt
  const LOAI_NHA = { nha_thue: 'Nhà thuê', nha_tro: 'Nhà trọ/Khách sạn', nha_hop_phap: 'Nhà hợp pháp', khac: 'Khác' };
  // Danh sách quốc gia dùng cho lựa chọn địa chỉ "Nước ngoài" (chuyển đến / đi / thường trú)
  const COUNTRIES = ['Hoa Kỳ', 'Trung Quốc', 'Nhật Bản', 'Hàn Quốc', 'Đài Loan', 'Hồng Kông', 'Singapore', 'Malaysia', 'Thái Lan',
    'Campuchia', 'Lào', 'Indonesia', 'Philippines', 'Myanmar', 'Ấn Độ', 'Úc', 'New Zealand', 'Canada', 'Vương quốc Anh', 'Pháp',
    'Đức', 'Ý', 'Tây Ban Nha', 'Hà Lan', 'Bỉ', 'Thụy Sĩ', 'Thụy Điển', 'Na Uy', 'Đan Mạch', 'Phần Lan', 'Nga', 'Ba Lan',
    'Séc', 'Ukraina', 'Thổ Nhĩ Kỳ', 'Các Tiểu vương quốc Ả Rập Thống nhất', 'Ả Rập Xê Út', 'Qatar', 'Israel', 'Ai Cập',
    'Nam Phi', 'Brazil', 'Argentina', 'Mexico', 'Chile', 'Cuba', 'Brunei', 'Đông Timor', 'Mông Cổ', 'Bangladesh', 'Pakistan',
    'Nepal', 'Sri Lanka', 'Ireland', 'Áo', 'Bồ Đào Nha', 'Hy Lạp', 'Hungary', 'Romania', 'Bulgaria', 'Quốc gia khác'];

  // ---------------- Tiện ích chung ----------------
  /**
   * Escape các ký tự HTML đặc biệt để chống XSS khi chèn dữ liệu động vào innerHTML.
   * @param {*} s Chuỗi hoặc giá trị cần escape.
   * @return {string} Chuỗi đã an toàn để hiển thị trong HTML.
   */
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  /**
   * Truy vấn 1 phần tử DOM đầu tiên khớp selector trong phạm vi root.
   * @param {string} sel CSS selector.
   * @param {ParentNode} [root=document] Phần tử gốc để tìm kiếm.
   * @return {Element|null}
   */
  const $ = (sel, root = document) => root.querySelector(sel);

  /**
   * Truy vấn toàn bộ phần tử DOM khớp selector và chuyển sang Array chuẩn.
   * @param {string} sel CSS selector.
   * @param {ParentNode} [root=document] Phần tử gốc để tìm kiếm.
   * @return {Element[]}
   */
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  /**
   * Trả về ngày hiện tại dạng YYYY-MM-DD theo giờ địa phương (dùng cho input type="date").
   * Không dùng toISOString() vì lệch múi giờ UTC so với Việt Nam (+07:00).
   * @return {string}
   */
  const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

  /**
   * Định dạng chuỗi ngày YYYY-MM-DD (từ CSDL) sang DD/MM/YYYY để hiển thị.
   * @param {string} s Chuỗi ngày ISO (YYYY-MM-DD...).
   * @return {string} Chuỗi DD/MM/YYYY hoặc rỗng nếu không hợp lệ.
   */
  const fmtDate = s => (s && /^\d{4}-\d{2}-\d{2}/.test(s)) ? `${s.slice(8, 10)}/${s.slice(5, 7)}/${s.slice(0, 4)}` : '';

  /**
   * Tạo hàm debounce: chỉ thực thi fn sau khi ngừng gọi liên tục trong ms mili-giây.
   * Dùng cho ô tìm kiếm nhanh để giảm số lượng request lên máy chủ.
   * @param {Function} fn Hàm cần trì hoãn.
   * @param {number} ms Thời gian chờ (mili-giây).
   * @return {Function}
   */
  const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

  /**
   * Tạo DOM element từ chuỗi HTML thông qua thẻ <template>.
   * Dùng <template> thay vì div để parse đúng cả các thẻ đặc biệt như <tr>, <td>.
   * @param {string} html Chuỗi HTML có đúng 1 phần tử gốc.
   * @return {Element}
   */
  function el(html) { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstElementChild; }

  /**
   * Gọi API JSON tới ../api/nhan_khau.php.
   * Tự động chọn GET (khi không có body) hoặc POST JSON (khi có body).
   * @param {string} action Tên hành động API (tham số query action).
   * @param {Object} [options] Tham số tùy chọn: params (query string), body (payload JSON).
   * @return {Promise<Object>} Đối tượng JSON phản hồi khi json.success === true.
   * @throws {Error} Khi phản hồi không phải JSON hợp lệ hoặc API trả success = false.
   */
  async function api(action, { params = {}, body = null } = {}) {
    const qs = new URLSearchParams({ action, ...params }).toString();
    const opt = body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {};
    const res = await fetch(`${API}?${qs}`, opt);
    let json;
    try { json = await res.json(); } catch (e) { throw new Error('Máy chủ trả về dữ liệu không hợp lệ.'); }
    if (!json.success) throw new Error(json.message || 'Có lỗi xảy ra.');
    return json;
  }

  /**
   * Hiển thị thông báo nổi (toast) ở góc màn hình và tự ẩn sau 3.2 giây.
   * @param {string} msg Nội dung thông báo.
   * @param {boolean} [ok=true] true = thành công (xanh), false = lỗi (đỏ).
   */
  function toast(msg, ok = true) {
    const t = el(`<div class="nk-toast ${ok ? 'ok' : 'err'}">${esc(msg)}</div>`);
    document.body.appendChild(t);
    // Trì hoãn 10ms để trình duyệt kịp render trạng thái ban đầu trước khi kích hoạt transition
    setTimeout(() => t.classList.add('show'), 10);
    setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 300); }, 3200);
  }

  /**
   * Mở hộp thoại modal dùng chung cho mọi chức năng thêm/sửa/xóa/tách hộ.
   * Hỗ trợ nút bất đồng bộ: tự khóa nút khi đang xử lý để chống bấm đúp và bắt lỗi hiển thị.
   * @param {Object} options Cấu hình: title, body (HTML string hoặc Element), buttons, size ('lg'|'xl'|'').
   * @return {{root: Element, bodyEl: Element, close: Function, setError: Function, setButtons: Function}}
   */
  function openModal({ title, body, buttons = [], size = '' }) {
    const root = el(`<div class="nk-modal open"><div class="nk-modal-box ${size}">
      <div class="nk-modal-head"><span>${esc(title)}</span><button type="button" class="nk-x" aria-label="Đóng">&times;</button></div>
      <div class="nk-modal-error" hidden></div>
      <div class="nk-modal-body"></div>
      <div class="nk-modal-foot"></div></div></div>`);
    const bodyEl = $('.nk-modal-body', root);
    typeof body === 'string' ? bodyEl.innerHTML = body : bodyEl.appendChild(body);
    const errEl = $('.nk-modal-error', root);
    const m = {
      root, bodyEl,
      close() { root.remove(); },
      // Hiển thị lỗi đầu modal và cuộn lên để người dùng nhìn thấy ngay
      setError(msg) { errEl.hidden = !msg; errEl.textContent = msg || ''; if (msg) root.querySelector('.nk-modal-box').scrollTop = 0; if (msg) errEl.scrollIntoView({ block: 'nearest' }); },
      // Gắn danh sách nút chân modal; mỗi nút có { label, cls, onClick(modal) }
      setButtons(bs) {
        const foot = $('.nk-modal-foot', root); foot.innerHTML = '';
        bs.forEach(b => {
          const btn = el(`<button type="button" class="btn ${b.cls || 'btn-outline'}">${esc(b.label)}</button>`);
          btn.addEventListener('click', async () => {
            m.setError('');
            btn.disabled = true;
            try { await b.onClick(m); } catch (e) { m.setError(e.message); } finally { btn.disabled = false; }
          });
          foot.appendChild(btn);
        });
      },
    };
    $('.nk-x', root).addEventListener('click', () => m.close());
    m.setButtons(buttons.length ? buttons : [{ label: 'Đóng', onClick: mm => mm.close() }]);
    document.body.appendChild(root);
    return m;
  }

  // ---------------- Thành phần: Địa chỉ (trong nước / nước ngoài / sinh đẻ) ----------------
  /**
   * Component nhập địa chỉ có cấu trúc chuẩn JSON cho backend.
   * Hỗ trợ 3 chế độ: "sinh" (chỉ dùng cho trường "Từ đâu đến"), "trong_nuoc", "nuoc_ngoai".
   * @param {Object} [options]
   * @param {boolean} [options.allowSinh=false] Có hiển thị tùy chọn "Sinh đẻ" hay không.
   * @return {{el: Element, getValue: Function, setValue: Function}}
   */
  function AddressField({ allowSinh = false } = {}) {
    // Tạo tên radio group riêng biệt theo uid để nhiều AddressField không xung đột nhau
    const n = ++uid;
    const root = el(`<div class="addr">
      <div class="addr-modes">
        ${allowSinh ? `<label class="chip"><input type="radio" name="am${n}" value="sinh"> Sinh đẻ</label>` : ''}
        <label class="chip"><input type="radio" name="am${n}" value="trong_nuoc"> Địa chỉ trong nước</label>
        <label class="chip"><input type="radio" name="am${n}" value="nuoc_ngoai"> Nước ngoài</label>
      </div>
      <div class="addr-vn form-grid col-3">
        <div class="form-group"><label class="form-label">Địa chỉ chi tiết</label><input class="form-control" data-f="chi_tiet" placeholder="Số nhà, đường, ấp..."></div>
        <div class="form-group"><label class="form-label">Xã/Phường</label><input class="form-control" data-f="xa"></div>
        <div class="form-group"><label class="form-label">Tỉnh/Thành phố</label><input class="form-control" data-f="tinh"></div>
      </div>
      <div class="addr-fr form-grid">
        <div class="form-group"><label class="form-label">Quốc gia</label>
          <select class="form-control" data-f="quoc_gia"><option value="">-- Chọn quốc gia --</option>${COUNTRIES.map(c => `<option>${esc(c)}</option>`).join('')}</select></div>
        <div class="form-group"><label class="form-label">Chi tiết</label><input class="form-control" data-f="chi_tiet_fr" placeholder="Ví dụ: New York"></div>
      </div></div>`);
    const radios = $$('input[type=radio]', root);
    const vn = $('.addr-vn', root), fr = $('.addr-fr', root);
    const mode = () => (radios.find(r => r.checked) || {}).value || '';
    // Ẩn/hiện khối nhập liệu tương ứng với loại địa chỉ đang chọn
    const refresh = () => { vn.hidden = mode() !== 'trong_nuoc'; fr.hidden = mode() !== 'nuoc_ngoai'; };
    radios.forEach(r => r.addEventListener('change', refresh));
    const f = k => $(`[data-f=${k}]`, root);
    const api_ = {
      el: root,
      /** Đóng gói giá trị địa chỉ thành object chuẩn gửi lên API (khớp định dạng JSON backend). */
      getValue() {
        const m = mode();
        if (m === 'sinh') return { loai: 'sinh' };
        if (m === 'trong_nuoc') return { loai: m, chi_tiet: f('chi_tiet').value, xa: f('xa').value, tinh: f('tinh').value };
        if (m === 'nuoc_ngoai') return { loai: m, quoc_gia: f('quoc_gia').value, chi_tiet: f('chi_tiet_fr').value };
        return null;
      },
      /** Nạp dữ liệu địa chỉ đã lưu lên form; mặc định chọn "sinh" (nếu cho phép) hoặc "trong_nuoc". */
      setValue(v) {
        v = v || {};
        const m = v.loai ? v.loai : (allowSinh ? 'sinh' : 'trong_nuoc');
        radios.forEach(r => r.checked = r.value === m);
        if (m === 'trong_nuoc') { f('chi_tiet').value = v.chi_tiet || ''; f('xa').value = v.xa || ''; f('tinh').value = v.tinh || ''; }
        if (m === 'nuoc_ngoai') { f('quoc_gia').value = v.quoc_gia || ''; f('chi_tiet_fr').value = v.chi_tiet || ''; }
        refresh();
      },
    };
    api_.setValue(null);
    return api_;
  }

  // ---------------- Thành phần: Mối quan hệ với chủ hộ (live search) ----------------
  /**
   * Ô chọn mối quan hệ với chủ hộ có gợi ý lọc theo từ khóa.
   * Nếu chọn "Khác" sẽ hiện thêm ô nhập chi tiết bắt buộc.
   * @param {string} [initial=''] Giá trị mối quan hệ ban đầu.
   * @return {{el: Element, getValue: Function, setValue: Function}}
   */
  function RelationField(initial = '') {
    const root = el(`<div class="rel">
      <input class="form-control" placeholder="Gõ để tìm: ông, bà, vợ, con..." autocomplete="off">
      <div class="rel-list" hidden></div>
      <input class="form-control rel-extra" placeholder="Ghi rõ mối quan hệ" hidden></div>`);
    const input = root.children[0], list = root.children[1], extra = root.children[2];
    const norm = s => s.trim().toLowerCase();
    // Lọc danh sách gợi ý REL theo chuỗi người dùng đang gõ
    const render = () => {
      const q = norm(input.value);
      const items = REL.filter(r => !q || norm(r).includes(q));
      list.innerHTML = items.map(r => `<div class="rel-item" data-v="${esc(r)}">${esc(r)}</div>`).join('');
      list.hidden = !items.length;
    };
    const syncExtra = () => { extra.hidden = norm(input.value) !== 'khác'; };
    input.addEventListener('focus', render);
    input.addEventListener('input', () => { render(); syncExtra(); });
    // Trì hoãn ẩn dropdown 150ms để thao tác chọn item kịp xử lý trước khi đóng
    input.addEventListener('blur', () => setTimeout(() => { list.hidden = true; }, 150));
    // Dùng mousedown thay vì click vì mousedown chạy trước blur của input
    list.addEventListener('mousedown', e => {
      const it = e.target.closest('.rel-item');
      if (!it) return;
      input.value = it.dataset.v; list.hidden = true; syncExtra();
      if (it.dataset.v === 'Khác') extra.focus();
    });
    const api_ = {
      el: root,
      /**
       * Kiểm tra và lấy giá trị mối quan hệ chuẩn hóa.
       * @return {string}
       * @throws {Error} Khi người dùng gõ giá trị ngoài danh mục gợi ý hoặc để trống ô "Khác".
       */
      getValue() {
        const v = REL.find(r => norm(r) === norm(input.value));
        if (!v) throw new Error('Mối quan hệ: hãy chọn trong gợi ý hoặc chọn "Khác" rồi ghi rõ.');
        if (v === 'Khác') {
          if (!extra.value.trim()) throw new Error('Vui lòng ghi rõ mối quan hệ "Khác".');
          return extra.value.trim();
        }
        return v;
      },
      /** Gán giá trị có sẵn; nếu không nằm trong REL thì tự chuyển sang "Khác" + điền vào ô extra. */
      setValue(v) {
        v = (v || '').trim();
        const hit = REL.find(r => norm(r) === norm(v));
        if (!v) input.value = '';
        else if (hit) input.value = hit;
        else { input.value = 'Khác'; extra.value = v; }
        syncExtra();
      },
    };
    api_.setValue(initial);
    return api_;
  }

  // ---------------- Thành phần: Form thông tin nhân khẩu (mục 1.1.2) ----------------
  /**
   * Form nhập/sửa thông tin một nhân khẩu.
   * Tự ẩn trường "Địa chỉ thường trú" khi loại cư trú là "thuong_tru" (đã thường trú tại hộ này).
   * @param {Object} [options]
   * @param {boolean} [options.withRelation=true] Có hiển thị trường mối quan hệ với chủ hộ không.
   * @param {string} [options.defaultRelation=''] Mối quan hệ mặc định (vd: 'Chủ hộ' khi tạo hộ mới).
   * @return {{el: Element, getValue: Function, setValue: Function}}
   */
  function MemberForm({ withRelation = true, defaultRelation = '' } = {}) {
    const root = el(`<div class="member-form">
      <div class="form-grid col-3">
        <div class="form-group"><label class="form-label">Họ tên *</label><input class="form-control" data-f="ho_ten"></div>
        <div class="form-group"><label class="form-label">Giới tính *</label>
          <select class="form-control" data-f="gioi_tinh"><option value="Nam">Nam</option><option value="Nu">Nữ</option></select></div>
        <div class="form-group"><label class="form-label">Ngày sinh *</label><input type="date" class="form-control" data-f="ngay_sinh" max="${today()}"></div>
        <div class="form-group"><label class="form-label">Số CCCD</label><input class="form-control" data-f="so_cccd" inputmode="numeric" maxlength="12"></div>
        <div class="form-group"><label class="form-label">Số điện thoại</label><input class="form-control" data-f="so_dien_thoai" inputmode="tel"></div>
        <div class="form-group rel-slot"><label class="form-label">Mối quan hệ với chủ hộ *</label></div>
      </div>
      <div class="form-group mt-8"><label class="form-label">Từ đâu đến *</label><div data-slot="from"></div></div>
      <div class="form-grid mt-8">
        <div class="form-group"><label class="form-label">Ngày chuyển đến *</label><input type="date" class="form-control" data-f="ngay_chuyen_den" value="${today()}"></div>
        <div class="form-group"><label class="form-label">Loại cư trú *</label>
          <select class="form-control" data-f="loai_cu_tru"><option value="thuong_tru">Thường trú</option><option value="tam_tru">Tạm trú</option><option value="khai_bao">Khai báo</option></select></div>
      </div>
      <div class="form-group mt-8 tt-box" hidden><label class="form-label">Địa chỉ thường trú *</label><div data-slot="tt"></div></div>
    </div>`);
    const f = k => $(`[data-f=${k}]`, root);
    const from = AddressField({ allowSinh: true });
    const tt = AddressField();
    $('[data-slot=from]', root).appendChild(from.el);
    $('[data-slot=tt]', root).appendChild(tt.el);
    const rel = RelationField(defaultRelation);
    if (withRelation) $('.rel-slot', root).appendChild(rel.el); else $('.rel-slot', root).remove();
    const ttBox = $('.tt-box', root);
    // Chỉ yêu cầu nhập địa chỉ thường trú khi người này là tạm trú hoặc khai báo
    const syncTt = () => { ttBox.hidden = f('loai_cu_tru').value === 'thuong_tru'; };
    f('loai_cu_tru').addEventListener('change', syncTt);
    return {
      el: root,
      /** Thu thập dữ liệu nhân khẩu thành payload gửi lên API. */
      getValue() {
        const loai = f('loai_cu_tru').value;
        return {
          ho_ten: f('ho_ten').value, gioi_tinh: f('gioi_tinh').value, ngay_sinh: f('ngay_sinh').value,
          so_cccd: f('so_cccd').value, so_dien_thoai: f('so_dien_thoai').value,
          quan_he: withRelation ? rel.getValue() : '',
          tu_dau_den: from.getValue(), ngay_chuyen_den: f('ngay_chuyen_den').value,
          loai_cu_tru: loai, thuong_tru: loai === 'thuong_tru' ? null : tt.getValue(),
        };
      },
      /** Đổ dữ liệu nhân khẩu hiện có (từ API ho_detail) vào các ô nhập liệu. */
      setValue(m) {
        f('ho_ten').value = m.ho_ten || ''; f('gioi_tinh').value = m.gioi_tinh || 'Nam';
        f('ngay_sinh').value = m.ngay_sinh || ''; f('so_cccd').value = m.so_cccd || '';
        f('so_dien_thoai').value = m.so_dien_thoai || ''; rel.setValue(m.quan_he_chu_ho || '');
        from.setValue(m.tu_dau_den_obj); f('ngay_chuyen_den').value = m.ngay_chuyen_den || today();
        f('loai_cu_tru').value = m.loai_cu_tru || 'thuong_tru'; tt.setValue(m.thuong_tru_obj); syncTt();
      },
    };
  }

  // ---------------- Thành phần: Form thông tin hộ gia đình ----------------
  /**
   * Form nhập/sửa thông tin chung của hộ gia đình (STT hộ, địa chỉ, ngày lập, loại nhà ở).
   * Trường "Ấp" luôn khóa cố định theo CFG.ap để đảm bảo phân quyền theo địa bàn ấp.
   * @param {Object} [v={}] Dữ liệu hộ khởi tạo (rỗng khi tạo mới, đầy đủ khi sửa/tách hộ).
   * @return {{el: Element, setValue: Function, getValue: Function}}
   */
  function HoFields(v = {}) {
    const root = el(`<div class="form-grid col-3">
      <div class="form-group"><label class="form-label">STT hộ *</label><input class="form-control" data-f="ma_ho"></div>
      <div class="form-group" style="grid-column: span 2"><label class="form-label">Địa chỉ chi tiết *</label><input class="form-control" data-f="dia_chi" placeholder="Số nhà, đường..."></div>
      <div class="form-group"><label class="form-label">Ấp</label><input class="form-control" value="Ấp ${esc(CFG.ap)}" disabled></div>
      <div class="form-group"><label class="form-label">Xã/Phường</label><input class="form-control" data-f="xa"></div>
      <div class="form-group"><label class="form-label">Tỉnh/Thành phố</label><input class="form-control" data-f="tinh"></div>
      <div class="form-group"><label class="form-label">Ngày lập hộ *</label><input type="date" class="form-control" data-f="ngay_lap_ho"></div>
      <div class="form-group"><label class="form-label">Loại nhà ở *</label>
        <select class="form-control" data-f="loai_nha_o">${Object.entries(LOAI_NHA).map(([k, t]) => `<option value="${k}">${t}</option>`).join('')}</select></div>
      <div class="form-group nha-khac" hidden><label class="form-label">Ghi rõ loại nhà ở *</label><input class="form-control" data-f="loai_nha_o_khac"></div>
    </div>`);
    const f = k => $(`[data-f=${k}]`, root);
    const set = (o) => {
      f('ma_ho').value = o.ma_ho || ''; f('dia_chi').value = o.dia_chi || '';
      f('xa').value = o.xa || CFG.xa; f('tinh').value = o.tinh || CFG.tinh;
      f('ngay_lap_ho').value = o.ngay_lap_ho || today(); f('loai_nha_o').value = o.loai_nha_o || 'nha_hop_phap';
      f('loai_nha_o_khac').value = o.loai_nha_o_khac || ''; sync();
    };
    // Chỉ hiện ô mô tả bổ sung khi loại nhà ở là "khac"
    const sync = () => { $('.nha-khac', root).hidden = f('loai_nha_o').value !== 'khac'; };
    f('loai_nha_o').addEventListener('change', sync);
    set(v);
    return {
      el: root, setValue: set,
      getValue: () => Object.fromEntries(['ma_ho', 'dia_chi', 'xa', 'tinh', 'ngay_lap_ho', 'loai_nha_o', 'loai_nha_o_khac'].map(k => [k, f(k).value])),
    };
  }

  // ---------------- Thành phần: Form lý do xóa (biến động giảm) ----------------
  /**
   * Form nhập lý do và ngày xóa hộ/nhân khẩu để hệ thống thống kê biến động giảm.
   * - chuyen_di: bắt buộc nhập địa chỉ chuyển đi.
   * - qua_doi  : không cần trường bổ sung.
   * - khac     : bắt buộc ghi chú lý do.
   * @return {{el: Element, getValue: Function}}
   */
  function ReasonForm() {
    const root = el(`<div>
      <div class="form-grid">
        <div class="form-group"><label class="form-label">Lý do xóa *</label>
          <select class="form-control" data-f="loai"><option value="chuyen_di">Chuyển đi</option><option value="qua_doi">Qua đời</option><option value="khac">Khác</option></select></div>
        <div class="form-group"><label class="form-label">Ngày xóa *</label><input type="date" class="form-control" data-f="ngay_xoa" value="${today()}"></div>
      </div>
      <div class="form-group mt-8" data-box="chuyen_di"><label class="form-label">Địa chỉ chuyển đi *</label><div data-slot="addr"></div></div>
      <div class="form-group mt-8" data-box="khac" hidden><label class="form-label">Ghi rõ lý do *</label><textarea class="form-control" data-f="ghi_chu" rows="2"></textarea></div>
    </div>`);
    const f = k => $(`[data-f=${k}]`, root);
    const addr = AddressField();
    $('[data-slot=addr]', root).appendChild(addr.el);
    const sync = () => {
      $('[data-box=chuyen_di]', root).hidden = f('loai').value !== 'chuyen_di';
      $('[data-box=khac]', root).hidden = f('loai').value !== 'khac';
    };
    f('loai').addEventListener('change', sync);
    return {
      el: root,
      getValue: () => ({ loai: f('loai').value, ngay_xoa: f('ngay_xoa').value, ghi_chu: f('ghi_chu').value, dia_chi_chuyen_di: f('loai').value === 'chuyen_di' ? addr.getValue() : null }),
    };
  }

  // ---------------- Thành phần: Chọn hộ gia đình (live search) ----------------
  /**
   * Ô tìm kiếm và chọn một hộ gia đình hiện có (dùng trong Thêm nhân khẩu, Tách hộ, Xóa hộ).
   * @param {Function} [onSelect] Callback nhận object hộ vừa chọn (hoặc null khi bấm "Đổi hộ").
   * @return {{el: Element, selected: Object|null}}
   */
  function HoPicker(onSelect) {
    const root = el(`<div class="ho-picker">
      <label class="form-label">Tìm hộ (gõ tên chủ hộ, địa chỉ hoặc STT hộ, nhấn Enter)</label>
      <input class="form-control" placeholder="Ví dụ: Nguyễn Văn A hoặc 12/3 Tổ 1" autocomplete="off">
      <div class="hp-results"></div>
      <div class="hp-chosen" hidden></div></div>`);
    const input = $('input', root), results = $('.hp-results', root), chosen = $('.hp-chosen', root);
    // Biến đếm thứ tự request để bỏ qua phản hồi đến muộn (tránh race condition khi gõ nhanh)
    let seq = 0;
    const search = async () => {
      const q = input.value.trim(); const my = ++seq;
      if (!q) { results.innerHTML = ''; return; }
      results.innerHTML = '<div class="hp-empty">Đang tìm...</div>';
      try {
        const res = await api('search_ho', { params: { q } });
        // Nếu đã có lượt tìm kiếm mới hơn được gửi đi thì hủy kết quả cũ
        if (my !== seq) return;
        results.innerHTML = res.data.length ? res.data.map(h => `
          <div class="hp-item" data-id="${h.id}"><b>${esc(h.ten_chu_ho)}</b> <span class="text-muted">(STT ${esc(h.ma_ho)} · ${h.so_nk} nhân khẩu)</span>
          <div class="text-muted">${esc(h.dia_chi)}, Ấp ${esc(CFG.ap)}, ${esc(h.xa)}, ${esc(h.tinh)}</div></div>`).join('') : '<div class="hp-empty">Không tìm thấy hộ phù hợp.</div>';
        results._data = res.data;
      } catch (e) { results.innerHTML = `<div class="hp-empty text-danger">${esc(e.message)}</div>`; }
    };
    input.addEventListener('input', debounce(search, 300));
    input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
    // Khi chọn 1 hộ: ẩn ô tìm kiếm, hiển thị thẻ hộ đã chọn kèm nút "Đổi hộ"
    results.addEventListener('click', e => {
      const it = e.target.closest('.hp-item'); if (!it) return;
      const h = results._data.find(x => String(x.id) === it.dataset.id);
      picker.selected = h; results.innerHTML = ''; input.value = ''; input.hidden = true; $('label', root).hidden = true;
      chosen.hidden = false;
      chosen.innerHTML = `<div><b>${esc(h.ten_chu_ho)}</b> <span class="text-muted">(STT ${esc(h.ma_ho)})</span><div class="text-muted">${esc(h.dia_chi)}, Ấp ${esc(CFG.ap)}, ${esc(h.xa)}, ${esc(h.tinh)}</div></div>
        <button type="button" class="btn btn-xs btn-outline">Đổi hộ</button>`;
      $('button', chosen).onclick = () => { picker.selected = null; chosen.hidden = true; input.hidden = false; $('label', root).hidden = false; input.focus(); if (onSelect) onSelect(null); };
      if (onSelect) onSelect(h);
    });
    const picker = { el: root, selected: null };
    return picker;
  }

  // ---------------- Chức năng nghiệp vụ ----------------

  /**
   * 1. Mở modal thêm một nhân khẩu mới vào hộ gia đình đã tồn tại.
   */
  function openThemNhanKhau() {
    const wrap = el('<div></div>');
    const sec1 = el('<div class="form-section-title">1. Hộ sẽ thêm nhân khẩu</div>');
    const picker = HoPicker();
    const sec2 = el('<div class="form-section-title mt-16">2. Thông tin cá nhân</div>');
    const form = MemberForm();
    wrap.append(sec1, picker.el, sec2, form.el);
    openModal({
      title: 'Thêm nhân khẩu', body: wrap, size: 'lg',
      buttons: [
        { label: 'Hủy', onClick: m => m.close() },
        { label: 'Lưu', cls: 'btn-primary', onClick: async m => {
          if (!picker.selected) throw new Error('Vui lòng chọn hộ cần thêm nhân khẩu.');
          const r = await api('them_nk', { body: { ho_id: picker.selected.id, nhan_khau: form.getValue() } });
          m.close(); toast(r.message); loadList(state.page);
        } },
      ],
    });
  }

  /**
   * 2. Mở modal tạo hộ gia đình mới kèm danh sách nhân khẩu ban đầu.
   * Tự động gợi ý STT hộ tiếp theo từ API và khởi tạo sẵn 1 thành viên có quan hệ "Chủ hộ".
   */
  async function openTaoHo() {
    const wrap = el('<div></div>');
    const ho = HoFields();
    // Xin mã STT hộ tự tăng kế tiếp; nếu lỗi vẫn cho phép cán bộ nhập tay
    try { $('[data-f=ma_ho]', ho.el).value = (await api('next_ma_ho')).data.ma_ho; } catch (e) { /* bỏ qua */ }
    const list = el('<div class="member-list"></div>');
    const members = [];
    // Thêm 1 thẻ nhân khẩu động vào danh sách kèm nút xóa riêng
    const add = (defRel) => {
      const mf = MemberForm({ defaultRelation: defRel });
      const card = el('<div class="member-card"><div class="member-card-head"><b></b><button type="button" class="btn btn-xs btn-danger">Xóa</button></div></div>');
      card.appendChild(mf.el);
      const entry = { mf, card };
      $('button', card).onclick = () => { members.splice(members.indexOf(entry), 1); card.remove(); renumber(); };
      members.push(entry); list.appendChild(card); renumber();
    };
    // Đánh lại số thứ tự hiển thị "Nhân khẩu 1, 2..." sau khi thêm/xóa thẻ
    const renumber = () => members.forEach((e, i) => { $('b', e.card).textContent = `Nhân khẩu ${i + 1}`; });
    const addBtn = el('<button type="button" class="btn btn-outline mt-8">+ Thêm nhân khẩu</button>');
    addBtn.onclick = () => add('');
    wrap.append(el('<div class="form-section-title">1. Thông tin hộ</div>'), ho.el,
      el('<div class="form-section-title mt-16">2. Nhân khẩu trong hộ (cần có 1 chủ hộ)</div>'), list, addBtn);
    add('Chủ hộ');
    openModal({
      title: 'Tạo hộ mới', body: wrap, size: 'xl',
      buttons: [
        { label: 'Hủy', onClick: m => m.close() },
        { label: 'Lưu hộ', cls: 'btn-primary', onClick: async m => {
          const r = await api('tao_ho', { body: { ho: ho.getValue(), nhan_khau: members.map(e => e.mf.getValue()) } });
          m.close(); toast(r.message); loadList(1);
        } },
      ],
    });
  }

  /**
   * 3. Mở modal tách hộ theo quy trình 2 bước:
   * - Bước 1: Chọn hộ gốc và tick các nhân khẩu chuyển sang hộ mới (hộ cũ phải còn >= 1 người).
   * - Bước 2: Nhập thông tin hộ mới, gán lại quan hệ với chủ hộ mới, và chọn chủ hộ mới
   *           cho hộ cũ nếu chủ hộ cũ nằm trong nhóm tách đi.
   */
  function openTachHo() {
    const wrap = el('<div></div>');
    const picker = HoPicker(h => { if (h) loadMembers(h); else step1Body.innerHTML = ''; });
    const step1Body = el('<div></div>');
    wrap.append(picker.el, step1Body);
    let src = null, members = [];
    const modal = openModal({
      title: 'Tách hộ', body: wrap, size: 'lg',
      buttons: [{ label: 'Hủy', onClick: m => m.close() }],
    });

    /** Bước 1: Tải danh sách thành viên hộ gốc để chọn người tách sang hộ mới. */
    async function loadMembers(h) {
      const r = await api('ho_detail', { params: { ho_id: h.id } });
      src = r.data.ho; members = r.data.members;
      step1Body.innerHTML = `<div class="form-section-title mt-16">Tick chọn các nhân khẩu sẽ thuộc hộ mới</div>
        <table class="data-table"><thead><tr><th></th><th>Họ tên</th><th>Ngày sinh</th><th>Quan hệ hiện tại</th></tr></thead><tbody>
        ${members.map(m => `<tr><td><input type="checkbox" class="tach-chk" value="${m.id}"></td><td>${esc(m.ho_ten)}</td><td>${fmtDate(m.ngay_sinh)}</td><td>${esc(m.quan_he_chu_ho || '')}</td></tr>`).join('')}
        </tbody></table>`;
      modal.setButtons([
        { label: 'Hủy', onClick: m => m.close() },
        { label: 'Tiếp theo', cls: 'btn-primary', onClick: async () => {
          const ids = $$('.tach-chk', step1Body).filter(c => c.checked).map(c => +c.value);
          // Ràng buộc nghiệp vụ: phải chọn ít nhất 1 người và không được tách hết cả hộ cũ
          if (!ids.length) throw new Error('Vui lòng chọn ít nhất một nhân khẩu để tách.');
          if (ids.length >= members.length) throw new Error('Hộ cũ phải còn ít nhất một nhân khẩu.');
          step2(ids);
        } },
      ]);
    }

    /** Bước 2: Cấu hình hộ mới và cập nhật quan hệ cho các thành viên được tách. */
    async function step2(ids) {
      const moved = members.filter(m => ids.includes(+m.id));
      const remain = members.filter(m => !ids.includes(+m.id));
      const body = el('<div></div>');
      // Kế thừa sẵn địa chỉ và loại nhà ở từ hộ cũ để giảm thao tác nhập lại
      const ho = HoFields({ dia_chi: src.dia_chi, xa: src.xa, tinh: src.tinh, loai_nha_o: src.loai_nha_o, loai_nha_o_khac: src.loai_nha_o_khac });
      try { $('[data-f=ma_ho]', ho.el).value = (await api('next_ma_ho')).data.ma_ho; } catch (e) { /* bỏ qua */ }
      const rels = {};
      const tbl = el(`<table class="data-table"><thead><tr><th>Họ tên</th><th>Giới tính</th><th>Ngày sinh</th><th>CCCD</th><th>SĐT</th><th>Từ đâu đến</th><th>Ngày chuyển đến</th><th>Loại cư trú</th><th style="min-width:190px">Quan hệ với chủ hộ mới *</th></tr></thead><tbody></tbody></table>`);
      moved.forEach(m => {
        const tr = el(`<tr><td>${esc(m.ho_ten)}</td><td>${m.gioi_tinh === 'Nu' ? 'Nữ' : 'Nam'}</td><td>${fmtDate(m.ngay_sinh)}</td><td>${esc(m.so_cccd || '')}</td><td>${esc(m.so_dien_thoai || '')}</td><td>${esc(m.tu_dau_den_text)}</td><td>${fmtDate(m.ngay_chuyen_den)}</td><td>${esc(CU_TRU[m.loai_cu_tru] || '')}</td><td></td></tr>`);
        rels[m.id] = RelationField('');
        tr.lastElementChild.appendChild(rels[m.id].el);
        $('tbody', tbl).appendChild(tr);
      });
      body.append(el('<div class="form-section-title">1. Thông tin hộ mới</div>'), ho.el,
        el('<div class="form-section-title mt-16">2. Nhân khẩu tách sang hộ mới — chọn chủ hộ (quan hệ = "Chủ hộ") và chỉnh lại mối quan hệ</div>'),
        el('<div class="table-wrap"></div>'));
      $('.table-wrap', body).appendChild(tbl);
      let headSel = null;
      // Nếu chủ hộ cũ bị tách sang hộ mới -> bắt buộc chọn 1 người ở lại làm chủ hộ mới của hộ cũ
      if (moved.some(m => +m.id === +src.chu_ho_id)) {
        body.appendChild(el('<div class="form-section-title mt-16">3. Chủ hộ cũ được tách đi — chọn chủ hộ mới cho hộ cũ</div>'));
        headSel = el(`<select class="form-control">${remain.map(m => `<option value="${m.id}">${esc(m.ho_ten)}</option>`).join('')}</select>`);
        body.appendChild(headSel);
      }
      modal.bodyEl.innerHTML = ''; modal.bodyEl.appendChild(body);
      modal.setButtons([
        { label: 'Quay lại', onClick: async () => { modal.bodyEl.innerHTML = ''; modal.bodyEl.appendChild(wrap); await loadMembers(picker.selected); } },
        { label: 'Tách hộ', cls: 'btn-primary', onClick: async m => {
          const quan_he = {};
          moved.forEach(x => { quan_he[x.id] = rels[x.id].getValue(); });
          const r = await api('tach_ho', { body: { ho_id: src.id, member_ids: ids, ho: ho.getValue(), quan_he, chu_ho_moi_ho_cu: headSel ? +headSel.value : null } });
          m.close(); toast(r.message); loadList(1);
        } },
      ]);
    }
  }

  /**
   * 4. Mở modal xóa toàn bộ một hộ gia đình kèm lý do biến động giảm.
   * Yêu cầu xác nhận (confirm) trước khi gửi API vì sẽ xóa toàn bộ nhân khẩu thuộc hộ.
   */
  function openXoaHo() {
    const wrap = el('<div></div>');
    const reason = ReasonForm();
    const rWrap = el('<div hidden></div>');
    rWrap.append(el('<div class="form-section-title mt-16">Lý do xóa</div>'), reason.el,
      el('<div class="nk-warn">Toàn bộ nhân khẩu của hộ sẽ bị xóa khỏi danh sách và được tính vào biến động giảm.</div>'));
    // Chỉ hiển thị form lý do xóa sau khi người dùng đã chọn được hộ
    const picker = HoPicker(h => { rWrap.hidden = !h; });
    wrap.append(picker.el, rWrap);
    openModal({
      title: 'Xóa hộ', body: wrap, size: 'lg',
      buttons: [
        { label: 'Hủy', onClick: m => m.close() },
        { label: 'Xóa hộ', cls: 'btn-danger', onClick: async m => {
          if (!picker.selected) throw new Error('Vui lòng chọn hộ cần xóa.');
          if (!confirm(`Xóa hộ của ${picker.selected.ten_chu_ho} (${picker.selected.so_nk} nhân khẩu)?`)) return;
          const r = await api('xoa_ho', { body: { ho_id: picker.selected.id, ly_do: reason.getValue() } });
          m.close(); toast(r.message); loadList(1);
        } },
      ],
    });
  }

  /**
   * 5.1 Mở modal chỉnh sửa thông tin hộ và quản lý danh sách nhân khẩu trong hộ đó.
   * Cho phép mở modal con sửa/xóa từng nhân khẩu và tự tải lại bảng thành viên.
   * @param {number} hoId ID hộ gia đình cần chỉnh sửa.
   */
  async function openSuaHo(hoId) {
    const r = await api('ho_detail', { params: { ho_id: hoId } });
    const wrap = el('<div></div>');
    const ho = HoFields(r.data.ho);
    const listBox = el('<div class="table-wrap"></div>');
    wrap.append(el('<div class="form-section-title">Thông tin hộ</div>'), ho.el,
      el('<div class="form-section-title mt-16">Nhân khẩu trong hộ</div>'), listBox);
    const modal = openModal({
      title: `Chỉnh sửa hộ – ${r.data.ho.ten_chu_ho}`, body: wrap, size: 'xl',
      buttons: [
        // Khi đóng modal luôn tải lại trang hiện tại để đồng bộ mọi thay đổi nhân khẩu bên trong
        { label: 'Đóng', onClick: m => { m.close(); loadList(state.page); } },
        { label: 'Lưu thông tin hộ', cls: 'btn-primary', onClick: async () => {
          const res = await api('sua_ho', { body: { ho_id: hoId, ho: ho.getValue() } });
          toast(res.message); loadList(state.page);
        } },
      ],
    });
    const renderMembers = (members, chuHoId) => {
      listBox.innerHTML = `<table class="data-table"><thead><tr><th>Họ tên</th><th>Giới tính</th><th>Ngày sinh</th><th>CCCD</th><th>Quan hệ</th><th>SĐT</th><th>Từ đâu đến</th><th>Ngày chuyển đến</th><th>Cư trú</th><th class="col-actions">Thao tác</th></tr></thead><tbody>
        ${members.map(m => `<tr data-id="${m.id}">${memberCells(m, chuHoId)}<td class="col-actions">
          <button type="button" class="btn btn-xs btn-outline" data-act="edit" title="Sửa">✎</button>
          <button type="button" class="btn btn-xs btn-danger" data-act="del" title="Xóa">🗑</button></td></tr>`).join('')}</tbody></table>`;
      $$('button[data-act]', listBox).forEach(b => b.onclick = () => {
        const mem = members.find(x => String(x.id) === b.closest('tr').dataset.id);
        (b.dataset.act === 'edit' ? openSuaNhanKhau : openXoaNhanKhau)(mem, reload);
      });
    };
    const reload = async () => {
      const d = await api('ho_detail', { params: { ho_id: hoId } });
      renderMembers(d.data.members, d.data.ho.chu_ho_id);
    };
    renderMembers(r.data.members, r.data.ho.chu_ho_id);
  }

  /**
   * 5.2 Mở modal sửa thông tin 1 nhân khẩu.
   * @param {Object} m Đối tượng nhân khẩu cần sửa.
   * @param {Function} [done] Callback gọi lại sau khi lưu thành công.
   */
  function openSuaNhanKhau(m, done) {
    const form = MemberForm(); form.setValue(m);
    openModal({
      title: `Sửa nhân khẩu – ${m.ho_ten}`, body: form.el, size: 'lg',
      buttons: [
        { label: 'Hủy', onClick: mm => mm.close() },
        { label: 'Lưu', cls: 'btn-primary', onClick: async mm => {
          const r = await api('sua_nk', { body: { id: m.id, nhan_khau: form.getValue() } });
          mm.close(); toast(r.message); if (done) done();
        } },
      ],
    });
  }

  /**
   * 5.3 Mở modal xóa 1 nhân khẩu khỏi hộ kèm lý do biến động giảm.
   * @param {Object} m Đối tượng nhân khẩu cần xóa.
   * @param {Function} [done] Callback gọi lại sau khi xóa thành công.
   */
  function openXoaNhanKhau(m, done) {
    const wrap = el(`<div><p>Xóa nhân khẩu <b>${esc(m.ho_ten)}</b> khỏi hộ?</p></div>`);
    const reason = ReasonForm(); wrap.appendChild(reason.el);
    openModal({
      title: 'Xóa nhân khẩu', body: wrap,
      buttons: [
        { label: 'Hủy', onClick: mm => mm.close() },
        { label: 'Xóa', cls: 'btn-danger', onClick: async mm => {
          const r = await api('xoa_nk', { body: { id: m.id, ly_do: reason.getValue() } });
          mm.close(); toast(r.message); if (done) done();
        } },
      ],
    });
  }

  // ---------------- Bảng danh sách hộ & nhân khẩu ----------------
  // Trạng thái màn hình chính: trang hiện tại, bộ lọc, chế độ mở rộng, dữ liệu dòng, cờ lọc nhân khẩu
  const state = { page: 1, filters: {}, expandAll: false, rows: [], hasNk: false };
  const tbody = $('#ho-tbody');

  /**
   * Dựng chuỗi HTML các ô <td> cho 1 nhân khẩu (dùng chung ở bảng con mở rộng và modal sửa hộ).
   * @param {Object} m Dữ liệu nhân khẩu.
   * @param {number|string|null} chuHoId ID chủ hộ để gắn nhãn "Chủ hộ" chính xác.
   * @return {string} Chuỗi HTML các thẻ <td>.
   */
  function memberCells(m, chuHoId) {
    // Ưu tiên so khớp theo chuHoId; nếu thiếu thì đối chiếu theo quan_he_chu_ho
    const isHead = chuHoId ? +m.id === +chuHoId : m.quan_he_chu_ho === 'Chủ hộ';
    const tuoi = m.tuoi !== null && m.tuoi !== undefined ? ` (${m.tuoi} tuổi)` : '';
    return `<td>${esc(m.ho_ten)} ${isHead ? '<span class="badge badge-accent">Chủ hộ</span>' : ''}</td>
      <td>${m.gioi_tinh === 'Nu' ? 'Nữ' : 'Nam'}</td><td>${fmtDate(m.ngay_sinh)}${tuoi}</td><td>${esc(m.so_cccd || '')}</td>
      <td>${esc(m.quan_he_chu_ho || '')}</td><td>${esc(m.so_dien_thoai || '')}</td><td>${esc(m.tu_dau_den_text)}</td>
      <td>${fmtDate(m.ngay_chuyen_den)}</td>
      <td><span class="badge ${m.loai_cu_tru === 'thuong_tru' ? 'badge-success' : 'badge-warning'}">${CU_TRU[m.loai_cu_tru] || ''}</span>
        ${m.loai_cu_tru !== 'thuong_tru' && m.thuong_tru_text ? `<div class="text-muted">Thường trú: ${esc(m.thuong_tru_text)}</div>` : ''}</td>`;
  }

  /**
   * Dựng bảng con liệt kê nhân khẩu khi mở rộng một dòng hộ.
   * Khi đang lọc theo tiêu chí nhân khẩu (state.hasNk), dòng có m.khop được tô sáng (class match).
   * @param {Object} row Dữ liệu 1 dòng hộ trong state.rows.
   * @return {string}
   */
  function detailHtml(row) {
    const ms = row.members || [];
    if (!ms.length) return '<div class="text-muted" style="padding:8px">Hộ chưa có nhân khẩu.</div>';
    return `<table class="data-table sub-table"><thead><tr><th>Họ tên</th><th>Giới tính</th><th>Ngày sinh</th><th>CCCD</th><th>Quan hệ</th><th>SĐT</th><th>Từ đâu đến</th><th>Ngày chuyển đến</th><th>Cư trú</th></tr></thead><tbody>
      ${ms.map(m => `<tr class="${m.khop && state.hasNk ? 'match' : ''}">${memberCells(m, row.chu_ho_id)}</tr>`).join('')}</tbody></table>`;
  }

  /**
   * Render toàn bộ bảng danh sách hộ từ state.rows.
   * Mỗi hộ gồm 2 thẻ <tr>: dòng tóm tắt (.ho-row) và dòng chi tiết thành viên (.detail-row).
   */
  function renderRows() {
    if (!state.rows.length) {
      tbody.innerHTML = '<tr><td colspan="11" class="text-center text-muted" style="padding:24px">Không có hộ nào.</td></tr>';
      return;
    }
    tbody.innerHTML = state.rows.map(r => `
      <tr class="ho-row" data-id="${r.id}">
        <td class="col-stt"><button type="button" class="arrow-btn ${r.open ? 'open' : ''}" data-act="toggle" aria-label="Xem nhân khẩu">&#9656;</button></td>
        <td>${esc(r.ma_ho)}</td><td><b>${esc(r.ten_chu_ho)}</b></td>
        <td>${esc(r.dia_chi)}, Ấp ${esc(CFG.ap)}, ${esc(r.xa)}</td>
        <td>${r.cu_tru_chu_ho ? `<span class="badge ${r.cu_tru_chu_ho === 'thuong_tru' ? 'badge-success' : 'badge-warning'}">${CU_TRU[r.cu_tru_chu_ho]}</span>` : ''}</td>
        <td>${fmtDate(r.ngay_lap_ho)}</td>
        <td class="num">${r.tong}</td><td class="num">${r.nu}</td><td class="num">${r.tren14}</td><td class="num">${r.duoi2}</td>
        <td class="col-actions"><button type="button" class="btn btn-xs btn-outline" data-act="edit" title="Chỉnh sửa hộ">✎</button></td>
      </tr>
      <tr class="detail-row" data-for="${r.id}" ${r.open ? '' : 'hidden'}><td></td><td colspan="10">${r.open ? detailHtml(r) : ''}</td></tr>`).join('');
  }

  /**
   * Mở hoặc đóng dòng chi tiết nhân khẩu của một hộ.
   * Tải lười (lazy-load): chỉ gọi API ho_detail ở lần mở đầu tiên rồi lưu đệm vào row.members.
   * @param {string|number} id ID hộ cần đóng/mở.
   */
  async function toggleRow(id) {
    const row = state.rows.find(r => +r.id === +id);
    row.open = !row.open;
    if (row.open && !row.members) {
      const d = await api('ho_detail', { params: { ho_id: id } });
      row.members = d.data.members; row.chu_ho_id = d.data.ho.chu_ho_id;
    }
    renderRows();
  }

  // Ủy quyền sự kiện (event delegation) trên tbody cho nút mở rộng và nút sửa hộ
  tbody.addEventListener('click', async e => {
    const btn = e.target.closest('button[data-act]'); if (!btn) return;
    const id = btn.closest('tr').dataset.id;
    try {
      if (btn.dataset.act === 'toggle') await toggleRow(id);
      else if (btn.dataset.act === 'edit') await openSuaHo(+id);
    } catch (err) { toast(err.message, false); }
  });

  /**
   * Tải danh sách hộ theo số trang và bộ lọc hiện hành trong state, sau đó cập nhật bảng & phân trang.
   * @param {number} [page=1] Số trang cần tải.
   */
  async function loadList(page = 1) {
    state.page = page;
    tbody.innerHTML = '<tr><td colspan="11" class="text-center text-muted" style="padding:24px">Đang tải...</td></tr>';
    const params = { page, ...state.filters };
    if (state.expandAll) params.expand = 1;
    try {
      const res = await api('list', { params });
      const d = res.data;
      // Xác định xem có đang lọc theo ít nhất 1 tiêu chí nhân khẩu hay không (để tô sáng kết quả)
      state.hasNk = Object.keys(state.filters).some(k => k.startsWith('nk_') && state.filters[k]);
      state.rows = d.rows.map(r => ({ ...r, open: d.expanded }));
      renderRows();
      $('#ho-total').textContent = d.total;
      renderPager(d.page, d.pages);
    } catch (e) { tbody.innerHTML = `<tr><td colspan="11" class="text-center text-danger" style="padding:24px">${esc(e.message)}</td></tr>`; }
  }

  /**
   * Vẽ thanh phân trang; tự ẩn khi tổng số trang <= 1.
   * @param {number} page Trang hiện tại.
   * @param {number} pages Tổng số trang.
   */
  function renderPager(page, pages) {
    const p = $('#ho-pager'); p.innerHTML = '';
    if (pages <= 1) return;
    for (let i = 1; i <= pages; i++) {
      const a = el(`<a href="#" class="page-btn ${i === page ? 'active' : ''}">${i}</a>`);
      a.onclick = ev => { ev.preventDefault(); loadList(i); };
      p.appendChild(a);
    }
  }

  // ---------------- Tìm kiếm, bộ lọc & gắn sự kiện ----------------
  /**
   * Gom các ô lọc có giá trị trong một panel và gắn tiền tố khóa (ho_ hoặc nk_) khớp API.
   * @param {Element} panel Panel chứa các trường [data-k].
   * @param {string} prefix Tiền tố tên tham số query.
   * @return {Object}
   */
  function collect(panel, prefix) {
    const out = {};
    $$('[data-k]', panel).forEach(i => { if (i.value.trim()) out[prefix + i.dataset.k] = i.value.trim(); });
    return out;
  }

  /** Thực thi tìm kiếm theo bộ lọc nâng cao (hộ + nhân khẩu) và quay về trang 1. */
  function runSearch() {
    state.filters = { ...collect($('#panel-ho'), 'ho_'), ...collect($('#panel-nk'), 'nk_') };
    loadList(1);
  }

  /** Xóa trắng toàn bộ bộ lọc nâng cao và tải lại danh sách mặc định. */
  function clearSearch() {
    $$('#panel-ho [data-k], #panel-nk [data-k]').forEach(i => { i.value = ''; });
    state.filters = {}; loadList(1);
  }

  // Hai ô tìm kiếm nhanh trực tiếp trên thanh công cụ (theo hộ hoặc theo tên nhân khẩu)
  const quickHo = $('#q-ho'), quickNk = $('#q-nk');
  const liveQuick = debounce(() => {
    state.filters = { ...(quickHo.value.trim() ? { ho_q: quickHo.value.trim() } : {}), ...(quickNk.value.trim() ? { nk_ho_ten: quickNk.value.trim() } : {}) };
    loadList(1);
  }, 350);
  [quickHo, quickNk].forEach(i => {
    i.addEventListener('input', liveQuick);
    i.addEventListener('keydown', ev => { if (ev.key === 'Enter') { ev.preventDefault(); liveQuick(); } });
  });

  // Đóng/mở các panel bộ lọc nâng cao
  $$('[data-toggle-panel]').forEach(b => b.addEventListener('click', () => {
    const p = $('#' + b.dataset.togglePanel); p.hidden = !p.hidden; b.classList.toggle('open', !p.hidden);
  }));
  // Khi dùng lọc nâng cao thì xóa 2 ô tìm nhanh để tránh gây nhầm lẫn trạng thái lọc
  $$('.btn-search').forEach(b => b.addEventListener('click', () => { quickHo.value = ''; quickNk.value = ''; runSearch(); }));
  $$('.btn-clear').forEach(b => b.addEventListener('click', () => { quickHo.value = ''; quickNk.value = ''; clearSearch(); }));
  $$('#panel-ho input, #panel-nk input').forEach(i => i.addEventListener('keydown', ev => { if (ev.key === 'Enter') { ev.preventDefault(); quickHo.value = ''; quickNk.value = ''; runSearch(); } }));

  // Gắn sự kiện cho checkbox mở rộng tất cả và các nút chức năng chính
  $('#chk-all').addEventListener('change', e => { state.expandAll = e.target.checked; loadList(state.page); });
  $('#btn-them-nk').onclick = openThemNhanKhau;
  $('#btn-tao-ho').onclick = openTaoHo;
  $('#btn-tach-ho').onclick = openTachHo;
  $('#btn-xoa-ho').onclick = openXoaHo;
  // Xuất Excel kèm toàn bộ bộ lọc hiện tại để tải đúng tập dữ liệu đang xem
  const exportBtn = $('#btn-export-nk');
  if (exportBtn) {
    exportBtn.onclick = () => {
      const qs = new URLSearchParams({ type: 'nhankhau', ...state.filters }).toString();
      window.location.href = `../api/export.php?${qs}`;
    };
  }

  // Khởi chạy: tải danh sách hộ trang đầu tiên khi trang vừa mở
  loadList(1);
})();
