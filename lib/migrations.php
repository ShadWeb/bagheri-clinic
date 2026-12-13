<?php
declare(strict_types=1);

/** Declarative, signed release migrations; no uploaded PHP migration is executed. */
function app_migrations(): array
{
    return [[
        'id' => 1, 'name' => 'system metadata',
        'sqlite' => ["CREATE TABLE IF NOT EXISTS system_meta (skey TEXT PRIMARY KEY, svalue TEXT NOT NULL)"],
        'mysql' => ["CREATE TABLE IF NOT EXISTS system_meta (skey VARCHAR(64) NOT NULL PRIMARY KEY, svalue TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"],
    ]];
}

function app_migrate(PDO $pdo, string $driver, array $migrations): void
{
    $pdo->exec($driver === 'sqlite'
        ? 'CREATE TABLE IF NOT EXISTS schema_migrations (id INTEGER PRIMARY KEY, checksum TEXT NOT NULL, applied_at TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS schema_migrations (id INT UNSIGNED NOT NULL PRIMARY KEY, checksum CHAR(64) NOT NULL, applied_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $applied = $pdo->query('SELECT id, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
    $last = 0;
    foreach ($migrations as $migration) {
        if (!is_array($migration) || !is_int($migration['id'] ?? null) || $migration['id'] <= $last
            || !is_array($migration['sqlite'] ?? null) || !is_array($migration['mysql'] ?? null)) throw new RuntimeException('Invalid migration sequence.');
        $last = $migration['id'];
        $checksum = hash('sha256', json_encode($migration, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if (isset($applied[$last])) {
            if (!hash_equals((string) $applied[$last], $checksum)) throw new RuntimeException('An applied migration was modified.');
            continue;
        }
        $transaction = $driver === 'sqlite';
        try {
            if ($transaction) $pdo->beginTransaction();
            foreach ($migration[$driver] as $sql) {
                if (!is_string($sql) || trim($sql) === '' || strlen($sql) > 65536) throw new RuntimeException('Invalid migration SQL.');
                $pdo->exec($sql);
            }
            $pdo->prepare('INSERT INTO schema_migrations (id,checksum,applied_at) VALUES (?,?,?)')->execute([$last, $checksum, date('Y-m-d H:i:s')]);
            if ($transaction) $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // MySQL DDL commits implicitly; the updater restores the full snapshot.
            throw $e;
        }
    }
    if (array_diff(array_keys($applied), array_column($migrations, 'id'))) throw new RuntimeException('Release omits an applied migration.');
}
