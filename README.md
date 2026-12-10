# mcpDB

A lightweight PHP wrapper for `mysqli` that simplifies the most common MySQL/MariaDB operations while keeping full access to raw SQL when needed.

```php
$conn = new mcpDB("localhost", "user", "password", "my_db");

$conn->insert("users", ['name' => 'Mario', 'email' => 'mario@example.com']);

$user = $conn->lookup('*', 'users', 'id = ?', '', [42]);

$conn->update("users", ['email' => 'new@example.com'], "id = ?", [42]);

$conn->delete("users", "id = ?", [42]);
```

---

## Features

- **Lazy connection** — connects only on the first actual query
- **Prepared statements** — `insert` and `update` use native prepared statements
- **Safe parameters** — `?` placeholders with automatic `real_escape_string` escaping
- **Transactions** — `beginTransaction`, `commit`, `rollback`
- **AES-256-GCM encryption** — transparent, authenticated field encryption with random IV
- **Aggregates** — `count`, `sum`, `max` with optional WHERE filters
- **Pagination** — built-in `LIMIT` / `OFFSET` support in `lookup`
- **JOIN / GROUP BY / HAVING** — full clause support in `lookup`
- **Query log** — execution time tracking for every query
- **Debug panel** — floating draggable window showing all executed queries
- **Error modal** — centered self-contained error dialog, no external CSS required
- **PHP 8.0+** type hints throughout

---

## Requirements

| | |
|---|---|
| PHP | 8.0 or higher |
| Extension | `mysqli` enabled (`openssl` for encryption) |
| Database | MySQL 5.7+ / MariaDB 10.3+ |

---

## Installation

### With Composer

From [Packagist](https://packagist.org/):

```bash
composer require zeroviger/mcpdb
```

Or straight from GitHub, adding the repository to your project's `composer.json`:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/zeroviger/mcpDB" }
    ],
    "require": {
        "zeroviger/mcpdb": "^2.1"
    }
}
```

then run `composer update`. The `mcpDB` class is loaded by Composer's autoloader:

```php
require __DIR__ . '/vendor/autoload.php';

$conn = new mcpDB("localhost", "user", "password", "my_db");
```

### Manually

Copy `mcpDB.php` into your project and include it:

```php
require_once 'mcpDB.php';
```

No dependencies besides the `mysqli` extension (and `openssl` for encryption).

---

## Quick start

```php
require_once 'mcpDB.php';

$conn = new mcpDB("localhost", "root", "password", "my_database");

// Insert
$conn->insert("products", [
    'name'  => 'Widget',
    'price' => 9.99,
    'stock' => 100,
]);
echo $conn->insert_id;

// Fetch all rows
$products = $conn->lookup('*', 'products', 'stock > ?', 'price ASC', [0]);

// Fetch single row (returns associative array directly)
$product = $conn->lookup('*', 'products', 'id = ?', '', [1]);
echo $product['name'];

// Update
$conn->update("products", ['price' => 12.99], "id = ?", [1]);

// Delete
$conn->delete("products", "id = ?", [1]);

// Raw query
$result = $conn->query("SELECT COUNT(*) as n FROM products WHERE price < ?", [20]);
echo $result->fetch_assoc()['n'];
```

---

## Constructor

```php
$conn = new mcpDB(
    string $servername,
    string $username,
    string $password,
    string $database,
    int    $port    = 3306,
    bool   $encrypt = false
);
```

---

## Methods

### CRUD

| Method | Description |
|--------|-------------|
| `insert(table, data)` | Insert a row using a prepared statement |
| `update(table, data, where, whereParams)` | Update rows using a prepared statement |
| `delete(table, where, params)` | Delete rows |
| `select(table, fields, where, params)` | Returns raw `mysqli_result` for manual iteration |
| `lookup(fields, table, where, order, params, groupBy, having, limit, offset)` | Returns array of rows (or single associative array when one row matches) |
| `query(sql, params)` | Execute any raw SQL with optional `?` parameters |

### Aggregates

| Method | Description |
|--------|-------------|
| `count(table, where, params)` | `SELECT COUNT(*)` |
| `sum(field, table, where, params)` | `SELECT SUM(field)` — `float`, `null` when no rows match |
| `max(field, table, where, params)` | `SELECT MAX(field)` — `float` for numeric columns, `string` otherwise (dates, text), `null` when no rows match |

### Transactions

| Method | Description |
|--------|-------------|
| `beginTransaction()` | Start a transaction |
| `commit()` | Commit |
| `rollback()` | Rollback |

### Utilities

| Method | Description |
|--------|-------------|
| `tableExists(table)` | Check if a table exists |
| `truncate(table)` | Truncate a table |
| `connect()` | Force immediate connection; returns `false` on failure |
| `disconnect()` | Close the connection |

### Configuration

| Method | Description |
|--------|-------------|
| `setDebug(bool)` | Enable/disable the debug panel |
| `setThrowExceptions(bool)` | Throw `RuntimeException` on errors instead of returning `false` |
| `setEncryptKey(string)` | Set the AES encryption key |
| `setEncryptedColumns(table, columns)` | Encrypt only these columns of a table in `insert` / `update` |
| `setPrefix(string)` | Set a table name prefix |
| `language('IT'｜'EN')` | Set the language for internal error messages |

### Encryption

| Method | Description |
|--------|-------------|
| `encryptDataString(value)` | Encrypt a single string |
| `decryptDataString(value)` | Decrypt a single string |
| `encryptDataArray(data)` | Encrypt a flat associative array |
| `decryptDataArray(data)` | Decrypt a flat associative array |

### Debug & log

| Method | Description |
|--------|-------------|
| `getQueryLog()` | Returns array of all executed queries with `time_ms` |
| `clearQueryLog()` | Clears the query log |
| `showDebug(message)` | Adds a message to the debug panel |
| `showErrors(showLast, message)` | Renders the error modal manually |

---

## Public properties

```php
$conn->insert_id;    // int  — last inserted ID
$conn->affected_rows; // int  — rows affected by last write
$conn->num_rows;     // int  — rows returned by last SELECT
$conn->last_errno;   // int  — last MySQL error code
$conn->last_error;   // string — last MySQL error message
$conn->debug;        // bool — debug state
```

---

## Usage examples

### Pagination

```php
$page    = 2;
$perPage = 20;

$rows = $conn->lookup(
    'id, name, price',
    'products',
    'active = ?',
    'name ASC',
    [1],
    limit:  $perPage,
    offset: ($page - 1) * $perPage
);

$total = $conn->count('products', 'active = ?', [1]);
$pages = ceil($total / $perPage);
```

### GROUP BY + HAVING

```php
$stats = $conn->lookup(
    'category, COUNT(*) AS total, AVG(price) AS avg_price',
    'products',
    'active = ?',
    'category',
    [1],
    groupBy: 'category',
    having:  'COUNT(*) >= 5'
);
```

### JOIN

```php
$orders = $conn->lookup(
    'u.name, o.total, o.created_at',
    'users u JOIN orders o ON u.id = o.user_id',
    'u.active = ? AND o.total > ?',
    'o.created_at DESC',
    [1, 100]
);
```

### Transactions

```php
$conn->setThrowExceptions(true);
$conn->beginTransaction();

try {
    $conn->insert('orders', ['user_id' => 5, 'total' => 150.00]);
    $conn->update('inventory', ['qty' => 49], "product_id = ?", [7]);
    $conn->commit();
} catch (RuntimeException $e) {
    $conn->rollback();
    error_log($e->getMessage());
}

$conn->setThrowExceptions(false);
```

### Encryption

```php
// Enable encryption at construction time
$conn = new mcpDB("localhost", "root", "pass", "db", 3306, true);
$conn->setEncryptKey("my-secret-key");

// Data is encrypted automatically on insert and decrypted on lookup
$conn->insert("contacts", [
    'name' => 'Mario Rossi',
    'ssn'  => 'RSSMRA80A01H501Z',  // stored encrypted
]);

$contact = $conn->lookup('*', 'contacts', 'id = ?', '', [1]);
echo $contact['ssn']; // decrypted automatically

// Or encrypt only the sensitive columns (works without the constructor flag)
$conn->setEncryptedColumns('contacts', ['ssn', 'iban']);
```

An encrypted value takes `5 + 4 × ceil((n + 28) / 3)` characters for `n` bytes of data (e.g. `VARCHAR(65)` for a 16-byte tax code); use `CHARACTER SET ascii` for these columns. Encrypted columns cannot be searched or sorted, because every encryption uses a random IV.

### Debug & query log

```php
$conn->setDebug(true);

$conn->lookup('*', 'users');
$conn->count('orders', 'user_id = ?', [1]);

// Floating panel appears on page with all executed queries
// Access the log programmatically:
foreach ($conn->getQueryLog() as $entry) {
    printf("%s ms  %s\n", $entry['time_ms'], $entry['query']);
}
```

---

## Error handling

**Default** — errors return `false` and populate `last_errno` / `last_error`:

```php
if (!$conn->insert('users', $data)) {
    echo "Error #{$conn->last_errno}: {$conn->last_error}";
}
```

Connection failures are handled the same way: the script is never stopped with `exit`.

**With debug on** — a centered modal dialog appears automatically on every error.

**With exceptions** — set `setThrowExceptions(true)` to throw `RuntimeException` instead:

```php
$conn->setThrowExceptions(true);
try {
    $conn->insert('users', $data);
} catch (RuntimeException $e) {
    error_log($e->getMessage());
}
```

---

## Security notes

- **Table and column names** are not sanitized automatically — never pass unvalidated user input as table or column names.
- **WHERE values** passed via `?` placeholders are escaped with `real_escape_string`.
- **insert / update** use native prepared statements with type detection from `INFORMATION_SCHEMA`.
- **Encryption** uses AES-256-GCM (authenticated) with a random IV per value and a 256-bit key derived with HKDF-SHA256. Values written by earlier versions (AES-256-CBC) are still decrypted and are rewritten in the new format when saved again.
- `mysqli_report(MYSQLI_REPORT_OFF)` is set internally to prevent `mysqli_sql_exception` from bypassing the error handling layer.

---

## License

GNU General Public License v3.0 or later (GPL-3.0-or-later) — see [LICENSE](LICENSE).

---

## Author

Giuseppe Solla [zeroviger] — <giuseppe@solla.it>
