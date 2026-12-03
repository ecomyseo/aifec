<?php
/**
 * AIFEC — GM abandoned carts: ya hay otro carrito; se pregunta antes de añadirle los productos del correo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed>          $page
 * @var array<int,array<int,string>> $messages
 * @var string                       $title
 * @var string                       $token
 */

declare(strict_types=1);

$this->layout('layout', ['page' => $page]);
?>
<div class="af-container af-section">
    <h1 class="af-title"><?= e($title) ?></h1>
    <?= $this->partial('partials/messages', ['messages' => $messages]) ?>
    <div class="af-card af-stack">
        <p><?= e(t('Your cart already has other products. Do you want to add the ones from the email?')) ?></p>
        <form method="post" action="<?= e(app()->url()->to('/gm-carritos/volver')) ?>">
            <input type="hidden" name="t" value="<?= e($token) ?>">
            <button type="submit" class="af-btn af-btn-primary"><?= e(t('Add those products')) ?></button>
            <a class="af-btn" href="<?= e(app()->url()->route('cart')) ?>"><?= e(t('Keep my cart as it is')) ?></a>
        </form>
    </div>
</div>
