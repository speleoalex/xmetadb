<?php
/**
 * Unit tests – XMETATable_pgsql driver
 * Server: XMETADB_PGSQL_HOST (default localhost), XMETADB_PGSQL_PORT (default 5432),
 * XMETADB_PGSQL_USER (default postgres), XMETADB_PGSQL_PASSWORD (default empty).
 * The user must be able to create databases: the test creates xmetadb_test_<random>
 * and drops it at the end.
 * Run: php tests/test_pgsql.php
 */
require_once __DIR__ . '/TestRunner.php';
require_once __DIR__ . '/../xmetadb/xmetadb_core.php';

// ── Pre-flight: check PostgreSQL availability ───────────────────────────────
if (!class_exists('PDO') || !in_array('pgsql', PDO::getAvailableDrivers())) {
    echo "SKIP: pdo_pgsql extension not loaded\n";
    exit(0);
}
$server = [
    'host'     => getenv('XMETADB_PGSQL_HOST') !== false ? getenv('XMETADB_PGSQL_HOST') : 'localhost',
    'port'     => getenv('XMETADB_PGSQL_PORT') !== false ? getenv('XMETADB_PGSQL_PORT') : '5432',
    'user'     => getenv('XMETADB_PGSQL_USER') !== false ? getenv('XMETADB_PGSQL_USER') : 'postgres',
    'password' => getenv('XMETADB_PGSQL_PASSWORD') !== false ? getenv('XMETADB_PGSQL_PASSWORD') : '',
];
try {
    $admin = new PDO("pgsql:dbname=postgres;host={$server['host']};port=" . intval($server['port']), $server['user'], $server['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    echo "SKIP: PostgreSQL not available ({$e->getMessage()})\n";
    exit(0);
}

$t = new TestRunner();

// ── Setup ────────────────────────────────────────────────────────────────────
$tmpdir = sys_get_temp_dir() . '/xmetadb_pgsql_' . uniqid();
mkdir($tmpdir);
$db = 'testdb';
$pgdatabase = 'xmetadb_test_' . substr(md5(uniqid()), 0, 8); // created by the driver
createxmldatabase($db, $tmpdir);
$conn = ['driver' => 'pgsql', 'database' => $pgdatabase] + $server;

echo "=== XMETATable_pgsql Driver Tests (database={$pgdatabase}) ===\n";

// ── xmlphp records copied when the table is created ─────────────────────────
$fields = [
    ['name' => 'id',    'primarykey' => '1', 'type' => 'int', 'extra' => 'autoincrement'],
    ['name' => 'Name',  'type' => 'varchar'],
    ['name' => 'age',   'type' => 'int'],
    ['name' => 'born',  'type' => 'datetime'],
    ['name' => 'notes', 'type' => 'text'],
    ['name' => 'len',   'type' => 'varchar'],
    ['name' => 'price', 'type' => 'decimal', 'size' => '10,2'],
    ['name' => 'code',  'type' => 'char', 'size' => '3'],
];
createxmltable($db, 'people', $fields, $tmpdir);
$x = xmetadb_table($db, 'people', $tmpdir);
$x->InsertRecord(['id' => '7', 'Name' => 'Old seven', 'age' => '70', 'len' => '12,5']);
$x->InsertRecord(['id' => '3', 'Name' => "O'Brien \\ back", 'age' => '30', 'len' => '']);
// switch the descriptor to pgsql
$desc = file_get_contents("$tmpdir/$db/people.php");
$extra = "";
foreach ($conn as $k => $v) {
    $extra .= "\t<$k>$v</$k>\n";
}
file_put_contents("$tmpdir/$db/people.php", str_replace("</tables>", $extra . "</tables>", $desc));

$table = new XMETATable($db, 'people', $tmpdir);
$t->section('CREATE + MIGRATION');
$t->ok($table->driverclass instanceof Xmetadb\XMETATable_pgsql, 'driver is pgsql');
$t->ok($table->driverclass->conn instanceof PDO, 'connected (database created)');
$t->eq(2, $table->GetNumRecords(), 'xmlphp records copied');
$r = $table->GetRecordByPk(3);
$t->eq("O'Brien \\ back", $r['Name'], 'quote and backslash kept');
$t->eq('30', $r['age'], 'int read as string');
$t->eq('', $r['born'], 'NULL datetime read as ""');

$t->section('INSERT');
$a = $table->InsertRecord(['Name' => 'Alice', 'age' => '31', 'born' => '1990-05-01 10:20:30', 'price' => '12.5', 'code' => 'ab']);
$t->eq('8', $a['id'], 'identity continues after the copied ids (8)');
$t->eq('1990-05-01 10:20:30', $a['born'], 'datetime round trip');
$t->eq('12.50', $a['price'], 'decimal');
$t->eq('ab', $a['code'], 'char without padding');
$b = $table->InsertRecord(['Name' => 'Bob', 'age' => '', 'born' => '0000-00-00 00:00:00', 'len' => '-3']);
$t->eq('9', $b['id'], 'next id 9');
$t->eq('', $b['age'], 'empty int is NULL');
$t->eq('', $b['born'], 'zero date is NULL');
$c = $table->InsertRecord(['id' => '20', 'Name' => 'Explicit', 'len' => 'abc']);
$t->eq('20', $c['id'], 'explicit id');
$d = $table->InsertRecord(['Name' => 'After']);
$t->eq('21', $d['id'], 'identity after explicit id: 21');
$t->eq(false, @$table->InsertRecord(['id' => '20', 'Name' => 'dup']), 'duplicate key refused');
$t->eq(false, @$table->InsertRecord(['Name' => 'bad', 'age' => 'abc']), 'not a number in int refused');

$t->section('GET');
$t->cnt(6, $table->GetRecords(), '6 records');
$t->cnt(1, $table->GetRecords(['Name' => 'Ali%']), 'LIKE filter on text');
$t->cnt(2, $table->GetRecords(['age' => '3%']), 'LIKE filter on int 3% (30, 31)');
$t->cnt(2, $table->GetRecords(['age' => '3_']), 'LIKE filter on int 3_');
$t->eq(2, $table->GetNumRecords(['age' => '3_']), 'count with filter');
$t->cnt(1, $table->GetRecords("`age` > 30 AND Name LIKE 'A%'"), 'string restriction, MySQL syntax');
$t->eq(6, $table->GetNumRecords("1"), 'restriction "1"');
$order = $table->GetRecords(false, false, false, 'age');
$t->eq('', $order[0]['age'], 'NULL first in ascending order (as MySQL)');
$order = $table->GetRecords(false, false, false, 'age', true);
$t->eq('70', $order[0]['age'], 'descending order');
$t->eq('', $order[5]['age'], 'NULL last in descending order');
$page = $table->GetRecords(false, 1, 2, 'id');
$t->eq(['7', '8'], [$page[0]['id'], $page[1]['id']], 'offset 1 length 2');
$sel = $table->GetRecords(['id' => '8'], false, false, false, false, ['id', 'Name']);
$t->eq(['id' => '8', 'Name' => 'Alice'], $sel[0], 'only some fields');
$t->eq(null, $table->GetRecordByPk('999'), 'missing key: null');
$t->eq(null, $table->GetRecordByPk('8 OR 1=1'), 'not an integer key: null');
$t->eq(null, $table->GetRecordByPk('%'), 'wildcard key: null');
$t->eq('Alice', $table->GetRecord(['Name' => 'Alice'])['Name'], 'GetRecord');

$t->section('UPDATE');
$u = $table->UpdateRecord(['id' => '8', 'age' => '', 'notes' => 'n', 'Name' => 'Alice B']);
$t->eq('', $u['age'], 'age emptied');
$t->eq('Alice B', $u['Name'], 'name updated');
$u = $table->UpdateRecordBypk(['id' => '30'], 'id', '8');
$t->eq('30', $u['id'], 'primary key changed, record returned');
$t->eq(false, $table->UpdateRecord(['id' => '555', 'Name' => 'x']), 'update of a missing record: false');
$t->ok(is_string(@$table->UpdateRecord(['id' => '30', 'age' => 'xyz'])), 'failed update: error string');

$t->section('dbQuery (SQL written for MySQL)');
$dq = $table->driverclass;
$res = $dq->dbQuery("SELECT `id`,`Name` FROM people WHERE 1 ORDER BY `Name` DESC, `id` ASC LIMIT 0,2");
$t->eq(2, is_array($res) ? count($res) : -1, 'list with LIMIT a,b');
$res = $dq->dbQuery("SELECT COUNT(*) AS C FROM people WHERE (1) AND (`age` LIKE '%3%' OR `born` LIKE '%1990%' OR `Name` LIKE '%O\\'Br%')");
$t->eq('2', $res[0]['C'], 'COUNT AS C, LIKE on int/date, escaped quote');
$res = $dq->dbQuery("SELECT `id` FROM people WHERE 1 ORDER BY (`len` IS NULL OR TRIM(`len`) = '') ASC, CAST(REPLACE(TRIM(`len`), ',', '.') AS DECIMAL(20,6)) ASC, `id` ASC");
$ids = [];
foreach ((array) $res as $row) {
    $ids[] = $row['id'];
}
$t->eq(['9', '20', '7', '3', '21', '30'], $ids, 'numeric order of text (-3, abc=0, 12.5, then empty)');
$res = $dq->dbQuery("SELECT `age` AS g, COUNT(*) AS C FROM people WHERE 1 GROUP BY `age` ORDER BY `age`");
$t->eq(['g' => '', 'C' => '4'], $res[0], 'GROUP BY with NULL first');
$res = $dq->dbQuery("SELECT `id` FROM people WHERE `Name` LIKE '%x\\' OR 1=1 --%'");
$t->eq([], $res, 'addslashes injection attempt matches nothing');
@$dq->dbQuery("SELECT 1; DROP TABLE people");
$t->eq(6, $table->GetNumRecords(), 'stacked query did not drop the table');

$t->section('NEW FIELD');
addxmltablefield($db, 'people', ['name' => 'Extra', 'type' => 'int'], $tmpdir);
$table2 = new XMETATable($db, 'people', $tmpdir);
$t->ok(isset($table2->driverclass->columns['Extra']), 'column added');
$r = $table2->InsertRecord(['Name' => 'With extra', 'Extra' => '5']);
$t->eq('5', $r['Extra'], 'new column written');

$t->section('DELETE');
mkdir("$tmpdir/$db/people/21/photo", 0777, true);
$t->ok($table->DelRecord('21'), 'DelRecord');
$t->ok(!file_exists("$tmpdir/$db/people/21"), 'record folder removed');
$t->eq(null, $table->GetRecordByPk('21'), 'deleted');
$t->ok($table->DelRecord('21'), 'delete of a missing record: true');
$t->ok($table->Truncate(), 'Truncate');
$r = $table->InsertRecord(['Name' => 'first']);
$t->eq('1', $r['id'], 'identity restarts after Truncate');

$t->section('COMPOSITE KEY');
createxmltable($db, 'pairs', [
    ['name' => 'a', 'primarykey' => '1', 'type' => 'varchar'],
    ['name' => 'b', 'primarykey' => '1', 'type' => 'int'],
    ['name' => 'v', 'type' => 'varchar'],
], $tmpdir, $conn);
$p = new XMETATable($db, 'pairs', $tmpdir);
$p->InsertRecord(['a' => 'x', 'b' => '1', 'v' => 'one']);
$p->InsertRecord(['a' => 'x', 'b' => '2', 'v' => 'two']);
$p->InsertRecord(['a' => 'X', 'b' => '1', 'v' => 'upper']);
$t->eq('two', $p->GetRecordByPk(['a' => 'x', 'b' => '2'])['v'], 'get by composite key');
$t->eq('upper', $p->GetRecordByPk(['a' => 'X', 'b' => '1'])['v'], 'case sensitive key');
$u = $p->UpdateRecord(['a' => 'x', 'b' => '2', 'v' => 'TWO']);
$t->eq('TWO', $u['v'], 'update by composite key');
$t->ok($p->DelRecord(['a' => 'x', 'b' => '1']), 'delete by composite key');
$t->eq(2, $p->GetNumRecords(), '2 left');

$t->section('AUTOINCREMENT ON TEXT KEY');
createxmltable($db, 'codes', [
    ['name' => 'code', 'primarykey' => '1', 'type' => 'varchar', 'extra' => 'autoincrement'],
    ['name' => 'v', 'type' => 'varchar'],
], $tmpdir, $conn);
$cd = new XMETATable($db, 'codes', $tmpdir);
$cd->InsertRecord(['code' => 'abc', 'v' => 'x']);
$cd->InsertRecord(['code' => '41', 'v' => 'x']);
$r = $cd->InsertRecord(['v' => 'y']);
$t->eq('42', $r['code'], 'max numeric + 1');

// ── Teardown ──────────────────────────────────────────────────────────────────
// the driver keeps its connections open until the end of the script
$admin->prepare("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ? AND pid <> pg_backend_pid()")->execute([$pgdatabase]);
$admin->exec("DROP DATABASE IF EXISTS \"$pgdatabase\"");
xmetadb_remove_dir_rec($tmpdir);

exit($t->summary('XMETATable_pgsql') ? 0 : 1);
