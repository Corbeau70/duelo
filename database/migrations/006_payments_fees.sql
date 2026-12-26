-- 006 : frais de transaction SasPay (mode ADD_ON)
-- Montant des frais estimé côté serveur lors de la création de la commande, stocké pour la
-- comptabilité (le payeur débase amount_xaf + fee_xaf) et la vérification des webhooks.
-- Exécution manuelle (l'agent ne touche jamais à la base directement).

ALTER TABLE payments
  ADD COLUMN fee_xaf BIGINT UNSIGNED NULL AFTER coins_amount;
