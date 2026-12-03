<?php
/**
 * AIFEC — GM abandoned carts: cuándo se programa cada recordatorio, cuándo sale y qué pasa cuando llega el pedido.
 *
 * Reglas que no se saltan: con el plugin apagado no sale nada; un aviso que se ha pasado más de 12 horas ya no se manda;
 * cada envío se reclama antes de mandarlo (dos pasadas a la vez no lo repiten) y lo que se quedó a medias no se reintenta.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;
use Aifec\Kernel\Clock;

final class Sequence
{
    /** Horas sin moverse a partir de las cuales un carrito cuenta como abandonado. */
    private const IDLE = 28800;
    /** Pasado este tiempo desde la última actividad ya no queda nada que programar. */
    private const HORIZON = 345600;
    /** Si el comprador está tocando el carrito ahora mismo, se espera. */
    private const BUSY = 1800;
    private const ORDER_MEMORY = 2592000;
    private const BATCH = 500;

    // ------------------------------------------------------------------ programar

    public static function scheduleAll(App $app): int
    {
        if (!Config::gate($app)) {
            return 0;
        }
        $steps = Config::steps($app);
        if ($steps === []) {
            return 0;
        }
        $now = $app->clock()->now();
        $params = [$app->clock()->sql($now - self::IDLE), $app->clock()->sql($now - self::HORIZON)];
        $in = $app->db()->in($steps, $params);
        $params[] = count($steps);
        $rows = $app->db()->select(
            "SELECT c.* FROM {gm_carritos_cart} c
             WHERE c.status = 'active' AND c.updated_at <= ? AND c.updated_at >= ?
               AND (SELECT COUNT(*) FROM {gm_carritos_sends} s WHERE s.ref_id = c.id AND s.channel = 'email' AND s.step IN ($in)) < ?
             ORDER BY c.updated_at LIMIT " . self::BATCH,
            $params
        );
        $count = 0;
        foreach ($rows as $row) {
            try {
                $count += self::schedule($app, $row);
            } catch (\Throwable $e) {
                Activity::error($app, 'schedule', $e, (int) $row['id']);
            }
        }

        return $count;
    }

    /**
     * Deja apuntadas las etapas que le falten a un carrito. Con $strict (importación a mano) lo que ya hubiera vencido
     * nace caducado; sin él se admite un retraso de hasta 12 horas.
     *
     * @param array<string,mixed> $row
     *
     * @return int cuántos envíos quedan por salir
     */
    public static function schedule(App $app, array $row, bool $strict = false): int
    {
        $id = (int) $row['id'];
        $current = Carts::find($app, $id);
        if ($current === null || (string) $current['status'] !== 'active') {
            return 0;
        }
        $row = $current;
        if ((int) $row['total'] <= 0) {
            Carts::close($app, $id, 'empty');

            return 0;
        }
        $email = (string) $row['email'];
        if (self::orderedRecently($app, $email)) {
            Carts::close($app, $id, 'ordered_recently');

            return 0;
        }
        $db = $app->db();
        // Solo se persigue el carrito más reciente de cada dirección.
        $newer = $db->value("SELECT id FROM {gm_carritos_cart} WHERE email = ? AND id <> ? AND status = 'active' AND updated_at > ? LIMIT 1", [$email, $id, (string) $row['updated_at']]);
        if ($newer !== null) {
            Carts::close($app, $id, 'superseded');

            return 0;
        }
        foreach ($db->select("SELECT id FROM {gm_carritos_cart} WHERE email = ? AND id <> ? AND status = 'active' AND updated_at <= ? LIMIT 50", [$email, $id, (string) $row['updated_at']]) as $old) {
            Carts::close($app, (int) $old['id'], 'superseded');
        }
        $done = [];
        foreach ($db->select("SELECT step FROM {gm_carritos_sends} WHERE ref_id = ? AND channel = 'email'", [$id]) as $send) {
            $done[(int) $send['step']] = true;
        }
        $reference = Clock::parse((string) $row['updated_at']);
        $now = $app->clock()->now();
        [, $end] = Config::window($app);
        $late = $strict ? 0 : Config::LATE_HOURS * 3600;
        $count = 0;
        foreach (Config::steps($app) as $step) {
            if (isset($done[$step])) {
                continue;
            }
            $hours = $step;
            if ($step === 8 && (int) Schedule::local($app, $reference)->format('G') >= $end) {
                $hours = 16;
            }
            $at = Schedule::adjust($app, $reference + $hours * 3600);
            $expired = $at < $now - $late;
            try {
                $db->insert('gm_carritos_sends', [
                    'ref_id' => $id,
                    'step' => $step,
                    'channel' => 'email',
                    'status' => $expired ? 'expired' : 'pending',
                    'reason' => $expired ? 'seed_expired' : '',
                    'scheduled_at' => $app->clock()->sql($at),
                    'created_at' => $app->clock()->sql(),
                ]);
            } catch (\Throwable $e) {
                Activity::error($app, 'schedule', $e, $id);
                continue;
            }
            if (!$expired) {
                $count++;
            }
        }

        return $count;
    }

    /** «Importar carritos -24h»: clientes registrados sin pedido de las últimas 24 horas. Solo se programan etapas futuras. */
    public static function import(App $app): int
    {
        if (!Config::gate($app)) {
            return 0;
        }
        $cores = $app->db()->select(
            'SELECT * FROM {carts} WHERE order_id IS NULL AND customer_id IS NOT NULL AND updated_at >= ? ORDER BY updated_at LIMIT ' . self::BATCH,
            [$app->clock()->sql($app->clock()->now() - Carts::SCAN_WINDOW)]
        );
        $count = 0;
        foreach ($cores as $core) {
            try {
                $row = Carts::capture($app, $core, 'import');
                if ($row === null || (string) $row['status'] !== 'active') {
                    continue;
                }
                $count++;
                self::schedule($app, $row, true);
            } catch (\Throwable $e) {
                Activity::error($app, 'import', $e, (int) $core['id']);
            }
        }
        Activity::log($app, 'import', 'Carts imported: ' . $count);

        return $count;
    }

    // ------------------------------------------------------------------ enviar

    /** @return array{sent:int,skipped:int,failed:int} */
    public static function dispatch(App $app): array
    {
        $out = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        if (!Config::gate($app)) {
            return $out;
        }
        self::tidy($app);
        $db = $app->db();
        $now = $app->clock()->now();
        $due = $db->select(
            "SELECT * FROM {gm_carritos_sends} WHERE channel = 'email' AND status = 'pending' AND scheduled_at <= ?
             ORDER BY scheduled_at, id LIMIT " . Config::int($app, 'throttle', 1, 500),
            [$app->clock()->sql($now)]
        );
        foreach ($due as $send) {
            $id = (int) $send['id'];
            if ($db->run("UPDATE {gm_carritos_sends} SET status = 'sending', claimed_at = ? WHERE id = ? AND status = 'pending'", [$app->clock()->sql(), $id]) !== 1) {
                continue;
            }
            try {
                $row = Carts::find($app, (int) $send['ref_id']);
                if ($row === null || (string) $row['status'] !== 'active') {
                    self::finish($app, $id, 'skipped', 'closed');
                    $out['skipped']++;
                    continue;
                }
                if (!Schedule::allowed($app, $now)) {
                    self::postpone($app, $id, Schedule::adjust($app, $now));
                    continue;
                }
                $core = Carts::coreCart($app, $row);
                if ($core !== null && $core['order_id'] === null && Clock::parse((string) $core['updated_at']) > $now - self::BUSY) {
                    self::postpone($app, $id, Schedule::adjust($app, $now + 3600));
                    continue;
                }
                $status = self::deliver($app, $send, Carts::refresh($app, $row), false);
                $out[$status === 'failed' ? 'failed' : ($status === 'skipped' ? 'skipped' : 'sent')]++;
            } catch (\Throwable $e) {
                self::finish($app, $id, 'failed', 'error');
                Activity::error($app, 'send', $e, (int) $send['ref_id']);
                $out['failed']++;
            }
        }

        return $out;
    }

    /**
     * El envío a mano desde el panel. Se salta el permiso (lo decide la persona que lo pulsa), pero no las bajas, ni los
     * carritos vacíos o ya comprados.
     *
     * @return array{ok:bool,status:string,reason:string,whatsapp:string}
     */
    public static function manual(App $app, int $rowId, int $step): array
    {
        $no = ['ok' => false, 'status' => 'skipped', 'reason' => 'not_found', 'whatsapp' => ''];
        $row = Carts::find($app, $rowId);
        if ($row === null || !in_array($step, Config::STEPS, true)) {
            return $no;
        }
        $row = Carts::refresh($app, $row);
        $db = $app->db();
        $now = $app->clock()->sql();
        $reset = [
            'status' => 'sending', 'reason' => '', 'scheduled_at' => $now, 'claimed_at' => $now, 'sent_at' => null,
            'opened_at' => null, 'clicked_at' => null, 'mail_id' => null,
        ];
        $send = $db->row("SELECT * FROM {gm_carritos_sends} WHERE ref_id = ? AND step = ? AND channel = 'email'", [$rowId, $step]);
        if ($send === null) {
            $db->insert('gm_carritos_sends', $reset + ['ref_id' => $rowId, 'step' => $step, 'channel' => 'email', 'created_at' => $now]);
        } else {
            $db->update('gm_carritos_sends', $reset, ['id' => (int) $send['id']]);
        }
        $send = $db->row("SELECT * FROM {gm_carritos_sends} WHERE ref_id = ? AND step = ? AND channel = 'email'", [$rowId, $step]);
        $whatsapp = '';
        try {
            $status = self::deliver($app, $send, $row, true, $whatsapp);
        } catch (\Throwable $e) {
            self::finish($app, (int) $send['id'], 'failed', 'error');
            Activity::error($app, 'send', $e, $rowId);
            $status = 'failed';
        }
        $reason = (string) $db->value('SELECT reason FROM {gm_carritos_sends} WHERE id = ?', [(int) $send['id']]);

        return ['ok' => in_array($status, ['sent', 'queued', 'held'], true), 'status' => $status, 'reason' => $reason, 'whatsapp' => $whatsapp];
    }

    /**
     * @param array<string,mixed> $send envío ya reclamado
     * @param array<string,mixed> $row
     *
     * @return string sent|queued|held|skipped|failed
     */
    private static function deliver(App $app, array $send, array $row, bool $manual, string &$whatsapp = ''): string
    {
        $id = (int) $send['id'];
        $email = Permissions::email((string) $row['email']);
        $reason = '';
        if ($email === '') {
            $reason = 'invalid_email';
        } elseif (Permissions::unsubscribed($app, 'email', $email)) {
            $reason = 'unsubscribed';
        } elseif (!$manual && !Permissions::allowed($app, $row)) {
            $reason = 'no_permission';
        } else {
            $core = Carts::coreCart($app, $row);
            if ($core !== null && $core['order_id'] !== null) {
                self::resolve($app, $row, (int) $core['order_id']);
                $reason = 'ordered';
            } elseif ((int) $row['total'] <= 0) {
                $reason = 'empty';
            } elseif (self::orderedRecently($app, $email)) {
                Carts::close($app, (int) $row['id'], 'ordered_recently');
                $reason = 'ordered_recently';
            } elseif ($app->silenced()) {
                $reason = 'silenced';
            }
        }
        if ($reason !== '') {
            self::finish($app, $id, 'skipped', $reason);

            return 'skipped';
        }
        $mail = Mails::compose($app, $row, (int) $send['step'], $id);
        $result = Mails::queue($app, Mails::TEMPLATE, $email, (string) $row['name'], $mail['data'], $mail['lang'], 'gm_carritos:' . (int) $row['id'], $manual);
        if ($result['id'] === 0) {
            self::finish($app, $id, 'skipped', $result['reason']);

            return 'skipped';
        }
        $state = self::mailState($app, $result['id']);
        $app->db()->update('gm_carritos_sends', [
            'status' => $state['status'],
            'reason' => $state['status'] === 'failed' ? 'mail_failed' : '',
            'design' => $mail['design'],
            'subject' => Content::cut($result['subject'], 255),
            'ai' => $mail['ai'] ? 1 : 0,
            'mail_id' => $result['id'],
            'sent_at' => $state['sent_at'],
        ], ['id' => $id]);
        Activity::log($app, 'email_' . $state['status'], 'Stage ' . (int) $send['step'] . 'h', (int) $row['id'], $state['status'] === 'failed' ? 'error' : 'info');
        if ($state['status'] === 'sent') {
            $whatsapp = Whatsapp::afterEmail($app, $send, $row, $manual);
        }

        return $state['status'];
    }

    /** @return array{status:string,sent_at:string|null} en qué está un correo de la cola, con los nombres de este plugin */
    public static function mailState(App $app, int $mailId): array
    {
        $mail = $app->db()->row('SELECT status, sent_at FROM {mail_messages} WHERE id = ?', [$mailId]);
        $status = (string) ($mail['status'] ?? '');
        if ($status === 'sent') {
            return ['status' => 'sent', 'sent_at' => (string) ($mail['sent_at'] ?? $app->clock()->sql())];
        }
        if ($status === 'failed' || $status === 'held') {
            return ['status' => $status, 'sent_at' => null];
        }

        return ['status' => 'queued', 'sent_at' => null];
    }

    /** Caduca lo atrasado, da por fallido lo que se quedó a medias y recoge el resultado de lo que estaba en la cola. */
    public static function tidy(App $app): void
    {
        $db = $app->db();
        $now = $app->clock()->now();
        $db->run(
            "UPDATE {gm_carritos_sends} SET status = 'expired', reason = 'late' WHERE channel = 'email' AND status = 'pending' AND scheduled_at < ?",
            [$app->clock()->sql($now - Config::LATE_HOURS * 3600)]
        );
        $db->run("UPDATE {gm_carritos_sends} SET status = 'failed', reason = 'interrupted' WHERE status = 'sending' AND claimed_at < ?", [$app->clock()->sql($now - 3600)]);
        $waiting = $db->select("SELECT * FROM {gm_carritos_sends} WHERE channel = 'email' AND status IN ('held', 'queued') AND mail_id IS NOT NULL ORDER BY id DESC LIMIT 200");
        foreach ($waiting as $send) {
            $state = self::mailState($app, (int) $send['mail_id']);
            if ($state['status'] === (string) $send['status']) {
                continue;
            }
            $db->update('gm_carritos_sends', ['status' => $state['status'], 'sent_at' => $state['sent_at']], ['id' => (int) $send['id']]);
            $row = $state['status'] === 'sent' ? Carts::find($app, (int) $send['ref_id']) : null;
            if ($row !== null && (string) $row['status'] === 'active') {
                // El WhatsApp acompaña al correo cuando de verdad ha salido (y solo si aún está a tiempo).
                Whatsapp::afterEmail($app, $send, $row);
            }
        }
    }

    public static function orderedRecently(App $app, string $email): bool
    {
        if ($email === '') {
            return false;
        }

        return $app->db()->value(
            "SELECT id FROM {orders} WHERE email = ? AND test = 0 AND status NOT IN ('cancelled', 'failed') AND placed_at >= ? LIMIT 1",
            [$email, $app->clock()->sql($app->clock()->now() - self::ORDER_MEMORY)]
        ) !== null;
    }

    // ------------------------------------------------------------------ el pedido

    /**
     * Un pedido nuevo: se anula lo programado y, si el comprador había pulsado o abierto un recordatorio, ese carrito
     * (y solo uno) se cuenta como recuperado.
     *
     * @param array<string,mixed> $order
     */
    public static function markOrdered(App $app, array $order): void
    {
        $orderId = (int) ($order['id'] ?? 0);
        if ($orderId <= 0) {
            return;
        }
        $db = $app->db();
        if ($db->value('SELECT id FROM {gm_carritos_cart} WHERE order_id = ? LIMIT 1', [$orderId]) !== null) {
            return;
        }
        $total = !empty($order['test']) ? 0 : (int) ($order['total'] ?? 0);
        $main = Carts::byCart($app, (int) ($order['cart_id'] ?? 0));
        $counted = false;
        if ($main !== null) {
            $counted = self::touched($app, (int) $main['id']);
            self::settle($app, (int) $main['id'], $orderId, $counted, $total);
        }
        $email = Permissions::email((string) ($order['email'] ?? ''));
        if ($email === '') {
            return;
        }
        $others = $db->select(
            "SELECT id, status FROM {gm_carritos_cart} WHERE email = ? AND id <> ? AND status IN ('active', 'closed') AND order_id IS NULL AND updated_at >= ? ORDER BY updated_at DESC LIMIT 50",
            [$email, $main === null ? 0 : (int) $main['id'], $app->clock()->sql($app->clock()->now() - self::ORDER_MEMORY)]
        );
        foreach ($others as $other) {
            $recovered = !$counted && self::touched($app, (int) $other['id']);
            if (!$recovered && (string) $other['status'] === 'closed') {
                continue;
            }
            self::settle($app, (int) $other['id'], $orderId, $recovered, $total);
            $counted = $counted || $recovered;
        }
    }

    /** @param array<string,mixed> $order */
    public static function cancelled(App $app, array $order): void
    {
        $orderId = (int) ($order['id'] ?? 0);
        if ($orderId > 0) {
            $app->db()->run("UPDATE {gm_carritos_cart} SET status = 'closed', order_total = 0 WHERE order_id = ?", [$orderId]);
        }
    }

    /** @param array<string,mixed> $row */
    private static function resolve(App $app, array $row, int $orderId): void
    {
        $order = $app->db()->find('orders', ['id' => $orderId]);
        if ($order !== null) {
            self::markOrdered($app, $order);
        }
        // Si el pedido no se encuentra (o ya estaba anotado en otra fila), este carrito se cierra igual.
        Carts::close($app, (int) $row['id'], 'ordered');
    }

    private static function touched(App $app, int $rowId): bool
    {
        return $app->db()->value('SELECT id FROM {gm_carritos_sends} WHERE ref_id = ? AND (clicked_at IS NOT NULL OR opened_at IS NOT NULL) LIMIT 1', [$rowId]) !== null;
    }

    private static function settle(App $app, int $rowId, int $orderId, bool $recovered, int $total): void
    {
        $app->db()->update('gm_carritos_cart', [
            'status' => $recovered ? 'recovered' : 'closed',
            'order_id' => $orderId,
            'order_total' => $recovered ? $total : 0,
            'recovered_at' => $recovered ? $app->clock()->sql() : null,
        ], ['id' => $rowId]);
        Carts::skipPending($app, $rowId, 'ordered');
        if ($recovered) {
            Activity::log($app, 'recovered', 'Order ' . $orderId, $rowId);
        }
    }

    // ------------------------------------------------------------------ limpieza

    /**
     * La pasada diaria (o el botón del panel). Nunca se llama al pintar una pantalla.
     *
     * @return array{recovered:int,closed:int,empty:int,old:int}
     */
    public static function cleanup(App $app): array
    {
        $db = $app->db();
        $now = $app->clock()->now();
        $out = ['recovered' => 0, 'closed' => 0, 'empty' => 0, 'old' => 0];
        $bought = $db->select(
            "SELECT r.id, c.order_id FROM {gm_carritos_cart} r JOIN {carts} c ON (c.id = r.cart_id OR c.id = r.restored_cart_id)
             WHERE r.status = 'active' AND c.order_id IS NOT NULL ORDER BY r.id LIMIT " . self::BATCH
        );
        foreach ($bought as $found) {
            $row = Carts::find($app, (int) $found['id']);
            if ($row === null || (string) $row['status'] !== 'active') {
                continue;
            }
            self::resolve($app, $row, (int) $found['order_id']);
            $after = Carts::find($app, (int) $found['id']);
            $out[$after !== null && (string) $after['status'] === 'recovered' ? 'recovered' : 'closed']++;
        }
        $stale = $db->select(
            "SELECT r.id FROM {gm_carritos_cart} r
             WHERE r.status = 'active' AND (r.total <= 0 OR (r.updated_at < ?
               AND NOT EXISTS (SELECT 1 FROM {gm_carritos_sends} s WHERE s.ref_id = r.id AND s.status IN ('pending', 'sending'))))
             ORDER BY r.id LIMIT " . self::BATCH,
            [$app->clock()->sql($now - self::HORIZON)]
        );
        foreach ($stale as $found) {
            Carts::close($app, (int) $found['id'], 'idle');
            $out['closed']++;
        }
        $out['empty'] = self::deleteEmpty($app);

        $keep = $app->clock()->sql($now - Config::int($app, 'retention_days', 7, 730) * 86400);
        $old = $db->select("SELECT id FROM {gm_carritos_cart} WHERE status <> 'active' AND updated_at < ? ORDER BY id LIMIT " . self::BATCH, [$keep]);
        foreach ($old as $found) {
            self::delete($app, (int) $found['id']);
            $out['old']++;
        }
        $db->run('DELETE FROM {gm_carritos_events} WHERE created_at < ?', [$keep]);
        $db->run("DELETE FROM {gm_carritos_consents} WHERE email = '' AND created_at < ?", [$keep]);
        $db->run(
            "DELETE FROM {gm_carritos_winback} WHERE status <> 'pending' AND updated_at < ?",
            [$app->clock()->sql($now - max(90, Config::int($app, 'retention_days', 7, 730)) * 86400)]
        );

        return $out;
    }

    /** Borra los carritos sin importe (menos los que ya contaron como recuperados). */
    public static function deleteEmpty(App $app): int
    {
        $rows = $app->db()->select("SELECT id FROM {gm_carritos_cart} WHERE total <= 0 AND status <> 'recovered' ORDER BY id LIMIT " . self::BATCH);
        foreach ($rows as $row) {
            self::delete($app, (int) $row['id']);
        }

        return count($rows);
    }

    private static function delete(App $app, int $rowId): void
    {
        $app->db()->delete('gm_carritos_sends', ['ref_id' => $rowId]);
        $app->db()->delete('gm_carritos_cart', ['id' => $rowId]);
    }

    private static function finish(App $app, int $sendId, string $status, string $reason): void
    {
        $app->db()->update('gm_carritos_sends', ['status' => $status, 'reason' => substr($reason, 0, 40)], ['id' => $sendId]);
    }

    private static function postpone(App $app, int $sendId, int $at): void
    {
        $app->db()->update('gm_carritos_sends', ['status' => 'pending', 'claimed_at' => null, 'scheduled_at' => $app->clock()->sql($at)], ['id' => $sendId]);
    }
}
