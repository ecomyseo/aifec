<?php
/**
 * AIFEC — GM abandoned carts: cómo funciona y qué mirar cuando algo no sale.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var int  $start
 * @var int  $end
 * @var int  $days
 * @var bool $ai
 */

declare(strict_types=1);

$sections = [
    [t('How it works'), [
        t('When a buyer gives an email address with products in the cart, the cart is noted down.'),
        t('Once it has been idle for eight hours, up to four reminders are scheduled: after 8, 24, 48 and 72 hours.'),
        t('Reminders only go out between {start}:00 and {end}:00 and not on the holidays listed in the settings.', ['start' => $start, 'end' => $end]),
        t('As soon as the order is placed, the remaining reminders are cancelled and the cart counts as recovered if the buyer used one of them.'),
        t('Switching the plugin on never picks up carts that had been idle for more than a day.'),
        $ai ? t('The artificial intelligence of the store personalises the texts.') : t('Without artificial intelligence configured, the texts are sent as written.'),
        t('The win-back writes to a customer {days} days after their last order, only if it is switched on.', ['days' => $days]),
    ]],
    [t('Scheduled tasks'), [
        t('Every five minutes: notes down the carts that have moved and schedules their reminders.'),
        t('Every five minutes: sends the reminders whose time has come.'),
        t('Every day: sends the win-back messages that are due.'),
        t('Every day: closes idle carts and deletes old data.'),
        t('They all depend on the scheduled tasks of the store: check under Jobs that the cron is running.'),
    ]],
    [t('Nothing is sent'), [
        t('Check that the plugin is on and that the buyer has the permission your legal settings require.'),
        t('«Expired» means that the moment to send it had passed, for example because the cron was stopped.'),
        t('«Its time had already passed» appears on stages of imported carts: only the future ones are sent.'),
        t('If the email stays in the queue or fails, look at the mail queue and the mail settings of the store.'),
    ]],
    [t('The artificial intelligence does not answer'), [
        t('The reminder is sent with the base text. Check the AI module: provider, key and spending limit.'),
    ]],
    [t('Emails end up in spam'), [
        t('Set up SPF, DKIM and DMARC for the sending domain and use a sender of your own domain.'),
        t('Only write to people who expect it.'),
    ]],
];
?>
<?php foreach ($sections as $section) : ?>
<div class="af-card">
    <div class="af-card-head"><h2><?= e($section[0]) ?></h2></div>
    <div class="af-card-body">
        <ul>
<?php foreach ($section[1] as $line) : ?>
            <li><?= e($line) ?></li>
<?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endforeach; ?>
