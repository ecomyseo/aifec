<?php
/**
 * AIFEC — SEO IA Connect: firma HMAC-SHA256 de las peticiones, las respuestas y el aviso, igual que los demás conectores.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

final class Signer
{
    public const SKEW = 300;

    public static function sign(string $secret, string $method, string $route, string $ts, string $nonce, string $body): string
    {
        $base = strtoupper($method) . "\n" . $route . "\n" . $ts . "\n" . $nonce . "\n" . hash('sha256', $body);

        return hash_hmac('sha256', $base, $secret);
    }

    /** @return array<string,string> */
    public static function headers(int $site, string $secret, string $route, string $body, int $now): array
    {
        $ts = (string) $now;
        $nonce = bin2hex(random_bytes(16));

        return [
            'X-Seo-Site' => (string) $site,
            'X-Seo-Ts' => $ts,
            'X-Seo-Nonce' => $nonce,
            'X-Seo-Sign' => self::sign($secret, 'POST', $route, $ts, $nonce, $body),
        ];
    }

    public static function valid(string $secret, int $expectedSite, string $route, string $body, string $site, string $ts, string $nonce, string $signature, int $now): bool
    {
        if ($secret === '' || !ctype_digit($ts) || abs($now - (int) $ts) > self::SKEW) {
            return false;
        }
        if (preg_match('/^[a-f0-9]{16,64}$/D', $nonce) !== 1 || preg_match('/^[a-f0-9]{64}$/D', $signature) !== 1) {
            return false;
        }
        if ($expectedSite <= 0 || (int) $site !== $expectedSite) {
            return false;
        }

        return hash_equals(self::sign($secret, 'POST', $route, $ts, $nonce, $body), $signature);
    }
}
