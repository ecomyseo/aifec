<?php
/**
 * AIFEC — SEO IA Connect: la clave de conexión y las llamadas firmadas a la plataforma. El secreto se guarda cifrado, no se
 * vuelve a enseñar y no se escribe en ningún registro. Una respuesta sin firma válida o de otra petición se ignora.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Http\HttpException;
use Aifec\Http\HttpRequest;
use Aifec\Kernel\App;

final class Client
{
    private const SECRET = 'seo-ia-connect.secret';

    private const MAX_RESPONSE = 16777216;

    /** @return array{url:string,site:int,secret:string}|null */
    public static function parseKey(string $key): ?array
    {
        $key = (string) preg_replace('/\s+/', '', $key);
        if (strpos($key, 'SEOIA1.') !== 0) {
            return null;
        }
        $json = base64_decode(strtr(substr($key, 7), '-_', '+/'), false);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($data) || !isset($data['u'], $data['s'], $data['k']) || !is_string($data['u']) || !is_string($data['k']) || !is_scalar($data['s'])) {
            return null;
        }
        $parts = parse_url($data['u']);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || strtolower((string) ($parts['host'] ?? '')) !== Config::HOST
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        if (!ctype_digit((string) $data['s']) || (int) $data['s'] <= 0 || preg_match('/^[a-f0-9]{64}$/D', $data['k']) !== 1) {
            return null;
        }

        return ['url' => rtrim($data['u'], '/'), 'site' => (int) $data['s'], 'secret' => $data['k']];
    }

    public static function connect(App $app, string $key): bool
    {
        $parsed = self::parseKey($key);
        if ($parsed === null) {
            return false;
        }
        self::disconnect($app);
        Config::set($app, 'url', $parsed['url']);
        Config::set($app, 'site', $parsed['site']);
        $app->setSecret(self::SECRET, $parsed['secret']);

        return true;
    }

    public static function disconnect(App $app): void
    {
        $app->setSecret(self::SECRET, '');
        foreach (['url', 'site', 'remote', 'progress', 'sales', 'last_full', 'last_sync', 'sent', 'last_error', 'last_ping', 'notice'] as $key) {
            Config::delete($app, $key);
        }
        $app->db()->run('DELETE FROM {seo_ia_connect_queue}');
        $app->db()->run('DELETE FROM {seo_ia_connect_skipped}');
    }

    public static function secret(App $app): string
    {
        return $app->secret(self::SECRET);
    }

    public static function connected(App $app): bool
    {
        return Config::str($app, 'url') !== '' && Config::int($app, 'site') > 0 && self::secret($app) !== '';
    }

    /**
     * @param array<string,mixed> $data
     *
     * @return array{ok:bool,status:int,data:array<string,mixed>,error:string}
     */
    public static function call(App $app, string $action, array $data): array
    {
        if (!self::connected($app)) {
            return self::result(false, 0, [], 'not_connected');
        }
        $secret = self::secret($app);
        $site = Config::int($app, 'site');
        $route = '/api/v1/' . $action;
        $body = json_encode($data === [] ? new \stdClass() : $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if (!is_string($body)) {
            return self::failure($app, 0, 'json');
        }
        $headers = Signer::headers($site, $secret, $route, $body, $app->clock()->now());
        $request = new HttpRequest('POST', Config::str($app, 'url') . $route, ['Content-Type' => 'application/json', 'Accept' => 'application/json'] + $headers, $body, 30.0);
        try {
            // restricted(): solo a direcciones públicas y sin seguir redirecciones.
            $response = $app->http()->send($request->restricted(self::MAX_RESPONSE));
        } catch (HttpException $e) {
            return self::failure($app, 0, 'no_response');
        }
        $json = json_decode($response->body, true);
        $json = is_array($json) ? $json : [];
        $reason = '';
        foreach (['motivo', 'error'] as $key) {
            if ($reason === '' && isset($json[$key]) && is_string($json[$key])) {
                $reason = mb_substr($json[$key], 0, 160, 'UTF-8');
            }
        }
        // 401 y 429 llegan sin firma: solo se anotan.
        if ($response->status === 401 || $response->status === 429) {
            return self::failure($app, $response->status, $reason !== '' ? $reason : 'http_' . $response->status);
        }
        $signed = Signer::valid(
            $secret,
            $site,
            $route,
            $response->body,
            (string) $response->header('x-seo-site'),
            (string) $response->header('x-seo-ts'),
            (string) $response->header('x-seo-nonce'),
            (string) $response->header('x-seo-sign'),
            $app->clock()->now()
        );
        if (!$signed || !isset($json['request_nonce']) || !is_string($json['request_nonce']) || !hash_equals($headers['X-Seo-Nonce'], $json['request_nonce'])) {
            return self::failure($app, $response->status, 'invalid_signature');
        }
        if ($response->status < 200 || $response->status >= 300 || empty($json['ok'])) {
            return self::failure($app, $response->status, $reason !== '' ? $reason : 'http_' . $response->status, $json);
        }
        Config::delete($app, 'last_error');

        return self::result(true, $response->status, $json, '');
    }

    /**
     * @param array<string,mixed> $data
     *
     * @return array{ok:bool,status:int,data:array<string,mixed>,error:string}
     */
    private static function failure(App $app, int $status, string $error, array $data = []): array
    {
        Config::set($app, 'last_error', ['code' => $error, 'status' => $status, 'at' => $app->clock()->now()]);

        return self::result(false, $status, $data, $error);
    }

    /**
     * @param array<string,mixed> $data
     *
     * @return array{ok:bool,status:int,data:array<string,mixed>,error:string}
     */
    private static function result(bool $ok, int $status, array $data, string $error): array
    {
        return ['ok' => $ok, 'status' => $status, 'data' => $data, 'error' => $error];
    }
}
