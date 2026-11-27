<?php
// ============================================================
// classes/Controllers/AdminController.php - API Quản lý tài khoản Cán bộ (Admin)
// Vai trò : Tiếp nhận và điều phối các yêu cầu AJAX/JSON từ giao diện quản trị
//           tài khoản cán bộ ấp (được gọi bởi endpoint api/admin_users.php).
// Phụ thuộc: ApiController, Auth, UserService, Request
// Luồng chính: Xác thực quyền ROLE_ADMIN -> đối chiếu route (action + HTTP method)
//              -> trích xuất tham số -> gọi UserService -> trả JSON chuẩn qua ok().
// ============================================================

/**
 * Controller API quản lý tài khoản cán bộ ấp, chỉ cho phép tài khoản Admin truy cập.
 */
class AdminController extends ApiController
{
    /** @var UserService Service xử lý nghiệp vụ tài khoản cán bộ. */
    private UserService $service;

    /**
     * Kiểm tra phiên đăng nhập phải có vai trò Admin và khởi tạo UserService.
     *
     * @return void
     * @throws UnauthorizedException Khi chưa đăng nhập hoặc không phải Admin.
     */
    protected function authorize(): void
    {
        $this->requireRole(Auth::ROLE_ADMIN, 'Không có quyền truy cập.');
        $this->service = new UserService($this->pdo, Auth::id());
    }

    /**
     * Khai báo bảng định tuyến action => [HTTP method, tên method xử lý].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    protected function routes(): array
    {
        return [
            'list'   => ['GET',  'list'],   // Liệt kê & lọc danh sách cán bộ có phân trang
            'get'    => ['GET',  'get'],    // Lấy chi tiết 1 tài khoản để điền form sửa
            'add'    => ['POST', 'add'],    // Tạo mới tài khoản cán bộ (JSON body)
            'edit'   => ['POST', 'edit'],   // Cập nhật thông tin/mật khẩu tài khoản (JSON body)
            'toggle' => ['POST', 'toggle'], // Khóa hoặc mở khóa tài khoản cán bộ
        ];
    }

    // ---------------- Các hành động API ----------------

    /**
     * Lấy danh sách tài khoản cán bộ theo từ khóa, mã ấp (tùy chọn) và số trang.
     *
     * @return array Phản hồi JSON chứa danh sách và thông tin phân trang.
     */
    protected function list(): array
    {
        // Giữ null khi không truyền tham số 'ap' để phân biệt với lọc theo 1 ấp cụ thể
        $apRaw = $this->request->queryString('ap');
        $ap = $apRaw !== '' ? (int)$apRaw : null;
        $data = $this->service->list(
            $this->request->queryString('q'),
            $ap,
            max(1, $this->request->queryInt('page', 1))
        );
        return $this->ok($data);
    }

    /**
     * Lấy thông tin chi tiết một tài khoản cán bộ theo tham số query `id`.
     *
     * @return array Phản hồi JSON chứa bản ghi tài khoản.
     */
    protected function get(): array
    {
        return $this->ok($this->service->get($this->request->queryInt('id')));
    }

    /**
     * Tạo mới tài khoản cán bộ từ payload JSON.
     *
     * @return array Phản hồi JSON chứa ID tài khoản vừa tạo.
     */
    protected function add(): array
    {
        $id = $this->service->create($this->request->json());
        return $this->ok(['id' => $id], 'Tạo tài khoản thành công!');
    }

    /**
     * Cập nhật thông tin tài khoản cán bộ theo `id` trong payload JSON.
     *
     * @return array Phản hồi JSON xác nhận cập nhật thành công.
     */
    protected function edit(): array
    {
        $data = $this->request->json();
        $this->service->update((int)($data['id'] ?? 0), $data);
        return $this->ok([], 'Cập nhật tài khoản thành công!');
    }

    /**
     * Đảo trạng thái khóa/mở khóa cho tài khoản cán bộ theo `id` gửi lên.
     *
     * @return array Phản hồi JSON trả về trạng thái mới (1 = mở, 0 = khóa).
     */
    protected function toggle(): array
    {
        $new = $this->service->toggle((int)$this->request->input('id', 0));
        return $this->ok(['trang_thai' => $new], $new ? 'Đã mở khóa tài khoản.' : 'Đã khóa tài khoản.');
    }
}
