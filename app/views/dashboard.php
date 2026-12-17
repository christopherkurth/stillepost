<?php
/**
 * Dashboard: aktive Freigaben, Verlauf, empfangene Inhalte (Drop-Links) und Statistik.
 * Erstellen auf create.php bzw. drop-create.php.
 *
 * @var array $user
 * @var int   $retentionDays
 * @var array $shareStats  ShareStats::get()
 */

use StillePost\ShareStats;

$fmtNumber = static fn (int $n): string => number_format($n, 0, '', t('number.thousands'));
$totals = $shareStats['totals'];
$totalShares = (int) $totals['texts'] + (int) $totals['files'];
$users = ShareStats::usersSorted($shareStats);
?>
<div class="stack-lg">
    <div class="page-head page-head--split">
        <div class="page-head__text">
            <h1><?= e(t('dashboard.welcome', ['name' => $user['display_name']])) ?></h1>
            <p class="muted"><?= e(t('dashboard.intro')) ?></p>
        </div>
        <!-- Split-Button: Hauptaktion und Menü (Logik in dashboard.js) -->
        <div class="split-btn page-head__action" id="create-split">
            <a class="btn btn--primary split-btn__main" href="create.php">
                <svg class="btn__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"/></svg>
                <span><?= e(t('dashboard.create_cta')) ?></span>
            </a>
            <button type="button" class="btn btn--primary split-btn__toggle" id="create-menu-toggle"
                    aria-haspopup="menu" aria-expanded="false" aria-controls="create-menu" aria-label="<?= e(t('dashboard.cta_more')) ?>">
                <svg class="btn__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="split-btn__menu" id="create-menu" role="menu" aria-labelledby="create-menu-toggle" hidden>
                <a class="split-btn__item" role="menuitem" tabindex="-1" href="drop-create.php">
                    <span class="split-btn__label"><?= e(t('dashboard.receive_cta')) ?></span>
                    <span class="split-btn__hint"><?= e(t('dashboard.receive_hint')) ?></span>
                </a>
            </div>
        </div>
    </div>

    <noscript><div class="alert alert--error"><?= e(t('js.required')) ?></div></noscript>

    <!-- Aktive Freigaben -->
    <section class="card" aria-labelledby="shares-title">
        <div class="card-head">
            <h2 id="shares-title"><?= e(t('dashboard.active_shares')) ?> <span class="count" id="shares-count"></span></h2>
            <button type="button" class="btn btn--ghost btn--sm" id="shares-refresh"><?= e(t('dashboard.refresh')) ?></button>
        </div>
        <div id="shares-status" role="status" aria-live="polite"></div>
        <p class="muted" id="shares-empty" hidden><?= e(t('dashboard.empty')) ?></p>
        <div class="table-wrap" id="shares-wrap" hidden>
            <table class="table">
                <thead>
                <tr>
                    <th scope="col"><?= e(t('table.content')) ?></th>
                    <th scope="col"><?= e(t('table.status')) ?></th>
                    <th scope="col"><?= e(t('table.note')) ?></th>
                    <th scope="col"><?= e(t('table.creator')) ?></th>
                    <th scope="col"><?= e(t('table.created')) ?></th>
                    <th scope="col"><?= e(t('table.expires')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('table.actions')) ?></span></th>
                </tr>
                </thead>
                <tbody id="shares-body"></tbody>
            </table>
        </div>
    </section>

    <?php if ($retentionDays > 0): ?>
    <!-- Verlauf: gelöschte, abgeholte und abgelaufene Shares (nur Metadaten) -->
    <section class="card card--history" aria-labelledby="history-title">
        <div class="card-head">
            <h2 id="history-title"><?= e(t('dashboard.history')) ?> <span class="count" id="history-count"></span></h2>
        </div>
        <p class="muted small"><?= e(t('dashboard.history_hint', ['days' => $retentionDays])) ?></p>
        <div id="history-status" role="status" aria-live="polite"></div>
        <p class="muted" id="history-empty" hidden><?= e(t('dashboard.history_empty')) ?></p>
        <div class="table-wrap" id="history-wrap" hidden>
            <table class="table table--history">
                <thead>
                <tr>
                    <th scope="col"><?= e(t('table.content')) ?></th>
                    <th scope="col"><?= e(t('table.status')) ?></th>
                    <th scope="col"><?= e(t('table.note')) ?></th>
                    <th scope="col"><?= e(t('table.creator')) ?></th>
                    <th scope="col"><?= e(t('table.created')) ?></th>
                    <th scope="col"><?= e(t('table.closed')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('table.actions')) ?></span></th>
                </tr>
                </thead>
                <tbody id="history-body"></tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <!-- Empfangene Inhalte (Drop-Links) -->
    <section class="card" aria-labelledby="drops-title">
        <div class="card-head">
            <h2 id="drops-title"><?= e(t('dashboard.drops')) ?> <span class="count" id="drops-count"></span></h2>
        </div>
        <div id="drops-status" role="status" aria-live="polite"></div>
        <p class="muted" id="drops-empty" hidden><?= e(t('dashboard.drops_empty')) ?></p>
        <div class="table-wrap" id="drops-wrap" hidden>
            <table class="table">
                <thead>
                <tr>
                    <th scope="col"><?= e(t('table.content')) ?></th>
                    <th scope="col"><?= e(t('table.status')) ?></th>
                    <th scope="col"><?= e(t('table.note')) ?></th>
                    <th scope="col"><?= e(t('table.creator')) ?></th>
                    <th scope="col"><?= e(t('table.created')) ?></th>
                    <th scope="col"><?= e(t('table.expires')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('table.actions')) ?></span></th>
                </tr>
                </thead>
                <tbody id="drops-body"></tbody>
            </table>
        </div>

        <!-- Entschlüsseln (drop-decrypt.js) – außerhalb der Tabelle, die sich automatisch aktualisiert -->
        <div class="drop-panel stack" id="drop-panel" role="region" aria-labelledby="drop-panel-title" hidden>
            <div class="card-head">
                <h3 class="h-small" id="drop-panel-title"></h3>
                <button type="button" class="btn btn--ghost btn--sm" id="drop-panel-close"><?= e(t('dropopen.close')) ?></button>
            </div>
            <div id="drop-panel-status" role="status" aria-live="polite"></div>
            <form id="drop-unlock" class="form" novalidate hidden>
                <div class="field">
                    <label for="drop-unlock-password"><?= e(t('dropopen.password')) ?></label>
                    <input id="drop-unlock-password" type="password" autocomplete="off" maxlength="1024" aria-describedby="drop-unlock-hint">
                    <span class="hint" id="drop-unlock-hint"><?= e(t('dropopen.password_hint')) ?></span>
                    <span class="hint" id="drop-unlock-legacy" hidden><?= e(t('dropopen.legacy_hint')) ?></span>
                </div>
                <div><button type="submit" class="btn btn--primary" id="drop-unlock-btn"><?= e(t('js.drop.decrypt')) ?></button></div>
            </form>
            <div class="progress-block" id="drop-progress" hidden>
                <progress id="drop-progress-bar" max="100" value="0"></progress>
                <div class="progress-block__text"><span id="drop-progress-text"></span></div>
            </div>
            <div id="drop-text-result" class="stack" hidden>
                <label for="drop-text-output" class="field__label"><?= e(t('view.text_heading')) ?></label>
                <textarea id="drop-text-output" readonly spellcheck="false"></textarea>
                <div><button type="button" class="btn btn--primary" id="drop-text-copy"><?= e(t('js.copy')) ?></button></div>
            </div>
            <div id="drop-file-result" class="stack" hidden>
                <p><strong id="drop-file-name"></strong> <span class="muted" id="drop-file-size"></span></p>
                <div><button type="button" class="btn btn--primary" id="drop-save-again"><?= e(t('view.save_again')) ?></button></div>
            </div>
        </div>
    </section>

    <!-- Statistik (zählt dauerhaft, siehe ShareStats): Nebeninformation, deshalb zugeklappt -->
    <details class="card stats-card" id="stats-card">
        <summary class="stats-card__summary">
            <h2 class="stats-card__title"><?= e(t('stats.title')) ?></h2>
            <svg class="stats-card__chevron" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>
        </summary>
        <div class="stack stats-card__body">
            <div class="stat-tiles">
                <div class="stat-tile">
                    <span class="stat-tile__value"><?= e($fmtNumber($totalShares)) ?></span>
                    <span class="stat-tile__label"><?= e(t('stats.total')) ?></span>
                </div>
                <div class="stat-tile">
                    <span class="stat-tile__value"><?= e($fmtNumber((int) $totals['texts'])) ?></span>
                    <span class="stat-tile__label"><?= e(t('stats.texts')) ?></span>
                </div>
                <div class="stat-tile">
                    <span class="stat-tile__value"><?= e($fmtNumber((int) $totals['files'])) ?></span>
                    <span class="stat-tile__label"><?= e(t('stats.files')) ?></span>
                </div>
                <div class="stat-tile">
                    <span class="stat-tile__value"><?= e(format_bytes((int) $totals['bytes'])) ?></span>
                    <span class="stat-tile__label"><?= e(t('stats.volume')) ?></span>
                </div>
            </div>

            <h3 class="h-small"><?= e(t('stats.per_user')) ?></h3>
            <?php if ($users === []): ?>
                <p class="muted"><?= e(t('stats.empty')) ?></p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table--compact">
                        <thead>
                            <tr>
                                <th scope="col"><?= e(t('stats.user')) ?></th>
                                <th scope="col" class="num"><?= e(t('stats.texts')) ?></th>
                                <th scope="col" class="num"><?= e(t('stats.files')) ?></th>
                                <th scope="col" class="num"><?= e(t('stats.volume')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $row): ?>
                                <tr>
                                    <td class="cell-main">
                                        <strong><?= e($row['display_name']) ?></strong>
                                        <?php if ($row['last_share_at'] !== null): ?>
                                            <br><span class="muted small"><?= e(t('stats.last_share', ['relative' => format_relative($row['last_share_at'])])) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num" data-label="<?= e(t('stats.texts')) ?>"><?= e($fmtNumber($row['texts'])) ?></td>
                                    <td class="num" data-label="<?= e(t('stats.files')) ?>"><?= e($fmtNumber($row['files'])) ?></td>
                                    <td class="num" data-label="<?= e(t('stats.volume')) ?>"><?= e(format_bytes($row['bytes'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <p class="muted small">
                <?= e(t('stats.since', ['date' => format_datetime((int) $shareStats['initialized_at'])])) ?>
                <?php if ((int) ($shareStats['seeded_from'] ?? 0) > 0): ?>
                    <?= e(t('stats.seeded', ['n' => (int) $shareStats['seeded_from']])) ?>
                <?php endif; ?>
                <?= e(t('stats.persistent')) ?>
            </p>
        </div>
    </details>
</div>
