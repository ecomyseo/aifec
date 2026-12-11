<?php
/**
 * AIFEC — SEO IA Connect: el «toque». La plataforma avisa con un POST firmado y vacío de que hay algo; no acepta ningún dato,
 * solo hace que la tienda vaya a preguntar.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;

final class Ping
{
    private const BRAKE = 30;

    /** @var App */
    private $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /** @param array<string,string> $params */
    public function handle(Request $request, array $params): Response
    {
        $app = $this->app;
        if (!Client::connected($app)) {
            return $this->answer('no', 404);
        }
        $now = $app->clock()->now();
        $nonce = (string) $request->header('x-seo-nonce');
        $url = Sync::pingUrl($app);
        $valid = $url !== '' && (string) $request->body === '' && Signer::valid(
            Client::secret($app),
            Config::int($app, 'site'),
            (string) parse_url($url, PHP_URL_PATH),
            '',
            (string) $request->header('x-seo-site'),
            (string) $request->header('x-seo-ts'),
            $nonce,
            (string) $request->header('x-seo-sign'),
            $now
        );
        if (!$valid) {
            return $this->answer('firma', 403);
        }
        $db = $app->db();
        $db->run("DELETE FROM {seo_ia_connect_nonces} WHERE nonce <> 'lock' AND created_at < ?", [$app->clock()->sql($now - 172800)]);
        if (!$db->insertIgnore('seo_ia_connect_nonces', ['nonce' => $nonce, 'created_at' => $app->clock()->sql()])) {
            return $this->answer('repetida', 409);
        }
        if ($now - Config::int($app, 'last_ping') < self::BRAKE) {
            return $this->answer('espera', 429);
        }
        Config::set($app, 'last_ping', $now);
        try {
            Sync::work($app, 20);
        } catch (\Throwable $e) {
            $app->log()->exception($e, 'seo-ia-connect ping');
        }

        return $this->answer('ok', 200);
    }

    private function answer(string $body, int $status): Response
    {
        $response = Response::text($body, $status);
        $response->headers['Cache-Control'] = 'no-store';

        return $response;
    }
}
