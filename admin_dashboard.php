<?php
// ============================================================
// admin_dashboard.php - Dashboard tổng hợp toàn xã (Admin cấp xã)
// Vai trò : Trang chủ của Admin; so sánh số liệu dân cư, kinh doanh, cán bộ giữa các ấp.
// Phụ thuộc: includes/bootstrap.php, Auth, Request, Database, AdminDashboardRepository
//           (truy vấn tổng hợp), Layout (khung trang), Format (escape/định dạng), api/export.php.
// Luồng chính:
//   1) Chặn người không phải Admin (Auth::requireAdmin).
//   2) Đọc năm lọc từ ?nam (mặc định năm hiện tại), lấy số liệu từ repository.
//   3) Tính chiều cao cột lớn nhất cho biểu đồ, chuẩn bị bảng ánh xạ nhãn nhật ký.
//   4) Render: thẻ số liệu, bảng theo ấp, biểu đồ 12 tháng, nhật ký hoạt động.
// ============================================================
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireAdmin(); // Phân quyền: chỉ Admin được xem số liệu toàn xã

// ---------------- Nạp dữ liệu ----------------
$req  = new Request();
$repo = new AdminDashboardRepository(Database::connection());

$nam       = $req->queryInt('nam', (int)date('Y')); // Năm thống kê (ép int, tránh chèn mã độc)
$cacNam    = $repo->cacNam();                        // Danh sách các năm có dữ liệu (cho dropdown)
$byAp      = $repo->byAp($nam);                      // Số liệu từng ấp trong năm $nam
$sum       = $repo->summaryFromAps($byAp);           // Cộng dồn các ấp -> số liệu toàn xã
$theoThang = $repo->bienDongTheoThang($nam);         // Biến động tăng/giảm theo tháng 1..12
$logs      = $repo->recentLogs(15);                  // 15 dòng nhật ký thao tác mới nhất

// ---------------- Chuẩn hóa biểu đồ cột ----------------
// $maxBar = giá trị lớn nhất (tăng/giảm) để quy đổi chiều cao cột về tối đa 140px; tối thiểu 1 để tránh chia 0.
$maxBar = 1;
foreach ($theoThang as $t) {
    $maxBar = max($maxBar, $t['tang'], $t['giam']);
}

// ---------------- Bảng ánh xạ nhãn hiển thị cho nhật ký ----------------
// Khóa 'loai' trong DB -> tên tiếng Việt của đối tượng bị tác động.
$loaiLogMap = [
    'nhan_khau'  => 'Nhân khẩu',
    'kinh_doanh' => 'Kinh doanh',
    'lich_trinh' => 'Lịch trình',
    'tai_khoan'  => 'Tài khoản',
];
// Khóa 'hanh_dong' -> [nhãn tiếng Việt, class CSS của avatar, biểu tượng].
$hdMap = [
    'them' => ['Thêm mới', 'add', '+'],
    'sua'  => ['Cập nhật', 'edit', '✎'],
    'xoa'  => ['Xóa', 'delete', '×'],
];

// ---------------- Khung trang (Layout) ----------------
Layout::start([
    'title'      => 'Tổng quan toàn xã',
    'breadcrumb' => 'Tổng quan toàn xã (Admin)',
    'active'     => 'admin_dashboard',
    'css'        => ['css/nhankhau.css'],
]);
?>
<!-- TIÊU ĐỀ TRANG + BỘ LỌC NĂM + NÚT XUẤT CSV -->
<!-- Đổi năm sẽ tự submit form GET (onchange); nút xuất gọi api/export.php?type=admin_tonghop -->
<div class="content-header">
  <h1 class="content-title">Tổng quan Dân cư &amp; Kinh doanh – Toàn xã Bà Điểm (<?= $sum['so_ap'] ?> ấp)</h1>
  <div class="content-actions" style="align-items:center;">
    <form method="get" style="display:inline-flex;align-items:center;gap:6px;">
      <label class="form-label" for="dash-nam" style="margin:0;">Năm:</label>
      <select id="dash-nam" name="nam" class="form-control" style="padding:6px 10px;" onchange="this.form.submit()">
        <?php foreach ($cacNam as $y): ?>
          <option value="<?= $y ?>" <?= $y === $nam ? 'selected' : '' ?>><?= $y ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <a href="api/export.php?type=admin_tonghop&amp;nam=<?= $nam ?>" class="btn btn-outline">Xuất báo cáo toàn xã (CSV)</a>
  </div>
</div>

<!-- KHỐI 1: 6 THẺ SỐ LIỆU TOÀN XÃ (hộ, nhân khẩu, tăng, giảm, kinh doanh, cán bộ) -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-info">
      <div class="stat-value"><?= $sum['so_ho'] ?></div>
      <div class="stat-label">Tổng số hộ (<?= $sum['so_ap'] ?> ấp)</div>
    </div>
  </div>
  <div class="stat-card info">
    <div class="stat-info">
      <div class="stat-value"><?= $sum['so_nk'] ?></div>
      <div class="stat-label">Tổng nhân khẩu (TT: <?= $sum['thuong_tru'] ?> · Tạm trú: <?= $sum['tam_tru_kb'] ?>)</div>
    </div>
  </div>
  <div class="stat-card success">
    <div class="stat-info">
      <div class="stat-value"><?= $sum['nk_tang'] ?></div>
      <div class="stat-label">Nhân khẩu tăng (năm <?= $nam ?>)</div>
    </div>
  </div>
  <div class="stat-card danger">
    <div class="stat-info">
      <div class="stat-value"><?= $sum['nk_giam'] ?></div>
      <div class="stat-label">Nhân khẩu giảm (năm <?= $nam ?>)</div>
    </div>
  </div>
  <div class="stat-card warning">
    <div class="stat-info">
      <div class="stat-value"><?= $sum['kd_hoat_dong'] ?> / <?= $sum['so_kd'] ?></div>
      <div class="stat-label">Cơ sở KD hoạt động / tổng</div>
    </div>
  </div>
  <div class="stat-card accent">
    <div class="stat-info">
      <div class="stat-value"><?= $sum['so_can_bo'] ?></div>
      <div class="stat-label">Cán bộ ấp đang hoạt động</div>
    </div>
  </div>
</div>

<!-- KHỐI 2: BẢNG TỔNG HỢP SO SÁNH THEO TỪNG ẤP -->
<div class="card">
  <div class="card-header">
    <div class="card-title">Bảng tổng hợp số liệu theo từng Ấp (năm <?= $nam ?>)</div>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Ấp</th>
          <th class="num">Số hộ</th>
          <th class="num">Tổng nhân khẩu</th>
          <th class="num">Thường trú</th>
          <th class="num">Tạm trú / KB</th>
          <th class="num">NK Tăng (<?= $nam ?>)</th>
          <th class="num">NK Giảm (<?= $nam ?>)</th>
          <th class="num">Cơ sở KD</th>
          <th class="num">KD hoạt động</th>
          <th class="num">Cán bộ</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$byAp): ?>
          <tr><td colspan="10" class="text-center text-muted" style="padding:20px;">Chưa có dữ liệu ấp nào.</td></tr>
        <?php endif; ?>
        <?php foreach ($byAp as $r): ?>
          <tr>
            <td><b>Ấp <?= (int)$r['ap'] ?></b></td>
            <td class="num"><?= $r['so_ho'] ?></td>
            <td class="num"><b><?= $r['so_nk'] ?></b></td>
            <td class="num"><?= $r['thuong_tru'] ?></td>
            <td class="num"><?= $r['tam_tru_kb'] ?></td>
            <td class="num text-success">+<?= $r['nk_tang'] ?></td>
            <td class="num text-danger">-<?= $r['nk_giam'] ?></td>
            <td class="num"><?= $r['so_kd'] ?></td>
            <td class="num"><?= $r['kd_hoat_dong'] ?></td>
            <td class="num"><?= $r['so_can_bo'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
<!-- Hàng cuối bảng: tổng cộng toàn xã (chỉ hiện khi có dữ liệu ấp) -->
      <?php if ($byAp): ?>
      <tfoot>
        <tr style="background:#f4f7fb;font-weight:700;">
          <td>Tổng cộng toàn xã</td>
          <td class="num"><?= $sum['so_ho'] ?></td>
          <td class="num"><?= $sum['so_nk'] ?></td>
          <td class="num"><?= $sum['thuong_tru'] ?></td>
          <td class="num"><?= $sum['tam_tru_kb'] ?></td>
          <td class="num text-success">+<?= $sum['nk_tang'] ?></td>
          <td class="num text-danger">-<?= $sum['nk_giam'] ?></td>
          <td class="num"><?= $sum['so_kd'] ?></td>
          <td class="num"><?= $sum['kd_hoat_dong'] ?></td>
          <td class="num"><?= $sum['so_can_bo'] ?></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<!-- KHỐI 3: BIỂU ĐỒ BIẾN ĐỘNG TĂNG / GIẢM 12 THÁNG TOÀN XÃ -->
<div class="card">
  <div class="card-header">
    <div class="card-title">Biến động nhân khẩu Tăng / Giảm theo tháng toàn xã – năm <?= $nam ?></div>
    <div style="display:flex;gap:14px;font-size:12px;align-items:center;">
      <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:var(--success);border-radius:2px;display:inline-block;"></span> Tăng</span>
      <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:var(--danger);border-radius:2px;display:inline-block;"></span> Giảm</span>
    </div>
  </div>
  <div class="card-body">
    <div class="bar-chart">
      <!-- Mỗi tháng: 2 cột (xanh = tăng, đỏ = giảm); chiều cao = giá trị / $maxBar * 140px -->
      <?php foreach ($theoThang as $m => $t): ?>
        <div class="bar-col">
          <div class="bar-val" style="font-size:10.5px;">
            <?php if ($t['tang'] || $t['giam']): ?>
              <span class="text-success"><?= $t['tang'] ?></span>/<span class="text-danger"><?= $t['giam'] ?></span>
            <?php endif; ?>
          </div>
          <div style="display:flex;align-items:flex-end;gap:3px;height:140px;">
            <div style="width:14px;background:var(--success);border-radius:3px 3px 0 0;height:<?= round($t['tang'] / $maxBar * 140) ?>px;" title="Tháng <?= $m ?>: +<?= $t['tang'] ?> tăng"></div>
            <div style="width:14px;background:var(--danger);border-radius:3px 3px 0 0;height:<?= round($t['giam'] / $maxBar * 140) ?>px;" title="Tháng <?= $m ?>: -<?= $t['giam'] ?> giảm"></div>
          </div>
          <div>T<?= $m ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- KHỐI 4: NHẬT KÝ HOẠT ĐỘNG GẦN ĐÂY TOÀN XÃ -->
<div class="card">
  <div class="card-header">
    <div class="card-title">Nhật ký hoạt động gần đây toàn xã <span class="text-muted">(15 thao tác mới nhất)</span></div>
  </div>
  <div class="card-body">
    <?php if (!$logs): ?>
      <div class="text-center text-muted" style="padding:16px;">Chưa có hoạt động nào được ghi nhận.</div>
    <?php else: ?>
      <?php foreach ($logs as $l):
        // Giải mã hành động/đối tượng; nếu khóa lạ thì dùng giá trị dự phòng thay vì báo lỗi.
        // $apTag: ấp của người thao tác; không có ấp (rỗng) => thao tác của Admin.
        [$hdLabel, $hdCls, $hdIcon] = $hdMap[$l['hanh_dong']] ?? ['Thao tác', 'edit', '•'];
        $loaiLabel = $loaiLogMap[$l['loai']] ?? $l['loai'];
        $apTag = !empty($l['ap_quan_ly']) ? 'Ấp ' . (int)$l['ap_quan_ly'] : 'Admin';
      ?>
        <div class="log-item">
          <div class="log-avatar <?= $hdCls ?>"><?= $hdIcon ?></div>
          <div class="log-body">
            <div class="log-action">
              <?= Format::e($hdLabel) ?> <?= Format::e($loaiLabel) ?>: <b><?= Format::e($l['doi_tuong']) ?></b>
            </div>
            <?php if (!empty($l['chi_tiet'])): ?>
              <div class="log-detail"><?= Format::e($l['chi_tiet']) ?></div>
            <?php endif; ?>
            <div class="log-who">
              <?= Format::e($l['ho_ten'] ?: 'Hệ thống') ?>
              <?= !empty($l['chuc_vu']) ? ' (' . Format::e($l['chuc_vu']) . ')' : '' ?>
              · <span class="badge badge-secondary"><?= Format::e($apTag) ?></span>
            </div>
          </div>
          <div class="log-time"><?= Format::dateTime($l['ngay_thao_tac']) ?></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<?php Layout::end(); ?>
