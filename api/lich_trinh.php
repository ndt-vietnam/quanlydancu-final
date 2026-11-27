<?php
// ============================================================
// api/lich_trinh.php - Điểm vào API quản lý lịch trình công tác của cán bộ ấp
// Vai trò  : Tiếp nhận mọi request AJAX (xem lịch theo ngày/tháng, thêm, sửa,
//            xóa sự kiện) từ trang src/lichTrinh.php và ủy quyền cho LichTrinhController.
// Phụ thuộc: includes/bootstrap.php, LichTrinhController, Database
// Luồng chính: Khởi động ứng dụng -> lấy kết nối PDO -> LichTrinhController::handle()
//            (kiểm tra quyền cán bộ ấp, cô lập lịch theo ấp và trả JSON).
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
(new LichTrinhController(Database::connection()))->handle();
