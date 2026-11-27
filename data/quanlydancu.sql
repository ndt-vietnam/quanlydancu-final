-- ============================================================
-- HE THONG QUAN LY DAN CU VA KINH DOANH AP
-- XA TAN NHUT, HUYEN BINH CHANH, TP. HO CHI MINH
-- Database: quanlydancu  |  Charset: utf8mb4_unicode_ci
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+07:00";
SET NAMES utf8mb4;

-- ============================================================
-- 3.2.2 TAO DATABASE VA TABLE
-- ============================================================

CREATE DATABASE IF NOT EXISTS `quanlydancu`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `quanlydancu`;

-- ============================================================
-- TABLE 1: users (Tai khoan nguoi dung)
-- ============================================================
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id`           INT(11)      NOT NULL AUTO_INCREMENT,
  `username`     VARCHAR(50)  NOT NULL,
  `password`     VARCHAR(255) NOT NULL,
  `ho_ten`       VARCHAR(100) NOT NULL,
  `chuc_vu`      VARCHAR(100) DEFAULT NULL,
  `ap_quan_ly`   TINYINT(1)   DEFAULT NULL COMMENT '1=Ap1..4=Ap4; NULL=Admin',
  `role`         ENUM('admin','can_bo') NOT NULL DEFAULT 'can_bo',
  `trang_thai`   TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1=hoat dong; 0=khoa',
  `ghi_chu`      TEXT         DEFAULT NULL,
  `ngay_tao`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ngay_sua`     DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tai khoan can bo ap va admin';

-- ============================================================
-- TABLE 2: ho_gia_dinh (Ho gia dinh)
-- ============================================================
DROP TABLE IF EXISTS `ho_gia_dinh`;
CREATE TABLE `ho_gia_dinh` (
  `id`              INT(11)       NOT NULL AUTO_INCREMENT,
  `ma_ho`           VARCHAR(20)   DEFAULT NULL,
  `chu_ho`          VARCHAR(100)  NOT NULL,
  `dia_chi`         VARCHAR(255)  NOT NULL,
  `loai_cu_tru`     ENUM('thuong_tru','tam_tru') NOT NULL DEFAULT 'thuong_tru',
  `toa_do_lat`      DECIMAL(10,7) DEFAULT NULL,
  `toa_do_lng`      DECIMAL(10,7) DEFAULT NULL,
  `ap`              TINYINT(1)    NOT NULL DEFAULT 1,
  `tong_nhan_khau`  INT           DEFAULT 0,
  `tong_nu`         INT           DEFAULT 0,
  `ngay_tao`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_tao`        INT(11)       DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_hgd_user` (`user_tao`),
  KEY `idx_ap` (`ap`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Ho gia dinh tai cac ap';

-- ============================================================
-- TABLE 3: nhan_khau (Nhan khau)
-- ============================================================
DROP TABLE IF EXISTS `nhan_khau`;
CREATE TABLE `nhan_khau` (
  `id`                  INT(11)      NOT NULL AUTO_INCREMENT,
  `so_cccd`             VARCHAR(20)  NOT NULL,
  `ho_ten`              VARCHAR(100) NOT NULL,
  `gioi_tinh`           ENUM('Nam','Nu') NOT NULL DEFAULT 'Nam',
  `ngay_sinh`           DATE         DEFAULT NULL,
  `dan_toc`             VARCHAR(50)  DEFAULT 'Kinh',
  `ton_giao`            VARCHAR(50)  DEFAULT NULL,
  `loai_cu_tru`         ENUM('thuong_tru','tam_tru','khai_bao') NOT NULL DEFAULT 'thuong_tru',
  `dia_chi_tai_ap`      VARCHAR(255) DEFAULT NULL,
  `dia_chi_thuong_tru`  VARCHAR(255) DEFAULT NULL COMMENT 'Chi dung khi tam tru',
  `quan_he_chu_ho`      VARCHAR(100) DEFAULT NULL,
  `so_dien_thoai`       VARCHAR(20)  DEFAULT NULL,
  `ho_gia_dinh_id`      INT(11)      DEFAULT NULL,
  `ap`                  TINYINT(1)   NOT NULL DEFAULT 1,
  `ngay_tao`            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ngay_sua`            DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `user_tao`            INT(11)      DEFAULT NULL,
  `user_sua`            INT(11)      DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cccd` (`so_cccd`),
  KEY `fk_nk_hgd`  (`ho_gia_dinh_id`),
  KEY `fk_nk_user` (`user_tao`),
  KEY `idx_ap_loai` (`ap`, `loai_cu_tru`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Thong tin nhan khau thuong tru, tam tru, khai bao';

-- ============================================================
-- TABLE 4: bien_dong_nhan_khau (Bien dong nhan khau tang/giam)
-- ============================================================
DROP TABLE IF EXISTS `bien_dong_nhan_khau`;
CREATE TABLE `bien_dong_nhan_khau` (
  `id`              INT(11)      NOT NULL AUTO_INCREMENT,
  `nhan_khau_id`    INT(11)      DEFAULT NULL,
  `loai_bien_dong`  ENUM('tang','giam') NOT NULL,
  `ly_do`           VARCHAR(255) NOT NULL COMMENT 'Sinh moi, Chuyen den, Tu vong, Chuyen di...',
  `dia_chi_truoc`   VARCHAR(255) DEFAULT NULL,
  `dia_chi_sau`     VARCHAR(255) DEFAULT NULL,
  `ngay_bien_dong`  DATE         NOT NULL,
  `ghi_chu`         TEXT         DEFAULT NULL,
  `ap`              TINYINT(1)   NOT NULL DEFAULT 1,
  `ngay_tao`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_tao`        INT(11)      DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_bd_nk`   (`nhan_khau_id`),
  KEY `fk_bd_user` (`user_tao`),
  KEY `idx_loai_ap` (`loai_bien_dong`, `ap`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bien dong nhan khau tang giam theo thang nam';

-- ============================================================
-- TABLE 5: co_so_kinh_doanh (Co so kinh doanh)
-- ============================================================
DROP TABLE IF EXISTS `co_so_kinh_doanh`;
CREATE TABLE `co_so_kinh_doanh` (
  `id`              INT(11)      NOT NULL AUTO_INCREMENT,
  `ten_co_so`       VARCHAR(200) NOT NULL,
  `loai_hinh`       ENUM('ho_kinh_doanh','doanh_nghiep','khong_dang_ky') NOT NULL DEFAULT 'ho_kinh_doanh',
  `ma_hkd`          VARCHAR(50)  DEFAULT NULL,
  `ma_so_thue`      VARCHAR(50)  DEFAULT NULL,
  `nganh_nghe`      VARCHAR(255) DEFAULT NULL,
  `tong_lao_dong`   INT          DEFAULT 1,
  `trang_thai`      ENUM('dang_hoat_dong','tam_ngung','cham_dut') NOT NULL DEFAULT 'dang_hoat_dong',
  `chu_co_so`       VARCHAR(100) NOT NULL,
  `so_cccd_chu`     VARCHAR(20)  DEFAULT NULL,
  `so_dien_thoai`   VARCHAR(20)  DEFAULT NULL,
  `dia_chi_tai_ap`  VARCHAR(255) DEFAULT NULL,
  `ap`              TINYINT(1)   NOT NULL DEFAULT 1,
  `ngay_tao`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ngay_sua`        DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `user_tao`        INT(11)      DEFAULT NULL,
  `user_sua`        INT(11)      DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_kd_user` (`user_tao`),
  KEY `idx_ap_loai` (`ap`, `loai_hinh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Co so kinh doanh tren dia ban cac ap';

-- ============================================================
-- TABLE 6: lich_trinh (Lich trinh can bo)
-- ============================================================
DROP TABLE IF EXISTS `lich_trinh`;
CREATE TABLE `lich_trinh` (
  `id`          INT(11)      NOT NULL AUTO_INCREMENT,
  `user_id`     INT(11)      NOT NULL,
  `ngay`        DATE         NOT NULL DEFAULT (CURDATE()),
  `trang_thai`  ENUM('lam_viec','hop','di_cong_tac','nghi') NOT NULL DEFAULT 'lam_viec',
  `hoat_dong`   VARCHAR(255) NOT NULL,
  `tu_gio`      TIME         DEFAULT NULL,
  `den_gio`     TIME         DEFAULT NULL,
  `dia_diem`    VARCHAR(255) DEFAULT NULL,
  `ghi_chu`     TEXT         DEFAULT NULL,
  `ngay_tao`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_tao`    INT(11)      DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_lt_user`     (`user_id`),
  KEY `fk_lt_usertao`  (`user_tao`),
  KEY `idx_ngay`       (`ngay`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lich trinh hoat dong hang ngay cua can bo ap';

-- ============================================================
-- TABLE 7: lich_su (Log lich su thao tac)
-- ============================================================
DROP TABLE IF EXISTS `lich_su`;
CREATE TABLE `lich_su` (
  `id`              INT(11)     NOT NULL AUTO_INCREMENT,
  `user_id`         INT(11)     DEFAULT NULL,
  `loai`            ENUM('nhan_khau','kinh_doanh','lich_trinh','tai_khoan') NOT NULL,
  `hanh_dong`       ENUM('them','sua','xoa','khoa','mo_khoa') NOT NULL,
  `doi_tuong`       VARCHAR(200) DEFAULT NULL COMMENT 'Ten/Ma doi tuong bi tac dong',
  `chi_tiet`        TEXT         DEFAULT NULL,
  `ip_address`      VARCHAR(45)  DEFAULT NULL,
  `ngay_thao_tac`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_ls_user` (`user_id`),
  KEY `idx_loai`   (`loai`),
  KEY `idx_ngay`   (`ngay_thao_tac`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Log lich su tat ca cac thao tac trong he thong';

-- ============================================================
-- FOREIGN KEYS
-- ============================================================
ALTER TABLE `ho_gia_dinh`
  ADD CONSTRAINT `fk_hgd_user`
    FOREIGN KEY (`user_tao`) REFERENCES `users`(`id`) ON DELETE SET NULL;

ALTER TABLE `nhan_khau`
  ADD CONSTRAINT `fk_nk_hgd`
    FOREIGN KEY (`ho_gia_dinh_id`) REFERENCES `ho_gia_dinh`(`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_nk_usertao`
    FOREIGN KEY (`user_tao`) REFERENCES `users`(`id`) ON DELETE SET NULL;

ALTER TABLE `bien_dong_nhan_khau`
  ADD CONSTRAINT `fk_bd_nk`
    FOREIGN KEY (`nhan_khau_id`) REFERENCES `nhan_khau`(`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_bd_user`
    FOREIGN KEY (`user_tao`) REFERENCES `users`(`id`) ON DELETE SET NULL;

ALTER TABLE `co_so_kinh_doanh`
  ADD CONSTRAINT `fk_kd_user`
    FOREIGN KEY (`user_tao`) REFERENCES `users`(`id`) ON DELETE SET NULL;

ALTER TABLE `lich_trinh`
  ADD CONSTRAINT `fk_lt_user`
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_lt_usertao`
    FOREIGN KEY (`user_tao`) REFERENCES `users`(`id`) ON DELETE SET NULL;

ALTER TABLE `lich_su`
  ADD CONSTRAINT `fk_ls_user`
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL;

-- ============================================================
-- DU LIEU MAU - MÔI BANG >= 5 RECORDS
-- Mat khau mac dinh: "password" (bcrypt hash)
-- ============================================================

-- ---- TABLE 1: users (6 records) ----
INSERT INTO `users`
  (`username`, `password`, `ho_ten`, `chuc_vu`, `ap_quan_ly`, `role`, `trang_thai`, `ghi_chu`) VALUES
('admin',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
             'Quản Trị Viên', 'Cán bộ Xã', NULL, 'admin', 1, 'Tài khoản quản trị hệ thống'),
('nva.ap1',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
             'Nguyễn Văn An', 'Trưởng ấp', 1, 'can_bo', 1, NULL),
('ttb.ap1',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
             'Trần Thị Bình', 'Phó ban Nhân Dân', 1, 'can_bo', 1, NULL),
('lmc.ap2',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
             'Lê Minh Chiến', 'Trưởng ấp', 2, 'can_bo', 0, 'Tài khoản tạm khóa'),
('pxd.ap2',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
             'Phạm Xuân Dũng', 'Công an ấp', 2, 'can_bo', 1, NULL),
('ntl.ap3',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
             'Nguyễn Thị Lan', 'Trưởng ấp', 3, 'can_bo', 1, NULL);

-- ---- TABLE 2: ho_gia_dinh (6 records) ----
INSERT INTO `ho_gia_dinh`
  (`ma_ho`, `chu_ho`, `dia_chi`, `loai_cu_tru`, `toa_do_lat`, `toa_do_lng`, `ap`, `tong_nhan_khau`, `tong_nu`, `user_tao`) VALUES
('HGD001', 'Nguyễn Văn A',  '12/3 Tổ 1',      'thuong_tru', 10.7410000, 106.5920000, 1, 4, 2, 2),
('HGD002', 'Trần Văn D',    'Nhà trọ Tổ 2',   'tam_tru',    NULL,       NULL,        1, 2, 1, 2),
('HGD003', 'Lê Thị E',      '45/6 Tổ 3',       'thuong_tru', 10.7415000, 106.5925000, 1, 3, 2, 3),
('HGD004', 'Phạm Văn F',    '8 Tổ 1, Ấp 2',    'thuong_tru', 10.7400000, 106.5910000, 2, 5, 3, 5),
('HGD005', 'Hoàng Thị G',   '22/1 Tổ 2, Ấp 2', 'thuong_tru', 10.7405000, 106.5915000, 2, 2, 1, 5),
('HGD006', 'Vũ Văn H',      '30 Tổ 4, Ấp 1',   'thuong_tru', 10.7420000, 106.5930000, 1, 3, 1, 2);

-- ---- TABLE 3: nhan_khau (8 records) ----
INSERT INTO `nhan_khau`
  (`so_cccd`, `ho_ten`, `gioi_tinh`, `ngay_sinh`, `dan_toc`, `loai_cu_tru`,
   `dia_chi_tai_ap`, `dia_chi_thuong_tru`, `quan_he_chu_ho`, `so_dien_thoai`,
   `ho_gia_dinh_id`, `ap`, `user_tao`) VALUES
('079090123456', 'Nguyễn Văn A',  'Nam', '1990-05-15', 'Kinh', 'thuong_tru',
  '12/3 Tổ 1', NULL, 'Chủ hộ', '0901234567', 1, 1, 2),
('079092654321', 'Trần Thị B',    'Nu',  '1992-10-20', 'Kinh', 'thuong_tru',
  '12/3 Tổ 1', NULL, 'Vợ', '0912345678', 1, 1, 2),
('082095111222', 'Lê Văn C',      'Nam', '1995-09-02', 'Kinh', 'tam_tru',
  'Nhà trọ Tổ 2', 'Ấp Tân Thới, Xã Tân Kiên', NULL, '0987654321', 2, 1, 3),
('079085333444', 'Phạm Thị D',    'Nu',  '1985-03-18', 'Kinh', 'thuong_tru',
  '45/6 Tổ 3', NULL, 'Chủ hộ', '0933111222', 3, 1, 2),
('074099555666', 'Hoàng Văn E',   'Nam', '1999-12-01', 'Kinh', 'thuong_tru',
  '45/6 Tổ 3', NULL, 'Con', NULL, 3, 1, 2),
('079088777888', 'Võ Thị F',      'Nu',  '1988-07-25', 'Kinh', 'thuong_tru',
  '8 Tổ 1', NULL, 'Chủ hộ', '0944333444', 4, 2, 5),
('082090999000', 'Đặng Văn G',    'Nam', '1990-11-30', 'Kinh', 'tam_tru',
  'Nhà trọ Ấp 2', '15 Đường Nguyễn Văn Linh, Q.7', NULL, '0966555666', NULL, 2, 5),
('079093112233', 'Bùi Thị H',     'Nu',  '1993-04-05', 'Kinh', 'khai_bao',
  'Tổ 4', NULL, NULL, '0977888999', NULL, 1, 3);

-- ---- TABLE 4: bien_dong_nhan_khau (6 records) ----
INSERT INTO `bien_dong_nhan_khau`
  (`nhan_khau_id`, `loai_bien_dong`, `ly_do`, `dia_chi_truoc`, `dia_chi_sau`, `ngay_bien_dong`, `ghi_chu`, `ap`, `user_tao`) VALUES
(NULL, 'tang', 'Sinh mới',   NULL,                          '12/3 Tổ 1, Ấp 1', '2026-09-10', 'Bé gái Nguyễn Thị Bé, sinh tại BV Hùng Vương', 1, 2),
(3,   'tang', 'Chuyển đến', 'Ấp Tân Thới, Xã Tân Kiên', 'Nhà trọ Tổ 2, Ấp 1', '2026-09-20', NULL, 1, 2),
(NULL,'giam', 'Tử vong',    '50 Tổ 3, Ấp 1',               NULL,               '2026-08-15', 'Cụ Trần Văn Cụ, 89 tuổi', 1, 3),
(NULL,'giam', 'Chuyển đi',  '22 Tổ 2, Ấp 1',               'TP. Đà Nẵng',      '2026-09-01', 'Theo gia đình', 1, 2),
(7,   'tang', 'Chuyển đến', '15 Đường Nguyễn Văn Linh, Q.7','Nhà trọ Ấp 2',    '2026-10-01', NULL, 2, 5),
(NULL,'tang', 'Sinh mới',   NULL,                           '8 Tổ 1, Ấp 2',    '2026-09-28', 'Bé trai Võ Văn Nhỏ', 2, 5);

-- ---- TABLE 5: co_so_kinh_doanh (7 records) ----
INSERT INTO `co_so_kinh_doanh`
  (`ten_co_so`, `loai_hinh`, `ma_hkd`, `ma_so_thue`, `nganh_nghe`, `tong_lao_dong`,
   `trang_thai`, `chu_co_so`, `so_cccd_chu`, `so_dien_thoai`, `dia_chi_tai_ap`, `ap`, `user_tao`) VALUES
('Tạp hóa cô Ba',            'ho_kinh_doanh', '41A8012345', '0312345678',
  'Bán lẻ thực phẩm, tạp hóa', 2, 'dang_hoat_dong', 'Lê Thị Ba',       '079075111222', '0933123456', '15 Tổ 2', 1, 2),
('Cty TNHH MTV Xây Dựng ABC','doanh_nghiep',  NULL,         '0315678901',
  'Xây dựng, VLXD', 15, 'tam_ngung', 'Trần Văn Bình',    '079080333444', '0909988776', '20 Tổ 3', 1, 2),
('Xe bánh mì chú Tư',        'khong_dang_ky', NULL,         NULL,
  'Ăn uống lề đường', 1, 'dang_hoat_dong', 'Nguyễn Văn Tư',   '082099555666', '0912111222', 'Tổ 1 (lưu động)', 1, 2),
('Quán cơm Năm',             'khong_dang_ky', NULL,         NULL,
  'Nhà hàng, ăn uống', 3, 'dang_hoat_dong', 'Phan Thị Năm',    '074086777888', '0966234567', '7 Tổ 4', 1, 3),
('HKD Vật liệu XD Sáu',     'ho_kinh_doanh', '41A8054321', '0311234500',
  'Bán buôn VLXD', 4, 'dang_hoat_dong', 'Lý Văn Sáu',      '079091999000', '0944567890', '12 Tổ 2, Ấp 2', 2, 5),
('Nhà may Bảy',              'ho_kinh_doanh', '41A8099988', '0319988770',
  'May mặc gia công', 2, 'cham_dut', 'Trần Thị Bảy',     '079087112233', '0977123456', '5 Tổ 1, Ấp 2', 2, 5),
('Tiệm tóc Tám',             'khong_dang_ky', NULL,         NULL,
  'Dịch vụ cắt tóc, làm đẹp', 2, 'dang_hoat_dong', 'Ngô Văn Tám', '082093445566', '0988654321', '18 Tổ 3, Ấp 1', 1, 3);

-- ---- TABLE 6: lich_trinh (6 records) ----
INSERT INTO `lich_trinh`
  (`user_id`, `ngay`, `trang_thai`, `hoat_dong`, `tu_gio`, `den_gio`, `dia_diem`, `ghi_chu`, `user_tao`) VALUES
(2, CURDATE(),              'hop',         'Họp HĐND cấp xã', '07:30:00', '11:30:00', 'UBND Xã Tân Nhựt', NULL, 2),
(3, CURDATE(),              'lam_viec',    'Giải quyết giấy tờ cho dân', '08:00:00', '11:30:00', 'Văn phòng Ấp 1', NULL, 2),
(3, CURDATE(),              'di_cong_tac', 'Kiểm tra tạm trú tạm vắng', '13:30:00', '17:00:00', 'Tổ 3, Tổ 4', NULL, 2),
(2, DATE_SUB(CURDATE(),INTERVAL 1 DAY), 'lam_viec', 'Kiểm tra hộ khẩu tổ 1', '08:00:00', '11:00:00', 'Địa bàn Tổ 1, Ấp 1', NULL, 2),
(3, DATE_SUB(CURDATE(),INTERVAL 1 DAY), 'hop', 'Họp chi bộ tháng 10', '14:00:00', '16:30:00', 'Hội trường UBND Xã', NULL, 3),
(2, DATE_ADD(CURDATE(),INTERVAL 1 DAY), 'nghi', 'Nghỉ phép năm', NULL, NULL, NULL, '2 ngày', 2);

-- ---- TABLE 7: lich_su (6 records) ----
INSERT INTO `lich_su`
  (`user_id`, `loai`, `hanh_dong`, `doi_tuong`, `chi_tiet`, `ip_address`) VALUES
(2, 'nhan_khau', 'them', 'Nguyễn Văn A',       'CCCD: 079090123456', '127.0.0.1'),
(2, 'nhan_khau', 'them', 'Trần Thị B',         'CCCD: 079092654321', '127.0.0.1'),
(3, 'nhan_khau', 'them', 'Lê Văn C',           'CCCD: 082095111222', '127.0.0.1'),
(2, 'kinh_doanh','them', 'Tạp hóa cô Ba',       'Loại: Hộ kinh doanh', '127.0.0.1'),
(3, 'nhan_khau', 'sua',  'Phạm Thị D',          'Cập nhật số điện thoại', '127.0.0.1'),
(1, 'tai_khoan', 'khoa', 'lmc.ap2',             'Khóa tài khoản theo yêu cầu', '127.0.0.1');

-- ===== MODULE HO & NHAN KHAU MOI (xem data/migration_nhankhau.sql) =====

-- ---------- HO GIA DINH ----------
-- ma_ho  = STT ho ; dia_chi = dia chi chi tiet ; ap = ap cua tai khoan
ALTER TABLE `ho_gia_dinh`
  ADD COLUMN IF NOT EXISTS `xa`               VARCHAR(100) NOT NULL DEFAULT 'Xã Bà Điểm',
  ADD COLUMN IF NOT EXISTS `tinh`             VARCHAR(100) NOT NULL DEFAULT 'Thành phố Hồ Chí Minh',
  ADD COLUMN IF NOT EXISTS `ngay_lap_ho`      DATE         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `loai_nha_o`       VARCHAR(20)  NOT NULL DEFAULT 'nha_hop_phap' COMMENT 'nha_thue|nha_tro|nha_hop_phap|khac',
  ADD COLUMN IF NOT EXISTS `loai_nha_o_khac`  VARCHAR(150) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `chu_ho_id`        INT(11)      DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `trang_thai`       TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1=con; 0=da xoa',
  ADD COLUMN IF NOT EXISTS `ngay_xoa`         DATE         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ly_do_xoa`        VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `loai_xoa`         VARCHAR(20)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `dia_chi_chuyen_di` TEXT        DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `user_xoa`         INT(11)      DEFAULT NULL;

UPDATE `ho_gia_dinh` SET `ngay_lap_ho` = DATE(`ngay_tao`) WHERE `ngay_lap_ho` IS NULL;

-- ---------- NHAN KHAU ----------
ALTER TABLE `nhan_khau`
  MODIFY COLUMN `so_cccd` VARCHAR(20) DEFAULT NULL,
  MODIFY COLUMN `dia_chi_thuong_tru` TEXT DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ngay_chuyen_den`  DATE        DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `tu_dau_den`       TEXT        DEFAULT NULL COMMENT 'JSON: sinh | trong_nuoc | nuoc_ngoai',
  ADD COLUMN IF NOT EXISTS `trang_thai`       TINYINT(1)  NOT NULL DEFAULT 1 COMMENT '1=con; 0=da xoa',
  ADD COLUMN IF NOT EXISTS `ngay_xoa`         DATE        DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ly_do_xoa`        VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `loai_xoa`         VARCHAR(20) DEFAULT NULL COMMENT 'chuyen_di|qua_doi|khac',
  ADD COLUMN IF NOT EXISTS `dia_chi_chuyen_di` TEXT       DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `xoa_theo_ho`      TINYINT(1)  NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `user_xoa`         INT(11)     DEFAULT NULL;

-- Bo UNIQUE cccd (nguoi da xoa van giu CCCD) -> kiem tra trung CCCD trong PHP (chi tinh nguoi con hoat dong)
ALTER TABLE `nhan_khau` DROP INDEX IF EXISTS `uk_cccd`;
ALTER TABLE `nhan_khau` ADD INDEX IF NOT EXISTS `idx_cccd` (`so_cccd`);
ALTER TABLE `nhan_khau` ADD INDEX IF NOT EXISTS `idx_tt_ho` (`trang_thai`, `ho_gia_dinh_id`);

UPDATE `nhan_khau` SET `ngay_chuyen_den` = DATE(`ngay_tao`) WHERE `ngay_chuyen_den` IS NULL;

-- Chu ho cua cac ho cu: lay nhan khau co quan he "Chu ho" (neu chua co)
UPDATE `ho_gia_dinh` h
  JOIN `nhan_khau` n ON n.ho_gia_dinh_id = h.id AND n.trang_thai = 1 AND n.quan_he_chu_ho LIKE 'Chủ hộ%'
  SET h.chu_ho_id = n.id, h.chu_ho = n.ho_ten
  WHERE h.chu_ho_id IS NULL;

-- Neu ho cu chi co ten chu_ho ma chua co ban ghi chu ho trong nhan_khau -> tao ban ghi nhan khau cho chu ho
INSERT INTO `nhan_khau`
  (`so_cccd`, `ho_ten`, `gioi_tinh`, `ngay_sinh`, `loai_cu_tru`, `dia_chi_tai_ap`,
   `quan_he_chu_ho`, `ho_gia_dinh_id`, `ap`, `ngay_chuyen_den`, `trang_thai`, `user_tao`)
SELECT NULL, h.chu_ho,
       CASE WHEN h.chu_ho LIKE '%Thị%' THEN 'Nu' ELSE 'Nam' END,
       NULL, h.loai_cu_tru, h.dia_chi,
       'Chủ hộ', h.id, h.ap, COALESCE(h.ngay_lap_ho, DATE(h.ngay_tao)), 1, h.user_tao
FROM `ho_gia_dinh` h
WHERE h.trang_thai = 1 AND h.chu_ho_id IS NULL AND TRIM(COALESCE(h.chu_ho, '')) <> '';

UPDATE `ho_gia_dinh` h
  JOIN `nhan_khau` n ON n.ho_gia_dinh_id = h.id AND n.trang_thai = 1 AND n.quan_he_chu_ho = 'Chủ hộ'
  SET h.chu_ho_id = n.id
  WHERE h.chu_ho_id IS NULL;

-- ---------- BIEN DONG ----------
ALTER TABLE `bien_dong_nhan_khau`
  ADD COLUMN IF NOT EXISTS `ho_gia_dinh_id` INT(11)     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `xoa_ho`         TINYINT(1)  NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `loai_ly_do`     VARCHAR(20) DEFAULT NULL;

