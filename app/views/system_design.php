<?php
/**
 * System → Design: globaler Standard für alle Ansichten
 *
 * @var string      $design      globales Design (Settings::globalDesign())
 * @var string[]    $designs     Settings::DESIGNS
 * @var array|null  $notice      ['type' => success|error, 'message' => string]
 * @var string      $csrf
 */
?>
<div class="card stack" id="design-card">
    <h2><?= e(t('design.title')) ?></h2>
    <p class="muted"><?= e(t('design.intro')) ?></p>

    <?php if ($notice !== null): ?>
        <div class="alert alert--<?= e($notice['type']) ?>" role="<?= $notice['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($notice['message']) ?></div>
    <?php endif; ?>

    <form method="post" action="system.php?page=design" class="form">
        <input type="hidden" name="action" value="design">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

        <fieldset class="design-picker">
            <legend class="visually-hidden"><?= e(t('design.legend')) ?></legend>
            <?php foreach ($designs as $key): ?>
                <label class="design-option">
                    <span class="design-preview design-preview--<?= e($key) ?>" aria-hidden="true">
                        <span class="design-preview__side"></span>
                        <span class="design-preview__body">
                            <span class="design-preview__line"></span>
                            <span class="design-preview__line"></span>
                            <span class="design-preview__btn"></span>
                        </span>
                    </span>
                    <span class="design-option__head">
                        <input type="radio" name="design" value="<?= e($key) ?>"
                               aria-describedby="design-desc-<?= e($key) ?>"
                               <?= $key === $design ? 'checked' : '' ?>>
                        <span class="design-option__name"><?= e(t('design.' . $key . '.name')) ?></span>
                        <?php if ($key === $design): ?>
                            <span class="design-option__current"><?= e(t('design.current')) ?></span>
                        <?php endif; ?>
                    </span>
                    <span class="design-option__desc" id="design-desc-<?= e($key) ?>"><?= e(t('design.' . $key . '.desc')) ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>

        <p class="muted small"><?= e(t('design.domains_note')) ?></p>
        <div>
            <button type="submit" class="btn btn--primary"><?= e(t('design.save')) ?></button>
        </div>
    </form>
</div>
