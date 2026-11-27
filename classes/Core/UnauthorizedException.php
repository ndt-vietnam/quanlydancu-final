<?php
// ============================================================
// classes/Core/UnauthorizedException.php - Ngoại lệ không đủ quyền / chưa đăng nhập
// Vai trò  : Phân biệt lỗi phân quyền (HTTP 401) với lỗi nghiệp vụ (DomainException)
//            trong khối try-catch tập trung của ApiController::handle().
// Phụ thuộc: RuntimeException (chuẩn PHP)
// ============================================================

/**
 * Ngoại lệ được ném ra khi request API chưa đăng nhập, hết phiên
 * hoặc tài khoản không có vai trò phù hợp với endpoint yêu cầu.
 */
class UnauthorizedException extends RuntimeException
{
}
