<?php
/**
 * AIFEC — GM abandoned carts: un aviso al volver desde un correo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed>          $page
 * @var array<int,array<int,string>> $messages
 * @var string                       $title
 * @var string                       $text
 */

declare(strict_types=1);

$this->layout('layout', ['page' => $page]);
?>
<div class="af-container af-section">
    <h1 class="af-title"><?= e($title) ?></h1>
    <?= $this->partial('partials/messages', ['messages' => $messages]) ?>
    <div class="af-card af-stack">
        <p><?= e($text) ?></p>
        <p><a class="af-btn af-btn-primary" href="<?= e(app()->url()->to('/')) ?>"><?= e(t('Go to the store')) ?></a></p>
    </div>
</div>
