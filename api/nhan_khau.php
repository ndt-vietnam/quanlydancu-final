<?php
// ============================================================
// api/nhan_khau.php - Điểm vào API quản lý hộ gia đình, nhân khẩu & biến động
// Vai trò  : Tiếp nhận mọi request AJAX (CRUD hộ, nhân khẩu, chuyển khẩu,
//            ghi nhận biến động) từ src/nhanKhau.php và src/bienDong.php,
//            ủy quyền xử lý cho NhanKhauController.
// Phụ thuộc: includes/bootstrap.php, NhanKhauController, Database
// Luồng chính: Khởi động ứng dụng -> lấy kết nối PDO -> NhanKhauController::handle()
//            (kiểm tra quyền cán bộ ấp, cô lập dữ liệu theo ấp và trả JSON).
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
(new NhanKhauController(Database::connection()))->handle();
