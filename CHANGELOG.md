# Changelog

All notable changes to this project are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed
- License changed from MIT to GPL-3.0-or-later.
- `?` parameters: `null` is now written as SQL `NULL` (was `''`) and `false`
  as `0` (was an empty value that broke the query).

### Removed
- `stripslashes()` on queries with parameters: backslashes written in the SQL
  (e.g. `LIKE 'a\_b'`) are no longer altered.

### Fixed
- `?` parameters: a value containing `?` no longer receives the next parameter.

### Security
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

[2.0.0]: https://github.com/zeroviger/mcpDB/releases/tag/v2.0.0
