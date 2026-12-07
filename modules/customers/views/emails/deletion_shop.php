<?php
/**
 * AIFEC — correo «deletion_shop»: avisa al dueño de que una persona ha borrado sus datos.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var string              $shop   nombre de la tienda
 * @var string              $email  dirección de la persona
 * @var string              $date   fecha y hora
 * @var array<int,string>   $orders pedidos que se conservan
 * @var array<int,string>   $open   de ellos, los que aún no se han entregado
 */

declare(strict_types=1);

?><p style="margin:0 0 16px 0;"><?= e(t('This person has deleted their data:')) ?></p>
<p style="margin:0 0 16px 0;font-size:17px;"><strong><?= e($email) ?></strong><br><?= e($date) ?></p>
<p style="margin:0 0 16px 0;"><?= e(t('{shop} has already deleted it, except the orders and invoices that the law obliges you to keep.', ['shop' => $shop])) ?></p>
<?php if ($orders !== []) : ?>
<p style="margin:0 0 16px 0;"><?= e(t('Orders kept: {orders}', ['orders' => implode(', ', $orders)])) ?></p>
<?php endif; ?>
<?php if ($open !== []) : ?>
<p style="margin:0 0 16px 0;"><strong><?= e(t('Still to be delivered: {orders}. They keep the delivery address, but the customer will get no more emails about them.', ['orders' => implode(', ', $open)])) ?></strong></p>
<?php endif; ?>
<p style="margin:0;"><?= e(t('Delete that person in your other systems too (newsletter service, CRM, ERP, spreadsheet).')) ?></p>
