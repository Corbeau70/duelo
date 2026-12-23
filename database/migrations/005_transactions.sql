-- 005 : transactions financières SasPay
-- - payments : suivi du paiement réel (identifiant SasPay, URL de checkout, clé d'idempotence,
--   numéro du payeur, motif d'échec)
-- - withdrawals : demandes de retrait Coins → FCFA (statuts pending → processing → completed/failed/cancelled)
-- Exécution manuelle (l'agent ne touche jamais à la base directement).

ALTER TABLE payments
  ADD COLUMN provider_payment_id VARCHAR(150) NULL AFTER provider_reference,
  ADD COLUMN checkout_url VARCHAR(500) NULL AFTER provider_payment_id,
  ADD COLUMN idempotency_key VARCHAR(100) NULL AFTER checkout_url,
  ADD COLUMN msisdn VARCHAR(20) NULL AFTER method,
  ADD COLUMN failure_reason VARCHAR(255) NULL AFTER status,
  ADD KEY idx_payments_provider_payment (provider_payment_id);

CREATE TABLE IF NOT EXISTS withdrawals (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(50) NOT NULL,
  method VARCHAR(40) NOT NULL,
  recipient_msisdn VARCHAR(20) NOT NULL,
  provider_payout_id VARCHAR(150) NULL,
  idempotency_key VARCHAR(100) NULL,
  amount_xaf BIGINT UNSIGNED NOT NULL,
  coins_amount BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','processing','completed','failed','cancelled') NOT NULL DEFAULT 'pending',
  failure_reason VARCHAR(255) NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_withdrawal_idem (idempotency_key),
  KEY idx_withdrawals_user (user_id, created_at),
  KEY idx_withdrawals_refresh (status, updated_at),
  CONSTRAINT fk_withdrawals_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
