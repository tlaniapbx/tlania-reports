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
/* summary_by_extension: popup Top 10 dibujado por Chart.js desde JSON construido
 * del lado del servidor, sin JpGraph, DSN mediante generarDSNSistema.
 * Ejecutar: php tests/summary_by_extension_test.php */
error_reporting(E_ALL);
$root = getenv('REPORTS_REPO') ? getenv('REPORTS_REPO') : dirname(__DIR__);
$GLOBALS['php_notices'] = array();
set_error_handler(function ($no, $str, $file, $line) {
    $GLOBALS['php_notices'][] = "$str at ".basename($file).":$line";
    return TRUE;
});
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}
function _tr($s) { return $s; }
// Misma salida que construirURL() del framework: pares unidos con &amp;
function construirURL($a, $x = array()) {
    $kv = array();
    foreach ($a as $k => $v) if (!is_null($v)) $kv[] = urlencode($k).'='.urlencode($v);
    return '?'.implode('&amp;', $kv);
}

class FakeDB {
    var $errMsg = '';
    var $queries = array();
    var $rows = array();
    function fetchTable($sql, $assoc = FALSE, $param = array()) {
        $this->queries[] = array($sql, $param);
        return $this->rows;
    }
}

$index = file_get_contents("$root/modules/summary_by_extension/index.php");
$lib = file_get_contents("$root/modules/summary_by_extension/libs/paloSantoReportCall.class.php");
check(stripos($index.$lib, 'jpgraph') === FALSE && strpos($index.$lib, 'paloSantoGraphImage') === FALSE
    && strpos($index.$lib, 'displayGraph') === FALSE && strpos($lib, 'plot3d') === FALSE,
    'no JpGraph / paloSantoGraphImage / displayGraph in summary_by_extension');
check(strpos($index, "generarDSNSistema('asteriskuser', 'asteriskcdrdb')") !== FALSE
    && strpos($index, 'AMPDBPASS') === FALSE, 'CDR DSN built with generarDSNSistema');
check(!is_file("$root/modules/summary_by_extension/themes/default/js/Chart.js"), 'no Chart.js copy in the module (framework libs/js/chart.js)');

// Las bibliotecas del framework que index.php incluye con include_once no se necesitan aquí.
$stub = (getenv('REPORTS_SCRATCH') ? getenv('REPORTS_SCRATCH') : sys_get_temp_dir()).'/reports_stub_'.getmypid();
@mkdir("$stub/libs", 0700, TRUE);
foreach (array('paloSantoGrid.class.php', 'paloSantoForm.class.php', 'misc.lib.php') as $f)
    file_put_contents("$stub/libs/$f", "<?php\n");
set_include_path($stub);
require_once "$root/modules/summary_by_extension/libs/paloSantoReportCall.class.php";
require_once "$root/modules/summary_by_extension/index.php";

$db = new FakeDB();
for ($i = 1; $i <= 12; $i++) $db->rows[] = array(13 - $i, "10$i");
$db->rows[0][1] = '<b>evil</b>';
$db->rows[1][1] = '';
$pRC = new paloSantoReportCall($db);

if (method_exists($pRC, 'top10ChartData')) {
    $c = $pRC->top10ChartData('2026-11-01 00:00:00', '2026-11-30 23:59:59', '1001', 'src');
    check(count($c['values']) == 11 && count($c['labels']) == 11, 'ten top entries plus "Other calls"');
    check($c['values'][0] == 12 && $c['values'][10] == 3, 'values ordered, other = 2+1');
    check($c['total'] == 78, 'total of all calls');
    check(strpos($c['labels'][10], 'Other calls (3 calls)') === 0, 'other calls label');
    check($c['labels'][2] == '103 (10 calls)', 'entry label with count');
    check(strpos($c['title'], 'Top 10 (Outgoing) ext 1001') === 0, 'outgoing title');
    check(strpos($db->queries[0][0], 'channel') !== FALSE && $db->queries[0][1] == array('2026-11-01 00:00:00', '2026-11-30 23:59:59', '1001', '1001'),
        'query uses placeholders for dates and extension');
    $ci = $pRC->top10ChartData('2026-11-01 00:00:00', '2026-11-30 23:59:59', '1001', 'dst');
    check($ci['labels'][1] == 'External # (11 calls)', 'incoming empty source labeled External #');
    $db->rows = array();
    $ce = $pRC->top10ChartData('2026-11-01 00:00:00', '2026-11-30 23:59:59', '1001', 'src');
    check($ce['values'] === array() && $ce['total'] == 0, 'no calls gives empty data');
    $db->rows[] = array(1, '<b>evil</b>');
} else {
    check(FALSE, 'paloSantoReportCall::top10ChartData exists');
}

if (function_exists('top10ChartsJSON')) {
    $json = top10ChartsJSON($pRC, '2026-11-01 00:00:00', '2026-11-30 23:59:59', '1001');
    $d = json_decode($json, TRUE);
    check(is_array($d) && isset($d['incoming']['values'], $d['outgoing']['labels'], $d['nodata']), 'JSON holds incoming and outgoing datasets');
    check(strpos($json, '<') === FALSE && strpos($json, '\\u003Cb\\u003Eevil') !== FALSE, 'JSON is safe inside <script>');
} else {
    check(FALSE, 'top10ChartsJSON exists');
}

if (function_exists('top10ChartsJSON')) {
    $db->rows = array(array(3, "10\xff1"));
    $json = top10ChartsJSON($pRC, '2026-11-01 00:00:00', '2026-11-30 23:59:59', '1001');
    $d = json_decode((string)$json, TRUE);
    check(is_array($d) && isset($d['outgoing']['labels'][0]), 'invalid UTF-8 in CDR data still yields chart JSON');
}

if (function_exists('top10PopupHref')) {
    $_GET = array('menu' => 'summary_by_extension', 'nav' => 'next', 'start' => '41');
    $href = top10PopupHref('summary_by_extension', '1001', '2026-11-01 00:00:00', '2026-11-30 23:59:59');
    $js = html_entity_decode($href, ENT_QUOTES, 'UTF-8');
    $ok = preg_match('/^javascript: popup_ventana\((".*")\);$/', $js, $m);
    $url = $ok ? json_decode($m[1]) : '';
    parse_str((string)parse_url((string)$url, PHP_URL_QUERY), $q);
    check(strpos($href, '&amp;amp;') === FALSE && strpos((string)$url, '&amp;') === FALSE, 'popup URL is not double-escaped');
    check(($q['action'] ?? '') === 'graph' && ($q['rawmode'] ?? '') === 'yes' && ($q['ext'] ?? '') === '1001'
        && ($q['dini'] ?? '') === '2026-11-01 00:00:00' && ($q['dfin'] ?? '') === '2026-11-30 23:59:59'
        && ($q['menu'] ?? '') === 'summary_by_extension', 'popup URL carries action=graph and its parameters ('.$url.')');
    check(!isset($q['nav']) && !isset($q['start']), 'popup URL does not carry the grid paging parameters');
    check(strpos($href, '"') === FALSE && strpos($href, '<') === FALSE, 'href is safe inside a double-quoted attribute');
    $_GET = array();
} else {
    check(FALSE, 'top10PopupHref exists');
}

if (function_exists('graphLinks')) {
    $_GET = array('ext' => '1001', 'dini' => "2026-11-01 00:00:00", 'dfin' => '</script><script>alert(1)</script>');
    $html = graphLinks(NULL, 'summary_by_extension', '', $db);
    check(strpos($html, 'src="libs/js/chart.js/chart.umd.min.js"') !== FALSE
        && strpos($html, 'new Chart(') !== FALSE && strpos($html, '<img') === FALSE, 'popup draws with Chart.js, no images');
    check(strpos($html, 'alert(1)') === FALSE, 'invalid date parameter is not echoed');
    check(end($db->queries)[1][1] == date('Y-m-d').' 23:59:59', 'invalid dfin falls back to today');
}

check(count($GLOBALS['php_notices']) == 0, 'no PHP notices/warnings ('.implode('; ', $GLOBALS['php_notices']).')');
foreach (glob("$stub/libs/*.php") as $f) @unlink($f);
@rmdir("$stub/libs");
@rmdir($stub);
echo ($fails == 0) ? "ALL PASS\n" : "$fails FAILED\n";
exit($fails == 0 ? 0 : 1);
