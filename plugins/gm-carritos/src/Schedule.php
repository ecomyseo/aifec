<?php
/**
 * AIFEC — GM abandoned carts: a qué hora se puede escribir (horario y festivos, en la hora de la tienda).
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;

final class Schedule
{
    public static function zone(App $app): \DateTimeZone
    {
        try {
            return new \DateTimeZone($app->site()->timezone());
        } catch (\Exception $e) {
            return new \DateTimeZone('Europe/Madrid');
        }
    }

    public static function local(App $app, int $ts): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . $ts))->setTimezone(self::zone($app));
    }

    /** El primer momento, desde $ts, que cae dentro del horario de envío y no es festivo. */
    public static function adjust(App $app, int $ts): int
    {
        [$start, $end] = Config::window($app);
        $holidays = Config::str($app, 'holidays');
        $moment = self::local($app, $ts);
        for ($i = 0; $i < 30; $i++) {
            $hour = (int) $moment->format('G');
            if (self::isHoliday($holidays, $moment)) {
                $moment = $moment->modify('+1 day')->setTime($start, 0);
            } elseif ($hour < $start) {
                $moment = $moment->setTime($start, 0);
            } elseif ($hour >= $end) {
                $moment = $moment->modify('+1 day')->setTime($start, 0);
            } else {
                break;
            }
        }

        return $moment->getTimestamp();
    }

    public static function allowed(App $app, int $ts): bool
    {
        return self::adjust($app, $ts) === $ts;
    }

    /** Festivo: los de la lista (mes-día o año-mes-día) y, siempre, Viernes Santo, Domingo y Lunes de Pascua. */
    public static function isHoliday(string $list, \DateTimeImmutable $day): bool
    {
        foreach (explode(',', $list) as $entry) {
            $entry = trim($entry);
            if ($entry !== '' && ($entry === $day->format('m-d') || $entry === $day->format('Y-m-d'))) {
                return true;
            }
        }
        $easter = self::easter((int) $day->format('Y'), $day->getTimezone());
        $today = $day->format('Y-m-d');
        foreach (['-2 days', '+0 days', '+1 day'] as $shift) {
            if ($easter->modify($shift)->format('Y-m-d') === $today) {
                return true;
            }
        }

        return false;
    }

    /** Domingo de Pascua (algoritmo gregoriano), sin depender de la extensión «calendar». */
    public static function easter(int $year, \DateTimeZone $zone): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $date = (($h + $l - 7 * $m + 114) % 31) + 1;

        return (new \DateTimeImmutable('now', $zone))->setDate($year, $month, $date)->setTime(12, 0);
    }
}
