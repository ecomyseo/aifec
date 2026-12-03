<?php
/**
 * AIFEC — GM abandoned carts: la foto de cada carrito con correo. Se saca de los carritos del núcleo, que aquí solo se
 * leen, y es lo que luego se programa y se pinta en el recordatorio.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;
use Aifec\Kernel\Clock;
use Aifec\Modules\Orders\OrderLog;

final class Carts
{
    /** Nunca se mira un carrito que lleve más de un día sin moverse. */
    public const SCAN_WINDOW = 86400;

    private const BATCH = 500;

    /** Apunta los carritos que se han movido desde la última pasada. Devuelve cuántos quedan anotados. */
    public static function scan(App $app): int
    {
        $since = Config::since($app);
        if ($since === 0) {
            return 0;
        }
        $from = max($since, $app->clock()->now() - self::SCAN_WINDOW);
        $found = $app->db()->select(
            "SELECT c.* FROM {carts} c
             LEFT JOIN {gm_carritos_cart} r ON (r.cart_id = c.id OR r.restored_cart_id = c.id)
             WHERE c.order_id IS NULL AND c.updated_at >= ? AND (r.id IS NULL OR r.updated_at < c.updated_at)
               AND (c.email <> '' OR c.customer_id IS NOT NULL OR c.checkout LIKE '%@%')
             ORDER BY c.updated_at LIMIT " . self::BATCH,
            [$app->clock()->sql($from)]
        );
        $count = 0;
        foreach ($found as $core) {
            try {
                if (self::capture($app, $core) !== null) {
                    $count++;
                }
            } catch (\Throwable $e) {
                Activity::error($app, 'capture', $e, (int) $core['id']);
            }
        }

        return $count;
    }

    /**
     * Anota (o pone al día) un carrito del núcleo. Sin correo no se guarda nada, y un dato que ya constaba no se pisa
     * con uno vacío.
     *
     * @param array<string,mixed> $core fila de {carts}
     *
     * @return array<string,mixed>|null la fila del plugin
     */
    public static function capture(App $app, array $core, string $source = 'cart'): ?array
    {
        $existing = self::byCart($app, (int) $core['id']);
        $contact = self::contact($app, $core);
        $email = $contact['email'] !== '' ? $contact['email'] : (string) ($existing['email'] ?? '');
        if ($email === '') {
            return null;
        }
        $snapshot = self::snapshot($app, $core);
        $now = $app->clock()->sql();
        $changed = (string) ($core['updated_at'] ?? $now);
        if ($snapshot['items'] === 0) {
            if ($existing === null) {
                return null;
            }
            $app->db()->update('gm_carritos_cart', ['total' => 0, 'items' => 0, 'snapshot' => null, 'updated_at' => $changed], ['id' => (int) $existing['id']]);
            self::close($app, (int) $existing['id'], 'empty');

            return self::find($app, (int) $existing['id']);
        }
        $data = [
            'lang' => (string) ($core['lang'] ?? '') !== '' ? (string) $core['lang'] : $app->defaultLang(),
            'email' => $email,
            'total' => $snapshot['total'],
            'currency' => $snapshot['currency'],
            'items' => $snapshot['items'],
            'snapshot' => (string) json_encode($snapshot['lines'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'category' => $snapshot['category'],
            'updated_at' => $changed,
        ];
        if ($contact['customer_id'] !== null) {
            $data['customer_id'] = $contact['customer_id'];
        }
        if ($contact['phone'] !== '') {
            $data['phone'] = $contact['phone'];
        }
        if ($contact['name'] !== '') {
            $data['name'] = $contact['name'];
        }
        if ($existing === null) {
            $data += ['cart_id' => (int) $core['id'], 'status' => 'active', 'source' => $source, 'created_at' => $now];
            try {
                $id = $app->db()->insert('gm_carritos_cart', $data);
            } catch (\Throwable $e) {
                // Otra pasada lo ha anotado a la vez.
                $other = self::byCart($app, (int) $core['id']);
                if ($other === null) {
                    throw $e;
                }

                return $other;
            }

            return self::find($app, $id);
        }
        if ((string) $existing['status'] === 'closed' && Clock::parse($changed) > Clock::parse((string) $existing['updated_at'])) {
            $data['status'] = 'active';
        }
        $app->db()->update('gm_carritos_cart', $data, ['id' => (int) $existing['id']]);

        return self::find($app, (int) $existing['id']);
    }

    /** @return array<string,mixed>|null */
    public static function find(App $app, int $id): ?array
    {
        return $id > 0 ? $app->db()->find('gm_carritos_cart', ['id' => $id]) : null;
    }

    /** @return array<string,mixed>|null la fila de ese carrito del núcleo, sea el original o el rehecho desde un enlace */
    public static function byCart(App $app, int $cartId): ?array
    {
        if ($cartId <= 0) {
            return null;
        }

        return $app->db()->find('gm_carritos_cart', ['cart_id' => $cartId])
            ?? $app->db()->row('SELECT * FROM {gm_carritos_cart} WHERE restored_cart_id = ? ORDER BY id DESC LIMIT 1', [$cartId]);
    }

    /**
     * El carrito del núcleo que manda ahora: el que ya tenga pedido y, si ninguno lo tiene, el movido más tarde.
     *
     * @param array<string,mixed> $row
     *
     * @return array<string,mixed>|null
     */
    public static function coreCart(App $app, array $row): ?array
    {
        $found = null;
        foreach ([(int) $row['cart_id'], (int) ($row['restored_cart_id'] ?? 0)] as $id) {
            $core = $id > 0 ? $app->db()->find('carts', ['id' => $id]) : null;
            if ($core === null) {
                continue;
            }
            if ($core['order_id'] !== null) {
                return $core;
            }
            if ($found === null || (string) $core['updated_at'] > (string) $found['updated_at']) {
                $found = $core;
            }
        }

        return $found;
    }

    /**
     * Rehace la foto con los precios y las existencias de ahora. No toca la fecha de la última actividad.
     *
     * @param array<string,mixed> $row
     *
     * @return array<string,mixed>
     */
    public static function refresh(App $app, array $row): array
    {
        $core = self::coreCart($app, $row);
        if ($core !== null && $core['order_id'] !== null) {
            return $row;
        }
        $snapshot = $core === null ? null : self::snapshot($app, $core);
        $data = [
            'total' => $snapshot === null ? 0 : $snapshot['total'],
            'items' => $snapshot === null ? 0 : $snapshot['items'],
            'snapshot' => $snapshot === null ? null : (string) json_encode($snapshot['lines'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'category' => $snapshot === null ? '' : $snapshot['category'],
        ];
        if ($snapshot !== null) {
            $data['currency'] = $snapshot['currency'];
        }
        $app->db()->update('gm_carritos_cart', $data, ['id' => (int) $row['id']]);

        return array_merge($row, $data);
    }

    /**
     * @param array<string,mixed> $row
     *
     * @return array<int,array<string,mixed>> las líneas guardadas en la foto
     */
    public static function lines(array $row): array
    {
        $lines = json_decode((string) ($row['snapshot'] ?? ''), true);

        return is_array($lines) ? array_values(array_filter($lines, 'is_array')) : [];
    }

    /** Cierra un carrito en marcha y anula lo que le quedara por enviar. */
    public static function close(App $app, int $id, string $reason): void
    {
        $app->db()->run("UPDATE {gm_carritos_cart} SET status = 'closed' WHERE id = ? AND status = 'active'", [$id]);
        self::skipPending($app, $id, $reason);
    }

    public static function skipPending(App $app, int $id, string $reason): void
    {
        $app->db()->run("UPDATE {gm_carritos_sends} SET status = 'skipped', reason = ? WHERE ref_id = ? AND status = 'pending'", [substr($reason, 0, 40), $id]);
    }

    /**
     * Quién es: el correo del carrito, el que se escribió en la caja o el de la cuenta. Igual con teléfono y nombre.
     *
     * @param array<string,mixed> $core
     *
     * @return array{email:string,phone:string,name:string,customer_id:int|null}
     */
    public static function contact(App $app, array $core): array
    {
        $checkout = OrderLog::decode($core['checkout'] ?? null);
        $customerId = isset($core['customer_id']) && (int) $core['customer_id'] > 0 ? (int) $core['customer_id'] : null;
        $customer = self::customer($app, $customerId);
        $email = '';
        foreach ([$core['email'] ?? '', $checkout['email'] ?? '', $customer['email'] ?? ''] as $candidate) {
            $email = is_string($candidate) ? Permissions::email($candidate) : '';
            if ($email !== '') {
                break;
            }
        }
        $people = [];
        foreach (['shipping', 'billing'] as $part) {
            if (isset($checkout[$part]) && is_array($checkout[$part])) {
                $people[] = $checkout[$part];
            }
        }
        if ($customer !== null) {
            $people[] = $customer;
        }
        $phone = '';
        $name = '';
        foreach ($people as $person) {
            $number = trim((string) ($person['phone'] ?? ''));
            if ($phone === '' && strlen((string) preg_replace('/\D/', '', $number)) >= 9) {
                $phone = Content::cut($number, 40);
            }
            if ($name === '') {
                $name = Content::cut(trim(trim((string) ($person['first_name'] ?? '')) . ' ' . trim((string) ($person['last_name'] ?? ''))), 120);
            }
        }

        return ['email' => $email, 'phone' => $phone, 'name' => $name, 'customer_id' => $customerId];
    }

    /**
     * Lo que hay en el carrito, valorado como lo vería ese comprador (impuestos incluidos, sin portes).
     *
     * @param array<string,mixed> $core
     *
     * @return array{total:int,currency:string,items:int,category:string,lines:array<int,array<string,mixed>>}
     */
    public static function snapshot(App $app, array $core): array
    {
        $out = ['total' => 0, 'currency' => substr($app->settings()->str('shop.currency', 'EUR'), 0, 3), 'items' => 0, 'category' => '', 'lines' => []];
        if (!$app->has('catalog')) {
            return $out;
        }
        $catalog = $app->service('catalog');
        $lang = (string) ($core['lang'] ?? '') !== '' ? (string) $core['lang'] : $app->defaultLang();
        $destination = self::destination($app, $core);
        $customer = self::customer($app, isset($core['customer_id']) ? (int) $core['customer_id'] : null);
        if ($customer !== null && $app->has('customers')) {
            $group = $app->service('customers')->group(isset($customer['group_id']) ? (int) $customer['group_id'] : null);
            $customer['group'] = $group;
            $customer['group_tax_exempt'] = !empty($group['tax_exempt']);
        }
        $categories = [];
        foreach (OrderLog::decode($core['items'] ?? null) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $qty = isset($item['qty']) && is_numeric($item['qty']) ? (int) $item['qty'] : 0;
            $productId = isset($item['product_id']) && is_numeric($item['product_id']) ? (int) $item['product_id'] : 0;
            $variantId = isset($item['variant_id']) && is_numeric($item['variant_id']) ? (int) $item['variant_id'] : 0;
            if ($qty < 1 || $productId < 1) {
                continue;
            }
            $product = $catalog->purchasable($productId, $variantId, $lang);
            if (!is_array($product)) {
                continue;
            }
            $price = (int) $catalog->price($product, $destination, $customer)['gross'];
            $image = isset($product['image']) && is_array($product['image']) ? $product['image'] : [];
            $source = (string) ($image['card'] ?? $image['thumb'] ?? $image['url'] ?? '');
            $category = (int) ($product['category_ids'][0] ?? 0);
            if ($category > 0) {
                $categories[$category] = ($categories[$category] ?? 0) + 1;
            }
            $out['total'] += $price * $qty;
            $out['items'] += $qty;
            $out['lines'][] = [
                'product_id' => $productId,
                'variant_id' => $variantId,
                'name' => (string) $product['name'],
                'variant' => (string) ($product['variant_label'] ?? ''),
                'ref' => (string) ($product['sku'] ?? ''),
                'qty' => $qty,
                'price' => $price,
                'image' => Links::absolute($app, $source),
                'url' => Links::absolute($app, (string) ($product['url'] ?? '')),
            ];
        }
        if ($categories !== []) {
            arsort($categories);
            $top = (int) array_key_first($categories);
            $found = $catalog->category($top, $lang);
            $out['category'] = Content::cut((string) ($found['name'] ?? ''), 191);
        }

        return $out;
    }

    /** @return array<string,mixed>|null */
    private static function customer(App $app, ?int $id): ?array
    {
        return $id !== null && $id > 0 && $app->has('customers') ? $app->service('customers')->find($id) : null;
    }

    /**
     * @param array<string,mixed> $core
     *
     * @return array{country:string,region:string,postcode:string,city:string}
     */
    private static function destination(App $app, array $core): array
    {
        $saved = OrderLog::decode($core['destination'] ?? null);
        $text = static function (string $key) use ($saved): string {
            return isset($saved[$key]) && is_string($saved[$key]) ? $saved[$key] : '';
        };
        $country = $text('country');
        if ($country === '') {
            $country = $app->has('shipping') ? (string) $app->service('shipping')->defaultCountry() : (string) $app->service('tax')->baseDestination()['country'];
        }

        return ['country' => $country, 'region' => $text('region'), 'postcode' => $text('postcode'), 'city' => $text('city')];
    }
}
