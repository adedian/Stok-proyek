<?php
/**
 * Kendaraan -- revisi menu Aktivitas + dokumen kendaraan + jejak impor Excel.
 *
 *  1. vehicles            : + vehicle_name (nama kendaraan apa adanya), owner_name, location, import_batch_id.
 *  2. vehicle_activities  : identitas SATU aktivitas (kategori servis | perpanjangan | serah_terima + kendaraan).
 *                           Data rinci tetap di tabel masing-masing kategori lewat kolom activity_id:
 *                           vehicle_services.activity_id, vehicle_renewals.activity_id, vehicle_handovers.activity_id.
 *  3. vehicle_handovers   : kategori baru "Serah Terima Surat" (bukti file di vehicle_attachments.handover_id).
 *  4. vehicle_documents   : inventaris dokumen per kendaraan (nama, jenis, nomor, tahun, keterangan, file opsional).
 *  5. vehicle_import_batches / vehicle_import_pending : jejak impor (sumber, waktu, hasil) + daftar MENUNGGU KONFIRMASI.
 *  6. Data servis/perpanjangan yang sudah ada diberi baris vehicle_activities (backfill).
 *  7. Izin: modul 'kendaraan_aktivitas' menggantikan 'kendaraan_servis' + 'kendaraan_pajak' (izin lama disalin
 *     per role/user, lalu baris izin lama dihapus).
 * Idempotent: aman dijalankan ulang (cek information_schema sebelum ALTER, INSERT IGNORE untuk izin).
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$pdo = getPDO();

$hasCol = function (string $table, string $col) use ($pdo): bool {
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
    $q->execute(['t' => $table, 'c' => $col]);
    return (int) $q->fetchColumn() > 0;
};
$hasIndex = function (string $table, string $idx) use ($pdo): bool {
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i');
    $q->execute(['t' => $table, 'i' => $idx]);
    return (int) $q->fetchColumn() > 0;
};
$hasFk = function (string $table, string $fk) use ($pdo): bool {
    $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND CONSTRAINT_NAME = :f AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
    $q->execute(['t' => $table, 'f' => $fk]);
    return (int) $q->fetchColumn() > 0;
};
$addCol = function (string $table, string $col, string $ddl) use ($pdo, $hasCol): void {
    if (!$hasCol($table, $col)) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$ddl}");
    }
};

// ---------------------------------------------------------------- tabel baru
$pdo->exec("CREATE TABLE IF NOT EXISTS `vehicle_import_batches` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `source_file` varchar(255) NOT NULL,
  `file_hash` char(40) DEFAULT NULL COMMENT 'sha1 isi file Excel',
  `imported_by` int(10) unsigned DEFAULT NULL,
  `imported_at` datetime NOT NULL DEFAULT current_timestamp(),
  `summary` text DEFAULT NULL COMMENT 'JSON ringkasan hasil impor',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$addCol('vehicles', 'vehicle_name', "varchar(150) DEFAULT NULL COMMENT 'Nama kendaraan apa adanya (mis. dari Excel)' AFTER `plate_key`");
$addCol('vehicles', 'owner_name', "varchar(150) DEFAULT NULL COMMENT 'Nama pemilik (sesuai STNK/BPKB)' AFTER `vehicle_name`");
$addCol('vehicles', 'location', "varchar(150) DEFAULT NULL COMMENT 'Lokasi kendaraan saat ini' AFTER `owner_name`");
$addCol('vehicles', 'import_batch_id', "int(10) unsigned DEFAULT NULL COMMENT 'Batch impor Excel yang membuat baris ini' AFTER `created_by`");
if (!$hasFk('vehicles', 'fk_vehicles_import_batch')) {
    $pdo->exec('ALTER TABLE `vehicles` ADD CONSTRAINT `fk_vehicles_import_batch` FOREIGN KEY (`import_batch_id`) REFERENCES `vehicle_import_batches` (`id`)');
}

$pdo->exec("CREATE TABLE IF NOT EXISTS `vehicle_activities` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `category` enum('servis','perpanjangan','serah_terima') NOT NULL,
  `vehicle_id` int(10) unsigned NOT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vehicle_activities_vehicle` (`vehicle_id`),
  KEY `idx_vehicle_activities_category` (`category`),
  CONSTRAINT `fk_vehicle_activities_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$pdo->exec("CREATE TABLE IF NOT EXISTS `vehicle_handovers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `activity_id` int(10) unsigned NOT NULL,
  `vehicle_id` int(10) unsigned NOT NULL,
  `handover_date` date NOT NULL,
  `doc_type` varchar(60) NOT NULL COMMENT 'Jenis dokumen (STNK, BPKB, KIR, ...)',
  `doc_name` varchar(200) NOT NULL COMMENT 'Nama dokumen',
  `doc_number` varchar(100) DEFAULT NULL,
  `doc_form` enum('asli','salinan') NOT NULL DEFAULT 'asli',
  `from_party` varchar(150) NOT NULL COMMENT 'Pihak yang menyerahkan',
  `to_party` varchar(150) NOT NULL COMMENT 'Pihak yang menerima',
  `purpose` varchar(255) NOT NULL COMMENT 'Tujuan penyerahan',
  `notes` text DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicle_handovers_activity` (`activity_id`),
  KEY `idx_vehicle_handovers_vehicle` (`vehicle_id`,`handover_date`),
  CONSTRAINT `fk_vehicle_handovers_activity` FOREIGN KEY (`activity_id`) REFERENCES `vehicle_activities` (`id`),
  CONSTRAINT `fk_vehicle_handovers_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$pdo->exec("CREATE TABLE IF NOT EXISTS `vehicle_documents` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(10) unsigned NOT NULL,
  `doc_name` varchar(300) NOT NULL COMMENT 'Nama/isi dokumen apa adanya',
  `doc_type` varchar(60) DEFAULT NULL COMMENT 'Jenis dokumen',
  `doc_number` varchar(100) DEFAULT NULL,
  `doc_year` smallint(5) unsigned DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL COMMENT 'Keterangan (mis. 2 ply)',
  `file_path` varchar(255) DEFAULT NULL COMMENT 'Scan/foto dokumen asli (diunggah belakangan)',
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `source_sheet` varchar(150) DEFAULT NULL,
  `source_text` varchar(400) DEFAULT NULL COMMENT 'Teks asli baris di Excel',
  `source_key` char(40) DEFAULT NULL COMMENT 'sha1 sheet+teks asli: cegah impor ganda',
  `import_batch_id` int(10) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicle_documents_source` (`vehicle_id`,`source_key`),
  KEY `idx_vehicle_documents_vehicle` (`vehicle_id`,`sort_order`),
  CONSTRAINT `fk_vehicle_documents_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`),
  CONSTRAINT `fk_vehicle_documents_batch` FOREIGN KEY (`import_batch_id`) REFERENCES `vehicle_import_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$pdo->exec("CREATE TABLE IF NOT EXISTS `vehicle_import_pending` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` int(10) unsigned NOT NULL,
  `kind` enum('baris_kendaraan','sheet_dokumen','baris_duplikat') NOT NULL,
  `source_ref` varchar(200) NOT NULL COMMENT 'mis. List Kendaraan baris 8 / sheet \"Truck - L 9237 VE\"',
  `title` varchar(250) NOT NULL,
  `reason` text NOT NULL COMMENT 'Alasan data tidak diimpor otomatis',
  `payload` mediumtext NOT NULL COMMENT 'JSON isi data sumber (baris rekap / daftar dokumen)',
  `source_key` char(40) NOT NULL COMMENT 'sha1 sumber: cegah baris menunggu ganda saat impor diulang',
  `status` enum('menunggu','selesai','diabaikan') NOT NULL DEFAULT 'menunggu',
  `resolved_vehicle_id` int(10) unsigned DEFAULT NULL,
  `resolved_note` varchar(500) DEFAULT NULL,
  `resolved_by` int(10) unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicle_import_pending_source` (`source_key`),
  KEY `idx_vehicle_import_pending_status` (`status`),
  CONSTRAINT `fk_vehicle_import_pending_batch` FOREIGN KEY (`batch_id`) REFERENCES `vehicle_import_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

// ---------------------------------------------------------------- kolom penghubung
$addCol('vehicle_services', 'activity_id', 'int(10) unsigned DEFAULT NULL AFTER `id`');
if (!$hasIndex('vehicle_services', 'uq_vehicle_services_activity')) {
    $pdo->exec('ALTER TABLE `vehicle_services` ADD UNIQUE KEY `uq_vehicle_services_activity` (`activity_id`)');
}
if (!$hasFk('vehicle_services', 'fk_vehicle_services_activity')) {
    $pdo->exec('ALTER TABLE `vehicle_services` ADD CONSTRAINT `fk_vehicle_services_activity` FOREIGN KEY (`activity_id`) REFERENCES `vehicle_activities` (`id`)');
}
$addCol('vehicle_renewals', 'activity_id', 'int(10) unsigned DEFAULT NULL AFTER `id`');
if (!$hasIndex('vehicle_renewals', 'uq_vehicle_renewals_activity')) {
    $pdo->exec('ALTER TABLE `vehicle_renewals` ADD UNIQUE KEY `uq_vehicle_renewals_activity` (`activity_id`)');
}
if (!$hasFk('vehicle_renewals', 'fk_vehicle_renewals_activity')) {
    $pdo->exec('ALTER TABLE `vehicle_renewals` ADD CONSTRAINT `fk_vehicle_renewals_activity` FOREIGN KEY (`activity_id`) REFERENCES `vehicle_activities` (`id`)');
}
$addCol('vehicle_attachments', 'handover_id', 'int(10) unsigned DEFAULT NULL AFTER `service_id`');
if (!$hasIndex('vehicle_attachments', 'idx_vehicle_attachments_handover')) {
    $pdo->exec('ALTER TABLE `vehicle_attachments` ADD KEY `idx_vehicle_attachments_handover` (`handover_id`)');
}
if (!$hasFk('vehicle_attachments', 'fk_vehicle_attachments_handover')) {
    $pdo->exec('ALTER TABLE `vehicle_attachments` ADD CONSTRAINT `fk_vehicle_attachments_handover` FOREIGN KEY (`handover_id`) REFERENCES `vehicle_handovers` (`id`)');
}

// ---------------------------------------------------------------- backfill identitas aktivitas
$nb = 0;
$hdr = $pdo->prepare('INSERT INTO vehicle_activities (category, vehicle_id, created_by, created_at, deleted_at, deleted_by) VALUES (:c, :v, :u, :ca, :da, :db)');
foreach ([['vehicle_services', 'servis', 'created_at'], ['vehicle_renewals', 'perpanjangan', 'created_at']] as [$tbl, $cat]) {
    $rows = $pdo->query("SELECT * FROM `{$tbl}` WHERE activity_id IS NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $hdr->execute(['c' => $cat, 'v' => $r['vehicle_id'], 'u' => $r['created_by'], 'ca' => $r['created_at'] ?? date('Y-m-d H:i:s'), 'da' => $r['deleted_at'] ?? null, 'db' => $r['deleted_by'] ?? null]);
        $aid = (int) $pdo->lastInsertId();
        $pdo->prepare("UPDATE `{$tbl}` SET activity_id = :a WHERE id = :id")->execute(['a' => $aid, 'id' => $r['id']]);
        $nb++;
    }
}
echo "Aktivitas: {$nb} baris vehicle_activities dibuat dari data servis/perpanjangan yang sudah ada.\n";

// ---------------------------------------------------------------- izin: kendaraan_aktivitas
$matrix = require ROOT_PATH . '/config/permissions.php';
$roles = ['purchase', 'accounting', 'pic_project', 'admin_project', 'project_manager', 'direktur', 'staff'];
$read = ['view', 'view_all', 'view_all_purchase', 'view_balance', 'print', 'export', 'print_voucher', 'stock_price', 'stock_report'];
$permIns = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_slug, module, action, allowed) VALUES (:r, :m, :a, :v)');
$np = 0;
foreach ($matrix['kendaraan_aktivitas'] ?? [] as $action => $allowedRoles) {
    foreach ($roles as $role) {
        // Salin dari izin lama bila ada (admin mungkin sudah mengaturnya): view/create <- servis ATAU pajak; edit/delete <- servis.
        $old = $pdo->prepare('SELECT MAX(allowed) FROM role_permissions WHERE role_slug = :r AND action = :a AND module IN (' . (in_array($action, ['view', 'create'], true) ? "'kendaraan_servis','kendaraan_pajak'" : "'kendaraan_servis'") . ')');
        $old->execute(['r' => $role, 'a' => $action]);
        $oldVal = $old->fetchColumn();
        if ($oldVal !== false && $oldVal !== null) {
            $v = (int) $oldVal;
        } else {
            $v = $role === 'direktur'
                ? (in_array($action, $read, true) ? 1 : 0)
                : (in_array($role, $allowedRoles, true) ? 1 : 0);
        }
        $permIns->execute(['r' => $role, 'm' => 'kendaraan_aktivitas', 'a' => $action, 'v' => $v]);
        $np += $permIns->rowCount();
    }
}
// Override per-akun: salin juga (tabel user_permissions: user_id, module, action, effect).
try {
    $pdo->exec("INSERT IGNORE INTO user_permissions (user_id, module, action, effect, updated_by)
                SELECT user_id, 'kendaraan_aktivitas', action, effect, updated_by FROM user_permissions WHERE module = 'kendaraan_servis'");
    $pdo->exec("INSERT IGNORE INTO user_permissions (user_id, module, action, effect, updated_by)
                SELECT user_id, 'kendaraan_aktivitas', action, effect, updated_by FROM user_permissions WHERE module = 'kendaraan_pajak' AND action IN ('view','create')");
    $pdo->exec("DELETE FROM user_permissions WHERE module IN ('kendaraan_servis','kendaraan_pajak')");
} catch (Throwable $e) {
    echo 'Catatan: user_permissions tidak disalin (' . $e->getMessage() . ")\n";
}
$pdo->exec("DELETE FROM role_permissions WHERE module IN ('kendaraan_servis','kendaraan_pajak')");
echo "Izin: {$np} baris role_permissions kendaraan_aktivitas baru; izin lama kendaraan_servis/kendaraan_pajak dihapus.\n";
