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

use Aifec\Kernel\App;

/**
 * Lo que necesita el carrito de un producto o de una de sus variantes (purchasable() del contrato § 5).
 *
 * No pasa por la caché: las existencias tienen que ser las de ahora mismo. Si el producto no existe devuelve null;
 * si existe pero no se puede comprar, el array sale con available = false y el motivo ya traducido.
 */
final class Purchasables
{
    /** @var App */
    private $app;

    /** @var Pricing */
    private $pricing;

    /** @var Attributes */
    private $attributes;

    /** @var Stock */
    private $stock;

    public function __construct(App $app, Pricing $pricing, Attributes $attributes, Stock $stock)
    {
        $this->app = $app;
        $this->pricing = $pricing;
        $this->attributes = $attributes;
        $this->stock = $stock;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get(int $productId, int $variantId, string $lang): ?array
    {
        return $this->many([[$productId, $variantId]], $lang)[$productId . ':' . $variantId];
    }

    /**
     * Varias a la vez con las consultas de una sola: para quien recorre el catálogo (los feeds), que con una por variante
     * hacía cinco consultas o más por cada una.
     *
     * @param array<int,array{0:int,1:int}> $pairs [producto, variante]
     *
     * @return array<string,array<string,mixed>|null> «producto:variante» => lo mismo que get()
     */
    public function many(array $pairs, string $lang): array
    {
        $out = [];
        $productIds = [];
        $variantIds = [];
        foreach ($pairs as $pair) {
            $out[(int) $pair[0] . ':' . (int) $pair[1]] = null;
            $productIds[(int) $pair[0]] = (int) $pair[0];
            if ((int) $pair[1] > 0) {
                $variantIds[(int) $pair[1]] = (int) $pair[1];
            }
        }
        $products = [];
        foreach ($this->rows('SELECT * FROM {products} WHERE id IN (%s)', $productIds) as $row) {
            $products[(int) $row['id']] = $row;
        }
        if ($products === []) {
            return $out;
        }
        $found = array_keys($products);
        $names = [];
        foreach ($this->rows('SELECT product_id, lang, name FROM {product_i18n} WHERE product_id IN (%s)', $found) as $row) {
            $names[(int) $row['product_id']][(string) $row['lang']] = ['name' => (string) $row['name']];
        }
        $variants = [];
        foreach ($this->rows('SELECT * FROM {variants} WHERE id IN (%s)', $variantIds) as $row) {
            $variants[(int) $row['id']] = $row;
        }
        $categories = [];
        foreach ($this->rows('SELECT product_id, category_id FROM {product_categories} WHERE product_id IN (%s) ORDER BY product_id, is_main DESC, position, category_id', $found) as $row) {
            $categories[(int) $row['product_id']][] = (int) $row['category_id'];
        }

        $wanted = [];
        foreach ($out as $key => $nothing) {
            [$productId, $variantId] = array_map('intval', explode(':', $key));
            if (!isset($products[$productId])) {
                continue;
            }
            $variant = isset($variants[$variantId]) && (int) $variants[$variantId]['product_id'] === $productId ? $variants[$variantId] : null;
            $wanted[$key] = [$productId, $variantId, $variant];
        }
        $values = [];
        $matched = [];
        foreach ($wanted as [, , $variant]) {
            if ($variant !== null) {
                $matched[(int) $variant['id']] = (int) $variant['id'];
            }
        }
        foreach ($this->rows('SELECT variant_id, attribute_id, value_id FROM {variant_values} WHERE variant_id IN (%s)', $matched) as $row) {
            $values[(int) $row['variant_id']][(int) $row['attribute_id']] = (int) $row['value_id'];
        }
        $images = $this->images($products, $wanted);

        $default = $this->app->defaultLang();
        $this->app->slugs()->preload('product', $found, $lang);
        if ($lang !== $default) {
            $this->app->slugs()->preload('product', $found, $default);
        }
        $now = $this->app->clock()->sql();
        foreach ($wanted as $key => [$productId, $variantId, $variant]) {
            $picked = Texts::pick($names[$productId] ?? [], $lang, $default);
            $name = $picked !== null ? (string) $picked['name'] : '';
            $out[$key] = $this->offer(
                $products[$productId], $variantId, $variant, $variant !== null ? ($values[$variantId] ?? []) : [], $name,
                $categories[$productId] ?? [], $images[$key] !== null ? Images::shape($images[$key], $name) : null, $lang, $now
            );
        }

        return $out;
    }

    /**
     * @param int[] $ids
     *
     * @return array<int,array<string,mixed>>
     */
    private function rows(string $sql, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $db = $this->app->db();
        $params = [];
        $marks = $db->in(array_values($ids), $params);

        return $db->select(sprintf($sql, $marks), $params);
    }

    /**
     * @param array<string,mixed>      $product
     * @param array<string,mixed>|null $variant  la fila de la variante pedida, solo si es de este producto
     * @param array<int,int>           $valueMap
     * @param int[]                    $categoryIds
     * @param array<string,mixed>|null $image
     *
     * @return array<string,mixed>
     */
    private function offer(array $product, int $variantId, ?array $variant, array $valueMap, string $name, array $categoryIds, ?array $image, string $lang, string $now): array
    {
        $productId = (int) $product['id'];
        $i18n = $this->app->i18n();
        $hasVariants = (int) $product['has_variants'] === 1;

        // Por qué no se puede comprar, en orden de importancia.
        $reason = '';
        if (!$this->published($product, $now)) {
            $reason = $i18n->t('This product is not available', [], $lang);
        } elseif ($hasVariants && $variantId <= 0) {
            $reason = $i18n->t('Choose an option first', [], $lang);
        } elseif ($variantId > 0 && ($variant === null || (int) $variant['active'] !== 1 || !$hasVariants)) {
            $reason = $i18n->t('The selected option is not available', [], $lang);
        }

        $eff = $this->pricing->effective($product, $variant, $now);
        $managed = (int) $product['manage_stock'] === 1;
        $stock = null;
        if ($managed) {
            $stock = $variant !== null && $hasVariants ? (int) $variant['stock'] : (int) $product['stock'];
        }
        $backorders = isset($product['backorders']) ? (string) $product['backorders'] : 'no';
        if ($reason === '' && $stock !== null && $stock <= 0 && $backorders !== 'yes') {
            $reason = $i18n->t('Sold out', [], $lang);
        }
        // Un plugin con la capacidad «pricing» puede decir, en la disponibilidad, que algo no se compra (próximamente, solo en
        // tienda…). Se comprueba aquí, que es lo que lee el carrito en cada paso (añadir, cambiar, ver, cobrar), no en la pantalla.
        if ($reason === '' && ($variant !== null || !$hasVariants)) {
            $gate = $this->stock->gate($product, $hasVariants ? $variant : null, $lang);
            if (empty($gate['purchasable'])) {
                $reason = (string) $gate['label'] !== '' ? (string) $gate['label'] : $i18n->t('This product is not available', [], $lang);
            }
        }

        $kind = (string) $product['kind'];
        $usable = $variant !== null && $hasVariants;
        $sku = $usable && isset($variant['sku']) && $variant['sku'] !== null && $variant['sku'] !== ''
            ? (string) $variant['sku'] : (isset($product['sku']) && $product['sku'] !== null ? (string) $product['sku'] : '');
        $weight = $usable && isset($variant['weight']) && $variant['weight'] !== null ? (int) $variant['weight'] : (int) $product['weight'];

        return [
            'product_id' => $productId,
            'variant_id' => $usable ? (int) $variant['id'] : 0,
            'name' => $name,
            'variant_label' => $usable ? $this->attributes->variantLabel($variant, $valueMap, $this->attributes->all($lang)) : '',
            'sku' => $sku,
            'unit_price' => $eff['price'],
            'compare_price' => $eff['compare'],
            'tax_class_id' => isset($product['tax_class_id']) && $product['tax_class_id'] !== null ? (int) $product['tax_class_id'] : null,
            'weight' => $weight,
            'kind' => $kind,
            'is_digital' => $kind === 'digital',
            'stock' => $stock,
            'backorders' => $backorders,
            'min_qty' => (int) $product['min_qty'],
            'max_qty' => (int) $product['max_qty'],
            'image' => $image,
            'url' => $this->app->url()->entity('product', $productId, $lang),
            'category_ids' => $categoryIds,
            'on_sale' => $eff['compare'] !== null,
            'available' => $reason === '',
            'reason' => $reason,
            'sale_until' => $eff['compare'] !== null ? $eff['sale_until'] : null,
        ];
    }

    /**
     * @param array<string,mixed> $product
     */
    private function published(array $product, string $now): bool
    {
        return (string) $product['status'] === 'published'
            && (empty($product['published_at']) || (string) $product['published_at'] <= $now);
    }

    /**
     * La imagen de cada pedido: la de la variante, o la principal del producto, o la primera de su galería.
     *
     * @param array<int,array<string,mixed>>                          $products
     * @param array<string,array{0:int,1:int,2:array<string,mixed>|null}> $wanted
     *
     * @return array<string,array<string,mixed>|null>
     */
    private function images(array $products, array $wanted): array
    {
        $out = array_fill_keys(array_keys($wanted), null);
        if (!$this->app->has('media')) {
            return $out;
        }
        $first = [];
        foreach ($this->rows('SELECT product_id, media_id FROM {product_media} WHERE product_id IN (%s) ORDER BY product_id, position, media_id', array_keys($products)) as $row) {
            $first += [(int) $row['product_id'] => (int) $row['media_id']];
        }
        $candidates = [];
        $all = [];
        foreach ($wanted as $key => [$productId, , $variant]) {
            $ids = [(int) ($variant['media_id'] ?? 0), (int) ($products[$productId]['main_media_id'] ?? 0), $first[$productId] ?? 0];
            $candidates[$key] = array_filter($ids, static function (int $id): bool {
                return $id > 0;
            });
            $all = array_merge($all, $candidates[$key]);
        }
        $media = $this->app->service('media');
        if (!is_callable([$media, 'images'])) {
            return $out;
        }
        $loaded = $media->images($all);
        foreach ($candidates as $key => $ids) {
            foreach ($ids as $id) {
                if (isset($loaded[$id])) {
                    $out[$key] = $loaded[$id];
                    break;
                }
            }
        }

        return $out;
    }
}
