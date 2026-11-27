<?php
// ============================================================
// classes/Core/Response.php - Chuẩn hóa phản hồi HTTP về trình duyệt
// Vai trò  : Cung cấp điểm xuất duy nhất cho phản hồi JSON của các API
//            và chuyển hướng (redirect) cho các trang PHP.
// Phụ thuộc: Không
// ============================================================

/**
 * Lớp tiện ích tĩnh gửi phản hồi HTTP và kết thúc thực thi script ngay lập tức
 * (tránh vô tình in thêm nội dung HTML/warning phía sau JSON hoặc header Location).
 */
final class Response
{
    /**
     * Trả JSON theo cấu trúc thống nhất toàn hệ thống: { success, message, data }.
     * Dùng JSON_UNESCAPED_UNICODE để giữ nguyên tiếng Việt có dấu dễ debug.
     *
     * @param bool   $success Trạng thái thành công hay thất bại
     * @param string $message Thông báo hiển thị cho người dùng (nếu có)
     * @param mixed  $data    Dữ liệu nghiệp vụ đính kèm
     * @param int    $status  Mã trạng thái HTTP (200, 400, 401, 500...)
     */
    public static function json(bool $success, string $message = '', $data = [], int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $success, 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Gửi header HTTP 302 chuyển hướng trình duyệt sang URL khác rồi dừng script.
     *
     * @param string $url Đường dẫn đích (tương đối hoặc tuyệt đối)
     */
    public static function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }
}
