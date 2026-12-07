<?php
/**
 * AIFEC — correo «data_deletion_confirm»: enlace de un solo uso para confirmar el borrado de los datos.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var string $url   enlace para confirmar
 * @var int    $hours horas que vale el enlace
 * @var string $shop  nombre de la tienda
 */

declare(strict_types=1);

?><p style="margin:0 0 16px 0;"><?= e(t('Someone asked {shop} to delete the personal data linked to this email address. If it was you, use this button.', ['shop' => $shop])) ?></p>
<p style="margin:0 0 20px 0;"><a href="<?= e($url) ?>" style="display:inline-block;padding:12px 22px;background-color:#2f5d8a;color:#ffffff;text-decoration:none;border-radius:4px;font-weight:bold;"><?= e(t('Review and delete my data')) ?></a></p>
<p style="margin:0 0 8px 0;"><?= e(t('If the button does not work, copy this address into your browser:')) ?></p>
<p style="margin:0 0 20px 0;word-break:break-all;"><a href="<?= e($url) ?>" style="color:#2f5d8a;"><?= e($url) ?></a></p>
<p style="margin:0 0 8px 0;"><?= e(t('The link works for {hours} hours and only once.', ['hours' => $hours])) ?></p>
<p style="margin:0;"><?= e(t('If you did not ask for it, ignore this message: nothing is deleted.')) ?></p>
