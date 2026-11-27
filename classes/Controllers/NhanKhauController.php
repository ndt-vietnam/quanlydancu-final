<?php
// ============================================================
// classes/Controllers/NhanKhauController.php - API Hộ gia đình & Nhân khẩu
// Vai trò : Cung cấp toàn bộ endpoint AJAX/JSON cho phân hệ dân cư của ấp:
//           tra cứu/lọc hộ & nhân khẩu, gợi ý STT hộ, thêm/sửa/xóa nhân khẩu,
//           lập hộ, tách hộ, xóa hộ và sửa biến động giảm (gọi từ api/nhan_khau.php).
// Phụ thuộc: ApiController, Auth, NhanKhauService, NhanKhauRepository, Request
// Luồng chính: Xác thực cán bộ & gắn mã ấp -> định tuyến theo action -> đọc tham số
//              query/JSON -> gọi NhanKhauService (hoặc Repository cho truy vấn đọc) -> trả JSON.
// ============================================================

/**
 * Controller API cho phân hệ quản lý Hộ gia đình, Nhân khẩu và Biến động dân cư.
 */
class NhanKhauController extends ApiController
{
    /** @var NhanKhauService Service xử lý nghiệp vụ hộ & nhân khẩu. */
    private NhanKhauService $service;

    /** @var int Mã ấp quản lý của cán bộ đang đăng nhập (dùng cô lập dữ liệu). */
    private int $ap;

    /**
     * Xác thực cán bộ đang đăng nhập và có ấp quản lý, sau đó khởi tạo NhanKhauService.
     *
     * @return void
     * @throws UnauthorizedException Khi phiên hết hạn hoặc tài khoản không gắn ấp.
     */
    protected function authorize(): void
    {
        if (!Auth::is(Auth::ROLE_CAN_BO) || !Auth::ap()) {
            throw new UnauthorizedException('Phiên đăng nhập đã hết hạn hoặc tài khoản không có ấp quản lý.');
        }
        $this->ap = Auth::ap();
        $this->service = new NhanKhauService($this->pdo, $this->ap, Auth::id());
    }

    /**
     * Khai báo bảng định tuyến action => [HTTP method, tên method xử lý].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    protected function routes(): array
    {
        return [
            'search_ho'     => ['GET',  'searchHo'],    // Tìm nhanh hộ theo mã/chủ hộ/địa chỉ (autocomplete)
            'next_ma_ho'    => ['GET',  'nextMaHo'],    // Gợi ý STT hộ tiếp theo trong ấp
            'list'          => ['GET',  'list'],        // Danh sách hộ phân trang, hỗ trợ lọc sâu nhân khẩu
            'ho_detail'     => ['GET',  'hoDetail'],    // Chi tiết 1 hộ kèm toàn bộ danh sách thành viên
            'them_nk'       => ['POST', 'themNk'],      // Thêm nhân khẩu vào hộ có sẵn
            'tao_ho'        => ['POST', 'taoHo'],       // Lập hộ mới kèm danh sách nhân khẩu
            'tach_ho'       => ['POST', 'tachHo'],      // Tách một số nhân khẩu sang hộ mới
            'sua_ho'        => ['POST', 'suaHo'],       // Sửa thông tin chung của hộ
            'sua_nk'        => ['POST', 'suaNk'],       // Sửa thông tin nhân khẩu (và đổi chủ hộ nếu có)
            'xoa_nk'        => ['POST', 'xoaNk'],       // Xóa mềm nhân khẩu kèm lý do biến động giảm
            'xoa_ho'        => ['POST', 'xoaHo'],       // Xóa mềm toàn bộ hộ và mọi nhân khẩu trong hộ
            'sua_bien_dong' => ['POST', 'suaBienDong'], // Chỉnh sửa lý do/địa chỉ/ngày của biến động giảm
        ];
    }

    // ---------------- Nhóm API truy vấn đọc (GET) ----------------

    /**
     * Tìm kiếm nhanh hộ gia đình trong ấp theo từ khóa `q` (trả rỗng nếu chưa nhập).
     *
     * @return array Phản hồi JSON chứa danh sách hộ phù hợp.
     */
    protected function searchHo(): array
    {
        $q = $this->request->queryString('q');
        return $this->ok($q === '' ? [] : $this->service->hoRepo()->search($this->ap, $q), 'OK');
    }

    /**
     * Gợi ý mã/STT hộ kế tiếp chưa được sử dụng trong ấp khi mở form tạo hộ hoặc tách hộ.
     *
     * @return array Phản hồi JSON chứa khóa `ma_ho`.
     */
    protected function nextMaHo(): array
    {
        return $this->ok(['ma_ho' => $this->service->hoRepo()->nextMaHo($this->ap)], 'OK');
    }

    /**
     * Lấy danh sách hộ gia đình có phân trang, hỗ trợ tách biệt bộ lọc cấp hộ (`ho_*`)
     * và bộ lọc cấp nhân khẩu (`nk_*`). Tự động mở rộng danh sách thành viên khi có lọc nhân khẩu
     * hoặc khi client yêu cầu `expand=1`.
     *
     * @return array Phản hồi JSON gồm rows, total, page, pages và cờ expanded.
     */
    protected function list(): array
    {
        $page     = max(1, $this->request->queryInt('page', 1));
        $limit    = 20;
        // Tách riêng tham số query có tiền tố ho_ và nk_ để truyền cho truy vấn lọc
        $hoFilter = $this->request->queryWithPrefix('ho_');
        $nkFilter = $this->request->queryWithPrefix('nk_');
        $res      = $this->service->hoRepo()->listing($this->ap, $hoFilter, $nkFilter, $page, $limit);
        // Nếu người dùng lọc theo tiêu chí nhân khẩu thì tự động kèm danh sách thành viên khớp bộ lọc
        $hasNk    = NhanKhauRepository::buildFilter($nkFilter)[0] !== '';
        $expand   = (bool)$this->request->query('expand') || $hasNk;
        if ($expand) {
            foreach ($res['rows'] as &$row) {
                $row['members'] = $this->service->nkRepo()->byHo((int)$row['id'], $hasNk ? $nkFilter : null);
            }
            // Hủy tham chiếu sau vòng lặp foreach tránh lỗi ghi đè ngoài ý muốn về sau
            unset($row);
        }
        return $this->ok([
            'rows'     => $res['rows'],
            'total'    => $res['total'],
            'page'     => $page,
            'pages'    => max(1, (int)ceil($res['total'] / $limit)),
            'expanded' => $expand,
        ], 'OK');
    }

    /**
     * Lấy chi tiết một hộ gia đình thuộc ấp kèm danh sách toàn bộ nhân khẩu đang cư trú.
     *
     * @return array Phản hồi JSON gồm `ho` (có bổ sung `ten_chu_ho`) và `members`.
     * @throws DomainException Khi không tìm thấy hộ trong ấp hiện tại.
     */
    protected function hoDetail(): array
    {
        $id = $this->request->queryInt('ho_id');
        $ho = $this->service->hoRepo()->find($id, $this->ap);
        if (!$ho) {
            throw new DomainException('Không tìm thấy hộ.');
        }
        $members = $this->service->nkRepo()->byHo($id);
        // Ưu tiên lấy tên chủ hộ trực tiếp từ danh sách thành viên để luôn khớp với chu_ho_id
        $ho['ten_chu_ho'] = $ho['chu_ho'];
        foreach ($members as $m) {
            if ((int)$m['id'] === (int)$ho['chu_ho_id']) {
                $ho['ten_chu_ho'] = $m['ho_ten'];
                break;
            }
        }
        return $this->ok(['ho' => $ho, 'members' => $members], 'OK');
    }

    // ---------------- Nhóm API ghi & biến động (POST) ----------------

    /**
     * Thêm một nhân khẩu mới vào hộ đã có sẵn (`ho_id` + `nhan_khau` trong JSON body).
     *
     * @return array Phản hồi JSON chứa ID nhân khẩu vừa thêm.
     */
    protected function themNk(): array
    {
        $b = $this->request->json();
        $id = $this->service->themNhanKhau((int)($b['ho_id'] ?? 0), (array)($b['nhan_khau'] ?? []));
        return $this->ok(['id' => $id], 'Đã thêm nhân khẩu.');
    }

    /**
     * Lập hộ gia đình mới kèm danh sách nhân khẩu ban đầu (`ho` + `nhan_khau`).
     *
     * @return array Phản hồi JSON chứa ID hộ mới tạo.
     */
    protected function taoHo(): array
    {
        $b = $this->request->json();
        $id = $this->service->taoHo((array)($b['ho'] ?? []), (array)($b['nhan_khau'] ?? []));
        return $this->ok(['id' => $id], 'Đã tạo hộ mới.');
    }

    /**
     * Tách một nhóm nhân khẩu từ hộ gốc sang hộ mới, kèm ánh xạ quan hệ mới và chủ hộ thay thế (nếu cần).
     *
     * @return array Phản hồi JSON chứa ID hộ mới được tách ra.
     */
    protected function tachHo(): array
    {
        $b = $this->request->json();
        $id = $this->service->tachHo(
            (int)($b['ho_id'] ?? 0),
            (array)($b['member_ids'] ?? []),
            (array)($b['ho'] ?? []),
            (array)($b['quan_he'] ?? []),
            isset($b['chu_ho_moi_ho_cu']) ? (int)$b['chu_ho_moi_ho_cu'] : null
        );
        return $this->ok(['id' => $id], 'Đã tách hộ.');
    }

    /**
     * Cập nhật thông tin chung của hộ gia đình (`ho_id` + `ho`).
     *
     * @return array Phản hồi JSON xác nhận cập nhật thành công.
     */
    protected function suaHo(): array
    {
        $b = $this->request->json();
        $this->service->suaHo((int)($b['ho_id'] ?? 0), (array)($b['ho'] ?? []));
        return $this->ok([], 'Đã cập nhật thông tin hộ.');
    }

    /**
     * Cập nhật thông tin chi tiết một nhân khẩu (`id` + `nhan_khau`).
     *
     * @return array Phản hồi JSON xác nhận cập nhật thành công.
     */
    protected function suaNk(): array
    {
        $b = $this->request->json();
        $this->service->suaNhanKhau((int)($b['id'] ?? 0), (array)($b['nhan_khau'] ?? []));
        return $this->ok([], 'Đã cập nhật nhân khẩu.');
    }

    /**
     * Xóa mềm một nhân khẩu kèm thông tin lý do biến động giảm (`id` + `ly_do`).
     *
     * @return array Phản hồi JSON xác nhận đã xóa nhân khẩu.
     */
    protected function xoaNk(): array
    {
        $b = $this->request->json();
        $this->service->xoaNhanKhau((int)($b['id'] ?? 0), (array)($b['ly_do'] ?? []));
        return $this->ok([], 'Đã xóa nhân khẩu.');
    }

    /**
     * Xóa mềm toàn bộ hộ gia đình cùng tất cả nhân khẩu của hộ (`ho_id` + `ly_do`).
     *
     * @return array Phản hồi JSON thông báo số nhân khẩu đã xóa cùng hộ.
     */
    protected function xoaHo(): array
    {
        $b = $this->request->json();
        $n = $this->service->xoaHo((int)($b['ho_id'] ?? 0), (array)($b['ly_do'] ?? []));
        return $this->ok([], "Đã xóa hộ và $n nhân khẩu.");
    }

    /**
     * Cập nhật lý do, địa chỉ chuyển đi và ngày xóa cho một bản ghi biến động giảm (`id` + `ly_do`).
     *
     * @return array Phản hồi JSON xác nhận cập nhật thành công.
     */
    protected function suaBienDong(): array
    {
        $b = $this->request->json();
        $this->service->suaBienDongGiam((int)($b['id'] ?? 0), (array)($b['ly_do'] ?? []));
        return $this->ok([], 'Đã cập nhật thông tin biến động.');
    }
}
