<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Cli\Console;
use Aifec\Kernel\App;
use Aifec\Modules\Seo\IndexNow;

return [
    'seo:indexnow' => ['help' => 'Tells Bing and the other IndexNow search engines about the product pages: seo:indexnow [--recent] [--dry-run] (--recent: only the ones changed in the last 24 hours)', 'run' => static function (App $app, array $args, Console $io): int {
        $dry = !empty($args['dry-run']) || in_array('--dry-run', $args, true);
        if (!empty($args['recent']) || in_array('--recent', $args, true)) {
            // A mano no hace falta el ajuste diario (quien lo lanza lo está pidiendo), pero la tienda cerrada sí manda.
            if (!$dry) {
                try {
                    $io->line(IndexNow::sendRecent($app));
                } catch (\RuntimeException $e) {
                    $io->error($e->getMessage());

                    return 1;
                }

                return 0;
            }
            if (IndexNow::productsClosed($app)) {
                $io->line('The product pages are closed to search engines: nothing would be sent.');

                return 0;
            }
            $urls = IndexNow::recentUrls($app);
            $io->line($urls === []
                ? 'No product pages changed in the last 24 hours: nothing would be sent.'
                : count($urls) . ' product addresses changed in the last 24 hours would be sent. Most recent: ' . $urls[0]);

            return 0;
        }
        $urls = IndexNow::productUrls($app);
        if ($urls === []) {
            $io->error('There are no product pages in the sitemap.');

            return 1;
        }
        if ($dry) {
            $io->line(count($urls) . ' product addresses would be sent, with the key at ' . IndexNow::keyLocation($app) . '. First: ' . $urls[0]);

            return 0;
        }
        $result = IndexNow::submit($app, $urls);
        $ok = IndexNow::received($result['status']);
        $line = 'IndexNow: ' . $result['count'] . ' addresses sent, answer ' . $result['status'] . ($ok ? ' (received)' : '');
        if ($ok) {
            $io->line($line);

            return 0;
        }
        $io->error($line);

        return 1;
    }],
];
