<?php
// ============================================================
// api/export.php - Xuất báo cáo Excel (CSV UTF-8 BOM) theo bộ lọc hiện tại
// Vai trò : Endpoint tải file; các trang danh sách/dashboard trỏ link vào đây kèm bộ lọc hiện hành.
// Phụ thuộc: includes/bootstrap.php, Auth, Request, Database, Format, CsvExporter (ghi CSV + BOM),
//           AdminDashboardRepository, HoRepository, NhanKhauRepository, BienDongRepository,
//           KinhDoanhRepository, BienDongKinhDoanhRepository.
// Luồng chính:
//   1) Đọc ?type; nếu 'admin_tonghop' -> kiểm tra Admin, xuất báo cáo toàn xã rồi kết thúc.
//   2) Các loại còn lại bắt buộc là cán bộ ấp đã đăng nhập; dữ liệu CHỈ thuộc ấp của cán bộ ($ap).
//   3) switch($type): dựng $headers + $rows rồi CsvExporter::download() (gửi file và dừng).
//   4) Loại không hợp lệ -> HTTP 400.
// Các loại hỗ trợ (?type=...):
//   - nhankhau     : Hộ & Nhân khẩu (mỗi dòng 1 nhân khẩu kèm thông tin hộ)
//   - biendong_nk  : Biến động Nhân khẩu giảm
//   - biendong_nk_tang : Biến động Nhân khẩu tăng
//   - admin_tonghop: Báo cáo tổng hợp toàn xã (chỉ Admin)
//   - kinhdoanh    : Cơ sở Kinh doanh (theo tab co_dk / khong_dk + bộ lọc)
//   - biendong_kd  : Biến động Kinh doanh
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

$pdo  = Database::connection();   // Kết nối PDO dùng chung (các repository dùng prepared statement)
$req  = new Request();
$type = $req->queryString('type'); // Loại báo cáo cần xuất
$date = date('Y-m-d');             // Hậu tố ngày trong tên file tải về

// ---------------- Báo cáo tổng hợp toàn xã (Admin) ----------------
// Báo cáo tổng hợp toàn xã dành riêng cho Admin cấp xã
if ($type === 'admin_tonghop') {
    if (!Auth::is(Auth::ROLE_ADMIN)) {
        http_response_code(401);
        exit('Chưa đăng nhập tài khoản Admin.');
    }
    $nam  = $req->queryInt('nam', (int)date('Y'));
    $repo = new AdminDashboardRepository($pdo);
    $byAp = $repo->byAp($nam);
    $sum  = $repo->summaryFromAps($byAp);

    // Tiêu đề cột CSV (thứ tự khớp 10 cột với mỗi dòng $rows)
    $headers = [
        'Ấp', 'Số hộ', 'Tổng nhân khẩu', 'Thường trú', 'Tạm trú / Khai báo',
        "Nhân khẩu tăng ($nam)", "Nhân khẩu giảm ($nam)",
        'Tổng cơ sở KD', 'Cơ sở KD hoạt động', 'Cán bộ hoạt động',
    ];
    $rows = [];
    foreach ($byAp as $r) {
        $rows[] = [
            'Ấp ' . (int)$r['ap'],
            $r['so_ho'],
            $r['so_nk'],
            $r['thuong_tru'],
            $r['tam_tru_kb'],
            $r['nk_tang'],
            $r['nk_giam'],
            $r['so_kd'],
            $r['kd_hoat_dong'],
            $r['so_can_bo'],
        ];
    }
    $rows[] = [
        'Tổng cộng toàn xã',
        $sum['so_ho'],
        $sum['so_nk'],
        $sum['thuong_tru'],
        $sum['tam_tru_kb'],
        $sum['nk_tang'],
        $sum['nk_giam'],
        $sum['so_kd'],
        $sum['kd_hoat_dong'],
        $sum['so_can_bo'],
    ];
    CsvExporter::download("bao_cao_tong_hop_toan_xa_{$nam}_{$date}.csv", $headers, $rows);
}

if (!Auth::is(Auth::ROLE_CAN_BO) || !Auth::ap()) {
    http_response_code(401);
    exit('Chưa đăng nhập tài khoản cán bộ.');
}

$ap = Auth::ap();

const MAX_EXPORT = 100000;
$cuTruMap = ['thuong_tru' => 'Thường trú', 'tam_tru' => 'Tạm trú', 'khai_bao' => 'Khai báo'];

switch ($type) {
    case 'nhankhau':
        $hoRepo   = new HoRepository($pdo);
        $nkRepo   = new NhanKhauRepository($pdo);
        $hoFilter = $req->queryWithPrefix('ho_');
        $nkFilter = $req->queryWithPrefix('nk_');
        $hasNk    = NhanKhauRepository::buildFilter($nkFilter)[0] !== '';
        $res      = $hoRepo->listing($ap, $hoFilter, $nkFilter, 1, MAX_EXPORT);

        $headers = [
            'STT hộ', 'Tên chủ hộ', 'Địa chỉ hộ', 'Ngày lập hộ',
            'Họ tên nhân khẩu', 'Giới tính', 'Ngày sinh', 'Tuổi',
            'Số CCCD', 'Quan hệ với chủ hộ', 'Số điện thoại',
            'Từ đâu đến', 'Ngày chuyển đến', 'Loại cư trú', 'Địa chỉ thường trú',
        ];
        $rows = [];
        foreach ($res['rows'] as $ho) {
            $diaChiHo = trim($ho['dia_chi'] . ', Ấp ' . $ap . ', ' . ($ho['xa'] ?? '') . ', ' . ($ho['tinh'] ?? ''), ', ');
            $members  = $nkRepo->byHo((int)$ho['id'], $hasNk ? $nkFilter : null);
            foreach ($members as $m) {
                $rows[] = [
                    $ho['ma_ho'] ?? '',
                    $ho['ten_chu_ho'] ?? '',
                    $diaChiHo,
                    Format::date($ho['ngay_lap_ho'] ?? ''),
                    $m['ho_ten'] ?? '',
                    ($m['gioi_tinh'] ?? '') === 'Nu' ? 'Nữ' : 'Nam',
                    Format::date($m['ngay_sinh'] ?? ''),
                    $m['tuoi'] ?? '',
                    CsvExporter::text($m['so_cccd'] ?? ''),
                    $m['quan_he_chu_ho'] ?? '',
                    CsvExporter::text($m['so_dien_thoai'] ?? ''),
                    $m['tu_dau_den_text'] ?? '',
                    Format::date($m['ngay_chuyen_den'] ?? ''),
                    $cuTruMap[$m['loai_cu_tru'] ?? ''] ?? ($m['loai_cu_tru'] ?? ''),
                    ($m['loai_cu_tru'] ?? '') !== 'thuong_tru' ? ($m['thuong_tru_text'] ?? '') : '',
                ];
            }
        }
        CsvExporter::download("nhan_khau_ap{$ap}_{$date}.csv", $headers, $rows);
        break;

    case 'biendong_nk_tang':
        $repo   = new BienDongRepository($pdo);
        $filter = [
            'nam'         => $req->queryInt('nam', (int)date('Y')),
            'thang'       => $req->queryInt('thang', 0),
            'nguon'       => $req->queryString('nguon'),
            'loai_cu_tru' => $req->queryString('loai_cu_tru'),
        ];
        $ds = $repo->danhSachTang($ap, $filter, 1, MAX_EXPORT);

        $headers = [
            'Ngày tăng', 'Họ tên', 'Giới tính', 'Ngày sinh', 'Số CCCD',
            'STT hộ', 'Chủ hộ', 'Nguồn tăng', 'Từ đâu đến', 'Loại cư trú', 'Hình thức',
        ];
        $rows = [];
        foreach ($ds['rows'] as $r) {
            $nk = $r['nguon_key'] ?? '';
            $ct = $r['loai_cu_tru'] ?? '';
            $rows[] = [
                Format::date($r['ngay_bien_dong'] ?? ''),
                $r['ho_ten'] ?? '',
                ($r['gioi_tinh'] ?? '') === 'Nu' ? 'Nữ' : 'Nam',
                Format::date($r['ngay_sinh'] ?? ''),
                CsvExporter::text($r['so_cccd'] ?? ''),
                $r['ma_ho'] ?? '',
                $r['chu_ho_ten'] ?? '',
                BienDongRepository::NGUON_TANG[$nk] ?? $nk,
                $r['dia_chi_truoc_text'] ?? '',
                BienDongRepository::LOAI_CU_TRU[$ct] ?? $ct,
                $r['ly_do'] ?? '',
            ];
        }
        CsvExporter::download("bien_dong_nhan_khau_tang_ap{$ap}_{$date}.csv", $headers, $rows);
        break;

    case 'biendong_nk':
        $repo   = new BienDongRepository($pdo);
        $filter = [
            'nam'        => $req->queryInt('nam', (int)date('Y')),
            'thang'      => $req->queryInt('thang', 0),
            'loai_ly_do' => $req->queryString('ly_do'),
            'pham_vi'    => $req->queryString('pham_vi'),
        ];
        $ds = $repo->danhSachGiam($ap, $filter, 1, MAX_EXPORT);

        $headers = [
            'Ngày xóa', 'Họ tên', 'Giới tính', 'Ngày sinh', 'Số CCCD',
            'STT hộ', 'Chủ hộ', 'Lý do', 'Địa chỉ chuyển đi', 'Phạm vi',
        ];
        $rows = [];
        foreach ($ds['rows'] as $r) {
            $rows[] = [
                Format::date($r['ngay_bien_dong'] ?? ''),
                $r['ho_ten'] ?? '',
                ($r['gioi_tinh'] ?? '') === 'Nu' ? 'Nữ' : 'Nam',
                Format::date($r['ngay_sinh'] ?? ''),
                CsvExporter::text($r['so_cccd'] ?? ''),
                $r['ma_ho'] ?? '',
                $r['chu_ho_ten'] ?? '',
                $r['ly_do'] ?? '',
                $r['dia_chi_sau_text'] ?? '',
                !empty($r['xoa_ho']) ? 'Xóa hộ' : 'Xóa lẻ',
            ];
        }
        CsvExporter::download("bien_dong_nhan_khau_ap{$ap}_{$date}.csv", $headers, $rows);
        break;

    case 'kinhdoanh':
        $repo      = new KinhDoanhRepository($pdo);
        $loai      = $req->queryString('loai', 'co_dk');
        $trangThai = $req->queryString('trang_thai');
        $q         = $req->queryString('q');
        $ds        = $repo->list($ap, $loai, $trangThai, $q, 1, MAX_EXPORT);

        $loaiHinhMap  = BienDongKinhDoanhRepository::LOAI_HINH;
        $trangThaiMap = [
            'dang_hoat_dong' => 'Đang hoạt động',
            'tam_ngung'      => 'Tạm ngưng',
            'cham_dut'       => 'Chấm dứt',
        ];

        if ($loai === 'khong_dk') {
            $headers = [
                'STT', 'Tên cơ sở', 'Trạng thái', 'Tổng lao động',
                'Ngành nghề', 'Chủ cơ sở', 'Số CCCD chủ', 'Số điện thoại', 'Địa chỉ tại ấp',
            ];
            $rows = [];
            foreach ($ds['rows'] as $i => $r) {
                $rows[] = [
                    $i + 1,
                    $r['ten_co_so'] ?? '',
                    $trangThaiMap[$r['trang_thai'] ?? ''] ?? ($r['trang_thai'] ?? ''),
                    $r['tong_lao_dong'] ?? 0,
                    $r['nganh_nghe'] ?? '',
                    $r['chu_co_so'] ?? '',
                    CsvExporter::text($r['so_cccd_chu'] ?? ''),
                    CsvExporter::text($r['so_dien_thoai'] ?? ''),
                    $r['dia_chi_tai_ap'] ?? '',
                ];
            }
            CsvExporter::download("kinh_doanh_khong_dk_ap{$ap}_{$date}.csv", $headers, $rows);
        } else {
            $headers = [
                'STT', 'Mã HKD', 'Mã số thuế', 'Loại hình', 'Tên cơ sở', 'Trạng thái',
                'Tổng lao động', 'Ngành nghề', 'Chủ cơ sở', 'Số CCCD chủ', 'Số điện thoại', 'Địa chỉ tại ấp',
            ];
            $rows = [];
            foreach ($ds['rows'] as $i => $r) {
                $rows[] = [
                    $i + 1,
                    CsvExporter::text($r['ma_hkd'] ?? ''),
                    CsvExporter::text($r['ma_so_thue'] ?? ''),
                    $loaiHinhMap[$r['loai_hinh'] ?? ''] ?? ($r['loai_hinh'] ?? ''),
                    $r['ten_co_so'] ?? '',
                    $trangThaiMap[$r['trang_thai'] ?? ''] ?? ($r['trang_thai'] ?? ''),
                    $r['tong_lao_dong'] ?? 0,
                    $r['nganh_nghe'] ?? '',
                    $r['chu_co_so'] ?? '',
                    CsvExporter::text($r['so_cccd_chu'] ?? ''),
                    CsvExporter::text($r['so_dien_thoai'] ?? ''),
                    $r['dia_chi_tai_ap'] ?? '',
                ];
            }
            CsvExporter::download("kinh_doanh_co_dk_ap{$ap}_{$date}.csv", $headers, $rows);
        }
        break;

    case 'biendong_kd':
        $repo   = new BienDongKinhDoanhRepository($pdo);
        $filter = [
            'nam'            => $req->queryInt('nam', (int)date('Y')),
            'thang'          => $req->queryInt('thang', 0),
            'loai_bien_dong' => $req->queryString('loai_bien_dong'),
            'loai_hinh'      => $req->queryString('loai_hinh'),
        ];
        $ds = $repo->danhSach($ap, $filter, 1, MAX_EXPORT);

        $headers = [
            'Ngày biến động', 'Tên cơ sở', 'Chủ cơ sở', 'Loại hình',
            'Ngành nghề', 'Địa chỉ tại ấp', 'Loại biến động', 'Ghi chú / Lý do',
        ];
        $rows = [];
        foreach ($ds['rows'] as $r) {
            $lbd = $r['loai_bien_dong'] ?? '';
            $lh  = $r['loai_hinh'] ?? '';
            $rows[] = [
                Format::date($r['ngay_bien_dong'] ?? ''),
                $r['ten_co_so'] ?? '',
                $r['chu_co_so'] ?? '',
                BienDongKinhDoanhRepository::LOAI_HINH[$lh] ?? $lh,
                $r['nganh_nghe'] ?? '',
                $r['dia_chi_tai_ap'] ?? '',
                BienDongKinhDoanhRepository::LOAI_BIEN_DONG[$lbd] ?? $lbd,
                $r['ly_do'] ?? '',
            ];
        }
        CsvExporter::download("bien_dong_kinh_doanh_ap{$ap}_{$date}.csv", $headers, $rows);
        break;

    default:
        http_response_code(400);
        exit('Loại báo cáo không hợp lệ.');
}
