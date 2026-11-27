-- ============================================================
-- Migration: Bảng bien_dong_kinh_doanh (Theo dõi biến động Kinh doanh)
-- ============================================================
CREATE TABLE IF NOT EXISTS `bien_dong_kinh_doanh` (
  `id`              INT(11)      NOT NULL AUTO_INCREMENT,
  `co_so_id`        INT(11)      DEFAULT NULL,
  `ten_co_so`       VARCHAR(200) NOT NULL,
  `chu_co_so`       VARCHAR(100) NOT NULL,
  `loai_hinh`       ENUM('ho_kinh_doanh','doanh_nghiep','khong_dang_ky') NOT NULL DEFAULT 'ho_kinh_doanh',
  `nganh_nghe`      VARCHAR(255) DEFAULT NULL,
  `dia_chi_tai_ap`  VARCHAR(255) DEFAULT NULL,
  `loai_bien_dong`  ENUM('them_moi','hoat_dong_lai','tam_ngung','cham_dut','xoa') NOT NULL,
  `trang_thai_cu`   VARCHAR(30)  DEFAULT NULL,
  `trang_thai_moi`  VARCHAR(30)  DEFAULT NULL,
  `ly_do`           VARCHAR(255) DEFAULT NULL,
  `ngay_bien_dong`  DATE         NOT NULL,
  `ap`              TINYINT(1)   NOT NULL DEFAULT 1,
  `ngay_tao`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_tao`        INT(11)      DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bdkd_ap_ngay` (`ap`, `ngay_bien_dong`),
  KEY `idx_bdkd_loai_ap` (`loai_bien_dong`, `ap`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bien dong co so kinh doanh theo thang nam';
