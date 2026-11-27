<?php
// ============================================================
// admin.php - Trang Quản trị: Quản lý Tài khoản Cán bộ Ấp
// Vai trò : Giao diện quản trị hệ thống dành riêng cho Admin để tạo, sửa, khóa/mở tài khoản cán bộ
// Phụ thuộc: includes/bootstrap.php, Auth, Database, UserService, Layout, api/admin.php (AJAX CRUD)
// Luồng chính: Kiểm tra quyền Admin -> nạp thống kê 3 thẻ -> render khung bảng & modal
//              -> JS tải danh sách phân trang, tìm kiếm debounce, lọc ấp và CRUD qua AJAX
// ============================================================

// ---------------- Khởi tạo, kiểm tra quyền Admin & lấy thống kê ----------------
require_once __DIR__ . '/includes/bootstrap.php';
// Chặn toàn bộ tài khoản không phải Admin truy cập trang quản trị
Auth::requireAdmin();

// Thống kê nhanh tổng tài khoản, đang hoạt động và đã khóa
$stats = (new UserService(Database::connection(), Auth::id()))->stats();

// Khởi tạo layout chuẩn và đánh dấu mục 'admin' trên thanh điều hướng
Layout::start(['title' => 'Quản trị', 'breadcrumb' => 'Quản trị hệ thống (Admin)', 'active' => 'admin']);
?>
        <!-- ---------------- Thanh tiêu đề & nút thêm tài khoản ---------------- -->
        <div class="content-header">
          <h1 class="content-title">Quản lý Tài khoản người dùng</h1>
          <div class="content-actions">
            <!-- Nút mở modal thêm tài khoản mới (dùng anchor hash #modal-add kích hoạt CSS :target) -->
            <a href="#modal-add" class="btn btn-primary">+ Thêm tài khoản</a>
          </div>
        </div>

        <!-- ---------------- Thống kê nhanh (3 thẻ từ biến $stats PHP) ---------------- -->
        <div class="stats-grid">
          <div class="stat-card info">
            <div class="stat-info">
              <div class="stat-value"><?= $stats['tong'] ?></div>
              <div class="stat-label">Tổng tài khoản</div>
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
              <div class="stat-value"><?= $stats['khoa'] ?></div>
              <div class="stat-label">Đã khóa</div>
            </div>
          </div>
        </div>

        <!-- ---------------- Bảng danh sách tài khoản cán bộ (tải AJAX) ---------------- -->
        <div class="card">
          <div class="card-header">
            <div class="card-title">Danh sách tài khoản Cán bộ ấp</div>
          </div>
          <div class="card-body">

            <!-- Bộ lọc: ô tìm kiếm theo thời gian thực (debounce) + dropdown lọc theo ấp -->
            <div class="toolbar">
              <div class="search-wrap">
                <input type="text" id="search-user" class="search-input" placeholder="Tìm tên đăng nhập, họ tên...">
              </div>
              <select id="filter-ap" class="filter-select">
                <option value="">Tất cả ấp</option>
                <option value="1">Ấp 1</option>
                <option value="2">Ấp 2</option>
                <option value="3">Ấp 3</option>
                <option value="4">Ấp 4</option>
              </select>
            </div>

            <!-- Bảng dữ liệu tài khoản -->
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th class="col-stt">STT</th>
                    <th>Tên đăng nhập</th>
                    <th>Họ và tên</th>
                    <th>Chức vụ</th>
                    <th>Ấp quản lý</th>
                    <th>Trạng thái</th>
                    <th>Ngày tạo</th>
                    <th class="col-actions">Thao tác</th>
                  </tr>
                </thead>
                <!-- Nội dung tbody được hàm loadUsers() render động sau khi gọi api/admin.php -->
                <tbody id="table-users">
                  <tr>
                    <td colspan="8" class="text-center text-muted" style="padding:20px;">Đang tải...</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <!-- Khu vực phân trang được JS dựng động theo tổng số bản ghi -->
            <div id="page-users"></div>
          </div>
        </div>
<?php Layout::closeMain(); ?>

  <!-- ============================================================
       MODAL: Form Thêm / Sửa tài khoản cán bộ
       Hiển thị khi URL có hash #modal-add (CSS :target)
       Dùng chung cho cả Thêm mới (#user-id rỗng) lẫn Sửa (có ID)
       ============================================================ -->
  <div id="modal-add" class="modal-overlay">
    <div class="modal-box">
      <div class="modal-header">
        <!-- Tiêu đề modal thay đổi động bởi JS: "Thêm..." hoặc "Sửa..." -->
        <div class="modal-title" id="modal-title">Thêm tài khoản Cán bộ ấp</div>
        <a href="#" class="modal-close">&times;</a>
      </div>
      <div class="modal-body">
        <div class="form-grid">
          <!-- Input ẩn chứa ID khi đang ở chế độ sửa (rỗng khi thêm mới) -->
          <input type="hidden" id="user-id">

          <div class="form-group">
            <label class="form-label">Tên đăng nhập <span class="text-danger">*</span></label>
            <!-- Khi sửa sẽ khóa readonly vì username là định danh đăng nhập không đổi -->
            <input type="text" id="user-username" class="form-control" placeholder="VD: nva.ap1" required>
          </div>
          <div class="form-group">
            <label class="form-label">Mật khẩu <span class="text-danger">*</span></label>
            <!-- Khi sửa: để trống = giữ nguyên mật khẩu cũ ở phía server -->
            <input type="password" id="user-password" class="form-control" placeholder="Để trống = không đổi khi sửa">
          </div>
          <div class="form-group">
            <label class="form-label">Họ và tên <span class="text-danger">*</span></label>
            <input type="text" id="user-hoten" class="form-control" placeholder="Nguyễn Văn A" required>
          </div>
          <div class="form-group">
            <label class="form-label">Chức vụ <span class="text-danger">*</span></label>
            <input type="text" id="user-chucvu" class="form-control" placeholder="Trưởng ấp, Công an ấp..." required>
          </div>
          <div class="form-group">
            <label class="form-label">Ấp quản lý <span class="text-danger">*</span></label>
            <!-- Ấp được gán ở đây quyết định phạm vi dữ liệu dân cư/kinh doanh cán bộ được xem -->
            <select id="user-ap" class="form-control" required>
              <option value="">-- Chọn ấp --</option>
              <option value="1">Ấp 1</option>
              <option value="2">Ấp 2</option>
              <option value="3">Ấp 3</option>
              <option value="4">Ấp 4</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Trạng thái</label>
            <select id="user-trangthai" class="form-control">
              <option value="1">Hoạt động</option>
              <option value="0">Khóa</option>
            </select>
          </div>
          <div class="form-group full">
            <label class="form-label">Ghi chú</label>
            <textarea id="user-ghichu" class="form-control" placeholder="Ghi chú thêm..."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <a href="#" class="btn btn-outline" id="btn-huy">Hủy</a>
        <button onclick="submitUser()" class="btn btn-primary">Lưu thông tin</button>
      </div>
    </div>
  </div>

  <!-- ---------------- Toast thông báo nổi góc dưới phải ---------------- -->
  <div id="toast" style="display:none;position:fixed;bottom:24px;right:24px;padding:12px 20px;border-radius:8px;font-size:13px;z-index:999;box-shadow:0 4px 16px rgba(0,0,0,0.2);color:white;">
    <span id="toast-msg"></span>
  </div>

  <!-- ============================================================
       JAVASCRIPT XỬ LÝ SỰ KIỆN, PHÂN TRANG & AJAX
       ============================================================ -->
  <script>
    // ---------------- Tiện ích giao diện (Toast & Reset Form) ----------------
    /**
     * Hiển thị thông báo nổi (toast) góc dưới phải và tự động ẩn sau 3 giây.
     * @param {string} msg Nội dung thông báo
     * @param {boolean} [ok=true] true: màu xanh thành công; false: màu đỏ báo lỗi
     */
    function showToast(msg, ok = true) {
      const t = document.getElementById('toast');
      t.style.background = ok ? '#2e7d32' : '#c62828';
      // Dùng textContent thay vì innerHTML để chống XSS
      document.getElementById('toast-msg').textContent = msg;
      t.style.display = 'block';
      setTimeout(() => t.style.display = 'none', 3000);
    }

    /**
     * Đặt lại form modal về trạng thái "Thêm mới", mở khóa trường tên đăng nhập.
     */
    function resetForm() {
      document.getElementById('user-id').value = '';
      document.getElementById('user-username').value = '';
      document.getElementById('user-username').readOnly = false; // Cho phép nhập username khi thêm mới
      document.getElementById('user-password').value = '';
      document.getElementById('user-hoten').value = '';
      document.getElementById('user-chucvu').value = '';
      document.getElementById('user-ap').value = '';
      document.getElementById('user-trangthai').value = '1'; // Mặc định: Hoạt động
      document.getElementById('user-ghichu').value = '';
      document.getElementById('modal-title').textContent = 'Thêm tài khoản Cán bộ ấp';
      document.getElementById('user-password').placeholder = 'Mật khẩu mặc định';
    }

    // Reset form khi mở modal Thêm hoặc bấm Hủy để tránh sót dữ liệu từ lần Sửa trước
    document.querySelector('a[href="#modal-add"]').addEventListener('click', resetForm);
    document.getElementById('btn-huy').addEventListener('click', resetForm);

    // ---------------- Tải danh sách & phân trang qua AJAX ----------------
    /**
     * Tải danh sách tài khoản cán bộ theo trang, từ khóa tìm kiếm và bộ lọc ấp.
     * @param {number} [page=1] Số trang cần tải (mỗi trang 20 bản ghi theo API)
     */
    async function loadUsers(page = 1) {
      const q  = document.getElementById('search-user').value;
      const ap = document.getElementById('filter-ap').value;

      const res  = await fetch(`api/admin.php?action=list&page=${page}&q=${encodeURIComponent(q)}&ap=${ap}`);
      const data = await res.json();
      if (!data.success) return;

      const rows  = data.data.rows;
      const total = data.data.total;
      const tbody = document.getElementById('table-users');

      if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted" style="padding:20px;">Không có dữ liệu.</td></tr>';
        document.getElementById('page-users').innerHTML = '';
        return;
      }

      let html = '';
      rows.forEach((u, i) => {
        // Số thứ tự liên tục qua các trang (pageSize cố định = 20 khớp backend)
        const stt  = (page - 1) * 20 + i + 1;
        const ngay = new Date(u.ngay_tao).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric' });

        // Badge trạng thái: xanh = Hoạt động, đỏ = Đã khóa
        const ts = u.trang_thai ?
          '<span class="badge badge-success">Hoạt động</span>' :
          '<span class="badge badge-danger">Đã khóa</span>';

        // Nút đảo trạng thái tương ứng với trạng thái hiện tại của tài khoản
        const btnToggle = u.trang_thai ?
          `<button onclick="toggleUser(${u.id})" class="btn btn-xs btn-danger">Khóa</button>` :
          `<button onclick="toggleUser(${u.id})" class="btn btn-xs btn-success">Mở khóa</button>`;

        html += `<tr>
      <td class="col-stt">${stt}</td>
      <td><b>${u.username}</b></td>
      <td>${u.ho_ten}</td>
      <td>${u.chuc_vu}</td>
      <td>Ấp ${u.ap_quan_ly}</td>
      <td>${ts}</td>
      <td>${ngay}</td>
      <td class="col-actions">
        <button onclick="suaUser(${u.id})" class="btn btn-xs btn-outline">Sửa</button>
        ${btnToggle}
      </td>
    </tr>`;
      });
      tbody.innerHTML = html;

      // Dựng thanh phân trang và đánh dấu trang hiện tại bằng class 'active'
      const totalPages = Math.ceil(total / 20);
      let pHtml = '<div class="pagination">';
      for (let i = 1; i <= totalPages; i++) {
        pHtml += `<a href="#" onclick="loadUsers(${i});return false;" class="page-btn ${i===page?'active':''}">${i}</a>`;
      }
      document.getElementById('page-users').innerHTML = pHtml + '</div>';
    }

    // ---------------- Nghiệp vụ CRUD tài khoản (Thêm / Sửa / Khóa-Mở) ----------------
    /**
     * Gửi form Thêm mới hoặc Sửa tài khoản lên api/admin.php dưới dạng JSON.
     * Tự phân biệt chế độ theo #user-id: rỗng -> action=add, có ID -> action=edit.
     */
    async function submitUser() {
      const id     = document.getElementById('user-id').value;
      const action = id ? 'edit' : 'add';

      const body = {
        id,
        username:   document.getElementById('user-username').value,
        password:   document.getElementById('user-password').value,
        ho_ten:     document.getElementById('user-hoten').value,
        chuc_vu:    document.getElementById('user-chucvu').value,
        ap_quan_ly: document.getElementById('user-ap').value,
        trang_thai: document.getElementById('user-trangthai').value,
        ghi_chu:    document.getElementById('user-ghichu').value,
      };

      // Validate các trường bắt buộc phía client (server vẫn kiểm tra lại)
      if (!body.ho_ten || !body.chuc_vu || !body.ap_quan_ly) {
        showToast('Vui lòng điền đầy đủ thông tin bắt buộc!', false);
        return;
      }

      const res  = await fetch(`api/admin.php?action=${action}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
      });
      const data = await res.json();

      showToast(data.message, data.success);
      if (data.success) {
        window.location.hash = ''; // Đóng modal bằng cách xóa hash URL
        setTimeout(() => loadUsers(), 500);
      }
    }

    /**
     * Nạp thông tin 1 tài khoản từ API, điền vào form và mở modal ở chế độ Sửa.
     * @param {number} id ID tài khoản cần chỉnh sửa
     */
    async function suaUser(id) {
      const res  = await fetch(`api/admin.php?action=get&id=${id}`);
      const data = await res.json();
      if (!data.success) return;

      const u = data.data;

      document.getElementById('user-id').value       = u.id;
      document.getElementById('user-username').value  = u.username;
      // Khóa tên đăng nhập khi sửa để bảo toàn định danh và lịch sử thao tác của cán bộ
      document.getElementById('user-username').readOnly = true;
      document.getElementById('user-password').value  = '';
      document.getElementById('user-password').placeholder = 'Để trống = không đổi mật khẩu';
      document.getElementById('user-hoten').value    = u.ho_ten;
      document.getElementById('user-chucvu').value   = u.chuc_vu;
      document.getElementById('user-ap').value       = u.ap_quan_ly;
      document.getElementById('user-trangthai').value = u.trang_thai;
      document.getElementById('user-ghichu').value   = u.ghi_chu || '';
      document.getElementById('modal-title').textContent = 'Sửa tài khoản';

      // Đặt hash URL để kích hoạt CSS :target mở modal
      window.location.hash = 'modal-add';
    }

    /**
     * Đảo ngược trạng thái hoạt động/khóa của tài khoản (server tự tính trạng thái mới).
     * @param {number} id ID tài khoản cần khóa hoặc mở khóa
     */
    async function toggleUser(id) {
      const res  = await fetch('api/admin.php?action=toggle', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
      });
      const data = await res.json();
      showToast(data.message, data.success);
      if (data.success) setTimeout(() => loadUsers(), 500);
    }

    // ---------------- Sự kiện tìm kiếm, bộ lọc & khởi động ----------------
    // Debounce 400ms sau khi ngừng gõ để tránh gửi nhiều request liên tiếp lên server
    let timer;
    document.getElementById('search-user').addEventListener('input', function() {
      clearTimeout(timer);
      timer = setTimeout(() => loadUsers(), 400);
    });

    // Đổi bộ lọc ấp -> tải lại danh sách ngay lập tức
    document.getElementById('filter-ap').addEventListener('change', () => loadUsers());

    // Khởi động: tải danh sách tài khoản trang 1 ngay khi trang mở
    loadUsers();
  </script>
<?php Layout::finish(); ?>
