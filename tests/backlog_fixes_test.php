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
/*
 * Pruebas de regresión de correcciones puntuales en los reportes:
 *  - paloSantoCDR: entrante/saliente sin una lista de troncales explícita coincide con
 *    las troncales configuradas en tlaniaPBX (asterisk.trunks) en lugar de la
 *    expresión regular "tiene una letra": los nombres de extensión con letras
 *    (PJSIP/1001webrtc) no son troncales, los nombres de troncal totalmente numéricos sí. Los canales DAHDI/ZAP
 *    siguen coincidiendo por tecnología. La expresión regular se mantiene como
 *    alternativa cuando no se puede leer la lista de troncales.
 *  - missed_calls: un filter_value de tipo array (?filter_value[]=x) se trata como
 *    vacío en lugar de provocar "Array to string conversion".
 *
 * Uso: php tests/backlog_fixes_test.php
 *        REPORTS_REPO=<otro checkout> php tests/backlog_fixes_test.php
 * Imprime una línea PASS/FAIL por aserción; sale con 1 cuando alguna aserción falla.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('REPORTS_REPO') ? rtrim(getenv('REPORTS_REPO'), '/') : dirname(__DIR__);

$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

// sustituto de paloDB: filas de troncales predefinidas, cada sentencia registrada
class FakeDB
{
    public $errMsg = '';
    public $connStatus = FALSE;
    public $log = array();
    public $trunks = array();       // filas para la consulta de asterisk.trunks, FALSE = error
    public $tables = array('ringgroups', 'queues_config');

    function genQuery($q, $p = NULL) { $this->log[] = array($q, $p); return TRUE; }
    function fetchTable($q, $assoc = FALSE, $p = NULL)
    {
        if (stripos($q, 'information_schema') !== FALSE)
            return array_map(function ($t) { return array($t); }, $this->tables);
        $this->log[] = array($q, $p);
        if (stripos($q, 'trunks') !== FALSE) return $this->trunks;
        return array();
    }
    function getFirstRowQuery($q, $assoc = FALSE, $p = NULL) { $this->log[] = array($q, $p); return array(0); }
}

require_once "$repo/setup/paloSantoCDR.class.php";

/* Evalúa el WHERE construido para $param contra una fila de CDR, traduciendo las
 * condiciones de channel/dstchannel (LIKE ?, REGEXP ?) a PHP. */
function cdr_matches(FakeDB $db, $field, $chan)
{
    $count = NULL;
    foreach ($db->log as $l) if (stripos($l[0], 'COUNT(') !== FALSE) $count = $l;
    if (is_null($count)) return NULL;
    list($sql, $params) = $count;
    if (!preg_match('/\(((?:'.$field.' (?:LIKE|REGEXP) \?(?: OR )?)+)\)|'.$field.' REGEXP \?/', $sql, $m)) return NULL;
    $conds = isset($m[1]) && $m[1] !== '' ? explode(' OR ', $m[1]) : array("$field REGEXP ?");
    // los parámetros de canal son los últimos (no hay otro filtro en estos casos)
    $vals = array_slice($params, -count($conds));
    foreach ($conds as $i => $c) {
        if (strpos($c, 'REGEXP') !== FALSE) {
            if (preg_match('~'.str_replace('~', '\~', $vals[$i]).'~', $chan)) return TRUE;
        } else {
            $re = '/^'.str_replace(array('%', '_'), array('.*', '.'),
                preg_quote(str_replace(array('\\%', '\\_'), array("\x01", "\x02"), $vals[$i]), '/')).'$/s';
            $re = str_replace(array("\x01", "\x02"), array('%', '_'), $re);
            if (preg_match($re, $chan)) return TRUE;
        }
    }
    return FALSE;
}

$trunkRows = array(
    array('tech' => 'pjsip', 'channelid' => 'provider1'),
    array('tech' => 'pjsip', 'channelid' => '5551000'),     // nombre de troncal totalmente numérico
    array('tech' => 'iax', 'channelid' => 'voipiax'),
    array('tech' => 'sip', 'channelid' => 'oldsip'),
    array('tech' => 'dahdi', 'channelid' => 'g0'),
    array('tech' => 'custom', 'channelid' => 'AMP:Local/123@x'),
);

$db = new FakeDB();
$db->trunks = $trunkRows;
$cdr = new paloSantoCDR($db);
$cdr->contarCDRs(array('calltype' => 'outgoing'));
foreach (array('PJSIP/provider1-0000000a', 'PJSIP/5551000-00000001', 'IAX2/voipiax-1234', 'SIP/oldsip-00a',
               'DAHDI/1-1', 'DAHDI/i1/5551234-1') as $c) {
    check("N71: outgoing trunk channel $c counted", cdr_matches($db, 'dstchannel', $c) === TRUE,
        json_encode(end($db->log)));
}
foreach (array('PJSIP/1001webrtc-00000003', 'PJSIP/101-00000001', 'Local/100@from-internal-0001;1',
               'PJSIP/provider10-00000001', 'PJSIP/provider1') as $c) {
    check("N71: $c is not a trunk", cdr_matches($db, 'dstchannel', $c) === FALSE, json_encode(end($db->log)));
}
$db = new FakeDB();
$db->trunks = $trunkRows;
$cdr = new paloSantoCDR($db);
$cdr->contarCDRs(array('calltype' => 'incoming'));
check('N71: incoming filters channel by the trunk list', cdr_matches($db, 'channel', 'PJSIP/5551000-1') === TRUE
    && cdr_matches($db, 'channel', 'PJSIP/1001webrtc-1') === FALSE);
$db = new FakeDB();
$db->trunks = array(array('tech' => 'pjsip', 'channelid' => 'my_trunk%'));
$cdr = new paloSantoCDR($db);
$cdr->contarCDRs(array('calltype' => 'outgoing'));
check('N71: LIKE wildcards in a trunk name are literal', cdr_matches($db, 'dstchannel', 'PJSIP/my_trunk%-1') === TRUE
    && cdr_matches($db, 'dstchannel', 'PJSIP/myXtrunkABC-1') === FALSE);

// comportamiento existente: lista de troncales no legible -> alternativa de expresión regular
$db = new FakeDB();
$db->trunks = FALSE;
$cdr = new paloSantoCDR($db);
$r = $cdr->contarCDRs(array('calltype' => 'outgoing'));
check('trunk list unreadable: regular expression fallback still used',
    !is_null($r) && cdr_matches($db, 'dstchannel', 'PJSIP/trunk1-0000000a') === TRUE
    && cdr_matches($db, 'dstchannel', 'PJSIP/101-00000001') === FALSE, json_encode(end($db->log)));
// comportamiento existente: la lista explícita de troncales se usa tal cual, sin consulta
$db = new FakeDB();
$db->trunks = $trunkRows;
$cdr = new paloSantoCDR($db);
$cdr->contarCDRs(array('calltype' => 'incoming', 'troncales' => array('PJSIP/trunk1')));
$lookups = count(array_filter($db->log, function ($l) { return stripos($l[0], 'trunks') !== FALSE && stripos($l[0], 'COUNT(') === FALSE; }));
check('explicit trunk list: used as given, no trunk lookup', $lookups === 0
    && cdr_matches($db, 'channel', 'PJSIP/trunk1-1') === TRUE && cdr_matches($db, 'channel', 'PJSIP/provider1-1') === FALSE);

/* ------------------------------------------------------------------- missed_calls */

require_once "$repo/modules/missed_calls/libs/paloSantoMissedCalls.class.php";
check('N72: sanitizeFilterValue exists', method_exists('paloSantoMissedCalls', 'sanitizeFilterValue'));
if (method_exists('paloSantoMissedCalls', 'sanitizeFilterValue')) {
    check('N72: array filter value becomes empty', paloSantoMissedCalls::sanitizeFilterValue(array('x')) === '');
    check('N72: NULL filter value becomes empty', paloSantoMissedCalls::sanitizeFilterValue(NULL) === '');
    check('N72: string filter value kept', paloSantoMissedCalls::sanitizeFilterValue('100') === '100');
}
$idx = (string)@file_get_contents("$repo/modules/missed_calls/index.php");
check('N72: index.php no longer casts filter_value to string',
    strpos($idx, '(string)getParameter("filter_value")') === FALSE
    && strpos($idx, 'paloSantoMissedCalls::sanitizeFilterValue(getParameter("filter_value"))') !== FALSE);

/* llamadas perdidas: patas de miembros
 * Una llamada de cola hace sonar a cada miembro mediante un canal Local: el canal
 * del llamante recibe una fila Queue de CDR por miembro (dstchannel Local/x@from-queue;1)
 * y cada pata de miembro su propia fila (channel Local/x@from-queue;2, src vacío).
 * Los ring groups con un miembro externo "#" hacen lo mismo mediante
 * Local/x@from-internal. Una llamada debe contarse una sola vez, desde las filas del llamante,
 * y las patas de miembros no deben listarse. Filas tal como se ven en vivo (Asterisk 24). */

if (!function_exists('_tr')) {
    function _tr($s) { return $s; }
}

// Tabla CDR en SQLite; sintaxis solo de MySQL de la consulta del reporte traducida a SQLite
class SQLiteCDR
{
    public $errMsg = '';
    public $pdo;
    function __construct()
    {
        $this->pdo = method_exists('PDO', 'connect') ? PDO::connect('sqlite::memory:') : new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $ucase = function ($s) { return is_null($s) ? NULL : strtoupper($s); };
        if (method_exists($this->pdo, 'createFunction')) $this->pdo->createFunction('UCASE', $ucase, 1);
        else $this->pdo->sqliteCreateFunction('UCASE', $ucase, 1);
        // IF() de MariaDB; integrado en SQLite solo desde 3.48 (AlmaLinux 10 trae una más antigua)
        $if = function ($c, $a, $b) { return $c ? $a : $b; };
        if (method_exists($this->pdo, 'createFunction')) $this->pdo->createFunction('IF', $if, 3);
        else $this->pdo->sqliteCreateFunction('IF', $if, 3);
        // SUBSTRING_INDEX(str, delim, count) de MySQL
        $si = function ($s, $d, $n) {
            if (is_null($s)) return NULL;
            $parts = explode($d, $s);
            return implode($d, ($n >= 0) ? array_slice($parts, 0, $n) : array_slice($parts, $n));
        };
        if (method_exists($this->pdo, 'createFunction')) $this->pdo->createFunction('SUBSTRING_INDEX', $si, 3);
        else $this->pdo->sqliteCreateFunction('SUBSTRING_INDEX', $si, 3);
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
    // dcontext queda en NULL, como un CDR sin contexto (T5-05 lo consulta)
    function add(array $rows)
    {
        $st = $this->pdo->prepare('INSERT INTO cdr (calldate, src, dst, lastapp, lastdata, billsec, disposition,
            channel, dstchannel) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($rows as $r) $st->execute($r);
    }
    function fetchTable($sql, $assoc = FALSE, $param = array())
    {
        $sql = preg_replace('/^\s*\(\s*SELECT/', 'SELECT', $sql);
        $sql = preg_replace('/\)\s*UNION\s*\(/', ' UNION ', $sql);
        $sql = preg_replace('/\)\s*ORDER BY calldate DESC\s*$/', ' ORDER BY calldate DESC', $sql);
        $st = $this->pdo->prepare($sql);
        $st->execute($param);
        return $st->fetchAll($assoc ? PDO::FETCH_ASSOC : PDO::FETCH_NUM);
    }
    function getFirstRowQuery($sql, $assoc = FALSE, $param = array())
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($param);
        return $st->fetch($assoc ? PDO::FETCH_ASSOC : PDO::FETCH_NUM);
    }
}

$ds = '2026-11-18 00:00:00';
$de = '2026-11-18 23:59:59';
// calldate, src, dst, lastapp, lastdata, billsec, disposition, channel, dstchannel
$queueAnswered = array(
    array('2026-11-18 06:50:49', '', '7700', 'Queue', '7700,t,,,,,,,', 7, 'ANSWERED', 'PJSIP/sipp-0000000c', 'Local/7655@from-queue-0000000e;1'),
    array('2026-11-18 06:50:49', '', '7700', 'Queue', '7700,t,,,,,,,', 0, 'NO ANSWER', 'PJSIP/sipp-0000000c', 'Local/7101@from-queue-0000000f;1'),
    array('2026-11-18 06:50:49', '', '7655', 'Dial', 'PJSIP/sipp/sip:7655@172.31.0.50:5070,20', 7, 'ANSWERED', 'Local/7655@from-queue-0000000e;2', 'PJSIP/sipp-0000000d'),
);
$queueAbandoned = array(
    array('2026-11-18 06:51:02', '', '7700', 'Queue', '7700,t,,,,,,,', 7, 'NO ANSWER', 'PJSIP/sipp-0000000e', 'Local/7655@from-queue-00000010;1'),
    array('2026-11-18 06:51:02', '', '7700', 'Queue', '7700,t,,,,,,,', 7, 'NO ANSWER', 'PJSIP/sipp-0000000e', 'Local/7101@from-queue-00000011;1'),
    array('2026-11-18 06:51:02', '', '7655', 'Dial', 'PJSIP/sipp/sip:7655@172.31.0.50:5070,20', 0, 'NO ANSWER', 'Local/7655@from-queue-00000010;2', 'PJSIP/sipp-0000000f'),
    array('2026-11-18 06:51:02', '', '7101', 'Dial', 'PJSIP/7101/sip:7101@172.31.0.50:5072,15,trU(macro-auto-blkvm)', 0, 'NO ANSWER', 'Local/7101@from-queue-00000011;2', 'PJSIP/7101-00000010'),
);
$ringGroupHash = array(
    array('2026-11-18 06:51:16', '', '7600', 'Dial', 'PJSIP/7101/sip:7101@172.31.0.50:5072&Local/7655@from-internal/n,10', 7, 'NO ANSWER', 'PJSIP/sipp-00000011', 'PJSIP/7101-00000012'),
    array('2026-11-18 06:51:16', '', '7600', 'Dial', 'PJSIP/7101/sip:7101@172.31.0.50:5072&Local/7655@from-internal/n,10', 6, 'NO ANSWER', 'PJSIP/sipp-00000011', 'Local/7655@from-internal-00000012;1'),
    array('2026-11-18 06:51:16', '', '7655', 'Dial', 'PJSIP/sipp/sip:7655@172.31.0.50:5070,20', 0, 'NO ANSWER', 'Local/7655@from-internal-00000012;2', 'PJSIP/sipp-00000013'),
);

/* Filas del reporte indexadas "src>dst" => array(intentos, causa), y el número de filas */
function missed_report(array $rows, $ds, $de, $filter_field = '', $filter_value = '', $ext = '')
{
    $db = new SQLiteCDR();
    $db->add($rows);
    $m = new paloSantoMissedCalls($db);
    $out = array();
    $rows = $m->getCallingReport($ds, $de, $filter_field, $filter_value, $ext);   // showDataReport recibe una referencia
    foreach ($m->showDataReport($rows) as $r)
        $out[$r[1].'>'.$r[2]] = array($r[4], $r[5]);
    ksort($out);
    return array($out, $m->getNumCallingReport($ds, $de, $filter_field, $filter_value, $ext));
}

list($rep, $num) = missed_report($queueAbandoned, $ds, $de);
check('abandoned queue call listed once, from the caller', $rep === array('UNKNOWN>7700' => array(1, 'NO ANSWER')),
    json_encode($rep));
check('abandoned queue call counted once by getNumCallingReport', $num === 1, var_export($num, TRUE));
list($rep, $num) = missed_report($queueAnswered, $ds, $de);
check('queue call answered by one member: nothing listed', $rep === array(), json_encode($rep));
list($rep, $num) = missed_report($ringGroupHash, $ds, $de);
check('ring group with a # member: listed once, from the caller', $rep === array('UNKNOWN>7600' => array(1, 'NO ANSWER')),
    json_encode($rep));
check('ring group with a # member counted once by getNumCallingReport', $num === 1, var_export($num, TRUE));
list($rep, $num) = missed_report(array_merge($queueAnswered, $queueAbandoned, $ringGroupHash), $ds, $de);
check('all three calls: one row per caller destination',
    $rep === array('UNKNOWN>7600' => array(1, 'NO ANSWER'), 'UNKNOWN>7700' => array(1, 'NO ANSWER')), json_encode($rep));

// Comportamiento existente que comparte la consulta: las llamadas simples conservan su clasificación
$plain = array(
    array('2026-11-18 10:00:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 0, 'NO ANSWER', 'PJSIP/1001-00000001', 'PJSIP/1002-00000002'),
    array('2026-11-18 10:01:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 0, 'BUSY', 'PJSIP/1001-00000003', 'PJSIP/1002-00000004'),
    array('2026-11-18 10:02:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 14, 'ANSWERED', 'PJSIP/1001-00000005', ''),
    array('2026-11-18 10:03:00', '1003', '1004', 'VoiceMail', 'u1004', 9, 'ANSWERED', 'PJSIP/1003-00000006', ''),
    array('2026-11-18 10:04:00', '1005', '1006', 'Hangup', '', 0, 'FAILED', 'PJSIP/1005-00000007', ''),
    array('2026-11-18 10:05:00', '1007', '7700', 'Queue', '7700,t', 20, 'ANSWERED', 'PJSIP/1007-00000008', ''),
);
list($rep, $num) = missed_report($plain, $ds, $de);
check('existing: failures before a voicemail answer counted, newest cause shown',
    isset($rep['1001>1002']) && $rep['1001>1002'] === array(3, 'NO ANSWER - VOICEMAIL'), json_encode($rep));
check('existing: VoiceMail answered is NO ANSWER - VOICEMAIL',
    isset($rep['1003>1004']) && $rep['1003>1004'] === array(1, 'NO ANSWER - VOICEMAIL'));
check('existing: FAILED Hangup kept as FAILED', isset($rep['1005>1006']) && $rep['1005>1006'] === array(1, 'FAILED'));
check('existing: queue answered by MoH but no agent is NO ANSWER', isset($rep['1007>7700']) && $rep['1007>7700'] === array(1, 'NO ANSWER'));
check('existing: getNumCallingReport counts every plain CDR row', $num === 6, var_export($num, TRUE));
// una pata Local ;2 que nadie marcó en el rango (Originate de un canal Local) es un llamante
$orig = array(array('2026-11-18 11:00:00', '1010', '1011', 'Dial', 'PJSIP/1011,30', 0, 'NO ANSWER',
    'Local/1010@from-internal-00000020;2', 'PJSIP/1011-00000021'));
list($rep, $num) = missed_report($orig, $ds, $de);
check('existing: an originated Local ;2 caller is still listed', $rep === array('1010>1011' => array(1, 'NO ANSWER')) && $num === 1,
    json_encode($rep));
// la restricción por extensión sigue aplicándose con la exclusión de patas de miembros
list($rep, $num) = missed_report(array_merge($queueAbandoned, $plain), $ds, $de, '', '', '1001');
check('existing: extension restriction keeps only that extension\'s calls', array_keys($rep) === array('1001>1002'), json_encode($rep));

check('no PHP warnings/notices/deprecations', empty($php_messages), implode("\n  ", array_unique($php_messages)));

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
