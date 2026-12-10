# Changelog

All notable changes to this project are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [2.1.1] - 2026-12-10

### Added
- Composer support: `composer.json` with package name `zeroviger/mcpdb`.
  Install with `composer require zeroviger/mcpdb` (once on Packagist) or from
  the GitHub repository as a `vcs` repository; the `mcpDB` class is loaded by
  Composer's autoloader.

## [2.1.0] - 2026-10-27

### Added
- `setEncryptedColumns($table, $columns)`: encrypt only the given columns of a
  table in `insert()` / `update()`, leaving IDs and numeric columns in plain
  text. Works with or without `$encrypt` in the constructor.

### Changed
- License changed from MIT to GPL-3.0-or-later.
- `?` parameters: `null` is now written as SQL `NULL` (was `''`) and `false`
  as `0` (was an empty value that broke the query).
- `insert()` / `update()`: column types are read from `INFORMATION_SCHEMA`
  with one query per table, cached, instead of one query per column on
  every call. The cache is cleared when `query()` runs ALTER, CREATE, DROP
  or RENAME.
- Debug mode: every method now shows its query in the debug panel and in the
  query log (`insert`, `update`, `select`, `delete`, `count`, `sum`, `max`,
  `truncate` and `tableExists` were missing from one or both).
- `select()` and `lookup()` no longer change `affected_rows`, which now
  refers only to the last write.
- `select()`, `delete()`, `truncate()` and `tableExists()` return `false`
  when the table name is empty, like the other methods.
- `truncate()` and `tableExists()` errors are now reported like the other
  methods (`last_error`, debug modal, exception with `setThrowExceptions`).
- Connection failures no longer stop the script with `exit`: they are
  reported like any other error (`last_error`, modal only in debug mode,
  `RuntimeException` with `setThrowExceptions(true)`) and the method returns
  `false`. `connect()` now returns `bool`. A missing mysqli extension throws a
  `RuntimeException` from the constructor.
- `sum()` returns `null` when no rows match (was `0.0`). `max()` returns
  `null` when no rows match and a `string` for non-numeric columns such as
  dates (was always `float`, e.g. `2026.0` for a date).
- Encryption: `null` values are no longer encrypted and stay `NULL`.
  `decryptDataString()` and `decryptDataArray()` now behave the same way:
  values that cannot be decrypted are returned unchanged.

### Deprecated
- `setTable()`: it never had an effect and is now a no-op.

### Removed
- `demo.sql`: it contained tables unrelated to the demo, which creates its
  own table.
- Unused public property `$returned_rows`.
- `stripslashes()` on queries with parameters: backslashes written in the SQL
  (e.g. `LIKE 'a\_b'`) are no longer altered.

### Fixed
- Debug panel text was unreadable on pages with a dark theme: it inherited
  the page text color on its light background.
- Debug panel overflowed the screen on narrow viewports (fixed 520px width).
- `setPrefix()` had no effect: the prefix is now applied to plain table
  names in `insert`, `update`, `delete`, `select`, `lookup`, `count`, `sum`,
  `max`, `truncate` and `tableExists`.
- `blob` columns were bound with type `b` without `send_long_data()` and
  stored no data.
- Encryption: `null` values caused a `TypeError`; values that could not be
  decrypted became `false`; plain text containing `::` raised a PHP warning.
- `tableExists()` used `SHOW TABLES LIKE`, so `_` and `%` in the name acted
  as wildcards; it now matches the exact name.
- `?` parameters: a value containing `?` no longer receives the next parameter.
- `insert()` / `update()`: the prepared statement is now closed also when
  `setThrowExceptions(true)` makes a failed execution throw.

### Security
- Encryption upgraded from AES-256-CBC to AES-256-GCM (authenticated: tampered
  values are not decrypted) with a 256-bit key derived from the passphrase via
  HKDF-SHA256, instead of letting OpenSSL pad or truncate it. New format:
  `mcp2:` + base64(iv + tag + ciphertext). Values written by earlier versions
  are still decrypted and are rewritten in the new format when saved again.
- Fixed SQL injection in `?` parameter substitution: backslash sequences in
  values could undo the escaping (affected `lookup`, `query`, `delete`,
  `select`, `count`, `sum`, `max` and the WHERE of `update`).

## [2.0.0] - 2026-03-27

### Added
- Lazy connection and public `connect()` / `disconnect()`.
- Transactions: `beginTransaction()`, `commit()`, `rollback()`.
- Aggregates `count()`, `sum()`, `max()` with optional WHERE filters.
- `lookup()` support for `GROUP BY`, `HAVING`, `LIMIT` and `OFFSET`.
- Query log (`getQueryLog()`, `clearQueryLog()`) with execution times.
- Floating debug panel and self-contained error modal.
- `setThrowExceptions()` to throw `RuntimeException` instead of returning `false`.
- `setPrefix()` for table name prefixes.

### Changed
- AES-256-CBC encryption now uses a random IV per value; legacy values
  encrypted with the fixed IV are still decrypted transparently.
- `insert()` / `update()` use native prepared statements with type detection
  from `INFORMATION_SCHEMA`.
- PHP 8.0+ type hints throughout.

[Unreleased]: https://github.com/zeroviger/mcpDB/compare/v2.1.1...HEAD
[2.1.1]: https://github.com/zeroviger/mcpDB/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/zeroviger/mcpDB/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/zeroviger/mcpDB/releases/tag/v2.0.0
