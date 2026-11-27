<?php
// ============================================================
// api/kinh_doanh.php - Điểm vào API quản lý cơ sở & hộ kinh doanh
// Vai trò  : Tiếp nhận mọi request AJAX (thêm, sửa, xóa, tra cứu, biến động)
//            từ phân hệ Kinh doanh (src/kinhDoanh.php, src/bienDongKinhDoanh.php)
//            và ủy quyền cho KinhDoanhController.
// Phụ thuộc: includes/bootstrap.php, KinhDoanhController, Database
// Luồng chính: Khởi động ứng dụng -> lấy kết nối PDO -> KinhDoanhController::handle()
//            (kiểm tra quyền cán bộ ấp, cô lập dữ liệu theo ấp và trả JSON).
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
(new KinhDoanhController(Database::connection()))->handle();
