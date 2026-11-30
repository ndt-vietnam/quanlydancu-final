<?php
// ============================================================
// classes/Controllers/AuthController.php - API tài khoản đang đăng nhập
// Vai trò : Xử lý các yêu cầu liên quan đến phiên tài khoản cán bộ (hiện tại là
//           đổi mật khẩu từ modal/trang cá nhân); gọi bởi endpoint api/auth.php.
// Phụ thuộc: ApiController, Auth, AuthService, Request
// Luồng chính: Xác thực vai trò ROLE_CAN_BO -> nhận body mật khẩu cũ/mới
//              -> ủy quyền AuthService::changePassword() -> trả JSON kết quả.
// ============================================================

/**
 * Controller API phục vụ thao tác bảo mật tài khoản của cán bộ đang đăng nhập.
 */
class AuthController extends ApiController
{
    /** @var AuthService Service xử lý xác thực và đổi mật khẩu. */
    private AuthService $service;

    /**
     * Khởi tạo Controller và tạo sẵn AuthService dùng chung kết nối PDO.
     *
     * @param PDO          $pdo     Kết nối PDO đang hoạt động.
     * @param Request|null $request Đối tượng Request (tùy chọn, phục vụ test).
     */
    public function __construct(PDO $pdo, ?Request $request = null)
    {
        parent::__construct($pdo, $request);
        $this->service = new AuthService($pdo);
    }

    /**
     * Chỉ cho phép tài khoản đã đăng nhập (Cán bộ ấp hoặc Admin) gọi các API của Controller này.
     *
     * @return void
     * @throws UnauthorizedException Khi chưa đăng nhập hoặc vai trò không hợp lệ.
     */
    protected function authorize(): void
    {
        if (!Auth::is(Auth::ROLE_CAN_BO) && !Auth::is(Auth::ROLE_ADMIN)) {
            throw new UnauthorizedException('Chưa đăng nhập.');
        }
    }

    /**
     * Khai báo bảng định tuyến action => [HTTP method, tên method xử lý].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    protected function routes(): array
    {
        return [
            'change_password' => ['POST', 'changePassword'], // Đổi mật khẩu cán bộ đang đăng nhập
        ];
    }

    // ---------------- Các hành động API ----------------

    /**
     * Tiếp nhận mật khẩu cũ, mật khẩu mới và xác nhận để đổi mật khẩu cho chính cán bộ hiện tại.
     * Luôn lấy userId từ session (Auth::id()) thay vì client gửi lên để chống đổi mật khẩu hộ.
     *
     * @return array Phản hồi JSON xác nhận đổi mật khẩu thành công.
     */
    protected function changePassword(): array
    {
        $b = $this->request->json();
        $this->service->changePassword(
            (int)Auth::id(),
            (string)($b['old_password'] ?? ''),
            (string)($b['new_password'] ?? ''),
            (string)($b['confirm_password'] ?? '')
        );
        return $this->ok([], 'Đổi mật khẩu thành công.');
    }
}
