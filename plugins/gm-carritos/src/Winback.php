<?php
/**
 * AIFEC — GM abandoned carts: un correo a quien compró hace tiempo y aceptó recibir novedades. Solo entra en la agenda quien
 * paga un pedido con la reactivación encendida: no se repasa el histórico de pedidos.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;
use Aifec\Kernel\Clock;

final class Winback
{
    private const RECONTACT = 7776000;
    private const LATE = 86400;

    public static function enabled(App $app): bool
    {
        return Config::bool($app, 'enabled') && Config::bool($app, 'winback');
    }

    public static function days(App $app): int
    {
        return Config::int($app, 'winback_days', 30, 180);
    }

    /**
     * Un pedido recién pagado pone (o mueve) la cita de ese comprador.
     *
     * @param array<string,mixed> $order
     */
    public static function schedule(App $app, array $order): bool
    {
        if (!self::enabled($app) || !empty($order['test'])) {
            return false;
        }
        $email = Permissions::email((string) ($order['email'] ?? ''));
        if ($email === '' || !Permissions::newsletter($app, $email) || Permissions::unsubscribed($app, 'email', $email)) {
            return false;
        }
        $now = $app->clock()->now();
        $paid = Clock::parse((string) ($order['paid_at'] ?? ''));
        $due = Schedule::adjust($app, ($paid > 0 ? $paid : $now) + self::days($app) * 86400);
        $customerId = isset($order['customer_id']) ? (int) $order['customer_id'] : 0;
        $name = '';
        if ($customerId > 0) {
            $name = trim((string) $app->db()->value('SELECT first_name FROM {customers} WHERE id = ?', [$customerId]));
        }
        $values = [
            'customer_id' => $customerId > 0 ? $customerId : null,
            'lang' => substr((string) ($order['lang'] ?? ''), 0, 8),
            'name' => Content::cut($name, 120),
            'order_id' => (int) ($order['id'] ?? 0),
            'due_at' => $app->clock()->sql($due),
            'status' => 'pending',
            'reason' => '',
            'updated_at' => $app->clock()->sql(),
        ];
        $db = $app->db();
        $existing = $db->row('SELECT id FROM {gm_carritos_winback} WHERE email = ?', [$email]);
        try {
            if ($existing === null) {
                $db->insert('gm_carritos_winback', $values + ['email' => $email, 'ai' => 0, 'created_at' => $app->clock()->sql()]);
            } else {
                $db->update('gm_carritos_winback', $values, ['id' => (int) $existing['id']]);
            }
        } catch (\Throwable $e) {
            // Dos avisos del mismo pedido a la vez: el otro ya la ha apuntado.
            Activity::error($app, 'winback', $e);

            return false;
        }

        return true;
    }

    /** @return array{sent:int,skipped:int,failed:int} */
    public static function process(App $app): array
    {
        $out = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        if (!Config::gate($app) || !Config::bool($app, 'winback')) {
            return $out;
        }
        self::tidy($app);
        $db = $app->db();
        $now = $app->clock()->now();
        $due = $db->select(
            "SELECT * FROM {gm_carritos_winback} WHERE status = 'pending' AND due_at <= ? ORDER BY due_at, id LIMIT " . Config::int($app, 'throttle', 1, 500),
            [$app->clock()->sql($now)]
        );
        foreach ($due as $row) {
            $id = (int) $row['id'];
            if (!Schedule::allowed($app, $now)) {
                $db->update('gm_carritos_winback', ['due_at' => $app->clock()->sql(Schedule::adjust($app, $now)), 'updated_at' => $app->clock()->sql()], ['id' => $id]);
                continue;
            }
            if ($db->run("UPDATE {gm_carritos_winback} SET status = 'sending', updated_at = ? WHERE id = ? AND status = 'pending'", [$app->clock()->sql(), $id]) !== 1) {
                continue;
            }
            try {
                $status = self::deliver($app, $row);
                $out[$status === 'failed' ? 'failed' : ($status === 'skipped' ? 'skipped' : 'sent')]++;
            } catch (\Throwable $e) {
                self::finish($app, $id, 'failed', 'error');
                Activity::error($app, 'winback', $e);
                $out['failed']++;
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $row */
    private static function deliver(App $app, array $row): string
    {
        $id = (int) $row['id'];
        $email = Permissions::email((string) $row['email']);
        $reason = '';
        $last = Clock::parse((string) ($row['last_contact_at'] ?? ''));
        if ($email === '') {
            $reason = 'invalid_email';
        } elseif (Permissions::unsubscribed($app, 'email', $email)) {
            $reason = 'unsubscribed';
        } elseif (!Permissions::newsletter($app, $email)) {
            $reason = 'no_permission';
        } elseif ($last > 0 && $app->clock()->now() - $last < self::RECONTACT) {
            $reason = 'recently_contacted';
        } elseif (Sequence::orderedRecently($app, $email)) {
            $reason = 'ordered_recently';
        } elseif ($app->silenced()) {
            $reason = 'silenced';
        }
        if ($reason !== '') {
            self::finish($app, $id, 'skipped', $reason);

            return 'skipped';
        }
        $mail = Mails::composeWinback($app, $email, (string) $row['lang']);
        $result = Mails::queue($app, Mails::WINBACK, $email, (string) $row['name'], $mail['data'], $mail['lang'], 'gm_carritos:wb' . $id, false);
        if ($result['id'] === 0) {
            self::finish($app, $id, 'skipped', $result['reason']);

            return 'skipped';
        }
        $state = Sequence::mailState($app, $result['id']);
        $app->db()->update('gm_carritos_winback', [
            'status' => $state['status'],
            'reason' => $state['status'] === 'failed' ? 'mail_failed' : '',
            'ai' => $mail['ai'] ? 1 : 0,
            'mail_id' => $result['id'],
            'sent_at' => $state['sent_at'],
            'last_contact_at' => $state['status'] === 'failed' ? ($row['last_contact_at'] ?? null) : $app->clock()->sql(),
            'updated_at' => $app->clock()->sql(),
        ], ['id' => $id]);
        Activity::log($app, 'winback_' . $state['status'], '', $id, $state['status'] === 'failed' ? 'error' : 'info');

        return $state['status'];
    }

    private static function tidy(App $app): void
    {
        $db = $app->db();
        $now = $app->clock()->now();
        $db->run(
            "UPDATE {gm_carritos_winback} SET status = 'expired', reason = 'late', updated_at = ? WHERE status = 'pending' AND due_at < ?",
            [$app->clock()->sql($now), $app->clock()->sql($now - self::LATE)]
        );
        $db->run(
            "UPDATE {gm_carritos_winback} SET status = 'failed', reason = 'interrupted' WHERE status = 'sending' AND updated_at < ?",
            [$app->clock()->sql($now - 3600)]
        );
        $waiting = $db->select("SELECT id, status, mail_id FROM {gm_carritos_winback} WHERE status IN ('held', 'queued') AND mail_id IS NOT NULL ORDER BY id DESC LIMIT 200");
        foreach ($waiting as $row) {
            $state = Sequence::mailState($app, (int) $row['mail_id']);
            if ($state['status'] !== (string) $row['status']) {
                $db->update('gm_carritos_winback', ['status' => $state['status'], 'sent_at' => $state['sent_at'], 'updated_at' => $app->clock()->sql()], ['id' => (int) $row['id']]);
            }
        }
    }

    private static function finish(App $app, int $id, string $status, string $reason): void
    {
        $app->db()->update('gm_carritos_winback', ['status' => $status, 'reason' => substr($reason, 0, 40), 'updated_at' => $app->clock()->sql()], ['id' => $id]);
    }
}
