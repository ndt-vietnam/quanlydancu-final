<?php
// ============================================================
// classes/Helpers/AddressHelper.php - Chuẩn hóa, xác thực & hiển thị địa chỉ
// Vai trò  : Chuyển đổi giữa dữ liệu địa chỉ từ form (mảng có phân loại)
//            và chuỗi JSON lưu trong CSDL (cột nơi đến, nơi đi, địa chỉ hộ...),
//            đồng thời tương thích ngược với dữ liệu văn bản thuần cũ.
// Phụ thuộc: DomainException (chuẩn PHP)
// Cấu trúc JSON hỗ trợ:
//   - {"loai":"sinh"}                                                (trẻ mới sinh)
//   - {"loai":"trong_nuoc","chi_tiet":"..","xa":"..","tinh":".."}    (địa chỉ trong nước)
//   - {"loai":"nuoc_ngoai","quoc_gia":"..","chi_tiet":".."}          (địa chỉ nước ngoài)
// ============================================================

/**
 * Lớp tiện ích xử lý nghiệp vụ địa chỉ 3 loại (sinh, trong nước, nước ngoài).
 * Dùng chung ở các Service nhân khẩu / biến động và khi đổ dữ liệu ra giao diện.
 */
class AddressHelper
{
    /** Tên xã/phường mặc định gợi ý trên form nhập địa chỉ trong nước */
    public const DEFAULT_XA   = 'Xã Bà Điểm';

    /** Tên tỉnh/thành phố mặc định gợi ý trên form nhập địa chỉ trong nước */
    public const DEFAULT_TINH = 'Thành phố Hồ Chí Minh';

    /**
     * Kiểm tra hợp lệ dữ liệu địa chỉ từ form và mã hóa thành chuỗi JSON chuẩn.
     *
     * @param mixed  $in        Mảng địa chỉ gửi từ client (phải có khóa 'loai')
     * @param bool   $allowSinh Cho phép loại 'sinh' hay không (chỉ đúng với biến động nơi đến là mới sinh)
     * @param string $label     Tên trường tiếng Việt dùng trong thông báo lỗi (vd: 'Nơi chuyển đến')
     * @param bool   $required  Có bắt buộc nhập địa chỉ hay không
     * @return string|null Chuỗi JSON UTF-8 chuẩn, hoặc null nếu trống và không bắt buộc
     * @throws DomainException Khi thiếu trường bắt buộc hoặc loại địa chỉ không hợp lệ
     */
    public static function normalize($in, bool $allowSinh, string $label, bool $required = true): ?string
    {
        // Bước 1: Kiểm tra trường hợp bỏ trống hoặc không gửi đúng cấu trúc mảng
        if (!is_array($in) || empty($in['loai'])) {
            if ($required) {
                throw new DomainException("Vui lòng nhập $label.");
            }
            return null;
        }
        $loai = (string)$in['loai'];
        // Hàm cục bộ lấy và trim an toàn từng thành phần địa chỉ
        $t = static fn($k) => trim((string)($in[$k] ?? ''));

        // Bước 2: Trường hợp 'sinh' (chỉ hợp lệ ở ngữ cảnh cho phép như đăng ký khai sinh/tăng nhân khẩu)
        if ($loai === 'sinh') {
            if (!$allowSinh) {
                throw new DomainException("$label không hợp lệ.");
            }
            return json_encode(['loai' => 'sinh'], JSON_UNESCAPED_UNICODE);
        }

        // Bước 3: Địa chỉ trong nước — bắt buộc đủ 3 cấp (chi tiết, xã/phường, tỉnh/thành)
        if ($loai === 'trong_nuoc') {
            if ($t('chi_tiet') === '' || $t('xa') === '' || $t('tinh') === '') {
                throw new DomainException("Vui lòng nhập đủ địa chỉ chi tiết, xã/phường, tỉnh/thành phố ($label).");
            }
            return json_encode([
                'loai' => 'trong_nuoc', 'chi_tiet' => $t('chi_tiet'), 'xa' => $t('xa'), 'tinh' => $t('tinh'),
            ], JSON_UNESCAPED_UNICODE);
        }

        // Bước 4: Địa chỉ nước ngoài — bắt buộc chọn quốc gia và nhập địa chỉ chi tiết
        if ($loai === 'nuoc_ngoai') {
            if ($t('quoc_gia') === '' || $t('chi_tiet') === '') {
                throw new DomainException("Vui lòng chọn quốc gia và nhập địa chỉ chi tiết ($label).");
            }
            return json_encode([
                'loai' => 'nuoc_ngoai', 'quoc_gia' => $t('quoc_gia'), 'chi_tiet' => $t('chi_tiet'),
            ], JSON_UNESCAPED_UNICODE);
        }

        // Bước 5: Chặn các giá trị 'loai' lạ không nằm trong 3 loại quy định
        throw new DomainException("$label không hợp lệ.");
    }

    /**
     * Chuyển chuỗi JSON địa chỉ trong CSDL thành chuỗi dễ đọc cho bảng/báo cáo/CSV.
     * Tương thích ngược: nếu dữ liệu cũ lưu dạng text thường (không phải JSON) sẽ trả nguyên văn.
     *
     * @param string|null $json Chuỗi JSON địa chỉ hoặc văn bản cũ
     * @return string Chuỗi địa chỉ hoàn chỉnh để hiển thị
     */
    public static function format(?string $json): string
    {
        if ($json === null || $json === '') {
            return '';
        }
        $a = json_decode($json, true);
        // Nếu không giải mã được JSON hợp lệ có khóa 'loai' -> coi là dữ liệu cũ dạng chuỗi thuần
        if (!is_array($a) || !isset($a['loai'])) {
            return $json;
        }
        switch ($a['loai']) {
            case 'sinh':
                return 'Sinh đẻ';
            case 'trong_nuoc':
                return implode(', ', array_filter([$a['chi_tiet'] ?? '', $a['xa'] ?? '', $a['tinh'] ?? '']));
            case 'nuoc_ngoai':
                return implode(', ', array_filter([$a['chi_tiet'] ?? '', $a['quoc_gia'] ?? '']));
        }
        return '';
    }

    /**
     * Giải mã chuỗi JSON địa chỉ thành mảng có cấu trúc để đổ ngược vào form chỉnh sửa.
     * Nếu gặp dữ liệu cũ dạng chuỗi thuần, tự bọc thành loại 'trong_nuoc' để người dùng sửa tiếp.
     *
     * @param string|null $json Chuỗi địa chỉ lấy từ CSDL
     * @return array|null Mảng địa chỉ hoặc null nếu rỗng
     */
    public static function decode(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }
        $a = json_decode($json, true);
        return (is_array($a) && isset($a['loai'])) ? $a : ['loai' => 'trong_nuoc', 'chi_tiet' => $json, 'xa' => '', 'tinh' => ''];
    }
}
