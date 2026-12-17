<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/functions.php';
$pdo = Database::getConnection();
$options = getopt('', ['output:', 'summary']);
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$sql = file_get_contents(ROOT_PATH . '/database/schema_current.sql');
$plan = ["-- Review on a restored staging database before applying.", "-- This planner performs no writes and does not change existing column types or keys."];
$missingTables = 0; $missingColumns = 0;
foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $statement) {
    if (!preg_match('/CREATE TABLE IF NOT EXISTS `(\w+)` \((.*?)\) ENGINE/s', $statement, $match)) continue;
    [$whole, $table, $body] = $match;
    if (!in_array($table, $tables, true)) {
        $plan[] = trim($statement) . ';'; $missingTables++; continue;
    }
    $actual = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    foreach (explode("\n", $body) as $line) {
        $line = trim($line, " \t\r\n,");
        if (!preg_match('/^`?(\w+)`?\s+(VARCHAR|CHAR|TEXT|LONGTEXT|MEDIUMTEXT|TINYTEXT|JSON|INT|INTEGER|BIGINT|SMALLINT|TINYINT|DECIMAL|FLOAT|DOUBLE|DATETIME|DATE|TIME|TIMESTAMP|ENUM|BOOLEAN)\b/i', $line, $column)) continue;
        if (isset($actual[$column[1]])) continue;
        $plan[] = "ALTER TABLE `$table` ADD COLUMN $line;";
        $missingColumns++;
    }
}
$plan[] = '-- Also review identifier widths, enum values, NOT NULL columns and indexes against schema_current.sql.';
$plan[] = "-- Settings requires a unique (admin_id, key_name) key. Resolve duplicate/global NULL rows before changing that key.";
if (isset($options['output'])) {
    if (file_put_contents($options['output'], implode("\n\n", $plan) . "\n") === false) throw new RuntimeException('Cannot save migration plan');
} elseif (!isset($options['summary'])) echo implode("\n\n", $plan) . "\n";
echo "Missing tables: $missingTables; missing columns: $missingColumns. Existing data was not changed.\n";
