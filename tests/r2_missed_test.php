<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/* missed_calls: lista de permitidos de filter_field, restricción viewany, clasificación
 * de lastapp. Ejecutar: php tests/r2_missed_test.php (R2_ROOT sobrescribe la
 * raíz del repositorio, usado para ejecutar la prueba contra otro árbol). */
error_reporting(E_ALL);
$root = getenv('R2_ROOT') ? getenv('R2_ROOT') : dirname(__DIR__);
$GLOBALS['r2_notices'] = array();
set_error_handler(function ($no, $str, $file, $line) {
    $GLOBALS['r2_notices'][] = "$str at ".basename($file).":$line";
    return TRUE;
});
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}
function _tr($s) { return $s; }

class FakeDB {
    var $errMsg = '';
    var $queries = array();
    var $rows = array();
    function getFirstRowQuery($sql, $assoc = FALSE, $param = array()) {
        $this->queries[] = array($sql, $param);
        return array(0);
    }
    function fetchTable($sql, $assoc = FALSE, $param = array()) {
        $this->queries[] = array($sql, $param);
        return $this->rows;
    }
}

require_once "$root/modules/missed_calls/libs/paloSantoMissedCalls.class.php";

$ds = '2026-11-01 00:00:00';
$de = '2026-11-30 23:59:59';

// lista de permitidos de filter_field
$db = new FakeDB();
$pMC = new paloSantoMissedCalls($db);
$pMC->getNumCallingReport($ds, $de, "src = 1 OR 1=1 -- ", '100', '');
$sql = $db->queries[0][0];
check(strpos($sql, '1=1') === FALSE, 'getNumCallingReport does not interpolate an unknown filter_field');
check(substr_count($sql, '?') == count($db->queries[0][1]), 'getNumCallingReport placeholders match parameters');
$db->queries = array();
$pMC->getCallingReport($ds, $de, "dst) UNION SELECT 1 -- ", '100', '');
check(strpos($db->queries[0][0], 'UNION SELECT 1') === FALSE, 'getCallingReport does not interpolate an unknown filter_field');
check(method_exists('paloSantoMissedCalls', 'sanitizeFilterField')
    && paloSantoMissedCalls::sanitizeFilterField('src') === 'src'
    && paloSantoMissedCalls::sanitizeFilterField('dst') === 'dst'
    && is_null(paloSantoMissedCalls::sanitizeFilterField('calldate'))
    && is_null(paloSantoMissedCalls::sanitizeFilterField(array('src'))),
    'sanitizeFilterField accepts only src/dst');
// un filtro válido sigue aplicándose
$db->queries = array();
$pMC->getNumCallingReport($ds, $de, 'src', '10', '');
check(strpos($db->queries[0][0], 'src LIKE ?') !== FALSE && in_array('10%', $db->queries[0][1], TRUE),
    'valid filter_field src is applied with a placeholder');

// restricción viewany
$db->queries = array();
$pMC->getNumCallingReport($ds, $de, '', '', '1001');
$q = $db->queries[0];
check(count(array_keys($q[1], '1001', TRUE)) == 4 && strpos($q[0], 'src = ?') !== FALSE,
    'getNumCallingReport restricts to the extension');
check(substr_count($q[0], '?') == count($q[1]), 'count query placeholders match parameters with extension');
$db->queries = array();
$pMC->getCallingReport($ds, $de, 'dst', '2', '1001');
$q = $db->queries[0];
check(count(array_keys($q[1], '1001', TRUE)) >= 4 && strpos($q[0], 'cdr.src = ?') !== FALSE,
    'getCallingReport restricts to the extension');
check(substr_count($q[0], '?') == count($q[1]), 'report query placeholders match parameters');
$db->queries = array();
$pMC->getCallingReport($ds, $de, '', '', '');
check(!in_array('1001', $db->queries[0][1], TRUE) && substr_count($db->queries[0][0], '?') == count($db->queries[0][1]),
    'admin (empty extension) query is not restricted');

// REP-017: la exclusión de las patas de miembros (Local ;2) usa una subconsulta IN sin correlación,
// que MariaDB materializa una sola vez; un EXISTS correlacionado recorría el rango completo por cada
// Local ;2 (dstchannel no tiene índice). Los parámetros conservan su número y su orden.
function leg_subquery($sql) {
    $at = strpos($sql, 'FROM cdr leg');
    if ($at === FALSE) return NULL;
    $start = strrpos(substr($sql, 0, $at), '(');
    for ($i = $start, $depth = 0; $i < strlen($sql); $i++) {
        if ($sql[$i] == '(') $depth++;
        if ($sql[$i] == ')' && --$depth == 0) return substr($sql, $start, $i - $start + 1);
    }
    return NULL;
}
$db->queries = array();
$pMC->getNumCallingReport($ds, $de, 'src', '10', '1001');
$pMC->getCallingReport($ds, $de, 'dst', '2', '1001');
$ext = array('1001', '1001', '1001', '1001');
$expected = array(
    'getNumCallingReport' => array_merge(array($ds, $de, '10%'), $ext, array($ds, $de)),
    'getCallingReport' => array_merge(array($ds, $de), $ext, array('2%'), $ext,
        array($ds, $de, $ds, $de, $ds, $de), $ext),
);
foreach (array_keys($expected) as $n => $fn) {
    list($sql, $param) = $db->queries[$n];
    $sub = leg_subquery($sql);
    check(stripos($sql, 'EXISTS') === FALSE, "$fn: no correlated EXISTS for the member legs");
    check(!is_null($sub) && strpos($sub, 'cdr.') === FALSE && substr_count($sub, '?') == 2,
        "$fn: member-leg subquery is uncorrelated, filtered by the date range (".var_export($sub, TRUE).')');
    check(strpos($sql, "NOT (COALESCE(cdr.channel, '') LIKE 'Local/%;2' AND") !== FALSE,
        "$fn: member-leg condition stays TRUE/FALSE for a NULL channel");
    check($param === $expected[$fn] && substr_count($sql, '?') == count($param),
        "$fn: same parameters in the same order (".json_encode($param).')');
}

// REP-017: la última llamada exitosa del par (en cualquier sentido) se une por igualdad sobre el par
// ordenado LEAST/GREATEST. Con un ON con OR (A->B o B->A) MariaDB no podía usar una llave de la tabla
// derivada y comparaba cada intento con cada par (block nested loop): un mes con 143 mil filas tardaba
// 67 s. La igualdad le permite buscar por llave (<auto_key>) y la consulta baja a menos de 2 s.
$db->queries = array();
$pMC->getCallingReport($ds, $de, '', '', '');
$sql = $db->queries[0][0];
check(preg_match('/SELECT LEAST\(src, dst\) AS pair_a, GREATEST\(src, dst\) AS pair_b, MAX\(calldate\) AS maxcalldate/', $sql) === 1
    && strpos($sql, 'GROUP BY LEAST(src, dst), GREATEST(src, dst)') !== FALSE,
    'last success per unordered src/dst pair');
check(strpos($sql, ') succ_cdr ON succ_cdr.pair_a = LEAST(cdr.src, cdr.dst) AND succ_cdr.pair_b = GREATEST(cdr.src, cdr.dst)') !== FALSE
    && !preg_match('/succ_cdr ON \(\(/', $sql),
    'success join is an equality on the ordered pair (no OR join)');

// tabla de clasificación de lastapp
if (method_exists('paloSantoMissedCalls', 'classifyCall')) {
    $table = array(
        // lastapp, disposition, billsec, dstchannel, esperado
        array('Dial', 'ANSWERED', 30, 'PJSIP/1002-0001', NULL),
        array('dial', 'answered', 30, 'PJSIP/1002-0001', NULL),
        array('Dial', 'NO ANSWER', 0, 'PJSIP/1002-0001', 'NO ANSWER'),
        array('DIAL', 'ANSWERED', 0, 'PJSIP/1002-0001', 'NO ANSWER'),
        // T5-02: una llamada que terminó ocupada es una llamada perdida con su propia causa
        array('Hangup', 'BUSY', 0, '', 'BUSY'),
        array('Dial', 'BUSY', 0, 'PJSIP/1002-0001', 'BUSY'),
        array('Busy', 'BUSY', 0, '', 'BUSY'),
        array('Congestion', 'CONGESTION', 0, '', 'CONGESTION'),
        array('Hangup', 'ANSWERED', 12, '', 'NO ANSWER - VOICEMAIL'),
        array('VoiceMail', 'ANSWERED', 12, '', 'NO ANSWER - VOICEMAIL'),
        array('Queue', 'ANSWERED', 40, 'PJSIP/1003-0002', NULL),
        array('Queue', 'ANSWERED', 40, '', 'NO ANSWER'),
        array('Queue', 'NO ANSWER', 0, '', 'NO ANSWER'),
        array('Dial', 'FAILED', 0, '', 'FAILED'),
        array('Dial', 'CONGESTION', 0, '', 'CONGESTION'),
        // contestada por el buzón de voz: Dial con puente a ningún canal
        array('Dial', 'ANSWERED', 15, '', 'NO ANSWER - VOICEMAIL'),
        array('Dial', 'ANSWERED', 15, NULL, 'NO ANSWER - VOICEMAIL'),
    );
    foreach ($table as $t) {
        $got = paloSantoMissedCalls::classifyCall($t[0], $t[1], $t[2], $t[3]);
        check($got === $t[4], "classifyCall($t[0], $t[1], $t[2], '$t[3]') = ".var_export($t[4], TRUE).' (got '.var_export($got, TRUE).')');
    }
} else {
    check(FALSE, 'classifyCall exists');
}

// showDataReport de extremo a extremo: filas tal como las devuelve la consulta (en mayúsculas)
$rows = array(
    array('calldate' => '2026-11-10 10:05:00', 'src' => '1001', 'dst' => '1002', 'lastapp' => 'DIAL',
        'lastdata' => '', 'billsec' => 0, 'disposition' => 'NO ANSWER', 'dstchannel' => 'PJSIP/1002-1', 'maxcalldate' => NULL),
    array('calldate' => '2026-11-10 10:00:00', 'src' => '1001', 'dst' => '1002', 'lastapp' => 'DIAL',
        'lastdata' => '', 'billsec' => 0, 'disposition' => 'BUSY', 'dstchannel' => 'PJSIP/1002-1', 'maxcalldate' => NULL),
    array('calldate' => '2026-11-10 09:00:00', 'src' => '5551234', 'dst' => '600', 'lastapp' => 'QUEUE',
        'lastdata' => '', 'billsec' => 50, 'disposition' => 'ANSWERED', 'dstchannel' => '', 'maxcalldate' => NULL),
);
$report = $pMC->showDataReport($rows);
check(count($report) == 2, 'showDataReport groups failures per src/dst pair');
check(isset($report[0]) && $report[0][4] == 2 && $report[0][5] == 'NO ANSWER', 'two failed attempts 1001->1002 counted');
check(isset($report[1]) && $report[1][5] == 'NO ANSWER', 'abandoned queue call is a missed call');
$page = $pMC->getDataByPagination(range(0, 44), 20, 20);
check($page === range(20, 39), 'getDataByPagination returns exactly the requested page');

// De extremo a extremo en SQLite con las filas de CDR vistas en vivo: tres llamadas fallidas
// 1001->1002, luego una contestada por el buzón de voz de 1002. La llamada al buzón de voz
// no es un contacto exitoso, así que los fallos permanecen en el reporte.
class SQLiteCDR {
    var $errMsg = '';
    var $pdo;
    function __construct() {
        // Pdo\Sqlite en PHP >= 8.4 (sqliteCreateFunction está obsoleto en 8.5)
        $this->pdo = method_exists('PDO', 'connect') ? PDO::connect('sqlite::memory:') : new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $ucase = function ($s) { return is_null($s) ? NULL : strtoupper($s); };
        if (method_exists($this->pdo, 'createFunction')) $this->pdo->createFunction('UCASE', $ucase, 1);
        else $this->pdo->sqliteCreateFunction('UCASE', $ucase, 1);
        // IF() de MariaDB; integrado en SQLite solo desde 3.48 (AlmaLinux 10 trae una más antigua)
        $if = function ($c, $a, $b) { return $c ? $a : $b; };
        if (method_exists($this->pdo, 'createFunction')) $this->pdo->createFunction('IF', $if, 3);
        else $this->pdo->sqliteCreateFunction('IF', $if, 3);
        // LEAST()/GREATEST() de MariaDB (en SQLite son min()/max() de varios argumentos)
        $least = function ($a, $b) { return (is_null($a) || is_null($b)) ? NULL : (strcmp($a, $b) <= 0 ? $a : $b); };
        $greatest = function ($a, $b) { return (is_null($a) || is_null($b)) ? NULL : (strcmp($a, $b) >= 0 ? $a : $b); };
        if (method_exists($this->pdo, 'createFunction')) {
            $this->pdo->createFunction('LEAST', $least, 2);
            $this->pdo->createFunction('GREATEST', $greatest, 2);
        } else {
            $this->pdo->sqliteCreateFunction('LEAST', $least, 2);
            $this->pdo->sqliteCreateFunction('GREATEST', $greatest, 2);
        }
        $this->pdo->exec('CREATE TABLE cdr (calldate TEXT, src TEXT, dst TEXT, lastapp TEXT, lastdata TEXT,
            billsec INTEGER, disposition TEXT, channel TEXT, dstchannel TEXT, dcontext TEXT)');
    }
    // dcontext es opcional: las filas de 9 valores lo dejan en NULL
    function add($row) {
        $cols = array_slice(array('calldate', 'src', 'dst', 'lastapp', 'lastdata', 'billsec', 'disposition',
            'channel', 'dstchannel', 'dcontext'), 0, count($row));
        $st = $this->pdo->prepare('INSERT INTO cdr ('.implode(', ', $cols).') VALUES ('.
            implode(', ', array_fill(0, count($row), '?')).')');
        $st->execute($row);
    }
    // MySQL "(SELECT ...) UNION (SELECT ...)" -> select compuesto de SQLite
    function fetchTable($sql, $assoc = FALSE, $param = array()) {
        $sql = preg_replace('/^\s*\(\s*SELECT/', 'SELECT', $sql);
        $sql = preg_replace('/\)\s*UNION\s*\(/', ' UNION ', $sql);
        $sql = preg_replace('/\)\s*ORDER BY calldate DESC\s*$/', ' ORDER BY calldate DESC', $sql);
        $st = $this->pdo->prepare($sql);
        $st->execute($param);
        return $st->fetchAll($assoc ? PDO::FETCH_ASSOC : PDO::FETCH_NUM);
    }
}
$live = new SQLiteCDR();
$live->add(array('2026-11-16 10:00:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 0, 'NO ANSWER', 'PJSIP/1001-00000001', 'PJSIP/1002-00000002'));
$live->add(array('2026-11-16 10:01:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 0, 'BUSY', 'PJSIP/1001-00000003', 'PJSIP/1002-00000004'));
$live->add(array('2026-11-16 10:02:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 0, 'NO ANSWER', 'PJSIP/1001-00000005', 'PJSIP/1002-00000006'));
$live->add(array('2026-11-16 10:03:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 14, 'ANSWERED', 'PJSIP/1001-00000007', ''));
$pLive = new paloSantoMissedCalls($live);
$rows = $pLive->getCallingReport('2026-11-16 00:00:00', '2026-11-16 23:59:59', '', '', '');
$report = $pLive->showDataReport($rows);
check(count($report) == 1 && $report[0][4] == 4 && $report[0][5] == 'NO ANSWER - VOICEMAIL',
    'voicemail-answered Dial does not hide earlier failures (got '.json_encode($report).')');
// una llamada realmente contestada por 1002 después reinicia el par
$live->add(array('2026-11-16 10:04:00', '1002', '1001', 'Dial', 'PJSIP/1001,30', 40, 'ANSWERED', 'PJSIP/1002-00000008', 'PJSIP/1001-00000009'));
$rows = $pLive->getCallingReport('2026-11-16 00:00:00', '2026-11-16 23:59:59', '', '', '');
check(count($pLive->showDataReport($rows)) == 0, 'a call answered by a person resets the failures');

// El par se cuenta en los dos sentidos: un éxito 1002->1001 posterior a un fallo 1001->1002 lo
// oculta; un éxito anterior no oculta los fallos posteriores; otros pares no cuentan.
$pair = new SQLiteCDR();
$pair->add(array('2026-11-17 09:00:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 30, 'ANSWERED', 'PJSIP/1001-00000010', 'PJSIP/1002-00000011'));
$pair->add(array('2026-11-17 09:10:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 0, 'NO ANSWER', 'PJSIP/1001-00000012', 'PJSIP/1002-00000013'));
$pair->add(array('2026-11-17 09:20:00', '1003', '1001', 'Dial', 'PJSIP/1001,30', 0, 'BUSY', 'PJSIP/1003-00000014', 'PJSIP/1001-00000015'));
$pair->add(array('2026-11-17 09:30:00', '1004', '1003', 'Dial', 'PJSIP/1003,30', 25, 'ANSWERED', 'PJSIP/1004-00000016', 'PJSIP/1003-00000017'));
$pPair = new paloSantoMissedCalls($pair);
$rows = $pPair->getCallingReport('2026-11-17 00:00:00', '2026-11-17 23:59:59', '', '', '');
$rep = $pPair->showDataReport($rows);
$got = array_map(function ($r) { return $r[1].'>'.$r[2].':'.$r[4]; }, $rep);
sort($got);
check($got === array('1001>1002:1', '1003>1001:1'),
    'failure after an earlier success stays; other pairs do not hide it (got '.json_encode($rep).')');
$pair->add(array('2026-11-17 09:40:00', '1002', '1001', 'Dial', 'PJSIP/1001,30', 12, 'ANSWERED', 'PJSIP/1002-00000018', 'PJSIP/1001-00000019'));
$rows = $pPair->getCallingReport('2026-11-17 00:00:00', '2026-11-17 23:59:59', '', '', '');
$rep = $pPair->showDataReport($rows);
$got = array_map(function ($r) { return $r[1].'>'.$r[2].':'.$r[4]; }, $rep);
check($got === array('1003>1001:1'), 'a later success in the other direction resets the pair (got '.json_encode($rep).')');

// T5-05: una llamada a un código de función la contesta el propio PBX (contexto app-*): el CDR
// guarda como destino la tecla del menú (*31 lista de bloqueo -> dst=1, Hangup, ANSWERED) y no es
// una llamada perdida a una extensión. Una llamada contestada por el buzón de voz de la extensión
// (contexto ext-local) o sin dcontext sigue en el reporte.
$fc = new SQLiteCDR();
$fc->add(array('2026-12-10 00:00:05', '7101', '1', 'Hangup', '', 18, 'ANSWERED', 'PJSIP/7101-00000020', '', 'app-blacklist-remove'));
$fc->add(array('2026-12-10 00:01:00', '7101', '7102', 'Hangup', '', 15, 'ANSWERED', 'PJSIP/7101-00000021', '', 'ext-local'));
$fc->add(array('2026-12-10 00:02:00', '7103', '7104', 'Dial', 'PJSIP/7104,30', 0, 'NO ANSWER', 'PJSIP/7103-00000022', 'PJSIP/7104-00000023'));
$pFc = new paloSantoMissedCalls($fc);
$rows = $pFc->getCallingReport('2026-12-10 00:00:00', '2026-12-10 23:59:59', '', '', '');
$rep = $pFc->showDataReport($rows);
$got = array_map(function ($r) { return $r[1].'>'.$r[2].':'.$r[5]; }, $rep);
sort($got);
check($got === array('7101>7102:NO ANSWER - VOICEMAIL', '7103>7104:NO ANSWER'),
    'T5-05: a feature code call (app-* context) is not a missed call; voicemail and unanswered calls stay (got '.json_encode($got).')');
$db->queries = array();
$pMC->getNumCallingReport($ds, $de, '', '', '');
check(strpos($db->queries[0][0], "COALESCE(dcontext, '') NOT LIKE 'app-%'") !== FALSE,
    'T5-05: the count query excludes feature code calls too');

// T5-02: llamada a una extensión ocupada (7102->7106 con 7106 en otra llamada): el dialplan
// termina en la aplicación Busy (lastapp Busy, BUSY) y la llamada es perdida («OCUPADA»). Una
// extensión sin registrar termina en Congestion o en Dial con CONGESTION: sigue en el reporte.
$busy = new SQLiteCDR();
$busy->add(array('2026-12-10 01:00:00', '7102', '7106', 'Busy', '20', 0, 'BUSY', 'PJSIP/7102-00000030', '', 'ext-local'));
$busy->add(array('2026-12-10 01:01:00', '7105', '7106', 'Congestion', '20', 0, 'CONGESTION', 'PJSIP/7105-00000031', '', 'ext-local'));
$busy->add(array('2026-12-10 01:02:00', '7101', '7106', 'Dial', 'PJSIP/7106,30', 0, 'CONGESTION', 'PJSIP/7101-00000032', '', 'ext-local'));
$pBusy = new paloSantoMissedCalls($busy);
$rows = $pBusy->getCallingReport('2026-12-10 00:00:00', '2026-12-10 23:59:59', '', '', '');
$rep = $pBusy->showDataReport($rows);
$got = array_map(function ($r) { return $r[1].'>'.$r[2].':'.$r[5]; }, $rep);
sort($got);
check($got === array('7101>7106:CONGESTION', '7102>7106:BUSY', '7105>7106:CONGESTION'),
    'T5-02: a call to a busy extension (lastapp Busy) is a missed call; congestion stays (got '.json_encode($got).')');
$arrLangModule = array();
include "$root/modules/missed_calls/lang/es.lang";
check(($arrLangModule['BUSY'] ?? '') === 'OCUPADA', 'T5-02: the busy cause reads «OCUPADA» in Spanish');
check(($arrLangModule['CONGESTION'] ?? '') === 'CONGESTIONADA', 'T5-02: the congestion cause keeps «CONGESTIONADA»');

// T5-05: los códigos de función que se incluyen en from-internal (Jefe-Secretaria *153/*154,
// contexto app-bosssecretary-* incluido por ext-bosssecretary) guardan dcontext from-internal.
// Un destino que empieza con «*» es un código de función, nunca una llamada perdida a una
// extensión, sea cual sea su contexto.
$fc2 = new SQLiteCDR();
$fc2->add(array('2026-12-10 02:00:00', '7101', '*153', 'Hangup', '', 3, 'ANSWERED', 'PJSIP/7101-00000040', '', 'from-internal'));
$fc2->add(array('2026-12-10 02:01:00', '7101', '*154', 'Hangup', '', 3, 'ANSWERED', 'PJSIP/7101-00000041', '', 'from-internal'));
$fc2->add(array('2026-12-10 02:02:00', '7103', ' *153', 'Hangup', '', 3, 'ANSWERED', 'PJSIP/7103-00000042', ''));
$fc2->add(array('2026-12-10 02:03:00', '7101', '7102', 'Hangup', '', 15, 'ANSWERED', 'PJSIP/7101-00000043', '', 'ext-local'));
$fc2->add(array('2026-12-10 02:04:00', '7103', '7104', 'Dial', 'PJSIP/7104,30', 0, 'NO ANSWER', 'PJSIP/7103-00000044', 'PJSIP/7104-00000045'));
$pFc2 = new paloSantoMissedCalls($fc2);
$rows = $pFc2->getCallingReport('2026-12-10 00:00:00', '2026-12-10 23:59:59', '', '', '');
$rep = $pFc2->showDataReport($rows);
$got = array_map(function ($r) { return $r[1].'>'.$r[2].':'.$r[5]; }, $rep);
sort($got);
check($got === array('7101>7102:NO ANSWER - VOICEMAIL', '7103>7104:NO ANSWER'),
    'T5-05: a feature code destination (*153, *154) is not a missed call in any context (got '.json_encode($got).')');
$db->queries = array();
$pMC->getNumCallingReport($ds, $de, '', '', '');
check(strpos($db->queries[0][0], "TRIM(COALESCE(dst, '')) NOT LIKE '*%'") !== FALSE,
    'T5-05: the count query excludes feature code destinations too');

check(count($GLOBALS['r2_notices']) == 0, 'no PHP notices/warnings ('.implode('; ', $GLOBALS['r2_notices']).')');
echo ($fails == 0) ? "ALL PASS\n" : "$fails FAILED\n";
exit($fails == 0 ? 0 : 1);
