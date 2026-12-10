# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project overview

`mcpDB` is a single-file PHP library (`mcpDB.php`) — a lightweight `mysqli` wrapper for MySQL/MariaDB. Distributed via Composer as `zeroviger/mcpdb` (`composer.json`, classmap autoload of `mcpDB.php`); no build process, no dependencies. PHP 8.0+ with `mysqli` extension required.

## Running the demo / manual testing

`demo.php` is the only runnable test harness. It requires a live MySQL/MariaDB instance. Edit the constants at the top of the file before running:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', 'root');
define('DB_NAME', 'html');
define('DB_PORT', 3306);
```

Run via a web server or PHP CLI:
```
php demo.php
```

The demo creates a temporary table `mcpdb_demo`, exercises every method, then drops it.

## Architecture

The entire library lives in the `mcpDB` class inside `mcpDB.php`. Key design decisions:

**Lazy connection** — `$conDB` is `null` until the first query. Every public method that touches the database calls the private `ensureConnected()` guard, which returns `false` on failure (the error is reported like any other: `last_error`, debug modal, or exception with `setThrowExceptions`). The library never calls `exit`. The public `connect()` forces an immediate connection and returns `bool`.

**Two escaping strategies** — `insert` and `update` use native prepared statements with type detection via `INFORMATION_SCHEMA` (so PHP types map correctly to MySQL column types). All other parameterized methods (`lookup`, `delete`, `select`, `query`, `count`, `sum`, `max`, `tableExists`) go through the private `execute()` helper, which uses `real_escape_string` with manual `?` placeholder replacement (`replaceParams()`) — they are *not* native prepared statements. Column types for `insert`/`update` are cached per table (`$columnTypes`) and the cache is cleared by DDL run through `query()` and by `setPrefix()`.

**`lookup` dual return** — when the query returns exactly one row, `lookup` returns that row's associative array directly (not wrapped in an outer array). When multiple rows are returned, it returns an array of associative arrays. Code consuming `lookup` must account for this.

**Encryption layer** — when `$encrypt = true` in the constructor, `insert`, `update`, and `lookup` transparently encrypt/decrypt all field values using AES-256-GCM: format `mcp2:` + base64(iv[12] + tag[16] + ciphertext), key derived from the passphrase with HKDF-SHA256. The default key is `'mcp64'`; always override with `setEncryptKey()`. Formats written before 2.1.0 are still decrypted: AES-256-CBC `base64(iv)::ciphertext` and the legacy fixed-IV format. Values that cannot be decrypted (plain text, tampered, wrong key) are returned unchanged; `null` is never encrypted. `setEncryptedColumns($table, $columns)` restricts encryption to those columns (keyed by the unprefixed table name, works without `$encrypt`); unconfigured tables keep the constructor behavior. `lookup` tries to decrypt every value (JOINs/aliases), so `decryptData()` must stay cheap for plain text.

**Debug output** — `setDebug(true)` causes query completions and errors to inject inline HTML/JS into the page response. The debug panel and error modal are entirely self-contained (no external CSS/JS). The query log (`getQueryLog()`) only accumulates entries while `debug` is active.

**Table name prefix** — `setPrefix('app_')` prefixes table names through the private `prefixTable()` helper in `insert`, `update`, `delete`, `select`, `lookup`, `count`, `sum`, `max`, `truncate`, and `tableExists`. Only plain names (`\w+`) are prefixed; JOINs, aliases and `db.table` are left untouched. `query()` never applies it. `setTable()` is a deprecated no-op.

## Security constraint to always respect

Table and column names are **never sanitized** — never pass unvalidated user input as a table or column name to any method. Only `?` parameter values are escaped.
