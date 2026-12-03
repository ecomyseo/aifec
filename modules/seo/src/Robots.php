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

use Aifec\Kernel\App;
use Aifec\Kernel\VisitLog;

/**
 * El contenido de /robots.txt. Siempre cierra el panel, el carrito, la caja, la cuenta, el buscador y los parámetros de filtro;
 * y deja que el comerciante decida, por familia de robots, quién entra:
 *
 *   search     buscadores (Googlebot, Bingbot…)
 *   assistant  robots que leen una página para contestar a una persona (ChatGPT-User, Claude-User, PerplexityBot…)
 *   training   robots que recogen páginas para entrenar modelos (GPTBot, ClaudeBot, CCBot…)
 *
 * Los nombres de agente salen de VisitLog::BOTS, la misma lista con la que el sitio cuenta las visitas de robots.
 */
final class Robots
{
    /** Familias de robots, en el orden en que salen en el fichero. */
    public const FAMILIES = ['search', 'assistant', 'training'];

    /** Clase de VisitLog::BOTS => familia. Las clases «seo» y «other» no tienen familia: les vale la regla general. */
    private const FAMILY_OF = ['search' => 'search', 'ai_search' => 'assistant', 'ai_user' => 'assistant', 'ai_training' => 'training'];

    /** Parámetros de ordenación y de filtro del catálogo y del buscador. */
    private const FILTER_PARAMS = ['sort', 'min', 'max', 'stock', 'sale', 'q'];

    /** Líneas que se aceptan en el texto libre. */
    private const EXTRA_MAX_LINES = 100;

    /**
     * Señales de robots.txt que no son un rastreador con visitas propias (nunca salen en el registro de visitas), pero que el
     * comerciante gobierna con la familia «entrenamiento»: Google-Extended (Gemini) y Applebot-Extended.
     */
    private const TRAINING_TOKENS = ['Google-Extended', 'Applebot-Extended'];

    /**
     * Los agentes de cada familia: familia => lista de nombres tal como van en «User-agent».
     *
     * @return array<string,string[]>
     */
    public static function agents(): array
    {
        $agents = ['search' => [], 'assistant' => [], 'training' => []];
        foreach (VisitLog::BOTS as $token => $info) {
            if (isset(self::FAMILY_OF[$info[2]])) {
                $agents[self::FAMILY_OF[$info[2]]][] = (string) $token;
            }
        }

        return $agents;
    }

    /**
     * Los lectores que abren una página porque una persona se lo acaba de pedir a su asistente (clase «ai_user» de
     * VisitLog::BOTS). No recorren el sitio ni lo indexan: por eso entran también en una tienda cerrada a los buscadores.
     *
     * @return string[]
     */
    public static function personReaders(): array
    {
        $agents = [];
        foreach (VisitLog::BOTS as $token => $info) {
            if ($info[2] === 'ai_user') {
                $agents[] = (string) $token;
            }
        }

        return $agents;
    }

    /**
     * Los rastreadores que no compran para nadie: los de entrenamiento (con sus nombres de robots.txt) y los de posicionamiento
     * (clase «seo» de VisitLog::BOTS). A estos se les cierran las direcciones que crean carritos.
     *
     * @return string[]
     */
    public static function seoCrawlers(): array
    {
        $agents = [];
        foreach (VisitLog::BOTS as $token => $info) {
            if ($info[2] === 'seo') {
                $agents[] = (string) $token;
            }
        }

        return $agents;
    }

    /** Los nombres de robot que el texto libre del comerciante trae en un «User-agent», en minúsculas. */
    private static function namedAgents(string $extra): array
    {
        preg_match_all('/^User-agent: (\S+)$/mi', $extra, $m);

        return array_map('strtolower', $m[1]);
    }

    /**
     * Las reglas que el texto libre del comerciante dedica a «*» (también las que escribe sin «User-agent»). Un robot con grupo
     * propio no lee el de «*», así que hay que repetírselas.
     *
     * @return string[]
     */
    private static function generalRules(string $extra): array
    {
        $rules = [];
        $general = false;
        $naming = false;
        foreach (explode("\n", $extra) as $line) {
            if (preg_match('/^User-agent: (\S+)$/', $line, $m) === 1) {
                // Varios «User-agent» seguidos comparten grupo.
                $general = ($naming && $general) || $m[1] === '*';
                $naming = true;
            } elseif (preg_match('/^(Allow|Disallow|Crawl-delay):/', $line) === 1) {
                $naming = false;
                if ($general) {
                    $rules[] = $line;
                }
            }
        }

        return $rules;
    }

    /**
     * ¿Qué familias están bloqueadas? Una familia se bloquea si «seo.bots» (familia => allow|disallow) o su propio ajuste
     * «seo.bots.<familia>» dicen «disallow». Por defecto no se bloquea ninguna.
     *
     * @return array<string,bool> familia => bloqueada
     */
    public static function blocked(App $app): array
    {
        $settings = $app->settings();
        $map = $settings->arr('seo.bots');
        $blocked = [];
        foreach (self::FAMILIES as $family) {
            $byMap = isset($map[$family]) && is_string($map[$family]) && strtolower(trim($map[$family])) === 'disallow';
            $byField = strtolower(trim($settings->str('seo.bots.' . $family, 'allow'))) === 'disallow';
            $blocked[$family] = $byMap || $byField;
        }

        return $blocked;
    }

    /**
     * Lo que no se debe rastrear: panel, carrito, caja, cuenta, búsqueda (en todos los idiomas) y los parámetros de filtro.
     *
     * @return string[]
     */
    public static function disallowed(App $app): array
    {
        $settings = $app->settings();
        $url = $app->url();
        $words = [];
        foreach (['urls.cart' => 'carrito', 'urls.checkout' => 'finalizar-compra', 'urls.account' => 'mi-cuenta', 'urls.search' => 'buscar'] as $key => $default) {
            $word = trim($settings->str($key, $default), '/');
            $words[] = $word !== '' ? $word : $default;
        }
        // El panel va con su dirección de serie, nunca con la que la tienda haya escondido: robots.txt lo lee cualquiera.
        $paths = [$app->site()->basePath . '/admin'];
        foreach ($words as $word) {
            foreach ($app->languages() as $lang) {
                $paths[] = $url->to('/' . $word, [], $lang);
            }
        }
        foreach (self::FILTER_PARAMS as $param) {
            $paths[] = '/*?' . $param . '=';
            $paths[] = '/*&' . $param . '=';
        }
        foreach (['?', '&'] as $join) {
            $paths[] = '/*' . $join . 'f[';
            $paths[] = '/*' . $join . 'f%5B';
        }

        return array_values(array_unique($paths));
    }

    /**
     * Los robots que pueden leer la tienda oculta, del ajuste «seo.noindex_allow» (separados por comas).
     *
     * @return string[]
     */
    public static function hiddenAllowed(App $app): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', $app->settings()->str('seo.noindex_allow', '')) ?: [] as $agent) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,59}$/D', $agent) === 1) {
                $out[] = $agent;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Las rutas de los protocolos de compra y lectura para agentes (UCP, ACP, MCP, la API, la compra con enlaces y los ficheros
     * de descubrimiento). Un lector que obedece robots.txt las tiene que poder abrir aunque otra regla del grupo cierre «?q=»:
     * en RFC 9309 gana la regla más larga y, a igual longitud, la que permite, así que cada «Allow» va con su prefijo completo.
     * Solo salen las de los módulos que están cargados y encendidos.
     *
     * @return string[] líneas «Allow: …» sin salto de línea
     */
    public static function protocolAllow(App $app): array
    {
        $settings = $app->settings();
        $url = $app->url();
        $paths = [];
        // UCP y ACP vienen apagados de serie: solo se anuncian las rutas del que está encendido.
        if ($app->modules()->isLoaded('agentic')) {
            if ($settings->bool('agentic.ucp_enabled', false)) {
                array_push($paths, '/.well-known/', '/ucp/');
            }
            if ($settings->bool('agentic.acp_enabled', false)) {
                array_push($paths, '/.well-known/', '/acp/', '/checkout_sessions');
            }
        }
        if ($app->modules()->isLoaded('api') && $settings->bool('api.enabled', true)) {
            $paths[] = '/.well-known/';
            $paths[] = '/api/v1/';
            if ($settings->bool('api.links', true)) {
                $paths[] = '/buy-with-links';
            }
        }
        if ($app->modules()->isLoaded('mcp') && $settings->bool('mcp.enabled', true)) {
            $paths[] = '/.well-known/';
            $paths[] = '/mcp';
        }
        $out = [];
        foreach (array_values(array_unique($paths)) as $path) {
            $out[] = 'Allow: ' . $url->plain($path);
        }

        return $out;
    }

    /**
     * La señal «Content-Signal» (contentsignals.org) con lo que el comerciante tiene decidido en los ajustes de robots:
     * search = buscadores, ai-input = asistentes que leen una página para contestar, ai-train = entrenamiento de modelos.
     */
    public static function contentSignal(App $app): string
    {
        $blocked = self::blocked($app);

        return 'Content-Signal: search=' . ($blocked['search'] ? 'no' : 'yes') . ', ai-input=' . ($blocked['assistant'] ? 'no' : 'yes') . ', ai-train=' . ($blocked['training'] ? 'no' : 'yes');
    }

    /**
     * El enlace que abre en la caja el carrito que preparó un asistente (/carrito/retomar/…) sí lo puede abrir el lector de un
     * asistente: lo comprueba antes de dárselo a la persona, y con «Disallow: /carrito» ChatGPT concluía que la tienda no le
     * dejaba entrar y abandonaba la compra (16/11/2026). Esa dirección, abierta por un lector, solo contesta que es para la persona.
     */
    private static function resumeAllow(App $app): string
    {
        if (!$app->modules()->isLoaded('api') || !$app->settings()->bool('api.enabled', true)) {
            return '';
        }
        $word = trim($app->settings()->str('urls.cart', 'carrito'), '/');

        // Y lo que la guía de compra con enlaces les manda abrir: el buscador de la API y la compra misma, que llevan «?q=» o
        // «?text=» y caían en los «Disallow: /*?q=» del grupo (16/11/2026: Claude decía que /api/v1/search estaba bloqueado).
        return 'Allow: ' . $app->url()->plain('/' . ($word !== '' ? $word : 'carrito') . '/retomar/') . "\n"
            . 'Allow: ' . $app->url()->plain('/api/v1/search') . "\n"
            . ($app->settings()->bool('api.links', true) ? 'Allow: ' . $app->url()->plain('/buy-with-links') . "\n" : '');
    }

    /** El fichero entero. Con el sitio cerrado a los buscadores solo dice que no entre nadie. */
    public static function build(App $app): string
    {
        $settings = $app->settings();
        if ($app->site()->isDemo() || $settings->bool('seo.noindex_site', false)) {
            // Cerrado a los buscadores, pero no a un asistente que compra para una persona: su lector de páginas obedece este
            // fichero, y sin esta línea no puede abrir la compra con enlaces. Esa página no se indexa (X-Robots-Tag: noindex).
            $links = $app->modules()->isLoaded('api') && $settings->bool('api.enabled', true) && $settings->bool('api.links', true);
            // Con «seo.index_products» (nunca en una demo), las fichas de producto, lo que las pinta y su mapa sí se
            // pueden rastrear: el resto sigue cerrado (17/11/2026, para que Gemini encuentre los productos).
            $products = !$app->site()->isDemo() && $settings->bool('seo.index_products', false) && $app->modules()->isLoaded('catalog');
            $open = '';
            if ($products) {
                $prefix = trim($settings->str('urls.product', 'producto'), '/');
                foreach ([$prefix !== '' ? $prefix : 'producto', 'assets'] as $dir) {
                    $open .= 'Allow: ' . $app->url()->plain('/' . $dir . '/') . "\n";
                }
                // Y la ficha en los otros idiomas («/en/producto/…»).
                $open .= 'Allow: /*/' . ($prefix !== '' ? $prefix : 'producto') . "/\n";
                $open .= 'Allow: ' . $app->url()->plain('/sitemap-products-') . "\n";
            }
            // Y el servidor MCP con su ficha: los clientes y catálogos de MCP los buscan aunque la tienda esté cerrada a los
            // buscadores (17/11/2026). Son JSON y la página de /mcp lleva «noindex».
            $mcp = $app->modules()->isLoaded('mcp') && $settings->bool('mcp.enabled', true) ? "Allow: /mcp\nAllow: /.well-known/\n" : '';
            // Y la clave de IndexNow, que los buscadores comprueban antes de aceptar un aviso.
            $mcp .= IndexNow::key($app) !== '' ? "Allow: /indexnow.txt\n" : '';
            $out = "User-agent: *\n" . ($links ? "Allow: /buy-with-links\nAllow: /*buy-with-links\n" : '') . $mcp . $open . "Disallow: /\n";
            if ($products) {
                $parts = max(1, (new Sitemap($app))->parts('products'));
                for ($n = 1; $n <= $parts; $n++) {
                    $out .= 'Sitemap: ' . $app->url()->abs('/sitemap-products-' . $n . '.xml', [], '') . "\n";
                }
            }
            // Y tampoco está cerrado a quien lee UNA página para una persona en ese momento (ChatGPT-User, Claude-User…): no es
            // un buscador, no indexa nada, y las páginas van con «noindex». Sin este grupo el lector de Claude, que obedece este
            // fichero, no podía leer ni la portada ni una ficha de una tienda en pruebas y contestaba «la tienda me bloquea»
            // (16/11/2026). Se cierra, como en una tienda abierta, bloqueando a los asistentes en los ajustes.
            // Y los robots que la tienda deja pasar aunque esté oculta (seo.noindex_allow): el buscador de ChatGPT, sin el que su
            // herramienta web no abría la tienda (16/11/2026: abría gmartos.es y de la tienda de pruebas no pedía ni una página).
            $readers = array_values(array_unique(array_merge(self::personReaders(), self::hiddenAllowed($app))));
            if ($readers !== [] && !self::blocked($app)['assistant']) {
                $out .= "\n# Assistants reading one page for a person, right now: allowed (nothing is indexed)\n";
                foreach ($readers as $agent) {
                    $out .= 'User-agent: ' . $agent . "\n";
                }
                $out .= "Allow: /\n" . self::resumeAllow($app);
                foreach (self::disallowed($app) as $path) {
                    $out .= 'Disallow: ' . $path . "\n";
                }
            }

            return $out;
        }
        $lines = [];
        $rules = [];
        foreach (self::disallowed($app) as $path) {
            $rules[] = 'Disallow: ' . $path;
        }

        $lines[] = 'User-agent: *';
        $lines[] = self::contentSignal($app);
        $protocolAllow = self::protocolAllow($app);
        foreach ($protocolAllow as $allowLine) {
            $lines[] = $allowLine;
        }
        foreach ($rules as $rule) {
            $lines[] = $rule;
        }

        $blocked = self::blocked($app);
        $agents = self::agents();
        // Las direcciones que crean un carrito. La guía («/buy-with-links», sin barra) sigue abierta: gana la regla más larga.
        $cartLinks = in_array('Allow: ' . $app->url()->plain('/buy-with-links'), $protocolAllow, true)
            ? 'Disallow: ' . $app->url()->plain('/buy-with-links/') : '';
        $names = ['search' => 'Search engines', 'assistant' => 'AI assistants', 'training' => 'AI training'];
        foreach (self::FAMILIES as $family) {
            if ($agents[$family] === [] && $family !== 'training') {
                continue;
            }
            $lines[] = '';
            $lines[] = '# ' . $names[$family] . ': ' . ($blocked[$family] ? 'blocked' : 'allowed');
            $listed = $agents[$family];
            if ($family === 'training') {
                $listed = array_values(array_unique(array_merge($listed, self::TRAINING_TOKENS)));
            }
            foreach ($listed as $agent) {
                $lines[] = 'User-agent: ' . $agent;
            }
            if ($blocked[$family]) {
                $lines[] = 'Disallow: /';
            } else {
                $lines[] = 'Allow: /';
                foreach ($protocolAllow as $allowLine) {
                    $lines[] = $allowLine;
                }
                if ($family === 'assistant' && self::resumeAllow($app) !== '') {
                    $lines[] = trim(self::resumeAllow($app));
                }
                if ($family === 'training' && $cartLinks !== '') {
                    $lines[] = $cartLinks;
                }
                foreach ($rules as $rule) {
                    $lines[] = $rule;
                }
            }
        }

        $extra = self::sanitizeExtra($settings->str('seo.robots_extra'));
        // Los de posicionamiento necesitan grupo propio para cerrarles los carritos sin cerrárselos a un agente desconocido, que
        // cae en «*». El que el comerciante nombra en su texto libre se queda como lo ha dejado él.
        $seo = $cartLinks === '' ? [] : array_filter(self::seoCrawlers(), static function (string $agent) use ($extra): bool {
            return !in_array(strtolower($agent), self::namedAgents($extra), true);
        });
        if ($seo !== []) {
            $lines[] = '';
            $lines[] = '# SEO crawlers: no cart links';
            foreach ($seo as $agent) {
                $lines[] = 'User-agent: ' . $agent;
            }
            $lines = array_merge($lines, $protocolAllow, [$cartLinks], $rules, self::generalRules($extra));
        }
        if ($extra !== '') {
            $lines[] = '';
            $lines[] = '# Extra rules';
            $lines[] = $extra;
        }
        $lines[] = '';
        // Para los robots de IA, la guía en texto de la tienda. El mapa de las versiones «.md» no se anuncia aquí: sus direcciones
        // son «noindex» y un buscador gastaría en ellas el rastreo; los asistentes lo encuentran en llms.txt.
        $router = $app->router();
        if ($router->has('semantic.llms')) {
            $lines[] = '# Text (Markdown) version of every page: add .md to its address. Guide for AI assistants: ' . $app->url()->abs('/llms.txt', [], '');
        }
        $lines[] = 'Sitemap: ' . $app->url()->abs('/sitemap.xml', [], '');

        return implode("\n", $lines) . "\n";
    }

    /**
     * El texto libre del comerciante, solo con lo que un robots.txt admite: User-agent, Allow, Disallow, Crawl-delay,
     * Sitemap y comentarios. Lo demás se descarta, línea a línea. Si las reglas no abren con un User-agent, se les pone «*».
     */
    public static function sanitizeExtra(string $text): string
    {
        $kept = [];
        $needsAgent = true;
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $raw) {
            if (count($kept) >= self::EXTRA_MAX_LINES) {
                break;
            }
            $line = trim($raw);
            if ($line === '' || strlen($line) > 300 || preg_match('/[^\x20-\x7E\x{00A0}-\x{10FFFF}]/u', $line) === 1) {
                continue;
            }
            if ($line[0] === '#') {
                $kept[] = str_replace(['<', '>'], '', $line);
                continue;
            }
            if (preg_match('/^(user-agent|allow|disallow|crawl-delay|sitemap)\s*:\s*(.*)$/i', $line, $m) !== 1) {
                continue;
            }
            $directive = strtolower($m[1]);
            $value = trim($m[2]);
            if (strpbrk($value, '<>"\'`\\') !== false) {
                continue;
            }
            if ($directive === 'user-agent') {
                if (preg_match('/^(\*|[A-Za-z0-9._\-]{1,80})$/', $value) !== 1) {
                    continue;
                }
                $needsAgent = false;
                $kept[] = 'User-agent: ' . $value;
            } elseif ($directive === 'crawl-delay') {
                if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) !== 1) {
                    continue;
                }
                $kept[] = ($needsAgent ? "User-agent: *\n" : '') . 'Crawl-delay: ' . $value;
                $needsAgent = false;
            } elseif ($directive === 'sitemap') {
                if (preg_match('#^https?://[^\s]{4,250}$#i', $value) !== 1) {
                    continue;
                }
                $kept[] = 'Sitemap: ' . $value;
            } else {
                // Allow y Disallow: vacío, o una ruta que empieza por «/» o «*».
                if ($value !== '' && preg_match('#^[/*][^\s]{0,250}$#', $value) !== 1) {
                    continue;
                }
                $kept[] = ($needsAgent ? "User-agent: *\n" : '') . ($directive === 'allow' ? 'Allow: ' : 'Disallow: ') . $value;
                $needsAgent = false;
            }
        }

        return implode("\n", $kept);
    }
}
