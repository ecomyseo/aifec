<?php
/**
 * AIFEC — la baja de los correos publicitarios.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed>          $page
 * @var array<int,array<int,string>> $messages
 * @var string                       $title
 * @var string                       $state     form|ask|done|invalid
 * @var string                       $token
 * @var string                       $masked    dirección tapada del enlace
 * @var string                       $deleteUrl página para borrar los datos, o ''
 */

declare(strict_types=1);

$this->layout('layout', ['page' => $page]);
?>
<div class="af-container af-section">
    <h1 class="af-title"><?= e($title) ?></h1>
    <?= $this->partial('partials/messages', ['messages' => $messages]) ?>
    <div class="af-card af-stack">
<?php if ($state === 'done') : ?>
        <p role="status"><?= e(t('Done. You will not receive any more advertising emails from us.')) ?></p>
        <p><?= e(t('Emails about your orders, invoices, returns and account will still reach you.')) ?></p>
<?php elseif ($state === 'ask') : ?>
        <p><?= e(t('Press the button to stop receiving advertising emails at {email}.', ['email' => $masked])) ?></p>
        <p><?= e(t('Emails about your orders, invoices, returns and account will still reach you.')) ?></p>
        <form method="post" action="<?= e(app()->url()->to('/baja')) ?>">
            <input type="hidden" name="d" value="<?= e($token) ?>">
            <button type="submit" class="af-btn af-btn-primary"><?= e(t('Unsubscribe me')) ?></button>
        </form>
<?php else : ?>
<?php if ($state === 'invalid') : ?>
        <p role="alert"><?= e(t('This link is not valid. Write your email address below.')) ?></p>
<?php endif; ?>
        <p><?= e(t('Write your email address to stop receiving advertising: offers, reminders, review requests and newsletter.')) ?></p>
        <p><?= e(t('Emails about your orders, invoices, returns and account will still reach you.')) ?></p>
        <form method="post" action="<?= e(app()->url()->to('/baja')) ?>" class="af-stack">
            <div class="af-field">
                <label for="optout-email"><?= e(t('Email')) ?></label>
                <input type="email" id="optout-email" name="email" class="af-input" maxlength="191" required autocomplete="email">
            </div>
            <button type="submit" class="af-btn af-btn-primary"><?= e(t('Unsubscribe me')) ?></button>
        </form>
<?php endif; ?>
    </div>
<?php if ($deleteUrl !== '') : ?>
    <p><a href="<?= e($deleteUrl) ?>"><?= e(t('Do you also want us to delete your data?')) ?></a></p>
<?php endif; ?>
</div>
