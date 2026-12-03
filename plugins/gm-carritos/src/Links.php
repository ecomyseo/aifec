<?php
/**
 * AIFEC — GM abandoned carts: las direcciones firmadas que van en los correos (volver al carrito, baja y apertura).
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;
use Aifec\Security\Crypto;
use Aifec\Security\Signer;

final class Links
{
    private const RESTORE_DAYS = 30;
    private const OPEN_DAYS = 90;
    /** La baja no caduca: la ficha vale hasta el año 2100. */
    private const FOREVER = 4102444800;

    public static function restore(App $app, int $rowId, int $sendId): string
    {
        return self::url($app, '/gm-carritos/volver', ['t' => 'r', 'c' => $rowId, 's' => $sendId], $app->clock()->now() + self::RESTORE_DAYS * 86400);
    }

    public static function pixel(App $app, int $sendId): string
    {
        return self::url($app, '/gm-carritos/abierto', ['t' => 'o', 's' => $sendId], $app->clock()->now() + self::OPEN_DAYS * 86400);
    }

    /** La dirección del correo y el teléfono viajan cifrados: así no quedan a la vista en los registros del servidor. */
    public static function unsubscribe(App $app, string $email, string $phone = ''): string
    {
        $data = self::crypto($app)->encrypt((string) json_encode([$email, $phone]));

        return self::url($app, '/gm-carritos/baja', ['t' => 'u', 'd' => $data], self::FOREVER);
    }

    /** @return array<mixed>|null los datos de la ficha si es buena y del tipo pedido */
    public static function read(App $app, string $token, string $type): ?array
    {
        if ($token === '' || strlen($token) > 2000) {
            return null;
        }
        $payload = self::signer($app)->verify($token, $app->clock()->now());

        return is_array($payload) && isset($payload['t']) && $payload['t'] === $type ? $payload : null;
    }

    /** @return array{0:string,1:string}|null correo y teléfono de una ficha de baja */
    public static function readUnsubscribe(App $app, string $token): ?array
    {
        $payload = self::read($app, $token, 'u');
        if ($payload === null || !isset($payload['d']) || !is_string($payload['d'])) {
            return null;
        }
        $plain = self::crypto($app)->decrypt($payload['d']);
        $pair = $plain === null ? null : json_decode($plain, true);

        return is_array($pair) && isset($pair[0], $pair[1]) ? [(string) $pair[0], (string) $pair[1]] : null;
    }

    public static function home(App $app, string $lang): string
    {
        return $app->url()->trustedOrigin() === null
            ? $app->url()->abs('/', [], $lang)
            : self::absolute($app, $app->url()->to('/', [], $lang));
    }

    /** Una dirección de la propia tienda, completa y con el dominio configurado (nunca el de la cabecera de la petición). */
    public static function absolute(App $app, string $url): string
    {
        if ($url === '' || preg_match('~^https?://~i', $url) === 1) {
            return $url;
        }
        $origin = $app->url()->trustedOrigin();
        if ($origin === null) {
            $origin = $app->url()->origin();
        }

        return rtrim($origin, '/') . '/' . ltrim($url, '/');
    }

    /** La política de privacidad: la configurada, una página que hable de ella o, si no hay, la portada. */
    public static function privacy(App $app, string $lang): string
    {
        $configured = Config::str($app, 'privacy_url');
        if ($configured !== '') {
            return self::absolute($app, $configured);
        }
        if ($app->has('cms') && $app->db()->tableExists('page_i18n')) {
            $id = $app->db()->value(
                "SELECT p.id FROM {pages} p JOIN {page_i18n} i ON i.page_id = p.id
                 WHERE p.status = 'published' AND (LOWER(i.title) LIKE '%privac%' OR LOWER(i.title) LIKE '%datos%') ORDER BY p.id LIMIT 1"
            );
            if ($id !== null) {
                return self::absolute($app, $app->url()->entity('page', (int) $id, $lang));
            }
        }

        return self::home($app, $lang);
    }

    /** @param array<string,mixed> $payload */
    private static function url(App $app, string $path, array $payload, int $expires): string
    {
        $token = self::signer($app)->sign($payload, $expires);

        return self::absolute($app, $app->url()->plain($path, ['t' => $token]));
    }

    private static function signer(App $app): Signer
    {
        return new Signer(hash_hmac('sha256', 'gm_carritos.link', $app->site()->secret()));
    }

    private static function crypto(App $app): Crypto
    {
        return new Crypto(hash_hmac('sha256', 'gm_carritos.data', $app->site()->secret()));
    }
}
