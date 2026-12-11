<?php
/**
 * AIFEC — SEO IA Connect: ayudas de las pruebas. La plataforma es de mentira (FakeHttpClient) y firma como la de verdad.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Http\HttpRequest;
use Aifec\Http\HttpResponse;
use Aifec\Kernel\App;
use Plugins\SeoIaConnect\Client;
use Plugins\SeoIaConnect\Config;
use Plugins\SeoIaConnect\Signer;

require_once dirname(__DIR__, 3) . '/modules/cms/tests/helpers.php';
require_once dirname(__DIR__, 3) . '/modules/orders/tests/helpers.php';

if (!function_exists('sicApp')) {
    function sicSecret(): string
    {
        return str_repeat('a1', 32);
    }

    /** @return string[] */
    function sicModules(): array
    {
        return ['plugins', 'catalog', 'media', 'jobs', 'ai', 'cms', 'seo-ia-connect'];
    }

    function sicApp(bool $connected = true): App
    {
        $app = testApp(['modules' => sicModules(), 'settings' => ['modules.active' => sicModules()]]);
        $app->migrate(true);
        $app->boot();
        if ($connected) {
            check(Client::connect($app, sicKey()), 'la clave de prueba conecta');
        }

        return $app;
    }

    /** @param mixed $site */
    function sicKey(string $url = 'https://seotools.gmartos.es', $site = 7, ?string $secret = null): string
    {
        $json = (string) json_encode(['u' => $url, 's' => $site, 'k' => $secret === null ? sicSecret() : $secret]);

        return 'SEOIA1.' . rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /** @param array<string,mixed> $data */
    function sicSigned(App $app, HttpRequest $request, array $data, int $status = 200, ?string $secret = null): HttpResponse
    {
        $route = (string) parse_url($request->url, PHP_URL_PATH);
        $body = (string) json_encode($data + ['ok' => true, 'request_nonce' => $request->headers['X-Seo-Nonce']]);
        $ts = (string) $app->clock()->now();
        $nonce = bin2hex(random_bytes(16));

        return new HttpResponse($status, [
            'x-seo-site' => '7', 'x-seo-ts' => $ts, 'x-seo-nonce' => $nonce,
            'x-seo-sign' => Signer::sign($secret === null ? sicSecret() : $secret, 'POST', $route, $ts, $nonce, $body),
        ], $body);
    }

    /**
     * La plataforma. $answers: acción => datos, o callable(array $enviado, HttpRequest): HttpResponse|array. Se puede ir
     * cambiando a mitad de la prueba (es un objeto).
     *
     * @param array<string,mixed> $answers
     */
    function sicPlatform(App $app, array $answers = []): ArrayObject
    {
        $state = new ArrayObject($answers);
        $app->http()->when('POST', '/api/v1/', static function (HttpRequest $request) use ($app, $state): HttpResponse {
            $action = basename((string) parse_url($request->url, PHP_URL_PATH));
            $answer = $state->offsetExists($action) ? $state[$action] : [];
            if (is_callable($answer)) {
                $answer = $answer((array) json_decode((string) $request->body, true), $request);
            }

            return $answer instanceof HttpResponse ? $answer : sicSigned($app, $request, $answer);
        });

        return $state;
    }

    /** Lo enviado en cada llamada a una acción. @return array<int,array<string,mixed>> */
    function sicSent(App $app, string $action): array
    {
        $out = [];
        foreach ($app->http()->requests as $request) {
            if (basename((string) parse_url($request->url, PHP_URL_PATH)) === $action) {
                $out[] = (array) json_decode((string) $request->body, true);
            }
        }

        return $out;
    }

    /** @param array<string,string> $modes «tipo.campo» => modo */
    function sicAllow(App $app, array $modes): void
    {
        Config::set($app, 'permissions', $modes);
    }

    /**
     * Un cambio como lo manda la plataforma.
     *
     * @param array<string,mixed> $extra
     *
     * @return array<string,mixed>
     */
    function sicChange(int $id, string $type, int $element, string $field, string $current, string $value, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'tipo' => $type, 'id_elemento' => $element, 'iso' => 'es', 'campo' => $field, 'id_sub' => 0,
            'hash_anterior' => sha1($current), 'valor' => $value,
        ];
    }
}
