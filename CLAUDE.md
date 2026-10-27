# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project overview

`mcpDB` is a single-file PHP library (`mcpDB.php`) — a lightweight `mysqli` wrapper for MySQL/MariaDB. No Composer, no build process, no dependencies. PHP 8.0+ with `mysqli` extension required.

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

**Lazy connection** — `$conDB` is `null` until the first query. Every public method that touches the database calls a private `connect()` guard internally. The public `connect()` method forces an immediate connection (useful for credential validation only).

**Two escaping strategies** — `insert` and `update` use native prepared statements with type detection via `INFORMATION_SCHEMA` (so PHP types map correctly to MySQL column types). All other parameterized methods (`lookup`, `delete`, `query`, `count`, `sum`, `max`) use `real_escape_string` with manual `?` placeholder replacement — they are *not* native prepared statements.

**`lookup` dual return** — when the query returns exactly one row, `lookup` returns that row's associative array directly (not wrapped in an outer array). When multiple rows are returned, it returns an array of associative arrays. Code consuming `lookup` must account for this.

**Encryption layer** — when `$encrypt = true` in the constructor, `insert`, `update`, and `lookup` transparently encrypt/decrypt all field values using AES-256-CBC with a per-value random IV. The IV is prepended to the ciphertext before base64 encoding. The default key is `'mcp64'`; always override with `setEncryptKey()`. Legacy values encrypted with a fixed IV (pre-2.0) are detected and decrypted automatically.

**Debug output** — `setDebug(true)` causes query completions and errors to inject inline HTML/JS into the page response. The debug panel and error modal are entirely self-contained (no external CSS/JS). The query log (`getQueryLog()`) only accumulates entries while `debug` is active.

**Table name prefix** — `setPrefix('app_')` prefixes table names in calls that go through the internal `setTable()` method. This is applied to `insert`, `update`, `delete`, `select`, `lookup`, `count`, `sum`, `max`, `truncate`, and `tableExists`.

## Security constraint to always respect

Table and column names are **never sanitized** — never pass unvalidated user input as a table or column name to any method. Only `?` parameter values are escaped.
