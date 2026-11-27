<?php
// ============================================================
// classes/Repositories/LichSuRepository.php - Truy vấn bảng lich_su (nhật ký thao tác)
// Vai trò  : Tầng Repository ghi nhận và tra cứu nhật ký hoạt động (audit log) theo loại
//            nghiệp vụ và danh sách cán bộ thuộc cùng ấp. Được gọi bởi AuditLogger và LichSuService.
// Phụ thuộc: BaseRepository (helper PDO), AuditLogger (hằng số whitelist HANH_DONG).
// ============================================================

/**
 * Repository thao tác với bảng `lich_su` (lưu vết thêm/sửa/xóa dữ liệu của cán bộ).
 * Bảng `lich_su` không lưu trực tiếp cột `ap`, nên việc phân quyền theo ấp khi tra cứu
 * được thực hiện bằng cách lọc theo danh sách `user_id` của các cán bộ thuộc ấp đó.
 */
class LichSuRepository extends BaseRepository
{
    /**
     * Ghi một dòng nhật ký thao tác mới vào bảng `lich_su`.
     *
     * @param int|null $userId   ID người thực hiện (null nếu là tác vụ hệ thống hoặc chưa đăng nhập)
     * @param string   $loai     Phân hệ nghiệp vụ (vd: 'nhan_khau', 'kinh_doanh', 'lich_trinh', ...)
     * @param string   $hanhDong Loại hành động (vd: 'them', 'sua', 'xoa')
     * @param string   $doiTuong Tên/mã đối tượng bị tác động (tự cắt tối đa 200 ký tự UTF-8 tránh tràn cột)
     * @param string   $chiTiet  Mô tả chi tiết thay đổi
     * @param string   $ip       Địa chỉ IP client thực hiện thao tác
     * @return void
     */
    public function insert(?int $userId, string $loai, string $hanhDong, string $doiTuong, string $chiTiet, string $ip): void
    {
        // Dùng mb_substr (hỗ trợ tiếng Việt đa byte) giới hạn 200 ký tự khớp độ dài cột doi_tuong trong DB
        $this->run(
            'INSERT INTO lich_su (user_id, loai, hanh_dong, doi_tuong, chi_tiet, ip_address) VALUES (?,?,?,?,?,?)',
            [$userId, $loai, $hanhDong, mb_substr($doiTuong, 0, 200), $chiTiet, $ip]
        );
    }

    /**
     * Tìm kiếm và phân trang nhật ký theo loại nghiệp vụ, giới hạn trong danh sách cán bộ cùng ấp.
     *
     * @param string $loai    Loại nhật ký cần xem
     * @param int[]  $userIds Danh sách ID cán bộ thuộc ấp hiện tại (để cô lập dữ liệu theo ấp)
     * @param array  $f       Bộ lọc tùy chọn: ['ngay' => 'Y-m-d', 'q' => 'từ khóa', 'hanh_dong' => 'them|sua|xoa']
     * @param int    $page    Trang hiện tại (bắt đầu từ 1)
     * @param int    $limit   Số dòng tối đa mỗi trang
     * @return array{rows: array, total: int} Danh sách nhật ký (kèm ho_ten, chuc_vu) và tổng số bản ghi
     */
    public function search(string $loai, array $userIds, array $f, int $page, int $limit): array
    {
        // Trả về rỗng ngay nếu ấp chưa có cán bộ nào để tránh sinh câu SQL lỗi cú pháp `IN ()`
        if (!$userIds) {
            return ['rows' => [], 'total' => 0];
        }

        // Tạo chuỗi placeholder `?,?,...` đúng bằng số lượng userIds để bind an toàn qua prepared statement
        $where = ['ls.loai=?', 'ls.user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')'];
        $params = array_merge([$loai], $userIds);

        // Lọc chính xác theo ngày (so sánh phần DATE của cột datetime ngay_thao_tac)
        if (!empty($f['ngay'])) {
            $where[] = 'DATE(ls.ngay_thao_tac)=?';
            $params[] = $f['ngay'];
        }

        // Tìm từ khóa trong cả tên đối tượng lẫn nội dung chi tiết thay đổi
        if (($f['q'] ?? '') !== '') {
            $where[] = '(ls.doi_tuong LIKE ? OR ls.chi_tiet LIKE ?)';
            array_push($params, '%' . $f['q'] . '%', '%' . $f['q'] . '%');
        }

        // Chỉ áp dụng bộ lọc hành động nếu nằm trong danh sách cho phép AuditLogger::HANH_DONG
        if (!empty($f['hanh_dong']) && in_array($f['hanh_dong'], AuditLogger::HANH_DONG, true)) {
            $where[] = 'ls.hanh_dong=?';
            $params[] = $f['hanh_dong'];
        }

        $w = implode(' AND ', $where);
        $total = (int)$this->scalar("SELECT COUNT(*) FROM lich_su ls WHERE $w", $params);

        // Dùng LEFT JOIN users để vẫn giữ được dòng nhật ký ngay cả khi tài khoản người tạo đã bị xóa
        $rows = $this->all(
            "SELECT ls.*, u.ho_ten, u.chuc_vu FROM lich_su ls LEFT JOIN users u ON ls.user_id=u.id
             WHERE $w ORDER BY ls.ngay_thao_tac DESC LIMIT " . (int)$limit . ' OFFSET ' . self::offset($page, $limit),
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }
}
