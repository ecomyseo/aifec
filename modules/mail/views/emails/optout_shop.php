<?php
/**
 * AIFEC — correo «optout_shop»: avisa al dueño de que alguien no quiere más publicidad.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var string $shop  nombre de la tienda
 * @var string $email dirección que se ha dado de baja
 * @var string $date  fecha y hora de la baja
 */

declare(strict_types=1);

?><p style="margin:0 0 16px 0;"><?= e(t('This address does not want to receive any more advertising emails:')) ?></p>
<p style="margin:0 0 16px 0;font-size:17px;"><strong><?= e($email) ?></strong><br><?= e($date) ?></p>
<p style="margin:0 0 16px 0;"><?= e(t('It is already unsubscribed in {shop}: no more offers, reminders or review requests will be sent to it.', ['shop' => $shop])) ?></p>
<p style="margin:0;"><?= e(t('If you keep that address anywhere else (newsletter service, CRM, ERP, spreadsheet), remove it there too.')) ?></p>
