<?php
/**
 * AIFEC — GM abandoned carts: diseño «catálogo en dos columnas».
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $m datos del correo
 */

declare(strict_types=1);

$rows = array_chunk(array_slice($m['lines'], 0, 6), 2);
?>
<h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;color:#1f2933;"><?= e($m['headline']) ?></h1>
<?= $this->partial('gm-carritos::emails/parts/body', ['text' => $m['body'], 'style' => '']) ?>
<?php if ($rows !== []) : ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="8" border="0" style="background-color:#f1f5f9;border-radius:8px;">
<?php foreach ($rows as $row) : ?>
<tr>
<?php foreach ($row as $line) : ?>
<td width="50%" align="center" style="padding:10px;background-color:#ffffff;border-radius:6px;vertical-align:top;font-size:13px;">
<?php if ((string) ($line['image'] ?? '') !== '') : ?>
<img src="<?= e($line['image']) ?>" width="220" alt="<?= e($line['name'] ?? '') ?>" style="display:block;width:100%;max-width:220px;height:auto;margin:0 auto 8px;border:0;">
<?php endif; ?>
<?= e($line['name'] ?? '') ?><br><strong><?= e($line['price_text'] ?? '') ?></strong>
</td>
<?php endforeach; ?>
<?php if (count($row) === 1) : ?>
<td width="50%">&nbsp;</td>
<?php endif; ?>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/parts/button', ['m' => $m, 'bg' => '#2563eb', 'fg' => '#ffffff']) ?>
<?= $this->partial('gm-carritos::emails/parts/faqs', ['m' => $m]) ?>
