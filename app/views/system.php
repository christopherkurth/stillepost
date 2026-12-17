<?php
/**
 * Systemseite (Admin): Kopf der Unterseite, der Inhalt steht in system_<page>.php.
 * Die Navigation zwischen den Unterseiten liegt in der Sidebar (layout.php).
 *
 * @var string $systemPage  general | design | branding | analytics
 */
?>
<section class="stack">
    <h1><?= e(t('system.page.' . $systemPage)) ?></h1>
    <p class="muted"><?= e(t('system.intro.' . $systemPage)) ?></p>

    <?php require __DIR__ . '/system_' . $systemPage . '.php'; ?>
</section>
