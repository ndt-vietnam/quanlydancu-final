<?php
// ============================================================
// classes/Controllers/LichTrinhController.php - API Lịch trình Cán bộ
// Vai trò : Xử lý các yêu cầu AJAX/JSON cho phân hệ lịch công tác/trực hàng ngày
//           của cán bộ trong ấp (được gọi bởi endpoint api/lich_trinh.php).
// Phụ thuộc: ApiController, Auth, LichTrinhService, Request
// Luồng chính: Xác thực cán bộ thuộc ấp -> đối chiếu route (xem/thêm/sửa/xóa/ds cán bộ)
//              -> ủy quyền LichTrinhService -> trả JSON chuẩn qua ok().
// ============================================================

/**
 * Controller API quản lý lịch trình công tác theo ngày trong phạm vi ấp hiện tại.
 */
class LichTrinhController extends ApiController
{
    /** @var LichTrinhService Service xử lý nghiệp vụ lịch trình cán bộ. */
    private LichTrinhService $service;

    /**
     * Xác thực tài khoản cán bộ đã đăng nhập và có ấp quản lý, rồi khởi tạo Service.
     *
     * @return void
     * @throws UnauthorizedException Khi chưa đăng nhập hoặc không có ấp quản lý.
     */
    protected function authorize(): void
    {
        if (!Auth::is(Auth::ROLE_CAN_BO) || !Auth::ap()) {
            throw new UnauthorizedException('Chưa đăng nhập.');
        }
        $this->service = new LichTrinhService($this->pdo, Auth::ap(), Auth::id());
    }

    /**
     * Khai báo bảng định tuyến action => [HTTP method, tên method xử lý].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    protected function routes(): array
    {
        return [
            'list'   => ['GET',  'list'],   // Danh sách lịch trình của ấp theo ngày
            'get'    => ['GET',  'get'],    // Chi tiết 1 lịch trình để mở form sửa
            'can_bo' => ['GET',  'canBo'],  // Danh sách cán bộ hoạt động của ấp (đổ dropdown)
            'add'    => ['POST', 'add'],    // Thêm mới lịch trình (JSON body)
            'edit'   => ['POST', 'edit'],   // Cập nhật lịch trình (JSON body)
            'delete' => ['POST', 'delete'], // Xóa lịch trình theo ID
        ];
    }

    // ---------------- Các hành động API ----------------

    /**
     * Lấy danh sách lịch trình của ấp theo ngày `ngay` (mặc định là ngày hiện tại).
     *
     * @return array Phản hồi JSON chứa danh sách lịch trình trong ngày.
     */
    protected function list(): array
    {
        $ngay = $this->request->queryString('ngay', date('Y-m-d'));
        return $this->ok($this->service->listByDate($ngay));
    }

    /**
     * Lấy chi tiết một bản ghi lịch trình theo tham số query `id`.
     *
     * @return array Phản hồi JSON chứa dữ liệu lịch trình.
     */
    protected function get(): array
    {
        return $this->ok($this->service->get($this->request->queryInt('id')));
    }

    /**
     * Trả về danh sách cán bộ đang hoạt động trong ấp để chọn người phụ trách lịch.
     *
     * @return array Phản hồi JSON chứa danh sách cán bộ.
     */
    protected function canBo(): array
    {
        return $this->ok($this->service->activeCanBo());
    }

    /**
     * Thêm mới lịch trình công tác từ dữ liệu JSON gửi lên.
     *
     * @return array Phản hồi JSON chứa ID lịch trình vừa tạo.
     */
    protected function add(): array
    {
        $id = $this->service->create($this->request->json());
        return $this->ok(['id' => $id], 'Thêm lịch trình thành công!');
    }

    /**
     * Cập nhật lịch trình công tác theo `id` trong JSON body.
     *
     * @return array Phản hồi JSON xác nhận cập nhật thành công.
     */
    protected function edit(): array
    {
        $data = $this->request->json();
        $this->service->update((int)($data['id'] ?? 0), $data);
        return $this->ok([], 'Cập nhật thành công!');
    }

    /**
     * Xóa một lịch trình theo `id` gửi lên.
     *
     * @return array Phản hồi JSON xác nhận đã xóa lịch trình.
     */
    protected function delete(): array
    {
        $this->service->delete((int)$this->request->input('id', 0));
        return $this->ok([], 'Đã xóa lịch trình.');
    }
}
