<?php
// ============================================================
// classes/Core/ApiController.php - Lớp nền tảng cho mọi API Controller
// Vai trò  : Chuẩn hóa vòng đời xử lý request API (xác thực quyền,
//            định tuyến theo tham số ?action=, bắt lỗi tập trung và
//            trả JSON đồng nhất cho các lớp con trong classes/Controllers/).
// Phụ thuộc: PDO, Request, Response, Auth, UnauthorizedException
// Luồng chính: authorize() -> khớp route theo action & HTTP method
//            -> gọi method xử lý -> trả JSON hoặc bắt exception tương ứng.
// ============================================================

/**
 * Lớp trừu tượng làm khung mẫu (Template Method) cho các API endpoint.
 * Lớp con chỉ cần khai báo kiểm tra quyền ở authorize() và bảng định tuyến
 * ở routes(); mọi xử lý lỗi nghiệp vụ hay hệ thống đều được gom về handle().
 */
abstract class ApiController
{
    /** @var PDO Kết nối CSDL dùng chung để truyền xuống Service/Repository */
    protected PDO $pdo;

    /** @var Request Đối tượng đọc dữ liệu HTTP request (query, JSON body, method) */
    protected Request $request;

    /**
     * Khởi tạo controller với kết nối CSDL và đối tượng Request.
     *
     * @param PDO          $pdo     Kết nối PDO đang hoạt động
     * @param Request|null $request Cho phép truyền sẵn Request (hoặc tự khởi tạo mặc định)
     */
    public function __construct(PDO $pdo, ?Request $request = null)
    {
        $this->pdo = $pdo;
        $this->request = $request ?? new Request();
    }

    /**
     * Kiểm tra quyền truy cập trước khi chạy bất kỳ action nào.
     * Lớp con phải ném UnauthorizedException nếu phiên/vai trò không hợp lệ.
     *
     * @throws UnauthorizedException Khi chưa đăng nhập hoặc sai vai trò
     */
    abstract protected function authorize(): void;

    /**
     * Khai báo bảng ánh xạ action -> [HTTP method, tên method xử lý].
     * Ví dụ: ['list' => ['GET', 'list'], 'create' => ['POST', 'create']].
     *
     * @return array<string, array{0:string,1:string}>
     */
    abstract protected function routes(): array;

    /**
     * Điểm vào chính điều phối toàn bộ request API và chuẩn hóa mã HTTP trả về.
     */
    public function handle(): void
    {
        try {
            // Bước 1: Luôn kiểm tra phân quyền trước khi đọc hay thực thi action
            $this->authorize();

            // Bước 2: Tra cứu route theo ?action= và đối chiếu đúng HTTP method (GET/POST)
            $action = $this->request->queryString('action');
            $route = $this->routes()[$action] ?? null;
            if (!$route || $route[0] !== $this->request->method()) {
                Response::json(false, 'Yêu cầu không hợp lệ.', [], 400);
            }

            // Bước 3: Thực thi handler của lớp con và đóng gói kết quả thành JSON chuẩn
            $result = $this->{$route[1]}();
            Response::json(true, $result['message'] ?? '', $result['data'] ?? []);
        } catch (UnauthorizedException $e) {
            // 401: Chưa đăng nhập, hết phiên hoặc không đủ quyền vai trò
            Response::json(false, $e->getMessage(), [], 401);
        } catch (DomainException $e) {
            // Lỗi nghiệp vụ/validation (giữ HTTP 200 kèm success=false để frontend hiển thị thông báo)
            Response::json(false, $e->getMessage());
        } catch (Throwable $e) {
            // 500: Lỗi không lường trước (SQL, runtime...) tránh lộ stack trace thô ra client
            Response::json(false, 'Lỗi hệ thống: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Tạo cấu trúc mảng kết quả chuẩn mà handle() sẽ chuyển thành JSON thành công.
     *
     * @param mixed  $data    Dữ liệu trả về cho frontend
     * @param string $message Thông báo ngắn (tùy chọn)
     * @return array{data:mixed,message:string}
     */
    protected function ok($data = [], string $message = ''): array
    {
        return ['data' => $data, 'message' => $message];
    }

    /**
     * Tiện ích kiểm tra nhanh vai trò hiện tại trong authorize() của lớp con.
     *
     * @param string $role    Hằng số vai trò (Auth::ROLE_ADMIN hoặc Auth::ROLE_CAN_BO)
     * @param string $message Thông báo lỗi trả về nếu không đủ quyền
     * @throws UnauthorizedException Khi tài khoản không mang vai trò yêu cầu
     */
    protected function requireRole(string $role, string $message): void
    {
        if (!Auth::is($role)) {
            throw new UnauthorizedException($message);
        }
    }
}
