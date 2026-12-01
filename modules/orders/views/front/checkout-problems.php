<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * Los avisos de arriba de la caja. Es un fragmento: con JavaScript se sustituye en cada cambio, así que un aviso que ya
 * no es verdad desaparece. «No podemos enviar» solo sale con el código postal escrito y sin ninguna opción de envío, y
 * lleva al campo que hay que revisar.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $c lo que prepara CheckoutController::context()
 */

declare(strict_types=1);
?>
<?php foreach ($c['problems'] as $af_problem) : ?>
<p class="af-alert af-alert-bad" role="alert"><?= e((string) $af_problem) ?></p>
<?php endforeach; ?>
<?php if (!empty($c['undeliverable'])) : ?>
<p class="af-alert af-alert-bad" role="alert">
    <?= e(t('We cannot deliver to {place}.', ['place' => (string) $c['delivery_label']])) ?>
<?php if (!empty($c['delivery_saved'])) : ?>
    <a href="#af-co-delivery"><?= e(t('Choose another address')) ?></a>
<?php else : ?>
    <a href="#af-co-ship-postcode"><?= e(t('Check the postcode')) ?></a>
<?php endif; ?>
</p>
<?php endif; ?>
