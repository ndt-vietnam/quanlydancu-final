<?php
// ============================================================
// src/history_kinhDoanh.php - Nhật ký thao tác Kinh doanh
// Vai trò : Trang xem lịch sử thao tác (thêm/sửa/xóa) của module Kinh doanh; người dùng mở từ menu.
// Phụ thuộc: includes/bootstrap.php (autoload, session), class HistoryView (dựng giao diện dùng chung).
// Luồng chính: nạp bootstrap -> gọi HistoryView::render() với tham số của module kinh doanh.
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';

// Tham số render: bảng/loại log, tiêu đề trang, tiêu đề card, khóa menu đang chọn, tên file (dùng cho phân trang/lọc)

HistoryView::render('kinh_doanh', 'Lịch Sử Kinh Doanh', 'Lịch sử thao tác - Kinh Doanh', 'history_kd', 'history_kinhDoanh.php');
