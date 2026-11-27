<?php
// ============================================================
// admin_login.php - Trang đăng nhập Quản trị viên (Admin)
// Vai trò : Cổng đăng nhập riêng cho Admin cấp xã (tách khỏi index.php của cán bộ ấp).
// Phụ thuộc: includes/bootstrap.php, Auth, Request, Response, AuthService, Database,
//           Format (escape XSS), Url, css/login.css.
// Luồng chính:
//   1) Đã đăng nhập Admin -> chuyển tới admin_dashboard.php.
//   2) POST: AuthService::attempt() với vai trò ROLE_ADMIN; đúng -> chuyển trang,
//      sai -> DomainException, hiển thị lỗi trên form.
//   3) Hiển thị form đăng nhập (giao diện tông tối riêng cho admin).
// ============================================================
require_once __DIR__ . '/includes/bootstrap.php';

// ---------------- Chuyển hướng nếu đã là Admin ----------------
if (Auth::is(Auth::ROLE_ADMIN)) {
    Response::redirect('admin_dashboard.php');
}

// ---------------- Xử lý form đăng nhập (POST) ----------------
$req   = new Request();   // Bọc dữ liệu $_GET/$_POST
$error = '';
if ($req->isPost()) {
    try {
        // attempt() kiểm tra tài khoản, mật khẩu (hash) và đúng vai trò Admin; thành công sẽ tạo session.
        // Thất bại -> ném DomainException, thông báo được hiển thị ở khối lỗi bên dưới.
        (new AuthService(Database::connection()))->attempt(
            (string)$req->post('username', ''),
            (string)$req->post('password', ''),
            Auth::ROLE_ADMIN
        );
        Response::redirect('admin_dashboard.php');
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
  <title>Đăng Nhập Quản Trị</title>
  <link rel="stylesheet" href="<?= Url::asset('css/login.css') ?>">
  <!-- CSS riêng của trang admin: nền tối, nút đỏ đậm (ghi đè login.css) -->
  <style>
    body { background: linear-gradient(135deg, #1e293b 0%, #0f172a 50%, #020617 100%); }
    .login-btn { background: #b91c1c; }
    .login-btn:hover { background: #991b1b; }
    .login-logo .sys-label { color: #94a3b8; }
    .login-logo .sys-name { color: #f8fafc; font-size: 22px; }
  </style>
</head>
<body>
  <!-- Các vòng tròn trang trí nền -->
  <div class="bg-circle bg-circle-1" style="border-color: rgba(255,255,255,0.03);"></div>
  <div class="bg-circle bg-circle-2" style="border-color: rgba(255,255,255,0.03);"></div>
  <div class="bg-circle bg-circle-3" style="border-color: rgba(255,255,255,0.03);"></div>

  <!-- Tiêu đề cổng quản trị -->
  <div class="login-logo">
    <div class="sys-label">UBND Xã Bà Điểm</div>
    <div class="sys-name">CỔNG QUẢN TRỊ</div>
  </div>

  <!-- Thẻ đăng nhập: lỗi (nếu có) + form POST về chính admin_login.php -->
  <div class="login-card">
    <h2 class="login-card-title">Trang đăng nhập</h2>
    <?php if ($error): ?>
      <!-- Hộp báo lỗi; Format::e() escape HTML để chống XSS -->
      <div style="background:#ffebee;color:#c62828;border:1px solid #ef9a9a;border-radius:5px;padding:10px 14px;margin-bottom:14px;font-size:13px;">
        ⚠️ <?= Format::e($error) ?>
      </div>
    <?php endif; ?>
    <form action="admin_login.php" method="POST">
      <!-- Ô tên đăng nhập: giữ lại giá trị đã nhập (đã escape) khi sai mật khẩu -->
      <div class="login-group">
        <label>Tài khoản</label>
        <div class="login-input-wrap">
          <input type="text" name="username" class="login-input"
            placeholder="Tên đăng nhập Admin" autocomplete="username"
            value="<?= Format::e($req->post('username', '')) ?>" required>
        </div>
      </div>
      <!-- Ô mật khẩu: không điền lại giá trị cũ vì lý do bảo mật -->
      <div class="login-group">
        <label>Mật khẩu</label>
        <div class="login-input-wrap">
          <input type="password" name="password" class="login-input"
            placeholder="Nhập mật khẩu" autocomplete="current-password" required>
        </div>
      </div>
      <button type="submit" class="login-btn">Đăng nhập</button>
    </form>
  </div>
</body>
</html>
