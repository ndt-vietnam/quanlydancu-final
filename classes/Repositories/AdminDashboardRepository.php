<?php
// ============================================================
// classes/Repositories/AdminDashboardRepository.php - Thống kê toàn xã cho Admin
// Vai trò : Truy vấn và tổng hợp số liệu dân cư, biến động nhân khẩu,
//           cơ sở kinh doanh, cán bộ và nhật ký thao tác trên toàn xã
//           (gộp tất cả các ấp) phục vụ trang Dashboard của quản trị viên.
// Phụ thuộc: BaseRepository, PDO.
// Luồng chính: Lấy danh sách năm -> Lấy danh sách ấp có dữ liệu -> Gom số
//              liệu từng ấp -> Cộng dồn toàn xã -> Biểu đồ 12 tháng & log.
// ============================================================

/**
 * Repository chuyên phục vụ Dashboard quản trị toàn xã (vai trò Admin).
 *
 * Khác với các Repository cấp ấp (luôn lọc theo 1 ấp cụ thể), lớp này
 * tổng hợp dữ liệu xuyên suốt mọi ấp để Admin theo dõi bức tranh chung.
 */
class AdminDashboardRepository extends BaseRepository
{
    // ---------------- Danh sách năm & ấp có dữ liệu ----------------

    /**
     * Lấy danh sách các năm có phát sinh biến động nhân khẩu (sắp xếp giảm dần).
     *
     * Luôn chèn năm hiện tại vào đầu danh sách nếu chưa có dữ liệu trong năm nay,
     * giúp bộ lọc năm trên giao diện luôn có sẵn tùy chọn mặc định.
     *
     * @return int[] Mảng các năm (ví dụ: [2026, 2025, 2024]).
     */
    public function cacNam(): array
    {
        $rows = $this->all('SELECT DISTINCT YEAR(ngay_bien_dong) AS y FROM bien_dong_nhan_khau ORDER BY y DESC');
        $ys = array_map('intval', array_column($rows, 'y'));
        $now = (int)date('Y');
        if (!in_array($now, $ys, true)) {
            array_unshift($ys, $now);
        }
        return $ys;
    }

    /**
     * Lấy danh sách các số hiệu ấp đang có dữ liệu trong toàn hệ thống.
     *
     * Hợp (UNION) từ 5 bảng chính (cán bộ, hộ, nhân khẩu, kinh doanh, biến động)
     * để không bỏ sót ấp nào dù ấp đó mới chỉ có tài khoản cán bộ hoặc một loại
     * dữ liệu duy nhất. Chỉ lấy số hiệu ấp > 0 và sắp xếp tăng dần.
     *
     * @return int[] Danh sách số hiệu ấp tăng dần (ví dụ: [1, 2, 3, ...]).
     */
    private function allAps(): array
    {
        $rows = $this->all(
            "SELECT DISTINCT ap FROM (
                SELECT ap_quan_ly AS ap FROM users WHERE role='can_bo' AND ap_quan_ly IS NOT NULL
                UNION SELECT ap FROM ho_gia_dinh WHERE ap IS NOT NULL
                UNION SELECT ap FROM nhan_khau WHERE ap IS NOT NULL
                UNION SELECT ap FROM co_so_kinh_doanh WHERE ap IS NOT NULL
                UNION SELECT ap FROM bien_dong_nhan_khau WHERE ap IS NOT NULL
            ) t WHERE ap > 0 ORDER BY ap ASC"
        );
        return array_map('intval', array_column($rows, 'ap'));
    }

    // ---------------- Tổng hợp số liệu theo từng ấp & toàn xã ----------------

    /**
     * Tổng hợp toàn bộ chỉ số quản lý theo từng ấp trong năm chỉ định.
     *
     * Thay vì viết một câu JOIN lớn giữa 5 bảng (dễ gây nhân bản dòng khi COUNT),
     * hàm khởi tạo khung số liệu bằng 0 cho từng ấp rồi chạy 5 truy vấn GROUP BY
     * độc lập và điền vào mảng kết quả theo mã ấp.
     *
     * @param int $nam Năm cần thống kê biến động tăng/giảm nhân khẩu.
     * @return array Danh sách bản ghi số liệu từng ấp (so_ho, so_nk, thuong_tru,
     *               tam_tru_kb, nk_tang, nk_giam, so_kd, kd_hoat_dong, so_can_bo).
     */
    public function byAp(int $nam): array
    {
        // Bước 1: Khởi tạo khung số liệu mặc định bằng 0 cho mọi ấp hiện có
        $aps = $this->allAps();
        $map = [];
        foreach ($aps as $ap) {
            $map[$ap] = [
                'ap'           => $ap,
                'so_ho'        => 0,
                'so_nk'        => 0,
                'thuong_tru'   => 0,
                'tam_tru_kb'   => 0,
                'nk_tang'      => 0,
                'nk_giam'      => 0,
                'so_kd'        => 0,
                'kd_hoat_dong' => 0,
                'so_can_bo'    => 0,
            ];
        }

        // Bước 2: Đếm số hộ gia đình đang hoạt động (trang_thai = 1, bỏ qua hộ đã xóa mềm)
        foreach ($this->all('SELECT ap, COUNT(*) AS c FROM ho_gia_dinh WHERE trang_thai=1 GROUP BY ap') as $r) {
            $a = (int)$r['ap'];
            if (isset($map[$a])) {
                $map[$a]['so_ho'] = (int)$r['c'];
            }
        }

        // Bước 3: Đếm tổng nhân khẩu đang quản lý, tách theo thường trú và tạm trú/khai báo
        foreach ($this->all(
            "SELECT ap, COUNT(*) AS c,
                    COALESCE(SUM(loai_cu_tru='thuong_tru'),0) AS tt,
                    COALESCE(SUM(loai_cu_tru IN ('tam_tru','khai_bao')),0) AS tk
             FROM nhan_khau WHERE trang_thai=1 GROUP BY ap"
        ) as $r) {
            $a = (int)$r['ap'];
            if (isset($map[$a])) {
                $map[$a]['so_nk']      = (int)$r['c'];
                $map[$a]['thuong_tru'] = (int)$r['tt'];
                $map[$a]['tam_tru_kb'] = (int)$r['tk'];
            }
        }

        // Bước 4: Đếm lượt biến động tăng và giảm nhân khẩu trong năm $nam
        foreach ($this->all(
            "SELECT ap,
                    COALESCE(SUM(loai_bien_dong='tang'),0) AS tang,
                    COALESCE(SUM(loai_bien_dong='giam'),0) AS giam
             FROM bien_dong_nhan_khau WHERE YEAR(ngay_bien_dong)=? GROUP BY ap",
            [$nam]
        ) as $r) {
            $a = (int)$r['ap'];
            if (isset($map[$a])) {
                $map[$a]['nk_tang'] = (int)$r['tang'];
                $map[$a]['nk_giam'] = (int)$r['giam'];
            }
        }

        // Bước 5: Đếm tổng cơ sở kinh doanh và số cơ sở đang hoạt động tại mỗi ấp
        foreach ($this->all(
            "SELECT ap, COUNT(*) AS c, COALESCE(SUM(trang_thai='dang_hoat_dong'),0) AS hd
             FROM co_so_kinh_doanh GROUP BY ap"
        ) as $r) {
            $a = (int)$r['ap'];
            if (isset($map[$a])) {
                $map[$a]['so_kd']        = (int)$r['c'];
                $map[$a]['kd_hoat_dong'] = (int)$r['hd'];
            }
        }

        // Bước 6: Đếm số tài khoản cán bộ ấp đang kích hoạt (trang_thai = 1)
        foreach ($this->all(
            "SELECT ap_quan_ly AS ap, COUNT(*) AS c FROM users WHERE role='can_bo' AND trang_thai=1 GROUP BY ap_quan_ly"
        ) as $r) {
            $a = (int)$r['ap'];
            if (isset($map[$a])) {
                $map[$a]['so_can_bo'] = (int)$r['c'];
            }
        }

        // Đánh lại chỉ số mảng tuần tự (0, 1, 2...) để tiện duyệt trên view/JSON
        return array_values($map);
    }

    /**
     * Cộng gộp số liệu toàn xã từ mảng kết quả theo từng ấp.
     *
     * Tính trực tiếp trên PHP thay vì truy vấn lại CSDL để đảm bảo tổng toàn xã
     * luôn khớp tuyệt đối với bảng chi tiết từng ấp và giảm tải truy vấn.
     *
     * @param array $byAp Mảng kết quả trả về từ phương thức byAp().
     * @return array Mảng tổng hợp toàn xã kèm khóa 'so_ap' (tổng số ấp).
     */
    public function summaryFromAps(array $byAp): array
    {
        $sum = [
            'so_ap'        => count($byAp),
            'so_ho'        => 0,
            'so_nk'        => 0,
            'thuong_tru'   => 0,
            'tam_tru_kb'   => 0,
            'nk_tang'      => 0,
            'nk_giam'      => 0,
            'so_kd'        => 0,
            'kd_hoat_dong' => 0,
            'so_can_bo'    => 0,
        ];
        foreach ($byAp as $row) {
            foreach (['so_ho', 'so_nk', 'thuong_tru', 'tam_tru_kb', 'nk_tang', 'nk_giam', 'so_kd', 'kd_hoat_dong', 'so_can_bo'] as $k) {
                $sum[$k] += (int)$row[$k];
            }
        }
        return $sum;
    }

    // ---------------- Biểu đồ biến động & nhật ký hệ thống ----------------

    /**
     * Thống kê biến động tăng/giảm nhân khẩu toàn xã theo 12 tháng của năm $nam.
     *
     * Luôn khởi tạo đủ 12 khóa (1..12) với giá trị 0 để biểu đồ cột/đường hiển thị
     * liên tục ngay cả ở những tháng không có biến động.
     *
     * @param int $nam Năm cần thống kê.
     * @return array Mảng kết hợp chỉ số 1..12, mỗi phần tử gồm ['tang' => int, 'giam' => int].
     */
    public function bienDongTheoThang(int $nam): array
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $out[$m] = ['tang' => 0, 'giam' => 0];
        }
        $rows = $this->all(
            "SELECT MONTH(ngay_bien_dong) AS m,
                    COALESCE(SUM(loai_bien_dong='tang'),0) AS tang,
                    COALESCE(SUM(loai_bien_dong='giam'),0) AS giam
             FROM bien_dong_nhan_khau WHERE YEAR(ngay_bien_dong)=? GROUP BY m",
            [$nam]
        );
        foreach ($rows as $r) {
            $m = (int)$r['m'];
            if (isset($out[$m])) {
                $out[$m] = ['tang' => (int)$r['tang'], 'giam' => (int)$r['giam']];
            }
        }
        return $out;
    }

    /**
     * Lấy danh sách nhật ký thao tác gần đây nhất trên toàn xã.
     *
     * Dùng LEFT JOIN với bảng users để vẫn giữ nguyên dòng lịch sử kể cả khi
     * tài khoản thực hiện thao tác đã bị xóa. Ép kiểu (int)$limit để an toàn SQL.
     *
     * @param int $limit Số dòng nhật ký tối đa cần lấy (mặc định 15).
     * @return array Danh sách bản ghi lịch sử kèm họ tên, chức vụ, ấp quản lý của người thao tác.
     */
    public function recentLogs(int $limit = 15): array
    {
        return $this->all(
            "SELECT ls.*, u.ho_ten, u.chuc_vu, u.ap_quan_ly
             FROM lich_su ls
             LEFT JOIN users u ON ls.user_id=u.id
             ORDER BY ls.ngay_thao_tac DESC
             LIMIT " . (int)$limit
        );
    }
}
