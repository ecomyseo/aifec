<?php
/**
 * AIFEC — SEO IA Connect: los cambios aplicados y cómo deshacerlos.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<int,array<string,mixed>> $rows
 * @var int                            $page
 * @var int                            $pages
 * @var bool                           $can
 */

declare(strict_types=1);

use Aifec\Admin\Admin;

$short = static function (string $text): string {
    $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));

    return mb_strlen($text, 'UTF-8') > 140 ? mb_substr($text, 0, 140, 'UTF-8') . '…' : ($text === '' ? '—' : $text);
};
?>
<?php if ($rows === []) : ?>
<div class="af-card af-empty"><p><?= e(t('No change has been applied yet.')) ?></p></div>
<?php else : ?>
<div class="af-table-wrap">
<table class="af-table">
    <thead>
    <tr>
        <th><?= e(t('Date')) ?></th>
        <th><?= e(t('Item')) ?></th>
        <th><?= e(t('Field')) ?></th>
        <th><?= e(t('Before')) ?></th>
        <th><?= e(t('After')) ?></th>
        <th><?= e(t('Action')) ?></th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $row) : ?>
    <tr>
        <td class="af-small"><?= e((string) $row['created_at']) ?> UTC</td>
        <td><?= e($row['element_type'] . ' ' . $row['element_id'] . ' (' . $row['lang'] . ')') ?></td>
        <td><?= e((string) $row['field']) ?></td>
        <td class="af-small"><?= e($short((string) $row['old_value'])) ?></td>
        <td class="af-small"><?= e($short((string) $row['new_value'])) ?></td>
        <td>
            <?php if ((int) $row['undone'] === 1) : ?>
            <?= e(t('Undone')) ?>
            <?php elseif ($can) : ?>
            <?php foreach (['0' => t('Undo'), '1' => t('Undo anyway')] as $force => $label) : ?>
            <form method="post" action="<?= e(app()->url()->plain('/admin/seo-ia-connect/historial/' . (int) $row['id'] . '/deshacer')) ?>" data-af-confirm="<?= e(t('Put the previous value back?')) ?>">
                <?= Admin::tokenField(app()) ?>
                <input type="hidden" name="force" value="<?= e((string) $force) ?>">
                <button type="submit" class="af-btn af-btn-sm<?= e((string) $force === '1' ? ' af-btn-ghost' : '') ?>"><?= e($label) ?></button>
            </form>
            <?php endforeach; ?>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php if ($pages > 1) : ?>
<p>
    <?php if ($page > 1) : ?><a class="af-btn af-btn-sm" href="<?= e(app()->url()->plain('/admin/seo-ia-connect/historial', ['p' => $page - 1])) ?>"><?= e(t('Previous')) ?></a><?php endif; ?>
    <span class="af-small"><?= e($page . ' / ' . $pages) ?></span>
    <?php if ($page < $pages) : ?><a class="af-btn af-btn-sm" href="<?= e(app()->url()->plain('/admin/seo-ia-connect/historial', ['p' => $page + 1])) ?>"><?= e(t('Next')) ?></a><?php endif; ?>
</p>
<?php endif; ?>
<?php endif; ?>
