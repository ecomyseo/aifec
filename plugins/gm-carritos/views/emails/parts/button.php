<?php
/**
 * AIFEC — GM abandoned carts: el botón que devuelve al carrito.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $m   datos del correo
 * @var string              $bg  color de fondo del diseño
 * @var string              $fg  color del texto del diseño
 */

declare(strict_types=1);

// El color de la marca manda sobre el del diseño.
$background = $m['color'] !== '' && empty($own) ? $m['color'] : $bg;
$foreground = $m['color'] !== '' && empty($own) ? $m['color_text'] : $fg;
?>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:20px auto;">
<tr><td style="background-color:<?= e($background) ?>;border-radius:6px;">
<a href="<?= e($m['url']) ?>" style="display:inline-block;padding:13px 28px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;color:<?= e($foreground) ?>;text-decoration:none;"><?= e($m['cta']) ?></a>
</td></tr>
</table>
