<?php
/**
 * AIFEC — GM abandoned carts: diseño «un solo producto».
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $m datos del correo
 */

declare(strict_types=1);

$first = $m['lines'][0] ?? null;
?>
<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#0f172a;"><?= e($m['headline']) ?></h1>
<?php if ($first !== null) : ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e2e8f0;border-radius:8px;">
<tr>
<?php if ((string) ($first['image'] ?? '') !== '') : ?>
<td width="40%" style="padding:14px;vertical-align:middle;"><img src="<?= e($first['image']) ?>" width="200" alt="<?= e($first['name'] ?? '') ?>" style="display:block;width:100%;height:auto;border:0;"></td>
<?php endif; ?>
<td style="padding:14px;vertical-align:middle;">
<p style="margin:0 0 6px;font-weight:bold;font-size:16px;color:#0f172a;"><?= e($first['name'] ?? '') ?></p>
<?php if ((string) ($first['ref'] ?? '') !== '') : ?>
<p style="margin:0 0 6px;font-size:12px;color:#64748b;"><?= e($first['ref']) ?></p>
<?php endif; ?>
<p style="margin:0;font-size:18px;font-weight:bold;"><?= e($first['price_text'] ?? '') ?></p>
</td>
</tr>
</table>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/parts/extras', ['m' => $m]) ?>
<div style="margin-top:18px;"><?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => '']) ?></div>
<?= $this->partial('gm-carritos::emails/parts/button', ['m' => $m, 'bg' => '#0f172a', 'fg' => '#ffffff']) ?>
<?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?>
