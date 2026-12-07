<?php
/**
 * AIFEC — borrar mis datos: pedir el enlace, confirmar y resultado.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed>          $page
 * @var array<int,array<int,string>> $messages
 * @var string                       $state    form|sent|confirm|done|invalid
 * @var string                       $key      ficha del enlace (solo en «confirm»)
 * @var string                       $email    dirección del enlace (solo en «confirm»)
 */

declare(strict_types=1);

$this->layout('layout', ['page' => $page]);
?>
<div class="af-container af-section">
    <h1 class="af-title"><?= e($page['title']) ?></h1>
    <?= $this->partial('partials/messages', ['messages' => $messages]) ?>
    <div class="af-card af-stack">
<?php if ($state === 'sent') : ?>
        <p role="status"><?= e(t('Check your email: we have sent you a link to confirm. It works for 24 hours.')) ?></p>
<?php elseif ($state === 'done') : ?>
        <p role="status"><?= e(t('Done. Your personal data has been deleted.')) ?></p>
        <p><?= e(t('We keep only the orders and invoices that the law obliges us to keep.')) ?></p>
<?php else : ?>
<?php if ($state === 'invalid') : ?>
        <p role="alert"><?= e(t('This link is no longer valid. Ask for a new one below.')) ?></p>
<?php endif; ?>
        <p><strong><?= e(t('What we delete')) ?></strong><br><?= e(t('Your account, addresses, saved carts, reminders, form messages and the emails we keep about you. Your reviews stay without your name.')) ?></p>
        <p><strong><?= e(t('What we must keep')) ?></strong><br><?= e(t('Paid orders and their invoices, for the time the law requires. Orders still on the way keep the delivery address until they arrive, but you will get no more emails about them.')) ?></p>
<?php if ($state === 'confirm') : ?>
        <form method="post" action="<?= e(route('account.erase.confirm', ['token' => $key])) ?>" class="af-stack">
            <p><?= e(t('You are about to delete the data of {email}. This cannot be undone.', ['email' => $email])) ?></p>
            <button type="submit" class="af-btn af-btn-primary"><?= e(t('Delete my data now')) ?></button>
        </form>
<?php else : ?>
        <form method="post" action="<?= e(route('account.erase')) ?>" class="af-stack">
            <?= $this->partial('customers::front/field', ['id' => 'cu-erase-email', 'name' => 'email', 'label' => t('Email'), 'type' => 'email', 'autocomplete' => 'email', 'required' => true, 'max' => 191]) ?>
            <button type="submit" class="af-btn af-btn-primary"><?= e(t('Send me the link')) ?></button>
        </form>
<?php endif; ?>
<?php endif; ?>
    </div>
</div>
