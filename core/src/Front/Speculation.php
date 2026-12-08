<?php
/**
 * AIFEC — la precarga de la página siguiente (Speculation Rules).
 *
 * Cuando el visitante señala un enlace de la tienda, el navegador descarga esa página antes del clic y, con «prerender»,
 * además la deja pintada: al pulsar aparece al momento. Los guiones que cuentan algo (consentimiento, medición, «seguir
 * comprando») esperan al evento «prerenderingchange», que llega cuando la página se abre de verdad.
 * En el servidor, una petición adelantada no apunta visitas, búsquedas, redirecciones ni páginas no encontradas.
 *
 * Quedan fuera las direcciones con parámetros, los ficheros y las que son de cada visitante o hacen algo al abrirse
 * (carrito, caja, cuenta, búsqueda, pedido, pago, panel…). Un enlace suelto, o un bloque entero, se excluye con el
 * atributo «data-af-no-prefetch».
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Front;

use Aifec\Kernel\App;
use Aifec\Kernel\Request;

final class Speculation
{
    /** Direcciones de la tienda que cada una puede cambiar en sus ajustes: ajuste => la de serie. */
    private const WORDS = [
        'urls.cart' => 'carrito',
        'urls.checkout' => 'finalizar-compra',
        'urls.account' => 'mi-cuenta',
        'urls.search' => 'buscar',
        'urls.order' => 'pedido',
        'urls.payment' => 'pago',
    ];

    /** Direcciones fijas que no se adelantan. */
    private const FIXED = [
        'admin', 'api', 'assets', 'cart', 'cesta', 'checkout', 'caja', 'descarga', 'factura', 'devolucion', 'valorar', 'cron',
        'ucp', 'acp', 'mcp', 'webmcp', 'asistente', 'formulario', 'bloque', 'demo-preview', '.well-known',
    ];

    private const FILES = 'pdf|zip|csv|xml|json|jsonl|tsv|txt|md|jpg|jpeg|png|webp|avif|gif|svg|ico|mp4|webm|docx|xlsx';

    private const LINKS = '[download], [target=_blank], [rel~=external], [rel~=nofollow], [data-af-no-prefetch], [data-af-no-prefetch] a';

    public static function enabled(App $app): bool
    {
        return $app->settings()->bool('cache.prefetch', true);
    }

    public static function prerender(App $app): bool
    {
        return $app->settings()->bool('cache.prerender', true);
    }

    /** ¿La pide el navegador por adelantado, sin que nadie haya abierto todavía la página? */
    public static function requested(Request $request): bool
    {
        return preg_match('/prefetch|prerender/i', (string) $request->header('sec-purpose', '')) === 1;
    }

    /** El texto exacto que va dentro de la etiqueta: la huella de la política de seguridad se calcula sobre él. */
    public static function rules(App $app): string
    {
        $base = $app->site()->basePath;
        $others = array_values(array_diff($app->languages(), [$app->defaultLang()]));
        $lead = $base . ($others !== [] ? '{/:lang(' . implode('|', $others) . ')}?' : '');

        $words = self::FIXED;
        foreach (self::WORDS as $key => $default) {
            $word = trim($app->settings()->str($key, $default), '/');
            $words[] = $word !== '' ? $word : $default;
        }
        // Dentro de un grupo el patrón solo admite ASCII: cada palabra va como la escribe el navegador en la dirección.
        $words = array_map(static function (string $word): string {
            return str_replace(['%2F', '.'], ['/', '\\.'], rawurlencode($word));
        }, array_values(array_unique($words)));
        $private = $lead . '/:page(' . implode('|', $words) . ')';

        $rule = [
            'source' => 'document',
            'where' => ['and' => [
                ['href_matches' => $base . '/*'],
                ['not' => ['href_matches' => [$base . '/*\\?(.+)', $private, $private . '/*', $base . '/*.:file(' . self::FILES . ')']]],
                ['not' => ['selector_matches' => self::LINKS]],
            ]],
            'eagerness' => 'moderate',
        ];
        // La descarga se pide aparte: es lo que queda cuando el navegador no pinta por adelantado (poca memoria, ahorro de datos).
        $rules = self::prerender($app) ? ['prerender' => [$rule], 'prefetch' => [$rule]] : ['prefetch' => [$rule]];

        return (string) json_encode($rules, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    }

    /** La etiqueta para el <head>, o '' si la tienda la tiene apagada. */
    public static function tag(App $app): string
    {
        return self::enabled($app) ? '<script type="speculationrules">' . self::rules($app) . "</script>\n" : '';
    }
}
