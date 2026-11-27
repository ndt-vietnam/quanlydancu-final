/* ============================================================
 * src/js/biendong.js - Chỉnh sửa thông tin biến động giảm (lý do, địa chỉ chuyển đi, ngày xóa)
 * Vai trò : Script của trang Biến động; mở modal sửa khi bấm nút .btn-edit-bd trên một dòng.
 * Phụ thuộc: API ../api/nhan_khau.php (action=sua_bien_dong); CSS .nk-modal*, .form-*, .btn, .chip;
 *            date-dmy.js tự nâng cấp ô input date trong modal (qua MutationObserver).
 * Luồng chính:
 *   1. Bấm .btn-edit-bd -> đọc JSON bản ghi từ data-row -> openEditModal(row).
 *   2. Modal hiển thị lý do (chuyển đi / qua đời / khác), ngày xóa, địa chỉ chuyển đi.
 *   3. Lưu: POST JSON tới API -> thành công thì tải lại trang.
 * ============================================================ */
(function () {
  'use strict';

  // ---------------- Hằng số cấu hình ----------------
  // Đường dẫn API xử lý nhân khẩu (tương đối so với trang trong thư mục pages/)
  const API = '../api/nhan_khau.php';
  // Danh sách quốc gia cho lựa chọn "địa chỉ nước ngoài" (Việt Nam không có vì là địa chỉ trong nước)
  const COUNTRIES = ['Hoa Kỳ', 'Trung Quốc', 'Nhật Bản', 'Hàn Quốc', 'Đài Loan', 'Hồng Kông', 'Singapore', 'Malaysia', 'Thái Lan',
    'Campuchia', 'Lào', 'Indonesia', 'Philippines', 'Myanmar', 'Ấn Độ', 'Úc', 'New Zealand', 'Canada', 'Vương quốc Anh', 'Pháp',
    'Đức', 'Ý', 'Tây Ban Nha', 'Hà Lan', 'Bỉ', 'Thụy Sĩ', 'Thụy Điển', 'Na Uy', 'Đan Mạch', 'Phần Lan', 'Nga', 'Ba Lan',
    'Séc', 'Ukraina', 'Thổ Nhĩ Kỳ', 'Các Tiểu vương quốc Ả Rập Thống nhất', 'Ả Rập Xê Út', 'Qatar', 'Israel', 'Ai Cập',
    'Nam Phi', 'Brazil', 'Argentina', 'Mexico', 'Chile', 'Cuba', 'Brunei', 'Đông Timor', 'Mông Cổ', 'Bangladesh', 'Pakistan',
    'Nepal', 'Sri Lanka', 'Ireland', 'Áo', 'Bồ Đào Nha', 'Hy Lạp', 'Hungary', 'Romania', 'Bulgaria', 'Quốc gia khác'];

  // ---------------- Hàm tiện ích ----------------
  // esc: escape HTML (& < > " ') chống XSS khi chèn dữ liệu người dùng vào chuỗi HTML
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // $ / $$: rút gọn querySelector / querySelectorAll (trả về mảng thật cho $$)
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  // el: tạo phần tử DOM từ chuỗi HTML (dùng <template> để parse an toàn, trả phần tử gốc đầu tiên)
  function el(html) { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstElementChild; }

  /**
   * Suy ra loại lý do xóa của một bản ghi.
   * Ưu tiên cột loai_ly_do; bản ghi cũ chưa có thì đoán theo nội dung văn bản ly_do.
   * @param {Object} row Bản ghi biến động.
   * @return {string} 'chuyen_di' | 'qua_doi' | 'khac'
   */
  function inferLoai(row) {
    if (row.loai_ly_do && ['chuyen_di', 'qua_doi', 'khac'].includes(row.loai_ly_do)) return row.loai_ly_do;
    const ld = (row.ly_do || '').toLowerCase();
    if (ld.includes('chuyển đi')) return 'chuyen_di';
    if (ld.includes('qua đời') || ld.includes('tử vong')) return 'qua_doi';
    return 'khac';
  }

  /**
   * Dựng và hiển thị modal chỉnh sửa biến động cho một bản ghi.
   * @param {Object} row Bản ghi (id, ho_ten, ly_do, loai_ly_do, ngay_bien_dong, dia_chi_sau_obj).
   */
  function openEditModal(row) {
    // ---------------- Dữ liệu khởi tạo ----------------
    const loai = inferLoai(row);
    // dia_chi_sau_obj: địa chỉ sau chuyển đi dạng JSON; loai = 'trong_nuoc' (chi_tiet/xa/tinh)
    // hoặc 'nuoc_ngoai' (quoc_gia/chi_tiet)
    const addr = row.dia_chi_sau_obj || { loai: 'trong_nuoc', chi_tiet: '', xa: '', tinh: '' };
    const modeInit = addr.loai === 'nuoc_ngoai' ? 'nuoc_ngoai' : 'trong_nuoc';

    // ---------------- Khung HTML modal (mọi giá trị động đều qua esc()) ----------------
    const modal = el(`<div class="nk-modal open"><div class="nk-modal-box">
      <div class="nk-modal-head">
        <span>Chỉnh sửa biến động${row.ho_ten ? ' – ' + esc(row.ho_ten) : ''}</span>
        <button type="button" class="nk-x" aria-label="Đóng">&times;</button>
      </div>
      <div class="nk-modal-error" hidden></div>
      <div class="nk-modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Lý do xóa *</label>
            <select class="form-control" data-f="loai">
              <option value="chuyen_di">Chuyển đi</option>
              <option value="qua_doi">Qua đời</option>
              <option value="khac">Khác</option>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Ngày xóa *</label>
            <input type="date" class="form-control" data-f="ngay_xoa" value="${esc(row.ngay_bien_dong || '')}">
          </div>
        </div>
        <div class="form-group mt-8" data-box="chuyen_di">
          <label class="form-label">Địa chỉ chuyển đi *</label>
          <div class="addr">
            <div class="addr-modes">
              <label class="chip"><input type="radio" name="bd_am" value="trong_nuoc"> Địa chỉ trong nước</label>
              <label class="chip"><input type="radio" name="bd_am" value="nuoc_ngoai"> Nước ngoài</label>
            </div>
            <div class="addr-vn form-grid col-3">
              <div class="form-group"><label class="form-label">Địa chỉ chi tiết</label><input class="form-control" data-f="chi_tiet"></div>
              <div class="form-group"><label class="form-label">Xã/Phường</label><input class="form-control" data-f="xa"></div>
              <div class="form-group"><label class="form-label">Tỉnh/Thành phố</label><input class="form-control" data-f="tinh"></div>
            </div>
            <div class="addr-fr form-grid">
              <div class="form-group"><label class="form-label">Quốc gia</label>
                <select class="form-control" data-f="quoc_gia"><option value="">-- Chọn quốc gia --</option>${COUNTRIES.map(c => `<option>${esc(c)}</option>`).join('')}</select>
              </div>
              <div class="form-group"><label class="form-label">Chi tiết</label><input class="form-control" data-f="chi_tiet_fr"></div>
            </div>
          </div>
        </div>
        <div class="form-group mt-8" data-box="khac" hidden>
          <label class="form-label">Ghi rõ lý do *</label>
          <textarea class="form-control" data-f="ghi_chu" rows="2"></textarea>
        </div>
      </div>
      <div class="nk-modal-foot">
        <button type="button" class="btn btn-outline" data-act="cancel">Hủy</button>
        <button type="button" class="btn btn-primary" data-act="save">Lưu thay đổi</button>
      </div>
    </div></div>`);

    // ---------------- Tham chiếu phần tử & hàm đồng bộ hiển thị ----------------
    // f(k): lấy control theo thuộc tính data-f
    const f = k => $(`[data-f=${k}]`, modal);
    const errEl = $('.nk-modal-error', modal);
    const radios = $$('input[name="bd_am"]', modal);
    const vn = $('.addr-vn', modal), fr = $('.addr-fr', modal);

    const getMode = () => (radios.find(r => r.checked) || {}).value || 'trong_nuoc';
    // syncAddr: chỉ hiện khối địa chỉ trong nước HOẶC nước ngoài theo radio đang chọn
    const syncAddr = () => { vn.hidden = getMode() !== 'trong_nuoc'; fr.hidden = getMode() !== 'nuoc_ngoai'; };
    // syncReason: "chuyển đi" cần địa chỉ; "khác" cần ghi rõ lý do; "qua đời" không cần thêm
    const syncReason = () => {
      $('[data-box=chuyen_di]', modal).hidden = f('loai').value !== 'chuyen_di';
      $('[data-box=khac]', modal).hidden = f('loai').value !== 'khac';
    };

    // ---------------- Điền dữ liệu hiện có vào form ----------------
    f('loai').value = loai;
    if (loai === 'khac') f('ghi_chu').value = row.ly_do || '';
    radios.forEach(r => { r.checked = r.value === modeInit; r.addEventListener('change', syncAddr); });
    if (modeInit === 'trong_nuoc') {
      f('chi_tiet').value = addr.chi_tiet || '';
      f('xa').value = addr.xa || '';
      f('tinh').value = addr.tinh || '';
    } else {
      f('quoc_gia').value = addr.quoc_gia || '';
      f('chi_tiet_fr').value = addr.chi_tiet || '';
    }
    syncAddr();
    syncReason();
    f('loai').addEventListener('change', syncReason);

    // ---------------- Đóng modal ----------------
    const close = () => modal.remove();
    $('.nk-x', modal).onclick = close;
    $('[data-act=cancel]', modal).onclick = close;

    // ---------------- Lưu thay đổi ----------------
    // Gửi JSON { id, ly_do: {loai, ngay_xoa, ghi_chu, dia_chi_chuyen_di} }; server kiểm tra quyền/hợp lệ.
    $('[data-act=save]', modal).onclick = async function () {
      errEl.hidden = true;
      this.disabled = true; // chống bấm lặp khi đang gửi
      try {
        const curLoai = f('loai').value;
        // Chỉ lý do "chuyển đi" mới có địa chỉ; các loại khác gửi null
        let diaChi = null;
        if (curLoai === 'chuyen_di') {
          diaChi = getMode() === 'nuoc_ngoai'
            ? { loai: 'nuoc_ngoai', quoc_gia: f('quoc_gia').value, chi_tiet: f('chi_tiet_fr').value }
            : { loai: 'trong_nuoc', chi_tiet: f('chi_tiet').value, xa: f('xa').value, tinh: f('tinh').value };
        }
        const res = await fetch(`${API}?action=sua_bien_dong`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            id: row.id,
            ly_do: { loai: curLoai, ngay_xoa: f('ngay_xoa').value, ghi_chu: f('ghi_chu').value, dia_chi_chuyen_di: diaChi },
          }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Không thể cập nhật.');
        window.location.reload(); // tải lại để bảng hiển thị dữ liệu mới
      } catch (e) {
        // Hiển thị lỗi (từ server hoặc mạng) ngay trong modal và cho phép thử lại
        errEl.textContent = e.message;
        errEl.hidden = false;
        this.disabled = false;
      }
    };

    document.body.appendChild(modal);
  }

  // ---------------- Bắt sự kiện bấm nút sửa (event delegation) ----------------
  // Gắn một listener ở document để cũng hoạt động với các dòng bảng được dựng động.
  // data-row chứa JSON bản ghi do PHP in ra.
  document.addEventListener('click', e => {
    const btn = e.target.closest('.btn-edit-bd');
    if (!btn) return;
    try { openEditModal(JSON.parse(btn.dataset.row)); } catch (err) { alert('Không đọc được dữ liệu bản ghi.'); }
  });
})();
