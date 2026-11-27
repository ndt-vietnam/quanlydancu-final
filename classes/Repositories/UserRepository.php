<?php
// ============================================================
// classes/Repositories/UserRepository.php - Truy vấn bảng users
// Vai trò  : Tầng Repository quản lý tài khoản đăng nhập (admin, can_bo), quản trị danh sách
//            cán bộ ở trang Admin và tra cứu cán bộ theo ấp (phân công lịch trình, lọc nhật ký).
//            Được gọi bởi AuthService, UserService, LichTrinhService và LichSuService.
// Phụ thuộc: BaseRepository (lớp cha cung cấp helper PDO và tính offset phân trang).
// ============================================================

/**
 * Repository thao tác với bảng `users`.
 * Phân biệt rõ 2 nhóm truy vấn:
 * - Xác thực (findByUsername/findById): trả về cả cột `password` (hash) để AuthService đối chiếu.
 * - Hiển thị/quản lý (listCanBo/findCanBo/activeCanBoByAp): tuyệt đối không SELECT cột `password`.
 */
class UserRepository extends BaseRepository
{
    /**
     * Danh sách cột công khai khi hiển thị danh sách cán bộ (loại trừ cột `password` vì bảo mật).
     */
    private const PUBLIC_COLS = 'id, username, ho_ten, chuc_vu, ap_quan_ly, trang_thai, ngay_tao';

    // ---------------- Xác thực & kiểm tra tài khoản ----------------

    /**
     * Tìm tài khoản theo tên đăng nhập và vai trò (dùng khi đăng nhập cổng cán bộ hoặc cổng admin).
     *
     * @param string $username Tên đăng nhập
     * @param string $role     Vai trò ('can_bo' hoặc 'admin') để tách biệt hai cổng đăng nhập
     * @return array|null Bản ghi đầy đủ (gồm password hash) hoặc null nếu không khớp
     */
    public function findByUsername(string $username, string $role): ?array
    {
        return $this->one('SELECT * FROM users WHERE username=? AND role=? LIMIT 1', [$username, $role]);
    }

    /**
     * Tìm tài khoản theo ID (dùng khi kiểm tra mật khẩu cũ lúc đổi mật khẩu hoặc nạp thông tin user).
     *
     * @param int $id ID tài khoản
     * @return array|null Bản ghi đầy đủ hoặc null nếu không tồn tại
     */
    public function findById(int $id): ?array
    {
        return $this->one('SELECT * FROM users WHERE id=? LIMIT 1', [$id]);
    }

    /**
     * Kiểm tra tên đăng nhập đã tồn tại trong toàn hệ thống (không phân biệt vai trò) hay chưa.
     *
     * @param string $username Tên đăng nhập cần kiểm tra
     * @return bool true nếu username đã có người sử dụng
     */
    public function usernameExists(string $username): bool
    {
        return (bool)$this->scalar('SELECT COUNT(*) FROM users WHERE username=?', [$username]);
    }

    // ---------------- Cán bộ (admin quản lý) ----------------

    /**
     * Lấy danh sách tài khoản cán bộ có lọc theo ấp, từ khóa và phân trang (dành cho Admin).
     *
     * @param string   $q     Từ khóa tìm theo username hoặc họ tên
     * @param int|null $ap    Mã ấp cần lọc (null hoặc 0 để lấy tất cả các ấp)
     * @param int      $page  Trang hiện tại (bắt đầu từ 1)
     * @param int      $limit Số dòng tối đa mỗi trang
     * @return array{rows: array, total: int} Danh sách cán bộ (chỉ gồm PUBLIC_COLS) và tổng số bản ghi
     */
    public function listCanBo(string $q, ?int $ap, int $page, int $limit): array
    {
        // Chỉ liệt kê tài khoản vai trò 'can_bo', không bao giờ trả về tài khoản 'admin'
        $where = ["role='can_bo'"];
        $params = [];
        if ($ap) {
            $where[] = 'ap_quan_ly=?';
            $params[] = $ap;
        }
        if ($q !== '') {
            $where[] = '(username LIKE ? OR ho_ten LIKE ?)';
            array_push($params, "%$q%", "%$q%");
        }
        $w = implode(' AND ', $where);
        $total = (int)$this->scalar("SELECT COUNT(*) FROM users WHERE $w", $params);
        $rows = $this->all(
            'SELECT ' . self::PUBLIC_COLS . " FROM users WHERE $w ORDER BY ap_quan_ly, ho_ten LIMIT "
                . (int)$limit . ' OFFSET ' . self::offset($page, $limit),
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Lấy thông tin chi tiết một cán bộ để nạp vào form sửa (không trả về cột `password`).
     *
     * @param int $id ID cán bộ
     * @return array|null Thông tin cán bộ hoặc null nếu không tồn tại / không phải role 'can_bo'
     */
    public function findCanBo(int $id): ?array
    {
        return $this->one(
            "SELECT id, username, ho_ten, chuc_vu, ap_quan_ly, trang_thai, ghi_chu FROM users WHERE id=? AND role='can_bo'",
            [$id]
        );
    }

    /**
     * Tạo mới một tài khoản cán bộ (cố định role = 'can_bo').
     *
     * @param array $d Dữ liệu cán bộ: username, password (đã hash), ho_ten, chuc_vu, ap_quan_ly, trang_thai, ghi_chu
     * @return int ID tài khoản vừa tạo
     */
    public function createCanBo(array $d): int
    {
        $this->run(
            "INSERT INTO users (username, password, ho_ten, chuc_vu, ap_quan_ly, role, trang_thai, ghi_chu)
             VALUES (?,?,?,?,?,'can_bo',?,?)",
            [$d['username'], $d['password'], $d['ho_ten'], $d['chuc_vu'], $d['ap_quan_ly'], $d['trang_thai'], $d['ghi_chu']]
        );
        return $this->insertId();
    }

    /**
     * Cập nhật thông tin hành chính của tài khoản cán bộ (ràng buộc `role='can_bo'` tránh sửa nhầm admin).
     *
     * @param int   $id ID cán bộ cần cập nhật
     * @param array $d  Dữ liệu mới: ho_ten, chuc_vu, ap_quan_ly, trang_thai, ghi_chu
     * @return void
     */
    public function updateCanBo(int $id, array $d): void
    {
        $this->run(
            "UPDATE users SET ho_ten=?, chuc_vu=?, ap_quan_ly=?, trang_thai=?, ghi_chu=? WHERE id=? AND role='can_bo'",
            [$d['ho_ten'], $d['chuc_vu'], $d['ap_quan_ly'], $d['trang_thai'], $d['ghi_chu'], $id]
        );
    }

    /**
     * Cập nhật mật khẩu đã băm (hash) cho một tài khoản.
     *
     * @param int    $id   ID tài khoản
     * @param string $hash Chuỗi mật khẩu đã mã hóa bằng password_hash()
     * @return void
     */
    public function updatePassword(int $id, string $hash): void
    {
        $this->run('UPDATE users SET password=? WHERE id=?', [$hash, $id]);
    }

    /**
     * Bật/khóa trạng thái hoạt động của tài khoản (`1`: hoạt động, `0`: bị khóa).
     *
     * @param int $id        ID tài khoản
     * @param int $trangThai Trạng thái mới (1 hoặc 0)
     * @return void
     */
    public function setTrangThai(int $id, int $trangThai): void
    {
        $this->run('UPDATE users SET trang_thai=? WHERE id=?', [$trangThai, $id]);
    }

    /**
     * Thống kê tổng số cán bộ, số đang hoạt động và số bị khóa (hiển thị trên dashboard Admin).
     * Dùng COALESCE(..., 0) để tránh giá trị NULL khi chưa có cán bộ nào.
     *
     * @return array Mảng gồm các khóa: tong, hoat_dong, khoa
     */
    public function statsCanBo(): array
    {
        return $this->one(
            "SELECT COUNT(*) AS tong, COALESCE(SUM(trang_thai=1),0) AS hoat_dong, COALESCE(SUM(trang_thai=0),0) AS khoa
             FROM users WHERE role='can_bo'"
        );
    }

    // ---------------- Theo ấp ----------------

    /**
     * Lấy danh sách cán bộ đang hoạt động của một ấp (dùng đổ vào dropdown phân công lịch trình).
     *
     * @param int $ap Mã ấp
     * @return array Danh sách bản ghi gọn gồm id, ho_ten, chuc_vu
     */
    public function activeCanBoByAp(int $ap): array
    {
        return $this->all(
            "SELECT id, ho_ten, chuc_vu FROM users WHERE ap_quan_ly=? AND role='can_bo' AND trang_thai=1 ORDER BY ho_ten",
            [$ap]
        );
    }

    /**
     * Đếm số cán bộ đang hoạt động của một ấp (dùng cho thẻ thống kê lịch trình / tổng quan ấp).
     *
     * @param int $ap Mã ấp
     * @return int Số lượng cán bộ đang hoạt động
     */
    public function countActiveCanBo(int $ap): int
    {
        return (int)$this->scalar("SELECT COUNT(*) FROM users WHERE ap_quan_ly=? AND role='can_bo' AND trang_thai=1", [$ap]);
    }

    /**
     * Kiểm tra một tài khoản có thuộc quyền quản lý của ấp chỉ định hay không
     * (dùng để chặn phân công lịch trình cho cán bộ thuộc ấp khác).
     *
     * @param int $userId ID cán bộ cần kiểm tra
     * @param int $ap     Mã ấp hiện tại
     * @return bool true nếu cán bộ thuộc ấp này
     */
    public function belongsToAp(int $userId, int $ap): bool
    {
        return (bool)$this->scalar('SELECT COUNT(*) FROM users WHERE id=? AND ap_quan_ly=?', [$userId, $ap]);
    }

    /**
     * Lấy danh sách ID tất cả tài khoản thuộc một ấp (dùng cho LichSuRepository::search
     * để giới hạn nhật ký thao tác trong phạm vi cán bộ của ấp).
     *
     * @param int $ap Mã ấp
     * @return int[] Mảng các ID người dùng (đã ép kiểu int)
     */
    public function idsByAp(int $ap): array
    {
        return array_map('intval', array_column($this->all('SELECT id FROM users WHERE ap_quan_ly=?', [$ap]), 'id'));
    }
}
