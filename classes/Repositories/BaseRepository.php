<?php
// ============================================================
// classes/Repositories/BaseRepository.php - Lớp nền cho các Repository
// Vai trò : Cung cấp các hàm tiện ích bọc PDO (prepared statement, lấy
//           nhiều/một dòng, giá trị đơn, đếm dòng ảnh hưởng, phân trang)
//           để các lớp Repository con chỉ tập trung vào câu lệnh SQL.
// Phụ thuộc: PDO (PHP Data Objects).
// Luồng chính: Các lớp con kế thừa và gọi all()/one()/scalar()/run()
//              thay vì tự chuẩn bị và thực thi PDOStatement lặp lại.
// ============================================================

/**
 * Lớp trừu tượng nền tảng cho tầng truy xuất dữ liệu (Repository).
 *
 * Mọi truy vấn đều thực thi qua prepared statement với tham số ràng buộc
 * nhằm phòng chống SQL Injection và chuẩn hóa cách đọc kết quả từ PDO.
 */
abstract class BaseRepository
{
    /** @var PDO Kết nối CSDL dùng chung được tiêm vào từ tầng khởi tạo. */
    protected PDO $pdo;

    /**
     * Khởi tạo Repository với kết nối PDO.
     *
     * @param PDO $pdo Đối tượng kết nối CSDL đã cấu hình sẵn fetch mode và error mode.
     */
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // ---------------- Các hàm thực thi truy vấn đọc (SELECT) ----------------

    /**
     * Thực thi câu lệnh SELECT và trả về toàn bộ các dòng kết quả.
     *
     * Dùng prepared statement để đảm bảo an toàn khi có tham số từ người dùng.
     *
     * @param string $sql    Câu truy vấn SQL có placeholder (? hoặc :ten).
     * @param array  $params Mảng giá trị tham số truyền vào truy vấn.
     * @return array Danh sách các dòng bản ghi (mảng rỗng nếu không có dữ liệu).
     */
    protected function all(string $sql, array $params = []): array
    {
        $s = $this->pdo->prepare($sql);
        $s->execute($params);
        return $s->fetchAll();
    }

    /**
     * Thực thi câu lệnh SELECT và trả về duy nhất dòng đầu tiên.
     *
     * Chuyển đổi giá trị false của PDO::fetch() thành null để tầng gọi
     * dễ kiểm tra bằng kiểu trả về nullable (?array).
     *
     * @param string $sql    Câu truy vấn SQL.
     * @param array  $params Mảng tham số ràng buộc.
     * @return array|null Mảng dữ liệu bản ghi hoặc null nếu không tìm thấy.
     */
    protected function one(string $sql, array $params = []): ?array
    {
        $s = $this->pdo->prepare($sql);
        $s->execute($params);
        return $s->fetch() ?: null;
    }

    /**
     * Thực thi câu lệnh SELECT và lấy giá trị ở cột đầu tiên của dòng đầu tiên.
     *
     * Thường dùng cho COUNT(*), SUM(...), MAX(...) hoặc kiểm tra tồn tại bảng.
     *
     * @param string $sql    Câu truy vấn SQL trả về một ô dữ liệu.
     * @param array  $params Mảng tham số ràng buộc.
     * @return mixed Giá trị cột đầu tiên, hoặc false nếu không có dòng nào.
     */
    protected function scalar(string $sql, array $params = [])
    {
        $s = $this->pdo->prepare($sql);
        $s->execute($params);
        return $s->fetchColumn();
    }

    // ---------------- Các hàm ghi dữ liệu & hỗ trợ phân trang ----------------

    /**
     * Thực thi câu lệnh thay đổi dữ liệu (INSERT, UPDATE, DELETE).
     *
     * @param string $sql    Câu lệnh SQL cập nhật dữ liệu.
     * @param array  $params Mảng tham số ràng buộc.
     * @return int Số bản ghi bị ảnh hưởng bởi câu lệnh.
     */
    protected function run(string $sql, array $params = []): int
    {
        $s = $this->pdo->prepare($sql);
        $s->execute($params);
        return $s->rowCount();
    }

    /**
     * Lấy khóa chính AUTO_INCREMENT vừa được sinh ra ở lệnh INSERT gần nhất.
     *
     * @return int ID bản ghi vừa chèn (ép kiểu int vì PDO trả về string).
     */
    protected function insertId(): int
    {
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Tính giá trị OFFSET cho phân trang SQL từ số trang (bắt đầu từ 1).
     *
     * Dùng max(1, $page) để tránh offset âm nếu tham số trang truyền vào <= 0.
     *
     * @param int $page  Số trang hiện tại (từ 1 trở đi).
     * @param int $limit Số bản ghi trên mỗi trang.
     * @return int Vị trí bản ghi bắt đầu (>= 0).
     */
    protected static function offset(int $page, int $limit): int
    {
        return (max(1, $page) - 1) * $limit;
    }
}
