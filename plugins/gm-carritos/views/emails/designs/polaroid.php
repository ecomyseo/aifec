<?php
/**
 * AIFEC — GM abandoned carts: diseño «foto enmarcada».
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
<div style="background-color:#f0f9ff;border-radius:8px;padding:22px;text-align:center;">
<h1 style="margin:0 0 18px;font-size:23px;line-height:1.3;color:#0c4a6e;"><?= e($m['headline']) ?></h1>
<?php if ($first !== null) : ?>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 16px;background-color:#ffffff;border:1px solid #cbd5e1;">
<tr><td style="padding:12px 12px 14px;text-align:center;">
<?php if ((string) ($first['image'] ?? '') !== '') : ?>
<img src="<?= e($first['image']) ?>" width="300" alt="<?= e($first['name'] ?? '') ?>" style="display:block;width:300px;max-width:100%;height:auto;border:0;margin:0 auto 10px;">
<?php endif; ?>
<span style="font-family:Georgia,'Times New Roman',serif;font-style:italic;"><?= e($first['name'] ?? '') ?> · <?= e($first['price_text'] ?? '') ?></span>
</td></tr>
</table>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => '']) ?>
<div style="text-align:left;"><?= $this->partial('gm-carritos::emails/parts/extras', ['m' => $m]) ?></div>
<?= $this->partial('gm-carritos::emails/parts/button', ['m' => $m, 'bg' => '#0ea5e9', 'fg' => '#ffffff']) ?>
<div style="text-align:left;"><?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?></div>
</div>
