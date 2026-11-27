-- ============================================================
-- MIGRATION: Module Quan ly Ho & Nhan khau (moi)
-- Chay tren MariaDB (XAMPP). Co the chay lai nhieu lan (IF NOT EXISTS).
-- ============================================================
USE `quanlydancu`;
SET NAMES utf8mb4;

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
