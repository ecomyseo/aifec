<?php
/**
 * AIFEC — GM Google Merchant Center en la consola.
 *
 *   php aifec merchant:map [--again]
 *   php aifec merchant:report
 *   php aifec merchant:set <categoría> <categoría de Google|0> [--exclude]
 *   php aifec merchant:feed
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Cli\Console;
use Aifec\Kernel\App;
use Aifec\Modules\Semantic\Feeds;
use Gm\Merchant\Categories;
use Gm\Merchant\Plugin;
use Gm\Merchant\Taxonomy;

return [
    'merchant:map' => ['help' => 'Links the categories with the Google product taxonomy: merchant:map [--again]', 'run' => static function (App $app, array $args, Console $io): int {
        $io->line(Plugin::associate($app, !empty($args['again'])));

        return 0;
    }],
    'merchant:report' => ['help' => 'Lists the categories with products and their Google category', 'run' => static function (App $app, array $args, Console $io): int {
        $mapping = Plugin::mapping($app);
        foreach (Categories::used($app, $mapping) as $id => $category) {
            $google = $mapping->google($id);
            $state = $mapping->excluded($id) ? 'LEFT OUT' : ($google > 0 ? $google . ' - ' . Taxonomy::path($google) : '(none)');
            $io->line($id . ' | ' . $category['path'] . ' [' . $category['products'] . '] => ' . $state . ' {' . ($mapping->rows()[$id]['source'] ?? '') . '}');
        }

        return 0;
    }],
    'merchant:set' => ['help' => 'Sets the Google category of a category by hand: merchant:set <category> <google|0> [--exclude]', 'run' => static function (App $app, array $args, Console $io): int {
        $mapping = Plugin::mapping($app);
        $category = isset($args[0]) ? (int) $args[0] : 0;
        $google = isset($args[1]) ? (int) $args[1] : -1;
        if ($mapping->chain($category) === [] || ($google !== 0 && !Taxonomy::has($google))) {
            $io->error('Usage: merchant:set <category> <google|0> [--exclude]');

            return 2;
        }
        $mapping->save($category, $google, !empty($args['exclude']), 'manual');
        Plugin::rebuild($app);
        $io->line('Saved');

        return 0;
    }],
    'merchant:feed' => ['help' => 'Builds the product feeds now', 'run' => static function (App $app, array $args, Console $io): int {
        $counts = Feeds::generate($app->service('semantic'));
        foreach ($counts as $key => $count) {
            $io->line($key . ': ' . $count);
        }

        return $counts !== [] ? 0 : 1;
    }],
];
