<?php
/**
 * AIFEC — GM abandoned carts: los recordatorios programados y enviados.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<int,array<string,mixed>> $rows
 * @var array<string,string>           $filters
 * @var bool                           $track
 * @var array<string,mixed>            $pager
 */

declare(strict_types=1);

use Aifec\Admin\Admin;
use Gm\Carritos\Config;
use Gm\Carritos\Labels;

$shows = ['' => t('All'), 'pending' => t('Pending'), 'sent' => t('Sent'), 'opened' => t('Opened'), 'clicked' => t('Clicked')];
$designs = Labels::designs();
?>
<form method="get" action="<?= e(app()->url()->plain('/admin/gm-carritos/envios')) ?>" class="af-toolbar">
    <label class="af-label" for="gmc-show"><?= e(t('Show')) ?></label>
    <select class="af-select" id="gmc-show" name="show">
<?php foreach ($shows as $value => $label) : ?>
        <option value="<?= e((string) $value) ?>"<?= attrs(['selected' => $filters['show'] === (string) $value]) ?>><?= e($label) ?></option>
<?php endforeach; ?>
    </select>
    <label class="af-label" for="gmc-step"><?= e(t('Stage')) ?></label>
    <select class="af-select" id="gmc-step" name="step">
        <option value=""><?= e(t('Any stage')) ?></option>
<?php foreach (Config::STEPS as $step) : ?>
        <option value="<?= (int) $step ?>"<?= attrs(['selected' => $filters['step'] === (string) $step]) ?>><?= (int) $step ?> h</option>
<?php endforeach; ?>
    </select>
    <button type="submit" class="af-btn"><?= e(t('Filter')) ?></button>
</form>
<?php if ($rows === []) : ?>
<div class="af-card af-empty"><p><?= e(t('There are no reminders scheduled yet. The scheduled task creates them when a cart has been idle for eight hours.')) ?></p></div>
<?php else : ?>
<div class="af-table-wrap">
<table class="af-table">
    <thead>
    <tr>
        <th><?= e(t('ID')) ?></th>
        <th class="af-num"><?= e(t('Cart')) ?></th>
        <th><?= e(t('Email')) ?></th>
        <th><?= e(t('Stage')) ?></th>
        <th><?= e(t('Design')) ?></th>
        <th><?= e(t('Subject')) ?></th>
        <th><?= e(t('AI')) ?></th>
        <th><?= e(t('Scheduled')) ?></th>
        <th><?= e(t('Sent')) ?></th>
        <th><?= e(t('Opened')) ?></th>
        <th><?= e(t('Clicked')) ?></th>
    </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $row) : ?>
<?php
    $status = Labels::sendStatus((string) $row['status']);
    $design = (string) ($row['design'] ?? '');
    $reason = (string) ($row['reason'] ?? '');
?>
    <tr>
        <td class="af-num"><?= (int) $row['id'] ?></td>
        <td class="af-num"><?= e($row['cart_id'] !== null ? (int) $row['cart_id'] : '—') ?></td>
        <td><?= e((string) ($row['email'] ?? '') !== '' ? (string) $row['email'] : '—') ?></td>
        <td class="af-nowrap"><?= (int) $row['step'] ?> h<?= e($row['channel'] === 'whatsapp' ? ' · WhatsApp' : '') ?></td>
        <td><?= e(isset($designs[$design]) ? $designs[$design] : '—') ?></td>
        <td><?= e((string) ($row['subject'] ?? '') !== '' ? (string) $row['subject'] : '—') ?></td>
        <td><?= e((int) ($row['ai'] ?? 0) === 1 ? t('Yes') : t('No')) ?></td>
        <td class="af-nowrap af-small"><?= e((string) ($row['scheduled_at'] ?? '')) ?></td>
        <td class="af-small">
<?php if ((string) ($row['sent_at'] ?? '') !== '') : ?>
            <?= e((string) $row['sent_at']) ?>
<?php else : ?>
            <?= Admin::badge($status[0], $status[1]) ?>
<?php if ($reason !== '') : ?>
            <br><span class="af-muted"><?= e(Labels::reason($reason)) ?></span>
<?php endif; ?>
<?php endif; ?>
        </td>
        <td class="af-nowrap af-small"><?= e($track && (string) ($row['opened_at'] ?? '') !== '' ? (string) $row['opened_at'] : '—') ?></td>
        <td class="af-nowrap af-small"><?= e((string) ($row['clicked_at'] ?? '') !== '' ? (string) $row['clicked_at'] : '—') ?></td>
    </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->partial('gm-carritos::admin/pager', ['pager' => $pager]) ?>
<?php endif; ?>
