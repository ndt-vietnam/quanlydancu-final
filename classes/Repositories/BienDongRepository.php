<?php
// ============================================================
// classes/Repositories/BienDongRepository.php - Quản lý biến động nhân khẩu
// Vai trò : Ghi nhận, cập nhật và thống kê lịch sử biến động nhân khẩu
//           (tăng/giảm) theo phạm vi từng ấp, phục vụ các trang báo cáo
//           biến động tăng, biến động giảm và dashboard cán bộ ấp.
// Phụ thuộc: PDO, AddressHelper (giải mã/định dạng JSON địa chỉ trước & sau).
// Luồng chính: Ghi biến động -> Lọc/tổng hợp biến động GIẢM (chuyển đi,
//              qua đời, xóa hộ/lẻ) -> Lọc/tổng hợp biến động TĂNG (sinh đẻ,
//              chuyển đến trong nước, từ nước ngoài về).
// ============================================================

/**
 * Repository thao tác trên bảng `bien_dong_nhan_khau`.
 *
 * Quản lý hai luồng nghiệp vụ tách biệt:
 * 1. Biến động GIẢM (`loai_bien_dong = 'giam'`): chuyển đi, qua đời, lý do khác;
 *    phân biệt xóa nguyên hộ (`xoa_ho = 1`) hay xóa từng nhân khẩu lẻ (`xoa_ho = 0`).
 * 2. Biến động TĂNG (`loai_bien_dong = 'tang'`): sinh đẻ, chuyển đến trong nước,
 *    từ nước ngoài về (phân loại dựa trên JSON `dia_chi_truoc`).
 */
class BienDongRepository
{
    /**
     * Nhóm lý do biến động giảm nhân khẩu:
     * - chuyen_di : Chuyển nơi cư trú sang địa bàn khác
     * - qua_doi   : Tử vong / qua đời
     * - khac      : Lý do giảm khác (tách nhập đặc biệt, điều chỉnh...)
     */
    public const LOAI_LY_DO = ['chuyen_di' => 'Chuyển đi', 'qua_doi' => 'Qua đời', 'khac' => 'Khác'];

    /**
     * Phân loại nguồn tăng nhân khẩu (dùng cho bộ lọc và biểu đồ tăng):
     * - sinh       : Trẻ mới sinh khai sinh tại ấp
     * - trong_nuoc : Chuyển đến từ địa phương khác trong nước
     * - nuoc_ngoai : Hồi hương / từ nước ngoài về cư trú
     */
    public const NGUON_TANG = [
        'sinh'       => 'Sinh đẻ',
        'trong_nuoc' => 'Chuyển đến trong nước',
        'nuoc_ngoai' => 'Từ nước ngoài về',
    ];

    /**
     * Các loại hình cư trú của nhân khẩu dùng để lọc biến động tăng:
     * - thuong_tru : Đăng ký thường trú
     * - tam_tru    : Đăng ký tạm trú
     * - khai_bao   : Khai báo lưu trú / cư trú
     */
    public const LOAI_CU_TRU = [
        'thuong_tru' => 'Thường trú',
        'tam_tru'    => 'Tạm trú',
        'khai_bao'   => 'Khai báo',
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

    // ---------------- Ghi nhận biến động chung ----------------

    /**
     * Ghi một bản ghi biến động nhân khẩu (tăng hoặc giảm) vào CSDL.
     *
     * @param string   $loai   Loại biến động: 'tang' hoặc 'giam'.
     * @param int      $nkId   ID nhân khẩu liên quan.
     * @param int|null $hoId   ID hộ gia đình liên quan (có thể null).
     * @param int      $ap     Số hiệu ấp quản lý (phục vụ phân quyền theo ấp).
     * @param int      $userId ID cán bộ tạo bản ghi.
     * @param array    $d      Dữ liệu chi tiết: ly_do, truoc (JSON địa chỉ trước),
     *                         sau (JSON địa chỉ sau), ngay (Y-m-d), xoa_ho (bool), loai_ly_do.
     * @return void
     */
    public function ghi(string $loai, int $nkId, ?int $hoId, int $ap, int $userId, array $d): void
    {
        $this->pdo->prepare(
            'INSERT INTO bien_dong_nhan_khau
                (nhan_khau_id, loai_bien_dong, ly_do, dia_chi_truoc, dia_chi_sau, ngay_bien_dong, ap, user_tao, ho_gia_dinh_id, xoa_ho, loai_ly_do)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $nkId, $loai, $d['ly_do'], $d['truoc'] ?? null, $d['sau'] ?? null, $d['ngay'], $ap, $userId,
            $hoId, !empty($d['xoa_ho']) ? 1 : 0, $d['loai_ly_do'] ?? null,
        ]);
    }

    // ---------------- Biến động GIẢM ----------------

    /**
     * Tạo mệnh đề WHERE và tham số lọc cho các truy vấn biến động GIẢM.
     *
     * Luôn cố định `loai_bien_dong='giam'` và `b.ap=?` để bảo đảm cán bộ chỉ xem
     * được dữ liệu thuộc ấp mình quản lý.
     *
     * @param int   $ap Số hiệu ấp.
     * @param array $f  Bộ lọc tùy chọn: nam, thang, loai_ly_do, pham_vi ('ho'|'le').
     * @return array Cặp [chuỗi WHERE, mảng tham số PDO].
     */
    private function giamWhere(int $ap, array $f): array
    {
        $w = ["b.loai_bien_dong='giam'", 'b.ap=?'];
        $p = [$ap];
        if (!empty($f['nam'])) {
            $w[] = 'YEAR(b.ngay_bien_dong)=?';
            $p[] = (int)$f['nam'];
        }
        if (!empty($f['thang'])) {
            $w[] = 'MONTH(b.ngay_bien_dong)=?';
            $p[] = (int)$f['thang'];
        }
        if (!empty($f['loai_ly_do']) && isset(self::LOAI_LY_DO[$f['loai_ly_do']])) {
            $w[] = 'b.loai_ly_do=?';
            $p[] = $f['loai_ly_do'];
        }
        // Lọc theo phạm vi xóa: xóa cả hộ (xoa_ho=1) hay xóa nhân khẩu lẻ (xoa_ho=0)
        if (($f['pham_vi'] ?? '') === 'ho') {
            $w[] = 'b.xoa_ho=1';
        } elseif (($f['pham_vi'] ?? '') === 'le') {
            $w[] = 'b.xoa_ho=0';
        }
        return [implode(' AND ', $w), $p];
    }

    /**
     * Tổng hợp số liệu biến động giảm cho dashboard và các thẻ thống kê.
     *
     * Lưu ý tương thích dữ liệu cũ: các bản ghi tạo trước khi có cột `loai_ly_do`
     * sẽ có `loai_ly_do IS NULL`, khi đó truy vấn tự suy luận nhóm lý do dựa trên
     * từ khóa trong cột văn bản `ly_do` ('Chuyển đi', 'Qua đời', 'Tử vong').
     *
     * @param int   $ap Số hiệu ấp.
     * @param array $f  Bộ lọc (nam, thang, loai_ly_do, pham_vi).
     * @return array Thống kê: tong, chuyen_di, qua_doi, khac, theo_ho, le, so_ho_xoa.
     */
    public function tongHop(int $ap, array $f): array
    {
        [$w, $p] = $this->giamWhere($ap, $f);
        $s = $this->pdo->prepare(
            "SELECT COUNT(*) AS tong,
                    COALESCE(SUM(b.loai_ly_do='chuyen_di' OR (b.loai_ly_do IS NULL AND b.ly_do LIKE '%Chuyển đi%')),0) AS chuyen_di,
                    COALESCE(SUM(b.loai_ly_do='qua_doi' OR (b.loai_ly_do IS NULL AND (b.ly_do LIKE '%Qua đời%' OR b.ly_do LIKE '%Tử vong%'))),0) AS qua_doi,
                    COALESCE(SUM(b.loai_ly_do='khac' OR (b.loai_ly_do IS NULL AND b.ly_do NOT LIKE '%Chuyển đi%' AND b.ly_do NOT LIKE '%Qua đời%' AND b.ly_do NOT LIKE '%Tử vong%')),0) AS khac,
                    COALESCE(SUM(b.xoa_ho=1),0) AS theo_ho,
                    COALESCE(SUM(b.xoa_ho=0),0) AS le,
                    COUNT(DISTINCT CASE WHEN b.xoa_ho=1 THEN b.ho_gia_dinh_id END) AS so_ho_xoa
             FROM bien_dong_nhan_khau b WHERE $w"
        );
        $s->execute($p);
        return $s->fetch();
    }

    /**
     * Đếm số nhân khẩu giảm theo từng tháng (1..12) của một năm.
     *
     * @param int $ap  Số hiệu ấp.
     * @param int $nam Năm cần thống kê.
     * @return int[] Mảng 12 phần tử [1 => count, ..., 12 => count].
     */
    public function theoThang(int $ap, int $nam): array
    {
        $s = $this->pdo->prepare(
            "SELECT MONTH(ngay_bien_dong) AS m, COUNT(*) AS c FROM bien_dong_nhan_khau
             WHERE loai_bien_dong='giam' AND ap=? AND YEAR(ngay_bien_dong)=? GROUP BY m"
        );
        $s->execute([$ap, $nam]);
        $out = array_fill(1, 12, 0);
        foreach ($s->fetchAll() as $r) {
            $out[(int)$r['m']] = (int)$r['c'];
        }
        return $out;
    }

    /**
     * Lấy danh sách chi tiết biến động giảm có phân trang, kèm thông tin nhân khẩu & hộ.
     *
     * Sau khi truy vấn, mỗi dòng được bổ sung `dia_chi_sau_text` (chuỗi dễ đọc)
     * và `dia_chi_sau_obj` (mảng giải mã từ JSON) để giao diện hiển thị và điền modal sửa.
     *
     * @param int   $ap    Số hiệu ấp.
     * @param array $f     Bộ lọc tìm kiếm.
     * @param int   $page  Trang hiện tại (từ 1).
     * @param int   $limit Số bản ghi mỗi trang.
     * @return array Mảng gồm ['total' => int, 'rows' => array].
     */
    public function danhSachGiam(int $ap, array $f, int $page, int $limit): array
    {
        [$w, $p] = $this->giamWhere($ap, $f);
        $c = $this->pdo->prepare("SELECT COUNT(*) FROM bien_dong_nhan_khau b WHERE $w");
        $c->execute($p);
        $total = (int)$c->fetchColumn();

        // LEFT JOIN để vẫn hiển thị bản ghi biến động kể cả khi nhân khẩu/hộ không còn liên kết
        $s = $this->pdo->prepare(
            "SELECT b.*, n.ho_ten, n.gioi_tinh, n.ngay_sinh, n.so_cccd, n.quan_he_chu_ho,
                    h.ma_ho, h.dia_chi AS dia_chi_ho, h.chu_ho AS chu_ho_ten
             FROM bien_dong_nhan_khau b
             LEFT JOIN nhan_khau n ON n.id=b.nhan_khau_id
             LEFT JOIN ho_gia_dinh h ON h.id=b.ho_gia_dinh_id
             WHERE $w ORDER BY b.ngay_bien_dong DESC, b.id DESC
             LIMIT " . (int)$limit . ' OFFSET ' . (int)max(0, ($page - 1) * $limit)
        );
        $s->execute($p);
        $rows = $s->fetchAll();
        foreach ($rows as &$r) {
            $r['dia_chi_sau_text'] = AddressHelper::format($r['dia_chi_sau']);
            $r['dia_chi_sau_obj']  = AddressHelper::decode($r['dia_chi_sau']);
        }
        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * Tìm một bản ghi biến động giảm theo ID trong phạm vi ấp.
     *
     * Ràng buộc `b.ap=?` ngăn cán bộ ấp khác truy cập hoặc sửa nhầm bản ghi ngoài địa bàn.
     *
     * @param int $id ID bản ghi biến động.
     * @param int $ap Số hiệu ấp của cán bộ đang thao tác.
     * @return array|null Thông tin bản ghi kèm `ho_ten`, hoặc null nếu không tìm thấy.
     */
    public function findGiam(int $id, int $ap): ?array
    {
        $s = $this->pdo->prepare("SELECT b.*, n.ho_ten FROM bien_dong_nhan_khau b LEFT JOIN nhan_khau n ON n.id=b.nhan_khau_id WHERE b.id=? AND b.ap=? AND b.loai_bien_dong='giam'");
        $s->execute([$id, $ap]);
        return $s->fetch() ?: null;
    }

    /**
     * Cập nhật thông tin lý do, địa chỉ chuyển đi và ngày xóa của bản ghi biến động giảm.
     *
     * @param int   $id ID bản ghi biến động cần cập nhật.
     * @param array $r  Dữ liệu đã chuẩn hóa: ly_do, loai, dia_chi_chuyen_di (JSON), ngay_xoa.
     * @return void
     */
    public function updateGiam(int $id, array $r): void
    {
        $this->pdo->prepare(
            'UPDATE bien_dong_nhan_khau SET ly_do=?, loai_ly_do=?, dia_chi_sau=?, ngay_bien_dong=? WHERE id=?'
        )->execute([$r['ly_do'], $r['loai'], $r['dia_chi_chuyen_di'], $r['ngay_xoa'], $id]);
    }

    /**
     * Lấy danh sách các năm có phát sinh biến động nhân khẩu trong ấp (giảm dần).
     *
     * Luôn chèn năm hiện tại nếu chưa có trong kết quả để dropdown lọc luôn hợp lệ.
     *
     * @param int $ap Số hiệu ấp.
     * @return int[] Danh sách năm.
     */
    public function cacNam(int $ap): array
    {
        $s = $this->pdo->prepare("SELECT DISTINCT YEAR(ngay_bien_dong) y FROM bien_dong_nhan_khau WHERE ap=? ORDER BY y DESC");
        $s->execute([$ap]);
        $ys = array_map('intval', array_column($s->fetchAll(), 'y'));
        $now = (int)date('Y');
        if (!in_array($now, $ys, true)) {
            array_unshift($ys, $now);
        }
        return $ys;
    }

    // ---------------- Biến động TĂNG ----------------

    /**
     * Trả về biểu thức SQL nhận diện biến động tăng do sinh đẻ.
     *
     * Kiểm tra khóa JSON `"loai":"sinh"` trong cột `dia_chi_truoc`, đồng thời hỗ trợ
     * dữ liệu cũ chưa lưu JSON (khi `dia_chi_truoc IS NULL` thì tìm chữ 'Sinh' trong `ly_do`).
     *
     * @return string Biểu thức điều kiện SQL.
     */
    private static function sqlIsSinh(): string
    {
        return "(b.dia_chi_truoc LIKE '%\"loai\":\"sinh\"%' OR (b.dia_chi_truoc IS NULL AND b.ly_do LIKE '%Sinh%'))";
    }

    /**
     * Trả về biểu thức SQL nhận diện biến động tăng từ nước ngoài về.
     *
     * @return string Biểu thức điều kiện SQL kiểm tra `"loai":"nuoc_ngoai"` trong JSON.
     */
    private static function sqlIsNuocNgoai(): string
    {
        return "(b.dia_chi_truoc LIKE '%\"loai\":\"nuoc_ngoai\"%')";
    }

    /**
     * Tạo mệnh đề WHERE và tham số lọc cho các truy vấn biến động TĂNG.
     *
     * Nguồn tăng được phân thành 3 nhóm loại trừ nhau: 'sinh', 'nuoc_ngoai',
     * và phần còn lại mặc định là 'trong_nuoc' (chuyển đến trong nước).
     *
     * @param int   $ap Số hiệu ấp.
     * @param array $f  Bộ lọc tùy chọn: nam, thang, nguon, loai_cu_tru.
     * @return array Cặp [chuỗi WHERE, mảng tham số PDO].
     */
    private function tangWhere(int $ap, array $f): array
    {
        $w = ["b.loai_bien_dong='tang'", 'b.ap=?'];
        $p = [$ap];
        if (!empty($f['nam'])) {
            $w[] = 'YEAR(b.ngay_bien_dong)=?';
            $p[] = (int)$f['nam'];
        }
        if (!empty($f['thang'])) {
            $w[] = 'MONTH(b.ngay_bien_dong)=?';
            $p[] = (int)$f['thang'];
        }
        $nguon = $f['nguon'] ?? '';
        if ($nguon === 'sinh') {
            $w[] = self::sqlIsSinh();
        } elseif ($nguon === 'nuoc_ngoai') {
            $w[] = self::sqlIsNuocNgoai();
        } elseif ($nguon === 'trong_nuoc') {
            $w[] = '(NOT ' . self::sqlIsSinh() . ' AND NOT ' . self::sqlIsNuocNgoai() . ')';
        }
        if (!empty($f['loai_cu_tru']) && isset(self::LOAI_CU_TRU[$f['loai_cu_tru']])) {
            $w[] = 'n.loai_cu_tru=?';
            $p[] = $f['loai_cu_tru'];
        }
        return [implode(' AND ', $w), $p];
    }

    /**
     * Tổng hợp số liệu biến động tăng theo nguồn tăng và loại cư trú cho dashboard.
     *
     * JOIN bảng `nhan_khau` để thống kê thêm chỉ tiêu thường trú và tạm trú/khai báo.
     *
     * @param int   $ap Số hiệu ấp.
     * @param array $f  Bộ lọc (nam, thang, nguon, loai_cu_tru).
     * @return array Thống kê: tong, sinh, nuoc_ngoai, trong_nuoc, thuong_tru, tam_tru_kb.
     */
    public function tongHopTang(int $ap, array $f): array
    {
        [$w, $p] = $this->tangWhere($ap, $f);
        $isSinh = self::sqlIsSinh();
        $isFr   = self::sqlIsNuocNgoai();
        $s = $this->pdo->prepare(
            "SELECT COUNT(*) AS tong,
                    COALESCE(SUM($isSinh), 0) AS sinh,
                    COALESCE(SUM($isFr), 0) AS nuoc_ngoai,
                    COALESCE(SUM(NOT $isSinh AND NOT $isFr), 0) AS trong_nuoc,
                    COALESCE(SUM(n.loai_cu_tru='thuong_tru'), 0) AS thuong_tru,
                    COALESCE(SUM(n.loai_cu_tru IN ('tam_tru','khai_bao')), 0) AS tam_tru_kb
             FROM bien_dong_nhan_khau b
             LEFT JOIN nhan_khau n ON n.id=b.nhan_khau_id
             WHERE $w"
        );
        $s->execute($p);
        return $s->fetch();
    }

    /**
     * Đếm số nhân khẩu tăng theo từng tháng (1..12) của một năm.
     *
     * @param int $ap  Số hiệu ấp.
     * @param int $nam Năm cần thống kê.
     * @return int[] Mảng 12 phần tử [1 => count, ..., 12 => count].
     */
    public function theoThangTang(int $ap, int $nam): array
    {
        $s = $this->pdo->prepare(
            "SELECT MONTH(ngay_bien_dong) AS m, COUNT(*) AS c FROM bien_dong_nhan_khau
             WHERE loai_bien_dong='tang' AND ap=? AND YEAR(ngay_bien_dong)=? GROUP BY m"
        );
        $s->execute([$ap, $nam]);
        $out = array_fill(1, 12, 0);
        foreach ($s->fetchAll() as $r) {
            $out[(int)$r['m']] = (int)$r['c'];
        }
        return $out;
    }

    /**
     * Lấy danh sách chi tiết biến động tăng có phân trang, kèm phân loại nguồn tăng.
     *
     * Dùng `COALESCE(b.ho_gia_dinh_id, n.ho_gia_dinh_id)` khi JOIN `ho_gia_dinh` để
     * vẫn tra ra mã hộ ngay cả với các bản ghi cũ chưa lưu trực tiếp `ho_gia_dinh_id`
     * trên bảng biến động.
     *
     * @param int   $ap    Số hiệu ấp.
     * @param array $f     Bộ lọc tìm kiếm.
     * @param int   $page  Trang hiện tại (từ 1).
     * @param int   $limit Số bản ghi mỗi trang.
     * @return array Mảng gồm ['total' => int, 'rows' => array].
     */
    public function danhSachTang(int $ap, array $f, int $page, int $limit): array
    {
        [$w, $p] = $this->tangWhere($ap, $f);
        $c = $this->pdo->prepare(
            "SELECT COUNT(*) FROM bien_dong_nhan_khau b
             LEFT JOIN nhan_khau n ON n.id=b.nhan_khau_id
             WHERE $w"
        );
        $c->execute($p);
        $total = (int)$c->fetchColumn();

        $s = $this->pdo->prepare(
            "SELECT b.*, n.ho_ten, n.gioi_tinh, n.ngay_sinh, n.so_cccd, n.loai_cu_tru,
                    h.ma_ho, h.chu_ho AS chu_ho_ten
             FROM bien_dong_nhan_khau b
             LEFT JOIN nhan_khau n ON n.id=b.nhan_khau_id
             LEFT JOIN ho_gia_dinh h ON h.id=COALESCE(b.ho_gia_dinh_id, n.ho_gia_dinh_id)
             WHERE $w ORDER BY b.ngay_bien_dong DESC, b.id DESC
             LIMIT " . (int)$limit . ' OFFSET ' . (int)max(0, ($page - 1) * $limit)
        );
        $s->execute($p);
        $rows = $s->fetchAll();

        // Giải mã JSON địa chỉ trước để gắn nhãn nguồn tăng (nguon_key) và chuỗi địa chỉ hiển thị
        foreach ($rows as &$r) {
            $obj = AddressHelper::decode($r['dia_chi_truoc']);
            $loai = $obj['loai'] ?? null;
            if ($loai === 'sinh' || ($loai === null && stripos((string)$r['ly_do'], 'sinh') !== false)) {
                $r['nguon_key'] = 'sinh';
            } elseif ($loai === 'nuoc_ngoai') {
                $r['nguon_key'] = 'nuoc_ngoai';
            } else {
                $r['nguon_key'] = 'trong_nuoc';
            }
            $r['dia_chi_truoc_text'] = AddressHelper::format($r['dia_chi_truoc']);
        }
        return ['total' => $total, 'rows' => $rows];
    }
}
