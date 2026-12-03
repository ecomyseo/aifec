<?php
/**
 * AIFEC — GM abandoned carts: los demás productos del carrito, a partir del segundo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $m datos del correo
 */

declare(strict_types=1);

$rest = array_slice($m['lines'], 1);
if ($rest === []) {
    return;
}
$shown = array_slice($rest, 0, 5);
$more = count($rest) - count($shown);
?>
<p style="margin:22px 0 8px;font-weight:bold;font-size:14px;"><?= e(Gm\Carritos\GenericCopy::label($m['lang'], 'also')) ?></p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<?php foreach ($shown as $line) : ?>
<tr>
<td width="72" style="padding:6px 12px 6px 0;vertical-align:middle;">
<?php if ((string) ($line['image'] ?? '') !== '') : ?>
<img src="<?= e($line['image']) ?>" width="60" alt="<?= e($line['name'] ?? '') ?>" style="display:block;width:60px;height:auto;border:0;border-radius:4px;">
<?php endif; ?>
</td>
<td style="padding:6px 0;vertical-align:middle;font-size:14px;"><?= e($line['name'] ?? '') ?></td>
<td align="right" style="padding:6px 0 6px 12px;vertical-align:middle;font-size:14px;white-space:nowrap;"><?= e($line['price_text'] ?? '') ?></td>
</tr>
<?php endforeach; ?>
</table>
<?php if ($more > 0) : ?>
<p style="margin:6px 0 0;font-size:13px;opacity:0.8;"><?= e(str_replace('{n}', (string) $more, Gm\Carritos\GenericCopy::label($m['lang'], $more === 1 ? 'more_one' : 'more_many'))) ?></p>
<?php endif; ?>
