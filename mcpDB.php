<?php
/**
 * MySQLi Database Class Wrapper
 *
 * @category  Database Access
 * @package   Database
 * @author    Giuseppe Solla [zeroviger] <giuseppe@solla.it>
 * @copyright Copyright (c) 2026, zeroviger
 * @license   GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 * @version   2.1.1 (2026-12-10)
 * @see       README.md / MANUAL.md for the full method reference
 */
class mcpDB {

    // Marks values encrypted with AES-256-GCM (format introduced in 2.1.0)
    private const CIPHER_PREFIX = 'mcp2:';

    private ?mysqli $conDB = null;
    private string $servername;
    private string $username;
    private string $password;
    private string $database;
    private int $port;
    private bool $encrypt = false;
    private string $prefix = '';
    private string $encryptKey = 'mcp64';
    private bool $throwExceptions = false;
    private array $queryLog = [];
    private array $columnTypes = [];
    private array $encryptedColumns = [];
    private bool $debugStyleEmitted = false;
    private int $debugPanelCount = 0;

    public int $affected_rows = 0;
    public int $insert_id = 0;
    public int $num_rows = 0;
    public int $last_errno = 0;
    public string $last_error = '';
    public array $language = [];
    public bool $debug = false;

    /**
     * __construct
     *
     * Connection is deferred until the first query (lazy connection).
     *
     * @throws RuntimeException  If the mysqli extension is not loaded
     *
     * @param string $servername
     * @param string $username
     * @param string $password
     * @param string $database
     * @param int    $port
     * @param bool   $encrypt
     *
     * Example:
     *   $conn = new mcpDB("localhost", "utente", "password", "database");
     */
    public function __construct(
        string $servername,
        string $username,
        string $password,
        string $database,
        int $port = 3306,
        bool $encrypt = false
    ) {
        $this->servername = $servername;
        $this->username   = $username;
        $this->password   = $password;
        $this->database   = $database;
        $this->port       = $port;
        $this->encrypt    = $encrypt;
        $this->language('IT');

        // Thrown regardless of setThrowExceptions(): without mysqli no method can work
        if (!extension_loaded('mysqli')) {
            throw new RuntimeException('[mcpDB] Mysqli extension is not enabled');
        }
    }

    public function getServername(): string { return $this->servername; }
    public function getUsername(): string   { return $this->username; }
    public function getDatabase(): string   { return $this->database; }
    public function getPort(): int          { return $this->port; }

    // -------------------------------------------------------------------------
    // Connection
    // -------------------------------------------------------------------------

    /**
     * ensureConnected
     * Opens the connection only if not already open (lazy connection).
     * On failure the error is reported like any other DB error.
     *
     * @return bool  false if the connection could not be opened
     */
    private function ensureConnected(): bool {
        if ($this->conDB !== null) return true;

        // Strict reporting only while connecting, so a failure throws (caught below)
        // instead of emitting a PHP warning.
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $conDB = new mysqli(
                $this->servername,
                $this->username,
                $this->password,
                $this->database,
                $this->port
            );
            // utf8mb4 supports the full Unicode range including emoji (unlike utf8/utf8mb3)
            $conDB->set_charset('utf8mb4');
        } catch (mysqli_sql_exception $e) {
            $this->last_errno = $e->getCode();
            $this->last_error = $e->getMessage();
            $this->reportError();
            return false;
        } finally {
            // Query errors must return false and be handled by captureError()
            mysqli_report(MYSQLI_REPORT_OFF);
        }

        $this->conDB = $conDB;
        return true;
    }

    /**
     * connect
     * Forces an immediate connection. Useful to test credentials on startup.
     *
     * @return bool  false if the connection failed (see last_error)
     */
    public function connect(): bool {
        return $this->ensureConnected();
    }

    /**
     * disconnect
     */
    public function disconnect(): void {
        if ($this->conDB !== null) {
            $this->conDB->close();
            $this->conDB = null;
        }
    }

    // -------------------------------------------------------------------------
    // Configuration
    // -------------------------------------------------------------------------

    public function setDebug(bool $value = true): void           { $this->debug = $value; }
    public function setEncryptKey(string $value = 'mcp64'): void { $this->encryptKey = $value; }

    /**
     * setEncryptedColumns
     * Encrypts only the given columns of a table in insert() and update(). It works
     * whether or not $encrypt was enabled in the constructor. Tables without this
     * setting keep the constructor behavior ($encrypt = true encrypts every field).
     * An empty list disables encryption for the table.
     *
     * @param string $table    Table name as passed to insert()/update() (without prefix)
     * @param array  $columns  Column names to encrypt (case-insensitive)
     *
     * Example:
     *   $conn->setEncryptedColumns('clienti', ['codice_fiscale', 'iban']);
     *   $conn->insert('clienti', ['nome' => 'Mario', 'codice_fiscale' => 'RSSMRA80A01H501Z']);
     */
    public function setEncryptedColumns(string $table, array $columns): void {
        $this->encryptedColumns[$table] = array_map('strtolower', $columns);
    }

    /**
     * setPrefix
     * Prefix added to simple table names in insert, update, delete, select, lookup,
     * count, sum, max, truncate and tableExists. Not applied by query() (raw SQL) or
     * to table expressions that are not a plain name (JOINs, aliases, `db.table`).
     *
     * Example:
     *   $conn->setPrefix('app_');
     *   $conn->count('users');   // SELECT COUNT(*) FROM app_users
     */
    public function setPrefix(string $value = ''): void {
        $this->prefix = $value;
        $this->columnTypes = [];
    }

    /**
     * setTable
     *
     * @deprecated 2.1.0 Had no effect; the prefix is now applied automatically. Kept so existing calls do not fail.
     */
    public function setTable(string $table): void {}

    /**
     * setThrowExceptions
     * When enabled, DB errors throw a RuntimeException instead of returning false.
     *
     * Example:
     *   $conn->setThrowExceptions(true);
     *   try {
     *       $conn->insert('orders', $data);
     *   } catch (RuntimeException $e) {
     *       error_log($e->getMessage());
     *   }
     */
    public function setThrowExceptions(bool $value = true): void {
        $this->throwExceptions = $value;
    }

    // -------------------------------------------------------------------------
    // Transactions
    // -------------------------------------------------------------------------

    /**
     * beginTransaction
     * Starts a transaction (disables autocommit).
     *
     * Example:
     *   $conn->setThrowExceptions(true);
     *   $conn->beginTransaction();
     *   try {
     *       $conn->insert('ordini', $ordine);
     *       $conn->update('magazzino', $qty, "prodottoID=$id");
     *       $conn->commit();
     *   } catch (RuntimeException $e) {
     *       $conn->rollback();
     *   }
     */
    public function beginTransaction(): bool {
        if (!$this->ensureConnected()) return false;
        return $this->conDB->begin_transaction();
    }

    /**
     * commit
     * Commits the current transaction.
     */
    public function commit(): bool {
        if (!$this->ensureConnected()) return false;
        return $this->conDB->commit();
    }

    /**
     * rollback
     * Rolls back the current transaction.
     */
    public function rollback(): bool {
        if (!$this->ensureConnected()) return false;
        return $this->conDB->rollback();
    }

    // -------------------------------------------------------------------------
    // CRUD
    // -------------------------------------------------------------------------

    /**
     * insert
     *
     * @param string $table
     * @param array  $insert  Associative array of field => value
     * @return bool
     *
     * Example:
     *   $result = $conn->insert("dipendenti", [
     *       'cognome'    => 'Rossi',
     *       'nome'       => 'Mario',
     *       'stipendio'  => 4420.00,
     *       'assunto_il' => date("Y-m-d"),
     *   ]);
     *   if ($result) echo $conn->insert_id;
     */
    public function insert(string $table, array $insert): bool {
        if ($table === '' || empty($insert)) return false;
        if (!$this->ensureConnected()) return false;

        $insert = $this->encryptFields($table, $insert);
        $table  = $this->prefixTable($table);

        $fields       = implode(',', array_keys($insert));
        $placeholders = implode(',', array_fill(0, count($insert), '?'));
        $values       = array_values($insert);
        $type         = $this->buildTypeString($table, array_keys($insert));

        $sql = "INSERT INTO $table ($fields) VALUES ($placeholders)";

        if ($this->runPrepared($sql, $type, $values) === false) return false;
        $this->insert_id = $this->conDB->insert_id;
        return true;
    }

    /**
     * update
     *
     * @param string $table
     * @param array  $update       Associative array of field => value
     * @param string $where        WHERE clause (without the WHERE keyword)
     * @param array  $whereParams  Parameters to bind (replace ? placeholders in $where)
     * @return bool
     *
     * Example:
     *   $conn->update("dipendenti", ['stipendio' => 5000.00], "id = ?", [2]);
     *   echo $conn->affected_rows;
     */
    public function update(string $table, array $update, string $where = '', array $whereParams = []): bool {
        if ($table === '' || empty($update)) return false;
        if (!$this->ensureConnected()) return false;

        $update = $this->encryptFields($table, $update);
        $table  = $this->prefixTable($table);

        $setParts = array_map(fn(string $f): string => "$f=?", array_keys($update));
        $values   = array_values($update);
        $type     = $this->buildTypeString($table, array_keys($update));

        if ($where !== '' && !empty($whereParams)) {
            $where = $this->replaceParams($where, $whereParams);
            if ($where === false) return false;
        }

        $sql = "UPDATE $table SET " . implode(', ', $setParts) . ($where !== '' ? " WHERE $where" : '');

        $affected = $this->runPrepared($sql, $type, $values);
        if ($affected === false) return false;
        $this->affected_rows = $affected;
        return true;
    }

    /**
     * delete
     *
     * @param string $table
     * @param string $where   WHERE clause (without the WHERE keyword)
     * @param array  $params  Parameters to bind (replace ? placeholders in $where)
     * @return bool
     *
     * Example:
     *   $conn->delete("dipendenti", "ID=?", [7]);
     *   echo $conn->affected_rows;
     */
    public function delete(string $table, string $where = '', array $params = []): bool {
        if ($table === '') return false;

        $table = $this->prefixTable($table);
        $sql   = "DELETE FROM $table" . ($where !== '' ? " WHERE $where" : '');
        if ($this->execute($sql, $params) === false) return false;

        $this->affected_rows = $this->conDB->affected_rows;
        return true;
    }

    /**
     * select
     * Returns a raw mysqli_result for manual iteration.
     *
     * @param string $table
     * @param string $fields
     * @param string $where   WHERE clause (without the WHERE keyword)
     * @param array  $params  Parameters to bind (replace ? placeholders in $where)
     * @return mysqli_result|false
     *
     * Example:
     *   $result = $conn->select("dipendenti", "*", "stipendio > ?", [1300]);
     *   while ($row = $result->fetch_assoc()) {
     *       echo $row['cognome'];
     *   }
     */
    public function select(string $table, string $fields, string $where = '', array $params = []): mysqli_result|false {
        if ($table === '' || $fields === '') return false;

        $table  = $this->prefixTable($table);
        $sql    = "SELECT $fields FROM $table" . ($where !== '' ? " WHERE $where" : '');
        $result = $this->execute($sql, $params);
        if ($result === false) return false;

        $this->num_rows = $result->num_rows;
        return $result;
    }

    /**
     * lookup
     * Returns an array of rows, or a single associative array when only one row is found.
     *
     * @param string $fields        Fields to SELECT
     * @param string $table         Table name (also accepts JOIN syntax)
     * @param string $where         WHERE clause
     * @param string $order         ORDER BY clause
     * @param array  $replacements  Parameters to bind (replace ? placeholders)
     * @param string $groupBy       GROUP BY clause
     * @param string $having        HAVING clause
     * @param int    $limit         LIMIT  (0 = no limit)
     * @param int    $offset        OFFSET (ignored when $limit = 0)
     * @return array|false
     *
     * Example:
     *   // Paginazione con raggruppamento
     *   $rows = $conn->lookup(
     *       'reparto, COUNT(*) AS totale',
     *       'dipendenti',
     *       'attivo = ?',
     *       'reparto',
     *       [1],
     *       'reparto',
     *       'COUNT(*) > 2',
     *       10,
     *       0
     *   );
     *
     *   // JOIN
     *   $rows = $conn->lookup(
     *       'u.nome, o.totale',
     *       'users u JOIN orders o ON u.id = o.user_id',
     *       'u.attivo = 1'
     *   );
     */
    public function lookup(
        string $fields = '',
        string $table = '',
        string $where = '',
        string $order = '',
        array  $replacements = [],
        string $groupBy = '',
        string $having = '',
        int    $limit = 0,
        int    $offset = 0
    ): array|false {
        if ($fields === '' || $table === '') return false;

        $table = $this->prefixTable($table);
        $query = "SELECT $fields FROM $table";
        if ($where   !== '') $query .= " WHERE $where";
        if ($groupBy !== '') $query .= " GROUP BY $groupBy";
        if ($having  !== '') $query .= " HAVING $having";
        if ($order   !== '') $query .= " ORDER BY $order";
        if ($limit    >  0)  $query .= " LIMIT $limit" . ($offset > 0 ? " OFFSET $offset" : '');

        $result = $this->execute($query, $replacements);
        if ($result === false) return false;

        $this->num_rows = $result->num_rows;
        $rows = $result->fetch_all(MYSQLI_ASSOC);

        // Every value is tried, not only the configured columns: with JOINs and aliases
        // result names differ from column names, and plain values come back unchanged.
        if ($this->encrypt || $this->encryptedColumns !== []) $rows = array_map(fn(array $row): array => $this->decryptDataArray($row), $rows);

        return $this->num_rows === 1 ? $rows[0] : $rows;
    }

    /**
     * count
     *
     * @param string $table
     * @param string $where   WHERE clause (without the WHERE keyword)
     * @param array  $params  Parameters to bind (replace ? placeholders)
     * @return int|false
     *
     * Example:
     *   $n = $conn->count("dipendenti", "reparto=?", ['IT']);
     */
    public function count(string $table, string $where = '', array $params = []): int|false {
        if ($table === '') return false;

        $aggregate = $this->aggregate('COUNT(*)', $table, $where, $params);
        return $aggregate === false ? false : (int) $aggregate['value'];
    }

    /**
     * sum
     *
     * @param string $field
     * @param string $table
     * @param string $where   WHERE clause (without the WHERE keyword)
     * @param array  $params  Parameters to bind (replace ? placeholders)
     * @return float|null|false  null when no rows match, false on error
     *
     * Example:
     *   $totale = $conn->sum('stipendio', 'dipendenti', 'reparto=?', ['IT']);
     */
    public function sum(string $field, string $table, string $where = '', array $params = []): float|null|false {
        if ($field === '' || $table === '') return false;

        $aggregate = $this->aggregate("SUM($field)", $table, $where, $params);
        if ($aggregate === false) return false;
        return $aggregate['value'] === null ? null : (float) $aggregate['value'];
    }

    /**
     * max
     *
     * @param string $field
     * @param string $table
     * @param string $where   WHERE clause (without the WHERE keyword)
     * @param array  $params  Parameters to bind (replace ? placeholders)
     * @return float|string|null|false  float for numeric columns, string otherwise
     *                                   (dates, text), null when no rows match, false on error
     *
     * Example:
     *   $massimo = $conn->max('stipendio', 'dipendenti');
     *   $ultima  = $conn->max('assunto_il', 'dipendenti');   // '2026-03-27'
     */
    public function max(string $field, string $table, string $where = '', array $params = []): float|string|null|false {
        if ($field === '' || $table === '') return false;

        $aggregate = $this->aggregate("MAX($field)", $table, $where, $params);
        if ($aggregate === false) return false;
        if ($aggregate['value'] === null) return null;
        return $aggregate['numeric'] ? (float) $aggregate['value'] : (string) $aggregate['value'];
    }

    /**
     * query
     * Executes a raw SQL query with optional parameter binding.
     *
     * @param string $query
     * @param array  $replacements  Parameters to bind (replace ? placeholders)
     * @return mysqli_result|bool
     *
     * Example:
     *   $result = $conn->query("SELECT * FROM dipendenti WHERE stipendio > ?", [1300]);
     *   while ($obj = $result->fetch_object()) {
     *       echo $obj->cognome;
     *   }
     *
     *   $conn->query("UPDATE dipendenti SET attivo=? WHERE ID=?", [0, 5]);
     */
    public function query(string $query, array $replacements = []): mysqli_result|bool {
        $result = $this->execute($query, $replacements);
        if ($result === false) return false;

        // DDL may change column types cached by buildTypeString()
        if (preg_match('/^\s*(ALTER|CREATE|DROP|RENAME)\b/i', $query)) $this->columnTypes = [];

        $this->affected_rows = $this->conDB->affected_rows;
        $this->insert_id     = $this->conDB->insert_id;
        if ($result instanceof mysqli_result) {
            $this->num_rows = $result->num_rows;
        }
        return $result;
    }

    /**
     * truncate
     *
     * @param string $table
     * @return bool
     */
    public function truncate(string $table): bool {
        if ($table === '') return false;

        $table = $this->prefixTable($table);
        return $this->execute("TRUNCATE `$table`") !== false;
    }

    /**
     * tableExists
     *
     * @param string $table
     * @return bool
     *
     * Example:
     *   if ($conn->tableExists("dipendenti")) { ... }
     */
    public function tableExists(string $table): bool {
        if ($table === '') return false;

        // Exact match: SHOW TABLES LIKE would treat "_" and "%" in the name as wildcards
        $result = $this->execute(
            'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$this->prefixTable($table)]
        );
        return $result && $result->num_rows > 0;
    }

    // -------------------------------------------------------------------------
    // Query log
    // -------------------------------------------------------------------------

    /**
     * getQueryLog
     * Returns all queries executed while debug is enabled.
     * Each entry: ['query' => string, 'time_ms' => float]
     *
     * Example:
     *   $conn->setDebug(true);
     *   // ... run queries ...
     *   foreach ($conn->getQueryLog() as $entry) {
     *       echo $entry['time_ms'] . 'ms  ' . $entry['query'] . PHP_EOL;
     *   }
     */
    public function getQueryLog(): array {
        return $this->queryLog;
    }

    /**
     * clearQueryLog
     */
    public function clearQueryLog(): void {
        $this->queryLog = [];
    }

    // -------------------------------------------------------------------------
    // Encryption (public API)
    // -------------------------------------------------------------------------

    /**
     * encryptDataString
     *
     * @param string $value
     * @return string
     */
    public function encryptDataString(string $value): string {
        return $this->encryptData($value);
    }

    /**
     * encryptDataArray
     *
     * @param array $data
     * @return array
     */
    public function encryptDataArray(array $data): array {
        // null stays NULL in the database instead of becoming an encrypted empty string
        return array_map(fn(mixed $value): ?string => $value === null ? null : $this->encryptData((string) $value), $data);
    }

    /**
     * decryptDataString
     * Values that cannot be decrypted are returned unchanged.
     *
     * @param string $value
     * @return string
     */
    public function decryptDataString(string $value): string {
        return $this->decryptValue($value);
    }

    /**
     * decryptDataArray
     * Decrypts a flat associative array (field => encrypted_value).
     * null and values that cannot be decrypted are returned unchanged.
     *
     * @param array $data
     * @return array
     */
    public function decryptDataArray(array $data): array {
        return array_map(fn(mixed $value): mixed => $this->decryptValue($value), $data);
    }

    // -------------------------------------------------------------------------
    // Language
    // -------------------------------------------------------------------------

    /**
     * language
     * Sets the language for internal error messages.
     *
     * @param string $language  'IT' or 'EN'
     */
    public function language(string $language): void {
        if ($language === 'IT') {
            $this->language = [
                'incorrect_params' => 'Il numero dei parametri non è corretto',
                'db_error_title'   => '[mcpDB] ERRORE DATABASE',
                'db_error_label'   => 'Errore',
                'close'            => 'Chiudi',
            ];
        } elseif ($language === 'EN') {
            $this->language = [
                'incorrect_params' => 'Incorrect parameters',
                'db_error_title'   => '[mcpDB] DATABASE ERROR',
                'db_error_label'   => 'Error',
                'close'            => 'Close',
            ];
        }
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * detectType
     * Maps a MySQL DATA_TYPE string to a mysqli bind_param type character.
     */
    private function detectType(string $value): string {
        // blob is bound as 's': 'b' would require send_long_data() and otherwise sends no data
        return match ($value) {
            'int'    => 'i',
            'double' => 'd',
            default  => 's',
        };
    }

    /**
     * prefixTable
     * Adds the configured prefix to a plain table name. Expressions (JOINs, aliases,
     * `db.table`, backticks) are returned unchanged.
     */
    private function prefixTable(string $table): string {
        if ($this->prefix === '' || !preg_match('/^\w+$/', $table)) return $table;
        return $this->prefix . $table;
    }

    /**
     * buildTypeString
     * Builds the bind_param type string for a set of fields. Column types are read
     * from INFORMATION_SCHEMA once per table and cached; unknown fields default to 's'.
     */
    private function buildTypeString(string $table, array $fields): string {
        if (!isset($this->columnTypes[$table])) {
            $this->columnTypes[$table] = [];
            $result = $this->conDB->query(
                "SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME   = '" . $this->conDB->real_escape_string($table) . "'"
            );
            if ($result) {
                while ($row = $result->fetch_row()) {
                    // MySQL column names are case-insensitive
                    $this->columnTypes[$table][strtolower($row[0])] = $this->detectType($row[1]);
                }
            }
        }

        $type = '';
        foreach ($fields as $field) {
            $type .= $this->columnTypes[$table][strtolower($field)] ?? 's';
        }
        return $type;
    }

    /**
     * execute
     * Binds ? parameters, runs the query, shows/logs it in debug mode and captures errors.
     *
     * @param string $sql
     * @param array  $params  Parameters to bind (replace ? placeholders)
     * @return mysqli_result|bool  false on error or placeholder mismatch
     */
    private function execute(string $sql, array $params = []): mysqli_result|bool {
        if (!$this->ensureConnected()) return false;

        $sql = $this->replaceParams($sql, $params);
        if ($sql === false) return false;

        if ($this->debug) $this->showDebug($sql);

        $start  = microtime(true);
        $result = $this->conDB->query($sql);
        $this->logQuery($sql, microtime(true) - $start);

        if ($result === false) $this->captureError();
        return $result;
    }

    /**
     * aggregate
     * Runs SELECT <expression> FROM <table> [WHERE ...] and returns the single value.
     *
     * @return array{value: mixed, numeric: bool}|false  Raw value (null when no rows match)
     *                                                   and whether the result column is numeric
     */
    private function aggregate(string $expression, string $table, string $where, array $params): array|false {
        $table  = $this->prefixTable($table);
        $sql    = "SELECT $expression FROM $table" . ($where !== '' ? " WHERE $where" : '');
        $result = $this->execute($sql, $params);
        if ($result === false) return false;

        $numericTypes = [
            MYSQLI_TYPE_TINY, MYSQLI_TYPE_SHORT, MYSQLI_TYPE_INT24, MYSQLI_TYPE_LONG, MYSQLI_TYPE_LONGLONG,
            MYSQLI_TYPE_DECIMAL, MYSQLI_TYPE_NEWDECIMAL, MYSQLI_TYPE_FLOAT, MYSQLI_TYPE_DOUBLE,
        ];
        return [
            'value'   => $result->fetch_row()[0],
            'numeric' => in_array($result->fetch_field_direct(0)->type, $numericTypes, true),
        ];
    }

    /**
     * runPrepared
     * Prepares, binds and executes a native prepared statement.
     *
     * @return int|false  Affected rows, false on error
     */
    private function runPrepared(string $sql, string $type, array $values): int|false {
        $debugSql = $this->debug ? $this->interpolateForDebug($sql, $values) : '';
        if ($this->debug) $this->showDebug($debugSql);

        $start = microtime(true);
        $stmt  = $this->conDB->prepare($sql);
        if (!$stmt) {
            $this->logQuery($debugSql, microtime(true) - $start);
            $this->captureError();
            return false;
        }
        // finally: the statement is closed even when captureError() throws
        try {
            $stmt->bind_param($type, ...$values);
            $executed = $stmt->execute();
            $this->logQuery($debugSql, microtime(true) - $start);
            if (!$executed) {
                $this->captureError();
                return false;
            }
            // Read before close(): afterwards the connection reports -1
            return $stmt->affected_rows;
        } finally {
            $stmt->close();
        }
    }

    /**
     * interpolateForDebug
     * Fills the first count($values) placeholders of a prepared statement, for display only.
     * Any later "?" (e.g. inside an already substituted WHERE value) is left untouched.
     */
    private function interpolateForDebug(string $sql, array $values): string {
        $parts = explode('?', $sql, count($values) + 1);
        $out   = array_shift($parts);
        foreach ($values as $i => $value) {
            $out .= $this->quoteValue($value) . ($parts[$i] ?? '');
        }
        return $out;
    }

    /**
     * replaceParams
     * Replaces ? placeholders with properly escaped values.
     * String values are escaped with real_escape_string to prevent SQL injection.
     *
     * @param string $query
     * @param array  $replacements
     * @return string|false  Returns false if placeholder count doesn't match
     *
     * Requires an open connection (real_escape_string).
     */
    private function replaceParams(string $query, array $replacements): string|false {
        if (empty($replacements)) return $query;

        // Split once and rebuild: values are never re-scanned, so a "?" or a
        // backslash inside a value cannot be taken as a placeholder or regex escape.
        $parts = explode('?', $query);
        if (count($parts) - 1 !== count($replacements)) {
            $this->last_errno = 0;
            $this->last_error = $this->language['incorrect_params'];
            return false;
        }

        $query = array_shift($parts);
        foreach (array_values($replacements) as $i => $value) {
            $query .= $this->quoteValue($value) . $parts[$i];
        }
        return $query;
    }

    /**
     * quoteValue
     * Converts a PHP value into an SQL literal.
     */
    private function quoteValue(mixed $value): string {
        return match (true) {
            $value === null                  => 'NULL',
            is_bool($value)                  => $value ? '1' : '0',
            is_int($value), is_float($value) => (string) $value,
            default                          => "'" . $this->conDB->real_escape_string((string) $value) . "'",
        };
    }

    /**
     * captureError
     * Reads the last mysqli error and reports it.
     */
    private function captureError(): void {
        $this->last_errno = $this->conDB->errno ?? 0;
        $this->last_error = $this->conDB->error ?? '';
        $this->reportError();
    }

    /**
     * reportError
     * Throws a RuntimeException if enabled, otherwise shows the error modal in debug mode.
     */
    private function reportError(): void {
        if ($this->throwExceptions) {
            throw new RuntimeException("[mcpDB] {$this->last_error} (#{$this->last_errno})");
        }
        if ($this->debug) {
            $this->showErrors(true);
        }
    }

    /**
     * logQuery
     * Appends a query and its execution time to the internal log.
     * Only active when debug mode is enabled.
     */
    private function logQuery(string $query, float $elapsedSeconds): void {
        if (!$this->debug) return;
        $this->queryLog[] = [
            'query'   => $query,
            'time_ms' => round($elapsedSeconds * 1000, 3),
        ];
    }

    // -------------------------------------------------------------------------
    // Encryption (private)
    // -------------------------------------------------------------------------

    /**
     * deriveKey
     * Derives a 256-bit key from the configured passphrase. Without this, openssl
     * would silently pad or truncate the passphrase to 32 bytes.
     */
    private function deriveKey(): string {
        return hash_hkdf('sha256', $this->encryptKey, 32, 'mcpDB AES-256-GCM');
    }

    /**
     * AES-256-GCM (authenticated: tampered values fail to decrypt).
     * Format: "mcp2:" . base64(iv[12] . tag[16] . ciphertext)
     */
    private function encryptData(string $data): string {
        $iv        = random_bytes(12);
        $tag       = '';
        $encrypted = openssl_encrypt($data, 'aes-256-gcm', $this->deriveKey(), OPENSSL_RAW_DATA, $iv, $tag);
        return self::CIPHER_PREFIX . base64_encode($iv . $tag . $encrypted);
    }

    /**
     * Decrypts the current format (AES-256-GCM) and the formats written before 2.1.0
     * (AES-256-CBC with random IV "base64(iv)::ciphertext", and legacy fixed IV),
     * so existing data stays readable; it is rewritten in the current format when saved again.
     */
    private function decryptData(string $data): string|false {
        if (str_starts_with($data, self::CIPHER_PREFIX)) {
            $raw = base64_decode(substr($data, strlen(self::CIPHER_PREFIX)), true);
            if ($raw === false || strlen($raw) < 28) return false;
            return openssl_decrypt(
                substr($raw, 28), 'aes-256-gcm', $this->deriveKey(), OPENSSL_RAW_DATA,
                substr($raw, 0, 12), substr($raw, 12, 16)
            );
        }

        if (str_contains($data, '::')) {
            [$ivEncoded, $encrypted] = explode('::', $data, 2);
            $iv = base64_decode($ivEncoded, true);
            // Not our format (e.g. plain text containing "::"): openssl would warn on a bad IV
            if ($iv === false || strlen($iv) !== 16) return false;
        } else {
            // legacy format: fixed IV
            $iv        = '1234567891011121';
            $encrypted = $data;
        }
        // Skip openssl for values that cannot be base64 ciphertext (most plain text)
        if (strlen($encrypted) < 24 || strlen($encrypted) % 4 !== 0 || !preg_match('~^[A-Za-z0-9+/]+={0,2}$~', $encrypted)) {
            return false;
        }
        return openssl_decrypt($encrypted, 'AES-256-CBC', $this->encryptKey, 0, $iv);
    }

    /**
     * encryptFields
     * Encrypts the fields of an insert/update according to setEncryptedColumns(),
     * or every field when the table is not configured and $encrypt is enabled.
     */
    private function encryptFields(string $table, array $data): array {
        if (!isset($this->encryptedColumns[$table])) {
            return $this->encrypt ? $this->encryptDataArray($data) : $data;
        }

        $columns = $this->encryptedColumns[$table];
        foreach ($data as $field => $value) {
            if ($value !== null && in_array(strtolower($field), $columns, true)) {
                $data[$field] = $this->encryptData((string) $value);
            }
        }
        return $data;
    }

    /**
     * decryptValue
     * Decrypts a single value; null, non-strings and values that cannot be decrypted
     * (e.g. stored before encryption was enabled) are returned unchanged.
     */
    private function decryptValue(mixed $value): mixed {
        if (!is_string($value)) return $value;
        $result = $this->decryptData($value);
        return $result === false ? $value : $result;
    }

    // -------------------------------------------------------------------------
    // Display
    // -------------------------------------------------------------------------

    /**
     * showErrors
     * Renders a self-contained centered modal with the error details.
     * All styles are inline so it works without any external CSS.
     * Multiple calls stack modals; each has its own close button.
     * Clicking the backdrop also closes the modal.
     *
     * @param bool   $showLastError  Include last_errno / last_error in the body
     * @param string $message        Optional custom message
     */
    public function showErrors(bool $showLastError = false, string $message = ''): void {
        if ($message === '' && !$showLastError) return;

        $errno      = (int) $this->last_errno;
        $error      = htmlspecialchars($this->last_error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $msg        = htmlspecialchars($message,          ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title      = $this->language['db_error_title'];
        $errorLabel = $this->language['db_error_label'];
        $closeLabel = $this->language['close'];

        $parts = [];
        if ($showLastError)   $parts[] = "$errorLabel <b>#$errno</b><br><br><code>$error</code>";
        if ($message !== '') $parts[] = $msg;
        $body = implode('<br><br>', $parts);

        echo <<<HTML
        <script>
        (function () {
            var backdrop = document.createElement('div');
            backdrop.style.cssText =
                'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:99998;'
              + 'display:flex;align-items:center;justify-content:center;';

            backdrop.innerHTML =
                '<div style="background:#fff;border-radius:6px;'
              + 'box-shadow:0 8px 32px rgba(0,0,0,.45);width:520px;max-width:90vw;'
              + 'font-family:Arial,sans-serif;overflow:hidden;">'
              +   '<div style="background:#C00;color:#fff;padding:12px 16px;'
              +        'display:flex;justify-content:space-between;align-items:center;">'
              +     '<span style="font-weight:bold;font-size:.95rem;letter-spacing:.03em">'
              +       '&#9888;&nbsp;$title'
              +     '</span>'
              +     '<button class="mcpdb-close" '
              +       'style="background:none;border:none;color:#fff;font-size:1.5rem;'
              +              'line-height:1;cursor:pointer;padding:0 4px;" title="$closeLabel">'
              +       '&times;'
              +     '</button>'
              +   '</div>'
              +   '<div style="padding:20px 24px;font-size:.88rem;line-height:1.7;'
              +        'color:#222;word-break:break-word;">'
              +     '$body'
              +   '</div>'
              +   '<div style="padding:12px 24px;border-top:1px solid #e0e0e0;text-align:right;">'
              +     '<button class="mcpdb-close" '
              +       'style="background:#C00;color:#fff;border:none;padding:8px 22px;'
              +              'border-radius:4px;cursor:pointer;font-size:.88rem;font-weight:bold;">'
              +       '$closeLabel'
              +     '</button>'
              +   '</div>'
              + '</div>';

            // One handler for the backdrop and both close buttons
            backdrop.addEventListener('click', function (e) {
                if (e.target === backdrop || e.target.closest('.mcpdb-close')) backdrop.remove();
            });

            if (document.body) {
                document.body.appendChild(backdrop);
            } else {
                document.addEventListener('DOMContentLoaded', function () {
                    document.body.appendChild(backdrop);
                });
            }
        }());
        </script>
        HTML;
    }

    /**
     * showDebug
     * Renders a single floating debug window that accumulates all query entries
     * separated by a divider. The window is draggable and collapsible.
     * CSS + JS are emitted once on the first call; each subsequent call appends
     * a new entry to the window body via an inline script, without ever altering
     * the page's HTML structure.
     */
    public function showDebug(string $message): void {
        if (!$this->debugStyleEmitted) {
            echo <<<HTML
            <style>
            #mcpdb-win {
                position: fixed; top: 10px; right: 10px; z-index: 9999;
                width: 520px; max-width: calc(100vw - 20px); max-height: 80vh;
                border: 2px solid #900; border-radius: 4px;
                background: #ededed; font-family: monospace;
                /* Own colors: otherwise the text inherits the host page's (e.g. light text on dark themes) */
                color: #222; color-scheme: light;
                box-shadow: 0 4px 16px rgba(0,0,0,.4);
                display: flex; flex-direction: column;
            }
            #mcpdb-hdr {
                background: #C00; color: #fff;
                padding: 5px 8px; cursor: move; user-select: none;
                display: flex; justify-content: space-between; align-items: center;
                border-radius: 2px 2px 0 0; flex-shrink: 0;
            }
            #mcpdb-hdr span { font-size: .8rem; font-weight: bold; letter-spacing: .05em; }
            #mcpdb-hdr-btns { display: flex; gap: 4px; }
            #mcpdb-hdr-btns button {
                background: none; border: 1px solid rgba(255,255,255,.5);
                color: #fff; cursor: pointer; border-radius: 3px;
                font-size: .9rem; line-height: 1; width: 22px; height: 22px;
            }
            #mcpdb-hdr-btns button:hover { background: rgba(255,255,255,.2); }
            #mcpdb-body {
                overflow-y: auto; padding: 8px 12px; flex-grow: 1;
            }
            #mcpdb-body::-webkit-scrollbar { width: 6px; }
            #mcpdb-body::-webkit-scrollbar-thumb { background: #bbb; border-radius: 3px; }
            .mcpdb-entry {
                font-size: .8rem; line-height: 1.6;
                white-space: pre-wrap; word-break: break-all;
                padding: 4px 0;
            }
            .mcpdb-sep { border: none; border-top: 1px solid #bbb; margin: 6px 0; }
            </style>
            <script>
            (function () {
                var win = document.createElement('div');
                win.id  = 'mcpdb-win';
                win.innerHTML =
                    '<div id="mcpdb-hdr">' +
                        '<span>[mcpDB] DEBUG</span>' +
                        '<div id="mcpdb-hdr-btns">' +
                            '<button id="mcpdb-btn-collapse" title="Comprimi">&#8722;</button>' +
                            '<button id="mcpdb-btn-close"    title="Chiudi">&#215;</button>' +
                        '</div>' +
                    '</div>' +
                    '<div id="mcpdb-body"></div>';
                document.body.appendChild(win);

                // --- drag ---
                var hdr = win.querySelector('#mcpdb-hdr');
                hdr.addEventListener('mousedown', function (e) {
                    if (e.target.tagName === 'BUTTON') return;
                    var ox = e.clientX - win.offsetLeft,
                        oy = e.clientY - win.offsetTop;
                    function onMove(e) {
                        win.style.right  = 'auto';
                        win.style.left   = Math.max(0, e.clientX - ox) + 'px';
                        win.style.top    = Math.max(0, e.clientY - oy) + 'px';
                    }
                    function onUp() {
                        document.removeEventListener('mousemove', onMove);
                        document.removeEventListener('mouseup',   onUp);
                    }
                    document.addEventListener('mousemove', onMove);
                    document.addEventListener('mouseup',   onUp);
                });

                // --- collapse ---
                var collapsed = false;
                win.querySelector('#mcpdb-btn-collapse').addEventListener('click', function () {
                    var body = win.querySelector('#mcpdb-body');
                    collapsed = !collapsed;
                    body.style.display  = collapsed ? 'none' : '';
                    this.innerHTML      = collapsed ? '&#43;' : '&#8722;';
                    win.style.maxHeight = collapsed ? 'none'  : '80vh';
                });

                // --- close ---
                win.querySelector('#mcpdb-btn-close').addEventListener('click', function () {
                    win.remove();
                });

                window._mcpdbWin = win;
            }());
            </script>
            HTML;
            $this->debugStyleEmitted = true;
        }

        $this->debugPanelCount++;
        $id      = 'mcpdb-e-' . $this->debugPanelCount;
        $safeMsg = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // L'entry viene emessa hidden; lo script la sposta nel corpo della finestra.
        echo <<<HTML
            <div id="$id" class="mcpdb-entry" style="display:none">$safeMsg</div>
            <script>
            (function () {
                var body = document.getElementById('mcpdb-body');
                if (!body) return;
                if (body.children.length > 0) {
                    body.insertAdjacentHTML('beforeend', '<hr class="mcpdb-sep">');
                }
                var e = document.getElementById('$id');
                e.style.display = '';
                body.appendChild(e);
                body.scrollTop = body.scrollHeight;
            }());
            </script>
        HTML;
    }

}
