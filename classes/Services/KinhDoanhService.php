<?php
// ============================================================
// classes/Services/KinhDoanhService.php - Nghiệp vụ Cơ sở Kinh doanh
// Vai trò : Quản lý CRUD cơ sở kinh doanh trong phạm vi ấp, đồng thời tự động
//           ghi nhận biến động kinh doanh (mở mới, tạm ngưng, chấm dứt, xóa)
//           và nhật ký audit; được gọi bởi KinhDoanhController.
// Phụ thuộc: BaseService, KinhDoanhRepository, BienDongKinhDoanhRepository, Format
// Luồng chính: Xác thực dữ liệu -> ghi bảng cơ sở kinh doanh -> ghi bảng biến động
//              kinh doanh (nếu có thay đổi vòng đời/trạng thái) -> ghi audit log.
// ============================================================

/**
 * Service xử lý nghiệp vụ quản lý hộ/cơ sở kinh doanh và lịch sử biến động theo ấp.
 */
class KinhDoanhService extends BaseService
{
    /** @var KinhDoanhRepository Repository thao tác bảng cơ sở kinh doanh. */
    private KinhDoanhRepository $repo;

    /** @var BienDongKinhDoanhRepository Repository ghi nhận lịch sử biến động kinh doanh. */
    private BienDongKinhDoanhRepository $bienDong;

    /** @var int Mã ấp quản lý hiện tại (đảm bảo cô lập dữ liệu giữa các ấp). */
    private int $ap;

    /**
     * Khởi tạo KinhDoanhService cho một ấp và cán bộ thao tác cụ thể.
     *
     * @param PDO $pdo    Kết nối PDO đang hoạt động.
     * @param int $ap     Mã ấp của cán bộ đang đăng nhập.
     * @param int $userId ID cán bộ đang thực hiện thao tác.
     */
    public function __construct(PDO $pdo, int $ap, int $userId)
    {
        parent::__construct($pdo, $userId);
        $this->ap = $ap;
        $this->repo = new KinhDoanhRepository($pdo);
        $this->bienDong = new BienDongKinhDoanhRepository($pdo);
    }

    // ---------------- Truy vấn & Thống kê ----------------

    /**
     * Lấy số liệu thống kê tổng hợp các cơ sở kinh doanh thuộc ấp.
     *
     * @return array Mảng chỉ số thống kê (tổng số, đang hoạt động, tạm ngưng...).
     */
    public function stats(): array
    {
        return $this->repo->stats($this->ap);
    }

    /**
     * Lấy danh sách cơ sở kinh doanh của ấp theo bộ lọc loại hình, trạng thái và từ khóa.
     *
     * @param string $loai      Loại hình kinh doanh cần lọc (rỗng = tất cả).
     * @param string $trangThai Trạng thái hoạt động cần lọc (rỗng = tất cả).
     * @param string $q         Từ khóa tìm kiếm (tên cơ sở, chủ cơ sở, MST...).
     * @param int    $page      Trang hiện tại.
     * @param int    $limit     Số bản ghi mỗi trang.
     * @return array Kết quả gồm danh sách bản ghi và thông tin phân trang.
     */
    public function list(string $loai, string $trangThai, string $q, int $page, int $limit = 20): array
    {
        return $this->repo->list($this->ap, $loai, $trangThai, $q, $page, $limit);
    }

    /**
     * Lấy chi tiết một cơ sở kinh doanh theo ID trong phạm vi ấp hiện tại.
     *
     * @param int $id ID cơ sở kinh doanh.
     * @return array Bản ghi cơ sở kinh doanh.
     * @throws DomainException Khi không tìm thấy hoặc cơ sở thuộc ấp khác.
     */
    public function get(int $id): array
    {
        $row = $this->repo->find($id, $this->ap);
        if (!$row) {
            throw new DomainException('Không tìm thấy cơ sở kinh doanh.');
        }
        return $row;
    }

    // ---------------- Thêm, Sửa & Xóa kèm ghi biến động ----------------

    /**
     * Đăng ký mở mới một cơ sở kinh doanh, ghi biến động 'them_moi' và nhật ký audit.
     *
     * @param array $in Dữ liệu đầu vào từ form/API.
     * @return int ID cơ sở kinh doanh vừa tạo.
     * @throws DomainException Khi thiếu trường bắt buộc hoặc giá trị enum không hợp lệ.
     */
    public function create(array $in): int
    {
        $d = $this->cleanData($in);
        $id = $this->repo->create($this->ap, $this->userId, $d);
        // Ghi nhận biến động mở mới để phục vụ báo cáo thống kê kinh doanh theo kỳ
        $this->bienDong->ghi(
            'them_moi',
            $id,
            $d,
            $this->ap,
            $this->userId,
            null,
            $d['trang_thai'],
            'Đăng ký / mở mới cơ sở kinh doanh'
        );
        $this->audit->log('kinh_doanh', 'them', $d['ten_co_so']);
        return $id;
    }

    /**
     * Cập nhật thông tin cơ sở kinh doanh; tự động ghi biến động nếu trạng thái hoạt động thay đổi.
     *
     * @param int   $id ID cơ sở kinh doanh cần sửa.
     * @param array $in Dữ liệu cập nhật từ form/API.
     * @return void
     * @throws DomainException Khi cơ sở không tồn tại hoặc dữ liệu đầu vào không hợp lệ.
     */
    public function update(int $id, array $in): void
    {
        $old = $this->get($id);
        $d = $this->cleanData($in);
        $this->repo->update($id, $this->ap, $this->userId, $d);

        // Chỉ phát sinh bản ghi biến động khi có chuyển đổi trạng thái hoạt động
        if ($old['trang_thai'] !== $d['trang_thai']) {
            // Ánh xạ trạng thái mới -> [mã loại biến động, mô tả lý do mặc định]
            $map = [
                'tam_ngung'      => ['tam_ngung', 'Chuyển sang tạm ngưng hoạt động'],
                'cham_dut'       => ['cham_dut', 'Chấm dứt hoạt động kinh doanh'],
                'dang_hoat_dong' => ['hoat_dong_lai', 'Hoạt động kinh doanh trở lại'],
            ];
            if (isset($map[$d['trang_thai']])) {
                [$loaiBd, $lyDo] = $map[$d['trang_thai']];
                $this->bienDong->ghi($loaiBd, $id, $d, $this->ap, $this->userId, $old['trang_thai'], $d['trang_thai'], $lyDo);
            }
        }

        $this->audit->log('kinh_doanh', 'sua', $d['ten_co_so']);
    }

    /**
     * Xóa cơ sở kinh doanh khỏi danh sách quản lý, đồng thời lưu vết biến động 'xoa' và audit.
     *
     * @param int $id ID cơ sở kinh doanh cần xóa.
     * @return void
     * @throws DomainException Khi không tìm thấy cơ sở trong ấp hiện tại.
     */
    public function delete(int $id): void
    {
        $row = $this->get($id);
        $this->repo->delete($id, $this->ap);
        // Lưu lại snapshot thông tin cũ vào bảng biến động trước khi mất khỏi danh sách chính
        $this->bienDong->ghi(
            'xoa',
            $id,
            $row,
            $this->ap,
            $this->userId,
            $row['trang_thai'] ?? null,
            null,
            'Xóa cơ sở khỏi danh sách quản lý'
        );
        $this->audit->log('kinh_doanh', 'xoa', $row['ten_co_so']);
    }

    // ---------------- Chuẩn hóa dữ liệu đầu vào ----------------

    /**
     * Kiểm tra và làm sạch toàn bộ trường thông tin cơ sở kinh doanh từ request.
     *
     * @param array $in Dữ liệu thô gửi lên từ client.
     * @return array Mảng dữ liệu sạch sẵn sàng lưu CSDL.
     * @throws DomainException Khi thiếu tên cơ sở, tên chủ cơ sở hoặc sai enum.
     */
    private function cleanData(array $in): array
    {
        return [
            'ten_co_so'      => self::required($in['ten_co_so'] ?? '', 'tên cơ sở'),
            'loai_hinh'      => self::oneOf($in['loai_hinh'] ?? '', KinhDoanhRepository::LOAI_HINH, 'Loại hình', 'ho_kinh_doanh'),
            'ma_hkd'         => Format::clean($in['ma_hkd'] ?? ''),
            'ma_so_thue'     => Format::clean($in['ma_so_thue'] ?? ''),
            'nganh_nghe'     => Format::clean($in['nganh_nghe'] ?? ''),
            // Đảm bảo tổng lao động không bao giờ âm; mặc định tối thiểu 1 nếu bỏ trống
            'tong_lao_dong'  => max(0, (int)($in['tong_lao_dong'] ?? 1)),
            'trang_thai'     => self::oneOf($in['trang_thai'] ?? '', KinhDoanhRepository::TRANG_THAI, 'Trạng thái', 'dang_hoat_dong'),
            'chu_co_so'      => self::required($in['chu_co_so'] ?? '', 'tên chủ cơ sở'),
            'so_cccd_chu'    => Format::clean($in['so_cccd_chu'] ?? ''),
            'so_dien_thoai'  => Format::clean($in['so_dien_thoai'] ?? ''),
            'dia_chi_tai_ap' => Format::clean($in['dia_chi_tai_ap'] ?? ''),
        ];
    }
}
