<?php
// ============================================================
// classes/Repositories/NhanKhauRepository.php - Truy vấn bảng nhan_khau
// Vai trò  : Tầng Repository quản lý CRUD, xây dựng bộ lọc nhân khẩu, định dạng dữ liệu
//            hiển thị (địa chỉ JSON) và xóa mềm (soft delete) cho bảng `nhan_khau`.
//            Được gọi bởi NhanKhauService, HoRepository, NhanKhauController và api/export.php.
// Phụ thuộc: PDO (kết nối CSDL), AddressHelper (giải mã/định dạng JSON địa chỉ hành chính).
// ============================================================

/**
 * Repository thao tác với bảng `nhan_khau`.
 * Nghiệp vụ áp dụng xóa mềm: `trang_thai = 1` là nhân khẩu còn hoạt động,
 * `trang_thai = 0` là nhân khẩu đã xóa/chuyển đi/từ trần (vẫn giữ lịch sử để tra cứu biến động).
 */
class NhanKhauRepository
{
    private PDO $pdo;

    /**
     * Khởi tạo Repository với kết nối PDO.
     *
     * @param PDO $pdo Kết nối CSDL hiện hành
     */
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // ---------------- Bộ lọc dùng chung ----------------

    /**
     * Xây dựng mệnh đề WHERE và mảng tham số cho bộ lọc nhân khẩu.
     * Hàm static được tái sử dụng ở nhiều nơi: lọc hộ có nhân khẩu khớp (HoRepository),
     * đánh dấu nhân khẩu khớp trong hộ (byHo), kiểm tra có bộ lọc không (Controller/Export).
     *
     * @param array  $f Mảng tiêu chí lọc từ request (ho_ten, so_cccd, quan_he, so_dien_thoai,
     *                  tu_dau_den, ngay_sinh[_tu|_den], ngay_chuyen_den[_tu|_den], loai_cu_tru)
     * @param string $a Alias của bảng `nhan_khau` trong câu SQL (mặc định 'n')
     * @return array{0: string, 1: array} Cặp [chuỗi điều kiện SQL (rỗng nếu không lọc), mảng params bind]
     */
    public static function buildFilter(array $f, string $a = 'n'): array
    {
        $w = [];
        $p = [];

        // Bản đồ khóa lọc đầu vào => tên cột DB cho các trường tìm kiếm gần đúng (LIKE %...%)
        $like = [
            'ho_ten' => 'ho_ten', 'so_cccd' => 'so_cccd', 'quan_he' => 'quan_he_chu_ho',
            'so_dien_thoai' => 'so_dien_thoai', 'tu_dau_den' => 'tu_dau_den',
        ];
        foreach ($like as $key => $col) {
            $v = trim((string)($f[$key] ?? ''));
            if ($v !== '') {
                $w[] = "$a.$col LIKE ?";
                $p[] = '%' . $v . '%';
            }
        }

        // Lọc theo ngày hoặc khoảng ngày (từ - đến) cho ngày sinh và ngày chuyển đến
        foreach (['ngay_sinh', 'ngay_chuyen_den'] as $col) {
            // Hỗ trợ cả tên khóa `<col>_tu` (khoảng ngày) lẫn `<col>` (tương thích lọc 1 ngày cũ)
            $tu  = trim((string)($f[$col . '_tu'] ?? ($f[$col] ?? '')));
            $den = trim((string)($f[$col . '_den'] ?? ''));
            if ($tu !== '' && $den !== '') {
                // Nếu người dùng nhập ngày bắt đầu lớn hơn ngày kết thúc thì tự hoán đổi để BETWEEN hợp lệ
                if ($tu > $den) {
                    [$tu, $den] = [$den, $tu];
                }
                $w[] = "$a.$col BETWEEN ? AND ?";
                $p[] = $tu;
                $p[] = $den;
            } elseif ($tu !== '') {
                // Chỉ nhập mốc "từ" (hoặc 1 ngày duy nhất) -> so sánh bằng chính xác
                $w[] = "$a.$col = ?";
                $p[] = $tu;
            } elseif ($den !== '') {
                // Chỉ nhập mốc "đến" -> lấy mọi ngày nhỏ hơn hoặc bằng mốc đó
                $w[] = "$a.$col <= ?";
                $p[] = $den;
            }
        }

        // Lọc chính xác theo loại cư trú (vd: thuong_tru, tam_tru)
        $v = trim((string)($f['loai_cu_tru'] ?? ''));
        if ($v !== '') {
            $w[] = "$a.loai_cu_tru = ?";
            $p[] = $v;
        }
        return [$w ? implode(' AND ', $w) : '', $p];
    }

    // ---------------- Truy vấn đọc & định dạng hiển thị ----------------

    /**
     * Tìm một nhân khẩu đang hoạt động theo ID và ấp.
     *
     * @param int $id ID nhân khẩu
     * @param int $ap Mã ấp (ràng buộc phân quyền theo ấp)
     * @return array|null Bản ghi nhân khẩu hoặc null nếu không tồn tại / đã xóa mềm / khác ấp
     */
    public function find(int $id, int $ap): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM nhan_khau WHERE id=? AND ap=? AND trang_thai=1');
        $s->execute([$id, $ap]);
        return $s->fetch() ?: null;
    }

    /**
     * Lấy danh sách nhân khẩu còn hoạt động của một hộ gia đình.
     * Nếu có `$filter`, mỗi bản ghi được gắn thêm cờ `khop` (true/false) để giao diện tô sáng
     * những thành viên khớp điều kiện tìm kiếm mà vẫn hiển thị đủ các thành viên trong hộ.
     *
     * @param int        $hoId   ID hộ gia đình
     * @param array|null $filter Bộ lọc nhân khẩu tùy chọn (cùng cấu trúc với buildFilter)
     * @return array Danh sách nhân khẩu đã qua present(), sắp xếp chủ hộ lên đầu rồi đến tuổi lớn -> nhỏ
     */
    public function byHo(int $hoId, ?array $filter = null): array
    {
        $khop = '0';
        $params = [];
        if ($filter) {
            [$cond, $fp] = self::buildFilter($filter, 'n');
            if ($cond !== '') {
                // Biểu thức điều kiện đặt trong SELECT trả về 1 (khớp) hoặc 0 (không khớp)
                $khop = "($cond)";
                $params = $fp;
            }
        }

        // Sắp xếp ưu tiên: chủ hộ (so khớp với ho_gia_dinh.chu_ho_id) lên đầu,
        // tiếp theo theo ngày sinh tăng dần (người lớn tuổi trước), cuối cùng theo ID
        $s = $this->pdo->prepare(
            "SELECT n.*, $khop AS khop, TIMESTAMPDIFF(YEAR, n.ngay_sinh, CURDATE()) AS tuoi
             FROM nhan_khau n WHERE n.ho_gia_dinh_id=? AND n.trang_thai=1
             ORDER BY (n.id = (SELECT chu_ho_id FROM ho_gia_dinh WHERE id=n.ho_gia_dinh_id)) DESC, n.ngay_sinh ASC, n.id ASC"
        );
        // Các tham số của biểu thức $khop xuất hiện trong SELECT (trước WHERE) nên phải ghép trước $hoId
        $s->execute(array_merge($params, [$hoId]));
        return array_map([$this, 'present'], $s->fetchAll());
    }

    /**
     * Bổ sung các trường hiển thị cho một bản ghi nhân khẩu:
     * giải mã JSON địa chỉ (`tu_dau_den`, `dia_chi_thuong_tru`) thành cả chuỗi đọc được lẫn object cho form sửa,
     * và chuẩn hóa cờ `khop` sang kiểu boolean.
     *
     * @param array $r Bản ghi nhân khẩu thô từ CSDL
     * @return array Bản ghi đã bổ sung các khóa *_text, *_obj và khop (bool)
     */
    public function present(array $r): array
    {
        $r['tu_dau_den_text']   = AddressHelper::format($r['tu_dau_den'] ?? null);
        $r['tu_dau_den_obj']    = AddressHelper::decode($r['tu_dau_den'] ?? null);
        $r['thuong_tru_text']   = AddressHelper::format($r['dia_chi_thuong_tru'] ?? null);
        $r['thuong_tru_obj']    = AddressHelper::decode($r['dia_chi_thuong_tru'] ?? null);
        $r['khop']              = !empty($r['khop']);
        return $r;
    }

    /**
     * Kiểm tra số CCCD đã tồn tại trong các nhân khẩu đang hoạt động (toàn hệ thống) hay chưa.
     * Chỉ xét `trang_thai=1` để cho phép người từng chuyển đi quay lại đăng ký mới.
     *
     * @param string   $cccd      Số CCCD cần kiểm tra
     * @param int|null $excludeId ID nhân khẩu cần loại trừ (dùng khi cập nhật chính nhân khẩu đó)
     * @return bool true nếu CCCD đã bị trùng
     */
    public function cccdExists(string $cccd, ?int $excludeId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM nhan_khau WHERE so_cccd=? AND trang_thai=1';
        $p = [$cccd];
        if ($excludeId) {
            $sql .= ' AND id<>?';
            $p[] = $excludeId;
        }
        $s = $this->pdo->prepare($sql);
        $s->execute($p);
        return (int)$s->fetchColumn() > 0;
    }

    // ---------------- Ghi dữ liệu & biến động nhân khẩu ----------------

    /**
     * Thêm mới một nhân khẩu vào hộ gia đình (mặc định `trang_thai = 1`).
     *
     * @param int   $hoId   ID hộ gia đình tiếp nhận
     * @param int   $ap     Mã ấp
     * @param int   $userId ID cán bộ tạo bản ghi (`user_tao`)
     * @param array $d      Dữ liệu nhân khẩu đã chuẩn hóa từ Service
     * @return int ID nhân khẩu vừa chèn
     */
    public function insert(int $hoId, int $ap, int $userId, array $d): int
    {
        $s = $this->pdo->prepare(
            'INSERT INTO nhan_khau (so_cccd, ho_ten, gioi_tinh, ngay_sinh, loai_cu_tru, dia_chi_thuong_tru,
                quan_he_chu_ho, so_dien_thoai, ho_gia_dinh_id, ap, user_tao, tu_dau_den, ngay_chuyen_den, trang_thai)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1)'
        );
        $s->execute([
            $d['so_cccd'], $d['ho_ten'], $d['gioi_tinh'], $d['ngay_sinh'], $d['loai_cu_tru'], $d['thuong_tru'],
            $d['quan_he'], $d['so_dien_thoai'], $hoId, $ap, $userId, $d['tu_dau_den'], $d['ngay_chuyen_den'],
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Cập nhật thông tin hành chính của nhân khẩu theo ID.
     *
     * @param int   $id     ID nhân khẩu cần sửa
     * @param int   $userId ID cán bộ thực hiện sửa (`user_sua`)
     * @param array $d      Dữ liệu nhân khẩu đã chuẩn hóa từ Service
     * @return void
     */
    public function update(int $id, int $userId, array $d): void
    {
        $s = $this->pdo->prepare(
            'UPDATE nhan_khau SET so_cccd=?, ho_ten=?, gioi_tinh=?, ngay_sinh=?, loai_cu_tru=?, dia_chi_thuong_tru=?,
                quan_he_chu_ho=?, so_dien_thoai=?, tu_dau_den=?, ngay_chuyen_den=?, user_sua=? WHERE id=?'
        );
        $s->execute([
            $d['so_cccd'], $d['ho_ten'], $d['gioi_tinh'], $d['ngay_sinh'], $d['loai_cu_tru'], $d['thuong_tru'],
            $d['quan_he'], $d['so_dien_thoai'], $d['tu_dau_den'], $d['ngay_chuyen_den'], $userId, $id,
        ]);
    }

    /**
     * Cập nhật riêng cột quan hệ với chủ hộ (vd: đổi thành 'Chủ hộ' khi chuyển quyền chủ hộ).
     *
     * @param int         $id     ID nhân khẩu
     * @param string|null $quanHe Quan hệ mới với chủ hộ
     * @return void
     */
    public function setQuanHe(int $id, ?string $quanHe): void
    {
        $this->pdo->prepare('UPDATE nhan_khau SET quan_he_chu_ho=? WHERE id=?')->execute([$quanHe, $id]);
    }

    /**
     * Chuyển nhân khẩu sang hộ gia đình khác (dùng cho nghiệp vụ tách hộ / nhập hộ)
     * đồng thời cập nhật lại quan hệ với chủ hộ mới.
     *
     * @param int         $id     ID nhân khẩu cần chuyển
     * @param int         $hoId   ID hộ gia đình đích
     * @param string|null $quanHe Quan hệ với chủ hộ mới
     * @return void
     */
    public function moveToHo(int $id, int $hoId, ?string $quanHe): void
    {
        $this->pdo->prepare('UPDATE nhan_khau SET ho_gia_dinh_id=?, quan_he_chu_ho=? WHERE id=?')
            ->execute([$hoId, $quanHe, $id]);
    }

    /**
     * Xóa mềm nhân khẩu (`trang_thai = 0`) và lưu thông tin biến động (ngày, lý do, loại xóa, nơi chuyển đi).
     *
     * @param int   $id     ID nhân khẩu cần xóa mềm
     * @param int   $userId ID cán bộ thực hiện xóa (`user_xoa`)
     * @param array $r      Thông tin xóa: ['ngay_xoa', 'ly_do', 'loai', 'dia_chi_chuyen_di']
     * @param bool  $theoHo true nếu xóa kèm khi xóa cả hộ gia đình (`xoa_theo_ho = 1`), false nếu xóa lẻ
     * @return void
     */
    public function softDelete(int $id, int $userId, array $r, bool $theoHo): void
    {
        $this->pdo->prepare(
            'UPDATE nhan_khau SET trang_thai=0, ngay_xoa=?, ly_do_xoa=?, loai_xoa=?, dia_chi_chuyen_di=?, xoa_theo_ho=?, user_xoa=? WHERE id=?'
        )->execute([$r['ngay_xoa'], $r['ly_do'], $r['loai'], $r['dia_chi_chuyen_di'], $theoHo ? 1 : 0, $userId, $id]);
    }

    /**
     * Sửa lại thông tin lý do/ngày/nơi chuyển đi của một nhân khẩu đã bị xóa mềm (`trang_thai = 0`).
     *
     * @param int   $id ID nhân khẩu đã xóa mềm
     * @param array $r  Thông tin xóa cập nhật: ['ngay_xoa', 'ly_do', 'loai', 'dia_chi_chuyen_di']
     * @return void
     */
    public function updateDeleteInfo(int $id, array $r): void
    {
        $this->pdo->prepare(
            'UPDATE nhan_khau SET ngay_xoa=?, ly_do_xoa=?, loai_xoa=?, dia_chi_chuyen_di=? WHERE id=? AND trang_thai=0'
        )->execute([$r['ngay_xoa'], $r['ly_do'], $r['loai'], $r['dia_chi_chuyen_di'], $id]);
    }
}
