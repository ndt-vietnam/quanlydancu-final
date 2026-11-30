<?php
// ============================================================
// classes/Services/AuthService.php - Nghiệp vụ xác thực tài khoản
// Vai trò : Xử lý đăng nhập (theo vai trò), đăng xuất và đổi mật khẩu cán bộ;
//           được gọi bởi AuthController.
// Phụ thuộc: PDO, UserRepository, Auth
// Luồng chính: Kiểm tra thông tin đầu vào -> đối chiếu CSDL & trạng thái tài khoản
//              -> khởi tạo/hủy session hoặc cập nhật mật khẩu băm.
// ============================================================

/**
 * Service đảm trách toàn bộ quy tắc xác thực đăng nhập, đăng xuất và đổi mật khẩu.
 */
class AuthService
{
    /** @var UserRepository Repository truy vấn bảng tài khoản người dùng. */
    private UserRepository $users;

    /**
     * Khởi tạo AuthService với kết nối CSDL.
     *
     * @param PDO $pdo Kết nối PDO đang hoạt động.
     */
    public function __construct(PDO $pdo)
    {
        $this->users = new UserRepository($pdo);
    }

    // ---------------- Đăng nhập & Đăng xuất ----------------

    /**
     * Xác thực đăng nhập theo vai trò ('can_bo' hoặc 'admin') và khởi tạo phiên làm việc.
     *
     * @param string $username Tên đăng nhập người dùng nhập vào.
     * @param string $password Mật khẩu thô người dùng nhập vào.
     * @param string $role     Vai trò bắt buộc khớp (Auth::ROLE_CAN_BO | Auth::ROLE_ADMIN).
     * @return array Bản ghi người dùng đã xác thực thành công.
     * @throws DomainException Khi thiếu thông tin, sai mật khẩu hoặc tài khoản bị khóa.
     */
    public function attempt(string $username, string $password, string $role): array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            throw new DomainException('Vui lòng nhập đầy đủ thông tin.');
        }

        // Tìm tài khoản khớp cả username lẫn vai trò để tách biệt cổng đăng nhập Admin và Cán bộ
        $user = $this->users->findByUsername($username, $role);
        // Hỗ trợ cả mật khẩu băm (password_verify) lẫn mật khẩu thuần cũ (tương thích dữ liệu seed)
        $valid = $user && ($password === $user['password'] || password_verify($password, $user['password']));
        if (!$valid) {
            throw new DomainException(
                $role === Auth::ROLE_ADMIN
                    ? 'Tên đăng nhập hoặc mật khẩu Admin không đúng.'
                    : 'Tên đăng nhập hoặc mật khẩu không đúng.'
            );
        }

        // Chặn đăng nhập nếu tài khoản đã bị Admin vô hiệu hóa (trang_thai = 0)
        if ((int)$user['trang_thai'] === 0) {
            throw new DomainException(
                $role === Auth::ROLE_ADMIN
                    ? 'Tài khoản Admin đã bị vô hiệu hóa.'
                    : 'Tài khoản đã bị khóa. Liên hệ Admin để được hỗ trợ.'
            );
        }

        Auth::login($user);
        return $user;
    }

    /**
     * Đăng xuất và xóa sạch dữ liệu phiên đăng nhập hiện tại.
     *
     * @return void
     */
    public function logout(): void
    {
        Auth::logout();
    }

    // ---------------- Đổi mật khẩu ----------------

    /**
     * Đổi mật khẩu cho cán bộ ấp đang đăng nhập, lưu dưới dạng chuỗi băm an toàn.
     *
     * @param int    $userId          ID tài khoản cán bộ đang đăng nhập.
     * @param string $oldPassword     Mật khẩu hiện tại để xác minh chủ tài khoản.
     * @param string $newPassword     Mật khẩu mới cần đặt.
     * @param string $confirmPassword Nhập lại mật khẩu mới để tránh gõ nhầm.
     * @return void
     * @throws DomainException Khi dữ liệu không hợp lệ, sai mật khẩu cũ hoặc sai vai trò.
     */
    public function changePassword(int $userId, string $oldPassword, string $newPassword, string $confirmPassword): void
    {
        if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
            throw new DomainException('Vui lòng nhập đầy đủ mật khẩu cũ, mật khẩu mới và xác nhận mật khẩu mới.');
        }
        if ($newPassword !== $confirmPassword) {
            throw new DomainException('Nhập lại mật khẩu mới không khớp.');
        }
        if (strlen($newPassword) < 3) {
            throw new DomainException('Mật khẩu mới phải có ít nhất 3 ký tự.');
        }

        // Cho phép đổi mật khẩu cho cả tài khoản cán bộ ấp và tài khoản Admin đang đăng nhập
        $user = $this->users->findById($userId);
        if (!$user || !in_array($user['role'], [Auth::ROLE_CAN_BO, Auth::ROLE_ADMIN], true)) {
            throw new DomainException('Không tìm thấy tài khoản.');
        }

        // Xác minh mật khẩu cũ (hỗ trợ cả bản thuần cũ và bản đã băm)
        $validOld = ($oldPassword === $user['password'] || password_verify($oldPassword, $user['password']));
        if (!$validOld) {
            throw new DomainException('Mật khẩu cũ không đúng.');
        }

        if ($newPassword === $oldPassword) {
            throw new DomainException('Mật khẩu mới không được trùng với mật khẩu cũ.');
        }

        // Luôn băm mật khẩu mới bằng thuật toán mặc định của PHP (bcrypt/argon2) trước khi lưu
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $this->users->updatePassword($userId, $hash);
    }
}
