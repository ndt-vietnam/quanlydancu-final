<?php
// ============================================================
// classes/Services/LichTrinhService.php - Nghiệp vụ Lịch trình Cán bộ
// Vai trò : Xử lý xem, thống kê, thêm, sửa, xóa lịch công tác/trực của cán bộ
//           trong phạm vi ấp hiện tại; được gọi bởi LichTrinhController.
// Phụ thuộc: BaseService, LichTrinhRepository, UserRepository, Format
// Luồng chính: Xác thực cán bộ thuộc ấp -> làm sạch dữ liệu ngày/giờ/trạng thái
//              -> lưu CSDL -> ghi nhật ký audit.
// ============================================================

/**
 * Service quản lý lịch trình công tác theo ngày của các cán bộ trong cùng một ấp.
 */
class LichTrinhService extends BaseService
{
    /** @var LichTrinhRepository Repository thao tác bảng lịch trình. */
    private LichTrinhRepository $repo;

    /** @var UserRepository Repository kiểm tra danh sách và phạm vi ấp của cán bộ. */
    private UserRepository $users;

    /** @var int Mã ấp quản lý hiện tại (dùng để cô lập dữ liệu giữa các ấp). */
    private int $ap;

    /**
     * Khởi tạo LichTrinhService cho một ấp và người thao tác cụ thể.
     *
     * @param PDO $pdo    Kết nối PDO đang hoạt động.
     * @param int $ap     Mã ấp của cán bộ đang đăng nhập.
     * @param int $userId ID cán bộ đang thực hiện thao tác.
     */
    public function __construct(PDO $pdo, int $ap, int $userId)
    {
        parent::__construct($pdo, $userId);
        $this->ap = $ap;
        $this->repo = new LichTrinhRepository($pdo);
        $this->users = new UserRepository($pdo);
    }

    // ---------------- Truy vấn & Thống kê ----------------

    /**
     * Lấy danh sách lịch trình của ấp theo một ngày cụ thể (mặc định là hôm nay nếu ngày sai).
     *
     * @param string $ngay Chuỗi ngày cần xem (YYYY-MM-DD).
     * @return array Danh sách lịch trình trong ngày.
     */
    public function listByDate(string $ngay): array
    {
        $ngay = Format::validDate($ngay, date('Y-m-d'));
        return $this->repo->listByDate($this->ap, $ngay);
    }

    /**
     * Thống kê số lượng lịch trình theo trạng thái trong một ngày của ấp.
     *
     * @param string $ngay Chuỗi ngày cần thống kê (YYYY-MM-DD).
     * @return array Mảng thống kê theo từng trạng thái.
     */
    public function statsByDate(string $ngay): array
    {
        $ngay = Format::validDate($ngay, date('Y-m-d'));
        return $this->repo->statsByDate($this->ap, $ngay);
    }

    /**
     * Lấy danh sách cán bộ đang hoạt động thuộc ấp (dùng để đổ dropdown phân công lịch).
     *
     * @return array Danh sách cán bộ đang hoạt động.
     */
    public function activeCanBo(): array
    {
        return $this->users->activeCanBoByAp($this->ap);
    }

    /**
     * Đếm tổng số cán bộ đang hoạt động trong ấp.
     *
     * @return int Số lượng cán bộ.
     */
    public function countCanBo(): int
    {
        return $this->users->countActiveCanBo($this->ap);
    }

    /**
     * Lấy chi tiết một lịch trình theo ID trong phạm vi ấp hiện tại.
     *
     * @param int $id ID lịch trình.
     * @return array Bản ghi lịch trình.
     * @throws DomainException Khi không tìm thấy hoặc lịch trình thuộc ấp khác.
     */
    public function get(int $id): array
    {
        $row = $this->repo->find($id, $this->ap);
        if (!$row) {
            throw new DomainException('Không tìm thấy lịch trình.');
        }
        return $row;
    }

    // ---------------- Thêm, Sửa & Xóa ----------------

    /**
     * Tạo mới một lịch trình cho cán bộ thuộc ấp và ghi nhật ký audit.
     *
     * @param array $in Dữ liệu đầu vào từ form/API.
     * @return int ID lịch trình vừa tạo.
     * @throws DomainException Khi cán bộ không thuộc ấp hoặc dữ liệu không hợp lệ.
     */
    public function create(array $in): int
    {
        $d = $this->cleanData($in, (int)($in['user_id'] ?? 0));
        $id = $this->repo->create($this->userId, $d);
        $this->audit->log('lich_trinh', 'them', $d['hoat_dong']);
        return $id;
    }

    /**
     * Cập nhật nội dung một lịch trình thuộc ấp hiện tại.
     *
     * @param int   $id ID lịch trình cần sửa.
     * @param array $in Dữ liệu cập nhật.
     * @return void
     * @throws DomainException Khi lịch trình không tồn tại hoặc dữ liệu sai quy tắc.
     */
    public function update(int $id, array $in): void
    {
        // Đảm bảo lịch trình tồn tại và thuộc đúng ấp trước khi cập nhật
        $this->get($id);
        // Nếu form không gửi user_id thì mặc định gán cho chính cán bộ đang thao tác
        $targetUid = !empty($in['user_id']) ? (int)$in['user_id'] : $this->userId;
        $d = $this->cleanData($in, $targetUid);
        $this->repo->update($id, $d);
        $this->audit->log('lich_trinh', 'sua', $d['hoat_dong']);
    }

    /**
     * Xóa một lịch trình thuộc ấp hiện tại và ghi nhật ký audit.
     *
     * @param int $id ID lịch trình cần xóa.
     * @return void
     * @throws DomainException Khi không tìm thấy lịch trình trong ấp.
     */
    public function delete(int $id): void
    {
        $row = $this->get($id);
        $this->repo->delete($id);
        $this->audit->log('lich_trinh', 'xoa', $row['hoat_dong']);
    }

    // ---------------- Chuẩn hóa & Kiểm tra dữ liệu ----------------

    /**
     * Xác thực quyền theo ấp của cán bộ được gắn lịch và chuẩn hóa toàn bộ trường đầu vào.
     *
     * @param array $in        Dữ liệu thô từ request.
     * @param int   $targetUid ID cán bộ được phân công lịch trình.
     * @return array Mảng dữ liệu sạch sẵn sàng ghi vào CSDL.
     * @throws DomainException Khi cán bộ không thuộc ấp hoặc trường ngày/giờ/trạng thái sai.
     */
    private function cleanData(array $in, int $targetUid): array
    {
        // Chặn gán lịch trình cho cán bộ thuộc ấp khác (phân quyền theo ấp)
        if ($targetUid <= 0 || !$this->users->belongsToAp($targetUid, $this->ap)) {
            throw new DomainException('Cán bộ không thuộc ấp này.');
        }
        return [
            'user_id'    => $targetUid,
            'ngay'       => self::date($in['ngay'] ?? date('Y-m-d'), 'ngày lịch trình'),
            'trang_thai' => self::oneOf($in['trang_thai'] ?? '', LichTrinhRepository::TRANG_THAI, 'Trạng thái', 'lam_viec'),
            'hoat_dong'  => self::required($in['hoat_dong'] ?? '', 'nội dung hoạt động'),
            'tu_gio'     => self::time($in['tu_gio'] ?? '', 'giờ bắt đầu'),
            'den_gio'    => self::time($in['den_gio'] ?? '', 'giờ kết thúc'),
            'dia_diem'   => Format::clean($in['dia_diem'] ?? ''),
            'ghi_chu'    => Format::clean($in['ghi_chu'] ?? ''),
        ];
    }
}
