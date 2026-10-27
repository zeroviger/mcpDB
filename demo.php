<?php
/**
 * mcpDB – Demo
 *
 * Questo file mostra l'utilizzo pratico di tutti i metodi principali del wrapper.
 * Per eseguirlo è sufficiente un server MySQL con le credenziali configurate
 * nella sezione CONFIG qui sotto.
 *
 * La demo crea una tabella temporanea "mcpdb_demo", esegue tutti i test
 * e la elimina al termine.
 */

// Mostra tutti gli errori PHP indipendentemente dal php.ini
error_reporting(E_ALL);
ini_set('display_errors', '1');

// Intercetta errori fatali non catchabili (es. type error, out of memory)
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        echo "<div style='position:fixed;bottom:0;left:0;right:0;background:#C00;color:#fff;"
           . "font-family:monospace;padding:12px;z-index:99999;font-size:.9rem'>"
           . "<b>FATAL ERROR</b> in <b>" . htmlspecialchars($err['file']) . "</b> "
           . "riga <b>" . $err['line'] . "</b><br>"
           . htmlspecialchars($err['message'])
           . "</div>";
    }
});

require_once 'mcpDB.php';

// ─────────────────────────────────────────────────────────────────────────────
// CONFIG — modifica con le tue credenziali
// ─────────────────────────────────────────────────────────────────────────────
define('DB_HOST', 'db');
define('DB_USER', 'db');
define('DB_PASS', 'db');
define('DB_NAME', 'db');
define('DB_PORT', 3306);

// ─────────────────────────────────────────────────────────────────────────────
// Helpers di output
// ─────────────────────────────────────────────────────────────────────────────
function section(string $title): void {
    echo "\n<h2 style='margin-top:2rem;border-bottom:2px solid #333;padding-bottom:.3rem'>$title</h2>\n";
}

function ok(string $label, mixed $value = null): void {
    $val = $value !== null ? ' → <code>' . htmlspecialchars(print_r($value, true), ENT_QUOTES) . '</code>' : '';
    echo "<p style='color:#080'><b>✔ $label</b>$val</p>\n";
}

function fail(string $label, string $error = ''): void {
    $err = $error !== '' ? ' — ' . htmlspecialchars($error) : '';
    echo "<p style='color:#C00'><b>✘ $label</b>$err</p>\n";
}

function dump(string $label, mixed $data): void {
    echo "<details open><summary style='cursor:pointer;font-weight:bold'>$label</summary>";
    echo "<pre style='background:#f4f4f4;padding:10px;border-left:4px solid #999;overflow:auto'>";
    echo htmlspecialchars(print_r($data, true), ENT_QUOTES);
    echo "</pre></details>\n";
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>mcpDB – Demo</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 900px; margin: 2rem auto; padding: 0 1rem; color: #222; }
        h1   { background:#C00; color:#fff; padding:.6rem 1rem; border-radius:4px; }
        code { background:#eee; padding:1px 4px; border-radius:3px; font-size:.9em; }
        pre  { font-size:.85rem; }
    </style>
</head>
<body>
<h1>mcpDB &mdash; Demo v2.0</h1>
<?php

// ─────────────────────────────────────────────────────────────────────────────
// 1. CONNESSIONE
// ─────────────────────────────────────────────────────────────────────────────
section('1. Connessione');

$conn = new mcpDB(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$conn->setDebug(true);          // attiva debug panel + query log
$conn->language('IT');

ok('Connessione stabilita');
ok('getServername()', $conn->getServername());
ok('getDatabase()',   $conn->getDatabase());
ok('getPort()',       $conn->getPort());

// ─────────────────────────────────────────────────────────────────────────────
// 2. SETUP — crea tabella demo
// ─────────────────────────────────────────────────────────────────────────────
section('2. Setup tabella di test');

// Rimuovi eventuale tabella precedente
$conn->query("DROP TABLE IF EXISTS mcpdb_demo");

$conn->query("
    CREATE TABLE mcpdb_demo (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        nome       VARCHAR(100) NOT NULL,
        reparto    VARCHAR(50)  NOT NULL,
        stipendio  DOUBLE       NOT NULL DEFAULT 0,
        attivo     INT          NOT NULL DEFAULT 1,
        creato_il  DATE         NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

ok('Tabella mcpdb_demo creata');

// ─────────────────────────────────────────────────────────────────────────────
// 3. tableExists
// ─────────────────────────────────────────────────────────────────────────────
section('3. tableExists');

if ($conn->tableExists('mcpdb_demo')) {
    ok('tableExists("mcpdb_demo")', true);
} else {
    fail('tableExists("mcpdb_demo")');
}

if (!$conn->tableExists('tabella_inesistente')) {
    ok('tableExists("tabella_inesistente")', false);
} else {
    fail('tableExists — avrebbe dovuto restituire false');
}

// ─────────────────────────────────────────────────────────────────────────────
// 4. INSERT
// ─────────────────────────────────────────────────────────────────────────────
section('4. insert');

$dipendenti = [
    ['nome' => 'Mario Rossi',     'reparto' => 'IT',  'stipendio' => 3200.00, 'attivo' => 1, 'creato_il' => '2023-01-15'],
    ['nome' => 'Giulia Bianchi',  'reparto' => 'HR',  'stipendio' => 2900.50, 'attivo' => 1, 'creato_il' => '2023-03-22'],
    ['nome' => 'Luca Verdi',      'reparto' => 'IT',  'stipendio' => 3800.00, 'attivo' => 1, 'creato_il' => '2022-11-01'],
    ['nome' => 'Anna Ferrari',    'reparto' => 'HR',  'stipendio' => 3100.00, 'attivo' => 0, 'creato_il' => '2021-06-10'],
    ['nome' => 'Paolo Esposito',  'reparto' => 'IT',  'stipendio' => 4200.00, 'attivo' => 1, 'creato_il' => '2020-09-05'],
    ['nome' => "Roberto D'Amico", 'reparto' => 'MKT', 'stipendio' => 2750.00, 'attivo' => 1, 'creato_il' => '2024-02-28'],
];

foreach ($dipendenti as $d) {
    if ($conn->insert('mcpdb_demo', $d)) {
        ok("insert: {$d['nome']}", 'ID = ' . $conn->insert_id);
    } else {
        fail("insert: {$d['nome']}", $conn->last_error);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// 5. SELECT
// ─────────────────────────────────────────────────────────────────────────────
section('5. select (mysqli_result grezzo)');

$result = $conn->select('mcpdb_demo', 'id, nome, stipendio', 'attivo=?', [1]);
if ($result) {
    ok('select — num_rows', $conn->num_rows);
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    dump('Righe restituite', $rows);
} else {
    fail('select', $conn->last_error);
}

// ─────────────────────────────────────────────────────────────────────────────
// 6. LOOKUP
// ─────────────────────────────────────────────────────────────────────────────
section('6. lookup — riga singola');

$persona = $conn->lookup('*', 'mcpdb_demo', 'nome=?', '', ['Mario Rossi']);
if ($persona) {
    ok('lookup riga singola — restituisce array associativo');
    dump('Risultato', $persona);
} else {
    fail('lookup riga singola', $conn->last_error);
}

section('6b. lookup — più righe con ORDER BY e LIMIT');

$it = $conn->lookup(
    'id, nome, stipendios',
    'mcpdb_demo',
    'reparto=? AND attivo=?',
    'stipendio DESC',
    ['IT', 1],
    limit: 5
);
if ($it !== false) {
    ok('lookup IT attivi, ordinati per stipendio', 'righe = ' . count($it));
    dump('Risultato', $it);
} else {
    fail('lookup con filtro', $conn->last_error);
}

section('6c. lookup — GROUP BY + HAVING');

$reparti = $conn->lookup(
    'reparto, COUNT(*) AS totale, AVG(stipendio) AS media_stipendio',
    'mcpdb_demo',
    'attivo=?',
    'reparto',
    [1],
    groupBy: 'reparto',
    having:  'COUNT(*) >= 2'
);
if ($reparti !== false) {
    ok('lookup GROUP BY reparto HAVING COUNT >= 2');
    dump('Risultato', $reparti);
} else {
    fail('lookup GROUP BY', $conn->last_error);
}

section('6d. lookup — paginazione (LIMIT + OFFSET)');

$pagina1 = $conn->lookup('id, nome', 'mcpdb_demo', order: 'id', limit: 3, offset: 0);
$pagina2 = $conn->lookup('id, nome', 'mcpdb_demo', order: 'id', limit: 3, offset: 3);
ok('Pagina 1 (LIMIT 3 OFFSET 0)', $pagina1);
ok('Pagina 2 (LIMIT 3 OFFSET 3)', $pagina2);

// ─────────────────────────────────────────────────────────────────────────────
// 7. UPDATE
// ─────────────────────────────────────────────────────────────────────────────
section('7. update');

$result = $conn->update('mcpdb_demo', ['stipendio' => 3500.00], "nome = ?", ['Mario Rossi']);
if ($result) {
    ok('update stipendio Mario Rossi (con whereParams)', 'affected_rows = ' . $conn->affected_rows);
} else {
    fail('update', $conn->last_error);
}

// Verifica
$verifica = $conn->lookup('nome, stipendio', 'mcpdb_demo', 'nome=?', '', ['Mario Rossi']);
ok('Verifica dopo update', $verifica);

// ─────────────────────────────────────────────────────────────────────────────
// 8. COUNT / SUM / MAX
// ─────────────────────────────────────────────────────────────────────────────
section('8. count / sum / max');

$totale  = $conn->count('mcpdb_demo');
$attivi  = $conn->count('mcpdb_demo', 'attivo=?', [1]);
$somma   = $conn->sum('stipendio', 'mcpdb_demo', 'attivo=?', [1]);
$massimo = $conn->max('stipendio', 'mcpdb_demo');

ok('count(*)',                     $totale);
ok('count attivi',                 $attivi);
ok('sum(stipendio) attivi',        number_format((float)$somma, 2, ',', '.') . ' €');
ok('max(stipendio)',               number_format((float)$massimo, 2, ',', '.') . ' €');

// ─────────────────────────────────────────────────────────────────────────────
// 9. QUERY RAW
// ─────────────────────────────────────────────────────────────────────────────
section('9. query — SQL grezzo con parametri');

$result = $conn->query(
    "SELECT nome, stipendio FROM mcpdb_demo WHERE stipendio > ? AND reparto = ? ORDER BY stipendio DESC",
    [3000, 'IT']
);
if ($result) {
    ok('query con 2 parametri', 'num_rows = ' . $conn->num_rows);
    dump('Risultato', $result->fetch_all(MYSQLI_ASSOC));
} else {
    fail('query', $conn->last_error);
}

// ─────────────────────────────────────────────────────────────────────────────
// 10. DELETE
// ─────────────────────────────────────────────────────────────────────────────
section('10. delete');

$result = $conn->delete('mcpdb_demo', 'attivo=?', [0]);
if ($result) {
    ok('delete dipendenti non attivi', 'affected_rows = ' . $conn->affected_rows);
} else {
    fail('delete', $conn->last_error);
}

ok('Righe rimanenti', $conn->count('mcpdb_demo'));

// ─────────────────────────────────────────────────────────────────────────────
// 11. TRANSAZIONI
// ─────────────────────────────────────────────────────────────────────────────
section('11. Transazioni — commit');

$conn->beginTransaction();
$conn->insert('mcpdb_demo', ['nome' => 'Test Commit', 'reparto' => 'IT', 'stipendio' => 1000.00, 'attivo' => 1, 'creato_il' => date('Y-m-d')]);
$conn->commit();
ok('beginTransaction + insert + commit', 'ID = ' . $conn->insert_id);
ok('Verifica dopo commit', $conn->count('mcpdb_demo', "nome='Test Commit'"));

section('11b. Transazioni — rollback');

$conn->beginTransaction();
$conn->insert('mcpdb_demo', ['nome' => 'Test Rollback', 'reparto' => 'IT', 'stipendio' => 999.00, 'attivo' => 1, 'creato_il' => date('Y-m-d')]);
$conn->rollback();
$trovati = $conn->count('mcpdb_demo', "nome='Test Rollback'");
ok('beginTransaction + insert + rollback — riga non presente', $trovati === 0 ? 'confermato (0 righe)' : 'ERRORE: riga trovata!');

// ─────────────────────────────────────────────────────────────────────────────
// 12. ECCEZIONI
// ─────────────────────────────────────────────────────────────────────────────
section('12. setThrowExceptions');

$conn->setThrowExceptions(true);
try {
    $conn->query("SELECT * FROM tabella_che_non_esiste");
    fail('Avrebbe dovuto lanciare un\'eccezione');
} catch (RuntimeException $e) {
    ok('RuntimeException catturata correttamente', $e->getMessage());
}
$conn->setThrowExceptions(false);

// ─────────────────────────────────────────────────────────────────────────────
// 13. ENCRYPTION
// ─────────────────────────────────────────────────────────────────────────────
section('13. Encryption');

$conn->setEncryptKey('chiave-segreta-demo');

$originale  = "Dato sensibile: CF RSSMRA80A01H501Z";
$cifrato    = $conn->encryptDataString($originale);
$decifrato  = $conn->decryptDataString($cifrato);

ok('encryptDataString',   $cifrato);
ok('decryptDataString',   $decifrato);
ok('Round-trip corretto', $decifrato === $originale ? 'SI' : 'NO');

$arrayOrig    = ['iban' => 'IT60X0542811101000000123456', 'cf' => 'RSSMRA80A01H501Z'];
$arrayCifrato = $conn->encryptDataArray($arrayOrig);
$arrayDecif   = $conn->decryptDataArray($arrayCifrato);

dump('encryptDataArray', $arrayCifrato);
ok('decryptDataArray — round-trip', $arrayDecif === $arrayOrig ? 'corretto' : 'ERRORE');

// ─────────────────────────────────────────────────────────────────────────────
// 14. QUERY LOG
// ─────────────────────────────────────────────────────────────────────────────
section('14. Query log');

$log = $conn->getQueryLog();
ok('Totale query registrate nel log', count($log));
echo "<table border='1' cellpadding='6' cellspacing='0' style='border-collapse:collapse;width:100%;font-size:.8rem'>";
echo "<tr style='background:#333;color:#fff'><th>#</th><th>Query</th><th>ms</th></tr>";
foreach ($log as $i => $entry) {
    $q   = htmlspecialchars($entry['query'], ENT_QUOTES);
    $ms  = $entry['time_ms'];
    $bg  = $ms > 50 ? '#ffe0e0' : ($ms > 10 ? '#fff8dc' : '#fff');
    echo "<tr style='background:$bg'><td>" . ($i + 1) . "</td><td style='font-family:monospace'>$q</td><td>$ms</td></tr>";
}
echo "</table>";
echo "<p style='font-size:.75rem;color:#666'>Legenda: <span style='background:#ffe0e0;padding:0 4px'>&gt;50ms</span> &nbsp; <span style='background:#fff8dc;padding:0 4px'>&gt;10ms</span></p>";

// ─────────────────────────────────────────────────────────────────────────────
// CLEANUP
// ─────────────────────────────────────────────────────────────────────────────
section('Cleanup');

$conn->query("DROP TABLE IF EXISTS mcpdb_demo");
ok('Tabella mcpdb_demo eliminata');
$conn->disconnect();
ok('Disconnessione');

?>
</body>
</html>
