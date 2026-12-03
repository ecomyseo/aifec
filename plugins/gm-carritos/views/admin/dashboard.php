<?php
/**
 * AIFEC — GM abandoned carts: el resumen y las dos herramientas (importar las últimas 24 horas y probar WhatsApp).
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var bool                          $enabled
 * @var bool                          $test_mode
 * @var bool                          $track
 * @var bool                          $mail_held
 * @var array<string,int>             $carts
 * @var array<int,array<string,mixed>> $revenue
 * @var int                           $sent
 * @var int                           $opened
 * @var int                           $clicked
 * @var string                        $last
 * @var int                           $whatsapp_sent
 * @var bool                          $whatsapp_ready
 * @var bool                          $can
 */

declare(strict_types=1);

use Aifec\Admin\Admin;

$percent = static function (int $part, int $whole): string {
    return $whole > 0 ? number_format($part * 100 / $whole, 1) . ' %' : '—';
};
$money = [];
foreach ($revenue as $row) {
    $money[] = app()->i18n()->money((int) $row['total'], (string) $row['currency']);
}
$stats = [
    [t('Carts'), (string) $carts['total'], ''],
    [t('Active'), (string) $carts['active'], ''],
    [t('Recovered'), (string) $carts['recovered'], $percent($carts['recovered'], $carts['total'])],
    [t('Recovered revenue'), $money === [] ? app()->i18n()->money(0, app()->settings()->str('shop.currency', 'EUR')) : implode(' · ', $money), ''],
    [t('Emails sent'), (string) $sent, ''],
    [t('Opened'), $track ? (string) $opened : '—', $track ? $percent($opened, $sent) : t('Opens are not measured.')],
    [t('Clicked'), (string) $clicked, $percent($clicked, $sent)],
    [t('WhatsApp sent'), (string) $whatsapp_sent, ''],
    [t('Last email sent'), $last !== '' ? $last : '—', ''],
];
?>
<?php if (!$enabled) : ?>
<div class="af-alert af-alert-warn" role="status"><span><?= e(t('The plugin is switched off: nothing is captured or sent. Switch it on in its settings once the legal notice is ready.')) ?></span></div>
<?php elseif ($test_mode) : ?>
<div class="af-alert af-alert-info" role="status"><span><?= e(t('Test mode is on: every reminder goes to the test address and no WhatsApp is sent.')) ?></span></div>
<?php endif; ?>
<?php if ($mail_held) : ?>
<div class="af-alert af-alert-warn" role="status" data-gmc-mail-held><span><?= e(t('The shop is holding its emails: reminders wait in the mail queue and nothing leaves. Change the email mode in the mail settings.')) ?></span></div>
<?php endif; ?>
<div class="af-grid">
<?php foreach ($stats as $stat) : ?>
    <div class="af-col-4">
        <div class="af-card af-stat">
            <div class="af-stat-label"><?= e($stat[0]) ?></div>
            <div class="af-stat-value"><?= e($stat[1]) ?></div>
<?php if ($stat[2] !== '') : ?>
            <div class="af-stat-note"><?= e($stat[2]) ?></div>
<?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php if ($can) : ?>
<div class="af-grid">
    <div class="af-col-6">
        <div class="af-card">
            <div class="af-card-head"><h2><?= e(t('Import the last 24 hours')) ?></h2></div>
            <div class="af-card-body">
                <p class="af-muted"><?= e(t('Picks up the unfinished carts of registered customers updated in the last 24 hours. Older carts are never imported.')) ?></p>
                <form method="post" action="<?= e(app()->url()->plain('/admin/gm-carritos/importar')) ?>" data-af-confirm="<?= e(t('The unfinished carts of registered customers from the LAST 24 HOURS will be imported. The stages whose time has passed are marked as not to be sent; only the future ones are scheduled. Continue?')) ?>">
                    <?= Admin::tokenField(app()) ?>
                    <button type="submit" class="af-btn"><?= e(t('Import carts of the last 24 hours')) ?></button>
                </form>
            </div>
        </div>
    </div>
    <div class="af-col-6">
        <div class="af-card">
            <div class="af-card-head"><h2><?= e(t('Test WhatsApp')) ?></h2></div>
            <div class="af-card-body">
<?php if (!$whatsapp_ready) : ?>
                <p class="af-muted"><?= e(t('Save the key of mensajero.gmartos.es in the settings to be able to test it.')) ?></p>
<?php else : ?>
                <form method="post" action="<?= e(app()->url()->plain('/admin/gm-carritos/whatsapp')) ?>" class="af-inline">
                    <?= Admin::tokenField(app()) ?>
                    <label class="af-label" for="gmc-phone"><?= e(t('Phone')) ?></label>
                    <input class="af-input" id="gmc-phone" type="tel" name="phone" required autocomplete="off">
                    <button type="submit" class="af-btn"><?= e(t('Send test')) ?></button>
                </form>
<?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
