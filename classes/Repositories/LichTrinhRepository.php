<?php
// ============================================================
// classes/Repositories/LichTrinhRepository.php - Truy vấn bảng lich_trinh
// Vai trò  : Tầng Repository quản lý lịch công tác theo ngày của cán bộ trong ấp.
//            Được gọi bởi LichTrinhService.
// Phụ thuộc: BaseRepository (helper PDO), bảng `users` (JOIN để xác định ấp phụ trách).
// Lưu ý    : Lịch trình thuộc ấp nào được xác định gián tiếp qua cán bộ phụ trách (users.ap_quan_ly).
// ============================================================

/**
 * Repository thao tác với bảng `lich_trinh`.
 * Các truy vấn đọc đều JOIN với bảng `users` để lọc theo `u.ap_quan_ly` (cô lập dữ liệu giữa các ấp)
 * và lấy kèm thông tin hiển thị của cán bộ (`ho_ten`, `chuc_vu`).
 */
class LichTrinhRepository extends BaseRepository
{
    /**
     * Danh sách trạng thái lịch trình hợp lệ (dùng để whitelist khi validate ở LichTrinhService):
     * - lam_viec    : Làm việc tại cơ quan / địa bàn
     * - hop         : Tham dự cuộc họp
     * - di_cong_tac : Đi công tác ngoài ấp
     * - nghi        : Nghỉ phép / vắng mặt
     */
    public const TRANG_THAI = ['lam_viec', 'hop', 'di_cong_tac', 'nghi'];

    // ---------------- Truy vấn theo ngày & chi tiết ----------------

    /**
     * Lấy toàn bộ lịch trình của các cán bộ thuộc một ấp trong ngày chỉ định, sắp xếp theo giờ bắt đầu.
     *
     * @param int    $ap   Mã ấp cần xem lịch
     * @param string $ngay Ngày cần tra cứu (định dạng 'Y-m-d')
     * @return array Danh sách bản ghi lịch trình kèm `ho_ten`, `chuc_vu` của cán bộ
     */
    public function listByDate(int $ap, string $ngay): array
    {
        return $this->all(
            'SELECT lt.*, u.ho_ten, u.chuc_vu FROM lich_trinh lt JOIN users u ON lt.user_id=u.id
             WHERE u.ap_quan_ly=? AND lt.ngay=? ORDER BY lt.tu_gio ASC',
            [$ap, $ngay]
        );
    }

    /**
     * Thống kê số lượng lịch trình theo từng trạng thái trong ngày của một ấp.
     *
     * @param int    $ap   Mã ấp cần thống kê
     * @param string $ngay Ngày cần thống kê (định dạng 'Y-m-d')
     * @return array<string, int> Mảng kết hợp dạng ['hop' => 2, 'lam_viec' => 3, ...]
     */
    public function statsByDate(int $ap, string $ngay): array
    {
        $rows = $this->all(
            'SELECT lt.trang_thai, COUNT(*) AS cnt FROM lich_trinh lt JOIN users u ON lt.user_id=u.id
             WHERE u.ap_quan_ly=? AND lt.ngay=? GROUP BY lt.trang_thai',
            [$ap, $ngay]
        );
        // Chuyển kết quả dạng bảng thành map [trang_thai => (int)so_luong] cho tầng Service/UI dễ tra cứu
        return array_map('intval', array_column($rows, 'cnt', 'trang_thai'));
    }

    /**
     * Tìm một lịch trình theo ID trong phạm vi ấp.
     *
     * @param int $id ID lịch trình
     * @param int $ap Mã ấp (kiểm tra qua u.ap_quan_ly để chống truy cập chéo sang ấp khác)
     * @return array|null Bản ghi lịch trình kèm tên/chức vụ cán bộ hoặc null nếu không hợp lệ
     */
    public function find(int $id, int $ap): ?array
    {
        return $this->one(
            'SELECT lt.*, u.ho_ten, u.chuc_vu FROM lich_trinh lt JOIN users u ON lt.user_id=u.id
             WHERE lt.id=? AND u.ap_quan_ly=?',
            [$id, $ap]
        );
    }

    // ---------------- Ghi dữ liệu (CRUD) ----------------

    /**
     * Tạo mới một bản ghi lịch trình.
     * Quyền sở hữu theo ấp của `$d['user_id']` đã được LichTrinhService kiểm tra trước khi gọi hàm này.
     *
     * @param int   $userTao ID cán bộ tạo lịch (lưu vết kiểm toán `user_tao`)
     * @param array $d       Dữ liệu lịch trình: user_id, ngay, trang_thai, hoat_dong, tu_gio, den_gio, dia_diem, ghi_chu
     * @return int ID lịch trình vừa tạo
     */
    public function create(int $userTao, array $d): int
    {
        $this->run(
            'INSERT INTO lich_trinh (user_id, ngay, trang_thai, hoat_dong, tu_gio, den_gio, dia_diem, ghi_chu, user_tao)
             VALUES (?,?,?,?,?,?,?,?,?)',
            [$d['user_id'], $d['ngay'], $d['trang_thai'], $d['hoat_dong'], $d['tu_gio'], $d['den_gio'], $d['dia_diem'], $d['ghi_chu'], $userTao]
        );
        return $this->insertId();
    }

    /**
     * Cập nhật nội dung một lịch trình theo ID.
     * Tầng Service phải gọi find($id, $ap) trước để đảm bảo bản ghi thuộc đúng ấp hiện tại.
     *
     * @param int   $id ID lịch trình cần sửa
     * @param array $d  Dữ liệu mới đã qua kiểm tra hợp lệ
     * @return void
     */
    public function update(int $id, array $d): void
    {
        $this->run(
            'UPDATE lich_trinh SET user_id=?, ngay=?, trang_thai=?, hoat_dong=?, tu_gio=?, den_gio=?, dia_diem=?, ghi_chu=? WHERE id=?',
            [$d['user_id'], $d['ngay'], $d['trang_thai'], $d['hoat_dong'], $d['tu_gio'], $d['den_gio'], $d['dia_diem'], $d['ghi_chu'], $id]
        );
    }

    /**
     * Xóa vĩnh viễn một lịch trình theo ID.
     * Tầng Service phải kiểm tra bản ghi thuộc đúng ấp qua find($id, $ap) trước khi xóa.
     *
     * @param int $id ID lịch trình cần xóa
     * @return void
     */
    public function delete(int $id): void
    {
        $this->run('DELETE FROM lich_trinh WHERE id=?', [$id]);
    }
}
