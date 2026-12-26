<?php use App\Core\{Auth, Config}; $u = Auth::user(); ?>
<script>
window.DUELO = <?= json_encode([
    'base'   => BASE_PATH,
    'v'      => ASSET_VERSION,
    'api'    => BASE_PATH . '/api/v1',
    'csrf'   => Auth::csrf(),
    'user'   => $u ? ['id' => (int) $u['id'], 'username' => $u['username']] : null,
    'rate'   => (int) Config::get('app.coin_rate'),
    'features' => ['payments' => (bool) Config::get('app.features.payments'), 'paidMatches' => (bool) Config::get('app.features.paid_matches')],
    'rematchSeconds' => (int) Config::get('app.rematch_seconds'),
    'ws'     => (bool) Config::get('app.ws.enabled'),
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
