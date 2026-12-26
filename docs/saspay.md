# Intégration SasPay — paiements et retraits

Adaptateur : `app/Services/Payment/SasPayProvider.php` · Dépôts : `app/Services/PaymentService.php` · Retraits : `app/Services/WithdrawalService.php`

## 1. Configuration

Variables d'environnement (voir `.env.example`) :

| Variable | Rôle |
|---|---|
| `SASPAY_API_KEY` | Clé secrète de l'API (`sk_test_…` en test, `sk_live_…` en production). Jamais committée. |
| `SASPAY_WEBHOOK_SECRET` | Secret de vérification HMAC des webhooks (tableau de bord SasPay). |
| `SASPAY_BASE_URL` | Par défaut `https://api.saspay.me/api/v1`. |
| `SASPAY_COUNTRY` | Code pays par défaut (`GA`). |
| `SASPAY_DIAL_CODE` | Indicatif attendu pour les numéros : format `+241` + 7 à 8 chiffres, exclusif. |
| `SASPAY_FEE_PERCENT` | Taux de frais SasPay affiché et facturé en `ADD_ON` (3,5 par défaut). |
| `SASPAY_RETURN_URL` | URL de retour optionnelle après paiement (ex. `https://<domaine>/duelo/boutique` ; facultatif : la confirmation ne repose jamais sur le retour navigateur). |
| `SASPAY_TIMEOUT` | Timeout HTTP en secondes (20 par défaut). |
| `COIN_RATE` / `COIN_WITHDRAW_RATE` | Dépôt : 1 FCFA = 17 Coins · Retrait : 19 Coins = 1 FCFA. |
| `MIN_WITHDRAW_COINS` / `MAX_WITHDRAW_COINS` | Bornes d'un retrait (48 000 / 950 000 Coins par défaut). Conversion 19 Coins = 1 FCFA, arrondie à l'entier inférieur ; les Coins non convertis restent dans le portefeuille. |
| `PAYMENTS_ENABLED` / `WITHDRAWALS_ENABLED` | Interrupteurs fonctionnels. |

Sans `SASPAY_API_KEY`, l'adaptateur n'est pas activé : seuls les moyens de démonstration (simulation, aucun débit réel) sont proposés, le site reste fonctionnel.

### Tableau de bord SasPay

1. **Whitelist IP** : les retraits (`/payouts/initialize/`) exigent que l'IP publique du serveur soit whitelistée — sinon erreur `403 ip_not_whitelisted`. Attention : c'est l'IP **sortante** du serveur (celle avec laquelle il appelle `api.saspay.me`), pas l'IP d'un tunnel ngrok (qui ne concerne que le trafic entrant). En local derrière ngrok : `curl ifconfig.me` depuis le serveur pour obtenir l'IP à déclarer (IP FAI, potentiellement dynamique).
2. **Webhook** : déclarer `https://<domaine>/api/v1/shop/webhook/saspay` (sous-chemin du site inclus, ex. `/duelo`) et récupérer le secret de signature (`SASPAY_WEBHOOK_SECRET`). L'URL répond aussi en **GET** (sonde `{"status":"up"}`) pour les validations d'URL du tableau de bord ; en POST, une requête sans signature valide reçoit volontairement **403** — c'est le comportement attendu. Test rapide : `curl https://<domaine>/api/v1/shop/webhook/saspay` doit renvoyer `{"status":"up",...}`. L'inspecteur ngrok (`http://127.0.0.1:4040`) permet de voir et rejouer les webhooks reçus.
3. **Clés** : copier la clé API (test puis production) dans le `.env` du serveur.

## 2. Flux de dépôt (FCFA → Coins)

1. `POST /api/v1/shop/orders` — la commande est créée `pending`, puis `POST /payments/softpay/` est appelé avec clé d'idempotence `duelo-pay:{id}` (un même appel rejoué ne crée jamais deux paiements).
2. Si SasPay renvoie une `checkout_url`, le client est redirigé ; sinon le paiement est un push mobile money (SoftPay) et le client interroge `POST /api/v1/shop/orders/{id}/refresh`.
3. **Crédit des Coins uniquement** après :
   - webhook `transaction.success` **signé** (HMAC SHA-256 sur `{timestamp}.{corps}`, fenêtre 300 s, en-têtes `X-Webhook-Signature` / `X-Webhook-Timestamp`), **ou**
   - `GET /payments/{id}/verify/` (polling client, rechargé automatiquement).
   Frais en `fee_charge_mode: ADD_ON` (payés en supplément par le payeur, taux `SASPAY_FEE_PERCENT` affiché avant paiement) ; Coins crédités sur le montant du dépôt, hors frais. Montant contrôlé (base ou base + frais) ; crédit idempotent (`purchase:{id}`) ; jamais de crédit sur le simple retour navigateur.
4. Les événements sans effet (`transaction.created`, `settlement.*`, `wallet_transfer.*`) sont acquittés (2xx) sans action.

## 3. Flux de retrait (Coins → FCFA)

1. `POST /api/v1/shop/withdrawals` — dans une même transaction SQL : insertion du retrait (`pending`) **et réservation des Coins convertis** (montant FCFA × 19). Solde insuffisant ou montant sous le minimum (48 000 Coins) => refus, rien n'est écrit.
2. `POST /payouts/initialize/` avec clé d'idempotence `duelo-wd:{id}`. Le retrait passe en `processing` (payout id SasPay stocké).
3. Confirmation **exclusivement** via `GET /payouts/{id}/verify/` (`POST /api/v1/shop/withdrawals/{id}/refresh`, tick interne `/api/v1/internal/tick` toutes les 2 min minimum) :
   - payout `SUCCESS` → Coins réservés débités définitivement (`withdrawal:{id}`), retrait `completed`, notification au joueur ;
   - payout `FAILED` → Coins rendus (`withdrawal-release:{id}`), retrait `failed`, notification au joueur ;
   - payout `PENDING` → Coins maintenus en réserve, retrait inchangé.
4. Tant que le payout n'est pas confirmé, les Coins restent réservés : impossible de les re-dépenser ni de rejouer le retrait.

### Cas d'erreur

| Situation | Effet |
|---|---|
| SasPay refuse (ex. `ip_not_whitelisted`, 422) | Coins rendus, retrait `failed` avec motif. |
| Réseau injoignable / timeout | Coins **maintenus en réserve**, retrait reste `pending` ; `POST /api/v1/shop/withdrawals/{id}/retry` reprend avec la **même** clé d'idempotence (pas de doublon). |
| Requête d'annulation | `POST …/{id}/cancel`, autorisé seulement si aucun payout n'a été transmis. |

## 4. Statuts

- **Paiement** (`payments.status`) : `pending` → `confirmed` / `failed` / `cancelled` / `refunded`.
- **Retrait** (`withdrawals.status`) : `pending` → `processing` → `completed` / `failed` / `cancelled`.

## 5. Base de données

`database/migrations/005_transactions.sql` (exécution manuelle) :
- `payments` : colonnes `provider_payment_id`, `checkout_url`, `idempotency_key`, `msisdn`, `failure_reason` + index.
- nouvelle table `withdrawals`.

## 7. Diagnostic « Le prestataire SasPay est injoignable »

Cette erreur signifie un échec réseau avant toute réponse HTTP (ni refus SasPay, ni problème de clé). Les erreurs sont journalisées dans `storage/logs/saspay.log`, et avec `APP_DEBUG=true` le message affiche le code cURL :

| Code cURL | Cause fréquente | Remède |
|---|---|---|
| 60 / 77 | Vérification TLS impossible (bundle CA manquant — classique sur Wamp) | Télécharger [cacert.pem](https://curl.se/ca/cacert.pem), puis dans `php.ini` : `curl.cainfo` et `openssl.cafile` pointant vers ce fichier, redémarrer Apache |
| 6 | DNS : `api.saspay.me` non résolu | Vérifier la connexion / le DNS de la machine |
| 7 / 28 | Connexion refusée ou timeout | Pare-feu, antivirus, proxy ou VPN qui bloque `api.saspay.me` ; tester depuis PowerShell : `curl.exe -I https://api.saspay.me --max-time 15` |

Un blocage lié au whitelist IP ou à une clé invalide ne donne **pas** ce message : il renvoie « SasPay a refusé l'opération » avec le code du prestataire.

## 8. Points à valider en environnement de test SasPay

- Les codes exacts des réseaux (`airtel_ga`, `moov_ga` — format `réseau_pays`, à confirmer via `GET /countries/`) et le champ numéro (`msisdn`) attendus par `/payments/softpay/` — à confirmer dans la console de test.
- Le format exact des réponses (`data.id`, `data.status`, `checkout_url`) et des événements webhook — l'adaptateur tolère les deux formes (`data` imbriquée ou racine).
- Le comportement de `return_url` (retour uniquement en cas de succès, jamais utilisé pour créditer).
- Les retraits ne figurent pas explicitement dans le catalogue d'événements webhook : la confirmation s'appuie volontairement sur `/payouts/{id}/verify/` (source garantie), le tick interne jouant le rôle de filet de sécurité.
