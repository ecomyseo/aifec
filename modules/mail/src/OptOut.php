<?php
/**
 * AIFEC — baja de correos publicitarios: quién la ha pedido y el enlace de cada destinatario.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Mail;

use Aifec\Kernel\App;
use Aifec\Security\Crypto;

/**
 * La baja corta SOLO la publicidad (plantillas con «marketing» => true). Los pedidos, envíos, facturas, devoluciones y los
 * correos de acceso siguen llegando.
 *
 * Una baja nueva lanza el gancho «mail.optout» (string $correo, string $origen) para que cada módulo la apunte en lo suyo, y
 * avisa al dueño de la tienda con la plantilla «optout_shop» para que la dé también de baja en sus otros sistemas.
 */
final class OptOut
{
    public static function normalise(string $email): string
    {
        $email = strtolower(trim($email));

        return strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }

    public static function has(App $app, string $email): bool
    {
        $email = self::normalise($email);

        return $email !== '' && $app->db()->value('SELECT id FROM {mail_optouts} WHERE email = ?', [$email]) !== null;
    }

    /**
     * @param string $source link | form | one-click | carts | panel
     *
     * @return bool true si es una baja nueva; repetirla no hace nada
     */
    public static function add(App $app, string $email, string $source = 'link'): bool
    {
        $email = self::normalise($email);
        if ($email === '' || self::has($app, $email)) {
            return false;
        }
        $now = $app->clock()->sql();
        try {
            $app->db()->insert('mail_optouts', ['email' => $email, 'source' => substr($source, 0, 20), 'created_at' => $now, 'updated_at' => $now]);
        } catch (\Throwable $e) {
            if (self::has($app, $email)) {
                return false; // otra petición la apuntó a la vez
            }
            throw $e;
        }
        $app->hooks()->fire('mail.optout', $email, $source);
        self::tellShop($app, $email, $now);

        return true;
    }

    /** La persona ha vuelto a pedir publicidad (marca la casilla). */
    public static function remove(App $app, string $email): void
    {
        $email = self::normalise($email);
        if ($email !== '') {
            $app->db()->run('DELETE FROM {mail_optouts} WHERE email = ?', [$email]);
        }
    }

    /**
     * Dirección absoluta de la página de baja. Con destinatario, el enlace lo lleva cifrado y no caduca; sin él (vista
     * previa), la página pide el correo.
     */
    public static function url(App $app, string $email = '', ?string $lang = null, string $path = '/baja'): string
    {
        $email = self::normalise($email);
        $query = $email !== '' ? ['d' => self::crypto($app)->encrypt($email)] : [];

        return $app->url()->abs($path, $query, $lang);
    }

    /** El correo que lleva un enlace de baja, o '' si no es bueno. */
    public static function read(App $app, string $token): string
    {
        if ($token === '' || strlen($token) > 600) {
            return '';
        }
        $plain = self::crypto($app)->decrypt($token);

        return $plain === null ? '' : self::normalise($plain);
    }

    private static function tellShop(App $app, string $email, string $when): void
    {
        $owner = self::normalise($app->settings()->str('store.email'));
        if ($owner === '' || !$app->has('mailer')) {
            return;
        }
        try {
            $app->service('mailer')->queue('optout_shop', $owner, ['email' => $email, 'date' => $when], ['related' => 'optout', 'now' => true]);
        } catch (\Throwable $e) {
            $app->log()->exception($e, 'mail');
        }
    }

    private static function crypto(App $app): Crypto
    {
        return new Crypto(hash_hmac('sha256', 'mail.optout', $app->site()->secret()));
    }
}
