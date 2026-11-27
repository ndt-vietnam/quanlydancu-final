<?php
// ============================================================
// classes/Controllers/KinhDoanhController.php - API Cơ sở Kinh doanh
// Vai trò : Cung cấp các endpoint AJAX/JSON cho phân hệ quản lý cơ sở kinh doanh
//           của ấp (được gọi bởi endpoint api/kinh_doanh.php).
// Phụ thuộc: ApiController, Auth, KinhDoanhService, Request
// Luồng chính: Kiểm tra cán bộ đã đăng nhập & có mã ấp -> định tuyến action CRUD
//              -> chuyển dữ liệu cho KinhDoanhService -> trả JSON chuẩn qua ok().
// ============================================================

/**
 * Controller API quản lý hộ/cơ sở kinh doanh giới hạn theo ấp của cán bộ đăng nhập.
 */
class KinhDoanhController extends ApiController
{
    /** @var KinhDoanhService Service xử lý nghiệp vụ cơ sở kinh doanh. */
    private KinhDoanhService $service;

    /**
     * Xác thực phiên đăng nhập cán bộ có gắn ấp quản lý, sau đó khởi tạo KinhDoanhService.
     *
     * @return void
     * @throws UnauthorizedException Khi chưa đăng nhập hoặc tài khoản không gắn ấp.
     */
    protected function authorize(): void
    {
        if (!Auth::is(Auth::ROLE_CAN_BO) || !Auth::ap()) {
            throw new UnauthorizedException('Chưa đăng nhập.');
        }
        $this->service = new KinhDoanhService($this->pdo, Auth::ap(), Auth::id());
    }

    /**
     * Khai báo bảng định tuyến action => [HTTP method, tên method xử lý].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    protected function routes(): array
    {
        return [
            'list'   => ['GET',  'list'],   // Danh sách cơ sở kinh doanh có lọc & phân trang
            'get'    => ['GET',  'get'],    // Chi tiết 1 cơ sở để mở modal xem/sửa
            'add'    => ['POST', 'add'],    // Thêm mới cơ sở kinh doanh (JSON body)
            'edit'   => ['POST', 'edit'],   // Cập nhật thông tin/trạng thái cơ sở (JSON body)
            'delete' => ['POST', 'delete'], // Xóa cơ sở khỏi danh sách quản lý
        ];
    }

    // ---------------- Các hành động API ----------------

    /**
     * Lấy danh sách cơ sở kinh doanh thuộc ấp theo loại hình, trạng thái, từ khóa và trang.
     *
     * @return array Phản hồi JSON gồm danh sách bản ghi và thông tin phân trang.
     */
    protected function list(): array
    {
        $data = $this->service->list(
            $this->request->queryString('loai', 'all'),
            $this->request->queryString('trang_thai'),
            $this->request->queryString('q'),
            max(1, $this->request->queryInt('page', 1))
        );
        return $this->ok($data);
    }

    /**
     * Lấy chi tiết một cơ sở kinh doanh theo tham số query `id`.
     *
     * @return array Phản hồi JSON chứa thông tin cơ sở.
     */
    protected function get(): array
    {
        return $this->ok($this->service->get($this->request->queryInt('id')));
    }

    /**
     * Thêm mới cơ sở kinh doanh từ dữ liệu JSON gửi lên.
     *
     * @return array Phản hồi JSON chứa ID cơ sở mới tạo.
     */
    protected function add(): array
    {
        $id = $this->service->create($this->request->json());
        return $this->ok(['id' => $id], 'Thêm cơ sở kinh doanh thành công!');
    }

    /**
     * Cập nhật thông tin cơ sở kinh doanh theo `id` trong JSON body.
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
     * Xóa cơ sở kinh doanh theo `id` gửi lên (hỗ trợ cả JSON body lẫn form POST).
     *
     * @return array Phản hồi JSON xác nhận đã xóa.
     */
    protected function delete(): array
    {
        $this->service->delete((int)$this->request->input('id', 0));
        return $this->ok([], 'Đã xóa cơ sở kinh doanh.');
    }
}
