-- ============================================================
-- Modul KALENDER PEMBAYARAN PROJECT (menu "Kalender Pembayaran Project").
-- Additive only: 2 tabel baru; TIDAK mengubah tabel `projects` maupun modul lain. Idempotent.
--
-- payment_calendar_projects : project yang dipantau di kalender. project_id mengacu ke Master Project (tidak ada master
--                             project baru / salinan); UNIQUE project_id = satu project hanya satu baris kalender.
--                             contract_amount = nominal kontrak (diketik manual; belum ada di Master Project).
-- payment_calendar_payments : transaksi pembayaran per project (banyak per project), terpisah dari kalender.
--                             Persentase kalender TIDAK disimpan -- dihitung dari SUM(amount) per bulan / contract_amount,
--                             sehingga ubah/hapus pembayaran atau ubah nominal kontrak otomatis memperbarui kalender
--                             tanpa menghilangkan riwayat. Tahun tidak dibatasi di struktur (tinggal pilih tahun di tampilan).
-- ============================================================

CREATE TABLE IF NOT EXISTS `payment_calendar_projects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `project_id` int(10) unsigned NOT NULL,
  `contract_amount` decimal(18,2) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pcal_project` (`project_id`),
  CONSTRAINT `fk_pcal_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`),
  CONSTRAINT `fk_pcal_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_calendar_payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `calendar_id` int(10) unsigned NOT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pcalpay_calendar_date` (`calendar_id`, `payment_date`),
  CONSTRAINT `fk_pcalpay_calendar` FOREIGN KEY (`calendar_id`) REFERENCES `payment_calendar_projects` (`id`),
  CONSTRAINT `fk_pcalpay_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
