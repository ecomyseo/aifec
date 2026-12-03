<?php
/**
 * AIFEC — GM abandoned carts: el pie de las listas largas.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array{total:int,page:int,pages:int,prev:string,next:string} $pager
 */

declare(strict_types=1);

?>
<div class="af-pagination">
    <span class="af-muted"><?= e(t('{total} rows · page {page} of {pages}', ['total' => $pager['total'], 'page' => $pager['page'], 'pages' => $pager['pages']])) ?></span>
<?php if ($pager['prev'] !== '') : ?>
    <a class="af-btn af-btn-sm" href="<?= e($pager['prev']) ?>"><?= e(t('Previous')) ?></a>
<?php endif; ?>
<?php if ($pager['next'] !== '') : ?>
    <a class="af-btn af-btn-sm" href="<?= e($pager['next']) ?>"><?= e(t('Next')) ?></a>
<?php endif; ?>
</div>
