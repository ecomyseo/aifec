<?php
/**
 * AIFEC — GM abandoned carts: la reactivación de clientes que hace tiempo que no compran.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var bool                           $enabled
 * @var int                            $days
 * @var int                            $pending
 * @var int                            $sent
 * @var array<int,array<string,mixed>> $rows
 * @var array<string,mixed>            $pager
 */

declare(strict_types=1);

use Aifec\Admin\Admin;
use Gm\Carritos\Labels;

$stats = [
    [t('Status'), $enabled ? t('On') : t('Off')],
    [t('Days since the last order'), (string) $days],
    [t('Waiting'), (string) $pending],
    [t('Sent'), (string) $sent],
];
?>
<div class="af-grid">
<?php foreach ($stats as $stat) : ?>
    <div class="af-col-3">
        <div class="af-card af-stat">
            <div class="af-stat-label"><?= e($stat[0]) ?></div>
            <div class="af-stat-value"><?= e($stat[1]) ?></div>
        </div>
    </div>
<?php endforeach; ?>
</div>
<div class="af-card">
    <div class="af-card-head"><h2><?= e(t('When a customer is written to')) ?></h2></div>
    <div class="af-card-body">
        <ul>
            <li><?= e(t('Only customers who pay an order while the win-back is on: earlier orders are never picked up.')) ?></li>
            <li><?= e(t('Only if they have accepted your news and have not unsubscribed.')) ?></li>
            <li><?= e(t('{days} days after that order, if they have not ordered again.', ['days' => $days])) ?></li>
            <li><?= e(t('Never more than once every 90 days.')) ?></li>
        </ul>
    </div>
</div>
<?php if ($rows === []) : ?>
<div class="af-card af-empty"><p><?= e(t('No customer is waiting or has been written to yet.')) ?></p></div>
<?php else : ?>
<div class="af-table-wrap">
<table class="af-table">
    <thead>
    <tr>
        <th><?= e(t('ID')) ?></th>
        <th><?= e(t('Customer')) ?></th>
        <th><?= e(t('Email')) ?></th>
        <th class="af-num"><?= e(t('Last order')) ?></th>
        <th><?= e(t('Due on')) ?></th>
        <th><?= e(t('Last contact')) ?></th>
        <th><?= e(t('Status')) ?></th>
        <th><?= e(t('AI')) ?></th>
    </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $row) : ?>
<?php
    $status = Labels::sendStatus((string) $row['status']);
    $reason = (string) ($row['reason'] ?? '');
?>
    <tr>
        <td class="af-num"><?= (int) $row['id'] ?></td>
        <td><?= e((string) ($row['name'] ?? '') !== '' ? (string) $row['name'] : '—') ?></td>
        <td><?= e((string) $row['email']) ?></td>
        <td class="af-num"><?= e((int) ($row['order_id'] ?? 0) > 0 ? (int) $row['order_id'] : '—') ?></td>
        <td class="af-nowrap af-small"><?= e((string) ($row['due_at'] ?? '')) ?></td>
        <td class="af-nowrap af-small"><?= e((string) ($row['last_contact_at'] ?? '') !== '' ? (string) $row['last_contact_at'] : '—') ?></td>
        <td>
            <?= Admin::badge($status[0], $status[1]) ?>
<?php if ($reason !== '') : ?>
            <br><span class="af-muted af-small"><?= e(Labels::reason($reason)) ?></span>
<?php endif; ?>
        </td>
        <td><?= e((int) ($row['ai'] ?? 0) === 1 ? t('Yes') : t('No')) ?></td>
    </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->partial('gm-carritos::admin/pager', ['pager' => $pager]) ?>
<?php endif; ?>
