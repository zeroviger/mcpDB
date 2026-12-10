# mcpDB — Manuale di riferimento

**Versione** 2.1.0 · **Autore** Giuseppe Solla [zeroviger] · **Requisiti** PHP 8.0+, estensione `mysqli`

---

## Indice

1. [Introduzione](#1-introduzione)
2. [Installazione e configurazione](#2-installazione-e-configurazione)
3. [Connessione](#3-connessione)
4. [Proprietà pubbliche](#4-proprietà-pubbliche)
5. [Configurazione](#5-configurazione)
6. [CRUD](#6-crud)
   - [insert](#insert)
   - [update](#update)
   - [delete](#delete)
   - [select](#select)
   - [lookup](#lookup)
7. [Aggregati](#7-aggregati)
   - [count](#count)
   - [sum](#sum)
   - [max](#max)
8. [Query libera](#8-query-libera)
9. [Transazioni](#9-transazioni)
10. [Utilità tabelle](#10-utilità-tabelle)
11. [Crittografia](#11-crittografia)
12. [Debug e log](#12-debug-e-log)
13. [Gestione degli errori](#13-gestione-degli-errori)
14. [Parametri e sicurezza](#14-parametri-e-sicurezza)

---

## 1. Introduzione

`mcpDB` è un wrapper per l'estensione `mysqli` di PHP che semplifica le operazioni più comuni su database MySQL/MariaDB. Offre:

- **Lazy connection** — la connessione viene aperta solo alla prima query effettiva
- **Prepared statements** — `insert` e `update` usano prepared statements nativi
- **Escaping automatico** — i parametri passati con `?` vengono sanificati con `real_escape_string`
- **Crittografia trasparente** — AES-256-GCM opzionale su tutti i campi
- **Transazioni** — `beginTransaction`, `commit`, `rollback`
- **Debug integrato** — pannello visuale flottante con tutte le query eseguite
- **Modal errori** — finestra centrata con dettaglio dell'errore

---

## 2. Installazione e configurazione

**Con Composer**, da Packagist:

```bash
composer require zeroviger/mcpdb
```

oppure direttamente da GitHub, aggiungendo il repository al `composer.json` del progetto:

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

e lanciando `composer update`. La classe `mcpDB` viene caricata dall'autoloader di Composer:

```php
require __DIR__ . '/vendor/autoload.php';
```

**A mano**, copia `mcpDB.php` nella tua directory e includilo:

```php
require_once 'mcpDB.php';
```

**Requisiti minimi**

| Requisito | Versione |
|-----------|----------|
| PHP | 8.0 o superiore |
| Estensione | `mysqli` abilitata (`openssl` per la cifratura) |
| Database | MySQL 5.7+ / MariaDB 10.3+ |

---

## 3. Connessione

### Costruttore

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

| Parametro | Tipo | Default | Descrizione |
|-----------|------|---------|-------------|
| `$servername` | string | — | Host del server MySQL |
| `$username` | string | — | Nome utente |
| `$password` | string | — | Password |
| `$database` | string | — | Nome del database |
| `$port` | int | `3306` | Porta TCP |
| `$encrypt` | bool | `false` | Abilita crittografia automatica dei dati |

La connessione fisica al database avviene in modo **lazy**: viene stabilita solo alla prima query, non nel costruttore.

```php
// Esempio base
$conn = new mcpDB("localhost", "root", "password", "mio_db");

// Con porta personalizzata e crittografia
$conn = new mcpDB("db.esempio.it", "utente", "pass", "mio_db", 3307, true);
```

### connect / disconnect

```php
$conn->connect();     // forza la connessione immediata (utile per testare le credenziali)
$conn->disconnect();  // chiude la connessione
```

`connect()` restituisce `true` se la connessione riesce. Se fallisce non interrompe lo script: l'errore viene gestito come tutti gli altri (vedi [Gestione errori](#13-gestione-degli-errori)) e ogni metodo che usa il database restituisce `false`.

```php
if (!$conn->connect()) {
    echo "Connessione fallita: {$conn->last_error}";
}
```

> Se l'estensione `mysqli` non è installata, il costruttore lancia sempre una `RuntimeException`.

### Getter

```php
$conn->getServername(); // string
$conn->getUsername();   // string
$conn->getDatabase();   // string
$conn->getPort();       // int
```

---

## 4. Proprietà pubbliche

Dopo ogni operazione queste proprietà vengono aggiornate automaticamente.

| Proprietà | Tipo | Descrizione |
|-----------|------|-------------|
| `$conn->insert_id` | int | ID dell'ultimo record inserito |
| `$conn->affected_rows` | int | Righe coinvolte dall'ultima scrittura (INSERT, UPDATE, DELETE, `query()`) |
| `$conn->num_rows` | int | Righe restituite dall'ultima SELECT |
| `$conn->last_errno` | int | Codice dell'ultimo errore MySQL |
| `$conn->last_error` | string | Messaggio dell'ultimo errore MySQL |
| `$conn->debug` | bool | Stato del debug (leggibile/scrivibile) |

---

## 5. Configurazione

### setDebug

Abilita il pannello di debug visuale. Quando attivo, ogni query eseguita appare in una finestra flottante nella pagina, e gli errori vengono mostrati automaticamente come modal.

```php
$conn->setDebug(true);   // abilita
$conn->setDebug(false);  // disabilita (default)
```

### setPrefix

Imposta un prefisso da anteporre ai nomi delle tabelle in `insert`, `update`, `delete`, `select`, `lookup`, `count`, `sum`, `max`, `truncate` e `tableExists`.

```php
$conn->setPrefix('app_');
$conn->count('users');   // SELECT COUNT(*) FROM app_users
```

Il prefisso si applica solo ai nomi semplici (lettere, cifre, `_`). Espressioni come JOIN, alias, `db.tabella` o nomi tra backtick restano invariate e vanno scritte con il prefisso. `query()` esegue SQL libero e non applica il prefisso.

### setThrowExceptions

Quando abilitato, gli errori lanciano una `RuntimeException` invece di restituire `false`. Utile in combinazione con le transazioni.

```php
$conn->setThrowExceptions(true);

try {
    $conn->insert('ordini', $dati);
} catch (RuntimeException $e) {
    error_log($e->getMessage());
}

$conn->setThrowExceptions(false); // ripristina
```

### setEncryptKey

Imposta la chiave per la crittografia AES-256-GCM. Va chiamato prima di qualsiasi operazione su dati cifrati.

```php
$conn->setEncryptKey('la-mia-chiave-segreta');
```

> **Attenzione:** cambiare la chiave rende illeggibili i dati cifrati con la chiave precedente.

### language

Imposta la lingua dei messaggi di errore interni (default: `IT`).

```php
$conn->language('IT'); // Italiano
$conn->language('EN'); // English
```

---

## 6. CRUD

### insert

Inserisce un record in una tabella. Usa prepared statements nativi.

```php
bool insert(string $table, array $insert)
```

```php
$ok = $conn->insert("dipendenti", [
    'nome'       => 'Mario Rossi',
    'reparto'    => 'IT',
    'stipendio'  => 3200.00,
    'assunto_il' => date('Y-m-d'),
]);

if ($ok) {
    echo "Inserito con ID: " . $conn->insert_id;
}
```

**Ritorna** `true` in caso di successo, `false` in caso di errore.
**Aggiorna** `$conn->insert_id`.

---

### update

Aggiorna uno o più campi di una tabella. Usa prepared statements nativi.

```php
bool update(string $table, array $update, string $where = '', array $whereParams = [])
```

| Parametro | Descrizione |
|-----------|-------------|
| `$table` | Nome della tabella |
| `$update` | Array associativo `campo => valore` |
| `$where` | Condizione WHERE (senza la parola chiave `WHERE`) |
| `$whereParams` | Valori per i placeholder `?` nella WHERE |

```php
$ok = $conn->update("dipendenti", [
    'stipendio' => 3800.00,
    'reparto'   => 'DEV',
], "id = ?", [5]);

echo $conn->affected_rows . " righe aggiornate";
```

> Se `$where` è omesso, l'aggiornamento riguarda **tutti i record** della tabella.

---

### delete

Elimina record da una tabella.

```php
bool delete(string $table, string $where = '', array $params = [])
```

```php
// Con parametro
$conn->delete("dipendenti", "id = ?", [7]);

// Senza filtro — elimina tutti i record
$conn->delete("log");

echo $conn->affected_rows . " righe eliminate";
```

**Aggiorna** `$conn->affected_rows`.

---

### select

Esegue una SELECT e restituisce il `mysqli_result` grezzo per iterazione manuale. Utile quando si hanno grandi dataset da non caricare tutti in memoria.

```php
mysqli_result|false select(string $table, string $fields, string $where = '', array $params = [])
```

```php
$result = $conn->select("dipendenti", "id, nome, stipendio", "stipendio > ?", [2000]);

while ($row = $result->fetch_assoc()) {
    echo $row['nome'] . ": " . $row['stipendio'] . "\n";
}

echo $conn->num_rows . " righe trovate";
```

**Aggiorna** `$conn->num_rows`.

---

### lookup

Esegue una SELECT e restituisce i risultati come array PHP. Se la query restituisce **esattamente una riga**, ritorna direttamente l'array associativo della riga (senza l'array esterno).

```php
array|false lookup(
    string $fields       = '',
    string $table        = '',
    string $where        = '',
    string $order        = '',
    array  $replacements = [],
    string $groupBy      = '',
    string $having       = '',
    int    $limit        = 0,
    int    $offset       = 0
)
```

| Parametro | Descrizione |
|-----------|-------------|
| `$fields` | Campi da selezionare (es. `*`, `id, nome`) |
| `$table` | Tabella (accetta anche sintassi JOIN) |
| `$where` | Condizione WHERE |
| `$order` | Clausola ORDER BY |
| `$replacements` | Valori per i placeholder `?` |
| `$groupBy` | Clausola GROUP BY |
| `$having` | Clausola HAVING |
| `$limit` | Numero massimo di righe (`0` = nessun limite) |
| `$offset` | Offset per la paginazione |

**Riga singola**
```php
$persona = $conn->lookup('*', 'dipendenti', 'id = ?', '', [42]);
// $persona è un array associativo: ['id' => 42, 'nome' => 'Mario', ...]
echo $persona['nome'];
```

**Più righe con filtro e ordinamento**
```php
$lista = $conn->lookup(
    'id, nome, stipendio',
    'dipendenti',
    'reparto = ? AND attivo = ?',
    'stipendio DESC',
    ['IT', 1]
);

foreach ($lista as $row) {
    echo $row['nome'] . "\n";
}
```

**Paginazione**
```php
$pagina = $conn->lookup(
    '*', 'dipendenti',
    order:  'cognome',
    limit:  20,
    offset: 40   // pagina 3
);
```

**GROUP BY e HAVING**
```php
$reparti = $conn->lookup(
    'reparto, COUNT(*) AS totale, AVG(stipendio) AS media',
    'dipendenti',
    'attivo = ?',
    'reparto',
    [1],
    groupBy: 'reparto',
    having:  'COUNT(*) >= 3'
);
```

**JOIN**
```php
$rows = $conn->lookup(
    'u.nome, o.importo, o.data',
    'users u JOIN orders o ON u.id = o.user_id',
    'u.attivo = 1',
    'o.data DESC'
);
```

> **Nota:** quando la query restituisce 1 sola riga, `lookup` ritorna l'array della riga (non un array di array). Usa `select` se hai bisogno di comportamento sempre uniforme.

---

## 7. Aggregati

Tutti i metodi aggregati accettano un `$where` opzionale con parametri `?`.

### count

```php
int|false count(string $table, string $where = '', array $params = [])
```

```php
$tutti  = $conn->count('dipendenti');
$attivi = $conn->count('dipendenti', 'attivo = ?', [1]);
$it     = $conn->count('dipendenti', 'reparto = ? AND attivo = ?', ['IT', 1]);
```

---

### sum

```php
float|null|false sum(string $field, string $table, string $where = '', array $params = [])
```

Restituisce `null` se nessuna riga soddisfa la condizione.

```php
$totale = $conn->sum('stipendio', 'dipendenti');
$totale_it = $conn->sum('stipendio', 'dipendenti', 'reparto = ?', ['IT']);
```

---

### max

```php
float|string|null|false max(string $field, string $table, string $where = '', array $params = [])
```

Restituisce `float` per le colonne numeriche e `string` per le altre (date, testo), `null` se nessuna riga soddisfa la condizione.

```php
$massimo = $conn->max('stipendio', 'dipendenti');
$massimo_it = $conn->max('stipendio', 'dipendenti', 'reparto = ?', ['IT']);
$ultima_assunzione = $conn->max('assunto_il', 'dipendenti');   // '2026-03-27'
```

---

## 8. Query libera

Per query arbitrarie (DDL, stored procedure, query complesse non coperte dai metodi precedenti).

```php
mysqli_result|bool query(string $query, array $replacements = [])
```

```php
// SELECT con parametri
$result = $conn->query(
    "SELECT * FROM dipendenti WHERE stipendio BETWEEN ? AND ?",
    [2000, 4000]
);
while ($row = $result->fetch_assoc()) { ... }

// INSERT/UPDATE/DELETE
$conn->query("UPDATE dipendenti SET attivo = ? WHERE reparto = ?", [0, 'HR']);
echo $conn->affected_rows;

// DDL
$conn->query("CREATE TABLE IF NOT EXISTS log (id INT AUTO_INCREMENT PRIMARY KEY, msg TEXT)");
```

**Aggiorna** `$conn->affected_rows`, `$conn->insert_id`, `$conn->num_rows` (solo per SELECT).

---

## 9. Transazioni

```php
bool beginTransaction()
bool commit()
bool rollback()
```

Si consiglia di usare le transazioni insieme a `setThrowExceptions(true)` per una gestione semplice degli errori.

```php
$conn->setThrowExceptions(true);
$conn->beginTransaction();

try {
    $conn->insert('ordini', [
        'cliente_id' => 12,
        'totale'     => 150.00,
    ]);

    $conn->update('magazzino', [
        'quantita' => 98,
    ], "prodotto_id = ?", [7]);

    $conn->commit();
    echo "Transazione completata.";

} catch (RuntimeException $e) {
    $conn->rollback();
    echo "Errore: " . $e->getMessage();
}

$conn->setThrowExceptions(false);
```

---

## 10. Utilità tabelle

### tableExists

```php
bool tableExists(string $table)
```

Cerca il nome esatto nel database corrente (`_` e `%` non sono caratteri jolly).

```php
if ($conn->tableExists('dipendenti')) {
    echo "La tabella esiste.";
}
```

### truncate

Svuota una tabella (equivale a `TRUNCATE TABLE`). Non può essere usato all'interno di una transazione.

```php
bool truncate(string $table)
```

```php
$conn->truncate('log');
```

---

## 11. Crittografia

Quando la crittografia è abilitata (`$encrypt = true` nel costruttore), `insert`, `update` e `lookup` cifrano e decifrano automaticamente tutti i campi usando **AES-256-GCM** con IV casuale. GCM è una cifratura autenticata: un valore alterato nel database non viene decifrato e viene restituito invariato. Dalla chiave impostata viene derivata una chiave a 256 bit con HKDF-SHA256.

La chiave di default è `mcp64`; si consiglia di cambiarla con `setEncryptKey()`.

```php
$conn = new mcpDB("localhost", "root", "pass", "db", 3306, true);
$conn->setEncryptKey("chiave-segreta-32char-minimo");
```

### setEncryptedColumns — cifrare solo alcune colonne

```php
void setEncryptedColumns(string $table, array $columns)
```

Indica quali colonne di una tabella cifrare in `insert` e `update`. Gli altri campi restano in chiaro, compresi ID e colonne numeriche. Funziona anche senza `$encrypt = true` nel costruttore.

```php
$conn = new mcpDB("localhost", "root", "pass", "db");
$conn->setEncryptKey("chiave-segreta");
$conn->setEncryptedColumns('clienti', ['codice_fiscale', 'iban']);

$conn->insert('clienti', [
    'nome'           => 'Mario Rossi',       // in chiaro
    'eta'            => 42,                  // in chiaro
    'codice_fiscale' => 'RSSMRA80A01H501Z',  // cifrato
]);

$cliente = $conn->lookup('*', 'clienti', 'id = ?', '', [$conn->insert_id]);
echo $cliente['codice_fiscale'];             // decifrato automaticamente
```

| Situazione | Cosa viene cifrato |
|---|---|
| Tabella configurata con `setEncryptedColumns` | Solo le colonne indicate |
| Tabella configurata con lista vuota `[]` | Niente, anche con `$encrypt = true` |
| Tabella non configurata, `$encrypt = true` | Tutti i campi |
| Tabella non configurata, `$encrypt = false` | Niente |

- Il nome della tabella è quello passato a `insert`/`update`, senza prefisso. I nomi delle colonne non distinguono maiuscole e minuscole.
- `lookup` prova a decifrare tutti i valori, quindi funziona anche con JOIN e alias (`codice_fiscale AS cf`).

### Dimensione delle colonne cifrate

Un valore cifrato è lungo `5 + 4 × ceil((n + 28) / 3)` caratteri, dove `n` è la lunghezza del dato **in byte** (con utf8mb4 una lettera accentata occupa 2 byte, un'emoji 4).

| Dato | n (byte) | Colonna minima |
|---|---|---|
| Codice fiscale | 16 | `VARCHAR(65)` |
| IBAN (max 34) | 34 | `VARCHAR(89)` |
| Email fino a 100 | 100 | `VARCHAR(177)` |
| Testo fino a 255 byte | 255 | `VARCHAR(385)` |
| Note lunghe | — | `TEXT` |

Il valore cifrato contiene solo caratteri ASCII: dichiarare la colonna con `CHARACTER SET ascii` riduce lo spazio occupato.

```sql
codice_fiscale VARCHAR(65) CHARACTER SET ascii COLLATE ascii_bin NULL
```

> **Ricerca:** ogni cifratura usa un IV casuale, quindi lo stesso valore produce ogni volta un risultato diverso. Su una colonna cifrata non si può cercare né ordinare (`WHERE codice_fiscale = ?` non trova nulla).

### Metodi pubblici per uso manuale

```php
// Stringa singola
string encryptDataString(string $value)
string decryptDataString(string $value)

// Array associativo piatto
array  encryptDataArray(array $data)
array  decryptDataArray(array $data)
```

```php
// Cifrare prima di salvare
$cifrato = $conn->encryptDataString("Dato sensibile");

// Decifrare dopo aver letto
$chiaro = $conn->decryptDataString($cifrato);

// Array
$enc = $conn->encryptDataArray(['cf' => 'RSSMRA80A01H501Z', 'iban' => 'IT60X...']);
$dec = $conn->decryptDataArray($enc);
```

I valori `null` non vengono cifrati e restano `NULL` nel database. In lettura, i valori che non si riescono a decifrare (per esempio salvati prima di attivare la crittografia) vengono restituiti invariati.

> **Retrocompatibilità:** i dati cifrati con le versioni precedenti (AES-256-CBC, sia con IV casuale sia con IV fisso) vengono decifrati automaticamente. Quando un record viene salvato di nuovo, il valore viene riscritto nel formato attuale.
>
> **Attenzione:** con `$encrypt = true` e senza `setEncryptedColumns`, `insert` e `update` cifrano *tutti* i campi passati, compresi quelli numerici (in una colonna `INT` il valore diventa `0`). Usa `setEncryptedColumns` per limitare la cifratura ai campi sensibili.

---

## 12. Debug e log

### Pannello di debug

```php
$conn->setDebug(true);
```

Con il debug attivo:
- Ogni query eseguita appare in una finestra flottante in alto a destra della pagina
- La finestra è **trascinabile** (drag sull'header)
- È **comprimibile** con il pulsante `−`
- Le query sono separate da una linea orizzontale
- In caso di errore, viene mostrato automaticamente il modal di errore

### Query log

Il log raccoglie tutte le query eseguite **mentre il debug è attivo**, con il tempo di esecuzione in millisecondi.

```php
$conn->setDebug(true);

// ... esegui le tue query ...

$log = $conn->getQueryLog();
// [
//   ['query' => 'SELECT * FROM ...', 'time_ms' => 1.234],
//   ['query' => 'INSERT INTO ...',   'time_ms' => 0.891],
// ]

foreach ($log as $entry) {
    echo $entry['time_ms'] . "ms — " . $entry['query'] . "\n";
}

$conn->clearQueryLog(); // svuota il log
```

### showDebug

Metodo pubblico per mostrare manualmente un messaggio nel pannello di debug.

```php
$conn->showDebug("Valore di $x: " . print_r($x, true));
```

---

## 13. Gestione degli errori

### Comportamento default

Ogni errore MySQL viene catturato internamente. Le proprietà `last_errno` e `last_error` vengono aggiornate, il metodo restituisce `false`.

```php
$ok = $conn->insert('tabella', $dati);
if (!$ok) {
    echo "Errore #{$conn->last_errno}: {$conn->last_error}";
}
```

### Con debug attivo

Quando `debug = true`, ogni errore mostra automaticamente un **modal centrato** con il dettaglio dell'errore. Il modal ha un backdrop semitrasparente e si chiude con il pulsante o cliccando fuori.

### Con eccezioni

```php
$conn->setThrowExceptions(true);
```

In questa modalità ogni errore lancia una `RuntimeException` con il formato:
```
[mcpDB] <messaggio errore> (#<codice>)
```

### showErrors

Per mostrare manualmente il modal di errore:

```php
// Mostra l'ultimo errore registrato
$conn->showErrors(true);

// Mostra un messaggio personalizzato
$conn->showErrors(false, "Connessione non disponibile");

// Entrambi
$conn->showErrors(true, "Operazione fallita");
```

---

## 14. Parametri e sicurezza

### Placeholder `?`

Tutti i metodi che accettano un `$where` o `$replacements` supportano il placeholder `?` per passare valori in modo sicuro. I valori stringa vengono automaticamente sanificati con `real_escape_string`.

```php
// Corretto
$conn->delete('utenti', 'email = ?', ['mario@esempio.it']);
$conn->lookup('*', 'prodotti', 'prezzo < ? AND categoria = ?', '', [100, 'libri']);

// Tipi gestiti automaticamente
// integer / double → inseriti senza apici
// bool             → 1 / 0
// null             → NULL
// string           → escapati e racchiusi tra apici singoli
```

> **Numero di placeholder:** il numero di `?` nella query deve corrispondere esattamente al numero di elementi nell'array dei parametri. In caso di mismatch, il metodo restituisce `false` e imposta `last_error`. Vengono contati anche i `?` scritti direttamente nell'SQL (per esempio dentro una stringa letterale): in quel caso passa il valore come parametro.

### Sicurezza dei nomi di tabella e colonna

I nomi di tabella e colonna **non** vengono sanificati automaticamente (non è possibile usare prepared statements per gli identificatori SQL). Assicurati di non passare mai input utente non validato come nome di tabella o colonna.

---

## Riferimento rapido

| Metodo | Firma sintetica | Ritorna |
|--------|----------------|---------|
| `connect` | `connect()` | `bool` |
| `disconnect` | `disconnect(): void` | — |
| `insert` | `insert($table, $data)` | `bool` |
| `update` | `update($table, $data, $where, $whereParams)` | `bool` |
| `delete` | `delete($table, $where, $params)` | `bool` |
| `select` | `select($table, $fields, $where, $params)` | `mysqli_result\|false` |
| `lookup` | `lookup($fields, $table, $where, $order, $params, ...)` | `array\|false` |
| `query` | `query($sql, $params)` | `mysqli_result\|bool` |
| `count` | `count($table, $where, $params)` | `int\|false` |
| `sum` | `sum($field, $table, $where, $params)` | `float\|null\|false` |
| `max` | `max($field, $table, $where, $params)` | `float\|string\|null\|false` |
| `truncate` | `truncate($table)` | `bool` |
| `tableExists` | `tableExists($table)` | `bool` |
| `beginTransaction` | `beginTransaction()` | `bool` |
| `commit` | `commit()` | `bool` |
| `rollback` | `rollback()` | `bool` |
| `encryptDataString` | `encryptDataString($value)` | `string` |
| `decryptDataString` | `decryptDataString($value)` | `string` |
| `encryptDataArray` | `encryptDataArray($data)` | `array` |
| `decryptDataArray` | `decryptDataArray($data)` | `array` |
| `getQueryLog` | `getQueryLog()` | `array` |
| `clearQueryLog` | `clearQueryLog()` | `void` |
| `showErrors` | `showErrors($showLast, $message)` | `void` |
| `showDebug` | `showDebug($message)` | `void` |
| `setDebug` | `setDebug($bool)` | `void` |
| `setPrefix` | `setPrefix($prefix)` | `void` |
| `setEncryptKey` | `setEncryptKey($key)` | `void` |
| `setEncryptedColumns` | `setEncryptedColumns($table, $columns)` | `void` |
| `setThrowExceptions` | `setThrowExceptions($bool)` | `void` |
| `language` | `language('IT'\|'EN')` | `void` |
