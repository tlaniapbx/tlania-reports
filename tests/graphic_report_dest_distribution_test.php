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
 * Prueba de regresión del port de los reportes: graphic_report y
 * dest_distribution sin JpGraph.
 *
 * Cubierto:
 *  - dest_distribution: gráfico circular de Chart.js alimentado por datos json_encode() del lado del servidor que
 *    son seguros dentro de <script>, regex de puertos DAHDI (error de delimitador), nombres de troncal
 *    PJSIP con guiones, lista de permitidos de criterios, DSN mediante generarDSNSistema().
 *  - graphic_report: sin include de JpGraph, sin utf8_decode(), sin acciones de imagen
 *    (la ruta de inyección SQL dti/dtf), countQueue() con placeholders y
 *    fechas validadas, variables de gráfico escapadas en la plantilla.
 *
 * Las funciones de los módulos se extraen con token_get_all() y se ejecutan contra falsos,
 * de modo que no se necesita ninguna instalación de Tlania, Asterisk ni de base de datos.
 *
 * Uso: php tests/graphic_report_dest_distribution_test.php
 *        REPORTS_REPO=<otro checkout> php tests/graphic_report_dest_distribution_test.php
 *        REPORTS_FRAMEWORK=<framework html dir> php tests/graphic_report_dest_distribution_test.php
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

$dd = "$repo/modules/dest_distribution";
$gr = "$repo/modules/graphic_report";

/* ------------------------------------------------------- dest_distribution */

section('dest_distribution: trunk of a dstchannel', function () use ($dd) {
    if (!load_functions("$dd/index.php", array('destDistributionTrunk'))) return;
    $grupos = array(1 => '0', 2 => '0', 3 => '1');
    check('DAHDI port maps to its group', destDistributionTrunk('DAHDI/3-1', $grupos) === 'DAHDI/g1');
    check('DAHDI port without a known group keeps the channel name', destDistributionTrunk('DAHDI/9-1', $grupos) === 'DAHDI/9');
    check('PJSIP trunk name with dashes keeps them', destDistributionTrunk('PJSIP/my-trunk-0000002a', $grupos) === 'PJSIP/my-trunk');
    check('SIP trunk', destDistributionTrunk('SIP/provider-00000001', NULL) === 'SIP/provider');
    check('IAX2 trunk', destDistributionTrunk('IAX2/carrier-1234', array()) === 'IAX2/carrier');
});

section('dest_distribution: criteria and dates', function () use ($dd) {
    if (!load_functions("$dd/index.php", array('destDistributionCriteria', 'destDistributionDate'))) return;
    check('criteria: allowed values kept', destDistributionCriteria('charge') === 'charge' && destDistributionCriteria('num_calls') === 'num_calls');
    check('criteria: unknown value falls back to minutes', destDistributionCriteria("x' OR 1=1") === 'minutes' && destDistributionCriteria(array()) === 'minutes');
    check('date: "5 Nov 2026" normalized', destDistributionDate('5 Nov 2026') === '2026-11-05');
    check('date: garbage falls back to today', destDistributionDate("1' OR '1'='1") === date('Y-m-d'));
});

section('dest_distribution: Chart.js data', function () use ($dd) {
    if (!load_functions("$dd/index.php", array('destDistributionChartJson'))) return;
    $json = destDistributionChartJson(array(
        'title' => 'Distribution by Time',
        'legend' => array('Local', '</script><script>alert(1)</script>', 'others'),
        'values' => array(12.345, 3, 0.5),
        'title_sumary' => 'Minutes'));
    $data = json_decode($json, TRUE);
    check('json decodes to title/labels/values', is_array($data) && $data['title'] === 'Distribution by Time'
        && $data['labels'][1] === '</script><script>alert(1)</script>' && $data['values'] === array(12.35, 3, 0.5), $json);
    check('json is safe inside <script> (no raw < > \' ")', strpbrk($json, "<>'") === FALSE, $json);
    $empty = json_decode(destDistributionChartJson(array('title' => 'T', 'legend' => array(), 'values' => array())), TRUE);
    check('no records: empty labels and values', $empty['labels'] === array() && $empty['values'] === array());
});

section('dest_distribution: no JpGraph, DSN, template', function () use ($dd) {
    $s = src("$dd/index.php");
    check('index.php does not include paloSantoGraphImage/JpGraph', stripos($s, 'paloSantoGraphImage') === FALSE && stripos($s, 'jpgraph') === FALSE);
    check('index.php has no JpGraph classes or image action', strpos($s, 'PieGraph') === FALSE && strpos($s, 'CanvasGraph') === FALSE && strpos($s, "'image'") === FALSE);
    check('index.php has no utf8_decode()', strpos($s, 'utf8_decode') === FALSE);
    check('index.php: CDR DSN via generarDSNSistema()', strpos($s, "generarDSNSistema('asteriskuser', 'asteriskcdrdb')") !== FALSE && strpos($s, "AMPDBPASS") === FALSE);
    check('index.php: DAHDI regex uses a delimiter that is not in the pattern', strpos($s, '"/^DAHDI/([[:digit:]]+)/i"') === FALSE);
    $tpl = src("$dd/themes/default/dest_distribution.tpl");
    check('template: canvas + JSON data, no <img> chart', strpos($tpl, '<canvas id="destDistChart"') !== FALSE
        && strpos($tpl, 'destDistData = {$CHART_DATA') !== FALSE && strpos($tpl, 'URL_GRAPHIC') === FALSE);
    check('template loads the framework Chart.js 4, the module ships no Chart.js copy',
        strpos($tpl, 'src="libs/js/chart.js/chart.umd.min.js"') !== FALSE
        && !is_file("$dd/themes/default/js/Chart.js")
        && strpos(src("$dd/themes/default/js/javascript.js"), 'new Chart(') !== FALSE);
});

/* ---------------------------------------------------------- graphic_report */

section('graphic_report: no JpGraph', function () use ($gr) {
    $s = src("$gr/index.php");
    check('index.php does not include jpgraph', !preg_match('/(require|include)(_once)?[^;]*jpgraph/i', $s)
        && strpos($s, 'new PieGraph') === FALSE && strpos($s, 'new CanvasGraph') === FALSE);
    check('index.php has no utf8_decode()', strpos($s, 'utf8_decode') === FALSE);
    check('index.php has no image actions (dti/dtf)', strpos($s, 'grafic_') === FALSE && strpos($s, "\$_GET['dti']") === FALSE
        && strpos($s, "\$_GET['dtf']") === FALSE);
    check('index.php: DSN via generarDSNSistema()', strpos($s, "generarDSNSistema('asteriskuser', 'asteriskcdrdb')") !== FALSE
        && strpos($s, 'AMPDBPASS') === FALSE);
    if (!load_functions("$gr/index.php", array('getAction', 'graphic_report_normalize_date'))) return;
    check('getAction: only show/report', getAction() === 'report');
    check('normalize_date: "7 Nov 2026"', graphic_report_normalize_date('7 Nov 2026') === '2026-11-07');
    check('normalize_date: injection falls back to today', graphic_report_normalize_date("2026-01-01') OR ('1'='1") === date('Y-m-d'));
    check('normalize_date: impossible date falls back to today', graphic_report_normalize_date('2026-02-31') === date('Y-m-d'));
});

// sustituto de getParameter() para getAction()
function getParameter($k) { return isset($_POST[$k]) ? $_POST[$k] : (isset($_GET[$k]) ? $_GET[$k] : NULL); }

section('graphic_report: countQueue uses placeholders', function () use ($gr) {
    if (!load_class_file("$gr/libs/paloSantoExtention.class.php", 'paloSantoExtention')) return;
    $db = new FakeDB();
    $db->answers = array('/count/i' => array(array(7)));
    $p = new paloSantoExtention($db);
    $r = $p->countQueue("400' OR '1'='1", '2026-11-01', '2026-11-15');
    list($sql, $params) = end($db->log);
    check('countQueue returns the count row', is_array($r) && $r[0] == 7);
    check('countQueue: queue and dates are bound, not interpolated', strpos($sql, "400'") === FALSE && strpos($sql, '2026') === FALSE
        && $params === array("400' OR '1'='1", '2026-11-01 00:00:00', '2026-11-15 23:59:59'), $sql.' '.var_export($params, TRUE));
    $p->countQueue('400', "2026-11-01') OR ('1'='1", 'x');
    list($sql, $params) = end($db->log);
    check('countQueue: invalid dates are dropped', $params === array('400') && strpos($sql, 'calldate') === FALSE, $sql);
    $cls = src("$gr/libs/paloSantoExtention.class.php");
    check('paloSantoExtention: no quoted interpolation left', !preg_match('/\'\$[a-z_]+\'/i', $cls));
});

section('graphic_report: template escapes chart variables', function () use ($gr) {
    $tpl = src("$gr/themes/default/extension.tpl");
    $raw = preg_match_all('/"\{\$[A-Za-z0-9_]+\}"/', $tpl);
    check('extension.tpl: every chart variable uses |escape:\'javascript\'', $raw === 0
        && substr_count($tpl, "|escape:'javascript'") >= 7, $tpl);
});

section('graphic_report: bounded chart height', function () use ($gr) {
    $tpl = src("$gr/themes/default/extension.tpl");
    $n = preg_match_all('/<div class="chart-container" id=chart2? align=center style="position: relative; max-height: 60vh;">/', $tpl);
    check('extension.tpl: both chart containers cap the height at 60vh (pie no taller than the screen)', $n === 2, $tpl);
    check('extension.tpl: canvases keep their ids', strpos($tpl, '<canvas id="myChart"') !== FALSE && strpos($tpl, '<canvas id="myChart2"') !== FALSE);
});

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
