<?php
/**
 * migrate.php — Database Migration Runner & Schema Installer
 * DT Brand's & Jai Hanuman Tex — Live Hostinger Production Engine
 */

class DatabaseMigrationRunner {
    private string $migrationsPath;
    private ?string $masterSqlFile;
    private ?\PDO $pdo = null;
    private bool $pdoExplicitlySet = false;

    public function __construct(string $migrationsPath = __DIR__ . '/migrations', ?string $masterSqlFile = null) {
        $this->migrationsPath = $migrationsPath;
        $this->masterSqlFile = ($masterSqlFile !== null) ? $masterSqlFile : (__DIR__ . '/arniya_master_production.sql');
    }

    public function getPDO(): ?\PDO {
        if ($this->pdoExplicitlySet || $this->pdo !== null) {
            return $this->pdo;
        }

        // Load .env if CLI environment variables are not exported
        $envFile = dirname(__DIR__) . '/.env';
        if (is_file($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                $v = trim(trim($v), "\"'");
                $existingValue = $k !== '' ? getenv($k) : false;
                if ($k !== '' && ($existingValue === false || $existingValue === '')) {
                    putenv("{$k}={$v}");
                }
            }
        }

        $host = getenv('DB_HOST') ?: 'localhost';
        $port = getenv('DB_PORT') ?: '3306';
        $dbName = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: '');
        $username = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: '');
        $password = getenv('DB_PASS') ?: (getenv('DB_PASSWORD') ?: '');

        if ($dbName === '' || $username === '') {
            throw new RuntimeException('Database name and username must be configured in the private environment.');
        }

        try {
            $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
            $initKey = defined('Pdo\\Mysql::ATTR_INIT_COMMAND') ? constant('Pdo\\Mysql::ATTR_INIT_COMMAND') : \PDO::MYSQL_ATTR_INIT_COMMAND;
            $options = [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
                $initKey => "SET NAMES utf8mb4"
            ];
            $this->pdo = new \PDO($dsn, $username, $password, $options);
        } catch (\PDOException $e) {
            $this->pdo = null;
        }

        return $this->pdo;
    }

    public function setPDO(?\PDO $pdo): void {
        $this->pdo = $pdo;
        $this->pdoExplicitlySet = true;
    }

    public function listMigrations(): array {
        if (!is_dir($this->migrationsPath)) {
            return [];
        }
        $files = scandir($this->migrationsPath);
        $migrations = [];
        foreach ($files as $file) {
            if (pathinfo($file, PATHINFO_EXTENSION) === 'sql' || pathinfo($file, PATHINFO_EXTENSION) === 'php') {
                $migrations[] = $file;
            }
        }
        sort($migrations);
        return $migrations;
    }

    public function status(): array {
        $all = $this->listMigrations();
        $report = [];
        foreach ($all as $m) {
            $report[] = [
                'migration' => $m,
                'status' => 'PENDING_OR_APPLIED',
                'file_path' => $this->migrationsPath . '/' . $m
            ];
        }
        return $report;
    }

    public function runMigrations(bool $runAll = true): array {
        $pdo = $this->getPDO();
        if ($pdo === null) {
            return ['status' => 'error', 'message' => 'Cannot connect to MySQL database'];
        }

        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $insertSql = ($driver === 'sqlite')
            ? "INSERT OR IGNORE INTO `_migrations` (`migration`) VALUES (?)"
            : "INSERT IGNORE INTO `_migrations` (`migration`) VALUES (?)";

        // Create migrations tracking table if not exists
        try {
            if ($driver === 'sqlite') {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `_migrations` (
                    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `migration` VARCHAR(255) NOT NULL UNIQUE,
                    `applied_at` DATETIME DEFAULT CURRENT_TIMESTAMP
                );");
            } else {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `_migrations` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `migration` VARCHAR(255) NOT NULL UNIQUE,
                    `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            }
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'message' => 'Migration ledger could not be prepared; no migration was executed.',
                'executed' => [],
                'tables_count' => 0,
                'tables' => []
            ];
        }

        $applied = [];
        try {
            $applied = $pdo->query("SELECT `migration` FROM `_migrations`")->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'message' => 'Migration ledger could not be read; no migration was executed.',
                'executed' => [],
                'tables_count' => 0,
                'tables' => []
            ];
        }

        $results = [];
        $migrationFailed = false;

        // 1. Run master production SQL if available
        if (!empty($this->masterSqlFile) && file_exists($this->masterSqlFile) && !in_array(basename($this->masterSqlFile), $applied, true)) {
            $masterName = basename($this->masterSqlFile);
            $sql = file_get_contents($this->masterSqlFile);
            try {
                if ($pdo->exec($sql) === false) {
                    throw new \RuntimeException('Master schema SQL could not be executed.');
                }
                $stmt = $pdo->prepare($insertSql);
                if (!$stmt->execute([$masterName])) {
                    throw new \RuntimeException('Master schema migration status could not be recorded.');
                }
                $results[] = [
                    'file' => $masterName,
                    'status' => 'EXECUTED_SUCCESSFULLY'
                ];
            } catch (\Throwable $e) {
                $results[] = [
                    'file' => $masterName,
                    'status' => 'ERROR',
                    'error' => $e->getMessage()
                ];
                $migrationFailed = true;
            }
        }

        // 2. Run all migrations in sequential order
        if ($runAll && !$migrationFailed) {
            $migrations = $this->listMigrations();
            foreach ($migrations as $mFile) {
                if (in_array($mFile, $applied, true)) {
                    $results[] = [
                        'file' => $mFile,
                        'status' => 'ALREADY_APPLIED'
                    ];
                    continue;
                }

                $filePath = $this->migrationsPath . '/' . $mFile;
                if (pathinfo($mFile, PATHINFO_EXTENSION) === 'sql') {
                    $sql = file_get_contents($filePath);
                    try {
                        if ($pdo->exec($sql) === false) {
                            throw new \RuntimeException('Migration SQL could not be executed.');
                        }
                        $stmt = $pdo->prepare($insertSql);
                        if (!$stmt->execute([$mFile])) {
                            throw new \RuntimeException('Migration status could not be recorded.');
                        }
                        $results[] = [
                            'file' => $mFile,
                            'status' => 'EXECUTED_SUCCESSFULLY'
                        ];
                    } catch (\Throwable $e) {
                        $results[] = [
                            'file' => $mFile,
                            'status' => 'ERROR',
                            'error' => $e->getMessage()
                        ];
                        $migrationFailed = true;
                        break;
                    }
                } else {
                    $results[] = [
                        'file' => $mFile,
                        'status' => 'ERROR',
                        'error' => 'Unsupported migration format. Only SQL migration files are executable.'
                    ];
                    $migrationFailed = true;
                    break;
                }
            }
        }

        // 3. Fetch table statistics
        $tables = [];
        $tableCounts = [];
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
            } else {
                $stmt = $pdo->query("SHOW TABLES");
            }
            $tables = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($tables as $t) {
                try {
                    $cStmt = $pdo->query("SELECT COUNT(*) FROM `{$t}`");
                    $tableCounts[$t] = (int)$cStmt->fetchColumn();
                } catch (\Exception $ex) {
                    $tableCounts[$t] = -1;
                }
            }
        } catch (\Exception $ex) {
            // ignore
        }

        return [
            'status' => $migrationFailed ? 'error' : 'success',
            'message' => $migrationFailed ? 'Migration stopped after a SQL execution failure.' : 'Migrations completed successfully.',
            'executed' => $results,
            'tables_count' => count($tables),
            'tables' => $tableCounts
        ];
    }
}

// Database schema changes are CLI-only; never expose a web migration trigger.
$isDirectRun = false;
if (php_sapi_name() === 'cli') {
    $script = basename($argv[0] ?? '');
    $isDirectRun = ($script === 'migrate.php');
} else {
    $script = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
    $isDirectRun = ($script === 'migrate.php');
}

if ($isDirectRun) {
    $isCli = (php_sapi_name() === 'cli');
    if (!$isCli) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'forbidden', 'message' => 'Database migrations can only be run from the command line.']);
        exit;
    }

    $runner = new DatabaseMigrationRunner();
    $action = $argv[1] ?? 'cli';
    if (in_array($action, ['run', 'run_all', 'migrate', '--run'], true)) {
        $result = $runner->runMigrations(true);
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        exit(($result['status'] ?? '') === 'success' ? 0 : 1);
    }

    echo "=== DT Brand's Database Migration Runner ===\n";
    $status = $runner->status();
    foreach ($status as $s) {
        echo " - [{$s['status']}] {$s['migration']}\n";
    }
    echo "Total migrations detected: " . count($status) . "\n";
}
