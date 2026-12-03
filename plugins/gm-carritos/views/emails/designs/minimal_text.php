<?php
/**
 * AIFEC — GM abandoned carts: diseño «solo texto», sin imágenes y con un enlace en vez de botón.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $m datos del correo
 */

declare(strict_types=1);

$accent = $m['color'] !== '' ? $m['color'] : '#475569';
?>
<h1 style="margin:0 0 14px;font-size:20px;line-height:1.3;color:#1f2933;"><?= e($m['headline']) ?></h1>
<?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => '']) ?>
<p style="margin:18px 0;"><a href="<?= e($m['url']) ?>" style="color:<?= e($accent) ?>;font-weight:bold;text-decoration:underline;"><?= e($m['cta']) ?> →</a></p>
<?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?>
