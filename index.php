<?php
// ============================================================
// index.php - Trang đăng nhập Cán bộ Ấp
// Vai trò : Trang chủ của website; cán bộ ấp nhập tài khoản/mật khẩu để vào hệ thống quản lý.
//           Người dùng truy cập trực tiếp qua trình duyệt (admin dùng admin_login.php riêng).
// Phụ thuộc: includes/bootstrap.php (nạp autoload), Auth, Request, Response, AuthService,
//           Database, Format (escape XSS), Url (đường dẫn tài nguyên), css/login.css.
// Luồng chính:
//   1) Đã đăng nhập với vai trò cán bộ -> chuyển thẳng tới src/lichTrinh.php.
//   2) Nếu là POST: AuthService::attempt() kiểm tra tài khoản; đúng thì chuyển trang,
//      sai thì DomainException mang thông báo lỗi để hiển thị lại trên form.
//   3) Hiển thị form đăng nhập (HTML bên dưới).
// ============================================================
require_once __DIR__ . '/includes/bootstrap.php';

// ---------------- Chuyển hướng nếu đã đăng nhập ----------------
// Tránh hiển thị lại form cho người đã có phiên đăng nhập hợp lệ của cán bộ ấp.
if (Auth::is(Auth::ROLE_CAN_BO)) {
  Response::redirect('src/lichTrinh.php');
}

// ---------------- Xử lý form đăng nhập (POST) ----------------
$req = new Request();   // Bọc dữ liệu $_GET/$_POST
$error = '';            // Thông báo lỗi hiển thị trên form (rỗng = không lỗi)
if ($req->isPost()) {
  try {
    // attempt() tự kiểm tra tồn tại, mật khẩu (hash), trạng thái khóa và vai trò; thành công sẽ lưu session.
    // Không thành công -> ném DomainException (thông báo an toàn, không lộ chi tiết nội bộ).
    (new AuthService(Database::connection()))->attempt(
      (string) $req->post('username', ''),
      (string) $req->post('password', ''),
      Auth::ROLE_CAN_BO
    );
    Response::redirect('src/lichTrinh.php');
  } catch (DomainException $e) {
    $error = $e->getMessage();
  }
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Đăng Nhập | Hệ thống Quản lý Ấp</title>
  <link rel="stylesheet" href="<?= Url::asset('css/login.css') ?>">
</head>

<body>
  <!-- Khối logo + tên hệ thống -->
  <div class="login-logo">
    <div class="logo-circle"><img src="src/media/logo.jpg" alt="Logo hệ thống"></div>
    <div class="sys-title">UBND XÃ BÀ ĐIỂM</div>
    <div class="sys-label">HỆ THỐNG</div>
    <div class="sys-name">QUẢN LÝ DÂN CƯ VÀ KINH DOANH ẤP</div>
  </div>

  <!-- Thẻ đăng nhập: thông báo lỗi (nếu có) + form POST về chính index.php -->
  <div class="login-card">
    <h2 class="login-card-title">Đăng Nhập</h2>
    <?php if ($error): ?>
      <!-- Hộp báo lỗi; Format::e() escape HTML để chống XSS -->
      <div
        style="background:#ffebee;color:#c62828;border:1px solid #ef9a9a;border-radius:5px;padding:10px 14px;margin-bottom:14px;font-size:13px;">
        ⚠️ <?= Format::e($error) ?>
      </div>
    <?php endif; ?>
    <form action="index.php" method="POST">
      <!-- Ô tài khoản: giữ lại giá trị đã nhập (đã escape) khi đăng nhập sai -->
      <div class="login-group">
        <label><b>Tài khoản</b></label>
        <div class="login-input-wrap">
          <input type="text" name="username" class="login-input" placeholder="Tên đăng nhập" autocomplete="username"
            value="<?= Format::e($req->post('username', '')) ?>" required>
        </div>
      </div>
      <!-- Ô mật khẩu: không bao giờ điền lại giá trị cũ vì lý do bảo mật -->
      <div class="login-group">
        <label><b>Mật khẩu</b></label>
        <div class="login-input-wrap">
          <input type="password" name="password" class="login-input" placeholder="Nhập mật khẩu"
            autocomplete="current-password" required>
        </div>
      </div>
      <button type="submit" class="login-btn">ĐĂNG NHẬP</button>
    </form>
    <div style="margin-top:14px;text-align:center;font-size:12px;color:#888;">
      <b>Liên hệ phía xã nếu có vấn đề về đăng nhập</b>
    </div>
  </div>

  <!-- Chân trang -->
  <div class="login-footer">
    Hệ thống Quản lý Dân cư và Kinh doanh Ấp<br>
    XÃ BÀ ĐIỂM, THÀNH PHỐ HỒ CHÍ MINH
  </div>
</body>

</html>