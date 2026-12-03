<?php
/**
 * AIFEC — GM abandoned carts: el texto del correo, partido en párrafos por las líneas en blanco.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var string $text
 * @var string $style estilo añadido a cada párrafo (fijo, escrito en el diseño)
 */

declare(strict_types=1);

foreach (preg_split('/\R\s*\R/u', trim($text)) ?: [] as $paragraph) :
    if (trim($paragraph) === '') {
        continue;
    }
    ?>
<p style="margin:0 0 14px;<?= e($style ?? '') ?>"><?= nl2br(e(trim($paragraph))) ?></p>
<?php endforeach; ?>
