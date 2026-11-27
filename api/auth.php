<?php
// ============================================================
// api/auth.php - Điểm vào API xác thực (đổi mật khẩu & đăng xuất)
// Vai trò  : Phục vụ cả 2 chế độ gọi từ giao diện:
//            1) Gọi AJAX kèm ?action=... (vd: change_password) -> trả JSON
//            2) Truy cập trực tiếp link Đăng xuất (không có ?action=) -> hủy session & redirect
// Phụ thuộc: includes/bootstrap.php, Request, AuthController, AuthService, Auth, Database, Response
// Luồng chính: Nếu có ?action= thì ủy quyền AuthController::handle();
//            ngược lại thực hiện logout và chuyển về đúng trang đăng nhập theo ?role=.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

$req = new Request();

// Nhánh 1: Request API có tham số ?action= (ví dụ: đổi mật khẩu từ modal) -> trả JSON
if ($req->queryString('action') !== '') {
    (new AuthController(Database::connection(), $req))->handle();
    exit;
}

// Nhánh 2: Không có ?action= -> xử lý liên kết Đăng xuất trực tiếp từ header Layout
(new AuthService(Database::connection()))->logout();

// Đọc vai trò trước khi đăng xuất để điều hướng về đúng cổng đăng nhập (Admin hay Cán bộ ấp)
$role = $req->queryString('role', Auth::ROLE_CAN_BO);
Response::redirect($role === Auth::ROLE_ADMIN ? '../admin_login.php' : '../index.php');
