<?php
// ============================================================
// api/admin.php - Điểm vào API quản trị tài khoản cán bộ (dành cho Admin)
// Vai trò  : Tiếp nhận mọi request AJAX từ trang quản trị (src/admin.php,
//            src/admin_dashboard.php) và ủy quyền cho AdminController.
// Phụ thuộc: includes/bootstrap.php, AdminController, Database
// Luồng chính: Khởi động ứng dụng -> lấy kết nối PDO -> AdminController::handle()
//            (kiểm tra quyền ROLE_ADMIN, định tuyến theo ?action= và trả JSON).
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
(new AdminController(Database::connection()))->handle();
