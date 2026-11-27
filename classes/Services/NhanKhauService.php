<?php
// ============================================================
// classes/Services/NhanKhauService.php - Nghiệp vụ Hộ gia đình & Nhân khẩu
// Vai trò : Trung tâm xử lý toàn bộ quy tắc nghiệp vụ dân cư của ấp: lập hộ mới,
//           thêm/sửa/xóa nhân khẩu, tách hộ, xóa hộ, sửa biến động giảm; đồng thời
//           duy trì ràng buộc chủ hộ, CCCD duy nhất, biến động tăng/giảm và audit log.
// Phụ thuộc: BaseService, HoRepository, NhanKhauRepository, BienDongRepository, AddressHelper
// Luồng chính: Kiểm tra quyền theo ấp & chuẩn hóa dữ liệu -> kiểm tra ràng buộc
//              (chủ hộ, CCCD) -> thực thi trong transaction -> ghi biến động & audit.
//              Mọi lỗi người dùng được ném ra dưới dạng DomainException.
// ============================================================

/**
 * Service nghiệp vụ cốt lõi cho quản lý hộ gia đình, nhân khẩu và biến động dân cư.
 */
class NhanKhauService extends BaseService
{
    /** @var HoRepository Repository thao tác bảng hộ gia đình. */
    private HoRepository $ho;

    /** @var NhanKhauRepository Repository thao tác bảng nhân khẩu. */
    private NhanKhauRepository $nk;

    /** @var BienDongRepository Repository ghi nhận lịch sử biến động tăng/giảm dân cư. */
    private BienDongRepository $bd;

    /** @var int Mã ấp quản lý hiện tại (cô lập dữ liệu giữa các ấp). */
    private int $ap;

    /**
     * Khởi tạo NhanKhauService cho một ấp và cán bộ thao tác cụ thể.
     *
     * @param PDO $pdo    Kết nối PDO đang hoạt động.
     * @param int $ap     Mã ấp của cán bộ đang đăng nhập.
     * @param int $userId ID cán bộ đang thực hiện thao tác.
     */
    public function __construct(PDO $pdo, int $ap, int $userId)
    {
        parent::__construct($pdo, $userId);
        $this->ap = $ap;
        $this->ho = new HoRepository($pdo);
        $this->nk = new NhanKhauRepository($pdo);
        $this->bd = new BienDongRepository($pdo);
    }

    /**
     * Trả về HoRepository để Controller/trang đọc dữ liệu danh sách/chi tiết hộ.
     *
     * @return HoRepository
     */
    public function hoRepo(): HoRepository { return $this->ho; }

    /**
     * Trả về NhanKhauRepository để Controller/trang đọc dữ liệu nhân khẩu.
     *
     * @return NhanKhauRepository
     */
    public function nkRepo(): NhanKhauRepository { return $this->nk; }

    // ---------------- Tiện ích kiểm tra & chuẩn hóa dữ liệu ----------------

    /**
     * Kiểm tra chuỗi quan hệ có phải "chủ hộ" hay không (không phân biệt hoa/thường UTF-8).
     *
     * @param string|null $q Chuỗi mối quan hệ với chủ hộ.
     * @return bool True nếu tương đương "chủ hộ".
     */
    private static function isChuHo(?string $q): bool
    {
        return mb_strtolower(trim((string)$q), 'UTF-8') === 'chủ hộ';
    }

    /**
     * Làm sạch và kiểm tra hợp lệ toàn bộ thông tin một nhân khẩu từ form/API.
     *
     * @param array $in            Dữ liệu thô của nhân khẩu.
     * @param bool  $requireQuanHe Có bắt buộc nhập mối quan hệ với chủ hộ hay không.
     * @return array Mảng dữ liệu nhân khẩu đã chuẩn hóa.
     * @throws DomainException Khi thiếu trường bắt buộc hoặc sai định dạng CCCD/SĐT/ngày/địa chỉ.
     */
    public function cleanMember(array $in, bool $requireQuanHe = true): array
    {
        // Gộp nhiều khoảng trắng liên tiếp (kể cả Unicode) thành 1 dấu cách
        $ten = preg_replace('/\s+/u', ' ', trim((string)($in['ho_ten'] ?? '')));
        if ($ten === '') {
            throw new DomainException('Vui lòng nhập họ tên nhân khẩu.');
        }
        $gt = (string)($in['gioi_tinh'] ?? '');
        if (!in_array($gt, ['Nam', 'Nu'], true)) {
            throw new DomainException("Vui lòng chọn giới tính của $ten.");
        }
        // Ngày sinh bắt buộc và không được nằm ở tương lai ($noFuture = true)
        $ngaySinh = self::date($in['ngay_sinh'] ?? '', "ngày sinh của $ten", true, true);

        // CCCD/CMND nếu có nhập phải đúng 9 số (CMND cũ) hoặc 12 số (CCCD mới)
        $cccd = trim((string)($in['so_cccd'] ?? ''));
        if ($cccd !== '' && !preg_match('/^\d{9}$|^\d{12}$/', $cccd)) {
            throw new DomainException("Số CCCD/CMND của $ten phải gồm 9 hoặc 12 chữ số.");
        }
        // Loại bỏ ký tự phân tách (dấu cách, chấm, gạch ngang) trước khi kiểm tra 8-12 chữ số
        $sdt = preg_replace('/[\s.\-]/', '', (string)($in['so_dien_thoai'] ?? ''));
        if ($sdt !== '' && !preg_match('/^\+?\d{8,12}$/', $sdt)) {
            throw new DomainException("Số điện thoại của $ten không hợp lệ.");
        }
        $quanHe = trim((string)($in['quan_he'] ?? ''));
        if ($requireQuanHe && $quanHe === '') {
            throw new DomainException("Vui lòng nhập mối quan hệ với chủ hộ của $ten.");
        }
        // Chuẩn hóa cách viết hoa nhất quán để so sánh chủ hộ chính xác ở các bước sau
        if (self::isChuHo($quanHe)) {
            $quanHe = 'Chủ hộ';
        }
        $loai = (string)($in['loai_cu_tru'] ?? '');
        if (!in_array($loai, ['thuong_tru', 'tam_tru', 'khai_bao'], true)) {
            throw new DomainException("Vui lòng chọn loại cư trú của $ten.");
        }
        // Chỉ yêu cầu địa chỉ thường trú dạng JSON khi nhân khẩu là tạm trú hoặc khai báo
        $thuongTru = null;
        if ($loai !== 'thuong_tru') {
            $thuongTru = AddressHelper::normalize($in['thuong_tru'] ?? null, false, "địa chỉ thường trú của $ten");
        }
        return [
            'ho_ten' => $ten,
            'gioi_tinh' => $gt,
            'ngay_sinh' => $ngaySinh,
            'so_cccd' => $cccd === '' ? null : $cccd,
            'quan_he' => $quanHe === '' ? null : $quanHe,
            'so_dien_thoai' => $sdt === '' ? null : $sdt,
            'tu_dau_den' => AddressHelper::normalize($in['tu_dau_den'] ?? null, true, "nơi từ đâu đến của $ten"),
            'ngay_chuyen_den' => self::date($in['ngay_chuyen_den'] ?? date('Y-m-d'), "ngày chuyển đến của $ten"),
            'loai_cu_tru' => $loai,
            'thuong_tru' => $thuongTru,
        ];
    }

    /**
     * Làm sạch và xác thực thông tin hộ gia đình (STT hộ duy nhất trong ấp, địa chỉ, loại nhà ở).
     *
     * @param array    $in        Dữ liệu thô của hộ.
     * @param int|null $excludeId ID hộ cần bỏ qua khi kiểm tra trùng mã hộ (dùng lúc sửa hộ).
     * @return array Mảng dữ liệu hộ đã chuẩn hóa.
     * @throws DomainException Khi thiếu STT hộ/địa chỉ, trùng mã hộ hoặc loại nhà ở không hợp lệ.
     */
    private function cleanHo(array $in, ?int $excludeId = null): array
    {
        $ma = trim((string)($in['ma_ho'] ?? ''));
        if ($ma === '') {
            throw new DomainException('Vui lòng nhập STT hộ.');
        }
        // STT hộ phải duy nhất trong phạm vi cùng một ấp
        if ($this->ho->maHoExists($this->ap, $ma, $excludeId)) {
            throw new DomainException("STT hộ \"$ma\" đã tồn tại trong ấp.");
        }
        $diaChi = trim((string)($in['dia_chi'] ?? ''));
        if ($diaChi === '') {
            throw new DomainException('Vui lòng nhập địa chỉ chi tiết của hộ.');
        }
        $loaiNha = (string)($in['loai_nha_o'] ?? 'nha_hop_phap');
        if (!isset(HoRepository::LOAI_NHA[$loaiNha])) {
            throw new DomainException('Loại nhà ở không hợp lệ.');
        }
        $khac = trim((string)($in['loai_nha_o_khac'] ?? ''));
        if ($loaiNha === 'khac' && $khac === '') {
            throw new DomainException('Vui lòng ghi rõ loại nhà ở khác.');
        }
        return [
            'ma_ho' => $ma,
            'dia_chi' => $diaChi,
            'xa' => trim((string)($in['xa'] ?? '')) ?: AddressHelper::DEFAULT_XA,
            'tinh' => trim((string)($in['tinh'] ?? '')) ?: AddressHelper::DEFAULT_TINH,
            'ngay_lap_ho' => self::date($in['ngay_lap_ho'] ?? date('Y-m-d'), 'ngày lập hộ'),
            'loai_nha_o' => $loaiNha,
            'loai_nha_o_khac' => $loaiNha === 'khac' ? $khac : null,
        ];
    }

    /**
     * Chuẩn hóa lý do xóa nhân khẩu/hộ (biến động giảm) kèm địa chỉ chuyển đi nếu có.
     *
     * @param array $in Dữ liệu lý do từ modal xóa hoặc sửa biến động giảm.
     * @return array Mảng gồm loai, ly_do (tối đa 250 ký tự), dia_chi_chuyen_di (JSON), ngay_xoa.
     * @throws DomainException Khi chưa chọn lý do, thiếu địa chỉ chuyển đi hoặc thiếu ghi chú khác.
     */
    private function cleanReason(array $in): array
    {
        $loai = (string)($in['loai'] ?? '');
        if (!isset(BienDongRepository::LOAI_LY_DO[$loai])) {
            throw new DomainException('Vui lòng chọn lý do xóa.');
        }
        $diaChi = null;
        $lyDo = BienDongRepository::LOAI_LY_DO[$loai];
        if ($loai === 'chuyen_di') {
            // Chuyển đi bắt buộc có địa chỉ nơi đến dạng JSON để lưu vết di biến động
            $diaChi = AddressHelper::normalize($in['dia_chi_chuyen_di'] ?? null, false, 'địa chỉ chuyển đi');
        } elseif ($loai === 'khac') {
            $lyDo = trim((string)($in['ghi_chu'] ?? ''));
            if ($lyDo === '') {
                throw new DomainException('Vui lòng ghi rõ lý do xóa.');
            }
        }
        return [
            'loai' => $loai,
            'ly_do' => mb_substr($lyDo, 0, 250),
            'dia_chi_chuyen_di' => $diaChi,
            'ngay_xoa' => self::date($in['ngay_xoa'] ?? date('Y-m-d'), 'ngày xóa'),
        ];
    }

    /**
     * Kiểm tra số CCCD chưa bị trùng cả trong mảng đang gửi lên lẫn trong CSDL.
     *
     * @param string|null $cccd      Số CCCD cần kiểm tra (null sẽ bỏ qua).
     * @param int|null    $excludeId ID nhân khẩu bỏ qua khi sửa chính nhân khẩu đó.
     * @param array       $seen      Bảng băm theo dõi các CCCD đã gặp trong cùng lô nhập (tạo hộ).
     * @return void
     * @throws DomainException Khi phát hiện số CCCD đã tồn tại.
     */
    private function checkCccd(?string $cccd, ?int $excludeId, array &$seen): void
    {
        if ($cccd === null) {
            return;
        }
        if (isset($seen[$cccd]) || $this->nk->cccdExists($cccd, $excludeId)) {
            throw new DomainException("Số CCCD $cccd đã tồn tại trong hệ thống.");
        }
        $seen[$cccd] = true;
    }

    /**
     * Tìm hộ theo ID thuộc ấp hiện tại; ném lỗi nếu không tồn tại hoặc khác ấp.
     *
     * @param int $id ID hộ gia đình.
     * @return array Bản ghi hộ gia đình.
     * @throws DomainException Khi hộ không tồn tại hoặc không thuộc quyền quản lý của ấp.
     */
    private function hoOrFail(int $id): array
    {
        $h = $this->ho->find($id, $this->ap);
        if (!$h) {
            throw new DomainException('Không tìm thấy hộ (hoặc hộ không thuộc ấp của bạn).');
        }
        return $h;
    }

    /**
     * Ghép địa chỉ đầy đủ của hộ thành một chuỗi văn bản dễ đọc.
     *
     * @param array $h Bản ghi hộ gia đình.
     * @return string Chuỗi địa chỉ ghép từ chi tiết, ấp, xã, tỉnh.
     */
    private function diaChiHoText(array $h): string
    {
        return implode(', ', array_filter([$h['dia_chi'], 'Ấp ' . $h['ap'], $h['xa'], $h['tinh']]));
    }

    /**
     * Ghi bản ghi biến động tăng dân cư (đóng gói địa chỉ hộ đích dưới dạng JSON chuẩn).
     *
     * @param int    $nkId ID nhân khẩu mới.
     * @param int    $hoId ID hộ gia đình tiếp nhận.
     * @param array  $m    Dữ liệu nhân khẩu đã làm sạch.
     * @param array  $h    Dữ liệu hộ gia đình.
     * @param string $lyDo Lý do tăng (vd: 'Thêm nhân khẩu', 'Lập hộ mới').
     * @return void
     */
    private function ghiTang(int $nkId, int $hoId, array $m, array $h, string $lyDo): void
    {
        $this->bd->ghi('tang', $nkId, $hoId, $this->ap, $this->userId, [
            'ly_do' => $lyDo, 'truoc' => $m['tu_dau_den'], 'sau' => json_encode(
                ['loai' => 'trong_nuoc', 'chi_tiet' => $h['dia_chi'], 'xa' => $h['xa'], 'tinh' => $h['tinh']], JSON_UNESCAPED_UNICODE
            ), 'ngay' => $m['ngay_chuyen_den'],
        ]);
    }

    /**
     * Gán chủ hộ mới cho hộ; nếu đã có chủ hộ cũ khác người thì hạ quan hệ người cũ thành "Khác".
     *
     * @param array $ho   Bản ghi hộ gia đình hiện tại.
     * @param int   $nkId ID nhân khẩu trở thành chủ hộ mới.
     * @param array $m    Dữ liệu nhân khẩu mới (cần ho_ten, loai_cu_tru để đồng bộ lên bảng hộ).
     * @return void
     */
    private function doiChuHo(array $ho, int $nkId, array $m): void
    {
        if (!empty($ho['chu_ho_id']) && (int)$ho['chu_ho_id'] !== $nkId) {
            $this->nk->setQuanHe((int)$ho['chu_ho_id'], 'Khác');
        }
        $this->ho->setChuHo((int)$ho['id'], $nkId, $m['ho_ten'], $m['loai_cu_tru']);
    }

    // ---------------- 1. Thêm nhân khẩu vào hộ có sẵn ----------------

    /**
     * Thêm một nhân khẩu mới vào hộ đã tồn tại trong ấp, tự xử lý đổi chủ hộ và ghi biến động tăng.
     *
     * @param int   $hoId ID hộ gia đình tiếp nhận.
     * @param array $in   Dữ liệu nhân khẩu từ form/API.
     * @return int ID nhân khẩu vừa thêm.
     * @throws DomainException Khi hộ không hợp lệ, dữ liệu sai hoặc trùng CCCD.
     */
    public function themNhanKhau(int $hoId, array $in): int
    {
        $ho = $this->hoOrFail($hoId);
        $m = $this->cleanMember($in);
        $seen = [];
        $this->checkCccd($m['so_cccd'], null, $seen);

        return $this->tx(function () use ($ho, $m) {
            $id = $this->nk->insert((int)$ho['id'], $this->ap, $this->userId, $m);
            // Nếu nhân khẩu mới được đặt là Chủ hộ thì chuyển chủ hộ cũ sang "Khác"
            if ($m['quan_he'] === 'Chủ hộ') {
                $this->doiChuHo($ho, $id, $m);
            }
            $this->ghiTang($id, (int)$ho['id'], $m, $ho, 'Thêm nhân khẩu');
            $this->audit->log('nhan_khau', 'them', $m['ho_ten'], 'Thêm vào hộ ' . $ho['ma_ho']);
            return $id;
        });
    }

    // ---------------- 2. Tạo hộ mới kèm nhân khẩu ----------------

    /**
     * Lập hộ gia đình mới kèm danh sách nhân khẩu ban đầu trong một transaction duy nhất.
     * Quy tắc: hộ mới bắt buộc có ít nhất 1 nhân khẩu và đúng 1 người có quan hệ "Chủ hộ".
     *
     * @param array $hoIn      Dữ liệu thông tin hộ mới.
     * @param array $membersIn Danh sách dữ liệu các nhân khẩu trong hộ.
     * @return int ID hộ gia đình vừa tạo.
     * @throws DomainException Khi dữ liệu hộ/nhân khẩu sai, trùng CCCD hoặc số chủ hộ != 1.
     */
    public function taoHo(array $hoIn, array $membersIn): int
    {
        $h = $this->cleanHo($hoIn);
        if (!$membersIn) {
            throw new DomainException('Hộ mới phải có ít nhất một nhân khẩu.');
        }
        // Kiểm tra toàn bộ danh sách thành viên trước khi mở transaction để thất bại sớm
        $members = [];
        $seen = [];
        $soChuHo = 0;
        foreach ($membersIn as $mi) {
            $m = $this->cleanMember((array)$mi);
            $this->checkCccd($m['so_cccd'], null, $seen);
            $soChuHo += $m['quan_he'] === 'Chủ hộ' ? 1 : 0;
            $members[] = $m;
        }
        if ($soChuHo !== 1) {
            throw new DomainException('Hộ phải có đúng một chủ hộ (mối quan hệ "Chủ hộ").');
        }

        return $this->tx(function () use ($h, $members) {
            $hoId = $this->ho->insert($this->ap, $this->userId, $h);
            $h['ap'] = $this->ap;
            foreach ($members as $m) {
                $id = $this->nk->insert($hoId, $this->ap, $this->userId, $m);
                if ($m['quan_he'] === 'Chủ hộ') {
                    $this->ho->setChuHo($hoId, $id, $m['ho_ten'], $m['loai_cu_tru']);
                }
                $this->ghiTang($id, $hoId, $m, $h, 'Lập hộ mới');
            }
            $this->audit->log('nhan_khau', 'them', 'Hộ ' . $h['ma_ho'], 'Tạo hộ mới, ' . count($members) . ' nhân khẩu');
            return $hoId;
        });
    }

    // ---------------- 3. Tách hộ ----------------

    /**
     * Tách một phần nhân khẩu từ hộ gốc sang hộ mới trong cùng ấp.
     * Quy tắc: hộ cũ phải còn ít nhất 1 người; hộ mới có đúng 1 chủ hộ; nếu chủ hộ cũ
     * bị tách đi thì bắt buộc chỉ định một người ở lại làm chủ hộ mới cho hộ cũ.
     *
     * @param int      $srcId        ID hộ gốc cần tách.
     * @param array    $memberIds    Danh sách ID nhân khẩu chuyển sang hộ mới.
     * @param array    $hoIn         Thông tin hộ mới được lập ra.
     * @param array    $quanHe       Ánh xạ [nhan_khau_id => quan_he_moi] tại hộ mới.
     * @param int|null $chuHoMoiHoCu ID nhân khẩu ở lại làm chủ hộ mới của hộ cũ (khi chủ hộ cũ tách đi).
     * @return int ID hộ mới được tạo.
     * @throws DomainException Khi vi phạm bất kỳ quy tắc tách hộ hoặc dữ liệu hộ mới nào.
     */
    public function tachHo(int $srcId, array $memberIds, array $hoIn, array $quanHe, ?int $chuHoMoiHoCu = null): int
    {
        $src = $this->hoOrFail($srcId);
        // Khử trùng lặp và ép kiểu int cho danh sách ID nhân khẩu được chọn tách
        $memberIds = array_values(array_unique(array_map('intval', $memberIds)));
        if (!$memberIds) {
            throw new DomainException('Vui lòng chọn ít nhất một nhân khẩu để tách.');
        }
        $all = $this->nk->byHo($srcId);
        $byId = [];
        foreach ($all as $r) {
            $byId[(int)$r['id']] = $r;
        }
        // Xác minh mọi nhân khẩu được chọn đều thực sự đang ở trong hộ gốc
        foreach ($memberIds as $id) {
            if (!isset($byId[$id])) {
                throw new DomainException('Nhân khẩu được chọn không thuộc hộ này.');
            }
        }
        // Hộ cũ không được trống hoàn toàn sau khi tách
        $remain = array_values(array_diff(array_keys($byId), $memberIds));
        if (!$remain) {
            throw new DomainException('Không thể tách toàn bộ nhân khẩu; hộ cũ phải còn ít nhất một người.');
        }
        $h = $this->cleanHo($hoIn);
        $h['loai_nha_o'] = $h['loai_nha_o'];

        // Xác thực mối quan hệ mới cho từng nhân khẩu sang hộ mới và đếm số chủ hộ
        $soChuHo = 0;
        $rel = [];
        foreach ($memberIds as $id) {
            $q = trim((string)($quanHe[$id] ?? $quanHe[(string)$id] ?? ''));
            if ($q === '') {
                throw new DomainException('Vui lòng nhập mối quan hệ với chủ hộ cho "' . $byId[$id]['ho_ten'] . '".');
            }
            if (self::isChuHo($q)) {
                $q = 'Chủ hộ';
                $soChuHo++;
            }
            $rel[$id] = $q;
        }
        if ($soChuHo !== 1) {
            throw new DomainException('Hộ mới phải có đúng một chủ hộ.');
        }
        // Nếu chủ hộ hiện tại của hộ gốc nằm trong nhóm tách đi, bắt buộc chọn người thay thế ở lại
        $srcHeadMoved = in_array((int)$src['chu_ho_id'], $memberIds, true);
        if ($srcHeadMoved) {
            if (!$chuHoMoiHoCu || !in_array($chuHoMoiHoCu, $remain, true)) {
                throw new DomainException('Chủ hộ cũ được tách đi, vui lòng chọn chủ hộ mới cho hộ cũ.');
            }
        }

        // Thực hiện lập hộ mới, chuyển nhân khẩu và cập nhật chủ hộ hai bên trong cùng transaction
        return $this->tx(function () use ($src, $h, $memberIds, $rel, $byId, $srcHeadMoved, $chuHoMoiHoCu) {
            $newId = $this->ho->insert($this->ap, $this->userId, $h);
            foreach ($memberIds as $id) {
                $this->nk->moveToHo($id, $newId, $rel[$id]);
                if ($rel[$id] === 'Chủ hộ') {
                    $this->ho->setChuHo($newId, $id, $byId[$id]['ho_ten'], $byId[$id]['loai_cu_tru']);
                }
            }
            if ($srcHeadMoved) {
                $nh = $byId[$chuHoMoiHoCu];
                $this->nk->setQuanHe($chuHoMoiHoCu, 'Chủ hộ');
                $this->ho->setChuHo((int)$src['id'], $chuHoMoiHoCu, $nh['ho_ten'], $nh['loai_cu_tru']);
            }
            $this->audit->log('nhan_khau', 'them', 'Hộ ' . $h['ma_ho'],
                'Tách ' . count($memberIds) . ' nhân khẩu từ hộ ' . $src['ma_ho']);
            return $newId;
        });
    }

    // ---------------- 4. Sửa hộ, sửa nhân khẩu & xóa nhân khẩu ----------------

    /**
     * Cập nhật thông tin chung của hộ gia đình (STT hộ, địa chỉ, loại nhà ở, ngày lập hộ).
     *
     * @param int   $hoId ID hộ cần sửa.
     * @param array $in   Dữ liệu cập nhật từ form/API.
     * @return void
     * @throws DomainException Khi hộ không tồn tại hoặc dữ liệu sai/trùng STT hộ.
     */
    public function suaHo(int $hoId, array $in): void
    {
        $ho = $this->hoOrFail($hoId);
        $h = $this->cleanHo($in, $hoId);
        $this->tx(function () use ($hoId, $h, $ho) {
            $this->ho->update($hoId, $h);
            $this->audit->log('nhan_khau', 'sua', 'Hộ ' . $h['ma_ho'], 'Sửa thông tin hộ');
        });
    }

    /**
     * Cập nhật thông tin một nhân khẩu; bảo vệ tính toàn vẹn của vai trò Chủ hộ trong hộ.
     *
     * @param int   $id ID nhân khẩu cần sửa.
     * @param array $in Dữ liệu cập nhật từ form/API.
     * @return void
     * @throws DomainException Khi không tìm thấy nhân khẩu, trùng CCCD hoặc tự hạ vai trò chủ hộ.
     */
    public function suaNhanKhau(int $id, array $in): void
    {
        $old = $this->nk->find($id, $this->ap);
        if (!$old) {
            throw new DomainException('Không tìm thấy nhân khẩu.');
        }
        $ho = $this->hoOrFail((int)$old['ho_gia_dinh_id']);
        $m = $this->cleanMember($in);
        $seen = [];
        // Bỏ qua chính ID nhân khẩu hiện tại khi kiểm tra trùng CCCD
        $this->checkCccd($m['so_cccd'], $id, $seen);

        // Không cho phép hạ vai trò chủ hộ trực tiếp để tránh tình trạng hộ không có chủ hộ
        $laChuHo = (int)$ho['chu_ho_id'] === $id;
        if ($laChuHo && $m['quan_he'] !== 'Chủ hộ') {
            throw new DomainException('Đây là chủ hộ. Muốn đổi chủ hộ, hãy sửa người khác và đặt mối quan hệ là "Chủ hộ".');
        }
        $this->tx(function () use ($id, $m, $ho, $laChuHo) {
            $this->nk->update($id, $this->userId, $m);
            if ($m['quan_he'] === 'Chủ hộ') {
                if (!$laChuHo) {
                    // Thăng người này thành chủ hộ mới và hạ chủ hộ cũ xuống "Khác"
                    $this->doiChuHo($ho, $id, $m);
                } else {
                    // Vẫn là chủ hộ cũ nhưng đồng bộ lại họ tên / loại cư trú lên bảng hộ
                    $this->ho->setChuHo((int)$ho['id'], $id, $m['ho_ten'], $m['loai_cu_tru']);
                }
            }
            $this->audit->log('nhan_khau', 'sua', $m['ho_ten'], 'Hộ ' . $ho['ma_ho']);
        });
    }

    /**
     * Xóa mềm (soft-delete) một nhân khẩu và ghi nhận biến động giảm.
     * Quy tắc: không được xóa nhân khẩu cuối cùng của hộ và không được xóa trực tiếp chủ hộ.
     *
     * @param int   $id       ID nhân khẩu cần xóa.
     * @param array $reasonIn Thông tin lý do xóa (loại lý do, địa chỉ chuyển đi, ngày xóa).
     * @return void
     * @throws DomainException Khi là thành viên cuối cùng, là chủ hộ hoặc lý do không hợp lệ.
     */
    public function xoaNhanKhau(int $id, array $reasonIn): void
    {
        $nk = $this->nk->find($id, $this->ap);
        if (!$nk) {
            throw new DomainException('Không tìm thấy nhân khẩu.');
        }
        $ho = $this->hoOrFail((int)$nk['ho_gia_dinh_id']);
        $r = $this->cleanReason($reasonIn);
        $con = $this->ho->countActiveMembers((int)$ho['id']);
        if ($con <= 1) {
            throw new DomainException('Đây là nhân khẩu cuối cùng của hộ. Hãy dùng chức năng "Xóa hộ".');
        }
        if ((int)$ho['chu_ho_id'] === $id) {
            throw new DomainException('Không thể xóa chủ hộ. Hãy đổi chủ hộ sang người khác trước (sửa người đó, mối quan hệ = "Chủ hộ").');
        }
        $this->tx(function () use ($id, $nk, $ho, $r) {
            $this->nk->softDelete($id, $this->userId, $r, false);
            $this->ghiGiam($id, (int)$ho['id'], $r, false);
            $this->audit->log('nhan_khau', 'xoa', $nk['ho_ten'], $r['ly_do'] . ' - hộ ' . $ho['ma_ho']);
        });
    }

    /**
     * Ghi bản ghi biến động giảm dân cư cho một nhân khẩu.
     *
     * @param int   $nkId  ID nhân khẩu bị xóa.
     * @param int   $hoId  ID hộ gia đình liên quan.
     * @param array $r     Mảng lý do xóa đã làm sạch từ cleanReason().
     * @param bool  $xoaHo True nếu xóa theo cả hộ, false nếu xóa lẻ một nhân khẩu.
     * @return void
     */
    private function ghiGiam(int $nkId, int $hoId, array $r, bool $xoaHo): void
    {
        $this->bd->ghi('giam', $nkId, $hoId, $this->ap, $this->userId, [
            'ly_do' => $r['ly_do'], 'sau' => $r['dia_chi_chuyen_di'], 'ngay' => $r['ngay_xoa'],
            'xoa_ho' => $xoaHo, 'loai_ly_do' => $r['loai'],
        ]);
    }

    // ---------------- 5. Xóa hộ (xóa toàn bộ nhân khẩu của hộ) ----------------

    /**
     * Xóa mềm toàn bộ hộ gia đình cùng tất cả nhân khẩu còn lại trong hộ, ghi biến động giảm từng người.
     *
     * @param int   $hoId     ID hộ cần xóa.
     * @param array $reasonIn Thông tin lý do xóa hộ.
     * @return int Số lượng nhân khẩu đã được xóa cùng hộ.
     * @throws DomainException Khi hộ không tồn tại trong ấp hoặc lý do xóa không hợp lệ.
     */
    public function xoaHo(int $hoId, array $reasonIn): int
    {
        $ho = $this->hoOrFail($hoId);
        $r = $this->cleanReason($reasonIn);
        return $this->tx(function () use ($ho, $r) {
            $members = $this->nk->byHo((int)$ho['id']);
            // Xóa mềm và ghi biến động giảm cho từng nhân khẩu trước khi xóa mềm bản ghi hộ
            foreach ($members as $m) {
                $this->nk->softDelete((int)$m['id'], $this->userId, $r, true);
                $this->ghiGiam((int)$m['id'], (int)$ho['id'], $r, true);
            }
            $this->ho->softDelete((int)$ho['id'], $this->userId, $r);
            $this->audit->log('nhan_khau', 'xoa', 'Hộ ' . $ho['ma_ho'],
                $r['ly_do'] . ' - ' . count($members) . ' nhân khẩu');
            return count($members);
        });
    }

    // ---------------- 6. Sửa thông tin biến động giảm ----------------

    /**
     * Cập nhật lại lý do, địa chỉ chuyển đi và ngày xóa của một bản ghi biến động giảm.
     * Đồng bộ cập nhật thông tin xóa trên bảng nhân khẩu tương ứng (nếu có) trong cùng transaction.
     *
     * @param int   $bdId     ID bản ghi biến động giảm.
     * @param array $reasonIn Thông tin lý do mới.
     * @return void
     * @throws DomainException Khi không tìm thấy bản ghi biến động giảm thuộc ấp hoặc lý do sai.
     */
    public function suaBienDongGiam(int $bdId, array $reasonIn): void
    {
        $bd = $this->bd->findGiam($bdId, $this->ap);
        if (!$bd) {
            throw new DomainException('Không tìm thấy bản ghi biến động giảm.');
        }
        $r = $this->cleanReason($reasonIn);
        $this->tx(function () use ($bdId, $bd, $r) {
            $this->bd->updateGiam($bdId, $r);
            // Giữ đồng bộ thông tin xóa lưu trên bản ghi nhân khẩu đã soft-delete
            if (!empty($bd['nhan_khau_id'])) {
                $this->nk->updateDeleteInfo((int)$bd['nhan_khau_id'], $r);
            }
            $ten = $bd['ho_ten'] ?: ('Biến động #' . $bdId);
            $dc = AddressHelper::format($r['dia_chi_chuyen_di']);
            $this->audit->log('nhan_khau', 'sua', $ten,
                'Sửa biến động giảm: ' . $r['ly_do'] . ($dc !== '' ? " ($dc)" : ''));
        });
    }
}
