<?php
/**
 * Fehlerseite (Exception-Handler in bootstrap.php), im Besucher-Modus des Layouts.
 *
 * @var string $title
 * @var string $message
 */
?>
<section class="reading reading--narrow">
    <div class="card stack">
        <h1><?= e($title) ?></h1>
        <p class="pre-line"><?= e($message) ?></p>
    </div>
</section>
