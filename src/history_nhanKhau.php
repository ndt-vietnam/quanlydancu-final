<?php
// ============================================================
// src/history_nhanKhau.php - Nhật ký thao tác Nhân khẩu
// Vai trò : Trang xem lịch sử thao tác (thêm/sửa/xóa/tách hộ...) của module Hộ & Nhân khẩu.
// Phụ thuộc: includes/bootstrap.php (autoload, session), class HistoryView (dựng giao diện dùng chung).
// Luồng chính: nạp bootstrap -> gọi HistoryView::render() với tham số của module nhân khẩu.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

// Tham số render: bảng/loại log, tiêu đề trang, tiêu đề card, khóa menu đang chọn, tên file (dùng cho phân trang/lọc)

HistoryView::render('nhan_khau', 'Lịch Sử Nhân Khẩu', 'Lịch sử thao tác - Nhân Khẩu', 'history_nk', 'history_nhanKhau.php');
