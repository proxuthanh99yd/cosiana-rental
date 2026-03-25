<?php

declare(strict_types=1);

namespace Cosiana\Database;

class Schema
{
    private \wpdb $wpdb;
    private string $migrationTable;
    private string $tablePrefix;

    public function __construct(\wpdb $wpdb, string $pluginPrefix = 'cosiana_')
    {
        $this->wpdb = $wpdb;
        $this->tablePrefix = $wpdb->prefix . $pluginPrefix;
        $this->migrationTable = $this->tablePrefix . 'migrations';
    }

    public function run(): void
    {
        $this->ensureMigrationTable();
        $ran = $this->getRanMigrations();
        $migrations = $this->loadMigrations();

        foreach ($migrations as $migration) {
            $version = $migration->version();
            if (in_array($version, $ran, true)) {
                continue;
            }

            $migration->setPrefix($this->tablePrefix);
            $sql = $migration->up();
            if (stripos($sql, 'CREATE TABLE') !== false) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                dbDelta($sql);
            } else {
                $this->runStatements($sql);
            }

            $this->recordMigration($version, get_class($migration));
        }
    }

    public function dropAll(): void
    {
        $migrations = array_reverse($this->loadMigrations());
        foreach ($migrations as $migration) {
            $migration->setPrefix($this->tablePrefix);
            $down = $migration->down();
            if ($down !== '') {
                $this->wpdb->query($down);
            }
        }
        $this->wpdb->query("DROP TABLE IF EXISTS {$this->migrationTable}");
    }

    private function ensureMigrationTable(): void
    {
        $charset = $this->wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$this->migrationTable} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            version varchar(10) NOT NULL,
            migration varchar(255) NOT NULL,
            ran_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY version (version)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * @return string[]
     */
    private function getRanMigrations(): array
    {
        $table = $this->migrationTable;

        $tableExists = $this->wpdb->get_var(
            $this->wpdb->prepare("SHOW TABLES LIKE %s", $table)
        );

        if (!$tableExists) {
            return [];
        }

        return $this->wpdb->get_col("SELECT version FROM {$table} ORDER BY version ASC");
    }

    /**
     * @return Migration[]
     */
    private function loadMigrations(): array
    {
        $dir = __DIR__ . '/Migrations';
        if (!is_dir($dir)) {
            return [];
        }

        $migrations = [];
        $files = glob($dir . '/Migration_*.php');
        if ($files === false) {
            return [];
        }

        sort($files);

        foreach ($files as $file) {
            $className = 'Cosiana\\Database\\Migrations\\' . pathinfo($file, PATHINFO_FILENAME);
            if (!class_exists($className)) {
                require_once $file;
            }
            if (class_exists($className)) {
                $migrations[] = new $className();
            }
        }

        return $migrations;
    }

    private function recordMigration(string $version, string $className): void
    {
        $this->wpdb->insert($this->migrationTable, [
            'version'   => $version,
            'migration' => $className,
            'ran_at'    => current_time('mysql', true),
        ]);
    }

    /**
     * Run one or more SQL statements separated by semicolons.
     */
    private function runStatements(string $sql): void
    {
        $statements = array_filter(
            array_map('trim', explode(';', $sql)),
            fn(string $s): bool => $s !== '',
        );

        foreach ($statements as $statement) {
            $this->wpdb->query($statement);
        }
    }
}
