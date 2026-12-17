<?php
/**
 * System → Webanalyse (Matomo): öffentliche Seiten, nur nicht angemeldete Besucher, cookielos
 *
 * @var bool        $matomoEnabled   Schalter (bzw. Eingabe)
 * @var string      $matomoUrl       gespeicherte (bzw. eingegebene) Matomo-Server-URL
 * @var string      $matomoSiteId    gespeicherte (bzw. eingegebene) Standard-Seiten-ID
 * @var bool        $matomoPerDomain Modus „Eigene Site-ID pro Domain“
 * @var bool        $matomoActive    eingeschaltet, URL und (wirksame) Site-ID gesetzt
 * @var bool        $domainsEnabled  zusätzliche Domains eingeschaltet
 * @var array<string, string> $siteIds  Site-ID je Domain-Profil ('' = Standard-Seiten-ID)
 * @var string      $currentHost     Hostname dieses Requests
 * @var array|null  $notice          ['type' => success|warning|error, 'message' => string]
 * @var string      $csrf
 */
?>
<div class="card stack" id="matomo-card">
    <div class="card-head">
        <h2><?= e(t('matomo.title')) ?></h2>
        <span class="badge <?= $matomoActive ? 'badge--ok' : 'badge--expired' ?>">
            <?= e(t($matomoActive ? 'matomo.status_on' : 'matomo.status_off')) ?>
        </span>
    </div>
    <p class="muted"><?= e(t('matomo.intro')) ?></p>
    <ul class="info-list">
        <?php foreach (['cookies', 'visitors', 'ids', 'script'] as $fact): ?>
            <li><?= e(t('matomo.fact_' . $fact)) ?></li>
        <?php endforeach; ?>
    </ul>

    <?php if ($notice !== null): ?>
        <div class="alert alert--<?= e($notice['type']) ?>" role="<?= $notice['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($notice['message']) ?></div>
    <?php endif; ?>

    <form method="post" action="system.php?page=analytics" class="form">
        <input type="hidden" name="action" value="matomo">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

        <label class="checkbox">
            <input type="checkbox" name="matomo_enabled" id="matomo-enabled" value="1" data-toggles="matomo-fields" <?= $matomoEnabled ? 'checked' : '' ?>>
            <span>
                <strong><?= e(t('matomo.enabled_label')) ?></strong>
                <span class="hint"><?= e(t('matomo.enabled_hint')) ?></span>
            </span>
        </label>

        <!-- Ausgeschaltet per system.js ausgeblendet; ohne JavaScript immer sichtbar -->
        <fieldset class="plain-fieldset form" id="matomo-fields">
            <legend class="visually-hidden"><?= e(t('matomo.title')) ?></legend>
            <div class="field">
                <label for="matomo-url"><?= e(t('matomo.url_label')) ?></label>
                <input id="matomo-url" name="matomo_url" type="url" inputmode="url" maxlength="255"
                       value="<?= e($matomoUrl) ?>" placeholder="https://stats.example.com"
                       autocomplete="off" spellcheck="false" aria-describedby="matomo-url-hint">
                <span class="hint" id="matomo-url-hint"><?= e(t('matomo.url_hint')) ?></span>
            </div>

            <div class="field">
                <label for="matomo-site-id"><?= e(t('matomo.site_id_label')) ?></label>
                <input id="matomo-site-id" name="matomo_site_id" type="text" inputmode="numeric" pattern="[1-9][0-9]{0,5}"
                       maxlength="6" value="<?= e($matomoSiteId) ?>" placeholder="1"
                       autocomplete="off" aria-describedby="matomo-site-id-hint">
                <span class="hint" id="matomo-site-id-hint"><?= e(isset($siteIds[$currentHost]) && $domainsEnabled
                    ? t('matomo.site_id_hint_default')
                    : t('matomo.site_id_hint', ['host' => $currentHost])) ?></span>
            </div>

            <?php if ($domainsEnabled): ?>
                <fieldset class="plain-fieldset choice-group" id="matomo-mode">
                    <legend><strong><?= e(t('matomo.mode_label')) ?></strong></legend>
                    <label class="checkbox">
                        <input type="radio" name="matomo_mode" value="shared" <?= $matomoPerDomain ? '' : 'checked' ?>>
                        <span>
                            <strong><?= e(t('matomo.mode_shared')) ?></strong>
                            <span class="hint"><?= e(t('matomo.mode_shared_hint', ['host' => $currentHost])) ?></span>
                        </span>
                    </label>
                    <label class="checkbox">
                        <input type="radio" name="matomo_mode" value="domain" data-toggles="matomo-site-ids" <?= $matomoPerDomain ? 'checked' : '' ?>>
                        <span>
                            <strong><?= e(t('matomo.mode_domain')) ?></strong>
                            <span class="hint"><?= e(t('matomo.mode_domain_hint')) ?></span>
                        </span>
                    </label>
                </fieldset>

                <fieldset class="plain-fieldset" id="matomo-site-ids">
                    <legend class="visually-hidden"><?= e(t('matomo.mode_domain')) ?></legend>
                    <div class="site-ids">
                        <?php if ($siteIds === []): ?>
                            <p class="muted"><?= e(t('matomo.no_domains')) ?>
                                <a href="system.php?page=branding#domains-card"><?= e(t('system.page.branding')) ?></a></p>
                        <?php endif; ?>
                        <?php foreach ($siteIds as $host => $id): ?>
                            <div class="site-ids__row">
                                <label for="site-id-<?= e($host) ?>">
                                    <span class="break"><?= e($host) ?></span>
                                    <?php if ((string) $host === $currentHost): ?>
                                        <span class="badge badge--ok"><?= e(t('domains.current')) ?></span>
                                    <?php endif; ?>
                                </label>
                                <input id="site-id-<?= e($host) ?>" name="matomo_site_ids[<?= e($host) ?>]" type="text" inputmode="numeric"
                                       pattern="[1-9][0-9]{0,5}" maxlength="6" value="<?= e($id) ?>" placeholder="<?= e($matomoSiteId) ?>" autocomplete="off">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endif; ?>
            <p class="muted small"><?= e(t('matomo.note')) ?></p>
        </fieldset>

        <div>
            <button type="submit" class="btn btn--primary"><?= e(t('matomo.save')) ?></button>
        </div>
    </form>
</div>
