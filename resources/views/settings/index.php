<?php use App\Core\Auth; $u = Auth::user(); page_script('settings.js'); ?>
<header class="page-head"><div><span class="eyebrow">Compte</span><h1>Paramètres</h1></div></header>
<div class="settings">
  <section class="card">
    <h2 class="h-sm">Photo de profil</h2>
    <div class="avatar-row">
      <div id="avatarPreview"><?= avatar($u, 'xl') ?></div>
      <form class="form grow" id="avatarForm" enctype="multipart/form-data" novalidate>
        <div class="field"><label for="avatarFile">Image (JPG, PNG, WebP ou GIF — 2 Mo max.)</label>
          <input id="avatarFile" name="avatar" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
          <p class="field-error" data-error-for="avatar"></p></div>
        <div class="row-gap"><button class="btn btn-primary btn-sm" type="submit"><?= icon('upload') ?> Enregistrer la photo</button>
          <?php if ($u['avatar']): ?><button class="btn btn-ghost btn-sm" type="button" id="avatarRemove"><?= icon('trash') ?> Retirer</button><?php endif; ?></div>
      </form>
    </div>
  </section>

  <section class="card">
    <h2 class="h-sm">Pseudonyme</h2>
    <form class="form" data-api="/users/me" data-method="PUT" data-then="toast" data-message="Pseudonyme mis à jour." data-reload novalidate>
      <div class="field"><label for="username">Pseudonyme</label>
        <input id="username" name="username" type="text" value="<?= e($u['username']) ?>" minlength="3" maxlength="20" required>
        <p class="hint">Modifiable une fois tous les 30 jours.</p><p class="field-error" data-error-for="username"></p></div>
      <p class="form-error" data-form-error role="alert"></p>
      <button class="btn btn-primary btn-sm" type="submit">Enregistrer</button>
    </form>
  </section>

  <section class="card">
    <h2 class="h-sm">Informations</h2>
    <dl class="info-list"><div><dt>Adresse électronique</dt><dd><?= e($u['email']) ?> <?= $u['email_verified_at'] ? '<span class="badge badge-confirmed">Vérifiée</span>' : '<span class="badge badge-pending">Non vérifiée</span>' ?></dd></div>
      <div><dt>Identifiant</dt><dd>#<?= (int) $u['id'] ?></dd></div><div><dt>Inscrit le</dt><dd><?= fmt_date($u['created_at'], 'd/m/Y') ?></dd></div></dl>
  </section>

  <section class="card">
    <h2 class="h-sm">Mot de passe</h2>
    <form class="form" data-api="/auth/password" data-method="PUT" data-then="toast" data-message="Mot de passe modifié." data-reset novalidate>
      <div class="field"><label for="current_password">Mot de passe actuel</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required><p class="field-error" data-error-for="current_password"></p></div>
      <div class="field"><label for="new_password">Nouveau mot de passe</label><input id="new_password" name="new_password" type="password" autocomplete="new-password" required><p class="field-error" data-error-for="new_password"></p></div>
      <div class="field"><label for="new_password_confirm">Confirmer le nouveau mot de passe</label><input id="new_password_confirm" name="new_password_confirm" type="password" autocomplete="new-password" required><p class="field-error" data-error-for="new_password_confirm"></p></div>
      <p class="form-error" data-form-error role="alert"></p>
      <button class="btn btn-primary btn-sm" type="submit">Changer le mot de passe</button>
    </form>
  </section>

  <section class="card danger-zone">
    <h2 class="h-sm">Zone sensible</h2>
    <p class="muted">La suppression de votre compte est définitive : votre profil est anonymisé et les Ravs restants sont perdus. Elle est impossible pendant une partie ou une recherche d'adversaire.</p>
    <button class="btn btn-danger btn-sm" type="button" id="deleteBtn"><?= icon('trash') ?> Supprimer mon compte</button>
  </section>
</div>

<dialog id="deleteDialog" class="dialog" aria-labelledby="delTitle"><div class="dialog-in">
  <h2 id="delTitle">Supprimer définitivement le compte ?</h2>
  <form class="form" data-api="/users/me" data-method="DELETE" data-then="redirect" data-redirect="<?= url('/') ?>" novalidate>
    <div class="field"><label for="del_password">Confirmez avec votre mot de passe</label><input id="del_password" name="password" type="password" autocomplete="current-password" required><p class="field-error" data-error-for="password"></p></div>
    <p class="form-error" data-form-error role="alert"></p>
    <div class="dialog-actions"><button class="btn btn-ghost" type="button" data-close>Annuler</button><button class="btn btn-danger" type="submit">Supprimer</button></div>
  </form>
</div></dialog>
