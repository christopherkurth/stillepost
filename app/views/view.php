<?php
/**
 * @var array $share
 */
$isFile = $share['type'] === 'file';
?>
<section class="reading stack">
    <div class="card stack" id="view-card">
        <div class="view-head">
            <span class="view-icon" aria-hidden="true">
                <?php if ($isFile): ?>
                    <svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/></svg>
                <?php else: ?>
                    <svg viewBox="0 0 24 24"><path d="M5 6h14M5 10h14M5 14h10M5 18h7"/></svg>
                <?php endif; ?>
            </span>
            <div>
                <h1><?= e($isFile ? t('view.received_file') : t('view.received_text')) ?></h1>
                <p class="muted">
                    <?php if ($isFile): ?><?= e(format_bytes((int) $share['size'])) ?> · <?php endif; ?>
                    <?= e(t('view.expires', ['date' => format_datetime((int) $share['expires_at'])])) ?>
                </p>
            </div>
        </div>

        <noscript><div class="alert alert--error"><?= e(t('js.required')) ?></div></noscript>

        <?php if (!empty($share['burn'])): ?>
            <div class="alert alert--warning"><?= e(t('view.burn_warning')) ?></div>
        <?php endif; ?>

        <div id="view-status" role="status" aria-live="polite"></div>

        <form id="unlock-form" class="form" novalidate hidden>
            <?php if (!empty($share['has_password'])): ?>
                <div class="field">
                    <label for="view-password"><?= e(t('view.password_label')) ?></label>
                    <input id="view-password" type="password" autocomplete="off" required maxlength="1024">
                    <span class="hint"><?= e(t('view.password_hint')) ?></span>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn--primary btn--block" id="unlock-btn">
                <?= e($isFile ? t('view.decrypt_file') : t('view.decrypt_text')) ?>
            </button>
        </form>

        <div class="progress-block" id="download-progress" hidden>
            <progress id="download-bar" max="100" value="0"></progress>
            <div class="progress-block__text"><span id="download-text"></span></div>
        </div>

        <div id="text-result" class="stack" hidden>
            <label for="text-output" class="field__label"><?= e(t('view.text_heading')) ?></label>
            <textarea id="text-output" readonly spellcheck="false"></textarea>
            <div>
                <button type="button" class="btn btn--primary" id="copy-text"><?= e(t('js.copy')) ?></button>
            </div>
        </div>

        <div id="file-result" class="stack" hidden>
            <p><strong id="file-name"></strong> <span class="muted" id="file-size"></span></p>
            <div>
                <button type="button" class="btn btn--primary" id="save-again"><?= e(t('view.save_again')) ?></button>
            </div>
        </div>
    </div>

    <p class="muted center small"><?= e(t('view.footer_hint')) ?></p>
</section>
