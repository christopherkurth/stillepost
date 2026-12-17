<?php
/**
 * Öffentliche Upload-Seite eines Kunden-Drop-Links: Text oder Datei, danach nur eine Bestätigung.
 *
 * @var string $appName
 * @var int    $expiresAt
 * @var int    $maxFileSize
 */
?>
<section class="reading stack">
    <div class="card stack" id="drop-card">
        <div class="page-head">
            <h1><?= e(t('drop.heading', ['name' => $appName])) ?></h1>
            <p class="muted" id="drop-intro"><?= e(t('drop.intro')) ?></p>
        </div>

        <noscript><div class="alert alert--error"><?= e(t('js.required')) ?></div></noscript>

        <form id="drop-form" class="form" novalidate>
            <div class="segmented segmented--tabs" role="radiogroup" aria-label="<?= e(t('drop.type_label')) ?>">
                <label class="segmented__btn segmented__btn--text is-checked">
                    <input type="radio" name="type" value="text" checked class="visually-hidden">
                    <?= e(t('dashboard.type_text')) ?>
                </label>
                <label class="segmented__btn segmented__btn--text">
                    <input type="radio" name="type" value="file" class="visually-hidden">
                    <?= e(t('drop.type_file', ['max' => t('drop.max_size')])) ?>
                </label>
            </div>

            <div class="field" data-panel="text">
                <label for="drop-text"><?= e(t('dashboard.text_label')) ?></label>
                <textarea id="drop-text" spellcheck="false" autocomplete="off"
                          placeholder="<?= e(t('dashboard.text_placeholder')) ?>"></textarea>
            </div>

            <div class="field" data-panel="file" hidden>
                <span class="field__label" id="drop-file-label"><?= e(t('dashboard.file_label')) ?></span>
                <label class="dropzone" id="dropzone">
                    <input type="file" id="drop-file" class="visually-hidden" aria-labelledby="drop-file-label">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>
                    <span class="dropzone__text" id="dropzone-text"><?= e(t('dashboard.file_drop')) ?></span>
                    <span class="hint"><?= e(t('drop.file_hint', ['max' => t('drop.max_size')])) ?></span>
                </label>
            </div>

            <div id="drop-status" role="status" aria-live="polite"></div>

            <div class="progress-block" id="upload-progress" hidden>
                <progress id="upload-bar" max="100" value="0"></progress>
                <div class="progress-block__text">
                    <span id="upload-text"></span>
                    <button type="button" class="btn btn--ghost btn--sm" id="upload-cancel"><?= e(t('js.share.cancel')) ?></button>
                </div>
            </div>

            <button type="submit" class="btn btn--primary btn--block" id="drop-submit"><?= e(t('drop.submit')) ?></button>
            <p class="muted small"><?= e(t('drop.once_hint', ['date' => format_datetime($expiresAt)])) ?></p>
        </form>

        <!-- Bestätigung: bewusst ohne Link und ohne Schlüssel -->
        <div id="drop-done" class="stack" tabindex="-1" hidden>
            <div class="alert alert--success"><?= e(t('drop.done_title')) ?></div>
            <p class="muted"><?= e(t('drop.done_text')) ?></p>
        </div>
    </div>
</section>
