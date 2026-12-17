<?php
/**
 * Drop-Link nicht (mehr) benutzbar.
 *
 * @var string $reason used | expired | missing
 */
?>
<section class="reading">
    <div class="card stack" data-drop-closed="<?= e($reason) ?>">
        <h1><?= e(t('drop.' . $reason . '_title')) ?></h1>
        <p class="muted"><?= e(t('drop.' . $reason . '_text')) ?></p>
    </div>
</section>
