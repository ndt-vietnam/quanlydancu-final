<?php
// ============================================================
// classes/Core/Url.php - Tính đường dẫn tương đối & chống cache tài nguyên
// Vai trò  : Giúp các trang ở thư mục gốc (index.php, admin_login.php) và
//            các trang trong thư mục con (src/*.php, api/*.php) dùng chung
//            cùng một lời gọi Url::root()/Url::asset() mà không bị sai đường dẫn.
// Phụ thuộc: Hằng số APP_ROOT (includes/bootstrap.php), $_SERVER['SCRIPT_NAME']
// ============================================================

/**
 * Lớp tiện ích tĩnh tính toán tiền tố đường dẫn tương đối và gắn phiên bản
 * cache-busting (?v=mtime) cho tài nguyên tĩnh (CSS, JS, hình ảnh).
 */
final class Url
{
    /**
     * Kiểm tra script hiện đang thực thi có nằm trong thư mục con `src/` hoặc `api/` không.
     * Chuẩn hóa dấu '\' sang '/' để hoạt động ổn định trên cả Windows (XAMPP) và Linux.
     *
     * @return bool True nếu đang chạy trong src/ hoặc api/
     */
    private static function inSubDir(): bool
    {
        $dir = basename(dirname(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '')));
        return in_array($dir, ['src', 'api'], true);
    }

    /**
     * Trả về tiền tố đường dẫn tương đối để đi về thư mục gốc dự án ('' hoặc '../').
     *
     * @return string
     */
    public static function root(): string
    {
        return self::inSubDir() ? '../' : '';
    }

    /**
     * Trả về tiền tố đường dẫn tới thư mục `src/` (nơi chứa css/, js/, media/).
     *
     * @return string '' nếu đã ở trong src/ (hoặc api/), ngược lại 'src/'
     */
    public static function src(): string
    {
        return self::inSubDir() ? '' : 'src/';
    }

    /**
     * Tạo URL tới một file tài nguyên trong `src/` kèm tham số `?v=<filemtime>`.
     * Việc gắn thời điểm sửa đổi file buộc trình duyệt tải lại CSS/JS ngay khi cập nhật code.
     *
     * @param string $path Đường dẫn tương đối bên trong `src/` (ví dụ: 'css/style.css')
     * @return string URL hoàn chỉnh kèm chuỗi chống cache
     */
    public static function asset(string $path): string
    {
        $file = APP_ROOT . '/src/' . $path;
        $v = is_file($file) ? filemtime($file) : 0;
        return self::src() . $path . '?v=' . $v;
    }
}
