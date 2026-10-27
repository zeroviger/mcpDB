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
        echo "<div class='fatal'>"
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
$risultati = ['ok' => 0, 'fail' => 0];

/** Rende leggibili bool e null, che print_r mostrerebbe come "1" o stringa vuota. */
function formatValue(mixed $value): string {
    return is_bool($value) || $value === null ? var_export($value, true) : print_r($value, true);
}

/** Apre una nuova card; il numero iniziale del titolo ("4b.") diventa un badge. */
function section(string $title): void {
    static $aperta = false;
    if ($aperta) echo "</section>\n";
    $aperta = true;
    [$num, $testo] = preg_match('/^(\S+\.)\s+(.*)$/u', $title, $m) ? [$m[1], $m[2]] : ['', $title];
    $badge = $num !== '' ? '<span class="section-num">' . htmlspecialchars(rtrim($num, '.')) . '</span>' : '';
    echo "\n<section class=\"card\"><h2>$badge" . htmlspecialchars($testo) . "</h2>\n";
}

function ok(string $label, mixed $value = null): void {
    global $risultati;
    $risultati['ok']++;
    $val = func_num_args() > 1 ? '<code class="result-value">' . htmlspecialchars(formatValue($value), ENT_QUOTES) . '</code>' : '';
    echo '<div class="result result-ok"><span class="result-icon">✓</span><span class="result-label">'
       . htmlspecialchars($label) . "</span>$val</div>\n";
}

function fail(string $label, string $error = ''): void {
    global $risultati;
    $risultati['fail']++;
    $err = $error !== '' ? '<code class="result-value">' . htmlspecialchars($error) . '</code>' : '';
    echo '<div class="result result-fail"><span class="result-icon">✕</span><span class="result-label">'
       . htmlspecialchars($label) . "</span>$err</div>\n";
}

function dump(string $label, mixed $data): void {
    echo '<details class="dump" open><summary>' . htmlspecialchars($label) . '</summary><pre>'
       . htmlspecialchars(print_r($data, true), ENT_QUOTES) . "</pre></details>\n";
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>mcpDB – Demo</title>
    <style>
        /* Variabili */
        :root {
            color-scheme: light dark;
            --bg: #f5f6f8;
            --surface: #ffffff;
            --text: #1d2330;
            --muted: #667085;
            --border: #e4e7ec;
            --accent: #c62828;
            --accent-soft: #fdecec;
            --ok: #18794e;
            --ok-soft: #e7f6ee;
            --fail: #c62828;
            --fail-soft: #fdecec;
            --warn-soft: #fff6d6;
            --code-bg: #f2f4f7;
            --radius: 12px;
            --font: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            --mono: ui-monospace, "SF Mono", "JetBrains Mono", Menlo, Consolas, monospace;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0f1218;
                --surface: #171b23;
                --text: #e6e9ef;
                --muted: #98a2b3;
                --border: #2a303c;
                --accent: #ef5350;
                --accent-soft: #3a1c1f;
                --ok: #4ade80;
                --ok-soft: #12291d;
                --fail: #f87171;
                --fail-soft: #331b1d;
                --warn-soft: #33290f;
                --code-bg: #10141b;
            }
        }

        /* Reset */
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.55 var(--font); }

        /* Layout */
        .page { max-width: 960px; margin: 0 auto; padding: 24px 16px 64px; }
        .hero { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; margin-bottom: 24px; }
        .hero h1 { margin: 0; font-size: 1.75rem; letter-spacing: -.02em; }
        .hero h1 span { color: var(--accent); }
        .hero p { margin: 0; color: var(--muted); }

        /* Componenti */
        .card {
            background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
            padding: 16px 20px; margin-bottom: 16px; box-shadow: 0 1px 2px rgba(16, 24, 40, .04);
        }
        .card h2 { display: flex; align-items: center; gap: 10px; margin: 0 0 12px; font-size: 1.05rem; }
        .section-num {
            min-width: 28px; padding: 2px 8px; border-radius: 999px; text-align: center;
            background: var(--accent-soft); color: var(--accent); font-size: .8rem; font-weight: 700;
        }
        .result {
            display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 10px;
            padding: 6px 10px; border-radius: 8px; margin: 4px 0;
        }
        .result-ok   { background: var(--ok-soft); }
        .result-fail { background: var(--fail-soft); }
        .result-icon { font-weight: 700; }
        .result-ok .result-icon   { color: var(--ok); }
        .result-fail .result-icon { color: var(--fail); }
        .result-label { font-weight: 600; }
        .result-value {
            font: .85rem/1.4 var(--mono); white-space: pre-wrap; word-break: break-all;
            background: var(--surface); border: 1px solid var(--border); border-radius: 6px; padding: 1px 6px;
        }
        .dump { margin: 8px 0; }
        .dump summary { cursor: pointer; font-weight: 600; color: var(--muted); }
        .dump pre, .log-wrap {
            margin: 8px 0 0; padding: 12px; overflow: auto; border-radius: 8px;
            background: var(--code-bg); border: 1px solid var(--border); font: .82rem/1.5 var(--mono);
        }
        .log-table { width: 100%; border-collapse: collapse; }
        .log-table th, .log-table td { padding: 6px 8px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: top; }
        .log-table th { color: var(--muted); font: 600 .75rem var(--font); text-transform: uppercase; letter-spacing: .04em; }
        .log-table td:last-child, .log-table th:last-child { text-align: right; white-space: nowrap; }
        .slow { background: var(--fail-soft); }
        .warn { background: var(--warn-soft); }
        .legend { color: var(--muted); font-size: .8rem; margin: 8px 0 0; }
        .legend span { padding: 0 6px; border-radius: 4px; }
        .summary { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; font-weight: 600; }
        .pill { padding: 4px 12px; border-radius: 999px; }
        .pill-ok   { background: var(--ok-soft); color: var(--ok); }
        .pill-fail { background: var(--fail-soft); color: var(--fail); }
        .fatal {
            position: fixed; inset: auto 0 0 0; z-index: 99999; padding: 12px 16px;
            background: var(--fail); color: #fff; font: .9rem var(--mono);
        }

        @media (min-width: 720px) {
            .page { padding: 40px 24px 80px; }
            .hero h1 { font-size: 2.1rem; }
        }
    </style>
</head>
<body>
<main class="page">
<header class="hero">
    <h1>mcpDB <span>Demo</span></h1>
    <p>v2.1 · PHP <?= htmlspecialchars(PHP_VERSION) ?> · ogni metodo eseguito su un database reale</p>
</header>
<?php

// ─────────────────────────────────────────────────────────────────────────────
// 1. CONNESSIONE
// ─────────────────────────────────────────────────────────────────────────────
section('1. Connessione');

$conn = new mcpDB(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$conn->setDebug(true);          // attiva debug panel + query log
$conn->language('IT');

// connect() restituisce bool: la libreria non interrompe mai lo script con exit
if (!$conn->connect()) {
    fail('Connessione', $conn->last_error);
    exit;
}
ok('Connessione stabilita', 'connect() = true');
ok('getServername()', $conn->getServername());
ok('getDatabase()',   $conn->getDatabase());
ok('getPort()',       $conn->getPort());

section('1b. Connessione fallita (credenziali errate)');

// Senza debug l'errore non mostra nessun modal: si legge da last_error
$sbagliata = new mcpDB(DB_HOST, DB_USER, 'password-errata', DB_NAME, DB_PORT);
$esito     = $sbagliata->connect();
ok('connect() con password errata', var_export($esito, true) . ' — lo script prosegue');
ok('last_error', "#{$sbagliata->last_errno} {$sbagliata->last_error}");
ok('Ogni metodo restituisce false', $sbagliata->count('mcpdb_demo'));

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

section('4b. setPrefix');

// Con il prefisso "mcpdb_" basta scrivere "demo" per usare la tabella mcpdb_demo
$conn->setPrefix('mcpdb_');
ok('setPrefix("mcpdb_") + count("demo")', $conn->count('demo'));
ok('tableExists("demo")', $conn->tableExists('demo'));
$conn->setPrefix('');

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
    'id, nome, stipendio',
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

// max() su colonne non numeriche restituisce la stringa; senza righe sum/max danno null
ok('max(creato_il) — data come stringa', $conn->max('creato_il', 'mcpdb_demo'));
ok('sum senza righe corrispondenti',      $conn->sum('stipendio', 'mcpdb_demo', 'reparto=?', ['XYZ']));
ok('max senza righe corrispondenti',      $conn->max('stipendio', 'mcpdb_demo', 'reparto=?', ['XYZ']));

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

section('9b. Parametri ? — valori pericolosi');

// I valori vengono sempre escapati: apici, backslash e "?" non alterano la query
$tentativo = $conn->lookup('id', 'mcpdb_demo', 'nome = ?', '', ["x' OR '1'='1"]);
ok("lookup con nome = \"x' OR '1'='1\"", 'righe trovate = ' . count($tentativo));
$tentativo = $conn->lookup('id', 'mcpdb_demo', 'nome = ?', '', ["\\' OR 1=1 -- "]);
ok("lookup con backslash + apice", 'righe trovate = ' . count($tentativo));
$apostrofo = $conn->lookup('nome', 'mcpdb_demo', 'nome = ? AND reparto = ?', '', ["Roberto D'Amico", 'MKT']);
ok("lookup con apostrofo nel valore", $apostrofo['nome'] ?? 'non trovato');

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

section('13b. setEncryptedColumns — cifrare solo alcune colonne');

// Colonne cifrate dimensionate con la formula 5 + 4 × ceil((n + 28) / 3)
$conn->query("DROP TABLE IF EXISTS mcpdb_clienti");
$conn->query("
    CREATE TABLE mcpdb_clienti (
        id             INT AUTO_INCREMENT PRIMARY KEY,
        nome           VARCHAR(100) NOT NULL,
        eta            INT          NULL,
        codice_fiscale VARCHAR(65) CHARACTER SET ascii COLLATE ascii_bin NULL,
        iban           VARCHAR(89) CHARACTER SET ascii COLLATE ascii_bin NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->setEncryptedColumns('mcpdb_clienti', ['codice_fiscale', 'iban']);
$conn->insert('mcpdb_clienti', [
    'nome'           => 'Mario Rossi',
    'eta'            => 42,
    'codice_fiscale' => 'RSSMRA80A01H501Z',
    'iban'           => 'IT60X0542811101000000123456',
]);
$idCliente = $conn->insert_id;
ok('insert con codice_fiscale e iban cifrati', 'ID = ' . $idCliente);

// query() restituisce i valori così come sono salvati nel database
dump('Valori salvati nel database', $conn->query('SELECT * FROM mcpdb_clienti WHERE id = ?', [$idCliente])->fetch_assoc());
dump('lookup — decifrati automaticamente', $conn->lookup('*', 'mcpdb_clienti', 'id = ?', '', [$idCliente]));

// ─────────────────────────────────────────────────────────────────────────────
// 14. QUERY LOG
// ─────────────────────────────────────────────────────────────────────────────
section('14. Query log');

$log = $conn->getQueryLog();
ok('Totale query registrate nel log', count($log));
echo '<div class="log-wrap"><table class="log-table"><tr><th>#</th><th>Query</th><th>ms</th></tr>';
foreach ($log as $i => $entry) {
    $q     = htmlspecialchars($entry['query'], ENT_QUOTES);
    $ms    = $entry['time_ms'];
    $class = $ms > 50 ? 'slow' : ($ms > 10 ? 'warn' : '');
    echo "<tr class='$class'><td>" . ($i + 1) . "</td><td>$q</td><td>$ms</td></tr>";
}
echo '</table></div>';
echo '<p class="legend">Legenda: <span class="slow">&gt; 50 ms</span> <span class="warn">&gt; 10 ms</span></p>';

// ─────────────────────────────────────────────────────────────────────────────
// CLEANUP
// ─────────────────────────────────────────────────────────────────────────────
section('Cleanup');

ok('truncate("mcpdb_clienti")', $conn->truncate('mcpdb_clienti'));
ok('Righe dopo truncate',        $conn->count('mcpdb_clienti'));

$conn->query("DROP TABLE IF EXISTS mcpdb_demo, mcpdb_clienti");
ok('Tabelle mcpdb_demo e mcpdb_clienti eliminate');
$conn->disconnect();
ok('Disconnessione');

section('Riepilogo');
echo '<div class="summary">'
   . '<span class="pill pill-ok">' . $risultati['ok'] . ' riusciti</span>'
   . '<span class="pill pill-fail">' . $risultati['fail'] . ' falliti</span>'
   . '</div>';
?>
</section>
</main>
</body>
</html>
