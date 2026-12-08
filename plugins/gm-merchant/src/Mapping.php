<?php
/**
 * AIFEC — GM Google Merchant Center: lo guardado de cada categoría y cómo se decide la de un producto. Una subcategoría sin
 * categoría de Google hereda la de arriba, y una categoría excluida deja fuera también a sus subcategorías.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Merchant;

use Aifec\Kernel\App;

final class Mapping
{
    /** @var App */
    private $app;

    /** @var array<int,array{google_id:int,excluded:bool,source:string}>|null */
    private $rows;

    /** @var array<int,int>|null categoría => su madre */
    private $parents;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /** @return array<int,array{google_id:int,excluded:bool,source:string}> por categoría */
    public function rows(): array
    {
        if ($this->rows === null) {
            $this->rows = [];
            foreach ($this->app->db()->select('SELECT category_id, google_id, excluded, source FROM {gm_merchant_categories}') as $row) {
                $this->rows[(int) $row['category_id']] = ['google_id' => (int) $row['google_id'], 'excluded' => (int) $row['excluded'] === 1, 'source' => (string) $row['source']];
            }
        }

        return $this->rows;
    }

    public function save(int $category, int $google, bool $excluded, string $source): void
    {
        $this->app->db()->upsert('gm_merchant_categories', [
            'category_id' => $category,
            'google_id' => Taxonomy::has($google) ? $google : 0,
            'excluded' => $excluded ? 1 : 0,
            'source' => $source,
            'updated_at' => $this->app->clock()->sql(),
        ], ['category_id']);
        $this->rows = null;
    }

    public function forget(): void
    {
        $this->rows = null;
        $this->parents = null;
    }

    /** La categoría y sus madres, de la más concreta a la más general. @return int[] */
    public function chain(int $category): array
    {
        if ($this->parents === null) {
            $this->parents = [];
            foreach ($this->app->db()->select('SELECT id, parent_id FROM {categories}') as $row) {
                $this->parents[(int) $row['id']] = (int) $row['parent_id'];
            }
        }
        $out = [];
        while ($category > 0 && !in_array($category, $out, true) && isset($this->parents[$category])) {
            $out[] = $category;
            $category = $this->parents[$category];
        }

        return $out;
    }

    public function excluded(int $category): bool
    {
        $rows = $this->rows();
        foreach ($this->chain($category) as $id) {
            if (!empty($rows[$id]['excluded'])) {
                return true;
            }
        }

        return false;
    }

    /** La categoría de Google de una categoría, propia o heredada. Cero si no la hay. */
    public function google(int $category): int
    {
        $rows = $this->rows();
        foreach ($this->chain($category) as $id) {
            if (isset($rows[$id]) && $rows[$id]['google_id'] > 0) {
                return $rows[$id]['google_id'];
            }
        }

        return 0;
    }

    /**
     * Lo que le toca a un producto: manda su categoría principal; si no tiene ninguna de Google (por ejemplo «Inicio»), la
     * más concreta de sus otras categorías.
     *
     * @param array<string,mixed> $product
     *
     * @return array{google:int,excluded:bool}
     */
    public function forProduct(array $product): array
    {
        $main = isset($product['main_category']['id']) ? (int) $product['main_category']['id'] : 0;
        if ($main > 0 && $this->excluded($main)) {
            return ['google' => 0, 'excluded' => true];
        }
        $google = $main > 0 ? $this->google($main) : 0;
        if ($google === 0) {
            $depth = 0;
            foreach (isset($product['categories']) && is_array($product['categories']) ? $product['categories'] : [] as $category) {
                $id = is_array($category) ? (int) ($category['id'] ?? 0) : (int) $category;
                $mine = $this->google($id);
                $length = count($this->chain($id));
                if ($mine > 0 && $length > $depth && !$this->excluded($id)) {
                    $google = $mine;
                    $depth = $length;
                }
            }
        }

        return ['google' => $google, 'excluded' => false];
    }
}
