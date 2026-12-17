<?php
/**
 * @var string|null $error
 * @var string      $username
 * @var bool        $remember  Auswahl nach einem Fehlversuch beibehalten
 * @var string      $csrf
 */

use StillePost\RememberMe;
?>
<section class="reading reading--narrow">
    <div class="card">
        <h1><?= e(t('login.title')) ?></h1>
        <p class="muted"><?= e(t('login.intro')) ?></p>

        <?php if (!empty($error)): ?>
            <div class="alert alert--error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="./" class="form" autocomplete="on">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

            <div class="field">
                <label for="username"><?= e(t('login.username')) ?></label>
                <input id="username" name="username" type="text" required maxlength="64"
                       autocomplete="username" autocapitalize="none" spellcheck="false"
                       value="<?= e($username ?? '') ?>" <?= empty($username) ? 'autofocus' : '' ?>>
            </div>

            <div class="field">
                <label for="password"><?= e(t('login.password')) ?></label>
                <input id="password" name="password" type="password" required maxlength="1024"
                       autocomplete="current-password" <?= !empty($username) ? 'autofocus' : '' ?>>
            </div>

            <label class="checkbox login-remember">
                <input type="checkbox" name="remember" value="1" <?= !empty($remember) ? 'checked' : '' ?>>
                <span><?= e(t('login.remember', ['days' => RememberMe::DAYS])) ?></span>
            </label>

            <button type="submit" class="btn btn--primary btn--block"><?= e(t('login.submit')) ?></button>
        </form>
    </div>
</section>
