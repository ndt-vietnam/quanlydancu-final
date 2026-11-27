<?php
// ============================================================
// classes/Core/Database.php - Kết nối PDO dùng chung (Singleton)
// Vai trò  : Quản lý duy nhất một kết nối PDO MySQL trong suốt vòng đời
//            một HTTP request, cấu hình bảo mật prepared statement thật.
// Phụ thuộc: Hằng số DB_HOST, DB_NAME, DB_CHARSET, DB_USER, DB_PASS (config/db.php)
// ============================================================

/**
 * Lớp Singleton cung cấp kết nối PDO tới MySQL.
 * Tránh mở nhiều kết nối trùng lặp trong cùng một request và đảm bảo mọi
 * Repository/Service dùng chung một transaction khi gọi beginTransaction().
 */
final class Database
{
    /** @var PDO|null Thể hiện kết nối PDO duy nhất được lưu cache trong request */
    private static ?PDO $connection = null;

    /**
     * Khóa constructor để buộc mọi nơi phải lấy kết nối qua Database::connection().
     */
    private function __construct()
    {
    }

    /**
     * Trả về kết nối PDO duy nhất cho toàn bộ request (khởi tạo lười khi gọi lần đầu).
     *
     * @return PDO Kết nối PDO đã cấu hình sẵn chế độ lỗi và fetch mặc định
     */
    public static function connection(): PDO
    {
        if (self::$connection === null) {
            try {
                self::$connection = new PDO(
                    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
                    DB_USER,
                    DB_PASS,
                    [
                        // Ném PDOException khi truy vấn lỗi thay vì im lặng trả false
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        // Trả kết quả dạng mảng kết hợp (tên cột => giá trị) để tránh trùng cột số
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        // Tắt giả lập prepare: ép MySQL biên dịch prepared statement thật để chống SQL Injection
                        PDO::ATTR_EMULATE_PREPARES   => false,
                    ]
                );
            } catch (PDOException $e) {
                // Dừng ngay với mã 500 JSON để cả API lẫn trang đều nhận phản hồi rõ ràng khi DB sập
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                die(json_encode([
                    'success' => false,
                    'message' => 'Lỗi kết nối database: ' . $e->getMessage(),
                ], JSON_UNESCAPED_UNICODE));
            }
        }
        return self::$connection;
    }
}
