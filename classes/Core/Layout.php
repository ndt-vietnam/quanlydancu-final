<?php
// ============================================================
// classes/Core/Layout.php - Khung giao diện dùng chung (Sidebar + Header + Footer)
// Vai trò  : Render khung HTML chuẩn cho mọi trang nội bộ (Cán bộ ấp & Admin),
//            tự động đổi menu theo vai trò, nhúng modal đổi mật khẩu và script chung.
// Phụ thuộc: Auth, Format, Url
// Luồng chính:
//   Layout::start(['title'=>..., 'breadcrumb'=>..., 'active'=>'nhankhau', 'css'=>[...]])
//   ... nội dung trang ...
//   Layout::closeMain() + (modal riêng nếu có) + Layout::finish(['js/x.js'])
//   (Hoặc gọi tắt Layout::end(['js/x.js']) = closeMain() + finish()).
// ============================================================

/**
 * Lớp tiện ích tĩnh dựng khung giao diện (Master Layout) cho toàn bộ ứng dụng.
 */
final class Layout
{
  /**
   * Cấu hình menu sidebar cho Cán bộ ấp.
   * Cấu trúc: 'mã_nhóm' => ['Tiêu đề nhóm', ['mã_active' => ['tệp.php', 'Nhãn hiển thị']]].
   */
  private const MENU_CAN_BO = [
    'nk' => [
      'Nhân Khẩu',
      [
        'nhankhau' => ['nhanKhau.php', 'Hộ &amp; Nhân Khẩu'],
        'biendong' => ['bienDong.php', 'Theo dõi Biến động'],
      ]
    ],
    'kd' => [
      'Kinh Doanh',
      [
        'kinhdoanh'   => ['kinhDoanh.php', 'Danh sách Kinh Doanh'],
        'biendong_kd' => ['bienDongKinhDoanh.php', 'Theo dõi Biến động'],
      ]
    ],
    'hs' => [
      'Lịch Sử',
      [
        'history_nk' => ['history_nhanKhau.php', 'Lịch Sử Nhân Khẩu'],
        'history_kd' => ['history_kinhDoanh.php', 'Lịch Sử Kinh Doanh'],
      ]
    ],
  ];

  /**
   * Cấu hình menu sidebar cho Quản trị viên (UBND xã).
   * Cùng cấu trúc với MENU_CAN_BO để dùng chung hàm renderMenu().
   */
  private const MENU_ADMIN = [
    'admin' => [
      'Quản Trị',
      [
        'admin_dashboard' => ['admin_dashboard.php', 'Tổng quan toàn xã'],
        'admin'           => ['admin.php', 'Tài khoản Cán bộ'],
      ]
    ],
  ];

  // ---------------- Mở khung tài liệu HTML & thanh điều hướng ----------------

  /**
   * In phần đầu trang: <head>, sidebar điều hướng theo vai trò, header tài khoản
   * và mở thẻ <div class="content"> cho nội dung chính của trang.
   *
   * @param array $opt Tùy chọn: title, breadcrumb, active (key menu), css (mảng đường dẫn CSS)
   */
  public static function start(array $opt): void
  {
    $user = Auth::user();
    $isAdmin = $user['role'] === Auth::ROLE_ADMIN;
    $title = $opt['title'] ?? 'Hệ thống Quản lý Ấp';
    $breadcrumb = $opt['breadcrumb'] ?? $title;
    $active = $opt['active'] ?? '';
    $css = $opt['css'] ?? [];
    // Hiển thị đơn vị công tác trên header: Admin là UBND xã, Cán bộ là tên ấp phụ trách
    $sub = $isAdmin ? 'UBND Xã Bà Điểm' : 'Ấp ' . (int) $user['ap'] . ' | Xã Bà Điểm';
    // Truyền tham số ?role= để api/auth.php điều hướng về đúng trang đăng nhập sau khi logout
    $logout = Url::root() . 'api/auth.php?role=' . ($isAdmin ? 'admin' : 'can_bo');
    ?>
    <!DOCTYPE html>
    <html lang="vi">

    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title><?= Format::e($title) ?> | Hệ thống Quản lý Ấp</title>
      <link rel="stylesheet" href="<?= Url::asset('css/style.css') ?>">
      <?php foreach ($css as $file): ?>
        <link rel="stylesheet" href="<?= Url::asset($file) ?>">
      <?php endforeach; ?>
    </head>

    <body>
      <div class="app-wrapper">
        <!-- Thanh điều hướng bên trái (Sidebar) -->
        <aside class="sidebar">
          <div class="sidebar-logo">
            <div class="logo-badge">
              <img src="<?= Url::asset('media/logo.jpg') ?>" alt="Logo">
            </div>
            <div class="logo-text"><span class="main">QUẢN LÝ DỮ LIỆU</span></div>
          </div>
          <?php if (!$isAdmin): ?>
            <a href="lichTrinh.php" class="nav-link<?= $active === 'lichtrinh' ? ' active' : '' ?>">Lịch Trình</a>
          <?php endif; ?>
          <?php self::renderMenu($isAdmin ? self::MENU_ADMIN : self::MENU_CAN_BO, $active); ?>
          <div class="sidebar-bottom">Xã Bà Điểm<br>TP. Hồ Chí Minh</div>
        </aside>
        <!-- Lớp phủ nền khi mở sidebar trên màn hình nhỏ -->
        <div class="sidebar-backdrop" id="sidebar-backdrop"></div>

        <div class="main-wrapper">
          <!-- Thanh tiêu đề trên cùng (Header: nút thu gọn menu, breadcrumb, menu người dùng) -->
          <header class="header">
            <div class="header-left">
              <button type="button" class="btn-menu-toggle" id="btn-menu-toggle" aria-label="Thu gọn hoặc mở menu" title="Thu gọn / mở menu">&#9776;</button>
              <div class="header-breadcrumb"><?= Format::e($breadcrumb) ?></div>
              <span class="header-sub"><?= Format::e($sub) ?></span>
            </div>
            <div class="header-right">
              <div class="header-user" id="header-user-menu">
                <div class="header-user-trigger" id="header-user-trigger" role="button" tabindex="0" aria-expanded="false" aria-haspopup="true">
                  <div class="user-avatar" <?= $isAdmin ? ' style="background:#e8711e;"' : '' ?>>
                    <?= Format::e(Format::avatar($user['ho_ten'])) ?>
                  </div>
                  <div class="user-info">
                    <span class="user-name"><?= Format::e($user['ho_ten']) ?></span>
                    <span class="user-role"><?= Format::e($user['chuc_vu']) ?></span>
                  </div>
                  <span class="user-caret" aria-hidden="true">▾</span>
                </div>
                <div class="user-dropdown" id="user-dropdown" hidden>
                  <?php if (!$isAdmin): ?>
                    <button type="button" class="user-dropdown-item" id="btn-open-change-pwd">Đổi mật khẩu</button>
                  <?php endif; ?>
                  <a href="<?= Format::e($logout) ?>" class="btn-logout">Đăng xuất</a>
                </div>
              </div>
            </div>
          </header>
          <!-- Vùng nội dung chính của từng trang -->
          <div class="content">
            <?php
  }

  /**
   * Render các nhóm menu xổ xuống (accordion thuần CSS dùng checkbox ẩn).
   * Tự động tích `checked` để mở sẵn nhóm đang chứa trang hiện hành ($active).
   *
   * @param array  $menu   Cấu hình menu (MENU_CAN_BO hoặc MENU_ADMIN)
   * @param string $active Key của mục trang đang mở
   */
  private static function renderMenu(array $menu, string $active): void
  {
    foreach ($menu as $groupKey => [$label, $items]) {
      // Mở sẵn nhóm menu nếu mục active nằm bên trong nhóm này
      $open = array_key_exists($active, $items);
      ?>
              <div class="nav-group">
                <input type="checkbox" id="toggle-<?= $groupKey ?>" class="nav-toggle" <?= $open ? ' checked' : '' ?>>
                <label for="toggle-<?= $groupKey ?>" class="nav-group-header">
                  <span class="nav-label"><?= $label ?></span><span class="nav-arrow">▾</span>
                </label>
                <div class="nav-submenu">
                  <?php foreach ($items as $key => [$href, $text]): ?>
                    <a href="<?= $href ?>" <?= $key === $active ? ' class="active"' : '' ?>><?= $text ?></a>
                  <?php endforeach; ?>
                </div>
              </div>
              <?php
    }
  }

  // ---------------- Đóng khung nội dung, modal chung & nạp JS ----------------

  /**
   * Đóng vùng nội dung (.content), in chân trang (footer) và đóng khung .app-wrapper.
   * Tách riêng khỏi finish() để các trang có thể chèn modal nằm ngoài .main-wrapper trước khi nạp JS.
   */
  public static function closeMain(): void
  {
    ?>
          </div>
          <!-- Chân trang -->
          <footer class="footer">Hệ thống Quản lý Dân cư và Kinh doanh Ấp | Xã Bà Điểm, TP. Hồ Chí Minh</footer>
        </div>
      </div>
      <?php
  }

  /**
   * Chèn modal đổi mật khẩu (dành cho cán bộ ấp), nạp các file JS riêng và JS hệ thống,
   * sau đó đóng thẻ </body> và </html>.
   *
   * @param string[] $scripts Danh sách file JS tương đối trong thư mục src/
   */
  public static function finish(array $scripts = []): void
  {
    if (Auth::is(Auth::ROLE_CAN_BO)) {
      $apiChangePwd = Url::root() . 'api/auth.php?action=change_password';
      ?>
      <!-- Modal đổi mật khẩu dùng chung cho cán bộ ấp (xử lý bởi js/account.js) -->
      <div id="modal-change-pwd" class="modal-overlay" data-api="<?= Format::e($apiChangePwd) ?>" aria-hidden="true">
        <div class="modal-box" style="max-width:420px;">
          <div class="modal-header">
            <div class="modal-title">Đổi mật khẩu</div>
            <button type="button" class="modal-close" data-close-pwd aria-label="Đóng">&times;</button>
          </div>
          <form id="form-change-pwd" novalidate>
            <div class="modal-body">
              <div id="pwd-msg" class="pwd-alert" hidden></div>
              <div class="form-grid col-1">
                <div class="form-group">
                  <label class="form-label" for="pwd-old">Mật khẩu cũ *</label>
                  <input type="password" id="pwd-old" name="old_password" class="form-control" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                  <label class="form-label" for="pwd-new">Mật khẩu mới *</label>
                  <input type="password" id="pwd-new" name="new_password" class="form-control" autocomplete="new-password" required>
                </div>
                <div class="form-group">
                  <label class="form-label" for="pwd-confirm">Nhập lại mật khẩu mới *</label>
                  <input type="password" id="pwd-confirm" name="confirm_password" class="form-control" autocomplete="new-password" required>
                </div>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline" data-close-pwd>Hủy</button>
              <button type="submit" class="btn btn-primary" id="pwd-submit">Xác nhận</button>
            </div>
          </form>
        </div>
      </div>
      <?php
    }
    // Nạp script riêng của trang trước, sau đó nạp 2 script toàn cục (menu/đổi mật khẩu & hiển thị ngày dd/mm/yyyy)
    foreach ($scripts as $js) {
      echo '<script src="' . Url::asset($js) . '"></script>' . "\n";
    }
    echo '<script src="' . Url::asset('js/account.js') . '"></script>' . "\n";
    echo '<script src="' . Url::asset('js/date-dmy.js') . '"></script>' . "\n";
    echo "</body>\n</html>\n";
  }

  /**
   * Hàm viết tắt kết hợp closeMain() và finish() cho các trang không cần chèn modal riêng.
   *
   * @param string[] $scripts Danh sách file JS tương đối trong thư mục src/
   */
  public static function end(array $scripts = []): void
  {
    self::closeMain();
    self::finish($scripts);
  }
}
