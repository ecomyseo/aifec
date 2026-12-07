<?php
/**
 * AIFEC — la baja de los correos publicitarios: enlace, página, un clic, lo que deja de salir y el aviso a la tienda.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Mail\ArrayTransport;
use Aifec\Modules\Mail\OptOut;

require_once __DIR__ . '/MailKit.php';

/** @return array{0:App,1:ArrayTransport} */
function optOutApp(): array
{
    [$app, $transport] = mailTestApp(['mail.mode' => 'live', 'store.email' => 'duena@tienda.test']);
    $app->hooks()->filter('mail.templates', static function (array $templates): array {
        $templates['ad_test'] = ['subject' => 'Offer', 'view' => 'mail::emails/mail_test', 'module' => 'tests', 'system' => false, 'marketing' => true];

        return $templates;
    });

    return [$app, $transport];
}

function optOutNotices(App $app): int
{
    return (int) $app->db()->value("SELECT COUNT(*) FROM {mail_messages} WHERE template = 'optout_shop' AND to_email = 'duena@tienda.test'");
}

/** La ruta (con su consulta) de una dirección absoluta de la tienda de pruebas. */
function optOutPath(string $url): string
{
    return (string) substr($url, strlen('https://tienda.test'));
}

test('abrir el enlace no da de baja; el botón sí, apunta la dirección y avisa una sola vez a la tienda', function (): void {
    [$app, $transport] = optOutApp();
    $client = new TestClient($app);
    $path = optOutPath(OptOut::url($app, 'Ana@Cliente.test'));
    notContains('ana', strtolower($path), 'la dirección va cifrada en el enlace');

    $page = $client->get($path);
    same(200, $page->status);
    contains('an***@cliente.test', $page->body);
    contains('noindex', (string) ($page->headers['X-Robots-Tag'] ?? ''));
    check(!OptOut::has($app, 'ana@cliente.test'), 'un antivirus que abre el enlace no da de baja a nadie');

    parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
    same(200, $client->post('/baja', ['d' => $query['d']])->status);
    check(OptOut::has($app, 'ANA@cliente.test'));
    same(1, optOutNotices($app));
    contains('ana@cliente.test', quoted_printable_decode($transport->sent[count($transport->sent) - 1]->toString()));

    $client->post('/baja', ['d' => $query['d']]);
    same(1, optOutNotices($app), 'repetirla no vuelve a avisar');
});

test('sin enlace se escribe la dirección, con tope por hora; un enlace tocado no da de baja', function (): void {
    [$app] = optOutApp();
    $client = new TestClient($app);
    same(200, $client->get('/baja')->status);
    $client->post('/baja', ['email' => 'no-es-un-correo']);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM {mail_optouts}'));
    $client->post('/baja', ['email' => 'luis@cliente.test']);
    check(OptOut::has($app, 'luis@cliente.test'));

    contains('role="alert"', $client->get('/baja?d=basura')->body);
    $client->post('/baja', ['d' => 'basura']);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM {mail_optouts}'));

    for ($i = 0; $i < 4; ++$i) {
        $client->post('/baja', ['email' => 'otro' . $i . '@cliente.test']);
    }
    same(429, $client->post('/baja', ['email' => 'sexto@cliente.test'])->status);
    check(!OptOut::has($app, 'sexto@cliente.test'));
});

test('la baja con un clic llega desde fuera de la web; el formulario no se admite desde otro sitio', function (): void {
    [$app] = optOutApp();
    $client = new TestClient($app);
    $client->headers = ['sec-fetch-site' => 'cross-site', 'user-agent' => 'Correo/1.0'];
    $path = optOutPath(OptOut::url($app, 'ana@cliente.test', null, '/baja/un-clic'));
    same(200, $client->post($path, ['List-Unsubscribe' => 'One-Click'])->status);
    check(OptOut::has($app, 'ana@cliente.test'));
    same(400, $client->post('/baja/un-clic?d=basura')->status);

    check($client->post('/baja', ['email' => 'victima@cliente.test'])->status >= 400);
    check(!OptOut::has($app, 'victima@cliente.test'));
});

test('la baja corta solo la publicidad, y la publicidad lleva su enlace y la cabecera de un clic', function (): void {
    [$app, $transport] = optOutApp();
    $mailer = mailTestService($app);

    check($mailer->queue('ad_test', 'ana@cliente.test', ['name' => 'Ana'], ['now' => true]) > 0);
    $ad = quoted_printable_decode($transport->sent[0]->toString());
    contains('List-Unsubscribe-Post', $ad);
    contains('/baja/un-clic?d=', $ad);
    contains('/baja?d=', $ad);

    check($mailer->queue('plain_test', 'ana@cliente.test', ['name' => 'Ana'], ['now' => true]) > 0);
    $plain = quoted_printable_decode($transport->sent[1]->toString());
    contains('/baja?d=', $plain, 'todos los correos a clientes llevan el enlace');
    notContains('List-Unsubscribe', $plain);

    $queued = $mailer->queue('ad_test', 'ana@cliente.test', ['name' => 'Ana']);
    OptOut::add($app, 'ana@cliente.test');
    $before = count($transport->sent);
    same(0, $mailer->queue('ad_test', 'ana@cliente.test', ['name' => 'Ana'], ['now' => true]), 'publicidad nueva: no se encola');
    $mailer->sendPending();
    same('failed', mailTestRow($app, $queued)['status'], 'la que ya esperaba en la cola tampoco sale');
    same($before, count($transport->sent));
    check($mailer->queue('plain_test', 'ana@cliente.test', ['name' => 'Ana'], ['now' => true]) > 0, 'lo de un pedido sigue llegando');
});

test('lo que se manda a la propia tienda no lleva enlace de baja', function (): void {
    [$app, $transport] = optOutApp();
    OptOut::add($app, 'ana@cliente.test');
    $notice = quoted_printable_decode($transport->sent[0]->toString());
    notContains('/baja?d=', $notice);
    OptOut::remove($app, 'ana@cliente.test');
    check(!OptOut::has($app, 'ana@cliente.test'));
});
