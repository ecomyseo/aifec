<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Plugins;

use Aifec\Autoload;
use Aifec\Kernel\App;

/**
 * El proceso aparte donde se ejecuta un plugin para comprobarlo: la consola de PHP, sin las variables de entorno de la
 * tienda, encerrada en el sitio de pruebas y el código (open_basedir) y sin funciones de red ni de procesos. Quien quiera
 * además otro usuario del sistema o la red cortada por el sistema operativo antepone su orden en «plugins.check_command».
 */
final class Worker
{
    private const SECONDS = 90;

    private const BLOCKED = [
        'exec', 'passthru', 'shell_exec', 'system', 'proc_open', 'popen', 'pcntl_exec', 'pcntl_fork', 'dl', 'putenv', 'symlink', 'link',
        'mail', 'fsockopen', 'pfsockopen', 'stream_socket_client', 'stream_socket_server', 'stream_socket_sendto', 'socket_create',
        'socket_create_pair', 'socket_connect', 'socket_import_stream', 'curl_init', 'curl_exec', 'curl_multi_init', 'curl_multi_exec',
        'dns_get_record', 'checkdnsrr', 'getmxrr', 'gethostbyname', 'gethostbynamel', 'gethostbyaddr', 'ftp_connect', 'ftp_ssl_connect',
        'ldap_connect', 'mysqli_connect', 'mysqli_real_connect', 'pg_connect', 'pg_pconnect',
    ];

    /**
     * Ejecuta las comprobaciones. Con «ran» a false no se llegó a ejecutar el plugin: este servidor no deja abrir el proceso.
     *
     * @param array<string,mixed> $manifest
     * @return array{ran:bool,reason:string,findings:array<int,array<string,mixed>>,measured:array<string,mixed>}
     */
    public static function run(Plugins $plugins, Sandbox $sandbox, string $id, array $manifest): array
    {
        $app = $plugins->app();
        $no = static function (string $reason): array {
            return ['ran' => false, 'reason' => $reason, 'findings' => [], 'measured' => []];
        };
        if (!function_exists('proc_open')) {
            return $no('proc_open is disabled');
        }
        $php = self::php($app);
        if ($php === '') {
            return $no('there is no PHP command line program (plugins.php_cli)');
        }
        $dir = $sandbox->dir();
        $spec = [
            'code' => Autoload::root(),
            'sandbox' => $sandbox->export(),
            'id' => $id,
            'manifest' => $manifest,
            'locale' => $app->i18n()->locale(),
        ];
        file_put_contents($dir . '/spec.json', (string) json_encode($spec));

        $allowed = [$dir];
        foreach (array_unique([Autoload::root(), rtrim(str_replace('\\', '/', $app->root()), '/')]) as $root) {
            $allowed[] = $root . '/core';
            $allowed[] = $root . '/modules';
        }
        $prefix = array_values(array_filter((array) $app->site()->get('plugins.check_command', []), 'is_string'));
        $command = array_merge($prefix, [$php]);
        // En la consola se usa el mismo php.ini que la está ejecutando.
        if (PHP_SAPI === 'cli' && php_ini_loaded_file() !== false) {
            array_push($command, '-c', (string) php_ini_loaded_file());
        }
        $ini = [
            'display_errors' => 'stderr',
            'disable_functions' => implode(',', self::BLOCKED),
            'allow_url_fopen' => '0',
            'allow_url_include' => '0',
            'ffi.enable' => '0',
            // Entre comillas: en un ini, el «;» que separa las rutas en Windows empezaría un comentario.
            'open_basedir' => '"' . implode(PATH_SEPARATOR, array_map(static function (string $p): string {
                return rtrim($p, '/') . '/';
            }, array_filter($allowed, 'is_dir'))) . '"',
            'sys_temp_dir' => $dir,
            'upload_tmp_dir' => $dir,
            'session.save_path' => $dir,
            'error_log' => $dir . '/php-error.log',
            'memory_limit' => '256M',
        ];
        foreach ($ini as $name => $value) {
            array_push($command, '-d', $name . '=' . $value);
        }
        array_push($command, str_replace('\\', '/', dirname(__DIR__)) . '/worker.php', $dir . '/spec.json');

        if ($prefix !== []) {
            // Otro usuario del sistema tiene que poder escribir en el sitio de pruebas, que solo tiene datos de mentira.
            Fs::openUp($dir);
        }

        $env = ['TMPDIR' => $dir, 'TMP' => $dir, 'TEMP' => $dir];
        foreach (['SystemRoot', 'PATH'] as $name) {
            if (getenv($name) !== false) {
                $env[$name] = (string) getenv($name);
            }
        }
        $pipes = [];
        $process = @proc_open($command, [['pipe', 'r'], ['file', $dir . '/stdout.log', 'w'], ['file', $dir . '/stderr.log', 'w']], $pipes, $dir, $env);
        if (!is_resource($process)) {
            return $no('the process could not be started');
        }
        fclose($pipes[0]);
        $until = microtime(true) + self::SECONDS;
        $timedOut = false;
        while (proc_get_status($process)['running']) {
            if (microtime(true) > $until) {
                $timedOut = true;
                proc_terminate($process, 9);
                break;
            }
            usleep(20000);
        }
        proc_close($process);

        $errors = trim((string) @file_get_contents($dir . '/stderr.log') . "\n" . (string) @file_get_contents($dir . '/stdout.log'));
        $errors = trim(substr(str_replace($dir, '…', $errors), -400));
        // Sin la marca de «listo» no se llegó al plugin: es el servidor el que no puede, no el plugin el que falla.
        if (!is_file($dir . '/ready')) {
            return $no($errors !== '' ? $errors : 'the process did not start the test shop');
        }
        $result = json_decode((string) @file_get_contents($dir . '/result.json'), true);
        if ($timedOut || !is_array($result) || !isset($result['findings'], $result['measured']) || !is_array($result['findings']) || !is_array($result['measured'])) {
            throw new \RuntimeException($timedOut ? 'the plugin did not finish in time' : ($errors !== '' ? $errors : 'the process ended without a result'));
        }
        $findings = [];
        foreach ($result['findings'] as $f) {
            if (is_array($f) && isset($f['rule'], $f['level'], $f['message'])) {
                $findings[] = [
                    'rule' => (string) $f['rule'],
                    'level' => $f['level'] === 'warning' ? 'warning' : 'error',
                    'message' => (string) $f['message'],
                    'file' => (string) ($f['file'] ?? ''),
                    'line' => (int) ($f['line'] ?? 0),
                ];
            }
        }

        return ['ran' => true, 'reason' => '', 'findings' => $findings, 'measured' => $result['measured']];
    }

    /** El programa de consola de PHP de la misma versión que esta, o vacío. */
    public static function php(App $app): string
    {
        $set = (string) $app->site()->get('plugins.php_cli', '');
        if ($set !== '') {
            return $set;
        }
        if (PHP_SAPI === 'cli') {
            return PHP_BINARY;
        }
        $exe = DIRECTORY_SEPARATOR === '\\' ? '.exe' : '';
        foreach (['php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'php' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION, 'php'] as $name) {
            $file = PHP_BINDIR . '/' . $name . $exe;
            if (@is_file($file) && @is_executable($file)) {
                return $file;
            }
        }

        return '';
    }
}
