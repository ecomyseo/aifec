<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Catalog;

use Aifec\Http\HttpException;
use Aifec\Http\HttpRequest;
use Aifec\Kernel\App;

/**
 * Vuelve a calentar la caché tras guardar productos: pide a la propia tienda la portada y las páginas de lo guardado, para
 * que el primer visitante no pague la regeneración.
 *
 * Nunca retrasa a quien guarda: solo se hace con PHP-FPM, después de entregarle la respuesta. Como mucho MAX_URLS
 * direcciones de la propia tienda (la «url» del sitio, nunca la cabecera Host) y un solo calentado a la vez, así no ocupa
 * más que dos procesos de PHP. Si algo falla se deja: la página se regenera con la primera visita, como siempre.
 */
final class Warmup
{
    public const MAX_PRODUCTS = 2;

    public const MAX_URLS = 5;

    private const TIMEOUT = 8.0;

    /** @var array<int,array{app:App,ids:array<int,int>}> lo apuntado en esta petición, por aplicación */
    private static $pending = [];

    /** @var bool */
    private static $registered = false;

    /**
     * Apunta los productos guardados para calentar al acabar la petición.
     *
     * @param int[] $ids
     */
    public static function queue(App $app, array $ids): void
    {
        $key = spl_object_id($app);
        if (!isset(self::$pending[$key])) {
            self::$pending[$key] = ['app' => $app, 'ids' => []];
        }
        foreach ($ids as $id) {
            self::$pending[$key]['ids'][(int) $id] = (int) $id;
        }
        if (!self::$registered && function_exists('fastcgi_finish_request')) {
            self::$registered = true;
            register_shutdown_function([self::class, 'flush']);
        }
    }

    /**
     * Lo apuntado y aún sin calentar.
     *
     * @return int[]
     */
    public static function pending(App $app): array
    {
        $key = spl_object_id($app);

        return isset(self::$pending[$key]) ? array_values(self::$pending[$key]['ids']) : [];
    }

    public static function forget(): void
    {
        self::$pending = [];
    }

    /** Al acabar la petición: entrega la respuesta y calienta. */
    public static function flush(): void
    {
        $jobs = self::$pending;
        self::$pending = [];
        if ($jobs === []) {
            return;
        }
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        foreach ($jobs as $job) {
            try {
                self::run($job['app'], array_values($job['ids']));
            } catch (\Throwable $e) {
                $job['app']->log()->exception($e, 'catalog.warmup');
            }
        }
    }

    /**
     * @param int[] $ids
     *
     * @return string[] las direcciones pedidas
     */
    public static function run(App $app, array $ids): array
    {
        $dir = $app->cache()->dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return [];
        }
        $lock = @fopen($dir . '/warmup.lock', 'c');
        if ($lock === false) {
            return [];
        }
        $done = [];
        try {
            // Si ya hay otro calentando, no se espera.
            if (flock($lock, LOCK_EX | LOCK_NB)) {
                foreach (self::urls($app, $ids) as $url) {
                    try {
                        $app->http()->send(new HttpRequest('GET', $url, ['Accept' => 'text/html'], null, self::TIMEOUT));
                    } catch (HttpException $e) {
                        break;
                    }
                    $done[] = $url;
                }
                flock($lock, LOCK_UN);
            }
        } finally {
            fclose($lock);
        }

        return $done;
    }

    /**
     * La portada, las fichas de los primeros productos guardados que se ven y sus categorías principales.
     *
     * @param int[] $ids
     *
     * @return string[]
     */
    private static function urls(App $app, array $ids): array
    {
        // Sin la «url» del sitio, las direcciones saldrían de la cabecera Host: entonces no se pide nada.
        if ((string) parse_url((string) $app->site()->get('url', ''), PHP_URL_HOST) === '') {
            return [];
        }
        $lang = $app->defaultLang();
        $urls = [$app->url()->abs('/', [], $lang)];
        if ($ids !== [] && $app->has('catalog')) {
            $categories = [];
            foreach ($app->service('catalog')->products(array_slice($ids, 0, self::MAX_PRODUCTS), $lang) as $product) {
                $urls[] = (string) $product['url_abs'];
                if (isset($product['main_category']['id'])) {
                    $categories[] = $app->url()->entityAbs('category', (int) $product['main_category']['id'], $lang);
                }
            }
            $urls = array_merge($urls, $categories);
        }

        return array_slice(array_values(array_unique($urls)), 0, self::MAX_URLS);
    }
}
