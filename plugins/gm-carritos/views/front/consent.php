<?php
/**
 * AIFEC — GM abandoned carts: la casilla de permiso de la caja. Los controles no llevan nombre: no viajan con el formulario
 * del pedido; el guion manda cada cambio por su cuenta.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var bool   $email_box
 * @var bool   $email_checked
 * @var string $email_wording
 * @var bool   $whatsapp_box
 * @var bool   $whatsapp_checked
 * @var string $whatsapp_wording
 * @var string $purpose
 * @var string $privacy
 */

declare(strict_types=1);

?>
<div class="af-stack" data-gmc-consent data-gmc-url="<?= e(app()->url()->plain('/gm-carritos/permiso')) ?>" hidden>
<?php if ($email_box) : ?>
    <label class="af-check">
        <input type="checkbox" data-gmc-channel="email"<?= attrs(['checked' => (bool) $email_checked]) ?>>
        <span><?= e($email_wording) ?></span>
    </label>
<?php endif; ?>
<?php if ($whatsapp_box) : ?>
    <label class="af-check">
        <input type="checkbox" data-gmc-channel="whatsapp"<?= attrs(['checked' => (bool) $whatsapp_checked]) ?>>
        <span><?= e($whatsapp_wording) ?></span>
    </label>
<?php endif; ?>
    <p class="af-small af-muted"><?= e($purpose) ?> <a href="<?= e($privacy) ?>" target="_blank" rel="noopener"><?= e(t('Privacy policy')) ?></a></p>
</div>
<script src="<?= e(app()->url()->asset('m', 'gm-carritos', 'checkout.js')) ?>" defer></script>
