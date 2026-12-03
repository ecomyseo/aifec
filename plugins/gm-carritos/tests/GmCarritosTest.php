<?php
/**
 * AIFEC — pruebas de GM abandoned carts: nace apagado, al encenderlo no escribe a nadie por un carrito anterior, respeta el
 * horario y el permiso, el enlace devuelve el carrito, la baja corta los avisos, el pedido los para, el WhatsApp y la IA no
 * salen sin permiso ni prometen nada, el panel pide permiso y el plugin se desinstala limpio.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Ai\AiResult;
use Aifec\Ai\FakeProvider;
use Aifec\Kernel\App;
use Aifec\Kernel\Clock;
use Gm\Carritos\Config;
use Gm\Carritos\Permissions;
use Gm\Carritos\Privacy;
use Gm\Carritos\Sequence;
use Gm\Carritos\Tasks;
use Gm\Carritos\Winback;

require_once dirname(__DIR__, 3) . '/modules/orders/tests/FrontKit.php';

/**
 * @param array<string,mixed> $settings
 * @param string[]            $extra
 */
function gmCartsShop(array $settings = [], array $extra = []): App
{
    $active = array_merge(['plugins', 'orders', 'mail', 'media', 'jobs', 'gm-carritos'], $extra);
    $app = frontShop([
        // El correo de AIFEC nace retenido: sin «live» ningún aviso llegaría a salir.
        'settings' => $settings + ['modules.active' => $active, 'store.name' => 'Tienda de prueba', 'mail.mode' => 'live'],
        'modules' => array_merge(['plugins', 'gm-carritos'], $extra),
    ]);
    $app->migrate(true);
    // Los pedidos «de prueba» no cuentan como venta: la forma de pago de las pruebas pasa a ser real.
    aifecOrderPayment($app)->test = false;

    return $app;
}

/**
 * Enciende la recuperación como lo hace guardar los ajustes.
 *
 * @param array<string,mixed> $settings
 */
function gmCartsOn(App $app, array $settings = []): void
{
    $app->settings()->setMany($settings + ['gm_carritos.enabled' => true]);
    Config::gate($app);
}

/**
 * Un carrito hecho desde la tienda, con el correo ya puesto.
 *
 * @return array{0:TestClient,1:int}
 */
function gmCartsCart(App $app, string $email = 'ana@cliente.test'): array
{
    $product = frontProduct($app);
    $web = new TestClient($app);
    frontAdd($web, $product, 1);
    $cart = (int) $app->db()->value('SELECT MAX(id) FROM {carts}');
    if ($email !== '') {
        $app->db()->update('carts', ['email' => $email], ['id' => $cart]);
    }

    return [$web, $cart];
}

function gmCartsAt(App $app, string $utc): void
{
    $app->clock()->set(Clock::parse($utc));
}

/** Anota los carritos y programa sus avisos pasadas las ocho horas, y se planta a la mañana siguiente. */
function gmCartsMorning(App $app): void
{
    $app->clock()->advance(8 * 3600 + 60);
    Tasks::scan($app);
    gmCartsAt($app, '2026-11-13 07:05:00');
}

/** @return array<int,array<string,mixed>> */
function gmCartsRows(App $app, string $table, string $where = '1 = 1'): array
{
    return $app->db()->select('SELECT * FROM {gm_carritos_' . $table . '} WHERE ' . $where . ' ORDER BY id');
}

/** El testigo (ya descodificado) del primer enlace de ese camino que haya en el correo. */
function gmCartsLink(string $html, string $path): string
{
    check(preg_match('#/gm-carritos/' . $path . '\?t=([A-Za-z0-9._~%\-]+)#', $html, $m) === 1, 'el correo lleva el enlace /' . $path);

    return rawurldecode($m[1]);
}

/** @return array<string,mixed> el último correo de esa plantilla */
function gmCartsMail(App $app, string $template = 'gm_carritos_recovery'): array
{
    $mails = aifecOrderMails($app, $template);
    check($mails !== [], 'hay un correo de ' . $template);

    return $mails[count($mails) - 1];
}

function gmCartsAi(): array
{
    $settings = ['ai.enabled' => true, 'ai.daily_limit_cents' => 200];
    foreach (['economy', 'standard', 'advanced'] as $tier) {
        $settings += ['ai.' . $tier . '.price_in' => 100, 'ai.' . $tier . '.price_out' => 400];
    }

    return $settings;
}

/** @param array<string,string> $copy */
function gmCartsFake(App $app, array $copy): FakeProvider
{
    $fake = new FakeProvider();
    $fake->script(new AiResult((string) json_encode($copy), [], $copy, 100, 50, 'stop', 'fake-model'));
    foreach (['economy', 'standard', 'advanced'] as $tier) {
        $app->bind('ai.provider.' . $tier, static function () use ($fake): FakeProvider {
            return $fake;
        });
    }

    return $fake;
}

test('nace apagado: ni anota carritos ni escribe a nadie', function (): void {
    $app = gmCartsShop();
    check($app->modules()->isLoaded('gm-carritos'), 'el plugin está cargado');
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    Tasks::winback($app);
    same(0, count(gmCartsRows($app, 'cart')));
    same(0, count(gmCartsRows($app, 'sends')));
    same(0, count(aifecOrderMails($app, 'gm_carritos_recovery')));
});

test('al encenderlo no alcanza ningún carrito anterior, ni uno de hace más de 24 horas', function (): void {
    $app = gmCartsShop();
    gmCartsCart($app, 'antes@cliente.test');
    $app->clock()->advance(3600);
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    $app->clock()->advance(9 * 3600);
    Tasks::scan($app);
    same(0, count(gmCartsRows($app, 'cart')), 'el carrito de antes de encenderlo no se anota');

    gmCartsCart($app, 'luego@cliente.test');
    $app->clock()->advance(25 * 3600);
    Tasks::scan($app);
    same(0, count(gmCartsRows($app, 'cart')), 'tampoco el que lleva más de 24 horas sin verse');
});

test('apagar y volver a encender cancela lo programado y empieza de cero', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    gmCartsCart($app);
    $app->clock()->advance(8 * 3600 + 60);
    Tasks::scan($app);
    same(4, count(gmCartsRows($app, 'sends', "status = 'pending'")));

    $app->settings()->set('gm_carritos.enabled', false);
    Config::gate($app);
    same(0, count(gmCartsRows($app, 'sends', "status = 'pending'")));
    gmCartsOn($app);
    gmCartsAt($app, '2026-11-13 07:05:00');
    Tasks::scan($app);
    Tasks::dispatch($app);
    same(0, count(aifecOrderMails($app, 'gm_carritos_recovery')));
});

test('los avisos se programan dentro del horario y el de las 8 horas sale una sola vez con su enlace y su baja', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    gmCartsCart($app);
    $app->clock()->advance(8 * 3600 + 60);
    Tasks::scan($app);
    $sends = gmCartsRows($app, 'sends');
    same(4, count($sends));
    same('2026-11-13 07:00:00', (string) $sends[0]['scheduled_at'], 'las 21:00 de Madrid pasan a las 8:00 del día siguiente');
    Tasks::dispatch($app);
    same(0, count(aifecOrderMails($app, 'gm_carritos_recovery')), 'fuera de hora no sale');

    gmCartsAt($app, '2026-11-13 07:05:00');
    Tasks::dispatch($app);
    Tasks::dispatch($app);
    same(1, count(aifecOrderMails($app, 'gm_carritos_recovery')));
    same(1, count($app->service('mail.transport')->sent));
    $mail = gmCartsMail($app);
    same('ana@cliente.test', (string) $mail['to_email']);
    contains('Mesa de roble', (string) $mail['subject']);
    contains('/gm-carritos/volver?t=', (string) $mail['html']);
    contains('/gm-carritos/baja?t=', (string) $mail['html']);
    notContains('/gm-carritos/abierto', (string) $mail['html'], 'sin medir aperturas no hay imagen');
    notContains('{', (string) $mail['subject']);
    same('sent', (string) gmCartsRows($app, 'sends', 'step = 8')[0]['status']);
    same([], gmCartsRows($app, 'events', "level = 'error'"), 'sin errores apuntados');
});

test('un festivo de la lista aplaza el aviso al día siguiente', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true, 'gm_carritos.holidays' => '11-13']);
    gmCartsCart($app);
    $app->clock()->advance(8 * 3600 + 60);
    Tasks::scan($app);
    same('2026-11-14 07:00:00', (string) gmCartsRows($app, 'sends', 'step = 8')[0]['scheduled_at']);
});

test('sin permiso no se escribe', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app);
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    same(0, count(aifecOrderMails($app, 'gm_carritos_recovery')));
    $send = gmCartsRows($app, 'sends', 'step = 8')[0];
    same('skipped', (string) $send['status']);
    same('no_permission', (string) $send['reason']);
});

test('la casilla de la caja anota el carrito y da el permiso, y desmarcarla lo quita', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app);
    [$web] = gmCartsCart($app, '');
    $page = $web->get('/finalizar-compra');
    same(200, $page->status);
    contains('data-gmc-consent', $page->body);
    $post = ['channel' => 'email', 'granted' => '1', 'email' => 'ana@cliente.test'];
    same(403, $web->post('/gm-carritos/permiso', $post, ['sec-fetch-site' => 'cross-site'])->status, 'desde otra web no');
    same(0, count(gmCartsRows($app, 'consents')));
    $yes = $web->post('/gm-carritos/permiso', $post, ['sec-fetch-site' => 'same-origin']);
    same(200, $yes->status);
    same(1, count(gmCartsRows($app, 'cart')));
    same('ana@cliente.test', (string) gmCartsRows($app, 'cart')[0]['email']);
    $consent = gmCartsRows($app, 'consents')[0];
    same(1, (int) $consent['granted']);
    check((string) $consent['wording'] !== '', 'se guarda el texto que se aceptó');
    // La tienda aún no tiene el correo en el carrito: al recargar la caja, la casilla tiene que seguir marcada.
    $ticked = '~data-gmc-channel="email"[^>]*\schecked~';
    same(0, preg_match($ticked, $page->body), 'antes de marcarla sale sin marcar');
    same(1, preg_match($ticked, $web->get('/finalizar-compra')->body), 'al recargar la caja sigue marcada');
    // La misma dirección desde otro carrito: también ahí queda constancia y la casilla se recuerda.
    [$again] = gmCartsCart($app, '');
    $again->post('/gm-carritos/permiso', $post, ['sec-fetch-site' => 'same-origin']);
    same(1, preg_match($ticked, $again->get('/finalizar-compra')->body), 'en un segundo carrito con el mismo correo también');

    $web->post('/gm-carritos/permiso', ['granted' => '0'] + $post);
    same(0, preg_match($ticked, $web->get('/finalizar-compra')->body), 'y desmarcada se queda sin marcar');
    gmCartsMorning($app);
    Tasks::dispatch($app);
    same(0, count(aifecOrderMails($app, 'gm_carritos_recovery')));
});

test('con la casilla marcada el aviso sale, y sin carrito abierto la dirección no apunta nada', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app);
    [$web] = gmCartsCart($app, '');
    $web->post('/gm-carritos/permiso', ['channel' => 'email', 'granted' => '1', 'email' => 'ana@cliente.test']);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    same(1, count(aifecOrderMails($app, 'gm_carritos_recovery')));

    $stranger = new TestClient($app);
    $stranger->get('/');
    $answer = $stranger->post('/gm-carritos/permiso', ['channel' => 'email', 'granted' => '1', 'email' => 'otra@cliente.test']);
    same(409, $answer->status, 'sin carrito abierto no se apunta');
    same(0, count(gmCartsRows($app, 'consents', "email = 'otra@cliente.test'")));
});

test('el enlace devuelve el carrito en otro dispositivo y el pedido posterior cuenta como recuperado', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    $token = gmCartsLink((string) gmCartsMail($app)['html'], 'volver');

    $phone = new TestClient($app);
    $back = $phone->get('/gm-carritos/volver?t=' . rawurlencode($token));
    same(302, $back->status);
    contains('Mesa de roble', $phone->get('/carrito')->body);
    check(gmCartsRows($app, 'sends', 'step = 8')[0]['clicked_at'] !== null, 'queda apuntada la pulsación');

    $placed = aifecOrderPlace($app, $phone, []);
    check(!empty($placed['ok']), 'el pedido se crea: ' . (string) $placed['error']);
    $row = gmCartsRows($app, 'cart')[0];
    same('recovered', (string) $row['status']);
    same((int) $placed['id'], (int) $row['order_id']);
    check((int) $row['order_total'] > 0, 'con su importe');
    same(0, count(gmCartsRows($app, 'sends', "status = 'pending'")), 'no queda nada por mandar');
});

test('un pedido de quien no abrió ningún aviso para la secuencia y no se cuenta como recuperado', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    [$web] = gmCartsCart($app);
    $app->clock()->advance(8 * 3600 + 60);
    Tasks::scan($app);
    $placed = aifecOrderPlace($app, $web, []);
    check(!empty($placed['ok']), 'el pedido se crea: ' . (string) $placed['error']);
    same('closed', (string) gmCartsRows($app, 'cart')[0]['status']);
    gmCartsAt($app, '2026-11-13 07:05:00');
    Tasks::dispatch($app);
    same(0, count(aifecOrderMails($app, 'gm_carritos_recovery')));
});

test('un enlace manipulado no devuelve ningún carrito', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app);
    $web = new TestClient($app);
    same(200, $web->get('/gm-carritos/volver?t=inventado')->status);
    same(200, $web->get('/gm-carritos/baja?t=inventado')->status);
    same(200, $web->get('/gm-carritos/abierto?t=inventado')->status);
    same(0, count(gmCartsRows($app, 'unsub')));
});

test('abrir el enlace de baja no da de baja; el botón sí, y no vuelve a salir ningún aviso', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    $token = gmCartsLink((string) gmCartsMail($app)['html'], 'baja');

    $web = new TestClient($app);
    $page = $web->get('/gm-carritos/baja?t=' . rawurlencode($token));
    same(200, $page->status);
    same(0, count(gmCartsRows($app, 'unsub')));
    $done = $web->post('/gm-carritos/baja', ['_token' => inputValue($page->body, '_token'), 't' => $token]);
    same(200, $done->status);
    check(Permissions::unsubscribed($app, 'email', 'ana@cliente.test'), 'queda de baja');
    same(0, count(gmCartsRows($app, 'sends', "status = 'pending'")));
    gmCartsAt($app, '2026-11-14 08:00:00');
    Tasks::dispatch($app);
    same(1, count(aifecOrderMails($app, 'gm_carritos_recovery')));
});

test('al importar, las etapas cuya hora ya pasó no se mandan', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    $customer = aifecCartCustomer($app, 'ana@cliente.test');
    [, $cart] = gmCartsCart($app);
    $app->db()->update('carts', ['customer_id' => (int) (is_array($customer) ? $customer['id'] : $customer)], ['id' => $cart]);
    $app->clock()->advance(20 * 3600);
    same(1, Sequence::import($app));
    same('expired', (string) gmCartsRows($app, 'sends', 'step = 8')[0]['status']);
    same('pending', (string) gmCartsRows($app, 'sends', 'step = 24')[0]['status']);
    Tasks::dispatch($app);
    same(0, count(aifecOrderMails($app, 'gm_carritos_recovery')));
});

test('en modo de prueba todo va a la dirección de prueba', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true, 'gm_carritos.test_mode' => true, 'gm_carritos.test_email' => 'pruebas@tienda.test']);
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    $mail = gmCartsMail($app);
    same('pruebas@tienda.test', (string) $mail['to_email']);
    contains('[TEST', (string) $mail['subject']);
});

test('el WhatsApp solo sale con su casilla, en su etapa y una vez', function (): void {
    $app = gmCartsShop();
    $app->setSecret('gm_carritos.wa_key', 'clave-de-mentira');
    $app->http()->when('POST', 'mensajero.gmartos.es', static function () {
        return new \Aifec\Http\HttpResponse(200, [], '{"ok":true,"message_id":"m-1"}');
    });
    gmCartsOn($app, ['gm_carritos.legitimate' => true, 'gm_carritos.wa_enabled' => true, 'gm_carritos.wa_step' => '8']);

    [$web] = gmCartsCart($app, '');
    $web->post('/gm-carritos/permiso', ['channel' => 'email', 'granted' => '1', 'email' => 'ana@cliente.test', 'phone' => '999345678']);
    $web->post('/gm-carritos/permiso', ['channel' => 'whatsapp', 'granted' => '1', 'email' => 'ana@cliente.test', 'phone' => '999345678']);
    gmCartsCart($app, 'sin@cliente.test');
    $app->db()->run("UPDATE {gm_carritos_cart} SET phone = '999345679'");

    gmCartsMorning($app);
    $app->db()->run("UPDATE {gm_carritos_cart} SET phone = '999345679' WHERE email = 'sin@cliente.test'");
    Tasks::dispatch($app);
    Tasks::dispatch($app);
    $sends = gmCartsRows($app, 'sends', "channel = 'whatsapp'");
    same(1, count($sends), 'solo quien marcó la casilla de WhatsApp');
    same('sent', (string) $sends[0]['status'], 'motivo: ' . $sends[0]['reason']);
    same('m-1', (string) $sends[0]['message_ref']);
});

test('la IA reescribe el aviso, y un texto que promete un descuento se descarta', function (): void {
    $app = gmCartsShop(gmCartsAi(), ['ai']);
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    $fake = gmCartsFake($app, ['subject' => 'Tu Mesa de roble sigue aquí', 'preheader' => 'La guardamos', 'headline' => 'Sigue aquí', 'body' => 'Texto redactado para la mesa.', 'cta' => 'Ver mi carrito']);
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    same(1, count($fake->requests));
    contains('Texto redactado para la mesa.', (string) gmCartsMail($app)['html']);
    same(1, (int) gmCartsRows($app, 'sends', 'step = 8')[0]['ai']);

    $other = gmCartsShop(gmCartsAi(), ['ai']);
    gmCartsOn($other, ['gm_carritos.legitimate' => true]);
    gmCartsFake($other, ['subject' => 'Un 20% de descuento', 'preheader' => 'x', 'headline' => 'x', 'body' => 'Usa el cupón AHORA y llévate un descuento.', 'cta' => 'Ver']);
    gmCartsCart($other);
    gmCartsMorning($other);
    Tasks::dispatch($other);
    notContains('cupón', (string) gmCartsMail($other)['html']);
    same(0, (int) gmCartsRows($other, 'sends', 'step = 8')[0]['ai']);
});

test('la reactivación escribe a los 60 días solo a quien acepta novedades y solo por pedidos pagados ya encendida', function (): void {
    $app = gmCartsShop();
    aifecCartCustomer($app, 'ana@cliente.test', ['marketing' => 1]);
    $product = frontProduct($app);
    aifecOrderPaid($app, new TestClient($app), [[$product, 0, 1]]);
    gmCartsOn($app, ['gm_carritos.winback' => true]);
    same(0, count(gmCartsRows($app, 'winback')), 'el pedido de antes no entra');

    aifecOrderPaid($app, new TestClient($app), [[$product, 0, 1]]);
    $rows = gmCartsRows($app, 'winback');
    same(1, count($rows));
    Tasks::winback($app);
    same(0, count(aifecOrderMails($app, 'gm_carritos_winback')), 'antes de tiempo no sale');
    $app->clock()->set(Clock::parse((string) $rows[0]['due_at']) + 60);
    Tasks::winback($app);
    Tasks::winback($app);
    same(1, count(aifecOrderMails($app, 'gm_carritos_winback')));
    contains('/gm-carritos/baja?t=', (string) gmCartsMail($app, 'gm_carritos_winback')['html']);
});

test('la reactivación apagada no apunta a nadie', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app);
    aifecCartCustomer($app, 'ana@cliente.test', ['marketing' => 1]);
    aifecOrderPaid($app, new TestClient($app), [[frontProduct($app), 0, 1]]);
    same(false, Winback::enabled($app));
    same(0, count(gmCartsRows($app, 'winback')));
});

test('la limpieza borra lo viejo y conserva las bajas', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app);
    [, $cart] = gmCartsCart($app);
    $app->clock()->advance(60);
    Tasks::scan($app);
    Permissions::unsubscribe($app, 'ana@cliente.test');
    $app->clock()->advance(200 * 86400);
    Tasks::cleanup($app);
    Tasks::cleanup($app);
    same(0, count(gmCartsRows($app, 'cart')));
    same(1, count(gmCartsRows($app, 'unsub')));
});

test('los datos de un cliente salen en su exportación y se borran al anonimizarlo', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    $customer = aifecCartCustomer($app, 'ana@cliente.test');
    $id = (int) (is_array($customer) ? $customer['id'] : $customer);
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    $export = $app->service('customers')->exportData($id);
    same(1, count($export['gm_carritos']['carts']));
    check($export['gm_carritos']['messages'] !== [], 'con los mensajes enviados');
    Privacy::forget($app, $id, 'ana@cliente.test');
    same(0, count(gmCartsRows($app, 'cart')));
    same(0, count(gmCartsRows($app, 'sends')));
});

test('el panel abre todas sus pantallas, guarda y previsualiza; sin permiso contesta 403', function (): void {
    $app = gmCartsShop();
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    $app->db()->insert('gm_carritos_winback', ['email' => 'ana@cliente.test', 'lang' => 'es', 'name' => 'Ana', 'order_id' => 0, 'due_at' => $app->clock()->sql(), 'status' => 'pending', 'reason' => '', 'ai' => 0, 'created_at' => $app->clock()->sql(), 'updated_at' => $app->clock()->sql()]);
    $web = adminClient($app);
    foreach (['', '/carritos', '/envios', '/reactivacion', '/plantillas', '/legal', '/registro', '/registro?level=error', '/ayuda'] as $path) {
        $page = $web->get('/admin/gm-carritos' . $path);
        same(200, $page->status, 'se abre /admin/gm-carritos' . $path);
        contains('Carritos', $page->body);
    }
    same(200, $web->get('/admin/settings/gm-carritos')->status);
    $home = $web->get('/admin/gm-carritos')->body;
    foreach (['/envios' => 'Recordatorios', '/reactivacion' => 'Reactivación', '/legal' => 'Legal y permisos'] as $path => $tab) {
        same(1, preg_match('~href="/admin/gm-carritos' . $path . '"[^>]*>\s*(?:<[^>]+>\s*)*' . $tab . '~u', $home), 'la pestaña ' . $tab . ' sale en castellano');
    }
    contains('ana@cliente.test', $web->get('/admin/gm-carritos/carritos')->body);

    $web->get('/admin/gm-carritos/plantillas');
    $token = aifecToken($web);
    $preview = $web->post('/admin/gm-carritos/vista', ['_token' => $token, 'lang' => 'es', 'step' => '8', 'design' => 'polaroid', 'subject' => 'Asunto', 'preheader' => '', 'headline' => 'Titular escrito a mano', 'body' => 'Cuerpo <b>sin</b> etiquetas', 'cta' => 'Volver']);
    same(200, $preview->status);
    contains('Titular escrito a mano', $preview->body);
    notContains('<b>sin</b>', $preview->body);
    foreach (Config::DESIGNS as $design) {
        same(200, $web->post('/admin/gm-carritos/vista', ['_token' => $token, 'lang' => 'es', 'step' => '72', 'design' => $design])->status, $design);
    }

    same(302, $web->post('/admin/gm-carritos/plantillas', ['_token' => $token, 'lang' => 'es', 'design' => 'magazine', 'texts' => ['8' => ['subject' => 'Mi asunto propio', 'preheader' => '', 'headline' => '', 'body' => '', 'cta' => '']]])->status);
    same('magazine', Config::str($app, 'design'));
    contains('Mi asunto propio', $web->get('/admin/gm-carritos/plantillas')->body);
    same(302, $web->post('/admin/gm-carritos/preguntas', ['_token' => $token, 'lang' => 'es', 'step' => '8', 'action' => 'all', 'faq' => [['q' => '¿Hay garantía?', 'a' => 'La que marca la ley.']]])->status);
    contains('¿Hay garantía?', $web->get('/admin/gm-carritos/plantillas')->body);
    same(302, $web->post('/admin/gm-carritos/prueba', ['_token' => $token, 'lang' => 'es', 'step' => '8', 'design' => 'hero_visual', 'email' => 'pruebas@tienda.test'])->status);
    same('pruebas@tienda.test', (string) gmCartsMail($app)['to_email']);
    same(302, $web->post('/admin/gm-carritos/legal', ['_token' => $token, 'checkbox' => '1', 'consent_text' => 'Avisadme', 'purpose_notice' => '', 'privacy_url' => 'javascript:alert(1)'])->status);
    same('', Config::str($app, 'privacy_url'));
    same(false, Config::bool($app, 'legitimate'));
    foreach (['/importar', '/carritos/actualizar', '/carritos/limpiar', '/whatsapp'] as $path) {
        same(302, $web->post('/admin/gm-carritos' . $path, ['_token' => $token])->status, $path);
    }
    $row = (int) gmCartsRows($app, 'cart')[0]['id'];
    same(302, $web->post('/admin/gm-carritos/carritos/enviar', ['_token' => $token, 'id' => (string) $row, 'step' => '24'])->status);
    same('sent', (string) gmCartsRows($app, 'sends', "step = 24 AND channel = 'email'")[0]['status']);

    same(403, adminClient($app, 'support')->get('/admin/gm-carritos')->status);
});

test('el contrato del plugin está en regla y desactivarlo lo descarga', function (): void {
    $app = gmCartsShop();
    $plugins = $app->service('plugins');
    $plugins->useTempBase(tmpDir());
    $report = $plugins->validate('gm-carritos');
    $findings = [];
    foreach ($report['checks'] as $item) {
        if (!$item['ok'] && $item['level'] !== 'info') {
            $findings[] = $item['rule'] . ': ' . $item['message'] . ' ' . $item['file'] . ':' . $item['line'];
        }
    }
    same([], $findings);
    same(true, $report['ok']);
    same(true, $report['dynamic']);

    $r = $plugins->disable('gm-carritos');
    same(true, $r['ok'], (string) $r['message']);
    $off = testApp(['modules' => ['plugins', 'orders', 'mail', 'media', 'jobs', 'gm-carritos'], 'settings' => ['modules.active' => $app->settings()->arr('modules.active')]]);
    $off->boot();
    check(!$off->modules()->isLoaded('gm-carritos'), 'desactivado no se carga');
});

test('todo lo que el plugin importa existe', function (): void {
    gmCartsShop();
    $root = dirname(__DIR__);
    $missing = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (substr((string) $file, -4) !== '.php') {
            continue;
        }
        preg_match_all('/^use\s+((?:Aifec|Gm)\\\\[\w\\\\]+)(?:\s+as\s+\w+)?;/m', (string) file_get_contents((string) $file), $uses);
        foreach ($uses[1] as $class) {
            if (!class_exists($class) && !interface_exists($class)) {
                $missing[] = basename((string) $file) . ': ' . $class;
            }
        }
    }
    same([], $missing);
});

test('con el correo retenido de fábrica nada sale y el resumen lo avisa', function (): void {
    $app = gmCartsShop(['mail.mode' => 'hold']);
    gmCartsOn($app, ['gm_carritos.legitimate' => true]);
    gmCartsCart($app);
    gmCartsMorning($app);
    Tasks::dispatch($app);
    same(0, count($app->service('mail.transport')->sent));
    same('held', (string) gmCartsRows($app, 'sends', 'step = 8')[0]['status']);
    contains('data-gmc-mail-held', adminClient($app)->get('/admin/gm-carritos')->body);

    $live = gmCartsShop();
    gmCartsOn($live);
    notContains('data-gmc-mail-held', adminClient($live)->get('/admin/gm-carritos')->body);
});
