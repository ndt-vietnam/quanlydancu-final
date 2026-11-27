<?php
// ============================================================
// src/bienDong.php - Dashboard theo dõi biến động nhân khẩu (Tăng & Giảm)
// Vai trò : Trang thống kê biến động dân cư của ấp, gồm 2 tab: "Tăng" (sinh, chuyển đến, từ nước ngoài về)
//           và "Giảm" (chuyển đi, qua đời, xóa hộ/xóa lẻ). Cán bộ ấp truy cập từ menu.
// Phụ thuộc: bootstrap.php, Auth, Request, Database, BienDongRepository, Layout, Format,
//            css/nhankhau.css, js/biendong.js (chỉ tab Giảm: sửa bản ghi), api/export.php.
// Luồng chính: 1) kiểm tra quyền -> 2) đọc tab + bộ lọc từ query string -> 3) truy vấn tổng hợp,
//              theo tháng, danh sách phân trang theo tab -> 4) in thẻ thống kê, biểu đồ, bộ lọc, bảng, phân trang.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
Auth::requireCanBo();

// ---------------- Khởi tạo & tham số chung ----------------
$ap   = Auth::ap();                                         // ấp của cán bộ: dữ liệu bị giới hạn theo ấp
$req  = new Request();
$repo = new BienDongRepository(Database::connection());     // truy vấn dùng prepared statement

// Chỉ chấp nhận 'giam', mọi giá trị khác đều quy về 'tang' (whitelist, tránh tab bất hợp lệ)
$tab   = $req->queryString('tab', 'tang') === 'giam' ? 'giam' : 'tang';
$nam   = $req->queryInt('nam', (int)date('Y'));   // năm thống kê, mặc định năm hiện tại
$thang = $req->queryInt('thang', 0);              // 0 = cả năm, 1..12 = tháng
$page  = max(1, $req->queryInt('page', 1));       // trang hiện tại (tối thiểu 1)
$limit = 20;                                      // số dòng mỗi trang

// ---------------- Dữ liệu theo tab ----------------
// $baseQs: tham số giữ lại khi chuyển trang; $exportQs: tham số gửi cho api/export.php
if ($tab === 'tang') {
    // Tab Tăng: lọc theo nguồn tăng (sinh/trong nước/nước ngoài) và loại cư trú
    $nguon     = $req->queryString('nguon');
    $loaiCuTru = $req->queryString('loai_cu_tru');
    $filter    = ['nam' => $nam, 'thang' => $thang, 'nguon' => $nguon, 'loai_cu_tru' => $loaiCuTru];
    $tong      = $repo->tongHopTang($ap, $filter);
    $theoThang = $repo->theoThangTang($ap, $nam);
    $ds        = $repo->danhSachTang($ap, $filter, $page, $limit);
    $baseQs    = ['tab' => 'tang', 'nam' => $nam, 'thang' => $thang, 'nguon' => $nguon, 'loai_cu_tru' => $loaiCuTru];
    $exportQs  = http_build_query(['type' => 'biendong_nk_tang', 'nam' => $nam, 'thang' => $thang, 'nguon' => $nguon, 'loai_cu_tru' => $loaiCuTru]);
} else {
    // Tab Giảm: lọc theo lý do giảm và phạm vi (ho = xóa cả hộ, le = xóa lẻ từng người)
    $lyDo      = $req->queryString('ly_do');
    $phamVi    = $req->queryString('pham_vi');
    $filter    = ['nam' => $nam, 'thang' => $thang, 'loai_ly_do' => $lyDo, 'pham_vi' => $phamVi];
    $tong      = $repo->tongHop($ap, $filter);
    $theoThang = $repo->theoThang($ap, $nam);
    $ds        = $repo->danhSachGiam($ap, $filter, $page, $limit);
    $baseQs    = ['tab' => 'giam', 'nam' => $nam, 'thang' => $thang, 'ly_do' => $lyDo, 'pham_vi' => $phamVi];
    $exportQs  = http_build_query(['type' => 'biendong_nk', 'nam' => $nam, 'thang' => $thang, 'ly_do' => $lyDo, 'pham_vi' => $phamVi]);
}

// ---------------- Phân trang, biểu đồ, link ----------------
$pages = max(1, (int)ceil($ds['total'] / $limit));          // tổng số trang
$max   = max(1, max($theoThang));                           // giá trị lớn nhất để quy đổi chiều cao cột (tránh chia 0)
$qs    = static fn(array $o) => http_build_query(array_merge($baseQs, $o)); // query string giữ bộ lọc + ghi đè $o
$cacNam = $repo->cacNam($ap);                               // các năm có dữ liệu, dùng cho ô chọn năm

// ---------------- Khung trang (layout) ----------------
Layout::start([
    'title'      => 'Biến động Nhân khẩu',
    'breadcrumb' => 'Theo dõi Biến động Nhân khẩu',
    'active'     => 'biendong',          // mục menu được tô sáng
    'css'        => ['css/nhankhau.css'],
]);
?>
<!-- ===== Tiêu đề trang + nút xuất CSV (giữ bộ lọc hiện tại; Format::e chống XSS) ===== -->
<div class="content-header">
  <h1 class="content-title">Biến động nhân khẩu <?= $tab === 'tang' ? 'tăng' : 'giảm' ?> – Ấp <?= $ap ?></h1>
  <div class="content-actions">
    <a href="../api/export.php?<?= Format::e($exportQs) ?>" class="btn btn-outline">Xuất Excel (CSV)</a>
  </div>
</div>

<!-- Thanh chuyển tab Biến động Tăng / Biến động Giảm -->
<div class="tab-nav" style="margin-bottom:16px;">
  <a href="?tab=tang&amp;nam=<?= $nam ?>" class="tab-label" style="<?= $tab === 'tang' ? 'color:var(--primary);border-bottom-color:var(--primary);font-weight:700;' : '' ?>">Biến động Tăng</a>
  <a href="?tab=giam&amp;nam=<?= $nam ?>" class="tab-label" style="<?= $tab === 'giam' ? 'color:var(--primary);border-bottom-color:var(--primary);font-weight:700;' : '' ?>">Biến động Giảm</a>
</div>

<?php if ($tab === 'tang'): ?>
  <!-- ################ TAB TĂNG ################ -->
  <!-- Thẻ thống kê: tổng + chia theo nguồn tăng và loại cư trú -->
  <div class="stats-grid">
    <div class="stat-card success"><div class="stat-info"><div class="stat-value"><?= (int)$tong['tong'] ?></div><div class="stat-label">Tổng nhân khẩu tăng</div></div></div>
    <div class="stat-card info"><div class="stat-info"><div class="stat-value"><?= (int)$tong['sinh'] ?></div><div class="stat-label">Sinh đẻ</div></div></div>
    <div class="stat-card"><div class="stat-info"><div class="stat-value"><?= (int)$tong['trong_nuoc'] ?></div><div class="stat-label">Chuyển đến trong nước</div></div></div>
    <div class="stat-card accent"><div class="stat-info"><div class="stat-value"><?= (int)$tong['nuoc_ngoai'] ?></div><div class="stat-label">Từ nước ngoài về</div></div></div>
    <div class="stat-card success"><div class="stat-info"><div class="stat-value"><?= (int)$tong['thuong_tru'] ?></div><div class="stat-label">Thường trú</div></div></div>
    <div class="stat-card warning"><div class="stat-info"><div class="stat-value"><?= (int)$tong['tam_tru_kb'] ?></div><div class="stat-label">Tạm trú / Khai báo</div></div></div>
  </div>

  <!-- Biểu đồ cột: nhân khẩu tăng theo tháng (cao cột = giá trị / max * 140px) -->
  <div class="card">
    <div class="card-header"><div class="card-title">Nhân khẩu tăng theo tháng – năm <?= $nam ?></div></div>
    <div class="card-body">
      <div class="bar-chart">
        <?php foreach ($theoThang as $m => $c): ?>
          <div class="bar-col">
            <div class="bar-val"><?= $c ?: '' ?></div>
            <div class="bar" style="height: <?= round($c / $max * 140) ?>px; background: var(--success);"></div>
            <div>T<?= $m ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Bộ lọc (GET) + bảng chi tiết nhân khẩu tăng + phân trang -->
  <div class="card">
    <div class="card-header"><div class="card-title">Chi tiết nhân khẩu tăng <span class="text-muted">(<?= $ds['total'] ?>)</span></div></div>
    <div class="card-body">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="tang">
        <div class="form-group"><label class="form-label">Năm</label>
          <select name="nam" class="form-control"><?php foreach ($cacNam as $y): ?>
            <option value="<?= $y ?>" <?= $y === $nam ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label class="form-label">Tháng</label>
          <select name="thang" class="form-control"><option value="0">Cả năm</option>
            <?php for ($i = 1; $i <= 12; $i++): ?><option value="<?= $i ?>" <?= $i === $thang ? 'selected' : '' ?>>Tháng <?= $i ?></option><?php endfor; ?></select></div>
        <div class="form-group"><label class="form-label">Nguồn tăng</label>
          <select name="nguon" class="form-control"><option value="">Tất cả</option>
            <?php foreach (BienDongRepository::NGUON_TANG as $k => $t): ?>
              <option value="<?= $k ?>" <?= $k === $nguon ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label class="form-label">Loại cư trú</label>
          <select name="loai_cu_tru" class="form-control"><option value="">Tất cả</option>
            <?php foreach (BienDongRepository::LOAI_CU_TRU as $k => $t): ?>
              <option value="<?= $k ?>" <?= $k === $loaiCuTru ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-primary" type="submit">Lọc</button>
        <a class="btn btn-outline" href="bienDong.php?tab=tang">Xóa lọc</a>
      </form>

      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Ngày tăng</th>
              <th>Họ tên</th>
              <th>Giới tính</th>
              <th>Ngày sinh</th>
              <th>CCCD</th>
              <th>Hộ (STT / chủ hộ)</th>
              <th>Nguồn tăng</th>
              <th>Từ đâu đến</th>
              <th>Loại cư trú</th>
              <th>Hình thức</th>
            </tr>
          </thead>
          <tbody>
          <?php if (!$ds['rows']): ?>
            <tr><td colspan="10" class="text-center text-muted" style="padding:20px">Chưa có biến động tăng nào.</td></tr>
          <?php endif; ?>
          <?php
            // Màu huy hiệu theo nguồn tăng; nguon_key là khóa nguồn do repository tính sẵn
            $nguonBadge = ['sinh' => 'badge-info', 'trong_nuoc' => 'badge-success', 'nuoc_ngoai' => 'badge-accent'];
            foreach ($ds['rows'] as $r):
              $nk = $r['nguon_key'];
              $ct = $r['loai_cu_tru'] ?? '';
          ?>
            <tr>
              <td><?= Format::date($r['ngay_bien_dong']) ?></td>
              <td><b><?= Format::e($r['ho_ten'] ?? '') ?></b></td>
              <td><?= ($r['gioi_tinh'] ?? '') === 'Nu' ? 'Nữ' : 'Nam' ?></td>
              <td><?= Format::date($r['ngay_sinh'] ?? '') ?></td>
              <td><?= Format::e($r['so_cccd'] ?? '') ?></td>
              <td><?= Format::e($r['ma_ho'] ?? '') ?> – <?= Format::e($r['chu_ho_ten'] ?? '') ?></td>
              <td><span class="badge <?= $nguonBadge[$nk] ?? 'badge-secondary' ?>"><?= Format::e(BienDongRepository::NGUON_TANG[$nk] ?? $nk) ?></span></td>
              <td><?= Format::e($r['dia_chi_truoc_text']) ?></td>
              <td>
                <?php if ($ct !== ''): ?>
                  <span class="badge <?= $ct === 'thuong_tru' ? 'badge-success' : 'badge-warning' ?>"><?= Format::e(BienDongRepository::LOAI_CU_TRU[$ct] ?? $ct) ?></span>
                <?php endif; ?>
              </td>
              <td><?= Format::e($r['ly_do']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($pages > 1): ?>
        <div class="pagination">
          <?php for ($i = 1; $i <= $pages; $i++): ?>
            <a class="page-btn <?= $i === $page ? 'active' : '' ?>" href="?<?= $qs(['page' => $i]) ?>"><?= $i ?></a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
  <!-- ################ TAB GIẢM ################ -->
  <!-- Thẻ thống kê: tổng + chuyển đi / qua đời / khác + xóa theo hộ / xóa lẻ -->
  <div class="stats-grid">
    <div class="stat-card danger"><div class="stat-info"><div class="stat-value"><?= (int)$tong['tong'] ?></div><div class="stat-label">Tổng nhân khẩu đã xóa</div></div></div>
    <div class="stat-card warning"><div class="stat-info"><div class="stat-value"><?= (int)$tong['chuyen_di'] ?></div><div class="stat-label">Chuyển đi</div></div></div>
    <div class="stat-card info"><div class="stat-info"><div class="stat-value"><?= (int)$tong['qua_doi'] ?></div><div class="stat-label">Qua đời</div></div></div>
    <div class="stat-card accent"><div class="stat-info"><div class="stat-value"><?= (int)$tong['khac'] ?></div><div class="stat-label">Lý do khác</div></div></div>
    <div class="stat-card"><div class="stat-info"><div class="stat-value"><?= (int)$tong['theo_ho'] ?></div><div class="stat-label">Do xóa hộ (<?= (int)$tong['so_ho_xoa'] ?> hộ)</div></div></div>
    <div class="stat-card success"><div class="stat-info"><div class="stat-value"><?= (int)$tong['le'] ?></div><div class="stat-label">Xóa lẻ từng người</div></div></div>
  </div>

  <!-- Biểu đồ cột: nhân khẩu giảm theo tháng -->
  <div class="card">
    <div class="card-header"><div class="card-title">Nhân khẩu giảm theo tháng – năm <?= $nam ?></div></div>
    <div class="card-body">
      <div class="bar-chart">
        <?php foreach ($theoThang as $m => $c): ?>
          <div class="bar-col">
            <div class="bar-val"><?= $c ?: '' ?></div>
            <div class="bar" style="height: <?= round($c / $max * 140) ?>px"></div>
            <div>T<?= $m ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Bộ lọc (GET) + bảng chi tiết nhân khẩu đã xóa + phân trang -->
  <div class="card">
    <div class="card-header"><div class="card-title">Chi tiết nhân khẩu đã xóa <span class="text-muted">(<?= $ds['total'] ?>)</span></div></div>
    <div class="card-body">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="giam">
        <div class="form-group"><label class="form-label">Năm</label>
          <select name="nam" class="form-control"><?php foreach ($cacNam as $y): ?>
            <option value="<?= $y ?>" <?= $y === $nam ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label class="form-label">Tháng</label>
          <select name="thang" class="form-control"><option value="0">Cả năm</option>
            <?php for ($i = 1; $i <= 12; $i++): ?><option value="<?= $i ?>" <?= $i === $thang ? 'selected' : '' ?>>Tháng <?= $i ?></option><?php endfor; ?></select></div>
        <div class="form-group"><label class="form-label">Lý do</label>
          <select name="ly_do" class="form-control"><option value="">Tất cả</option>
            <?php foreach (BienDongRepository::LOAI_LY_DO as $k => $t): ?><option value="<?= $k ?>" <?= $k === $lyDo ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label class="form-label">Phạm vi</label>
          <select name="pham_vi" class="form-control"><option value="">Tất cả</option>
            <option value="ho" <?= $phamVi === 'ho' ? 'selected' : '' ?>>Xóa hộ</option>
            <option value="le" <?= $phamVi === 'le' ? 'selected' : '' ?>>Xóa lẻ</option></select></div>
        <button class="btn btn-primary" type="submit">Lọc</button>
        <a class="btn btn-outline" href="bienDong.php?tab=giam">Xóa lọc</a>
      </form>

      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Ngày xóa</th><th>Họ tên</th><th>Giới tính</th><th>Ngày sinh</th><th>CCCD</th><th>Hộ (STT / chủ hộ)</th><th>Lý do</th><th>Địa chỉ chuyển đi</th><th>Phạm vi</th><th class="col-actions">Sửa</th></tr></thead>
          <tbody>
          <?php if (!$ds['rows']): ?>
            <tr><td colspan="10" class="text-center text-muted" style="padding:20px">Chưa có biến động giảm nào.</td></tr>
          <?php endif; ?>
          <?php foreach ($ds['rows'] as $r):
            // Dữ liệu đưa vào nút sửa (data-row) để biendong.js mở modal; JSON được Format::e escape khi in ra thuộc tính
            $editData = [
              'id'              => (int)$r['id'],
              'ho_ten'          => (string)$r['ho_ten'],
              'ngay_bien_dong'  => (string)$r['ngay_bien_dong'],
              'loai_ly_do'      => $r['loai_ly_do'],
              'ly_do'           => (string)$r['ly_do'],
              'dia_chi_sau_obj' => $r['dia_chi_sau_obj'],
            ];
          ?>
            <tr>
              <td><?= Format::date($r['ngay_bien_dong']) ?></td>
              <td><b><?= Format::e($r['ho_ten']) ?></b></td>
              <td><?= $r['gioi_tinh'] === 'Nu' ? 'Nữ' : 'Nam' ?></td>
              <td><?= Format::date($r['ngay_sinh']) ?></td>
              <td><?= Format::e($r['so_cccd']) ?></td>
              <td><?= Format::e($r['ma_ho']) ?> – <?= Format::e($r['chu_ho_ten']) ?></td>
              <td><?= Format::e($r['ly_do']) ?></td>
              <td><?= Format::e($r['dia_chi_sau_text']) ?></td>
              <td><span class="badge <?= $r['xoa_ho'] ? 'badge-danger' : 'badge-secondary' ?>"><?= $r['xoa_ho'] ? 'Xóa hộ' : 'Xóa lẻ' ?></span></td>
              <td class="col-actions">
                <button type="button" class="btn btn-xs btn-outline btn-edit-bd" data-row="<?= Format::e(json_encode($editData, JSON_UNESCAPED_UNICODE)) ?>" title="Chỉnh sửa">✎</button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($pages > 1): ?>
        <div class="pagination">
          <?php for ($i = 1; $i <= $pages; $i++): ?>
            <a class="page-btn <?= $i === $page ? 'active' : '' ?>" href="?<?= $qs(['page' => $i]) ?>"><?= $i ?></a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
<?php // Chỉ tab Giảm cần biendong.js (chức năng sửa lý do/địa chỉ chuyển đi) ?>
<?php Layout::end($tab === 'giam' ? ['js/biendong.js'] : []); ?>
