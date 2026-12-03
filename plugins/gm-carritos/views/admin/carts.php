<?php
/**
 * AIFEC — GM abandoned carts: los carritos guardados, con sus filtros, el envío a mano y la limpieza.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<int,array<string,mixed>> $rows
 * @var array<string,int>              $counts
 * @var array<string,string>           $filters
 * @var array<string,mixed>            $pager
 * @var bool                           $can
 */

declare(strict_types=1);

use Aifec\Admin\Admin;
use Gm\Carritos\Config;
use Gm\Carritos\Labels;

$statuses = ['' => t('All'), 'active' => t('Active'), 'recovered' => t('Recovered'), 'closed' => t('Closed'), 'unsubscribed' => t('Unsubscribed')];
$sends = ['' => t('All sendings'), 'none' => t('Nothing sent'), 'some' => t('Something sent'), '8' => '8 h', '24' => '24 h', '48' => '48 h', '72' => '72 h'];
$next = app()->site()->basePath . '/admin/gm-carritos/carritos?' . http_build_query(array_filter($filters + ['page' => (string) $pager['page']], 'strlen'));
?>
<form method="get" action="<?= e(app()->url()->plain('/admin/gm-carritos/carritos')) ?>" class="af-toolbar">
    <label class="af-label" for="gmc-status"><?= e(t('Status')) ?></label>
    <select class="af-select" id="gmc-status" name="status">
<?php foreach ($statuses as $value => $label) : ?>
        <option value="<?= e((string) $value) ?>"<?= attrs(['selected' => $filters['status'] === (string) $value]) ?>><?= e($label . ' (' . (int) ($counts[$value] ?? 0) . ')') ?></option>
<?php endforeach; ?>
    </select>
    <label class="af-label" for="gmc-sends"><?= e(t('Sendings')) ?></label>
    <select class="af-select" id="gmc-sends" name="sends">
<?php foreach ($sends as $value => $label) : ?>
        <option value="<?= e((string) $value) ?>"<?= attrs(['selected' => $filters['sends'] === (string) $value]) ?>><?= e($label) ?></option>
<?php endforeach; ?>
    </select>
    <input class="af-input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('Email or cart number')) ?>" aria-label="<?= e(t('Email or cart number')) ?>">
    <button type="submit" class="af-btn"><?= e(t('Filter')) ?></button>
</form>
<?php if ($can) : ?>
<form method="post" action="<?= e(app()->url()->plain('/admin/gm-carritos/carritos/limpiar')) ?>" class="af-toolbar" data-af-confirm="<?= e(t('Every cart worth nothing will be deleted together with its scheduled reminders. Continue?')) ?>">
    <?= Admin::tokenField(app()) ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <button type="submit" class="af-btn af-btn-sm af-btn-ghost"><?= e(t('Delete carts worth nothing')) ?></button>
</form>
<?php endif; ?>
<?php if ($rows === []) : ?>
<div class="af-card af-empty"><p><?= e(t('There are no carts yet.')) ?></p></div>
<?php else : ?>
<div class="af-table-wrap">
<table class="af-table">
    <thead>
    <tr>
        <th><?= e(t('ID')) ?></th>
        <th><?= e(t('Email')) ?></th>
        <th><?= e(t('Phone')) ?></th>
        <th><?= e(t('Customer type')) ?></th>
        <th><?= e(t('Permission')) ?></th>
        <th class="af-num"><?= e(t('Cart')) ?></th>
        <th class="af-num"><?= e(t('Items')) ?></th>
        <th class="af-num"><?= e(t('Total')) ?></th>
        <th><?= e(t('Status')) ?></th>
        <th><?= e(t('Sent')) ?></th>
<?php if ($can) : ?>
        <th><?= e(t('Send now')) ?></th>
<?php endif; ?>
        <th><?= e(t('Updated')) ?></th>
        <th><?= e(t('Created')) ?></th>
    </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $row) : ?>
<?php
    $status = Labels::cartStatus((string) $row['status']);
    $permission = Labels::permission((string) $row['permission']);
    $id = (int) $row['id'];
?>
    <tr>
        <td class="af-num"><?= (int) $id ?></td>
        <td><?= e((string) $row['email']) ?></td>
        <td class="af-nowrap">
<?php if ((string) $row['wa'] !== '') : ?>
            <a href="<?= e('https://wa.me/' . preg_replace('/\D+/', '', (string) $row['wa'])) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) $row['phone']) ?></a>
<?php else : ?>
            <?= e((string) $row['phone'] !== '' ? (string) $row['phone'] : '—') ?>
<?php endif; ?>
        </td>
        <td><?= e((int) $row['customer_id'] > 0 ? t('Customer') : t('Guest')) ?></td>
        <td><?= Admin::badge($permission[0], $permission[1]) ?></td>
        <td class="af-num"><?= (int) $row['cart_id'] ?></td>
        <td class="af-num"><?= (int) $row['items'] ?></td>
        <td class="af-num af-nowrap"><?= e(app()->i18n()->money((int) $row['total'], (string) $row['currency'])) ?></td>
        <td><?= Admin::badge($status[0], $status[1]) ?></td>
        <td class="af-nowrap">
<?php foreach ($row['badges'] as $badge) : ?>
            <?= Admin::badge((int) $badge['step'] . ' h' . ($badge['channel'] === 'whatsapp' ? ' WA' : ''), 'ok') ?>
<?php endforeach; ?>
<?php if ($row['badges'] === []) : ?>
            —
<?php endif; ?>
        </td>
<?php if ($can) : ?>
        <td class="af-nowrap">
            <form method="post" action="<?= e(app()->url()->plain('/admin/gm-carritos/carritos/enviar')) ?>" class="af-inline" data-af-confirm="<?= e(t('Send the reminder of the chosen stage to cart #{id} by email?', ['id' => $id])) ?>">
                <?= Admin::tokenField(app()) ?>
                <input type="hidden" name="id" value="<?= (int) $id ?>">
                <input type="hidden" name="next" value="<?= e($next) ?>">
                <select class="af-select" name="step" aria-label="<?= e(t('Stage')) ?>">
<?php foreach (Config::STEPS as $step) : ?>
                    <option value="<?= (int) $step ?>"><?= (int) $step ?> h</option>
<?php endforeach; ?>
                </select>
                <button type="submit" class="af-btn af-btn-sm"><?= e(t('Send')) ?></button>
            </form>
            <form method="post" action="<?= e(app()->url()->plain('/admin/gm-carritos/carritos/actualizar')) ?>" class="af-inline">
                <?= Admin::tokenField(app()) ?>
                <input type="hidden" name="id" value="<?= (int) $id ?>">
                <input type="hidden" name="next" value="<?= e($next) ?>">
                <button type="submit" class="af-btn af-btn-sm af-btn-ghost"><?= e(t('Refresh')) ?></button>
            </form>
        </td>
<?php endif; ?>
        <td class="af-nowrap af-small"><?= e((string) $row['updated_at']) ?></td>
        <td class="af-nowrap af-small"><?= e((string) $row['created_at']) ?></td>
    </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->partial('gm-carritos::admin/pager', ['pager' => $pager]) ?>
<?php endif; ?>
