<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Orders\Checkout;

use Aifec\Geo\Spain;

/**
 * Los números tal como salen al dictarlos en castellano, escritos en cifras: «cinco cuatro seis ocho cero cero» →
 * «5 46800», «cuarenta y seis ochocientos» → «46800», «nueve nueve nueve siete nueve once 98» → «999791198»,
 * «segundo cuarta» detrás del número de la calle → «2º 4ª».
 *
 * También se arregla lo que escribe un transcriptor: un código postal con aspecto de dinero («$46,800» → «46800»), un
 * teléfono con comas o guiones y las comas entre la calle y su número o entre el piso y la puerta.
 *
 * Solo se toca lo que es claramente un número: dos o más seguidos, uno dicho con varias palabras de cien para arriba, o
 * el que va detrás de «número», «piso», «puerta»… Un «Plaza Dos de Mayo» se queda como está, y las cifras ya escritas
 * no se juntan si entre ellas no hay ninguna palabra.
 */
final class SpokenNumbers
{
    private const UNITS = [
        'cero' => 0, 'uno' => 1, 'una' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7,
        'ocho' => 8, 'nueve' => 9,
    ];

    private const TEENS = [
        'diez' => 10, 'once' => 11, 'doce' => 12, 'trece' => 13, 'catorce' => 14, 'quince' => 15, 'dieciseis' => 16,
        'diecisiete' => 17, 'dieciocho' => 18, 'diecinueve' => 19, 'veinte' => 20, 'veintiuno' => 21, 'veintiun' => 21,
        'veintiuna' => 21, 'veintidos' => 22, 'veintitres' => 23, 'veinticuatro' => 24, 'veinticinco' => 25,
        'veintiseis' => 26, 'veintisiete' => 27, 'veintiocho' => 28, 'veintinueve' => 29,
    ];

    private const TENS = [
        'treinta' => 30, 'cuarenta' => 40, 'cincuenta' => 50, 'sesenta' => 60, 'setenta' => 70, 'ochenta' => 80, 'noventa' => 90,
    ];

    private const HUNDREDS = [
        'cien' => 100, 'ciento' => 100, 'doscientos' => 200, 'doscientas' => 200, 'trescientos' => 300, 'trescientas' => 300,
        'cuatrocientos' => 400, 'cuatrocientas' => 400, 'quinientos' => 500, 'quinientas' => 500, 'seiscientos' => 600,
        'seiscientas' => 600, 'setecientos' => 700, 'setecientas' => 700, 'ochocientos' => 800, 'ochocientas' => 800,
        'novecientos' => 900, 'novecientas' => 900,
    ];

    /** Palabras tras las que un número suelto ya se escribe en cifras. */
    private const ANNOUNCES = ['numero', 'piso', 'planta', 'puerta', 'portal', 'escalera', 'bloque'];

    private const ORDINALS = [
        'primero' => '1º', 'primer' => '1º', 'primera' => '1ª', 'segundo' => '2º', 'segunda' => '2ª', 'tercero' => '3º',
        'tercer' => '3º', 'tercera' => '3ª', 'cuarto' => '4º', 'cuarta' => '4ª', 'quinto' => '5º', 'quinta' => '5ª',
        'sexto' => '6º', 'sexta' => '6ª', 'septimo' => '7º', 'septima' => '7ª', 'octavo' => '8º', 'octava' => '8ª',
        'noveno' => '9º', 'novena' => '9ª', 'decimo' => '10º', 'decima' => '10ª',
    ];

    /** Palabras que abren una calle: tras ellas, un número suelto que cierra la frase es el suyo. */
    private const STREETS = ['calle', 'carrer', 'avenida', 'avinguda', 'avda', 'plaza', 'placa', 'paseo', 'passeig', 'camino', 'carretera', 'ronda', 'travesia', 'pasaje', 'glorieta', 'rambla'];

    public static function toDigits(string $text): string
    {
        $text = self::unformatted($text);
        $parts = preg_split('/([\p{L}\p{N}]+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $text;
        }
        // Las posiciones impares son palabras o cifras; las pares, lo que las separa.
        $words = [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $words[] = self::fold($parts[$i]);
        }
        $total = count($words);
        $joins = static function (int $next) use ($parts, $total): bool {
            // Solo un espacio mantiene el número en marcha: una coma o un punto lo cortan.
            return $next < $total && trim($parts[$next * 2]) === '';
        };

        $out = $parts[0];
        for ($i = 0; $i < $total;) {
            $groups = [];
            $spoken = false;
            $long = false;
            $end = $i;
            while ($end < $total && ($groups === [] || $joins($end))) {
                $read = self::group($words, $end, $joins);
                if ($read === null) {
                    break;
                }
                $groups[] = $read[0];
                $spoken = $spoken || !ctype_digit($words[$end]);
                $long = $long || (!ctype_digit($words[$end]) && $read[1] - $end > 1 && (int) $read[0] >= 100);
                $end = $read[1];
            }
            if ($groups === []) {
                $out .= $parts[$i * 2 + 1] . $parts[$i * 2 + 2];
                ++$i;
                continue;
            }
            $before = $i > 0 ? $words[$i - 1] : '';
            if ($spoken && (count($groups) > 1 || $long || in_array($before, self::ANNOUNCES, true) || self::closesStreet($words, $parts, $i, $end))) {
                $after = $end < $total ? $words[$end] : '';
                $idNumber = in_array($before, ['dni', 'nif', 'nie', 'cif'], true)
                    || (strlen($after) === 1 && ctype_alpha($after) && !in_array($after, ['y', 'e', 'a', 'o'], true) && strlen(implode('', $groups)) >= 7);
                $out .= ($idNumber ? implode('', $groups) : self::segment($groups)) . $parts[$end * 2];
            } else {
                for ($k = $i; $k < $end; ++$k) {
                    $out .= $parts[$k * 2 + 1] . $parts[$k * 2 + 2];
                }
            }
            $i = $end;
        }

        return self::joined(self::ordinals($out));
    }

    /** «$46,800», «46.800» → «46800»; «999,791,198» → «999791198». */
    private static function unformatted(string $text): string
    {
        $money = preg_replace_callback('/(?<![\d.,])(?:[$€£]\s?(\d{1,2})[.,]?(\d{3})(?:\s?[$€£])?|(\d{2})[.,](\d{3})(?:\s?[$€£])?)(?!\d|[.,]\d)/u', static function (array $m): string {
            $digits = str_pad(isset($m[3]) ? $m[3] . $m[4] : $m[1] . $m[2], 5, '0', STR_PAD_LEFT);

            return Spain::validPostcode($digits) ? $digits : $m[0];
        }, $text);
        $text = is_string($money) ? $money : $text;
        $phone = preg_replace('/(?<![\d.,\-])([6-9]\d{2})([,.\-])(\d{3})\2(\d{3})(?!\d|[.,\-]\d)/', '$1$3$4', $text);

        return is_string($phone) ? $phone : $text;
    }

    /**
     * «calle de Ejemplo doce,»: una sola palabra que cierra la frase de una calle. «Calle Dos de Mayo» y «Calle del Once» no.
     *
     * @param string[] $words
     * @param string[] $parts
     */
    private static function closesStreet(array $words, array $parts, int $at, int $end): bool
    {
        if ($end !== $at + 1 || $at < 2 || in_array($words[$at - 1], ['de', 'del', 'la', 'las', 'los', 'el'], true)) {
            return false;
        }
        if ($end < count($words) && !preg_match('/[,.;\n]/', $parts[$end * 2])) {
            return false;
        }
        for ($k = $at - 1; $k >= 0; --$k) {
            if (in_array($words[$k], self::STREETS, true)) {
                return $k < $at - 1;
            }
            if (preg_match('/[,.;\n]/', $parts[$k * 2])) {
                break;
            }
        }

        return false;
    }

    /** «calle de Ejemplo, número 5.» y «piso 2, puerta 4» son una sola pieza; el punto antes del código postal, una coma. */
    private static function joined(string $text): string
    {
        $street = '(?<![\p{L}])((?:' . implode('|', self::STREETS) . '|traves[ií]a|pla[cç]a)(?![\p{L}])[^,;.\n\d]{1,60}?)';
        $patterns = [
            // «vivo en la calle…»: lo de delante de la calle no es de nadie.
            '/(?<![\p{L}])(?:vivo|vivimos|resido|estoy)\s+en\s+(?:la\s+|el\s+)?(?=(?:' . implode('|', self::STREETS) . ')(?![\p{L}]))/iu' => '',
            '/(?<=\p{L}),\s*(?=(?:n[uú]mero|n[º°]\.?)\s*\d{1,4}[A-Za-z]?(?!\d))/iu' => ' ',
            '/' . $street . '(?:\s+(?:n[uú]mero|n[º°]\.?)\s*|\s*,\s*)(?=\d{1,4}[A-Za-z]?(?!\d)\s*(?:[,;.º°ª]|\s|$))/iu' => '$1 ',
            '/(?<=\d|º|ª),\s*(?=(?:puerta|portal|escalera)\s+[A-Za-z0-9]{1,3}(?![\p{L}\p{N}]))/iu' => ' ',
            '/(?<=\d|º|ª)\.\s+(?=\d{5}(?!\d)|[6-9]\d{8}(?!\d))/u' => ', ',
        ];
        foreach ($patterns as $pattern => $with) {
            $out = preg_replace($pattern, $with, $text);
            $text = is_string($out) ? $out : $text;
        }

        return $text;
    }

    /**
     * Un número entero a partir de la palabra `$at`: cifras ya escritas o palabras («seiscientos sesenta y cuatro»).
     *
     * @param string[] $words
     *
     * @return array{0:string,1:int}|null el número y la posición siguiente
     */
    private static function group(array $words, int $at, callable $joins): ?array
    {
        if (ctype_digit($words[$at])) {
            return [$words[$at], $at + 1];
        }
        $low = self::belowThousand($words, $at, $joins);
        $next = $low === null ? $at : $low[1];
        if ($next < count($words) && $words[$next] === 'mil' && ($next === $at || $joins($next))) {
            $value = ($low === null ? 1 : max(1, $low[0])) * 1000;
            ++$next;
            if ($next < count($words) && $joins($next)) {
                $rest = self::belowThousand($words, $next, $joins);
                if ($rest !== null && $rest[0] > 0) {
                    $value += $rest[0];
                    $next = $rest[1];
                }
            }

            return [(string) $value, $next];
        }

        return $low === null ? null : [(string) $low[0], $low[1]];
    }

    /**
     * @param string[] $words
     *
     * @return array{0:int,1:int}|null
     */
    private static function belowThousand(array $words, int $at, callable $joins): ?array
    {
        $total = count($words);
        $value = 0;
        $next = $at;
        if (isset(self::HUNDREDS[$words[$next]])) {
            $value = self::HUNDREDS[$words[$next]];
            ++$next;
            if ($next >= $total || !$joins($next)) {
                return [$value, $next];
            }
        }
        $word = $words[$next];
        if (isset(self::TENS[$word])) {
            $value += self::TENS[$word];
            ++$next;
            if ($next + 1 < $total && $words[$next] === 'y' && $joins($next) && $joins($next + 1)) {
                $unit = $words[$next + 1] === 'un' ? 1 : (self::UNITS[$words[$next + 1]] ?? 0);
                if ($unit > 0) {
                    $value += $unit;
                    $next += 2;
                }
            }
        } elseif (isset(self::TEENS[$word])) {
            $value += self::TEENS[$word];
            ++$next;
        } elseif (isset(self::UNITS[$word]) && ($value === 0 || self::UNITS[$word] > 0)) {
            $value += self::UNITS[$word];
            ++$next;
        } elseif ($next === $at) {
            return null;
        }

        return [$value, $next];
    }

    /**
     * Una tira de números seguidos, separada en lo que es: teléfono (9 cifras), código postal (5) y lo que quede delante,
     * que es el número de la calle.
     *
     * @param string[] $groups
     */
    private static function segment(array $groups): string
    {
        $count = count($groups);
        for ($k = $count - 1; $k >= 0; --$k) {
            if (self::isPhone(implode('', array_slice($groups, $k)))) {
                $head = array_slice($groups, 0, $k);

                return trim(($head === [] ? '' : self::segment($head)) . ' ' . implode('', array_slice($groups, $k)));
            }
        }
        for ($k = 1; $k < $count; ++$k) {
            $first = implode('', array_slice($groups, 0, $k));
            $tail = implode('', array_slice($groups, $k));
            if (self::isPhone($first) && Spain::validPostcode($tail)) {
                return $first . ' ' . $tail;
            }
        }
        for ($k = $count - 1; $k >= 0; --$k) {
            $tail = implode('', array_slice($groups, $k));
            $head = array_slice($groups, 0, $k);
            if (strlen(implode('', $head)) <= 4 && Spain::validPostcode($tail)) {
                return trim(($head === [] ? '' : self::loose($head)) . ' ' . $tail);
            }
        }

        return self::loose($groups);
    }

    /**
     * Cifra a cifra («cinco cuatro») es un solo número; si no, cada uno por su lado.
     *
     * @param string[] $groups
     */
    private static function loose(array $groups): string
    {
        foreach ($groups as $g) {
            if (strlen($g) !== 1) {
                return implode(' ', $groups);
            }
        }

        return implode('', $groups);
    }

    private static function isPhone(string $digits): bool
    {
        return preg_match('/^[6-9][0-9]{8}$/D', $digits) === 1;
    }

    /** «5 segundo cuarta» → «5 2º 4ª», «piso tercero» → «piso 3º». Un «Calle Primero de Mayo» no se toca. */
    private static function ordinals(string $text): string
    {
        $word = '(?:primer[oa]?|segund[oa]|tercer[oa]?|cuart[oa]|quint[oa]|sext[oa]|s[eé]ptim[oa]|octav[oa]|noven[oa]|d[eé]cim[oa])';
        $patterns = [
            '/(?<=(?<!\d)\d\s|(?<!\d)\d\d\s|(?<!\d)\d\d\d\s|(?<!\d)\d,\s|(?<!\d)\d\d,\s|(?<!\d)\d\d\d,\s)(' . $word . '(?:\s+' . $word . ')?)(?!\p{L})(?!\s+de\s)/iu',
            '/(?<=\bpiso\s|\bplanta\s|\bpuerta\s)(' . $word . '(?:\s+' . $word . ')?)(?!\p{L})/iu',
            '/(?<!\p{L})(' . $word . ')(?=\s+(?:piso|planta|puerta)(?!\p{L}))/iu',
        ];
        foreach ($patterns as $pattern) {
            $out = preg_replace_callback($pattern, static function (array $m): string {
                $pieces = preg_split('/\s+/u', $m[1]) ?: [];

                return implode(' ', array_map(static function (string $p): string {
                    return self::ORDINALS[self::fold($p)] ?? $p;
                }, $pieces));
            }, $text);
            $text = is_string($out) ? $out : $text;
        }

        return $text;
    }

    private static function fold(string $text): string
    {
        return strtr(mb_strtolower($text, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
    }
}
