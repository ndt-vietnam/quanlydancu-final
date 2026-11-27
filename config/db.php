<?php
// ============================================================
// config/db.php - Cấu hình thông số kết nối Cơ sở dữ liệu MySQL
// Vai trò  : Khai báo tập trung các hằng số kết nối DB cho môi trường chạy.
//            File này chỉ định nghĩa hằng số; việc khởi tạo PDO do
//            classes/Core/Database.php đảm nhận.
// Phụ thuộc: Được nạp từ includes/bootstrap.php
// ============================================================

// Dùng `defined(...) || define(...)` để cho phép ghi đè cấu hình trước (vd khi chạy test)

/** Địa chỉ máy chủ MySQL (mặc định localhost trên XAMPP) */
defined('DB_HOST')    || define('DB_HOST', 'localhost');

/** Tên tài khoản đăng nhập MySQL */
defined('DB_USER')    || define('DB_USER', 'root');

/** Mật khẩu tài khoản MySQL (trống theo mặc định XAMPP cục bộ) */
defined('DB_PASS')    || define('DB_PASS', '');

/** Tên cơ sở dữ liệu của hệ thống Quản lý dân cư & kinh doanh ấp */
defined('DB_NAME')    || define('DB_NAME', 'quanlydancu');

/** Bảng mã utf8mb4 hỗ trợ đầy đủ tiếng Việt có dấu và ký tự Unicode 4-byte (emoji log) */
defined('DB_CHARSET') || define('DB_CHARSET', 'utf8mb4');
