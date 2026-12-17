<?php
/**
 * Etwas teilen: Text oder Datei im Browser verschlüsseln, hochladen und Link anzeigen.
 *
 * @var array<string, int> $expiryOptions
 * @var string             $defaultExpiry
 * @var int                $maxFileSize
 * @var int                $maxNoteLength
 * @var string[]           $shareDomains  wählbare Domains für den Link ([] = keine Auswahl)
 * @var string|null        $currentHost   Hostname dieses Requests (vorausgewählt)
 */
?>
<div class="stack-lg create-page">
    <div class="page-head">
        <h1><?= e(t('create.title')) ?></h1>
        <p class="muted"><?= e(t('create.intro')) ?></p>
    </div>

    <noscript><div class="alert alert--error"><?= e(t('js.required')) ?></div></noscript>
    <div class="alert alert--error" id="crypto-unsupported" hidden><?= e(t('js.share.crypto_unavailable')) ?></div>

    <section class="card" aria-label="<?= e(t('create.title')) ?>">
        <form id="share-form" class="form" novalidate>
            <div class="segmented segmented--tabs" role="radiogroup" aria-label="<?= e(t('dashboard.type_label')) ?>">
                <label class="segmented__btn segmented__btn--text">
                    <input type="radio" name="type" value="text" checked class="visually-hidden">
                    <?= e(t('dashboard.type_text')) ?>
                </label>
                <label class="segmented__btn segmented__btn--text">
                    <input type="radio" name="type" value="file" class="visually-hidden">
                    <?= e(t('dashboard.type_file')) ?>
                </label>
            </div>

            <div class="field" data-panel="text">
                <label for="share-text"><?= e(t('dashboard.text_label')) ?></label>
                <textarea id="share-text" name="text" spellcheck="false" autocomplete="off"
                          placeholder="<?= e(t('dashboard.text_placeholder')) ?>"></textarea>
            </div>

            <div class="field" data-panel="file" hidden>
                <span class="field__label" id="file-label"><?= e(t('dashboard.file_label')) ?></span>
                <label class="dropzone" id="dropzone">
                    <input type="file" id="share-file" name="file" class="visually-hidden" aria-labelledby="file-label">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>
                    <span class="dropzone__text" id="dropzone-text"><?= e(t('dashboard.file_drop')) ?></span>
                    <span class="hint"><?= e(t('dashboard.file_hint', ['max' => format_bytes($maxFileSize)])) ?></span>
                </label>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="share-expiry"><?= e(t('dashboard.expiry')) ?></label>
                    <select id="share-expiry" name="expiry">
                        <?php foreach ($expiryOptions as $key => $seconds): ?>
                            <option value="<?= e($key) ?>" <?= $key === $defaultExpiry ? 'selected' : '' ?>>
                                <?= e(t('expiry.' . $key) !== 'expiry.' . $key ? t('expiry.' . $key) : $key) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="share-password"><?= e(t('dashboard.password')) ?></label>
                    <input id="share-password" name="password" type="password" autocomplete="new-password" maxlength="1024">
                    <span class="hint"><?= e(t('dashboard.password_hint')) ?></span>
                </div>
            </div>

            <?php if (\StillePost\I18n::isGerman()): ?>
            <!-- Anrede nur bei deutscher Oberfläche; bei EN sendet create.js den Standard 'du' -->
            <fieldset class="field field--inline">
                <legend class="field__label"><?= e(t('dashboard.salutation')) ?></legend>
                <div class="segmented segmented--tabs" role="radiogroup">
                    <label class="segmented__btn segmented__btn--text is-checked">
                        <input type="radio" name="salutation" value="du" checked class="visually-hidden">
                        <?= e(t('dashboard.salutation_du')) ?>
                    </label>
                    <label class="segmented__btn segmented__btn--text">
                        <input type="radio" name="salutation" value="sie" class="visually-hidden">
                        <?= e(t('dashboard.salutation_sie')) ?>
                    </label>
                </div>
                <span class="hint"><?= e(t('dashboard.salutation_hint')) ?></span>
            </fieldset>
            <?php endif; ?>

            <?php if ($shareDomains !== []): ?>
            <!-- Multi-Domain-Betrieb: Domain für den Share-Link (Design der Empfängerseite) -->
            <div class="field">
                <label for="share-domain"><?= e(t('create.domain_label')) ?></label>
                <select id="share-domain" name="domain" aria-describedby="share-domain-hint">
                    <?php foreach ($shareDomains as $domain): ?>
                        <option value="<?= e($domain) ?>" <?= $domain === $currentHost ? 'selected' : '' ?>><?= e($domain) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint" id="share-domain-hint"><?= e(t('create.domain_hint')) ?></span>
            </div>
            <?php endif; ?>

            <div class="field">
                <label for="share-note"><?= e(t('dashboard.note')) ?></label>
                <input id="share-note" name="note" type="text" maxlength="<?= (int) $maxNoteLength ?>" autocomplete="off">
                <span class="hint"><?= e(t('dashboard.note_hint')) ?></span>
            </div>

            <label class="checkbox">
                <input type="checkbox" name="burn" id="share-burn" value="1" checked>
                <span>
                    <strong><?= e(t('dashboard.burn')) ?></strong>
                    <span class="hint"><?= e(t('dashboard.burn_hint')) ?></span>
                </span>
            </label>

            <div id="share-status" role="status" aria-live="polite"></div>

            <div class="progress-block" id="upload-progress" hidden>
                <progress id="upload-bar" max="100" value="0"></progress>
                <div class="progress-block__text">
                    <span id="upload-text"></span>
                    <button type="button" class="btn btn--ghost btn--sm" id="upload-cancel"><?= e(t('js.share.cancel')) ?></button>
                </div>
            </div>

            <button type="submit" class="btn btn--primary" id="share-submit"><?= e(t('dashboard.submit')) ?></button>
        </form>

        <!-- Ergebnis -->
        <div id="share-result" class="stack" hidden>
            <div class="alert alert--success"><?= e(t('dashboard.result_title')) ?></div>
            <div class="field">
                <label for="share-link"><?= e(t('dashboard.result_link')) ?></label>
                <div class="input-group">
                    <input id="share-link" type="text" readonly spellcheck="false">
                    <button type="button" class="btn btn--primary" id="copy-link"><?= e(t('js.copy')) ?></button>
                </div>
            </div>
            <div class="alert alert--warning"><?= e(t('dashboard.result_once')) ?></div>
            <div class="alert alert--info" id="result-password-hint" hidden><?= e(t('dashboard.result_password')) ?></div>
            <div class="row">
                <button type="button" class="btn btn--ghost" id="new-share"><?= e(t('dashboard.result_new')) ?></button>
                <a class="btn btn--ghost" href="./"><?= e(t('create.to_dashboard')) ?></a>
            </div>
        </div>
    </section>
</div>
