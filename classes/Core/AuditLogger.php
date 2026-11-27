<?php
// ============================================================
// classes/Core/AuditLogger.php - Ghi nhật ký thao tác hệ thống
// Vai trò  : Cung cấp lớp bao gọn (wrapper) để các Service ghi vết
//            mọi thay đổi dữ liệu (thêm/sửa/xóa/khóa/mở khóa) vào bảng lich_su.
// Phụ thuộc: PDO, LichSuRepository
// ============================================================

/**
 * Bộ ghi nhật ký kiểm toán (Audit Log) gắn với một người dùng và địa chỉ IP cụ thể.
 * Giúp truy vết ai đã thao tác gì, lên đối tượng nào và vào thời điểm nào.
 */
final class AuditLogger
{
    /**
     * Các nhóm đối tượng được phép ghi nhật ký (khớp cột `loai` trong bảng `lich_su`):
     * - nhan_khau  : Biến động hộ gia đình và nhân khẩu
     * - kinh_doanh : Biến động cơ sở/hộ kinh doanh
     * - lich_trinh : Lịch làm việc của cán bộ ấp
     * - tai_khoan  : Thao tác quản trị tài khoản cán bộ
     */
    public const LOAI = ['nhan_khau', 'kinh_doanh', 'lich_trinh', 'tai_khoan'];

    /**
     * Các loại hành động chuẩn hóa (khớp cột `hanh_dong` trong bảng `lich_su`):
     * - them    : Tạo mới bản ghi
     * - sua     : Cập nhật thông tin
     * - xoa     : Xóa bản ghi
     * - khoa    : Khóa tài khoản cán bộ
     * - mo_khoa : Mở khóa tài khoản cán bộ
     */
    public const HANH_DONG = ['them', 'sua', 'xoa', 'khoa', 'mo_khoa'];

    /** @var LichSuRepository Repository thao tác trực tiếp với bảng `lich_su` */
    private LichSuRepository $repo;

    /** @var int|null ID tài khoản thực hiện thao tác (null nếu tác vụ hệ thống) */
    private ?int $userId;

    /** @var string Địa chỉ IP của client gửi request */
    private string $ip;

    /**
     * Khởi tạo AuditLogger cho ngữ cảnh một request.
     *
     * @param PDO         $pdo    Kết nối CSDL
     * @param int|null    $userId ID người dùng hiện tại (lấy từ Auth::id())
     * @param string|null $ip     IP client; mặc định đọc REMOTE_ADDR hoặc 127.0.0.1
     */
    public function __construct(PDO $pdo, ?int $userId, ?string $ip = null)
    {
        $this->repo = new LichSuRepository($pdo);
        $this->userId = $userId;
        $this->ip = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    /**
     * Lưu một dòng nhật ký thao tác vào bảng `lich_su`.
     *
     * @param string $loai     Nhóm đối tượng (nên thuộc AuditLogger::LOAI)
     * @param string $hanhDong Hành động thực hiện (nên thuộc AuditLogger::HANH_DONG)
     * @param string $doiTuong Tên/mã đối tượng bị tác động để hiển thị nhanh
     * @param string $chiTiet  Mô tả chi tiết thay đổi (tùy chọn)
     */
    public function log(string $loai, string $hanhDong, string $doiTuong, string $chiTiet = ''): void
    {
        $this->repo->insert($this->userId, $loai, $hanhDong, $doiTuong, $chiTiet, $this->ip);
    }
}
