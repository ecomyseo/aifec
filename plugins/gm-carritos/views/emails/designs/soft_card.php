<?php
/**
 * AIFEC — GM abandoned carts: diseño «tarjeta suave».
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
<div style="background-color:#fff7ed;border-radius:14px;padding:22px;">
<h1 style="margin:0 0 14px;font-size:23px;line-height:1.3;color:#7c2d12;text-align:center;"><?= e($m['headline']) ?></h1>
<?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => '']) ?>
<?php if ($first !== null) : ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#ffffff;border:2px solid #fb923c;border-radius:12px;">
<tr>
<?php if ((string) ($first['image'] ?? '') !== '') : ?>
<td width="120" style="padding:12px;vertical-align:middle;"><img src="<?= e($first['image']) ?>" width="100" alt="<?= e($first['name'] ?? '') ?>" style="display:block;width:100px;height:auto;border:0;border-radius:8px;"></td>
<?php endif; ?>
<td style="padding:12px;vertical-align:middle;"><strong><?= e($first['name'] ?? '') ?></strong><br><?= e($first['price_text'] ?? '') ?></td>
</tr>
</table>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/parts/extras', ['m' => $m]) ?>
<?= $this->partial('gm-carritos::emails/parts/button', ['m' => $m, 'bg' => '#ea580c', 'fg' => '#ffffff']) ?>
<?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?>
</div>
