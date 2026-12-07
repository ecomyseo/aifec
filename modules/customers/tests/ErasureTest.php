<?php
/**
 * AIFEC — «Borrar mis datos»: con enlace de confirmación, con y sin cuenta, conservando lo que obliga la ley.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Mail\ArrayTransport;
use Aifec\Mail\Transport;
use Aifec\Modules\Mail\OptOut;

require_once __DIR__ . '/CustomersKit.php';

/** @return array{0:App,1:ArrayTransport} */
function erasureApp(): array
{
    $app = testApp([
        'modules' => ['customers', 'mail', 'orders', 'coupons', 'cms', 'returns', 'reviews'],
        'settings' => ['mail.mode' => 'live', 'mail.from_email' => 'tienda@tienda.test', 'store.email' => 'duena@tienda.test'],
    ]);
    $transport = new ArrayTransport();
    $app->bind('mail.transport', static function () use ($transport): Transport {
        return $transport;
    });
    $app->boot();

    return [$app, $transport];
}

/** @param array<string,mixed> $over */
function erasureOrder(App $app, string $number, array $over = []): int
{
    $address = '{"name":"Ana Ruiz","address1":"Calle de Ejemplo 1","postcode":"28013","city":"Madrid","country":"ES"}';

    return $app->db()->insert('orders', $over + [
        'number' => $number, 'customer_id' => null, 'email' => 'ana@cliente.test', 'status' => 'completed',
        'payment_status' => 'paid', 'total' => 1000, 'paid_total' => 1000, 'billing' => $address, 'shipping' => $address,
        'placed_at' => '2026-11-01 10:00:00', 'paid_at' => '2026-11-01 10:01:00',
        'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:01:00',
    ]);
}

function erasureToken(ArrayTransport $transport): string
{
    check(preg_match('#/borrar-mis-datos/([A-Za-z0-9_-]{20,})#', customersMailText($transport), $m) === 1, 'el correo lleva el enlace de borrado');

    return $m[1];
}

test('se responde igual haya datos o no, y nada se borra hasta confirmar en el enlace', function (): void {
    [$app, $transport] = erasureApp();
    $id = customersMakeAccount($app);
    $client = new TestClient($app);
    contains('name="email"', $client->get('/borrar-mis-datos')->body);

    $known = $client->post('/borrar-mis-datos', ['email' => 'ana@cliente.test']);
    $unknown = $client->post('/borrar-mis-datos', ['email' => 'nadie@cliente.test']);
    same(200, $known->status);
    same(200, $unknown->status);
    contains('role="status"', $known->body);
    same(2, customersMailCount($app, 'data_deletion_confirm'));

    $token = erasureToken($transport);
    same(200, $client->get('/borrar-mis-datos/' . $token)->status);
    same('ana@cliente.test', customersRow($app, $id)['email'], 'abrir el enlace no borra');
    contains('nadie@cliente.test', $client->get('/borrar-mis-datos/' . $token)->body);
});

test('con cuenta: se anonimiza, se conservan los pedidos legales, se limpian cupones y formularios y se avisa a la tienda', function (): void {
    [$app, $transport] = erasureApp();
    $db = $app->db();
    $now = $app->clock()->sql();
    $id = customersMakeAccount($app);
    $paid = erasureOrder($app, 'P-100', ['customer_id' => $id]);
    $onDelivery = erasureOrder($app, 'P-101', ['status' => 'processing', 'payment_status' => 'pending', 'paid_total' => 0, 'paid_at' => null]);
    $abandoned = erasureOrder($app, 'P-102', ['status' => 'cancelled', 'payment_status' => 'pending', 'paid_total' => 0, 'paid_at' => null]);
    $db->insert('coupon_uses', ['coupon_id' => 1, 'order_id' => $paid, 'customer_id' => $id, 'email' => 'ana@cliente.test', 'amount' => 100, 'created_at' => $now]);
    $db->insert('form_entries', ['form_id' => 1, 'data' => '{"email":"Ana@cliente.test","message":"Hola"}', 'status' => 'new', 'created_at' => $now]);
    $db->insert('form_entries', ['form_id' => 1, 'data' => '{"email":"mariana@cliente.test","message":"Hola"}', 'status' => 'new', 'created_at' => $now]);

    $client = new TestClient($app);
    $client->post('/borrar-mis-datos', ['email' => 'ana@cliente.test']);
    $token = erasureToken($transport);
    $done = $client->post('/borrar-mis-datos/' . $token);
    same(200, $done->status);
    contains('role="status"', $done->body);

    same('anonymised-' . $id . '@anonymised.invalid', customersRow($app, $id)['email']);
    contains('Ana Ruiz', (string) $db->value('SELECT billing FROM {orders} WHERE id = ?', [$paid]), 'la factura se conserva');
    contains('Calle de Ejemplo', (string) $db->value('SELECT shipping FROM {orders} WHERE id = ?', [$onDelivery]), 'lo que hay que entregar conserva la dirección');
    same(null, $db->value('SELECT shipping FROM {orders} WHERE id = ?', [$abandoned]));
    same(null, $db->value('SELECT email FROM {coupon_uses} WHERE order_id = ?', [$paid]));
    same(1, customersCount($app, 'form_entries'), 'solo se borra su mensaje, no el de una dirección que la contiene');

    same(1, customersMailCount($app, 'deletion_shop'));
    $notice = customersMailText($transport);
    contains('ana@cliente.test', $notice);
    contains('P-100', $notice);
    contains('P-101', $notice);
    notContains('P-102', $notice);

    contains('role="alert"', $client->post('/borrar-mis-datos/' . $token)->body);
    same(1, customersMailCount($app, 'deletion_shop'), 'el enlace vale una vez');
});

test('sin cuenta: se borra solo lo de esa dirección', function (): void {
    [$app, $transport] = erasureApp();
    $db = $app->db();
    $mine = erasureOrder($app, 'P-200');
    $other = erasureOrder($app, 'P-201', ['email' => 'otra@cliente.test']);
    $client = new TestClient($app);
    $client->post('/borrar-mis-datos', ['email' => 'ana@cliente.test']);
    $client->post('/borrar-mis-datos/' . erasureToken($transport));

    same('deleted-' . $mine . '@anonymous.invalid', $db->value('SELECT email FROM {orders} WHERE id = ?', [$mine]));
    same('otra@cliente.test', $db->value('SELECT email FROM {orders} WHERE id = ?', [$other]));
    same(1, customersMailCount($app, 'deletion_shop'));
    same(0, customersCount($app, 'tokens', "kind = 'data_deletion' AND subject = ?", ['ana@cliente.test']));
});

test('como mucho tres enlaces al día para una dirección y cinco peticiones por hora desde un sitio', function (): void {
    [$app] = erasureApp();
    $client = new TestClient($app);
    for ($i = 0; $i < 5; ++$i) {
        same(200, $client->post('/borrar-mis-datos', ['email' => 'ana@cliente.test'])->status);
    }
    same(3, customersMailCount($app, 'data_deletion_confirm'));
    same(429, $client->post('/borrar-mis-datos', ['email' => 'ana@cliente.test'])->status);
});

test('darse de baja quita la casilla de publicidad, y volver a marcarla anula la baja', function (): void {
    [$app] = erasureApp();
    $id = customersMakeAccount($app, 'ana@cliente.test', 'clave-larga-1', ['marketing' => 1]);
    OptOut::add($app, 'ana@cliente.test');
    same(0, (int) customersRow($app, $id)['marketing']);
    same(1, customersCount($app, 'consents', "kind = 'marketing' AND granted = 0 AND context = 'unsubscribe'"));

    customersService($app)->consent($id, 'ana@cliente.test', 'marketing', true, '', 'account');
    check(!OptOut::has($app, 'ana@cliente.test'));
    same(1, (int) customersRow($app, $id)['marketing']);
});
