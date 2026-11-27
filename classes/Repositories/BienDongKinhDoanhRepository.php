<?php
// ============================================================
// classes/Repositories/BienDongKinhDoanhRepository.php - Quản lý biến động kinh doanh
// Vai trò : Ghi nhận lịch sử biến động cơ sở kinh doanh (mở mới, tạm ngưng,
//           hoạt động lại, chấm dứt, xóa) và truy vấn thống kê/danh sách
//           theo phạm vi ấp cho cán bộ quản lý.
// Phụ thuộc: BaseRepository, PDO.
// Luồng chính: Khởi tạo & tự đảm bảo tồn tại bảng -> Ghi log biến động khi
//              thêm/sửa/xóa cơ sở -> Lọc, tổng hợp thẻ thống kê, biểu đồ tháng.
// ============================================================

/**
 * Repository xử lý bảng `bien_dong_kinh_doanh`.
 *
 * Lưu ảnh chụp thông tin cơ sở tại thời điểm xảy ra biến động (snapshot) để
 * dù cơ sở kinh doanh sau này bị sửa hoặc xóa cứng, lịch sử vẫn giữ nguyên vẹn.
 */
class BienDongKinhDoanhRepository extends BaseRepository
{
    /**
     * Danh mục các loại biến động kinh doanh hợp lệ (dùng cho lọc và hiển thị nhãn).
     * - them_moi      : Đăng ký / mở mới cơ sở kinh doanh
     * - hoat_dong_lai : Cơ sở tạm ngưng quay trở lại hoạt động
     * - tam_ngung     : Cơ sở tạm ngừng hoạt động có thời hạn
     * - cham_dut      : Cơ sở ngừng hẳn / giải thể
     * - xoa           : Xóa bản ghi cơ sở khỏi danh sách quản lý
     */
    public const LOAI_BIEN_DONG = [
        'them_moi'      => 'Mở mới',
        'hoat_dong_lai' => 'Hoạt động lại',
        'tam_ngung'     => 'Tạm ngưng',
        'cham_dut'      => 'Chấm dứt',
        'xoa'           => 'Xóa cơ sở',
    ];

    /**
     * Danh mục loại hình kinh doanh hợp lệ dùng để chuẩn hóa bộ lọc.
     * - ho_kinh_doanh : Hộ kinh doanh cá thể có đăng ký
     * - doanh_nghiep  : Doanh nghiệp / công ty
     * - khong_dang_ky : Buôn bán nhỏ lẻ không đăng ký giấy phép
     */
    public const LOAI_HINH = [
        'ho_kinh_doanh' => 'Hộ kinh doanh',
        'doanh_nghiep'  => 'Doanh nghiệp',
        'khong_dang_ky' => 'Không đăng ký',
    ];

    /** @var bool Cờ tĩnh tránh kiểm tra SHOW TABLES lặp lại nhiều lần trong cùng 1 request. */
    private static bool $ensured = false;

    /**
     * Khởi tạo Repository và đảm bảo bảng `bien_dong_kinh_doanh` đã tồn tại trong CSDL.
     *
     * @param PDO $pdo Kết nối CSDL.
     */
    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
        $this->ensureTable();
    }

    // ---------------- Tự động khởi tạo bảng & đồng bộ dữ liệu ----------------

    /**
     * Tự tạo bảng `bien_dong_kinh_doanh` nếu CSDL chưa chạy file migration,
     * đồng thời nạp dữ liệu nền từ bảng `co_so_kinh_doanh` đúng một lần duy nhất.
     *
     * Thiết kế này giúp hệ thống chạy ngay trên CSDL cũ mà không gây lỗi thiếu bảng.
     *
     * @return void
     */
    private function ensureTable(): void
    {
        if (self::$ensured) {
            return;
        }
        self::$ensured = true;

        $exists = (bool)$this->scalar("SHOW TABLES LIKE 'bien_dong_kinh_doanh'");
        if ($exists) {
            return;
        }

        // Tạo bảng với 2 chỉ mục (ap, ngay_bien_dong) và (loai_bien_dong, ap) tối ưu lọc theo ấp/thời gian
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS `bien_dong_kinh_doanh` (
                `id`              INT(11)      NOT NULL AUTO_INCREMENT,
                `co_so_id`        INT(11)      DEFAULT NULL,
                `ten_co_so`       VARCHAR(200) NOT NULL,
                `chu_co_so`       VARCHAR(100) NOT NULL,
                `loai_hinh`       ENUM('ho_kinh_doanh','doanh_nghiep','khong_dang_ky') NOT NULL DEFAULT 'ho_kinh_doanh',
                `nganh_nghe`      VARCHAR(255) DEFAULT NULL,
                `dia_chi_tai_ap`  VARCHAR(255) DEFAULT NULL,
                `loai_bien_dong`  ENUM('them_moi','hoat_dong_lai','tam_ngung','cham_dut','xoa') NOT NULL,
                `trang_thai_cu`   VARCHAR(30)  DEFAULT NULL,
                `trang_thai_moi`  VARCHAR(30)  DEFAULT NULL,
                `ly_do`           VARCHAR(255) DEFAULT NULL,
                `ngay_bien_dong`  DATE         NOT NULL,
                `ap`              TINYINT(1)   NOT NULL DEFAULT 1,
                `ngay_tao`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `user_tao`        INT(11)      DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_bdkd_ap_ngay` (`ap`, `ngay_bien_dong`),
                KEY `idx_bdkd_loai_ap` (`loai_bien_dong`, `ap`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // Đồng bộ dữ liệu sẵn có từ bảng co_so_kinh_doanh để dashboard có số liệu ban đầu:
        // ánh xạ trạng thái hiện tại sang loại biến động tương ứng, lấy ngày sửa (hoặc ngày tạo) làm ngày biến động
        $this->pdo->exec(
            "INSERT INTO bien_dong_kinh_doanh
                (co_so_id, ten_co_so, chu_co_so, loai_hinh, nganh_nghe, dia_chi_tai_ap,
                 loai_bien_dong, trang_thai_cu, trang_thai_moi, ly_do, ngay_bien_dong, ap, user_tao)
             SELECT
                id, ten_co_so, chu_co_so, loai_hinh, nganh_nghe, dia_chi_tai_ap,
                CASE trang_thai
                    WHEN 'tam_ngung' THEN 'tam_ngung'
                    WHEN 'cham_dut'  THEN 'cham_dut'
                    ELSE 'them_moi'
                END,
                NULL,
                trang_thai,
                CASE trang_thai
                    WHEN 'tam_ngung' THEN 'Cơ sở đang tạm ngưng hoạt động'
                    WHEN 'cham_dut'  THEN 'Cơ sở đã chấm dứt hoạt động'
                    ELSE 'Đăng ký / mở mới cơ sở kinh doanh'
                END,
                DATE(COALESCE(ngay_sua, ngay_tao)),
                ap,
                user_tao
             FROM co_so_kinh_doanh"
        );
    }

    // ---------------- Ghi nhận biến động ----------------

    /**
     * Ghi một bản ghi biến động cơ sở kinh doanh vào lịch sử.
     *
     * Lưu kèm bản sao thông tin cơ sở (tên, chủ, loại hình, ngành nghề, địa chỉ)
     * để đảm bảo tính toàn vẹn lịch sử khi cơ sở bị chỉnh sửa hoặc xóa về sau.
     *
     * @param string      $loaiBienDong Một trong các khóa của self::LOAI_BIEN_DONG.
     * @param int|null    $coSoId       ID cơ sở trong bảng `co_so_kinh_doanh` (có thể null).
     * @param array       $coSo         Mảng thông tin cơ sở tại thời điểm biến động.
     * @param int         $ap           Số hiệu ấp quản lý (dùng để phân quyền dữ liệu).
     * @param int         $userId       ID cán bộ thực hiện thao tác.
     * @param string|null $trangThaiCu  Trạng thái trước biến động (null khi mở mới).
     * @param string|null $trangThaiMoi Trạng thái sau biến động (null khi xóa).
     * @param string      $lyDo         Mô tả lý do / ghi chú biến động.
     * @param string|null $ngay         Ngày biến động định dạng Y-m-d (mặc định hôm nay).
     * @return void
     */
    public function ghi(
        string $loaiBienDong,
        ?int $coSoId,
        array $coSo,
        int $ap,
        int $userId,
        ?string $trangThaiCu = null,
        ?string $trangThaiMoi = null,
        string $lyDo = '',
        ?string $ngay = null
    ): void {
        $this->run(
            'INSERT INTO bien_dong_kinh_doanh
                (co_so_id, ten_co_so, chu_co_so, loai_hinh, nganh_nghe, dia_chi_tai_ap,
                 loai_bien_dong, trang_thai_cu, trang_thai_moi, ly_do, ngay_bien_dong, ap, user_tao)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $coSoId,
                $coSo['ten_co_so'] ?? '',
                $coSo['chu_co_so'] ?? '',
                $coSo['loai_hinh'] ?? 'ho_kinh_doanh',
                $coSo['nganh_nghe'] ?? '',
                $coSo['dia_chi_tai_ap'] ?? '',
                $loaiBienDong,
                $trangThaiCu,
                $trangThaiMoi,
                $lyDo,
                $ngay ?: date('Y-m-d'),
                $ap,
                $userId,
            ]
        );
    }

    // ---------------- Xây dựng điều kiện lọc & thống kê ----------------

    /**
     * Xây dựng mệnh đề WHERE và mảng tham số cho truy vấn biến động kinh doanh.
     *
     * Luôn ràng buộc `b.ap=?` để cách ly dữ liệu theo ấp của cán bộ đang đăng nhập.
     * Các bộ lọc enum (`loai_bien_dong`, `loai_hinh`) được đối chiếu whitelist trước
     * khi đưa vào câu lệnh.
     *
     * @param int   $ap Số hiệu ấp đang quản lý.
     * @param array $f  Mảng bộ lọc tùy chọn: nam, thang, loai_bien_dong, loai_hinh.
     * @return array Cặp [chuỗi WHERE, mảng tham số PDO].
     */
    private function buildWhere(int $ap, array $f): array
    {
        $w = ['b.ap=?'];
        $p = [$ap];
        if (!empty($f['nam'])) {
            $w[] = 'YEAR(b.ngay_bien_dong)=?';
            $p[] = (int)$f['nam'];
        }
        if (!empty($f['thang'])) {
            $w[] = 'MONTH(b.ngay_bien_dong)=?';
            $p[] = (int)$f['thang'];
        }
        if (!empty($f['loai_bien_dong']) && isset(self::LOAI_BIEN_DONG[$f['loai_bien_dong']])) {
            $w[] = 'b.loai_bien_dong=?';
            $p[] = $f['loai_bien_dong'];
        }
        if (!empty($f['loai_hinh']) && isset(self::LOAI_HINH[$f['loai_hinh']])) {
            $w[] = 'b.loai_hinh=?';
            $p[] = $f['loai_hinh'];
        }
        return [implode(' AND ', $w), $p];
    }

    /**
     * Tổng hợp số lượng biến động theo từng nhóm để hiển thị trên các thẻ thống kê.
     *
     * Dùng `COALESCE(SUM(điều_kiện), 0)` để đảm bảo kết quả luôn là số 0 thay vì NULL
     * khi không có bản ghi nào thỏa bộ lọc.
     *
     * @param int   $ap Số hiệu ấp.
     * @param array $f  Bộ lọc (nam, thang, loai_bien_dong, loai_hinh).
     * @return array Mảng chứa: tong, them_moi, hoat_dong_lai, tam_ngung, cham_dut, xoa.
     */
    public function tongHop(int $ap, array $f): array
    {
        [$w, $p] = $this->buildWhere($ap, $f);
        return $this->one(
            "SELECT COUNT(*) AS tong,
                    COALESCE(SUM(b.loai_bien_dong='them_moi'),0) AS them_moi,
                    COALESCE(SUM(b.loai_bien_dong='hoat_dong_lai'),0) AS hoat_dong_lai,
                    COALESCE(SUM(b.loai_bien_dong='tam_ngung'),0) AS tam_ngung,
                    COALESCE(SUM(b.loai_bien_dong='cham_dut'),0) AS cham_dut,
                    COALESCE(SUM(b.loai_bien_dong='xoa'),0) AS xoa
             FROM bien_dong_kinh_doanh b WHERE $w",
            $p
        );
    }

    /**
     * Thống kê số lượt biến động theo 12 tháng của một năm (phục vụ biểu đồ).
     *
     * Khởi tạo sẵn mảng 12 phần tử (khóa 1..12) bằng 0 để biểu đồ không bị thiếu cột
     * ở các tháng không phát sinh biến động.
     *
     * @param int    $ap           Số hiệu ấp.
     * @param int    $nam          Năm cần thống kê.
     * @param string $loaiBienDong Tùy chọn lọc riêng một loại biến động (rỗng = tất cả).
     * @return int[] Mảng 12 phần tử [1 => count, ..., 12 => count].
     */
    public function theoThang(int $ap, int $nam, string $loaiBienDong = ''): array
    {
        $w = 'ap=? AND YEAR(ngay_bien_dong)=?';
        $p = [$ap, $nam];
        if ($loaiBienDong !== '' && isset(self::LOAI_BIEN_DONG[$loaiBienDong])) {
            $w .= ' AND loai_bien_dong=?';
            $p[] = $loaiBienDong;
        }
        $rows = $this->all(
            "SELECT MONTH(ngay_bien_dong) AS m, COUNT(*) AS c FROM bien_dong_kinh_doanh WHERE $w GROUP BY m",
            $p
        );
        $out = array_fill(1, 12, 0);
        foreach ($rows as $r) {
            $out[(int)$r['m']] = (int)$r['c'];
        }
        return $out;
    }

    // ---------------- Danh sách phân trang & bộ lọc năm ----------------

    /**
     * Lấy danh sách lịch sử biến động kinh doanh có lọc và phân trang.
     *
     * Sắp xếp theo ngày biến động mới nhất, cùng ngày thì ưu tiên ID lớn hơn (mới ghi hơn).
     *
     * @param int   $ap    Số hiệu ấp.
     * @param array $f     Bộ lọc tìm kiếm.
     * @param int   $page  Trang hiện tại (từ 1).
     * @param int   $limit Số dòng mỗi trang.
     * @return array Mảng gồm ['total' => int, 'rows' => array].
     */
    public function danhSach(int $ap, array $f, int $page, int $limit): array
    {
        [$w, $p] = $this->buildWhere($ap, $f);
        $total = (int)$this->scalar("SELECT COUNT(*) FROM bien_dong_kinh_doanh b WHERE $w", $p);
        $rows = $this->all(
            "SELECT b.* FROM bien_dong_kinh_doanh b
             WHERE $w ORDER BY b.ngay_bien_dong DESC, b.id DESC
             LIMIT " . (int)$limit . ' OFFSET ' . self::offset($page, $limit),
            $p
        );
        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * Lấy danh sách các năm có phát sinh biến động kinh doanh trong ấp (giảm dần).
     *
     * Luôn đảm bảo năm hiện tại nằm trong danh sách để dropdown lọc năm không bị trống.
     *
     * @param int $ap Số hiệu ấp.
     * @return int[] Danh sách năm.
     */
    public function cacNam(int $ap): array
    {
        $rows = $this->all('SELECT DISTINCT YEAR(ngay_bien_dong) AS y FROM bien_dong_kinh_doanh WHERE ap=? ORDER BY y DESC', [$ap]);
        $ys = array_map('intval', array_column($rows, 'y'));
        $now = (int)date('Y');
        if (!in_array($now, $ys, true)) {
            array_unshift($ys, $now);
        }
        return $ys;
    }
}
