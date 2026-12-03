<?php
/**
 * AIFEC — GM abandoned carts: qué dice cada correo. El texto de serie, lo que haya cambiado el comerciante y, si quiere,
 * la versión que redacta la IA. A la IA solo se le dan productos, importes y el texto base: nada de la persona.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Ai\Prompt;
use Aifec\Kernel\App;

final class Content
{
    public const TASK = 'gm_carritos.text';

    public const LIMITS = ['subject' => 120, 'preheader' => 200, 'headline' => 120, 'body' => 3000, 'cta' => 40];

    public const FAQ_PER_STEP = 8;

    private const SYSTEM = 'Eres un copywriter experto en recuperación de carritos abandonados. Devuelve SOLO JSON válido con claves: '
        . 'subject (40-60 chars), preheader (80-130 chars), headline (1 línea), body (texto plano 60-180 palabras, párrafos cortos), '
        . 'cta (3-5 palabras). Idioma según locale recibido. Prohibido prometer descuentos, cupones, regalos o envíos gratis salvo que '
        . 'la entrada lo indique explícitamente. En la etapa \'final\' NO se admite descuento. No uses emojis salvo si la entrada lo '
        . 'permite. Sin urgencia falsa.';

    private const FINAL_FORBIDDEN = ['descuento', 'cupón', 'cupon', 'regalo', 'gratis', 'envío gratis', 'envio gratis', '-%', '% off', 'discount', 'coupon', 'free shipping'];

    /**
     * El texto base de una etapa (o «winback»), con los cambios del comerciante, sin sustituir comodines.
     *
     * @param int|string $step
     *
     * @return array<string,string>
     */
    public static function base(App $app, string $lang, $step): array
    {
        $copy = $step === 'winback' ? GenericCopy::winback($lang) : GenericCopy::cart($lang, (int) $step);
        $saved = $app->settings()->arr('gm_carritos.texts');
        $own = isset($saved[$lang][(string) $step]) && is_array($saved[$lang][(string) $step]) ? $saved[$lang][(string) $step] : [];
        $out = [];
        foreach (GenericCopy::FIELDS as $field) {
            $out[$field] = isset($own[$field]) && is_string($own[$field]) && $own[$field] !== '' ? $own[$field] : (string) $copy[$field];
        }

        return $out;
    }

    /**
     * Guarda solo lo que se aparta del texto de serie: así un idioma que no se ha tocado sigue al plugin.
     *
     * @param int|string           $step
     * @param array<string,string> $fields
     */
    public static function save(App $app, string $lang, $step, array $fields): void
    {
        $generic = $step === 'winback' ? GenericCopy::winback($lang) : GenericCopy::cart($lang, (int) $step);
        $own = [];
        foreach (GenericCopy::FIELDS as $field) {
            $value = trim(str_replace("\r\n", "\n", (string) ($fields[$field] ?? '')));
            $value = self::cut($value, self::LIMITS[$field]);
            if ($value !== '' && $value !== trim((string) $generic[$field])) {
                $own[$field] = $value;
            }
        }
        $saved = $app->settings()->arr('gm_carritos.texts');
        if ($own === []) {
            unset($saved[$lang][(string) $step]);
            if (isset($saved[$lang]) && $saved[$lang] === []) {
                unset($saved[$lang]);
            }
        } else {
            $saved[$lang][(string) $step] = $own;
        }
        $app->settings()->set('gm_carritos.texts', $saved);
    }

    /** @return array<int,array{0:string,1:string}> las preguntas de una etapa: las del comerciante o las de serie */
    public static function faqs(App $app, string $lang, int $step): array
    {
        $saved = $app->settings()->arr('gm_carritos.faqs');
        if (isset($saved[$lang][(string) $step]) && is_array($saved[$lang][(string) $step])) {
            return self::cleanFaqs($saved[$lang][(string) $step]);
        }

        return GenericCopy::faqs($lang, $step);
    }

    /** @param array<int,mixed> $rows */
    public static function saveFaqs(App $app, string $lang, int $step, array $rows): void
    {
        $clean = self::cleanFaqs($rows);
        $saved = $app->settings()->arr('gm_carritos.faqs');
        if ($clean === GenericCopy::faqs($lang, $step)) {
            unset($saved[$lang][(string) $step]);
            if (isset($saved[$lang]) && $saved[$lang] === []) {
                unset($saved[$lang]);
            }
        } else {
            $saved[$lang][(string) $step] = $clean;
        }
        $app->settings()->set('gm_carritos.faqs', $saved);
    }

    /** Lo que se acepta al marcar la casilla del correo: el texto del comerciante o el de serie. */
    public static function consentWording(App $app): string
    {
        $own = Config::str($app, 'consent_text');

        return $own !== '' ? $own : t('If I do not finish the purchase, you can remind me by email (I can unsubscribe at any time).');
    }

    public static function purposeNotice(App $app): string
    {
        $own = Config::str($app, 'purpose_notice');

        return $own !== '' ? $own : t('We will only use your email to remind you of this cart. No advertising or newsletters.');
    }

    public static function whatsappWording(App $app): string
    {
        return t('You can also remind me by WhatsApp (I can unsubscribe at any time).');
    }

    public static function aiReady(App $app): bool
    {
        return Config::bool($app, 'use_ai') && $app->has('ai') && $app->service('ai')->enabled();
    }

    /**
     * La versión de la IA de un recordatorio. Si no está, falla o promete lo que no debe, se queda el texto base.
     *
     * @param array<string,string> $copy     texto base ya relleno
     * @param array<string,mixed>  $snapshot total (céntimos), currency, items, category, lines
     *
     * @return array{copy:array<string,string>,ai:bool}
     */
    public static function personalize(App $app, array $copy, int $step, string $lang, string $shop, string $design, array $snapshot): array
    {
        $final = $step === 72;
        $products = [];
        foreach (array_slice($snapshot['lines'] ?? [], 0, 6) as $line) {
            $products[] = ['name' => (string) $line['name'], 'qty' => (int) $line['qty'], 'price' => ((int) $line['price']) / 100];
        }
        $rules = ['preserve_baseline_intent_and_tone', 'output_same_locale_as_input', 'one_cta_only', 'no_emojis', 'no_false_urgency', 'no_fear_mongering'];
        $rules[] = $final ? 'forbidden_terms: discount, coupon, gift, free_shipping (NEVER mention any)' : 'no_discount_unless_baseline_has_it';
        array_push($rules, 'subject_40_60_chars', 'preheader_80_130_chars', 'body_60_180_words');
        $task = [
            'task' => 'personalize_cart_recovery_email',
            'instructions' => 'Rewrite the BASELINE text adapting it to the cart products, store name and template style. Keep the same intent and stage. Output language MUST match locale. Return ONLY JSON with keys: subject, preheader, headline, body, cta.',
            'stage_hours' => $step,
            'is_final_stage' => $final,
            'locale' => $lang,
            'template_code' => $design,
            'rules' => $rules,
            'output_format' => ['subject' => 'string', 'preheader' => 'string', 'headline' => 'string', 'body' => "string (plain text, paragraph breaks with \n\n)", 'cta' => 'string (3-5 words)'],
        ];
        $data = [
            'shop_name' => $shop,
            'baseline' => $copy,
            'cart' => [
                'total' => ((int) ($snapshot['total'] ?? 0)) / 100,
                'currency' => (string) ($snapshot['currency'] ?? 'EUR'),
                'items_count' => (int) ($snapshot['items'] ?? 0),
                'category_top' => (string) ($snapshot['category'] ?? ''),
            ],
            'products' => $products,
        ];

        return self::ask($app, $copy, $task, $data, $final);
    }

    /**
     * @param array<string,string> $copy
     *
     * @return array{copy:array<string,string>,ai:bool}
     */
    public static function personalizeWinback(App $app, array $copy, string $lang, string $shop): array
    {
        $task = [
            'task' => 'personalize_winback_email',
            'instructions' => 'Rewrite the BASELINE text adapting it to the store and recommendations. Output language MUST match locale.',
            'locale' => $lang,
            'rules' => ['preserve_baseline_intent_and_tone', 'one_cta_only', 'no_emojis', 'no_false_urgency', 'no_discount_unless_baseline_has_it', 'subject_40_60_chars', 'body_60_160_words'],
            'output_format' => ['subject' => 'string', 'preheader' => 'string', 'headline' => 'string', 'body' => 'string', 'cta' => 'string'],
        ];

        return self::ask($app, $copy, $task, ['shop_name' => $shop, 'baseline' => $copy], false);
    }

    /**
     * @param array<string,string> $copy
     * @param array<string,mixed>  $task
     * @param array<string,mixed>  $data
     *
     * @return array{copy:array<string,string>,ai:bool}
     */
    private static function ask(App $app, array $copy, array $task, array $data, bool $final): array
    {
        $same = ['copy' => $copy, 'ai' => false];
        if (!self::aiReady($app)) {
            return $same;
        }
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $properties = [];
        foreach (GenericCopy::FIELDS as $field) {
            $properties[$field] = ['type' => 'string'];
        }
        try {
            $result = $app->service('ai')->ask(self::TASK, [
                'system' => self::SYSTEM,
                'messages' => [['role' => 'user', 'content' => (string) json_encode($task, $flags) . "\n\n" . Prompt::fence('CART', (string) json_encode($data, $flags))]],
                'schema' => ['type' => 'object', 'properties' => $properties, 'required' => GenericCopy::FIELDS, 'additionalProperties' => false],
                'max_tokens' => 900,
                'temperature' => 0.6,
                'timeout' => 30,
            ], 'economy');
            $json = is_array($result->json) ? $result->json : Prompt::decodeJson((string) $result->text);
        } catch (\Throwable $e) {
            Activity::error($app, 'ai', $e);

            return $same;
        }
        if (!is_array($json) || !isset($json['subject'], $json['body']) || !is_string($json['subject']) || !is_string($json['body']) || trim($json['subject']) === '' || trim($json['body']) === '') {
            return $same;
        }
        $out = $copy;
        foreach (GenericCopy::FIELDS as $field) {
            if (isset($json[$field]) && is_string($json[$field]) && trim($json[$field]) !== '') {
                $value = trim(strip_tags($json[$field]));
                if ($field !== 'body') {
                    $value = (string) preg_replace('/\s+/', ' ', $value);
                }
                $out[$field] = self::cut($value, self::LIMITS[$field]);
            }
        }
        if (self::promises($out, $copy, $final)) {
            Activity::log($app, 'ai_discarded', 'The AI text mentioned a discount or a gift', null, 'warn');

            return $same;
        }

        return ['copy' => $out, 'ai' => true];
    }

    /**
     * ¿Habla de descuentos, regalos o gratuidades que el texto base no tenía? En el último aviso no se admite ninguno.
     *
     * @param array<string,string> $out
     * @param array<string,string> $base
     */
    private static function promises(array $out, array $base, bool $final): bool
    {
        $new = self::lower(implode("\n", $out));
        $old = self::lower(implode("\n", $base));
        foreach (self::FINAL_FORBIDDEN as $term) {
            if (strpos($new, $term) !== false && ($final || strpos($old, $term) === false)) {
                return true;
            }
        }

        return preg_match('/-\s?\d{1,2}\s?%|\d{1,2}\s?%\s?(de\s)?(dto|descuento|off|rabatt|remise|sconto|desconto)/u', $new) === 1;
    }

    /**
     * @param array<int,mixed> $rows
     *
     * @return array<int,array{0:string,1:string}>
     */
    private static function cleanFaqs(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $question = self::cut(trim((string) ($row[0] ?? '')), 120);
            $answer = self::cut(trim((string) ($row[1] ?? '')), 240);
            if ($question !== '' && $answer !== '') {
                $out[] = [$question, $answer];
            }
        }

        return array_slice($out, 0, self::FAQ_PER_STEP);
    }

    public static function cut(string $text, int $max): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $max, 'UTF-8');
        }

        return (string) preg_replace('/^(.{0,' . $max . '}).*$/us', '$1', $text);
    }

    private static function lower(string $text): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    }
}
