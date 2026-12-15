-- ============================================================
-- Invoice Keluar: penandatangan dipilih per invoice (dropdown: Purwati / Ronny). Additive only.
--   sales_invoices.signer = 'purwati' | 'ronny'. NULL (data lama) = Purwati, sama seperti sebelumnya.
-- ============================================================
ALTER TABLE `sales_invoices`
  ADD COLUMN `signer` VARCHAR(20) NULL AFTER `signature_id`;
