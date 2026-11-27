<?php
// ============================================================
// classes/Core/Format.php - Định dạng dữ liệu hiển thị & làm sạch đầu vào
// Vai trò  : Cung cấp các hàm thuần (stateless) để chống XSS khi render HTML,
//            chuẩn hóa chuỗi đầu vào, định dạng ngày/giờ Việt Nam và tạo avatar chữ.
// Phụ thuộc: Không (chỉ dùng hàm chuẩn PHP và ext-mbstring)
// ============================================================

/**
 * Lớp tiện ích tĩnh phục vụ tầng giao diện và xác thực dữ liệu cơ bản.
 */
final class Format
{
    // ---------------- Bảo mật XSS & làm sạch chuỗi ----------------

    /**
     * Escape các ký tự đặc biệt HTML (&, <, >, ", ') khi in dữ liệu ra view.
     * Bắt buộc dùng cho mọi dữ liệu từ CSDL hoặc người dùng để chống XSS.
     *
     * @param mixed $value Giá trị cần hiển thị (chấp nhận null/số/chuỗi)
     * @return string Chuỗi an toàn để chèn vào HTML hoặc thuộc tính thẻ
     */
    public static function e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Cắt khoảng trắng hai đầu và mã hóa ký tự HTML trước khi lưu dữ liệu.
     *
     * @param mixed $value Chuỗi đầu vào từ form/request
     * @return string Chuỗi đã làm sạch
     */
    public static function clean($value): string
    {
        return htmlspecialchars(trim((string)($value ?? '')), ENT_QUOTES, 'UTF-8');
    }

    // ---------------- Định dạng ngày giờ kiểu Việt Nam ----------------

    /**
     * Chuyển chuỗi ngày chuẩn CSDL (YYYY-MM-DD) sang định dạng dd/mm/yyyy.
     *
     * @param string|null $date Chuỗi ngày hoặc null/rỗng
     * @return string Ngày đã định dạng, hoặc '—' nếu không có dữ liệu
     */
    public static function date(?string $date): string
    {
        return $date ? date('d/m/Y', strtotime($date)) : '—';
    }

    /**
     * Chuyển chuỗi ngày giờ CSDL (YYYY-MM-DD HH:MM:SS) sang dd/mm/yyyy HH:MM.
     *
     * @param string|null $dt Chuỗi datetime hoặc null/rỗng
     * @return string Thời gian đã định dạng, hoặc '—' nếu không có dữ liệu
     */
    public static function dateTime(?string $dt): string
    {
        return $dt ? date('d/m/Y H:i', strtotime($dt)) : '—';
    }

    /**
     * Lấy tên thứ trong tuần bằng tiếng Việt từ một chuỗi ngày hợp lệ.
     *
     * @param string $date Chuỗi ngày (ví dụ: '2026-11-27')
     * @return string Tên thứ tiếng Việt (Chủ Nhật, Thứ Hai, ..., Thứ Bảy)
     */
    public static function weekday(string $date): string
    {
        // Bảng ánh xạ tên thứ tiếng Anh do date('l') trả về sang tiếng Việt
        $map = [
            'Sunday' => 'Chủ Nhật', 'Monday' => 'Thứ Hai', 'Tuesday' => 'Thứ Ba', 'Wednesday' => 'Thứ Tư',
            'Thursday' => 'Thứ Năm', 'Friday' => 'Thứ Sáu', 'Saturday' => 'Thứ Bảy',
        ];
        $en = date('l', strtotime($date));
        return $map[$en] ?? $en;
    }

    // ---------------- Tiện ích hiển thị & kiểm tra ngày ----------------

    /**
     * Tạo ký hiệu avatar 2 chữ cái viết hoa từ họ tên tiếng Việt có dấu.
     * Ví dụ: "Nguyễn Văn A" -> "NA"; "Admin" -> "AD".
     *
     * @param string $hoTen Họ tên đầy đủ
     * @return string 2 ký tự viết hoa (xử lý chuẩn UTF-8 bằng mb_*)
     */
    public static function avatar(string $hoTen): string
    {
        // Tách theo 1 hoặc nhiều khoảng trắng Unicode (cờ /u)
        $words = preg_split('/\s+/u', trim($hoTen)) ?: [];
        if (count($words) >= 2) {
            return mb_strtoupper(mb_substr($words[0], 0, 1, 'UTF-8') . mb_substr(end($words), 0, 1, 'UTF-8'), 'UTF-8');
        }
        return mb_strtoupper(mb_substr($hoTen, 0, 2, 'UTF-8'), 'UTF-8');
    }

    /**
     * Kiểm tra chuỗi ngày có đúng định dạng YYYY-MM-DD và tồn tại trên lịch thật hay không.
     *
     * @param string|null $value   Chuỗi ngày cần kiểm tra
     * @param string|null $default Giá trị trả về nếu không hợp lệ
     * @return string|null Ngày hợp lệ hoặc giá trị mặc định
     */
    public static function validDate(?string $value, ?string $default = null): ?string
    {
        $value = trim((string)$value);
        $d = DateTime::createFromFormat('Y-m-d', $value);
        // So sánh ngược lại format('Y-m-d') === $value để loại các ngày sai như 2026-02-31
        // (PHP DateTime tự động cộng dồn ngày thừa thành tháng sau nếu không đối chiếu lại)
        return ($d && $d->format('Y-m-d') === $value) ? $value : $default;
    }
}
