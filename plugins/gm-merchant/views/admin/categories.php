<?php
/**
 * AIFEC — GM Google Merchant Center: categorías de la tienda y su categoría de Google.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<int,array<string,mixed>> $rows
 * @var array<string,int>              $totals
 * @var array<int,string>              $taxonomy
 * @var string                         $search
 * @var string                         $show
 * @var int                            $page
 * @var int                            $pages
 * @var string                         $feed_url
 * @var int                            $feed_time
 * @var bool                           $ai
 * @var bool                           $can
 */

declare(strict_types=1);

use Aifec\Admin\Admin;

$sources = ['ai' => t('AI'), 'auto' => t('By name'), 'manual' => t('By hand'), 'none' => t('No match')];
$link = static function (int $to) use ($search, $show): string {
    return app()->url()->plain('/admin/gm-merchant', array_filter(['q' => $search, 'show' => $show, 'page' => (string) $to], 'strlen'));
};
?>
<div class="af-card">
    <p><?= e(t('Feed address for Google Merchant Center:')) ?> <a href="<?= e($feed_url) ?>" target="_blank" rel="noopener"><?= e($feed_url) ?></a></p>
    <p><?= e($feed_time > 0 ? t('Last built: {date}', ['date' => date('d/m/Y H:i', $feed_time)]) : t('It has not been built yet.')) ?></p>
    <p><?= e(t('{categories} categories with products: {mapped} with a Google category, {unmapped} without one and {excluded} left out of the feed.', $totals)) ?></p>
    <?php if (!$ai) : ?>
    <p><?= e(t('The AI of the shop is off: the automatic link only works when the names match.')) ?></p>
    <?php endif ?>
    <?php if ($can) : ?>
    <form method="post" action="<?= e(app()->url()->plain('/admin/gm-merchant/asociar')) ?>" class="af-inline">
        <?= Admin::tokenField(app()) ?>
        <button type="submit" class="af-btn"><?= e(t('Link the new categories')) ?></button>
    </form>
    <form method="post" action="<?= e(app()->url()->plain('/admin/gm-merchant/asociar')) ?>" class="af-inline" data-af-confirm="<?= e(t('Every automatic link will be chosen again. The ones set by hand are kept. Continue?')) ?>">
        <?= Admin::tokenField(app()) ?>
        <input type="hidden" name="again" value="1">
        <button type="submit" class="af-btn af-btn-ghost"><?= e(t('Link all again')) ?></button>
    </form>
    <form method="post" action="<?= e(app()->url()->plain('/admin/gm-merchant/feed')) ?>" class="af-inline">
        <?= Admin::tokenField(app()) ?>
        <button type="submit" class="af-btn af-btn-ghost"><?= e(t('Rebuild the feed')) ?></button>
    </form>
    <?php endif ?>
</div>

<form method="get" action="<?= e(app()->url()->plain('/admin/gm-merchant')) ?>" class="af-toolbar">
    <label class="af-label" for="gmm-q"><?= e(t('Category')) ?></label>
    <input class="af-input" id="gmm-q" type="search" name="q" value="<?= e($search) ?>">
    <label class="af-label" for="gmm-show"><?= e(t('Show')) ?></label>
    <select class="af-select" id="gmm-show" name="show">
        <option value=""><?= e(t('All')) ?></option>
        <option value="unmapped"<?= attrs(['selected' => $show === 'unmapped']) ?>><?= e(t('Without a Google category')) ?></option>
        <option value="excluded"<?= attrs(['selected' => $show === 'excluded']) ?>><?= e(t('Left out of the feed')) ?></option>
        <option value="manual"<?= attrs(['selected' => $show === 'manual']) ?>><?= e(t('Set by hand')) ?></option>
    </select>
    <button type="submit" class="af-btn"><?= e(t('Filter')) ?></button>
</form>

<?php if ($rows === []) : ?>
<div class="af-card af-empty"><p><?= e(t('There are no categories to show.')) ?></p></div>
<?php else : ?>
<form method="post" action="<?= e(app()->url()->plain('/admin/gm-merchant')) ?>">
    <?= Admin::tokenField(app()) ?>
    <datalist id="gmm-taxonomy">
        <?php foreach ($taxonomy as $id => $path) : ?>
        <option value="<?= e($id . ' - ' . $path) ?>"></option>
        <?php endforeach ?>
    </datalist>
    <div class="af-table-wrap">
    <table class="af-table">
        <thead>
        <tr>
            <th><?= e(t('Shop category')) ?></th>
            <th class="af-num"><?= e(t('Products')) ?></th>
            <th><?= e(t('Google category')) ?></th>
            <th><?= e(t('Chosen')) ?></th>
            <th><?= e(t('Leave out')) ?></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row) : ?>
        <tr>
            <td><?= e($row['path']) ?></td>
            <td class="af-num"><?= e((string) $row['products']) ?></td>
            <td>
                <input class="af-input" type="text" list="gmm-taxonomy" name="google[<?= (int) $row['id'] ?>]"
                    value="<?= e($row['own'] > 0 && isset($taxonomy[$row['own']]) ? $row['own'] . ' - ' . $taxonomy[$row['own']] : '') ?>"
                    aria-label="<?= e(t('Google category of {name}', ['name' => $row['path']])) ?>"
                    <?= attrs(['disabled' => !$can]) ?>>
                <?php if ($row['own'] === 0 && $row['google'] > 0 && isset($taxonomy[$row['google']])) : ?>
                <small><?= e(t('Inherited: {name}', ['name' => $taxonomy[$row['google']]])) ?></small>
                <?php endif ?>
            </td>
            <td><?= e($sources[$row['source']] ?? '') ?></td>
            <td>
                <input type="checkbox" name="excluded[<?= (int) $row['id'] ?>]" value="1"
                    aria-label="<?= e(t('Leave {name} out of the feed', ['name' => $row['path']])) ?>"
                    <?= attrs(['checked' => $row['own_excluded'], 'disabled' => !$can]) ?>>
                <?php if ($row['excluded'] && !$row['own_excluded']) : ?>
                <small><?= e(t('By its parent category')) ?></small>
                <?php endif ?>
            </td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    </div>
    <?php if ($can) : ?>
    <p><button type="submit" class="af-btn"><?= e(t('Save changes')) ?></button></p>
    <?php endif ?>
</form>
<?php if ($pages > 1) : ?>
<p class="af-toolbar">
    <?php if ($page > 1) : ?><a class="af-btn af-btn-sm af-btn-ghost" href="<?= e($link($page - 1)) ?>"><?= e(t('Previous')) ?></a><?php endif ?>
    <span><?= e(t('Page {page} of {pages}', ['page' => $page, 'pages' => $pages])) ?></span>
    <?php if ($page < $pages) : ?><a class="af-btn af-btn-sm af-btn-ghost" href="<?= e($link($page + 1)) ?>"><?= e(t('Next')) ?></a><?php endif ?>
</p>
<?php endif ?>
<?php endif ?>
