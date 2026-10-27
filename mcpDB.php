<?php
/**
 * MySQLi Database Class Wrapper
 *
 * @category  Database Access
 * @package   Database
 * @author    Giuseppe Solla [zeroviger] <giuseppe@solla.it>
 * @copyright Copyright (c) 2026, zeroviger
 * @license   GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 * @version   2.0.0 (2026-03-27)
 *
 *  List methods:
 *
 *      connect
 *      disconnect
 *      beginTransaction
 *      commit
 *      rollback
 *      insert
 *      update
 *      delete
 *      select
 *      query
 *      lookup
 *      count
 *      truncate
 *      tableExists
 *      sum
 *      max
 *      decryptDataString
 *      decryptDataArray
 *      encryptDataString
 *      encryptDataArray
 *      getQueryLog
 *      clearQueryLog
 *      setThrowExceptions
 *
 */
class mcpDB {

    private ?mysqli $conDB = null;
    private string $servername;
    private string $username;
    private string $password;
    private string $database;
    private int $port;
    private bool $encrypt = false;
    private string $prefix = '';
    private string $table = '';
    private string $encryptKey = 'mcp64';
    private bool $throwExceptions = false;
    private array $queryLog = [];
    private bool $debugStyleEmitted = false;
    private int $debugPanelCount = 0;

    public int $returned_rows = 0;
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

        if (!extension_loaded('mysqli')) {
            $this->showErrors(false, "Mysqli extension is not enabled!");
            exit;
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
     */
    private function ensureConnected(): void {
        if ($this->conDB !== null) return;

        // In PHP 8 mysqli throws mysqli_sql_exception by default.
        // We disable that so query errors return false and are handled by captureError().
        mysqli_report(MYSQLI_REPORT_OFF);

        $this->conDB = new mysqli(
            $this->servername,
            $this->username,
            $this->password,
            $this->database,
            $this->port
        );

        if ($this->conDB->connect_errno) {
            $this->last_errno = $this->conDB->connect_errno;
            $this->last_error = $this->conDB->connect_error;
            $this->conDB = null;
            $this->showErrors(true);
            exit;
        }

        // utf8mb4 supports the full Unicode range including emoji (unlike utf8/utf8mb3)
        $this->conDB->set_charset('utf8mb4');
    }

    /**
     * connect
     * Forces an immediate connection. Useful to test credentials on startup.
     */
    public function connect(): void {
        $this->ensureConnected();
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

    public function setPrefix(string $value = ''): void          { $this->prefix = $value; }
    public function setDebug(bool $value = true): void           { $this->debug = $value; }
    public function setTable(string $table): void                { $this->table = $this->prefix . $table; }
    public function setEncryptKey(string $value = 'mcp64'): void { $this->encryptKey = $value; }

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
        $this->ensureConnected();
        return $this->conDB->begin_transaction();
    }

    /**
     * commit
     * Commits the current transaction.
     */
    public function commit(): bool {
        $this->ensureConnected();
        return $this->conDB->commit();
    }

    /**
     * rollback
     * Rolls back the current transaction.
     */
    public function rollback(): bool {
        $this->ensureConnected();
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
        $this->ensureConnected();

        if ($this->encrypt) $insert = $this->encryptArray($insert);

        $fields       = implode(',', array_keys($insert));
        $placeholders = implode(',', array_fill(0, count($insert), '?'));
        $values       = array_values($insert);
        $type         = $this->buildTypeString($table, array_keys($insert));

        $sql = "INSERT INTO $table ($fields) VALUES ($placeholders)";

        if ($this->debug) {
            $this->showDebug($this->replaceParams($sql, $values) ?: $sql);
        }

        $stmt = $this->conDB->prepare($sql);
        if (!$stmt) {
            $this->captureError();
            return false;
        }
        $stmt->bind_param($type, ...$values);
        if ($stmt->execute()) {
            $this->insert_id = $this->conDB->insert_id;
            $stmt->close();
            return true;
        }
        $this->captureError();
        $stmt->close();
        return false;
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
        $this->ensureConnected();

        if ($this->encrypt) $update = $this->encryptArray($update);

        $setParts = array_map(fn(string $f): string => "$f=?", array_keys($update));
        $values   = array_values($update);
        $type     = $this->buildTypeString($table, array_keys($update));

        if ($where !== '' && !empty($whereParams)) {
            $where = $this->replaceParams($where, $whereParams);
            if ($where === false) return false;
        }

        $sql = "UPDATE $table SET " . implode(', ', $setParts) . ($where !== '' ? " WHERE $where" : '');

        $stmt = $this->conDB->prepare($sql);
        if (!$stmt) {
            $this->captureError();
            return false;
        }
        $stmt->bind_param($type, ...$values);
        if ($stmt->execute()) {
            $this->affected_rows = $this->conDB->affected_rows;
            $stmt->close();
            return true;
        }
        $this->captureError();
        $stmt->close();
        return false;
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
        $sql = "DELETE FROM $table" . ($where !== '' ? " WHERE $where" : '');
        $sql = $this->replaceParams($sql, $params);
        if ($sql === false) return false;

        $this->ensureConnected();
        $start  = microtime(true);
        $result = $this->conDB->query($sql);
        $this->logQuery($sql, microtime(true) - $start);

        if ($result === true) {
            $this->affected_rows = $this->conDB->affected_rows;
            return true;
        }
        $this->captureError();
        return false;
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
        $sql = "SELECT $fields FROM $table" . ($where !== '' ? " WHERE $where" : '');
        $sql = $this->replaceParams($sql, $params);
        if ($sql === false) return false;

        $this->ensureConnected();
        $start  = microtime(true);
        $result = $this->conDB->query($sql);
        $this->logQuery($sql, microtime(true) - $start);

        if ($result === false) {
            $this->captureError();
            return false;
        }
        $this->num_rows      = $result->num_rows;
        $this->affected_rows = $this->conDB->affected_rows;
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

        $query = "SELECT $fields FROM $table";
        if ($where   !== '') $query .= " WHERE $where";
        if ($groupBy !== '') $query .= " GROUP BY $groupBy";
        if ($having  !== '') $query .= " HAVING $having";
        if ($order   !== '') $query .= " ORDER BY $order";
        if ($limit    >  0)  $query .= " LIMIT $limit" . ($offset > 0 ? " OFFSET $offset" : '');

        $query = $this->replaceParams($query, $replacements);
        if ($query === false) return false;

        if ($this->debug) $this->showDebug($query);

        $this->ensureConnected();
        $start  = microtime(true);
        $result = $this->conDB->query($query);
        $this->logQuery($query, microtime(true) - $start);

        if ($result === false) {
            $this->captureError();
            return false;
        }

        $this->num_rows      = $result->num_rows;
        $this->affected_rows = $this->conDB->affected_rows;
        $rows = $result->fetch_all(MYSQLI_ASSOC);

        if ($this->encrypt) $rows = $this->decryptArray($rows);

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

        $sql = "SELECT COUNT(*) FROM $table" . ($where !== '' ? " WHERE $where" : '');
        $sql = $this->replaceParams($sql, $params);
        if ($sql === false) return false;

        $this->ensureConnected();
        $start  = microtime(true);
        $result = $this->conDB->query($sql);
        $this->logQuery($sql, microtime(true) - $start);

        if ($result === false) {
            $this->captureError();
            return false;
        }
        return (int) $result->fetch_row()[0];
    }

    /**
     * sum
     *
     * @param string $field
     * @param string $table
     * @param string $where   WHERE clause (without the WHERE keyword)
     * @param array  $params  Parameters to bind (replace ? placeholders)
     * @return float|false
     *
     * Example:
     *   $totale = $conn->sum('stipendio', 'dipendenti', 'reparto=?', ['IT']);
     */
    public function sum(string $field, string $table, string $where = '', array $params = []): float|false {
        if ($field === '' || $table === '') return false;

        $sql = "SELECT SUM($field) FROM $table" . ($where !== '' ? " WHERE $where" : '');
        $sql = $this->replaceParams($sql, $params);
        if ($sql === false) return false;

        $this->ensureConnected();
        $start  = microtime(true);
        $result = $this->conDB->query($sql);
        $this->logQuery($sql, microtime(true) - $start);

        if ($result === false) {
            $this->captureError();
            return false;
        }
        return (float) $result->fetch_row()[0];
    }

    /**
     * max
     *
     * @param string $field
     * @param string $table
     * @param string $where   WHERE clause (without the WHERE keyword)
     * @param array  $params  Parameters to bind (replace ? placeholders)
     * @return float|false
     *
     * Example:
     *   $massimo = $conn->max('stipendio', 'dipendenti');
     */
    public function max(string $field, string $table, string $where = '', array $params = []): float|false {
        if ($field === '' || $table === '') return false;

        $sql = "SELECT MAX($field) FROM $table" . ($where !== '' ? " WHERE $where" : '');
        $sql = $this->replaceParams($sql, $params);
        if ($sql === false) return false;

        $this->ensureConnected();
        $start  = microtime(true);
        $result = $this->conDB->query($sql);
        $this->logQuery($sql, microtime(true) - $start);

        if ($result === false) {
            $this->captureError();
            return false;
        }
        return (float) $result->fetch_row()[0];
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
        $query = $this->replaceParams($query, $replacements);
        if ($query === false) return false;

        if ($this->debug) $this->showDebug($query);

        $this->ensureConnected();
        $start  = microtime(true);
        $result = $this->conDB->query($query);
        $this->logQuery($query, microtime(true) - $start);

        if ($result === false) {
            $this->captureError();
        } else {
            $this->affected_rows = $this->conDB->affected_rows;
            $this->insert_id     = $this->conDB->insert_id;
            if ($result instanceof mysqli_result) {
                $this->num_rows = $result->num_rows;
            }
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
        $this->ensureConnected();
        $result = $this->conDB->query("TRUNCATE `$table`");
        if ($result === false) {
            $this->captureError();
            return false;
        }
        return true;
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
        $this->ensureConnected();
        $result = $this->conDB->query("SHOW TABLES LIKE '$table'");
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
        return $this->encryptArray($data);
    }

    /**
     * decryptDataString
     *
     * @param string $value
     * @return string
     */
    public function decryptDataString(string $value): string {
        $result = $this->decryptData($value);
        return ($result === false || $result === '') ? $value : $result;
    }

    /**
     * decryptDataArray
     * Decrypts a flat associative array (field => encrypted_value).
     *
     * @param array $data
     * @return array
     */
    public function decryptDataArray(array $data): array {
        $result = [];
        foreach ($data as $field => $value) {
            $result[$field] = $this->decryptData($value);
        }
        return $result;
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
                'affected_rows'    => 'Righe considerate',
                'incorrect_params' => 'Il numero dei parametri non è corretto',
                'db_error_title'   => '[mcpDB] ERRORE DATABASE',
                'db_error_label'   => 'Errore',
                'close'            => 'Chiudi',
            ];
        } elseif ($language === 'EN') {
            $this->language = [
                'affected_rows'    => 'Affected rows',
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
        switch ($value) {
            case 'int':    return 'i';
            case 'blob':   return 'b';
            case 'double': return 'd';
            default:       return 's';
        }
    }

    /**
     * buildTypeString
     * Queries INFORMATION_SCHEMA to build the bind_param type string for a set of fields.
     */
    private function buildTypeString(string $table, array $fields): string {
        $type = '';
        foreach ($fields as $field) {
            $result = $this->conDB->query(
                "SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME   = '$table'
                   AND COLUMN_NAME  = '$field'"
            );
            $row   = $result ? $result->fetch_row() : null;
            $type .= $row ? $this->detectType($row[0]) : 's';
        }
        return $type;
    }

    /**
     * replaceParams
     * Replaces ? placeholders with properly escaped values.
     * String values are escaped with real_escape_string to prevent SQL injection.
     *
     * @param string $query
     * @param array  $replacements
     * @return string|false  Returns false if placeholder count doesn't match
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

        $this->ensureConnected();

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
     * Reads the last mysqli error and optionally throws a RuntimeException.
     */
    private function captureError(): void {
        $this->last_errno = $this->conDB->errno ?? 0;
        $this->last_error = $this->conDB->error ?? '';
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
     * Uses a random IV stored alongside the ciphertext: base64(iv)::ciphertext
     */
    private function encryptData(string $data): string {
        $iv        = random_bytes(16);
        $encrypted = openssl_encrypt($data, 'AES-256-CBC', $this->encryptKey, 0, $iv);
        return base64_encode($iv) . '::' . $encrypted;
    }

    /**
     * Supports both new format (base64(iv)::ciphertext) and legacy format (fixed IV).
     */
    private function decryptData(string $data): string|false {
        if (strpos($data, '::') !== false) {
            [$ivEncoded, $encrypted] = explode('::', $data, 2);
            $iv = base64_decode($ivEncoded);
        } else {
            // legacy format: fixed IV
            $iv        = '1234567891011121';
            $encrypted = $data;
        }
        return openssl_decrypt($encrypted, 'AES-256-CBC', $this->encryptKey, 0, $iv);
    }

    private function encryptArray(array $data): array {
        $result = [];
        foreach ($data as $field => $value) {
            $result[$field] = $this->encryptData($value);
        }
        return $result;
    }

    private function decryptArray(array $data): array {
        $result = [];
        foreach ($data as $index => $subArray) {
            foreach ($subArray as $key => $value) {
                $result[$index][$key] = $this->decryptData($value);
            }
        }
        return $result;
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

        if ($message !== '' && !$showLastError) {
            $body = $msg;
        } elseif ($message === '' && $showLastError) {
            $body = "$errorLabel <b>#$errno</b><br><br><code>$error</code>";
        } else {
            $body = "$errorLabel <b>#$errno</b><br><br><code>$error</code><br><br>$msg";
        }

        // ID univoco per supportare più modal sovrapposti
        $id = 'mcpdberr-' . uniqid();

        echo <<<HTML
        <script>
        (function () {
            var backdrop = document.createElement('div');
            backdrop.id  = '$id';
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
              +     '<button onclick="document.getElementById(\'$id\').remove()" '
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
              +     '<button onclick="document.getElementById(\'$id\').remove()" '
              +       'style="background:#C00;color:#fff;border:none;padding:8px 22px;'
              +              'border-radius:4px;cursor:pointer;font-size:.88rem;font-weight:bold;">'
              +       '$closeLabel'
              +     '</button>'
              +   '</div>'
              + '</div>';

            backdrop.addEventListener('click', function (e) {
                if (e.target === backdrop) backdrop.remove();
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
                width: 520px; max-height: 80vh;
                border: 2px solid #900; border-radius: 4px;
                background: #ededed; font-family: monospace;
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
