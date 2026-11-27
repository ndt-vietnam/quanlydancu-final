<?php
// ============================================================
// classes/Services/BaseService.php - Lớp cha cho các Service nghiệp vụ
// Vai trò : Cung cấp nền tảng dùng chung cho tầng Service (PDO, người thao tác,
//           ghi nhật ký audit, quản lý transaction và kiểm tra dữ liệu đầu vào).
// Phụ thuộc: PDO, AuditLogger, Format
// Luồng chính: Các Service nghiệp vụ kế thừa lớp này để đảm bảo chuẩn hóa dữ liệu
//              và tính toàn vẹn giao dịch CSDL.
// ============================================================

/**
 * Lớp trừu tượng nền tảng cho các Service có thao tác ghi dữ liệu và ghi audit log.
 */
abstract class BaseService
{
    /** @var PDO Kết nối cơ sở dữ liệu dùng chung trong các Service con. */
    protected PDO $pdo;

    /** @var int ID tài khoản đang thực hiện thao tác (phục vụ lưu vết và audit). */
    protected int $userId;

    /** @var AuditLogger Bộ ghi nhật ký hoạt động hệ thống gắn với người thao tác. */
    protected AuditLogger $audit;

    /**
     * Khởi tạo Service với kết nối CSDL và ID người dùng hiện tại.
     *
     * @param PDO $pdo    Kết nối PDO đang hoạt động.
     * @param int $userId ID tài khoản đang thực hiện nghiệp vụ.
     */
    public function __construct(PDO $pdo, int $userId)
    {
        $this->pdo = $pdo;
        $this->userId = $userId;
        $this->audit = new AuditLogger($pdo, $userId);
    }

    // ---------------- Quản lý Transaction ----------------

    /**
     * Thực thi một khối nghiệp vụ trong DB transaction; tự động rollback nếu phát sinh lỗi.
     * Giúp đảm bảo tính nguyên tử khi một nghiệp vụ ghi nhiều bảng cùng lúc.
     *
     * @param callable $fn Hàm chứa các thao tác CSDL cần chạy đồng bộ.
     * @return mixed Giá trị trả về từ hàm $fn.
     * @throws Throwable Ném lại nguyên vẹn ngoại lệ sau khi đã rollback.
     */
    protected function tx(callable $fn)
    {
        $this->pdo->beginTransaction();
        try {
            $result = $fn();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            // Chỉ rollback khi transaction vẫn đang mở (tránh lỗi nếu CSDL đã tự đóng)
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // ---------------- Tiện ích kiểm tra dữ liệu đầu vào ----------------

    /**
     * Kiểm tra và chuẩn hóa chuỗi ngày theo định dạng YYYY-MM-DD.
     *
     * @param string|null $v        Giá trị ngày đầu vào.
     * @param string      $label    Tên trường hiển thị trong thông báo lỗi.
     * @param bool        $required Có bắt buộc nhập hay không.
     * @param bool        $noFuture Không cho phép chọn ngày lớn hơn ngày hiện tại (vd: ngày sinh).
     * @return string|null Chuỗi ngày hợp lệ hoặc null nếu không bắt buộc và bị bỏ trống.
     * @throws DomainException Khi dữ liệu trống (nếu bắt buộc), sai định dạng hoặc vượt hiện tại.
     */
    protected static function date(?string $v, string $label, bool $required = true, bool $noFuture = false): ?string
    {
        $v = trim((string)$v);
        if ($v === '') {
            if ($required) {
                throw new DomainException("Vui lòng nhập $label.");
            }
            return null;
        }
        if (Format::validDate($v) === null) {
            throw new DomainException("$label không hợp lệ.");
        }
        // So sánh chuỗi trực tiếp an toàn vì cả hai đều theo chuẩn ISO YYYY-MM-DD
        if ($noFuture && $v > date('Y-m-d')) {
            throw new DomainException("$label không được ở tương lai.");
        }
        return $v;
    }

    /**
     * Kiểm tra định dạng giờ 24h (HH:MM hoặc HH:MM:SS); chuỗi rỗng trả về null.
     *
     * @param string|null $v     Giá trị giờ đầu vào.
     * @param string      $label Tên trường hiển thị trong thông báo lỗi.
     * @return string|null Chuỗi giờ hợp lệ hoặc null nếu không nhập.
     * @throws DomainException Khi giờ không đúng định dạng 00:00..23:59(:59).
     */
    protected static function time(?string $v, string $label): ?string
    {
        $v = trim((string)$v);
        if ($v === '') {
            return null;
        }
        // Regex kiểm tra giờ 00-23, phút 00-59 và phần giây tùy chọn 00-59
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v)) {
            throw new DomainException("$label không hợp lệ.");
        }
        return $v;
    }

    /**
     * Xác thực giá trị phải thuộc tập danh sách cho phép (whitelist enum).
     * Dùng so sánh nghiêm ngặt (strict) để ngăn truyền sai kiểu dữ liệu.
     *
     * @param mixed       $v       Giá trị đầu vào cần kiểm tra.
     * @param array       $allowed Danh sách các giá trị hợp lệ.
     * @param string      $label   Tên trường hiển thị trong thông báo lỗi.
     * @param string|null $default Giá trị mặc định khi đầu vào rỗng (nếu có).
     * @return string Giá trị hợp lệ đã xác thực.
     * @throws DomainException Khi giá trị không nằm trong danh sách cho phép.
     */
    protected static function oneOf($v, array $allowed, string $label, ?string $default = null): string
    {
        $v = (string)($v ?? '');
        if ($v === '' && $default !== null) {
            return $default;
        }
        if (!in_array($v, $allowed, true)) {
            throw new DomainException("$label không hợp lệ.");
        }
        return $v;
    }

    /**
     * Làm sạch chuỗi và bắt buộc không được để trống sau khi cắt khoảng trắng thừa.
     *
     * @param mixed  $v     Giá trị đầu vào.
     * @param string $label Tên trường hiển thị trong thông báo lỗi.
     * @return string Chuỗi đã làm sạch.
     * @throws DomainException Khi chuỗi rỗng.
     */
    protected static function required($v, string $label): string
    {
        $s = Format::clean($v);
        if ($s === '') {
            throw new DomainException("Vui lòng nhập $label.");
        }
        return $s;
    }
}
