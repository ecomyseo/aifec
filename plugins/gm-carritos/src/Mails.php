<?php
/**
 * AIFEC — GM abandoned carts: cómo se compone cada correo (diseño, asunto, productos y enlaces) y cómo entra en la cola.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;

final class Mails
{
    public const TEMPLATE = 'gm_carritos_recovery';
    public const WINBACK = 'gm_carritos_winback';

    private const SUBJECT_MAX = 150;
    private const NAME_IN_SUBJECT = 36;
    private const BIG_TICKET = 20000;
    private const HOME_WORDS = ['moda', 'ropa', 'fashion', 'clothing', 'hogar', 'home', 'decor'];
    private const PLAIN_WORDS = '/servicio|service|b2b|consultor|\bpro\b/u';

    /**
     * El diseño que toca: el que se pida, el fijado en el panel o, en automático, el que mejor va con el carrito.
     *
     * @param array<string,mixed> $snapshot
     */
    public static function design(App $app, array $snapshot, string $chosen = ''): string
    {
        foreach ([$chosen, Config::str($app, 'design')] as $code) {
            if (in_array($code, Config::DESIGNS, true)) {
                return $code;
            }
            if ($code === 'auto') {
                break;
            }
        }
        $units = (int) ($snapshot['items'] ?? 0);
        if ($units === 1 && (int) ($snapshot['total'] ?? 0) >= self::BIG_TICKET) {
            return 'single_focus';
        }
        if ($units >= 3) {
            return 'grid_catalog';
        }
        $category = mb_strtolower((string) ($snapshot['category'] ?? ''), 'UTF-8');
        foreach (self::HOME_WORDS as $word) {
            if (strpos($category, $word) !== false) {
                return 'hero_visual';
            }
        }

        return preg_match(self::PLAIN_WORDS, $category) === 1 ? 'minimal_text' : 'editorial';
    }

    /**
     * El recordatorio de un carrito.
     *
     * @param array<string,mixed> $row fila de gm_carritos_cart
     *
     * @return array{data:array<string,mixed>,lang:string,design:string,ai:bool}
     */
    public static function compose(App $app, array $row, int $step, int $sendId): array
    {
        $lang = (string) $row['lang'] !== '' ? (string) $row['lang'] : $app->defaultLang();
        $shop = Config::shopName($app, $lang);
        $snapshot = [
            'total' => (int) $row['total'],
            'currency' => (string) $row['currency'],
            'items' => (int) $row['items'],
            'category' => (string) $row['category'],
            'lines' => Carts::lines($row),
        ];
        $design = self::design($app, $snapshot);
        $first = (string) ($snapshot['lines'][0]['name'] ?? '');
        $base = GenericCopy::fill(Content::base($app, $lang, $step), $shop, $first);
        $written = Content::personalize($app, $base, $step, $lang, $shop, $design, $snapshot);
        $copy = GenericCopy::fill($written['copy'], $shop, $first);
        $copy['subject'] = self::subject($app, $copy['subject'], $lang, $snapshot);
        $links = [
            'restore' => Links::restore($app, (int) $row['id'], $sendId),
            'unsubscribe' => Links::unsubscribe($app, (string) $row['email'], (string) $row['phone']),
            'pixel' => Config::bool($app, 'track_opens') ? Links::pixel($app, $sendId) : '',
        ];
        $data = self::data($app, $lang, $copy, $design, $snapshot, $links, self::faqs($app, $lang, $step), $written['ai']);

        return ['data' => $data, 'lang' => $lang, 'design' => $design, 'ai' => $written['ai']];
    }

    /**
     * El correo de reactivación de un cliente que hace tiempo que no compra: sin productos y con enlace a la portada.
     *
     * @return array{data:array<string,mixed>,lang:string,design:string,ai:bool}
     */
    public static function composeWinback(App $app, string $email, string $lang): array
    {
        $lang = $lang !== '' ? $lang : $app->defaultLang();
        $shop = Config::shopName($app, $lang);
        $base = GenericCopy::fill(Content::base($app, $lang, 'winback'), $shop, '');
        $written = Content::personalizeWinback($app, $base, $lang, $shop);
        $copy = GenericCopy::fill($written['copy'], $shop, '');
        $links = ['restore' => Links::home($app, $lang), 'unsubscribe' => Links::unsubscribe($app, $email), 'pixel' => ''];
        $data = self::data($app, $lang, $copy, 'editorial', self::nothing($app), $links, [], $written['ai']);
        $data['winback'] = true;

        return ['data' => $data, 'lang' => $lang, 'design' => 'editorial', 'ai' => $written['ai']];
    }

    /**
     * Datos de muestra para la vista previa (enlaces muertos) o para el correo de prueba (enlaces firmados a ninguna parte).
     *
     * @param int|string           $step etapa o «winback»
     * @param array<string,string> $copy lo escrito en el formulario; vacío = lo guardado
     *
     * @return array<string,mixed>
     */
    public static function sample(App $app, string $lang, $step, array $copy, string $design, bool $preview): array
    {
        $shop = Config::shopName($app, $lang);
        $currency = $app->settings()->str('shop.currency', 'EUR');
        $winback = $step === 'winback';
        $lines = [];
        if (!$winback) {
            $products = $preview
                ? [['Demo product', 4990, 'DEMO-01'], ['Extra accessory', 1990, 'DEMO-02']]
                : [['Sample product', 1990, 'PREVIEW']];
            foreach ($products as [$name, $price, $ref]) {
                $lines[] = [
                    'product_id' => 0, 'variant_id' => 0, 'name' => $app->i18n()->t($name, [], $lang), 'variant' => '', 'ref' => $ref,
                    'qty' => 1, 'price' => $price, 'image' => '', 'url' => '#',
                ];
            }
        }
        $snapshot = ['total' => (int) array_sum(array_column($lines, 'price')), 'currency' => $currency, 'items' => count($lines), 'category' => '', 'lines' => $lines];
        $base = Content::base($app, $lang, $step);
        foreach (GenericCopy::FIELDS as $field) {
            if (isset($copy[$field]) && trim($copy[$field]) !== '') {
                $base[$field] = Content::cut(trim(str_replace("\r\n", "\n", $copy[$field])), Content::LIMITS[$field]);
            }
        }
        $filled = GenericCopy::fill($base, $shop, (string) ($lines[0]['name'] ?? ''));
        if (!$winback) {
            $filled['subject'] = self::subject($app, $filled['subject'], $lang, $snapshot);
        }
        if ($preview) {
            $links = ['restore' => '#', 'unsubscribe' => '#', 'pixel' => ''];
        } else {
            $links = ['restore' => $winback ? Links::home($app, $lang) : Links::restore($app, 0, 0), 'unsubscribe' => Links::unsubscribe($app, ''), 'pixel' => ''];
        }
        $code = $winback ? 'editorial' : self::design($app, $snapshot, $design);
        $data = self::data($app, $lang, $filled, $code, $snapshot, $links, $winback ? [] : self::faqs($app, $lang, (int) $step), false);
        $data['winback'] = $winback;
        $data['preview'] = $preview;

        return $data;
    }

    /** El HTML completo de la vista previa. */
    public static function preview(App $app, string $lang, $step, array $copy, string $design): string
    {
        $data = self::sample($app, $lang, $step, $copy, $design, true);

        return (string) $app->service('mailer')->render($step === 'winback' ? self::WINBACK : self::TEMPLATE, $data, $lang)['html'];
    }

    /** El correo de prueba del panel. Devuelve el estado en que queda: sent|queued|held|failed|invalid_email */
    public static function sendTest(App $app, string $email, string $lang, $step, string $design): string
    {
        $to = Permissions::email($email);
        if ($to === '') {
            return 'invalid_email';
        }
        $data = self::sample($app, $lang, $step, [], $design, false);
        $data['subject'] = '[PREVIEW] ' . $data['subject'];
        $id = (int) $app->service('mailer')->queue($step === 'winback' ? self::WINBACK : self::TEMPLATE, $to, $data, [
            'locale' => $lang, 'now' => true, 'approved' => true, 'related' => 'gm_carritos:test',
        ]);

        return $id === 0 ? 'failed' : Sequence::mailState($app, $id)['status'];
    }

    /**
     * Pone el correo en la cola (en modo de pruebas, hacia la dirección de pruebas).
     *
     * @param array<string,mixed> $data
     *
     * @return array{id:int,reason:string,subject:string}
     */
    public static function queue(App $app, string $template, string $email, string $name, array $data, string $lang, string $related, bool $manual): array
    {
        $to = $email;
        if (Config::bool($app, 'test_mode')) {
            $to = Permissions::email(Config::str($app, 'test_email'));
            if ($to === '') {
                return ['id' => 0, 'reason' => 'test_email_invalid', 'subject' => (string) $data['subject']];
            }
            $data['test_real'] = $email;
            $data['subject'] = '[TEST → ' . $email . '] ' . $data['subject'];
            $name = '';
        }
        $options = ['locale' => $lang, 'to_name' => $name, 'related' => $related, 'now' => true, 'retries' => 3, 'approved' => $manual];
        $reply = Permissions::email(Config::str($app, 'reply_to'));
        if ($reply !== '') {
            $options['reply_to'] = $reply;
        }
        $id = (int) $app->service('mailer')->queue($template, $to, $data, $options);

        return ['id' => $id, 'reason' => $id === 0 ? 'silenced' : '', 'subject' => (string) $data['subject']];
    }

    /** @return array<int,array{0:string,1:string}> */
    private static function faqs(App $app, string $lang, int $step): array
    {
        return Config::bool($app, 'faq') ? array_slice(Content::faqs($app, $lang, $step), 0, Content::FAQ_PER_STEP) : [];
    }

    /**
     * Un asunto que no nombra ni el primer producto ni el importe se completa con uno de los dos.
     *
     * @param array<string,mixed> $snapshot
     */
    private static function subject(App $app, string $subject, string $lang, array $snapshot): string
    {
        $subject = trim($subject) !== '' ? trim($subject) : GenericCopy::label($lang, 'subject');
        $first = (string) ($snapshot['lines'][0]['name'] ?? '');
        $total = (int) ($snapshot['total'] ?? 0);
        $money = $total > 0 ? $app->i18n()->money($total, (string) $snapshot['currency'], $lang) : '';
        $named = $first !== '' && mb_stripos($subject, $first, 0, 'UTF-8') !== false;
        $priced = $money !== '' && strpos($subject, $money) !== false;
        if (!$named && !$priced) {
            if ($first !== '') {
                $short = mb_strlen($first, 'UTF-8') > self::NAME_IN_SUBJECT ? mb_substr($first, 0, 33, 'UTF-8') . '…' : $first;
                $subject = $short . ' · ' . $subject;
            } elseif ($money !== '') {
                $subject = $money . ' · ' . $subject;
            }
        }

        return Content::cut($subject, self::SUBJECT_MAX);
    }

    /** @return array<string,mixed> */
    private static function nothing(App $app): array
    {
        return ['total' => 0, 'currency' => $app->settings()->str('shop.currency', 'EUR'), 'items' => 0, 'category' => '', 'lines' => []];
    }

    /**
     * Lo que reciben las plantillas. Todo ya formateado: las vistas solo pintan.
     *
     * @param array<string,string>               $copy
     * @param array<string,mixed>                $snapshot
     * @param array{restore:string,unsubscribe:string,pixel:string} $links
     * @param array<int,array{0:string,1:string}> $faqs
     *
     * @return array<string,mixed>
     */
    private static function data(App $app, string $lang, array $copy, string $design, array $snapshot, array $links, array $faqs, bool $ai): array
    {
        $currency = (string) $snapshot['currency'];
        $lines = [];
        foreach ($snapshot['lines'] as $line) {
            $line['price_text'] = $app->i18n()->money((int) ($line['price'] ?? 0), $currency, $lang);
            $lines[] = $line;
        }
        $color = Config::brandColor($app, 'brand_color');
        $text = Config::brandColor($app, 'brand_text');
        $custom = strcasecmp($color, (string) Config::DEFAULTS['brand_color']) !== 0 || strcasecmp($text, (string) Config::DEFAULTS['brand_text']) !== 0;

        return [
            'subject' => $copy['subject'],
            'preheader' => $copy['preheader'],
            'headline' => $copy['headline'],
            'body' => $copy['body'],
            'cta' => $copy['cta'] !== '' ? $copy['cta'] : GenericCopy::label($lang, 'cta'),
            'design' => $design,
            'lines' => $lines,
            'total_text' => $app->i18n()->money((int) $snapshot['total'], $currency, $lang),
            'color' => $custom ? $color : '',
            'color_text' => $custom ? $text : '',
            'restore_url' => $links['restore'],
            'unsubscribe_url' => $links['unsubscribe'],
            'privacy_url' => $links['unsubscribe'] === '#' ? '#' : Links::privacy($app, $lang),
            'pixel' => $links['pixel'],
            'faqs' => $faqs,
            'ai' => $ai,
            'lang' => $lang,
            'winback' => false,
            'test_real' => '',
            'preview' => false,
        ];
    }
}
