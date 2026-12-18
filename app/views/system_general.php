<?php
/**
 * System → System & Updates: Updates · System, Cronjob & Sicherheit · Backup
 *
 * @var bool        $configured
 * @var string      $version
 * @var array|null  $backup
 * @var array|null  $cron
 * @var array       $php     SystemInfo::webPhp()
 * @var array       $cliPhp  SystemInfo::cliPhp()
 * @var array       $disk    SystemInfo::disk()
 * @var array       $audit   CryptoAudit::run()
 */
?>
<div class="card stack" id="updates-card">
    <div class="title-tip">
        <h2><?= e(t('updater.title')) ?></h2>
        <?= info_tip(t('updater.intro'), t('updater.title')) ?>
    </div>

    <dl class="kv">
        <dt><?= e(t('updater.installed')) ?></dt>
        <dd><strong data-current-version><?= e($version) ?></strong></dd>
    </dl>

    <?php if (!$configured): ?>
        <div class="alert alert--warning"><?= e(t('updater.not_configured')) ?></div>
    <?php else: ?>
        <div>
            <button type="button" class="btn btn--ghost" id="check-btn"><?= e(t('updater.check')) ?></button>
        </div>
    <?php endif; ?>

    <div id="update-status" role="status" aria-live="polite"></div>

    <div id="update-result" class="stack" hidden>
        <div class="release-head">
            <h3 id="release-title"></h3>
            <span class="muted" id="release-date"></span>
        </div>
        <h4 class="h-small"><?= e(t('js.updater.notes')) ?></h4>
        <pre class="release-notes" id="release-notes"></pre>
        <div class="row">
            <button type="button" class="btn btn--primary" id="install-btn"></button>
            <a class="btn btn--ghost" id="release-link" href="#" target="_blank" rel="noopener noreferrer" hidden>
                <?= e(t('js.updater.view_on_github')) ?>
            </a>
        </div>
    </div>
</div>

<div class="card stack" id="system-card">
    <div class="title-tip">
        <h2><?= e(t('system.health_title')) ?></h2>
        <?= info_tip(t('system.health_intro'), t('system.health_title')) ?>
    </div>

    <div class="sys-split">
        <div class="stack sys-split__main">
            <section class="stack sys-sub" aria-labelledby="sys-php-title">
                <h3 class="h-small" id="sys-php-title"><?= e(t('system.php_title')) ?></h3>
                <dl class="kv">
                    <dt><?= e(t('system.php_web')) ?></dt>
                    <dd><strong><?= e($php['version']) ?></strong> <span class="muted">(<?= e($php['sapi']) ?>)</span></dd>

                    <dt><?= e(t('system.php_cli')) ?></dt>
                    <dd>
                        <?php if ($cliPhp['version'] === null): ?>
                            <span class="muted"><?= e(t('system.php_cli_unknown')) ?></span>
                        <?php else: ?>
                            <strong><?= e($cliPhp['version']) ?></strong>
                            <?php if ($cliPhp['at'] !== null): ?>
                                <span class="muted">· <?= e(format_relative($cliPhp['at'])) ?></span>
                            <?php endif; ?>
                            <?php if ($cliPhp['same_minor'] === false): ?>
                                <br><span class="badge badge--warning"><?= e(t('system.php_cli_differs')) ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </dd>

                    <dt><?= e(t('system.extensions')) ?></dt>
                    <dd>
                        <ul class="ext-list">
                            <?php foreach ($php['extensions'] as $ext): ?>
                                <li title="<?= e($ext['version'] ?? '') ?>">
                                    <span class="badge <?= $ext['loaded'] ? 'badge--ok' : ($ext['required'] ? 'badge--danger' : 'badge--expired') ?>">
                                        <?= e($ext['name']) ?>
                                    </span>
                                    <span class="muted small"><?= e($ext['loaded']
                                        ? ($ext['version'] ?? t('system.ext_loaded'))
                                        : t($ext['required'] ? 'system.ext_missing_required' : 'system.ext_missing')) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </dd>
                </dl>
            </section>

            <section class="stack sys-sub" aria-labelledby="sys-disk-title">
                <h3 class="h-small" id="sys-disk-title"><?= e(t('system.disk_title')) ?></h3>
                <dl class="kv">
                    <dt><?= e(t('system.disk_free')) ?></dt>
                    <dd>
                        <?php if ($disk['free'] === null): ?>
                            <span class="muted"><?= e(t('system.unknown')) ?></span>
                        <?php else: ?>
                            <strong><?= e(format_bytes($disk['free'])) ?></strong>
                            <?php if ($disk['total']): ?>
                                <span class="muted"><?= e(t('system.disk_of', ['total' => format_bytes($disk['total'])])) ?></span>
                            <?php endif; ?>
                            <?php if ($disk['low']): ?>
                                <br><span class="badge badge--warning"><?= e(t('system.disk_low')) ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </dd>
                    <?php if ($disk['used_percent'] !== null): ?>
                        <dt><?= e(t('system.disk_used')) ?></dt>
                        <dd>
                            <meter class="meter" min="0" max="100" low="80" high="90" optimum="0"
                                   value="<?= e((string) $disk['used_percent']) ?>"></meter>
                            <span class="muted small"><?= e(number_format($disk['used_percent'], 1, t('number.decimal'), '')) ?> %</span>
                        </dd>
                    <?php endif; ?>
                    <dt><?= e(t('system.disk_storage')) ?></dt>
                    <dd><?= e(format_bytes($disk['storage'])) ?></dd>
                    <dt><?= e(t('system.disk_backups')) ?></dt>
                    <dd><?= e(format_bytes($disk['backups'])) ?></dd>
                </dl>
            </section>

            <section class="stack sys-sub" id="cron-section" aria-labelledby="sys-cron-title">
                <div class="title-tip">
                    <h3 class="h-small" id="sys-cron-title"><?= e(t('cron.subtitle')) ?></h3>
                    <?= info_tip(t('cron.intro'), t('cron.subtitle')) ?>
                </div>

                <div class="stack" id="cron-status"><?php require __DIR__ . '/cron_status.php'; ?></div>

                <div>
                    <button type="button" class="btn btn--primary" id="cleanup-btn"><?= e(t('cron.run')) ?></button>
                </div>
                <p class="muted"><small><?= e(t('cron.manual_note')) ?></small></p>
                <div id="cleanup-message" role="status" aria-live="polite"></div>
            </section>
        </div>

        <section class="stack sys-split__aside" id="crypto-section" aria-labelledby="sys-crypto-title">
            <div class="card-head">
                <div class="title-tip">
                    <h3 class="h-small" id="sys-crypto-title"><?= e(t('crypto.title')) ?></h3>
                    <?= info_tip(t('crypto.intro'), t('crypto.title')) ?>
                </div>
                <span class="badge <?= $audit['status'] === 'ok' ? 'badge--ok' : 'badge--warning' ?>">
                    <?= e(t('crypto.status.' . $audit['status'])) ?>
                </span>
            </div>

            <?php // Text ohne Umbrüche ausgeben: .alert nutzt white-space: pre-line ?>
            <div class="alert <?= $audit['status'] === 'ok' ? 'alert--success' : 'alert--warning' ?>"><?= e($audit['status'] === 'ok'
                ? t('crypto.summary.ok')
                : t('crypto.summary.warning', ['n' => $audit['warnings']])) ?></div>

            <ul class="check-list">
                <?php foreach ($audit['checks'] as $check):
                    // Erklärtext eines bestandenen Punkts in den Tooltip; Warnungen und die
                    // dynamische Benutzerzählung (passwords) bleiben sichtbar.
                    $checkTitle = t('crypto.check.' . $check['id']);
                    $checkDetail = t($check['detail'], $check['params']);
                    $detailInTip = $check['status'] === 'ok' && $check['id'] !== 'passwords'; ?>
                    <li class="check check--<?= e($check['status']) ?>" data-check="<?= e($check['id']) ?>">
                        <span class="check__icon" aria-hidden="true"><?= $check['status'] === 'ok' ? '✓' : '!' ?></span>
                        <div class="check__body">
                            <div class="check__head">
                                <span class="title-tip">
                                    <strong><?= e($checkTitle) ?></strong>
                                    <?php if ($detailInTip): ?><?= info_tip($checkDetail, $checkTitle) ?><?php endif; ?>
                                </span>
                                <span class="badge <?= $check['status'] === 'ok' ? 'badge--ok' : 'badge--warning' ?>">
                                    <?= e(t('crypto.status.' . $check['status'])) ?>
                                </span>
                            </div>
                            <code class="check__algo"><?= e($check['algorithm']) ?></code>
                            <?php if (!$detailInTip): ?>
                                <p class="muted small"><?= e($checkDetail) ?></p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="muted small"><?= e(t('crypto.note')) ?></p>
        </section>
    </div>
</div>

<div class="card stack" id="backup-card">
    <div class="title-tip">
        <h2><?= e(t('updater.backup_title')) ?></h2>
        <?= info_tip(t('updater.backup_intro'), t('updater.backup_title')) ?>
    </div>
    <?php if ($backup === null): ?>
        <p class="muted"><?= e(t('updater.backup_none')) ?></p>
    <?php else: ?>
        <dl class="kv">
            <dt><?= e(t('updater.backup_version')) ?></dt>
            <dd><?= e($backup['version']) ?></dd>
            <dt><?= e(t('updater.backup_file')) ?></dt>
            <dd><code class="break"><?= e($backup['file']) ?></code></dd>
            <dt><?= e(t('updater.backup_date')) ?></dt>
            <dd><?= e(format_datetime($backup['created'])) ?></dd>
            <dt><?= e(t('updater.backup_size')) ?></dt>
            <dd><?= e(format_bytes($backup['size'])) ?></dd>
        </dl>
        <div>
            <button type="button" class="btn btn--danger-outline" id="restore-btn"
                    data-version="<?= e($backup['version']) ?>"><?= e(t('updater.restore')) ?></button>
        </div>
    <?php endif; ?>
</div>
