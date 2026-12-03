<?php
/**
 * AIFEC — GM abandoned carts: diseño «franja llamativa».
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
<div style="background-color:#ff3b30;border-radius:8px;padding:24px;color:#ffffff;text-align:center;">
<h1 style="margin:0 0 14px;font-size:26px;line-height:1.25;color:#ffffff;"><?= e($m['headline']) ?></h1>
<?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => 'color:#ffffff;']) ?>
<?= $this->partial('gm-carritos::emails/parts/button', ['m' => $m, 'bg' => '#111827', 'fg' => '#ffffff']) ?>
</div>
<?php if ($first !== null) : ?>
<?php if ((string) ($first['image'] ?? '') !== '') : ?>
<a href="<?= e($m['url']) ?>"><img src="<?= e($first['image']) ?>" width="536" alt="<?= e($first['name'] ?? '') ?>" style="display:block;width:100%;max-width:536px;height:auto;margin:16px auto 0;border:0;"></a>
<?php endif; ?>
<p style="margin:10px 0 0;text-align:center;"><strong><?= e($first['name'] ?? '') ?></strong> · <?= e($first['price_text'] ?? '') ?></p>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/parts/extras', ['m' => $m]) ?>
<?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?>
