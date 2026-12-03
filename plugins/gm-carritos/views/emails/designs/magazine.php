<?php
/**
 * AIFEC — GM abandoned carts: diseño «revista», a dos columnas.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $m datos del correo
 */

declare(strict_types=1);

$first = $m['lines'][0] ?? null;
$image = (string) ($first['image'] ?? '');
?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<?php if ($image !== '') : ?>
<td width="45%" style="padding:0 16px 0 0;vertical-align:top;"><img src="<?= e($image) ?>" width="230" alt="<?= e($first['name'] ?? '') ?>" style="display:block;width:100%;height:auto;border:0;"></td>
<?php endif; ?>
<td style="vertical-align:top;">
<p style="margin:0 0 6px;font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#1e3a8a;"><?= e(Gm\Carritos\GenericCopy::label($m['lang'], 'reminder')) ?></p>
<h1 style="margin:0 0 12px;font-family:Georgia,'Times New Roman',serif;font-size:22px;line-height:1.3;color:#1e3a8a;"><?= e($m['headline']) ?></h1>
<?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => 'font-size:14px;']) ?>
<?php if ($first !== null) : ?>
<p style="margin:0;"><strong><?= e($first['name'] ?? '') ?></strong> · <?= e($first['price_text'] ?? '') ?></p>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/parts/button', ['m' => $m, 'bg' => '#1e3a8a', 'fg' => '#ffffff']) ?>
</td>
</tr>
</table>
<?= $this->partial('gm-carritos::emails/parts/extras', ['m' => $m]) ?>
<?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?>
