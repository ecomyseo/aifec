<?php
/**
 * AIFEC — GM Google Merchant Center: completa cada elemento del feed de Google que genera la tienda.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Merchant;

final class FeedFilter
{
    private const SIZE = '/^(talla|tallas|size|numero|numeracion)(-\d+)?$/';

    private const COLOR = '/^colou?r(-\d+)?$/';

    private const GENDER = '/^(genero|gender|sexo)(-\d+)?$/';

    /** La rama de Google en la que se piden talla, género y edad. */
    private const APPAREL = 'Ropa y accesorios';

    private const KIDS = '/\b(niñ[oa]s?|junior|infantil(es)?|kids?)\b/iu';

    /**
     * @param array<string,mixed> $item
     * @param array<string,mixed> $product
     *
     * @return array<string,mixed> vacío si el producto no debe ir en el feed
     */
    public static function apply(Mapping $mapping, array $item, array $product): array
    {
        $found = $mapping->forProduct($product);
        if ($found['excluded']) {
            return [];
        }
        // La categoría puesta a mano en la ficha del producto manda sobre la de su categoría.
        $own = trim((string) ($product['extra']['google_product_category']['value'] ?? ''));
        if ($own === '' && $found['google'] > 0) {
            $item['google_product_category'] = (string) $found['google'];
        }

        $values = self::variantValues($item, $product);
        foreach (['size' => self::SIZE, 'color' => self::COLOR] as $field => $pattern) {
            if (empty($item[$field])) {
                $value = self::first($values, $pattern);
                if ($value === '' && $field === 'color') {
                    $value = self::first(self::attributes($product), $pattern);
                }
                if ($value !== '') {
                    $item[$field] = $value;
                }
            }
        }

        $apparel = $found['google'] > 0 && Taxonomy::top($found['google']) === self::APPAREL;
        $declared = self::first($values, self::GENDER);
        if ($declared === '') {
            $declared = self::first(self::attributes($product), self::GENDER);
        }
        $gender = self::gender($declared);
        if ($gender !== '' && empty($item['gender'])) {
            $item['gender'] = $gender;
        }
        if ($apparel && empty($item['age_group'])) {
            $where = $declared . ' ' . ($item['product_type'] ?? '') . ' ' . ($item['title'] ?? '');
            $item['age_group'] = preg_match(self::KIDS, $where) === 1 ? 'kids' : 'adult';
        }

        return $item;
    }

    private static function gender(string $value): string
    {
        $value = mb_strtolower($value, 'UTF-8');
        $male = preg_match('/\b(hombres?|niños?|caballeros?|male|men)\b/u', $value) === 1;
        $female = preg_match('/\b(mujer(es)?|niñas?|señoras?|female|women)\b/u', $value) === 1;
        if (($male && $female) || preg_match('/\b(unisex|junior)\b/u', $value) === 1) {
            return 'unisex';
        }

        return $male ? 'male' : ($female ? 'female' : '');
    }

    /** @param array<string,string> $values */
    private static function first(array $values, string $pattern): string
    {
        foreach ($values as $code => $value) {
            if (preg_match($pattern, (string) $code) === 1 && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    /** @param array<string,mixed> $product @return array<string,string> código => valor (varios, separados por comas) */
    private static function attributes(array $product): array
    {
        $out = [];
        foreach (isset($product['attributes']) && is_array($product['attributes']) ? $product['attributes'] : [] as $attribute) {
            if (is_array($attribute) && isset($attribute['code'], $attribute['value']) && is_scalar($attribute['value'])) {
                $code = (string) $attribute['code'];
                $out[$code] = isset($out[$code]) ? $out[$code] . ', ' . $attribute['value'] : (string) $attribute['value'];
            }
        }

        return $out;
    }

    /**
     * Los valores de la variante de este elemento, con su etiqueta.
     *
     * @param array<string,mixed> $item
     * @param array<string,mixed> $product
     *
     * @return array<string,string>
     */
    private static function variantValues(array $item, array $product): array
    {
        $id = (string) ($item['id'] ?? '');
        $dash = strpos($id, '-');
        if ($dash === false) {
            return [];
        }
        $variant = (int) substr($id, $dash + 1);
        $labels = [];
        foreach (isset($product['options']) && is_array($product['options']) ? $product['options'] : [] as $option) {
            foreach (isset($option['values']) && is_array($option['values']) ? $option['values'] : [] as $value) {
                if (isset($option['code'], $value['code'])) {
                    $labels[(string) $option['code']][(string) $value['code']] = (string) ($value['label'] ?? $value['code']);
                }
            }
        }
        foreach (isset($product['variants']) && is_array($product['variants']) ? $product['variants'] : [] as $row) {
            if (is_array($row) && (int) ($row['id'] ?? 0) === $variant) {
                $out = [];
                foreach (isset($row['values']) && is_array($row['values']) ? $row['values'] : [] as $code => $value) {
                    $out[(string) $code] = $labels[(string) $code][(string) $value] ?? (string) $value;
                }

                return $out;
            }
        }

        return [];
    }
}
