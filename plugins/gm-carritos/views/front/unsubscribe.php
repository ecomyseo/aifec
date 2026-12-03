<?php
/**
 * AIFEC — GM abandoned carts: la baja de los recordatorios.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed>          $page
 * @var array<int,array<int,string>> $messages
 * @var string                       $title
 * @var string                       $state     ask|done|error|invalid
 * @var string                       $token
 */

declare(strict_types=1);

$this->layout('layout', ['page' => $page]);
?>
<div class="af-container af-section">
    <h1 class="af-title"><?= e($title) ?></h1>
    <?= $this->partial('partials/messages', ['messages' => $messages]) ?>
    <div class="af-card af-stack">
<?php if ($state === 'ask') : ?>
        <p><?= e(t('Press the button to stop receiving cart reminders.')) ?></p>
        <form method="post" action="<?= e(app()->url()->to('/gm-carritos/baja')) ?>">
            <input type="hidden" name="t" value="<?= e($token) ?>">
            <button type="submit" class="af-btn af-btn-primary"><?= e(t('Confirm unsubscription')) ?></button>
        </form>
<?php elseif ($state === 'done') : ?>
        <p role="status"><?= e(t('You have been unsubscribed. You will not receive recovery emails again.')) ?></p>
<?php elseif ($state === 'error') : ?>
        <p role="alert"><?= e(t('The unsubscription could not be completed. Please try again later.')) ?></p>
<?php else : ?>
        <p><?= e(t('This link is not valid or has expired.')) ?></p>
<?php endif; ?>
    </div>
</div>
