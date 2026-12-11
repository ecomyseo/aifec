<?php
/**
 * AIFEC — SEO IA Connect: conexión y estado.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var bool                           $connected
 * @var bool                           $can
 * @var bool                           $stopped
 * @var bool                           $secure
 * @var int                            $site
 * @var int                            $lastSync
 * @var int                            $sent
 * @var int                            $queued
 * @var int                            $skippedCount
 * @var array<string,mixed>            $remote
 * @var array<string,mixed>            $progress
 * @var array<string,mixed>            $error
 * @var array<string,mixed>            $notice
 * @var array<int,array<string,mixed>> $skipped
 */

declare(strict_types=1);

use Aifec\Admin\Admin;
use Plugins\SeoIaConnect\AdminController;
use Plugins\SeoIaConnect\Config;

$action = static function (string $path): string {
    return app()->url()->plain('/admin/seo-ia-connect/' . $path);
};
$when = static function (int $time): string {
    return $time > 0 ? (new DateTime('@' . $time))->setTimezone(Config::timezone(app()))->format('d/m/Y H:i') : '—';
};
?>
<?php if (!empty($notice['version']) && version_compare((string) $notice['version'], Config::VERSION, '>')) : ?>
<div class="af-alert">
    <?= e(t('Version {version} of this plugin is available.', ['version' => (string) $notice['version']])) ?>
    <?php if (!empty($notice['download'])) : ?><a href="<?= e((string) $notice['download']) ?>" rel="noopener"><?= e(t('Download')) ?></a><?php endif; ?>
</div>
<?php endif; ?>
<?php if (!$connected) : ?>
<div class="af-card"><div class="af-card-body">
    <p><?= e(t('Paste the connection key from your Sistema SEO IA panel. It starts with SEOIA1.')) ?></p>
    <?php if ($can) : ?>
    <form method="post" action="<?= e($action('conectar')) ?>">
        <?= Admin::tokenField(app()) ?>
        <label class="af-label" for="sic-key"><?= e(t('Connection key')) ?></label>
        <input class="af-input" type="password" id="sic-key" name="key" required autocomplete="off">
        <p><button type="submit" class="af-btn af-btn-primary"><?= e(t('Connect')) ?></button></p>
    </form>
    <?php endif; ?>
    <p class="af-small"><?= e(t('Once connected, the shop sends its catalogue and the daily sales totals per product for the last twelve months. No customer data is sent.')) ?></p>
</div></div>
<?php else : ?>
<?php if ($stopped) : ?><div class="af-alert"><?= e(t('Total stop is on: no change from the platform is applied.')) ?></div><?php endif; ?>
<?php if (!$secure) : ?><div class="af-alert"><?= e(t('The shop has no fixed https address, so the platform cannot notify it. It will still work with the scheduled task.')) ?></div><?php endif; ?>
<?php if (($progress['warning'] ?? '') === 'limite_productos') : ?><div class="af-alert"><?= e(t('Your plan does not cover all your products: some are not being analysed.')) ?></div><?php endif; ?>
<div class="af-table-wrap">
<table class="af-table">
    <thead><tr><th><?= e(t('Item')) ?></th><th><?= e(t('Value')) ?></th></tr></thead>
    <tbody>
        <tr><td><?= e(t('Site')) ?></td><td><?= e((string) ($remote['nombre'] ?? '#' . $site)) ?></td></tr>
        <?php if (!empty($remote['plan'])) : ?><tr><td><?= e(t('Plan')) ?></td><td><?= e((string) $remote['plan']) ?></td></tr><?php endif; ?>
        <tr><td><?= e(t('Last send')) ?></td><td><?= e($when($lastSync)) ?></td></tr>
        <tr><td><?= e(t('Items in the last full send')) ?></td><td><?= e((string) $sent) ?></td></tr>
        <?php if (!empty($progress['active'])) : ?><tr><td><?= e(t('Full send in progress')) ?></td><td><?= e((int) ($progress['read'] ?? 0) . ' / ' . (int) ($progress['total'] ?? 0)) ?></td></tr><?php endif; ?>
        <tr><td><?= e(t('Changes waiting to be sent')) ?></td><td><?= e((string) $queued) ?></td></tr>
        <tr><td><?= e(t('Skipped items')) ?></td><td><?= e((string) $skippedCount) ?></td></tr>
        <tr><td><?= e(t('Last error')) ?></td><td><?= e($error === [] ? t('None') : AdminController::reason((string) $error['code']) . ' (' . $when((int) $error['at']) . ')') ?></td></tr>
    </tbody>
</table>
</div>
<?php if ($can) : ?>
<div class="af-toolbar">
    <?php foreach (['enviar' => t('Send now'), 'probar' => t('Test connection'), 'releer' => t('Read the whole catalogue again')] as $path => $label) : ?>
    <form method="post" action="<?= e($action($path)) ?>">
        <?= Admin::tokenField(app()) ?>
        <button type="submit" class="af-btn<?= e($path === 'enviar' ? ' af-btn-primary' : '') ?>"><?= e($label) ?></button>
    </form>
    <?php endforeach; ?>
    <form method="post" action="<?= e($action('desconectar')) ?>" data-af-confirm="<?= e(t('Disconnect the shop and delete the key?')) ?>">
        <?= Admin::tokenField(app()) ?>
        <button type="submit" class="af-btn af-btn-danger"><?= e(t('Disconnect')) ?></button>
    </form>
</div>
<?php endif; ?>
<?php if ($skipped !== []) : ?>
<div class="af-table-wrap">
<table class="af-table">
    <thead><tr><th><?= e(t('Skipped item')) ?></th><th><?= e(t('Reason')) ?></th><th><?= e(t('Date')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($skipped as $row) : ?>
        <tr><td><?= e($row['element_type'] . ' ' . $row['element_id']) ?></td><td><?= e((string) $row['reason']) ?></td><td><?= e((string) $row['created_at']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php endif; ?>
