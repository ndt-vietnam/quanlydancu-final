<?php
// ============================================================
// includes/bootstrap.php - Điểm khởi động chung của toàn bộ ứng dụng
// Vai trò  : Được require đầu tiên ở mọi trang (index.php, src/*.php) và
//            mọi API (api/*.php) để thiết lập môi trường chạy đồng nhất.
// Phụ thuộc: config/db.php, classes/Core/Auth.php
// Luồng chính: Định nghĩa APP_ROOT -> nạp cấu hình DB -> đặt múi giờ VN
//            -> đăng ký PSR-like autoloader cho classes/ -> khởi động session.
// ============================================================

// Định nghĩa đường dẫn tuyệt đối tới thư mục gốc dự án (dùng lại ở Url, autoloader...)
defined('APP_ROOT') || define('APP_ROOT', dirname(__DIR__));

// Nạp thông số kết nối MySQL (hằng số DB_*)
require_once APP_ROOT . '/config/db.php';

// Đặt múi giờ Việt Nam (UTC+7) để date(), DateTime và nhật ký lịch sử khớp giờ địa phương
date_default_timezone_set('Asia/Ho_Chi_Minh');

// ---------------- Đăng ký Autoloader cho kiến trúc phân tầng ----------------
/**
 * Tự động nạp file <TênClass>.php khi được khởi tạo lần đầu, duyệt theo 5 tầng:
 *   - classes/Core         : Hạ tầng dùng chung (Database, Auth, Request, Response, Layout...)
 *   - classes/Helpers      : Tiện ích nghiệp vụ độc lập (AddressHelper, CsvExporter)
 *   - classes/Repositories : Tầng truy vấn CSDL bằng PDO prepared statement (mỗi bảng 1 lớp)
 *   - classes/Services     : Tầng nghiệp vụ, kiểm tra dữ liệu, transaction và ghi AuditLogger
 *   - classes/Controllers  : Tầng tiếp nhận và điều phối request API/trang
 */
spl_autoload_register(static function (string $class): void {
    foreach (['Core', 'Helpers', 'Repositories', 'Services', 'Controllers'] as $dir) {
        $file = APP_ROOT . "/classes/$dir/$class.php";
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

// Khởi động PHP session ngay sau khi autoloader sẵn sàng để mọi trang đọc được Auth::*
Auth::start();
