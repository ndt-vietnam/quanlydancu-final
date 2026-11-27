<?php
// ============================================================
// src/nhanKhau.php - Module Hộ & Nhân khẩu
// Vai trò : Trang khung (HTML) quản lý hộ gia đình và nhân khẩu của một ấp; cán bộ ấp truy cập trực tiếp.
//           Dữ liệu bảng được JS nạp qua API, trang PHP chỉ dựng bộ lọc, bảng rỗng và cấu hình ban đầu.
// Phụ thuộc: includes/bootstrap.php, Auth (phân quyền), Layout (khung trang), AddressHelper (xã/tỉnh mặc định),
//            css/nhankhau.css, js/nhankhau.js (xử lý tìm kiếm, phân trang, thêm/sửa/tách/xóa hộ, xuất CSV).
// Luồng chính: 1) kiểm tra quyền cán bộ -> 2) lấy ấp của người đăng nhập -> 3) dựng layout
//              -> 4) in bộ lọc + bảng rỗng -> 5) truyền cấu hình NK_CFG cho JS -> 6) đóng layout, nạp nhankhau.js.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
// Chỉ cán bộ ấp mới được vào; người khác bị chuyển hướng/từ chối bởi Auth
Auth::requireCanBo();

// Ấp của cán bộ đang đăng nhập: mọi dữ liệu hiển thị bị giới hạn theo ấp này
$ap = Auth::ap();

// ---------------- Khung trang (layout) ----------------
Layout::start([
    'title'      => 'Hộ & Nhân khẩu',            // thẻ <title>
    'breadcrumb' => 'Quản lý Hộ & Nhân khẩu',    // đường dẫn điều hướng phía trên
    'active'     => 'nhankhau',                  // mục menu bên trái được tô sáng
    'css'        => ['css/nhankhau.css'],        // CSS riêng của trang
]);
?>
<!-- ===== Tiêu đề trang và các nút thao tác (JS gắn sự kiện theo id) ===== -->
<div class="content-header">
  <h1 class="content-title">Hộ &amp; Nhân khẩu – Ấp <?= $ap ?></h1>
  <div class="content-actions">
    <button type="button" class="btn btn-primary" id="btn-them-nk">+ Thêm nhân khẩu</button>
    <button type="button" class="btn btn-success" id="btn-tao-ho">+ Tạo hộ mới</button>
    <button type="button" class="btn btn-accent" id="btn-tach-ho">Tách hộ</button>
    <button type="button" class="btn btn-danger" id="btn-xoa-ho">Xóa hộ</button>
    <button type="button" class="btn btn-outline" id="btn-export-nk">Xuất Excel (CSV)</button>
  </div>
</div>

<!-- ===== Bộ lọc: tìm hộ (nhanh + nâng cao) và tìm nhân khẩu (nhanh + nâng cao) ===== -->
<div class="card">
  <div class="card-body">
    <!-- Tìm hộ: ô tìm nhanh; nút ▾ mở panel nâng cao (data-k = khóa tham số gửi lên API) -->
    <div class="search-row">
      <span class="search-row-label">Tìm hộ</span>
      <input type="text" id="q-ho" class="search-input" placeholder="Tên chủ hộ, địa chỉ hoặc STT hộ...">
      <button type="button" class="btn btn-outline btn-xs panel-toggle" data-toggle-panel="panel-ho" title="Tìm kiếm nâng cao">&#9662;</button>
    </div>
    <div class="search-panel" id="panel-ho" hidden>
      <div class="form-grid col-3">
        <div class="form-group"><label class="form-label">STT hộ</label><input class="form-control" data-k="ma_ho"></div>
        <div class="form-group"><label class="form-label">Tên chủ hộ</label><input class="form-control" data-k="chu_ho"></div>
        <div class="form-group"><label class="form-label">Địa chỉ hộ</label><input class="form-control" data-k="dia_chi"></div>
        <div class="form-group"><label class="form-label">Loại cư trú (chủ hộ)</label>
          <select class="form-control" data-k="loai_cu_tru"><option value="">Tất cả</option><option value="thuong_tru">Thường trú</option><option value="tam_tru">Tạm trú</option><option value="khai_bao">Khai báo</option></select></div>
        <div class="form-group"><label class="form-label">Ngày lập hộ</label><input type="date" class="form-control" data-k="ngay_lap_ho"></div>
      </div>
      <div class="search-actions"><button type="button" class="btn btn-primary btn-search">Tìm</button><button type="button" class="btn btn-outline btn-clear">Xóa lọc</button></div>
    </div>

    <!-- Tìm nhân khẩu: lọc theo họ tên, CCCD, ngày sinh, ngày chuyển đến, loại cư trú... -->
    <div class="search-row">
      <span class="search-row-label">Tìm nhân khẩu</span>
      <input type="text" id="q-nk" class="search-input" placeholder="Họ tên nhân khẩu...">
      <button type="button" class="btn btn-outline btn-xs panel-toggle" data-toggle-panel="panel-nk" title="Tìm kiếm nâng cao">&#9662;</button>
    </div>
    <div class="search-panel" id="panel-nk" hidden>
      <div class="form-grid col-3">
        <div class="form-group"><label class="form-label">Họ tên</label><input class="form-control" data-k="ho_ten"></div>
        <div class="form-group"><label class="form-label">Số CCCD</label><input class="form-control" data-k="so_cccd"></div>
        <div class="form-group"><label class="form-label">Mối quan hệ với chủ hộ</label><input class="form-control" data-k="quan_he"></div>
        <div class="form-group"><label class="form-label">Ngày sinh (từ ngày)</label><input type="date" class="form-control" data-k="ngay_sinh_tu"></div>
        <div class="form-group"><label class="form-label">Ngày sinh (đến ngày)</label><input type="date" class="form-control" data-k="ngay_sinh_den"></div>
        <div class="form-group"><label class="form-label">Số điện thoại</label><input class="form-control" data-k="so_dien_thoai"></div>
        <div class="form-group"><label class="form-label">Ngày chuyển đến (từ ngày)</label><input type="date" class="form-control" data-k="ngay_chuyen_den_tu"></div>
        <div class="form-group"><label class="form-label">Ngày chuyển đến (đến ngày)</label><input type="date" class="form-control" data-k="ngay_chuyen_den_den"></div>
        <div class="form-group"><label class="form-label">Từ đâu đến</label><input class="form-control" data-k="tu_dau_den" placeholder="Địa chỉ cũ / quốc gia"></div>
        <div class="form-group"><label class="form-label">Loại cư trú</label>
          <select class="form-control" data-k="loai_cu_tru"><option value="">Tất cả</option><option value="thuong_tru">Thường trú</option><option value="tam_tru">Tạm trú</option><option value="khai_bao">Khai báo</option></select></div>
      </div>
      <div class="search-actions"><button type="button" class="btn btn-primary btn-search">Tìm</button><button type="button" class="btn btn-outline btn-clear">Xóa lọc</button></div>
    </div>
  </div>
</div>

<!-- ===== Bảng danh sách hộ (tbody và phân trang do JS render) ===== -->
<div class="card">
  <div class="card-header">
    <div class="card-title">Danh sách hộ <span class="text-muted">(<span id="ho-total">0</span> hộ)</span></div>
    <label class="chk-all"><input type="checkbox" id="chk-all"> Hiện tất cả nhân khẩu</label>
  </div>
  <div class="table-wrap">
    <table class="data-table ho-table">
      <thead>
        <tr>
          <th style="width:36px"></th><th>STT hộ</th><th>Tên chủ hộ</th><th>Địa chỉ hộ</th><th>Loại cư trú</th>
          <th>Ngày lập hộ</th><th class="num">Tổng nhân khẩu</th><th class="num">Nữ</th><th class="num">Trên 14 tuổi</th><th class="num">Dưới 2 tuổi</th><th class="col-actions">Sửa</th>
        </tr>
      </thead>
      <tbody id="ho-tbody"></tbody>
    </table>
  </div>
  <div class="card-body"><div class="pagination" id="ho-pager"></div></div>
</div>

<!-- Cấu hình cho nhankhau.js: ấp hiện tại, xã/tỉnh mặc định (json_encode đã thoát ký tự an toàn cho JS) -->
<script>
  window.NK_CFG = <?= json_encode(['ap' => $ap, 'xa' => AddressHelper::DEFAULT_XA, 'tinh' => AddressHelper::DEFAULT_TINH], JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php Layout::end(['js/nhankhau.js']); ?>
