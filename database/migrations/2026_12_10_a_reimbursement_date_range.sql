-- ============================================================
-- Reimbursement: "Tanggal" header menjadi rentang tanggal (Dari - Sampai). Additive only.
--   reimb_date      = tanggal MULAI (tetap dipakai nomor dokumen, urutan, filter).
--   reimb_date_end  = tanggal SAMPAI; NULL = satu hari saja (data lama tidak berubah).
-- ============================================================
ALTER TABLE `reimbursements`
  ADD COLUMN `reimb_date_end` DATE NULL AFTER `reimb_date`;
