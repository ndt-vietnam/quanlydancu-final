<?php
// ============================================================
// classes/Repositories/KinhDoanhRepository.php - Truy vấn bảng co_so_kinh_doanh
// Vai trò  : Tầng Repository quản lý CRUD, lọc/phân trang và thống kê cơ sở kinh doanh
//            theo từng ấp. Được gọi bởi KinhDoanhService và api/export.php.
// Phụ thuộc: BaseRepository (lớp cha cung cấp helper PDO và tính offset phân trang).
// ============================================================

/**
 * Repository thao tác với bảng `co_so_kinh_doanh`.
 * Mọi truy vấn đọc/ghi/xóa đều ràng buộc theo cột `ap` để cô lập dữ liệu giữa các ấp.
 */
class KinhDoanhRepository extends BaseRepository
{
    /**
     * Danh sách loại hình kinh doanh hợp lệ (dùng để whitelist khi validate ở Service):
     * - ho_kinh_doanh : Hộ kinh doanh cá thể có đăng ký
     * - doanh_nghiep  : Doanh nghiệp có đăng ký
     * - khong_dang_ky : Cơ sở nhỏ lẻ chưa đăng ký kinh doanh
     */
    public const LOAI_HINH  = ['ho_kinh_doanh', 'doanh_nghiep', 'khong_dang_ky'];

    /**
     * Danh sách trạng thái hoạt động hợp lệ (dùng để whitelist khi lọc và lưu):
     * - dang_hoat_dong : Đang kinh doanh bình thường
     * - tam_ngung      : Tạm ngừng hoạt động
     * - cham_dut       : Đã chấm dứt kinh doanh
     */
    public const TRANG_THAI = ['dang_hoat_dong', 'tam_ngung', 'cham_dut'];

    /**
     * Danh sách cột nghiệp vụ dùng chung cho INSERT và UPDATE (tránh lặp tên cột,
     * đồng thời đảm bảo thứ tự tham số khớp tuyệt đối với hàm values()).
     */
    private const FIELDS = [
        'ten_co_so', 'loai_hinh', 'ma_hkd', 'ma_so_thue', 'nganh_nghe', 'tong_lao_dong',
        'trang_thai', 'chu_co_so', 'so_cccd_chu', 'so_dien_thoai', 'dia_chi_tai_ap',
    ];

    // ---------------- Truy vấn danh sách & chi tiết ----------------

    /**
     * Lấy danh sách cơ sở kinh doanh theo ấp có lọc và phân trang.
     *
     * @param int    $ap        Mã ấp (ràng buộc phân quyền dữ liệu theo ấp)
     * @param string $loai      Nhóm loại hình: 'all' | 'co_dk' (có đăng ký) | 'khong_dk' (chưa đăng ký)
     * @param string $trangThai Trạng thái hoạt động (chỉ áp dụng nếu nằm trong TRANG_THAI)
     * @param string $q         Từ khóa tìm kiếm theo tên cơ sở, chủ cơ sở, mã HKD hoặc mã số thuế
     * @param int    $page      Trang hiện tại (bắt đầu từ 1)
     * @param int    $limit     Số dòng tối đa mỗi trang
     * @return array{rows: array, total: int} Danh sách bản ghi trang hiện tại và tổng số bản ghi khớp
     */
    public function list(int $ap, string $loai, string $trangThai, string $q, int $page, int $limit): array
    {
        // Luôn khóa điều kiện theo ấp trước để cán bộ chỉ thấy dữ liệu ấp mình
        $where = ['ap=?'];
        $params = [$ap];

        // Gom 2 loại hình có giấy phép vào nhóm 'co_dk' để khớp bộ lọc giao diện
        if ($loai === 'co_dk') {
            $where[] = "loai_hinh IN ('ho_kinh_doanh','doanh_nghiep')";
        } elseif ($loai === 'khong_dk') {
            $where[] = "loai_hinh='khong_dang_ky'";
        }

        // Chỉ lọc trạng thái khi giá trị nằm trong whitelist TRANG_THAI
        if (in_array($trangThai, self::TRANG_THAI, true)) {
            $where[] = 'trang_thai=?';
            $params[] = $trangThai;
        }

        // Tìm kiếm gần đúng (LIKE) qua prepared statement để chống SQL injection
        if ($q !== '') {
            $where[] = '(ten_co_so LIKE ? OR chu_co_so LIKE ? OR ma_hkd LIKE ? OR ma_so_thue LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
        }

        $w = implode(' AND ', $where);
        $total = (int)$this->scalar("SELECT COUNT(*) FROM co_so_kinh_doanh WHERE $w", $params);

        // Ép kiểu (int) cho LIMIT/OFFSET vì PDO không hỗ trợ bind số nguyên trực tiếp ở một số cấu hình MySQL
        $rows = $this->all(
            "SELECT * FROM co_so_kinh_doanh WHERE $w ORDER BY ten_co_so ASC LIMIT " . (int)$limit . ' OFFSET ' . self::offset($page, $limit),
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Tìm một cơ sở kinh doanh theo ID trong phạm vi ấp.
     *
     * @param int $id ID cơ sở kinh doanh
     * @param int $ap Mã ấp để ngăn truy cập chéo sang cơ sở của ấp khác
     * @return array|null Thông tin bản ghi hoặc null nếu không tồn tại / khác ấp
     */
    public function find(int $id, int $ap): ?array
    {
        return $this->one('SELECT * FROM co_so_kinh_doanh WHERE id=? AND ap=?', [$id, $ap]);
    }

    // ---------------- Ghi dữ liệu (CRUD) ----------------

    /**
     * Thêm mới một cơ sở kinh doanh vào ấp.
     *
     * @param int   $ap     Mã ấp sở hữu bản ghi
     * @param int   $userId ID cán bộ tạo bản ghi (lưu vết kiểm toán user_tao)
     * @param array $d      Dữ liệu đã chuẩn hóa chứa đủ các khóa trong FIELDS
     * @return int ID bản ghi vừa được chèn
     */
    public function create(int $ap, int $userId, array $d): int
    {
        // Sinh động danh sách cột và placeholder '?' (+2 cho hai cột hệ thống ap, user_tao)
        $cols = implode(', ', self::FIELDS);
        $marks = implode(',', array_fill(0, count(self::FIELDS) + 2, '?'));
        $this->run(
            "INSERT INTO co_so_kinh_doanh ($cols, ap, user_tao) VALUES ($marks)",
            array_merge($this->values($d), [$ap, $userId])
        );
        return $this->insertId();
    }

    /**
     * Cập nhật thông tin cơ sở kinh doanh trong phạm vi ấp.
     *
     * @param int   $id     ID cơ sở cần sửa
     * @param int   $ap     Mã ấp (ràng buộc WHERE id=? AND ap=? chống sửa nhầm ấp khác)
     * @param int   $userId ID cán bộ thực hiện sửa (lưu vào user_sua)
     * @param array $d      Dữ liệu đã chuẩn hóa chứa đủ các khóa trong FIELDS
     * @return void
     */
    public function update(int $id, int $ap, int $userId, array $d): void
    {
        $set = implode('=?, ', self::FIELDS) . '=?';
        $this->run(
            "UPDATE co_so_kinh_doanh SET $set, user_sua=? WHERE id=? AND ap=?",
            array_merge($this->values($d), [$userId, $id, $ap])
        );
    }

    /**
     * Xóa vĩnh viễn cơ sở kinh doanh theo ID và ấp.
     *
     * @param int $id ID cơ sở cần xóa
     * @param int $ap Mã ấp để đảm bảo chỉ xóa dữ liệu thuộc ấp hiện tại
     * @return void
     */
    public function delete(int $id, int $ap): void
    {
        $this->run('DELETE FROM co_so_kinh_doanh WHERE id=? AND ap=?', [$id, $ap]);
    }

    // ---------------- Thống kê & helper nội bộ ----------------

    /**
     * Thống kê tổng quan cơ sở kinh doanh của một ấp trong 1 truy vấn duy nhất.
     * Dùng COALESCE(..., 0) để tránh MySQL trả về NULL khi ấp chưa có bản ghi nào.
     *
     * @param int $ap Mã ấp cần thống kê
     * @return array Mảng gồm các khóa: tong, co_dk, khong_dk, hoat_dong, cham_dut
     */
    public function stats(int $ap): array
    {
        return $this->one(
            "SELECT COUNT(*) AS tong,
                    COALESCE(SUM(loai_hinh IN ('ho_kinh_doanh','doanh_nghiep')),0) AS co_dk,
                    COALESCE(SUM(loai_hinh='khong_dang_ky'),0) AS khong_dk,
                    COALESCE(SUM(trang_thai='dang_hoat_dong'),0) AS hoat_dong,
                    COALESCE(SUM(trang_thai='cham_dut'),0) AS cham_dut
             FROM co_so_kinh_doanh WHERE ap=?",
            [$ap]
        );
    }

    /**
     * Trích xuất mảng giá trị từ $d theo đúng thứ tự hằng số FIELDS để bind vào SQL.
     *
     * @param array $d Mảng dữ liệu đầu vào
     * @return array Danh sách giá trị theo thứ tự của self::FIELDS
     */
    private function values(array $d): array
    {
        return array_map(static fn($f) => $d[$f], self::FIELDS);
    }
}
