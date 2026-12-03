<?php
/**
 * AIFEC — GM abandoned carts: la versión en texto plano del correo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var string $shop
 * @var string $locale
 */

declare(strict_types=1);

$language = (string) ($lang ?? $locale);
$label = static function (string $key) use ($language): string {
    return Gm\Carritos\GenericCopy::label($language, $key);
};
$out = [(string) $shop, str_repeat('-', max(3, mb_strlen((string) $shop, 'UTF-8'))), ''];
if ((string) ($test_real ?? '') !== '') {
    $out[] = t('TEST MODE · real recipient: {email}', ['email' => $test_real]);
    $out[] = '';
}
$out[] = (string) ($headline ?? '');
$out[] = '';
$out[] = (string) ($body ?? '');
$out[] = '';
foreach (is_array($lines ?? null) ? $lines : [] as $line) {
    $out[] = '- ' . ($line['name'] ?? '') . ' (' . ($line['price_text'] ?? '') . ')';
}
$out[] = '';
$out[] = (string) ($cta ?? '') . ': ' . (string) ($restore_url ?? '');
if (!empty($faqs) && is_array($faqs)) {
    $out[] = '';
    $out[] = $label('faq');
    foreach ($faqs as $faq) {
        $out[] = '* ' . ($faq[0] ?? '') . ' ' . ($faq[1] ?? '');
    }
}
$out[] = '';
if (!empty($ai)) {
    $out[] = $label('ai') . ' · ' . $shop;
}
$out[] = $label(!empty($winback) ? 'why_winback' : 'why');
$out[] = $label('unsubscribe') . ': ' . (string) ($unsubscribe_url ?? '');
if ((string) ($privacy_url ?? '') !== '') {
    $out[] = $label('privacy') . ': ' . $privacy_url;
}

// Texto plano: no lleva escapado HTML.
print implode("\n", $out);
