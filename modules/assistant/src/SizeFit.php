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

/**
 * Si un producto se puede comprar en la talla pedida (03/12/2026: «zapatillas trail hombre talla 42» daba por exactas ocho, cinco
 * de ellas agotadas en la 42).
 *
 * Todo son funciones puras: la frase y la ficha del producto dentro, las tallas pedidas y las variantes que sirven fuera.
 */
final class SizeFit
{
    /** Nombres de opción que son una talla (ya sin tildes y en minúscula). */
    private const SIZE_OPTION = '/\b(?:tallas?|numero|num|sizes?|pie|medidas?|onzas|taille|grosse|misura)\b/';

    /** Variantes que se devuelven por producto como mucho. */
    private const MAX_VARIANTS = 6;

    /** Un valor de talla: un número o una talla con letra. */
    private const VALUE = '(?:\d{1,3}(?:[.,]5(?!\d))?|xxxxl|xxxl|xxl|xl|xxxs|xxs|xs|[sml]|[uú]nica)';

    /** Lo que une dos tallas pedidas a la vez («42 o 43», «38-39», «42 / la 43»). */
    private const JOIN = '(?:\s*(?:-|–|\/|,)\s*|\s+(?:o|u|y|or|and)\s+)(?:(?:la|el)\s+)?(?:talla\s+)?';

    /** «Me vale», «me queden», «calzo», «tengo»: cómo se dice la talla sin la palabra «talla». */
    private const WEAR = '(?:me\s+(?:hacen?|valgan?|valen?|sirvan?|sirven?|queden?|quedan?|vayan?|van?)|tengo|uso|gasto|calzo)';

    /** Una talla americana o inglesa («US 9», «9 UK»), con o sin «talla» delante. */
    private const FOREIGN = '/(?<!\pL)(?:(?:en\s+)?(?:la\s+|el\s+)?(?:talla|n[uú]mero|size)\s+)?(?:(?:us|uk)\s*\.?\s*\d{1,2}(?:[.,]5)?(?!\pL|\d)|(?<![\d.,])\d{1,2}(?:[.,]5)?\s*(?:us|uk)(?!\pL))/iu';

    /** Con estas palabras un número suelto entre 35 y 50 es un número de pie. */
    private const FOOTWEAR = '/(?<!\pL)(?:zapatillas?|zapatos?|botas?|botines|sandalias?|chanclas?|deportivas|playeras|shoes?|sneakers?|boots?|trainers?)(?!\pL)/iu';

    /** Cantidades que no son una talla: precios y medidas. Se tapan antes de buscar números sueltos. */
    private const NOT_SIZES = [
        '/(?<!\pL)(?:menos\s+de|hasta|m[aá]ximo(?:\s+de)?|max|por\s+debajo\s+de|no\s+m[aá]s\s+de|m[aá]s\s+de|desde|entre|por|under|below|up\s+to|over)\s+\d+(?:[.,]\d+)?(?:\s*(?:y|and|a|-)\s*\d+(?:[.,]\d+)?)?\s*(?:€|euros?|eur(?!\pL))?/iu',
        '/\d+(?:[.,]\d+)?\s*(?:€|%|(?:euros?|eur|km|kms|kilos?|kg|gr?|gramos|mm|cm|ml|litros?|l|oz|a[ñn]os?|unidades|pares|d[ií]as|horas)(?!\pL))/iu',
    ];

    /**
     * Las tallas que pide la frase y la frase sin ellas.
     *
     * Una talla americana o inglesa sin la europea no se convierte (cada marca la mide a su manera): se quita de la frase y se
     * devuelve en foreign para decirlo.
     *
     * @return array{sizes:string[],plain:string,bare:bool,foreign:string} sizes: como se escriben, con punto decimal; plain: la frase
     *                                                      sin la talla (igual que la de entrada si no pide ninguna); bare: la
     *                                                      talla es un número suelto, que también podría ser el de un modelo
     *                                                      («Pegasus 41»); foreign: la talla US o UK pedida, o ''
     */
    public static function parse(string $query): array
    {
        $sizes = [];
        $cuts = [];
        $bare = false;
        $value = self::VALUE;
        $list = $value . '(?:' . self::JOIN . $value . '(?!\pL|\d|\s*(?:€|euros?)))*';
        $lead = '(?:(?:que\s+)?' . self::WEAR . '\s+)?';
        $text = $query;
        // «42 y medio», «talla 42 medio» («media caña» es otra cosa).
        if (preg_match(self::FOOTWEAR, $query) === 1 || preg_match('/(?<!\pL)(?:talla|n[uú]mero)(?!\pL)/iu', $query) === 1) {
            $text = (string) preg_replace('/(?<![\pL\d.,])([34]\d)\s+(?:y\s+medi[oa]|medio)(?!\pL)(?!\s+ca[ñn]a)/iu', '$1.5', $text);
        }
        $foreign = '';
        if (preg_match(self::FOREIGN, $text, $hit) === 1) {
            preg_match('/(us|uk)\s*\.?\s*(\d{1,2}(?:[.,]5)?)|(\d{1,2}(?:[.,]5)?)\s*(us|uk)/i', $hit[0], $part);
            $foreign = strtoupper($part[1] !== '' ? $part[1] : $part[4]) . ' ' . ($part[1] !== '' ? $part[2] : $part[3]);
            $text = (string) preg_replace('/\s*[\/|]\s*(?=\s|$)/u', ' ', (string) preg_replace(self::FOREIGN, ' ', $text));
        }

        // «42 europeo» y «talla europea 42» son la EU; «o equivalente» no pide convertir nada.
        $text = (string) preg_replace('/(?<![\pL\d.,])([34]\d(?:[.,]5)?)\s+europe[oa]s?(?!\pL)/iu', '$1 EU', $text);
        $text = (string) preg_replace('/(?<!\pL)(tallas?|n[uú]mero)\s+europe[oa]s?(?!\pL)/iu', '$1', $text);
        $text = (string) preg_replace('/\s*,?\s*(?<!\pL)(?:o\s+(?:su\s+)?(?:talla\s+)?equivalente|or\s+equivalent)(?!\pL)/iu', ' ', $text);
        if (preg_match(self::FOOTWEAR, $text) === 1 || preg_match('/(?<!\pL)(?:tallas?|n[uú]mero|sizes?)(?!\pL)/iu', $text) === 1) {
            [$sizes, $cuts] = self::corrected($text);
            if ($sizes === []) {
                [$sizes, $cuts] = self::range($text);
            }
        }

        // «EU 42 / US 9»: manda la europea y la americana o inglesa se descarta.
        $eu = '/(?<!\pL)' . $lead . '(?:(?:en\s+)?(?:la\s+|el\s+)?(?:talla|n[uú]mero|size)\s+)?(?:eu\s*\.?\s*(\d{2}(?:[.,]5)?)|(\d{2}(?:[.,]5)?)\s*eu(?!\pL))(?!\pL|\d)/iu';
        // «talla 42», «en la talla M», «número 42 o 43», «size: 10».
        $word = '/(?<!\pL)' . $lead . '(?:(?:en|de|con|in)\s+(?:(?:la|el|una?|mi|a)\s+)?|(?:la|el|mi)\s+)?(?:tallas?|n[uú]mero|num|sizes?)(?!\pL)(?:\s+(?:es|de|del|is|la|el|las|una?|an?))*\s*:?\s*(' . $list . ')(?!\pL|\d)/iu';
        foreach ([$eu, $word] as $pattern) {
            if ($sizes === [] && preg_match_all($pattern, $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
                foreach ($m as $hit) {
                    $found = isset($hit[2]) && $hit[2][0] !== '' ? $hit[2][0] : $hit[1][0];
                    $sizes = array_merge($sizes, self::values($found));
                    $cuts[] = [$hit[0][1], strlen($hit[0][0])];
                }
            }
        }
        // «guantes de 12 oz».
        if ($sizes === [] && preg_match('/(?<![\pL\d])(\d{1,2})\s*(?:oz|onzas)(?!\pL)/iu', $text, $hit, PREG_OFFSET_CAPTURE) === 1) {
            $sizes[] = $hit[1][0];
            $cuts[] = [$hit[0][1], strlen($hit[0][0])];
        }
        // Un número de pie sin la palabra «talla», solo si se habla de calzado: «en el 42», «me valgan el 42», «trail 42 o 43».
        if ($sizes === [] && preg_match(self::FOOTWEAR, $text) === 1) {
            $masked = $text;
            foreach (self::NOT_SIZES as $pattern) {
                $masked = (string) preg_replace_callback($pattern, static function (array $m): string {
                    return str_repeat(' ', strlen($m[0]));
                }, $masked);
            }
            $foot = '(?:3[5-9]|4\d|50)(?:[.,]5(?!\d))?';
            $feet = $foot . '(?:' . self::JOIN . $foot . '(?![\pL\d]))*';
            $said = '/(?<![\pL\d.,])(?:(?:que\s+)?' . self::WEAR . '\s+(?:(?:en\s+)?(?:el|la|un|una)\s+)?|(?:en|in)\s+(?:(?:el|la|un|una|a)\s+)?)(' . $feet . ')(?![\pL\d]|[.,]\d)/iu';
            $loose = '/(?<![\pL\d.,\-])(' . $feet . ')(?![\pL\d\-]|[.,]\d)/iu';
            foreach ([$said, $loose] as $pattern) {
                if ($sizes === [] && preg_match($pattern, $masked, $hit, PREG_OFFSET_CAPTURE) === 1) {
                    $sizes = self::values($hit[1][0]);
                    $cuts[] = [$hit[0][1], strlen($hit[0][0])];
                    $bare = $pattern === $loose;
                }
            }
        }
        if ($sizes === [] && $foreign === '') {
            return ['sizes' => [], 'plain' => $query, 'bare' => false, 'foreign' => ''];
        }
        usort($cuts, static function (array $a, array $b): int {
            return $b[0] <=> $a[0];
        });
        $plain = $text;
        foreach ($cuts as $cut) {
            $plain = substr($plain, 0, $cut[0]) . ' ' . substr($plain, $cut[0] + $cut[1]);
        }
        // Lo que sobra al quitarla: «en stock ahora mismo» no dice qué producto es (que haya existencias se comprueba aquí).
        $plain = (string) preg_replace('/(?<!\pL)(?:(?:que\s+)?(?:est[eé]n?\s+)?(?:en\s+stock|disponibles?)|ahora\s+mismo)(?!\pL)/iu', ' ', $plain);
        $plain = trim((string) preg_replace('/\s+/u', ' ', $plain), " \t\n\r,;:.-/");
        $plain = trim((string) preg_replace('/(?:\s+(?:en|de|con|para|y|o|el|la|que|pero|in))+$/iu', '', $plain));

        return ['sizes' => array_values(array_unique($sizes)), 'plain' => $plain, 'bare' => $bare, 'foreign' => $foreign];
    }

    /**
     * «Me hace el 42 pero llevo plantillas, mejor 42.5 o 43»: valen las de después de «mejor».
     *
     * @return array{0:string[],1:array<int,array{0:int,1:int}>} las tallas y el trozo de frase que las dice
     */
    private static function corrected(string $text): array
    {
        $foot = '(?:3[5-9]|4\d|50)(?:[.,]5(?!\d))?';
        $feet = $foot . '(?:' . self::JOIN . $foot . '(?![\pL\d]))*';
        $first = '(?:(?<!\pL)(?:(?:que\s+)?' . self::WEAR . '\s+(?:(?:en\s+)?(?:el|la|un|una)\s+)?(?:(?:talla|n[uú]mero)\s+)?|(?:talla|n[uú]mero)\s+)' . $foot
            . '(?![\pL\d])\s*,?\s*(?:(?:pero|aunque)\s+)?(?:(?:como\s+)?(?:llevo|uso|con)\s+(?:plantillas?|calcetines(?:\s+gordos)?)\s*,?\s*)?(?:(?:as[ií]\s+que|por\s+eso)\s+)?)?';
        $pattern = '/' . $first . '(?<!\pL)(?:mejor|prefiero)\s+(?:(?:en\s+)?(?:el|la|un|una)\s+)?(?:(?:talla|n[uú]mero)\s+)?(' . $feet . ')(?![\pL\d]|[.,]\d|\s*(?:€|euros?|eur(?!\pL)))/iu';
        if (preg_match($pattern, $text, $hit, PREG_OFFSET_CAPTURE) !== 1) {
            return [[], []];
        }

        return [self::values($hit[1][0]), [[$hit[0][1], strlen($hit[0][0])]]];
    }

    /**
     * Un tramo de números de pie: «del 42 al 44», «talla entre 42 y 44». «Entre 42 y 44» a secas se deja: puede ser un precio.
     *
     * @return array{0:string[],1:array<int,array{0:int,1:int}>}
     */
    private static function range(string $text): array
    {
        $number = '([34]\d|50)';
        $head = '(?:(?:(?:en|de)\s+)?(?:(?:la|las|el)\s+)?(?:tallas?|n[uú]mero|sizes?)\s+)';
        $its = '(?:(?:la|el)\s+)?(?:talla\s+)?';
        $end = '(?![\pL\d]|[.,]\d|\s*(?:€|euros?|eur(?!\pL)|km|kg))/iu';
        $patterns = [
            '/(?<!\pL)' . $head . '?(?:entre|between)\s+' . $its . $number . '\s+(?:y|and)\s+' . $its . $number . $end,
            '/(?<!\pL)' . $head . '?(?:del|de\s+la|desde(?:\s+(?:el|la))?)\s+(?:talla\s+)?' . $number . '\s+(?:al|a\s+la|hasta(?:\s+(?:el|la))?|a)\s+(?:talla\s+)?' . $number . $end,
            '/(?<!\pL)' . $head . $number . '\s+(?:al|a\s+la|a|hasta(?:\s+la)?|to)\s+' . $number . $end,
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $hit, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }
            // Sin «talla» ni artículo no se sabe si son tallas o euros.
            if (preg_match('/(?<!\pL)(?:tallas?|n[uú]mero|sizes?|del|la|el)(?!\pL)/iu', $hit[0][0]) !== 1) {
                continue;
            }
            $from = (int) $hit[1][0];
            $to = (int) $hit[2][0];
            if ($to <= $from || $to - $from > 5) {
                continue;
            }
            $sizes = [];
            for ($half = $from * 2; $half <= $to * 2; ++$half) {
                $sizes[] = (string) ($half / 2);
            }

            return [$sizes, [[$hit[0][1], strlen($hit[0][0])]]];
        }

        return [[], []];
    }

    /** @return string[] */
    private static function values(string $list): array
    {
        preg_match_all('/(?<![\pL\d])' . self::VALUE . '(?![\pL\d])/iu', (string) preg_replace('/(?<!\pL)(?:talla|la|el)(?!\pL)/iu', ' ', $list), $m);
        $out = [];
        foreach ($m[0] as $value) {
            $value = str_replace([',', 'ú', 'Ú'], ['.', 'u', 'u'], mb_strtolower($value, 'UTF-8'));
            // «talla 42, 2 pares»: detrás de una talla de dos cifras, una de una cifra no es otra talla.
            if ($out !== [] && is_numeric($out[0]) && is_numeric($value) && abs((float) $value - (float) $out[0]) > 12) {
                continue;
            }
            $out[] = $value;
        }

        return $out;
    }

    /** ¿Es ese número, en el nombre del producto, parte del modelo («Pegasus 41») y no una talla («talla 41», «EU 41»)? */
    public static function isModelNumber(string $size, string $name): bool
    {
        $name = (string) preg_replace('/(?<!\pL)(?:tallas?|n[uú]mero|n[uú]m\.?|size|t\.|eu)\s*:?\s*\d{1,3}(?:[.,]5)?/iu', ' ', $name);

        return is_numeric($size) && preg_match('/(?<![\pL\d.,\-\/])' . preg_quote($size, '/') . '(?![\pL\d\-\/]|[.,]\d|\s*(?:oz|cm|mm|kg|g|l|ml)(?!\pL))/iu', $name) === 1;
    }

    /** ¿Es este valor de una opción la talla pedida? «42» casa con «42», «42 EU» y «39-42», no con «42,5» ni «42 2/3». */
    public static function matches(string $asked, string $label): bool
    {
        $value = str_replace(',', '.', $asked);
        $plain = str_replace(',', '.', $label);
        if (OptionAsk::same($asked, $label)) {
            return preg_match('/(?<![\d.])' . preg_quote($value, '/') . '\s+\d\s*\/\s*\d/', $plain) !== 1;
        }
        if (is_numeric($value) && preg_match('/^\D{0,6}(\d{2})\s*(?:-|–|\/)\s*(\d{2})\D{0,6}$/u', trim($plain), $range) === 1) {
            $from = (int) $range[1];
            $to = (int) $range[2];

            return $to > $from && $to - $from <= 8 && (float) $value >= $from && (float) $value <= $to;
        }

        return false;
    }

    /**
     * Qué dice la ficha sobre las tallas pedidas.
     *
     * @param array<string,mixed> $product ProductData
     * @param string[]            $sizes
     *
     * @return array<int,array<string,mixed>>|null null: el producto no tiene tallas que elegir; []: las tiene y ninguna de las
     *                                             pedidas se puede comprar; si no, las variantes que sirven
     */
    public static function variants(array $product, array $sizes): ?array
    {
        $labels = [];
        $sizeCodes = [];
        foreach (isset($product['options']) && is_array($product['options']) ? $product['options'] : [] as $option) {
            if (!is_array($option) || !isset($option['code'])) {
                continue;
            }
            $code = (string) $option['code'];
            if (preg_match(self::SIZE_OPTION, RuleBrain::norm((string) ($option['name'] ?? ''))) === 1) {
                $sizeCodes[$code] = true;
            }
            foreach (isset($option['values']) && is_array($option['values']) ? $option['values'] : [] as $value) {
                if (is_array($value) && isset($value['code'])) {
                    $labels[$code][(string) $value['code']] = (string) ($value['label'] ?? '');
                }
            }
        }
        if ($sizeCodes === []) {
            return null;
        }
        $out = [];
        foreach (isset($product['variants']) && is_array($product['variants']) ? $product['variants'] : [] as $variant) {
            if (!is_array($variant) || !isset($variant['id'], $variant['values']) || !is_array($variant['values']) || !self::buyable($variant)) {
                continue;
            }
            foreach ($variant['values'] as $code => $valueCode) {
                if (!isset($sizeCodes[(string) $code])) {
                    continue;
                }
                $label = $labels[(string) $code][(string) $valueCode] ?? '';
                foreach ($sizes as $size) {
                    if ($label !== '' && self::matches($size, $label)) {
                        $out[] = ['variant_id' => (int) $variant['id'], 'label' => (string) ($variant['label'] ?? $label)];
                        break 2;
                    }
                }
            }
            if (count($out) >= self::MAX_VARIANTS) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $variant
     */
    private static function buyable(array $variant): bool
    {
        if (array_key_exists('purchasable', $variant)) {
            return !empty($variant['purchasable']);
        }
        $availability = isset($variant['availability']) && is_array($variant['availability']) ? $variant['availability'] : [];

        return (string) ($availability['status'] ?? '') !== 'out_of_stock'
            && (!array_key_exists('purchasable', $availability) || !empty($availability['purchasable']));
    }
}
