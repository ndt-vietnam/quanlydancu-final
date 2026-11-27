<?php
// ============================================================
// classes/Core/HistoryView.php - Giao diện nhật ký thao tác dùng chung
// Vai trò  : Render toàn bộ trang lịch sử cho cả 2 phân hệ Nhân khẩu
//            (src/history_nhanKhau.php) và Kinh doanh (src/history_kinhDoanh.php)
//            để tránh lặp mã giao diện lọc, danh sách log và phân trang.
// Phụ thuộc: Auth, Request, Database, LichSuService, Layout, Format
// Luồng chính: Kiểm tra quyền cán bộ -> đọc bộ lọc GET -> truy vấn LichSuService
//            -> hiển thị bộ lọc, danh sách nhật ký và thanh phân trang.
// ============================================================

/**
 * Lớp view dùng chung để hiển thị nhật ký thao tác theo từng phân hệ.
 * Dữ liệu luôn được cô lập theo ấp của cán bộ đang đăng nhập (Auth::ap()).
 */
final class HistoryView
{
    /** Biểu tượng hiển thị tương ứng với từng mã hành động trong bảng `lich_su` */
    private const ICON  = ['them' => '➕', 'sua' => '✏️', 'xoa' => '🗑️', 'khoa' => '🔒', 'mo_khoa' => '🔓'];

    /** Class CSS màu nền avatar log theo mức độ tác động (add=xanh, edit=vàng/lam, delete=đỏ) */
    private const COLOR = ['them' => 'add', 'sua' => 'edit', 'xoa' => 'delete', 'khoa' => 'delete', 'mo_khoa' => 'add'];

    /** Nhãn tiếng Việt hiển thị cho từng mã hành động */
    private const LABEL = ['them' => 'Thêm mới', 'sua' => 'Cập nhật', 'xoa' => 'Xóa', 'khoa' => 'Khóa', 'mo_khoa' => 'Mở khóa'];

    /**
     * Render hoàn chỉnh một trang lịch sử thao tác (gồm Layout, bộ lọc, danh sách và phân trang).
     *
     * @param string $loai    Loại nhật ký cần lọc ('nhan_khau' hoặc 'kinh_doanh')
     * @param string $title   Tiêu đề thẻ <title> và breadcrumb
     * @param string $heading Tiêu đề lớn (H1) đầu nội dung trang
     * @param string $active  Key mục menu đang chọn trong Layout::MENU_CAN_BO
     * @param string $selfUrl Đường dẫn trang hiện tại (dùng cho nút "Xóa lọc")
     */
    public static function render(string $loai, string $title, string $heading, string $active, string $selfUrl): void
    {
        // Bảo vệ trang: chỉ cán bộ ấp đã đăng nhập mới được xem lịch sử của ấp mình
        Auth::requireCanBo();

        // ---------------- Đọc tham số bộ lọc & phân trang ----------------
        $req   = new Request();
        $page  = max(1, $req->queryInt('page', 1));
        $limit = 30;
        $ngay  = $req->queryString('ngay');
        $q     = $req->queryString('q');
        $hd    = $req->queryString('hanh_dong');

        // ---------------- Truy vấn nhật ký thuộc ấp hiện tại ----------------
        $service = new LichSuService(Database::connection(), Auth::ap());
        $res     = $service->search($loai, ['ngay' => $ngay, 'q' => $q, 'hanh_dong' => $hd], $page, $limit);
        $logs    = $res['rows'];
        $total   = $res['total'];
        $pages   = (int)ceil($total / $limit);

        Layout::start(['title' => $title, 'breadcrumb' => $title, 'active' => $active]);
        ?>
<!-- Tiêu đề trang và thanh bộ lọc tìm kiếm -->
<div class="content-header">
  <h1 class="content-title"><?= Format::e($heading) ?></h1>
  <div class="content-actions">
    <form method="GET" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
      <input type="text" name="q" value="<?= Format::e($q) ?>" placeholder="Tìm đối tượng, chi tiết..."
        class="form-control" style="width:200px;padding:6px 10px;">
      <select name="hanh_dong" class="form-control" style="width:130px;padding:6px 10px;">
        <option value="">Tất cả thao tác</option>
        <option value="them" <?= $hd === 'them' ? 'selected' : '' ?>>Thêm mới</option>
        <option value="sua" <?= $hd === 'sua' ? 'selected' : '' ?>>Cập nhật</option>
        <option value="xoa" <?= $hd === 'xoa' ? 'selected' : '' ?>>Xóa</option>
      </select>
      <input type="date" name="ngay" value="<?= Format::e($ngay) ?>" class="form-control"
        style="width:150px;padding:6px 10px;">
      <button type="submit" class="btn btn-outline">Lọc</button>
      <?php if ($ngay || $q || $hd): ?>
        <a href="<?= Format::e($selfUrl) ?>" class="btn btn-outline">Xóa lọc</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- Danh sách dòng thời gian nhật ký thao tác -->
<div class="card">
  <div class="card-header"><div class="card-title">Tổng: <?= number_format($total) ?> thao tác</div></div>
  <div class="card-body">
    <?php if (empty($logs)): ?>
      <div class="text-center text-muted" style="padding:30px;">Chưa có lịch sử thao tác nào.</div>
    <?php else: foreach ($logs as $log): ?>
      <div class="log-item">
        <div class="log-avatar <?= self::COLOR[$log['hanh_dong']] ?? 'edit' ?>">
          <?= self::ICON[$log['hanh_dong']] ?? '📝' ?>
        </div>
        <div class="log-body">
          <div class="log-action">
            <?= self::LABEL[$log['hanh_dong']] ?? Format::e($log['hanh_dong']) ?>:
            <b><?= Format::e($log['doi_tuong']) ?></b>
          </div>
          <?php if ($log['chi_tiet']): ?>
            <div class="log-detail"><?= Format::e($log['chi_tiet']) ?></div>
          <?php endif; ?>
          <div class="log-who">
            👤 <?= Format::e($log['ho_ten'] ?? 'Hệ thống') ?>
            <?= $log['chuc_vu'] ? '· ' . Format::e($log['chuc_vu']) : '' ?>
          </div>
        </div>
        <div class="log-time"><?= Format::dateTime($log['ngay_thao_tac']) ?></div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<!-- Thanh phân trang (giữ nguyên các tham số lọc hiện hành khi chuyển trang) -->
<?php if ($pages > 1):
    $params = http_build_query(array_filter(['ngay' => $ngay, 'q' => $q, 'hanh_dong' => $hd]));
    $suffix = $params !== '' ? '&' . $params : '';
?>
  <div class="pagination">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
      <a href="?page=<?= $i ?><?= $suffix ?>" class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
  </div>
<?php endif; ?>
<?php
        Layout::end();
    }
}
