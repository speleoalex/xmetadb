# xmetadb

A lightweight, file-based database abstraction layer for PHP. Store data as XML files with no server setup required, or switch to MySQL, PostgreSQL, SQLite3, SQL Server, CSV, or serialize backends by changing a single line in the table descriptor.

## Features

- **Zero-configuration default**: data stored as `.php`-wrapped XML files, directly in the filesystem
- **Multiple drivers**: `xmlphp` (default), `mysql`, `pgsql`, `sqlite3`, `sqlserver`, `csv`, `serialize`
- **SQL-like query interface** via `XMETADatabase`
- **File upload / image handling** with automatic thumbnail generation (GD)
- **In-memory caching** with automatic invalidation on file change
- **PHP 7.2+** compatible; no external dependencies for the `xmlphp` driver

## Requirements

| Driver | Requirement |
|---|---|
| `xmlphp` (default) | PHP 7.2+ only |
| `sqlite3` | PHP `sqlite3` extension |
| `mysql` | PHP `mysqli` extension + MySQL/MariaDB server |
| `pgsql` | PHP `pdo_pgsql` extension + PostgreSQL 10 or later |
| `sqlserver` | PHP `sqlsrv` extension + SQL Server |
| `csv` | PHP 7.2+ only |
| `serialize` | PHP 7.2+ only |

## Installation

Copy the `xmetadb/` directory into your project and include the entry point:

```php
require_once 'xmetadb/xmetadb_core.php';
```

## Quick Start

```php
<?php
require_once 'xmetadb/xmetadb_core.php';

$db_path = __DIR__ . '/data';

// 1. Create a database (a directory)
createxmldatabase('myapp', $db_path);

// 2. Define table fields
$fields = [
    ['name' => 'id',    'primarykey' => '1', 'type' => 'int',     'extra' => 'autoincrement'],
    ['name' => 'title', 'primarykey' => '0', 'type' => 'varchar', 'defaultvalue' => ''],
    ['name' => 'done',  'primarykey' => '0', 'type' => 'varchar', 'defaultvalue' => '0'],
];
createxmltable('myapp', 'tasks', $fields, $db_path);

// 3. Get a table handle
$tasks = xmetadb_table('myapp', 'tasks', $db_path);

// 4. Insert
$r = $tasks->InsertRecord(['title' => 'Buy milk', 'done' => '0']);
echo "Inserted id={$r['id']}\n";

// 5. Read all
foreach ($tasks->GetRecords() as $row) {
    echo "{$row['id']} | {$row['title']} | done={$row['done']}\n";
}

// 6. Filter (LIKE wildcard: %value%)
$pending = $tasks->GetRecords(['done' => '0']);

// 7. Update
$tasks->UpdateRecord(['id' => $r['id'], 'done' => '1']);

// 8. Delete
$tasks->DelRecord($r['id']);
```

## API Reference

### Database & table management

```php
createxmldatabase($name, $path)                // create database directory
createxmltable($db, $table, $fields, $path, $options)  // create table (see Switching drivers / Data storage)
xmldatabaseexists($db, $path)                  // bool
xmltableexists($db, $table, $path)             // bool
addxmltablefield($db, $table, $field, $path)   // add or update a field definition
getxmltablefield($db, $table, $field, $path)   // get field descriptor array
```

### Table handle

```php
$tbl = xmetadb_table($db, $table, $path, $params);
```

| Method | Description |
|---|---|
| `InsertRecord(array $values)` | Insert a record; returns the inserted row (with autoincrement id filled) or error string |
| `GetRecords($filter, $min, $length, $order, $reverse, $fields)` | Fetch multiple records |
| `GetRecord($filter)` | Fetch first matching record |
| `GetRecordByPrimaryKey($id)` | Fetch by primary key |
| `GetNumRecords($filter)` | Count matching records |
| `UpdateRecord(array $values)` | Update by primary key contained in `$values` |
| `DelRecord($pkvalue)` | Delete by primary key |

### Filter syntax (xmlphp driver)

```php
// Exact match
$tbl->GetRecords(['status' => 'active']);

// LIKE contains
$tbl->GetRecords(['name' => '%john%']);

// LIKE starts with
$tbl->GetRecords(['name' => 'john%']);

// LIKE ends with
$tbl->GetRecords(['name' => '%john']);
```

### Pagination & ordering

```php
// $min = start offset (1-based), $length = max rows
$page = $tbl->GetRecords(false, 1, 10, 'name');          // first 10, order by name ASC
$page = $tbl->GetRecords(false, 1, 10, 'name', true);    // first 10, order by name DESC
```

The file drivers (`xmlphp`, `csv`, `serialize`) count `$min` from 1. The SQL drivers read it as
the offset of `LIMIT $min,$length`, from 0: `GetRecords(false, 0, 10)` gives the first 10.

### Field definition

```php
$fields = [
    // Auto-increment integer primary key
    ['name' => 'id',         'primarykey' => '1', 'type' => 'int',      'extra' => 'autoincrement'],

    // String with default
    ['name' => 'title',      'primarykey' => '0', 'type' => 'varchar',  'defaultvalue' => ''],

    // Text (long content)
    ['name' => 'body',       'primarykey' => '0', 'type' => 'text'],

    // Image field (auto-thumbnail with GD)
    ['name' => 'photo',      'primarykey' => '0', 'type' => 'image',    'thumbsize' => '200'],
];
```

### SQL-like query interface

```php
require_once 'xmetadb/XMETADatabase.php';

$db = new XMETADatabase('myapp', $db_path);

$rows  = $db->Query("SELECT * FROM tasks WHERE done = '0' ORDER BY id LIMIT 1,10");
$count = $db->Query("SELECT COUNT(*) AS total FROM tasks");
$db->Query("INSERT INTO tasks (title, done) VALUES ('New task', '0')");
$db->Query("UPDATE tasks SET done = '1' WHERE id = '5'");
$db->Query("DELETE FROM tasks WHERE done = '1'");
$cols  = $db->Query("DESCRIBE tasks");
$tbls  = $db->Query("SHOW TABLES");
```

### Switching drivers

Add `<driver>` and connection details to the table descriptor when creating the table:

```php
// MySQL
createxmltable('myapp', 'tasks', $fields, $db_path, [
    'driver'    => 'mysql',
    'host'      => 'localhost',
    'user'      => 'root',
    'password'  => 'secret',
    'database'  => 'myapp',
]);

// PostgreSQL
createxmltable('myapp', 'tasks', $fields, $db_path, [
    'driver'    => 'pgsql',
    'host'      => 'localhost',   // or the folder of the socket: /var/run/postgresql
    'port'      => '5432',
    'user'      => 'myapp',
    'password'  => 'secret',
    'database'  => 'myapp',
]);

// SQLite3 (file auto-created at $db_path/myapp.sqlite3)
createxmltable('myapp', 'tasks', $fields, $db_path, ['driver' => 'sqlite3']);
```

No code changes needed elsewhere — `xmetadb_table()` reads the driver from the descriptor automatically.

The connection can also come from the `$params` of `xmetadb_table()`: `xmetadb_mysqlhost`,
`xmetadb_mysqldatabase`, `xmetadb_mysqlusername`, `xmetadb_mysqlpassword` for MySQL,
`xmetadb_pgsqlhost`, `xmetadb_pgsqlport`, `xmetadb_pgsqldatabase`, `xmetadb_pgsqlusername`,
`xmetadb_pgsqlpassword` for PostgreSQL. They replace the descriptor when host, database and
username are set.

When a MySQL or PostgreSQL table does not exist it is created from the descriptor, and the
records of its `xmlphp` data folder are copied into it. Fields added to the descriptor later
become new columns; existing columns are never changed.

### PostgreSQL notes

- Values are sent as parameters of prepared statements. A database that does not exist is
  created when the user may (the user must be able to connect to the `postgres` database).
- Strings are `NOT NULL DEFAULT ''`; numbers, dates and `text` are nullable, and an empty value
  is written as NULL. An `int` autoincrement field is an identity column; `InsertRecord()`
  returns the saved record with its id. `xmetadb_timezone` in `$params` sets the time zone of
  the connection.
- Filters compare with `LIKE` (case sensitive; numbers and dates are compared as text).
- A SQL string passed to `GetRecords()`, `GetNumRecords()` or `driverclass->dbQuery()` is
  written for MySQL and rewritten by `xmetadb_pgsql_translate()`: backquotes, MySQL strings,
  `LIMIT a,b`, `WHERE 1`, `CAST(x AS DECIMAL)`, `LIKE` on numbers and NULL ordering. Functions
  are not rewritten. Never build such a string with values from the request.

## Directory structure

```
xmetadb/
    xmetadb_core.php       ← include this in your project
    XMETADatabase.php      ← optional SQL-like query interface
    XMETATable.php         ← core table class
    XMETAField.php         ← field descriptor
    XMETATable_xmlphp.php  ← driver: XML files (default)
    XMETATable_mysql.php   ← driver: MySQL / MariaDB
    XMETATable_pgsql.php   ← driver: PostgreSQL
    xmetadb_pgsql_dialect.php ← MySQL SQL rewritten for PostgreSQL
    XMETATable_sqlite3.php ← driver: SQLite3
    XMETATable_sqlserver.php ← driver: SQL Server
    XMETATable_csv.php     ← driver: CSV files
    XMETATable_serialize.php ← driver: PHP serialize
```

## Data storage (xmlphp driver)

Each database is a directory; each table is a `.php` descriptor file plus a data subdirectory.  
The `xmlphp` driver supports two storage layouts, chosen when the table is created:

### Multi-file mode (default)

One XML file per record. Suited for tables with many rows or concurrent writes.

```
data/
    myapp/
        tasks.php          ← table descriptor (field definitions, driver)
        tasks/
            1.php          ← record id=1
            2.php          ← record id=2
```

```php
createxmltable('myapp', 'tasks', $fields, $db_path);  // default: one file per record
```

### Single-file mode

All records stored in one file inside the table directory. Suited for small, rarely written tables where a single-file layout is preferable.

```
data/
    myapp/
        tasks.php          ← table descriptor (includes <filename>allrecords</filename>)
        tasks/
            allrecords.php ← all records in one file
```

```php
createxmltable('myapp', 'tasks', $fields, $db_path, 'allrecords');
```

Pass the base name (without `.php`) as the fifth argument. The descriptor stores it as `<filename>allrecords</filename>` and all inserts and updates target that single file.

### File and image fields

For `file` and `image` field types, uploaded files are always stored in per-record subdirectories regardless of the storage mode:

```
tasks/
    allrecords.php         ← all record XML (single-file mode)
    1/                     ← attachments for record id=1
        photo/
            avatar.jpg
    2/
        photo/
            avatar.jpg
```

All files start with `<?php exit(0);?>` to prevent direct web access.

## Tests

```bash
php tests/run_all.php
```

The MySQL suite uses `localhost`, user `root` without password, database `xmetadb`. The
PostgreSQL suite reads `XMETADB_PGSQL_HOST`, `XMETADB_PGSQL_PORT`, `XMETADB_PGSQL_USER` and
`XMETADB_PGSQL_PASSWORD` (default `localhost`, `5432`, `postgres`, no password); it creates a
database `xmetadb_test_<random>` and drops it at the end. A suite whose server is not reachable
is skipped.

## License

GNU General Public License — see [LICENSE](LICENSE).
