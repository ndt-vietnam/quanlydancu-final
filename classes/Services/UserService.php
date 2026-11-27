<?php
// ============================================================
// classes/Services/UserService.php - Nghiệp vụ quản lý tài khoản Cán bộ (Admin)
// Vai trò : Thực thi các thao tác thống kê, liệt kê, tạo, sửa và khóa/mở khóa
//           tài khoản cán bộ ấp; được gọi bởi AdminController.
// Phụ thuộc: BaseService, UserRepository, Format
// Luồng chính: Kiểm tra dữ liệu đầu vào -> kiểm tra trùng username -> ghi CSDL
//              (kèm transaction khi cập nhật nhiều bước) -> ghi audit log.
// ============================================================

/**
 * Service quản lý vòng đời tài khoản cán bộ ấp dành riêng cho quản trị viên (Admin).
 */
class UserService extends BaseService
{
    /** @var UserRepository Repository thao tác bảng tài khoản người dùng. */
    private UserRepository $repo;

    /**
     * Khởi tạo UserService gắn với ID Admin đang thực hiện thao tác.
     *
     * @param PDO $pdo     Kết nối PDO đang hoạt động.
     * @param int $adminId ID tài khoản Admin để ghi nhật ký audit.
     */
    public function __construct(PDO $pdo, int $adminId)
    {
        parent::__construct($pdo, $adminId);
        $this->repo = new UserRepository($pdo);
    }

    // ---------------- Truy vấn & Thống kê ----------------

    /**
     * Lấy số liệu thống kê tổng quan tài khoản cán bộ (tổng số, đang hoạt động, bị khóa...).
     *
     * @return array Mảng số liệu thống kê.
     */
    public function stats(): array
    {
        return $this->repo->statsCanBo();
    }

    /**
     * Lấy danh sách tài khoản cán bộ có hỗ trợ tìm kiếm, lọc theo ấp và phân trang.
     *
     * @param string   $q     Từ khóa tìm kiếm (tên đăng nhập, họ tên, chức vụ...).
     * @param int|null $ap    Mã ấp cần lọc (null nếu lấy tất cả các ấp).
     * @param int      $page  Trang hiện tại.
     * @param int      $limit Số bản ghi mỗi trang.
     * @return array Kết quả gồm danh sách tài khoản và thông tin phân trang.
     */
    public function list(string $q, ?int $ap, int $page, int $limit = 20): array
    {
        return $this->repo->listCanBo($q, $ap, $page, $limit);
    }

    /**
     * Lấy chi tiết một tài khoản cán bộ theo ID; ném lỗi nếu không tồn tại.
     *
     * @param int $id ID tài khoản cán bộ.
     * @return array Dữ liệu chi tiết tài khoản.
     * @throws DomainException Khi không tìm thấy tài khoản cán bộ tương ứng.
     */
    public function get(int $id): array
    {
        $row = $this->repo->findCanBo($id);
        if (!$row) {
            throw new DomainException('Không tìm thấy tài khoản.');
        }
        return $row;
    }

    // ---------------- Tạo, Sửa & Khóa/Mở khóa ----------------

    /**
     * Tạo mới tài khoản cán bộ ấp sau khi kiểm tra hợp lệ và tính duy nhất của username.
     *
     * @param array $in Dữ liệu đầu vào từ form/API.
     * @return int ID tài khoản vừa được tạo.
     * @throws DomainException Khi thiếu trường bắt buộc, chưa chọn ấp hoặc trùng username.
     */
    public function create(array $in): int
    {
        $username = self::required($in['username'] ?? '', 'tên đăng nhập');
        $password = (string)($in['password'] ?? '');
        if ($password === '') {
            throw new DomainException('Vui lòng nhập mật khẩu.');
        }
        $hoTen = self::required($in['ho_ten'] ?? '', 'họ tên');
        $chucVu = self::required($in['chuc_vu'] ?? '', 'chức vụ');
        $ap = (int)($in['ap_quan_ly'] ?? 0);
        if ($ap <= 0) {
            throw new DomainException('Vui lòng chọn ấp quản lý.');
        }
        // Đảm bảo tên đăng nhập là duy nhất trên toàn hệ thống
        if ($this->repo->usernameExists($username)) {
            throw new DomainException('Tên đăng nhập đã tồn tại.');
        }

        $id = $this->repo->createCanBo([
            'username'   => $username,
            'password'   => $password,
            'ho_ten'     => $hoTen,
            'chuc_vu'    => $chucVu,
            'ap_quan_ly' => $ap,
            'trang_thai' => isset($in['trang_thai']) ? (int)$in['trang_thai'] : 1,
            'ghi_chu'    => Format::clean($in['ghi_chu'] ?? ''),
        ]);
        $this->audit->log('tai_khoan', 'them', $username);
        return $id;
    }

    /**
     * Cập nhật thông tin tài khoản cán bộ (và mật khẩu nếu Admin có nhập mới).
     * Chạy trong transaction để thông tin cơ bản, mật khẩu và audit log đồng bộ.
     *
     * @param int   $id ID tài khoản cán bộ cần cập nhật.
     * @param array $in Dữ liệu cập nhật từ form/API.
     * @return void
     * @throws DomainException Khi tài khoản không tồn tại hoặc dữ liệu đầu vào không hợp lệ.
     */
    public function update(int $id, array $in): void
    {
        // Xác nhận tài khoản tồn tại trước khi xử lý
        $this->get($id);
        $hoTen = self::required($in['ho_ten'] ?? '', 'họ tên');
        $chucVu = self::required($in['chuc_vu'] ?? '', 'chức vụ');
        $ap = (int)($in['ap_quan_ly'] ?? 0);
        if ($ap <= 0) {
            throw new DomainException('Vui lòng chọn ấp quản lý.');
        }

        $this->tx(function () use ($id, $hoTen, $chucVu, $ap, $in) {
            $this->repo->updateCanBo($id, [
                'ho_ten'     => $hoTen,
                'chuc_vu'    => $chucVu,
                'ap_quan_ly' => $ap,
                'trang_thai' => (int)($in['trang_thai'] ?? 1),
                'ghi_chu'    => Format::clean($in['ghi_chu'] ?? ''),
            ]);
            // Chỉ đổi mật khẩu khi Admin chủ động nhập mật khẩu mới; bỏ trống nghĩa là giữ nguyên
            if (!empty($in['password'])) {
                $this->repo->updatePassword($id, (string)$in['password']);
            }
            $this->audit->log('tai_khoan', 'sua', $hoTen);
        });
    }

    /**
     * Đảo trạng thái hoạt động của tài khoản cán bộ (1 -> 0: khóa, 0 -> 1: mở khóa).
     *
     * @param int $id ID tài khoản cán bộ.
     * @return int Trạng thái mới sau khi đảo (1 = hoạt động, 0 = bị khóa).
     * @throws DomainException Khi không tìm thấy tài khoản.
     */
    public function toggle(int $id): int
    {
        $row = $this->get($id);
        $new = (int)$row['trang_thai'] ? 0 : 1;
        $this->repo->setTrangThai($id, $new);
        $this->audit->log('tai_khoan', $new ? 'mo_khoa' : 'khoa', $row['username']);
        return $new;
    }
}
