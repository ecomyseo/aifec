<?php
/**
 * AIFEC — GM abandoned carts: el registro de lo que ha hecho el plugin.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<int,array<string,mixed>> $rows
 * @var string                         $level
 * @var array<string,mixed>            $pager
 */

declare(strict_types=1);

use Aifec\Admin\Admin;

?>
<form method="get" action="<?= e(app()->url()->plain('/admin/gm-carritos/registro')) ?>" class="af-toolbar">
    <label class="af-label" for="gmc-level"><?= e(t('Show')) ?></label>
    <select class="af-select" id="gmc-level" name="level">
        <option value=""><?= e(t('All')) ?></option>
        <option value="error"<?= attrs(['selected' => $level === 'error']) ?>><?= e(t('Only errors')) ?></option>
    </select>
    <button type="submit" class="af-btn"><?= e(t('Filter')) ?></button>
</form>
<?php if ($rows === []) : ?>
<div class="af-card af-empty"><p><?= e(t('Nothing has been recorded yet.')) ?></p></div>
<?php else : ?>
<div class="af-table-wrap">
<table class="af-table">
    <thead>
    <tr>
        <th><?= e(t('Date')) ?></th>
        <th><?= e(t('Level')) ?></th>
        <th><?= e(t('Event')) ?></th>
        <th><?= e(t('Detail')) ?></th>
        <th class="af-num"><?= e(t('Reference')) ?></th>
    </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $row) : ?>
    <tr>
        <td class="af-nowrap af-small"><?= e((string) $row['created_at']) ?></td>
        <td><?= Admin::badge((string) $row['level'], (string) $row['level'] === 'error' ? 'bad' : 'info') ?></td>
        <td><?= e((string) $row['event']) ?></td>
        <td class="af-small"><?= e((string) $row['message']) ?></td>
        <td class="af-num"><?= e($row['ref_id'] !== null ? (int) $row['ref_id'] : '—') ?></td>
    </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->partial('gm-carritos::admin/pager', ['pager' => $pager]) ?>
<?php endif; ?>
