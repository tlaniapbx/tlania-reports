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
 * Prueba de regresión de las bibliotecas compartidas de CDR/troncales/tarifas/colas (setup/*.php,
 * instaladas en /var/www/html/libs) y del módulo cdrreport (index.php,
 * endpoint SOAP) en PHP 8.5 / Asterisk 24.
 *
 * Cubierto:
 *  - paloSantoCDR: listas de uniqueid y field_pattern mediante placeholders,
 *    lista de permitidos de field_name, fechas ancladas, detección de troncales que reconoce
 *    canales PJSIP (y los SIP/IAX/IAX2/H323/DAHDI de filas antiguas) con y
 *    sin lista de troncales.
 *  - paloTrunk, paloQueue, paloRate: sin avisos de asignación por referencia, valores
 *    mediante placeholders, sin utf8_decode.
 *  - cdrreport/index.php: campos de CDR y filas CEL escapados, JSON seguro dentro de un
 *    bloque <script>, token CSRF requerido para eliminar, eliminar solo por POST,
 *    detalles CEL solo para llamadas que el usuario puede ver.
 *  - cdrreport SOAP (core_CDR/SOAP_CDR): carga en PHP 8 (sin
 *    sobrescritura incompatible), constructores de PHP 8, solicitud null-safe, DSN desde
 *    generarDSNSistema().
 *
 * La base de datos es un paloDB falso que registra cada consulta y sus parámetros;
 * las funciones de index.php se extraen con token_get_all(); las bibliotecas del framework
 * provienen del checkout del framework junto a este repositorio.
 *
 * Uso: php tests/cdr_libs_php8_test.php
 *        REPORTS_REPO=<otro checkout> php tests/cdr_libs_php8_test.php   (prueba otro árbol)
 *        REPORTS_FRAMEWORK=<framework html dir> php tests/cdr_libs_php8_test.php
 * Imprime una línea PASS/FAIL por aserción; sale con 1 cuando alguna aserción falla.
 * Los archivos temporales viven en un directorio nuevo bajo el directorio temporal del sistema y se
 * eliminan al salir.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('REPORTS_REPO') ? rtrim(getenv('REPORTS_REPO'), '/') : dirname(__DIR__);
$framework = getenv('REPORTS_FRAMEWORK')
    ? rtrim(getenv('REPORTS_FRAMEWORK'), '/')
    : dirname(dirname(__DIR__)).'/tlania-framework/framework/html';
$module = "$repo/modules/cdrreport";

$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

/* Ejecuta un grupo de comprobaciones; un error no capturado hace fallar el grupo, no la ejecución. */
function section($name, callable $fn)
{
    $GLOBALS['php_messages'] = array();
    try {
        $fn();
    } catch (Throwable $e) {
        check("$name: checks ran without errors", FALSE,
            get_class($e).': '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine());
    }
    check("$name: no PHP warnings, notices or deprecations", count($GLOBALS['php_messages']) == 0,
        implode("\n  ", $GLOBALS['php_messages']));
}

/* Código fuente de una función de nivel superior de $file (desde la palabra clave hasta la llave de cierre), o NULL. */
function extract_function($file, $name)
{
    if (!is_file($file)) return NULL;
    $tokens = token_get_all(file_get_contents($file));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != T_FUNCTION) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][0] != T_STRING || $tokens[$j][1] !== $name) continue;
        $src = ''; $depth = 0; $opened = FALSE;
        for ($k = $i; $k < $n; $k++) {
            $t = $tokens[$k];
            $src .= is_array($t) ? $t[1] : $t;
            if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) {
                $depth++; $opened = TRUE;
            } elseif ($t === '}') {
                $depth--;
                if ($opened && $depth == 0) return $src;
            }
        }
    }
    return NULL;
}

/* Define en este proceso las funciones indicadas de $file; FALSE cuando falta alguna. */
function load_functions($file, array $names)
{
    $ok = TRUE;
    foreach ($names as $name) {
        if (function_exists($name)) continue;
        $src = extract_function($file, $name);
        if (is_null($src)) {
            check(basename(dirname($file)).'/'.basename($file)." defines $name()", FALSE);
            $ok = FALSE;
            continue;
        }
        eval($src);
    }
    return $ok;
}

/* ---------------------------------------------------------------- base de datos simulada */

// Sustituye a paloDB: registra cada sentencia y sus parámetros
class FakeDB
{
    public $errMsg = '';
    public $connStatus = FALSE;
    public $log = array();          // array(sql, params)
    public $rows = array();         // lo que devuelve fetchTable()
    public $firstRow = array(0);    // lo que devuelve getFirstRowQuery()

    public $tables = array('ringgroups', 'queues_config');  // tablas en el esquema asterisk
    public $schemaLog = array();    // consultas a information_schema, fuera de $log

    function genQuery($query, $param = NULL)
    {
        $this->log[] = array($query, $param);
        return TRUE;
    }
    function fetchTable($query, $arr_colnames = FALSE, $param = NULL)
    {
        if (stripos($query, 'information_schema') !== FALSE) {
            $this->schemaLog[] = array($query, $param);
            return array_map(function ($t) { return array($t); }, $this->tables);
        }
        $this->log[] = array($query, $param);
        return $this->rows;
    }
    function getFirstRowQuery($query, $arr_colnames = FALSE, $param = NULL)
    {
        $this->log[] = array($query, $param);
        return $this->firstRow;
    }
    function last() { return end($this->log); }
}

/* Cada parámetro de cada sentencia registrada. */
function all_params(FakeDB $db)
{
    $p = array();
    foreach ($db->log as $l) if (is_array($l[1])) $p = array_merge($p, $l[1]);
    return $p;
}

/* La expresión regular de troncal de una consulta registrada (literal o parámetro). */
function trunk_regexp(FakeDB $db)
{
    foreach ($db->log as $l) {
        if (is_array($l[1])) foreach ($l[1] as $p) {
            if (is_string($p) && strpos($p, 'DAHDI') !== FALSE && $p[0] == '^') return $p;
        }
        if (preg_match("/REGEXP '([^']+)'/", $l[0], $m)) return $m[1];
    }
    return NULL;
}

/* ------------------------------------------------------------ entorno */

if (!is_dir($framework)) {
    check("framework checkout found at $framework", FALSE, 'set REPORTS_FRAMEWORK');
    exit(1);
}

$scratch = sys_get_temp_dir().'/cdr-libs-test-'.bin2hex(random_bytes(6));
mkdir($scratch, 0700);
register_shutdown_function(function () use ($scratch) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        ($f->isDir() && !$f->isLink()) ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($scratch);
});

// Raíz de documentos: libs del framework + este módulo; configuración de prueba
$docroot = "$scratch/html";
mkdir($docroot);
symlink("$framework/libs", "$docroot/libs");
mkdir("$docroot/configs");
file_put_contents("$docroot/configs/default.conf.php",
    "<?php\nglobal \$arrConf;\n\$arrConf['tlania_dsn']['acl'] = 'sqlite3:///$scratch/acl.db';\n");
mkdir("$docroot/modules");
symlink($module, "$docroot/modules/cdrreport");
$_SERVER['DOCUMENT_ROOT'] = $docroot;
chdir($docroot);

require_once "$framework/libs/misc.lib.php";
if (!function_exists('_tr')) {
    function _tr($s) { return $s; }
}
$arrConf = array('basePath' => $docroot);

section('load', function () use ($repo) {
    foreach (array('paloSantoCDR', 'paloSantoTrunk', 'paloSantoRate', 'paloSantoQueue') as $f) {
        require_once "$repo/setup/$f.class.php";
    }
    check('shared libraries load', class_exists('paloSantoCDR') && class_exists('paloTrunk')
        && class_exists('paloRate') && class_exists('paloQueue'));
});

/* ----------------------------------------------------------- paloSantoCDR */

section('cdr uniqueid', function () {
    $db = new FakeDB();
    $cdr = new paloSantoCDR($db);
    $evil = "1700000000.2') OR ('1'='1";
    $cdr->borrarCDRs(array('uniqueid' => "1700000000.1,$evil"));
    list($sql, $params) = $db->last();
    check('uniqueid list: one placeholder per id', strpos($sql, 'uniqueid IN (?, ?)') !== FALSE, $sql);
    check('uniqueid list: ids are parameters, not SQL', in_array($evil, (array)$params, TRUE)
        && in_array('1700000000.1', (array)$params, TRUE) && strpos($sql, "'1'='1") === FALSE, $sql);

    $db = new FakeDB();
    $cdr = new paloSantoCDR($db);
    $r = $cdr->borrarCDRs(array('uniqueid' => ' , ,'));
    list($sql, ) = (array)$db->last() + array('', NULL);
    check('uniqueid list without ids: matches no row (never the whole range)',
        $r === NULL || ($sql !== '' && strpos($sql, 'uniqueid IN') === FALSE && preg_match('/\b(1\s*=\s*0|0\s*=\s*1|FALSE)\b/i', $sql)),
        "result ".var_export($r, TRUE)."; $sql");
});

section('cdr field_name', function () {
    foreach (array('src', 'dst', 'channel', 'dstchannel', 'accountcode', 'userfield', 'did') as $f) {
        $db = new FakeDB();
        $cdr = new paloSantoCDR($db);
        $r = $cdr->contarCDRs(array('field_name' => $f, 'field_pattern' => "x'y"));
        $sql = $db->log ? $db->log[0][0] : '';
        check("field_name $f accepted, pattern as parameter",
            !is_null($r) && strpos($sql, "$f LIKE ?") !== FALSE && in_array("%x'y%", all_params($db), TRUE), $sql);
    }
    foreach (array("src) OR 1=1 OR (src", "src\n", 'clid; DROP TABLE cdr', 'asterisk.users.password') as $f) {
        $db = new FakeDB();
        $cdr = new paloSantoCDR($db);
        $r = $cdr->contarCDRs(array('field_name' => $f, 'field_pattern' => 'x'));
        check('field_name '.json_encode($f).' rejected without a query', is_null($r) && count($db->log) == 0,
            $db->log ? $db->log[0][0] : '');
    }
    $db = new FakeDB();
    $cdr = new paloSantoCDR($db);
    $r = $cdr->contarCDRs(array('date_start' => "2024-01-01 00:00:00\n"));
    check('date with a trailing newline rejected', is_null($r) && count($db->log) == 0);
});

section('cdr trunks', function () {
    $db = new FakeDB();
    $cdr = new paloSantoCDR($db);
    $cdr->contarCDRs(array('calltype' => 'outgoing'));
    $re = trunk_regexp($db);
    check('trunk detection without a trunk list uses a regular expression', !is_null($re),
        $db->log ? $db->log[0][0] : '');
    if (!is_null($re)) {
        // la última sentencia es el conteo; una consulta a asterisk.trunks sin
        // filas (FakeDB) va primero y deja la alternativa de expresión regular
        $sql = $db->last()[0];
        check('trunk regular expression on dstchannel for outgoing calls', strpos($sql, 'dstchannel REGEXP') !== FALSE, $sql);
        $m = function ($chan) use ($re) { return preg_match('~'.str_replace('~', '\~', $re).'~', $chan) === 1; };
        foreach (array('PJSIP/trunk1-0000000a', 'PJSIP/my_trunk-00000001', 'SIP/x-1', 'SIP/provider-00000a3c',
                       'IAX2/voip-1234', 'IAX/voip-1234', 'H323/gw1-1', 'DAHDI/1-1', 'ZAP/g0-1') as $c) {
            check("trunk regexp matches $c", $m($c));
        }
        foreach (array('PJSIP/101-00000001', 'SIP/2001-1', 'Local/100@from-internal-0001;1', 'PJSIP/trunk1') as $c) {
            check("trunk regexp does not match $c", !$m($c));
        }
    }

    $db = new FakeDB();
    $cdr = new paloSantoCDR($db);
    $cdr->contarCDRs(array('calltype' => 'incoming', 'troncales' => array('PJSIP/trunk1', 'SIP/old')));
    $sql = $db->log ? $db->log[0][0] : '';
    check('trunk list: channel LIKE per trunk (PJSIP included)', strpos($sql, '(channel LIKE ? OR channel LIKE ?)') !== FALSE
        && array_slice(all_params($db), -2) == array('PJSIP/trunk1-%', 'SIP/old-%'), $sql.' '.json_encode(all_params($db)));
});

section('cdr list', function () {
    $db = new FakeDB();
    $db->firstRow = array(2);
    $db->rows = array(array('2024-01-01 10:00:00', '100'));
    $cdr = new paloSantoCDR($db);
    $r = $cdr->listarCDRs(array('date_start' => '2024-01-01 00:00:00', 'date_end' => '2024-01-01 23:59:59',
        'status' => 'ANSWERED', 'extension' => '100'), 50, 0, TRUE);
    check('listarCDRs keeps its result shape', is_array($r) && $r['total'] == 2 && $r['cdrs'] == $db->rows);
    list($sql, $params) = $db->last();
    check('listarCDRs: limit and offset as parameters', substr($sql, -16) == 'LIMIT ? OFFSET ?'
        && array_slice($params, -2) == array(50, 0), $sql);
    check('listarCDRs: Local ;2 legs filtered', strpos($sql, "channel NOT LIKE 'Local/%;2'") !== FALSE);
    $old = $cdr->obtenerCDRs(10, 0, '2024-01-01 00:00:00', '2024-01-01 23:59:59', '', '', 'ANSWERED', 'outgoing', array('PJSIP/trunk1'));
    check('obtenerCDRs compatibility wrapper keeps its shape', is_array($old) && isset($old['NumRecords'], $old['Data']));
});

section('cdr without the ringgroups/queues modules', function () {
    // Instalación completa: ambos joins conservados
    $db = new FakeDB();
    $db->firstRow = array(1);
    $cdr = new paloSantoCDR($db);
    $cdr->listarCDRs(array('date_start' => '2024-01-01 00:00:00'), 10, 0);
    list($sql, ) = $db->last();
    check('with ringgroups and queues_config: both joined, grpnum and description listed',
        strpos($sql, 'asterisk.ringgroups') !== FALSE && strpos($sql, 'asterisk.queues_config') !== FALSE
        && strpos($sql, 'COALESCE(description, descr)') !== FALSE, $sql);

    // Sin tabla ringgroups (módulo no instalado): ninguna referencia a ella
    foreach (array(array('queues_config'), array()) as $tables) {
        $label = $tables ? 'without ringgroups' : 'without ringgroups and queues_config';
        $db = new FakeDB();
        $db->tables = $tables;
        $db->firstRow = array(1);
        $db->rows = array(array_fill(0, 18, 'x'));
        $cdr = new paloSantoCDR($db);
        $r = $cdr->listarCDRs(array('date_start' => '2024-01-01 00:00:00', 'ringgroup' => '600'), 10, 0);
        $n = $cdr->contarCDRs(array('ringgroup' => '600'));
        $cdr->borrarCDRs(array('uniqueid' => '1700000000.1'));
        $all = implode("\n", array_map(function ($l) { return $l[0]; }, $db->log));
        check("$label: no query references asterisk.ringgroups", strpos($all, 'ringgroups') === FALSE, $all);
        check("$label: listarCDRs and contarCDRs still work", is_array($r) && $r['total'] == 1 && count($r['cdrs']) == 1 && $n == 1);
        check("$label: ringgroup filter still restricts dst", in_array('600', all_params($db), TRUE)
            && strpos($all, 'dst = ?') !== FALSE);
        check("$label: queues_config joined only when present",
            (strpos($all, 'queues_config') !== FALSE) === in_array('queues_config', $tables, TRUE), $all);
        check("$label: listarCDRs keeps 18 columns (grpnum, description as NULL)",
            preg_match('/SELECT calldate,(.*)FROM cdr/s', $db->log[1][0], $m)
            && substr_count(preg_replace('/\([^()]*\)/', '', $m[1]), ',') == 16, $db->log[1][0]);
    }
    check('table lookup cached: one information_schema query per object', count($db->schemaLog) == 1,
        var_export($db->schemaLog, TRUE));
});

/* ------------------------------------------------------------- paloTrunk */

section('trunk', function () {
    $db = new FakeDB();
    $db->rows = array(array('PJSIP/trunk1'), array('DAHDI/g0'));
    $t = new paloTrunk($db);
    check('getTrunksBill returns the trunk names', $t->getTrunksBill() == array('PJSIP/trunk1', 'DAHDI/g0'));

    $db = new FakeDB();
    $t = new paloTrunk($db);
    ob_start();
    $ok = $t->deleteTrunksBill(array("PJSIP/x' OR '1'='1"));
    $out = ob_get_clean();
    list($sql, $params) = $db->last();
    check('deleteTrunksBill: trunk as a parameter', $ok && strpos($sql, '?') !== FALSE
        && $params == array("PJSIP/x' OR '1'='1"), $sql);
    check('deleteTrunksBill prints nothing', $out === '');

    $db = new FakeDB();
    $t = new paloTrunk($db);
    $ok = $t->saveTrunksBill(array("PJSIP/a'b"));
    list($sql, $params) = $db->last();
    check('saveTrunksBill: trunk as a parameter', $ok && strpos($sql, "a'b") === FALSE && $params == array("PJSIP/a'b"), $sql);

    $db = new FakeDB();
    $db->rows = array(array('1', 'PJSIP/trunk1'), array('2', 'ZAP/g0'));
    $first = TRUE;
    $db2 = new class extends FakeDB {
        function fetchTable($query, $arr_colnames = FALSE, $param = NULL)
        {
            $this->log[] = array($query, $param);
            if (strpos($query, 'SHOW TABLES') === 0) return array(array('trunks'));
            return array(array('1', 'PJSIP/trunk1'), array('2', 'ZAP/g0'), array('3', 'AMP:CUSTOM/$OUTNUM$@x'));
        }
    };
    $r = getTrunks($db2);
    check('getTrunks keeps PJSIP names and maps ZAP to DAHDI',
        is_array($r) && $r[0][1] == 'PJSIP/trunk1' && $r[1][1] == 'DAHDI/g0' && $r[2][1] == 'x', json_encode($r));
});

/* ------------------------------------------------------------- paloQueue */

section('queue', function () {
    $db = new class extends FakeDB {
        function fetchTable($query, $arr_colnames = FALSE, $param = NULL)
        {
            $this->log[] = array($query, $param);
            if (strpos($query, 'SHOW TABLES') === 0) return array(array('queues_config'));
            return array(array('400', '400 Sales'));
        }
    };
    $q = new paloQueue($db);
    $evil = "400' OR '1'='1";
    $r = $q->getQueue($evil);
    list($sql, $params) = $db->last();
    check('getQueue: id as a parameter', strpos($sql, "'1'='1") === FALSE && $params == array($evil), $sql);
    check('getQueue keeps its result', $r == array(array('400', '400 Sales')));
    $r = $q->getQueue();
    list($sql, $params) = $db->last();
    check('getQueue without id: every queue', $r == array(array('400', '400 Sales')) && empty($params) && strpos($sql, '?') === FALSE, $sql);
});

/* -------------------------------------------------------------- paloRate */

section('rate', function () {
    $db = new FakeDB();
    $db->rows = array(array('7', '0.10', '0.00', 'Ñandú'));
    $p = new paloRate($db);
    $tarifa = NULL;
    $evil = "5551234' OR '1'='1";
    $ok = $p->buscarTarifa($evil, $tarifa, "PJSIP/trunk1'");
    list($sql, $params) = $db->last();
    check('buscarTarifa: number and trunk as parameters', $ok && strpos($sql, "'1'='1") === FALSE
        && in_array($evil, (array)$params, TRUE) && in_array("PJSIP/trunk1'", (array)$params, TRUE), $sql);
    check('buscarTarifa keeps the UTF-8 rate name and its shape',
        isset($tarifa['7']) && $tarifa['7'] == array('rate' => '0.10', 'offset' => '0.00', 'name' => 'Ñandú', 'id' => '7'),
        json_encode($tarifa));

    $db = new FakeDB();
    $db->rows = array(array('1', '0.20', '0', 'x'));
    $p = new paloRate($db);
    $ok = $p->buscarTarifa('5551', $tarifa, 'None');
    list($sql, $params) = $db->last();
    check('buscarTarifa short number: parameters too', $ok && strpos($sql, '5551') === FALSE && in_array('5551', (array)$params, TRUE), $sql);

    $db = new FakeDB();
    $p = new paloRate($db);
    $ok = $p->createRate("55'", 'n', '0.1', '0', "PJSIP/t'");
    $sel = $db->log[0];
    check('createRate: duplicate lookup with parameters', strpos($sel[0], "55'") === FALSE && $sel[1] == array("55'", "PJSIP/t'"), $sel[0]);
    check('createRate inserts', $ok && count($db->log) == 2);
    $r = $p->getRates(3);
    list($sql, $params) = $db->last();
    check('getRates(id) uses a parameter', strpos($sql, 'id = ?') !== FALSE && $params == array(3), $sql);
    $ok = $p->deleteRate('3');
    list($sql, $params) = $db->last();
    check('deleteRate uses a parameter', $ok && strpos($sql, 'id = ?') !== FALSE && $params == array('3'), $sql);
    check('deleteRate rejects a non-numeric id', !$p->deleteRate("3 OR 1=1"));
});

/* -------------------------------------------------------- cdrreport index */

class FakeCDR
{
    public $errMsg = '';
    public $deleted = array();
    public $counted = array();
    public $count = 1;
    function borrarCDRs($param) { $this->deleted[] = $param; return TRUE; }
    function contarCDRs($param) { $this->counted[] = $param; return $this->count; }
}

$indexOK = FALSE;
section('index load', function () use ($module, &$indexOK) {
    $indexOK = load_functions("$module/index.php", array(
        'cdrreportCsrfToken', 'cdrreportCsrfValid', 'cdrreportDeleteCDRs', 'cdrreportEscape',
        'cdrreportFormatRows', 'cdrreportJsonForScript', 'cdrreportCelRows', 'cdrreportCanViewCall'));
    check('index.php helper functions found', $indexOK);
});

if ($indexOK) {
    section('xss', function () {
        // calldate, src, dst, channel, dstchannel, disposition, uniqueid, duration, billsec,
        // accountcode, grpnum, description, recordingfile, cnum, cnam, outbound_cnum, did, userfield
        $row = array('2024-01-01 10:00:00', '<script>alert(1)</script>', '<b>dst</b>', 'PJSIP/trunk1-0000000a',
            'PJSIP/<i>x</i>-1', '<img src=x onerror=alert(2)>', "1700000000.1');alert('3", '75', '61',
            '"acc\'', '600', '<svg onload=alert(4)>', '', '<script>cnum</script>', '<script>cnam</script>',
            '', '<u>did</u>', '</script><script>alert(5)</script>');
        $rows = cdrreportFormatRows(array($row), 'off', TRUE);
        $r = $rows[0];
        check('src escaped', $r[1] === '&lt;script&gt;alert(1)&lt;/script&gt;', $r[1]);
        check('ring group description escaped', $r[2] === '&lt;svg onload=alert(4)&gt;', $r[2]);
        check('dst, channels, account code, DID and userfield escaped',
            $r[3] === '&lt;b&gt;dst&lt;/b&gt;' && $r[6] === 'PJSIP/&lt;i&gt;x&lt;/i&gt;-1' && $r[5] === '&quot;acc&#039;'
            && $r[11] === '&lt;u&gt;did&lt;/u&gt;' && strpos($r[10], '<') === FALSE, json_encode($r));
        check('unknown disposition escaped', strpos($r[7], '<img') === FALSE && strpos($r[7], '&lt;img') !== FALSE, $r[7]);
        check('duration formatted', $r[8] === '1m 1s', $r[8]);
        check('uniqueid cannot break out of the CEL onclick',
            strpos($r[12], "');alert('3") === FALSE && strpos($r[12], 'showCel(') !== FALSE, $r[12]);
        $json = cdrreportJsonForScript($rows);
        check('JSON for <script> has no raw <, > or quotes from data',
            strpos($json, '</script>') === FALSE && strpos($json, '<script') === FALSE && strpos($json, "'") === FALSE, $json);
        check('JSON decodes back to the rows', json_decode($json, TRUE) == $rows);
        check('JSON of no rows is an empty array', cdrreportJsonForScript(NULL) === '[]');
        check('JSON with invalid UTF-8 still valid', json_decode(cdrreportJsonForScript(array(array("caf\xE9")))) !== NULL);

        $ok = cdrreportFormatRows(array(array_replace($row, array(5 => 'ANSWERED'))), 'on', FALSE);
        check('ANSWERED keeps its markup, seconds shown, no CEL link',
            $ok[0][7] === '<font color=green>ANSWERED</font>' && $ok[0][8] === '61' && !isset($ok[0][12]), json_encode($ok[0]));

        $cel = cdrreportCelRows(array(array('2024-01-01', 'CHAN_START', '<script>x</script>', '100', '', 's', '', '1.1')));
        check('CEL rows escaped', $cel[0][2] === '&lt;script&gt;x&lt;/script&gt;', json_encode($cel));
        check('CEL of no rows is an empty list', cdrreportCelRows(FALSE) === array());
    });

    section('csrf', function () {
        $_SESSION = array();
        $t = cdrreportCsrfToken();
        check('token: 64 hex characters', preg_match('/^[0-9a-f]{64}$/', $t) === 1, $t);
        check('token stable in the session', cdrreportCsrfToken() === $t);
        check('token valid', cdrreportCsrfValid($t));
        check('missing token rejected', !cdrreportCsrfValid(NULL) && !cdrreportCsrfValid(''));
        check('wrong token rejected', !cdrreportCsrfValid(str_repeat('0', 64)) && !cdrreportCsrfValid(array($t)));
        $_SESSION = array();
        check('no session token: everything rejected', !cdrreportCsrfValid($t));

        $_SESSION = array();
        $t = cdrreportCsrfToken();
        $param = array('date_start' => '2024-01-01 00:00:00', 'date_end' => '2024-01-01 23:59:59');
        $cases = array(
            'missing token'  => array('POST', array('delete' => 'delete', 'UIDsList' => '1.1')),
            'wrong token'    => array('POST', array('delete' => 'delete', 'UIDsList' => '1.1', 'cdrreport_csrf' => str_repeat('a', 64))),
            'GET request'    => array('GET',  array('delete' => 'delete', 'UIDsList' => '1.1', 'cdrreport_csrf' => $t)),
            'no ids'         => array('POST', array('delete' => 'delete', 'UIDsList' => '', 'cdrreport_csrf' => $t)),
        );
        foreach ($cases as $name => $c) {
            $_SERVER['REQUEST_METHOD'] = $c[0];
            $o = new FakeCDR();
            $err = cdrreportDeleteCDRs($o, $param, TRUE, $c[1]);
            check("delete with $name: rejected, nothing deleted", $err !== '' && count($o->deleted) == 0, var_export($err, TRUE));
        }
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $o = new FakeCDR();
        $err = cdrreportDeleteCDRs($o, $param, FALSE, array('delete' => 'delete', 'UIDsList' => '1.1', 'cdrreport_csrf' => $t));
        check('delete without the deleteany privilege: rejected', $err !== '' && count($o->deleted) == 0);
        $o = new FakeCDR();
        $err = cdrreportDeleteCDRs($o, array_merge($param, array('extension' => '100')), TRUE,
            array('delete' => 'delete', 'UIDsList' => '1.1,1.2', 'cdrreport_csrf' => $t));
        check('delete with a valid token: deletes the listed ids within the filter',
            $err === '' && count($o->deleted) == 1 && $o->deleted[0]['uniqueid'] === '1.1,1.2'
            && $o->deleted[0]['extension'] === '100' && $o->deleted[0]['date_start'] === '2024-01-01 00:00:00',
            var_export($err, TRUE));
        $o = new FakeCDR();
        $err = cdrreportDeleteCDRs($o, array('date_start' => '2024-02-01 00:00:00', 'date_end' => '2024-01-01 23:59:59'), TRUE,
            array('delete' => 'delete', 'UIDsList' => '1.1', 'cdrreport_csrf' => $t));
        check('delete with end before start: rejected', $err !== '' && count($o->deleted) == 0);
    });

    section('cel access', function () {
        $o = new FakeCDR();
        check('CEL: user with reportany sees any call', cdrreportCanViewCall($o, '1.1', TRUE, NULL) && count($o->counted) == 0);
        $o = new FakeCDR(); $o->count = 1;
        check('CEL: own call visible', cdrreportCanViewCall($o, '1.1', FALSE, '100')
            && $o->counted[0] == array('uniqueid' => '1.1', 'extension' => '100'), json_encode($o->counted));
        $o = new FakeCDR(); $o->count = 0;
        check('CEL: call of another extension hidden', !cdrreportCanViewCall($o, '1.1', FALSE, '100'));
        $o = new FakeCDR();
        check('CEL: user without extension hidden', !cdrreportCanViewCall($o, '1.1', FALSE, NULL));
        check('CEL: empty or non-string uniqueid hidden', !cdrreportCanViewCall($o, '', TRUE, NULL)
            && !cdrreportCanViewCall($o, array('1'), TRUE, NULL));
    });
}

section('index source', function () use ($module) {
    $src = file_get_contents("$module/index.php");
    check('filter message escapes field_pattern',
        preg_match('/htmlspecialchars\(\s*\$paramFiltro\[\'field_pattern\'\]/', $src) === 1);
    $tpl = file_get_contents("$module/themes/default/datatables.tpl");
    $js = file_get_contents("$module/themes/default/js/javascript.js");
    check('datatables.tpl exposes the CSRF token', strpos($tpl, '{$CSRF_TOKEN}') !== FALSE);
    check('delete request sends the CSRF token', preg_match('/cdrreport_csrf\s*:/', $js) === 1);
    foreach (array('en', 'es') as $l) {
        $arrLangModule = array();
        include "$module/lang/$l.lang";
        check("$l.lang: security token message", isset($arrLangModule['Invalid or expired security token, reload the page']));
    }
});

/* ------------------------------------------------------------------- SOAP */

// En un proceso hijo: un error fatal de declaración debe hacer fallar la comprobación, no la ejecución
section('soap', function () use ($module, $docroot, $scratch) {
    $child = "$scratch/soap_child.php";
    file_put_contents($child, '<?php
error_reporting(E_ALL);
$msgs = array();
set_error_handler(function ($no, $str, $file, $line) use (&$msgs) { $msgs[] = "$str at ".basename($file).":$line"; return true; });
$_SERVER["DOCUMENT_ROOT"] = '.var_export($docroot, TRUE).';
chdir($_SERVER["DOCUMENT_ROOT"]);
require_once '.var_export("$module/scenarios/SOAP_CDR.class.php", TRUE).';
class FakeSoapServer { public $faults = array(); function fault($c, $s, $a = NULL, $d = NULL, $n = NULL) { $this->faults[] = $c; } }
$out = array();
foreach (array("core_CDR", "SOAP_CDR") as $cls) {
    $c = (new ReflectionClass($cls))->getConstructor();
    $out["ctor_$cls"] = ($c !== NULL && $c->getName() == "__construct");
}
$srv = new FakeSoapServer();
$soap = new SOAP_CDR($srv);
$out["constructed"] = TRUE;
$out["fp"] = isset(SOAP_CDR::getFP()["listCDR"]);
unset($_SERVER["PHP_AUTH_USER"]);
$r = $soap->listCDR(NULL);
$out["null_request_fault"] = ($r === FALSE || $r === NULL) && count($srv->faults) == 1;
$srv->faults = array();
$_SERVER["PHP_AUTH_USER"] = "admin";
$r = $soap->listCDR((object)array("offset" => "1 OR 1=1"));
$out["bad_offset_fault"] = ($r === FALSE || $r === NULL) && $srv->faults == array("PARAMERROR");
$out["messages"] = $msgs;
echo json_encode($out);
');
    $res = shell_exec(escapeshellarg(PHP_BINARY).' -d display_errors=stderr '.escapeshellarg($child).' 2>&1');
    $out = json_decode((string)$res, TRUE);
    check('SOAP_CDR loads on PHP 8 and the checks run', is_array($out), trim((string)$res));
    if (!is_array($out)) return;
    check('core_CDR has a PHP 8 constructor (__construct)', $out['ctor_core_CDR']);
    check('SOAP_CDR has a PHP 8 constructor (__construct)', $out['ctor_SOAP_CDR']);
    check('SOAP_CDR constructor runs', $out['constructed']);
    check('SOAP_CDR publishes listCDR', $out['fp']);
    check('soap listCDR(NULL) without a user: SOAP fault, no fatal', $out['null_request_fault']);
    check('soap listCDR with a non-numeric offset: PARAMERROR fault', $out['bad_offset_fault']);
    check('soap: no PHP warnings, notices or deprecations', count($out['messages']) == 0, implode("\n  ", $out['messages']));
    $core = file_get_contents("$module/libs/core.class.php");
    check('core_CDR builds its DSN with generarDSNSistema',
        strpos($core, "generarDSNSistema('asteriskuser', 'asteriskcdrdb'") !== FALSE && strpos($core, 'AMPDBPASS') === FALSE);
});

// Regresión: listCDR de SOAP se ejecuta con el directorio scenarios como cwd y la
// raíz web fuera del include path; el DSN de CDR no debe necesitar un require relativo.
section('soap from scenarios cwd', function () use ($module, $docroot, $scratch) {
    $child = "$scratch/soap_cwd_child.php";
    file_put_contents($child, '<?php
error_reporting(E_ALL);
$_SERVER["DOCUMENT_ROOT"] = '.var_export($docroot, TRUE).';
chdir($_SERVER["DOCUMENT_ROOT"]."/modules/cdrreport/scenarios");
require_once "SOAP_CDR.class.php";
class FakeSoapServer { function fault($c, $s, $a = NULL, $d = NULL, $n = NULL) {} }
$soap = new SOAP_CDR(new FakeSoapServer());
$m = new ReflectionMethod("core_CDR", "_getCdrDSN");
$dsn = @$m->invoke($soap);
echo json_encode(array("dsn" => $dsn));
');
    $cmd = 'cd '.escapeshellarg("$docroot/modules/cdrreport/scenarios").' && '.escapeshellarg(PHP_BINARY)
        .' -d include_path=.:/usr/share/pear -d display_errors=stderr '.escapeshellarg($child).' 2>&1';
    $res = (string)shell_exec($cmd);
    $out = json_decode($res, TRUE);
    check('core_CDR CDR DSN from the scenarios cwd: no fatal (absolute base path)', is_array($out), trim($res));
    check('core_CDR CDR DSN names asteriskcdrdb', is_array($out) && is_string($out['dsn'])
        && substr($out['dsn'], -strlen('/asteriskcdrdb')) == '/asteriskcdrdb', $res);
});

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
