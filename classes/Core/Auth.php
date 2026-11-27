<?php
// ============================================================
// classes/Core/Auth.php - Quản lý phiên đăng nhập & phân quyền
// Vai trò  : Đóng gói toàn bộ thao tác với $_SESSION, xác định vai trò
//            (admin / cán bộ ấp), phạm vi ấp quản lý và bảo vệ các trang PHP.
// Phụ thuộc: Response, Url
// ============================================================

/**
 * Lớp tiện ích tĩnh quản lý xác thực (Authentication) và phân quyền (Authorization).
 * Mọi kiểm tra phiên đăng nhập và ràng buộc dữ liệu theo ấp đều lấy nguồn từ đây.
 */
final class Auth
{
    /** Vai trò quản trị viên UBND xã (xem tổng quan toàn xã, quản lý tài khoản cán bộ) */
    public const ROLE_ADMIN  = 'admin';

    /** Vai trò cán bộ ấp (chỉ được xem và thao tác dữ liệu thuộc đúng ấp được giao) */
    public const ROLE_CAN_BO = 'can_bo';

    // ---------------- Vòng đời Session ----------------

    /**
     * Khởi động PHP session an toàn nếu chưa được mở (gọi ở includes/bootstrap.php).
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    /**
     * Thiết lập phiên đăng nhập sau khi AuthService xác thực thành công.
     *
     * @param array $user Bản ghi tài khoản từ bảng `tai_khoan`
     */
    public static function login(array $user): void
    {
        // Đổi mới session ID ngay khi đăng nhập để chống tấn công Session Fixation
        session_regenerate_id(true);
        $_SESSION['user_id']  = (int)$user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['ho_ten']   = $user['ho_ten'];
        $_SESSION['chuc_vu']  = $user['chuc_vu'];
        $_SESSION['role']     = $user['role'];
        // Admin quản lý toàn xã nên không gắn với một ấp cụ thể (ap = null)
        $_SESSION['ap']       = $user['role'] === self::ROLE_ADMIN ? null : (int)$user['ap_quan_ly'];
    }

    /**
     * Xóa toàn bộ dữ liệu phiên và hủy session hiện tại khi đăng xuất.
     */
    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    // ---------------- Kiểm tra trạng thái & thông tin phiên ----------------

    /**
     * Kiểm tra người dùng hiện tại đã đăng nhập hay chưa.
     *
     * @return bool True nếu đã có user_id trong session
     */
    public static function check(): bool
    {
        return isset($_SESSION['user_id']);
    }

    /**
     * Kiểm tra người dùng đã đăng nhập và mang đúng vai trò chỉ định.
     *
     * @param string $role Một trong các hằng số ROLE_ADMIN, ROLE_CAN_BO
     * @return bool
     */
    public static function is(string $role): bool
    {
        return self::check() && ($_SESSION['role'] ?? '') === $role;
    }

    /**
     * Lấy ID tài khoản đang đăng nhập.
     *
     * @return int|null ID người dùng hoặc null nếu chưa đăng nhập
     */
    public static function id(): ?int
    {
        return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    }

    /**
     * Lấy số thứ tự ấp mà cán bộ đang quản lý (dùng để cô lập dữ liệu theo ấp).
     *
     * @return int|null Số ấp (1..N) với cán bộ ấp, hoặc null với admin/chưa đăng nhập
     */
    public static function ap(): ?int
    {
        return isset($_SESSION['ap']) ? (int)$_SESSION['ap'] : null;
    }

    /**
     * Gom thông tin người dùng hiện tại thành mảng chuẩn để hiển thị trên giao diện (Layout).
     *
     * @return array{id:?int,username:string,ho_ten:string,chuc_vu:string,ap:?int,role:string}
     */
    public static function user(): array
    {
        return [
            'id'       => self::id(),
            'username' => $_SESSION['username'] ?? '',
            'ho_ten'   => $_SESSION['ho_ten'] ?? '',
            'chuc_vu'  => $_SESSION['chuc_vu'] ?? '',
            'ap'       => self::ap(),
            'role'     => $_SESSION['role'] ?? '',
        ];
    }

    // ---------------- Bảo vệ trang giao diện (Page Guards) ----------------

    /**
     * Chặn truy cập trái phép vào trang nghiệp vụ của Cán bộ ấp.
     * Yêu cầu đúng vai trò ROLE_CAN_BO và phải có ấp quản lý hợp lệ; nếu không sẽ chuyển về trang đăng nhập.
     */
    public static function requireCanBo(): void
    {
        if (!self::is(self::ROLE_CAN_BO) || !self::ap()) {
            Response::redirect(Url::root() . 'index.php');
        }
    }

    /**
     * Chặn truy cập trái phép vào trang quản trị của Admin.
     * Nếu không mang vai trò ROLE_ADMIN sẽ chuyển hướng về trang đăng nhập riêng của admin.
     */
    public static function requireAdmin(): void
    {
        if (!self::is(self::ROLE_ADMIN)) {
            Response::redirect(Url::root() . 'admin_login.php');
        }
    }
}
