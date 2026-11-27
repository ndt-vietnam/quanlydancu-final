<?php
// ============================================================
// classes/Repositories/HoRepository.php - Truy vấn bảng ho_gia_dinh
// Vai trò : Quản lý toàn bộ thao tác đọc/ghi, tìm kiếm nhanh, liệt kê
//           kèm thống kê nhân khẩu và xóa mềm hộ gia đình theo từng ấp.
// Phụ thuộc: PDO, NhanKhauRepository (tái sử dụng hàm buildFilter lọc
//            hộ theo tiêu chí của thành viên bên trong hộ).
// Luồng chính: Tìm kiếm/Liệt kê hộ có lọc đa tầng -> Kiểm tra/gợi ý
//              mã hộ (STT hộ) -> Thêm/Sửa hộ -> Gán chủ hộ -> Xóa mềm.
// ============================================================

/**
 * Repository thao tác trên bảng `ho_gia_dinh`.
 *
 * Mọi truy vấn đọc đều mặc định lọc `trang_thai = 1` (chỉ lấy hộ đang tồn tại,
 * bỏ qua hộ đã xóa mềm) và `ap = ?` để đảm bảo phân quyền dữ liệu theo từng ấp.
 */
class HoRepository
{
    /**
     * Danh mục loại nhà ở của hộ gia đình (khóa lưu DB => nhãn hiển thị):
     * - nha_thue     : Nhà thuê nguyên căn / dài hạn
     * - nha_tro      : Phòng trọ, nhà trọ hoặc khách sạn
     * - nha_hop_phap : Nhà sở hữu hợp pháp của hộ
     * - khac         : Loại hình chỗ ở khác (mô tả thêm ở cột `loai_nha_o_khac`)
     */
    public const LOAI_NHA = [
        'nha_thue' => 'Nhà thuê', 'nha_tro' => 'Nhà trọ/Khách sạn', 'nha_hop_phap' => 'Nhà hợp pháp', 'khac' => 'Khác',
    ];

    /** @var PDO Kết nối CSDL. */
    private PDO $pdo;

    /**
     * Khởi tạo Repository với kết nối PDO.
     *
     * @param PDO $pdo Đối tượng kết nối CSDL.
     */
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // ---------------- Tìm kiếm & danh sách hộ ----------------

    /**
     * Tìm một hộ gia đình đang hoạt động theo ID trong phạm vi ấp.
     *
     * @param int $id ID hộ gia đình.
     * @param int $ap Số hiệu ấp của cán bộ đang quản lý.
     * @return array|null Dữ liệu hộ hoặc null nếu không tồn tại / đã xóa mềm / khác ấp.
     */
    public function find(int $id, int $ap): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM ho_gia_dinh WHERE id=? AND ap=? AND trang_thai=1');
        $s->execute([$id, $ap]);
        return $s->fetch() ?: null;
    }

    /**
     * Tìm kiếm nhanh (live search) hộ theo tên chủ hộ, địa chỉ hoặc STT hộ (ma_ho).
     *
     * Dùng `COALESCE(c.ho_ten, h.chu_ho)` để ưu tiên tên chủ hộ mới nhất từ bảng
     * `nhan_khau`, fallback sang cột `h.chu_ho` khi chưa gán `chu_ho_id`.
     * Sắp xếp `h.ma_ho+0, h.ma_ho` giúp sắp tự nhiên theo số (1, 2, 10 thay vì 1, 10, 2).
     *
     * @param int    $ap    Số hiệu ấp.
     * @param string $q     Từ khóa tìm kiếm.
     * @param int    $limit Số kết quả tối đa (mặc định 15).
     * @return array Danh sách hộ phù hợp kèm số lượng nhân khẩu hiện có (`so_nk`).
     */
    public function search(int $ap, string $q, int $limit = 15): array
    {
        $like = '%' . $q . '%';
        $s = $this->pdo->prepare(
            "SELECT h.id, h.chu_ho_id, h.ma_ho, h.dia_chi, h.xa, h.tinh, COALESCE(c.ho_ten, h.chu_ho) AS ten_chu_ho,
                    (SELECT COUNT(*) FROM nhan_khau n WHERE n.ho_gia_dinh_id=h.id AND n.trang_thai=1) AS so_nk
             FROM ho_gia_dinh h LEFT JOIN nhan_khau c ON c.id=h.chu_ho_id
             WHERE h.ap=? AND h.trang_thai=1
               AND (COALESCE(c.ho_ten, h.chu_ho) LIKE ? OR h.dia_chi LIKE ? OR h.ma_ho LIKE ?)
             ORDER BY h.ma_ho+0, h.ma_ho LIMIT " . (int)$limit
        );
        $s->execute([$ap, $like, $like, $like]);
        return $s->fetchAll();
    }

    /**
     * Lấy danh sách hộ gia đình kèm thống kê nhân khẩu trong hộ, hỗ trợ lọc kép và phân trang.
     *
     * Hỗ trợ đồng thời hai lớp lọc:
     * - `$hoFilter`: lọc trực tiếp theo thuộc tính hộ và chủ hộ (mã hộ, địa chỉ, chủ hộ,
     *   loại cư trú chủ hộ, ngày lập hộ, từ khóa chung `q`).
     * - `$nkFilter`: lọc các hộ CÓ ÍT NHẤT MỘT nhân khẩu thỏa điều kiện (dùng EXISTS để
     *   tránh nhân bản dòng hộ).
     *
     * @param int   $ap       Số hiệu ấp.
     * @param array $hoFilter Bộ lọc cấp hộ gia đình.
     * @param array $nkFilter Bộ lọc cấp nhân khẩu (truyền sang NhanKhauRepository::buildFilter).
     * @param int   $page     Trang hiện tại (từ 1).
     * @param int   $limit    Số hộ mỗi trang.
     * @return array Mảng gồm ['total' => int, 'rows' => array] (mỗi dòng có tong, nu, tren14, duoi2).
     */
    public function listing(int $ap, array $hoFilter, array $nkFilter, int $page, int $limit): array
    {
        // Bước 1: Xây dựng điều kiện WHERE cơ bản (phân quyền ấp + chưa xóa mềm)
        $where = ['h.ap=?', 'h.trang_thai=1'];
        $params = [$ap];

        // Lọc LIKE theo mã hộ và địa chỉ
        $hoLike = ['ma_ho' => 'h.ma_ho', 'dia_chi' => 'h.dia_chi'];
        foreach ($hoLike as $key => $col) {
            $v = trim((string)($hoFilter[$key] ?? ''));
            if ($v !== '') {
                $where[] = "$col LIKE ?";
                $params[] = "%$v%";
            }
        }
        // Ô tìm kiếm nhanh trên cả 3 trường: tên chủ hộ, địa chỉ, mã hộ
        $v = trim((string)($hoFilter['q'] ?? ''));
        if ($v !== '') {
            $where[] = '(COALESCE(c.ho_ten, h.chu_ho) LIKE ? OR h.dia_chi LIKE ? OR h.ma_ho LIKE ?)';
            array_push($params, "%$v%", "%$v%", "%$v%");
        }
        $v = trim((string)($hoFilter['chu_ho'] ?? ''));
        if ($v !== '') {
            $where[] = 'COALESCE(c.ho_ten, h.chu_ho) LIKE ?';
            $params[] = "%$v%";
        }
        $v = trim((string)($hoFilter['loai_cu_tru'] ?? ''));
        if ($v !== '') {
            $where[] = 'c.loai_cu_tru = ?';
            $params[] = $v;
        }
        $v = trim((string)($hoFilter['ngay_lap_ho'] ?? ''));
        if ($v !== '') {
            $where[] = 'h.ngay_lap_ho = ?';
            $params[] = $v;
        }

        // Bước 2: Ghép bộ lọc nhân khẩu bằng EXISTS để tìm các hộ có thành viên phù hợp
        [$cond, $np] = NhanKhauRepository::buildFilter($nkFilter, 'n');
        if ($cond !== '') {
            $where[] = "EXISTS (SELECT 1 FROM nhan_khau n WHERE n.ho_gia_dinh_id=h.id AND n.trang_thai=1 AND $cond)";
            $params = array_merge($params, $np);
        }
        $whereSql = implode(' AND ', $where);

        // Bước 3: Tách subquery thống kê nhân khẩu theo hộ (tổng, nữ, >=14 tuổi, <2 tuổi)
        // dùng chung mệnh đề $from cho cả truy vấn COUNT(*) và truy vấn lấy dữ liệu trang
        $from = "FROM ho_gia_dinh h
                 LEFT JOIN nhan_khau c ON c.id=h.chu_ho_id
                 LEFT JOIN (
                    SELECT ho_gia_dinh_id,
                           COUNT(*) AS tong,
                           SUM(gioi_tinh='Nu') AS nu,
                           SUM(ngay_sinh IS NOT NULL AND TIMESTAMPDIFF(YEAR, ngay_sinh, CURDATE()) >= 14) AS tren14,
                           SUM(ngay_sinh IS NOT NULL AND TIMESTAMPDIFF(YEAR, ngay_sinh, CURDATE()) < 2) AS duoi2
                    FROM nhan_khau WHERE trang_thai=1 GROUP BY ho_gia_dinh_id
                 ) s ON s.ho_gia_dinh_id=h.id
                 WHERE $whereSql";

        $cnt = $this->pdo->prepare("SELECT COUNT(*) $from");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        // Bước 4: Lấy danh sách hộ của trang hiện tại, sắp xếp tự nhiên theo mã hộ dạng số
        $offset = max(0, ($page - 1) * $limit);
        $s = $this->pdo->prepare(
            "SELECT h.id, h.chu_ho_id, h.ma_ho, h.dia_chi, h.xa, h.tinh, h.ngay_lap_ho, h.loai_nha_o, h.loai_nha_o_khac,
                    COALESCE(c.ho_ten, h.chu_ho) AS ten_chu_ho, COALESCE(c.loai_cu_tru, h.loai_cu_tru) AS cu_tru_chu_ho,
                    COALESCE(s.tong,0) AS tong, COALESCE(s.nu,0) AS nu,
                    COALESCE(s.tren14,0) AS tren14, COALESCE(s.duoi2,0) AS duoi2
             $from ORDER BY h.ma_ho+0, h.ma_ho, h.id LIMIT " . (int)$limit . " OFFSET " . (int)$offset
        );
        $s->execute($params);
        return ['total' => $total, 'rows' => $s->fetchAll()];
    }

    // ---------------- Kiểm tra & sinh mã hộ (STT hộ) ----------------

    /**
     * Gợi ý STT hộ (`ma_ho`) tiếp theo cho ấp (số nguyên lớn nhất hiện có + 1).
     *
     * Chỉ xét các `ma_ho` thuần số (`REGEXP '^[0-9]+$'`) và ép kiểu UNSIGNED để
     * không bị ảnh hưởng bởi các mã hộ có chữ cái kèm theo.
     *
     * @param int $ap Số hiệu ấp.
     * @return string Mã hộ gợi ý kế tiếp (ví dụ: '1', '25').
     */
    public function nextMaHo(int $ap): string
    {
        $s = $this->pdo->prepare("SELECT MAX(CAST(ma_ho AS UNSIGNED)) FROM ho_gia_dinh WHERE ap=? AND trang_thai=1 AND ma_ho REGEXP '^[0-9]+$'");
        $s->execute([$ap]);
        return (string)(((int)$s->fetchColumn()) + 1);
    }

    /**
     * Kiểm tra mã hộ đã tồn tại trong ấp chưa (chỉ tính các hộ đang hoạt động).
     *
     * @param int      $ap        Số hiệu ấp.
     * @param string   $maHo      Mã hộ cần kiểm tra trùng.
     * @param int|null $excludeId ID hộ cần loại trừ (dùng khi cập nhật chính hộ đó).
     * @return bool True nếu mã hộ đã bị trùng.
     */
    public function maHoExists(int $ap, string $maHo, ?int $excludeId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM ho_gia_dinh WHERE ap=? AND ma_ho=? AND trang_thai=1';
        $p = [$ap, $maHo];
        if ($excludeId) {
            $sql .= ' AND id<>?';
            $p[] = $excludeId;
        }
        $s = $this->pdo->prepare($sql);
        $s->execute($p);
        return (int)$s->fetchColumn() > 0;
    }

    // ---------------- Thêm, sửa, gán chủ hộ & xóa mềm ----------------

    /**
     * Thêm mới một hộ gia đình ở trạng thái hoạt động (`trang_thai = 1`).
     *
     * @param int   $ap     Số hiệu ấp quản lý.
     * @param int   $userId ID cán bộ tạo hộ.
     * @param array $d      Dữ liệu hộ: ma_ho, chu_ho_ten, dia_chi, xa, tinh,
     *                      ngay_lap_ho, loai_nha_o, loai_nha_o_khac.
     * @return int ID của hộ vừa được tạo.
     */
    public function insert(int $ap, int $userId, array $d): int
    {
        $s = $this->pdo->prepare(
            "INSERT INTO ho_gia_dinh (ma_ho, chu_ho, dia_chi, xa, tinh, ap, ngay_lap_ho, loai_nha_o, loai_nha_o_khac, user_tao, trang_thai)
             VALUES (?,?,?,?,?,?,?,?,?,?,1)"
        );
        $s->execute([
            $d['ma_ho'], $d['chu_ho_ten'] ?? '', $d['dia_chi'], $d['xa'], $d['tinh'], $ap,
            $d['ngay_lap_ho'], $d['loai_nha_o'], $d['loai_nha_o_khac'], $userId,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Cập nhật thông tin hành chính của một hộ gia đình.
     *
     * @param int   $id ID hộ cần sửa.
     * @param array $d  Dữ liệu cập nhật: ma_ho, dia_chi, xa, tinh, ngay_lap_ho,
     *                  loai_nha_o, loai_nha_o_khac.
     * @return void
     */
    public function update(int $id, array $d): void
    {
        $this->pdo->prepare(
            'UPDATE ho_gia_dinh SET ma_ho=?, dia_chi=?, xa=?, tinh=?, ngay_lap_ho=?, loai_nha_o=?, loai_nha_o_khac=? WHERE id=?'
        )->execute([
            $d['ma_ho'], $d['dia_chi'], $d['xa'], $d['tinh'], $d['ngay_lap_ho'], $d['loai_nha_o'], $d['loai_nha_o_khac'], $id,
        ]);
    }

    /**
     * Gán nhân khẩu làm chủ hộ và đồng bộ tên chủ hộ, loại cư trú lên bảng `ho_gia_dinh`.
     *
     * Chỉ cập nhật `loai_cu_tru` của hộ khi chủ hộ thuộc nhóm 'thuong_tru' hoặc 'tam_tru'
     * (tránh ghi đè bằng 'khai_bao' hoặc giá trị rỗng); nếu không đạt sẽ giữ nguyên giá trị cũ
     * nhờ `COALESCE(?, loai_cu_tru)`.
     *
     * @param int         $hoId      ID hộ gia đình.
     * @param int         $nkId      ID nhân khẩu được chọn làm chủ hộ.
     * @param string      $ten       Họ tên chủ hộ để đồng bộ vào cột `chu_ho`.
     * @param string|null $loaiCuTru Loại cư trú của chủ hộ (tùy chọn).
     * @return void
     */
    public function setChuHo(int $hoId, int $nkId, string $ten, ?string $loaiCuTru = null): void
    {
        $this->pdo->prepare('UPDATE ho_gia_dinh SET chu_ho_id=?, chu_ho=?, loai_cu_tru=COALESCE(?, loai_cu_tru) WHERE id=?')
            ->execute([$nkId, $ten, in_array($loaiCuTru, ['thuong_tru', 'tam_tru'], true) ? $loaiCuTru : null, $hoId]);
    }

    /**
     * Đếm số nhân khẩu đang hoạt động (`trang_thai = 1`) thuộc một hộ gia đình.
     *
     * @param int $hoId ID hộ gia đình.
     * @return int Số thành viên hiện đang quản lý trong hộ.
     */
    public function countActiveMembers(int $hoId): int
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM nhan_khau WHERE ho_gia_dinh_id=? AND trang_thai=1');
        $s->execute([$hoId]);
        return (int)$s->fetchColumn();
    }

    /**
     * Xóa mềm hộ gia đình (`trang_thai = 0`) và lưu đầy đủ dấu vết lý do xóa/chuyển đi.
     *
     * Không xóa cứng khỏi CSDL để bảo toàn liên kết khóa ngoại với bảng biến động
     * và phục vụ tra cứu lịch sử dân cư về sau.
     *
     * @param int   $id     ID hộ gia đình cần xóa mềm.
     * @param int   $userId ID cán bộ thực hiện xóa.
     * @param array $r      Thông tin xóa: ngay_xoa, ly_do, loai, dia_chi_chuyen_di (JSON).
     * @return void
     */
    public function softDelete(int $id, int $userId, array $r): void
    {
        $this->pdo->prepare(
            'UPDATE ho_gia_dinh SET trang_thai=0, ngay_xoa=?, ly_do_xoa=?, loai_xoa=?, dia_chi_chuyen_di=?, user_xoa=? WHERE id=?'
        )->execute([$r['ngay_xoa'], $r['ly_do'], $r['loai'], $r['dia_chi_chuyen_di'], $userId, $id]);
    }
}
