<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Search;

use Aifec\Kernel\App;
use Aifec\Kernel\Response;
use Aifec\Kernel\Tally;
use Aifec\Search\Tokenizer;

/**
 * El registro de búsquedas (tabla search_log): una fila por día, idioma y consulta normalizada con las veces que se hizo.
 *
 * NUNCA guarda quién busca: ni persona, ni dirección IP, ni sesión. Y tampoco guarda lo que parezca un dato personal escrito en
 * el buscador (un correo, un teléfono con separadores).
 *
 * La página de resultados no escribe en la tabla: deja un apunte en la respuesta (defer) y la tarea «search.tally» los suma
 * (flush). Las lecturas del panel y la limpieza suman antes lo pendiente.
 */
final class QueryLog
{
    /** Largo máximo de la consulta que se guarda. */
    private const MAX_PHRASE = 120;

    /** Días que se conserva el registro. */
    public const KEEP_DAYS = 90;

    /** @var App */
    private $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /**
     * Lo que escribe alguien en el buscador y que parece un dato personal: no se guarda.
     */
    public static function looksPersonal(string $query): bool
    {
        if (strpos($query, '@') !== false) {
            return true;
        }

        return preg_match('/^\+?\d[\d\s().-]{7,}\d$/', trim($query)) === 1 && preg_match('/[\s().-]/', trim($query)) === 1;
    }

    /** Cómo puede acabar una búsqueda: con resultados exactos, con una propuesta relajada, con productos relacionados, con nada o con la respuesta de una pregunta de la tienda. */
    public const OUTCOMES = ['exact', 'relaxed', 'related', 'none', 'shop'];

    /**
     * Apunta una búsqueda. $missed: la tienda no encontró nada que encajara (0 resultados, o resultados que no convencen).
     * $outcome: cómo acabó (uno de OUTCOMES; vacío = no se sabe).
     */
    public function record(string $query, string $lang, int $found, bool $missed, string $outcome = ''): void
    {
        $phrase = $this->phraseOf($query, $lang);
        if ($phrase !== '') {
            $this->add($this->day(0), $lang, $phrase, 1, $found, $missed, $outcome);
        }
    }

    /**
     * Corrige cómo acabó una búsqueda ya apuntada hoy, sin sumarla otra vez: la página la apuntó sin la ayuda de la IA y la
     * ayuda, que llega después (/buscar/significado.json), la ha mejorado. Si hoy no estaba apuntada, no hace nada.
     */
    public function amend(string $query, string $lang, int $found, bool $missed, string $outcome = ''): void
    {
        $phrase = $this->phraseOf($query, $lang);
        if ($phrase !== '') {
            $this->add($this->day(0), $lang, $phrase, 0, $found, $missed, $outcome);
        }
    }

    /**
     * Deja apuntada una búsqueda y sus tipos de filtro en la respuesta, sin tocar la base de datos: se suman después (flush).
     * Lo que parece un dato personal no llega a escribirse en ningún sitio.
     *
     * @param array{total:int,missed:bool,outcome:string} $sum
     * @param string[]                                    $kinds
     * @param bool                                        $amend solo corrige cómo acabó una búsqueda ya contada (ver amend)
     */
    public function defer(Response $response, string $query, string $lang, array $sum, array $kinds, bool $amend = false): void
    {
        $phrase = $this->phraseOf($query, $lang);
        $kinds = array_values($this->cleanKinds($kinds));
        if ($phrase === '' && $kinds === []) {
            return;
        }
        $response->tally('search', [
            'q' => $phrase,
            'l' => $lang,
            'f' => (int) $sum['total'],
            'm' => $sum['missed'] ? 1 : 0,
            'o' => (string) $sum['outcome'],
            'k' => $kinds,
            'a' => $amend ? 1 : 0,
        ]);
    }

    /**
     * Suma a las tablas lo que las páginas dejaron apuntado. Devuelve cuántos apuntes había.
     */
    public function flush(): int
    {
        return Tally::drain($this->app->site(), 'search', function (array $rows): void {
            $this->app->db()->transaction(function () use ($rows): void {
                $this->sum($rows);
            });
        });
    }

    /**
     * @param array<int,array<string,mixed>> $rows apuntes de defer(), en orden
     */
    private function sum(array $rows): void
    {
        $phrases = [];
        $filters = [];
        foreach ($rows as $row) {
            $lang = (string) ($row['l'] ?? '');
            if ($lang === '' || !isset($row['t'])) {
                continue;
            }
            $day = substr($this->app->clock()->sql((int) $row['t']), 0, 10);
            foreach ($this->cleanKinds((array) ($row['k'] ?? [])) as $kind) {
                $id = $day . "\n" . $lang . "\n" . $kind;
                $filters[$id] = [$day, $lang, $kind, ($filters[$id][3] ?? 0) + 1];
            }
            $phrase = mb_substr((string) ($row['q'] ?? ''), 0, self::MAX_PHRASE, 'UTF-8');
            if ($phrase === '') {
                continue;
            }
            $id = $day . "\n" . $lang . "\n" . $phrase;
            $hits = ($phrases[$id][3] ?? 0) + (empty($row['a']) ? 1 : 0);
            // Cómo acabó lo dice el último apunte.
            $phrases[$id] = [$day, $lang, $phrase, $hits, (int) ($row['f'] ?? 0), !empty($row['m']), (string) ($row['o'] ?? '')];
        }
        foreach ($phrases as $one) {
            $this->add(...$one);
        }
        foreach ($filters as $one) {
            $this->addFilter(...$one);
        }
    }

    /** Suma $hits veces a la fila de ese día; con 0 solo corrige cómo acabó, y si no hay fila no hace nada. */
    private function add(string $day, string $lang, string $phrase, int $hits, int $found, bool $missed, string $outcome): void
    {
        $outcome = in_array($outcome, self::OUTCOMES, true) ? $outcome : '';
        $db = $this->app->db();
        $sql = 'UPDATE {search_log} SET hits = hits + ?, found = ?, missed = ?, outcome = ? WHERE day = ? AND lang = ? AND phrase = ?';
        $params = [$hits, $found, $missed ? 1 : 0, $outcome, $day, $lang, $phrase];
        if ($db->run($sql, $params) > 0 || $hits === 0) {
            return;
        }
        try {
            $db->insert('search_log', ['day' => $day, 'lang' => $lang, 'phrase' => $phrase, 'hits' => $hits, 'found' => $found, 'missed' => $missed ? 1 : 0, 'outcome' => $outcome]);
        } catch (\Throwable $e) {
            // Otra petición la dio de alta a la vez: se suma a la suya.
            $db->run($sql, $params);
        }
    }

    private function addFilter(string $day, string $lang, string $kind, int $hits): void
    {
        $db = $this->app->db();
        $sql = 'UPDATE {search_filters} SET hits = hits + ? WHERE day = ? AND lang = ? AND kind = ?';
        if ($db->run($sql, [$hits, $day, $lang, $kind]) > 0) {
            return;
        }
        try {
            $db->insert('search_filters', ['day' => $day, 'lang' => $lang, 'kind' => $kind, 'hits' => $hits]);
        } catch (\Throwable $e) {
            // Otra petición la dio de alta a la vez: se suma a la suya.
            $db->run($sql, [$hits, $day, $lang, $kind]);
        }
    }

    /** La consulta tal como se guarda, o '' si parece un dato personal o no queda nada. */
    private function phraseOf(string $query, string $lang): string
    {
        if (self::looksPersonal($query)) {
            return '';
        }

        return mb_substr((new Tokenizer($lang))->normalize($query), 0, self::MAX_PHRASE, 'UTF-8');
    }

    /**
     * @param array<int,mixed> $kinds
     *
     * @return array<string,string>
     */
    private function cleanKinds(array $kinds): array
    {
        $clean = [];
        foreach (array_slice(array_unique($kinds), 0, 12) as $kind) {
            $kind = substr((string) preg_replace('/[^a-z_]/', '', strtolower((string) $kind)), 0, 20);
            if ($kind !== '') {
                $clean[$kind] = $kind;
            }
        }

        return $clean;
    }

    /**
     * Cuántas búsquedas acabaron de cada manera en los últimos días: exact, relaxed, related y none (con 0 las que no tengan ninguna).
     * Las de antes de esta versión (sin dato) y las preguntas de la tienda no cuentan.
     *
     * @return array<string,int>
     */
    public function outcomeStats(int $days): array
    {
        $this->flush();
        $out = ['exact' => 0, 'relaxed' => 0, 'related' => 0, 'none' => 0];
        $rows = $this->app->db()->select(
            'SELECT outcome, SUM(hits) AS hits FROM {search_log} WHERE day >= ? AND outcome IN (?, ?, ?, ?) GROUP BY outcome',
            [$this->day(max(1, $days) * 86400), 'exact', 'relaxed', 'related', 'none']
        );
        foreach ($rows as $row) {
            $out[(string) $row['outcome']] = (int) $row['hits'];
        }

        return $out;
    }

    /**
     * Las consultas que acabaron sin nada (ni exacto, ni propuesta, ni relacionados) más repetidas de los últimos días.
     *
     * @return array<int,array{phrase:string,lang:string,hits:int}>
     */
    public function unanswered(int $days, int $limit = 20): array
    {
        $this->flush();
        $rows = $this->app->db()->select(
            "SELECT phrase, lang, SUM(hits) AS hits FROM {search_log} WHERE day >= ? AND outcome = 'none' GROUP BY lang, phrase ORDER BY SUM(hits) DESC, phrase ASC LIMIT ?",
            [$this->day(max(1, $days) * 86400), max(1, $limit)]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['phrase' => (string) $row['phrase'], 'lang' => (string) $row['lang'], 'hits' => (int) $row['hits']];
        }

        return $out;
    }

    /**
     * Apunta qué tipos de filtro se entendieron en una búsqueda (precio, color, categoría…; «ai» si ayudó la IA). Solo el tipo y
     * las veces: ni la frase ni nada de quien busca.
     *
     * @param string[] $kinds
     */
    public function recordFilters(string $lang, array $kinds): void
    {
        $clean = $this->cleanKinds($kinds);
        if ($clean === []) {
            return;
        }
        // Una sola consulta suma a todos los tipos que ya tienen fila de hoy; solo los que faltan cuestan algo más.
        $db = $this->app->db();
        $day = $this->day(0);
        $params = [$day, $lang];
        $in = $db->in(array_values($clean), $params);
        $changed = $db->run('UPDATE {search_filters} SET hits = hits + 1 WHERE day = ? AND lang = ? AND kind IN (' . $in . ')', $params);
        if ($changed >= count($clean)) {
            return;
        }
        $have = array_map('strval', $db->column('SELECT kind FROM {search_filters} WHERE day = ? AND lang = ?', [$day, $lang]));
        foreach ($clean as $kind) {
            if (in_array($kind, $have, true)) {
                continue;
            }
            try {
                $db->insert('search_filters', ['day' => $day, 'lang' => $lang, 'kind' => $kind, 'hits' => 1]);
            } catch (\Throwable $e) {
                // Otra petición la dio de alta a la vez: se suma a la suya.
                $db->run('UPDATE {search_filters} SET hits = hits + 1 WHERE day = ? AND lang = ? AND kind = ?', [$day, $lang, $kind]);
            }
        }
    }

    /**
     * Qué filtros se entienden más en los últimos días: tipo => veces.
     *
     * @return array<string,int>
     */
    public function filterStats(int $days): array
    {
        $this->flush();
        $out = [];
        $rows = $this->app->db()->select(
            'SELECT kind, SUM(hits) AS hits FROM {search_filters} WHERE day >= ? GROUP BY kind ORDER BY SUM(hits) DESC, kind ASC',
            [$this->day(max(1, $days) * 86400)]
        );
        foreach ($rows as $row) {
            $out[(string) $row['kind']] = (int) $row['hits'];
        }

        return $out;
    }

    /**
     * Las consultas más repetidas de los últimos días.
     *
     * @return array<int,array{phrase:string,lang:string,hits:int,found:int,missed:bool}>
     */
    public function top(int $days, bool $onlyMissed, int $limit = 50): array
    {
        $this->flush();
        $params = [$this->day(max(1, $days) * 86400)];
        $sql = 'SELECT phrase, lang, SUM(hits) AS hits, MAX(found) AS found, MAX(missed) AS missed FROM {search_log} WHERE day >= ?';
        if ($onlyMissed) {
            $sql .= ' AND missed = 1';
        }
        $sql .= ' GROUP BY lang, phrase ORDER BY SUM(hits) DESC, phrase ASC LIMIT ?';
        $params[] = max(1, $limit);
        $out = [];
        foreach ($this->app->db()->select($sql, $params) as $row) {
            $out[] = ['phrase' => (string) $row['phrase'], 'lang' => (string) $row['lang'], 'hits' => (int) $row['hits'], 'found' => (int) $row['found'], 'missed' => (int) $row['missed'] === 1];
        }

        return $out;
    }

    /**
     * Las consultas con resultado más repetidas del último mes que empiezan por un prefijo ya normalizado (sin comodines).
     *
     * @return string[]
     */
    public function popular(string $lang, string $prefix, int $limit): array
    {
        $params = [$lang, $this->day(30 * 86400)];
        $sql = 'SELECT phrase FROM {search_log} WHERE lang = ? AND day >= ? AND missed = 0';
        if ($prefix !== '') {
            $sql .= ' AND phrase LIKE ?';
            $params[] = $prefix . '%';
        }
        $sql .= ' GROUP BY phrase ORDER BY SUM(hits) DESC, phrase ASC LIMIT ?';
        $params[] = max(1, $limit);

        return array_map('strval', $this->app->db()->column($sql, $params));
    }

    /** Borra lo anterior a KEEP_DAYS días. Devuelve cuántas filas quitó. */
    public function purge(): int
    {
        $this->flush();
        $day = $this->day(self::KEEP_DAYS * 86400);
        $this->app->db()->run('DELETE FROM {search_filters} WHERE day < ?', [$day]);

        return $this->app->db()->run('DELETE FROM {search_log} WHERE day < ?', [$day]);
    }

    /** El día (Y-m-d, UTC) de hace tantos segundos. */
    private function day(int $secondsAgo): string
    {
        return substr($this->app->clock()->sql($this->app->clock()->now() - $secondsAgo), 0, 10);
    }
}
