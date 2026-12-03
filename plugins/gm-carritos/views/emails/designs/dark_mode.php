<?php
/**
 * AIFEC — GM abandoned carts: diseño «oscuro». Mantiene sus colores aunque la tienda tenga color de marca.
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
<div style="background-color:#0f172a;border-radius:10px;padding:24px;color:#e2e8f0;">
<p style="margin:0 0 14px;font-size:12px;letter-spacing:2px;text-transform:uppercase;color:#22d3ee;"><?= e($m['shop']) ?></p>
<h1 style="margin:0 0 16px;font-size:23px;line-height:1.3;color:#ffffff;"><?= e($m['headline']) ?></h1>
<?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => 'color:#e2e8f0;']) ?>
<?php if ($first !== null) : ?>
<div style="background-color:#1e293b;border-radius:8px;padding:16px;text-align:center;">
<?php if ((string) ($first['image'] ?? '') !== '') : ?>
<img src="<?= e($first['image']) ?>" width="320" alt="<?= e($first['name'] ?? '') ?>" style="display:block;width:100%;max-width:320px;height:auto;margin:0 auto 10px;border:0;border-radius:6px;">
<?php endif; ?>
<p style="margin:0;color:#ffffff;"><strong><?= e($first['name'] ?? '') ?></strong> · <?= e($first['price_text'] ?? '') ?></p>
</div>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/parts/extras', ['m' => $m]) ?>
<?= $this->partial('gm-carritos::emails/parts/button', ['m' => $m, 'bg' => '#22d3ee', 'fg' => '#0f172a', 'own' => true]) ?>
<?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?>
<p style="margin:18px 0 0;font-size:11px;color:#94a3b8;text-align:center;"><?= e($m['shop']) ?></p>
</div>
