<?php
// ============================================================
// src/kinhDoanh.php - Trang quản lý cơ sở kinh doanh theo ấp
// Vai trò : Giao diện quản lý hộ kinh doanh/doanh nghiệp thuộc ấp của cán bộ đang đăng nhập
// Phụ thuộc: includes/bootstrap.php, Auth, Database, KinhDoanhService, Layout,
//            api/kinh_doanh.php (CRUD AJAX), api/export.php (xuất CSV)
// Luồng chính: Kiểm tra quyền cán bộ -> nạp thống kê 4 thẻ theo ấp -> render 2 tab
//              (Có đăng ký / Không đăng ký) -> JS tải dữ liệu phân trang & CRUD qua AJAX
// ============================================================

// ---------------- Khởi tạo, phân quyền & tải thống kê ban đầu ----------------
require_once __DIR__ . '/../includes/bootstrap.php';
// Chỉ cho phép cán bộ đã đăng nhập truy cập; dữ liệu tự động giới hạn theo ấp quản lý
Auth::requireCanBo();

$ap    = Auth::ap();
// Lấy số liệu tổng quan 4 nhóm (có ĐK, không ĐK, đang hoạt động, chấm dứt) theo ấp
$stats = (new KinhDoanhService(Database::connection(), $ap, Auth::id()))->stats();

// Render khung giao diện chuẩn (sidebar, topbar) và đánh dấu menu 'kinhdoanh' đang chọn
Layout::start(['title' => 'Quản lý Kinh Doanh', 'breadcrumb' => 'Danh sách Kinh doanh', 'active' => 'kinhdoanh']);
?>
      <!-- ---------------- Thanh tiêu đề & thao tác chính ---------------- -->
      <div class="content-header">
        <h1 class="content-title">Quản lý Hộ Kinh Doanh / Doanh Nghiệp - Ấp <?= $ap ?></h1>
        <div class="content-actions">
          <!-- Dùng hash #modal-kd-add để mở modal bằng CSS :target (không cần thư viện JS) -->
          <a href="#modal-kd-add" class="btn btn-primary">+ Thêm cơ sở KD</a>
          <!-- Xuất file CSV theo đúng tab và bộ lọc hiện tại -->
          <button type="button" class="btn btn-outline" onclick="xuatExcelKD()">Xuất Excel (CSV)</button>
        </div>
      </div>

      <!-- ---------------- 4 thẻ thống kê tổng quan kinh doanh ---------------- -->
      <div class="stats-grid">
        <div class="stat-card info">
          <div class="stat-info">
            <div class="stat-value"><?= $stats['co_dk'] ?></div>
            <div class="stat-label">Có Đăng Ký</div>
          </div>
        </div>
        <div class="stat-card warning">
          <div class="stat-info">
            <div class="stat-value"><?= $stats['khong_dk'] ?></div>
            <div class="stat-label">Không Đăng Ký</div>
          </div>
        </div>
        <div class="stat-card success">
          <div class="stat-info">
            <div class="stat-value"><?= $stats['hoat_dong'] ?></div>
            <div class="stat-label">Đang hoạt động</div>
          </div>
        </div>
        <div class="stat-card danger">
          <div class="stat-info">
            <div class="stat-value"><?= $stats['cham_dut'] ?></div>
            <div class="stat-label">Chấm dứt</div>
          </div>
        </div>
      </div>

      <!-- ---------------- Vùng danh sách chia 2 tab (CSS radio-tab) ---------------- -->
      <div class="card">
        <div class="card-body">
          <!-- Dùng input radio ẩn để chuyển tab thuần CSS; JS bắt sự kiện change để nạp AJAX -->
          <input type="radio" name="kd-tab" id="tab-kd1" class="tab-radio" checked>
          <input type="radio" name="kd-tab" id="tab-kd2" class="tab-radio">

          <div class="tab-nav">
            <label for="tab-kd1" class="tab-label">Có Đăng ký kinh doanh</label>
            <label for="tab-kd2" class="tab-label">Không có đăng ký</label>
          </div>

          <div class="tab-panels mt-8">
            <!-- TAB 1: Cơ sở có đăng ký (Hộ kinh doanh, Doanh nghiệp) - gồm 10 cột -->
            <div class="tab-panel" id="panel-kd1">
              <!-- Bộ lọc tìm kiếm (debounce) & lọc trạng thái cho tab Có đăng ký -->
              <div class="toolbar flex-between">
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                  <div class="search-wrap">
                    <input type="text" id="q-codk" class="search-input" placeholder="Tìm Tên, Mã HKD, MST...">
                  </div>
                  <select id="tt-codk" class="form-control" style="width:160px;padding:6px 10px;">
                    <option value="">Tất cả trạng thái</option>
                    <option value="dang_hoat_dong">Đang hoạt động</option>
                    <option value="tam_ngung">Tạm ngưng</option>
                    <option value="cham_dut">Chấm dứt</option>
                  </select>
                </div>
              </div>
              <!-- Bảng dữ liệu cơ sở có đăng ký -->
              <div class="table-wrap">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th class="col-stt">STT</th>
                      <th>Mã HKD/MST</th>
                      <th>Loại hình</th>
                      <th>Tên cơ sở</th>
                      <th>Trạng thái</th>
                      <th>Tổng LD</th>
                      <th>Ngành nghề</th>
                      <th>Chủ cơ sở</th>
                      <th>Số ĐT</th>
                      <th class="col-actions">Thao tác</th>
                    </tr>
                  </thead>
                  <!-- Nội dung tbody được JS render động từ api/kinh_doanh.php?action=list -->
                  <tbody id="table-codk">
                    <tr><td colspan="10" class="text-center text-muted" style="padding:20px;">Đang tải...</td></tr>
                  </tbody>
                </table>
              </div>
              <!-- Thanh phân trang cho tab Có đăng ký -->
              <div id="page-codk"></div>
            </div>

            <!-- TAB 2: Cơ sở không đăng ký - bỏ cột Mã HKD/MST và Loại hình (8 cột) -->
            <div class="tab-panel" id="panel-kd2">
              <!-- Bộ lọc tìm kiếm & trạng thái cho tab Không đăng ký -->
              <div class="toolbar flex-between">
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                  <div class="search-wrap">
                    <input type="text" id="q-khongdk" class="search-input" placeholder="Tìm Tên cơ sở...">
                  </div>
                  <select id="tt-khongdk" class="form-control" style="width:160px;padding:6px 10px;">
                    <option value="">Tất cả trạng thái</option>
                    <option value="dang_hoat_dong">Đang hoạt động</option>
                    <option value="tam_ngung">Tạm ngưng</option>
                    <option value="cham_dut">Chấm dứt</option>
                  </select>
                </div>
              </div>
              <!-- Bảng dữ liệu cơ sở không đăng ký -->
              <div class="table-wrap">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th class="col-stt">STT</th>
                      <th>Tên cơ sở</th>
                      <th>Trạng thái</th>
                      <th>Tổng LD</th>
                      <th>Ngành nghề / Chi tiết</th>
                      <th>Chủ cơ sở</th>
                      <th>Số ĐT</th>
                      <th class="col-actions">Thao tác</th>
                    </tr>
                  </thead>
                  <tbody id="table-khongdk">
                    <tr><td colspan="8" class="text-center text-muted" style="padding:20px;">Đang tải...</td></tr>
                  </tbody>
                </table>
              </div>
              <!-- Thanh phân trang cho tab Không đăng ký -->
              <div id="page-khongdk"></div>
            </div>
          </div>
        </div>
      </div>
<?php Layout::closeMain(); ?>

<!-- ============================================================
     MODAL: Thêm / Sửa Cơ sở Kinh Doanh
     Dùng chung 1 form: #kd-id rỗng => Thêm mới; có ID => Cập nhật
     ============================================================ -->
<div id="modal-kd-add" class="modal-overlay">
  <div class="modal-box">
    <div class="modal-header">
      <div class="modal-title" id="modal-kd-title">Thêm thông tin Kinh Doanh</div>
      <a href="#" class="modal-close">&times;</a>
    </div>
    <div class="modal-body">
      <div class="form-grid">
        <!-- Trường ẩn phân biệt chế độ Thêm mới (rỗng) và Chỉnh sửa (có id) -->
        <input type="hidden" id="kd-id">
        <div class="form-section-title">Thông tin cơ sở</div>
        <div class="form-group full">
          <label class="form-label">Tên cơ sở <span class="text-danger">*</span></label>
          <input type="text" id="kd-ten" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Loại hình</label>
          <select id="kd-loai" class="form-control">
            <option value="ho_kinh_doanh">Hộ kinh doanh</option>
            <option value="doanh_nghiep">Doanh nghiệp</option>
            <option value="khong_dang_ky">Không đăng ký</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Trạng thái</label>
          <select id="kd-trangthai" class="form-control">
            <option value="dang_hoat_dong">Đang hoạt động</option>
            <option value="tam_ngung">Tạm ngưng</option>
            <option value="cham_dut">Chấm dứt</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Mã HKD</label>
          <input type="text" id="kd-mahkd" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Mã số thuế</label>
          <input type="text" id="kd-mst" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Ngành nghề / Mô tả</label>
          <input type="text" id="kd-nganh" class="form-control" placeholder="VD: Bán lẻ tạp hóa">
        </div>
        <div class="form-group">
          <label class="form-label">Tổng lao động</label>
          <input type="number" id="kd-laodong" class="form-control" value="1" min="0">
        </div>
        <div class="form-section-title mt-8">Thông tin chủ cơ sở</div>
        <div class="form-group">
          <label class="form-label">Tên chủ cơ sở <span class="text-danger">*</span></label>
          <input type="text" id="kd-chu" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">CCCD chủ cơ sở</label>
          <input type="text" id="kd-cccd" class="form-control" placeholder="Số CCCD (12 chữ số)">
        </div>
        <div class="form-group">
          <label class="form-label">Số Điện Thoại</label>
          <input type="text" id="kd-sdt" class="form-control">
        </div>
        <div class="form-group full">
          <label class="form-label">Địa chỉ tại ấp <span class="text-danger">*</span></label>
          <input type="text" id="kd-diachi" class="form-control" required>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <a href="#" class="btn btn-outline" id="btn-huy-kd">Hủy</a>
      <button onclick="submitKD()" class="btn btn-primary">Lưu thông tin</button>
    </div>
  </div>
</div>

<!-- ---------------- Toast thông báo kết quả thao tác ---------------- -->
<div id="toast" style="display:none;position:fixed;bottom:24px;right:24px;padding:12px 20px;border-radius:8px;font-size:13px;z-index:999;box-shadow:0 4px 16px rgba(0,0,0,0.2);color:white;">
  <span id="toast-msg"></span>
</div>

<!-- ============================================================
     JAVASCRIPT XỬ LÝ SỰ KIỆN, PHÂN TRANG & AJAX
     ============================================================ -->
<script>
// ---------------- Bảng ánh xạ mã DB sang nhãn hiển thị ----------------
// Ánh xạ mã trạng thái hoạt động sang HTML badge màu tương ứng
const trangThaiLabel = {
  dang_hoat_dong: '<span class="badge badge-success">Đang hoạt động</span>', // Đang kinh doanh bình thường
  tam_ngung: '<span class="badge badge-warning">Tạm ngưng</span>',           // Tạm dừng hoạt động có thời hạn
  cham_dut: '<span class="badge badge-danger">Chấm dứt</span>',              // Ngừng hoạt động hẳn
};
// Ánh xạ mã loại hình kinh doanh sang tên tiếng Việt
const loaiLabel = {
  ho_kinh_doanh: 'Hộ kinh doanh',   // Hộ cá thể có giấy phép ĐKKD
  doanh_nghiep: 'Doanh nghiệp',     // Công ty/doanh nghiệp có MST
  khong_dang_ky: 'Không đăng ký',   // Kinh doanh nhỏ lẻ chưa đăng ký
};

// ---------------- Tiện ích giao diện (Toast & Reset Form) ----------------
/**
 * Hiển thị thông báo nổi (toast) góc dưới phải và tự ẩn sau 3 giây.
 * @param {string} msg Nội dung thông báo
 * @param {boolean} [ok=true] true: nền xanh thành công; false: nền đỏ báo lỗi
 */
function showToast(msg, ok=true) {
  const t = document.getElementById('toast');
  t.style.background = ok ? '#2e7d32' : '#c62828';
  // Dùng textContent thay vì innerHTML để tránh XSS khi hiển thị thông báo
  document.getElementById('toast-msg').textContent = msg;
  t.style.display = 'block';
  setTimeout(() => t.style.display='none', 3000);
}

/**
 * Xóa trắng các trường nhập và đặt lại giá trị mặc định cho modal Thêm mới.
 */
function resetKDForm() {
  ['kd-id','kd-ten','kd-mahkd','kd-mst','kd-nganh','kd-chu','kd-cccd','kd-sdt','kd-diachi'].forEach(id => {
    document.getElementById(id).value = '';
  });
  document.getElementById('kd-loai').value = 'ho_kinh_doanh';
  document.getElementById('kd-trangthai').value = 'dang_hoat_dong';
  document.getElementById('kd-laodong').value = '1';
  document.getElementById('modal-kd-title').textContent = 'Thêm thông tin Kinh Doanh';
}

// Đảm bảo mỗi lần mở modal Thêm hoặc bấm Hủy thì form không giữ dữ liệu cũ của lần Sửa trước
document.querySelector('a[href="#modal-kd-add"]').addEventListener('click', resetKDForm);
document.getElementById('btn-huy-kd').addEventListener('click', resetKDForm);

// ---------------- Tải danh sách & phân trang qua AJAX ----------------
/**
 * Nạp danh sách cơ sở kinh doanh theo tab, từ khóa, trạng thái và trang hiện tại.
 * @param {'co_dk'|'khong_dk'} loai Nhóm tab cần tải
 * @param {number} [page=1] Số trang (mỗi trang 20 bản ghi theo cấu hình API)
 */
async function loadKD(loai, page=1) {
  // Quy đổi tên loại API sang hậu tố ID DOM tương ứng của 2 tab
  const key = loai === 'co_dk' ? 'codk' : 'khongdk';
  const q = document.getElementById(`q-${key}`)?.value || '';
  const tt = document.getElementById(`tt-${key}`)?.value || '';
  const res = await fetch(`../api/kinh_doanh.php?action=list&loai=${loai}&page=${page}&q=${encodeURIComponent(q)}&trang_thai=${encodeURIComponent(tt)}`);
  const data = await res.json();
  if (!data.success) return;

  const rows = data.data.rows;
  const total = data.data.total;
  const tbody = document.getElementById(`table-${key}`);
  const pageDiv = document.getElementById(`page-${key}`);
  const isCoDK = loai === 'co_dk';

  // Hiển thị dòng trống đúng số cột của từng bảng (10 cột cho Có ĐK, 8 cột cho Không ĐK)
  if (!rows.length) {
    const cols = isCoDK ? 10 : 8;
    tbody.innerHTML = `<tr><td colspan="${cols}" class="text-center text-muted" style="padding:20px;">Không có dữ liệu.</td></tr>`;
    pageDiv.innerHTML = '';
    return;
  }

  let html = '';
  rows.forEach((r, i) => {
    // Tính STT liên tục qua các trang (pageSize cố định = 20 khớp với backend)
    const stt = (page-1)*20 + i + 1;
    const ts = trangThaiLabel[r.trang_thai] || r.trang_thai;
    if (isCoDK) {
      // Ưu tiên hiển thị Mã HKD, nếu có thêm MST thì hiện phụ bên dưới để tiết kiệm cột
      const mahkd = r.ma_hkd ? `${r.ma_hkd}${r.ma_so_thue?'<br><small class="text-muted">MST: '+r.ma_so_thue+'</small>':''}` : (r.ma_so_thue || '—');
      html += `<tr>
        <td class="col-stt">${stt}</td>
        <td>${mahkd}</td>
        <td>${loaiLabel[r.loai_hinh]||r.loai_hinh}</td>
        <td><b>${r.ten_co_so}</b></td>
        <td>${ts}</td>
        <td class="text-center">${r.tong_lao_dong}</td>
        <td>${r.nganh_nghe||'—'}</td>
        <td>${r.chu_co_so}</td>
        <td>${r.so_dien_thoai||'—'}</td>
        <td class="col-actions">
          <button onclick="suaKD(${r.id})" class="btn btn-xs btn-outline">Sửa</button>
          <button onclick="xoaKD(${r.id},'${r.ten_co_so}')" class="btn btn-xs btn-danger">Xóa</button>
        </td>
      </tr>`;
    } else {
      html += `<tr>
        <td class="col-stt">${stt}</td>
        <td><b>${r.ten_co_so}</b></td>
        <td>${ts}</td>
        <td class="text-center">${r.tong_lao_dong}</td>
        <td>${r.nganh_nghe||'—'}</td>
        <td>${r.chu_co_so}</td>
        <td>${r.so_dien_thoai||'—'}</td>
        <td class="col-actions">
          <button onclick="suaKD(${r.id})" class="btn btn-xs btn-outline">Sửa</button>
          <button onclick="xoaKD(${r.id},'${r.ten_co_so}')" class="btn btn-xs btn-danger">Xóa</button>
        </td>
      </tr>`;
    }
  });
  tbody.innerHTML = html;

  // Dựng thanh phân trang theo tổng số bản ghi trả về từ server
  const totalPages = Math.ceil(total/20);
  let pHtml = '<div class="pagination">';
  for (let i=1; i<=totalPages; i++) {
    pHtml += `<a href="#" onclick="loadKD('${loai}',${i});return false;" class="page-btn ${i===page?'active':''}">${i}</a>`;
  }
  pageDiv.innerHTML = pHtml + '</div>';
}

// ---------------- Sự kiện chuyển tab & lọc dữ liệu ----------------
// Chỉ nạp dữ liệu tab thứ 2 khi người dùng thực sự chuyển sang (lazy load)
document.getElementById('tab-kd1').addEventListener('change', () => loadKD('co_dk'));
document.getElementById('tab-kd2').addEventListener('change', () => loadKD('khong_dk'));

// Debounce 400ms cho ô tìm kiếm nhằm hạn chế gọi API liên tục khi đang gõ; đổi trạng thái tải ngay
let kdTimer;
['codk','khongdk'].forEach(key => {
  const el = document.getElementById(`q-${key}`);
  if (el) el.addEventListener('input', function() {
    clearTimeout(kdTimer);
    const loai = key==='codk' ? 'co_dk' : 'khong_dk';
    kdTimer = setTimeout(() => loadKD(loai, 1), 400);
  });
  const ttEl = document.getElementById(`tt-${key}`);
  if (ttEl) ttEl.addEventListener('change', function() {
    const loai = key==='codk' ? 'co_dk' : 'khong_dk';
    loadKD(loai, 1);
  });
});

// Khởi động: tải sẵn danh sách tab Có đăng ký (tab mặc định đang checked)
loadKD('co_dk');

// ---------------- Nghiệp vụ CRUD (Thêm / Sửa / Xóa) & Xuất CSV ----------------
/**
 * Thu thập dữ liệu modal, kiểm tra trường bắt buộc và gửi yêu cầu Thêm/Sửa lên API.
 */
async function submitKD() {
  const id = document.getElementById('kd-id').value;
  // Có id => cập nhật bản ghi cũ; rỗng => tạo mới
  const action = id ? 'edit' : 'add';
  const body = {
    id,
    ten_co_so:    document.getElementById('kd-ten').value,
    loai_hinh:    document.getElementById('kd-loai').value,
    trang_thai:   document.getElementById('kd-trangthai').value,
    ma_hkd:       document.getElementById('kd-mahkd').value,
    ma_so_thue:   document.getElementById('kd-mst').value,
    nganh_nghe:   document.getElementById('kd-nganh').value,
    tong_lao_dong:document.getElementById('kd-laodong').value,
    chu_co_so:    document.getElementById('kd-chu').value,
    so_cccd_chu:  document.getElementById('kd-cccd').value,
    so_dien_thoai:document.getElementById('kd-sdt').value,
    dia_chi_tai_ap:document.getElementById('kd-diachi').value,
  };
  // Kiểm tra tối thiểu 3 trường bắt buộc phía client trước khi gửi request
  if (!body.ten_co_so || !body.chu_co_so || !body.dia_chi_tai_ap) {
    showToast('Vui lòng điền đầy đủ thông tin bắt buộc!', false); 
    return;
  }
  const res = await fetch(`../api/kinh_doanh.php?action=${action}`, {
    method:'POST', 
    headers:{'Content-Type':'application/json'}, 
    body: JSON.stringify(body)
  });
  const data = await res.json();
  showToast(data.message, data.success);
  if (data.success) { 
    // Xóa hash để đóng modal, sau đó reload trang nhằm cập nhật luôn 4 thẻ thống kê PHP
    window.location.hash=''; 
    setTimeout(() => location.reload(), 800); 
  }
}

/**
 * Lấy chi tiết 1 cơ sở kinh doanh từ API, điền vào form và mở modal ở chế độ Sửa.
 * @param {number} id ID bản ghi cơ sở kinh doanh
 */
async function suaKD(id) {
  const res = await fetch(`../api/kinh_doanh.php?action=get&id=${id}`);
  const data = await res.json();
  if (!data.success) return;
  const r = data.data;

  document.getElementById('kd-id').value        = r.id;
  document.getElementById('kd-ten').value       = r.ten_co_so;
  document.getElementById('kd-loai').value      = r.loai_hinh;
  document.getElementById('kd-trangthai').value = r.trang_thai;
  document.getElementById('kd-mahkd').value     = r.ma_hkd || '';
  document.getElementById('kd-mst').value       = r.ma_so_thue || '';
  document.getElementById('kd-nganh').value     = r.nganh_nghe || '';
  document.getElementById('kd-laodong').value   = r.tong_lao_dong;
  document.getElementById('kd-chu').value       = r.chu_co_so;
  document.getElementById('kd-cccd').value      = r.so_cccd_chu || '';
  document.getElementById('kd-sdt').value       = r.so_dien_thoai || '';
  document.getElementById('kd-diachi').value    = r.dia_chi_tai_ap || '';
  document.getElementById('modal-kd-title').textContent = 'Sửa thông tin Kinh Doanh';
  // Gán hash để kích hoạt CSS :target mở modal
  window.location.hash = 'modal-kd-add';
}

/**
 * Xác nhận và gửi yêu cầu xóa cơ sở kinh doanh lên API.
 * @param {number} id ID cơ sở cần xóa
 * @param {string} ten Tên cơ sở hiển thị trong hộp thoại xác nhận
 */
async function xoaKD(id, ten) {
  if (!confirm(`Xóa cơ sở "${ten}"? Thao tác không thể hoàn tác!`)) return;
  const res = await fetch('../api/kinh_doanh.php?action=delete', {
    method:'POST', 
    headers:{'Content-Type':'application/json'}, 
    body: JSON.stringify({id})
  });
  const data = await res.json();
  showToast(data.message, data.success);
  // Reload toàn trang để đồng bộ lại cả bảng dữ liệu lẫn 4 thẻ thống kê
  if (data.success) setTimeout(() => location.reload(), 800);
}

/**
 * Chuyển hướng tải file CSV theo đúng tab đang chọn và điều kiện lọc hiện tại.
 */
function xuatExcelKD() {
  const isKhongDk = document.getElementById('tab-kd2').checked;
  const loai = isKhongDk ? 'khong_dk' : 'co_dk';
  const q = document.getElementById(isKhongDk ? 'q-khongdk' : 'q-codk').value.trim();
  const trang_thai = document.getElementById(isKhongDk ? 'tt-khongdk' : 'tt-codk').value;
  const qs = new URLSearchParams({ type: 'kinhdoanh', loai, q, trang_thai }).toString();
  window.location.href = `../api/export.php?${qs}`;
}
</script>
<?php Layout::finish(); ?>
