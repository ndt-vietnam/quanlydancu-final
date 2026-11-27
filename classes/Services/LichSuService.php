<?php
// ============================================================
// classes/Services/LichSuService.php - Truy xuất lịch sử thao tác theo ấp
// Vai trò : Tổng hợp và lọc nhật ký thao tác (audit log) giới hạn trong phạm vi
//           các cán bộ thuộc ấp hiện tại; được gọi từ trang/API lịch sử.
// Phụ thuộc: PDO, LichSuRepository, UserRepository
// Luồng chính: Lấy danh sách ID cán bộ của ấp -> truy vấn nhật ký theo bộ lọc & phân trang.
// ============================================================

/**
 * Service tra cứu lịch sử thao tác, đảm bảo cô lập dữ liệu theo từng ấp quản lý.
 */
class LichSuService
{
    /** @var LichSuRepository Repository đọc bảng lịch sử thao tác. */
    private LichSuRepository $repo;

    /** @var UserRepository Repository lấy danh sách ID cán bộ theo ấp. */
    private UserRepository $users;

    /** @var int Mã ấp đang xem lịch sử (dùng để giới hạn phạm vi dữ liệu). */
    private int $ap;

    /**
     * Khởi tạo Service tra cứu lịch sử cho một ấp cụ thể.
     *
     * @param PDO $pdo Kết nối PDO đang hoạt động.
     * @param int $ap  Mã ấp của cán bộ đang đăng nhập.
     */
    public function __construct(PDO $pdo, int $ap)
    {
        $this->repo = new LichSuRepository($pdo);
        $this->users = new UserRepository($pdo);
        $this->ap = $ap;
    }

    /**
     * Tìm kiếm và phân trang lịch sử thao tác chỉ của các cán bộ thuộc ấp hiện tại.
     *
     * @param string $loai   Phân hệ cần lọc (vd: 'nhan_khau', 'kinh_doanh', 'lich_trinh', '').
     * @param array  $filter Mảng điều kiện lọc bổ sung (từ khóa, khoảng ngày, hành động...).
     * @param int    $page   Trang hiện tại (bắt đầu từ 1).
     * @param int    $limit  Số bản ghi tối đa trên mỗi trang.
     * @return array Kết quả gồm danh sách bản ghi và thông tin phân trang.
     */
    public function search(string $loai, array $filter, int $page, int $limit = 30): array
    {
        // Lấy toàn bộ ID cán bộ thuộc ấp để chặn xem chéo nhật ký của ấp khác
        $ids = $this->users->idsByAp($this->ap);
        return $this->repo->search($loai, $ids, $filter, $page, $limit);
    }
}
