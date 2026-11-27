<?php
// ============================================================
// classes/Helpers/CsvExporter.php - Xuất báo cáo CSV tương thích Excel
// Vai trò  : Stream trực tiếp file CSV có UTF-8 BOM về trình duyệt cho các
//            chức năng xuất danh sách nhân khẩu, hộ gia đình, kinh doanh, biến động.
// Phụ thuộc: Không (dùng hàm chuẩn PHP)
// Bảo mật  : Làm sạch tên file (chống header injection) và trung hòa công thức
//            Excel (chống lỗ hổng CSV/Formula Injection).
// ============================================================

/**
 * Lớp tiện ích tĩnh xuất dữ liệu dạng CSV tải xuống trực tiếp,
 * tối ưu hiển thị tiếng Việt có dấu và mã định danh dài trên Microsoft Excel.
 */
final class CsvExporter
{
    /**
     * Gửi HTTP header tải file và ghi luồng CSV trực tiếp ra php://output rồi dừng script.
     *
     * @param string   $filename Tên file gợi ý khi tải về (vd: nhan_khau_ap1_2026-11-27.csv)
     * @param string[] $headers  Mảng tiêu đề các cột ở dòng đầu tiên
     * @param iterable $rows     Tập các dòng dữ liệu (hỗ trợ cả array lẫn Generator tiết kiệm RAM)
     */
    public static function download(string $filename, array $headers, iterable $rows): void
    {
        // Thay mọi ký tự lạ trong tên file bằng '_' để tránh lỗi tên file/Header Injection
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        // Tắt cache trình duyệt vì file báo cáo chứa dữ liệu dân cư nhạy cảm và thay đổi liên tục
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // Ghi 3 byte UTF-8 BOM để Microsoft Excel nhận diện đúng bảng mã tiếng Việt có dấu
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            // Quét chống CSV Formula Injection cho từng ô trước khi xuất
            fputcsv($out, array_map([self::class, 'sanitizeCell'], $row));
        }
        fclose($out);
        exit;
    }

    /**
     * Ép Excel hiểu giá trị là chuỗi văn bản bằng cách chèn ký tự tab ("\t") phía trước.
     * Dùng cho CCCD, số điện thoại, mã số thuế để không bị mất số 0 đầu hoặc đổi sang dạng 7.92E+11.
     *
     * @param string|null $val Chuỗi số định danh cần bảo toàn nguyên trạng
     * @return string Chuỗi rỗng hoặc chuỗi đã thêm tiền tố tab
     */
    public static function text(?string $val): string
    {
        $v = trim((string)$val);
        return $v === '' ? '' : "\t" . $v;
    }

    /**
     * Chống tấn công CSV Injection (Excel Formula Injection):
     * Nếu ô bắt đầu bằng '=', '+', '-', '@' thì thêm dấu nháy đơn "'" phía trước
     * để Excel hiển thị như văn bản thường thay vì thực thi công thức.
     *
     * @param mixed $val Giá trị một ô dữ liệu
     * @return string Chuỗi an toàn để ghi vào CSV
     */
    private static function sanitizeCell($val): string
    {
        $s = (string)($val ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true)) {
            return "'" . $s;
        }
        return $s;
    }
}
