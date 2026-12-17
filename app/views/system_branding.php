<?php
/**
 * System → Domains & Branding: zuerst die gerade aufgerufene Domain, darunter die zusätzlichen Domains
 *
 * @var string      $currentHost     Hostname dieses Requests
 * @var array|null  $profile         wirksames Domain-Profil dieses Hostnamens
 * @var array|null  $domainBranding  ['app_name' =>, 'app_tagline' => ['de' =>, 'en' =>]] des Profils (bzw. Eingabe)
 * @var array       $globalBranding  dasselbe für den Standard aller Domains ohne Profil (bzw. Eingabe)
 * @var array       $globalDefaults  Platzhalter der Standardwerte
 * @var array       $domainDefaults  Platzhalter für Domain-Profile (gespeicherte Standardwerte)
 * @var array|null  $brandingNotice  ['type' => success|error, 'message' => string]
 * @var string      $brandingScope   Formular, zu dem der Hinweis gehört: domain | global
 * @var string      $design          globales Design
 * @var string[]    $designs         Settings::DESIGNS
 * @var bool        $domainsEnabled  Schalter „Zusätzliche Domains“
 * @var array       $domains         Settings::domains()
 * @var array|null  $domainForm      Formularwerte (Bearbeiten oder nach Fehler), null = neues Profil
 * @var array|null  $domainsNotice   ['type' => success|error, 'message' => string]
 * @var string      $csrf
 */

use StillePost\Settings;

$designLabel = static fn (string $key): string => $key === '' ? t('domains.design_global') : t('design.' . $key . '.name');
$form = $domainForm ?? ['original_host' => null, 'host' => '', 'design' => '', 'app_name' => '', 'app_tagline' => ['de' => '', 'en' => '']];
$editing = $form['original_host'] !== null;
// Leere Standard-Taglines stehen für den übersetzten Standard
$domainDefaults['app_tagline'] = array_replace($globalDefaults['app_tagline'], array_filter($domainDefaults['app_tagline']));

$noticeBox = static function (?array $notice): void {
    if ($notice !== null): ?>
        <div class="alert alert--<?= e($notice['type']) ?>" role="<?= $notice['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($notice['message']) ?></div>
    <?php endif;
};

// Seitentitel und Tagline DE/EN, in allen Formularen dieser Seite gleich. $placeholders gilt für leere Felder.
$brandingFields = static function (string $id, array $values, array $placeholders): void { ?>
        <div class="field">
            <label for="<?= e($id) ?>-name"><?= e(t('appname.label')) ?></label>
            <input id="<?= e($id) ?>-name" name="app_name" type="text" maxlength="<?= Settings::APP_NAME_MAX ?>"
                   value="<?= e($values['app_name']) ?>" placeholder="<?= e($placeholders['app_name']) ?>"
                   autocomplete="off" aria-describedby="<?= e($id) ?>-name-hint">
            <span class="hint" id="<?= e($id) ?>-name-hint"><?= e(t('appname.hint', ['default' => $placeholders['app_name'], 'max' => Settings::APP_NAME_MAX])) ?></span>
        </div>

        <div class="grid-2">
            <?php foreach (Settings::TAGLINE_LANGS as $lang): ?>
                <div class="field">
                    <label for="<?= e($id) ?>-tagline-<?= e($lang) ?>"><?= e(t('appname.tagline_label_' . $lang)) ?></label>
                    <input id="<?= e($id) ?>-tagline-<?= e($lang) ?>" name="app_tagline_<?= e($lang) ?>" type="text" lang="<?= e($lang) ?>"
                           maxlength="<?= Settings::APP_TAGLINE_MAX ?>" value="<?= e($values['app_tagline'][$lang]) ?>"
                           placeholder="<?= e($placeholders['app_tagline'][$lang]) ?>"
                           autocomplete="off" aria-describedby="<?= e($id) ?>-tagline-hint">
                </div>
            <?php endforeach; ?>
        </div>
        <p class="muted small" id="<?= e($id) ?>-tagline-hint"><?= e(t('appname.tagline_hint', ['max' => Settings::APP_TAGLINE_MAX])) ?></p>
<?php };

// Formular „Seitentitel und Tagline“: scope = domain (Profil der aufgerufenen Domain) oder global (Standard)
$brandingForm = static function (string $scope, array $values, array $placeholders) use ($csrf, $brandingFields): void { ?>
    <form method="post" action="system.php?page=branding" class="form">
        <input type="hidden" name="action" value="branding">
        <input type="hidden" name="scope" value="<?= e($scope) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <?php $brandingFields($scope, $values, $placeholders); ?>
        <div>
            <button type="submit" class="btn btn--primary"><?= e(t('appname.save')) ?></button>
        </div>
    </form>
<?php };
?>
<div class="card stack" id="current-domain-card">
    <div class="card-head card-head--host">
        <h2><?= e($currentHost) ?></h2>
        <span class="badge badge--ok"><?= e(t('domains.current')) ?></span>
    </div>
    <p class="muted"><?= e(t(match (true) {
        !$domainsEnabled  => 'branding.current_single',
        $profile === null => 'branding.current_main',
        default           => 'branding.current_profile',
    })) ?></p>
    <?php
    if ($profile === null) {
        $noticeBox($brandingNotice);
        $brandingForm('global', $globalBranding, $globalDefaults);
    } else {
        $noticeBox($brandingScope === 'domain' ? $brandingNotice : null);
        $brandingForm('domain', $domainBranding, $domainDefaults);
    }
    ?>
</div>

<div class="card stack" id="domains-card">
    <div class="card-head">
        <h2><?= e(t('domains.title')) ?></h2>
        <span class="badge <?= $domainsEnabled ? 'badge--ok' : 'badge--expired' ?>"><?= e(t($domainsEnabled ? 'domains.status_on' : 'domains.status_off')) ?></span>
    </div>
    <p class="muted"><?= e(t('domains.intro')) ?></p>

    <?php $noticeBox($domainsNotice); ?>

    <form method="post" action="system.php?page=branding" class="form" id="domains-switch">
        <input type="hidden" name="action" value="domains_switch">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <label class="checkbox">
            <input type="checkbox" name="domains_enabled" id="domains-enabled" value="1" <?= $domainsEnabled ? 'checked' : '' ?>>
            <span>
                <strong><?= e(t('domains.enabled_label')) ?></strong>
                <span class="hint"><?= e(t('domains.enabled_hint')) ?></span>
            </span>
        </label>
        <div>
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('domains.enabled_save')) ?></button>
        </div>
    </form>

    <?php if ($domainsEnabled): ?>
    <?php if ($domains === []): ?>
        <p class="muted"><?= e(t('domains.empty')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--compact">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('domains.host')) ?></th>
                        <th scope="col"><?= e(t('domains.design')) ?></th>
                        <th scope="col"><?= e(t('domains.name')) ?></th>
                        <th scope="col"><?= e(t('domains.tagline_de')) ?></th>
                        <th scope="col"><?= e(t('domains.tagline_en')) ?></th>
                        <th scope="col"><span class="visually-hidden"><?= e(t('table.actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($domains as $item): ?>
                        <tr>
                            <td class="cell-main">
                                <strong class="break"><?= e($item['host']) ?></strong>
                                <?php if ($item['host'] === $currentHost): ?>
                                    <span class="badge badge--ok"><?= e(t('domains.current')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?= e(t('domains.design')) ?>"<?= $item['design'] === '' ? ' class="muted"' : '' ?>><?= e($designLabel($item['design'])) ?></td>
                            <td data-label="<?= e(t('domains.name')) ?>"<?= $item['app_name'] === '' ? ' class="muted"' : '' ?>><?= e($item['app_name'] !== '' ? $item['app_name'] : t('domains.global')) ?></td>
                            <td data-label="<?= e(t('domains.tagline_de')) ?>" lang="de"<?= $item['app_tagline']['de'] === '' ? ' class="muted"' : '' ?>><?= e($item['app_tagline']['de'] !== '' ? $item['app_tagline']['de'] : t('domains.global')) ?></td>
                            <td data-label="<?= e(t('domains.tagline_en')) ?>" lang="en"<?= $item['app_tagline']['en'] === '' ? ' class="muted"' : '' ?>><?= e($item['app_tagline']['en'] !== '' ? $item['app_tagline']['en'] : t('domains.global')) ?></td>
                            <td class="cell-actions">
                                <div class="row">
                                    <a class="btn btn--ghost btn--sm" href="system.php?page=branding&amp;edit_domain=<?= e(rawurlencode($item['host'])) ?>#domains-card"><?= e(t('domains.edit')) ?></a>
                                    <form method="post" action="system.php?page=branding" data-confirm="<?= e(t('domains.delete_confirm', ['host' => $item['host']])) ?>">
                                        <input type="hidden" name="action" value="domain_delete">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="host" value="<?= e($item['host']) ?>">
                                        <button type="submit" class="btn btn--danger-outline btn--sm"><?= e(t('domains.delete')) ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <form method="post" action="system.php?page=branding" class="form stack" id="domain-form">
        <h3 class="h-small"><?= e($editing ? t('domains.form_edit', ['host' => $form['original_host']]) : t('domains.form_add')) ?></h3>
        <input type="hidden" name="action" value="domain_save">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <?php if ($editing): ?>
            <input type="hidden" name="original_host" value="<?= e($form['original_host']) ?>">
        <?php endif; ?>

        <div class="grid-2">
            <div class="field">
                <label for="domain-host"><?= e(t('domains.host')) ?></label>
                <input id="domain-host" name="host" type="text" inputmode="url" required maxlength="253"
                       value="<?= e($form['host']) ?>" placeholder="share.example.com"
                       autocomplete="off" spellcheck="false" autocapitalize="none" aria-describedby="domain-host-hint">
                <span class="hint" id="domain-host-hint"><?= e(t('domains.host_hint', ['current' => $currentHost])) ?></span>
            </div>
            <div class="field">
                <label for="domain-design"><?= e(t('domains.design')) ?></label>
                <select id="domain-design" name="design">
                    <option value="" <?= $form['design'] === '' ? 'selected' : '' ?>><?= e(t('domains.design_global_option', ['design' => t('design.' . $design . '.name')])) ?></option>
                    <?php foreach ($designs as $key): ?>
                        <option value="<?= e($key) ?>" <?= $form['design'] === $key ? 'selected' : '' ?>><?= e(t('design.' . $key . '.name')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <?php $brandingFields('domain-form', $form, $domainDefaults); ?>

        <p class="muted small"><?= e(t('domains.note')) ?></p>
        <div class="row">
            <button type="submit" class="btn btn--primary"><?= e(t($editing ? 'domains.save' : 'domains.add')) ?></button>
            <?php if ($editing): ?>
                <a class="btn btn--ghost" href="system.php?page=branding#domains-card"><?= e(t('domains.cancel')) ?></a>
            <?php endif; ?>
        </div>
    </form>
    <?php endif; ?>
</div>

<?php if ($profile !== null): ?>
<?php // Die aufgerufene Domain hat ein eigenes Profil: Standardwerte der übrigen Domains hier bearbeiten ?>
<div class="card stack" id="default-branding-card">
    <h2><?= e(t('branding.default_title')) ?></h2>
    <p class="muted"><?= e(t('branding.default_intro')) ?></p>
    <?php
    $noticeBox($brandingScope === 'global' ? $brandingNotice : null);
    $brandingForm('global', $globalBranding, $globalDefaults);
    ?>
</div>
<?php endif; ?>
