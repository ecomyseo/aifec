<?php
/**
 * AIFEC — GM abandoned carts: diseño «imagen grande».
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
<div style="background-color:#fef9f3;border-radius:8px;padding:22px;">
<h1 style="margin:0 0 16px;font-size:24px;line-height:1.3;text-align:center;color:#1f2933;"><?= e($m['headline']) ?></h1>
<?php if ($first !== null) : ?>
<?php if ((string) ($first['image'] ?? '') !== '') : ?>
<a href="<?= e($m['url']) ?>"><img src="<?= e($first['image']) ?>" width="492" alt="<?= e($first['name'] ?? '') ?>" style="display:block;width:100%;max-width:492px;height:auto;margin:0 auto;border:0;border-radius:6px;"></a>
<?php endif; ?>
<p style="margin:10px 0 16px;text-align:center;"><strong><?= e($first['name'] ?? '') ?></strong> · <?= e($first['price_text'] ?? '') ?></p>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/parts/extras', ['m' => $m]) ?>
<?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => '']) ?>
<?= $this->partial('gm-carritos::emails/parts/button', ['m' => $m, 'bg' => '#d97706', 'fg' => '#ffffff']) ?>
<?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?>
</div>
