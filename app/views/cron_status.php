<?php
/**
 * Cronjob-Status (Fragment) – wird in system.php eingebunden und nach
 * „Cleanup jetzt ausführen“ per JSON (html) neu geliefert.
 *
 * @var array|null $cron  Inhalt von storage/cron-status.json oder null
 */

use StillePost\CleanupService;

$state = CleanupService::state($cron);
$lastCli = (int) ($cron['last_cli_run_at'] ?? 0);
$lastRun = (int) ($cron['last_run_at'] ?? 0);
$isManual = ($cron['trigger'] ?? '') === CleanupService::TRIGGER_MANUAL;
$stats = is_array($cron['stats'] ?? null) ? $cron['stats'] : null;
$stat = static fn (string $key): int => (int) ($stats[$key] ?? 0);

// Überfällig: bis 24 h gelb, danach rot
$badge = match ($state) {
    CleanupService::STATE_OK      => 'badge--ok',
    CleanupService::STATE_OVERDUE => time() - $lastCli > 86400 ? 'badge--danger' : 'badge--warning',
    default                       => 'badge--warning',
};
$when = static fn (int $ts): string => t('cron.when', ['relative' => format_relative($ts), 'date' => format_datetime($ts)]);
?>
<dl class="kv">
    <dt><?= e(t('cron.status')) ?></dt>
    <dd><span class="badge <?= e($badge) ?>" data-cron-state="<?= e($state) ?>"><?= e(t('cron.state.' . $state)) ?></span></dd>

    <dt><?= e(t('cron.last_cli_run')) ?></dt>
    <dd><?= $lastCli > 0 ? e($when($lastCli)) : '<span class="muted">' . e(t('cron.never')) . '</span>' ?></dd>

    <?php if ($isManual && $lastRun > 0): ?>
        <dt><?= e(t('cron.last_manual_run')) ?></dt>
        <dd><?= e($when($lastRun)) ?></dd>
    <?php endif; ?>
</dl>

<?php if ($state !== CleanupService::STATE_OK): ?>
    <div class="alert <?= e($badge === 'badge--danger' ? 'alert--error' : 'alert--warning') ?>">
        <?= e(t($state === CleanupService::STATE_NEVER ? 'cron.never_hint' : 'cron.overdue_hint')) ?>
    </div>
    <div class="input-group">
        <input type="text" readonly value="<?= e(CleanupService::cliCommand()) ?>"
               aria-label="<?= e(t('cron.command')) ?>" data-cron-command>
        <button type="button" class="btn btn--ghost" data-copy-command><?= e(t('js.copy')) ?></button>
    </div>
<?php endif; ?>

<?php if ($stats !== null): ?>
    <div class="stack">
        <h3 class="h-small">
            <?= e(t('cron.last_result', [
                'trigger'  => t('cron.trigger.' . ($isManual ? 'manual' : 'cli')),
                'duration' => (int) ($cron['duration_ms'] ?? 0),
            ])) ?>
        </h3>
        <dl class="kv">
            <dt><?= e(t('cron.stat.expired_shares')) ?></dt>  <dd><?= $stat('expired_shares') ?></dd>
            <dt><?= e(t('cron.stat.purged_audit')) ?></dt>    <dd><?= $stat('purged_audit') ?></dd>
            <dt><?= e(t('cron.stat.aborted_uploads')) ?></dt> <dd><?= $stat('aborted_uploads') ?></dd>
            <dt><?= e(t('cron.stat.drops')) ?></dt>
            <dd><?= e(t('cron.stat.drops_value', [
                'expired' => $stat('expired_drops'),
                'purged'  => $stat('purged_drops'),
                'uploads' => $stat('drop_uploads'),
            ])) ?></dd>
            <dt><?= e(t('cron.stat.rate_limits')) ?></dt>     <dd><?= $stat('rate_limits') ?></dd>
            <dt><?= e(t('cron.stat.other')) ?></dt>
            <dd class="muted"><?= e(t('cron.stat.other_value', [
                'payload'  => $stat('orphaned_payload'),
                'updates'  => $stat('update_temp'),
                'sessions' => $stat('sessions'),
            ])) ?></dd>
        </dl>
    </div>
<?php endif; ?>
