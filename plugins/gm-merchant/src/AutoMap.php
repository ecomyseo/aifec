<?php
/**
 * AIFEC — GM Google Merchant Center: la asociación automática. Con la IA de la tienda se hace en dos pasos (primero la rama
 * general y después la categoría exacta dentro de ella); sin IA, solo se asocia cuando el nombre coincide. Nunca toca lo
 * que haya puesto una persona.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Merchant;

use Aifec\Ai\Prompt;
use Aifec\Kernel\App;

final class AutoMap
{
    private const BATCH = 30;

    private const TASK = 'gm_merchant.map';

    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @param bool $again volver a asociar también las que ya tienen una asociación automática
     *
     * @return array{mapped:int,excluded:int,none:int,ai:bool,error:string}
     */
    public static function run(App $app, bool $again = false): array
    {
        $mapping = Plugin::mapping($app);
        $mapping->forget();
        $rows = $mapping->rows();
        $targets = [];
        foreach (Categories::used($app, $mapping) as $id => $category) {
            if (!isset($rows[$id]) || ($again && $rows[$id]['source'] !== 'manual')) {
                $targets[$id] = $category;
            }
        }
        $result = ['mapped' => 0, 'excluded' => 0, 'none' => 0, 'ai' => $app->has('ai') && $app->service('ai')->enabled(), 'error' => ''];
        foreach (array_chunk($targets, self::BATCH, true) as $batch) {
            try {
                $found = $result['ai'] ? self::ask($app, $batch) : self::byName($batch);
            } catch (\Throwable $e) {
                // Lo ya guardado se queda; el resto lo recoge la siguiente pasada.
                $result['error'] = $e->getMessage();
                $app->log()->warning('gm-merchant: ' . $e->getMessage());
                break;
            }
            foreach ($batch as $id => $category) {
                if (!isset($found[$id])) {
                    continue;
                }
                $google = $found[$id]['google'];
                $excluded = $found[$id]['excluded'];
                $source = $google > 0 || $excluded ? ($result['ai'] ? 'ai' : 'auto') : 'none';
                $mapping->save($id, $google, $excluded, $source);
                if ($excluded) {
                    ++$result['excluded'];
                } elseif ($google > 0) {
                    ++$result['mapped'];
                } else {
                    ++$result['none'];
                }
            }
        }

        return $result;
    }

    /**
     * @param array<int,array{id:int,path:string,name:string,products:int}> $batch
     *
     * @return array<int,array{google:int,excluded:bool}>
     */
    private static function byName(array $batch): array
    {
        $out = [];
        foreach ($batch as $id => $category) {
            $out[$id] = ['google' => Taxonomy::byName($category['name']), 'excluded' => false];
        }

        return $out;
    }

    /**
     * @param array<int,array{id:int,path:string,name:string,products:int}> $batch
     *
     * @return array<int,array{google:int,excluded:bool}>
     */
    private static function ask(App $app, array $batch): array
    {
        $shop = [];
        foreach ($batch as $id => $category) {
            $shop[$id] = ['category' => $id, 'path' => $category['path'], 'products' => Categories::samples($app, $id)];
        }
        $branches = self::call(
            $app,
            'You link the categories of an online shop with the Google product taxonomy. For every shop category choose the ONE taxonomy branch (from the list) where its products belong; judge by the sample product names more than by the category name. '
            . 'Answer branch 0 for catch-all categories (home, offers, news, brands, no category) or when the products are too mixed for any branch. '
            . 'Set excluded to true ONLY when the category sells services (work hours, support, consulting, installation) and not a product; software and digital downloads are products and are never excluded.',
            Taxonomy::branches(),
            array_values($shop),
            ['category' => ['type' => 'integer'], 'branch' => ['type' => 'integer'], 'excluded' => ['type' => 'boolean']]
        );
        $out = [];
        $groups = [];
        foreach ($branches as $answer) {
            $id = (int) ($answer['category'] ?? 0);
            if (!isset($shop[$id])) {
                continue;
            }
            $branch = (int) ($answer['branch'] ?? 0);
            $excluded = !empty($answer['excluded']);
            $out[$id] = ['google' => 0, 'excluded' => $excluded];
            if (!$excluded && Taxonomy::has($branch)) {
                $groups[Taxonomy::top($branch)][$id] = $branch;
            }
        }
        foreach ($groups as $wanted) {
            $candidates = [];
            $categories = [];
            foreach ($wanted as $id => $branch) {
                $candidates += Taxonomy::subtree($branch);
                $categories[] = $shop[$id];
            }
            ksort($candidates);
            $answers = self::call(
                $app,
                'You link the categories of an online shop with the Google product taxonomy. For every shop category choose the id of the MOST SPECIFIC taxonomy entry of the list that is right for all its products. When the category mixes several kinds of product, choose the common parent entry rather than guessing a narrow one.',
                $candidates,
                $categories,
                ['category' => ['type' => 'integer'], 'google' => ['type' => 'integer']]
            );
            foreach ($answers as $answer) {
                $id = (int) ($answer['category'] ?? 0);
                $google = (int) ($answer['google'] ?? 0);
                if (isset($wanted[$id])) {
                    // Un número que no estaba en la lista no se da por bueno: se queda la rama general.
                    $out[$id]['google'] = isset($candidates[$google]) ? $google : $wanted[$id];
                }
            }
            foreach ($wanted as $id => $branch) {
                if ($out[$id]['google'] === 0) {
                    $out[$id]['google'] = $branch;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<int,string>                $taxonomy
     * @param array<int,array<string,mixed>>   $categories
     * @param array<string,array<string,string>> $fields
     *
     * @return array<int,array<string,mixed>>
     */
    private static function call(App $app, string $system, array $taxonomy, array $categories, array $fields): array
    {
        $list = '';
        foreach ($taxonomy as $id => $path) {
            $list .= $id . ' - ' . $path . "\n";
        }
        $result = $app->service('ai')->ask(self::TASK, [
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => "TAXONOMY:\n" . $list . "\n" . Prompt::fence('CATEGORIES', (string) json_encode($categories, self::FLAGS))]],
            'schema' => [
                'type' => 'object',
                'properties' => ['items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => $fields, 'required' => array_keys($fields), 'additionalProperties' => false]]],
                'required' => ['items'],
                'additionalProperties' => false,
            ],
            'max_tokens' => 6000,
            'temperature' => 0.0,
            'timeout' => 120,
        ], 'economy');
        $json = is_array($result->json) ? $result->json : Prompt::decodeJson((string) $result->text);
        if (!is_array($json) || !isset($json['items']) || !is_array($json['items'])) {
            throw new \RuntimeException('The AI did not answer with a list');
        }

        return array_values(array_filter($json['items'], 'is_array'));
    }
}
