<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Writes a whole MySQL / MariaDB database to a .sql.gz file that phpMyAdmin or the mysql client can
 * import. Plain PHP on purpose: shared hosting may have no mysqldump or not allow starting programs.
 * Reads one consistent snapshot over a connection of its own and changes nothing in the database.
 */
class DatabaseDumper
{
    const END_MARK = '-- Backup complete';
    private const INSERT_BYTES = 500000;

    /** @return array{tables: int, rows: int} */
    public function dump(array $connection, string $file): array
    {
        $name = 'db_backup_reader';
        config(["database.connections.{$name}" => $connection]);
        DB::purge($name);
        $pdo = DB::connection($name)->getPdo();
        $gz = gzopen($file, 'wb6');
        if (!$gz) {
            DB::purge($name);
            throw new RuntimeException('Cannot write the backup file ' . $file);
        }

        try {
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
            $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
            $pdo->exec("SET SESSION sql_mode = '', time_zone = '+00:00'");
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');

            $this->write($gz, '-- Carnival panel database backup, ' . date('Y-m-d H:i:s') . "\n"
                . "-- Importing this file REPLACES the tables in the database you import it into.\n\n"
                . "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

            $tables = $views = [];
            foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$table, $type]) {
                $type === 'VIEW' ? $views[] = $table : $tables[] = $table;
            }

            $rows = 0;
            foreach ($tables as $table) {
                $rows += $this->table($pdo, $gz, $table);
            }
            foreach ($views as $view) {
                $this->write($gz, 'DROP VIEW IF EXISTS ' . $this->name($view) . ";\n" . $this->withoutDefiner($this->createSql($pdo, 'VIEW', $view)) . ";\n\n");
            }
            $this->triggers($pdo, $gz);

            $this->write($gz, "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n" . self::END_MARK . "\n");
            $pdo->exec('COMMIT');
        } finally {
            $closed = gzclose($gz);
            DB::purge($name);
            config(["database.connections.{$name}" => null]);
        }
        if (!$closed || !$this->complete($file)) {
            throw new RuntimeException('The backup file is not complete (is the disk full?).');
        }

        return ['tables' => count($tables), 'rows' => $rows];
    }

    /** The file can be unpacked to its last line. */
    public function complete(string $file): bool
    {
        $gz = @gzopen($file, 'rb');
        if (!$gz) {
            return false;
        }
        $tail = '';
        while (!gzeof($gz)) {
            $part = gzread($gz, 262144);
            if ($part === false || $part === '') {
                break;
            }
            $tail = substr($tail . $part, -200);
        }
        gzclose($gz);

        return substr(rtrim($tail), -strlen(self::END_MARK)) === self::END_MARK;
    }

    private function table(PDO $pdo, $gz, string $table): int
    {
        $this->write($gz, 'DROP TABLE IF EXISTS ' . $this->name($table) . ";\n" . $this->createSql($pdo, 'TABLE', $table) . ";\n\n");

        $columns = $kinds = [];
        foreach ($pdo->query('SHOW COLUMNS FROM ' . $this->name($table))->fetchAll(PDO::FETCH_ASSOC) as $c) {
            if (preg_match('/\b(GENERATED|VIRTUAL|PERSISTENT|STORED)\b/i', $c['Extra']) && stripos($c['Extra'], 'DEFAULT_GENERATED') === false) {
                continue;   // the database works these out itself
            }
            $columns[] = $this->name($c['Field']);
            $kinds[] = preg_match('/blob|binary|geometry|point|polygon|linestring/i', $c['Type']) ? 'hex' : (stripos($c['Type'], 'bit') === 0 ? 'number' : 'text');
        }
        if (!$columns) {
            return 0;
        }

        // one row at a time, so a big table does not fill the memory
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $result = $pdo->query('SELECT ' . implode(', ', $columns) . ' FROM ' . $this->name($table));
        $start = 'INSERT INTO ' . $this->name($table) . ' (' . implode(', ', $columns) . ") VALUES\n";
        $sql = '';
        $count = 0;
        while ($row = $result->fetch(PDO::FETCH_NUM)) {
            $values = [];
            foreach ($row as $i => $v) {
                if ($v === null) {
                    $values[] = 'NULL';
                } elseif ($kinds[$i] === 'hex') {
                    $values[] = $v === '' ? "''" : '0x' . bin2hex($v);
                } else {
                    $values[] = $kinds[$i] === 'number' ? (string) (int) $v : $pdo->quote($v);
                }
            }
            $sql .= ($sql === '' ? $start : ",\n") . '(' . implode(', ', $values) . ')';
            $count++;
            if (strlen($sql) > self::INSERT_BYTES) {
                $this->write($gz, $sql . ";\n");
                $sql = '';
            }
        }
        $result->closeCursor();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        $this->write($gz, ($sql === '' ? '' : $sql . ";\n") . "\n");

        return $count;
    }

    private function triggers(PDO $pdo, $gz): void
    {
        foreach ($pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $create = $this->withoutDefiner($pdo->query('SHOW CREATE TRIGGER ' . $this->name($t['Trigger']))->fetch(PDO::FETCH_ASSOC)['SQL Original Statement']);
            $this->write($gz, "DELIMITER ;;\n{$create};;\nDELIMITER ;\n\n");
        }
    }

    private function createSql(PDO $pdo, string $type, string $name): string
    {
        return $pdo->query("SHOW CREATE {$type} " . $this->name($name))->fetch(PDO::FETCH_NUM)[1];
    }

    /** The user who made a view / trigger does not exist where the backup is restored. */
    private function withoutDefiner(string $sql): string
    {
        return preg_replace('/\sDEFINER\s*=\s*(`[^`]*`|\S+?)@(`[^`]*`|\S+)/i', '', $sql, 1);
    }

    private function name(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    private function write($gz, string $text): void
    {
        if ($text !== '' && gzwrite($gz, $text) !== strlen($text)) {
            throw new RuntimeException('Could not write the backup file (is the disk full?).');
        }
    }
}
