<?php
/**
 * AIFEC — GM abandoned carts: los derechos de la persona. Su copia de datos incluye lo que guarda el plugin; al
 * anonimizarla se borran sus carritos y mensajes. Las bajas se conservan: son lo que impide volver a escribirle.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;

final class Privacy
{
    /**
     * @param array<string,mixed> $data
     *
     * @return array<string,mixed>
     */
    public static function export(App $app, array $data, int $customerId): array
    {
        $db = $app->db();
        $email = Permissions::email((string) ($data['customer']['email'] ?? ''));
        $key = $email !== '' ? $email : '-';
        $carts = $db->select(
            'SELECT id, email, phone, name, total, currency, items, snapshot, status, created_at, updated_at, recovered_at
             FROM {gm_carritos_cart} WHERE customer_id = ? OR email = ? ORDER BY id',
            [$customerId, $key]
        );
        $sends = [];
        foreach ($carts as $cart) {
            $found = $db->select(
                'SELECT ref_id, step, channel, status, subject, sent_at, opened_at, clicked_at FROM {gm_carritos_sends} WHERE ref_id = ? ORDER BY id',
                [(int) $cart['id']]
            );
            $sends = array_merge($sends, $found);
        }
        $data['gm_carritos'] = [
            'carts' => $carts,
            'messages' => $sends,
            'consents' => $db->select('SELECT channel, granted, wording, source, phone, created_at FROM {gm_carritos_consents} WHERE email = ? ORDER BY id', [$key]),
            'winback' => $db->select('SELECT status, due_at, sent_at, created_at FROM {gm_carritos_winback} WHERE customer_id = ? OR email = ? ORDER BY id', [$customerId, $key]),
            'unsubscriptions' => $db->select("SELECT kind, source, created_at FROM {gm_carritos_unsub} WHERE kind = 'email' AND value = ? ORDER BY id", [$key]),
        ];

        return $data;
    }

    public static function forget(App $app, int $customerId, string $email): void
    {
        $db = $app->db();
        $email = Permissions::email($email);
        $key = $email !== '' ? $email : '-';
        // Sin cuenta (0) se borra solo por correo: nunca las filas de todos los invitados.
        $customerId = $customerId > 0 ? $customerId : -1;
        $rows = $db->select('SELECT id, cart_id FROM {gm_carritos_cart} WHERE customer_id = ? OR email = ?', [$customerId, $key]);
        foreach ($rows as $row) {
            $db->run("UPDATE {gm_carritos_consents} SET email = '', phone = '' WHERE cart_id = ?", [(int) $row['cart_id']]);
            $db->delete('gm_carritos_sends', ['ref_id' => (int) $row['id']]);
            $db->delete('gm_carritos_cart', ['id' => (int) $row['id']]);
        }
        $db->run("UPDATE {gm_carritos_consents} SET email = '', phone = '' WHERE email = ?", [$key]);
        $db->run('DELETE FROM {gm_carritos_winback} WHERE customer_id = ? OR email = ?', [$customerId, $key]);
    }
}
