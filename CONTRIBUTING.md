# Contributing

Thanks for your interest in mcpDB!

## Development setup

The repository ships a [DDEV](https://ddev.com) configuration (PHP 8.4 + MariaDB):

```bash
ddev start
ddev import-db --file=demo.sql   # optional sample data
```

Then open `https://mcpdb.ddev.site/demo.php`, or run `ddev exec php demo.php`.
Without DDEV, edit the `DB_*` constants at the top of `demo.php` and point them
to any MySQL/MariaDB instance.

## Guidelines

- The library must stay a **single file** (`mcpDB.php`) with no dependencies.
- Keep compatibility with **PHP 8.0+**.
- Every public method needs a DocBlock and full type hints.
- Never interpolate values into SQL: use `?` placeholders.
- Run `php -l mcpDB.php` and `php demo.php` before opening a pull request.
- Add an entry to `CHANGELOG.md` under an `Unreleased` section.
