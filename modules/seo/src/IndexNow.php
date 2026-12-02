<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Seo;

use Aifec\Http\HttpRequest;
use Aifec\Kernel\App;

/**
 * IndexNow: avisar a Bing (y al resto de buscadores del protocolo) de las fichas de producto, en vez de esperar a que las
 * descubran. ChatGPT se apoya en parte en el índice de Bing para buscar; sin esto contestaba «Cache miss» con la tienda
 * recién abierta (17/11/2026). La clave se publica en /indexnow.txt, en la raíz, para que valga para todas las direcciones.
 */
final class IndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';

    /** Lo más que admite el protocolo en un envío. */
    public const MAX_URLS = 10000;

    /** El aviso diario nunca mira más atrás, aunque la tarea se haya saltado días o haya fallado. */
    public const RECENT_SECONDS = 86400;

    /** La clave de la tienda, o '' si no hay; con $create, se crea y se guarda si falta. */
    public static function key(App $app, bool $create = false): string
    {
        $key = trim($app->settings()->str('seo.indexnow_key', ''));
        if ($key === '' && $create) {
            $key = bin2hex(random_bytes(16));
            $app->settings()->set('seo.indexnow_key', $key);
        }

        return preg_match('/^[a-zA-Z0-9-]{8,128}$/', $key) === 1 ? $key : '';
    }

    /** Dónde se publica la clave. */
    public static function keyLocation(App $app): string
    {
        return $app->url()->abs('/indexnow.txt', [], '');
    }

    /**
     * Las direcciones de las fichas de producto, en todos los idiomas: las mismas del mapa del sitio de productos.
     *
     * @return string[]
     */
    public static function productUrls(App $app): array
    {
        $sitemap = new Sitemap($app);
        $urls = [];
        for ($n = 1, $parts = $sitemap->parts('products'); $n <= $parts; $n++) {
            $xml = (string) $sitemap->part('products', $n);
            if (preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m) > 0) {
                foreach ($m[1] as $loc) {
                    $urls[] = html_entity_decode($loc, ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
            }
            if (preg_match_all('#hreflang="[^"]*" href="([^"]+)"#', $xml, $m) > 0) {
                foreach ($m[1] as $loc) {
                    $urls[] = html_entity_decode($loc, ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
            }
        }

        return array_slice(array_values(array_unique($urls)), 0, self::MAX_URLS);
    }

    /**
     * Las direcciones de las fichas que han cambiado en las últimas 24 horas, las más recientes primero.
     *
     * @return string[]
     */
    public static function recentUrls(App $app): array
    {
        $since = $app->clock()->sql($app->clock()->now() - self::RECENT_SECONDS);

        return (new Sitemap($app))->productUrlsSince($since, self::MAX_URLS);
    }

    /** Si los buscadores no deben recibir ni las fichas: demostración, o tienda oculta sin las fichas abiertas. */
    public static function productsClosed(App $app): bool
    {
        if ($app->site()->isDemo()) {
            return true;
        }
        $settings = $app->settings();

        return $settings->bool('seo.noindex_site', false) && !$settings->bool('seo.index_products', false);
    }

    /** La tarea diaria «seo.indexnow»: solo con el ajuste «seo.indexnow_daily» encendido. */
    public static function task(App $app): ?string
    {
        return $app->settings()->bool('seo.indexnow_daily', false)
            ? self::sendRecent($app)
            : 'IndexNow: the daily notice is off, nothing sent.';
    }

    /**
     * Avisa de las fichas cambiadas en las últimas 24 horas y deja la respuesta en el registro. Si el buscador no la da por
     * recibida, lanza: la tarea queda como fallida con el código y no se reintenta.
     *
     * @throws \RuntimeException
     */
    public static function sendRecent(App $app): string
    {
        if (self::productsClosed($app)) {
            return 'IndexNow: the product pages are closed to search engines, nothing sent.';
        }
        $urls = self::recentUrls($app);
        if ($urls === []) {
            return 'IndexNow: no product pages changed in the last 24 hours, nothing sent.';
        }
        $result = self::submit($app, $urls);
        $received = self::received($result['status']);
        $line = 'IndexNow: ' . $result['count'] . ' addresses changed in the last 24 hours sent, answer ' . $result['status']
            . ($received ? ' (received)' : ' (not received)');
        $app->log()->info($line, ['sent' => $result['count'], 'status' => $result['status']]);
        if (!$received) {
            throw new \RuntimeException($line);
        }

        return $line;
    }

    /** Si el código de respuesta quiere decir «recibido». */
    public static function received(int $status): bool
    {
        return $status === 200 || $status === 202;
    }

    /**
     * Manda las direcciones. Devuelve el código de respuesta (200 o 202 = recibido) y cuántas se mandaron.
     *
     * @param string[] $urls
     *
     * @return array{status:int,count:int}
     */
    public static function submit(App $app, array $urls): array
    {
        $urls = array_slice(array_values(array_unique(array_filter($urls, 'is_string'))), 0, self::MAX_URLS);
        if ($urls === []) {
            return ['status' => 0, 'count' => 0];
        }
        $key = self::key($app, true);
        $host = (string) parse_url($app->url()->abs('/', [], ''), PHP_URL_HOST);
        $response = $app->http()->send(HttpRequest::postJson(self::ENDPOINT, [
            'host' => $host,
            'key' => $key,
            'keyLocation' => self::keyLocation($app),
            'urlList' => $urls,
        ], ['Content-Type' => 'application/json; charset=utf-8'], 30.0));

        return ['status' => (int) $response->status, 'count' => count($urls)];
    }
}
