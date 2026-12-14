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
 * Prueba de regresión del port de los reportes: billing_report y
 * billing_setup.
 *
 * Cubierto:
 *  - billing_report: CDR leídos de asteriskcdrdb.cdr con
 *    placeholders, llamadas salientes detectadas mediante las troncales de facturación
 *    (PJSIP/<trunk>-…, grupos DAHDI), tarifas aplicadas en PHP (prefijo más largo,
 *    historial de tarifas, tarifa Default, alternativa de settings, dígitos ocultos), filtros,
 *    sin ATTACH de master.db, DSN mediante generarDSNSistema().
 *  - billing_setup: troncales PJSIP listadas, solo grupos DAHDI (el antiguo
 *    substr(...,0,3)=='DAHDI' nunca coincidía), troncales enviadas limitadas a las
 *    listadas, token CSRF en ambos guardados, DSN mediante generarDSNSistema().
 *
 * El código de los módulos se extrae con token_get_all() y se ejecuta contra un paloDB falso
 * que registra cada sentencia, de modo que no se necesita una instalación de Tlania.
 *
 * Uso: php tests/billing_report_setup_test.php
 *        REPORTS_REPO=<otro checkout> php tests/billing_report_setup_test.php
 *        REPORTS_FRAMEWORK=<framework html dir> php tests/billing_report_setup_test.php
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
$framework = getenv('REPORTS_FRAMEWORK')
    ? rtrim(getenv('REPORTS_FRAMEWORK'), '/')
    : dirname(dirname(__DIR__)).'/tlania-framework/framework/html';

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

/* Código fuente de la clase de $file sin la etiqueta de apertura, o NULL si no existe. */
function load_class_file($file, $class)
{
    if (class_exists($class, FALSE)) return TRUE;
    if (!is_file($file)) { check("$file exists", FALSE); return FALSE; }
    $src = file_get_contents($file);
    $src = preg_replace('/^\s*(require|include)(_once)?\b[^;]*;/m', '', $src);
    eval('?>'.$src);
    return class_exists($class, FALSE);
}

function src($file) { return is_file($file) ? file_get_contents($file) : ''; }

function _tr($s) { return $s; }

/* paloDB falso: registra cada sentencia y sus parámetros, responde desde una cola. */
class FakeDB
{
    public $log = array();
    public $errMsg = '';
    public $connStatus = FALSE;
    public $answers = array();   // regex => resultado
    function answer($sql)
    {
        foreach ($this->answers as $re => $res) if (preg_match($re, $sql)) return $res;
        return array();
    }
    function fetchTable($sql, $assoc = FALSE, $params = array())
    {
        $this->log[] = array($sql, $params);
        return $this->answer($sql);
    }
    function getFirstRowQuery($sql, $assoc = FALSE, $params = array())
    {
        $this->log[] = array($sql, $params);
        $r = $this->answer($sql);
        return (is_array($r) && isset($r[0])) ? $r[0] : $r;
    }
    function genQuery($sql, $params = array())
    {
        $this->log[] = array($sql, $params);
        return TRUE;
    }
    function beginTransaction() { $this->log[] = array('BEGIN', array()); }
    function commit() { $this->log[] = array('COMMIT', array()); }
    function rollBack() { $this->log[] = array('ROLLBACK', array()); }
    function getLastInsertId() { return 1; }
}

// Cargar translateDate() desde el checkout del framework
load_functions("$framework/libs/misc.lib.php", array('translateDate'));

$rep = "$repo/modules/billing_report";
$bs  = "$repo/modules/billing_setup";
$cls = 'paloSantobilling_report';
$loaded = load_class_file("$rep/libs/paloSantobilling_report.class.php", $cls);
$has = function ($m) use ($cls, $loaded) {
    $ok = $loaded && method_exists($cls, $m);
    if (!$ok) check("paloSantobilling_report::$m() exists", FALSE);
    return $ok;
};

// Troncales de facturación tal como las devuelve paloTrunk::getExtendedTrunksBill()
$troncales = array('PJSIP/my-carrier', 'SIP/legacy', 'DAHDI/1', 'DAHDI/2');
$grupos = array(1 => '0', 2 => '0');

$rates = array(
    // Historial de la tarifa Default: 0.05 hasta 2026-06-01, luego 0.07
    array('id' => 1, 'name' => 'Default', 'prefix' => '', 'rate' => 0.05, 'rate_offset' => 0, 'trunk' => '',
          'estado' => 'desactivo', 'fecha_creacion' => '2020-01-01 00:00:00', 'fecha_cierre' => '2026-06-01 00:00:00', 'hided_digits' => 0),
    array('id' => 2, 'name' => 'Default', 'prefix' => '', 'rate' => 0.07, 'rate_offset' => 0, 'trunk' => '',
          'estado' => 'activo', 'fecha_creacion' => '2026-06-01 00:00:00', 'fecha_cierre' => NULL, 'hided_digits' => 0),
    array('id' => 3, 'name' => 'Ecuador', 'prefix' => '593', 'rate' => 0.20, 'rate_offset' => 0.10, 'trunk' => 'PJSIP/my-carrier',
          'estado' => 'activo', 'fecha_creacion' => '2020-01-01 00:00:00', 'fecha_cierre' => NULL, 'hided_digits' => 0),
    array('id' => 4, 'name' => 'Ecuador Mobile', 'prefix' => '5939', 'rate' => 0.60, 'rate_offset' => 0, 'trunk' => 'PJSIP/my-carrier',
          'estado' => 'activo', 'fecha_creacion' => '2020-01-01 00:00:00', 'fecha_cierre' => NULL, 'hided_digits' => 3),
    array('id' => 5, 'name' => 'Old USA', 'prefix' => '1', 'rate' => 9.99, 'rate_offset' => 0, 'trunk' => 'PJSIP/my-carrier',
          'estado' => 'desactivo', 'fecha_creacion' => '2020-01-01 00:00:00', 'fecha_cierre' => '2026-01-01 00:00:00', 'hided_digits' => 0),
    array('id' => 6, 'name' => 'Local PSTN', 'prefix' => '04', 'rate' => 0.02, 'rate_offset' => 0, 'trunk' => 'DAHDI/g0',
          'estado' => 'activo', 'fecha_creacion' => '2020-01-01 00:00:00', 'fecha_cierre' => NULL, 'hided_digits' => 0),
);
$settingsDefault = array('rate' => '0.5', 'rate_offset' => '0.25');

// Llamadas salientes contestadas tal como las guarda la tabla CDR en Asterisk 24
$cdrs = array(
    array('calldate' => '2026-11-10 10:00:00', 'src' => '1001', 'dst' => '593998765432',
          'dstchannel' => 'PJSIP/my-carrier-0000002a', 'billsec' => '120', 'accountcode' => ''),
    array('calldate' => '2026-11-10 11:00:00', 'src' => '1002', 'dst' => '59342223333',
          'dstchannel' => 'PJSIP/my-carrier-0000002b', 'billsec' => '60', 'accountcode' => 'ACC'),
    array('calldate' => '2026-11-10 12:00:00', 'src' => '1003', 'dst' => '12125551234',
          'dstchannel' => 'PJSIP/my-carrier-0000002c', 'billsec' => '30', 'accountcode' => ''),
    array('calldate' => '2026-03-01 12:00:00', 'src' => '1004', 'dst' => '442000000',
          'dstchannel' => 'SIP/legacy-00000001', 'billsec' => '60', 'accountcode' => ''),
    array('calldate' => '2026-11-10 13:00:00', 'src' => '1005', 'dst' => '042000000',
          'dstchannel' => 'DAHDI/2-1', 'billsec' => '600', 'accountcode' => ''),
);

section('billing_report: trunk map and channel detection', function () use ($cls, $has, $troncales, $grupos) {
    if (!$has('buildTrunkMap') || !$has('rateTrunkForChannel')) return;
    $map = $cls::buildTrunkMap($troncales, $grupos);
    check('trunk map: DAHDI ports billed as their group', $map === array('PJSIP/my-carrier' => 'PJSIP/my-carrier',
        'SIP/legacy' => 'SIP/legacy', 'DAHDI/1' => 'DAHDI/g0', 'DAHDI/2' => 'DAHDI/g0'), var_export($map, TRUE));
    check('trunk map: no billing trunks', $cls::buildTrunkMap(NULL, NULL) === array());
    check('PJSIP channel with dashes in the trunk name', $cls::rateTrunkForChannel('PJSIP/my-carrier-0000002a', $map) === 'PJSIP/my-carrier');
    check('DAHDI channel', $cls::rateTrunkForChannel('DAHDI/2-1', $map) === 'DAHDI/g0');
    check('extension channel is not a trunk', is_null($cls::rateTrunkForChannel('PJSIP/1001-00000001', $map)));
    check('prefix of another trunk name does not match', is_null($cls::rateTrunkForChannel('PJSIP/my-carrier2-00000001', $map)));
});

section('billing_report: rates applied to fake CDR rows', function () use ($cls, $has, $troncales, $grupos, $rates, $settingsDefault, $cdrs) {
    if (!$has('applyRates')) return;
    $map = $cls::buildTrunkMap($troncales, $grupos);
    $rows = $cls::applyRates($cdrs, $rates, $map, $settingsDefault);
    check('one row per call', count($rows) == 5);
    check('longest prefix wins (5939 over 593), digits hidden',
        $rows[0]['Rate_applied'] === 'Ecuador Mobile' && abs($rows[0]['cost'] - 1.20) < 1e-9 && $rows[0]['Destination'] === '593998765***',
        var_export($rows[0], TRUE));
    check('593 rate with offset', $rows[1]['Rate_applied'] === 'Ecuador' && abs($rows[1]['cost'] - 0.30) < 1e-9
        && $rows[1]['Destination'] === '59342223333' && $rows[1]['accountcode'] === 'ACC');
    check('closed rate not applied after its closing date: Default in force (0.07)',
        $rows[2]['Rate_applied'] === 'default' && abs($rows[2]['Rate_value'] - 0.07) < 1e-9 && abs($rows[2]['cost'] - 0.035) < 1e-9,
        var_export($rows[2], TRUE));
    check('Default rate history: 0.05 before 2026-06-01', abs($rows[3]['Rate_value'] - 0.05) < 1e-9);
    check('DAHDI port uses the group rate', $rows[4]['Rate_applied'] === 'Local PSTN' && abs($rows[4]['cost'] - 0.20) < 1e-9);
    $rows = $cls::applyRates(array($cdrs[2]), array(), $map, $settingsDefault);
    check('no Default row: settings default_rate/offset', abs($rows[0]['cost'] - (0.5 * 0.5 + 0.25)) < 1e-9);
    check('hideDigits: all digits hidden when longer than the number', $cls::hideDigits('123', 5) === '***');
});

section('billing_report: SQL uses placeholders, no master.db', function () use ($cls, $has, $troncales, $grupos, $rates, $settingsDefault, $cdrs) {
    if (!$has('obtainReport')) return;
    $map = $cls::buildTrunkMap($troncales, $grupos);
    $db = new FakeDB();
    $db->answers = array('/FROM cdr/' => $cdrs);
    $p = new $cls($db);
    $evil = "x' OR '1'='1";
    $rows = $p->obtainReport('2026-01-01 00:00:00', '2026-11-30 23:59:59', 'dst', $evil, 0, $map, $rates, $settingsDefault);
    check('one CDR query', count($db->log) == 1, var_export($db->log, TRUE));
    list($sql, $params) = $db->log[0];
    check('query reads asteriskcdrdb cdr, answered calls only', strpos($sql, 'FROM cdr') !== FALSE && strpos($sql, "disposition = 'ANSWERED'") !== FALSE);
    check('filter value bound, not interpolated', strpos($sql, $evil) === FALSE && in_array('%'.$evil.'%', $params, TRUE), $sql);
    check('billing trunks bound as LIKE <trunk>-% (PJSIP aware)', in_array('PJSIP/my-carrier-%', $params, TRUE)
        && in_array('DAHDI/2-%', $params, TRUE) && substr_count($sql, 'dstchannel LIKE ?') == 4, var_export($params, TRUE));
    check('dates bound', $params[0] === '2026-01-01 00:00:00' && $params[1] === '2026-11-30 23:59:59');
    check('rows rated', is_array($rows) && count($rows) == 5);

    $db->log = array();
    $p->obtainReport("2026-01-01' OR 1=1 --", '2026-11-30 23:59:59', '', '', 0, $map, $rates, $settingsDefault);
    check('invalid date: no query', count($db->log) == 0);
    $p->obtainReport('2026-01-01 00:00:00', '2026-11-30 23:59:59', '', '', 0, array(), $rates, $settingsDefault);
    check('no billing trunks: no query, error message', count($db->log) == 0 && $p->errMsg !== '');
    $p->obtainReport('2026-01-01 00:00:00', '2026-11-30 23:59:59', 'src; DROP', 'x', 0, $map, $rates, $settingsDefault);
    list($sql, ) = $db->log[0];
    check('unknown filter field ignored', strpos($sql, 'DROP') === FALSE && strpos($sql, 'src =') === FALSE, $sql);
    $db->log = array();
    $p->obtainReport('2026-01-01 00:00:00', '2026-11-30 23:59:59', 'duration', '', '75', $map, $rates, $settingsDefault);
    list($sql, $params) = $db->log[0];
    check('duration filter binds billsec as an integer', strpos($sql, 'billsec = ?') !== FALSE && end($params) === 75);
    // Sin filtro seleccionado: filter_field llega como NULL (getParameter) o un array
    foreach (array(NULL, array('src')) as $ff) {
        $db->log = array();
        $rows = $p->obtainReport('2026-01-01 00:00:00', '2026-11-30 23:59:59', $ff, 'x', 0, $map, $rates, $settingsDefault);
        check('filter_field '.var_export($ff, TRUE).': report without a filter', count($db->log) == 1 && is_array($rows) && count($rows) == 5);
    }
    check('LIKE wildcards in trunk names are escaped', $cls::escapeLike('a_b%c') === 'a\\_b\\%c');

    $db->log = array();
    $rows = $p->obtainReport('2026-01-01 00:00:00', '2026-11-30 23:59:59', 'rate_applied', 'mobile', 0, $map, $rates, $settingsDefault);
    check('rate_applied filter done in PHP', count($rows) == 1 && $rows[0]['Rate_applied'] === 'Ecuador Mobile');
    $rows = $p->obtainReport('2026-01-01 00:00:00', '2026-11-30 23:59:59', 'rate_value', '0.07', 0, $map, $rates, $settingsDefault);
    check('rate_value filter done in PHP', count($rows) == 1 && $rows[0]['Src'] === '1003');

    $lib = src("$GLOBALS[rep]/libs/paloSantobilling_report.class.php");
    $idx = src("$GLOBALS[rep]/index.php");
    check('no master.db ATTACH anywhere in billing_report', stripos($lib.$idx, 'master.db') === FALSE && stripos($lib.$idx, 'attach') === FALSE);
    check('index.php: CDR DSN via generarDSNSistema()', strpos($idx, "generarDSNSistema('asteriskuser', 'asteriskcdrdb')") !== FALSE
        && strpos($idx, 'AMPDBPASS') === FALSE);
});

section('billing_report: grid rows escape CDR data', function () use ($rep) {
    if (!load_functions("$rep/index.php", array('billingReportGridRows', 'billingReportDuration', 'billingReportDate'))) return;
    $rows = billingReportGridRows(array(array('Date' => '2026-11-10 10:00:00', 'Rate_applied' => '<b>x</b>',
        'Rate_value' => 0.2, 'Src' => '"><script>', 'Destination' => '593', 'Dst_channel' => 'PJSIP/a-1',
        'accountcode' => '', 'duration' => 3725, 'cost' => 1.2345)), TRUE);
    check('grid: HTML escaped', $rows[0][1] === '&lt;b&gt;x&lt;/b&gt;' && $rows[0][3] === '&quot;&gt;&lt;script&gt;');
    check('grid: duration and cost formatted', $rows[0][7] === '3725s (1h 2m 5s)' && $rows[0][8] === '1.235' && $rows[0][9] === '1.235',
        var_export($rows[0], TRUE));
    check('billingReportDate: valid and invalid', billingReportDate('9 Nov 2026') === '2026-11-09' && is_null(billingReportDate("x' OR 1")));
});

/* ------------------------------------------------------------ billing_setup */

section('billing_setup: trunk list and selection', function () use ($bs) {
    if (!load_functions("$bs/index.php", array('billingSetupFilterTrunks', 'billingSetupSelectedTrunks'))) return;
    $all = array(array(1, 'PJSIP/my-carrier'), array(2, 'SIP/legacy'), array(3, 'DAHDI/g0'),
                 array(4, 'DAHDI/1'), array(5, 'IAX2/peer'), array(6, ''));
    $f = billingSetupFilterTrunks($all);
    $names = array_map(function ($t) { return $t[1]; }, $f);
    check('PJSIP, SIP, IAX2 and DAHDI groups listed; single DAHDI ports not', $names === array('PJSIP/my-carrier', 'SIP/legacy', 'DAHDI/g0', 'IAX2/peer'),
        var_export($names, TRUE));
    $sel = billingSetupSelectedTrunks(array(base64_encode('PJSIP/my-carrier'), base64_encode("evil'trunk"), '%%%'), $f);
    check('submitted trunks limited to the listed ones', $sel === array('PJSIP/my-carrier'), var_export($sel, TRUE));
});

section('billing_setup: CSRF and DSN', function () use ($bs) {
    if (!load_functions("$bs/index.php", array('billingSetupCsrfToken', 'billingSetupCsrfValid', 'billingSetupInjectToken'))) return;
    $_SESSION = array();
    $t = billingSetupCsrfToken();
    check('token: 64 hex characters, stable', preg_match('/^[0-9a-f]{64}$/D', $t) === 1 && billingSetupCsrfToken() === $t);
    check('valid: session token accepted; missing/wrong/array rejected', billingSetupCsrfValid($t) && !billingSetupCsrfValid(NULL)
        && !billingSetupCsrfValid('x') && !billingSetupCsrfValid(array($t)));
    $html = billingSetupInjectToken('<form id="idformgrid" method="POST"><table></table></form><form></form>');
    check('token injected once after the grid <form>', substr_count($html, 'billing_setup_csrf') == 1
        && strpos($html, '<form id="idformgrid" method="POST"><input type="hidden" name="billing_setup_csrf" value="'.$t.'" />') === 0, $html);
    $s = src("$bs/index.php");
    check('index.php: both saves require the token', strpos($s, "isset(\$_POST['save_default']) && !\$bTokenValid") !== FALSE
        && strpos($s, "isset(\$_POST['submit_bill_trunks']) && !\$bTokenValid") !== FALSE);
    check('index.php: DSN via generarDSNSistema()', strpos($s, "generarDSNSistema('asteriskuser', 'asterisk')") !== FALSE
        && strpos($s, 'AMPDBPASS') === FALSE);
    check('default_rate.tpl carries the token', strpos(src("$bs/themes/default/default_rate.tpl"), 'name="billing_setup_csrf"') !== FALSE);
});

section('billing_report: notice names the real menu', function () use ($repo) {
    $arrLangModule = array();
    include "$repo/modules/billing_report/lang/es.lang";
    $t = isset($arrLangModule['No billing capable trunks are configured']) ? $arrLangModule['No billing capable trunks are configured'] : '';
    check('es.lang: notice points to Reportes > Facturación > Configuración de Facturación',
        strpos($t, '(Reportes > Facturación > Configuración de Facturación)') !== FALSE && strpos($t, 'Tarifación > Configuración)') === FALSE, $t);
});

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
