<?php
/**
 * AIFEC — GM abandoned carts: las preguntas frecuentes que haya escrito la tienda para esa etapa.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $m datos del correo
 */

declare(strict_types=1);

if ($m['faqs'] === []) {
    return;
}
?>
<div style="margin:24px 0 0;">
<p style="margin:0 0 10px;font-weight:bold;font-size:14px;"><?= e(Gm\Carritos\GenericCopy::label($m['lang'], 'faq')) ?></p>
<?php foreach ($m['faqs'] as $faq) : ?>
<p style="margin:0 0 10px;font-size:13px;"><strong><?= e($faq[0] ?? '') ?></strong><br><?= e($faq[1] ?? '') ?></p>
<?php endforeach; ?>
</div>
