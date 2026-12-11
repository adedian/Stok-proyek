-- ============================================================
-- Modul KENDARAAN: Data Kendaraan, Peminjaman (checklist serah terima/pengembalian + tanda tangan digital),
-- Servis, Perpanjangan Surat/Pajak, notifikasi pajak H-5, riwayat aktivitas.
-- Additive only (tabel baru, tidak menyentuh tabel modul lain). Idempotent (CREATE TABLE IF NOT EXISTS).
--
-- vehicles                  : master kendaraan. status = kondisi aktual (tersedia / dipinjam / servis / tidak_aktif);
--                             dihitung ulang tiap ada peminjaman/servis berubah. Kendaraan tidak pernah dihapus -
--                             "dihapus" = status tidak_aktif, sehingga histori tetap utuh.
-- vehicle_loans             : peminjaman. active_vehicle_id = vehicle_id selagi peminjaman AKTIF dan NULL setelah
--                             dikembalikan; kolom UNIQUE ini menjamin DB menolak 2 peminjaman aktif untuk 1 kendaraan
--                             (lapis kedua selain SELECT ... FOR UPDATE di aplikasi).
-- vehicle_loan_checks       : isian checklist (25 baris) per fase: serah_terima / pengembalian.
-- vehicle_services (+_items): servis + rincian komponen/spare part & biayanya.
-- vehicle_renewals          : riwayat perpanjangan pajak/STNK/dokumen lain (hanya bertambah, tidak ditimpa).
-- vehicle_attachments       : lampiran foto/bukti (kondisi serah terima/pengembalian, servis, bukti bayar perpanjangan).
-- vehicle_tax_notifications : pengingat jatuh tempo pajak; UNIQUE (vehicle_id, due_date) = tidak ada notifikasi ganda
--                             untuk satu kendaraan pada satu periode pajak.
-- ============================================================

CREATE TABLE IF NOT EXISTS `vehicles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_type` varchar(60) NOT NULL COMMENT 'Jenis kendaraan (Mobil, Van, Pickup, Motor, ...)',
  `plate_number` varchar(20) NOT NULL COMMENT 'Nomor polisi sebagaimana diketik',
  `plate_key` varchar(20) NOT NULL COMMENT 'Nopol dinormalkan (huruf besar, tanpa spasi) - kunci unik',
  `brand` varchar(60) DEFAULT NULL,
  `model_type` varchar(80) DEFAULT NULL COMMENT 'Tipe/model, mis. Grand Max Minibus',
  `year` smallint(5) unsigned DEFAULT NULL,
  `color` varchar(40) DEFAULT NULL,
  `chassis_no` varchar(40) DEFAULT NULL,
  `engine_no` varchar(40) DEFAULT NULL,
  `tax_due_date` date DEFAULT NULL COMMENT 'Tanggal berakhir pajak tahunan',
  `stnk_due_date` date DEFAULT NULL COMMENT 'Tanggal berakhir STNK',
  `other_docs` text DEFAULT NULL COMMENT 'Info dokumen lain (BPKB, KIR, asuransi, dst)',
  `photo_file` varchar(255) DEFAULT NULL,
  `status` enum('tersedia','dipinjam','servis','tidak_aktif') NOT NULL DEFAULT 'tersedia',
  `notes` text DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicles_plate_key` (`plate_key`),
  KEY `idx_vehicles_status` (`status`),
  KEY `idx_vehicles_tax_due` (`tax_due_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `vehicle_loans` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(10) unsigned NOT NULL,
  `active_vehicle_id` int(10) unsigned DEFAULT NULL COMMENT '= vehicle_id selagi aktif, NULL setelah dikembalikan (UNIQUE)',
  `status` enum('aktif','dikembalikan') NOT NULL DEFAULT 'aktif',
  `snap_vehicle_type` varchar(60) DEFAULT NULL COMMENT 'Salinan data kendaraan saat serah terima (untuk cetak/histori)',
  `snap_plate_number` varchar(20) DEFAULT NULL,
  `snap_model_type` varchar(140) DEFAULT NULL,
  `borrower_name` varchar(120) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `usage_period` varchar(60) DEFAULT NULL COMMENT 'Masa pemakaian, mis. "5 hari"',
  `purpose` varchar(255) DEFAULT NULL COMMENT 'Keperluan / keterangan peminjaman',
  `handover_notes` text DEFAULT NULL COMMENT 'Keterangan tambahan checklist serah terima',
  `handover_place` varchar(60) DEFAULT NULL,
  `handover_date` date DEFAULT NULL,
  `handover_marks` text DEFAULT NULL COMMENT 'JSON titik kerusakan pada ilustrasi (serah terima)',
  `sign_company_name` varchar(120) DEFAULT NULL,
  `sign_company_file` varchar(255) DEFAULT NULL,
  `sign_borrower_file` varchar(255) DEFAULT NULL,
  `returned_date` date DEFAULT NULL,
  `return_condition` enum('layak','perlu_servis') DEFAULT NULL COMMENT 'layak = kendaraan kembali Tersedia',
  `return_notes` text DEFAULT NULL,
  `return_marks` text DEFAULT NULL COMMENT 'JSON titik kerusakan pada ilustrasi (pengembalian)',
  `return_sign_company_name` varchar(120) DEFAULT NULL,
  `return_sign_company_file` varchar(255) DEFAULT NULL,
  `return_sign_borrower_file` varchar(255) DEFAULT NULL,
  `returned_by` int(10) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicle_loans_active` (`active_vehicle_id`),
  KEY `idx_vehicle_loans_vehicle` (`vehicle_id`,`start_date`),
  KEY `idx_vehicle_loans_status` (`status`),
  CONSTRAINT `fk_vehicle_loans_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `vehicle_loan_checks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `loan_id` int(10) unsigned NOT NULL,
  `phase` enum('serah_terima','pengembalian') NOT NULL,
  `item_no` tinyint(3) unsigned NOT NULL COMMENT '1-25',
  `item_name` varchar(80) NOT NULL,
  `item_condition` enum('baik','rusak') DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicle_loan_checks` (`loan_id`,`phase`,`item_no`),
  CONSTRAINT `fk_vehicle_loan_checks_loan` FOREIGN KEY (`loan_id`) REFERENCES `vehicle_loans` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `vehicle_services` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(10) unsigned NOT NULL,
  `service_date` date NOT NULL,
  `service_type` varchar(80) NOT NULL COMMENT 'Servis berkala, ganti oli, perbaikan, ...',
  `workshop` varchar(120) DEFAULT NULL,
  `odometer_km` int(10) unsigned DEFAULT NULL,
  `description` text DEFAULT NULL COMMENT 'Deskripsi pekerjaan / keluhan',
  `notes` text DEFAULT NULL,
  `total_cost` decimal(18,2) NOT NULL DEFAULT 0.00,
  `status` enum('proses','selesai') NOT NULL DEFAULT 'selesai',
  `finished_date` date DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vehicle_services_vehicle` (`vehicle_id`,`service_date`),
  KEY `idx_vehicle_services_status` (`status`),
  CONSTRAINT `fk_vehicle_services_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `vehicle_service_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `service_id` int(10) unsigned NOT NULL,
  `part_name` varchar(150) NOT NULL,
  `qty` decimal(10,2) NOT NULL DEFAULT 1.00,
  `cost` decimal(18,2) NOT NULL DEFAULT 0.00 COMMENT 'Biaya baris ini (total untuk qty tsb)',
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_vehicle_service_items_service` (`service_id`),
  CONSTRAINT `fk_vehicle_service_items_service` FOREIGN KEY (`service_id`) REFERENCES `vehicle_services` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `vehicle_renewals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(10) unsigned NOT NULL,
  `doc_type` enum('pajak_tahunan','stnk','stnk_5_tahunan','lainnya') NOT NULL,
  `doc_label` varchar(80) DEFAULT NULL COMMENT 'Nama dokumen bila doc_type = lainnya',
  `paid_date` date NOT NULL,
  `prev_expiry_date` date DEFAULT NULL,
  `new_expiry_date` date NOT NULL,
  `amount` decimal(18,2) NOT NULL DEFAULT 0.00,
  `notes` varchar(500) DEFAULT NULL,
  `proof_file` varchar(255) DEFAULT NULL COMMENT 'Bukti bayar',
  `new_doc_file` varchar(255) DEFAULT NULL COMMENT 'Dokumen terbaru (STNK/pajak baru)',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vehicle_renewals_vehicle` (`vehicle_id`,`paid_date`),
  CONSTRAINT `fk_vehicle_renewals_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `vehicle_attachments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(10) unsigned NOT NULL,
  `loan_id` int(10) unsigned DEFAULT NULL,
  `loan_phase` enum('serah_terima','pengembalian') DEFAULT NULL,
  `service_id` int(10) unsigned DEFAULT NULL,
  `kind` varchar(30) NOT NULL DEFAULT 'foto' COMMENT 'kondisi | sebelum | proses | setelah | nota | foto',
  `file_path` varchar(255) NOT NULL,
  `caption` varchar(150) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vehicle_attachments_loan` (`loan_id`,`loan_phase`),
  KEY `idx_vehicle_attachments_service` (`service_id`),
  KEY `idx_vehicle_attachments_vehicle` (`vehicle_id`),
  CONSTRAINT `fk_vehicle_attachments_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`),
  CONSTRAINT `fk_vehicle_attachments_loan` FOREIGN KEY (`loan_id`) REFERENCES `vehicle_loans` (`id`),
  CONSTRAINT `fk_vehicle_attachments_service` FOREIGN KEY (`service_id`) REFERENCES `vehicle_services` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `vehicle_tax_notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(10) unsigned NOT NULL,
  `due_date` date NOT NULL COMMENT 'Tanggal jatuh tempo pajak (= periode pajak yang diingatkan)',
  `remind_date` date NOT NULL COMMENT 'H-5 kalender dari due_date',
  `status` enum('aktif','terlambat','selesai') NOT NULL DEFAULT 'aktif',
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `resolved_at` datetime DEFAULT NULL,
  `resolved_renewal_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicle_tax_notif` (`vehicle_id`,`due_date`),
  KEY `idx_vehicle_tax_notif_status` (`status`),
  CONSTRAINT `fk_vehicle_tax_notif_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`),
  CONSTRAINT `fk_vehicle_tax_notif_renewal` FOREIGN KEY (`resolved_renewal_id`) REFERENCES `vehicle_renewals` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
