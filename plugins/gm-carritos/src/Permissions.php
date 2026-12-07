<?php
/**
 * AIFEC — GM abandoned carts: a quién se le puede escribir. Bajas, permisos de la caja y de las novedades.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;
use Aifec\Modules\Mail\OptOut;
use Aifec\Modules\Orders\Checkout\BuyerCode;

final class Permissions
{
    public static function email(string $email): string
    {
        $email = strtolower(trim($email));

        return strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }

    /** El teléfono en la forma en la que se envía (con prefijo, solo cifras), o '' si no vale. */
    public static function phone(App $app, string $phone): string
    {
        return $phone === '' ? '' : BuyerCode::phone($app, $phone);
    }

    /** Vale tanto la baja de los recordatorios como la baja general de publicidad de la tienda. */
    public static function unsubscribed(App $app, string $kind, string $value): bool
    {
        if ($value === '') {
            return false;
        }

        return self::listed($app, $kind, $value) || ($kind === 'email' && $app->has('mailer') && OptOut::has($app, $value));
    }

    private static function listed(App $app, string $kind, string $value): bool
    {
        return $app->db()->value('SELECT id FROM {gm_carritos_unsub} WHERE kind = ? AND value = ?', [$kind, $value]) !== null;
    }

    /** Apunta la baja del correo (y la del teléfono) y anula lo que quedara programado para esa dirección. */
    public static function unsubscribe(App $app, string $email, string $phone = '', string $source = 'link'): void
    {
        $email = self::email($email);
        $phone = self::phone($app, $phone);
        $now = $app->clock()->sql();
        foreach (['email' => $email, 'phone' => $phone] as $kind => $value) {
            if ($value === '' || self::listed($app, $kind, $value)) {
                continue;
            }
            try {
                $app->db()->insert('gm_carritos_unsub', ['kind' => $kind, 'value' => $value, 'source' => $source, 'created_at' => $now]);
            } catch (\Throwable $e) {
                if (!self::listed($app, $kind, $value)) {
                    throw $e;
                }
            }
        }
        if ($email !== '') {
            $db = $app->db();
            $db->run(
                "UPDATE {gm_carritos_sends} SET status = 'skipped', reason = 'unsubscribed' WHERE status = 'pending'
                 AND ref_id IN (SELECT id FROM {gm_carritos_cart} WHERE email = ?)",
                [$email]
            );
            $db->run(
                "UPDATE {gm_carritos_winback} SET status = 'skipped', reason = 'unsubscribed', updated_at = ? WHERE email = ? AND status = 'pending'",
                [$now, $email]
            );
            // Quien no quiere recordatorios tampoco quiere el resto de la publicidad. Repetirlo no hace nada.
            if ($app->has('mailer')) {
                OptOut::add($app, $email, 'carts');
            }
        }
    }

    /** Guarda lo que se marcó o desmarcó en la caja. Si repite lo último que ya constaba, no se añade nada. */
    public static function consent(App $app, string $email, string $phone, string $channel, bool $granted, string $wording, ?int $cartId, string $source = 'checkout'): void
    {
        $email = self::email($email);
        $phone = self::phone($app, $phone);
        if ($email === '' && $cartId === null) {
            return;
        }
        $last = $app->db()->row(
            'SELECT email, phone, granted, cart_id FROM {gm_carritos_consents} WHERE channel = ? AND (email = ? OR cart_id = ?) ORDER BY id DESC LIMIT 1',
            [$channel, $email !== '' ? $email : '-', $cartId !== null ? $cartId : 0]
        );
        if ($last !== null && (bool) $last['granted'] === $granted && (string) $last['email'] === $email && (string) $last['phone'] === $phone
            && (int) $last['cart_id'] === (int) $cartId) {
            return;
        }
        $app->db()->insert('gm_carritos_consents', [
            'email' => $email,
            'phone' => $phone,
            'channel' => $channel,
            'granted' => $granted ? 1 : 0,
            'wording' => $wording,
            'source' => $source,
            'cart_id' => $cartId,
            'created_at' => $app->clock()->sql(),
        ]);
    }

    /**
     * Lo último que dijo esa dirección (o, si aún no se sabía, ese carrito). null si no ha dicho nada. Sin dirección (la
     * tienda todavía no la tiene guardada en el carrito) vale lo último que se dijo desde ese carrito.
     */
    public static function latest(App $app, string $channel, string $email, int $cartId): ?bool
    {
        $value = $email !== ''
            ? $app->db()->value(
                "SELECT granted FROM {gm_carritos_consents} WHERE channel = ? AND (email = ? OR (cart_id = ? AND email = '')) ORDER BY id DESC LIMIT 1",
                [$channel, $email, $cartId]
            )
            : $app->db()->value(
                'SELECT granted FROM {gm_carritos_consents} WHERE channel = ? AND cart_id = ? ORDER BY id DESC LIMIT 1',
                [$channel, $cartId]
            );

        return $value === null ? null : (bool) $value;
    }

    public static function newsletter(App $app, string $email): bool
    {
        if ($email === '') {
            return false;
        }

        return (int) $app->db()->value('SELECT marketing FROM {customers} WHERE email = ?', [$email]) === 1;
    }

    /**
     * ¿Se le puede mandar el recordatorio por correo? No mira las bajas: se comprueban aparte y mandan sobre todo.
     *
     * @param array<string,mixed> $row fila de gm_carritos_cart
     */
    public static function allowed(App $app, array $row): bool
    {
        $email = (string) $row['email'];
        if (Config::bool($app, 'newsletter') && self::newsletter($app, $email)) {
            return true;
        }
        if (Config::bool($app, 'checkbox') && self::latest($app, 'email', $email, (int) $row['cart_id']) === true) {
            return true;
        }

        return Config::bool($app, 'legitimate');
    }

    /**
     * @param array<string,mixed> $row
     *
     * @return string unsubscribed|accepted|rejected|newsletter|unknown
     */
    public static function status(App $app, array $row): string
    {
        $email = (string) $row['email'];
        if (self::unsubscribed($app, 'email', $email)) {
            return 'unsubscribed';
        }
        $latest = self::latest($app, 'email', $email, (int) $row['cart_id']);
        if ($latest !== null) {
            return $latest ? 'accepted' : 'rejected';
        }

        return self::newsletter($app, $email) ? 'newsletter' : 'unknown';
    }

    /** @param array<string,mixed> $row */
    public static function whatsappAllowed(App $app, array $row): bool
    {
        $phone = self::phone($app, (string) $row['phone']);
        if ($phone === '' || self::unsubscribed($app, 'phone', $phone)) {
            return false;
        }
        if (!Config::bool($app, 'wa_consent')) {
            return true;
        }

        return self::latest($app, 'whatsapp', (string) $row['email'], (int) $row['cart_id']) === true;
    }
}
