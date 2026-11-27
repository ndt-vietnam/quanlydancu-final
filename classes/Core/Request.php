<?php
// ============================================================
// classes/Core/Request.php - Đọc & chuẩn hóa dữ liệu HTTP Request
// Vai trò  : Đóng gói $_GET, $_POST, $_SERVER và php://input (JSON body)
//            để Controller/trang đọc dữ liệu an toàn, nhất quán, có ép kiểu.
// Phụ thuộc: Không (sử dụng DomainException chuẩn PHP khi JSON lỗi)
// ============================================================

/**
 * Đối tượng đại diện cho HTTP request hiện tại.
 * Hỗ trợ đọc query string, form POST, JSON body (có cache nội bộ) và IP client.
 */
final class Request
{
    /** @var array|null Cache JSON body đã giải mã (vì php://input chỉ nên đọc 1 lần) */
    private ?array $body = null;

    // ---------------- Thông tin phương thức HTTP ----------------

    /**
     * Trả về HTTP method viết hoa (GET, POST, PUT, DELETE...).
     *
     * @return string
     */
    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * Kiểm tra request hiện tại có phải phương thức POST hay không.
     *
     * @return bool
     */
    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    // ---------------- Đọc tham số Query String ($_GET) ----------------

    /**
     * Lấy giá trị thô của một tham số GET.
     *
     * @param string $key     Tên tham số
     * @param mixed  $default Giá trị mặc định nếu không tồn tại
     * @return mixed
     */
    public function query(string $key, $default = null)
    {
        return $_GET[$key] ?? $default;
    }

    /**
     * Lấy tham số GET và ép kiểu sang số nguyên (dùng cho page, id, năm, tháng...).
     *
     * @param string $key     Tên tham số
     * @param int    $default Giá trị mặc định
     * @return int
     */
    public function queryInt(string $key, int $default = 0): int
    {
        return (int)($_GET[$key] ?? $default);
    }

    /**
     * Lấy tham số GET dạng chuỗi đã trim khoảng trắng; chống trường hợp client gửi mảng (?q[]=...).
     *
     * @param string $key     Tên tham số
     * @param string $default Giá trị mặc định nếu thiếu hoặc không phải chuỗi
     * @return string
     */
    public function queryString(string $key, string $default = ''): string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    /**
     * Gom các tham số GET có cùng tiền tố và bỏ tiền tố ở key kết quả.
     * Dùng cho trang có nhiều bộ lọc độc lập trên cùng URL (vd: ho_ma_ho -> ma_ho).
     *
     * @param string $prefix Tiền tố cần lọc (ví dụ: 'ho_', 'nk_')
     * @return array<string, string>
     */
    public function queryWithPrefix(string $prefix): array
    {
        $out = [];
        foreach ($_GET as $k => $v) {
            if (is_string($v) && strpos($k, $prefix) === 0) {
                $out[substr($k, strlen($prefix))] = $v;
            }
        }
        return $out;
    }

    // ---------------- Đọc dữ liệu Form POST & JSON Body ----------------

    /**
     * Lấy giá trị từ dữ liệu form POST truyền thống ($_POST).
     *
     * @param string $key     Tên trường form
     * @param mixed  $default Giá trị mặc định
     * @return mixed
     */
    public function post(string $key, $default = null)
    {
        return $_POST[$key] ?? $default;
    }

    /**
     * Đọc và giải mã phần thân JSON (từ fetch() với Content-Type: application/json).
     * Kết quả được cache vào $this->body để có thể gọi nhiều lần trong cùng request.
     *
     * @return array Mảng dữ liệu JSON đã giải mã
     * @throws DomainException Khi body không phải JSON object/array hợp lệ
     */
    public function json(): array
    {
        if ($this->body === null) {
            $raw = file_get_contents('php://input');
            $data = $raw === '' ? [] : json_decode($raw, true);
            if (!is_array($data)) {
                throw new DomainException('Dữ liệu gửi lên không hợp lệ.');
            }
            $this->body = $data;
        }
        return $this->body;
    }

    /**
     * Lấy một trường cụ thể từ JSON body.
     *
     * @param string $key     Tên khóa trong JSON
     * @param mixed  $default Giá trị mặc định nếu không có khóa
     * @return mixed
     */
    public function input(string $key, $default = null)
    {
        return $this->json()[$key] ?? $default;
    }

    /**
     * Lấy địa chỉ IP của client (dùng để ghi AuditLogger).
     *
     * @return string Địa chỉ IP hoặc '127.0.0.1' nếu chạy CLI/thiếu header
     */
    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }
}
