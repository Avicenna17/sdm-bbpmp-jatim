<?php

declare(strict_types=1);

namespace Tests\Support\Pak;

use Illuminate\Database\Connection;
use RuntimeException;
use Throwable;

/** Test-only database guard; Docker ownership must be verified separately on the host. */
final class Phase03aMariaDbSafety
{
    public const CONFIG_CACHE = 'bootstrap/cache/phase03a-mariadb-test-config.php';

    private const ENVIRONMENT = [
        'APP_ENV' => 'testing',
        'APP_CONFIG_CACHE' => self::CONFIG_CACHE,
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '33318',
        'DB_DATABASE' => 'sdm_pak_phase03a_test',
        'DB_USERNAME' => 'pak_phase03a_runner',
        'DB_URL' => '',
        'DB_SOCKET' => '',
        'PAK_DISPOSABLE_DB' => 'sdm_pak_phase03a_test',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
    ];

    /** Pure environment/filesystem checks: no Laravel boot or database connection. */
    public static function assertEnvironment(): void
    {
        foreach (self::ENVIRONMENT as $name => $expected) {
            if (getenv($name) !== $expected) {
                self::reject('process environment '.$name);
            }
            self::assertEnvironmentCopies($name, $expected);
        }
        $password = getenv('DB_PASSWORD');
        if (! is_string($password) || trim($password) === '') {
            self::reject('nonblank process DB_PASSWORD required');
        }
        self::assertEnvironmentCopies('DB_PASSWORD', $password);

        $root = dirname(__DIR__, 3);
        foreach (['bootstrap/cache/config.php', self::CONFIG_CACHE] as $relativePath) {
            $path = $root.'/'.$relativePath;
            if (file_exists($path) || is_link($path)) {
                self::reject('cached configuration');
            }
        }
    }

    /** Called before RefreshDatabase; recheck every time, never cache a successful identity. */
    public static function assertSafeConnection(Connection $connection): void
    {
        self::assertEnvironment();
        if (! app()->environment('testing') || config('database.default') !== 'mysql'
            || $connection->getName() !== 'mysql' || $connection->getDriverName() !== 'mysql') {
            self::reject('resolved environment/connection');
        }
        $expectedCachePath = str_replace('\\', '/', dirname(__DIR__, 3).'/'.self::CONFIG_CACHE);
        if (str_replace('\\', '/', app()->getCachedConfigPath()) !== $expectedCachePath || app()->configurationIsCached()) {
            self::reject('resolved config-cache path');
        }

        $resolved = $connection->getConfig();
        $configured = config('database.connections.mysql');
        if (! is_array($configured) || $connection->getRawReadPdo() !== null) {
            self::reject('connection configuration/read PDO override');
        }
        foreach (['host' => '127.0.0.1', 'database' => 'sdm_pak_phase03a_test', 'username' => 'pak_phase03a_runner'] as $key => $expected) {
            if (($resolved[$key] ?? null) !== $expected) {
                self::reject('resolved '.$key);
            }
        }
        if (! in_array($resolved['port'] ?? null, [33318, '33318'], true)
            || $connection->getDatabaseName() !== 'sdm_pak_phase03a_test') {
            self::reject('resolved port/database');
        }
        foreach (['url', 'unix_socket'] as $key) {
            if (! in_array($resolved[$key] ?? null, [null, ''], true)
                || ! in_array($configured[$key] ?? null, [null, ''], true)) {
                self::reject('resolved '.$key);
            }
        }
        // A replica or separate write endpoint would invalidate a read-only identity proof.
        foreach (['read', 'write'] as $key) {
            if (array_key_exists($key, $resolved) || array_key_exists($key, $configured)) {
                self::reject('read/write endpoint override');
            }
        }
        if (! is_string($resolved['password'] ?? null) || trim($resolved['password']) === ''
            || $resolved['password'] !== getenv('DB_PASSWORD')) {
            self::reject('resolved disposable password');
        }

        try {
            // Use the write PDO of this exact Laravel connection, also used by schema operations.
            $server = $connection->selectOne(
                'SELECT DATABASE() AS database_name, VERSION() AS server_version, '
                .'@@SESSION.foreign_key_checks AS foreign_key_checks, '
                .'@@SESSION.default_storage_engine AS default_storage_engine, '
                .'@@SESSION.tx_isolation AS transaction_isolation, @@SESSION.sql_mode AS sql_mode, '
                .'@@SESSION.collation_database AS database_collation, '
                .'@@explicit_defaults_for_timestamp AS explicit_defaults_for_timestamp',
                [], false,
            );
            $nonInnoDb = $connection->selectOne(
                "SELECT COUNT(*) AS table_count FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND (ENGINE IS NULL OR UPPER(ENGINE) <> 'INNODB')",
                [], false,
            );
        } catch (Throwable) {
            // Do not expose connection credentials or driver exception payloads.
            self::reject('server metadata unavailable');
        }
        if (($server->database_name ?? null) !== 'sdm_pak_phase03a_test'
            || ! is_string($server->server_version ?? null)
            || ! preg_match('/\A10\.5\.10-MariaDB(?:-|\z)/', $server->server_version)) {
            self::reject('server database/version');
        }
        if (! in_array($server->foreign_key_checks ?? null, [1, '1'], true)
            || strtoupper($server->default_storage_engine ?? '') !== 'INNODB'
            || ! in_array($nonInnoDb->table_count ?? null, [0, '0'], true)) {
            self::reject('foreign keys/InnoDB');
        }
        if (($server->transaction_isolation ?? null) !== 'REPEATABLE-READ') {
            self::reject('transaction isolation');
        }
        $sqlMode = $server->sql_mode ?? null;
        if (! is_string($sqlMode) || ! array_intersect(explode(',', strtoupper($sqlMode)), ['STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES'])) {
            self::reject('strict SQL mode');
        }
        if (! is_string($server->database_collation ?? null) || $server->database_collation === ''
            || $server->database_collation !== ($resolved['collation'] ?? null)) {
            self::reject('database collation');
        }
        // Both documented boolean settings are observable; do not silently normalize server behavior.
        if (! in_array($server->explicit_defaults_for_timestamp ?? null, [0, 1, '0', '1'], true)) {
            self::reject('explicit_defaults_for_timestamp');
        }

        // Bounded server metadata only: no password, source rows, SQL, or exception trace.
        fwrite(STDOUT, 'PHASE03A_MARIADB_PREFLIGHT '.json_encode([
            'database' => $server->database_name,
            'server_version' => $server->server_version,
            'foreign_key_checks' => (int) $server->foreign_key_checks,
            'default_storage_engine' => $server->default_storage_engine,
            'transaction_isolation' => $server->transaction_isolation,
            'sql_mode' => $sqlMode,
            'database_collation' => $server->database_collation,
            'explicit_defaults_for_timestamp' => (int) $server->explicit_defaults_for_timestamp,
        ], JSON_THROW_ON_ERROR).PHP_EOL);
    }

    private static function assertEnvironmentCopies(string $name, string $expected): void
    {
        foreach ([$_ENV, $_SERVER] as $environment) {
            if (array_key_exists($name, $environment) && $environment[$name] !== $expected) {
                self::reject('conflicting environment '.$name);
            }
        }
    }

    private static function reject(string $reason): never
    {
        throw new RuntimeException('PHASE03A_MARIADB_SAFETY: '.$reason.'. No destructive lifecycle authorized.');
    }
}
