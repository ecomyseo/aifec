<?php
/**
 * AIFEC — GM abandoned carts: el aviso por WhatsApp a través de mensajero.gmartos.es. Solo sale después de un correo
 * enviado, en una etapa, con permiso propio y nunca pasadas 24 horas.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Http\HttpRequest;
use Aifec\Kernel\App;
use Aifec\Modules\Orders\Checkout\BuyerCode;

final class Whatsapp
{
    public const URL = 'https://mensajero.gmartos.es/api/v1/messages';

    private const WINDOW = 86400;

    private const ERRORS = [
        401 => 'unauthorized_bad_key',
        402 => 'quota_or_inactive',
        409 => 'whatsapp_not_connected',
        429 => 'rate_limited',
        502 => 'send_error',
    ];

    public static function configured(App $app): bool
    {
        return $app->secret('gm_carritos.wa_key') !== '';
    }

    public static function enabled(App $app): bool
    {
        return Config::bool($app, 'wa_enabled') && self::configured($app);
    }

    /** @param array{first_name:string,shop_name:string,cart_url:string,cart_total:string} $vars */
    public static function text(App $app, string $lang, array $vars): string
    {
        $text = Config::str($app, 'wa_text');
        if ($text === '') {
            $text = GenericCopy::label($lang, 'wa');
        }
        // Sin nombre, el saludo se queda solo: «Hola, dejaste…».
        if ($vars['first_name'] === '') {
            $text = str_replace([' {first_name}', '{first_name}'], '', $text);
        }
        $replace = [];
        foreach ($vars as $name => $value) {
            $replace['{' . $name . '}'] = $value;
        }
        $out = strtr($text, $replace);
        // Un texto sin el enlace no sirve para nada: se añade al final.
        if (strpos($text, '{cart_url}') === false) {
            $out .= ' ' . $vars['cart_url'];
        }

        return $out;
    }

    /** @return array{ok:bool,error:string,ref:string} */
    public static function send(App $app, string $phone, string $text, string $event = 'abandoned_cart'): array
    {
        $key = $app->secret('gm_carritos.wa_key');
        if ($key === '') {
            return ['ok' => false, 'error' => 'no_key', 'ref' => ''];
        }
        if (!BuyerCode::allowed($app, $phone)) {
            return ['ok' => false, 'error' => 'not_in_allowed_list', 'ref' => ''];
        }
        try {
            $response = $app->http()->send(HttpRequest::postJson(
                self::URL,
                ['to' => $phone, 'text' => $text, 'event' => $event],
                ['Authorization' => 'Bearer ' . $key, 'Accept' => 'application/json'],
                20.0
            ));
        } catch (\Throwable $e) {
            Activity::error($app, 'whatsapp', $e);

            return ['ok' => false, 'error' => 'unreachable', 'ref' => ''];
        }
        $json = $response->json();
        if ($response->ok() && is_array($json) && !empty($json['ok'])) {
            return ['ok' => true, 'error' => '', 'ref' => substr((string) ($json['message_id'] ?? ''), 0, 64)];
        }

        return ['ok' => false, 'error' => self::ERRORS[$response->status] ?? 'http_' . $response->status, 'ref' => ''];
    }

    /**
     * El WhatsApp que acompaña a un correo recién enviado.
     *
     * @param array<string,mixed> $send fila del envío por correo
     * @param array<string,mixed> $row  fila del carrito
     *
     * @return string sent|failed|wa_disabled|wrong_stage|no_phone|no_consent|test_mode|outside_window|duplicate
     */
    public static function afterEmail(App $app, array $send, array $row, bool $manual = false): string
    {
        if (!self::enabled($app)) {
            return 'wa_disabled';
        }
        $step = (int) $send['step'];
        if ((string) $step !== Config::str($app, 'wa_step')) {
            return 'wrong_stage';
        }
        $phone = Permissions::phone($app, (string) $row['phone']);
        if ($phone === '') {
            return 'no_phone';
        }
        if (!Permissions::whatsappAllowed($app, $row)) {
            return 'no_consent';
        }
        if (Config::bool($app, 'test_mode')) {
            return 'test_mode';
        }
        $now = $app->clock()->now();
        $reference = max(\Aifec\Kernel\Clock::parse((string) $row['updated_at']), \Aifec\Kernel\Clock::parse((string) $send['scheduled_at']));
        if (!$manual && $now - $reference > self::WINDOW) {
            return 'outside_window';
        }
        $db = $app->db();
        $where = [(int) $row['id'], $step];
        $existing = $db->row("SELECT id FROM {gm_carritos_sends} WHERE ref_id = ? AND step = ? AND channel = 'whatsapp'", $where);
        if ($existing !== null) {
            if (!$manual) {
                return 'duplicate';
            }
            $id = (int) $existing['id'];
        } else {
            try {
                $id = $db->insert('gm_carritos_sends', [
                    'ref_id' => (int) $row['id'], 'step' => $step, 'channel' => 'whatsapp', 'status' => 'sending',
                    'scheduled_at' => $app->clock()->sql(), 'claimed_at' => $app->clock()->sql(), 'created_at' => $app->clock()->sql(),
                ]);
            } catch (\Throwable $e) {
                Activity::error($app, 'whatsapp', $e, (int) $row['id']);

                return 'duplicate';
            }
        }
        $lang = (string) $row['lang'] !== '' ? (string) $row['lang'] : $app->defaultLang();
        $text = self::text($app, $lang, [
            'first_name' => trim((string) strtok(trim((string) $row['name']), ' ')),
            'shop_name' => Config::shopName($app, $lang),
            'cart_url' => Links::restore($app, (int) $row['id'], $id),
            'cart_total' => $app->i18n()->money((int) $row['total'], (string) $row['currency'], $lang),
        ]);
        $result = self::send($app, $phone, $text);
        $db->update('gm_carritos_sends', [
            'status' => $result['ok'] ? 'sent' : 'failed',
            'reason' => substr($result['error'], 0, 40),
            'sent_at' => $result['ok'] ? $app->clock()->sql() : null,
            'message_ref' => $result['ref'],
        ], ['id' => $id]);
        Activity::log($app, 'whatsapp_' . ($result['ok'] ? 'sent' : 'failed'), $result['error'], (int) $row['id'], $result['ok'] ? 'info' : 'error');

        return $result['ok'] ? 'sent' : 'failed';
    }

    /** El mensaje de prueba del panel: carrito inventado y enlace firmado que lleva a la portada. */
    public static function test(App $app, string $phone, string $lang): array
    {
        $number = Permissions::phone($app, $phone);
        if ($number === '') {
            return ['ok' => false, 'error' => 'no_phone', 'ref' => ''];
        }
        $text = self::text($app, $lang, [
            'first_name' => 'Marta',
            'shop_name' => Config::shopName($app, $lang),
            'cart_url' => Links::restore($app, 0, 0),
            'cart_total' => $app->i18n()->money(7870, $app->settings()->str('shop.currency', 'EUR'), $lang),
        ]);

        return self::send($app, $number, $text, 'test');
    }
}
