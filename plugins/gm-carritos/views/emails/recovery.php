<?php
/**
 * AIFEC — GM abandoned carts: el cuerpo del correo. El marco (tabla, cabecera de la tienda y datos legales) lo pone el módulo de correo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var string $shop
 * @var string $locale
 */

declare(strict_types=1);

$m = [
    'shop' => (string) $shop,
    'lang' => (string) ($lang ?? $locale),
    'headline' => (string) ($headline ?? ''),
    'body' => (string) ($body ?? ''),
    'cta' => (string) ($cta ?? ''),
    'url' => (string) ($restore_url ?? '#'),
    'lines' => is_array($lines ?? null) ? $lines : [],
    'faqs' => is_array($faqs ?? null) ? $faqs : [],
    'color' => (string) ($color ?? ''),
    'color_text' => (string) ($color_text ?? ''),
];
$code = (string) ($design ?? 'editorial');
if (!in_array($code, Gm\Carritos\Config::DESIGNS, true)) {
    $code = 'editorial';
}
$label = static function (string $key) use ($m): string {
    return Gm\Carritos\GenericCopy::label($m['lang'], $key);
};
?>
<?php if ((string) ($preheader ?? '') !== '') : ?>
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#ffffff;font-size:1px;line-height:1px;"><?= e($preheader) ?></div>
<?php endif; ?>
<?php if ((string) ($test_real ?? '') !== '') : ?>
<p style="margin:0 0 16px;padding:8px 12px;background-color:#fef3c7;color:#92400e;font-size:13px;font-weight:bold;"><?= e(t('TEST MODE · real recipient: {email}', ['email' => $test_real])) ?></p>
<?php endif; ?>
<?php if (!empty($preview)) : ?>
<p style="margin:0 0 16px;padding:8px 12px;background-color:#e0e7ff;color:#3730a3;font-size:13px;"><?= e(t('PREVIEW — every link is INACTIVE. The real customer gets working links signed with a token.')) ?></p>
<?php endif; ?>
<?= $this->partial('gm-carritos::emails/designs/' . $code, ['m' => $m]) ?>
<p style="margin:24px 0 0;padding-top:14px;border-top:1px solid #e5e7eb;font-size:12px;line-height:1.6;color:#6b7280;text-align:center;">
<?php if (!empty($ai)) : ?>
<?= e($label('ai')) ?> · <?= e($m['shop']) ?><br>
<?php endif; ?>
<?= e($label(!empty($winback) ? 'why_winback' : 'why')) ?><br>
<a href="<?= e($unsubscribe_url ?? '#') ?>" style="color:#6b7280;text-decoration:underline;"><?= e($label('unsubscribe')) ?></a>
<?php if ((string) ($privacy_url ?? '') !== '') : ?>
 · <a href="<?= e($privacy_url) ?>" style="color:#6b7280;text-decoration:underline;"><?= e($label('privacy')) ?></a>
<?php endif; ?>
<?php if (!empty($preview)) : ?>
 · (preview)
<?php endif; ?>
</p>
<?php if ((string) ($pixel ?? '') !== '') : ?>
<img src="<?= e($pixel) ?>" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;">
<?php endif; ?>
