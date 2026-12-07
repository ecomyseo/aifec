<?php
/**
 * AIFEC — clientes: publica el servicio «customers» y quita la casilla de publicidad a quien se da de baja.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Modules\Customers\Customers;

return static function (App $app): void {
    $app->bind('customers', static function (App $app): Customers {
        return new Customers($app);
    });

    // Baja de publicidad desde un correo: la ficha del cliente queda sin la casilla y consta cuándo la retiró.
    $app->hooks()->on('mail.optout', static function ($email) use ($app): void {
        $id = $app->db()->value('SELECT id FROM {customers} WHERE email = ?', [(string) $email]);
        if ($id !== null) {
            $app->service('customers')->consent((int) $id, (string) $email, 'marketing', false, '', 'unsubscribe');
        }
    });
};
