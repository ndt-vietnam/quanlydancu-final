<?php
// ============================================================
// src/lichTrinh.php - Màn hình Lịch trình làm việc Cán bộ Ấp
// Vai trò : Hiển thị, lọc theo ngày và quản lý lịch công tác của cán bộ trong ấp
// Phụ thuộc: includes/bootstrap.php, Auth, Request, Database, LichTrinhService,
//            Format, Layout, api/lich_trinh.php (CRUD AJAX)
// Luồng chính: Kiểm tra quyền cán bộ -> chuẩn hóa ngày lọc (?ngay=...) -> truy vấn
//              lịch trình, thống kê & danh sách cán bộ ấp -> render thẻ lịch -> JS CRUD
// ============================================================

// ---------------- Khởi tạo, phân quyền & truy vấn dữ liệu ngày ----------------
require_once __DIR__ . '/../includes/bootstrap.php';
// Bắt buộc đăng nhập vai trò cán bộ; phạm vi dữ liệu tự động khóa theo ấp đang quản lý
Auth::requireCanBo();

$ap            = Auth::ap();
$req           = new Request();
$service       = new LichTrinhService(Database::connection(), $ap, Auth::id());
// Validate định dạng ngày từ query string; nếu sai hoặc trống thì mặc định lấy ngày hôm nay
$ngay_hien_tai = Format::validDate($req->queryString('ngay'), date('Y-m-d'));

$lich_trings = $service->listByDate($ngay_hien_tai); // Danh sách lịch trình trong ngày đang xem
$thong_ke    = $service->statsByDate($ngay_hien_tai); // Đếm số lịch theo từng trạng thái
$tong_can_bo = $service->countCanBo();                // Tổng số cán bộ thuộc ấp
$can_bos     = $service->activeCanBo();               // Danh sách cán bộ đang hoạt động cho dropdown modal

// ---------------- Bảng ánh xạ trạng thái sang lớp CSS & nhãn hiển thị ----------------
// Lớp màu badge trạng thái trên góc phải mỗi thẻ lịch
$badge_map  = ['lam_viec' => 'badge-success', 'hop' => 'badge-accent', 'di_cong_tac' => 'badge-info', 'nghi' => 'badge-secondary'];
// Nhãn tiếng Việt tương ứng với từng mã trạng thái trong DB
$ten_map    = ['lam_viec' => 'Làm việc', 'hop' => 'Đang họp', 'di_cong_tac' => 'Công tác', 'nghi' => 'Nghỉ phép'];
// Lớp màu viền/nền thẻ schedule-card theo trạng thái
$card_class = ['lam_viec' => 'lam-viec', 'hop' => 'hop', 'di_cong_tac' => 'di-cong-tac', 'nghi' => 'nghi'];
$ten_thu    = Format::weekday($ngay_hien_tai);
$la_hom_nay = ($ngay_hien_tai === date('Y-m-d'));

Layout::start(['title' => 'Lịch Trình', 'breadcrumb' => 'Lịch Trình Cán Bộ', 'active' => 'lichtrinh']);
?>
        <!-- ---------------- Thanh tiêu đề & nút thêm mới ---------------- -->
        <div class="content-header">
          <h1 class="content-title">Lịch trình hoạt động - Ấp <?= $ap ?></h1>
          <div class="content-actions">
            <!-- Mở modal thêm lịch trình qua hash URL (#modal-lt kích hoạt CSS :target) -->
            <a href="#modal-lt" class="btn btn-primary">+ Thêm lịch trình</a>
          </div>
        </div>

        <!-- ---------------- 4 thẻ thống kê nhanh theo ngày ---------------- -->
        <div class="stats-grid">
          <div class="stat-card info">
            <div class="stat-info">
              <div class="stat-value"><?= $tong_can_bo ?></div>
              <div class="stat-label">Tổng cán bộ</div>
            </div>
          </div>
          <div class="stat-card accent">
            <div class="stat-info">
              <div class="stat-value" id="stat-hop"><?= $thong_ke['hop'] ?? 0 ?></div>
              <div class="stat-label">Đang họp</div>
            </div>
          </div>
          <div class="stat-card success">
            <div class="stat-info">
              <div class="stat-value" id="stat-lam-viec"><?= $thong_ke['lam_viec'] ?? 0 ?></div>
              <div class="stat-label">Làm việc tại ấp</div>
            </div>
          </div>
          <div class="stat-card warning">
            <div class="stat-info">
              <div class="stat-value" id="stat-cong-tac"><?= $thong_ke['di_cong_tac'] ?? 0 ?></div>
              <div class="stat-label">Đi công tác</div>
            </div>
          </div>
        </div>

        <!-- ---------------- Danh sách lịch trình dạng lưới (Schedule Cards) ---------------- -->
        <div class="card">
          <div class="card-header">
            <div class="card-title" id="card-ngay-title">
              <?= ($la_hom_nay ? 'Hôm nay: ' : '') . $ten_thu . ', ' . date('d/m/Y', strtotime($ngay_hien_tai)) ?>
            </div>
            <!-- Bộ lọc ngày: thay đổi sẽ reload trang kèm tham số ?ngay=YYYY-MM-DD -->
            <div style="display:flex;gap:8px;align-items:center;">
              <input type="date" id="filter-ngay" value="<?= $ngay_hien_tai ?>"
                class="form-control" style="width:160px;padding:5px 10px;">
            </div>
          </div>
          <div class="card-body" style="background:#f9fafb;">
            <div class="schedule-grid" id="schedule-container">
              <?php if (empty($lich_trings)): ?>
                <div class="text-center text-muted" style="grid-column:1/-1;padding:30px;">Chưa có lịch trình nào hôm nay.</div>
              <?php else: foreach ($lich_trings as $lt): ?>
                  <!-- Thẻ hiển thị 1 sự kiện lịch trình; dữ liệu văn bản đều escape chống XSS -->
                  <div class="schedule-card <?= $card_class[$lt['trang_thai']] ?? '' ?>" data-id="<?= $lt['id'] ?>">
                    <div class="sc-top">
                      <div>
                        <div class="sc-name"><?= htmlspecialchars($lt['ho_ten']) ?></div>
                        <div class="sc-position"><?= htmlspecialchars($lt['chuc_vu']) ?></div>
                      </div>
                      <span class="badge <?= $badge_map[$lt['trang_thai']] ?? '' ?>">
                        <?= $ten_map[$lt['trang_thai']] ?? $lt['trang_thai'] ?>
                      </span>
                    </div>
                    <div class="sc-activity"><b><?= htmlspecialchars($lt['hoat_dong']) ?></b></div>
                    <div class="sc-time">
                      <?php // Cắt HH:MM:SS thành HH:MM; nếu không nhập giờ thì hiển thị 'Cả ngày' ?>
                      <?= $lt['tu_gio'] ? substr($lt['tu_gio'], 0, 5) . ' - ' . substr($lt['den_gio'], 0, 5) : 'Cả ngày' ?>
                      <?= $lt['dia_diem'] ? ' | ' . htmlspecialchars($lt['dia_diem']) : '' ?>
                    </div>
                    <!-- Các nút thao tác Sửa / Xóa gọi hàm JS tương ứng -->
                    <div style="display:flex;gap:6px;margin-top:4px;">
                      <button onclick="suaLichTrinh(<?= $lt['id'] ?>)" class="btn btn-xs btn-outline">Sửa</button>
                      <button onclick="xoaLichTrinh(<?= $lt['id'] ?>)" class="btn btn-xs btn-danger">Xóa</button>
                    </div>
                  </div>
              <?php endforeach; endif; ?>
            </div>
          </div>
        </div>
<?php Layout::closeMain(); ?>

  <!-- ============================================================
       MODAL: Thêm / Sửa lịch trình làm việc
       Dùng chung 1 form: #lt-id rỗng => Thêm mới; có ID => Cập nhật
       ============================================================ -->
  <div id="modal-lt" class="modal-overlay">
    <div class="modal-box" style="max-width:500px;">
      <div class="modal-header">
        <div class="modal-title" id="modal-lt-title">Thêm lịch trình</div>
        <a href="#" class="modal-close">&times;</a>
      </div>
      <div class="modal-body">
        <form id="form-lt" onsubmit="submitLichTrinh(event)">
          <!-- ID ẩn dùng để phân biệt Thêm mới (rỗng) hay Sửa (có ID) -->
          <input type="hidden" id="lt-id" value="">
          <div class="form-grid col-1">
            <div class="form-group">
              <label class="form-label">Ngày <span class="text-danger">*</span></label>
              <input type="date" id="lt-ngay" class="form-control" value="<?= $ngay_hien_tai ?>" required>
            </div>
            <div class="form-group">
              <label class="form-label">Cán bộ <span class="text-danger">*</span></label>
              <select id="lt-user" class="form-control" required>
                <option value="">-- Chọn cán bộ --</option>
                <?php // Chỉ liệt kê cán bộ đang hoạt động thuộc ấp hiện tại ?>
                <?php foreach ($can_bos as $cb): ?>
                  <option value="<?= $cb['id'] ?>"><?= htmlspecialchars($cb['ho_ten']) ?> (<?= htmlspecialchars($cb['chuc_vu']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Trạng thái <span class="text-danger">*</span></label>
              <select id="lt-trangthai" class="form-control" required>
                <option value="lam_viec">Làm việc</option>
                <option value="hop">Đang họp</option>
                <option value="di_cong_tac">Đi công tác</option>
                <option value="nghi">Nghỉ phép</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Hoạt động <span class="text-danger">*</span></label>
              <input type="text" id="lt-hoatdong" class="form-control" placeholder="VD: Họp HĐND, Giải quyết hồ sơ..." required>
            </div>
            <div class="form-grid" style="padding:0">
              <div class="form-group">
                <label class="form-label">Từ giờ</label>
                <input type="time" id="lt-tugio" class="form-control">
              </div>
              <div class="form-group">
                <label class="form-label">Đến giờ</label>
                <input type="time" id="lt-dengio" class="form-control">
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Địa điểm</label>
              <input type="text" id="lt-diadiem" class="form-control" placeholder="VD: Văn phòng Ấp 1">
            </div>
            <div class="form-group">
              <label class="form-label">Ghi chú</label>
              <textarea id="lt-ghichu" class="form-control" style="min-height:50px"></textarea>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <a href="#" class="btn btn-outline" id="btn-huy-lt">Hủy</a>
        <button onclick="submitLichTrinh()" class="btn btn-primary">Lưu lịch trình</button>
      </div>
    </div>
  </div>

  <!-- ---------------- Toast thông báo kết quả thao tác ---------------- -->
  <div id="toast" style="display:none;position:fixed;bottom:24px;right:24px;background:#2e7d32;color:white;padding:12px 20px;border-radius:8px;font-size:13px;z-index:999;box-shadow:0 4px 16px rgba(0,0,0,0.2);">
    <span id="toast-msg"></span>
  </div>

  <!-- ============================================================
       JAVASCRIPT XỬ LÝ SỰ KIỆN & AJAX
       ============================================================ -->
  <script>
    // ---------------- Tiện ích giao diện (Toast & Reset Form) ----------------
    /**
     * Hiển thị thông báo nổi (toast) góc dưới phải và tự ẩn sau 3 giây.
     * @param {string} msg Nội dung thông báo
     * @param {boolean} [ok=true] true: nền xanh thành công; false: nền đỏ báo lỗi
     */
    function showToast(msg, ok = true) {
      const t = document.getElementById('toast');
      t.style.background = ok ? '#2e7d32' : '#c62828';
      // Dùng textContent để tránh XSS nếu thông báo chứa ký tự HTML
      document.getElementById('toast-msg').textContent = msg;
      t.style.display = 'block';
      setTimeout(() => t.style.display = 'none', 3000);
    }

    /**
     * Đưa form modal về trạng thái Thêm mới, gán sẵn ngày đang lọc trên màn hình.
     */
    function resetForm() {
      document.getElementById('lt-id').value = '';
      document.getElementById('lt-ngay').value = '<?= $ngay_hien_tai ?>';
      document.getElementById('lt-user').value = '';
      document.getElementById('lt-trangthai').value = 'lam_viec';
      document.getElementById('lt-hoatdong').value = '';
      document.getElementById('lt-tugio').value = '';
      document.getElementById('lt-dengio').value = '';
      document.getElementById('lt-diadiem').value = '';
      document.getElementById('lt-ghichu').value = '';
      document.getElementById('modal-lt-title').textContent = 'Thêm lịch trình';
    }

    // Gắn sự kiện reset khi mở form thêm hoặc bấm Hủy để tránh sót dữ liệu từ lần Sửa trước
    document.querySelector('a[href="#modal-lt"]').addEventListener('click', resetForm);
    document.getElementById('btn-huy-lt').addEventListener('click', resetForm);

    // ---------------- Nghiệp vụ CRUD lịch trình qua AJAX ----------------
    /**
     * Thu thập dữ liệu form, kiểm tra trường bắt buộc và gửi Thêm/Sửa tới api/lich_trinh.php.
     */
    async function submitLichTrinh() {
      const id = document.getElementById('lt-id').value;
      // Có id => cập nhật; rỗng => thêm mới
      const action = id ? 'edit' : 'add';
      const body = {
        id,
        ngay: document.getElementById('lt-ngay').value,
        user_id: document.getElementById('lt-user').value,
        trang_thai: document.getElementById('lt-trangthai').value,
        hoat_dong: document.getElementById('lt-hoatdong').value,
        tu_gio: document.getElementById('lt-tugio').value,
        den_gio: document.getElementById('lt-dengio').value,
        dia_diem: document.getElementById('lt-diadiem').value,
        ghi_chu: document.getElementById('lt-ghichu').value,
      };

      // Chặn sớm phía client khi thiếu cán bộ hoặc nội dung hoạt động
      if (!body.user_id || !body.hoat_dong) {
        showToast('Vui lòng điền đầy đủ thông tin bắt buộc!', false);
        return;
      }

      const res = await fetch(`../api/lich_trinh.php?action=${action}`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify(body)
      });
      const data = await res.json();
      if (data.success) {
        showToast(data.message);
        window.location.hash = ''; // Xóa hash để đóng modal
        // Reload trang vì danh sách thẻ và 4 ô thống kê được render phía PHP
        setTimeout(() => location.reload(), 800);
      } else {
        showToast(data.message, false);
      }
    }

    /**
     * Lấy chi tiết 1 lịch trình từ API, điền vào form và mở modal ở chế độ Sửa.
     * @param {number} id ID lịch trình cần chỉnh sửa
     */
    async function suaLichTrinh(id) {
      const res = await fetch(`../api/lich_trinh.php?action=get&id=${id}`);
      const data = await res.json();
      if (!data.success) return;
      const lt = data.data;

      document.getElementById('lt-id').value        = lt.id;
      document.getElementById('lt-ngay').value      = lt.ngay;
      document.getElementById('lt-user').value      = lt.user_id;
      document.getElementById('lt-trangthai').value = lt.trang_thai;
      document.getElementById('lt-hoatdong').value  = lt.hoat_dong;
      // Input type="time" yêu cầu định dạng HH:MM nên cắt bỏ phần giây (:SS) từ MySQL TIME
      document.getElementById('lt-tugio').value     = lt.tu_gio ? lt.tu_gio.substring(0, 5) : '';
      document.getElementById('lt-dengio').value    = lt.den_gio ? lt.den_gio.substring(0, 5) : '';
      document.getElementById('lt-diadiem').value   = lt.dia_diem || '';
      document.getElementById('lt-ghichu').value    = lt.ghi_chu || '';
      document.getElementById('modal-lt-title').textContent = 'Sửa lịch trình';
      window.location.hash = 'modal-lt'; // Kích hoạt CSS :target để mở modal
    }

    /**
     * Xác nhận và gửi yêu cầu xóa lịch trình lên API.
     * @param {number} id ID lịch trình cần xóa
     */
    async function xoaLichTrinh(id) {
      if (!confirm('Bạn có chắc chắn muốn xóa lịch trình này?')) return;
      const res = await fetch('../api/lich_trinh.php?action=delete', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({ id })
      });
      const data = await res.json();
      showToast(data.message, data.success);
      if (data.success) setTimeout(() => location.reload(), 800);
    }

    // ---------------- Sự kiện bộ lọc ngày ----------------
    // Khi chọn ngày khác -> điều hướng kèm query ?ngay=... để server truy vấn lại đúng ngày đó
    document.getElementById('filter-ngay').addEventListener('change', function() {
      window.location.href = `lichTrinh.php?ngay=${this.value}`;
    });
  </script>
<?php Layout::finish(); ?>
