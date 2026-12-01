<?php
/**
 * AIFEC — PrestaShop sync: la tienda de origen.
 *
 * La base de datos del origen se abre SIEMPRE por el importador (solo lectura: Database rechaza todo lo que no sea SELECT).
 * La clave de lo importado es la del lector de la importación, así que lo ya traído se reconoce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\PrestashopSync;

use Aifec\Kernel\App;
use Aifec\Modules\Import\Readers\PrestaShop\Database;
use Aifec\Modules\Import\Readers\PrestaShop\DbReader;

final class Source
{
    /** @var App */
    private $app;

    /** @var ?Database */
    private $database;

    /** @var ?string */
    private $key;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /** Un interruptor del plugin. Todos nacen apagados. */
    public function on(string $flag): bool
    {
        return $this->app->settings()->bool('prestashop_sync.' . $flag, false);
    }

    public function setting(string $name, string $default = ''): string
    {
        return trim($this->app->settings()->str('prestashop_sync.' . $name, $default));
    }

    public function configured(): bool
    {
        $db = $this->db();

        return $db['host'] !== '' && $db['name'] !== '' && $db['user'] !== '' && $db['password'] !== '';
    }

    /**
     * @return array{host:string,port:int,name:string,user:string,password:string}
     */
    public function db(): array
    {
        return [
            'host' => $this->setting('db_host', '127.0.0.1'),
            'port' => (int) ($this->setting('db_port', '3306') ?: '3306'),
            'name' => $this->setting('db_name'),
            'user' => $this->setting('db_user'),
            'password' => (string) $this->app->secret('prestashop_sync.db_password'),
        ];
    }

    public function shop(): int
    {
        return max(1, (int) $this->setting('shop', '1'));
    }

    /**
     * La configuración del lector del importador.
     *
     * @return array<string,mixed>
     */
    public function config(): array
    {
        return [
            'prefix' => $this->setting('prefix', 'ps_'),
            'shop' => (string) $this->shop(),
            'base_url' => rtrim($this->setting('base_url'), '/'),
            'files' => '',
            'cookie_key' => '',
            'timezone' => $this->app->site()->timezone(),
        ];
    }

    public function database(): Database
    {
        if ($this->database === null) {
            $this->database = new Database($this->app->service('import')->connections()->openPdo($this->db()), (string) $this->config()['prefix']);
        }

        return $this->database;
    }

    /**
     * La clave con la que la importación apunta lo traído («base de datos:prefijo:tienda»). La da el propio lector: la de
     * ImportService::sourceKey() es otra, y con ella no se reconoce nada de lo importado.
     */
    public function sourceKey(): string
    {
        if ($this->key === null) {
            $reader = new DbReader($this->app->service('import')->connections()->openPdo($this->db()), $this->config());
            $this->key = substr($reader->key(), 0, 60);
        }

        return $this->key;
    }

    /** La categoría de aquí que es la portada de la tienda de origen («Inicio»), o null. */
    /** El nombre completo de una tabla del origen. */
    public static function table(Database $db, string $name): string
    {
        return $db->t($name);
    }

    public function rootCategory(): ?int
    {
        $db = $this->database();
        $rows = $db->rows('SELECT id_category FROM ' . self::table($db, 'shop') . ' WHERE id_shop = ?', [$this->shop()]);
        $id = (int) ($rows[0]['id_category'] ?? 0);

        return $this->mapped('categories')[(string) $id] ?? null;
    }

    /** Expresión que reconoce el nombre de la tienda de origen en un texto («todo-deporte», «Todo Deporte»…), o null. */
    public function namePattern(): ?string
    {
        $host = (string) preg_replace('/^www\./i', '', (string) parse_url($this->setting('base_url'), PHP_URL_HOST));
        $parts = array_values(array_filter(preg_split('/[-_]+/', explode('.', $host)[0]) ?: []));
        if ($parts === []) {
            return null;
        }
        // Un nombre de una sola palabra puede ser una palabra corriente: se exige la dirección entera.
        if (count($parts) === 1) {
            return preg_quote($host, '#');
        }

        return implode('[\s\-_]?', array_map(static function (string $part): string {
            return preg_quote($part, '#');
        }, $parts));
    }

    /** Hay una migración en marcha o en pausa: el plugin espera. */
    public function importRunning(): bool
    {
        return $this->app->service('import')->runs()->open() !== null;
    }

    /**
     * Lo importado de un tipo: id en el origen => id aquí.
     *
     * @return array<string,int>
     */
    public function mapped(string $type): array
    {
        $out = [];
        $rows = $this->app->db()->select(
            "SELECT source_id, local_id FROM {import_map} WHERE source = 'prestashop' AND source_key = ? AND type = ?",
            [$this->sourceKey(), $type]
        );
        foreach ($rows as $row) {
            $out[(string) $row['source_id']] = (int) $row['local_id'];
        }

        return $out;
    }
}
