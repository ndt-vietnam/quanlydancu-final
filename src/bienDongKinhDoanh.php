<?php
// ============================================================
// src/bienDongKinhDoanh.php - Dashboard theo dõi biến động kinh doanh
// Vai trò : Trang thống kê + liệt kê biến động cơ sở kinh doanh (mở mới, hoạt động lại, tạm ngưng, chấm dứt, xóa)
//           trong ấp của cán bộ; hỗ trợ lọc theo năm/tháng/loại và xuất CSV.
// Phụ thuộc: bootstrap.php, Auth, Request, Database, BienDongKinhDoanhRepository, Layout, Format,
//            css/nhankhau.css, api/export.php (type=biendong_kd).
// Luồng chính: 1) kiểm tra quyền -> 2) đọc tham số lọc từ query string -> 3) truy vấn tổng hợp,
//              thống kê theo tháng, danh sách phân trang -> 4) in thẻ thống kê, biểu đồ cột, bảng, phân trang.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
Auth::requireCanBo();

// ---------------- Khởi tạo & đọc tham số lọc ----------------
$ap   = Auth::ap();                                              // ấp của cán bộ: chỉ xem dữ liệu ấp mình
$req  = new Request();                                           // bọc $_GET/$_POST an toàn kiểu
$repo = new BienDongKinhDoanhRepository(Database::connection()); // truy vấn dùng prepared statement

$nam          = $req->queryInt('nam', (int)date('Y'));  // năm thống kê, mặc định năm hiện tại
$thang        = $req->queryInt('thang', 0);             // 0 = cả năm, 1..12 = tháng cụ thể
$loaiBienDong = $req->queryString('loai_bien_dong');    // them_moi | hoat_dong_lai | tam_ngung | cham_dut | xoa
$loaiHinh     = $req->queryString('loai_hinh');         // loại hình kinh doanh (rỗng = tất cả)
$page         = max(1, $req->queryInt('page', 1));      // trang hiện tại, tối thiểu 1
$limit        = 20;                                     // số dòng mỗi trang
$filter       = [
    'nam'            => $nam,
    'thang'          => $thang,
    'loai_bien_dong' => $loaiBienDong,
    'loai_hinh'      => $loaiHinh,
];

// ---------------- Truy vấn dữ liệu ----------------
$tong      = $repo->tongHop($ap, $filter);                  // đếm theo từng loại biến động (thẻ thống kê)
$theoThang = $repo->theoThang($ap, $nam, $loaiBienDong);    // mảng [tháng => số biến động] cho biểu đồ
$ds        = $repo->danhSach($ap, $filter, $page, $limit);  // ['rows' => ..., 'total' => ...] của trang hiện tại
$pages     = max(1, (int)ceil($ds['total'] / $limit));      // tổng số trang
$max       = max(1, max($theoThang));                       // giá trị lớn nhất để quy đổi chiều cao cột (tránh chia 0)
// Dựng query string giữ nguyên bộ lọc, ghi đè thêm tham số $o (vd: page, type) cho link phân trang/xuất CSV
$qs        = static fn(array $o) => http_build_query(array_merge([
    'nam'            => $nam,
    'thang'          => $thang,
    'loai_bien_dong' => $loaiBienDong,
    'loai_hinh'      => $loaiHinh,
], $o));

// Ánh xạ loại biến động -> lớp CSS màu của huy hiệu (badge)
$badgeMap = [
    'them_moi'      => 'badge-success',  // mở mới: xanh lá
    'hoat_dong_lai' => 'badge-info',     // hoạt động lại: xanh dương
    'tam_ngung'     => 'badge-warning',  // tạm ngưng: vàng
    'cham_dut'      => 'badge-danger',   // chấm dứt: đỏ
    'xoa'           => 'badge-accent',   // xóa cơ sở: màu nhấn
];

// ---------------- Khung trang (layout) ----------------
Layout::start([
    'title'      => 'Biến động Kinh doanh',
    'breadcrumb' => 'Theo dõi Biến động Kinh doanh',
    'active'     => 'biendong_kd',          // mục menu được tô sáng
    'css'        => ['css/nhankhau.css'],
]);
?>
<!-- ===== Tiêu đề trang + nút xuất CSV (giữ nguyên bộ lọc hiện tại) ===== -->
<div class="content-header">
  <h1 class="content-title">Biến động cơ sở kinh doanh – Ấp <?= $ap ?></h1>
  <div class="content-actions">
    <a href="../api/export.php?<?= Format::e($qs(['type' => 'biendong_kd'])) ?>" class="btn btn-outline">Xuất Excel (CSV)</a>
  </div>
</div>

<!-- ===== Thẻ thống kê tổng hợp theo loại biến động (ép (int) để tránh in dữ liệu lạ) ===== -->
<div class="stats-grid">
  <div class="stat-card"><div class="stat-info"><div class="stat-value"><?= (int)$tong['tong'] ?></div><div class="stat-label">Tổng biến động</div></div></div>
  <div class="stat-card success"><div class="stat-info"><div class="stat-value"><?= (int)$tong['them_moi'] ?></div><div class="stat-label">Mở mới</div></div></div>
  <div class="stat-card info"><div class="stat-info"><div class="stat-value"><?= (int)$tong['hoat_dong_lai'] ?></div><div class="stat-label">Hoạt động lại</div></div></div>
  <div class="stat-card warning"><div class="stat-info"><div class="stat-value"><?= (int)$tong['tam_ngung'] ?></div><div class="stat-label">Tạm ngưng</div></div></div>
  <div class="stat-card danger"><div class="stat-info"><div class="stat-value"><?= (int)$tong['cham_dut'] ?></div><div class="stat-label">Chấm dứt</div></div></div>
  <div class="stat-card accent"><div class="stat-info"><div class="stat-value"><?= (int)$tong['xoa'] ?></div><div class="stat-label">Xóa cơ sở</div></div></div>
</div>

<!-- ===== Biểu đồ cột theo tháng (chiều cao cột = giá trị / max * 140px) ===== -->
<div class="card">
  <div class="card-header"><div class="card-title">Biến động kinh doanh theo tháng – năm <?= $nam ?></div></div>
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

<!-- ===== Chi tiết: bộ lọc (GET) + bảng danh sách + phân trang ===== -->
<div class="card">
  <div class="card-header"><div class="card-title">Chi tiết biến động kinh doanh <span class="text-muted">(<?= $ds['total'] ?>)</span></div></div>
  <div class="card-body">
    <!-- Bộ lọc gửi bằng GET để có thể chia sẻ link; danh sách năm lấy từ dữ liệu thực tế của ấp -->
    <form method="get" class="filter-bar">
      <div class="form-group"><label class="form-label">Năm</label>
        <select name="nam" class="form-control"><?php foreach ($repo->cacNam($ap) as $y): ?>
          <option value="<?= $y ?>" <?= $y === $nam ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label class="form-label">Tháng</label>
        <select name="thang" class="form-control"><option value="0">Cả năm</option>
          <?php for ($i = 1; $i <= 12; $i++): ?><option value="<?= $i ?>" <?= $i === $thang ? 'selected' : '' ?>>Tháng <?= $i ?></option><?php endfor; ?></select></div>
      <div class="form-group"><label class="form-label">Loại biến động</label>
        <select name="loai_bien_dong" class="form-control"><option value="">Tất cả</option>
          <?php foreach (BienDongKinhDoanhRepository::LOAI_BIEN_DONG as $k => $t): ?>
            <option value="<?= $k ?>" <?= $k === $loaiBienDong ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?></select></div>
      <div class="form-group"><label class="form-label">Loại hình</label>
        <select name="loai_hinh" class="form-control"><option value="">Tất cả</option>
          <?php foreach (BienDongKinhDoanhRepository::LOAI_HINH as $k => $t): ?>
            <option value="<?= $k ?>" <?= $k === $loaiHinh ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?></select></div>
      <button class="btn btn-primary" type="submit">Lọc</button>
      <a class="btn btn-outline" href="bienDongKinhDoanh.php">Xóa lọc</a>
    </form>

    <!-- Bảng chi tiết; mọi giá trị từ DB đều qua Format::e() để chống XSS -->
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Ngày biến động</th>
            <th>Tên cơ sở</th>
            <th>Chủ cơ sở</th>
            <th>Loại hình</th>
            <th>Ngành nghề</th>
            <th>Địa chỉ tại ấp</th>
            <th>Loại biến động</th>
            <th>Ghi chú / Lý do</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$ds['rows']): ?>
          <tr><td colspan="8" class="text-center text-muted" style="padding:20px">Chưa có biến động kinh doanh nào.</td></tr>
        <?php endif; ?>
        <?php foreach ($ds['rows'] as $r):
          $lbd = $r['loai_bien_dong'];
          $lh  = $r['loai_hinh'];
        ?>
          <tr>
            <td><?= Format::date($r['ngay_bien_dong']) ?></td>
            <td><b><?= Format::e($r['ten_co_so']) ?></b></td>
            <td><?= Format::e($r['chu_co_so']) ?></td>
            <td><?= Format::e(BienDongKinhDoanhRepository::LOAI_HINH[$lh] ?? $lh) ?></td>
            <td><?= Format::e($r['nganh_nghe'] ?? '') ?></td>
            <td><?= Format::e($r['dia_chi_tai_ap'] ?? '') ?></td>
            <td><span class="badge <?= $badgeMap[$lbd] ?? 'badge-secondary' ?>"><?= Format::e(BienDongKinhDoanhRepository::LOAI_BIEN_DONG[$lbd] ?? $lbd) ?></span></td>
            <td><?= Format::e($r['ly_do'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php // Phân trang: chỉ hiện khi có hơn 1 trang, link giữ nguyên bộ lọc qua $qs() ?>
    <?php if ($pages > 1): ?>
      <div class="pagination">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <a class="page-btn <?= $i === $page ? 'active' : '' ?>" href="?<?= $qs(['page' => $i]) ?>"><?= $i ?></a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php Layout::end(); ?>
