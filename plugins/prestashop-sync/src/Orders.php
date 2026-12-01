<?php
/**
 * AIFEC — PrestaShop sync: los pedidos pagados aquí se apuntan en la tienda de origen.
 *
 * Es una bandeja de salida: solo entra lo que se paga (o se anula) con la función encendida, nunca se recorre el historial,
 * y lo que no se haya podido entregar en 24 horas deja de intentarse y queda a la vista como caducado.
 *
 * El envío va firmado (HMAC-SHA256 de «momento.cuerpo») y lo recibe el módulo ecom_aifecpedidos de la tienda de origen.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\PrestashopSync;

use Aifec\Http\HttpRequest;
use Aifec\Kernel\App;

final class Orders
{
    public const ENDPOINT = 'https://www.todo-deporte.com/index.php?fc=module&module=ecom_aifecpedidos&controller=receive';

    /** Pasado este tiempo desde el pago o la anulación ya no se intenta más. */
    private const MAX_AGE = 86400;

    private const BATCH = 10;

    public static function task(App $app): ?string
    {
        return (new self())->push($app);
    }

    /**
     * Un pedido acaba de pagarse.
     *
     * @param array<string,mixed> $order
     */
    public function paid(App $app, array $order): void
    {
        if (!(new Source($app))->on('orders') || !empty($order['test']) || (string) ($order['source'] ?? '') === 'import') {
            return;
        }
        $now = $app->clock()->sql();
        $app->db()->insertIgnore('prestashop_sync_orders', [
            'order_id' => (int) $order['id'], 'number' => (string) $order['number'], 'status' => 'pending', 'attempts' => 0,
            'event_at' => $now, 'next_try_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /**
     * Un pedido se anula. Solo importa si ya se envió o pudo llegar a enviarse.
     *
     * @param array<string,mixed> $order
     */
    public function cancelled(App $app, array $order): void
    {
        $row = $app->db()->row('SELECT status, attempts FROM {prestashop_sync_orders} WHERE order_id = ?', [(int) $order['id']]);
        if ($row === null || in_array((string) $row['status'], ['cancelled', 'cancel_pending'], true)) {
            return;
        }
        $now = $app->clock()->sql();
        $arrived = (string) $row['status'] === 'sent' || (int) $row['attempts'] > 0;
        $app->db()->update('prestashop_sync_orders', [
            'status' => $arrived ? 'cancel_pending' : 'cancelled', 'attempts' => 0, 'error' => null,
            'event_at' => $now, 'next_try_at' => $now, 'updated_at' => $now,
        ], ['order_id' => (int) $order['id']]);
    }

    public function push(App $app, bool $force = false): string
    {
        $note = Lock::run($app, 'orders', function () use ($app, $force): string {
            return $this->deliver($app, $force);
        });

        return $note === null ? 'Another pass is still running' : $note;
    }

    private function deliver(App $app, bool $force): string
    {
        $source = new Source($app);
        if (!$force && !$source->on('orders')) {
            return 'Order registration is off';
        }
        $key = (string) $app->secret('prestashop_sync.order_key');
        if (strlen($key) < 32) {
            return 'The order key is not set up';
        }
        $now = $app->clock()->sql();
        $old = gmdate('Y-m-d H:i:s', $app->clock()->now() - self::MAX_AGE);
        $stale = $app->db()->run(
            "UPDATE {prestashop_sync_orders} SET status = 'stale', updated_at = ? WHERE status IN ('pending', 'cancel_pending') AND event_at < ?",
            [$now, $old]
        );
        if ($stale > 0) {
            $app->log()->warning('prestashop_sync: ' . $stale . ' orders could not be registered in the source shop within 24 hours');
        }
        $rows = $app->db()->select(
            "SELECT order_id, number, status, attempts FROM {prestashop_sync_orders} WHERE status IN ('pending', 'cancel_pending') AND next_try_at <= ?"
            . ' ORDER BY event_at, order_id LIMIT ' . self::BATCH,
            [$now]
        );
        $sent = 0;
        $errors = 0;
        foreach ($rows as $row) {
            $this->one($app, $source, $key, $row) ? ++$sent : ++$errors;
        }

        return sprintf('%d orders registered, %d errors, %d expired', $sent, $errors, $stale);
    }

    /**
     * @param array<string,mixed> $row
     */
    private function one(App $app, Source $source, string $key, array $row): bool
    {
        $id = (int) $row['order_id'];
        $status = (string) $row['status'];
        $attempts = (int) $row['attempts'] + 1;
        $cancel = $status === 'cancel_pending';
        // El intento se apunta antes de enviar: si se anula mientras tanto, se sabe que pudo llegar.
        $app->db()->update('prestashop_sync_orders', ['attempts' => $attempts, 'updated_at' => $app->clock()->sql()], ['order_id' => $id]);
        try {
            if ($cancel) {
                $payload = ['action' => 'cancel', 'number' => (string) $row['number']];
            } else {
                $order = $app->service('orders')->find($id);
                if ($order === null) {
                    throw new \RuntimeException('The order no longer exists');
                }
                $payload = $this->payload($app, $source, $order);
            }
            $answer = $this->send($app, $source, $key, $payload);
        } catch (\Throwable $e) {
            $wait = min(3600, 60 * (2 ** min(6, $attempts - 1)));
            $app->db()->update('prestashop_sync_orders', [
                'error' => mb_substr($e->getMessage(), 0, 191, 'UTF-8'),
                'next_try_at' => gmdate('Y-m-d H:i:s', $app->clock()->now() + $wait), 'updated_at' => $app->clock()->sql(),
            ], ['order_id' => $id]);

            return false;
        }
        $now = $app->clock()->sql();
        if (!$cancel) {
            $app->db()->update('prestashop_sync_orders', [
                'ps_order_id' => (int) ($answer['ps_order_id'] ?? 0), 'ps_reference' => mb_substr((string) ($answer['ps_reference'] ?? ''), 0, 40, 'UTF-8'),
                'sent_at' => $now,
            ], ['order_id' => $id]);
        }
        // Solo si nadie lo cambió mientras viajaba (una anulación a mitad sigue pendiente).
        $app->db()->run(
            'UPDATE {prestashop_sync_orders} SET status = ?, error = NULL, updated_at = ? WHERE order_id = ? AND status = ?',
            [$cancel ? 'cancelled' : 'sent', $now, $id, $status]
        );

        return true;
    }

    /**
     * @param array<string,mixed> $payload
     *
     * @return array<string,mixed>
     */
    private function send(App $app, Source $source, string $key, array $payload): array
    {
        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $time = (string) $app->clock()->now();
        $response = $app->http()->send(new HttpRequest('POST', $source->setting('order_url', self::ENDPOINT) ?: self::ENDPOINT, [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-Aifec-Timestamp' => $time,
            'X-Aifec-Signature' => hash_hmac('sha256', $time . '.' . $body, $key),
        ], $body, 20.0));
        $json = $response->json();
        $ok = is_array($json) && ($json['ok'] ?? false) === true;
        if (!$response->ok() || !$ok || ($payload['action'] === 'create' && (int) ($json['ps_order_id'] ?? 0) <= 0)) {
            $reason = is_array($json) && is_string($json['error'] ?? null) ? ': ' . $json['error'] : '';
            throw new \RuntimeException('The source shop answered ' . $response->status . $reason);
        }

        return $json;
    }

    /**
     * Lo que la tienda de origen necesita para apuntar el pedido. Los importes van en céntimos.
     *
     * @param array<string,mixed> $order
     *
     * @return array<string,mixed>
     */
    private function payload(App $app, Source $source, array $order): array
    {
        $products = array_flip($source->mapped('products'));
        $variants = array_flip($source->mapped('variants'));
        $lines = [];
        foreach ($order['items'] as $item) {
            $lines[] = [
                'kind' => (string) $item['kind'],
                'ps_product' => (int) ($products[(int) $item['product_id']] ?? 0),
                'ps_attribute' => (int) ($variants[(int) $item['variant_id']] ?? 0),
                'name' => (string) $item['name'],
                'variant' => (string) ($item['variant_label'] ?? ''),
                'sku' => (string) ($item['sku'] ?? ''),
                'qty' => (int) $item['qty'],
                'net' => (int) $item['line_net'],
                'tax' => (int) $item['line_tax'],
                'tax_rate' => (int) $item['tax_rate'],
            ];
        }
        $shipping = $this->address($order['shipping'] ?: $order['billing']);
        $billing = $this->address($order['billing'] ?: $order['shipping']);

        return [
            'action' => 'create',
            'number' => (string) $order['number'],
            'shop_url' => $app->url()->origin(),
            'placed_at' => (string) $order['placed_at'],
            'paid_at' => (string) ($order['paid_at'] ?? ''),
            'currency' => (string) $order['currency'],
            'payment_method' => (string) $order['payment_method'],
            'payment_title' => (string) $order['payment_title'],
            'carrier_title' => (string) ($order['carrier_title'] ?? ''),
            'customer' => [
                'email' => (string) $order['email'],
                'first_name' => $billing['first_name'] !== '' ? $billing['first_name'] : $shipping['first_name'],
                'last_name' => $billing['last_name'] !== '' ? $billing['last_name'] : $shipping['last_name'],
                'phone' => $shipping['phone'] !== '' ? $shipping['phone'] : $billing['phone'],
            ],
            'shipping' => $shipping,
            'billing' => $billing,
            'lines' => $lines,
            'totals' => [
                'items' => (int) $order['items_total'],
                'discount' => (int) $order['discount_total'],
                'shipping' => (int) $order['shipping_total'],
                'fee' => (int) $order['fee_total'],
                'net' => (int) $order['total_net'],
                'tax' => (int) $order['total_tax'],
                'total' => (int) $order['total'],
                'prices_include_tax' => (bool) $order['prices_include_tax'],
            ],
            'customer_note' => (string) ($order['customer_note'] ?? ''),
        ];
    }

    /**
     * @param mixed $address
     *
     * @return array<string,string>
     */
    private function address($address): array
    {
        $out = [];
        foreach (['first_name', 'last_name', 'company', 'vat_id', 'phone', 'line1', 'line2', 'postcode', 'city', 'region', 'country'] as $key) {
            $out[$key] = is_array($address) && is_scalar($address[$key] ?? null) ? trim((string) $address[$key]) : '';
        }

        return $out;
    }
}
