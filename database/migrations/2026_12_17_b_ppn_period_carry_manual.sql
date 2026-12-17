-- Rekap PPN: "Lebih Bayar masa sebelumnya" kini terbawa OTOMATIS dari masa sebelumnya (lebih bayar bulan lalu -> kompensasi bulan ini,
-- berantai). Kolom carry_manual = 1 bila angka itu diisi manual (menimpa hitungan otomatis); 0 = ikuti otomatis.
-- Baris lama dengan nilai > 0 dianggap isian manual supaya angka yang sudah pernah diketik tidak berubah.
ALTER TABLE `ppn_periods`
  ADD COLUMN `carry_manual` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = lebih bayar masa sebelumnya diisi manual; 0 = otomatis dari masa sebelumnya' AFTER `lebih_bayar_sebelumnya`;

UPDATE `ppn_periods` SET `carry_manual` = 1 WHERE `lebih_bayar_sebelumnya` > 0;
