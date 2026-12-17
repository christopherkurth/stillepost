<?php
/**
 * Etwas empfangen: Kunden-Drop-Link anlegen und den Link anzeigen.
 *
 * @var array<string, int> $expiryOptions
 * @var string             $defaultExpiry
 * @var int                $maxNoteLength
 * @var string[]           $domains      wählbare Domains ([] = keine Auswahl)
 * @var string|null        $currentHost
 */
?>
<div class="stack-lg create-page">
    <div class="page-head">
        <h1><?= e(t('dropnew.title')) ?></h1>
        <p class="muted"><?= e(t('dropnew.intro')) ?></p>
    </div>

    <noscript><div class="alert alert--error"><?= e(t('js.required')) ?></div></noscript>

    <section class="card" aria-label="<?= e(t('dropnew.title')) ?>">
        <form id="drop-create-form" class="form" novalidate>
            <div class="field">
                <label for="drop-note"><?= e(t('dropnew.note')) ?></label>
                <input id="drop-note" name="note" type="text" required maxlength="<?= (int) $maxNoteLength ?>" autocomplete="off"
                       placeholder="<?= e(t('dropnew.note_placeholder')) ?>" aria-describedby="drop-note-hint">
                <span class="hint" id="drop-note-hint"><?= e(t('dropnew.note_hint')) ?></span>
            </div>

            <div class="field">
                <label for="drop-expiry"><?= e(t('dropnew.expiry')) ?></label>
                <select id="drop-expiry" name="expiry">
                    <?php foreach ($expiryOptions as $key => $seconds): ?>
                        <option value="<?= e($key) ?>" <?= $key === $defaultExpiry ? 'selected' : '' ?>>
                            <?= e(t('expiry.' . $key) !== 'expiry.' . $key ? t('expiry.' . $key) : $key) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if (\StillePost\I18n::isGerman()): ?>
            <!-- Anrede nur bei deutscher Oberfläche; sonst gilt der Standard 'du' -->
            <fieldset class="field field--inline">
                <legend class="field__label"><?= e(t('dropnew.salutation')) ?></legend>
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
                <span class="hint"><?= e(t('dropnew.salutation_hint')) ?></span>
            </fieldset>
            <?php endif; ?>

            <?php if ($domains !== []): ?>
            <div class="field">
                <label for="drop-domain"><?= e(t('dropnew.domain')) ?></label>
                <select id="drop-domain" name="domain" aria-describedby="drop-domain-hint">
                    <?php foreach ($domains as $domain): ?>
                        <option value="<?= e($domain) ?>" <?= $domain === $currentHost ? 'selected' : '' ?>><?= e($domain) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint" id="drop-domain-hint"><?= e(t('dropnew.domain_hint')) ?></span>
            </div>
            <?php endif; ?>

            <!-- Ohne name: Das Passwort bleibt im Browser (drop-create.js) -->
            <div class="field">
                <label for="drop-password"><?= e(t('dropnew.password')) ?></label>
                <div class="input-group">
                    <input id="drop-password" type="password" autocomplete="new-password" maxlength="1024"
                           spellcheck="false" autocapitalize="off" aria-describedby="drop-password-hint">
                    <button type="button" class="btn btn--ghost" id="drop-password-toggle" aria-controls="drop-password"><?= e(t('js.drop.password_show')) ?></button>
                </div>
                <span class="hint" id="drop-password-hint"><?= e(t('dropnew.password_hint')) ?></span>
            </div>

            <div id="drop-create-status" role="status" aria-live="polite"></div>
            <button type="submit" class="btn btn--primary" id="drop-create-submit"><?= e(t('dropnew.submit')) ?></button>
        </form>

        <div id="drop-create-result" class="stack" hidden>
            <div class="alert alert--success"><?= e(t('dropnew.result_title')) ?></div>
            <div class="field">
                <label for="drop-link"><?= e(t('dropnew.result_link')) ?></label>
                <div class="input-group">
                    <input id="drop-link" type="text" readonly spellcheck="false">
                    <button type="button" class="btn btn--primary" id="drop-link-copy"><?= e(t('js.copy')) ?></button>
                </div>
            </div>
            <div class="alert alert--info"><?= e(t('dropnew.result_hint')) ?></div>
            <div class="alert alert--warning" id="drop-result-password" hidden><?= e(t('dropnew.result_password')) ?></div>
            <div class="row">
                <button type="button" class="btn btn--ghost" id="drop-create-again"><?= e(t('dropnew.again')) ?></button>
                <a class="btn btn--ghost" href="./"><?= e(t('create.to_dashboard')) ?></a>
            </div>
        </div>
    </section>
</div>
