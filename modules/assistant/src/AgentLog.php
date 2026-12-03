<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Assistant;

use Aifec\Kernel\App;

/**
 * El apunte de cada llamada de un programa que compra (MCP, API, enlaces y buscador en texto), para el panel «Agent purchases».
 * No guarda la dirección IP, el navegador ni lo que se pidió: la puerta, la herramienta, si salió bien, el motivo del fallo sin
 * correos, números ni direcciones, la familia del programa, si traía clave y un resumen irreversible de su carrito o sesión.
 * Un fallo al apuntar nunca estropea la llamada.
 */
final class AgentLog
{
    /** Días que se guardan los apuntes. */
    public const KEEP_DAYS = 90;

    /** La tabla. */
    public const TABLE = 'assistant_agent_calls';

    /** Atributo de la petición con el recorrido (lo pone quien tiene una sesión propia, como el MCP). */
    private const FLOW = 'agent.flow';

    /**
     * @param string|null $error motivo del fallo, o null si salió bien
     * @param string      $order número del pedido que ha hecho esta llamada
     */
    public static function record(App $app, string $door, string $tool, ?string $error, string $order = ''): void
    {
        try {
            if (!$app->modules()->isLoaded('assistant')) {
                return;
            }
            $request = $app->request();
            $app->db()->insert(self::TABLE, [
                'created_at' => $app->clock()->sql(),
                'door' => substr($door, 0, 8),
                'tool' => substr($tool, 0, 40),
                'ok' => $error === null ? 1 : 0,
                'error' => $error === null ? null : self::mask($error),
                'agent' => self::agent((string) $request->header('user-agent', '')),
                'keyed' => is_array($request->attr('api.key')) ? 1 : 0,
                'flow' => self::flow($app),
                'order_number' => $order === '' ? null : substr($order, 0, 32),
            ]);
        } catch (\Throwable $e) {
            $app->log()->exception($e, 'agent.log');
        }
    }

    /**
     * El motivo del fallo que dice la respuesta de una herramienta, o null si ha hecho lo suyo. Una revisión a la que le faltan
     * datos no es una revisión: la persona no ha visto el total ni le ha llegado el código.
     *
     * @param array<string,mixed> $result
     */
    public static function outcome(string $tool, array $result): ?string
    {
        if (isset($result['error']) && is_string($result['error'])) {
            return $result['error'];
        }
        if ($tool === 'checkout_review' && isset($result['ready']) && !$result['ready']) {
            $missing = isset($result['missing']) && is_array($result['missing']) ? array_filter($result['missing'], 'is_string') : [];

            return 'The review is not complete' . ($missing === [] ? '' : ': ' . implode(', ', $missing));
        }

        return null;
    }

    /** El recorrido de esta petición es el de esta sesión propia ('' = ninguna). */
    public static function session(App $app, string $id): void
    {
        $app->request()->setAttr(self::FLOW, $id === '' ? '' : self::digest('s:' . $id));
    }

    /** La puerta por la que ha entrado la petición, según su ruta. */
    public static function door(App $app): string
    {
        $route = (string) $app->request()->attr('route', '');
        if (strpos($route, 'api.go.') === 0 || strpos($route, 'api.links.') === 0) {
            return 'links';
        }

        return strpos($route, 'api.') === 0 ? 'api' : 'mcp';
    }

    /** La familia del programa, por cómo se presenta. Lo que dice de sí mismo no se guarda. */
    public static function agent(string $userAgent): string
    {
        $ua = strtolower($userAgent);
        if ($ua === '') {
            return 'unknown';
        }
        foreach ([
            'chatgpt' => ['chatgpt', 'gptbot', 'oai-searchbot', 'openai'],
            'claude' => ['claude', 'anthropic'],
            'gemini' => ['gemini', 'google-extended', 'googleagent', 'googleother', 'google-'],
            'perplexity' => ['perplexity'],
            'copilot' => ['copilot', 'bingbot', 'bingpreview'],
            'script' => ['curl', 'wget', 'python', 'node', 'axios', 'undici', 'go-http', 'okhttp', 'java/', 'php', 'guzzle', 'postman'],
            'browser' => ['mozilla'],
        ] as $family => $marks) {
            foreach ($marks as $mark) {
                if (strpos($ua, $mark) !== false) {
                    return $family;
                }
            }
        }

        return 'other';
    }

    /** El motivo de un fallo sin lo que pueda señalar a alguien o abrir su carrito: correos, direcciones, fichas y números largos. */
    public static function mask(string $error): string
    {
        $text = (string) preg_replace('#https?://\S+#i', '[url]', $error);
        $text = (string) preg_replace('/[^\s@<>«»"\']+@[^\s@<>«»"\']+/u', '[email]', $text);
        $text = (string) preg_replace('/[a-f0-9]{24,}/i', '[token]', $text);
        $text = (string) preg_replace('/\+?\d[\d .-]{4,}\d/', '[number]', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr($text, 0, 190, 'UTF-8');
    }

    /** Borra los apuntes viejos. Devuelve cuántos. */
    public static function purge(App $app): int
    {
        $limit = $app->clock()->sql($app->clock()->now() - self::KEEP_DAYS * 86400);

        return $app->db()->run('DELETE FROM {' . self::TABLE . '} WHERE created_at < ?', [$limit]);
    }

    private static function flow(App $app): string
    {
        $session = $app->request()->attr(self::FLOW);
        if (is_string($session)) {
            return $session;
        }
        $cookies = $app->request()->cookies;
        $name = $app->cookieName('k');
        $cart = isset($cookies[$name]) && is_string($cookies[$name]) ? $cookies[$name] : '';

        return $cart === '' ? '' : self::digest('c:' . $cart);
    }

    private static function digest(string $value): string
    {
        return substr(hash('sha256', 'agent-flow:' . $value), 0, 20);
    }
}
